@php
    use App\Models\CobroEstudiante;
    use App\Models\DocenteEstudiante;
    use App\Models\EstudianteObservacion;
    use App\Support\CobrosPresentacion;
    use App\Support\EstudiantePresentacion;

    $tienePerfilAbierto = is_array($perfilRapido) && isset($perfilRapido['estudiante']);
    $perfilEst = $tienePerfilAbierto ? $perfilRapido['estudiante'] : null;
    $perfilAsist = $tienePerfilAbierto ? ($perfilRapido['asistencia_desglose'] ?? ['presente' => 0, 'tarde' => 0, 'excusa' => 0, 'ausente' => 0, 'total' => 0]) : [];
    $perfilArchivos = $tienePerfilAbierto ? ($perfilRapido['archivos_entregas'] ?? []) : [];
    $perfilBitacora = $tienePerfilAbierto ? ($perfilRapido['bitacora'] ?? []) : [];
    $perfilFinanciero = $tienePerfilAbierto ? ($perfilRapido['resumen_financiero'] ?? null) : null;

    $gridTarjetasClase = $tienePerfilAbierto
        ? ($vistaTamano === 'grande'
            ? 'grid-cols-1 md:grid-cols-2'
            : 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3')
        : ($vistaTamano === 'grande'
            ? 'grid-cols-1 md:grid-cols-2 xl:grid-cols-3'
            : 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4');

    $paddingFilaTabla = $vistaTamano === 'grande' ? 'py-4 px-4' : 'py-2.5 px-3';
    $avatarListaClase = $vistaTamano === 'grande' ? 'h-11 w-11 text-sm' : 'h-9 w-9 text-xs';
    $totalFiltrados = count($estudiantesFiltrados);
@endphp

<div
    class="mx-auto w-full min-w-0 max-w-[1600px] space-y-5"
    x-data="{
        menuLoteAbierto: false,
        menuFilaAbierto: null,
        asignaturasExpandidas: {},
        init() {
            try {
                const tipoGuardado = localStorage.getItem('portal_estudio_estudiantes_vista_tipo');
                const tamanoGuardado = localStorage.getItem('portal_estudio_estudiantes_vista_tamano');
                if ((tipoGuardado === 'lista' || tipoGuardado === 'tarjetas') && tipoGuardado !== @js($vistaTipo)) {
                    $wire.cambiarVistaTipo(tipoGuardado);
                }
                if ((tamanoGuardado === 'pequeno' || tamanoGuardado === 'grande') && tamanoGuardado !== @js($vistaTamano)) {
                    $wire.cambiarVistaTamano(tamanoGuardado);
                }
            } catch (e) {}
        },
        setTipo(tipo) {
            try { localStorage.setItem('portal_estudio_estudiantes_vista_tipo', tipo); } catch (e) {}
            $wire.cambiarVistaTipo(tipo);
        },
        setTamano(tamano) {
            try { localStorage.setItem('portal_estudio_estudiantes_vista_tamano', tamano); } catch (e) {}
            $wire.cambiarVistaTamano(tamano);
        },
        toggleAsignaturas(id) {
            this.asignaturasExpandidas[id] = !this.asignaturasExpandidas[id];
        },
        estaExpandido(id) {
            return !!this.asignaturasExpandidas[id];
        }
    }"
    @keydown.escape.window="menuLoteAbierto = false; menuFilaAbierto = null"
>
    {{-- TOASTS GLOBALES --}}
    <x-toast-flash :mensaje="session('mensaje_estudiantes')" />
    <x-toast-flash :mensaje="session('error_estudiantes')" tipo="error" />

    {{-- ENCABEZADO --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div class="flex min-w-0 items-start gap-3">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-blue-50 text-[#2563EB] ring-1 ring-blue-100">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 19v-1a4 4 0 00-4-4H7a4 4 0 00-4 4v1" />
                    <circle cx="9.5" cy="7.5" r="3.25" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 19v-1a3.5 3.5 0 00-2.6-3.38M15.5 4.4a3.25 3.25 0 010 6.2" />
                </svg>
            </div>
            <div class="min-w-0">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Estudiantes</h1>
                <p class="mt-0.5 text-sm text-slate-500">
                    @if ($cobrosActivo)
                        Monitoreo, rendimiento académico y estado integral de alumnos matriculados en tus programas.
                    @else
                        Monitoreo, rendimiento académico y asignaturas inscritas de tus estudiantes.
                    @endif
                </p>
            </div>
        </div>

        <div class="flex shrink-0 flex-nowrap items-center gap-2 overflow-x-auto pb-1 lg:overflow-visible lg:pb-0">
            <button
                type="button"
                wire:click="abrirModalCrear"
                class="inline-flex h-10 shrink-0 items-center gap-2 whitespace-nowrap rounded-xl bg-[#2563EB] px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-[#2563EB]/40"
            >
                <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" />
                </svg>
                <span>Crear estudiante</span>
            </button>

            <button
                type="button"
                wire:click="abrirModalImportar"
                class="inline-flex h-10 shrink-0 items-center gap-2 whitespace-nowrap rounded-xl border border-violet-200 bg-violet-50 px-4 text-sm font-semibold text-violet-700 shadow-sm transition hover:border-violet-300 hover:bg-violet-100 focus:outline-none focus:ring-2 focus:ring-violet-300"
            >
                <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14 2v6h6M8 13l2.5 2.5L14 12" />
                </svg>
                <span>Importar Excel</span>
                @if ($puedeUsarIa)
                    <span class="inline-flex items-center gap-1 rounded-full bg-violet-600/10 px-2 py-0.5 text-[11px] font-bold text-violet-700">
                        <svg class="h-3 w-3" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M12 2l2.2 6.8L21 11l-6.8 2.2L12 20l-2.2-6.8L3 11l6.8-2.2L12 2z" />
                        </svg>
                        IA
                    </span>
                @endif
            </button>

            <div class="relative shrink-0" @click.outside="menuLoteAbierto = false">
                <button
                    type="button"
                    @click="menuLoteAbierto = !menuLoteAbierto"
                    class="inline-flex h-10 shrink-0 items-center gap-2 whitespace-nowrap rounded-xl border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-200"
                >
                    <span>Acciones en lote</span>
                    <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6" />
                    </svg>
                </button>

                <div
                    x-show="menuLoteAbierto"
                    x-cloak
                    x-transition
                    class="absolute right-0 z-30 mt-2 w-64 rounded-2xl border border-slate-200 bg-white p-3 shadow-xl"
                >
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Próximamente</p>
                    <p class="mt-1 text-xs leading-relaxed text-slate-600">
                        Las acciones en lote (notificaciones masivas, exportación y cambios de estado) se habilitarán en la siguiente etapa.
                    </p>
                    <div class="mt-2.5 space-y-1 border-t border-slate-100 pt-2">
                        <div class="flex items-center justify-between rounded-lg px-2 py-1.5 text-xs text-slate-400">
                            <span>Enviar aviso masivo</span>
                            <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold">Próx.</span>
                        </div>
                        <div class="flex items-center justify-between rounded-lg px-2 py-1.5 text-xs text-slate-400">
                            <span>Exportar seleccionados</span>
                            <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold">Próx.</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- AVISO SI FALTA MIGRACIÓN --}}
    @if (! $tablasDirectorioDisponibles || ! $columnasIdentidadDisponibles)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 shadow-sm">
            <p class="font-semibold">Migración pendiente del directorio de estudiantes</p>
            <p class="mt-0.5 text-xs text-amber-700">
                Ejecuta <code class="rounded bg-amber-100 px-1 py-0.5 text-[11px]">2026_12_29_000001_add_estudiantes_directorio_schema</code> para habilitar los campos de documento, celular, estados de matrícula y bitácora de observaciones.
            </p>
        </div>
    @endif

    {{-- LAYOUT PRINCIPAL: LISTADO + PANEL VISTA RÁPIDA DERECHA --}}
    <div class="grid grid-cols-1 gap-5 {{ $tienePerfilAbierto ? 'xl:grid-cols-12' : '' }}">
        {{-- COLUMNA PRINCIPAL --}}
        <div class="min-w-0 space-y-4 {{ $tienePerfilAbierto ? 'xl:col-span-8' : '' }}">
            {{-- 4 TARJETAS KPI --}}
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {{-- KPI 1: Total estudiantes --}}
                <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                    <div class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                        <svg class="h-4 w-4 text-[#2563EB]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 19v-1a4 4 0 00-4-4H7a4 4 0 00-4 4v1" />
                            <circle cx="9.5" cy="7.5" r="3.25" />
                        </svg>
                        <span>Total estudiantes</span>
                    </div>
                    <p class="mt-2 text-2xl font-bold text-[#2563EB]">{{ $kpis['total'] ?? 0 }}</p>
                    <p class="mt-1 text-[11px] text-slate-500">
                        {{ $cobrosActivo ? 'Inscritos en tus programas' : 'Inscritos en tus asignaturas' }}
                    </p>
                </div>

                {{-- KPI 2: En riesgo académico --}}
                <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                    <div class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                        <svg class="h-4 w-4 text-rose-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                        </svg>
                        <span>En riesgo académico</span>
                    </div>
                    <p class="mt-2 text-2xl font-bold text-rose-600">{{ $kpis['en_riesgo'] ?? 0 }}</p>
                    <p class="mt-1 text-[11px] text-slate-500">
                        Promedio menor a {{ number_format($notaMinima, 1, '.', '') }}
                    </p>
                </div>

                @if ($cobrosActivo)
                    {{-- KPI 3 (Cobros ON): En mora --}}
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                        <div class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                            <svg class="h-4 w-4 text-amber-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                            </svg>
                            <span>En mora (Cobros)</span>
                        </div>
                        <p class="mt-2 text-2xl font-bold text-amber-600">{{ $kpis['en_mora'] ?? 0 }}</p>
                        <p class="mt-1 text-[11px] text-slate-500">Pagos pendientes</p>
                    </div>

                    {{-- KPI 4 (Cobros ON): Al día y destacados --}}
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                        <div class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                            <svg class="h-4 w-4 text-emerald-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 2l2.9 6.26L22 9.27l-5 4.87L18.18 22 12 18.27 5.82 22 7 14.14 2 9.27l7.1-1.01L12 2z" />
                            </svg>
                            <span>Al día y destacados</span>
                        </div>
                        <p class="mt-2 text-2xl font-bold text-emerald-600">{{ $kpis['al_dia'] ?? 0 }}</p>
                        <p class="mt-1 text-[11px] text-slate-500">Rendimiento y cuenta al día</p>
                    </div>
                @else
                    {{-- KPI 3 (Cobros OFF): Aprobados (Al día) --}}
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                        <div class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                            <svg class="h-4 w-4 text-emerald-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>Aprobados (Al día)</span>
                        </div>
                        <p class="mt-2 text-2xl font-bold text-emerald-600">{{ $kpis['al_dia'] ?? 0 }}</p>
                        <p class="mt-1 text-[11px] text-slate-500">Todas las materias aprobadas</p>
                    </div>

                    {{-- KPI 4 (Cobros OFF): Asistencia promedio --}}
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                        <div class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                            <svg class="h-4 w-4 text-indigo-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 7.5l2 2 3.5-3.5M13 8h7M4.5 15.5l2 2 3.5-3.5M13 16h7" />
                            </svg>
                            <span>Asistencia promedio</span>
                        </div>
                        <p class="mt-2 text-2xl font-bold text-indigo-600">
                            {{ $kpis['asistencia_promedio'] !== null ? number_format($kpis['asistencia_promedio'], 1, '.', '').'%' : '—' }}
                        </p>
                        <p class="mt-1 text-[11px] text-slate-500">Promedio global del ciclo</p>
                    </div>
                @endif
            </div>

            {{-- BARRA DE BÚSQUEDA Y SELECTORES --}}
            <div class="flex flex-col gap-2.5 md:flex-row md:items-center">
                <div class="relative flex-1">
                    <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="11" cy="11" r="8" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35" />
                    </svg>
                    <input
                        type="search"
                        wire:model.live.debounce.250ms="busqueda"
                        placeholder="Buscar por nombre, documento, correo, celular..."
                        aria-label="Buscar estudiante"
                        class="h-10 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-4 text-sm text-slate-700 shadow-sm placeholder:text-slate-400 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                    >
                </div>

                @if ($cobrosActivo)
                    <select
                        wire:model.live="programaFiltroId"
                        aria-label="Filtrar por programa"
                        class="h-10 rounded-xl border border-slate-200 bg-white px-3 text-sm font-medium text-slate-700 shadow-sm focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                    >
                        <option value="">Programa: Todos</option>
                        @foreach ($programasFiltro as $prog)
                            <option value="{{ $prog['id'] }}">{{ $prog['nombre'] }}</option>
                        @endforeach
                    </select>
                @else
                    <select
                        wire:model.live="grupoFiltroId"
                        aria-label="Filtrar por asignatura"
                        class="h-10 rounded-xl border border-slate-200 bg-white px-3 text-sm font-medium text-slate-700 shadow-sm focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                    >
                        <option value="">Asignatura: Todas</option>
                        @foreach ($asignaturasFiltro as $asig)
                            <option value="{{ $asig['id'] }}">{{ $asig['nombre'] }} ({{ $asig['ciclo'] }})</option>
                        @endforeach
                    </select>
                @endif

                <select
                    wire:model.live="periodoSelector"
                    aria-label="Filtrar por período"
                    class="h-10 rounded-xl border border-slate-200 bg-white px-3 text-sm font-medium text-slate-700 shadow-sm focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                >
                    <option value="todos">Período: Todos</option>
                    @foreach ($periodosFiltroOpciones as $perOpt)
                        <option value="{{ $perOpt['id'] }}">{{ $perOpt['etiqueta'] }}</option>
                    @endforeach
                </select>
            </div>

            {{-- PÍLDORAS DE ESTADO + CONTROLES DE VISTA Y TAMAÑO --}}
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        wire:click="cambiarEstadoFiltro('todos')"
                        class="inline-flex h-8 items-center rounded-full px-3.5 text-xs font-semibold transition {{ $estadoFiltro === 'todos' ? 'bg-[#2563EB] text-white shadow-sm' : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}"
                    >
                        Todos ({{ $conteosPills['todos'] }})
                    </button>

                    <button
                        type="button"
                        wire:click="cambiarEstadoFiltro('en_riesgo')"
                        class="inline-flex h-8 items-center rounded-full px-3.5 text-xs font-semibold transition {{ $estadoFiltro === 'en_riesgo' ? 'bg-rose-600 text-white shadow-sm' : 'border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100' }}"
                    >
                        En riesgo ({{ $conteosPills['en_riesgo'] }})
                    </button>

                    @if ($cobrosActivo)
                        <button
                            type="button"
                            wire:click="cambiarEstadoFiltro('en_mora')"
                            class="inline-flex h-8 items-center rounded-full px-3.5 text-xs font-semibold transition {{ $estadoFiltro === 'en_mora' ? 'bg-amber-500 text-white shadow-sm' : 'border border-amber-200 bg-amber-50 text-amber-700 hover:bg-amber-100' }}"
                        >
                            En mora ({{ $conteosPills['en_mora'] }})
                        </button>
                    @endif

                    <button
                        type="button"
                        wire:click="cambiarEstadoFiltro('al_dia')"
                        class="inline-flex h-8 items-center rounded-full px-3.5 text-xs font-semibold transition {{ $estadoFiltro === 'al_dia' ? 'bg-emerald-600 text-white shadow-sm' : 'border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}"
                    >
                        Al día ({{ $conteosPills['al_dia'] }})
                    </button>

                    @if ($cobrosActivo)
                        <select
                            wire:model.live="estadoMatriculaFiltro"
                            aria-label="Filtrar por estado de matrícula"
                            class="h-8 rounded-full border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 focus:border-[#2563EB] focus:outline-none"
                        >
                            <option value="">Matrícula: Todas</option>
                            <option value="{{ DocenteEstudiante::ESTADO_MATRICULADO }}">Matriculado</option>
                            <option value="{{ DocenteEstudiante::ESTADO_SIN_MATRICULA }}">Sin matrícula</option>
                            <option value="{{ DocenteEstudiante::ESTADO_PREINSCRITO }}">Preinscrito</option>
                            <option value="{{ DocenteEstudiante::ESTADO_EGRESADO }}">Egresado</option>
                            <option value="{{ DocenteEstudiante::ESTADO_RETIRADO }}">Retirado</option>
                        </select>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <div class="flex items-center gap-1.5 text-xs text-slate-500">
                        <span>Vista:</span>
                        <div class="inline-flex rounded-xl border border-slate-200 bg-white p-0.5 shadow-sm">
                            <button
                                type="button"
                                @click="setTamano('pequeno')"
                                class="rounded-lg px-2.5 py-1 text-xs font-semibold transition {{ $vistaTamano === 'pequeno' ? 'bg-blue-50 text-[#2563EB]' : 'text-slate-600 hover:text-slate-900' }}"
                            >
                                Pequeño
                            </button>
                            <button
                                type="button"
                                @click="setTamano('grande')"
                                class="rounded-lg px-2.5 py-1 text-xs font-semibold transition {{ $vistaTamano === 'grande' ? 'bg-blue-50 text-[#2563EB]' : 'text-slate-600 hover:text-slate-900' }}"
                            >
                                Grande
                            </button>
                        </div>
                    </div>

                    <div class="inline-flex rounded-xl border border-slate-200 bg-white p-0.5 shadow-sm">
                        <button
                            type="button"
                            @click="setTipo('lista')"
                            class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-semibold transition {{ $vistaTipo === 'lista' ? 'bg-blue-50 text-[#2563EB]' : 'text-slate-600 hover:text-slate-900' }}"
                        >
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01" />
                            </svg>
                            <span>Lista</span>
                        </button>
                        <button
                            type="button"
                            @click="setTipo('tarjetas')"
                            class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-semibold transition {{ $vistaTipo === 'tarjetas' ? 'bg-blue-50 text-[#2563EB]' : 'text-slate-600 hover:text-slate-900' }}"
                        >
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <rect x="3" y="3" width="7" height="7" rx="1" />
                                <rect x="14" y="3" width="7" height="7" rx="1" />
                                <rect x="3" y="14" width="7" height="7" rx="1" />
                                <rect x="14" y="14" width="7" height="7" rx="1" />
                            </svg>
                            <span>Mosaico</span>
                        </button>
                    </div>
                </div>
            </div>

            {{-- CONTENIDO: LISTA O MOSAICO --}}
            @if ($totalFiltrados === 0)
                <div class="rounded-2xl border border-slate-200 bg-white px-6 py-14 text-center shadow-sm">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 19v-1a4 4 0 00-4-4H7a4 4 0 00-4 4v1" />
                            <circle cx="9.5" cy="7.5" r="3.25" />
                        </svg>
                    </div>
                    <h2 class="mt-3 text-base font-bold text-slate-800">No hay estudiantes para mostrar</h2>
                    <p class="mt-1 text-sm text-slate-500">
                        @if (trim($busqueda) !== '' || $estadoFiltro !== 'todos' || $programaFiltroId !== '' || $grupoFiltroId !== '' || $estadoMatriculaFiltro !== '')
                            Prueba ajustando los filtros o el texto de búsqueda.
                        @else
                            Crea tu primer estudiante o importa un listado desde Excel.
                        @endif
                    </p>
                    <div class="mt-5 flex justify-center gap-2.5">
                        <button
                            type="button"
                            wire:click="abrirModalCrear"
                            class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-[#2563EB] px-4 text-xs font-semibold text-white transition hover:bg-blue-700"
                        >
                            + Crear estudiante
                        </button>
                        <button
                            type="button"
                            wire:click="abrirModalImportar"
                            class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                        >
                            Importar Excel
                        </button>
                    </div>
                </div>
            @elseif ($vistaTipo === 'lista')
                {{-- VISTA LISTA --}}
                <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                    <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                        <h2 class="text-base font-bold text-slate-900">Listado de Estudiantes ({{ $totalFiltrados }})</h2>
                        <span class="text-xs font-medium text-slate-400">{{ $cicloEtiqueta }}</span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-left">
                            <thead class="bg-slate-50/70">
                                <tr class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                                    <th class="px-4 py-3">Estudiante</th>
                                    @if ($cobrosActivo)
                                        <th class="px-3 py-3">Programa y Semestre</th>
                                        <th class="px-3 py-3">Matrícula</th>
                                        <th class="px-3 py-3">Estado Académico</th>
                                        <th class="px-3 py-3">Estado de Cuenta</th>
                                    @else
                                        <th class="px-3 py-3">Asignaturas</th>
                                        <th class="px-3 py-3">Ciclo activo</th>
                                        <th class="px-3 py-3">Promedio general</th>
                                        <th class="px-3 py-3">Estado Académico</th>
                                    @endif
                                    <th class="px-4 py-3 text-right">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($estudiantesFiltrados as $est)
                                    @php
                                        $estId = (int) $est['id'];
                                        $activo = $estudianteSeleccionadoId === $estId;
                                        $estiloProm = EstudiantePresentacion::estiloPromedio($est['promedio'], $notaMinima);
                                        $badgeMat = EstudiantePresentacion::badgeMatricula((string) $est['estado_matricula']);
                                        $badgeCuenta = EstudiantePresentacion::badgeEstadoCuenta((string) $est['estado_cuenta']);
                                        $reprobadas = (int) $est['materias_reprobadas'];
                                        $asignaturas = (array) ($est['asignaturas'] ?? []);
                                    @endphp
                                    <tr
                                        wire:key="est-lista-{{ $estId }}"
                                        class="transition {{ $activo ? 'bg-blue-50/60' : 'hover:bg-slate-50/80' }}"
                                    >
                                        {{-- Estudiante (nombre + avatar clicables) --}}
                                        <td class="{{ $paddingFilaTabla }}">
                                            <div class="flex items-center gap-3">
                                                <button
                                                    type="button"
                                                    wire:click="seleccionarEstudiante({{ $estId }})"
                                                    class="flex shrink-0 items-center justify-center rounded-full font-bold shadow-sm transition hover:scale-105 {{ $avatarListaClase }} {{ $est['paleta']['avatar_lista'] }}"
                                                    aria-label="Ver perfil rápido de {{ $est['nombre'] }}"
                                                >
                                                    {{ $est['iniciales'] }}
                                                </button>
                                                <div class="min-w-0">
                                                    <button
                                                        type="button"
                                                        wire:click="seleccionarEstudiante({{ $estId }})"
                                                        class="block max-w-[240px] truncate text-left font-semibold text-slate-900 transition hover:text-[#2563EB] {{ $vistaTamano === 'grande' ? 'text-sm' : 'text-[13px]' }}"
                                                    >
                                                        {{ $est['nombre'] }}
                                                    </button>
                                                    <p class="truncate text-[11px] text-slate-500">
                                                        ID: {{ $est['codigo'] }}
                                                        @if ($est['email'] !== '')
                                                            · {{ $est['email'] }}
                                                        @endif
                                                    </p>
                                                    @if ($vistaTamano === 'grande')
                                                        <p class="mt-0.5 truncate text-[11px] text-slate-400">
                                                            {{ $est['documento_formateado'] ?? 'Sin documento' }}
                                                            · {{ $est['celular_formateado'] ?? 'Sin celular' }}
                                                        </p>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>

                                        @if ($cobrosActivo)
                                            {{-- Programa y Semestre --}}
                                            <td class="{{ $paddingFilaTabla }} text-xs text-slate-700">
                                                <p class="font-medium text-slate-800">{{ $est['programa_nombre'] ?? 'Sin programa' }}</p>
                                                @if ($est['semestre_etiqueta'])
                                                    <p class="text-[11px] text-slate-500">{{ $est['semestre_etiqueta'] }}</p>
                                                @else
                                                    <p class="text-[11px] text-slate-400">{{ $est['ciclo_texto'] }}</p>
                                                @endif
                                            </td>

                                            {{-- Matrícula --}}
                                            <td class="{{ $paddingFilaTabla }}">
                                                <span class="inline-flex whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $badgeMat['clases'] }}">
                                                    {{ $badgeMat['texto'] }}
                                                </span>
                                            </td>

                                            {{-- Estado Académico --}}
                                            <td class="{{ $paddingFilaTabla }}">
                                                <p class="text-xs font-bold {{ $estiloProm['texto_clase'] }}">
                                                    Promedio: {{ $estiloProm['texto'] }}
                                                </p>
                                                <p class="text-[11px] text-slate-500">
                                                    Materias reprobadas: {{ $reprobadas }}
                                                </p>
                                            </td>

                                            {{-- Estado de Cuenta --}}
                                            <td class="{{ $paddingFilaTabla }}">
                                                <span class="inline-flex whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $badgeCuenta['clases'] }}">
                                                    {{ $badgeCuenta['texto'] }}
                                                </span>
                                            </td>
                                        @else
                                            {{-- Asignaturas (2 + Ver más) --}}
                                            <td class="{{ $paddingFilaTabla }} max-w-[260px]">
                                                @if (count($asignaturas) === 0)
                                                    <span class="text-xs text-slate-400">Sin asignaturas</span>
                                                @else
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        @foreach ($asignaturas as $idxAsig => $asig)
                                                            <span
                                                                @if ($idxAsig >= 2) x-show="estaExpandido({{ $estId }})" x-cloak @endif
                                                                class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[11px] font-medium text-slate-700"
                                                            >
                                                                <span class="max-w-[140px] truncate">{{ $asig['nombre'] }}</span>
                                                            </span>
                                                        @endforeach

                                                        @if (count($asignaturas) > 2)
                                                            <button
                                                                type="button"
                                                                @click="toggleAsignaturas({{ $estId }})"
                                                                class="inline-flex items-center rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-[#2563EB] transition hover:bg-blue-100"
                                                            >
                                                                <span x-show="!estaExpandido({{ $estId }})">Ver más (+{{ count($asignaturas) - 2 }})</span>
                                                                <span x-show="estaExpandido({{ $estId }})" x-cloak>Ver menos</span>
                                                            </button>
                                                        @endif
                                                    </div>
                                                @endif
                                            </td>

                                            {{-- Ciclo activo --}}
                                            <td class="{{ $paddingFilaTabla }} text-xs text-slate-700">
                                                {{ $est['ciclo_texto'] }}
                                            </td>

                                            {{-- Promedio general --}}
                                            <td class="{{ $paddingFilaTabla }}">
                                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-bold {{ $estiloProm['pill_clase'] }}">
                                                    {{ $estiloProm['texto'] }}
                                                </span>
                                            </td>

                                            {{-- Estado Académico --}}
                                            <td class="{{ $paddingFilaTabla }}">
                                                @if ($est['estado_academico'] === 'sin_notas')
                                                    <span class="inline-flex rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[11px] font-semibold text-slate-500">
                                                        Sin notas
                                                    </span>
                                                @elseif ($est['estado_academico'] === 'en_riesgo')
                                                    <p class="text-xs font-semibold text-rose-600">En riesgo</p>
                                                    <p class="text-[11px] text-slate-500">Materias reprobadas: {{ $reprobadas }}</p>
                                                @else
                                                    <p class="text-xs font-semibold text-emerald-600">Al día</p>
                                                    <p class="text-[11px] text-slate-500">Materias reprobadas: {{ $reprobadas }}</p>
                                                @endif
                                            </td>
                                        @endif

                                        {{-- Acciones --}}
                                        <td class="{{ $paddingFilaTabla }} text-right">
                                            <div class="inline-flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    wire:click="seleccionarEstudiante({{ $estId }})"
                                                    class="inline-flex h-8 items-center rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-[#2563EB]"
                                                >
                                                    Ver perfil
                                                </button>

                                                <div class="relative" @click.outside="if (menuFilaAbierto === {{ $estId }}) menuFilaAbierto = null">
                                                    <button
                                                        type="button"
                                                        @click="menuFilaAbierto = menuFilaAbierto === {{ $estId }} ? null : {{ $estId }}"
                                                        aria-label="Más opciones"
                                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                                    >
                                                        <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                            <circle cx="12" cy="5" r="1.75" />
                                                            <circle cx="12" cy="12" r="1.75" />
                                                            <circle cx="12" cy="19" r="1.75" />
                                                        </svg>
                                                    </button>
                                                    <div
                                                        x-show="menuFilaAbierto === {{ $estId }}"
                                                        x-cloak
                                                        class="absolute right-0 z-20 mt-1 w-40 rounded-xl border border-slate-200 bg-white py-1 shadow-lg"
                                                    >
                                                        <a
                                                            href="{{ route('docente.estudiantes.perfil', $estId) }}"
                                                            class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-xs font-medium text-[#2563EB] hover:bg-blue-50"
                                                        >
                                                            Ver perfil completo
                                                        </a>
                                                        <button
                                                            type="button"
                                                            @click="menuFilaAbierto = null"
                                                            wire:click="abrirModalEditar({{ $estId }})"
                                                            class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-xs font-medium text-slate-700 hover:bg-slate-50"
                                                        >
                                                            Editar datos
                                                        </button>
                                                        @if ($est['whatsapp_url'])
                                                            <a
                                                                href="{{ $est['whatsapp_url'] }}"
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-xs font-medium text-emerald-700 hover:bg-emerald-50"
                                                            >
                                                                WhatsApp
                                                            </a>
                                                        @endif
                                                        @if ($est['email'] !== '')
                                                            <a
                                                                href="mailto:{{ $est['email'] }}"
                                                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-xs font-medium text-slate-700 hover:bg-slate-50"
                                                            >
                                                                Enviar correo
                                                            </a>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @else
                {{-- VISTA MOSAICO / TARJETAS --}}
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <h2 class="text-base font-bold text-slate-900">Perfiles de Estudiantes ({{ $totalFiltrados }})</h2>
                        <span class="text-xs font-medium text-slate-400">{{ $cicloEtiqueta }}</span>
                    </div>

                    <div class="grid gap-4 {{ $gridTarjetasClase }}">
                        @foreach ($estudiantesFiltrados as $est)
                            @php
                                $estId = (int) $est['id'];
                                $activo = $estudianteSeleccionadoId === $estId;
                                $estiloProm = EstudiantePresentacion::estiloPromedio($est['promedio'], $notaMinima);
                                $badgeMat = EstudiantePresentacion::badgeMatricula((string) $est['estado_matricula']);
                                $badgeCuenta = EstudiantePresentacion::badgeEstadoCuenta((string) $est['estado_cuenta']);
                                $reprobadas = (int) $est['materias_reprobadas'];
                                $asignaturas = (array) ($est['asignaturas'] ?? []);
                            @endphp
                            <article
                                wire:key="est-card-{{ $estId }}"
                                class="flex flex-col overflow-hidden rounded-2xl border bg-white shadow-sm transition hover:shadow-md {{ $activo ? 'border-[#2563EB] ring-2 ring-[#2563EB]/20' : 'border-slate-200/80' }}"
                            >
                                {{-- Banner superior --}}
                                <div class="h-14 w-full {{ $est['paleta']['banner'] }}"></div>

                                <div class="flex flex-1 flex-col px-4 pb-4">
                                    {{-- Avatar superpuesto --}}
                                    <div class="relative z-10 -mt-8 flex items-end justify-between">
                                        <button
                                            type="button"
                                            wire:click="seleccionarEstudiante({{ $estId }})"
                                            class="flex h-14 w-14 items-center justify-center rounded-full border-4 border-white text-base font-bold shadow-md transition hover:scale-105 {{ $est['paleta']['avatar'] }}"
                                            aria-label="Ver perfil rápido de {{ $est['nombre'] }}"
                                        >
                                            {{ $est['iniciales'] }}
                                        </button>

                                        <button
                                            type="button"
                                            wire:click="abrirModalEditar({{ $estId }})"
                                            title="Editar datos"
                                            class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                        >
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 4.5l3 3L8 19l-4 1 1-4L16.5 4.5z" />
                                            </svg>
                                        </button>
                                    </div>

                                    {{-- Nombre e identificación --}}
                                    <div class="mt-2">
                                        <button
                                            type="button"
                                            wire:click="seleccionarEstudiante({{ $estId }})"
                                            class="block max-w-full truncate text-left font-bold text-slate-900 transition hover:text-[#2563EB] {{ $vistaTamano === 'grande' ? 'text-base' : 'text-sm' }}"
                                        >
                                            {{ $est['nombre'] }}
                                        </button>
                                        <p class="truncate text-[11px] text-slate-500">
                                            ID: {{ $est['codigo'] }}
                                            @if ($cobrosActivo && $est['programa_nombre'])
                                                · {{ $est['programa_nombre'] }}
                                                @if ($est['semestre_etiqueta'])
                                                    ({{ $est['semestre_etiqueta'] }})
                                                @endif
                                            @else
                                                · {{ $est['ciclo_texto'] }}
                                            @endif
                                        </p>
                                    </div>

                                    {{-- Contacto: Documento, Celular, Correo --}}
                                    <div class="mt-2.5 space-y-1 text-[11px] text-slate-500">
                                        <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                            <span class="truncate">{{ $est['documento_formateado'] ?? 'Sin documento' }}</span>
                                            <span>·</span>
                                            <span class="truncate">{{ $est['celular_formateado'] ?? 'Sin celular' }}</span>
                                        </div>
                                        <p class="truncate">{{ $est['email'] }}</p>
                                    </div>

                                    {{-- Badges según modo Cobros --}}
                                    @if ($cobrosActivo)
                                        <div class="mt-3 flex flex-wrap items-center gap-1.5">
                                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $badgeMat['clases'] }}">
                                                {{ $badgeMat['texto'] }}
                                            </span>
                                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $badgeCuenta['clases'] }}">
                                                {{ $badgeCuenta['texto'] }}
                                            </span>
                                        </div>
                                        <p class="mt-1.5 text-[11px] text-slate-500">
                                            Materias reprobadas: <strong class="{{ $reprobadas > 0 ? 'text-rose-600' : 'text-slate-700' }}">{{ $reprobadas }}</strong>
                                        </p>
                                    @else
                                        <div class="mt-3 flex flex-wrap items-center gap-1.5">
                                            @forelse ($asignaturas as $idxAsig => $asig)
                                                <span
                                                    @if ($idxAsig >= 2) x-show="estaExpandido({{ $estId }})" x-cloak @endif
                                                    class="inline-flex max-w-[160px] truncate rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[11px] font-medium text-slate-700"
                                                >
                                                    {{ $asig['nombre'] }}
                                                </span>
                                            @empty
                                                <span class="text-[11px] text-slate-400">Sin asignaturas</span>
                                            @endforelse

                                            @if (count($asignaturas) > 2)
                                                <button
                                                    type="button"
                                                    @click="toggleAsignaturas({{ $estId }})"
                                                    class="inline-flex rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-[#2563EB] hover:bg-blue-100"
                                                >
                                                    <span x-show="!estaExpandido({{ $estId }})">Ver más (+{{ count($asignaturas) - 2 }})</span>
                                                    <span x-show="estaExpandido({{ $estId }})" x-cloak>Ver menos</span>
                                                </button>
                                            @endif
                                        </div>
                                    @endif

                                    {{-- Métricas --}}
                                    <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2.5 text-[11px] text-slate-600">
                                        <span>
                                            Promedio: <strong class="{{ $estiloProm['texto_clase'] }}">{{ $estiloProm['texto'] }}</strong>
                                        </span>
                                        <span>
                                            Asist.: <strong>{{ $est['asistencia_porcentaje'] !== null ? number_format($est['asistencia_porcentaje'], 1, '.', '').'%' : '—' }}</strong>
                                        </span>
                                        <span><strong>{{ $est['total_materias'] }}</strong> {{ $est['total_materias'] === 1 ? 'Materia' : 'Materias' }}</span>
                                    </div>

                                    {{-- Botones pie --}}
                                    <div class="mt-3 flex items-center gap-2 pt-1">
                                        <button
                                            type="button"
                                            wire:click="seleccionarEstudiante({{ $estId }})"
                                            class="inline-flex h-8 flex-1 items-center justify-center rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-[#2563EB]"
                                        >
                                            Ver perfil
                                        </button>
                                        @if ($est['whatsapp_url'])
                                            <a
                                                href="{{ $est['whatsapp_url'] }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inline-flex h-8 items-center justify-center gap-1 rounded-xl border border-emerald-200 bg-emerald-50 px-3 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-100"
                                            >
                                                WhatsApp
                                            </a>
                                        @else
                                            <span
                                                title="Agrega un número celular para contactar por WhatsApp"
                                                class="inline-flex h-8 cursor-not-allowed items-center justify-center rounded-xl border border-slate-100 bg-slate-50 px-3 text-xs font-semibold text-slate-400"
                                            >
                                                WhatsApp
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        {{-- PANEL LATERAL DERECHO: VISTA RÁPIDA DEL PERFIL --}}
        @if ($tienePerfilAbierto && $perfilEst)
            @php
                $estiloPromPerfil = EstudiantePresentacion::estiloPromedio($perfilEst['promedio'], $notaMinima);
                $badgeMatPerfil = EstudiantePresentacion::badgeMatricula((string) $perfilEst['estado_matricula']);
                $badgeCuentaPerfil = EstudiantePresentacion::badgeEstadoCuenta((string) $perfilEst['estado_cuenta']);
            @endphp
            <aside class="xl:col-span-4">
                <div class="sticky top-6 overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                    {{-- Banner superior --}}
                    <div class="relative h-24 w-full {{ $perfilEst['paleta']['banner'] }}">
                        <div class="absolute right-3 top-3 flex items-center gap-1.5">
                            <a
                                href="{{ route('docente.estudiantes.perfil', (int) $perfilEst['id']) }}"
                                class="inline-flex h-7 items-center gap-1 rounded-full bg-white/25 px-3 text-[11px] font-semibold text-white backdrop-blur-sm transition hover:bg-white/35"
                            >
                                <span>Ver perfil completo</span>
                                <svg class="h-3 w-3 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 17L17 7M9 7h8v8" />
                                </svg>
                            </a>
                            <button
                                type="button"
                                wire:click="abrirModalEditar({{ (int) $perfilEst['id'] }})"
                                class="inline-flex h-7 items-center gap-1 rounded-full bg-white/20 px-3 text-[11px] font-semibold text-white backdrop-blur-sm transition hover:bg-white/30"
                            >
                                Editar
                            </button>
                            <button
                                type="button"
                                wire:click="cerrarPerfilRapido"
                                aria-label="Cerrar vista rápida"
                                class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-white/20 text-white backdrop-blur-sm transition hover:bg-white/30"
                            >
                                &times;
                            </button>
                        </div>
                    </div>

                    <div class="px-5 pb-5">
                        {{-- Avatar superpuesto --}}
                        <div class="relative z-10 -mt-10 flex items-end justify-between">
                            <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full border-4 border-white text-xl font-bold shadow-md {{ $perfilEst['paleta']['avatar'] }}">
                                {{ $perfilEst['iniciales'] }}
                            </div>
                        </div>

                        {{-- Nombre y subtítulo --}}
                        <h3 class="mt-2.5 text-lg font-bold text-slate-900">{{ $perfilEst['nombre'] }}</h3>
                        <p class="text-xs text-slate-500">
                            @if ($cobrosActivo && $perfilEst['programa_nombre'])
                                {{ $perfilEst['programa_nombre'] }}
                                @if ($perfilEst['semestre_etiqueta'])
                                    · {{ $perfilEst['semestre_etiqueta'] }}
                                @endif
                                ·
                            @endif
                            ID: {{ $perfilEst['codigo'] }}
                        </p>

                        @if ($cobrosActivo)
                            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $badgeMatPerfil['clases'] }}">
                                    {{ $badgeMatPerfil['texto'] }}
                                </span>
                                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $badgeCuentaPerfil['clases'] }}">
                                    {{ $badgeCuentaPerfil['texto'] }}
                                </span>
                            </div>
                        @endif

                        {{-- Datos de identidad y contacto --}}
                        <div class="mt-3 space-y-1.5 text-xs text-slate-600">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span class="inline-flex items-center gap-1.5">
                                    <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                        <rect x="2" y="5" width="20" height="14" rx="2" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 10h4M6 14h2M14 11h4" />
                                    </svg>
                                    <span>{{ $perfilEst['documento_formateado'] ?? 'Sin documento registrado' }}</span>
                                </span>

                                <span class="inline-flex items-center gap-1.5">
                                    <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72 12.84 12.84 0 00.7 2.81 2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45 12.84 12.84 0 002.81.7A2 2 0 0122 16.92z" />
                                    </svg>
                                    <span>{{ $perfilEst['celular_formateado'] ?? 'Sin celular registrado' }}</span>
                                </span>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M22 6l-10 7L2 6" />
                                </svg>
                                <span class="truncate">{{ $perfilEst['email'] }}</span>
                            </div>
                        </div>

                        {{-- Acciones rápidas --}}
                        <div class="mt-3.5 flex flex-wrap items-center gap-2">
                            @if ($perfilEst['whatsapp_url'])
                                <a
                                    href="{{ $perfilEst['whatsapp_url'] }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex h-8 items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-100"
                                >
                                    WhatsApp
                                </a>
                            @else
                                <span class="inline-flex h-8 cursor-not-allowed items-center gap-1.5 rounded-xl border border-slate-100 bg-slate-50 px-3 text-xs font-semibold text-slate-400">
                                    WhatsApp
                                </span>
                            @endif

                            @if ($perfilEst['email'] !== '')
                                <a
                                    href="mailto:{{ $perfilEst['email'] }}"
                                    class="inline-flex h-8 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                >
                                    Correo
                                </a>
                            @endif

                            <button
                                type="button"
                                wire:click="abrirFormObservacion"
                                class="inline-flex h-8 items-center gap-1.5 rounded-xl border border-blue-200 bg-blue-50 px-3 text-xs font-semibold text-[#2563EB] transition hover:bg-blue-100"
                            >
                                Observación
                            </button>
                        </div>

                        {{-- 3 KPIs rápidos --}}
                        <div class="mt-4 grid grid-cols-3 gap-2 border-y border-slate-100 py-3.5 text-center">
                            <div>
                                <p class="text-lg font-bold {{ $estiloPromPerfil['texto_clase'] }}">{{ $estiloPromPerfil['texto'] }}</p>
                                <p class="text-[11px] text-slate-500">Promedio</p>
                            </div>
                            <div>
                                <p class="text-lg font-bold text-slate-900">
                                    {{ $perfilEst['asistencia_porcentaje'] !== null ? number_format($perfilEst['asistencia_porcentaje'], 1, '.', '').'%' : '—' }}
                                </p>
                                <p class="text-[11px] text-slate-500">Asistencia</p>
                            </div>
                            <div>
                                <p class="text-lg font-bold text-slate-900">{{ $perfilEst['total_materias'] }}</p>
                                <p class="text-[11px] text-slate-500">Materias</p>
                            </div>
                        </div>

                        {{-- Materias contigo --}}
                        <div class="mt-4">
                            <p class="text-xs font-bold text-slate-800">Materias contigo</p>
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @forelse ((array) ($perfilEst['asignaturas'] ?? []) as $mat)
                                    @php
                                        $estMat = EstudiantePresentacion::estiloPromedio($mat['nota'], $notaMinima);
                                    @endphp
                                    <span class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-medium text-slate-700">
                                        <span class="max-w-[150px] truncate">{{ $mat['nombre'] }}</span>
                                        <span class="rounded-md px-1.5 py-0.5 text-[10px] font-bold {{ $estMat['pill_clase'] }}">{{ $estMat['texto'] }}</span>
                                    </span>
                                @empty
                                    <span class="text-xs text-slate-400">Sin asignaturas inscritas en este período.</span>
                                @endforelse
                            </div>
                        </div>

                        {{-- Tabs inferiores --}}
                        <div class="mt-4 border-b border-slate-200">
                            <div class="flex items-center gap-4 text-xs font-semibold">
                                <button
                                    type="button"
                                    wire:click="cambiarTabPerfil('archivos')"
                                    class="border-b-2 pb-2 transition {{ $tabPerfilRapido === 'archivos' ? 'border-[#2563EB] text-[#2563EB]' : 'border-transparent text-slate-500 hover:text-slate-800' }}"
                                >
                                    Archivos y Entregas
                                </button>
                                <button
                                    type="button"
                                    wire:click="cambiarTabPerfil('resumen')"
                                    class="border-b-2 pb-2 transition {{ $tabPerfilRapido === 'resumen' ? 'border-[#2563EB] text-[#2563EB]' : 'border-transparent text-slate-500 hover:text-slate-800' }}"
                                >
                                    Resumen
                                </button>
                                <button
                                    type="button"
                                    wire:click="cambiarTabPerfil('bitacora')"
                                    class="border-b-2 pb-2 transition {{ $tabPerfilRapido === 'bitacora' ? 'border-[#2563EB] text-[#2563EB]' : 'border-transparent text-slate-500 hover:text-slate-800' }}"
                                >
                                    Bitácora
                                </button>
                            </div>
                        </div>

                        {{-- Contenido Tab --}}
                        <div class="mt-3 max-h-72 space-y-2 overflow-y-auto pr-1">
                            @if ($tabPerfilRapido === 'archivos')
                                @forelse ($perfilArchivos as $arch)
                                    @php
                                        $estArch = EstudiantePresentacion::estiloPromedio($arch['nota'], $notaMinima);
                                    @endphp
                                    <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-100 bg-slate-50/70 px-3 py-2">
                                        <div class="min-w-0">
                                            <p class="truncate text-xs font-semibold text-slate-800">{{ $arch['titulo'] }}</p>
                                            <p class="truncate text-[11px] text-slate-500">{{ $arch['fecha'] }} · {{ $arch['materia'] }} · {{ $arch['tipo'] }}</p>
                                        </div>
                                        <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-bold {{ $estArch['pill_clase'] }}">
                                            {{ $arch['nota'] !== null ? $estArch['texto'] : 'Pend.' }}
                                        </span>
                                    </div>
                                @empty
                                    <p class="py-6 text-center text-xs text-slate-400">Sin archivos ni entregas registradas aún.</p>
                                @endforelse
                            @elseif ($tabPerfilRapido === 'resumen')
                                <div class="space-y-2.5 text-xs">
                                    <div class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                                        <p class="font-semibold text-slate-700">Asistencia detallada</p>
                                        <div class="mt-2 grid grid-cols-4 gap-2 text-center">
                                            <div>
                                                <p class="font-bold text-emerald-600">{{ $perfilAsist['presente'] ?? 0 }}</p>
                                                <p class="text-[10px] text-slate-500">Presente</p>
                                            </div>
                                            <div>
                                                <p class="font-bold text-amber-600">{{ $perfilAsist['tarde'] ?? 0 }}</p>
                                                <p class="text-[10px] text-slate-500">Tarde</p>
                                            </div>
                                            <div>
                                                <p class="font-bold text-blue-600">{{ $perfilAsist['excusa'] ?? 0 }}</p>
                                                <p class="text-[10px] text-slate-500">Excusa</p>
                                            </div>
                                            <div>
                                                <p class="font-bold text-rose-600">{{ $perfilAsist['ausente'] ?? 0 }}</p>
                                                <p class="text-[10px] text-slate-500">Ausente</p>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                                        <p class="font-semibold text-slate-700">Estado académico</p>
                                        <p class="mt-1 text-slate-600">
                                            Materias reprobadas: <strong>{{ $perfilEst['materias_reprobadas'] }}</strong>
                                        </p>
                                        <p class="text-slate-600">
                                            Ciclo: <strong>{{ $perfilEst['ciclo_texto'] }}</strong>
                                        </p>
                                    </div>

                                    @if ($cobrosActivo && is_array($perfilFinanciero))
                                        <div class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                                            <p class="font-semibold text-slate-700">Estado financiero (Cobros)</p>
                                            <div class="mt-1.5 space-y-1 text-slate-600">
                                                <div class="flex justify-between">
                                                    <span>Facturado:</span>
                                                    <strong>{{ CobrosPresentacion::formatearCop((int) $perfilFinanciero['total_facturado']) }}</strong>
                                                </div>
                                                <div class="flex justify-between">
                                                    <span>Pagado:</span>
                                                    <strong class="text-emerald-600">{{ CobrosPresentacion::formatearCop((int) $perfilFinanciero['total_pagado']) }}</strong>
                                                </div>
                                                <div class="flex justify-between">
                                                    <span>Saldo pendiente:</span>
                                                    <strong class="{{ (int) $perfilFinanciero['saldo_pendiente'] > 0 ? 'text-rose-600' : 'text-slate-700' }}">{{ CobrosPresentacion::formatearCop((int) $perfilFinanciero['saldo_pendiente']) }}</strong>
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @else
                                {{-- TAB BITÁCORA --}}
                                @if ($formObservacionAbierto)
                                    <form wire:submit.prevent="guardarObservacion" class="mb-3 space-y-2 rounded-xl border border-blue-200 bg-blue-50/50 p-3">
                                        <div class="grid grid-cols-2 gap-2">
                                            <select
                                                wire:model="observacionTipo"
                                                class="h-8 rounded-lg border border-slate-200 bg-white px-2 text-xs text-slate-700"
                                            >
                                                <option value="{{ EstudianteObservacion::TIPO_GENERAL }}">General</option>
                                                <option value="{{ EstudianteObservacion::TIPO_ACADEMICA }}">Académica</option>
                                                <option value="{{ EstudianteObservacion::TIPO_CONVIVENCIA }}">Convivencia</option>
                                                <option value="{{ EstudianteObservacion::TIPO_FINANCIERA }}">Financiera</option>
                                                <option value="{{ EstudianteObservacion::TIPO_FELICITACION }}">Felicitación</option>
                                            </select>

                                            <select
                                                wire:model="observacionGrupoId"
                                                class="h-8 rounded-lg border border-slate-200 bg-white px-2 text-xs text-slate-700"
                                            >
                                                <option value="">Sin asignatura</option>
                                                @foreach ((array) ($perfilEst['asignaturas'] ?? []) as $mat)
                                                    <option value="{{ $mat['grupo_id'] }}">{{ $mat['nombre'] }}</option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <textarea
                                            wire:model="observacionContenido"
                                            rows="2"
                                            placeholder="Escribe una observación o seguimiento..."
                                            class="w-full rounded-lg border border-slate-200 bg-white p-2 text-xs text-slate-700 focus:border-[#2563EB] focus:outline-none"
                                        ></textarea>
                                        @error('observacion')
                                            <p class="text-[11px] font-medium text-rose-600">{{ $message }}</p>
                                        @enderror

                                        <div class="flex justify-end gap-2">
                                            <button
                                                type="button"
                                                wire:click="cancelarFormObservacion"
                                                class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50"
                                            >
                                                Cancelar
                                            </button>
                                            <button
                                                type="submit"
                                                class="rounded-lg bg-[#2563EB] px-3 py-1 text-[11px] font-semibold text-white hover:bg-blue-700"
                                            >
                                                Guardar
                                            </button>
                                        </div>
                                    </form>
                                @endif

                                @forelse ($perfilBitacora as $item)
                                    <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-2.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $item['clases'] }}">
                                                {{ $item['etiqueta'] }}
                                            </span>
                                            <span class="text-[10px] text-slate-400">{{ $item['fecha'] }}</span>
                                        </div>
                                        @if (! empty($item['materia']))
                                            <p class="mt-1 text-[10px] font-semibold text-slate-500">{{ $item['materia'] }}</p>
                                        @endif
                                        <p class="mt-1 whitespace-pre-line text-xs text-slate-700">{{ $item['contenido'] }}</p>
                                    </div>
                                @empty
                                    <p class="py-6 text-center text-xs text-slate-400">No hay observaciones ni reportes en la bitácora.</p>
                                @endforelse
                            @endif
                        </div>
                    </div>
                </div>
            </aside>
        @endif
    </div>

    {{-- =========================================================
         MODAL: + CREAR ESTUDIANTE
    ========================================================== --}}
    @if ($modalCrearAbierto)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-[1px]">
            <div class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Crear estudiante</h2>
                        <p class="text-xs text-slate-500">Si el correo ya existe como estudiante, se vinculará y actualizará.</p>
                    </div>
                    <button
                        type="button"
                        wire:click="cerrarModalCrear"
                        class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                    >
                        &times;
                    </button>
                </div>

                <form wire:submit.prevent="crearEstudiante" class="space-y-3.5 px-5 py-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Nombre completo *</label>
                        <input
                            type="text"
                            wire:model="nuevoNombre"
                            placeholder="Ej. Juan David Pérez"
                            class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-sm focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                        @error('nuevoNombre') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Correo electrónico *</label>
                        <input
                            type="email"
                            wire:model="nuevoEmail"
                            placeholder="Ej. juan.perez@aula.edu"
                            class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-sm focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                        @error('nuevoEmail') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Tipo doc.</label>
                            <select
                                wire:model="nuevoTipoDocumento"
                                class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-2.5 text-sm focus:border-[#2563EB] focus:outline-none"
                            >
                                <option value="CC">CC</option>
                                <option value="TI">TI</option>
                                <option value="CE">CE</option>
                                <option value="PAS">PAS</option>
                                <option value="RC">RC</option>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-700">Documento de identidad</label>
                            <input
                                type="text"
                                wire:model="nuevoDocumento"
                                placeholder="Ej. 1039284102"
                                class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-sm focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Celular</label>
                            <input
                                type="text"
                                wire:model="nuevoCelular"
                                placeholder="Ej. 3124567890"
                                class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-sm focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                        </div>

                        @if ($cobrosActivo)
                            <div>
                                <label class="block text-xs font-semibold text-slate-700">Estado de matrícula</label>
                                <select
                                    wire:model="nuevoEstadoMatricula"
                                    class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-2.5 text-sm focus:border-[#2563EB] focus:outline-none"
                                >
                                    <option value="{{ DocenteEstudiante::ESTADO_SIN_MATRICULA }}">Sin matrícula</option>
                                    <option value="{{ DocenteEstudiante::ESTADO_PREINSCRITO }}">Preinscrito</option>
                                    <option value="{{ DocenteEstudiante::ESTADO_MATRICULADO }}">Matriculado</option>
                                    <option value="{{ DocenteEstudiante::ESTADO_EGRESADO }}">Egresado</option>
                                    <option value="{{ DocenteEstudiante::ESTADO_RETIRADO }}">Retirado</option>
                                </select>
                            </div>
                        @endif
                    </div>

                    @if ($cobrosActivo)
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-semibold text-slate-700">Programa</label>
                                <select
                                    wire:model="nuevoProgramaId"
                                    class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-2.5 text-sm focus:border-[#2563EB] focus:outline-none"
                                >
                                    <option value="">Seleccionar programa...</option>
                                    @foreach ($programasFiltro as $prog)
                                        <option value="{{ $prog['id'] }}">{{ $prog['nombre'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700">Semestre que cursa</label>
                                <div class="mt-1 flex h-9 items-center rounded-xl border border-slate-200 bg-slate-50 px-3 text-[11px] font-medium text-slate-500">
                                    Vía Matrícula
                                </div>
                                <p class="mt-0.5 text-[10px] text-slate-400">Se asigna al matricular en Cobros y Pagos</p>
                            </div>
                        </div>
                    @elseif (count($asignaturasFiltro) > 0)
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Inscribir en asignaturas (opcional)</label>
                            <div class="mt-1.5 max-h-32 space-y-1 overflow-y-auto rounded-xl border border-slate-200 p-2.5">
                                @foreach ($asignaturasFiltro as $asig)
                                    @if ($asig['editable'])
                                        <label class="flex items-center gap-2 text-xs text-slate-700">
                                            <input type="checkbox" wire:model="nuevoGrupoIds" value="{{ $asig['id'] }}" class="rounded border-slate-300 text-[#2563EB]">
                                            <span>{{ $asig['nombre'] }} <span class="text-slate-400">({{ $asig['ciclo'] }})</span></span>
                                        </label>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="flex justify-end gap-2.5 border-t border-slate-100 pt-3.5">
                        <button
                            type="button"
                            wire:click="cerrarModalCrear"
                            class="h-9 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            class="h-9 rounded-xl bg-[#2563EB] px-4 text-xs font-semibold text-white hover:bg-blue-700"
                        >
                            Guardar estudiante
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- =========================================================
         MODAL: EDITAR ESTUDIANTE
    ========================================================== --}}
    @if ($modalEditarAbierto)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-[1px]">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Editar datos</h2>
                        <p class="text-xs text-slate-500">{{ $editarEstudianteNombre }}</p>
                    </div>
                    <button
                        type="button"
                        wire:click="cerrarModalEditar"
                        class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                    >
                        &times;
                    </button>
                </div>

                <form wire:submit.prevent="guardarEdicionEstudiante" class="space-y-3.5 px-5 py-4">
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Tipo doc.</label>
                            <select
                                wire:model="editarTipoDocumento"
                                class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-2.5 text-sm focus:border-[#2563EB] focus:outline-none"
                            >
                                <option value="CC">CC</option>
                                <option value="TI">TI</option>
                                <option value="CE">CE</option>
                                <option value="PAS">PAS</option>
                                <option value="RC">RC</option>
                            </select>
                        </div>
                        <div class="col-span-2">
                            <label class="block text-xs font-semibold text-slate-700">Documento de identidad</label>
                            <input
                                type="text"
                                wire:model="editarDocumento"
                                class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-sm focus:border-[#2563EB] focus:outline-none"
                            >
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Celular</label>
                        <input
                            type="text"
                            wire:model="editarCelular"
                            class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-sm focus:border-[#2563EB] focus:outline-none"
                        >
                    </div>

                    @if ($cobrosActivo)
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Estado de matrícula</label>
                            <select
                                wire:model="editarEstadoMatricula"
                                class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-2.5 text-sm focus:border-[#2563EB] focus:outline-none"
                            >
                                <option value="{{ DocenteEstudiante::ESTADO_MATRICULADO }}">Matriculado</option>
                                <option value="{{ DocenteEstudiante::ESTADO_SIN_MATRICULA }}">Sin matrícula</option>
                                <option value="{{ DocenteEstudiante::ESTADO_PREINSCRITO }}">Preinscrito</option>
                                <option value="{{ DocenteEstudiante::ESTADO_EGRESADO }}">Egresado</option>
                                <option value="{{ DocenteEstudiante::ESTADO_RETIRADO }}">Retirado</option>
                            </select>
                        </div>

                        <div class="grid grid-cols-3 gap-3">
                            <div class="col-span-2">
                                <label class="block text-xs font-semibold text-slate-700">Programa</label>
                                <select
                                    wire:model="editarProgramaId"
                                    class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-2.5 text-sm focus:border-[#2563EB] focus:outline-none"
                                >
                                    <option value="">Sin programa</option>
                                    @foreach ($programasFiltro as $prog)
                                        <option value="{{ $prog['id'] }}">{{ $prog['nombre'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700">Semestre que cursa</label>
                                <div class="mt-1 flex h-9 items-center rounded-xl border border-slate-200 bg-slate-50 px-2.5 text-xs font-semibold text-slate-700">
                                    {{ $editarSemestreEtiqueta !== '' ? $editarSemestreEtiqueta : 'Sin asignar' }}
                                </div>
                                <p class="mt-0.5 text-[10px] leading-tight text-slate-400">Solo se cambia desde Matrícula</p>
                            </div>
                        </div>
                    @endif

                    <div class="flex justify-end gap-2.5 border-t border-slate-100 pt-3.5">
                        <button
                            type="button"
                            wire:click="cerrarModalEditar"
                            class="h-9 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            class="h-9 rounded-xl bg-[#2563EB] px-4 text-xs font-semibold text-white hover:bg-blue-700"
                        >
                            Guardar cambios
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- =========================================================
         MODAL: IMPORTAR DESDE EXCEL (CON ASISTENCIA IA / ESTÁNDAR)
    ========================================================== --}}
    @if ($modalImportarAbierto)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-[1px]">
            <div class="flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h2 class="flex items-center gap-2 text-base font-bold text-slate-900">
                            <span>Importar estudiantes desde Excel</span>
                            @if ($puedeUsarIa)
                                <span class="rounded-full bg-violet-100 px-2 py-0.5 text-[11px] font-bold text-violet-700">Asistida con IA</span>
                            @else
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">Importación estándar</span>
                            @endif
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            @if ($puedeUsarIa)
                                La IA alineará automáticamente los encabezados de tu archivo aunque tengan nombres distintos.
                            @else
                                Sube un archivo .xlsx o .csv con las columnas de la plantilla. (La asistencia con IA está disponible en planes Pro/Premium).
                            @endif
                        </p>
                    </div>
                    <button
                        type="button"
                        wire:click="cerrarModalImportar"
                        class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                    >
                        &times;
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto px-6 py-5">
                    @if (! $importacionAnalizada)
                        <div class="space-y-4">
                            <div class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center">
                                <svg class="mx-auto h-10 w-10 text-violet-500" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0 0l-4-4m4 4l4-4" />
                                </svg>
                                <p class="mt-2 text-sm font-semibold text-slate-800">Selecciona tu archivo Excel (.xlsx) o CSV (.csv)</p>
                                <p class="mt-1 text-xs text-slate-500">Máximo 5 MB y hasta 1.000 filas por importación.</p>

                                <input
                                    type="file"
                                    wire:model="archivoImportacion"
                                    accept=".xlsx,.csv,.txt"
                                    class="mx-auto mt-4 block text-xs text-slate-600 file:mr-3 file:rounded-xl file:border-0 file:bg-violet-600 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-violet-700"
                                >
                                @error('archivoImportacion')
                                    <p class="mt-2 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs">
                                <span class="text-slate-600">¿No tienes un archivo listo? Descarga la plantilla con las columnas recomendadas.</span>
                                <a
                                    href="{{ route('docente.estudiantes.plantilla') }}"
                                    class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3 font-semibold text-[#2563EB] hover:bg-blue-100"
                                >
                                    Descargar plantilla .xlsx
                                </a>
                            </div>
                        </div>
                    @else
                        <div class="space-y-4">
                            @if ($importacionAviso)
                                <div class="rounded-xl border px-4 py-3 text-xs {{ $importacionUsadaIa ? 'border-violet-200 bg-violet-50 text-violet-800' : ($importacionFallbackIa ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-slate-200 bg-slate-50 text-slate-700') }}">
                                    <p class="font-semibold">{{ $importacionAviso }}</p>
                                    @if ($importacionAdvertencias !== [])
                                        <ul class="mt-1 list-disc pl-4">
                                            @foreach ($importacionAdvertencias as $adv)
                                                <li>{{ $adv }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            @endif

                            {{-- Resumen conteos --}}
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-center">
                                    <p class="text-lg font-bold text-slate-900">{{ $importacionResumen['total'] ?? 0 }}</p>
                                    <p class="text-[11px] text-slate-500">Total filas</p>
                                </div>
                                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-center">
                                    <p class="text-lg font-bold text-emerald-700">{{ $importacionResumen['nuevos'] ?? 0 }}</p>
                                    <p class="text-[11px] text-emerald-600">Nuevos</p>
                                </div>
                                <div class="rounded-xl border border-blue-200 bg-blue-50 p-3 text-center">
                                    <p class="text-lg font-bold text-blue-700">{{ $importacionResumen['existentes'] ?? 0 }}</p>
                                    <p class="text-[11px] text-blue-600">Existentes</p>
                                </div>
                                <div class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-center">
                                    <p class="text-lg font-bold text-rose-700">{{ $importacionResumen['errores'] ?? 0 }}</p>
                                    <p class="text-[11px] text-rose-600">Con error</p>
                                </div>
                            </div>

                            {{-- Vista previa de filas --}}
                            <div class="overflow-x-auto rounded-xl border border-slate-200">
                                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                                    <thead class="bg-slate-50 text-[11px] font-semibold text-slate-500">
                                        <tr>
                                            <th class="px-3 py-2">#</th>
                                            <th class="px-3 py-2">Nombre</th>
                                            <th class="px-3 py-2">Correo</th>
                                            <th class="px-3 py-2">Documento</th>
                                            <th class="px-3 py-2">Celular</th>
                                            <th class="px-3 py-2">Estado</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach (array_slice($importacionFilas, 0, 50) as $fila)
                                            <tr>
                                                <td class="px-3 py-2 text-slate-400">{{ $fila['fila_numero'] }}</td>
                                                <td class="px-3 py-2 font-medium text-slate-800">{{ $fila['nombre'] !== '' ? $fila['nombre'] : '—' }}</td>
                                                <td class="px-3 py-2 text-slate-600">{{ $fila['correo'] !== '' ? $fila['correo'] : '—' }}</td>
                                                <td class="px-3 py-2 text-slate-600">{{ $fila['documento_identidad'] ? (($fila['tipo_documento'] ?? 'CC').' '.$fila['documento_identidad']) : '—' }}</td>
                                                <td class="px-3 py-2 text-slate-600">{{ $fila['celular'] ?? '—' }}</td>
                                                <td class="px-3 py-2">
                                                    @if ($fila['estado'] === 'nuevo')
                                                        <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">Nuevo</span>
                                                    @elseif ($fila['estado'] === 'existente')
                                                        <span class="rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-semibold text-blue-700">Vincular</span>
                                                    @else
                                                        <span class="rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-semibold text-rose-700" title="{{ $fila['mensaje'] }}">Error</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-6 py-3.5">
                    @if ($importacionAnalizada)
                        <button
                            type="button"
                            wire:click="reiniciarAnalisisImportacion"
                            class="h-9 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Cambiar archivo
                        </button>
                    @else
                        <div></div>
                    @endif

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            wire:click="cerrarModalImportar"
                            class="h-9 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Cancelar
                        </button>

                        @if (! $importacionAnalizada)
                            <button
                                type="button"
                                wire:click="analizarArchivoImportacion"
                                wire:loading.attr="disabled"
                                class="h-9 rounded-xl bg-violet-600 px-4 text-xs font-semibold text-white hover:bg-violet-700 disabled:opacity-60"
                            >
                                <span wire:loading.remove wire:target="analizarArchivoImportacion">
                                    {{ $puedeUsarIa ? 'Analizar con IA' : 'Analizar archivo' }}
                                </span>
                                <span wire:loading wire:target="analizarArchivoImportacion">Analizando...</span>
                            </button>
                        @else
                            <button
                                type="button"
                                wire:click="confirmarImportacionExcel"
                                wire:loading.attr="disabled"
                                @disabled(($importacionResumen['nuevos'] ?? 0) + ($importacionResumen['existentes'] ?? 0) === 0)
                                class="h-9 rounded-xl bg-[#2563EB] px-4 text-xs font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                            >
                                Confirmar importación ({{ ($importacionResumen['nuevos'] ?? 0) + ($importacionResumen['existentes'] ?? 0) }})
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
