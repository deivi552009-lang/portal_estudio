@php
    use App\Models\ConfiguracionInasistencia;
@endphp

<div class="mx-auto max-w-4xl space-y-6">

    {{-- BREADCRUMB Y ENCABEZADO --}}
    <div class="space-y-2">
        <nav aria-label="Ruta de navegación" class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
            <a href="{{ route('docente.dashboard') }}" class="font-medium transition hover:text-blue-600">
                Panel Docente
            </a>
            <span aria-hidden="true" class="text-slate-300">/</span>
            <a href="{{ route('docente.configuracion') }}" class="font-medium transition hover:text-blue-600">
                Configuración
            </a>
            <span aria-hidden="true" class="text-slate-300">/</span>
            <span class="font-semibold text-slate-700">Inasistencias y Alertas</span>
        </nav>

        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                Configuración de Inasistencias y Alertas de Riesgo
            </h1>
            <p class="mt-1 text-sm text-slate-500">
                Establece cuántas inasistencias marcan a un estudiante en estado de alerta o riesgo académico para comparar con su asistencia real.
            </p>
        </div>

        @if ($tienePeriodosConfigurados)
            <div class="pt-1">
                @include('components.docente.partials.filtro-periodo')
            </div>
        @endif
    </div>

    {{-- AVISO SI LA TABLA AÚN NO ESTÁ MIGRADA --}}
    @if (! $tablaDisponible)
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <p class="font-semibold">Migración pendiente en la base de datos</p>
            <p class="mt-0.5 text-xs text-amber-700">
                Puedes ajustar los parámetros y probar la simulación en vivo sin problemas; el guardado estará disponible en cuanto se ejecute la migración de configuración de inasistencias.
            </p>
        </div>
    @endif

    {{-- MENSAJE DE ÉXITO (Toast) --}}
    <x-toast-flash :mensaje="session('mensaje')" />

    {{-- ERRORES DE VALIDACIÓN --}}
    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <ul class="list-disc space-y-1 pl-4">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- TARJETA PRINCIPAL DE PARÁMETROS --}}
    <div class="divide-y divide-slate-100 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">

        {{-- 1. ALERTA DE INASISTENCIA --}}
        <section class="pb-6">
            <h2 class="text-base font-bold text-slate-800">
                Alerta de Inasistencia
            </h2>
            <p class="mt-1 text-sm text-slate-500">
                Número de faltas acumuladas antes de activar la alerta visual en el listado de estudiantes.
            </p>

            <div class="mt-4 flex flex-wrap items-center gap-3.5">
                <div class="inline-flex items-center overflow-hidden rounded-xl border border-slate-300 bg-white shadow-sm">
                    <button
                        type="button"
                        wire:click="decrementarLimiteAlerta"
                        @disabled($limiteAlerta <= 1)
                        aria-label="Disminuir alerta de inasistencia"
                        class="flex h-10 w-10 items-center justify-center text-base font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 disabled:cursor-not-allowed disabled:opacity-40"
                    >
                        −
                    </button>

                    <input
                        id="input-limite-alerta"
                        type="number"
                        min="1"
                        max="30"
                        wire:model.live="limiteAlerta"
                        aria-label="Cantidad de faltas para alerta"
                        class="no-spinner h-10 w-14 border-0 border-l border-r border-slate-200 bg-white p-0 text-center text-sm font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-blue-500"
                    >

                    <button
                        type="button"
                        wire:click="incrementarLimiteAlerta"
                        @disabled($limiteAlerta >= 30)
                        aria-label="Aumentar alerta de inasistencia"
                        class="flex h-10 w-10 items-center justify-center text-base font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 disabled:cursor-not-allowed disabled:opacity-40"
                    >
                        +
                    </button>
                </div>

                <div class="flex flex-wrap items-baseline gap-1.5 text-sm">
                    <span class="font-semibold text-slate-800">
                        {{ $limiteAlerta }} {{ $limiteAlerta === 1 ? 'inasistencia permitida' : 'inasistencias permitidas' }}
                    </span>
                    <span class="text-slate-500">
                        (Faltas acumuladas, equivale a ~{{ $porcentajeAlerta }}% del semestre)
                    </span>
                </div>
            </div>

            <p class="mt-3 flex items-center gap-1.5 text-xs text-slate-500">
                <svg class="h-4 w-4 shrink-0 text-amber-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="9" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01" />
                </svg>
                <span>
                    El estudiante pasará a estado "Alerta de inasistencia" al alcanzar {{ $limiteAlerta }} {{ $limiteAlerta === 1 ? 'falta' : 'faltas' }}.
                </span>
            </p>
        </section>

        {{-- 2. LÍMITE CRÍTICO --}}
        <section class="py-6">
            <h2 class="text-base font-bold text-slate-800">
                Límite Crítico (Riesgo Académico por Inasistencia)
            </h2>
            <p class="mt-1 text-sm text-slate-500">
                Límite máximo de fallas antes de activar el riesgo académico por inasistencia.
            </p>

            <div class="mt-4 flex flex-wrap items-center gap-3.5">
                <div class="inline-flex items-center overflow-hidden rounded-xl border border-slate-300 bg-white shadow-sm">
                    <button
                        type="button"
                        wire:click="decrementarLimiteCritico"
                        @disabled($limiteCritico <= max(1, $limiteAlerta))
                        aria-label="Disminuir límite crítico"
                        class="flex h-10 w-10 items-center justify-center text-base font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 disabled:cursor-not-allowed disabled:opacity-40"
                    >
                        −
                    </button>

                    <input
                        id="input-limite-critico"
                        type="number"
                        min="{{ max(1, $limiteAlerta) }}"
                        max="30"
                        wire:model.live="limiteCritico"
                        aria-label="Cantidad de faltas para límite crítico"
                        class="no-spinner h-10 w-14 border-0 border-l border-r border-slate-200 bg-white p-0 text-center text-sm font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-blue-500"
                    >

                    <button
                        type="button"
                        wire:click="incrementarLimiteCritico"
                        @disabled($limiteCritico >= 30)
                        aria-label="Aumentar límite crítico"
                        class="flex h-10 w-10 items-center justify-center text-base font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 disabled:cursor-not-allowed disabled:opacity-40"
                    >
                        +
                    </button>
                </div>

                <div class="flex flex-wrap items-baseline gap-1.5 text-sm">
                    <span class="font-semibold text-slate-800">
                        {{ $limiteCritico }} {{ $limiteCritico === 1 ? 'inasistencia crítica' : 'inasistencias críticas' }}
                    </span>
                    <span class="text-slate-500">
                        (Equivale a ~{{ $porcentajeCritico }}% del semestre)
                    </span>
                </div>
            </div>

            <p class="mt-3 flex items-center gap-1.5 text-xs text-slate-500">
                <svg class="h-4 w-4 shrink-0 text-rose-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                </svg>
                <span>
                    A partir de {{ $limiteCritico }} {{ $limiteCritico === 1 ? 'falta' : 'faltas' }}, el estudiante entrará en estado "En riesgo crítico de pérdida por faltas".
                </span>
            </p>
        </section>

        {{-- 3. TRATAMIENTO DE EXCUSAS JUSTIFICADAS --}}
        <section class="py-6">
            <h2 class="text-base font-bold text-slate-800">
                Tratamiento de Excusas Justificadas
            </h2>

            <div class="mt-4 space-y-2.5">
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition {{ $tratamientoExcusas === ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA ? 'border-blue-200 bg-blue-50/40' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/60' }}">
                    <input
                        type="radio"
                        name="tratamientoExcusas"
                        value="{{ ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA }}"
                        wire:model.live="tratamientoExcusas"
                        class="mt-0.5 h-4 w-4 border-slate-300 text-blue-600 focus:ring-blue-500"
                    >
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-medium text-slate-800">
                                Cualquier excusa con soporte no contará como inasistencia
                            </span>
                            <span class="rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-600">
                                (Recomendado)
                            </span>
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Las excusas justificadas con soporte u observación registrada no suman faltas.
                        </p>
                    </div>
                </label>

                <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition {{ $tratamientoExcusas === ConfiguracionInasistencia::TRATAMIENTO_CUALQUIER_EXCUSA_NO_CUENTA ? 'border-blue-200 bg-blue-50/40' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/60' }}">
                    <input
                        type="radio"
                        name="tratamientoExcusas"
                        value="{{ ConfiguracionInasistencia::TRATAMIENTO_CUALQUIER_EXCUSA_NO_CUENTA }}"
                        wire:model.live="tratamientoExcusas"
                        class="mt-0.5 h-4 w-4 border-slate-300 text-blue-600 focus:ring-blue-500"
                    >
                    <span class="text-sm font-medium text-slate-800">
                        Cualquier excusa no contará como inasistencia
                    </span>
                </label>

                <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition {{ $tratamientoExcusas === ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_50_PORCIENTO ? 'border-blue-200 bg-blue-50/40' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/60' }}">
                    <input
                        type="radio"
                        name="tratamientoExcusas"
                        value="{{ ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_50_PORCIENTO }}"
                        wire:model.live="tratamientoExcusas"
                        class="mt-0.5 h-4 w-4 border-slate-300 text-blue-600 focus:ring-blue-500"
                    >
                    <span class="text-sm font-medium text-slate-800">
                        Las excusas tienen un peso del 50% de una inasistencia
                    </span>
                </label>

                <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition {{ $tratamientoExcusas === ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CUENTA_IGUAL ? 'border-blue-200 bg-blue-50/40' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/60' }}">
                    <input
                        type="radio"
                        name="tratamientoExcusas"
                        value="{{ ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CUENTA_IGUAL }}"
                        wire:model.live="tratamientoExcusas"
                        class="mt-0.5 h-4 w-4 border-slate-300 text-blue-600 focus:ring-blue-500"
                    >
                    <span class="text-sm font-medium text-slate-800">
                        Las excusas cuentan igual que una inasistencia normal
                    </span>
                </label>
            </div>
        </section>

        {{-- 4. NOTIFICACIONES AUTOMÁTICAS --}}
        <section id="notificaciones-automaticas" class="pt-6 scroll-mt-24">
            <h2 class="text-base font-bold text-slate-800">
                Notificaciones automáticas
            </h2>

            <div class="mt-4 space-y-3.5">
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200/80 bg-slate-50/60 px-4 py-3">
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="relative inline-flex cursor-pointer items-center">
                            <input
                                type="checkbox"
                                role="switch"
                                wire:model.live="notificarEstudiante"
                                aria-label="Notificar al estudiante por correo"
                                class="peer sr-only"
                            >
                            <span class="h-6 w-11 rounded-full bg-slate-300 transition peer-checked:bg-blue-600 peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-blue-500/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow-sm after:transition-transform peer-checked:after:translate-x-5"></span>
                        </label>

                        <span class="text-sm font-medium text-slate-700">
                            Notificar al estudiante por correo al alcanzar {{ $umbralNotificarEstudiante }} {{ $umbralNotificarEstudiante === 1 ? 'falta' : 'faltas' }}
                        </span>
                    </div>

                    @if ($notificarEstudiante)
                        <div class="inline-flex items-center gap-1.5">
                            <span class="text-xs text-slate-400">Umbral:</span>
                            <div class="inline-flex items-center overflow-hidden rounded-lg border border-slate-300 bg-white">
                                <button
                                    type="button"
                                    wire:click="decrementarUmbralNotificar"
                                    @disabled($umbralNotificarEstudiante <= 1)
                                    aria-label="Disminuir umbral de notificación al estudiante"
                                    class="flex h-7 w-7 items-center justify-center text-xs font-semibold text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                >
                                    −
                                </button>
                                <span class="min-w-[1.75rem] border-l border-r border-slate-200 px-2 text-center text-xs font-bold text-slate-800">
                                    {{ $umbralNotificarEstudiante }}
                                </span>
                                <button
                                    type="button"
                                    wire:click="incrementarUmbralNotificar"
                                    @disabled($umbralNotificarEstudiante >= $limiteCritico)
                                    aria-label="Aumentar umbral de notificación al estudiante"
                                    class="flex h-7 w-7 items-center justify-center text-xs font-semibold text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                >
                                    +
                                </button>
                            </div>
                        </div>
                    @endif
                </div>

                <div class="flex items-center gap-3 rounded-xl border border-slate-200/80 bg-slate-50/60 px-4 py-3">
                    <label class="relative inline-flex cursor-pointer items-center">
                        <input
                            type="checkbox"
                            role="switch"
                            wire:model.live="alertarCoordinacion"
                            aria-label="Alertar a Coordinación Académica"
                            class="peer sr-only"
                        >
                        <span class="h-6 w-11 rounded-full bg-slate-300 transition peer-checked:bg-blue-600 peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-blue-500/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow-sm after:transition-transform peer-checked:after:translate-x-5"></span>
                    </label>

                    <span class="text-sm font-medium text-slate-700">
                        Alertar a Coordinación Académica si el estudiante alcanza {{ $limiteCritico }} {{ $limiteCritico === 1 ? 'falta' : 'faltas' }}
                    </span>
                </div>
            </div>
        </section>
    </div>

    {{-- TARJETA INFERIOR: SIMULACIÓN DEL ESTADO ACTUAL --}}
    <div class="space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-base font-bold text-slate-800">
                    Simulación del Estado Actual de Estudiantes (con límite de {{ $limiteAlerta }} {{ $limiteAlerta === 1 ? 'falta' : 'faltas' }})
                </h2>
                <p class="mt-1 text-sm text-slate-500">
                    Verificación en tiempo real basada en los parámetros actuales:
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($simulacion['es_ejemplo'])
                    <span class="inline-flex items-center rounded-full border border-slate-200 bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">
                        Datos de ejemplo
                    </span>
                @endif

                @if (count($gruposOpciones) > 0)
                    <select
                        id="filtro-grupo-simulacion"
                        wire:model.live="grupoFiltroId"
                        aria-label="Filtrar simulación por grupo"
                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                    >
                        <option value="">Todos los grupos</option>
                        @foreach ($gruposOpciones as $grupoOpc)
                            <option value="{{ $grupoOpc['id'] }}">{{ $grupoOpc['nombre'] }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-3">Estudiante</th>
                            <th scope="col" class="px-4 py-3">Frecuencia</th>
                            <th scope="col" class="px-4 py-3">Estado</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach ($simulacion['filas'] as $fila)
                            <tr wire:key="sim-est-{{ $fila['grupo_id'] }}-{{ $fila['estudiante_id'] }}" class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 font-medium text-slate-800">
                                    <div>{{ $fila['nombre'] }}</div>
                                    @if (count($gruposOpciones) > 1 && $grupoFiltroId === null && ! $simulacion['es_ejemplo'])
                                        <div class="text-xs font-normal text-slate-400">
                                            {{ $fila['grupo_nombre'] }}
                                        </div>
                                    @endif
                                </td>

                                <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                    {{ $fila['faltas_texto'] }} Faltas ({{ $fila['porcentaje_texto'] }}% Asistencia) →
                                </td>

                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($fila['estado_nivel'] === 'critico')
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-100 px-3 py-1 text-xs font-semibold text-rose-700">
                                            <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                                            </svg>
                                            <span>{{ $fila['estado_etiqueta'] }}</span>
                                        </span>
                                    @elseif ($fila['estado_nivel'] === 'alerta')
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">
                                            <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                                            </svg>
                                            <span>{{ $fila['estado_etiqueta'] }}</span>
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-700">
                                            <span>Al día (Normal)</span>
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- BOTÓN GUARDAR CONFIGURACIÓN --}}
    <div class="flex justify-end">
        <button
            type="button"
            wire:click="guardarConfiguracion"
            wire:loading.attr="disabled"
            wire:target="guardarConfiguracion"
            @disabled(! $tablaDisponible)
            class="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
        >
            <span wire:loading.remove wire:target="guardarConfiguracion">
                Guardar configuración
            </span>
            <span wire:loading wire:target="guardarConfiguracion">
                Guardando...
            </span>
        </button>
    </div>

</div>
