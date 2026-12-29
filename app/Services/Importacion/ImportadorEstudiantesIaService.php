<?php

namespace App\Services\Importacion;

use App\Models\Docente;
use App\Models\DocenteEstudiante;
use App\Models\IaConsumo;
use App\Models\User;
use App\Services\Ia\DTOs\MensajeIa;
use App\Services\Ia\DTOs\SolicitudIa;
use App\Services\Ia\EnrutadorProveedorIaService;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;

class ImportadorEstudiantesIaService
{
    /**
     * @var array<string, array<int, string>>
     */
    private const SINONIMOS_COLUMNAS = [
        'nombre' => [
            'nombre completo', 'nombres y apellidos', 'estudiante', 'alumno', 'nombre',
            'nombres', 'first name', 'full name', 'name',
        ],
        'apellidos' => [
            'apellidos', 'apellido', 'last name', 'surname', 'segundo nombre y apellido',
        ],
        'correo' => [
            'correo electronico', 'correo', 'email', 'e-mail', 'mail', 'correo institucional',
        ],
        'tipo_documento' => [
            'tipo documento', 'tipo de documento', 'tipo doc', 'tipo id', 'tipo identificacion',
        ],
        'documento' => [
            'documento de identidad', 'numero documento', 'nro documento', 'no documento',
            'documento', 'identificacion', 'cedula', 'cc', 'dni', 'num doc', 'doc',
        ],
        'celular' => [
            'celular', 'telefono celular', 'whatsapp', 'telefono', 'movil', 'tel', 'phone', 'contacto',
        ],
        'programa' => [
            'programa', 'carrera', 'curso', 'programa academico', 'formacion',
        ],
        'semestre' => [
            'semestre', 'nivel', 'ciclo', 'trimestre', 'cuatrimestre', 'modulo', 'semestre actual',
        ],
        'estado_matricula' => [
            'estado matricula', 'estado de matricula', 'matricula', 'estado inscripcion', 'estado',
        ],
        'asignatura' => [
            'asignatura', 'materia', 'grupo', 'clase', 'asignaturas', 'curso asignado',
        ],
    ];

    public function __construct(
        private readonly EnrutadorProveedorIaService $enrutadorIa
    ) {}

