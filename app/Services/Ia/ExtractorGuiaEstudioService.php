<?php

namespace App\Services\Ia;

use App\Models\Docente;
use App\Models\GuiaEstudio;
use App\Models\GuiaEstudioExtracto;
use App\Services\GuiaEstudioService;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\Parser;
use Smalot\PdfParser\PDFObject;
use Smalot\PdfParser\XObject\Image as PdfImageXObject;
use Throwable;
use ZipArchive;

class ExtractorGuiaEstudioService
{
    public const CARPETA_GUIAS = GuiaEstudioService::CARPETA_ARCHIVOS;

    public const MAX_CARACTERES_LECTURA_COMPLETA = 55000;

    public const TAMANO_BLOQUE_SIN_PAGINAS = 1800;

    private const TOPE_DURO_LECTURA_COMPLETA = 60000;

    private const UMBRAL_TEXTO_ESCASO_CON_IMAGENES = 120;

    private const STOPWORDS_BUSQUEDA = [
        'el', 'la', 'los', 'las', 'de', 'del', 'en', 'y', 'o', 'a', 'al',
        'un', 'una', 'unos', 'unas', 'con', 'por', 'para', 'sobre', 'que',
        'como', 'si', 'no', 'es', 'se', 'su', 'sus', 'lo', 'le', 'les',
        'me', 'te', 'ni', 'mas', 'sin', 'son', 'ser', 'este', 'esta',
        'estos', 'estas', 'esto', 'ese', 'esa', 'esos', 'esas', 'muy',
        'todo', 'todos', 'toda', 'todas', 'entre', 'desde', 'hasta',
        'donde', 'cuando', 'cual', 'quien', 'uso', 'usar', 'hacer',
        'mediante', 'crear', 'generar', 'taller', 'examen', 'guia', 'tema',
        'temas', 'pagina', 'paginas', 'actividad', 'parcial', 'quiz',
    ];

    /**
     * Extrae texto legible de la guía de estudio del docente usando caché por ruta + SHA-256
     * y sin aplicar OCR automático a PDFs escaneados.
     *
     * @return array{
     *     guia_id: int,
     *     estado: string,
     *     cache_hit: bool,
     *     paginas_total: ?int,
     *     caracteres_extraidos: int,
     *     truncado: bool,
     *     texto_contexto: ?string,
     *     aviso: ?string,
     *     archivo_nombre: ?string,
     *     archivo_extension: ?string
     * }
     *
     * @throws AuthorizationException
     */
    public function extraerParaDocente(Docente $docente, GuiaEstudio $guia, ?int $maxCaracteres = null): array
    {
        $extracto = $this->obtenerExtractoCrudoParaDocente($docente, $guia);
        $textoParaContexto = $extracto['texto_extraido'];

        if (
            $extracto['estado'] === GuiaEstudioExtracto::ESTADO_EXTRAIDO
            && $this->tieneMarcadoresDePagina($textoParaContexto)
        ) {
            $segmentos = $this->parsearPaginasOBloques($textoParaContexto, $extracto['paginas_total']);
            $bloques = array_map(
                fn (array $segmento): string => $this->formatearSegmentoParaContexto($segmento, true),
                $segmentos
            );
            $textoParaContexto = implode("\n\n", $bloques);
        }

        return $this->construirRespuestaDesdeExtracto(
            guia: $guia,
            estado: $extracto['estado'],
            paginasTotal: $extracto['paginas_total'],
            caracteresExtraidos: $extracto['caracteres_extraidos'],
            textoExtraido: $textoParaContexto,
            extension: (string) ($extracto['archivo_extension'] ?? ''),
            maxCaracteres: $maxCaracteres,
            cacheHit: $extracto['cache_hit'],
            avisoPersonalizado: $extracto['aviso'],
        );
    }

    /**
     * Modo 1: lectura completa de la guía página por página (en orden estricto) para generación de temarios.
     *
     * @return array{
     *     guia_id: int,
     *     estado: string,
     *     cache_hit: bool,
     *     modo_lectura: string,
     *     paginas_total: ?int,
     *     segmentos_total: int,
     *     es_paginado: bool,
     *     caracteres_extraidos: int,
     *     paginas_incluidas: ?array{inicio: int, fin: int},
     *     paginas_restantes: bool,
     *     siguiente_pagina: ?int,
     *     paginas_con_imagenes: array<int, array{pagina: int, imagenes: int, texto_escaso: bool}>,
     *     truncado: bool,
     *     texto_contexto: ?string,
     *     aviso: ?string,
     *     archivo_nombre: ?string,
     *     archivo_extension: ?string
     * }
     *
     * @throws AuthorizationException
     */
    public function extraerLecturaCompletaPorPaginas(
        Docente $docente,
        GuiaEstudio $guia,
        int $paginaInicio = 1,
        ?int $paginaFin = null,
        int $maxCaracteres = self::MAX_CARACTERES_LECTURA_COMPLETA,
    ): array {
        $extracto = $this->obtenerExtractoCrudoParaDocente($docente, $guia);

        if ($extracto['estado'] !== GuiaEstudioExtracto::ESTADO_EXTRAIDO) {
            return [
                'guia_id' => (int) $guia->id,
                'estado' => $extracto['estado'],
                'cache_hit' => $extracto['cache_hit'],
                'modo_lectura' => 'completa_por_paginas',
                'paginas_total' => $extracto['paginas_total'],
                'segmentos_total' => 0,
                'es_paginado' => false,
                'caracteres_extraidos' => max(0, $extracto['caracteres_extraidos']),
                'paginas_incluidas' => null,
                'paginas_restantes' => false,
                'siguiente_pagina' => null,
                'paginas_con_imagenes' => [],
                'truncado' => false,
                'texto_contexto' => null,
                'aviso' => $extracto['aviso'],
                'archivo_nombre' => $extracto['archivo_nombre'],
                'archivo_extension' => $extracto['archivo_extension'],
            ];
        }

        $esPaginado = $this->tieneMarcadoresDePagina($extracto['texto_extraido']);
        $segmentos = $this->parsearPaginasOBloques($extracto['texto_extraido'], $extracto['paginas_total']);
        $segmentosTotal = count($segmentos);
        $paginasConImagenes = $this->extraerInventarioImagenes($segmentos);
        $limite = max(500, min(self::TOPE_DURO_LECTURA_COMPLETA, $maxCaracteres));

        if ($segmentosTotal === 0) {
            $envuelto = $this->envolverContenidoNoConfiable('', $guia, $limite, true);

            return [
                'guia_id' => (int) $guia->id,
                'estado' => $extracto['estado'],
                'cache_hit' => $extracto['cache_hit'],
                'modo_lectura' => 'completa_por_paginas',
                'paginas_total' => $extracto['paginas_total'],
                'segmentos_total' => 0,
                'es_paginado' => $esPaginado,
                'caracteres_extraidos' => max(0, $extracto['caracteres_extraidos']),
                'paginas_incluidas' => null,
                'paginas_restantes' => false,
                'siguiente_pagina' => null,
                'paginas_con_imagenes' => [],
                'truncado' => false,
                'texto_contexto' => $envuelto['contenido'],
                'aviso' => $extracto['aviso'] ?? 'El archivo no contiene texto legible.',
                'archivo_nombre' => $extracto['archivo_nombre'],
                'archivo_extension' => $extracto['archivo_extension'],
            ];
        }

        $inicio = max(1, $paginaInicio);
        $fin = $paginaFin !== null ? max($inicio, $paginaFin) : $segmentosTotal;

        $candidatos = array_values(array_filter(
            $segmentos,
            static fn (array $seg): bool => $seg['numero'] >= $inicio && $seg['numero'] <= $fin
        ));

        if ($candidatos === []) {
            return [
                'guia_id' => (int) $guia->id,
                'estado' => $extracto['estado'],
                'cache_hit' => $extracto['cache_hit'],
                'modo_lectura' => 'completa_por_paginas',
                'paginas_total' => $extracto['paginas_total'],
                'segmentos_total' => $segmentosTotal,
                'es_paginado' => $esPaginado,
                'caracteres_extraidos' => max(0, $extracto['caracteres_extraidos']),
                'paginas_incluidas' => null,
                'paginas_restantes' => false,
                'siguiente_pagina' => null,
                'paginas_con_imagenes' => $paginasConImagenes,
                'truncado' => false,
                'texto_contexto' => null,
                'aviso' => "La página inicial solicitada ({$inicio}) supera el total disponible ({$segmentosTotal}).",
                'archivo_nombre' => $extracto['archivo_nombre'],
                'archivo_extension' => $extracto['archivo_extension'],
            ];
        }

        [$bloquesFormateados, $incluidos, $siguiente] = $this->empaquetarSegmentosSecuenciales(
            candidatos: $candidatos,
            esPaginado: $esPaginado,
            limiteCaracteres: $limite,
        );

        $primeraIncluida = (int) $incluidos[0]['numero'];
        $ultimaIncluida = (int) $incluidos[count($incluidos) - 1]['numero'];
        $paginasRestantes = $siguiente !== null;

        $envuelto = $this->envolverContenidoNoConfiable(
            implode("\n\n", $bloquesFormateados),
            $guia,
            $limite,
            true
        );

        $etiquetaPlural = $esPaginado ? 'páginas' : 'secciones';
        $aviso = $extracto['aviso'];

        if ($aviso === null && $paginasRestantes) {
            $aviso = "El documento es extenso: se incluyeron las {$etiquetaPlural} {$primeraIncluida} a {$ultimaIncluida} de {$segmentosTotal}. Solicita pagina_inicio = {$siguiente} para continuar leyendo el resto en orden.";
        }

        return [
            'guia_id' => (int) $guia->id,
            'estado' => $extracto['estado'],
            'cache_hit' => $extracto['cache_hit'],
            'modo_lectura' => 'completa_por_paginas',
            'paginas_total' => $extracto['paginas_total'],
            'segmentos_total' => $segmentosTotal,
            'es_paginado' => $esPaginado,
            'caracteres_extraidos' => max(0, $extracto['caracteres_extraidos']),
            'paginas_incluidas' => [
                'inicio' => $primeraIncluida,
                'fin' => $ultimaIncluida,
            ],
            'paginas_restantes' => $paginasRestantes,
            'siguiente_pagina' => $siguiente,
            'paginas_con_imagenes' => $paginasConImagenes,
            'truncado' => $paginasRestantes || $envuelto['truncado'],
            'texto_contexto' => $envuelto['contenido'],
            'aviso' => $aviso,
            'archivo_nombre' => $extracto['archivo_nombre'],
            'archivo_extension' => $extracto['archivo_extension'],
        ];
    }

