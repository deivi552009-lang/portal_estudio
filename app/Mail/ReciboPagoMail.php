<?php

namespace App\Mail;

use App\Models\PagoCobro;
use App\Services\CobrosService;
use App\Services\ReciboCobroPdfService;
use App\Support\CobrosPresentacion;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReciboPagoMail extends Mailable
{
    use Queueable, SerializesModels;

    public readonly PagoCobro $pago;

    private readonly ?string $pdfBytes;

    public function __construct(PagoCobro $pago, ?string $pdfBytes = null)
    {
        $this->pago = $pago->loadMissing([
            'docente.user',
            'estudiante.user',
            'estudiante.grupos.materia',
            'tarifa',
            'cobroEstudiante',
            'descuento',
        ]);
        $this->pdfBytes = $pdfBytes;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Comprobante de pago '.$this->pago->numero_recibo.' — Aula Digital',
        );
    }

    public function content(): Content
    {
        $cobro = $this->pago->cobroEstudiante;
        $descuentoMonto = (int) $this->pago->descuento_aplicado_monto;
        $valorOriginal = $cobro !== null
            ? (int) $cobro->valor_original
            : (int) $this->pago->monto + $descuentoMonto;
        $saldoRestante = $cobro !== null ? (int) $cobro->saldo : 0;

        $estudianteId = (int) $this->pago->estudiante_id;
        $codigoEstudiante = 'EST-'.str_pad((string) $estudianteId, 4, '0', STR_PAD_LEFT);
        $fechaTexto = $this->pago->fecha_pago !== null
            ? $this->pago->fecha_pago->copy()->timezone(CobrosService::ZONA_HORARIA)->format('d/m/Y')
            : '';

        return new Content(
            view: 'emails.recibo-pago',
            with: [
                'numeroRecibo' => (string) $this->pago->numero_recibo,
                'estudianteNombre' => (string) ($this->pago->estudiante?->user?->name ?? 'Estudiante'),
                'estudianteCodigo' => $codigoEstudiante,
                'docenteNombre' => (string) ($this->pago->docente?->user?->name ?? 'Docente'),
                'concepto' => (string) ($cobro?->etiqueta_concepto ?? $this->pago->tarifa?->nombre ?? 'Concepto'),
                'tipoPagoEtiqueta' => $this->pago->tipo_pago === PagoCobro::TIPO_ABONO ? 'Abono parcial' : 'Pago total',
                'metodoPagoEtiqueta' => CobrosPresentacion::etiquetaMetodoPago((string) $this->pago->metodo_pago),
                'fechaPagoTexto' => $fechaTexto,
                'referencia' => $this->pago->referencia,
                'valorOriginal' => CobrosPresentacion::formatearCop($valorOriginal, true),
                'cuotaMatriculaIncluida' => $cobro !== null ? (int) ($cobro->getAttribute('cuota_matricula_incluida') ?? 0) : 0,
                'cuotaMatriculaIncluidaFormateado' => CobrosPresentacion::formatearCop($cobro !== null ? (int) ($cobro->getAttribute('cuota_matricula_incluida') ?? 0) : 0, true),
                'descuentoNombre' => $this->pago->descuento?->nombre,
                'descuentoMonto' => $descuentoMonto,
                'descuentoFormateado' => CobrosPresentacion::formatearCop($descuentoMonto, true),
                'montoPagado' => CobrosPresentacion::formatearCop((int) $this->pago->monto, true),
                'saldoRestante' => $saldoRestante,
                'saldoRestanteFormateado' => CobrosPresentacion::formatearCop($saldoRestante, true),
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $pdfService = app(ReciboCobroPdfService::class);
        $bytes = $this->pdfBytes ?? $pdfService->renderizarBytes($this->pago);
        $nombreArchivo = $pdfService->nombreArchivo($this->pago);

        return [
            Attachment::fromData(static fn (): string => $bytes, $nombreArchivo)
                ->withMime('application/pdf'),
        ];
    }
}
