<?php

namespace App\Services\Ia\Herramientas\Escritura;

use App\Models\Docente;
use App\Models\Grupo;
use App\Models\GuiaEstudio;
use App\Models\IaAccionPendiente;
use App\Models\IaConversacion;
use App\Services\GuiaEstudioService;
use App\Services\Ia\Herramientas\HerramientaEscrituraIaInterface;
use App\Services\Ia\TemarioGuiaEstudioService;
use App\Services\Ia\VisualizacionPdfIaService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use LogicException;

class CrearBorradorGuiaEstudioTool implements HerramientaEscrituraIaInterface
{
    public const MAX_DESCRIPCION_BREVE = 400;

    private readonly VisualizacionPdfIaService $visualizacionService;

    private readonly TemarioGuiaEstudioService $temarioService;

    public function __construct(
        private readonly GuiaEstudioService $guiaEstudioService,
        ?VisualizacionPdfIaService $visualizacionService = null,
        ?TemarioGuiaEstudioService $temarioService = null,
    ) {
        $this->visualizacionService = $visualizacionService ?? new VisualizacionPdfIaService;
        $this->temarioService = $temarioService ?? new TemarioGuiaEstudioService;
    }

    public function nombre(): string
    {
        return 'crear_borrador_guia_estudio';
    }

