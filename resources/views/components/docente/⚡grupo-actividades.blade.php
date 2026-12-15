<div class="min-h-screen bg-slate-50">

    <div class="mx-auto max-w-7xl px-6 py-6">

        {{-- ENCABEZADO --}}
        <div class="mb-6">

            <div>
                <p class="text-sm font-medium text-emerald-600">
                    Gestión académica
                </p>

                <h1 class="mt-1 text-2xl font-bold text-slate-800">
                    Actividades
                </h1>

                <p class="mt-1 text-sm text-slate-500">
                    Crea y administra talleres, tareas y actividades para tus estudiantes.
                </p>
            </div>

        </div>


        {{-- MENSAJE --}}
        @if (session('mensaje'))

            <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
                {{ session('mensaje') }}
            </div>

        @endif


        <div class="grid gap-6 lg:grid-cols-3">

            {{-- ================================================= --}}
            {{-- NUEVA ACTIVIDAD --}}
            {{-- ================================================= --}}

            <div class="lg:col-span-1">

                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">

                    <div class="flex items-start justify-between gap-3">

                        <div>
                            <h2 class="text-lg font-bold text-slate-800">
                                {{ $actividadEditandoId ? 'Editar actividad' : 'Nueva actividad' }}
                            </h2>

                            <p class="mt-1 text-sm text-slate-500">
                                {{ $actividadEditandoId
                                    ? 'Modifica la información de la actividad.'
                                    : 'Publica una actividad para tus estudiantes.' }}
                            </p>
                        </div>

                    </div>


                    <form
                        wire:submit="{{ $actividadEditandoId ? 'actualizarActividad' : 'crearActividad' }}"
                        class="mt-6 space-y-5"
                    >

                        {{-- GRUPO / MATERIA --}}
                        <div>

                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                Materia / grupo
                            </label>

                            <select
                                wire:model.live="grupoSeleccionadoId"
                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                            >

                                <option value="">
                                    Seleccionar materia...
                                </option>

                                @foreach ($grupos as $grupo)

                                    <option value="{{ $grupo->id }}">
                                        {{ $grupo->materia->nombre }}
                                        · Sem. {{ $grupo->semestre }} - {{ $grupo->anio }}
                                    </option>

                                @endforeach

                            </select>

                            @error('grupoSeleccionadoId')
                                <p class="mt-1 text-xs text-red-500">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>


                        {{-- TIPO --}}
                        <div>

                            <label for="tipo-actividad" class="mb-2 block text-sm font-medium text-slate-700">
                                Tipo de actividad
                            </label>

                            <select
                                id="tipo-actividad"
                                wire:model.live="tipo"
                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                            >
                                <option value="">Seleccionar tipo...</option>
                                <option value="taller">Taller</option>
                                <option value="proyecto">Proyecto</option>
                                <option value="actividad">Actividad</option>
                                <option value="otro">Otro</option>
                            </select>

                            @error('tipo')
                                <p class="mt-1 text-xs text-red-500">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>


                        @if ($tipo === 'otro')
                            <div>

                                <label for="tipo-personalizado" class="mb-2 block text-sm font-medium text-slate-700">
                                    Especificar tipo de actividad
                                </label>

                                <input
                                    id="tipo-personalizado"
                                    type="text"
                                    wire:model="tipoPersonalizado"
                                    maxlength="30"
                                    placeholder="Ej. Laboratorio, Exposición, Ensayo..."
                                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 placeholder-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                                >

                                @error('tipoPersonalizado')
                                    <p class="mt-1 text-xs text-red-500">
                                        {{ $message }}
                                    </p>
                                @enderror

                            </div>
                        @endif


                        @if ($grupoSeleccionadoId && $tipo !== '' && ! $actividadEditandoId && $talleresConfigurados->isNotEmpty())
                            @php
                                $etiquetaCategoriaPlanificada = match ($tipo) {
                                    'taller' => 'Taller planificado (Configuración)',
                                    'proyecto' => 'Proyecto planificado (Configuración)',
                                    'actividad' => 'Actividad planificada (Configuración)',
                                    default => 'Nota «Otro» planificada (Configuración)',
                                };
                                $opcionCrearNueva = match ($tipo) {
                                    'taller' => 'Crear nuevo taller',
                                    'proyecto' => 'Crear nuevo proyecto',
                                    'actividad' => 'Crear nueva actividad',
                                    default => 'Crear nueva actividad personalizada',
                                };
                            @endphp
                            {{-- ACTIVIDADES PLANIFICADAS DESDE CONFIGURACIÓN --}}
                            <div>
                                <label for="taller-configurado" class="mb-2 block text-sm font-medium text-slate-700">
                                    {{ $etiquetaCategoriaPlanificada }}
                                </label>

                                <select
                                    id="taller-configurado"
                                    wire:key="actividad-configurada-{{ $grupoSeleccionadoId }}-{{ $tipo }}"
                                    wire:model.live="evaluacionConfiguradaId"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                                >
                                    <option value="">{{ $opcionCrearNueva }}</option>
                                    @foreach ($talleresConfigurados as $tallerCfg)
                                        <option value="{{ $tallerCfg->id }}">
                                            {{ $tallerCfg->nombre }} — {{ number_format((float) ($tallerCfg->porcentaje ?? 0), 0) }} %
                                        </option>
                                    @endforeach
                                </select>

                                @error('evaluacionConfiguradaId')
                                    <p class="mt-1 text-xs text-red-500">
                                        {{ $message }}
                                    </p>
                                @enderror
                            </div>
                        @endif

                        @if ($grupoSeleccionadoId && $tipo !== '')
                            {{-- PORCENTAJE DE LA ACTIVIDAD --}}
                            <div>
                                <div class="mb-2 flex items-center justify-between gap-2">
                                    <label for="porcentaje-taller" class="block text-sm font-medium text-slate-700">
                                        Porcentaje de la actividad
                                    </label>
                                    <span class="rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">
                                        Disponible: {{ number_format((float) $disponibleTaller, 0) }} %
                                    </span>
                                </div>

                                @php
                                    $maxTallerPct = max(0, (int) floor($disponibleTaller));
                                @endphp
                                <select
                                    id="porcentaje-taller"
                                    wire:key="porcentaje-taller-{{ $grupoSeleccionadoId }}-{{ $tipo }}-{{ $evaluacionConfiguradaId ?? 'new' }}-{{ $maxTallerPct }}"
                                    wire:model="porcentajeTaller"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                                >
                                    @for ($p = 0; $p <= $maxTallerPct; $p++)
                                        <option value="{{ $p }}">{{ $p }} %</option>
                                    @endfor
                                </select>

                                @error('porcentaje')
                                    <p class="mt-1 text-xs text-red-500">
                                        {{ $message }}
                                    </p>
                                @enderror
                            </div>
                        @endif


                        {{-- TÍTULO --}}
                        <div>

                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                Título
                            </label>

                            <input
                                type="text"
                                wire:model="titulo"
                                placeholder="Ej. Taller de formularios HTML"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 placeholder-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                            >

                            @error('titulo')
                                <p class="mt-1 text-xs text-red-500">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>


                        {{-- DESCRIPCIÓN --}}
                        <div>

                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                Descripción / indicaciones
                            </label>

                            <textarea
                                wire:model="descripcion"
                                rows="4"
                                placeholder="Escribe las instrucciones para los estudiantes..."
                                class="w-full resize-none rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 placeholder-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                            ></textarea>

                            @error('descripcion')
                                <p class="mt-1 text-xs text-red-500">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>


                        {{-- FECHA Y HORA --}}
                        <div class="grid grid-cols-2 gap-3">

                            <div>

                                <label class="mb-2 block text-sm font-medium text-slate-700">
                                    Fecha límite
                                </label>

                                <input
                                    type="date"
                                    wire:model="fechaLimite"
                                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                                >

                                @error('fechaLimite')
                                    <p class="mt-1 text-xs text-red-500">
                                        {{ $message }}
                                    </p>
                                @enderror

                            </div>


                            <div>

                                <label class="mb-2 block text-sm font-medium text-slate-700">
                                    Hora límite
                                </label>

                                <input
                                    type="time"
                                    wire:model="horaLimite"
                                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                                >

                                @error('horaLimite')
                                    <p class="mt-1 text-xs text-red-500">
                                        {{ $message }}
                                    </p>
                                @enderror

                            </div>

                        </div>


                        {{-- ARCHIVO --}}
                        <div>

                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                Archivo adjunto
                            </label>

                            <input
                                type="file"
                                wire:model="archivo"

                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-600"
                                >
                                <div wire:loading wire:target="archivo" class="mt-2 text-sm text-blue-600">
    Subiendo archivo...