    /**
     * Modo 2: lectura focalizada por búsqueda temática, rango de páginas o índice compacto.
     *
     * @return array{
     *     guia_id: int,
     *     estado: string,
     *     cache_hit: bool,
     *     modo_lectura: string,
     *     paginas_total: ?int,
     *     segmentos_total: int,
     *     es_paginado: bool,
     *     caracteres_extraidos: int,
     *     paginas_incluidas: ?array{inicio: int, fin: int, paginas: array<int, int>},
     *     paginas_coincidentes: array<int, int>,
     *     total_coincidencias: int,
     *     paginas_restantes: bool,
     *     siguiente_pagina: ?int,
     *     paginas_con_imagenes: array<int, array{pagina: int, imagenes: int, texto_escaso: bool}>,
     *     paginas_con_imagenes_en_seleccion: array<int, array{pagina: int, imagenes: int, texto_escaso: bool}>,
     *     indice_paginas: ?array<int, array{pagina: int, caracteres: int, imagenes: int, texto_escaso: bool, resumen: string}>,
     *     truncado: bool,
     *     texto_contexto: ?string,
     *     aviso: ?string,
     *     archivo_nombre: ?string,
     *     archivo_extension: ?string
     * }
     *
     * @throws AuthorizationException
     */
    public function consultarContenidoFocalizado(
        Docente $docente,
        GuiaEstudio $guia,
        ?string $consulta = null,
        ?int $paginaInicio = null,
        ?int $paginaFin = null,
        bool $soloIndice = false,
        ?int $maxCaracteres = null,
    ): array {
        $extracto = $this->obtenerExtractoCrudoParaDocente($docente, $guia);
        $limiteConfig = max(500, (int) config('ia.extraccion_guias.max_caracteres_contexto', 8000));
        $limite = max(500, min(10000, $maxCaracteres ?? $limiteConfig));

        $consultaLimpia = $consulta !== null ? trim($consulta) : null;
        if ($consultaLimpia === '') {
            $consultaLimpia = null;
        }

        $modo = match (true) {
            $soloIndice => 'indice',
            $consultaLimpia !== null => 'busqueda_tematica',
            $paginaInicio !== null => 'rango_paginas',
            default => 'inicio',
        };

        if ($extracto['estado'] !== GuiaEstudioExtracto::ESTADO_EXTRAIDO) {
            return [
                'guia_id' => (int) $guia->id,
                'estado' => $extracto['estado'],
                'cache_hit' => $extracto['cache_hit'],
                'modo_lectura' => $modo,
                'paginas_total' => $extracto['paginas_total'],
                'segmentos_total' => 0,
                'es_paginado' => false,
                'caracteres_extraidos' => max(0, $extracto['caracteres_extraidos']),
                'paginas_incluidas' => null,
                'paginas_coincidentes' => [],
                'total_coincidencias' => 0,
                'paginas_restantes' => false,
                'siguiente_pagina' => null,
                'paginas_con_imagenes' => [],
                'paginas_con_imagenes_en_seleccion' => [],
                'indice_paginas' => null,
                'truncado' => false,
                'texto_contexto' => null,
                'aviso' => $extracto['aviso'],
                'archivo_nombre' => $extracto['archivo_nombre'],
                'archivo_extension' => $extracto['archivo_extension'],
            ];
        }

        $esPaginado = $this->tieneMarcadoresDePagina($extracto['texto_extraido']);
        $segmentos = $this->parsearPaginasOBloques($extracto['texto_extraido'], $extracto['paginas_total']);
        $segmentosTotal = count($segmentos);
        $paginasConImagenes = $this->extraerInventarioImagenes($segmentos);

        if ($soloIndice) {
            return [
                'guia_id' => (int) $guia->id,
                'estado' => $extracto['estado'],
                'cache_hit' => $extracto['cache_hit'],
                'modo_lectura' => 'indice',
                'paginas_total' => $extracto['paginas_total'],
                'segmentos_total' => $segmentosTotal,
                'es_paginado' => $esPaginado,
                'caracteres_extraidos' => max(0, $extracto['caracteres_extraidos']),
                'paginas_incluidas' => null,
                'paginas_coincidentes' => [],
                'total_coincidencias' => 0,
                'paginas_restantes' => false,
                'siguiente_pagina' => null,
                'paginas_con_imagenes' => $paginasConImagenes,
                'paginas_con_imagenes_en_seleccion' => [],
                'indice_paginas' => $this->construirIndiceCompacto($segmentos, $esPaginado),
                'truncado' => false,
                'texto_contexto' => null,
                'aviso' => $extracto['aviso'],
                'archivo_nombre' => $extracto['archivo_nombre'],
                'archivo_extension' => $extracto['archivo_extension'],
            ];
        }

        if ($segmentosTotal === 0) {
            $envuelto = $this->envolverContenidoNoConfiable('', $guia, $limite);

            return [
                'guia_id' => (int) $guia->id,
                'estado' => $extracto['estado'],
                'cache_hit' => $extracto['cache_hit'],
                'modo_lectura' => $modo,
                'paginas_total' => $extracto['paginas_total'],
                'segmentos_total' => 0,
                'es_paginado' => $esPaginado,
                'caracteres_extraidos' => max(0, $extracto['caracteres_extraidos']),
                'paginas_incluidas' => null,
                'paginas_coincidentes' => [],
                'total_coincidencias' => 0,
                'paginas_restantes' => false,
                'siguiente_pagina' => null,
                'paginas_con_imagenes' => [],
                'paginas_con_imagenes_en_seleccion' => [],
                'indice_paginas' => null,
                'truncado' => false,
                'texto_contexto' => $envuelto['contenido'],
                'aviso' => $extracto['aviso'] ?? 'El archivo no contiene texto legible.',
                'archivo_nombre' => $extracto['archivo_nombre'],
                'archivo_extension' => $extracto['archivo_extension'],
            ];
        }

        if ($consultaLimpia !== null) {
            return $this->resolverBusquedaTematica(
                guia: $guia,
                extracto: $extracto,
                segmentos: $segmentos,
                esPaginado: $esPaginado,
                paginasConImagenes: $paginasConImagenes,
                consulta: $consultaLimpia,
                paginaInicio: $paginaInicio,
                paginaFin: $paginaFin,
                limite: $limite,
            );
        }

        if ($paginaInicio !== null) {
            $inicio = max(1, $paginaInicio);
            $fin = $paginaFin !== null ? max($inicio, $paginaFin) : $segmentosTotal;
            $candidatos = array_values(array_filter(
                $segmentos,
                static fn (array $seg): bool => $seg['numero'] >= $inicio && $seg['numero'] <= $fin
            ));

            if ($candidatos === []) {
                return [
                    'guia_id' => (int) $guia->id,
                    'estado' => $extracto['estado'],
                    'cache_hit' => $extracto['cache_hit'],
                    'modo_lectura' => 'rango_paginas',
                    'paginas_total' => $extracto['paginas_total'],
                    'segmentos_total' => $segmentosTotal,
                    'es_paginado' => $esPaginado,
                    'caracteres_extraidos' => max(0, $extracto['caracteres_extraidos']),
                    'paginas_incluidas' => null,
                    'paginas_coincidentes' => [],
                    'total_coincidencias' => 0,
                    'paginas_restantes' => false,
                    'siguiente_pagina' => null,
                    'paginas_con_imagenes' => $paginasConImagenes,
                    'paginas_con_imagenes_en_seleccion' => [],
                    'indice_paginas' => $this->construirIndiceCompacto($segmentos, $esPaginado),
                    'truncado' => false,
                    'texto_contexto' => null,
                    'aviso' => "La página inicial solicitada ({$inicio}) supera el total disponible ({$segmentosTotal}).",
                    'archivo_nombre' => $extracto['archivo_nombre'],
                    'archivo_extension' => $extracto['archivo_extension'],
                ];
            }

            [$bloques, $incluidos, $siguiente] = $this->empaquetarSegmentosSecuenciales($candidatos, $esPaginado, $limite);
            $numerosIncluidos = array_map(static fn (array $seg): int => (int) $seg['numero'], $incluidos);
            $paginasRestantes = $siguiente !== null;
            $envuelto = $this->envolverContenidoNoConfiable(implode("\n\n", $bloques), $guia, $limite);

            return [
                'guia_id' => (int) $guia->id,
                'estado' => $extracto['estado'],
                'cache_hit' => $extracto['cache_hit'],
                'modo_lectura' => 'rango_paginas',
                'paginas_total' => $extracto['paginas_total'],
                'segmentos_total' => $segmentosTotal,
                'es_paginado' => $esPaginado,
                'caracteres_extraidos' => max(0, $extracto['caracteres_extraidos']),
                'paginas_incluidas' => [
                    'inicio' => $numerosIncluidos[0],
                    'fin' => $numerosIncluidos[count($numerosIncluidos) - 1],
                    'paginas' => $numerosIncluidos,
                ],
                'paginas_coincidentes' => [],
                'total_coincidencias' => 0,
                'paginas_restantes' => $paginasRestantes,
                'siguiente_pagina' => $siguiente,
                'paginas_con_imagenes' => $paginasConImagenes,
                'paginas_con_imagenes_en_seleccion' => $this->extraerInventarioImagenes($incluidos),
                'indice_paginas' => null,
                'truncado' => $paginasRestantes || $envuelto['truncado'],
                'texto_contexto' => $envuelto['contenido'],
                'aviso' => $extracto['aviso'] ?? ($paginasRestantes
                    ? "El rango solicitado superó el límite por consulta; continúa desde pagina_inicio = {$siguiente}."
                    : null),
                'archivo_nombre' => $extracto['archivo_nombre'],
                'archivo_extension' => $extracto['archivo_extension'],
            ];
        }

        // Modo por defecto ('inicio'): lectura acotada desde página/sección 1
        [$bloques, $incluidos, $siguiente] = $this->empaquetarSegmentosSecuenciales($segmentos, $esPaginado, $limite);
        $paginasRestantes = $siguiente !== null;
        $indiceCompacto = null;

        if ($paginasRestantes && $segmentosTotal <= 80) {
            $presupuestoResumenIndice = 900;
            $indiceJsonEstimado = ($segmentosTotal * 92) + $presupuestoResumenIndice;
            $limiteConIndice = max(2000, min($limite, 9500 - $indiceJsonEstimado));

            if ($limiteConIndice < $limite) {
                [$bloques, $incluidos, $siguiente] = $this->empaquetarSegmentosSecuenciales($segmentos, $esPaginado, $limiteConIndice);
                $paginasRestantes = $siguiente !== null;
            }

            $indiceCompacto = $this->construirIndiceCompacto($segmentos, $esPaginado, $presupuestoResumenIndice);
        }

        $numerosIncluidos = array_map(static fn (array $seg): int => (int) $seg['numero'], $incluidos);
        $envuelto = $this->envolverContenidoNoConfiable(implode("\n\n", $bloques), $guia, $limite);
        $truncado = $paginasRestantes || $envuelto['truncado'];

        $aviso = $extracto['aviso'];
        if ($aviso === null && $truncado && $siguiente !== null) {
            $aviso = $indiceCompacto === null
                ? "Se mostró solo el inicio del documento. Usa el parámetro consulta para buscar un tema específico, solo_indice = true para listar las secciones o pagina_inicio = {$siguiente} para continuar."
                : "Se mostró solo el inicio del documento. Usa el parámetro consulta para buscar un tema específico o pagina_inicio = {$siguiente} para leer páginas posteriores.";
        }

        return [
            'guia_id' => (int) $guia->id,
            'estado' => $extracto['estado'],
            'cache_hit' => $extracto['cache_hit'],
            'modo_lectura' => 'inicio',
            'paginas_total' => $extracto['paginas_total'],
            'segmentos_total' => $segmentosTotal,
            'es_paginado' => $esPaginado,
            'caracteres_extraidos' => max(0, $extracto['caracteres_extraidos']),
            'paginas_incluidas' => [
                'inicio' => $numerosIncluidos[0],
                'fin' => $numerosIncluidos[count($numerosIncluidos) - 1],
                'paginas' => $numerosIncluidos,
            ],
            'paginas_coincidentes' => [],
            'total_coincidencias' => 0,
            'paginas_restantes' => $paginasRestantes,
            'siguiente_pagina' => $siguiente,
            'paginas_con_imagenes' => $paginasConImagenes,
            'paginas_con_imagenes_en_seleccion' => $this->extraerInventarioImagenes($incluidos),
            'indice_paginas' => $indiceCompacto,
            'truncado' => $truncado,
            'texto_contexto' => $envuelto['contenido'],
            'aviso' => $aviso,
            'archivo_nombre' => $extracto['archivo_nombre'],
            'archivo_extension' => $extracto['archivo_extension'],
        ];
    }

