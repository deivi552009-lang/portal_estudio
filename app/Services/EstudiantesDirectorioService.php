<?php

namespace App\Services;

use App\Models\Actividad;
use App\Models\ActividadRespuesta;
use App\Models\Asistencia;
use App\Models\Calificacion;
use App\Models\CobroEstudiante;
use App\Models\Docente;
use App\Models\DocenteEstudiante;
use App\Models\Estudiante;
use App\Models\EstudianteObservacion;
use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\EvaluacionDigitalIntento;
use App\Models\Grupo;
use App\Models\Periodo;
use App\Models\Programa;
use App\Models\ProgramaEstudiante;
use App\Models\ReporteDocente;
use App\Models\ReporteEstudiante;
use App\Models\Role;
use App\Models\TarifaCobro;
use App\Models\User;
use App\Services\Importacion\ImportadorEstudiantesIaService;
use App\Support\EstudiantePresentacion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EstudiantesDirectorioService
{
    public const ZONA_HORARIA = 'America/Bogota';

    /**
     * @var array<string, bool>
     */
    private static array $cacheEsquema = [];

    public static function tablaDocenteEstudiantesDisponible(): bool
    {
        return self::verificarTabla('docente_estudiantes');
    }

    public static function tablaObservacionesDisponible(): bool
    {
        return self::verificarTabla('estudiante_observaciones');
    }

    public static function resetCacheTablas(): void
    {
        self::$cacheEsquema = [];

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');

        Cache::forget("schema_has_table:{$connection}:{$schema}:docente_estudiantes");
        Cache::forget("schema_has_table:{$connection}:{$schema}:estudiante_observaciones");
        Estudiante::resetCacheColumnas();
    }

    private static function verificarTabla(string $tabla): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable($tabla);
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:{$tabla}";

        if (array_key_exists($clave, self::$cacheEsquema)) {
            return self::$cacheEsquema[$clave];
        }

        $enCache = Cache::get($clave);
        if (is_bool($enCache)) {
            self::$cacheEsquema[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable($tabla);
        Cache::put($clave, $existe, $existe ? now()->addHours(12) : now()->addSeconds(30));
        self::$cacheEsquema[$clave] = $existe;

        return $existe;
    }

    /**
     * Carga todo el directorio de estudiantes del docente en lote (sin N+1).
     *
     * @return array<string, mixed>
     */
    public function cargarPanelDocente(
        Docente $docente,
        ?int $periodoId = null,
        bool $todosLosPeriodos = false
    ): array {
        $docenteId = (int) $docente->id;
        $cobrosActivo = CobrosService::moduloActivoParaDocente($docenteId);
        $puedeUsarIa = app(ImportadorEstudiantesIaService::class)->puedeUsarIa($docente);
        $tablasDirectorio = self::tablaDocenteEstudiantesDisponible();
        $tablasObs = self::tablaObservacionesDisponible();
        $colsIdentidad = Estudiante::columnasIdentidadDisponibles();
        $tieneColPeriodo = Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible();
        $tieneColPrograma = Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible();
        $tieneProgEst = ProgramaService::tablaProgramaEstudiantesDisponible();

        // Período seleccionado y nota mínima aprobatoria
        $periodoActual = null;
        $notaMinima = 3.0;
        $cicloEtiquetaGlobal = 'Período activo';

        if (! $todosLosPeriodos && $periodoId !== null && PeriodoService::tablaDisponible()) {
            $periodoActual = Periodo::query()
                ->delDocente($docenteId)
                ->find($periodoId);

            if ($periodoActual instanceof Periodo) {
                $notaMinima = $periodoActual->notaMinimaAprobatoria();
                $cicloEtiquetaGlobal = $periodoActual->etiquetaCicloAcademico();
            }
        } elseif ($todosLosPeriodos) {
            $cicloEtiquetaGlobal = 'Todos los períodos';
        }

        // Grupos del docente (eager loading para evitar N+1 y alimentar sidebar)
        $relacionesGrupos = ['materia', 'estudiantes.user'];
        if ($tieneColPeriodo) {
            $relacionesGrupos[] = 'periodo';
        }
        if ($tieneColPrograma) {
            $relacionesGrupos[] = 'programa.periodo';
        }

        $gruposQuery = Grupo::query()
            ->where('docente_id', $docenteId)
            ->with($relacionesGrupos)
            ->orderByDesc('anio')
            ->orderBy('semestre')
            ->orderBy('id');

        if (! $todosLosPeriodos && $periodoId !== null && $tieneColPeriodo) {
            $gruposQuery->where('periodo_id', $periodoId);
        }

        /** @var Collection<int, Grupo> $grupos */
        $grupos = $gruposQuery->get();
        $docente->setRelation('grupos', $grupos);

        $grupoIds = $grupos->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        // Mapear estudiantes desde grupos
        /** @var array<int, Estudiante> $estudiantesModels */
        $estudiantesModels = [];
        /** @var array<int, array<int, Grupo>> $gruposPorEstudiante */
        $gruposPorEstudiante = [];

        foreach ($grupos as $grupo) {
            foreach ($grupo->estudiantes as $est) {
                $eId = (int) $est->id;
                $estudiantesModels[$eId] = $est;
                $gruposPorEstudiante[$eId][] = $grupo;
            }
        }

        // Vínculos explícitos en docente_estudiantes
        /** @var Collection<int, DocenteEstudiante> $vinculos */
        $vinculos = collect();
        if ($tablasDirectorio) {
            $vinculosQuery = DocenteEstudiante::query()
                ->where('docente_id', $docenteId)
                ->with(['estudiante.user', 'programa.periodo', 'periodo']);

            if (! $todosLosPeriodos && $periodoId !== null) {
                $vinculosQuery->where(function ($q) use ($periodoId): void {
                    $q->whereNull('periodo_id')->orWhere('periodo_id', $periodoId);
                });
            }

            $vinculos = $vinculosQuery->get()->keyBy('estudiante_id');

            foreach ($vinculos as $vinculo) {
                if ($vinculo->estudiante instanceof Estudiante) {
                    $eId = (int) $vinculo->estudiante->id;
                    if (! isset($estudiantesModels[$eId])) {
                        $estudiantesModels[$eId] = $vinculo->estudiante;
                    }
                }
            }
        }

        // Inscripciones en programa_estudiantes (cuando Cobros activo)
        /** @var Collection<int, Collection<int, ProgramaEstudiante>> $inscripcionesPorEst */
        $inscripcionesPorEst = collect();
        if ($cobrosActivo && $tieneProgEst) {
            $inscQuery = ProgramaEstudiante::query()
                ->where('docente_id', $docenteId)
                ->with(['programa.periodo'])
                ->orderByDesc('matriculado_at')
                ->orderByDesc('id');

            if (! $todosLosPeriodos && $periodoId !== null) {
                $inscQuery->where(function ($q) use ($periodoId): void {
                    $q->whereNull('periodo_id')->orWhere('periodo_id', $periodoId);
                });
            }

            $inscripcionesPorEst = $inscQuery->get()->groupBy('estudiante_id');

            // Si un estudiante solo está inscrito en programa_estudiantes, también cargarlo
            $faltantesProgIds = $inscripcionesPorEst->keys()
                ->map(static fn ($id): int => (int) $id)
                ->reject(static fn (int $id): bool => isset($estudiantesModels[$id]))
                ->values()
                ->all();

            if ($faltantesProgIds !== []) {
                $extras = Estudiante::query()->with('user')->whereIn('id', $faltantesProgIds)->get();
                foreach ($extras as $est) {
                    $estudiantesModels[(int) $est->id] = $est;
                }
            }
        }

        // Cobros del docente (cuando Cobros activo)
        $cobrosPorEst = collect();
        $preferenciasFinanciar = [];
        if ($cobrosActivo && CobrosService::tablasDisponibles()) {
            $cobrosWith = CobrosService::columnaTarifaOrigenDisponible()
                ? ['tarifa', 'tarifa.tarifaOrigen']
                : ['tarifa'];

            $cobrosQuery = CobroEstudiante::query()
                ->where('docente_id', $docenteId)
                ->with($cobrosWith)
                ->orderByDesc('id');

            if (! $todosLosPeriodos && $periodoId !== null && CobrosService::columnasPeriodoYAlertaMesSiguienteDisponibles()) {
                $cobrosQuery->whereHas('tarifa', static function ($q) use ($periodoId): void {
                    $q->where('periodo_id', $periodoId)->orWhereNull('periodo_id');
                });
            }

            $cobrosTodos = $cobrosQuery->get();
            $cobrosPorEst = $cobrosTodos->groupBy('estudiante_id');

            foreach ($cobrosPorEst->keys() as $estIdRaw) {
                $eId = (int) $estIdRaw;
                if (! isset($estudiantesModels[$eId])) {
                    $est = Estudiante::query()->with('user')->find($eId);
                    if ($est instanceof Estudiante) {
                        $estudiantesModels[$eId] = $est;
                    }
                }
            }

            if (CobrosService::tablaPreferenciasEstudiantesDisponible()) {
                $preferenciasFinanciar = DB::table('cobros_preferencias_estudiantes')
                    ->where('docente_id', $docenteId)
                    ->pluck('financiar_a_meses', 'estudiante_id')
                    ->map(static fn ($v): bool => (bool) $v)
                    ->all();
            }
        }

        $estudianteIds = array_keys($estudiantesModels);

        // Notas en lote (sin bug null -> 0)
        $notasPorEstYGrupo = $this->calcularNotasEnLote($grupoIds, $estudianteIds);

        // Asistencia en lote
        $asistenciaPorEst = $this->calcularAsistenciaEnLote($grupoIds, $estudianteIds);

        // Programas disponibles para filtros y modales
        $programasFiltro = [];
        $programasMap = [];
        if ($cobrosActivo && ProgramaService::tablaDisponible()) {
            $progQuery = Programa::query()
                ->delDocente($docenteId)
                ->with('periodo')
                ->orderByDesc('activo')
                ->orderBy('nombre');

            if (! $todosLosPeriodos && $periodoId !== null) {
                $progQuery->where(function ($q) use ($periodoId): void {
                    $q->where('periodo_id', $periodoId)->orWhereNull('periodo_id');
                });
            }

            foreach ($progQuery->get() as $prog) {
                $item = [
                    'id' => (int) $prog->id,
                    'nombre' => (string) $prog->nombre,
                    'activo' => (bool) $prog->activo,
                    'periodo_id' => $prog->periodo_id !== null ? (int) $prog->periodo_id : null,
                    'tipo_ciclo' => $prog->periodo?->tipo_ciclo,
                    'usa_duracion' => (bool) ($prog->periodo?->usaDuracionPrograma() ?? false),
                    'duracion_ciclos' => $prog->duracion_ciclos !== null ? (int) $prog->duracion_ciclos : null,
                ];
                $programasFiltro[] = $item;
                $programasMap[$item['id']] = $item;
            }
        }

        // Asignaturas disponibles para filtro y creación
        $asignaturasFiltro = $grupos->map(static fn (Grupo $g): array => [
            'id' => (int) $g->id,
            'nombre' => (string) ($g->materia?->nombre ?? 'Asignatura'),
            'ciclo' => $g->etiquetaCiclo(),
            'editable' => $g->esEditable(),
            'programa_id' => $tieneColPrograma && $g->programa_id !== null ? (int) $g->programa_id : null,
            'periodo_id' => $tieneColPeriodo && $g->periodo_id !== null ? (int) $g->periodo_id : null,
        ])->values()->all();

        $anioCodigo = $periodoActual?->anio ?? (int) date('Y');
        $filasEstudiantes = [];

        $kpiRiesgo = 0;
        $kpiMora = 0;
        $kpiAlDia = 0;
        $sumaAsistencia = 0.0;
        $conteoConAsistencia = 0;

        foreach ($estudiantesModels as $eId => $est) {
            $user = $est->user;
            if (! $user instanceof User) {
                continue;
            }

            $nombre = trim((string) $user->name) !== '' ? trim((string) $user->name) : 'Estudiante';
            $email = trim((string) $user->email);
            $tipoDoc = $colsIdentidad ? ($est->getAttribute('tipo_documento') ? (string) $est->getAttribute('tipo_documento') : null) : null;
            $docNum = $colsIdentidad ? ($est->getAttribute('documento_identidad') ? (string) $est->getAttribute('documento_identidad') : null) : null;
            $celularRaw = $est->celularEfectivo();

            $docFormateado = EstudiantePresentacion::formatearDocumento($tipoDoc, $docNum);
            $celularFormateado = EstudiantePresentacion::formatearCelular($celularRaw);
            $whatsappUrl = EstudiantePresentacion::urlWhatsapp($celularRaw);
            $codigo = EstudiantePresentacion::codigoEstudiante($eId, $anioCodigo);
            $paleta = EstudiantePresentacion::colorTarjeta($eId);
            $iniciales = EstudiantePresentacion::iniciales($nombre);

            /** @var array<int, Grupo> $estGrupos */
            $estGrupos = $gruposPorEstudiante[$eId] ?? [];
            $grupoIdsEst = [];
            $asignaturasEst = [];
            $notasMaterias = [];
            $reprobadas = 0;

            foreach ($estGrupos as $g) {
                $gId = (int) $g->id;
                $grupoIdsEst[] = $gId;
                $notaMateria = $notasPorEstYGrupo[$eId][$gId] ?? null;

                if ($notaMateria !== null) {
                    $notasMaterias[] = $notaMateria;
                    if ($notaMateria < $notaMinima) {
                        $reprobadas++;
                    }
                }

                $asignaturasEst[] = [
                    'grupo_id' => $gId,
                    'nombre' => (string) ($g->materia?->nombre ?? 'Asignatura'),
                    'ciclo' => $g->etiquetaCiclo(),
                    'nota' => $notaMateria,
                ];
            }

            $promedioGeneral = $notasMaterias !== []
                ? round(array_sum($notasMaterias) / count($notasMaterias), 2)
                : null;

            if ($promedioGeneral === null) {
                $estadoAcademico = 'sin_notas';
            } elseif ($promedioGeneral < $notaMinima || $reprobadas > 0) {
                $estadoAcademico = 'en_riesgo';
                $kpiRiesgo++;
            } else {
                $estadoAcademico = 'al_dia';
            }

            $asistenciaInfo = $asistenciaPorEst[$eId] ?? ['total' => 0, 'asistidas' => 0, 'porcentaje' => null];
            $asistenciaPct = $asistenciaInfo['porcentaje'];
            if ($asistenciaPct !== null) {
                $sumaAsistencia += $asistenciaPct;
                $conteoConAsistencia++;
            }

            /** @var DocenteEstudiante|null $vinculo */
            $vinculo = $vinculos->get($eId);

            // Ciclo visible del estudiante
            $cicloTexto = $estGrupos !== []
                ? $estGrupos[0]->etiquetaCiclo()
                : ($vinculo?->periodo?->etiquetaCicloAcademico() ?? $cicloEtiquetaGlobal);

            // Datos exclusivos de Cobros y Pagos activo
            $programaId = null;
            $programaNombre = null;
            $tipoCicloProg = $periodoActual?->tipo_ciclo;
            $cicloCursando = null;
            $semestreEtiqueta = null;
            $estadoMatricula = DocenteEstudiante::ESTADO_SIN_MATRICULA;
            $estadoCuenta = CobroEstudiante::ESTADO_EN_ESPERA;
            $saldoTotal = 0;

            if ($cobrosActivo) {
                $insc = $inscripcionesPorEst->get($eId)?->first();

                if ($insc instanceof ProgramaEstudiante && $insc->programa instanceof Programa) {
                    $programaId = (int) $insc->programa->id;
                    $programaNombre = (string) $insc->programa->nombre;
                    $tipoCicloProg = $insc->programa->periodo?->tipo_ciclo ?? $tipoCicloProg;
                    $cicloCursando = $insc->ciclo_cursando !== null ? (int) $insc->ciclo_cursando : null;
                } elseif ($vinculo?->programa instanceof Programa) {
                    $programaId = (int) $vinculo->programa->id;
                    $programaNombre = (string) $vinculo->programa->nombre;
                    $tipoCicloProg = $vinculo->programa->periodo?->tipo_ciclo ?? $tipoCicloProg;
                    $cicloCursando = $vinculo->ciclo_cursando !== null ? (int) $vinculo->ciclo_cursando : null;
                } else {
                    foreach ($estGrupos as $g) {
                        if ($tieneColPrograma && $g->programa instanceof Programa) {
                            $programaId = (int) $g->programa->id;
                            $programaNombre = (string) $g->programa->nombre;
                            $tipoCicloProg = $g->programa->periodo?->tipo_ciclo ?? $tipoCicloProg;
                            break;
                        }
                    }
                }

                if ($cicloCursando === null && $vinculo?->ciclo_cursando !== null) {
                    $cicloCursando = (int) $vinculo->ciclo_cursando;
                }

                $semestreEtiqueta = EstudiantePresentacion::etiquetaNivelCiclo($cicloCursando, $tipoCicloProg);

                // Evaluar matrícula desde cobros en lote
                /** @var Collection<int, CobroEstudiante> $cobrosEst */
                $cobrosEst = $cobrosPorEst->get($eId) ?? collect();
                $matriculadoPorCobro = $this->evaluarMatriculadoDesdeCobros($cobrosEst);

                // Precedencia: egresado/retirado explícito > cobros confirmado > vínculo explícito > sin_matricula
                $estadoExplicito = $vinculo?->estado_matricula;
                if (in_array($estadoExplicito, [DocenteEstudiante::ESTADO_EGRESADO, DocenteEstudiante::ESTADO_RETIRADO], true)) {
                    $estadoMatricula = $estadoExplicito;
                } elseif ($matriculadoPorCobro) {
                    $estadoMatricula = DocenteEstudiante::ESTADO_MATRICULADO;
                } elseif (in_array($estadoExplicito, DocenteEstudiante::ESTADOS_MATRICULA, true)) {
                    $estadoMatricula = $estadoExplicito;
                } else {
                    $estadoMatricula = DocenteEstudiante::ESTADO_SIN_MATRICULA;
                }

                // Estado de cuenta consolidado (sobre cobros contables sin duplicados)
                if ($cobrosEst->isEmpty()) {
                    $estadoCuenta = CobroEstudiante::ESTADO_EN_ESPERA;
                } else {
                    $financiar = (bool) ($preferenciasFinanciar[$eId] ?? false);
                    $filtradoCobros = app(CobrosService::class)->filtrarCobrosContablesPorEstudiante(
                        $cobrosEst,
                        [$eId => $financiar],
                        $programaId !== null ? [$eId => $programaId] : []
                    );
                    $cobrosContables = $filtradoCobros['contables'];

                    $cobrosArray = $cobrosContables->map(static fn (CobroEstudiante $c): array => [
                        'saldo' => (int) $c->saldo,
                        'pagado' => (int) $c->pagado,
                        'estado' => (string) $c->estado,
                        'tarifa_tipo' => (string) ($c->tarifa?->tipo ?? TarifaCobro::TIPO_OTRO),
                    ])->all();

                    $saldoTotal = (int) $cobrosContables->sum('saldo');
                    $estadoCuenta = CobrosService::resolverEstadoConsolidadoEstudiante($cobrosArray, $financiar);

                    // Si no hay mora ni pagos realizados todavía, mostrar "En espera"
                    if (
                        $estadoCuenta === CobroEstudiante::ESTADO_PENDIENTE
                        && (int) $cobrosContables->sum('pagado') === 0
                    ) {
                        $estadoCuenta = CobroEstudiante::ESTADO_EN_ESPERA;
                    }
                }

                if ($estadoCuenta === CobroEstudiante::ESTADO_EN_MORA) {
                    $kpiMora++;
                }

                if ($estadoCuenta === CobroEstudiante::ESTADO_AL_DIA && $estadoAcademico !== 'en_riesgo') {
                    $kpiAlDia++;
                }
            } else {
                if ($estadoAcademico === 'al_dia') {
                    $kpiAlDia++;
                }
            }

            $busquedaTexto = mb_strtolower(implode(' ', array_filter([
                $nombre,
                $email,
                $docNum,
                $docFormateado,
                preg_replace('/\D+/', '', (string) $docNum),
                $celularRaw,
                preg_replace('/\D+/', '', (string) $celularRaw),
                $codigo,
                $programaNombre,
            ])), 'UTF-8');

            $filasEstudiantes[] = [
                'id' => $eId,
                'codigo' => $codigo,
                'nombre' => $nombre,
                'email' => $email,
                'iniciales' => $iniciales,
                'paleta' => $paleta,
                'tipo_documento' => $tipoDoc,
                'documento_identidad' => $docNum,
                'documento_formateado' => $docFormateado,
                'celular' => $celularRaw,
                'celular_formateado' => $celularFormateado,
                'whatsapp_url' => $whatsappUrl,
                'programa_id' => $programaId,
                'programa_nombre' => $programaNombre,
                'ciclo_cursando' => $cicloCursando,
                'semestre_etiqueta' => $semestreEtiqueta,
                'estado_matricula' => $estadoMatricula,
                'estado_cuenta' => $estadoCuenta,
                'saldo_total' => $saldoTotal,
                'promedio' => $promedioGeneral,
                'materias_reprobadas' => $reprobadas,
                'estado_academico' => $estadoAcademico,
                'asistencia_porcentaje' => $asistenciaPct,
                'asignaturas' => $asignaturasEst,
                'total_materias' => count($asignaturasEst),
                'grupo_ids' => $grupoIdsEst,
                'ciclo_texto' => $cicloTexto,
                'busqueda_texto' => $busquedaTexto,
            ];
        }

        usort($filasEstudiantes, static fn (array $a, array $b): int => strcasecmp($a['nombre'], $b['nombre']));

        $asistenciaPromedioGlobal = $conteoConAsistencia > 0
            ? round($sumaAsistencia / $conteoConAsistencia, 1)
            : null;

        return [
            'cobros_activo' => $cobrosActivo,
            'puede_usar_ia' => $puedeUsarIa,
            'tablas_directorio_disponibles' => $tablasDirectorio,
            'tablas_observaciones_disponibles' => $tablasObs,
            'columnas_identidad_disponibles' => $colsIdentidad,
            'nota_minima' => $notaMinima,
            'ciclo_etiqueta' => $cicloEtiquetaGlobal,
            'programas_filtro' => $programasFiltro,
            'asignaturas_filtro' => $asignaturasFiltro,
            'kpis' => [
                'total' => count($filasEstudiantes),
                'en_riesgo' => $kpiRiesgo,
                'en_mora' => $kpiMora,
                'al_dia' => $kpiAlDia,
                'asistencia_promedio' => $asistenciaPromedioGlobal,
            ],
            'estudiantes' => $filasEstudiantes,
        ];
    }

    /**
     * Carga el perfil rápido derecho para un estudiante perteneciente al docente.
     *
     * @param  array<string, mixed>|null  $filaBase
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function cargarPerfilRapido(
        Docente $docente,
        int $estudianteId,
        ?int $periodoId = null,
        bool $todosLosPeriodos = false,
        ?array $filaBase = null
    ): array {
        $docenteId = (int) $docente->id;
        $cobrosActivo = CobrosService::moduloActivoParaDocente($docenteId);

        if (! $this->estudiantePerteneceADocente($docenteId, $estudianteId)) {
            throw new AuthorizationException('No tienes acceso a la información de este estudiante.');
        }

        if ($filaBase === null) {
            $panel = $this->cargarPanelDocente($docente, $periodoId, $todosLosPeriodos);
            foreach ($panel['estudiantes'] as $est) {
                if ((int) $est['id'] === $estudianteId) {
                    $filaBase = $est;
                    break;
                }
            }
        }

        if ($filaBase === null) {
            throw new AuthorizationException('Estudiante no encontrado en el período seleccionado.');
        }

        $grupoIds = array_map('intval', (array) ($filaBase['grupo_ids'] ?? []));

        // Desglose de asistencia
        $asistenciaDesglose = [
            'presente' => 0,
            'tarde' => 0,
            'excusa' => 0,
            'ausente' => 0,
            'total' => 0,
        ];

        if ($grupoIds !== [] && Schema::hasTable('asistencias')) {
            $conteos = Asistencia::query()
                ->whereIn('grupo_id', $grupoIds)
                ->where('estudiante_id', $estudianteId)
                ->selectRaw('presente, COUNT(*) as total')
                ->groupBy('presente')
                ->pluck('total', 'presente');

            foreach (['presente', 'tarde', 'excusa', 'ausente'] as $clave) {
                $asistenciaDesglose[$clave] = (int) ($conteos->get($clave) ?? 0);
            }
            $asistenciaDesglose['total'] = array_sum([
                $asistenciaDesglose['presente'],
                $asistenciaDesglose['tarde'],
                $asistenciaDesglose['excusa'],
                $asistenciaDesglose['ausente'],
            ]);
        }

        // Archivos y Entregas (evaluaciones digitales + respuestas de talleres/actividades)
        $archivosEntregas = [];

        if ($grupoIds !== [] && Schema::hasTable('evaluacion_digital_intentos') && Schema::hasTable('evaluaciones_digitales')) {
            $intentos = EvaluacionDigitalIntento::query()
                ->where('estudiante_id', $estudianteId)
                ->whereHas('evaluacionDigital', static fn ($q) => $q->whereIn('grupo_id', $grupoIds))
                ->with(['evaluacionDigital.grupo.materia'])
                ->orderByDesc('enviada_at')
                ->orderByDesc('id')
                ->limit(15)
                ->get();

            foreach ($intentos as $intento) {
                $ev = $intento->evaluacionDigital;
                if (! $ev instanceof EvaluacionDigital) {
                    continue;
                }

                $fecha = ($intento->enviada_at ?? $intento->created_at)?->copy()->timezone(self::ZONA_HORARIA);
                $archivosEntregas[] = [
                    'origen' => 'evaluacion_digital',
                    'titulo' => (string) $ev->titulo,
                    'materia' => (string) ($ev->grupo?->materia?->nombre ?? 'Asignatura'),
                    'tipo' => ucfirst((string) $ev->tipo),
                    'fecha' => $fecha?->format('d/m/Y') ?? '—',
                    'timestamp' => $fecha?->getTimestamp() ?? 0,
                    'nota' => $intento->nota !== null ? (float) $intento->nota : null,
                    'estado' => (string) $intento->estado,
                ];
            }
        }

        if ($grupoIds !== [] && Schema::hasTable('actividad_respuestas') && Schema::hasTable('actividades')) {
            $respuestas = ActividadRespuesta::query()
                ->where('estudiante_id', $estudianteId)
                ->whereHas('actividad', static fn ($q) => $q->whereIn('grupo_id', $grupoIds))
                ->with(['actividad.grupo.materia', 'actividad.evaluacion.calificaciones' => static function ($q) use ($estudianteId): void {
                    $q->where('estudiante_id', $estudianteId);
                }])
                ->orderByDesc('updated_at')
                ->limit(15)
                ->get();

            foreach ($respuestas as $resp) {
                $act = $resp->actividad;
                if (! $act instanceof Actividad) {
                    continue;
                }

                $fecha = ($resp->updated_at ?? $resp->created_at)?->copy()->timezone(self::ZONA_HORARIA);
                $cal = $act->evaluacion?->calificaciones?->first();
                $ext = $resp->archivo ? strtoupper(pathinfo((string) $resp->archivo, PATHINFO_EXTENSION)) : '';

                $archivosEntregas[] = [
                    'origen' => 'actividad',
                    'titulo' => (string) $act->titulo,
                    'materia' => (string) ($act->grupo?->materia?->nombre ?? 'Asignatura'),
                    'tipo' => $ext !== '' ? "Documento {$ext}" : ucfirst((string) $act->tipo),
                    'fecha' => $fecha?->format('d/m/Y') ?? '—',
                    'timestamp' => $fecha?->getTimestamp() ?? 0,
                    'nota' => $cal && $cal->nota !== null ? (float) $cal->nota : null,
                    'estado' => 'entregada',
                ];
            }
        }

        usort($archivosEntregas, static fn (array $a, array $b): int => $b['timestamp'] <=> $a['timestamp']);
        $archivosEntregas = array_slice($archivosEntregas, 0, 20);

        // Bitácora: observaciones + reportes docentes + reportes del estudiante
        $bitacora = [];

        if (self::tablaObservacionesDisponible()) {
            $observaciones = EstudianteObservacion::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->with('grupo.materia')
                ->orderByDesc('created_at')
                ->limit(20)
                ->get();

            foreach ($observaciones as $obs) {
                $fecha = $obs->created_at?->copy()->timezone(self::ZONA_HORARIA);
                $badge = EstudiantePresentacion::badgeTipoObservacion((string) $obs->tipo);
                $bitacora[] = [
                    'id' => 'obs-'.$obs->id,
                    'origen' => 'observacion',
                    'etiqueta' => $badge['texto'],
                    'clases' => $badge['clases'],
                    'materia' => $obs->grupo?->materia?->nombre,
                    'contenido' => (string) $obs->contenido,
                    'fecha' => $fecha?->format('d/m/Y H:i') ?? '—',
                    'timestamp' => $fecha?->getTimestamp() ?? 0,
                ];
            }
        }

        if (Schema::hasTable('reportes_docentes')) {
            $repDoc = ReporteDocente::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->orderByDesc('created_at')
                ->limit(10)
                ->get();

            foreach ($repDoc as $rep) {
                $fecha = $rep->created_at?->copy()->timezone(self::ZONA_HORARIA);
                $bitacora[] = [
                    'id' => 'rep-doc-'.$rep->id,
                    'origen' => 'reporte_docente',
                    'etiqueta' => 'Reporte enviado',
                    'clases' => 'bg-indigo-50 text-indigo-700 border border-indigo-200',
                    'materia' => null,
                    'contenido' => (string) $rep->mensaje,
                    'fecha' => $fecha?->format('d/m/Y H:i') ?? '—',
                    'timestamp' => $fecha?->getTimestamp() ?? 0,
                ];
            }
        }

        if (Schema::hasTable('reportes_estudiantes')) {
            $repEst = ReporteEstudiante::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->orderByDesc('created_at')
                ->limit(10)
                ->get();

            foreach ($repEst as $rep) {
                $fecha = $rep->created_at?->copy()->timezone(self::ZONA_HORARIA);
                $bitacora[] = [
                    'id' => 'rep-est-'.$rep->id,
                    'origen' => 'reporte_estudiante',
                    'etiqueta' => 'Reporte estudiante',
                    'clases' => 'bg-amber-50 text-amber-700 border border-amber-200',
                    'materia' => null,
                    'contenido' => (string) $rep->mensaje,
                    'fecha' => $fecha?->format('d/m/Y H:i') ?? '—',
                    'timestamp' => $fecha?->getTimestamp() ?? 0,
                ];
            }
        }

        usort($bitacora, static fn (array $a, array $b): int => $b['timestamp'] <=> $a['timestamp']);

        // Resumen financiero si Cobros activo
        $resumenFinanciero = null;
        if ($cobrosActivo && CobrosService::tablasDisponibles()) {
            $cobros = CobroEstudiante::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->get(['valor_neto', 'pagado', 'saldo', 'estado']);

            $resumenFinanciero = [
                'total_facturado' => (int) $cobros->sum('valor_neto'),
                'total_pagado' => (int) $cobros->sum('pagado'),
                'saldo_pendiente' => (int) $cobros->sum('saldo'),
                'cobros_count' => $cobros->count(),
            ];
        }

        return [
            'estudiante' => $filaBase,
            'asistencia_desglose' => $asistenciaDesglose,
            'archivos_entregas' => $archivosEntregas,
            'bitacora' => $bitacora,
            'resumen_financiero' => $resumenFinanciero,
        ];
    }

    /**
     * Crea o vincula un estudiante al docente autenticado.
     *
     * @param  array<string, mixed>  $datos
     * @return array{estudiante: Estudiante, creado: bool}
     *
     * @throws ValidationException
     */
    public function crearEstudiante(Docente $docente, array $datos, ?int $periodoId = null): array
    {
        $docenteId = (int) $docente->id;
        $cobrosActivo = CobrosService::moduloActivoParaDocente($docenteId);

        $validador = Validator::make($datos, [
            'nombre' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'tipo_documento' => ['nullable', 'string', 'max:15'],
            'documento_identidad' => ['nullable', 'string', 'max:40'],
            'celular' => ['nullable', 'string', 'max:30'],
            'programa_id' => ['nullable', 'integer'],
            'ciclo_cursando' => ['nullable', 'integer', 'min:1', 'max:20'],
            'estado_matricula' => ['nullable', Rule::in(DocenteEstudiante::ESTADOS_MATRICULA)],
            'grupo_ids' => ['nullable', 'array'],
            'grupo_ids.*' => ['integer'],
        ], [
            'nombre.required' => 'El nombre completo del estudiante es obligatorio.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email' => 'Ingresa un correo electrónico válido.',
        ]);

        $validados = $validador->validate();

        $nombre = trim((string) $validados['nombre']);
        $email = mb_strtolower(trim((string) $validados['email']), 'UTF-8');
        $tipoDoc = $this->limpiarTextoNullable($validados['tipo_documento'] ?? null, 15);
        $docNum = $this->limpiarTextoNullable($validados['documento_identidad'] ?? null, 40);
        $celular = $this->limpiarTextoNullable($validados['celular'] ?? null, 30);

        if ($tipoDoc !== null) {
            $tipoDoc = strtoupper($tipoDoc);
        } elseif ($docNum !== null) {
            $tipoDoc = 'CC';
        }

        $programaId = null;
        if ($cobrosActivo && ! empty($validados['programa_id']) && ProgramaService::tablaDisponible()) {
            $prog = Programa::query()->delDocente($docenteId)->find((int) $validados['programa_id']);
            if ($prog instanceof Programa) {
                $programaId = (int) $prog->id;
            }
        }

        $rolEstudiante = Role::query()->whereRaw('LOWER(nombre) = ?', ['estudiante'])->first();
        if (! $rolEstudiante instanceof Role) {
            throw ValidationException::withMessages([
                'email' => 'No existe el rol Estudiante configurado en el sistema.',
            ]);
        }

        $usuarioExistente = User::query()
            ->with(['role', 'estudiante'])
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if ($usuarioExistente instanceof User) {
            $rolActual = mb_strtolower(trim((string) ($usuarioExistente->role?->nombre ?? '')), 'UTF-8');
            if ($rolActual !== 'estudiante') {
                throw ValidationException::withMessages([
                    'email' => 'Este correo ya pertenece a un usuario registrado con otro rol.',
                ]);
            }
        }

        $colsIdentidad = Estudiante::columnasIdentidadDisponibles();

        return DB::transaction(function () use (
            $docenteId,
            $cobrosActivo,
            $usuarioExistente,
            $rolEstudiante,
            $nombre,
            $email,
            $tipoDoc,
            $docNum,
            $celular,
            $programaId,
            $validados,
            $periodoId,
            $colsIdentidad
        ): array {
            $creado = false;

            if ($usuarioExistente instanceof User) {
                $user = $usuarioExistente;
                $estudiante = $user->estudiante;

                if (! $estudiante instanceof Estudiante) {
                    $atributosEst = [
                        'user_id' => (int) $user->id,
                        'telefono' => $celular,
                    ];
                    if ($colsIdentidad) {
                        $atributosEst['tipo_documento'] = $tipoDoc;
                        $atributosEst['documento_identidad'] = $docNum;
                        $atributosEst['celular'] = $celular;
                    }
                    $estudiante = Estudiante::create($atributosEst);
                } else {
                    $cambiosEst = [];
                    if ($celular !== null) {
                        $cambiosEst['telefono'] = $celular;
                        if ($colsIdentidad) {
                            $cambiosEst['celular'] = $celular;
                        }
                    }
                    if ($colsIdentidad) {
                        if ($tipoDoc !== null) {
                            $cambiosEst['tipo_documento'] = $tipoDoc;
                        }
                        if ($docNum !== null) {
                            $cambiosEst['documento_identidad'] = $docNum;
                        }
                    }
                    if ($cambiosEst !== []) {
                        $estudiante->fill($cambiosEst)->save();
                    }
                }
            } else {
                $user = User::create([
                    'name' => $nombre,
                    'email' => $email,
                    'password' => Hash::make(Str::random(32)),
                    'role_id' => (int) $rolEstudiante->id,
                ]);

                $atributosEst = [
                    'user_id' => (int) $user->id,
                    'telefono' => $celular,
                ];
                if ($colsIdentidad) {
                    $atributosEst['tipo_documento'] = $tipoDoc;
                    $atributosEst['documento_identidad'] = $docNum;
                    $atributosEst['celular'] = $celular;
                }

                $estudiante = Estudiante::create($atributosEst);
                $creado = true;
            }

            $estadoMatricula = $validados['estado_matricula'] ?? DocenteEstudiante::ESTADO_SIN_MATRICULA;
            $cicloCursando = isset($validados['ciclo_cursando']) && is_numeric($validados['ciclo_cursando'])
                ? (int) $validados['ciclo_cursando']
                : null;

            if (self::tablaDocenteEstudiantesDisponible()) {
                DocenteEstudiante::query()->updateOrCreate(
                    [
                        'docente_id' => $docenteId,
                        'estudiante_id' => (int) $estudiante->id,
                    ],
                    [
                        'estado_matricula' => $estadoMatricula,
                        'programa_id' => $programaId,
                        'ciclo_cursando' => $cicloCursando,
                        'periodo_id' => $periodoId,
                    ]
                );
            }

            if ($cobrosActivo && $programaId !== null && ProgramaService::tablaProgramaEstudiantesDisponible()) {
                ProgramaEstudiante::query()->updateOrCreate(
                    [
                        'docente_id' => $docenteId,
                        'programa_id' => $programaId,
                        'estudiante_id' => (int) $estudiante->id,
                    ],
                    [
                        'periodo_id' => $periodoId,
                        'ciclo_cursando' => $cicloCursando,
                        'matriculado_at' => $estadoMatricula === DocenteEstudiante::ESTADO_MATRICULADO ? now() : null,
                    ]
                );
            }

            // Adjuntar a asignaturas seleccionadas (cuando no está bloqueado por matrícula en Cobros)
            $grupoIdsSolicitados = array_values(array_unique(array_filter(
                array_map('intval', (array) ($validados['grupo_ids'] ?? [])),
                static fn (int $id): bool => $id > 0
            )));

            if ($grupoIdsSolicitados !== []) {
                $gruposValidos = Grupo::query()
                    ->where('docente_id', $docenteId)
                    ->whereIn('id', $grupoIdsSolicitados)
                    ->get();

                $cobrosService = app(CobrosService::class);
                foreach ($gruposValidos as $grupo) {
                    if (! $grupo->esEditable()) {
                        continue;
                    }

                    if ($cobrosActivo) {
                        $perGrupo = Grupo::columnaPeriodoDisponible() && $grupo->periodo_id !== null
                            ? (int) $grupo->periodo_id
                            : null;
                        if (! $cobrosService->estudianteEstaMatriculado($docenteId, (int) $estudiante->id, $perGrupo)) {
                            continue;
                        }
                    }

                    $grupo->estudiantes()->syncWithoutDetaching([(int) $estudiante->id]);
                }
            }

            return [
                'estudiante' => $estudiante,
                'creado' => $creado,
            ];
        });
    }

    /**
     * Actualiza los datos básicos y académicos/matrícula de un estudiante vinculado al docente.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws AuthorizationException|ValidationException
     */
    public function actualizarEstudiante(Docente $docente, int $estudianteId, array $datos, ?int $periodoId = null): void
    {
        $docenteId = (int) $docente->id;
        if (! $this->estudiantePerteneceADocente($docenteId, $estudianteId)) {
            throw new AuthorizationException('No tienes permisos para editar este estudiante.');
        }

        $cobrosActivo = CobrosService::moduloActivoParaDocente($docenteId);

        $validador = Validator::make($datos, [
            'tipo_documento' => ['nullable', 'string', 'max:15'],
            'documento_identidad' => ['nullable', 'string', 'max:40'],
            'celular' => ['nullable', 'string', 'max:30'],
            'estado_matricula' => ['nullable', Rule::in(DocenteEstudiante::ESTADOS_MATRICULA)],
            'programa_id' => ['nullable', 'integer'],
            'ciclo_cursando' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $validados = $validador->validate();

        $tipoDoc = $this->limpiarTextoNullable($validados['tipo_documento'] ?? null, 15);
        $docNum = $this->limpiarTextoNullable($validados['documento_identidad'] ?? null, 40);
        $celular = $this->limpiarTextoNullable($validados['celular'] ?? null, 30);

        if ($tipoDoc !== null) {
            $tipoDoc = strtoupper($tipoDoc);
        } elseif ($docNum !== null) {
            $tipoDoc = 'CC';
        }

        $programaId = null;
        if ($cobrosActivo && ! empty($validados['programa_id']) && ProgramaService::tablaDisponible()) {
            $prog = Programa::query()->delDocente($docenteId)->find((int) $validados['programa_id']);
            if ($prog instanceof Programa) {
                $programaId = (int) $prog->id;
            }
        }

        DB::transaction(function () use (
            $docenteId,
            $estudianteId,
            $cobrosActivo,
            $tipoDoc,
            $docNum,
            $celular,
            $validados,
            $programaId,
            $periodoId
        ): void {
            $estudiante = Estudiante::query()->findOrFail($estudianteId);
            $estudiante->telefono = $celular;

            if (Estudiante::columnasIdentidadDisponibles()) {
                $estudiante->setAttribute('tipo_documento', $tipoDoc);
                $estudiante->setAttribute('documento_identidad', $docNum);
                $estudiante->setAttribute('celular', $celular);
            }

            $estudiante->save();

            if (self::tablaDocenteEstudiantesDisponible()) {
                $atributosVinculo = [];
                if (isset($validados['estado_matricula'])) {
                    $atributosVinculo['estado_matricula'] = $validados['estado_matricula'];
                }
                if ($cobrosActivo) {
                    $atributosVinculo['programa_id'] = $programaId;
                }
                if ($periodoId !== null) {
                    $atributosVinculo['periodo_id'] = $periodoId;
                }

                if ($atributosVinculo !== []) {
                    DocenteEstudiante::query()->updateOrCreate(
                        [
                            'docente_id' => $docenteId,
                            'estudiante_id' => $estudianteId,
                        ],
                        $atributosVinculo
                    );
                }
            }

            if ($cobrosActivo && $programaId !== null && ProgramaService::tablaProgramaEstudiantesDisponible()) {
                ProgramaEstudiante::query()->updateOrCreate(
                    [
                        'docente_id' => $docenteId,
                        'programa_id' => $programaId,
                        'estudiante_id' => $estudianteId,
                    ],
                    [
                        'periodo_id' => $periodoId,
                    ]
                );
            }
        });
    }

    /**
     * Guarda una observación en la bitácora del estudiante.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function guardarObservacion(
        Docente $docente,
        int $estudianteId,
        string $contenido,
        string $tipo = EstudianteObservacion::TIPO_GENERAL,
        ?int $grupoId = null
    ): EstudianteObservacion {
        $docenteId = (int) $docente->id;

        if (! self::tablaObservacionesDisponible()) {
            throw ValidationException::withMessages([
                'observacion' => 'La tabla estudiante_observaciones aún no está disponible. Ejecuta las migraciones pendientes.',
            ]);
        }

        if (! $this->estudiantePerteneceADocente($docenteId, $estudianteId)) {
            throw new AuthorizationException('No tienes permisos para registrar observaciones a este estudiante.');
        }

        $contenidoLimpio = trim($contenido);
        if ($contenidoLimpio === '') {
            throw ValidationException::withMessages([
                'observacion' => 'Escribe una observación antes de guardar.',
            ]);
        }

        if (! in_array($tipo, EstudianteObservacion::TIPOS, true)) {
            $tipo = EstudianteObservacion::TIPO_GENERAL;
        }

        $grupoIdValido = null;
        if ($grupoId !== null && $grupoId > 0) {
            $grupoPropio = Grupo::query()->where('docente_id', $docenteId)->whereKey($grupoId)->exists();
            if ($grupoPropio) {
                $grupoIdValido = $grupoId;
            }
        }

        return EstudianteObservacion::create([
            'docente_id' => $docenteId,
            'estudiante_id' => $estudianteId,
            'grupo_id' => $grupoIdValido,
            'tipo' => $tipo,
            'contenido' => mb_substr($contenidoLimpio, 0, 2000, 'UTF-8'),
        ]);
    }

    /**
     * Ejecuta la importación masiva desde las filas pre-analizadas y validadas.
     *
     * @param  array<int, array<string, mixed>>  $filasValidadas
     * @return array{creados: int, actualizados: int, omitidos: int, errores: int}
     */
    public function ejecutarImportacion(Docente $docente, array $filasValidadas, ?int $periodoId = null): array
    {
        $creados = 0;
        $actualizados = 0;
        $omitidos = 0;
        $errores = 0;

        foreach ($filasValidadas as $fila) {
            $estado = (string) ($fila['estado'] ?? 'error');

            if ($estado === 'error') {
                $omitidos++;

                continue;
            }

            try {
                $grupoIds = [];
                if (! empty($fila['grupo_id']) && is_numeric($fila['grupo_id'])) {
                    $grupoIds[] = (int) $fila['grupo_id'];
                }

                $resultado = $this->crearEstudiante($docente, [
                    'nombre' => (string) ($fila['nombre'] ?? ''),
                    'email' => (string) ($fila['correo'] ?? ''),
                    'tipo_documento' => $fila['tipo_documento'] ?? null,
                    'documento_identidad' => $fila['documento_identidad'] ?? null,
                    'celular' => $fila['celular'] ?? null,
                    'programa_id' => $fila['programa_id'] ?? null,
                    'ciclo_cursando' => $fila['ciclo_cursando'] ?? null,
                    'estado_matricula' => $fila['estado_matricula'] ?? DocenteEstudiante::ESTADO_SIN_MATRICULA,
                    'grupo_ids' => $grupoIds,
                ], $periodoId);

                if ($resultado['creado']) {
                    $creados++;
                } else {
                    $actualizados++;
                }
            } catch (\Throwable) {
                $errores++;
            }
        }

        return [
            'creados' => $creados,
            'actualizados' => $actualizados,
            'omitidos' => $omitidos,
            'errores' => $errores,
        ];
    }

    public function estudiantePerteneceADocente(int $docenteId, int $estudianteId): bool
    {
        $enGrupo = DB::table('grupo_estudiante')
            ->join('grupos', 'grupos.id', '=', 'grupo_estudiante.grupo_id')
            ->where('grupos.docente_id', $docenteId)
            ->where('grupo_estudiante.estudiante_id', $estudianteId)
            ->exists();

        if ($enGrupo) {
            return true;
        }

        if (self::tablaDocenteEstudiantesDisponible()) {
            if (DocenteEstudiante::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->exists()) {
                return true;
            }
        }

        if (ProgramaService::tablaProgramaEstudiantesDisponible()) {
            if (ProgramaEstudiante::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->exists()) {
                return true;
            }
        }

        if (CobrosService::tablasDisponibles()) {
            if (CobroEstudiante::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Calcula la nota de cada estudiante por grupo en lote (null nunca cuenta como 0).
     *
     * @param  array<int, int>  $grupoIds
     * @param  array<int, int>  $estudianteIds
     * @return array<int, array<int, float>>
     */
    private function calcularNotasEnLote(array $grupoIds, array $estudianteIds): array
    {
        if ($grupoIds === [] || $estudianteIds === []) {
            return [];
        }

        $evaluaciones = Evaluacion::query()
            ->whereIn('grupo_id', $grupoIds)
            ->get(['id', 'grupo_id', 'porcentaje']);

        if ($evaluaciones->isEmpty()) {
            return [];
        }

        $evalMeta = [];
        $evalIds = [];
        foreach ($evaluaciones as $ev) {
            $id = (int) $ev->id;
            $evalIds[] = $id;
            $evalMeta[$id] = [
                'grupo_id' => (int) $ev->grupo_id,
                'porcentaje' => $ev->porcentaje !== null ? (float) $ev->porcentaje : null,
            ];
        }

        $calificaciones = Calificacion::query()
            ->whereIn('evaluacion_id', $evalIds)
            ->whereIn('estudiante_id', $estudianteIds)
            ->whereNotNull('nota')
            ->get(['evaluacion_id', 'estudiante_id', 'nota']);

        $acumuladoPonderado = [];
        $acumuladoSimple = [];

        foreach ($calificaciones as $cal) {
            $evId = (int) $cal->evaluacion_id;
            $meta = $evalMeta[$evId] ?? null;
            if ($meta === null) {
                continue;
            }

            $eId = (int) $cal->estudiante_id;
            $gId = $meta['grupo_id'];
            $nota = (float) $cal->nota;
            $pct = $meta['porcentaje'];

            if ($pct !== null && $pct > 0.0) {
                if (! isset($acumuladoPonderado[$eId][$gId])) {
                    $acumuladoPonderado[$eId][$gId] = ['suma' => 0.0, 'peso' => 0.0];
                }
                $acumuladoPonderado[$eId][$gId]['suma'] += $nota * $pct;
                $acumuladoPonderado[$eId][$gId]['peso'] += $pct;
            }

            $acumuladoSimple[$eId][$gId][] = $nota;
        }

        $resultado = [];
        foreach ($estudianteIds as $eId) {
            foreach ($grupoIds as $gId) {
                if (isset($acumuladoPonderado[$eId][$gId]) && $acumuladoPonderado[$eId][$gId]['peso'] > 0.0) {
                    $resultado[$eId][$gId] = round(
                        $acumuladoPonderado[$eId][$gId]['suma'] / $acumuladoPonderado[$eId][$gId]['peso'],
                        2
                    );
                } elseif (isset($acumuladoSimple[$eId][$gId]) && $acumuladoSimple[$eId][$gId] !== []) {
                    $notas = $acumuladoSimple[$eId][$gId];
                    $resultado[$eId][$gId] = round(array_sum($notas) / count($notas), 2);
                }
            }
        }

        return $resultado;
    }

    /**
     * Calcula el porcentaje de asistencia en lote para cada estudiante.
     *
     * @param  array<int, int>  $grupoIds
     * @param  array<int, int>  $estudianteIds
     * @return array<int, array{total: int, asistidas: int, porcentaje: ?float}>
     */
    private function calcularAsistenciaEnLote(array $grupoIds, array $estudianteIds): array
    {
        if ($grupoIds === [] || $estudianteIds === [] || ! Schema::hasTable('asistencias')) {
            return [];
        }

        $filas = Asistencia::query()
            ->whereIn('grupo_id', $grupoIds)
            ->whereIn('estudiante_id', $estudianteIds)
            ->selectRaw('estudiante_id, presente, COUNT(*) as cantidad')
            ->groupBy('estudiante_id', 'presente')
            ->get();

        $resultado = [];
        foreach ($filas as $fila) {
            $eId = (int) $fila->estudiante_id;
            $cant = (int) $fila->cantidad;
            $estado = (string) $fila->presente;

            if (! isset($resultado[$eId])) {
                $resultado[$eId] = ['total' => 0, 'asistidas' => 0, 'porcentaje' => null];
            }

            $resultado[$eId]['total'] += $cant;
            if ($estado === 'presente' || $estado === 'tarde') {
                $resultado[$eId]['asistidas'] += $cant;
            }
        }

        foreach ($resultado as $eId => $info) {
            if ($info['total'] > 0) {
                $resultado[$eId]['porcentaje'] = round(($info['asistidas'] / $info['total']) * 100, 1);
            }
        }

        return $resultado;
    }

    /**
     * Evalúa si un estudiante tiene matrícula confirmada a partir de sus cobros ya cargados en lote.
     *
     * @param  Collection<int, CobroEstudiante>  $cobrosEst
     */
    private function evaluarMatriculadoDesdeCobros(Collection $cobrosEst): bool
    {
        if ($cobrosEst->isEmpty()) {
            return false;
        }

        foreach ($cobrosEst as $cobro) {
            $tipo = (string) ($cobro->tarifa?->tipo ?? '');
            $nombre = (string) ($cobro->tarifa?->nombre ?? '');
            $pagado = (int) $cobro->pagado;

            if (
                $tipo === TarifaCobro::TIPO_PAGO_CONTADO
                && $pagado > 0
                && CobrosService::esConceptoQueIncluyeMatricula($tipo, $nombre)
            ) {
                return true;
            }
        }

        $cobrosMatricula = $cobrosEst->filter(
            static fn (CobroEstudiante $c): bool => (string) ($c->tarifa?->tipo ?? '') === TarifaCobro::TIPO_MATRICULA
        );

        if ($cobrosMatricula->isEmpty()) {
            return false;
        }

        $colsDist = CobrosService::columnasDistribucionDisponibles();

        return $cobrosMatricula->every(static function (CobroEstudiante $c) use ($colsDist): bool {
            $saldo = (int) $c->saldo;
            $pagado = (int) $c->pagado;
            $distribuir = $colsDist && (bool) ($c->getAttribute('distribuir_en_mensualidades') ?? false);

            return $saldo === 0 || ($pagado > 0 && $distribuir);
        });
    }

    private function limpiarTextoNullable(mixed $valor, int $max): ?string
    {
        if (! is_scalar($valor)) {
            return null;
        }

        $limpio = trim((string) $valor);

        return $limpio !== '' ? mb_substr($limpio, 0, $max, 'UTF-8') : null;
    }
}
