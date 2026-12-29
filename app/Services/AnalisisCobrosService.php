<?php

namespace App\Services;

use App\Models\CobroEstudiante;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\IaConsumo;
use App\Models\PagoCobro;
use App\Models\Periodo;
use App\Models\PeriodoAcademico;
use App\Models\TarifaCobro;
use App\Services\Ia\DTOs\MensajeIa;
use App\Services\Ia\DTOs\SolicitudIa;
use App\Services\Ia\EnrutadorProveedorIaService;
use App\Support\CobrosPresentacion;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Mockery\MockInterface;

class AnalisisCobrosService
{
    public const ZONA_HORARIA = CobrosService::ZONA_HORARIA;

    private const TABLA_INFORMES = 'informes_financieros';

    /**
     * @var array<int, array{abrev: string, nombre: string}>
     */
    private const MESES_ES = [
        1 => ['abrev' => 'Ene', 'nombre' => 'Enero'],
        2 => ['abrev' => 'Feb', 'nombre' => 'Febrero'],
        3 => ['abrev' => 'Mar', 'nombre' => 'Marzo'],
        4 => ['abrev' => 'Abr', 'nombre' => 'Abril'],
        5 => ['abrev' => 'May', 'nombre' => 'Mayo'],
        6 => ['abrev' => 'Jun', 'nombre' => 'Junio'],
        7 => ['abrev' => 'Jul', 'nombre' => 'Julio'],
        8 => ['abrev' => 'Ago', 'nombre' => 'Agosto'],
        9 => ['abrev' => 'Sep', 'nombre' => 'Septiembre'],
        10 => ['abrev' => 'Oct', 'nombre' => 'Octubre'],
        11 => ['abrev' => 'Nov', 'nombre' => 'Noviembre'],
        12 => ['abrev' => 'Dic', 'nombre' => 'Diciembre'],
    ];

    /**
     * @var array<string, string>
     */
    private const COLORES_MEDIOS = [
        PagoCobro::METODO_EFECTIVO => '#2563EB',
        PagoCobro::METODO_NEQUI_DAVIPLATA => '#0D9488',
        PagoCobro::METODO_TRANSFERENCIA => '#7C3AED',
        PagoCobro::METODO_TARJETA => '#F59E0B',
    ];

    /**
     * @var array<string, array{etiqueta: string, color: string}>
     */
    private const CONCEPTOS_CATALOGO = [
        TarifaCobro::TIPO_MENSUALIDAD => ['etiqueta' => 'Mensualidades', 'color' => '#2563EB'],
        TarifaCobro::TIPO_MATRICULA => ['etiqueta' => 'Matrículas', 'color' => '#0D9488'],
        TarifaCobro::TIPO_DIPLOMADO => ['etiqueta' => 'Diplomados', 'color' => '#7C3AED'],
        TarifaCobro::TIPO_DERECHOS_GRADO => ['etiqueta' => 'Derechos de Grado', 'color' => '#F59E0B'],
        TarifaCobro::TIPO_OTRO => ['etiqueta' => 'Otros', 'color' => '#64748B'],
    ];

    /**
     * @var array<string, bool>
     */
    private static array $tablaDisponibleCache = [];

    public function __construct(
        private readonly CobrosService $cobrosService = new CobrosService,
    ) {}

    public static function tablaInformesDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable(self::TABLA_INFORMES);
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:".self::TABLA_INFORMES;

        if (array_key_exists($clave, self::$tablaDisponibleCache)) {
            return self::$tablaDisponibleCache[$clave];
        }

        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            self::$tablaDisponibleCache[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable(self::TABLA_INFORMES);
        $ttl = $existe ? now()->addHours(12) : now()->addSeconds(30);
        Cache::put($clave, $existe, $ttl);
        self::$tablaDisponibleCache[$clave] = $existe;

        return $existe;
    }

    public static function resetCacheTablas(): void
    {
        self::$tablaDisponibleCache = [];

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');

        Cache::forget("schema_has_table:{$connection}:{$schema}:".self::TABLA_INFORMES);
    }

    /**
     * Lista semestres disponibles (descendente), garantizando siempre el actual,
     * el anterior y los equivalentes del año previo.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarSemestresDisponibles(Docente $docente): array
    {
        $docenteId = (int) $docente->id;
        $hoy = Carbon::now(self::ZONA_HORARIA);
        $anioActual = (int) $hoy->year;
        $semActual = $hoy->month <= 6 ? 1 : 2;
        [$anioAnt, $semAnt] = $this->desplazarSemestre($anioActual, $semActual, -1);

        /** @var array<string, array{anio: int, semestre: int}> $encontrados */
        $encontrados = [];
        $registrar = static function (int $anio, int $semestre) use (&$encontrados): void {
            if ($anio < 2000 || $anio > 2100 || ! in_array($semestre, [1, 2], true)) {
                return;
            }

            $encontrados["{$anio}-{$semestre}"] = [
                'anio' => $anio,
                'semestre' => $semestre,
            ];
        };

        $registrar($anioActual, $semActual);
        $registrar($anioAnt, $semAnt);
        $registrar($anioActual - 1, $semActual);
        $registrar($anioActual - 1, $semAnt);

        if (Schema::hasTable('periodos_academicos')) {
            $periodos = PeriodoAcademico::query()->get(['anio', 'semestre']);

            foreach ($periodos as $periodo) {
                $registrar((int) $periodo->anio, (int) $periodo->semestre);
            }
        }

        if ($docenteId > 0) {
            if (PeriodoService::tablaDisponible()) {
                $periodosConfigurados = Periodo::query()
                    ->delDocente($docenteId)
                    ->activos()
                    ->where('tipo_ciclo', Periodo::TIPO_SEMESTRAL)
                    ->get();

                foreach ($periodosConfigurados as $periodoConfigurado) {
                    if (
                        $periodoConfigurado->esVigenteEn($hoy)
                        && in_array((int) $periodoConfigurado->numero_ciclo, [1, 2], true)
                    ) {
                        $registrar((int) $periodoConfigurado->anio, (int) $periodoConfigurado->numero_ciclo);
                    }
                }
            }

            $grupos = Grupo::query()
                ->where('docente_id', $docenteId)
                ->get(['anio', 'semestre']);

            foreach ($grupos as $grupo) {
                $registrar((int) $grupo->anio, (int) $grupo->semestre);
            }

            if (CobrosService::tablasDisponibles()) {
                $fechasPagos = PagoCobro::query()
                    ->where('docente_id', $docenteId)
                    ->whereNotNull('fecha_pago')
                    ->distinct()
                    ->pluck('fecha_pago');

                foreach ($fechasPagos as $fecha) {
                    $this->registrarFechaEnSemestres($fecha, $registrar);
                }

                $fechasCobros = CobroEstudiante::query()
                    ->where('docente_id', $docenteId)
                    ->whereNotNull('fecha_vencimiento')
                    ->distinct()
                    ->pluck('fecha_vencimiento');

                foreach ($fechasCobros as $fecha) {
                    $this->registrarFechaEnSemestres($fecha, $registrar);
                }
            }
        }

        uksort($encontrados, static function (string $a, string $b) use ($encontrados): int {
            $itemA = $encontrados[$a];
            $itemB = $encontrados[$b];

            if ($itemA['anio'] !== $itemB['anio']) {
                return $itemB['anio'] <=> $itemA['anio'];
            }

            return $itemB['semestre'] <=> $itemA['semestre'];
        });

        $resultado = [];

        foreach ($encontrados as $item) {
            $resultado[] = $this->construirSemestrePorClave($item['anio'], $item['semestre']);
        }

