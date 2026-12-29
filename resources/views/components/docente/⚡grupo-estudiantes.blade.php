<div
    class="min-h-screen bg-gray-50 px-4 py-6 sm:px-6 lg:px-8"
    x-data="{
        confirmacionGuardar: false
    }"
>

    <div class="mx-auto max-w-7xl">

        {{-- ====================================================== --}}
        {{-- ENCABEZADO                                             --}}
        {{-- ====================================================== --}}

        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

            <div>
                <h1 class="text-2xl font-bold text-gray-800">
                    Gestión de asignaturas
                </h1>

                <p class="mt-1 text-sm text-gray-500">
                    Crea, edita y administra tus asignaturas y estudiantes.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($tienePeriodosConfigurados && ! $periodoSoloLectura && $periodosOrigenImportacion->isNotEmpty())
                    <button
                        type="button"
                        wire:click="abrirModalImportarEstructura"
                        class="inline-flex items-center justify-center gap-2 rounded-lg border border-indigo-200 bg-white px-4 py-2.5 text-sm font-semibold text-indigo-700 shadow-sm transition hover:bg-indigo-50"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V4" />
                        </svg>
                        Importar estructura de período anterior
                    </button>
                @endif

                <button
                    type="button"
                    onclick="document.getElementById('crear-grupo').scrollIntoView({ behavior: 'smooth' })"
                    @disabled($periodoSoloLectura)
                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:bg-slate-300 disabled:text-slate-500 disabled:shadow-none"
                >
                    <span class="text-lg leading-none">+</span>
                    Nueva asignatura
                </button>
            </div>

        </div>


        {{-- ====================================================== --}}
        {{-- FILTRO Y ESTADO DEL PERÍODO                            --}}
        {{-- ====================================================== --}}

        <div class="mb-6 space-y-3">
            @include('components.docente.partials.filtro-periodo')
            @include('components.docente.partials.banner-solo-lectura')

            @error('periodo')
                <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                    {{ $message }}
                </div>
            @enderror
        </div>


        {{-- ====================================================== --}}
        {{-- MENSAJE (Toast)                                        --}}
        {{-- ====================================================== --}}

        <x-toast-flash :mensaje="session('mensaje')" />


        {{-- ====================================================== --}}
        {{-- CONTENIDO PRINCIPAL                                    --}}
        {{-- ====================================================== --}}

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">


            {{-- ================================================== --}}
            {{-- COLUMNA IZQUIERDA                                  --}}
            {{-- ================================================== --}}

            <div class="space-y-6 lg:col-span-2">


                {{-- ================================================= --}}
                {{-- CREAR / EDITAR GRUPO                             --}}
                {{-- ================================================= --}}

                <section
                    id="crear-grupo"
                    class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm"
                >

                    <div class="mb-6 flex items-start justify-between gap-4">

                        <div>

                            <h2 class="text-lg font-bold text-gray-800">

                                @if ($grupoEditandoId)
                                    EDITAR ASIGNATURA
                                @else
                                    CREAR NUEVA ASIGNATURA
                                @endif

                            </h2>

                            <p class="mt-1 text-sm text-gray-500">

                                @if ($grupoEditandoId)
                                    Modifica los datos de la asignatura seleccionada.
                                @else
                                    Registra la asignatura y su horario de clase.
                                @endif

                            </p>

                        </div>


                        @if ($grupoEditandoId)

                            <span class="inline-flex shrink-0 items-center rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700">
                                Modo edición
                            </span>

                        @endif

                    </div>


                    <form
                        wire:submit.prevent="
                            @if ($grupoEditandoId)
                                $set('mostrarConfirmacionGuardar', true)
                            @else
                                $wire.guardarGrupo()
                            @endif
                        "
                        class="space-y-5"
                    >
                        @if ($periodoSoloLectura)
                            <div class="rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs font-medium text-amber-800">
                                El período seleccionado está cerrado. La creación y edición de grupos están deshabilitadas en modo solo lectura.
                            </div>
                        @endif

                        @if ($cobrosActivo && empty($programasDisponibles) && ! $grupoEditandoId)
                            <div class="flex flex-col gap-2.5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900 sm:flex-row sm:items-center sm:justify-between">
                                <p class="leading-relaxed">
                                    <strong>Cobros y Pagos está activo:</strong> primero crea un programa o curso antes de registrar una nueva asignatura.
                                </p>
                                @if (Route::has('docente.programas'))
                                    <a
                                        href="{{ route('docente.programas') }}"
                                        class="inline-flex shrink-0 items-center justify-center rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-amber-700"
                                    >
                                        Ir a Programas y Cursos
                                    </a>
                                @endif
                            </div>
                        @endif

                        {{-- Materia --}}
                        <div>

                            <label
                                for="nombreMateria"
                                class="mb-1.5 block text-sm font-medium text-gray-700"
                            >
                                Asignatura
                            </label>

                            <input
                                id="nombreMateria"
                                type="text"
                                wire:model="nombreMateria"
                                placeholder="Ej. Programación Web"
                                autocomplete="off"
                                @disabled($periodoSoloLectura)
                                class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm text-gray-800 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500"
                            >

                            <p class="mt-1.5 text-xs text-gray-500">
                                El nombre se normalizará automáticamente al guardar.
                            </p>

                            @error('nombreMateria')
                                <p class="mt-1 text-xs text-red-600">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>


                        @if ($cobrosActivo)
                            {{-- Programa / Curso obligatorio cuando Cobros y Pagos está activo --}}
                            <div>
                                <label
                                    for="programaId"
                                    class="mb-1.5 block text-sm font-medium text-gray-700"
                                >
                                    Programa / Curso
                                </label>
                                <select
                                    id="programaId"
                                    wire:model.live="programaId"
                                    @disabled($periodoSoloLectura || empty($programasDisponibles))
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-800 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500"
                                >
                                    <option value="">Selecciona un programa o curso</option>
                                    @foreach ($programasDisponibles as $progOpt)
                                        <option value="{{ $progOpt['id'] }}">
                                            {{ $progOpt['nombre'] }}@if (! empty($progOpt['periodo_etiqueta'])) · {{ $progOpt['periodo_etiqueta'] }}@endif
                                        </option>
                                    @endforeach
                                </select>
                                @error('programaId')
                                    <p class="mt-1 text-xs text-red-600">
                                        {{ $message }}
                                    </p>
                                @enderror
                            </div>

                            {{-- Ciclo académico heredado del programa --}}
                            <div>
                                <label
                                    for="periodoId"
                                    class="mb-1.5 block text-sm font-medium text-gray-700"
                                >
                                    Ciclo académico
                                </label>

                                @if (! empty($programaSeleccionadoInfo['periodo_etiqueta']))
                                    <div class="rounded-lg border border-indigo-200 bg-indigo-50/60 px-3 py-2.5 text-sm text-indigo-900">
                                        <span class="font-semibold">{{ $programaSeleccionadoInfo['periodo_etiqueta'] }}</span>
                                        <p class="mt-0.5 text-[11px] text-indigo-700">
                                            Definido automáticamente por el programa seleccionado.
                                        </p>
                                    </div>
                                @elseif ($ciclosDisponibles->isNotEmpty())
                                    <select
                                        id="periodoId"
                                        wire:model="periodoId"
                                        @disabled($periodoSoloLectura)
                                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-800 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500"
                                    >
                                        <option value="">Selecciona primero un programa o un ciclo</option>
                                        @foreach ($ciclosDisponibles as $ciclo)
                                            <option value="{{ $ciclo->id }}">
                                                {{ $ciclo->etiquetaCicloAcademico() }}
                                            </option>
                                        @endforeach
                                    </select>
                                @else
                                    <div class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm text-gray-500">
                                        Selecciona primero un programa o curso.
                                    </div>
                                @endif

                                @error('periodoId')
                                    <p class="mt-1 text-xs text-red-600">
                                        {{ $message }}
                                    </p>
                                @enderror
                            </div>
                        @else
                            {{-- Ciclo académico (Cobros y Pagos desactivado: flujo original sin exigir programa) --}}
                            <div>

                                <label
                                    for="periodoId"
                                    class="mb-1.5 block text-sm font-medium text-gray-700"
                                >
                                    Ciclo académico
                                </label>

                                @if ($ciclosDisponibles->isNotEmpty())

                                    <select
                                        id="periodoId"
                                        wire:model="periodoId"
                                        @disabled($periodoSoloLectura)
                                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-800 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500"
                                    >
                                        <option value="">Selecciona un ciclo académico</option>

                                        @foreach ($ciclosDisponibles as $ciclo)
                                            <option value="{{ $ciclo->id }}">
                                                {{ $ciclo->etiquetaCicloAcademico() }}
                                            </option>
                                        @endforeach
                                    </select>

                                @else

                                    <div class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm">

                                        @if ($periodoActivo)

                                            <span class="font-semibold text-gray-700">
                                                Semestre {{ $periodoActivo->semestre }}
                                            </span>

                                            <span class="mx-1 text-gray-400">
                                                ·
                                            </span>

                                            <span class="text-gray-600">
                                                {{ $periodoActivo->anio }}
                                            </span>

                                        @else

                                            <span class="text-amber-600">
                                                No existen ciclos académicos disponibles.
                                            </span>

                                        @endif

                                        @if (Route::has('docente.configuracion.periodos'))
                                            <a
                                                href="{{ route('docente.configuracion.periodos') }}"
                                                class="ml-2 text-xs font-semibold text-indigo-600 hover:underline"
                                            >
                                                Configurar ciclos
                                            </a>
                                        @endif

                                    </div>

                                @endif

                                @error('periodoId')
                                    <p class="mt-1 text-xs text-red-600">
                                        {{ $message }}
                                    </p>
                                @enderror

                            </div>
                        @endif


                        {{-- Nombre del aula para la clase --}}
                        <div>

                            <label
                                for="aula"
                                class="mb-1.5 block text-sm font-medium text-gray-700"
                            >
                                Nombre del aula para la clase
                            </label>

                            <input
                                id="aula"
                                type="text"
                                wire:model="aula"
                                maxlength="120"
                                placeholder="Ej. Salón 204 - Bloque B"
                                autocomplete="off"
                                @disabled($periodoSoloLectura)
                                class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm text-gray-800 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500"
                            >

                            @error('aula')
                                <p class="mt-1 text-xs text-red-600">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>


                        {{-- Fecha --}}
                        <div>

                            <label
                                for="fechaCreacion"
                                class="mb-1.5 block text-sm font-medium text-gray-700"
                            >
                                Fecha de creación
                            </label>

                            <input
                                id="fechaCreacion"
                                type="date"
                                wire:model="fechaCreacion"
                                @disabled($periodoSoloLectura)
                                class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm text-gray-800 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500"
                            >

                            @error('fechaCreacion')
                                <p class="mt-1 text-xs text-red-600">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>


                        {{-- Jornada y día --}}
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                            <div>

                                <label
                                    for="jornada"
                                    class="mb-1.5 block text-sm font-medium text-gray-700"
                                >
                                    Jornada
                                </label>

                                <select
                                    id="jornada"
                                    wire:model="jornada"
                                    @disabled($periodoSoloLectura)
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm text-gray-800 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500"
                                >
                                    <option value="">Selecciona una jornada</option>

                                    @foreach ($jornadas as $opcionJornada)

                                        <option value="{{ $opcionJornada }}">
                                            {{ $opcionJornada }}
                                        </option>

                                    @endforeach
                                </select>

                                @error('jornada')
                                    <p class="mt-1 text-xs text-red-600">
                                        {{ $message }}
                                    </p>
                                @enderror

                            </div>


                            <div>

                                <label
                                    for="diaClase"
                                    class="mb-1.5 block text-sm font-medium text-gray-700"
                                >
                                    Día de la clase
                                </label>

                                <select
                                    id="diaClase"
                                    wire:model="diaClase"
                                    @disabled($periodoSoloLectura)
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm text-gray-800 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500"
                                >
                                    <option value="">Selecciona un día</option>

                                    @foreach ($dias as $opcionDia)

                                        <option value="{{ $opcionDia }}">
                                            {{ $opcionDia }}
                                        </option>

                                    @endforeach
                                </select>

                                @error('diaClase')
                                    <p class="mt-1 text-xs text-red-600">
                                        {{ $message }}
                                    </p>
                                @enderror

                            </div>

                        </div>


                        {{-- Horario --}}
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                            <div>

                                <label
                                    for="horaInicio"
                                    class="mb-1.5 block text-sm font-medium text-gray-700"
                                >
                                    Hora de inicio
                                </label>

                                <input
                                    id="horaInicio"
                                    type="time"
                                    wire:model="horaInicio"
                                    @disabled($periodoSoloLectura)
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm text-gray-800 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500"
                                >

                                @error('horaInicio')
                                    <p class="mt-1 text-xs text-red-600">
                                        {{ $message }}
                                    </p>
                                @enderror

                            </div>


                            <div>

                                <label
                                    for="horaFin"
                                    class="mb-1.5 block text-sm font-medium text-gray-700"
                                >
                                    Hora de finalización
                                </label>

                                <input
                                    id="horaFin"
                                    type="time"
                                    wire:model="horaFin"
                                    @disabled($periodoSoloLectura)
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm text-gray-800 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500"
                                >

                                @error('horaFin')
                                    <p class="mt-1 text-xs text-red-600">
                                        {{ $message }}
                                    </p>
                                @enderror

                            </div>

                        </div>


                        {{-- Botones --}}
                        <div class="flex flex-col-reverse gap-3 pt-2 sm:flex-row sm:justify-end">

                            @if ($grupoEditandoId)

                                <button
                                    type="button"
                                    wire:click="cancelarEdicion"
                                    class="inline-flex items-center justify-center rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50"
                                >
                                    Cancelar
                                </button>

                            @endif


                            <button
                                type="submit"
                                wire:loading.attr="disabled"
                                @disabled($periodoSoloLectura || ($cobrosActivo && empty($programasDisponibles) && ! $grupoEditandoId))
                                class="inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-60"
                            >

                                <span wire:loading.remove wire:target="guardarGrupo">
                                    Guardar
                                </span>

                                <span wire:loading wire:target="guardarGrupo">
                                    Guardando...
                                </span>

                            </button>

                        </div>

                    </form>

                </section>


                {{-- ================================================= --}}
                {{-- GRUPO SELECCIONADO                               --}}
                {{-- ================================================= --}}

                @if ($grupo)
                    @php
                        $grupoSoloLectura = $periodoSoloLectura || ! $grupo->esEditable();
                    @endphp

                    <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

                        <div class="mb-6 border-b border-gray-100 pb-5">

                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">

                                <div>

                                    <h2 class="text-xl font-bold uppercase text-gray-800">
                                        {{ $grupo->materia->nombre }}
                                    </h2>

                                    <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-500">

                                        <span>
                                            {{ $grupo->etiquetaCiclo() }}
                                        </span>

                                        @if (! empty($grupo->aula))
                                            <span>
                                                Aula: {{ $grupo->aula }}
                                            </span>
                                        @endif

                                        @if ($grupo->relationLoaded('programa') && $grupo->programa)
                                            <span class="inline-flex items-center rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700">
                                                {{ $grupo->programa->nombre }}
                                            </span>
                                        @endif

                                        @if ($grupo->hora_inicio && $grupo->hora_fin)

                                            <span>
                                                Horario:
                                                {{ substr($grupo->hora_inicio, 0, 5) }}
                                                -
                                                {{ substr($grupo->hora_fin, 0, 5) }}
                                            </span>

                                        @elseif ($grupo->estaPendienteConfiguracionHorario())

                                            <span class="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-800">
                                                Pendiente de configurar fecha y horario
                                            </span>

                                        @else

                                            <span class="text-amber-600">
                                                Horario pendiente
                                            </span>

                                        @endif

                                    </div>

                                </div>


                                <span class="inline-flex w-fit items-center rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700">

                                    {{ $grupo->estudiantes->count() }}

                                    {{ $grupo->estudiantes->count() === 1 ? 'estudiante' : 'estudiantes' }}

                                </span>

                            </div>

                        </div>


                        {{-- Buscar --}}
                        <div class="mb-6">

                            <label
                                for="busqueda"
                                class="mb-1.5 block text-sm font-medium text-gray-700"
                            >
                                Buscar estudiante
                            </label>

                            <div class="relative">

                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400">
                                    🔎
                                </span>

                                <input
                                    id="busqueda"
                                    type="text"
                                    wire:model.live.debounce.300ms="busqueda"
                                    placeholder="Nombre o correo electrónico..."
                                    autocomplete="off"
                                    @disabled($grupoSoloLectura)
                                    class="w-full rounded-lg border border-gray-300 py-2.5 pl-10 pr-3 text-sm text-gray-800 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500"
                                >

                            </div>

                            @if ($grupoSoloLectura)
                                <p class="mt-1.5 text-xs font-medium text-amber-700">
                                    Período cerrado: no puedes agregar ni retirar estudiantes en este grupo.
                                </p>
                            @elseif ($cobrosActivo)
                                <p class="mt-1.5 text-xs text-blue-700">
                                    Cobros y Pagos está activo: solo se pueden agregar estudiantes matriculados.
                                </p>
                            @endif

                            @error('agregarEstudiante')
                                <div class="mt-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                                    {{ $message }}
                                </div>
                            @enderror

                        </div>


                        {{-- Resultados --}}
                        @if (trim($busqueda) !== '')

                            <div class="mb-6">

                                <h3 class="mb-3 text-xs font-bold uppercase tracking-wide text-gray-500">
                                    Estudiantes encontrados
                                </h3>


                                @if ($estudiantes->count())

                                    <div class="divide-y divide-gray-100 rounded-lg border border-gray-200">

                                        @foreach ($estudiantes as $estudiante)
                                            @php
                                                $estaMatriculadoRes = ! $cobrosActivo
                                                    || (bool) ($estudiantesMatriculadosMap[(int) $estudiante->id] ?? false);
                                            @endphp

                                            <div class="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">

                                                <div class="min-w-0">

                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <p class="truncate text-sm font-semibold text-gray-800">
                                                            {{ $estudiante->user->name }}
                                                        </p>

                                                        @if ($cobrosActivo)
                                                            @if ($estaMatriculadoRes)
                                                                <span class="inline-flex rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                                                                    Matriculado
                                                                </span>
                                                            @else
                                                                <span class="inline-flex rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-semibold text-rose-700">
                                                                    Sin matrícula
                                                                </span>
                                                            @endif
                                                        @endif
                                                    </div>

                                                    <p class="truncate text-xs text-gray-500">
                                                        {{ $estudiante->user->email }}
                                                    </p>

                                                </div>


                                                @if (in_array($estudiante->id, $estudiantesGrupoIds))

                                                    <span class="inline-flex w-fit rounded-md bg-green-50 px-3 py-1.5 text-xs font-semibold text-green-700">
                                                        Ya pertenece al grupo
                                                    </span>

                                                @elseif ($cobrosActivo && ! $estaMatriculadoRes)

                                                    <button
                                                        type="button"
                                                        disabled
                                                        class="inline-flex w-fit cursor-not-allowed items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-600 opacity-80"
                                                    >
                                                        No matriculado
                                                    </button>

                                                @else

                                                    <button
                                                        type="button"
                                                        wire:click="agregar({{ $estudiante->id }})"
                                                        wire:loading.attr="disabled"
                                                        wire:target="agregar({{ $estudiante->id }})"
                                                        @disabled($grupoSoloLectura)
                                                        class="inline-flex w-fit items-center gap-1 rounded-lg bg-indigo-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-60"
                                                    >

                                                        <span
                                                            wire:loading.remove
                                                            wire:target="agregar({{ $estudiante->id }})"
                                                        >
                                                            <span class="text-base leading-none">+</span>
                                                            Agregar
                                                        </span>

                                                        <span
                                                            wire:loading
                                                            wire:target="agregar({{ $estudiante->id }})"
                                                        >
                                                            Agregando...
                                                        </span>

                                                    </button>

                                                @endif

                                            </div>

                                        @endforeach

                                    </div>

                                @else

                                    <div class="rounded-lg border border-dashed border-gray-300 bg-gray-50 px-4 py-6 text-center">

                                        <p class="text-sm font-medium text-gray-600">
                                            No se encontraron estudiantes.
                                        </p>

                                        <p class="mt-1 text-xs text-gray-500">
                                            Verifica el nombre o correo electrónico.
                                        </p>

                                    </div>

                                @endif

                            </div>

                        @endif


                        {{-- Estudiantes del grupo --}}
                        <div>

                            <div class="mb-3 flex items-center justify-between">

                                <h3 class="text-xs font-bold uppercase tracking-wide text-gray-500">
                                    Estudiantes del grupo
                                </h3>

                                <span class="text-xs text-gray-400">
                                    {{ $grupo->estudiantes->count() }} registrados
                                </span>

                            </div>


                            @if ($grupo->estudiantes->count())

                                <div class="overflow-hidden rounded-lg border border-gray-200">

                                    <div class="divide-y divide-gray-100">

                                        @foreach ($grupo->estudiantes as $indice => $estudiante)

                                            <div class="flex items-center justify-between gap-4 px-4 py-3">

                                                <div class="flex min-w-0 items-center gap-3">

                                                    <span class="w-6 text-sm font-semibold text-gray-400">
                                                        {{ $indice + 1 }}.
                                                    </span>

                                                    <div class="min-w-0">

                                                        <p class="truncate text-sm font-medium text-gray-800">
                                                            {{ $estudiante->user->name }}
                                                        </p>

                                                        <p class="truncate text-xs text-gray-500">
                                                            {{ $estudiante->user->email }}
                                                        </p>

                                                    </div>

                                                </div>


                                                <button
                                                    type="button"
                                                    wire:click="quitar({{ $estudiante->id }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="quitar({{ $estudiante->id }})"
                                                    @disabled($grupoSoloLectura)
                                                    class="shrink-0 rounded-lg border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 transition hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-60"
                                                >

                                                    <span
                                                        wire:loading.remove
                                                        wire:target="quitar({{ $estudiante->id }})"
                                                    >
                                                        Quitar
                                                    </span>

                                                    <span
                                                        wire:loading
                                                        wire:target="quitar({{ $estudiante->id }})"
                                                    >
                                                        Quitando...
                                                    </span>

                                                </button>

                                            </div>

                                        @endforeach

                                    </div>

                                </div>

                            @else

                                <div class="rounded-lg border border-dashed border-gray-300 bg-gray-50 px-4 py-8 text-center">

                                    <p class="text-sm font-medium text-gray-600">
                                        Este grupo todavía no tiene estudiantes.
                                    </p>

                                    <p class="mt-1 text-xs text-gray-500">
                                        Usa el buscador para agregar estudiantes registrados.
                                    </p>

                                </div>

                            @endif

                        </div>

                    </section>

                @else

                    <section class="rounded-xl border border-dashed border-gray-300 bg-white p-10 text-center shadow-sm">

                        <div class="mx-auto max-w-md">

                            <div class="mb-3 text-4xl">
                                📚
                            </div>

                            <h2 class="text-lg font-bold text-gray-700">
                                Selecciona un grupo
                            </h2>

                            <p class="mt-1 text-sm text-gray-500">
                                Selecciona uno de tus grupos en el panel de la derecha para administrar sus estudiantes.
                            </p>

                        </div>

                    </section>

                @endif

            </div>


