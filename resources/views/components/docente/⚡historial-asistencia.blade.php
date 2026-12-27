@php
    $grupoDisponible = $grupo !== null;
    // Garantizar que las fechas estén ordenadas cronológicamente de izquierda a derecha (más antigua -> más reciente)
    $fechasOrdenadas = collect($historial['fechas'] ?? [])->sort()->values()->toArray();
    $horasPorFecha = $historial['horas_por_fecha'] ?? [];
    $estudiantesHistorial = $historial['estudiantes'] ?? [];
    $diaActual = $grupoDisponible ? trim((string) ($grupo->dia_clase ?? '')) : '';
    $totalSesiones = count($fechasOrdenadas);
    $totalEstudiantes = count($estudiantesHistorial);
@endphp

<div class="mx-auto w-full min-w-0 max-w-7xl space-y-5">

    @include('components.docente.partials.filtro-periodo')

    @include('components.docente.partials.banner-solo-lectura')

    @if (! $grupoDisponible)
        <div class="grid grid-cols-1 gap-4 rounded-2xl border border-slate-200/80 bg-white px-5 py-3.5 shadow-sm lg:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] lg:items-center">
            <div>
                <h1 class="text-base font-bold tracking-tight text-slate-900 sm:text-lg">Historial de asistencia</h1>
                <p class="mt-0.5 text-xs text-slate-500">Sin grupos creados en este ciclo</p>
            </div>
            <div class="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-slate-100/80 p-1">
                <a href="{{ route('docente.notas') }}" class="rounded-lg px-3.5 py-1.5 text-xs font-semibold text-slate-600 transition hover:text-slate-900">Notas</a>
                <a href="{{ route('docente.asistencia') }}" class="rounded-lg px-3.5 py-1.5 text-xs font-semibold text-slate-600 transition hover:text-slate-900">Asistencia</a>
                <a href="{{ route('docente.asistencia.historial') }}" class="rounded-lg bg-white px-3.5 py-1.5 text-xs font-semibold text-blue-600 shadow-sm">Historial</a>
            </div>
            <div class="hidden lg:block"></div>
        </div>

        <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center shadow-sm">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-blue-50 text-blue-600">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 2.5" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.5 12a8.5 8.5 0 102.2-5.7L3.5 8.5M3.5 4.5v4h4" />
                </svg>
            </div>
            <h2 class="mt-4 text-base font-semibold text-slate-900">
                Aún no tienes grupos en este ciclo
            </h2>
            <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">
                Para consultar el historial de asistencia{{ $periodoSeleccionadoEtiqueta !== '' ? ' en ' . $periodoSeleccionadoEtiqueta : '' }}, primero crea tus grupos o importa la estructura desde un período anterior.
            </p>
            <div class="mt-5">
                <a
                    href="{{ route('docente.grupos') }}"
                    class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-5 py-2.5 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700"
                >
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" />
                    </svg>
                    Crear mis grupos
                </a>
            </div>
        </div>
    @else

    <!-- BARRA SUPERIOR INTEGRADA (POSICIÓN EXACTA DE NOTAS Y ASISTENCIA) -->
    <div class="grid grid-cols-1 gap-4 rounded-2xl border border-slate-200/80 bg-white px-5 py-3.5 shadow-sm lg:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] lg:items-center">

        <!-- IZQUIERDA: SELECTOR ELEGANTE DE MATERIA + SUBTÍTULO -->
        <div
            x-data="{ selectorAbierto: false }"
            @click.outside="selectorAbierto = false"
            @keydown.escape.window="selectorAbierto = false"
            class="relative min-w-0"
        >
            <div class="flex items-center gap-2">
                <span class="sr-only">Materia:</span>

                <button
                    id="selector-grupo-historial"
                    type="button"
                    @click="selectorAbierto = !selectorAbierto"
                    :aria-expanded="selectorAbierto"
                    aria-haspopup="listbox"
                    aria-label="Materia"
                    wire:loading.attr="disabled"
                    wire:target="seleccionarGrupo"
                    :class="selectorAbierto
                        ? 'border-slate-200 bg-slate-50 shadow-sm'
                        : 'border-transparent hover:border-slate-200/80 hover:bg-slate-50/80'"
                    class="group -ml-2 inline-flex max-w-full items-center gap-2 rounded-xl border px-2 py-1 text-left transition focus:outline-none focus:ring-2 focus:ring-blue-100"
                >
                    <span class="truncate text-base font-bold tracking-tight text-slate-900 sm:text-lg">
                        {{ $grupo->materia->nombre }}
                    </span>

                    <svg
                        :class="selectorAbierto ? 'rotate-180 text-slate-700' : 'text-slate-400 group-hover:text-slate-600'"
                        class="h-4 w-4 shrink-0 transition-transform duration-150"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        viewBox="0 0 24 24"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6" />
                    </svg>
                </button>
            </div>

            <!-- MENÚ DESPLEGABLE ELEGANTE DE MATERIAS -->
            <div
                x-show="selectorAbierto"
                x-cloak
                x-transition:enter="transition ease-out duration-150"
                x-transition:enter-start="opacity-0 -translate-y-1 scale-[0.98]"
                x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                x-transition:leave="transition ease-in duration-100"
                x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                x-transition:leave-end="opacity-0 -translate-y-1 scale-[0.98]"
                role="listbox"
                aria-label="Seleccionar materia"
                class="absolute left-0 top-full z-40 mt-2 w-[21rem] max-w-[calc(100vw-3rem)] overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-xl ring-1 ring-slate-900/5 sm:w-[24rem]"
            >
                <div class="flex items-center justify-between border-b border-slate-100 bg-slate-50/70 px-3.5 py-2">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                        Mis materias
                    </span>
                    <span class="inline-flex h-5 min-w-[1.25rem] items-center justify-center rounded-md bg-slate-200/70 px-1.5 text-[11px] font-semibold text-slate-600 tabular-nums">
                        {{ $grupos->count() }}
                    </span>
                </div>

                <div class="max-h-72 space-y-0.5 overflow-y-auto p-1.5">
                    @foreach ($grupos as $grupoOpcion)
                        @php
                            $esGrupoActual = $grupoOpcion->id === $grupo->id;
                            $diaOpcion = trim((string) ($grupoOpcion->dia_clase ?? ''));
                        @endphp

                        <button
                            type="button"
                            role="option"
                            aria-selected="{{ $esGrupoActual ? 'true' : 'false' }}"
                            value="{{ $grupoOpcion->id }}"
                            wire:key="opcion-grupo-historial-{{ $grupoOpcion->id }}"
                            wire:click="seleccionarGrupo({{ $grupoOpcion->id }})"
                            wire:loading.attr="disabled"
                            wire:target="seleccionarGrupo"
                            @click="selectorAbierto = false"
                            class="flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-left transition
                                {{ $esGrupoActual
                                    ? 'bg-blue-50/80 text-blue-700'
                                    : 'text-slate-700 hover:bg-slate-50' }}"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-semibold {{ $esGrupoActual ? 'text-blue-700' : 'text-slate-800' }}">
                                    {{ $grupoOpcion->materia->nombre }}
                                </div>

                                <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs {{ $esGrupoActual ? 'text-blue-600/80' : 'text-slate-500' }}">
                                    <span>Semestre {{ $grupoOpcion->semestre }} · {{ $grupoOpcion->anio }}</span>

                                    <span class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-medium
                                        {{ $diaOpcion !== ''
                                            ? ($esGrupoActual ? 'bg-blue-100/80 text-blue-700' : 'bg-slate-100 text-slate-600')
                                            : 'bg-slate-100/70 text-slate-400' }}"
                                    >
                                        <svg class="h-3 w-3 shrink-0 opacity-75" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <rect x="3.5" y="5" width="17" height="15.5" rx="2" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 3v4M16 3v4M3.5 10h17" />
                                        </svg>
                                        {{ $diaOpcion !== '' ? $diaOpcion : 'Sin día' }}
                                    </span>
                                </div>
                            </div>

                            @if ($esGrupoActual)
                                <svg class="h-4 w-4 shrink-0 text-blue-600" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                </svg>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                <span class="inline-block h-1.5 w-1.5 rounded-full bg-slate-400"></span>
                <span>Semestre {{ $grupo->semestre }} · {{ $grupo->anio }}</span>
                <span class="text-slate-300">·</span>
                <span class="inline-flex items-center gap-1 rounded-md bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium {{ $diaActual !== '' ? 'text-slate-600' : 'text-slate-400' }}">
                    {{ $diaActual !== '' ? $diaActual : 'Sin día' }}
                </span>
                <span class="text-slate-300">·</span>
                <span>{{ $grupo->docente->user->name }}</span>
            </div>
        </div>

        <!-- CENTRO: PESTAÑAS SEGMENTADAS -->
        <nav aria-label="Secciones del grupo" class="inline-flex w-fit items-center rounded-xl bg-slate-100 p-1 lg:justify-self-center">
            <a
                href="/docente/grupo/{{ $grupo->id }}/notas"
                class="min-w-[5.25rem] rounded-lg px-3.5 py-1.5 text-center text-xs font-medium text-slate-600 transition hover:text-slate-900"
            >
                Notas
            </a>

            <a
                href="/docente/grupo/{{ $grupo->id }}/asistencia"
                class="min-w-[5.25rem] rounded-lg px-3.5 py-1.5 text-center text-xs font-medium text-slate-600 transition hover:text-slate-900"
            >
                Asistencia
            </a>

            <span class="min-w-[5.25rem] rounded-lg bg-slate-800 px-3.5 py-1.5 text-center text-xs font-semibold text-white shadow-sm">
                Historial
            </span>
        </nav>

        <!-- DERECHA: RESUMEN DE SESIONES -->
        <div class="flex flex-wrap items-center gap-2 lg:justify-end lg:justify-self-end">
            <span class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-600 tabular-nums">
                <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <rect x="3.5" y="5" width="17" height="15.5" rx="2" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 3v4M16 3v4M3.5 10h17" />
                </svg>
                {{ $totalSesiones }} {{ $totalSesiones === 1 ? 'sesión' : 'sesiones' }}
            </span>
        </div>
    </div>

    <!-- LEYENDA INFORMATIVA -->
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white px-5 py-3 text-xs shadow-sm">
        <span class="font-semibold uppercase tracking-wider text-slate-400">
            Leyenda
        </span>

        <div class="flex flex-wrap items-center gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200/70 bg-emerald-50 px-2.5 py-1 font-medium text-emerald-700">
                <strong class="font-bold">P</strong> Presente
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-lg border border-amber-200/70 bg-amber-50 px-2.5 py-1 font-medium text-amber-700">
                <strong class="font-bold">T</strong> Tarde
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-200/70 bg-indigo-50 px-2.5 py-1 font-medium text-indigo-700">
                <strong class="font-bold">E</strong> Excusa
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-lg border border-rose-200/70 bg-rose-50 px-2.5 py-1 font-medium text-rose-700">
                <strong class="font-bold">A</strong> Ausente
            </span>
        </div>
    </div>

    <!-- TABLA DE HISTORIAL -->
    <div class="w-full min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="w-full overflow-x-auto">
            <table class="w-full min-w-max border-separate border-spacing-0 text-left">
                <thead>
                    <tr class="bg-slate-50/70">
                        <!-- ESTUDIANTE (FIJO IZQUIERDA, AJUSTADO AL CONTENIDO) -->
                        <th class="sticky left-0 z-30 w-px whitespace-nowrap border-b border-r border-slate-200 bg-slate-50 px-4 py-3 align-bottom shadow-[4px_0_8px_-4px_rgba(15,23,42,0.12)]">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-xs font-semibold text-slate-700">Estudiante</span>
                                <span class="inline-flex h-5 min-w-[1.25rem] items-center justify-center rounded-md bg-slate-200/80 px-1.5 text-[11px] font-semibold text-slate-600 tabular-nums">
                                    {{ $totalEstudiantes }}
                                </span>
                            </div>
                        </th>

                        <!-- FECHAS EN ROTACIÓN VERTICAL (AJUSTADAS AL CONTENIDO) -->
                        @foreach ($fechasOrdenadas as $fecha)
                            @php
                                $horaMeta = $horasPorFecha[$fecha] ?? null;
                                $horaInicioFecha = trim((string) ($horaMeta['hora_inicio'] ?? ''));
                                $horaFinFecha = trim((string) ($horaMeta['hora_fin'] ?? ''));
                                $duracionFecha = $horaMeta['duracion_horas'] ?? null;

                                $textoHorario = '';
                                if ($horaInicioFecha !== '' && $horaFinFecha !== '') {
                                    $textoHorario = "{$horaInicioFecha}–{$horaFinFecha}";
                                } elseif ($horaInicioFecha !== '') {
                                    $textoHorario = $horaInicioFecha;
                                } elseif ($horaFinFecha !== '') {
                                    $textoHorario = $horaFinFecha;
                                }

                                if ($textoHorario !== '' && $duracionFecha !== null) {
                                    $duracionFormateada = rtrim(rtrim(number_format((float) $duracionFecha, 2, '.', ''), '0'), '.');
                                    $textoHorario .= " ({$duracionFormateada}h)";
                                }
                            @endphp
                            <th class="w-px whitespace-nowrap border-b border-r border-slate-200/80 bg-slate-50/70 px-1.5 py-3 text-center align-bottom">
                                <div class="mx-auto flex h-[88px] items-end justify-center pb-0.5">
                                    <span class="eval-nombre-vertical whitespace-nowrap text-xs font-semibold leading-none text-slate-600 tabular-nums">
                                        {{ \Carbon\Carbon::parse($fecha)->format('d/m/Y') }}
                                    </span>
                                </div>
                                @if ($textoHorario !== '')
                                    <div
                                        title="{{ $textoHorario }}"
                                        class="mt-1.5 rounded bg-slate-100 px-1 py-0.5 text-[10px] font-medium leading-tight text-slate-500 tabular-nums"
                                    >
                                        {{ $textoHorario }}
                                    </div>
                                @endif
                            </th>
                        @endforeach

                        <!-- ESPACIADOR FLEXIBLE (AGRUPA FECHAS A LA IZQUIERDA CUANDO SON POCAS) -->
                        <th class="border-b border-slate-200/80 bg-slate-50/70 p-0"></th>

                        <!-- NOTA FINAL (FIJA DERECHA) -->
                        <th class="sticky right-0 z-30 w-px min-w-[92px] whitespace-nowrap border-b border-l border-slate-200 bg-slate-50 px-3 py-3 text-center align-bottom text-xs font-semibold text-slate-800 shadow-[-4px_0_8px_-4px_rgba(15,23,42,0.12)]">
                            Nota Final
                        </th>
                    </tr>
                </thead>

                <tbody class="text-sm">
                    @forelse ($estudiantesHistorial as $estudiante)
                        @php
                            $nombreEst = (string) $estudiante['nombre'];
                            $palabrasNombre = preg_split('/\s+/u', trim($nombreEst), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                            if (count($palabrasNombre) >= 2) {
                                $iniciales = mb_strtoupper(mb_substr($palabrasNombre[0], 0, 1) . mb_substr($palabrasNombre[1], 0, 1));
                            } elseif (count($palabrasNombre) === 1) {
                                $iniciales = mb_strtoupper(mb_substr($palabrasNombre[0], 0, 2));
                            } else {
                                $iniciales = 'ES';
                            }

                            $notaFinal = $estudiante['nota_final'];
                            $claseNotaFinal = $notaFinal === null
                                ? 'bg-amber-50 text-slate-500'
                                : ((float) $notaFinal >= 3.0
                                    ? 'bg-emerald-100/80 text-emerald-700'
                                    : 'bg-rose-100/80 text-rose-700');
                        @endphp

                        <tr class="group/row transition-colors hover:bg-slate-50/60">
                            <!-- NOMBRE DE ESTUDIANTE (FIJO IZQUIERDA, AJUSTADO AL CONTENIDO) -->
                            <td class="sticky left-0 z-20 w-px whitespace-nowrap border-b border-r border-slate-200 bg-white px-4 py-2.5 shadow-[4px_0_8px_-4px_rgba(15,23,42,0.12)] group-hover/row:bg-slate-50">
                                <div class="flex items-center gap-2.5">
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-slate-100 text-[11px] font-semibold text-slate-600">
                                        {{ $iniciales }}
                                    </span>
                                    <span
                                        title="{{ $nombreEst }}"
                                        class="max-w-[260px] truncate text-sm font-medium text-slate-800"
                                    >
                                        {{ $nombreEst }}
                                    </span>
                                </div>
                            </td>

                            <!-- REGISTROS DE ASISTENCIA POR FECHA (AJUSTADOS AL CONTENIDO) -->
                            @foreach ($fechasOrdenadas as $fecha)
                                @php
                                    $registro = $estudiante['asistencias'][$fecha] ?? null;
                                    $estado = $registro['estado'] ?? null;
                                    $observacion = trim((string) ($registro['observacion'] ?? ''));

                                    $letra = match ($estado) {
                                        'presente' => 'P',
                                        'ausente' => 'A',
                                        'excusa' => 'E',
                                        'tarde' => 'T',
                                        default => '—',
                                    };

                                    $clase = match ($estado) {
                                        'presente' => 'bg-emerald-50 text-emerald-700 font-bold',
                                        'ausente' => 'bg-rose-50 text-rose-700 font-bold',
                                        'tarde' => 'bg-amber-50 text-amber-700 font-bold',
                                        'excusa' => 'bg-indigo-50 text-indigo-700 font-bold',
                                        default => 'text-slate-300 font-normal',
                                    };
                                @endphp

                                <td class="w-px whitespace-nowrap border-b border-r border-slate-100 px-1.5 py-2 text-center align-middle">
                                    <div
                                        title="{{ $observacion }}"
                                        class="relative mx-auto flex h-8 w-8 items-center justify-center rounded-lg text-xs {{ $clase }}"
                                    >
                                        {{ $letra }}

                                        @if ($observacion !== '')
                                            <span class="absolute right-0.5 top-0.5 h-1.5 w-1.5 rounded-full bg-blue-500"></span>
                                        @endif
                                    </div>
                                </td>
                            @endforeach

                            <!-- ESPACIADOR FLEXIBLE -->
                            <td class="border-b border-slate-100 p-0"></td>

                            <!-- NOTA FINAL (FIJA DERECHA) -->
                            <td class="sticky right-0 z-20 w-px whitespace-nowrap border-b border-l border-slate-200 bg-white px-3 py-2 text-center align-middle shadow-[-4px_0_8px_-4px_rgba(15,23,42,0.12)] group-hover/row:bg-slate-50">
                                <span class="inline-flex min-w-[2.75rem] items-center justify-center rounded-full px-2.5 py-0.5 text-xs font-semibold tabular-nums {{ $claseNotaFinal }}">
                                    @if ($notaFinal !== null)
                                        {{ number_format((float) $notaFinal, 2, ',', '.') }}
                                    @else
                                        —
                                    @endif
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td
                                colspan="{{ $totalSesiones + 3 }}"
                                class="border-b border-slate-100 px-5 py-10 text-center text-sm text-slate-400"
                            >
                                No hay estudiantes inscritos en este grupo.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- PIE DE LA TARJETA -->
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/50 px-4 py-2.5 text-xs text-slate-500">
            <span>
                {{ $totalEstudiantes }} {{ $totalEstudiantes === 1 ? 'estudiante' : 'estudiantes' }}
                · {{ $totalSesiones }} {{ $totalSesiones === 1 ? 'sesión registrada' : 'sesiones registradas' }}
            </span>

            @if ($totalSesiones === 0)
                <span class="text-slate-400">Aún no se han registrado asistencias en este grupo.</span>
            @endif
        </div>
    </div>
    @endif

</div>
