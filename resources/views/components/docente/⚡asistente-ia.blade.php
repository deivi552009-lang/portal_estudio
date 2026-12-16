@php
    $sugerenciasRapidas = [
        'Explicarme cómo usar las guías',
        'Cómo configurar ponderaciones',
        'Resumen de mi trabajo docente',
        'Ideas para evaluar a mi grupo',
    ];
@endphp

<div
    id="docente-asistente-ia-root"
    class="asistente-ia-host"
    x-data="{
        modo: 'minimizado',
        mostrarHistorial: false,
        cargandoInicial: false,
        enviandoMensaje: false,
        mensajePendienteTexto: '',
        mensajePendienteHora: '',
        posX: null,
        posY: null,
        arrastrando: false,
        seMovio: false,
        inicioClienteX: 0,
        inicioClienteY: 0,
        inicioPosX: 0,
        inicioPosY: 0,
        ignorarClickHasta: 0,
        anchoPanel: 400,
        redimensionando: false,
        inicioResizeX: 0,
        inicioAnchoPanel: 400,
        resizeHandler: null,

        init() {
            const modoGuardado = localStorage.getItem('portal_estudio_ia_vista_modo');
            if (modoGuardado === 'minimizado' || modoGuardado === 'flotante' || modoGuardado === 'maximizado') {
                this.modo = modoGuardado;
            } else {
                this.modo = 'minimizado';
            }

            const posRaw = localStorage.getItem('portal_estudio_ia_burbuja_pos');
            if (posRaw) {
                try {
                    const parsed = JSON.parse(posRaw);
                    if (parsed && typeof parsed.x === 'number' && typeof parsed.y === 'number') {
                        this.posX = this.limitarX(parsed.x, 56);
                        this.posY = this.limitarY(parsed.y, 56);
                    }
                } catch (_) {}
            }

            const anchoGuardado = parseInt(localStorage.getItem('portal_estudio_ia_panel_ancho') || '400', 10);
            if (!isNaN(anchoGuardado)) {
                this.anchoPanel = Math.min(560, Math.max(340, anchoGuardado));
            }

            this.sincronizarShell();

            if (this.modo !== 'minimizado') {
                this.asegurarCargado();
                this.$nextTick(() => {
                    this.scrollAbajo();
                    this.ajustarAlturaInput();
                });
            }

            this.$watch('$wire.mensajeInput', () => {
                this.$nextTick(() => this.ajustarAlturaInput());
            });

            this.$nextTick(() => this.ajustarAlturaInput());

            this.resizeHandler = () => {
                if (this.posX !== null && this.posY !== null) {
                    this.posX = this.limitarX(this.posX, 56);
                    this.posY = this.limitarY(this.posY, 56);
                    localStorage.setItem('portal_estudio_ia_burbuja_pos', JSON.stringify({
                        x: this.posX,
                        y: this.posY,
                    }));
                }
                this.$nextTick(() => this.ajustarAlturaInput());
            };
            window.addEventListener('resize', this.resizeHandler);
        },

        destroy() {
            if (this.resizeHandler) {
                window.removeEventListener('resize', this.resizeHandler);
                this.resizeHandler = null;
            }
        },

        get estiloBurbuja() {
            if (this.posX !== null && this.posY !== null) {
                return 'left: ' + this.posX + 'px; top: ' + this.posY + 'px; right: auto; bottom: auto;';
            }

            return 'right: 1.25rem; bottom: 1.25rem;';
        },

        limitarX(x, ancho = 56) {
            const margen = 12;
            const vw = window.innerWidth || 1024;
            const max = Math.max(margen, vw - ancho - margen);

            return Math.round(Math.min(Math.max(x, margen), max));
        },

        limitarY(y, alto = 56) {
            const margen = 12;
            const vh = window.innerHeight || 768;
            const max = Math.max(margen, vh - alto - margen);

            return Math.round(Math.min(Math.max(y, margen), max));
        },

        sincronizarShell() {
            const shell = document.getElementById('docente-shell');
            if (!shell) {
                return;
            }
            shell.dataset.asistenteModo = this.modo;
            shell.style.setProperty('--ia-panel-ancho', this.anchoPanel + 'px');
        },

        cambiarModo(nuevoModo) {
            if (nuevoModo !== 'minimizado' && nuevoModo !== 'flotante' && nuevoModo !== 'maximizado') {
                return;
            }

            this.modo = nuevoModo;
            localStorage.setItem('portal_estudio_ia_vista_modo', nuevoModo);
            this.sincronizarShell();

            if (nuevoModo === 'minimizado') {
                this.mostrarHistorial = false;
                return;
            }

            if (nuevoModo === 'maximizado') {
                window.establecerSidebarDocente && window.establecerSidebarDocente(true);
            }

            this.asegurarCargado();
            this.$nextTick(() => {
                this.scrollAbajo();
                this.ajustarAlturaInput();
            });
        },

        alternarMaximizacion() {
            this.cambiarModo(this.modo === 'maximizado' ? 'flotante' : 'maximizado');
        },

        asegurarCargado() {
            if (this.$wire.cargado || this.cargandoInicial) {
                return;
            }

            this.cargandoInicial = true;
            Promise.resolve(this.$wire.cargarSiNecesario())
                .then(() => {
                    this.$nextTick(() => {
                        this.scrollAbajo();
                        this.ajustarAlturaInput();
                    });
                })
                .catch(() => {})
                .finally(() => {
                    this.cargandoInicial = false;
                });
        },

        scrollAbajo() {
            const cont = this.$refs.mensajesContenedor;
            if (cont) {
                cont.scrollTop = cont.scrollHeight;
            }
        },

        horaActualCorta() {
            const ahora = new Date();
            let horas = ahora.getHours();
            const minutos = String(ahora.getMinutes()).padStart(2, '0');
            const sufijo = horas >= 12 ? 'PM' : 'AM';
            horas = horas % 12;
            if (horas === 0) {
                horas = 12;
            }

            return horas + ':' + minutos + ' ' + sufijo;
        },

        ajustarAlturaInput() {
            const el = this.$refs.inputMensajeIa;
            if (!el) {
                return;
            }

            const panel = this.$refs.panelAsistenteIa;
            const altoPanel = panel ? panel.clientHeight : 0;
            const esMaximizado = this.modo === 'maximizado';
            const topeBase = esMaximizado ? 168 : 140;
            const piso = esMaximizado ? 96 : 84;
            const proporcion = esMaximizado ? 0.28 : 0.26;
            const maxAltura = altoPanel > 0
                ? Math.min(topeBase, Math.max(piso, Math.floor(altoPanel * proporcion)))
                : topeBase;

            const cont = this.$refs.mensajesContenedor;
            const scrollTopAnterior = cont ? cont.scrollTop : 0;
            const alturaAnterior = el.offsetHeight;
            const estabaCercaDelFinal = cont
                ? (cont.scrollHeight - cont.scrollTop - cont.clientHeight) <= 48
                : false;

            el.style.maxHeight = maxAltura + 'px';
            el.style.height = 'auto';

            if (el.scrollHeight === 0) {
                el.style.overflowY = 'hidden';
                return;
            }

            const borde = Math.max(0, el.offsetHeight - el.clientHeight);
            const alturaNecesaria = el.scrollHeight + borde;
            const altura = Math.min(alturaNecesaria, maxAltura);
            el.style.height = altura + 'px';
            el.style.overflowY = alturaNecesaria > maxAltura ? 'auto' : 'hidden';

            if (cont) {
                const delta = el.offsetHeight - alturaAnterior;
                if (estabaCercaDelFinal) {
                    cont.scrollTop = cont.scrollHeight;
                    this.$nextTick(() => this.scrollAbajo());
                } else {
                    cont.scrollTop = Math.max(0, scrollTopAnterior + (delta > 0 ? delta : 0));
                }
            }
        },

        enviarFormulario() {
            if (this.enviandoMensaje) {
                return;
            }

            const el = this.$refs.inputMensajeIa;
            if (el && el.disabled) {
                return;
            }

            const texto = String((el ? el.value : this.$wire.mensajeInput) ?? '').trim();
            if (texto === '') {
                return;
            }

            this.enviandoMensaje = true;
            this.mensajePendienteTexto = texto;
            this.mensajePendienteHora = this.horaActualCorta();

            if (el) {
                el.value = '';
            }
            if (this.$wire && typeof this.$wire.set === 'function') {
                this.$wire.set('mensajeInput', '', false);
            }

            this.ajustarAlturaInput();
            this.$nextTick(() => this.scrollAbajo());

            Promise.resolve(this.$wire.enviarMensaje(texto))
                .catch(() => {})
                .finally(() => {
                    this.enviandoMensaje = false;
                    this.mensajePendienteTexto = '';
                    this.mensajePendienteHora = '';
                    this.$nextTick(() => {
                        const input = this.$refs.inputMensajeIa;
                        if (
                            input
                            && typeof this.$wire.mensajeInput === 'string'
                            && this.$wire.mensajeInput !== ''
                            && input.value.trim() === ''
                        ) {
                            input.value = this.$wire.mensajeInput;
                        }
                        this.ajustarAlturaInput();
                        this.scrollAbajo();
                    });
                });
        },

        enviarSugerencia(texto) {
            const limpio = typeof texto === 'string' ? texto.trim() : '';
            if (limpio === '' || this.enviandoMensaje) {
                return;
            }

            this.enviandoMensaje = true;
            this.mensajePendienteTexto = limpio;
            this.mensajePendienteHora = this.horaActualCorta();

            const el = this.$refs.inputMensajeIa;
            if (el) {
                el.value = '';
            }
            if (this.$wire && typeof this.$wire.set === 'function') {
                this.$wire.set('mensajeInput', '', false);
            }

            this.ajustarAlturaInput();
            this.$nextTick(() => this.scrollAbajo());

            Promise.resolve(this.$wire.usarSugerencia(limpio))
                .catch(() => {})
                .finally(() => {
                    this.enviandoMensaje = false;
                    this.mensajePendienteTexto = '';
                    this.mensajePendienteHora = '';
                    this.$nextTick(() => {
                        const input = this.$refs.inputMensajeIa;
                        if (
                            input
                            && typeof this.$wire.mensajeInput === 'string'
                            && this.$wire.mensajeInput !== ''
                            && input.value.trim() === ''
                        ) {
                            input.value = this.$wire.mensajeInput;
                        }
                        this.ajustarAlturaInput();
                        this.scrollAbajo();
                    });
                });
        },

        manejarEnterInput(event) {
            if (event.shiftKey || event.isComposing) {
                return;
            }
            event.preventDefault();
            if (this.enviandoMensaje) {
                return;
            }
            const el = event.currentTarget;
            if (!el || el.disabled || el.value.trim() === '') {
                return;
            }
            this.enviarFormulario();
        },

        iniciarArrastre(event) {
            if (event.button !== undefined && event.button !== 0) {
                return;
            }

            const rect = event.currentTarget.getBoundingClientRect();
            this.arrastrando = true;
            this.seMovio = false;
            this.inicioClienteX = event.clientX;
            this.inicioClienteY = event.clientY;
            this.inicioPosX = rect.left;
            this.inicioPosY = rect.top;

            try {
                event.currentTarget.setPointerCapture(event.pointerId);
            } catch (_) {}
        },

        moverArrastre(event) {
            if (!this.arrastrando) {
                return;
            }

            const dx = event.clientX - this.inicioClienteX;
            const dy = event.clientY - this.inicioClienteY;
            const distancia = Math.hypot(dx, dy);

            if (!this.seMovio && distancia <= 5) {
                return;
            }

            this.seMovio = true;
            const rect = event.currentTarget.getBoundingClientRect();
            const ancho = rect.width || 56;
            const alto = rect.height || 56;

            this.posX = this.limitarX(this.inicioPosX + dx, ancho);
            this.posY = this.limitarY(this.inicioPosY + dy, alto);
        },

        finalizarArrastre(event, permitirAbrir) {
            if (!this.arrastrando) {
                return;
            }

            this.arrastrando = false;

            try {
                if (event.currentTarget.hasPointerCapture && event.currentTarget.hasPointerCapture(event.pointerId)) {
                    event.currentTarget.releasePointerCapture(event.pointerId);
                }
            } catch (_) {}

            if (this.seMovio) {
                if (this.posX !== null && this.posY !== null) {
                    localStorage.setItem('portal_estudio_ia_burbuja_pos', JSON.stringify({
                        x: this.posX,
                        y: this.posY,
                    }));
                }
                this.ignorarClickHasta = Date.now() + 300;
                return;
            }

            if (permitirAbrir) {
                this.ignorarClickHasta = Date.now() + 300;
                this.cambiarModo('flotante');
            }
        },

        manejarClickBurbuja() {
            if (Date.now() < this.ignorarClickHasta) {
                return;
            }

            this.cambiarModo('flotante');
        },

        iniciarRedimension(event) {
            if (this.modo !== 'maximizado' || window.innerWidth < 1024) {
                return;
            }

            event.preventDefault();
            this.redimensionando = true;
            this.inicioResizeX = event.clientX;
            this.inicioAnchoPanel = this.anchoPanel;

            try {
                event.currentTarget.setPointerCapture(event.pointerId);
            } catch (_) {}
        },

        moverRedimension(event) {
            if (!this.redimensionando) {
                return;
            }

            const delta = this.inicioResizeX - event.clientX;
            this.anchoPanel = Math.min(560, Math.max(340, Math.round(this.inicioAnchoPanel + delta)));
            this.sincronizarShell();
            this.$nextTick(() => this.ajustarAlturaInput());
        },

        finalizarRedimension(event) {
            if (!this.redimensionando) {
                return;
            }

            this.redimensionando = false;

            try {
                if (event.currentTarget.hasPointerCapture && event.currentTarget.hasPointerCapture(event.pointerId)) {
                    event.currentTarget.releasePointerCapture(event.pointerId);
                }
            } catch (_) {}

            localStorage.setItem('portal_estudio_ia_panel_ancho', String(this.anchoPanel));
            this.$nextTick(() => this.ajustarAlturaInput());
        },

        abrirConPrompt(detalle) {
            const prompt = detalle && typeof detalle.prompt === 'string' ? detalle.prompt.trim() : '';
            if (!prompt) {
                return;
            }

            const grupoId = detalle.grupoId !== undefined && detalle.grupoId !== null && detalle.grupoId !== ''
                ? Number(detalle.grupoId)
                : null;

            if (this.modo === 'minimizado') {
                this.modo = 'flotante';
                localStorage.setItem('portal_estudio_ia_vista_modo', 'flotante');
                this.sincronizarShell();
            }

            this.mostrarHistorial = false;
            this.cargandoInicial = true;

            Promise.resolve(this.$wire.prepararPromptContextual(prompt, Number.isFinite(grupoId) ? grupoId : null))
                .then(() => {
                    this.$nextTick(() => {
                        this.scrollAbajo();
                        const input = this.$refs.inputMensajeIa;
                        if (input) {
                            this.ajustarAlturaInput();
                            input.focus();
                            const fin = input.value.length;
                            try {
                                input.setSelectionRange(fin, fin);
                            } catch (_) {}
                        }
                    });
                })
                .catch(() => {})
                .finally(() => {
                    this.cargandoInicial = false;
                });
        }
    }"
    @asistente-ia-scroll-abajo.window="$nextTick(() => { scrollAbajo(); ajustarAlturaInput(); })"
    @abrir-asistente-ia-prompt.window="abrirConPrompt($event.detail)"
