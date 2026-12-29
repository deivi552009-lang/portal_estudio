@php
    use App\Models\DocenteEstudiante;
    use App\Models\EstudianteDocumento;
    use App\Models\EstudianteObservacion;
    use App\Support\CobrosPresentacion;
    use App\Support\EstudiantePresentacion;

    $enc = $perfil['encabezado'] ?? [];
    $info = $perfil['informacion_personal'] ?? [];
    $identidad = $info['identidad'] ?? [];
    $contacto = $info['contacto'] ?? [];
    $matricula = $info['matricula_programa'] ?? [];
    $residencia = $info['residencia'] ?? [];
    $emergencia = $info['emergencia_salud'] ?? [];
    $resumenRapido = $info['resumen_rapido'] ?? [];

    $notasResumen = $perfil['notas_calificaciones']['resumen'] ?? [];
    $periodosActivosLista = $perfil['notas_calificaciones']['periodos_activos_lista'] ?? [];
    $periodosCerradosLista = $perfil['notas_calificaciones']['periodos_cerrados_lista'] ?? [];
    $cursosPlanos = $perfil['notas_calificaciones']['cursos_diplomados_planos'] ?? [];
    $promHistorico = $notasResumen['promedio_historico'] ?? null;
    $estiloPromHist = EstudiantePresentacion::estiloPromedio($promHistorico);

    $estadoCuenta = $perfil['estado_cuenta'] ?? null;
    $docsLista = $perfil['documentos']['lista'] ?? [];
    $docsChecklist = $perfil['documentos']['checklist'] ?? [];
    $segConteos = $perfil['seguimiento']['conteos'] ?? ['todos' => 0, 'observacion' => 0, 'reporte_docente' => 0, 'reporte_estudiante' => 0];
    $tablas = $perfil['tablas_disponibles'] ?? [];
    $programasDisponibles = $perfil['programas_disponibles'] ?? [];
    $gruposDocente = $perfil['grupos_docente'] ?? [];

    $badgeMat = EstudiantePresentacion::badgeMatricula((string) ($enc['estado_matricula'] ?? DocenteEstudiante::ESTADO_SIN_MATRICULA));
    $badgeCuenta = EstudiantePresentacion::badgeEstadoCuenta((string) ($enc['estado_cuenta'] ?? 'en_espera'));
    $estiloProm = EstudiantePresentacion::estiloPromedio($notasResumen['promedio_general'] ?? null);
    $paleta = $enc['paleta'] ?? EstudiantePresentacion::colorTarjeta($estudianteId);
    $asistDesglose = $resumenRapido['asistencia_desglose'] ?? ['presente' => 0, 'tarde' => 0, 'excusa' => 0, 'ausente' => 0, 'total' => 0];
    $asistidas = (int) ($asistDesglose['presente'] ?? 0) + (int) ($asistDesglose['tarde'] ?? 0);
@endphp

