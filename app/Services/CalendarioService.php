<?php

namespace App\Services;

use App\Models\Actividad;
use App\Models\CalendarioEvento;
use App\Models\CalendarioNotificacion;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\Grupo;
use App\Models\Periodo;
use App\Models\TarifaCobro;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CalendarioService
{
    public const ZONA_HORARIA = 'America/Bogota';

    /**
     * @var array<string, bool>
     */
    private static array $tablasDisponiblesCache = [];

    /**
     * @var array<string, bool>
     */
    private static array $columnasOrigenCache = [];

    public static function tablasDisponibles(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('calendario_eventos')
                && Schema::hasTable('calendario_evento_grupo');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_tables:{$connection}:{$schema}:calendario_eventos_grupo";

        if (self::$tablasDisponiblesCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$tablasDisponiblesCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable('calendario_eventos')
            && Schema::hasTable('calendario_evento_grupo');

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$tablasDisponiblesCache[$clave] = true;
        }

        return $existe;
    }

    public static function columnasOrigenDisponibles(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('calendario_eventos')
                && Schema::hasColumn('calendario_eventos', 'origen_tipo')
                && Schema::hasColumn('calendario_eventos', 'origen_id');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_cols:{$connection}:{$schema}:calendario_eventos_origen";

        if (self::$columnasOrigenCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$columnasOrigenCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable('calendario_eventos')
            && Schema::hasColumn('calendario_eventos', 'origen_tipo')
            && Schema::hasColumn('calendario_eventos', 'origen_id');

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$columnasOrigenCache[$clave] = true;
        }

        return $existe;
    }

    /**
     * Resuelve el tipo final del evento de calendario con «evento» por defecto si no se selecciona tipo.
     */
    public static function resolverTipoEventoCalendario(?string $tipoSeleccionado, ?string $tipoOrigen = null): string
    {
        if ($tipoSeleccionado !== null) {
            $limpio = mb_strtolower(trim($tipoSeleccionado), 'UTF-8');

            if ($limpio === '') {
                return CalendarioEvento::TIPO_EVENTO;
            }

            if (in_array($limpio, CalendarioEvento::TIPOS, true)) {
                return $limpio;
            }

            return CalendarioEvento::TIPO_EVENTO;
        }

        $origen = mb_strtolower(trim((string) ($tipoOrigen ?? '')), 'UTF-8');

        return match ($origen) {
            'taller' => CalendarioEvento::TIPO_TALLER,
            'proyecto' => CalendarioEvento::TIPO_PROYECTO,
            'actividad' => CalendarioEvento::TIPO_ACTIVIDAD,
            'quiz' => CalendarioEvento::TIPO_QUIZ,
            'parcial' => CalendarioEvento::TIPO_PARCIAL,
            default => CalendarioEvento::TIPO_EVENTO,
        };
    }

    /**
     * Registra de forma idempotente un evento de calendario al aprobar y publicar un recurso generado con IA.
     *
     * @param  array<string, mixed>  $datos
     * @return array{evento: CalendarioEvento, creado: bool}
     *
     * @throws AuthorizationException
     */
    public function registrarEventoDesdePublicacionIa(Docente $docente, Grupo $grupo, array $datos): array
    {
        if ((int) $grupo->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('No tienes permiso para registrar eventos en este grupo.');
        }

        $origenTipo = isset($datos['origen_tipo']) && is_string($datos['origen_tipo']) && trim($datos['origen_tipo']) !== ''
            ? trim($datos['origen_tipo'])
            : null;
        $origenId = isset($datos['origen_id']) && is_numeric($datos['origen_id']) && (int) $datos['origen_id'] > 0
            ? (int) $datos['origen_id']
            : null;

        $tieneColumnasOrigen = self::columnasOrigenDisponibles();

        if ($tieneColumnasOrigen && $origenTipo !== null && $origenId !== null) {
            $existente = CalendarioEvento::query()
                ->with('grupos.materia')
                ->where('origen_tipo', $origenTipo)
                ->where('origen_id', $origenId)
                ->first();

            if ($existente !== null) {
                return [
                    'evento' => $existente,
                    'creado' => false,
                ];
            }
        }

        $tipoSeleccionado = array_key_exists('tipo_seleccionado', $datos)
            ? ($datos['tipo_seleccionado'] !== null ? (string) $datos['tipo_seleccionado'] : null)
            : null;
        $tipoOrigen = isset($datos['tipo_origen']) ? (string) $datos['tipo_origen'] : null;
        $tipoFinal = self::resolverTipoEventoCalendario($tipoSeleccionado, $tipoOrigen);

        $titulo = mb_substr(trim((string) ($datos['titulo'] ?? '')) ?: 'Evento académico', 0, 180, 'UTF-8');
        $descripcionRaw = is_string($datos['descripcion'] ?? null) ? trim($datos['descripcion']) : '';
        $descripcion = $descripcionRaw !== '' ? mb_substr($descripcionRaw, 0, 5000, 'UTF-8') : null;

        $fechaRaw = $datos['fecha'] ?? null;
        $fechaNormalizada = $this->fechaComoYmd($fechaRaw)
            ?? Carbon::now(self::ZONA_HORARIA)->toDateString();

        $horaInicioRaw = is_string($datos['hora_inicio'] ?? null) ? trim($datos['hora_inicio']) : '';
        $horaInicio = $this->parsearHoraEstricto($horaInicioRaw) ?? '08:00:00';

        $horaFinRaw = is_string($datos['hora_fin'] ?? null) ? trim($datos['hora_fin']) : '';
        $horaFin = $horaFinRaw !== '' ? $this->parsearHoraEstricto($horaFinRaw) : null;

        if ($horaFin !== null && $horaFin <= $horaInicio) {
            $horaFin = null;
        }

        $ubicacionRaw = is_string($datos['ubicacion'] ?? null) ? trim($datos['ubicacion']) : '';
        $ubicacion = $ubicacionRaw !== '' ? mb_substr($ubicacionRaw, 0, 120, 'UTF-8') : null;

        $atributos = [
            'docente_id' => $docente->id,
            'titulo' => $titulo,
            'descripcion' => $descripcion,
            'fecha' => $fechaNormalizada,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'ubicacion' => $ubicacion,
            'tipo' => $tipoFinal,
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'es_importante' => in_array($tipoFinal, [
                CalendarioEvento::TIPO_PARCIAL,
                CalendarioEvento::TIPO_IMPORTANTE,
            ], true),
            'notificar_el_dia' => true,
        ];

        if ($tieneColumnasOrigen && $origenTipo !== null && $origenId !== null) {
            $atributos['origen_tipo'] = $origenTipo;
            $atributos['origen_id'] = $origenId;
        }

        $grupo->loadMissing('materia');

        try {
            $evento = DB::transaction(function () use ($atributos, $grupo): CalendarioEvento {
                $evento = CalendarioEvento::create($atributos);
                $evento->grupos()->attach([$grupo->id]);
                $evento->setRelation('grupos', collect([$grupo]));

                return $evento;
            });
        } catch (QueryException $e) {
            if ($tieneColumnasOrigen && $origenTipo !== null && $origenId !== null) {
                $existente = CalendarioEvento::query()
                    ->with('grupos.materia')
                    ->where('origen_tipo', $origenTipo)
                    ->where('origen_id', $origenId)
                    ->first();

                if ($existente !== null) {
                    return [
                        'evento' => $existente,
                        'creado' => false,
                    ];
                }
            }

            throw $e;
        }

        if ($fechaNormalizada === Carbon::now(self::ZONA_HORARIA)->toDateString()) {
            CalendarioNotificacionService::invalidarCacheSyncGlobal();
        }

        return [
            'evento' => $evento,
            'creado' => true,
        ];
    }

    /**
     * Crea un evento de calendario para el docente y sincroniza sus grupos si aplica.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crearEvento(Docente $docente, array $datos): CalendarioEvento
    {
        $validados = $this->validarYPrepararDatosEvento($docente, $datos);

        $atributos = [
            'docente_id' => $docente->id,
            'titulo' => $validados['titulo'],
            'descripcion' => $validados['descripcion'],
            'fecha' => $validados['fecha'],
            'hora_inicio' => $validados['hora_inicio'],
            'hora_fin' => $validados['hora_fin'],
            'ubicacion' => $validados['ubicacion'],
            'tipo' => $validados['tipo'],
            'alcance' => $validados['alcance'],
            'es_importante' => $validados['es_importante'],
            'notificar_el_dia' => $validados['notificar_el_dia'],
        ];

        if ($validados['grupo_ids'] === []) {
            $evento = CalendarioEvento::create($atributos);
            $evento->setRelation('grupos', collect());
        } else {
            $evento = DB::transaction(function () use ($atributos, $validados): CalendarioEvento {
                $evento = CalendarioEvento::create($atributos);
                $evento->grupos()->attach($validados['grupo_ids']);
                $evento->setRelation('grupos', $validados['grupos_modelos']);

                return $evento;
            });
        }

        $hoyBogota = Carbon::now(self::ZONA_HORARIA)->toDateString();

        if ($validados['fecha'] === $hoyBogota && $validados['notificar_el_dia']) {
            CalendarioNotificacionService::invalidarCacheSyncGlobal();
        }

        return $evento;
    }

    /**
     * Actualiza un evento propio del docente y sincroniza sus grupos.
     *
     * @param  array<string, mixed>  $datos
     */
    public function actualizarEvento(Docente $docente, int $eventoId, array $datos): CalendarioEvento
    {
        $validados = $this->validarYPrepararDatosEvento($docente, $datos);
        $fechaAnterior = null;

        $evento = CalendarioEvento::query()
            ->where('docente_id', $docente->id)
            ->findOrFail($eventoId);

        $fechaAnterior = $evento->fecha?->format('Y-m-d');
        $alcanceAnterior = (string) $evento->alcance;
        $cambioFecha = $fechaAnterior !== $validados['fecha'];

        $atributos = [
            'titulo' => $validados['titulo'],
            'descripcion' => $validados['descripcion'],
            'fecha' => $validados['fecha'],
            'hora_inicio' => $validados['hora_inicio'],
            'hora_fin' => $validados['hora_fin'],
            'ubicacion' => $validados['ubicacion'],
            'tipo' => $validados['tipo'],
            'alcance' => $validados['alcance'],
            'es_importante' => $validados['es_importante'],
            'notificar_el_dia' => $validados['notificar_el_dia'],
        ];

        if ($cambioFecha) {
            $atributos['aviso_enviado_at'] = null;
        }

        $requiereSyncGrupos = $validados['alcance'] === CalendarioEvento::ALCANCE_GRUPOS
            || $alcanceAnterior === CalendarioEvento::ALCANCE_GRUPOS;

        if (! $requiereSyncGrupos) {
            $evento->update($atributos);
            $evento->setRelation('grupos', collect());
        } else {
            DB::transaction(function () use ($evento, $atributos, $validados): void {
                $evento->update($atributos);
                $evento->grupos()->sync($validados['grupo_ids']);
            });
            $evento->setRelation('grupos', $validados['grupos_modelos']);
        }

        $hoyBogota = Carbon::now(self::ZONA_HORARIA)->toDateString();

        if (
            ($validados['fecha'] === $hoyBogota && $validados['notificar_el_dia'])
            || $fechaAnterior === $hoyBogota
        ) {
            CalendarioNotificacionService::invalidarCacheSyncGlobal();
        }

        return $evento;
    }

    /**
     * Elimina un evento propio del docente junto con sus notificaciones asociadas.
     */
    public function eliminarEvento(Docente $docente, int $eventoId): void
    {
        $eraHoy = false;

        DB::transaction(function () use ($docente, $eventoId, &$eraHoy): void {
            $evento = CalendarioEvento::query()
                ->where('docente_id', $docente->id)
                ->findOrFail($eventoId);

            $hoyBogota = Carbon::now(self::ZONA_HORARIA)->toDateString();
            $eraHoy = $evento->fecha?->format('Y-m-d') === $hoyBogota;

            if (CalendarioNotificacionService::tablaDisponible()) {
                CalendarioNotificacion::query()
                    ->whereIn('origen_tipo', [
                        CalendarioNotificacion::ORIGEN_EVENTO,
                        CalendarioNotificacion::ORIGEN_EVENTO_CREADO,
                    ])
                    ->where('origen_id', $evento->id)
                    ->delete();
            }

            if ($evento->alcance === CalendarioEvento::ALCANCE_GRUPOS) {
                $evento->grupos()->detach();
            }

            $evento->delete();
        });

        if ($eraHoy) {
            CalendarioNotificacionService::invalidarCacheSyncGlobal();
        }
    }

    /**
     * Alterna la marca de importante de un evento propio del docente.
     */
    public function alternarImportante(Docente $docente, int $eventoId): CalendarioEvento
    {
        $evento = CalendarioEvento::query()
            ->where('docente_id', $docente->id)
            ->findOrFail($eventoId);

        $evento->es_importante = ! (bool) $evento->es_importante;
        $evento->save();

        return $evento;
    }

    /**
     * Obtiene y ordena todos los items de calendario visibles para el docente en el rango.
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerItemsEnRangoParaDocente(
        Docente $docente,
        CarbonInterface $inicio,
        CarbonInterface $fin,
        ?int $grupoFiltroId = null,
        ?int $periodoId = null
    ): array {
        [$inicioDia, $finDia] = $this->normalizarRangoDias($inicio, $fin);

        if ($finDia->lt($inicioDia)) {
            return [];
        }

        if ($docente->relationLoaded('grupos')) {
            /** @var Collection<int, Grupo> $gruposDocente */
            $gruposDocente = $docente->getRelation('grupos');
            $gruposDocente->loadMissing('materia');
        } else {
            $gruposDocente = Grupo::query()
                ->with('materia')
                ->where('docente_id', $docente->id)
                ->get();
        }

        if ($periodoId !== null && Grupo::columnaPeriodoDisponible()) {
            $gruposDocente = $gruposDocente
                ->filter(static fn (Grupo $g): bool => (int) $g->periodo_id === $periodoId)
                ->values();
        }

        $gruposVisibles = $grupoFiltroId !== null
            ? $gruposDocente->where('id', $grupoFiltroId)->values()
            : $gruposDocente;

        if ($grupoFiltroId !== null && $gruposVisibles->isEmpty()) {
            return [];
        }

        $items = [];

        if (self::tablasDisponibles()) {
            $inicioStr = $inicioDia->toDateString();
            $finStr = $finDia->toDateString();

            $eventos = CalendarioEvento::query()
                ->where('docente_id', $docente->id)
                ->whereDate('fecha', '>=', $inicioStr)
                ->whereDate('fecha', '<=', $finStr)
                ->when($grupoFiltroId !== null, function ($query) use ($grupoFiltroId): void {
                    $query->where(function ($sub) use ($grupoFiltroId): void {
                        $sub->whereIn('alcance', [
                            CalendarioEvento::ALCANCE_TODOS_GRUPOS,
                            CalendarioEvento::ALCANCE_TODOS_ALUMNOS,
                        ])->orWhere(function ($gruposQuery) use ($grupoFiltroId): void {
                            $gruposQuery->where('alcance', CalendarioEvento::ALCANCE_GRUPOS)
                                ->whereHas('grupos', fn ($gq) => $gq->where('grupos.id', $grupoFiltroId));
                        });
                    });
                })
                ->get();

            $gruposPorEvento = $this->cargarGruposPorEvento($eventos, $gruposDocente);

            if ($periodoId !== null) {
                $eventos = $this->filtrarEventosPorPeriodoSeleccionado(
                    $eventos,
                    (int) $docente->id,
                    $periodoId,
                    $gruposDocente,
                    $gruposPorEvento
                );
            } else {
                $eventos = $this->filtrarEventosPeriodoVigentes($eventos);
            }

            foreach ($eventos as $evento) {
                $items[] = $this->normalizarEvento(
                    $evento,
                    true,
                    null,
                    $gruposPorEvento[(int) $evento->id] ?? collect()
                );
            }
        }

        $items = array_merge($items, $this->agregarFuentesAcademicas($gruposVisibles, $inicioDia, $finDia));

        return $this->ordenarItems($items);
    }

    /**
     * Obtiene y ordena todos los items de calendario visibles para el estudiante en el rango.
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerItemsEnRangoParaEstudiante(
        Estudiante $estudiante,
        CarbonInterface $inicio,
        CarbonInterface $fin,
        ?int $grupoFiltroId = null
    ): array {
        [$inicioDia, $finDia] = $this->normalizarRangoDias($inicio, $fin);

        if ($finDia->lt($inicioDia)) {
            return [];
        }

        if ($estudiante->relationLoaded('grupos')) {
            /** @var Collection<int, Grupo> $gruposEstudiante */
            $gruposEstudiante = $estudiante->getRelation('grupos');
            $gruposEstudiante->loadMissing('materia');
        } else {
            $gruposEstudiante = Grupo::query()
                ->with('materia')
                ->whereHas('estudiantes', fn ($query) => $query->where('estudiantes.id', $estudiante->id))
                ->get();
        }

        if ($grupoFiltroId !== null) {
            $gruposVisibles = $gruposEstudiante->where('id', $grupoFiltroId)->values();

            if ($gruposVisibles->isEmpty()) {
                return [];
            }
        } else {
            $gruposVisibles = $gruposEstudiante;
        }

        $grupoIdsVisibles = $gruposVisibles->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
        $docenteIdsVisibles = $gruposVisibles->pluck('docente_id')->map(fn ($id): int => (int) $id)->unique()->values()->all();

        $items = [];

        if (self::tablasDisponibles()) {
            $inicioStr = $inicioDia->toDateString();
            $finStr = $finDia->toDateString();

            $eventos = CalendarioEvento::query()
                ->whereDate('fecha', '>=', $inicioStr)
                ->whereDate('fecha', '<=', $finStr)
                ->where(function ($query) use ($docenteIdsVisibles, $grupoIdsVisibles): void {
                    $query->where('alcance', CalendarioEvento::ALCANCE_TODOS_ALUMNOS);

                    if ($docenteIdsVisibles !== []) {
                        $query->orWhere(function ($todosGruposQuery) use ($docenteIdsVisibles): void {
                            $todosGruposQuery->where('alcance', CalendarioEvento::ALCANCE_TODOS_GRUPOS)
                                ->whereIn('docente_id', $docenteIdsVisibles);
                        });
                    }

                    if ($grupoIdsVisibles !== []) {
                        $query->orWhere(function ($gruposQuery) use ($grupoIdsVisibles): void {
                            $gruposQuery->where('alcance', CalendarioEvento::ALCANCE_GRUPOS)
                                ->whereHas('grupos', fn ($gq) => $gq->whereIn('grupos.id', $grupoIdsVisibles));
                        });
                    }
                })
                ->get();

            $eventos = $this->filtrarEventosPeriodoVigentes($eventos);
            $gruposPorEvento = $this->cargarGruposPorEvento($eventos, $gruposVisibles);

            $actividadesIndividualesOcultas = [];
            if (self::columnasOrigenDisponibles() && ActividadesService::columnasIndividualesDisponibles()) {
                $idsOrigenActividad = $eventos
                    ->filter(fn ($ev): bool => $ev->origen_tipo === CalendarioEvento::ORIGEN_ACTIVIDAD_IA && $ev->origen_id !== null)
                    ->pluck('origen_id')
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                if ($idsOrigenActividad !== []) {
                    $visiblesIds = Actividad::query()
                        ->whereIn('id', $idsOrigenActividad)
                        ->visiblesParaEstudiante((int) $estudiante->id)
                        ->pluck('id')
                        ->map(fn ($id): int => (int) $id)
                        ->all();

                    foreach ($idsOrigenActividad as $idOrigen) {
                        if (! in_array($idOrigen, $visiblesIds, true)) {
                            $actividadesIndividualesOcultas[$idOrigen] = true;
                        }
                    }
                }
            }

            foreach ($eventos as $evento) {
                if (
                    self::columnasOrigenDisponibles()
                    && $evento->origen_tipo === CalendarioEvento::ORIGEN_ACTIVIDAD_IA
                    && isset($actividadesIndividualesOcultas[(int) $evento->origen_id])
                ) {
                    continue;
                }

                $items[] = $this->normalizarEvento(
                    $evento,
                    false,
                    $gruposVisibles,
                    $gruposPorEvento[(int) $evento->id] ?? collect()
                );
            }
        }

        $items = array_merge($items, $this->agregarFuentesAcademicas($gruposVisibles, $inicioDia, $finDia, (int) $estudiante->id));

        return $this->ordenarItems($items);
    }

    /**
     * Obtiene en una sola pasada los items del rango visible y los próximos importantes del docente.
     *
     * @return array{
     *     items_rango: array<int, array<string, mixed>>,
     *     eventos_importantes: array<int, array<string, mixed>>
     * }
     */
    public function obtenerDatosCalendarioParaDocente(
        Docente $docente,
        CarbonInterface $inicioRango,
        CarbonInterface $finRango,
        ?int $grupoFiltroId = null,
        int $limiteImportantes = 3,
        ?CarbonInterface $desdeImportantes = null,
        ?int $periodoId = null
    ): array {
        [$inicioVista, $finVista] = $this->normalizarRangoDias($inicioRango, $finRango);
        [$inicioImp, $finImp] = $this->rangoProximos60Dias($desdeImportantes);

        $inicioUnion = $inicioVista->lt($inicioImp) ? $inicioVista->copy() : $inicioImp->copy();
        $finUnion = $finVista->gt($finImp) ? $finVista->copy() : $finImp->copy();

        if ($inicioUnion->diffInDays($finUnion) <= 150) {
            $todos = $this->obtenerItemsEnRangoParaDocente($docente, $inicioUnion, $finUnion, $grupoFiltroId, $periodoId);

            return $this->particionarItemsCalendario(
                $todos,
                $inicioVista->toDateString(),
                $finVista->toDateString(),
                $inicioImp->toDateString(),
                $finImp->toDateString(),
                $limiteImportantes
            );
        }

        return [
            'items_rango' => $this->obtenerItemsEnRangoParaDocente($docente, $inicioVista, $finVista, $grupoFiltroId, $periodoId),
            'eventos_importantes' => $this->eventosImportantesProximosParaDocente(
                $docente,
                $limiteImportantes,
                $desdeImportantes,
                $grupoFiltroId,
                $periodoId
            ),
        ];
    }

    /**
     * Obtiene en una sola pasada los items del rango visible y los próximos importantes del estudiante.
     *
     * @return array{
     *     items_rango: array<int, array<string, mixed>>,
     *     eventos_importantes: array<int, array<string, mixed>>
     * }
     */
    public function obtenerDatosCalendarioParaEstudiante(
        Estudiante $estudiante,
        CarbonInterface $inicioRango,
        CarbonInterface $finRango,
        ?int $grupoFiltroId = null,
        int $limiteImportantes = 3,
        ?CarbonInterface $desdeImportantes = null
    ): array {
        [$inicioVista, $finVista] = $this->normalizarRangoDias($inicioRango, $finRango);
        [$inicioImp, $finImp] = $this->rangoProximos60Dias($desdeImportantes);

        $inicioUnion = $inicioVista->lt($inicioImp) ? $inicioVista->copy() : $inicioImp->copy();
        $finUnion = $finVista->gt($finImp) ? $finVista->copy() : $finImp->copy();

        if ($inicioUnion->diffInDays($finUnion) <= 150) {
            $todos = $this->obtenerItemsEnRangoParaEstudiante($estudiante, $inicioUnion, $finUnion, $grupoFiltroId);

            return $this->particionarItemsCalendario(
                $todos,
                $inicioVista->toDateString(),
                $finVista->toDateString(),
                $inicioImp->toDateString(),
                $finImp->toDateString(),
                $limiteImportantes
            );
        }

        return [
            'items_rango' => $this->obtenerItemsEnRangoParaEstudiante($estudiante, $inicioVista, $finVista, $grupoFiltroId),
            'eventos_importantes' => $this->eventosImportantesProximosParaEstudiante(
                $estudiante,
                $limiteImportantes,
                $desdeImportantes,
                $grupoFiltroId
            ),
        ];
    }

    /**
     * Lista los próximos eventos importantes y entregas/evaluaciones del docente en los próximos 60 días.
     *
     * @return array<int, array<string, mixed>>
     */
    public function eventosImportantesProximosParaDocente(
        Docente $docente,
        int $limite = 3,
        ?CarbonInterface $desde = null,
        ?int $grupoFiltroId = null,
        ?int $periodoId = null
    ): array {
        [$inicio, $fin] = $this->rangoProximos60Dias($desde);
        $items = $this->obtenerItemsEnRangoParaDocente($docente, $inicio, $fin, $grupoFiltroId, $periodoId);

        return $this->filtrarYLimitarImportantes($items, $limite);
    }

    /**
     * Lista los próximos eventos importantes y entregas/evaluaciones del estudiante en los próximos 60 días.
     *
     * @return array<int, array<string, mixed>>
     */
    public function eventosImportantesProximosParaEstudiante(
        Estudiante $estudiante,
        int $limite = 3,
        ?CarbonInterface $desde = null,
        ?int $grupoFiltroId = null
    ): array {
        [$inicio, $fin] = $this->rangoProximos60Dias($desde);
        $items = $this->obtenerItemsEnRangoParaEstudiante($estudiante, $inicio, $fin, $grupoFiltroId);

        return $this->filtrarYLimitarImportantes($items, $limite);
    }

    /**
     * Devuelve los items de la semana actual (lunes a domingo en America/Bogota) para docente o estudiante.
     *
     * @return array<int, array<string, mixed>>
     */
    public function eventosSemanaParaUsuario(User $user, ?CarbonInterface $referencia = null): array
    {
        $ref = ($referencia ? Carbon::instance($referencia)->copy() : Carbon::now(self::ZONA_HORARIA))
            ->setTimezone(self::ZONA_HORARIA);

        $inicio = $ref->copy()->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
        $fin = $ref->copy()->endOfWeek(CarbonInterface::SUNDAY)->startOfDay();

        $docente = $user->docente;

        if ($docente !== null) {
            return $this->obtenerItemsEnRangoParaDocente($docente, $inicio, $fin);
        }

        $estudiante = $user->estudiante;

        if ($estudiante !== null) {
            return $this->obtenerItemsEnRangoParaEstudiante($estudiante, $inicio, $fin);
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{
     *     titulo: string,
     *     descripcion: ?string,
     *     fecha: string,
     *     hora_inicio: string,
     *     hora_fin: ?string,
     *     ubicacion: ?string,
     *     tipo: string,
     *     alcance: string,
     *     es_importante: bool,
     *     notificar_el_dia: bool,
     *     grupo_ids: array<int, int>
     * }
     */
    private function validarYPrepararDatosEvento(Docente $docente, array $datos): array
    {
        $titulo = trim((string) ($datos['titulo'] ?? ''));
        $descripcionRaw = is_string($datos['descripcion'] ?? null)
            ? trim($datos['descripcion'])
            : '';
        $descripcion = $descripcionRaw !== '' ? $descripcionRaw : null;

        $ubicacionRaw = is_string($datos['ubicacion'] ?? null)
            ? trim($datos['ubicacion'])
            : '';
        $ubicacion = $ubicacionRaw !== '' ? $ubicacionRaw : null;

        $fechaInput = $datos['fecha'] ?? null;

        if ($fechaInput instanceof CarbonInterface) {
            $fechaInput = $fechaInput->copy()->setTimezone(self::ZONA_HORARIA)->toDateString();
        } elseif (is_string($fechaInput)) {
            $fechaInput = trim($fechaInput);
        }

        $tipo = isset($datos['tipo']) && trim((string) $datos['tipo']) !== ''
            ? trim((string) $datos['tipo'])
            : CalendarioEvento::TIPO_EVENTO;

        $alcance = isset($datos['alcance']) && trim((string) $datos['alcance']) !== ''
            ? trim((string) $datos['alcance'])
            : CalendarioEvento::ALCANCE_TODOS_GRUPOS;

        $horaInicioRaw = is_string($datos['hora_inicio'] ?? null)
            ? trim($datos['hora_inicio'])
            : '';

        $horaFinRaw = is_string($datos['hora_fin'] ?? null)
            ? trim($datos['hora_fin'])
            : '';

        $validator = Validator::make([
            'titulo' => $titulo,
            'descripcion' => $descripcion,
            'fecha' => $fechaInput,
            'hora_inicio' => $horaInicioRaw,
            'hora_fin' => $horaFinRaw !== '' ? $horaFinRaw : null,
            'ubicacion' => $ubicacion,
            'tipo' => $tipo,
            'alcance' => $alcance,
        ], [
            'titulo' => ['required', 'string', 'max:180'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'fecha' => ['required', 'date'],
            'hora_inicio' => ['required', 'string'],
            'hora_fin' => ['nullable', 'string'],
            'ubicacion' => ['nullable', 'string', 'max:120'],
            'tipo' => ['required', 'string', Rule::in(CalendarioEvento::TIPOS)],
            'alcance' => ['required', 'string', Rule::in(CalendarioEvento::ALCANCES)],
        ], [
            'titulo.required' => 'El título del evento es obligatorio.',
            'titulo.max' => 'El título no puede superar los 180 caracteres.',
            'fecha.required' => 'La fecha del evento es obligatoria.',
            'fecha.date' => 'La fecha del evento no tiene un formato válido.',
            'hora_inicio.required' => 'La hora de inicio es obligatoria.',
            'ubicacion.max' => 'La ubicación no puede superar los 120 caracteres.',
            'tipo.in' => 'El tipo de evento seleccionado no es válido.',
            'alcance.in' => 'El alcance seleccionado no es válido.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $fechaNormalizada = Carbon::hasFormat((string) $fechaInput, 'Y-m-d')
            ? Carbon::createFromFormat('Y-m-d', (string) $fechaInput, self::ZONA_HORARIA)->toDateString()
            : Carbon::parse((string) $fechaInput, self::ZONA_HORARIA)->toDateString();

        $horaInicio = $this->parsearHoraEstricto($horaInicioRaw);

        if ($horaInicio === null) {
            throw ValidationException::withMessages([
                'hora_inicio' => 'La hora de inicio debe tener formato HH:MM o HH:MM:SS.',
            ]);
        }

        $horaFin = null;

        if ($horaFinRaw !== '') {
            $horaFin = $this->parsearHoraEstricto($horaFinRaw);

            if ($horaFin === null) {
                throw ValidationException::withMessages([
                    'hora_fin' => 'La hora de fin debe tener formato HH:MM o HH:MM:SS.',
                ]);
            }

            $inicioCarbon = Carbon::createFromFormat('H:i:s', $horaInicio);
            $finCarbon = Carbon::createFromFormat('H:i:s', $horaFin);

            if ($finCarbon->lessThanOrEqualTo($inicioCarbon)) {
                throw ValidationException::withMessages([
                    'hora_fin' => 'La hora de fin debe ser posterior a la hora de inicio.',
                ]);
            }
        }

        $esImportante = array_key_exists('es_importante', $datos)
            ? $this->normalizarBooleano($datos['es_importante'], false)
            : ($tipo === CalendarioEvento::TIPO_IMPORTANTE);

        $notificarElDia = array_key_exists('notificar_el_dia', $datos)
            ? $this->normalizarBooleano($datos['notificar_el_dia'], true)
            : true;

        $grupoIds = [];
        $gruposModelos = collect();

        if ($alcance === CalendarioEvento::ALCANCE_GRUPOS) {
            $grupoIds = array_values(array_unique(array_filter(
                array_map('intval', (array) ($datos['grupo_ids'] ?? [])),
                fn (int $id): bool => $id > 0
            )));

            if ($grupoIds === []) {
                throw ValidationException::withMessages([
                    'grupo_ids' => 'Debes seleccionar al menos un grupo para este evento.',
                ]);
            }

            if ($docente->relationLoaded('grupos')) {
                /** @var Collection<int, Grupo> $gruposCargados */
                $gruposCargados = $docente->getRelation('grupos');
                $gruposModelos = $gruposCargados
                    ->whereIn('id', $grupoIds)
                    ->values();
            } else {
                $gruposModelos = Grupo::query()
                    ->with('materia')
                    ->where('docente_id', $docente->id)
                    ->whereIn('id', $grupoIds)
                    ->get();
            }

            if ($gruposModelos->count() !== count($grupoIds)) {
                throw ValidationException::withMessages([
                    'grupo_ids' => 'Todos los grupos seleccionados deben pertenecer al docente autenticado.',
                ]);
            }
        }

        return [
            'titulo' => $titulo,
            'descripcion' => $descripcion,
            'fecha' => $fechaNormalizada,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'ubicacion' => $ubicacion,
            'tipo' => $tipo,
            'alcance' => $alcance,
            'es_importante' => $esImportante,
            'notificar_el_dia' => $notificarElDia,
            'grupo_ids' => $grupoIds,
            'grupos_modelos' => $gruposModelos,
        ];
    }

    /**
     * Construye los items provenientes de clases, actividades/talleres, evaluaciones digitales y manuales.
     *
     * @param  Collection<int, Grupo>  $gruposVisibles
     * @return array<int, array<string, mixed>>
     */
    private function agregarFuentesAcademicas(
        Collection $gruposVisibles,
        Carbon $inicioDia,
        Carbon $finDia,
        ?int $estudianteId = null
    ): array {
        if ($gruposVisibles->isEmpty()) {
            return [];
        }

        $items = [];
        $gruposPorId = $gruposVisibles->keyBy('id');
        $grupoIds = $gruposVisibles->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
        $inicioStr = $inicioDia->toDateString();
        $finStr = $finDia->toDateString();

        // 2. Clases recurrentes según dia_clase del grupo.
        foreach ($gruposVisibles as $grupo) {
            $diaIso = $this->diaClaseAIso($grupo->dia_clase);

            if ($diaIso === null) {
                continue;
            }

            $nombreMateria = (string) ($grupo->materia?->nombre ?? 'Materia');
            $horaInicio = $this->horaHHMM($grupo->hora_inicio);
            $horaFin = $this->horaHHMM($grupo->hora_fin);
            $horaTexto = $this->formatearRangoHoras($horaInicio, $horaFin, 'Horario por definir');
            $horaCorta = $horaInicio !== null
                ? ($this->formato12h($horaInicio) ?? 'Horario por definir')
                : 'Horario por definir';
            $subtitulo = $grupo->jornada
                ? "Jornada {$grupo->jornada}"
                : "Semestre {$grupo->semestre} - {$grupo->anio}";

            $cursor = $inicioDia->copy();

            while ($cursor->lte($finDia)) {
                if ($cursor->dayOfWeekIso === $diaIso) {
                    $fechaStr = $cursor->toDateString();
                    $items[] = [
                        'clave' => "clase-{$grupo->id}-{$fechaStr}",
                        'origen_tipo' => 'clase',
                        'origen_id' => (int) $grupo->id,
                        'fecha' => $fechaStr,
                        'hora_inicio' => $horaInicio,
                        'hora_fin' => $horaFin,
                        'hora_texto' => $horaTexto,
                        'hora_corta' => $horaCorta,
                        'orden_hora' => $horaInicio ?? '99:99',
                        'titulo' => "Clase: {$nombreMateria}",
                        'descripcion' => null,
                        'ubicacion' => null,
                        'subtitulo' => $subtitulo,
                        'etiqueta' => 'Clase',
                        'color' => 'emerald',
                        'es_importante' => false,
                        'editable' => false,
                        'notificar_el_dia' => false,
                        'aviso_enviado' => false,
                        'grupo_ids' => [(int) $grupo->id],
                        'alcance' => null,
                        'tipo' => 'clase',
                    ];
                }

                $cursor->addDay();
            }
        }

        // 3. Talleres y actividades.
        $actividades = Actividad::query()
            ->whereIn('grupo_id', $grupoIds)
            ->when($estudianteId !== null, fn ($query) => $query->visiblesParaEstudiante($estudianteId))
            ->whereDate('fecha_limite', '>=', $inicioStr)
            ->whereDate('fecha_limite', '<=', $finStr)
            ->get();

        // 4. Parciales y Quizzes digitales publicados (nunca borradores).
        $digitales = EvaluacionDigital::query()
            ->whereIn('grupo_id', $grupoIds)
            ->where('estado', EvaluacionDigital::ESTADO_PUBLICADA)
            ->whereDate('fecha', '>=', $inicioStr)
            ->whereDate('fecha', '<=', $finStr)
            ->get();

        $actividadesCubiertasPorEvento = [];
        $digitalesCubiertasPorEvento = [];

        if (
            self::tablasDisponibles()
            && self::columnasOrigenDisponibles()
            && ($actividades->isNotEmpty() || $digitales->isNotEmpty())
        ) {
            $actividadIds = $actividades->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
            $digitalIds = $digitales->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

            $cubiertos = DB::table('calendario_eventos')
                ->where(function ($query) use ($actividadIds, $digitalIds): void {
                    if ($actividadIds !== []) {
                        $query->orWhere(function ($q) use ($actividadIds): void {
                            $q->where('origen_tipo', CalendarioEvento::ORIGEN_ACTIVIDAD_IA)
                                ->whereIn('origen_id', $actividadIds);
                        });
                    }

                    if ($digitalIds !== []) {
                        $query->orWhere(function ($q) use ($digitalIds): void {
                            $q->where('origen_tipo', CalendarioEvento::ORIGEN_EVALUACION_DIGITAL_IA)
                                ->whereIn('origen_id', $digitalIds);
                        });
                    }
                })
                ->get(['origen_tipo', 'origen_id']);

            foreach ($cubiertos as $fila) {
                if ($fila->origen_tipo === CalendarioEvento::ORIGEN_ACTIVIDAD_IA) {
                    $actividadesCubiertasPorEvento[(int) $fila->origen_id] = true;
                } elseif ($fila->origen_tipo === CalendarioEvento::ORIGEN_EVALUACION_DIGITAL_IA) {
                    $digitalesCubiertasPorEvento[(int) $fila->origen_id] = true;
                }
            }
        }

        foreach ($actividades as $actividad) {
            if (isset($actividadesCubiertasPorEvento[(int) $actividad->id])) {
                continue;
            }

            $grupo = $gruposPorId->get($actividad->grupo_id);
            $nombreMateria = (string) ($grupo?->materia?->nombre ?? 'Materia');
            $tipoRaw = trim((string) $actividad->tipo);
            $esTaller = mb_strtolower($tipoRaw, 'UTF-8') === 'taller';
            $titulo = $esTaller
                ? "Entrega Taller: {$actividad->titulo}"
                : ucfirst($tipoRaw).": {$actividad->titulo}";

            $horaInicio = $this->horaHHMM($actividad->hora_limite);
            $horaTexto = $horaInicio !== null
                ? ($this->formato12h($horaInicio) ?? 'Todo el día')
                : 'Todo el día';

            $fechaStr = $this->fechaComoYmd($actividad->fecha_limite);

            if ($fechaStr === null) {
                continue;
            }

            $descripcion = is_string($actividad->descripcion) && trim($actividad->descripcion) !== ''
                ? trim($actividad->descripcion)
                : null;

            $items[] = [
                'clave' => "taller-{$actividad->id}",
                'origen_tipo' => CalendarioNotificacion::ORIGEN_TALLER,
                'origen_id' => (int) $actividad->id,
                'fecha' => $fechaStr,
                'hora_inicio' => $horaInicio,
                'hora_fin' => null,
                'hora_texto' => $horaTexto,
                'hora_corta' => $horaTexto,
                'orden_hora' => $horaInicio ?? '99:99',
                'titulo' => $titulo,
                'descripcion' => $descripcion,
                'ubicacion' => null,
                'subtitulo' => $nombreMateria,
                'etiqueta' => $nombreMateria,
                'color' => 'blue',
                'es_importante' => false,
                'editable' => false,
                'notificar_el_dia' => true,
                'aviso_enviado' => false,
                'grupo_ids' => [(int) $actividad->grupo_id],
                'alcance' => null,
                'tipo' => $tipoRaw,
            ];
        }

        foreach ($digitales as $eval) {
            if (isset($digitalesCubiertasPorEvento[(int) $eval->id])) {
                continue;
            }

            $grupo = $gruposPorId->get($eval->grupo_id);
            $nombreMateria = (string) ($grupo?->materia?->nombre ?? 'Materia');
            $esParcial = $eval->tipo === EvaluacionDigital::TIPO_PARCIAL;

            $titulo = $esParcial
                ? ($eval->parcial ? "{$eval->parcial} — " : 'Parcial — ').$eval->titulo
                : "Quiz — {$eval->titulo}";

            $horaInicio = $this->horaHHMM($eval->hora_inicio);
            $horaFin = $this->horaHHMM($eval->hora_fin);
            $horaTexto = $this->formatearRangoHoras($horaInicio, $horaFin, 'Todo el día');
            $horaCorta = $horaInicio !== null
                ? ($this->formato12h($horaInicio) ?? 'Todo el día')
                : 'Todo el día';

            $fechaStr = $this->fechaComoYmd($eval->fecha);

            if ($fechaStr === null) {
                continue;
            }

            $items[] = [
                'clave' => "digital-{$eval->id}",
                'origen_tipo' => CalendarioNotificacion::ORIGEN_EVALUACION_DIGITAL,
                'origen_id' => (int) $eval->id,
                'fecha' => $fechaStr,
                'hora_inicio' => $horaInicio,
                'hora_fin' => $horaFin,
                'hora_texto' => $horaTexto,
                'hora_corta' => $horaCorta,
                'orden_hora' => $horaInicio ?? '99:99',
                'titulo' => $titulo,
                'descripcion' => null,
                'ubicacion' => null,
                'subtitulo' => $nombreMateria,
                'etiqueta' => $esParcial ? 'Parcial' : 'Quiz',
                'color' => $esParcial ? 'rose' : 'violet',
                'es_importante' => $esParcial,
                'editable' => false,
                'notificar_el_dia' => true,
                'aviso_enviado' => false,
                'grupo_ids' => [(int) $eval->grupo_id],
                'alcance' => null,
                'tipo' => (string) $eval->tipo,
            ];
        }

        // 5. Evaluaciones manuales con fecha explícita, excluyendo vinculadas a actividad o digital publicada.
        $manuales = Evaluacion::query()
            ->whereIn('grupo_id', $grupoIds)
            ->whereNotNull('fecha')
            ->whereDate('fecha', '>=', $inicioStr)
            ->whereDate('fecha', '<=', $finStr)
            ->whereNull('actividad_id')
            ->whereDoesntHave('evaluacionDigital', function ($query): void {
                $query->where('estado', EvaluacionDigital::ESTADO_PUBLICADA);
            })
            ->get();

        foreach ($manuales as $eval) {
            $grupo = $gruposPorId->get($eval->grupo_id);
            $nombreMateria = (string) ($grupo?->materia?->nombre ?? 'Materia');
            $tipoRaw = trim((string) $eval->tipo);
            $esParcial = mb_strtolower($tipoRaw, 'UTF-8') === 'parcial';

            $fechaStr = $this->fechaComoYmd($eval->fecha);

            if ($fechaStr === null) {
                continue;
            }

            $items[] = [
                'clave' => "evaluacion-{$eval->id}",
                'origen_tipo' => CalendarioNotificacion::ORIGEN_EVALUACION,
                'origen_id' => (int) $eval->id,
                'fecha' => $fechaStr,
                'hora_inicio' => null,
                'hora_fin' => null,
                'hora_texto' => 'Todo el día',
                'hora_corta' => 'Todo el día',
                'orden_hora' => '99:99',
                'titulo' => "{$eval->nombre} — {$nombreMateria}",
                'descripcion' => null,
                'ubicacion' => null,
                'subtitulo' => $nombreMateria,
                'etiqueta' => $esParcial ? 'Parcial' : ucfirst($tipoRaw),
                'color' => $esParcial ? 'rose' : 'amber',
                'es_importante' => $esParcial,
                'editable' => false,
                'notificar_el_dia' => true,
                'aviso_enviado' => false,
                'grupo_ids' => [(int) $eval->grupo_id],
                'alcance' => null,
                'tipo' => $tipoRaw,
            ];
        }

        return $items;
    }

    /**
     * Carga en una sola consulta ligera la tabla pivote calendario_evento_grupo
     * únicamente para eventos con alcance 'grupos', reutilizando los grupos ya cargados en memoria.
     *
     * @param  Collection<int, CalendarioEvento>  $eventos
     * @param  Collection<int, Grupo>  $gruposDisponibles
     * @return array<int, Collection<int, Grupo>>
     */
    private function cargarGruposPorEvento(Collection $eventos, Collection $gruposDisponibles): array
    {
        $idsConGrupos = $eventos
            ->filter(fn (CalendarioEvento $evento): bool => $evento->alcance === CalendarioEvento::ALCANCE_GRUPOS)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        if ($idsConGrupos === []) {
            return [];
        }

        $gruposPorId = $gruposDisponibles->keyBy('id');

        $pivotes = DB::table('calendario_evento_grupo')
            ->whereIn('calendario_evento_id', $idsConGrupos)
            ->get(['calendario_evento_id', 'grupo_id']);

        $resultado = [];

        foreach ($pivotes as $fila) {
            $eventoId = (int) $fila->calendario_evento_id;
            $grupo = $gruposPorId->get((int) $fila->grupo_id);

            if ($grupo !== null) {
                $resultado[$eventoId][] = $grupo;
            }
        }

        return array_map(
            fn (array $lista): Collection => collect($lista),
            $resultado
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{
     *     items_rango: array<int, array<string, mixed>>,
     *     eventos_importantes: array<int, array<string, mixed>>
     * }
     */
    private function particionarItemsCalendario(
        array $items,
        string $inicioVistaStr,
        string $finVistaStr,
        string $inicioImpStr,
        string $finImpStr,
        int $limiteImportantes
    ): array {
        $itemsRango = [];
        $candidatosImportantes = [];

        foreach ($items as $item) {
            $fecha = (string) ($item['fecha'] ?? '');

            if ($fecha >= $inicioVistaStr && $fecha <= $finVistaStr) {
                $itemsRango[] = $item;
            }

            if ($fecha >= $inicioImpStr && $fecha <= $finImpStr) {
                $candidatosImportantes[] = $item;
            }
        }

        return [
            'items_rango' => $itemsRango,
            'eventos_importantes' => $this->filtrarYLimitarImportantes($candidatosImportantes, $limiteImportantes),
        ];
    }

    /**
     * Normaliza un evento del docente recién guardado/actualizado para refrescar estado en memoria sin re-consultar BD.
     *
     * @return array<string, mixed>
     */
    public function normalizarEventoParaDocente(CalendarioEvento $evento): array
    {
        $grupos = $evento->relationLoaded('grupos') ? $evento->grupos : null;

        return $this->normalizarEvento($evento, true, null, $grupos);
    }

    /**
     * Normaliza un registro de CalendarioEvento al formato unificado de item de calendario.
     *
     * @param  Collection<int, Grupo>|null  $gruposVisiblesEstudiante
     * @param  Collection<int, Grupo>|null  $gruposPrecargados
     * @return array<string, mixed>
     */
    private function normalizarEvento(
        CalendarioEvento $evento,
        bool $editable,
        ?Collection $gruposVisiblesEstudiante = null,
        ?Collection $gruposPrecargados = null
    ): array {
        $horaInicio = $this->horaHHMM($evento->hora_inicio);
        $horaFin = $this->horaHHMM($evento->hora_fin);
        $horaTexto = $this->formatearRangoHoras($horaInicio, $horaFin, 'Todo el día');
        $horaCorta = $horaInicio !== null
            ? ($this->formato12h($horaInicio) ?? 'Todo el día')
            : 'Todo el día';

        $esImportante = (bool) $evento->es_importante;
        $esDestacadoRose = $esImportante || in_array($evento->tipo, [
            CalendarioEvento::TIPO_IMPORTANTE,
            CalendarioEvento::TIPO_PARCIAL,
        ], true);

        if ($esDestacadoRose) {
            $color = 'rose';
        } elseif ($evento->tipo === CalendarioEvento::TIPO_QUIZ) {
            $color = 'violet';
        } elseif (in_array($evento->tipo, [
            CalendarioEvento::TIPO_INSTITUCIONAL,
            CalendarioEvento::TIPO_REUNION,
            CalendarioEvento::TIPO_TUTORIA,
        ], true)) {
            $color = 'amber';
        } else {
            $color = 'blue';
        }

        $etiqueta = $esDestacadoRose && in_array($evento->tipo, [
            CalendarioEvento::TIPO_EVENTO,
            CalendarioEvento::TIPO_IMPORTANTE,
        ], true)
            ? 'Importante'
            : $evento->etiquetaTipo();

        $gruposAsociados = $gruposPrecargados ?? $evento->grupos;

        if ($gruposVisiblesEstudiante !== null && $gruposPrecargados === null) {
            $idsVisibles = $gruposVisiblesEstudiante->pluck('id')->map(fn ($id): int => (int) $id)->all();
            $gruposAsociados = $gruposAsociados
                ->filter(fn (Grupo $grupo): bool => in_array((int) $grupo->id, $idsVisibles, true))
                ->values();
        }

        $grupoIds = $gruposAsociados->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        $esDocente = $editable;

        if (
            self::columnasOrigenDisponibles()
            && (
                in_array($evento->origen_tipo, CalendarioEvento::ORIGENES_PERIODO, true)
                || CalendarioEvento::esOrigenCobroMensualidad($evento->origen_tipo)
            )
        ) {
            $editable = false;
        }

        $subtitulo = $this->resolverSubtituloEvento($evento, $gruposAsociados, $esDocente);

        $descripcion = is_string($evento->descripcion) && trim($evento->descripcion) !== ''
            ? trim($evento->descripcion)
            : null;
        $ubicacion = is_string($evento->ubicacion) && trim($evento->ubicacion) !== ''
            ? trim($evento->ubicacion)
            : null;

        return [
            'clave' => "evento-{$evento->id}",
            'origen_tipo' => CalendarioNotificacion::ORIGEN_EVENTO,
            'origen_id' => (int) $evento->id,
            'fecha' => $this->fechaComoYmd($evento->fecha) ?? '',
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'hora_texto' => $horaTexto,
            'hora_corta' => $horaCorta,
            'orden_hora' => $horaInicio ?? '99:99',
            'titulo' => (string) $evento->titulo,
            'descripcion' => $descripcion,
            'ubicacion' => $ubicacion,
            'subtitulo' => $subtitulo,
            'etiqueta' => $etiqueta,
            'color' => $color,
            'es_importante' => $esImportante,
            'editable' => $editable,
            'notificar_el_dia' => (bool) $evento->notificar_el_dia,
            'aviso_enviado' => $evento->aviso_enviado_at !== null,
            'grupo_ids' => $grupoIds,
            'alcance' => (string) $evento->alcance,
            'tipo' => (string) $evento->tipo,
        ];
    }

    /**
     * Filtra los eventos automáticos de período conservando únicamente aquellos cuyo período está vigente hoy.
     *
     * @param  Collection<int, CalendarioEvento>  $eventos
     * @return Collection<int, CalendarioEvento>
     */
    /**
     * Filtra los eventos de calendario estrictamente al período/ciclo seleccionado por el docente.
     *
     * @param  Collection<int, CalendarioEvento>  $eventos
     * @param  Collection<int, Grupo>  $gruposDelPeriodo
     * @param  array<int, Collection<int, Grupo>>  $gruposPorEvento
     * @return Collection<int, CalendarioEvento>
     */
    private function filtrarEventosPorPeriodoSeleccionado(
        Collection $eventos,
        int $docenteId,
        int $periodoId,
        Collection $gruposDelPeriodo,
        array $gruposPorEvento
    ): Collection {
        if ($eventos->isEmpty()) {
            return $eventos;
        }

        $tieneOrigen = self::columnasOrigenDisponibles();
        $tablaPeriodosDisponible = PeriodoService::tablaDisponible();

        $periodoSeleccionado = $tablaPeriodosDisponible
            ? Periodo::query()->delDocente($docenteId)->whereKey($periodoId)->first()
            : null;

        $inicioVentana = null;
        $finVentana = null;

        if ($periodoSeleccionado instanceof Periodo) {
            $candidatasInicio = array_filter([
                $periodoSeleccionado->matricula_inicio?->toDateString(),
                $periodoSeleccionado->matricula_extra_inicio?->toDateString(),
                $periodoSeleccionado->clases_inicio?->toDateString(),
            ]);

            $candidatasFin = array_filter([
                $periodoSeleccionado->clases_fin?->toDateString(),
                $periodoSeleccionado->cierre_notas_fecha?->toDateString(),
                $periodoSeleccionado->matricula_fin?->toDateString(),
                $periodoSeleccionado->matricula_extra_fin?->toDateString(),
            ]);

            if ($candidatasInicio !== []) {
                sort($candidatasInicio);
                $inicioVentana = $candidatasInicio[0];
            }

            if ($candidatasFin !== []) {
                rsort($candidatasFin);
                $finVentana = $candidatasFin[0];
            }
        }

        $validarCobrosMensualidad = $tieneOrigen
            && CobrosService::tablasDisponibles()
            && CobrosService::columnasPeriodoYAlertaMesSiguienteDisponibles()
            && $tablaPeriodosDisponible;

        $idsTarifasCobro = $validarCobrosMensualidad
            ? $eventos
                ->filter(static fn (CalendarioEvento $e): bool => CalendarioEvento::esOrigenCobroMensualidad($e->origen_tipo))
                ->pluck('origen_id')
                ->filter(static fn ($id): bool => is_numeric($id) && (int) $id > 0)
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all()
            : [];

        $tarifasPorId = $idsTarifasCobro !== []
            ? TarifaCobro::query()->whereIn('id', $idsTarifasCobro)->get(['id', 'periodo_id', 'activa'])->keyBy('id')
            : collect();

        $grupoIdsPeriodo = $gruposDelPeriodo
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $sinGrupos = $grupoIdsPeriodo === [];

        return $eventos
            ->filter(static function (CalendarioEvento $evento) use (
                $tieneOrigen,
                $periodoId,
                $periodoSeleccionado,
                $inicioVentana,
                $finVentana,
                $validarCobrosMensualidad,
                $tarifasPorId,
                $gruposPorEvento,
                $grupoIdsPeriodo,
                $sinGrupos
            ): bool {
                $origenTipo = $tieneOrigen ? (string) ($evento->origen_tipo ?? '') : '';

                // 1. Hitos automáticos de período: únicamente los del período seleccionado.
                if ($origenTipo !== '' && in_array($origenTipo, CalendarioEvento::ORIGENES_PERIODO, true)) {
                    return (int) $evento->origen_id === $periodoId;
                }

                // 2. Días límite de cobros de mensualidad: únicamente tarifas del período seleccionado.
                if ($origenTipo !== '' && CalendarioEvento::esOrigenCobroMensualidad($origenTipo)) {
                    if (! $validarCobrosMensualidad) {
                        return false;
                    }

                    $tarifa = $tarifasPorId->get((int) $evento->origen_id);

                    return $tarifa instanceof TarifaCobro
                        && (bool) $tarifa->activa
                        && (int) ($tarifa->periodo_id ?? 0) === $periodoId;
                }

                // 3. Eventos con alcance por grupos (incluyendo IA): solo si pertenecen a un grupo del período.
                if ($evento->alcance === CalendarioEvento::ALCANCE_GRUPOS) {
                    if ($sinGrupos) {
                        return false;
                    }

                    $asociados = $gruposPorEvento[(int) $evento->id] ?? collect();

                    return $asociados->contains(
                        static fn (Grupo $g): bool => in_array((int) $g->id, $grupoIdsPeriodo, true)
                    );
                }

                // 4. Eventos generales (todos_grupos / todos_alumnos): acotados a la ventana y creación del ciclo.
                $fechaEvento = $evento->fecha?->toDateString();

                if ($inicioVentana !== null && $fechaEvento !== null && $fechaEvento < $inicioVentana) {
                    return false;
                }

                if ($finVentana !== null && $fechaEvento !== null && $fechaEvento > $finVentana) {
                    return false;
                }

                if (
                    $sinGrupos
                    && $evento->alcance === CalendarioEvento::ALCANCE_TODOS_GRUPOS
                    && $periodoSeleccionado instanceof Periodo
                    && $periodoSeleccionado->created_at !== null
                    && $evento->created_at !== null
                    && $evento->created_at->lt($periodoSeleccionado->created_at)
                ) {
                    return false;
                }

                return true;
            })
            ->values();
    }

    private function filtrarEventosPeriodoVigentes(Collection $eventos): Collection
    {
        if ($eventos->isEmpty() || ! self::columnasOrigenDisponibles()) {
            return $eventos;
        }

        $idsPeriodos = $eventos
            ->filter(static fn (CalendarioEvento $evento): bool => in_array($evento->origen_tipo, CalendarioEvento::ORIGENES_PERIODO, true))
            ->pluck('origen_id')
            ->filter(static fn ($id): bool => is_numeric($id) && (int) $id > 0)
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $tieneEventosPeriodo = $eventos->contains(
            static fn (CalendarioEvento $evento): bool => in_array($evento->origen_tipo, CalendarioEvento::ORIGENES_PERIODO, true)
        );

        $idsTarifasCobro = $eventos
            ->filter(static fn (CalendarioEvento $evento): bool => CalendarioEvento::esOrigenCobroMensualidad($evento->origen_tipo))
            ->pluck('origen_id')
            ->filter(static fn ($id): bool => is_numeric($id) && (int) $id > 0)
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $tieneEventosCobroMensualidad = $eventos->contains(
            static fn (CalendarioEvento $evento): bool => CalendarioEvento::esOrigenCobroMensualidad($evento->origen_tipo)
        );

        if (! $tieneEventosPeriodo && ! $tieneEventosCobroMensualidad) {
            return $eventos;
        }

        $hoy = Carbon::now(self::ZONA_HORARIA)->startOfDay();
        $tablaPeriodosDisponible = PeriodoService::tablaDisponible();

        $periodos = ($tieneEventosPeriodo && $tablaPeriodosDisponible && $idsPeriodos !== [])
            ? Periodo::query()->whereIn('id', $idsPeriodos)->get()->keyBy('id')
            : collect();

        $validarCobrosMensualidad = $tieneEventosCobroMensualidad
            && CobrosService::tablasDisponibles()
            && CobrosService::columnasPeriodoYAlertaMesSiguienteDisponibles()
            && $tablaPeriodosDisponible;

        $tarifasCobro = ($validarCobrosMensualidad && $idsTarifasCobro !== [])
            ? TarifaCobro::query()->with('periodo')->whereIn('id', $idsTarifasCobro)->get()->keyBy('id')
            : collect();

        return $eventos
            ->filter(static function (CalendarioEvento $evento) use ($periodos, $tablaPeriodosDisponible, $validarCobrosMensualidad, $tarifasCobro, $hoy): bool {
                if (in_array($evento->origen_tipo, CalendarioEvento::ORIGENES_PERIODO, true)) {
                    if (! $tablaPeriodosDisponible) {
                        return false;
                    }

                    $periodo = $periodos->get((int) $evento->origen_id);

                    return $periodo instanceof Periodo && $periodo->esVigenteEn($hoy);
                }

                if (CalendarioEvento::esOrigenCobroMensualidad($evento->origen_tipo)) {
                    if (! $validarCobrosMensualidad) {
                        return true;
                    }

                    $tarifa = $tarifasCobro->get((int) $evento->origen_id);

                    if (! $tarifa instanceof TarifaCobro || ! $tarifa->activa) {
                        return false;
                    }

                    if ($tarifa->periodo !== null && ! $tarifa->periodo->esVigenteEn($hoy)) {
                        return false;
                    }

                    return true;
                }

                return true;
            })
            ->values();
    }

    /**
     * @param  Collection<int, Grupo>  $gruposAsociados
     */
    private function resolverSubtituloEvento(
        CalendarioEvento $evento,
        Collection $gruposAsociados,
        bool $esDocente
    ): string {
        if ($evento->alcance === CalendarioEvento::ALCANCE_TODOS_ALUMNOS) {
            return 'General · Todos los alumnos';
        }

        if ($evento->alcance === CalendarioEvento::ALCANCE_TODOS_GRUPOS) {
            return $esDocente ? 'Todos mis grupos' : 'Todos los grupos del docente';
        }

        $materias = $gruposAsociados
            ->map(fn (Grupo $grupo): ?string => $grupo->materia?->nombre)
            ->filter(fn (?string $nombre): bool => is_string($nombre) && $nombre !== '')
            ->unique()
            ->values()
            ->all();

        if ($materias !== []) {
            return implode(', ', $materias);
        }

        if (is_string($evento->ubicacion) && trim($evento->ubicacion) !== '') {
            return trim($evento->ubicacion);
        }

        return 'Grupos seleccionados';
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function normalizarRangoDias(CarbonInterface $inicio, CarbonInterface $fin): array
    {
        $inicioDia = Carbon::instance($inicio)->copy()->setTimezone(self::ZONA_HORARIA)->startOfDay();
        $finDia = Carbon::instance($fin)->copy()->setTimezone(self::ZONA_HORARIA)->startOfDay();

        return [$inicioDia, $finDia];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function rangoProximos60Dias(?CarbonInterface $desde = null): array
    {
        $inicio = ($desde ? Carbon::instance($desde)->copy() : Carbon::now(self::ZONA_HORARIA))
            ->setTimezone(self::ZONA_HORARIA)
            ->startOfDay();

        $fin = $inicio->copy()->addDays(60)->startOfDay();

        return [$inicio, $fin];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function filtrarYLimitarImportantes(array $items, int $limite): array
    {
        $filtrados = array_values(array_filter(
            $items,
            fn (array $item): bool => $item['es_importante'] === true
                || in_array($item['origen_tipo'], [
                    CalendarioNotificacion::ORIGEN_TALLER,
                    CalendarioNotificacion::ORIGEN_EVALUACION_DIGITAL,
                    CalendarioNotificacion::ORIGEN_EVALUACION,
                ], true)
        ));

        if ($limite > 0) {
            return array_slice($filtrados, 0, $limite);
        }

        return $filtrados;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function ordenarItems(array $items): array
    {
        usort($items, function (array $a, array $b): int {
            return [
                $a['fecha'],
                $a['orden_hora'],
                mb_strtolower((string) $a['titulo'], 'UTF-8'),
                $a['titulo'],
                $a['clave'],
            ] <=> [
                $b['fecha'],
                $b['orden_hora'],
                mb_strtolower((string) $b['titulo'], 'UTF-8'),
                $b['titulo'],
                $b['clave'],
            ];
        });

        return $items;
    }

    private function parsearHoraEstricto(string $hora): ?string
    {
        $hora = trim($hora);

        foreach (['H:i:s', 'H:i'] as $formato) {
            if (Carbon::hasFormat($hora, $formato)) {
                $parsed = Carbon::createFromFormat($formato, $hora);

                if ($parsed instanceof Carbon) {
                    return $parsed->format('H:i:s');
                }
            }
        }

        return null;
    }

    private function normalizarBooleano(mixed $valor, bool $defecto): bool
    {
        if (is_bool($valor)) {
            return $valor;
        }

        if ($valor === null) {
            return $defecto;
        }

        $filtrado = filter_var($valor, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $filtrado ?? (bool) $valor;
    }

    private function horaHHMM(?string $hora): ?string
    {
        if (! is_string($hora) || trim($hora) === '') {
            return null;
        }

        $horaLimpia = trim($hora);

        foreach (['H:i:s', 'H:i', 'G:i:s', 'G:i'] as $formato) {
            if (Carbon::hasFormat($horaLimpia, $formato)) {
                $parsed = Carbon::createFromFormat($formato, $horaLimpia);

                if ($parsed instanceof Carbon) {
                    return $parsed->format('H:i');
                }
            }
        }

        if (strlen($horaLimpia) >= 5 && preg_match('/^\d{2}:\d{2}/', $horaLimpia) === 1) {
            return substr($horaLimpia, 0, 5);
        }

        return null;
    }

    private function formato12h(?string $hora): ?string
    {
        $hhmm = $this->horaHHMM($hora);

        if ($hhmm === null) {
            return null;
        }

        $parsed = Carbon::createFromFormat('H:i', $hhmm);

        return $parsed instanceof Carbon ? $parsed->format('h:i A') : null;
    }

    private function formatearRangoHoras(?string $horaInicio, ?string $horaFin, string $respaldo): string
    {
        $inicio12 = $this->formato12h($horaInicio);

        if ($inicio12 === null) {
            return $respaldo;
        }

        $fin12 = $this->formato12h($horaFin);

        if ($fin12 !== null) {
            return "{$inicio12} - {$fin12}";
        }

        return $inicio12;
    }

    private function fechaComoYmd(mixed $fecha): ?string
    {
        if ($fecha instanceof CarbonInterface) {
            return $fecha->format('Y-m-d');
        }

        if (is_string($fecha) && trim($fecha) !== '') {
            try {
                return Carbon::parse(trim($fecha))->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function diaClaseAIso(?string $diaClase): ?int
    {
        if (! is_string($diaClase) || trim($diaClase) === '') {
            return null;
        }

        $normalizado = mb_strtolower(trim($diaClase), 'UTF-8');
        $normalizado = strtr($normalizado, [
            'á' => 'a',
            'é' => 'e',
            'í' => 'i',
            'ó' => 'o',
            'ú' => 'u',
            'ü' => 'u',
        ]);

        return match ($normalizado) {
            'lunes' => 1,
            'martes' => 2,
            'miercoles' => 3,
            'jueves' => 4,
            'viernes' => 5,
            'sabado' => 6,
            'domingo' => 7,
            default => null,
        };
    }
}
