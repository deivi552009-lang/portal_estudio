<?php

namespace App\Services\Ia\Herramientas\Lectura;

use App\Models\Docente;
use App\Models\GuiaEstudio;
use App\Models\IaConversacion;
use App\Services\GuiaEstudioService;

class ListarGuiasEstudioTool extends HerramientaLecturaBase
{
    public function nombre(): string
    {
        return 'listar_guias_estudio';
    }

    public function descripcion(): string
    {
        return 'Lista las guías de estudio del docente con sus metadatos (estado, tema, tipo de recurso, programación y conteo de enlaces), sin incluir listados de estudiantes.';
    }

    public function esquemaParametros(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'grupo_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador opcional de un grupo propio para filtrar las guías.',
                    'minimum' => 1,
                ],
                'estado' => [
                    'type' => 'string',
                    'description' => 'Estado opcional de las guías de estudio.',
                    'enum' => [
                        GuiaEstudio::ESTADO_BORRADOR,
                        GuiaEstudio::ESTADO_PUBLICADA,
                        GuiaEstudio::ESTADO_ARCHIVADA,
                    ],
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
    {
        $grupo = $this->resolverGrupoPropio(
            docente: $docente,
            argumentos: $argumentos,
            conversacion: $conversacion,
            usarFallbackConversacion: false,
            requerido: false,
        );

        $estado = $this->parsearCadenaOpcional($argumentos, 'estado', [
            GuiaEstudio::ESTADO_BORRADOR,
            GuiaEstudio::ESTADO_PUBLICADA,
            GuiaEstudio::ESTADO_ARCHIVADA,
        ]);

        $guias = GuiaEstudio::query()
            ->where('docente_id', $docente->id)
            ->whereHas('grupo', fn ($query) => $query->where('docente_id', $docente->id))
            ->when($grupo !== null, fn ($query) => $query->where('grupo_id', $grupo->id))
            ->when($estado !== null, fn ($query) => $query->where('estado', $estado))
            ->with('grupo.materia:id,nombre')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $columnasIaDisponibles = GuiaEstudioService::columnasContenidoIaDisponibles();

        return [
            'total' => $guias->count(),
            'guias' => $guias->map(static fn (GuiaEstudio $guia): array => [
                'id' => (int) $guia->id,
                'grupo_id' => (int) $guia->grupo_id,
                'materia' => (string) ($guia->grupo?->materia?->nombre ?? 'Sin materia'),
                'titulo' => (string) $guia->titulo,
                'tema' => (string) $guia->tema,
                'estado' => (string) $guia->estado,
                'tipo_recurso' => (string) $guia->tipo_recurso,
                'es_individual' => (bool) $guia->es_individual,
                'publicacion_programada' => (bool) $guia->publicacion_programada,
                'programada_at' => $guia->programada_at?->copy()->setTimezone('America/Bogota')->toIso8601String(),
                'tiene_archivo' => $guia->tieneArchivo(),
                'archivo_nombre' => $guia->archivo_nombre,
                'archivo_extension' => $guia->archivo_extension,
                'enlaces_count' => count($guia->enlacesLista()),
                'generada_por_ia' => $columnasIaDisponibles ? $guia->esGeneradaPorIa() : false,
                'tiene_contenido_editable' => $columnasIaDisponibles ? $guia->tieneContenidoDocumento() : false,
            ])->values()->all(),
        ];
    }
}
