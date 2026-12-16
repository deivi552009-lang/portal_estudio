<?php

namespace App\Services\Ia\Herramientas\Escritura;

use App\Models\Docente;
use App\Models\GuiaEstudio;
use App\Models\IaAccionPendiente;
use App\Models\IaConversacion;
use App\Services\GuiaEstudioService;
use App\Services\Ia\Herramientas\HerramientaEscrituraIaInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;

class EliminarContenidoGuiaEstudioTool implements HerramientaEscrituraIaInterface
{
    public const MAX_ITEMS_ELIMINAR = 10;

    public function __construct(
        private readonly GuiaEstudioService $guiaEstudioService,
    ) {}

    public function nombre(): string
    {
        return 'eliminar_contenido_guia_estudio';
    }

    public function descripcion(): string
    {
        return 'Prepara una propuesta para eliminar secciones específicas (por encabezado) y/o fragmentos textuales de una guía de estudio propia EXISTENTE (en estado borrador O publicada), regenerando su PDF en la MISMA guía sin crear una nueva, previa confirmación explícita del docente.';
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
        return [];
    }

    public function esquemaParametros(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'guia_estudio_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador de la guía de estudio propia existente (en estado borrador o publicada).',
                    'minimum' => 1,
                ],
                'secciones_a_eliminar' => [
                    'type' => 'array',
                    'description' => 'Lista opcional de 1 a 10 títulos de encabezados (#, ## o ###) cuyas secciones completas se retirarán de la guía.',
                    'minItems' => 1,
                    'maxItems' => self::MAX_ITEMS_ELIMINAR,
                    'items' => [
                        'type' => 'string',
                        'maxLength' => 160,
                    ],
                ],
                'fragmentos_a_eliminar' => [
                    'type' => 'array',
                    'description' => 'Lista opcional de 1 a 10 párrafos o fragmentos textuales exactos que se retirarán de la guía.',
                    'minItems' => 1,
                    'maxItems' => self::MAX_ITEMS_ELIMINAR,
                    'items' => [
                        'type' => 'string',
                        'maxLength' => 2000,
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
        $guia = $this->resolverGuiaBorradorEditablePropia($docente, $argumentos);

        $secciones = $this->validarListaTextos($argumentos['secciones_a_eliminar'] ?? null, 'secciones_a_eliminar', 160);
        $fragmentos = $this->validarListaTextos($argumentos['fragmentos_a_eliminar'] ?? null, 'fragmentos_a_eliminar', 2000);

        if ($secciones === [] && $fragmentos === []) {
            throw ValidationException::withMessages([
                'contenido' => 'Debes indicar al menos una sección en secciones_a_eliminar o un fragmento en fragmentos_a_eliminar.',
            ]);
        }

        $contenidoActual = trim((string) ($guia->contenido_documento ?? ''));
        $contenidoBaseRecuperado = null;

        if ($contenidoActual === '') {
            $contenidoBaseRecuperado = $this->intentarInicializarDesdeTextoPlano($guia);

            if ($contenidoBaseRecuperado === null) {
                throw ValidationException::withMessages([
                    'guia_estudio_id' => 'Esta guía no cuenta con contenido editable estructurado ni texto extraído para eliminar secciones o fragmentos.',
                ]);
            }

            $contenidoActual = $contenidoBaseRecuperado;
        }

        $vistaPrevia = $this->guiaEstudioService->aplicarEliminacionDeContenido(
            $contenidoActual,
            $secciones,
            $fragmentos
        );

        $parametrosValidados = [
            'guia_estudio_id' => (int) $guia->id,
            'secciones_a_eliminar' => $secciones,
            'fragmentos_a_eliminar' => $fragmentos,
        ];

        if ($contenidoBaseRecuperado !== null) {
            $parametrosValidados['contenido_base'] = $contenidoBaseRecuperado;
        }

        $esPublicada = $guia->estado === GuiaEstudio::ESTADO_PUBLICADA;

        $resumenDocente = [
            'accion' => $esPublicada
                ? 'Eliminar contenido de guía de estudio publicada'
                : 'Eliminar contenido de guía de estudio (borrador)',
            'guia_estudio_id' => (int) $guia->id,
            'titulo' => (string) $guia->titulo,
            'tema' => (string) $guia->tema,
            'materia' => (string) ($guia->grupo?->materia?->nombre ?? 'Sin materia'),
            'semestre' => $guia->grupo?->semestre,
            'anio' => $guia->grupo?->anio,
            'elementos_eliminados' => $vistaPrevia['elementos_eliminados'],
            'caracteres_antes' => mb_strlen($contenidoActual, 'UTF-8'),
            'caracteres_despues' => mb_strlen($vistaPrevia['contenido_resultante'], 'UTF-8'),
            'estado_destino' => (string) $guia->estado,
            'nota_seguridad' => $esPublicada
                ? 'Esta guía ya está publicada. Se eliminará únicamente el contenido listado y se regenerará su PDF en la misma guía sin crear una nueva.'
                : 'Se eliminará únicamente el contenido listado de este borrador y se regenerará su PDF en la misma guía. La guía permanecerá en estado borrador.',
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
        $elementosEliminados = (array) ($revalidado['resumen_docente']['elementos_eliminados'] ?? []);

        if (Auth::check() && (int) Auth::id() !== (int) $docente->user_id) {
            throw new AuthorizationException('El usuario autenticado no coincide con el docente propietario.');
        }

        $guia = $this->resolverGuiaBorradorEditablePropia($docente, ['guia_estudio_id' => $datos['guia_estudio_id']]);

        $payloadEliminar = [
            'modo_edicion' => GuiaEstudioService::MODO_EDICION_ELIMINAR,
            'secciones_a_eliminar' => $datos['secciones_a_eliminar'],
            'fragmentos_a_eliminar' => $datos['fragmentos_a_eliminar'],
        ];

        if (! empty($datos['contenido_base'])) {
            $payloadEliminar['contenido_base'] = $datos['contenido_base'];
        }

        $actualizada = $this->guiaEstudioService->editarContenidoBorrador($guia, $docente, $payloadEliminar);

        return [
            'guia_estudio_id' => (int) $actualizada->id,
            'estado' => (string) $actualizada->estado,
            'titulo' => (string) $actualizada->titulo,
            'elementos_eliminados' => $elementosEliminados,
            'url_ver_pdf' => $actualizada->tieneArchivo()
                ? route('docente.guias-estudio.ver', $actualizada)
                : null,
            'url_descargar_pdf' => $actualizada->tieneArchivo()
                ? route('docente.guias-estudio.descargar', $actualizada)
                : null,
            'url_guias' => route('docente.guias-estudio'),
        ];
    }

    private function resolverGuiaBorradorEditablePropia(Docente $docente, array $argumentos): GuiaEstudio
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
            throw new AuthorizationException('No tienes autorización para modificar esta guía de estudio.');
        }

        if (! in_array($guia->estado, [GuiaEstudio::ESTADO_BORRADOR, GuiaEstudio::ESTADO_PUBLICADA], true)) {
            throw ValidationException::withMessages([
                'guia_estudio_id' => 'No se puede eliminar contenido de guías archivadas. Restáurala primero para modificarla.',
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
    private function validarListaTextos(mixed $raw, string $campo, int $maxLongitud): array
    {
        if ($raw === null || $raw === []) {
            return [];
        }

        if (! is_array($raw)) {
            throw ValidationException::withMessages([
                $campo => "El parámetro {$campo} debe ser una lista de textos.",
            ]);
        }

        if (count($raw) > self::MAX_ITEMS_ELIMINAR) {
            throw ValidationException::withMessages([
                $campo => "El parámetro {$campo} admite como máximo ".self::MAX_ITEMS_ELIMINAR.' elementos.',
            ]);
        }

        $limpios = [];

        foreach (array_values($raw) as $indice => $item) {
            if (! is_scalar($item)) {
                throw ValidationException::withMessages([
                    "{$campo}.{$indice}" => "Cada elemento de {$campo} debe ser un texto válido.",
                ]);
            }

            $texto = trim((string) $item);

            if ($texto === '') {
                continue;
            }

            if (mb_strlen($texto, 'UTF-8') > $maxLongitud) {
                throw ValidationException::withMessages([
                    "{$campo}.{$indice}" => "Cada elemento de {$campo} admite hasta {$maxLongitud} caracteres.",
                ]);
            }

            $limpios[] = $texto;
        }

        return $limpios;
    }
}
