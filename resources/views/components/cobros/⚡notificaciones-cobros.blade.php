@php
    use App\Models\CobroNotificacion;
@endphp

<div x-data>
    <template x-teleport="body">
        <div aria-live="polite">
            @if (count($toasts) > 0)
                <div class="fixed bottom-5 left-5 z-40 w-[calc(100vw-2.5rem)] max-w-sm space-y-2.5">
                    @if (count($toasts) > 1)
                        <div class="flex justify-start">
                            <button
                                type="button"
                                wire:click="descartarTodosToasts"
                                wire:loading.attr="disabled"
                                class="rounded-full border border-slate-200 bg-white/95 px-3 py-1 text-[11px] font-semibold text-slate-600 shadow-sm backdrop-blur transition hover:bg-slate-50 hover:text-slate-900 disabled:opacity-60"
                            >
                                Cerrar todos
                            </button>
                        </div>
                    @endif

                    @foreach ($toasts as $toast)
                        @php
                            $tipo = (string) ($toast['tipo'] ?? '');
                            $estilo = match ($tipo) {
                                CobroNotificacion::TIPO_DESCUENTO => [
                                    'borde' => 'border-emerald-200',
                                    'icono_caja' => 'bg-emerald-50 text-emerald-600',
                                    'badge_clases' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
                                    'badge_texto' => 'Descuento',
                                ],
                                CobroNotificacion::TIPO_RECORDATORIO_MORA => [
                                    'borde' => 'border-amber-200',
                                    'icono_caja' => 'bg-amber-50 text-amber-600',
                                    'badge_clases' => 'border-rose-200 bg-rose-50 text-rose-700',
                                    'badge_texto' => 'Recordatorio de pago',
                                ],
                                CobroNotificacion::TIPO_RECIBO_PAGO => [
                                    'borde' => 'border-blue-200',
                                    'icono_caja' => 'bg-blue-50 text-blue-600',
                                    'badge_clases' => 'border-blue-200 bg-blue-50 text-blue-700',
                                    'badge_texto' => 'Comprobante',
                                ],
                                default => [
                                    'borde' => 'border-slate-200',
                                    'icono_caja' => 'bg-slate-100 text-slate-600',
                                    'badge_clases' => 'border-slate-200 bg-slate-100 text-slate-700',
                                    'badge_texto' => 'Aviso',
                                ],
                            };
                        @endphp

                        <div
                            wire:key="cobro-toast-{{ $toast['id'] }}"
                            x-data="{ visible: true }"
                            x-show="visible"
                            x-transition:enter="transition ease-out duration-200"
                            x-transition:enter-start="opacity-0 -translate-x-4"
                            x-transition:enter-end="opacity-100 translate-x-0"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-start="opacity-100 translate-x-0"
                            x-transition:leave-end="opacity-0 -translate-x-4"
                            class="rounded-2xl border {{ $estilo['borde'] }} bg-white p-4 shadow-xl ring-1 ring-slate-900/5"
                        >
                            <div class="flex items-start gap-3">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl {{ $estilo['icono_caja'] }}">
                                    @if ($tipo === CobroNotificacion::TIPO_DESCUENTO)
                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 6h.008v.008H6V6z" />
                                        </svg>
                                    @elseif ($tipo === CobroNotificacion::TIPO_RECORDATORIO_MORA)
                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                                        </svg>
                                    @elseif ($tipo === CobroNotificacion::TIPO_RECIBO_PAGO)
                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    @else
                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                                        </svg>
                                    @endif
                                </div>

                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center justify-between gap-1.5">
                                        <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[10px] font-semibold {{ $estilo['badge_clases'] }}">
                                            {{ $estilo['badge_texto'] }}
                                        </span>

                                        @if (! empty($toast['fecha_texto']))
                                            <span class="text-[11px] text-slate-400">
                                                {{ $toast['fecha_texto'] }}
                                            </span>
                                        @endif
                                    </div>

                                    <p class="mt-1.5 text-sm font-bold text-slate-900">
                                        {{ $toast['titulo'] }}
                                    </p>

                                    @if (! empty($toast['mensaje']))
                                        <p class="mt-0.5 line-clamp-3 text-xs leading-relaxed text-slate-600">
                                            {{ $toast['mensaje'] }}
                                        </p>
                                    @endif

                                    <div class="mt-3 flex flex-wrap items-center gap-2">
                                        @if (! empty($toast['ver_recibo_url']))
                                            <a
                                                href="{{ $toast['ver_recibo_url'] }}"
                                                target="_blank"
                                                rel="noopener"
                                                class="inline-flex items-center rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-blue-700"
                                            >
                                                Ver recibo
                                            </a>
                                        @endif

                                        <button
                                            type="button"
                                            wire:click="marcarLeida({{ $toast['id'] }})"
                                            @click="visible = false"
                                            wire:loading.attr="disabled"
                                            class="inline-flex items-center rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 hover:text-slate-900 disabled:opacity-60"
                                        >
                                            Entendido
                                        </button>
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    wire:click="cerrarToast({{ $toast['id'] }})"
                                    @click="visible = false"
                                    wire:loading.attr="disabled"
                                    aria-label="Cerrar notificación"
                                    title="Cerrar notificación"
                                    class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-sm font-bold leading-none text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 disabled:opacity-60"
                                >
                                    ×
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </template>
</div>
