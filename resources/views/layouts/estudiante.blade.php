<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Aula Digital' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>

<body class="min-h-screen bg-slate-50 text-slate-800 antialiased">
<div id="estudiante-shell" class="sidebar-shell flex min-h-screen">
    @php
        $estudianteLayout = auth()->user()?->estudiante;
        $reportesNoLeidosEstudiante = $estudianteLayout
            ? \App\Services\ReporteDocenteService::contarTotalNotificacionesEstudiante((int) $estudianteLayout->id)
            : 0;
    @endphp
    <script>
        (function () {
            var shell = document.getElementById('estudiante-shell');
            if (shell && localStorage.getItem('portal_estudio_sidebar_estudiante') === '1') {
                shell.dataset.minimizado = 'true';
            }
        })();
    </script>

    {{-- SIDEBAR MINIMALISTA COLAPSABLE --}}
    <aside class="sidebar-aside sticky top-0 z-20 hidden h-screen shrink-0 flex-col border-r border-slate-200/80 bg-white text-slate-700 select-none md:flex">
        <div class="sidebar-header flex h-20 shrink-0 items-center justify-between gap-2 px-4">
            <div class="flex min-w-0 items-center gap-3">
                <a
                    href="{{ route('estudiante.dashboard') }}"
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
                    <div class="truncate text-base font-bold tracking-tight text-slate-900">Aula Digital</div>
                    <div class="truncate text-xs text-slate-400">Portal Estudio</div>
                </div>
            </div>

            <button
                type="button"
                id="btn-toggle-sidebar-estudiante"
                onclick="window.toggleSidebarEstudiante && window.toggleSidebarEstudiante()"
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

        <nav class="sidebar-nav flex-1 space-y-1 overflow-x-hidden overflow-y-auto px-3 py-2">
            <p class="sidebar-section-title px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                Principal
            </p>

            <a href="{{ route('estudiante.dashboard') }}"
               title="Inicio"
               class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
               {{ request()->routeIs('estudiante.dashboard')
                    ? 'bg-blue-50 text-blue-600'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6.5h-5V21H4a1 1 0 01-1-1v-9.5z" />
                </svg>
                <span class="sidebar-label truncate">Inicio</span>
            </a>

            <a href="{{ route('estudiante.notas') }}"
               title="Mis Notas"
               class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
               {{ request()->routeIs('estudiante.notas')
                    ? 'bg-blue-50 text-blue-600'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 4.5l3 3L8 19l-4 1 1-4L16.5 4.5z" />
                </svg>
                <span class="sidebar-label truncate">Mis Notas</span>
            </a>

            <a href="{{ route('estudiante.talleres') }}"
               title="Talleres"
               class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
               {{ request()->routeIs('estudiante.talleres')
                    ? 'bg-blue-50 text-blue-600'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2" />
                    <rect x="9" y="3" width="6" height="4" rx="1" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 14l1.8 1.8 3.7-3.8" />
                </svg>
                <span class="sidebar-label truncate">Talleres</span>
            </a>

            <a href="{{ route('estudiante.evaluaciones-digitales') }}"
               title="Evaluaciones"
               class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
               {{ request()->routeIs('estudiante.evaluaciones-digitales')
                    ? 'bg-blue-50 text-blue-600'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v11a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14 3v5h5M9 13h6M9 17h4" />
                </svg>
                <span class="sidebar-label truncate">Evaluaciones</span>
            </a>

            <a href="{{ route('estudiante.asistencia') }}"
               title="Asistencia"
               class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
               {{ request()->routeIs('estudiante.asistencia')
                    ? 'bg-blue-50 text-blue-600'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 7.5l2 2 3.5-3.5M13 8h7M4.5 15.5l2 2 3.5-3.5M13 16h7" />
                </svg>
                <span class="sidebar-label truncate">Asistencia</span>
            </a>

            <a href="#"
               title="Guías de Estudio"
               class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-900">
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 4h11a2 2 0 012 2v13a1 1 0 01-1 1H7a2 2 0 01-2-2V5a1 1 0 011-1z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 17h14" />
                </svg>
                <span class="sidebar-label truncate">Guías de Estudio</span>
            </a>

            <a href="{{ route('estudiante.calendario') }}"
               title="Calendario"
               class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
               {{ request()->routeIs('estudiante.calendario*')
                    ? 'bg-blue-50 text-blue-600'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <rect x="3.5" y="5" width="17" height="15.5" rx="2" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 3v4M16 3v4M3.5 10h17" />
                </svg>
                <span class="sidebar-label truncate">Calendario</span>
            </a>

            <a href="{{ route('estudiante.reportes') }}"
               title="Reportes"
               x-data="{ conteo: {{ $reportesNoLeidosEstudiante }} }"
               @reportes-badge-actualizado.window="const c = $event.detail?.conteo ?? $event.detail?.[0]?.conteo; if (typeof c === 'number') conteo = c"
               class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
               {{ request()->routeIs('estudiante.reportes*')
                    ? 'bg-blue-50 text-blue-600'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                <span class="relative flex h-5 w-5 shrink-0 items-center justify-center">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                    </svg>
                    <span
                        x-show="conteo > 0"
                        @if ($reportesNoLeidosEstudiante <= 0) x-cloak @endif
                        class="sidebar-badge-dot absolute -right-0.5 -top-0.5 h-2 w-2 rounded-full bg-blue-600 ring-2 ring-white"
                        aria-hidden="true"
                    ></span>
                </span>
                <span class="sidebar-label truncate">Reportes</span>
                <span
                    x-show="conteo > 0"
                    @if ($reportesNoLeidosEstudiante <= 0) x-cloak @endif
                    class="sidebar-badge-pill ml-auto inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-blue-600 px-1.5 text-[11px] font-bold text-white"
                    x-text="conteo > 99 ? '99+' : conteo"
                >{{ $reportesNoLeidosEstudiante > 0 ? ($reportesNoLeidosEstudiante > 99 ? '99+' : $reportesNoLeidosEstudiante) : '' }}</span>
            </a>

            <a href="#"
               title="Mensajes"
               class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-900">
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16a1.5 1.5 0 011.5 1.5v9A1.5 1.5 0 0120 18H8l-4 3V7.5A1.5 1.5 0 015.5 6z" />
                </svg>
                <span class="sidebar-label truncate">Mensajes</span>
            </a>
        </nav>

        {{-- Pie fijo: Perfil del estudiante y menú flotante de configuración --}}
        @php
            $usuarioEstudianteLayout = auth()->user();
            $nombreEstudianteLayout = $usuarioEstudianteLayout?->name ?? 'Estudiante';
            $inicialEstudianteLayout = strtoupper(substr($nombreEstudianteLayout !== '' ? $nombreEstudianteLayout : 'E', 0, 1));
            $avatarEstudianteLayout = $usuarioEstudianteLayout?->avatar ?? null;
            $perfilRutaActiva = request()->routeIs('profile.edit');
            $reportesRutaActiva = request()->routeIs('estudiante.reportes*');
            $notificacionesRutaActiva = request()->routeIs('estudiante.calendario*') && request()->query('tab') === 'notificaciones';
            $configEstudianteActiva = $perfilRutaActiva || $reportesRutaActiva || $notificacionesRutaActiva;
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
            @estudiante-sidebar-toggled.window="menuConfigAbierto = false"
        >
            <div class="sidebar-profile-row flex items-center justify-between gap-2.5">
                <div class="flex min-w-0 items-center gap-2.5">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-full bg-blue-50 font-bold text-blue-600 ring-1 ring-blue-100">
                        @if ($avatarEstudianteLayout)
                            <img
                                src="{{ $avatarEstudianteLayout }}"
                                alt="{{ $nombreEstudianteLayout }}"
                                class="h-full w-full object-cover"
                            >
                        @else
                            {{ $inicialEstudianteLayout }}
                        @endif
                    </div>

                    <div class="sidebar-profile-text min-w-0 overflow-hidden">
                        <p class="truncate text-sm font-semibold text-slate-800">
                            {{ $nombreEstudianteLayout }}
                        </p>
                        <p class="truncate text-[11px] text-slate-500">
                            Estudiante
                        </p>
                    </div>
                </div>

                <button
                    id="btn-menu-configuracion-estudiante"
                    type="button"
                    title="Configuración"
                    aria-label="Abrir configuración"
                    :aria-expanded="menuConfigAbierto ? 'true' : 'false'"
                    @click.stop="alternarMenu($event)"
                    :class="menuConfigAbierto || {{ $configEstudianteActiva ? 'true' : 'false' }}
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
                            href="{{ route('profile.edit') }}"
                            role="menuitem"
                            @click="menuConfigAbierto = false"
                            class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-xs transition {{ $perfilRutaActiva ? 'bg-blue-50 font-semibold text-blue-700' : 'font-medium text-slate-700 hover:bg-slate-50 hover:text-slate-900' }}"
                        >
                            <svg class="h-4 w-4 shrink-0 {{ $perfilRutaActiva ? 'text-blue-600' : 'text-slate-400' }}" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                <circle cx="12" cy="12" r="9" />
                                <circle cx="12" cy="9.5" r="2.75" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 18.5c1.2-2.2 3-3.25 5-3.25s3.8 1.05 5 3.25" />
                            </svg>
                            <span class="leading-snug">Mi Perfil</span>
                            @if ($perfilRutaActiva)
                                <span class="ml-auto shrink-0 text-xs font-bold text-blue-600" aria-hidden="true">✓</span>
                            @endif
                        </a>

                        <a
                            href="{{ route('estudiante.reportes') }}"
                            role="menuitem"
                            @click="menuConfigAbierto = false"
                            class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-xs transition {{ $reportesRutaActiva ? 'bg-blue-50 font-semibold text-blue-700' : 'font-medium text-slate-700 hover:bg-slate-50 hover:text-slate-900' }}"
                        >
                            <svg class="h-4 w-4 shrink-0 {{ $reportesRutaActiva ? 'text-blue-600' : 'text-slate-400' }}" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                            </svg>
                            <span class="leading-snug">Reportes y Justificaciones</span>
                            @if ($reportesRutaActiva)
                                <span class="ml-auto shrink-0 text-xs font-bold text-blue-600" aria-hidden="true">✓</span>
                            @endif
                        </a>
                    </div>

                    <div class="my-1.5 border-t border-slate-100"></div>

                    <p class="px-3.5 pb-1 pt-0.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                        Preferencias
                    </p>

                    <div class="space-y-0.5 px-1.5">
                        <a
                            href="{{ route('estudiante.calendario', ['tab' => 'notificaciones']) }}"
                            role="menuitem"
                            @click="menuConfigAbierto = false"
                            class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-xs transition {{ $notificacionesRutaActiva ? 'bg-blue-50 font-semibold text-blue-700' : 'font-medium text-slate-700 hover:bg-slate-50 hover:text-slate-900' }}"
                        >
                            <svg class="h-4 w-4 shrink-0 {{ $notificacionesRutaActiva ? 'text-blue-600' : 'text-slate-400' }}" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .53-.21 1.04-.6 1.4L4 17h5m6 0a3 3 0 11-6 0" />
                            </svg>
                            <span class="leading-snug">Notificaciones</span>
                            @if ($notificacionesRutaActiva)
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

    {{-- CONTENIDO --}}
    <div class="flex min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-40 flex h-20 items-center justify-between border-b border-slate-200/80 bg-white/95 px-5 backdrop-blur sm:px-8">
            <div>
                <h1 class="text-lg font-semibold text-slate-900">Aula Digital</h1>
                <p class="text-xs text-slate-500">Panel del estudiante</p>
            </div>

            <div class="flex items-center gap-4">
                @if (auth()->check())
                    <livewire:calendario.notificaciones-calendario />
                @endif

                <div class="flex items-center gap-3">
                    <div class="hidden text-right sm:block">
                        <p class="text-sm font-semibold text-slate-700">{{ auth()->user()->name }}</p>
                        <p class="text-xs text-slate-500">Estudiante</p>
                    </div>

                    <div class="flex h-10 w-10 items-center justify-center rounded-full bg-blue-50 font-bold text-blue-600 ring-1 ring-blue-100">
                        {{ strtoupper(substr(auth()->user()->name ?? 'E', 0, 1)) }}
                    </div>
                </div>
            </div>
        </header>

        <nav class="flex gap-2 overflow-x-auto border-b border-slate-200 bg-white px-4 py-2 md:hidden">
            <a href="{{ route('estudiante.dashboard') }}" class="shrink-0 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('estudiante.dashboard') ? 'bg-blue-50 text-blue-600' : 'text-slate-600 hover:bg-slate-100' }}">Inicio</a>
            <a href="{{ route('estudiante.notas') }}" class="shrink-0 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('estudiante.notas') ? 'bg-blue-50 text-blue-600' : 'text-slate-600 hover:bg-slate-100' }}">Mis Notas</a>
            <a href="{{ route('estudiante.talleres') }}" class="shrink-0 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('estudiante.talleres') ? 'bg-blue-50 text-blue-600' : 'text-slate-600 hover:bg-slate-100' }}">Talleres</a>
            <a href="{{ route('estudiante.evaluaciones-digitales') }}" class="shrink-0 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('estudiante.evaluaciones-digitales') ? 'bg-blue-50 text-blue-600' : 'text-slate-600 hover:bg-slate-100' }}">Evaluaciones</a>
            <a href="{{ route('estudiante.asistencia') }}" class="shrink-0 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('estudiante.asistencia') ? 'bg-blue-50 text-blue-600' : 'text-slate-600 hover:bg-slate-100' }}">Asistencia</a>
            <a href="{{ route('estudiante.calendario') }}" class="shrink-0 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('estudiante.calendario*') ? 'bg-blue-50 text-blue-600' : 'text-slate-600 hover:bg-slate-100' }}">Calendario</a>
            <a
                href="{{ route('estudiante.reportes') }}"
                x-data="{ conteo: {{ $reportesNoLeidosEstudiante }} }"
                @reportes-badge-actualizado.window="const c = $event.detail?.conteo ?? $event.detail?.[0]?.conteo; if (typeof c === 'number') conteo = c"
                class="inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('estudiante.reportes*') ? 'bg-blue-50 text-blue-600' : 'text-slate-600 hover:bg-slate-100' }}"
            >
                <span>Reportes</span>
                <span
                    x-show="conteo > 0"
                    @if ($reportesNoLeidosEstudiante <= 0) x-cloak @endif
                    class="inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-blue-600 px-1 text-[10px] font-bold text-white"
                    x-text="conteo > 99 ? '99+' : conteo"
                >{{ $reportesNoLeidosEstudiante > 0 ? ($reportesNoLeidosEstudiante > 99 ? '99+' : $reportesNoLeidosEstudiante) : '' }}</span>
            </a>
        </nav>

        <main class="flex-1 p-5 sm:p-8">
            {{ $slot ?? '' }}
            @yield('contenido')
        </main>
    </div>
</div>

<script>
    (function () {
        var KEY = 'portal_estudio_sidebar_estudiante';

        function aplicarEstadoSidebarEstudiante() {
            var shell = document.getElementById('estudiante-shell');
            if (!shell) return;
            var minimizado = localStorage.getItem(KEY) === '1';
            shell.dataset.minimizado = minimizado ? 'true' : 'false';
            var btn = document.getElementById('btn-toggle-sidebar-estudiante');
            if (btn) {
                btn.setAttribute('aria-expanded', minimizado ? 'false' : 'true');
                btn.setAttribute('title', minimizado ? 'Expandir menú' : 'Minimizar menú');
            }
        }

        window.establecerSidebarEstudiante = function (minimizado) {
            localStorage.setItem(KEY, minimizado ? '1' : '0');
            aplicarEstadoSidebarEstudiante();
            window.dispatchEvent(new CustomEvent('estudiante-sidebar-toggled'));
        };

        window.toggleSidebarEstudiante = function () {
            var actual = localStorage.getItem(KEY) === '1';
            window.establecerSidebarEstudiante(!actual);
        };

        aplicarEstadoSidebarEstudiante();
        document.addEventListener('livewire:navigated', aplicarEstadoSidebarEstudiante);
    })();
</script>

@if ($estudianteLayout)
    <livewire:reportes.notificaciones-reportes />
    <livewire:cobros.notificaciones-cobros />
@endif

@livewireScripts
</body>
</html>
