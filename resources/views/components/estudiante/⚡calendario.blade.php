@php
    use App\Support\CalendarioPresentacion;
@endphp

<div class="mx-auto w-full min-w-0 max-w-7xl space-y-6">

    {{-- =========================================================
         AVISO SI TABLAS DE CALENDARIO AÚN NO EXISTEN
    ========================================================== --}}
    @if (! $tablasDisponibles || ! $tablaNotificacionesDisponible)
        <div class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 shadow-sm">
            <div class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008v.008H12v-.008zM21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <div>
                <p class="text-sm font-bold text-amber-900">Sincronización de eventos del calendario en espera</p>
                <p class="mt-0.5 text-xs text-amber-800">
                    Mientras se completan las migraciones del módulo, puedes consultar tus clases, entregas de talleres y evaluaciones programadas.
                </p>
            </div>
        </div>
    @endif

    @error('grupoFiltro')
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

        {{-- Filtro por materia inscrita --}}
        <div class="flex items-center gap-2">
            <select
                wire:model.live="grupoFiltroId"
                aria-label="Filtrar por materia"
                class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-100"
            >
                <option value="">Todas las materias</option>
                @foreach ($grupos as $grupo)
                    <option value="{{ $grupo['id'] }}">
                        {{ $grupo['materia'] }} — Sem {{ $grupo['semestre'] }} · {{ $grupo['anio'] }}
                    </option>
                @endforeach
            </select>
        </div>
    </div>

    {{-- =========================================================
         PESTAÑA 1: CALENDARIO
    ========================================================== --}}
    @if ($tabActiva === 'calendario')

        {{-- Eventos Importantes Próximos (solo lectura) --}}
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
                            wire:key="est-imp-card-{{ $item['clave'] }}"
                            class="flex flex-col justify-between gap-3 rounded-2xl border border-slate-200 border-t-4 {{ $colores['borde_superior'] }} bg-white p-4 shadow-sm"
                        >
                            <div>
                                <h3 class="line-clamp-2 text-sm font-bold text-slate-900">
                                    {{ $item['titulo'] }}
                                </h3>
                                <p class="mt-1.5 text-xs font-medium text-slate-500">
                                    {{ $fechaTexto }}
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                <span class="inline-flex max-w-[170px] truncate rounded-lg px-2.5 py-1 text-[11px] font-semibold {{ $colores['badge'] }}" title="{{ $item['subtitulo'] ?: $item['etiqueta'] }}">
                                    {{ $item['subtitulo'] ?: $item['etiqueta'] }}
                                </span>

                                <span class="inline-flex items-center rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-medium text-slate-600">
                                    {{ ! empty($item['notificar_el_dia']) ? 'Alerta el día' : $item['etiqueta'] }}
                                </span>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Grilla Principal: Calendario (8 cols) + Agenda del Día (4 cols) --}}
        <div
            wire:key="est-cal-grid-{{ $vistaCalendario }}-{{ $anio }}-{{ $mes }}-{{ $fechaSeleccionada }}-{{ count($itemsRangoCargados) }}-{{ $grupoFiltroId ?? 'all' }}"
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
                                wire:key="est-celda-mes-{{ $celda['fecha'] }}"
                                @click="seleccionarDia('{{ $celda['fecha'] }}', {{ $celda['en_mes'] ? 'true' : 'false' }})"
                                :class="fechaActiva === '{{ $celda['fecha'] }}' ? 'bg-blue-50/30 ring-2 ring-inset ring-blue-500' : ''"
                                class="min-h-[108px] cursor-pointer border-b border-r border-slate-100 p-1.5 transition {{ $celda['en_mes'] ? 'bg-white hover:bg-slate-50/80' : 'bg-slate-50/50 text-slate-300' }}"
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
                                wire:key="est-col-sem-{{ $diaSem['fecha'] }}"
                                @click="seleccionarDia('{{ $diaSem['fecha'] }}', true)"
                                :class="fechaActiva === '{{ $diaSem['fecha'] }}' ? 'bg-blue-50/30 ring-2 ring-inset ring-blue-500' : 'bg-white hover:bg-slate-50/60'"
                                class="flex min-h-[340px] cursor-pointer flex-col p-2.5 transition"
                            >
                                <div class="mb-3 flex items-center gap-1.5 border-b border-slate-100 pb-2">
                                    <span class="text-[11px] font-bold uppercase text-slate-400">
                                        {{ $diaSem['dia_corto'] }}
                                    </span>
                                    <span class="{{ $diaSem['es_hoy'] ? 'flex h-6 w-6 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white' : 'text-sm font-bold text-slate-800' }}">
                                        {{ $diaSem['dia'] }}
                                    </span>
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
                        <div class="mb-4 border-b border-slate-100 pb-4">
                            <h3 class="text-base font-bold text-slate-900">
                                {{ $fechaDiaCompleta }}
                            </h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                {{ count($agendaDelDia) === 0 ? 'Sin actividades programadas' : count($agendaDelDia).' '.(count($agendaDelDia) === 1 ? 'actividad programada' : 'actividades programadas') }}
                            </p>
                        </div>

                        <div class="space-y-3">
                            @forelse ($agendaDelDia as $itemDia)
                                @php
                                    $coloresDia = CalendarioPresentacion::clasesColor((string) ($itemDia['color'] ?? 'blue'));
                                @endphp
                                <div class="relative overflow-hidden rounded-xl border border-slate-200 bg-white p-4 pl-5 shadow-sm">
                                    <span class="absolute inset-y-0 left-0 w-1.5 {{ $coloresDia['barra_bg'] }}"></span>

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
                            @empty
                                <div class="rounded-xl border border-dashed border-slate-200 px-6 py-12 text-center">
                                    <p class="text-sm font-semibold text-slate-600">No hay eventos programados para este día</p>
                                    <p class="mt-1 text-xs text-slate-400">Selecciona otra fecha en el calendario para consultar tus actividades.</p>
                                </div>
                            @endforelse
                        </div>
                    </div>
                @endif
            </section>

            {{-- COLUMNA DERECHA: AGENDA DEL DÍA (SOLO LECTURA) --}}
            <aside class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-4">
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
                            wire:key="est-agenda-item-{{ $itemAgenda['clave'] }}"
                            class="relative overflow-hidden rounded-xl border border-slate-200 bg-white p-3.5 pl-4 transition hover:border-slate-300"
                        >
                            <span class="absolute inset-y-0 left-0 w-1 {{ $coloresAgenda['barra_bg'] }}"></span>

                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-semibold text-slate-500">
                                    {{ $itemAgenda['hora_texto'] }}
                                </span>

                                @if (! empty($itemAgenda['notificar_el_dia']))
                                    <span
                                        title="Con recordatorio del día"
                                        class="inline-flex h-6 w-6 items-center justify-center rounded-md text-blue-500"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .53-.21 1.04-.6 1.4L4 17h5m6 0a3 3 0 11-6 0" />
                                        </svg>
                                    </span>
                                @endif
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
                                No tienes clases, entregas ni eventos programados para esta fecha.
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
                                No tienes clases, entregas ni eventos programados para esta fecha.
                            </p>
                        </div>
                    </template>

                    <template x-for="item in agendaActual()" :key="'alpine-est-' + item.clave">
                        <div class="relative overflow-hidden rounded-xl border border-slate-200 bg-white p-3.5 pl-4 transition hover:border-slate-300">
                            <span class="absolute inset-y-0 left-0 w-1" :class="barraColor(item.color)"></span>

                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-semibold text-slate-500" x-text="item.hora_texto"></span>

                                <template x-if="item.notificar_el_dia">
                                    <span
                                        title="Con recordatorio del día"
                                        class="inline-flex h-6 w-6 items-center justify-center rounded-md text-blue-500"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .53-.21 1.04-.6 1.4L4 17h5m6 0a3 3 0 11-6 0" />
                                        </svg>
                                    </span>
                                </template>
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
            </aside>
        </div>

    {{-- =========================================================
         PESTAÑA 2: EVENTOS IMPORTANTES (SOLO LECTURA)
    ========================================================== --}}
    @elseif ($tabActiva === 'importantes')
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="border-b border-slate-100 pb-4">
                <h2 class="text-lg font-bold text-slate-900">
                    Eventos importantes y evaluaciones próximas
                </h2>
                <p class="mt-0.5 text-xs text-slate-500">
                    Próximos 60 días de eventos destacados, entregas de talleres, quizzes y parciales.
                </p>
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
                        wire:key="est-tab-imp-{{ $item['clave'] }}"
                        class="flex flex-col justify-between gap-3 rounded-2xl border border-slate-200 border-t-4 {{ $colores['borde_superior'] }} bg-white p-4 shadow-sm"
                    >
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">
                                {{ $item['titulo'] }}
                            </h3>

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
                            <span class="inline-flex max-w-[165px] truncate rounded-lg px-2.5 py-1 text-[11px] font-semibold {{ $colores['badge'] }}">
                                {{ $item['subtitulo'] ?: $item['etiqueta'] }}
                            </span>

                            <span class="inline-flex items-center rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-medium text-slate-600">
                                {{ ! empty($item['notificar_el_dia']) ? 'Alerta el día' : $item['etiqueta'] }}
                            </span>
                        </div>
                    </article>
                @empty
                    <div class="col-span-full rounded-xl border border-dashed border-slate-200 px-6 py-12 text-center">
                        <p class="text-sm font-semibold text-slate-600">Sin eventos importantes próximos</p>
                        <p class="mt-1 text-xs text-slate-400">
                            No hay eventos destacados, parciales ni entregas programadas en los próximos 60 días.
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
                        wire:key="est-tab-notif-{{ $notif['id'] }}"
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
                            Aquí aparecerán los recordatorios diarios y avisos de tus docentes.
                        </p>
                    </div>
                @endforelse
            </div>
        </section>
    @endif
</div>
