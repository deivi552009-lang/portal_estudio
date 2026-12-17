@php
    use App\Support\ReportePresentacion;
    use Illuminate\Support\Str;
@endphp

<div x-data>
    <template x-teleport="body">
        <div aria-live="polite">
            @if (count($toasts) > 0)
                <div class="fixed bottom-5 right-5 z-50 w-full max-w-sm space-y-2.5">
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
                        @php
                            $origen = (string) ($toast['origen'] ?? 'respuesta_estudiante');
                            $esReporteDocente = $origen === 'reporte_docente';
                        @endphp

                        @if ($esReporteDocente)
                            @php
                                $tipoDoc = (string) ($toast['tipo'] ?? '');
                                $tipoEtiquetaDoc = (string) ($toast['tipo_etiqueta'] ?? ReportePresentacion::etiquetaTipoDocente($tipoDoc));
                                $tipoClasesDoc = ReportePresentacion::clasesBadgeTipoDocente($tipoDoc);
                                $extractoDoc = Str::limit(trim((string) ($toast['mensaje'] ?? '')), 120);
                            @endphp

                            <div
                                wire:key="reporte-toast-reporte_docente-{{ $toast['id'] }}"
                                x-data="{ visible: true }"
                                x-show="visible"
                                x-transition:enter="transition ease-out duration-200"
                                x-transition:enter-start="opacity-0 translate-x-4"
                                x-transition:enter-end="opacity-100 translate-x-0"
                                x-transition:leave="transition ease-in duration-150"
                                x-transition:leave-start="opacity-100 translate-x-0"
                                x-transition:leave-end="opacity-0 translate-x-4"
                                class="rounded-2xl border border-indigo-200 bg-white p-4 shadow-xl ring-1 ring-slate-900/5"
                            >
                                <div class="flex items-start gap-3">
                                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                                        </svg>
                                    </div>

                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <p class="text-[11px] font-bold uppercase tracking-wide text-indigo-600">
                                                Nuevo reporte de tu docente
                                            </p>

                                            <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[10px] font-semibold {{ $tipoClasesDoc }}">
                                                {{ $tipoEtiquetaDoc }}
                                            </span>
                                        </div>

                                        <p class="mt-1 truncate text-sm font-bold text-slate-900">
                                            {{ $toast['tipo_etiqueta'] }} · {{ $toast['docente_nombre'] }}
                                        </p>

                                        @if ($extractoDoc !== '')
                                            <p class="mt-0.5 line-clamp-2 text-xs text-slate-600">
                                                {{ $extractoDoc }}
                                            </p>
                                        @endif

                                        <div class="mt-2.5 flex items-center gap-3">
                                            <a
                                                href="{{ route('estudiante.reportes', ['tab' => 'recibidos']) }}"
                                                @click="visible = false; $wire.cerrarToast({{ (int) $toast['id'] }}, 'reporte_docente')"
                                                class="inline-flex items-center rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-blue-700"
                                            >
                                                Ver reportes
                                            </a>

                                            @if (! empty($toast['materia_nombre']))
                                                <span class="truncate text-[11px] text-slate-400">
                                                    {{ $toast['materia_nombre'] }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        @click="visible = false; $wire.cerrarToast({{ (int) $toast['id'] }}, 'reporte_docente')"
                                        aria-label="Cerrar notificación"
                                        title="Cerrar notificación"
                                        class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-xs font-bold text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                    >
                                        ✕
                                    </button>
                                </div>
                            </div>
                        @else
                            @php
                                $estado = (string) ($toast['estado'] ?? '');
                                $estadoEtiqueta = ReportePresentacion::etiquetaEstado($estado);
                                $estadoClases = ReportePresentacion::clasesBadgeEstado($estado);
                                $extracto = Str::limit(trim((string) ($toast['respuesta_docente'] ?? '')), 120);
                            @endphp

                            <div
                                wire:key="reporte-toast-respuesta_estudiante-{{ $toast['id'] }}"
                                x-data="{ visible: true }"
                                x-show="visible"
                                x-transition:enter="transition ease-out duration-200"
                                x-transition:enter-start="opacity-0 translate-x-4"
                                x-transition:enter-end="opacity-100 translate-x-0"
                                x-transition:leave="transition ease-in duration-150"
                                x-transition:leave-start="opacity-100 translate-x-0"
                                x-transition:leave-end="opacity-0 translate-x-4"
                                class="rounded-2xl border border-blue-200 bg-white p-4 shadow-xl ring-1 ring-slate-900/5"
                            >
                                <div class="flex items-start gap-3">
                                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                                        </svg>
                                    </div>

                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <p class="text-[11px] font-bold uppercase tracking-wide text-blue-600">
                                                Respuesta a tu reporte
                                            </p>

                                            <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[10px] font-semibold {{ $estadoClases }}">
                                                {{ $estadoEtiqueta }}
                                            </span>
                                        </div>

                                        <p class="mt-1 truncate text-sm font-bold text-slate-900">
                                            {{ $toast['tipo_etiqueta'] }} · {{ $toast['docente_nombre'] }}
                                        </p>

                                        @if ($extracto !== '')
                                            <p class="mt-0.5 line-clamp-2 text-xs text-slate-600">
                                                {{ $extracto }}
                                            </p>
                                        @endif

                                        <div class="mt-2.5 flex items-center gap-3">
                                            <a
                                                href="{{ route('estudiante.reportes') }}"
                                                @click="visible = false; $wire.cerrarToast({{ (int) $toast['id'] }}, 'respuesta_estudiante')"
                                                class="inline-flex items-center rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-blue-700"
                                            >
                                                Ver reportes
                                            </a>

                                            @if (! empty($toast['materia_nombre']))
                                                <span class="truncate text-[11px] text-slate-400">
                                                    {{ $toast['materia_nombre'] }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        @click="visible = false; $wire.cerrarToast({{ (int) $toast['id'] }}, 'respuesta_estudiante')"
                                        aria-label="Cerrar notificación"
                                        title="Cerrar notificación"
                                        class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-xs font-bold text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                    >
                                        ✕
                                    </button>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    </template>
</div>