</div>

@if ($archivo)
    <p class="mt-2 text-sm text-emerald-600">
        Archivo seleccionado:
        {{ $archivo->getClientOriginalName() }}
    </p>
@endif

@error('archivo')
    <p class="mt-1 text-xs text-red-500">
        {{ $message }}
    </p>
@enderror

                            <p class="mt-1 text-xs text-slate-400">
                                PDF, Word, Excel, PowerPoint o ZIP · máximo 10 MB.
                            </p>

                            @error('archivo')
                                <p class="mt-1 text-xs text-red-500">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>


                        {{-- BOTONES --}}
                        <div class="flex gap-2">

                            <button
                                type="submit"
                                wire:loading.attr="disabled"
                                class="flex-1 rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-700 disabled:opacity-50"
                            >
                                <span wire:loading.remove>
                                    {{ $actividadEditandoId
                                        ? 'Guardar cambios'
                                        : 'Publicar actividad' }}
                                </span>

                                <span wire:loading>
                                    Guardando...
                                </span>
                            </button>


                            @if ($actividadEditandoId)

                                <button
                                    type="button"
                                    wire:click="limpiarFormulario"
                                    class="rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50"
                                >
                                    Cancelar
                                </button>

                            @endif

                        </div>

                    </form>

                </div>

            </div>


            {{-- ================================================= --}}
            {{-- ACTIVIDADES PUBLICADAS Y BORRADORES IA --}}
            {{-- ================================================= --}}

            <div class="lg:col-span-2">

                @if ($borradoresIa->isNotEmpty())
                    <div class="mb-6 rounded-2xl border border-amber-200 bg-white shadow-sm">
                        <div class="border-b border-amber-200 bg-amber-50/70 px-6 py-4">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h2 class="text-lg font-bold text-slate-800">
                                        Borradores del Asistente IA (no visibles para estudiantes)
                                    </h2>
                                    <p class="mt-0.5 text-xs text-slate-600">
                                        Estos borradores están guardados en una tabla independiente hasta que decidas publicarlos en Actividades.
                                    </p>
                                </div>

                                <span class="inline-flex items-center rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">
                                    Solo borrador · No visible para estudiantes
                                </span>
                            </div>
                        </div>

                        <div class="divide-y divide-slate-100">
                            @foreach ($borradoresIa as $borrador)
                                <div wire:key="borrador-ia-{{ $borrador->id }}" class="px-6 py-5">
                                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="rounded-md bg-amber-50 px-2 py-1 text-xs font-semibold uppercase text-amber-700 ring-1 ring-amber-200">
                                                    {{ $borrador->tipoFinal() }}
                                                </span>

                                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">
                                                    Solo borrador · No visible para estudiantes
                                                </span>

                                                @if ($borrador->tienePdf())
                                                    <span class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-[11px] font-semibold text-indigo-700 ring-1 ring-indigo-200">
                                                        PDF listo
                                                    </span>
                                                @endif

                                                @if ($borrador->porcentaje !== null)
                                                    <span class="rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">
                                                        {{ rtrim(rtrim(number_format((float) $borrador->porcentaje, 2, '.', ''), '0'), '.') }} %
                                                    </span>
                                                @endif
                                            </div>

                                            <h3 class="mt-2 font-semibold text-slate-800">
                                                {{ $borrador->titulo }}
                                            </h3>

                                            <p class="mt-1 text-xs font-medium text-slate-500">
                                                {{ $borrador->grupo?->materia?->nombre ?? 'Sin materia' }}
                                                @if ($borrador->grupo)
                                                    · Sem. {{ $borrador->grupo->semestre }} - {{ $borrador->grupo->anio }}
                                                @endif
                                                @if ($borrador->guiaEstudio)
                                                    · Guía: {{ $borrador->guiaEstudio->titulo }}
                                                @endif
                                            </p>

                                            <p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-600">
                                                {{ \Illuminate\Support\Str::limit($borrador->descripcion, 280) }}
                                            </p>

                                            <div class="mt-3 flex flex-wrap items-center gap-4 text-xs text-slate-500">
                                                <span>
                                                    Fecha límite:
                                                    {{ $borrador->fecha_limite ? $borrador->fecha_limite->format('d/m/Y') : 'Sin definir' }}
                                                </span>
                                                <span>
                                                    Hora límite:
                                                    {{ $borrador->hora_limite ? substr((string) $borrador->hora_limite, 0, 5) : 'Sin definir' }}
                                                </span>
                                            </div>
                                        </div>

                                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                                            @if ($borrador->tienePdf())
                                                <a
                                                    href="{{ route('docente.borradores-talleres.ver', $borrador) }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100"
                                                >
                                                    Ver PDF
                                                </a>

                                                <a
                                                    href="{{ route('docente.borradores-talleres.descargar', $borrador) }}"
                                                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                                >
                                                    Descargar PDF
                                                </a>
                                            @endif

                                            <button
                                                type="button"
                                                wire:click="prepararPublicacionBorradorIa({{ $borrador->id }})"
                                                wire:loading.attr="disabled"
                                                class="rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-emerald-700 disabled:opacity-50"
                                            >
                                                Editar / Publicar
                                            </button>

                                            <button
                                                type="button"
                                                wire:click="descartarBorradorIa({{ $borrador->id }})"
                                                wire:loading.attr="disabled"
                                                class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 disabled:opacity-50"
                                            >
                                                Descartar
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">

                    <div class="border-b border-slate-200 px-6 py-5">

                        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
{{-- Filtro de actividades por materia --}}
    <div>
        <h2 class="text-lg font-bold text-slate-800">
            Actividades publicadas
        </h2>

        <p class="mt-1 text-sm text-slate-500">
            Consulta y administra las actividades publicadas para tus grupos.
        </p>
    </div>

    <div class="w-full md:w-64">

        <select
            wire:model.live="filtroGrupoId"
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
        >

            <option value="">
                Todos los grupos
            </option>

            @foreach ($grupos as $grupo)

                <option value="{{ $grupo->id }}">
                    {{ $grupo->materia->nombre }}
                    · Sem. {{ $grupo->semestre }} - {{ $grupo->anio }}
                </option>

            @endforeach

        </select>

    </div>

