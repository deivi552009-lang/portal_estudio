<?php

namespace App\Services\Ia\Herramientas\Lectura;

use App\Models\Docente;
use App\Models\Grupo;
use App\Models\IaConversacion;

class ListarGruposDocenteTool extends HerramientaLecturaBase
{
    public function nombre(): string
    {
        return 'listar_grupos_docente';
    }

    public function descripcion(): string
    {
        return 'Lista los grupos y materias pertenecientes al docente autenticado, con horario y cantidad de estudiantes (sin datos personales de estudiantes).';
    }

    public function esquemaParametros(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'anio' => [
                    'type' => 'integer',
                    'description' => 'Año académico opcional para filtrar los grupos (por ejemplo 2026).',
                    'minimum' => 2000,
                    'maximum' => 2100,
                ],
                'semestre' => [
                    'type' => 'integer',
                    'description' => 'Semestre académico opcional para filtrar los grupos (por ejemplo 1 o 2).',
                    'minimum' => 1,
                    'maximum' => 12,
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
    {
        $anio = $this->parsearEnteroOpcional($argumentos, 'anio', 2000, 2100);
        $semestre = $this->parsearEnteroOpcional($argumentos, 'semestre', 1, 12);

        $grupos = Grupo::query()
            ->where('docente_id', $docente->id)
            ->with('materia:id,nombre')
            ->withCount('estudiantes')
            ->when($anio !== null, fn ($query) => $query->where('anio', $anio))
            ->when($semestre !== null, fn ($query) => $query->where('semestre', $semestre))
            ->orderByDesc('anio')
            ->orderBy('semestre')
            ->orderBy('id')
            ->get();

        return [
            'total' => $grupos->count(),
            'grupos' => $grupos->map(static fn (Grupo $grupo): array => [
                'id' => (int) $grupo->id,
                'materia' => (string) ($grupo->materia?->nombre ?? 'Sin materia'),
                'semestre' => (int) $grupo->semestre,
                'anio' => (int) $grupo->anio,
                'jornada' => $grupo->jornada,
                'dia_clase' => $grupo->dia_clase,
                'hora_inicio' => $grupo->hora_inicio,
                'hora_fin' => $grupo->hora_fin,
                'estudiantes_count' => (int) $grupo->estudiantes_count,
            ])->values()->all(),
        ];
    }
}
