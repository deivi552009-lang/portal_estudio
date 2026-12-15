<?php

namespace App\Services\Ia\Herramientas\Escritura;

use App\Models\Docente;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\GuiaEstudio;
use App\Models\IaAccionPendiente;
use App\Models\IaBorradorTaller;
use App\Models\IaConversacion;
use App\Services\ActividadesService;
use App\Services\Ia\Herramientas\HerramientaEscrituraIaInterface;
use App\Services\Ia\VisualizacionPdfIaService;
use App\Services\PonderacionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use LogicException;

class CrearBorradorTallerTool implements HerramientaEscrituraIaInterface
{
    public const MAX_DESCRIPCION_BREVE = 280;

    private readonly VisualizacionPdfIaService $visualizacionService;

    public function __construct(
        private readonly ActividadesService $actividadesService,
        private readonly PonderacionService $ponderacionService,
        ?VisualizacionPdfIaService $visualizacionService = null,
    ) {
        $this->visualizacionService = $visualizacionService ?? new VisualizacionPdfIaService;
    }

    public function nombre(): string
    {
        return 'crear_borrador_taller';
    }

    public function descripcion(): string
    {
        return 'Prepara una propuesta de borrador de taller, proyecto o actividad en tabla independiente (siempre en estado borrador, sin crear en Actividades ni hacerse visible para estudiantes) para que el docente la revise y confirme antes de guardarla.';
    }

    public function tipo(): string
    {
        return IaAccionPendiente::TIPO_ESCRITURA;
    }

    public function requiereConfirmacion(): bool
    {
        return true;
    }

    /**
     * @return array<int, string>
     */
    public function camposEditablesConfirmacion(): array
    {
        return [
            'titulo',
            'descripcion',
            'contenido_documento',
            'porcentaje',
            'fecha_limite',
            'hora_limite',
        ];
    }

