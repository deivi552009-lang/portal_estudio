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

            <a href="#"
               title="Calendario"
               class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-900">
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <rect x="3.5" y="5" width="17" height="15.5" rx="2" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 3v4M16 3v4M3.5 10h17" />
                </svg>
                <span class="sidebar-label truncate">Calendario</span>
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

        <div class="sidebar-footer mt-auto shrink-0 space-y-1 border-t border-slate-100 px-3 py-3">
            <p class="sidebar-section-title px-3 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                Cuenta
            </p>

            <a href="{{ route('profile.edit') }}"
               title="Mi Perfil"
               class="sidebar-item flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-900">
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="9" />
                    <circle cx="12" cy="9.5" r="2.75" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 18.5c1.2-2.2 3-3.25 5-3.25s3.8 1.05 5 3.25" />
                </svg>
                <span class="sidebar-label truncate">Mi Perfil</span>
            </a>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"
                        title="Cerrar sesión"
                        class="sidebar-item flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-900">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l5-5-5-5M15 12H3" />
                    </svg>
                    <span class="sidebar-label truncate">Cerrar sesión</span>
                </button>
            </form>
        </div>
    </aside>

    {{-- CONTENIDO --}}
    <div class="flex min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-10 flex h-20 items-center justify-between border-b border-slate-200/80 bg-white/95 px-5 backdrop-blur sm:px-8">
            <div>
                <h1 class="text-lg font-semibold text-slate-900">Aula Digital</h1>
                <p class="text-xs text-slate-500">Panel del estudiante</p>
            </div>

            <div class="flex items-center gap-4">
                <button type="button"
                        class="relative flex h-10 w-10 items-center justify-center rounded-full text-slate-500 hover:bg-slate-100"
                        title="Notificaciones">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .53-.21 1.04-.6 1.4L4 17h5m6 0a3 3 0 11-6 0" />
                    </svg>
                    <span class="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[9px] font-bold text-white">0</span>
                </button>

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

        window.toggleSidebarEstudiante = function () {
            var actual = localStorage.getItem(KEY) === '1';
            localStorage.setItem(KEY, actual ? '0' : '1');
            aplicarEstadoSidebarEstudiante();
        };

        aplicarEstadoSidebarEstudiante();
        document.addEventListener('livewire:navigated', aplicarEstadoSidebarEstudiante);
    })();
</script>

@livewireScripts
</body>
</html>