</div>

                    </div>

                    {{-- AVISO DE VENCIMIENTO EN ACTIVIDADES --}}
                    @if ($actividadesProximas->isNotEmpty())

    <div class="border-b border-amber-200 bg-amber-50 px-6 py-4">

        <div class="flex items-start gap-3">

            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-600">
                ⚠️
            </div>

            <div class="min-w-0">

                <p class="font-semibold text-amber-800">
                    Actividades próximas a vencer
                </p>

                <p class="mt-1 text-sm text-amber-700">
                    Tienes
                    {{ $actividadesProximas->count() }}
                    {{ $actividadesProximas->count() === 1 ? 'actividad' : 'actividades' }}
                    con fecha límite dentro de los próximos 3 días.
                </p>

                <div class="mt-3 space-y-2">

                    @foreach ($actividadesProximas as $actividad)

                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">

                            <span class="font-semibold text-amber-900">
                                {{ $actividad->titulo }}
                            </span>

                            <span class="text-amber-700">
                                {{ $actividad->materia_nombre }}
                            </span>

                            <span class="font-medium text-red-600">
                                Vence:
                                {{ $actividad->fecha_limite->format('d/m/Y') }}
                                {{ \Carbon\Carbon::parse($actividad->hora_limite)->format('H:i') }}
                            </span>

                        </div>

                    @endforeach

                </div>

            </div>

        </div>

    </div>

