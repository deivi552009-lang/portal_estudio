@if (! empty($periodoSoloLectura))
    <div
        role="status"
        class="flex flex-wrap items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50/90 px-4 py-3 text-amber-900 shadow-sm"
    >
        <div class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <rect x="5" y="11" width="14" height="9" rx="2" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M8 11V8a4 4 0 018 0v3" />
            </svg>
        </div>
        <div class="min-w-0 flex-1">
            <p class="text-sm font-semibold leading-5">
                Período cerrado · Modo solo lectura
            </p>
            <p class="mt-0.5 text-xs leading-5 text-amber-800/90">
                {{ $detalle ?? 'Este ciclo está desactivado. Sus datos se conservan intactos como historial y no admiten cambios. Puedes reactivarlo desde Configuración de Períodos.' }}
            </p>
        </div>
    </div>
@endif
