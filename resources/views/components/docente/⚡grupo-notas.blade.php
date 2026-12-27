<div class="mx-auto w-full min-w-0 max-w-7xl space-y-4">

    @include('components.docente.partials.filtro-periodo')
    @include('components.docente.partials.banner-solo-lectura', [
        'detalle' => $periodoSoloLectura && $periodoPermiteNivelaciones
            ? 'Las evaluaciones regulares y porcentajes están bloqueados. Puedes registrar únicamente notas de nivelación independientes para estudiantes reprobados.'
            : null,
    ])

    @error('periodo')
        <div class="flex items-center gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            <svg class="h-4 w-4 shrink-0 text-rose-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="9" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01" />
            </svg>
            <span>{{ $message }}</span>
        </div>
    @enderror

    @if ($grupo === null)
        <div class="grid grid-cols-1 gap-4 rounded-2xl border border-slate-200/80 bg-white px-5 py-3.5 shadow-sm lg:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] lg:items-center">
            <div>
                <h1 class="text-base font-bold tracking-tight text-slate-900 sm:text-lg">Notas</h1>
                <p class="mt-0.5 text-xs text-slate-500">Sin grupos creados en este ciclo</p>
            </div>
            <div class="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-slate-100/80 p-1">
                <a href="{{ route('docente.notas') }}" class="rounded-lg bg-white px-3.5 py-1.5 text-xs font-semibold text-blue-600 shadow-sm">Notas</a>
                <a href="{{ route('docente.asistencia') }}" class="rounded-lg px-3.5 py-1.5 text-xs font-semibold text-slate-600 transition hover:text-slate-900">Asistencia</a>
                <a href="{{ route('docente.asistencia.historial') }}" class="rounded-lg px-3.5 py-1.5 text-xs font-semibold text-slate-600 transition hover:text-slate-900">Historial</a>
            </div>
            <div class="hidden lg:block"></div>
        </div>

        <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center shadow-sm">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-blue-50 text-blue-600">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 4.5l3 3L8 19l-4 1 1-4L16.5 4.5z" />
                </svg>
            </div>
            <h2 class="mt-4 text-base font-semibold text-slate-900">
                Aún no tienes grupos en este ciclo
            </h2>
            <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">
                Para gestionar la planilla de notas{{ $periodoSeleccionadoEtiqueta !== '' ? ' en ' . $periodoSeleccionadoEtiqueta : '' }}, primero crea tus grupos o importa la estructura desde un período anterior.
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
        wire:key="grupo-notas-root-{{ $grupo->id }}"
        x-data="{
            notas: @js($matrizNotas),
            notasOriginales: @js($matrizNotas),
            notasModificadas: {},
            soloLectura: @js($notasSoloLectura),
            notaMinima: @js($periodoNotaMinima),
            mensajeGuardado: false,
            evaluaciones: @js($grupo->evaluaciones->toArray()),
            estudiantesMeta: @js($grupo->estudiantes->map(fn ($e) => ['id' => $e->id, 'nombre' => $e->user->name])->values()),
            busqueda: '',
            filtroColumna: 'todas',
            ordenEstudiantes: null,
            primeraCarga: true,
            modalNuevaActividad: @js($errors->has('nuevaEvaluacionNombre') || $errors->has('nuevaEvaluacionPorcentaje')),

            get tieneCambiosSinGuardar() {
                return Object.keys(this.notasModificadas).length > 0;
            },

            get cantidadEstudiantesVisibles() {
                return this.estudiantesMeta.filter(e => this.estudianteVisible(e.nombre)).length;
            },

            get cantidadColumnasVisibles() {
                return this.evaluaciones.filter(ev => this.columnaVisible(ev.id)).length;
            },

            sincronizarDesdeServidor(nuevaMatriz, nuevasEvaluaciones) {
                this.evaluaciones = nuevasEvaluaciones;
                this.notasOriginales = JSON.parse(JSON.stringify(nuevaMatriz));

                const evalIdsVigentes = new Set(nuevasEvaluaciones.map(e => String(e.id)));
                const notasActualizadas = JSON.parse(JSON.stringify(nuevaMatriz));
                const modificadasFiltradas = {};

                for (const [estId, evalMap] of Object.entries(this.notasModificadas)) {
                    if (!notasActualizadas[estId]) {
                        continue;
                    }

                    for (const [evalId, val] of Object.entries(evalMap)) {
                        if (!evalIdsVigentes.has(String(evalId))) {
                            continue;
                        }

                        modificadasFiltradas[estId] ??= {};
                        modificadasFiltradas[estId][evalId] = val;
                        notasActualizadas[estId][evalId] = val === '' ? null : Number(val);
                    }
                }

                this.notas = notasActualizadas;
                this.notasModificadas = modificadasFiltradas;

                if (!this.primeraCarga) {
                    this.modalNuevaActividad = false;
                }
                this.primeraCarga = false;

                if (this.ordenEstudiantes) {
                    this.$nextTick(() => this.aplicarOrden());
                }
            },

            abrirModalNuevaActividad() {
                if (this.soloLectura) {
                    return;
                }
                this.modalNuevaActividad = true;
                this.$nextTick(() => this.$refs.inputNuevaActividadNombre?.focus());
            },

            estudianteVisible(nombre) {
                const q = this.busqueda.trim().toLowerCase();
                if (q === '') {
                    return true;
                }
                return String(nombre || '').toLowerCase().includes(q);
            },

            columnaVisible(evaluacionId) {
                if (this.filtroColumna === 'todas') {
                    return true;
                }
                const ev = this.evaluaciones.find(e => Number(e.id) === Number(evaluacionId));
                if (!ev) {
                    return true;
                }
                const tienePct = ev.porcentaje !== null && ev.porcentaje !== undefined && ev.porcentaje !== '';
                return this.filtroColumna === 'con_pct' ? tienePct : !tienePct;
            },

            alternarOrden() {
                this.ordenEstudiantes = this.ordenEstudiantes === 'asc' ? 'desc' : 'asc';
                this.aplicarOrden();
            },

            aplicarOrden() {
                const tbody = this.$refs.tbodyEstudiantes;
                if (!tbody || !this.ordenEstudiantes) {
                    return;
                }
                const filas = Array.from(tbody.querySelectorAll('tr[data-est-id]'));
                filas.sort((a, b) => {
                    const cmp = (a.dataset.nombre || '').localeCompare(b.dataset.nombre || '', 'es', { sensitivity: 'base' });
                    return this.ordenEstudiantes === 'asc' ? cmp : -cmp;
                });
                const filaVacia = tbody.querySelector('tr[data-empty-row]');
                filas.forEach(fila => tbody.insertBefore(fila, filaVacia));
            },

            calcularDefinitiva(estudianteId) {
                let total = 0;
                let ponderadas = 0;
                let pendientes = 0;

                this.evaluaciones.forEach(ev => {
                    if (ev.porcentaje === null || ev.porcentaje === undefined || ev.porcentaje === '') {
                        return;
                    }

                    let porcentaje = parseFloat(ev.porcentaje);

                    if (Number.isNaN(porcentaje) || porcentaje <= 0) {
                        return;
                    }

                    ponderadas++;

                    let valor = this.notas[estudianteId]?.[ev.id];

                    /*
                     * Una nota pendiente no cuenta como cero:
                     * se excluye del cálculo y se marca la definitiva.
                     */
                    if (valor === null || valor === undefined || valor === '') {
                        pendientes++;
                        return;
                    }

                    let nota = parseFloat(valor);

                    if (Number.isNaN(nota)) {
                        pendientes++;
                        return;
                    }

                    total += (nota * porcentaje) / 100;
                });

                if (ponderadas === 0 || pendientes > 0) {
                    return '—';
                }

                return total.toFixed(2);
            },

            claseDefinitiva(estudianteId) {
                const def = this.calcularDefinitiva(estudianteId);
                if (def === '—') {
                    return 'bg-amber-50 text-slate-500';
                }
                return parseFloat(def) >= this.notaMinima
                    ? 'bg-emerald-100/80 text-emerald-700'
                    : 'bg-rose-100/80 text-rose-700';
            },

            promedioColumna(evaluacionId) {
                let suma = 0;
                let conteo = 0;

                this.estudiantesMeta.forEach(est => {
                    if (!this.estudianteVisible(est.nombre)) {
                        return;
                    }
                    const valor = this.notas[est.id]?.[evaluacionId];
                    if (valor === null || valor === undefined || valor === '') {
                        return;
                    }
                    const numero = parseFloat(valor);
                    if (Number.isNaN(numero)) {
                        return;
                    }
                    suma += numero;
                    conteo++;
                });

                return conteo === 0 ? '—' : (suma / conteo).toFixed(1);
            },

            promedioDefinitiva() {
                let suma = 0;
                let conteo = 0;

                this.estudiantesMeta.forEach(est => {
                    if (!this.estudianteVisible(est.nombre)) {
                        return;
                    }
                    const def = this.calcularDefinitiva(est.id);
                    if (def === '—') {
                        return;
                    }
                    const numero = parseFloat(def);
                    if (Number.isNaN(numero)) {
                        return;
                    }
                    suma += numero;
                    conteo++;
                });

                return conteo === 0 ? '—' : (suma / conteo).toFixed(1);
            },

            marcarNotaModificada(estudianteId, evaluacionId, valor) {
                if (this.soloLectura) {
                    return;
                }
                this.notasModificadas[estudianteId] ??= {};
                this.notasModificadas[estudianteId][evaluacionId] = valor;
            },

            async guardarNotas() {
                if (this.soloLectura || Object.keys(this.notasModificadas).length === 0) {
                    return;
                }
                await $wire.solicitarGuardarNotas(this.notasModificadas);
            }
        }"
        @notas-guardadas.window="
            notasOriginales = JSON.parse(JSON.stringify(notas));
            notasModificadas = {};
            mensajeGuardado = true;
            setTimeout(() => mensajeGuardado = false, 4000);
        "
        @notas-reemplazo-cancelado.window="
            notas = JSON.parse(JSON.stringify(notasOriginales));
            notasModificadas = {};
        "
        @ponderaciones-actualizadas.window="
            evaluaciones = $event.detail.evaluaciones;
        "
        class="space-y-4"
    >

        <!-- BARRA SUPERIOR DE LA VISTA NOTAS -->
        <div class="grid grid-cols-1 gap-4 rounded-2xl border border-slate-200/80 bg-white px-5 py-3.5 shadow-sm lg:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] lg:items-center">

            <!-- IZQUIERDA: SELECTOR ELEGANTE DE MATERIA + SUBTÍTULO -->
            @php
                $diaActual = trim((string) ($grupo->dia_clase ?? ''));
            @endphp

            <div
                x-data="{ selectorAbierto: false }"
                @click.outside="selectorAbierto = false"
                @keydown.escape.window="selectorAbierto = false"
                class="relative min-w-0"
            >
                <div class="flex items-center gap-2">
                    <span class="sr-only">Materia:</span>

                    <button
                        id="selector-grupo-notas"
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
                                wire:key="opcion-grupo-{{ $grupoOpcion->id }}"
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

            <!-- CENTRO: PESTAÑAS DE SEGMENTO -->
            <nav aria-label="Secciones del grupo" class="inline-flex w-fit items-center rounded-xl bg-slate-100 p-1 lg:justify-self-center">
                <span class="min-w-[5.25rem] rounded-lg bg-slate-800 px-3.5 py-1.5 text-center text-xs font-semibold text-white shadow-sm">
                    Notas
                </span>

                <a
                    href="/docente/grupo/{{ $grupo->id }}/asistencia"
                    class="min-w-[5.25rem] rounded-lg px-3.5 py-1.5 text-center text-xs font-medium text-slate-600 transition hover:text-slate-900"
                >
                    Asistencia
                </a>

                <a
                    href="/docente/grupo/{{ $grupo->id }}/asistencia/historial"
                    class="min-w-[5.25rem] rounded-lg px-3.5 py-1.5 text-center text-xs font-medium text-slate-600 transition hover:text-slate-900"
                >
                    Historial
                </a>
            </nav>

            <!-- DERECHA: ESTADO DE GUARDADO + GUARDAR + NUEVA ACTIVIDAD -->
            <div class="flex flex-wrap items-center gap-2.5 lg:justify-end lg:justify-self-end">
                <div class="flex items-center gap-1.5 px-1 text-xs font-medium">
                    <template x-if="mensajeGuardado">
                        <span class="inline-flex items-center gap-1 font-semibold text-emerald-600">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                            </svg>
                            Calificaciones guardadas
                        </span>
                    </template>

                    <template x-if="!mensajeGuardado && !tieneCambiosSinGuardar">
                        <span class="inline-flex items-center gap-1 text-emerald-600">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                            </svg>
                            Guardado
                        </span>
                    </template>

                    <template x-if="!mensajeGuardado && tieneCambiosSinGuardar">
                        <span class="inline-flex items-center gap-1.5 text-amber-600">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                            Sin guardar
                        </span>
                    </template>
                </div>

                <button
                    type="button"
                    @click="guardarNotas()"
                    :disabled="soloLectura || !tieneCambiosSinGuardar"
                    @disabled($notasSoloLectura)
                    wire:loading.attr="disabled"
                    wire:target="solicitarGuardarNotas"
                    :class="!soloLectura && tieneCambiosSinGuardar
                        ? 'border-blue-600 bg-blue-600 text-white hover:bg-blue-700 shadow-sm cursor-pointer'
                        : 'border-slate-200 bg-white text-slate-400 cursor-not-allowed'"
                    class="inline-flex items-center gap-1.5 rounded-xl border px-3.5 py-2 text-xs font-semibold transition"
                >
                    <span wire:loading.remove wire:target="solicitarGuardarNotas">
                        Guardar
                    </span>
                    <span wire:loading wire:target="solicitarGuardarNotas">
                        Guardando...
                    </span>
                </button>

                <button
                    type="button"
                    @click="abrirModalNuevaActividad()"
                    @disabled($notasSoloLectura)
                    class="inline-flex items-center gap-1.5 rounded-xl bg-slate-800 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-slate-900 disabled:cursor-not-allowed disabled:bg-slate-300 disabled:text-slate-500 disabled:shadow-none"
                >
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" />
                    </svg>
                    Nueva actividad
                </button>
            </div>
        </div>

        <!-- BANNER DE ERRORES DE PORCENTAJE / ELIMINACIÓN -->
        @if ($errors->has('actualizarPorcentaje') || $errors->has('eliminarEvaluacion'))
            <div class="space-y-2">
                @error('actualizarPorcentaje')
                    <div class="flex items-center gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                        <svg class="h-4 w-4 shrink-0 text-rose-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <circle cx="12" cy="12" r="9" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01" />
                        </svg>
                        <span>{{ $message }}</span>
                    </div>
                @enderror

                @error('eliminarEvaluacion')
                    <div class="flex items-center gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                        <svg class="h-4 w-4 shrink-0 text-rose-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <circle cx="12" cy="12" r="9" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01" />
                        </svg>
                        <span>{{ $message }}</span>
                    </div>
                @enderror
            </div>
        @endif

        <!-- BARRA DE FILTROS Y RESUMEN DE PONDERACIÓN -->
        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">

            <!-- IZQUIERDA: BUSCADOR + SEGMENTO COLUMNAS -->
            <div class="flex flex-wrap items-center gap-2.5">
                <div class="relative w-full sm:w-60">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <circle cx="11" cy="11" r="7" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 20l-3.5-3.5" />
                    </svg>

                    <input
                        type="text"
                        x-model="busqueda"
                        placeholder="Buscar estudiante..."
                        aria-label="Buscar estudiante"
                        class="w-full rounded-xl border border-slate-200 bg-white !py-1.5 !pl-9 !pr-8 text-sm text-slate-700 placeholder-slate-400 shadow-sm transition focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-100"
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

                <div class="inline-flex items-center rounded-xl border border-slate-200 bg-white p-1 shadow-sm" role="group" aria-label="Filtrar columnas">
                    <button
                        type="button"
                        @click="filtroColumna = 'todas'"
                        :class="filtroColumna === 'todas' ? 'bg-slate-100 text-slate-900 font-semibold' : 'text-slate-500 hover:text-slate-800 font-medium'"
                        class="rounded-lg px-3 py-1 text-xs transition"
                    >
                        Todas
                    </button>

                    <button
                        type="button"
                        @click="filtroColumna = 'con_pct'"
                        :class="filtroColumna === 'con_pct' ? 'bg-slate-100 text-slate-900 font-semibold' : 'text-slate-500 hover:text-slate-800 font-medium'"
                        class="rounded-lg px-3 py-1 text-xs transition"
                    >
                        Con %
                    </button>

                    <button
                        type="button"
                        @click="filtroColumna = 'sin_pct'"
                        :class="filtroColumna === 'sin_pct' ? 'bg-slate-100 text-slate-900 font-semibold' : 'text-slate-500 hover:text-slate-800 font-medium'"
                        class="rounded-lg px-3 py-1 text-xs transition"
                    >
                        Sin %
                    </button>
                </div>
            </div>

            <!-- DERECHA: RESUMEN DE PONDERACIÓN + ENLACE CONFIGURAR -->
            <div class="inline-flex w-fit flex-wrap items-center divide-x divide-slate-200 rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-2 px-3.5 py-1.5 text-xs font-medium text-slate-700">
                    <span>{{ number_format((float) $resumenPonderacion['asignado'], 0) }} % asignado</span>
                    <span class="text-slate-300">·</span>
                    <span class="{{ $resumenPonderacion['disponible'] > 0 ? 'text-emerald-600' : 'text-slate-500' }}">
                        {{ number_format((float) $resumenPonderacion['disponible'], 0) }} % disponible
                    </span>
                </div>

                <a
                    href="{{ route('docente.configuracion') }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-medium text-slate-600 transition hover:text-slate-900"
                >
                    <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="3" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 01-2.83 2.83l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09a1.65 1.65 0 00-1-1.51 1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06a1.65 1.65 0 00.33-1.82 1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09a1.65 1.65 0 001.51-1 1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06a1.65 1.65 0 001.82.33h.01a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51h.01a1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06a1.65 1.65 0 00-.33 1.82v.01a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z" />
                    </svg>
                    Configurar ponderaciones
                </a>
            </div>
        </div>

        <!-- TARJETA DE HOJA DE CÁLCULO -->
        <div
            wire:key="tabla-notas-{{ $grupo->evaluaciones->pluck('id')->implode('-') }}"
            x-init="sincronizarDesdeServidor(@js($matrizNotas), @js($grupo->evaluaciones->toArray()))"
            class="w-full min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
        >
            <div class="w-full overflow-x-auto">
                <table class="w-full min-w-max border-separate border-spacing-0 text-left">
                    <thead>
                        <tr class="bg-slate-50/70">
                            <!-- COLUMNA FIJA IZQUIERDA: ESTUDIANTE -->
                            <th class="sticky left-0 z-30 w-px whitespace-nowrap border-b border-r border-slate-200 bg-slate-50 px-4 py-3 align-bottom shadow-[4px_0_8px_-4px_rgba(15,23,42,0.12)]">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-xs font-semibold text-slate-700">Estudiante</span>
                                        <button
                                            type="button"
                                            @click="alternarOrden()"
                                            title="Ordenar A–Z / Z–A"
                                            aria-label="Ordenar estudiantes A–Z o Z–A"
                                            :class="ordenEstudiantes ? 'text-blue-600 bg-blue-50' : 'text-slate-400 hover:text-slate-700 hover:bg-slate-200/60'"
                                            class="inline-flex h-5 w-5 items-center justify-center rounded text-xs transition"
                                        >
                                            ⇅
                                        </button>
                                    </div>

                                    <span
                                        x-text="cantidadEstudiantesVisibles"
                                        class="inline-flex h-5 min-w-[1.25rem] items-center justify-center rounded-md bg-slate-200/80 px-1.5 text-[11px] font-semibold text-slate-600 tabular-nums"
                                    ></span>
                                </div>
                            </th>

                            <!-- COLUMNAS DE EVALUACIÓN -->
                            @foreach ($grupo->evaluaciones as $eval)
                                @php
                                    $actualPct = $eval->porcentaje !== null ? (float) $eval->porcentaje : null;
                                    $maxEvalPct = (int) floor((float) $resumenPonderacion['disponible'] + ($actualPct ?? 0));
                                    $tieneNotasEval = in_array($eval->id, $evaluacionesConNotas, true);
                                @endphp

                                <th
                                    wire:key="col-eval-{{ $eval->id }}"
                                    x-show="columnaVisible({{ $eval->id }})"
                                    class="group relative w-px whitespace-nowrap border-b border-r border-slate-200/80 bg-slate-50/70 px-1.5 pb-2.5 pt-6 text-center align-bottom"
                                >
                                    <!-- BOTÓN ELIMINAR DISCRETO -->
                                    <button
                                        type="button"
                                        wire:click="solicitarEliminarEvaluacion({{ $eval->id }})"
                                        @disabled($notasSoloLectura)
                                        title="Eliminar {{ $eval->nombre }}"
                                        aria-label="Eliminar {{ $eval->nombre }}"
                                        class="absolute right-1 top-1 inline-flex h-4 w-4 items-center justify-center rounded-full text-xs leading-none text-slate-300 opacity-60 transition hover:bg-rose-50 hover:text-rose-600 group-hover:opacity-100 disabled:cursor-not-allowed disabled:opacity-30 disabled:hover:bg-transparent disabled:hover:text-slate-300"
                                    >
                                        ×
                                    </button>

                                    <!-- NOMBRE VERTICAL -->
                                    <div class="mx-auto flex h-[112px] items-center justify-center">
                                        <span
                                            title="{{ $eval->nombre }}"
                                            class="eval-nombre-vertical max-h-[108px] overflow-hidden text-ellipsis whitespace-nowrap text-xs font-semibold leading-none text-slate-800"
                                        >
                                            {{ $eval->nombre }}
                                        </span>
                                    </div>

                                    <!-- ESTADO EN ESPERA -->
                                    <div class="mt-1.5 flex h-5 items-center justify-center">
                                        @if (! $tieneNotasEval)
                                            <span class="inline-flex items-center whitespace-nowrap rounded-full border border-amber-200/80 bg-amber-50 px-1.5 py-0.5 text-[10px] font-medium leading-none text-amber-700">
                                                En espera
                                            </span>
                                        @endif
                                    </div>

                                    <!-- PÍLDORA HORIZONTAL DE PORCENTAJE -->
                                    <div class="mt-1 flex justify-center">
                                        <div
                                            class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 text-[11px] font-medium transition
                                                {{ $tieneNotasEval
                                                    ? 'border border-slate-200/70 bg-slate-100 text-slate-600 hover:bg-slate-200/70'
                                                    : 'border border-amber-200/80 bg-amber-50 text-amber-800 hover:bg-amber-100/80' }}"
                                        >
                                            <select
                                                wire:key="pct-select-{{ $eval->id }}-{{ $actualPct ?? 'null' }}-{{ $maxEvalPct }}"
                                                wire:change="actualizarPorcentaje({{ $eval->id }}, $event.target.value)"
                                                @disabled($notasSoloLectura)
                                                aria-label="Porcentaje de {{ $eval->nombre }}"
                                                class="select-pill appearance-none border-0 bg-transparent !py-0 text-center text-[11px] font-semibold leading-tight text-current focus:outline-none focus:ring-0 {{ $notasSoloLectura ? 'cursor-not-allowed opacity-70' : 'cursor-pointer' }}"
                                            >
                                                @if ($eval->tipo === 'personalizada' || $actualPct === null)
                                                    <option value="" class="bg-white text-slate-800" @selected($actualPct === null)>Sin %</option>
                                                @endif

                                                @for ($p = 0; $p <= $maxEvalPct; $p++)
                                                    <option value="{{ $p }}" class="bg-white text-slate-800" @selected($actualPct !== null && fmod($actualPct, 1.0) === 0.0 && (int) $actualPct === $p)>
                                                        {{ $p }}%
                                                    </option>
                                                @endfor

                                                @if ($actualPct !== null && fmod($actualPct, 1.0) !== 0.0)
                                                    <option value="{{ $actualPct }}" class="bg-white text-slate-800" selected>{{ $actualPct }}%</option>
                                                @endif
                                            </select>
                                        </div>
                                    </div>
                                </th>
                            @endforeach

                            <!-- COLUMNA BOTÓN + NUEVA ACTIVIDAD (absorbe espacio libre cuando hay pocas notas) -->
                            <th class="min-w-[42px] border-b border-slate-200/80 bg-slate-50/70 px-2 py-2.5 text-left align-bottom">
                                <button
                                    type="button"
                                    @click="abrirModalNuevaActividad()"
                                    @disabled($notasSoloLectura)
                                    title="Nueva actividad"
                                    aria-label="Nueva actividad"
                                    class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-200/70 hover:text-slate-700 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent disabled:hover:text-slate-400"
                                >
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" />
                                    </svg>
                                </button>
                            </th>

                            <!-- COLUMNA FIJA DERECHA: DEFINITIVA -->
                            <th class="sticky right-0 z-30 w-px min-w-[88px] whitespace-nowrap border-b border-l border-slate-200 bg-slate-50 px-3 py-3 text-center align-bottom text-xs font-semibold text-slate-800 shadow-[-4px_0_8px_-4px_rgba(15,23,42,0.12)]">
                                Definitiva
                            </th>
                        </tr>
                    </thead>

                    <tbody x-ref="tbodyEstudiantes">
                        @foreach ($grupo->estudiantes as $estudiante)
                            @php
                                $palabrasNombre = preg_split('/\s+/u', trim((string) $estudiante->user->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                                if (count($palabrasNombre) >= 2) {
                                    $iniciales = mb_strtoupper(mb_substr($palabrasNombre[0], 0, 1) . mb_substr($palabrasNombre[1], 0, 1));
                                } elseif (count($palabrasNombre) === 1) {
                                    $iniciales = mb_strtoupper(mb_substr($palabrasNombre[0], 0, 2));
                                } else {
                                    $iniciales = 'ES';
                                }
                            @endphp

                            <tr
                                wire:key="fila-est-{{ $estudiante->id }}"
                                data-est-id="{{ $estudiante->id }}"
                                data-nombre="{{ mb_strtolower($estudiante->user->name) }}"
                                x-show="estudianteVisible(@js($estudiante->user->name))"
                                class="group/row transition-colors hover:bg-slate-50/60"
                            >
                                <!-- ESTUDIANTE FIJO IZQUIERDA -->
                                <td class="sticky left-0 z-20 w-px whitespace-nowrap border-b border-r border-slate-200 bg-white px-4 py-2 shadow-[4px_0_8px_-4px_rgba(15,23,42,0.12)] group-hover/row:bg-slate-50">
                                    <div class="flex items-center gap-2.5">
                                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-slate-100 text-[11px] font-semibold text-slate-600">
                                            {{ $iniciales }}
                                        </span>
                                        <span
                                            title="{{ $estudiante->user->name }}"
                                            class="max-w-[260px] truncate text-sm font-medium text-slate-800"
                                        >
                                            {{ $estudiante->user->name }}
                                        </span>
                                    </div>
                                </td>

                                <!-- CELDAS DE CALIFICACIÓN -->
                                @foreach ($grupo->evaluaciones as $eval)
                                    @php
                                        $comentarioCelda = $comentariosNotas[$estudiante->id][$eval->id] ?? '';
                                    @endphp

                                    <td
                                        wire:key="celda-{{ $estudiante->id }}-{{ $eval->id }}"
                                        x-show="columnaVisible({{ $eval->id }})"
                                        title="{{ $comentarioCelda }}"
                                        class="w-px whitespace-nowrap border-b border-r border-slate-100 p-0 text-center align-middle"
                                    >
                                        <input
                                            type="number"
                                            step="0.1"
                                            min="0"
                                            max="5"
                                            placeholder="—"
                                            title="{{ $comentarioCelda }}"
                                            @disabled($notasSoloLectura)
                                            x-model.number="notas[{{ $estudiante->id }}][{{ $eval->id }}]"
                                            @input="marcarNotaModificada({{ $estudiante->id }}, {{ $eval->id }}, $event.target.value)"
                                            class="no-spinner h-11 w-full min-w-[56px] border-0 bg-transparent px-1.5 text-center text-sm font-medium text-slate-700 placeholder-slate-300 transition focus:bg-blue-50/70 focus:text-slate-900 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-blue-400 disabled:cursor-not-allowed disabled:bg-slate-50/50 disabled:text-slate-500"
                                        >
                                    </td>
                                @endforeach

                                <!-- CELDA BAJO + -->
                                <td class="border-b border-slate-100"></td>

                                <!-- DEFINITIVA FIJA DERECHA -->
                                <td class="sticky right-0 z-20 border-b border-l border-slate-200 bg-white px-3 py-2 text-center align-middle shadow-[-4px_0_8px_-4px_rgba(15,23,42,0.12)] group-hover/row:bg-slate-50">
                                    <span
                                        x-text="calcularDefinitiva({{ $estudiante->id }})"
                                        :class="claseDefinitiva({{ $estudiante->id }})"
                                        class="inline-flex min-w-[2.75rem] items-center justify-center rounded-full px-2.5 py-0.5 text-xs font-semibold tabular-nums"
                                    ></span>
                                </td>
                            </tr>
                        @endforeach

                        <tr data-empty-row x-show="cantidadEstudiantesVisibles === 0" x-cloak>
                            <td
                                colspan="{{ $grupo->evaluaciones->count() + 3 }}"
                                class="border-b border-slate-100 py-8 text-center text-sm text-slate-400"
                            >
                                No hay estudiantes para mostrar.
                            </td>
                        </tr>
                    </tbody>

                    <!-- FILA DE RESUMEN: PROMEDIO GRUPAL -->
                    <tfoot>
                        <tr class="bg-slate-50/70">
                            <td class="sticky left-0 z-20 w-px whitespace-nowrap border-r border-t border-slate-200 bg-slate-50 px-4 py-2.5 text-xs font-medium text-slate-500 shadow-[4px_0_8px_-4px_rgba(15,23,42,0.12)]">
                                Promedio grupal
                            </td>

                            @foreach ($grupo->evaluaciones as $eval)
                                <td
                                    x-show="columnaVisible({{ $eval->id }})"
                                    x-text="promedioColumna({{ $eval->id }})"
                                    class="w-px whitespace-nowrap border-r border-t border-slate-200/80 bg-slate-50/70 px-1.5 py-2.5 text-center text-xs font-medium text-slate-500 tabular-nums"
                                ></td>
                            @endforeach

                            <td class="border-t border-slate-200/80 bg-slate-50/70"></td>

                            <td
                                x-text="promedioDefinitiva()"
                                class="sticky right-0 z-20 border-l border-t border-slate-200 bg-slate-50 px-3 py-2.5 text-center text-xs font-semibold text-slate-700 tabular-nums shadow-[-4px_0_8px_-4px_rgba(15,23,42,0.12)]"
                            ></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- PIE DE LA TARJETA -->
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-white px-4 py-2.5 text-xs text-slate-500">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span>
                        Mostrando
                        <span class="font-medium text-slate-700" x-text="cantidadEstudiantesVisibles"></span>
                        <span x-text="cantidadEstudiantesVisibles === 1 ? 'estudiante' : 'estudiantes'"></span>
                    </span>
                    <span class="text-slate-300">·</span>
                    <span>
                        <span class="font-medium text-slate-700" x-text="cantidadColumnasVisibles"></span>
                        <span x-text="cantidadColumnasVisibles === 1 ? 'columna' : 'columnas'"></span>
                    </span>
                    <span class="text-slate-300">·</span>
                    <span x-show="mensajeGuardado" x-cloak class="font-medium text-emerald-600">Calificaciones guardadas</span>
                    <span x-show="!mensajeGuardado && !tieneCambiosSinGuardar">Todos los cambios guardados</span>
                    <span x-show="!mensajeGuardado && tieneCambiosSinGuardar" x-cloak class="font-medium text-amber-600">Cambios pendientes por guardar</span>
                </div>

                <button
                    type="button"
                    x-show="!soloLectura && tieneCambiosSinGuardar"
                    x-cloak
                    @click="guardarNotas()"
                    @disabled($notasSoloLectura)
                    wire:loading.attr="disabled"
                    wire:target="solicitarGuardarNotas"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3 py-1 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <span wire:loading.remove wire:target="solicitarGuardarNotas">Guardar cambios</span>
                    <span wire:loading wire:target="solicitarGuardarNotas">Guardando...</span>
                </button>
            </div>
        </div>

        <!-- MODAL NUEVA ACTIVIDAD -->
        <div
            x-show="modalNuevaActividad"
            x-cloak
            @keydown.escape.window="modalNuevaActividad = false"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-[1px]"
        >
            <div
                @click.outside="modalNuevaActividad = false"
                class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900">
                            Nueva actividad
                        </h3>
                        <p class="mt-1 text-xs leading-relaxed text-slate-500">
                            Talleres, tareas, quizzes y otras actividades. Puedes asignarles porcentaje o dejarlas sin ponderación.
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="modalNuevaActividad = false"
                        aria-label="Cerrar modal"
                        class="rounded-lg p-1 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit.prevent="agregarEvaluacion" class="mt-4 space-y-4">
                    <div>
                        <label for="input-nueva-actividad-nombre" class="block text-xs font-medium text-slate-700">
                            Nombre de la actividad
                        </label>
                        <input
                            id="input-nueva-actividad-nombre"
                            x-ref="inputNuevaActividadNombre"
                            type="text"
                            wire:model="nuevaEvaluacionNombre"
                            placeholder="Ej: Taller Factura"
                            required
                            @disabled($notasSoloLectura)
                            class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 placeholder-slate-400 focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-100 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500"
                        >
                        @error('nuevaEvaluacionNombre')
                            <p class="mt-1.5 text-xs font-medium text-rose-600">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    <div>
                        <label for="select-nueva-actividad-porcentaje" class="block text-xs font-medium text-slate-700">
                            Porcentaje (disponible: {{ number_format((float) $resumenPonderacion['disponible'], 0) }} %)
                        </label>
                        <select
                            id="select-nueva-actividad-porcentaje"
                            wire:model="nuevaEvaluacionPorcentaje"
                            @disabled($notasSoloLectura)
                            aria-label="Porcentaje nueva actividad"
                            class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-100 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500"
                        >
                            <option value="">Sin %</option>
                            @for ($p = 0; $p <= (int) floor($resumenPonderacion['disponible']); $p++)
                                <option value="{{ $p }}">{{ $p }} %</option>
                            @endfor
                        </select>
                        @error('nuevaEvaluacionPorcentaje')
                            <p class="mt-1.5 text-xs font-medium text-rose-600">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="modalNuevaActividad = false"
                            class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50"
                        >
                            Cancelar
                        </button>

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="agregarEvaluacion"
                            @disabled($notasSoloLectura)
                            class="inline-flex items-center gap-1.5 rounded-xl bg-slate-800 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-slate-900 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            <span wire:loading.remove wire:target="agregarEvaluacion">
                                + Agregar Actividad
                            </span>
                            <span wire:loading wire:target="agregarEvaluacion">
                                Agregando...
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ADVERTENCIA DE REEMPLAZO DE NOTAS DE PARCIALES -->
        <template x-if="$wire.mostrarConfirmacionReemplazoNotas">
            <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-[1px]">
                <div class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-xl">
                    <div class="flex items-start gap-3">
                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-rose-50 text-rose-600">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86l-7.5 13A1.5 1.5 0 004.09 19h15.82a1.5 1.5 0 001.3-2.14l-7.5-13a1.5 1.5 0 00-2.6 0z" />
                            </svg>
                        </div>

                        <div class="min-w-0 flex-1">
                            <h3 class="text-base font-semibold text-slate-900">
                                Reemplazo de notas de parciales
                            </h3>
                            <p class="mt-1.5 text-sm leading-relaxed text-slate-600">
                                Las siguientes calificaciones de parciales ya tienen una nota registrada. Si confirmas, la nota anterior será reemplazada por la nueva calificación.
                            </p>
                        </div>
                    </div>

                    <ul class="mt-4 max-h-56 space-y-1.5 overflow-y-auto rounded-xl border border-slate-100 bg-slate-50/70 p-3 text-xs text-slate-700">
                        <template x-for="(reemplazo, indice) in $wire.reemplazosNotas" :key="indice">
                            <li class="flex flex-wrap items-center gap-1">
                                <strong class="font-semibold text-slate-900" x-text="reemplazo.estudiante"></strong>
                                <span>—</span>
                                <span x-text="reemplazo.evaluacion"></span>:
                                <span class="text-slate-500">nota actual</span>
                                <strong class="font-semibold text-slate-800" x-text="reemplazo.anterior"></strong>
                                <span class="text-slate-400">→</span>
                                <span class="text-slate-500">nota nueva</span>
                                <strong class="font-semibold text-rose-600" x-text="reemplazo.nueva"></strong>
                            </li>
                        </template>
                    </ul>

                    <div class="mt-5 flex items-center justify-end gap-2.5">
                        <button
                            type="button"
                            @click="$wire.cancelarReemplazoNotas()"
                            wire:loading.attr="disabled"
                            class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50"
                        >
                            Cancelar
                        </button>

                        <button
                            type="button"
                            @click="$wire.confirmarReemplazoNotas()"
                            wire:loading.attr="disabled"
                            class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-rose-700"
                        >
                            Sí, reemplazar nota
                        </button>
                    </div>
                </div>
            </div>
        </template>

        <!-- MODAL DE ADVERTENCIA AL ELIMINAR COLUMNA -->
        @if ($evaluacionEliminarModal !== null)
            <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-[1px]">
                <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl">
                    <div class="flex items-start gap-3">
                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-rose-50 text-rose-600">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86l-7.5 13A1.5 1.5 0 004.09 19h15.82a1.5 1.5 0 001.3-2.14l-7.5-13a1.5 1.5 0 00-2.6 0z" />
                            </svg>
                        </div>

                        <div class="min-w-0 flex-1">
                            <h3 class="text-base font-semibold text-slate-900">
                                Eliminar evaluación
                            </h3>
                            <p class="mt-1.5 text-sm leading-relaxed text-slate-600">
                                Estás a punto de eliminar
                                <strong class="font-semibold text-slate-900">{{ $evaluacionEliminarModal['nombre'] }}</strong>@if ($evaluacionEliminarModal['porcentaje'] !== null) ({{ number_format((float) $evaluacionEliminarModal['porcentaje'], 0) }} %)@endif.
                            </p>
                        </div>
                    </div>

                    @if ($evaluacionEliminarModal['notas_count'] > 0)
                        <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs leading-relaxed text-amber-800">
                            <strong class="font-semibold">Advertencia:</strong> esta actividad tiene {{ $evaluacionEliminarModal['notas_count'] }} {{ $evaluacionEliminarModal['notas_count'] === 1 ? 'calificación registrada' : 'calificaciones registradas' }}.
                            Si confirmas, se eliminarán sus notas, se recalculará la definitiva y su porcentaje volverá al saldo disponible.
                        </div>
                    @else
                        <p class="mt-3 text-xs text-slate-500">
                            Su porcentaje volverá al saldo disponible del grupo.
                        </p>
                    @endif

                    <div class="mt-5 flex items-center justify-end gap-2.5">
                        <button
                            type="button"
                            wire:click="cancelarEliminarEvaluacion"
                            class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50"
                        >
                            Cancelar
                        </button>

                        <button
                            type="button"
                            wire:click="confirmarEliminarEvaluacion"
                            class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-rose-700"
                        >
                            Confirmar eliminación
                        </button>
                    </div>
                </div>
            </div>
        @endif

        <!-- NIVELACIONES / RECUPERACIONES INDEPENDIENTES -->
        @if ($periodoSoloLectura && $periodoPermiteNivelaciones)
            <section class="rounded-2xl border border-amber-200/90 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">
                            Nivelaciones / Recuperaciones Independientes
                        </h2>
                        <p class="mt-1 text-xs leading-relaxed text-slate-500">
                            Estas notas se almacenan en el acta de cierre sin modificar las evaluaciones, porcentajes ni calificaciones regulares del período.
                        </p>
                    </div>
                    <span class="inline-flex items-center rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-semibold text-slate-700 tabular-nums">
                        Mínima aprobatoria: {{ number_format((float) $periodoNotaMinima, 2) }}
                    </span>
                </div>

                @if (session()->has('mensaje_nivelacion'))
                    <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-medium text-emerald-700">
                        {{ session('mensaje_nivelacion') }}
                    </div>
                @endif

                @error('nivelacion')
                    <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs font-medium text-rose-700">
                        {{ $message }}
                    </div>
                @enderror

                @if (! $tablaActasDisponible)
                    <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
                        La tabla de actas de cierre (<code class="font-semibold">periodo_cierre_actas</code>) aún no está disponible en la base de datos.
                    </div>
                @elseif ($actasReprobados->isEmpty())
                    <div class="mt-4 rounded-xl border border-dashed border-emerald-200 bg-emerald-50/50 px-4 py-6 text-center text-sm text-emerald-800">
                        Todos los estudiantes aprobaron el período o no hay estudiantes reprobados pendientes de nivelación.
                    </div>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full min-w-[780px] border-separate border-spacing-0 text-left text-sm">
                            <thead>
                                <tr class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    <th class="rounded-l-xl border-b border-slate-200 px-3 py-2.5">Estudiante</th>
                                    <th class="border-b border-slate-200 px-3 py-2.5 text-center">Definitiva original</th>
                                    <th class="border-b border-slate-200 px-3 py-2.5 text-center">Mínima</th>
                                    <th class="border-b border-slate-200 px-3 py-2.5 text-center">Nota nivelación</th>
                                    <th class="border-b border-slate-200 px-3 py-2.5">Observación</th>
                                    <th class="border-b border-slate-200 px-3 py-2.5 text-center">Nota final / Estado</th>
                                    <th class="rounded-r-xl border-b border-slate-200 px-3 py-2.5 text-right">Acción</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($actasReprobados as $acta)
                                    @php
                                        $estId = (int) $acta->estudiante_id;
                                        $nombreEst = $acta->estudiante?->user?->name ?? 'Estudiante';
                                        $notaOrigTexto = $acta->nota_definitiva_original !== null
                                            ? number_format((float) $acta->nota_definitiva_original, 2)
                                            : '—';
                                        $notaMinTexto = number_format((float) ($acta->nota_minima_aprobatoria ?? $periodoNotaMinima), 2);
                                        $notaFinalTexto = $acta->nota_final_efectiva !== null
                                            ? number_format((float) $acta->nota_final_efectiva, 2)
                                            : '—';
                                    @endphp
                                    <tr wire:key="acta-nivelacion-{{ $estId }}" class="align-top hover:bg-slate-50/60">
                                        <td class="px-3 py-3 font-medium text-slate-800">
                                            {{ $nombreEst }}
                                        </td>
                                        <td class="px-3 py-3 text-center tabular-nums text-slate-600">
                                            {{ $notaOrigTexto }}
                                        </td>
                                        <td class="px-3 py-3 text-center tabular-nums text-slate-500">
                                            {{ $notaMinTexto }}
                                        </td>
                                        <td class="px-3 py-3 text-center">
                                            <input
                                                type="number"
                                                step="0.1"
                                                min="0"
                                                max="5"
                                                wire:model="nivelacionNotas.{{ $estId }}"
                                                placeholder="0.0 - 5.0"
                                                aria-label="Nota de nivelación de {{ $nombreEst }}"
                                                class="w-24 rounded-lg border border-slate-300 px-2.5 py-1.5 text-center text-xs font-semibold text-slate-800 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                                            >
                                            @error("nivelacionNotas.{$estId}")
                                                <p class="mt-1 text-[11px] font-medium text-rose-600">{{ $message }}</p>
                                            @enderror
                                        </td>
                                        <td class="px-3 py-3">
                                            <input
                                                type="text"
                                                wire:model="nivelacionObservaciones.{{ $estId }}"
                                                maxlength="1000"
                                                placeholder="Observación opcional..."
                                                aria-label="Observación de nivelación de {{ $nombreEst }}"
                                                class="w-full min-w-[180px] rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs text-slate-700 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                                            >
                                            @error("nivelacionObservaciones.{$estId}")
                                                <p class="mt-1 text-[11px] font-medium text-rose-600">{{ $message }}</p>
                                            @enderror
                                        </td>
                                        <td class="px-3 py-3 text-center">
                                            <div class="inline-flex flex-col items-center gap-1">
                                                <span class="text-xs font-bold tabular-nums text-slate-800">
                                                    {{ $notaFinalTexto }}
                                                </span>
                                                @if ($acta->aprobado_final)
                                                    <span class="inline-flex items-center rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                                                        Aprobado
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-semibold text-rose-700">
                                                        Reprobado
                                                    </span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="px-3 py-3 text-right">
                                            <button
                                                type="button"
                                                wire:click="guardarNivelacion({{ $estId }})"
                                                wire:loading.attr="disabled"
                                                wire:target="guardarNivelacion({{ $estId }})"
                                                class="inline-flex items-center whitespace-nowrap rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-900 disabled:cursor-not-allowed disabled:opacity-60"
                                            >
                                                <span wire:loading.remove wire:target="guardarNivelacion({{ $estId }})">
                                                    Guardar nivelación
                                                </span>
                                                <span wire:loading wire:target="guardarNivelacion({{ $estId }})">
                                                    Guardando...
                                                </span>
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif

    </div>

    @endif

</div>