@endif



@if ($mostrarRespuestas && $actividadSeleccionada)

    <div class="px-6 py-5">

        <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-indigo-600">
                    Entregas de la actividad
                </p>

                <h2 class="mt-1 text-xl font-bold text-slate-800">
                    {{ $actividadSeleccionada->titulo }}
                </h2>

                <p class="mt-1 text-sm text-slate-500">
                    {{ $actividadSeleccionada->materia_nombre }}
                    · {{ $respuestas->count() }}
                    {{ $respuestas->count() === 1 ? 'entrega' : 'entregas' }}
                </p>
            </div>

            <button
                type="button"
                wire:click="cerrarRespuestas"
                class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50"
            >
                ← Volver a actividades
            </button>
        </div>

        @if ($respuestas->isEmpty())

            <div class="rounded-xl border border-dashed border-slate-300 px-6 py-10 text-center">
                <p class="font-semibold text-slate-700">
                    Todavía no hay entregas
                </p>

                <p class="mt-1 text-sm text-slate-500">
                    Las respuestas de los estudiantes aparecerán aquí.
                </p>
            </div>

        @else

            <div class="space-y-4">

                @foreach ($respuestas as $respuesta)

                    @php
                        $evaluacionRespuesta = $respuesta->actividad->evaluacion;
                        $calificacionActual = $evaluacionRespuesta?->calificaciones
                            ->firstWhere('estudiante_id', $respuesta->estudiante_id);
                        $notaActual = $calificacionActual?->nota;
                    @endphp

                    <div
                        wire:key="entrega-{{ $respuesta->id }}"
                        class="rounded-xl border border-slate-200 p-4"
                    >
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">

                            <div class="min-w-0">
                                <h3 class="font-semibold text-slate-800">
                                    {{ $respuesta->estudiante->user->name
                                        ?? $respuesta->estudiante->nombre
                                        ?? 'Estudiante' }}
                                </h3>

                                <p class="mt-1 text-sm text-slate-500">
                                    {{ $respuesta->asunto ?: 'Entrega sin asunto' }}
                                </p>

                                <p class="mt-1 text-xs text-slate-400">
                                    Enviada:
                                    {{ $respuesta->created_at?->format('d/m/Y H:i') }}
                                </p>

                                @if ($respuesta->archivo)
                                    <p class="mt-2 text-sm">
                                        <a
                                            href="{{ asset('storage/' . $respuesta->archivo) }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="font-medium text-indigo-600 hover:underline"
                                        >
                                            Ver archivo adjunto
                                        </a>
                                    </p>
                                @endif
                            </div>

                            <button
                                type="button"
                                wire:click="abrirDetalleRespuesta({{ $respuesta->id }})"
                                class="shrink-0 rounded-lg border border-slate-200 px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50"
                            >
                                Ver entrega completa
                            </button>

    <button
    type="button"
    wire:click="abrirMensajeIndividual({{ $respuesta->id }})"
    title="{{ $respuesta->mensaje_docente ? 'Editar mensaje para este estudiante' : 'Escribir mensaje para este estudiante' }}"
    aria-label="Escribir o editar mensaje individual"
    class="inline-flex items-center justify-center rounded-lg border border-amber-200 bg-amber-50 p-2 text-amber-700 transition hover:bg-amber-100"
    >
    <svg
        class="h-5 w-5"
        fill="none"
        stroke="currentColor"
        viewBox="0 0 24 24"
    >
        <path
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke-width="1.8"
            d="M21 11.5a8.4 8.4 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.4 8.4 0 01-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.4 8.4 0 013.8-.9h.5a8.5 8.5 0 018 8v.5z"
        />
    </svg>
    </button>


                        </div>

                        <div class="mt-4 border-t border-slate-100 pt-4">

                            @if ($evaluacionRespuesta)

                                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">

                                    <div class="w-full sm:max-w-xs">
                                        <label
                                            for="nota-{{ $respuesta->id }}"
                                            class="mb-1 block text-sm font-medium text-slate-700"
                                        >
                                            Nota (0 a 5)
                                        </label>

                                        <input
                                            id="nota-{{ $respuesta->id }}"
                                            type="number"
                                            min="0"
                                            max="5"
                                            step="0.1"
                                            wire:model="notas.{{ $respuesta->id }}"
                                            placeholder="Ej. 4.5"
                                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100"
                                        >

                                        @error('nota')
                                            <p class="mt-1 text-xs text-red-600">
                                                {{ $message }}
                                            </p>
                                        @enderror
                                    </div>

                                    <button
                                        type="button"
                                        wire:click="guardarNota({{ $respuesta->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="guardarNota({{ $respuesta->id }})"
                                        class="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50"
                                    >
                                        Guardar calificación
                                    </button>

                                </div>

                                <div class="mt-3">
                                    <label
                                        for="comentario-{{ $respuesta->id }}"
                                        class="mb-1 block text-sm font-medium text-slate-700"
                                    >
                                        Comentario de la calificación (opcional)
                                    </label>

                                    <textarea
                                        id="comentario-{{ $respuesta->id }}"
                                        rows="2"
                                        maxlength="2000"
                                        wire:model="comentarios.{{ $respuesta->id }}"
                                        placeholder="Observación visible para el estudiante junto a su nota."
                                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100"
                                    ></textarea>

                                    @error('comentario')
                                        <p class="mt-1 text-xs text-red-600">
                                            {{ $message }}
                                        </p>
                                    @enderror
                                </div>

                                <p class="mt-2 text-xs text-slate-500">
                                    Nota actual:
                                    <strong>
                                        {{ $notaActual !== null ? number_format((float) $notaActual, 1) : 'Sin calificar' }}
                                    </strong>
                                </p>

                            @else

                                <p class="text-sm text-amber-700">
                                    Esta actividad no tiene una evaluación vinculada;
                                    no se puede asignar una nota desde aquí.
                                </p>

                            @endif

                        </div>
                    </div>

                @endforeach

            </div>

        @endif


    </div>

