<?php

namespace App\Services;

use App\Models\Asistencia;
use App\Models\Grupo;
use Carbon\Carbon;

class AsistenciasService
{
    public function asistenciaPorFecha(Grupo $grupo, string $fecha): array
    {
        $registros = Asistencia::query()
            ->where('grupo_id', $grupo->id)
            ->whereDate('fecha', $fecha)
            ->get([
                'estudiante_id',
                'presente',
                'observacion',
            ])
            ->keyBy('estudiante_id');

        $asistencias = [];

        foreach ($grupo->estudiantes as $estudiante) {
            $registro = $registros->get($estudiante->id);

            $asistencias[$estudiante->id] = [
                'estado' => $registro?->presente ?? 'presente',
                'observacion' => $registro?->observacion ?? '',
            ];
        }

        return $asistencias;
    }

    public function guardarAsistencias(
        Grupo $grupo,
        string $fecha,
        array $asistencias
    ): void {
        $estudiantesPermitidos = array_flip(
            $grupo->estudiantes->pluck('id')->all()
        );

        $estadosPermitidos = [
            'presente',
            'ausente',
            'excusa',
            'tarde',
        ];

        $marcaDeTiempo = now();
        $filas = [];

        foreach ($asistencias as $estudianteId => $datos) {
            $estudianteId = (int) $estudianteId;

            if (
                ! isset($estudiantesPermitidos[$estudianteId]) ||
                ! is_array($datos)
            ) {
                continue;
            }

            $estado = $datos['estado'] ?? null;
            $observacion = trim((string) ($datos['observacion'] ?? ''));

            if (! in_array($estado, $estadosPermitidos, true)) {
                continue;
            }

            $filas[] = [
                'grupo_id' => $grupo->id,
                'estudiante_id' => $estudianteId,
                'fecha' => $fecha,
                'presente' => $estado,
                'observacion' => $observacion !== ''
                    ? $observacion
                    : null,
                'created_at' => $marcaDeTiempo,
                'updated_at' => $marcaDeTiempo,
            ];
        }

        if (! $filas) {
            return;
        }

        Asistencia::upsert(
            $filas,
            [
                'grupo_id',
                'estudiante_id',
                'fecha',
            ],
            [
                'presente',
                'observacion',
                'updated_at',
            ]
        );
    }

    public function ultimasSesionesPorEstudiante(Grupo $grupo, int $limite = 5): array
    {
        $limite = max(0, $limite);
        $estudianteIds = $grupo->estudiantes->pluck('id')->all();

        if ($estudianteIds === [] || $limite === 0) {
            return array_fill_keys($estudianteIds, []);
        }

        $registrosPorEstudiante = Asistencia::query()
            ->where('grupo_id', $grupo->id)
            ->whereIn('estudiante_id', $estudianteIds)
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->get(['estudiante_id', 'fecha', 'presente'])
            ->groupBy('estudiante_id');

        $resultado = [];

        foreach ($estudianteIds as $estudianteId) {
            $resultado[$estudianteId] = ($registrosPorEstudiante->get($estudianteId) ?? collect())
                ->take($limite)
                ->reverse()
                ->map(fn (Asistencia $asistencia): array => [
                    'fecha' => Carbon::parse($asistencia->fecha)->toDateString(),
                    'estado' => $asistencia->presente,
                ])
                ->values()
                ->all();
        }

        return $resultado;
    }

    // Historial de asistencias por semestre
    public function historialSemestral(Grupo $grupo): array
    {
        $fechas = Asistencia::query()
            ->where('grupo_id', $grupo->id)
            ->orderBy('fecha')
            ->pluck('fecha')
            ->map(function ($fecha) {
                return Carbon::parse($fecha)->toDateString();
            })
            ->unique()
            ->values();

        $registros = Asistencia::query()
            ->where('grupo_id', $grupo->id)
            ->whereIn('fecha', $fechas)
            ->get([
                'estudiante_id',
                'fecha',
                'presente',
                'observacion',
            ])
            ->keyBy(function (Asistencia $asistencia) {
                $fecha = Carbon::parse($asistencia->fecha)->toDateString();

                return "{$asistencia->estudiante_id}:{$fecha}";
            });

        $estudiantes = [];

        foreach ($grupo->estudiantes as $estudiante) {

            $asistencias = [];

            foreach ($fechas as $fecha) {

                $fecha = (string) $fecha;

                $registro = $registros->get(
                    "{$estudiante->id}:{$fecha}"
                );

                $asistencias[$fecha] = [
                    'estado' => $registro?->presente,
                    'observacion' => $registro?->observacion,
                ];
            }

            $estudiantes[] = [
                'id' => $estudiante->id,
                'nombre' => $estudiante->user->name,
                'asistencias' => $asistencias,
            ];
        }

        return [
            'fechas' => $fechas->all(),
            'estudiantes' => $estudiantes,
        ];
    }
}
