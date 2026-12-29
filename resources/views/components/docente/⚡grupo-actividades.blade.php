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

        <div class="mb-5 space-y-3">
            @include('components.docente.partials.filtro-periodo')
            @include('components.docente.partials.banner-solo-lectura')
        </div>

        @error('periodo')
            <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800">
                {{ $message }}
            </div>
        @enderror


        {{-- MENSAJES (Toast) --}}
        <x-toast-flash :mensaje="session('mensaje')" />
        <x-toast-flash :mensaje="session('mensaje_borrador')" />


        <div class="grid gap-6 lg:grid-cols-3">

            {{-- ================================================= --}}
            {{-- NUEVA ACTIVIDAD --}}
            {{-- ================================================= --}}

            <div class="lg:col-span-1">

                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">

                    <div class="flex items-start justify-between gap-3">

                        <div>
                            <h2 class="text-lg font-bold text-slate-800">
                                Nueva actividad
                            </h2>

                            <p class="mt-1 text-sm text-slate-500">
                                Publica una actividad para tus estudiantes.
                            </p>
                        </div>

                    </div>


                    <form
                        wire:submit="crearActividad"
                        class="mt-6"
                    >
                        <fieldset @disabled($periodoSoloLectura) class="space-y-5 {{ $periodoSoloLectura ? 'opacity-60' : '' }}">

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
                                        · {{ $grupo->etiquetaCiclo() }}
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
                                @disabled($periodoSoloLectura)
                                wire:loading.attr="disabled"
                                wire:target="crearActividad,archivo"
                                class="flex-1 rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <span wire:loading.remove wire:target="crearActividad">
                                    Publicar actividad
                                </span>

                                <span wire:loading wire:target="crearActividad">
                                    Guardando...
                                </span>
                            </button>

                        </div>

                        </fieldset>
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
                                                    · {{ $borrador->grupo->etiquetaCiclo() }}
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

                                            @if (! $periodoSoloLectura)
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
                                            @endif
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
                    · {{ $grupo->etiquetaCiclo() }}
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

                            @if (! $periodoSoloLectura)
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
                            @endif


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
                                            @disabled($periodoSoloLectura)
                                            placeholder="Ej. 4.5"
                                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500"
                                        >

                                        @error('nota')
                                            <p class="mt-1 text-xs text-red-600">
                                                {{ $message }}
                                            </p>
                                        @enderror
                                    </div>

                                    @if (! $periodoSoloLectura)
                                        <button
                                            type="button"
                                            wire:click="guardarNota({{ $respuesta->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="guardarNota({{ $respuesta->id }})"
                                            class="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50"
                                        >
                                            Guardar calificación
                                        </button>
                                    @endif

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
                                        @disabled($periodoSoloLectura)
                                        placeholder="Observación visible para el estudiante junto a su nota."
                                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500"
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

                            @foreach (($reutilizacionesPorActividad[$actividad->id] ?? []) as $etiquetaReut)
                                <span class="inline-flex items-center rounded-full border border-sky-200 bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700">
                                    {{ $etiquetaReut }}
                                </span>
                            @endforeach

                        </div>


                        <p class="mt-1 text-xs font-medium text-slate-400">
                            {{ $actividad->materia_nombre }}
                            · {{ $actividad->etiqueta_ciclo_grupo ?? "Sem. {$actividad->semestre_grupo} - {$actividad->anio_grupo}" }}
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

                        @if ($tieneDestinosReutilizacion ?? false)
                            <button
                                type="button"
                                wire:click="abrirModalReutilizar({{ $actividad->id }})"
                                title="Reutilizar en un ciclo activo"
                                class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-sky-200 bg-sky-50 px-2.5 text-xs font-semibold text-sky-700 transition hover:bg-sky-100"
                            >
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                </svg>
                                <span>Reutilizar</span>
                            </button>
                        @endif

                        @if (! $periodoSoloLectura)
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

                        @if (! $periodoSoloLectura)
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
                        @endif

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
                        @disabled($periodoSoloLectura)
                        class="rounded-lg bg-red-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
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
                    @disabled($periodoSoloLectura)
                    wire:loading.attr="disabled"
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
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
                    @disabled($periodoSoloLectura)
                    wire:loading.attr="disabled"
                    wire:target="guardarMensajeIndividual"
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    Guardar
                </button>
            </div>
        </div>
    </div>