@else



    @if ($actividades->isEmpty())

    <div class="px-6 py-12 text-center">

        <p class="font-medium text-slate-600">
            No hay actividades publicadas.
        </p>

        <p class="mt-1 text-sm text-slate-400">
            Las actividades que publiques aparecerán aquí.
        </p>

    </div>

@else

    <div class="divide-y divide-slate-100">

        @foreach ($actividades as $actividad)

            <div class="px-6 py-5">

                <div class="flex items-start justify-between gap-4">

                    <div class="min-w-0 flex-1">

                        <div class="flex flex-wrap items-center gap-2">

                            <span class="rounded-md bg-emerald-50 px-2 py-1 text-xs font-semibold uppercase text-emerald-600">
                                {{ $actividad->tipo }}
                            </span>

                            <h3 class="font-semibold text-slate-800">
                                {{ $actividad->titulo }}
                            </h3>

                        </div>


                        <p class="mt-1 text-xs font-medium text-slate-400">
                            {{ $actividad->materia_nombre }}
                            · Sem. {{ $actividad->semestre_grupo }}
                            - {{ $actividad->anio_grupo }}
                        </p>


                        @if ($actividad->descripcion)

                            <p class="mt-2 text-sm leading-6 text-slate-500">
                                {{ $actividad->descripcion }}
                            </p>

                        @endif


                        <div class="mt-4 flex flex-wrap items-center gap-4 text-xs text-slate-500">

                            <span>
                                📅
                                {{ $actividad->fecha_limite->format('d/m/Y') }}
                            </span>

                            <span>
                                🕐
                                {{ \Carbon\Carbon::parse($actividad->hora_limite)->format('H:i') }}
                            </span>

{{-- MOSTRAR EL ARCHIVO ADJUNTO --}}
@if ($actividad->archivo)

    <div class="mt-4 flex flex-wrap items-center gap-2">

        {{-- VER ARCHIVO --}}
        <a
            href="{{ route('docente.actividad.archivo', $actividad) }}"
            target="_blank"
            title="Ver archivo"
            class="inline-flex items-center gap-2 rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-xs font-semibold text-indigo-600 transition hover:bg-indigo-100"
        >

            <svg
                class="h-4 w-4"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="1.8"
                    d="M15 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V7l-5-5z"
                />

                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="1.8"
                    d="M14 2v6h6"
                />
            </svg>

            Ver archivo

        </a>


        {{-- DESCARGAR ARCHIVO --}}
        <a
            href="{{ asset('storage/' . $actividad->archivo) }}"
            download
            title="Descargar archivo"
            class="inline-flex items-center justify-center rounded-lg border border-slate-200 bg-slate-50 p-2 text-slate-600 transition hover:bg-slate-100"
        >

            <svg
                class="h-4 w-4"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="1.8"
                    d="M12 3v12"
                />

                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="1.8"
                    d="M7 10l5 5 5-5"
                />

                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="1.8"
                    d="M5 21h14"
                />

            </svg>

        </a>

    </div>

@endif

                        </div>


