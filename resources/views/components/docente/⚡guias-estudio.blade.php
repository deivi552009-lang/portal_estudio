<div class="min-h-screen bg-slate-50">
    <div class="mx-auto max-w-7xl px-6 py-6">

        <div class="mb-5 space-y-3">
            @include('components.docente.partials.filtro-periodo')
            @include('components.docente.partials.banner-solo-lectura')
        </div>

        @error('periodo')
            <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800">
                {{ $message }}
            </div>
        @enderror

        <x-toast-flash :mensaje="session('mensaje')" />

        @error('grupoFiltro')
            <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                {{ $message }}
            </div>
        @enderror

        @error('guia')
            <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                {{ $message }}
            </div>
        @enderror

        @if (! $tablaDisponible)
            <div class="rounded-2xl border border-amber-200 bg-white p-8 shadow-sm">
                <div class="flex items-start gap-4">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-amber-100 text-amber-600">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v3.75m0 3.75h.008v.008H12v-.008zM21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-xl font-bold text-slate-900">Guías de Estudio</h1>
                        <p class="mt-1 text-sm text-slate-600">
                            El módulo de Guías de Estudio aún requiere aplicar las migraciones pendientes en la base de datos para habilitar la creación y gestión de materiales.
                        </p>
                    </div>
                </div>
            </div>
        @else
            <div class="grid gap-6 lg:grid-cols-12">

                {{-- =========================================================
                     PANEL IZQUIERDO: PANEL DE CONTROL
                ========================================================== --}}
                <aside class="lg:col-span-3">
                    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <h2 class="text-lg font-bold text-slate-900">
                            Panel de control
                        </h2>

                        <label class="mt-4 block text-xs font-semibold text-slate-600">
                            Selecciona la materia
                            <select
                                wire:model.live="grupoFiltroId"
                                class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                            >
                                <option value="">Todas las materias</option>
                                @foreach ($grupos as $grupo)
                                    <option value="{{ $grupo->id }}">
                                        {{ $grupo->materia?->nombre ?? 'Materia' }}, {{ $grupo->etiquetaCiclo() }}, {{ $grupo->dia_clase ?: 'Sin día' }}
                                    </option>
                                @endforeach
                            </select>
                        </label>

                        <div class="my-4 border-t border-slate-100"></div>

                        {{-- Filtros principales --}}
                        <div class="space-y-1">
                            @php
                                $activoTodas = $filtroEstado === null && $filtroVista === 'todas';
                                $activoIndividuales = $filtroEstado === null && $filtroVista === 'individuales';
                                $activoTemas = $filtroEstado === null && $filtroVista === 'temas';
                                $activoFecha = $filtroEstado === null && $filtroVista === 'fecha';
                            @endphp

                            <button
                                type="button"
                                wire:click="seleccionarFiltroVista('todas')"
                                class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm transition {{ $activoTodas ? 'bg-blue-50 font-semibold text-blue-700' : 'font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}"
                            >
                                <svg class="h-4 w-4 shrink-0 {{ $activoTodas ? 'text-blue-600' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z" />
                                </svg>
                                <span>Todas las guías ({{ $contadores['total'] }})</span>
                            </button>

                            <button
                                type="button"
                                wire:click="seleccionarFiltroVista('individuales')"
                                class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm transition {{ $activoIndividuales ? 'bg-blue-50 font-semibold text-blue-700' : 'font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}"
                            >
                                <svg class="h-4 w-4 shrink-0 {{ $activoIndividuales ? 'text-blue-600' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                                <span>Guías individuales</span>
                            </button>

                            <button
                                type="button"
                                wire:click="seleccionarFiltroVista('temas')"
                                class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm transition {{ $activoTemas ? 'bg-blue-50 font-semibold text-blue-700' : 'font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}"
                            >
                                <svg class="h-4 w-4 shrink-0 {{ $activoTemas ? 'text-blue-600' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 7h.01M7 3h5a2 2 0 011.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z" />
                                </svg>
                                <span>Por temas</span>
                            </button>

                            <button
                                type="button"
                                wire:click="seleccionarFiltroVista('fecha')"
                                class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm transition {{ $activoFecha ? 'bg-blue-50 font-semibold text-blue-700' : 'font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}"
                            >
                                <svg class="h-4 w-4 shrink-0 {{ $activoFecha ? 'text-blue-600' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                                <span>Por fecha</span>
                            </button>
                        </div>

                        <div class="my-4 border-t border-slate-100"></div>

                        {{-- Estado --}}
                        <div>
                            <h3 class="mb-2 px-1 text-sm font-bold text-slate-800">Estado</h3>

                            <div class="space-y-1">
                                <button
                                    type="button"
                                    wire:click="seleccionarEstado('publicada')"
                                    class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left text-sm transition {{ $filtroEstado === 'publicada' ? 'bg-blue-50 font-semibold text-blue-700' : 'font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}"
                                >
                                    <span class="h-2.5 w-2.5 shrink-0 rounded-full bg-emerald-500"></span>
                                    <span>Publicadas ({{ $contadores['publicadas'] }})</span>
                                </button>

                                <button
                                    type="button"
                                    wire:click="seleccionarEstado('borrador')"
                                    class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left text-sm transition {{ $filtroEstado === 'borrador' ? 'bg-blue-50 font-semibold text-blue-700' : 'font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}"
                                >
                                    <span class="h-2.5 w-2.5 shrink-0 rounded-full bg-amber-400"></span>
                                    <span>Borradores ({{ $contadores['borradores'] }})</span>
                                </button>

                                <button
                                    type="button"
                                    wire:click="seleccionarEstado('archivada')"
                                    class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left text-sm transition {{ $filtroEstado === 'archivada' ? 'bg-blue-50 font-semibold text-blue-700' : 'font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}"
                                >
                                    <span class="h-2.5 w-2.5 shrink-0 rounded-full bg-slate-400"></span>
                                    <span>Archivadas ({{ $contadores['archivadas'] }})</span>
                                </button>
                            </div>
                        </div>

                        {{-- Cuadro informativo inferior --}}
                        <div class="mt-5 flex items-start gap-2.5 rounded-xl border border-blue-100 bg-blue-50/80 p-3.5 text-xs leading-relaxed text-slate-700">
                            <svg class="mt-0.5 h-4 w-4 shrink-0 text-blue-600" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
                            </svg>
                            <span>
                                Las guías publicadas estarán disponibles para todos los estudiantes del grupo.
                            </span>
                        </div>
                    </div>
                </aside>

                {{-- =========================================================
                     PANEL DERECHO: GUÍAS DE ESTUDIO
                ========================================================== --}}
                <section class="space-y-5 lg:col-span-9">

                    {{-- Encabezado --}}
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <div class="flex items-center gap-3.5">
                            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-blue-100 text-blue-600">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                                </svg>
                            </div>

                            <div>
                                <h1 class="text-2xl font-bold text-slate-900">
                                    Guías de Estudio
                                </h1>
                                <p class="text-sm text-slate-500">
                                    Comparte materiales de apoyo para reforzar los temas del curso.
                                </p>
                            </div>
                        </div>

                        <button
                            type="button"
                            wire:click="abrirNuevaGuia"
                            @if ($grupos->isEmpty() || $periodoSoloLectura) disabled @endif
                            @if ($periodoSoloLectura) title="Período cerrado · Modo solo lectura" @endif
                            class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                            </svg>
                            <span>Subir Guía</span>
                        </button>
                    </div>

                    {{-- Banner Consejos --}}
                    @if ($mostrarConsejos)
                        <div class="flex items-start justify-between gap-3 rounded-xl border border-blue-200 bg-blue-50/70 px-4 py-3">
                            <div class="flex items-start gap-3">
                                <div class="mt-0.5 text-blue-600">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z" />
                                    </svg>
                                </div>
                                <div>
                                    <p class="text-sm font-semibold text-slate-800">Consejos</p>
                                    <p class="mt-0.5 text-xs text-slate-600">
                                        Puedes subir archivos en formato PDF, DOCX o enlaces a recursos externos. También puedes organizar tus guías por tema.
                                    </p>
                                </div>
                            </div>

                            <button
                                type="button"
                                wire:click="ocultarConsejos"
                                title="Cerrar consejos"
                                aria-label="Cerrar consejos"
                                class="rounded-lg p-1 text-slate-400 transition hover:bg-blue-100 hover:text-slate-600"
                            >
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    @endif

                    {{-- Tarjetas KPI --}}
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <div class="flex items-center gap-3.5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                            </div>
                            <div>
                                <p class="text-2xl font-bold leading-none text-slate-900">{{ $contadores['total'] }}</p>
                                <p class="mt-1 text-xs font-medium text-slate-500">Total de guías</p>
                            </div>
                        </div>

                        <div class="flex items-center gap-3.5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </div>
                            <div>
                                <p class="text-2xl font-bold leading-none text-slate-900">{{ $contadores['publicadas'] }}</p>
                                <p class="mt-1 text-xs font-medium text-slate-500">Publicadas</p>
                            </div>
                        </div>

                        <div class="flex items-center gap-3.5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-500">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </div>
                            <div>
                                <p class="text-2xl font-bold leading-none text-slate-900">{{ $contadores['borradores'] }}</p>
                                <p class="mt-1 text-xs font-medium text-slate-500">Borrador</p>
                            </div>
                        </div>

                        <div class="flex items-center gap-3.5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-purple-50 text-purple-600">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-medium text-slate-500">Última actualización</p>
                                <p class="mt-1 truncate text-sm font-bold text-slate-900">{{ $ultimaActualizacionTexto }}</p>
                            </div>
                        </div>
                    </div>

                    {{-- Lista Mis Guías de Estudio / Vista de Temario de Guía --}}
                    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        @if ($guiaTemario !== null)
                            @php
                                $enlacesTemario = $guiaTemario->enlacesLista();
                                $unidadesLista = is_array($temarioActual?->unidades) ? array_values($temarioActual->unidades) : [];
                                $unidadesCount = (int) ($temarioActual?->unidades_count ?? count($unidadesLista));
                                $temasCount = (int) ($temarioActual?->temas_count ?? 0);
                                $horasEstimadas = $temarioActual?->horas_estimadas;
                                $rutaRelativaTemario = "/docente/guias-estudio/{$guiaTemario->id}/temario";
                                $promptGenerarTemario = "Genera y guarda el temario de la guía de estudio ({$guiaTemario->titulo})";
                                $promptRegenerarTemario = "Regenera el temario de la guía de estudio ({$guiaTemario->titulo}): ";
                                $promptCrearTaller = "Crea un borrador de taller basado en la guía de estudio ({$guiaTemario->titulo})";
                                $promptCrearQuiz = "Crea un borrador de parcial o quiz basado en la guía de estudio ({$guiaTemario->titulo})";
                            @endphp

                            {{-- Cabecera de la guía seleccionada --}}
                            <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <button
                                        type="button"
                                        wire:click="cerrarVistaGuiaTemario"
                                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                                    >
                                        <span>← Volver a guías</span>
                                    </button>

                                    <span class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-blue-700">
                                        Temario de la guía
                                    </span>
                                </div>

                                <div class="mt-3 flex flex-wrap items-center gap-2.5">
                                    <h2 class="text-lg font-bold text-slate-900">
                                        {{ $guiaTemario->titulo }}
                                    </h2>

                                    @if ($guiaTemario->estaPublicada())
                                        <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">
                                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                            Publicada
                                        </span>
                                    @elseif ($guiaTemario->estaProgramada())
                                        <span class="inline-flex items-center gap-1.5 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-700">
                                            <span class="h-1.5 w-1.5 rounded-full bg-indigo-500"></span>
                                            Programada
                                        </span>
                                    @elseif ($guiaTemario->esBorrador())
                                        <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700">
                                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                                            Borrador
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
                                            <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span>
                                            Archivada
                                        </span>
                                    @endif
                                </div>

                                <p class="mt-1 text-xs text-slate-600">
                                    @if ($guiaTemario->descripcion)
                                        <span>{{ $guiaTemario->descripcion }}</span>
                                        <span class="mx-1 text-slate-400">·</span>
                                    @endif
                                    @if ($guiaTemario->grupo?->materia)
                                        <span class="font-medium text-slate-700">
                                            {{ $guiaTemario->grupo->materia->nombre }}, {{ $guiaTemario->grupo->etiquetaCiclo() }}, {{ $guiaTemario->grupo->dia_clase ?: 'Sin día' }}
                                        </span>
                                    @endif
                                </p>

                                <div class="mt-3 flex flex-wrap items-center gap-2">
                                    @if ($guiaTemario->tieneArchivo())
                                        <a
                                            href="{{ route('docente.guias-estudio.ver', $guiaTemario) }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700"
                                        >
                                            <svg class="h-3.5 w-3.5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                            </svg>
                                            <span>{{ $guiaTemario->archivo_nombre ?: 'Documento adjunto' }}</span>
                                        </a>
                                    @endif

                                    @foreach ($enlacesTemario as $enlaceUrl)
                                        <a
                                            href="{{ $enlaceUrl }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            title="{{ $enlaceUrl }}"
                                            class="inline-flex items-center gap-1 rounded-full border border-sky-200 bg-sky-50 px-2.5 py-1 text-xs font-medium text-sky-700 transition hover:bg-sky-100"
                                        >
                                            <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                                            </svg>
                                            <span>{{ \Illuminate\Support\Str::limit($enlaceUrl, 28, '...') }}</span>
                                        </a>
                                    @endforeach

                                    <span class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-600">
                                        <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 7h.01M7 3h5a2 2 0 011.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z" />
                                        </svg>
                                        <span>{{ $guiaTemario->tema }}</span>
                                    </span>
                                </div>
                            </div>

                            @error('temario')
                                <div class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700">
                                    {{ $message }}
                                </div>
                            @enderror

                            {{-- Encabezado Ruta del Temario fuera del grid para alinear ambas columnas --}}
                            <div class="mt-5 mb-3 flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-baseline gap-2">
                                    <h3 class="text-base font-bold text-slate-900">Ruta del Temario</h3>
                                    @if ($temarioActual !== null)
                                        <span class="text-xs font-medium text-slate-500">
                                            · {{ $unidadesCount }} {{ $unidadesCount === 1 ? 'Unidad' : 'Unidades' }} · {{ $temasCount }} {{ $temasCount === 1 ? 'Tema' : 'Temas' }}
                                        </span>
                                    @endif
                                </div>
                            </div>

                            {{-- Grid 2 columnas: Ruta del Temario + Resumen del Temario --}}
                            <div class="grid grid-cols-1 items-start gap-5 xl:grid-cols-[minmax(0,1fr)_280px]">

                                {{-- Columna izquierda: Ruta del Temario --}}
                                <div>
                                    @if (! $tablaTemariosDisponible)
                                        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-800">
                                            La tabla de temarios aún requiere aplicar la migración pendiente en la base de datos.
                                        </div>
                                    @elseif ($editandoTemario)
                                        <div class="space-y-4 rounded-2xl border border-blue-200 bg-blue-50/30 p-4">
                                            <div>
                                                <label class="block text-xs font-semibold text-slate-700">
                                                    Resumen del temario (opcional)
                                                    <textarea
                                                        wire:model="formTemarioResumen"
                                                        rows="2"
                                                        maxlength="500"
                                                        placeholder="Descripción breve de los objetivos o alcance del temario..."
                                                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                                    ></textarea>
                                                </label>
                                            </div>

                                            <div class="space-y-3">
                                                @foreach ($formTemarioUnidades as $indiceUnidad => $unidadForm)
                                                    <div
                                                        wire:key="temario-edit-unidad-{{ $indiceUnidad }}"
                                                        class="rounded-xl border border-slate-200 bg-white p-3.5"
                                                    >
                                                        <div class="mb-2.5 flex items-center justify-between gap-2">
                                                            <span class="text-xs font-bold text-blue-700">
                                                                Unidad {{ $indiceUnidad + 1 }}
                                                            </span>

                                                            @if (count($formTemarioUnidades) > 1)
                                                                <button
                                                                    type="button"
                                                                    wire:click="eliminarUnidadTemario({{ $indiceUnidad }})"
                                                                    class="text-xs font-semibold text-red-600 transition hover:text-red-700"
                                                                >
                                                                    Quitar unidad
                                                                </button>
                                                            @endif
                                                        </div>

                                                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_120px]">
                                                            <div>
                                                                <label class="block text-[11px] font-semibold text-slate-600">
                                                                    Título de la unidad
                                                                    <input
                                                                        type="text"
                                                                        wire:model="formTemarioUnidades.{{ $indiceUnidad }}.titulo"
                                                                        maxlength="180"
                                                                        class="mt-1 w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                                                    >
                                                                </label>
                                                            </div>

                                                            <div>
                                                                <label class="block text-[11px] font-semibold text-slate-600">
                                                                    Horas (opcional)
                                                                    <input
                                                                        type="number"
                                                                        min="1"
                                                                        max="200"
                                                                        wire:model="formTemarioUnidades.{{ $indiceUnidad }}.duracion_horas"
                                                                        class="mt-1 w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                                                    >
                                                                </label>
                                                            </div>
                                                        </div>

                                                        <div class="mt-2.5">
                                                            <label class="block text-[11px] font-semibold text-slate-600">
                                                                Temas (uno por línea)
                                                                <textarea
                                                                    wire:model="formTemarioUnidades.{{ $indiceUnidad }}.temas_texto"
                                                                    rows="3"
                                                                    placeholder="Tema 1&#10;Tema 2"
                                                                    class="mt-1 w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                                                ></textarea>
                                                            </label>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>

                                        </div>
                                    @elseif ($temarioActual !== null)
                                        @if ($temarioActual->resumen)
                                            <p class="mb-4 rounded-xl border border-slate-100 bg-slate-50/70 px-3.5 py-2.5 text-xs leading-relaxed text-slate-600">
                                                {{ $temarioActual->resumen }}
                                            </p>
                                        @endif

                                        <div class="relative space-y-4 pl-9">
                                            <div class="absolute bottom-4 left-3.5 top-4 w-0.5 bg-blue-100" aria-hidden="true"></div>

                                            @foreach ($unidadesLista as $unidad)
                                                @php
                                                    $numeroUnidad = (int) ($unidad['numero'] ?? $loop->iteration);
                                                    $completado = (bool) ($unidad['completado'] ?? false);
                                                    $horasUnidad = $unidad['duracion_horas'] ?? null;
                                                    $temasUnidad = is_array($unidad['temas'] ?? null) ? $unidad['temas'] : [];
                                                @endphp

                                                <div
                                                    wire:key="temario-unidad-{{ $guiaTemario->id }}-{{ $numeroUnidad }}"
                                                    class="relative"
                                                >
                                                    <span class="absolute -left-9 top-3.5 flex h-7 w-7 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white shadow-sm ring-4 ring-white">
                                                        {{ $numeroUnidad }}
                                                    </span>

                                                    <div class="rounded-2xl border {{ $completado ? 'border-emerald-200 bg-emerald-50/20' : 'border-slate-200 bg-white' }} p-4 shadow-sm">
                                                        <h4 class="text-sm font-bold text-slate-900">
                                                            {{ $unidad['titulo'] ?? "Unidad {$numeroUnidad}" }}
                                                        </h4>

                                                        @if ($temasUnidad !== [])
                                                            <ul class="mt-2.5 space-y-1.5 text-xs text-slate-600">
                                                                @foreach ($temasUnidad as $temaItem)
                                                                    <li class="flex items-start gap-2">
                                                                        <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-blue-400"></span>
                                                                        <span>{{ $temaItem }}</span>
                                                                    </li>
                                                                @endforeach
                                                            </ul>
                                                        @endif

                                                        <div class="mt-3.5 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2.5">
                                                            <div>
                                                                @if ($horasUnidad !== null)
                                                                    <span class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">
                                                                        <svg class="h-3 w-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                                        </svg>
                                                                        <span>{{ $horasUnidad }} {{ (int) $horasUnidad === 1 ? 'hora' : 'horas' }}</span>
                                                                    </span>
                                                                @endif
                                                            </div>

                                                            <button
                                                                type="button"
                                                                wire:click="alternarUnidadCompletada({{ $numeroUnidad }})"
                                                                @disabled($periodoSoloLectura)
                                                                wire:loading.attr="disabled"
                                                                class="inline-flex items-center gap-1 rounded-xl px-2.5 py-1 text-xs font-semibold transition disabled:cursor-not-allowed disabled:opacity-60 {{ $completado ? 'border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100' : 'border border-slate-200 bg-white text-slate-600 hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700' }}"
                                                            >
                                                                @if ($completado)
                                                                    <span>✓ Completado</span>
                                                                @else
                                                                    <span>Marcar completado</span>
                                                                @endif
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @else
                                        <div class="rounded-2xl border border-dashed border-slate-200 bg-slate-50/50 p-6 text-center">
                                            @if ($elegibilidadTemarioIa['elegible'])
                                                <p class="text-sm font-semibold text-slate-800">
                                                    Esta guía aún no tiene un temario generado
                                                </p>
                                                <p class="mt-1 text-xs text-slate-500">
                                                    Puedes pedirle al Asistente IA que extraiga la estructura del documento y la guarde aquí automáticamente.
                                                </p>

                                                @if (! $periodoSoloLectura)
                                                    <div class="mt-4 flex flex-wrap items-center justify-center gap-2.5">
                                                        <button
                                                            type="button"
                                                            data-prompt="{{ $promptGenerarTemario }}"
                                                            data-grupo-id="{{ (int) $guiaTemario->grupo_id }}"
                                                            @click="$dispatch('abrir-asistente-ia-prompt', { prompt: $el.dataset.prompt, grupoId: Number($el.dataset.grupoId) })"
                                                            class="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700"
                                                        >
                                                            <span>Generar temario con IA</span>
                                                        </button>

                                                        <button
                                                            type="button"
                                                            wire:click="iniciarEdicionTemario"
                                                            class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                                        >
                                                            <span>Crear manualmente</span>
                                                        </button>
                                                    </div>
                                                @endif
                                            @else
                                                <div class="mx-auto max-w-md rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-800">
                                                    <p class="font-semibold">Generación automática no disponible</p>
                                                    <p class="mt-1 leading-relaxed">
                                                        {{ $elegibilidadTemarioIa['motivo'] ?: 'La generación de temarios con el asistente solo está disponible para documentos (PDF, DOCX, PPTX o TXT), no para videos.' }}
                                                    </p>
                                                </div>
                                            @endif
                                        </div>
                                    @endif
                                </div>

                                {{-- Columna derecha: Resumen del Temario --}}
                                <aside class="space-y-4 rounded-2xl border border-slate-200 bg-slate-50/70 p-4 xl:sticky xl:top-6">
                                    <div>
                                        <h3 class="text-sm font-bold text-slate-900">Resumen del Temario</h3>
                                        <p class="mt-1 text-xs font-medium text-slate-600">
                                            @if ($temarioActual !== null)
                                                {{ $unidadesCount }} {{ $unidadesCount === 1 ? 'Unidad' : 'Unidades' }} · {{ $temasCount }} {{ $temasCount === 1 ? 'Tema' : 'Temas' }}@if ($horasEstimadas !== null) · {{ $horasEstimadas }} {{ $horasEstimadas === 1 ? 'hora' : 'horas' }}@endif
                                            @else
                                                Sin temario generado
                                            @endif
                                        </p>
                                    </div>

                                    <div
                                        x-data="{ copiado: false }"
                                        class="rounded-xl border border-slate-200 bg-white p-3"
                                    >
                                        <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">
                                            Enlace del Temario
                                        </p>
                                        <p class="mt-1 break-all font-mono text-[11px] text-slate-700">
                                            {{ $rutaRelativaTemario }}
                                        </p>
                                        <button
                                            type="button"
                                            data-ruta="{{ $rutaRelativaTemario }}"
                                            @click="
                                                const urlCompleta = window.location.origin + $el.dataset.ruta;
                                                if (navigator.clipboard && navigator.clipboard.writeText) {
                                                    navigator.clipboard.writeText(urlCompleta).catch(() => {});
                                                }
                                                copiado = true;
                                                setTimeout(() => { copiado = false; }, 2000);
                                            "
                                            class="mt-2 inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-100"
                                        >
                                            <span x-show="!copiado">Copiar enlace</span>
                                            <span x-show="copiado" x-cloak class="text-emerald-700">Copiado</span>
                                        </button>
                                    </div>

                                    <div class="space-y-2">
                                        <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">
                                            Acciones rápidas
                                        </p>

                                        <button
                                            type="button"
                                            @disabled($editandoTemario)
                                            @if ($editandoTemario) title="Guarda o cancela la edición del temario para usar esta acción." @endif
                                            data-prompt="{{ $promptCrearTaller }}"
                                            data-grupo-id="{{ (int) $guiaTemario->grupo_id }}"
                                            @click="if (!$el.disabled) { $dispatch('abrir-asistente-ia-prompt', { prompt: $el.dataset.prompt, grupoId: Number($el.dataset.grupoId) }) }"
                                            class="flex w-full items-center justify-between rounded-xl border border-slate-200 bg-white px-3 py-2 text-left text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700 disabled:cursor-not-allowed disabled:border-slate-200 disabled:bg-slate-100 disabled:text-slate-400 disabled:hover:border-slate-200 disabled:hover:bg-slate-100 disabled:hover:text-slate-400"
                                        >
                                            <span>Crear taller desde temario</span>
                                            <span class="text-slate-400">→</span>
                                        </button>

                                        <button
                                            type="button"
                                            @disabled($editandoTemario)
                                            @if ($editandoTemario) title="Guarda o cancela la edición del temario para usar esta acción." @endif
                                            data-prompt="{{ $promptCrearQuiz }}"
                                            data-grupo-id="{{ (int) $guiaTemario->grupo_id }}"
                                            @click="if (!$el.disabled) { $dispatch('abrir-asistente-ia-prompt', { prompt: $el.dataset.prompt, grupoId: Number($el.dataset.grupoId) }) }"
                                            class="flex w-full items-center justify-between rounded-xl border border-slate-200 bg-white px-3 py-2 text-left text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700 disabled:cursor-not-allowed disabled:border-slate-200 disabled:bg-slate-100 disabled:text-slate-400 disabled:hover:border-slate-200 disabled:hover:bg-slate-100 disabled:hover:text-slate-400"
                                        >
                                            <span>Crear parcial / quiz</span>
                                            <span class="text-slate-400">→</span>
                                        </button>

                                        @if ($elegibilidadTemarioIa['elegible'])
                                            <button
                                                type="button"
                                                data-prompt="{{ $promptRegenerarTemario }}"
                                                data-grupo-id="{{ (int) $guiaTemario->grupo_id }}"
                                                @click="$dispatch('abrir-asistente-ia-prompt', { prompt: $el.dataset.prompt, grupoId: Number($el.dataset.grupoId) })"
                                                class="flex w-full items-center justify-between rounded-xl border border-blue-200 bg-blue-50/70 px-3 py-2 text-left text-xs font-semibold text-blue-700 transition hover:bg-blue-100"
                                            >
                                                <span>Regenerar con IA</span>
                                                <span>↻</span>
                                            </button>
                                        @else
                                            <button
                                                type="button"
                                                disabled
                                                title="{{ $elegibilidadTemarioIa['motivo'] }}"
                                                class="flex w-full cursor-not-allowed items-center justify-between rounded-xl border border-slate-200 bg-slate-100 px-3 py-2 text-left text-xs font-semibold text-slate-400"
                                            >
                                                <span>Regenerar con IA</span>
                                                <span>—</span>
                                            </button>
                                            <p class="text-[11px] leading-snug text-amber-700">
                                                Solo disponible para documentos (PDF, DOCX, PPTX o TXT), no para videos.
                                            </p>
                                        @endif
                                    </div>

                                    <div class="border-t border-slate-200 pt-3">
                                        <p class="text-[11px] leading-relaxed text-slate-500">
                                            Generado por el Asistente IA · Se puede editar y actualizar en cualquier momento.
                                        </p>

                                        @if ($temarioActual !== null && ! $editandoTemario && $tablaTemariosDisponible && ! $periodoSoloLectura)
                                            <button
                                                type="button"
                                                wire:click="iniciarEdicionTemario"
                                                class="mt-2.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                                            >
                                                Editar temario
                                            </button>
                                        @endif
                                    </div>

                                    @if ($editandoTemario)
                                        <div class="space-y-2 border-t border-slate-200 pt-3">
                                            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">
                                                Edición del temario
                                            </p>

                                            <button
                                                type="button"
                                                wire:click="agregarUnidadTemario"
                                                @disabled($periodoSoloLectura)
                                                class="inline-flex w-full items-center justify-center gap-1 rounded-xl border border-blue-200 bg-white px-3 py-2 text-xs font-semibold text-blue-700 transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                + Agregar unidad
                                            </button>

                                            <button
                                                type="button"
                                                wire:click="guardarEdicionTemario"
                                                @disabled($periodoSoloLectura)
                                                wire:loading.attr="disabled"
                                                class="w-full rounded-xl bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                Guardar cambios
                                            </button>

                                            <button
                                                type="button"
                                                wire:click="cancelarEdicionTemario"
                                                class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                                            >
                                                Cancelar
                                            </button>
                                        </div>
                                    @endif
                                </aside>
                            </div>
                        @else
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                                <h2 class="text-base font-bold text-slate-900">
                                    Mis Guías de Estudio
                                </h2>

                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-medium text-slate-500">Ordenar por:</span>
                                    <select
                                        wire:model.live="ordenFecha"
                                        aria-label="Ordenar por"
                                        class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >
                                        <option value="mas_reciente">Más recientes</option>
                                        <option value="esta_semana">Esta semana</option>
                                        <option value="este_mes">Este mes</option>
                                        <option value="todos">Todos</option>
                                    </select>
                                </div>
                            </div>

                            @if ($grupos->isEmpty())
                                <div class="py-12 text-center">
                                    <p class="text-sm font-semibold text-slate-700">No tienes materias asignadas</p>
                                    <p class="mt-1 text-xs text-slate-400">
                                        Crea un grupo primero para comenzar a subir guías de estudio.
                                    </p>
                                </div>
                            @elseif ($guias->isEmpty())
                                <div class="py-12 text-center">
                                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                                        </svg>
                                    </div>
                                    <p class="mt-3 text-sm font-semibold text-slate-700">No hay guías para este filtro</p>
                                    <p class="mt-1 text-xs text-slate-400">
                                        Sube una nueva guía de estudio o cambia el filtro seleccionado.
                                    </p>
                                </div>
                            @else
                                <div class="mt-4 space-y-3">
                                    @foreach ($guias as $guia)
                                        @php
                                            $ext = strtolower((string) $guia->archivo_extension);
                                            $esPdf = $guia->esArchivo() && $ext === 'pdf';
                                            $esWord = $guia->esArchivo() && in_array($ext, ['doc', 'docx'], true);
                                            $diasRestantes = $guia->diasRestantesParaEliminacion();
                                            $enlacesGuia = $guia->enlacesLista();
                                        @endphp

                                        <div
                                            wire:key="guia-estudio-{{ $guia->id }}"
                                            class="rounded-xl border border-slate-100 bg-white p-4 transition hover:border-slate-200 hover:bg-slate-50/60"
                                        >
                                            {{-- Fila superior: Icono + Información + Pill de estado --}}
                                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                                <div class="flex min-w-0 flex-1 items-start gap-3.5">
                                                    @if ($guia->esEnlace())
                                                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-sky-100 bg-sky-50 text-sky-600">
                                                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                                                            </svg>
                                                        </div>
                                                    @elseif ($esPdf)
                                                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-red-500 text-xs font-extrabold tracking-tight text-white shadow-sm">
                                                            PDF
                                                        </div>
                                                    @elseif ($esWord)
                                                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-blue-600 text-sm font-extrabold text-white shadow-sm">
                                                            W
                                                        </div>
                                                    @else
                                                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-sm">
                                                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                                            </svg>
                                                        </div>
                                                    @endif

                                                    <div class="min-w-0 flex-1">
                                                        <div class="flex flex-wrap items-center gap-2">
                                                            <h3 class="break-words text-sm font-bold text-slate-900" title="{{ $guia->titulo }}">
                                                                {{ $guia->titulo }}
                                                            </h3>

                                                            @if (($columnasContenidoIaDisponibles ?? false) && $guia->esGeneradaPorIa())
                                                                <span class="inline-flex shrink-0 items-center rounded-full border border-violet-200 bg-violet-50 px-2 py-0.5 text-[11px] font-semibold text-violet-700">
                                                                    Generada con IA
                                                                </span>
                                                            @endif

                                                            @if ($guia->es_individual)
                                                                <span class="inline-flex shrink-0 items-center rounded-full border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-700">
                                                                    Individual · {{ $guia->estudiantes_count }} est.
                                                                </span>
                                                            @endif

                                                            @foreach (($reutilizacionesPorGuia[$guia->id] ?? []) as $etiquetaReut)
                                                                <span class="inline-flex shrink-0 items-center rounded-full border border-sky-200 bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700">
                                                                    {{ $etiquetaReut }}
                                                                </span>
                                                            @endforeach
                                                        </div>

                                                        @if ($guia->descripcion)
                                                            <p class="mt-0.5 line-clamp-2 text-xs text-slate-500" title="{{ $guia->descripcion }}">
                                                                {{ $guia->descripcion }}
                                                            </p>
                                                        @endif

                                                        @if ($enlacesGuia !== [])
                                                            <div class="mt-1.5 flex max-w-full flex-wrap items-center gap-1.5">
                                                                @foreach ($enlacesGuia as $enlaceUrl)
                                                                    <a
                                                                        href="{{ $enlaceUrl }}"
                                                                        target="_blank"
                                                                        rel="noopener noreferrer"
                                                                        title="{{ $enlaceUrl }}"
                                                                        class="inline-flex max-w-full min-w-0 items-center gap-1 rounded-full border border-sky-200 bg-sky-50 px-2 py-0.5 text-[11px] font-medium text-sky-700 transition hover:bg-sky-100"
                                                                    >
                                                                        <svg class="h-3 w-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                                                                        </svg>
                                                                        <span class="truncate">{{ \Illuminate\Support\Str::limit($enlaceUrl, 22, '...') }}</span>
                                                                    </a>
                                                                @endforeach
                                                            </div>
                                                        @endif

                                                        @if ($grupoFiltroId === null && $guia->grupo?->materia)
                                                            <p class="mt-1 truncate text-[11px] font-medium text-slate-400">
                                                                {{ $guia->grupo->materia->nombre }}, {{ $guia->grupo->etiquetaCiclo() }}, {{ $guia->grupo->dia_clase ?: 'Sin día' }}
                                                            </p>
                                                        @endif
                                                    </div>
                                                </div>

                                                {{-- Pill de estado --}}
                                                <div class="flex shrink-0 items-center self-start">
                                                    @if ($guia->estaPublicada())
                                                        <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                                            Publicada
                                                        </span>
                                                    @elseif ($guia->estaProgramada())
                                                        <span class="inline-flex items-center gap-1.5 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700">
                                                            <span class="h-1.5 w-1.5 rounded-full bg-indigo-500"></span>
                                                            Programada
                                                        </span>
                                                    @elseif ($guia->esBorrador())
                                                        <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">
                                                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                                                            Borrador
                                                        </span>
                                                    @else
                                                        <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                                                            <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span>
                                                            Archivada
                                                        </span>
                                                    @endif
                                                </div>
                                            </div>

                                            {{-- Barra inferior: Metadatos (fecha y tema) + Acciones --}}
                                            <div class="mt-3 flex flex-wrap items-center justify-between gap-2.5 border-t border-slate-100 pt-2.5">
                                                <div class="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                                                    <div class="flex items-center gap-1.5">
                                                        <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                                        </svg>
                                                        @if ($guia->estaProgramada() && $guia->programada_at !== null)
                                                            <span class="font-medium text-indigo-700">Programada: {{ $guia->programada_at->copy()->timezone('America/Bogota')->format('d/m/Y H:i') }}</span>
                                                        @elseif ($guia->estaPublicada() && $guia->publicada_at !== null)
                                                            <span>Publicada: {{ $guia->publicada_at->copy()->timezone('America/Bogota')->format('d/m/Y H:i') }}</span>
                                                        @else
                                                            <span>Creada: {{ $guia->created_at?->copy()->timezone('America/Bogota')->format('d/m/Y') }}</span>
                                                        @endif
                                                    </div>

                                                    <div class="flex min-w-0 items-center gap-1.5">
                                                        <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 7h.01M7 3h5a2 2 0 011.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z" />
                                                        </svg>
                                                        <span class="truncate" title="{{ $guia->tema }}">{{ $guia->tema }}</span>
                                                    </div>

                                                    @if ($guia->estaArchivada() && $diasRestantes !== null)
                                                        <span class="text-[11px] font-medium text-amber-600">
                                                            @if ($diasRestantes === 0)
                                                                Pendiente de purga automática
                                                            @else
                                                                Se elimina en {{ $diasRestantes }} {{ $diasRestantes === 1 ? 'día' : 'días' }}
                                                            @endif
                                                        </span>
                                                    @endif
                                                </div>

                                                {{-- Acciones visibles (Ver guía + Ver temas [+ Reutilizar] [+ Editar] + Más opciones ⋮) --}}
                                                <div class="flex flex-wrap items-center justify-end gap-1.5">
                                                    <a
                                                        href="{{ route('docente.guias-estudio.ver', $guia) }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        title="Ver guía"
                                                        aria-label="Ver guía"
                                                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-600"
                                                    >
                                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                        </svg>
                                                    </a>

                                                    <button
                                                        type="button"
                                                        wire:click="abrirVistaGuiaTemario({{ $guia->id }})"
                                                        title="Ver temas"
                                                        aria-label="Ver temas"
                                                        class="inline-flex h-8 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-lg border border-blue-200 bg-blue-50/70 px-2.5 text-xs font-semibold text-blue-700 transition hover:bg-blue-100"
                                                    >
                                                        <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6h16M4 12h16M4 18h10" />
                                                        </svg>
                                                        <span>Ver temas</span>
                                                    </button>

                                                    @if ($tieneDestinosReutilizacion ?? false)
                                                        <button
                                                            type="button"
                                                            wire:click="abrirModalReutilizar({{ $guia->id }})"
                                                            title="Reutilizar en un ciclo activo"
                                                            class="inline-flex h-8 shrink-0 items-center gap-1 whitespace-nowrap rounded-lg border border-sky-200 bg-sky-50 px-2.5 text-xs font-semibold text-sky-700 transition hover:bg-sky-100"
                                                        >
                                                            <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                            </svg>
                                                            <span>Reutilizar</span>
                                                        </button>
                                                    @endif

                                                    @if (! $periodoSoloLectura && ($guia->esBorrador() || $guia->estaPublicada()))
                                                        <button
                                                            type="button"
                                                            wire:click="abrirEditarGuia({{ $guia->id }})"
                                                            title="{{ $guia->estaPublicada() ? 'Editar guía publicada' : 'Editar borrador' }}"
                                                            aria-label="{{ $guia->estaPublicada() ? 'Editar guía publicada' : 'Editar borrador' }}"
                                                            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:border-amber-200 hover:bg-amber-50 hover:text-amber-600"
                                                        >
                                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                            </svg>
                                                        </button>
                                                    @endif

                                                    {{-- Menú Más opciones (⋮) --}}
                                                    @if ($guia->esArchivo() || ! $periodoSoloLectura)
                                                    <div class="relative shrink-0" x-data="{ open: false }" @click.outside="open = false">
                                                        <button
                                                            type="button"
                                                            @click="open = !open"
                                                            title="Más opciones"
                                                            aria-label="Más opciones"
                                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-100 hover:text-slate-700"
                                                        >
                                                            <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20">
                                                                <path d="M10 6a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm0 5.5a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm0 5.5a1.5 1.5 0 110-3 1.5 1.5 0 010 3z" />
                                                            </svg>
                                                        </button>

                                                        <div
                                                            x-cloak
                                                            x-show="open"
                                                            x-transition
                                                            class="absolute right-0 z-20 mt-1.5 w-44 rounded-xl border border-slate-200 bg-white py-1.5 shadow-lg"
                                                        >
                                                            @if ($guia->esArchivo())
                                                                <a
                                                                    href="{{ route('docente.guias-estudio.descargar', $guia) }}"
                                                                    @click="open = false"
                                                                    title="Descargar archivo"
                                                                    aria-label="Descargar archivo"
                                                                    class="flex w-full items-center gap-2 px-3.5 py-2 text-left text-xs font-medium text-slate-700 hover:bg-slate-50"
                                                                >
                                                                    <svg class="h-3.5 w-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                                                    </svg>
                                                                    <span>Descargar</span>
                                                                </a>
                                                            @endif

                                                            @if (! $periodoSoloLectura)
                                                                @if ($guia->esBorrador())
                                                                    <button
                                                                        type="button"
                                                                        wire:click="publicarGuia({{ $guia->id }})"
                                                                        @click="open = false"
                                                                        class="flex w-full items-center gap-2 px-3.5 py-2 text-left text-xs font-medium text-emerald-700 hover:bg-emerald-50"
                                                                    >
                                                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                                        </svg>
                                                                        <span>Publicar</span>
                                                                    </button>
                                                                @endif

                                                                @if (! $guia->estaArchivada())
                                                                    <button
                                                                        type="button"
                                                                        wire:click="solicitarArchivar({{ $guia->id }})"
                                                                        @click="open = false"
                                                                        class="flex w-full items-center gap-2 px-3.5 py-2 text-left text-xs font-medium text-slate-700 hover:bg-slate-50"
                                                                    >
                                                                        <svg class="h-3.5 w-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4" />
                                                                        </svg>
                                                                        <span>Archivar</span>
                                                                    </button>
                                                                @endif

                                                                @if ($guia->estaArchivada())
                                                                    <button
                                                                        type="button"
                                                                        wire:click="restaurarGuia({{ $guia->id }})"
                                                                        @click="open = false"
                                                                        title="Restaurar guía"
                                                                        aria-label="Restaurar guía"
                                                                        class="flex w-full items-center gap-2 px-3.5 py-2 text-left text-xs font-medium text-emerald-700 hover:bg-emerald-50"
                                                                    >
                                                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                                                                        </svg>
                                                                        <span>Restaurar</span>
                                                                    </button>
                                                                @endif

                                                                <button
                                                                    type="button"
                                                                    wire:click="solicitarEliminar({{ $guia->id }})"
                                                                    @click="open = false"
                                                                    title="Eliminar guía"
                                                                    aria-label="Eliminar guía"
                                                                    class="flex w-full items-center gap-2 px-3.5 py-2 text-left text-xs font-medium text-red-600 hover:bg-red-50"
                                                                >
                                                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                                    </svg>
                                                                    <span>Eliminar</span>
                                                                </button>
                                                            @endif
                                                        </div>
                                                    </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        @endif
                    </div>
                </section>
            </div>
        @endif
    </div>

    {{-- =========================================================
         MODAL: SUBIR / EDITAR GUÍA DE ESTUDIO
    ========================================================== --}}
    @if ($mostrarModalGuia)
        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-900/50 p-4 backdrop-blur-[1px]">
            <div class="w-full max-w-5xl rounded-2xl border border-slate-200 bg-white shadow-2xl">
                {{-- Cabecera del modal --}}
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div class="flex items-center gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-600 text-white shadow-sm">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-slate-900">
                            {{ $guiaEditandoId !== null ? ($guiaEditandoEstaPublicada ? 'Editar guía publicada' : 'Editar guía de estudio') : 'Subir guía de estudio' }}
                        </h3>
                    </div>

                    <button
                        type="button"
                        wire:click="cerrarModalGuia"
                        aria-label="Cerrar modal"
                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Cuerpo en dos columnas --}}
                <div class="max-h-[76vh] overflow-y-auto px-6 py-5">
                    @error('guia')
                        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-3.5 py-2.5 text-xs font-medium text-red-700">
                            {{ $message }}
                        </div>
                    @enderror

                    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">

                        {{-- COLUMNA IZQUIERDA: INFORMACIÓN DE LA GUÍA --}}
                        <div class="space-y-4 rounded-2xl border border-slate-200/80 bg-slate-50/60 p-5 lg:col-span-7">
                            <div class="flex items-center gap-2">
                                <svg class="h-5 w-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <h4 class="text-base font-bold text-slate-900">Información de la guía</h4>
                            </div>

                            {{-- Nombre de la guía --}}
                            <div>
                                <label class="block text-xs font-semibold text-slate-700">
                                    Nombre de la guía
                                    <input
                                        type="text"
                                        wire:model="formTitulo"
                                        placeholder="Ej. Guía de repaso - Unidad 2"
                                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >
                                </label>
                                @error('formTitulo')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Seleccionar grupo + Tema compacto --}}
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
                                <div class="sm:col-span-8">
                                    <label class="block text-xs font-semibold text-slate-700">
                                        Seleccionar grupo
                                        <div class="relative mt-1.5">
                                            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                                </svg>
                                            </span>
                                            <select
                                                wire:model.live="formGrupoId"
                                                class="w-full rounded-xl border border-slate-200 bg-white py-2 pl-9 pr-3 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                            >
                                                <option value="">Selecciona un grupo</option>
                                                @foreach ($grupos as $grupo)
                                                    <option value="{{ $grupo->id }}">
                                                        {{ $grupo->materia?->nombre ?? 'Materia' }}, {{ $grupo->etiquetaCiclo() }}, {{ $grupo->dia_clase ?: 'Sin día' }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </label>
                                    @error('formGrupoId')
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="sm:col-span-4">
                                    <label class="block text-xs font-semibold text-slate-700">
                                        Tema
                                        <input
                                            type="text"
                                            wire:model="formTema"
                                            placeholder="Ej. Unidad 2"
                                            class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                        >
                                    </label>
                                    @error('formTema')
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                            {{-- Fecha de envío + Hora de envío --}}
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700">
                                        <span class="inline-flex items-center gap-1.5">
                                            <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                            </svg>
                                            <span>Fecha de envío</span>
                                        </span>
                                        <input
                                            type="date"
                                            wire:model="formFechaEnvio"
                                            class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                        >
                                    </label>
                                    @error('formFechaEnvio')
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-slate-700">
                                        <span class="inline-flex items-center gap-1.5">
                                            <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                            <span>Hora de envío</span>
                                        </span>
                                        <input
                                            type="time"
                                            wire:model="formHoraEnvio"
                                            class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                        >
                                    </label>
                                    @error('formHoraEnvio')
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                            @if (! $guiaEditandoEstaPublicada)
                                {{-- Toggle switch Programar publicación --}}
                                <div class="pt-0.5">
                                    <label class="flex cursor-pointer items-start gap-3">
                                        <div class="relative mt-0.5 shrink-0">
                                            <input
                                                type="checkbox"
                                                wire:model.live="formProgramarPublicacion"
                                                class="peer sr-only"
                                            >
                                            <div class="h-6 w-11 rounded-full bg-slate-300 transition peer-checked:bg-blue-600"></div>
                                            <div class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></div>
                                        </div>
                                        <div>
                                            <span class="block text-sm font-semibold text-slate-800">Programar publicación</span>
                                            <span class="block text-xs text-slate-500">La guía se publicará automáticamente en la fecha seleccionada.</span>
                                        </div>
                                    </label>
                                </div>

                                {{-- Fecha y hora de publicación programada --}}
                                @if ($formProgramarPublicacion)
                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div>
                                            <label class="block text-xs font-semibold text-slate-700">
                                                <span class="inline-flex items-center gap-1.5">
                                                    <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                                    </svg>
                                                    <span>Fecha de publicación</span>
                                                </span>
                                                <input
                                                    type="date"
                                                    wire:model="formFechaPublicacion"
                                                    class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                                >
                                            </label>
                                            @error('formFechaPublicacion')
                                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div>
                                            <label class="block text-xs font-semibold text-slate-700">
                                                <span class="inline-flex items-center gap-1.5">
                                                    <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                    </svg>
                                                    <span>Hora de publicación</span>
                                                </span>
                                                <input
                                                    type="time"
                                                    wire:model="formHoraPublicacion"
                                                    class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                                >
                                            </label>
                                            @error('formHoraPublicacion')
                                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    </div>
                                @endif
                            @endif

                            {{-- Descripción --}}
                            <div>
                                <label class="block text-xs font-semibold text-slate-700">
                                    Descripción
                                    <textarea
                                        wire:model="formDescripcion"
                                        rows="2"
                                        placeholder="Repasa los conceptos vistos en clase y desarrolla los ejercicios prácticos."
                                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    ></textarea>
                                </label>
                                @error('formDescripcion')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Material de apoyo --}}
                            <div class="space-y-2.5 pt-1">
                                <div class="flex items-center gap-2">
                                    <svg class="h-4 w-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                                    </svg>
                                    <span class="text-sm font-bold text-slate-800">Material de apoyo</span>
                                </div>

                                @error('formMaterial')
                                    <div class="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                                        {{ $message }}
                                    </div>
                                @enderror

                                {{-- Tarjeta: Archivo o documento --}}
                                <div class="rounded-xl border border-slate-200 bg-white p-3.5">
                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                        <div class="flex items-center gap-3">
                                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-red-500 text-[11px] font-extrabold tracking-tight text-white shadow-sm">
                                                PDF
                                            </div>
                                            <div>
                                                <p class="text-sm font-semibold text-slate-800">Archivo o documento</p>
                                                <p class="text-xs text-slate-500">PDF o DOCX (máx. 10 MB)</p>
                                            </div>
                                        </div>

                                        <div>
                                            <label
                                                for="guia-archivo-input-{{ $guiaEditandoId ?? 'nueva' }}-{{ $archivoInputKey }}"
                                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700"
                                            >
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z" />
                                                </svg>
                                                <span>Seleccionar archivo</span>
                                            </label>
                                            <input
                                                id="guia-archivo-input-{{ $guiaEditandoId ?? 'nueva' }}-{{ $archivoInputKey }}"
                                                wire:key="guia-archivo-{{ $guiaEditandoId ?? 'nueva' }}-{{ $archivoInputKey }}"
                                                type="file"
                                                wire:model="formArchivo"
                                                accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt"
                                                class="sr-only"
                                            >
                                        </div>
                                    </div>

                                    <div wire:loading wire:target="formArchivo" class="mt-2 text-xs font-medium text-blue-600">
                                        Cargando archivo...
                                    </div>

                                    @if ($formArchivo || ($archivoExistenteNombre && ! $formEliminarArchivoExistente))
                                        <div class="mt-2.5 flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs text-slate-700">
                                            <span class="truncate font-medium">
                                                {{ $formArchivo ? $formArchivo->getClientOriginalName() : $archivoExistenteNombre }}
                                            </span>
                                            <button
                                                type="button"
                                                wire:click="quitarArchivo"
                                                title="Quitar archivo"
                                                aria-label="Quitar archivo"
                                                class="rounded p-0.5 text-slate-400 transition hover:bg-slate-200 hover:text-slate-700"
                                            >
                                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                </svg>
                                            </button>
                                        </div>
                                    @endif

                                    @error('formArchivo')
                                        <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- Tarjeta opcional: Redactar / editar contenido de la guía (PDF) --}}
                                @if ($columnasContenidoIaDisponibles ?? false)
                                    <div class="space-y-2.5 rounded-xl border border-slate-200 bg-white p-3.5">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <div class="flex items-center gap-2.5">
                                                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-violet-50 text-violet-600">
                                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                    </svg>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-semibold text-slate-800">Contenido de la guía (PDF)</p>
                                                    <p class="text-xs text-slate-500">Edita o redacta el texto para regenerar el PDF automáticamente.</p>
                                                </div>
                                            </div>

                                            <button
                                                type="button"
                                                wire:click="alternarEditorContenido"
                                                class="inline-flex items-center gap-1 rounded-xl border border-violet-200 bg-violet-50 px-3 py-1.5 text-xs font-semibold text-violet-700 transition hover:bg-violet-100"
                                            >
                                                {{ $formTieneContenidoEditable ? 'Ocultar editor' : 'Redactar / editar contenido de la guía (PDF)' }}
                                            </button>
                                        </div>

                                        @if ($formTieneContenidoEditable)
                                            <div
                                                wire:key="editor-guia-{{ $guiaEditandoId ?? 'nueva' }}-{{ $editorContenidoVersion }}"
                                                x-data="window.crearEditorContenidoGuia($wire)"
                                                @guia-editor-quitar-imagen.window="quitarTodosChipsDeClave($event.detail.clave)"
                                                class="space-y-2.5"
                                            >
                                                <div class="flex flex-wrap items-center justify-between gap-2">
                                                    <div class="flex items-center gap-2">
                                                        <button
                                                            type="button"
                                                            @click="abrirSelectorImagenes()"
                                                            :disabled="subiendoImagen"
                                                            class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1.5 text-xs font-semibold text-blue-700 transition hover:bg-blue-100 disabled:cursor-not-allowed disabled:opacity-50"
                                                        >
                                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                                            </svg>
                                                            <span>Insertar imagen</span>
                                                        </button>

                                                        <input
                                                            x-ref="inputImagenGuia"
                                                            type="file"
                                                            accept="image/jpeg,image/png,image/webp"
                                                            multiple
                                                            @change="procesarArchivosImagen($event)"
                                                            class="sr-only"
                                                        >

                                                        <span
                                                            x-show="subiendoImagen"
                                                            x-cloak
                                                            x-text="progresoSubidaTexto || 'Cargando imagen...'"
                                                            class="text-xs font-medium text-blue-600"
                                                        ></span>
                                                    </div>

                                                    @if ($formImagenesGuia !== [])
                                                        <span class="text-[11px] font-medium text-slate-500">
                                                            {{ count($formImagenesGuia) }}/{{ \App\Services\GuiaEstudioService::MAX_IMAGENES_GUIA }} {{ count($formImagenesGuia) === 1 ? 'imagen' : 'imágenes' }}
                                                        </span>
                                                    @endif
                                                </div>

                                                <div wire:ignore>
                                                    <div
                                                        x-ref="editorContenido"
                                                        contenteditable="true"
                                                        role="textbox"
                                                        aria-multiline="true"
                                                        aria-label="Contenido de la guía (PDF)"
                                                        data-placeholder="# Título de la sección&#10;Escribe el contenido de la guía en texto o Markdown ligero..."
                                                        @input="sincronizarConWire(); guardarSeleccion();"
                                                        @keydown="manejarTecla($event)"
                                                        @keyup="guardarSeleccion()"
                                                        @mouseup="guardarSeleccion()"
                                                        @click="manejarClickEditor($event)"
                                                        @blur="guardarSeleccion(); convertirTokensSueltosEnChips();"
                                                        @paste="manejarPegado($event)"
                                                        class="guia-editor-contenido min-h-[180px] max-h-[340px] w-full overflow-y-auto rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2.5 text-xs text-slate-800 focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-100"
                                                    ></div>
                                                </div>

                                                <p class="text-[11px] text-slate-500">
                                                    Si guardas o publicas sin adjuntar un archivo externo, el PDF de la guía se regenerará con este contenido.
                                                </p>

                                                <p
                                                    x-show="errorSubidaCliente !== ''"
                                                    x-cloak
                                                    x-text="errorSubidaCliente"
                                                    class="text-xs text-red-600"
                                                ></p>

                                                @error('formImagenNueva')
                                                    <p class="text-xs text-red-600">{{ $message }}</p>
                                                @enderror

                                                @error('formContenidoDocumento')
                                                    <p class="text-xs text-red-600">{{ $message }}</p>
                                                @enderror

                                                @if ($formImagenesGuia !== [])
                                                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                                                        <div class="mb-2 flex items-center justify-between gap-2">
                                                            <p class="text-xs font-semibold text-slate-700">
                                                                Imágenes disponibles en la guía
                                                            </p>
                                                            <span class="text-[11px] text-slate-500">
                                                                Haz clic en una miniatura para ubicarla
                                                            </span>
                                                        </div>

                                                        <div class="grid grid-cols-3 gap-2.5 sm:grid-cols-4">
                                                            @foreach ($formImagenesGuia as $img)
                                                                @php
                                                                    $imgClave = (string) ($img['clave'] ?? '');
                                                                    $imgEsIa = ($img['origen'] ?? '') === 'visual_ia';
                                                                    $imgDesc = trim((string) (($img['titulo'] ?? '') ?: ($img['nombre'] ?? $imgClave)));
                                                                @endphp
                                                                <div
                                                                    wire:key="guia-miniatura-{{ $imgClave }}"
                                                                    class="group relative rounded-xl border border-slate-200 bg-white p-1.5 shadow-sm transition hover:border-blue-300 hover:shadow"
                                                                >
                                                                    <button
                                                                        type="button"
                                                                        wire:click="eliminarImagenGuia('{{ $imgClave }}')"
                                                                        @click.stop
                                                                        title="Quitar imagen de la guía"
                                                                        aria-label="Quitar {{ $imgClave }} de la guía"
                                                                        class="absolute -right-1.5 -top-1.5 z-10 inline-flex h-5 w-5 items-center justify-center rounded-full border border-slate-200 bg-white text-xs font-bold leading-none text-slate-500 shadow-sm transition hover:border-red-300 hover:bg-red-50 hover:text-red-600"
                                                                    >
                                                                        ×
                                                                    </button>

                                                                    <button
                                                                        type="button"
                                                                        @click="insertarImagenEnCursor('{{ $imgClave }}')"
                                                                        title="Insertar {{ $imgClave }} en el texto{{ $imgDesc !== '' ? ' · '.$imgDesc : '' }}"
                                                                        class="block w-full text-left"
                                                                    >
                                                                        <div class="flex h-16 w-full items-center justify-center overflow-hidden rounded-lg bg-slate-100/80">
                                                                            @if (! empty($img['preview_data_uri']))
                                                                                <img
                                                                                    src="{{ $img['preview_data_uri'] }}"
                                                                                    alt="{{ $imgDesc }}"
                                                                                    class="h-full w-full object-contain"
                                                                                >
                                                                            @else
                                                                                <svg class="h-6 w-6 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                                                                </svg>
                                                                            @endif
                                                                        </div>

                                                                        <div class="mt-1.5 flex items-center justify-between gap-1 px-0.5">
                                                                            <span class="truncate text-[11px] font-bold text-blue-700 group-hover:text-blue-800">
                                                                                {{ $imgClave }}
                                                                            </span>
                                                                            <span class="shrink-0 rounded px-1 py-0.5 text-[9px] font-semibold {{ $imgEsIa ? 'bg-violet-50 text-violet-700' : 'bg-slate-100 text-slate-600' }}">
                                                                                {{ $imgEsIa ? 'IA' : 'Img' }}
                                                                            </span>
                                                                        </div>
                                                                    </button>
                                                                </div>
                                                            @endforeach
                                                        </div>

                                                        <p class="mt-2.5 text-[11px] leading-relaxed text-slate-500">
                                                            Escribe el nombre (ej. <span class="font-semibold text-slate-700">img1</span>) o haz clic en una miniatura para ubicar la imagen en el texto. Pulsa <span class="font-semibold text-slate-700">×</span> en la ficha del texto para moverla a otro lugar, o <span class="font-semibold text-slate-700">×</span> en la miniatura para eliminarla.
                                                        </p>
                                                    </div>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                @endif

                                {{-- Tarjeta: Enlace de video --}}
                                <div class="space-y-2.5 rounded-xl border border-slate-200 bg-white p-3.5">
                                    <div class="flex items-center gap-2.5">
                                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600">
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                                            </svg>
                                        </div>
                                        <span class="text-sm font-semibold text-slate-800">Enlace de video</span>
                                    </div>

                                    <div class="space-y-2">
                                        @foreach ($formEnlaces as $indice => $enlace)
                                            <div wire:key="enlace-item-{{ $indice }}">
                                                <div class="flex items-center gap-2">
                                                    <input
                                                        type="url"
                                                        wire:model="formEnlaces.{{ $indice }}"
                                                        placeholder="Pega aquí el enlace del video (YouTube, Vimeo...)"
                                                        class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2 text-xs text-slate-800 placeholder:text-slate-400 focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-100"
                                                    >

                                                    @if (count($formEnlaces) > 1 || trim((string) $enlace) !== '')
                                                        <button
                                                            type="button"
                                                            wire:click="eliminarEnlace({{ $indice }})"
                                                            title="Quitar enlace"
                                                            aria-label="Quitar enlace"
                                                            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-400 transition hover:border-red-200 hover:bg-red-50 hover:text-red-600"
                                                        >
                                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                            </svg>
                                                        </button>
                                                    @endif
                                                </div>

                                                @error("formEnlaces.{$indice}")
                                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                                @enderror
                                            </div>
                                        @endforeach
                                    </div>

                                    @error('formEnlaces')
                                        <p class="text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                                <button
                                    type="button"
                                    wire:click="agregarEnlace"
                                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-blue-600 transition hover:text-blue-700"
                                >
                                    <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-11a1 1 0 10-2 0v2H7a1 1 0 100 2h2v2a1 1 0 102 0v-2h2a1 1 0 100-2h-2V7z" clip-rule="evenodd" />
                                    </svg>
                                    <span>Añadir otro enlace</span>
                                </button>
                            </div>
                        </div>

                        {{-- COLUMNA DERECHA: DESTINATARIOS --}}
                        <div class="flex flex-col rounded-2xl border border-slate-200 bg-white p-5 lg:col-span-5">
                            <div class="flex items-start gap-2.5">
                                <svg class="mt-0.5 h-5 w-5 shrink-0 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <div>
                                    <h4 class="text-base font-bold text-slate-900">Destinatarios</h4>
                                    <p class="text-xs text-slate-500">Estudiantes del grupo seleccionado</p>
                                </div>
                            </div>

                            <label class="mt-4 flex cursor-pointer items-center gap-2.5 text-sm font-semibold text-slate-800">
                                <input
                                    type="checkbox"
                                    wire:model.live="formEsIndividual"
                                    class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                >
                                <span>Seleccionar estudiantes individualmente</span>
                            </label>

                            <div class="relative mt-3">
                                <input
                                    type="text"
                                    wire:model.live.debounce.200ms="formBusquedaEstudiante"
                                    placeholder="Buscar estudiante..."
                                    class="w-full rounded-xl border border-slate-200 bg-white py-2 pl-3.5 pr-9 text-sm text-slate-700 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                >
                                <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-slate-400">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                    </svg>
                                </span>
                            </div>

                            <div class="mt-3 text-xs font-semibold">
                                @if ($formEsIndividual)
                                    <p class="text-blue-600" x-data>
                                        <span x-text="($wire.formEstudianteIds || []).length">{{ count($formEstudianteIds) }}</span> de {{ $estudiantesGrupoTotal }} seleccionados
                                    </p>
                                @else
                                    <p class="text-blue-600">
                                        Todos los estudiantes del grupo ({{ $estudiantesGrupoTotal }})
                                    </p>
                                @endif
                            </div>

                            @error('formEstudianteIds')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror

                            <div class="mt-2.5 max-h-[360px] flex-1 space-y-2 overflow-y-auto pr-1">
                                @if ($formGrupoId === null)
                                    <div class="rounded-xl border border-dashed border-slate-200 p-4 text-center text-xs text-slate-500">
                                        Selecciona un grupo para ver sus estudiantes.
                                    </div>
                                @elseif ($estudiantesGrupoTotal === 0)
                                    <div class="rounded-xl border border-dashed border-slate-200 p-4 text-center text-xs text-slate-500">
                                        Este grupo no tiene estudiantes inscritos aún.
                                    </div>
                                @elseif ($estudiantesGrupoModal->isEmpty())
                                    <div class="rounded-xl border border-dashed border-slate-200 p-4 text-center text-xs text-slate-500">
                                        No se encontraron estudiantes con ese criterio.
                                    </div>
                                @else
                                    @php
                                        $paletaAvatares = [
                                            'bg-blue-600',
                                            'bg-purple-600',
                                            'bg-emerald-500',
                                            'bg-amber-500',
                                            'bg-indigo-600',
                                            'bg-pink-600',
                                        ];
                                    @endphp

                                    @foreach ($estudiantesGrupoModal as $est)
                                        @php
                                            $nombreEst = trim((string) ($est->user?->name ?? 'Estudiante'));
                                            $partesNombre = preg_split('/\s+/u', $nombreEst, -1, PREG_SPLIT_NO_EMPTY) ?: ['E'];
                                            $inicialesEst = count($partesNombre) >= 2
                                                ? mb_strtoupper(mb_substr($partesNombre[0], 0, 1, 'UTF-8').mb_substr($partesNombre[1], 0, 1, 'UTF-8'), 'UTF-8')
                                                : mb_strtoupper(mb_substr($partesNombre[0], 0, 2, 'UTF-8'), 'UTF-8');
                                            $colorAvatar = $paletaAvatares[$est->id % count($paletaAvatares)];
                                        @endphp

                                        @if ($formEsIndividual)
                                            <label
                                                wire:key="est-guia-{{ $est->id }}"
                                                class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-100 bg-slate-50/50 px-3 py-2.5 transition hover:border-blue-200 hover:bg-blue-50/30"
                                            >
                                                <div class="flex min-w-0 items-center gap-3">
                                                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white {{ $colorAvatar }}">
                                                        {{ $inicialesEst }}
                                                    </div>
                                                    <div class="min-w-0">
                                                        <p class="truncate text-sm font-bold text-slate-900">{{ $nombreEst }}</p>
                                                        <p class="truncate text-xs text-slate-500">{{ $est->user?->email ?? '' }}</p>
                                                    </div>
                                                </div>

                                                <input
                                                    type="checkbox"
                                                    wire:model="formEstudianteIds"
                                                    value="{{ $est->id }}"
                                                    class="h-4 w-4 shrink-0 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                                >
                                            </label>
                                        @else
                                            <div
                                                wire:key="est-guia-{{ $est->id }}"
                                                class="flex items-center justify-between gap-3 rounded-xl border border-slate-100 bg-slate-50/50 px-3 py-2.5"
                                            >
                                                <div class="flex min-w-0 items-center gap-3">
                                                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white {{ $colorAvatar }}">
                                                        {{ $inicialesEst }}
                                                    </div>
                                                    <div class="min-w-0">
                                                        <p class="truncate text-sm font-bold text-slate-900">{{ $nombreEst }}</p>
                                                        <p class="truncate text-xs text-slate-500">{{ $est->user?->email ?? '' }}</p>
                                                    </div>
                                                </div>

                                                <span
                                                    title="Incluido en el grupo"
                                                    class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded bg-blue-100 text-blue-600"
                                                >
                                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                </span>
                                            </div>
                                        @endif
                                    @endforeach
                                @endif
                            </div>
                        </div>

                    </div>
                </div>

                {{-- Pie del modal --}}
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-b-2xl border-t border-slate-100 bg-white px-6 py-4">
                    <div class="flex items-center gap-2 text-xs text-slate-500">
                        <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>
                            @if ($formProgramarPublicacion)
                                La guía se publicará automáticamente en la fecha programada.
                            @elseif ($formEsIndividual)
                                La guía estará disponible solo para los estudiantes seleccionados.
                            @else
                                La guía estará disponible para todos los estudiantes del grupo.
                            @endif
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <button
                            type="button"
                            wire:click="cerrarModalGuia"
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                        >
                            Cancelar
                        </button>

                        @if (! $guiaEditandoEstaPublicada)
                            <button
                                type="button"
                                wire:click="guardarBorrador"
                                @disabled($periodoSoloLectura)
                                wire:loading.attr="disabled"
                                wire:target="guardarBorrador,guardarYPublicar,formArchivo,formImagenNueva"
                                class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-2 text-xs font-semibold text-blue-700 transition hover:bg-blue-100 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <span wire:loading.remove wire:target="guardarBorrador">Guardar borrador</span>
                                <span wire:loading wire:target="guardarBorrador">Guardando...</span>
                            </button>
                        @endif

                        <button
                            type="button"
                            wire:click="guardarYPublicar"
                            @disabled($periodoSoloLectura)
                            wire:loading.attr="disabled"
                            wire:target="guardarBorrador,guardarYPublicar,formArchivo,formImagenNueva"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                            </svg>
                            <span wire:loading.remove wire:target="guardarYPublicar">{{ $guiaEditandoEstaPublicada ? 'Guardar cambios' : 'Publicar guía' }}</span>
                            <span wire:loading wire:target="guardarYPublicar">Guardando...</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- =========================================================
         MODAL CONFIRMACIÓN: ELIMINAR GUÍA
    ========================================================== --}}
    @if ($guiaEliminarId !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl">
                <div class="flex items-start gap-3.5">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-red-100 text-red-600">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Eliminar guía de estudio</h3>
                        <p class="mt-1 text-xs leading-relaxed text-slate-600">
                            ¿Estás seguro de eliminar definitivamente
                            <span class="font-semibold text-slate-800">«{{ $guiaEliminarTitulo }}»</span>?
                            Esta acción eliminará el registro y su archivo adjunto y no se puede deshacer.
                        </p>
                    </div>
                </div>

                <div class="mt-5 flex justify-end gap-2.5">
                    <button
                        type="button"
                        wire:click="cancelarEliminar"
                        class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        wire:click="confirmarEliminar"
                        @disabled($periodoSoloLectura)
                        wire:loading.attr="disabled"
                        wire:target="confirmarEliminar"
                        class="rounded-xl bg-red-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="confirmarEliminar">Eliminar guía</span>
                        <span wire:loading wire:target="confirmarEliminar">Eliminando...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- =========================================================
         MODAL CONFIRMACIÓN: ARCHIVAR GUÍA
    ========================================================== --}}
    @if ($guiaArchivarId !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl">
                <div class="flex items-start gap-3.5">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-600">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Archivar guía de estudio</h3>
                        <p class="mt-1 text-xs leading-relaxed text-slate-600">
                            Al archivar
                            <span class="font-semibold text-slate-800">«{{ $guiaArchivarTitulo }}»</span>,
                            dejará de mostrarse a los estudiantes. Si permanece archivada por más de 30 días, se eliminará automáticamente del sistema.
                        </p>
                    </div>
                </div>

                <div class="mt-5 flex justify-end gap-2.5">
                    <button
                        type="button"
                        wire:click="cancelarArchivar"
                        class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        wire:click="confirmarArchivar"
                        @disabled($periodoSoloLectura)
                        wire:loading.attr="disabled"
                        wire:target="confirmarArchivar"
                        class="rounded-xl bg-amber-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-amber-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="confirmarArchivar">Archivar guía</span>
                        <span wire:loading wire:target="confirmarArchivar">Archivando...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL REUTILIZAR GUÍA DE ESTUDIO EN OTRO CICLO --}}
    @if ($mostrarModalReutilizar && $reutilizarGuiaId)
        @php
            $periodoDestSelGuia = collect($destinosReutilizacion)->firstWhere('id', (int) $reutilizarPeriodoDestinoId);
            $gruposDestGuia = is_array($periodoDestSelGuia['grupos'] ?? null) ? $periodoDestSelGuia['grupos'] : [];
        @endphp
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
            wire:click.self="cerrarModalReutilizar"
            role="dialog"
            aria-modal="true"
        >
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl" wire:click.stop>
                <h3 class="text-base font-bold text-slate-900">Reutilizar guía de estudio</h3>
                <p class="mt-1 text-xs text-slate-500">
                    Trae <strong>{{ $reutilizarGuiaTitulo }}</strong> al ciclo activo seleccionado sin duplicar el archivo ni las imágenes.
                </p>

                @error('reutilizar')
                    <div class="mt-3 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700">
                        {{ $message }}
                    </div>
                @enderror

                <div class="mt-4 space-y-3">
                    <div>
                        <label for="reut-guia-periodo" class="mb-1 block text-xs font-semibold text-slate-700">Ciclo destino</label>
                        <select
                            id="reut-guia-periodo"
                            wire:model.live="reutilizarPeriodoDestinoId"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                        >
                            @foreach ($destinosReutilizacion as $destOpt)
                                <option value="{{ $destOpt['id'] }}">{{ $destOpt['etiqueta'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="reut-guia-grupo" class="mb-1 block text-xs font-semibold text-slate-700">Asignatura destino</label>
                        <select
                            id="reut-guia-grupo"
                            wire:model="reutilizarGrupoDestinoId"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                        >
                            <option value="">Selecciona una asignatura...</option>
                            @foreach ($gruposDestGuia as $gOpt)
                                <option value="{{ $gOpt['id'] }}">{{ $gOpt['nombre'] }} · {{ $gOpt['ciclo'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    <label class="flex cursor-pointer items-center gap-2 text-xs font-medium text-slate-700">
                        <input
                            type="checkbox"
                            wire:model="reutilizarPublicarInmediatamente"
                            class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                        >
                        <span>Publicar inmediatamente en el nuevo ciclo</span>
                    </label>
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <button
                        type="button"
                        wire:click="cerrarModalReutilizar"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Cancelar
                    </button>
                    <button
                        type="button"
                        wire:click="confirmarReutilizar"
                        @disabled($gruposDestGuia === [])
                        class="rounded-xl bg-sky-600 px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-sky-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Reutilizar aquí
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
