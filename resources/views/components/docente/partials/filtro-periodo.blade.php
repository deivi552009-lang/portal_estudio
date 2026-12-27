@if (! empty($tienePeriodosConfigurados))
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white px-4 py-2.5 shadow-sm">
        <div class="flex flex-wrap items-center gap-3">
            <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-slate-500">
                <svg class="h-4 w-4 text-blue-600" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <rect x="3.5" y="5" width="17" height="15.5" rx="2" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 3v4M16 3v4M3.5 10h17" />
                </svg>
                <span>Ciclo</span>
            </div>

            <label class="flex items-center gap-1.5 text-xs text-slate-500">
                <span class="sr-only">Año</span>
                <select
                    wire:model.live="anioFiltroPeriodo"
                    aria-label="Filtrar por año"
                    class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                >
                    @foreach ($aniosFiltroPeriodo as $anioOpcion)
                        <option value="{{ $anioOpcion }}">{{ $anioOpcion }}</option>
                    @endforeach
                </select>
            </label>

            <label class="flex items-center gap-1.5 text-xs text-slate-500">
                <span class="sr-only">Período o ciclo</span>
                <select
                    wire:model.live="periodoFiltroId"
                    aria-label="Filtrar por período o ciclo"
                    class="min-w-[220px] max-w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-800 transition focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                >
                    @foreach ($periodosFiltroOpciones as $opcionPeriodo)
                        <option value="{{ $opcionPeriodo['id'] }}">{{ $opcionPeriodo['etiqueta'] }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="flex items-center gap-2">
            @if (! empty($periodoSoloLectura))
                <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-800">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <rect x="5" y="11" width="14" height="9" rx="2" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 11V8a4 4 0 018 0v3" />
                    </svg>
                    Cerrado · Solo lectura
                </span>
            @else
                <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700">
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                    Activo
                </span>
            @endif
        </div>
    </div>
@endif