@if (mb_strtolower($actividad->tipo, 'UTF-8') === 'taller')
    @php
        $sinLeer = (int) ($actividad->respuestas_sin_leer_count ?? 0);
    @endphp

    <div class="mt-3">
        <button
            type="button"
            wire:click="verRespuestas({{ $actividad->id }})"
            title="{{ $sinLeer > 0 ? $sinLeer . ' respuestas sin leer' : 'Todas las respuestas están leídas' }}"
            aria-label="{{ $sinLeer > 0 ? $sinLeer . ' respuestas sin leer' : 'Todas las respuestas están leídas' }}"
            class="relative inline-flex h-10 w-10 items-center justify-center rounded-xl border transition
                {{ $sinLeer > 0
                    ? 'border-amber-200 bg-amber-50 text-amber-600 hover:bg-amber-100'
                    : 'border-emerald-200 bg-emerald-50 text-emerald-600 hover:bg-emerald-100' }}"
        >
            <svg
                class="h-6 w-6"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
                stroke-width="1.8"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="M3 7.5l9 7 9-7M4.5 5h15A1.5 1.5 0 0121 6.5v11a1.5 1.5 0 01-1.5 1.5h-15A1.5 1.5 0 013 17.5v-11A1.5 1.5 0 014.5 5z"
                />
            </svg>

            @if ($sinLeer > 0)
                <span class="absolute -right-2 -top-2 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold text-white">
                    {{ $sinLeer }}
                </span>
            @else
                <span class="absolute -right-2 -top-2 flex h-5 w-5 items-center justify-center rounded-full bg-emerald-600 text-white">
                    <svg
                        class="h-3 w-3"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                        stroke-width="2.5"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M5 12l4 4L19 6"
                        />
                    </svg>
                </span>
            @endif
        </button>
    </div>
@endif



                    </div>


                    {{-- ACCIONES --}}
                    <div class="flex shrink-0 items-center gap-1.5">

                        <button
                            type="button"
                            wire:click="editar({{ $actividad->id }})"
                            title="Editar actividad"
                            class="flex h-9 w-9 items-center justify-center rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-600 transition hover:bg-indigo-100"
                        >
                            <svg
                                class="h-4 w-4"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="1.8"
                                    d="M16.862 3.487a2.1 2.1 0 013 2.975L8.5 17.824 4 19l1.176-4.5L16.862 3.487z"
                                />
                            </svg>
                        </button>


@if (mb_strtolower($actividad->tipo, 'UTF-8') === 'taller')
    <button
        type="button"
        wire:click="abrirModalMensaje({{ $actividad->id }})"
        title="{{ $actividad->mensaje_docente ? 'Editar mensaje del taller' : 'Añadir mensaje al taller' }}"
        aria-label="Añadir o editar mensaje del taller"
        class="flex h-9 w-9 items-center justify-center rounded-lg border border-amber-200 bg-amber-50 text-amber-700 transition hover:bg-amber-100"
    >
        <svg
            class="h-4 w-4"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
        >
            <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="1.8"
                d="M21 11.5a8.4 8.4 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.4 8.4 0 01-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.4 8.4 0 013.8-.9h.5a8.5 8.5 0 018 8v.5z"
            />
        </svg>
    </button>
@endif


<button
    type="button"
    wire:click="verRespuestas({{ $actividad->id }})"
    class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-3 py-2 text-sm font-medium text-white transition hover:bg-indigo-700"
>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        class="h-4 w-4"
        fill="none"
        viewBox="0 0 24 24"
        stroke="currentColor"
        stroke-width="2"
    >
        <path
            stroke-linecap="round"
            stroke-linejoin="round"
            d="M8 10h8m-8 4h5m5-9H6a2 2 0 00-2 2v10a2 2 0 002 2h5l3 3 3-3h3a2 2 0 002-2V7a2 2 0 00-2-2z"
        />
    </svg>

    Respuestas
</button>

                        <button
                            type="button"
                            wire:click="solicitarEliminacion({{ $actividad->id }})"
                            title="Eliminar actividad"
                            class="flex h-9 w-9 items-center justify-center rounded-lg border border-red-200 bg-red-50 text-red-500 transition hover:bg-red-100"
                        >
                            <svg
                                class="h-4 w-4"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="1.8"
                                    d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"
                                />
                            </svg>
                        </button>

                    </div>

                </div>

            </div>

        @endforeach

    </div>

@endif
@endif
                </div>

            </div>

        </div>

    </div>


    {{-- ========================================================= --}}
    {{-- MODAL CONFIRMACIÓN ELIMINAR --}}
    {{-- ========================================================= --}}

    @if ($mostrarConfirmacionEliminar)

        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4">

            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">

                <div class="flex h-12 w-12 items-center justify-center rounded-full bg-red-50 text-red-500">

                    <svg
                        class="h-6 w-6"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M12 9v4m0 4h.01M5.5 19h13a1.5 1.5 0 001.3-2.25L13.3 5.5a1.5 1.5 0 00-2.6 0l-6.5 11.25A1.5 1.5 0 005.5 19z"
                        />
                    </svg>

                </div>


                <h3 class="mt-4 text-lg font-bold text-slate-800">
                    ¿Eliminar actividad?
                </h3>

                <p class="mt-2 text-sm leading-6 text-slate-500">
                    La actividad y su archivo adjunto serán eliminados.
                    Esta acción no se puede deshacer.
                </p>


                <div class="mt-6 flex justify-end gap-3">

                    <button
                        type="button"
                        wire:click="cancelarEliminacion"
                        class="rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        wire:click="eliminarActividad"
                        class="rounded-lg bg-red-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-700"
                    >
                        Sí, eliminar
                    </button>

                </div>

            </div>

        </div>

    @endif

