<?php

namespace App\Services;

use App\Models\Asistencia;
use App\Models\ConfiguracionInasistencia;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConfiguracionInasistenciasService
{
    /**
     * @var array<string, bool>
     */
    private static array $tablaDisponibleCache = [];

    public static function tablaDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('configuracion_inasistencias');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:configuracion_inasistencias";

        if (self::$tablaDisponibleCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$tablaDisponibleCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable('configuracion_inasistencias');

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$tablaDisponibleCache[$clave] = true;
        }

        return $existe;
    }

    /**
     * @return array{
     *     limite_alerta: int,
     *     limite_critico: int,
     *     tratamiento_excusas: string,
     *     notificar_estudiante: bool,
     *     umbral_notificar_estudiante: int,
     *     alertar_coordinacion: bool
     * }
     */
    public static function valoresPorDefecto(): array
    {
        return [
            'limite_alerta' => ConfiguracionInasistencia::DEFAULT_LIMITE_ALERTA,
            'limite_critico' => ConfiguracionInasistencia::DEFAULT_LIMITE_CRITICO,
            'tratamiento_excusas' => ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA,
            'notificar_estudiante' => true,
            'umbral_notificar_estudiante' => ConfiguracionInasistencia::DEFAULT_UMBRAL_NOTIFICAR,
            'alertar_coordinacion' => true,
        ];
    }

    /**
     * Obtiene la configuración normalizada del docente o los valores por defecto.
     *
     * @return array{
     *     limite_alerta: int,
     *     limite_critico: int,
     *     tratamiento_excusas: string,
     *     notificar_estudiante: bool,
     *     umbral_notificar_estudiante: int,
     *     alertar_coordinacion: bool
     * }
     */
    public function obtenerParaDocente(Docente $docente): array
    {
        $defecto = self::valoresPorDefecto();

        if (! self::tablaDisponible()) {
            return $defecto;
        }

        $config = ConfiguracionInasistencia::query()
            ->where('docente_id', $docente->id)
            ->first();

        if ($config === null) {
            return $defecto;
        }

        $tratamiento = in_array($config->tratamiento_excusas, ConfiguracionInasistencia::TRATAMIENTOS, true)
            ? $config->tratamiento_excusas
            : $defecto['tratamiento_excusas'];

        $limiteAlerta = max(1, (int) $config->limite_alerta);
        $limiteCritico = max($limiteAlerta, (int) $config->limite_critico);
        $umbralNotificar = min($limiteCritico, max(1, (int) $config->umbral_notificar_estudiante));

        return [
            'limite_alerta' => $limiteAlerta,
            'limite_critico' => $limiteCritico,
            'tratamiento_excusas' => $tratamiento,
            'notificar_estudiante' => (bool) $config->notificar_estudiante,
            'umbral_notificar_estudiante' => $umbralNotificar,
            'alertar_coordinacion' => (bool) $config->alertar_coordinacion,
        ];
    }

    /**
     * Valida y persiste la configuración de inasistencias del docente.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function guardarParaDocente(Docente $docente, array $datos): ConfiguracionInasistencia
    {
        $validator = Validator::make($datos, [
            'limite_alerta' => ['required', 'integer', 'min:1', 'max:30'],
            'limite_critico' => ['required', 'integer', 'min:1', 'max:30', 'gte:limite_alerta'],
            'tratamiento_excusas' => ['required', 'string', Rule::in(ConfiguracionInasistencia::TRATAMIENTOS)],
            'notificar_estudiante' => ['boolean'],
            'umbral_notificar_estudiante' => ['required', 'integer', 'min:1', 'max:30', 'lte:limite_critico'],
            'alertar_coordinacion' => ['boolean'],
        ], [
            'limite_alerta.required' => 'El límite de alerta es obligatorio.',
            'limite_alerta.integer' => 'El límite de alerta debe ser un número entero.',
            'limite_alerta.min' => 'El límite de alerta debe ser al menos 1.',
            'limite_alerta.max' => 'El límite de alerta no puede superar 30.',
            'limite_critico.required' => 'El límite crítico es obligatorio.',
            'limite_critico.integer' => 'El límite crítico debe ser un número entero.',
            'limite_critico.min' => 'El límite crítico debe ser al menos 1.',
            'limite_critico.max' => 'El límite crítico no puede superar 30.',
            'limite_critico.gte' => 'El límite crítico debe ser mayor o igual al límite de alerta.',
            'tratamiento_excusas.required' => 'Debes seleccionar un tratamiento para las excusas.',
            'tratamiento_excusas.in' => 'El tratamiento de excusas seleccionado no es válido.',
            'notificar_estudiante.boolean' => 'La opción de notificar al estudiante debe ser verdadera o falsa.',
            'umbral_notificar_estudiante.required' => 'El umbral de notificación al estudiante es obligatorio.',
            'umbral_notificar_estudiante.integer' => 'El umbral de notificación al estudiante debe ser un número entero.',
            'umbral_notificar_estudiante.min' => 'El umbral de notificación al estudiante debe ser al menos 1.',
            'umbral_notificar_estudiante.max' => 'El umbral de notificación al estudiante no puede superar 30.',
            'umbral_notificar_estudiante.lte' => 'El umbral de notificación al estudiante no puede superar el límite crítico.',
            'alertar_coordinacion.boolean' => 'La opción de alertar a coordinación debe ser verdadera o falsa.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $validados = $validator->validated();

        return ConfiguracionInasistencia::updateOrCreate(
            ['docente_id' => $docente->id],
            [
                'limite_alerta' => (int) $validados['limite_alerta'],
                'limite_critico' => (int) $validados['limite_critico'],
                'tratamiento_excusas' => (string) $validados['tratamiento_excusas'],
                'notificar_estudiante' => array_key_exists('notificar_estudiante', $validados)
                    ? filter_var($validados['notificar_estudiante'], FILTER_VALIDATE_BOOLEAN)
                    : true,
                'umbral_notificar_estudiante' => (int) $validados['umbral_notificar_estudiante'],
                'alertar_coordinacion' => array_key_exists('alertar_coordinacion', $validados)
                    ? filter_var($validados['alertar_coordinacion'], FILTER_VALIDATE_BOOLEAN)
                    : true,
            ]
        );
    }

    /**
     * Carga en una sola consulta de asistencias el resumen plano serializable por grupo y estudiante.
     *
     * @return array{
     *     grupos: array<int, array{id: int, nombre: string}>,
     *     estudiantes: array<int, array{
     *         estudiante_id: int,
     *         grupo_id: int,
     *         grupo_nombre: string,
     *         nombre: string,
     *         total_sesiones: int,
     *         presentes: int,
     *         tardes: int,
     *         ausentes: int,
     *         excusas_con_soporte: int,
     *         excusas_sin_soporte: int
     *     }>
     * }
     */
    public function cargarResumenAsistenciasDocente(Docente $docente, ?int $periodoId = null): array
    {
        if ($periodoId === null && $docente->relationLoaded('grupos')) {
            /** @var Collection<int, Grupo> $grupos */
            $grupos = $docente->getRelation('grupos');
            $grupos->loadMissing(['materia', 'estudiantes.user']);
        } else {
            $query = $docente->grupos()->with(['materia', 'estudiantes.user']);

            if ($periodoId !== null && Grupo::columnaPeriodoDisponible()) {
                $query->where('periodo_id', $periodoId);
                if (PeriodoService::tablaDisponible()) {
                    $query->with('periodo');
                }
            }

            $grupos = $query->get();

            if ($periodoId === null) {
                $docente->setRelation('grupos', $grupos);
            }
        }

        $grupos = $grupos
            ->sortBy(fn (Grupo $grupo): string => mb_strtolower((string) ($grupo->materia?->nombre ?? ''), 'UTF-8')
                .'|'.str_pad((string) $grupo->anio, 4, '0', STR_PAD_LEFT)
                .'|'.str_pad((string) $grupo->semestre, 2, '0', STR_PAD_LEFT)
                .'|'.str_pad((string) $grupo->id, 10, '0', STR_PAD_LEFT))
            ->values();

        if ($grupos->isEmpty()) {
            return [
                'grupos' => [],
                'estudiantes' => [],
            ];
        }

        $grupoIds = $grupos
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        $registros = Asistencia::query()
            ->whereIn('grupo_id', $grupoIds)
            ->get(['grupo_id', 'estudiante_id', 'presente', 'observacion']);

        $conteos = [];

        foreach ($registros as $registro) {
            $clave = ((int) $registro->grupo_id).':'.((int) $registro->estudiante_id);

            if (! isset($conteos[$clave])) {
                $conteos[$clave] = [
                    'total_sesiones' => 0,
                    'presentes' => 0,
                    'tardes' => 0,
                    'ausentes' => 0,
                    'excusas_con_soporte' => 0,
                    'excusas_sin_soporte' => 0,
                ];
            }

            $conteos[$clave]['total_sesiones']++;

            $estado = mb_strtolower(trim((string) $registro->presente), 'UTF-8');

            if ($estado === 'presente') {
                $conteos[$clave]['presentes']++;
            } elseif ($estado === 'tarde') {
                $conteos[$clave]['tardes']++;
            } elseif ($estado === 'ausente') {
                $conteos[$clave]['ausentes']++;
            } elseif ($estado === 'excusa') {
                $observacion = $registro->observacion;

                if ($observacion !== null && trim((string) $observacion) !== '') {
                    $conteos[$clave]['excusas_con_soporte']++;
                } else {
                    $conteos[$clave]['excusas_sin_soporte']++;
                }
            }
        }

        $gruposResumen = [];
        $estudiantesResumen = [];

        foreach ($grupos as $grupo) {
            $grupoId = (int) $grupo->id;
            $grupoNombre = $this->formatearNombreGrupo($grupo);

            $gruposResumen[] = [
                'id' => $grupoId,
                'nombre' => $grupoNombre,
            ];

            $estudiantesGrupo = $grupo->estudiantes
                ->sortBy(fn (Estudiante $estudiante): string => mb_strtolower((string) ($estudiante->user?->name ?? ''), 'UTF-8')
                    .'|'.str_pad((string) $estudiante->id, 10, '0', STR_PAD_LEFT))
                ->values();

            foreach ($estudiantesGrupo as $estudiante) {
                $estudianteId = (int) $estudiante->id;
                $clave = "{$grupoId}:{$estudianteId}";
                $conteo = $conteos[$clave] ?? [
                    'total_sesiones' => 0,
                    'presentes' => 0,
                    'tardes' => 0,
                    'ausentes' => 0,
                    'excusas_con_soporte' => 0,
                    'excusas_sin_soporte' => 0,
                ];

                $estudiantesResumen[] = [
                    'estudiante_id' => $estudianteId,
                    'grupo_id' => $grupoId,
                    'grupo_nombre' => $grupoNombre,
                    'nombre' => (string) ($estudiante->user?->name ?? 'Estudiante'),
                    'total_sesiones' => (int) $conteo['total_sesiones'],
                    'presentes' => (int) $conteo['presentes'],
                    'tardes' => (int) $conteo['tardes'],
                    'ausentes' => (int) $conteo['ausentes'],
                    'excusas_con_soporte' => (int) $conteo['excusas_con_soporte'],
                    'excusas_sin_soporte' => (int) $conteo['excusas_sin_soporte'],
                ];
            }
        }

        return [
            'grupos' => $gruposResumen,
            'estudiantes' => $estudiantesResumen,
        ];
    }

    public static function calcularFaltasDesdeConteos(
        int $ausentes,
        int $excusasConSoporte,
        int $excusasSinSoporte,
        string $tratamientoExcusas
    ): float {
        $ausentes = max(0, $ausentes);
        $excusasConSoporte = max(0, $excusasConSoporte);
        $excusasSinSoporte = max(0, $excusasSinSoporte);

        return match ($tratamientoExcusas) {
            ConfiguracionInasistencia::TRATAMIENTO_CUALQUIER_EXCUSA_NO_CUENTA => (float) $ausentes,
            ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_50_PORCIENTO => round(
                $ausentes + (($excusasConSoporte + $excusasSinSoporte) * 0.5),
                1
            ),
            ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CUENTA_IGUAL => (float) (
                $ausentes + $excusasConSoporte + $excusasSinSoporte
            ),
            default => (float) ($ausentes + $excusasSinSoporte),
        };
    }

    public static function formatearFaltas(float $faltas): string
    {
        $redondeado = round($faltas, 1);

        if (abs($redondeado - round($redondeado)) < 0.0001) {
            return (string) (int) round($redondeado);
        }

        return number_format($redondeado, 1, '.', '');
    }

    /**
     * Evalúa el nivel de riesgo y su etiqueta descriptiva según los límites configurados.
     *
     * @return array{nivel: string, etiqueta: string}
     */
    public static function evaluarEstadoEstudiante(float $faltas, int $limiteAlerta, int $limiteCritico): array
    {
        if ($faltas >= $limiteCritico) {
            return [
                'nivel' => 'critico',
                'etiqueta' => 'Riesgo Crítico ('.self::formatearFaltas($faltas).'/'.$limiteCritico.' Faltas)',
            ];
        }

        if ($faltas >= $limiteAlerta) {
            return [
                'nivel' => 'alerta',
                'etiqueta' => 'Alerta de Inasistencia ('.self::formatearFaltas($faltas).'/'.$limiteAlerta.' Faltas)',
            ];
        }

        return [
            'nivel' => 'normal',
            'etiqueta' => 'Al día (Normal)',
        ];
    }

    public static function porcentajeSemestreAproximado(int $faltas): int
    {
        $faltas = max(0, $faltas);

        return min(
            100,
            (int) round(($faltas / ConfiguracionInasistencia::SESIONES_SEMESTRE_REFERENCIA) * 100)
        );
    }

    /**
     * Simula en memoria el estado de riesgo de los estudiantes según los parámetros actuales.
     *
     * @param  array<int, array<string, mixed>>  $resumenEstudiantes
     * @param  array<string, mixed>  $parametros
     * @return array{
     *     es_ejemplo: bool,
     *     filas: array<int, array<string, mixed>>
     * }
     */
    public function simularDesdeResumen(
        array $resumenEstudiantes,
        array $parametros,
        ?int $grupoFiltroId = null,
        int $limite = 10
    ): array {
        $limiteAlerta = max(1, (int) ($parametros['limite_alerta'] ?? ConfiguracionInasistencia::DEFAULT_LIMITE_ALERTA));
        $limiteCritico = max(1, (int) ($parametros['limite_critico'] ?? ConfiguracionInasistencia::DEFAULT_LIMITE_CRITICO));
        $tratamientoRaw = (string) ($parametros['tratamiento_excusas'] ?? ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA);
        $tratamiento = in_array($tratamientoRaw, ConfiguracionInasistencia::TRATAMIENTOS, true)
            ? $tratamientoRaw
            : ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA;

        $filtrados = array_values(array_filter(
            $resumenEstudiantes,
            static function (array $estudiante) use ($grupoFiltroId): bool {
                if ($grupoFiltroId !== null && (int) ($estudiante['grupo_id'] ?? 0) !== $grupoFiltroId) {
                    return false;
                }

                return (int) ($estudiante['total_sesiones'] ?? 0) > 0;
            }
        ));

        $esEjemplo = $filtrados === [];
        $base = $esEjemplo ? $this->estudiantesEjemplo($grupoFiltroId) : $filtrados;

        return [
            'es_ejemplo' => $esEjemplo,
            'filas' => $this->evaluarYOrdenarFilasSimulacion(
                $base,
                $limiteAlerta,
                $limiteCritico,
                $tratamiento,
                $limite
            ),
        ];
    }

    /**
     * Evalúa faltas, porcentaje de asistencia y estado de riesgo, ordenando por prioridad.
     *
     * @param  array<int, array<string, mixed>>  $estudiantes
     * @return array<int, array<string, mixed>>
     */
    private function evaluarYOrdenarFilasSimulacion(
        array $estudiantes,
        int $limiteAlerta,
        int $limiteCritico,
        string $tratamiento,
        int $limite
    ): array {
        $filas = [];

        foreach ($estudiantes as $estudiante) {
            $totalSesiones = max(1, (int) ($estudiante['total_sesiones'] ?? 0));
            $presentes = max(0, (int) ($estudiante['presentes'] ?? 0));
            $tardes = max(0, (int) ($estudiante['tardes'] ?? 0));
            $ausentes = max(0, (int) ($estudiante['ausentes'] ?? 0));
            $excusasConSoporte = max(0, (int) ($estudiante['excusas_con_soporte'] ?? 0));
            $excusasSinSoporte = max(0, (int) ($estudiante['excusas_sin_soporte'] ?? 0));

            $faltas = self::calcularFaltasDesdeConteos(
                $ausentes,
                $excusasConSoporte,
                $excusasSinSoporte,
                $tratamiento
            );

            $porcentajeAsistencia = max(
                0.0,
                min(100.0, round((($totalSesiones - $faltas) / $totalSesiones) * 100, 1))
            );

            $estado = self::evaluarEstadoEstudiante($faltas, $limiteAlerta, $limiteCritico);

            $filas[] = [
                'estudiante_id' => (int) ($estudiante['estudiante_id'] ?? 0),
                'grupo_id' => (int) ($estudiante['grupo_id'] ?? 0),
                'grupo_nombre' => (string) ($estudiante['grupo_nombre'] ?? 'Grupo de ejemplo'),
                'nombre' => (string) ($estudiante['nombre'] ?? 'Estudiante'),
                'total_sesiones' => $totalSesiones,
                'presentes' => $presentes,
                'tardes' => $tardes,
                'ausentes' => $ausentes,
                'excusas_con_soporte' => $excusasConSoporte,
                'excusas_sin_soporte' => $excusasSinSoporte,
                'faltas' => $faltas,
                'faltas_texto' => self::formatearFaltas($faltas),
                'porcentaje_asistencia' => $porcentajeAsistencia,
                'estado' => $estado,
            ];
        }

        usort($filas, static function (array $a, array $b): int {
            $prioridad = static fn (string $nivel): int => match ($nivel) {
                'critico' => 0,
                'alerta' => 1,
                default => 2,
            };

            $compNivel = $prioridad($a['estado']['nivel']) <=> $prioridad($b['estado']['nivel']);

            if ($compNivel !== 0) {
                return $compNivel;
            }

            $compFaltas = $b['faltas'] <=> $a['faltas'];

            if ($compFaltas !== 0) {
                return $compFaltas;
            }

            return [
                mb_strtolower($a['nombre'], 'UTF-8'),
                $a['nombre'],
                $a['grupo_id'],
                $a['estudiante_id'],
            ] <=> [
                mb_strtolower($b['nombre'], 'UTF-8'),
                $b['nombre'],
                $b['grupo_id'],
                $b['estudiante_id'],
            ];
        });

        if ($limite <= 0) {
            return [];
        }

        return array_slice($filas, 0, $limite);
    }

    /**
     * Devuelve tres estudiantes de ejemplo evaluables cuando no existen asistencias registradas.
     *
     * @return array<int, array<string, mixed>>
     */
    private function estudiantesEjemplo(?int $grupoFiltroId): array
    {
        $grupoId = $grupoFiltroId ?? 0;

        return [
            [
                'estudiante_id' => -1,
                'grupo_id' => $grupoId,
                'grupo_nombre' => 'Grupo de ejemplo',
                'nombre' => 'Carlos Mendoza',
                'total_sesiones' => ConfiguracionInasistencia::SESIONES_SEMESTRE_REFERENCIA,
                'presentes' => 8,
                'tardes' => 0,
                'ausentes' => 3,
                'excusas_con_soporte' => 1,
                'excusas_sin_soporte' => 1,
            ],
            [
                'estudiante_id' => -2,
                'grupo_id' => $grupoId,
                'grupo_nombre' => 'Grupo de ejemplo',
                'nombre' => 'Sofía Ramírez',
                'total_sesiones' => ConfiguracionInasistencia::SESIONES_SEMESTRE_REFERENCIA,
                'presentes' => 8,
                'tardes' => 0,
                'ausentes' => 2,
                'excusas_con_soporte' => 2,
                'excusas_sin_soporte' => 1,
            ],
            [
                'estudiante_id' => -3,
                'grupo_id' => $grupoId,
                'grupo_nombre' => 'Grupo de ejemplo',
                'nombre' => 'Mateo López',
                'total_sesiones' => ConfiguracionInasistencia::SESIONES_SEMESTRE_REFERENCIA,
                'presentes' => 10,
                'tardes' => 0,
                'ausentes' => 1,
                'excusas_con_soporte' => 2,
                'excusas_sin_soporte' => 0,
            ],
        ];
    }

    private function formatearNombreGrupo(Grupo $grupo): string
    {
        $materia = (string) ($grupo->materia?->nombre ?? 'Materia');

        return "{$materia} — {$grupo->etiquetaCiclo()}";
    }
}