    public function esquemaParametros(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'grupo_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador opcional del grupo propio; si se omite, se usa el grupo activo de la conversación.',
                    'minimum' => 1,
                ],
                'tipo' => [
                    'type' => 'string',
                    'description' => 'Categoría del borrador (taller, proyecto, actividad u otro; nunca quiz ni parcial).',
                    'enum' => IaBorradorTaller::TIPOS_PERMITIDOS,
                ],
                'tipo_personalizado' => [
                    'type' => 'string',
                    'description' => 'Etiqueta personalizada requerida cuando tipo es otro (máximo 100 caracteres; nunca quiz ni parcial).',
                    'maxLength' => 100,
                ],
                'titulo' => [
                    'type' => 'string',
                    'description' => 'Título del taller o actividad (máximo 255 caracteres).',
                    'maxLength' => 255,
                ],
                'descripcion' => [
                    'type' => 'string',
                    'description' => 'Resumen muy breve (1 o 2 frases, máximo 280 caracteres) que indique únicamente qué debe hacer o entregar el estudiante. NUNCA incluyas preguntas numeradas, ejercicios, objetivos detallados, viñetas ni el contenido del taller; todo eso va exclusivamente en contenido_documento.',
                    'maxLength' => self::MAX_DESCRIPCION_BREVE,
                ],
                'contenido_documento' => [
                    'type' => 'string',
                    'description' => 'Documento completo del taller para generar el PDF independiente. Coloca exclusivamente aquí todo el cuerpo completo del taller: objetivos, contexto, preguntas numeradas, ejercicios, pasos y criterios de evaluación.',
                    'maxLength' => 30000,
                ],
                'porcentaje' => [
                    'type' => 'number',
                    'description' => 'Porcentaje opcional (0 a 100) validado contra el saldo disponible del grupo.',
                    'minimum' => 0,
                    'maximum' => 100,
                ],
                'fecha_limite' => [
                    'type' => 'string',
                    'description' => 'Fecha límite opcional en formato YYYY-MM-DD.',
                ],
                'hora_limite' => [
                    'type' => 'string',
                    'description' => 'Hora límite opcional en formato HH:MM (24 horas).',
                ],
                'evaluacion_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador opcional de una evaluación planificada libre en Configuración (nunca digital ni ocupada).',
                    'minimum' => 1,
                ],
                'guia_estudio_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador opcional de la guía de estudio propia en la que se basa el taller.',
                    'minimum' => 1,
                ],
                'visuales' => [
                    'type' => 'array',
                    'description' => 'Lista opcional de 0 a 4 gráficos, diagramas, mapas conceptuales, tablas comparativas o ilustraciones SVG que se incrustarán en el PDF del taller (nunca en descripcion).',
                    'maxItems' => VisualizacionPdfIaService::MAX_VISUALES_TALLER,
                    'items' => VisualizacionPdfIaService::esquemaEspecificacionVisual(),
                ],
            ],
            'required' => ['tipo', 'titulo', 'descripcion', 'contenido_documento'],
            'additionalProperties' => false,
        ];
    }

    public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
    {
        throw new LogicException('Esta herramienta de escritura requiere confirmación explícita en dos pasos.');
    }

    public function prepararPropuesta(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
    {
        $grupo = $this->resolverGrupoPropio($docente, $argumentos, $conversacion);

        $tipo = mb_strtolower(trim((string) ($argumentos['tipo'] ?? '')), 'UTF-8');

        if (! in_array($tipo, IaBorradorTaller::TIPOS_PERMITIDOS, true)) {
            throw ValidationException::withMessages([
                'tipo' => 'El tipo debe ser taller, proyecto, actividad u otro (nunca quiz ni parcial).',
            ]);
        }

        $tipoPersonalizado = null;

        if ($tipo === IaBorradorTaller::TIPO_OTRO) {
            $personalizado = trim((string) ($argumentos['tipo_personalizado'] ?? ''));

            if ($personalizado === '') {
                throw ValidationException::withMessages([
                    'tipo_personalizado' => 'Debes especificar el tipo personalizado cuando seleccionas otro.',
                ]);
            }

            if (mb_strlen($personalizado, 'UTF-8') > 100) {
                throw ValidationException::withMessages([
                    'tipo_personalizado' => 'El tipo personalizado admite hasta 100 caracteres.',
                ]);
            }

            $normalizado = mb_strtolower((string) preg_replace('/\s+/u', ' ', $personalizado), 'UTF-8');

            if (in_array($normalizado, ['quiz', 'parcial'], true)) {
                throw ValidationException::withMessages([
                    'tipo_personalizado' => 'Quiz y Parcial deben crearse en el módulo de Quiz / Parciales, no como borrador de taller.',
                ]);
            }

            $tipoPersonalizado = $personalizado;
        }

        $titulo = trim((string) ($argumentos['titulo'] ?? ''));

        if ($titulo === '' || mb_strlen($titulo, 'UTF-8') > 255) {
            throw ValidationException::withMessages([
                'titulo' => 'El título es obligatorio y admite hasta 255 caracteres.',
            ]);
        }

        $descripcionBruta = trim((string) ($argumentos['descripcion'] ?? ''));
        $descripcionSinVisuales = $this->eliminarBloquesVisualesDeTexto($descripcionBruta);
        $contenidoDocumento = trim((string) ($argumentos['contenido_documento'] ?? ''));

        if ($descripcionBruta !== '' && mb_strlen($descripcionBruta, 'UTF-8') > 15000) {
            throw ValidationException::withMessages([
                'descripcion' => 'La descripción o instrucciones breves admiten hasta 15000 caracteres.',
            ]);
        }

        if ($contenidoDocumento !== '' && mb_strlen($contenidoDocumento, 'UTF-8') > 30000) {
            throw ValidationException::withMessages([
                'contenido_documento' => 'El contenido del documento PDF del taller admite hasta 30000 caracteres.',
            ]);
        }

        if ($contenidoDocumento !== '') {
            $descripcion = $this->condensarDescripcionBreveIa($descripcionSinVisuales, $contenidoDocumento);
        } else {
            if ($descripcionBruta === '') {
                throw ValidationException::withMessages([
                    'contenido_documento' => 'Debes incluir el contenido del documento del taller o una descripción válida.',
                ]);
            }

            $contenidoDocumento = $descripcionBruta;

            if ($this->pareceContenidoExtensoTaller($descripcionSinVisuales) || $descripcionSinVisuales !== $descripcionBruta) {
                $descripcion = $this->condensarDescripcionBreveIa($descripcionSinVisuales, $contenidoDocumento);
            } else {
                $descripcion = $this->colapsarEspacios($descripcionSinVisuales);
            }
        }

        $visualesAnexados = $this->validarYSerializarVisuales($argumentos['visuales'] ?? null);

        if ($visualesAnexados !== []) {
            $contenidoConVisuales = trim($contenidoDocumento)."\n\n".implode("\n\n", $visualesAnexados);

            if (mb_strlen($contenidoConVisuales, 'UTF-8') > 30000) {
                throw ValidationException::withMessages([
                    'visuales' => 'El documento del taller junto con los recursos visuales excede el límite de 30000 caracteres.',
                ]);
            }

            $contenidoDocumento = $contenidoConVisuales;
        }

        $visualesCount = $this->visualizacionService->contarVisualesEnContenido($contenidoDocumento);

        $fechaLimite = $this->validarFechaOpcional($argumentos['fecha_limite'] ?? null);
        $horaLimite = $this->validarHoraOpcional($argumentos['hora_limite'] ?? null);
        $evaluacionId = $this->parsearEnteroOpcional($argumentos, 'evaluacion_id');

        if ($evaluacionId !== null) {
            $evaluacion = Evaluacion::query()
                ->where('grupo_id', $grupo->id)
                ->where('tipo', $tipo)
                ->whereNull('actividad_id')
                ->whereDoesntHave('evaluacionDigital')
                ->whereKey($evaluacionId)
                ->first();

            if ($evaluacion === null) {
                throw ValidationException::withMessages([
                    'evaluacion_id' => 'La evaluación seleccionada no pertenece al grupo, no coincide con la categoría o ya está ocupada/vinculada a una evaluación digital.',
                ]);
            }
        }

        $porcentaje = $this->parsearPorcentajeOpcional($argumentos['porcentaje'] ?? null);

        if ($porcentaje !== null) {
            $porcentaje = $this->ponderacionService->validarPorcentaje(
                $grupo,
                $porcentaje,
                $evaluacionId
            );
        }

        $guiaEstudioId = $this->parsearEnteroOpcional($argumentos, 'guia_estudio_id');

        if ($guiaEstudioId !== null) {
            $guia = GuiaEstudio::query()->find($guiaEstudioId);

            if ($guia === null) {
                throw (new ModelNotFoundException)->setModel(GuiaEstudio::class, [$guiaEstudioId]);
            }

            if ((int) $guia->docente_id !== (int) $docente->id) {
                throw new AuthorizationException('No tienes autorización para usar la guía de estudio indicada.');
            }
        }

        $parametrosValidados = [
            'grupo_id' => (int) $grupo->id,
            'tipo' => $tipo,
            'tipo_personalizado' => $tipoPersonalizado,
            'titulo' => $titulo,
            'descripcion' => $descripcion,
            'contenido_documento' => $contenidoDocumento,
            'porcentaje' => $porcentaje,
            'fecha_limite' => $fechaLimite,
            'hora_limite' => $horaLimite,
            'evaluacion_id' => $evaluacionId,
            'guia_estudio_id' => $guiaEstudioId,
        ];

        $tipoEtiqueta = match ($tipo) {
            IaBorradorTaller::TIPO_TALLER => 'Taller',
            IaBorradorTaller::TIPO_PROYECTO => 'Proyecto',
            IaBorradorTaller::TIPO_ACTIVIDAD => 'Actividad',
            IaBorradorTaller::TIPO_OTRO => $tipoPersonalizado ?? 'Otro',
            default => ucfirst($tipo),
        };

        $resumenDocente = [
            'accion' => 'Crear borrador de taller (tabla independiente)',
            'grupo_id' => (int) $grupo->id,
            'materia' => (string) ($grupo->materia?->nombre ?? 'Sin materia'),
            'semestre' => (int) $grupo->semestre,
            'anio' => (int) $grupo->anio,
            'tipo' => $tipo,
            'tipo_etiqueta' => $tipoEtiqueta,
            'titulo' => $titulo,
            'descripcion_resumen' => mb_substr($descripcion, 0, self::MAX_DESCRIPCION_BREVE, 'UTF-8'),
            'contenido_documento_resumen' => mb_substr($contenidoDocumento, 0, 320, 'UTF-8'),
            'genera_pdf' => true,
            'visuales_count' => $visualesCount,
            'porcentaje' => $porcentaje,
            'fecha_limite' => $fechaLimite,
            'hora_limite' => $horaLimite,
            'evaluacion_id' => $evaluacionId,
            'guia_estudio_id' => $guiaEstudioId,
            'estado_destino' => IaBorradorTaller::ESTADO_BORRADOR,
            'nota_seguridad' => 'Se creará como borrador con documento PDF independiente (invisible para estudiantes); no aparecerá en Actividades hasta que tú lo publiques explícitamente.',
        ];

        return [
            'resumen_docente' => $resumenDocente,
            'parametros_validados' => $parametrosValidados,
        ];
    }

    public function ejecutarConfirmada(Docente $docente, array $parametrosValidados, ?IaConversacion $conversacion = null): array
    {
        $revalidado = $this->prepararPropuesta($docente, $parametrosValidados, $conversacion);
        $datos = $revalidado['parametros_validados'];

        if (Auth::check() && (int) Auth::id() !== (int) $docente->user_id) {
            throw new AuthorizationException('El usuario autenticado no coincide con el docente propietario.');
        }

        $grupo = Grupo::query()->findOrFail($datos['grupo_id']);

        if ((int) $grupo->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('No tienes autorización para crear borradores en este grupo.');
        }

        $borrador = $this->actividadesService->crearBorradorIa($docente, $grupo, [
            'conversacion_id' => $conversacion?->id,
            'guia_estudio_id' => $datos['guia_estudio_id'],
            'evaluacion_id' => $datos['evaluacion_id'],
            'tipo' => $datos['tipo'],
            'tipo_personalizado' => $datos['tipo_personalizado'],
            'titulo' => $datos['titulo'],
            'descripcion' => $datos['descripcion'],
            'contenido_documento' => $datos['contenido_documento'],
            'porcentaje' => $datos['porcentaje'],
            'fecha_limite' => $datos['fecha_limite'],
            'hora_limite' => $datos['hora_limite'],
        ]);

        return [
            'borrador_taller_id' => (int) $borrador->id,
            'estado' => (string) $borrador->estado,
            'tipo' => $borrador->tipoFinal(),
            'titulo' => (string) $borrador->titulo,
            'grupo_id' => (int) $borrador->grupo_id,
            'archivo_pdf_disponible' => $borrador->tienePdf(),
            'url_ver_pdf' => $borrador->tienePdf()
                ? route('docente.borradores-talleres.ver', $borrador)
                : null,
            'url_descargar_pdf' => $borrador->tienePdf()
                ? route('docente.borradores-talleres.descargar', $borrador)
                : null,
            'url_borradores' => route('docente.grupo.actividades', ['grupoId' => $borrador->grupo_id]),
        ];
    }

    private function resolverGrupoPropio(Docente $docente, array $argumentos, ?IaConversacion $conversacion): Grupo
    {
        $grupoId = $this->parsearEnteroOpcional($argumentos, 'grupo_id');

        if ($grupoId === null) {
            $grupoId = $conversacion?->grupo_contexto_id;
        }

        if ($grupoId === null) {
            throw ValidationException::withMessages([
                'grupo_id' => 'Debes especificar el parámetro grupo_id o tener un grupo activo en la conversación.',
            ]);
        }

        $grupo = Grupo::query()
            ->with('materia:id,nombre')
            ->find($grupoId);

        if ($grupo === null) {
            throw (new ModelNotFoundException)->setModel(Grupo::class, [$grupoId]);
        }

        if ((int) $grupo->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('No tienes autorización para acceder al grupo solicitado.');
        }

        return $grupo;
    }

    private function parsearEnteroOpcional(array $argumentos, string $clave): ?int
    {
        if (! array_key_exists($clave, $argumentos) || $argumentos[$clave] === null || $argumentos[$clave] === '') {
            return null;
        }

        $valor = $argumentos[$clave];

        if (is_bool($valor) || (! is_int($valor) && ! (is_string($valor) && preg_match('/^-?\d+$/', trim($valor)) === 1))) {
            throw ValidationException::withMessages([
                $clave => "El parámetro {$clave} debe ser un número entero válido.",
            ]);
        }

        $entero = (int) $valor;

        if ($entero < 1) {
            throw ValidationException::withMessages([
                $clave => "El parámetro {$clave} debe ser mayor o igual a 1.",
            ]);
        }

        return $entero;
    }

    private function parsearPorcentajeOpcional(mixed $valor): ?float
    {
        if ($valor === null || (is_string($valor) && trim($valor) === '')) {
            return null;
        }

        if (is_bool($valor) || ! is_numeric($valor)) {
            throw ValidationException::withMessages([
                'porcentaje' => 'El porcentaje debe ser un número válido entre 0 y 100.',
            ]);
        }

        $numero = round((float) $valor, 2);

        if ($numero < 0 || $numero > 100) {
            throw ValidationException::withMessages([
                'porcentaje' => 'El porcentaje debe estar entre 0 % y 100 %.',
            ]);
        }

        return $numero;
    }

    private function validarFechaOpcional(mixed $valor): ?string
    {
        if ($valor === null || (is_string($valor) && trim($valor) === '')) {
            return null;
        }

        if (! is_string($valor)) {
            throw ValidationException::withMessages([
                'fecha_limite' => 'La fecha límite debe tener formato YYYY-MM-DD.',
            ]);
        }

        $fecha = trim($valor);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
            throw ValidationException::withMessages([
                'fecha_limite' => 'La fecha límite debe tener formato YYYY-MM-DD.',
            ]);
        }

        $parseada = Carbon::createFromFormat('!Y-m-d', $fecha);

        if (! $parseada instanceof Carbon || $parseada->format('Y-m-d') !== $fecha) {
            throw ValidationException::withMessages([
                'fecha_limite' => 'La fecha límite indicada no es válida en el calendario.',
            ]);
        }

        return $fecha;
    }

    private function validarHoraOpcional(mixed $valor): ?string
    {
        if ($valor === null || (is_string($valor) && trim($valor) === '')) {
            return null;
        }

        if (! is_string($valor)) {
            throw ValidationException::withMessages([
                'hora_limite' => 'La hora límite debe tener formato HH:MM.',
            ]);
        }

        $hora = trim($valor);

        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $hora) !== 1) {
            throw ValidationException::withMessages([
                'hora_limite' => 'La hora límite debe tener formato HH:MM (24 horas).',
            ]);
        }

        return substr($hora, 0, 5);
    }

    private function condensarDescripcionBreveIa(string $descripcionBruta, string $contenidoDocumento): string
    {
        $descripcionBruta = trim($descripcionBruta);

        if ($descripcionBruta === '') {
            return ActividadesService::DESCRIPCION_DEFECTO_PDF;
        }

        $descNormalizada = $this->colapsarEspacios($descripcionBruta);
        $docNormalizado = $this->colapsarEspacios($contenidoDocumento);

        $tieneEstructura = $this->tieneEstructuraDeTaller($descripcionBruta);
        $coincideConDocumento = $docNormalizado !== ''
            && mb_strlen($descNormalizada, 'UTF-8') > 120
            && (
                $descNormalizada === $docNormalizado
                || str_starts_with($docNormalizado, $descNormalizada)
            );

        if ($tieneEstructura || $coincideConDocumento) {
            $introduccion = $this->extraerIntroduccionLimpia($descripcionBruta);

            if ($introduccion !== null) {
                return $introduccion;
            }

            return ActividadesService::DESCRIPCION_DEFECTO_PDF;
        }

        return $this->recortarTextoBreve($descNormalizada, self::MAX_DESCRIPCION_BREVE);
    }

    private function pareceContenidoExtensoTaller(string $texto): bool
    {
        if (mb_strlen($this->colapsarEspacios($texto), 'UTF-8') > self::MAX_DESCRIPCION_BREVE) {
            return true;
        }

        return $this->tieneEstructuraDeTaller($texto);
    }

    private function tieneEstructuraDeTaller(string $texto): bool
    {
        if (preg_match('/^\s{0,3}#{1,3}\s+\S/mu', $texto) === 1) {
            return true;
        }

        if (preg_match_all('/^\s*\d{1,2}[\.\)]\s+\S/mu', $texto) >= 2) {
            return true;
        }

        if (preg_match('/(?:\A|\s)1[\.\)]\s+\S.+\s2[\.\)]\s+\S/su', $texto) === 1) {
            return true;
        }

        if (preg_match_all('/^\s*(?:[-*•])\s+\S/mu', $texto) >= 2) {
            return true;
        }

        return false;
    }

    private function extraerIntroduccionLimpia(string $descripcionBruta): ?string
    {
        if (preg_match('/^\s*(?:#{1,3}\s+\S|\d{1,2}[\.\)]\s+\S|[-*•]\s+\S)/mu', $descripcionBruta, $coincidencia, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $offset = (int) $coincidencia[0][1];

        if ($offset <= 0) {
            return null;
        }

        $prefijo = $this->colapsarEspacios(substr($descripcionBruta, 0, $offset));

        if ($prefijo === '') {
            return null;
        }

        $longitud = mb_strlen($prefijo, 'UTF-8');

        if ($longitud < 15 || $longitud > self::MAX_DESCRIPCION_BREVE) {
            return null;
        }

        if (
            str_contains($prefijo, '¿')
            || str_contains($prefijo, '?')
            || str_contains($prefijo, '**')
            || str_ends_with($prefijo, ':')
            || preg_match('/^(?:#{1,3}\s|\d{1,2}[\.\)]\s|[-*•]\s)/u', $prefijo) === 1
        ) {
            return null;
        }

        if (preg_match('/^(?:taller|actividad|proyecto|gu[ií]a|objetivos?|ejercicios?|preguntas?|instrucciones|consignas?|criterios?|introducci[oó]n|secci[oó]n|parte|unidad|tema)\b[^.!?]*$/iu', $prefijo) === 1) {
            return null;
        }

        return $prefijo;
    }

    private function colapsarEspacios(string $texto): string
    {
        return trim((string) (preg_replace('/\s+/u', ' ', $texto) ?? $texto));
    }

    private function recortarTextoBreve(string $texto, int $maxLongitud): string
    {
        if (mb_strlen($texto, 'UTF-8') <= $maxLongitud) {
            return $texto;
        }

        $ventana = mb_substr($texto, 0, $maxLongitud + 1, 'UTF-8');

        if (preg_match('/^(.+[.!?])\s/u', $ventana, $matchOracion) === 1) {
            $oracion = trim($matchOracion[1]);

            if (mb_strlen($oracion, 'UTF-8') >= 80 && mb_strlen($oracion, 'UTF-8') <= $maxLongitud) {
                return $oracion;
            }
        }

        $limiteSinPuntos = max(1, $maxLongitud - 3);
        $base = mb_substr($texto, 0, $limiteSinPuntos, 'UTF-8');
        $ultimoEspacio = mb_strrpos($base, ' ', 0, 'UTF-8');

        if ($ultimoEspacio !== false && $ultimoEspacio >= 40) {
            $base = mb_substr($base, 0, $ultimoEspacio, 'UTF-8');
        }

        $base = rtrim($base, " \t\n\r\0\x0B,;:-");

        return $base.'...';
    }

    /**
     * @return array<int, string>
     */
    private function validarYSerializarVisuales(mixed $visualesRaw): array
    {
        if ($visualesRaw === null || $visualesRaw === []) {
            return [];
        }

        if (! is_array($visualesRaw)) {
            throw ValidationException::withMessages([
                'visuales' => 'El parámetro visuales debe ser una lista de especificaciones visuales.',
            ]);
        }

        if (count($visualesRaw) > VisualizacionPdfIaService::MAX_VISUALES_TALLER) {
            throw ValidationException::withMessages([
                'visuales' => 'Un taller admite como máximo '.VisualizacionPdfIaService::MAX_VISUALES_TALLER.' recursos visuales.',
            ]);
        }

        $bloques = [];

        foreach (array_values($visualesRaw) as $indice => $spec) {
            $numero = $indice + 1;

            if (! is_array($spec)) {
                throw ValidationException::withMessages([
                    'visuales' => "El recurso visual {$numero} debe ser un objeto con tipo y título válidos.",
                ]);
            }

            $normalizada = $this->visualizacionService->normalizarEspecificacion($spec);

            if ($normalizada === null) {
                throw ValidationException::withMessages([
                    'visuales' => "El recurso visual {$numero} no tiene una estructura o contenido seguro válido.",
                ]);
            }

            $bloque = $this->visualizacionService->serializarBloqueVisual($normalizada);

            if ($bloque !== '') {
                $bloques[] = $bloque;
            }
        }

        return $bloques;
    }

    private function eliminarBloquesVisualesDeTexto(string $texto): string
    {
        $sinBloques = preg_replace('/```visual-ia\b.*?```/is', '', $texto);

        return trim((string) ($sinBloques ?? $texto));
    }
}
