<?php

namespace App\Services\Ia\Herramientas\Lectura;

use App\Models\Docente;
use App\Models\GuiaEstudio;
use App\Models\GuiaEstudioExtracto;
use App\Models\IaConversacion;
use App\Services\Ia\TemarioGuiaEstudioService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class GuardarTemarioGuiaTool extends HerramientaLecturaBase
{
    public function __construct(
        private readonly TemarioGuiaEstudioService $temarioService,
    ) {}

    public function nombre(): string
    {
        return 'guardar_temario_guia';
    }

    public function descripcion(): string
    {
        return 'Persiste en la tabla auxiliar guia_estudio_temarios el temario estructurado de una guía de estudio (solo documentos PDF, DOCX, PPTX o TXT, nunca videos ni PDFs escaneados sin texto) y devuelve el enlace directo para visualizarlo en Guías de Estudio.';
    }

    public function esquemaParametros(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'guia_estudio_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador de la guía de estudio del docente.',
                    'minimum' => 1,
                ],
                'resumen' => [
                    'type' => 'string',
                    'description' => 'Resumen breve opcional del temario (máximo 500 caracteres).',
                    'maxLength' => 500,
                ],
                'enfoque' => [
                    'type' => 'string',
                    'description' => 'Enfoque pedagógico aplicado opcional (máximo 200 caracteres).',
                    'maxLength' => 200,
                ],
                'unidades' => [
                    'type' => 'array',
                    'description' => 'Lista de entre 1 y 24 unidades o sesiones estructuradas del temario.',
                    'minItems' => 1,
                    'maxItems' => 24,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'titulo' => [
                                'type' => 'string',
                                'description' => 'Título de la unidad (entre 1 y 180 caracteres).',
                                'minLength' => 1,
                                'maxLength' => 180,
                            ],
                            'duracion_horas' => [
                                'type' => 'integer',
                                'description' => 'Duración estimada opcional en horas (entre 1 y 200).',
                                'minimum' => 1,
                                'maximum' => 200,
                            ],
                            'temas' => [
                                'type' => 'array',
                                'description' => 'Entre 1 y 15 subtemas de la unidad (máximo 240 caracteres cada uno).',
                                'minItems' => 1,
                                'maxItems' => 15,
                                'items' => [
                                    'type' => 'string',
                                    'minLength' => 1,
                                    'maxLength' => 240,
                                ],
                            ],
                        ],
                        'required' => ['titulo', 'temas'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['guia_estudio_id', 'unidades'],
            'additionalProperties' => false,
        ];
    }

    public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
    {
        if (! Schema::hasTable('guia_estudio_temarios')) {
            throw ValidationException::withMessages([
                'temario' => 'La tabla de temarios de guías aún no está disponible en la base de datos.',
            ]);
        }

        $guiaId = $this->parsearEnteroOpcional($argumentos, 'guia_estudio_id', 1);

        if ($guiaId === null) {
            throw ValidationException::withMessages([
                'guia_estudio_id' => 'Debes indicar el identificador guia_estudio_id de la guía.',
            ]);
        }

        $resumen = $this->parsearCadenaOpcional($argumentos, 'resumen');
        $enfoque = $this->parsearCadenaOpcional($argumentos, 'enfoque');
        $unidadesRaw = $argumentos['unidades'] ?? null;

        if (! is_array($unidadesRaw)) {
            throw ValidationException::withMessages([
                'unidades' => 'Debes proporcionar una lista válida de unidades para guardar el temario.',
            ]);
        }

        $guia = GuiaEstudio::query()
            ->with(['grupo.materia:id,nombre', 'extracto'])
            ->find($guiaId);

        if ($guia === null) {
            throw (new ModelNotFoundException)->setModel(GuiaEstudio::class, [$guiaId]);
        }

        if (
            (int) $guia->docente_id !== (int) $docente->id
            || ($guia->grupo !== null && (int) $guia->grupo->docente_id !== (int) $docente->id)
        ) {
            throw new AuthorizationException('No tienes autorización para guardar un temario en esta guía de estudio.');
        }

        $elegibilidad = $this->temarioService->esGuiaElegibleParaTemarioIa($guia);

        if (! $elegibilidad['elegible']) {
            throw ValidationException::withMessages([
                'guia_estudio_id' => $elegibilidad['motivo'] ?? 'La guía seleccionada no es elegible para generar temario con IA.',
            ]);
        }

        if (
            $guia->extracto !== null
            && $guia->extracto->estado !== GuiaEstudioExtracto::ESTADO_EXTRAIDO
        ) {
            $mensajeEstado = $guia->extracto->estado === GuiaEstudioExtracto::ESTADO_ESCANEADO_SIN_TEXTO
                ? 'El PDF adjunto es un documento escaneado sin texto legible; no se puede guardar un temario generado automáticamente sin texto extraído.'
                : 'No fue posible extraer texto legible del documento adjunto; no se puede guardar un temario generado automáticamente.';

            throw ValidationException::withMessages([
                'guia_estudio_id' => $mensajeEstado,
            ]);
        }

        $temario = $this->temarioService->guardarTemarioDesdeIa(
            docente: $docente,
            guia: $guia,
            unidadesRaw: $unidadesRaw,
            resumen: $resumen,
            enfoque: $enfoque,
            conversacion: $conversacion,
        );

        $urlTemario = $this->temarioService->urlTemario($guia);
        $rutaRelativa = $this->temarioService->rutaRelativaTemario($guia);

        return [
            'ok' => true,
            'guia_estudio_id' => (int) $guia->id,
            'temario_id' => (int) $temario->id,
            'titulo_guia' => (string) $guia->titulo,
            'unidades_count' => (int) $temario->unidades_count,
            'temas_count' => (int) $temario->temas_count,
            'horas_estimadas' => $temario->horas_estimadas,
            'url_temario' => $urlTemario,
            'ruta_relativa_temario' => $rutaRelativa,
            'directrices' => [
                'Responde de forma muy breve (máximo 2 a 4 líneas): solo confirma que el temario quedó listo, incluye el enlace directo y opcionalmente sugiere 1 o 2 acciones cortas (por ejemplo, crear taller o quiz).',
                "Enlace directo obligatorio: {$urlTemario}",
                'NO pegues el temario en el chat ni incluyas detalles técnicos internos (caché, caracteres extraídos, truncamientos o nombres de herramientas).',
            ],
        ];
    }
}
