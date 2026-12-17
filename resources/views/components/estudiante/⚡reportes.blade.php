@php
    use App\Models\ReporteEstudiante;
    use App\Support\ReportePresentacion;

    $tiposOpciones = [
        [
            'valor' => ReporteEstudiante::TIPO_INASISTENCIA,
            'etiqueta' => 'Inasistencia',
            'icono' => 'triangulo',
        ],
        [
            'valor' => ReporteEstudiante::TIPO_REVISION_NOTA,
            'etiqueta' => 'Revisión de nota',
            'icono' => null,
        ],
        [
            'valor' => ReporteEstudiante::TIPO_SOLICITUD_PLAZO,
            'etiqueta' => 'Solicitud de plazo',
            'icono' => null,
        ],
        [
            'valor' => ReporteEstudiante::TIPO_PROBLEMA_TECNICO,
            'etiqueta' => 'Problema técnico',
            'icono' => null,
        ],
        [
            'valor' => ReporteEstudiante::TIPO_OTRO,
            'etiqueta' => 'Otro',
            'icono' => null,
        ],
    ];

    $filtrosOpciones = [
        ['clave' => 'todos', 'etiqueta' => 'Todos'],
        ['clave' => 'en_revision', 'etiqueta' => 'En revisión'],
        ['clave' => 'aprobados', 'etiqueta' => 'Aprobados'],
        ['clave' => 'respondidos', 'etiqueta' => 'Respondidos'],
    ];

    $soporteNombreSeleccionado = $soporte instanceof \Illuminate\Http\UploadedFile
        ? $soporte->getClientOriginalName()
        : null;
@endphp

