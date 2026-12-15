<?php

namespace App\Services\Ia;

use App\Services\Ia\Contratos\GeneradorImagenIaInterface;
use DOMAttr;
use DOMDocument;
use DOMElement;

class VisualizacionPdfIaService implements GeneradorImagenIaInterface
{
    public const TIPO_GRAFICO_BARRAS = 'grafico_barras';

    public const TIPO_GRAFICO_LINEAS = 'grafico_lineas';

    public const TIPO_GRAFICO_TORTA = 'grafico_torta';

    public const TIPO_DIAGRAMA_FLUJO = 'diagrama_flujo';

    public const TIPO_MAPA_CONCEPTUAL = 'mapa_conceptual';

    public const TIPO_TABLA_COMPARATIVA = 'tabla_comparativa';

    public const TIPO_ILUSTRACION_SVG = 'ilustracion_svg';

    public const MAX_VISUALES_TALLER = 4;

    public const MAX_SVG_CARACTERES = 25000;

    private const MAX_SVG_PROFUNDIDAD = 12;

    private const MAX_SVG_NODOS = 400;

    /**
     * @var array<int, string>
     */
    public const TIPOS_SOPORTADOS = [
        self::TIPO_GRAFICO_BARRAS,
        self::TIPO_GRAFICO_LINEAS,
        self::TIPO_GRAFICO_TORTA,
        self::TIPO_DIAGRAMA_FLUJO,
        self::TIPO_MAPA_CONCEPTUAL,
        self::TIPO_TABLA_COMPARATIVA,
        self::TIPO_ILUSTRACION_SVG,
    ];

    /**
     * @var array<int, string>
     */
    private const PALETA = [
        '#2563eb',
        '#059669',
        '#d97706',
        '#7c3aed',
        '#dc2626',
        '#0891b2',
        '#4f46e5',
        '#db2777',
    ];

    /**
     * @var array<string, string>
     */
    private const TAGS_SVG_PERMITIDOS = [
        'svg' => 'svg',
        'g' => 'g',
        'rect' => 'rect',
        'circle' => 'circle',
        'ellipse' => 'ellipse',
        'line' => 'line',
        'polyline' => 'polyline',
        'polygon' => 'polygon',
        'path' => 'path',
        'text' => 'text',
        'tspan' => 'tspan',
        'defs' => 'defs',
        'marker' => 'marker',
        'lineargradient' => 'linearGradient',
        'stop' => 'stop',
    ];

    /**
     * @var array<string, true>
     */
    private const ATRIBUTOS_SVG_PERMITIDOS = [
        'viewbox' => true,
        'width' => true,
        'height' => true,
        'x' => true,
        'y' => true,
        'x1' => true,
        'y1' => true,
        'x2' => true,
        'y2' => true,
        'cx' => true,
        'cy' => true,
        'r' => true,
        'rx' => true,
        'ry' => true,
        'd' => true,
        'points' => true,
        'fill' => true,
        'fill-opacity' => true,
        'fill-rule' => true,
        'stroke' => true,
        'stroke-width' => true,
        'stroke-linecap' => true,
        'stroke-linejoin' => true,
        'stroke-dasharray' => true,
        'stroke-opacity' => true,
        'opacity' => true,
        'transform' => true,
        'font-size' => true,
        'font-weight' => true,
        'font-family' => true,
        'text-anchor' => true,
        'dominant-baseline' => true,
        'dx' => true,
        'dy' => true,
        'id' => true,
        'offset' => true,
        'stop-color' => true,
        'stop-opacity' => true,
        'markerwidth' => true,
        'markerheight' => true,
        'refx' => true,
        'refy' => true,
        'orient' => true,
        'marker-end' => true,
        'marker-start' => true,
        'preserveaspectratio' => true,
        'gradientunits' => true,
        'gradienttransform' => true,
    ];

    /**
     * Valida y normaliza una especificación visual para persistencia o renderizado.
     *
     * @param  array<string, mixed>|null  $spec
     * @return array<string, mixed>|null
     */
    public function normalizarEspecificacion(?array $spec): ?array
    {
        if (! is_array($spec)) {
            return null;
        }

        $tipo = mb_strtolower(trim((string) ($spec['tipo'] ?? '')), 'UTF-8');

        if (! in_array($tipo, self::TIPOS_SOPORTADOS, true)) {
            return null;
        }

        $titulo = $this->limpiarTexto($spec['titulo'] ?? null, 160);

        if ($titulo === null) {
            return null;
        }

        $descripcion = $this->limpiarTexto($spec['descripcion'] ?? null, 300);

        return match ($tipo) {
            self::TIPO_GRAFICO_BARRAS => $this->normalizarGraficoSerie($spec, $tipo, $titulo, $descripcion, 2, 12),
            self::TIPO_GRAFICO_LINEAS => $this->normalizarGraficoSerie($spec, $tipo, $titulo, $descripcion, 2, 15),
            self::TIPO_GRAFICO_TORTA => $this->normalizarGraficoTorta($spec, $titulo, $descripcion),
            self::TIPO_DIAGRAMA_FLUJO => $this->normalizarDiagramaFlujo($spec, $titulo, $descripcion),
            self::TIPO_MAPA_CONCEPTUAL => $this->normalizarMapaConceptual($spec, $titulo, $descripcion),
            self::TIPO_TABLA_COMPARATIVA => $this->normalizarTablaComparativa($spec, $titulo, $descripcion),
            self::TIPO_ILUSTRACION_SVG => $this->normalizarIlustracionSvg($spec, $titulo, $descripcion),
            default => null,
        };
    }

    /**
     * {@inheritDoc}
     */
    public function generar(array $especificacion): ?array
    {
        $normalizada = $this->normalizarEspecificacion($especificacion);

        if ($normalizada === null) {
            return null;
        }

        $renderizado = match ($normalizada['tipo']) {
            self::TIPO_GRAFICO_BARRAS => $this->renderizarGraficoBarras($normalizada),
            self::TIPO_GRAFICO_LINEAS => $this->renderizarGraficoLineas($normalizada),
            self::TIPO_GRAFICO_TORTA => $this->renderizarGraficoTorta($normalizada),
            self::TIPO_DIAGRAMA_FLUJO => $this->renderizarDiagramaFlujo($normalizada),
            self::TIPO_MAPA_CONCEPTUAL => $this->renderizarMapaConceptual($normalizada),
            self::TIPO_TABLA_COMPARATIVA => $this->renderizarTablaComparativa($normalizada),
            self::TIPO_ILUSTRACION_SVG => $this->renderizarIlustracionSvg($normalizada),
            default => null,
        };

        if ($renderizado === null) {
            return null;
        }

        return [
            'mime' => 'image/svg+xml',
            'data_uri' => 'data:image/svg+xml;base64,'.base64_encode($renderizado['svg']),
            'titulo' => (string) $normalizada['titulo'],
            'descripcion' => $normalizada['descripcion'] ?? null,
            'ancho' => (int) $renderizado['ancho'],
            'alto' => (int) $renderizado['alto'],
        ];
    }