<div class="mx-auto w-full min-w-0 max-w-7xl space-y-5">
    {{-- TOASTS GLOBALES --}}
    <x-toast-flash :mensaje="session('mensaje_perfil')" />
    <x-toast-flash :mensaje="session('error_perfil')" tipo="error" />

    {{-- BARRA SUPERIOR --}}
    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="flex flex-wrap items-center gap-3">
            <a
                href="{{ route('docente.estudiantes') }}"
                class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
            >
                <span aria-hidden="true">&larr;</span>
                <span>Volver a Estudiantes</span>
            </a>

            <h1 class="text-lg font-bold tracking-tight text-slate-900 sm:text-xl">
                Perfil del Estudiante: {{ $enc['nombre'] ?? 'Estudiante' }}
                <span class="font-medium text-slate-400">· ID: {{ $enc['codigo'] ?? '' }}</span>
            </h1>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                wire:click="cambiarTab('seguimiento')"
                class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 shadow-sm transition hover:border-blue-200 hover:bg-blue-50 hover:text-[#2563EB]"
            >
                <span>+ Registrar Observación</span>
            </button>

            <button
                type="button"
                wire:click="abrirModalEditarPerfil"
                class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
            >
                <svg class="h-3.5 w-3.5 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 4.5l3 3L8 19l-4 1 1-4L16.5 4.5z" />
                </svg>
                <span>Editar Perfil</span>
            </button>

            <a
                href="{{ route('docente.estudiantes.perfil.pdf', $estudianteId) }}"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-[#2563EB] px-3.5 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700"
            >
                <span>Descargar PDF</span>
            </a>
        </div>
    </div>

    {{-- HERO CARD --}}
    <section class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
        <div class="h-28 w-full {{ $paleta['banner'] }}"></div>

        <div class="px-6 pb-5">
            <div class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-end">
                    <div class="relative z-10 -mt-12 flex h-24 w-24 shrink-0 items-center justify-center rounded-full border-4 border-white text-3xl font-bold shadow-lg {{ $paleta['avatar'] }}">
                        {{ $enc['iniciales'] ?? 'ES' }}
                    </div>

                    <div class="pb-0.5">
                        <h2 class="text-2xl font-bold text-slate-900">{{ $enc['nombre'] ?? 'Estudiante' }}</h2>
                        <p class="mt-0.5 text-sm text-slate-500">
                            @if ($cobrosActivo && ! empty($enc['programa_nombre']))
                                {{ $enc['programa_nombre'] }} ·
                            @endif
                            @if (! empty($enc['semestre_etiqueta']))
                                {{ $enc['semestre_etiqueta'] }} ·
                            @endif
                            ID: {{ $enc['codigo'] ?? '' }}
                        </p>

                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            @if ($cobrosActivo)
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $badgeMat['clases'] }}">
                                    {{ $badgeMat['texto'] }}
                                </span>
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $badgeCuenta['clases'] }}">
                                    {{ $badgeCuenta['texto'] }}
                                </span>
                            @endif
                        </div>

                        <div class="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-600">
                            <span>{{ $enc['documento_formateado'] ?? 'Sin documento registrado' }}</span>
                            <span>Celular: {{ $enc['celular_formateado'] ?? 'Sin celular registrado' }}</span>
                            <span>{{ $enc['email'] ?? '' }}</span>
                        </div>
                    </div>
                </div>

                {{-- Botones rápidos del Hero --}}
                <div class="flex flex-wrap items-center gap-2 pb-1">
                    @if (! empty($enc['whatsapp_url']))
                        <a
                            href="{{ $enc['whatsapp_url'] }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-emerald-500 px-3.5 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-600"
                        >
                            WhatsApp
                        </a>
                    @endif

                    @if (! empty($enc['email']))
                        <a
                            href="mailto:{{ $enc['email'] }}"
                            class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-[#2563EB] px-3.5 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700"
                        >
                            Enviar Correo
                        </a>
                    @endif

                    <button
                        type="button"
                        wire:click="cambiarTab('seguimiento')"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Bitácora Docente
                    </button>

                    <a
                        href="{{ route('docente.estudiantes.perfil.pdf', $estudianteId) }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Ficha PDF
                    </a>
                </div>
            </div>
        </div>

        {{-- BARRA DE PESTAÑAS --}}
        <div class="flex gap-1 overflow-x-auto border-t border-slate-100 bg-slate-50/50 px-4">
            <button
                type="button"
                wire:click="cambiarTab('informacion')"
                class="whitespace-nowrap border-b-2 px-4 py-3 text-xs font-semibold transition {{ $tabActiva === 'informacion' ? 'border-[#2563EB] bg-blue-50/50 text-[#2563EB]' : 'border-transparent text-slate-500 hover:text-slate-800' }}"
            >
                Información Personal
            </button>

            <button
                type="button"
                wire:click="cambiarTab('notas')"
                class="whitespace-nowrap border-b-2 px-4 py-3 text-xs font-semibold transition {{ $tabActiva === 'notas' ? 'border-[#2563EB] bg-blue-50/50 text-[#2563EB]' : 'border-transparent text-slate-500 hover:text-slate-800' }}"
            >
                Notas y Calificaciones
            </button>

            @if ($cobrosActivo)
                <button
                    type="button"
                    wire:click="cambiarTab('cuenta')"
                    class="whitespace-nowrap border-b-2 px-4 py-3 text-xs font-semibold transition {{ $tabActiva === 'cuenta' ? 'border-[#2563EB] bg-blue-50/50 text-[#2563EB]' : 'border-transparent text-slate-500 hover:text-slate-800' }}"
                >
                    Estado de Cuenta
                </button>
            @endif

            <button
                type="button"
                wire:click="cambiarTab('documentos')"
                class="whitespace-nowrap border-b-2 px-4 py-3 text-xs font-semibold transition {{ $tabActiva === 'documentos' ? 'border-[#2563EB] bg-blue-50/50 text-[#2563EB]' : 'border-transparent text-slate-500 hover:text-slate-800' }}"
            >
                Documentos ({{ count($docsLista) }})
            </button>

            <button
                type="button"
                wire:click="cambiarTab('seguimiento')"
                class="whitespace-nowrap border-b-2 px-4 py-3 text-xs font-semibold transition {{ $tabActiva === 'seguimiento' ? 'border-[#2563EB] bg-blue-50/50 text-[#2563EB]' : 'border-transparent text-slate-500 hover:text-slate-800' }}"
            >
                Seguimiento ({{ $segConteos['todos'] }})
            </button>
        </div>
    </section>

    {{-- =========================================================
         TAB 1: INFORMACIÓN PERSONAL (Mosaico de 6 tarjetas)
    ========================================================== --}}
    @if ($tabActiva === 'informacion')
        @if (! ($tablas['datos_perfil'] ?? true))
            <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
                Ejecuta la migración <code class="rounded bg-amber-100 px-1 py-0.5">2026_12_29_000002_create_estudiante_perfil_completo_tables</code> para persistir los campos extendidos de perfil, documentos, paz y salvos y recibos consolidados.
            </div>
        @endif

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            {{-- Tarjeta 1: Datos de Identidad --}}
            <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                <div class="flex items-center gap-2 text-sm font-bold text-slate-900">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-blue-50 text-[#2563EB]">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="12" cy="8" r="3.5"/><path stroke-linecap="round" d="M5 20a7 7 0 0114 0"/></svg>
                    </span>
                    <span>Datos de Identidad</span>
                </div>
                <ul class="mt-4 space-y-2 text-xs text-slate-600">
                    <li><span class="text-slate-400">Nombre completo:</span> <strong class="text-slate-800">{{ $identidad['nombre_completo'] ?? '—' }}</strong></li>
                    <li><span class="text-slate-400">Tipo de documento:</span> <strong class="text-slate-800">{{ $identidad['tipo_documento_label'] ?? 'No registrado' }}</strong></li>
                    <li><span class="text-slate-400">Número:</span> <strong class="text-slate-800">{{ $identidad['documento_numero'] ?? 'No registrado' }}</strong></li>
                    <li><span class="text-slate-400">Fecha de nacimiento:</span> <strong class="text-slate-800">{{ $identidad['fecha_nacimiento_texto'] ?? 'No registrada' }}</strong></li>
                    <li><span class="text-slate-400">Lugar de nacimiento:</span> <strong class="text-slate-800">{{ $identidad['lugar_nacimiento'] ?? 'No registrado' }}</strong></li>
                    <li><span class="text-slate-400">Género:</span> <strong class="text-slate-800">{{ $identidad['genero'] ?? 'No registrado' }}</strong></li>
                    <li><span class="text-slate-400">Estado civil:</span> <strong class="text-slate-800">{{ $identidad['estado_civil'] ?? 'No registrado' }}</strong></li>
                    <li><span class="text-slate-400">Correo institucional:</span> <strong class="text-slate-800">{{ $identidad['correo_institucional'] ?? '—' }}</strong></li>
                </ul>
            </article>

            {{-- Tarjeta 2: Contacto y Comunicación --}}
            <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                <div class="flex items-center gap-2 text-sm font-bold text-slate-900">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72c.13.96.36 1.9.7 2.81a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0122 16.92z"/></svg>
                    </span>
                    <span>Contacto y Comunicación</span>
                </div>
                <ul class="mt-4 space-y-2 text-xs text-slate-600">
                    <li>
                        <span class="text-slate-400">Celular principal:</span>
                        <strong class="text-slate-800">{{ $contacto['celular_formateado'] ?? 'No registrado' }}</strong>
                        @if (! empty($contacto['whatsapp_url']))
                            <a href="{{ $contacto['whatsapp_url'] }}" target="_blank" rel="noopener noreferrer" class="ml-1 text-[11px] font-semibold text-emerald-600 hover:underline">WhatsApp</a>
                        @endif
                    </li>
                    <li><span class="text-slate-400">Celular secundario:</span> <strong class="text-slate-800">{{ $contacto['celular_secundario'] ?? 'No registrado' }}</strong></li>
                    <li><span class="text-slate-400">Teléfono fijo:</span> <strong class="text-slate-800">{{ $contacto['telefono_fijo'] ?? 'No registrado' }}</strong></li>
                    <li><span class="text-slate-400">Correo personal:</span> <strong class="text-slate-800">{{ $contacto['correo_personal'] ?? 'No registrado' }}</strong></li>
                    <li><span class="text-slate-400">Canal preferido:</span> <strong class="text-slate-800">{{ $contacto['canal_preferido'] ?? 'WhatsApp / Correo' }}</strong></li>
                </ul>
            </article>

            {{-- Tarjeta 3: Datos de Matrícula y Programa --}}
            <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                <div class="flex items-center gap-2 text-sm font-bold text-slate-900">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3L2 8l10 5 10-5-10-5z"/><path stroke-linecap="round" stroke-linejoin="round" d="M6 10.5V16c0 1.66 2.69 3 6 3s6-1.34 6-3v-5.5"/></svg>
                    </span>
                    <span>Datos de Matrícula y Programa</span>
                </div>
                <ul class="mt-4 space-y-2 text-xs text-slate-600">
                    @if ($cobrosActivo)
                        <li><span class="text-slate-400">Programa:</span> <strong class="text-slate-800">{{ $matricula['programa_nombre'] ?? 'Sin programa asignado' }}</strong></li>
                    @endif
                    <li><span class="text-slate-400">Énfasis / Modalidad:</span> <strong class="text-slate-800">{{ $matricula['enfasis'] ?? 'No definido' }}</strong></li>
                    <li><span class="text-slate-400">Semestre actual:</span> <strong class="text-slate-800">{{ $matricula['semestre_etiqueta'] ?? 'No definido' }}</strong></li>
                    <li><span class="text-slate-400">Jornada:</span> <strong class="text-slate-800">{{ $matricula['jornada'] ?? 'No definida' }}</strong></li>
                    @if ($cobrosActivo)
                        <li><span class="text-slate-400">Estado de matrícula:</span> <strong class="text-slate-800">{{ $badgeMat['texto'] }}</strong></li>
                    @endif
                    <li><span class="text-slate-400">Fecha de ingreso:</span> <strong class="text-slate-800">{{ $matricula['fecha_ingreso_texto'] ?? 'No registrada' }}</strong></li>
                    <li><span class="text-slate-400">Estado académico:</span> <strong class="text-slate-800">{{ $matricula['estado_academico'] ?? '—' }}</strong></li>
                    @if ($cobrosActivo)
                        <li><span class="text-slate-400">Beca / Convenio:</span> <strong class="text-slate-800">{{ $matricula['beca_convenio'] ?? 'Ninguna activa' }}</strong></li>
                    @endif
                </ul>
            </article>

            {{-- Tarjeta 4: Residencia y Ubicación --}}
            <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                <div class="flex items-center gap-2 text-sm font-bold text-slate-900">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6.5h-5V21H4a1 1 0 01-1-1v-9.5z"/></svg>
                    </span>
                    <span>Residencia y Ubicación</span>
                </div>
                <ul class="mt-4 space-y-2 text-xs text-slate-600">
                    <li><span class="text-slate-400">Dirección:</span> <strong class="text-slate-800">{{ $residencia['direccion'] ?? 'No registrada' }}</strong></li>
                    <li><span class="text-slate-400">Ciudad / Municipio:</span> <strong class="text-slate-800">{{ $residencia['ciudad'] ?? 'No registrada' }}</strong></li>
                    <li><span class="text-slate-400">Estrato socioeconómico:</span> <strong class="text-slate-800">{{ $residencia['estrato'] ?? 'No registrado' }}</strong></li>
                    <li><span class="text-slate-400">Tipo de vivienda:</span> <strong class="text-slate-800">{{ $residencia['tipo_vivienda'] ?? 'No registrado' }}</strong></li>
                    <li><span class="text-slate-400">Tiempo de residencia:</span> <strong class="text-slate-800">{{ $residencia['tiempo_residencia'] ?? 'No registrado' }}</strong></li>
                </ul>
            </article>

            {{-- Tarjeta 5: Contacto de Emergencia y Salud --}}
            <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                <div class="flex items-center gap-2 text-sm font-bold text-slate-900">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 2l7 4v6c0 5-3.5 9.5-7 10-3.5-.5-7-5-7-10V6l7-4z"/></svg>
                    </span>
                    <span>Contacto de Emergencia y Salud</span>
                </div>
                <ul class="mt-4 space-y-2 text-xs text-slate-600">
                    <li><span class="text-slate-400">Contacto principal:</span> <strong class="text-slate-800">{{ $emergencia['contacto_emergencia'] ?? 'No registrado' }}</strong></li>
                    <li><span class="text-slate-400">Celular emergencia:</span> <strong class="text-slate-800">{{ $emergencia['celular_emergencia'] ?? 'No registrado' }}</strong></li>
                    <li><span class="text-slate-400">Segundo contacto:</span> <strong class="text-slate-800">{{ $emergencia['segundo_contacto'] ?? 'No registrado' }}</strong></li>
                    <li><span class="text-slate-400">Grupo sanguíneo:</span> <strong class="text-slate-800">{{ $emergencia['grupo_sanguineo'] ?? 'No registrado' }}</strong></li>
                    <li><span class="text-slate-400">EPS / Afiliación:</span> <strong class="text-slate-800">{{ $emergencia['eps'] ?? 'No registrada' }}</strong></li>
                    <li><span class="text-slate-400">Alergias / Médica:</span> <strong class="text-slate-800">{{ $emergencia['alergias'] ?? 'Ninguna reportada' }}</strong></li>
                </ul>
            </article>

            {{-- Tarjeta 6: Resumen de Rendimiento Rápido --}}
            <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                <div class="flex items-center gap-2 text-sm font-bold text-slate-900">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-cyan-50 text-cyan-600">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 19h16M7 16v-5M12 16V8M17 16v-3"/></svg>
                    </span>
                    <span>Resumen de Rendimiento Rápido</span>
                </div>
                <ul class="mt-4 space-y-2.5 text-xs text-slate-600">
                    <li>
                        <span class="text-slate-400">Promedio académico:</span>
                        <span class="ml-1 inline-flex rounded-full px-2 py-0.5 font-bold {{ $estiloProm['pill_clase'] }}">{{ $estiloProm['texto'] }}</span>
                    </li>
                    <li>
                        <span class="text-slate-400">Asistencia general:</span>
                        <strong class="text-slate-800">
                            {{ $resumenRapido['asistencia_porcentaje'] !== null ? number_format($resumenRapido['asistencia_porcentaje'], 1, '.', '').'%' : '—' }}
                        </strong>
                        <span class="text-slate-400">({{ $asistidas }} asistidas, {{ (int) ($asistDesglose['excusa'] ?? 0) }} excusas)</span>
                    </li>
                    @if ($cobrosActivo)
                        <li>
                            <span class="text-slate-400">Estado financiero:</span>
                            <span class="ml-1 inline-flex rounded-full px-2 py-0.5 font-semibold {{ $badgeCuenta['clases'] }}">{{ $badgeCuenta['texto'] }}</span>
                        </li>
                    @endif
                    <li>
                        <span class="text-slate-400">Grupos activos:</span>
                        <strong class="text-slate-800">
                            {{ ! empty($resumenRapido['grupos_activos']) ? implode(', ', $resumenRapido['grupos_activos']) : 'Ninguno activo' }}
                        </strong>
                    </li>
                    <li><span class="text-slate-400">Última actualización:</span> <strong class="text-slate-800">{{ $resumenRapido['ultima_actualizacion'] ?? '—' }}</strong></li>
                </ul>
            </article>
        </div>
    @endif

    {{-- =========================================================
         TAB 2: NOTAS Y CALIFICACIONES
    ========================================================== --}}
    @if ($tabActiva === 'notas')
        <div class="space-y-5">
            {{-- Tarjeta superior resumen --}}
            <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ $notasResumen['subtitulo_tarjeta'] ?? '' }}</p>
                        <h3 class="mt-0.5 text-xl font-bold text-slate-900">{{ $notasResumen['titulo_tarjeta'] ?? '—' }}</h3>
                        <p class="mt-1 text-xs text-slate-500">Semestre / Ciclo actual: <strong class="text-slate-700">{{ $notasResumen['semestre_etiqueta'] ?? 'Sin ciclo activo' }}</strong></p>
                        @if (($notasResumen['promedio_general'] ?? null) === null && $promHistorico !== null)
                            <p class="mt-1 text-[11px] text-slate-500">
                                Promedio histórico (ciclos cerrados):
                                <strong class="{{ $estiloPromHist['texto_clase'] }}">{{ $estiloPromHist['texto'] }}</strong>
                            </p>
                        @endif
                    </div>

                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div class="rounded-xl border border-slate-100 bg-slate-50 px-4 py-2.5 text-center">
                            <p class="text-lg font-bold {{ $estiloProm['texto_clase'] }}">{{ $estiloProm['texto'] }}</p>
                            <p class="text-[11px] text-slate-500">Promedio</p>
                        </div>
                        <div class="rounded-xl border border-slate-100 bg-slate-50 px-4 py-2.5 text-center">
                            <p class="text-lg font-bold text-slate-900">
                                {{ $notasResumen['asistencia_porcentaje'] !== null ? number_format($notasResumen['asistencia_porcentaje'], 1, '.', '').'%' : '—' }}
                            </p>
                            <p class="text-[11px] text-slate-500">Asistencia</p>
                        </div>
                        <div class="rounded-xl border border-emerald-100 bg-emerald-50/70 px-4 py-2.5 text-center">
                            <p class="text-lg font-bold text-emerald-700">{{ $notasResumen['materias_aprobadas'] ?? 0 }}</p>
                            <p class="text-[11px] text-emerald-600">Aprobadas</p>
                        </div>
                        <div class="rounded-xl border border-blue-100 bg-blue-50/70 px-4 py-2.5 text-center">
                            <p class="text-lg font-bold text-[#2563EB]">{{ $notasResumen['materias_en_curso'] ?? 0 }}</p>
                            <p class="text-[11px] text-blue-600">En curso</p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Asignaturas en curso (ciclos activos, abiertas por defecto) --}}
            @if (count($periodosActivosLista) > 0)
                <div class="space-y-3" x-data="{ abiertos: { @foreach ($periodosActivosLista as $b) '{{ $b['clave'] }}': true, @endforeach } }">
                    <h4 class="text-sm font-bold text-slate-800">Asignaturas en curso</h4>

                    @foreach ($periodosActivosLista as $bloque)
                        @php
                            $claveB = $bloque['clave'];
                            $estPromB = EstudiantePresentacion::estiloPromedio($bloque['promedio_periodo'], (float) $bloque['nota_minima']);
                        @endphp
                        <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                            <button
                                type="button"
                                @click="abiertos['{{ $claveB }}'] = !abiertos['{{ $claveB }}']"
                                class="flex w-full items-center justify-between gap-3 px-5 py-3.5 text-left transition hover:bg-slate-50"
                            >
                                <div class="flex items-center gap-3">
                                    <span
                                        class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-blue-50 text-[#2563EB] transition-transform duration-200"
                                        :class="abiertos['{{ $claveB }}'] ? 'rotate-180' : ''"
                                    >
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                                    </span>
                                    <div>
                                        <p class="text-sm font-bold text-slate-900">{{ $bloque['etiqueta'] }}</p>
                                        <p class="text-[11px] text-slate-500">
                                            {{ count($bloque['materias']) }} {{ count($bloque['materias']) === 1 ? 'asignatura' : 'asignaturas' }} · En curso
                                        </p>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2">
                                    <span class="text-xs text-slate-500">Promedio:</span>
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-bold {{ $estPromB['pill_clase'] }}">{{ $estPromB['texto'] }}</span>
                                </div>
                            </button>

                            <div x-show="abiertos['{{ $claveB }}']" x-collapse class="border-t border-slate-100">
                                <div class="overflow-x-auto">
                                    <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                                        <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                                            <tr>
                                                <th class="px-5 py-2.5">Materia</th>
                                                <th class="px-4 py-2.5">Ciclo</th>
                                                <th class="px-4 py-2.5">Estado</th>
                                                <th class="px-4 py-2.5">Nota Final</th>
                                                <th class="px-5 py-2.5 text-right">Resultado</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            @foreach ($bloque['materias'] as $mat)
                                                @php
                                                    $estM = EstudiantePresentacion::estiloPromedio($mat['nota_final'], (float) $mat['nota_minima']);
                                                @endphp
                                                <tr class="hover:bg-slate-50/70">
                                                    <td class="px-5 py-3 font-semibold text-slate-900">{{ $mat['nombre'] }}</td>
                                                    <td class="px-4 py-3 text-slate-600">{{ $mat['ciclo_etiqueta'] }}</td>
                                                    <td class="px-4 py-3">
                                                        <span class="rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700">En curso</span>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span class="font-bold {{ $estM['texto_clase'] }}">{{ $estM['texto'] }}</span>
                                                    </td>
                                                    <td class="px-5 py-3 text-right">
                                                        @if ($mat['aprobada'] === true)
                                                            <span class="rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700">Aprobada</span>
                                                        @elseif ($mat['aprobada'] === false)
                                                            <span class="rounded-full border border-rose-200 bg-rose-50 px-2.5 py-0.5 text-[11px] font-semibold text-rose-700">Reprobada</span>
                                                        @else
                                                            <span class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[11px] font-semibold text-slate-500">Sin notas</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="rounded-2xl border border-dashed border-slate-200 bg-white px-6 py-8 text-center shadow-sm">
                    <p class="text-sm font-semibold text-slate-700">Sin asignaturas inscritas en el período activo</p>
                    <p class="mt-1 text-xs text-slate-500">Este estudiante no tiene asignaturas asignadas en el ciclo en curso.</p>
                </div>
            @endif

            {{-- Historial de ciclos anteriores cerrados (COLAPSADOS por defecto) --}}
            @if (count($periodosCerradosLista) > 0)
                <div class="space-y-3" x-data="{ abiertos: {} }">
                    <h4 class="text-sm font-bold text-slate-800">Historial de ciclos anteriores (cerrados)</h4>

                    @foreach ($periodosCerradosLista as $bloque)
                        @php
                            $claveB = $bloque['clave'];
                            $estPromB = EstudiantePresentacion::estiloPromedio($bloque['promedio_periodo'], (float) $bloque['nota_minima']);
                        @endphp
                        <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                            <button
                                type="button"
                                @click="abiertos['{{ $claveB }}'] = !abiertos['{{ $claveB }}']"
                                class="flex w-full items-center justify-between gap-3 px-5 py-3.5 text-left transition hover:bg-slate-50"
                            >
                                <div class="flex items-center gap-3">
                                    <span
                                        class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-slate-100 text-slate-600 transition-transform duration-200"
                                        :class="abiertos['{{ $claveB }}'] ? 'rotate-180' : ''"
                                    >
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                                    </span>
                                    <div>
                                        <p class="flex flex-wrap items-center gap-2 text-sm font-bold text-slate-900">
                                            <span>{{ $bloque['etiqueta'] }}</span>
                                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">Ciclo cerrado · Histórico</span>
                                        </p>
                                        <p class="text-[11px] text-slate-500">
                                            {{ count($bloque['materias']) }} {{ count($bloque['materias']) === 1 ? 'asignatura' : 'asignaturas' }} registradas
                                        </p>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2">
                                    <span class="text-xs text-slate-500">Promedio:</span>
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-bold {{ $estPromB['pill_clase'] }}">{{ $estPromB['texto'] }}</span>
                                </div>
                            </button>

                            <div x-show="abiertos['{{ $claveB }}']" x-cloak x-collapse class="border-t border-slate-100">
                                <div class="overflow-x-auto">
                                    <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                                        <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                                            <tr>
                                                <th class="px-5 py-2.5">Materia</th>
                                                <th class="px-4 py-2.5">Ciclo</th>
                                                <th class="px-4 py-2.5">Estado</th>
                                                <th class="px-4 py-2.5">Nota Final</th>
                                                <th class="px-5 py-2.5 text-right">Resultado</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            @foreach ($bloque['materias'] as $mat)
                                                @php
                                                    $estM = EstudiantePresentacion::estiloPromedio($mat['nota_final'], (float) $mat['nota_minima']);
                                                @endphp
                                                <tr class="hover:bg-slate-50/70">
                                                    <td class="px-5 py-3 font-semibold text-slate-900">{{ $mat['nombre'] }}</td>
                                                    <td class="px-4 py-3 text-slate-600">{{ $mat['ciclo_etiqueta'] }}</td>
                                                    <td class="px-4 py-3">
                                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">Finalizada</span>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span class="font-bold {{ $estM['texto_clase'] }}">{{ $estM['texto'] }}</span>
                                                    </td>
                                                    <td class="px-5 py-3 text-right">
                                                        @if ($mat['aprobada'] === true)
                                                            <span class="rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700">Aprobada</span>
                                                        @elseif ($mat['aprobada'] === false)
                                                            <span class="rounded-full border border-rose-200 bg-rose-50 px-2.5 py-0.5 text-[11px] font-semibold text-rose-700">Reprobada</span>
                                                        @else
                                                            <span class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[11px] font-semibold text-slate-500">Sin notas</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            {{-- Cursos cortos y Diplomados (SIN listas desplegables) --}}
            @if (count($cursosPlanos) > 0)
                <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-5 py-3.5">
                        <h4 class="text-sm font-bold text-slate-900">Cursos cortos y Diplomados</h4>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                            <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th class="px-5 py-2.5">Curso / Materia</th>
                                    <th class="px-4 py-2.5">Ciclo cursado</th>
                                    <th class="px-4 py-2.5">Nota Final</th>
                                    <th class="px-5 py-2.5 text-right">Resultado</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($cursosPlanos as $curso)
                                    @php
                                        $estC = EstudiantePresentacion::estiloPromedio($curso['nota_final'], (float) $curso['nota_minima']);
                                    @endphp
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="px-5 py-3 font-semibold text-slate-900">{{ $curso['nombre'] }}</td>
                                        <td class="px-4 py-3 text-slate-600">{{ $curso['ciclo_etiqueta'] }}</td>
                                        <td class="px-4 py-3 font-bold {{ $estC['texto_clase'] }}">{{ $estC['texto'] }}</td>
                                        <td class="px-5 py-3 text-right">
                                            @if ($curso['aprobada'] === true)
                                                <span class="rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700">Aprobada</span>
                                            @elseif ($curso['aprobada'] === false)
                                                <span class="rounded-full border border-rose-200 bg-rose-50 px-2.5 py-0.5 text-[11px] font-semibold text-rose-700">Reprobada</span>
                                            @else
                                                <span class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[11px] font-semibold text-slate-500">En curso</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if (count($periodosActivosLista) === 0 && count($periodosCerradosLista) === 0 && count($cursosPlanos) === 0)
                <div class="rounded-2xl border border-slate-200 bg-white px-6 py-12 text-center text-sm text-slate-500 shadow-sm">
                    Este estudiante aún no tiene asignaturas ni cursos registrados contigo.
                </div>
            @endif
        </div>
    @endif

    {{-- =========================================================
         TAB 3: ESTADO DE CUENTA (SOLO SI COBROS Y PAGOS ACTIVO)
    ========================================================== --}}
    @if ($tabActiva === 'cuenta' && $cobrosActivo && is_array($estadoCuenta))
        @php
            $ecResumen = $estadoCuenta['resumen'] ?? [];
            $ecPagos = $estadoCuenta['pagos'] ?? [];
            $ecCobros = $estadoCuenta['cobros'] ?? [];
            $ecPazSalvos = $estadoCuenta['paz_salvos'] ?? [];
            $ecRecibosCon = $estadoCuenta['recibos_consolidados'] ?? [];
        @endphp
        <div class="space-y-5">
            {{-- KPIs y botones principales --}}
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="grid flex-1 grid-cols-2 gap-3 lg:grid-cols-4">
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                        <p class="text-[11px] font-semibold text-slate-500">Total facturado</p>
                        <p class="mt-1 text-lg font-bold text-slate-900">{{ CobrosPresentacion::formatearCop((int) ($ecResumen['total_facturado'] ?? 0)) }}</p>
                    </div>
                    <div class="rounded-2xl border border-emerald-200/80 bg-white p-4 shadow-sm">
                        <p class="text-[11px] font-semibold text-emerald-600">Total pagado</p>
                        <p class="mt-1 text-lg font-bold text-emerald-700">{{ CobrosPresentacion::formatearCop((int) ($ecResumen['total_pagado'] ?? 0)) }}</p>
                    </div>
                    <div class="rounded-2xl border border-rose-200/80 bg-white p-4 shadow-sm">
                        <p class="text-[11px] font-semibold text-rose-600">Saldo pendiente</p>
                        <p class="mt-1 text-lg font-bold {{ (int) ($ecResumen['saldo_pendiente'] ?? 0) > 0 ? 'text-rose-600' : 'text-slate-700' }}">{{ CobrosPresentacion::formatearCop((int) ($ecResumen['saldo_pendiente'] ?? 0)) }}</p>
                    </div>
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                        <p class="text-[11px] font-semibold text-slate-500">Movimientos</p>
                        <p class="mt-1 text-lg font-bold text-[#2563EB]">{{ $ecResumen['cantidad_pagos'] ?? 0 }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        wire:click="abrirModalAsignarCobro"
                        class="inline-flex h-10 items-center gap-2 rounded-xl border border-blue-200 bg-blue-50 px-4 text-xs font-semibold text-[#2563EB] shadow-sm transition hover:bg-blue-100"
                    >
                        + Asignar cobro
                    </button>

                    <button
                        type="button"
                        wire:click="abrirModalPazYSalvo"
                        class="inline-flex h-10 items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 text-xs font-semibold text-emerald-700 shadow-sm transition hover:bg-emerald-100"
                    >
                        Imprimir Paz y Salvo
                    </button>

                    <button
                        type="button"
                        wire:click="abrirModalReciboConsolidado"
                        class="inline-flex h-10 items-center gap-2 rounded-xl bg-[#2563EB] px-4 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700"
                    >
                        Generar Recibo
                    </button>
                </div>
            </div>

            {{-- Accesos inmediatos si se acaba de emitir --}}
            @if ($ultimoPazYSalvoUrl || $ultimoReciboConsolidadoUrl)
                <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-blue-200 bg-blue-50 px-4 py-3 text-xs text-blue-800">
                    @if ($ultimoPazYSalvoUrl)
                        <a href="{{ $ultimoPazYSalvoUrl }}" target="_blank" rel="noopener noreferrer" class="font-semibold underline">
                            Abrir / Imprimir Paz y Salvo {{ $ultimoPazYSalvoNumero }} ↗
                        </a>
                    @endif
                    @if ($ultimoReciboConsolidadoUrl)
                        <a href="{{ $ultimoReciboConsolidadoUrl }}" target="_blank" rel="noopener noreferrer" class="font-semibold underline">
                            Abrir / Imprimir Recibo {{ $ultimoReciboConsolidadoNumero }} ↗
                        </a>
                    @endif
                </div>
            @endif

            {{-- Paz y salvos y Recibos consolidados guardados --}}
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <h4 class="text-sm font-bold text-slate-900">Paz y Salvos registrados ({{ count($ecPazSalvos) }})</h4>
                    <div class="mt-3 space-y-2">
                        @forelse ($ecPazSalvos as $ps)
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-100 bg-slate-50 px-3.5 py-2.5 text-xs">
                                <div>
                                    <p class="font-bold text-slate-800">{{ $ps['numero_certificado'] }} · {{ $ps['concepto'] }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $ps['periodo_etiqueta'] }} · {{ $ps['emitido_at'] }}</p>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <a href="{{ $ps['url_ver'] }}" target="_blank" rel="noopener noreferrer" class="rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-100">Imprimir</a>
                                    <a href="{{ $ps['url_descargar'] }}" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50">Descargar</a>
                                </div>
                            </div>
                        @empty
                            <p class="py-4 text-xs text-slate-400">Aún no se han emitido paz y salvos para este estudiante.</p>
                        @endforelse
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <h4 class="text-sm font-bold text-slate-900">Recibos consolidados guardados ({{ count($ecRecibosCon) }})</h4>
                    <div class="mt-3 space-y-2">
                        @forelse ($ecRecibosCon as $rc)
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-100 bg-slate-50 px-3.5 py-2.5 text-xs">
                                <div>
                                    <p class="font-bold text-slate-800">{{ $rc['numero_recibo'] }} · {{ CobrosPresentacion::formatearCop((int) $rc['total_pagado']) }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $rc['cantidad_pagos'] }} pagos · {{ $rc['emitido_at'] }}</p>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <a href="{{ $rc['url_ver'] }}" target="_blank" rel="noopener noreferrer" class="rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-[#2563EB] hover:bg-blue-100">Imprimir</a>
                                    <a href="{{ $rc['url_descargar'] }}" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50">Descargar</a>
                                </div>
                            </div>
                        @empty
                            <p class="py-4 text-xs text-slate-400">Aún no se han generado recibos consolidados.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- Movimientos / Pagos --}}
            <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-5 py-3.5">
                    <h4 class="text-sm font-bold text-slate-900">Movimientos y pagos registrados ({{ count($ecPagos) }})</h4>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                        <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-4 py-2.5">Recibo</th>
                                <th class="px-3 py-2.5">Fecha</th>
                                <th class="px-3 py-2.5">Concepto</th>
                                <th class="px-3 py-2.5">Método</th>
                                <th class="px-3 py-2.5">Monto</th>
                                <th class="px-4 py-2.5 text-right">Soportes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($ecPagos as $p)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-slate-800">{{ $p['numero_recibo'] }}</td>
                                    <td class="px-3 py-3 text-slate-600">{{ $p['fecha_pago'] }}</td>
                                    <td class="px-3 py-3 text-slate-700">{{ $p['concepto'] }} <span class="text-slate-400">({{ $p['tipo_pago'] }})</span></td>
                                    <td class="px-3 py-3 text-slate-600">{{ $p['metodo_pago'] }}</td>
                                    <td class="px-3 py-3 font-bold text-emerald-700">{{ CobrosPresentacion::formatearCop((int) $p['monto']) }}</td>
                                    <td class="px-4 py-3 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <a href="{{ $p['url_recibo_ver'] }}" target="_blank" rel="noopener noreferrer" class="rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-[#2563EB] hover:bg-blue-100">Recibo PDF</a>
                                            <a href="{{ $p['url_recibo_descargar'] }}" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50">Descargar</a>
                                            @if ($p['tiene_soporte'] && $p['url_soporte_ver'])
                                                <a href="{{ $p['url_soporte_ver'] }}" target="_blank" rel="noopener noreferrer" class="rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-700 hover:bg-amber-100">Soporte</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-5 py-8 text-center text-slate-400">Sin movimientos de pago registrados aún.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Cargos / Cobros --}}
            <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-5 py-3.5">
                    <h4 class="text-sm font-bold text-slate-900">Cargos y estado de cuotas ({{ count($ecCobros) }})</h4>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                        <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-4 py-2.5">Concepto</th>
                                <th class="px-3 py-2.5">Cuota</th>
                                <th class="px-3 py-2.5">Vencimiento</th>
                                <th class="px-3 py-2.5">Valor</th>
                                <th class="px-3 py-2.5">Pagado</th>
                                <th class="px-3 py-2.5">Saldo</th>
                                <th class="px-4 py-2.5 text-right">Estado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($ecCobros as $c)
                                @php $bC = EstudiantePresentacion::badgeEstadoCuenta((string) $c['estado']); @endphp
                                <tr>
                                    <td class="px-4 py-3 font-medium text-slate-800">{{ $c['concepto'] }}</td>
                                    <td class="px-3 py-3 text-slate-600">{{ $c['cuota'] }}</td>
                                    <td class="px-3 py-3 text-slate-600">{{ $c['vencimiento'] }}</td>
                                    <td class="px-3 py-3 text-slate-700">{{ CobrosPresentacion::formatearCop((int) $c['valor_neto']) }}</td>
                                    <td class="px-3 py-3 text-emerald-700">{{ CobrosPresentacion::formatearCop((int) $c['pagado']) }}</td>
                                    <td class="px-3 py-3 font-semibold {{ (int) $c['saldo'] > 0 ? 'text-rose-600' : 'text-slate-600' }}">{{ CobrosPresentacion::formatearCop((int) $c['saldo']) }}</td>
                                    <td class="px-4 py-3 text-right">
                                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $bC['clases'] }}">{{ $bC['texto'] }}</span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-5 py-8 text-center text-slate-400">Sin cargos asignados aún.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    {{-- =========================================================
         TAB 4: DOCUMENTOS Y ARCHIVOS
    ========================================================== --}}
    @if ($tabActiva === 'documentos')
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
            {{-- Columna izquierda: Checklist + Subir documento --}}
            <div class="space-y-4 lg:col-span-5">
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <h4 class="text-sm font-bold text-slate-900">Requisitos del expediente</h4>
                    <div class="mt-3 space-y-2">
                        @foreach ($docsChecklist as $item)
                            <div class="flex items-center justify-between rounded-xl border px-3 py-2 text-xs {{ $item['cargado'] ? 'border-emerald-200 bg-emerald-50/50 text-emerald-800' : 'border-slate-100 bg-slate-50 text-slate-600' }}">
                                <span class="font-medium">{{ $item['etiqueta'] }}</span>
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $item['cargado'] ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">
                                    {{ $item['cargado'] ? 'Cargado ('.$item['cantidad'].')' : 'Pendiente' }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <h4 class="text-sm font-bold text-slate-900">Subir nuevo documento</h4>
                    <form wire:submit.prevent="subirDocumento" class="mt-3 space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Categoría</label>
                            <select wire:model="docCategoria" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs focus:border-[#2563EB] focus:outline-none">
                                @foreach (EstudianteDocumento::CATEGORIAS_LABELS as $clave => $etiqueta)
                                    <option value="{{ $clave }}">{{ $etiqueta }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Título *</label>
                            <input type="text" wire:model="docTitulo" placeholder="Ej. Fotocopia de cédula ampliada 150%" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs focus:border-[#2563EB] focus:outline-none">
                            @error('docTitulo') <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Descripción (opcional)</label>
                            <textarea wire:model="docDescripcion" rows="2" class="mt-1 w-full rounded-xl border border-slate-200 p-2.5 text-xs focus:border-[#2563EB] focus:outline-none"></textarea>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Archivo (PDF, imagen, Word · máx 10 MB) *</label>
                            <input type="file" wire:model="documentoArchivo" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx" class="mt-1 block w-full text-xs text-slate-600 file:mr-3 file:rounded-xl file:border-0 file:bg-blue-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-[#2563EB]">
                            @error('documentoArchivo') <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p> @enderror
                            @error('documento') <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <button type="submit" wire:loading.attr="disabled" class="h-9 w-full rounded-xl bg-[#2563EB] text-xs font-semibold text-white transition hover:bg-blue-700 disabled:opacity-60">
                            <span wire:loading.remove wire:target="subirDocumento">Subir documento</span>
                            <span wire:loading wire:target="subirDocumento">Subiendo...</span>
                        </button>
                    </form>
                </div>
            </div>

            {{-- Columna derecha: Lista de archivos --}}
            <div class="lg:col-span-7">
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <h4 class="text-sm font-bold text-slate-900">Archivos cargados ({{ count($docsLista) }})</h4>

                    <div class="mt-4 space-y-2.5">
                        @forelse ($docsLista as $doc)
                            <div class="flex flex-col gap-3 rounded-xl border border-slate-100 bg-slate-50/70 p-3.5 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    <span class="inline-flex rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-semibold text-blue-700">{{ $doc['categoria_etiqueta'] }}</span>
                                    <p class="mt-1 truncate text-sm font-bold text-slate-900">{{ $doc['titulo'] }}</p>
                                    <p class="truncate text-[11px] text-slate-500">{{ $doc['archivo_nombre'] }} · {{ $doc['archivo_extension'] }} · {{ $doc['tamano'] }} · {{ $doc['fecha'] }}</p>
                                    @if (! empty($doc['descripcion']))
                                        <p class="mt-1 text-xs text-slate-600">{{ $doc['descripcion'] }}</p>
                                    @endif
                                </div>

                                <div class="flex shrink-0 items-center gap-1.5">
                                    <a href="{{ $doc['url_ver'] }}" target="_blank" rel="noopener noreferrer" class="rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1.5 text-[11px] font-semibold text-[#2563EB] hover:bg-blue-100">Ver</a>
                                    <a href="{{ $doc['url_descargar'] }}" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-50">Descargar</a>
                                    <button type="button" wire:click="solicitarEliminarDocumento({{ $doc['id'] }}, @js($doc['titulo']))" class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-[11px] font-semibold text-rose-700 hover:bg-rose-100">Eliminar</button>
                                </div>
                            </div>
                        @empty
                            <p class="py-10 text-center text-xs text-slate-400">No hay documentos cargados todavía. Usa el formulario para subir cédula, diploma u otros soportes.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- =========================================================
         TAB 5: SEGUIMIENTO Y BITÁCORA
    ========================================================== --}}
    @if ($tabActiva === 'seguimiento')
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
            {{-- Formulario nueva observación --}}
            <div class="lg:col-span-4">
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <h4 class="text-sm font-bold text-slate-900">Agregar observación</h4>
                    <form wire:submit.prevent="guardarObservacion" class="mt-3 space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Tipo</label>
                            <select wire:model="obsTipo" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs focus:border-[#2563EB] focus:outline-none">
                                <option value="{{ EstudianteObservacion::TIPO_GENERAL }}">General</option>
                                <option value="{{ EstudianteObservacion::TIPO_ACADEMICA }}">Académica</option>
                                <option value="{{ EstudianteObservacion::TIPO_CONVIVENCIA }}">Convivencia</option>
                                <option value="{{ EstudianteObservacion::TIPO_FINANCIERA }}">Financiera</option>
                                <option value="{{ EstudianteObservacion::TIPO_FELICITACION }}">Felicitación</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Asignatura relacionada (opcional)</label>
                            <select wire:model="obsGrupoId" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs focus:border-[#2563EB] focus:outline-none">
                                <option value="">General</option>
                                @foreach ($gruposDocente as $grp)
                                    <option value="{{ $grp['id'] }}">{{ $grp['nombre'] }} ({{ $grp['ciclo'] }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Observación *</label>
                            <textarea wire:model="obsContenido" rows="4" placeholder="Escribe el seguimiento, compromiso o anotación..." class="mt-1 w-full rounded-xl border border-slate-200 p-2.5 text-xs focus:border-[#2563EB] focus:outline-none"></textarea>
                            @error('observacion') <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <button type="submit" class="h-9 w-full rounded-xl bg-[#2563EB] text-xs font-semibold text-white transition hover:bg-blue-700">
                            Guardar observación
                        </button>
                    </form>
                </div>
            </div>

            {{-- Línea de tiempo unificada --}}
            <div class="lg:col-span-8">
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3.5">
                        <h4 class="text-sm font-bold text-slate-900">Historial de seguimiento y reportes</h4>

                        <div class="flex flex-wrap gap-1.5">
                            <button type="button" wire:click="cambiarFiltroSeguimiento('todos')" class="rounded-full px-3 py-1 text-[11px] font-semibold {{ $filtroSeguimiento === 'todos' ? 'bg-[#2563EB] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">Todos ({{ $segConteos['todos'] }})</button>
                            <button type="button" wire:click="cambiarFiltroSeguimiento('observacion')" class="rounded-full px-3 py-1 text-[11px] font-semibold {{ $filtroSeguimiento === 'observacion' ? 'bg-[#2563EB] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">Observaciones ({{ $segConteos['observacion'] }})</button>
                            <button type="button" wire:click="cambiarFiltroSeguimiento('reporte_docente')" class="rounded-full px-3 py-1 text-[11px] font-semibold {{ $filtroSeguimiento === 'reporte_docente' ? 'bg-indigo-600 text-white' : 'bg-indigo-50 text-indigo-700 hover:bg-indigo-100' }}">Reportes docente ({{ $segConteos['reporte_docente'] }})</button>
                            <button type="button" wire:click="cambiarFiltroSeguimiento('reporte_estudiante')" class="rounded-full px-3 py-1 text-[11px] font-semibold {{ $filtroSeguimiento === 'reporte_estudiante' ? 'bg-amber-500 text-white' : 'bg-amber-50 text-amber-700 hover:bg-amber-100' }}">Reportes estudiante ({{ $segConteos['reporte_estudiante'] }})</button>
                        </div>
                    </div>

                    <div class="mt-4 space-y-3">
                        @forelse ($seguimientoFiltrado as $item)
                            <div wire:key="seg-{{ $item['key'] }}" class="rounded-xl border border-slate-100 bg-slate-50/70 p-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold {{ $item['clases'] }}">{{ $item['etiqueta'] }}</span>
                                        <span class="text-[11px] font-semibold text-slate-500">{{ $item['origen_label'] }}</span>
                                        @if (! empty($item['estado_label']))
                                            <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold text-slate-600 ring-1 ring-slate-200">{{ $item['estado_label'] }}</span>
                                        @endif
                                        @if (! empty($item['materia']))
                                            <span class="text-[11px] text-slate-400">· {{ $item['materia'] }}</span>
                                        @endif
                                    </div>

                                    <div class="flex items-center gap-2">
                                        <span class="text-[11px] font-medium text-slate-400">{{ $item['fecha'] }}</span>
                                        @if (! empty($item['puede_eliminar']))
                                            <button type="button" wire:click="eliminarObservacion({{ $item['id'] }})" class="text-[11px] font-semibold text-rose-500 hover:text-rose-700">Eliminar</button>
                                        @endif
                                    </div>
                                </div>

                                <p class="mt-2 whitespace-pre-line text-xs leading-relaxed text-slate-700">{{ $item['contenido'] }}</p>

                                @if (! empty($item['respuesta']))
                                    <div class="mt-2 rounded-lg border border-blue-100 bg-blue-50/60 p-2.5 text-xs text-blue-900">
                                        <span class="font-semibold">Respuesta del docente:</span> {{ $item['respuesta'] }}
                                    </div>
                                @endif

                                @if (! empty($item['soporte_url']))
                                    <a href="{{ $item['soporte_url'] }}" target="_blank" rel="noopener noreferrer" class="mt-2 inline-flex items-center gap-1 text-[11px] font-semibold text-[#2563EB] hover:underline">
                                        Ver soporte adjunto ↗
                                    </a>
                                @endif
                            </div>
                        @empty
                            <p class="py-10 text-center text-xs text-slate-400">Sin registros en esta categoría de seguimiento.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- =========================================================
         MODAL: EDITAR PERFIL COMPLETO
    ========================================================== --}}
    @if ($modalEditarAbierto)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-[1px]">
            <div class="flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <h2 class="text-base font-bold text-slate-900">Editar perfil completo</h2>
                    <button type="button" wire:click="cerrarModalEditarPerfil" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700">&times;</button>
                </div>

                <form wire:submit.prevent="guardarPerfilCompleto" class="flex-1 space-y-5 overflow-y-auto px-6 py-5 text-xs">
                    <div>
                        <p class="mb-2 text-xs font-bold uppercase tracking-wider text-slate-400">Identidad y Contacto</p>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <label class="block font-semibold text-slate-700">Nombre completo *</label>
                                <input type="text" wire:model="formNombre" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                                @error('formNombre') <p class="mt-1 text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Tipo doc.</label>
                                <select wire:model="formTipoDocumento" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-2.5 text-xs">
                                    <option value="CC">CC</option><option value="TI">TI</option><option value="CE">CE</option><option value="PAS">PAS</option><option value="RC">RC</option>
                                </select>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Número de documento</label>
                                <input type="text" wire:model="formDocumento" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Fecha de nacimiento</label>
                                <input type="date" wire:model="formFechaNacimiento" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Lugar de nacimiento</label>
                                <input type="text" wire:model="formLugarNacimiento" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Género</label>
                                <input type="text" wire:model="formGenero" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Estado civil</label>
                                <input type="text" wire:model="formEstadoCivil" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Celular principal</label>
                                <input type="text" wire:model="formCelular" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Celular secundario</label>
                                <input type="text" wire:model="formCelularSecundario" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Teléfono fijo</label>
                                <input type="text" wire:model="formTelefonoFijo" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Correo personal</label>
                                <input type="email" wire:model="formCorreoPersonal" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                                @error('formCorreoPersonal') <p class="mt-1 text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Canal preferido</label>
                                <input type="text" wire:model="formCanalPreferido" placeholder="WhatsApp / Correo" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                        </div>
                    </div>

                    <div>
                        <p class="mb-2 text-xs font-bold uppercase tracking-wider text-slate-400">Residencia y Salud</p>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <label class="block font-semibold text-slate-700">Dirección</label>
                                <input type="text" wire:model="formDireccion" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Ciudad / Municipio</label>
                                <input type="text" wire:model="formCiudad" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Estrato</label>
                                <input type="text" wire:model="formEstrato" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Tipo de vivienda</label>
                                <input type="text" wire:model="formTipoVivienda" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Tiempo de residencia</label>
                                <input type="text" wire:model="formTiempoResidencia" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Contacto emergencia</label>
                                <input type="text" wire:model="formContactoEmergencia" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Celular emergencia</label>
                                <input type="text" wire:model="formCelularEmergencia" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Segundo contacto</label>
                                <input type="text" wire:model="formSegundoContacto" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Grupo sanguíneo</label>
                                <input type="text" wire:model="formGrupoSanguineo" placeholder="O+" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">EPS / Afiliación</label>
                                <input type="text" wire:model="formEps" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Alergias / Médica</label>
                                <input type="text" wire:model="formAlergias" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                        </div>
                    </div>

                    <div>
                        <p class="mb-2 text-xs font-bold uppercase tracking-wider text-slate-400">Datos Académicos</p>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label class="block font-semibold text-slate-700">Énfasis / Modalidad</label>
                                <input type="text" wire:model="formEnfasis" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Jornada</label>
                                <input type="text" wire:model="formJornada" placeholder="Diurna / Nocturna" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700">Fecha de ingreso</label>
                                <input type="date" wire:model="formFechaIngreso" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                            </div>

                            @if ($cobrosActivo)
                                <div>
                                    <label class="block font-semibold text-slate-700">Estado de matrícula</label>
                                    <select wire:model="formEstadoMatricula" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-2.5 text-xs">
                                        <option value="{{ DocenteEstudiante::ESTADO_MATRICULADO }}">Matriculado</option>
                                        <option value="{{ DocenteEstudiante::ESTADO_SIN_MATRICULA }}">Sin matrícula</option>
                                        <option value="{{ DocenteEstudiante::ESTADO_PREINSCRITO }}">Preinscrito</option>
                                        <option value="{{ DocenteEstudiante::ESTADO_EGRESADO }}">Egresado</option>
                                        <option value="{{ DocenteEstudiante::ESTADO_RETIRADO }}">Retirado</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block font-semibold text-slate-700">Programa</label>
                                    <select wire:model="formProgramaId" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-2.5 text-xs">
                                        <option value="">Sin programa</option>
                                        @foreach ($programasDisponibles as $prog)
                                            <option value="{{ $prog['id'] }}">{{ $prog['nombre'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block font-semibold text-slate-700">Semestre que cursa</label>
                                    <div class="mt-1 flex h-9 items-center rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-700">
                                        {{ ! empty($matricula['semestre_etiqueta']) ? $matricula['semestre_etiqueta'] : 'Sin asignar en matrícula' }}
                                    </div>
                                    <p class="mt-0.5 text-[10px] text-slate-400">Solo se cambia desde Matrícula</p>
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                        <button type="button" wire:click="cerrarModalEditarPerfil" class="h-9 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancelar</button>
                        <button type="submit" class="h-9 rounded-xl bg-[#2563EB] px-4 text-xs font-semibold text-white hover:bg-blue-700">Guardar cambios</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- MODAL: ASIGNAR COBRO AL ESTUDIANTE --}}
    @if ($modalAsignarCobroAbierto && $cobrosActivo)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-[1px]">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <h2 class="text-base font-bold text-slate-900">Asignar cobro al estudiante</h2>
                    <button type="button" wire:click="cerrarModalAsignarCobro" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">&times;</button>
                </div>
                <form wire:submit.prevent="asignarCobroAlEstudiante" class="space-y-3.5 px-5 py-4 text-xs">
                    <p class="text-slate-600">
                        Selecciona el concepto o cargo adicional que deseas asignar directamente a <strong>{{ $enc['nombre'] ?? 'este estudiante' }}</strong>.
                    </p>
                    <div>
                        <label class="block font-semibold text-slate-700">Concepto / Tarifa activa *</label>
                        <select wire:model="cobroAsignarTarifaId" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-2.5 text-xs focus:border-[#2563EB] focus:outline-none">
                            <option value="">Seleccionar concepto...</option>
                            @foreach (($estadoCuenta['tarifas_asignables'] ?? []) as $tar)
                                <option value="{{ $tar['id'] }}">
                                    {{ $tar['nombre'] }} — {{ $tar['tipo_etiqueta'] }} ({{ $tar['valor_formateado'] }}{{ $tar['cuotas'] > 1 ? ' · '.$tar['cuotas'].' cuotas' : '' }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    @error('cobroAsignar') <p class="rounded-lg bg-rose-50 px-3 py-2 text-rose-700">{{ $message }}</p> @enderror

                    <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                        <button type="button" wire:click="cerrarModalAsignarCobro" class="h-9 rounded-xl border border-slate-200 bg-white px-4 font-semibold text-slate-700">Cancelar</button>
                        <button type="submit" class="h-9 rounded-xl bg-[#2563EB] px-4 font-semibold text-white hover:bg-blue-700">Asignar cobro</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- MODAL: PAZ Y SALVO --}}
    @if ($modalPazYSalvoAbierto && $cobrosActivo)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-[1px]">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <h2 class="text-base font-bold text-slate-900">Emitir Paz y Salvo</h2>
                    <button type="button" wire:click="cerrarModalPazYSalvo" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">&times;</button>
                </div>
                <form wire:submit.prevent="emitirPazYSalvo" class="space-y-3.5 px-5 py-4 text-xs">
                    <div>
                        <label class="block font-semibold text-slate-700">Concepto *</label>
                        <input type="text" wire:model="pysConcepto" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-3 text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700">Período / Alcance</label>
                        <select wire:model="pysPeriodoId" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-2.5 text-xs">
                            <option value="">General (Todos los períodos)</option>
                            @foreach (($estadoCuenta['periodos_disponibles'] ?? []) as $per)
                                <option value="{{ $per['id'] }}">{{ $per['etiqueta'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700">Programa</label>
                        <select wire:model="pysProgramaId" class="mt-1 h-9 w-full rounded-xl border border-slate-200 px-2.5 text-xs">
                            <option value="">Automático / General</option>
                            @foreach ($programasDisponibles as $prog)
                                <option value="{{ $prog['id'] }}">{{ $prog['nombre'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700">Observación (opcional)</label>
                        <textarea wire:model="pysObservacion" rows="2" class="mt-1 w-full rounded-xl border border-slate-200 p-2.5 text-xs"></textarea>
                    </div>
                    @error('pazYSalvo') <p class="rounded-lg bg-rose-50 px-3 py-2 text-rose-700">{{ $message }}</p> @enderror

                    <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                        <button type="button" wire:click="cerrarModalPazYSalvo" class="h-9 rounded-xl border border-slate-200 bg-white px-4 font-semibold text-slate-700">Cancelar</button>
                        <button type="submit" class="h-9 rounded-xl bg-emerald-600 px-4 font-semibold text-white hover:bg-emerald-700">Emitir y guardar</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- MODAL: RECIBO CONSOLIDADO --}}
    @if ($modalReciboConsolidadoAbierto && $cobrosActivo)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-[1px]">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <h2 class="text-base font-bold text-slate-900">Generar Recibo Consolidado</h2>
                    <button type="button" wire:click="cerrarModalReciboConsolidado" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">&times;</button>
                </div>
                <form wire:submit.prevent="emitirReciboConsolidado" class="space-y-3.5 px-5 py-4 text-xs">
                    <p class="text-slate-600">
                        Se creará y guardará un recibo con el acumulado de todos los pagos registrados hasta la fecha:
                        <strong class="text-emerald-700">{{ CobrosPresentacion::formatearCop((int) ($estadoCuenta['resumen']['total_pagado'] ?? 0), true) }}</strong>.
                    </p>
                    <div>
                        <label class="block font-semibold text-slate-700">Observación (opcional)</label>
                        <textarea wire:model="reciboConsolidadoObservacion" rows="2" class="mt-1 w-full rounded-xl border border-slate-200 p-2.5 text-xs"></textarea>
                    </div>
                    @error('reciboConsolidado') <p class="rounded-lg bg-rose-50 px-3 py-2 text-rose-700">{{ $message }}</p> @enderror

                    <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                        <button type="button" wire:click="cerrarModalReciboConsolidado" class="h-9 rounded-xl border border-slate-200 bg-white px-4 font-semibold text-slate-700">Cancelar</button>
                        <button type="submit" class="h-9 rounded-xl bg-[#2563EB] px-4 font-semibold text-white hover:bg-blue-700">Generar y guardar</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- MODAL: CONFIRMAR ELIMINAR DOCUMENTO --}}
    @if ($modalEliminarDocAbierto)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-[1px]">
            <div class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl">
                <h3 class="text-base font-bold text-slate-900">Eliminar documento</h3>
                <p class="mt-2 text-xs text-slate-600">¿Deseas eliminar <strong>{{ $docEliminarTitulo }}</strong> del expediente del estudiante? Esta acción no se puede deshacer.</p>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="cancelarEliminarDocumento" class="h-9 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700">Cancelar</button>
                    <button type="button" wire:click="confirmarEliminarDocumento" class="h-9 rounded-xl bg-rose-600 px-4 text-xs font-semibold text-white hover:bg-rose-700">Eliminar</button>
                </div>
            </div>
        </div>
    @endif
</div>
