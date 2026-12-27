@php
    $aniosSelect = range(2024, 2035);
    if (! in_array($anio, $aniosSelect, true)) {
        $aniosSelect[] = $anio;
        sort($aniosSelect);
    }

    $tarjetas = [
        [
            'clave' => 'semestral',
            'titulo' => 'Semestral (2 por año)',
            'descripcion' => '2 ciclos anuales de 18 a 20 semanas',
        ],
        [
            'clave' => 'anual_modular',
            'titulo' => 'Anual / Modular',
            'descripcion' => 'Ciclo continuo o módulos independientes',
        ],
        [
            'clave' => 'periodos_cortos',
            'titulo' => 'Periodos cortos (Trim. / Cuatrim.)',
            'descripcion' => '4 trimestres o 3 cuatrimestres al año',
        ],
        [
            'clave' => 'cursos_cortos',
            'titulo' => 'Cursos cortos',
            'descripcion' => 'Por horas, horario intensivo o flexible',
        ],
    ];

    $etiquetaPreviewSemestral = (trim($nomenclatura) !== '' ? trim($nomenclatura) : 'Período').' '.$numeroCiclo.' — '.$anio;
    $maxCicloCorto = $subtipoCorto === 'cuatrimestral' ? 3 : 4;
    $esAnualContinua = $tarjetaCiclo === 'anual_modular' && $tipoMatricula === 'inscripcion_continua';

    $metaTipoCiclo = (string) ($reglasPeriodoMeta['tipo_ciclo'] ?? '');
    $metaEsSemestralOCorto = in_array($metaTipoCiclo, ['semestral', 'trimestral', 'cuatrimestral'], true);
    $metaEsCortoTrimCuat = in_array($metaTipoCiclo, ['trimestral', 'cuatrimestral'], true);
    $metaEsAnualModular = $metaTipoCiclo === 'anual_modular';
    $metaEsCursoCorto = $metaTipoCiclo === 'cursos_cortos';
    $metaEsInstitucion = (bool) ($reglasPeriodoMeta['es_institucion'] ?? false);
    $metaTieneExtra = (bool) ($reglasPeriodoMeta['tiene_matricula_extraordinaria'] ?? false);
    $metaEsContinua = (bool) ($reglasPeriodoMeta['es_inscripcion_continua'] ?? false);
    $metaTipoHoras = $reglasPeriodoMeta['tipo_horas'] ?? null;
    $exigirAsistenciaMinima = (bool) ($reglas['asistencia_horas']['exigir_asistencia_minima'] ?? false);
@endphp