<div class="mx-auto max-w-6xl space-y-6">

    {{-- BREADCRUMB Y ENCABEZADO --}}
    <div class="space-y-2">
        <nav aria-label="Ruta de navegación" class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
            <a href="{{ route('estudiante.dashboard') }}" class="font-medium transition hover:text-blue-600">
                Panel Estudiante
            </a>
            <span aria-hidden="true" class="text-slate-300">/</span>
            <span class="font-semibold text-slate-700">Reportes y Solicitudes</span>
        </nav>

        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                Reportes y Justificaciones
            </h1>
            <p class="mt-1 text-sm text-slate-500">
                Comunica inasistencias, adjunta soportes y haz seguimiento a tus solicitudes.
            </p>
        </div>
    </div>

    {{-- AVISO SI LA TABLA AÚN NO ESTÁ MIGRADA --}}
    @if (! $tablaDisponible)
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <p class="font-semibold">Migración pendiente en la base de datos</p>
            <p class="mt-0.5 text-xs text-amber-700">
                El envío y seguimiento de reportes estará disponible en cuanto se ejecute la migración de reportes de estudiantes.
            </p>
        </div>
    @endif

    {{-- MENSAJE DE ÉXITO --}}
    @if (session('mensaje'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
            {{ session('mensaje') }}
        </div>
    @endif

    @error('reporte')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
            {{ $message }}
        </div>
    @enderror

    {{-- GRILLA PRINCIPAL DE 2 COLUMNAS --}}
    <div class="grid gap-6 lg:grid-cols-12">

        {{-- COLUMNA IZQUIERDA: NUEVO REPORTE --}}
        <section class="lg:col-span-6">
            <form
                wire:submit.prevent="enviarReporte"
                class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
            >
                <div class="border-b border-slate-100 pb-4">
                    <h2 class="text-base font-bold text-slate-900">
                        Nuevo Reporte
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Completa los detalles de tu solicitud o excusa para el docente.
                    </p>
                </div>

                {{-- Dirigido a --}}
                <div class="space-y-2.5">
                    <label for="reporte-docente-select" class="block text-sm font-semibold text-slate-700">
                        Dirigido a
                    </label>

                    <select
                        id="reporte-docente-select"
                        wire:model="docenteId"
                        @disabled($enviarATodos || count($docentesOpciones) === 0)
                        class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-700 transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400"
                    >
                        @forelse ($docentesOpciones as $opcion)
                            <option value="{{ $opcion['id'] }}">{{ $opcion['label'] }}</option>
                        @empty
                            <option value="">No tienes docentes asignados</option>
                        @endforelse
                    </select>

                    <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-slate-600 select-none">
                        <input
                            type="checkbox"
                            wire:model.live="enviarATodos"
                            @disabled(count($docentesOpciones) === 0)
                            class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 disabled:opacity-50"
                        >
                        <span>Enviar a todos mis docentes</span>
                    </label>

                    @error('docenteId')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Tipo de reporte --}}
                <div class="space-y-2">
                    <p class="text-sm font-semibold text-slate-700">
                        Tipo de reporte
                    </p>

                    <div class="flex flex-wrap gap-2">
                        @foreach ($tiposOpciones as $tipoOpc)
                            @php
                                $activo = $tipo === $tipoOpc['valor'];
                            @endphp
                            <button
                                type="button"
                                wire:key="tipo-pill-{{ $tipoOpc['valor'] }}"
                                wire:click="seleccionarTipo('{{ $tipoOpc['valor'] }}')"
                                class="inline-flex items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition {{ $activo ? 'border-blue-600 bg-blue-600 text-white shadow-sm' : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300 hover:bg-slate-50' }}"
                            >
                                @if ($tipoOpc['icono'] === 'triangulo')
                                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                                    </svg>
                                @endif
                                <span>{{ $tipoOpc['etiqueta'] }}</span>
                            </button>
                        @endforeach
                    </div>

                    @error('tipo')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Fecha del evento / falta --}}
                <div class="space-y-1.5">
                    <label for="reporte-fecha-evento" class="block text-sm font-semibold text-slate-700">
                        Fecha del evento / falta
                    </label>
                    <input
                        id="reporte-fecha-evento"
                        type="date"
                        wire:model="fechaEvento"
                        class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                    >
                    @error('fechaEvento')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Mensaje para el docente --}}
                <div class="space-y-1.5">
                    <label for="reporte-mensaje" class="block text-sm font-semibold text-slate-700">
                        Mensaje para el docente
                    </label>
                    <textarea
                        id="reporte-mensaje"
                        rows="4"
                        wire:model="mensaje"
                        maxlength="2000"
                        placeholder="Buen día profesor, no podré asistir a la clase de hoy..."
                        class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-700 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                    ></textarea>
                    @error('mensaje')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Soporte (Imagen o Documento) --}}
                <div class="space-y-2">
                    <p class="text-sm font-semibold text-slate-700">
                        Soporte (Imagen o Documento)
                    </p>

                    <div
                        x-data="{ arrastrando: false }"
                        @dragover.prevent="arrastrando = true"
                        @dragleave.prevent="arrastrando = false"
                        @drop.prevent="
                            arrastrando = false;
                            const files = $event.dataTransfer?.files;
                            if (files && files.length) {
                                const input = document.getElementById('estudiante-soporte-input-{{ $soporteInputKey }}');
                                if (input) {
                                    input.files = files;
                                    input.dispatchEvent(new Event('change', { bubbles: true }));
                                }
                            }
                        "
                        :class="arrastrando ? 'border-blue-500 bg-blue-50/70' : 'border-slate-300 bg-slate-50/60 hover:border-blue-400 hover:bg-slate-50'"
                        class="rounded-xl border-2 border-dashed p-5 text-center transition"
                    >
                        <label
                            for="estudiante-soporte-input-{{ $soporteInputKey }}"
                            class="flex cursor-pointer flex-col items-center justify-center gap-1.5"
                        >
                            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0l-4 4m4-4l4 4M4 16.5v1.75A2.75 2.75 0 006.75 21h10.5A2.75 2.75 0 0020 18.25V16.5" />
                                </svg>
                            </span>
                            <span class="text-sm font-semibold text-slate-700">
                                Arrastra tus archivos o haz clic para subir
                            </span>
                            <span class="text-xs text-slate-400">
                                PDF, JPG, PNG, DOCX · Máx. 10 MB
                            </span>
                        </label>

                        <input
                            id="estudiante-soporte-input-{{ $soporteInputKey }}"
                            wire:key="soporte-input-{{ $soporteInputKey }}"
                            type="file"
                            wire:model="soporte"
                            accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                            class="sr-only"
                        >
                    </div>

                    <div wire:loading wire:target="soporte" class="text-xs font-medium text-blue-600">
                        Subiendo archivo...
                    </div>

                    @if ($soporteNombreSeleccionado !== null)
                        <div class="flex items-center justify-between gap-2 rounded-xl border border-blue-200 bg-blue-50/70 px-3 py-2 text-xs text-blue-800">
                            <div class="flex min-w-0 items-center gap-2">
                                <svg class="h-4 w-4 shrink-0 text-blue-600" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.44 11.05l-8.49 8.49a5.5 5.5 0 01-7.78-7.78l8.49-8.49a3.5 3.5 0 114.95 4.95l-8.49 8.49a1.5 1.5 0 01-2.12-2.12l7.78-7.78" />
                                </svg>
                                <span class="truncate font-semibold">{{ $soporteNombreSeleccionado }}</span>
                            </div>

                            <button
                                type="button"
                                wire:click="quitarSoporte"
                                title="Quitar archivo"
                                aria-label="Quitar archivo"
                                class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-sm font-bold text-blue-600 transition hover:bg-blue-100 hover:text-blue-900"
                            >
                                ×
                            </button>
                        </div>
                    @endif

                    @error('soporte')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Botón enviar --}}
                <div class="flex justify-end border-t border-slate-100 pt-4">
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        wire:target="enviarReporte,soporte"
                        @disabled(! $tablaDisponible)
                        class="inline-flex items-center justify-center rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="enviarReporte">Enviar reporte</span>
                        <span wire:loading wire:target="enviarReporte">Enviando...</span>
                    </button>
                </div>
            </form>
        </section>

        {{-- COLUMNA DERECHA: MIS REPORTES ENVIADOS Y RECIBIDOS DE DOCENTES --}}
        <section class="lg:col-span-6">
            <div class="space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">
                            {{ $vistaDerecha === 'recibidos' ? 'Recibidos de Docentes' : 'Mis Reportes Enviados' }}
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            {{ $vistaDerecha === 'recibidos' ? 'Reportes, alertas y felicitaciones emitidos por tus docentes.' : 'Revisa el estado y las respuestas de tus docentes.' }}
                        </p>
                    </div>

                    <div class="inline-flex rounded-xl border border-slate-200/80 bg-slate-100 p-1">
                        <button
                            type="button"
                            wire:key="est-tab-enviados"
                            wire:click="cambiarVistaDerecha('enviados')"
                            class="rounded-lg px-2.5 py-1.5 text-xs font-semibold transition {{ $vistaDerecha === 'enviados' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
                        >
                            Enviados ({{ count($reportesCargados) }})
                        </button>

                        <button
                            type="button"
                            wire:key="est-tab-recibidos"
                            wire:click="cambiarVistaDerecha('recibidos')"
                            class="rounded-lg px-2.5 py-1.5 text-xs font-semibold transition {{ $vistaDerecha === 'recibidos' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
                        >
                            Recibidos de Docentes ({{ count($reportesRecibidosDocentes) }})
                        </button>
                    </div>
                </div>

                @if ($vistaDerecha === 'enviados')
                    {{-- Filtros tipo pill con conteo --}}
                    <div class="flex flex-wrap gap-2">
                        @foreach ($filtrosOpciones as $filtroOpc)
                            @php
                                $claveFiltro = $filtroOpc['clave'];
                                $activoFiltro = $filtroEstado === $claveFiltro;
                                $conteoFiltro = $contadores[$claveFiltro] ?? 0;
                            @endphp
                            <button
                                type="button"
                                wire:key="filtro-est-rep-{{ $claveFiltro }}"
                                wire:click="cambiarFiltro('{{ $claveFiltro }}')"
                                class="rounded-full border px-3 py-1.5 text-xs font-semibold transition {{ $activoFiltro ? 'border-blue-600 bg-blue-600 text-white shadow-sm' : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-slate-300 hover:bg-slate-100' }}"
                            >
                                {{ $filtroOpc['etiqueta'] }} ({{ $conteoFiltro }})
                            </button>
                        @endforeach
                    </div>

                    {{-- Tarjetas de reportes enviados --}}
                    @if (count($reportesFiltrados) === 0)
                        <div class="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-6 py-12 text-center">
                            <p class="text-sm font-semibold text-slate-700">
                                No hay reportes en esta vista
                            </p>
                            <p class="mt-1 text-xs text-slate-400">
                                Cuando envíes una solicitud o justificación aparecerá aquí con su estado actualizado.
                            </p>
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach ($reportesFiltrados as $reporte)
                                @php
                                    $clasesBadge = ReportePresentacion::clasesBadgeEstado($reporte['estado']);
                                @endphp

                                <article
                                    wire:key="estudiante-reporte-card-{{ $reporte['id'] }}"
                                    class="space-y-3 rounded-xl border border-slate-200 bg-white p-4 transition hover:border-slate-300"
                                >
                                    <div class="flex flex-wrap items-start justify-between gap-2">
                                        <div class="min-w-0 flex-1">
                                            <h3 class="text-sm font-bold text-slate-900">
                                                {{ $reporte['titulo'] }}
                                            </h3>
                                            <p class="mt-0.5 text-xs text-slate-500">
                                                {{ $reporte['subtitulo'] }}
                                            </p>
                                        </div>

                                        <div class="flex shrink-0 items-center gap-2">
                                            @if ($reporte['fecha_corta'] !== '')
                                                <span class="text-xs font-medium text-slate-400">
                                                    {{ $reporte['fecha_corta'] }}
                                                </span>
                                            @endif

                                            <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold {{ $clasesBadge }}">
                                                {{ $reporte['estado_etiqueta'] }}
                                            </span>
                                        </div>
                                    </div>

                                    <p class="whitespace-pre-wrap text-sm leading-relaxed text-slate-600">{{ $reporte['mensaje'] }}</p>

                                    @if ($reporte['tiene_soporte'] && $reporte['soporte_nombre'])
                                        <div>
                                            <a
                                                href="{{ route('estudiante.reportes.soporte.ver', $reporte['id']) }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inline-flex max-w-full items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-700 transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700"
                                            >
                                                <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.44 11.05l-8.49 8.49a5.5 5.5 0 01-7.78-7.78l8.49-8.49a3.5 3.5 0 114.95 4.95l-8.49 8.49a1.5 1.5 0 01-2.12-2.12l7.78-7.78" />
                                                </svg>
                                                <span class="truncate">{{ $reporte['soporte_nombre'] }}</span>
                                                @if ($reporte['soporte_tamano'])
                                                    <span class="shrink-0 text-[11px] text-slate-400">({{ $reporte['soporte_tamano'] }})</span>
                                                @endif
                                            </a>
                                        </div>
                                    @endif

                                    @if ($reporte['respuesta_docente'] !== null)
                                        <div class="flex items-start gap-2.5 rounded-xl border border-slate-200/80 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-700">
                                            <svg class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16a1.5 1.5 0 011.5 1.5v9A1.5 1.5 0 0120 18H8l-4 3V7.5A1.5 1.5 0 015.5 6z" />
                                            </svg>
                                            <div class="min-w-0 flex-1">
                                                <p class="whitespace-pre-wrap leading-relaxed">
                                                    <span class="font-semibold text-slate-800">Respuesta:</span>
                                                    {{ $reporte['respuesta_docente'] }}
                                                </p>
                                            </div>
                                        </div>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    @endif

                @else
                    @if (! $tablaDocentesDisponible)
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
                            La recepción de reportes emitidos por docentes estará disponible cuando se ejecute la migración pendiente.
                        </div>
                    @elseif (count($reportesRecibidosDocentes) === 0)
                        <div class="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-6 py-12 text-center">
                            <p class="text-sm font-semibold text-slate-700">
                                No has recibido reportes de tus docentes
                            </p>
                            <p class="mt-1 text-xs text-slate-400">
                                Cuando un docente envíe un reporte individual o grupal a tu materia aparecerá en esta pestaña.
                            </p>
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach ($reportesRecibidosDocentes as $recibido)
                                @php
                                    $clasesTipoRec = ReportePresentacion::clasesBadgeTipoDocente($recibido['tipo']);
                                    $clasesDestRec = ReportePresentacion::clasesBadgeDestinatarioDocente($recibido['destinatario_tipo']);
                                @endphp

                                <article
                                    wire:key="estudiante-recibido-docente-{{ $recibido['id'] }}"
                                    class="space-y-3 rounded-xl border p-4 transition {{ $recibido['es_nuevo'] ? 'border-blue-200 bg-blue-50/20' : 'border-slate-200 bg-white hover:border-slate-300' }}"
                                >
                                    <div class="flex flex-wrap items-start justify-between gap-2">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold {{ $clasesTipoRec }}">
                                                    {{ $recibido['tipo_etiqueta'] }}
                                                </span>

                                                <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold {{ $clasesDestRec }}">
                                                    {{ $recibido['destinatario_etiqueta'] }}
                                                </span>

                                                @if ($recibido['es_nuevo'])
                                                    <span class="inline-flex items-center rounded-md border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700">
                                                        Nuevo
                                                    </span>
                                                @endif
                                            </div>

                                            <h3 class="mt-2 text-sm font-bold text-slate-900">
                                                {{ $recibido['docente_nombre'] }}
                                                <span class="mx-1 font-normal text-slate-400">·</span>
                                                <span class="font-semibold text-slate-700">{{ $recibido['grupo_label'] }}</span>
                                            </h3>
                                        </div>

                                        @if ($recibido['fecha_corta'] !== '')
                                            <span class="shrink-0 text-xs font-medium text-slate-400">
                                                {{ $recibido['fecha_corta'] }}
                                            </span>
                                        @endif
                                    </div>

                                    <p class="whitespace-pre-wrap text-sm leading-relaxed text-slate-600">{{ $recibido['mensaje'] }}</p>

                                    @if ($recibido['tiene_soporte'] && $recibido['soporte_nombre'])
                                        <div class="flex flex-wrap items-center gap-2">
                                            <div class="inline-flex max-w-full items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs text-slate-700">
                                                <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.44 11.05l-8.49 8.49a5.5 5.5 0 01-7.78-7.78l8.49-8.49a3.5 3.5 0 114.95 4.95l-8.49 8.49a1.5 1.5 0 01-2.12-2.12l7.78-7.78" />
                                                </svg>

                                                <a
                                                    href="{{ route('estudiante.reportes.docente.soporte.ver', $recibido['id']) }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="truncate font-medium text-slate-700 transition hover:text-blue-600"
                                                >
                                                    {{ $recibido['soporte_nombre'] }}
                                                </a>

                                                @if ($recibido['soporte_tamano'])
                                                    <span class="shrink-0 text-[11px] text-slate-400">({{ $recibido['soporte_tamano'] }})</span>
                                                @endif

                                                <a
                                                    href="{{ route('estudiante.reportes.docente.soporte.descargar', $recibido['id']) }}"
                                                    title="Descargar soporte"
                                                    aria-label="Descargar soporte"
                                                    class="ml-1 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded text-slate-400 transition hover:bg-slate-200/70 hover:text-blue-600"
                                                >
                                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v11m0 0l-4-4m4 4l4-4M4 17.5v1A2.5 2.5 0 006.5 21h11a2.5 2.5 0 002.5-2.5v-1" />
                                                    </svg>
                                                </a>
                                            </div>
                                        </div>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    @endif
                @endif
            </div>
        </section>

    </div>

</div>
