@props([
    'mensaje' => null,
    'tipo' => 'success',
    'posicion' => 'docente',
    'duracion' => null,
])

@php
    $texto = is_string($mensaje) ? trim($mensaje) : '';
    $esError = $tipo === 'error';
    $duracionMs = is_int($duracion) && $duracion > 0
        ? $duracion
        : ($esError ? 7000 : 5000);
    $bottomClass = $posicion === 'estudiante' ? 'bottom-5' : 'bottom-[5.5rem]';
    $toastKey = 'toast-flash-'.$tipo.'-'.md5($texto).'-'.uniqid('', true);
@endphp

@if ($texto !== '')
    <div
        wire:key="{{ $toastKey }}"
        x-data="{
            visible: true,
            timer: null,
            duracion: {{ $duracionMs }},
            restante: {{ $duracionMs }},
            inicio: null,
            init() {
                this.programar();
            },
            programar() {
                this.limpiar();
                this.inicio = Date.now();
                this.timer = setTimeout(() => this.cerrar(), this.restante);
            },
            pausar() {
                if (this.timer === null || this.inicio === null) {
                    return;
                }
                clearTimeout(this.timer);
                this.timer = null;
                this.restante = Math.max(800, this.restante - (Date.now() - this.inicio));
            },
            reanudar() {
                if (!this.visible || this.timer !== null) {
                    return;
                }
                this.programar();
            },
            limpiar() {
                if (this.timer !== null) {
                    clearTimeout(this.timer);
                    this.timer = null;
                }
            },
            cerrar() {
                this.limpiar();
                this.visible = false;
            },
        }"
        x-show="visible"
        x-transition:enter="transform transition ease-out duration-250"
        x-transition:enter-start="translate-y-3 opacity-0"
        x-transition:enter-end="translate-y-0 opacity-100"
        x-transition:leave="transform transition ease-in duration-200"
        x-transition:leave-start="translate-y-0 opacity-100"
        x-transition:leave-end="translate-y-2 opacity-0"
        @mouseenter="pausar()"
        @mouseleave="reanudar()"
        role="{{ $esError ? 'alert' : 'status' }}"
        aria-live="polite"
        class="pointer-events-auto fixed right-5 z-[70] w-[calc(100vw-2.5rem)] max-w-sm {{ $bottomClass }}"
    >
        <div class="flex items-start gap-3 rounded-2xl border bg-white px-4 py-3 text-sm text-slate-800 shadow-xl ring-1 {{ $esError ? 'border-rose-200 ring-rose-100' : 'border-emerald-200 ring-emerald-100' }}">
            @if ($esError)
                <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-rose-100 text-rose-700">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"/>
                        <line x1="12" y1="8" x2="12" y2="12"/>
                        <line x1="12" y1="16" x2="12.01" y2="16"/>
                    </svg>
                </span>
            @else
                <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                    </svg>
                </span>
            @endif

            <p class="flex-1 pt-0.5 font-medium leading-snug text-slate-800">{{ $texto }}</p>

            <button
                type="button"
                @click="cerrar()"
                aria-label="Cerrar notificación"
                class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-base font-semibold text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
            >
                &times;
            </button>
        </div>
    </div>
@endif
