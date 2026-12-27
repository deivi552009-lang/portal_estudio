<?php

namespace App\Services;

use App\Models\Asistencia;
use App\Models\Grupo;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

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

    /**
     * Retorna tanto la matriz de asistencia como las horas registradas para esa fecha.
     * Si la fecha no tiene registros previos, las horas retornan vacías ('').
     *
     * @return array{
     *     asistencias: array<int, array{estado: string, observacion: string}>,
     *     hora_inicio: string,
     *     hora_fin: string,
     *     duracion_horas: ?float,
     *     tiene_registro: bool
     * }
     */
    public function sesionPorFecha(Grupo $grupo, string $fecha): array
    {
        $conHoras = Asistencia::columnasHorasDisponibles();
        $columnas = ['estudiante_id', 'presente', 'observacion'];

        if ($conHoras) {
            $columnas = array_merge($columnas, ['hora_inicio', 'hora_fin', 'duracion_horas']);
        }

        $registros = Asistencia::query()
            ->where('grupo_id', $grupo->id)
            ->whereDate('fecha', $fecha)
            ->get($columnas);

        $porEstudiante = $registros->keyBy('estudiante_id');
        $asistencias = [];

        foreach ($grupo->estudiantes as $estudiante) {
            $registro = $porEstudiante->get($estudiante->id);

            $asistencias[$estudiante->id] = [
                'estado' => $registro?->presente ?? 'presente',
                'observacion' => $registro?->observacion ?? '',
            ];
        }

        $horaInicio = '';
        $horaFin = '';
        $duracionHoras = null;

        if ($conHoras && $registros->isNotEmpty()) {
            $primeraConHora = $registros->first(fn (Asistencia $a): bool => ! empty($a->hora_inicio) || ! empty($a->hora_fin));

            if ($primeraConHora) {
                $horaInicio = $this->formatearHoraInput($primeraConHora->hora_inicio);
                $horaFin = $this->formatearHoraInput($primeraConHora->hora_fin);
                $duracionHoras = $primeraConHora->duracion_horas !== null ? (float) $primeraConHora->duracion_horas : null;
            }
        }

        return [
            'asistencias' => $asistencias,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'duracion_horas' => $duracionHoras,
            'tiene_registro' => $registros->isNotEmpty(),
        ];
    }

    public function guardarAsistencias(
        Grupo $grupo,
        string $fecha,
        array $asistencias,
        ?string $horaInicio = null,
        ?string $horaFin = null
    ): void {
        if (! $grupo->esEditable()) {
            throw ValidationException::withMessages([
                'periodo' => 'El período está cerrado en modo solo lectura. No se puede modificar la asistencia.',
            ]);
        }

        $estudiantesPermitidos = array_flip(
            $grupo->estudiantes->pluck('id')->all()
        );

        $estadosPermitidos = [
            'presente',
            'ausente',
            'excusa',
            'tarde',
        ];

        $conHoras = Asistencia::columnasHorasDisponibles();
        $horaInicioDb = $this->normalizarHoraDb($horaInicio);
        $horaFinDb = $this->normalizarHoraDb($horaFin);
        $duracionHoras = $this->calcularDuracionHoras($horaInicioDb, $horaFinDb);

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

            $fila = [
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

            if ($conHoras) {
                $fila['hora_inicio'] = $horaInicioDb;
                $fila['hora_fin'] = $horaFinDb;
                $fila['duracion_horas'] = $duracionHoras;
            }

            $filas[] = $fila;
        }

        if (! $filas) {
            return;
        }

        $columnasActualizar = ['presente', 'observacion', 'updated_at'];

        if ($conHoras) {
            $columnasActualizar = array_merge($columnasActualizar, ['hora_inicio', 'hora_fin', 'duracion_horas']);
        }

        Asistencia::upsert(
            $filas,
            [
                'grupo_id',
                'estudiante_id',
                'fecha',
            ],
            $columnasActualizar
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
        $conHoras = Asistencia::columnasHorasDisponibles();

        $columnas = ['estudiante_id', 'fecha', 'presente', 'observacion'];
        if ($conHoras) {
            $columnas = array_merge($columnas, ['hora_inicio', 'hora_fin', 'duracion_horas']);
        }

        $registrosColeccion = Asistencia::query()
            ->where('grupo_id', $grupo->id)
            ->orderBy('fecha')
            ->get($columnas);

        $fechas = $registrosColeccion
            ->map(function (Asistencia $asistencia) {
                return Carbon::parse($asistencia->fecha)->toDateString();
            })
            ->unique()
            ->sort()
            ->values();

        $registros = $registrosColeccion->keyBy(function (Asistencia $asistencia) {
            $fecha = Carbon::parse($asistencia->fecha)->toDateString();

            return "{$asistencia->estudiante_id}:{$fecha}";
        });

        $horasPorFecha = [];

        if ($conHoras) {
            foreach ($fechas as $fecha) {
                $fechaStr = (string) $fecha;
                $conHora = $registrosColeccion->first(function (Asistencia $asistencia) use ($fechaStr): bool {
                    return Carbon::parse($asistencia->fecha)->toDateString() === $fechaStr
                        && (! empty($asistencia->hora_inicio) || ! empty($asistencia->hora_fin));
                });

                if ($conHora) {
                    $horasPorFecha[$fechaStr] = [
                        'hora_inicio' => $this->formatearHoraInput($conHora->hora_inicio),
                        'hora_fin' => $this->formatearHoraInput($conHora->hora_fin),
                        'duracion_horas' => $conHora->duracion_horas !== null ? (float) $conHora->duracion_horas : null,
                    ];
                }
            }
        }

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
            'horas_por_fecha' => $horasPorFecha,
            'estudiantes' => $estudiantes,
        ];
    }

    private function formatearHoraInput(mixed $valor): string
    {
        if (! is_string($valor) || trim($valor) === '') {
            return '';
        }

        return substr(trim($valor), 0, 5);
    }

    private function normalizarHoraDb(?string $valor): ?string
    {
        $limpia = trim((string) ($valor ?? ''));
        if ($limpia === '') {
            return null;
        }

        if (preg_match('/^\d{2}:\d{2}$/', $limpia) === 1) {
            return "{$limpia}:00";
        }

        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $limpia) === 1) {
            return $limpia;
        }

        return null;
    }

    private function calcularDuracionHoras(?string $horaInicio, ?string $horaFin): ?float
    {
        if ($horaInicio === null || $horaFin === null) {
            return null;
        }

        try {
            $inicio = Carbon::createFromFormat('H:i:s', $horaInicio);
            $fin = Carbon::createFromFormat('H:i:s', $horaFin);

            if ($fin->lessThanOrEqualTo($inicio)) {
                return null;
            }

            return round($inicio->diffInMinutes($fin) / 60, 2);
        } catch (\Throwable) {
            return null;
        }
    }
}
