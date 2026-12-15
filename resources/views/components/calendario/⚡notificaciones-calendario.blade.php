@php
    use App\Support\CalendarioPresentacion;
@endphp

<div class="relative">
    {{-- =========================================================
         CAMPANA DE NOTIFICACIONES EN HEADER
    ========================================================== --}}
    <div
        x-data="{ abierto: false }"
        @click.outside="abierto = false"
        @keydown.escape.window="abierto = false"
        class="relative"
    >
        <button
            type="button"
            @click="abierto = !abierto"
            aria-label="Notificaciones del calendario"
            title="Notificaciones del calendario"
            class="relative flex h-10 w-10 items-center justify-center rounded-full text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-100"
        >
            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .53-.21 1.04-.6 1.4L4 17h5m6 0a3 3 0 11-6 0" />
            </svg>

            @if ($noLeidas > 0)
                <span class="absolute right-0.5 top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold leading-none text-white ring-2 ring-white">
                    {{ $noLeidas > 99 ? '99+' : $noLeidas }}
                </span>
            @endif
        </button>

        {{-- Dropdown / Popover --}}
        <div
            x-show="abierto"
            x-cloak
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0 scale-95 translate-y-1"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-1"
            class="absolute right-0 z-50 mt-2 w-80 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl ring-1 ring-slate-900/5 sm:w-96"
        >
            {{-- Cabecera --}}
            <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                <div class="flex items-center gap-2">
                    <h3 class="text-sm font-bold text-slate-900">
                        Notificaciones del calendario
                    </h3>
                    @if ($noLeidas > 0)
                        <span class="inline-flex items-center rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700">
                            {{ $noLeidas }}
                        </span>
                    @endif
                </div>

                @if ($noLeidas > 0)
                    <button
                        type="button"
                        wire:click="marcarTodasLeidas"
                        wire:loading.attr="disabled"
                        wire:target="marcarTodasLeidas"
                        class="text-xs font-semibold text-blue-600 transition hover:text-blue-700 disabled:opacity-50"
                    >
                        Marcar todas
                    </button>
                @endif
            </div>

            {{-- Lista de notificaciones recientes --}}
            <div class="max-h-80 divide-y divide-slate-100 overflow-y-auto">
                @forelse ($notificaciones as $notif)
                    @php
                        $leida = (bool) ($notif['leida'] ?? false);
                        $fechaCorta = ! empty($notif['fecha_evento'])
                            ? CalendarioPresentacion::fechaCortaConDia((string) $notif['fecha_evento'])
                            : '';
                    @endphp
                    <button
                        type="button"
                        wire:key="header-notif-{{ $notif['id'] }}"
                        wire:click="marcarLeida({{ (int) $notif['id'] }})"
                        class="flex w-full items-start gap-3 px-4 py-3 text-left transition {{ $leida ? 'bg-white hover:bg-slate-50' : 'bg-blue-50/40 hover:bg-blue-50/70' }}"
                    >
                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $leida ? 'bg-slate-200' : 'bg-blue-600' }}"></span>

                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs {{ $leida ? 'font-medium text-slate-600' : 'font-bold text-slate-900' }}">
                                {{ $notif['titulo'] }}
                            </p>

                            @if (! empty($notif['mensaje']))
                                <p class="mt-0.5 line-clamp-2 text-xs text-slate-500">
                                    {{ $notif['mensaje'] }}
                                </p>
                            @endif

                            <p class="mt-1 text-[11px] font-medium text-slate-400">
                                {{ $fechaCorta }}@if (! empty($notif['hora_evento'])) · {{ $notif['hora_evento'] }}@endif
                            </p>
                        </div>
                    </button>
                @empty
                    <div class="px-4 py-8 text-center">
                        <p class="text-xs font-medium text-slate-500">
                            No tienes notificaciones del calendario.
                        </p>
                    </div>
                @endforelse
            </div>

            {{-- Pie --}}
            <div class="border-t border-slate-100 bg-slate-50/80 px-4 py-2.5 text-center">
                <a
                    href="{{ $urlNotificaciones }}"
                    @click="abierto = false"
                    class="inline-flex items-center gap-1 text-xs font-semibold text-blue-600 transition hover:text-blue-700"
                >
                    <span>Ver todas en el calendario</span>
                    <span aria-hidden="true">→</span>
                </a>
            </div>
        </div>
    </div>

    {{-- =========================================================
         TOASTS AUTOMÁTICOS AL ENTRAR (ESQUINA SUPERIOR DERECHA)
    ========================================================== --}}
    <div x-data>
        <template x-teleport="body">
            <div aria-live="polite">
                @if (count($toasts) > 0)
                    <div class="fixed top-24 right-5 z-50 w-full max-w-sm space-y-2.5">
                        @if (count($toasts) > 1)
                            <div class="flex justify-end">
                                <button
                                    type="button"
                                    @click="$wire.descartarTodosToasts()"
                                    class="rounded-full border border-slate-200 bg-white/95 px-3 py-1 text-[11px] font-semibold text-slate-600 shadow-sm backdrop-blur transition hover:bg-slate-50 hover:text-slate-900"
                                >
                                    Descartar todos
                                </button>
                            </div>
                        @endif

                        @foreach ($toasts as $toast)
                            <div
                                wire:key="calendario-toast-{{ $toast['id'] }}"
                                x-data="{
                                    visible: true,
                                    timerId: null,
                                    init() {
                                        this.timerId = setTimeout(() => {
                                            this.visible = false;
                                            this.$wire.cerrarToast({{ (int) $toast['id'] }});
                                        }, 8000);
                                    },
                                    pausar() {
                                        if (this.timerId !== null) {
                                            clearTimeout(this.timerId);
                                            this.timerId = null;
                                        }
                                    },
                                    reanudar() {
                                        if (this.visible && this.timerId === null) {
                                            this.timerId = setTimeout(() => {
                                                this.visible = false;
                                                this.$wire.cerrarToast({{ (int) $toast['id'] }});
                                            }, 8000);
                                        }
                                    },
                                    destroy() {
                                        this.pausar();
                                    }
                                }"
                                x-show="visible"
                                x-transition:enter="transition ease-out duration-200"
                                x-transition:enter-start="opacity-0 translate-x-4"
                                x-transition:enter-end="opacity-100 translate-x-0"
                                x-transition:leave="transition ease-in duration-150"
                                x-transition:leave-start="opacity-100 translate-x-0"
                                x-transition:leave-end="opacity-0 translate-x-4"
                                @mouseenter="pausar()"
                                @mouseleave="reanudar()"
                                class="rounded-2xl border border-blue-200 bg-white p-4 shadow-xl ring-1 ring-slate-900/5"
                            >
                                <div class="flex items-start gap-3">
                                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <rect x="3.5" y="5" width="17" height="15.5" rx="2" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 3v4M16 3v4M3.5 10h17" />
                                        </svg>
                                    </div>

                                    <div class="min-w-0 flex-1">
                                        <p class="text-[11px] font-bold uppercase tracking-wide text-blue-600">
                                            {{ ($toast['origen_tipo'] ?? '') === 'evento_creado' ? 'Calendario actualizado' : 'Hoy en tu calendario' }}
                                        </p>

                                        <p class="mt-0.5 truncate text-sm font-bold text-slate-900">
                                            {{ $toast['titulo'] }}
                                        </p>

                                        <p class="mt-0.5 text-xs text-slate-500">
                                            {{ $toast['mensaje'] }}@if (! empty($toast['hora_evento'])) · {{ $toast['hora_evento'] }}@endif
                                        </p>

                                        <div class="mt-2.5 flex items-center gap-3">
                                            @php
                                                $urlToast = ! empty($toast['fecha_evento']) && $urlCalendario !== '#'
                                                    ? $urlCalendario.'?fecha='.urlencode((string) $toast['fecha_evento'])
                                                    : $urlCalendario;
                                            @endphp
                                            <a
                                                href="{{ $urlToast }}"
                                                @click.prevent="pausar(); visible = false; $wire.abrirToastEnCalendario({{ (int) $toast['id'] }})"
                                                class="inline-flex items-center rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-blue-700"
                                            >
                                                Ver calendario
                                            </a>
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        @click="pausar(); visible = false; $wire.cerrarToast({{ (int) $toast['id'] }})"
                                        aria-label="Cerrar aviso"
                                        title="Cerrar aviso"
                                        class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-xs font-bold text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                    >
                                        ✕
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </template>
    </div>
</div>
