<?php

namespace App\Services\Ia\Herramientas\Lectura;

use App\Models\Docente;
use App\Models\EvaluacionDigital;
use App\Models\EvaluacionDigitalIntento;
use App\Models\IaConversacion;

class ConsultarEvaluacionesDigitalesTool extends HerramientaLecturaBase
{
    public function nombre(): string
    {
        return 'consultar_evaluaciones_digitales';
    }

    public function descripcion(): string
    {
        return 'Lista las evaluaciones digitales (quizzes y parciales) de los grupos del docente con su estado, horario y conteos de preguntas, intentos y pendientes por revisar, sin exponer respuestas correctas ni contenido de preguntas.';
    }

    public function esquemaParametros(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'grupo_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador opcional de un grupo propio para filtrar las evaluaciones digitales.',
                    'minimum' => 1,
                ],
                'estado' => [
                    'type' => 'string',
                    'description' => 'Estado opcional de la evaluación digital.',
                    'enum' => [
                        EvaluacionDigital::ESTADO_BORRADOR,
                        EvaluacionDigital::ESTADO_PUBLICADA,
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
            EvaluacionDigital::ESTADO_BORRADOR,
            EvaluacionDigital::ESTADO_PUBLICADA,
        ]);

        $evaluaciones = EvaluacionDigital::query()
            ->whereHas('grupo', fn ($query) => $query->where('docente_id', $docente->id))
            ->when($grupo !== null, fn ($query) => $query->where('grupo_id', $grupo->id))
            ->when($estado !== null, fn ($query) => $query->where('estado', $estado))
            ->with('grupo.materia:id,nombre')
            ->withCount([
                'preguntas',
                'intentos',
                'intentos as pendientes_revision_count' => function ($query): void {
                    $query->where(function ($sub): void {
                        $sub->where('estado', EvaluacionDigitalIntento::ESTADO_ENVIADA)
                            ->orWhere(function ($auto): void {
                                $auto->where('estado', EvaluacionDigitalIntento::ESTADO_CALIFICADA)
                                    ->whereNull('calificada_por');
                            });
                    });
                },
            ])
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->get();

        return [
            'total' => $evaluaciones->count(),
            'evaluaciones' => $evaluaciones->map(fn (EvaluacionDigital $eval): array => [
                'id' => (int) $eval->id,
                'grupo_id' => (int) $eval->grupo_id,
                'materia' => (string) ($eval->grupo?->materia?->nombre ?? 'Sin materia'),
                'tipo' => (string) $eval->tipo,
                'titulo' => (string) $eval->titulo,
                'estado' => (string) $eval->estado,
                'porcentaje' => $eval->porcentaje !== null ? round((float) $eval->porcentaje, 2) : null,
                'fecha' => $eval->fecha?->format('Y-m-d'),
                'hora_inicio' => $this->formatearHora($eval->hora_inicio),
                'hora_fin' => $this->formatearHora($eval->hora_fin),
                'en_curso' => $eval->estaEnCurso(),
                'preguntas_count' => (int) $eval->preguntas_count,
                'intentos_count' => (int) $eval->intentos_count,
                'pendientes_revision_count' => (int) $eval->pendientes_revision_count,
            ])->values()->all(),
        ];
    }

    private function formatearHora(?string $hora): ?string
    {
        if (! is_string($hora) || trim($hora) === '') {
            return null;
        }

        $limpia = trim($hora);

        return strlen($limpia) >= 5 ? substr($limpia, 0, 5) : $limpia;
    }
}