>
    {{-- =========================================================
         MODO 1: BURBUJA FLOTANTE MINIMIZADA (ARRASTRABLE)
    ========================================================== --}}
    <button
        type="button"
        x-cloak
        x-show="modo === 'minimizado'"
        :style="estiloBurbuja"
        @pointerdown="iniciarArrastre($event)"
        @pointermove="moverArrastre($event)"
        @pointerup="finalizarArrastre($event, true)"
        @pointercancel="finalizarArrastre($event, false)"
        @click="manejarClickBurbuja()"
        title="Asistente de Portal Estudio"
        aria-label="Abrir Asistente de Portal Estudio"
        class="asistente-ia-burbuja fixed z-50 flex h-14 w-14 cursor-grab touch-none select-none items-center justify-center rounded-full bg-blue-600 text-white shadow-xl ring-2 ring-white/80 transition-colors hover:bg-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-200 active:cursor-grabbing"
    >
        <svg class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m-4 4h8a4 4 0 014 4v3a4 4 0 01-4 4H8a4 4 0 01-4-4v-3a4 4 0 014-4z" />
            <circle cx="9.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
            <circle cx="14.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 16.5h5" />
        </svg>
    </button>

    {{-- =========================================================
         MODO 2 (FLOTANTE) Y MODO 3 (MAXIMIZADO A LA DERECHA)
    ========================================================== --}}
    <section
        x-ref="panelAsistenteIa"
        x-cloak
        x-show="modo !== 'minimizado'"
        aria-label="Asistente de Portal Estudio"
        :class="modo === 'maximizado'
            ? 'fixed inset-0 z-50 flex flex-col overflow-hidden bg-white lg:relative lg:inset-auto lg:z-auto lg:h-full lg:w-full lg:rounded-none lg:border-0 lg:shadow-none'
            : 'fixed inset-0 z-50 flex flex-col overflow-hidden bg-white lg:inset-auto lg:bottom-5 lg:right-5 lg:z-50 lg:h-[540px] lg:max-h-[calc(100vh-5.5rem)] lg:w-[380px] lg:max-w-[calc(100vw-2rem)] lg:rounded-2xl lg:border lg:border-slate-200 lg:shadow-2xl'"
        class="asistente-ia-panel"
    >
        {{-- Borde izquierdo arrastrable en Modo 3 (solo escritorio) --}}
        <div
            x-show="modo === 'maximizado'"
            @pointerdown="iniciarRedimension($event)"
            @pointermove="moverRedimension($event)"
            @pointerup="finalizarRedimension($event)"
            @pointercancel="finalizarRedimension($event)"
            title="Arrastra para ajustar el ancho"
            aria-hidden="true"
            class="absolute inset-y-0 left-0 z-20 hidden w-1.5 cursor-col-resize transition-colors hover:bg-blue-400/50 lg:block"
        ></div>

        {{-- Encabezado azul --}}
        <header class="flex shrink-0 items-center justify-between gap-2 bg-blue-600 px-3.5 py-3 text-white">
            <div class="flex min-w-0 items-center gap-2.5">
                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-white/15 text-white">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m-4 4h8a4 4 0 014 4v3a4 4 0 01-4 4H8a4 4 0 01-4-4v-3a4 4 0 014-4z" />
                        <circle cx="9.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
                        <circle cx="14.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 16.5h5" />
                    </svg>
                </div>

                <div class="min-w-0">
                    <h2 class="truncate text-sm font-bold leading-tight">
                        Asistente de Portal Estudio
                    </h2>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-1">
                {{-- Botón historial/conversaciones --}}
                <button
                    type="button"
                    @click="mostrarHistorial = !mostrarHistorial; if (mostrarHistorial) asegurarCargado()"
                    :class="mostrarHistorial ? 'bg-white/25' : 'hover:bg-white/15'"
                    title="Historial de conversaciones"
                    aria-label="Historial de conversaciones"
                    class="flex h-7 w-7 items-center justify-center rounded-lg text-white transition"
                >
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 2.5" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.5 12a8.5 8.5 0 102.2-5.7L3.5 8.5M3.5 4.5v4h4" />
                    </svg>
                </button>

                {{-- Botón Nueva conversación --}}
                <button
                    type="button"
                    wire:click="nuevaConversacion"
                    @click="mostrarHistorial = false"
                    title="Nueva conversación"
                    aria-label="Nueva conversación"
                    class="rounded-lg bg-white/15 px-2 py-1 text-xs font-semibold text-white transition hover:bg-white/25"
                >
                    Nueva
                </button>

                {{-- Botón alternar Maximizar / Ventana flotante --}}
                <button
                    type="button"
                    @click="alternarMaximizacion()"
                    :title="modo === 'maximizado' ? 'Ventana flotante' : 'Maximizar a la derecha'"
                    :aria-label="modo === 'maximizado' ? 'Cambiar a ventana flotante' : 'Maximizar a la derecha'"
                    class="flex h-7 w-7 items-center justify-center rounded-lg text-white transition hover:bg-white/15"
                >
                    <svg x-show="modo !== 'maximizado'" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7" />
                    </svg>
                    <svg x-show="modo === 'maximizado'" x-cloak class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 14h6v6M20 10h-6V4M14 10l7-7M10 14l-7 7" />
                    </svg>
                </button>

                {{-- Botón Minimizar (—) --}}
                <button
                    type="button"
                    @click="cambiarModo('minimizado')"
                    title="Minimizar"
                    aria-label="Minimizar asistente"
                    class="flex h-7 w-7 items-center justify-center rounded-lg text-sm font-bold text-white transition hover:bg-white/15"
                >
                    —
                </button>

                {{-- Botón Cerrar (×) --}}
                <button
                    type="button"
                    @click="cambiarModo('minimizado')"
                    title="Cerrar"
                    aria-label="Cerrar asistente"
                    class="flex h-7 w-7 items-center justify-center rounded-lg text-base font-bold text-white transition hover:bg-white/15"
                >
                    ×
                </button>
            </div>
        </header>

        {{-- Panel desplegable de historial / conversaciones --}}
        <div
            x-cloak
            x-show="mostrarHistorial"
            class="shrink-0 border-b border-slate-200 bg-slate-50 px-3 py-2.5"
        >
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    Conversaciones ({{ count($conversaciones) }})
                </span>

                <button
                    type="button"
                    wire:click="alternarArchivadas"
                    class="text-xs font-semibold text-blue-600 transition hover:text-blue-700"
                >
                    {{ $mostrarArchivadas ? 'Ocultar archivadas' : 'Mostrar archivadas' }}
                </button>
            </div>

            <div class="mt-2 max-h-52 space-y-1.5 overflow-y-auto pr-0.5">
                @if (! $cargado)
                    <p class="py-3 text-center text-xs text-slate-500">
                        Cargando conversaciones...
                    </p>
                @elseif ($conversaciones === [])
                    <p class="py-3 text-center text-xs text-slate-500">
                        No tienes conversaciones guardadas.
                    </p>
                @else
                    @foreach ($conversaciones as $conv)
                        <div
                            wire:key="ia-conv-{{ $conv['id'] }}"
                            x-data="{ confirmando: false }"
                            class="flex items-center justify-between gap-2 rounded-xl border px-2.5 py-2 transition {{ $conv['id'] === $conversacionActivaId ? 'border-blue-300 bg-blue-50/80' : 'border-slate-200 bg-white hover:border-slate-300' }}"
                        >
                            <button
                                type="button"
                                wire:click="seleccionarConversacion({{ $conv['id'] }})"
                                @click="mostrarHistorial = false"
                                class="min-w-0 flex-1 text-left"
                            >
                                <div class="flex items-center gap-1.5">
                                    <span class="truncate text-xs font-semibold text-slate-800">
                                        {{ $conv['titulo'] }}
                                    </span>

                                    @if ($conv['archivada'])
                                        <span class="shrink-0 rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600">
                                            Archivada
                                        </span>
                                    @endif
                                </div>

                                <p class="mt-0.5 truncate text-[11px] text-slate-400">
                                    {{ $conv['mensajes_count'] }} {{ $conv['mensajes_count'] === 1 ? 'mensaje' : 'mensajes' }}@if ($conv['ultima_interaccion'] !== '') · {{ $conv['ultima_interaccion'] }}@endif
                                </p>
                            </button>

                            <div class="flex shrink-0 items-center gap-1">
                                @if (! $conv['archivada'])
                                    <button
                                        type="button"
                                        wire:click="archivarConversacion({{ $conv['id'] }})"
                                        wire:loading.attr="disabled"
                                        title="Archivar conversación"
                                        aria-label="Archivar conversación"
                                        class="flex h-7 w-7 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 disabled:opacity-50"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M5 6v12a2 2 0 002 2h10a2 2 0 002-2V6M10 11h4" />
                                        </svg>
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        wire:click="restaurarConversacion({{ $conv['id'] }})"
                                        wire:loading.attr="disabled"
                                        title="Restaurar conversación"
                                        aria-label="Restaurar conversación"
                                        class="flex h-7 w-7 items-center justify-center rounded-lg text-emerald-600 transition hover:bg-emerald-50 hover:text-emerald-700 disabled:opacity-50"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                                        </svg>
                                    </button>
                                @endif

                                <button
                                    type="button"
                                    x-show="!confirmando"
                                    @click.stop="confirmando = true"
                                    title="Eliminar conversación"
                                    aria-label="Eliminar conversación"
                                    class="flex h-7 w-7 items-center justify-center rounded-lg text-slate-400 transition hover:bg-red-50 hover:text-red-600"
                                >
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V4h6v3M6 7l1 13a1 1 0 001 1h8a1 1 0 001-1l1-13" />
                                    </svg>
                                </button>

                                <div x-show="confirmando" x-cloak class="flex items-center gap-1">
                                    <button
                                        type="button"
                                        wire:click="eliminarConversacion({{ $conv['id'] }})"
                                        wire:loading.attr="disabled"
                                        @click="confirmando = false"
                                        class="rounded bg-red-600 px-1.5 py-0.5 text-[10px] font-semibold text-white transition hover:bg-red-700 disabled:opacity-50"
                                    >
                                        Sí
                                    </button>
                                    <button
                                        type="button"
                                        @click.stop="confirmando = false"
                                        class="rounded border border-slate-200 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 transition hover:bg-slate-100"
                                    >
                                        No
                                    </button>
                                </div>
                            </div>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>

        {{-- Avisos discretos --}}
        @if (! $tablasDisponibles || ! $iaHabilitada || $alertaPresupuesto || $errorAsistente)
            <div class="shrink-0 space-y-1.5 border-b border-slate-100 bg-slate-50/70 px-3.5 py-2">
                @if (! $tablasDisponibles)
                    <div class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                        El módulo del asistente aún no está disponible en la base de datos.
                    </div>
                @elseif (! $iaHabilitada)
                    <div class="rounded-xl border border-slate-200 bg-slate-100 px-3 py-2 text-xs text-slate-600">
                        El asistente de IA está deshabilitado en este momento.
                    </div>
                @endif

                @if ($alertaPresupuesto)
                    <div class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                        {{ $alertaPresupuesto }}
                    </div>
                @endif

                @if ($errorAsistente)
                    <div class="flex items-start justify-between gap-2 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
                        <span>{{ $errorAsistente }}</span>
                        <button
                            type="button"
                            wire:click="limpiarError"
                            aria-label="Cerrar aviso de error"
                            class="shrink-0 font-bold text-red-500 transition hover:text-red-700"
                        >
                            ×
                        </button>
                    </div>
                @endif
            </div>
        @endif

        {{-- Área de mensajes --}}
        <div
            x-ref="mensajesContenedor"
            class="flex-1 min-h-0 space-y-4 overflow-y-auto bg-white px-4 py-4"
        >
            {{-- Estado de carga inicial --}}
            <div
                style="display: none;"
                wire:loading.flex
                wire:target="cargarSiNecesario"
                class="items-center justify-center py-8 text-xs font-medium text-slate-400"
            >
                Cargando historial del asistente...
            </div>

            @if ($mensajes === [])
                {{-- Estado vacío / bienvenida --}}
                <div x-show="!enviandoMensaje" wire:loading.remove wire:target="cargarSiNecesario" class="flex flex-col items-center px-2 pt-4 text-center">
                    <div class="flex h-14 w-14 items-center justify-center rounded-full bg-blue-600 text-white shadow-md ring-4 ring-blue-50">
                        <svg class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m-4 4h8a4 4 0 014 4v3a4 4 0 01-4 4H8a4 4 0 01-4-4v-3a4 4 0 014-4z" />
                            <circle cx="9.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
                            <circle cx="14.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 16.5h5" />
                        </svg>
                    </div>

                    <p class="mt-4 max-w-xs text-sm font-medium leading-relaxed text-slate-700">
                        ¡Hola, {{ $nombreDocente }}! Soy tu asistente de Portal Estudio. ¿En qué puedo ayudarte hoy?
                    </p>

                    <div class="mt-5 flex flex-wrap justify-center gap-2">
                        @foreach ($sugerenciasRapidas as $sugerencia)
                            <button
                                type="button"
                                @click="enviarSugerencia(@js($sugerencia))"
                                :disabled="enviandoMensaje || {{ (! $iaHabilitada || ! $tablasDisponibles) ? 'true' : 'false' }}"
                                wire:loading.attr="disabled"
                                wire:target="enviarMensaje,usarSugerencia"
                                @disabled(! $iaHabilitada || ! $tablasDisponibles)
                                class="rounded-full border border-blue-200 bg-blue-50/70 px-3 py-1.5 text-xs font-medium text-blue-700 transition hover:border-blue-300 hover:bg-blue-100 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {{ $sugerencia }}
                            </button>
                        @endforeach
                    </div>
                </div>
            @else
                @foreach ($mensajes as $msg)
                    @if ($msg['rol'] === 'user')
                        <div
                            wire:key="ia-msg-{{ $msg['id'] }}"
                            class="flex items-end justify-end gap-2"
                        >
                            <div class="max-w-[82%] rounded-2xl rounded-br-sm bg-blue-100 px-3.5 py-2.5 text-sm leading-relaxed text-slate-800">
                                <p class="whitespace-pre-wrap break-words">{{ $msg['contenido'] }}</p>
                                @if ($msg['hora'] !== '')
                                    <p class="mt-1 text-right text-[10px] font-medium text-slate-500">
                                        {{ $msg['hora'] }}
                                    </p>
                                @endif
                            </div>

                            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white shadow-sm">
                                {{ $inicialesDocente }}
                            </div>
                        </div>
                    @else
                        <div
                            wire:key="ia-msg-{{ $msg['id'] }}"
                            class="flex items-end justify-start gap-2"
                        >
                            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-600 text-white shadow-sm">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m-4 4h8a4 4 0 014 4v3a4 4 0 01-4 4H8a4 4 0 01-4-4v-3a4 4 0 014-4z" />
                                    <circle cx="9.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
                                    <circle cx="14.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
                                </svg>
                            </div>

                            <div class="max-w-[82%] rounded-2xl rounded-bl-sm bg-slate-100 px-3.5 py-2.5 text-sm leading-relaxed text-slate-800">
                                <p class="whitespace-pre-wrap break-words">{!! $this->formatearMensajeAsistenteHtml($msg['contenido']) !!}</p>
                                @if ($msg['hora'] !== '')
                                    <p class="mt-1 text-[10px] font-medium text-slate-400">
                                        {{ $msg['hora'] }}
                                    </p>
                                @endif
                            </div>
                        </div>
                    @endif
                @endforeach
            @endif

            {{-- Banner de resultado de confirmación o rechazo --}}
            @if ($avisoAccion)
                <div class="flex items-start justify-between gap-2 rounded-2xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-800">
                    <div class="space-y-1">
                        <p class="font-medium leading-relaxed">{{ $avisoAccion }}</p>
                        @if ($urlAccionConfirmada || $urlSecundariaAccionConfirmada || $urlTerciariaAccionConfirmada)
                            <div class="flex flex-wrap items-center gap-3">
                                @if ($urlAccionConfirmada)
                                    <a
                                        href="{{ $urlAccionConfirmada }}"
                                        @if (str_contains((string) $urlAccionConfirmada, '/ver'))
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        @endif
                                        class="inline-flex items-center gap-1 font-semibold text-emerald-700 underline transition hover:text-emerald-900"
                                    >
                                        {{ $textoUrlAccionConfirmada ?: 'Ir a Mis borradores' }}
                                    </a>
                                @endif
                                @if ($urlSecundariaAccionConfirmada)
                                    <a
                                        href="{{ $urlSecundariaAccionConfirmada }}"
                                        class="inline-flex items-center gap-1 font-semibold text-emerald-700 underline transition hover:text-emerald-900"
                                    >
                                        {{ $textoUrlSecundariaAccionConfirmada ?: 'Ir a Guías de Estudio' }}
                                    </a>
                                @endif
                                @if ($urlTerciariaAccionConfirmada)
                                    <a
                                        href="{{ $urlTerciariaAccionConfirmada }}"
                                        class="inline-flex items-center gap-1 font-semibold text-emerald-700 underline transition hover:text-emerald-900"
                                    >
                                        {{ $textoUrlTerciariaAccionConfirmada ?: 'Ir a Guías de Estudio' }}
                                    </a>
                                @endif
                            </div>
                        @endif
                    </div>
                    <button
                        type="button"
                        wire:click="limpiarAvisoAccion"
                        aria-label="Cerrar aviso de acción"
                        class="shrink-0 font-bold text-emerald-600 transition hover:text-emerald-800"
                    >
                        ×
                    </button>
                </div>
            @endif

            {{-- Tarjetas de propuestas pendientes de confirmación explícita --}}
            @foreach ($accionesPendientes as $accion)
                @php
                    $resumen = is_array($accion['resumen'] ?? null) ? $accion['resumen'] : [];
                    $muestra = is_array($resumen['muestra_preguntas'] ?? null) ? $resumen['muestra_preguntas'] : [];
                    $editandoEsta = $accionEditandoId === (int) $accion['id'];
                    $herramientaAccion = (string) ($accion['herramienta'] ?? '');
                    $esTaller = $herramientaAccion === 'crear_borrador_taller';
                    $esValoracion = $herramientaAccion === 'aplicar_valoracion_abierta_confirmada';
                    $esCrearGuia = $herramientaAccion === 'crear_borrador_guia_estudio';
                    $esEditarGuia = $herramientaAccion === 'editar_borrador_guia_estudio';
                    $esEliminarContenidoGuia = $herramientaAccion === 'eliminar_contenido_guia_estudio';
                    $esGuiaEstudio = $esCrearGuia || $esEditarGuia || $esEliminarContenidoGuia;
                    $valoracionesResumen = is_array($resumen['valoraciones'] ?? null) ? $resumen['valoraciones'] : [];
                    $elementosEliminadosResumen = is_array($resumen['elementos_eliminados'] ?? null) ? $resumen['elementos_eliminados'] : [];
                    $tipoEtiqueta = $esTaller
                        ? (string) ($resumen['tipo_etiqueta'] ?? ucfirst((string) ($resumen['tipo'] ?? 'Taller')))
                        : (($resumen['tipo'] ?? '') === 'parcial' ? 'Parcial' : 'Quiz');
                    $porcentajeTexto = isset($resumen['porcentaje']) && $resumen['porcentaje'] !== null
                        ? rtrim(rtrim(number_format((float) $resumen['porcentaje'], 2, '.', ''), '0'), '.').' %'
                        : 'Sin porcentaje';
                @endphp

                <div
                    wire:key="ia-accion-{{ $accion['id'] }}"
                    class="rounded-2xl border {{ $esEliminarContenidoGuia ? 'border-rose-200 bg-rose-50/50' : 'border-blue-200 bg-blue-50/60' }} p-3.5 text-xs text-slate-700 shadow-sm"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-amber-800">
                            Pendiente de confirmación
                        </span>
                        <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold {{ $esEliminarContenidoGuia ? 'text-rose-700 ring-rose-200' : 'text-blue-700 ring-blue-200' }} ring-1">
                            @if ($esValoracion)
                                Solo evaluación digital · Sin traslado oficial
                            @elseif ($esCrearGuia)
                                Solo borrador · Guía PDF + Temario
                            @elseif ($esEditarGuia)
                                {{ ($resumen['estado_destino'] ?? '') === 'publicada' ? 'Edición de guía publicada · PDF' : 'Edición de borrador · Guía PDF' }}
                            @elseif ($esEliminarContenidoGuia)
                                {{ ($resumen['estado_destino'] ?? '') === 'publicada' ? 'Eliminar contenido · Guía publicada' : 'Eliminar contenido · Borrador' }}
                            @elseif ($esTaller)
                                Solo borrador · PDF independiente
                            @else
                                Solo borrador
                            @endif
                        </span>
                    </div>

                    <h3 class="mt-2 text-sm font-bold text-slate-900">
                        {{ $esValoracion ? ($resumen['evaluacion_titulo'] ?? ($resumen['accion'] ?? 'Aplicar valoración')) : ($resumen['titulo'] ?? ($resumen['accion'] ?? 'Propuesta de borrador')) }}
                    </h3>

                    @if (! empty($resumen['materia']))
                        <p class="mt-0.5 text-[11px] font-medium text-slate-600">
                            {{ $resumen['materia'] }}@if (! empty($resumen['semestre']) && ! empty($resumen['anio'])) · Semestre {{ $resumen['semestre'] }} · {{ $resumen['anio'] }}@endif
                        </p>
                    @endif

                    @if ($esValoracion)
                        <dl class="mt-2.5 grid grid-cols-2 gap-x-3 gap-y-1.5 rounded-xl bg-white/80 p-2.5 text-[11px] ring-1 ring-blue-100">
                            <div>
                                <dt class="font-medium text-slate-400">Intento / Estudiante</dt>
                                <dd class="font-semibold text-slate-800">
                                    Intento #{{ $resumen['intento_id'] ?? '—' }} · {{ $resumen['estudiante_alias'] ?? 'Estudiante' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="font-medium text-slate-400">Evaluación</dt>
                                <dd class="font-semibold text-slate-800">
                                    {{ ($resumen['evaluacion_tipo'] ?? '') === 'parcial' ? 'Parcial' : 'Quiz' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="font-medium text-slate-400">Nota actual</dt>
                                <dd class="font-semibold text-slate-800">
                                    {{ isset($resumen['nota_actual']) && $resumen['nota_actual'] !== null ? number_format((float) $resumen['nota_actual'], 2).' / 5.00' : 'Pendiente' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="font-medium text-slate-400">Nota sugerida</dt>
                                <dd class="font-semibold text-blue-700">
                                    @if (isset($resumen['nota_sugerida']) && $resumen['nota_sugerida'] !== null)
                                        {{ number_format((float) $resumen['nota_sugerida'], 2) }} / 5.00
                                    @else
                                        Pendiente ({{ $resumen['abiertas_pendientes_restantes'] ?? 0 }} sin valorar)
                                    @endif
                                </dd>
                            </div>
                        </dl>

                        @if ($valoracionesResumen !== [])
                            <div class="mt-2.5 space-y-1">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                    Preguntas abiertas propuestas (escala 0–10)
                                </p>
                                <ul class="space-y-1.5">
                                    @foreach ($valoracionesResumen as $itemVal)
                                        <li class="rounded-lg bg-white/80 px-2.5 py-2 text-[11px] text-slate-700 ring-1 ring-slate-200/70">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="font-semibold text-slate-900">
                                                    Pregunta {{ $itemVal['pregunta_orden'] ?? '' }}
                                                </span>
                                                <span class="shrink-0 rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-bold text-blue-800">
                                                    {{ $itemVal['valoracion'] ?? 0 }} / 10
                                                </span>
                                            </div>
                                            @if (! empty($itemVal['enunciado_resumen']))
                                                <p class="mt-0.5 text-slate-600">{{ $itemVal['enunciado_resumen'] }}</p>
                                            @endif
                                            @if (! empty($itemVal['justificacion']))
                                                <p class="mt-1 rounded bg-slate-50 px-2 py-1 text-[10px] text-slate-600">
                                                    {{ $itemVal['justificacion'] }}
                                                </p>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @elseif ($esEliminarContenidoGuia)
                        <dl class="mt-2.5 grid grid-cols-2 gap-x-3 gap-y-1.5 rounded-xl bg-white/85 p-2.5 text-[11px] ring-1 ring-rose-100">
                            <div>
                                <dt class="font-medium text-slate-400">Guía / Estado</dt>
                                <dd class="font-semibold text-slate-800">{{ ($resumen['estado_destino'] ?? '') === 'publicada' ? 'Publicada' : 'Borrador' }} · #{{ $resumen['guia_estudio_id'] ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="font-medium text-slate-400">Extensión</dt>
                                <dd class="font-semibold text-slate-800">
                                    {{ $resumen['caracteres_antes'] ?? 0 }} → {{ $resumen['caracteres_despues'] ?? 0 }} caract.
                                </dd>
                            </div>
                        </dl>

                        @if ($elementosEliminadosResumen !== [])
                            <div class="mt-2.5 space-y-1">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-rose-700">
                                    Elementos que se eliminarán de la guía
                                </p>
                                <ul class="space-y-1">
                                    @foreach ($elementosEliminadosResumen as $itemEliminado)
                                        <li class="rounded-lg bg-white/90 px-2.5 py-1.5 text-[11px] text-slate-700 ring-1 ring-rose-200/80">
                                            {{ $itemEliminado }}
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @elseif ($esCrearGuia || $esEditarGuia)
                        <dl class="mt-2.5 grid grid-cols-2 gap-x-3 gap-y-1.5 rounded-xl bg-white/80 p-2.5 text-[11px] ring-1 ring-blue-100">
                            <div>
                                <dt class="font-medium text-slate-400">Tema</dt>
                                <dd class="font-semibold text-slate-800">{{ $resumen['tema'] ?? 'General' }}</dd>
                            </div>
                            <div>
                                <dt class="font-medium text-slate-400">Estado / Formato</dt>
                                <dd class="font-semibold text-slate-800">
                                    @if ($esEditarGuia)
                                        {{ ($resumen['estado_destino'] ?? '') === 'publicada' ? 'Publicada' : 'Borrador' }} · {{ ($resumen['modo_edicion'] ?? 'reemplazar') === 'agregar' ? 'Agregar contenido' : 'Reemplazar' }}
                                    @elseif (! empty($resumen['genera_temario']))
                                        Borrador · PDF + Temario
                                    @else
                                        Borrador · PDF
                                    @endif
                                </dd>
                            </div>
                            @if ($esCrearGuia && ! empty($resumen['temario_unidades_count']))
                                <div class="col-span-2">
                                    <dt class="font-medium text-slate-400">Temario incluido</dt>
                                    <dd class="font-semibold text-slate-800">
                                        {{ (int) $resumen['temario_unidades_count'] }} {{ (int) $resumen['temario_unidades_count'] === 1 ? 'unidad' : 'unidades' }} · {{ (int) ($resumen['temario_temas_count'] ?? 0) }} {{ (int) ($resumen['temario_temas_count'] ?? 0) === 1 ? 'tema' : 'temas' }}
                                        @if (! empty($resumen['temario_horas_estimadas']))
                                            · {{ (int) $resumen['temario_horas_estimadas'] }} h
                                        @endif
                                    </dd>
                                </div>
                            @endif
                            @if (! empty($resumen['visuales_count']) || ! empty($resumen['enlaces_count']))
                                <div>
                                    <dt class="font-medium text-slate-400">Visuales SVG</dt>
                                    <dd class="font-semibold text-slate-800">{{ $resumen['visuales_count'] ?? 0 }}</dd>
                                </div>
                                <div>
                                    <dt class="font-medium text-slate-400">Enlaces</dt>
                                    <dd class="font-semibold text-slate-800">{{ $resumen['enlaces_count'] ?? 0 }}</dd>
                                </div>
                            @endif
                        </dl>

                        @if (! empty($resumen['descripcion_resumen']))
                            <div class="mt-2.5 space-y-1">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                    Descripción breve
                                </p>
                                <p class="whitespace-pre-line rounded-lg bg-white/75 px-2.5 py-2 text-[11px] leading-relaxed text-slate-700 ring-1 ring-slate-200/70">
                                    {{ $resumen['descripcion_resumen'] }}
                                </p>
                            </div>
                        @endif

                        @if (! empty($resumen['contenido_documento_resumen']))
                            <div class="mt-2.5 space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                        Vista previa del contenido (PDF)
                                    </p>
                                    <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700 ring-1 ring-indigo-200">
                                        Guía PDF
                                    </span>
                                </div>
                                <p class="whitespace-pre-line rounded-lg bg-white/85 px-2.5 py-2 text-[11px] leading-relaxed text-slate-700 ring-1 ring-indigo-200/80">
                                    {{ $resumen['contenido_documento_resumen'] }}
                                </p>
                            </div>
                        @endif
                    @elseif ($esTaller)
                        <dl class="mt-2.5 grid grid-cols-2 gap-x-3 gap-y-1.5 rounded-xl bg-white/80 p-2.5 text-[11px] ring-1 ring-blue-100">
                            <div>
                                <dt class="font-medium text-slate-400">Tipo</dt>
                                <dd class="font-semibold text-slate-800">{{ $tipoEtiqueta }}</dd>
                            </div>
                            <div>
                                <dt class="font-medium text-slate-400">Destino / Estado</dt>
                                <dd class="font-semibold text-slate-800">Borrador independiente</dd>
                            </div>
                            <div>
                                <dt class="font-medium text-slate-400">Fecha y hora límite</dt>
                                <dd class="font-semibold text-slate-800">
                                    @if (! empty($resumen['fecha_limite']) || ! empty($resumen['hora_limite']))
                                        {{ $resumen['fecha_limite'] ?? 'Sin fecha' }}@if (! empty($resumen['hora_limite'])) · {{ $resumen['hora_limite'] }}@endif
                                    @else
                                        Sin definir
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt class="font-medium text-slate-400">Porcentaje</dt>
                                <dd class="font-semibold text-slate-800">{{ $porcentajeTexto }}</dd>
                            </div>
                        </dl>

                        @if (! empty($resumen['descripcion_resumen']))
                            <div class="mt-2.5 space-y-1">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                    Instrucciones breves de la actividad
                                </p>
                                <p class="whitespace-pre-line rounded-lg bg-white/75 px-2.5 py-2 text-[11px] leading-relaxed text-slate-700 ring-1 ring-slate-200/70">
                                    {{ $resumen['descripcion_resumen'] }}
                                </p>
                            </div>
                        @endif

                        @if (! empty($resumen['contenido_documento_resumen']))
                            <div class="mt-2.5 space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                        Vista previa del documento PDF
                                    </p>
                                    @if (! empty($resumen['genera_pdf']))
                                        <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700 ring-1 ring-indigo-200">
                                            PDF independiente
                                        </span>
                                    @endif
                                </div>
                                <p class="whitespace-pre-line rounded-lg bg-white/85 px-2.5 py-2 text-[11px] leading-relaxed text-slate-700 ring-1 ring-indigo-200/80">
                                    {{ $resumen['contenido_documento_resumen'] }}
                                </p>
                            </div>
                        @endif
                    @else
                        <dl class="mt-2.5 grid grid-cols-2 gap-x-3 gap-y-1.5 rounded-xl bg-white/80 p-2.5 text-[11px] ring-1 ring-blue-100">
                            <div>
                                <dt class="font-medium text-slate-400">Tipo</dt>
                                <dd class="font-semibold text-slate-800">
                                    {{ $tipoEtiqueta }}@if (! empty($resumen['parcial'])) ({{ $resumen['parcial'] }})@endif
                                </dd>
                            </div>
                            <div>
                                <dt class="font-medium text-slate-400">Modalidad / Estado</dt>
                                <dd class="font-semibold text-slate-800">Preguntas · Borrador</dd>
                            </div>
                            <div>
                                <dt class="font-medium text-slate-400">Fecha y horario</dt>
                                <dd class="font-semibold text-slate-800">
                                    {{ $resumen['fecha'] ?? '—' }} · {{ $resumen['hora_inicio'] ?? '—' }}–{{ $resumen['hora_fin'] ?? '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="font-medium text-slate-400">Porcentaje / Preguntas</dt>
                                <dd class="font-semibold text-slate-800">
                                    {{ $porcentajeTexto }} · {{ $resumen['preguntas_count'] ?? 0 }} {{ ($resumen['preguntas_count'] ?? 0) === 1 ? 'pregunta' : 'preguntas' }}
                                </dd>
                            </div>
                        </dl>

                        @if ($muestra !== [])
                            <div class="mt-2.5 space-y-1">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                    Vista previa de preguntas
                                </p>
                                <ul class="space-y-1">
                                    @foreach ($muestra as $itemPregunta)
                                        <li class="rounded-lg bg-white/75 px-2.5 py-1.5 text-[11px] text-slate-700 ring-1 ring-slate-200/70">
                                            <span class="font-semibold text-slate-900">{{ $itemPregunta['numero'] ?? '' }}.</span>
                                            <span class="text-slate-500">[{{ $itemPregunta['tipo'] ?? '' }}]</span>
                                            <span>{{ $itemPregunta['enunciado'] ?? '' }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @endif

                    @if (! empty($resumen['nota_seguridad']))
                        <p class="mt-2 text-[11px] font-medium text-blue-800">
                            {{ $resumen['nota_seguridad'] }}
                        </p>
                    @endif

                    @if ($editandoEsta)
                        <div class="mt-3 space-y-2 rounded-xl border border-blue-200 bg-white p-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-bold text-slate-700">Editar antes de confirmar</span>
                                <button
                                    type="button"
                                    wire:click="cancelarEdicionAccion"
                                    class="text-[11px] font-semibold text-slate-500 transition hover:text-slate-700"
                                >
                                    Cancelar edición
                                </button>
                            </div>

                            @if ($esValoracion)
                                <div class="space-y-2">
                                    @foreach (($edicionAccion['valoraciones'] ?? []) as $indiceVal => $itemEdit)
                                        <div
                                            wire:key="ia-edit-val-{{ $accion['id'] }}-{{ $indiceVal }}"
                                            class="rounded-lg border border-slate-200 bg-slate-50/70 p-2"
                                        >
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="text-[11px] font-semibold text-slate-800">
                                                    Pregunta {{ $itemEdit['pregunta_orden'] ?? ($indiceVal + 1) }}
                                                </span>
                                                <div class="flex items-center gap-1">
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        max="10"
                                                        step="1"
                                                        wire:model="edicionAccion.valoraciones.{{ $indiceVal }}.valoracion"
                                                        aria-label="Valoración pregunta {{ $itemEdit['pregunta_orden'] ?? ($indiceVal + 1) }}"
                                                        class="w-16 rounded-lg border border-slate-200 bg-white px-2 py-1 text-center text-xs font-semibold text-slate-800 focus:border-blue-500 focus:outline-none"
                                                    />
                                                    <span class="text-[11px] font-medium text-slate-500">/ 10</span>
                                                </div>
                                            </div>
                                            @if (! empty($itemEdit['enunciado_resumen']))
                                                <p class="mt-1 text-[10px] text-slate-500">{{ $itemEdit['enunciado_resumen'] }}</p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-600">Título</label>
                                    <input
                                        type="text"
                                        wire:model="edicionAccion.titulo"
                                        maxlength="255"
                                        class="mt-0.5 w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                    />
                                </div>

                                @if ($esCrearGuia || $esEditarGuia)
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600">Tema</label>
                                        <input
                                            type="text"
                                            wire:model="edicionAccion.tema"
                                            maxlength="120"
                                            class="mt-0.5 w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                        />
                                    </div>

                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600">Descripción breve</label>
                                        <textarea
                                            rows="2"
                                            maxlength="400"
                                            wire:model="edicionAccion.descripcion"
                                            placeholder="Resumen breve opcional de la guía..."
                                            class="mt-0.5 w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                        ></textarea>
                                    </div>

                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600">Contenido de la guía (PDF)</label>
                                        <textarea
                                            rows="6"
                                            wire:model="edicionAccion.contenido_documento"
                                            class="mt-0.5 w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                        ></textarea>
                                    </div>
                                @elseif ($esTaller)
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600">Resumen breve de entrega (tarjeta de Actividades)</label>
                                        <textarea
                                            rows="2"
                                            maxlength="280"
                                            wire:model="edicionAccion.descripcion"
                                            placeholder="Resumen muy breve (1 o 2 frases) de qué debe hacer el estudiante..."
                                            class="mt-0.5 w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                        ></textarea>
                                        <p class="mt-0.5 text-[10px] text-slate-400">
                                            Máximo 280 caracteres. Las preguntas y el desarrollo completo van en el documento PDF.
                                        </p>
                                    </div>

                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600">Contenido del documento PDF del taller</label>
                                        <textarea
                                            rows="5"
                                            wire:model="edicionAccion.contenido_documento"
                                            class="mt-0.5 w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                        ></textarea>
                                    </div>

                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label class="block text-[10px] font-semibold text-slate-600">Fecha límite</label>
                                            <input
                                                type="date"
                                                wire:model="edicionAccion.fecha_limite"
                                                class="mt-0.5 w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                            />
                                        </div>
                                        <div>
                                            <label class="block text-[10px] font-semibold text-slate-600">Hora límite</label>
                                            <input
                                                type="time"
                                                wire:model="edicionAccion.hora_limite"
                                                class="mt-0.5 w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                            />
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-600">Porcentaje (%)</label>
                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            max="100"
                                            wire:model="edicionAccion.porcentaje"
                                            placeholder="Opcional"
                                            class="mt-0.5 w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                        />
                                    </div>
                                @else
                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label class="block text-[10px] font-semibold text-slate-600">Fecha</label>
                                            <input
                                                type="date"
                                                wire:model="edicionAccion.fecha"
                                                class="mt-0.5 w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                            />
                                        </div>
                                        <div>
                                            <label class="block text-[10px] font-semibold text-slate-600">Porcentaje (%)</label>
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                max="100"
                                                wire:model="edicionAccion.porcentaje"
                                                placeholder="Opcional"
                                                class="mt-0.5 w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                            />
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label class="block text-[10px] font-semibold text-slate-600">Hora inicio</label>
                                            <input
                                                type="time"
                                                wire:model="edicionAccion.hora_inicio"
                                                class="mt-0.5 w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                            />
                                        </div>
                                        <div>
                                            <label class="block text-[10px] font-semibold text-slate-600">Hora fin</label>
                                            <input
                                                type="time"
                                                wire:model="edicionAccion.hora_fin"
                                                class="mt-0.5 w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs text-slate-800 focus:border-blue-500 focus:outline-none"
                                            />
                                        </div>
                                    </div>
                                @endif
                            @endif
                        </div>
                    @elseif (! $esEliminarContenidoGuia)
                        <div class="mt-2.5">
                            <button
                                type="button"
                                wire:click="iniciarEdicionAccion({{ $accion['id'] }})"
                                wire:loading.attr="disabled"
                                wire:target="confirmarAccionPendiente,rechazarAccionPendiente"
                                class="text-[11px] font-semibold text-blue-700 underline transition hover:text-blue-900 disabled:opacity-50"
                            >
                                Editar antes de confirmar
                            </button>
                        </div>
                    @endif

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            wire:click="confirmarAccionPendiente({{ $accion['id'] }})"
                            wire:loading.attr="disabled"
                            wire:target="confirmarAccionPendiente,rechazarAccionPendiente"
                            class="inline-flex flex-1 items-center justify-center rounded-xl {{ $esEliminarContenidoGuia ? 'bg-rose-600 hover:bg-rose-700' : 'bg-blue-600 hover:bg-blue-700' }} px-3 py-2 text-xs font-semibold text-white shadow-sm transition disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            @if ($esValoracion)
                                Confirmar valoración
                            @elseif ($esEliminarContenidoGuia)
                                Confirmar eliminación
                            @elseif ($esEditarGuia)
                                Confirmar cambios
                            @else
                                Confirmar y crear borrador
                            @endif
                        </button>

                        <button
                            type="button"
                            wire:click="rechazarAccionPendiente({{ $accion['id'] }})"
                            wire:loading.attr="disabled"
                            wire:target="confirmarAccionPendiente,rechazarAccionPendiente"
                            class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            Rechazar
                        </button>
                    </div>
                </div>
            @endforeach

            {{-- Burbuja optimista inmediata del docente mientras responde la IA --}}
            <div
                x-cloak
                x-show="enviandoMensaje && mensajePendienteTexto !== ''"
                class="flex items-end justify-end gap-2"
            >
                <div class="max-w-[82%] rounded-2xl rounded-br-sm bg-blue-100 px-3.5 py-2.5 text-sm leading-relaxed text-slate-800">
                    <p class="whitespace-pre-wrap break-words" x-text="mensajePendienteTexto"></p>
                    <p
                        x-show="mensajePendienteHora !== ''"
                        x-text="mensajePendienteHora"
                        class="mt-1 text-right text-[10px] font-medium text-slate-500"
                    ></p>
                </div>

                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white shadow-sm">
                    {{ $inicialesDocente }}
                </div>
            </div>

            {{-- Indicador de carga al enviar mensaje --}}
            <div
                x-cloak
                x-show="enviandoMensaje"
                class="flex items-end justify-start gap-2"
            >
                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-600 text-white shadow-sm">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m-4 4h8a4 4 0 014 4v3a4 4 0 01-4 4H8a4 4 0 01-4-4v-3a4 4 0 014-4z" />
                        <circle cx="9.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
                        <circle cx="14.5" cy="13.5" r="1" fill="currentColor" stroke="none" />
                    </svg>
                </div>

                <div class="inline-flex items-center gap-1.5 rounded-2xl rounded-bl-sm bg-slate-100 px-3.5 py-2.5 text-xs font-medium text-slate-500">
                    <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-slate-400"></span>
                    <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-slate-400 [animation-delay:120ms]"></span>
                    <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-slate-400 [animation-delay:240ms]"></span>
                    <span class="ml-1">Pensando...</span>
                </div>
            </div>
        </div>

        {{-- Pie con formulario y aviso discreto --}}
        <footer class="shrink-0 border-t border-slate-200 bg-white px-3.5 py-3">
            @if ($conversacionActivaArchivada && $conversacionActivaId !== null)
                <div class="mb-2 flex items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50/80 px-3 py-1.5 text-[11px] text-amber-800">
                    <span>Esta conversación está archivada.</span>
                    <button
                        type="button"
                        wire:click="restaurarConversacion({{ $conversacionActivaId }})"
                        wire:loading.attr="disabled"
                        class="shrink-0 rounded-lg bg-white px-2 py-1 text-[11px] font-semibold text-blue-700 ring-1 ring-blue-200 transition hover:bg-blue-50 disabled:opacity-50"
                    >
                        Restaurar conversación
                    </button>
                </div>
            @endif

            <form @submit.prevent="enviarFormulario()" class="flex items-end gap-2">
                <textarea
                    rows="1"
                    x-ref="inputMensajeIa"
                    wire:model="mensajeInput"
                    @input="ajustarAlturaInput()"
                    @keydown.enter="manejarEnterInput($event)"
                    placeholder="Escribe tu pregunta..."
                    maxlength="4000"
                    autocomplete="off"
                    @disabled(! $iaHabilitada || ! $tablasDisponibles || $conversacionActivaArchivada)
                    class="max-h-[168px] min-h-[40px] min-w-0 flex-1 resize-none overflow-y-hidden break-words rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm leading-5 text-slate-800 placeholder-slate-400 transition focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-100 disabled:cursor-not-allowed disabled:bg-slate-100"
                ></textarea>

                <button
                    type="submit"
                    :disabled="enviandoMensaje || {{ (! $iaHabilitada || ! $tablasDisponibles || $conversacionActivaArchivada) ? 'true' : 'false' }}"
                    wire:loading.attr="disabled"
                    wire:target="enviarMensaje,usarSugerencia"
                    @disabled(! $iaHabilitada || ! $tablasDisponibles || $conversacionActivaArchivada)
                    aria-label="Enviar mensaje"
                    title="Enviar mensaje"
                    class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-600 text-white transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-200 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <svg x-show="!enviandoMensaje" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M13 6l6 6-6 6" />
                    </svg>
                    <svg x-cloak x-show="enviandoMensaje" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                    </svg>
                </button>
            </form>

            <p class="mt-1.5 text-center text-[11px] text-slate-400">
                Portal Estudio puede cometer errores. Verifica la información.
            </p>
        </footer>
    </section>
</div>
