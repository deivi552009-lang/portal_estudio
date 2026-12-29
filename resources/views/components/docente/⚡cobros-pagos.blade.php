@php
    use App\Models\CobroEstudiante;
    use App\Models\DescuentoCobro;
    use App\Models\PagoCobro;
    use App\Models\TarifaCobro;
    use App\Services\CobrosService;
    use App\Support\CobrosPresentacion;
    use Illuminate\Support\Facades\Route;

    $esTarifaDiplomado = $tarifaTipo === TarifaCobro::TIPO_DIPLOMADO;
    $esTarifaMensualidad = $tarifaTipo === TarifaCobro::TIPO_MENSUALIDAD;
    $esTarifaPagoContado = $tarifaTipo === TarifaCobro::TIPO_PAGO_CONTADO;
    $esTarifaMatricula = $tarifaTipo === TarifaCobro::TIPO_MATRICULA;
    $esTarifaDerechosGrado = $tarifaTipo === TarifaCobro::TIPO_DERECHOS_GRADO;
    $esTarifaOtro = $tarifaTipo === TarifaCobro::TIPO_OTRO;
    $usaPeriodoTarifa = in_array($tarifaTipo, [
        TarifaCobro::TIPO_MATRICULA,
        TarifaCobro::TIPO_MENSUALIDAD,
        TarifaCobro::TIPO_PAGO_CONTADO,
        TarifaCobro::TIPO_OTRO,
    ], true);
    $mostrarSeccionCuotas = ! $esTarifaMensualidad && ! $esTarifaPagoContado && ! $esTarifaMatricula && $tarifaPagoACuotas;

    $valorTarifaEntero = (int) (preg_replace('/\D+/', '', (string) $tarifaValor) ?: 0);
    $montoCuotaEntero = (int) (preg_replace('/\D+/', '', (string) $tarifaMontoCuota) ?: 0);
    $numCuotasEntero = max(2, min(12, (int) $tarifaNumeroCuotas));

    $tieneRutaVerRecibo = Route::has('docente.cobros.recibo.ver');
    $tieneRutaDescargarRecibo = Route::has('docente.cobros.recibo.descargar');

    $tiposTarifaPills = [
        TarifaCobro::TIPO_MATRICULA => 'Matrícula',
        TarifaCobro::TIPO_MENSUALIDAD => 'Mensualidad',
        TarifaCobro::TIPO_PAGO_CONTADO => 'Pago de contado',
        TarifaCobro::TIPO_DIPLOMADO => 'Diplomado',
        TarifaCobro::TIPO_DERECHOS_GRADO => 'Derechos de Grado',
        TarifaCobro::TIPO_OTRO => 'Otro',
    ];
@endphp

<div
    class="mx-auto max-w-7xl space-y-6"
    @keydown.escape.window="$wire.cerrarModalSuperior()"
