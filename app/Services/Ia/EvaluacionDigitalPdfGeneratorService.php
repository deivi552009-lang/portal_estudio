<?php

namespace App\Services\Ia;

use App\Models\EvaluacionDigital;
use App\Models\EvaluacionDigitalPregunta;
use App\Services\EvaluacionesDigitalesService;
use App\Services\Ia\Contratos\GeneradorImagenIaInterface;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

class EvaluacionDigitalPdfGeneratorService
{
    private readonly GeneradorImagenIaInterface $generadorImagen;

    public function __construct(
        ?GeneradorImagenIaInterface $generadorImagen = null,
    ) {
        $this->generadorImagen = $generadorImagen ?? new VisualizacionPdfIaService;
    }

    /**
     * Renderiza el PDF de una evaluación digital (Quiz o Parcial) sin exponer respuestas correctas.
     */
    public function renderizarBytesPdf(EvaluacionDigital $evaluacion): string
    {
        $evaluacion->loadMissing([
            'grupo.materia:id,nombre',
            'grupo.docente.user:id,name',
            'preguntas.opciones',
        ]);

        $tipoEtiqueta = $evaluacion->tipo === EvaluacionDigital::TIPO_PARCIAL
            ? ($evaluacion->parcial ? 'Parcial '.$evaluacion->parcial : 'Parcial')
            : 'Quiz';

        $imagenesEvaluacion = EvaluacionesDigitalesService::columnaImagenesAdjuntasDisponible()
            ? $evaluacion->imagenesAdjuntasLista()
            : [];
        $evaluacionesService = app(EvaluacionesDigitalesService::class);

        $preguntas = $evaluacion->preguntas
            ->sortBy('orden')
            ->values()
            ->map(function (EvaluacionDigitalPregunta $pregunta, int $indice) use ($imagenesEvaluacion, $evaluacionesService): array {
                $visual = null;

                if (is_array($pregunta->recurso_visual)) {
                    $visual = $this->generadorImagen->generar($pregunta->recurso_visual);
                }

                $tipoPreguntaEtiqueta = match ($pregunta->tipo) {
                    EvaluacionDigitalPregunta::TIPO_MULTIPLE => 'Selección múltiple',
                    EvaluacionDigitalPregunta::TIPO_VERDADERO_FALSO => 'Verdadero / Falso',
                    EvaluacionDigitalPregunta::TIPO_ORACION => 'Respuesta abierta',
                    default => ucfirst((string) $pregunta->tipo),
                };

                return [
                    'numero' => $indice + 1,
                    'enunciado' => (string) $pregunta->enunciado,
                    'segmentos_enunciado' => $evaluacionesService->construirSegmentosEnunciado(
                        (string) $pregunta->enunciado,
                        $imagenesEvaluacion,
                        true
                    ),
                    'tipo' => (string) $pregunta->tipo,
                    'tipo_etiqueta' => $tipoPreguntaEtiqueta,
                    'visual' => $visual,
                    'opciones' => $pregunta->opciones
                        ->sortBy('orden')
                        ->values()
                        ->map(fn ($opcion, int $idxOpcion): array => [
                            'letra' => chr(65 + min($idxOpcion, 25)),
                            'texto' => (string) $opcion->texto,
                        ])
                        ->all(),
                ];
            })
            ->all();

        $horario = trim(
            ($evaluacion->hora_inicio ? substr((string) $evaluacion->hora_inicio, 0, 5) : '')
            .' – '
            .($evaluacion->hora_fin ? substr((string) $evaluacion->hora_fin, 0, 5) : '')
        );

        $pdf = Pdf::loadView('pdf.evaluacion-digital', [
            'titulo' => trim((string) $evaluacion->titulo) ?: 'Evaluación académica',
            'tipoEtiqueta' => $tipoEtiqueta,
            'estadoEtiqueta' => $evaluacion->estado === EvaluacionDigital::ESTADO_PUBLICADA ? 'Publicada' : 'Borrador',
            'materiaNombre' => (string) ($evaluacion->grupo?->materia?->nombre ?? 'Sin materia'),
            'semestre' => $evaluacion->grupo?->semestre,
            'anio' => $evaluacion->grupo?->anio,
            'docenteNombre' => (string) ($evaluacion->grupo?->docente?->user?->name ?? 'Docente'),
            'fechaTexto' => $evaluacion->fecha?->format('d/m/Y') ?? 'Por definir',
            'horarioTexto' => $horario !== '–' ? $horario : 'Por definir',
            'porcentajeTexto' => $evaluacion->porcentaje !== null
                ? rtrim(rtrim(number_format((float) $evaluacion->porcentaje, 2, '.', ''), '0'), '.').' %'
                : 'Sin porcentaje',
            'preguntas' => $preguntas,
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

    /**
     * Devuelve un nombre .pdf sanitizado para Content-Disposition.
     */
    public function nombreDescarga(EvaluacionDigital $evaluacion): string
    {
        $slug = Str::slug(trim((string) $evaluacion->titulo));
        $slug = mb_substr($slug, 0, 120, 'UTF-8');

        if ($slug === '') {
            $id = (int) ($evaluacion->id ?: 0);

            return "evaluacion-digital-{$id}.pdf";
        }

        return "{$slug}.pdf";
    }
}