<div class="mx-auto max-w-[1440px] space-y-5">

    {{-- ENCABEZADO --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                Configuración de Períodos y Calendario
            </h1>
            <p class="mt-1 text-sm text-slate-500">
                Personaliza cómo llamas y organizas tus períodos de enseñanza, fechas de matrícula y clases.
            </p>
        </div>

        <div class="flex flex-col items-end gap-1">
            @if ($modoInstitucion)
                <span class="inline-flex items-center rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700">
                    Institución
                </span>
                <span class="text-xs font-medium text-slate-500">Modo Institucional</span>
            @else
                <span class="inline-flex items-center rounded-full border border-slate-200 bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">
                    Docente Independiente
                </span>
                <span class="text-xs font-medium text-slate-500">Modo Autónomo</span>
            @endif
        </div>
    </div>

    {{-- AVISO SI LA TABLA NO ESTÁ MIGRADA --}}
    @if (! $tablaDisponible)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 shadow-sm">
            <p class="font-semibold">Migración pendiente de la tabla <code class="rounded bg-amber-100 px-1 py-0.5 text-xs">periodos</code></p>
            <p class="mt-0.5 text-xs text-amber-700">
                Ejecuta la migración de períodos en la base de datos para habilitar el guardado y la sincronización con el Calendario.
            </p>
        </div>
    @endif

    {{-- MENSAJES FLASH --}}
    @if (session('mensaje_periodos'))
        <div
            role="status"
            class="flex items-center gap-2.5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 shadow-sm"
        >
            <svg class="h-5 w-5 shrink-0 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
            </svg>
            <span>{{ session('mensaje_periodos') }}</span>
        </div>
    @endif

    @if (session('error_periodos'))
        <div
            role="alert"
            class="flex items-center gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800 shadow-sm"
        >
            <svg class="h-5 w-5 shrink-0 text-rose-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
            </svg>
            <span>{{ session('error_periodos') }}</span>
        </div>
    @endif

    {{-- GRID PRINCIPAL --}}
    <div class="grid grid-cols-1 gap-5 xl:grid-cols-12">

        {{-- COLUMNA IZQUIERDA: FORMULARIO --}}
        <section class="xl:col-span-5">
            <form
                wire:submit="guardarPeriodo"
                class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">
                            Nomenclatura y Estructura del Período
                        </h2>
                        @if ($periodoEditandoId !== null)
                            <p class="mt-0.5 text-xs font-medium text-blue-600">
                                Editando período existente ({{ $codigo }})
                            </p>
                        @endif
                    </div>
                    @if ($periodoEditandoId !== null)
                        <span class="inline-flex shrink-0 items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-blue-700 ring-1 ring-inset ring-blue-200">
                            Modo edición
                        </span>
                    @endif
                </div>

                {{-- NOMENCLATURA --}}
                <div class="mt-4">
                    <label for="periodo-nomenclatura" class="block text-sm font-medium text-slate-700">
                        ¿Cómo llamas a tus períodos de enseñanza?
                    </label>
                    <input
                        id="periodo-nomenclatura"
                        type="text"
                        wire:model.live.debounce.300ms="nomenclatura"
                        maxlength="80"
                        placeholder="Ej: Semestre, Trimestre, Curso Corto..."
                        class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-sm transition placeholder:text-slate-400 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                    >
                    <p class="mt-1.5 text-xs leading-relaxed text-slate-500">
                        Los estudiantes y docentes verán este término en matrículas, boletines y reportes. Ej: Semestre, Período, Trimestre, Curso Corto, Módulo.
                    </p>
                    @error('nomenclatura')
                        <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- TARJETAS 2x2 TIPO DE CICLO --}}
                <div class="mt-5">
                    <p class="text-sm font-semibold text-slate-800">
                        Frecuencia / Tipo de ciclo
                    </p>
                    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @foreach ($tarjetas as $tarjeta)
                            @php
                                $activa = $tarjetaCiclo === $tarjeta['clave'];
                            @endphp
                            <button
                                type="button"
                                wire:click="seleccionarTarjetaCiclo('{{ $tarjeta['clave'] }}')"
                                aria-pressed="{{ $activa ? 'true' : 'false' }}"
                                class="relative rounded-xl border p-3.5 text-left transition focus:outline-none focus:ring-2 focus:ring-blue-600/25 {{ $activa ? 'border-blue-600 bg-blue-50/60 ring-1 ring-blue-600' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/70' }}"
                            >
                                @if ($activa)
                                    <span class="absolute -top-2.5 right-2.5 inline-flex items-center gap-1 rounded-full bg-blue-600 px-2 py-0.5 text-[10px] font-semibold text-white shadow-sm">
                                        <svg class="h-3 w-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                        </svg>
                                        Seleccionado
                                    </span>
                                @endif
                                <span class="block text-sm font-semibold text-slate-900">
                                    {{ $tarjeta['titulo'] }}
                                </span>
                                <span class="mt-1 block text-xs leading-snug text-slate-500">
                                    {{ $tarjeta['descripcion'] }}
                                </span>
                            </button>
                        @endforeach
                    </div>
                    @error('tarjetaCiclo')
                        <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- SECCIÓN DINÁMICA SEGÚN TIPO DE CICLO --}}
                <div class="mt-5 border-t border-slate-100 pt-5">
                    @if ($tarjetaCiclo === 'semestral')
                        <h3 class="text-sm font-semibold text-slate-800">Configuración Semestral</h3>

                        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-12">
                            <div class="sm:col-span-3">
                                <label for="periodo-anio-semestral" class="block text-xs font-medium text-slate-600">Año</label>
                                <select
                                    id="periodo-anio-semestral"
                                    wire:model.live="anio"
                                    class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                >
                                    @foreach ($aniosSelect as $opcionAnio)
                                        <option value="{{ $opcionAnio }}">{{ $opcionAnio }}</option>
                                    @endforeach
                                </select>
                                @error('anio')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sm:col-span-4">
                                <span class="block text-xs font-medium text-slate-600">Semestre</span>
                                <div class="mt-1 grid grid-cols-2 gap-1.5">
                                    @foreach ([1, 2] as $num)
                                        <button
                                            type="button"
                                            wire:click="seleccionarNumeroCiclo({{ $num }})"
                                            class="h-[38px] rounded-xl border text-sm font-semibold transition {{ $numeroCiclo === $num ? 'border-blue-600 bg-blue-50 text-blue-700 ring-1 ring-blue-600' : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300' }}"
                                        >
                                            {{ $num }}
                                        </button>
                                    @endforeach
                                </div>
                                @error('numeroCiclo')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sm:col-span-5">
                                <label for="periodo-codigo-semestral" class="block text-xs font-medium text-slate-600">Código</label>
                                <input
                                    id="periodo-codigo-semestral"
                                    type="text"
                                    wire:model.live.debounce.300ms="codigo"
                                    maxlength="40"
                                    class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                >
                                @error('codigo')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="mt-3.5">
                            <label for="cierre-notas-semestral" class="block text-xs font-medium text-slate-600">
                                Cierre de notas (Opc.):
                            </label>
                            <div class="mt-1 flex flex-wrap items-center gap-2.5">
                                <input
                                    id="cierre-notas-semestral"
                                    type="date"
                                    wire:model="cierreNotasFecha"
                                    class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                >
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 ring-1 ring-inset ring-blue-100">
                                    <svg class="h-3.5 w-3.5 text-blue-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <circle cx="12" cy="12" r="9" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8h.01M11 12h1v4h1" />
                                    </svg>
                                    <span>{{ $etiquetaPreviewSemestral }}</span>
                                </span>
                            </div>
                            @error('cierreNotasFecha')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                    @elseif ($tarjetaCiclo === 'periodos_cortos')
                        <h3 class="text-sm font-semibold text-slate-800">Configuración Trimestral / Cuatrimestral</h3>
                        <p class="mt-2 text-xs font-medium text-slate-600">Frecuencia del año:</p>

                        <div class="mt-1.5 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                            <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition {{ $subtipoCorto === 'trimestral' ? 'border-blue-600 bg-blue-50/50 ring-1 ring-blue-600' : 'border-slate-200 bg-white hover:border-slate-300' }}">
                                <input
                                    type="radio"
                                    value="trimestral"
                                    wire:model.live="subtipoCorto"
                                    class="mt-0.5 h-4 w-4 border-slate-300 text-blue-600 focus:ring-blue-600"
                                >
                                <span>
                                    <span class="block text-xs font-semibold text-slate-900">Trimestral (4 al año)</span>
                                    <span class="mt-0.5 block text-[11px] text-slate-500">— 3 meses por ciclo</span>
                                </span>
                            </label>

                            <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition {{ $subtipoCorto === 'cuatrimestral' ? 'border-blue-600 bg-blue-50/50 ring-1 ring-blue-600' : 'border-slate-200 bg-white hover:border-slate-300' }}">
                                <input
                                    type="radio"
                                    value="cuatrimestral"
                                    wire:model.live="subtipoCorto"
                                    class="mt-0.5 h-4 w-4 border-slate-300 text-blue-600 focus:ring-blue-600"
                                >
                                <span>
                                    <span class="block text-xs font-semibold text-slate-900">Cuatrimestral (3 al año)</span>
                                    <span class="mt-0.5 block text-[11px] text-slate-500">— 4 meses por ciclo</span>
                                </span>
                            </label>
                        </div>

                        <div class="mt-3.5 grid grid-cols-1 gap-3 sm:grid-cols-12">
                            <div class="sm:col-span-3">
                                <label for="periodo-anio-corto" class="block text-xs font-medium text-slate-600">Año</label>
                                <select
                                    id="periodo-anio-corto"
                                    wire:model.live="anio"
                                    class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                >
                                    @foreach ($aniosSelect as $opcionAnio)
                                        <option value="{{ $opcionAnio }}">{{ $opcionAnio }}</option>
                                    @endforeach
                                </select>
                                @error('anio')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sm:col-span-5">
                                <span class="block text-xs font-medium text-slate-600">Ciclo</span>
                                <div class="mt-1 flex flex-wrap gap-1.5">
                                    @for ($num = 1; $num <= $maxCicloCorto; $num++)
                                        <button
                                            type="button"
                                            wire:click="seleccionarNumeroCiclo({{ $num }})"
                                            class="h-[38px] w-9 rounded-xl border text-sm font-semibold transition {{ $numeroCiclo === $num ? 'border-blue-600 bg-blue-50 text-blue-700 ring-1 ring-blue-600' : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300' }}"
                                        >
                                            {{ $num }}
                                        </button>
                                    @endfor
                                </div>
                                @error('numeroCiclo')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sm:col-span-4">
                                <label for="periodo-codigo-corto" class="block text-xs font-medium text-slate-600">Código</label>
                                <input
                                    id="periodo-codigo-corto"
                                    type="text"
                                    wire:model.live.debounce.300ms="codigo"
                                    maxlength="40"
                                    class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                >
                                @error('codigo')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="mt-3.5">
                            <label for="cierre-notas-corto" class="block text-xs font-medium text-slate-600">
                                Cierre de notas (Opcional):
                            </label>
                            <input
                                id="cierre-notas-corto"
                                type="date"
                                wire:model="cierreNotasFecha"
                                class="mt-1 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                            >
                            @error('cierreNotasFecha')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                    @elseif ($tarjetaCiclo === 'anual_modular')
                        <h3 class="text-sm font-semibold text-slate-800">Configuración Anual / Modular</h3>

                        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-12">
                            <div class="sm:col-span-3">
                                <label for="periodo-anio-anual" class="block text-xs font-medium text-slate-600">Año</label>
                                <select
                                    id="periodo-anio-anual"
                                    wire:model.live="anio"
                                    class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                >
                                    @foreach ($aniosSelect as $opcionAnio)
                                        <option value="{{ $opcionAnio }}">{{ $opcionAnio }}</option>
                                    @endforeach
                                </select>
                                @error('anio')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sm:col-span-5">
                                <label for="periodo-nombre-anual" class="block text-xs font-medium text-slate-600">
                                    Nombre del ciclo o módulo
                                </label>
                                <input
                                    id="periodo-nombre-anual"
                                    type="text"
                                    wire:model="nombreCiclo"
                                    maxlength="120"
                                    placeholder="Año Lectivo {{ $anio }}"
                                    class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                >
                                @error('nombreCiclo')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sm:col-span-4">
                                <label for="periodo-codigo-anual" class="block text-xs font-medium text-slate-600">Código</label>
                                <input
                                    id="periodo-codigo-anual"
                                    type="text"
                                    wire:model.live.debounce.300ms="codigo"
                                    maxlength="40"
                                    class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                >
                                @error('codigo')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="mt-3.5">
                            <span class="block text-xs font-medium text-slate-600">Tipo de matrícula:</span>
                            <div class="mt-1.5 flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    wire:click="seleccionarTipoMatricula('fechas_fijas')"
                                    class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-semibold transition {{ $tipoMatricula === 'fechas_fijas' ? 'border-blue-600 bg-blue-50 text-blue-700 ring-1 ring-blue-600' : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300' }}"
                                >
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                                    </svg>
                                    <span>Fechas fijas</span>
                                </button>

                                <button
                                    type="button"
                                    wire:click="seleccionarTipoMatricula('inscripcion_continua')"
                                    class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-semibold transition {{ $tipoMatricula === 'inscripcion_continua' ? 'border-blue-600 bg-blue-50 text-blue-700 ring-1 ring-blue-600' : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300' }}"
                                >
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                                    </svg>
                                    <span>Inscripción continua abierta</span>
                                </button>
                            </div>
                            @error('tipoMatricula')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="mt-3.5">
                            <label for="cierre-notas-anual" class="block text-xs font-medium text-slate-600">
                                Cierre de notas (Opcional):
                            </label>
                            <input
                                id="cierre-notas-anual"
                                type="date"
                                wire:model="cierreNotasFecha"
                                class="mt-1 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                            >
                            @error('cierreNotasFecha')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                    @else
                        {{-- CURSOS CORTOS --}}
                        <h3 class="text-sm font-semibold text-slate-800">Horas del Curso</h3>

                        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-12">
                            <div class="sm:col-span-4">
                                <label for="periodo-anio-curso" class="block text-xs font-medium text-slate-600">Año</label>
                                <select
                                    id="periodo-anio-curso"
                                    wire:model.live="anio"
                                    class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                >
                                    @foreach ($aniosSelect as $opcionAnio)
                                        <option value="{{ $opcionAnio }}">{{ $opcionAnio }}</option>
                                    @endforeach
                                </select>
                                @error('anio')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sm:col-span-8">
                                <label for="periodo-codigo-curso" class="block text-xs font-medium text-slate-600">Código</label>
                                <input
                                    id="periodo-codigo-curso"
                                    type="text"
                                    wire:model.live.debounce.300ms="codigo"
                                    maxlength="40"
                                    class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                >
                                @error('codigo')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="mt-3">
                            <label for="periodo-nombre-curso" class="block text-xs font-medium text-slate-600">
                                Nombre del curso (Opcional)
                            </label>
                            <input
                                id="periodo-nombre-curso"
                                type="text"
                                wire:model="nombreCiclo"
                                maxlength="120"
                                placeholder="Ej: Curso Corto — Excel Avanzado"
                                class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                            >
                            @error('nombreCiclo')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="mt-3">
                            <label for="periodo-numero-horas" class="block text-xs font-medium text-slate-600">
                                Número de horas
                            </label>
                            <div class="mt-1 flex items-center gap-2.5">
                                <input
                                    id="periodo-numero-horas"
                                    type="number"
                                    min="1"
                                    max="2000"
                                    wire:model="numeroHoras"
                                    class="w-24 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                >
                                <span class="text-sm font-medium text-slate-600">Horas</span>
                            </div>
                            @error('numeroHoras')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="mt-3.5">
                            <p class="text-xs font-medium text-slate-600">Tipo de horario / intensidad:</p>
                            <div class="mt-1.5 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition {{ $tipoHoras === 'intensivas' ? 'border-blue-600 bg-blue-50/50 ring-1 ring-blue-600' : 'border-slate-200 bg-white hover:border-slate-300' }}">
                                    <input
                                        type="radio"
                                        value="intensivas"
                                        wire:model.live="tipoHoras"
                                        class="mt-0.5 h-4 w-4 border-slate-300 text-blue-600 focus:ring-blue-600"
                                    >
                                    <span>
                                        <span class="flex items-center gap-1 text-xs font-semibold text-slate-900">
                                            <svg class="h-3.5 w-3.5 text-orange-500" fill="currentColor" viewBox="0 0 24 24">
                                                <path d="M12.75 2.25c.35 3.1-.7 5.2-2.25 6.8-.9-1.1-1.35-2.3-1.45-3.55C6.8 7.5 5.25 10.2 5.25 13.5a6.75 6.75 0 0 0 13.5 0c0-3.6-2.1-6.9-6-11.25Z" />
                                            </svg>
                                            Intensivas
                                        </span>
                                        <span class="mt-0.5 block text-[11px] leading-snug text-slate-500">Horario intensivo para terminar rápido</span>
                                    </span>
                                </label>

                                <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition {{ $tipoHoras === 'flexibles' ? 'border-blue-600 bg-blue-50/50 ring-1 ring-blue-600' : 'border-slate-200 bg-white hover:border-slate-300' }}">
                                    <input
                                        type="radio"
                                        value="flexibles"
                                        wire:model.live="tipoHoras"
                                        class="mt-0.5 h-4 w-4 border-slate-300 text-blue-600 focus:ring-blue-600"
                                    >
                                    <span>
                                        <span class="flex items-center gap-1 text-xs font-semibold text-slate-900">
                                            <svg class="h-3.5 w-3.5 text-emerald-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 21V9m0 0c0-3.5 2.5-6 6-6 0 3.5-2.5 6-6 6Zm0 3c0-3-2-5-5-5 0 3 2 5 5 5Z" />
                                            </svg>
                                            Flexibles
                                        </span>
                                        <span class="mt-0.5 block text-[11px] leading-snug text-slate-500">Horarios más flexibles</span>
                                    </span>
                                </label>
                            </div>
                            @error('tipoHoras')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="mt-3.5">
                            <label for="cierre-notas-curso" class="block text-xs font-medium text-slate-600">
                                Cierre de notas (Opcional):
                            </label>
                            <input
                                id="cierre-notas-curso"
                                type="date"
                                wire:model="cierreNotasFecha"
                                class="mt-1 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                            >
                            @error('cierreNotasFecha')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif
                </div>

                {{-- FECHAS DEL PERÍODO --}}
                <div class="mt-5 space-y-3.5 border-t border-slate-100 pt-5">
                    <h3 class="text-sm font-semibold text-slate-800">Fechas del Período</h3>

                    {{-- Matrícula --}}
                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-medium text-slate-600">
                                Fechas de Matrícula (Inicio — Fin)
                            </span>
                            @if ($esAnualContinua)
                                <span class="text-[11px] font-medium text-blue-600">
                                    Opcional en inscripción continua abierta
                                </span>
                            @endif
                        </div>

                        <div class="mt-1.5 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                            <div>
                                <div class="flex overflow-hidden rounded-xl border border-slate-300 bg-white focus-within:border-blue-600 focus-within:ring-2 focus-within:ring-blue-600/15">
                                    <span class="flex items-center border-r border-slate-200 bg-slate-50 px-2.5 text-xs font-medium text-slate-500">Inicio</span>
                                    <input
                                        type="date"
                                        wire:model="matriculaInicio"
                                        aria-label="Fecha de inicio de matrícula"
                                        class="w-full border-0 bg-transparent px-2.5 py-2 text-xs text-slate-800 focus:outline-none focus:ring-0"
                                    >
                                </div>
                                @error('matriculaInicio')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <div class="flex overflow-hidden rounded-xl border border-slate-300 bg-white focus-within:border-blue-600 focus-within:ring-2 focus-within:ring-blue-600/15">
                                    <span class="flex items-center border-r border-slate-200 bg-slate-50 px-2.5 text-xs font-medium text-slate-500">Fin</span>
                                    <input
                                        type="date"
                                        wire:model="matriculaFin"
                                        aria-label="Fecha de fin de matrícula"
                                        class="w-full border-0 bg-transparent px-2.5 py-2 text-xs text-slate-800 focus:outline-none focus:ring-0"
                                    >
                                </div>
                                @error('matriculaFin')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </div>

                    {{-- Matrícula extraordinaria (semestral, periodos cortos y anual/modular) --}}
                    @if ($tarjetaCiclo !== 'cursos_cortos')
                        <div>
                            <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-slate-700">
                                <input
                                    type="checkbox"
                                    wire:model.live="tieneMatriculaExtraordinaria"
                                    class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600"
                                >
                                <span>Agregar fecha de matrícula extraordinaria</span>
                            </label>

                            @if ($tieneMatriculaExtraordinaria)
                                <div class="mt-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                                    <span class="block text-xs font-medium text-slate-600">
                                        Matrícula extraordinaria (Inicio — Fin)
                                    </span>
                                    <div class="mt-1.5 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                        <div>
                                            <div class="flex overflow-hidden rounded-xl border border-slate-300 bg-white focus-within:border-blue-600 focus-within:ring-2 focus-within:ring-blue-600/15">
                                                <span class="flex items-center border-r border-slate-200 bg-slate-50 px-2.5 text-xs font-medium text-slate-500">Inicio</span>
                                                <input
                                                    type="date"
                                                    wire:model="matriculaExtraInicio"
                                                    aria-label="Fecha de inicio de matrícula extraordinaria"
                                                    class="w-full border-0 bg-transparent px-2.5 py-2 text-xs text-slate-800 focus:outline-none focus:ring-0"
                                                >
                                            </div>
                                            @error('matriculaExtraInicio')
                                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div>
                                            <div class="flex overflow-hidden rounded-xl border border-slate-300 bg-white focus-within:border-blue-600 focus-within:ring-2 focus-within:ring-blue-600/15">
                                                <span class="flex items-center border-r border-slate-200 bg-slate-50 px-2.5 text-xs font-medium text-slate-500">Fin</span>
                                                <input
                                                    type="date"
                                                    wire:model="matriculaExtraFin"
                                                    aria-label="Fecha de fin de matrícula extraordinaria"
                                                    class="w-full border-0 bg-transparent px-2.5 py-2 text-xs text-slate-800 focus:outline-none focus:ring-0"
                                                >
                                            </div>
                                            @error('matriculaExtraFin')
                                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- Clases --}}
                    <div>
                        <span class="block text-xs font-medium text-slate-600">
                            Fechas de Clases (Inicio — Fin)
                        </span>
                        <div class="mt-1.5 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                            <div>
                                <div class="flex overflow-hidden rounded-xl border border-slate-300 bg-white focus-within:border-blue-600 focus-within:ring-2 focus-within:ring-blue-600/15">
                                    <span class="flex items-center border-r border-slate-200 bg-slate-50 px-2.5 text-xs font-medium text-slate-500">Inicio</span>
                                    <input
                                        type="date"
                                        wire:model="clasesInicio"
                                        aria-label="Fecha de inicio de clases"
                                        class="w-full border-0 bg-transparent px-2.5 py-2 text-xs text-slate-800 focus:outline-none focus:ring-0"
                                    >
                                </div>
                                @error('clasesInicio')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <div class="flex overflow-hidden rounded-xl border border-slate-300 bg-white focus-within:border-blue-600 focus-within:ring-2 focus-within:ring-blue-600/15">
                                    <span class="flex items-center border-r border-slate-200 bg-slate-50 px-2.5 text-xs font-medium text-slate-500">Fin</span>
                                    <input
                                        type="date"
                                        wire:model="clasesFin"
                                        aria-label="Fecha de fin de clases"
                                        class="w-full border-0 bg-transparent px-2.5 py-2 text-xs text-slate-800 focus:outline-none focus:ring-0"
                                    >
                                </div>
                                @error('clasesFin')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <p class="flex items-start gap-1.5 rounded-xl bg-slate-50 px-3 py-2 text-[11px] leading-relaxed text-slate-500">
                        <svg class="mt-0.5 h-3.5 w-3.5 shrink-0 text-blue-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <circle cx="12" cy="12" r="9" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8h.01M11 12h1v4h1" />
                        </svg>
                        <span>
                            Las fechas configuradas (matrícula, extraordinaria, cierre de notas y clases) se sincronizan automáticamente con el Calendario cuando el ciclo está activo y en vigencia.
                        </span>
                    </p>
                </div>

                {{-- PIE DEL FORMULARIO --}}
                <div class="mt-5 flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-100 pt-4">
                    @if ($periodoEditandoId !== null)
                        <button
                            type="button"
                            wire:click="nuevoPeriodo"
                            class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                        >
                            Cancelar edición
                        </button>
                    @endif

                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        wire:target="guardarPeriodo"
                        class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-600/30 disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        <svg wire:loading.remove wire:target="guardarPeriodo" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17.593 3.322c1.1.128 1.907 1.077 1.907 2.185V21L12 17.25 4.5 21V5.507c0-1.108.806-2.057 1.907-2.185a48.507 48.507 0 0 1 11.186 0Z" />
                        </svg>
                        <svg wire:loading wire:target="guardarPeriodo" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z" />
                        </svg>
                        <span wire:loading.remove wire:target="guardarPeriodo">Guardar</span>
                        <span wire:loading wire:target="guardarPeriodo">Guardando…</span>
                    </button>
                </div>
            </form>
        </section>

        {{-- COLUMNA DERECHA: LISTADO --}}
        <section class="xl:col-span-7">
            <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                    <h2 class="text-base font-bold text-slate-900">
                        Períodos y duraciones creadas
                    </h2>
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
                        {{ $resumen['total'] }} {{ $resumen['total'] === 1 ? 'creado' : 'creados' }} · {{ $resumen['activos'] }} {{ $resumen['activos'] === 1 ? 'activo' : 'activos' }}
                    </span>
                </div>

                {{-- BARRA DE FILTROS --}}
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 sm:px-6">
                    <div class="flex items-center gap-2.5">
                        <label for="filtro-anio-periodos" class="text-xs font-medium text-slate-600">
                            Filtrar por Año:
                        </label>
                        <select
                            id="filtro-anio-periodos"
                            wire:model.live="anioFiltro"
                            class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-800 shadow-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                        >
                            <option value="todos">Todos los años</option>
                            @foreach ($aniosDisponibles as $anioDisponible)
                                <option value="{{ $anioDisponible }}">{{ $anioDisponible }}</option>
                            @endforeach
                        </select>
                    </div>

                    <button
                        type="button"
                        wire:click="nuevoPeriodo"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-600/30"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        <span>Crear Nuevo</span>
                    </button>
                </div>

                {{-- TABLA --}}
                @if (count($periodos) === 0)
                    <div class="border-t border-slate-100 px-6 py-14 text-center">
                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                            </svg>
                        </div>
                        <p class="mt-3 text-sm font-semibold text-slate-700">
                            No hay períodos registrados{{ $anioFiltro !== 'todos' ? " para el año {$anioFiltro}" : '' }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">
                            Completa el formulario de la izquierda y pulsa «Guardar» para crear tu primer período o curso.
                        </p>
                    </div>
                @else
                    <div class="overflow-x-auto border-t border-slate-100">
                        <table class="min-w-full divide-y divide-slate-100 text-left text-sm">
                            <thead class="bg-slate-50/70">
                                <tr>
                                    <th class="px-5 py-3 text-xs font-semibold text-slate-600 sm:px-6">Nombre del Período / Curso</th>
                                    <th class="px-3 py-3 text-xs font-semibold text-slate-600">Matrículas</th>
                                    <th class="px-3 py-3 text-xs font-semibold text-slate-600">Clases</th>
                                    <th class="px-3 py-3 text-center text-xs font-semibold text-slate-600">Acciones</th>
                                    <th class="px-5 py-3 text-xs font-semibold text-slate-600 sm:px-6">Estado</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @foreach ($periodos as $item)
                                    <tr wire:key="periodo-fila-{{ $item['id'] }}" class="transition hover:bg-slate-50/60">
                                        <td class="px-5 py-3.5 align-top sm:px-6">
                                            <p class="font-semibold text-slate-900">{{ $item['nombre'] }}</p>
                                            <p class="mt-0.5 text-xs text-slate-500">
                                                {{ $item['codigo'] }} · {{ $item['tipo_etiqueta'] }}
                                            </p>
                                            @if ($item['activo'] && ! $item['es_vigente'])
                                                <span class="mt-1.5 inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700 ring-1 ring-inset ring-amber-200">
                                                    {{ $item['estado_vigencia_label'] }}
                                                </span>
                                            @endif
                                        </td>

                                        <td class="px-3 py-3.5 align-top text-xs leading-relaxed text-slate-700">
                                            <span class="block whitespace-nowrap">{{ $item['matricula_rango'] }}</span>
                                            @if (! empty($item['matricula_extra_rango']))
                                                <span class="mt-0.5 block text-[11px] text-slate-500">
                                                    Extra: {{ $item['matricula_extra_rango'] }}
                                                </span>
                                            @endif
                                        </td>

                                        <td class="px-3 py-3.5 align-top text-xs leading-relaxed text-slate-700">
                                            <span class="block whitespace-nowrap">{{ $item['clases_rango'] }}</span>
                                        </td>

                                        <td class="px-3 py-3.5 align-top">
                                            <div class="flex items-center justify-center gap-1.5">
                                                {{-- 1. Editar --}}
                                                <button
                                                    type="button"
                                                    wire:click="editarPeriodo({{ $item['id'] }})"
                                                    title="Editar período"
                                                    aria-label="Editar {{ $item['nombre'] }}"
                                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900"
                                                >
                                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125" />
                                                    </svg>
                                                </button>

                                                {{-- 2. Configurar reglas (centro) --}}
                                                <button
                                                    type="button"
                                                    wire:click="abrirModalReglas({{ $item['id'] }})"
                                                    title="Configurar reglas del período"
                                                    aria-label="Configurar reglas de {{ $item['nombre'] }}"
                                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700"
                                                >
                                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" />
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                                    </svg>
                                                </button>

                                                {{-- 3. Eliminar --}}
                                                <button
                                                    type="button"
                                                    wire:click="confirmarEliminacion({{ $item['id'] }})"
                                                    title="Eliminar período"
                                                    aria-label="Eliminar {{ $item['nombre'] }}"
                                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-rose-500 transition hover:border-rose-200 hover:bg-rose-50 hover:text-rose-700"
                                                >
                                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </td>

                                        <td class="px-5 py-3.5 align-top sm:px-6">
                                            <button
                                                type="button"
                                                role="switch"
                                                aria-checked="{{ $item['activo'] ? 'true' : 'false' }}"
                                                aria-label="{{ $item['activo'] ? 'Desactivar' : 'Activar' }} {{ $item['nombre'] }}"
                                                wire:click="solicitarCambioEstado({{ $item['id'] }})"
                                                class="inline-flex items-center gap-2 focus:outline-none"
                                            >
                                                <span class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition {{ $item['activo'] ? 'bg-blue-600' : 'bg-slate-200' }}">
                                                    <span class="absolute top-0.5 h-4 w-4 rounded-full bg-white shadow transition {{ $item['activo'] ? 'left-[18px]' : 'left-0.5' }}"></span>
                                                </span>
                                                <span class="text-xs font-medium {{ $item['activo'] ? 'text-slate-800' : 'text-slate-500' }}">
                                                    {{ $item['activo'] ? 'Activo' : 'Inactivo' }}
                                                </span>
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>
    </div>

    {{-- MODAL INTELIGENTE: CONFIGURAR REGLAS DEL PERIODO --}}
    @if ($modalReglasAbierto)
        <div
            x-data
            x-on:keydown.escape.window="$wire.cerrarModalReglas()"
            x-on:click.self="$wire.cerrarModalReglas()"
            role="dialog"
            aria-modal="true"
            aria-labelledby="titulo-modal-reglas"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl">
                {{-- Encabezado fijo --}}
                <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
                    <div class="min-w-0">
                        <h2 id="titulo-modal-reglas" class="text-lg font-bold text-slate-900">
                            Configurar Reglas del Periodo
                        </h2>
                        <div class="mt-1.5 flex flex-wrap items-center gap-2 text-xs text-slate-600">
                            <span class="font-semibold text-slate-800">
                                {{ $reglasPeriodoMeta['nombre'] ?? '' }} · {{ $reglasPeriodoMeta['anio'] ?? '' }}
                            </span>
                            @if (! empty($reglasPeriodoMeta['tipo_etiqueta']))
                                <span class="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-blue-700 ring-1 ring-inset ring-blue-200">
                                    {{ $reglasPeriodoMeta['tipo_etiqueta'] }}
                                </span>
                            @endif
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold ring-1 ring-inset {{ $metaEsInstitucion ? 'bg-indigo-50 text-indigo-700 ring-indigo-200' : 'bg-slate-100 text-slate-700 ring-slate-200' }}">
                                {{ $metaEsInstitucion ? 'Institución' : 'Docente Independiente' }}
                            </span>
                        </div>
                    </div>

                    <button
                        type="button"
                        wire:click="cerrarModalReglas"
                        aria-label="Cerrar modal de reglas"
                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Cuerpo con scroll --}}
                <form wire:submit="guardarReglasPeriodo" class="flex min-h-0 flex-1 flex-col">
                    <div class="flex-1 space-y-5 overflow-y-auto px-6 py-5">

                        {{-- BLOQUE 1: REGLAS BASE --}}
                        <section class="rounded-2xl border border-slate-200 bg-slate-50/50 p-4">
                            <h3 class="text-sm font-bold text-slate-900">Reglas Base</h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Parámetros académicos, de cartera y alertas aplicables a este período.
                            </p>

                            <div class="mt-4 space-y-4">
                                {{-- 1. Nota mínima aprobatoria --}}
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-12 sm:items-center">
                                    <div class="sm:col-span-8">
                                        <label for="regla-nota-minima" class="block text-sm font-medium text-slate-800">
                                            Nota mínima aprobatoria
                                        </label>
                                        <span class="text-xs text-slate-500">Escala de 0.0 a 5.0</span>
                                    </div>
                                    <div class="sm:col-span-4">
                                        <input
                                            id="regla-nota-minima"
                                            type="number"
                                            step="0.1"
                                            min="0"
                                            max="5"
                                            wire:model="reglas.academico.nota_minima_aprobatoria"
                                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                        >
                                    </div>
                                    @error('reglas.academico.nota_minima_aprobatoria')
                                        <p class="text-xs font-medium text-rose-600 sm:col-span-12">{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- 2. Permitir nivelaciones con el docente --}}
                                <div class="flex items-center justify-between gap-4 border-t border-slate-200/70 pt-3.5">
                                    <div>
                                        <p class="text-sm font-medium text-slate-800">Permitir nivelaciones con el docente</p>
                                        <p class="text-xs text-slate-500">Habilita actividades de recuperación o nivelación antes del cierre definitivo.</p>
                                    </div>
                                    <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                        <input
                                            type="checkbox"
                                            wire:model="reglas.academico.permitir_nivelaciones_docente"
                                            class="peer sr-only"
                                        >
                                        <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                    </label>
                                </div>

                                {{-- 3. Bloquear matrícula por mora + Mora máxima --}}
                                <div class="space-y-3 border-t border-slate-200/70 pt-3.5">
                                    <div class="flex items-center justify-between gap-4">
                                        <div>
                                            <p class="text-sm font-medium text-slate-800">Bloquear matrícula si el estudiante tiene saldos en mora</p>
                                            <p class="text-xs text-slate-500">Impide nuevas matrículas cuando supere la tolerancia configurada.</p>
                                        </div>
                                        <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                            <input
                                                type="checkbox"
                                                wire:model="reglas.inscripcion_cartera.bloquear_matricula_por_mora"
                                                class="peer sr-only"
                                            >
                                            <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                        </label>
                                    </div>

                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-12 sm:items-center">
                                        <div class="sm:col-span-8">
                                            <label for="regla-mora-max" class="block text-xs font-medium text-slate-700">
                                                Mora máxima permitida (COP)
                                            </label>
                                        </div>
                                        <div class="sm:col-span-4">
                                            <input
                                                id="regla-mora-max"
                                                type="number"
                                                min="0"
                                                step="1000"
                                                wire:model="reglas.inscripcion_cartera.mora_maxima_permitida_cop"
                                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                            >
                                        </div>
                                        @error('reglas.inscripcion_cartera.mora_maxima_permitida_cop')
                                            <p class="text-xs font-medium text-rose-600 sm:col-span-12">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>

                                {{-- 4. Notificaciones y alertas automáticas --}}
                                <div class="flex items-center justify-between gap-4 border-t border-slate-200/70 pt-3.5">
                                    <div>
                                        <p class="text-sm font-medium text-slate-800">Notificaciones y alertas automáticas</p>
                                        <p class="text-xs text-slate-500">Emite avisos automáticos por inasistencias reiteradas y saldos en mora.</p>
                                    </div>
                                    <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                        <input
                                            type="checkbox"
                                            wire:model="reglas.notificaciones.alertas_automaticas_inasistencia_y_mora"
                                            class="peer sr-only"
                                        >
                                        <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                    </label>
                                </div>
                            </div>
                        </section>

                        {{-- BLOQUE 2: REGLAS ESPECÍFICAS --}}
                        @if ($metaEsSemestralOCorto)
                            {{-- Trimestral / Cuatrimestral: Esquema de cortes --}}
                            @if ($metaEsCortoTrimCuat)
                                <section class="rounded-2xl border border-slate-200 bg-white p-4">
                                    <h3 class="text-sm font-bold text-slate-900">Esquema de cortes del período</h3>
                                    <div class="mt-3">
                                        <label for="regla-esquema-cortes-corto" class="sr-only">Esquema de cortes del período</label>
                                        <select
                                            id="regla-esquema-cortes-corto"
                                            wire:model="reglas.academico.esquema_cortes"
                                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                        >
                                            <option value="4_cortes">4 cortes estándar (P1 a P4 + asistencia)</option>
                                            <option value="3_cortes">3 cortes</option>
                                            <option value="2_cortes">2 cortes</option>
                                        </select>
                                        @error('reglas.academico.esquema_cortes')
                                            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </section>
                            @endif

                            {{-- Paz y Salvo Académico --}}
                            <section class="rounded-2xl border border-slate-200 bg-white p-4 space-y-3.5">
                                <h3 class="text-sm font-bold text-slate-900">Paz y Salvo Académico</h3>

                                <div class="flex items-center justify-between gap-4">
                                    <p class="text-sm font-medium text-slate-800">
                                        Bloquear matrícula del siguiente semestre si el estudiante tiene materias reprobadas
                                    </p>
                                    <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                        <input
                                            type="checkbox"
                                            wire:model="reglas.academico.bloquear_matricula_por_reprobadas"
                                            class="peer sr-only"
                                        >
                                        <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                    </label>
                                </div>

                                <div class="grid grid-cols-1 gap-3 border-t border-slate-100 pt-3 sm:grid-cols-12 sm:items-center">
                                    <label for="regla-max-reprobadas" class="text-xs font-medium text-slate-700 sm:col-span-8">
                                        Máximo de materias reprobadas permitidas
                                    </label>
                                    <div class="sm:col-span-4">
                                        <input
                                            id="regla-max-reprobadas"
                                            type="number"
                                            min="0"
                                            wire:model="reglas.academico.max_materias_reprobadas_permitidas"
                                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                        >
                                    </div>
                                    @error('reglas.academico.max_materias_reprobadas_permitidas')
                                        <p class="text-xs font-medium text-rose-600 sm:col-span-12">{{ $message }}</p>
                                    @enderror
                                </div>
                            </section>

                            {{-- Control de notas y actas --}}
                            <section class="rounded-2xl border border-slate-200 bg-white p-4 space-y-3.5">
                                <h3 class="text-sm font-bold text-slate-900">Control de notas y actas</h3>

                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-12 sm:items-center">
                                    <label for="regla-dias-tolerancia" class="text-xs font-medium text-slate-700 sm:col-span-8">
                                        Días de tolerancia para registrar notas después del cierre
                                    </label>
                                    <div class="sm:col-span-4">
                                        <input
                                            id="regla-dias-tolerancia"
                                            type="number"
                                            min="0"
                                            wire:model="reglas.academico.dias_tolerancia_registro_notas"
                                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                        >
                                    </div>
                                    @error('reglas.academico.dias_tolerancia_registro_notas')
                                        <p class="text-xs font-medium text-rose-600 sm:col-span-12">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="grid grid-cols-1 gap-3 border-t border-slate-100 pt-3 sm:grid-cols-12 sm:items-center">
                                    <label for="regla-dias-nivelacion" class="text-xs font-medium text-slate-700 sm:col-span-8">
                                        Días de plazo máximo para nivelaciones con el docente
                                    </label>
                                    <div class="sm:col-span-4">
                                        <input
                                            id="regla-dias-nivelacion"
                                            type="number"
                                            min="0"
                                            wire:model="reglas.academico.dias_plazo_nivelaciones"
                                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                        >
                                    </div>
                                    @error('reglas.academico.dias_plazo_nivelaciones')
                                        <p class="text-xs font-medium text-rose-600 sm:col-span-12">{{ $message }}</p>
                                    @enderror
                                </div>

                                @if ($metaEsInstitucion)
                                    <div class="flex items-center justify-between gap-4 border-t border-slate-100 pt-3">
                                        <p class="text-sm font-medium text-slate-800">
                                            Permitir a docentes editar notas tras el cierre solo con aval administrativo
                                        </p>
                                        <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                            <input
                                                type="checkbox"
                                                wire:model="reglas.academico.editar_notas_tras_cierre_con_aval_admin"
                                                class="peer sr-only"
                                            >
                                            <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                        </label>
                                    </div>
                                @endif
                            </section>

                            {{-- Asistencia y promoción --}}
                            <section class="rounded-2xl border border-slate-200 bg-white p-4 space-y-3.5">
                                <h3 class="text-sm font-bold text-slate-900">Asistencia y promoción</h3>

                                <div class="flex items-center justify-between gap-4">
                                    <p class="text-sm font-medium text-slate-800">
                                        Exigir asistencia mínima obligatoria para aprobar
                                    </p>
                                    <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                        <input
                                            type="checkbox"
                                            wire:model.live="reglas.asistencia_horas.exigir_asistencia_minima"
                                            class="peer sr-only"
                                        >
                                        <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                    </label>
                                </div>

                                @if ($exigirAsistenciaMinima)
                                    <div class="grid grid-cols-1 gap-3 rounded-xl bg-slate-50 p-3 sm:grid-cols-12 sm:items-center">
                                        <label for="regla-asistencia-minima" class="text-xs font-medium text-slate-700 sm:col-span-8">
                                            Porcentaje mínimo requerido (%)
                                        </label>
                                        <div class="sm:col-span-4">
                                            <input
                                                id="regla-asistencia-minima"
                                                type="number"
                                                min="0"
                                                max="100"
                                                step="1"
                                                wire:model="reglas.asistencia_horas.porcentaje_asistencia_minima"
                                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                            >
                                        </div>
                                        @error('reglas.asistencia_horas.porcentaje_asistencia_minima')
                                            <p class="text-xs font-medium text-rose-600 sm:col-span-12">{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endif

                                <div class="flex items-center justify-between gap-4 border-t border-slate-100 pt-3">
                                    <p class="text-sm font-medium text-slate-800">
                                        Habilitar promoción automática de semestre al aprobar el periodo
                                    </p>
                                    <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                        <input
                                            type="checkbox"
                                            wire:model="reglas.academico.promocion_automatica_semestre"
                                            class="peer sr-only"
                                        >
                                        <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                    </label>
                                </div>
                            </section>

                            {{-- Matrícula extraordinaria (solo si tiene configurada) --}}
                            @if ($metaTieneExtra)
                                <section class="rounded-2xl border border-slate-200 bg-white p-4 space-y-3.5">
                                    <h3 class="text-sm font-bold text-slate-900">Matrícula extraordinaria</h3>

                                    <div class="flex items-center justify-between gap-4">
                                        <p class="text-sm font-medium text-slate-800">
                                            Aplicar recargo automático por matrícula extemporánea
                                        </p>
                                        <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                            <input
                                                type="checkbox"
                                                wire:model="reglas.inscripcion_cartera.aplicar_recargo_matricula_extemporanea"
                                                class="peer sr-only"
                                            >
                                            <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                        </label>
                                    </div>

                                    <div class="grid grid-cols-1 gap-3 border-t border-slate-100 pt-3 sm:grid-cols-12 sm:items-center">
                                        <label for="regla-porcentaje-recargo" class="text-xs font-medium text-slate-700 sm:col-span-8">
                                            Porcentaje de recargo (%)
                                        </label>
                                        <div class="sm:col-span-4">
                                            <input
                                                id="regla-porcentaje-recargo"
                                                type="number"
                                                min="0"
                                                max="100"
                                                step="0.5"
                                                wire:model="reglas.inscripcion_cartera.porcentaje_recargo_matricula_extemporanea"
                                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                            >
                                        </div>
                                        @error('reglas.inscripcion_cartera.porcentaje_recargo_matricula_extemporanea')
                                            <p class="text-xs font-medium text-rose-600 sm:col-span-12">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </section>
                            @endif

                        @elseif ($metaEsAnualModular)
                            {{-- Estructura de evaluación --}}
                            <section class="rounded-2xl border border-slate-200 bg-white p-4">
                                <h3 class="text-sm font-bold text-slate-900">Estructura de evaluación</h3>
                                <div class="mt-3">
                                    <label for="regla-esquema-cortes-anual" class="block text-xs font-medium text-slate-700">
                                        Dividir ciclo en cortes o boletines
                                    </label>
                                    <select
                                        id="regla-esquema-cortes-anual"
                                        wire:model="reglas.academico.esquema_cortes"
                                        class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                    >
                                        <option value="1_corte">1 único corte</option>
                                        <option value="3_trimestres">3 trimestres</option>
                                        <option value="4_periodos">4 periodos evaluativos</option>
                                    </select>
                                    @error('reglas.academico.esquema_cortes')
                                        <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            </section>

                            {{-- Paz y Salvo Modular --}}
                            <section class="rounded-2xl border border-slate-200 bg-white p-4">
                                <h3 class="text-sm font-bold text-slate-900">Paz y Salvo Modular</h3>
                                <div class="mt-3 flex items-center justify-between gap-4">
                                    <p class="text-sm font-medium text-slate-800">
                                        Exigir aprobación del módulo o año actual para matricular el siguiente
                                    </p>
                                    <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                        <input
                                            type="checkbox"
                                            wire:model="reglas.academico.exigir_aprobacion_modulo_anterior"
                                            class="peer sr-only"
                                        >
                                        <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                    </label>
                                </div>
                            </section>

                            {{-- Reglas de inscripción continua --}}
                            @if ($metaEsContinua)
                                <section class="rounded-2xl border border-slate-200 bg-white p-4 space-y-3.5">
                                    <h3 class="text-sm font-bold text-slate-900">Reglas de inscripción continua</h3>

                                    <div class="flex items-center justify-between gap-4">
                                        <p class="text-sm font-medium text-slate-800">
                                            Permitir ingreso de estudiantes en cualquier fecha del ciclo
                                        </p>
                                        <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                            <input
                                                type="checkbox"
                                                wire:model="reglas.inscripcion_cartera.permitir_ingreso_cualquier_fecha"
                                                class="peer sr-only"
                                            >
                                            <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                        </label>
                                    </div>

                                    <div class="border-t border-slate-100 pt-3">
                                        <label for="regla-cobro-ingreso-tarde" class="block text-xs font-medium text-slate-700">
                                            Regla de cobro al ingresar tarde
                                        </label>
                                        <select
                                            id="regla-cobro-ingreso-tarde"
                                            wire:model="reglas.inscripcion_cartera.regla_cobro_ingreso_tarde"
                                            class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                        >
                                            <option value="tarifa_completa">Cobrar tarifa completa</option>
                                            <option value="prorratear">Prorratear cobro según la fecha de ingreso</option>
                                        </select>
                                        @error('reglas.inscripcion_cartera.regla_cobro_ingreso_tarde')
                                            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </section>
                            @endif

                        @elseif ($metaEsCursoCorto)
                            {{-- Control de asistencia y horas --}}
                            <section class="rounded-2xl border border-slate-200 bg-white p-4 space-y-3.5">
                                <h3 class="text-sm font-bold text-slate-900">Control de asistencia y horas</h3>

                                <div class="flex items-center justify-between gap-4">
                                    <p class="text-sm font-medium text-slate-800">
                                        Registrar duración en horas por cada sesión de asistencia
                                    </p>
                                    <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                        <input
                                            type="checkbox"
                                            wire:model="reglas.asistencia_horas.registrar_duracion_horas_sesion"
                                            class="peer sr-only"
                                        >
                                        <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                    </label>
                                </div>

                                <div class="flex items-center justify-between gap-4 border-t border-slate-100 pt-3">
                                    <p class="text-sm font-medium text-slate-800">
                                        Exigir asistencia mínima obligatoria para aprobar
                                    </p>
                                    <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                        <input
                                            type="checkbox"
                                            wire:model.live="reglas.asistencia_horas.exigir_asistencia_minima"
                                            class="peer sr-only"
                                        >
                                        <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                    </label>
                                </div>

                                @if ($exigirAsistenciaMinima)
                                    <div class="grid grid-cols-1 gap-3 rounded-xl bg-slate-50 p-3 sm:grid-cols-12 sm:items-center">
                                        <label for="regla-asistencia-curso" class="text-xs font-medium text-slate-700 sm:col-span-8">
                                            Porcentaje mínimo (%)
                                        </label>
                                        <div class="sm:col-span-4">
                                            <input
                                                id="regla-asistencia-curso"
                                                type="number"
                                                min="0"
                                                max="100"
                                                step="1"
                                                wire:model="reglas.asistencia_horas.porcentaje_asistencia_minima"
                                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                            >
                                        </div>
                                        @error('reglas.asistencia_horas.porcentaje_asistencia_minima')
                                            <p class="text-xs font-medium text-rose-600 sm:col-span-12">{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endif

                                @if ($metaTipoHoras === 'intensivas')
                                    <p class="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <circle cx="12" cy="12" r="9" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01" />
                                        </svg>
                                        <span>En modalidad intensiva se recomienda exigir al menos un 80% de asistencia para garantizar el cumplimiento de los contenidos.</span>
                                    </p>
                                @endif

                                @if ($metaTipoHoras === 'flexibles')
                                    <div class="flex items-center justify-between gap-4 border-t border-slate-100 pt-3">
                                        <p class="text-sm font-medium text-slate-800">
                                            Completar curso al acumular el 100% de las horas pactadas
                                        </p>
                                        <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                            <input
                                                type="checkbox"
                                                wire:model="reglas.asistencia_horas.completar_por_horas_pactadas"
                                                class="peer sr-only"
                                            >
                                            <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                        </label>
                                    </div>
                                @endif
                            </section>

                            {{-- Reglas de inscripción y cupos --}}
                            <section class="rounded-2xl border border-slate-200 bg-white p-4 space-y-3.5">
                                <h3 class="text-sm font-bold text-slate-900">Reglas de inscripción y cupos</h3>

                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-12 sm:items-center">
                                    <label for="regla-cupo-maximo" class="text-xs font-medium text-slate-700 sm:col-span-8">
                                        Capacidad o cupo máximo por grupo
                                    </label>
                                    <div class="sm:col-span-4">
                                        <input
                                            id="regla-cupo-maximo"
                                            type="number"
                                            min="1"
                                            wire:model="reglas.inscripcion_cartera.cupo_maximo_grupo"
                                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                        >
                                    </div>
                                    @error('reglas.inscripcion_cartera.cupo_maximo_grupo')
                                        <p class="text-xs font-medium text-rose-600 sm:col-span-12">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="flex items-center justify-between gap-4 border-t border-slate-100 pt-3">
                                    <p class="text-sm font-medium text-slate-800">
                                        Desactivar inscripciones automáticamente al agotar cupos
                                    </p>
                                    <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                        <input
                                            type="checkbox"
                                            wire:model="reglas.inscripcion_cartera.cerrar_inscripciones_al_agotar_cupos"
                                            class="peer sr-only"
                                        >
                                        <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                    </label>
                                </div>

                                <div class="flex items-center justify-between gap-4 border-t border-slate-100 pt-3">
                                    <p class="text-sm font-medium text-slate-800">
                                        Permitir inscripción extemporánea sin autorización
                                    </p>
                                    <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                                        <input
                                            type="checkbox"
                                            wire:model="reglas.inscripcion_cartera.permitir_inscripcion_extemporanea_sin_autorizacion"
                                            class="peer sr-only"
                                        >
                                        <div class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-blue-600 peer-focus:ring-2 peer-focus:ring-blue-600/30 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:translate-x-5"></div>
                                    </label>
                                </div>
                            </section>

                            {{-- Criterio de aprobación del curso --}}
                            <section class="rounded-2xl border border-slate-200 bg-white p-4">
                                <h3 class="text-sm font-bold text-slate-900">Criterio de aprobación del curso</h3>
                                <div class="mt-3">
                                    <label for="regla-criterio-curso" class="block text-xs font-medium text-slate-700">
                                        Cómo se aprueba este curso
                                    </label>
                                    <select
                                        id="regla-criterio-curso"
                                        wire:model="reglas.academico.criterio_aprobacion_curso"
                                        class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/15"
                                    >
                                        <option value="nota_y_asistencia">Por nota mínima y asistencia</option>
                                        <option value="solo_horas">Solo por cumplimiento de horas</option>
                                    </select>
                                    @error('reglas.academico.criterio_aprobacion_curso')
                                        <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            </section>
                        @endif
                    </div>

                    {{-- Pie fijo --}}
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                        <p class="text-xs text-slate-500">
                            Estas reglas se aplicarán a todos los programas y grupos asociados a este período.
                        </p>

                        <div class="flex items-center gap-2.5">
                            <button
                                type="button"
                                wire:click="cerrarModalReglas"
                                class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                            >
                                Cancelar
                            </button>

                            <button
                                type="submit"
                                wire:loading.attr="disabled"
                                wire:target="guardarReglasPeriodo"
                                class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-600/30 disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                <svg wire:loading wire:target="guardarReglasPeriodo" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z" />
                                </svg>
                                <span wire:loading.remove wire:target="guardarReglasPeriodo">Guardar Configuración</span>
                                <span wire:loading wire:target="guardarReglasPeriodo">Guardando…</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- MODAL DE CONFIRMACIÓN DE CAMBIO DE ESTADO (CERRAR / REACTIVAR) --}}
    @if ($modalConfirmarEstadoAbierto)
        <div
            x-data
            x-on:keydown.escape.window="$wire.cancelarCambioEstado()"
            x-on:click.self="$wire.cancelarCambioEstado()"
            role="dialog"
            aria-modal="true"
            aria-labelledby="titulo-modal-estado-periodo"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl">
                <div class="flex items-start gap-3">
                    @if ($periodoCambioEstadoActualActivo)
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <rect x="5" y="11" width="14" height="9" rx="2" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 11V8a4 4 0 018 0v3" />
                            </svg>
                        </div>
                        <div>
                            <h2 id="titulo-modal-estado-periodo" class="text-base font-bold text-slate-900">
                                Desactivar período «{{ $periodoCambioEstadoNombre }}»
                            </h2>
                            <p class="mt-1.5 text-sm leading-relaxed text-slate-600">
                                Al desactivar este período, todos sus grupos, planillas de notas, asistencias y actividades pasarán a modo solo lectura. Ningún dato será eliminado y podrás consultarlo desde los filtros históricos o reactivarlo cuando lo necesites.
                            </p>
                        </div>
                    @else
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                            </svg>
                        </div>
                        <div>
                            <h2 id="titulo-modal-estado-periodo" class="text-base font-bold text-slate-900">
                                Reactivar período «{{ $periodoCambioEstadoNombre }}»
                            </h2>
                            <p class="mt-1.5 text-sm leading-relaxed text-slate-600">
                                Como docente independiente, al reactivar este período sus grupos y módulos volverán a estar activos con permisos completos de edición.
                            </p>
                        </div>
                    @endif
                </div>

                <div class="mt-5 flex items-center justify-end gap-2.5">
                    <button
                        type="button"
                        wire:click="cancelarCambioEstado"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancelar
                    </button>
                    <button
                        type="button"
                        wire:click="confirmarCambioEstado"
                        wire:loading.attr="disabled"
                        wire:target="confirmarCambioEstado"
                        class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold text-white shadow-sm transition focus:outline-none focus:ring-2 disabled:cursor-not-allowed disabled:opacity-60 {{ $periodoCambioEstadoActualActivo ? 'bg-amber-600 hover:bg-amber-700 focus:ring-amber-600/30' : 'bg-emerald-600 hover:bg-emerald-700 focus:ring-emerald-600/30' }}"
                    >
                        <span wire:loading.remove wire:target="confirmarCambioEstado">
                            {{ $periodoCambioEstadoActualActivo ? 'Sí, desactivar período' : 'Sí, reactivar período' }}
                        </span>
                        <span wire:loading wire:target="confirmarCambioEstado">Procesando…</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL DE CONFIRMACIÓN DE ELIMINACIÓN --}}
    @if ($modalEliminarAbierto)
        <div
            x-data
            x-on:keydown.escape.window="$wire.cancelarEliminacion()"
            x-on:click.self="$wire.cancelarEliminacion()"
            role="dialog"
            aria-modal="true"
            aria-labelledby="titulo-modal-eliminar"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl">
                <div class="flex items-start gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                        </svg>
                    </div>
                    <div>
                        <h2 id="titulo-modal-eliminar" class="text-base font-bold text-slate-900">
                            Eliminar período
                        </h2>
                        <p class="mt-1.5 text-sm leading-relaxed text-slate-600">
                            ¿Seguro que deseas eliminar <strong class="font-semibold text-slate-900">{{ $periodoEliminarNombre }}</strong>?
                            También se eliminarán los hitos automáticos asociados en el Calendario.
                        </p>
                    </div>
                </div>

                <div class="mt-5 flex items-center justify-end gap-2.5">
                    <button
                        type="button"
                        wire:click="cancelarEliminacion"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancelar
                    </button>
                    <button
                        type="button"
                        wire:click="eliminarPeriodo"
                        wire:loading.attr="disabled"
                        wire:target="eliminarPeriodo"
                        class="inline-flex items-center gap-2 rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-700 focus:outline-none focus:ring-2 focus:ring-rose-600/30 disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        <span wire:loading.remove wire:target="eliminarPeriodo">Eliminar período</span>
                        <span wire:loading wire:target="eliminarPeriodo">Eliminando…</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