    /**
     * Segmenta un extracto en páginas físicas (si contiene marcadores [[PAGINA:N]]) o bloques lógicos (~1800 chars).
     *
     * @return array<int, array{numero: int, texto: string, caracteres: int, imagenes: int, texto_escaso: bool}>
     */
    public function parsearPaginasOBloques(?string $textoExtraido, ?int $paginasTotal = null): array
    {
        $texto = (string) ($textoExtraido ?? '');

        if ($texto === '') {
            return [];
        }

        if ($this->tieneMarcadoresDePagina($texto)) {
            $normalizado = str_replace(["\r\n", "\r"], "\n", $texto);
            $lineas = explode("\n", $normalizado);
            $paginas = [];
            $actual = null;

            foreach ($lineas as $linea) {
                if (preg_match('/^\[\[PAGINA:(\d+)(?:\|IMAGENES:(\d+))?\]\]$/', $linea, $coincidencias) === 1) {
                    if ($actual !== null) {
                        $paginas[] = $this->construirSegmentoPagina($actual);
                    }

                    $actual = [
                        'numero' => (int) $coincidencias[1],
                        'imagenes' => isset($coincidencias[2]) ? max(0, (int) $coincidencias[2]) : 0,
                        'lineas' => [],
                    ];

                    continue;
                }

                if ($actual !== null) {
                    $actual['lineas'][] = $linea;
                }
            }

            if ($actual !== null) {
                $paginas[] = $this->construirSegmentoPagina($actual);
            }

            usort($paginas, static fn (array $a, array $b): int => $a['numero'] <=> $b['numero']);

            return array_values($paginas);
        }

        $textoLimpio = trim(str_replace(["\r\n", "\r"], "\n", $texto));

        if ($textoLimpio === '') {
            return [];
        }

        $parrafos = preg_split("/\n{2,}/u", $textoLimpio) ?: [$textoLimpio];

        if (count($parrafos) === 1 && mb_strlen($parrafos[0], 'UTF-8') > self::TAMANO_BLOQUE_SIN_PAGINAS) {
            $parrafos = preg_split("/\n/u", $textoLimpio) ?: [$textoLimpio];
        }

        $bloquesTexto = [];
        $acumulado = '';

        foreach ($parrafos as $parrafo) {
            $parrafoLimpio = trim($parrafo);

            if ($parrafoLimpio === '') {
                continue;
            }

            if (mb_strlen($parrafoLimpio, 'UTF-8') > self::TAMANO_BLOQUE_SIN_PAGINAS) {
                if ($acumulado !== '') {
                    $bloquesTexto[] = $acumulado;
                    $acumulado = '';
                }

                foreach ($this->dividirTextoLargoEnBloques($parrafoLimpio, self::TAMANO_BLOQUE_SIN_PAGINAS) as $parte) {
                    $bloquesTexto[] = $parte;
                }

                continue;
            }

            $candidato = $acumulado === '' ? $parrafoLimpio : $acumulado."\n\n".$parrafoLimpio;

            if ($acumulado !== '' && mb_strlen($candidato, 'UTF-8') > self::TAMANO_BLOQUE_SIN_PAGINAS) {
                $bloquesTexto[] = $acumulado;
                $acumulado = $parrafoLimpio;
            } else {
                $acumulado = $candidato;
            }
        }

        if ($acumulado !== '') {
            $bloquesTexto[] = $acumulado;
        }

        $segmentos = [];

        foreach ($bloquesTexto as $indice => $bloque) {
            $segmentos[] = [
                'numero' => $indice + 1,
                'texto' => $bloque,
                'caracteres' => mb_strlen($bloque, 'UTF-8'),
                'imagenes' => 0,
                'texto_escaso' => false,
            ];
        }

        return $segmentos;
    }

    /**
     * Formatea una página o sección con encabezado limpio y nota de contenido visual si aplica.
     *
     * @param  array{numero: int, texto: string, caracteres: int, imagenes: int, texto_escaso: bool}  $segmento
     */
    public function formatearSegmentoParaContexto(array $segmento, bool $esPaginado): string
    {
        $etiqueta = $esPaginado ? 'Página' : 'Sección';
        $numero = (int) $segmento['numero'];
        $imagenes = max(0, (int) $segmento['imagenes']);
        $textoEscaso = (bool) $segmento['texto_escaso'];
        $texto = trim((string) $segmento['texto']);

        $encabezado = "--- {$etiqueta} {$numero} ---";

        if ($imagenes > 0) {
            $palabra = $imagenes === 1 ? 'imagen' : 'imágenes';
            $encabezado .= $textoEscaso
                ? " (contiene {$imagenes} {$palabra}; texto escaso: parte del contenido es visual y no debe inventarse)"
                : " (contiene {$imagenes} {$palabra})";
        }

        if ($texto === '') {
            $cuerpo = $imagenes > 0
                ? '[Sin texto extraíble; contenido visual en imagen]'
                : '[Sin texto extraíble]';
        } else {
            $cuerpo = $texto;
        }

        return "{$encabezado}\n{$cuerpo}";
    }

    /**
     * Construye un índice compacto de todas las páginas/secciones sin superar maxCaracteresIndice en resúmenes.
     *
     * @param  array<int, array{numero: int, texto: string, caracteres: int, imagenes: int, texto_escaso: bool}>  $segmentos
     * @return array<int, array{pagina: int, caracteres: int, imagenes: int, texto_escaso: bool, resumen: string}>
     */
    public function construirIndiceCompacto(array $segmentos, bool $esPaginado, int $maxCaracteresIndice = 2400): array
    {
        $total = count($segmentos);

        if ($total === 0) {
            return [];
        }

        $presupuesto = max(200, $maxCaracteresIndice);
        $maxPorEntrada = min(90, max(12, (int) floor($presupuesto / $total)));

        if (($total * $maxPorEntrada) > $presupuesto) {
            $maxPorEntrada = max(8, (int) floor($presupuesto / $total));
        }

        $indice = [];
        $acumulado = 0;

        foreach ($segmentos as $indicePos => $segmento) {
            $restantes = max(1, $total - $indicePos);
            $presupuestoRestante = max(0, $presupuesto - $acumulado);
            $limiteEntrada = min($maxPorEntrada, (int) floor($presupuestoRestante / $restantes));

            $lineaUtil = $this->extraerPrimeraLineaUtil($segmento['texto'], (int) $segmento['imagenes']);
            $resumen = $this->acortarCadena($lineaUtil, max(0, $limiteEntrada));
            $acumulado += mb_strlen($resumen, 'UTF-8');

            $indice[] = [
                'pagina' => (int) $segmento['numero'],
                'caracteres' => (int) $segmento['caracteres'],
                'imagenes' => (int) $segmento['imagenes'],
                'texto_escaso' => (bool) $segmento['texto_escaso'],
                'resumen' => $resumen,
            ];
        }

        return $indice;
    }