    public function puedeUsarIa(Docente $docente): bool
    {
        if (! (bool) config('ia.habilitado', false)) {
            return false;
        }

        $docente->loadMissing('user');
        $planRaw = mb_strtolower(trim((string) ($docente->user?->getAttribute('plan') ?? '')), 'UTF-8');

        if ($planRaw === '') {
            return true;
        }

        foreach (['basico', 'básico', 'gratis', 'free', 'estandar', 'estándar'] as $planSinIa) {
            if (str_contains($planRaw, $planSinIa)) {
                return false;
            }
        }

        foreach (['pro', 'premium', 'ia'] as $planConIa) {
            if (str_contains($planRaw, $planConIa)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $encabezados
     * @param  array<int, array<int, string>>  $filas
     * @param  array<int, array{id: int, nombre: string}>  $programasDisponibles
     * @param  array<int, array{id: int, nombre: string}>  $gruposDisponibles
     * @return array{
     *     usada_ia: bool,
     *     fallback_ia: bool,
     *     aviso: ?string,
     *     mapeo: array<string, int>,
     *     advertencias: array<int, string>,
     *     resumen: array{total: int, nuevos: int, existentes: int, errores: int},
     *     filas: array<int, array<string, mixed>>
     * }
     */
    public function analizarFilas(
        Docente $docente,
        array $encabezados,
        array $filas,
        bool $cobrosActivo,
        array $programasDisponibles = [],
        array $gruposDisponibles = []
    ): array {
        $usadaIa = false;
        $fallbackIa = false;
        $aviso = null;
        $advertencias = [];
        $mapeo = [];

        if ($encabezados === [] || $filas === []) {
            return [
                'usada_ia' => false,
                'fallback_ia' => false,
                'aviso' => 'El archivo no contiene datos para importar.',
                'mapeo' => [],
                'advertencias' => [],
                'resumen' => ['total' => 0, 'nuevos' => 0, 'existentes' => 0, 'errores' => 0],
                'filas' => [],
            ];
        }

        if ($this->puedeUsarIa($docente)) {
            $resultadoIa = $this->mapearConIa($encabezados, $filas, $cobrosActivo);

            if ($resultadoIa !== null) {
                $mapeo = $resultadoIa['mapeo'];
                $advertencias = $resultadoIa['advertencias'];
                $usadaIa = true;
                $aviso = 'Columnas verificadas y alineadas con asistencia de IA.';
            } else {
                $mapeo = $this->mapearEstandar($encabezados);
                $fallbackIa = true;
                $aviso = 'El asistente de IA no estuvo disponible en este momento; se aplicó la importación estándar automáticamente.';
            }
        } else {
            $mapeo = $this->mapearEstandar($encabezados);
            $aviso = 'Importación estándar sin asistencia de IA (disponible en plan Pro/Premium con IA activa).';
        }

        // Completar cualquier columna no mapeada con el detector determinista
        $mapeoEstandar = $this->mapearEstandar($encabezados);
        foreach ($mapeoEstandar as $campo => $indice) {
            if (! array_key_exists($campo, $mapeo)) {
                $mapeo[$campo] = $indice;
            }
        }

        if (! isset($mapeo['nombre'])) {
            $advertencias[] = 'No se detectó una columna de nombre de estudiante.';
        }
        if (! isset($mapeo['correo'])) {
            $advertencias[] = 'No se detectó una columna de correo electrónico.';
        }

        $programasIndex = [];
        foreach ($programasDisponibles as $prog) {
            $clave = $this->normalizarTexto((string) ($prog['nombre'] ?? ''));
            if ($clave !== '') {
                $programasIndex[$clave] = (int) $prog['id'];
            }
        }

        $gruposIndex = [];
        foreach ($gruposDisponibles as $grp) {
            $clave = $this->normalizarTexto((string) ($grp['nombre'] ?? ''));
            if ($clave !== '') {
                $gruposIndex[$clave] = (int) $grp['id'];
            }
        }

        // Recolectar correos para 1 sola consulta en lote
        $correosConsulta = [];
        foreach ($filas as $fila) {
            $correo = mb_strtolower(trim((string) ($fila[$mapeo['correo'] ?? -1] ?? '')), 'UTF-8');
            if ($correo !== '' && filter_var($correo, FILTER_VALIDATE_EMAIL) !== false) {
                $correosConsulta[$correo] = $correo;
            }
        }

        $usuariosExistentes = $correosConsulta === []
            ? collect()
            : User::query()
                ->with(['role', 'estudiante'])
                ->whereIn('email', array_values($correosConsulta))
                ->get()
                ->keyBy(static fn (User $u): string => mb_strtolower($u->email, 'UTF-8'));

        $vistosArchivo = [];
        $filasNormalizadas = [];
        $nuevos = 0;
        $existentes = 0;
        $errores = 0;

        foreach ($filas as $idx => $fila) {
            $nombreParte = $this->leerCelda($fila, $mapeo['nombre'] ?? null);
            $apellidosParte = $this->leerCelda($fila, $mapeo['apellidos'] ?? null);
            $nombre = trim(preg_replace('/\s+/', ' ', $nombreParte.' '.$apellidosParte) ?? '');
            $correo = mb_strtolower($this->leerCelda($fila, $mapeo['correo'] ?? null), 'UTF-8');

            [$tipoDoc, $documento] = $this->normalizarDocumento(
                $this->leerCelda($fila, $mapeo['tipo_documento'] ?? null),
                $this->leerCelda($fila, $mapeo['documento'] ?? null)
            );
            $celular = $this->normalizarCelular($this->leerCelda($fila, $mapeo['celular'] ?? null));
            $programaTexto = $this->leerCelda($fila, $mapeo['programa'] ?? null);
            $semestreTexto = $this->leerCelda($fila, $mapeo['semestre'] ?? null);
            $estadoTexto = $this->leerCelda($fila, $mapeo['estado_matricula'] ?? null);
            $asignaturaTexto = $this->leerCelda($fila, $mapeo['asignatura'] ?? null);

            $cicloCursando = null;
            if ($semestreTexto !== '' && preg_match('/(\d{1,2})/', $semestreTexto, $m) === 1) {
                $valor = (int) $m[1];
                if ($valor >= 1 && $valor <= 20) {
                    $cicloCursando = $valor;
                }
            }

            $estadoMatricula = $this->normalizarEstadoMatricula($estadoTexto);
            $programaId = $cobrosActivo ? $this->emparejarPorNombre($programaTexto, $programasIndex) : null;
            $grupoId = ! $cobrosActivo ? $this->emparejarPorNombre($asignaturaTexto, $gruposIndex) : null;

            $erroresFila = [];

            if ($nombre === '') {
                $erroresFila[] = 'Falta el nombre.';
            }

            if ($correo === '') {
                $erroresFila[] = 'Falta el correo.';
            } elseif (filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
                $erroresFila[] = 'Correo inválido.';
            } elseif (isset($vistosArchivo[$correo])) {
                $erroresFila[] = 'Correo duplicado en el archivo.';
            } else {
                $vistosArchivo[$correo] = true;
            }

            $estadoFila = 'nuevo';
            $mensajeFila = 'Se creará el estudiante.';

            if ($erroresFila !== []) {
                $estadoFila = 'error';
                $mensajeFila = implode(' ', $erroresFila);
                $errores++;
            } elseif ($usuariosExistentes->has($correo)) {
                /** @var User $usuarioExistente */
                $usuarioExistente = $usuariosExistentes->get($correo);
                $rolNombre = mb_strtolower(trim((string) ($usuarioExistente->role?->nombre ?? '')), 'UTF-8');

                if ($rolNombre !== 'estudiante') {
                    $estadoFila = 'error';
                    $mensajeFila = 'El correo ya pertenece a un usuario con otro rol.';
                    $errores++;
                } else {
                    $estadoFila = 'existente';
                    $mensajeFila = 'Ya existe; se vinculará y actualizarán sus datos.';
                    $existentes++;
                }
            } else {
                $nuevos++;
            }

            $filasNormalizadas[] = [
                'fila_numero' => $idx + 2,
                'nombre' => $nombre,
                'correo' => $correo,
                'tipo_documento' => $tipoDoc,
                'documento_identidad' => $documento,
                'celular' => $celular,
                'programa_texto' => $programaTexto,
                'programa_id' => $programaId,
                'ciclo_cursando' => $cicloCursando,
                'estado_matricula' => $estadoMatricula,
                'asignatura_texto' => $asignaturaTexto,
                'grupo_id' => $grupoId,
                'estado' => $estadoFila,
                'mensaje' => $mensajeFila,
            ];
        }

        return [
            'usada_ia' => $usadaIa,
            'fallback_ia' => $fallbackIa,
            'aviso' => $aviso,
            'mapeo' => $mapeo,
            'advertencias' => $advertencias,
            'resumen' => [
                'total' => count($filasNormalizadas),
                'nuevos' => $nuevos,
                'existentes' => $existentes,
                'errores' => $errores,
            ],
            'filas' => $filasNormalizadas,
        ];
    }

    /**
     * @param  array<int, string>  $encabezados
     * @param  array<int, array<int, string>>  $filas
     * @return array{mapeo: array<string, int>, advertencias: array<int, string>}|null
     */
    private function mapearConIa(array $encabezados, array $filas, bool $cobrosActivo): ?array
    {
        $muestra = array_slice($filas, 0, 5);
        $camposObjetivo = $cobrosActivo
            ? ['nombre', 'apellidos', 'correo', 'tipo_documento', 'documento', 'celular', 'programa', 'semestre', 'estado_matricula']
            : ['nombre', 'apellidos', 'correo', 'tipo_documento', 'documento', 'celular', 'asignatura'];

        $payloadUsuario = [
            'encabezados' => array_values($encabezados),
            'muestra_filas' => array_values($muestra),
            'campos_objetivo' => $camposObjetivo,
        ];

        $promptSistema = 'Eres un asistente de mapeo de columnas para importar estudiantes desde Excel. '
            .'Responde EXCLUSIVAMENTE un objeto JSON válido con la forma: '
            .'{"mapeo":{"campo":indice_entero_base_0}, "advertencias":["texto breve"]}. '
            .'No incluyas markdown ni texto adicional. Omite campos que no existan en los encabezados. '
            .'Solo usa índices válidos entre 0 y '.max(0, count($encabezados) - 1).'.';

        $ruta = $this->enrutadorIa->resolverRutaParaOperacion(IaConsumo::OPERACION_CONSULTA_HERRAMIENTAS);

        try {
            $respuesta = $this->enrutadorIa->enviar(new SolicitudIa(
                mensajes: [
                    new MensajeIa(MensajeIa::ROL_SYSTEM, $promptSistema),
                    new MensajeIa('user', (string) json_encode($payloadUsuario, JSON_UNESCAPED_UNICODE)),
                ],
                modelo: $ruta['modelo'],
                tipoOperacion: IaConsumo::OPERACION_CONSULTA_HERRAMIENTAS,
                temperatura: 0.0,
                maxTokens: 500,
                metadatos: ['origen' => 'importacion_estudiantes'],
            ));

            $texto = trim((string) ($respuesta->contenido ?? ''));
            if ($texto === '') {
                return null;
            }

            // Limpiar eventuales vallas markdown ```json ... ```
            $texto = preg_replace('/^```(?:json)?\s*/i', '', $texto) ?? $texto;
            $texto = preg_replace('/\s*```$/', '', $texto) ?? $texto;

            $decoded = json_decode(trim($texto), true);
            if (! is_array($decoded) || ! isset($decoded['mapeo']) || ! is_array($decoded['mapeo'])) {
                return null;
            }

            $mapeoValido = [];
            $maxIdx = count($encabezados) - 1;
            $camposPermitidos = array_keys(self::SINONIMOS_COLUMNAS);

            foreach ($decoded['mapeo'] as $campo => $indice) {
                $clave = is_string($campo) ? trim($campo) : '';
                if (! in_array($clave, $camposPermitidos, true)) {
                    continue;
                }

                if (is_numeric($indice)) {
                    $idxInt = (int) $indice;
                    if ($idxInt >= 0 && $idxInt <= $maxIdx) {
                        $mapeoValido[$clave] = $idxInt;
                    }
                }
            }

            if ($mapeoValido === []) {
                return null;
            }

            $advertencias = [];
            if (isset($decoded['advertencias']) && is_array($decoded['advertencias'])) {
                foreach (array_slice($decoded['advertencias'], 0, 5) as $adv) {
                    if (is_string($adv) && trim($adv) !== '') {
                        $advertencias[] = trim($adv);
                    }
                }
            }

            return [
                'mapeo' => $mapeoValido,
                'advertencias' => $advertencias,
            ];
        } catch (ErrorProveedorIaException) {
            return null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<int, string>  $encabezados
     * @return array<string, int>
     */
    public function mapearEstandar(array $encabezados): array
    {
        $mapeo = [];
        $usados = [];

        $normalizados = array_map(fn (string $h): string => $this->normalizarTexto($h), $encabezados);

        // Pasada 1: coincidencia exacta
        foreach (self::SINONIMOS_COLUMNAS as $campo => $sinonimos) {
            foreach ($normalizados as $idx => $encNorm) {
                if (isset($usados[$idx]) || $encNorm === '') {
                    continue;
                }

                if (in_array($encNorm, $sinonimos, true)) {
                    $mapeo[$campo] = $idx;
                    $usados[$idx] = true;
                    break;
                }
            }
        }

        // Pasada 2: coincidencia por contenido parcial
        foreach (self::SINONIMOS_COLUMNAS as $campo => $sinonimos) {
            if (isset($mapeo[$campo])) {
                continue;
            }

            foreach ($normalizados as $idx => $encNorm) {
                if (isset($usados[$idx]) || $encNorm === '') {
                    continue;
                }

                foreach ($sinonimos as $sinonimo) {
                    if (mb_strlen($sinonimo, 'UTF-8') >= 3 && str_contains($encNorm, $sinonimo)) {
                        $mapeo[$campo] = $idx;
                        $usados[$idx] = true;
                        break 2;
                    }
                }
            }
        }

        return $mapeo;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function normalizarDocumento(string $tipoRaw, string $docRaw): array
    {
        $tipo = strtoupper(trim($tipoRaw));
        $doc = trim($docRaw);

        if ($doc === '') {
            return [$tipo !== '' ? mb_substr($tipo, 0, 15, 'UTF-8') : null, null];
        }

        if ($tipo === '' && preg_match('/^(CC|TI|CE|PAS|RC|NIT|NUIP)[\s.\-:]+(.+)$/i', $doc, $m) === 1) {
            $tipo = strtoupper($m[1]);
            $doc = trim($m[2]);
        }

        if ($tipo === '') {
            $tipo = 'CC';
        }

        $docLimpio = preg_replace('/[\s.]+/', '', $doc) ?? $doc;

        return [
            mb_substr($tipo, 0, 15, 'UTF-8'),
            mb_substr($docLimpio, 0, 40, 'UTF-8'),
        ];
    }

    private function normalizarCelular(string $raw): ?string
    {
        $limpio = trim($raw);
        if ($limpio === '') {
            return null;
        }

        $digitos = preg_replace('/[^\d+]+/', '', $limpio) ?? '';

        return $digitos !== '' ? mb_substr($digitos, 0, 30, 'UTF-8') : null;
    }

    private function normalizarEstadoMatricula(string $raw): string
    {
        $norm = $this->normalizarTexto($raw);

        if ($norm === '') {
            return DocenteEstudiante::ESTADO_SIN_MATRICULA;
        }

        if (str_contains($norm, 'preinscr')) {
            return DocenteEstudiante::ESTADO_PREINSCRITO;
        }
        if (str_contains($norm, 'egres')) {
            return DocenteEstudiante::ESTADO_EGRESADO;
        }
        if (str_contains($norm, 'retir') || str_contains($norm, 'inactiv') || str_contains($norm, 'deserc')) {
            return DocenteEstudiante::ESTADO_RETIRADO;
        }
        if (str_contains($norm, 'sin matr') || str_contains($norm, 'no matr') || str_contains($norm, 'pend')) {
            return DocenteEstudiante::ESTADO_SIN_MATRICULA;
        }
        if (str_contains($norm, 'matricul') || str_contains($norm, 'activ')) {
            return DocenteEstudiante::ESTADO_MATRICULADO;
        }

        return DocenteEstudiante::ESTADO_SIN_MATRICULA;
    }

    /**
     * @param  array<string, int>  $indice
     */
    private function emparejarPorNombre(string $texto, array $indice): ?int
    {
        $norm = $this->normalizarTexto($texto);
        if ($norm === '' || $indice === []) {
            return null;
        }

        if (isset($indice[$norm])) {
            return $indice[$norm];
        }

        foreach ($indice as $nombreNorm => $id) {
            if (str_contains($nombreNorm, $norm) || str_contains($norm, $nombreNorm)) {
                return $id;
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $fila
     */
    private function leerCelda(array $fila, ?int $indice): string
    {
        if ($indice === null || $indice < 0) {
            return '';
        }

        return trim((string) ($fila[$indice] ?? ''));
    }

    private function normalizarTexto(string $texto): string
    {
        $limpio = mb_strtolower(trim($texto), 'UTF-8');
        $sinAcentos = strtr($limpio, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n',
        ]);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $sinAcentos));
    }
}
