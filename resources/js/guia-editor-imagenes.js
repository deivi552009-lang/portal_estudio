const BLOCK_TAGS = new Set(['DIV', 'P', 'LI', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6']);
const MAX_ANCHO_IMAGEN = 1400;
const CALIDAD_JPEG = 0.88;

function esArchivoJpegReal(archivo) {
    return archivo
        .slice(0, 2)
        .arrayBuffer()
        .then((buf) => {
            const bytes = new Uint8Array(buf);

            return bytes.length >= 2 && bytes[0] === 0xff && bytes[1] === 0xd8;
        })
        .catch(() => false);
}

function normalizarNombreJpeg(nombreOriginal) {
    const base = String(nombreOriginal || 'imagen')
        .replace(/\.[^/.]+$/, '')
        .trim();

    return (base !== '' ? base : 'imagen') + '.jpg';
}

async function convertirImagenAJpegSiNecesario(archivo) {
    const esJpegValido = archivo.type === 'image/jpeg' && (await esArchivoJpegReal(archivo));
    const urlObjeto = URL.createObjectURL(archivo);

    try {
        const img = await new Promise((resolve, reject) => {
            const elemento = new Image();
            elemento.onload = () => resolve(elemento);
            elemento.onerror = () => reject(new Error('No se pudo leer la imagen seleccionada.'));
            elemento.src = urlObjeto;
        });

        const anchoNatural = img.naturalWidth || img.width || 0;
        const altoNatural = img.naturalHeight || img.height || 0;

        if (anchoNatural <= 0 || altoNatural <= 0) {
            throw new Error('La imagen seleccionada no tiene dimensiones válidas.');
        }

        if (esJpegValido && anchoNatural <= MAX_ANCHO_IMAGEN && altoNatural <= MAX_ANCHO_IMAGEN) {
            return archivo;
        }

        const escala = Math.min(1, MAX_ANCHO_IMAGEN / anchoNatural);
        const anchoFinal = Math.max(1, Math.round(anchoNatural * escala));
        const altoFinal = Math.max(1, Math.round(altoNatural * escala));

        const canvas = document.createElement('canvas');
        canvas.width = anchoFinal;
        canvas.height = altoFinal;

        const ctx = canvas.getContext('2d');

        if (!ctx) {
            throw new Error('Tu navegador no permite procesar la imagen.');
        }

        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, anchoFinal, altoFinal);
        ctx.drawImage(img, 0, 0, anchoFinal, altoFinal);

        const blob = await new Promise((resolve, reject) => {
            canvas.toBlob(
                (resultado) => {
                    if (resultado) {
                        resolve(resultado);
                    } else {
                        reject(new Error('No se pudo convertir la imagen a JPEG.'));
                    }
                },
                'image/jpeg',
                CALIDAD_JPEG
            );
        });

        return new File([blob], normalizarNombreJpeg(archivo.name), {
            type: 'image/jpeg',
            lastModified: Date.now(),
        });
    } finally {
        URL.revokeObjectURL(urlObjeto);
    }
}

function serializarHijos(contenedor) {
    let resultado = '';
    const hijos = Array.from(contenedor.childNodes);

    hijos.forEach((nodo, indice) => {
        if (nodo.nodeType === Node.TEXT_NODE) {
            resultado += (nodo.nodeValue || '').replace(/\u00A0/g, ' ').replace(/\u200B/g, '');

            return;
        }

        if (nodo.nodeType !== Node.ELEMENT_NODE) {
            return;
        }

        if (nodo.dataset && nodo.dataset.imagenClave) {
            resultado += `[[IMAGEN:${nodo.dataset.imagenClave.toLowerCase()}]]`;

            return;
        }

        if (nodo.tagName === 'BR') {
            resultado += '\n';

            return;
        }

        if (BLOCK_TAGS.has(nodo.tagName)) {
            const previo = indice > 0 ? hijos[indice - 1] : null;
            const previoEsBr = previo && previo.nodeType === Node.ELEMENT_NODE && previo.tagName === 'BR';

            if (indice > 0 && !previoEsBr) {
                resultado += '\n';
            }

            const hijosBloque = Array.from(nodo.childNodes);
            const esBloqueVacioConBr =
                hijosBloque.length === 1 &&
                hijosBloque[0].nodeType === Node.ELEMENT_NODE &&
                hijosBloque[0].tagName === 'BR';

            if (!esBloqueVacioConBr) {
                let textoBloque = serializarHijos(nodo);

                if (
                    hijosBloque.length > 1 &&
                    hijosBloque[hijosBloque.length - 1].nodeType === Node.ELEMENT_NODE &&
                    hijosBloque[hijosBloque.length - 1].tagName === 'BR' &&
                    textoBloque.endsWith('\n')
                ) {
                    textoBloque = textoBloque.slice(0, -1);
                }

                resultado += textoBloque;
            }

            return;
        }

        resultado += serializarHijos(nodo);
    });

    return resultado;
}

window.crearEditorConImagenes = function crearEditorConImagenes($wire, opciones = {}) {
    const campoTexto = String(opciones.campoTexto || 'formContenidoDocumento');
    const campoImagenes = String(opciones.campoImagenes || 'formImagenesGuia');
    const campoSubida = String(opciones.campoSubida || 'formImagenNueva');
    const soloLectura = Boolean(opciones.soloLectura || false);

    const leerValorWire = (ruta) => {
        if (typeof $wire.get === 'function') {
            return $wire.get(ruta);
        }

        return ruta.split('.').reduce((acc, parte) => (acc != null ? acc[parte] : undefined), $wire);
    };

    const escribirValorWire = (ruta, valor) => {
        if (typeof $wire.set === 'function') {
            $wire.set(ruta, valor, false);

            return;
        }

        $wire[ruta] = valor;
    };

    return {
        subiendoImagen: false,
        progresoSubidaTexto: '',
        errorSubidaCliente: '',
        ultimoRango: null,
        soloLectura,

        init() {
            this.$nextTick(() => {
                const valorInicial = leerValorWire(campoTexto);
                this.renderizarDesdeTexto(typeof valorInicial === 'string' ? valorInicial : '');
            });
        },

        clavesDisponibles() {
            const lista = leerValorWire(campoImagenes);

            if (!Array.isArray(lista)) {
                return [];
            }

            return lista
                .map((item) => {
                    if (!item || typeof item !== 'object') {
                        return '';
                    }

                    const candidato = item.clave ?? item.nombre ?? '';

                    return String(candidato).toLowerCase();
                })
                .filter((clave) => /^img\d+$/.test(clave));
        },

        esClaveValida(clave) {
            return this.clavesDisponibles().includes(String(clave || '').toLowerCase());
        },

        crearChipElemento(clave) {
            const claveNorm = String(clave || '').toLowerCase();
            const chip = document.createElement('span');
            chip.setAttribute('contenteditable', 'false');
            chip.dataset.imagenClave = claveNorm;
            chip.className = 'guia-img-chip';

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.dataset.quitarChip = claveNorm;
            btn.className = 'guia-img-chip-quitar';
            btn.title = `Quitar ${claveNorm} de esta posición`;
            btn.setAttribute('aria-label', `Quitar ${claveNorm} de esta posición`);
            btn.textContent = '×';

            const etiqueta = document.createElement('span');
            etiqueta.className = 'guia-img-chip-texto';
            etiqueta.textContent = claveNorm;

            chip.appendChild(btn);
            chip.appendChild(etiqueta);

            return chip;
        },

        renderizarDesdeTexto(texto) {
            const editor = this.$refs.editorContenido;

            if (!editor) {
                return;
            }

            editor.textContent = '';

            const normalizado = String(texto || '').replace(/\r\n|\r/g, '\n');

            if (normalizado === '') {
                return;
            }

            const partes = normalizado.split(/(\[\[\s*IMAGEN\s*:\s*img\d+\s*\]\])/gi);

            partes.forEach((parte) => {
                if (parte === '') {
                    return;
                }

                const match = /^\[\[\s*IMAGEN\s*:\s*(img\d+)\s*\]\]$/i.exec(parte);

                if (match) {
                    editor.appendChild(this.crearChipElemento(match[1].toLowerCase()));

                    return;
                }

                const lineas = parte.split('\n');

                lineas.forEach((linea, idx) => {
                    if (idx > 0) {
                        editor.appendChild(document.createElement('br'));
                    }

                    if (linea !== '') {
                        editor.appendChild(document.createTextNode(linea));
                    }
                });
            });
        },

        serializarEditor() {
            const editor = this.$refs.editorContenido;

            if (!editor) {
                return '';
            }

            return serializarHijos(editor).replace(/\r\n|\r/g, '\n');
        },

        sincronizarConWire() {
            const texto = this.serializarEditor();
            escribirValorWire(campoTexto, texto);
        },

        guardarSeleccion() {
            const editor = this.$refs.editorContenido;
            const sel = window.getSelection();

            if (!editor || !sel || sel.rangeCount === 0) {
                return;
            }

            const rango = sel.getRangeAt(0);

            if (editor.contains(rango.commonAncestorContainer)) {
                this.ultimoRango = rango.cloneRange();
            }
        },

        colocarCursorDespuesDe(nodo) {
            const sel = window.getSelection();

            if (!sel || !nodo || !nodo.parentNode) {
                return;
            }

            const rango = document.createRange();

            if (nodo.nodeType === Node.TEXT_NODE) {
                rango.setStart(nodo, (nodo.nodeValue || '').length);
            } else {
                rango.setStartAfter(nodo);
            }

            rango.collapse(true);
            sel.removeAllRanges();
            sel.addRange(rango);
            this.ultimoRango = rango.cloneRange();
        },

        manejarClickEditor(event) {
            const btnQuitar = event.target.closest('[data-quitar-chip]');

            if (btnQuitar) {
                event.preventDefault();
                event.stopPropagation();

                const chip = btnQuitar.closest('[data-imagen-clave]');

                if (chip && chip.parentNode) {
                    const prev = chip.previousSibling;
                    const next = chip.nextSibling;
                    chip.remove();

                    if (
                        prev &&
                        next &&
                        prev.nodeType === Node.TEXT_NODE &&
                        next.nodeType === Node.TEXT_NODE &&
                        /\s$/.test(prev.nodeValue || '') &&
                        /^\s/.test(next.nodeValue || '')
                    ) {
                        next.nodeValue = (next.nodeValue || '').replace(/^\s/, '');
                    }

                    this.sincronizarConWire();
                }

                return;
            }

            this.guardarSeleccion();
        },

        manejarTecla(event) {
            if (event.key !== ' ' && event.key !== 'Enter') {
                return;
            }

            const editor = this.$refs.editorContenido;
            const sel = window.getSelection();

            if (!editor || !sel || sel.rangeCount === 0) {
                return;
            }

            const rango = sel.getRangeAt(0);

            if (!rango.collapsed || !editor.contains(rango.startContainer)) {
                return;
            }

            if (rango.startContainer.nodeType !== Node.TEXT_NODE) {
                return;
            }

            const nodoTexto = rango.startContainer;
            const textoCompleto = nodoTexto.nodeValue || '';
            const offset = rango.startOffset;
            const textoAntes = textoCompleto.slice(0, offset);

            if (/https?:\/\/\S*$/i.test(textoAntes)) {
                return;
            }

            const match = /(^|[\s.,;:!?¿¡])(\(\s*[x×✕]?\s*(img\d+)\s*\)|\[\s*(img\d+)\s*\]|(img\d+))$/i.exec(textoAntes);

            if (!match) {
                return;
            }

            const clave = (match[3] || match[4] || match[5] || '').toLowerCase();

            if (!this.esClaveValida(clave)) {
                return;
            }

            event.preventDefault();

            const tokenCompleto = match[2];
            const inicioToken = offset - tokenCompleto.length;
            const prefijo = textoCompleto.slice(0, inicioToken);
            const sufijo = textoCompleto.slice(offset);
            const padre = nodoTexto.parentNode;

            if (!padre) {
                return;
            }

            const chip = this.crearChipElemento(clave);

            if (prefijo !== '') {
                padre.insertBefore(document.createTextNode(prefijo), nodoTexto);
            }

            padre.insertBefore(chip, nodoTexto);

            if (event.key === ' ') {
                const espacio = document.createTextNode(' ');
                padre.insertBefore(espacio, nodoTexto);

                if (sufijo !== '') {
                    padre.insertBefore(document.createTextNode(sufijo), nodoTexto);
                }

                padre.removeChild(nodoTexto);
                this.colocarCursorDespuesDe(espacio);
            } else {
                const br = document.createElement('br');
                padre.insertBefore(br, nodoTexto);

                if (sufijo !== '') {
                    const nodoSufijo = document.createTextNode(sufijo);
                    padre.insertBefore(nodoSufijo, nodoTexto);
                    padre.removeChild(nodoTexto);

                    const nuevoRango = document.createRange();
                    nuevoRango.setStart(nodoSufijo, 0);
                    nuevoRango.collapse(true);
                    sel.removeAllRanges();
                    sel.addRange(nuevoRango);
                    this.ultimoRango = nuevoRango.cloneRange();
                } else {
                    const tieneSiguienteVisible = Boolean(nodoTexto.nextSibling);
                    const nodoAncla = document.createTextNode('');
                    padre.insertBefore(nodoAncla, nodoTexto);

                    if (!tieneSiguienteVisible) {
                        padre.insertBefore(document.createElement('br'), nodoTexto);
                    }

                    padre.removeChild(nodoTexto);
                    this.colocarCursorDespuesDe(nodoAncla);
                }
            }

            this.sincronizarConWire();
        },

        convertirTokensSueltosEnChips() {
            const editor = this.$refs.editorContenido;
            const claves = this.clavesDisponibles();

            if (!editor || claves.length === 0) {
                this.sincronizarConWire();

                return;
            }

            const ordenadas = [...claves].sort((a, b) => b.length - a.length);
            const patronClaves = ordenadas.map((c) => c.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|');
            const regex = new RegExp(
                `(https?:\\/\\/\\S+)|\\(\\s*[x×✕]?\\s*(${patronClaves})\\s*\\)|\\[\\s*(${patronClaves})\\s*\\]|(?<![A-Za-z0-9_\\/.-])(${patronClaves})(?![A-Za-z0-9_\\/.-])`,
                'gi'
            );

            const walker = document.createTreeWalker(editor, NodeFilter.SHOW_TEXT, {
                acceptNode(node) {
                    if (node.parentElement && node.parentElement.closest('[data-imagen-clave]')) {
                        return NodeFilter.FILTER_REJECT;
                    }

                    return NodeFilter.FILTER_ACCEPT;
                },
            });

            const nodosTexto = [];
            let actual = walker.nextNode();

            while (actual) {
                nodosTexto.push(actual);
                actual = walker.nextNode();
            }

            nodosTexto.forEach((nodo) => {
                const texto = nodo.nodeValue || '';

                if (!regex.test(texto)) {
                    regex.lastIndex = 0;

                    return;
                }

                regex.lastIndex = 0;
                const fragmento = document.createDocumentFragment();
                let ultimoIndice = 0;
                let m;

                while ((m = regex.exec(texto)) !== null) {
                    if (m[1]) {
                        continue;
                    }

                    const clave = (m[2] || m[3] || m[4] || '').toLowerCase();

                    if (!this.esClaveValida(clave)) {
                        continue;
                    }

                    if (m.index > ultimoIndice) {
                        fragmento.appendChild(document.createTextNode(texto.slice(ultimoIndice, m.index)));
                    }

                    fragmento.appendChild(this.crearChipElemento(clave));
                    ultimoIndice = m.index + m[0].length;
                }

                if (ultimoIndice > 0) {
                    if (ultimoIndice < texto.length) {
                        fragmento.appendChild(document.createTextNode(texto.slice(ultimoIndice)));
                    }

                    if (nodo.parentNode) {
                        nodo.parentNode.replaceChild(fragmento, nodo);
                    }
                }
            });

            this.sincronizarConWire();
        },

        manejarPegado(event) {
            event.preventDefault();

            const editor = this.$refs.editorContenido;

            if (!editor) {
                return;
            }

            const textoPlano = ((event.clipboardData || window.clipboardData)?.getData('text/plain') || '').replace(
                /\r\n|\r/g,
                '\n'
            );

            if (textoPlano === '') {
                return;
            }

            const sel = window.getSelection();

            if (!sel || sel.rangeCount === 0) {
                return;
            }

            const rango = sel.getRangeAt(0);

            if (!editor.contains(rango.commonAncestorContainer)) {
                return;
            }

            rango.deleteContents();

            const fragmento = document.createDocumentFragment();
            const lineas = textoPlano.split('\n');
            let ultimoNodo = null;

            lineas.forEach((linea, idx) => {
                if (idx > 0) {
                    const br = document.createElement('br');
                    fragmento.appendChild(br);
                    ultimoNodo = br;
                }

                if (linea !== '') {
                    const tn = document.createTextNode(linea);
                    fragmento.appendChild(tn);
                    ultimoNodo = tn;
                }
            });

            rango.insertNode(fragmento);

            if (ultimoNodo) {
                this.colocarCursorDespuesDe(ultimoNodo);
            }

            this.sincronizarConWire();
        },

        insertarImagenEnCursor(clave) {
            const editor = this.$refs.editorContenido;
            const claveNorm = String(clave || '').toLowerCase();

            if (!editor || !/^img\d+$/.test(claveNorm)) {
                return;
            }

            editor.focus();

            const sel = window.getSelection();
            let rango = null;

            if (this.ultimoRango && editor.contains(this.ultimoRango.commonAncestorContainer)) {
                rango = this.ultimoRango.cloneRange();
            } else if (sel && sel.rangeCount > 0 && editor.contains(sel.getRangeAt(0).commonAncestorContainer)) {
                rango = sel.getRangeAt(0).cloneRange();
            } else {
                rango = document.createRange();
                rango.selectNodeContents(editor);
                rango.collapse(false);
            }

            // Evitar insertar dentro de otro chip
            const chipContenedor =
                rango.startContainer.nodeType === Node.ELEMENT_NODE
                    ? rango.startContainer.closest('[data-imagen-clave]')
                    : rango.startContainer.parentElement?.closest('[data-imagen-clave]');

            if (chipContenedor && chipContenedor.parentNode) {
                rango = document.createRange();
                rango.setStartAfter(chipContenedor);
                rango.collapse(true);
            }

            rango.deleteContents();

            const chip = this.crearChipElemento(claveNorm);
            const espacio = document.createTextNode(' ');
            const fragmento = document.createDocumentFragment();
            fragmento.appendChild(chip);
            fragmento.appendChild(espacio);

            rango.insertNode(fragmento);
            this.colocarCursorDespuesDe(espacio);
            this.sincronizarConWire();
        },

        quitarTodosChipsDeClave(clave) {
            const editor = this.$refs.editorContenido;
            const claveNorm = String(clave || '').toLowerCase();

            if (!editor || claveNorm === '') {
                return;
            }

            editor.querySelectorAll('[data-imagen-clave]').forEach((chip) => {
                if ((chip.dataset.imagenClave || '').toLowerCase() === claveNorm) {
                    chip.remove();
                }
            });

            this.sincronizarConWire();
        },

        abrirSelectorImagenes() {
            if (this.subiendoImagen || this.soloLectura) {
                return;
            }

            (this.$refs.inputImagen || this.$refs.inputImagenGuia)?.click();
        },

        async procesarArchivosImagen(event) {
            if (this.soloLectura) {
                return;
            }

            const input = event.target;
            const archivos = Array.from(input?.files || []);

            if (input) {
                input.value = '';
            }

            if (archivos.length === 0) {
                return;
            }

            this.errorSubidaCliente = '';
            this.subiendoImagen = true;

            try {
                for (let i = 0; i < archivos.length; i++) {
                    const archivo = archivos[i];
                    const tipo = String(archivo.type || '').toLowerCase();
                    const nombreArchivo = String(archivo.name || '');
                    const tipoValido =
                        ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'].includes(tipo) ||
                        (tipo === '' && /\.(jpe?g|png|webp)$/i.test(nombreArchivo));

                    if (!tipoValido) {
                        this.errorSubidaCliente = 'Solo se admiten imágenes JPG, PNG o WebP.';

                        continue;
                    }

                    this.progresoSubidaTexto =
                        archivos.length > 1
                            ? `Cargando imagen ${i + 1} de ${archivos.length}...`
                            : 'Cargando imagen...';

                    let archivoJpeg;

                    try {
                        archivoJpeg = await convertirImagenAJpegSiNecesario(archivo);
                    } catch (err) {
                        this.errorSubidaCliente = err?.message || 'No se pudo preparar la imagen seleccionada.';

                        continue;
                    }

                    if (archivoJpeg.size > 4 * 1024 * 1024) {
                        this.errorSubidaCliente = 'La imagen supera el tamaño máximo permitido de 4 MB.';

                        continue;
                    }

                    await new Promise((resolve, reject) => {
                        $wire.upload(
                            campoSubida,
                            archivoJpeg,
                            () => resolve(),
                            () => reject(new Error('No se pudo subir la imagen al servidor.'))
                        );
                    });
                }
            } catch (err) {
                this.errorSubidaCliente = err?.message || 'Error al subir la imagen.';
            } finally {
                this.subiendoImagen = false;
                this.progresoSubidaTexto = '';
            }
        },
    };
};

window.crearEditorContenidoGuia = function crearEditorContenidoGuia($wire) {
    return window.crearEditorConImagenes($wire, {
        campoTexto: 'formContenidoDocumento',
        campoImagenes: 'formImagenesGuia',
        campoSubida: 'formImagenNueva',
    });
};
