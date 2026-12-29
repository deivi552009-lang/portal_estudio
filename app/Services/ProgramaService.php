<?php

namespace App\Services;

use App\Models\Docente;
use App\Models\Grupo;
use App\Models\Periodo;
use App\Models\Programa;
use App\Models\TarifaCobro;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProgramaService
{
    /**
     * @var array<string, bool>
     */
    private static array $cacheEsquema = [];

    public static function tablaDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('programas');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:programas";

        if (array_key_exists($clave, self::$cacheEsquema)) {
            return self::$cacheEsquema[$clave];
        }

        $enCache = Cache::get($clave);
        if (is_bool($enCache)) {
            self::$cacheEsquema[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('programas');
        Cache::put($clave, $existe, $existe ? now()->addHours(12) : now()->addSeconds(30));
        self::$cacheEsquema[$clave] = $existe;

        return $existe;
    }

    public static function columnaProgramaEnGruposDisponible(): bool
    {
        return Grupo::columnaProgramaDisponible();
    }

    public static function columnaProgramaEnTarifasDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('tarifas_cobro') && Schema::hasColumn('tarifas_cobro', 'programa_id');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_col:{$connection}:{$schema}:tarifas_cobro:programa_id";

        if (array_key_exists($clave, self::$cacheEsquema)) {
            return self::$cacheEsquema[$clave];
        }

        $enCache = Cache::get($clave);
        if (is_bool($enCache)) {
            self::$cacheEsquema[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('tarifas_cobro') && Schema::hasColumn('tarifas_cobro', 'programa_id');
        Cache::put($clave, $existe, $existe ? now()->addHours(12) : now()->addSeconds(30));
        self::$cacheEsquema[$clave] = $existe;

        return $existe;
    }

    public static function columnaDuracionCiclosDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('programas') && Schema::hasColumn('programas', 'duracion_ciclos');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_col:{$connection}:{$schema}:programas:duracion_ciclos";

        if (array_key_exists($clave, self::$cacheEsquema)) {
            return self::$cacheEsquema[$clave];
        }

        $enCache = Cache::get($clave);
        if (is_bool($enCache)) {
            self::$cacheEsquema[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('programas') && Schema::hasColumn('programas', 'duracion_ciclos');
        Cache::put($clave, $existe, $existe ? now()->addHours(12) : now()->addSeconds(30));
        self::$cacheEsquema[$clave] = $existe;

        return $existe;
    }

    public static function tablaProgramaEstudiantesDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('programa_estudiantes');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:programa_estudiantes";

        if (array_key_exists($clave, self::$cacheEsquema)) {
            return self::$cacheEsquema[$clave];
        }

        $enCache = Cache::get($clave);
        if (is_bool($enCache)) {
            self::$cacheEsquema[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('programa_estudiantes');
        Cache::put($clave, $existe, $existe ? now()->addHours(12) : now()->addSeconds(30));
        self::$cacheEsquema[$clave] = $existe;

        return $existe;
    }

    public static function resetCacheTablas(): void
    {
        self::$cacheEsquema = [];
        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        Cache::forget("schema_has_table:{$connection}:{$schema}:programas");
        Cache::forget("schema_has_table:{$connection}:{$schema}:programa_estudiantes");
        Cache::forget("schema_has_col:{$connection}:{$schema}:programas:duracion_ciclos");
        Cache::forget("schema_has_col:{$connection}:{$schema}:tarifas_cobro:programa_id");
        Grupo::resetCacheColumnas();
    }

    public function moduloHabilitadoParaDocente(Docente $docente): bool
    {
        return CobrosService::moduloActivoParaDocente((int) $docente->id);
    }

    /**
     * @return array<string, mixed>
     */
    public function cargarPanelDocente(
        Docente $docente,
        ?string $anioFiltro = null,
        string $periodoFiltro = 'activos',
        string $busqueda = '',
        string $estadoFiltro = 'todos',
    ): array {
        $docenteId = (int) $docente->id;
        $tablaPeriodos = PeriodoService::tablaDisponible();
        $soportaProgramaEnGrupos = self::columnaProgramaEnGruposDisponible();

        $periodosTodos = $tablaPeriodos
            ? Periodo::query()
                ->delDocente($docenteId)
                ->orderByDesc('anio')
                ->orderByDesc('activo')
                ->orderByDesc('clases_inicio')
                ->orderByDesc('id')
                ->get()
            : collect();

        $aniosDisponibles = $periodosTodos
            ->pluck('anio')
            ->map(static fn ($a): int => (int) $a)
            ->filter(static fn (int $a): bool => $a > 0)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        $anioSel = trim((string) ($anioFiltro ?? ''));
        if ($anioSel === '' && $aniosDisponibles !== []) {
            $activoReciente = $periodosTodos->firstWhere('activo', true);
            $anioSel = (string) ($activoReciente?->anio ?? $aniosDisponibles[0]);
        }

        $periodosDelAnio = $anioSel !== '' && $anioSel !== 'todos' && ctype_digit($anioSel)
            ? $periodosTodos->filter(static fn (Periodo $p): bool => (int) $p->anio === (int) $anioSel)->values()
            : $periodosTodos->values();

        $periodosFiltro = $periodosDelAnio->map(static fn (Periodo $p): array => [
            'id' => (int) $p->id,
            'etiqueta' => $p->etiquetaFiltro(),
            'activo' => $p->estaActivo(),
        ])->all();

        $ciclosFormulario = $periodosTodos
            ->filter(static fn (Periodo $p): bool => $p->estaActivo())
            ->values()
            ->map(fn (Periodo $p): array => [
                'id' => (int) $p->id,
                'anio' => (int) $p->anio,
                'etiqueta' => $p->etiquetaCicloAcademico(),
                'badge' => $this->formatearBadgePeriodo($p),
                'cupo_sugerido' => $this->obtenerCupoSugeridoPeriodo($p),
                'tipo_ciclo' => (string) $p->tipo_ciclo,
                'usa_duracion_programa' => $p->usaDuracionPrograma(),
                'unidad_duracion_singular' => $p->unidadDuracionSingular(),
                'unidad_duracion_plural' => $p->unidadDuracionPlural(),
            ])
            ->all();

        $relacionesGruposDocente = ['materia', 'estudiantes:id'];
        if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
            $relacionesGruposDocente[] = 'periodo';
        }

        $gruposDocente = Grupo::query()
            ->where('docente_id', $docenteId)
            ->with($relacionesGruposDocente)
            ->orderByDesc('anio')
            ->orderByDesc('semestre')
            ->orderBy('id')
            ->get();

        $gruposDisponiblesVincular = $gruposDocente
            ->filter(static fn (Grupo $g): bool => ! Grupo::columnaEstadoDisponible() || ($g->estado ?? Grupo::ESTADO_ACTIVO) !== Grupo::ESTADO_CERRADO)
            ->values()
            ->map(static fn (Grupo $g): array => [
                'id' => (int) $g->id,
                'nombre' => trim((string) ($g->materia?->nombre ?? 'Asignatura')).' — '.$g->etiquetaCiclo(),
                'materia_nombre' => trim((string) ($g->materia?->nombre ?? 'Asignatura')),
                'periodo_id' => $g->periodo_id !== null ? (int) $g->periodo_id : null,
                'programa_id' => ($soportaProgramaEnGrupos && $g->programa_id !== null) ? (int) $g->programa_id : null,
                'estudiantes_count' => $g->estudiantes->count(),
            ])
            ->all();

        if (! self::tablaDisponible()) {
            return [
                'programas' => [],
                'resumen' => ['total' => 0, 'activos' => 0],
                'anios_disponibles' => $aniosDisponibles,
                'anio_seleccionado' => $anioSel !== '' ? $anioSel : 'todos',
                'periodos_filtro' => $periodosFiltro,
                'ciclos_formulario' => $ciclosFormulario,
                'grupos_disponibles_vincular' => $gruposDisponiblesVincular,
            ];
        }

        $soportaDuracion = self::columnaDuracionCiclosDisponible();
        $soportaInscripciones = self::tablaProgramaEstudiantesDisponible();
        $relaciones = ['periodo'];
        if ($soportaProgramaEnGrupos) {
            $relaciones[] = 'grupos.materia';
            $relaciones[] = 'grupos.estudiantes:id';
        }
        if ($soportaInscripciones) {
            $relaciones[] = 'inscripciones:id,programa_id,estudiante_id,periodo_id';
        }

        $programasTodos = Programa::query()
            ->delDocente($docenteId)
            ->independientes()
            ->with($relaciones)
            ->orderByDesc('activo')
            ->orderByDesc('id')
            ->get();

        $resumen = [
            'total' => $programasTodos->count(),
            'activos' => $programasTodos->where('activo', true)->count(),
        ];

        $periodosActivosIds = $periodosTodos
            ->filter(static fn (Periodo $p): bool => $p->estaActivo())
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $mapaPeriodosActivos = array_fill_keys($periodosActivosIds, true);

        $busquedaLimpia = trim($busqueda);
        $periodoFiltroLimpio = trim($periodoFiltro);

        $programasFiltrados = $programasTodos->filter(function (Programa $programa) use (
            $anioSel,
            $periodoFiltroLimpio,
            $mapaPeriodosActivos,
            $estadoFiltro,
            $busquedaLimpia
        ): bool {
            if ($estadoFiltro === 'activos' && ! $programa->estaActivo()) {
                return false;
            }
            if ($estadoFiltro === 'inactivos' && $programa->estaActivo()) {
                return false;
            }

            if ($periodoFiltroLimpio === 'activos') {
                if ($programa->periodo_id !== null && ! isset($mapaPeriodosActivos[(int) $programa->periodo_id])) {
                    return false;
                }
            } elseif ($periodoFiltroLimpio !== 'todos' && ctype_digit($periodoFiltroLimpio)) {
                if ((int) ($programa->periodo_id ?? 0) !== (int) $periodoFiltroLimpio) {
                    return false;
                }
            }

            if ($anioSel !== '' && $anioSel !== 'todos' && ctype_digit($anioSel)) {
                if ($programa->periodo !== null && (int) $programa->periodo->anio !== (int) $anioSel) {
                    return false;
                }
            }

            if ($busquedaLimpia !== '') {
                $enNombre = mb_stripos((string) $programa->nombre, $busquedaLimpia) !== false;
                $enDesc = mb_stripos((string) ($programa->descripcion ?? ''), $busquedaLimpia) !== false;
                if (! $enNombre && ! $enDesc) {
                    return false;
                }
            }

            return true;
        })->values();

        $programasLista = $programasFiltrados->map(function (Programa $programa) use ($soportaProgramaEnGrupos, $soportaDuracion, $soportaInscripciones): array {
            $gruposVinculados = $soportaProgramaEnGrupos ? $programa->grupos : collect();

            if ($programa->periodo_id !== null && Grupo::columnaPeriodoDisponible()) {
                $gruposVinculados = $gruposVinculados
                    ->filter(static fn (Grupo $g): bool => (int) ($g->periodo_id ?? 0) === (int) $programa->periodo_id)
                    ->values();
            } elseif (Grupo::columnaEstadoDisponible()) {
                $gruposVinculados = $gruposVinculados
                    ->filter(static fn (Grupo $g): bool => ($g->estado ?? Grupo::ESTADO_ACTIVO) !== Grupo::ESTADO_CERRADO)
                    ->values();
            }

            $estudiantesUnicos = [];
            $asignaturas = [];

            foreach ($gruposVinculados as $grupo) {
                $estIds = $grupo->estudiantes->pluck('id')->all();
                foreach ($estIds as $estId) {
                    $estudiantesUnicos[(int) $estId] = true;
                }

                $horaIni = $grupo->hora_inicio ? substr((string) $grupo->hora_inicio, 0, 5) : null;
                $horaFin = $grupo->hora_fin ? substr((string) $grupo->hora_fin, 0, 5) : null;
                $horarioTexto = ($horaIni && $horaFin) ? "{$horaIni}–{$horaFin}" : 'Horario por definir';

                $asignaturas[] = [
                    'id' => (int) $grupo->id,
                    'materia_nombre' => trim((string) ($grupo->materia?->nombre ?? 'Asignatura')),
                    'estudiantes_count' => count($estIds),
                    'horario_texto' => $horarioTexto,
                    'jornada' => (string) ($grupo->jornada ?? ''),
                    'dia_clase' => (string) ($grupo->dia_clase ?? ''),
                    'estado' => (string) ($grupo->estado ?? Grupo::ESTADO_ACTIVO),
                ];
            }

            if ($soportaInscripciones && $programa->relationLoaded('inscripciones')) {
                $inscripcionesPrograma = $programa->inscripciones;
                if ($programa->periodo_id !== null) {
                    $inscripcionesPrograma = $inscripcionesPrograma->filter(
                        static fn ($ins): bool => (int) ($ins->periodo_id ?? 0) === (int) $programa->periodo_id
                    );
                }
                foreach ($inscripcionesPrograma as $inscripcion) {
                    $estudiantesUnicos[(int) $inscripcion->estudiante_id] = true;
                }
            }

            $unicosCount = count($estudiantesUnicos);
            $cuposMax = max(1, (int) $programa->cupos_maximos);
            $porcentajeCupos = min(100, (int) round(($unicosCount / $cuposMax) * 100));

            return [
                'id' => (int) $programa->id,
                'nombre' => (string) $programa->nombre,
                'periodo_id' => $programa->periodo_id !== null ? (int) $programa->periodo_id : null,
                'periodo_etiqueta' => $programa->periodo ? $programa->periodo->etiquetaCicloAcademico() : 'Sin período asignado',
                'periodo_badge' => $programa->periodo ? $this->formatearBadgePeriodo($programa->periodo) : 'Sin ciclo',
                'cupos_maximos' => (int) $programa->cupos_maximos,
                'duracion_ciclos' => ($soportaDuracion && $programa->duracion_ciclos !== null) ? (int) $programa->duracion_ciclos : null,
                'duracion_etiqueta' => $programa->etiquetaDuracion(),
                'usa_duracion_programa' => $programa->usaDuracionCiclos(),
                'unidad_duracion_singular' => $programa->periodo?->unidadDuracionSingular(),
                'estudiantes_unicos_count' => $unicosCount,
                'porcentaje_cupos' => $porcentajeCupos,
                'valor_cop' => (int) $programa->valor_cop,
                'modalidad' => (string) $programa->modalidad,
                'modalidad_etiqueta' => $programa->etiquetaModalidad(),
                'modalidad_badge' => $programa->badgeModalidad(),
                'descripcion' => (string) ($programa->descripcion ?? ''),
                'activo' => $programa->estaActivo(),
                'asignaturas_count' => count($asignaturas),
                'asignaturas' => $asignaturas,
                'grupo_ids' => array_column($asignaturas, 'id'),
            ];
        })->all();

        return [
            'programas' => $programasLista,
            'resumen' => $resumen,
            'anios_disponibles' => $aniosDisponibles,
            'anio_seleccionado' => $anioSel !== '' ? $anioSel : 'todos',
            'periodos_filtro' => $periodosFiltro,
            'ciclos_formulario' => $ciclosFormulario,
            'grupos_disponibles_vincular' => $gruposDisponiblesVincular,
        ];
    }

    /**
     * Lista programas activos e independientes para selectores en Asignaturas y Cobros y Pagos.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarProgramasActivosParaSelector(Docente $docente, ?int $periodoId = null): array
    {
        if (! self::tablaDisponible() || ! $this->moduloHabilitadoParaDocente($docente)) {
            return [];
        }

        $query = Programa::query()
            ->delDocente((int) $docente->id)
            ->independientes()
            ->activos()
            ->with('periodo')
            ->orderBy('nombre');

        if ($periodoId !== null) {
            $query->where(static function ($q) use ($periodoId): void {
                $q->where('periodo_id', $periodoId)
                    ->orWhereNull('periodo_id');
            });
        }

        $soportaDuracion = self::columnaDuracionCiclosDisponible();

        return $query->get()
            ->map(static fn (Programa $p): array => [
                'id' => (int) $p->id,
                'nombre' => (string) $p->nombre,
                'periodo_id' => $p->periodo_id !== null ? (int) $p->periodo_id : null,
                'periodo_etiqueta' => $p->periodo ? $p->periodo->etiquetaCicloAcademico() : '',
                'periodo_tipo_ciclo' => $p->periodo ? (string) $p->periodo->tipo_ciclo : null,
                'usa_duracion_programa' => $p->usaDuracionCiclos(),
                'unidad_duracion_singular' => $p->periodo?->unidadDuracionSingular(),
                'unidad_duracion_plural' => $p->periodo?->unidadDuracionPlural(),
                'duracion_ciclos' => ($soportaDuracion && $p->duracion_ciclos !== null) ? (int) $p->duracion_ciclos : null,
                'duracion_etiqueta' => $p->etiquetaDuracion(),
                'valor_cop' => (int) $p->valor_cop,
                'cupos_maximos' => (int) $p->cupos_maximos,
                'modalidad_etiqueta' => $p->etiquetaModalidad(),
                'modalidad_badge' => $p->badgeModalidad(),
                'descripcion' => (string) ($p->descripcion ?? ''),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function guardarPrograma(Docente $docente, array $datos, ?int $programaId = null): Programa
    {
        $this->asegurarOperable($docente);

        $docenteId = (int) $docente->id;
        $programaExistente = null;

        if ($programaId !== null) {
            $programaExistente = Programa::query()
                ->delDocente($docenteId)
                ->independientes()
                ->whereKey($programaId)
                ->first();

            if (! $programaExistente) {
                throw ValidationException::withMessages([
                    'programa' => 'El programa seleccionado no existe o no te pertenece.',
                ]);
            }
        }

        $valorRaw = preg_replace('/[^0-9]/', '', (string) ($datos['valor_cop'] ?? '0'));
        $duracionRaw = isset($datos['duracion_ciclos']) ? trim((string) $datos['duracion_ciclos']) : '';
        $normalizados = [
            'nombre' => trim((string) ($datos['nombre'] ?? '')),
            'periodo_id' => isset($datos['periodo_id']) && $datos['periodo_id'] !== '' ? (int) $datos['periodo_id'] : null,
            'cupos_maximos' => isset($datos['cupos_maximos']) && $datos['cupos_maximos'] !== '' ? (int) $datos['cupos_maximos'] : 0,
            'duracion_ciclos' => $duracionRaw !== '' ? (is_numeric($duracionRaw) ? (int) $duracionRaw : $duracionRaw) : null,
            'valor_cop' => $valorRaw !== '' ? (int) $valorRaw : 0,
            'modalidad' => trim((string) ($datos['modalidad'] ?? Programa::MODALIDAD_VIRTUAL_SINCRONICO)),
            'descripcion' => isset($datos['descripcion']) ? trim((string) $datos['descripcion']) : null,
        ];

        $validator = Validator::make(
            $normalizados,
            [
                'nombre' => ['required', 'string', 'min:2', 'max:160'],
                'periodo_id' => ['nullable', 'integer', 'min:1'],
                'cupos_maximos' => ['required', 'integer', 'min:1', 'max:9999'],
                'duracion_ciclos' => ['nullable', 'integer', 'min:1', 'max:20'],
                'valor_cop' => ['required', 'integer', 'min:0'],
                'modalidad' => ['required', 'string', Rule::in(Programa::MODALIDADES)],
                'descripcion' => ['nullable', 'string', 'max:1000'],
            ],
            [
                'nombre.required' => 'Ingresa el nombre del programa o curso.',
                'nombre.min' => 'El nombre debe tener al menos 2 caracteres.',
                'nombre.max' => 'El nombre no puede superar 160 caracteres.',
                'cupos_maximos.required' => 'Indica los cupos máximos.',
                'cupos_maximos.min' => 'Los cupos máximos deben ser al menos 1 estudiante.',
                'cupos_maximos.max' => 'Los cupos máximos no pueden superar 9999.',
                'duracion_ciclos.integer' => 'La duración del programa debe ser un número entero.',
                'duracion_ciclos.min' => 'La duración del programa debe ser al menos 1.',
                'duracion_ciclos.max' => 'La duración del programa no puede superar 20.',
                'valor_cop.min' => 'La tarifa o valor no puede ser negativo.',
                'modalidad.in' => 'Selecciona una modalidad válida.',
                'descripcion.max' => 'La descripción no puede superar 1000 caracteres.',
            ]
        );

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $v = $validator->validated();
        $periodoId = isset($v['periodo_id']) ? (int) $v['periodo_id'] : null;
        $periodo = null;

        if ($periodoId !== null && PeriodoService::tablaDisponible()) {
            $periodo = Periodo::query()
                ->delDocente($docenteId)
                ->whereKey($periodoId)
                ->first();

            if (! $periodo) {
                throw ValidationException::withMessages([
                    'periodo_id' => 'El ciclo o período seleccionado no existe o no te pertenece.',
                ]);
            }

            $cambiandoPeriodo = $programaExistente === null || (int) ($programaExistente->periodo_id ?? 0) !== $periodoId;
            if ($cambiandoPeriodo && $periodo->estaCerrado()) {
                throw ValidationException::withMessages([
                    'periodo_id' => 'El período seleccionado está cerrado. Elige un ciclo activo para crear o mover el programa.',
                ]);
            }
        }

        $soportaDuracion = self::columnaDuracionCiclosDisponible();
        $duracionCiclos = null;

        if ($periodo instanceof Periodo && $periodo->usaDuracionPrograma() && $soportaDuracion) {
            $valorDuracion = isset($v['duracion_ciclos']) ? (int) $v['duracion_ciclos'] : 0;
            $unidadPlural = (string) ($periodo->unidadDuracionPlural() ?? 'ciclos');

            if ($valorDuracion < 1 || $valorDuracion > 20) {
                throw ValidationException::withMessages([
                    'duracion_ciclos' => "Indica la duración del programa (entre 1 y 20 {$unidadPlural}).",
                ]);
            }

            $duracionCiclos = $valorDuracion;
        }

        $payload = [
            'docente_id' => $docenteId,
            'institucion_id' => null,
            'periodo_id' => $periodoId,
            'nombre' => (string) $v['nombre'],
            'cupos_maximos' => (int) $v['cupos_maximos'],
            'valor_cop' => (int) $v['valor_cop'],
            'modalidad' => (string) $v['modalidad'],
            'descripcion' => ($v['descripcion'] ?? '') !== '' ? (string) $v['descripcion'] : null,
        ];

        if ($soportaDuracion) {
            $payload['duracion_ciclos'] = $duracionCiclos;
        }

        $periodoAnteriorId = $programaExistente?->periodo_id !== null
            ? (int) $programaExistente->periodo_id
            : null;

        if ($programaExistente) {
            $programaExistente->update($payload);
            $programaGuardado = $programaExistente->fresh(['periodo']);
        } else {
            $payload['activo'] = true;
            $programaGuardado = Programa::create($payload)->fresh(['periodo']);
        }

        if ($programaGuardado instanceof Programa) {
            if (
                $programaExistente !== null
                && $periodoAnteriorId !== null
                && $periodoId !== null
                && $periodoAnteriorId !== $periodoId
                && $periodo instanceof Periodo
                && $periodo->estaActivo()
                && self::columnaProgramaEnGruposDisponible()
                && Grupo::columnaPeriodoDisponible()
            ) {
                $this->asegurarAsignaturasLimpiasEnNuevoPeriodo(
                    $docente,
                    $programaGuardado,
                    $periodoAnteriorId,
                    $periodo
                );
            }

            $this->sincronizarTarifaDePrograma($docente, $programaGuardado);
        }

        ContextoPeriodoDocenteService::invalidarCacheNavegacionDocente($docenteId);

        return $programaGuardado;
    }

    /**
     * Sincroniza la tarifa / concepto de contado asociada a un programa cuando tiene valor_cop > 0.
     */
    public function sincronizarTarifaDePrograma(Docente $docente, Programa $programa): ?TarifaCobro
    {
        if (
            ! CobrosService::tablasDisponibles()
            || ! self::columnaProgramaEnTarifasDisponible()
            || ! $this->moduloHabilitadoParaDocente($docente)
        ) {
            return null;
        }

        $docenteId = (int) $docente->id;
        $programa->loadMissing('periodo');

        $tarifaQuery = TarifaCobro::query()
            ->where('docente_id', $docenteId)
            ->where('programa_id', (int) $programa->id)
            ->where('alcance', TarifaCobro::ALCANCE_PROGRAMA)
            ->where('tipo', TarifaCobro::TIPO_PAGO_CONTADO);

        if (CobrosService::columnasPeriodoYAlertaMesSiguienteDisponibles()) {
            if ($programa->periodo_id !== null) {
                $tarifaQuery->where('periodo_id', (int) $programa->periodo_id);
            } else {
                $tarifaQuery->whereNull('periodo_id');
            }
        }

        $tarifa = $tarifaQuery->first();

        if ((int) $programa->valor_cop <= 0) {
            if ($tarifa !== null && $tarifa->activa) {
                $tarifa->update(['activa' => false]);
            }

            return $tarifa;
        }

        $atributos = [
            'docente_id' => $docenteId,
            'programa_id' => (int) $programa->id,
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => (string) $programa->nombre,
            'valor' => (int) $programa->valor_cop,
            'alcance' => TarifaCobro::ALCANCE_PROGRAMA,
            'permitir_abonos' => true,
            'recordatorio_automatico' => true,
            'activa' => $programa->estaActivo(),
            'fecha_limite' => $programa->periodo?->clases_fin?->toDateString(),
        ];

        if (CobrosService::columnasPeriodoYAlertaMesSiguienteDisponibles()) {
            $atributos['periodo_id'] = $programa->periodo_id;
        }

        if (CobrosService::columnaFechaInicioPagosDisponible()) {
            $atributos['fecha_inicio_pagos'] = $programa->periodo?->clases_inicio?->toDateString();
        }

        if ($tarifa !== null) {
            $tarifa->update($atributos);
        } else {
            $tarifa = TarifaCobro::query()->create($atributos);
        }

        app(CobrosService::class)->sincronizarCobrosDocente($docente);

        return $tarifa;
    }

    /**
     * @throws ValidationException
     */
    public function alternarActivo(Docente $docente, int $programaId): Programa
    {
        $this->asegurarOperable($docente);

        $programa = Programa::query()
            ->delDocente((int) $docente->id)
            ->independientes()
            ->whereKey($programaId)
            ->first();

        if (! $programa) {
            throw ValidationException::withMessages([
                'programa' => 'El programa seleccionado no existe o no te pertenece.',
            ]);
        }

        $programa->update(['activo' => ! $programa->estaActivo()]);
        $programaActualizado = $programa->fresh(['periodo']);

        if ($programaActualizado instanceof Programa) {
            $this->sincronizarTarifaDePrograma($docente, $programaActualizado);
        }

        return $programaActualizado;
    }

    /**
     * @param  array<int, int|string>  $grupoIds
     *
     * @throws ValidationException
     */
    public function vincularGruposAPrograma(Docente $docente, int $programaId, array $grupoIds): void
    {
        $this->asegurarOperable($docente);

        if (! self::columnaProgramaEnGruposDisponible()) {
            throw ValidationException::withMessages([
                'programa' => 'Aplica la migración de programas para poder vincular asignaturas.',
            ]);
        }

        $docenteId = (int) $docente->id;
        $programa = Programa::query()
            ->delDocente($docenteId)
            ->independientes()
            ->whereKey($programaId)
            ->first();

        if (! $programa) {
            throw ValidationException::withMessages([
                'programa' => 'El programa seleccionado no existe o no te pertenece.',
            ]);
        }

        $idsLimpios = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => is_numeric($id) ? (int) $id : 0, $grupoIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($idsLimpios !== []) {
            $gruposValidos = Grupo::query()
                ->where('docente_id', $docenteId)
                ->whereIn('id', $idsLimpios)
                ->get(['id', 'periodo_id']);

            if ($gruposValidos->count() !== count($idsLimpios)) {
                throw ValidationException::withMessages([
                    'grupos' => 'Una o más asignaturas seleccionadas no te pertenecen.',
                ]);
            }

            if ($programa->periodo_id !== null && Grupo::columnaPeriodoDisponible()) {
                foreach ($gruposValidos as $grupo) {
                    if ($grupo->periodo_id !== null && (int) $grupo->periodo_id !== (int) $programa->periodo_id) {
                        throw ValidationException::withMessages([
                            'grupos' => 'Solo puedes vincular asignaturas del mismo ciclo académico que el programa (o sin ciclo asignado).',
                        ]);
                    }
                }
            }
        }

        DB::transaction(function () use ($docenteId, $programa, $idsLimpios): void {
            // Desvincular las que ya no estén marcadas
            $queryDesvincular = Grupo::query()
                ->where('docente_id', $docenteId)
                ->where('programa_id', (int) $programa->id);

            if ($idsLimpios !== []) {
                $queryDesvincular->whereNotIn('id', $idsLimpios);
            }

            $queryDesvincular->update(['programa_id' => null]);

            if ($idsLimpios !== []) {
                Grupo::query()
                    ->where('docente_id', $docenteId)
                    ->whereIn('id', $idsLimpios)
                    ->update(['programa_id' => (int) $programa->id]);
            }
        });

        // Si existen tarifas activas ligadas a este programa, sincronizar cobros
        if (
            self::columnaProgramaEnTarifasDisponible()
            && TarifaCobro::query()
                ->where('docente_id', $docenteId)
                ->where('programa_id', (int) $programa->id)
                ->where('activa', true)
                ->exists()
        ) {
            app(CobrosService::class)->sincronizarCobrosDocente($docente);
        }
    }

    /**
     * @throws ValidationException
     */
    public function eliminarPrograma(Docente $docente, int $programaId): void
    {
        $this->asegurarOperable($docente);

        $docenteId = (int) $docente->id;
        $programa = Programa::query()
            ->delDocente($docenteId)
            ->independientes()
            ->whereKey($programaId)
            ->first();

        if (! $programa) {
            throw ValidationException::withMessages([
                'programa' => 'El programa seleccionado no existe o no te pertenece.',
            ]);
        }

        DB::transaction(function () use ($docenteId, $programa): void {
            if (self::columnaProgramaEnGruposDisponible()) {
                Grupo::query()
                    ->where('docente_id', $docenteId)
                    ->where('programa_id', (int) $programa->id)
                    ->update(['programa_id' => null]);
            }

            if (self::columnaProgramaEnTarifasDisponible()) {
                TarifaCobro::query()
                    ->where('docente_id', $docenteId)
                    ->where('programa_id', (int) $programa->id)
                    ->where('alcance', TarifaCobro::ALCANCE_PROGRAMA)
                    ->update(['programa_id' => null, 'activa' => false]);

                TarifaCobro::query()
                    ->where('docente_id', $docenteId)
                    ->where('programa_id', (int) $programa->id)
                    ->update(['programa_id' => null]);
            }

            $programa->delete();
        });
    }

    private function asegurarAsignaturasLimpiasEnNuevoPeriodo(
        Docente $docente,
        Programa $programa,
        int $periodoAnteriorId,
        Periodo $periodoDestino
    ): void {
        $docenteId = (int) $docente->id;
        $programaId = (int) $programa->id;
        $periodoDestinoId = (int) $periodoDestino->id;

        $materiaIdsOrigen = Grupo::query()
            ->where('docente_id', $docenteId)
            ->where('programa_id', $programaId)
            ->where('periodo_id', $periodoAnteriorId)
            ->orderBy('id')
            ->pluck('materia_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();

        if ($materiaIdsOrigen->isEmpty()) {
            return;
        }

        $existentesDestino = Grupo::query()
            ->where('docente_id', $docenteId)
            ->where('periodo_id', $periodoDestinoId)
            ->whereIn('materia_id', $materiaIdsOrigen->all())
            ->pluck('materia_id')
            ->map(static fn ($id): int => (int) $id)
            ->flip();

        $hoy = Carbon::now('America/Bogota')->toDateString();
        $semestreDestino = (int) ($periodoDestino->numero_ciclo ?? 1);
        if ($semestreDestino < 1 || $semestreDestino > 4) {
            $semestreDestino = 1;
        }

        $tieneEstado = Grupo::columnaEstadoDisponible();
        $tieneAula = Grupo::columnaAulaDisponible();

        DB::transaction(function () use (
            $materiaIdsOrigen,
            $existentesDestino,
            $docenteId,
            $programaId,
            $periodoDestinoId,
            $periodoDestino,
            $semestreDestino,
            $hoy,
            $tieneEstado,
            $tieneAula
        ): void {
            foreach ($materiaIdsOrigen as $materiaId) {
                if ($existentesDestino->has($materiaId)) {
                    continue;
                }

                $atributos = [
                    'materia_id' => $materiaId,
                    'docente_id' => $docenteId,
                    'programa_id' => $programaId,
                    'periodo_id' => $periodoDestinoId,
                    'semestre' => $semestreDestino,
                    'anio' => (int) $periodoDestino->anio,
                    'fecha_creacion' => $hoy,
                    'hora_inicio' => null,
                    'hora_fin' => null,
                    'jornada' => null,
                    'dia_clase' => null,
                ];

                if ($tieneAula) {
                    $atributos['aula'] = null;
                }

                if ($tieneEstado) {
                    $atributos['estado'] = Grupo::ESTADO_ACTIVO;
                    $atributos['cerrado_at'] = null;
                }

                Grupo::create($atributos);
            }
        });
    }

    /**
     * @throws ValidationException
     */
    private function asegurarOperable(Docente $docente): void
    {
        if (! self::tablaDisponible()) {
            throw ValidationException::withMessages([
                'programa' => 'La tabla de programas aún no está disponible. Ejecuta las migraciones pendientes.',
            ]);
        }

        if (! $this->moduloHabilitadoParaDocente($docente)) {
            throw ValidationException::withMessages([
                'programa' => 'Activa primero el apartado de Cobros y Pagos para gestionar programas y cursos.',
            ]);
        }
    }

    private function formatearBadgePeriodo(Periodo $periodo): string
    {
        if ($periodo->tipo_ciclo === Periodo::TIPO_CURSOS_CORTOS) {
            $partes = [];
            if ($periodo->numero_horas !== null && $periodo->numero_horas > 0) {
                $partes[] = "{$periodo->numero_horas}h";
            }
            if (in_array($periodo->tipo_horas, Periodo::TIPOS_HORAS, true)) {
                $partes[] = $periodo->tipo_horas === Periodo::HORAS_INTENSIVAS ? 'Intensivas' : 'Flexibles';
            }

            return $partes !== [] ? implode(' · ', $partes) : 'Curso Corto';
        }

        $nombre = trim((string) $periodo->nombre);
        if ($nombre === '') {
            $anio = (int) ($periodo->anio ?: Carbon::now('America/Bogota')->year);

            return "Ciclo {$anio}";
        }

        return $periodo->anio > 0 && ! str_contains($nombre, (string) $periodo->anio)
            ? "{$nombre} — {$periodo->anio}"
            : $nombre;
    }

    private function obtenerCupoSugeridoPeriodo(Periodo $periodo): int
    {
        $reglas = is_array($periodo->configuracion_reglas) ? $periodo->configuracion_reglas : [];
        $cupo = $reglas['inscripcion_cartera']['cupo_maximo_grupo'] ?? null;

        if (is_numeric($cupo) && (int) $cupo >= 1) {
            return min(9999, (int) $cupo);
        }

        return 25;
    }
}