{{-- ================================================== --}}
{{-- MIS GRUPOS                                          --}}
{{-- ================================================== --}}

<aside class="lg:col-span-1">
    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">

        {{-- Encabezado --}}
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 class="text-lg font-bold tracking-wide text-slate-800">
                MIS GRUPOS
            </h2>

            <p class="mt-0.5 text-sm text-slate-500">
                {{ $grupos->count() }} {{ $grupos->count() === 1 ? 'grupo' : 'grupos' }}
            </p>
        </div>

        {{-- Lista de grupos --}}
        <div class="divide-y divide-slate-100">

            @forelse ($grupos as $grupoItem)

                @php
                    $seleccionado = $grupoSeleccionadoId === $grupoItem->id;
                @endphp

                <div
                    class="relative px-4 py-4 transition
                        {{ $seleccionado
                            ? 'bg-emerald-50'
                            : 'bg-white hover:bg-slate-50' }}"
                >

                    <div class="flex items-start gap-3">

                        {{-- Indicador del grupo seleccionado --}}
                        <div class="flex w-3 shrink-0 justify-center pt-1.5">

                            @if ($seleccionado)
                                <span
                                    class="block h-3 w-3 rounded-full bg-emerald-500 ring-4 ring-emerald-100"
                                    title="Grupo seleccionado"
                                ></span>
                            @endif

                        </div>

                        {{-- Información del grupo --}}
                        <button
                            type="button"
                            wire:click="seleccionarGrupo({{ $grupoItem->id }})"
                            class="min-w-0 flex-1 text-left"
                        >

                            <div class="truncate font-semibold text-slate-800">
                                {{ $grupoItem->materia->nombre }}
                            </div>

                            <div class="mt-1 text-sm text-slate-500">
                                {{ $grupoItem->etiquetaCiclo() }}
                            </div>

                            @if (! empty($grupoItem->aula))
                                <div class="mt-0.5 truncate text-xs text-slate-500">
                                    Aula: {{ $grupoItem->aula }}
                                </div>
                            @endif

                            @if ($grupoItem->relationLoaded('programa') && $grupoItem->programa)
                                <div class="mt-1">
                                    <span class="inline-flex max-w-full items-center truncate rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700">
                                        {{ $grupoItem->programa->nombre }}
                                    </span>
                                </div>
                            @endif

                            @if ($grupoItem->hora_inicio && $grupoItem->hora_fin)

                                <div class="mt-1 flex items-center gap-1.5 text-sm text-slate-600">
                                    <svg
                                        xmlns="http://www.w3.org/2000/svg"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke-width="1.8"
                                        stroke="currentColor"
                                        class="h-4 w-4"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            d="M12 6v6l4 2"
                                        />
                                        <circle
                                            cx="12"
                                            cy="12"
                                            r="9"
                                        />
                                    </svg>

                                    {{ substr($grupoItem->hora_inicio, 0, 5) }}
                                    -
                                    {{ substr($grupoItem->hora_fin, 0, 5) }}
                                </div>

                            @elseif ($grupoItem->estaPendienteConfiguracionHorario())

                                <div class="mt-1 inline-flex items-center rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800">
                                    Pendiente de configurar fecha y horario
                                </div>

                            @else

                                <div class="mt-1 text-sm text-amber-600">
                                    Sin horario
                                </div>

                            @endif

                            <div class="mt-2 text-sm font-medium text-slate-700">
                                {{ $grupoItem->estudiantes->count() }}
                                {{ $grupoItem->estudiantes->count() === 1 ? 'estudiante' : 'estudiantes' }}
                            </div>

                        </button>

                        {{-- Botones --}}
