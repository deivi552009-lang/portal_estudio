<div class="min-h-screen bg-slate-50">
    <div class="mx-auto max-w-7xl px-6 py-6">
        {{-- ENCABEZADO --}}
        <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-blue-600">
                    Sistema · Ponderaciones
                </p>

                <h1 class="mt-1 text-2xl font-bold text-slate-800">
                    Configuración de ponderaciones
                </h1>

                <p class="mt-1 text-sm text-slate-500">
                    Define con anticipación los parciales, quizzes, talleres, proyectos y actividades de cada grupo sobre un saldo de 100 %.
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

        @if (session('mensaje'))
            <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
                {{ session('mensaje') }}
            </div>
        @endif

        @error('alcance')
            <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                {{ $message }}
            </div>
        @enderror

        @error('porcentaje')
            <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                {{ $message }}
            </div>
        @enderror

        @error('porcentaje_edicion')
            <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                {{ $message }}
            </div>
        @enderror

        @error('eliminarEvaluacion')
            <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                {{ $message }}
            </div>
        @enderror

        @if ($grupos->isEmpty())
            <div class="rounded-2xl border border-slate-200 bg-white p-10 text-center shadow-sm">
                <p class="text-base font-semibold text-slate-700">
                    {{ $tienePeriodosConfigurados ? 'No hay grupos registrados en este período' : 'Aún no tienes grupos registrados' }}
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    Crea primero un grupo en el apartado Grupos para configurar sus ponderaciones.
                </p>
                <a
                    href="{{ route('docente.grupos') }}"
                    class="mt-4 inline-flex items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-700"
                >
                    Ir a Grupos
                </a>
            </div>
        @else
            <div class="grid gap-6 lg:grid-cols-3">
                {{-- PANEL IZQUIERDO: ALCANCE + FORMULARIO MÚLTIPLE --}}
                <div class="lg:col-span-2 space-y-6">
                    {{-- SELECTOR DE GRUPO Y SALDO --}}
                    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                        <div class="grid gap-5 md:grid-cols-2 md:items-end">
                            <div>
                                <label for="alcance-ponderaciones" class="mb-2 block text-sm font-medium text-slate-700">
                                    Grupo / alcance
                                </label>

                                <select
                                    id="alcance-ponderaciones"
                                    wire:model.live="alcance"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                >
                                    <option value="todos">Todos los grupos</option>

                                    @foreach ($grupos as $grupo)
                                        <option value="{{ $grupo->id }}">
                                            {{ $grupo->materia->nombre }} — Semestre {{ $grupo->semestre }} — {{ $grupo->anio }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                                <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    <span>
                                        {{ $alcance === 'todos' ? 'Saldo común mínimo disponible' : 'Saldo del grupo' }}
                                    </span>
                                    <span class="text-slate-700">
                                        {{ number_format($asignadoBase, 0) }} % asignado
                                    </span>
                                </div>

                                <div class="mt-2 flex items-baseline justify-between">
                                    <p class="text-lg font-bold {{ $disponibleTrasFilas === 0.0 ? 'text-slate-700' : 'text-emerald-700' }}">
                                        {{ number_format($disponibleTrasFilas, 0) }} % disponible
                                    </p>
                                    @if ($sumaFilas > 0)
                                        <span class="text-xs font-medium text-blue-600">
                                            +{{ number_format($sumaFilas, 0) }} % en esta sesión
                                        </span>
                                    @endif
                                </div>

                                @php
                                    $ocupadoTotal = min(100, max(0, $asignadoBase + $sumaFilas));
                                @endphp
                                <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-200">
                                    <div
                                        class="h-full rounded-full {{ $ocupadoTotal >= 100 ? 'bg-emerald-600' : 'bg-blue-600' }} transition-all"
                                        style="width: {{ $ocupadoTotal }}%"
                                    ></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- FORMULARIO DINÁMICO DE CREACIÓN --}}
                    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-4">
                            <div>
                                <h2 class="text-lg font-bold text-slate-800">
                                    Planificar evaluaciones
                                </h2>
                                <p class="mt-1 text-xs text-slate-500">
                                    Puedes guardar configuraciones incompletas (&lt; 100 %) y completarlas después.
                                </p>
                            </div>
                        </div>

                        <form wire:submit="guardarConfiguracion" class="mt-5 space-y-4">
                            <div class="space-y-3">
                                @foreach ($filas as $indice => $fila)
                                    @php
                                        $maxFila = $maximosPorFila[$indice] ?? 0;
                                    @endphp
                                    <div
                                        wire:key="fila-ponderacion-{{ $indice }}"
                                        class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-4 md:grid-cols-12 md:items-start"
                                    >
                                        <div class="md:col-span-3">
                                            <label class="mb-1 block text-xs font-semibold text-slate-600">
                                                Categoría
                                            </label>
                                            <select
                                                wire:model="filas.{{ $indice }}.tipo"
                                                @disabled($periodoSoloLectura)
                                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500"
                                            >
                                                <option value="parcial">Parcial</option>
                                                <option value="quiz">Quiz</option>
                                                <option value="taller">Taller</option>
                                                <option value="proyecto">Proyecto</option>
                                                <option value="actividad">Actividad</option>
                                                <option value="otro">Otro</option>
                                            </select>
                                            @error("items.{$indice}.tipo")
                                                <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div class="md:col-span-5">
                                            <label class="mb-1 block text-xs font-semibold text-slate-600">
                                                Nombre
                                            </label>
                                            <input
                                                type="text"
                                                wire:model="filas.{{ $indice }}.nombre"
                                                @disabled($periodoSoloLectura)
                                                placeholder="Ej. Parcial 1, Quiz 1, Taller SQL"
                                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 placeholder-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500"
                                            >
                                            @error("items.{$indice}.nombre")
                                                <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div class="md:col-span-3">
                                            <label class="mb-1 block text-xs font-semibold text-slate-600">
                                                Porcentaje
                                            </label>
                                            <select
                                                wire:model.live="filas.{{ $indice }}.porcentaje"
                                                @disabled($periodoSoloLectura)
                                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500"
                                            >
                                                @for ($p = 0; $p <= $maxFila; $p++)
                                                    <option value="{{ $p }}">{{ $p }} %</option>
                                                @endfor
                                            </select>
                                            @error("items.{$indice}.porcentaje")
                                                <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div class="flex items-end justify-end md:col-span-1 md:pt-6">
                                            @if (count($filas) > 1 && ! $periodoSoloLectura)
                                                <button
                                                    type="button"
                                                    wire:click="eliminarFila({{ $indice }})"
                                                    title="Quitar fila"
                                                    class="rounded-lg border border-red-200 bg-white px-2.5 py-2 text-xs font-semibold text-red-600 transition hover:bg-red-50"
                                                >
                                                    ✕
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                                <button
                                    type="button"
                                    wire:click="agregarFila"
                                    @disabled($periodoSoloLectura)
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700 transition hover:bg-blue-100 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    <span>+ Añadir otro examen</span>
                                </button>

                                <button
                                    type="submit"
                                    @disabled($periodoSoloLectura)
                                    wire:loading.attr="disabled"
                                    wire:target="guardarConfiguracion"
                                    class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    <span wire:loading.remove wire:target="guardarConfiguracion">
                                        Guardar configuración
                                    </span>
                                    <span wire:loading wire:target="guardarConfiguracion">
                                        Guardando...
                                    </span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- PANEL DERECHO: ACTIVIDADES CONFIGURADAS DEL GRUPO O RESUMEN DE TODOS --}}
                <div class="lg:col-span-1">
                    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                        @if ($alcance === 'todos')
                            <h2 class="text-lg font-bold text-slate-800">
                                Estado por grupo
                            </h2>
                            <p class="mt-1 text-xs text-slate-500">
                                Al guardar en «Todos los grupos», cada grupo recibe sus propias actividades independientes.
                            </p>

                            <div class="mt-4 space-y-3">
                                @foreach ($grupos as $grupo)
                                    @php
                                        $res = $resumenesPorGrupo->get($grupo->id);
                                    @endphp
                                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                        <div class="flex items-start justify-between gap-2">
                                            <div>
                                                <p class="text-sm font-semibold text-slate-800">
                                                    {{ $grupo->materia->nombre }}
                                                </p>
                                                <p class="text-xs text-slate-500">
                                                    Semestre {{ $grupo->semestre }} · {{ $grupo->anio }}
                                                </p>
                                            </div>
                                            <span class="rounded-md bg-white px-2 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-slate-200">
                                                {{ number_format((float) ($res['disponible'] ?? 100), 0) }} % disp.
                                            </span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @elseif ($grupoSeleccionado && $resumenActual)
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <h2 class="text-lg font-bold text-slate-800">
                                        Actividades del grupo
                                    </h2>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ $grupoSeleccionado->materia->nombre }} · {{ $resumenActual['evaluaciones']->count() }} registradas
                                    </p>
                                </div>
                            </div>

                            @if ($resumenActual['evaluaciones']->isEmpty())
                                <div class="mt-6 rounded-xl border border-dashed border-slate-300 px-4 py-8 text-center">
                                    <p class="text-sm font-semibold text-slate-600">
                                        Sin actividades configuradas
                                    </p>
                                    <p class="mt-1 text-xs text-slate-400">
                                        Usa el formulario para crear parciales, quizzes o talleres.
                                    </p>
                                </div>
                            @else
                                <div class="mt-4 space-y-3">
                                    @foreach ($resumenActual['evaluaciones'] as $eval)
                                        @php
                                            $actual = $eval->porcentaje !== null ? (float) $eval->porcentaje : null;
                                            $maxEval = (int) floor((float) $resumenActual['disponible'] + ($actual ?? 0));
                                            $etiquetaTipo = match ($eval->tipo) {
                                                'parcial' => 'Parcial',
                                                'quiz' => 'Quiz',
                                                'taller' => 'Taller',
                                                'proyecto' => 'Proyecto',
                                                'actividad' => 'Actividad',
                                                'otro' => 'Otro',
                                                'asistencia_final' => 'Asistencia',
                                                default => 'Personalizada',
                                            };
                                            $tienePublicada = $eval->evaluacionDigital?->estado === \App\Models\EvaluacionDigital::ESTADO_PUBLICADA;
                                        @endphp
                                        <div
                                            wire:key="config-eval-{{ $eval->id }}"
                                            class="rounded-xl border border-slate-200 p-3.5"
                                        >
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="min-w-0">
                                                    <span class="inline-flex rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                                                        {{ $etiquetaTipo }}
                                                    </span>
                                                    <p class="mt-1 truncate text-sm font-semibold text-slate-800">
                                                        {{ $eval->nombre }}
                                                    </p>
                                                    <p class="mt-0.5 text-xs text-slate-400">
                                                        @if ($eval->notas_count > 0)
                                                            {{ $eval->notas_count }} {{ $eval->notas_count === 1 ? 'nota registrada' : 'notas registradas' }}
                                                        @else
                                                            En espera (sin notas)
                                                        @endif
                                                    </p>
                                                </div>

                                                @if (! $tienePublicada)
                                                    @if (! $periodoSoloLectura)
                                                        <button
                                                            type="button"
                                                            wire:click="solicitarEliminarEvaluacion({{ $eval->id }})"
                                                            title="Eliminar {{ $eval->nombre }}"
                                                            class="rounded-lg px-2 py-1 text-xs font-semibold text-red-600 transition hover:bg-red-50"
                                                        >
                                                            Eliminar
                                                        </button>
                                                    @endif
                                                @else
                                                    <span class="rounded-md bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700">
                                                        Digital publicada
                                                    </span>
                                                @endif
                                            </div>

                                            <div class="mt-3 flex items-center justify-between gap-3">
                                                <label class="text-xs font-medium text-slate-600">
                                                    Porcentaje
                                                </label>
                                                <select
                                                    wire:key="cfg-pct-select-{{ $eval->id }}-{{ $actual ?? 'null' }}-{{ $maxEval }}"
                                                    wire:change="actualizarPorcentaje({{ $eval->id }}, $event.target.value)"
                                                    @disabled($periodoSoloLectura)
                                                    class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 focus:border-blue-500 focus:outline-none disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500"
                                                >
                                                    @if ($eval->tipo === 'personalizada' || $actual === null)
                                                        <option value="" @selected($actual === null)>Sin %</option>
                                                    @endif
                                                    @for ($p = 0; $p <= $maxEval; $p++)
                                                        <option value="{{ $p }}" @selected($actual !== null && fmod($actual, 1.0) === 0.0 && (int) $actual === $p)>
                                                            {{ $p }} %
                                                        </option>
                                                    @endfor
                                                    @if ($actual !== null && fmod($actual, 1.0) !== 0.0)
                                                        <option value="{{ $actual }}" selected>{{ $actual }} %</option>
                                                    @endif
                                                </select>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>

    {{-- MODAL DE ADVERTENCIA AL ELIMINAR EVALUACIÓN --}}
    @if ($evaluacionEliminarModal !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
                <h3 class="text-lg font-bold text-slate-800">
                    Eliminar evaluación
                </h3>

                <p class="mt-2 text-sm text-slate-600">
                    Vas a eliminar <strong>{{ $evaluacionEliminarModal['nombre'] }}</strong>
                    @if ($evaluacionEliminarModal['porcentaje'] !== null)
                        ({{ number_format((float) $evaluacionEliminarModal['porcentaje'], 0) }} %)
                    @endif
                    .
                </p>

                @if ($evaluacionEliminarModal['notas_count'] > 0)
                    <div class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                        <strong>Advertencia:</strong> esta actividad tiene {{ $evaluacionEliminarModal['notas_count'] }} {{ $evaluacionEliminarModal['notas_count'] === 1 ? 'calificación registrada' : 'calificaciones registradas' }}.
                        Si confirmas, se eliminarán sus notas, se recalculará la definitiva de los estudiantes y su porcentaje volverá al saldo disponible.
                    </div>
                @else
                    <p class="mt-2 text-xs text-slate-500">
                        Su porcentaje volverá a quedar disponible en el saldo del grupo.
                    </p>
                @endif

                <div class="mt-5 flex justify-end gap-2">
                    <button
                        type="button"
                        wire:click="cancelarEliminarEvaluacion"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        wire:click="confirmarEliminarEvaluacion"
                        @disabled($periodoSoloLectura)
                        class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Confirmar eliminación
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
