<?php

namespace App\Services\Ia\Herramientas\Lectura;

use App\Models\Docente;
use App\Models\Evaluacion;
use App\Models\IaConversacion;
use App\Services\PonderacionService;

class ConsultarPonderacionesGrupoTool extends HerramientaLecturaBase
{
    public function __construct(
        private readonly PonderacionService $ponderacionService,
    ) {}

    public function nombre(): string
    {
        return 'consultar_ponderaciones_grupo';
    }

    public function descripcion(): string
    {
        return 'Consulta el porcentaje asignado, el saldo disponible sobre 100 % y las evaluaciones configuradas de un grupo del docente.';
    }

    public function esquemaParametros(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'grupo_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador del grupo del docente. Opcional si la conversación ya tiene un grupo de contexto.',
                    'minimum' => 1,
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
            usarFallbackConversacion: true,
            requerido: true,
        );

        $resumen = $this->ponderacionService->resumenGrupo($grupo);

        return [
            'grupo' => [
                'id' => (int) $grupo->id,
                'materia' => (string) ($grupo->materia?->nombre ?? 'Sin materia'),
                'semestre' => (int) $grupo->semestre,
                'anio' => (int) $grupo->anio,
            ],
            'asignado' => round((float) $resumen['asignado'], 2),
            'disponible' => round((float) $resumen['disponible'], 2),
            'evaluaciones' => $resumen['evaluaciones']->map(static fn (Evaluacion $evaluacion): array => [
                'id' => (int) $evaluacion->id,
                'nombre' => (string) $evaluacion->nombre,
                'tipo' => (string) $evaluacion->tipo,
                'porcentaje' => $evaluacion->porcentaje !== null ? round((float) $evaluacion->porcentaje, 2) : null,
                'notas_count' => (int) ($evaluacion->notas_count ?? 0),
            ])->values()->all(),
        ];
    }
}