@endif

@if ($mostrarModalPublicarBorrador)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]">
        <div
            class="flex max-h-[92vh] w-full max-w-5xl flex-col rounded-2xl bg-white shadow-2xl"
            role="dialog"
            aria-modal="true"
            aria-labelledby="titulo-modal-publicar-borrador"
        >
            {{-- Cabecera --}}
            <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
                <div>
                    <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800">
                        Solo borrador · No visible para estudiantes
                    </span>
                    <h2 id="titulo-modal-publicar-borrador" class="mt-1.5 text-lg font-bold text-slate-900">
                        Editar actividad borrador (IA)
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Edita los datos, inserta imágenes en el documento PDF y elige los destinatarios antes de publicar.
                    </p>
                </div>

                <button
                    type="button"
                    wire:click="cancelarPublicacionBorradorIa"
                    aria-label="Cerrar panel"
                    class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                >
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            {{-- Cuerpo en 2 columnas (estilo Guías de Estudio) --}}
            <div class="flex-1 overflow-y-auto px-6 py-5">
                @error('borradorPublicar')
                    <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-2.5 text-xs font-medium text-red-700">
                        {{ $message }}
                    </div>
                @enderror

                <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                    {{-- COLUMNA IZQUIERDA: INFORMACIÓN Y EDITOR PDF CON IMÁGENES --}}
                    <div class="space-y-4 rounded-2xl border border-slate-200 bg-slate-50/40 p-5 lg:col-span-7">
                        @if ($borradorTienePdf && $borradorPublicarId)
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-indigo-200 bg-indigo-50/70 px-3.5 py-2.5">
                                <span class="text-xs font-semibold text-indigo-900">
                                    PDF privado listo para revisión
                                </span>
                                <div class="flex flex-wrap items-center gap-2">
                                    <a
                                        href="{{ route('docente.borradores-talleres.ver', $borradorPublicarId) }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center rounded-lg border border-indigo-300 bg-white px-2.5 py-1 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100"
                                    >
                                        Ver PDF
                                    </a>
                                    <a
                                        href="{{ route('docente.borradores-talleres.descargar', $borradorPublicarId) }}"
                                        class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                    >
                                        Descargar PDF
                                    </a>
                                </div>
                            </div>
                        @endif

                        {{-- Tipo de actividad + Porcentaje --}}
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label for="borrador-tipo" class="block text-xs font-semibold text-slate-700">
                                    Tipo de actividad
                                    <select
                                        id="borrador-tipo"
                                        wire:model.live="borradorTipo"
                                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >
                                        <option value="taller">Taller</option>
                                        <option value="proyecto">Proyecto</option>
                                        <option value="actividad">Actividad</option>
                                        <option value="otro">Otro</option>
                                    </select>
                                </label>
                                @error('borradorTipo')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <label for="borrador-porcentaje" class="block text-xs font-semibold text-slate-700">
                                        Porcentaje (%)
                                    </label>
                                    <span class="rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">
                                        Disponible: {{ number_format((float) $disponibleBorrador, 0) }} %
                                    </span>
                                </div>
                                <input
                                    id="borrador-porcentaje"
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    wire:model="borradorPorcentaje"
                                    class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                >
                                @error('borradorPorcentaje')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        @if ($borradorTipo === 'otro')
                            <div>
                                <label for="borrador-tipo-personalizado" class="block text-xs font-semibold text-slate-700">
                                    Especificar tipo de actividad
                                    <input
                                        id="borrador-tipo-personalizado"
                                        type="text"
                                        maxlength="30"
                                        wire:model="borradorTipoPersonalizado"
                                        placeholder="Ej. Laboratorio, Exposición..."
                                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >
                                </label>
                                @error('borradorTipoPersonalizado')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        @endif

                        {{-- Título --}}
                        <div>
                            <label for="borrador-titulo" class="block text-xs font-semibold text-slate-700">
                                Título
                                <input
                                    id="borrador-titulo"
                                    type="text"
                                    maxlength="255"
                                    wire:model="borradorTitulo"
                                    class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                >
                            </label>
                            @error('borradorTitulo')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Descripción breve --}}
                        <div>
                            <label for="borrador-descripcion" class="block text-xs font-semibold text-slate-700">
                                Descripción breve
                                <textarea
                                    id="borrador-descripcion"
                                    rows="2"
                                    wire:model="borradorDescripcion"
                                    placeholder="Instrucciones breves que verán los estudiantes en Actividades."
                                    class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                ></textarea>
                            </label>
                            @error('borradorDescripcion')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Fecha límite + Hora límite --}}
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label for="borrador-fecha-limite" class="block text-xs font-semibold text-slate-700">
                                    Fecha límite
                                    <input
                                        id="borrador-fecha-limite"
                                        type="date"
                                        wire:model="borradorFechaLimite"
                                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >
                                </label>
                                @error('borradorFechaLimite')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="borrador-hora-limite" class="block text-xs font-semibold text-slate-700">
                                    Hora límite
                                    <input
                                        id="borrador-hora-limite"
                                        type="time"
                                        wire:model="borradorHoraLimite"
                                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >
                                </label>
                                @error('borradorHoraLimite')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        {{-- Tipo de evento en calendario --}}
                        <div>
                            <label for="borrador-tipo-evento-calendario" class="block text-xs font-semibold text-slate-700">
                                Tipo de evento en el calendario <span class="font-normal text-slate-400">(opcional)</span>
                                <select
                                    id="borrador-tipo-evento-calendario"
                                    wire:model="borradorTipoEventoCalendario"
                                    class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                >
                                    <option value="">Sin seleccionar (Evento por defecto)</option>
                                    <option value="{{ \App\Models\CalendarioEvento::TIPO_TALLER }}">Taller</option>
                                    <option value="{{ \App\Models\CalendarioEvento::TIPO_PROYECTO }}">Proyecto</option>
                                    <option value="{{ \App\Models\CalendarioEvento::TIPO_ACTIVIDAD }}">Actividad</option>
                                    <option value="{{ \App\Models\CalendarioEvento::TIPO_EVENTO }}">Evento</option>
                                    <option value="{{ \App\Models\CalendarioEvento::TIPO_IMPORTANTE }}">Importante</option>
                                </select>
                            </label>
                            @error('borradorTipoEventoCalendario')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Editor visual del contenido PDF con imágenes (estilo Guías de Estudio) --}}
                        <div class="space-y-2.5 rounded-xl border border-slate-200 bg-white p-3.5">
                            <div>
                                <p class="text-sm font-semibold text-slate-800">Contenido del documento PDF</p>
                                <p class="text-xs text-slate-500">Edita el contenido e inserta imágenes para regenerar el PDF automáticamente.</p>
                            </div>

                            <div
                                wire:key="editor-borrador-taller-{{ $borradorPublicarId ?? 'nuevo' }}-{{ $borradorEditorVersion }}"
                                x-data="window.crearEditorConImagenes($wire, { campoTexto: 'borradorContenidoDocumento', campoImagenes: 'borradorImagenes', campoSubida: 'borradorImagenNueva' })"
                                @borrador-taller-editor-quitar-imagen.window="quitarTodosChipsDeClave($event.detail.clave)"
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
                                            x-ref="inputImagen"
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

                                    @if ($borradorImagenes !== [])
                                        <span class="text-[11px] font-medium text-slate-500">
                                            {{ count($borradorImagenes) }}/{{ \App\Services\ActividadesService::MAX_IMAGENES_BORRADOR }}
                                            {{ count($borradorImagenes) === 1 ? 'imagen' : 'imágenes' }}
                                        </span>
                                    @endif
                                </div>

                                <div wire:ignore>
                                    <div
                                        id="borrador-contenido-documento"
                                        x-ref="editorContenido"
                                        contenteditable="true"
                                        role="textbox"
                                        aria-multiline="true"
                                        aria-label="Contenido del documento PDF del taller"
                                        data-placeholder="# Título de la sección&#10;Escribe las consignas, ejercicios o preguntas del documento PDF..."
                                        @input="sincronizarConWire(); guardarSeleccion();"
                                        @keydown="manejarTecla($event)"
                                        @keyup="guardarSeleccion()"
                                        @mouseup="guardarSeleccion()"
                                        @click="manejarClickEditor($event)"
                                        @blur="guardarSeleccion(); convertirTokensSueltosEnChips();"
                                        @paste="manejarPegado($event)"
                                        class="guia-editor-contenido min-h-[190px] max-h-[340px] w-full overflow-y-auto rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2.5 text-xs text-slate-800 focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    ></div>
                                </div>

                                <p
                                    x-show="errorSubidaCliente !== ''"
                                    x-cloak
                                    x-text="errorSubidaCliente"
                                    class="text-xs text-red-600"
                                ></p>

                                @error('borradorImagenNueva')
                                    <p class="text-xs text-red-600">{{ $message }}</p>
                                @enderror

                                @error('borradorContenidoDocumento')
                                    <p class="text-xs text-red-600">{{ $message }}</p>
                                @enderror

                                @if ($borradorImagenes !== [])
                                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                                        <div class="mb-2 flex items-center justify-between gap-2">
                                            <p class="text-xs font-semibold text-slate-700">
                                                Imágenes disponibles en el documento
                                            </p>
                                            <span class="text-[11px] text-slate-500">
                                                Haz clic en una miniatura para ubicarla
                                            </span>
                                        </div>

                                        <div class="grid grid-cols-3 gap-2.5 sm:grid-cols-4">
                                            @foreach ($borradorImagenes as $imgBorrador)
                                                @php
                                                    $imgClave = (string) ($imgBorrador['clave'] ?? '');
                                                    $imgEsIa = ($imgBorrador['origen'] ?? '') === 'visual_ia';
                                                    $imgDesc = trim((string) (($imgBorrador['titulo'] ?? '') ?: ($imgBorrador['nombre'] ?? $imgClave)));
                                                @endphp
                                                <div
                                                    wire:key="borrador-miniatura-{{ $imgClave }}"
                                                    class="group relative rounded-xl border border-slate-200 bg-white p-1.5 shadow-sm transition hover:border-blue-300 hover:shadow"
                                                >
                                                    <button
                                                        type="button"
                                                        wire:click="eliminarImagenBorradorIa('{{ $imgClave }}')"
                                                        @click.stop
                                                        title="Quitar imagen del taller"
                                                        aria-label="Quitar {{ $imgClave }} del taller"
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
                                                            @if (! empty($imgBorrador['preview_data_uri']))
                                                                <img
                                                                    src="{{ $imgBorrador['preview_data_uri'] }}"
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
                                            Escribe el nombre (ej. <span class="font-semibold text-slate-700">img1</span>) o haz clic en una miniatura para ubicar la imagen en el texto. Pulsa <span class="font-semibold text-slate-700">×</span> en la ficha del texto para quitarla de esa posición, o <span class="font-semibold text-slate-700">×</span> en la miniatura para eliminarla.
                                        </p>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- COLUMNA DERECHA: DESTINATARIOS (ESTILO GUÍAS DE ESTUDIO) --}}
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
                                wire:model.live="borradorEsIndividual"
                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                            >
                            <span>Seleccionar estudiantes individualmente</span>
                        </label>

                        <div class="relative mt-3">
                            <input
                                type="text"
                                wire:model.live.debounce.200ms="borradorBusquedaEstudiante"
                                placeholder="Buscar estudiante..."
                                class="w-full rounded-xl border border-slate-200 bg-white py-2 pl-3.5 pr-9 text-sm text-slate-700 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                            >
                            <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-slate-400">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                </svg>
                            </span>
                        </div>

                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs font-semibold">
                            @if ($borradorEsIndividual)
                                <p class="text-blue-600" x-data>
                                    <span x-text="($wire.borradorEstudianteIds || []).length">{{ count($borradorEstudianteIds) }}</span> de {{ $estudiantesGrupoBorradorTotal }} seleccionados
                                </p>
                                @if ($estudiantesGrupoBorradorTotal > 0)
                                    <div class="flex items-center gap-2">
                                        <button
                                            type="button"
                                            wire:click="seleccionarTodosEstudiantesBorrador"
                                            class="text-[11px] font-semibold text-blue-600 hover:underline"
                                        >
                                            Seleccionar todos
                                        </button>
                                        <span class="text-slate-300">·</span>
                                        <button
                                            type="button"
                                            wire:click="limpiarEstudiantesBorrador"
                                            class="text-[11px] font-semibold text-slate-500 hover:underline"
                                        >
                                            Limpiar
                                        </button>
                                    </div>
                                @endif
                            @else
                                <p class="text-blue-600">
                                    Todos los estudiantes del grupo ({{ $estudiantesGrupoBorradorTotal }})
                                </p>
                            @endif
                        </div>

                        @error('borradorEstudianteIds')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror

                        <div class="mt-2.5 max-h-[380px] flex-1 space-y-2 overflow-y-auto pr-1">
                            @if ($estudiantesGrupoBorradorTotal === 0)
                                <div class="rounded-xl border border-dashed border-slate-200 p-4 text-center text-xs text-slate-500">
                                    Este grupo no tiene estudiantes inscritos aún.
                                </div>
                            @elseif ($estudiantesGrupoBorrador->isEmpty())
                                <div class="rounded-xl border border-dashed border-slate-200 p-4 text-center text-xs text-slate-500">
                                    No se encontraron estudiantes con ese criterio.
                                </div>
                            @else
                                @php
                                    $paletaAvataresBorrador = [
                                        'bg-blue-600',
                                        'bg-purple-600',
                                        'bg-emerald-500',
                                        'bg-amber-500',
                                        'bg-indigo-600',
                                        'bg-pink-600',
                                    ];
                                @endphp

                                @foreach ($estudiantesGrupoBorrador as $estBorrador)
                                    @php
                                        $nombreEst = trim((string) ($estBorrador->user?->name ?? 'Estudiante'));
                                        $partesNombre = preg_split('/\s+/u', $nombreEst, -1, PREG_SPLIT_NO_EMPTY) ?: ['E'];
                                        $inicialesEst = count($partesNombre) >= 2
                                            ? mb_strtoupper(mb_substr($partesNombre[0], 0, 1, 'UTF-8').mb_substr($partesNombre[1], 0, 1, 'UTF-8'), 'UTF-8')
                                            : mb_strtoupper(mb_substr($partesNombre[0], 0, 2, 'UTF-8'), 'UTF-8');
                                        $colorAvatar = $paletaAvataresBorrador[$estBorrador->id % count($paletaAvataresBorrador)];
                                    @endphp

                                    @if ($borradorEsIndividual)
                                        <label
                                            wire:key="est-borrador-{{ $estBorrador->id }}"
                                            class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-100 bg-slate-50/50 px-3 py-2.5 transition hover:border-blue-200 hover:bg-blue-50/30"
                                        >
                                            <div class="flex min-w-0 items-center gap-3">
                                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white {{ $colorAvatar }}">
                                                    {{ $inicialesEst }}
                                                </div>
                                                <div class="min-w-0">
                                                    <p class="truncate text-sm font-bold text-slate-900">{{ $nombreEst }}</p>
                                                    <p class="truncate text-xs text-slate-500">{{ $estBorrador->user?->email ?? '' }}</p>
                                                </div>
                                            </div>

                                            <input
                                                type="checkbox"
                                                wire:model="borradorEstudianteIds"
                                                value="{{ $estBorrador->id }}"
                                                class="h-4 w-4 shrink-0 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                            >
                                        </label>
                                    @else
                                        <div
                                            wire:key="est-borrador-{{ $estBorrador->id }}"
                                            class="flex items-center justify-between gap-3 rounded-xl border border-slate-100 bg-slate-50/50 px-3 py-2.5"
                                        >
                                            <div class="flex min-w-0 items-center gap-3">
                                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white {{ $colorAvatar }}">
                                                    {{ $inicialesEst }}
                                                </div>
                                                <div class="min-w-0">
                                                    <p class="truncate text-sm font-bold text-slate-900">{{ $nombreEst }}</p>
                                                    <p class="truncate text-xs text-slate-500">{{ $estBorrador->user?->email ?? '' }}</p>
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
                <p class="text-xs text-slate-500">
                    @if ($borradorEsIndividual)
                        La actividad estará disponible solo para los estudiantes seleccionados.
                    @else
                        La actividad estará disponible para todos los estudiantes del grupo.
                    @endif
                </p>

                <div class="flex flex-wrap items-center gap-2.5">
                    <button
                        type="button"
                        wire:click="cancelarPublicacionBorradorIa"
                        class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        wire:click="guardarCambiosBorradorIa"
                        @disabled($periodoSoloLectura)
                        wire:loading.attr="disabled"
                        wire:target="guardarCambiosBorradorIa,confirmarPublicacionBorradorIa,borradorImagenNueva"
                        class="rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-2 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="guardarCambiosBorradorIa">Guardar borrador y actualizar PDF</span>
                        <span wire:loading wire:target="guardarCambiosBorradorIa">Guardando...</span>
                    </button>

                    <button
                        type="button"
                        wire:click="confirmarPublicacionBorradorIa"
                        @disabled($periodoSoloLectura)
                        wire:loading.attr="disabled"
                        wire:target="guardarCambiosBorradorIa,confirmarPublicacionBorradorIa,borradorImagenNueva"
                        class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="confirmarPublicacionBorradorIa">Publicar actividad</span>
                        <span wire:loading wire:target="confirmarPublicacionBorradorIa">Publicando...</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