<div class="flex shrink-0 items-center gap-1">

    {{-- EDITAR --}}
    <button
        type="button"
        wire:click="editar({{ $grupoItem->id }})"
        @disabled($periodoSoloLectura || ! $grupoItem->esEditable())
        title="Editar grupo"
        aria-label="Editar grupo"
        class="flex h-9 w-9 items-center justify-center rounded-lg text-gray-500 transition hover:text-indigo-600 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:text-gray-500"
    >

        <svg
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 24 24"
            fill="currentColor"
            class="h-5 w-5"
        >
            <path
                d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497L21.174 6.812Z"
            />
        </svg>

    </button>


    {{-- ELIMINAR --}}
    <button
        type="button"
        wire:click="solicitarEliminacion({{ $grupoItem->id }})"
        @disabled($periodoSoloLectura || ! $grupoItem->esEditable())
        title="Eliminar grupo"
        aria-label="Eliminar grupo"
        class="flex h-9 w-9 items-center justify-center rounded-lg text-gray-500 transition hover:text-red-600 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:text-gray-500"
    >

        <svg
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 24 24"
            fill="currentColor"
            class="h-5 w-5"
        >
            <path
                fill-rule="evenodd"
                d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z"
                clip-rule="evenodd"
            />
        </svg>

    </button>

