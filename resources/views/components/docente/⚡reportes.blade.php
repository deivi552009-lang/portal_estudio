@php
    use App\Models\ReporteDocente;
    use App\Models\ReporteEstudiante;
    use App\Support\ReportePresentacion;

    $filtrosRecibidos = [
        [
            'clave' => 'todos',
            'etiqueta' => 'Todos',
        ],
        [
            'clave' => ReporteEstudiante::ESTADO_EN_REVISION,
            'etiqueta' => 'Pendientes ('.($contadores[ReporteEstudiante::ESTADO_EN_REVISION] ?? 0).')',
        ],
        [
            'clave' => 'inasistencia',
            'etiqueta' => 'Inasistencias',
        ],
        [
            'clave' => ReporteEstudiante::ESTADO_APROBADO,
            'etiqueta' => 'Aprobados',
        ],
    ];

    if (($contadores[ReporteEstudiante::ESTADO_RECHAZADO] ?? 0) > 0 || $filtroEstado === ReporteEstudiante::ESTADO_RECHAZADO) {
        $filtrosRecibidos[] = [
            'clave' => ReporteEstudiante::ESTADO_RECHAZADO,
            'etiqueta' => 'No autorizados ('.($contadores[ReporteEstudiante::ESTADO_RECHAZADO] ?? 0).')',
        ];
    }

    if (($contadores[ReporteEstudiante::ESTADO_RESPONDIDO] ?? 0) > 0 || $filtroEstado === ReporteEstudiante::ESTADO_RESPONDIDO) {
        $filtrosRecibidos[] = [
            'clave' => ReporteEstudiante::ESTADO_RESPONDIDO,
            'etiqueta' => 'Respondidos ('.($contadores[ReporteEstudiante::ESTADO_RESPONDIDO] ?? 0).')',
        ];
    }

    $filtrosEnviadosOpciones = [
        ['clave' => 'todos', 'etiqueta' => 'Todos'],
        ['clave' => ReporteDocente::DESTINATARIO_GRUPO, 'etiqueta' => 'Por Grupo'],
        ['clave' => ReporteDocente::DESTINATARIO_INDIVIDUAL, 'etiqueta' => 'Individual'],
        ['clave' => ReporteDocente::DESTINATARIO_ADMINISTRACION, 'etiqueta' => 'Administración'],
    ];

    $destinatariosOpciones = [
        ['valor' => ReporteDocente::DESTINATARIO_GRUPO, 'etiqueta' => 'Por Grupo'],
        ['valor' => ReporteDocente::DESTINATARIO_INDIVIDUAL, 'etiqueta' => 'Individual'],
        ['valor' => ReporteDocente::DESTINATARIO_ADMINISTRACION, 'etiqueta' => 'Administración'],
    ];

    $tiposDocenteOpciones = [
        ['valor' => ReporteDocente::TIPO_ALERTA_ACADEMICA, 'etiqueta' => 'Alerta académica', 'icono' => 'triangulo'],
        ['valor' => ReporteDocente::TIPO_INASISTENCIA, 'etiqueta' => 'Inasistencia', 'icono' => null],
        ['valor' => ReporteDocente::TIPO_FELICITACION, 'etiqueta' => 'Felicitación', 'icono' => null],
        ['valor' => ReporteDocente::TIPO_INFORME_ADMINISTRATIVO, 'etiqueta' => 'Informe administrativo', 'icono' => null],
    ];

    $nuevoSoporteNombre = $nuevoSoporte instanceof \Illuminate\Http\UploadedFile
        ? $nuevoSoporte->getClientOriginalName()
        : null;
@endphp

