<?php

namespace App\Services\Ia;

use App\Models\GuiaEstudio;
use App\Services\GuiaEstudioService;
use App\Services\Ia\Contratos\GeneradorImagenIaInterface;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GuiaEstudioPdfGeneratorService
{
    public const PREFIJO_PUBLICO = GuiaEstudioService::CARPETA_ARCHIVOS.'/';

    private readonly GeneradorImagenIaInterface $generadorImagen;

    public function __construct(
        ?GeneradorImagenIaInterface $generadorImagen = null,
    ) {
        $this->generadorImagen = $generadorImagen ?? new VisualizacionPdfIaService;
    }

    /**
     * Genera y guarda el PDF de la guía de estudio en el disco `public`.
     *
     * @return array{ruta: string, nombre: string, tamano: int}
     */
    public function generarParaGuia(GuiaEstudio $guia, string $contenidoDocumento): array
    {
        $bytes = $this->renderizarBytesPdf($guia, $contenidoDocumento);

        $token = Str::lower(Str::random(16));
        $id = (int) ($guia->id ?: 0);
        $ruta = self::PREFIJO_PUBLICO."guia-ia-{$id}-{$token}.pdf";

        Storage::disk('public')->put($ruta, $bytes);

        return [
            'ruta' => $ruta,
            'nombre' => $this->construirNombreArchivo($guia),
            'tamano' => strlen($bytes),
        ];
    }

    /**
     * Renderiza el PDF de la guía en memoria usando DomPDF con opciones seguras.
     */
    public function renderizarBytesPdf(GuiaEstudio $guia, string $contenidoDocumento): string
    {
        $guia->loadMissing([
            'grupo.materia:id,nombre',
            'docente.user:id,name',
        ]);

        $titulo = trim((string) $guia->titulo) ?: 'Guía de Estudio';
        $tema = trim((string) $guia->tema) ?: 'General';
        $descripcion = trim((string) ($guia->descripcion ?? ''));
        $contenidoLimpio = trim($contenidoDocumento);
        $mostrarDescripcion = $descripcion !== '' && $descripcion !== $contenidoLimpio;

        $pdf = Pdf::loadView('pdf.guia-estudio', [
            'titulo' => $titulo,
            'tema' => $tema,
            'materiaNombre' => (string) ($guia->grupo?->materia?->nombre ?? 'Sin materia'),
            'semestre' => $guia->grupo?->semestre,
            'anio' => $guia->grupo?->anio,
            'docenteNombre' => (string) ($guia->docente?->user?->name ?? 'Docente'),
            'descripcionLineas' => $mostrarDescripcion ? $this->dividirLineas($descripcion) : [],
            'bloques' => $this->parsearContenidoEnBloques($contenidoDocumento, $guia->imagenesAdjuntasLista()),
            'enlaces' => $guia->enlacesLista(),
            'generadoEn' => now('America/Bogota')->format('d/m/Y H:i'),
        ])
            ->setPaper('letter', 'portrait')
            ->setOptions([
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'isHtml5ParserEnabled' => true,
                'defaultFont' => 'DejaVu Sans',
            ]);

        return $pdf->output();
    }

    private function construirNombreArchivo(GuiaEstudio $guia): string
    {
        $slug = Str::slug(trim((string) $guia->titulo));
        $slug = mb_substr($slug, 0, 120, 'UTF-8');

        if ($slug === '') {
            $id = (int) ($guia->id ?: 0);

            return "guia-estudio-{$id}.pdf";
        }

        return "{$slug}.pdf";
    }

    /**
     * @return array<int, string>
     */
    private function dividirLineas(string $texto): array
    {
        $normalizado = str_replace(["\r\n", "\r"], "\n", trim($texto));

        if ($normalizado === '') {
            return [];
        }

        return explode("\n", $normalizado);
    }

    /**
     * Convierte texto/Markdown ligero, bloques cercados `visual-ia` y marcadores `[[IMAGEN:imgN]]`
     * en bloques seguros para Blade.
     *
     * @param  array<int, array<string, mixed>>  $imagenesAdjuntas
     * @return array<int, array<string, mixed>>
     */
    private function parsearContenidoEnBloques(string $contenido, array $imagenesAdjuntas = []): array
    {
        $segmentos = $this->extraerSegmentosConVisuales($contenido);

        if ($segmentos === []) {
            return [];
        }

        $mapaImagenes = [];

        foreach ($imagenesAdjuntas as $imagen) {
            if (! is_array($imagen)) {
                continue;
            }

            $clave = mb_strtolower(trim((string) ($imagen['clave'] ?? '')), 'UTF-8');

            if (preg_match('/^img\d+$/', $clave) === 1 && ! isset($mapaImagenes[$clave])) {
                $mapaImagenes[$clave] = $imagen;
            }
        }

        $bloques = [];

        foreach ($segmentos as $segmento) {
            if (($segmento['tipo'] ?? '') === 'visual_ia') {
                $bloques[] = $segmento;

                continue;
            }

            $textoSegmento = (string) ($segmento['contenido'] ?? '');
            $partes = preg_split(
                '/(\[\[\s*IMAGEN\s*:\s*img\d+\s*\]\])/iu',
                $textoSegmento,
                -1,
                PREG_SPLIT_DELIM_CAPTURE
            );

            if (! is_array($partes)) {
                $partes = [$textoSegmento];
            }

            foreach ($partes as $parte) {
                if (preg_match('/^\[\[\s*IMAGEN\s*:\s*(img\d+)\s*\]\]$/iu', $parte, $coincidencia) === 1) {
                    $clave = mb_strtolower($coincidencia[1], 'UTF-8');

                    if (isset($mapaImagenes[$clave])) {
                        $bloqueImagen = $this->construirBloqueImagenAdjunta($mapaImagenes[$clave]);

                        if ($bloqueImagen !== null) {
                            $bloques[] = $bloqueImagen;
                        }
                    }

                    continue;
                }

                foreach ($this->parsearTextoEnBloques($parte) as $bloqueTexto) {
                    $bloques[] = $bloqueTexto;
                }
            }
        }

        return $bloques;
    }

    /**
     * Lee de forma segura una imagen local de la guía y construye su data URI compatible con DomPDF sin GD.
     *
     * @param  array<string, mixed>  $imagen
     * @return array{tipo: string, clave: string, titulo: string, alt: string, data_uri: string}|null
     */
    private function construirBloqueImagenAdjunta(array $imagen): ?array
    {
        $clave = mb_strtolower(trim((string) ($imagen['clave'] ?? '')), 'UTF-8');
        $ruta = trim((string) ($imagen['ruta'] ?? ''));

        if (! GuiaEstudioService::esRutaImagenValida($ruta)) {
            return null;
        }

        if (! Storage::disk('local')->exists($ruta)) {
            return null;
        }

        $bytes = Storage::disk('local')->get($ruta);

        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        $infoImagen = @getimagesizefromstring($bytes);

        if (! is_array($infoImagen) || ! isset($infoImagen[2])) {
            return null;
        }

        $mime = match ($infoImagen[2]) {
            IMAGETYPE_JPEG => 'image/jpeg',
            IMAGETYPE_PNG => extension_loaded('gd') ? 'image/png' : null,
            default => null,
        };

        if ($mime === null) {
            return null;
        }

        $titulo = trim((string) ($imagen['titulo'] ?? ''));
        $nombre = trim((string) ($imagen['nombre'] ?? ''));
        $alt = $titulo !== '' ? $titulo : ($nombre !== '' ? $nombre : $clave);

        return [
            'tipo' => 'imagen_adjunta',
            'clave' => $clave,
            'titulo' => $titulo,
            'alt' => $alt,
            'data_uri' => 'data:'.$mime.';base64,'.base64_encode($bytes),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function extraerSegmentosConVisuales(string $contenido): array
    {
        if ($this->generadorImagen instanceof VisualizacionPdfIaService) {
            return $this->generadorImagen->extraerBloquesConVisuales($contenido);
        }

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
                    $visual = $this->generadorImagen->generar($decodificado);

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
     * @return array<int, array<string, mixed>>
     */
    private function parsearTextoEnBloques(string $contenido): array
    {
        $normalizado = str_replace(["\r\n", "\r"], "\n", trim($contenido));

        if ($normalizado === '') {
            return [];
        }

        $lineas = explode("\n", $normalizado);
        $bloques = [];
        $bloqueActual = null;

        $cerrarBloque = static function () use (&$bloques, &$bloqueActual): void {
            if ($bloqueActual !== null) {
                $bloques[] = $bloqueActual;
                $bloqueActual = null;
            }
        };

        foreach ($lineas as $lineaRaw) {
            $linea = trim($lineaRaw);

            if ($linea === '') {
                $cerrarBloque();

                continue;
            }

            if (preg_match('/^(#{1,3})\s+(.+)$/u', $linea, $coincidencia) === 1) {
                $cerrarBloque();
                $bloques[] = [
                    'tipo' => 'titulo',
                    'nivel' => strlen($coincidencia[1]),
                    'texto' => trim($coincidencia[2]),
                ];

                continue;
            }

            if (preg_match('/^(\d+)[.)]\s+(.+)$/u', $linea, $coincidencia) === 1) {
                if ($bloqueActual === null || $bloqueActual['tipo'] !== 'lista_numerada') {
                    $cerrarBloque();
                    $bloqueActual = [
                        'tipo' => 'lista_numerada',
                        'items' => [],
                    ];
                }

                $bloqueActual['items'][] = [
                    'numero' => $coincidencia[1],
                    'texto' => trim($coincidencia[2]),
                ];

                continue;
            }

            if (preg_match('/^[-*•]\s+(.+)$/u', $linea, $coincidencia) === 1) {
                if ($bloqueActual === null || $bloqueActual['tipo'] !== 'lista_vinetas') {
                    $cerrarBloque();
                    $bloqueActual = [
                        'tipo' => 'lista_vinetas',
                        'items' => [],
                    ];
                }

                $bloqueActual['items'][] = trim($coincidencia[1]);

                continue;
            }

            if ($bloqueActual === null || $bloqueActual['tipo'] !== 'parrafo') {
                $cerrarBloque();
                $bloqueActual = [
                    'tipo' => 'parrafo',
                    'lineas' => [],
                ];
            }

            $bloqueActual['lineas'][] = $linea;
        }

        $cerrarBloque();

        return $bloques;
    }
}