@if ($mostrarDetalleRespuesta && $detalleRespuesta)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
        <div class="w-full max-w-2xl rounded-2xl bg-white p-6 shadow-xl">
            <div class="mb-5 flex items-center justify-between">
                <h2 class="text-xl font-bold text-gray-800">
                    Detalle de la entrega
                </h2>

                <button
                    type="button"
                    wire:click="cerrarDetalleRespuesta"
                    class="rounded-lg px-3 py-2 text-gray-500 hover:bg-gray-100"
                >
                    Cerrar
                </button>
            </div>

            <p class="mb-2 text-sm text-gray-500">
                Actividad: {{ $detalleRespuesta['actividad'] }}
            </p>

            <p class="mb-4 text-sm text-gray-500">
                Estudiante: {{ $detalleRespuesta['estudiante'] }}
            </p>

            <h3 class="mb-2 font-semibold text-gray-800">
                {{ $detalleRespuesta['asunto'] ?: 'Sin asunto' }}
            </h3>

            <div class="mb-5 whitespace-pre-wrap rounded-xl bg-gray-50 p-4 text-gray-700">{{ $detalleRespuesta['respuesta'] ?: 'El estudiante no escribió una respuesta.' }}</div>

            @if ($detalleRespuesta['archivo'])
                <a
                    href="{{ asset('storage/' . $detalleRespuesta['archivo']) }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-2 rounded-lg bg-indigo-50 px-4 py-2 text-indigo-700 hover:bg-indigo-100"
                >
                    Ver archivo adjunto
                </a>
            @endif
        </div>
    </div>
@endif

@if ($mostrarModalMensaje)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
        <div
            class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl"
            role="dialog"
            aria-modal="true"
            aria-labelledby="titulo-modal-mensaje"
        >
            <h2 id="titulo-modal-mensaje" class="text-lg font-bold text-slate-800">
                Mensaje para los estudiantes
            </h2>

            <p class="mt-1 text-sm text-slate-500">
                Escribe las indicaciones o aclaraciones generales de este taller.
            </p>

            <textarea
                wire:model="mensajeDocente"
                rows="5"
                maxlength="5000"
                placeholder="Escribe el mensaje para los estudiantes..."
                class="mt-4 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100"
            ></textarea>

            @error('mensajeDocente')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror

            <div class="mt-5 flex justify-end gap-3">
                <button
                    type="button"
                    wire:click="cancelarModalMensaje"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50"
                >
                    Cancelar
                </button>

                <button
                    type="button"
                    wire:click="guardarMensajeDocente"
                    wire:loading.attr="disabled"
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"
                >
                    Guardar
                </button>
            </div>
        </div>
    </div>
@endif

@if ($mostrarModalMensajeIndividual)
    <div class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/50 p-4">
        <div
            class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl"
            role="dialog"
            aria-modal="true"
            aria-labelledby="titulo-mensaje-individual"
        >
            <h2 id="titulo-mensaje-individual" class="text-lg font-bold text-slate-800">
                Mensaje para el estudiante
            </h2>

            <p class="mt-1 text-sm text-slate-500">
                Escribe las observaciones o correcciones para esta entrega.
            </p>

            <textarea
                wire:model="mensajeDocenteIndividual"
                rows="5"
                maxlength="5000"
                placeholder="Escribe aquí tus observaciones..."
                class="mt-4 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100"
            ></textarea>

            @error('mensajeDocenteIndividual')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror

            <div class="mt-5 flex justify-end gap-3">
                <button
                    type="button"
                    wire:click="cancelarMensajeIndividual"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50"
                >
                    Cancelar
                </button>

                <button
                    type="button"
                    wire:click="guardarMensajeIndividual"
                    wire:loading.attr="disabled"
                    wire:target="guardarMensajeIndividual"
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"
                >
                    Guardar
                </button>
            </div>
        </div>
    </div>
@endif