@endif

{{-- PANEL FLOTANTE PARA EDITAR ACTIVIDAD PUBLICADA (PDF Y FECHA EN SOLO LECTURA) --}}
@if ($mostrarModalEditarActividad && $actividadEditandoId)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]">
        <div
            class="flex max-h-[92vh] w-full max-w-5xl flex-col rounded-2xl bg-white shadow-2xl"
            role="dialog"
            aria-modal="true"
            aria-labelledby="titulo-modal-editar-actividad"
        >
            <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
                <div>
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-700">
                        Actividad publicada · Modo solo lectura para PDF
                    </span>
                    <h2 id="titulo-modal-editar-actividad" class="mt-1.5 text-lg font-bold text-slate-900">
                        Editar actividad publicada
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Solo puedes cambiar la materia, tipo de actividad, porcentaje, título y descripción. El documento PDF y la fecha límite están en modo solo lectura.
                    </p>
                </div>

                <button
                    type="button"
                    wire:click="cerrarModalEditarActividad"
                    aria-label="Cerrar panel"
                    class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                >
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form wire:submit="actualizarActividad" class="flex min-h-0 flex-1 flex-col">
                <div class="flex-1 overflow-y-auto px-6 py-5">
                    <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs font-medium text-amber-800">
                        Actividad publicada · El documento PDF y la fecha límite están en modo solo lectura y no pueden modificarse.
                    </div>

                    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                        {{-- Columna izquierda: campos permitidos + PDF solo lectura --}}
                        <div class="space-y-4 rounded-2xl border border-slate-200 bg-slate-50/40 p-5 lg:col-span-7">
                            {{-- Materia / grupo --}}
                            <div>
                                <label for="modal-editar-grupo" class="block text-xs font-semibold text-slate-700">
                                    Materia / grupo
                                    <select
                                        id="modal-editar-grupo"
                                        wire:model.live="grupoSeleccionadoId"
                                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >
                                        <option value="">Seleccionar materia...</option>
                                        @foreach ($grupos as $grupo)
                                            <option value="{{ $grupo->id }}">
                                                {{ $grupo->materia->nombre }} · {{ $grupo->etiquetaCiclo() }}
                                            </option>
                                        @endforeach
                                    </select>
                                </label>
                                @error('grupoSeleccionadoId')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Tipo + Porcentaje --}}
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="modal-editar-tipo" class="block text-xs font-semibold text-slate-700">
                                        Tipo de actividad
                                        <select
                                            id="modal-editar-tipo"
                                            wire:model.live="tipo"
                                            class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                        >
                                            <option value="">Seleccionar tipo...</option>
                                            <option value="taller">Taller</option>
                                            <option value="proyecto">Proyecto</option>
                                            <option value="actividad">Actividad</option>
                                            <option value="otro">Otro</option>
                                        </select>
                                    </label>
                                    @error('tipo')
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div>
                                    <div class="flex items-center justify-between gap-2">
                                        <label for="modal-editar-porcentaje" class="block text-xs font-semibold text-slate-700">
                                            Porcentaje (%)
                                        </label>
                                        <span class="rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">
                                            Disponible: {{ number_format((float) $disponibleTaller, 0) }} %
                                        </span>
                                    </div>
                                    @php
                                        $maxEditarPct = max(0, (int) floor($disponibleTaller));
                                    @endphp
                                    <select
                                        id="modal-editar-porcentaje"
                                        wire:key="modal-porcentaje-{{ $actividadEditandoId }}-{{ $grupoSeleccionadoId }}-{{ $maxEditarPct }}"
                                        wire:model="porcentajeTaller"
                                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >
                                        @for ($p = 0; $p <= $maxEditarPct; $p++)
                                            <option value="{{ $p }}">{{ $p }} %</option>
                                        @endfor
                                    </select>
                                    @error('porcentaje')
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                            @if ($tipo === 'otro')
                                <div>
                                    <label for="modal-editar-tipo-personalizado" class="block text-xs font-semibold text-slate-700">
                                        Especificar tipo de actividad
                                        <input
                                            id="modal-editar-tipo-personalizado"
                                            type="text"
                                            maxlength="30"
                                            wire:model="tipoPersonalizado"
                                            placeholder="Ej. Laboratorio, Exposición..."
                                            class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                        >
                                    </label>
                                    @error('tipoPersonalizado')
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endif

                            {{-- Título --}}
                            <div>
                                <label for="modal-editar-titulo" class="block text-xs font-semibold text-slate-700">
                                    Título
                                    <input
                                        id="modal-editar-titulo"
                                        type="text"
                                        maxlength="255"
                                        wire:model="titulo"
                                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >
                                </label>
                                @error('titulo')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Descripción --}}
                            <div>
                                <label for="modal-editar-descripcion" class="block text-xs font-semibold text-slate-700">
                                    Descripción
                                    <textarea
                                        id="modal-editar-descripcion"
                                        rows="4"
                                        wire:model="descripcion"
                                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    ></textarea>
                                </label>
                                @error('descripcion')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Fecha y hora límite (solo lectura) --}}
                            <div class="grid grid-cols-1 gap-3 border-t border-slate-200 pt-3 sm:grid-cols-2">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-500">
                                        Fecha límite (solo lectura)
                                        <input
                                            type="date"
                                            value="{{ $actividadEditandoFechaOriginal }}"
                                            disabled
                                            class="mt-1.5 w-full cursor-not-allowed rounded-xl border border-slate-200 bg-slate-100 px-3 py-2 text-sm text-slate-500"
                                        >
                                    </label>
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-slate-500">
                                        Hora límite (solo lectura)
                                        <input
                                            type="time"
                                            value="{{ $actividadEditandoHoraOriginal }}"
                                            disabled
                                            class="mt-1.5 w-full cursor-not-allowed rounded-xl border border-slate-200 bg-slate-100 px-3 py-2 text-sm text-slate-500"
                                        >
                                    </label>
                                </div>
                            </div>

                            {{-- Documento PDF adjunto (solo lectura) --}}
                            <div class="rounded-xl border border-slate-200 bg-white p-3.5">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <p class="text-xs font-bold text-slate-700">Documento PDF / Archivo adjunto (solo lectura)</p>
                                        <p class="mt-0.5 text-[11px] text-slate-500">
                                            No es posible editar ni reemplazar el PDF de una actividad publicada.
                                        </p>
                                    </div>

                                    @if ($actividadEditandoArchivo)
                                        <div class="flex items-center gap-2">
                                            <a
                                                href="{{ asset('storage/' . $actividadEditandoArchivo) }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inline-flex items-center rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100"
                                            >
                                                Ver PDF
                                            </a>
                                            <a
                                                href="{{ asset('storage/' . $actividadEditandoArchivo) }}"
                                                download
                                                class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                            >
                                                Descargar PDF
                                            </a>
                                        </div>
                                    @else
                                        <span class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-500">
                                            Sin archivo adjunto
                                        </span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        {{-- Columna derecha: Destinatarios (solo lectura) --}}
                        <div class="flex flex-col rounded-2xl border border-slate-200 bg-white p-5 lg:col-span-5">
                            <div class="flex items-start gap-2.5">
                                <svg class="mt-0.5 h-5 w-5 shrink-0 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <div>
                                    <h4 class="text-base font-bold text-slate-900">Destinatarios</h4>
                                    <p class="text-xs text-slate-500">Solo lectura en actividades publicadas</p>
                                </div>
                            </div>

                            @if ($actividadEditandoEsIndividual)
                                <p class="mt-4 text-xs font-semibold text-blue-600">
                                    Actividad individual ({{ count($actividadEditandoEstudiantes) }} {{ count($actividadEditandoEstudiantes) === 1 ? 'estudiante' : 'estudiantes' }})
                                </p>

                                <div class="mt-3 max-h-[360px] flex-1 space-y-2 overflow-y-auto pr-1">
                                    @forelse ($actividadEditandoEstudiantes as $estAsignado)
                                        <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-100 bg-slate-50/70 px-3 py-2.5">
                                            <div class="min-w-0">
                                                <p class="truncate text-sm font-semibold text-slate-800">{{ $estAsignado['nombre'] }}</p>
                                                <p class="truncate text-xs text-slate-500">{{ $estAsignado['email'] }}</p>
                                            </div>
                                            <span class="rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-semibold text-blue-700">
                                                Asignado
                                            </span>
                                        </div>
                                    @empty
                                        <div class="rounded-xl border border-dashed border-slate-200 p-4 text-center text-xs text-slate-500">
                                            Sin estudiantes asignados.
                                        </div>
                                    @endforelse
                                </div>
                            @else
                                <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-600">
                                    <p class="font-semibold text-slate-800">Todos los estudiantes del grupo</p>
                                    <p class="mt-1">
                                        Esta actividad fue publicada para todo el grupo seleccionado.
                                    </p>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2.5 rounded-b-2xl border-t border-slate-100 bg-white px-6 py-4">
                    <button
                        type="button"
                        wire:click="cerrarModalEditarActividad"
                        class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancelar
                    </button>

                    <button
                        type="submit"
                        @disabled($periodoSoloLectura)
                        wire:loading.attr="disabled"
                        wire:target="actualizarActividad"
                        class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="actualizarActividad">Guardar cambios</span>
                        <span wire:loading wire:target="actualizarActividad">Guardando...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

