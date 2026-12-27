@php
    $grupoDisponible = $grupo !== null;
    $diaActual = $grupoDisponible ? trim((string) ($grupo->dia_clase ?? '')) : '';

    try {
        $fechaCarbon = \Carbon\Carbon::parse($fecha !== '' ? $fecha : today()->toDateString());
    } catch (\Throwable) {
        $fechaCarbon = today();
    }

    $diasCompletos = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
    $diasCortos = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
    $mesesCortos = [1 => 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];

    $fechaCompletaTexto = $diasCompletos[$fechaCarbon->dayOfWeek]
        . ', ' . $fechaCarbon->format('d')
        . ' ' . $mesesCortos[$fechaCarbon->month]
        . ' ' . $fechaCarbon->format('Y');

    $fechaCortaTexto = $diasCortos[$fechaCarbon->dayOfWeek]
        . ', ' . $fechaCarbon->format('d')
        . ' ' . $mesesCortos[$fechaCarbon->month]
        . ' ' . $fechaCarbon->format('Y');

    $etiquetaFecha = $fechaCarbon->isToday()
        ? 'Hoy'
        : 'Sesión del ' . $fechaCarbon->format('d/m/Y');

    $paletasAvatar = [
        'bg-blue-50 text-blue-600 ring-blue-100',
        'bg-sky-50 text-sky-600 ring-sky-100',
        'bg-rose-50 text-rose-600 ring-rose-100',
        'bg-indigo-50 text-indigo-600 ring-indigo-100',
        'bg-violet-50 text-violet-600 ring-violet-100',
        'bg-amber-50 text-amber-600 ring-amber-100',
    ];

    $etiquetasEstado = [
        'presente' => 'Presente',
        'tarde' => 'Tarde',
        'excusa' => 'Excusa',
        'ausente' => 'Ausente',
    ];
@endphp

