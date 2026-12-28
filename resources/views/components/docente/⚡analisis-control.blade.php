@php
    use App\Models\InformeFinanciero;
    use App\Models\TarifaCobro;
    use App\Support\CobrosPresentacion;
    use Illuminate\Support\Facades\Route;

    $semestres = (array) ($analitica['semestres'] ?? []);
    $semActual = (array) ($analitica['semestre_actual'] ?? []);
    $kpis = (array) ($analitica['kpis'] ?? []);

    $kpiIngresos = (array) ($kpis['ingresos_recaudados'] ?? []);
    $kpiPorVencer = (array) ($kpis['por_vencer'] ?? []);
    $kpiMora = (array) ($kpis['cartera_mora'] ?? []);
    $arqueoMedios = (array) ($kpis['arqueo_medios'] ?? []);

    $evolucion = (array) ($analitica['evolucion'] ?? []);
    $evolucionModo = (string) ($evolucion['modo'] ?? 'mensual');
    $evolucionItems = (array) ($evolucion['items'] ?? []);

    $distribucion = (array) ($analitica['distribucion'] ?? []);
    $distribucionLista = $distribucionModo === 'medio'
        ? (array) ($distribucion['por_medio'] ?? [])
        : (array) ($distribucion['por_concepto'] ?? []);
    $distribucionTotal = (int) ($distribucion['total'] ?? 0);

    $gruposResumen = (array) ($analitica['grupos'] ?? []);
    $gruposFiltros = (array) ($analitica['grupos_filtros'] ?? []);
    $gruposTienePeriodos = (bool) ($gruposFiltros['tiene_periodos'] ?? false);
    $gruposAniosOpciones = (array) ($gruposFiltros['anios'] ?? []);
    $gruposCiclosOpciones = (array) ($gruposFiltros['ciclos'] ?? []);
    $usaCiclosConfigurados = $semestres !== [] && array_key_exists('activo', (array) ($semestres[0] ?? []));
    $ciclosActivosSelect = $usaCiclosConfigurados
        ? array_values(array_filter($semestres, static fn (array $s): bool => (bool) ($s['activo'] ?? false)))
        : [];
    $ciclosDesactivadosSelect = $usaCiclosConfigurados
        ? array_values(array_filter($semestres, static fn (array $s): bool => ! (bool) ($s['activo'] ?? false)))
        : [];
    $auditoria = (array) ($analitica['auditoria'] ?? []);
    $moraConteos = (array) ($analitica['mora_antiguedad']['conteos'] ?? [
        'todos' => 0,
        'rango_1_15' => 0,
        'rango_16_30' => 0,
        'rango_30_mas' => 0,
    ]);

    // Sparkline SVG (actual vs anterior)
    $sparkActual = array_values(array_map('intval', (array) ($kpiIngresos['sparkline'] ?? [])));
    $sparkAnterior = array_values(array_map('intval', (array) ($kpiIngresos['sparkline_anterior'] ?? [])));
    $sparkAll = array_merge($sparkActual, $sparkAnterior, [1]);
    $sparkMax = max(1, max($sparkAll));
    $sparkCount = max(count($sparkActual), count($sparkAnterior), 2);
    $sparkW = 84;
    $sparkH = 28;
    $sparkPad = 2.5;

    $construirPuntosSpark = static function (array $serie) use ($sparkMax, $sparkCount, $sparkW, $sparkH, $sparkPad): string {
        if ($serie === []) {
            return '';
        }
        $n = count($serie);
        $puntos = [];
        foreach ($serie as $i => $v) {
            $x = $n === 1 ? $sparkW / 2 : $sparkPad + (($sparkW - ($sparkPad * 2)) * ($i / max(1, $sparkCount - 1)));
            $y = ($sparkH - $sparkPad) - (($sparkH - ($sparkPad * 2)) * (max(0, $v) / $sparkMax));
            $puntos[] = round($x, 1).','.round($y, 1);
        }
        return implode(' ', $puntos);
    };

    $puntosActual = $construirPuntosSpark($sparkActual);
    $puntosAnterior = $construirPuntosSpark($sparkAnterior);
    $areaActual = $puntosActual !== ''
        ? $puntosActual.' '.round($sparkPad + (($sparkW - ($sparkPad * 2)) * (max(0, count($sparkActual) - 1) / max(1, $sparkCount - 1))), 1).','.($sparkH - $sparkPad).' '.$sparkPad.','.($sparkH - $sparkPad)
        : '';

    $varPct = (float) ($kpiIngresos['variacion_porcentaje'] ?? 0);
    $varTendencia = (string) ($kpiIngresos['variacion_tendencia'] ?? 'igual');
    $varClase = $varTendencia === 'alza'
        ? 'bg-emerald-50 text-emerald-700'
        : ($varTendencia === 'baja'
            ? 'bg-rose-50 text-rose-700'
            : 'bg-slate-100 text-slate-600');
    $sparkStroke = $varTendencia === 'alza'
        ? '#10B981'
        : ($varTendencia === 'baja' ? '#F43F5E' : '#2563EB');
    $varPrefijo = $varPct > 0 ? '+' : '';

    // Donut SVG (grueso con etiquetas % dentro de cada arco)
    $donutRadio = 36;
    $donutStroke = 22;
    $donutCirc = 2 * M_PI * $donutRadio;
    $donutOffset = 0.0;
    $donutAcumuladoFrac = 0.0;
    $donutSuma = 0;
    $donutActivosCount = 0;
    foreach ($distribucionLista as $itemDist) {
        $val = (int) ($itemDist['total'] ?? 0);
        if ($val > 0) {
            $donutSuma += $val;
            $donutActivosCount++;
        }
    }
    $donutGap = $donutActivosCount > 1 ? 1.2 : 0.0;
    $donutSegmentos = [];
    if ($donutSuma > 0) {
        foreach ($distribucionLista as $itemDist) {
            $val = (int) ($itemDist['total'] ?? 0);
            if ($val <= 0) {
                continue;
            }
            $fraccion = $val / $donutSuma;
            $porcentajeArco = $fraccion * 100;
            $longitud = $fraccion * $donutCirc;
            $longitudVisible = max(0.0, $longitud - $donutGap);
            $midFrac = $donutAcumuladoFrac + ($fraccion / 2);
            $midRad = (($midFrac * 360) - 90) * (M_PI / 180);
            $labelX = 50 + ($donutRadio * cos($midRad));
            $labelY = 50 + ($donutRadio * sin($midRad));

            $donutSegmentos[] = [
                'color' => (string) ($itemDist['color'] ?? '#64748B'),
                'dasharray' => number_format($longitudVisible, 2, '.', '').' '.number_format($donutCirc, 2, '.', ''),
                'dashoffset' => number_format(-$donutOffset, 2, '.', ''),
                'etiqueta' => (string) ($itemDist['etiqueta'] ?? ''),
                'total' => $val,
                'porcentaje' => $porcentajeArco,
                'label_x' => number_format($labelX, 2, '.', ''),
                'label_y' => number_format($labelY, 2, '.', ''),
            ];
            $donutOffset += $longitud;
            $donutAcumuladoFrac += $fraccion;
        }
    }

    // Escala de gráfico de evolución
    $maxEvolucion = 1;
    foreach ($evolucionItems as $ev) {
        $maxEvolucion = max($maxEvolucion, (int) ($ev['recaudado'] ?? 0), (int) ($ev['proyectado'] ?? 0));
    }
    $escalaEvolucion = $maxEvolucion > 1 ? $maxEvolucion * 1.18 : 1;

    // Puntos para línea de cumplimiento (%) en vista mensual
    $puntosCumplimiento = [];
    if ($evolucionModo === 'mensual' && count($evolucionItems) > 0) {
        $totalCols = count($evolucionItems);
        foreach ($evolucionItems as $idx => $ev) {
            $xPct = (($idx + 0.5) / $totalCols) * 100;
            $pct = max(0, min(100, (float) ($ev['cumplimiento_pct'] ?? 0)));
            $yPct = 100 - $pct;
            $puntosCumplimiento[] = [
                'x' => round($xPct, 2),
                'y' => round($yPct, 2),
                'pct' => $pct,
            ];
        }
    }

    // Máximo para barras horizontales de grupos
    $maxGrupoTotal = 1;
    foreach ($gruposResumen as $grp) {
        $maxGrupoTotal = max($maxGrupoTotal, (int) ($grp['recaudado'] ?? 0) + (int) ($grp['cartera'] ?? 0));
    }

    $semanasDelMes = (array) ($analitica['semanas_mes'] ?? []);
    $tieneRutaCobros = Route::has('docente.cobros-pagos');

    $conceptosOpciones = [
        'todos' => 'Todos los conceptos',
        TarifaCobro::TIPO_MENSUALIDAD => 'Mensualidades',
        TarifaCobro::TIPO_MATRICULA => 'Matrículas',
        TarifaCobro::TIPO_PAGO_CONTADO => 'Pago de contado',
        TarifaCobro::TIPO_DIPLOMADO => 'Diplomados',
        TarifaCobro::TIPO_DERECHOS_GRADO => 'Derechos de Grado',
        TarifaCobro::TIPO_OTRO => 'Otros',
    ];

    $mesesBaseComp = [];
    $mesesCompComp = [];
    foreach ($semestres as $semOpt) {
        if (($semOpt['clave'] ?? '') === $compSemestreBase) {
            $mesesBaseComp = (array) ($semOpt['meses'] ?? []);
        }
        if (($semOpt['clave'] ?? '') === $compSemestreComparativo) {
            $mesesCompComp = (array) ($semOpt['meses'] ?? []);
        }
    }
@endphp

<div
    class="mx-auto max-w-7xl space-y-5"
    @keydown.escape.window="$wire.cerrarModalSuperior()"