{{-- MODAL REUTILIZAR ACTIVIDAD EN OTRO CICLO --}}
@if ($mostrarModalReutilizar && $reutilizarActividadId)
    @php
        $periodoDestSelAct = collect($destinosReutilizacion)->firstWhere('id', (int) $reutilizarPeriodoDestinoId);
        $gruposDestAct = is_array($periodoDestSelAct['grupos'] ?? null) ? $periodoDestSelAct['grupos'] : [];
    @endphp
    <div
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        wire:click.self="cerrarModalReutilizar"
        role="dialog"
        aria-modal="true"
    >
        <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl" wire:click.stop>
            <h3 class="text-base font-bold text-slate-900">Reutilizar actividad</h3>
            <p class="mt-1 text-xs text-slate-500">
                Trae <strong>{{ $reutilizarActividadTitulo }}</strong> al ciclo activo seleccionado sin duplicar el archivo físico.
            </p>

            @error('reutilizar')
                <div class="mt-3 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700">
                    {{ $message }}
                </div>
            @enderror

            <div class="mt-4 space-y-3">
                <div>
                    <label for="reut-act-periodo" class="mb-1 block text-xs font-semibold text-slate-700">Ciclo destino</label>
                    <select
                        id="reut-act-periodo"
                        wire:model.live="reutilizarPeriodoDestinoId"
                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100"
                    >
                        @foreach ($destinosReutilizacion as $destOpt)
                            <option value="{{ $destOpt['id'] }}">{{ $destOpt['etiqueta'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="reut-act-grupo" class="mb-1 block text-xs font-semibold text-slate-700">Asignatura destino</label>
                    <select
                        id="reut-act-grupo"
                        wire:model="reutilizarGrupoDestinoId"
                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100"
                    >
                        <option value="">Selecciona una asignatura...</option>
                        @foreach ($gruposDestAct as $gOpt)
                            <option value="{{ $gOpt['id'] }}">{{ $gOpt['nombre'] }} · {{ $gOpt['ciclo'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="reut-act-fecha" class="mb-1 block text-xs font-semibold text-slate-700">Nueva fecha límite</label>
                        <input
                            id="reut-act-fecha"
                            type="date"
                            wire:model="reutilizarFechaLimite"
                            class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-800 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100"
                        >
                    </div>
                    <div>
                        <label for="reut-act-hora" class="mb-1 block text-xs font-semibold text-slate-700">Hora límite</label>
                        <input
                            id="reut-act-hora"
                            type="time"
                            wire:model="reutilizarHoraLimite"
                            class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-800 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100"
                        >
                    </div>
                </div>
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
                    @disabled($gruposDestAct === [])
                    class="rounded-xl bg-sky-600 px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-sky-700 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    Reutilizar aquí
                </button>
            </div>
        </div>
    </div>
@endif

</div>
