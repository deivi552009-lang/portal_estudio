@php
    use App\Models\CalendarioEvento;
    use App\Support\CalendarioPresentacion;
@endphp

<div class="mx-auto w-full min-w-0 max-w-7xl space-y-6">

    @include('components.docente.partials.filtro-periodo')
    @include('components.docente.partials.banner-solo-lectura')

    @error('periodo')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
            {{ $message }}
        </div>
    @enderror

    {{-- =========================================================
         BANNER DE MIGRACIONES PENDIENTES
    ========================================================== --}}
    @if (! $tablasDisponibles || ! $tablaNotificacionesDisponible)
        <div class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 shadow-sm">
            <div class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008v.008H12v-.008zM21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <div>
                <p class="text-sm font-bold text-amber-900">Migraciones del módulo Calendario pendientes</p>
                <p class="mt-0.5 text-xs text-amber-800">
                    Aún falta ejecutar las migraciones del módulo en la base de datos. Mientras tanto puedes consultar tus clases, talleres y evaluaciones programadas; la creación de eventos personalizados y notificaciones permanecerá deshabilitada.
                </p>
            </div>
        </div>
    @endif

    {{-- =========================================================
         ALERTAS FLASH Y VALIDACIÓN
    ========================================================== --}}
    @if (session()->has('mensaje') && ! $mostrarModalEvento)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
            {{ session('mensaje') }}
        </div>
    @endif

    @error('grupoFiltro')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
            {{ $message }}
        </div>
    @enderror

    @error('evento')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
            {{ $message }}
        </div>
    @enderror

    {{-- =========================================================
         BARRA SUPERIOR DEL MÓDULO
    ========================================================== --}}
    <div class="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Calendario</h1>
            <p class="mt-0.5 text-xs font-medium text-slate-500">
                {{ $subtituloPeriodo }}
            </p>
        </div>

        {{-- Pestañas segmentadas --}}
        <div class="inline-flex flex-wrap items-center gap-1 rounded-xl border border-slate-200 bg-slate-100/80 p-1 self-start lg:self-auto">
            <button
                type="button"
                wire:click="cambiarTab('calendario')"
                class="rounded-lg px-3.5 py-2 text-xs font-semibold transition {{ $tabActiva === 'calendario' ? 'bg-white text-blue-600 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
            >
                Calendario
            </button>

            <button
                type="button"
                wire:click="cambiarTab('importantes')"
                class="rounded-lg px-3.5 py-2 text-xs font-semibold transition {{ $tabActiva === 'importantes' ? 'bg-white text-blue-600 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
            >
                Eventos importantes
            </button>

            <button
                type="button"
                wire:click="cambiarTab('notificaciones')"
                class="inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs font-semibold transition {{ $tabActiva === 'notificaciones' ? 'bg-white text-blue-600 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
            >
                <span>Notificaciones</span>
                @if ($noLeidasCount > 0)
                    <span class="inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-blue-600 px-1.5 text-[10px] font-bold text-white">
                        {{ $noLeidasCount > 99 ? '99+' : $noLeidasCount }}
                    </span>
                @endif
            </button>
        </div>

        {{-- Filtro por grupo + Crear evento --}}
        <div class="flex flex-wrap items-center gap-2.5">
            <select
                wire:model.live="grupoFiltroId"
                aria-label="Filtrar por grupo"
                class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-100"
            >
                <option value="">Todos los grupos</option>
                @foreach ($grupos as $grupo)
                    <option value="{{ $grupo['id'] }}">
                        {{ $grupo['materia'] }} — Sem {{ $grupo['semestre'] }} · {{ $grupo['anio'] }}
                    </option>
                @endforeach
            </select>

            <button
                type="button"
                wire:click="abrirModalCrear()"
                @if (! $tablasDisponibles || $periodoSoloLectura) disabled @endif
                class="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
            >
                <span>+ Crear evento</span>
            </button>
        </div>
    </div>

    {{-- =========================================================
         PESTAÑA 1: CALENDARIO
    ========================================================== --}}
    @if ($tabActiva === 'calendario')

        {{-- Eventos Importantes Próximos --}}
        @if (count($eventosImportantesProximos) > 0)
            <section class="space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-500">
                        Eventos Importantes Próximos
                    </h2>
                    <button
                        type="button"
                        wire:click="cambiarTab('importantes')"
                        class="text-xs font-semibold text-blue-600 transition hover:text-blue-700"
                    >
                        Ver todos →
                    </button>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    @foreach ($eventosImportantesProximos as $item)
                        @php
                            $colores = CalendarioPresentacion::clasesColor((string) ($item['color'] ?? 'blue'));
                            $fechaTexto = CalendarioPresentacion::fechaConDiaYHora(
                                (string) ($item['fecha'] ?? ''),
                                $item['hora_corta'] ?? null
                            );
                        @endphp
                        <article
                            wire:key="imp-card-{{ $item['clave'] }}"
                            class="flex flex-col justify-between gap-3 rounded-2xl border border-slate-200 border-t-4 {{ $colores['borde_superior'] }} bg-white p-4 shadow-sm transition hover:border-slate-300"
                        >
                            <div>
                                <div class="flex items-start justify-between gap-2">
                                    <h3 class="line-clamp-2 text-sm font-bold text-slate-900">
                                        {{ $item['titulo'] }}
                                    </h3>
                                </div>
                                <p class="mt-1.5 text-xs font-medium text-slate-500">
                                    {{ $fechaTexto }}
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                <span class="inline-flex max-w-[160px] truncate rounded-lg px-2.5 py-1 text-[11px] font-semibold {{ $colores['badge'] }}" title="{{ $item['subtitulo'] ?: $item['etiqueta'] }}">
                                    {{ $item['subtitulo'] ?: $item['etiqueta'] }}
                                </span>

                                @if (! empty($item['editable']) && ! $periodoSoloLectura)
                                    @if (! empty($item['aviso_enviado']))
                                        <span class="inline-flex items-center gap-1 rounded-lg bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700">
                                            ✓ Aviso enviado
                                        </span>
                                    @else
                                        <button
                                            type="button"
                                            wire:click="notificarEventoAhora({{ (int) $item['origen_id'] }})"
                                            wire:loading.attr="disabled"
                                            wire:target="notificarEventoAhora({{ (int) $item['origen_id'] }})"
                                            @if (! $tablasDisponibles || ! $tablaNotificacionesDisponible) disabled @endif
                                            class="inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-blue-700 transition hover:bg-blue-100 disabled:cursor-not-allowed disabled:opacity-50"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .53-.21 1.04-.6 1.4L4 17h5m6 0a3 3 0 11-6 0" />
                                            </svg>
                                            <span>Notificar grupo</span>
                                        </button>
                                    @endif
                                @else
                                    <span class="inline-flex items-center rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-medium text-slate-600">
                                        Alerta automática del día
                                    </span>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Grilla Principal: Calendario (8 cols) + Agenda del Día (4 cols) --}}
        <div
            wire:key="doc-cal-grid-{{ $vistaCalendario }}-{{ $anio }}-{{ $mes }}-{{ $fechaSeleccionada }}-{{ count($itemsRangoCargados) }}-{{ $grupoFiltroId ?? 'all' }}"
            x-data="{
                fechaActiva: @js($fechaSeleccionada),
                fechaServidor: @js($fechaSeleccionada),
                itemsPorFecha: @js($itemsPorFecha),
                diasCortos: ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'],
                mesesCortos: ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'],
                barraColor(color) {
                    const mapa = { rose: 'bg-rose-500', amber: 'bg-amber-500', emerald: 'bg-emerald-500', violet: 'bg-violet-500' };
                    return mapa[color] || 'bg-blue-500';
                },
                badgeColor(color) {
                    const mapa = { rose: 'bg-rose-100 text-rose-700', amber: 'bg-amber-100 text-amber-700', emerald: 'bg-emerald-100 text-emerald-700', violet: 'bg-violet-100 text-violet-700' };
                    return mapa[color] || 'bg-blue-100 text-blue-700';
                },
                fechaCorta(ymd) {
                    if (!ymd || ymd.length !== 10) return '';
                    const [y, m, d] = ymd.split('-').map(Number);
                    const dt = new Date(y, m - 1, d);
                    return this.diasCortos[dt.getDay()] + ', ' + d + ' ' + this.mesesCortos[m - 1];
                },
                agendaActual() {
                    return this.itemsPorFecha[this.fechaActiva] || [];
                },
                textoConteo() {
                    const n = this.agendaActual().length;
                    if (n === 0) return 'Sin eventos programados';
                    return n === 1 ? '1 evento programado' : n + ' eventos programados';
                },
                seleccionarDia(fecha, enMes) {
                    if (!enMes) {
                        $wire.seleccionarFecha(fecha);
                        return;
                    }
                    this.fechaActiva = fecha;
                    $wire.fechaSeleccionada = fecha;
                }
            }"
            class="grid gap-6 lg:grid-cols-12"
        >

            {{-- COLUMNA IZQUIERDA: TARJETA CALENDARIO --}}
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-8">
                {{-- Controles del calendario --}}
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            wire:click="anteriorPeriodo"
                            aria-label="Periodo anterior"
                            class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                        >
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                            </svg>
                        </button>

                        <h2 class="min-w-[140px] text-center text-base font-bold text-slate-900">
                            {{ $tituloPeriodo }}
                        </h2>

                        <button
                            type="button"
                            wire:click="siguientePeriodo"
                            aria-label="Periodo siguiente"
                            class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                        >
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                            </svg>
                        </button>

                        <button
                            type="button"
                            wire:click="irAHoy"
                            class="ml-1 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                        >
                            Hoy
                        </button>
                    </div>

                    <div class="inline-flex rounded-xl border border-slate-200 bg-slate-100/80 p-1">
                        <button
                            type="button"
                            wire:click="cambiarVista('mes')"
                            class="rounded-lg px-3 py-1 text-xs font-semibold transition {{ $vistaCalendario === 'mes' ? 'bg-white text-blue-600 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
                        >
                            Mes
                        </button>
                        <button
                            type="button"
                            wire:click="cambiarVista('semana')"
                            class="rounded-lg px-3 py-1 text-xs font-semibold transition {{ $vistaCalendario === 'semana' ? 'bg-white text-blue-600 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
                        >
                            Semana
                        </button>
                        <button
                            type="button"
                            wire:click="cambiarVista('dia')"
                            class="rounded-lg px-3 py-1 text-xs font-semibold transition {{ $vistaCalendario === 'dia' ? 'bg-white text-blue-600 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
                        >
                            Día
                        </button>
                    </div>
                </div>

                {{-- VISTA MES --}}
                @if ($vistaCalendario === 'mes')
                    <div class="grid grid-cols-7 border-b border-slate-100 bg-slate-50/70">
                        @foreach (CalendarioPresentacion::DIAS_SEMANA_CORTOS as $nombreDia)
                            <div class="py-2.5 text-center text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                {{ $nombreDia }}
                            </div>
                        @endforeach
                    </div>

                    <div class="grid grid-cols-7">
                        @foreach ($celdasMes as $celda)
                            @php
                                $itemsDia = $celda['items'] ?? [];
                                $totalDia = count($itemsDia);
                                $itemsVisibles = array_slice($itemsDia, 0, 3);
                                $restantes = max(0, $totalDia - 3);
                            @endphp
                            <div
                                wire:key="celda-mes-{{ $celda['fecha'] }}"
                                @click="seleccionarDia('{{ $celda['fecha'] }}', {{ $celda['en_mes'] ? 'true' : 'false' }})"
                                :class="fechaActiva === '{{ $celda['fecha'] }}' ? 'bg-blue-50/30 ring-2 ring-inset ring-blue-500' : ''"
                                class="group relative min-h-[108px] cursor-pointer border-b border-r border-slate-100 p-1.5 transition {{ $celda['en_mes'] ? 'bg-white hover:bg-slate-50/80' : 'bg-slate-50/50 text-slate-300' }}"
                            >
                                <div class="mb-1 flex items-center justify-between">
                                    @if ($celda['es_hoy'])
                                        <span class="flex h-6 w-6 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white shadow-sm">
                                            {{ $celda['dia'] }}
                                        </span>
                                    @else
                                        <span class="px-1 text-xs font-semibold {{ $celda['en_mes'] ? ($celda['seleccionada'] ? 'text-blue-700' : 'text-slate-700') : 'text-slate-300' }}">
                                            {{ $celda['dia'] }}
                                        </span>
                                    @endif

                                    @if ($tablasDisponibles)
                                        <button
                                            type="button"
                                            wire:click.stop="abrirModalCrear('{{ $celda['fecha'] }}')"
                                            title="Agregar evento este día"
                                            aria-label="Agregar evento el {{ $celda['fecha'] }}"
                                            class="flex h-5 w-5 items-center justify-center rounded-md text-xs font-bold text-slate-400 opacity-0 transition hover:bg-blue-100 hover:text-blue-600 focus:opacity-100 group-hover:opacity-100"
                                        >
                                            +
                                        </button>
                                    @endif
                                </div>

                                <div class="space-y-1">
                                    @foreach ($itemsVisibles as $chip)
                                        @php
                                            $coloresChip = CalendarioPresentacion::clasesColor((string) ($chip['color'] ?? 'blue'));
                                        @endphp
                                        <div
                                            title="{{ $chip['hora_texto'] }} · {{ $chip['titulo'] }}"
                                            class="truncate rounded-md border px-1.5 py-0.5 text-[11px] font-medium {{ $coloresChip['chip'] }} {{ $celda['en_mes'] ? '' : 'opacity-65' }}"
                                        >
                                            <span class="font-semibold">{{ $chip['hora_corta'] }}</span>
                                            <span> · {{ $chip['titulo'] }}</span>
                                        </div>
                                    @endforeach

                                    @if ($restantes > 0)
                                        <p class="px-1 text-[10px] font-semibold text-slate-500">
                                            +{{ $restantes }} más
                                        </p>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                {{-- VISTA SEMANA --}}
                @elseif ($vistaCalendario === 'semana')
                    <div class="grid grid-cols-1 divide-y divide-slate-100 md:grid-cols-7 md:divide-x md:divide-y-0">
                        @foreach ($diasSemana as $diaSem)
                            <div
                                wire:key="col-sem-{{ $diaSem['fecha'] }}"
                                @click="seleccionarDia('{{ $diaSem['fecha'] }}', true)"
                                :class="fechaActiva === '{{ $diaSem['fecha'] }}' ? 'bg-blue-50/30 ring-2 ring-inset ring-blue-500' : 'bg-white hover:bg-slate-50/60'"
                                class="flex min-h-[340px] cursor-pointer flex-col p-2.5 transition"
                            >
                                <div class="mb-3 flex items-center justify-between border-b border-slate-100 pb-2">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-[11px] font-bold uppercase text-slate-400">
                                            {{ $diaSem['dia_corto'] }}
                                        </span>
                                        <span class="{{ $diaSem['es_hoy'] ? 'flex h-6 w-6 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white' : 'text-sm font-bold text-slate-800' }}">
                                            {{ $diaSem['dia'] }}
                                        </span>
                                    </div>

                                    @if ($tablasDisponibles)
                                        <button
                                            type="button"
                                            wire:click.stop="abrirModalCrear('{{ $diaSem['fecha'] }}')"
                                            title="Agregar evento este día"
                                            class="flex h-6 w-6 items-center justify-center rounded-md text-xs font-bold text-slate-400 transition hover:bg-blue-100 hover:text-blue-600"
                                        >
                                            +
                                        </button>
                                    @endif
                                </div>

                                <div class="flex-1 space-y-2">
                                    @forelse ($diaSem['items'] as $bloque)
                                        @php
                                            $coloresBloque = CalendarioPresentacion::clasesColor((string) ($bloque['color'] ?? 'blue'));
                                        @endphp
                                        <div class="rounded-xl border px-2.5 py-2 text-xs {{ $coloresBloque['chip'] }}">
                                            <p class="text-[10px] font-bold uppercase opacity-80">
                                                {{ $bloque['hora_corta'] }}
                                            </p>
                                            <p class="mt-0.5 line-clamp-2 font-semibold">
                                                {{ $bloque['titulo'] }}
                                            </p>
                                            @if (! empty($bloque['subtitulo']))
                                                <p class="mt-0.5 truncate text-[10px] opacity-80">
                                                    {{ $bloque['subtitulo'] }}
                                                </p>
                                            @endif
                                        </div>
                                    @empty
                                        <p class="pt-6 text-center text-[11px] text-slate-300">
                                            Sin eventos
                                        </p>
                                    @endforelse
                                </div>
                            </div>
                        @endforeach
                    </div>

                {{-- VISTA DÍA --}}
                @else
                    <div class="p-5">
                        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                            <div>
                                <h3 class="text-base font-bold text-slate-900">
                                    {{ $fechaDiaCompleta }}
                                </h3>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    {{ count($agendaDelDia) === 0 ? 'Sin actividades programadas' : count($agendaDelDia).' '.(count($agendaDelDia) === 1 ? 'actividad programada' : 'actividades programadas') }}
                                </p>
                            </div>

                            <button
                                type="button"
                                wire:click="abrirModalCrear('{{ $fechaSeleccionada }}')"
                                @if (! $tablasDisponibles || $periodoSoloLectura) disabled @endif
                                class="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                + Agregar evento
                            </button>
                        </div>

                        <div class="space-y-3">
                            @forelse ($agendaDelDia as $itemDia)
                                @php
                                    $coloresDia = CalendarioPresentacion::clasesColor((string) ($itemDia['color'] ?? 'blue'));
                                @endphp
                                <div class="relative overflow-hidden rounded-xl border border-slate-200 bg-white p-4 pl-5 shadow-sm">
                                    <span class="absolute inset-y-0 left-0 w-1.5 {{ $coloresDia['barra_bg'] }}"></span>

                                    <div class="flex flex-wrap items-start justify-between gap-3">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="text-xs font-semibold text-slate-500">
                                                    {{ $itemDia['hora_texto'] }}
                                                </span>
                                                <span class="rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $coloresDia['badge'] }}">
                                                    {{ $itemDia['etiqueta'] }}
                                                </span>
                                            </div>

                                            <h4 class="mt-1 text-sm font-bold text-slate-900">
                                                {{ $itemDia['titulo'] }}
                                            </h4>

                                            @if (! empty($itemDia['descripcion']))
                                                <p class="mt-1 text-xs leading-relaxed text-slate-600">
                                                    {{ $itemDia['descripcion'] }}
                                                </p>
                                            @endif

                                            <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                                @if (! empty($itemDia['ubicacion']))
                                                    <span class="rounded-md bg-slate-100 px-2 py-0.5 font-medium text-slate-700">
                                                        {{ $itemDia['ubicacion'] }}
                                                    </span>
                                                @endif
                                                @if (! empty($itemDia['subtitulo']))
                                                    <span>{{ $itemDia['subtitulo'] }}</span>
                                                @endif
                                            </div>
                                        </div>

                                        @if (! empty($itemDia['editable']) && ! $periodoSoloLectura)
                                            <div class="flex items-center gap-1">
                                                <button
                                                    type="button"
                                                    wire:click="abrirModalEditar({{ (int) $itemDia['origen_id'] }})"
                                                    title="Editar evento"
                                                    aria-label="Editar evento"
                                                    class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-blue-600"
                                                >
                                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z" />
                                                    </svg>
                                                </button>
                                                <button
                                                    type="button"
                                                    wire:click="solicitarEliminarEvento({{ (int) $itemDia['origen_id'] }})"
                                                    title="Eliminar evento"
                                                    aria-label="Eliminar evento"
                                                    class="rounded-lg p-1.5 text-slate-400 transition hover:bg-red-50 hover:text-red-600"
                                                >
                                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                    </svg>
                                                </button>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <div class="rounded-xl border border-dashed border-slate-200 px-6 py-12 text-center">
                                    <p class="text-sm font-semibold text-slate-600">No hay eventos programados para este día</p>
                                    <p class="mt-1 text-xs text-slate-400">Puedes agregar un evento personalizado usando el botón superior.</p>
                                </div>
                            @endforelse
                        </div>
                    </div>
                @endif
            </section>

            {{-- COLUMNA DERECHA: AGENDA DEL DÍA --}}
            <aside class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-4">
                <div>
                    <div class="border-b border-slate-100 pb-4">
                        <h2 class="text-base font-bold text-slate-900">
                            Agenda del Día · <span x-text="fechaActiva === fechaServidor ? @js($fechaAgendaCorta) : fechaCorta(fechaActiva)">{{ $fechaAgendaCorta }}</span>
                        </h2>
                        <p class="mt-0.5 text-xs font-medium text-slate-500" x-text="textoConteo()">
                            @if (count($agendaDelDia) === 0)
                                Sin eventos programados
                            @elseif (count($agendaDelDia) === 1)
                                1 evento programado
                            @else
                                {{ count($agendaDelDia) }} eventos programados
                            @endif
                        </p>
                    </div>

                    <div x-show="fechaActiva === fechaServidor" class="mt-4 space-y-3">
                        @forelse ($agendaDelDia as $itemAgenda)
                            @php
                                $coloresAgenda = CalendarioPresentacion::clasesColor((string) ($itemAgenda['color'] ?? 'blue'));
                                $metaEtiqueta = $itemAgenda['ubicacion'] ?: ($itemAgenda['subtitulo'] ?: $itemAgenda['etiqueta']);
                            @endphp
                            <div
                                wire:key="agenda-item-{{ $itemAgenda['clave'] }}"
                                class="relative overflow-hidden rounded-xl border border-slate-200 bg-white p-3.5 pl-4 transition hover:border-slate-300"
                            >
                                <span class="absolute inset-y-0 left-0 w-1 {{ $coloresAgenda['barra_bg'] }}"></span>

                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-semibold text-slate-500">
                                        {{ $itemAgenda['hora_texto'] }}
                                    </span>

                                    <div class="flex items-center gap-1">
                                        @if (! empty($itemAgenda['notificar_el_dia']))
                                            <span
                                                title="{{ ! empty($itemAgenda['aviso_enviado']) ? 'Aviso enviado' : 'Con recordatorio el día del evento' }}"
                                                class="inline-flex h-6 w-6 items-center justify-center rounded-md {{ ! empty($itemAgenda['aviso_enviado']) ? 'text-emerald-600' : 'text-blue-500' }}"
                                            >
                                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .53-.21 1.04-.6 1.4L4 17h5m6 0a3 3 0 11-6 0" />
                                                </svg>
                                            </span>
                                        @endif

                                        @if (! empty($itemAgenda['editable']) && ! $periodoSoloLectura)
                                            <button
                                                type="button"
                                                wire:click="alternarImportante({{ (int) $itemAgenda['origen_id'] }})"
                                                title="{{ ! empty($itemAgenda['es_importante']) ? 'Quitar marca de importante' : 'Marcar como importante' }}"
                                                aria-label="Alternar importante"
                                                class="inline-flex h-6 w-6 items-center justify-center rounded-md transition {{ ! empty($itemAgenda['es_importante']) ? 'text-amber-500 hover:bg-amber-50' : 'text-slate-300 hover:bg-slate-100 hover:text-amber-500' }}"
                                            >
                                                <svg class="h-3.5 w-3.5" fill="{{ ! empty($itemAgenda['es_importante']) ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z" />
                                                </svg>
                                            </button>

                                            <button
                                                type="button"
                                                wire:click="abrirModalEditar({{ (int) $itemAgenda['origen_id'] }})"
                                                title="Editar evento"
                                                aria-label="Editar evento"
                                                class="inline-flex h-6 w-6 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-blue-600"
                                            >
                                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z" />
                                                </svg>
                                            </button>

                                            <button
                                                type="button"
                                                wire:click="solicitarEliminarEvento({{ (int) $itemAgenda['origen_id'] }})"
                                                title="Eliminar evento"
                                                aria-label="Eliminar evento"
                                                class="inline-flex h-6 w-6 items-center justify-center rounded-md text-slate-400 transition hover:bg-red-50 hover:text-red-600"
                                            >
                                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        @endif
                                    </div>
                                </div>

                                <h3 class="mt-1 text-sm font-bold text-slate-900">
                                    {{ $itemAgenda['titulo'] }}
                                </h3>

                                @if (! empty($metaEtiqueta))
                                    <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">
                                            {{ $metaEtiqueta }}
                                        </span>
                                        @if (! empty($itemAgenda['ubicacion']) && ! empty($itemAgenda['subtitulo']) && $itemAgenda['ubicacion'] !== $itemAgenda['subtitulo'])
                                            <span class="inline-flex rounded-md px-2 py-0.5 text-[11px] font-medium {{ $coloresAgenda['badge'] }}">
                                                {{ $itemAgenda['subtitulo'] }}
                                            </span>
                                        @endif
                                    </div>
                                @endif

                                @if (! empty($itemAgenda['descripcion']))
                                    <p class="mt-2 line-clamp-2 text-xs text-slate-500">
                                        {{ $itemAgenda['descripcion'] }}
                                    </p>
                                @endif
                            </div>
                        @empty
                            <div class="rounded-xl border border-slate-100 bg-slate-50/70 px-4 py-10 text-center">
                                <p class="text-sm font-semibold text-slate-600">Día libre</p>
                                <p class="mt-1 text-xs text-slate-400">
                                    No hay clases, evaluaciones ni eventos registrados para esta fecha.
                                </p>
                            </div>
                        @endforelse
                    </div>

                    {{-- Agenda instantánea en cliente al cambiar de día en el mismo mes/semana --}}
                    <div x-show="fechaActiva !== fechaServidor" x-cloak class="mt-4 space-y-3">
                        <template x-if="agendaActual().length === 0">
                            <div class="rounded-xl border border-slate-100 bg-slate-50/70 px-4 py-10 text-center">
                                <p class="text-sm font-semibold text-slate-600">Día libre</p>
                                <p class="mt-1 text-xs text-slate-400">
                                    No hay clases, evaluaciones ni eventos registrados para esta fecha.
                                </p>
                            </div>
                        </template>

                        <template x-for="item in agendaActual()" :key="'alpine-doc-' + item.clave">
                            <div class="relative overflow-hidden rounded-xl border border-slate-200 bg-white p-3.5 pl-4 transition hover:border-slate-300">
                                <span class="absolute inset-y-0 left-0 w-1" :class="barraColor(item.color)"></span>

                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-semibold text-slate-500" x-text="item.hora_texto"></span>

                                    <div class="flex items-center gap-1">
                                        <template x-if="item.notificar_el_dia">
                                            <span
                                                :title="item.aviso_enviado ? 'Aviso enviado' : 'Con recordatorio el día del evento'"
                                                :class="item.aviso_enviado ? 'text-emerald-600' : 'text-blue-500'"
                                                class="inline-flex h-6 w-6 items-center justify-center rounded-md"
                                            >
                                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .53-.21 1.04-.6 1.4L4 17h5m6 0a3 3 0 11-6 0" />
                                                </svg>
                                            </span>
                                        </template>

                                        @if (! $periodoSoloLectura)
                                        <template x-if="item.editable">
                                            <div class="flex items-center gap-1">
                                                <button
                                                    type="button"
                                                    @click="$wire.alternarImportante(item.origen_id)"
                                                    :title="item.es_importante ? 'Quitar marca de importante' : 'Marcar como importante'"
                                                    aria-label="Alternar importante"
                                                    :class="item.es_importante ? 'text-amber-500 hover:bg-amber-50' : 'text-slate-300 hover:bg-slate-100 hover:text-amber-500'"
                                                    class="inline-flex h-6 w-6 items-center justify-center rounded-md transition"
                                                >
                                                    <svg class="h-3.5 w-3.5" :fill="item.es_importante ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z" />
                                                    </svg>
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="$wire.abrirModalEditar(item.origen_id)"
                                                    title="Editar evento"
                                                    aria-label="Editar evento"
                                                    class="inline-flex h-6 w-6 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-blue-600"
                                                >
                                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z" />
                                                    </svg>
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="$wire.solicitarEliminarEvento(item.origen_id)"
                                                    title="Eliminar evento"
                                                    aria-label="Eliminar evento"
                                                    class="inline-flex h-6 w-6 items-center justify-center rounded-md text-slate-400 transition hover:bg-red-50 hover:text-red-600"
                                                >
                                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </template>
                                        @endif
                                    </div>
                                </div>

                                <h3 class="mt-1 text-sm font-bold text-slate-900" x-text="item.titulo"></h3>

                                <div class="mt-2 flex flex-wrap items-center gap-1.5" x-show="item.ubicacion || item.subtitulo || item.etiqueta">
                                    <span class="inline-flex rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700" x-text="item.ubicacion || item.subtitulo || item.etiqueta"></span>
                                    <template x-if="item.ubicacion && item.subtitulo && item.ubicacion !== item.subtitulo">
                                        <span class="inline-flex rounded-md px-2 py-0.5 text-[11px] font-medium" :class="badgeColor(item.color)" x-text="item.subtitulo"></span>
                                    </template>
                                </div>

                                <p x-show="item.descripcion" class="mt-2 line-clamp-2 text-xs text-slate-500" x-text="item.descripcion"></p>
                            </div>
                        </template>
                    </div>
                </div>

                <button
                    type="button"
                    @click="$wire.abrirModalCrear(fechaActiva)"
                    @if (! $tablasDisponibles || $periodoSoloLectura) disabled @endif
                    class="mt-5 flex w-full items-center justify-center gap-1.5 rounded-xl border border-dashed border-slate-300 px-4 py-2.5 text-xs font-semibold text-slate-600 transition hover:border-blue-400 hover:bg-blue-50/50 hover:text-blue-600 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <span>+ Agregar evento este día</span>
                </button>
            </aside>
        </div>

    {{-- =========================================================
         PESTAÑA 2: EVENTOS IMPORTANTES
    ========================================================== --}}
    @elseif ($tabActiva === 'importantes')
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">
                        Eventos importantes y evaluaciones próximas
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Próximos 60 días de eventos marcados como importantes, parciales, quizzes y talleres.
                    </p>
                </div>

                <button
                    type="button"
                    wire:click="abrirModalCrear(null, true)"
                    @if (! $tablasDisponibles || $periodoSoloLectura) disabled @endif
                    class="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <span>+ Crear evento importante</span>
                </button>
            </div>

            <div class="mt-5 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @forelse ($eventosImportantesLista as $item)
                    @php
                        $colores = CalendarioPresentacion::clasesColor((string) ($item['color'] ?? 'blue'));
                        $fechaTexto = CalendarioPresentacion::fechaConDiaYHora(
                            (string) ($item['fecha'] ?? ''),
                            $item['hora_corta'] ?? null
                        );
                    @endphp
                    <article
                        wire:key="tab-imp-{{ $item['clave'] }}"
                        class="flex flex-col justify-between gap-3 rounded-2xl border border-slate-200 border-t-4 {{ $colores['borde_superior'] }} bg-white p-4 shadow-sm"
                    >
                        <div>
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="text-sm font-bold text-slate-900">
                                    {{ $item['titulo'] }}
                                </h3>

                                @if (! empty($item['editable']) && ! $periodoSoloLectura)
                                    <div class="flex shrink-0 items-center gap-1">
                                        <button
                                            type="button"
                                            wire:click="abrirModalEditar({{ (int) $item['origen_id'] }})"
                                            title="Editar evento"
                                            class="rounded-md p-1 text-slate-400 transition hover:bg-slate-100 hover:text-blue-600"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z" />
                                            </svg>
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="solicitarEliminarEvento({{ (int) $item['origen_id'] }})"
                                            title="Eliminar evento"
                                            class="rounded-md p-1 text-slate-400 transition hover:bg-red-50 hover:text-red-600"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    </div>
                                @endif
                            </div>

                            <p class="mt-1 text-xs font-medium text-slate-500">
                                {{ $fechaTexto }}
                            </p>

                            @if (! empty($item['ubicacion']))
                                <p class="mt-1 text-xs text-slate-500">
                                    Ubicación: {{ $item['ubicacion'] }}
                                </p>
                            @endif

                            @if (! empty($item['descripcion']))
                                <p class="mt-2 line-clamp-2 text-xs text-slate-600">
                                    {{ $item['descripcion'] }}
                                </p>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                            <span class="inline-flex max-w-[160px] truncate rounded-lg px-2.5 py-1 text-[11px] font-semibold {{ $colores['badge'] }}">
                                {{ $item['subtitulo'] ?: $item['etiqueta'] }}
                            </span>

                            @if (! empty($item['editable']))
                                @if (! empty($item['aviso_enviado']))
                                    <span class="inline-flex items-center rounded-lg bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700">
                                        ✓ Aviso enviado
                                    </span>
                                @else
                                    <button
                                        type="button"
                                        wire:click="notificarEventoAhora({{ (int) $item['origen_id'] }})"
                                        @if (! $tablasDisponibles || ! $tablaNotificacionesDisponible) disabled @endif
                                        class="inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-blue-700 transition hover:bg-blue-100 disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        <span>Notificar grupo</span>
                                    </button>
                                @endif
                            @else
                                <span class="inline-flex items-center rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-medium text-slate-600">
                                    Alerta automática del día
                                </span>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="col-span-full rounded-xl border border-dashed border-slate-200 px-6 py-12 text-center">
                        <p class="text-sm font-semibold text-slate-600">Sin eventos importantes próximos</p>
                        <p class="mt-1 text-xs text-slate-400">
                            No hay eventos destacados, parciales ni entregas en los próximos 60 días.
                        </p>
                    </div>
                @endforelse
            </div>
        </section>

    {{-- =========================================================
         PESTAÑA 3: NOTIFICACIONES
    ========================================================== --}}
    @else
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-4">
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        wire:click="$set('filtroNotificaciones', 'todas')"
                        class="rounded-xl px-3.5 py-1.5 text-xs font-semibold transition {{ $filtroNotificaciones === 'todas' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                    >
                        Todas
                    </button>
                    <button
                        type="button"
                        wire:click="$set('filtroNotificaciones', 'no_leidas')"
                        class="rounded-xl px-3.5 py-1.5 text-xs font-semibold transition {{ $filtroNotificaciones === 'no_leidas' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                    >
                        No leídas @if ($noLeidasCount > 0) ({{ $noLeidasCount }}) @endif
                    </button>
                    <button
                        type="button"
                        wire:click="$set('filtroNotificaciones', 'hoy')"
                        class="rounded-xl px-3.5 py-1.5 text-xs font-semibold transition {{ $filtroNotificaciones === 'hoy' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                    >
                        Hoy
                    </button>
                </div>

                @if ($noLeidasCount > 0 && $tablaNotificacionesDisponible)
                    <button
                        type="button"
                        wire:click="marcarTodasNotificacionesLeidas"
                        class="rounded-xl border border-blue-200 bg-blue-50 px-3.5 py-1.5 text-xs font-semibold text-blue-700 transition hover:bg-blue-100"
                    >
                        Marcar todas como leídas
                    </button>
                @endif
            </div>

            <div class="mt-4 divide-y divide-slate-100">
                @forelse ($notificacionesLista as $notif)
                    @php
                        $coloresNotif = CalendarioPresentacion::clasesColor((string) ($notif['color'] ?? 'blue'));
                    @endphp
                    <div
                        wire:key="tab-notif-{{ $notif['id'] }}"
                        class="flex flex-col justify-between gap-3 py-4 sm:flex-row sm:items-center {{ ! $notif['leida'] ? 'bg-blue-50/30 px-3 -mx-3 rounded-xl' : '' }}"
                    >
                        <div class="flex items-start gap-3">
                            <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full {{ $notif['leida'] ? 'bg-slate-200' : 'bg-blue-600' }}"></span>

                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $coloresNotif['badge'] }}">
                                        {{ $notif['origen_etiqueta'] }}
                                    </span>
                                    <span class="text-xs font-medium text-slate-400">
                                        {{ $notif['fecha_corta'] }}@if (! empty($notif['hora_evento'])) · {{ $notif['hora_evento'] }}@endif
                                    </span>
                                </div>

                                <h3 class="mt-1 text-sm {{ $notif['leida'] ? 'font-semibold text-slate-700' : 'font-bold text-slate-900' }}">
                                    {{ $notif['titulo'] }}
                                </h3>

                                @if (! empty($notif['mensaje']))
                                    <p class="mt-0.5 text-xs text-slate-600">
                                        {{ $notif['mensaje'] }}
                                    </p>
                                @endif
                            </div>
                        </div>

                        <div class="flex shrink-0 flex-wrap items-center gap-2 pl-5 sm:pl-0">
                            @if (! $notif['leida'])
                                <button
                                    type="button"
                                    wire:click="marcarNotificacionLeida({{ (int) $notif['id'] }})"
                                    class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                >
                                    Marcar como leída
                                </button>
                            @endif

                            @if (! empty($notif['fecha_evento']))
                                <button
                                    type="button"
                                    wire:click="verDiaEnCalendario('{{ $notif['fecha_evento'] }}', {{ (int) $notif['id'] }})"
                                    class="rounded-lg bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 transition hover:bg-blue-100"
                                >
                                    Ver día en calendario
                                </button>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="py-12 text-center">
                        <p class="text-sm font-semibold text-slate-600">
                            No hay notificaciones para mostrar
                        </p>
                        <p class="mt-1 text-xs text-slate-400">
                            Aquí aparecerán los recordatorios diarios y avisos enviados en tu calendario.
                        </p>
                    </div>
                @endforelse
            </div>
        </section>
    @endif

    {{-- =========================================================
         MODAL CREAR / EDITAR EVENTO
    ========================================================== --}}
    @if ($mostrarModalEvento)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]">
            <div class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">
                            {{ $eventoEditandoId !== null ? 'Editar evento' : 'Crear evento' }}
                        </h3>
                        <p class="text-xs text-slate-500">
                            Programa un evento académico, reunión o recordatorio en tu calendario.
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="cerrarModalEvento"
                        aria-label="Cerrar modal"
                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                    >
                        ✕
                    </button>
                </div>

                <form wire:submit="guardarEvento" class="space-y-4 p-6">
                    @if (session()->has('mensaje'))
                        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-semibold text-emerald-700">
                            {{ session('mensaje') }}
                        </div>
                    @endif

                    @error('evento')
                        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-2.5 text-xs font-semibold text-red-700">
                            {{ $message }}
                        </div>
                    @enderror

                    <div>
                        <label for="cal-form-titulo" class="block text-xs font-semibold text-slate-700">
                            Título *
                        </label>
                        <input
                            id="cal-form-titulo"
                            type="text"
                            wire:model="formTitulo"
                            placeholder="Ej. Taller de SQL, Asesoría previa al parcial..."
                            class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                        >
                        @error('formTitulo')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <label for="cal-form-fecha" class="block text-xs font-semibold text-slate-700">
                                Fecha *
                            </label>
                            <input
                                id="cal-form-fecha"
                                type="date"
                                wire:model="formFecha"
                                class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                            >
                            @error('formFecha')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="cal-form-hora-inicio" class="block text-xs font-semibold text-slate-700">
                                Hora inicio *
                            </label>
                            <input
                                id="cal-form-hora-inicio"
                                type="time"
                                wire:model="formHoraInicio"
                                class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                            >
                            @error('formHoraInicio')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="cal-form-hora-fin" class="block text-xs font-semibold text-slate-700">
                                Hora fin <span class="font-normal text-slate-400">(opcional)</span>
                            </label>
                            <input
                                id="cal-form-hora-fin"
                                type="time"
                                wire:model="formHoraFin"
                                class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                            >
                            @error('formHoraFin')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="cal-form-ubicacion" class="block text-xs font-semibold text-slate-700">
                                Ubicación <span class="font-normal text-slate-400">(opcional)</span>
                            </label>
                            <input
                                id="cal-form-ubicacion"
                                type="text"
                                wire:model="formUbicacion"
                                placeholder="Ej. Aula 302 o Virtual"
                                class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                            >
                            @error('formUbicacion')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="cal-form-tipo" class="block text-xs font-semibold text-slate-700">
                                Tipo
                            </label>
                            <select
                                id="cal-form-tipo"
                                wire:model="formTipo"
                                @change="if ($event.target.value === '{{ CalendarioEvento::TIPO_IMPORTANTE }}' || $event.target.value === '{{ CalendarioEvento::TIPO_PARCIAL }}') { $wire.formEsImportante = true }"
                                class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                            >
                                <option value="{{ CalendarioEvento::TIPO_EVENTO }}">Evento</option>
                                <option value="{{ CalendarioEvento::TIPO_IMPORTANTE }}">Importante</option>
                                <option value="{{ CalendarioEvento::TIPO_TALLER }}">Taller</option>
                                <option value="{{ CalendarioEvento::TIPO_PROYECTO }}">Proyecto</option>
                                <option value="{{ CalendarioEvento::TIPO_ACTIVIDAD }}">Actividad</option>
                                <option value="{{ CalendarioEvento::TIPO_QUIZ }}">Quiz</option>
                                <option value="{{ CalendarioEvento::TIPO_PARCIAL }}">Parcial</option>
                                <option value="{{ CalendarioEvento::TIPO_INSTITUCIONAL }}">Institucional</option>
                                <option value="{{ CalendarioEvento::TIPO_REUNION }}">Reunión</option>
                                <option value="{{ CalendarioEvento::TIPO_TUTORIA }}">Tutoría</option>
                            </select>
                            @error('formTipo')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div x-data="{ alcance: $wire.entangle('formAlcance') }" class="space-y-4">
                        <div>
                            <label for="cal-form-alcance" class="block text-xs font-semibold text-slate-700">
                                Alcance
                            </label>
                            <select
                                id="cal-form-alcance"
                                wire:model="formAlcance"
                                x-model="alcance"
                                class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                            >
                                <option value="{{ CalendarioEvento::ALCANCE_GRUPOS }}">Grupos específicos</option>
                                <option value="{{ CalendarioEvento::ALCANCE_TODOS_GRUPOS }}">Todos mis grupos</option>
                                <option value="{{ CalendarioEvento::ALCANCE_TODOS_ALUMNOS }}">General · Todos los alumnos</option>
                            </select>
                            @error('formAlcance')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div
                            x-show="alcance === '{{ CalendarioEvento::ALCANCE_GRUPOS }}'"
                            x-cloak
                            class="rounded-xl border border-slate-200 bg-slate-50/70 p-4"
                        >
                            <p class="mb-2 text-xs font-semibold text-slate-700">
                                Selecciona los grupos destinatarios *
                            </p>

                            @if (count($grupos) === 0)
                                <p class="text-xs text-slate-500">
                                    Aún no tienes grupos registrados para seleccionar.
                                </p>
                            @else
                                <div class="grid max-h-40 gap-2 overflow-y-auto sm:grid-cols-2">
                                    @foreach ($grupos as $grupo)
                                        <label
                                            wire:key="modal-grupo-check-{{ $grupo['id'] }}"
                                            class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700 transition hover:border-blue-300"
                                        >
                                            <input
                                                type="checkbox"
                                                wire:model="formGrupoIds"
                                                value="{{ $grupo['id'] }}"
                                                class="rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                            >
                                            <span class="truncate font-medium">
                                                {{ $grupo['materia'] }} · Sem {{ $grupo['semestre'] }} ({{ $grupo['anio'] }})
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif

                            @error('formGrupoIds')
                                <p class="mt-2 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <label for="cal-form-descripcion" class="block text-xs font-semibold text-slate-700">
                            Descripción <span class="font-normal text-slate-400">(opcional)</span>
                        </label>
                        <textarea
                            id="cal-form-descripcion"
                            wire:model="formDescripcion"
                            rows="3"
                            placeholder="Detalles, enlaces o indicaciones adicionales..."
                            class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                        ></textarea>
                        @error('formDescripcion')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-2 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                        <label class="flex cursor-pointer items-center gap-2.5 text-xs font-medium text-slate-700">
                            <input
                                type="checkbox"
                                wire:model="formEsImportante"
                                class="rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                            >
                            <span>Marcar como evento importante</span>
                        </label>

                        <label class="flex cursor-pointer items-center gap-2.5 text-xs font-medium text-slate-700">
                            <input
                                type="checkbox"
                                wire:model="formNotificarElDia"
                                class="rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                            >
                            <span>Enviar notificación automática el día del evento</span>
                        </label>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-100 pt-4">
                        <button
                            type="button"
                            wire:click="cerrarModalEvento"
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                        >
                            Cancelar
                        </button>

                        @if ($eventoEditandoId === null)
                            <button
                                type="button"
                                wire:click="guardarYAgregarOtro"
                                wire:loading.attr="disabled"
                                wire:target="guardarEvento,guardarYAgregarOtro"
                                class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-2 text-xs font-semibold text-blue-700 transition hover:bg-blue-100 disabled:opacity-50"
                            >
                                Guardar y agregar otro
                            </button>
                        @endif

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="guardarEvento,guardarYAgregarOtro"
                            class="rounded-xl bg-blue-600 px-5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:opacity-50"
                        >
                            <span wire:loading.remove wire:target="guardarEvento,guardarYAgregarOtro">Guardar evento</span>
                            <span wire:loading wire:target="guardarEvento,guardarYAgregarOtro">Guardando...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- =========================================================
         MODAL CONFIRMAR ELIMINACIÓN
    ========================================================== --}}
    @if ($eventoEliminarId !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl">
                <div class="flex items-start gap-3.5">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-red-100 text-red-600">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Eliminar evento</h3>
                        <p class="mt-1 text-xs leading-relaxed text-slate-600">
                            ¿Estás seguro de eliminar el evento
                            <span class="font-semibold text-slate-800">«{{ $eventoEliminarTitulo }}»</span>?
                            También se eliminarán sus notificaciones asociadas y esta acción no se puede deshacer.
                        </p>
                    </div>
                </div>

                <div class="mt-5 flex justify-end gap-2.5">
                    <button
                        type="button"
                        wire:click="cancelarEliminarEvento"
                        class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        wire:click="confirmarEliminarEvento"
                        wire:loading.attr="disabled"
                        wire:target="confirmarEliminarEvento"
                        class="rounded-xl bg-red-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-red-700 disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="confirmarEliminarEvento">Eliminar evento</span>
                        <span wire:loading wire:target="confirmarEliminarEvento">Eliminando...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