>
    {{-- ================================================================
         ENCABEZADO (sin breadcrumb)
    ================================================================= --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div class="min-w-0 flex-1 space-y-1">
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                Control Financiero y Analítica
            </h1>
            <p class="text-sm text-slate-500">
                Monitoreo de ingresos, arqueo de caja, vencimientos próximos y cartera en mora.
            </p>
        </div>

        <div class="flex shrink-0 flex-nowrap items-center gap-2 overflow-x-auto pb-1 lg:pb-0">
            {{-- Selector de ciclo/semestre con ícono calendario --}}
            <div class="relative inline-flex shrink-0 items-center">
                <svg class="pointer-events-none absolute left-3 h-4 w-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                </svg>
                <select
                    wire:model.live="semestreSeleccionado"
                    @disabled(! $cobrosModuloActivo)
                    aria-label="Seleccionar ciclo o semestre financiero"
                    class="h-10 appearance-none rounded-xl border border-slate-200 bg-white pl-9 pr-8 text-xs font-semibold text-slate-700 shadow-sm transition hover:border-slate-300 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400 disabled:opacity-70 sm:text-sm"
                >
                    @if (! $cobrosModuloActivo)
                        <option value="">Cobros desactivado</option>
                    @elseif ($usaCiclosConfigurados)
                        @if ($ciclosActivosSelect !== [])
                            <optgroup label="Ciclos activos">
                                @foreach ($ciclosActivosSelect as $sem)
                                    <option value="{{ $sem['clave'] }}">{{ $sem['etiqueta'] }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if ($ciclosDesactivadosSelect !== [])
                            <optgroup label="Ciclos desactivados (histórico)">
                                @foreach ($ciclosDesactivadosSelect as $sem)
                                    <option value="{{ $sem['clave'] }}">{{ $sem['etiqueta'] }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                    @else
                        @foreach ($semestres as $sem)
                            <option value="{{ $sem['clave'] }}">{{ $sem['etiqueta'] }}</option>
                        @endforeach
                    @endif
                </select>
                <svg class="pointer-events-none absolute right-2.5 h-4 w-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="6 9 12 15 18 9"/>
                </svg>
            </div>

            {{-- Botón Resumir con IA (robot/agent face exacto de asistente-ia.blade.php) --}}
            <button
                type="button"
                wire:click="abrirResumenIa"
                @disabled(! $cobrosModuloActivo)
                wire:loading.attr="disabled"
                wire:target="abrirResumenIa"
                class="inline-flex h-10 shrink-0 items-center gap-2 whitespace-nowrap rounded-xl border border-violet-200 bg-violet-50 px-3.5 text-xs font-semibold text-violet-700 shadow-sm transition hover:bg-violet-100 focus:outline-none focus:ring-2 focus:ring-violet-300 disabled:cursor-not-allowed disabled:opacity-50 sm:text-sm"
            >
                <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true" wire:loading.remove wire:target="abrirResumenIa">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m-4 4h8a4 4 0 014 4v3a4 4 0 01-4 4H8a4 4 0 01-4-4v-3a4 4 0 014-4z" />
                    <circle cx="9.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
                    <circle cx="14.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 16.5h5" />
                </svg>
                <svg class="h-4 w-4 shrink-0 animate-spin" viewBox="0 0 24 24" fill="none" wire:loading wire:target="abrirResumenIa" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"/>
                </svg>
                <span wire:loading.remove wire:target="abrirResumenIa">Resumir con IA</span>
                <span wire:loading wire:target="abrirResumenIa">Analizando…</span>
            </button>

            {{-- Botón Generar Informe --}}
            <button
                type="button"
                wire:click="abrirModalInforme"
                @disabled(! $cobrosModuloActivo)
                class="inline-flex h-10 shrink-0 items-center gap-2 whitespace-nowrap rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 shadow-sm transition hover:border-slate-300 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300 disabled:cursor-not-allowed disabled:opacity-50 sm:text-sm"
            >
                <svg class="h-4 w-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                    <polyline points="7 10 12 15 17 10"/>
                    <line x1="12" y1="15" x2="12" y2="3"/>
                </svg>
                <span>Generar Informe</span>
            </button>

            {{-- Botón Comparar Semestres --}}
            <button
                type="button"
                wire:click="abrirModalComparar"
                @disabled(! $cobrosModuloActivo)
                class="inline-flex h-10 shrink-0 items-center gap-2 whitespace-nowrap rounded-xl bg-[#2563EB] px-3.5 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-[#2563EB]/40 disabled:cursor-not-allowed disabled:opacity-50 sm:text-sm"
            >
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="18" y1="20" x2="18" y2="10"/>
                    <line x1="12" y1="20" x2="12" y2="4"/>
                    <line x1="6" y1="20" x2="6" y2="14"/>
                </svg>
                <span>Comparar Semestres</span>
            </button>
        </div>
    </div>

    {{-- BANNER SI FALTAN TABLAS DE COBROS --}}
    @if (! $tablasCobrosDisponibles)
        <div class="flex flex-col gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-amber-900 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-3">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/>
                        <line x1="12" y1="9" x2="12" y2="13"/>
                        <line x1="12" y1="17" x2="12.01" y2="17"/>
                    </svg>
                </div>
                <div>
                    <p class="text-sm font-semibold">El módulo Cobros y Pagos aún no está migrado o activado</p>
                    <p class="mt-0.5 text-xs text-amber-800/90">
                        Activa y migra las tablas de Cobros y Pagos para visualizar ingresos reales, arqueo de caja, proyecciones y control de mora.
                    </p>
                </div>
            </div>
            @if ($tieneRutaCobros)
                <a
                    href="{{ route('docente.cobros-pagos') }}"
                    class="inline-flex shrink-0 items-center justify-center rounded-xl border border-amber-300 bg-white px-4 py-2 text-xs font-semibold text-amber-900 shadow-sm transition hover:bg-amber-100/70"
                >
                    Ir a Cobros y Pagos
                </a>
            @endif
        </div>
    @endif

    {{-- FLASH MESSAGES --}}
    @if (session('mensaje_analisis'))
        <div class="flex items-start gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            <svg class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10"/>
                <path d="m9 12 2 2 4-4"/>
            </svg>
            <p class="font-medium">{{ session('mensaje_analisis') }}</p>
        </div>
    @endif

    @if (session('error_analisis'))
        <div class="flex items-start gap-3 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            <svg class="mt-0.5 h-5 w-5 shrink-0 text-rose-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10"/>
                <line x1="12" y1="8" x2="12" y2="12"/>
                <line x1="12" y1="16" x2="12.01" y2="16"/>
            </svg>
            <p class="font-medium">{{ session('error_analisis') }}</p>
        </div>
    @endif

    @if ($tablasCobrosDisponibles && ! $cobrosModuloActivo)
        <div class="rounded-2xl border border-slate-200 bg-white px-6 py-12 text-center shadow-sm">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-500">
                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                </svg>
            </div>
            <h2 class="mt-4 text-lg font-bold text-slate-900">Análisis y Control desactivado</h2>
            <p class="mx-auto mt-2 max-w-lg text-sm text-slate-500">
                Este apartado depende de Cobros y Pagos. Activa primero el módulo de Cobros y Pagos para visualizar indicadores financieros, evolución de recaudo, arqueo de caja y control de cartera.
            </p>
            @if ($tieneRutaCobros)
                <a
                    href="{{ route('docente.cobros-pagos') }}"
                    class="mt-6 inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-[#2563EB] px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-[#2563EB]/40"
                >
                    <span>Ir a Cobros y Pagos</span>
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="5" y1="12" x2="19" y2="12"/>
                        <polyline points="12 5 19 12 12 19"/>
                    </svg>
                </a>
            @endif
        </div>
    @else
    {{-- INDICADOR DE FILTRO ACTIVO (mes/semana) --}}
    @if ($mesActivoInfo !== null)
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-blue-100 bg-blue-50/70 px-4 py-2.5 text-xs text-blue-900">
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-600 px-2.5 py-0.5 font-semibold text-white">
                    Vista mensual: {{ $mesActivoInfo['nombre'] }} {{ $semActual['anio'] ?? '' }}
                </span>
                @if ($semanaSeleccionada !== null)
                    <span class="inline-flex items-center rounded-full border border-blue-200 bg-white px-2.5 py-0.5 font-semibold text-blue-700">
                        Semana {{ $semanaSeleccionada }} seleccionada
                    </span>
                    <span class="text-blue-700/90">
                        Ingresos Recaudados y Arqueo reflejan la Semana {{ $semanaSeleccionada }}; Por Vencer y Cartera se mantienen mensuales.
                    </span>
                @else
                    <span class="text-blue-700/90">
                        Haz clic en una barra semanal (Sem 1–{{ count($semanasDelMes) }}) para filtrar Ingresos Recaudados y Arqueo.
                    </span>
                @endif
            </div>
            <button
                type="button"
                wire:click="volverAVistaMensual"
                class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-blue-200 bg-white px-2.5 py-1 font-semibold text-blue-700 transition hover:bg-blue-100/60"
            >
                <span aria-hidden="true">←</span>
                <span>Volver a vista mensual</span>
            </button>
        </div>
    @endif

    {{-- ================================================================
         4 TARJETAS KPI
    ================================================================= --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {{-- KPI 1: Ingresos Recaudados --}}
        <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="flex items-center justify-between gap-2">
                <p class="truncate text-xs font-semibold text-slate-700">
                    Ingresos Recaudados
                    @if ($semanaSeleccionada !== null)
                        <span class="font-normal text-blue-600">(Sem {{ $semanaSeleccionada }})</span>
                    @endif
                </p>
                <span class="inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $varClase }}" title="{{ $kpiIngresos['comparacion_etiqueta'] ?? '' }}">
                    {{ $varPrefijo }}{{ number_format($varPct, 1, ',', '.') }}%
                </span>
            </div>

            <div class="mt-2 flex items-end justify-between gap-2">
                <div class="min-w-0">
                    <p class="truncate text-xl font-bold tracking-tight text-slate-900">
                        {{ CobrosPresentacion::formatearCop((int) ($kpiIngresos['total'] ?? 0)) }}
                        <span class="text-xs font-semibold text-slate-700">COP</span>
                    </p>
                    <p class="mt-1 truncate text-[11px] text-slate-500">
                        {{ number_format((float) ($kpiIngresos['porcentaje_meta'] ?? 0), 1, ',', '.') }}% de la meta · {{ (int) ($kpiIngresos['pagos_count'] ?? 0) }} pagos
                    </p>
                </div>

                {{-- Mini SVG sparkline compacto --}}
                <svg viewBox="0 0 {{ $sparkW }} {{ $sparkH }}" class="h-7 w-[84px] shrink-0" role="img" aria-label="Tendencia de ingresos comparada con el periodo anterior">
                    @if ($areaActual !== '')
                        <polygon points="{{ $areaActual }}" fill="{{ $sparkStroke }}" fill-opacity="0.14" />
                    @endif
                    @if ($puntosAnterior !== '')
                        <polyline points="{{ $puntosAnterior }}" fill="none" stroke="#CBD5E1" stroke-width="1.2" stroke-dasharray="2.5,2" stroke-linecap="round" stroke-linejoin="round" />
                    @endif
                    @if ($puntosActual !== '')
                        <polyline points="{{ $puntosActual }}" fill="none" stroke="{{ $sparkStroke }}" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                    @endif
                </svg>
            </div>

            @if ($kpiIngresos['comparacion_vs_actual_porcentaje'] !== null)
                @php
                    $vsAct = (float) $kpiIngresos['comparacion_vs_actual_porcentaje'];
                    $vsActClass = $vsAct > 0 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : ($vsAct < 0 ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-slate-100 text-slate-600 border-slate-200');
                @endphp
                <div class="mt-2">
                    <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[10px] font-semibold {{ $vsActClass }}">
                        {{ $kpiIngresos['comparacion_vs_actual_label'] ?? 'vs mes actual' }}: {{ $vsAct > 0 ? '+' : '' }}{{ number_format($vsAct, 1, ',', '.') }}%
                    </span>
                </div>
            @endif
        </div>

        {{-- KPI 2: Por Vencer --}}
        @php
            $pctPagado = max(0, min(100, (float) ($kpiPorVencer['porcentaje_pagado'] ?? 0)));
            $pctVencer = max(0, min(100 - $pctPagado, (float) ($kpiPorVencer['porcentaje_por_vencer'] ?? 0)));
        @endphp
        <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="flex items-center justify-between gap-2">
                <p class="truncate text-xs font-semibold text-slate-700">
                    {{ $kpiPorVencer['titulo'] ?? 'Por Vencer (Próx. 15 días)' }}
                </p>
                <span class="inline-flex shrink-0 items-center rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700">
                    Proyección
                </span>
            </div>

            <div class="mt-2 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="truncate text-xl font-bold tracking-tight text-slate-900">
                        {{ CobrosPresentacion::formatearCop((int) ($kpiPorVencer['total'] ?? 0)) }}
                        <span class="text-xs font-semibold text-slate-700">COP</span>
                    </p>
                    <p class="mt-1 truncate text-[11px] text-slate-500">
                        {{ (int) ($kpiPorVencer['cuotas_count'] ?? 0) }} cuotas próximas a vencer
                    </p>
                </div>

                <div class="w-20 shrink-0 sm:w-24">
                    <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-200">
                        <div class="h-full rounded-full bg-[#2563EB] transition-all" style="width: {{ $pctPagado }}%" title="Pagado: {{ number_format($pctPagado, 1, ',', '.') }}% | Por vencer: {{ number_format($pctVencer, 1, ',', '.') }}%"></div>
                    </div>
                    <p class="mt-1 text-right text-[9.5px] font-medium text-slate-400">
                        {{ number_format($pctPagado, 1, ',', '.') }}% / {{ number_format($pctVencer, 1, ',', '.') }}%
                    </p>
                </div>
            </div>
        </div>

        {{-- KPI 3: Cartera y Mora --}}
        @php
            $estEnMora = (int) ($kpiMora['estudiantes_en_mora_count'] ?? 0);
            $pctBarraMora = max(0, min(100, (float) ($kpiMora['porcentaje_barra'] ?? 0)));
        @endphp
        <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="flex items-center justify-between gap-2">
                <p class="truncate text-xs font-semibold text-slate-700">
                    Cartera y Mora
                </p>
                <span class="inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $estEnMora > 0 ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-700' }}">
                    {{ $estEnMora }} en mora
                </span>
            </div>

            <div class="mt-2 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="truncate text-xl font-bold tracking-tight text-slate-900">
                        {{ CobrosPresentacion::formatearCop((int) ($kpiMora['total'] ?? 0)) }}
                        <span class="text-xs font-semibold text-slate-700">COP</span>
                    </p>
                    <p class="mt-1 truncate text-[11px] text-slate-500">
                        {{ (int) ($kpiMora['estudiantes_con_saldo_pendiente_count'] ?? 0) }} alumnos con saldo pendiente
                    </p>
                </div>

                <div class="w-20 shrink-0 sm:w-24">
                    <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-200">
                        <div class="h-full rounded-full bg-[#EF4444] transition-all" style="width: {{ $pctBarraMora }}%" title="Cartera vencida: {{ number_format($pctBarraMora, 1, ',', '.') }}%"></div>
                    </div>
                </div>
            </div>
        </div>

        {{-- KPI 4: Arqueo por Medio de Pago --}}
        @php
            $arqueoConDatos = array_values(array_filter($arqueoMedios, static fn (array $m): bool => (int) ($m['total'] ?? 0) > 0));
            $arqueoLeyenda = count($arqueoConDatos) > 0
                ? array_slice($arqueoConDatos, 0, 3)
                : array_slice($arqueoMedios, 0, 3);
        @endphp
        <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="flex items-center justify-between gap-2">
                <p class="truncate text-xs font-semibold text-slate-700">
                    Arqueo por Medio de Pago
                </p>
                @if ($semanaSeleccionada !== null)
                    <span class="rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-semibold text-blue-700">Sem {{ $semanaSeleccionada }}</span>
                @endif
            </div>

            {{-- Barra segmentada horizontal --}}
            <div class="mt-2.5 flex h-6 w-full gap-0.5 overflow-hidden rounded-lg bg-slate-100">
                @if (count($arqueoConDatos) > 0)
                    @foreach ($arqueoConDatos as $seg)
                        @php $segPct = max(0, (float) ($seg['porcentaje'] ?? 0)); @endphp
                        <div
                            class="flex h-full items-center justify-center text-[10px] font-bold text-white transition-all first:rounded-l-lg last:rounded-r-lg"
                            style="width: {{ $segPct }}%; background-color: {{ $seg['color'] ?? '#64748B' }};"
                            title="{{ $seg['etiqueta'] }}: {{ CobrosPresentacion::formatearCop((int) $seg['total']) }} ({{ number_format($segPct, 1, ',', '.') }}%)"
                        >
                            @if ($segPct >= 10)
                                {{ number_format($segPct, 0) }}%
                            @endif
                        </div>
                    @endforeach
                @else
                    <div class="flex h-full w-full items-center justify-center text-[10px] font-medium text-slate-400">
                        Sin pagos en el período
                    </div>
                @endif
            </div>

            {{-- Leyenda horizontal compacta (2 líneas por medio) --}}
            <div class="mt-2.5 grid grid-cols-3 gap-1.5">
                @foreach ($arqueoLeyenda as $medio)
                    @php $mPct = (float) ($medio['porcentaje'] ?? 0); @endphp
                    <div class="min-w-0" title="{{ $medio['etiqueta'] }}: {{ CobrosPresentacion::formatearCop((int) ($medio['total'] ?? 0)) }} ({{ number_format($mPct, 1, ',', '.') }}%)">
                        <div class="flex items-center gap-1 text-[10px] text-slate-600">
                            <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background-color: {{ $medio['color'] ?? '#64748B' }};"></span>
                            <span class="truncate">{{ $medio['etiqueta'] }}</span>
                        </div>
                        <p class="mt-0.5 truncate pl-2.5 text-[10.5px]">
                            <span class="font-bold text-slate-800">{{ CobrosPresentacion::formatearCopCorto((int) ($medio['total'] ?? 0)) }}</span>
                            <span class="text-slate-400">({{ number_format($mPct, 0) }}%)</span>
                        </p>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- ================================================================
         FILA CENTRAL: Evolución (7 cols) + Distribución Donut (5 cols)
    ================================================================= --}}
    <div class="grid grid-cols-1 gap-5 xl:grid-cols-12">
        {{-- IZQUIERDA: Evolución Mensual / Semanal --}}
        <div class="flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm xl:col-span-7">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">
                        {{ $evolucion['titulo'] ?? 'Evolución Mensual (Recaudado vs. Proyectado)' }}
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        @if ($evolucionModo === 'mensual')
                            Comparativa mensual de ingresos frente a meta presupuestada
                        @else
                            Haz clic en una semana para filtrar Ingresos Recaudados y Arqueo.
                        @endif
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if ($evolucionModo === 'semanal')
                        <button
                            type="button"
                            wire:click="volverAVistaMensual"
                            class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                        >
                            <span aria-hidden="true">←</span>
                            <span>Volver a vista mensual</span>
                        </button>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-medium text-slate-600">
                            <svg class="h-3.5 w-3.5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10"/>
                                <line x1="12" y1="16" x2="12" y2="12"/>
                                <line x1="12" y1="8" x2="12.01" y2="8"/>
                            </svg>
                            <span>Clic en barra para filtrar</span>
                        </span>
                    @endif
                </div>
            </div>

            {{-- Leyenda alineada a la izquierda --}}
            <div class="mt-3 flex flex-wrap items-center gap-4 text-[11px] font-medium text-slate-600">
                <span class="inline-flex items-center gap-1.5">
                    <span class="h-2.5 w-2.5 rounded-full bg-[#2563EB]"></span>
                    Recaudado ($)
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span class="h-2.5 w-2.5 rounded-full bg-slate-300"></span>
                    {{ $evolucionModo === 'semanal' ? 'Meta Mes ($)' : 'Proyectado ($)' }}
                </span>
                @if ($evolucionModo === 'mensual')
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-0.5 w-3.5 rounded-full bg-amber-500"></span>
                        Cumplimiento (%)
                    </span>
                @endif
            </div>

            {{-- Gráfico de barras HTML + línea SVG cumplimiento (sin columna pesada de eje Y) --}}
            <div class="mt-4 flex-1">
                <div class="relative h-60 w-full">
                    {{-- Líneas guía horizontales sutiles --}}
                    <div class="pointer-events-none absolute inset-x-0 top-5 bottom-8 flex flex-col justify-between">
                        @for ($g = 4; $g >= 0; $g--)
                            <div class="h-px w-full border-b {{ $g === 0 ? 'border-slate-200' : 'border-dashed border-slate-100' }}"></div>
                        @endfor
                    </div>

                    {{-- Área de barras --}}
                    <div class="absolute inset-x-0 top-0 bottom-8 flex items-end gap-2 px-1">
                        {{-- Línea de cumplimiento (%) en modo mensual --}}
                        @if ($evolucionModo === 'mensual' && count($puntosCumplimiento) > 1)
                            <svg class="pointer-events-none absolute inset-x-0 top-5 bottom-0 h-[calc(100%-1.25rem)] w-full overflow-visible" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                                <polyline
                                    points="{{ implode(' ', array_map(static fn (array $p): string => $p['x'].','.$p['y'], $puntosCumplimiento)) }}"
                                    fill="none"
                                    stroke="#F59E0B"
                                    stroke-width="2"
                                    vector-effect="non-scaling-stroke"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                />
                            </svg>
                        @endif

                        @foreach ($evolucionItems as $ev)
                            @php
                                $recVal = (int) ($ev['recaudado'] ?? 0);
                                $proyVal = (int) ($ev['proyectado'] ?? 0);
                                $altRec = $recVal > 0 ? max(4, round(($recVal / $escalaEvolucion) * 100, 1)) : 0;
                                $altProy = $proyVal > 0 ? max(4, round(($proyVal / $escalaEvolucion) * 100, 1)) : 0;
                                $esMetaFinal = (bool) ($ev['es_meta_final'] ?? false);
                                $esActivo = (bool) ($ev['activo'] ?? false);
                                $semanaNumItem = (! $esMetaFinal && $evolucionModo === 'semanal')
                                    ? (int) str_replace('sem-', '', (string) ($ev['clave'] ?? ''))
                                    : 0;
                            @endphp

                            <div class="relative flex h-full min-w-0 flex-1 flex-col items-center justify-end">
                                @if ($evolucionModo === 'mensual')
                                    <button
                                        type="button"
                                        wire:click="seleccionarMes('{{ $ev['clave'] }}')"
                                        title="Ver semanas de {{ $ev['etiqueta'] }} — Recaudado: {{ CobrosPresentacion::formatearCop($recVal) }} | Proyectado: {{ CobrosPresentacion::formatearCop($proyVal) }} ({{ number_format((float) ($ev['cumplimiento_pct'] ?? 0), 1, ',', '.') }}%)"
                                        class="group flex h-full w-full items-end justify-center gap-1 rounded-lg px-0.5 pt-5 transition hover:bg-blue-50/50 focus:outline-none focus:ring-2 focus:ring-[#2563EB]/30"
                                    >
                                        <div class="flex h-full w-1/2 max-w-[30px] flex-col items-center justify-end">
                                            <span class="mb-1 whitespace-nowrap text-[9.5px] font-semibold text-slate-700">
                                                {{ CobrosPresentacion::formatearCopCorto($recVal) }}
                                            </span>
                                            <div
                                                class="w-full rounded-t-md bg-[#2563EB] transition-all group-hover:bg-blue-700"
                                                style="height: {{ $altRec }}%;"
                                            ></div>
                                        </div>
                                        <div class="flex h-full w-1/2 max-w-[30px] flex-col items-center justify-end">
                                            <span class="mb-1 whitespace-nowrap text-[9.5px] font-medium text-slate-500">
                                                {{ CobrosPresentacion::formatearCopCorto($proyVal) }}
                                            </span>
                                            <div
                                                class="w-full rounded-t-md bg-slate-300/80 transition-all group-hover:bg-slate-400/80"
                                                style="height: {{ $altProy }}%;"
                                            ></div>
                                        </div>
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="seleccionarMes('{{ $ev['clave'] }}')"
                                        class="absolute -bottom-7 rounded-md px-2 py-0.5 text-xs font-medium text-slate-600 transition hover:bg-blue-50 hover:text-[#2563EB]"
                                    >
                                        {{ $ev['etiqueta'] }}
                                    </button>
                                @elseif ($esMetaFinal)
                                    <div
                                        class="flex h-full w-full flex-col items-center justify-end px-1 pt-5"
                                        title="Meta del mes: {{ CobrosPresentacion::formatearCop($proyVal) }} | Cumplimiento: {{ number_format((float) ($ev['cumplimiento_pct'] ?? 0), 1, ',', '.') }}%"
                                    >
                                        <span class="mb-1 whitespace-nowrap text-[10px] font-semibold text-slate-500">
                                            {{ CobrosPresentacion::formatearCopCorto($proyVal) }}
                                        </span>
                                        <div class="w-full max-w-[42px] rounded-t-md bg-slate-300" style="height: {{ $altProy }}%;"></div>
                                    </div>
                                    <span class="absolute -bottom-7 whitespace-nowrap text-[11px] font-semibold text-slate-500">
                                        {{ $ev['etiqueta'] }}
                                    </span>
                                @else
                                    <button
                                        type="button"
                                        wire:click="seleccionarSemana({{ $semanaNumItem }})"
                                        title="Filtrar por {{ $ev['etiqueta'] }} — Recaudado: {{ CobrosPresentacion::formatearCop($recVal) }}"
                                        class="group flex h-full w-full flex-col items-center justify-end rounded-lg px-1 pt-5 transition focus:outline-none focus:ring-2 focus:ring-[#2563EB]/40 {{ $esActivo ? 'bg-blue-50/80 ring-2 ring-[#2563EB]/40' : 'hover:bg-slate-50' }}"
                                    >
                                        <span class="mb-1 whitespace-nowrap text-[10px] font-semibold {{ $esActivo ? 'text-[#2563EB]' : 'text-slate-700' }}">
                                            {{ CobrosPresentacion::formatearCopCorto($recVal) }}
                                        </span>
                                        <div
                                            class="w-full max-w-[42px] rounded-t-md transition-all {{ $esActivo ? 'bg-[#1D4ED8]' : 'bg-[#2563EB] group-hover:bg-blue-700' }}"
                                            style="height: {{ $altRec }}%;"
                                        ></div>
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="seleccionarSemana({{ $semanaNumItem }})"
                                        class="absolute -bottom-7 rounded-md px-2 py-0.5 text-xs font-semibold transition {{ $esActivo ? 'bg-[#2563EB] text-white' : 'text-slate-600 hover:bg-blue-50 hover:text-[#2563EB]' }}"
                                    >
                                        {{ $ev['etiqueta'] }}
                                    </button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- DERECHA: Distribución de Ingresos (Donut SVG grueso lado a lado) --}}
        <div class="flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm xl:col-span-5">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">
                        Distribución de Ingresos
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        {{ $distribucionModo === 'medio' ? 'Porcentaje de recaudo por medio de pago' : 'Porcentaje de recaudo por tipo de cobro' }}
                    </p>
                </div>
                <div class="inline-flex shrink-0 rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-[11px] font-semibold">
                    <button
                        type="button"
                        wire:click="cambiarDistribucionModo('concepto')"
                        class="rounded-md px-2.5 py-1 transition {{ $distribucionModo === 'concepto' ? 'bg-[#2563EB] text-white shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        Por Concepto
                    </button>
                    <button
                        type="button"
                        wire:click="cambiarDistribucionModo('medio')"
                        class="rounded-md px-2.5 py-1 transition {{ $distribucionModo === 'medio' ? 'bg-[#2563EB] text-white shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        Por Medio
                    </button>
                </div>
            </div>

            <div class="mt-5 flex flex-1 flex-col items-center justify-center gap-6 sm:flex-row">
                {{-- Donut grueso con porcentajes blancos sobre cada arco --}}
                <div class="relative h-48 w-48 shrink-0">
                    <svg viewBox="0 0 100 100" class="h-full w-full" role="img" aria-label="Distribución de ingresos">
                        <g transform="rotate(-90 50 50)">
                            <circle cx="50" cy="50" r="{{ $donutRadio }}" fill="none" stroke="#F1F5F9" stroke-width="{{ $donutStroke }}" />
                            @foreach ($donutSegmentos as $seg)
                                <circle
                                    cx="50"
                                    cy="50"
                                    r="{{ $donutRadio }}"
                                    fill="none"
                                    stroke="{{ $seg['color'] }}"
                                    stroke-width="{{ $donutStroke }}"
                                    stroke-dasharray="{{ $seg['dasharray'] }}"
                                    stroke-dashoffset="{{ $seg['dashoffset'] }}"
                                >
                                    <title>{{ $seg['etiqueta'] }}: {{ CobrosPresentacion::formatearCop($seg['total']) }} ({{ number_format($seg['porcentaje'], 1, ',', '.') }}%)</title>
                                </circle>
                            @endforeach
                        </g>
                        @foreach ($donutSegmentos as $seg)
                            @if ($seg['porcentaje'] >= 5)
                                <text
                                    x="{{ $seg['label_x'] }}"
                                    y="{{ $seg['label_y'] }}"
                                    fill="#FFFFFF"
                                    font-size="6.4"
                                    font-weight="700"
                                    text-anchor="middle"
                                    dominant-baseline="central"
                                    class="pointer-events-none select-none"
                                >{{ number_format($seg['porcentaje'], 1) }}%</text>
                            @endif
                        @endforeach
                    </svg>
                    @if ($donutSuma <= 0)
                        <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                            <span class="text-lg font-bold text-slate-400">0%</span>
                        </div>
                    @endif
                </div>

                {{-- Leyenda vertical a la derecha --}}
                <div class="w-full flex-1 space-y-2.5">
                    @foreach ($distribucionLista as $itemDist)
                        <div class="flex items-center justify-between gap-3 text-xs" title="{{ $itemDist['etiqueta'] }}: {{ CobrosPresentacion::formatearCop((int) ($itemDist['total'] ?? 0)) }} ({{ number_format((float) ($itemDist['porcentaje'] ?? 0), 1, ',', '.') }}%)">
                            <span class="flex min-w-0 items-center gap-2 text-slate-700">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: {{ $itemDist['color'] ?? '#64748B' }};"></span>
                                <span class="truncate font-medium">{{ $itemDist['etiqueta'] }}</span>
                            </span>
                            <span class="shrink-0 font-bold text-slate-900">
                                {{ CobrosPresentacion::formatearCopCorto((int) ($itemDist['total'] ?? 0)) }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- ================================================================
         FILA INFERIOR: Grupos (5 cols) + Cartera y Mora (7 cols)
    ================================================================= --}}
    <div class="grid grid-cols-1 gap-5 xl:grid-cols-12">
        {{-- IZQUIERDA: Recaudo y Cartera por Grupo --}}
        <div class="flex flex-col rounded-2xl border border-slate-200 bg-white shadow-sm xl:col-span-5">
            <div class="space-y-3 px-5 pt-5 pb-3">
                <h2 class="text-base font-bold text-slate-900">Recaudo y Cartera por Grupo</h2>

                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                    <select
                        wire:model.live="gruposFiltroAnio"
                        aria-label="Filtrar grupos por año"
                        class="h-8 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-700 transition focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                    >
                        <option value="todos">Todos los años</option>
                        @foreach ($gruposAniosOpciones as $anioOpt)
                            <option value="{{ $anioOpt }}">{{ $anioOpt }}</option>
                        @endforeach
                    </select>

                    <select
                        wire:model.live="gruposFiltroCiclo"
                        aria-label="Filtrar grupos por ciclo"
                        class="h-8 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-700 transition focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                    >
                        <option value="todos">Todos los ciclos</option>
                        @if ($gruposTienePeriodos)
                            @foreach ($gruposCiclosOpciones as $cicloOpt)
                                <option value="{{ $cicloOpt['clave'] }}">{{ $cicloOpt['etiqueta'] }}</option>
                            @endforeach
                        @endif
                    </select>

                    <select
                        disabled
                        aria-disabled="true"
                        aria-label="Filtrar grupos por semestre del estudiante (próximamente)"
                        title="Disponible próximamente cuando se implemente semestre del estudiante"
                        class="h-8 cursor-not-allowed rounded-lg border border-slate-200 bg-slate-100 px-2.5 text-xs font-medium text-slate-400 opacity-75"
                    >
                        <option value="">Semestre estudiante (Próx.)</option>
                    </select>
                </div>
            </div>

            <div class="flex-1 space-y-4 px-5 pb-3">
                @forelse ($gruposResumen as $grp)
                    @php
                        $gRec = (int) ($grp['recaudado'] ?? 0);
                        $gCar = (int) ($grp['cartera'] ?? 0);
                        $pctRecBar = $maxGrupoTotal > 0 ? round(($gRec / $maxGrupoTotal) * 80, 1) : 0;
                        $pctCarBar = $maxGrupoTotal > 0 ? round(($gCar / $maxGrupoTotal) * 80, 1) : 0;
                    @endphp
                    <div class="space-y-1.5" title="{{ $grp['nombre'] }} — {{ (int) ($grp['estudiantes_count'] ?? 0) }} estudiante(s) · Puntualidad {{ number_format((float) ($grp['puntualidad_pct'] ?? 0), 1, ',', '.') }}%">
                        <div class="flex items-center justify-between gap-2">
                            <p class="truncate text-xs font-semibold text-slate-800">
                                {{ $grp['nombre'] }}
                            </p>
                            @if ($gruposFiltroCiclo === 'todos' && ! empty($grp['ciclo_etiqueta']))
                                <span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600">
                                    {{ $grp['ciclo_etiqueta'] }}
                                </span>
                            @endif
                        </div>
                        <div class="flex items-center gap-1.5">
                            @if ($gRec > 0)
                                <div
                                    class="flex h-6 shrink-0 items-center justify-center rounded-md bg-[#2563EB] px-1.5 transition-all"
                                    style="width: {{ max(6, $pctRecBar) }}%"
                                    title="Recaudado: {{ CobrosPresentacion::formatearCop($gRec) }}"
                                >
                                    @if ($pctRecBar >= 18)
                                        <span class="truncate text-[11px] font-bold text-white">{{ CobrosPresentacion::formatearCopCorto($gRec) }}</span>
                                    @endif
                                </div>
                                @if ($pctRecBar < 18)
                                    <span class="shrink-0 text-[11px] font-semibold text-[#2563EB]">{{ CobrosPresentacion::formatearCopCorto($gRec) }}</span>
                                @endif
                            @endif

                            @if ($gCar > 0)
                                <div
                                    class="h-6 shrink-0 rounded-md bg-amber-400 transition-all"
                                    style="width: {{ max(3, $pctCarBar) }}%"
                                    title="Cartera en mora: {{ CobrosPresentacion::formatearCop($gCar) }}"
                                ></div>
                                <span class="shrink-0 text-[11px] font-semibold text-amber-600">{{ CobrosPresentacion::formatearCopCorto($gCar) }}</span>
                            @endif

                            @if ($gRec <= 0 && $gCar <= 0)
                                <div class="h-6 w-full rounded-md bg-slate-100"></div>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="rounded-xl border border-dashed border-slate-200 px-4 py-8 text-center text-xs text-slate-500">
                        No hay grupos registrados para mostrar desempeño financiero.
                    </div>
                @endforelse
            </div>

            {{-- Footer Auditoría de caja --}}
            <button
                type="button"
                wire:click="abrirModalInforme(true)"
                class="mx-5 mt-2 mb-4 flex items-center justify-between gap-2 rounded-xl border border-slate-200/80 bg-slate-50 px-3.5 py-2.5 text-left text-xs text-slate-600 transition hover:border-blue-200 hover:bg-blue-50/70 hover:text-[#2563EB]"
            >
                <span class="flex min-w-0 items-center gap-2">
                    <svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                        <line x1="16" y1="13" x2="8" y2="13"/>
                        <line x1="16" y1="17" x2="8" y2="17"/>
                    </svg>
                    <span class="truncate">
                        <strong class="font-semibold text-slate-800">Auditoría de caja:</strong>
                        {{ (int) ($auditoria['descuentos_count'] ?? 0) }} descuentos ·
                        {{ (int) ($auditoria['becas_count'] ?? 0) }} becas ·
                        {{ (int) ($auditoria['abonos_count'] ?? 0) }} abonos
                    </span>
                </span>
                <svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="5" y1="12" x2="19" y2="12"/>
                    <polyline points="12 5 19 12 12 19"/>
                </svg>
            </button>
        </div>

        {{-- DERECHA: Control de Cartera y Mora por Antigüedad --}}
        <div class="flex flex-col rounded-2xl border border-slate-200 bg-white shadow-sm xl:col-span-7">
            <div class="space-y-3 border-b border-slate-100 px-5 pt-5 pb-3.5">
                <h2 class="text-base font-bold text-slate-900">Control de Cartera y Mora por Antigüedad</h2>

                <div class="flex flex-wrap items-center gap-2">
                    @php
                        $filtrosMora = [
                            'todos' => 'Todos ('.(int) ($moraConteos['todos'] ?? 0).')',
                            '1_15' => '1–15 días ('.(int) ($moraConteos['rango_1_15'] ?? 0).')',
                            '16_30' => '16–30 días ('.(int) ($moraConteos['rango_16_30'] ?? 0).')',
                            '30_mas' => '+30 días ('.(int) ($moraConteos['rango_30_mas'] ?? 0).')',
                        ];
                    @endphp
                    @foreach ($filtrosMora as $clave => $etiqueta)
                        <button
                            type="button"
                            wire:click="cambiarFiltroMoraRango('{{ $clave }}')"
                            class="rounded-full px-3 py-1 text-[11px] font-semibold transition {{ $filtroMoraRango === $clave ? 'bg-[#2563EB] text-white shadow-sm' : 'border border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100' }}"
                        >
                            {{ $etiqueta }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="max-h-[380px] flex-1 divide-y divide-slate-100 overflow-y-auto">
                @forelse ($moraItemsFiltrados as $item)
                    @php
                        $diasMora = (int) ($item['dias_mora'] ?? 0);
                        $badgeDiasClase = $diasMora > 30
                            ? 'bg-rose-50 text-rose-600'
                            : ($diasMora > 15
                                ? 'bg-orange-50 text-orange-600'
                                : 'bg-rose-50/70 text-rose-600');
                    @endphp
                    <div class="flex flex-col gap-2.5 px-5 py-3 transition hover:bg-slate-50/70 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex min-w-0 flex-1 items-center gap-3">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $item['color_avatar'] ?? 'bg-blue-100 text-blue-700' }}">
                                {{ $item['iniciales'] ?? 'E' }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[13px] font-semibold text-slate-900">
                                    {{ $item['estudiante_nombre'] }}
                                </p>
                                <p class="truncate text-[11px] text-slate-500">
                                    {{ ($item['estudiante_carrera'] ?? '') !== '' ? $item['estudiante_carrera'].' · ' : '' }}{{ $item['grupo_nombre'] }}
                                </p>
                            </div>
                            <p class="hidden max-w-[130px] truncate text-xs text-slate-600 lg:block" title="{{ $item['concepto'] }}">
                                {{ $item['concepto'] }}
                            </p>
                        </div>

                        <div class="flex shrink-0 flex-wrap items-center gap-2 sm:flex-nowrap">
                            <span class="whitespace-nowrap text-xs font-bold text-slate-800">
                                Debe {{ CobrosPresentacion::formatearCop((int) ($item['saldo'] ?? 0)) }}
                            </span>
                            <span class="inline-flex whitespace-nowrap items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $badgeDiasClase }}">
                                {{ $diasMora }} día{{ $diasMora === 1 ? '' : 's' }}
                            </span>

                            @if ($tieneRutaCobros)
                                <a
                                    href="{{ route('docente.cobros-pagos', ['pagar_estudiante' => $item['estudiante_id'], 'cobro' => $item['cobro_id']]) }}"
                                    class="inline-flex h-7 items-center rounded-lg bg-blue-50 px-2.5 text-xs font-semibold text-[#2563EB] transition hover:bg-blue-100"
                                >
                                    Pagar
                                </a>
                            @endif

                            <button
                                type="button"
                                wire:click="recordarPago({{ (int) $item['cobro_id'] }})"
                                wire:loading.attr="disabled"
                                wire:target="recordarPago({{ (int) $item['cobro_id'] }})"
                                class="inline-flex h-7 items-center rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-700 transition hover:border-slate-300 hover:bg-slate-50 disabled:opacity-60"
                            >
                                Recordar
                            </button>
                        </div>
                    </div>
                @empty
                    <div class="px-5 py-12 text-center">
                        <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="m9 12 2 2 4-4"/>
                                <circle cx="12" cy="12" r="10"/>
                            </svg>
                        </div>
                        <p class="mt-3 text-sm font-semibold text-slate-800">Sin cobros vencidos en este filtro</p>
                        <p class="mt-1 text-xs text-slate-500">La cartera seleccionada está al día.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
    @endif

    {{-- ================================================================
         MODAL 1: GENERAR INFORME FINANCIERO (2 columnas)
    ================================================================= --}}
    @if ($modalInformeAbierto)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
            wire:click.self="cerrarModalInforme"
            role="dialog"
            aria-modal="true"
            aria-labelledby="titulo-modal-informe"
        >
            <div class="flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl" wire:click.stop>
                <div class="flex items-center justify-between gap-4 border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 id="titulo-modal-informe" class="text-lg font-bold text-slate-900">
                            Generar Informe Financiero
                        </h3>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Configura las secciones, el formato de exportación y consulta tu historial de informes guardados.
                        </p>
                    </div>
                    <button
                        type="button"
                        wire:click="cerrarModalInforme"
                        class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                        aria-label="Cerrar modal de informes"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>

                <div class="grid flex-1 grid-cols-1 overflow-y-auto lg:grid-cols-12">
                    {{-- Columna izquierda: Configuración --}}
                    <form wire:submit="generarInforme" class="space-y-5 p-6 lg:col-span-7">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label for="inf-semestre" class="block text-xs font-semibold text-slate-700">Semestre / Período</label>
                                <select
                                    id="inf-semestre"
                                    wire:model.live="infSemestreClave"
                                    class="mt-1 h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                >
                                    @foreach ($semestres as $sem)
                                        <option value="{{ $sem['clave'] }}">{{ $sem['etiqueta'] }} ({{ $sem['rango_etiqueta'] }})</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="inf-fecha-inicio" class="block text-xs font-semibold text-slate-700">Fecha inicial</label>
                                <input
                                    id="inf-fecha-inicio"
                                    type="date"
                                    wire:model="infFechaInicio"
                                    class="mt-1 h-10 w-full rounded-xl border border-slate-200 px-3 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                />
                                @error('infFechaInicio')
                                    <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="inf-fecha-fin" class="block text-xs font-semibold text-slate-700">Fecha final</label>
                                <input
                                    id="inf-fecha-fin"
                                    type="date"
                                    wire:model="infFechaFin"
                                    class="mt-1 h-10 w-full rounded-xl border border-slate-200 px-3 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                />
                                @error('infFechaFin')
                                    <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="inf-grupo" class="block text-xs font-semibold text-slate-700">Grupo / Curso</label>
                                <select
                                    id="inf-grupo"
                                    wire:model="infGrupoId"
                                    class="mt-1 h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                >
                                    <option value="">Todos los grupos</option>
                                    @foreach ($gruposOpciones as $grupo)
                                        <option value="{{ $grupo['id'] }}">{{ $grupo['nombre'] }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="inf-concepto" class="block text-xs font-semibold text-slate-700">Concepto de cobro</label>
                                <select
                                    id="inf-concepto"
                                    wire:model="infConceptoFiltro"
                                    class="mt-1 h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                >
                                    @foreach ($conceptosOpciones as $val => $lbl)
                                        <option value="{{ $val }}">{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- 6 Switches de secciones --}}
                        <div>
                            <p class="text-xs font-semibold text-slate-700">Secciones a incluir</p>
                            <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                                @php
                                    $switchesInforme = [
                                        ['prop' => 'infIncluirResumen', 'titulo' => 'Resumen ejecutivo y KPIs', 'sub' => 'Recaudo, metas e indicadores', 'ia' => false],
                                        ['prop' => 'infIncluirRecaudos', 'titulo' => 'Desglose de recaudos', 'sub' => 'Recibos y pagos aprobados', 'ia' => false],
                                        ['prop' => 'infIncluirCartera', 'titulo' => 'Cartera y mora', 'sub' => 'Saldos vencidos y antigüedad', 'ia' => false],
                                        ['prop' => 'infIncluirArqueo', 'titulo' => 'Arqueo de caja', 'sub' => 'Totales por medio de pago', 'ia' => false],
                                        ['prop' => 'infIncluirAuditoria', 'titulo' => 'Auditoría de caja', 'sub' => 'Descuentos, becas y abonos', 'ia' => false],
                                        ['prop' => 'infIncluirResumenIa', 'titulo' => 'Resumen con IA', 'sub' => 'Análisis ejecutivo agregado', 'ia' => true],
                                    ];
                                @endphp
                                @foreach ($switchesInforme as $sw)
                                    @php $activoSw = (bool) $this->{$sw['prop']}; @endphp
                                    <label class="flex cursor-pointer items-center justify-between gap-2 rounded-xl border px-3 py-2.5 transition {{ $activoSw ? ($sw['ia'] ? 'border-violet-200 bg-violet-50/70' : 'border-blue-200 bg-blue-50/50') : 'border-slate-200 bg-white hover:bg-slate-50' }}">
                                        <div class="flex min-w-0 items-center gap-2">
                                            @if ($sw['ia'])
                                                <svg class="h-4 w-4 shrink-0 text-violet-600" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m-4 4h8a4 4 0 014 4v3a4 4 0 01-4 4H8a4 4 0 01-4-4v-3a4 4 0 014-4z" />
                                                    <circle cx="9.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
                                                    <circle cx="14.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 16.5h5" />
                                                </svg>
                                            @endif
                                            <div class="min-w-0">
                                                <p class="truncate text-xs font-semibold text-slate-800">{{ $sw['titulo'] }}</p>
                                                <p class="truncate text-[10px] text-slate-500">{{ $sw['sub'] }}</p>
                                            </div>
                                        </div>
                                        <input
                                            type="checkbox"
                                            wire:model.live="{{ $sw['prop'] }}"
                                            class="h-4 w-4 shrink-0 rounded border-slate-300 {{ $sw['ia'] ? 'text-violet-600 focus:ring-violet-500' : 'text-[#2563EB] focus:ring-[#2563EB]' }}"
                                        />
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        {{-- 3 Tarjetas de formato --}}
                        <div>
                            <p class="text-xs font-semibold text-slate-700">Formato de archivo</p>
                            <div class="mt-2 grid grid-cols-3 gap-2.5">
                                @php
                                    $formatosCards = [
                                        ['clave' => InformeFinanciero::FORMATO_PDF, 'titulo' => 'PDF', 'desc' => 'Informe ejecutivo'],
                                        ['clave' => InformeFinanciero::FORMATO_XLSX, 'titulo' => 'Excel (.xlsx)', 'desc' => 'Libro con hojas'],
                                        ['clave' => InformeFinanciero::FORMATO_CSV, 'titulo' => 'CSV', 'desc' => 'Datos planos UTF-8'],
                                    ];
                                @endphp
                                @foreach ($formatosCards as $fmt)
                                    @php $selFmt = $infFormato === $fmt['clave']; @endphp
                                    <button
                                        type="button"
                                        wire:click="$set('infFormato', '{{ $fmt['clave'] }}')"
                                        class="rounded-xl border px-3 py-2.5 text-left transition {{ $selFmt ? 'border-[#2563EB] bg-blue-50 ring-1 ring-[#2563EB]' : 'border-slate-200 bg-white hover:border-slate-300' }}"
                                    >
                                        <p class="text-xs font-bold {{ $selFmt ? 'text-[#2563EB]' : 'text-slate-800' }}">{{ $fmt['titulo'] }}</p>
                                        <p class="mt-0.5 text-[10px] text-slate-500">{{ $fmt['desc'] }}</p>
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        {{-- Envío por correo --}}
                        <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                            <input
                                type="checkbox"
                                wire:model="infEnviarCorreo"
                                class="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#2563EB] focus:ring-[#2563EB]"
                            />
                            <span class="text-xs text-slate-700">
                                <strong class="font-semibold">Enviar copia a mi correo</strong>
                                @if ($emailDocente !== '')
                                    <span class="block text-[11px] text-slate-500">{{ $emailDocente }}</span>
                                @endif
                            </span>
                        </label>

                        <div class="flex items-center justify-end gap-2 border-t border-slate-100 pt-4">
                            <button
                                type="button"
                                wire:click="cerrarModalInforme"
                                class="inline-flex h-10 items-center rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 sm:text-sm"
                            >
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                wire:loading.attr="disabled"
                                wire:target="generarInforme"
                                @disabled(! $tablaInformesDisponible)
                                class="inline-flex h-10 items-center gap-2 rounded-xl bg-[#2563EB] px-4 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:bg-slate-300 sm:text-sm"
                            >
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                    <polyline points="7 10 12 15 17 10"/>
                                    <line x1="12" y1="15" x2="12" y2="3"/>
                                </svg>
                                <span wire:loading.remove wire:target="generarInforme">Descargar Informe</span>
                                <span wire:loading wire:target="generarInforme">Generando…</span>
                            </button>
                        </div>
                    </form>

                    {{-- Columna derecha: Informes generados --}}
                    <div class="flex flex-col border-t border-slate-100 bg-slate-50/70 p-6 lg:col-span-5 lg:border-l lg:border-t-0">
                        <div class="flex items-center justify-between gap-2">
                            <h4 class="text-sm font-bold text-slate-900">Informes generados</h4>
                            <span class="rounded-full border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                                {{ count($informesGuardados) }}
                            </span>
                        </div>
                        <p class="mt-0.5 text-[11px] text-slate-500">
                            Aquí se guardan tanto los informes manuales como los resúmenes generados con IA.
                        </p>

                        @if (! $tablaInformesDisponible)
                            <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-800">
                                <p class="font-semibold">Historial no disponible</p>
                                <p class="mt-1 text-[11px] text-amber-700">
                                    Ejecuta la migración de la tabla <code class="rounded bg-amber-100 px-1">informes_financieros</code> para habilitar el guardado, descarga y eliminación de informes.
                                </p>
                            </div>
                        @else
                            <div class="mt-4 max-h-[430px] flex-1 space-y-2.5 overflow-y-auto pr-1">
                                @forelse ($informesGuardados as $inf)
                                    <div class="rounded-xl border border-slate-200 bg-white p-3.5 shadow-sm">
                                        <div class="flex items-start justify-between gap-2">
                                            <p class="line-clamp-2 text-xs font-bold text-slate-900">
                                                {{ $inf['titulo'] }}
                                            </p>
                                            <span class="shrink-0 rounded-full border px-2 py-0.5 text-[10px] font-bold uppercase {{ ($inf['origen'] ?? '') === InformeFinanciero::ORIGEN_IA ? 'border-violet-200 bg-violet-50 text-violet-700' : 'border-blue-200 bg-blue-50 text-blue-700' }}">
                                                {{ ($inf['origen'] ?? '') === InformeFinanciero::ORIGEN_IA ? 'IA' : 'Manual' }}
                                            </span>
                                        </div>

                                        <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[10px] text-slate-500">
                                            <span class="rounded bg-slate-100 px-1.5 py-0.5 font-bold text-slate-700">
                                                {{ $inf['formato_etiqueta'] }}
                                            </span>
                                            <span>{{ $inf['rango'] }}</span>
                                            <span>·</span>
                                            <span>{{ $inf['tamano_texto'] }}</span>
                                            @if (! empty($inf['enviado_correo']))
                                                <span class="rounded bg-emerald-50 px-1.5 py-0.5 font-semibold text-emerald-700">Enviado</span>
                                            @endif
                                        </div>
                                        <p class="mt-1 text-[10px] text-slate-400">
                                            Creado: {{ $inf['creado_en'] }}
                                        </p>

                                        <div class="mt-3 flex flex-wrap items-center gap-1.5">
                                            @if (! empty($inf['ver_url']))
                                                <a
                                                    href="{{ $inf['ver_url'] }}"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="inline-flex h-7 items-center rounded-lg border border-slate-200 bg-white px-2.5 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50"
                                                >
                                                    Ver
                                                </a>
                                            @endif
                                            @if (! empty($inf['descargar_url']))
                                                <a
                                                    href="{{ $inf['descargar_url'] }}"
                                                    class="inline-flex h-7 items-center rounded-lg border border-blue-200 bg-blue-50 px-2.5 text-[11px] font-semibold text-[#2563EB] transition hover:bg-blue-100"
                                                >
                                                    Descargar
                                                </a>
                                            @endif
                                            <button
                                                type="button"
                                                wire:click="eliminarInformeGuardado({{ (int) $inf['id'] }})"
                                                wire:confirm="¿Deseas eliminar este informe del historial?"
                                                class="ml-auto inline-flex h-7 items-center rounded-lg border border-rose-200 bg-white px-2.5 text-[11px] font-semibold text-rose-600 transition hover:bg-rose-50"
                                            >
                                                Eliminar
                                            </button>
                                        </div>
                                    </div>
                                @empty
                                    <div class="rounded-xl border border-dashed border-slate-300 bg-white/70 px-4 py-10 text-center text-xs text-slate-500">
                                        Aún no has generado informes financieros. Los que crees o resumas con IA aparecerán aquí.
                                    </div>
                                @endforelse
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- ================================================================
         MODAL 2: COMPARAR SEMESTRES FINANCIEROS
    ================================================================= --}}
    @if ($modalCompararAbierto)
        @php
            $compBase = (array) ($comparativa['base'] ?? []);
            $compObj = (array) ($comparativa['comparativo'] ?? []);
            $compKpis = (array) ($comparativa['kpis'] ?? []);
            $compEvolucion = (array) ($comparativa['evolucion_mensual'] ?? []);
            $compConceptos = (array) ($comparativa['por_concepto'] ?? []);

            $maxCompEv = 1;
            foreach ($compEvolucion as $cev) {
                $maxCompEv = max($maxCompEv, (int) ($cev['base_recaudado'] ?? 0), (int) ($cev['comp_recaudado'] ?? 0));
            }
            $escalaCompEv = $maxCompEv > 1 ? $maxCompEv * 1.12 : 1;
        @endphp
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
            wire:click.self="cerrarModalComparar"
            role="dialog"
            aria-modal="true"
            aria-labelledby="titulo-modal-comparar"
        >
            <div class="flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl" wire:click.stop>
                <div class="flex items-center justify-between gap-4 border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 id="titulo-modal-comparar" class="text-lg font-bold text-slate-900">
                            Comparar Semestres Financieros
                        </h3>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Contrasta recaudo, cartera en mora, cumplimiento y conceptos entre dos períodos académicos.
                        </p>
                    </div>
                    <button
                        type="button"
                        wire:click="cerrarModalComparar"
                        class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                        aria-label="Cerrar comparativa de semestres"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>

                <div class="flex-1 space-y-5 overflow-y-auto p-6">
                    {{-- Controles de comparación --}}
                    <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-4">
                        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700">Semestre Base</label>
                                <select
                                    wire:model.live="compSemestreBase"
                                    class="mt-1 h-9 w-full rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-[#2563EB] focus:outline-none"
                                >
                                    @foreach ($semestres as $sem)
                                        <option value="{{ $sem['clave'] }}">{{ $sem['etiqueta'] }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700">Semestre Comparativo</label>
                                <select
                                    wire:model.live="compSemestreComparativo"
                                    class="mt-1 h-9 w-full rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-[#2563EB] focus:outline-none"
                                >
                                    @foreach ($semestres as $sem)
                                        <option value="{{ $sem['clave'] }}">{{ $sem['etiqueta'] }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700">Grupo / Curso</label>
                                <select
                                    wire:model="compGrupoId"
                                    class="mt-1 h-9 w-full rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-[#2563EB] focus:outline-none"
                                >
                                    <option value="">Todos los grupos</option>
                                    @foreach ($gruposOpciones as $grupo)
                                        <option value="{{ $grupo['id'] }}">{{ $grupo['nombre'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-semibold text-slate-600">Alcance de fechas:</span>
                            @foreach (['semestre' => 'Todo el semestre', 'mes' => 'Mes específico', 'fechas' => 'Fechas específicas'] as $modoKey => $modoLabel)
                                <button
                                    type="button"
                                    wire:click="$set('compModoFecha', '{{ $modoKey }}')"
                                    class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $compModoFecha === $modoKey ? 'border-[#2563EB] bg-[#2563EB] text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-100' }}"
                                >
                                    {{ $modoLabel }}
                                </button>
                            @endforeach
                        </div>

                        @if ($compModoFecha === 'mes')
                            <div class="max-w-xs">
                                <label class="block text-xs font-semibold text-slate-700">Mes dentro del semestre</label>
                                <select
                                    wire:model="compMesIndex"
                                    class="mt-1 h-9 w-full rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-[#2563EB] focus:outline-none"
                                >
                                    @for ($i = 0; $i < 6; $i++)
                                        @php
                                            $mb = $mesesBaseComp[$i]['nombre'] ?? ('Mes '.($i + 1));
                                            $mc = $mesesCompComp[$i]['nombre'] ?? ('Mes '.($i + 1));
                                        @endphp
                                        <option value="{{ $i + 1 }}">
                                            Mes {{ $i + 1 }}: {{ $mb === $mc ? $mb : $mb.' vs '.$mc }}
                                        </option>
                                    @endfor
                                </select>
                            </div>
                        @elseif ($compModoFecha === 'fechas')
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">Inicio Base</label>
                                    <input type="date" wire:model="compFechaInicioBase" class="mt-1 h-9 w-full rounded-xl border border-slate-200 bg-white px-2.5 text-xs" />
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">Fin Base</label>
                                    <input type="date" wire:model="compFechaFinBase" class="mt-1 h-9 w-full rounded-xl border border-slate-200 bg-white px-2.5 text-xs" />
                                    @error('compFechaFinBase') <p class="mt-0.5 text-[10px] text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">Inicio Comparativo</label>
                                    <input type="date" wire:model="compFechaInicioComp" class="mt-1 h-9 w-full rounded-xl border border-slate-200 bg-white px-2.5 text-xs" />
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">Fin Comparativo</label>
                                    <input type="date" wire:model="compFechaFinComp" class="mt-1 h-9 w-full rounded-xl border border-slate-200 bg-white px-2.5 text-xs" />
                                    @error('compFechaFinComp') <p class="mt-0.5 text-[10px] text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        @endif
                    </div>

                    {{-- 4 KPIs Comparativos --}}
                    @php
                        $tarjetasComp = [
                            ['clave' => 'recaudado', 'titulo' => 'Ingresos Recaudados', 'tipo' => 'cop', 'invertir' => false],
                            ['clave' => 'cartera', 'titulo' => 'Cartera en Mora', 'tipo' => 'cop', 'invertir' => true],
                            ['clave' => 'en_mora', 'titulo' => 'Estudiantes en Mora', 'tipo' => 'int', 'invertir' => true],
                            ['clave' => 'meta_lograda', 'titulo' => 'Meta Lograda', 'tipo' => 'pct', 'invertir' => false],
                        ];
                    @endphp
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($tarjetasComp as $tc)
                            @php
                                $dato = (array) ($compKpis[$tc['clave']] ?? []);
                                $vb = $dato['base'] ?? 0;
                                $vc = $dato['comparativo'] ?? 0;
                                $vp = (float) ($dato['variacion_pct'] ?? 0);
                                $esMejora = $tc['invertir'] ? $vp < 0 : $vp > 0;
                                $esPeor = $tc['invertir'] ? $vp > 0 : $vp < 0;
                                $vpClass = $vp == 0.0
                                    ? 'bg-slate-100 text-slate-600'
                                    : ($esMejora ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700');
                                $fmt = static fn ($v, $tipo): string => match ($tipo) {
                                    'cop' => CobrosPresentacion::formatearCop((int) $v),
                                    'pct' => number_format((float) $v, 1, ',', '.').'%',
                                    default => (string) (int) $v,
                                };
                            @endphp
                            <div class="rounded-xl border border-slate-200 bg-white p-4">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{{ $tc['titulo'] }}</p>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $vpClass }}">
                                        {{ $vp > 0 ? '+' : '' }}{{ number_format($vp, 1, ',', '.') }}%
                                    </span>
                                </div>
                                <p class="mt-2 text-lg font-bold text-slate-900">{{ $fmt($vb, $tc['tipo']) }}</p>
                                <p class="mt-0.5 text-[11px] text-slate-500">
                                    vs {{ $fmt($vc, $tc['tipo']) }} ({{ $compObj['etiqueta_rango'] ?? 'Comparativo' }})
                                </p>
                            </div>
                        @endforeach
                    </div>

                    {{-- Gráfico de barras agrupadas --}}
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h4 class="text-sm font-bold text-slate-900">Evolución Mensual Comparativa</h4>
                            <div class="flex items-center gap-3 text-[11px] font-medium text-slate-500">
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="h-2.5 w-2.5 rounded-sm bg-[#2563EB]"></span>
                                    Base: {{ $compBase['etiqueta_rango'] ?? 'Base' }}
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="h-2.5 w-2.5 rounded-sm bg-slate-400"></span>
                                    Comparativo: {{ $compObj['etiqueta_rango'] ?? 'Comparativo' }}
                                </span>
                            </div>
                        </div>

                        <div class="mt-4 flex h-44 items-end gap-3 border-b border-slate-200 px-2 pb-1">
                            @foreach ($compEvolucion as $cev)
                                @php
                                    $bRec = (int) ($cev['base_recaudado'] ?? 0);
                                    $cRec = (int) ($cev['comp_recaudado'] ?? 0);
                                    $hB = $bRec > 0 ? max(4, round(($bRec / $escalaCompEv) * 100, 1)) : 0;
                                    $hC = $cRec > 0 ? max(4, round(($cRec / $escalaCompEv) * 100, 1)) : 0;
                                @endphp
                                <div class="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1">
                                    <div class="flex h-full w-full max-w-[48px] items-end justify-center gap-1">
                                        <div
                                            class="w-1/2 rounded-t bg-[#2563EB]"
                                            style="height: {{ $hB }}%;"
                                            title="Base ({{ $cev['etiqueta_base'] }}): {{ CobrosPresentacion::formatearCop($bRec) }}"
                                        ></div>
                                        <div
                                            class="w-1/2 rounded-t bg-slate-400"
                                            style="height: {{ $hC }}%;"
                                            title="Comparativo ({{ $cev['etiqueta_comp'] }}): {{ CobrosPresentacion::formatearCop($cRec) }}"
                                        ></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-2 flex gap-3 px-2 text-center text-[11px] font-semibold text-slate-500">
                            @foreach ($compEvolucion as $cev)
                                <div class="min-w-0 flex-1 truncate">{{ $cev['etiqueta'] }}</div>
                            @endforeach
                        </div>
                    </div>

                    {{-- Tabla comparativa por concepto --}}
                    <div class="overflow-hidden rounded-xl border border-slate-200">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-4 py-2.5">Concepto</th>
                                    <th class="px-4 py-2.5 text-right">{{ $compBase['etiqueta_rango'] ?? 'Base' }}</th>
                                    <th class="px-4 py-2.5 text-right">{{ $compObj['etiqueta_rango'] ?? 'Comparativo' }}</th>
                                    <th class="px-4 py-2.5 text-right">Variación</th>
                                    <th class="px-4 py-2.5 text-right">Meta Base</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($compConceptos as $fila)
                                    @php
                                        $esTotal = ! empty($fila['es_total']);
                                        $vpFila = (float) ($fila['variacion_pct'] ?? 0);
                                    @endphp
                                    <tr class="{{ $esTotal ? 'bg-blue-50/70 font-bold text-slate-900' : 'text-slate-700' }}">
                                        <td class="px-4 py-2.5">{{ $fila['etiqueta'] }}</td>
                                        <td class="px-4 py-2.5 text-right">{{ CobrosPresentacion::formatearCop((int) ($fila['base'] ?? 0)) }}</td>
                                        <td class="px-4 py-2.5 text-right">{{ CobrosPresentacion::formatearCop((int) ($fila['comparativo'] ?? 0)) }}</td>
                                        <td class="px-4 py-2.5 text-right {{ $vpFila > 0 ? 'text-emerald-700' : ($vpFila < 0 ? 'text-rose-600' : 'text-slate-500') }}">
                                            {{ $vpFila > 0 ? '+' : '' }}{{ number_format($vpFila, 1, ',', '.') }}%
                                        </td>
                                        <td class="px-4 py-2.5 text-right">{{ number_format((float) ($fila['meta_base_pct'] ?? 0), 1, ',', '.') }}%</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-100 bg-slate-50 px-6 py-3.5">
                    <button
                        type="button"
                        wire:click="cerrarModalComparar"
                        class="inline-flex h-9 items-center rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cerrar
                    </button>
                    <button
                        type="button"
                        wire:click="exportarComparativa"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-4 text-xs font-semibold text-slate-800 transition hover:bg-slate-100"
                    >
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                            <polyline points="7 10 12 15 17 10"/>
                            <line x1="12" y1="15" x2="12" y2="3"/>
                        </svg>
                        <span>Exportar Comparativa</span>
                    </button>
                    <button
                        type="button"
                        wire:click="aplicarComparacion"
                        class="inline-flex h-9 items-center rounded-xl bg-[#2563EB] px-4 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700"
                    >
                        Aplicar Comparación
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ================================================================
         MODAL 3: RESUMEN EJECUTIVO CON IA
    ================================================================= --}}
    @if ($modalIaAbierto && $resumenIaResultado !== null)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
            wire:click.self="cerrarModalIa"
            role="dialog"
            aria-modal="true"
            aria-labelledby="titulo-modal-ia"
        >
            <div class="flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl" wire:click.stop>
                <div class="flex items-start justify-between gap-4 border-b border-violet-100 bg-violet-50/70 px-6 py-4">
                    <div class="flex items-start gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-violet-600 text-white shadow-sm">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m-4 4h8a4 4 0 014 4v3a4 4 0 01-4 4H8a4 4 0 01-4-4v-3a4 4 0 014-4z" />
                                <circle cx="9.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
                                <circle cx="14.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 16.5h5" />
                            </svg>
                        </div>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 id="titulo-modal-ia" class="text-base font-bold text-slate-900">
                                    Resumen Ejecutivo — {{ $resumenIaResultado['periodo_etiqueta'] ?? '' }}
                                </h3>
                                <span class="rounded-full border px-2 py-0.5 text-[10px] font-bold {{ ! empty($resumenIaResultado['usando_ia']) ? 'border-violet-200 bg-violet-100 text-violet-700' : 'border-slate-200 bg-white text-slate-600' }}">
                                    {{ ! empty($resumenIaResultado['usando_ia']) ? 'Generado con IA' : 'Resumen ejecutivo automático' }}
                                </span>
                            </div>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Análisis construido exclusivamente con métricas agregadas (sin datos personales de estudiantes).
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        wire:click="cerrarModalIa"
                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-violet-100 hover:text-slate-600"
                        aria-label="Cerrar resumen ejecutivo"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>

                <div class="flex-1 space-y-4 overflow-y-auto p-6">
                    <div class="whitespace-pre-line rounded-xl border border-slate-200 bg-slate-50/70 p-4 text-sm leading-relaxed text-slate-700">{{ $resumenIaResultado['texto'] ?? '' }}</div>

                    @if (! empty($resumenIaResultado['guardado']))
                        <div class="flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-800">
                            <svg class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10"/>
                                <path d="m9 12 2 2 4-4"/>
                            </svg>
                            <p>
                                Este informe PDF se guardó automáticamente en <strong>Generar Informe → Informes generados</strong>.
                            </p>
                        </div>
                    @elseif (! empty($resumenIaResultado['aviso_guardado']))
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800">
                            {{ $resumenIaResultado['aviso_guardado'] }}
                        </div>
                    @endif
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-100 bg-slate-50 px-6 py-3.5">
                    <button
                        type="button"
                        wire:click="cerrarModalIa"
                        class="inline-flex h-9 items-center rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cerrar
                    </button>
                    <button
                        type="button"
                        wire:click="verEnGenerarInforme"
                        class="inline-flex h-9 items-center rounded-xl border border-violet-200 bg-violet-50 px-4 text-xs font-semibold text-violet-700 transition hover:bg-violet-100"
                    >
                        Ver en Generar Informe
                    </button>
                    @if (! empty($resumenIaResultado['descarga_url']))
                        <a
                            href="{{ $resumenIaResultado['descarga_url'] }}"
                            class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-[#2563EB] px-4 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                <polyline points="7 10 12 15 17 10"/>
                                <line x1="12" y1="15" x2="12" y2="3"/>
                            </svg>
                            <span>Descargar PDF</span>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