>
    {{-- ENCABEZADO (sin breadcrumb ni badge) --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div class="min-w-0 flex-1 space-y-1">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                    Cobros y Pagos
                </h1>

                <button
                    type="button"
                    role="switch"
                    aria-checked="{{ $moduloActivo ? 'true' : 'false' }}"
                    aria-label="Activar o desactivar el módulo Cobros y Pagos"
                    wire:click="alternarModuloActivo"
                    wire:loading.attr="disabled"
                    wire:target="alternarModuloActivo"
                    @disabled(! $tablasDisponibles)
                    class="inline-flex items-center gap-2 rounded-full border px-2.5 py-1 text-xs font-semibold transition focus:outline-none focus:ring-2 focus:ring-[#2563EB]/30 disabled:cursor-not-allowed disabled:opacity-60 {{ $moduloActivo ? 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100/70' : 'border-slate-200 bg-slate-100 text-slate-600 hover:bg-slate-200/70' }}"
                >
                    <span class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition-colors {{ $moduloActivo ? 'bg-emerald-500' : 'bg-slate-300' }}">
                        <span class="inline-block h-4 w-4 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $moduloActivo ? 'translate-x-4' : 'translate-x-0.5' }}"></span>
                    </span>
                    <span>{{ $moduloActivo ? 'Activo' : 'Desactivado' }}</span>
                </button>
            </div>

            <p class="text-sm text-slate-500">
                Configura tarifas, descuentos temporales y lleva el control de cartera y pagos de tus estudiantes.
            </p>
        </div>

        <div class="flex shrink-0 flex-nowrap items-center gap-2 overflow-x-auto">
            <button
                type="button"
                wire:click="abrirModalDescuentos"
                @disabled(! $tablasDisponibles)
                class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm transition hover:border-blue-200 hover:bg-blue-50/50 hover:text-[#2563EB] disabled:cursor-not-allowed disabled:opacity-50 sm:px-3.5 sm:text-sm"
            >
                <svg class="h-4 w-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/>
                    <line x1="7" y1="7" x2="7.01" y2="7"/>
                </svg>
                <span>Descuentos y becas</span>
                @if ($descuentosVigentesCount > 0)
                    <span class="inline-flex h-5 min-w-[20px] items-center justify-center rounded-full bg-emerald-100 px-1.5 text-[11px] font-bold text-emerald-700">
                        {{ $descuentosVigentesCount }}
                    </span>
                @endif
            </button>

            <button
                type="button"
                wire:click="abrirModalTarifa"
                @disabled(! $tablasDisponibles || $periodoSoloLectura)
                title="{{ $periodoSoloLectura ? 'Período cerrado: no puedes crear ni editar tarifas' : 'Tarifa / Concepto' }}"
                class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm transition hover:border-slate-300 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50 sm:px-3.5 sm:text-sm"
            >
                <svg class="h-4 w-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="3"/>
                    <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>
                </svg>
                <span>Tarifa / Concepto</span>
            </button>

            <button
                type="button"
                wire:click="abrirModalPago"
                @disabled(! $tablasDisponibles || ! $moduloActivo)
                title="{{ ! $moduloActivo ? 'Activa el módulo Cobros y Pagos para registrar pagos' : 'Registrar pago' }}"
                class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-xl bg-[#2563EB] px-3 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-[#2563EB]/40 disabled:cursor-not-allowed disabled:bg-slate-300 disabled:text-slate-500 disabled:shadow-none sm:px-3.5 sm:text-sm"
            >
                <span class="text-base leading-none">+</span>
                <span>Registrar Pago</span>
            </button>
        </div>
    </div>

    {{-- FILTRO DE PERÍODO Y BANNER DE SOLO LECTURA (EXCEPCIÓN: SÍ PERMITE PAGOS/ABONOS EXISTENTES) --}}
    <div class="space-y-3">
        @include('components.docente.partials.filtro-periodo')
        @include('components.docente.partials.banner-solo-lectura', ['detalle' => 'Período cerrado: no puedes crear ni editar tarifas, descuentos ni nuevos cargos. Sí puedes registrar pagos o abonos sobre saldos pendientes o en mora existentes.'])
    </div>

    @error('periodo')
        <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800">
            {{ $message }}
        </div>
    @enderror

    {{-- AVISO SI FALTAN TABLAS --}}
    @if (! $tablasDisponibles)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3.5 text-sm text-amber-800">
            <p class="font-semibold">Migraciones pendientes en la base de datos</p>
            <p class="mt-0.5 text-xs text-amber-700">
                Las tablas del módulo Cobros y Pagos aún no están disponibles. Ejecuta las migraciones correspondientes para habilitar la gestión financiera.
            </p>
        </div>
    @endif

    {{-- FLASH MESSAGES (Toast) --}}
    <x-toast-flash :mensaje="session('mensaje_cobros')" />
    <x-toast-flash :mensaje="session('error_cobros')" tipo="error" />
    <x-toast-flash :mensaje="session('mensaje_descuentos')" />
    <x-toast-flash :mensaje="session('error_descuentos')" tipo="error" />

    {{-- BANNER CUANDO EL MÓDULO ESTÁ DESACTIVADO --}}
    @if ($tablasDisponibles && ! $moduloActivo)
        <div class="flex flex-col gap-3 rounded-2xl border border-amber-200 bg-amber-50/90 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-3">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"/>
                        <line x1="12" y1="8" x2="12" y2="12"/>
                        <line x1="12" y1="16" x2="12.01" y2="16"/>
                    </svg>
                </div>
                <div>
                    <p class="text-sm font-semibold text-amber-900">El módulo Cobros y Pagos está desactivado</p>
                    <p class="mt-0.5 text-xs text-amber-800/90">
                        Mientras permanezca desactivado no se generarán cobros automáticos ni podrás usar «Registrar Pago». Puedes ir preparando tus tarifas y descuentos con tranquilidad antes de activarlo.
                    </p>
                </div>
            </div>
            <button
                type="button"
                wire:click="alternarModuloActivo"
                class="shrink-0 rounded-xl border border-amber-300 bg-white px-4 py-2 text-xs font-semibold text-amber-900 shadow-sm transition hover:bg-amber-100/60"
            >
                Activar módulo
            </button>
        </div>
    @endif

    {{-- 4 TARJETAS KPI --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {{-- Recaudado Total --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex items-start justify-between gap-3">
                <div class="space-y-1">
                    <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Recaudado Total</p>
                    <p class="text-2xl font-bold tracking-tight text-slate-900">
                        {{ CobrosPresentacion::formatearCop((int) ($kpis['recaudado_total'] ?? 0)) }}
                    </p>
                </div>
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="12" y1="1" x2="12" y2="23"/>
                        <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
                    </svg>
                </div>
            </div>
            <div class="mt-3 flex items-center justify-between text-xs text-slate-500">
                <span>{{ (int) ($kpis['pagos_recibidos_count'] ?? 0) }} pago(s) recibidos</span>
                <span class="font-semibold text-emerald-600">{{ (int) ($kpis['porcentaje_recaudo'] ?? 0) }}%</span>
            </div>
            <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-emerald-500 transition-all" style="width: {{ min(100, (int) ($kpis['porcentaje_recaudo'] ?? 0)) }}%"></div>
            </div>
        </div>

        {{-- Por Recaudar / Cartera --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex items-start justify-between gap-3">
                <div class="space-y-1">
                    <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Por Recaudar / Cartera</p>
                    <p class="text-2xl font-bold tracking-tight text-slate-900">
                        {{ CobrosPresentacion::formatearCop((int) ($kpis['por_recaudar'] ?? 0)) }}
                    </p>
                </div>
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"/>
                        <polyline points="12 6 12 12 16 14"/>
                    </svg>
                </div>
            </div>
            <p class="mt-3 text-xs text-slate-500">
                Saldo pendiente total entre los cobros generados.
            </p>
        </div>

        {{-- Estudiantes en Mora --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex items-start justify-between gap-3">
                <div class="space-y-1">
                    <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Estudiantes en Mora</p>
                    <p class="text-2xl font-bold tracking-tight {{ (int) ($kpis['estudiantes_en_mora'] ?? 0) > 0 ? 'text-rose-600' : 'text-slate-900' }}">
                        {{ (int) ($kpis['estudiantes_en_mora'] ?? 0) }}
                    </p>
                </div>
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/>
                        <line x1="12" y1="9" x2="12" y2="13"/>
                        <line x1="12" y1="17" x2="12.01" y2="17"/>
                    </svg>
                </div>
            </div>
            <p class="mt-3 text-xs text-slate-500">
                Con al menos una cuota vencida tras los días de gracia.
            </p>
        </div>

        {{-- Estudiantes al Día --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex items-start justify-between gap-3">
                <div class="space-y-1">
                    <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Estudiantes al Día</p>
                    <p class="text-2xl font-bold tracking-tight text-slate-900">
                        {{ (int) ($kpis['estudiantes_al_dia'] ?? 0) }}
                        <span class="text-sm font-medium text-slate-400">/ {{ (int) ($kpis['total_estudiantes'] ?? 0) }}</span>
                    </p>
                </div>
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2563EB]">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                        <circle cx="9" cy="7" r="4"/>
                        <polyline points="16 11 18 13 22 9"/>
                    </svg>
                </div>
            </div>
            <div class="mt-3 flex items-center justify-between text-xs text-slate-500">
                <span>Sin saldos pendientes</span>
                <span class="font-semibold text-[#2563EB]">{{ (int) ($kpis['porcentaje_al_dia'] ?? 0) }}%</span>
            </div>
            <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-[#2563EB] transition-all" style="width: {{ min(100, (int) ($kpis['porcentaje_al_dia'] ?? 0)) }}%"></div>
            </div>
        </div>
    </div>

    {{-- GRILLA PRINCIPAL 2 COLUMNAS --}}
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
        {{-- COLUMNA IZQUIERDA: TARIFAS Y REGLA GLOBAL --}}
        <div class="space-y-4 xl:col-span-4">
            <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Configuración de Conceptos y Tarifas</h2>
                        <p class="mt-0.5 text-xs text-slate-500">{{ count($tarifas) }} concepto(s) configurado(s)</p>
                    </div>
                    <button
                        type="button"
                        wire:click="abrirModalTarifa"
                        @disabled(! $tablasDisponibles || $periodoSoloLectura)
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-600 transition hover:border-blue-200 hover:bg-blue-50 hover:text-[#2563EB] disabled:cursor-not-allowed disabled:opacity-50"
                        title="Agregar tarifa o concepto"
                        aria-label="Agregar tarifa o concepto"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="12" y1="5" x2="12" y2="19"/>
                            <line x1="5" y1="12" x2="19" y2="12"/>
                        </svg>
                    </button>
                </div>

                @if ($tarifas === [])
                    <div class="px-5 py-10 text-center">
                        <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="2" y="5" width="20" height="14" rx="2"/>
                                <line x1="2" y1="10" x2="22" y2="10"/>
                            </svg>
                        </div>
                        <p class="mt-3 text-sm font-semibold text-slate-700">Sin tarifas configuradas</p>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $moduloActivo ? 'El módulo está activo, pero no se generan cobros hasta que configures al menos una tarifa o concepto.' : 'Configura tus conceptos de matrícula, mensualidad, diplomado u otros cuando quieras.' }}
                        </p>
                        <button
                            type="button"
                            wire:click="abrirModalTarifa"
                            @disabled(! $tablasDisponibles || $periodoSoloLectura)
                            class="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-[#2563EB] px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <span>+ Configurar primera tarifa</span>
                        </button>
                    </div>
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach ($tarifas as $tarifa)
                            <div
                                wire:key="tarifa-fila-{{ $tarifa['id'] }}"
                                class="flex items-start justify-between gap-3 px-5 py-3.5 transition hover:bg-slate-50/70"
                            >
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <p class="truncate text-sm font-semibold text-slate-900">{{ $tarifa['nombre'] }}</p>
                                        @if (! ($tarifa['activa'] ?? true))
                                            <span class="rounded-full border border-slate-200 bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-500">
                                                Inactiva
                                            </span>
                                        @endif
                                    </div>
                                    <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                        <p class="text-xs text-slate-500">
                                            {{ $tarifa['tipo_etiqueta'] ?? '' }}
                                            @if (! empty($tarifa['subtitulo']))
                                                • {{ $tarifa['subtitulo'] }}
                                            @endif
                                        </p>
                                        @if (! empty($tarifa['periodo_etiqueta']))
                                            <span class="inline-flex items-center rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-medium text-blue-700 ring-1 ring-inset ring-blue-100">
                                                {{ $tarifa['periodo_etiqueta'] }}
                                            </span>
                                        @endif
                                        @if (! empty($tarifa['programa_nombre']))
                                            <span class="inline-flex items-center rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-medium text-indigo-700 ring-1 ring-inset ring-indigo-100">
                                                {{ $tarifa['programa_nombre'] }}
                                            </span>
                                        @endif
                                    </div>
                                    @if (is_array($tarifa['descuento_vigente'] ?? null))
                                        <span class="mt-1.5 inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                                            <span>Descuento {{ $tarifa['descuento_vigente']['valor_etiqueta'] ?? '' }} vigente</span>
                                        </span>
                                    @endif
                                </div>

                                <div class="flex shrink-0 items-center gap-2">
                                    <div class="text-right">
                                        <p class="text-sm font-bold text-slate-900">{{ $tarifa['valor_formateado'] }}</p>
                                        @if (($tarifa['pago_a_cuotas'] ?? false) && ! empty($tarifa['monto_cuota']))
                                            <p class="text-[11px] text-slate-400">
                                                {{ (int) $tarifa['numero_cuotas'] }} × {{ CobrosPresentacion::formatearCop((int) $tarifa['monto_cuota']) }}
                                            </p>
                                        @endif
                                    </div>

                                    <button
                                        type="button"
                                        wire:click="abrirModalTarifa({{ (int) $tarifa['id'] }})"
                                        @disabled($periodoSoloLectura)
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:border-blue-200 hover:bg-blue-50 hover:text-[#2563EB] disabled:cursor-not-allowed disabled:opacity-40"
                                        title="{{ $periodoSoloLectura ? 'Período cerrado: solo lectura' : 'Editar tarifa' }}"
                                        aria-label="Editar {{ $tarifa['nombre'] }}"
                                    >
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>
                                            <path d="m15 5 4 4"/>
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- Tarjeta inferior: Regla de cobro global --}}
                <div class="border-t border-slate-100 bg-slate-50/70 px-5 py-4 rounded-b-2xl">
                    <div class="flex items-start justify-between gap-3">
                        <div class="space-y-1 text-xs text-slate-600">
                            <p class="font-bold text-slate-800">Regla de cobro:</p>
                            <p>
                                Día mensual: <span class="font-semibold text-slate-900">día {{ (int) ($reglaCobro['dia_cobro_mensual'] ?? 1) }}</span>
                                · Días de gracia: <span class="font-semibold text-slate-900">{{ (int) ($reglaCobro['dias_gracia_mora'] ?? 5) }}</span>
                                · Mora: <span class="font-semibold text-slate-900">{{ rtrim(rtrim(number_format((float) ($reglaCobro['interes_mora_porcentaje'] ?? 0), 2, '.', ''), '0'), '.') }}%</span>
                            </p>
                        </div>
                        <button
                            type="button"
                            wire:click="abrirModalRegla"
                            @disabled(! $tablasDisponibles || $periodoSoloLectura)
                            class="shrink-0 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:text-[#2563EB] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            Editar
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- COLUMNA DERECHA: ESTADO DE CUENTA Y CONTROL DE DEUDORES --}}
        <div class="xl:col-span-8">
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="space-y-4 border-b border-slate-100 px-5 py-4">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">Estado de Cuenta y Control de Deudores</h2>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Filtra por concepto o estado para hacer seguimiento y registrar pagos o abonos.
                            </p>
                        </div>
                        @if ($busqueda !== '' || $filtroConcepto !== 'todos' || $filtroEstado !== 'todos')
                            <button
                                type="button"
                                wire:click="limpiarFiltros"
                                class="self-start text-xs font-semibold text-[#2563EB] hover:underline sm:self-auto"
                            >
                                Limpiar filtros
                            </button>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 gap-3 md:grid-cols-12">
                        <div class="relative md:col-span-5">
                            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="11" cy="11" r="8"/>
                                <path d="m21 21-4.3-4.3"/>
                            </svg>
                            <input
                                type="text"
                                wire:model.live.debounce.250ms="busqueda"
                                placeholder="Buscar estudiante, código o grupo..."
                                class="w-full rounded-xl border border-slate-200 bg-slate-50/70 py-2 pl-9 pr-3 text-sm text-slate-800 placeholder:text-slate-400 focus:border-[#2563EB] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                        </div>

                        <div class="flex items-center gap-2 md:col-span-4">
                            <label for="filtro-concepto" class="shrink-0 text-xs font-medium text-slate-500">Concepto:</label>
                            <select
                                id="filtro-concepto"
                                wire:model.live="filtroConcepto"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                                <option value="todos">Todos</option>
                                @foreach ($tarifas as $tarifaOpt)
                                    <option value="{{ $tarifaOpt['id'] }}">{{ $tarifaOpt['nombre'] }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="flex items-center gap-2 md:col-span-3">
                            <label for="filtro-estado" class="shrink-0 text-xs font-medium text-slate-500">Estado:</label>
                            <select
                                id="filtro-estado"
                                wire:model.live="filtroEstado"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                                <option value="todos">Todos</option>
                                <option value="{{ CobroEstudiante::ESTADO_EN_MORA }}">En mora</option>
                                <option value="{{ CobroEstudiante::ESTADO_PENDIENTE }}">Pendiente</option>
                                <option value="{{ CobroEstudiante::ESTADO_EN_ESPERA }}">En espera</option>
                                <option value="{{ CobroEstudiante::ESTADO_ABONO }}">Abono</option>
                                <option value="{{ CobroEstudiante::ESTADO_AL_DIA }}">Al día</option>
                            </select>
                        </div>
                    </div>
                </div>

                {{-- ESTADOS VACÍOS Y TABLA --}}
                @if ($moduloActivo && $tarifas === [])
                    <div class="px-6 py-14 text-center">
                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-blue-50 text-[#2563EB]">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
                            </svg>
                        </div>
                        <h3 class="mt-3 text-base font-bold text-slate-900">Aún no se han generado cobros</h3>
                        <p class="mx-auto mt-1 max-w-md text-xs text-slate-500">
                            El módulo está activo, pero no se generan cobros automáticos hasta que configures tus tarifas o conceptos en el panel izquierdo.
                        </p>
                        <button
                            type="button"
                            wire:click="abrirModalTarifa"
                            @disabled($periodoSoloLectura)
                            class="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-[#2563EB] px-4 py-2 text-xs font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            + Configurar Tarifa / Concepto
                        </button>
                    </div>
                @elseif ($cobrosPagina === [])
                    <div class="px-6 py-14 text-center">
                        <p class="text-sm font-semibold text-slate-700">
                            {{ $cobros === [] ? 'Todavía no hay cobros registrados.' : 'No hay cobros que coincidan con los filtros seleccionados.' }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">
                            @if ($cobros === [] && ! $moduloActivo)
                                Activa el módulo Cobros y Pagos cuando estés listo para generar y gestionar los cobros.
                            @elseif ($cobros === [])
                                Cuando existan tarifas activas y estudiantes inscritos en los grupos, los cobros aparecerán aquí.
                            @else
                                Prueba ajustando la búsqueda o limpiando los filtros activos.
                            @endif
                        </p>
                    </div>
                @else
                    <div class="overflow-x-auto lg:overflow-visible">
                        <table class="w-full table-fixed divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50/70 text-left text-[10px] font-semibold uppercase tracking-normal text-slate-500">
                                <tr>
                                    <th class="w-[23%] px-3 py-3">Estudiante</th>
                                    <th class="w-[21%] px-2 py-3">Concepto</th>
                                    <th class="w-[11%] px-1.5 py-3 text-right">Valor</th>
                                    <th class="w-[11%] px-1.5 py-3 text-right">Pagado</th>
                                    <th class="w-[11%] px-1.5 py-3 text-right">Saldo</th>
                                    <th class="w-[11%] px-1.5 py-3">Estado</th>
                                    <th class="w-[12%] px-2.5 py-3 text-right whitespace-nowrap">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($cobrosPagina as $cobro)
                                    @php
                                        $badge = CobrosPresentacion::badgeEstadoCobro((string) ($cobro['estado'] ?? ''));
                                        $tieneSaldo = (int) ($cobro['saldo'] ?? 0) > 0;
                                        $esEnMora = ($cobro['estado'] ?? '') === CobroEstudiante::ESTADO_EN_MORA && ! empty($cobro['cobro_mora_id']);
                                        $carreraRow = trim((string) ($cobro['estudiante_carrera'] ?? ''));
                                        $carreraTexto = $carreraRow !== '' ? $carreraRow : 'Carrera sin asignar';
                                        $conceptosTexto = (string) ($cobro['conceptos_label'] ?? '—');
                                        $proxVenc = $cobro['proxima_fecha_vencimiento'] ?? null;
                                        $cuotaMatSum = (int) ($cobro['cuota_matricula_incluida'] ?? 0);
                                        $pendCountRow = (int) ($cobro['cobros_pendientes_count'] ?? 0);
                                    @endphp
                                    <tr wire:key="deudor-fila-{{ $cobro['estudiante_id'] }}" class="transition hover:bg-slate-50/70">
                                        <td class="px-3 py-3">
                                            <div class="flex min-w-0 items-center gap-2.5">
                                                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-[11px] font-bold {{ $cobro['color_avatar'] ?? 'bg-blue-100 text-blue-700' }}">
                                                    {{ $cobro['iniciales'] ?? 'E' }}
                                                </div>
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate text-xs font-semibold text-slate-900 sm:text-[13px]" title="{{ $cobro['estudiante_nombre'] }}">{{ $cobro['estudiante_nombre'] }}</p>
                                                    <p class="truncate text-[11px] text-slate-500" title="{{ $carreraTexto }}">{{ $carreraTexto }}</p>
                                                </div>
                                            </div>
                                        </td>

                                        <td class="px-2 py-3">
                                            <p class="truncate text-xs font-medium text-slate-800" title="{{ $conceptosTexto }}">{{ $conceptosTexto }}</p>
                                            <p class="truncate text-[10px] text-slate-400">
                                                @if ($tieneSaldo && ! empty($proxVenc))
                                                    Próx. {{ \Carbon\Carbon::parse($proxVenc)->format('d/m/Y') }}
                                                @elseif ($tieneSaldo && $pendCountRow > 0)
                                                    {{ $pendCountRow }} {{ $pendCountRow === 1 ? 'pendiente' : 'pendientes' }}
                                                @else
                                                    Sin pendientes
                                                @endif
                                                @if ($cuotaMatSum > 0)
                                                    · <span class="text-blue-600">+{{ CobrosPresentacion::formatearCop($cuotaMatSum) }} matr.</span>
                                                @endif
                                            </p>
                                        </td>

                                        <td class="px-1.5 py-3 text-right">
                                            <p class="truncate text-xs font-semibold text-slate-800" title="{{ CobrosPresentacion::formatearCop((int) $cobro['valor_neto'], true) }}">
                                                {{ CobrosPresentacion::formatearCop((int) $cobro['valor_neto']) }}
                                            </p>
                                        </td>

                                        <td class="px-1.5 py-3 text-right">
                                            <p class="truncate text-xs font-semibold {{ (int) ($cobro['pagado'] ?? 0) > 0 ? 'text-emerald-700' : 'text-slate-500' }}" title="{{ CobrosPresentacion::formatearCop((int) $cobro['pagado'], true) }}">
                                                {{ CobrosPresentacion::formatearCop((int) $cobro['pagado']) }}
                                            </p>
                                        </td>

                                        <td class="px-1.5 py-3 text-right">
                                            <p class="truncate text-xs font-bold {{ $tieneSaldo ? 'text-slate-900' : 'text-emerald-600' }}" title="{{ CobrosPresentacion::formatearCop((int) $cobro['saldo'], true) }}">
                                                {{ CobrosPresentacion::formatearCop((int) $cobro['saldo']) }}
                                            </p>
                                        </td>

                                        <td class="px-1.5 py-3">
                                            <span class="inline-flex max-w-full items-center truncate rounded-full border px-2 py-0.5 text-[11px] font-semibold {{ $badge['clases'] }}">
                                                {{ $badge['label'] }}
                                            </span>
                                            @if (! empty($cobro['ultimo_recordatorio_texto']))
                                                <p class="mt-0.5 truncate text-[10px] text-slate-400" title="Último recordatorio: {{ $cobro['ultimo_recordatorio_texto'] }}">
                                                    Rec.: {{ $cobro['ultimo_recordatorio_texto'] }}
                                                </p>
                                            @endif
                                        </td>

                                        <td class="px-2.5 py-3 text-right">
                                            <div
                                                class="inline-block"
                                                x-data="{
                                                    abierto: false,
                                                    topPx: 0,
                                                    leftPx: 0,
                                                    alternar(event) {
                                                        if (this.abierto) {
                                                            this.abierto = false;
                                                            return;
                                                        }
                                                        const rect = event.currentTarget.getBoundingClientRect();
                                                        this.leftPx = Math.max(12, Math.min(rect.right - 180, window.innerWidth - 192));
                                                        this.topPx = Math.min(rect.bottom + 6, window.innerHeight - 150);
                                                        this.abierto = true;
                                                    }
                                                }"
                                                @keydown.escape.window="abierto = false"
                                                @resize.window="abierto = false"
                                                @scroll.window="abierto = false"
                                            >
                                                <button
                                                    type="button"
                                                    title="Más opciones"
                                                    aria-label="Más opciones"
                                                    :aria-expanded="abierto ? 'true' : 'false'"
                                                    @click.stop="alternar($event)"
                                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900"
                                                >
                                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                                        <circle cx="12" cy="5" r="1.75"/>
                                                        <circle cx="12" cy="12" r="1.75"/>
                                                        <circle cx="12" cy="19" r="1.75"/>
                                                    </svg>
                                                </button>

                                                <template x-teleport="body">
                                                    <div
                                                        x-show="abierto"
                                                        x-cloak
                                                        @click.outside="abierto = false"
                                                        :style="{ top: topPx + 'px', left: leftPx + 'px' }"
                                                        role="menu"
                                                        aria-label="Más opciones"
                                                        class="fixed z-50 w-44 rounded-xl border border-slate-200 bg-white py-1.5 shadow-xl ring-1 ring-slate-900/5"
                                                    >
                                                        @if ($tieneSaldo && ! empty($cobro['cobro_principal_id']))
                                                            <button
                                                                type="button"
                                                                role="menuitem"
                                                                @click="abierto = false; $wire.abrirModalPago({{ (int) $cobro['estudiante_id'] }}, {{ (int) $cobro['cobro_principal_id'] }})"
                                                                @disabled(! $moduloActivo)
                                                                class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs font-medium text-slate-700 transition hover:bg-blue-50 hover:text-[#2563EB] disabled:cursor-not-allowed disabled:opacity-40"
                                                            >
                                                                <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                    <rect x="2.5" y="5.5" width="19" height="13" rx="2"/>
                                                                    <path d="M2.5 10h19"/>
                                                                </svg>
                                                                <span>Pagar</span>
                                                            </button>
                                                        @endif

                                                        @if ($esEnMora)
                                                            <button
                                                                type="button"
                                                                role="menuitem"
                                                                @click="abierto = false; $wire.recordarPago({{ (int) $cobro['cobro_mora_id'] }})"
                                                                @disabled(! $moduloActivo)
                                                                class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs font-medium text-amber-700 transition hover:bg-amber-50 disabled:cursor-not-allowed disabled:opacity-40"
                                                            >
                                                                <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                    <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/>
                                                                    <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>
                                                                </svg>
                                                                <span>Recordar</span>
                                                            </button>
                                                        @endif

                                                        <button
                                                            type="button"
                                                            role="menuitem"
                                                            @click="abierto = false; $wire.abrirModalDetallesPago({{ (int) $cobro['estudiante_id'] }})"
                                                            class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                                                        >
                                                            <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                                <path d="M14 2v6h6M8 13h8M8 17h5"/>
                                                            </svg>
                                                            <span>Detalles de pago</span>
                                                        </button>
                                                    </div>
                                                </template>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- PAGINACIÓN --}}
                    <div class="flex flex-col gap-3 border-t border-slate-100 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-xs text-slate-500">
                            Mostrando <span class="font-semibold text-slate-700">{{ $desdeItem }}–{{ $hastaItem }}</span> de <span class="font-semibold text-slate-700">{{ $totalFiltrados }}</span> {{ $totalFiltrados === 1 ? 'estudiante' : 'estudiantes' }} · Página {{ $pagina }} de {{ $totalPaginas }}
                        </p>

                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                wire:click="paginaAnterior"
                                @disabled($pagina <= 1)
                                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                Anterior
                            </button>

                            @for ($p = 1; $p <= $totalPaginas; $p++)
                                @if ($totalPaginas <= 7 || $p === 1 || $p === $totalPaginas || abs($p - $pagina) <= 1)
                                    <button
                                        type="button"
                                        wire:click="irAPagina({{ $p }})"
                                        class="h-8 min-w-[32px] rounded-lg border px-2 text-xs font-semibold transition {{ $p === $pagina ? 'border-[#2563EB] bg-[#2563EB] text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                                    >
                                        {{ $p }}
                                    </button>
                                @elseif ($p === 2 || $p === $totalPaginas - 1)
                                    <span class="px-1 text-xs text-slate-400">…</span>
                                @endif
                            @endfor

                            <button
                                type="button"
                                wire:click="paginaSiguiente"
                                @disabled($pagina >= $totalPaginas)
                                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                Siguiente
                            </button>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- MODAL 1: CONFIGURAR TARIFA / CONCEPTO (SIN OPCIONES DE DESCUENTO)     --}}
    {{-- ===================================================================== --}}
    @if ($modalTarifaAbierto)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[2px]"
            wire:click.self="cerrarModalTarifa"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-tarifa-titulo"
        >
            <div class="flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h2 id="modal-tarifa-titulo" class="text-lg font-bold text-slate-900">
                            {{ $tarifaEditandoId ? 'Editar Tarifa / Concepto' : 'Configurar Tarifa / Concepto' }}
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Define el tipo de cobro, su valor, alcance y reglas de pago o cuotas.
                        </p>
                    </div>
                    <button
                        type="button"
                        wire:click="cerrarModalTarifa"
                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Cerrar modal"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>

                <form wire:submit="guardarTarifa" class="flex-1 space-y-5 overflow-y-auto px-6 py-5">
                    @error('tarifaGeneral')
                        <div class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-700">{{ $message }}</div>
                    @enderror

                    {{-- 6 Píldoras de tipo --}}
                    <div class="space-y-2">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Tipo de concepto</label>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($tiposTarifaPills as $tipoClave => $tipoEtiqueta)
                                <button
                                    type="button"
                                    wire:click="seleccionarTipoTarifa('{{ $tipoClave }}')"
                                    class="rounded-full border px-3.5 py-1.5 text-xs font-semibold transition {{ $tarifaTipo === $tipoClave ? 'border-[#2563EB] bg-[#2563EB] text-white shadow-sm' : 'border-slate-200 bg-slate-50 text-slate-700 hover:border-blue-200 hover:bg-blue-50/60 hover:text-[#2563EB]' }}"
                                >
                                    {{ $tipoEtiqueta }}
                                </button>
                            @endforeach
                        </div>
                        @error('tarifaTipo') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    @if (count($programasActivos) > 0 && ! $esTarifaMensualidad)
                        <div class="space-y-1">
                            <label for="tarifa-programa" class="block text-xs font-semibold text-slate-700">Programa / Curso asociado <span class="font-normal text-slate-400">(opcional)</span></label>
                            <select
                                id="tarifa-programa"
                                wire:model.live="tarifaProgramaId"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                                <option value="">Sin programa asociado</option>
                                @foreach ($programasActivos as $progAct)
                                    <option value="{{ $progAct['id'] }}">
                                        {{ $progAct['nombre'] }}@if ((int) ($progAct['valor_cop'] ?? 0) > 0) — {{ CobrosPresentacion::formatearCop((int) $progAct['valor_cop']) }}@endif
                                    </option>
                                @endforeach
                            </select>
                            <p class="text-[11px] text-slate-500">Al seleccionar un programa se precargan su ciclo, valor y alcance.</p>
                            @error('tarifaProgramaId') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    @if ($usaPeriodoTarifa)
                        <div class="space-y-1">
                            <label for="tarifa-periodo" class="block text-xs font-semibold text-slate-700">Ciclo / Período activo</label>
                            <select
                                id="tarifa-periodo"
                                wire:model.live="tarifaPeriodoId"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                                @if (count($periodosActivos) === 1)
                                    <option value="{{ $periodosActivos[0]['id'] }}">
                                        {{ $periodosActivos[0]['etiqueta_cobro'] }}
                                    </option>
                                @else
                                    <option value="">Sin ciclo asignado</option>
                                    @foreach ($periodosActivos as $pAct)
                                        <option value="{{ $pAct['id'] }}">
                                            {{ $pAct['etiqueta_cobro'] }}
                                        </option>
                                    @endforeach
                                @endif
                            </select>
                            @if (count($periodosActivos) === 0)
                                <p class="text-[11px] text-amber-700">
                                    No hay ciclos activos configurados.
                                    @if (Route::has('docente.configuracion.periodos'))
                                        Configúralos en
                                        <a href="{{ route('docente.configuracion.periodos') }}" class="font-semibold text-[#2563EB] underline hover:text-blue-700">Configuración de Períodos</a>.
                                    @endif
                                </p>
                            @elseif ($tarifaPeriodoId !== '' && $esTarifaMatricula)
                                <p class="text-[11px] text-slate-500">Fechas precargadas desde el período de matrícula del ciclo seleccionado.</p>
                            @elseif ($tarifaPeriodoId !== '' && $esTarifaPagoContado)
                                <p class="text-[11px] text-slate-500">Fechas precargadas desde el inicio y fin de clases del ciclo seleccionado.</p>
                            @endif
                            @error('tarifaPeriodoId') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    {{-- Nombre y valor / concepto base para mensualidad --}}
                    @php
                        $conceptosBaseMensualidad = array_values(array_filter(
                            $tarifas,
                            static fn (array $t): bool => ($t['tipo'] ?? '') !== TarifaCobro::TIPO_MENSUALIDAD
                                && ($tarifaEditandoId === null || (int) ($t['id'] ?? 0) !== (int) $tarifaEditandoId)
                        ));
                        $tarifaOrigenSel = $tarifaOrigenId !== ''
                            ? collect($conceptosBaseMensualidad)->firstWhere('id', (int) $tarifaOrigenId)
                            : null;
                        $valorOrigenSel = is_array($tarifaOrigenSel) ? (int) ($tarifaOrigenSel['valor'] ?? 0) : 0;
                        $numMesesSel = max(1, min(12, (int) $tarifaNumeroCuotas));
                        $valorMensualCalculado = $valorOrigenSel > 0 ? max(1, (int) round($valorOrigenSel / $numMesesSel)) : 0;
                    @endphp
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="space-y-1">
                            <label for="tarifa-nombre" class="block text-xs font-semibold text-slate-700">Nombre del concepto</label>
                            <input
                                id="tarifa-nombre"
                                type="text"
                                wire:model="tarifaNombre"
                                placeholder="Ej. Mensualidad 2026-II"
                                class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                            @error('tarifaNombre') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        @if ($esTarifaMensualidad)
                            <div class="space-y-1">
                                <label for="tarifa-origen" class="block text-xs font-semibold text-slate-700">Concepto base</label>
                                <select
                                    id="tarifa-origen"
                                    wire:model.live="tarifaOrigenId"
                                    class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                >
                                    <option value="">Selecciona un concepto base...</option>
                                    @foreach ($conceptosBaseMensualidad as $cBase)
                                        <option value="{{ $cBase['id'] }}">
                                            {{ $cBase['nombre'] }} — {{ CobrosPresentacion::formatearCop((int) $cBase['valor']) }}
                                        </option>
                                    @endforeach
                                </select>
                                @if ($conceptosBaseMensualidad === [])
                                    <p class="text-[11px] font-medium text-amber-700">
                                        Primero configura otro concepto (p. ej. Pago de contado o Diplomado) para calcular la mensualidad.
                                    </p>
                                @endif
                                @error('tarifaOrigenId') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        @else
                            <div class="space-y-1">
                                <label for="tarifa-valor" class="block text-xs font-semibold text-slate-700">Valor total (COP)</label>
                                <input
                                    id="tarifa-valor"
                                    type="text"
                                    inputmode="numeric"
                                    wire:model.live.debounce.300ms="tarifaValor"
                                    placeholder="Ej. 150000"
                                    class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                >
                                @if ($valorTarifaEntero > 0)
                                    <p class="text-[11px] font-medium text-slate-500">{{ CobrosPresentacion::formatearCop($valorTarifaEntero, true) }}</p>
                                @endif
                                @error('tarifaValor') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        @endif
                    </div>

                    {{-- Alcance y grupo condicional --}}
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="space-y-1">
                            <label for="tarifa-alcance" class="block text-xs font-semibold text-slate-700">Aplica para</label>
                            <select
                                id="tarifa-alcance"
                                wire:model.live="tarifaAlcance"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                                <option value="{{ TarifaCobro::ALCANCE_TODOS_GRUPOS }}">Todos los grupos</option>
                                <option value="{{ TarifaCobro::ALCANCE_GRUPO_ESPECIFICO }}">Grupo específico</option>
                                @if (count($programasActivos) > 0)
                                    <option value="{{ TarifaCobro::ALCANCE_PROGRAMA }}">Programa / Curso específico</option>
                                @endif
                                <option value="{{ TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION }}">Opcional / Inscripción</option>
                                <option value="{{ TarifaCobro::ALCANCE_SOLICITUD_INDIVIDUAL }}">Por solicitud individual</option>
                            </select>
                            @error('tarifaAlcance') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        @if ($tarifaAlcance === TarifaCobro::ALCANCE_GRUPO_ESPECIFICO)
                            <div class="space-y-1">
                                <label for="tarifa-grupo" class="block text-xs font-semibold text-slate-700">Seleccionar grupo</label>
                                <select
                                    id="tarifa-grupo"
                                    wire:model="tarifaGrupoId"
                                    class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                >
                                    <option value="">Selecciona un grupo...</option>
                                    @foreach ($gruposOpciones as $grupoOpt)
                                        <option value="{{ $grupoOpt['id'] }}">{{ $grupoOpt['nombre'] }}</option>
                                    @endforeach
                                </select>
                                @error('tarifaGrupoId') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        @elseif ($tarifaAlcance === TarifaCobro::ALCANCE_PROGRAMA && $esTarifaMensualidad && count($programasActivos) > 0)
                            <div class="space-y-1">
                                <label for="tarifa-programa-alcance" class="block text-xs font-semibold text-slate-700">Seleccionar programa</label>
                                <select
                                    id="tarifa-programa-alcance"
                                    wire:model.live="tarifaProgramaId"
                                    class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                >
                                    <option value="">Selecciona un programa...</option>
                                    @foreach ($programasActivos as $progAct)
                                        <option value="{{ $progAct['id'] }}">{{ $progAct['nombre'] }}</option>
                                    @endforeach
                                </select>
                                @error('tarifaProgramaId') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        @elseif ($esTarifaMensualidad)
                            <div class="space-y-1">
                                <label for="tarifa-dia-limite" class="block text-xs font-semibold text-slate-700">Día límite de pago (1–28)</label>
                                <input
                                    id="tarifa-dia-limite"
                                    type="number"
                                    min="1"
                                    max="28"
                                    wire:model="tarifaDiaLimitePago"
                                    class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                >
                                @error('tarifaDiaLimitePago') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        @endif
                    </div>

                    @if (! $esTarifaMensualidad)
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="space-y-1">
                                <label for="tarifa-fecha-inicio" class="block text-xs font-semibold text-slate-700">Fecha de inicio de pagos</label>
                                <input
                                    id="tarifa-fecha-inicio"
                                    type="date"
                                    wire:model="tarifaFechaInicioPagos"
                                    class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                >
                                @error('tarifaFechaInicioPagos') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div class="space-y-1">
                                <label for="tarifa-fecha-limite" class="block text-xs font-semibold text-slate-700">Fecha de finalización de pagos</label>
                                <input
                                    id="tarifa-fecha-limite"
                                    type="date"
                                    wire:model="tarifaFechaLimite"
                                    class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                >
                                @error('tarifaFechaLimite') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    @endif

                    @if ($esTarifaMensualidad)
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            @if ($tarifaAlcance === TarifaCobro::ALCANCE_GRUPO_ESPECIFICO)
                                <div class="space-y-1">
                                    <label for="tarifa-dia-limite-grp" class="block text-xs font-semibold text-slate-700">Día límite de pago (1–28)</label>
                                    <input
                                        id="tarifa-dia-limite-grp"
                                        type="number"
                                        min="1"
                                        max="28"
                                        wire:model="tarifaDiaLimitePago"
                                        class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                    >
                                    @error('tarifaDiaLimitePago') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            @endif

                            <div class="space-y-1">
                                <label for="tarifa-duracion-meses" class="block text-xs font-semibold text-slate-700">Duración (N° mensualidades)</label>
                                <select
                                    id="tarifa-duracion-meses"
                                    wire:model.live="tarifaNumeroCuotas"
                                    class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                >
                                    @for ($m = 1; $m <= 12; $m++)
                                        <option value="{{ $m }}">{{ $m }} {{ $m === 1 ? 'mes' : 'meses' }}</option>
                                    @endfor
                                </select>
                                @error('tarifaNumeroCuotas') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        @if ($valorMensualCalculado > 0)
                            @php
                                $fechaInicioOrigenSel = is_array($tarifaOrigenSel) ? ($tarifaOrigenSel['fecha_inicio_pagos'] ?? null) : null;
                            @endphp
                            <div class="space-y-1 rounded-xl border border-blue-200 bg-blue-50/70 px-4 py-2.5 text-xs text-blue-950">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span>
                                        Valor final por mensualidad:
                                        <span class="text-blue-800">
                                            ({{ CobrosPresentacion::formatearCop($valorOrigenSel) }} ÷ {{ $numMesesSel }} {{ $numMesesSel === 1 ? 'mes' : 'meses' }})
                                        </span>
                                    </span>
                                    <strong class="text-sm font-bold text-[#2563EB]">
                                        {{ CobrosPresentacion::formatearCop($valorMensualCalculado, true) }} / mes
                                    </strong>
                                </div>
                                @if (! empty($fechaInicioOrigenSel))
                                    <p class="text-[11px] text-blue-800">
                                        Inicio de pagos: <strong>{{ \Carbon\Carbon::parse($fechaInicioOrigenSel)->format('d/m/Y') }}</strong>
                                        (heredado de {{ $tarifaOrigenSel['nombre'] ?? 'concepto base' }}). Las notificaciones del día límite comienzan en esa fecha.
                                    </p>
                                @endif
                            </div>
                        @endif
                    @endif

                    @if ($esTarifaDiplomado || $esTarifaDerechosGrado || $esTarifaOtro)
                        <div class="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3">
                            <div>
                                <p class="text-xs font-semibold text-slate-800">Activar pago a cuotas</p>
                                <p class="text-[11px] text-slate-500">Divide este concepto en cuotas semanales, quincenales o mensuales.</p>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                aria-checked="{{ $tarifaPagoACuotas ? 'true' : 'false' }}"
                                wire:click="$toggle('tarifaPagoACuotas')"
                                class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors {{ $tarifaPagoACuotas ? 'bg-[#2563EB]' : 'bg-slate-300' }}"
                            >
                                <span class="inline-block h-5 w-5 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $tarifaPagoACuotas ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                            </button>
                        </div>
                    @endif

                    {{-- SECCIÓN DE CUOTAS (DIPLOMADO O CUOTAS ACTIVADAS) --}}
                    @if ($mostrarSeccionCuotas)
                        <div class="space-y-4 rounded-2xl border border-blue-100 bg-blue-50/50 p-4">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-bold uppercase tracking-wide text-[#2563EB]">Plan de pago a cuotas</p>
                                @if ($tarifaMontoCuotaEditadoManual)
                                    <button
                                        type="button"
                                        wire:click="restablecerMontoCuotaAutomatico"
                                        class="text-[11px] font-semibold text-[#2563EB] hover:underline"
                                    >
                                        Restablecer cálculo automático
                                    </button>
                                @endif
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                {{-- SELECT 1: Frecuencia de cobro --}}
                                <div class="space-y-1">
                                    <label for="tarifa-frecuencia" class="block text-xs font-semibold text-slate-700">Frecuencia de cobro</label>
                                    <select
                                        id="tarifa-frecuencia"
                                        wire:model.live="tarifaFrecuenciaCobro"
                                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                    >
                                        <option value="{{ TarifaCobro::FRECUENCIA_SEMANAL }}">Semanal</option>
                                        <option value="{{ TarifaCobro::FRECUENCIA_QUINCENAL }}">Quincenal</option>
                                        <option value="{{ TarifaCobro::FRECUENCIA_MENSUAL }}">Mensual</option>
                                    </select>
                                    @error('tarifaFrecuenciaCobro') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>

                                {{-- SELECT 2: Número de cuotas (separado) --}}
                                <div class="space-y-1">
                                    <label for="tarifa-num-cuotas" class="block text-xs font-semibold text-slate-700">Número de cuotas</label>
                                    <select
                                        id="tarifa-num-cuotas"
                                        wire:model.live="tarifaNumeroCuotas"
                                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                    >
                                        @for ($c = 2; $c <= 12; $c++)
                                            <option value="{{ $c }}">{{ $c }} cuotas</option>
                                        @endfor
                                    </select>
                                    @error('tarifaNumeroCuotas') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>

                                {{-- Monto por cuota (Editable) --}}
                                <div class="space-y-1">
                                    <label for="tarifa-monto-cuota" class="block text-xs font-semibold text-slate-700">Monto por cuota (Editable)</label>
                                    <input
                                        id="tarifa-monto-cuota"
                                        type="text"
                                        inputmode="numeric"
                                        wire:model.live.debounce.300ms="tarifaMontoCuota"
                                        placeholder="Auto-calculado"
                                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                    >
                                    @if ($montoCuotaEntero > 0)
                                        <p class="text-[11px] font-medium text-blue-700">
                                            {{ $numCuotasEntero }} cuotas × {{ CobrosPresentacion::formatearCop($montoCuotaEntero) }}
                                            @if ($tarifaMontoCuotaEditadoManual)
                                                (manual)
                                            @endif
                                        </p>
                                    @endif
                                    @error('tarifaMontoCuota') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>
                    @endif

                    {{-- Abono mínimo en matrícula --}}
                    @if ($esTarifaMatricula && $tarifaPermitirAbonos)
                        <div class="space-y-1">
                            <label for="tarifa-abono-min" class="block text-xs font-semibold text-slate-700">Abono mínimo inicial (opcional, COP)</label>
                            <input
                                id="tarifa-abono-min"
                                type="text"
                                inputmode="numeric"
                                wire:model="tarifaAbonoMinimo"
                                placeholder="Ej. 50000"
                                class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                            @error('tarifaAbonoMinimo') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    {{-- Toggles de reglas --}}
                    <div class="divide-y divide-slate-100 rounded-xl border border-slate-200">
                        <div class="flex items-center justify-between px-4 py-3">
                            <div>
                                <p class="text-xs font-semibold text-slate-800">Permitir abonos parciales</p>
                                <p class="text-[11px] text-slate-500">Habilita registrar pagos menores al saldo pendiente.</p>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                aria-checked="{{ $tarifaPermitirAbonos ? 'true' : 'false' }}"
                                wire:click="$toggle('tarifaPermitirAbonos')"
                                class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors {{ $tarifaPermitirAbonos ? 'bg-[#2563EB]' : 'bg-slate-300' }}"
                            >
                                <span class="inline-block h-5 w-5 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $tarifaPermitirAbonos ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                            </button>
                        </div>

                        @if ($esTarifaDiplomado)
                            <div class="flex items-center justify-between px-4 py-3">
                                <div>
                                    <p class="text-xs font-semibold text-slate-800">Exigir matrícula pagada</p>
                                    <p class="text-[11px] text-slate-500">Requiere que el estudiante esté al día en su matrícula.</p>
                                </div>
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked="{{ $tarifaExigirMatriculaPagada ? 'true' : 'false' }}"
                                    wire:click="$toggle('tarifaExigirMatriculaPagada')"
                                    class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors {{ $tarifaExigirMatriculaPagada ? 'bg-[#2563EB]' : 'bg-slate-300' }}"
                                >
                                    <span class="inline-block h-5 w-5 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $tarifaExigirMatriculaPagada ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                                </button>
                            </div>
                        @endif

                        @if ($esTarifaDerechosGrado)
                            <div class="flex items-center justify-between px-4 py-3">
                                <div>
                                    <p class="text-xs font-semibold text-slate-800">Requerir paz y salvo</p>
                                    <p class="text-[11px] text-slate-500">Exige no tener saldos pendientes en otros conceptos.</p>
                                </div>
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked="{{ $tarifaRequerirPazSalvo ? 'true' : 'false' }}"
                                    wire:click="$toggle('tarifaRequerirPazSalvo')"
                                    class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors {{ $tarifaRequerirPazSalvo ? 'bg-[#2563EB]' : 'bg-slate-300' }}"
                                >
                                    <span class="inline-block h-5 w-5 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $tarifaRequerirPazSalvo ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                                </button>
                            </div>
                        @endif

                        <div class="flex items-center justify-between px-4 py-3">
                            <div>
                                <p class="text-xs font-semibold text-slate-800">Recordatorio automático</p>
                                <p class="text-[11px] text-slate-500">Marca este concepto para recordatorios antes del vencimiento.</p>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                aria-checked="{{ $tarifaRecordatorioAutomatico ? 'true' : 'false' }}"
                                wire:click="$toggle('tarifaRecordatorioAutomatico')"
                                class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors {{ $tarifaRecordatorioAutomatico ? 'bg-[#2563EB]' : 'bg-slate-300' }}"
                            >
                                <span class="inline-block h-5 w-5 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $tarifaRecordatorioAutomatico ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                            </button>
                        </div>

                        @if ($esTarifaMensualidad)
                            <div class="flex items-start justify-between gap-4 px-4 py-3">
                                <div>
                                    <p class="text-xs font-semibold text-slate-800">Iniciar alertas de pagos el siguiente mes</p>
                                    <p class="text-[11px] text-slate-500">
                                        Si las clases inician el 01 y el vencimiento es el día 05, la primera cuota y sus alertas iniciarán el mes siguiente. Los días límite de pago también se registran en el calendario como evento importante.
                                    </p>
                                </div>
                                <div class="flex shrink-0 items-center gap-2 pt-0.5">
                                    <span class="text-[11px] font-semibold {{ $tarifaIniciarAlertasMesSiguiente ? 'text-[#2563EB]' : 'text-slate-500' }}">
                                        {{ $tarifaIniciarAlertasMesSiguiente ? 'Activo' : 'Inactivo' }}
                                    </span>
                                    <button
                                        id="tarifa-iniciar-mes-siguiente"
                                        type="button"
                                        role="switch"
                                        aria-checked="{{ $tarifaIniciarAlertasMesSiguiente ? 'true' : 'false' }}"
                                        wire:click="$toggle('tarifaIniciarAlertasMesSiguiente')"
                                        class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors {{ $tarifaIniciarAlertasMesSiguiente ? 'bg-[#2563EB]' : 'bg-slate-300' }}"
                                    >
                                        <span class="inline-block h-5 w-5 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $tarifaIniciarAlertasMesSiguiente ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                                    </button>
                                </div>
                            </div>
                        @endif

                        <div class="flex items-center justify-between px-4 py-3">
                            <div>
                                <p class="text-xs font-semibold text-slate-800">Tarifa activa</p>
                                <p class="text-[11px] text-slate-500">Solo las tarifas activas generan nuevos cobros.</p>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                aria-checked="{{ $tarifaActiva ? 'true' : 'false' }}"
                                wire:click="$toggle('tarifaActiva')"
                                class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors {{ $tarifaActiva ? 'bg-emerald-500' : 'bg-slate-300' }}"
                            >
                                <span class="inline-block h-5 w-5 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $tarifaActiva ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                            </button>
                        </div>
                    </div>

                    {{-- Descripción --}}
                    <div class="space-y-1">
                        <label for="tarifa-desc" class="block text-xs font-semibold text-slate-700">Descripción o notas (opcional)</label>
                        <textarea
                            id="tarifa-desc"
                            rows="2"
                            wire:model="tarifaDescripcion"
                            placeholder="Detalles adicionales visibles para tu control interno..."
                            class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        ></textarea>
                        @error('tarifaDescripcion') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    {{-- Pie de modal --}}
                    <div class="flex flex-col-reverse gap-2 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            @if ($tarifaEditandoId !== null)
                                <button
                                    type="button"
                                    wire:click="solicitarEliminarTarifa({{ $tarifaEditandoId }})"
                                    class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
                                >
                                    Eliminar tarifa
                                </button>
                            @endif
                        </div>

                        <div class="flex items-center justify-end gap-2">
                            <button
                                type="button"
                                wire:click="cerrarModalTarifa"
                                class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                            >
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                wire:loading.attr="disabled"
                                wire:target="guardarTarifa"
                                class="rounded-xl bg-[#2563EB] px-5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:opacity-60"
                            >
                                <span wire:loading.remove wire:target="guardarTarifa">{{ $tarifaEditandoId ? 'Guardar cambios' : 'Guardar tarifa' }}</span>
                                <span wire:loading wire:target="guardarTarifa">Guardando...</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ===================================================================== --}}
    {{-- MODAL 2: DESCUENTOS Y BECAS                                           --}}
    {{-- ===================================================================== --}}
    @if ($modalDescuentosAbierto)
        @php
            $descuentosGenerales = array_values(array_filter(
                $descuentos,
                static fn (array $d): bool => ! (bool) ($d['es_beca'] ?? false)
            ));
            $becasLista = array_values(array_filter(
                $descuentos,
                static fn (array $d): bool => (bool) ($d['es_beca'] ?? false)
            ));
            $esTabBecas = $modalDescuentosTab === 'becas';
            $listaModalActiva = $esTabBecas ? $becasLista : $descuentosGenerales;
        @endphp
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[2px]"
            wire:click.self="cerrarModalDescuentos"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-descuentos-titulo"
        >
            <div class="flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h2 id="modal-descuentos-titulo" class="text-lg font-bold text-slate-900">Descuentos y Becas</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Crea descuentos generales por fecha o becas asignadas a un estudiante específico.
                        </p>
                    </div>
                    <button
                        type="button"
                        wire:click="cerrarModalDescuentos"
                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Cerrar descuentos y becas"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>

                {{-- Pestañas: Descuentos | Becas --}}
                <div class="flex items-center gap-2 border-b border-slate-100 bg-slate-50/70 px-6 py-2.5">
                    <button
                        type="button"
                        wire:click="cambiarTabDescuentos('descuentos')"
                        class="inline-flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-semibold transition {{ ! $esTabBecas ? 'bg-white text-[#2563EB] shadow-sm ring-1 ring-slate-200' : 'text-slate-600 hover:bg-white/60 hover:text-slate-900' }}"
                    >
                        <span>Descuentos</span>
                        <span class="rounded-full px-1.5 py-0.5 text-[10px] font-bold {{ ! $esTabBecas ? 'bg-blue-100 text-[#2563EB]' : 'bg-slate-200 text-slate-600' }}">
                            {{ count($descuentosGenerales) }}
                        </span>
                    </button>
                    <button
                        type="button"
                        wire:click="cambiarTabDescuentos('becas')"
                        class="inline-flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-semibold transition {{ $esTabBecas ? 'bg-white text-violet-700 shadow-sm ring-1 ring-violet-200' : 'text-slate-600 hover:bg-white/60 hover:text-slate-900' }}"
                    >
                        <span>Becas</span>
                        <span class="rounded-full px-1.5 py-0.5 text-[10px] font-bold {{ $esTabBecas ? 'bg-violet-100 text-violet-700' : 'bg-slate-200 text-slate-600' }}">
                            {{ count($becasLista) }}
                        </span>
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto px-6 py-5">
                    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                        {{-- Formulario --}}
                        <form wire:submit="guardarDescuento" class="space-y-4 lg:col-span-6">
                            @if ($periodoSoloLectura)
                                <div class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800">
                                    Período cerrado: los descuentos y becas están en modo solo lectura.
                                </div>
                            @endif
                            <fieldset @disabled($periodoSoloLectura) class="space-y-4 disabled:opacity-60">
                            <div class="flex items-center justify-between">
                                <h3 class="text-sm font-bold text-slate-800">
                                    @if ($esTabBecas)
                                        {{ $descuentoEditandoId ? 'Editar beca' : 'Nueva beca' }}
                                    @else
                                        {{ $descuentoEditandoId ? 'Editar descuento' : 'Nuevo descuento' }}
                                    @endif
                                </h3>
                                @if ($descuentoEditandoId)
                                    <button type="button" wire:click="nuevoDescuento" class="text-xs font-semibold text-[#2563EB] hover:underline">
                                        + Crear otro
                                    </button>
                                @endif
                            </div>

                            @error('descGeneral')
                                <p class="rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-700">{{ $message }}</p>
                            @enderror

                            @if ($esTabBecas)
                                <div class="space-y-1.5">
                                    <label for="beca-buscar-estudiante" class="block text-xs font-semibold text-slate-700">Estudiante</label>

                                    @if (is_array($estudianteBecaSeleccionado))
                                        @php
                                            $carreraBecaSel = trim((string) ($estudianteBecaSeleccionado['carrera'] ?? '')) !== ''
                                                ? trim((string) $estudianteBecaSeleccionado['carrera'])
                                                : 'Carrera sin asignar';
                                        @endphp
                                        <div class="flex items-center justify-between gap-2.5 rounded-xl border border-violet-200 bg-violet-50/60 px-3 py-2">
                                            <div class="flex min-w-0 items-center gap-2.5">
                                                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-[11px] font-bold {{ $estudianteBecaSeleccionado['color_avatar'] ?? 'bg-violet-100 text-violet-700' }}">
                                                    {{ $estudianteBecaSeleccionado['iniciales'] ?? 'E' }}
                                                </div>
                                                <div class="min-w-0">
                                                    <p class="truncate text-xs font-bold text-slate-900">{{ $estudianteBecaSeleccionado['nombre'] }}</p>
                                                    <p class="truncate text-[11px] text-slate-500">{{ $estudianteBecaSeleccionado['codigo'] }} · {{ $carreraBecaSel }}</p>
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                wire:click="limpiarEstudianteBeca"
                                                class="shrink-0 text-xs font-semibold text-violet-700 hover:underline"
                                            >
                                                Cambiar
                                            </button>
                                        </div>
                                    @else
                                        <input
                                            id="beca-buscar-estudiante"
                                            type="text"
                                            wire:model.live.debounce.200ms="descBuscarEstudiante"
                                            placeholder="Buscar estudiante por nombre, código (EST-0001) o carrera..."
                                            class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-violet-500 focus:outline-none focus:ring-2 focus:ring-violet-500/20"
                                        >
                                        @if (trim($descBuscarEstudiante) !== '')
                                            <div class="max-h-40 space-y-1 overflow-y-auto rounded-xl border border-slate-200 bg-slate-50/40 p-1.5">
                                                @forelse ($estudiantesFiltradosBeca as $estBecaOpt)
                                                    @php
                                                        $carreraBecaOpt = trim((string) ($estBecaOpt['carrera'] ?? '')) !== ''
                                                            ? trim((string) $estBecaOpt['carrera'])
                                                            : 'Carrera sin asignar';
                                                    @endphp
                                                    <button
                                                        type="button"
                                                        wire:click="seleccionarEstudianteBeca({{ (int) $estBecaOpt['id'] }})"
                                                        class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left transition hover:bg-white hover:shadow-sm"
                                                    >
                                                        <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-[10px] font-bold {{ $estBecaOpt['color_avatar'] ?? 'bg-violet-100 text-violet-700' }}">
                                                            {{ $estBecaOpt['iniciales'] ?? 'E' }}
                                                        </div>
                                                        <div class="min-w-0 flex-1">
                                                            <p class="truncate text-xs font-semibold text-slate-800">{{ $estBecaOpt['nombre'] }}</p>
                                                            <p class="truncate text-[10px] text-slate-500">{{ $estBecaOpt['codigo'] }} · {{ $carreraBecaOpt }}</p>
                                                        </div>
                                                    </button>
                                                @empty
                                                    <p class="px-3 py-3 text-center text-xs text-slate-500">No se encontraron estudiantes.</p>
                                                @endforelse
                                            </div>
                                        @endif
                                    @endif
                                    @error('descEstudianteId') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            @endif

                            <div class="space-y-1">
                                <label for="desc-nombre" class="block text-xs font-semibold text-slate-700">
                                    {{ $esTabBecas ? 'Nombre de la beca' : 'Nombre del descuento' }}
                                </label>
                                <input
                                    id="desc-nombre"
                                    type="text"
                                    wire:model="descNombre"
                                    placeholder="{{ $esTabBecas ? 'Ej. Beca excelencia académica' : 'Ej. Pronto pago diciembre' }}"
                                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                >
                                @error('descNombre') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div class="space-y-1">
                                <label for="desc-tarifa" class="block text-xs font-semibold text-slate-700">Concepto / Tarifa</label>
                                <select
                                    id="desc-tarifa"
                                    wire:model="descTarifaId"
                                    class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                >
                                    <option value="">Selecciona una tarifa...</option>
                                    @foreach ($tarifas as $tOpt)
                                        <option value="{{ $tOpt['id'] }}">{{ $tOpt['nombre'] }} ({{ $tOpt['valor_formateado'] }})</option>
                                    @endforeach
                                </select>
                                @error('descTarifaId') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div class="space-y-1">
                                    <label for="desc-tipo" class="block text-xs font-semibold text-slate-700">Tipo</label>
                                    <select
                                        id="desc-tipo"
                                        wire:model.live="descTipoValor"
                                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                    >
                                        <option value="{{ DescuentoCobro::TIPO_PORCENTAJE }}">Porcentaje (%)</option>
                                        <option value="{{ DescuentoCobro::TIPO_MONTO_FIJO }}">Monto fijo (COP)</option>
                                    </select>
                                    @error('descTipoValor') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>

                                <div class="space-y-1">
                                    <label for="desc-valor" class="block text-xs font-semibold text-slate-700">
                                        {{ $descTipoValor === DescuentoCobro::TIPO_PORCENTAJE ? 'Valor (%)' : 'Valor (COP)' }}
                                    </label>
                                    <input
                                        id="desc-valor"
                                        type="text"
                                        inputmode="numeric"
                                        wire:model="descValor"
                                        placeholder="{{ $descTipoValor === DescuentoCobro::TIPO_PORCENTAJE ? 'Ej. 10' : 'Ej. 20000' }}"
                                        class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                    >
                                    @error('descValor') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div class="space-y-1">
                                    <label for="desc-inicio" class="block text-xs font-semibold text-slate-700">Fecha inicio</label>
                                    <input
                                        id="desc-inicio"
                                        type="date"
                                        wire:model="descFechaInicio"
                                        class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                    >
                                    @error('descFechaInicio') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>

                                <div class="space-y-1">
                                    <label for="desc-fin" class="block text-xs font-semibold text-slate-700">Fecha fin</label>
                                    <input
                                        id="desc-fin"
                                        type="date"
                                        wire:model="descFechaFin"
                                        class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                    >
                                    @error('descFechaFin') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <div class="space-y-1">
                                <label for="desc-descripcion" class="block text-xs font-semibold text-slate-700">Descripción (opcional)</label>
                                <textarea
                                    id="desc-descripcion"
                                    rows="2"
                                    wire:model="descDescripcion"
                                    placeholder="Condiciones o mensaje para los estudiantes..."
                                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                ></textarea>
                                @error('descDescripcion') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            {{-- Toggle Enviar alerta / notificar --}}
                            <div class="space-y-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-xs font-semibold text-slate-800">
                                            {{ $esTabBecas ? 'Notificar al estudiante' : 'Enviar alerta de descuento' }}
                                        </p>
                                        <p class="text-[11px] text-slate-500">
                                            {{ $esTabBecas ? 'Envía una alerta al estudiante sobre su beca asignada.' : 'Notifica a los estudiantes cuando el descuento esté activo.' }}
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        role="switch"
                                        aria-checked="{{ $descEnviarAlerta ? 'true' : 'false' }}"
                                        wire:click="$toggle('descEnviarAlerta')"
                                        class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors {{ $descEnviarAlerta ? 'bg-[#2563EB]' : 'bg-slate-300' }}"
                                    >
                                        <span class="inline-block h-5 w-5 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $descEnviarAlerta ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                                    </button>
                                </div>

                                @if (! $esTabBecas && $descEnviarAlerta)
                                    <div class="flex flex-wrap gap-2 pt-1">
                                        <button
                                            type="button"
                                            wire:click="$set('descAlertaAlcance', '{{ DescuentoCobro::ALERTA_TODOS }}')"
                                            class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $descAlertaAlcance === DescuentoCobro::ALERTA_TODOS ? 'border-[#2563EB] bg-[#2563EB] text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                                        >
                                            Todos los estudiantes
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="$set('descAlertaAlcance', '{{ DescuentoCobro::ALERTA_GRUPOS }}')"
                                            class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $descAlertaAlcance === DescuentoCobro::ALERTA_GRUPOS ? 'border-[#2563EB] bg-[#2563EB] text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                                        >
                                            Por grupos
                                        </button>
                                    </div>
                                    @error('descAlertaAlcance') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

                                    @if ($descAlertaAlcance === DescuentoCobro::ALERTA_GRUPOS)
                                        <div class="max-h-36 space-y-1.5 overflow-y-auto rounded-lg border border-slate-200 bg-white p-2.5">
                                            @forelse ($gruposOpciones as $gOpt)
                                                <label class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1 text-xs text-slate-700 hover:bg-slate-50">
                                                    <input
                                                        type="checkbox"
                                                        value="{{ $gOpt['id'] }}"
                                                        wire:model="descAlertaGrupoIds"
                                                        class="h-4 w-4 rounded border-slate-300 text-[#2563EB] focus:ring-[#2563EB]"
                                                    >
                                                    <span class="flex-1 truncate font-medium">{{ $gOpt['nombre'] }}</span>
                                                    <span class="text-[11px] text-slate-400">{{ (int) ($gOpt['total_estudiantes'] ?? 0) }} est.</span>
                                                </label>
                                            @empty
                                                <p class="text-xs text-slate-500">No tienes grupos registrados.</p>
                                            @endforelse
                                        </div>
                                        @error('descAlertaGrupoIds') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                    @endif
                                @endif
                            </div>

                            {{-- Toggle Activo (ON por defecto) --}}
                            <div class="flex items-center justify-between rounded-xl border border-slate-200 px-3.5 py-2.5">
                                <div>
                                    <p class="text-xs font-semibold text-slate-800">{{ $esTabBecas ? 'Beca activa' : 'Descuento activo' }}</p>
                                    <p class="text-[11px] text-slate-500">Disponible automáticamente durante su rango de fechas.</p>
                                </div>
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked="{{ $descActivo ? 'true' : 'false' }}"
                                    wire:click="$toggle('descActivo')"
                                    class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors {{ $descActivo ? 'bg-emerald-500' : 'bg-slate-300' }}"
                                >
                                    <span class="inline-block h-5 w-5 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $descActivo ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                                </button>
                            </div>

                            <div class="flex items-center justify-end gap-2 pt-1">
                                <button
                                    type="submit"
                                    wire:loading.attr="disabled"
                                    wire:target="guardarDescuento"
                                    @disabled($periodoSoloLectura)
                                    class="rounded-xl px-5 py-2 text-xs font-semibold text-white shadow-sm transition disabled:cursor-not-allowed disabled:opacity-60 {{ $esTabBecas ? 'bg-violet-600 hover:bg-violet-700' : 'bg-[#2563EB] hover:bg-blue-700' }}"
                                >
                                    <span wire:loading.remove wire:target="guardarDescuento">
                                        @if ($esTabBecas)
                                            {{ $descuentoEditandoId ? 'Actualizar beca' : 'Guardar beca' }}
                                        @else
                                            {{ $descuentoEditandoId ? 'Actualizar descuento' : 'Guardar descuento' }}
                                        @endif
                                    </span>
                                    <span wire:loading wire:target="guardarDescuento">Guardando...</span>
                                </button>
                            </div>
                            </fieldset>
                        </form>

                        {{-- Listado filtrado según pestaña activa --}}
                        <div class="space-y-3 border-t border-slate-100 pt-5 lg:col-span-6 lg:border-l lg:border-t-0 lg:pl-6 lg:pt-0">
                            <h3 class="text-sm font-bold text-slate-800">
                                {{ $esTabBecas ? 'Becas asignadas' : 'Descuentos configurados' }} ({{ count($listaModalActiva) }})
                            </h3>

                            @if ($listaModalActiva === [])
                                <div class="rounded-2xl border border-dashed border-slate-200 bg-slate-50/70 px-4 py-10 text-center">
                                    <p class="text-xs font-semibold text-slate-600">
                                        {{ $esTabBecas ? 'Aún no hay becas asignadas.' : 'Aún no hay descuentos creados.' }}
                                    </p>
                                    <p class="mt-1 text-[11px] text-slate-400">Usa el formulario de la izquierda para registrar {{ $esTabBecas ? 'la primera.' : 'el primero.' }}</p>
                                </div>
                            @else
                                <div class="space-y-2.5 max-h-[52vh] overflow-y-auto pr-1">
                                    @foreach ($listaModalActiva as $desc)
                                        @php
                                            $badgeDesc = CobrosPresentacion::badgeEstadoVigenciaDescuento((string) ($desc['estado_vigencia'] ?? 'inactivo'));
                                            $sinConcepto = ($desc['tarifa_cobro_id'] ?? null) === null;
                                        @endphp
                                        <div wire:key="desc-item-{{ $desc['id'] }}" class="rounded-xl border border-slate-200 bg-white p-3.5 shadow-sm">
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="min-w-0">
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        <p class="truncate text-sm font-bold text-slate-900">{{ $desc['nombre'] }}</p>
                                                        <span class="rounded-full border px-2 py-0.5 text-[10px] font-semibold {{ $badgeDesc['clases'] }}">
                                                            {{ $badgeDesc['label'] }}
                                                        </span>
                                                        @if ($sinConcepto)
                                                            <span class="rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800">
                                                                Sin concepto asignado
                                                            </span>
                                                        @endif
                                                    </div>
                                                    @if ($esTabBecas && ! empty($desc['estudiante_nombre']))
                                                        <p class="mt-0.5 text-xs font-semibold text-violet-700">
                                                            {{ $desc['estudiante_nombre'] }} · {{ $desc['estudiante_codigo'] ?? '' }}
                                                        </p>
                                                    @endif
                                                    <p class="mt-0.5 text-xs font-medium {{ $esTabBecas ? 'text-slate-700' : 'text-[#2563EB]' }}">
                                                        -{{ $desc['valor_etiqueta'] }} · {{ $desc['tarifa_nombre'] }}
                                                    </p>
                                                    <p class="mt-1 text-[11px] text-slate-500">
                                                        Vigencia: {{ ! empty($desc['fecha_inicio']) ? \Carbon\Carbon::parse($desc['fecha_inicio'])->format('d/m/Y') : '—' }}
                                                        al {{ ! empty($desc['fecha_fin']) ? \Carbon\Carbon::parse($desc['fecha_fin'])->format('d/m/Y') : '—' }}
                                                    </p>
                                                    @if (! empty($desc['alerta_enviada_at']))
                                                        <p class="mt-0.5 text-[11px] text-emerald-700">
                                                            Alerta enviada ({{ (int) ($desc['alerta_destinatarios_count'] ?? 0) }} est.) · {{ $desc['alerta_enviada_at'] }}
                                                        </p>
                                                    @endif
                                                </div>

                                                <button
                                                    type="button"
                                                    role="switch"
                                                    aria-checked="{{ ($desc['activo'] ?? false) ? 'true' : 'false' }}"
                                                    wire:click="alternarDescuentoActivo({{ (int) $desc['id'] }})"
                                                    @disabled($periodoSoloLectura)
                                                    title="{{ ($desc['activo'] ?? false) ? 'Desactivar' : 'Activar' }}"
                                                    class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition-colors disabled:cursor-not-allowed disabled:opacity-50 {{ ($desc['activo'] ?? false) ? 'bg-emerald-500' : 'bg-slate-300' }}"
                                                >
                                                    <span class="inline-block h-4 w-4 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ ($desc['activo'] ?? false) ? 'translate-x-4' : 'translate-x-0.5' }}"></span>
                                                </button>
                                            </div>

                                            @if (! $periodoSoloLectura)
                                            <div class="mt-2.5 flex items-center justify-end gap-2 border-t border-slate-100 pt-2">
                                                <button
                                                    type="button"
                                                    wire:click="editarDescuento({{ (int) $desc['id'] }})"
                                                    class="rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50"
                                                >
                                                    Editar
                                                </button>
                                                <button
                                                    type="button"
                                                    wire:click="eliminarDescuento({{ (int) $desc['id'] }})"
                                                    class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-100"
                                                >
                                                    Eliminar
                                                </button>
                                            </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- ===================================================================== --}}
    {{-- MODAL 3: REGISTRAR PAGO MANUAL (2 COLUMNAS + TARJETA DESCUENTO)       --}}
    {{-- ===================================================================== --}}
    @if ($modalPagoAbierto)
        @php
            $estSel = is_array($resumenEstudiantePago['estudiante'] ?? null) ? $resumenEstudiantePago['estudiante'] : null;
            $cobrosPendientesEst = (array) ($resumenEstudiantePago['cobros_pendientes'] ?? []);
            $tarifasOpcionalesEst = (array) ($resumenEstudiantePago['tarifas_opcionales'] ?? []);
            $pagosAnterioresEst = (array) ($resumenEstudiantePago['pagos_anteriores'] ?? []);
            $permiteAbonosSel = (bool) ($conceptoSeleccionado['permitir_abonos'] ?? true);

            $metodosPagoOpciones = [
                PagoCobro::METODO_EFECTIVO => 'Efectivo',
                PagoCobro::METODO_NEQUI_DAVIPLATA => 'Nequi / Daviplata',
                PagoCobro::METODO_TRANSFERENCIA => 'Transferencia',
                PagoCobro::METODO_TARJETA => 'Tarjeta',
            ];
        @endphp
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[2px]"
            wire:click.self="cerrarModalPago"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-pago-titulo"
        >
            <div class="flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h2 id="modal-pago-titulo" class="text-lg font-bold text-slate-900">Registrar Pago Manual</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Selecciona el estudiante, el concepto a pagar, aplica descuentos vigentes si corresponde y emite el comprobante.
                        </p>
                    </div>
                    <button
                        type="button"
                        wire:click="cerrarModalPago"
                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Cerrar registro de pago"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto px-6 py-5">
                    @error('pagoGeneral')
                        <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs font-medium text-rose-700">{{ $message }}</div>
                    @enderror

                    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                        {{-- IZQUIERDA: FORMULARIO DE REGISTRO --}}
                        <form wire:submit="confirmarPago" class="space-y-4 lg:col-span-7">
                            {{-- Selector de estudiante --}}
                            <div class="space-y-2">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">1. Estudiante</label>

                                @if ($estSel !== null)
                                    @php
                                        $carreraSel = trim((string) ($estSel['carrera'] ?? '')) !== ''
                                            ? trim((string) $estSel['carrera'])
                                            : 'Carrera sin asignar';
                                        $periodosSel = trim((string) ($estSel['periodos_label'] ?? ''));
                                    @endphp
                                    <div class="flex items-center justify-between gap-3 rounded-xl border border-blue-200 bg-blue-50/50 px-3.5 py-2.5">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $estSel['color_avatar'] ?? 'bg-blue-100 text-blue-700' }}">
                                                {{ $estSel['iniciales'] ?? 'E' }}
                                            </div>
                                            <div class="min-w-0">
                                                <p class="truncate text-sm font-bold text-slate-900">{{ $estSel['nombre'] }}</p>
                                                <p class="truncate text-xs text-slate-500">
                                                    {{ $estSel['codigo'] }} · {{ $carreraSel }}@if ($periodosSel !== '') · {{ $periodosSel }}@endif
                                                </p>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            wire:click="limpiarEstudiantePago"
                                            class="shrink-0 text-xs font-semibold text-[#2563EB] hover:underline"
                                        >
                                            Cambiar
                                        </button>
                                    </div>
                                @else
                                    <input
                                        type="text"
                                        wire:model.live.debounce.200ms="pagoBuscarEstudiante"
                                        placeholder="Buscar estudiante por nombre, código (EST-0001), carrera o correo..."
                                        class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                    >
                                    @if (trim($pagoBuscarEstudiante) !== '')
                                        <div class="max-h-48 space-y-1 overflow-y-auto rounded-xl border border-slate-200 bg-slate-50/40 p-1.5">
                                            @forelse ($estudiantesFiltradosPago as $estOpt)
                                                @php
                                                    $carreraOpt = trim((string) ($estOpt['carrera'] ?? '')) !== ''
                                                        ? trim((string) $estOpt['carrera'])
                                                        : 'Carrera sin asignar';
                                                    $periodosOpt = trim((string) ($estOpt['periodos_label'] ?? ''));
                                                @endphp
                                                <button
                                                    type="button"
                                                    wire:click="seleccionarEstudiantePago({{ (int) $estOpt['id'] }})"
                                                    class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-left transition hover:bg-white hover:shadow-sm"
                                                >
                                                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-[11px] font-bold {{ $estOpt['color_avatar'] ?? 'bg-blue-100 text-blue-700' }}">
                                                        {{ $estOpt['iniciales'] ?? 'E' }}
                                                    </div>
                                                    <div class="min-w-0 flex-1">
                                                        <p class="truncate text-xs font-semibold text-slate-800">{{ $estOpt['nombre'] }}</p>
                                                        <p class="truncate text-[11px] text-slate-500">
                                                            {{ $estOpt['codigo'] }} · {{ $carreraOpt }}@if ($periodosOpt !== '') · {{ $periodosOpt }}@endif
                                                        </p>
                                                    </div>
                                                </button>
                                            @empty
                                                <p class="px-3 py-4 text-center text-xs text-slate-500">No se encontraron estudiantes.</p>
                                            @endforelse
                                        </div>
                                    @endif
                                @endif
                                @error('pagoEstudianteId') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            @php
                                $bloqueadoPorMatricula = (bool) ($resumenPagoCalc['bloqueado_por_matricula'] ?? false);
                                $cuotaMatriculaIncluidaCalc = (int) ($resumenPagoCalc['cuota_matricula_incluida'] ?? 0);
                                $esMatriculaDistribuidaPagable = (bool) ($resumenPagoCalc['es_matricula_distribuida_pagable'] ?? false);
                                $columnasDistribucionDisponibles = (bool) ($resumenPagoCalc['columnas_distribucion_disponibles'] ?? false);
                                $mensualidadBaseSinMatr = max(0, (int) ($resumenPagoCalc['saldo_base'] ?? 0) - $cuotaMatriculaIncluidaCalc);
                            @endphp

                            {{-- Concepto a pagar --}}
                            <div class="space-y-1.5">
                                <label for="pago-concepto" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">2. Concepto o cuota</label>
                                <select
                                    id="pago-concepto"
                                    wire:model.live="pagoConceptoKey"
                                    @disabled($estSel === null)
                                    class="w-full rounded-xl border px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 disabled:bg-slate-100 {{ $bloqueadoPorMatricula ? 'border-rose-400 bg-rose-50/30 text-rose-900 focus:border-rose-500 focus:ring-rose-500/20' : 'border-slate-200 bg-white text-slate-800 focus:border-[#2563EB] focus:ring-[#2563EB]/20' }}"
                                >
                                    <option value="">Selecciona un concepto...</option>
                                    @if ($cobrosPendientesEst !== [])
                                        <optgroup label="Cobros pendientes">
                                            @foreach ($cobrosPendientesEst as $cPend)
                                                @php
                                                    $estaMatSelOpt = (bool) ($resumenEstudiantePago['esta_matriculado'] ?? false);
                                                    $reqMatriculaOpt = CobrosService::tipoRequiereMatriculaPrevia(
                                                        (string) ($cPend['tarifa_tipo'] ?? ''),
                                                        (string) ($cPend['tarifa_nombre'] ?? $cPend['etiqueta_concepto'] ?? '')
                                                    ) && ! $estaMatSelOpt;
                                                    $cuotaMatOpt = (int) ($cPend['cuota_matricula_incluida'] ?? 0);
                                                @endphp
                                                <option value="cobro:{{ $cPend['id'] }}">
                                                    {{ $cPend['etiqueta_selector'] ?? $cPend['etiqueta_concepto'] }} — Saldo {{ CobrosPresentacion::formatearCop((int) $cPend['saldo']) }}
                                                    @if ($reqMatriculaOpt)
                                                        (Requiere matrícula previa)
                                                    @endif
                                                    @if ($cuotaMatOpt > 0)
                                                        (Incluye +{{ CobrosPresentacion::formatearCop($cuotaMatOpt) }} matrícula)
                                                    @endif
                                                    @if (! empty($cPend['becas_activas']))
                                                        (Beca activa)
                                                    @endif
                                                    @if (is_array($cPend['descuento_activo'] ?? null))
                                                        (Descuento activo)
                                                    @endif
                                                </option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                    @if ($tarifasOpcionalesEst !== [] && ! $periodoSoloLectura)
                                        <optgroup label="Conceptos opcionales / individuales">
                                            @foreach ($tarifasOpcionalesEst as $tOpc)
                                                @php
                                                    $estaMatSelOpc = (bool) ($resumenEstudiantePago['esta_matriculado'] ?? false);
                                                    $reqMatriculaOpc = CobrosService::tipoRequiereMatriculaPrevia(
                                                        (string) ($tOpc['tipo'] ?? ''),
                                                        (string) ($tOpc['nombre'] ?? '')
                                                    ) && ! $estaMatSelOpc;
                                                    $cuotaMatOpc = (int) ($tOpc['cuota_matricula_incluida'] ?? 0);
                                                    $valOpcBase = ((bool) ($tOpc['pago_a_cuotas'] ?? false) && (int) ($tOpc['monto_cuota'] ?? 0) > 0)
                                                        ? (int) $tOpc['monto_cuota']
                                                        : (int) $tOpc['valor'];
                                                    $valOpc = $valOpcBase + $cuotaMatOpc;
                                                @endphp
                                                <option value="tarifa:{{ $tOpc['id'] }}">
                                                    {{ $tOpc['etiqueta_selector'] ?? $tOpc['nombre'] }} — {{ CobrosPresentacion::formatearCop($valOpc) }}
                                                    @if ($reqMatriculaOpc)
                                                        (Requiere matrícula previa)
                                                    @endif
                                                    @if ($cuotaMatOpc > 0)
                                                        (Incluye +{{ CobrosPresentacion::formatearCop($cuotaMatOpc) }} matrícula)
                                                    @endif
                                                    @if (! empty($tOpc['becas_activas']))
                                                        (Beca activa)
                                                    @endif
                                                    @if (is_array($tOpc['descuento_activo'] ?? null))
                                                        (Descuento activo)
                                                    @endif
                                                </option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                </select>
                                @error('pagoConceptoKey') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            @php
                                $esConceptoMatriculaPago = $estSel !== null
                                    && $conceptoSeleccionado !== null
                                    && CobrosService::esConceptoQueIncluyeMatricula(
                                        (string) ($conceptoSeleccionado['tarifa_tipo'] ?? ''),
                                        (string) ($conceptoSeleccionado['tarifa_nombre'] ?? $conceptoSeleccionado['etiqueta'] ?? '')
                                    );
                            @endphp

                            @if ($esConceptoMatriculaPago && $programasActivos !== [])
                                <div wire:key="bloque-programa-matricula-pago" class="space-y-3 rounded-2xl border border-indigo-200 bg-indigo-50/40 p-3.5">
                                    <div class="space-y-1.5">
                                        <label for="pago-programa" class="block text-xs font-semibold uppercase tracking-wide text-indigo-900">
                                            Programa o curso a matricular
                                        </label>
                                        <select
                                            id="pago-programa"
                                            wire:model.live="pagoProgramaId"
                                            class="w-full rounded-xl border border-indigo-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                        >
                                            <option value="">Selecciona un programa o curso...</option>
                                            @foreach ($programasActivos as $progOpt)
                                                <option value="{{ $progOpt['id'] }}">
                                                    {{ $progOpt['nombre'] }}@if (! empty($progOpt['periodo_etiqueta'])) · {{ $progOpt['periodo_etiqueta'] }}@endif
                                                </option>
                                            @endforeach
                                        </select>
                                        @error('pagoProgramaId') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                    </div>

                                    @if (is_array($programaSeleccionadoPago))
                                        <div class="rounded-xl border border-indigo-100 bg-white p-3 text-xs">
                                            <div class="flex flex-wrap items-start justify-between gap-2">
                                                <div class="min-w-0 space-y-0.5">
                                                    <p class="font-bold text-slate-900">{{ $programaSeleccionadoPago['nombre'] }}</p>
                                                    <p class="text-[11px] text-slate-500">
                                                        {{ $programaSeleccionadoPago['modalidad_etiqueta'] ?? $programaSeleccionadoPago['modalidad_badge'] ?? '' }}
                                                        @if (! empty($programaSeleccionadoPago['periodo_etiqueta']))
                                                            · {{ $programaSeleccionadoPago['periodo_etiqueta'] }}
                                                        @endif
                                                    </p>
                                                </div>
                                                @if ((int) ($programaSeleccionadoPago['valor_cop'] ?? 0) > 0)
                                                    <span class="inline-flex shrink-0 items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700">
                                                        Tarifa: {{ CobrosPresentacion::formatearCop((int) $programaSeleccionadoPago['valor_cop'], true) }}
                                                    </span>
                                                @endif
                                            </div>

                                            @if (! empty($programaSeleccionadoPago['duracion_etiqueta']))
                                                <p class="mt-1.5 text-[11px] font-medium text-indigo-800">
                                                    Duración: <strong>{{ $programaSeleccionadoPago['duracion_etiqueta'] }}</strong>
                                                </p>
                                            @endif
                                        </div>

                                        @if ((bool) ($programaSeleccionadoPago['usa_duracion_programa'] ?? false) && (int) ($programaSeleccionadoPago['duracion_ciclos'] ?? 0) > 0)
                                            @php
                                                $unidadCicloMatricula = (string) ($programaSeleccionadoPago['unidad_duracion_singular'] ?? 'Semestre');
                                                $maxCiclosMatricula = (int) $programaSeleccionadoPago['duracion_ciclos'];
                                            @endphp
                                            <div wire:key="selector-ciclo-cursando-matricula" class="space-y-1.5">
                                                <label for="pago-ciclo-cursando" class="block text-xs font-semibold text-indigo-900">
                                                    {{ $unidadCicloMatricula }}
                                                </label>
                                                <select
                                                    id="pago-ciclo-cursando"
                                                    wire:model.live="pagoCicloCursando"
                                                    class="w-full rounded-xl border border-indigo-200 bg-white px-3.5 py-2 text-sm text-slate-800 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                                >
                                                    @for ($n = 1; $n <= $maxCiclosMatricula; $n++)
                                                        <option value="{{ $n }}">{{ $n }}</option>
                                                    @endfor
                                                </select>
                                                <p class="text-[11px] text-indigo-700">
                                                    Selecciona a qué {{ mb_strtolower($unidadCicloMatricula, 'UTF-8') }} (de {{ $maxCiclosMatricula }}) se matricula el estudiante.
                                                </p>
                                                @error('pagoCicloCursando') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                            </div>
                                        @endif
                                    @endif
                                </div>
                            @endif

                            @if ($bloqueadoPorMatricula)
                                <div role="alert" wire:key="alerta-matricula-requerida" class="flex items-start gap-2.5 rounded-2xl border border-rose-300 bg-rose-50 p-3.5 text-xs text-rose-900">
                                    <svg class="mt-0.5 h-4 w-4 shrink-0 text-rose-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                                        <line x1="12" y1="9" x2="12" y2="13"/>
                                        <line x1="12" y1="17" x2="12.01" y2="17"/>
                                    </svg>
                                    <div class="space-y-0.5">
                                        <p class="font-bold text-rose-950">Matrícula previa requerida</p>
                                        <p class="leading-relaxed">
                                            Este estudiante debe matricularse antes de realizar pagos. Registra primero la matrícula (pago total o cuota mínima) o un concepto combinado que incluya matrícula.
                                        </p>
                                    </div>
                                </div>
                            @endif

                            @if ($cuotaMatriculaIncluidaCalc > 0 && ($resumenPagoCalc['tarifa_tipo'] ?? '') === TarifaCobro::TIPO_MENSUALIDAD)
                                <div class="rounded-2xl border border-blue-200 bg-blue-50/70 p-3.5 text-xs text-blue-950">
                                    <p class="font-bold">Cuota automática de matrícula incluida: +{{ CobrosPresentacion::formatearCop($cuotaMatriculaIncluidaCalc, true) }}</p>
                                    <p class="mt-0.5 text-[11px] text-blue-800">
                                        Mensualidad base {{ CobrosPresentacion::formatearCop($mensualidadBaseSinMatr) }} + Cuota matrícula {{ CobrosPresentacion::formatearCop($cuotaMatriculaIncluidaCalc) }} = <strong>{{ CobrosPresentacion::formatearCop((int) $resumenPagoCalc['saldo_base']) }}</strong>
                                    </p>
                                </div>
                            @elseif ($cuotaMatriculaIncluidaCalc > 0)
                                <div class="rounded-2xl border border-blue-200 bg-blue-50/70 p-3.5 text-xs text-blue-950">
                                    <p class="font-bold">Saldo de matrícula incluido: +{{ CobrosPresentacion::formatearCop($cuotaMatriculaIncluidaCalc, true) }}</p>
                                    <p class="mt-0.5 text-[11px] text-blue-800">
                                        Valor base {{ CobrosPresentacion::formatearCop($mensualidadBaseSinMatr) }} + Saldo matrícula {{ CobrosPresentacion::formatearCop($cuotaMatriculaIncluidaCalc) }} = <strong>{{ CobrosPresentacion::formatearCop((int) $resumenPagoCalc['saldo_base']) }}</strong>
                                    </p>
                                </div>
                            @elseif ($esMatriculaDistribuidaPagable)
                                <div class="rounded-2xl border border-blue-200 bg-blue-50/70 p-3.5 text-xs text-blue-950">
                                    <p class="font-bold">Matrícula con saldo distribuido</p>
                                    <p class="mt-0.5 text-[11px] text-blue-800">
                                        Si el estudiante paga este saldo por aparte ahora, se descontará automáticamente del valor de contado y de las cuotas mensuales pendientes.
                                    </p>
                                </div>
                            @endif

                            {{-- TARJETAS COMPACTAS DE DESCUENTOS DISPONIBLES (SCROLL HORIZONTAL) --}}
                            @if ($descuentosDisponiblesPago !== [])
                                <div class="space-y-1.5 rounded-xl border border-emerald-200/80 bg-emerald-50/40 p-2.5">
                                    <div class="flex items-center justify-between gap-2 px-0.5">
                                        <span class="text-[11px] font-bold uppercase tracking-wide text-emerald-900">
                                            Descuentos disponibles ({{ count($descuentosDisponiblesPago) }})
                                        </span>
                                        @if ($aplicarDescuento && $descuentoActivoPago !== null)
                                            <span class="rounded-full bg-emerald-600 px-2 py-0.5 text-[10px] font-bold text-white">
                                                Ahorro -{{ CobrosPresentacion::formatearCop((int) ($descuentoActivoPago['monto_descuento'] ?? 0)) }}
                                            </span>
                                        @elseif (count($descuentosDisponiblesPago) > 1)
                                            <span class="text-[10px] font-medium text-emerald-800">
                                                Activa el descuento a aplicar
                                            </span>
                                        @endif
                                    </div>

                                    <div class="flex gap-2 overflow-x-auto pb-1.5">
                                        @foreach ($descuentosDisponiblesPago as $descOpt)
                                            @php
                                                $descOptId = (int) ($descOpt['id'] ?? 0);
                                                $descOptActivo = $aplicarDescuento
                                                    && $descuentoActivoPago !== null
                                                    && (int) ($descuentoActivoPago['id'] ?? 0) === $descOptId;
                                            @endphp
                                            <div
                                                wire:key="desc-pago-card-{{ $descOptId }}"
                                                class="w-[195px] shrink-0 rounded-xl border p-2.5 transition {{ $descOptActivo ? 'border-emerald-500 bg-white shadow-sm ring-1 ring-emerald-500/20' : 'border-slate-200 bg-white/80 hover:border-emerald-200' }}"
                                            >
                                                <div class="flex items-center justify-between gap-2">
                                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold {{ $descOptActivo ? 'bg-emerald-600 text-white' : 'bg-emerald-100 text-emerald-800' }}">
                                                        -{{ $descOpt['valor_etiqueta'] ?? '' }}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        role="switch"
                                                        aria-checked="{{ $descOptActivo ? 'true' : 'false' }}"
                                                        aria-label="Aplicar descuento {{ $descOpt['nombre'] ?? '' }}"
                                                        wire:click="alternarDescuentoPago({{ $descOptId }})"
                                                        class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition-colors {{ $descOptActivo ? 'bg-emerald-600' : 'bg-slate-300' }}"
                                                    >
                                                        <span class="inline-block h-4 w-4 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $descOptActivo ? 'translate-x-4' : 'translate-x-0.5' }}"></span>
                                                    </button>
                                                </div>
                                                <p class="mt-1.5 truncate text-xs font-bold text-slate-900" title="{{ $descOpt['nombre'] ?? '' }}">
                                                    {{ $descOpt['nombre'] ?? '' }}
                                                </p>
                                                <div class="mt-1 flex items-center justify-between gap-1 text-[10px] text-slate-500">
                                                    <span class="font-semibold text-emerald-700">
                                                        -{{ CobrosPresentacion::formatearCop((int) ($descOpt['monto_descuento'] ?? 0)) }}
                                                    </span>
                                                    <span>
                                                        hasta {{ ! empty($descOpt['fecha_fin']) ? \Carbon\Carbon::parse($descOpt['fecha_fin'])->format('d/m') : '—' }}
                                                    </span>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                    @error('aplicarDescuento') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            @endif

                            {{-- Tipo de pago: Total / Abono parcial --}}
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div class="space-y-1.5">
                                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Tipo de pago</label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <button
                                            type="button"
                                            wire:click="seleccionarTipoPago('{{ PagoCobro::TIPO_TOTAL }}')"
                                            class="rounded-xl border px-3 py-2 text-xs font-semibold transition {{ $pagoTipo === PagoCobro::TIPO_TOTAL ? 'border-[#2563EB] bg-blue-50 text-[#2563EB]' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                                        >
                                            Pago total
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="seleccionarTipoPago('{{ PagoCobro::TIPO_ABONO }}')"
                                            @disabled(! $permiteAbonosSel)
                                            class="rounded-xl border px-3 py-2 text-xs font-semibold transition disabled:cursor-not-allowed disabled:opacity-40 {{ $pagoTipo === PagoCobro::TIPO_ABONO ? 'border-[#2563EB] bg-blue-50 text-[#2563EB]' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                                        >
                                            Abono parcial
                                        </button>
                                    </div>
                                    @error('pagoTipo') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>

                                <div class="space-y-1.5">
                                    <label for="pago-fecha" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Fecha de pago</label>
                                    <input
                                        id="pago-fecha"
                                        type="date"
                                        wire:model.live="pagoFecha"
                                        class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                    >
                                    @error('pagoFecha') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            {{-- Monto recibido y total calculado --}}
                            @php
                                $esMatriculaSel = ($resumenPagoCalc['tarifa_tipo'] ?? '') === TarifaCobro::TIPO_MATRICULA;
                                $abonoMinimoSel = (int) ($resumenPagoCalc['abono_minimo'] ?? 0);
                                $permiteAbonosCalc = (bool) ($resumenPagoCalc['permitir_abonos'] ?? true);
                                $montoIngresadoCalc = (int) ($resumenPagoCalc['monto_ingresado'] ?? 0);
                                $saldoRestanteAbono = (int) ($resumenPagoCalc['saldo_restante_abono'] ?? 0);
                                $mensualidadesPendientesCount = (int) ($resumenPagoCalc['mensualidades_pendientes_count'] ?? 0);
                                $mostrarDistribucionMatricula = $esMatriculaSel
                                    && ! $esMatriculaDistribuidaPagable
                                    && $pagoTipo === PagoCobro::TIPO_ABONO
                                    && $saldoRestanteAbono > 0
                                    && ($abonoMinimoSel <= 0 || $montoIngresadoCalc >= $abonoMinimoSel);
                                $cuotaExtraPreview = $mensualidadesPendientesCount > 0
                                    ? intdiv($saldoRestanteAbono, $mensualidadesPendientesCount)
                                    : 0;
                            @endphp
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
                                    <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Pago total</p>
                                    <p class="mt-0.5 text-lg font-bold text-slate-900">
                                        {{ CobrosPresentacion::formatearCop((int) $resumenPagoCalc['total_a_pagar']) }}@if ($esMatriculaSel && $abonoMinimoSel > 0 && $permiteAbonosCalc) <span class="text-sm font-semibold text-slate-500">/ mín {{ CobrosPresentacion::formatearCop($abonoMinimoSel) }}</span>@endif
                                    </p>
                                    @if ((int) ($resumenPagoCalc['beca_monto'] ?? 0) > 0)
                                        <p class="text-[11px] text-violet-700">
                                            Incluye beca de -{{ CobrosPresentacion::formatearCop((int) $resumenPagoCalc['beca_monto']) }}
                                        </p>
                                    @endif
                                    @if ((int) ($resumenPagoCalc['descuento_monto'] ?? 0) > 0)
                                        <p class="text-[11px] text-emerald-700">
                                            Incluye descuento de -{{ CobrosPresentacion::formatearCop((int) $resumenPagoCalc['descuento_monto']) }}
                                        </p>
                                    @endif
                                </div>

                                <div class="space-y-1">
                                    <label for="pago-monto" class="block text-xs font-semibold text-slate-700">Monto recibido (COP)</label>
                                    <input
                                        id="pago-monto"
                                        type="text"
                                        inputmode="numeric"
                                        wire:model.live.debounce.250ms="pagoMonto"
                                        placeholder="Ej. 150000"
                                        class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm font-bold text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                    >
                                    @error('pagoMonto') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            @if ($mostrarDistribucionMatricula)
                                @php
                                    $puedeActivarDistribucion = $mensualidadesPendientesCount > 0 || $columnasDistribucionDisponibles;
                                @endphp
                                <div class="rounded-2xl border {{ $puedeActivarDistribucion ? 'border-blue-200 bg-blue-50/50' : 'border-slate-200 bg-slate-50' }} p-3.5">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0 space-y-1">
                                            <p class="text-xs font-bold {{ $puedeActivarDistribucion ? 'text-blue-950' : 'text-slate-700' }}">
                                                Distribuir saldo restante en mensualidades
                                            </p>
                                            @if ($mensualidadesPendientesCount > 0)
                                                <p class="text-[11px] text-blue-900/90">
                                                    Saldo restante: <strong>{{ CobrosPresentacion::formatearCop($saldoRestanteAbono) }}</strong>
                                                    → +{{ CobrosPresentacion::formatearCop($cuotaExtraPreview) }} en cada una de las
                                                    <strong>{{ $mensualidadesPendientesCount }}</strong> {{ $mensualidadesPendientesCount === 1 ? 'mensualidad pendiente' : 'mensualidades pendientes' }}; se cobrará automáticamente en los próximos pagos mensuales y la matrícula quedará <strong>Al Día</strong>.
                                                </p>
                                            @elseif ($columnasDistribucionDisponibles)
                                                <p class="text-[11px] text-blue-900/90">
                                                    Guardar configuración: cuando configures las mensualidades de este estudiante, el saldo restante (<strong>{{ CobrosPresentacion::formatearCop($saldoRestanteAbono) }}</strong>) se dividirá automáticamente entre los meses que deba pagar.
                                                </p>
                                            @else
                                                <p class="text-[11px] text-slate-500">
                                                    No hay mensualidades pendientes para este estudiante; el saldo restante permanecerá en la matrícula.
                                                </p>
                                            @endif
                                        </div>

                                        <button
                                            type="button"
                                            role="switch"
                                            aria-checked="{{ $distribuirSaldoMensualidades ? 'true' : 'false' }}"
                                            aria-label="Distribuir saldo restante en mensualidades"
                                            wire:click="alternarDistribuirSaldoMensualidades"
                                            @disabled(! $puedeActivarDistribucion)
                                            class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors disabled:cursor-not-allowed disabled:opacity-50 {{ $distribuirSaldoMensualidades ? 'bg-[#2563EB]' : 'bg-slate-300' }}"
                                        >
                                            <span class="inline-block h-5 w-5 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $distribuirSaldoMensualidades ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                                        </button>
                                    </div>
                                    @error('distribuirSaldoMensualidades') <p class="mt-2 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            @endif

                            {{-- Método de pago --}}
                            <div class="space-y-1.5">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Método de pago</label>
                                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    @foreach ($metodosPagoOpciones as $metKey => $metLabel)
                                        <button
                                            type="button"
                                            wire:click="seleccionarMetodoPago('{{ $metKey }}')"
                                            class="rounded-xl border px-2.5 py-2 text-xs font-semibold transition {{ $pagoMetodo === $metKey ? 'border-[#2563EB] bg-[#2563EB] text-white shadow-sm' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                                        >
                                            {{ $metLabel }}
                                        </button>
                                    @endforeach
                                </div>
                                @error('pagoMetodo') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            {{-- Referencia y soporte --}}
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div class="space-y-1">
                                    <label for="pago-referencia" class="block text-xs font-semibold text-slate-700">Referencia / Comprobante (opcional)</label>
                                    <input
                                        id="pago-referencia"
                                        type="text"
                                        wire:model="pagoReferencia"
                                        placeholder="Ej. NQ-84512"
                                        class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                    >
                                    @error('pagoReferencia') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>

                                <div class="space-y-1">
                                    <label for="pago-soporte-{{ $pagoSoporteInputKey }}" class="block text-xs font-semibold text-slate-700">Soporte (PDF/JPG/PNG, máx. 5 MB)</label>
                                    <div class="flex items-center gap-2">
                                        <input
                                            id="pago-soporte-{{ $pagoSoporteInputKey }}"
                                            wire:key="pago-soporte-input-{{ $pagoSoporteInputKey }}"
                                            type="file"
                                            wire:model="pagoSoporte"
                                            accept=".pdf,.jpg,.jpeg,.png"
                                            class="block w-full text-xs text-slate-600 file:mr-2.5 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-slate-700 hover:file:bg-slate-200"
                                        >
                                        @if ($pagoSoporte)
                                            <button type="button" wire:click="quitarSoportePago" class="shrink-0 text-xs font-semibold text-rose-600 hover:underline">
                                                Quitar
                                            </button>
                                        @endif
                                    </div>
                                    <div wire:loading wire:target="pagoSoporte" class="text-[11px] text-[#2563EB]">Cargando archivo...</div>
                                    @error('pagoSoporte') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            {{-- Enviar recibo --}}
                            <div class="flex items-center justify-between rounded-xl border border-slate-200 px-3.5 py-2.5">
                                <div>
                                    <p class="text-xs font-semibold text-slate-800">Enviar recibo al estudiante</p>
                                    <p class="text-[11px] text-slate-500">Envía una notificación en el portal y una copia en PDF al correo electrónico registrado.</p>
                                </div>
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked="{{ $pagoEnviarRecibo ? 'true' : 'false' }}"
                                    wire:click="$toggle('pagoEnviarRecibo')"
                                    class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors {{ $pagoEnviarRecibo ? 'bg-[#2563EB]' : 'bg-slate-300' }}"
                                >
                                    <span class="inline-block h-5 w-5 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $pagoEnviarRecibo ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                                </button>
                            </div>

                            {{-- Botones --}}
                            @if ($bloqueadoPorMatricula)
                                <p class="text-right text-[11px] font-semibold text-rose-600">
                                    No puedes registrar este pago: el estudiante debe matricularse primero.
                                </p>
                            @endif
                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-4">
                                <button
                                    type="button"
                                    wire:click="abrirVistaPreviaRecibo"
                                    @disabled($conceptoSeleccionado === null || $bloqueadoPorMatricula)
                                    class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                >
                                    Vista previa recibo
                                </button>

                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        wire:click="cerrarModalPago"
                                        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                    >
                                        Cancelar
                                    </button>
                                    @if ($bloqueadoPorMatricula)
                                        <button
                                            type="button"
                                            wire:key="btn-confirmar-pago-bloqueado"
                                            disabled
                                            aria-disabled="true"
                                            title="Este estudiante debe matricularse antes de realizar pagos."
                                            class="inline-flex cursor-not-allowed items-center gap-1.5 rounded-xl bg-slate-300 px-5 py-2 text-xs font-semibold text-slate-500"
                                        >
                                            <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                                                <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                                            </svg>
                                            <span>Confirmar y Registrar Pago</span>
                                        </button>
                                    @else
                                        <button
                                            type="submit"
                                            wire:key="btn-confirmar-pago-activo"
                                            wire:loading.attr="disabled"
                                            wire:target="confirmarPago,pagoSoporte"
                                            class="rounded-xl bg-[#2563EB] px-5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                                        >
                                            <span wire:loading.remove wire:target="confirmarPago">Confirmar y Registrar Pago</span>
                                            <span wire:loading wire:target="confirmarPago">Registrando...</span>
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </form>

                        {{-- DERECHA: RESUMEN DE CUENTA DEL ESTUDIANTE --}}
                        <div class="space-y-4 lg:col-span-5">
                            <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
                                <h3 class="text-xs font-bold uppercase tracking-wide text-slate-500">Resumen del Estudiante</h3>

                                @if ($resumenEstudiantePago === null)
                                    <p class="mt-4 py-8 text-center text-xs text-slate-500">
                                        Selecciona un estudiante para consultar su saldo pendiente, abonos realizados e historial de pagos.
                                    </p>
                                @else
                                    <div class="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                                        <div class="rounded-xl border border-slate-200 bg-white p-3">
                                            <p class="text-[10px] font-semibold uppercase text-slate-400">Total pagado</p>
                                            <p class="mt-0.5 text-sm font-bold text-emerald-600">
                                                {{ CobrosPresentacion::formatearCop((int) ($resumenEstudiantePago['total_pagado'] ?? 0)) }}
                                            </p>
                                        </div>
                                        <div class="rounded-xl border border-slate-200 bg-white p-3">
                                            <p class="text-[10px] font-semibold uppercase text-slate-400">Saldo pendiente</p>
                                            <p class="mt-0.5 text-sm font-bold text-rose-600">
                                                {{ CobrosPresentacion::formatearCop((int) ($resumenEstudiantePago['saldo_pendiente'] ?? 0)) }}
                                            </p>
                                        </div>
                                        <div class="rounded-xl border border-slate-200 bg-white p-3">
                                            <p class="text-[10px] font-semibold uppercase text-slate-400">Financiar a meses</p>
                                            <div class="mt-1 flex items-center justify-between gap-2">
                                                <span class="text-[11px] font-semibold {{ $financiarAMesesPago ? 'text-[#2563EB]' : 'text-slate-500' }}">
                                                    {{ $financiarAMesesPago ? 'Activo' : 'Inactivo' }}
                                                </span>
                                                <button
                                                    type="button"
                                                    role="switch"
                                                    aria-checked="{{ $financiarAMesesPago ? 'true' : 'false' }}"
                                                    aria-label="Financiar a meses"
                                                    wire:click="alternarFinanciarAMesesEstudiante"
                                                    wire:loading.attr="disabled"
                                                    wire:target="alternarFinanciarAMesesEstudiante"
                                                    @disabled($periodoSoloLectura)
                                                    class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition-colors disabled:cursor-not-allowed disabled:opacity-50 {{ $financiarAMesesPago ? 'bg-[#2563EB]' : 'bg-slate-300' }}"
                                                >
                                                    <span class="inline-block h-4 w-4 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $financiarAMesesPago ? 'translate-x-4' : 'translate-x-0.5' }}"></span>
                                                </button>
                                            </div>
                                            @error('financiarAMesesPago') <p class="mt-1 text-[10px] text-rose-600">{{ $message }}</p> @enderror
                                        </div>
                                    </div>

                                    <div class="mt-3 space-y-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-slate-600">Estado de matrícula</span>
                                            @if ($resumenEstudiantePago['esta_matriculado'] ?? false)
                                                @if ((int) ($resumenEstudiantePago['saldo_matricula'] ?? 0) > 0)
                                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">
                                                        ✓ Matriculado (Debe {{ CobrosPresentacion::formatearCop((int) $resumenEstudiantePago['saldo_matricula']) }} de matrícula)
                                                    </span>
                                                @elseif ((int) ($resumenEstudiantePago['saldo_matricula_distribuido_pendiente'] ?? 0) > 0)
                                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">
                                                        ✓ Matriculado ({{ CobrosPresentacion::formatearCop((int) $resumenEstudiantePago['saldo_matricula_distribuido_pendiente']) }} distribuidos)
                                                    </span>
                                                @else
                                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">✓ Matriculado</span>
                                                @endif
                                            @else
                                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-700">
                                                    ⚠ Sin matricular
                                                </span>
                                            @endif
                                        </div>

                                        @if (! empty($resumenEstudiantePago['inscripcion_programa']))
                                            @php
                                                $insProgRes = $resumenEstudiantePago['inscripcion_programa'];
                                            @endphp
                                            <div class="flex items-center justify-between gap-2 border-t border-slate-100 pt-2">
                                                <span class="text-slate-600">Programa inscrito</span>
                                                <div class="flex flex-wrap items-center justify-end gap-1.5 text-right">
                                                    <span class="font-semibold text-slate-800">{{ $insProgRes['programa_nombre'] ?? '' }}</span>
                                                    @if (! empty($insProgRes['nivel_etiqueta']))
                                                        <span class="rounded-full bg-indigo-100 px-2 py-0.5 text-[10px] font-bold text-indigo-700">
                                                            {{ $insProgRes['nivel_etiqueta'] }}
                                                        </span>
                                                    @endif
                                                </div>
                                            </div>
                                        @endif

                                        @if (! $periodoSoloLectura && ! empty($resumenEstudiantePago['cobro_matricula_pendiente_id']) && (int) ($resumenEstudiantePago['saldo_matricula'] ?? 0) > 0)
                                            <button
                                                type="button"
                                                wire:click="distribuirMatriculaPendiente({{ (int) $resumenEstudiantePago['cobro_matricula_pendiente_id'] }})"
                                                class="w-full rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1.5 text-[11px] font-semibold text-[#2563EB] transition hover:bg-blue-100"
                                            >
                                                Distribuir saldo de matrícula ({{ CobrosPresentacion::formatearCop((int) $resumenEstudiantePago['saldo_matricula']) }}) en mensualidades
                                            </button>
                                        @endif
                                    </div>

                                    {{-- Becas asignadas al estudiante (debajo de Estado de matrícula) --}}
                                    @if ($becasEstudiantePago !== [])
                                        <div class="mt-3 space-y-2 rounded-xl border border-violet-200 bg-violet-50/50 p-3 text-xs">
                                            <p class="text-[11px] font-bold uppercase tracking-wide text-violet-800">
                                                Becas del estudiante ({{ count($becasEstudiantePago) }})
                                            </p>
                                            <div class="space-y-2">
                                                @foreach ($becasEstudiantePago as $becaEst)
                                                    @php
                                                        $becaId = (int) ($becaEst['id'] ?? 0);
                                                        $becaTarifaId = (int) ($becaEst['tarifa_cobro_id'] ?? 0);
                                                        $conceptoTarifaIdSel = (int) ($conceptoSeleccionado['tarifa_cobro_id'] ?? 0);
                                                        $conceptoTarifaOrigenIdSel = (int) ($conceptoSeleccionado['tarifa_origen_id'] ?? 0);
                                                        $esHeredadaDeContado = $conceptoTarifaOrigenIdSel > 0 && $becaTarifaId === $conceptoTarifaOrigenIdSel;
                                                        $tarifaMatchBeca = $becaTarifaId > 0 && ($becaTarifaId === $conceptoTarifaIdSel || $esHeredadaDeContado);
                                                        $fechaPagoRef = $pagoFecha !== '' ? $pagoFecha : \Carbon\Carbon::now(CobrosService::ZONA_HORARIA)->toDateString();
                                                        $fechaVencRef = $conceptoSeleccionado['fecha_vencimiento'] ?? null;
                                                        $fiBeca = (string) ($becaEst['fecha_inicio'] ?? '');
                                                        $ffBeca = (string) ($becaEst['fecha_fin'] ?? '');
                                                        $vigenteEnFecha = ($fiBeca !== '' && $ffBeca !== '') && (
                                                            ($fechaPagoRef >= $fiBeca && $fechaPagoRef <= $ffBeca)
                                                            || ($fechaVencRef !== null && $fechaVencRef >= $fiBeca && $fechaVencRef <= $ffBeca)
                                                        );
                                                        $becaCompatible = $conceptoSeleccionado !== null
                                                            && $tarifaMatchBeca
                                                            && $vigenteEnFecha
                                                            && (int) ($conceptoSeleccionado['pagado'] ?? 0) === 0;
                                                        $estaBecaActivaPago = $aplicarBeca
                                                            && $becaActivaPago !== null
                                                            && (int) ($becaActivaPago['id'] ?? 0) === $becaId;
                                                    @endphp
                                                    <div wire:key="beca-pago-item-{{ $becaId }}" class="rounded-lg border {{ $estaBecaActivaPago ? 'border-violet-400 bg-white shadow-sm' : 'border-violet-200/80 bg-white/80' }} px-2.5 py-2">
                                                        <div class="flex items-start justify-between gap-2">
                                                            <div class="min-w-0 space-y-0.5">
                                                                <div class="flex flex-wrap items-center gap-1.5">
                                                                    <p class="truncate font-bold text-slate-900">{{ $becaEst['nombre'] ?? 'Beca' }}</p>
                                                                    <span class="rounded-full bg-violet-100 px-1.5 py-0.5 text-[10px] font-bold text-violet-700">
                                                                        -{{ $becaEst['valor_etiqueta'] ?? '' }}
                                                                    </span>
                                                                </div>
                                                                <p class="text-[10px] text-slate-500">
                                                                    {{ ! empty($becaEst['fecha_inicio']) ? \Carbon\Carbon::parse($becaEst['fecha_inicio'])->format('d/m/Y') : '—' }}
                                                                    –
                                                                    {{ ! empty($becaEst['fecha_fin']) ? \Carbon\Carbon::parse($becaEst['fecha_fin'])->format('d/m/Y') : '—' }}
                                                                </p>
                                                                @if ($becaCompatible && $esHeredadaDeContado)
                                                                    <p class="text-[10px] font-medium text-violet-700">
                                                                        Aplicada sobre mensualidad (desde {{ $becaEst['tarifa_nombre'] ?? 'Contado' }})
                                                                    </p>
                                                                @elseif ($tarifaMatchBeca && ! $vigenteEnFecha)
                                                                    <p class="text-[10px] font-medium text-amber-700">
                                                                        Fuera de vigencia para este pago
                                                                    </p>
                                                                @elseif (! $tarifaMatchBeca)
                                                                    <p class="text-[10px] font-medium text-amber-700">
                                                                        Aplica a: {{ $becaEst['tarifa_nombre'] ?? 'Concepto' }}
                                                                    </p>
                                                                @endif
                                                            </div>
                                                            <button
                                                                type="button"
                                                                role="switch"
                                                                aria-checked="{{ $estaBecaActivaPago ? 'true' : 'false' }}"
                                                                aria-label="Aplicar beca {{ $becaEst['nombre'] ?? '' }}"
                                                                wire:click="alternarBecaPago({{ $becaId }})"
                                                                @disabled(! $becaCompatible)
                                                                class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition-colors disabled:cursor-not-allowed disabled:opacity-40 {{ $estaBecaActivaPago ? 'bg-violet-600' : 'bg-slate-300' }}"
                                                            >
                                                                <span class="inline-block h-4 w-4 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $estaBecaActivaPago ? 'translate-x-4' : 'translate-x-0.5' }}"></span>
                                                            </button>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                            @error('aplicarBeca') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                        </div>
                                    @endif

                                    {{-- Resumen del pago actual --}}
                                    @if ($conceptoSeleccionado !== null)
                                        <div class="mt-4 space-y-1.5 rounded-xl border border-blue-100 bg-white p-3.5 text-xs">
                                            <p class="font-bold text-slate-800">Detalle de este registro</p>
                                            @if ($cuotaMatriculaIncluidaCalc > 0 && ($resumenPagoCalc['tarifa_tipo'] ?? '') === TarifaCobro::TIPO_MENSUALIDAD)
                                                <div class="flex justify-between text-slate-600">
                                                    <span>Mensualidad base</span>
                                                    <span class="font-medium">{{ CobrosPresentacion::formatearCop($mensualidadBaseSinMatr) }}</span>
                                                </div>
                                                <div class="flex justify-between text-blue-700">
                                                    <span>Cuota matrícula incluida</span>
                                                    <span class="font-semibold">+{{ CobrosPresentacion::formatearCop($cuotaMatriculaIncluidaCalc) }}</span>
                                                </div>
                                            @elseif ($cuotaMatriculaIncluidaCalc > 0)
                                                <div class="flex justify-between text-slate-600">
                                                    <span>Valor contado base</span>
                                                    <span class="font-medium">{{ CobrosPresentacion::formatearCop($mensualidadBaseSinMatr) }}</span>
                                                </div>
                                                <div class="flex justify-between text-blue-700">
                                                    <span>Saldo matrícula incluido</span>
                                                    <span class="font-semibold">+{{ CobrosPresentacion::formatearCop($cuotaMatriculaIncluidaCalc) }}</span>
                                                </div>
                                            @else
                                                <div class="flex justify-between text-slate-600">
                                                    <span>Valor base</span>
                                                    <span class="font-medium">{{ CobrosPresentacion::formatearCop((int) $resumenPagoCalc['saldo_base']) }}</span>
                                                </div>
                                            @endif
                                            @if ((int) ($resumenPagoCalc['beca_monto'] ?? 0) > 0)
                                                <div class="flex justify-between text-violet-700">
                                                    <span>Beca aplicada</span>
                                                    <span class="font-semibold">-{{ CobrosPresentacion::formatearCop((int) $resumenPagoCalc['beca_monto']) }}</span>
                                                </div>
                                            @endif
                                            @if ((int) ($resumenPagoCalc['descuento_monto'] ?? 0) > 0)
                                                <div class="flex justify-between text-emerald-700">
                                                    <span>Descuento aplicado</span>
                                                    <span class="font-semibold">-{{ CobrosPresentacion::formatearCop((int) $resumenPagoCalc['descuento_monto']) }}</span>
                                                </div>
                                            @endif
                                            <div class="flex justify-between border-t border-slate-100 pt-1.5 font-bold text-slate-900">
                                                <span>Pago total</span>
                                                <span>{{ CobrosPresentacion::formatearCop((int) $resumenPagoCalc['total_a_pagar']) }}</span>
                                            </div>
                                            <div class="flex justify-between text-slate-600">
                                                <span>Monto recibido</span>
                                                <span class="font-semibold text-[#2563EB]">{{ CobrosPresentacion::formatearCop((int) $resumenPagoCalc['monto_recibido']) }}</span>
                                            </div>
                                            <div class="flex justify-between text-slate-500">
                                                <span>Saldo restante</span>
                                                <span>{{ CobrosPresentacion::formatearCop((int) $resumenPagoCalc['saldo_despues']) }}</span>
                                            </div>
                                        </div>
                                    @endif

                                    {{-- Últimos pagos --}}
                                    <div class="mt-4 space-y-2">
                                        <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Pagos anteriores</p>
                                        @if ($pagosAnterioresEst === [])
                                            <p class="text-xs text-slate-400">Sin pagos previos registrados.</p>
                                        @else
                                            <div class="max-h-44 space-y-1.5 overflow-y-auto pr-1">
                                                @foreach ($pagosAnterioresEst as $pAnt)
                                                    <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                                        <div class="min-w-0">
                                                            <p class="truncate font-semibold text-slate-800">{{ $pAnt['concepto'] }}</p>
                                                            <p class="text-[11px] text-slate-400">{{ $pAnt['fecha_texto'] }} · {{ $pAnt['metodo_etiqueta'] }}</p>
                                                        </div>
                                                        <div class="shrink-0 text-right">
                                                            <p class="font-bold text-emerald-600">{{ CobrosPresentacion::formatearCop((int) $pAnt['monto']) }}</p>
                                                            <button
                                                                type="button"
                                                                wire:click="verReciboEmitido({{ (int) $pAnt['id'] }})"
                                                                class="text-[10px] font-semibold text-[#2563EB] hover:underline"
                                                            >
                                                                Recibo
                                                            </button>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- ===================================================================== --}}
    {{-- MODAL 4: VISTA PREVIA / RECIBO EMITIDO                                --}}
    {{-- ===================================================================== --}}
    @if ($modalReciboAbierto && is_array($reciboPreview))
        <div
            class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-[2px]"
            wire:click.self="cerrarModalRecibo"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-recibo-titulo"
        >
            <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between border-b border-slate-100 bg-slate-50/70 px-6 py-4">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-wide {{ ($reciboPreview['emitido'] ?? false) ? 'text-emerald-600' : 'text-[#2563EB]' }}">
                            {{ ($reciboPreview['emitido'] ?? false) ? 'Comprobante emitido' : 'Vista previa de comprobante' }}
                        </p>
                        <h2 id="modal-recibo-titulo" class="text-lg font-bold text-slate-900">
                            {{ $reciboPreview['numero_recibo'] ?? 'RECIBO' }}
                        </h2>
                    </div>
                    <button
                        type="button"
                        wire:click="cerrarModalRecibo"
                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-200/70 hover:text-slate-700"
                        aria-label="Cerrar recibo"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>

                <div class="space-y-4 px-6 py-5 text-sm">
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <p class="text-slate-400">Estudiante</p>
                            <p class="font-bold text-slate-900">{{ $reciboPreview['estudiante_nombre'] ?? '' }}</p>
                            <p class="text-slate-500">{{ $reciboPreview['estudiante_codigo'] ?? '' }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-slate-400">Fecha de pago</p>
                            <p class="font-bold text-slate-900">{{ $reciboPreview['fecha_texto'] ?? '' }}</p>
                            <p class="text-slate-500">{{ $reciboPreview['metodo_etiqueta'] ?? '' }}</p>
                        </div>
                    </div>

                    <div class="space-y-2 rounded-xl border border-slate-200 bg-slate-50/60 p-4 text-xs">
                        <div class="flex justify-between gap-2">
                            <span class="text-slate-500">Concepto</span>
                            <span class="text-right font-semibold text-slate-900">{{ $reciboPreview['concepto'] ?? '' }}</span>
                        </div>
                        @if (! empty($reciboPreview['programa_nombre']))
                            <div class="flex justify-between gap-2">
                                <span class="text-slate-500">Programa / Curso</span>
                                <span class="text-right font-semibold text-slate-900">
                                    {{ $reciboPreview['programa_nombre'] }}@if (! empty($reciboPreview['programa_nivel'])) — {{ $reciboPreview['programa_nivel'] }}@elseif (! empty($reciboPreview['programa_duracion'])) ({{ $reciboPreview['programa_duracion'] }})@endif
                                </span>
                            </div>
                        @endif
                        @if (! ($reciboPreview['es_pago_matricula'] ?? false) && ! empty($reciboPreview['asignaturas_label']))
                            <div class="flex justify-between gap-2">
                                <span class="text-slate-500">Asignatura(s)</span>
                                <span class="text-right font-medium text-slate-800">{{ $reciboPreview['asignaturas_label'] }}</span>
                            </div>
                        @endif
                        <div class="flex justify-between gap-2">
                            <span class="text-slate-500">Tipo de pago</span>
                            <span class="font-semibold text-slate-800">{{ $reciboPreview['tipo_pago_etiqueta'] ?? '' }}</span>
                        </div>
                        @if (! empty($reciboPreview['referencia']))
                            <div class="flex justify-between gap-2">
                                <span class="text-slate-500">Referencia</span>
                                <span class="font-semibold text-slate-800">{{ $reciboPreview['referencia'] }}</span>
                            </div>
                        @endif
                        <div class="flex justify-between border-t border-slate-200 pt-2">
                            <span class="text-slate-500">Valor base</span>
                            <span class="font-medium text-slate-800">{{ CobrosPresentacion::formatearCop((int) ($reciboPreview['valor_base'] ?? 0), true) }}</span>
                        </div>
                        @if ((int) ($reciboPreview['beca_monto'] ?? 0) > 0)
                            <div class="flex justify-between gap-2 text-violet-700">
                                <span>Beca{{ ! empty($reciboPreview['beca_nombre']) ? ' ('.$reciboPreview['beca_nombre'].')' : '' }}</span>
                                <span class="shrink-0 font-semibold">-{{ CobrosPresentacion::formatearCop((int) $reciboPreview['beca_monto'], true) }}</span>
                            </div>
                        @else
                            <div class="flex justify-between gap-2 text-slate-500">
                                <span>Beca</span>
                                <span>No aplica</span>
                            </div>
                        @endif
                        @if ((int) ($reciboPreview['descuento_monto'] ?? 0) > 0)
                            <div class="flex justify-between gap-2 text-emerald-700">
                                <span>Descuento{{ ! empty($reciboPreview['descuento_nombre']) ? ' ('.$reciboPreview['descuento_nombre'].')' : '' }}</span>
                                <span class="shrink-0 font-semibold">-{{ CobrosPresentacion::formatearCop((int) $reciboPreview['descuento_monto'], true) }}</span>
                            </div>
                        @else
                            <div class="flex justify-between gap-2 text-slate-500">
                                <span>Descuento</span>
                                <span>No aplica</span>
                            </div>
                        @endif
                        <div class="flex items-start justify-between gap-2 border-t border-slate-200 pt-2 text-sm font-bold text-slate-900">
                            <div>
                                <span>Monto pagado</span>
                                @if (! empty($reciboPreview['monto_pagado_letras']))
                                    <p class="text-[11px] font-normal text-slate-500">{{ $reciboPreview['monto_pagado_letras'] }}</p>
                                @endif
                            </div>
                            <span class="shrink-0 text-emerald-600">{{ CobrosPresentacion::formatearCop((int) ($reciboPreview['monto_pagado'] ?? 0), true) }}</span>
                        </div>
                        <div class="flex justify-between text-slate-500">
                            <span>Saldo restante</span>
                            <span class="font-semibold">{{ CobrosPresentacion::formatearCop((int) ($reciboPreview['saldo_restante'] ?? 0), true) }}</span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 pt-1">
                        @if ($reciboEmitidoId !== null && ($reciboPreview['emitido'] ?? false))
                            @if ($tieneRutaVerRecibo)
                                <a
                                    href="{{ route('docente.cobros.recibo.ver', $reciboEmitidoId) }}"
                                    target="_blank"
                                    rel="noopener"
                                    class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-[#2563EB]"
                                >
                                    Ver PDF
                                </a>
                            @endif
                            @if ($tieneRutaDescargarRecibo)
                                <a
                                    href="{{ route('docente.cobros.recibo.descargar', $reciboEmitidoId) }}"
                                    class="rounded-xl bg-[#2563EB] px-4 py-2 text-xs font-semibold text-white transition hover:bg-blue-700"
                                >
                                    Descargar PDF
                                </a>
                            @endif
                        @endif
                        <button
                            type="button"
                            wire:click="cerrarModalRecibo"
                            class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Cerrar
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- ===================================================================== --}}
    {{-- MODAL 5: REGLA GLOBAL DE COBRO                                        --}}
    {{-- ===================================================================== --}}
    @if ($modalReglaAbierto)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[2px]"
            wire:click.self="cerrarModalRegla"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-regla-titulo"
        >
            <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h2 id="modal-regla-titulo" class="text-base font-bold text-slate-900">Regla global de cobro</h2>
                        <p class="mt-0.5 text-xs text-slate-500">Define el comportamiento por defecto para vencimientos y mora.</p>
                    </div>
                    <button
                        type="button"
                        wire:click="cerrarModalRegla"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Cerrar regla de cobro"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>

                <form wire:submit="guardarReglaCobro" class="space-y-4 px-6 py-5">
                    <div class="space-y-1">
                        <label for="regla-dia" class="block text-xs font-semibold text-slate-700">Día de cobro mensual (1–28)</label>
                        <input
                            id="regla-dia"
                            type="number"
                            min="1"
                            max="28"
                            wire:model="reglaDiaCobroMensual"
                            class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                        @error('reglaDiaCobroMensual') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="space-y-1">
                        <label for="regla-interes" class="block text-xs font-semibold text-slate-700">Interés por mora (%)</label>
                        <input
                            id="regla-interes"
                            type="text"
                            inputmode="decimal"
                            wire:model="reglaInteresMora"
                            placeholder="Ej. 0 o 2.5"
                            class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                        @error('reglaInteresMora') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="space-y-1">
                        <label for="regla-gracia" class="block text-xs font-semibold text-slate-700">Días de gracia antes de mora</label>
                        <input
                            id="regla-gracia"
                            type="number"
                            min="0"
                            max="60"
                            wire:model="reglaDiasGraciaMora"
                            class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm text-slate-900 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                        @error('reglaDiasGraciaMora') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-center justify-end gap-2 border-t border-slate-100 pt-4">
                        <button
                            type="button"
                            wire:click="cerrarModalRegla"
                            class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="guardarReglaCobro"
                            class="rounded-xl bg-[#2563EB] px-4 py-2 text-xs font-semibold text-white transition hover:bg-blue-700 disabled:opacity-60"
                        >
                            Guardar regla
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ===================================================================== --}}
    {{-- MODAL 7: DETALLES DE PAGO POR ESTUDIANTE                              --}}
    {{-- ===================================================================== --}}
    @if ($modalDetallesPagoAbierto && is_array($detallesPagoEstudiante))
        @php
            $detEst = (array) ($detallesPagoEstudiante['estudiante'] ?? []);
            $detCarrera = trim((string) ($detEst['carrera'] ?? '')) !== '' ? trim((string) $detEst['carrera']) : 'Carrera sin asignar';
            $detPeriodos = trim((string) ($detEst['periodos_label'] ?? ''));
            $detTodosCobros = (array) ($detallesPagoEstudiante['todos_cobros'] ?? []);
            $detPagos = (array) ($detallesPagoEstudiante['pagos_anteriores'] ?? []);
            $detSaldoTotal = (int) ($detallesPagoEstudiante['saldo_pendiente'] ?? 0);
            $tieneRutaSoporte = Route::has('docente.cobros.soporte.ver');
        @endphp
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[2px]"
            wire:click.self="cerrarModalDetallesPago"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-detalles-pago-titulo"
        >
            <div class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 bg-slate-50/70 px-6 py-4">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-sm font-bold {{ $detEst['color_avatar'] ?? 'bg-blue-100 text-blue-700' }}">
                            {{ $detEst['iniciales'] ?? 'E' }}
                        </div>
                        <div class="min-w-0">
                            <h2 id="modal-detalles-pago-titulo" class="truncate text-lg font-bold text-slate-900">
                                Detalles de pago — {{ $detEst['nombre'] ?? 'Estudiante' }}
                            </h2>
                            <p class="truncate text-xs text-slate-500">
                                {{ $detEst['codigo'] ?? '' }} · {{ $detCarrera }}@if ($detPeriodos !== '') · {{ $detPeriodos }}@endif
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        wire:click="cerrarModalDetallesPago"
                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-200/70 hover:text-slate-700"
                        aria-label="Cerrar detalles de pago"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>

                <div class="flex-1 space-y-5 overflow-y-auto px-6 py-5">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Valor total</p>
                            <p class="mt-0.5 text-lg font-bold text-slate-900">
                                {{ CobrosPresentacion::formatearCop((int) ($detallesPagoEstudiante['valor_total'] ?? 0), true) }}
                            </p>
                        </div>
                        <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-emerald-700">Total pagado</p>
                            <p class="mt-0.5 text-lg font-bold text-emerald-700">
                                {{ CobrosPresentacion::formatearCop((int) ($detallesPagoEstudiante['total_pagado'] ?? 0), true) }}
                            </p>
                        </div>
                        <div class="rounded-xl border border-rose-200 bg-rose-50/60 p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-rose-700">Saldo pendiente</p>
                            <p class="mt-0.5 text-lg font-bold text-rose-700">
                                {{ CobrosPresentacion::formatearCop($detSaldoTotal, true) }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs">
                        <span class="font-medium text-slate-600">Estado de matrícula</span>
                        @if ($detallesPagoEstudiante['esta_matriculado'] ?? false)
                            <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 font-semibold text-emerald-700">
                                @if ((int) ($detallesPagoEstudiante['saldo_matricula'] ?? 0) > 0)
                                    ✓ Matriculado (Debe {{ CobrosPresentacion::formatearCop((int) $detallesPagoEstudiante['saldo_matricula']) }} de matrícula)
                                @else
                                    ✓ Matriculado
                                @endif
                            </span>
                        @else
                            <span class="rounded-full bg-amber-100 px-2.5 py-0.5 font-semibold text-amber-700">⚠ Sin matricular</span>
                        @endif
                    </div>

                    <div class="space-y-2">
                        <h3 class="text-xs font-bold uppercase tracking-wide text-slate-500">Conceptos y cuotas ({{ count($detTodosCobros) }})</h3>
                        @if ($detTodosCobros === [])
                            <p class="rounded-xl border border-dashed border-slate-200 py-5 text-center text-xs text-slate-500">
                                Este estudiante no tiene conceptos registrados.
                            </p>
                        @else
                            <div class="overflow-x-auto rounded-xl border border-slate-200">
                                <table class="w-full divide-y divide-slate-100 text-xs">
                                    <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                                        <tr>
                                            <th class="px-3.5 py-2.5">Concepto</th>
                                            <th class="px-2.5 py-2.5 text-right">Valor</th>
                                            <th class="px-2.5 py-2.5 text-right">Pagado</th>
                                            <th class="px-2.5 py-2.5 text-right">Saldo</th>
                                            <th class="px-2.5 py-2.5">Estado</th>
                                            <th class="px-3.5 py-2.5 text-right">Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($detTodosCobros as $detCobro)
                                            @php
                                                $detBadge = CobrosPresentacion::badgeEstadoCobro((string) ($detCobro['estado'] ?? ''));
                                            @endphp
                                            <tr>
                                                <td class="px-3.5 py-2.5">
                                                    <p class="font-semibold text-slate-800">{{ $detCobro['etiqueta_concepto'] }}</p>
                                                    @if ((int) ($detCobro['cuota_matricula_incluida'] ?? 0) > 0)
                                                        <p class="text-[10px] text-blue-600">Incluye +{{ CobrosPresentacion::formatearCop((int) $detCobro['cuota_matricula_incluida']) }} de matrícula</p>
                                                    @endif
                                                </td>
                                                <td class="px-2.5 py-2.5 text-right font-medium text-slate-700">{{ CobrosPresentacion::formatearCop((int) $detCobro['valor_neto']) }}</td>
                                                <td class="px-2.5 py-2.5 text-right font-medium text-emerald-700">{{ CobrosPresentacion::formatearCop((int) $detCobro['pagado']) }}</td>
                                                <td class="px-2.5 py-2.5 text-right font-bold {{ (int) $detCobro['saldo'] > 0 ? 'text-slate-900' : 'text-emerald-600' }}">{{ CobrosPresentacion::formatearCop((int) $detCobro['saldo']) }}</td>
                                                <td class="px-2.5 py-2.5">
                                                    <span class="inline-flex rounded-full border px-2 py-0.5 text-[10px] font-semibold {{ $detBadge['clases'] }}">{{ $detBadge['label'] }}</span>
                                                </td>
                                                <td class="px-3.5 py-2.5 text-right">
                                                    @if ((int) $detCobro['saldo'] > 0)
                                                        <button
                                                            type="button"
                                                            wire:click="pagarDesdeDetalles({{ (int) ($detEst['id'] ?? 0) }}, {{ (int) $detCobro['id'] }})"
                                                            @disabled(! $moduloActivo)
                                                            class="rounded-lg bg-[#2563EB] px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-blue-700 disabled:opacity-40"
                                                        >
                                                            Pagar
                                                        </button>
                                                    @else
                                                        <span class="text-[10px] font-medium text-slate-400">Saldado</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                    <div class="space-y-2">
                        <h3 class="text-xs font-bold uppercase tracking-wide text-slate-500">Historial de pagos ({{ count($detPagos) }})</h3>
                        @if ($detPagos === [])
                            <p class="rounded-xl border border-dashed border-slate-200 py-5 text-center text-xs text-slate-500">
                                Sin pagos realizados anteriormente.
                            </p>
                        @else
                            <div class="space-y-2">
                                @foreach ($detPagos as $detPago)
                                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-xs">
                                        <div class="min-w-0">
                                            <p class="font-semibold text-slate-800">{{ $detPago['numero_recibo'] }} · {{ $detPago['concepto'] }}</p>
                                            <p class="text-[11px] text-slate-500">
                                                {{ $detPago['fecha_texto'] }} · {{ $detPago['metodo_etiqueta'] }}
                                                @if (! empty($detPago['referencia'])) · Ref. {{ $detPago['referencia'] }}@endif
                                                @if ((int) ($detPago['descuento_aplicado_monto'] ?? 0) > 0) · <span class="text-emerald-700">Desc. -{{ CobrosPresentacion::formatearCop((int) $detPago['descuento_aplicado_monto']) }}</span>@endif
                                            </p>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <span class="font-bold text-emerald-700">{{ CobrosPresentacion::formatearCop((int) $detPago['monto'], true) }}</span>
                                            <button
                                                type="button"
                                                wire:click="verReciboEmitido({{ (int) $detPago['id'] }})"
                                                class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:border-blue-200 hover:bg-blue-50 hover:text-[#2563EB]"
                                            >
                                                Ver recibo
                                            </button>
                                            @if (($detPago['tiene_soporte'] ?? false) && $tieneRutaSoporte)
                                                <a
                                                    href="{{ route('docente.cobros.soporte.ver', (int) $detPago['id']) }}"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-100"
                                                >
                                                    Soporte
                                                </a>
                                            @endif
                                            <button
                                                type="button"
                                                wire:click="solicitarEliminarPago({{ (int) $detPago['id'] }})"
                                                class="rounded-lg border border-rose-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-rose-600 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700"
                                            >
                                                Eliminar
                                            </button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/70 px-6 py-3.5">
                    <button
                        type="button"
                        wire:click="cerrarModalDetallesPago"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Cerrar
                    </button>
                    @if ($detSaldoTotal > 0)
                        <button
                            type="button"
                            wire:click="pagarDesdeDetalles({{ (int) ($detEst['id'] ?? 0) }})"
                            @disabled(! $moduloActivo)
                            class="rounded-xl bg-[#2563EB] px-4 py-2 text-xs font-semibold text-white transition hover:bg-blue-700 disabled:opacity-40"
                        >
                            + Registrar Pago
                        </button>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- ===================================================================== --}}
    {{-- MODAL 6B: CONFIRMAR ELIMINACIÓN DE REGISTRO DE PAGO                   --}}
    {{-- ===================================================================== --}}
    @if ($pagoEliminarId !== null)
        <div
            class="fixed inset-0 z-[75] flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-[2px]"
            wire:click.self="cancelarEliminarPago"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-eliminar-pago-titulo"
        >
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl">
                <div class="flex items-start gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/>
                            <line x1="12" y1="9" x2="12" y2="13"/>
                            <line x1="12" y1="17" x2="12.01" y2="17"/>
                        </svg>
                    </div>
                    <div>
                        <h3 id="modal-eliminar-pago-titulo" class="text-base font-bold text-slate-900">Eliminar registro de pago</h3>
                        <p class="mt-1 text-xs text-slate-600">
                            ¿Seguro que deseas eliminar el registro <strong class="text-slate-900">{{ $pagoEliminarResumen }}</strong>? Esta acción no se puede deshacer y se revertirá el saldo pendiente del estudiante.
                        </p>
                    </div>
                </div>

                <div class="mt-5 flex items-center justify-end gap-2">
                    <button
                        type="button"
                        wire:click="cancelarEliminarPago"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Cancelar
                    </button>
                    <button
                        type="button"
                        wire:click="confirmarEliminarPago"
                        wire:loading.attr="disabled"
                        wire:target="confirmarEliminarPago"
                        class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-rose-700 disabled:opacity-60"
                    >
                        Sí, eliminar pago
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ===================================================================== --}}
    {{-- MODAL 6: CONFIRMAR ELIMINACIÓN DE TARIFA                              --}}
    {{-- ===================================================================== --}}
    @if ($tarifaEliminarId !== null)
        <div
            class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-[2px]"
            wire:click.self="cancelarEliminarTarifa"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-eliminar-tarifa-titulo"
        >
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl">
                <div class="flex items-start gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/>
                            <line x1="12" y1="9" x2="12" y2="13"/>
                            <line x1="12" y1="17" x2="12.01" y2="17"/>
                        </svg>
                    </div>
                    <div>
                        <h3 id="modal-eliminar-tarifa-titulo" class="text-base font-bold text-slate-900">Eliminar tarifa</h3>
                        <p class="mt-1 text-xs text-slate-600">
                            ¿Seguro que deseas eliminar la tarifa <strong class="text-slate-900">{{ $tarifaEliminarNombre }}</strong>? Esta acción no se puede deshacer y solo es posible si no tiene pagos registrados.
                        </p>
                    </div>
                </div>

                <div class="mt-5 flex items-center justify-end gap-2">
                    <button
                        type="button"
                        wire:click="cancelarEliminarTarifa"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Cancelar
                    </button>
                    <button
                        type="button"
                        wire:click="confirmarEliminarTarifa"
                        wire:loading.attr="disabled"
                        wire:target="confirmarEliminarTarifa"
                        class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-rose-700 disabled:opacity-60"
                    >
                        Sí, eliminar
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