@if ($mostrarModalPublicarBorrador)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div
                class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-6 shadow-xl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="titulo-modal-publicar-borrador"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800">
                            Solo borrador · No visible para estudiantes
                        </span>
                        <h2 id="titulo-modal-publicar-borrador" class="mt-2 text-lg font-bold text-slate-800">
                            Revisar, editar PDF y publicar en Actividades
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">
                            Puedes editar el documento PDF y guardarlo como borrador cuantas veces necesites. Solo será visible para tus estudiantes cuando confirmes su publicación en Actividades.
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="cancelarPublicacionBorradorIa"
                        class="rounded-lg px-2 py-1 text-sm font-semibold text-slate-500 hover:bg-slate-100"
                    >
                        ×
                    </button>
                </div>

                @if ($borradorTienePdf && $borradorPublicarId)
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-indigo-200 bg-indigo-50/70 px-4 py-3">
                        <div class="text-xs font-medium text-indigo-900">
                            Documento PDF del borrador listo para revisión privada.
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <a
                                href="{{ route('docente.borradores-talleres.ver', $borradorPublicarId) }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center rounded-lg border border-indigo-300 bg-white px-3 py-1.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100"
                            >
                                Ver PDF actual
                            </a>
                            <a
                                href="{{ route('docente.borradores-talleres.descargar', $borradorPublicarId) }}"
                                class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                            >
                                Descargar PDF
                            </a>
                        </div>
                    </div>
                @endif

                @if (session('mensaje_borrador'))
                    <div class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800">
                        {{ session('mensaje_borrador') }}
                    </div>
                @endif

                @error('borradorPublicar')
                    <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
                        {{ $message }}
                    </div>
                @enderror

                <div class="mt-5 space-y-4">
                    @if ($borradorTipo === 'otro')
                        <div>
                            <label for="borrador-tipo-personalizado" class="mb-1 block text-sm font-medium text-slate-700">
                                Tipo personalizado
                            </label>
                            <input
                                id="borrador-tipo-personalizado"
                                type="text"
                                maxlength="30"
                                wire:model="borradorTipoPersonalizado"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                            >
                            @error('borradorTipoPersonalizado')
                                <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    <div>
                        <label for="borrador-titulo" class="mb-1 block text-sm font-medium text-slate-700">
                            Título
                        </label>
                        <input
                            id="borrador-titulo"
                            type="text"
                            maxlength="255"
                            wire:model="borradorTitulo"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                        >
                        @error('borradorTitulo')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="borrador-descripcion" class="mb-1 block text-sm font-medium text-slate-700">
                            Descripción / instrucciones de la actividad (breve)
                        </label>
                        <textarea
                            id="borrador-descripcion"
                            rows="3"
                            wire:model="borradorDescripcion"
                            placeholder="Instrucciones breves de entrega que se mostrarán en la tarjeta de Actividades."
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                        ></textarea>
                        @error('borradorDescripcion')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="borrador-contenido-documento" class="mb-1 block text-sm font-medium text-slate-700">
                            Contenido del documento PDF del taller
                        </label>
                        <textarea
                            id="borrador-contenido-documento"
                            rows="10"
                            wire:model="borradorContenidoDocumento"
                            placeholder="Objetivos, consignas, preguntas, ejercicios y criterios que irán en el archivo PDF."
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm leading-relaxed text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                        ></textarea>
                        <p class="mt-1 text-[11px] text-slate-400">
                            Puedes usar encabezados con #, listas numeradas (1., 2.) y viñetas (-). Este contenido alimenta el PDF adjunto y no se pega en la descripción breve de Actividades.
                        </p>
                        @error('borradorContenidoDocumento')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                    </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label for="borrador-fecha-limite" class="mb-1 block text-sm font-medium text-slate-700">
                            Fecha límite
                        </label>
                        <input
                            id="borrador-fecha-limite"
                            type="date"
                            wire:model="borradorFechaLimite"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                        >
                        @error('borradorFechaLimite')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="borrador-hora-limite" class="mb-1 block text-sm font-medium text-slate-700">
                            Hora límite
                        </label>
                        <input
                            id="borrador-hora-limite"
                            type="time"
                            wire:model="borradorHoraLimite"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                        >
                        @error('borradorHoraLimite')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <div class="mb-1 flex items-center justify-between gap-1">
                            <label for="borrador-porcentaje" class="block text-sm font-medium text-slate-700">
                                Porcentaje (%)
                            </label>
                            <span class="text-[11px] font-semibold text-emerald-700">
                                Disp.: {{ number_format((float) $disponibleBorrador, 0) }} %
                            </span>
                        </div>
                        <input
                            id="borrador-porcentaje"
                            type="number"
                            min="0"
                            max="100"
                            step="0.01"
                            wire:model="borradorPorcentaje"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                        >
                        @error('borradorPorcentaje')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label for="borrador-tipo-evento-calendario" class="mb-1 block text-sm font-medium text-slate-700">
                        Tipo de evento en el calendario <span class="text-xs font-normal text-slate-400">(opcional)</span>
                    </label>
                    <select
                        id="borrador-tipo-evento-calendario"
                        wire:model="borradorTipoEventoCalendario"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                    >
                        <option value="">Sin seleccionar (Evento por defecto)</option>
                        <option value="{{ \App\Models\CalendarioEvento::TIPO_TALLER }}">Taller</option>
                        <option value="{{ \App\Models\CalendarioEvento::TIPO_PROYECTO }}">Proyecto</option>
                        <option value="{{ \App\Models\CalendarioEvento::TIPO_ACTIVIDAD }}">Actividad</option>
                        <option value="{{ \App\Models\CalendarioEvento::TIPO_EVENTO }}">Evento</option>
                        <option value="{{ \App\Models\CalendarioEvento::TIPO_IMPORTANTE }}">Importante</option>
                    </select>
                    <p class="mt-1 text-[11px] text-slate-400">
                        Al publicar, se añadirá automáticamente al calendario del grupo sin duplicados.
                    </p>
                    @error('borradorTipoEventoCalendario')
                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="mt-6 flex flex-wrap justify-end gap-2.5">
                <button
                    type="button"
                    wire:click="cancelarPublicacionBorradorIa"
                    class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50"
                >
                    Cancelar
                </button>

                <button
                    type="button"
                    wire:click="guardarCambiosBorradorIa"
                    wire:loading.attr="disabled"
                    wire:target="guardarCambiosBorradorIa,confirmarPublicacionBorradorIa"
                    class="rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-2 text-sm font-semibold text-indigo-700 transition hover:bg-indigo-100 disabled:opacity-50"
                >
                    Guardar borrador y actualizar PDF
                </button>

                <button
                    type="button"
                    wire:click="confirmarPublicacionBorradorIa"
                    wire:loading.attr="disabled"
                    wire:target="guardarCambiosBorradorIa,confirmarPublicacionBorradorIa"
                    class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50"
                >
                    Confirmar y publicar en Actividades
                </button>
            </div>
        </div>
    </div>
@endif

</div>
