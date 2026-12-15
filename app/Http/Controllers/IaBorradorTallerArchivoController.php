<?php

namespace App\Http\Controllers;

use App\Models\IaBorradorTaller;
use App\Services\Ia\TallerPdfGeneratorService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IaBorradorTallerArchivoController extends Controller
{
    public function __construct(
        private readonly TallerPdfGeneratorService $pdfGenerator,
    ) {}

    public function ver(IaBorradorTaller $borrador): BinaryFileResponse
    {
        $ruta = $this->autorizarYValidarRuta($borrador);
        $path = Storage::disk('local')->path($ruta);
        $nombre = $this->pdfGenerator->nombreDescarga($borrador);

        $response = response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nombre.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function descargar(IaBorradorTaller $borrador): StreamedResponse
    {
        $ruta = $this->autorizarYValidarRuta($borrador);
        $nombre = $this->pdfGenerator->nombreDescarga($borrador);

        $response = Storage::disk('local')->download($ruta, $nombre, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function autorizarYValidarRuta(IaBorradorTaller $borrador): string
    {
        $docente = Auth::user()?->docente;

        abort_unless(
            $docente !== null && (int) $borrador->docente_id === (int) $docente->id,
            403
        );

        $ruta = (string) ($borrador->archivo_pdf ?? '');

        abort_unless(
            $borrador->estado === IaBorradorTaller::ESTADO_BORRADOR
            && $this->pdfGenerator->esRutaBorradorValida($ruta)
            && Storage::disk('local')->exists($ruta),
            404
        );

        return $ruta;
    }
}
