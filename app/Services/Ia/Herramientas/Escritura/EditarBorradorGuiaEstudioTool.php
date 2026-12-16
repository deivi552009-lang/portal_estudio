<?php

namespace App\Services\Ia\Herramientas\Escritura;

use App\Models\Docente;
use App\Models\GuiaEstudio;
use App\Models\IaAccionPendiente;
use App\Models\IaConversacion;
use App\Services\GuiaEstudioService;
use App\Services\Ia\Herramientas\HerramientaEscrituraIaInterface;
use App\Services\Ia\VisualizacionPdfIaService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;

class EditarBorradorGuiaEstudioTool implements HerramientaEscrituraIaInterface
{
    public const MAX_DESCRIPCION_BREVE = 400;

    private readonly VisualizacionPdfIaService $visualizacionService;

    public function __construct(
        private readonly GuiaEstudioService $guiaEstudioService,
        ?VisualizacionPdfIaService $visualizacionService = null,
    ) {
        $this->visualizacionService = $visualizacionService ?? new VisualizacionPdfIaService;
    }

    public function nombre(): string
    {
        return 'editar_borrador_guia_estudio';
    }

    public function descripcion(): string
    {
        return 'Prepara una propuesta para editar el contenido o metadatos de una guía de estudio propia EXISTENTE (en estado borrador O publicada), reemplazando el contenido o agregando nuevas secciones y regenerando su PDF en la MISMA guía sin crear una nueva, previa confirmación explícita del docente.';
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
                'guia_estudio_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador de la guía de estudio propia existente (en estado borrador o publicada) que se desea editar.',
                    'minimum' => 1,
                ],
                'modo_edicion' => [
                    'type' => 'string',
                    'description' => 'Modo de edición del contenido: reemplazar (por defecto) sustituye el documento completo; agregar anexa contenido al final o después de una sección.',
                    'enum' => [
                        GuiaEstudioService::MODO_EDICION_REEMPLAZAR,
                        GuiaEstudioService::MODO_EDICION_AGREGAR,
                    ],
                ],
                'titulo' => [
                    'type' => 'string',
                    'description' => 'Nuevo título opcional para la guía (máximo 255 caracteres).',
                    'maxLength' => 255,
                ],
                'tema' => [
                    'type' => 'string',
                    'description' => 'Nuevo tema opcional para la guía (máximo 120 caracteres).',
                    'maxLength' => 120,
                ],
                'descripcion' => [
                    'type' => 'string',
                    'description' => 'Nueva descripción breve opcional (máximo 400 caracteres).',
                    'maxLength' => self::MAX_DESCRIPCION_BREVE,
                ],
                'contenido_documento' => [
                    'type' => 'string',
                    'description' => 'Contenido nuevo completo (en modo reemplazar) o contenido adicional a insertar (en modo agregar), máximo 30000 caracteres.',
                    'maxLength' => GuiaEstudioService::MAX_CONTENIDO_DOCUMENTO,
                ],
                'despues_de_seccion' => [
                    'type' => 'string',
                    'description' => 'Solo para modo agregar: título del encabezado (#/##/###) después de cuya sección se insertará el contenido adicional.',
                    'maxLength' => 160,
                ],
                'visuales' => [
                    'type' => 'array',
                    'description' => 'Lista opcional de 0 a 4 especificaciones visuales vectoriales que se anexarán al contenido.',
                    'maxItems' => VisualizacionPdfIaService::MAX_VISUALES_TALLER,
                    'items' => VisualizacionPdfIaService::esquemaEspecificacionVisual(),
                ],
                'enlaces' => [
                    'type' => 'array',
                    'description' => 'Lista opcional de 0 a 10 URLs http:// o https:// que reemplazarán los enlaces actuales de la guía.',
                    'maxItems' => GuiaEstudioService::MAX_ENLACES,
                    'items' => [
                        'type' => 'string',
                        'maxLength' => 1000,
                    ],
                ],
            ],
            'required' => ['guia_estudio_id'],
            'additionalProperties' => false,
        ];
    }

    public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
    {
        throw new LogicException('Esta herramienta de escritura requiere confirmación explícita en dos pasos.');
    }

    public function prepararPropuesta(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
    {
        $guia = $this->resolverGuiaBorradorPropia($docente, $argumentos);

        $modoEdicion = mb_strtolower(
            trim((string) ($argumentos['modo_edicion'] ?? GuiaEstudioService::MODO_EDICION_REEMPLAZAR)),
            'UTF-8'
        );

        if (! in_array($modoEdicion, [
            GuiaEstudioService::MODO_EDICION_REEMPLAZAR,
            GuiaEstudioService::MODO_EDICION_AGREGAR,
        ], true)) {
            throw ValidationException::withMessages([
                'modo_edicion' => 'El modo de edición debe ser reemplazar o agregar.',
            ]);
        }

        $hayCambioTitulo = array_key_exists('titulo', $argumentos) && $argumentos['titulo'] !== null;
        $hayCambioTema = array_key_exists('tema', $argumentos) && $argumentos['tema'] !== null;
        $hayCambioDescripcion = array_key_exists('descripcion', $argumentos);
        $hayCambioEnlaces = array_key_exists('enlaces', $argumentos);
        $hayCambioContenido = array_key_exists('contenido_documento', $argumentos) && $argumentos['contenido_documento'] !== null;
        $visualesAnexados = $this->validarYSerializarVisuales($argumentos['visuales'] ?? null);

        $titulo = $hayCambioTitulo
            ? trim((string) $argumentos['titulo'])
            : (string) $guia->titulo;

        if ($titulo === '' || mb_strlen($titulo, 'UTF-8') > 255) {
            throw ValidationException::withMessages([
                'titulo' => 'El título de la guía es obligatorio y admite hasta 255 caracteres.',
            ]);
        }

        $temaRaw = $hayCambioTema
            ? trim((string) $argumentos['tema'])
            : (string) $guia->tema;

        if (mb_strlen($temaRaw, 'UTF-8') > 120) {
            throw ValidationException::withMessages([
                'tema' => 'El tema admite hasta 120 caracteres.',
            ]);
        }

        $tema = $temaRaw !== '' ? $temaRaw : 'General';

        $descripcion = $hayCambioDescripcion
            ? $this->eliminarBloquesVisualesDeTexto(trim((string) ($argumentos['descripcion'] ?? '')))
            : trim((string) ($guia->descripcion ?? ''));

        if (mb_strlen($descripcion, 'UTF-8') > self::MAX_DESCRIPCION_BREVE) {
            throw ValidationException::withMessages([
                'descripcion' => 'La descripción breve admite hasta '.self::MAX_DESCRIPCION_BREVE.' caracteres.',
            ]);
        }

        $enlaces = $hayCambioEnlaces
            ? $this->validarEnlaces($argumentos['enlaces'])
            : $guia->enlacesLista();

        $contenidoEntrada = $hayCambioContenido
            ? trim((string) $argumentos['contenido_documento'])
            : '';

        if ($visualesAnexados !== []) {
            $bloqueVisuales = implode("\n\n", $visualesAnexados);
            $contenidoEntrada = $contenidoEntrada !== ''
                ? $contenidoEntrada."\n\n".$bloqueVisuales
                : $bloqueVisuales;
        }

        $despuesDeSeccion = trim((string) ($argumentos['despues_de_seccion'] ?? ''));

        if ($despuesDeSeccion !== '' && mb_strlen($despuesDeSeccion, 'UTF-8') > 160) {
            throw ValidationException::withMessages([
                'despues_de_seccion' => 'El nombre de la sección admite hasta 160 caracteres.',
            ]);
        }

        $contenidoActualGuia = trim((string) ($guia->contenido_documento ?? ''));
        $contenidoBaseRecuperado = null;

        if ($modoEdicion === GuiaEstudioService::MODO_EDICION_AGREGAR) {
            if ($contenidoEntrada === '') {
                throw ValidationException::withMessages([
                    'contenido_documento' => 'En modo agregar debes proporcionar contenido_documento o visuales para anexar a la guía.',
                ]);
            }

            if ($contenidoActualGuia === '') {
                $contenidoBaseRecuperado = $this->intentarInicializarDesdeTextoPlano($guia);

                if ($contenidoBaseRecuperado === null && $despuesDeSeccion !== '') {
                    throw ValidationException::withMessages([
                        'contenido_documento' => 'Esta guía borrador no tiene contenido estructurado previo; proporciona contenido_documento completo en modo reemplazar.',
                    ]);
                }
            }

            $baseEfectiva = $contenidoActualGuia !== ''
                ? $contenidoActualGuia
                : (string) ($contenidoBaseRecuperado ?? '');

            $contenidoResultantePreview = $despuesDeSeccion !== ''
                ? $this->guiaEstudioService->insertarContenidoDespuesDeSeccion($baseEfectiva, $contenidoEntrada, $despuesDeSeccion)
                : ($baseEfectiva !== '' ? $baseEfectiva."\n\n".$contenidoEntrada : $contenidoEntrada);

            if (mb_strlen($contenidoResultantePreview, 'UTF-8') > GuiaEstudioService::MAX_CONTENIDO_DOCUMENTO) {
                throw ValidationException::withMessages([
                    'contenido_documento' => 'El contenido resultante supera el límite de '.GuiaEstudioService::MAX_CONTENIDO_DOCUMENTO.' caracteres.',
                ]);
            }

            $contenidoParaParametro = $contenidoEntrada;
        } else {
            if ($contenidoEntrada === '') {
                if ($contenidoActualGuia === '') {
                    throw ValidationException::withMessages([
                        'contenido_documento' => 'Esta guía borrador no tiene contenido editable previo; debes indicar contenido_documento.',
                    ]);
                }

                $contenidoParaParametro = $contenidoActualGuia;
            } else {
                if (mb_strlen($contenidoEntrada, 'UTF-8') > GuiaEstudioService::MAX_CONTENIDO_DOCUMENTO) {
                    throw ValidationException::withMessages([
                        'contenido_documento' => 'El contenido de la guía admite hasta '.GuiaEstudioService::MAX_CONTENIDO_DOCUMENTO.' caracteres.',
                    ]);
                }

                $contenidoParaParametro = $contenidoEntrada;
            }

            $contenidoResultantePreview = $contenidoParaParametro;
        }

        $huboCambioReal = $titulo !== (string) $guia->titulo
            || $tema !== (string) $guia->tema
            || ($descripcion !== '' ? $descripcion : null) !== ($guia->descripcion !== null && trim((string) $guia->descripcion) !== '' ? trim((string) $guia->descripcion) : null)
            || ($hayCambioEnlaces && $enlaces !== $guia->enlacesLista())
            || $visualesAnexados !== []
            || ($modoEdicion === GuiaEstudioService::MODO_EDICION_AGREGAR && $contenidoEntrada !== '')
            || ($modoEdicion === GuiaEstudioService::MODO_EDICION_REEMPLAZAR && $contenidoParaParametro !== $contenidoActualGuia);

        if (! $huboCambioReal) {
            throw ValidationException::withMessages([
                'guia_estudio_id' => 'Debes proponer al menos un cambio real en el título, tema, descripción, enlaces o contenido de la guía.',
            ]);
        }

        $visualesCount = $this->visualizacionService->contarVisualesEnContenido($contenidoResultantePreview);

        $parametrosValidados = [
            'guia_estudio_id' => (int) $guia->id,
            'modo_edicion' => $modoEdicion,
            'titulo' => $titulo,
            'tema' => $tema,
            'descripcion' => $descripcion !== '' ? $descripcion : null,
            'contenido_documento' => $contenidoParaParametro,
            'despues_de_seccion' => $despuesDeSeccion !== '' ? $despuesDeSeccion : null,
            'enlaces' => $enlaces,
        ];

        if ($contenidoBaseRecuperado !== null) {
            $parametrosValidados['contenido_base'] = $contenidoBaseRecuperado;
        }

        $esPublicada = $guia->estado === GuiaEstudio::ESTADO_PUBLICADA;

        $resumenDocente = [
            'accion' => $esPublicada
                ? 'Editar guía de estudio publicada (PDF)'
                : 'Editar borrador de guía de estudio (PDF)',
            'guia_estudio_id' => (int) $guia->id,
            'grupo_id' => (int) $guia->grupo_id,
            'materia' => (string) ($guia->grupo?->materia?->nombre ?? 'Sin materia'),
            'semestre' => $guia->grupo?->semestre,
            'anio' => $guia->grupo?->anio,
            'modo_edicion' => $modoEdicion,
            'despues_de_seccion' => $despuesDeSeccion !== '' ? $despuesDeSeccion : null,
            'titulo' => $titulo,
            'tema' => $tema,
            'descripcion_resumen' => $descripcion !== '' ? $descripcion : null,
            'contenido_documento_resumen' => mb_substr($contenidoParaParametro, 0, 320, 'UTF-8'),
            'visuales_count' => $visualesCount,
            'enlaces_count' => count($enlaces),
            'estado_destino' => (string) $guia->estado,
            'genera_pdf' => true,
            'nota_seguridad' => $esPublicada
                ? 'Esta guía ya está publicada. Al confirmar se actualizará y regenerará su PDF en la misma guía sin crear una nueva, manteniendo su publicación activa.'
                : 'Se actualizará únicamente este borrador y se regenerará su PDF en la misma guía (permanece invisible para estudiantes hasta que tú la publiques).',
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

        $guia = $this->resolverGuiaBorradorPropia($docente, ['guia_estudio_id' => $datos['guia_estudio_id']]);

        $payload = [
            'modo_edicion' => $datos['modo_edicion'],
            'titulo' => $datos['titulo'],
            'tema' => $datos['tema'],
            'descripcion' => $datos['descripcion'],
            'contenido_documento' => $datos['contenido_documento'],
            'enlaces' => $datos['enlaces'],
        ];

        if (! empty($datos['despues_de_seccion'])) {
            $payload['despues_de_seccion'] = $datos['despues_de_seccion'];
        }

        if (! empty($datos['contenido_base'])) {
            $payload['contenido_base'] = $datos['contenido_base'];
        }

        $actualizada = $this->guiaEstudioService->editarContenidoBorrador($guia, $docente, $payload);

        return [
            'guia_estudio_id' => (int) $actualizada->id,
            'estado' => (string) $actualizada->estado,
            'titulo' => (string) $actualizada->titulo,
            'tema' => (string) $actualizada->tema,
            'url_ver_pdf' => $actualizada->tieneArchivo()
                ? route('docente.guias-estudio.ver', $actualizada)
                : null,
            'url_descargar_pdf' => $actualizada->tieneArchivo()
                ? route('docente.guias-estudio.descargar', $actualizada)
                : null,
            'url_guias' => route('docente.guias-estudio'),
        ];
    }

    private function resolverGuiaBorradorPropia(Docente $docente, array $argumentos): GuiaEstudio
    {
        $guiaId = $this->parsearEnteroRequerido($argumentos, 'guia_estudio_id');

        $guia = GuiaEstudio::query()
            ->with('grupo.materia:id,nombre')
            ->find($guiaId);

        if ($guia === null) {
            throw (new ModelNotFoundException)->setModel(GuiaEstudio::class, [$guiaId]);
        }

        if (
            (int) $guia->docente_id !== (int) $docente->id
            || (int) $guia->grupo?->docente_id !== (int) $docente->id
        ) {
            throw new AuthorizationException('No tienes autorización para editar esta guía de estudio.');
        }

        if (! in_array($guia->estado, [GuiaEstudio::ESTADO_BORRADOR, GuiaEstudio::ESTADO_PUBLICADA], true)) {
            throw ValidationException::withMessages([
                'guia_estudio_id' => 'No se pueden editar guías archivadas. Restáurala primero para modificarla.',
            ]);
        }

        return $guia;
    }

    private function intentarInicializarDesdeTextoPlano(GuiaEstudio $guia): ?string
    {
        if (Schema::hasTable('guia_estudio_extractos')) {
            $textoExtracto = trim((string) ($guia->extracto?->texto_extraido ?? ''));

            if ($textoExtracto !== '') {
                $sinMarcadores = preg_replace('/^\[\[PAGINA:\d+(?:\|IMAGENES:\d+)?\]\]\r?\n?/mu', '', $textoExtracto);
                $limpio = trim((string) preg_replace("/\n{3,}/", "\n\n", (string) ($sinMarcadores ?? $textoExtracto)));

                if ($limpio !== '') {
                    return mb_substr($limpio, 0, GuiaEstudioService::MAX_CONTENIDO_DOCUMENTO, 'UTF-8');
                }
            }
        }

        if (
            $guia->tieneArchivo()
            && mb_strtolower((string) $guia->archivo_extension, 'UTF-8') === 'txt'
            && Storage::disk('public')->exists((string) $guia->archivo)
        ) {
            $textoArchivo = trim((string) Storage::disk('public')->get((string) $guia->archivo));

            if ($textoArchivo !== '') {
                return mb_substr($textoArchivo, 0, GuiaEstudioService::MAX_CONTENIDO_DOCUMENTO, 'UTF-8');
            }
        }

        return null;
    }

    private function parsearEnteroRequerido(array $argumentos, string $clave): int
    {
        if (! array_key_exists($clave, $argumentos) || $argumentos[$clave] === null || $argumentos[$clave] === '') {
            throw ValidationException::withMessages([
                $clave => "El parámetro {$clave} es obligatorio.",
            ]);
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

    private function eliminarBloquesVisualesDeTexto(string $texto): string
    {
        $sinBloques = preg_replace('/```visual-ia\b.*?```/is', '', $texto);

        return trim((string) ($sinBloques ?? $texto));
    }
}