    public function descripcion(): string
    {
        return 'Prepara una propuesta para crear una NUEVA guía de estudio en formato PDF (siempre en estado borrador, invisible para estudiantes) y generar automáticamente su temario estructurado. Úsala SOLO para crear una guía completamente nueva; NUNCA la uses para modificar, ampliar, agregar o quitar contenido de una guía ya existente (usa editar_borrador_guia_estudio o eliminar_contenido_guia_estudio con su guia_estudio_id).';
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
            'tema',
            'descripcion',
            'contenido_documento',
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
                'titulo' => [
                    'type' => 'string',
                    'description' => 'Título de la guía de estudio (máximo 255 caracteres).',
                    'maxLength' => 255,
                ],
                'tema' => [
                    'type' => 'string',
                    'description' => 'Tema o unidad de la guía (opcional; por defecto General, máximo 120 caracteres).',
                    'maxLength' => 120,
                ],
                'descripcion' => [
                    'type' => 'string',
                    'description' => 'Resumen breve opcional de la guía (máximo 400 caracteres) para mostrar en el listado y encabezado.',
                    'maxLength' => self::MAX_DESCRIPCION_BREVE,
                ],
                'contenido_documento' => [
                    'type' => 'string',
                    'description' => 'Contenido completo de la guía en texto o Markdown ligero (#, ##, ###, listas y párrafos) para generar el PDF (máximo 30000 caracteres).',
                    'maxLength' => GuiaEstudioService::MAX_CONTENIDO_DOCUMENTO,
                ],
                'visuales' => [
                    'type' => 'array',
                    'description' => 'Lista opcional de 0 a 4 gráficos, diagramas, mapas conceptuales, tablas comparativas o ilustraciones SVG seguras que se incrustarán en el PDF de la guía.',
                    'maxItems' => VisualizacionPdfIaService::MAX_VISUALES_TALLER,
                    'items' => VisualizacionPdfIaService::esquemaEspecificacionVisual(),
                ],
                'enlaces' => [
                    'type' => 'array',
                    'description' => 'Lista opcional de 0 a 10 URLs complementarias con esquema http:// o https://.',
                    'maxItems' => GuiaEstudioService::MAX_ENLACES,
                    'items' => [
                        'type' => 'string',
                        'maxLength' => 1000,
                    ],
                ],
                'temario' => [
                    'type' => 'object',
                    'description' => 'Temario estructurado opcional de la guía (resumen, enfoque y unidades con sus temas). Si se omite, el sistema lo deriva automáticamente desde contenido_documento.',
                    'properties' => [
                        'resumen' => [
                            'type' => 'string',
                            'description' => 'Resumen breve opcional del temario (máximo 500 caracteres).',
                            'maxLength' => TemarioGuiaEstudioService::MAX_RESUMEN_CARACTERES,
                        ],
                        'enfoque' => [
                            'type' => 'string',
                            'description' => 'Enfoque pedagógico opcional del temario (máximo 200 caracteres).',
                            'maxLength' => TemarioGuiaEstudioService::MAX_ENFOQUE_CARACTERES,
                        ],
                        'unidades' => [
                            'type' => 'array',
                            'description' => 'Lista ordenada de 1 a 24 unidades o sesiones del temario.',
                            'minItems' => 1,
                            'maxItems' => TemarioGuiaEstudioService::MAX_UNIDADES,
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'titulo' => [
                                        'type' => 'string',
                                        'description' => 'Título de la unidad (1 a 180 caracteres).',
                                        'maxLength' => 180,
                                    ],
                                    'duracion_horas' => [
                                        'type' => 'integer',
                                        'description' => 'Duración estimada opcional en horas (1 a 200).',
                                        'minimum' => 1,
                                        'maximum' => 200,
                                    ],
                                    'temas' => [
                                        'type' => 'array',
                                        'description' => 'Lista de 1 a 15 temas concretos incluidos en la unidad.',
                                        'minItems' => 1,
                                        'maxItems' => TemarioGuiaEstudioService::MAX_TEMAS_POR_UNIDAD,
                                        'items' => [
                                            'type' => 'string',
                                            'maxLength' => 240,
                                        ],
                                    ],
                                ],
                                'required' => ['titulo', 'temas'],
                                'additionalProperties' => false,
                            ],
                        ],
                    ],
                    'required' => ['unidades'],
                    'additionalProperties' => false,
                ],
            ],
            'required' => ['titulo', 'contenido_documento'],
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

        $titulo = trim((string) ($argumentos['titulo'] ?? ''));

        if ($titulo === '' || mb_strlen($titulo, 'UTF-8') > 255) {
            throw ValidationException::withMessages([
                'titulo' => 'El título de la guía es obligatorio y admite hasta 255 caracteres.',
            ]);
        }

        $temaRaw = trim((string) ($argumentos['tema'] ?? ''));

        if (mb_strlen($temaRaw, 'UTF-8') > 120) {
            throw ValidationException::withMessages([
                'tema' => 'El tema admite hasta 120 caracteres.',
            ]);
        }

        $tema = $temaRaw !== '' ? $temaRaw : 'General';

        $descripcionRaw = trim((string) ($argumentos['descripcion'] ?? ''));
        $descripcion = $this->eliminarBloquesVisualesDeTexto($descripcionRaw);

        if (mb_strlen($descripcion, 'UTF-8') > self::MAX_DESCRIPCION_BREVE) {
            throw ValidationException::withMessages([
                'descripcion' => 'La descripción breve admite hasta '.self::MAX_DESCRIPCION_BREVE.' caracteres.',
            ]);
        }

        $contenidoDocumento = trim((string) ($argumentos['contenido_documento'] ?? ''));

        if ($contenidoDocumento === '') {
            throw ValidationException::withMessages([
                'contenido_documento' => 'Debes incluir el contenido completo de la guía de estudio.',
            ]);
        }

        if (mb_strlen($contenidoDocumento, 'UTF-8') > GuiaEstudioService::MAX_CONTENIDO_DOCUMENTO) {
            throw ValidationException::withMessages([
                'contenido_documento' => 'El contenido de la guía admite hasta '.GuiaEstudioService::MAX_CONTENIDO_DOCUMENTO.' caracteres.',
            ]);
        }

        $visualesAnexados = $this->validarYSerializarVisuales($argumentos['visuales'] ?? null);

        if ($visualesAnexados !== []) {
            $contenidoConVisuales = $contenidoDocumento."\n\n".implode("\n\n", $visualesAnexados);

            if (mb_strlen($contenidoConVisuales, 'UTF-8') > GuiaEstudioService::MAX_CONTENIDO_DOCUMENTO) {
                throw ValidationException::withMessages([
                    'visuales' => 'El documento de la guía junto con los recursos visuales excede el límite de '.GuiaEstudioService::MAX_CONTENIDO_DOCUMENTO.' caracteres.',
                ]);
            }

            $contenidoDocumento = $contenidoConVisuales;
        }

        $enlaces = $this->validarEnlaces($argumentos['enlaces'] ?? null);
        $visualesCount = $this->visualizacionService->contarVisualesEnContenido($contenidoDocumento);

        $contenidoHashActual = hash('sha256', $contenidoDocumento);
        $hashPrevio = isset($argumentos['temario_contenido_hash']) && is_string($argumentos['temario_contenido_hash'])
            ? $argumentos['temario_contenido_hash']
            : null;
        $contenidoEditadoPorDocente = $hashPrevio !== null && $hashPrevio !== $contenidoHashActual;

        $datosTemario = $this->resolverYValidarTemario(
            temarioRaw: $contenidoEditadoPorDocente ? null : ($argumentos['temario'] ?? null),
            contenidoDocumento: $contenidoDocumento,
            titulo: $titulo,
            tema: $tema,
            descripcion: $descripcion !== '' ? $descripcion : null,
        );

        $parametrosValidados = [
            'grupo_id' => (int) $grupo->id,
            'titulo' => $titulo,
            'tema' => $tema,
            'descripcion' => $descripcion !== '' ? $descripcion : null,
            'contenido_documento' => $contenidoDocumento,
            'enlaces' => $enlaces,
            'temario' => [
                'resumen' => $datosTemario['resumen'],
                'enfoque' => $datosTemario['enfoque'],
                'unidades' => $datosTemario['unidades'],
            ],
            'temario_contenido_hash' => $contenidoHashActual,
        ];

        $resumenDocente = [
            'accion' => 'Crear borrador de guía de estudio (PDF) y temario',
            'grupo_id' => (int) $grupo->id,
            'materia' => (string) ($grupo->materia?->nombre ?? 'Sin materia'),
            'semestre' => (int) $grupo->semestre,
            'anio' => (int) $grupo->anio,
            'titulo' => $titulo,
            'tema' => $tema,
            'descripcion_resumen' => $descripcion !== '' ? $descripcion : null,
            'contenido_documento_resumen' => mb_substr($contenidoDocumento, 0, 320, 'UTF-8'),
            'visuales_count' => $visualesCount,
            'enlaces_count' => count($enlaces),
            'estado_destino' => GuiaEstudio::ESTADO_BORRADOR,
            'genera_pdf' => true,
            'genera_temario' => true,
            'temario_unidades_count' => $datosTemario['unidades_count'],
            'temario_temas_count' => $datosTemario['temas_count'],
            'temario_horas_estimadas' => $datosTemario['horas_estimadas'],
            'nota_seguridad' => 'Se guardará siempre en estado borrador (invisible para estudiantes) con su PDF y temario generados automáticamente; nunca se publica hasta que tú la revises y publiques en Guías de Estudio.',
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
            throw new AuthorizationException('No tienes autorización para crear guías de estudio en este grupo.');
        }

        $guia = $this->guiaEstudioService->crearBorradorDesdeIa($docente, $grupo, [
            'titulo' => $datos['titulo'],
            'tema' => $datos['tema'],
            'descripcion' => $datos['descripcion'],
            'contenido_documento' => $datos['contenido_documento'],
            'enlaces' => $datos['enlaces'],
        ]);

        $temarioGuardado = null;

        if ($this->temarioService->tablaDisponible()) {
            $temarioDatos = is_array($datos['temario'] ?? null) ? $datos['temario'] : null;

            if ($temarioDatos === null || ! is_array($temarioDatos['unidades'] ?? null) || $temarioDatos['unidades'] === []) {
                $temarioDatos = $this->temarioService->construirTemarioDesdeContenidoMarkdown(
                    $datos['contenido_documento'],
                    $datos['titulo'],
                    $datos['tema'],
                    $datos['descripcion'],
                );
            }

            $temarioGuardado = $this->temarioService->guardarTemarioDesdeIa(
                docente: $docente,
                guia: $guia,
                unidadesRaw: $temarioDatos['unidades'],
                resumen: isset($temarioDatos['resumen']) && is_string($temarioDatos['resumen'])
                    ? $temarioDatos['resumen']
                    : null,
                enfoque: isset($temarioDatos['enfoque']) && is_string($temarioDatos['enfoque'])
                    ? $temarioDatos['enfoque']
                    : null,
                conversacion: $conversacion,
            );
        }

        return [
            'guia_estudio_id' => (int) $guia->id,
            'estado' => (string) $guia->estado,
            'titulo' => (string) $guia->titulo,
            'tema' => (string) $guia->tema,
            'grupo_id' => (int) $guia->grupo_id,
            'archivo_pdf_disponible' => $guia->tieneArchivo(),
            'url_ver_pdf' => $guia->tieneArchivo()
                ? route('docente.guias-estudio.ver', $guia)
                : null,
            'url_descargar_pdf' => $guia->tieneArchivo()
                ? route('docente.guias-estudio.descargar', $guia)
                : null,
            'url_guias' => route('docente.guias-estudio'),
            'temario_creado' => $temarioGuardado !== null,
            'temario_id' => $temarioGuardado !== null ? (int) $temarioGuardado->id : null,
            'temario_unidades_count' => $temarioGuardado !== null ? (int) $temarioGuardado->unidades_count : 0,
            'temario_temas_count' => $temarioGuardado !== null ? (int) $temarioGuardado->temas_count : 0,
            'temario_horas_estimadas' => $temarioGuardado?->horas_estimadas,
            'url_temario' => $temarioGuardado !== null
                ? $this->temarioService->urlTemario($guia)
                : null,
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
                'visuales' => 'Una guía admite como máximo '.VisualizacionPdfIaService::MAX_VISUALES_TALLER.' recursos visuales.',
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

    /**
     * @return array<int, string>
     */
    private function validarEnlaces(mixed $enlacesRaw): array
    {
        if ($enlacesRaw === null || $enlacesRaw === []) {
            return [];
        }

        if (! is_array($enlacesRaw)) {
            throw ValidationException::withMessages([
                'enlaces' => 'El parámetro enlaces debe ser una lista de URLs válidas.',
            ]);
        }

        $enlacesLimpios = [];

        foreach (array_values($enlacesRaw) as $indice => $raw) {
            if (! is_scalar($raw)) {
                throw ValidationException::withMessages([
                    "enlaces.{$indice}" => 'Cada enlace debe ser una URL válida.',
                ]);
            }

            $url = trim((string) $raw);

            if ($url === '') {
                continue;
            }

            if (mb_strlen($url, 'UTF-8') > 1000) {
                throw ValidationException::withMessages([
                    "enlaces.{$indice}" => 'Cada URL puede tener hasta 1000 caracteres.',
                ]);
            }

            $esValida = filter_var($url, FILTER_VALIDATE_URL) !== false;
            $esquema = mb_strtolower((string) parse_url($url, PHP_URL_SCHEME), 'UTF-8');
            $host = trim((string) parse_url($url, PHP_URL_HOST));

            if (! $esValida || ! in_array($esquema, ['http', 'https'], true) || $host === '') {
                throw ValidationException::withMessages([
                    "enlaces.{$indice}" => 'Cada enlace debe ser una URL válida con esquema http:// o https://.',
                ]);
            }

            if (! in_array($url, $enlacesLimpios, true)) {
                $enlacesLimpios[] = $url;
            }
        }

        if (count($enlacesLimpios) > GuiaEstudioService::MAX_ENLACES) {
            throw ValidationException::withMessages([
                'enlaces' => 'Puedes incluir como máximo '.GuiaEstudioService::MAX_ENLACES.' enlaces por guía.',
            ]);
        }

        return $enlacesLimpios;
    }

    /**
     * @return array{
     *     unidades: array<int, array{numero: int, titulo: string, duracion_horas: ?int, temas: array<int, string>, completado: bool}>,
     *     unidades_count: int,
     *     temas_count: int,
     *     horas_estimadas: ?int,
     *     resumen: ?string,
     *     enfoque: ?string
     * }
     *
     * @throws ValidationException
     */
    private function resolverYValidarTemario(
        mixed $temarioRaw,
        string $contenidoDocumento,
        string $titulo,
        string $tema,
        ?string $descripcion,
    ): array {
        if ($temarioRaw !== null && ! is_array($temarioRaw)) {
            throw ValidationException::withMessages([
                'temario' => 'El parámetro temario debe ser un objeto con unidades válidas.',
            ]);
        }

        if (is_array($temarioRaw) && array_key_exists('unidades', $temarioRaw) && $temarioRaw['unidades'] !== null && $temarioRaw['unidades'] !== []) {
            if (! is_array($temarioRaw['unidades'])) {
                throw ValidationException::withMessages([
                    'temario.unidades' => 'Las unidades del temario deben ser una lista válida.',
                ]);
            }

            $resumenRaw = $temarioRaw['resumen'] ?? null;
            if ($resumenRaw !== null && ! is_string($resumenRaw)) {
                throw ValidationException::withMessages([
                    'temario.resumen' => 'El resumen del temario debe ser texto válido.',
                ]);
            }

            $enfoqueRaw = $temarioRaw['enfoque'] ?? null;
            if ($enfoqueRaw !== null && ! is_string($enfoqueRaw)) {
                throw ValidationException::withMessages([
                    'temario.enfoque' => 'El enfoque del temario debe ser texto válido.',
                ]);
            }

            return $this->temarioService->validarDatosTemario(
                unidadesRaw: $temarioRaw['unidades'],
                resumen: $resumenRaw,
                enfoque: $enfoqueRaw,
            );
        }

        $derivado = $this->temarioService->construirTemarioDesdeContenidoMarkdown(
            contenidoDocumento: $contenidoDocumento,
            tituloGuia: $titulo,
            temaGuia: $tema,
            descripcionGuia: $descripcion,
        );

        return $this->temarioService->validarDatosTemario(
            unidadesRaw: $derivado['unidades'],
            resumen: $derivado['resumen'],
            enfoque: $derivado['enfoque'],
        );
    }

    private function eliminarBloquesVisualesDeTexto(string $texto): string
    {
        $sinBloques = preg_replace('/```visual-ia\b.*?```/is', '', $texto);

        return trim((string) ($sinBloques ?? $texto));
    }
}
