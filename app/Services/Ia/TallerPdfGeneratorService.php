<?php

namespace App\Services\Ia;

use App\Models\IaBorradorTaller;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TallerPdfGeneratorService
{
    public const PREFIJO_BORRADOR = 'ia_borradores_talleres/';

    public const PREFIJO_PUBLICO = 'actividades/';

    private readonly VisualizacionPdfIaService $visualizacionService;

    public function __construct(
        ?VisualizacionPdfIaService $visualizacionService = null,
    ) {
        $this->visualizacionService = $visualizacionService ?? new VisualizacionPdfIaService;
    }

    /**
     * Genera el archivo PDF del borrador en disco privado `local`.
     *
     * @return array{ruta: string, nombre: string}
     */
    public function generarParaBorrador(IaBorradorTaller $borrador, bool $limpiarAnterior = true): array
    {
        $rutaAnterior = $borrador->archivo_pdf;
        $bytes = $this->renderizarBytesPdf($borrador);

        $token = Str::lower(Str::random(16));
        $borradorId = (int) ($borrador->id ?: 0);
        $rutaNueva = self::PREFIJO_BORRADOR."borrador-{$borradorId}-{$token}.pdf";

        Storage::disk('local')->put($rutaNueva, $bytes);

        if ($limpiarAnterior && $rutaAnterior !== null && $rutaAnterior !== $rutaNueva) {
            $this->eliminarPdfBorrador($rutaAnterior);
        }

        return [
            'ruta' => $rutaNueva,
            'nombre' => $this->construirNombreArchivo($borrador),
        ];
    }

    /**
     * Copia el PDF privado del borrador (o lo regenera si falta) al disco `public`
     * bajo el prefijo `actividades/` para adjuntarlo a la actividad publicada.
     */
    public function publicarPdfParaActividad(IaBorradorTaller $borrador): ?string
    {
        $bytes = null;

        if (
            $this->esRutaBorradorValida($borrador->archivo_pdf)
            && Storage::disk('local')->exists((string) $borrador->archivo_pdf)
        ) {
            $bytes = Storage::disk('local')->get((string) $borrador->archivo_pdf);
        } elseif ($borrador->contenidoParaDocumento() !== '') {
            $bytes = $this->renderizarBytesPdf($borrador);
        }

        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        $token = Str::lower(Str::random(16));
        $borradorId = (int) ($borrador->id ?: 0);
        $rutaPublica = self::PREFIJO_PUBLICO."taller-ia-{$borradorId}-{$token}.pdf";

        Storage::disk('public')->put($rutaPublica, $bytes);

        return $rutaPublica;
    }

    /**
     * Elimina de forma segura un PDF privado de borrador del disco `local`.
     */
    public function eliminarPdfBorrador(?string $ruta): void
    {
        if (! $this->esRutaBorradorValida($ruta)) {
            return;
        }

        Storage::disk('local')->delete((string) $ruta);
    }

    /**
     * Devuelve un nombre de archivo .pdf sanitizado y seguro para Content-Disposition.
     */
    public function nombreDescarga(IaBorradorTaller $borrador): string
    {
        $nombreGuardado = trim((string) ($borrador->archivo_pdf_nombre ?? ''));

        if ($nombreGuardado !== '') {
            $limpio = $this->sanitizarNombreArchivo($nombreGuardado);

            if ($limpio !== '') {
                return str_ends_with(mb_strtolower($limpio, 'UTF-8'), '.pdf')
                    ? $limpio
                    : $limpio.'.pdf';
            }
        }

        return $this->construirNombreArchivo($borrador);
    }

    /**
     * Valida que la ruta pertenezca al directorio privado de borradores sin traversal.
     */
    public function esRutaBorradorValida(?string $ruta): bool
    {
        if (! is_string($ruta) || $ruta === '') {
            return false;
        }

        if (! str_starts_with($ruta, self::PREFIJO_BORRADOR)) {
            return false;
        }

        if (str_contains($ruta, '..') || str_contains($ruta, '\\')) {
            return false;
        }

        return true;
    }

    /**
     * Renderiza el documento PDF en memoria usando DomPDF con opciones seguras.
     */
    private function renderizarBytesPdf(IaBorradorTaller $borrador): string
    {
        $borrador->loadMissing([
            'grupo.materia:id,nombre',
            'docente.user:id,name',
            'guiaEstudio:id,titulo',
        ]);

        $tipoEtiqueta = match ($borrador->tipo) {
            IaBorradorTaller::TIPO_TALLER => 'Taller',
            IaBorradorTaller::TIPO_PROYECTO => 'Proyecto',
            IaBorradorTaller::TIPO_ACTIVIDAD => 'Actividad',
            IaBorradorTaller::TIPO_OTRO => trim((string) ($borrador->tipo_personalizado ?? '')) ?: 'Otro',
            default => ucfirst((string) $borrador->tipo),
        };

        $contenidoDocumento = $borrador->contenidoParaDocumento();
        $instrucciones = trim((string) ($borrador->descripcion ?? ''));
        $mostrarInstrucciones = $instrucciones !== '' && $instrucciones !== $contenidoDocumento;

        $pdf = Pdf::loadView('pdf.taller-borrador', [
            'titulo' => trim((string) $borrador->titulo) ?: 'Taller académico',
            'tipoEtiqueta' => $tipoEtiqueta,
            'materiaNombre' => (string) ($borrador->grupo?->materia?->nombre ?? 'Sin materia'),
            'semestre' => $borrador->grupo?->semestre,
            'anio' => $borrador->grupo?->anio,
            'docenteNombre' => (string) ($borrador->docente?->user?->name ?? 'Docente'),
            'guiaTitulo' => $borrador->guiaEstudio?->titulo,
            'fechaLimiteTexto' => $borrador->fecha_limite?->format('d/m/Y'),
            'horaLimiteTexto' => $borrador->hora_limite
                ? substr((string) $borrador->hora_limite, 0, 5)
                : null,
            'porcentajeTexto' => $borrador->porcentaje !== null
                ? rtrim(rtrim(number_format((float) $borrador->porcentaje, 2, '.', ''), '0'), '.').' %'
                : null,
            'instruccionesLineas' => $mostrarInstrucciones ? $this->dividirLineas($instrucciones) : [],
            'bloques' => $this->parsearContenidoEnBloques($contenidoDocumento),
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

    private function construirNombreArchivo(IaBorradorTaller $borrador): string
    {
        $slug = Str::slug(trim((string) $borrador->titulo));
        $slug = mb_substr($slug, 0, 120, 'UTF-8');

        if ($slug === '') {
            $id = (int) ($borrador->id ?: 0);

            return "taller-borrador-{$id}.pdf";
        }

        return "{$slug}.pdf";
    }

    private function sanitizarNombreArchivo(string $nombre): string
    {
        $sinControl = str_replace(["\r", "\n", "\0", '"', '\\', '/'], '', $nombre);
        $base = basename(trim($sinControl));

        if ($base === '' || $base === '.' || $base === '..') {
            return '';
        }

        return mb_substr($base, 0, 160, 'UTF-8');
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
     * Convierte texto plano/Markdown ligero (y bloques cercados `visual-ia`) en bloques estructurados seguros para Blade.
     *
     * @return array<int, array<string, mixed>>
     */
    private function parsearContenidoEnBloques(string $contenido): array
    {
        $segmentos = $this->visualizacionService->extraerBloquesConVisuales($contenido);

        if ($segmentos === []) {
            return [];
        }

        $bloques = [];

        foreach ($segmentos as $segmento) {
            if (($segmento['tipo'] ?? '') === 'visual_ia') {
                $bloques[] = $segmento;

                continue;
            }

            $bloquesTexto = $this->parsearTextoEnBloques((string) ($segmento['contenido'] ?? ''));

            foreach ($bloquesTexto as $bloqueTexto) {
                $bloques[] = $bloqueTexto;
            }
        }

        return $bloques;
    }

    /**
     * Convierte un segmento de texto plano/Markdown ligero en bloques estructurados seguros para Blade.
     *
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
