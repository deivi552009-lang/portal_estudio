<div class="min-h-screen bg-slate-50">

    @if ($publicacionId === null)

    <div class="mx-auto max-w-7xl px-6 py-6">

        {{-- ENCABEZADO --}}
        <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-blue-600">
                    Gestión académica
                </p>

                <h1 class="mt-1 text-2xl font-bold text-slate-800">
                    Quiz / Parciales
                </h1>

                <p class="mt-1 text-sm text-slate-500">
                    Crea evaluaciones digitales y publícalas para tus grupos.
                </p>
            </div>

            <a
                href="{{ route('docente.quizzes.revision') }}"
                class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
            >
                Revisión de calificaciones
            </a>
        </div>

        <x-toast-flash :mensaje="session('mensaje')" />

        <div class="mb-5 space-y-3">
            @include('components.docente.partials.filtro-periodo')
            @include('components.docente.partials.banner-solo-lectura', ['detalle' => 'Este ciclo está cerrado. Puedes consultar borradores, evaluaciones publicadas y descargar PDFs, pero no crear, editar, eliminar ni publicar evaluaciones.'])
        </div>

        @error('periodo')
            <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800">
                {{ $message }}
            </div>
        @enderror

        @error('borrador')
            <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                {{ $message }}
            </div>
        @enderror

        @error('preguntas')
            <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                {{ $message }}
            </div>
        @enderror

        @error('grupoSeleccionadoId')
            <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                {{ $message }}
            </div>
        @enderror

        @error('evaluacion')
            <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                {{ $message }}
            </div>
        @enderror

        @error('archivo')
            <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                {{ $message }}
            </div>
        @enderror

        {{-- ESTRUCTURA DE DOS COLUMNAS --}}
        <div class="grid gap-6 lg:grid-cols-3">

            {{-- COLUMNA IZQUIERDA: CONFIGURACIÓN Y CONSTRUCTOR --}}
            <div class="lg:col-span-1">
                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">

                    @if (!$pasoDos)

                        <p class="text-xs font-semibold uppercase tracking-wide text-blue-600">
                            Paso 1
                        </p>

                        <h2 class="mt-1 text-lg font-bold text-slate-800">
                            {{ $borradorId ? 'Editar evaluación' : 'Nueva evaluación' }}
                        </h2>

                        <p class="mt-1 text-sm text-slate-500">
                            Configura la materia, el tipo de evaluación y el horario antes de
                            construir las preguntas.
                        </p>

                        <form wire:submit="generarConfiguracion" class="mt-6 space-y-5">
                            <fieldset @disabled($periodoSoloLectura) class="space-y-5">

                            {{-- GRUPO / MATERIA --}}
                            <div>
                                <p class="mb-2 block text-sm font-medium text-slate-700">
                                    Materia / grupo
                                </p>

                                @if ($borradorId)
                                    <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5">
                                        <p class="text-sm font-semibold text-slate-700">
                                            {{ $grupoSeleccionado?->materia?->nombre ?? '—' }}
                                        </p>
                                        <p class="mt-0.5 text-xs text-slate-500">
                                            {{ $grupoSeleccionado?->etiquetaCiclo() ?? '—' }}
                                        </p>
                                    </div>

                                    <p class="mt-1 text-xs text-slate-500">
                                        El grupo no se puede cambiar una vez creado el borrador.
                                    </p>
                                @else
                                    <select
                                        id="grupo-quiz"
                                        wire:model.live="grupoSeleccionadoId"
                                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >
                                        <option value="">Seleccionar materia...</option>

                                        @foreach ($grupos as $grupo)
                                            <option value="{{ $grupo->id }}">
                                                {{ $grupo->materia->nombre }}
                                                — {{ $grupo->etiquetaCiclo() }}
                                            </option>
                                        @endforeach
                                    </select>
                                @endif

                                @error('grupoSeleccionadoId')
                                    <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- TIPO --}}
                            <div>
                                <label for="tipo-quiz" class="mb-2 block text-sm font-medium text-slate-700">
                                    Tipo de evaluación
                                </label>

                                <select
                                    id="tipo-quiz"
                                    wire:model.live="tipo"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                >
                                    <option value="quiz">Quiz</option>
                                    <option value="parcial">Parcial</option>
                                </select>

                                @error('tipo')
                                    <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- EVALUACIONES PLANIFICADAS EN NOTAS PARA EL TIPO SELECCIONADO --}}
                            @if ($grupoSeleccionadoId && $evaluacionesConfiguradas->isNotEmpty())
                                <div>
                                    <label for="evaluacion-configurada-quiz" class="mb-2 block text-sm font-medium text-slate-700">
                                        {{ $tipo === \App\Models\EvaluacionDigital::TIPO_PARCIAL ? 'Parciales planificados (en Notas)' : 'Quizzes planificados (en Notas)' }}
                                    </label>

                                    <select
                                        id="evaluacion-configurada-quiz"
                                        wire:key="eval-cfg-{{ $grupoSeleccionadoId }}-{{ $tipo }}"
                                        wire:model.live="evaluacionSeleccionadaId"
                                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >
                                        <option value="">
                                            {{ $tipo === \App\Models\EvaluacionDigital::TIPO_PARCIAL ? 'Crear nuevo parcial' : 'Crear nuevo quiz' }}
                                        </option>

                                        @foreach ($evaluacionesConfiguradas as $evalCfg)
                                            <option value="{{ $evalCfg->id }}">
                                                {{ $evalCfg->nombre }} — {{ number_format((float) ($evalCfg->porcentaje ?? 0), 0) }} %
                                            </option>
                                        @endforeach
                                    </select>

                                    @error('evaluacionSeleccionadaId')
                                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endif

                            {{-- PORCENTAJE --}}
                            <div>
                                <div class="mb-2 flex items-center justify-between gap-2">
                                    <label for="porcentaje-quiz" class="block text-sm font-medium text-slate-700">
                                        Porcentaje
                                    </label>
                                    @if ($grupoSeleccionadoId)
                                        <span class="rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">
                                            Disponible: {{ number_format((float) $disponiblePorcentaje, 0) }} %
                                        </span>
                                    @endif
                                </div>

                                @php
                                    $maxQuizPct = $grupoSeleccionadoId ? max(0, (int) floor($disponiblePorcentaje)) : 100;
                                @endphp
                                <select
                                    id="porcentaje-quiz"
                                    wire:key="porcentaje-quiz-{{ $grupoSeleccionadoId }}-{{ $tipo }}-{{ $evaluacionSeleccionadaId ?? 'new' }}-{{ $maxQuizPct }}"
                                    wire:model="porcentaje"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                >
                                    @for ($p = 0; $p <= $maxQuizPct; $p++)
                                        <option value="{{ $p }}">{{ $p }} %</option>
                                    @endfor
                                </select>

                                @error('porcentaje')
                                    <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- TÍTULO --}}
                            <div>
                                <label for="titulo-quiz" class="mb-2 block text-sm font-medium text-slate-700">
                                    Título
                                </label>

                                <input
                                    id="titulo-quiz"
                                    type="text"
                                    wire:model="titulo"
                                    placeholder="Ej. Parcial de bases de datos"
                                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 placeholder-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                >

                                @error('titulo')
                                    <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- FECHA Y HORAS --}}
                            <div>
                                <label for="fecha-quiz" class="mb-2 block text-sm font-medium text-slate-700">
                                    Fecha
                                </label>

                                <input
                                    id="fecha-quiz"
                                    type="date"
                                    wire:model="fecha"
                                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                >

                                @error('fecha')
                                    <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label for="hora-inicio-quiz" class="mb-2 block text-sm font-medium text-slate-700">
                                        Hora de inicio
                                    </label>

                                    <input
                                        id="hora-inicio-quiz"
                                        type="time"
                                        wire:model="horaInicio"
                                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >

                                    @error('horaInicio')
                                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div>
                                    <label for="hora-fin-quiz" class="mb-2 block text-sm font-medium text-slate-700">
                                        Hora de finalización
                                    </label>

                                    <input
                                        id="hora-fin-quiz"
                                        type="time"
                                        wire:model="horaFin"
                                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >

                                    @error('horaFin')
                                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                            {{-- MODALIDAD --}}
                            <div>
                                <label for="modalidad-quiz" class="mb-2 block text-sm font-medium text-slate-700">
                                    Modalidad
                                </label>

                                <select
                                    id="modalidad-quiz"
                                    wire:model="modalidad"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                >
                                    <option value="preguntas">Preguntas</option>
                                    <option value="archivo" disabled>Archivo (próximamente)</option>
                                    <option value="mixta" disabled>Mixta (próximamente)</option>
                                </select>

                                <p class="mt-1 text-xs text-slate-400">
                                    Por ahora solo está disponible la modalidad Preguntas.
                                </p>

                                @error('modalidad')
                                    <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            <button
                                type="submit"
                                wire:loading.attr="disabled"
                                wire:target="generarConfiguracion"
                                class="w-full rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:opacity-50"
                            >
                                <span wire:loading.remove wire:target="generarConfiguracion">
                                    Generar
                                </span>
                                <span wire:loading wire:target="generarConfiguracion">
                                    Validando...
                                </span>
                            </button>

                            @if ($configuracionAnterior !== null)
                                <button
                                    type="button"
                                    wire:click="cancelarVolverAConfiguracion"
                                    class="mt-2 w-full rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50"
                                >
                                    Cancelar
                                </button>
                            @endif

                            </fieldset>
                        </form>

                    @else

                        <p class="text-xs font-semibold uppercase tracking-wide text-emerald-600">
                            Paso 2
                        </p>

                        <h2 class="mt-1 text-lg font-bold text-slate-800">
                            Configuración completada
                        </h2>

                        <p class="mt-1 text-sm text-slate-500">
                            La información general está lista. Agrega las preguntas de la
                            evaluación.
                        </p>

                        @if ($borradorId)
                            <div class="mt-4 rounded-xl border border-blue-100 bg-blue-50 px-4 py-3">
                                <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">
                                    Borrador activo #{{ $borradorId }}
                                </p>
                                <p class="mt-1 text-sm font-semibold text-slate-800">
                                    {{ $titulo }}
                                </p>
                                <p class="mt-0.5 text-xs text-slate-600">
                                    {{ $grupoSeleccionado?->materia?->nombre ?? '—' }}
                                    · {{ $grupoSeleccionado?->etiquetaCiclo() ?? '—' }}
                                    · Último guardado: {{ $ultimoGuardado ?? '—' }}
                                </p>
                                <div class="mt-2.5 flex flex-wrap items-center gap-2">
                                    <a
                                        href="{{ route('docente.quizzes.pdf.ver', $borradorId) }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center rounded-lg border border-indigo-200 bg-white px-2.5 py-1 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-50"
                                    >
                                        Ver PDF
                                    </a>
                                    <a
                                        href="{{ route('docente.quizzes.pdf.descargar', $borradorId) }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                    >
                                        Descargar PDF
                                    </a>
                                </div>
                            </div>
                        @endif

                        <div class="mt-3 text-xs">
                            <span
                                wire:loading
                                wire:target="confirmarAgregarPregunta,confirmarEliminarPregunta,guardarYContinuarCambio"
                                class="inline-flex items-center rounded-md bg-blue-50 px-2 py-1 font-semibold text-blue-700"
                            >
                                Guardando...
                            </span>

                            <span
                                wire:loading.remove
                                wire:target="confirmarAgregarPregunta,confirmarEliminarPregunta,guardarYContinuarCambio"
                            >
                                @if ($cambiosSinGuardar)
                                    <span class="inline-flex items-center rounded-md bg-amber-50 px-2 py-1 font-semibold text-amber-700">
                                        Tienes cambios sin guardar
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-md bg-emerald-50 px-2 py-1 font-semibold text-emerald-700">
                                        Todos los cambios guardados
                                    </span>
                                @endif
                            </span>
                        </div>

                        <div class="mt-5 space-y-2 rounded-xl bg-slate-50 p-4 text-sm">
                            <div class="flex justify-between gap-3">
                                <span class="text-slate-500">Materia</span>
                                <span class="text-right font-semibold text-slate-700">
                                    {{ $grupoSeleccionado?->materia?->nombre ?? '—' }}
                                </span>
                            </div>
                            <div class="flex justify-between gap-3">
                                <span class="text-slate-500">Grupo</span>
                                <span class="text-right font-semibold text-slate-700">
                                    {{ $grupoSeleccionado?->etiquetaCiclo() ?? '—' }}
                                </span>
                            </div>
                            <div class="flex justify-between gap-3">
                                <span class="text-slate-500">Tipo</span>
                                <span class="text-right font-semibold text-slate-700">
                                    {{ $tipo === 'parcial' ? ($parcial ? 'Parcial ' . $parcial : 'Parcial') : 'Quiz' }}
                                </span>
                            </div>
                            <div class="flex justify-between gap-3">
                                <span class="text-slate-500">Porcentaje</span>
                                <span class="text-right font-semibold text-slate-700">
                                    {{ $porcentaje !== '' ? $porcentaje . ' %' : 'Sin %' }}
                                </span>
                            </div>
                            <div class="flex justify-between gap-3">
                                <span class="text-slate-500">Fecha</span>
                                <span class="text-right font-semibold text-slate-700">
                                    {{ $fecha }}
                                </span>
                            </div>
                            <div class="flex justify-between gap-3">
                                <span class="text-slate-500">Horario</span>
                                <span class="text-right font-semibold text-slate-700">
                                    {{ $horaInicio }} – {{ $horaFin }}
                                </span>
                            </div>
                            <div class="flex justify-between gap-3">
                                <span class="text-slate-500">Modalidad</span>
                                <span class="text-right font-semibold text-slate-700">
                                    {{ ucfirst($modalidad) }}
                                </span>
                            </div>
                        </div>

                        @if (! $borradorPublicado)
                            <div class="mt-6 border-t border-slate-100 pt-5">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h3 class="text-sm font-bold text-slate-800">
                                        Agregar pregunta
                                    </h3>
                                    <p class="mt-1 text-xs text-slate-500">
                                        Construye la pregunta y marca la respuesta correcta.
                                    </p>

                                    @if ($indiceEditandoPregunta !== null)
                                        <p class="mt-1 text-xs font-semibold text-blue-600">
                                            Editando pregunta {{ $indiceEditandoPregunta + 1 }}
                                        </p>
                                    @endif
                                </div>

                                <span class="rounded-lg bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">
                                    {{ count($preguntas) }} {{ count($preguntas) === 1 ? 'pregunta' : 'preguntas' }}
                                </span>
                            </div>

                            <div class="mt-4 space-y-4">
                                <div
                                    wire:key="quiz-editor-enunciado-{{ $borradorId ?? 'nuevo' }}-{{ $editorEnunciadoVersion }}"
                                    x-data="window.crearEditorConImagenes($wire, { campoTexto: 'preguntaActual.enunciado', campoImagenes: 'imagenesEvaluacion', campoSubida: 'formImagenEvaluacionNueva' })"
                                    @quiz-editor-quitar-imagen.window="quitarTodosChipsDeClave($event.detail.clave)"
                                    class="space-y-3"
                                >
                                    {{-- Botón para agregar imágenes (arriba del enunciado) --}}
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex items-center gap-2">
                                            <button
                                                type="button"
                                                @click="abrirSelectorImagenes()"
                                                :disabled="subiendoImagen"
                                                class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 transition hover:bg-blue-100 disabled:cursor-not-allowed disabled:opacity-50"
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

                                        @if ($imagenesEvaluacion !== [])
                                            <span class="text-[11px] font-medium text-slate-500">
                                                {{ count($imagenesEvaluacion) }}/{{ \App\Services\EvaluacionesDigitalesService::MAX_IMAGENES_POR_EVALUACION }}
                                                {{ count($imagenesEvaluacion) === 1 ? 'imagen' : 'imágenes' }}
                                            </span>
                                        @endif
                                    </div>

                                    <p
                                        x-show="errorSubidaCliente !== ''"
                                        x-cloak
                                        x-text="errorSubidaCliente"
                                        class="text-xs text-red-600"
                                    ></p>

                                    @error('formImagenEvaluacionNueva')
                                        <p class="text-xs text-red-600">{{ $message }}</p>
                                    @enderror

                                    {{-- Imágenes cargadas (debajo del botón de agregar imágenes) --}}
                                    @if ($imagenesEvaluacion !== [])
                                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-2.5">
                                            <div class="mb-2 flex items-center justify-between gap-2">
                                                <p class="text-[11px] font-semibold text-slate-700">
                                                    Imágenes de la evaluación
                                                </p>
                                                <span class="text-[10px] text-slate-500">
                                                    Clic o escribe img1 en el enunciado
                                                </span>
                                            </div>

                                            <div class="grid grid-cols-3 gap-2">
                                                @foreach ($imagenesEvaluacion as $imgEval)
                                                    @php
                                                        $imgClave = (string) ($imgEval['nombre'] ?? $imgEval['clave'] ?? '');
                                                        $imgAlt = trim((string) ($imgEval['nombre_original'] ?? $imgClave));
                                                    @endphp
                                                    <div
                                                        wire:key="quiz-miniatura-{{ $imgClave }}"
                                                        class="group relative rounded-xl border border-slate-200 bg-white p-1.5 shadow-sm transition hover:border-blue-300 hover:shadow"
                                                    >
                                                        <button
                                                            type="button"
                                                            wire:click="quitarImagenEvaluacion('{{ $imgClave }}')"
                                                            @disabled($periodoSoloLectura)
                                                            @click.stop
                                                            title="Quitar {{ $imgClave }}"
                                                            aria-label="Quitar {{ $imgClave }}"
                                                            class="absolute -right-1.5 -top-1.5 z-10 inline-flex h-5 w-5 items-center justify-center rounded-full border border-slate-200 bg-white text-xs font-bold leading-none text-slate-500 shadow-sm transition hover:border-red-300 hover:bg-red-50 hover:text-red-600 disabled:cursor-not-allowed disabled:opacity-50"
                                                        >
                                                            ×
                                                        </button>

                                                        <button
                                                            type="button"
                                                            @click="insertarImagenEnCursor('{{ $imgClave }}')"
                                                            title="Insertar {{ $imgClave }} en el enunciado"
                                                            class="block w-full text-left"
                                                        >
                                                            <div class="flex h-14 w-full items-center justify-center overflow-hidden rounded-lg bg-slate-100/80">
                                                                @if (! empty($imgEval['preview_data_uri']))
                                                                    <img
                                                                        src="{{ $imgEval['preview_data_uri'] }}"
                                                                        alt="{{ $imgAlt }}"
                                                                        class="h-full w-full object-contain"
                                                                    >
                                                                @endif
                                                            </div>

                                                            <div class="mt-1 text-center">
                                                                <span class="inline-flex items-center gap-0.5 rounded-full bg-blue-50 px-1.5 py-0.5 text-[10px] font-bold text-blue-700 group-hover:bg-blue-100">
                                                                    (× {{ $imgClave }})
                                                                </span>
                                                            </div>
                                                        </button>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif

                                    {{-- Campo Enunciado con chips de imágenes --}}
                                    <div>
                                        <label for="pregunta-enunciado" class="mb-2 block text-sm font-medium text-slate-700">
                                            Enunciado
                                        </label>

                                        <div wire:ignore>
                                            <input type="hidden" wire:model="preguntaActual.enunciado">
                                            <div
                                                id="pregunta-enunciado"
                                                x-ref="editorContenido"
                                                contenteditable="true"
                                                role="textbox"
                                                aria-multiline="true"
                                                aria-label="Enunciado"
                                                data-placeholder="1. Escribe tu pregunta"
                                                @input="sincronizarConWire(); guardarSeleccion();"
                                                @keydown="manejarTecla($event)"
                                                @keyup="guardarSeleccion()"
                                                @mouseup="guardarSeleccion()"
                                                @click="manejarClickEditor($event)"
                                                @blur="guardarSeleccion(); convertirTokensSueltosEnChips();"
                                                @paste="manejarPegado($event)"
                                                class="guia-editor-contenido min-h-[84px] max-h-[220px] w-full overflow-y-auto rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                            ></div>
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <label for="pregunta-tipo" class="mb-2 block text-sm font-medium text-slate-700">
                                        Tipo de respuesta
                                    </label>

                                    <select
                                        id="pregunta-tipo"
                                        wire:key="pregunta-tipo-{{ $preguntaActual['tipo'] }}-{{ $indiceEditandoPregunta ?? 'nueva' }}"
                                        wire:change="cambiarTipoPregunta($event.target.value)"
                                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >
                                        <option value="oracion" @selected($preguntaActual['tipo'] === 'oracion')>
                                            Oración
                                        </option>
                                        <option value="multiple" @selected($preguntaActual['tipo'] === 'multiple')>
                                            Respuesta múltiple
                                        </option>
                                        <option value="verdadero_falso" @selected($preguntaActual['tipo'] === 'verdadero_falso')>
                                            Verdadero o falso
                                        </option>
                                    </select>
                                </div>

                                @if ($preguntaActual['tipo'] === 'multiple')
                                    <div>
                                        <label for="cantidad-opciones" class="mb-2 block text-sm font-medium text-slate-700">
                                            Cantidad de opciones
                                        </label>

                                        <select
                                            id="cantidad-opciones"
                                            wire:model.live="cantidadOpciones"
                                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                        >
                                            @for ($cantidad = 2; $cantidad <= 6; $cantidad++)
                                                <option value="{{ $cantidad }}">{{ $cantidad }} opciones</option>
                                            @endfor
                                        </select>
                                    </div>

                                    <div class="space-y-2">
                                        @if (is_array($preguntaActual['opciones']))
                                            @foreach ($preguntaActual['opciones'] as $indice => $opcion)
                                                <div
                                                    wire:key="pregunta-opcion-multiple-{{ $indiceEditandoPregunta ?? 'nueva' }}-{{ $indice }}"
                                                    class="flex items-center gap-2"
                                                >
                                                    <input
                                                        type="radio"
                                                        name="opcion-correcta"
                                                        value="{{ $indice }}"
                                                        wire:model="indiceCorrecto"
                                                        class="h-4 w-4 shrink-0 border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                                        aria-label="Marcar opción {{ $indice + 1 }} como correcta"
                                                    >

                                                    <input
                                                        type="text"
                                                        wire:model="preguntaActual.opciones.{{ $indice }}.texto"
                                                        placeholder="Opción {{ $indice + 1 }}"
                                                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 placeholder-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                                    >
                                                </div>
                                            @endforeach
                                        @else
                                            <p class="text-xs text-red-500">
                                                La estructura de opciones no es válida.
                                            </p>
                                        @endif
                                    </div>
                                @elseif ($preguntaActual['tipo'] === 'verdadero_falso')
                                    <div class="space-y-2">
                                        @if (is_array($preguntaActual['opciones']))
                                            @foreach ($preguntaActual['opciones'] as $indice => $opcion)
                                                <label
                                                    wire:key="pregunta-opcion-vf-{{ $indiceEditandoPregunta ?? 'nueva' }}-{{ $indice }}"
                                                    class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700"
                                                >
                                                    <input
                                                        type="radio"
                                                        name="opcion-correcta"
                                                        value="{{ $indice }}"
                                                        wire:model="indiceCorrecto"
                                                        class="h-4 w-4 border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                                    >
                                                    {{ is_array($opcion) ? ($opcion['texto'] ?? '') : '' }}
                                                </label>
                                            @endforeach
                                        @else
                                            <p class="text-xs text-red-500">
                                                La estructura de opciones no es válida.
                                            </p>
                                        @endif
                                    </div>
                                @else
                                    <p class="rounded-lg bg-slate-50 px-3 py-2.5 text-sm text-slate-500">
                                        El estudiante responderá con texto libre. La revisión será manual.
                                    </p>
                                @endif

                                @error('preguntaActual')
                                    <p class="text-xs text-red-500">{{ $message }}</p>
                                @enderror

                                <div class="flex gap-2">
                                    <button
                                        type="button"
                                        wire:click="solicitarAgregarPregunta"
                                        @disabled($periodoSoloLectura)
                                        class="flex-1 rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        Agregar
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="solicitarCancelarEvaluacion"
                                        @disabled($periodoSoloLectura)
                                        class="rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        Cancelar
                                    </button>
                                </div>
                            </div>
                        </div>
                        @endif

                        @if ($borradorPublicado)
                            <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3">
                                <p class="text-sm font-semibold text-emerald-800">
                                    Evaluación publicada correctamente.
                                </p>
                                <p class="mt-1 text-xs text-emerald-700">
                                    Esta evaluación ya no se puede editar como borrador.
                                    Puedes consultarla en la sección «Publicadas».
                                </p>
                            </div>
                        @else
                            @if ($ultimoGuardado)
                                <p class="mt-5 text-center text-xs text-slate-400">
                                    Último guardado: {{ $ultimoGuardado }}
                                </p>
                            @endif

                            <button
                                type="button"
                                wire:click="solicitarPublicacion"
                                wire:loading.attr="disabled"
                                wire:target="solicitarPublicacion"
                                @disabled($periodoSoloLectura)
                                class="mt-2 w-full rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <span wire:loading.remove wire:target="solicitarPublicacion">
                                    Publicar
                                </span>
                                <span wire:loading wire:target="solicitarPublicacion">
                                    Preparando...
                                </span>
                            </button>

                            <button
                                type="button"
                                wire:click="volverAConfiguracion"
                                class="mt-2 w-full rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50"
                            >
                                Volver a configuración
                            </button>
                        @endif

                    @endif

                </div>
            </div>

            {{-- COLUMNA DERECHA: VISTA PREVIA --}}
            <div class="lg:col-span-2">
                <div class="rounded-2xl border border-slate-200 bg-white shadow-sm lg:sticky lg:top-6">

                    <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-5">
                        <div>
                            <h2 class="text-lg font-bold text-slate-800">
                                Vista previa
                            </h2>

                            <p class="mt-1 text-sm text-slate-500">
                                Resumen de la configuración de la evaluación.
                            </p>
                        </div>

                        @if ($vistaPreviaPublicada !== null)
                            <div class="flex flex-wrap items-center gap-2">
                                @if (! empty($vistaPreviaPublicada['id']))
                                    <a
                                        href="{{ route('docente.quizzes.pdf.ver', $vistaPreviaPublicada['id']) }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100"
                                    >
                                        Ver PDF
                                    </a>
                                    <a
                                        href="{{ route('docente.quizzes.pdf.descargar', $vistaPreviaPublicada['id']) }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                    >
                                        Descargar PDF
                                    </a>
                                @endif
                                <span class="rounded-lg bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700">
                                    Publicada
                                </span>
                            </div>
                        @elseif ($pasoDos)
                            <span class="rounded-lg bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700">
                                Configuración completa
                            </span>
                        @endif
                    </div>

                    @if ($vistaPreviaPublicada !== null)

                        <div class="space-y-5 px-6 py-6">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                    Título
                                </p>
                                <h3 class="mt-1 text-xl font-bold text-slate-800">
                                    {{ $vistaPreviaPublicada['titulo'] }}
                                </h3>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                        Materia y grupo
                                    </p>
                                    <p class="mt-1 text-sm font-medium text-slate-700">
                                        {{ $vistaPreviaPublicada['materia'] }}
                                    </p>
                                    <p class="text-sm text-slate-500">
                                        Semestre {{ $vistaPreviaPublicada['semestre'] ?? '—' }}
                                        · {{ $vistaPreviaPublicada['anio'] ?? '—' }}
                                    </p>
                                </div>

                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                        Tipo
                                    </p>
                                    <p class="mt-1 text-sm font-medium text-slate-700">
                                        {{ $vistaPreviaPublicada['tipo'] === 'Parcial'
                                            ? 'Parcial ' . ($vistaPreviaPublicada['parcial'] ?? '—')
                                            : 'Quiz' }}
                                    </p>
                                </div>

                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                        Fecha
                                    </p>
                                    <p class="mt-1 text-sm font-medium text-slate-700">
                                        {{ $vistaPreviaPublicada['fecha'] }}
                                    </p>
                                </div>

                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                        Horario
                                    </p>
                                    <p class="mt-1 text-sm font-medium text-slate-700">
                                        {{ $vistaPreviaPublicada['horario'] }}
                                    </p>
                                </div>

                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                        Modalidad
                                    </p>
                                    <p class="mt-1 text-sm font-medium text-slate-700">
                                        {{ $vistaPreviaPublicada['modalidad'] }}
                                    </p>
                                </div>

                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                        Docente
                                    </p>
                                    <p class="mt-1 text-sm font-medium text-slate-700">
                                        {{ auth()->user()->name ?? 'Docente' }}
                                    </p>
                                </div>
                            </div>

                            @if (count($vistaPreviaPublicada['preguntas']) === 0)

                                <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-5 py-8 text-center">
                                    <p class="text-sm font-semibold text-slate-700">
                                        Preguntas de la evaluación
                                    </p>
                                    <p class="mt-1 text-sm text-slate-400">
                                        Todavía no se han agregado preguntas.
                                    </p>
                                </div>

                            @else

                                <div class="space-y-3">
                                    <div class="flex items-center justify-between gap-3">
                                        <p class="text-sm font-semibold text-slate-700">
                                            Preguntas de la evaluación
                                        </p>
                                        <span class="rounded-lg bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">
                                            {{ count($vistaPreviaPublicada['preguntas']) }}
                                        </span>
                                    </div>

                                    @foreach ($vistaPreviaPublicada['preguntas'] as $indice => $pregunta)
                                        @php
                                            $etiquetaTipo = match ($pregunta['tipo']) {
                                                'oracion' => 'Oración',
                                                'multiple' => 'Respuesta múltiple',
                                                'verdadero_falso' => 'Verdadero o falso',
                                                default => $pregunta['tipo'],
                                            };
                                        @endphp

                                        <div class="rounded-xl border border-slate-200 bg-white p-4">
                                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                                Pregunta {{ $indice + 1 }} · {{ $etiquetaTipo }}
                                            </p>

                                            @if (! empty($pregunta['segmentos_enunciado']))
                                                <div class="mt-1 space-y-2">
                                                    @foreach ($pregunta['segmentos_enunciado'] as $seg)
                                                        @if (($seg['tipo'] ?? '') === 'imagen')
                                                            <figure class="rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-center">
                                                                <img
                                                                    src="{{ $seg['data_uri'] }}"
                                                                    alt="{{ $seg['alt'] }}"
                                                                    class="mx-auto max-h-72 w-auto max-w-full rounded-lg bg-white"
                                                                >
                                                            </figure>
                                                        @else
                                                            <p class="whitespace-pre-line text-sm font-semibold text-slate-800">{{ $seg['contenido'] }}</p>
                                                        @endif
                                                    @endforeach
                                                </div>
                                            @else
                                                <p class="mt-1 text-sm font-semibold text-slate-800">
                                                    {{ $pregunta['enunciado'] }}
                                                </p>
                                            @endif

                                            @if (! empty($pregunta['visual']['data_uri']))
                                                <figure class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3 text-center">
                                                    <img
                                                        src="{{ $pregunta['visual']['data_uri'] }}"
                                                        alt="{{ $pregunta['visual']['titulo'] ?? 'Recurso visual' }}"
                                                        class="mx-auto max-h-72 w-auto max-w-full rounded-lg bg-white"
                                                    >
                                                    @if (! empty($pregunta['visual']['titulo']) || ! empty($pregunta['visual']['descripcion']))
                                                        <figcaption class="mt-2 text-xs text-slate-600">
                                                            <span class="font-semibold text-slate-700">{{ $pregunta['visual']['titulo'] ?? '' }}</span>
                                                            @if (! empty($pregunta['visual']['descripcion']))
                                                                — {{ $pregunta['visual']['descripcion'] }}
                                                            @endif
                                                        </figcaption>
                                                    @endif
                                                </figure>
                                            @endif

                                            @if ($pregunta['tipo'] === 'oracion')
                                                <p class="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500">
                                                    Respuesta abierta · revisión manual
                                                </p>
                                            @else
                                                <div class="mt-3 space-y-1.5">
                                                    @foreach ($pregunta['opciones'] as $indiceOpcion => $opcion)
                                                        @php
                                                            $esCorrecta = ($pregunta['indice_correcto'] ?? null) === $indiceOpcion;
                                                        @endphp

                                                        <div class="flex items-center justify-between gap-3 rounded-lg border px-3 py-2 text-sm
                                                            {{ $esCorrecta
                                                                ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                                                                : 'border-slate-200 text-slate-600' }}">
                                                            <span>{{ $opcion['texto'] ?? '' }}</span>

                                                            @if ($esCorrecta)
                                                                <span class="text-xs font-semibold text-emerald-700">
                                                                    Correcta
                                                                </span>
                                                            @endif
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>

                            @endif

                            <p class="text-xs text-slate-400">
                                Esta vista permanece hasta que generes una nueva evaluación.
                            </p>
                        </div>

                    @elseif (!$grupoSeleccionado && !($pasoDos && $configuracionPersistida !== null))

                        <div class="px-6 py-16 text-center">
                            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-2xl text-slate-400">
                                ◫
                            </div>

                            <h3 class="mt-4 font-semibold text-slate-700">
                                Aún no hay una evaluación en construcción
                            </h3>

                            <p class="mx-auto mt-1 max-w-md text-sm text-slate-400">
                                Selecciona una materia y completa la configuración para ver el
                                resumen de la evaluación.
                            </p>
                        </div>

                    @else

                        {{-- x-data: ámbito Alpine para leer $wire en el navegador (paso 1 sin peticiones). --}}
                        <div class="space-y-5 px-6 py-6" x-data>
                            @if ($pasoDos && $configuracionPersistida !== null)
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                        Título
                                    </p>
                                    <h3 class="mt-1 text-xl font-bold text-slate-800">
                                        {{ ($configuracionPersistida['titulo'] ?? '') !== '' ? $configuracionPersistida['titulo'] : 'Sin título' }}
                                    </h3>
                                </div>

                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                            Materia y grupo
                                        </p>
                                        <p class="mt-1 text-sm font-medium text-slate-700">
                                            {{ $configuracionPersistida['materia'] ?? 'Sin materia' }}
                                        </p>
                                        <p class="text-sm text-slate-500">
                                            Semestre {{ $configuracionPersistida['semestre'] ?? '—' }}
                                            · {{ $configuracionPersistida['anio'] ?? '—' }}
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                            Tipo
                                        </p>
                                        <p class="mt-1 text-sm font-medium text-slate-700">
                                            {{ ($configuracionPersistida['tipo'] ?? '') === 'Parcial'
                                                ? (! empty($configuracionPersistida['parcial']) ? 'Parcial ' . $configuracionPersistida['parcial'] : 'Parcial')
                                                : 'Quiz' }}
                                            · {{ $configuracionPersistida['porcentaje'] ?? 'Sin %' }}
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                            Fecha
                                        </p>
                                        <p class="mt-1 text-sm font-medium text-slate-700">
                                            {{ $configuracionPersistida['fecha'] ?? 'Sin fecha' }}
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                            Horario
                                        </p>
                                        <p class="mt-1 text-sm font-medium text-slate-700">
                                            {{ $configuracionPersistida['horario'] ?? '—' }}
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                            Modalidad
                                        </p>
                                        <p class="mt-1 text-sm font-medium text-slate-700">
                                            {{ $configuracionPersistida['modalidad'] ?? '—' }}
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                            Docente
                                        </p>
                                        <p class="mt-1 text-sm font-medium text-slate-700">
                                            {{ auth()->user()->name ?? 'Docente' }}
                                        </p>
                                    </div>
                                </div>
                            @else
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                        Título
                                    </p>
                                    <h3
                                        class="mt-1 text-xl font-bold text-slate-800"
                                        x-text="($wire.titulo ?? '') !== '' ? $wire.titulo : 'Sin título'"
                                    >{{ $titulo !== '' ? $titulo : 'Sin título' }}</h3>
                                </div>

                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                            Materia y grupo
                                        </p>
                                        <p class="mt-1 text-sm font-medium text-slate-700">
                                            {{ $grupoSeleccionado->materia->nombre }}
                                        </p>
                                        <p class="text-sm text-slate-500">
                                            {{ $grupoSeleccionado->etiquetaCiclo() }}
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                            Tipo
                                        </p>
                                        <p class="mt-1 text-sm font-medium text-slate-700">
                                            {{ $tipo === 'parcial' ? ($parcial ? 'Parcial ' . $parcial : 'Parcial') : 'Quiz' }}
                                            · <span x-text="`${$wire.porcentaje ?? '0'} %`">{{ $porcentaje !== '' ? $porcentaje : '0' }} %</span>
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                            Fecha
                                        </p>
                                        <p
                                            class="mt-1 text-sm font-medium text-slate-700"
                                            x-text="$wire.fecha || 'Sin fecha'"
                                        >{{ $fecha ?: 'Sin fecha' }}</p>
                                    </div>

                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                            Horario
                                        </p>
                                        <p
                                            class="mt-1 text-sm font-medium text-slate-700"
                                            x-text="`${$wire.horaInicio ?? ''} – ${$wire.horaFin ?? ''}`"
                                        >{{ $horaInicio }} – {{ $horaFin }}</p>
                                    </div>

                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                            Modalidad
                                        </p>
                                        <p
                                            class="mt-1 text-sm font-medium text-slate-700"
                                            x-text="$wire.modalidad ? $wire.modalidad.charAt(0).toUpperCase() + $wire.modalidad.slice(1) : ''"
                                        >{{ ucfirst($modalidad) }}</p>
                                    </div>

                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                            Docente
                                        </p>
                                        <p class="mt-1 text-sm font-medium text-slate-700">
                                            {{ auth()->user()->name ?? 'Docente' }}
                                        </p>
                                    </div>
                                </div>
                            @endif

                            @if (count($preguntas) === 0)

                                <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-5 py-8 text-center">
                                    <p class="text-sm font-semibold text-slate-700">
                                        Preguntas de la evaluación
                                    </p>
                                    <p class="mt-1 text-sm text-slate-400">
                                        Todavía no se han agregado preguntas.
                                    </p>
                                </div>

                            @else

                                <div class="space-y-3">
                                    <div class="flex items-center justify-between gap-3">
                                        <p class="text-sm font-semibold text-slate-700">
                                            Preguntas de la evaluación
                                        </p>
                                        <span class="rounded-lg bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">
                                            {{ count($preguntas) }}
                                        </span>
                                    </div>

                                    @foreach ($preguntas as $indice => $pregunta)
                                        @php
                                            $etiquetaTipo = match ($pregunta['tipo']) {
                                                'oracion' => 'Oración',
                                                'multiple' => 'Respuesta múltiple',
                                                'verdadero_falso' => 'Verdadero o falso',
                                                default => $pregunta['tipo'],
                                            };
                                        @endphp

                                        <div class="rounded-xl border p-4 {{ $indiceEditandoPregunta === $indice ? 'border-blue-300 bg-blue-50/30' : 'border-slate-200 bg-white' }}">
                                            <div class="flex items-start justify-between gap-3">
                                                <div>
                                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                                        Pregunta {{ $indice + 1 }} · {{ $etiquetaTipo }}
                                                    </p>

                                                    @if (! empty($segmentosPreguntas[$indice]))
                                                        <div class="mt-1 space-y-2">
                                                            @foreach ($segmentosPreguntas[$indice] as $seg)
                                                                @if (($seg['tipo'] ?? '') === 'imagen')
                                                                    <figure class="rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-center">
                                                                        <img
                                                                            src="{{ $seg['data_uri'] }}"
                                                                            alt="{{ $seg['alt'] }}"
                                                                            class="mx-auto max-h-72 w-auto max-w-full rounded-lg bg-white"
                                                                        >
                                                                    </figure>
                                                                @else
                                                                    <p class="whitespace-pre-line text-sm font-semibold text-slate-800">{{ $seg['contenido'] }}</p>
                                                                @endif
                                                            @endforeach
                                                        </div>
                                                    @else
                                                        <p class="mt-1 text-sm font-semibold text-slate-800">
                                                            {{ $pregunta['enunciado'] }}
                                                        </p>
                                                    @endif
                                                </div>

                                                <div class="flex shrink-0 items-center gap-1">
                                                    @if ($pasoDos && ! $borradorPublicado && ! $periodoSoloLectura)
                                                        <button
                                                            type="button"
                                                            wire:click="editarPregunta({{ $indice }})"
                                                            title="Editar pregunta"
                                                            aria-label="Editar pregunta"
                                                            class="rounded-lg p-1.5 text-slate-500 transition hover:bg-blue-50 hover:text-blue-600"
                                                        >
                                                            <svg
                                                                class="h-4 w-4"
                                                                xmlns="http://www.w3.org/2000/svg"
                                                                fill="none"
                                                                viewBox="0 0 24 24"
                                                                stroke-width="1.5"
                                                                stroke="currentColor"
                                                                aria-hidden="true"
                                                            >
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                                                            </svg>
                                                        </button>
                                                    @endif

                                                    @if (! $periodoSoloLectura)
                                                    <button
                                                        type="button"
                                                        wire:click="solicitarEliminarPregunta({{ $indice }})"
                                                        title="Eliminar pregunta"
                                                        aria-label="Eliminar pregunta"
                                                        class="rounded-lg p-1.5 text-red-500 transition hover:bg-red-50 hover:text-red-600"
                                                    >
                                                        <svg
                                                            class="h-4 w-4"
                                                            xmlns="http://www.w3.org/2000/svg"
                                                            fill="none"
                                                            viewBox="0 0 24 24"
                                                            stroke-width="1.5"
                                                            stroke="currentColor"
                                                            aria-hidden="true"
                                                        >
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                        </svg>
                                                    </button>
                                                    @endif
                                                </div>
                                            </div>

                                            @if (! empty($visualesPreguntas[$indice]['data_uri']))
                                                <figure class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3 text-center">
                                                    <img
                                                        src="{{ $visualesPreguntas[$indice]['data_uri'] }}"
                                                        alt="{{ $visualesPreguntas[$indice]['titulo'] ?? 'Recurso visual' }}"
                                                        class="mx-auto max-h-72 w-auto max-w-full rounded-lg bg-white"
                                                    >
                                                    @if (! empty($visualesPreguntas[$indice]['titulo']) || ! empty($visualesPreguntas[$indice]['descripcion']))
                                                        <figcaption class="mt-2 text-xs text-slate-600">
                                                            <span class="font-semibold text-slate-700">{{ $visualesPreguntas[$indice]['titulo'] ?? '' }}</span>
                                                            @if (! empty($visualesPreguntas[$indice]['descripcion']))
                                                                — {{ $visualesPreguntas[$indice]['descripcion'] }}
                                                            @endif
                                                        </figcaption>
                                                    @endif
                                                </figure>
                                            @endif

                                            @if ($pregunta['tipo'] === 'oracion')
                                                <p class="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500">
                                                    Respuesta abierta · revisión manual
                                                </p>
                                            @else
                                                <div class="mt-3 space-y-1.5">
                                                    @if (is_array($pregunta['opciones']))
                                                        @foreach ($pregunta['opciones'] as $indiceOpcion => $opcion)
                                                            @php
                                                                $esCorrecta = ($pregunta['indice_correcto'] ?? null) === $indiceOpcion;
                                                            @endphp

                                                            <div class="flex items-center justify-between gap-3 rounded-lg border px-3 py-2 text-sm
                                                                {{ $esCorrecta
                                                                    ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                                                                    : 'border-slate-200 text-slate-600' }}">
                                                                <span>{{ is_array($opcion) ? ($opcion['texto'] ?? '') : '' }}</span>

                                                                @if ($esCorrecta)
                                                                    <span class="text-xs font-semibold text-emerald-700">
                                                                        Correcta
                                                                    </span>
                                                                @endif
                                                            </div>
                                                        @endforeach
                                                    @else
                                                        <p class="text-xs text-red-500">
                                                            La estructura de opciones no es válida.
                                                        </p>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>

                            @endif
                        </div>

                    @endif

                </div>
            </div>

        </div>

        {{-- MIS BORRADORES --}}
        <section class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-col gap-3 border-b border-slate-100 px-6 py-5 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-lg font-bold text-slate-800">
                        Mis borradores
                    </h2>
                    <p class="mt-1 text-sm text-slate-500">
                        Continúa una evaluación guardada o inicia una nueva.
                    </p>
                </div>

                <div class="flex flex-col items-start gap-2 sm:items-end">
                    <button
                        type="button"
                        wire:click="solicitarNuevoBorrador"
                        @disabled($periodoSoloLectura)
                        class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700 transition hover:bg-blue-100 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Nueva evaluación
                    </button>

                    <div class="text-xs">
                        <span
                            wire:loading
                            wire:target="confirmarAgregarPregunta,confirmarEliminarPregunta,guardarYContinuarCambio"
                            class="inline-flex items-center rounded-md bg-blue-50 px-2 py-1 font-semibold text-blue-700"
                        >
                            Guardando...
                        </span>

                        <span
                            wire:loading.remove
                            wire:target="confirmarAgregarPregunta,confirmarEliminarPregunta,guardarYContinuarCambio"
                        >
                            @if ($cambiosSinGuardar)
                                <span class="inline-flex items-center rounded-md bg-amber-50 px-2 py-1 font-semibold text-amber-700">
                                    Tienes cambios sin guardar
                                </span>
                            @else
                                <span class="inline-flex items-center rounded-md bg-emerald-50 px-2 py-1 font-semibold text-emerald-700">
                                    Todos los cambios guardados
                                </span>
                            @endif
                        </span>
                    </div>
                </div>
            </div>

            @if ($borradores->isEmpty())
                <div class="px-6 py-10 text-center text-sm text-slate-400">
                    Todavía no tienes borradores guardados.
                </div>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach ($borradores as $borrador)
                        <div class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="truncate text-sm font-semibold text-slate-800">
                                        {{ $borrador->titulo }}
                                    </p>

                                    @if ($borradorId === $borrador->id)
                                        <span class="rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">
                                            Editando
                                        </span>
                                    @endif

                                    @foreach (($reutilizacionesPorEvaluacion[$borrador->id] ?? []) as $etiquetaReut)
                                        <span class="inline-flex items-center rounded-full border border-sky-200 bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700">
                                            {{ $etiquetaReut }}
                                        </span>
                                    @endforeach
                                </div>

                                <p class="mt-1 text-xs text-slate-500">
                                    {{ $borrador->grupo?->materia?->nombre ?? 'Sin materia' }}
                                    · {{ $borrador->grupo?->etiquetaCiclo() ?? '—' }}
                                    · {{ $borrador->tipo === 'parcial' ? ($borrador->parcial ? 'Parcial ' . $borrador->parcial : 'Parcial') : 'Quiz' }}
                                    @if ($borrador->porcentaje !== null)
                                        · {{ number_format((float) $borrador->porcentaje, 0) }} %
                                    @endif
                                </p>

                                <p class="mt-1 text-xs text-slate-500">
                                    {{ $borrador->fecha?->format('d/m/Y') ?? 'Sin fecha' }}
                                    · {{ $borrador->hora_inicio ? substr((string) $borrador->hora_inicio, 0, 5) : '—' }} – {{ $borrador->hora_fin ? substr((string) $borrador->hora_fin, 0, 5) : '—' }}
                                </p>

                                <p class="mt-1 text-xs text-slate-400">
                                    Actualizado: {{ $borrador->updated_at?->format('d/m/Y H:i') }}
                                </p>
                            </div>

                            <div class="flex shrink-0 flex-wrap items-center gap-2">
                                @if ($tieneDestinosReutilizacion ?? false)
                                    <button
                                        type="button"
                                        wire:click="abrirModalReutilizar({{ $borrador->id }})"
                                        class="rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-sm font-semibold text-sky-700 transition hover:bg-sky-100"
                                    >
                                        Reutilizar
                                    </button>
                                @endif

                                <a
                                    href="{{ route('docente.quizzes.pdf.ver', $borrador->id) }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm font-semibold text-indigo-700 transition hover:bg-indigo-100"
                                >
                                    Ver PDF
                                </a>

                                <a
                                    href="{{ route('docente.quizzes.pdf.descargar', $borrador->id) }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                                >
                                    Descargar PDF
                                </a>

                                <button
                                    type="button"
                                    wire:click="solicitarEditarBorrador({{ $borrador->id }})"
                                    @disabled($periodoSoloLectura)
                                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    Continuar
                                </button>

                                <button
                                    type="button"
                                    wire:click="solicitarEliminarBorrador({{ $borrador->id }})"
                                    @disabled($periodoSoloLectura)
                                    class="rounded-lg border border-red-200 px-4 py-2 text-sm font-semibold text-red-700 transition hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    Eliminar
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- PUBLICADAS --}}
        <section class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-6 py-5">
                <h2 class="text-lg font-bold text-slate-800">
                    Publicadas
                </h2>
                <p class="mt-1 text-sm text-slate-500">
                    Consulta las evaluaciones publicadas. Su contenido es de solo lectura.
                </p>
            </div>

            @if ($publicaciones->isEmpty())
                <div class="px-6 py-10 text-center text-sm text-slate-400">
                    Todavía no tienes evaluaciones publicadas.
                </div>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach ($publicaciones as $publicacion)
                        <div class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="truncate text-sm font-semibold text-slate-800">
                                        {{ $publicacion->titulo }}
                                    </p>

                                    <span class="rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">
                                        Publicada
                                    </span>

                                    @foreach (($reutilizacionesPorEvaluacion[$publicacion->id] ?? []) as $etiquetaReut)
                                        <span class="inline-flex items-center rounded-full border border-sky-200 bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700">
                                            {{ $etiquetaReut }}
                                        </span>
                                    @endforeach
                                </div>

                                <p class="mt-1 text-xs text-slate-500">
                                    {{ $publicacion->grupo?->materia?->nombre ?? 'Sin materia' }}
                                    · {{ $publicacion->grupo?->etiquetaCiclo() ?? '—' }}
                                    · {{ $publicacion->tipo === \App\Models\EvaluacionDigital::TIPO_PARCIAL
                                        ? ($publicacion->parcial ? 'Parcial ' . $publicacion->parcial : 'Parcial')
                                        : 'Quiz' }}
                                    @if ($publicacion->porcentaje !== null)
                                        · {{ number_format((float) $publicacion->porcentaje, 0) }} %
                                    @endif
                                </p>

                                <p class="mt-1 text-xs text-slate-500">
                                    {{ $publicacion->fecha?->format('d/m/Y') ?? 'Sin fecha' }}
                                    · {{ substr((string) $publicacion->hora_inicio, 0, 5) }}
                                    – {{ substr((string) $publicacion->hora_fin, 0, 5) }}
                                </p>

                                <p class="mt-1 text-xs text-slate-400">
                                    Publicada: {{ $publicacion->publicada_at?->format('d/m/Y H:i') ?? '—' }}
                                </p>
                            </div>

                            <div class="flex shrink-0 flex-wrap items-center gap-2">
                                @if ($tieneDestinosReutilizacion ?? false)
                                    <button
                                        type="button"
                                        wire:click="abrirModalReutilizar({{ $publicacion->id }})"
                                        class="rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-sm font-semibold text-sky-700 transition hover:bg-sky-100"
                                    >
                                        Reutilizar
                                    </button>
                                @endif

                                @if ($publicacion->en_curso)
                                    <a
                                        href="{{ route('docente.quizzes.monitoreo', ['evaluacion' => $publicacion->id]) }}"
                                        class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-700"
                                    >
                                        Monitoreo
                                    </a>
                                @endif

                                <a
                                    href="{{ route('docente.quizzes.pdf.ver', $publicacion->id) }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm font-semibold text-indigo-700 transition hover:bg-indigo-100"
                                >
                                    Ver PDF
                                </a>

                                <a
                                    href="{{ route('docente.quizzes.pdf.descargar', $publicacion->id) }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                                >
                                    Descargar PDF
                                </a>

                                <button
                                    type="button"
                                    wire:click="abrirPublicacion({{ $publicacion->id }})"
                                    class="shrink-0 rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                                >
                                    Ver
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

    </div>

    {{-- CONFIRMAR AGREGAR PREGUNTA --}}
    @if ($mostrarConfirmacionPregunta)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-lg font-bold text-slate-800">
                    ¿Estás seguro de agregar esta pregunta?
                </h3>

                <p class="mt-2 text-sm leading-6 text-slate-500">
                    La pregunta se añadirá a la vista previa de la evaluación.
                </p>

                <div class="mt-6 flex justify-end gap-3">
                    <button
                        type="button"
                        wire:click="seguirEditandoPregunta"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Seguir editando
                    </button>

                    <button
                        type="button"
                        wire:click="confirmarAgregarPregunta"
                        class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700"
                    >
                        Sí, agregar
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- CONFIRMAR DESCARTAR EVALUACIÓN --}}
    @if ($mostrarConfirmacionCancelarEvaluacion)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-lg font-bold text-slate-800">
                    ¿Descartar esta evaluación?
                </h3>

                <p class="mt-2 text-sm leading-6 text-slate-500">
                    Si descartas esta evaluación, perderás los datos registrados.
                    ¿Deseas continuar?
                </p>

                <div class="mt-6 flex justify-end gap-3">
                    <button
                        type="button"
                        wire:click="seguirEditandoEvaluacion"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Seguir editando
                    </button>

                    <button
                        type="button"
                        wire:click="descartarEvaluacion"
                        class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700"
                    >
                        Descartar
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- CONFIRMAR CAMBIO CON CAMBIOS SIN GUARDAR --}}
    @if ($mostrarConfirmacionCambio)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-lg font-bold text-slate-800">
                    Tienes cambios sin guardar
                </h3>

                <p class="mt-2 text-sm leading-6 text-slate-500">
                    Si continúas sin guardar, perderás los cambios de la evaluación
                    actual. ¿Qué deseas hacer?
                </p>

                <div class="mt-6 flex flex-col gap-2 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        wire:click="seguirEditandoCambio"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Seguir editando
                    </button>

                    <button
                        type="button"
                        wire:click="descartarCambiosYContinuar"
                        class="rounded-lg border border-red-200 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50"
                    >
                        Descartar cambios
                    </button>

                    <button
                        type="button"
                        wire:click="guardarYContinuarCambio"
                        wire:loading.attr="disabled"
                        wire:target="guardarYContinuarCambio"
                        class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="guardarYContinuarCambio">
                            Guardar y continuar
                        </span>
                        <span wire:loading wire:target="guardarYContinuarCambio">
                            Guardando...
                        </span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- CONFIRMAR PUBLICACIÓN --}}
    @if ($mostrarConfirmacionPublicacion && $resumenPublicacion)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4">
            <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-lg font-bold text-slate-800">
                    Publicar evaluación
                </h3>

                <p class="mt-2 text-sm leading-6 text-slate-500">
                    Revisa los datos antes de publicar.
                </p>

                <div class="mt-5 space-y-2 rounded-xl bg-slate-50 p-4 text-sm">
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-500">Título</span>
                        <span class="text-right font-semibold text-slate-700">
                            {{ $resumenPublicacion['titulo'] }}
                        </span>
                    </div>
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-500">Materia / grupo</span>
                        <span class="text-right font-semibold text-slate-700">
                            {{ $resumenPublicacion['materia'] }}
                            · Semestre {{ $resumenPublicacion['semestre'] ?? '—' }}
                            · {{ $resumenPublicacion['anio'] ?? '—' }}
                        </span>
                    </div>
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-500">Tipo</span>
                        <span class="text-right font-semibold text-slate-700">
                            {{ $resumenPublicacion['tipo'] === 'Parcial'
                                ? (! empty($resumenPublicacion['parcial']) ? 'Parcial ' . $resumenPublicacion['parcial'] : 'Parcial')
                                : 'Quiz' }}
                        </span>
                    </div>
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-500">Porcentaje</span>
                        <span class="text-right font-semibold text-slate-700">
                            {{ $resumenPublicacion['porcentaje'] ?? 'Sin %' }}
                        </span>
                    </div>
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-500">Fecha</span>
                        <span class="text-right font-semibold text-slate-700">
                            {{ $resumenPublicacion['fecha'] }}
                        </span>
                    </div>
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-500">Horario</span>
                        <span class="text-right font-semibold text-slate-700">
                            {{ $resumenPublicacion['horario'] }}
                        </span>
                    </div>
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-500">Preguntas</span>
                        <span class="text-right font-semibold text-slate-700">
                            {{ $resumenPublicacion['cantidad_preguntas'] }}
                        </span>
                    </div>
                </div>

                <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-700">
                    Una vez publicada, la evaluación no podrá editarse.
                </p>

                @if ($borradorGeneradaPorIa)
                    <div class="mt-4">
                        <label for="tipo-evento-calendario-publicacion" class="mb-1 block text-xs font-semibold text-slate-700">
                            Tipo de evento en el calendario <span class="font-normal text-slate-400">(opcional)</span>
                        </label>
                        <select
                            id="tipo-evento-calendario-publicacion"
                            wire:model="tipoEventoCalendarioPublicacion"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100"
                        >
                            <option value="">Sin seleccionar (Evento por defecto)</option>
                            <option value="{{ \App\Models\CalendarioEvento::TIPO_QUIZ }}">Quiz</option>
                            <option value="{{ \App\Models\CalendarioEvento::TIPO_PARCIAL }}">Parcial</option>
                            <option value="{{ \App\Models\CalendarioEvento::TIPO_EVENTO }}">Evento</option>
                            <option value="{{ \App\Models\CalendarioEvento::TIPO_IMPORTANTE }}">Importante</option>
                        </select>
                        <p class="mt-1 text-[11px] text-slate-500">
                            Al publicar, se añadirá automáticamente al calendario del grupo sin duplicados.
                        </p>
                    </div>
                @endif

                @if ($publicacionConCambios)
                    <p class="mt-2 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs text-blue-700">
                        Se guardarán los cambios del formulario antes de publicar.
                    </p>
                @endif

                <div class="mt-6 flex flex-col gap-2 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        wire:click="cancelarPublicacion"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        wire:click="publicarConfirmado"
                        wire:loading.attr="disabled"
                        wire:target="publicarConfirmado"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="publicarConfirmado">
                            Publicar
                        </span>
                        <span wire:loading wire:target="publicarConfirmado">
                            Publicando...
                        </span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- CONFIRMAR ELIMINAR PREGUNTA --}}
    @if ($preguntaEliminarIndice !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4 py-6">
            <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-lg font-bold text-slate-900">
                    Eliminar pregunta
                </h3>

                <p class="mt-3 text-sm text-slate-600">
                    ¿Estás seguro de eliminar esta pregunta? Esta acción quitará la pregunta de la evaluación.
                </p>

                <div class="mt-6 flex justify-end gap-3">
                    <button
                        type="button"
                        wire:click="cancelarEliminarPregunta"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        wire:click="confirmarEliminarPregunta"
                        class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-red-700"
                    >
                        Confirmar
                    </button>
                </div>
            </div>
        </div>
    @endif

    @endif

    @if ($mostrarConfirmacionParcialConNotas)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4 py-6">
            <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-lg font-bold text-slate-900">
                    Parcial con notas registradas
                </h3>

                <p class="mt-3 text-sm text-slate-600">
                    El parcial escogido ya contiene una nota, si continúa puede sobreescribirse.
                </p>

                <div class="mt-6 flex justify-end gap-3">
                    <button
                        type="button"
                        wire:click="cancelarParcialConNotas"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        wire:click="confirmarParcialConNotas"
                        class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-700"
                    >
                        Aceptar
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if ($borradorEliminarId !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4 py-6">
            <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-lg font-bold text-slate-900">
                    Eliminar borrador
                </h3>

                <p class="mt-3 text-sm text-slate-600">
                    Eliminar el borrador. Si elimina este borrador se perderá por completo.
                </p>

                <div class="mt-6 flex justify-end gap-3">
                    <button
                        type="button"
                        wire:click="cancelarEliminarBorrador"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        wire:click="confirmarEliminarBorrador"
                        class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-red-700"
                    >
                        Confirmar
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- DETALLE DE PUBLICACIÓN (SOLO LECTURA) --}}
    @if ($publicacionSeleccionada)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4 py-6">
            <div class="max-h-full w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-emerald-600">
                            Publicación · Solo lectura
                        </p>

                        <h3 class="mt-1 text-lg font-bold text-slate-800">
                            {{ $publicacionSeleccionada->titulo }}
                        </h3>
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                        <a
                            href="{{ route('docente.quizzes.pdf.ver', $publicacionSeleccionada->id) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm font-semibold text-indigo-700 transition hover:bg-indigo-100"
                        >
                            Ver PDF
                        </a>

                        <a
                            href="{{ route('docente.quizzes.pdf.descargar', $publicacionSeleccionada->id) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                        >
                            Descargar PDF
                        </a>

                        <button
                            type="button"
                            wire:click="cerrarPublicacion"
                            class="shrink-0 rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                        >
                            Cerrar
                        </button>
                    </div>
                </div>

                <div class="mt-5 grid gap-4 rounded-xl bg-slate-50 p-4 text-sm sm:grid-cols-2">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                            Materia y grupo
                        </p>
                        <p class="mt-1 font-medium text-slate-700">
                            {{ $publicacionSeleccionada->grupo?->materia?->nombre ?? 'Sin materia' }}
                        </p>
                        <p class="text-slate-500">
                            {{ $publicacionSeleccionada->grupo?->etiquetaCiclo() ?? '—' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                            Tipo
                        </p>
                        <p class="mt-1 font-medium text-slate-700">
                            {{ $publicacionSeleccionada->tipo === \App\Models\EvaluacionDigital::TIPO_PARCIAL
                                ? ($publicacionSeleccionada->parcial ? 'Parcial ' . $publicacionSeleccionada->parcial : 'Parcial')
                                : 'Quiz' }}
                            @if ($publicacionSeleccionada->porcentaje !== null)
                                · {{ number_format((float) $publicacionSeleccionada->porcentaje, 0) }} %
                            @endif
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                            Fecha
                        </p>
                        <p class="mt-1 font-medium text-slate-700">
                            {{ $publicacionSeleccionada->fecha?->format('d/m/Y') ?? 'Sin fecha' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                            Horario
                        </p>
                        <p class="mt-1 font-medium text-slate-700">
                            {{ substr((string) $publicacionSeleccionada->hora_inicio, 0, 5) }}
                            – {{ substr((string) $publicacionSeleccionada->hora_fin, 0, 5) }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                            Publicada el
                        </p>
                        <p class="mt-1 font-medium text-slate-700">
                            {{ $publicacionSeleccionada->publicada_at?->format('d/m/Y H:i') ?? '—' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                            Modalidad
                        </p>
                        <p class="mt-1 font-medium text-slate-700">
                            {{ ucfirst($publicacionSeleccionada->modalidad) }}
                        </p>
                    </div>
                </div>

                <div class="mt-5">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-slate-700">
                            Preguntas
                        </p>

                        <span class="rounded-lg bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">
                            {{ $publicacionSeleccionada->preguntas->count() }}
                        </span>
                    </div>

                    @if ($publicacionSeleccionada->preguntas->isEmpty())
                        <div class="mt-3 rounded-xl border border-dashed border-slate-300 bg-slate-50 px-5 py-6 text-center text-sm text-slate-400">
                            La publicación no tiene preguntas registradas.
                        </div>
                    @else
                        <div class="mt-3 space-y-3">
                            @foreach ($publicacionSeleccionada->preguntas as $indice => $pregunta)
                                @php
                                    $etiquetaTipo = match ($pregunta->tipo) {
                                        'oracion' => 'Oración',
                                        'multiple' => 'Respuesta múltiple',
                                        'verdadero_falso' => 'Verdadero o falso',
                                        default => $pregunta->tipo,
                                    };
                                @endphp

                                <div class="rounded-xl border border-slate-200 bg-white p-4">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                        Pregunta {{ $indice + 1 }} · {{ $etiquetaTipo }}
                                    </p>

                                    @if (! empty($segmentosPublicacion[$pregunta->id]))
                                        <div class="mt-1 space-y-2">
                                            @foreach ($segmentosPublicacion[$pregunta->id] as $seg)
                                                @if (($seg['tipo'] ?? '') === 'imagen')
                                                    <figure class="rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-center">
                                                        <img
                                                            src="{{ $seg['data_uri'] }}"
                                                            alt="{{ $seg['alt'] }}"
                                                            class="mx-auto max-h-72 w-auto max-w-full rounded-lg bg-white"
                                                        >
                                                    </figure>
                                                @else
                                                    <p class="whitespace-pre-line text-sm font-semibold text-slate-800">{{ $seg['contenido'] }}</p>
                                                @endif
                                            @endforeach
                                        </div>
                                    @else
                                        <p class="mt-1 text-sm font-semibold text-slate-800">
                                            {{ $pregunta->enunciado }}
                                        </p>
                                    @endif

                                    @if (! empty($visualesPublicacion[$pregunta->id]['data_uri']))
                                        <figure class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3 text-center">
                                            <img
                                                src="{{ $visualesPublicacion[$pregunta->id]['data_uri'] }}"
                                                alt="{{ $visualesPublicacion[$pregunta->id]['titulo'] ?? 'Recurso visual' }}"
                                                class="mx-auto max-h-72 w-auto max-w-full rounded-lg bg-white"
                                            >
                                            @if (! empty($visualesPublicacion[$pregunta->id]['titulo']) || ! empty($visualesPublicacion[$pregunta->id]['descripcion']))
                                                <figcaption class="mt-2 text-xs text-slate-600">
                                                    <span class="font-semibold text-slate-700">{{ $visualesPublicacion[$pregunta->id]['titulo'] ?? '' }}</span>
                                                    @if (! empty($visualesPublicacion[$pregunta->id]['descripcion']))
                                                        — {{ $visualesPublicacion[$pregunta->id]['descripcion'] }}
                                                    @endif
                                                </figcaption>
                                            @endif
                                        </figure>
                                    @endif

                                    @if ($pregunta->tipo === 'oracion')
                                        <p class="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500">
                                            Respuesta abierta · revisión manual
                                        </p>
                                    @else
                                        <div class="mt-3 space-y-1.5">
                                            @foreach ($pregunta->opciones as $opcion)
                                                <div class="flex items-center justify-between gap-3 rounded-lg border px-3 py-2 text-sm
                                                    {{ $opcion->es_correcta
                                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                                                        : 'border-slate-200 text-slate-600' }}">
                                                    <span>{{ $opcion->texto }}</span>

                                                    @if ($opcion->es_correcta)
                                                        <span class="text-xs font-semibold text-emerald-700">
                                                            Correcta
                                                        </span>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL REUTILIZAR QUIZ / PARCIAL EN OTRO CICLO --}}
    @if ($mostrarModalReutilizar && $reutilizarEvaluacionId)
        @php
            $periodoDestSelEval = collect($destinosReutilizacion)->firstWhere('id', (int) $reutilizarPeriodoDestinoId);
            $gruposDestEval = is_array($periodoDestSelEval['grupos'] ?? null) ? $periodoDestSelEval['grupos'] : [];
        @endphp
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
            wire:click.self="cerrarModalReutilizar"
            role="dialog"
            aria-modal="true"
        >
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl" wire:click.stop>
                <h3 class="text-base font-bold text-slate-900">Reutilizar quiz / parcial</h3>
                <p class="mt-1 text-xs text-slate-500">
                    Trae <strong>{{ $reutilizarEvaluacionTitulo }}</strong> como borrador editable en el nuevo ciclo sin duplicar los archivos adjuntos.
                </p>

                @error('reutilizar')
                    <div class="mt-3 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700">
                        {{ $message }}
                    </div>
                @enderror

                <div class="mt-4 space-y-3">
                    <div>
                        <label for="reut-eval-periodo" class="mb-1 block text-xs font-semibold text-slate-700">Ciclo destino</label>
                        <select
                            id="reut-eval-periodo"
                            wire:model.live="reutilizarPeriodoDestinoId"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100"
                        >
                            @foreach ($destinosReutilizacion as $destOpt)
                                <option value="{{ $destOpt['id'] }}">{{ $destOpt['etiqueta'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="reut-eval-grupo" class="mb-1 block text-xs font-semibold text-slate-700">Asignatura destino</label>
                        <select
                            id="reut-eval-grupo"
                            wire:model="reutilizarGrupoDestinoId"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100"
                        >
                            <option value="">Selecciona una asignatura...</option>
                            @foreach ($gruposDestEval as $gOpt)
                                <option value="{{ $gOpt['id'] }}">{{ $gOpt['nombre'] }} · {{ $gOpt['ciclo'] }}</option>
                            @endforeach
                        </select>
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
                        @disabled($gruposDestEval === [])
                        class="rounded-xl bg-sky-600 px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-sky-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Reutilizar aquí
                    </button>
                </div>
            </div>
        </div>
    @endif

</div>