<div class="mx-auto w-full min-w-0 max-w-7xl space-y-5">

    @include('components.docente.partials.filtro-periodo')

    @include('components.docente.partials.banner-solo-lectura')

    @error('periodo')
        <div role="alert" class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-700">
            {{ $message }}
        </div>
    @enderror

    @if (! $grupoDisponible)
        <div class="grid grid-cols-1 gap-4 rounded-2xl border border-slate-200/80 bg-white px-5 py-3.5 shadow-sm lg:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] lg:items-center">
            <div>
                <h1 class="text-base font-bold tracking-tight text-slate-900 sm:text-lg">Tomar asistencia</h1>
                <p class="mt-0.5 text-xs text-slate-500">Sin grupos creados en este ciclo</p>
            </div>
            <div class="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-slate-100/80 p-1">
                <a href="{{ route('docente.notas') }}" class="rounded-lg px-3.5 py-1.5 text-xs font-semibold text-slate-600 transition hover:text-slate-900">Notas</a>
                <a href="{{ route('docente.asistencia') }}" class="rounded-lg bg-white px-3.5 py-1.5 text-xs font-semibold text-blue-600 shadow-sm">Asistencia</a>
                <a href="{{ route('docente.asistencia.historial') }}" class="rounded-lg px-3.5 py-1.5 text-xs font-semibold text-slate-600 transition hover:text-slate-900">Historial</a>
            </div>
            <div class="hidden lg:block"></div>
        </div>

        <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center shadow-sm">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-blue-50 text-blue-600">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 7.5l2 2 3.5-3.5M13 8h7M4.5 15.5l2 2 3.5-3.5M13 16h7" />
                </svg>
            </div>
            <h2 class="mt-4 text-base font-semibold text-slate-900">
                Aún no tienes grupos en este ciclo
            </h2>
            <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">
                Para tomar asistencia{{ $periodoSeleccionadoEtiqueta !== '' ? ' en ' . $periodoSeleccionadoEtiqueta : '' }}, primero crea tus grupos o importa la estructura desde un período anterior.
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

    <div
        wire:key="grupo-asistencia-root-{{ $grupo->id }}"
        x-data="{
            asistencias: @js($asistencias),
            asistenciasOriginales: @js($asistencias),
            horaInicio: @js($horaInicioClase),
            horaFin: @js($horaFinClase),
            horaInicioOriginal: @js($horaInicioClase),
            horaFinOriginal: @js($horaFinClase),
            soloLectura: @js($periodoSoloLectura),
            estudiantesMeta: @js($grupo->estudiantes->map(fn ($e) => ['id' => $e->id, 'nombre' => $e->user->name])->values()),
            busqueda: '',
            guardado: false,
            temporizadorGuardado: null,
            modalAbierto: false,
            estudianteModal: null,
            observacionTemporal: '',

            get totalEstudiantes() {
                return this.estudiantesMeta.length;
            },

            get cantidadEstudiantesVisibles() {
                return this.estudiantesMeta.filter(e => this.estudianteVisible(e.nombre)).length;
            },

            get totalPresentes() {
                return this.estudiantesMeta.filter(e => this.estadoDe(e.id) === 'presente').length;
            },

            get totalTarde() {
                return this.estudiantesMeta.filter(e => this.estadoDe(e.id) === 'tarde').length;
            },

            get totalExcusa() {
                return this.estudiantesMeta.filter(e => this.estadoDe(e.id) === 'excusa').length;
            },

            get totalAusentes() {
                return this.estudiantesMeta.filter(e => this.estadoDe(e.id) === 'ausente').length;
            },

            get totalNovedades() {
                return this.totalTarde + this.totalExcusa;
            },

            get porcentajeAsistencia() {
                if (this.totalEstudiantes === 0) {
                    return 0;
                }
                return Number(((this.totalPresentes / this.totalEstudiantes) * 100).toFixed(1));
            },

            get duracionClaseTexto() {
                if (!this.horaInicio || !this.horaFin) {
                    return '';
                }
                const matchInicio = String(this.horaInicio).match(/^(\d{2}):(\d{2})$/);
                const matchFin = String(this.horaFin).match(/^(\d{2}):(\d{2})$/);
                if (!matchInicio || !matchFin) {
                    return '';
                }
                const minInicio = Number(matchInicio[1]) * 60 + Number(matchInicio[2]);
                const minFin = Number(matchFin[1]) * 60 + Number(matchFin[2]);
                if (minFin <= minInicio) {
                    return '';
                }
                const diff = minFin - minInicio;
                const horas = Math.floor(diff / 60);
                const mins = diff % 60;
                if (horas > 0 && mins > 0) {
                    return `${horas}h ${mins}m`;
                }
                if (horas > 0) {
                    return `${horas}h`;
                }
                return `${mins}m`;
            },

            get tieneCambiosSinGuardar() {
                const horasCambiaron = String(this.horaInicio ?? '') !== String(this.horaInicioOriginal ?? '')
                    || String(this.horaFin ?? '') !== String(this.horaFinOriginal ?? '');

                if (horasCambiaron) {
                    return true;
                }

                return this.estudiantesMeta.some(e => {
                    const actual = this.asistencias[e.id] ?? { estado: 'presente', observacion: '' };
                    const orig = this.asistenciasOriginales[e.id] ?? { estado: 'presente', observacion: '' };
                    return (actual.estado ?? 'presente') !== (orig.estado ?? 'presente')
                        || String(actual.observacion ?? '').trim() !== String(orig.observacion ?? '').trim();
                });
            },

            get tieneNotaEnModal() {
                if (!this.estudianteModal) {
                    return false;
                }
                return this.observacionDe(this.estudianteModal.id) !== '';
            },

            get estadoModalActual() {
                if (!this.estudianteModal) {
                    return 'presente';
                }
                return this.estadoDe(this.estudianteModal.id);
            },

            estadoDe(estudianteId) {
                return this.asistencias[estudianteId]?.estado ?? 'presente';
            },

            observacionDe(estudianteId) {
                return String(this.asistencias[estudianteId]?.observacion ?? '').trim();
            },

            estudianteVisible(nombre) {
                const q = this.busqueda.trim().toLowerCase();
                if (q === '') {
                    return true;
                }
                return String(nombre || '').toLowerCase().includes(q);
            },

            cambiarEstado(estudianteId, estado) {
                if (this.soloLectura) {
                    return;
                }
                if (!this.asistencias[estudianteId]) {
                    this.asistencias[estudianteId] = {
                        estado: 'presente',
                        observacion: '',
                    };
                }
                this.asistencias[estudianteId].estado = estado;
                this.guardado = false;
            },

            todosPresentes() {
                if (this.soloLectura) {
                    return;
                }
                this.estudiantesMeta.forEach(e => {
                    const obsActual = this.asistencias[e.id]?.observacion ?? '';
                    this.asistencias[e.id] = {
                        estado: 'presente',
                        observacion: obsActual,
                    };
                });
                this.guardado = false;
            },

            abrirObservacion(estudianteId, nombre) {
                this.estudianteModal = {
                    id: estudianteId,
                    nombre: nombre,
                };
                this.observacionTemporal = String(this.asistencias[estudianteId]?.observacion ?? '');
                this.modalAbierto = true;
                if (!this.soloLectura) {
                    this.$nextTick(() => this.$refs.textareaObservacion?.focus());
                }
            },

            cerrarModal() {
                this.modalAbierto = false;
                this.estudianteModal = null;
                this.observacionTemporal = '';
            },

            guardarObservacion() {
                if (this.soloLectura || !this.estudianteModal) {
                    return;
                }
                const estudianteId = this.estudianteModal.id;
                if (!this.asistencias[estudianteId]) {
                    this.asistencias[estudianteId] = {
                        estado: 'presente',
                        observacion: '',
                    };
                }
                this.asistencias[estudianteId].observacion = this.observacionTemporal.trim();
                this.guardado = false;
                this.cerrarModal();
            },

            eliminarObservacion() {
                if (this.soloLectura || !this.estudianteModal) {
                    return;
                }
                const estudianteId = this.estudianteModal.id;
                if (!this.asistencias[estudianteId]) {
                    this.asistencias[estudianteId] = {
                        estado: 'presente',
                        observacion: '',
                    };
                }
                this.asistencias[estudianteId].observacion = '';
                this.guardado = false;
                this.cerrarModal();
            },

            clasePildoraNota(estado) {
                return {
                    'tarde': 'border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100/80',
                    'excusa': 'border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100/80',
                    'ausente': 'border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100/80',
                    'presente': 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100/80',
                }[estado] ?? 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100';
            },

            claseBadgeEstadoModal(estado) {
                return {
                    'presente': 'border-emerald-200 bg-emerald-50 text-emerald-700',
                    'tarde': 'border-amber-200 bg-amber-50 text-amber-800',
                    'excusa': 'border-indigo-200 bg-indigo-50 text-indigo-700',
                    'ausente': 'border-rose-200 bg-rose-50 text-rose-700',
                }[estado] ?? 'border-slate-200 bg-slate-100 text-slate-700';
            },

            etiquetaEstadoTexto(estado) {
                return {
                    'presente': 'Presente',
                    'tarde': 'Tarde',
                    'excusa': 'Excusa',
                    'ausente': 'Ausente',
                }[estado] ?? 'Presente';
            },

            async guardarAsistencias() {
                if (this.soloLectura || Object.keys(this.asistencias).length === 0) {
                    return;
                }

                await $wire.guardarAsistencias(this.asistencias, this.horaInicio ?? '', this.horaFin ?? '');

                this.asistenciasOriginales = JSON.parse(JSON.stringify(this.asistencias));
                this.horaInicioOriginal = this.horaInicio;
                this.horaFinOriginal = this.horaFin;
                this.guardado = true;

                if (this.temporizadorGuardado) {
                    clearTimeout(this.temporizadorGuardado);
                }

                this.temporizadorGuardado = setTimeout(() => {
                    this.guardado = false;
                }, 3000);
            }
        }"
        @asistencias-cargadas.window="
            asistencias = JSON.parse(JSON.stringify($event.detail.asistencias ?? {}));
            asistenciasOriginales = JSON.parse(JSON.stringify(asistencias));
            this.horaInicio = $event.detail.horaInicio ?? '';
            this.horaFin = $event.detail.horaFin ?? '';
            horaInicioOriginal = this.horaInicio;
            horaFinOriginal = this.horaFin;
            this.guardado = false;
        "
        class="space-y-5"
    >

        <!-- BARRA SUPERIOR INTEGRADA -->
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
                        id="selector-grupo-asistencia"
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
                                wire:key="opcion-grupo-asistencia-{{ $grupoOpcion->id }}"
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

                <span class="min-w-[5.25rem] rounded-lg bg-slate-800 px-3.5 py-1.5 text-center text-xs font-semibold text-white shadow-sm">
                    Asistencia
                </span>

                <a
                    href="/docente/grupo/{{ $grupo->id }}/asistencia/historial"
                    class="min-w-[5.25rem] rounded-lg px-3.5 py-1.5 text-center text-xs font-medium text-slate-600 transition hover:text-slate-900"
                >
                    Historial
                </a>
            </nav>

            <!-- DERECHA: INDICADOR DISCRETO + BOTÓN GUARDAR ASISTENCIA -->
            <div class="flex flex-wrap items-center gap-3 lg:justify-end lg:justify-self-end">
                <span
                    x-show="guardado"
                    x-cloak
                    x-transition
                    class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-600"
                >
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                    Asistencia guardada.
                </span>

                <button
                    type="button"
                    @click="guardarAsistencias()"
                    :disabled="soloLectura || totalEstudiantes === 0"
                    @disabled($periodoSoloLectura)
                    wire:loading.attr="disabled"
                    wire:target="guardarAsistencias"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-slate-800 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-slate-900 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                    <span wire:loading.remove wire:target="guardarAsistencias">
                        Guardar asistencia
                    </span>
                    <span wire:loading wire:target="guardarAsistencias">
                        Guardando...
                    </span>
                </button>
            </div>
        </div>

        <!-- ENCABEZADO DE SECCIÓN + HORAS DE LA SESIÓN -->
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                    Asistencia del Grupo
                </h1>
                <p class="mt-0.5 text-sm text-slate-500">
                    {{ $grupo->materia->nombre }} · {{ $fechaCompletaTexto }}
                </p>
            </div>

            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200/80 bg-white px-3.5 py-2 shadow-sm">
                    <div class="flex items-center gap-1.5 text-xs font-medium text-slate-500">
                        <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="12" cy="12" r="9" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2" />
                        </svg>
                        <span class="hidden sm:inline">Horario:</span>
                    </div>

                    <label class="flex items-center gap-1.5 text-xs text-slate-500">
                        <span>Hora inicio</span>
                        <input
                            type="time"
                            x-model="horaInicio"
                            @input="guardado = false"
                            aria-label="Hora inicio de la sesión"
                            @disabled($periodoSoloLectura)
                            class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-xs font-semibold text-slate-800 transition focus:border-blue-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-100 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                    </label>

                    <span class="text-slate-300" aria-hidden="true">–</span>

                    <label class="flex items-center gap-1.5 text-xs text-slate-500">
                        <span>Hora fin</span>
                        <input
                            type="time"
                            x-model="horaFin"
                            @input="guardado = false"
                            aria-label="Hora fin de la sesión"
                            @disabled($periodoSoloLectura)
                            class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-xs font-semibold text-slate-800 transition focus:border-blue-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-100 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                    </label>

                    <span
                        x-show="duracionClaseTexto !== ''"
                        x-cloak
                        x-text="duracionClaseTexto"
                        class="inline-flex items-center rounded-md bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700 tabular-nums"
                    ></span>
                </div>

                @error('horaInicio')
                    <p class="text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
                @error('horaFin')
                    <p class="text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <!-- 4 TARJETAS KPI -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">

            <!-- KPI 1: FECHA DE SESIÓN -->
            <div class="rounded-2xl border border-slate-200/80 bg-white px-5 py-4 shadow-sm">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-medium text-slate-500">
                        Fecha de sesión
                    </span>

                    <div class="relative inline-flex h-7 w-7 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" title="Elegir fecha">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <rect x="3.5" y="5" width="17" height="15.5" rx="2" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 3v4M16 3v4M3.5 10h17" />
                        </svg>
                        <input
                            x-ref="inputFecha"
                            type="date"
                            wire:model.live="fecha"
                            aria-label="Seleccionar fecha de sesión"
                            class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                        >
                    </div>
                </div>

                <div class="mt-1.5 flex items-center justify-between gap-2">
                    <button
                        type="button"
                        @click="$refs.inputFecha.showPicker ? $refs.inputFecha.showPicker() : $refs.inputFecha.click()"
                        class="truncate text-left text-lg font-bold tracking-tight text-slate-900 transition hover:text-blue-600 focus:outline-none sm:text-xl"
                        title="Haz clic para cambiar la fecha"
                    >
                        {{ $fechaCortaTexto }}
                    </button>

                    <div class="flex shrink-0 items-center gap-1">
                        <button
                            type="button"
                            wire:click="moverFecha(-1)"
                            wire:loading.attr="disabled"
                            wire:target="fecha,moverFecha,cargarAsistencias"
                            aria-label="Día anterior"
                            title="Día anterior"
                            class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 disabled:opacity-40"
                        >
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                            </svg>
                        </button>

                        <button
                            type="button"
                            wire:click="moverFecha(1)"
                            wire:loading.attr="disabled"
                            wire:target="fecha,moverFecha,cargarAsistencias"
                            aria-label="Día siguiente"
                            title="Día siguiente"
                            class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 disabled:opacity-40"
                        >
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="mt-2 flex items-center justify-between gap-2">
                    <span class="text-xs text-slate-400">
                        {{ $etiquetaFecha }}
                    </span>
                    <span
                        wire:loading
                        wire:target="fecha,moverFecha,cargarAsistencias"
                        class="text-[11px] font-medium text-blue-600"
                    >
                        Cargando...
                    </span>
                </div>

                @error('fecha')
                    <p class="mt-1.5 text-xs font-medium text-rose-600">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            <!-- KPI 2: PRESENTES -->
            <div class="rounded-2xl border border-slate-200/80 bg-white px-5 py-4 shadow-sm">
                <span class="text-xs font-medium text-slate-500">
                    Presentes
                </span>

                <div class="mt-1.5 flex items-baseline gap-1 text-2xl font-bold tracking-tight tabular-nums">
                    <span class="text-emerald-600" x-text="totalPresentes"></span>
                    <span class="text-base font-medium text-slate-400">/ <span x-text="totalEstudiantes"></span></span>
                </div>

                <div class="mt-2">
                    <span
                        class="inline-flex items-center rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 tabular-nums"
                        x-text="porcentajeAsistencia + '% asistencia'"
                    ></span>
                </div>
            </div>

            <!-- KPI 3: NOVEDADES -->
            <div class="rounded-2xl border border-slate-200/80 bg-white px-5 py-4 shadow-sm">
                <span class="text-xs font-medium text-slate-500">
                    Novedades
                </span>

                <div class="mt-1.5 text-2xl font-bold tracking-tight text-slate-900 tabular-nums" x-text="totalNovedades"></div>

                <div class="mt-2 text-xs">
                    <template x-if="totalNovedades === 0">
                        <span class="text-slate-400">Sin novedades</span>
                    </template>

                    <template x-if="totalNovedades > 0">
                        <div class="flex flex-wrap items-center gap-1.5 font-medium">
                            <span x-show="totalTarde > 0" class="text-amber-600" x-text="totalTarde + ' Tarde'"></span>
                            <span x-show="totalTarde > 0 && totalExcusa > 0" class="text-slate-300">·</span>
                            <span x-show="totalExcusa > 0" class="text-indigo-600" x-text="totalExcusa + ' Excusa'"></span>
                        </div>
                    </template>
                </div>
            </div>

            <!-- KPI 4: AUSENTES -->
            <div class="rounded-2xl border border-slate-200/80 bg-white px-5 py-4 shadow-sm">
                <span class="text-xs font-medium text-slate-500">
                    Ausentes
                </span>

                <div
                    class="mt-1.5 text-2xl font-bold tracking-tight tabular-nums"
                    :class="totalAusentes > 0 ? 'text-rose-600' : 'text-slate-900'"
                    x-text="totalAusentes"
                ></div>

                <div class="mt-2 text-xs">
                    <span
                        x-show="totalAusentes === 0"
                        class="text-slate-400"
                    >
                        Sin inasistencias
                    </span>
                    <span
                        x-show="totalAusentes > 0"
                        x-cloak
                        class="font-medium text-rose-600"
                        x-text="totalAusentes === 1 ? '1 inasistencia' : totalAusentes + ' inasistencias'"
                    ></span>
                </div>
            </div>
        </div>

        <!-- TARJETA DE ESTUDIANTES -->
        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">

            <!-- CABECERA DE TARJETA -->
            <div class="flex flex-col gap-3 rounded-t-2xl border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="flex items-center gap-2">
                        <h2 class="text-sm font-semibold text-slate-900">
                            Estudiantes
                        </h2>
                        <span
                            x-text="cantidadEstudiantesVisibles"
                            class="inline-flex h-5 min-w-[1.25rem] items-center justify-center rounded-md bg-slate-100 px-1.5 text-xs font-semibold text-slate-600 tabular-nums"
                        ></span>
                    </div>

                    <div class="relative w-full sm:w-64">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <circle cx="11" cy="11" r="7" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20 20l-3.5-3.5" />
                        </svg>

                        <input
                            type="text"
                            x-model="busqueda"
                            placeholder="Buscar estudiante..."
                            aria-label="Buscar estudiante"
                            class="w-full rounded-xl border border-slate-200 bg-white py-1.5 pl-9 pr-8 text-sm text-slate-700 placeholder-slate-400 transition focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-100"
                        >

                        <button
                            type="button"
                            x-show="busqueda.trim() !== ''"
                            x-cloak
                            @click="busqueda = ''"
                            aria-label="Limpiar búsqueda"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                        >
                            ×
                        </button>
                    </div>
                </div>

                <button
                    type="button"
                    @click="todosPresentes()"
                    :disabled="soloLectura || totalEstudiantes === 0"
                    @disabled($periodoSoloLectura)
                    class="inline-flex w-fit items-center gap-1.5 rounded-xl border border-emerald-200/80 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-100/80 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                    Marcar todos presentes
                </button>
            </div>

            <!-- FILAS DE ESTUDIANTES -->
            <div class="divide-y divide-slate-100">
                @forelse ($grupo->estudiantes as $estudiante)
                    @php
                        $nombreEst = (string) $estudiante->user->name;
                        $palabrasNombre = preg_split('/\s+/u', trim($nombreEst), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                        if (count($palabrasNombre) >= 2) {
                            $iniciales = mb_strtoupper(mb_substr($palabrasNombre[0], 0, 1) . mb_substr($palabrasNombre[1], 0, 1));
                        } elseif (count($palabrasNombre) === 1) {
                            $iniciales = mb_strtoupper(mb_substr($palabrasNombre[0], 0, 2));
                        } else {
                            $iniciales = 'ES';
                        }
                        $paletaAvatar = $paletasAvatar[$loop->index % count($paletasAvatar)];

                        $sesionesRecientes = $ultimasAsistencias[$estudiante->id] ?? [];
                        $faltantes = max(0, 5 - count($sesionesRecientes));
                        $puntosHistorial = array_merge(array_fill(0, $faltantes, null), array_slice($sesionesRecientes, -5));
                    @endphp

                    <div
                        wire:key="fila-asistencia-est-{{ $estudiante->id }}"
                        x-show="estudianteVisible(@js($nombreEst))"
                        class="flex flex-col gap-3 px-5 py-3.5 transition-colors hover:bg-slate-50/70 md:grid md:grid-cols-[minmax(0,1fr)_auto_auto_11.5rem] md:items-center md:gap-6"
                    >
                        <!-- AVATAR + NOMBRE -->
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold ring-1 {{ $paletaAvatar }}">
                                {{ $iniciales }}
                            </span>
                            <span
                                title="{{ $nombreEst }}"
                                class="truncate text-sm font-medium text-slate-800"
                            >
                                {{ $nombreEst }}
                            </span>
                        </div>

                        <!-- MINI HISTORIAL DE 5 PUNTOS -->
                        <div class="flex items-center gap-1.5 md:justify-center" aria-label="Últimas 5 sesiones de {{ $nombreEst }}">
                            @foreach ($puntosHistorial as $punto)
                                @if ($punto === null)
                                    <span
                                        title="Sin registro"
                                        class="h-2 w-2 rounded-full bg-slate-200"
                                    ></span>
                                @else
                                    @php
                                        $colorPunto = match ($punto['estado']) {
                                            'presente' => 'bg-emerald-500',
                                            'tarde' => 'bg-amber-500',
                                            'excusa' => 'bg-indigo-500',
                                            'ausente' => 'bg-rose-500',
                                            default => 'bg-slate-300',
                                        };
                                        $fechaPuntoTexto = \Carbon\Carbon::parse($punto['fecha'])->format('d/m/Y');
                                        $estadoPuntoTexto = $etiquetasEstado[$punto['estado']] ?? $punto['estado'];
                                    @endphp
                                    <span
                                        title="{{ $fechaPuntoTexto }} · {{ $estadoPuntoTexto }}"
                                        class="h-2 w-2 rounded-full {{ $colorPunto }}"
                                    ></span>
                                @endif
                            @endforeach
                        </div>

                        <!-- SELECTOR RÁPIDO P / T / E / A -->
                        <div class="flex items-center gap-1.5" role="group" aria-label="Estado de {{ $nombreEst }}">
                            <button
                                type="button"
                                title="Presente"
                                aria-label="Presente"
                                @disabled($periodoSoloLectura)
                                @click="cambiarEstado({{ $estudiante->id }}, 'presente')"
                                :aria-pressed="estadoDe({{ $estudiante->id }}) === 'presente'"
                                :class="estadoDe({{ $estudiante->id }}) === 'presente'
                                    ? 'bg-emerald-600 text-white shadow-sm'
                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200/70'"
                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-bold transition focus:outline-none focus:ring-2 focus:ring-emerald-200 disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                P
                            </button>

                            <button
                                type="button"
                                title="Tarde"
                                aria-label="Tarde"
                                @disabled($periodoSoloLectura)
                                @click="cambiarEstado({{ $estudiante->id }}, 'tarde')"
                                :aria-pressed="estadoDe({{ $estudiante->id }}) === 'tarde'"
                                :class="estadoDe({{ $estudiante->id }}) === 'tarde'
                                    ? 'bg-amber-500 text-white shadow-sm'
                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200/70'"
                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-bold transition focus:outline-none focus:ring-2 focus:ring-amber-200 disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                T
                            </button>

                            <button
                                type="button"
                                title="Excusa"
                                aria-label="Excusa"
                                @disabled($periodoSoloLectura)
                                @click="cambiarEstado({{ $estudiante->id }}, 'excusa')"
                                :aria-pressed="estadoDe({{ $estudiante->id }}) === 'excusa'"
                                :class="estadoDe({{ $estudiante->id }}) === 'excusa'
                                    ? 'bg-indigo-600 text-white shadow-sm'
                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200/70'"
                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-bold transition focus:outline-none focus:ring-2 focus:ring-indigo-200 disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                E
                            </button>

                            <button
                                type="button"
                                title="Ausente"
                                aria-label="Ausente"
                                @disabled($periodoSoloLectura)
                                @click="cambiarEstado({{ $estudiante->id }}, 'ausente')"
                                :aria-pressed="estadoDe({{ $estudiante->id }}) === 'ausente'"
                                :class="estadoDe({{ $estudiante->id }}) === 'ausente'
                                    ? 'bg-rose-600 text-white shadow-sm'
                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200/70'"
                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-bold transition focus:outline-none focus:ring-2 focus:ring-rose-200 disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                A
                            </button>
                        </div>

                        <!-- BOTÓN / PÍLDORA DE NOTA (ANCHO FIJO, VISIBLE SIEMPRE PARA TODOS LOS ESTUDIANTES) -->
                        <div class="flex w-full min-w-0 md:justify-end">
                            <button
                                type="button"
                                @disabled($periodoSoloLectura)
                                x-show="observacionDe({{ $estudiante->id }}) === ''"
                                @click="abrirObservacion({{ $estudiante->id }}, @js($nombreEst))"
                                class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-800 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                + Añadir nota
                            </button>

                            <div
                                x-show="observacionDe({{ $estudiante->id }}) !== ''"
                                x-cloak
                                class="group/nota relative flex max-w-full min-w-0 justify-end"
                            >
                                <button
                                    type="button"
                                    @click="abrirObservacion({{ $estudiante->id }}, @js($nombreEst))"
                                    :title="observacionDe({{ $estudiante->id }})"
                                    :class="clasePildoraNota(estadoDe({{ $estudiante->id }}))"
                                    class="inline-flex max-w-full items-center gap-1.5 overflow-hidden rounded-full border px-3 py-1 text-xs font-medium transition"
                                >
                                    <svg class="h-3 w-3 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 4.5l3 3L8 19l-4 1 1-4L16.5 4.5z" />
                                    </svg>
                                    <span class="min-w-0 flex-1 truncate text-left" x-text="observacionDe({{ $estudiante->id }})"></span>
                                </button>

                                <div
                                    role="tooltip"
                                    class="pointer-events-none invisible absolute bottom-full right-0 z-30 mb-2 w-64 max-w-[18rem] whitespace-pre-wrap break-words rounded-xl bg-slate-900 px-3 py-2 text-left text-xs leading-relaxed text-white opacity-0 shadow-lg transition duration-150 group-hover/nota:visible group-hover/nota:opacity-100"
                                    x-text="observacionDe({{ $estudiante->id }})"
                                ></div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="px-5 py-10 text-center text-sm text-slate-500">
                        No hay estudiantes inscritos en este grupo.
                    </div>
                @endforelse

                @if ($grupo->estudiantes->isNotEmpty())
                    <div
                        x-show="cantidadEstudiantesVisibles === 0"
                        x-cloak
                        class="px-5 py-8 text-center text-sm text-slate-500"
                    >
                        No se encontraron estudiantes que coincidan con la búsqueda.
                    </div>
                @endif
            </div>

            <!-- PIE DE LA TARJETA -->
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-b-2xl border-t border-slate-100 bg-slate-50/60 px-5 py-3 text-xs text-slate-500">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span x-text="totalEstudiantes === 1 ? '1 estudiante en total' : totalEstudiantes + ' estudiantes en total'"></span>
                    <span class="text-slate-300">·</span>
                    <span>Sesión {{ $fechaCortaTexto }}</span>
                </div>

                <div>
                    <span
                        x-show="guardado"
                        x-cloak
                        class="inline-flex items-center gap-1 font-medium text-emerald-600"
                    >
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                        Asistencia guardada
                    </span>

                    <span
                        x-show="!guardado && tieneCambiosSinGuardar"
                        x-cloak
                        class="inline-flex items-center gap-1.5 font-medium text-amber-600"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                        Cambios sin guardar
                    </span>

                    <span
                        x-show="!guardado && !tieneCambiosSinGuardar"
                        class="text-slate-400"
                    >
                        Sin cambios pendientes
                    </span>
                </div>
            </div>
        </div>

        <!-- MODAL DE NOTA / OBSERVACIÓN -->
        <div
            x-show="modalAbierto"
            x-cloak
            x-transition.opacity.duration.150ms
            @click.self="cerrarModal()"
            @keydown.escape.window="if (modalAbierto) cerrarModal()"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-[1px]"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-observacion-titulo"
        >
            <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <div>
                        <h3 id="modal-observacion-titulo" class="text-base font-semibold text-slate-900">
                            Nota de asistencia
                        </h3>
                        <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                            <span class="font-medium text-slate-700" x-text="estudianteModal?.nombre"></span>
                            <span
                                :class="claseBadgeEstadoModal(estadoModalActual)"
                                class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold"
                                x-text="etiquetaEstadoTexto(estadoModalActual)"
                            ></span>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="cerrarModal()"
                        aria-label="Cerrar modal"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="px-5 py-4">
                    <label for="textarea-observacion-asistencia" class="mb-1.5 block text-xs font-semibold text-slate-600">
                        Observación
                    </label>
                    <textarea
                        id="textarea-observacion-asistencia"
                        x-ref="textareaObservacion"
                        x-model="observacionTemporal"
                        @disabled($periodoSoloLectura)
                        rows="4"
                        maxlength="1000"
                        placeholder="Escribe aquí una nota o comentario sobre la asistencia del estudiante..."
                        class="w-full resize-y rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm text-slate-800 placeholder-slate-400 transition focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-100 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-500"
                    ></textarea>
                    <p class="mt-1.5 text-[11px] text-slate-400">
                        @if ($periodoSoloLectura)
                            Período cerrado · Modo solo lectura. Las observaciones históricas no admiten cambios.
                        @else
                            Recuerda pulsar «Guardar asistencia» arriba para conservar los cambios en la sesión.
                        @endif
                    </p>
                </div>

                <div class="flex items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/70 px-5 py-3.5">
                    <div>
                        <button
                            type="button"
                            x-show="tieneNotaEnModal"
                            x-cloak
                            @disabled($periodoSoloLectura)
                            @click="eliminarObservacion()"
                            class="inline-flex items-center gap-1 rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            Eliminar nota
                        </button>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="cerrarModal()"
                            class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50"
                        >
                            Cancelar
                        </button>

                        <button
                            type="button"
                            @disabled($periodoSoloLectura)
                            @click="guardarObservacion()"
                            class="rounded-xl bg-slate-800 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-slate-900 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            Guardar nota
                        </button>
                    </div>
                </div>
            </div>
        </div>

    </div>
    @endif

</div>
