<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Aula Digital - Panel Docente</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-slate-50 text-slate-800 antialiased">

    <div id="docente-shell" data-asistente-modo="minimizado" class="sidebar-shell flex min-h-screen">
        <script>
            (function () {
                var shell = document.getElementById('docente-shell');
                if (!shell) return;

                if (localStorage.getItem('portal_estudio_sidebar_docente') === '1') {
                    shell.dataset.minimizado = 'true';
                }

                var modoIa = localStorage.getItem('portal_estudio_ia_vista_modo');
                if (modoIa !== 'minimizado' && modoIa !== 'flotante' && modoIa !== 'maximizado') {
                    modoIa = 'minimizado';
                }
                shell.dataset.asistenteModo = modoIa;

                var anchoIa = parseInt(localStorage.getItem('portal_estudio_ia_panel_ancho') || '400', 10);
                if (!isNaN(anchoIa)) {
                    anchoIa = Math.min(560, Math.max(340, anchoIa));
                    shell.style.setProperty('--ia-panel-ancho', anchoIa + 'px');
                }
            })();
        </script>

        {{-- =========================================================
             SIDEBAR MINIMALISTA COLAPSABLE
        ========================================================== --}}
        <aside class="sidebar-aside sticky top-0 z-20 flex h-screen shrink-0 flex-col border-r border-slate-200/80 bg-white text-slate-700 select-none">

            {{-- Logo + botón minimizar/expandir --}}
            <div class="sidebar-header flex h-20 shrink-0 items-center justify-between gap-2 px-4">
                <div class="flex min-w-0 items-center gap-3">
                    <a
                        href="{{ route('docente.dashboard') }}"
                        title="Aula Digital"
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-600 text-white shadow-sm transition hover:bg-blue-700"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3L2 8l10 5 10-5-10-5z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 10.5V16c0 1.66 2.69 3 6 3s6-1.34 6-3v-5.5" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M22 10v5" />
                        </svg>
                    </a>

                    <div class="sidebar-brand-text min-w-0 overflow-hidden">
                        <div class="truncate text-base font-bold tracking-tight text-slate-900">
                            Aula Digital
                        </div>

                        <div class="truncate text-xs text-slate-400">
                            Panel Docente
                        </div>
                    </div>
                </div>

                <button
                    type="button"
                    id="btn-toggle-sidebar-docente"
                    onclick="window.toggleSidebarDocente && window.toggleSidebarDocente()"
                    title="Minimizar menú"
                    aria-label="Minimizar o expandir menú"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                >
                    <svg class="sidebar-toggle-icon-collapse h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <rect x="3" y="4" width="18" height="16" rx="2" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 4v16M15 10l-2 2 2 2" />
                    </svg>
                    <svg class="sidebar-toggle-icon-expand h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <rect x="3" y="4" width="18" height="16" rx="2" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 4v16M13 10l2 2-2 2" />
                    </svg>
                </button>
            </div>

            {{-- Navegación --}}
            <nav
                class="sidebar-nav flex-1 space-y-1 overflow-x-hidden overflow-y-auto px-3 py-2"
                x-data="{
                    secciones: { principal: true, gestion_academica: true, configuracion: true },
                    init() {
                        try {
                            const guardado = JSON.parse(localStorage.getItem('portal_estudio_sidebar_docente_secciones') || '{}');
                            if (guardado && typeof guardado === 'object') {
                                this.secciones.principal = guardado.principal !== false;
                                this.secciones.gestion_academica = guardado.gestion_academica !== false;
                                this.secciones.configuracion = guardado.configuracion !== false;
                            }
                        } catch (e) {}
                    },
                    alternarSeccion(clave) {
                        this.secciones[clave] = ! this.secciones[clave];
                        try {
                            localStorage.setItem('portal_estudio_sidebar_docente_secciones', JSON.stringify(this.secciones));
                        } catch (e) {}
                    }
                }"
            >

                @php
                    $docente = auth()->user()?->docente;

                    $candidatoGrupoNavId = request()->route('grupoId')
                        ?? session('docente_ultimo_grupo');

                    $periodoFiltroNavId = session('docente_filtro_periodo_id');
                    $filtrarPorPeriodoNav = is_numeric($periodoFiltroNavId)
                        && (int) $periodoFiltroNavId > 0
                        && \App\Models\Grupo::columnaPeriodoDisponible();

                    /*
                     * Solo se usa el grupo de la sesión si pertenece al docente.
                     * Si el componente de la página ya cargó los grupos del docente
                     * en memoria, se resuelve sin una consulta SQL adicional.
                     */
                    $grupoNavSinGruposEnPeriodo = false;

                    if ($docente && $docente->relationLoaded('grupos')) {
                        $gruposNav = $docente->getRelation('grupos');
                        $gruposDelPeriodoNav = $filtrarPorPeriodoNav
                            ? $gruposNav->where('periodo_id', (int) $periodoFiltroNavId)->values()
                            : $gruposNav;

                        if ($filtrarPorPeriodoNav && $gruposDelPeriodoNav->isEmpty()) {
                            $grupoNavId = null;
                            $grupoNavSinGruposEnPeriodo = true;
                        } else {
                            $grupoNavId = is_numeric($candidatoGrupoNavId)
                                && $gruposDelPeriodoNav->contains('id', (int) $candidatoGrupoNavId)
                                ? (int) $candidatoGrupoNavId
                                : null;

                            if (!$grupoNavId && $gruposDelPeriodoNav->isNotEmpty()) {
                                $grupoNavId = $gruposDelPeriodoNav
                                    ->sort(function ($a, $b) {
                                        return [$b->anio, $a->semestre, $a->id]
                                            <=> [$a->anio, $b->semestre, $b->id];
                                    })
                                    ->first()?->id;
                            }
                        }
                    } else {
                        $grupoNavId = $docente
                            ? \App\Services\ContextoPeriodoDocenteService::resolverGrupoNavIdDocente(
                                $docente,
                                $candidatoGrupoNavId,
                                is_numeric($periodoFiltroNavId) ? (int) $periodoFiltroNavId : null,
                                $filtrarPorPeriodoNav
                            )
                            : null;

                        if (!$grupoNavId && $filtrarPorPeriodoNav) {
                            $grupoNavSinGruposEnPeriodo = true;
                        }
                    }

                    $rutaNotasNav = $grupoNavId
                        ? route('docente.grupo.notas', $grupoNavId)
                        : route('docente.notas');
                    $rutaAsistenciaNav = $grupoNavId
                        ? route('docente.grupo.asistencia', $grupoNavId)
                        : route('docente.asistencia');
                    $rutaHistorialNav = $grupoNavId
                        ? route('docente.grupo.asistencia.historial', $grupoNavId)
                        : route('docente.asistencia.historial');
                @endphp

                <button
                    type="button"
                    @click="alternarSeccion('principal')"
                    :aria-expanded="secciones.principal ? 'true' : 'false'"
                    class="sidebar-section-title group flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400 transition hover:bg-slate-100/80 hover:text-slate-600"
                >
                    <span>Principal</span>
                    <svg
                        class="h-3.5 w-3.5 shrink-0 text-slate-400 transition-transform duration-200 group-hover:text-slate-600"
                        :class="secciones.principal ? 'rotate-0' : '-rotate-90'"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        viewBox="0 0 24 24"
                        aria-hidden="true"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6" />
                    </svg>
                </button>

                <div class="sidebar-section-items space-y-1" x-show="secciones.principal" x-transition.opacity.duration.150ms>

                @php
                    $cobrosModuloActivoNav = $docente
                        ? \App\Services\CobrosService::moduloActivoParaDocente((int) $docente->id)
                        : false;
                @endphp

                {{-- Dashboard --}}
                <a href="{{ route('docente.dashboard') }}"
                   title="Dashboard"
                   class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                          {{ request()->routeIs('docente.dashboard')
                              ? 'bg-blue-50 text-blue-600'
                              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6.5h-5V21H4a1 1 0 01-1-1v-9.5z" />
                    </svg>
                    <span class="sidebar-label truncate">Dashboard</span>
                </a>

                {{-- Programas --}}
                <a href="{{ route('docente.programas') }}"
                   title="{{ $cobrosModuloActivoNav ? 'Programas' : 'Programas (inactivo: activa Cobros y Pagos)' }}"
                   class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                          {{ request()->routeIs('docente.programas*')
                              ? 'bg-blue-50 text-blue-600'
                              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}
                          {{ ! $cobrosModuloActivoNav ? 'opacity-60' : '' }}">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <rect x="3" y="7" width="18" height="13" rx="2" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V5a2 2 0 012-2h4a2 2 0 012 2v2M3 12h18" />
                    </svg>
                    <span class="sidebar-label truncate">Programas</span>
                    @if (! $cobrosModuloActivoNav)
                        <span class="sidebar-badge-pill ml-auto rounded-full bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-500">
                            Inactivo
                        </span>
                    @endif
                </a>

                {{-- Asignaturas (ruta docente.grupos) --}}
                <a href="{{ route('docente.grupos') }}"
                   title="Asignaturas"
                   class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                          {{ request()->routeIs('docente.grupos')
                              ? 'bg-blue-50 text-blue-600'
                              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.5C10.4 5.3 8.2 4.8 5.5 5c-.8.06-1.5.72-1.5 1.52v10.96c0 .84.72 1.5 1.56 1.44 2.4-.17 4.46.34 6.44 1.58m0-14c1.6-1.2 3.8-1.7 6.5-1.5.8.06 1.5.72 1.5 1.52v10.96c0 .84-.72 1.5-1.56 1.44-2.4-.17-4.46.34-6.44 1.58m0-14v14" />
                    </svg>
                    <span class="sidebar-label truncate">Asignaturas</span>
                </a>

                {{-- Notas --}}
                <a href="{{ $rutaNotasNav }}"
                   title="Notas"
                   class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                          {{ request()->routeIs('docente.grupo.notas', 'docente.notas')
                              ? 'bg-blue-50 text-blue-600'
                              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 4.5l3 3L8 19l-4 1 1-4L16.5 4.5z" />
                    </svg>
                    <span class="sidebar-label truncate">Notas</span>
                </a>

                {{-- Tomar asistencia --}}
                <a href="{{ $rutaAsistenciaNav }}"
                   title="Tomar asistencia"
                   class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                          {{ request()->routeIs('docente.grupo.asistencia', 'docente.asistencia')
                              ? 'bg-blue-50 text-blue-600'
                              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 7.5l2 2 3.5-3.5M13 8h7M4.5 15.5l2 2 3.5-3.5M13 16h7" />
                    </svg>
                    <span class="sidebar-label truncate">Tomar asistencia</span>
                </a>

                {{-- Estudiantes --}}
                <a href="{{ route('docente.estudiantes') }}"
                   title="Estudiantes"
                   class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                          {{ request()->routeIs('docente.estudiantes*')
                              ? 'bg-blue-50 text-blue-600'
                              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 19v-1a4 4 0 00-4-4H7a4 4 0 00-4 4v1" />
                        <circle cx="9.5" cy="7.5" r="3.25" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 19v-1a3.5 3.5 0 00-2.6-3.38M15.5 4.4a3.25 3.25 0 010 6.2" />
                    </svg>
                    <span class="sidebar-label truncate">Estudiantes</span>
                </a>

                {{-- Actividades --}}
                <a href="{{ route('docente.actividades') }}"
                   title="Actividades"
                   class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                          {{ request()->routeIs('docente.actividades') || request()->routeIs('docente.grupo.actividades')
                              ? 'bg-blue-50 text-blue-600'
                              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2" />
                        <rect x="9" y="3" width="6" height="4" rx="1" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 14l1.8 1.8 3.7-3.8" />
                    </svg>
                    <span class="sidebar-label truncate">Actividades</span>
                </a>

                {{-- Quiz / Parciales --}}
                <a href="{{ route('docente.quizzes') }}"
                   title="Quiz / Parciales"
                   class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                          {{ request()->routeIs('docente.quizzes') || request()->routeIs('docente.quizzes.revision')
                              ? 'bg-blue-50 text-blue-600'
                              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v11a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14 3v5h5M9 13h6M9 17h4" />
                    </svg>
                    <span class="sidebar-label truncate">Quiz / Parciales</span>
                </a>

                {{-- Sub-enlace Monitoreo --}}
                <div class="sidebar-subwrap ml-5 border-l border-slate-200 pl-3">
                    <a href="{{ route('docente.quizzes.monitoreo') }}"
                       title="Monitoreo"
                       class="sidebar-item relative flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium transition
                              {{ request()->routeIs('docente.quizzes.monitoreo*')
                                  ? 'bg-blue-50 text-blue-600'
                                  : 'text-slate-500 hover:bg-slate-100 hover:text-slate-900' }}">
                        <span class="relative flex h-5 w-5 shrink-0 items-center justify-center">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 12h4l2.5-6 5 12 2.5-6H21" />
                            </svg>
                            <span class="absolute -right-0.5 -top-0.5 h-1.5 w-1.5 rounded-full {{ request()->routeIs('docente.quizzes.monitoreo*') ? 'bg-blue-600' : 'bg-emerald-500' }}"></span>
                        </span>
                        <span class="sidebar-label truncate">Monitoreo</span>
                    </a>
                </div>

                {{-- Historial --}}
                <a href="{{ $rutaHistorialNav }}"
                   title="Historial"
                   class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                          {{ request()->routeIs('docente.grupo.asistencia.historial', 'docente.asistencia.historial')
                              ? 'bg-blue-50 text-blue-600'
                              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 2.5" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.5 12a8.5 8.5 0 102.2-5.7L3.5 8.5M3.5 4.5v4h4" />
                    </svg>
                    <span class="sidebar-label truncate">Historial</span>
                </a>

                {{-- Guías de Estudio --}}
                <a href="{{ route('docente.guias-estudio') }}"
                   title="Guías de Estudio"
                   class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                          {{ request()->routeIs('docente.guias-estudio*')
                              ? 'bg-blue-50 text-blue-600'
                              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 4h11a2 2 0 012 2v13a1 1 0 01-1 1H7a2 2 0 01-2-2V5a1 1 0 011-1z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 17h14" />
                    </svg>
                    <span class="sidebar-label truncate">Guías de Estudio</span>
                </a>

                {{-- Calendario --}}
                <a href="{{ route('docente.calendario') }}"
                   title="Calendario"
                   class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                          {{ request()->routeIs('docente.calendario*')
                              ? 'bg-blue-50 text-blue-600'
                              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <rect x="3.5" y="5" width="17" height="15.5" rx="2" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 3v4M16 3v4M3.5 10h17" />
                    </svg>
                    <span class="sidebar-label truncate">Calendario</span>
                </a>

                </div>

                <button
                    type="button"
                    @click="alternarSeccion('gestion_academica')"
                    :aria-expanded="secciones.gestion_academica ? 'true' : 'false'"
                    class="sidebar-section-title group mt-3 flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400 transition hover:bg-slate-100/80 hover:text-slate-600"
                >
                    <span>Gestión académica</span>
                    <svg
                        class="h-3.5 w-3.5 shrink-0 text-slate-400 transition-transform duration-200 group-hover:text-slate-600"
                        :class="secciones.gestion_academica ? 'rotate-0' : '-rotate-90'"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        viewBox="0 0 24 24"
                        aria-hidden="true"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6" />
                    </svg>
                </button>

                <div class="sidebar-section-items space-y-1" x-show="secciones.gestion_academica" x-transition.opacity.duration.150ms>

                @php
                    $reportesPendientesDocente = $docente
                        ? \App\Services\ReporteEstudianteService::contarPendientesDocente((int) $docente->id)
                        : 0;
                @endphp

                {{-- Reportes --}}
                <a href="{{ route('docente.reportes') }}"
                   title="Reportes"
                   x-data="{ conteo: {{ $reportesPendientesDocente }} }"
                   @reportes-docente-badge-actualizado.window="const c = $event.detail?.conteo ?? $event.detail?.[0]?.conteo; if (typeof c === 'number') conteo = c"
                   class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                          {{ request()->routeIs('docente.reportes*')
                              ? 'bg-blue-50 text-blue-600'
                              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <span class="relative flex h-5 w-5 shrink-0 items-center justify-center">
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 19h16M7 16v-5M12 16V8M17 16v-3" />
                        </svg>
                        <span
                            x-show="conteo > 0"
                            @if ($reportesPendientesDocente <= 0) x-cloak @endif
                            class="sidebar-badge-dot absolute -right-0.5 -top-0.5 h-2 w-2 rounded-full bg-blue-600 ring-2 ring-white"
                            aria-hidden="true"
                        ></span>
                    </span>
                    <span class="sidebar-label truncate">Reportes</span>
                    <span
                        x-show="conteo > 0"
                        @if ($reportesPendientesDocente <= 0) x-cloak @endif
                        class="sidebar-badge-pill ml-auto inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-blue-600 px-1.5 text-[11px] font-bold text-white"
                        x-text="conteo > 99 ? '99+' : conteo"
                    >{{ $reportesPendientesDocente > 0 ? ($reportesPendientesDocente > 99 ? '99+' : $reportesPendientesDocente) : '' }}</span>
                </a>

                @php
                    $cobrosMoraDocente = $docente
                        ? \App\Services\CobrosService::contarMoraDocente((int) $docente->id)
                        : 0;
                @endphp

                {{-- Cobros y Pagos --}}
                <a href="{{ route('docente.cobros-pagos') }}"
                   title="Cobros y Pagos"
                   x-data="{ conteo: {{ $cobrosMoraDocente }} }"
                   @cobros-docente-badge-actualizado.window="const c = $event.detail?.conteo ?? $event.detail?.[0]?.conteo; if (typeof c === 'number') conteo = c"
                   class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                          {{ request()->routeIs('docente.cobros-pagos') || request()->routeIs('docente.cobros.recibo.*') || request()->routeIs('docente.cobros.soporte.*')
                              ? 'bg-blue-50 text-blue-600'
                              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <span class="relative flex h-5 w-5 shrink-0 items-center justify-center">
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                            <rect x="2.5" y="5.5" width="19" height="13" rx="2" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.5 10h19M7 14.5h3" />
                        </svg>
                        <span
                            x-show="conteo > 0"
                            @if ($cobrosMoraDocente <= 0) x-cloak @endif
                            class="sidebar-badge-dot absolute -right-0.5 -top-0.5 h-2 w-2 rounded-full bg-amber-500 ring-2 ring-white"
                            aria-hidden="true"
                        ></span>
                    </span>
                    <span class="sidebar-label truncate">Cobros y Pagos</span>
                    <span
                        x-show="conteo > 0"
                        @if ($cobrosMoraDocente <= 0) x-cloak @endif
                        class="sidebar-badge-pill ml-auto inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-amber-100 px-1.5 text-[11px] font-bold text-amber-800"
                        x-text="conteo > 99 ? '99+' : conteo"
                    >{{ $cobrosMoraDocente > 0 ? ($cobrosMoraDocente > 99 ? '99+' : $cobrosMoraDocente) : '' }}</span>
                </a>

                {{-- Sub-enlace Análisis y Control --}}
                <div class="sidebar-subwrap ml-5 border-l border-slate-200 pl-3">
                    <a href="{{ route('docente.cobros.analisis') }}"
                       title="{{ $cobrosModuloActivoNav ? 'Análisis y Control' : 'Análisis y Control (inactivo: activa Cobros y Pagos)' }}"
                       class="sidebar-item relative flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium transition
                              {{ request()->routeIs('docente.cobros.analisis*')
                                  ? 'bg-blue-50 text-blue-600'
                                  : 'text-slate-500 hover:bg-slate-100 hover:text-slate-900' }}
                              {{ ! $cobrosModuloActivoNav ? 'opacity-60' : '' }}">
                        <span class="relative flex h-5 w-5 shrink-0 items-center justify-center">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 17l6-6 4 4 8-8" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 7h6v6" />
                            </svg>
                        </span>
                        <span class="sidebar-label truncate">Análisis y Control</span>
                        @if (! $cobrosModuloActivoNav)
                            <span class="sidebar-badge-pill ml-auto rounded-full bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-500">
                                Inactivo
                            </span>
                        @endif
                    </a>
                </div>

                </div>

                <button
                    type="button"
                    @click="alternarSeccion('configuracion')"
                    :aria-expanded="secciones.configuracion ? 'true' : 'false'"
                    class="sidebar-section-title group mt-3 flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400 transition hover:bg-slate-100/80 hover:text-slate-600"
                >
                    <span>Configuración</span>
                    <svg
                        class="h-3.5 w-3.5 shrink-0 text-slate-400 transition-transform duration-200 group-hover:text-slate-600"
                        :class="secciones.configuracion ? 'rotate-0' : '-rotate-90'"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        viewBox="0 0 24 24"
                        aria-hidden="true"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6" />
                    </svg>
                </button>

                <div class="sidebar-section-items space-y-1" x-show="secciones.configuracion" x-transition.opacity.duration.150ms>

                {{-- Configuración de Períodos --}}
                <a href="{{ route('docente.configuracion.periodos') }}"
                   title="Configuración de Períodos"
                   class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                          {{ request()->routeIs('docente.configuracion.periodos*')
                              ? 'bg-blue-50 text-blue-600'
                              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <rect x="3.5" y="5" width="17" height="15.5" rx="2" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 3v4M16 3v4M3.5 10h17M8.5 14h3M8.5 17h7" />
                    </svg>
                    <span class="sidebar-label truncate">Configuración de Períodos</span>
                </a>
                </div>

            </nav>

            {{-- Pie fijo: Perfil del docente y menú flotante de configuración --}}
            @php
                $usuarioDocenteLayout = auth()->user();
                $nombreDocenteLayout = $usuarioDocenteLayout?->name ?? 'Docente';
                $inicialDocenteLayout = strtoupper(substr($nombreDocenteLayout !== '' ? $nombreDocenteLayout : 'D', 0, 1));
                $planDocenteLayout = $usuarioDocenteLayout?->plan ?? 'Plan Premium';
                $avatarDocenteLayout = $usuarioDocenteLayout?->avatar ?? null;
                $configRutaActiva = request()->routeIs('docente.configuracion*');
                $configPonderacionesActiva = request()->routeIs('docente.configuracion');
                $configInasistenciasActiva = request()->routeIs('docente.configuracion.inasistencias*');
            @endphp
            <div
                class="sidebar-footer mt-auto shrink-0 border-t border-slate-100 px-3 py-3"
                x-data="{
                    menuConfigAbierto: false,
                    topPx: 0,
                    leftPx: 0,
                    alternarMenu(event) {
                        if (this.menuConfigAbierto) {
                            this.menuConfigAbierto = false;
                            return;
                        }

                        const aside = this.$el.closest('.sidebar-aside') || this.$el;
                        const asideRect = aside.getBoundingClientRect();
                        this.leftPx = Math.min(Math.round(asideRect.right + 10), Math.max(12, window.innerWidth - 268));
                        this.topPx = Math.round(asideRect.top);
                        this.menuConfigAbierto = true;
                    }
                }"
                @keydown.escape.window="menuConfigAbierto = false"
                @resize.window="menuConfigAbierto = false"
                @docente-sidebar-toggled.window="menuConfigAbierto = false"
            >
                <div class="sidebar-profile-row flex items-center justify-between gap-2.5">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <div class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-full bg-blue-50 font-bold text-blue-600 ring-1 ring-blue-100">
                            @if ($avatarDocenteLayout)
                                <img
                                    src="{{ $avatarDocenteLayout }}"
                                    alt="{{ $nombreDocenteLayout }}"
                                    class="h-full w-full object-cover"
                                >
                            @else
                                {{ $inicialDocenteLayout }}
                            @endif
                        </div>

                        <div class="sidebar-profile-text min-w-0 overflow-hidden">
                            <p class="truncate text-sm font-semibold text-slate-800">
                                {{ $nombreDocenteLayout }}
                            </p>
                            <p class="truncate text-[11px] text-slate-500">
                                Docente · {{ $planDocenteLayout }}
                            </p>
                        </div>
                    </div>

                    <button
                        id="btn-menu-configuracion-docente"
                        type="button"
                        title="Configuración"
                        aria-label="Abrir configuración"
                        :aria-expanded="menuConfigAbierto ? 'true' : 'false'"
                        @click.stop="alternarMenu($event)"
                        :class="menuConfigAbierto || {{ $configRutaActiva ? 'true' : 'false' }}
                            ? 'border-blue-200 bg-blue-50 text-blue-600'
                            : 'border-slate-200 bg-slate-50 text-slate-500 hover:border-slate-300 hover:bg-slate-100 hover:text-slate-800'"
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border transition"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                            <circle cx="12" cy="12" r="3" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 01-2.83 2.83l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09a1.65 1.65 0 00-1-1.51 1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06a1.65 1.65 0 00.33-1.82 1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09a1.65 1.65 0 001.51-1 1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06a1.65 1.65 0 001.82.33h.01a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51h.01a1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06a1.65 1.65 0 00-.33 1.82v.01a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z" />
                        </svg>
                    </button>
                </div>

                <template x-teleport="body">
                    <div
                        x-show="menuConfigAbierto"
                        x-cloak
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0 scale-95 translate-y-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100"
                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                        x-transition:leave-end="opacity-0 scale-95 translate-y-1"
                        @click.outside="menuConfigAbierto = false"
                        :style="{ left: leftPx + 'px', bottom: '16px' }"
                        role="menu"
                        aria-label="Menú de configuración"
                        class="fixed z-50 max-h-[calc(100vh-2rem)] w-64 overflow-y-auto rounded-2xl border border-slate-200 bg-white py-2 shadow-xl ring-1 ring-slate-900/5"
                    >
                        <p class="px-3.5 pb-1 pt-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                            Cuenta
                        </p>

                        <div class="space-y-0.5 px-1.5">
                            <a
                                href="{{ route('docente.configuracion.inasistencias') }}"
                                role="menuitem"
                                @click="menuConfigAbierto = false"
                                class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-xs transition {{ $configInasistenciasActiva ? 'bg-blue-50 font-semibold text-blue-700' : 'font-medium text-slate-700 hover:bg-slate-50 hover:text-slate-900' }}"
                            >
                                <svg class="h-4 w-4 shrink-0 {{ $configInasistenciasActiva ? 'text-blue-600' : 'text-slate-400' }}" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                                </svg>
                                <span class="leading-snug">Configuración de Inasistencias</span>
                                @if ($configInasistenciasActiva)
                                    <span class="ml-auto shrink-0 text-xs font-bold text-blue-600" aria-hidden="true">✓</span>
                                @endif
                            </a>

                            <a
                                href="#"
                                role="menuitem"
                                @click.prevent="menuConfigAbierto = false"
                                class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                            >
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 17l6-6 4 4 8-8M15 7h6v6" />
                                </svg>
                                <span class="leading-snug">Criterios de Riesgo Académico</span>
                            </a>

                            <a
                                href="#"
                                role="menuitem"
                                @click.prevent="menuConfigAbierto = false"
                                class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                            >
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                    <rect x="2.5" y="5.5" width="19" height="13" rx="2" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.5 10h19" />
                                </svg>
                                <span class="leading-snug">Gestionar suscripción</span>
                            </a>
                        </div>

                        <div class="my-1.5 border-t border-slate-100"></div>

                        <p class="px-3.5 pb-1 pt-0.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                            Preferencias
                        </p>

                        <div class="space-y-0.5 px-1.5">
                            <a
                                href="{{ route('docente.configuracion') }}"
                                role="menuitem"
                                @click="menuConfigAbierto = false"
                                class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-xs transition {{ $configPonderacionesActiva ? 'bg-blue-50 font-semibold text-blue-700' : 'font-medium text-slate-700 hover:bg-slate-50 hover:text-slate-900' }}"
                            >
                                <svg class="h-4 w-4 shrink-0 {{ $configPonderacionesActiva ? 'text-blue-600' : 'text-slate-400' }}" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v11a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M14 3v5h5M9 13h6M9 17h4" />
                                </svg>
                                <span class="leading-snug">Ponderaciones de notas</span>
                                @if ($configPonderacionesActiva)
                                    <span class="ml-auto shrink-0 text-xs font-bold text-blue-600" aria-hidden="true">✓</span>
                                @endif
                            </a>

                            <a
                                href="{{ route('docente.configuracion.inasistencias') . '#notificaciones-automaticas' }}"
                                role="menuitem"
                                @click="menuConfigAbierto = false"
                                class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                            >
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .53-.21 1.04-.6 1.4L4 17h5m6 0a3 3 0 11-6 0" />
                                </svg>
                                <span class="leading-snug">Notificaciones y Alertas por Faltas</span>
                            </a>

                            <a
                                href="#"
                                role="menuitem"
                                @click.prevent="menuConfigAbierto = false"
                                class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                            >
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                    <circle cx="12" cy="12" r="9" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v18M12 7.5a4.5 4.5 0 010 9" />
                                </svg>
                                <span class="leading-snug">Tema</span>
                                <span class="ml-auto text-sm leading-none text-slate-400" aria-hidden="true">›</span>
                            </a>

                            <a
                                href="#"
                                role="menuitem"
                                @click.prevent="menuConfigAbierto = false"
                                class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                            >
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h10M18 7h2M14 5v4M4 17h4M12 17h8M8 15v4M4 12h16" />
                                </svg>
                                <span class="leading-snug">Ajustes de tareas</span>
                            </a>

                            <a
                                href="{{ route('profile.edit') }}"
                                role="menuitem"
                                @click="menuConfigAbierto = false"
                                class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                            >
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                    <circle cx="12" cy="12" r="9" />
                                    <circle cx="12" cy="9.5" r="2.75" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 18.5c1.2-2.2 3-3.25 5-3.25s3.8 1.05 5 3.25" />
                                </svg>
                                <span class="leading-snug">Cuenta y Perfil</span>
                            </a>
                        </div>

                        <div class="my-1.5 border-t border-slate-100"></div>

                        <p class="px-3.5 pb-1 pt-0.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                            Datos y privacidad
                        </p>

                        <div class="space-y-0.5 px-1.5">
                            <a
                                href="#"
                                role="menuitem"
                                @click.prevent="menuConfigAbierto = false"
                                class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                            >
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 16l-4-4 4-4M3 12h14M17 8l4 4-4 4M21 12H7" />
                                </svg>
                                <span class="leading-snug">Importar / Exportar datos</span>
                            </a>

                            <a
                                href="#"
                                role="menuitem"
                                @click.prevent="menuConfigAbierto = false"
                                class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                            >
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71" />
                                </svg>
                                <span class="leading-snug">Enlaces públicos</span>
                            </a>

                            <a
                                href="#"
                                role="menuitem"
                                @click.prevent="menuConfigAbierto = false"
                                class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                            >
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                    <circle cx="12" cy="12" r="9" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 9a2.25 2.25 0 014.37.75c0 1.5-2.12 1.88-2.12 3.25M12 16.5h.01" />
                                </svg>
                                <span class="leading-snug">Ayuda y Soporte</span>
                                <span class="ml-auto text-sm leading-none text-slate-400" aria-hidden="true">›</span>
                            </a>
                        </div>

                        <div class="my-1.5 border-t border-slate-100"></div>

                        <form method="POST" action="{{ route('logout') }}" class="px-1.5">
                            @csrf

                            <button
                                type="submit"
                                role="menuitem"
                                class="flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-100 hover:text-slate-900"
                            >
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l5-5-5-5M15 12H3" />
                                </svg>
                                <span class="leading-snug">Cerrar sesión</span>
                            </button>
                        </form>
                    </div>
                </template>
            </div>

        </aside>


        {{-- =========================================================
             CONTENIDO PRINCIPAL (se ajusta automáticamente)
        ========================================================== --}}
        <div class="flex min-w-0 flex-1 flex-col">

            {{-- Barra superior --}}
            <header class="sticky top-0 z-40 flex h-20 items-center justify-between border-b border-slate-200/80 bg-white/95 px-6 backdrop-blur sm:px-8">

                <div>
                    <h2 class="text-lg font-semibold text-slate-800">
                        Panel Docente
                    </h2>

                    <p class="text-xs text-slate-500">
                        Gestión académica
                    </p>
                </div>

                {{-- Notificaciones y Usuario --}}
                <div class="flex items-center gap-4">

                    @if (auth()->check())
                        <livewire:calendario.notificaciones-calendario />
                    @endif

                    <div class="flex items-center gap-3">

                        <div class="text-right">
                            <p class="text-sm font-semibold text-slate-700">
                                {{ auth()->user()->name ?? 'Docente' }}
                            </p>

                            <p class="text-xs text-slate-500">
                                Docente
                            </p>
                        </div>

                        <div class="flex h-10 w-10 items-center justify-center rounded-full bg-blue-50 font-bold text-blue-600 ring-1 ring-blue-100">
                            {{ strtoupper(substr(auth()->user()->name ?? 'D', 0, 1)) }}
                        </div>

                    </div>

                </div>

            </header>

            {{-- Página --}}
            <main class="flex-1 p-6">

                {{ $slot ?? '' }}

                @yield('contenido')

            </main>

        </div>

        @if (auth()->user()?->docente)
            <livewire:docente.asistente-ia :grupo-contexto-id="is_numeric(request()->route('grupoId')) ? (int) request()->route('grupoId') : null" />
        @endif

    </div>

    <script>
        (function () {
            var KEY = 'portal_estudio_sidebar_docente';
            var IA_MODO_KEY = 'portal_estudio_ia_vista_modo';
            var IA_ANCHO_KEY = 'portal_estudio_ia_panel_ancho';

            function aplicarEstadoSidebarDocente() {
                var shell = document.getElementById('docente-shell');
                if (!shell) return;
                var minimizado = localStorage.getItem(KEY) === '1';
                shell.dataset.minimizado = minimizado ? 'true' : 'false';
                var btn = document.getElementById('btn-toggle-sidebar-docente');
                if (btn) {
                    btn.setAttribute('aria-expanded', minimizado ? 'false' : 'true');
                    btn.setAttribute('title', minimizado ? 'Expandir menú' : 'Minimizar menú');
                }
            }

            function aplicarEstadoAsistenteDocente() {
                var shell = document.getElementById('docente-shell');
                if (!shell) return;
                var modoIa = localStorage.getItem(IA_MODO_KEY);
                if (modoIa !== 'minimizado' && modoIa !== 'flotante' && modoIa !== 'maximizado') {
                    modoIa = 'minimizado';
                }
                shell.dataset.asistenteModo = modoIa;

                var anchoIa = parseInt(localStorage.getItem(IA_ANCHO_KEY) || '400', 10);
                if (!isNaN(anchoIa)) {
                    anchoIa = Math.min(560, Math.max(340, anchoIa));
                    shell.style.setProperty('--ia-panel-ancho', anchoIa + 'px');
                }
            }

            window.establecerSidebarDocente = function (minimizado) {
                localStorage.setItem(KEY, minimizado ? '1' : '0');
                aplicarEstadoSidebarDocente();
                window.dispatchEvent(new CustomEvent('docente-sidebar-toggled'));
            };

            window.toggleSidebarDocente = function () {
                var actual = localStorage.getItem(KEY) === '1';
                window.establecerSidebarDocente(!actual);
            };

            aplicarEstadoSidebarDocente();
            aplicarEstadoAsistenteDocente();
            document.addEventListener('livewire:navigated', function () {
                aplicarEstadoSidebarDocente();
                aplicarEstadoAsistenteDocente();
            });
        })();
    </script>

    @if (auth()->user()?->docente)
        <livewire:docente.notificaciones-monitoreo />
    @endif

</body>

</html>