    /**
     * Serializa una especificación visual validada en un bloque cercado `visual-ia` para `contenido_documento`.
     *
     * @param  array<string, mixed>  $especificacion
     */
    public function serializarBloqueVisual(array $especificacion): string
    {
        $normalizada = $this->normalizarEspecificacion($especificacion);

        if ($normalizada === null) {
            return '';
        }

        $json = json_encode($normalizada, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (! is_string($json) || $json === '') {
            return '';
        }

        return "```visual-ia\n{$json}\n```";
    }

    /**
     * Separa un texto en segmentos de texto y visuales renderizados desde bloques cercados `visual-ia`.
     * Si un bloque JSON está malformado o es inválido, se omite de forma segura sin lanzar excepciones.
     *
     * @return array<int, array<string, mixed>>
     */
    public function extraerBloquesConVisuales(string $contenido): array
    {
        $normalizado = str_replace(["\r\n", "\r"], "\n", $contenido);

        if (trim($normalizado) === '') {
            return [];
        }

        $lineas = explode("\n", $normalizado);
        $segmentos = [];
        $bufferTexto = [];
        $enBloqueVisual = false;
        $bufferJson = [];

        $vaciarTexto = static function () use (&$segmentos, &$bufferTexto): void {
            if ($bufferTexto !== []) {
                $texto = implode("\n", $bufferTexto);

                if (trim($texto) !== '') {
                    $segmentos[] = [
                        'tipo' => 'texto',
                        'contenido' => $texto,
                    ];
                }

                $bufferTexto = [];
            }
        };

        foreach ($lineas as $lineaRaw) {
            $lineaTrim = trim($lineaRaw);

            if (! $enBloqueVisual) {
                if (preg_match('/^```visual-ia\s*$/i', $lineaTrim) === 1) {
                    $vaciarTexto();
                    $enBloqueVisual = true;
                    $bufferJson = [];

                    continue;
                }

                $bufferTexto[] = $lineaRaw;

                continue;
            }

            if ($lineaTrim === '```') {
                $jsonCrudo = trim(implode("\n", $bufferJson));
                $enBloqueVisual = false;
                $bufferJson = [];

                if ($jsonCrudo === '') {
                    continue;
                }

                $decodificado = json_decode($jsonCrudo, true);

                if (is_array($decodificado)) {
                    $visual = $this->generar($decodificado);

                    if ($visual !== null) {
                        $segmentos[] = array_merge(['tipo' => 'visual_ia'], $visual);
                    }
                }

                continue;
            }

            $bufferJson[] = $lineaRaw;
        }

        $vaciarTexto();

        return $segmentos;
    }

    /**
     * Cuenta los bloques `visual-ia` válidos contenidos dentro de un documento.
     */
    public function contarVisualesEnContenido(string $contenido): int
    {
        $cuenta = 0;

        foreach ($this->extraerBloquesConVisuales($contenido) as $segmento) {
            if (($segmento['tipo'] ?? '') === 'visual_ia') {
                $cuenta++;
            }
        }

        return $cuenta;
    }

    /**
     * Esquema JSON reutilizable para herramientas IA que aceptan una especificación visual.
     *
     * @return array<string, mixed>
     */
    public static function esquemaEspecificacionVisual(): array
    {
        return [
            'type' => 'object',
            'description' => 'Especificación visual vectorial opcional (gráfico, diagrama, mapa conceptual, tabla comparativa o ilustración SVG segura).',
            'properties' => [
                'tipo' => [
                    'type' => 'string',
                    'enum' => self::TIPOS_SOPORTADOS,
                    'description' => 'Tipo de recurso visual a generar.',
                ],
                'titulo' => [
                    'type' => 'string',
                    'maxLength' => 160,
                    'description' => 'Título claro del gráfico o diagrama.',
                ],
                'descripcion' => [
                    'type' => 'string',
                    'maxLength' => 300,
                    'description' => 'Pie de figura o nota breve opcional.',
                ],
                'eje_x' => [
                    'type' => 'string',
                    'maxLength' => 80,
                    'description' => 'Etiqueta opcional del eje X (grafico_barras / grafico_lineas).',
                ],
                'eje_y' => [
                    'type' => 'string',
                    'maxLength' => 80,
                    'description' => 'Etiqueta opcional del eje Y (grafico_barras / grafico_lineas).',
                ],
                'datos' => [
                    'type' => 'array',
                    'description' => 'Puntos de datos {etiqueta, valor} para grafico_barras (2..12), grafico_lineas (2..15) o grafico_torta (2..8 positivos).',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'etiqueta' => ['type' => 'string', 'maxLength' => 60],
                            'valor' => ['type' => 'number'],
                        ],
                        'required' => ['etiqueta', 'valor'],
                    ],
                ],
                'pasos' => [
                    'type' => 'array',
                    'description' => 'Pasos del diagrama_flujo (2..8): {titulo, detalle?, tipo?: inicio|proceso|decision|fin}.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'titulo' => ['type' => 'string', 'maxLength' => 80],
                            'detalle' => ['type' => 'string', 'maxLength' => 120],
                            'tipo' => ['type' => 'string', 'enum' => ['inicio', 'proceso', 'decision', 'fin']],
                        ],
                        'required' => ['titulo'],
                    ],
                ],
                'nodo_central' => [
                    'type' => 'string',
                    'maxLength' => 80,
                    'description' => 'Concepto central para mapa_conceptual.',
                ],
                'ramas' => [
                    'type' => 'array',
                    'description' => 'Ramas del mapa_conceptual (2..6): {etiqueta, hijos?: string[]}.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'etiqueta' => ['type' => 'string', 'maxLength' => 60],
                            'hijos' => [
                                'type' => 'array',
                                'items' => ['type' => 'string', 'maxLength' => 50],
                            ],
                        ],
                        'required' => ['etiqueta'],
                    ],
                ],
                'columnas' => [
                    'type' => 'array',
                    'description' => 'Encabezados para tabla_comparativa (2..6 strings).',
                    'items' => ['type' => 'string', 'maxLength' => 50],
                ],
                'filas' => [
                    'type' => 'array',
                    'description' => 'Filas para tabla_comparativa (1..10 arreglos de textos).',
                    'items' => [
                        'type' => 'array',
                        'items' => ['type' => 'string', 'maxLength' => 90],
                    ],
                ],
                'svg' => [
                    'type' => 'string',
                    'maxLength' => self::MAX_SVG_CARACTERES,
                    'description' => 'Código SVG puro para ilustracion_svg (solo formas geométricas y texto, sin scripts ni referencias externas).',
                ],
            ],
            'required' => ['tipo', 'titulo'],
        ];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>|null
     */
    private function normalizarGraficoSerie(
        array $spec,
        string $tipo,
        string $titulo,
        ?string $descripcion,
        int $minDatos,
        int $maxDatos
    ): ?array {
        $datosRaw = $spec['datos'] ?? null;

        if (! is_array($datosRaw)) {
            return null;
        }

        $datos = [];

        foreach ($datosRaw as $punto) {
            if (! is_array($punto)) {
                return null;
            }

            $etiqueta = $this->limpiarTexto($punto['etiqueta'] ?? null, 60);
            $valorRaw = $punto['valor'] ?? null;

            if ($etiqueta === null || is_bool($valorRaw) || ! is_numeric($valorRaw)) {
                return null;
            }

            $valor = (float) $valorRaw;

            if (! is_finite($valor)) {
                return null;
            }

            $datos[] = [
                'etiqueta' => $etiqueta,
                'valor' => round($valor, 2),
            ];
        }

        $total = count($datos);

        if ($total < $minDatos || $total > $maxDatos) {
            return null;
        }

        $resultado = [
            'tipo' => $tipo,
            'titulo' => $titulo,
            'datos' => $datos,
        ];

        if ($descripcion !== null) {
            $resultado['descripcion'] = $descripcion;
        }

        $ejeX = $this->limpiarTexto($spec['eje_x'] ?? null, 80);
        $ejeY = $this->limpiarTexto($spec['eje_y'] ?? null, 80);

        if ($ejeX !== null) {
            $resultado['eje_x'] = $ejeX;
        }

        if ($ejeY !== null) {
            $resultado['eje_y'] = $ejeY;
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>|null
     */
    private function normalizarGraficoTorta(array $spec, string $titulo, ?string $descripcion): ?array
    {
        $datosRaw = $spec['datos'] ?? null;

        if (! is_array($datosRaw)) {
            return null;
        }

        $datos = [];
        $suma = 0.0;

        foreach ($datosRaw as $punto) {
            if (! is_array($punto)) {
                return null;
            }

            $etiqueta = $this->limpiarTexto($punto['etiqueta'] ?? null, 60);
            $valorRaw = $punto['valor'] ?? null;

            if ($etiqueta === null || is_bool($valorRaw) || ! is_numeric($valorRaw)) {
                return null;
            }

            $valor = (float) $valorRaw;

            if (! is_finite($valor) || $valor <= 0) {
                return null;
            }

            $datos[] = [
                'etiqueta' => $etiqueta,
                'valor' => round($valor, 2),
            ];
            $suma += $valor;
        }

        $total = count($datos);

        if ($total < 2 || $total > 8 || $suma <= 0) {
            return null;
        }

        $resultado = [
            'tipo' => self::TIPO_GRAFICO_TORTA,
            'titulo' => $titulo,
            'datos' => $datos,
        ];

        if ($descripcion !== null) {
            $resultado['descripcion'] = $descripcion;
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>|null
     */
    private function normalizarDiagramaFlujo(array $spec, string $titulo, ?string $descripcion): ?array
    {
        $pasosRaw = $spec['pasos'] ?? null;

        if (! is_array($pasosRaw)) {
            return null;
        }

        $pasos = [];

        foreach ($pasosRaw as $paso) {
            if (! is_array($paso)) {
                return null;
            }

            $tituloPaso = $this->limpiarTexto($paso['titulo'] ?? null, 80);

            if ($tituloPaso === null) {
                return null;
            }

            $detallePaso = $this->limpiarTexto($paso['detalle'] ?? null, 120);
            $tipoPaso = mb_strtolower(trim((string) ($paso['tipo'] ?? 'proceso')), 'UTF-8');

            if (! in_array($tipoPaso, ['inicio', 'proceso', 'decision', 'fin'], true)) {
                $tipoPaso = 'proceso';
            }

            $item = [
                'titulo' => $tituloPaso,
                'tipo' => $tipoPaso,
            ];

            if ($detallePaso !== null) {
                $item['detalle'] = $detallePaso;
            }

            $pasos[] = $item;
        }

        $total = count($pasos);

        if ($total < 2 || $total > 8) {
            return null;
        }

        $resultado = [
            'tipo' => self::TIPO_DIAGRAMA_FLUJO,
            'titulo' => $titulo,
            'pasos' => $pasos,
        ];

        if ($descripcion !== null) {
            $resultado['descripcion'] = $descripcion;
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>|null
     */
    private function normalizarMapaConceptual(array $spec, string $titulo, ?string $descripcion): ?array
    {
        $nodoCentral = $this->limpiarTexto($spec['nodo_central'] ?? null, 80);
        $ramasRaw = $spec['ramas'] ?? null;

        if ($nodoCentral === null || ! is_array($ramasRaw)) {
            return null;
        }

        $ramas = [];

        foreach ($ramasRaw as $rama) {
            if (! is_array($rama)) {
                return null;
            }

            $etiqueta = $this->limpiarTexto($rama['etiqueta'] ?? null, 60);

            if ($etiqueta === null) {
                return null;
            }

            $hijos = [];
            if (isset($rama['hijos']) && is_array($rama['hijos'])) {
                foreach (array_slice($rama['hijos'], 0, 4) as $hijoRaw) {
                    $hijo = $this->limpiarTexto($hijoRaw, 50);

                    if ($hijo !== null) {
                        $hijos[] = $hijo;
                    }
                }
            }

            $item = ['etiqueta' => $etiqueta];

            if ($hijos !== []) {
                $item['hijos'] = $hijos;
            }

            $ramas[] = $item;
        }

        $total = count($ramas);

        if ($total < 2 || $total > 6) {
            return null;
        }

        $resultado = [
            'tipo' => self::TIPO_MAPA_CONCEPTUAL,
            'titulo' => $titulo,
            'nodo_central' => $nodoCentral,
            'ramas' => $ramas,
        ];

        if ($descripcion !== null) {
            $resultado['descripcion'] = $descripcion;
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>|null
     */
    private function normalizarTablaComparativa(array $spec, string $titulo, ?string $descripcion): ?array
    {
        $columnasRaw = $spec['columnas'] ?? null;
        $filasRaw = $spec['filas'] ?? null;

        if (! is_array($columnasRaw) || ! is_array($filasRaw)) {
            return null;
        }

        $columnas = [];

        foreach ($columnasRaw as $colRaw) {
            $col = $this->limpiarTexto($colRaw, 50);

            if ($col === null) {
                return null;
            }

            $columnas[] = $col;
        }

        $numCols = count($columnas);

        if ($numCols < 2 || $numCols > 6) {
            return null;
        }

        $filas = [];

        foreach ($filasRaw as $filaRaw) {
            if (! is_array($filaRaw)) {
                return null;
            }

            $celdas = [];

            for ($i = 0; $i < $numCols; $i++) {
                $valor = $filaRaw[$i] ?? '';
                $texto = is_scalar($valor) ? trim((string) $valor) : '';
                $celdas[] = mb_substr($texto, 0, 90, 'UTF-8');
            }

            $filas[] = $celdas;
        }

        $numFilas = count($filas);

        if ($numFilas < 1 || $numFilas > 10) {
            return null;
        }

        $resultado = [
            'tipo' => self::TIPO_TABLA_COMPARATIVA,
            'titulo' => $titulo,
            'columnas' => $columnas,
            'filas' => $filas,
        ];

        if ($descripcion !== null) {
            $resultado['descripcion'] = $descripcion;
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>|null
     */
    private function normalizarIlustracionSvg(array $spec, string $titulo, ?string $descripcion): ?array
    {
        $svgRaw = $spec['svg'] ?? null;

        if (! is_string($svgRaw) || trim($svgRaw) === '') {
            return null;
        }

        $sanitizado = $this->sanitizarSvg($svgRaw);

        if ($sanitizado === null) {
            return null;
        }

        $resultado = [
            'tipo' => self::TIPO_ILUSTRACION_SVG,
            'titulo' => $titulo,
            'svg' => $sanitizado['svg'],
        ];

        if ($descripcion !== null) {
            $resultado['descripcion'] = $descripcion;
        }

        return $resultado;
    }

    /**
     * Sanitiza un SVG arbitrario con lista blanca estricta de elementos y atributos.
     *
     * @return array{svg: string, ancho: int, alto: int}|null
     */
    private function sanitizarSvg(string $svgCrudo): ?array
    {
        $crudo = trim($svgCrudo);

        if ($crudo === '' || mb_strlen($crudo, 'UTF-8') > self::MAX_SVG_CARACTERES) {
            return null;
        }

        if (preg_match('/<!\s*(?:DOCTYPE|ENTITY)|<\?\s*(?:xml-stylesheet|php)/i', $crudo) === 1) {
            return null;
        }

        $prevUseErrors = libxml_use_internal_errors(true);

        try {
            $doc = new DOMDocument('1.0', 'UTF-8');
            $cargado = $doc->loadXML($crudo, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            if (! $cargado || ! $doc->documentElement instanceof DOMElement) {
                return null;
            }

            $raizOriginal = $doc->documentElement;

            if (strtolower($raizOriginal->localName) !== 'svg') {
                return null;
            }

            [$ancho, $alto, $viewBox] = $this->resolverDimensionesSvg($raizOriginal);

            $limpio = new DOMDocument('1.0', 'UTF-8');
            $raizLimpia = $limpio->createElementNS('http://www.w3.org/2000/svg', 'svg');
            $raizLimpia->setAttribute('xmlns', 'http://www.w3.org/2000/svg');
            $raizLimpia->setAttribute('viewBox', $viewBox);
            $raizLimpia->setAttribute('width', (string) $ancho);
            $raizLimpia->setAttribute('height', (string) $alto);

            $limpio->appendChild($raizLimpia);

            $nodosGraficos = 0;
            $nodosTotales = 0;
            $this->copiarHijosSeguros($raizOriginal, $raizLimpia, $limpio, $nodosGraficos, $nodosTotales, 0);

            if ($nodosGraficos === 0) {
                return null;
            }

            $salida = $limpio->saveXML($raizLimpia);

            if (! is_string($salida) || trim($salida) === '') {
                return null;
            }

            return [
                'svg' => $salida,
                'ancho' => $ancho,
                'alto' => $alto,
            ];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }
    }

    private function copiarHijosSeguros(
        DOMElement $origen,
        DOMElement $destino,
        DOMDocument $docDestino,
        int &$nodosGraficos,
        int &$nodosTotales,
        int $profundidad
    ): void {
        if ($profundidad >= self::MAX_SVG_PROFUNDIDAD || $nodosTotales >= self::MAX_SVG_NODOS) {
            return;
        }

        foreach ($origen->childNodes as $hijo) {
            if ($nodosTotales >= self::MAX_SVG_NODOS) {
                break;
            }

            if ($hijo->nodeType === XML_TEXT_NODE || $hijo->nodeType === XML_CDATA_SECTION_NODE) {
                $padreTag = strtolower($destino->localName);

                if (in_array($padreTag, ['text', 'tspan'], true)) {
                    $texto = (string) $hijo->nodeValue;

                    if ($texto !== '') {
                        $destino->appendChild($docDestino->createTextNode($texto));
                    }
                }

                continue;
            }

            if (! $hijo instanceof DOMElement) {
                continue;
            }

            $tagLower = strtolower($hijo->localName);

            if (! isset(self::TAGS_SVG_PERMITIDOS[$tagLower]) || $tagLower === 'svg') {
                continue;
            }

            $nodosTotales++;
            $tagCanonico = self::TAGS_SVG_PERMITIDOS[$tagLower];
            $nuevo = $docDestino->createElement($tagCanonico);

            if ($hijo->hasAttributes()) {
                foreach ($hijo->attributes as $attr) {
                    if (! $attr instanceof DOMAttr) {
                        continue;
                    }

                    if ($attr->prefix !== '') {
                        continue;
                    }

                    $nombreAttr = strtolower($attr->name);

                    if (
                        str_starts_with($nombreAttr, 'on')
                        || str_contains($nombreAttr, 'href')
                        || $nombreAttr === 'style'
                        || ! isset(self::ATRIBUTOS_SVG_PERMITIDOS[$nombreAttr])
                    ) {
                        continue;
                    }

                    $valor = trim((string) $attr->value);

                    if (! $this->esValorAtributoSvgSeguro($valor)) {
                        continue;
                    }

                    $nuevo->setAttribute($attr->localName, $valor);
                }
            }

            if (in_array($tagLower, ['rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'path', 'text'], true)) {
                $nodosGraficos++;
            }

            $this->copiarHijosSeguros($hijo, $nuevo, $docDestino, $nodosGraficos, $nodosTotales, $profundidad + 1);
            $destino->appendChild($nuevo);
        }
    }

    private function esValorAtributoSvgSeguro(string $valor): bool
    {
        if ($valor === '' || mb_strlen($valor, 'UTF-8') > 4000) {
            return false;
        }

        $lower = strtolower(preg_replace('/\s+/', '', $valor) ?? $valor);

        foreach (['javascript:', 'vbscript:', 'data:', 'http://', 'https://', 'expression(', '//'] as $peligroso) {
            if (str_contains($lower, $peligroso)) {
                return false;
            }
        }

        if (preg_match_all('/url\s*\(([^)]*)\)/i', $valor, $matches) > 0) {
            foreach ($matches[1] as $destinoUrl) {
                $limpio = trim($destinoUrl, " \t\n\r\"'");

                if (! preg_match('/^#[A-Za-z0-9_-]+$/', $limpio)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @return array{0: int, 1: int, 2: string}
     */
    private function resolverDimensionesSvg(DOMElement $raiz): array
    {
        $viewBoxRaw = trim((string) $raiz->getAttribute('viewBox'));
        $vbAncho = 640.0;
        $vbAlto = 360.0;
        $viewBox = '0 0 640 360';

        if (preg_match('/^\s*(-?\d+(?:\.\d+)?)\s+(-?\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?)\s*$/', $viewBoxRaw, $m) === 1) {
            $minX = max(-500.0, min(500.0, (float) $m[1]));
            $minY = max(-500.0, min(500.0, (float) $m[2]));
            $w = max(80.0, min(1200.0, (float) $m[3]));
            $h = max(80.0, min(900.0, (float) $m[4]));
            $vbAncho = $w;
            $vbAlto = $h;
            $viewBox = sprintf('%s %s %s %s', $this->fmtNum($minX), $this->fmtNum($minY), $this->fmtNum($w), $this->fmtNum($h));
        }

        $wAttr = $this->parsearMedidaSvg($raiz->getAttribute('width'));
        $hAttr = $this->parsearMedidaSvg($raiz->getAttribute('height'));

        $ancho = (int) round(max(120.0, min(720.0, $wAttr ?? $vbAncho)));
        $alto = (int) round(max(100.0, min(540.0, $hAttr ?? $vbAlto)));

        return [$ancho, $alto, $viewBox];
    }

    private function parsearMedidaSvg(?string $valor): ?float
    {
        if (! is_string($valor) || trim($valor) === '') {
            return null;
        }

        if (preg_match('/^\s*(\d+(?:\.\d+)?)\s*(?:px)?\s*$/i', $valor, $m) === 1) {
            return (float) $m[1];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array{svg: string, ancho: int, alto: int}
     */
    private function renderizarGraficoBarras(array $spec): array
    {
        $ancho = 680;
        $alto = 340;
        $padLeft = 66;
        $padRight = 24;
        $padTop = 52;
        $padBottom = 68;
        $areaW = $ancho - $padLeft - $padRight;
        $areaH = $alto - $padTop - $padBottom;

        $datos = $spec['datos'];
        $valores = array_column($datos, 'valor');
        $minVal = min(0.0, (float) min($valores));
        $maxVal = max(0.0, (float) max($valores));

        if ($maxVal === $minVal) {
            $maxVal = $minVal + 10.0;
        }

        $rango = $maxVal - $minVal;
        $yCero = $padTop + ($maxVal / $rango) * $areaH;

        $out = [];
        $out[] = $this->abrirSvg($ancho, $alto);
        $out[] = $this->fondoTarjeta($ancho, $alto, (string) $spec['titulo']);

        // Líneas de cuadrícula horizontal
        $pasos = 4;
        for ($i = 0; $i <= $pasos; $i++) {
            $frac = $i / $pasos;
            $y = $padTop + $frac * $areaH;
            $valTick = $maxVal - $frac * $rango;
            $out[] = sprintf(
                '<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" stroke="#e2e8f0" stroke-width="1"/>',
                $padLeft,
                $y,
                $ancho - $padRight,
                $y
            );
            $out[] = sprintf(
                '<text x="%d" y="%.1f" text-anchor="end" font-size="10" fill="#64748b">%s</text>',
                $padLeft - 8,
                $y + 3.5,
                $this->esc($this->fmtNum($valTick))
            );
        }

        // Ejes
        $out[] = sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#94a3b8" stroke-width="1.2"/>',
            $padLeft,
            $padTop,
            $padLeft,
            $padTop + $areaH
        );
        $out[] = sprintf(
            '<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" stroke="#64748b" stroke-width="1.2"/>',
            $padLeft,
            $yCero,
            $ancho - $padRight,
            $yCero
        );

        $n = count($datos);
        $slot = $areaW / $n;
        $barW = min(56.0, max(18.0, $slot * 0.62));

        foreach ($datos as $idx => $punto) {
            $val = (float) $punto['valor'];
            $cx = $padLeft + $slot * $idx + $slot / 2;
            $x = $cx - $barW / 2;
            $yVal = $padTop + (($maxVal - $val) / $rango) * $areaH;
            $yTop = min($yVal, $yCero);
            $h = max(2.0, abs($yCero - $yVal));
            $color = self::PALETA[$idx % count(self::PALETA)];

            $out[] = sprintf(
                '<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="4" fill="%s"/>',
                $x,
                $yTop,
                $barW,
                $h,
                $color
            );
            $out[] = sprintf(
                '<text x="%.1f" y="%.1f" text-anchor="middle" font-size="10" font-weight="bold" fill="#1e293b">%s</text>',
                $cx,
                $val >= 0 ? ($yTop - 5) : ($yTop + $h + 12),
                $this->esc($this->fmtNum($val))
            );

            $etiquetaCorta = $this->truncar((string) $punto['etiqueta'], $n > 7 ? 10 : 16);
            $out[] = sprintf(
                '<text x="%.1f" y="%d" text-anchor="middle" font-size="10" fill="#334155">%s</text>',
                $cx,
                $padTop + $areaH + 18,
                $this->esc($etiquetaCorta)
            );
        }

        if (! empty($spec['eje_x'])) {
            $out[] = sprintf(
                '<text x="%.1f" y="%d" text-anchor="middle" font-size="10.5" font-weight="bold" fill="#475569">%s</text>',
                $padLeft + $areaW / 2,
                $alto - 14,
                $this->esc((string) $spec['eje_x'])
            );
        }

        if (! empty($spec['eje_y'])) {
            $out[] = sprintf(
                '<text x="16" y="%.1f" text-anchor="middle" font-size="10.5" font-weight="bold" fill="#475569" transform="rotate(-90 16 %.1f)">%s</text>',
                $padTop + $areaH / 2,
                $padTop + $areaH / 2,
                $this->esc((string) $spec['eje_y'])
            );
        }

        $out[] = '</svg>';

        return ['svg' => implode('', $out), 'ancho' => $ancho, 'alto' => $alto];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array{svg: string, ancho: int, alto: int}
     */
    private function renderizarGraficoLineas(array $spec): array
    {
        $ancho = 680;
        $alto = 340;
        $padLeft = 66;
        $padRight = 28;
        $padTop = 52;
        $padBottom = 68;
        $areaW = $ancho - $padLeft - $padRight;
        $areaH = $alto - $padTop - $padBottom;

        $datos = $spec['datos'];
        $valores = array_column($datos, 'valor');
        $minVal = (float) min($valores);
        $maxVal = (float) max($valores);

        if ($maxVal === $minVal) {
            $minVal -= 5.0;
            $maxVal += 5.0;
        } else {
            $margen = ($maxVal - $minVal) * 0.1;
            $minVal = min(0.0, $minVal - $margen);
            $maxVal += $margen;
        }

        $rango = $maxVal - $minVal;

        $out = [];
        $out[] = $this->abrirSvg($ancho, $alto);
        $out[] = $this->fondoTarjeta($ancho, $alto, (string) $spec['titulo']);

        for ($i = 0; $i <= 4; $i++) {
            $frac = $i / 4;
            $y = $padTop + $frac * $areaH;
            $valTick = $maxVal - $frac * $rango;
            $out[] = sprintf(
                '<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" stroke="#e2e8f0" stroke-width="1"/>',
                $padLeft,
                $y,
                $ancho - $padRight,
                $y
            );
            $out[] = sprintf(
                '<text x="%d" y="%.1f" text-anchor="end" font-size="10" fill="#64748b">%s</text>',
                $padLeft - 8,
                $y + 3.5,
                $this->esc($this->fmtNum($valTick))
            );
        }

        $out[] = sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#94a3b8" stroke-width="1.2"/>',
            $padLeft,
            $padTop,
            $padLeft,
            $padTop + $areaH
        );
        $out[] = sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#94a3b8" stroke-width="1.2"/>',
            $padLeft,
            $padTop + $areaH,
            $ancho - $padRight,
            $padTop + $areaH
        );

        $n = count($datos);
        $stepX = $n > 1 ? $areaW / ($n - 1) : 0.0;
        $puntos = [];

        foreach ($datos as $idx => $punto) {
            $x = $padLeft + $idx * $stepX;
            $val = (float) $punto['valor'];
            $y = $padTop + (($maxVal - $val) / $rango) * $areaH;
            $puntos[] = ['x' => $x, 'y' => $y, 'valor' => $val, 'etiqueta' => (string) $punto['etiqueta']];
        }

        $polyPoints = implode(' ', array_map(
            static fn (array $p): string => sprintf('%.1f,%.1f', $p['x'], $p['y']),
            $puntos
        ));

        $out[] = sprintf(
            '<polyline fill="none" stroke="#2563eb" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round" points="%s"/>',
            $polyPoints
        );

        foreach ($puntos as $p) {
            $out[] = sprintf(
                '<circle cx="%.1f" cy="%.1f" r="4.5" fill="#ffffff" stroke="#2563eb" stroke-width="2.5"/>',
                $p['x'],
                $p['y']
            );
            $out[] = sprintf(
                '<text x="%.1f" y="%.1f" text-anchor="middle" font-size="9.5" font-weight="bold" fill="#1e293b">%s</text>',
                $p['x'],
                $p['y'] - 9,
                $this->esc($this->fmtNum($p['valor']))
            );
            $out[] = sprintf(
                '<text x="%.1f" y="%d" text-anchor="middle" font-size="9.5" fill="#334155">%s</text>',
                $p['x'],
                $padTop + $areaH + 18,
                $this->esc($this->truncar($p['etiqueta'], $n > 8 ? 8 : 14))
            );
        }

        if (! empty($spec['eje_x'])) {
            $out[] = sprintf(
                '<text x="%.1f" y="%d" text-anchor="middle" font-size="10.5" font-weight="bold" fill="#475569">%s</text>',
                $padLeft + $areaW / 2,
                $alto - 14,
                $this->esc((string) $spec['eje_x'])
            );
        }

        if (! empty($spec['eje_y'])) {
            $out[] = sprintf(
                '<text x="16" y="%.1f" text-anchor="middle" font-size="10.5" font-weight="bold" fill="#475569" transform="rotate(-90 16 %.1f)">%s</text>',
                $padTop + $areaH / 2,
                $padTop + $areaH / 2,
                $this->esc((string) $spec['eje_y'])
            );
        }

        $out[] = '</svg>';

        return ['svg' => implode('', $out), 'ancho' => $ancho, 'alto' => $alto];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array{svg: string, ancho: int, alto: int}
     */
    private function renderizarGraficoTorta(array $spec): array
    {
        $ancho = 680;
        $alto = 320;
        $cx = 195.0;
        $cy = 180.0;
        $r = 104.0;

        $datos = $spec['datos'];
        $total = array_sum(array_column($datos, 'valor'));

        $out = [];
        $out[] = $this->abrirSvg($ancho, $alto);
        $out[] = $this->fondoTarjeta($ancho, $alto, (string) $spec['titulo']);

        $angulo = -M_PI / 2;

        foreach ($datos as $idx => $punto) {
            $valor = (float) $punto['valor'];
            $porcion = $valor / $total;
            $delta = $porcion * 2 * M_PI;
            $anguloFin = $angulo + $delta;
            $color = self::PALETA[$idx % count(self::PALETA)];

            if ($porcion >= 0.999) {
                $out[] = sprintf('<circle cx="%.1f" cy="%.1f" r="%.1f" fill="%s"/>', $cx, $cy, $r, $color);
            } else {
                $x1 = $cx + $r * cos($angulo);
                $y1 = $cy + $r * sin($angulo);
                $x2 = $cx + $r * cos($anguloFin);
                $y2 = $cy + $r * sin($anguloFin);
                $largeArc = $delta > M_PI ? 1 : 0;

                $out[] = sprintf(
                    '<path d="M %.2f %.2f L %.2f %.2f A %.2f %.2f 0 %d 1 %.2f %.2f Z" fill="%s" stroke="#ffffff" stroke-width="2"/>',
                    $cx,
                    $cy,
                    $x1,
                    $y1,
                    $r,
                    $r,
                    $largeArc,
                    $x2,
                    $y2,
                    $color
                );
            }

            if ($porcion >= 0.08) {
                $mid = $angulo + $delta / 2;
                $lx = $cx + ($r * 0.64) * cos($mid);
                $ly = $cy + ($r * 0.64) * sin($mid) + 4;
                $out[] = sprintf(
                    '<text x="%.1f" y="%.1f" text-anchor="middle" font-size="10.5" font-weight="bold" fill="#ffffff">%s%%</text>',
                    $lx,
                    $ly,
                    $this->fmtNum(round($porcion * 100, 1))
                );
            }

            // Leyenda a la derecha
            $lyItem = 76 + $idx * 28;
            $pctTexto = $this->fmtNum(round($porcion * 100, 1)).'%';
            $etiqueta = $this->truncar((string) $punto['etiqueta'], 26);

            $out[] = sprintf(
                '<rect x="348" y="%d" width="14" height="14" rx="3" fill="%s"/>',
                $lyItem,
                $color
            );
            $out[] = sprintf(
                '<text x="370" y="%d" font-size="11" fill="#1e293b">%s (%s · %s)</text>',
                $lyItem + 11,
                $this->esc($etiqueta),
                $this->esc($this->fmtNum($valor)),
                $this->esc($pctTexto)
            );

            $angulo = $anguloFin;
        }

        $out[] = '</svg>';

        return ['svg' => implode('', $out), 'ancho' => $ancho, 'alto' => $alto];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array{svg: string, ancho: int, alto: int}
     */
    private function renderizarDiagramaFlujo(array $spec): array
    {
        $pasos = $spec['pasos'];
        $n = count($pasos);
        $ancho = 680;
        $boxW = 420;
        $boxH = 48;
        $gap = 24;
        $inicioY = 60;
        $alto = $inicioY + $n * $boxH + max(0, $n - 1) * $gap + 28;
        $cx = $ancho / 2;

        $out = [];
        $out[] = $this->abrirSvg($ancho, $alto);
        $out[] = '<defs><marker id="flecha-flujo" markerWidth="8" markerHeight="8" refX="7" refY="4" orient="auto"><polygon points="0 0, 8 4, 0 8" fill="#475569"/></marker></defs>';
        $out[] = $this->fondoTarjeta($ancho, $alto, (string) $spec['titulo']);

        foreach ($pasos as $idx => $paso) {
            $y = $inicioY + $idx * ($boxH + $gap);
            $x = $cx - $boxW / 2;
            $tipo = (string) ($paso['tipo'] ?? 'proceso');

            [$fill, $stroke, $textFill, $rx] = match ($tipo) {
                'inicio' => ['#ecfdf5', '#059669', '#065f46', 24],
                'fin' => ['#fef2f2', '#dc2626', '#991b1b', 24],
                'decision' => ['#fffbeb', '#d97706', '#92400e', 6],
                default => ['#eff6ff', '#2563eb', '#1e3a8a', 10],
            };

            if ($tipo === 'decision') {
                $midY = $y + $boxH / 2;
                $out[] = sprintf(
                    '<polygon points="%.1f,%.1f %.1f,%.1f %.1f,%.1f %.1f,%.1f" fill="%s" stroke="%s" stroke-width="1.8"/>',
                    $cx,
                    $y - 4,
                    $x + $boxW + 10,
                    $midY,
                    $cx,
                    $y + $boxH + 4,
                    $x - 10,
                    $midY,
                    $fill,
                    $stroke
                );
            } else {
                $out[] = sprintf(
                    '<rect x="%.1f" y="%.1f" width="%d" height="%d" rx="%d" fill="%s" stroke="%s" stroke-width="1.8"/>',
                    $x,
                    $y,
                    $boxW,
                    $boxH,
                    $rx,
                    $fill,
                    $stroke
                );
            }

            $tituloPaso = $this->truncar((string) $paso['titulo'], 52);
            $detallePaso = isset($paso['detalle']) ? $this->truncar((string) $paso['detalle'], 64) : null;

            if ($detallePaso !== null) {
                $out[] = sprintf(
                    '<text x="%.1f" y="%.1f" text-anchor="middle" font-size="11.5" font-weight="bold" fill="%s">%s</text>',
                    $cx,
                    $y + 20,
                    $textFill,
                    $this->esc($tituloPaso)
                );
                $out[] = sprintf(
                    '<text x="%.1f" y="%.1f" text-anchor="middle" font-size="9.5" fill="#475569">%s</text>',
                    $cx,
                    $y + 36,
                    $this->esc($detallePaso)
                );
            } else {
                $out[] = sprintf(
                    '<text x="%.1f" y="%.1f" text-anchor="middle" font-size="11.5" font-weight="bold" fill="%s">%s</text>',
                    $cx,
                    $y + 28,
                    $textFill,
                    $this->esc($tituloPaso)
                );
            }

            if ($idx < $n - 1) {
                $yLineaInicio = $y + $boxH + ($tipo === 'decision' ? 4 : 0);
                $yLineaFin = $y + $boxH + $gap - 2;
                $out[] = sprintf(
                    '<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="#475569" stroke-width="1.8" marker-end="url(#flecha-flujo)"/>',
                    $cx,
                    $yLineaInicio,
                    $cx,
                    $yLineaFin
                );
            }
        }

        $out[] = '</svg>';

        return ['svg' => implode('', $out), 'ancho' => $ancho, 'alto' => $alto];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array{svg: string, ancho: int, alto: int}
     */
    private function renderizarMapaConceptual(array $spec): array
    {
        $ramas = $spec['ramas'];
        $n = count($ramas);
        $ancho = 680;
        $alto = 370;
        $cx = $ancho / 2;
        $cyCentral = 92;

        $out = [];
        $out[] = $this->abrirSvg($ancho, $alto);
        $out[] = $this->fondoTarjeta($ancho, $alto, (string) $spec['titulo']);

        $slot = ($ancho - 40) / $n;
        $yRama = 186;
        $ramaW = min(145.0, max(92.0, $slot - 12));
        $ramaH = 38;

        foreach ($ramas as $idx => $rama) {
            $rx = 20 + $slot * $idx + $slot / 2;
            $color = self::PALETA[$idx % count(self::PALETA)];

            // Línea desde nodo central hacia rama
            $out[] = sprintf(
                '<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="%s" stroke-width="2"/>',
                $cx,
                $cyCentral + 22,
                $rx,
                $yRama,
                $color
            );

            $out[] = sprintf(
                '<rect x="%.1f" y="%d" width="%.1f" height="%d" rx="8" fill="#ffffff" stroke="%s" stroke-width="2"/>',
                $rx - $ramaW / 2,
                $yRama,
                $ramaW,
                $ramaH,
                $color
            );
            $out[] = sprintf(
                '<text x="%.1f" y="%d" text-anchor="middle" font-size="10" font-weight="bold" fill="#1e293b">%s</text>',
                $rx,
                $yRama + 23,
                $this->esc($this->truncar((string) $rama['etiqueta'], $n >= 5 ? 14 : 20))
            );

            $hijos = is_array($rama['hijos'] ?? null) ? $rama['hijos'] : [];
            foreach ($hijos as $hIdx => $hijoTexto) {
                $hy = $yRama + $ramaH + 16 + $hIdx * 28;

                if ($hy + 22 > $alto - 10) {
                    break;
                }

                $out[] = sprintf(
                    '<line x1="%.1f" y1="%d" x2="%.1f" y2="%d" stroke="#cbd5e1" stroke-width="1.3"/>',
                    $rx,
                    $hIdx === 0 ? ($yRama + $ramaH) : ($hy - 6),
                    $rx,
                    $hy
                );
                $out[] = sprintf(
                    '<rect x="%.1f" y="%d" width="%.1f" height="22" rx="6" fill="#f8fafc" stroke="#cbd5e1" stroke-width="1"/>',
                    $rx - ($ramaW - 8) / 2,
                    $hy,
                    $ramaW - 8
                );
                $out[] = sprintf(
                    '<text x="%.1f" y="%d" text-anchor="middle" font-size="9" fill="#334155">%s</text>',
                    $rx,
                    $hy + 14,
                    $this->esc($this->truncar((string) $hijoTexto, $n >= 5 ? 14 : 19))
                );
            }
        }

        // Nodo central encima de las líneas
        $out[] = sprintf(
            '<rect x="%.1f" y="%d" width="240" height="44" rx="22" fill="#1d4ed8" stroke="#1e3a8a" stroke-width="2"/>',
            $cx - 120,
            $cyCentral - 22
        );
        $out[] = sprintf(
            '<text x="%.1f" y="%d" text-anchor="middle" font-size="12" font-weight="bold" fill="#ffffff">%s</text>',
            $cx,
            $cyCentral + 4,
            $this->esc($this->truncar((string) $spec['nodo_central'], 32))
        );

        $out[] = '</svg>';

        return ['svg' => implode('', $out), 'ancho' => $ancho, 'alto' => $alto];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array{svg: string, ancho: int, alto: int}
     */
    private function renderizarTablaComparativa(array $spec): array
    {
        $columnas = $spec['columnas'];
        $filas = $spec['filas'];
        $numCols = count($columnas);
        $numFilas = count($filas);

        $ancho = 680;
        $padX = 20;
        $tablaW = $ancho - 2 * $padX;
        $colW = $tablaW / $numCols;
        $headerH = 34;
        $rowH = 30;
        $inicioY = 54;
        $alto = $inicioY + $headerH + $numFilas * $rowH + 22;

        $out = [];
        $out[] = $this->abrirSvg($ancho, $alto);
        $out[] = $this->fondoTarjeta($ancho, $alto, (string) $spec['titulo']);

        // Encabezado
        $out[] = sprintf(
            '<rect x="%d" y="%d" width="%d" height="%d" rx="6" fill="#1e3a8a"/>',
            $padX,
            $inicioY,
            $tablaW,
            $headerH
        );

        $maxChars = max(10, (int) floor(($colW - 14) / 6.2));

        foreach ($columnas as $cIdx => $colTitulo) {
            $cx = $padX + $cIdx * $colW + 8;
            $out[] = sprintf(
                '<text x="%.1f" y="%d" font-size="10.5" font-weight="bold" fill="#ffffff">%s</text>',
                $cx,
                $inicioY + 21,
                $this->esc($this->truncar((string) $colTitulo, $maxChars))
            );
        }

        // Filas
        foreach ($filas as $fIdx => $fila) {
            $y = $inicioY + $headerH + $fIdx * $rowH;
            $bg = $fIdx % 2 === 0 ? '#ffffff' : '#f8fafc';
            $out[] = sprintf(
                '<rect x="%d" y="%d" width="%d" height="%d" fill="%s" stroke="#e2e8f0" stroke-width="1"/>',
                $padX,
                $y,
                $tablaW,
                $rowH,
                $bg
            );

            foreach ($fila as $cIdx => $celda) {
                $cx = $padX + $cIdx * $colW + 8;

                if ($cIdx > 0) {
                    $lx = $padX + $cIdx * $colW;
                    $out[] = sprintf(
                        '<line x1="%.1f" y1="%d" x2="%.1f" y2="%d" stroke="#e2e8f0" stroke-width="1"/>',
                        $lx,
                        $y,
                        $lx,
                        $y + $rowH
                    );
                }

                $out[] = sprintf(
                    '<text x="%.1f" y="%d" font-size="9.5" %s fill="#1e293b">%s</text>',
                    $cx,
                    $y + 19,
                    $cIdx === 0 ? 'font-weight="bold"' : '',
                    $this->esc($this->truncar((string) $celda, $maxChars + 2))
                );
            }
        }

        $out[] = '</svg>';

        return ['svg' => implode('', $out), 'ancho' => $ancho, 'alto' => $alto];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array{svg: string, ancho: int, alto: int}|null
     */
    private function renderizarIlustracionSvg(array $spec): ?array
    {
        $sanitizado = $this->sanitizarSvg((string) ($spec['svg'] ?? ''));

        return $sanitizado;
    }

    private function abrirSvg(int $ancho, int $alto): string
    {
        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" font-family="DejaVu Sans, sans-serif">',
            $ancho,
            $alto,
            $ancho,
            $alto
        );
    }

    private function fondoTarjeta(int $ancho, int $alto, string $titulo): string
    {
        return sprintf(
            '<rect x="1" y="1" width="%d" height="%d" rx="10" fill="#ffffff" stroke="#cbd5e1" stroke-width="1.2"/>'
            .'<text x="20" y="31" font-size="13.5" font-weight="bold" fill="#0f172a">%s</text>',
            $ancho - 2,
            $alto - 2,
            $this->esc($this->truncar($titulo, 74))
        );
    }

    private function limpiarTexto(mixed $valor, int $maxLength): ?string
    {
        if (! is_string($valor)) {
            return null;
        }

        $limpio = trim((string) (preg_replace('/\s+/u', ' ', $valor) ?? $valor));

        if ($limpio === '') {
            return null;
        }

        return mb_substr($limpio, 0, $maxLength, 'UTF-8');
    }

    private function truncar(string $texto, int $max): string
    {
        if (mb_strlen($texto, 'UTF-8') <= $max) {
            return $texto;
        }

        return rtrim(mb_substr($texto, 0, max(1, $max - 1), 'UTF-8')).'…';
    }

    private function esc(string $texto): string
    {
        return htmlspecialchars($texto, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function fmtNum(float $num): string
    {
        if (abs($num - round($num)) < 0.001) {
            return (string) (int) round($num);
        }

        return rtrim(rtrim(number_format($num, 2, '.', ''), '0'), '.');
    }
}
