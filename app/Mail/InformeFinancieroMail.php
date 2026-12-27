<?php

namespace App\Mail;

use App\Models\InformeFinanciero;
use App\Services\InformeFinancieroExportService;
use App\Support\CobrosPresentacion;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class InformeFinancieroMail extends Mailable
{
    use Queueable, SerializesModels;

    public readonly InformeFinanciero $informe;

    /**
     * @var array<string, mixed>
     */
    private readonly array $kpis;

    private readonly ?string $archivoBytes;

    /**
     * @param  array<string, mixed>  $kpis
     */
    public function __construct(
        InformeFinanciero $informe,
        array $kpis = [],
        ?string $archivoBytes = null
    ) {
        $this->informe = $informe->loadMissing(['docente.user']);
        $this->kpis = $kpis;
        $this->archivoBytes = $archivoBytes;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Informe financiero: '.$this->informe->titulo.' — Aula Digital',
        );
    }

    public function content(): Content
    {
        $inicio = $this->informe->fecha_inicio?->format('d/m/Y');
        $fin = $this->informe->fecha_fin?->format('d/m/Y');

        if ($inicio !== null && $fin !== null) {
            $periodoTexto = "{$inicio} al {$fin}";
        } elseif ($inicio !== null) {
            $periodoTexto = "Desde {$inicio}";
        } elseif ($fin !== null) {
            $periodoTexto = "Hasta {$fin}";
        } else {
            $periodoTexto = $this->informe->semestre_clave ?: 'Período completo';
        }

        $nombreArchivo = InformeFinancieroExportService::sanitizarNombreDescarga(
            $this->informe->archivo_nombre,
            (string) $this->informe->formato,
            (int) $this->informe->id
        );

        $tieneKpis = $this->kpis !== [];
        $kpisFormateados = [
            'disponible' => $tieneKpis,
            'ingresos_recaudados' => CobrosPresentacion::formatearCop((int) ($this->kpis['ingresos_recaudados'] ?? 0), true),
            'meta' => CobrosPresentacion::formatearCop((int) ($this->kpis['meta'] ?? 0), true),
            'porcentaje_meta' => number_format((float) ($this->kpis['porcentaje_meta'] ?? 0), 1, ',', '.').'%',
            'pagos_count' => (int) ($this->kpis['pagos_count'] ?? 0),
            'por_vencer' => CobrosPresentacion::formatearCop((int) ($this->kpis['por_vencer'] ?? 0), true),
            'cartera_mora' => CobrosPresentacion::formatearCop((int) ($this->kpis['cartera_mora'] ?? 0), true),
            'estudiantes_en_mora' => (int) ($this->kpis['estudiantes_en_mora'] ?? 0),
        ];

        $resumenIa = $this->informe->incluir_resumen_ia
            ? trim((string) ($this->informe->resumen_ia_texto ?? ''))
            : '';

        return new Content(
            view: 'emails.informe-financiero',
            with: [
                'titulo' => (string) $this->informe->titulo,
                'docenteNombre' => (string) ($this->informe->docente?->user?->name ?? 'Docente'),
                'periodoTexto' => $periodoTexto,
                'semestreClave' => $this->informe->semestre_clave,
                'formatoEtiqueta' => InformeFinancieroExportService::etiquetaFormato((string) $this->informe->formato),
                'archivoNombre' => $nombreArchivo,
                'resumenIaTexto' => $resumenIa !== '' ? $resumenIa : null,
                'kpis' => $kpisFormateados,
                'generadoEn' => ($this->informe->created_at ?? Carbon::now('America/Bogota'))
                    ->copy()
                    ->timezone('America/Bogota')
                    ->format('d/m/Y H:i'),
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $bytes = $this->archivoBytes;

        if ($bytes === null || $bytes === '') {
            $ruta = trim((string) ($this->informe->archivo_ruta ?? ''));
            if (InformeFinancieroExportService::esRutaValida($ruta) && Storage::disk('local')->exists($ruta)) {
                $bytes = Storage::disk('local')->get($ruta);
            }
        }

        if (! is_string($bytes) || $bytes === '') {
            return [];
        }

        $nombreArchivo = InformeFinancieroExportService::sanitizarNombreDescarga(
            $this->informe->archivo_nombre,
            (string) $this->informe->formato,
            (int) $this->informe->id
        );
        $mime = InformeFinancieroExportService::mimeParaFormato((string) $this->informe->formato);

        return [
            Attachment::fromData(static fn (): string => $bytes, $nombreArchivo)
                ->withMime($mime),
        ];
    }
}