        return $resultado;
    }

    /**
     * Lista los ciclos configurados por el docente (activos primero, luego desactivados)
     * para análisis financiero e histórico.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarCiclosFinancierosDocente(Docente $docente): array
    {
        if (! PeriodoService::tablaDisponible()) {
            return [];
        }

        $query = Periodo::query()->delDocente((int) $docente->id);

        if (Grupo::columnaPeriodoDisponible()) {
            $query->withCount('grupos');
        }

        $periodos = $query->get();

        if ($periodos->isEmpty()) {
            return [];
        }

        $ordenados = $periodos->sort(static function (Periodo $a, Periodo $b): int {
            if ((bool) $a->activo !== (bool) $b->activo) {
                return $a->activo ? -1 : 1;
            }

            if ((int) $a->anio !== (int) $b->anio) {
                return (int) $b->anio <=> (int) $a->anio;
            }

            $cmpInicio = strcmp(
                (string) ($b->clases_inicio?->toDateString() ?? $b->matricula_inicio?->toDateString() ?? ''),
                (string) ($a->clases_inicio?->toDateString() ?? $a->matricula_inicio?->toDateString() ?? ''),
            );

            if ($cmpInicio !== 0) {
                return $cmpInicio;
            }

            return (int) $b->id <=> (int) $a->id;
        })->values();

        return $ordenados
            ->map(fn (Periodo $periodo): array => $this->construirCicloDesdePeriodo($periodo))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function resolverSemestre(Docente $docente, ?string $clave = null): array
    {
        $ciclos = $this->listarCiclosFinancierosDocente($docente);

        if (is_string($clave) && ($periodoId = $this->extraerPeriodoIdDeClave($clave)) !== null) {
            foreach ($ciclos as $ciclo) {
                if ((int) ($ciclo['periodo_id'] ?? 0) === $periodoId) {
                    return $ciclo;
                }
            }
        }

        if (($clave === null || trim($clave) === '') && $ciclos !== []) {
            foreach ($ciclos as $ciclo) {
                if ((bool) ($ciclo['activo'] ?? false)) {
                    return $ciclo;
                }
            }

            return $ciclos[0];
        }

        $disponibles = $this->listarSemestresDisponibles($docente);

        if (is_string($clave) && preg_match('/^(\d{4})-([12])$/', trim($clave), $m) === 1) {
            $claveLimpia = $m[1].'-'.$m[2];

            foreach ($disponibles as $semestre) {
                if ($semestre['clave'] === $claveLimpia) {
                    return $semestre;
                }
            }

            return $this->construirSemestrePorClave((int) $m[1], (int) $m[2]);
        }

        $hoy = Carbon::now(self::ZONA_HORARIA);
        $claveActual = $hoy->year.'-'.($hoy->month <= 6 ? 1 : 2);

        foreach ($disponibles as $semestre) {
            if ($semestre['clave'] === $claveActual) {
                return $semestre;
            }
        }

        return $disponibles[0] ?? $this->construirSemestrePorClave((int) $hoy->year, $hoy->month <= 6 ? 1 : 2);
    }

    /**
     * @return array<string, mixed>
     */
    public function cargarAnaliticaDocente(
        Docente $docente,
        string $semestreClave,
        ?string $mesClave = null,
        ?int $semanaNum = null,
        ?string $gruposFiltroAnio = null,
        ?string $gruposFiltroCiclo = null,
    ): array {
        $docenteId = (int) $docente->id;
        $hoy = Carbon::now(self::ZONA_HORARIA)->startOfDay();
        $hoyStr = $hoy->toDateString();

        $ciclosConfigurados = $this->listarCiclosFinancierosDocente($docente);

        if ($ciclosConfigurados !== []) {
            $semestres = $ciclosConfigurados;
            $semestreActual = null;
            $periodoIdSolicitado = $this->extraerPeriodoIdDeClave($semestreClave);

            if ($periodoIdSolicitado !== null) {
                foreach ($ciclosConfigurados as $ciclo) {
                    if ((int) ($ciclo['periodo_id'] ?? 0) === $periodoIdSolicitado) {
                        $semestreActual = $ciclo;
                        break;
                    }
                }
            }

            if ($semestreActual === null) {
                if (preg_match('/^(\d{4})-([12])$/', trim($semestreClave)) === 1) {
                    $semestreActual = $this->resolverSemestre($docente, $semestreClave);
                } else {
                    foreach ($ciclosConfigurados as $ciclo) {
                        if ((bool) ($ciclo['activo'] ?? false)) {
                            $semestreActual = $ciclo;
                            break;
                        }
                    }

                    $semestreActual ??= $ciclosConfigurados[0];
                }
            }
        } else {
            $semestres = $this->listarSemestresDisponibles($docente);
            $semestreActual = $this->resolverSemestre($docente, $semestreClave);
        }

        $periodoIdActivo = isset($semestreActual['periodo_id'])
            ? (int) $semestreActual['periodo_id']
            : $this->extraerPeriodoIdDeClave($semestreClave);

        $semInicio = (string) $semestreActual['fecha_inicio'];
        $semFin = (string) $semestreActual['fecha_fin'];

        $mesInfo = $this->buscarMesEnSemestre($semestreActual, $mesClave);
        $mesSeleccionado = $mesInfo !== null ? (string) $mesInfo['clave'] : null;

        $semanasDelMes = $mesSeleccionado !== null ? $this->calcularSemanasMes($mesSeleccionado) : [];
        $semanaInfo = null;

        if ($mesSeleccionado !== null && $semanaNum !== null && $semanaNum >= 1) {
            foreach ($semanasDelMes as $sem) {
                if ($sem['num'] === $semanaNum) {
                    $semanaInfo = $sem;
                    break;
                }
            }
        }

        $semanaSeleccionada = $semanaInfo !== null ? (int) $semanaInfo['num'] : null;

        $cicloAnterior = null;
        if ($periodoIdActivo !== null && $ciclosConfigurados !== []) {
            $cicloAnterior = $this->buscarCicloAnterior($ciclosConfigurados, $semestreActual);
        }

        // Ventana para Ingresos Recaudados, Arqueo, Evolución/Distribución y Auditoría: semana > mes > semestre/ciclo
        if ($semanaInfo !== null) {
            $ventanaInicio = (string) $semanaInfo['inicio'];
            $ventanaFin = (string) $semanaInfo['fin'];
            $prevFin = Carbon::parse($ventanaInicio, self::ZONA_HORARIA)->subDay();
            $prevInicio = $prevFin->copy()->subDays(6);
            $comparacionEtiqueta = 'vs semana anterior';
            $modoVentana = 'semana';
        } elseif ($mesInfo !== null) {
            $ventanaInicio = (string) $mesInfo['inicio'];
            $ventanaFin = (string) $mesInfo['fin'];
            $prevMesCarbon = Carbon::parse($ventanaInicio, self::ZONA_HORARIA)->subMonthNoOverflow();
            $prevInicio = $prevMesCarbon->copy()->startOfMonth();
            $prevFin = $prevMesCarbon->copy()->endOfMonth();
            $comparacionEtiqueta = 'vs mes anterior';
            $modoVentana = 'mes';
        } else {
            $ventanaInicio = $semInicio;
            $ventanaFin = $semFin;

            if ($periodoIdActivo !== null) {
                if ($cicloAnterior !== null) {
                    $prevInicio = Carbon::parse((string) $cicloAnterior['fecha_inicio'], self::ZONA_HORARIA);
                    $prevFin = Carbon::parse((string) $cicloAnterior['fecha_fin'], self::ZONA_HORARIA);
                } else {
                    $prevInicio = Carbon::parse($semInicio, self::ZONA_HORARIA)->subMonthsNoOverflow(max(1, count((array) ($semestreActual['meses'] ?? []))));
                    $prevFin = Carbon::parse($semInicio, self::ZONA_HORARIA)->subDay();
                }
                $comparacionEtiqueta = 'vs ciclo anterior';
            } else {
                [$prevAnio, $prevSem] = $this->desplazarSemestre((int) $semestreActual['anio'], (int) $semestreActual['semestre'], -1);
                $semAnterior = $this->construirSemestrePorClave($prevAnio, $prevSem);
                $prevInicio = Carbon::parse((string) $semAnterior['fecha_inicio'], self::ZONA_HORARIA);
                $prevFin = Carbon::parse((string) $semAnterior['fecha_fin'], self::ZONA_HORARIA);
                $comparacionEtiqueta = 'vs semestre anterior';
            }
            $modoVentana = 'semestre';
        }

        $prevInicioStr = $prevInicio->toDateString();
        $prevFinStr = $prevFin->toDateString();

        // Ventana para Por Vencer y Cartera/Mora: SOLO afectada por $mesSeleccionado (NUNCA $semanaSeleccionada)
        $moraInicio = $mesInfo !== null ? (string) $mesInfo['inicio'] : $semInicio;
        $moraFin = $mesInfo !== null ? (string) $mesInfo['fin'] : $semFin;

        $todosGrupos = Grupo::query()
            ->where('docente_id', $docenteId)
            ->with('materia')
            ->withCount('estudiantes')
            ->get()
            ->keyBy('id');

        $gruposDelCiclo = ($periodoIdActivo !== null && Grupo::columnaPeriodoDisponible())
            ? $todosGrupos->filter(static fn (Grupo $g): bool => (int) ($g->periodo_id ?? 0) === $periodoIdActivo)
            : $todosGrupos;

        if (! CobrosService::tablasDisponibles()) {
            $seccionGruposVacia = $this->construirSeccionGruposConFiltros(
                ciclosConfigurados: $ciclosConfigurados,
                semestreActual: $semestreActual,
                todosGrupos: $todosGrupos,
                pagos: collect(),
                cobrosActivos: collect(),
                tarifas: collect(),
                pagosVentanaFallback: collect(),
                cobrosVentanaMoraFallback: collect(),
                cobrosEnMoraFallback: collect(),
                gruposFiltroAnio: $gruposFiltroAnio,
                gruposFiltroCiclo: $gruposFiltroCiclo,
                mesInfo: $mesInfo,
                ventanaInicio: $ventanaInicio,
                ventanaFin: $ventanaFin,
                moraInicio: $moraInicio,
                moraFin: $moraFin,
                hoyStr: $hoyStr,
            );

            return $this->construirEstructuraVacia(
                semestres: $semestres,
                semestreActual: $semestreActual,
                mesSeleccionado: $mesSeleccionado,
                semanaSeleccionada: $semanaSeleccionada,
                mesInfo: $mesInfo,
                semanasDelMes: $semanasDelMes,
                comparacionEtiqueta: $comparacionEtiqueta,
                grupos: $gruposDelCiclo,
                hoyStr: $hoyStr,
                gruposResumenOverride: $seccionGruposVacia['grupos'],
                gruposFiltros: $seccionGruposVacia['grupos_filtros'],
            );
        }

        $tarifas = TarifaCobro::query()
            ->where('docente_id', $docenteId)
            ->get()
            ->keyBy('id');

        $soportaProgramaAnalisis = Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible();
        $cobrosAnalisisWith = ['estudiante.user', 'tarifa', 'grupo.materia'];
        if ($soportaProgramaAnalisis) {
            $cobrosAnalisisWith[] = 'grupo.programa:id,nombre';
        }

        $cobros = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->with($cobrosAnalisisWith)
            ->get();

        $pagos = PagoCobro::query()
            ->where('docente_id', $docenteId)
            ->with(['tarifa', 'cobroEstudiante.tarifa', 'estudiante.user'])
            ->get()
            ->filter(static fn (PagoCobro $p): bool => ($p->estado ?? PagoCobro::ESTADO_APROBADO) === PagoCobro::ESTADO_APROBADO)
            ->values();

        $financiarPorEstudiante = $this->cobrosService->obtenerMapaFinanciarAMeses($docenteId);
        $excluidosIds = $this->cobrosService->obtenerIdsCobrosExcluidosPorPlanDependiente($cobros, $financiarPorEstudiante);

        /** @var Collection<int, CobroEstudiante> $cobrosActivos */
        $cobrosActivos = $cobros
            ->reject(static fn (CobroEstudiante $c): bool => isset($excluidosIds[(int) $c->id]))
            ->values();

        // Aislamiento estricto por ciclo cuando el docente usa períodos configurados
        if ($periodoIdActivo !== null) {
            $cobrosScope = $cobrosActivos->filter(function (CobroEstudiante $c) use ($tarifas, $todosGrupos, $periodoIdActivo, $semInicio, $semFin): bool {
                $pid = $this->resolverPeriodoIdDeCobro($c, $tarifas, $todosGrupos);

                return $this->perteneceAPeriodo($pid, $periodoIdActivo, $this->resolverFechaCobro($c), $semInicio, $semFin);
            })->values();

            $pagosScope = $pagos->filter(function (PagoCobro $p) use ($tarifas, $todosGrupos, $periodoIdActivo, $semInicio, $semFin): bool {
                $pid = $this->resolverPeriodoIdDePago($p, $tarifas, $todosGrupos);

                return $this->perteneceAPeriodo($pid, $periodoIdActivo, $p->fecha_pago?->toDateString(), $semInicio, $semFin);
            })->values();

            if ($modoVentana === 'semestre') {
                // En vista de ciclo completo se incluyen pagos/cobros anticipados del mismo ciclo (ej. matrícula pagada antes del inicio de clases).
                $pagosVentana = $pagosScope;
                $cobrosVentana = $cobrosScope;
                $cobrosVentanaMora = $cobrosScope;

                if ($cicloAnterior !== null) {
                    $prevPid = (int) $cicloAnterior['periodo_id'];
                    $pagosPrevios = $pagos->filter(function (PagoCobro $p) use ($tarifas, $todosGrupos, $prevPid, $prevInicioStr, $prevFinStr): bool {
                        $pid = $this->resolverPeriodoIdDePago($p, $tarifas, $todosGrupos);

                        return $this->perteneceAPeriodo($pid, $prevPid, $p->fecha_pago?->toDateString(), $prevInicioStr, $prevFinStr);
                    })->values();
                } else {
                    $pagosPrevios = collect();
                }
            } else {
                $pagosVentana = $this->filtrarPagosEnRango($pagosScope, $ventanaInicio, $ventanaFin);
                $pagosPrevios = $this->filtrarPagosEnRango($pagosScope, $prevInicioStr, $prevFinStr);
                $cobrosVentana = $this->filtrarCobrosEnRango($cobrosScope, $ventanaInicio, $ventanaFin);
                $cobrosVentanaMora = $this->filtrarCobrosEnRango($cobrosScope, $moraInicio, $moraFin);
            }
        } else {
            $cobrosScope = $cobrosActivos;
            $pagosScope = $pagos;
            $pagosVentana = $this->filtrarPagosEnRango($pagosScope, $ventanaInicio, $ventanaFin);
            $pagosPrevios = $this->filtrarPagosEnRango($pagosScope, $prevInicioStr, $prevFinStr);
            $cobrosVentana = $this->filtrarCobrosEnRango($cobrosScope, $ventanaInicio, $ventanaFin);
            $cobrosVentanaMora = $this->filtrarCobrosEnRango($cobrosScope, $moraInicio, $moraFin);
        }

        $totalRecaudado = (int) $pagosVentana->sum('monto');
        $totalPrevio = (int) $pagosPrevios->sum('monto');
        $metaVentana = (int) $cobrosVentana->sum('valor_neto');
        $porcentajeMeta = $metaVentana > 0 ? round(($totalRecaudado / $metaVentana) * 100, 1) : 0.0;

        $variacion = $this->calcularVariacion($totalRecaudado, $totalPrevio);

        // Comparación adicional del mes elegido vs el mes calendario actual (si son diferentes)
        $comparacionVsActualPorcentaje = null;
        $comparacionVsActualLabel = null;
        $mesActualClave = $hoy->format('Y-m');

        if ($mesSeleccionado !== null && $mesSeleccionado !== $mesActualClave) {
            $mesActualInicio = $hoy->copy()->startOfMonth()->toDateString();
            $mesActualFin = $hoy->copy()->endOfMonth()->toDateString();
            $pagosMesActual = $this->filtrarPagosEnRango($pagosScope, $mesActualInicio, $mesActualFin);
            $pagosMesSel = $this->filtrarPagosEnRango($pagosScope, (string) $mesInfo['inicio'], (string) $mesInfo['fin']);
            $varActual = $this->calcularVariacion((int) $pagosMesSel->sum('monto'), (int) $pagosMesActual->sum('monto'));
            $comparacionVsActualPorcentaje = $varActual['porcentaje'];
            $comparacionVsActualLabel = 'vs mes actual ('.(self::MESES_ES[(int) $hoy->month]['abrev'] ?? $mesActualClave).')';
        }

        // Sparkline para mini gráfico SVG
        $sparklineData = $this->construirSparkline(
            pagosActivos: $pagosVentana,
            pagosPrevios: $pagosPrevios,
            modoVentana: $modoVentana,
            ventanaInicio: $ventanaInicio,
            ventanaFin: $ventanaFin,
            prevInicio: $prevInicioStr,
            prevFin: $prevFinStr,
            semestreActual: $semestreActual,
            semanasDelMes: $semanasDelMes,
            agruparExtremos: $periodoIdActivo !== null && $modoVentana === 'semestre',
        );

        $esSemestreActual = $hoyStr >= $semInicio && $hoyStr <= $semFin;

        if ($mesInfo !== null) {
            $porVencerInicio = max($hoyStr, (string) $mesInfo['inicio']);
            $porVencerFin = (string) $mesInfo['fin'];
            $tituloPorVencer = 'Por Vencer ('.(string) $mesInfo['abrev'].')';
            $cobrosPorVencer = $cobrosVentanaMora->filter(function (CobroEstudiante $c) use ($porVencerInicio, $porVencerFin): bool {
                if ((int) $c->saldo <= 0 || $c->estado === CobroEstudiante::ESTADO_EN_MORA) {
                    return false;
                }

                $fecha = $this->resolverFechaCobro($c);

                return $fecha !== null && $fecha >= $porVencerInicio && $fecha <= $porVencerFin;
            });
        } elseif ($esSemestreActual) {
            $en15Dias = $hoy->copy()->addDays(15)->toDateString();
            $tituloPorVencer = 'Por Vencer (Próx. 15 días)';
            $cobrosPorVencer = $cobrosScope->filter(function (CobroEstudiante $c) use ($hoyStr, $en15Dias): bool {
                if ((int) $c->saldo <= 0 || $c->estado === CobroEstudiante::ESTADO_EN_MORA) {
                    return false;
                }

                $fecha = $c->fecha_vencimiento?->toDateString();

                return $fecha !== null && $fecha >= $hoyStr && $fecha <= $en15Dias;
            });
        } else {
            $tituloPorVencer = 'Por Vencer ('.(string) $semestreActual['etiqueta'].')';
            $cobrosPorVencer = $cobrosVentanaMora->filter(function (CobroEstudiante $c) use ($hoyStr): bool {
                if ((int) $c->saldo <= 0 || $c->estado === CobroEstudiante::ESTADO_EN_MORA) {
                    return false;
                }

                $fecha = $this->resolverFechaCobro($c);

                return $fecha !== null && $fecha >= $hoyStr;
            });
        }

        // Por Vencer & Cartera y Mora (sujetos SOLO a $mesSeleccionado)
        $esperadoMoraVentana = (int) $cobrosVentanaMora->sum('valor_neto');
        $pagadoMoraVentana = (int) $cobrosVentanaMora->sum('pagado');

        $totalPorVencer = (int) $cobrosPorVencer->sum('saldo');
        $cuotasPorVencerCount = $cobrosPorVencer->count();
        $pctPagado = $esperadoMoraVentana > 0 ? round(($pagadoMoraVentana / $esperadoMoraVentana) * 100, 1) : 0.0;
        $pctPorVencer = $esperadoMoraVentana > 0 ? round(($totalPorVencer / $esperadoMoraVentana) * 100, 1) : 0.0;

        // Cartera y Mora + Antigüedad
        $cobrosEnMora = $cobrosVentanaMora->filter(function (CobroEstudiante $c) use ($hoyStr): bool {
            return $this->estaCobroEnMora($c, $hoyStr);
        })->values();

        $totalCarteraMora = (int) $cobrosEnMora->sum('saldo');
        $estudiantesEnMoraCount = $cobrosEnMora->pluck('estudiante_id')->unique()->count();
        $estudiantesConSaldoPendienteCount = $cobrosVentanaMora
            ->filter(static fn (CobroEstudiante $c): bool => (int) $c->saldo > 0)
            ->pluck('estudiante_id')
            ->unique()
            ->count();
        $porcentajeBarraMora = $esperadoMoraVentana > 0
            ? min(100.0, round(($totalCarteraMora / $esperadoMoraVentana) * 100, 1))
            : 0.0;

        $moraAntiguedad = $this->construirMoraAntiguedad($cobrosEnMora, $hoy, $gruposDelCiclo);

        // Arqueo por Medio de Pago (usa ventana activa)
        $arqueoMedios = $this->construirArqueoMedios($pagosVentana);

        // Evolución (mensual o semanal)
        $evolucion = $this->construirEvolucion(
            pagos: $pagosScope,
            cobrosActivos: $cobrosScope,
            semestreActual: $semestreActual,
            mesInfo: $mesInfo,
            semanasDelMes: $semanasDelMes,
            semanaSeleccionada: $semanaSeleccionada,
            agruparExtremos: $periodoIdActivo !== null && $mesInfo === null,
        );

        // Distribución por concepto y medio
        $porConcepto = $this->construirDistribucionConcepto($pagosVentana, $tarifas);
        $distribucion = [
            'por_concepto' => $porConcepto,
            'por_medio' => $arqueoMedios,
            'total' => $totalRecaudado,
        ];

        // Desempeño por grupos con filtros independientes (Año, Ciclo, Semestre estudiante próximamente)
        $seccionGrupos = $this->construirSeccionGruposConFiltros(
            ciclosConfigurados: $ciclosConfigurados,
            semestreActual: $semestreActual,
            todosGrupos: $todosGrupos,
            pagos: $pagos,
            cobrosActivos: $cobrosActivos,
            tarifas: $tarifas,
            pagosVentanaFallback: $pagosVentana,
            cobrosVentanaMoraFallback: $cobrosVentanaMora,
            cobrosEnMoraFallback: $cobrosEnMora,
            gruposFiltroAnio: $gruposFiltroAnio,
            gruposFiltroCiclo: $gruposFiltroCiclo,
            mesInfo: $mesInfo,
            ventanaInicio: $ventanaInicio,
            ventanaFin: $ventanaFin,
            moraInicio: $moraInicio,
            moraFin: $moraFin,
            hoyStr: $hoyStr,
        );

        // Auditoría de descuentos, becas y abonos
        $auditoria = $this->construirAuditoria($pagosVentana);

        return [
            'semestres' => $semestres,
            'semestre_actual' => $semestreActual,
            'mes_seleccionado' => $mesSeleccionado,
            'semana_seleccionada' => $semanaSeleccionada,
            'semanas_mes' => $semanasDelMes,
            'kpis' => [
                'ingresos_recaudados' => [
                    'total' => $totalRecaudado,
                    'meta' => $metaVentana,
                    'porcentaje_meta' => $porcentajeMeta,
                    'pagos_count' => $pagosVentana->count(),
                    'variacion_porcentaje' => $variacion['porcentaje'],
                    'variacion_tendencia' => $variacion['tendencia'],
                    'comparacion_etiqueta' => $comparacionEtiqueta,
                    'comparacion_vs_actual_porcentaje' => $comparacionVsActualPorcentaje,
                    'comparacion_vs_actual_label' => $comparacionVsActualLabel,
                    'sparkline' => $sparklineData['actual'],
                    'sparkline_anterior' => $sparklineData['anterior'],
                    'sparkline_diferencia' => $sparklineData['diferencia'],
                ],
                'por_vencer' => [
                    'total' => $totalPorVencer,
                    'cuotas_count' => $cuotasPorVencerCount,
                    'porcentaje_pagado' => $pctPagado,
                    'porcentaje_por_vencer' => $pctPorVencer,
                    'titulo' => $tituloPorVencer,
                ],
                'cartera_mora' => [
                    'total' => $totalCarteraMora,
                    'estudiantes_en_mora_count' => $estudiantesEnMoraCount,
                    'estudiantes_con_saldo_pendiente_count' => $estudiantesConSaldoPendienteCount,
                    'porcentaje_barra' => $porcentajeBarraMora,
                ],
                'arqueo_medios' => $arqueoMedios,
            ],
            'evolucion' => $evolucion,
            'distribucion' => $distribucion,
            'grupos' => $seccionGrupos['grupos'],
            'grupos_filtros' => $seccionGrupos['grupos_filtros'],
            'auditoria' => $auditoria,
            'mora_antiguedad' => $moraAntiguedad,
        ];
    }

    /**
     * Compara dos semestres completos, meses específicos o rangos personalizados.
     *
     * @return array<string, mixed>
     */
    public function compararSemestres(
        Docente $docente,
        string $semestreBaseClave,
        string $semestreCompClave,
        ?int $grupoId = null,
        ?string $fechaInicioBase = null,
        ?string $fechaFinBase = null,
        ?string $fechaInicioComp = null,
        ?string $fechaFinComp = null,
    ): array {
        $docenteId = (int) $docente->id;
        $hoyStr = Carbon::now(self::ZONA_HORARIA)->toDateString();

        $semBase = $this->resolverSemestre($docente, $semestreBaseClave);
        $semComp = $this->resolverSemestre($docente, $semestreCompClave);

        $gruposDocenteIds = Grupo::query()
            ->where('docente_id', $docenteId)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $grupoIdValido = ($grupoId !== null && in_array($grupoId, $gruposDocenteIds, true)) ? $grupoId : null;

        [$baseInicio, $baseFin] = $this->normalizarRango(
            $fechaInicioBase ?: (string) $semBase['fecha_inicio'],
            $fechaFinBase ?: (string) $semBase['fecha_fin'],
        );
        [$compInicio, $compFin] = $this->normalizarRango(
            $fechaInicioComp ?: (string) $semComp['fecha_inicio'],
            $fechaFinComp ?: (string) $semComp['fecha_fin'],
        );

        $baseMeta = array_merge($semBase, [
            'fecha_inicio_activa' => $baseInicio,
            'fecha_fin_activa' => $baseFin,
            'etiqueta_rango' => $this->formatearEtiquetaRango($baseInicio, $baseFin, $semBase),
        ]);
        $compMeta = array_merge($semComp, [
            'fecha_inicio_activa' => $compInicio,
            'fecha_fin_activa' => $compFin,
            'etiqueta_rango' => $this->formatearEtiquetaRango($compInicio, $compFin, $semComp),
        ]);

        if (! CobrosService::tablasDisponibles()) {
            return [
                'base' => array_merge($baseMeta, ['esperado' => 0]),
                'comparativo' => array_merge($compMeta, ['esperado' => 0]),
                'grupo_id' => $grupoIdValido,
                'kpis' => [
                    'recaudado' => $this->construirKpiComparativo(0, 0),
                    'cartera' => $this->construirKpiComparativo(0, 0),
                    'en_mora' => $this->construirKpiComparativo(0, 0),
                    'meta_lograda' => $this->construirKpiComparativo(0.0, 0.0),
                ],
                'evolucion_mensual' => $this->construirEvolucionComparativaVacia($semBase, $semComp),
                'por_concepto' => $this->construirConceptosComparativosVacio(),
            ];
        }

        $todosGruposComp = Grupo::query()
            ->where('docente_id', $docenteId)
            ->get()
            ->keyBy('id');

        $tarifas = TarifaCobro::query()->where('docente_id', $docenteId)->get()->keyBy('id');
        $cobros = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->with(['tarifa'])
            ->get();
        $pagos = PagoCobro::query()
            ->where('docente_id', $docenteId)
            ->with(['tarifa', 'cobroEstudiante.tarifa'])
            ->get()
            ->filter(static fn (PagoCobro $p): bool => ($p->estado ?? PagoCobro::ESTADO_APROBADO) === PagoCobro::ESTADO_APROBADO)
            ->values();

        $financiar = $this->cobrosService->obtenerMapaFinanciarAMeses($docenteId);
        $excluidos = $this->cobrosService->obtenerIdsCobrosExcluidosPorPlanDependiente($cobros, $financiar);
        $cobrosActivos = $cobros->reject(static fn (CobroEstudiante $c): bool => isset($excluidos[(int) $c->id]))->values();

        if ($grupoIdValido !== null) {
            $cobrosActivos = $cobrosActivos->filter(
                fn (CobroEstudiante $c): bool => $this->resolverGrupoIdCobro($c, $tarifas) === $grupoIdValido
            )->values();
            $pagos = $pagos->filter(
                fn (PagoCobro $p): bool => $this->resolverGrupoIdPago($p, $tarifas) === $grupoIdValido
            )->values();
        }

        $basePid = isset($semBase['periodo_id']) ? (int) $semBase['periodo_id'] : null;
        $compPid = isset($semComp['periodo_id']) ? (int) $semComp['periodo_id'] : null;
        $baseEsCicloCompleto = $basePid !== null
            && $baseInicio === (string) $semBase['fecha_inicio']
            && $baseFin === (string) $semBase['fecha_fin'];
        $compEsCicloCompleto = $compPid !== null
            && $compInicio === (string) $semComp['fecha_inicio']
            && $compFin === (string) $semComp['fecha_fin'];

        if ($basePid !== null) {
            $pagosBasePool = $pagos->filter(fn (PagoCobro $p): bool => $this->perteneceAPeriodo(
                $this->resolverPeriodoIdDePago($p, $tarifas, $todosGruposComp),
                $basePid,
                $p->fecha_pago?->toDateString(),
                (string) $semBase['fecha_inicio'],
                (string) $semBase['fecha_fin'],
            ))->values();
            $cobrosBasePool = $cobrosActivos->filter(fn (CobroEstudiante $c): bool => $this->perteneceAPeriodo(
                $this->resolverPeriodoIdDeCobro($c, $tarifas, $todosGruposComp),
                $basePid,
                $this->resolverFechaCobro($c),
                (string) $semBase['fecha_inicio'],
                (string) $semBase['fecha_fin'],
            ))->values();
            $pagosBase = $baseEsCicloCompleto ? $pagosBasePool : $this->filtrarPagosEnRango($pagosBasePool, $baseInicio, $baseFin);
            $cobrosBase = $baseEsCicloCompleto ? $cobrosBasePool : $this->filtrarCobrosEnRango($cobrosBasePool, $baseInicio, $baseFin);
        } else {
            $pagosBase = $this->filtrarPagosEnRango($pagos, $baseInicio, $baseFin);
            $cobrosBase = $this->filtrarCobrosEnRango($cobrosActivos, $baseInicio, $baseFin);
        }

        if ($compPid !== null) {
            $pagosCompPool = $pagos->filter(fn (PagoCobro $p): bool => $this->perteneceAPeriodo(
                $this->resolverPeriodoIdDePago($p, $tarifas, $todosGruposComp),
                $compPid,
                $p->fecha_pago?->toDateString(),
                (string) $semComp['fecha_inicio'],
                (string) $semComp['fecha_fin'],
            ))->values();
            $cobrosCompPool = $cobrosActivos->filter(fn (CobroEstudiante $c): bool => $this->perteneceAPeriodo(
                $this->resolverPeriodoIdDeCobro($c, $tarifas, $todosGruposComp),
                $compPid,
                $this->resolverFechaCobro($c),
                (string) $semComp['fecha_inicio'],
                (string) $semComp['fecha_fin'],
            ))->values();
            $pagosComp = $compEsCicloCompleto ? $pagosCompPool : $this->filtrarPagosEnRango($pagosCompPool, $compInicio, $compFin);
            $cobrosComp = $compEsCicloCompleto ? $cobrosCompPool : $this->filtrarCobrosEnRango($cobrosCompPool, $compInicio, $compFin);
        } else {
            $pagosComp = $this->filtrarPagosEnRango($pagos, $compInicio, $compFin);
            $cobrosComp = $this->filtrarCobrosEnRango($cobrosActivos, $compInicio, $compFin);
        }

        $recaudadoBase = (int) $pagosBase->sum('monto');
        $recaudadoComp = (int) $pagosComp->sum('monto');
        $esperadoBase = (int) $cobrosBase->sum('valor_neto');
        $esperadoComp = (int) $cobrosComp->sum('valor_neto');

        $moraBase = $cobrosBase->filter(fn (CobroEstudiante $c): bool => $this->estaCobroEnMora($c, $hoyStr));
        $moraComp = $cobrosComp->filter(fn (CobroEstudiante $c): bool => $this->estaCobroEnMora($c, $hoyStr));

        $carteraBase = (int) $moraBase->sum('saldo');
        $carteraComp = (int) $moraComp->sum('saldo');
        $enMoraBase = $moraBase->pluck('estudiante_id')->unique()->count();
        $enMoraComp = $moraComp->pluck('estudiante_id')->unique()->count();

        $metaLogradaBase = $esperadoBase > 0 ? round(($recaudadoBase / $esperadoBase) * 100, 1) : 0.0;
        $metaLogradaComp = $esperadoComp > 0 ? round(($recaudadoComp / $esperadoComp) * 100, 1) : 0.0;

        // Evolución mensual alineada (posición 1..N según duración de los ciclos comparados)
        $evolucionMensual = [];
        $mesesBase = $semBase['meses'] ?? [];
        $mesesComp = $semComp['meses'] ?? [];
        $totalMesesComp = ($basePid === null && $compPid === null)
            ? 6
            : max(count($mesesBase), count($mesesComp), 1);

        for ($i = 0; $i < $totalMesesComp; $i++) {
            $mBase = $mesesBase[$i] ?? null;
            $mComp = $mesesComp[$i] ?? null;

            $recMesBase = $mBase !== null
                ? (int) $this->filtrarPagosEnRango($pagosBase, (string) $mBase['inicio'], (string) $mBase['fin'])->sum('monto')
                : 0;
            $recMesComp = $mComp !== null
                ? (int) $this->filtrarPagosEnRango($pagosComp, (string) $mComp['inicio'], (string) $mComp['fin'])->sum('monto')
                : 0;

            $abrevBase = (string) ($mBase['abrev'] ?? 'M'.($i + 1));
            $abrevComp = (string) ($mComp['abrev'] ?? 'M'.($i + 1));

            $evolucionMensual[] = [
                'posicion' => $i + 1,
                'etiqueta_base' => $abrevBase,
                'etiqueta_comp' => $abrevComp,
                'etiqueta' => $abrevBase === $abrevComp ? $abrevBase : "{$abrevBase} / {$abrevComp}",
                'clave_base' => (string) ($mBase['clave'] ?? ''),
                'clave_comp' => (string) ($mComp['clave'] ?? ''),
                'base_recaudado' => $recMesBase,
                'comp_recaudado' => $recMesComp,
            ];
        }

        // Comparativo por concepto
        $porConcepto = [];
        $totalBaseConceptos = 0;
        $totalCompConceptos = 0;
        $totalEspBaseConceptos = 0;
        $totalEspCompConceptos = 0;

        foreach (self::CONCEPTOS_CATALOGO as $tipo => $meta) {
            $recB = (int) $pagosBase->filter(
                fn (PagoCobro $p): bool => $this->mapearConceptoBucket($p->tarifa?->tipo ?? $tarifas->get($p->tarifa_cobro_id)?->tipo) === $tipo
            )->sum('monto');
            $recC = (int) $pagosComp->filter(
                fn (PagoCobro $p): bool => $this->mapearConceptoBucket($p->tarifa?->tipo ?? $tarifas->get($p->tarifa_cobro_id)?->tipo) === $tipo
            )->sum('monto');

            $espB = (int) $cobrosBase->filter(
                fn (CobroEstudiante $c): bool => $this->mapearConceptoBucket($c->tarifa?->tipo ?? $tarifas->get($c->tarifa_cobro_id)?->tipo) === $tipo
            )->sum('valor_neto');
            $espC = (int) $cobrosComp->filter(
                fn (CobroEstudiante $c): bool => $this->mapearConceptoBucket($c->tarifa?->tipo ?? $tarifas->get($c->tarifa_cobro_id)?->tipo) === $tipo
            )->sum('valor_neto');

            $var = $this->calcularVariacion($recB, $recC);

            $porConcepto[] = [
                'tipo' => $tipo,
                'etiqueta' => $meta['etiqueta'],
                'base' => $recB,
                'comparativo' => $recC,
                'variacion_pct' => $var['porcentaje'],
                'meta_base_pct' => $espB > 0 ? round(($recB / $espB) * 100, 1) : 0.0,
                'meta_comp_pct' => $espC > 0 ? round(($recC / $espC) * 100, 1) : 0.0,
                'es_total' => false,
            ];

            $totalBaseConceptos += $recB;
            $totalCompConceptos += $recC;
            $totalEspBaseConceptos += $espB;
            $totalEspCompConceptos += $espC;
        }

        $varTotal = $this->calcularVariacion($totalBaseConceptos, $totalCompConceptos);
        $porConcepto[] = [
            'tipo' => 'total',
            'etiqueta' => 'Total General',
            'base' => $totalBaseConceptos,
            'comparativo' => $totalCompConceptos,
            'variacion_pct' => $varTotal['porcentaje'],
            'meta_base_pct' => $totalEspBaseConceptos > 0 ? round(($totalBaseConceptos / $totalEspBaseConceptos) * 100, 1) : 0.0,
            'meta_comp_pct' => $totalEspCompConceptos > 0 ? round(($totalCompConceptos / $totalEspCompConceptos) * 100, 1) : 0.0,
            'es_total' => true,
        ];

        return [
            'base' => array_merge($baseMeta, ['esperado' => $esperadoBase]),
            'comparativo' => array_merge($compMeta, ['esperado' => $esperadoComp]),
            'grupo_id' => $grupoIdValido,
            'kpis' => [
                'recaudado' => $this->construirKpiComparativo($recaudadoBase, $recaudadoComp),
                'cartera' => $this->construirKpiComparativo($carteraBase, $carteraComp),
                'en_mora' => $this->construirKpiComparativo($enMoraBase, $enMoraComp),
                'meta_lograda' => $this->construirKpiComparativo($metaLogradaBase, $metaLogradaComp),
            ],
            'evolucion_mensual' => $evolucionMensual,
            'por_concepto' => $porConcepto,
        ];
    }

    /**
     * Construye el dataset filtrado para generación de informes PDF / Excel.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function construirDatosInforme(Docente $docente, array $filtros): array
    {
        $docenteId = (int) $docente->id;
        $hoy = Carbon::now(self::ZONA_HORARIA)->startOfDay();
        $hoyStr = $hoy->toDateString();

        $semestre = $this->resolverSemestre($docente, $filtros['semestre_clave'] ?? null);
        [$fechaInicio, $fechaFin] = $this->normalizarRango(
            (string) ($filtros['fecha_inicio'] ?? $semestre['fecha_inicio']),
            (string) ($filtros['fecha_fin'] ?? $semestre['fecha_fin']),
        );

        $grupos = Grupo::query()
            ->where('docente_id', $docenteId)
            ->with('materia')
            ->withCount('estudiantes')
            ->get()
            ->keyBy('id');

        $grupoIdRaw = isset($filtros['grupo_id']) && $filtros['grupo_id'] !== '' ? (int) $filtros['grupo_id'] : null;
        $grupoId = ($grupoIdRaw !== null && $grupos->has($grupoIdRaw)) ? $grupoIdRaw : null;
        $grupoNombre = $grupoId !== null ? $this->formatearNombreGrupo($grupos->get($grupoId)) : 'Todos los grupos';

        $conceptoFiltro = trim((string) ($filtros['concepto_filtro'] ?? 'todos'));
        if ($conceptoFiltro === '' || ($conceptoFiltro !== 'todos' && ! in_array($conceptoFiltro, TarifaCobro::TIPOS, true))) {
            $conceptoFiltro = 'todos';
        }

        $opciones = [
            'incluir_resumen' => (bool) ($filtros['incluir_resumen'] ?? true),
            'incluir_recaudos' => (bool) ($filtros['incluir_recaudos'] ?? true),
            'incluir_cartera' => (bool) ($filtros['incluir_cartera'] ?? true),
            'incluir_arqueo' => (bool) ($filtros['incluir_arqueo'] ?? true),
            'incluir_auditoria' => (bool) ($filtros['incluir_auditoria'] ?? true),
            'incluir_resumen_ia' => (bool) ($filtros['incluir_resumen_ia'] ?? false),
        ];

        $tarifas = CobrosService::tablasDisponibles()
            ? TarifaCobro::query()->where('docente_id', $docenteId)->get()->keyBy('id')
            : collect();

        $cobrosActivos = collect();
        $pagosFiltrados = collect();

        if (CobrosService::tablasDisponibles()) {
            $soportaProgramaInf = Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible();
            $cobrosInfWith = ['estudiante.user', 'tarifa', 'grupo.materia'];
            if ($soportaProgramaInf) {
                $cobrosInfWith[] = 'grupo.programa:id,nombre';
            }

            $cobros = CobroEstudiante::query()
                ->where('docente_id', $docenteId)
                ->with($cobrosInfWith)
                ->get();

            $pagos = PagoCobro::query()
                ->where('docente_id', $docenteId)
                ->with(['tarifa', 'cobroEstudiante.grupo.materia', 'estudiante.user'])
                ->get()
                ->filter(static fn (PagoCobro $p): bool => ($p->estado ?? PagoCobro::ESTADO_APROBADO) === PagoCobro::ESTADO_APROBADO)
                ->values();

            $financiar = $this->cobrosService->obtenerMapaFinanciarAMeses($docenteId);
            $excluidos = $this->cobrosService->obtenerIdsCobrosExcluidosPorPlanDependiente($cobros, $financiar);

            $cobrosActivos = $cobros
                ->reject(static fn (CobroEstudiante $c): bool => isset($excluidos[(int) $c->id]))
                ->values();

            $periodoIdInforme = isset($semestre['periodo_id']) ? (int) $semestre['periodo_id'] : null;
            $esRangoCicloCompleto = $periodoIdInforme !== null
                && $fechaInicio === (string) $semestre['fecha_inicio']
                && $fechaFin === (string) $semestre['fecha_fin'];

            if ($periodoIdInforme !== null) {
                $grupos = Grupo::columnaPeriodoDisponible()
                    ? $grupos->filter(static fn (Grupo $g): bool => (int) ($g->periodo_id ?? 0) === $periodoIdInforme)
                    : $grupos;

                $todosGruposRef = Grupo::query()->where('docente_id', $docenteId)->get()->keyBy('id');

                $cobrosActivos = $cobrosActivos->filter(fn (CobroEstudiante $c): bool => $this->perteneceAPeriodo(
                    $this->resolverPeriodoIdDeCobro($c, $tarifas, $todosGruposRef),
                    $periodoIdInforme,
                    $this->resolverFechaCobro($c),
                    (string) $semestre['fecha_inicio'],
                    (string) $semestre['fecha_fin'],
                ))->values();

                $pagos = $pagos->filter(fn (PagoCobro $p): bool => $this->perteneceAPeriodo(
                    $this->resolverPeriodoIdDePago($p, $tarifas, $todosGruposRef),
                    $periodoIdInforme,
                    $p->fecha_pago?->toDateString(),
                    (string) $semestre['fecha_inicio'],
                    (string) $semestre['fecha_fin'],
                ))->values();
            }

            if ($grupoId !== null) {
                $cobrosActivos = $cobrosActivos->filter(
                    fn (CobroEstudiante $c): bool => $this->resolverGrupoIdCobro($c, $tarifas) === $grupoId
                )->values();
                $pagos = $pagos->filter(
                    fn (PagoCobro $p): bool => $this->resolverGrupoIdPago($p, $tarifas) === $grupoId
                )->values();
            }

            if ($conceptoFiltro !== 'todos') {
                $cobrosActivos = $cobrosActivos->filter(
                    static fn (CobroEstudiante $c): bool => (string) ($c->tarifa?->tipo ?? $tarifas->get($c->tarifa_cobro_id)?->tipo ?? '') === $conceptoFiltro
                )->values();
                $pagos = $pagos->filter(
                    static fn (PagoCobro $p): bool => (string) ($p->tarifa?->tipo ?? $tarifas->get($p->tarifa_cobro_id)?->tipo ?? '') === $conceptoFiltro
                )->values();
            }

            if ($esRangoCicloCompleto) {
                $pagosFiltrados = $pagos->values();
            } else {
                $cobrosActivos = $this->filtrarCobrosEnRango($cobrosActivos, $fechaInicio, $fechaFin);
                $pagosFiltrados = $this->filtrarPagosEnRango($pagos, $fechaInicio, $fechaFin);
            }
        }

        $cobrosEnMora = $cobrosActivos->filter(
            fn (CobroEstudiante $c): bool => $this->estaCobroEnMora($c, $hoyStr)
        )->values();

        $totalRecaudado = (int) $pagosFiltrados->sum('monto');
        $totalEsperado = (int) $cobrosActivos->sum('valor_neto');
        $totalMora = (int) $cobrosEnMora->sum('saldo');
        $cobrosPorVencerFiltrados = $cobrosActivos->filter(function (CobroEstudiante $c) use ($hoyStr): bool {
            if ((int) $c->saldo <= 0 || $c->estado === CobroEstudiante::ESTADO_EN_MORA) {
                return false;
            }
            $fecha = $this->resolverFechaCobro($c);

            return $fecha !== null && $fecha >= $hoyStr;
        });
        $totalPorVencer = (int) $cobrosPorVencerFiltrados->sum('saldo');
        $cuotasPorVencerCount = $cobrosPorVencerFiltrados->count();
        $estudiantesSaldoPendienteCount = $cobrosActivos
            ->filter(static fn (CobroEstudiante $c): bool => (int) $c->saldo > 0)
            ->pluck('estudiante_id')
            ->unique()
            ->count();

        $arqueo = $this->construirArqueoMedios($pagosFiltrados);
        $porConcepto = $this->construirDistribucionConcepto($pagosFiltrados, $tarifas);
        $auditoria = $this->construirAuditoria($pagosFiltrados);
        $moraAntiguedad = $this->construirMoraAntiguedad($cobrosEnMora, $hoy, $grupos);
        $gruposResumen = $this->construirResumenGrupos($grupos, $pagosFiltrados, $cobrosActivos, $cobrosEnMora, $tarifas);

        $recaudosDetalle = $pagosFiltrados
            ->sortByDesc(static fn (PagoCobro $p): string => (string) ($p->fecha_pago?->toDateString() ?? '').'#'.str_pad((string) $p->id, 10, '0', STR_PAD_LEFT))
            ->values()
            ->map(function (PagoCobro $pago) use ($grupos, $tarifas): array {
                $estId = (int) $pago->estudiante_id;
                $estNombre = trim((string) ($pago->estudiante?->user?->name ?? 'Estudiante'));
                $grupoIdPago = $this->resolverGrupoIdPago($pago, $tarifas);
                $grupoNombrePago = ($grupoIdPago !== null && $grupos->has($grupoIdPago))
                    ? $this->formatearNombreGrupo($grupos->get($grupoIdPago))
                    : 'Sin grupo';
                $soportaBeca = CobrosService::columnasBecaEnPagosDisponibles();

                return [
                    'id' => (int) $pago->id,
                    'numero_recibo' => (string) $pago->numero_recibo,
                    'fecha_pago' => $pago->fecha_pago?->toDateString() ?? '',
                    'estudiante_id' => $estId,
                    'estudiante_nombre' => $estNombre,
                    'estudiante_codigo' => 'EST-'.str_pad((string) $estId, 4, '0', STR_PAD_LEFT),
                    'grupo_nombre' => $grupoNombrePago,
                    'concepto' => (string) ($pago->cobroEstudiante?->etiqueta_concepto ?? $pago->tarifa?->nombre ?? 'Concepto'),
                    'tipo_tarifa' => (string) ($pago->tarifa?->tipo ?? $tarifas->get($pago->tarifa_cobro_id)?->tipo ?? TarifaCobro::TIPO_OTRO),
                    'tipo_pago' => (string) $pago->tipo_pago,
                    'metodo_pago' => (string) $pago->metodo_pago,
                    'metodo_etiqueta' => CobrosPresentacion::etiquetaMetodoPago((string) $pago->metodo_pago),
                    'referencia' => $pago->referencia,
                    'descuento_aplicado_monto' => (int) ($pago->descuento_aplicado_monto ?? 0),
                    'beca_aplicada_monto' => $soportaBeca ? (int) ($pago->getAttribute('beca_aplicada_monto') ?? 0) : 0,
                    'monto' => (int) $pago->monto,
                ];
            })
            ->all();

        $kpis = [
            'recaudado' => $totalRecaudado,
            'esperado' => $totalEsperado,
            'porcentaje_meta' => $totalEsperado > 0 ? round(($totalRecaudado / $totalEsperado) * 100, 1) : 0.0,
            'por_vencer' => $totalPorVencer,
            'cuotas_por_vencer_count' => $cuotasPorVencerCount,
            'cartera_mora' => $totalMora,
            'estudiantes_en_mora_count' => $cobrosEnMora->pluck('estudiante_id')->unique()->count(),
            'estudiantes_saldo_pendiente_count' => $estudiantesSaldoPendienteCount,
            'pagos_count' => $pagosFiltrados->count(),
            'cuotas_mora_count' => $cobrosEnMora->count(),
        ];

        $datos = [
            'generado_at' => Carbon::now(self::ZONA_HORARIA)->format('d/m/Y H:i'),
            'docente_nombre' => trim((string) ($docente->user?->name ?? 'Docente')),
            'semestre' => $semestre,
            'filtros' => [
                'semestre_clave' => (string) $semestre['clave'],
                'fecha_inicio' => $fechaInicio,
                'fecha_fin' => $fechaFin,
                'grupo_id' => $grupoId,
                'grupo_nombre' => $grupoNombre,
                'concepto_filtro' => $conceptoFiltro,
                'concepto_etiqueta' => $conceptoFiltro === 'todos'
                    ? 'Todos los conceptos'
                    : CobrosPresentacion::etiquetaTipoTarifa($conceptoFiltro),
            ],
            'opciones' => $opciones,
            'kpis' => $kpis,
            'recaudos' => $recaudosDetalle,
            'cartera' => $moraAntiguedad['items'],
            'mora_conteos' => $moraAntiguedad['conteos'],
            'arqueo' => $arqueo,
            'por_concepto' => $porConcepto,
            'grupos' => $gruposResumen,
            'auditoria' => $auditoria,
            'resumen_ia_texto' => null,
            'resumen_ia_usando_ia' => false,
            'resumen_ia_modelo' => null,
        ];

        if ($opciones['incluir_resumen_ia']) {
            $resumenIa = $this->generarResumenEjecutivoIa($docente, $datos);
            $datos['resumen_ia_texto'] = $resumenIa['texto'];
            $datos['resumen_ia_usando_ia'] = $resumenIa['usando_ia'];
            $datos['resumen_ia_modelo'] = $resumenIa['modelo'];
        }

        return $datos;
    }

    /**
     * Genera un resumen ejecutivo en español enviando ÚNICAMENTE datos agregados
     * y anonimizados (nunca nombres de estudiantes, correos ni PII).
     *
     * @param  array<string, mixed>  $datosAnalitica
     * @return array{texto: string, usando_ia: bool, modelo: string|null}
     */
    public function generarResumenEjecutivoIa(Docente $docente, array $datosAnalitica): array
    {
        $metricasAnon = $this->extraerMetricasAnonimizadas($datosAnalitica);
        $enrutador = app()->bound(EnrutadorProveedorIaService::class)
            ? app(EnrutadorProveedorIaService::class)
            : null;

        $esMock = $enrutador !== null && $this->esObjetoMock($enrutador);
        $puedeUsarIa = $enrutador !== null
            && ($esMock || (! app()->runningUnitTests() && (bool) config('ia.habilitado', false)));

        if ($puedeUsarIa) {
            try {
                $solicitud = new SolicitudIa(
                    mensajes: [
                        new MensajeIa(
                            rol: MensajeIa::ROL_SYSTEM,
                            contenido: 'Eres un analista financiero académico. Redacta un resumen ejecutivo claro, conciso y profesional en español (máximo 260 palabras) usando exclusivamente las métricas agregadas entregadas. No inventes cifras ni menciones personas específicas. Incluye: 1) Estado de recaudo vs meta, 2) Alertas de cartera y mora por antigüedad, 3) Comportamiento de grupos y medios de pago, y 4) Tres recomendaciones concretas y accionables.',
                        ),
                        new MensajeIa(
                            rol: 'user',
                            contenido: 'Analiza estas métricas financieras agregadas (en COP) y redacta el resumen ejecutivo:\n'
                                .json_encode($metricasAnon, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                        ),
                    ],
                    modelo: '',
                    tipoOperacion: IaConsumo::OPERACION_CHAT_SIMPLE,
                    temperatura: 0.3,
                    maxTokens: 700,
                    metadatos: [
                        'origen' => 'analisis_cobros_resumen',
                        'docente_id' => (int) $docente->id,
                    ],
                );

                $respuesta = $enrutador->enviar($solicitud);
                $texto = trim((string) ($respuesta->contenido ?? ''));

                if ($texto !== '') {
                    return [
                        'texto' => $texto,
                        'usando_ia' => true,
                        'modelo' => $respuesta->modelo !== '' ? $respuesta->modelo : null,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('No se pudo generar el resumen ejecutivo con IA; se usa resumen determinístico.', [
                    'docente_id' => (int) $docente->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'texto' => $this->construirResumenEjecutivoDeterministico($metricasAnon),
            'usando_ia' => false,
            'modelo' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function construirSemestrePorClave(int $anio, int $semestre): array
    {
        $mesInicio = $semestre === 1 ? 1 : 7;
        $mesFin = $semestre === 1 ? 6 : 12;

        $fechaInicio = Carbon::create($anio, $mesInicio, 1, 0, 0, 0, self::ZONA_HORARIA)->toDateString();
        $fechaFin = Carbon::create($anio, $mesFin, 1, 0, 0, 0, self::ZONA_HORARIA)->endOfMonth()->toDateString();

        $meses = [];

        for ($m = $mesInicio; $m <= $mesFin; $m++) {
            $inicioMes = Carbon::create($anio, $m, 1, 0, 0, 0, self::ZONA_HORARIA);
            $meta = self::MESES_ES[$m];
            $meses[] = [
                'num' => $m,
                'clave' => sprintf('%04d-%02d', $anio, $m),
                'abrev' => $meta['abrev'],
                'nombre' => $meta['nombre'],
                'inicio' => $inicioMes->toDateString(),
                'fin' => $inicioMes->copy()->endOfMonth()->toDateString(),
            ];
        }

        $rangoEtiqueta = $semestre === 1 ? "Ene - Jun {$anio}" : "Jul - Dic {$anio}";

        return [
            'clave' => "{$anio}-{$semestre}",
            'anio' => $anio,
            'semestre' => $semestre,
            'etiqueta' => "Semestre {$semestre} - {$anio}",
            'rango_etiqueta' => $rangoEtiqueta,
            'fecha_inicio' => $fechaInicio,
            'fecha_fin' => $fechaFin,
            'meses' => $meses,
        ];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function desplazarSemestre(int $anio, int $semestre, int $delta): array
    {
        $total = ($anio * 2) + ($semestre - 1) + $delta;
        $nuevoAnio = intdiv($total, 2);
        $nuevoSem = ($total % 2) + 1;

        return [$nuevoAnio, $nuevoSem];
    }

    private function registrarFechaEnSemestres(mixed $fecha, callable $registrar): void
    {
        if ($fecha === null) {
            return;
        }

        try {
            $carbon = $fecha instanceof Carbon
                ? $fecha->copy()->timezone(self::ZONA_HORARIA)
                : Carbon::parse((string) $fecha, self::ZONA_HORARIA);
            $registrar((int) $carbon->year, $carbon->month <= 6 ? 1 : 2);
        } catch (\Throwable) {
            // Ignorar fechas con formato inválido
        }
    }

    /**
     * @param  array<string, mixed>  $semestre
     * @return array<string, mixed>|null
     */
    private function buscarMesEnSemestre(array $semestre, ?string $mesClave): ?array
    {
        if (! is_string($mesClave) || trim($mesClave) === '') {
            return null;
        }

        $claveLimpia = trim($mesClave);

        foreach (($semestre['meses'] ?? []) as $mes) {
            if (($mes['clave'] ?? '') === $claveLimpia) {
                return $mes;
            }
        }

        return null;
    }

    /**
     * @return array<int, array{num: int, etiqueta: string, inicio: string, fin: string}>
     */
    private function calcularSemanasMes(string $mesClave): array
    {
        $inicioMes = Carbon::createFromFormat('Y-m-d', $mesClave.'-01', self::ZONA_HORARIA);
        $dias = $inicioMes->daysInMonth;
        $rangos = [
            1 => [1, 7],
            2 => [8, 14],
            3 => [15, 21],
            4 => [22, 28],
        ];

        if ($dias > 28) {
            $rangos[5] = [29, $dias];
        }

        $semanas = [];

        foreach ($rangos as $num => [$dInicio, $dFin]) {
            $semanas[] = [
                'num' => $num,
                'etiqueta' => "Sem {$num}",
                'inicio' => sprintf('%s-%02d', $mesClave, $dInicio),
                'fin' => sprintf('%s-%02d', $mesClave, min($dFin, $dias)),
            ];
        }

        return $semanas;
    }

    /**
     * @param  Collection<int, PagoCobro>  $pagos
     * @return Collection<int, PagoCobro>
     */
    private function filtrarPagosEnRango(Collection $pagos, string $inicio, string $fin): Collection
    {
        return $pagos->filter(static function (PagoCobro $pago) use ($inicio, $fin): bool {
            $fecha = $pago->fecha_pago?->toDateString();

            return $fecha !== null && $fecha >= $inicio && $fecha <= $fin;
        })->values();
    }

    /**
     * @param  Collection<int, CobroEstudiante>  $cobros
     * @return Collection<int, CobroEstudiante>
     */
    private function filtrarCobrosEnRango(Collection $cobros, string $inicio, string $fin): Collection
    {
        return $cobros->filter(function (CobroEstudiante $cobro) use ($inicio, $fin): bool {
            $fecha = $this->resolverFechaCobro($cobro);

            return $fecha !== null && $fecha >= $inicio && $fecha <= $fin;
        })->values();
    }

    private function resolverFechaCobro(CobroEstudiante $cobro): ?string
    {
        if ($cobro->fecha_vencimiento !== null) {
            return $cobro->fecha_vencimiento->toDateString();
        }

        return $cobro->created_at?->copy()->timezone(self::ZONA_HORARIA)->toDateString();
    }

    private function estaCobroEnMora(CobroEstudiante $cobro, string $hoyStr): bool
    {
        if ((int) $cobro->saldo <= 0) {
            return false;
        }

        if ($cobro->estado === CobroEstudiante::ESTADO_EN_MORA) {
            return true;
        }

        if ($cobro->estado === CobroEstudiante::ESTADO_EN_ESPERA) {
            return false;
        }

        $fechaVenc = $cobro->fecha_vencimiento?->toDateString();

        return $fechaVenc !== null && $fechaVenc < $hoyStr;
    }

    /**
     * @return array{porcentaje: float, tendencia: string, delta: int|float}
     */
    private function calcularVariacion(int|float $actual, int|float $anterior): array
    {
        $delta = $actual - $anterior;

        if ((float) $anterior === 0.0) {
            if ((float) $actual === 0.0) {
                return ['porcentaje' => 0.0, 'tendencia' => 'igual', 'delta' => 0];
            }

            return [
                'porcentaje' => $actual > 0 ? 100.0 : -100.0,
                'tendencia' => $actual > 0 ? 'alza' : 'baja',
                'delta' => $delta,
            ];
        }

        $pct = round((($actual - $anterior) / abs($anterior)) * 100, 1);

        return [
            'porcentaje' => $pct,
            'tendencia' => $pct > 0 ? 'alza' : ($pct < 0 ? 'baja' : 'igual'),
            'delta' => $delta,
        ];
    }

    /**
     * @return array{base: int|float, comparativo: int|float, variacion_pct: float, delta: int|float, tendencia: string}
     */
    private function construirKpiComparativo(int|float $base, int|float $comparativo): array
    {
        $var = $this->calcularVariacion($base, $comparativo);

        return [
            'base' => $base,
            'comparativo' => $comparativo,
            'variacion_pct' => $var['porcentaje'],
            'delta' => $var['delta'],
            'tendencia' => $var['tendencia'],
        ];
    }

    /**
     * @param  Collection<int, PagoCobro>  $pagosActivos
     * @param  Collection<int, PagoCobro>  $pagosPrevios
     * @param  array<string, mixed>  $semestreActual
     * @param  array<int, array{num: int, etiqueta: string, inicio: string, fin: string}>  $semanasDelMes
     * @return array{actual: array<int, int>, anterior: array<int, int>, diferencia: array<int, int>}
     */
    private function construirSparkline(
        Collection $pagosActivos,
        Collection $pagosPrevios,
        string $modoVentana,
        string $ventanaInicio,
        string $ventanaFin,
        string $prevInicio,
        string $prevFin,
        array $semestreActual,
        array $semanasDelMes,
        bool $agruparExtremos = false,
    ): array {
        if ($modoVentana === 'semestre') {
            $actual = [];
            $anterior = [];
            $meses = array_values((array) ($semestreActual['meses'] ?? []));
            $cantidad = max(1, count($meses));
            $prevCursor = Carbon::parse($prevInicio, self::ZONA_HORARIA);

            $sumasPorMes = [];
            if ($agruparExtremos && $meses !== []) {
                $primerClave = (string) $meses[0]['clave'];
                $ultimaClave = (string) $meses[count($meses) - 1]['clave'];
                foreach ($pagosActivos as $pago) {
                    $fecha = $pago->fecha_pago?->toDateString();
                    $clave = $this->asignarFechaAMesClave($fecha, $primerClave, $ultimaClave, $meses);
                    $sumasPorMes[$clave] = ($sumasPorMes[$clave] ?? 0) + (int) $pago->monto;
                }
            }

            for ($i = 0; $i < $cantidad; $i++) {
                $mes = $meses[$i] ?? null;
                if ($mes === null) {
                    $a = 0;
                } elseif ($agruparExtremos) {
                    $a = (int) ($sumasPorMes[(string) $mes['clave']] ?? 0);
                } else {
                    $a = (int) $this->filtrarPagosEnRango($pagosActivos, (string) $mes['inicio'], (string) $mes['fin'])->sum('monto');
                }
                $pIni = $prevCursor->copy()->addMonthsNoOverflow($i)->startOfMonth()->toDateString();
                $pFin = $prevCursor->copy()->addMonthsNoOverflow($i)->endOfMonth()->toDateString();
                $p = (int) $this->filtrarPagosEnRango($pagosPrevios, $pIni, $pFin)->sum('monto');
                $actual[] = $a;
                $anterior[] = $p;
            }
        } elseif ($modoVentana === 'mes' && $semanasDelMes !== []) {
            $actual = [];
            $anterior = [];
            $prevBase = Carbon::parse($prevInicio, self::ZONA_HORARIA);
            $prevEnd = Carbon::parse($prevFin, self::ZONA_HORARIA);

            foreach ($semanasDelMes as $idx => $sem) {
                $actual[] = (int) $this->filtrarPagosEnRango($pagosActivos, $sem['inicio'], $sem['fin'])->sum('monto');
                $pIni = $prevBase->copy()->addDays($idx * 7);
                $pFin = $pIni->copy()->addDays(6);
                if ($pIni->gt($prevEnd)) {
                    $anterior[] = 0;
                } else {
                    if ($pFin->gt($prevEnd)) {
                        $pFin = $prevEnd->copy();
                    }
                    $anterior[] = (int) $this->filtrarPagosEnRango($pagosPrevios, $pIni->toDateString(), $pFin->toDateString())->sum('monto');
                }
            }
        } else {
            // Segmentos diarios para vista semanal
            $actual = [];
            $anterior = [];
            $actStart = Carbon::parse($ventanaInicio, self::ZONA_HORARIA);
            $actEnd = Carbon::parse($ventanaFin, self::ZONA_HORARIA);
            $prevStart = Carbon::parse($prevInicio, self::ZONA_HORARIA);
            $dias = max(1, (int) $actStart->diffInDays($actEnd) + 1);

            for ($i = 0; $i < $dias; $i++) {
                $dAct = $actStart->copy()->addDays($i)->toDateString();
                $dPrev = $prevStart->copy()->addDays($i)->toDateString();
                $actual[] = (int) $this->filtrarPagosEnRango($pagosActivos, $dAct, $dAct)->sum('monto');
                $anterior[] = (int) $this->filtrarPagosEnRango($pagosPrevios, $dPrev, $dPrev)->sum('monto');
            }
        }

        $diferencia = [];
        foreach ($actual as $i => $val) {
            $diferencia[] = $val - ($anterior[$i] ?? 0);
        }

        return [
            'actual' => $actual,
            'anterior' => $anterior,
            'diferencia' => $diferencia,
        ];
    }

    /**
     * @param  Collection<int, PagoCobro>  $pagosVentana
     * @return array<int, array<string, mixed>>
     */
    private function construirArqueoMedios(Collection $pagosVentana): array
    {
        $totalGeneral = (int) $pagosVentana->sum('monto');
        $agrupado = [];

        foreach (PagoCobro::METODOS_PAGO as $metodo) {
            $agrupado[$metodo] = [
                'metodo' => $metodo,
                'etiqueta' => CobrosPresentacion::etiquetaMetodoPago($metodo),
                'total' => 0,
                'cantidad' => 0,
                'porcentaje' => 0.0,
                'color' => self::COLORES_MEDIOS[$metodo] ?? '#64748B',
            ];
        }

        foreach ($pagosVentana as $pago) {
            $metodo = (string) ($pago->metodo_pago ?? '');
            if (! isset($agrupado[$metodo])) {
                $agrupado[$metodo] = [
                    'metodo' => $metodo !== '' ? $metodo : 'otro',
                    'etiqueta' => CobrosPresentacion::etiquetaMetodoPago($metodo),
                    'total' => 0,
                    'cantidad' => 0,
                    'porcentaje' => 0.0,
                    'color' => '#64748B',
                ];
            }

            $agrupado[$metodo]['total'] += (int) $pago->monto;
            $agrupado[$metodo]['cantidad']++;
        }

        $lista = array_values(array_filter(
            $agrupado,
            static fn (array $item): bool => $item['total'] > 0 || $item['cantidad'] > 0
        ));

        // Si no hay pagos, devolver los 4 métodos base con valor 0 para evitar tarjetas vacías
        if ($lista === []) {
            return array_values($agrupado);
        }

        foreach ($lista as &$item) {
            $item['porcentaje'] = $totalGeneral > 0 ? round(($item['total'] / $totalGeneral) * 100, 1) : 0.0;
        }
        unset($item);

        usort($lista, static function (array $a, array $b): int {
            if ($a['total'] !== $b['total']) {
                return $b['total'] <=> $a['total'];
            }

            return $b['cantidad'] <=> $a['cantidad'];
        });

        return $lista;
    }

    /**
     * @param  Collection<int, PagoCobro>  $pagos
     * @param  Collection<int, CobroEstudiante>  $cobrosActivos
     * @param  array<string, mixed>  $semestreActual
     * @param  array<string, mixed>|null  $mesInfo
     * @param  array<int, array{num: int, etiqueta: string, inicio: string, fin: string}>  $semanasDelMes
     * @return array<string, mixed>
     */
    private function construirEvolucion(
        Collection $pagos,
        Collection $cobrosActivos,
        array $semestreActual,
        ?array $mesInfo,
        array $semanasDelMes,
        ?int $semanaSeleccionada,
        bool $agruparExtremos = false,
    ): array {
        if ($mesInfo !== null) {
            $items = [];
            $recaudadoMes = 0;
            $esperadoMes = (int) $this->filtrarCobrosEnRango($cobrosActivos, (string) $mesInfo['inicio'], (string) $mesInfo['fin'])->sum('valor_neto');

            foreach ($semanasDelMes as $sem) {
                $rec = (int) $this->filtrarPagosEnRango($pagos, $sem['inicio'], $sem['fin'])->sum('monto');
                $recaudadoMes += $rec;
                $items[] = [
                    'clave' => 'sem-'.$sem['num'],
                    'etiqueta' => $sem['etiqueta'],
                    'recaudado' => $rec,
                    'proyectado' => 0,
                    'cumplimiento_pct' => $esperadoMes > 0 ? round(($rec / $esperadoMes) * 100, 1) : 0.0,
                    'es_meta_final' => false,
                    'activo' => $semanaSeleccionada === $sem['num'],
                ];
            }

            $items[] = [
                'clave' => 'meta-mes',
                'etiqueta' => 'Meta Mes',
                'recaudado' => 0,
                'proyectado' => $esperadoMes,
                'cumplimiento_pct' => $esperadoMes > 0 ? round(($recaudadoMes / $esperadoMes) * 100, 1) : 0.0,
                'es_meta_final' => true,
                'activo' => false,
            ];

            return [
                'modo' => 'semanal',
                'titulo' => 'Evolución por Semana — '.(string) $mesInfo['abrev'].' '.(int) $semestreActual['anio'],
                'items' => $items,
            ];
        }

        $meses = array_values((array) ($semestreActual['meses'] ?? []));
        $recPorMes = [];
        $proyPorMes = [];

        if ($agruparExtremos && $meses !== []) {
            $primerClave = (string) $meses[0]['clave'];
            $ultimaClave = (string) $meses[count($meses) - 1]['clave'];

            foreach ($pagos as $pago) {
                $clave = $this->asignarFechaAMesClave($pago->fecha_pago?->toDateString(), $primerClave, $ultimaClave, $meses);
                $recPorMes[$clave] = ($recPorMes[$clave] ?? 0) + (int) $pago->monto;
            }

            foreach ($cobrosActivos as $cobro) {
                $clave = $this->asignarFechaAMesClave($this->resolverFechaCobro($cobro), $primerClave, $ultimaClave, $meses);
                $proyPorMes[$clave] = ($proyPorMes[$clave] ?? 0) + (int) $cobro->valor_neto;
            }
        }

        $items = [];
        foreach ($meses as $mes) {
            $clave = (string) $mes['clave'];
            if ($agruparExtremos) {
                $rec = (int) ($recPorMes[$clave] ?? 0);
                $proy = (int) ($proyPorMes[$clave] ?? 0);
            } else {
                $rec = (int) $this->filtrarPagosEnRango($pagos, (string) $mes['inicio'], (string) $mes['fin'])->sum('monto');
                $proy = (int) $this->filtrarCobrosEnRango($cobrosActivos, (string) $mes['inicio'], (string) $mes['fin'])->sum('valor_neto');
            }
            $items[] = [
                'clave' => $clave,
                'etiqueta' => (string) $mes['abrev'],
                'recaudado' => $rec,
                'proyectado' => $proy,
                'cumplimiento_pct' => $proy > 0 ? round(($rec / $proy) * 100, 1) : 0.0,
                'es_meta_final' => false,
                'activo' => false,
            ];
        }

        return [
            'modo' => 'mensual',
            'titulo' => 'Evolución Mensual (Recaudado vs. Proyectado)',
            'items' => $items,
        ];
    }

    /**
     * @param  Collection<int, PagoCobro>  $pagosVentana
     * @param  Collection<int, TarifaCobro>  $tarifas
     * @return array<int, array<string, mixed>>
     */
    private function construirDistribucionConcepto(Collection $pagosVentana, Collection $tarifas): array
    {
        $totalGeneral = (int) $pagosVentana->sum('monto');
        $buckets = [];

        foreach (self::CONCEPTOS_CATALOGO as $tipo => $meta) {
            $buckets[$tipo] = [
                'tipo' => $tipo,
                'etiqueta' => $meta['etiqueta'],
                'total' => 0,
                'porcentaje' => 0.0,
                'color' => $meta['color'],
            ];
        }

        foreach ($pagosVentana as $pago) {
            $tipoRaw = (string) ($pago->tarifa?->tipo ?? $tarifas->get($pago->tarifa_cobro_id)?->tipo ?? '');
            $bucket = $this->mapearConceptoBucket($tipoRaw);
            $buckets[$bucket]['total'] += (int) $pago->monto;
        }

        $lista = array_values(array_filter(
            $buckets,
            static fn (array $item): bool => $item['total'] > 0
        ));

        if ($lista === []) {
            return array_values($buckets);
        }

        foreach ($lista as &$item) {
            $item['porcentaje'] = $totalGeneral > 0 ? round(($item['total'] / $totalGeneral) * 100, 1) : 0.0;
        }
        unset($item);

        usort($lista, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);

        return $lista;
    }

    private function mapearConceptoBucket(?string $tipo): string
    {
        return match ($tipo) {
            TarifaCobro::TIPO_MENSUALIDAD => TarifaCobro::TIPO_MENSUALIDAD,
            TarifaCobro::TIPO_MATRICULA => TarifaCobro::TIPO_MATRICULA,
            TarifaCobro::TIPO_DIPLOMADO => TarifaCobro::TIPO_DIPLOMADO,
            TarifaCobro::TIPO_DERECHOS_GRADO => TarifaCobro::TIPO_DERECHOS_GRADO,
            default => TarifaCobro::TIPO_OTRO,
        };
    }

    /**
     * @param  Collection<int, Grupo>  $grupos
     * @param  Collection<int, PagoCobro>  $pagosVentana
     * @param  Collection<int, CobroEstudiante>  $cobrosVentanaMora
     * @param  Collection<int, CobroEstudiante>  $cobrosEnMora
     * @param  Collection<int, TarifaCobro>  $tarifas
     * @return array<int, array<string, mixed>>
     */
    private function construirResumenGrupos(
        Collection $grupos,
        Collection $pagosVentana,
        Collection $cobrosVentanaMora,
        Collection $cobrosEnMora,
        Collection $tarifas,
    ): array {
        $recaudadoPorGrupo = [];
        $carteraPorGrupo = [];
        $esperadoPorGrupo = [];
        $estudiantesCobrosPorGrupo = [];

        foreach ($pagosVentana as $pago) {
            $gid = $this->resolverGrupoIdPago($pago, $tarifas);
            if ($gid !== null) {
                $recaudadoPorGrupo[$gid] = ($recaudadoPorGrupo[$gid] ?? 0) + (int) $pago->monto;
            }
        }

        foreach ($cobrosVentanaMora as $cobro) {
            $gid = $this->resolverGrupoIdCobro($cobro, $tarifas);
            if ($gid !== null) {
                $esperadoPorGrupo[$gid] = ($esperadoPorGrupo[$gid] ?? 0) + (int) $cobro->valor_neto;
                $estudiantesCobrosPorGrupo[$gid][(int) $cobro->estudiante_id] = true;
            }
        }

        foreach ($cobrosEnMora as $cobro) {
            $gid = $this->resolverGrupoIdCobro($cobro, $tarifas);
            if ($gid !== null) {
                $carteraPorGrupo[$gid] = ($carteraPorGrupo[$gid] ?? 0) + (int) $cobro->saldo;
            }
        }

        $lista = [];

        foreach ($grupos as $grupo) {
            $gid = (int) $grupo->id;
            $recaudado = (int) ($recaudadoPorGrupo[$gid] ?? 0);
            $cartera = (int) ($carteraPorGrupo[$gid] ?? 0);
            $esperado = (int) ($esperadoPorGrupo[$gid] ?? 0);

            $puntualidad = $esperado > 0
                ? max(0.0, min(100.0, round((($esperado - $cartera) / $esperado) * 100, 1)))
                : 0.0;

            $estCount = isset($estudiantesCobrosPorGrupo[$gid])
                ? count($estudiantesCobrosPorGrupo[$gid])
                : (int) ($grupo->estudiantes_count ?? 0);

            $lista[] = [
                'grupo_id' => $gid,
                'nombre' => $this->formatearNombreGrupo($grupo),
                'recaudado' => $recaudado,
                'cartera' => $cartera,
                'puntualidad_pct' => $puntualidad,
                'estudiantes_count' => $estCount,
            ];
        }

        usort($lista, static function (array $a, array $b): int {
            if ($a['recaudado'] !== $b['recaudado']) {
                return $b['recaudado'] <=> $a['recaudado'];
            }

            if ($a['puntualidad_pct'] !== $b['puntualidad_pct']) {
                return $b['puntualidad_pct'] <=> $a['puntualidad_pct'];
            }

            return strcmp((string) $a['nombre'], (string) $b['nombre']);
        });

        return $lista;
    }

    /**
     * @param  Collection<int, PagoCobro>  $pagosVentana
     * @return array<string, int>
     */
    private function construirAuditoria(Collection $pagosVentana): array
    {
        $soportaBeca = CobrosService::columnasBecaEnPagosDisponibles();
        $descuentosCount = 0;
        $descuentosTotal = 0;
        $becasCount = 0;
        $becasTotal = 0;
        $abonosCount = 0;

        foreach ($pagosVentana as $pago) {
            $desc = (int) ($pago->descuento_aplicado_monto ?? 0);
            if ($desc > 0) {
                $descuentosCount++;
                $descuentosTotal += $desc;
            }

            if ($soportaBeca) {
                $beca = (int) ($pago->getAttribute('beca_aplicada_monto') ?? 0);
                if ($beca > 0) {
                    $becasCount++;
                    $becasTotal += $beca;
                }
            }

            if ($pago->tipo_pago === PagoCobro::TIPO_ABONO) {
                $abonosCount++;
            }
        }

        return [
            'descuentos_count' => $descuentosCount,
            'descuentos_total' => $descuentosTotal,
            'becas_count' => $becasCount,
            'becas_total' => $becasTotal,
            'abonos_count' => $abonosCount,
        ];
    }

    /**
     * @param  Collection<int, CobroEstudiante>  $cobrosEnMora
     * @param  Collection<int, Grupo>  $grupos
     * @return array{conteos: array<string, int>, items: array<int, array<string, mixed>>}
     */
    private function construirMoraAntiguedad(Collection $cobrosEnMora, Carbon $hoy, Collection $grupos): array
    {
        $conteos = [
            'todos' => 0,
            'rango_1_15' => 0,
            'rango_16_30' => 0,
            'rango_30_mas' => 0,
        ];

        $items = [];

        foreach ($cobrosEnMora as $cobro) {
            $fechaVenc = $cobro->fecha_vencimiento?->toDateString();
            $diasMora = 1;

            if ($fechaVenc !== null) {
                $carbonVenc = Carbon::parse($fechaVenc, self::ZONA_HORARIA)->startOfDay();
                $diasMora = max(1, (int) $carbonVenc->diffInDays($hoy, false));
            }

            if ($diasMora <= 15) {
                $rango = '1_15';
                $conteos['rango_1_15']++;
            } elseif ($diasMora <= 30) {
                $rango = '16_30';
                $conteos['rango_16_30']++;
            } else {
                $rango = '30_mas';
                $conteos['rango_30_mas']++;
            }

            $conteos['todos']++;

            $estId = (int) $cobro->estudiante_id;
            $est = $cobro->estudiante;
            $nombre = trim((string) ($est?->user?->name ?? 'Estudiante'));
            $grupoObj = $cobro->grupo ?? ($cobro->grupo_id !== null ? $grupos->get((int) $cobro->grupo_id) : null);
            $grupoNombre = $grupoObj instanceof Grupo ? $this->formatearNombreGrupo($grupoObj) : 'Sin grupo';

            $carreraMora = trim((string) ($est?->carrera ?? ''));
            if ($carreraMora === '' && $grupoObj instanceof Grupo && $grupoObj->relationLoaded('programa') && $grupoObj->programa) {
                $carreraMora = trim((string) $grupoObj->programa->nombre);
            }

            $items[] = [
                'cobro_id' => (int) $cobro->id,
                'estudiante_id' => $estId,
                'estudiante_nombre' => $nombre,
                'estudiante_codigo' => 'EST-'.str_pad((string) $estId, 4, '0', STR_PAD_LEFT),
                'estudiante_carrera' => $carreraMora,
                'iniciales' => CobrosPresentacion::iniciales($nombre),
                'color_avatar' => CobrosPresentacion::colorAvatar($estId),
                'grupo_nombre' => $grupoNombre,
                'concepto' => (string) $cobro->etiqueta_concepto,
                'saldo' => (int) $cobro->saldo,
                'dias_mora' => $diasMora,
                'rango' => $rango,
                'fecha_vencimiento' => $fechaVenc,
            ];
        }

        usort($items, static function (array $a, array $b): int {
            if ($a['dias_mora'] !== $b['dias_mora']) {
                return $b['dias_mora'] <=> $a['dias_mora'];
            }

            return $b['saldo'] <=> $a['saldo'];
        });

        return [
            'conteos' => $conteos,
            'items' => $items,
        ];
    }

    /**
     * @param  Collection<int, TarifaCobro>  $tarifas
     */
    private function resolverGrupoIdCobro(CobroEstudiante $cobro, Collection $tarifas): ?int
    {
        if ($cobro->grupo_id !== null) {
            return (int) $cobro->grupo_id;
        }

        $grupoTarifa = $cobro->tarifa?->grupo_id ?? $tarifas->get($cobro->tarifa_cobro_id)?->grupo_id;

        return $grupoTarifa !== null ? (int) $grupoTarifa : null;
    }

    /**
     * @param  Collection<int, TarifaCobro>  $tarifas
     */
    private function resolverGrupoIdPago(PagoCobro $pago, Collection $tarifas): ?int
    {
        if ($pago->cobroEstudiante?->grupo_id !== null) {
            return (int) $pago->cobroEstudiante->grupo_id;
        }

        $grupoTarifa = $pago->tarifa?->grupo_id ?? $tarifas->get($pago->tarifa_cobro_id)?->grupo_id;

        return $grupoTarifa !== null ? (int) $grupoTarifa : null;
    }

    private function formatearNombreGrupo(Grupo $grupo): string
    {
        $materia = (string) ($grupo->materia?->nombre ?? 'Materia');

        return "{$materia} — Semestre {$grupo->semestre} — {$grupo->anio}";
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function normalizarRango(string $inicio, string $fin): array
    {
        $ini = Carbon::parse($inicio, self::ZONA_HORARIA)->toDateString();
        $end = Carbon::parse($fin, self::ZONA_HORARIA)->toDateString();

        return $ini <= $end ? [$ini, $end] : [$end, $ini];
    }

    /**
     * @param  array<string, mixed>  $semestre
     */
    private function formatearEtiquetaRango(string $inicio, string $fin, array $semestre): string
    {
        if ($inicio === ($semestre['fecha_inicio'] ?? '') && $fin === ($semestre['fecha_fin'] ?? '')) {
            return (string) $semestre['etiqueta'];
        }

        $cIni = Carbon::parse($inicio, self::ZONA_HORARIA);
        $cFin = Carbon::parse($fin, self::ZONA_HORARIA);

        if ($cIni->format('Y-m') === $cFin->format('Y-m') && $cIni->day === 1 && $cFin->day === $cFin->daysInMonth) {
            $meta = self::MESES_ES[(int) $cIni->month] ?? ['nombre' => $cIni->format('M')];

            return $meta['nombre'].' '.$cIni->year;
        }

        return $cIni->format('d/m/Y').' - '.$cFin->format('d/m/Y');
    }

    /**
     * @param  array<string, mixed>  $datosAnalitica
     * @return array<string, mixed>
     */
    private function extraerMetricasAnonimizadas(array $datosAnalitica): array
    {
        $kpis = $datosAnalitica['kpis'] ?? [];
        $grupos = array_map(
            static fn (array $g): array => [
                'nombre' => (string) ($g['nombre'] ?? 'Grupo'),
                'recaudado' => (int) ($g['recaudado'] ?? 0),
                'cartera' => (int) ($g['cartera'] ?? 0),
                'puntualidad_pct' => (float) ($g['puntualidad_pct'] ?? 0.0),
                'estudiantes_count' => (int) ($g['estudiantes_count'] ?? 0),
            ],
            array_slice((array) ($datosAnalitica['grupos'] ?? []), 0, 10)
        );

        $arqueo = array_map(
            static fn (array $m): array => [
                'etiqueta' => (string) ($m['etiqueta'] ?? 'Otro'),
                'total' => (int) ($m['total'] ?? 0),
                'cantidad' => (int) ($m['cantidad'] ?? 0),
                'porcentaje' => (float) ($m['porcentaje'] ?? 0.0),
            ],
            (array) ($datosAnalitica['arqueo'] ?? ($kpis['arqueo_medios'] ?? []))
        );

        // Soporta tanto estructura de cargarAnaliticaDocente() como de construirDatosInforme()
        $recaudado = (int) ($kpis['recaudado'] ?? ($kpis['ingresos_recaudados']['total'] ?? 0));
        $esperado = (int) ($kpis['esperado'] ?? ($kpis['ingresos_recaudados']['meta'] ?? 0));
        $pctMeta = (float) ($kpis['porcentaje_meta'] ?? ($kpis['ingresos_recaudados']['porcentaje_meta'] ?? 0.0));
        $porVencer = (int) (is_array($kpis['por_vencer'] ?? null) ? ($kpis['por_vencer']['total'] ?? 0) : ($kpis['por_vencer'] ?? 0));
        $carteraMora = (int) (is_array($kpis['cartera_mora'] ?? null) ? ($kpis['cartera_mora']['total'] ?? 0) : ($kpis['cartera_mora'] ?? 0));
        $estMora = (int) ($kpis['estudiantes_en_mora_count'] ?? ($kpis['cartera_mora']['estudiantes_en_mora_count'] ?? 0));

        $conteosMora = $datosAnalitica['mora_conteos']
            ?? ($datosAnalitica['mora_antiguedad']['conteos'] ?? [
                'todos' => 0,
                'rango_1_15' => 0,
                'rango_16_30' => 0,
                'rango_30_mas' => 0,
            ]);

        $auditoria = $datosAnalitica['auditoria'] ?? [
            'descuentos_count' => 0,
            'descuentos_total' => 0,
            'becas_count' => 0,
            'becas_total' => 0,
            'abonos_count' => 0,
        ];

        $periodoEtiqueta = (string) (
            $datosAnalitica['semestre']['etiqueta']
            ?? $datosAnalitica['semestre_actual']['etiqueta']
            ?? 'Periodo analizado'
        );

        return [
            'periodo' => $periodoEtiqueta,
            'recaudado' => $recaudado,
            'esperado' => $esperado,
            'porcentaje_meta' => $pctMeta,
            'por_vencer' => $porVencer,
            'cartera_mora' => $carteraMora,
            'estudiantes_en_mora' => $estMora,
            'mora_conteos' => [
                'todos' => (int) ($conteosMora['todos'] ?? 0),
                'rango_1_15' => (int) ($conteosMora['rango_1_15'] ?? 0),
                'rango_16_30' => (int) ($conteosMora['rango_16_30'] ?? 0),
                'rango_30_mas' => (int) ($conteosMora['rango_30_mas'] ?? 0),
            ],
            'arqueo' => $arqueo,
            'grupos' => $grupos,
            'auditoria' => [
                'descuentos_count' => (int) ($auditoria['descuentos_count'] ?? 0),
                'descuentos_total' => (int) ($auditoria['descuentos_total'] ?? 0),
                'becas_count' => (int) ($auditoria['becas_count'] ?? 0),
                'becas_total' => (int) ($auditoria['becas_total'] ?? 0),
                'abonos_count' => (int) ($auditoria['abonos_count'] ?? 0),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $m
     */
    private function construirResumenEjecutivoDeterministico(array $m): string
    {
        $recaudadoFmt = CobrosPresentacion::formatearCop((int) $m['recaudado'], true);
        $esperadoFmt = CobrosPresentacion::formatearCop((int) $m['esperado'], true);
        $porVencerFmt = CobrosPresentacion::formatearCop((int) $m['por_vencer'], true);
        $moraFmt = CobrosPresentacion::formatearCop((int) $m['cartera_mora'], true);
        $pctMeta = number_format((float) $m['porcentaje_meta'], 1, ',', '.');
        $estMora = (int) $m['estudiantes_en_mora'];
        $conteos = $m['mora_conteos'];

        $lineas = [];
        $lineas[] = "Resumen ejecutivo ({$m['periodo']}):";
        $lineas[] = "1. Recaudo y cumplimiento: Se han recaudado {$recaudadoFmt} frente a una meta esperada de {$esperadoFmt} ({$pctMeta}% de cumplimiento). Adicionalmente, hay {$porVencerFmt} próximos a vencer.";

        if ((int) $m['cartera_mora'] > 0) {
            $lineas[] = "2. Cartera y mora: Se registra un saldo vencido de {$moraFmt} distribuido en {$estMora} estudiante(s) (1–15 días: {$conteos['rango_1_15']} cuota(s); 16–30 días: {$conteos['rango_16_30']}; más de 30 días: {$conteos['rango_30_mas']}).";
        } else {
            $lineas[] = '2. Cartera y mora: No se registra cartera vencida en el periodo analizado.';
        }

        $grupos = $m['grupos'];
        if ($grupos !== []) {
            $top = $grupos[0];
            $bottom = $grupos[count($grupos) - 1];
            $topFmt = CobrosPresentacion::formatearCop((int) $top['recaudado']);
            $bottomFmt = CobrosPresentacion::formatearCop((int) $bottom['recaudado']);
            if ($top['nombre'] !== $bottom['nombre']) {
                $lineas[] = "3. Desempeño por grupo: El mayor recaudo corresponde a {$top['nombre']} ({$topFmt}) y el menor a {$bottom['nombre']} ({$bottomFmt}).";
            } else {
                $lineas[] = "3. Desempeño por grupo: El grupo principal {$top['nombre']} acumula {$topFmt} con puntualidad del {$top['puntualidad_pct']}%.";
            }
        }

        $aud = $m['auditoria'];
        $descFmt = CobrosPresentacion::formatearCop((int) $aud['descuentos_total']);
        $becasFmt = CobrosPresentacion::formatearCop((int) $aud['becas_total']);
        $lineas[] = "4. Auditoría: {$aud['descuentos_count']} descuento(s) por {$descFmt}, {$aud['becas_count']} beca(s) por {$becasFmt} y {$aud['abonos_count']} abono(s) registrados.";

        $medioTop = null;
        foreach ($m['arqueo'] as $medio) {
            if ((int) $medio['total'] > 0) {
                $medioTop = $medio;
                break;
            }
        }

        $lineas[] = '';
        $lineas[] = 'Recomendaciones accionables:';
        if ((int) $conteos['rango_30_mas'] > 0) {
            $lineas[] = "- Priorizar gestión de cobro directa y acuerdos de pago sobre las {$conteos['rango_30_mas']} cuota(s) con más de 30 días de mora.";
        } else {
            $lineas[] = '- Mantener el seguimiento preventivo sobre las cuotas próximas a vencer para sostener una mora baja.';
        }

        if ((int) $m['por_vencer'] > 0) {
            $lineas[] = "- Programar recordatorios automáticos 3 días antes del vencimiento para asegurar el ingreso de {$porVencerFmt}.";
        } else {
            $lineas[] = '- Consolidar la proyección de los siguientes cortes verificando fechas límite y tarifas activas.';
        }

        if ($medioTop !== null) {
            $lineas[] = "- Reforzar el canal líder ({$medioTop['etiqueta']}, {$medioTop['porcentaje']}% del recaudo) y facilitar medios digitales alternos para agilizar conciliaciones.";
        } else {
            $lineas[] = '- Incentivar el registro oportuno de pagos por canales digitales para mejorar la trazabilidad del arqueo.';
        }

        return implode("\n", $lineas);
    }

    private function esObjetoMock(object $instancia): bool
    {
        return interface_exists(MockInterface::class)
            && $instancia instanceof MockInterface;
    }

    /**
     * @param  array<int, array<string, mixed>>  $semestres
     * @param  array<string, mixed>  $semestreActual
     * @param  array<string, mixed>|null  $mesInfo
     * @param  array<int, array{num: int, etiqueta: string, inicio: string, fin: string}>  $semanasDelMes
     * @param  Collection<int, Grupo>  $grupos
     * @return array<string, mixed>
     */
    private function construirEstructuraVacia(
        array $semestres,
        array $semestreActual,
        ?string $mesSeleccionado,
        ?int $semanaSeleccionada,
        ?array $mesInfo,
        array $semanasDelMes,
        string $comparacionEtiqueta,
        Collection $grupos,
        string $hoyStr,
        ?array $gruposResumenOverride = null,
        ?array $gruposFiltros = null,
    ): array {
        $arqueo = $this->construirArqueoMedios(collect());
        $evolucion = $this->construirEvolucion(collect(), collect(), $semestreActual, $mesInfo, $semanasDelMes, $semanaSeleccionada);
        $porConcepto = $this->construirDistribucionConcepto(collect(), collect());
        $gruposResumen = $gruposResumenOverride ?? $this->construirResumenGrupos($grupos, collect(), collect(), collect(), collect());

        $tituloPorVencer = $mesInfo !== null
            ? 'Por Vencer ('.(string) $mesInfo['abrev'].')'
            : (($hoyStr >= $semestreActual['fecha_inicio'] && $hoyStr <= $semestreActual['fecha_fin'])
                ? 'Por Vencer (Próx. 15 días)'
                : 'Por Vencer ('.(string) $semestreActual['etiqueta'].')');

        return [
            'semestres' => $semestres,
            'semestre_actual' => $semestreActual,
            'mes_seleccionado' => $mesSeleccionado,
            'semana_seleccionada' => $semanaSeleccionada,
            'semanas_mes' => $semanasDelMes,
            'kpis' => [
                'ingresos_recaudados' => [
                    'total' => 0,
                    'meta' => 0,
                    'porcentaje_meta' => 0.0,
                    'pagos_count' => 0,
                    'variacion_porcentaje' => 0.0,
                    'variacion_tendencia' => 'igual',
                    'comparacion_etiqueta' => $comparacionEtiqueta,
                    'comparacion_vs_actual_porcentaje' => null,
                    'comparacion_vs_actual_label' => null,
                    'sparkline' => array_fill(0, max(1, count($evolucion['items'])), 0),
                    'sparkline_anterior' => array_fill(0, max(1, count($evolucion['items'])), 0),
                    'sparkline_diferencia' => array_fill(0, max(1, count($evolucion['items'])), 0),
                ],
                'por_vencer' => [
                    'total' => 0,
                    'cuotas_count' => 0,
                    'porcentaje_pagado' => 0.0,
                    'porcentaje_por_vencer' => 0.0,
                    'titulo' => $tituloPorVencer,
                ],
                'cartera_mora' => [
                    'total' => 0,
                    'estudiantes_en_mora_count' => 0,
                    'estudiantes_con_saldo_pendiente_count' => 0,
                    'porcentaje_barra' => 0.0,
                ],
                'arqueo_medios' => $arqueo,
            ],
            'evolucion' => $evolucion,
            'distribucion' => [
                'por_concepto' => $porConcepto,
                'por_medio' => $arqueo,
                'total' => 0,
            ],
            'grupos' => $gruposResumen,
            'grupos_filtros' => $gruposFiltros ?? [
                'tiene_periodos' => false,
                'anios' => [],
                'anio_seleccionado' => '',
                'ciclos' => [],
                'ciclo_seleccionado' => 'todos',
            ],
            'auditoria' => [
                'descuentos_count' => 0,
                'descuentos_total' => 0,
                'becas_count' => 0,
                'becas_total' => 0,
                'abonos_count' => 0,
            ],
            'mora_antiguedad' => [
                'conteos' => [
                    'todos' => 0,
                    'rango_1_15' => 0,
                    'rango_16_30' => 0,
                    'rango_30_mas' => 0,
                ],
                'items' => [],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $semBase
     * @param  array<string, mixed>  $semComp
     * @return array<int, array<string, mixed>>
     */
    private function construirEvolucionComparativaVacia(array $semBase, array $semComp): array
    {
        $rows = [];
        for ($i = 0; $i < 6; $i++) {
            $mBase = $semBase['meses'][$i] ?? null;
            $mComp = $semComp['meses'][$i] ?? null;
            $abrevBase = (string) ($mBase['abrev'] ?? 'M'.($i + 1));
            $abrevComp = (string) ($mComp['abrev'] ?? 'M'.($i + 1));
            $rows[] = [
                'posicion' => $i + 1,
                'etiqueta_base' => $abrevBase,
                'etiqueta_comp' => $abrevComp,
                'etiqueta' => $abrevBase === $abrevComp ? $abrevBase : "{$abrevBase} / {$abrevComp}",
                'clave_base' => (string) ($mBase['clave'] ?? ''),
                'clave_comp' => (string) ($mComp['clave'] ?? ''),
                'base_recaudado' => 0,
                'comp_recaudado' => 0,
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function construirConceptosComparativosVacio(): array
    {
        $rows = [];
        foreach (self::CONCEPTOS_CATALOGO as $tipo => $meta) {
            $rows[] = [
                'tipo' => $tipo,
                'etiqueta' => $meta['etiqueta'],
                'base' => 0,
                'comparativo' => 0,
                'variacion_pct' => 0.0,
                'meta_base_pct' => 0.0,
                'meta_comp_pct' => 0.0,
                'es_total' => false,
            ];
        }
        $rows[] = [
            'tipo' => 'total',
            'etiqueta' => 'Total General',
            'base' => 0,
            'comparativo' => 0,
            'variacion_pct' => 0.0,
            'meta_base_pct' => 0.0,
            'meta_comp_pct' => 0.0,
            'es_total' => true,
        ];

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function construirCicloDesdePeriodo(Periodo $periodo): array
    {
        $anio = (int) ($periodo->anio ?: Carbon::now(self::ZONA_HORARIA)->year);
        $semestre = in_array((int) $periodo->numero_ciclo, [1, 2], true) ? (int) $periodo->numero_ciclo : 1;

        $inicio = $periodo->fechaInicioEfectiva()
            ?? Carbon::create($anio, $semestre === 1 ? 1 : 7, 1, 0, 0, 0, self::ZONA_HORARIA)->startOfDay();

        $candidatasFin = [
            $periodo->clases_fin,
            $periodo->cierre_notas_fecha,
            $periodo->matricula_extra_fin,
            $periodo->matricula_fin,
        ];

        $fin = null;
        foreach ($candidatasFin as $fecha) {
            if ($fecha === null) {
                continue;
            }
            $normalizada = Carbon::parse($fecha->toDateString(), self::ZONA_HORARIA)->startOfDay();
            if ($fin === null || $normalizada->greaterThan($fin)) {
                $fin = $normalizada;
            }
        }

        if ($fin === null) {
            $fin = Carbon::create($anio, $semestre === 1 ? 6 : 12, 1, 0, 0, 0, self::ZONA_HORARIA)->endOfMonth()->startOfDay();
        }

        if ($fin->lessThan($inicio)) {
            $fin = $inicio->copy();
        }

        $meses = [];
        $cursor = $inicio->copy()->startOfMonth();
        $limite = $fin->copy()->endOfMonth();
        $iteraciones = 0;

        while ($cursor->lessThanOrEqualTo($limite) && $iteraciones < 12) {
            $meta = self::MESES_ES[(int) $cursor->month] ?? ['abrev' => $cursor->format('M'), 'nombre' => $cursor->format('F')];
            $meses[] = [
                'num' => (int) $cursor->month,
                'clave' => $cursor->format('Y-m'),
                'abrev' => $meta['abrev'],
                'nombre' => $meta['nombre'],
                'inicio' => $cursor->toDateString(),
                'fin' => $cursor->copy()->endOfMonth()->toDateString(),
            ];
            $cursor->addMonthNoOverflow();
            $iteraciones++;
        }

        $abrevInicio = (string) (self::MESES_ES[(int) $inicio->month]['abrev'] ?? $inicio->format('M'));
        $abrevFin = (string) (self::MESES_ES[(int) $fin->month]['abrev'] ?? $fin->format('M'));
        $rangoTexto = $inicio->format('Y-m') === $fin->format('Y-m')
            ? "{$abrevInicio} {$fin->year}"
            : ($inicio->year === $fin->year
                ? "{$abrevInicio} - {$abrevFin} {$fin->year}"
                : "{$abrevInicio} {$inicio->year} - {$abrevFin} {$fin->year}");

        $activo = $periodo->estaActivo();
        $nombreBase = $periodo->etiquetaCicloAcademico();

        return [
            'clave' => 'periodo:'.$periodo->id,
            'periodo_id' => (int) $periodo->id,
            'anio' => $anio,
            'semestre' => $semestre,
            'activo' => $activo,
            'estado_etiqueta' => $activo ? 'Activo' : 'Desactivado',
            'nombre_base' => $nombreBase,
            'etiqueta' => $nombreBase.' ('.($activo ? 'Activo' : 'Desactivado').')',
            'grupos_count' => (int) ($periodo->grupos_count ?? 0),
            'rango_texto' => $rangoTexto,
            'rango_etiqueta' => $rangoTexto,
            'fecha_inicio' => $inicio->toDateString(),
            'fecha_fin' => $fin->toDateString(),
            'meses' => $meses,
        ];
    }

    private function extraerPeriodoIdDeClave(?string $clave): ?int
    {
        if (! is_string($clave)) {
            return null;
        }

        if (preg_match('/^periodo:(\d+)$/', trim($clave), $m) === 1) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * @param  Collection<int, TarifaCobro>  $tarifas
     * @param  Collection<int, Grupo>  $grupos
     */
    private function resolverPeriodoIdDeTarifa(?TarifaCobro $tarifa, Collection $tarifas, Collection $grupos): ?int
    {
        if ($tarifa === null) {
            return null;
        }

        if (CobrosService::columnasPeriodoYAlertaMesSiguienteDisponibles() && $tarifa->periodo_id !== null) {
            return (int) $tarifa->periodo_id;
        }

        if ($tarifa->tarifa_origen_id !== null) {
            $origen = $tarifas->get($tarifa->tarifa_origen_id);
            if ($origen instanceof TarifaCobro && $origen->periodo_id !== null) {
                return (int) $origen->periodo_id;
            }
        }

        if ($tarifa->grupo_id !== null && Grupo::columnaPeriodoDisponible()) {
            $grupo = $grupos->get($tarifa->grupo_id);
            if ($grupo instanceof Grupo && $grupo->periodo_id !== null) {
                return (int) $grupo->periodo_id;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, TarifaCobro>  $tarifas
     * @param  Collection<int, Grupo>  $grupos
     */
    private function resolverPeriodoIdDeCobro(CobroEstudiante $cobro, Collection $tarifas, Collection $grupos): ?int
    {
        $tarifa = $cobro->tarifa ?? $tarifas->get($cobro->tarifa_cobro_id);
        $pidTarifa = $this->resolverPeriodoIdDeTarifa($tarifa, $tarifas, $grupos);

        if ($pidTarifa !== null) {
            return $pidTarifa;
        }

        if ($cobro->grupo_id !== null && Grupo::columnaPeriodoDisponible()) {
            $grupo = $grupos->get($cobro->grupo_id);
            if ($grupo instanceof Grupo && $grupo->periodo_id !== null) {
                return (int) $grupo->periodo_id;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, TarifaCobro>  $tarifas
     * @param  Collection<int, Grupo>  $grupos
     */
    private function resolverPeriodoIdDePago(PagoCobro $pago, Collection $tarifas, Collection $grupos): ?int
    {
        if ($pago->cobroEstudiante !== null) {
            return $this->resolverPeriodoIdDeCobro($pago->cobroEstudiante, $tarifas, $grupos);
        }

        $tarifa = $pago->tarifa ?? $tarifas->get($pago->tarifa_cobro_id);

        return $this->resolverPeriodoIdDeTarifa($tarifa, $tarifas, $grupos);
    }

    private function perteneceAPeriodo(
        ?int $registroPeriodoId,
        int $periodoIdObjetivo,
        ?string $fechaRegistro,
        string $inicioCiclo,
        string $finCiclo,
    ): bool {
        if ($registroPeriodoId !== null) {
            return $registroPeriodoId === $periodoIdObjetivo;
        }

        return $fechaRegistro !== null && $fechaRegistro >= $inicioCiclo && $fechaRegistro <= $finCiclo;
    }

    /**
     * @param  array<int, array<string, mixed>>  $ciclosConfigurados
     * @param  array<string, mixed>  $semestreActual
     * @return array<string, mixed>|null
     */
    private function buscarCicloAnterior(array $ciclosConfigurados, array $semestreActual): ?array
    {
        $actualId = (int) ($semestreActual['periodo_id'] ?? 0);
        $actualInicio = (string) ($semestreActual['fecha_inicio'] ?? '');

        $candidatos = array_values(array_filter(
            $ciclosConfigurados,
            static fn (array $c): bool => (int) ($c['periodo_id'] ?? 0) !== $actualId
        ));

        if ($candidatos === []) {
            return null;
        }

        $anteriores = array_values(array_filter(
            $candidatos,
            static fn (array $c): bool => (string) ($c['fecha_inicio'] ?? '') < $actualInicio
                || ((string) ($c['fecha_inicio'] ?? '') === $actualInicio && (int) ($c['periodo_id'] ?? 0) < $actualId)
        ));

        if ($anteriores === []) {
            return null;
        }

        usort($anteriores, static function (array $a, array $b): int {
            $cmp = strcmp((string) ($b['fecha_inicio'] ?? ''), (string) ($a['fecha_inicio'] ?? ''));

            return $cmp !== 0 ? $cmp : ((int) ($b['periodo_id'] ?? 0) <=> (int) ($a['periodo_id'] ?? 0));
        });

        return $anteriores[0];
    }

    /**
     * @param  array<int, array<string, mixed>>  $meses
     */
    private function asignarFechaAMesClave(?string $fecha, string $primerClave, string $ultimaClave, array $meses): string
    {
        if ($fecha === null || strlen($fecha) < 7) {
            return $primerClave;
        }

        $ym = substr($fecha, 0, 7);

        if ($ym < $primerClave) {
            return $primerClave;
        }

        if ($ym > $ultimaClave) {
            return $ultimaClave;
        }

        foreach ($meses as $m) {
            if (($m['clave'] ?? '') === $ym) {
                return $ym;
            }
        }

        return $primerClave;
    }

    /**
     * Construye el resumen de «Recaudo y Cartera por Grupo» y metadatos de sus filtros independientes
     * (Año, Ciclo con cursos o habilitado, y reservado para semestre del estudiante).
     *
     * @param  array<int, array<string, mixed>>  $ciclosConfigurados
     * @param  array<string, mixed>  $semestreActual
     * @param  Collection<int, Grupo>  $todosGrupos
     * @param  Collection<int, PagoCobro>  $pagos
     * @param  Collection<int, CobroEstudiante>  $cobrosActivos
     * @param  Collection<int, TarifaCobro>  $tarifas
     * @param  Collection<int, PagoCobro>  $pagosVentanaFallback
     * @param  Collection<int, CobroEstudiante>  $cobrosVentanaMoraFallback
     * @param  Collection<int, CobroEstudiante>  $cobrosEnMoraFallback
     * @param  array<string, mixed>|null  $mesInfo
     * @return array{grupos: array<int, array<string, mixed>>, grupos_filtros: array<string, mixed>}
     */
    private function construirSeccionGruposConFiltros(
        array $ciclosConfigurados,
        array $semestreActual,
        Collection $todosGrupos,
        Collection $pagos,
        Collection $cobrosActivos,
        Collection $tarifas,
        Collection $pagosVentanaFallback,
        Collection $cobrosVentanaMoraFallback,
        Collection $cobrosEnMoraFallback,
        ?string $gruposFiltroAnio,
        ?string $gruposFiltroCiclo,
        ?array $mesInfo,
        string $ventanaInicio,
        string $ventanaFin,
        string $moraInicio,
        string $moraFin,
        string $hoyStr,
    ): array {
        if ($ciclosConfigurados === []) {
            $aniosLegacy = $todosGrupos
                ->pluck('anio')
                ->filter(static fn ($a): bool => is_numeric($a) && (int) $a > 0)
                ->map(static fn ($a): int => (int) $a)
                ->unique()
                ->sortDesc()
                ->values()
                ->all();

            return [
                'grupos' => $this->construirResumenGrupos(
                    grupos: $todosGrupos,
                    pagosVentana: $pagosVentanaFallback,
                    cobrosVentanaMora: $cobrosVentanaMoraFallback,
                    cobrosEnMora: $cobrosEnMoraFallback,
                    tarifas: $tarifas,
                ),
                'grupos_filtros' => [
                    'tiene_periodos' => false,
                    'anios' => $aniosLegacy,
                    'anio_seleccionado' => (string) ($semestreActual['anio'] ?? ($aniosLegacy[0] ?? '')),
                    'ciclos' => [],
                    'ciclo_seleccionado' => 'todos',
                ],
            ];
        }

        $anios = collect($ciclosConfigurados)
            ->pluck('anio')
            ->map(static fn ($a): int => (int) $a)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        $anioRaw = trim((string) ($gruposFiltroAnio ?? ''));
        if ($anioRaw === 'todos') {
            $anioSel = 'todos';
        } elseif ($anioRaw !== '' && ctype_digit($anioRaw) && in_array((int) $anioRaw, $anios, true)) {
            $anioSel = (string) (int) $anioRaw;
        } else {
            $anioDefault = (int) ($semestreActual['anio'] ?? ($anios[0] ?? 0));
            $anioSel = $anioDefault > 0 ? (string) $anioDefault : 'todos';
        }

        $ciclosElegibles = array_values(array_filter(
            $ciclosConfigurados,
            static function (array $c) use ($anioSel): bool {
                $coincideAnio = $anioSel === 'todos' || (int) ($c['anio'] ?? 0) === (int) $anioSel;
                $elegible = (bool) ($c['activo'] ?? false) || (int) ($c['grupos_count'] ?? 0) > 0;

                return $coincideAnio && $elegible;
            }
        ));

        $cicloRaw = trim((string) ($gruposFiltroCiclo ?? ''));
        $clavesElegibles = array_column($ciclosElegibles, 'clave');

        if ($cicloRaw === 'todos') {
            $cicloSel = 'todos';
        } elseif ($cicloRaw !== '' && in_array($cicloRaw, $clavesElegibles, true)) {
            $cicloSel = $cicloRaw;
        } elseif ($cicloRaw === '' && in_array((string) ($semestreActual['clave'] ?? ''), $clavesElegibles, true)) {
            $cicloSel = (string) $semestreActual['clave'];
        } else {
            $cicloSel = 'todos';
        }

        $ciclosPorId = [];
        foreach ($ciclosElegibles as $c) {
            $ciclosPorId[(int) $c['periodo_id']] = $c;
        }

        if ($cicloSel === 'todos') {
            $periodoIdsGrupos = array_keys($ciclosPorId);
        } else {
            $pid = $this->extraerPeriodoIdDeClave($cicloSel);
            $periodoIdsGrupos = $pid !== null ? [$pid] : [];
        }

        $mapaPids = array_fill_keys($periodoIdsGrupos, true);

        $gruposFiltrados = Grupo::columnaPeriodoDisponible()
            ? $todosGrupos->filter(static fn (Grupo $g): bool => isset($mapaPids[(int) ($g->periodo_id ?? 0)]))
            : $todosGrupos;

        $usarVentanaMesActual = $mesInfo !== null && $cicloSel === (string) ($semestreActual['clave'] ?? '');

        $pagosGrupos = $pagos->filter(function (PagoCobro $p) use ($tarifas, $todosGrupos, $mapaPids, $ciclosPorId, $usarVentanaMesActual, $ventanaInicio, $ventanaFin): bool {
            $pid = $this->resolverPeriodoIdDePago($p, $tarifas, $todosGrupos);
            if ($pid === null || ! isset($mapaPids[$pid])) {
                return false;
            }
            if ($usarVentanaMesActual) {
                $fecha = $p->fecha_pago?->toDateString();

                return $fecha !== null && $fecha >= $ventanaInicio && $fecha <= $ventanaFin;
            }

            return isset($ciclosPorId[$pid]);
        })->values();

        $cobrosGrupos = $cobrosActivos->filter(function (CobroEstudiante $c) use ($tarifas, $todosGrupos, $mapaPids, $ciclosPorId, $usarVentanaMesActual, $moraInicio, $moraFin): bool {
            $pid = $this->resolverPeriodoIdDeCobro($c, $tarifas, $todosGrupos);
            if ($pid === null || ! isset($mapaPids[$pid])) {
                return false;
            }
            if ($usarVentanaMesActual) {
                $fecha = $this->resolverFechaCobro($c);

                return $fecha !== null && $fecha >= $moraInicio && $fecha <= $moraFin;
            }

            return isset($ciclosPorId[$pid]);
        })->values();

        $cobrosMoraGrupos = $cobrosGrupos
            ->filter(fn (CobroEstudiante $c): bool => $this->estaCobroEnMora($c, $hoyStr))
            ->values();

        $resumen = $this->construirResumenGrupos(
            grupos: $gruposFiltrados,
            pagosVentana: $pagosGrupos,
            cobrosVentanaMora: $cobrosGrupos,
            cobrosEnMora: $cobrosMoraGrupos,
            tarifas: $tarifas,
        );

        foreach ($resumen as &$fila) {
            $grupoObj = $gruposFiltrados->get((int) $fila['grupo_id']);
            $pid = $grupoObj instanceof Grupo ? (int) ($grupoObj->periodo_id ?? 0) : 0;
            $fila['ciclo_etiqueta'] = $pid > 0 && isset($ciclosPorId[$pid])
                ? (string) ($ciclosPorId[$pid]['nombre_base'] ?? $ciclosPorId[$pid]['etiqueta'] ?? '')
                : '';
        }
        unset($fila);

        return [
            'grupos' => $resumen,
            'grupos_filtros' => [
                'tiene_periodos' => true,
                'anios' => $anios,
                'anio_seleccionado' => $anioSel,
                'ciclos' => $ciclosElegibles,
                'ciclo_seleccionado' => $cicloSel,
            ],
        ];
    }
}
