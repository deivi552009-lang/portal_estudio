@php
    use App\Support\CobrosPresentacion;
    use Illuminate\Support\Facades\Route;

    $tieneRutaCobros = Route::has('docente.cobros-pagos');
    $tieneRutaAsignaturas = Route::has('docente.grupos');
    $cicloSeleccionadoForm = null;
    foreach ($ciclosFormulario as $cicloItem) {
        if ((string) ($cicloItem['id'] ?? '') === (string) $periodoId) {
            $cicloSeleccionadoForm = $cicloItem;
            break;
        }
    }
    $mostrarDuracionPrograma = (bool) ($cicloSeleccionadoForm['usa_duracion_programa'] ?? false);
    $unidadDuracionPlural = (string) ($cicloSeleccionadoForm['unidad_duracion_plural'] ?? 'semestres');
    $gruposElegiblesVincular = array_values(array_filter(
        $gruposDisponiblesVincular,
        static function (array $g) use ($programaVincularPeriodoId): bool {
            if ($programaVincularPeriodoId === null) {
                return true;
            }

            return $g['periodo_id'] === null || (int) $g['periodo_id'] === (int) $programaVincularPeriodoId;
        }
    ));
@endphp

<div class="mx-auto w-full min-w-0 max-w-7xl space-y-5">
    {{-- ENCABEZADO --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Programas y Cursos</h1>
            <p class="mt-0.5 text-sm text-slate-500">
                Crea tus programas o cursos, controla cupos y despliega cada uno para gestionar sus asignaturas vinculadas.
            </p>
        </div>
    </div>

    {{-- TOASTS FLASH --}}
    <x-toast-flash :mensaje="session('mensaje_programas')" />
    <x-toast-flash :mensaje="session('error_programas')" tipo="error" />

    @if (! $cobrosModuloActivo)
        {{-- ESTADO DESACTIVADO: DEPENDE DE COBROS Y PAGOS --}}
        <div class="rounded-2xl border border-slate-200 bg-white px-6 py-14 text-center shadow-sm">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-500">
                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                </svg>
            </div>
            <h2 class="mt-4 text-lg font-bold text-slate-900">Programas y Cursos desactivado</h2>
            <p class="mx-auto mt-2 max-w-lg text-sm text-slate-500">
                Este apartado está asociado a <strong>Cobros y Pagos</strong>. Activa primero el módulo de Cobros y Pagos para crear programas, controlar cupos y vincular tarifas y asignaturas.
            </p>
            @if ($tieneRutaCobros)
                <a
                    href="{{ route('docente.cobros-pagos') }}"
                    class="mt-6 inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-[#2563EB] px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-[#2563EB]/40"
                >
                    <span>Ir a Cobros y Pagos</span>
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="5" y1="12" x2="19" y2="12"/>
                        <polyline points="12 5 19 12 12 19"/>
                    </svg>
                </a>
            @endif
        </div>
    @else
        @if (! $tablasDisponibles)
            <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 shadow-sm">
                <p class="font-semibold">Migración pendiente de la tabla <code class="rounded bg-amber-100 px-1 py-0.5 text-xs">programas</code></p>
                <p class="mt-0.5 text-xs text-amber-700">
                    Ejecuta la migración <code class="rounded bg-amber-100 px-1 py-0.5 text-[11px]">2026_12_27_000003_create_programas_table_and_links</code> para habilitar la creación y vinculación de programas.
                </p>
            </div>
        @endif

        {{-- BARRA SUPERIOR DE FILTROS --}}
        <div class="flex flex-wrap items-center gap-2.5">
            <div class="relative inline-flex items-center">
                <span class="pointer-events-none absolute left-3 text-xs font-medium text-slate-400">Año:</span>
                <select
                    wire:model.live="anioFiltro"
                    aria-label="Filtrar programas por año"
                    class="h-9 appearance-none rounded-xl border border-slate-200 bg-white pl-12 pr-8 text-xs font-semibold text-slate-700 shadow-sm transition focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                >
                    <option value="todos">Todos</option>
                    @foreach ($aniosDisponibles as $anioOpt)
                        <option value="{{ $anioOpt }}">{{ $anioOpt }}</option>
                    @endforeach
                </select>
                <svg class="pointer-events-none absolute right-2.5 h-3.5 w-3.5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="6 9 12 15 18 9"/>
                </svg>
            </div>

            <div class="relative inline-flex items-center">
                <span class="pointer-events-none absolute left-3 text-xs font-medium text-slate-400">Período:</span>
                <select
                    wire:model.live="periodoFiltro"
                    aria-label="Filtrar programas por período"
                    class="h-9 appearance-none rounded-xl border border-slate-200 bg-white pl-16 pr-8 text-xs font-semibold text-slate-700 shadow-sm transition focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                >
                    <option value="activos">Todos los activos</option>
                    <option value="todos">Todos (incl. cerrados)</option>
                    @foreach ($periodosFiltro as $perOpt)
                        <option value="{{ $perOpt['id'] }}">{{ $perOpt['etiqueta'] }}</option>
                    @endforeach
                </select>
                <svg class="pointer-events-none absolute right-2.5 h-3.5 w-3.5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="6 9 12 15 18 9"/>
                </svg>
            </div>
        </div>

        {{-- GRID PRINCIPAL: FORMULARIO (5 cols) + LISTADO (7 cols) --}}
        <div class="grid grid-cols-1 gap-5 xl:grid-cols-12">
            {{-- COLUMNA IZQUIERDA: CREAR / EDITAR PROGRAMA --}}
            <section class="xl:col-span-5">
                <form
                    wire:submit="guardarPrograma"
                    class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6"
                >
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-base font-bold text-slate-900">
                            {{ $programaEditandoId ? 'Editar Programa' : 'Crear / Editar Programa' }}
                        </h2>
                        @if ($programaEditandoId)
                            <button
                                type="button"
                                wire:click="cancelarEdicion"
                                class="text-xs font-semibold text-slate-500 transition hover:text-slate-800"
                            >
                                Cancelar edición
                            </button>
                        @endif
                    </div>

                    <fieldset @disabled(! $tablasDisponibles) class="mt-5 space-y-4 disabled:opacity-60">
                        {{-- Nombre del Programa / Curso --}}
                        <div class="space-y-1.5">
                            <label for="programa-nombre" class="block text-xs font-semibold text-slate-700">
                                Nombre del Programa / Curso
                            </label>
                            <input
                                id="programa-nombre"
                                type="text"
                                wire:model="nombre"
                                placeholder="Ej. Administrador de Sitios Web"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 transition focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                            @error('nombre') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        {{-- Período / Duración asociada --}}
                        <div class="space-y-1.5">
                            <label for="programa-periodo" class="block text-xs font-semibold text-slate-700">
                                Período / Duración asociada
                            </label>
                            <select
                                id="programa-periodo"
                                wire:model.live="periodoId"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 transition focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                                <option value="">Selecciona un ciclo disponible...</option>
                                @foreach ($ciclosFormulario as $ciclo)
                                    <option value="{{ $ciclo['id'] }}">{{ $ciclo['etiqueta'] }}</option>
                                @endforeach
                            </select>
                            @if ($ciclosFormulario === [])
                                <p class="text-[11px] text-amber-700">
                                    No hay ciclos activos. Créalos en
                                    @if (Route::has('docente.configuracion.periodos'))
                                        <a href="{{ route('docente.configuracion.periodos') }}" class="font-semibold text-[#2563EB] underline">Configuración de Períodos</a>.
                                    @else
                                        Configuración de Períodos.
                                    @endif
                                </p>
                            @endif
                            @error('periodo_id') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        {{-- Duración del programa (solo Semestral, Trimestral o Cuatrimestral) --}}
                        @if ($mostrarDuracionPrograma)
                            <div class="space-y-1.5" wire:key="campo-duracion-programa">
                                <label for="programa-duracion-ciclos" class="block text-xs font-semibold text-slate-700">
                                    Duración del programa
                                </label>
                                <div class="flex overflow-hidden rounded-xl border border-slate-200 bg-white focus-within:border-[#2563EB] focus-within:ring-2 focus-within:ring-[#2563EB]/20">
                                    <input
                                        id="programa-duracion-ciclos"
                                        type="number"
                                        min="1"
                                        max="20"
                                        wire:model="duracionCiclos"
                                        placeholder="Ej. 4"
                                        class="w-full min-w-0 border-0 px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-0"
                                    >
                                    <span class="flex items-center border-l border-slate-200 bg-slate-50 px-3 text-xs font-medium text-slate-500">
                                        {{ $unidadDuracionPlural }}
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-500">
                                    Indica cuántos {{ $unidadDuracionPlural }} demora culminar el programa.
                                </p>
                                @error('duracion_ciclos') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        @endif

                        {{-- Cupos máximos + Tarifa / Valor --}}
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <label for="programa-cupos" class="block text-xs font-semibold text-slate-700">
                                    Cupos máximos
                                </label>
                                <div class="flex overflow-hidden rounded-xl border border-slate-200 bg-white focus-within:border-[#2563EB] focus-within:ring-2 focus-within:ring-[#2563EB]/20">
                                    <input
                                        id="programa-cupos"
                                        type="number"
                                        min="1"
                                        max="9999"
                                        wire:model="cuposMaximos"
                                        class="w-full min-w-0 border-0 px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-0"
                                    >
                                    <span class="flex items-center border-l border-slate-200 bg-slate-50 px-3 text-xs font-medium text-slate-500">
                                        estudiantes
                                    </span>
                                </div>
                                @error('cupos_maximos') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div class="space-y-1.5">
                                <label for="programa-valor" class="block text-xs font-semibold text-slate-700">
                                    Tarifa / Valor
                                </label>
                                <div class="flex overflow-hidden rounded-xl border border-slate-200 bg-white focus-within:border-[#2563EB] focus-within:ring-2 focus-within:ring-[#2563EB]/20">
                                    <input
                                        id="programa-valor"
                                        type="text"
                                        inputmode="numeric"
                                        wire:model.live.debounce.300ms="valorCop"
                                        placeholder="350000"
                                        class="w-full min-w-0 border-0 px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-0"
                                    >
                                    <span class="flex items-center border-l border-slate-200 bg-slate-50 px-2.5 text-xs font-semibold text-slate-500">
                                        COP
                                    </span>
                                </div>
                                @if ((int) preg_replace('/[^0-9]/', '', $valorCop) > 0)
                                    <p class="text-[11px] font-medium text-slate-500">
                                        {{ CobrosPresentacion::formatearCop((int) preg_replace('/[^0-9]/', '', $valorCop), true) }}
                                    </p>
                                @endif
                                @error('valor_cop') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        {{-- Modalidad --}}
                        <div class="space-y-1.5">
                            <label for="programa-modalidad" class="block text-xs font-semibold text-slate-700">
                                Modalidad
                            </label>
                            <select
                                id="programa-modalidad"
                                wire:model="modalidad"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 transition focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                                @foreach ($modalidadesOpciones as $modKey => $modLabel)
                                    <option value="{{ $modKey }}">{{ $modLabel }}</option>
                                @endforeach
                            </select>
                            @error('modalidad') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        {{-- Descripción breve --}}
                        <div class="space-y-1.5">
                            <label for="programa-descripcion" class="block text-xs font-semibold text-slate-700">
                                Descripción breve
                            </label>
                            <textarea
                                id="programa-descripcion"
                                rows="3"
                                wire:model="descripcion"
                                placeholder="Formación práctica en diseño web, servidores, dominios y seguridad."
                                class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 transition focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            ></textarea>
                            @error('descripcion') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        {{-- Aviso informativo --}}
                        <div class="flex items-start gap-2.5 rounded-xl border border-blue-100 bg-blue-50/70 px-3.5 py-2.5 text-xs text-blue-800">
                            <svg class="mt-0.5 h-4 w-4 shrink-0 text-[#2563EB]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10"/>
                                <line x1="12" y1="16" x2="12" y2="12"/>
                                <line x1="12" y1="8" x2="12.01" y2="8"/>
                            </svg>
                            <span>Las materias de este programa se vinculan desde el apartado <strong>Asignaturas</strong> o con el ícono de vínculo en cada tarjeta.</span>
                        </div>

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="guardarPrograma"
                            class="inline-flex h-11 w-full items-center justify-center rounded-xl bg-[#2563EB] px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-[#2563EB]/40 disabled:cursor-wait disabled:opacity-70"
                        >
                            <span wire:loading.remove wire:target="guardarPrograma">
                                {{ $programaEditandoId ? 'Actualizar Programa' : 'Guardar Programa' }}
                            </span>
                            <span wire:loading wire:target="guardarPrograma">Guardando…</span>
                        </button>
                    </fieldset>
                </form>
            </section>

            {{-- COLUMNA DERECHA: PROGRAMAS Y CURSOS CREADOS --}}
            <section class="xl:col-span-7">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">Programas y Cursos Creados</h2>
                            <span class="mt-1 inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700">
                                {{ (int) ($resumen['total'] ?? 0) }} {{ (int) ($resumen['total'] ?? 0) === 1 ? 'creado' : 'creados' }}
                                · {{ (int) ($resumen['activos'] ?? 0) }} {{ (int) ($resumen['activos'] ?? 0) === 1 ? 'activo' : 'activos' }}
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <div class="relative">
                                <svg class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <circle cx="11" cy="11" r="8"/>
                                    <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                                </svg>
                                <input
                                    type="search"
                                    wire:model.live.debounce.250ms="busqueda"
                                    placeholder="Buscar programa..."
                                    aria-label="Buscar programa"
                                    class="h-9 w-48 rounded-xl border border-slate-200 bg-white pl-8 pr-3 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                                >
                            </div>

                            <select
                                wire:model.live="estadoFiltro"
                                aria-label="Filtrar por estado"
                                class="h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                                <option value="todos">Estado: Todos</option>
                                <option value="activos">Estado: Activos</option>
                                <option value="inactivos">Estado: Inactivos</option>
                            </select>
                        </div>
                    </div>

                    <div class="mt-5 space-y-3">
                        @forelse ($programas as $programa)
                            @php
                                $estaExpandido = $expandidoId === (int) $programa['id'];
                                $esActivo = (bool) $programa['activo'];
                                $asignaturas = (array) ($programa['asignaturas'] ?? []);
                            @endphp
                            <article
                                wire:key="programa-card-{{ $programa['id'] }}"
                                class="overflow-hidden rounded-2xl border transition {{ $estaExpandido ? 'border-blue-200 bg-blue-50/20 shadow-sm' : 'border-slate-200 bg-white hover:border-slate-300' }}"
                            >
                                <div class="flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                                    {{-- Izquierda: Expandir + Nombre + Pills --}}
                                    <button
                                        type="button"
                                        wire:click="toggleExpandir({{ (int) $programa['id'] }})"
                                        class="flex min-w-0 flex-1 items-start gap-2.5 text-left"
                                    >
                                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700">
                                            <svg class="h-4 w-4 transition-transform duration-150 {{ $estaExpandido ? 'rotate-90 text-[#2563EB]' : '' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <polyline points="9 18 15 12 9 6"/>
                                            </svg>
                                        </span>
                                        <div class="min-w-0 space-y-1.5">
                                            <p class="truncate text-sm font-bold text-slate-900">{{ $programa['nombre'] }}</p>
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="inline-flex items-center rounded-full bg-rose-50 px-2.5 py-0.5 text-[11px] font-semibold text-rose-700">
                                                    {{ $programa['periodo_badge'] }}
                                                </span>
                                                @if ((bool) ($programa['usa_duracion_programa'] ?? false) && ! empty($programa['duracion_etiqueta']))
                                                    <span class="inline-flex items-center rounded-full bg-indigo-50 px-2.5 py-0.5 text-[11px] font-semibold text-indigo-700">
                                                        {{ $programa['duracion_etiqueta'] }}
                                                    </span>
                                                @endif
                                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700">
                                                    {{ CobrosPresentacion::formatearCop((int) $programa['valor_cop'], true) }}
                                                </span>
                                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">
                                                    {{ $programa['modalidad_badge'] }}
                                                </span>
                                                @if (! $estaExpandido)
                                                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">
                                                        {{ (int) $programa['asignaturas_count'] }} {{ (int) $programa['asignaturas_count'] === 1 ? 'asignatura' : 'asignaturas' }}
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                    </button>

                                    {{-- Derecha: Cupos + Acciones + Switch --}}
                                    <div class="flex shrink-0 items-center justify-between gap-3 sm:justify-end">
                                        <div class="w-28 space-y-1">
                                            <p class="text-right text-xs font-semibold text-slate-700 tabular-nums">
                                                {{ (int) $programa['estudiantes_unicos_count'] }} / {{ (int) $programa['cupos_maximos'] }}
                                                <span class="font-normal text-slate-500">cupos</span>
                                            </p>
                                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-200">
                                                <div
                                                    class="h-full rounded-full transition-all {{ (int) $programa['porcentaje_cupos'] >= 100 ? 'bg-rose-500' : 'bg-[#2563EB]' }}"
                                                    style="width: {{ (int) $programa['porcentaje_cupos'] }}%"
                                                ></div>
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-1">
                                            <button
                                                type="button"
                                                wire:click="editarPrograma({{ (int) $programa['id'] }})"
                                                title="Editar programa"
                                                aria-label="Editar {{ $programa['nombre'] }}"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:border-slate-300 hover:text-slate-800"
                                            >
                                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M12 20h9"/>
                                                    <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                                                </svg>
                                            </button>

                                            <button
                                                type="button"
                                                wire:click="abrirModalVincular({{ (int) $programa['id'] }})"
                                                title="Vincular asignaturas"
                                                aria-label="Vincular asignaturas a {{ $programa['nombre'] }}"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:border-blue-300 hover:text-[#2563EB]"
                                            >
                                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/>
                                                    <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>
                                                </svg>
                                            </button>

                                            <button
                                                type="button"
                                                wire:click="solicitarEliminacion({{ (int) $programa['id'] }})"
                                                title="Eliminar programa"
                                                aria-label="Eliminar {{ $programa['nombre'] }}"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-rose-200 bg-white text-rose-500 transition hover:bg-rose-50 hover:text-rose-700"
                                            >
                                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="3 6 5 6 21 6"/>
                                                    <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
                                                    <path d="M10 11v6"/>
                                                    <path d="M14 11v6"/>
                                                    <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
                                                </svg>
                                            </button>
                                        </div>

                                        <div class="flex flex-col items-center gap-0.5">
                                            <button
                                                type="button"
                                                role="switch"
                                                aria-checked="{{ $esActivo ? 'true' : 'false' }}"
                                                aria-label="Activar o desactivar {{ $programa['nombre'] }}"
                                                wire:click="alternarActivo({{ (int) $programa['id'] }})"
                                                class="relative inline-flex h-5 w-10 shrink-0 rounded-full transition-colors {{ $esActivo ? 'bg-[#2563EB]' : 'bg-slate-300' }}"
                                            >
                                                <span class="inline-block h-4 w-4 translate-y-0.5 rounded-full bg-white shadow transition-transform {{ $esActivo ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                                            </button>
                                            <span class="text-[10px] font-semibold {{ $esActivo ? 'text-slate-600' : 'text-slate-400' }}">
                                                {{ $esActivo ? 'Activo' : 'Inactivo' }}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                {{-- SECCIÓN DESPLEGABLE: ASIGNATURAS ASIGNADAS --}}
                                @if ($estaExpandido)
                                    <div class="border-t border-blue-100 bg-white px-4 py-3.5">
                                        @if ($programa['descripcion'] !== '')
                                            <p class="mb-3 text-xs text-slate-500">{{ $programa['descripcion'] }}</p>
                                        @endif

                                        <div class="mb-2.5 flex flex-wrap items-center justify-between gap-2">
                                            <p class="text-xs font-bold text-slate-800">
                                                Asignaturas asignadas ({{ count($asignaturas) }} {{ count($asignaturas) === 1 ? 'materia' : 'materias' }})
                                            </p>
                                            <div class="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    wire:click="abrirModalVincular({{ (int) $programa['id'] }})"
                                                    class="inline-flex h-7 items-center rounded-lg border border-slate-200 bg-white px-2.5 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50"
                                                >
                                                    Vincular existentes
                                                </button>
                                                @if ($tieneRutaAsignaturas)
                                                    <a
                                                        href="{{ route('docente.grupos') }}"
                                                        class="inline-flex h-7 items-center rounded-lg border border-blue-200 bg-blue-50 px-2.5 text-[11px] font-semibold text-[#2563EB] transition hover:bg-blue-100"
                                                    >
                                                        + Gestionar en Asignaturas
                                                    </a>
                                                @endif
                                            </div>
                                        </div>

                                        @if ($asignaturas === [])
                                            <div class="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-4 py-4 text-center text-xs text-slate-500">
                                                Aún no hay asignaturas vinculadas a este programa. Usa «Vincular existentes» o asígnalo desde el apartado Asignaturas.
                                            </div>
                                        @else
                                            <div class="divide-y divide-slate-100 rounded-xl border border-slate-200">
                                                @foreach ($asignaturas as $asig)
                                                    <div class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5">
                                                        <div class="min-w-0">
                                                            <p class="truncate text-xs font-semibold text-slate-800">
                                                                {{ $asig['materia_nombre'] }}
                                                                <span class="font-normal text-slate-500">
                                                                    · {{ (int) $asig['estudiantes_count'] }} {{ (int) $asig['estudiantes_count'] === 1 ? 'estudiante' : 'estudiantes' }}
                                                                    @if ($asig['dia_clase'] !== '')
                                                                        · {{ $asig['dia_clase'] }}
                                                                    @endif
                                                                </span>
                                                            </p>
                                                        </div>
                                                        <div class="flex shrink-0 items-center gap-1.5">
                                                            <a
                                                                href="{{ route('docente.grupo.notas', ['grupoId' => $asig['id']]) }}"
                                                                class="inline-flex h-7 items-center rounded-lg border border-slate-200 bg-white px-2.5 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50"
                                                            >
                                                                Notas
                                                            </a>
                                                            <a
                                                                href="{{ route('docente.grupo.asistencia', ['grupoId' => $asig['id']]) }}"
                                                                class="inline-flex h-7 items-center rounded-lg border border-slate-200 bg-white px-2.5 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50"
                                                            >
                                                                Asistencia
                                                            </a>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </article>
                        @empty
                            <div class="rounded-2xl border border-dashed border-slate-300 bg-slate-50/70 px-6 py-12 text-center">
                                <p class="text-sm font-semibold text-slate-700">No hay programas o cursos para este filtro</p>
                                <p class="mt-1 text-xs text-slate-500">
                                    Crea tu primer programa desde el panel izquierdo para organizar tus asignaturas, cupos y tarifas en Cobros y Pagos.
                                </p>
                            </div>
                        @endforelse
                    </div>
                </div>
            </section>
        </div>
    @endif

    {{-- MODAL: VINCULAR ASIGNATURAS --}}
    @if ($modalVincularAbierto)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
            wire:click.self="cerrarModalVincular"
            role="dialog"
            aria-modal="true"
            aria-labelledby="titulo-modal-vincular-programa"
        >
            <div class="flex max-h-[85vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl" wire:click.stop>
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 id="titulo-modal-vincular-programa" class="text-base font-bold text-slate-900">
                            Vincular asignaturas
                        </h3>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $programaVincularNombre }}</p>
                    </div>
                    <button
                        type="button"
                        wire:click="cerrarModalVincular"
                        aria-label="Cerrar modal"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                    >
                        &times;
                    </button>
                </div>

                <div class="flex-1 space-y-2 overflow-y-auto px-6 py-4">
                    @error('grupos')
                        <div class="mb-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700">
                            {{ $message }}
                        </div>
                    @enderror

                    @forelse ($gruposElegiblesVincular as $gOpt)
                        <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 px-3.5 py-2.5 transition hover:bg-slate-50">
                            <span class="flex min-w-0 items-center gap-3">
                                <input
                                    type="checkbox"
                                    value="{{ $gOpt['id'] }}"
                                    wire:model="gruposVincularSeleccionados"
                                    class="h-4 w-4 rounded border-slate-300 text-[#2563EB] focus:ring-[#2563EB]/30"
                                >
                                <span class="min-w-0">
                                    <span class="block truncate text-xs font-semibold text-slate-800">{{ $gOpt['materia_nombre'] }}</span>
                                    <span class="block truncate text-[11px] text-slate-500">{{ $gOpt['nombre'] }} · {{ (int) $gOpt['estudiantes_count'] }} estudiante(s)</span>
                                </span>
                            </span>
                            @if ($gOpt['programa_id'] !== null && (int) $gOpt['programa_id'] !== (int) $programaVincularId)
                                <span class="shrink-0 rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-700">
                                    En otro programa
                                </span>
                            @endif
                        </label>
                    @empty
                        <div class="rounded-xl border border-dashed border-slate-200 px-4 py-8 text-center text-xs text-slate-500">
                            No hay asignaturas disponibles compatibles con el ciclo de este programa.
                        </div>
                    @endforelse
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-100 px-6 py-4">
                    <button
                        type="button"
                        wire:click="cerrarModalVincular"
                        class="inline-flex h-9 items-center rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancelar
                    </button>
                    <button
                        type="button"
                        wire:click="guardarVinculacionGrupos"
                        wire:loading.attr="disabled"
                        wire:target="guardarVinculacionGrupos"
                        class="inline-flex h-9 items-center rounded-xl bg-[#2563EB] px-4 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:opacity-60"
                    >
                        Guardar vinculación
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL: CONFIRMAR ELIMINACIÓN --}}
    @if ($modalEliminarAbierto)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
            wire:click.self="cerrarModalEliminar"
            role="dialog"
            aria-modal="true"
            aria-labelledby="titulo-modal-eliminar-programa"
        >
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl" wire:click.stop>
                <h3 id="titulo-modal-eliminar-programa" class="text-base font-bold text-slate-900">
                    Eliminar programa
                </h3>
                <p class="mt-2 text-sm text-slate-600">
                    ¿Deseas eliminar <strong>{{ $programaEliminarNombre }}</strong>? Las asignaturas, estudiantes, notas y pagos registrados se conservarán intactos y solo quedarán desvinculados del programa.
                </p>
                <div class="mt-5 flex items-center justify-end gap-2">
                    <button
                        type="button"
                        wire:click="cerrarModalEliminar"
                        class="inline-flex h-9 items-center rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancelar
                    </button>
                    <button
                        type="button"
                        wire:click="confirmarEliminacion"
                        class="inline-flex h-9 items-center rounded-xl bg-rose-600 px-4 text-xs font-semibold text-white shadow-sm transition hover:bg-rose-700"
                    >
                        Eliminar programa
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
