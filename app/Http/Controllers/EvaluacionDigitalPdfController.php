<?php

namespace App\Http\Controllers;

use App\Models\EvaluacionDigital;
use App\Services\Ia\EvaluacionDigitalPdfGeneratorService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class EvaluacionDigitalPdfController extends Controller
{
    public function __construct(
        private readonly EvaluacionDigitalPdfGeneratorService $pdfGenerator,
    ) {}

    public function ver(EvaluacionDigital $evaluacionDigital): Response
    {
        $this->autorizarPropietario($evaluacionDigital);

        $bytes = $this->pdfGenerator->renderizarBytesPdf($evaluacionDigital);
        $nombre = $this->pdfGenerator->nombreDescarga($evaluacionDigital);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nombre.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function descargar(EvaluacionDigital $evaluacionDigital): Response
    {
        $this->autorizarPropietario($evaluacionDigital);

        $bytes = $this->pdfGenerator->renderizarBytesPdf($evaluacionDigital);
        $nombre = $this->pdfGenerator->nombreDescarga($evaluacionDigital);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$nombre.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function autorizarPropietario(EvaluacionDigital $evaluacionDigital): void
    {
        $docente = Auth::user()?->docente;
        $evaluacionDigital->loadMissing('grupo');

        abort_unless(
            $docente !== null
            && $evaluacionDigital->grupo !== null
            && (int) $evaluacionDigital->grupo->docente_id === (int) $docente->id,
            403
        );
    }
}