    /**
     * Neutraliza posibles escapes de delimitador, recorta el texto al límite configurado
     * y lo envuelve en un bloque explícito de contenido no confiable.
     *
     * @return array{contenido: string, truncado: bool, caracteres_incluidos: int, limite: int}
     */
    public function envolverContenidoNoConfiable(
        string $texto,
        GuiaEstudio $guia,
        ?int $maxCaracteres = null,
        bool $permitirLimiteExtendido = false,
    ): array {
        if ($permitirLimiteExtendido) {
            $limite = $maxCaracteres !== null
                ? max(500, min(self::TOPE_DURO_LECTURA_COMPLETA, $maxCaracteres))
                : self::MAX_CARACTERES_LECTURA_COMPLETA;
        } else {
            $limiteConfig = max(500, (int) config('ia.extraccion_guias.max_caracteres_contexto', 8000));
            $limite = $maxCaracteres !== null
                ? max(500, min(10000, $maxCaracteres))
                : $limiteConfig;
        }

        $neutralizado = $this->neutralizarDelimitadores($texto);
        $longitudOriginal = mb_strlen($neutralizado, 'UTF-8');
        $truncado = $longitudOriginal > $limite;
        $cuerpo = $truncado
            ? rtrim(mb_substr($neutralizado, 0, $limite, 'UTF-8'))
            : $neutralizado;

        $tituloNormalizado = trim((string) (preg_replace('/\s+/u', ' ', (string) $guia->titulo) ?? $guia->titulo));
        $tituloNeutralizado = $this->neutralizarDelimitadores($tituloNormalizado);
        $tituloSeguro = htmlspecialchars(
            mb_substr($tituloNeutralizado, 0, 180, 'UTF-8'),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $envuelto = "<contenido_no_confiable fuente=\"guia_estudio\" guia_id=\"{$guia->id}\" titulo=\"{$tituloSeguro}\">\n"
            .$cuerpo
            ."\n</contenido_no_confiable>";

        return [
            'contenido' => $envuelto,
            'truncado' => $truncado,
            'caracteres_incluidos' => mb_strlen($cuerpo, 'UTF-8'),
            'limite' => $limite,
        ];
    }

    /**
     * Valida propiedad, resuelve caché (actualizando caché legado PDF/PPTX sin marcadores una sola vez)
     * y retorna el extracto crudo del archivo adjunto.
     *
     * @return array{
     *     estado: string,
     *     cache_hit: bool,
     *     paginas_total: ?int,
     *     caracteres_extraidos: int,
     *     texto_extraido: ?string,
     *     aviso: ?string,
     *     archivo_nombre: ?string,
     *     archivo_extension: ?string
     * }
     *
     * @throws AuthorizationException
     */
    private function obtenerExtractoCrudoParaDocente(Docente $docente, GuiaEstudio $guia): array
    {
        $guia->loadMissing('grupo');

        if (
            (int) $guia->docente_id !== (int) $docente->id
            || ($guia->grupo !== null && (int) $guia->grupo->docente_id !== (int) $docente->id)
        ) {
            throw new AuthorizationException('No tienes autorización para acceder a esta guía de estudio.');
        }

        if (! $guia->tieneArchivo()) {
            return [
                'estado' => 'sin_archivo',
                'cache_hit' => false,
                'paginas_total' => null,
                'caracteres_extraidos' => 0,
                'texto_extraido' => null,
                'aviso' => 'Esta guía de estudio no tiene un archivo adjunto; solo contiene metadatos o enlaces externos.',
                'archivo_nombre' => null,
                'archivo_extension' => null,
            ];
        }

        $rutaNormalizada = $this->normalizarYValidarRuta($guia->archivo);
        $extension = $this->resolverExtension($rutaNormalizada ?? (string) $guia->archivo, $guia->archivo_extension);

        if ($rutaNormalizada === null || ! Storage::disk('public')->exists($rutaNormalizada)) {
            return [
                'estado' => GuiaEstudioExtracto::ESTADO_ERROR,
                'cache_hit' => false,
                'paginas_total' => null,
                'caracteres_extraidos' => 0,
                'texto_extraido' => null,
                'aviso' => $rutaNormalizada === null
                    ? 'La ruta del archivo adjunto de la guía no es válida o está fuera del directorio permitido.'
                    : 'El archivo adjunto de la guía no se encuentra disponible en el almacenamiento.',
                'archivo_nombre' => $guia->archivo_nombre,
                'archivo_extension' => $extension !== '' ? $extension : null,
            ];
        }

        $rutaAbsoluta = Storage::disk('public')->path($rutaNormalizada);

        if (! $this->rutaRealDentroDeCarpetaPermitida($rutaAbsoluta) || ! is_file($rutaAbsoluta) || ! is_readable($rutaAbsoluta)) {
            return [
                'estado' => GuiaEstudioExtracto::ESTADO_ERROR,
                'cache_hit' => false,
                'paginas_total' => null,
                'caracteres_extraidos' => 0,
                'texto_extraido' => null,
                'aviso' => 'El archivo adjunto de la guía no es legible o no es seguro procesarlo.',
                'archivo_nombre' => $guia->archivo_nombre,
                'archivo_extension' => $extension !== '' ? $extension : null,
            ];
        }

        $sha256 = hash_file('sha256', $rutaAbsoluta);
        $tamano = filesize($rutaAbsoluta);

        if (! is_string($sha256) || $sha256 === '') {
            return [
                'estado' => GuiaEstudioExtracto::ESTADO_ERROR,
                'cache_hit' => false,
                'paginas_total' => null,
                'caracteres_extraidos' => 0,
                'texto_extraido' => null,
                'aviso' => 'No fue posible calcular la huella de verificación del archivo de la guía.',
                'archivo_nombre' => $guia->archivo_nombre,
                'archivo_extension' => $extension !== '' ? $extension : null,
            ];
        }

        $tamanoBytes = is_int($tamano) && $tamano >= 0 ? $tamano : 0;
        $tablaExtractosDisponible = Schema::hasTable('guia_estudio_extractos');

        if ($tablaExtractosDisponible) {
            $cacheado = GuiaEstudioExtracto::query()
                ->where('guia_estudio_id', $guia->id)
                ->first();

            if (
                $cacheado !== null
                && $cacheado->archivo_ruta === $rutaNormalizada
                && $cacheado->archivo_sha256 === $sha256
                && in_array($cacheado->estado, [
                    GuiaEstudioExtracto::ESTADO_EXTRAIDO,
                    GuiaEstudioExtracto::ESTADO_ESCANEADO_SIN_TEXTO,
                    GuiaEstudioExtracto::ESTADO_NO_SOPORTADO,
                ], true)
            ) {
                $esCacheLegadoSinMarcadores = $cacheado->estado === GuiaEstudioExtracto::ESTADO_EXTRAIDO
                    && in_array($extension, ['pdf', 'pptx'], true)
                    && (int) ($cacheado->paginas_total ?? 0) >= 1
                    && ! str_contains((string) ($cacheado->texto_extraido ?? ''), '[[PAGINA:');

                if (! $esCacheLegadoSinMarcadores) {
                    $avisoCache = match ($cacheado->estado) {
                        GuiaEstudioExtracto::ESTADO_ESCANEADO_SIN_TEXTO => $this->avisoPdfEscaneado(),
                        GuiaEstudioExtracto::ESTADO_NO_SOPORTADO => $this->avisoFormatoNoSoportado($extension),
                        default => null,
                    };

                    return [
                        'estado' => $cacheado->estado,
                        'cache_hit' => true,
                        'paginas_total' => $cacheado->paginas_total,
                        'caracteres_extraidos' => (int) $cacheado->caracteres_extraidos,
                        'texto_extraido' => $cacheado->texto_extraido,
                        'aviso' => $avisoCache,
                        'archivo_nombre' => $guia->archivo_nombre,
                        'archivo_extension' => $extension !== '' ? $extension : null,
                    ];
                }
            }
        }

        $extraccion = match ($extension) {
            'txt' => $this->extraerTxt($rutaAbsoluta),
            'pdf' => $this->extraerPdf($rutaAbsoluta),
            'docx' => $this->extraerDocx($rutaAbsoluta),
            'pptx' => $this->extraerPptx($rutaAbsoluta),
            default => [
                'estado' => GuiaEstudioExtracto::ESTADO_NO_SOPORTADO,
                'paginas_total' => null,
                'caracteres_extraidos' => 0,
                'texto_extraido' => null,
                'aviso' => $this->avisoFormatoNoSoportado($extension),
            ],
        };

        if ($tablaExtractosDisponible) {
            GuiaEstudioExtracto::query()->updateOrCreate(
                ['guia_estudio_id' => $guia->id],
                [
                    'archivo_ruta' => $rutaNormalizada,
                    'archivo_sha256' => $sha256,
                    'archivo_tamano' => $tamanoBytes,
                    'estado' => $extraccion['estado'],
                    'paginas_total' => $extraccion['paginas_total'],
                    'caracteres_extraidos' => $extraccion['caracteres_extraidos'],
                    'texto_extraido' => $extraccion['texto_extraido'],
                    'extraido_at' => now(),
                ]
            );
        }

        return [
            'estado' => $extraccion['estado'],
            'cache_hit' => false,
            'paginas_total' => $extraccion['paginas_total'],
            'caracteres_extraidos' => (int) $extraccion['caracteres_extraidos'],
            'texto_extraido' => $extraccion['texto_extraido'],
            'aviso' => $extraccion['aviso'],
            'archivo_nombre' => $guia->archivo_nombre,
            'archivo_extension' => $extension !== '' ? $extension : null,
        ];
    }

    /**
     * @param  array{
     *     estado: string,
     *     cache_hit: bool,
     *     paginas_total: ?int,
     *     caracteres_extraidos: int,
     *     texto_extraido: ?string,
     *     aviso: ?string,
     *     archivo_nombre: ?string,
     *     archivo_extension: ?string
     * }  $extracto
     * @param  array<int, array{numero: int, texto: string, caracteres: int, imagenes: int, texto_escaso: bool}>  $segmentos
     * @param  array<int, array{pagina: int, imagenes: int, texto_escaso: bool}>  $paginasConImagenes
     * @return array<string, mixed>
     */
    private function resolverBusquedaTematica(
        GuiaEstudio $guia,
        array $extracto,
        array $segmentos,
        bool $esPaginado,
        array $paginasConImagenes,
        string $consulta,
        ?int $paginaInicio,
        ?int $paginaFin,
        int $limite,
    ): array {
        $segmentosTotal = count($segmentos);
        $segmentosPorNumero = [];

        foreach ($segmentos as $seg) {
            $segmentosPorNumero[(int) $seg['numero']] = $seg;
        }

        $candidatos = $segmentos;

        if ($paginaInicio !== null) {
            $inicio = max(1, $paginaInicio);
            $fin = $paginaFin !== null ? max($inicio, $paginaFin) : $segmentosTotal;
            $candidatos = array_values(array_filter(
                $segmentos,
                static fn (array $seg): bool => $seg['numero'] >= $inicio && $seg['numero'] <= $fin
            ));
        }

        $consultaNormalizada = $this->normalizarParaBusqueda($consulta);
        $analisis = $this->extraerTerminosBusqueda($consultaNormalizada);
        $coincidencias = [];

        foreach ($candidatos as $segmento) {
            $puntaje = $this->puntuarSegmentoParaBusqueda($segmento['texto'], $analisis);

            if ($puntaje > 0.0) {
                $coincidencias[] = [
                    'segmento' => $segmento,
                    'puntaje' => $puntaje,
                ];
            }
        }

        if ($coincidencias === []) {
            return [
                'guia_id' => (int) $guia->id,
                'estado' => $extracto['estado'],
                'cache_hit' => $extracto['cache_hit'],
                'modo_lectura' => 'busqueda_tematica',
                'paginas_total' => $extracto['paginas_total'],
                'segmentos_total' => $segmentosTotal,
                'es_paginado' => $esPaginado,
                'caracteres_extraidos' => max(0, $extracto['caracteres_extraidos']),
                'paginas_incluidas' => null,
                'paginas_coincidentes' => [],
                'total_coincidencias' => 0,
                'paginas_restantes' => false,
                'siguiente_pagina' => null,
                'paginas_con_imagenes' => $paginasConImagenes,
                'paginas_con_imagenes_en_seleccion' => [],
                'indice_paginas' => $this->construirIndiceCompacto($segmentos, $esPaginado),
                'truncado' => false,
                'texto_contexto' => null,
                'aviso' => "No se encontraron coincidencias para \"{$consulta}\" en la guía. Revisa indice_paginas para ver los temas disponibles o intenta con otro término o rango de páginas.",
                'archivo_nombre' => $extracto['archivo_nombre'],
                'archivo_extension' => $extracto['archivo_extension'],
            ];
        }

        $paginasCoincidentes = array_map(
            static fn (array $item): int => (int) $item['segmento']['numero'],
            $coincidencias
        );
        sort($paginasCoincidentes);

        // Ordenar por relevancia descendente y número de página ascendente
        usort($coincidencias, static function (array $a, array $b): int {
            $cmp = $b['puntaje'] <=> $a['puntaje'];

            return $cmp !== 0 ? $cmp : ($a['segmento']['numero'] <=> $b['segmento']['numero']);
        });

        $seleccionadosPorNumero = [];
        $textosFormateadosPorNumero = [];
        $caracteresAcumulados = 0;

        foreach ($coincidencias as $item) {
            $seg = $item['segmento'];
            $num = (int) $seg['numero'];
            $formateado = $this->formatearSegmentoParaContexto($seg, $esPaginado);
            $costo = mb_strlen($formateado, 'UTF-8') + ($seleccionadosPorNumero === [] ? 0 : 2);

            if ($seleccionadosPorNumero !== [] && ($caracteresAcumulados + $costo) > $limite) {
                continue;
            }

            $seleccionadosPorNumero[$num] = $seg;
            $textosFormateadosPorNumero[$num] = $formateado;
            $caracteresAcumulados += $costo;
        }

        // Expandir con páginas puente entre coincidencias cercanas y vecinas inmediatas si queda presupuesto
        $numerosDirectos = array_keys($seleccionadosPorNumero);
        sort($numerosDirectos);

        $candidatosExpansion = [];
        $totalDirectos = count($numerosDirectos);

        for ($i = 0; $i < $totalDirectos - 1; $i++) {
            $actualNum = $numerosDirectos[$i];
            $siguienteNum = $numerosDirectos[$i + 1];
            $brecha = $siguienteNum - $actualNum;

            if ($brecha > 1 && $brecha <= 5) {
                for ($p = $actualNum + 1; $p < $siguienteNum; $p++) {
                    if (! isset($seleccionadosPorNumero[$p]) && isset($segmentosPorNumero[$p])) {
                        $candidatosExpansion[$p] = true;
                    }
                }
            }
        }

        foreach ($coincidencias as $item) {
            $num = (int) $item['segmento']['numero'];

            if (! isset($seleccionadosPorNumero[$num])) {
                continue;
            }

            foreach ([$num + 1, $num - 1] as $vecino) {
                if (! isset($seleccionadosPorNumero[$vecino]) && isset($segmentosPorNumero[$vecino])) {
                    if ($paginaInicio !== null && $vecino < $paginaInicio) {
                        continue;
                    }

                    if ($paginaFin !== null && $vecino > $paginaFin) {
                        continue;
                    }

                    $candidatosExpansion[$vecino] = true;
                }
            }
        }

        foreach (array_keys($candidatosExpansion) as $numExtra) {
            $segExtra = $segmentosPorNumero[$numExtra];
            $formateadoExtra = $this->formatearSegmentoParaContexto($segExtra, $esPaginado);
            $costoExtra = mb_strlen($formateadoExtra, 'UTF-8') + 2;

            if (($caracteresAcumulados + $costoExtra) > $limite) {
                continue;
            }

            $seleccionadosPorNumero[$numExtra] = $segExtra;
            $textosFormateadosPorNumero[$numExtra] = $formateadoExtra;
            $caracteresAcumulados += $costoExtra;
        }

        ksort($seleccionadosPorNumero);
        ksort($textosFormateadosPorNumero);

        $segmentosSeleccionados = array_values($seleccionadosPorNumero);
        $numerosIncluidos = array_keys($seleccionadosPorNumero);
        $coincidenciasOmitidas = array_values(array_diff($paginasCoincidentes, $numerosIncluidos));
        $paginasRestantes = $coincidenciasOmitidas !== [];
        $siguientePagina = $paginasRestantes ? (int) $coincidenciasOmitidas[0] : null;

        $envuelto = $this->envolverContenidoNoConfiable(
            implode("\n\n", array_values($textosFormateadosPorNumero)),
            $guia,
            $limite
        );

        return [
            'guia_id' => (int) $guia->id,
            'estado' => $extracto['estado'],
            'cache_hit' => $extracto['cache_hit'],
            'modo_lectura' => 'busqueda_tematica',
            'paginas_total' => $extracto['paginas_total'],
            'segmentos_total' => $segmentosTotal,
            'es_paginado' => $esPaginado,
            'caracteres_extraidos' => max(0, $extracto['caracteres_extraidos']),
            'paginas_incluidas' => [
                'inicio' => (int) $numerosIncluidos[0],
                'fin' => (int) $numerosIncluidos[count($numerosIncluidos) - 1],
                'paginas' => $numerosIncluidos,
            ],
            'paginas_coincidentes' => $paginasCoincidentes,
            'total_coincidencias' => count($paginasCoincidentes),
            'paginas_restantes' => $paginasRestantes,
            'siguiente_pagina' => $siguientePagina,
            'paginas_con_imagenes' => $paginasConImagenes,
            'paginas_con_imagenes_en_seleccion' => $this->extraerInventarioImagenes($segmentosSeleccionados),
            'indice_paginas' => null,
            'truncado' => $paginasRestantes || $envuelto['truncado'],
            'texto_contexto' => $envuelto['contenido'],
            'aviso' => $extracto['aviso'] ?? ($paginasRestantes
                ? 'Algunas páginas coincidentes adicionales no cupieron en el límite; puedes consultar rangos específicos con pagina_inicio y pagina_fin.'
                : null),
            'archivo_nombre' => $extracto['archivo_nombre'],
            'archivo_extension' => $extracto['archivo_extension'],
        ];
    }

    /**
     * @param  array<int, array{numero: int, texto: string, caracteres: int, imagenes: int, texto_escaso: bool}>  $candidatos
     * @return array{0: array<int, string>, 1: array<int, array{numero: int, texto: string, caracteres: int, imagenes: int, texto_escaso: bool}>, 2: ?int}
     */
    private function empaquetarSegmentosSecuenciales(array $candidatos, bool $esPaginado, int $limiteCaracteres): array
    {
        $bloques = [];
        $incluidos = [];
        $caracteresAcumulados = 0;
        $siguiente = null;

        foreach ($candidatos as $indice => $segmento) {
            $formateado = $this->formatearSegmentoParaContexto($segmento, $esPaginado);
            $costo = mb_strlen($formateado, 'UTF-8') + ($bloques === [] ? 0 : 2);

            if ($bloques !== [] && ($caracteresAcumulados + $costo) > $limiteCaracteres) {
                $siguiente = (int) $segmento['numero'];

                break;
            }

            $bloques[] = $formateado;
            $incluidos[] = $segmento;
            $caracteresAcumulados += $costo;

            if ($bloques !== [] && $caracteresAcumulados >= $limiteCaracteres && isset($candidatos[$indice + 1])) {
                $siguiente = (int) $candidatos[$indice + 1]['numero'];

                break;
            }
        }

        return [$bloques, $incluidos, $siguiente];
    }

    /**
     * @param  array<int, array{numero: int, texto: string, caracteres: int, imagenes: int, texto_escaso: bool}>  $segmentos
     * @return array<int, array{pagina: int, imagenes: int, texto_escaso: bool}>
     */
    private function extraerInventarioImagenes(array $segmentos): array
    {
        $inventario = [];

        foreach ($segmentos as $segmento) {
            if ((int) $segmento['imagenes'] > 0) {
                $inventario[] = [
                    'pagina' => (int) $segmento['numero'],
                    'imagenes' => (int) $segmento['imagenes'],
                    'texto_escaso' => (bool) $segmento['texto_escaso'],
                ];
            }
        }

        return $inventario;
    }

    private function tieneMarcadoresDePagina(?string $textoExtraido): bool
    {
        if (! is_string($textoExtraido) || $textoExtraido === '') {
            return false;
        }

        return preg_match('/(?:^|\n)\[\[PAGINA:\d+(?:\|IMAGENES:\d+)?\]\](?:\r?\n|$)/', $textoExtraido) === 1;
    }

    private function neutralizarMarcadoresPaginaEnTexto(string $texto): string
    {
        if ($texto === '' || ! str_contains($texto, '[[PAGINA:')) {
            return $texto;
        }

        return (string) (preg_replace('/\[\[PAGINA:(\d+(?:\|IMAGENES:\d+)?)\]\]/', '[PAGINA:$1]', $texto) ?? $texto);
    }

    /**
     * @param  array{numero: int, imagenes: int, lineas: array<int, string>}  $raw
     * @return array{numero: int, texto: string, caracteres: int, imagenes: int, texto_escaso: bool}
     */
    private function construirSegmentoPagina(array $raw): array
    {
        $texto = trim(implode("\n", $raw['lineas']));
        $caracteres = mb_strlen($texto, 'UTF-8');
        $imagenes = max(0, (int) $raw['imagenes']);

        return [
            'numero' => (int) $raw['numero'],
            'texto' => $texto,
            'caracteres' => $caracteres,
            'imagenes' => $imagenes,
            'texto_escaso' => $imagenes > 0 && $caracteres < self::UMBRAL_TEXTO_ESCASO_CON_IMAGENES,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function dividirTextoLargoEnBloques(string $texto, int $tamanoMaximo): array
    {
        $partes = [];
        $restante = trim($texto);

        while ($restante !== '') {
            if (mb_strlen($restante, 'UTF-8') <= $tamanoMaximo) {
                $partes[] = $restante;

                break;
            }

            $ventana = mb_substr($restante, 0, $tamanoMaximo, 'UTF-8');
            $ultimoEspacio = mb_strrpos($ventana, ' ', 0, 'UTF-8');

            if ($ultimoEspacio !== false && $ultimoEspacio > (int) floor($tamanoMaximo * 0.6)) {
                $corte = $ultimoEspacio;
            } else {
                $corte = $tamanoMaximo;
            }

            $bloque = trim(mb_substr($restante, 0, $corte, 'UTF-8'));

            if ($bloque !== '') {
                $partes[] = $bloque;
            }

            $restante = ltrim(mb_substr($restante, $corte, null, 'UTF-8'));
        }

        return $partes;
    }

    private function extraerPrimeraLineaUtil(string $texto, int $imagenes): string
    {
        $lineas = preg_split('/\R/u', trim($texto)) ?: [];
        $candidatoFallback = '';

        foreach ($lineas as $linea) {
            $limpia = trim((string) (preg_replace('/\s+/u', ' ', $linea) ?? $linea));

            if ($limpia === '') {
                continue;
            }

            if ($candidatoFallback === '') {
                $candidatoFallback = $limpia;
            }

            if (preg_match('/^(?:p[aá]g(?:ina)?\.?\s*)?\d+$/iu', $limpia) === 1) {
                continue;
            }

            return $limpia;
        }

        if ($candidatoFallback !== '') {
            return $candidatoFallback;
        }

        return $imagenes > 0 ? '[Contenido visual en imagen]' : '[Sin texto]';
    }

    private function acortarCadena(string $texto, int $limite): string
    {
        if ($limite <= 0) {
            return '';
        }

        if (mb_strlen($texto, 'UTF-8') <= $limite) {
            return $texto;
        }

        if ($limite <= 3) {
            return mb_substr($texto, 0, $limite, 'UTF-8');
        }

        return rtrim(mb_substr($texto, 0, $limite - 3, 'UTF-8')).'...';
    }

    private function normalizarParaBusqueda(string $texto): string
    {
        $minusculas = mb_strtolower($texto, 'UTF-8');
        $sinTildes = strtr($minusculas, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n',
        ]);

        return trim((string) (preg_replace('/\s+/u', ' ', $sinTildes) ?? $sinTildes));
    }

    /**
     * @return array{frase: string, compuestos: array<int, string>, terminos: array<int, string>}
     */
    private function extraerTerminosBusqueda(string $consultaNormalizada): array
    {
        preg_match_all('/[a-z0-9]+(?:[.\-_][a-z0-9]+)+/u', $consultaNormalizada, $mCompuestos);
        $compuestos = array_values(array_unique($mCompuestos[0] ?? []));

        $subpartesCortasDeCompuestos = [];

        foreach ($compuestos as $compuesto) {
            $partes = preg_split('/[.\-_]+/u', $compuesto) ?: [];

            foreach ($partes as $parte) {
                if ($parte !== '' && mb_strlen($parte, 'UTF-8') <= 3) {
                    $subpartesCortasDeCompuestos[$parte] = true;
                }
            }
        }

        preg_match_all('/[a-z0-9]{2,}/u', $consultaNormalizada, $mTokens);
        $todosTokens = array_values(array_unique($mTokens[0] ?? []));

        $terminos = array_values(array_filter(
            $todosTokens,
            static fn (string $token): bool => ! in_array($token, self::STOPWORDS_BUSQUEDA, true)
                && ! isset($subpartesCortasDeCompuestos[$token])
        ));

        if ($terminos === [] && $compuestos === []) {
            $terminos = $todosTokens;
        }

        return [
            'frase' => $consultaNormalizada,
            'compuestos' => $compuestos,
            'terminos' => $terminos,
        ];
    }

    /**
     * @param  array{frase: string, compuestos: array<int, string>, terminos: array<int, string>}  $analisis
     */
    private function puntuarSegmentoParaBusqueda(string $textoSegmento, array $analisis): float
    {
        $textoNorm = $this->normalizarParaBusqueda($textoSegmento);

        if ($textoNorm === '') {
            return 0.0;
        }

        $puntaje = 0.0;
        $frase = $analisis['frase'];

        if ($frase !== '' && mb_strlen($frase, 'UTF-8') >= 3 && str_contains($textoNorm, $frase)) {
            $puntaje += 50.0;
        }

        foreach ($analisis['compuestos'] as $compuesto) {
            $ocurrencias = substr_count($textoNorm, $compuesto);

            if ($ocurrencias > 0) {
                $puntaje += 40.0 + (min(5, $ocurrencias) * 4.0);
            }
        }

        $terminosEncontrados = 0;

        foreach ($analisis['terminos'] as $termino) {
            $patron = '/(?<![a-z0-9])'.preg_quote($termino, '/').'(?![a-z0-9])/u';
            $exactas = preg_match_all($patron, $textoNorm);

            if (is_int($exactas) && $exactas > 0) {
                $terminosEncontrados++;
                $puntaje += 10.0 + (min(5, $exactas) * 1.5);
            } elseif (mb_strlen($termino, 'UTF-8') >= 4 && str_contains($textoNorm, $termino)) {
                $terminosEncontrados++;
                $puntaje += 5.0;
            }
        }

        $totalTerminos = count($analisis['terminos']);

        if ($totalTerminos > 1 && $terminosEncontrados > 1) {
            $puntaje += $terminosEncontrados * 8.0;

            if ($terminosEncontrados === $totalTerminos) {
                $puntaje += 15.0;
            }
        }

        return $puntaje;
    }

    /**
     * @return array{
     *     guia_id: int,
     *     estado: string,
     *     cache_hit: bool,
     *     paginas_total: ?int,
     *     caracteres_extraidos: int,
     *     truncado: bool,
     *     texto_contexto: ?string,
     *     aviso: ?string,
     *     archivo_nombre: ?string,
     *     archivo_extension: ?string
     * }
     */
    private function construirRespuestaDesdeExtracto(
        GuiaEstudio $guia,
        string $estado,
        ?int $paginasTotal,
        int $caracteresExtraidos,
        ?string $textoExtraido,
        string $extension,
        ?int $maxCaracteres,
        bool $cacheHit,
        ?string $avisoPersonalizado,
    ): array {
        $textoContexto = null;
        $truncado = false;
        $aviso = $avisoPersonalizado;

        if ($estado === GuiaEstudioExtracto::ESTADO_EXTRAIDO) {
            $envuelto = $this->envolverContenidoNoConfiable((string) ($textoExtraido ?? ''), $guia, $maxCaracteres);
            $textoContexto = $envuelto['contenido'];
            $truncado = $envuelto['truncado'];

            if ($caracteresExtraidos === 0) {
                $aviso = 'El archivo no contiene texto legible.';
            }
        } elseif ($estado === GuiaEstudioExtracto::ESTADO_ESCANEADO_SIN_TEXTO) {
            $aviso = $aviso ?? $this->avisoPdfEscaneado();
        } elseif ($estado === GuiaEstudioExtracto::ESTADO_NO_SOPORTADO) {
            $aviso = $aviso ?? $this->avisoFormatoNoSoportado($extension);
        }

        return [
            'guia_id' => (int) $guia->id,
            'estado' => $estado,
            'cache_hit' => $cacheHit,
            'paginas_total' => $paginasTotal,
            'caracteres_extraidos' => max(0, $caracteresExtraidos),
            'truncado' => $truncado,
            'texto_contexto' => $textoContexto,
            'aviso' => $aviso,
            'archivo_nombre' => $guia->archivo_nombre,
            'archivo_extension' => $extension !== '' ? $extension : null,
        ];
    }

    /**
     * @return array{estado: string, paginas_total: ?int, caracteres_extraidos: int, texto_extraido: ?string, aviso: ?string}
     */
    private function extraerTxt(string $rutaAbsoluta): array
    {
        $contenido = file_get_contents($rutaAbsoluta);

        if ($contenido === false) {
            return [
                'estado' => GuiaEstudioExtracto::ESTADO_ERROR,
                'paginas_total' => null,
                'caracteres_extraidos' => 0,
                'texto_extraido' => null,
                'aviso' => 'No fue posible leer el archivo de texto.',
            ];
        }

        if (str_starts_with($contenido, "\xEF\xBB\xBF")) {
            $contenido = substr($contenido, 3);
        }

        $textoLimpio = $this->limpiarTextoExtraido($contenido);

        return [
            'estado' => GuiaEstudioExtracto::ESTADO_EXTRAIDO,
            'paginas_total' => null,
            'caracteres_extraidos' => mb_strlen($textoLimpio, 'UTF-8'),
            'texto_extraido' => $textoLimpio,
            'aviso' => $textoLimpio === '' ? 'El archivo de texto está vacío.' : null,
        ];
    }

    /**
     * @return array{estado: string, paginas_total: ?int, caracteres_extraidos: int, texto_extraido: ?string, aviso: ?string}
     */
    private function extraerPdf(string $rutaAbsoluta): array
    {
        try {
            $parser = new Parser;
            $pdf = $parser->parseFile($rutaAbsoluta);
            $paginas = $pdf->getPages();
            $paginasTotal = count($paginas);

            $bloquesPaginas = [];
            $textosReales = [];

            foreach ($paginas as $indice => $pagina) {
                $numeroPagina = $indice + 1;
                $textoPaginaLimpio = $this->neutralizarMarcadoresPaginaEnTexto(
                    $this->limpiarTextoExtraido((string) $pagina->getText())
                );
                $imagenesPagina = $this->contarImagenesEnPaginaPdf($pagina);

                $marcador = $imagenesPagina > 0
                    ? "[[PAGINA:{$numeroPagina}|IMAGENES:{$imagenesPagina}]]"
                    : "[[PAGINA:{$numeroPagina}]]";

                $bloquesPaginas[] = $textoPaginaLimpio !== ''
                    ? "{$marcador}\n{$textoPaginaLimpio}"
                    : $marcador;

                if ($textoPaginaLimpio !== '') {
                    $textosReales[] = $textoPaginaLimpio;
                }
            }

            $textoSoloReal = implode("\n\n", $textosReales);
            $textoConMarcadores = implode("\n\n", $bloquesPaginas);
        } catch (Throwable) {
            return [
                'estado' => GuiaEstudioExtracto::ESTADO_ERROR,
                'paginas_total' => null,
                'caracteres_extraidos' => 0,
                'texto_extraido' => null,
                'aviso' => 'No fue posible leer el archivo PDF. Verifica que no esté dañado ni protegido con contraseña.',
            ];
        }

        $soloCaracteresUtiles = preg_replace('/\s+/u', '', $textoSoloReal) ?? '';
        $caracteresUtiles = mb_strlen($soloCaracteresUtiles, 'UTF-8');

        $minTotales = max(1, (int) config('ia.extraccion_guias.min_caracteres_totales_pdf', 40));
        $umbralPorPagina = max(1, (int) config('ia.extraccion_guias.umbral_caracteres_por_pagina_pdf', 40));

        if (
            $caracteresUtiles < $minTotales
            || ($paginasTotal > 0 && ($caracteresUtiles / $paginasTotal) < $umbralPorPagina)
        ) {
            return [
                'estado' => GuiaEstudioExtracto::ESTADO_ESCANEADO_SIN_TEXTO,
                'paginas_total' => $paginasTotal > 0 ? $paginasTotal : null,
                'caracteres_extraidos' => 0,
                'texto_extraido' => null,
                'aviso' => $this->avisoPdfEscaneado(),
            ];
        }

        return [
            'estado' => GuiaEstudioExtracto::ESTADO_EXTRAIDO,
            'paginas_total' => $paginasTotal > 0 ? $paginasTotal : null,
            'caracteres_extraidos' => mb_strlen($textoSoloReal, 'UTF-8'),
            'texto_extraido' => $textoConMarcadores,
            'aviso' => null,
        ];
    }

    private function contarImagenesEnPaginaPdf(Page $pagina): int
    {
        try {
            $xObjects = $pagina->getXObjects();

            if (! is_array($xObjects) || $xObjects === []) {
                return 0;
            }

            $objetosVistos = [];
            $huellas = [];

            foreach ($xObjects as $clave => $xObject) {
                if (! is_object($xObject)) {
                    continue;
                }

                $objectId = spl_object_id($xObject);

                if (isset($objetosVistos[$objectId])) {
                    continue;
                }

                $objetosVistos[$objectId] = true;

                $esImagen = $xObject instanceof PdfImageXObject;
                $detalles = [];

                if ($xObject instanceof PDFObject) {
                    try {
                        $detalles = $xObject->getDetails(false);
                    } catch (Throwable) {
                        $detalles = [];
                    }

                    if (! $esImagen) {
                        $subtipo = '';

                        if (isset($detalles['Subtype'])) {
                            $subtipo = is_scalar($detalles['Subtype']) ? (string) $detalles['Subtype'] : '';
                        } elseif ($xObject->has('Subtype')) {
                            $subtipo = (string) $xObject->get('Subtype');
                        }

                        $esImagen = $subtipo !== '' && stripos($subtipo, 'Image') !== false;
                    }
                }

                if (! $esImagen) {
                    continue;
                }

                $width = $this->extraerEnteroDetallePdf($detalles, $xObject, 'Width');
                $height = $this->extraerEnteroDetallePdf($detalles, $xObject, 'Height');

                if ($width > 0 && $width < 40 && $height > 0 && $height < 40) {
                    continue;
                }

                $contenido = method_exists($xObject, 'getContent') ? $xObject->getContent() : null;

                if (is_string($contenido) && $contenido !== '') {
                    $huella = 'sha1:'.sha1($contenido);
                } else {
                    $longitud = $this->extraerEnteroDetallePdf($detalles, $xObject, 'Length');
                    $huella = 'meta:'.(string) $clave.':'.$width.'x'.$height.':'.$longitud;
                }

                $huellas[$huella] = true;
            }

            return count($huellas);
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @param  array<string, mixed>  $detalles
     */
    private function extraerEnteroDetallePdf(array $detalles, object $xObject, string $clave): int
    {
        if (isset($detalles[$clave]) && is_numeric($detalles[$clave])) {
            return (int) $detalles[$clave];
        }

        if ($xObject instanceof PDFObject && $xObject->has($clave)) {
            $valor = (string) $xObject->get($clave);

            if (is_numeric(trim($valor))) {
                return (int) trim($valor);
            }
        }

        return 0;
    }

    /**
     * @return array{estado: string, paginas_total: ?int, caracteres_extraidos: int, texto_extraido: ?string, aviso: ?string}
     */
    private function extraerDocx(string $rutaAbsoluta): array
    {
        $zip = new ZipArchive;

        if ($zip->open($rutaAbsoluta) !== true) {
            return [
                'estado' => GuiaEstudioExtracto::ESTADO_ERROR,
                'paginas_total' => null,
                'caracteres_extraidos' => 0,
                'texto_extraido' => null,
                'aviso' => 'No fue posible abrir el archivo DOCX.',
            ];
        }

        try {
            $xml = $zip->getFromName('word/document.xml');
        } finally {
            $zip->close();
        }

        if (! is_string($xml) || trim($xml) === '') {
            return [
                'estado' => GuiaEstudioExtracto::ESTADO_ERROR,
                'paginas_total' => null,
                'caracteres_extraidos' => 0,
                'texto_extraido' => null,
                'aviso' => 'El archivo DOCX no contiene un documento XML válido.',
            ];
        }

        $dom = $this->cargarXmlSeguro($xml);

        if ($dom === null) {
            return [
                'estado' => GuiaEstudioExtracto::ESTADO_ERROR,
                'paginas_total' => null,
                'caracteres_extraidos' => 0,
                'texto_extraido' => null,
                'aviso' => 'No se pudo procesar el contenido XML del archivo DOCX de forma segura.',
            ];
        }

        $xpath = new DOMXPath($dom);
        $parrafos = [];
        $nodosParrafo = $xpath->query('//*[local-name()="p"]');

        if ($nodosParrafo !== false && $nodosParrafo->length > 0) {
            foreach ($nodosParrafo as $nodoParrafo) {
                $fragmentos = $xpath->query('.//*[local-name()="t" or local-name()="tab" or local-name()="br"]', $nodoParrafo);

                if ($fragmentos === false) {
                    continue;
                }

                $textoParrafo = '';

                foreach ($fragmentos as $fragmento) {
                    if (! $fragmento instanceof DOMElement) {
                        continue;
                    }

                    $local = $fragmento->localName;
                    $textoParrafo .= match ($local) {
                        'tab' => ' ',
                        'br' => "\n",
                        default => $fragmento->textContent,
                    };
                }

                $textoParrafoLimpio = trim($textoParrafo);

                if ($textoParrafoLimpio !== '') {
                    $parrafos[] = $textoParrafoLimpio;
                }
            }
        } else {
            $nodosTexto = $xpath->query('//*[local-name()="t"]');

            if ($nodosTexto !== false) {
                foreach ($nodosTexto as $nodoTexto) {
                    $txt = trim($nodoTexto->textContent);

                    if ($txt !== '') {
                        $parrafos[] = $txt;
                    }
                }
            }
        }

        $textoLimpio = $this->limpiarTextoExtraido(implode("\n", $parrafos));

        return [
            'estado' => GuiaEstudioExtracto::ESTADO_EXTRAIDO,
            'paginas_total' => null,
            'caracteres_extraidos' => mb_strlen($textoLimpio, 'UTF-8'),
            'texto_extraido' => $textoLimpio,
            'aviso' => $textoLimpio === '' ? 'El documento DOCX no contiene texto legible.' : null,
        ];
    }

    /**
     * @return array{estado: string, paginas_total: ?int, caracteres_extraidos: int, texto_extraido: ?string, aviso: ?string}
     */
    private function extraerPptx(string $rutaAbsoluta): array
    {
        $zip = new ZipArchive;

        if ($zip->open($rutaAbsoluta) !== true) {
            return [
                'estado' => GuiaEstudioExtracto::ESTADO_ERROR,
                'paginas_total' => null,
                'caracteres_extraidos' => 0,
                'texto_extraido' => null,
                'aviso' => 'No fue posible abrir el archivo PPTX.',
            ];
        }

        $slides = [];

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nombre = $zip->getNameIndex($i);

                if (! is_string($nombre)) {
                    continue;
                }

                if (preg_match('/^ppt\/slides\/slide(\d+)\.xml$/i', $nombre, $coincidencias) === 1) {
                    $slides[] = [
                        'numero' => (int) $coincidencias[1],
                        'nombre' => $nombre,
                    ];
                }
            }

            if ($slides === []) {
                return [
                    'estado' => GuiaEstudioExtracto::ESTADO_ERROR,
                    'paginas_total' => null,
                    'caracteres_extraidos' => 0,
                    'texto_extraido' => null,
                    'aviso' => 'La presentación PPTX no contiene diapositivas legibles.',
                ];
            }

            usort($slides, static fn (array $a, array $b): int => strnatcasecmp($a['nombre'], $b['nombre']));

            $bloquesSlides = [];
            $textosReales = [];

            foreach ($slides as $indiceSlide => $slide) {
                $numeroSlide = $indiceSlide + 1;
                $xml = $zip->getFromName($slide['nombre']);

                if (! is_string($xml) || trim($xml) === '') {
                    $bloquesSlides[] = "[[PAGINA:{$numeroSlide}]]";

                    continue;
                }

                $dom = $this->cargarXmlSeguro($xml);

                if ($dom === null) {
                    return [
                        'estado' => GuiaEstudioExtracto::ESTADO_ERROR,
                        'paginas_total' => count($slides),
                        'caracteres_extraidos' => 0,
                        'texto_extraido' => null,
                        'aviso' => 'No se pudo procesar el contenido XML de la presentación PPTX de forma segura.',
                    ];
                }

                $xpath = new DOMXPath($dom);
                $lineasSlide = [];
                $parrafos = $xpath->query('//*[local-name()="p"]');

                if ($parrafos !== false && $parrafos->length > 0) {
                    foreach ($parrafos as $parrafo) {
                        $nodosT = $xpath->query('.//*[local-name()="t"]', $parrafo);

                        if ($nodosT === false) {
                            continue;
                        }

                        $textoLinea = '';

                        foreach ($nodosT as $nodoT) {
                            $textoLinea .= $nodoT->textContent;
                        }

                        $textoLineaLimpio = trim($textoLinea);

                        if ($textoLineaLimpio !== '') {
                            $lineasSlide[] = $textoLineaLimpio;
                        }
                    }
                } else {
                    $nodosT = $xpath->query('//*[local-name()="t"]');

                    if ($nodosT !== false) {
                        foreach ($nodosT as $nodoT) {
                            $txt = trim($nodoT->textContent);

                            if ($txt !== '') {
                                $lineasSlide[] = $txt;
                            }
                        }
                    }
                }

                $imagenesSlide = $this->contarImagenesEnSlidePptx($xpath);
                $textoSlideLimpio = $this->neutralizarMarcadoresPaginaEnTexto(
                    $this->limpiarTextoExtraido(implode("\n", $lineasSlide))
                );
                $marcador = $imagenesSlide > 0
                    ? "[[PAGINA:{$numeroSlide}|IMAGENES:{$imagenesSlide}]]"
                    : "[[PAGINA:{$numeroSlide}]]";

                $bloquesSlides[] = $textoSlideLimpio !== ''
                    ? "{$marcador}\n{$textoSlideLimpio}"
                    : $marcador;

                if ($textoSlideLimpio !== '') {
                    $textosReales[] = $textoSlideLimpio;
                }
            }
        } finally {
            $zip->close();
        }

        $textoSoloReal = implode("\n\n", $textosReales);
        $textoConMarcadores = implode("\n\n", $bloquesSlides);

        return [
            'estado' => GuiaEstudioExtracto::ESTADO_EXTRAIDO,
            'paginas_total' => count($slides),
            'caracteres_extraidos' => mb_strlen($textoSoloReal, 'UTF-8'),
            'texto_extraido' => $textoConMarcadores,
            'aviso' => $textoSoloReal === '' ? 'La presentación PPTX no contiene texto legible.' : null,
        ];
    }

    private function contarImagenesEnSlidePptx(DOMXPath $xpath): int
    {
        $blips = $xpath->query('//*[local-name()="blip"]');

        if ($blips === false || $blips->length === 0) {
            return 0;
        }

        $huellas = [];

        foreach ($blips as $indice => $blip) {
            $clave = 'blip:'.$indice;

            if ($blip instanceof DOMElement && $blip->hasAttributes()) {
                foreach ($blip->attributes as $atributo) {
                    if (in_array($atributo->localName, ['embed', 'link'], true) && trim($atributo->value) !== '') {
                        $clave = $atributo->localName.':'.trim($atributo->value);

                        break;
                    }
                }
            }

            $huellas[$clave] = true;
        }

        return count($huellas);
    }

    private function cargarXmlSeguro(string $xml): ?DOMDocument
    {
        if (preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $xml) === 1) {
            return null;
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $estadoPrevio = libxml_use_internal_errors(true);

        try {
            $cargado = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            if (! $cargado) {
                return null;
            }

            return $dom;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($estadoPrevio);
        }
    }

    private function normalizarYValidarRuta(?string $ruta): ?string
    {
        if (! is_string($ruta)) {
            return null;
        }

        $normalizada = str_replace('\\', '/', trim($ruta));

        if (
            $normalizada === ''
            || str_contains($normalizada, "\0")
            || str_contains($normalizada, '..')
            || str_starts_with($normalizada, '/')
            || preg_match('#^[A-Za-z]:/#', $normalizada) === 1
            || ! str_starts_with($normalizada, self::CARPETA_GUIAS.'/')
        ) {
            return null;
        }

        return $normalizada;
    }

    private function rutaRealDentroDeCarpetaPermitida(string $rutaAbsoluta): bool
    {
        $carpetaBase = Storage::disk('public')->path(self::CARPETA_GUIAS);
        $carpetaReal = realpath($carpetaBase);
        $archivoReal = realpath($rutaAbsoluta);

        if ($carpetaReal === false || $archivoReal === false) {
            return false;
        }

        $prefijo = rtrim($carpetaReal, '\\/').DIRECTORY_SEPARATOR;

        if (DIRECTORY_SEPARATOR === '\\') {
            return str_starts_with(
                mb_strtolower($archivoReal, 'UTF-8'),
                mb_strtolower($prefijo, 'UTF-8')
            );
        }

        return str_starts_with($archivoReal, $prefijo);
    }

    private function resolverExtension(string $ruta, ?string $extensionColumna): string
    {
        $desdeRuta = mb_strtolower(trim((string) pathinfo($ruta, PATHINFO_EXTENSION)), 'UTF-8');

        if ($desdeRuta !== '') {
            return $desdeRuta;
        }

        return mb_strtolower(trim((string) $extensionColumna), 'UTF-8');
    }

    private function limpiarTextoExtraido(string $texto): string
    {
        if (! mb_check_encoding($texto, 'UTF-8')) {
            $convertido = mb_convert_encoding($texto, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');

            if (is_string($convertido)) {
                $texto = $convertido;
            }
        }

        $sinControl = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $texto) ?? $texto;
        $normalizadoSaltos = str_replace(["\r\n", "\r"], "\n", $sinControl);
        $sinEspaciosFinales = preg_replace('/[ \t]+\n/u', "\n", $normalizadoSaltos) ?? $normalizadoSaltos;
        $colapsado = preg_replace("/\n{3,}/u", "\n\n", $sinEspaciosFinales) ?? $sinEspaciosFinales;

        return trim($colapsado);
    }

    private function neutralizarDelimitadores(string $texto): string
    {
        $sinEtiquetaCompleta = preg_replace(
            '#<\s*/?\s*contenido_no_confiable\b[^>]*>#iu',
            '[etiqueta_contenido_neutralizada]',
            $texto
        ) ?? $texto;

        return preg_replace(
            '#<\s*/?\s*contenido_no_confiable#iu',
            '[etiqueta_contenido_neutralizada]',
            $sinEtiquetaCompleta
        ) ?? $sinEtiquetaCompleta;
    }

    private function avisoPdfEscaneado(): string
    {
        return 'El archivo PDF parece ser un documento escaneado sin capa de texto legible (o con texto insuficiente por página). No se aplica OCR automático; solicita o adjunta una versión con texto seleccionable o escribe los temas clave en el chat.';
    }

    private function avisoFormatoNoSoportado(string $extension): string
    {
        $extEtiqueta = $extension !== '' ? ".{$extension}" : 'indicado';

        return "El formato {$extEtiqueta} no está soportado para extracción automática de texto (formatos compatibles: PDF con texto, DOCX, PPTX y TXT). No supongas ni inventes el contenido del archivo.";
    }
}