<div class="mx-auto max-w-7xl space-y-6">

    {{-- BREADCRUMB Y ENCABEZADO --}}
    <div class="space-y-4">
        <nav aria-label="Ruta de navegación" class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
            <a href="{{ route('docente.dashboard') }}" class="font-medium transition hover:text-blue-600">
                Panel Docente
            </a>
            <span aria-hidden="true" class="text-slate-300">/</span>
            <span class="font-semibold text-slate-700">Centro de Reportes</span>
        </nav>

        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                Centro de Reportes
            </h1>
            <p class="mt-1 text-sm text-slate-500">
                Revisa solicitudes de estudiantes y envía reportes a grupos, alumnos o administración.
            </p>
        </div>

        <div class="space-y-3">
            @include('components.docente.partials.filtro-periodo')
            @include('components.docente.partials.banner-solo-lectura', ['detalle' => 'Este ciclo está cerrado. Puedes consultar el historial de reportes y soportes, pero no crear, responder, aprobar ni rechazar reportes.'])
        </div>

        @error('periodo')
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800">
                {{ $message }}
            </div>
        @enderror

        {{-- BARRA SEGMENTADA SUPERIOR --}}
        <div class="inline-flex max-w-full flex-wrap items-center gap-1 rounded-xl border border-slate-200/80 bg-slate-100 p-1">
            <button
                type="button"
                wire:key="tab-centro-recibidos"
                wire:click="cambiarTab('recibidos')"
                class="rounded-lg px-3.5 py-2 text-xs font-semibold transition sm:text-sm {{ $tabActiva === 'recibidos' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
            >
                Recibidos de Estudiantes ({{ $contadoresTabs['recibidos'] }})
            </button>

            <button
                type="button"
                wire:key="tab-centro-enviados"
                wire:click="cambiarTab('enviados')"
                class="rounded-lg px-3.5 py-2 text-xs font-semibold transition sm:text-sm {{ $tabActiva === 'enviados' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
            >
                Enviados por mí ({{ $contadoresTabs['enviados'] }})
            </button>

            <button
                type="button"
                wire:key="tab-centro-administracion"
                wire:click="cambiarTab('administracion')"
                class="rounded-lg px-3.5 py-2 text-xs font-semibold transition sm:text-sm {{ $tabActiva === 'administracion' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
            >
                Administración ({{ $contadoresTabs['administracion'] }})
            </button>
        </div>
    </div>

    {{-- AVISO SI ALGUNA TABLA AÚN NO ESTÁ MIGRADA --}}
    @if (! $tablaDisponible || ! $tablaDocentesDisponible)
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <p class="font-semibold">Migración pendiente en la base de datos</p>
            <p class="mt-0.5 text-xs text-amber-700">
                @if (! $tablaDisponible && ! $tablaDocentesDisponible)
                    El Centro de Reportes requiere ejecutar las migraciones de reportes de estudiantes y reportes docentes para habilitar todas sus funciones.
                @elseif (! $tablaDisponible)
                    La bandeja de reportes recibidos de estudiantes estará disponible cuando se ejecute su migración pendiente.
                @else
                    El envío e historial de reportes emitidos por el docente estará disponible cuando se ejecute su migración pendiente.
                @endif
            </p>
        </div>
    @endif

    {{-- MENSAJES Y ERRORES GENERALES --}}
    @if (session('mensaje'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
            {{ session('mensaje') }}
        </div>
    @endif

    @error('grupoFiltro')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
            {{ $message }}
        </div>
    @enderror

    @error('reporte')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
            {{ $message }}
        </div>
    @enderror

    @error('decision')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
            {{ $message }}
        </div>
    @enderror

    @error('nuevoReporte')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
            {{ $message }}
        </div>
    @enderror

    {{-- GRID PRINCIPAL DE 2 COLUMNAS --}}
    <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-12">

        {{-- COLUMNA IZQUIERDA (7): BANDEJA ACTIVA --}}
        <section class="xl:col-span-7">

            @if ($tabActiva === 'recibidos')
                <div class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    {{-- Cabecera + selector discreto de grupo --}}
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-base font-bold text-slate-900">
                            Reportes Recibidos
                        </h2>

                        <div class="flex items-center gap-2">
                            <label for="filtro-grupo-reportes" class="sr-only">
                                Filtrar por grupo
                            </label>
                            <select
                                id="filtro-grupo-reportes"
                                wire:model.live="grupoFiltroId"
                                class="rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-1.5 text-xs font-medium text-slate-700 transition focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-100"
                            >
                                <option value="">Todos los grupos</option>
                                @foreach ($gruposOpciones as $grupoOpc)
                                    <option value="{{ $grupoOpc['id'] }}">{{ $grupoOpc['nombre_corto'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    {{-- Pills de filtro --}}
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach ($filtrosRecibidos as $filtroOpc)
                            @php
                                $claveFiltro = $filtroOpc['clave'];
                                $activoFiltro = $filtroEstado === $claveFiltro;
                            @endphp
                            <button
                                type="button"
                                wire:key="tab-doc-rep-{{ $claveFiltro }}"
                                wire:click="cambiarFiltroEstado('{{ $claveFiltro }}')"
                                class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $activoFiltro ? 'border-slate-300 bg-white text-slate-900 shadow-sm ring-1 ring-slate-200' : 'border-transparent bg-slate-100 text-slate-600 hover:bg-slate-200/70 hover:text-slate-900' }}"
                            >
                                {{ $filtroOpc['etiqueta'] }}
                            </button>
                        @endforeach
                    </div>

                    {{-- Listado de tarjetas --}}
                    @if (count($reportesFiltrados) === 0)
                        <div class="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-5 py-12 text-center">
                            <p class="text-sm font-semibold text-slate-700">
                                No hay reportes en esta categoría
                            </p>
                            <p class="mt-1 text-xs text-slate-400">
                                Cambia de filtro o grupo para consultar otras solicitudes de tus estudiantes.
                            </p>
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach ($reportesFiltrados as $item)
                                @php
                                    $seleccionado = $reporteSeleccionadoId === $item['id'];
                                    $noLeido = $item['leido_docente_at'] === null;
                                    $esInasistencia = $item['tipo'] === ReporteEstudiante::TIPO_INASISTENCIA;
                                    $esPendiente = $item['estado'] === ReporteEstudiante::ESTADO_EN_REVISION;
                                    $clasesTipo = ReportePresentacion::clasesBadgeTipoEstudiante($item['tipo']);
                                    $clasesEstado = ReportePresentacion::clasesBadgeEstado($item['estado']);
                                    $mostrarInline = $seleccionado && $modoAccionInline !== null;
                                @endphp

                                <article
                                    wire:key="docente-reporte-item-{{ $item['id'] }}"
                                    wire:click="seleccionarReporte({{ $item['id'] }})"
                                    class="cursor-pointer space-y-2.5 rounded-xl border p-4 transition {{ $seleccionado ? 'border-blue-300 bg-blue-50/30 ring-1 ring-blue-100' : 'border-slate-200 bg-white hover:border-slate-300' }}"
                                >
                                    {{-- Fila superior: Estudiante • Materia + Fecha --}}
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="flex min-w-0 items-center gap-2">
                                            @if ($noLeido)
                                                <span class="h-2 w-2 shrink-0 rounded-full bg-blue-600" title="Sin leer"></span>
                                            @endif

                                            <h3 class="truncate text-sm font-bold text-slate-900">
                                                {{ $item['estudiante_nombre'] }}
                                                <span class="mx-1 font-normal text-slate-400">•</span>
                                                <span class="font-semibold text-slate-800">{{ $item['materia_nombre'] }}</span>
                                            </h3>
                                        </div>

                                        <span class="shrink-0 text-xs font-medium text-slate-400">
                                            {{ $item['fecha_corta'] }}
                                        </span>
                                    </div>

                                    {{-- Badges --}}
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold {{ $clasesTipo }}">
                                            {{ $item['tipo_etiqueta'] }}
                                        </span>

                                        <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold {{ $clasesEstado }}">
                                            {{ $item['estado_etiqueta'] }}
                                        </span>

                                        @if ($item['enviado_a_todos'])
                                            <span class="inline-flex items-center rounded-md border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-medium text-blue-700">
                                                Enviado a todos
                                            </span>
                                        @endif
                                    </div>

                                    {{-- Mensaje del estudiante --}}
                                    <p class="whitespace-pre-wrap text-sm leading-relaxed text-slate-600">{{ $item['mensaje'] }}</p>

                                    {{-- Chip de soporte --}}
                                    @if ($item['tiene_soporte'])
                                        <div @click.stop class="flex flex-wrap items-center gap-1.5">
                                            <div class="inline-flex max-w-full items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs text-slate-700 shadow-sm">
                                                <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.44 11.05l-8.49 8.49a5.5 5.5 0 01-7.78-7.78l8.49-8.49a3.5 3.5 0 114.95 4.95l-8.49 8.49a1.5 1.5 0 01-2.12-2.12l7.78-7.78" />
                                                </svg>

                                                <a
                                                    href="{{ route('docente.reportes.soporte.ver', $item['id']) }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="truncate font-medium text-slate-700 transition hover:text-blue-600"
                                                    title="Ver soporte"
                                                >
                                                    {{ $item['soporte_nombre'] ?? 'soporte_adjunto' }}
                                                </a>

                                                @if ($item['soporte_tamano'])
                                                    <span class="shrink-0 text-[11px] text-slate-400">({{ $item['soporte_tamano'] }})</span>
                                                @endif

                                                <a
                                                    href="{{ route('docente.reportes.soporte.descargar', $item['id']) }}"
                                                    title="Descargar soporte"
                                                    aria-label="Descargar soporte"
                                                    class="ml-1 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded text-slate-400 transition hover:bg-slate-100 hover:text-blue-600"
                                                >
                                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v11m0 0l-4-4m4 4l4-4M4 17.5v1A2.5 2.5 0 006.5 21h11a2.5 2.5 0 002.5-2.5v-1" />
                                                    </svg>
                                                </a>
                                            </div>
                                        </div>
                                    @endif

                                    {{-- Respuesta registrada (cuando ya fue gestionado) --}}
                                    @if (! $esPendiente && $item['respuesta_docente'] !== null)
                                        <div class="rounded-lg border border-slate-200/80 bg-slate-50/90 px-3 py-2 text-xs text-slate-600">
                                            <p class="whitespace-pre-wrap leading-relaxed">
                                                <span class="font-semibold text-slate-700">Respuesta:</span>
                                                {{ $item['respuesta_docente'] }}
                                            </p>
                                            @if ($item['respondido_at_texto'])
                                                <p class="mt-0.5 text-[11px] text-slate-400">
                                                    Respondido el {{ $item['respondido_at_texto'] }}
                                                </p>
                                            @endif
                                        </div>
                                    @endif

                                    {{-- Botones de acción inline cuando está en revisión --}}
                                    @if ($esPendiente && ! $periodoSoloLectura)
                                        <div @click.stop class="flex flex-wrap items-center justify-end gap-2 pt-1">
                                            @if ($esInasistencia)
                                                <button
                                                    type="button"
                                                    wire:click.stop="autorizarInasistencia({{ $item['id'] }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="autorizarInasistencia,noAutorizarInasistencia,enviarRespuesta"
                                                    @disabled(! $tablaDisponible)
                                                    class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                                                >
                                                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                    <span>Aprobar (Marcar Excusa)</span>
                                                </button>
                                            @endif

                                            <button
                                                type="button"
                                                wire:click.stop="abrirAccionInline({{ $item['id'] }}, 'responder')"
                                                @disabled(! $tablaDisponible)
                                                class="inline-flex items-center justify-center rounded-lg border border-slate-200 bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-200 disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                Responder
                                            </button>

                                            <button
                                                type="button"
                                                wire:click.stop="abrirAccionInline({{ $item['id'] }}, 'rechazar')"
                                                @disabled(! $tablaDisponible)
                                                class="inline-flex items-center justify-center rounded-lg border border-red-200/80 bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-700 transition hover:bg-red-100 disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                Rechazar
                                            </button>
                                        </div>
                                    @endif

                                    {{-- Formulario inline al pulsar Responder o Rechazar --}}
                                    @if ($mostrarInline && ! $periodoSoloLectura)
                                        <div
                                            @click.stop
                                            class="mt-2 space-y-2.5 rounded-xl border border-slate-200 bg-white p-3.5 shadow-sm"
                                        >
                                            <label
                                                for="inline-respuesta-{{ $item['id'] }}"
                                                class="block text-xs font-semibold text-slate-700"
                                            >
                                                {{ $modoAccionInline === 'rechazar' ? 'Motivo del rechazo (obligatorio)' : 'Respuesta para el estudiante' }}
                                            </label>

                                            <textarea
                                                id="inline-respuesta-{{ $item['id'] }}"
                                                rows="3"
                                                wire:model="respuestaTexto"
                                                maxlength="2000"
                                                placeholder="{{ $modoAccionInline === 'rechazar' ? 'Explica brevemente por qué no se autoriza esta solicitud...' : 'Escribe la respuesta o aclaración para el estudiante...' }}"
                                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-700 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100 sm:text-sm"
                                            ></textarea>

                                            @error('respuestaTexto')
                                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                                            @enderror

                                            <div class="flex flex-wrap items-center justify-end gap-2">
                                                <button
                                                    type="button"
                                                    wire:click.stop="cancelarAccionInline"
                                                    class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50"
                                                >
                                                    Cancelar
                                                </button>

                                                @if ($modoAccionInline === 'rechazar')
                                                    @if ($esInasistencia)
                                                        <button
                                                            type="button"
                                                            wire:click.stop="noAutorizarInasistencia({{ $item['id'] }})"
                                                            wire:loading.attr="disabled"
                                                            wire:target="noAutorizarInasistencia,enviarRespuesta"
                                                            class="rounded-lg bg-red-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-red-700 disabled:opacity-50"
                                                        >
                                                            Confirmar rechazo
                                                        </button>
                                                    @else
                                                        <button
                                                            type="button"
                                                            wire:click.stop="enviarRespuesta('rechazar', {{ $item['id'] }})"
                                                            wire:loading.attr="disabled"
                                                            wire:target="noAutorizarInasistencia,enviarRespuesta"
                                                            class="rounded-lg bg-red-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-red-700 disabled:opacity-50"
                                                        >
                                                            Confirmar rechazo
                                                        </button>
                                                    @endif
                                                @else
                                                    <button
                                                        type="button"
                                                        wire:click.stop="enviarRespuesta('responder', {{ $item['id'] }})"
                                                        wire:loading.attr="disabled"
                                                        wire:target="enviarRespuesta"
                                                        class="rounded-lg bg-blue-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:opacity-50"
                                                    >
                                                        Enviar respuesta
                                                    </button>
                                                @endif
                                            </div>
                                        </div>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    @endif
                </div>

            @elseif ($tabActiva === 'enviados')
                <div class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-base font-bold text-slate-900">
                            Reportes Enviados por mí
                        </h2>
                    </div>

                    {{-- Pills de filtro de enviados --}}
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach ($filtrosEnviadosOpciones as $filtroEnv)
                            @php
                                $claveEnv = $filtroEnv['clave'];
                                $activoEnv = $filtroEnviados === $claveEnv;
                                $conteoEnv = $contadoresEnviados[$claveEnv] ?? 0;
                            @endphp
                            <button
                                type="button"
                                wire:key="filtro-doc-env-{{ $claveEnv }}"
                                wire:click="cambiarFiltroEnviados('{{ $claveEnv }}')"
                                class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $activoEnv ? 'border-slate-300 bg-white text-slate-900 shadow-sm ring-1 ring-slate-200' : 'border-transparent bg-slate-100 text-slate-600 hover:bg-slate-200/70 hover:text-slate-900' }}"
                            >
                                {{ $filtroEnv['etiqueta'] }} ({{ $conteoEnv }})
                            </button>
                        @endforeach
                    </div>

                    @if (count($enviadosFiltrados) === 0)
                        <div class="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-5 py-12 text-center">
                            <p class="text-sm font-semibold text-slate-700">
                                No hay reportes enviados en esta categoría
                            </p>
                            <p class="mt-1 text-xs text-slate-400">
                                Utiliza el formulario «Elaborar Nuevo Reporte» para enviar alertas, felicitaciones o informes.
                            </p>
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach ($enviadosFiltrados as $enviado)
                                @php
                                    $clasesTipoDoc = ReportePresentacion::clasesBadgeTipoDocente($enviado['tipo']);
                                    $clasesDestDoc = ReportePresentacion::clasesBadgeDestinatarioDocente($enviado['destinatario_tipo']);
                                @endphp

                                <article
                                    wire:key="docente-enviado-item-{{ $enviado['id'] }}"
                                    class="space-y-2.5 rounded-xl border border-slate-200 bg-white p-4 transition hover:border-slate-300"
                                >
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <h3 class="truncate text-sm font-bold text-slate-900">
                                                {{ $enviado['destinatario_nombre'] }}
                                            </h3>
                                            <p class="mt-0.5 text-xs text-slate-500">
                                                {{ $enviado['subtitulo_destino'] }}
                                            </p>
                                        </div>

                                        <span class="shrink-0 text-xs font-medium text-slate-400">
                                            {{ $enviado['fecha_corta'] }}
                                        </span>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold {{ $clasesTipoDoc }}">
                                            {{ $enviado['tipo_etiqueta'] }}
                                        </span>

                                        <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold {{ $clasesDestDoc }}">
                                            {{ $enviado['destinatario_etiqueta'] }}
                                        </span>

                                        @if ($enviado['copia_administracion'] && $enviado['destinatario_tipo'] !== ReporteDocente::DESTINATARIO_ADMINISTRACION)
                                            <span class="inline-flex items-center rounded-md border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-700">
                                                Copia a Administración
                                            </span>
                                        @endif
                                    </div>

                                    <p class="whitespace-pre-wrap text-sm leading-relaxed text-slate-600">{{ $enviado['mensaje'] }}</p>

                                    @if ($enviado['tiene_soporte'])
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <div class="inline-flex max-w-full items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs text-slate-700">
                                                <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.44 11.05l-8.49 8.49a5.5 5.5 0 01-7.78-7.78l8.49-8.49a3.5 3.5 0 114.95 4.95l-8.49 8.49a1.5 1.5 0 01-2.12-2.12l7.78-7.78" />
                                                </svg>

                                                <a
                                                    href="{{ route('docente.reportes.docente.soporte.ver', $enviado['id']) }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="truncate font-medium text-slate-700 transition hover:text-blue-600"
                                                >
                                                    {{ $enviado['soporte_nombre'] ?? 'soporte_adjunto' }}
                                                </a>

                                                @if ($enviado['soporte_tamano'])
                                                    <span class="shrink-0 text-[11px] text-slate-400">({{ $enviado['soporte_tamano'] }})</span>
                                                @endif

                                                <a
                                                    href="{{ route('docente.reportes.docente.soporte.descargar', $enviado['id']) }}"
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

                                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2 text-[11px] text-slate-400">
                                        <span class="font-medium text-slate-500">{{ $enviado['estado_lectura_texto'] }}</span>
                                        <span>{{ $enviado['fecha_hora_texto'] }}</span>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    @endif
                </div>

            @else
                <div class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">
                            Reportes a Administración
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Reportes enviados directamente a Coordinación / Administración y envíos marcados con copia administrativa.
                        </p>
                    </div>

                    @if (count($reportesAdministracion) === 0)
                        <div class="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-5 py-12 text-center">
                            <p class="text-sm font-semibold text-slate-700">
                                Aún no has enviado reportes a Administración
                            </p>
                            <p class="mt-1 text-xs text-slate-400">
                                Selecciona «Administración» o marca «Enviar copia a Administración» al redactar un reporte.
                            </p>
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach ($reportesAdministracion as $adminItem)
                                @php
                                    $clasesTipoAdm = ReportePresentacion::clasesBadgeTipoDocente($adminItem['tipo']);
                                    $esDirectoAdm = $adminItem['destinatario_tipo'] === ReporteDocente::DESTINATARIO_ADMINISTRACION;
                                @endphp

                                <article
                                    wire:key="docente-admin-item-{{ $adminItem['id'] }}"
                                    class="space-y-2.5 rounded-xl border border-slate-200 bg-white p-4 transition hover:border-slate-300"
                                >
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold {{ $esDirectoAdm ? 'border-indigo-200 bg-indigo-50 text-indigo-700' : 'border-sky-200 bg-sky-50 text-sky-700' }}">
                                                {{ $esDirectoAdm ? 'Directo a Administración' : 'Copia a Administración' }}
                                            </span>

                                            <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold {{ $clasesTipoAdm }}">
                                                {{ $adminItem['tipo_etiqueta'] }}
                                            </span>
                                        </div>

                                        <span class="shrink-0 text-xs font-medium text-slate-400">
                                            {{ $adminItem['fecha_corta'] }}
                                        </span>
                                    </div>

                                    @if (! $esDirectoAdm)
                                        <p class="text-xs text-slate-500">
                                            Destinatario original ({{ $adminItem['destinatario_etiqueta'] }}):
                                            <span class="font-semibold text-slate-700">{{ $adminItem['destinatario_nombre'] }}</span>
                                            @if ($adminItem['subtitulo_destino'] !== '')
                                                · {{ $adminItem['subtitulo_destino'] }}
                                            @endif
                                        </p>
                                    @endif

                                    <p class="whitespace-pre-wrap text-sm leading-relaxed text-slate-600">{{ $adminItem['mensaje'] }}</p>

                                    @if ($adminItem['tiene_soporte'])
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <div class="inline-flex max-w-full items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs text-slate-700">
                                                <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.44 11.05l-8.49 8.49a5.5 5.5 0 01-7.78-7.78l8.49-8.49a3.5 3.5 0 114.95 4.95l-8.49 8.49a1.5 1.5 0 01-2.12-2.12l7.78-7.78" />
                                                </svg>

                                                <a
                                                    href="{{ route('docente.reportes.docente.soporte.ver', $adminItem['id']) }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="truncate font-medium text-slate-700 transition hover:text-blue-600"
                                                >
                                                    {{ $adminItem['soporte_nombre'] ?? 'soporte_adjunto' }}
                                                </a>

                                                @if ($adminItem['soporte_tamano'])
                                                    <span class="shrink-0 text-[11px] text-slate-400">({{ $adminItem['soporte_tamano'] }})</span>
                                                @endif

                                                <a
                                                    href="{{ route('docente.reportes.docente.soporte.descargar', $adminItem['id']) }}"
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

                                    <div class="flex justify-end border-t border-slate-100 pt-2 text-[11px] text-slate-400">
                                        <span>{{ $adminItem['fecha_hora_texto'] }}</span>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

        </section>

        {{-- COLUMNA DERECHA (5): ELABORAR NUEVO REPORTE --}}
        <section class="xl:col-span-5">
            <form
                wire:submit.prevent="enviarReporteDocente"
                class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 xl:sticky xl:top-24"
            >
                <div>
                    <h2 class="text-base font-bold text-slate-900">
                        Elaborar Nuevo Reporte
                    </h2>
                </div>

                <fieldset @disabled($periodoSoloLectura) class="space-y-4 disabled:opacity-60">

                {{-- Dirigido a --}}
                <div class="space-y-2">
                    <p class="text-xs font-semibold text-slate-700">
                        Dirigido a
                    </p>

                    <div class="grid grid-cols-3 rounded-xl bg-slate-100 p-1">
                        @foreach ($destinatariosOpciones as $destOpc)
                            @php
                                $activoDest = $destinatarioTipo === $destOpc['valor'];
                            @endphp
                            <button
                                type="button"
                                wire:key="doc-dest-btn-{{ $destOpc['valor'] }}"
                                wire:click="seleccionarDestinatarioTipo('{{ $destOpc['valor'] }}')"
                                class="rounded-lg px-2 py-2 text-xs font-semibold transition {{ $activoDest ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
                            >
                                {{ $destOpc['etiqueta'] }}
                            </button>
                        @endforeach
                    </div>

                    @error('destinatarioTipo')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Destinatario dinámico --}}
                <div class="space-y-1.5">
                    <p class="block text-xs font-semibold text-slate-700">
                        {{ $destinatarioTipo === ReporteDocente::DESTINATARIO_INDIVIDUAL ? 'Seleccionar estudiantes' : 'Destinatario' }}
                    </p>

                    @if ($destinatarioTipo === ReporteDocente::DESTINATARIO_GRUPO)
                        <div
                            wire:key="doc-dest-grupo-box"
                            x-data="{
                                esGrupoSeleccionado(valor) {
                                    return String(this.$wire.nuevoGrupoId ?? '') === String(valor);
                                },
                            }"
                            class="space-y-2 rounded-2xl border border-slate-200 bg-slate-50/60 p-3"
                        >
                            @if (count($gruposOpciones) === 0)
                                <div class="rounded-xl border border-dashed border-slate-200 bg-white px-3 py-5 text-center text-xs text-slate-500">
                                    No tienes grupos creados
                                </div>
                            @else
                                @php
                                    $totalGruposOpc = count($gruposOpciones);
                                    $totalEstudiantesOpc = count($estudiantesOpciones);
                                @endphp

                                {{-- Opción destacada: Todos --}}
                                <label
                                    wire:key="doc-rep-grupo-todos"
                                    :class="esGrupoSeleccionado('todos')
                                        ? 'border-blue-300 bg-blue-50/80 ring-1 ring-blue-100'
                                        : 'border-slate-200/80 bg-white hover:border-slate-300 hover:bg-slate-50/70'"
                                    class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border px-3 py-2.5 transition"
                                >
                                    <input
                                        type="radio"
                                        name="nuevoGrupoId"
                                        wire:model="nuevoGrupoId"
                                        value="todos"
                                        class="sr-only"
                                    >

                                    <div class="flex min-w-0 items-center gap-2.5">
                                        <div
                                            :class="esGrupoSeleccionado('todos')
                                                ? 'bg-blue-600 text-white'
                                                : 'bg-blue-50 text-blue-600'"
                                            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg transition"
                                        >
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-1a4 4 0 00-5-3.87M9 20H4v-1a4 4 0 015-3.87m6-4a4 4 0 11-8 0 4 4 0 018 0zm6 3a3 3 0 11-6 0 3 3 0 016 0z" />
                                            </svg>
                                        </div>

                                        <div class="min-w-0">
                                            <p class="text-xs font-bold text-slate-900 sm:text-sm">Todos</p>
                                            <p class="truncate text-[11px] text-slate-500">
                                                Enviar a todos tus grupos ({{ $totalGruposOpc }} {{ $totalGruposOpc === 1 ? 'grupo' : 'grupos' }} · {{ $totalEstudiantesOpc }} {{ $totalEstudiantesOpc === 1 ? 'estudiante' : 'estudiantes' }})
                                            </p>
                                        </div>
                                    </div>

                                    <span
                                        :class="esGrupoSeleccionado('todos') ? 'border-blue-600 bg-blue-600' : 'border-slate-300 bg-white'"
                                        class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full border transition"
                                    >
                                        <span
                                            x-show="esGrupoSeleccionado('todos')"
                                            x-cloak
                                            class="h-1.5 w-1.5 rounded-full bg-white"
                                        ></span>
                                    </span>
                                </label>

                                {{-- Lista desplazable de grupos del docente --}}
                                <div class="max-h-56 space-y-1.5 overflow-y-auto pr-1">
                                    @foreach ($gruposOpciones as $grupoOpc)
                                        @php
                                            $valorGrupo = (string) $grupoOpc['id'];
                                        @endphp
                                        <label
                                            wire:key="doc-rep-grupo-{{ $valorGrupo }}"
                                            :class="esGrupoSeleccionado('{{ $valorGrupo }}')
                                                ? 'border-blue-300 bg-blue-50/80 ring-1 ring-blue-100'
                                                : 'border-slate-200/80 bg-white hover:border-slate-300 hover:bg-slate-50/70'"
                                            class="flex cursor-pointer items-center justify-between gap-2.5 rounded-xl border px-3 py-2 transition"
                                        >
                                            <input
                                                type="radio"
                                                name="nuevoGrupoId"
                                                wire:model="nuevoGrupoId"
                                                value="{{ $valorGrupo }}"
                                                class="sr-only"
                                            >

                                            <div class="flex min-w-0 items-center gap-2.5">
                                                <span
                                                    :class="esGrupoSeleccionado('{{ $valorGrupo }}') ? 'border-blue-600 bg-blue-600' : 'border-slate-300 bg-white'"
                                                    class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full border transition"
                                                >
                                                    <span
                                                        x-show="esGrupoSeleccionado('{{ $valorGrupo }}')"
                                                        x-cloak
                                                        class="h-1.5 w-1.5 rounded-full bg-white"
                                                    ></span>
                                                </span>

                                                <span class="truncate text-xs font-semibold text-slate-800 sm:text-sm">
                                                    {{ $grupoOpc['nombre_corto'] }}
                                                </span>
                                            </div>

                                            <span class="shrink-0 rounded-full border border-slate-200 bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                                                {{ $grupoOpc['total_estudiantes'] }} est.
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        @error('nuevoGrupoId')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                    @elseif ($destinatarioTipo === ReporteDocente::DESTINATARIO_INDIVIDUAL)
                        <div
                            wire:key="doc-dest-individual-box"
                            x-data="{
                                limite: 5,
                                busqueda: '',
                                items: @js(array_values(array_column($estudiantesOpciones, 'busqueda'))),
                                indicesVisibles() {
                                    const termino = this.busqueda.trim().toLowerCase();
                                    const indices = [];
                                    for (let i = 0; i < this.items.length; i++) {
                                        if (termino === '' || String(this.items[i] ?? '').includes(termino)) {
                                            indices.push(i);
                                        }
                                    }
                                    return indices;
                                },
                                esVisible(idx) {
                                    const pos = this.indicesVisibles().indexOf(idx);
                                    return pos >= 0 && pos < this.limite;
                                },
                                totalCoincidencias() {
                                    return this.indicesVisibles().length;
                                },
                                restantes() {
                                    return Math.max(0, this.totalCoincidencias() - this.limite);
                                },
                                estaSeleccionado(id) {
                                    const lista = this.$wire.nuevoEstudianteIds || [];
                                    const objetivo = String(id);
                                    return lista.some((item) => String(item) === objetivo);
                                },
                            }"
                            class="space-y-2.5 rounded-2xl border border-slate-200 bg-slate-50/60 p-3.5"
                        >
                            @if (count($estudiantesOpciones) === 0)
                                <div class="rounded-xl border border-dashed border-slate-200 bg-white px-3 py-5 text-center text-xs text-slate-500">
                                    No tienes estudiantes inscritos en tus grupos.
                                </div>
                            @else
                                {{-- Buscador integrado con lupa a la izquierda y botón × para limpiar --}}
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                        </svg>
                                    </span>

                                    <input
                                        type="text"
                                        x-model="busqueda"
                                        @input="limite = 5"
                                        placeholder="Buscar estudiante..."
                                        aria-label="Buscar estudiante"
                                        class="w-full rounded-xl border border-slate-200 bg-white py-2 pl-9 pr-8 text-xs text-slate-700 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100 sm:text-sm"
                                    >

                                    <button
                                        type="button"
                                        x-show="busqueda !== ''"
                                        x-cloak
                                        @click="busqueda = ''; limite = 5"
                                        aria-label="Limpiar búsqueda"
                                        title="Limpiar búsqueda"
                                        class="absolute inset-y-0 right-2 my-auto inline-flex h-6 w-6 items-center justify-center rounded-lg text-sm font-bold text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                    >
                                        ×
                                    </button>
                                </div>

                                {{-- Cabecera informativa con pill de seleccionados --}}
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="inline-flex items-center gap-1 rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-blue-700">
                                        <span x-text="($wire.nuevoEstudianteIds || []).length">0</span>
                                        <span>de {{ count($estudiantesOpciones) }} seleccionados</span>
                                    </span>

                                    <button
                                        type="button"
                                        x-show="($wire.nuevoEstudianteIds || []).length > 0"
                                        x-cloak
                                        @click="$wire.set('nuevoEstudianteIds', [], false)"
                                        class="text-[11px] font-semibold text-slate-500 transition hover:text-blue-600"
                                    >
                                        Limpiar selección
                                    </button>
                                </div>

                                {{-- Listado paginado de 5 en 5 --}}
                                <div class="max-h-[420px] space-y-1.5 overflow-y-auto pr-1">
                                    @foreach ($estudiantesOpciones as $idx => $estOpc)
                                        <label
                                            wire:key="doc-rep-est-{{ $estOpc['id'] }}"
                                            x-show="esVisible({{ $idx }})"
                                            @if ($idx >= 5) x-cloak @endif
                                            :class="estaSeleccionado('{{ $estOpc['id'] }}')
                                                ? 'border-blue-300 bg-blue-50/70 ring-1 ring-blue-100'
                                                : 'border-slate-200/80 bg-white hover:border-slate-300 hover:bg-slate-50/70'"
                                            class="flex cursor-pointer items-center justify-between gap-2.5 rounded-xl border px-3 py-2 transition"
                                        >
                                            <div class="flex min-w-0 items-center gap-2.5">
                                                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-[11px] font-bold text-white shadow-sm ring-2 ring-white {{ $estOpc['color_avatar'] }}">
                                                    {{ $estOpc['iniciales'] }}
                                                </div>
                                                <div class="min-w-0">
                                                    <p class="truncate text-xs font-bold text-slate-900 sm:text-sm">{{ $estOpc['nombre'] }}</p>
                                                    @if ($estOpc['email'] !== '')
                                                        <p class="truncate text-[11px] text-slate-500">{{ $estOpc['email'] }}</p>
                                                    @endif
                                                </div>
                                            </div>

                                            <input
                                                type="checkbox"
                                                wire:model="nuevoEstudianteIds"
                                                value="{{ $estOpc['id'] }}"
                                                class="h-4 w-4 shrink-0 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                            >
                                        </label>
                                    @endforeach
                                </div>

                                {{-- Estado vacío de búsqueda --}}
                                <div
                                    x-show="totalCoincidencias() === 0"
                                    x-cloak
                                    class="rounded-xl border border-dashed border-slate-200 bg-white px-3 py-4 text-center text-xs text-slate-500"
                                >
                                    No se encontraron estudiantes con ese criterio.
                                </div>

                                {{-- Paginación progresiva Ver más / Ver menos --}}
                                <div x-show="restantes() > 0" x-cloak class="flex justify-center pt-1">
                                    <button
                                        type="button"
                                        @click="limite += 5"
                                        class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3.5 py-1.5 text-xs font-semibold text-blue-600 shadow-sm transition hover:border-blue-300 hover:bg-blue-50/70"
                                    >
                                        <span>Ver más (<span x-text="restantes() === 1 ? '1 restante' : restantes() + ' restantes'"></span>)</span>
                                        <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>
                                </div>

                                <div x-show="limite > 5 && restantes() === 0" x-cloak class="flex justify-center pt-0.5">
                                    <button
                                        type="button"
                                        @click="limite = 5"
                                        class="text-[11px] font-semibold text-slate-500 transition hover:text-slate-800"
                                    >
                                        Ver menos
                                    </button>
                                </div>
                            @endif
                        </div>

                        @error('nuevoEstudianteIds')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                    @else
                        <div class="rounded-xl border border-indigo-200 bg-indigo-50/70 px-3.5 py-2.5">
                            <p class="text-sm font-semibold text-indigo-900">
                                Coordinación / Administración Académica
                            </p>
                            <p class="mt-0.5 text-xs text-indigo-700">
                                El reporte quedará registrado en la pestaña Administración para seguimiento institucional.
                            </p>
                        </div>
                    @endif
                </div>

                {{-- Tipo de reporte --}}
                <div class="space-y-2">
                    <p class="text-xs font-semibold text-slate-700">
                        Tipo de reporte
                    </p>

                    <div class="flex flex-wrap gap-2">
                        @foreach ($tiposDocenteOpciones as $tipoDocOpc)
                            @php
                                $activoTipoDoc = $nuevoTipo === $tipoDocOpc['valor'];
                            @endphp
                            <button
                                type="button"
                                wire:key="doc-nuevo-tipo-{{ $tipoDocOpc['valor'] }}"
                                wire:click="seleccionarNuevoTipo('{{ $tipoDocOpc['valor'] }}')"
                                class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-semibold transition {{ $activoTipoDoc ? 'border-blue-300 bg-blue-50 text-blue-700 ring-1 ring-blue-200' : 'border-slate-200 bg-slate-100/80 text-slate-600 hover:border-slate-300 hover:bg-slate-100 hover:text-slate-900' }}"
                            >
                                @if ($tipoDocOpc['icono'] === 'triangulo')
                                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                                    </svg>
                                @endif
                                <span>{{ $tipoDocOpc['etiqueta'] }}</span>
                            </button>
                        @endforeach
                    </div>

                    @error('nuevoTipo')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Mensaje del reporte --}}
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <label for="docente-nuevo-mensaje" class="block text-xs font-semibold text-slate-700">
                            Mensaje del reporte
                        </label>
                        <span class="text-[11px] text-slate-400">Máx. 2000</span>
                    </div>

                    <textarea
                        id="docente-nuevo-mensaje"
                        rows="4"
                        wire:model="nuevoMensaje"
                        maxlength="2000"
                        placeholder="Se registra alerta preventiva por inasistencias acumuladas y taller pendiente..."
                        class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-700 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                    ></textarea>

                    @error('nuevoMensaje')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Adjuntar soporte --}}
                <div class="space-y-2">
                    <p class="text-xs font-semibold text-slate-700">
                        Adjuntar soporte
                    </p>

                    <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50/60 px-4 py-3 text-center transition hover:border-blue-400 hover:bg-slate-50">
                        <label
                            for="docente-soporte-input-{{ $soporteDocenteInputKey }}"
                            class="flex cursor-pointer items-center justify-center gap-2 text-xs text-slate-600"
                        >
                            <svg class="h-4 w-4 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M12 12v6m0-6l-2.5 2.5M12 12l2.5 2.5" />
                            </svg>
                            <span>
                                <span class="font-semibold text-slate-700">Adjuntar soporte (PDF, imagen o documento)</span>
                                <span class="text-slate-400">· Opcional</span>
                            </span>
                        </label>

                        <input
                            id="docente-soporte-input-{{ $soporteDocenteInputKey }}"
                            wire:key="docente-soporte-input-{{ $soporteDocenteInputKey }}"
                            type="file"
                            wire:model="nuevoSoporte"
                            accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                            class="sr-only"
                        >
                    </div>

                    <div wire:loading wire:target="nuevoSoporte" class="text-xs font-medium text-blue-600">
                        Subiendo archivo de soporte...
                    </div>

                    @if ($nuevoSoporteNombre !== null)
                        <div class="flex items-center justify-between gap-2 rounded-xl border border-blue-200 bg-blue-50/70 px-3 py-2 text-xs text-blue-800">
                            <div class="flex min-w-0 items-center gap-2">
                                <svg class="h-4 w-4 shrink-0 text-blue-600" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.44 11.05l-8.49 8.49a5.5 5.5 0 01-7.78-7.78l8.49-8.49a3.5 3.5 0 114.95 4.95l-8.49 8.49a1.5 1.5 0 01-2.12-2.12l7.78-7.78" />
                                </svg>
                                <span class="truncate font-semibold">{{ $nuevoSoporteNombre }}</span>
                            </div>

                            <button
                                type="button"
                                wire:click="quitarSoporteDocente"
                                title="Quitar archivo"
                                aria-label="Quitar archivo"
                                class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-sm font-bold text-blue-600 transition hover:bg-blue-100 hover:text-blue-900"
                            >
                                ×
                            </button>
                        </div>
                    @endif

                    @error('nuevoSoporte')
                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Pie del formulario --}}
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
                    @if ($destinatarioTipo !== ReporteDocente::DESTINATARIO_ADMINISTRACION)
                        <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-slate-600 select-none">
                            <input
                                type="checkbox"
                                wire:model="enviarCopiaAdministracion"
                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                            >
                            <span>Enviar copia a Administración</span>
                        </label>
                    @else
                        <span class="text-xs font-medium text-indigo-600">
                            Envío directo a Administración
                        </span>
                    @endif

                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        wire:target="enviarReporteDocente,nuevoSoporte"
                        @disabled(! $tablaDocentesDisponible || $periodoSoloLectura)
                        class="inline-flex items-center justify-center rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="enviarReporteDocente">Enviar reporte</span>
                        <span wire:loading wire:target="enviarReporteDocente">Enviando...</span>
                    </button>
                </div>
                </fieldset>
            </form>
        </section>

    </div>

</div>