</div>

                    </div>
                </div>

            @empty

                <div class="px-5 py-8 text-center">
                    <p class="text-sm text-slate-500">
                        Aún no tienes grupos creados.
                    </p>
                </div>

            @endforelse

        </div>
    </div>
</aside>

        </div>

    </div>


    {{-- ========================================================== --}}
    {{-- MODAL CONFIRMAR GUARDADO                                  --}}
    {{-- ========================================================== --}}

    @if ($mostrarConfirmacionGuardar)

        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 px-4"
            x-data
        >

            <div
                class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl"
            >

                <div class="flex items-start gap-4">

                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-indigo-600">
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.8"
                            stroke="currentColor"
                            class="h-6 w-6"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M5 12.75 9 17l10-10"
                            />
                        </svg>
                    </div>

                    <div>

                        <h3 class="text-lg font-bold text-gray-800">
                            Guardar cambios
                        </h3>

                        <p class="mt-2 text-sm leading-6 text-gray-500">
                            ¿Deseas guardar los cambios realizados en este grupo?
                        </p>

                    </div>

                </div>


                <div class="mt-6 flex justify-end gap-3">

                    <button
                        type="button"
                        wire:click="$set('mostrarConfirmacionGuardar', false)"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 transition hover:bg-gray-50"
                    >
                        Seguir editando
                    </button>

                    <button
                        type="button"
                        wire:click="guardarGrupo"
                        wire:loading.attr="disabled"
                        wire:target="guardarGrupo"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-60"
                    >

                        <span wire:loading.remove wire:target="guardarGrupo">
                            Sí, guardar
                        </span>

                        <span wire:loading wire:target="guardarGrupo">
                            Guardando...
                        </span>

                    </button>

                </div>

            </div>

        </div>

    @endif


    {{-- ========================================================== --}}
    {{-- MODAL IMPORTAR ESTRUCTURA DE PERÍODO ANTERIOR              --}}
    {{-- ========================================================== --}}

    @if ($mostrarModalImportarEstructura)

        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 px-4"
        >

            <div
                class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl"
            >

                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h3 class="text-lg font-bold text-gray-800">
                            Importar estructura de período anterior
                        </h3>

                        <p class="mt-1 text-sm text-gray-500">
                            Copia tus asignaturas hacia el período activo seleccionado ({{ $periodoSeleccionadoEtiqueta }}).
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="cerrarModalImportarEstructura"
                        aria-label="Cerrar modal"
                        class="rounded-lg p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-600"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs leading-5 text-amber-900">
                    <strong class="font-semibold">Importante:</strong> esta acción <strong>NO</strong> copia estudiantes, notas, asistencias, actividades, quizzes ni horas de clase (<code class="font-semibold">hora_inicio</code> y <code class="font-semibold">hora_fin</code> quedan vacíos para que asignes los nuevos horarios).
                </div>

                <form wire:submit.prevent="confirmarImportarEstructura" class="mt-5 space-y-4">
                    <div>
                        <label
                            for="importarPeriodoOrigenId"
                            class="mb-1.5 block text-sm font-medium text-gray-700"
                        >
                            Período de origen
                        </label>

                        <select
                            id="importarPeriodoOrigenId"
                            wire:model="importarPeriodoOrigenId"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-800 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"
                        >
                            <option value="">Selecciona un período anterior</option>
                            @foreach ($periodosOrigenImportacion as $periodoOrigen)
                                <option value="{{ $periodoOrigen->id }}">
                                    {{ $periodoOrigen->etiquetaFiltro() }}
                                </option>
                            @endforeach
                        </select>

                        @error('importarPeriodoOrigenId')
                            <p class="mt-1 text-xs font-medium text-red-600">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    <label class="flex items-start gap-2.5 rounded-xl border border-gray-200 bg-gray-50 px-3.5 py-3 text-sm text-gray-700 cursor-pointer">
                        <input
                            type="checkbox"
                            wire:model="importarCopiarEvaluaciones"
                            class="mt-0.5 h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                        >
                        <span>
                            Copiar estructura de evaluaciones y porcentajes (sin calificaciones)
                        </span>
                    </label>

                    @error('importar')
                        <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                            {{ $message }}
                        </div>
                    @enderror

                    <div class="flex justify-end gap-3 pt-2">
                        <button
                            type="button"
                            wire:click="cerrarModalImportarEstructura"
                            class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 transition hover:bg-gray-50"
                        >
                            Cancelar
                        </button>

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="confirmarImportarEstructura"
                            class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            <span wire:loading.remove wire:target="confirmarImportarEstructura">
                                Importar estructura
                            </span>

                            <span wire:loading wire:target="confirmarImportarEstructura">
                                Importando...
                            </span>
                        </button>
                    </div>
                </form>

            </div>

        </div>

    @endif

    {{-- ========================================================== --}}
    {{-- MODAL CONFIRMAR ELIMINACIÓN                               --}}
    {{-- ========================================================== --}}

    @if ($mostrarConfirmacionEliminar)

        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 px-4"
        >

            <div
                class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl"
            >

                <div class="flex items-start gap-4">

                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-600">

                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.8"
                            stroke="currentColor"
                            class="h-6 w-6"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M12 9v3.75m0 3.75h.008v.008H12v-.008ZM10.29 3.86 2.82 17.25A2 2 0 0 0 4.56 20.25h14.88a2 2 0 0 0 1.74-3L13.71 3.86a2 2 0 0 0-3.42 0Z"
                            />
                        </svg>

                    </div>


                    <div>

                        <h3 class="text-lg font-bold text-gray-800">
                            Eliminar grupo
                        </h3>

                        <p class="mt-2 text-sm leading-6 text-gray-500">

                            ¿Estás seguro de que deseas eliminar el grupo

                            <span class="font-semibold text-gray-700">
                                "{{ $nombreGrupoEliminar }}"
                            </span>?

                        </p>

                        <p class="mt-2 text-xs leading-5 text-red-500">
                            Esta acción eliminará también las asistencias, calificaciones y todos los documentos enviados y recibidos del grupo.
                            No se eliminarán las cuentas de los estudiantes.
                        </p>

                        @error('eliminarGrupo')
                            <p class="mt-2 text-xs font-medium text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                </div>


                <div class="mt-6 flex justify-end gap-3">

                    <button
                        type="button"
                        wire:click="cancelarEliminacion"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 transition hover:bg-gray-50"
                    >
                        Cancelar
                    </button>


                    <button
                        type="button"
                        wire:click="confirmarEliminacion"
                        wire:loading.attr="disabled"
                        wire:target="confirmarEliminacion"
                        class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-60"
                    >

                        <span wire:loading.remove wire:target="confirmarEliminacion">
                            Sí, eliminar
                        </span>

                        <span wire:loading wire:target="confirmarEliminacion">
                            Eliminando...
                        </span>

                    </button>

                </div>

            </div>

        </div>

    @endif

</div>
