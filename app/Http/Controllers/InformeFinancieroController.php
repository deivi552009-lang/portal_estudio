<?php

namespace App\Http\Controllers;

use App\Models\InformeFinanciero;
use App\Services\InformeFinancieroExportService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InformeFinancieroController extends Controller
{
    public function ver(InformeFinanciero $informe): BinaryFileResponse
    {
        $ruta = $this->autorizarYValidarRuta($informe);
        $path = Storage::disk('local')->path($ruta);
        $formato = (string) $informe->formato;
        $mime = InformeFinancieroExportService::mimeParaFormato($formato);
        $nombre = InformeFinancieroExportService::sanitizarNombreDescarga(
            $informe->archivo_nombre,
            $formato,
            (int) $informe->id
        );
        $disposition = strtolower($formato) === InformeFinanciero::FORMATO_PDF
            ? 'inline'
            : 'attachment';

        $response = response()->file($path, [
            'Content-Type' => $mime,
            'Content-Disposition' => $disposition.'; filename="'.$nombre.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function descargar(InformeFinanciero $informe): StreamedResponse
    {
        $ruta = $this->autorizarYValidarRuta($informe);
        $formato = (string) $informe->formato;
        $mime = InformeFinancieroExportService::mimeParaFormato($formato);
        $nombre = InformeFinancieroExportService::sanitizarNombreDescarga(
            $informe->archivo_nombre,
            $formato,
            (int) $informe->id
        );

        $response = Storage::disk('local')->download($ruta, $nombre, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function autorizarYValidarRuta(InformeFinanciero $informe): string
    {
        $docente = Auth::user()?->docente;

        abort_unless(
            $docente !== null && (int) $docente->id === (int) $informe->docente_id,
            403
        );

        $ruta = trim((string) ($informe->archivo_ruta ?? ''));

        abort_unless(
            InformeFinancieroExportService::esRutaValida($ruta)
            && Storage::disk('local')->exists($ruta),
            404
        );

        return $ruta;
    }
}
