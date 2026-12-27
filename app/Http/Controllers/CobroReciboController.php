<?php

namespace App\Http\Controllers;

use App\Models\PagoCobro;
use App\Services\ReciboCobroPdfService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CobroReciboController extends Controller
{
    private const CARPETA_SOPORTES = 'cobros_soportes';

    public function ver(PagoCobro $pago, ReciboCobroPdfService $pdfService): Response
    {
        $this->autorizarAcceso($pago);

        $bytes = $pdfService->renderizarBytes($pago);
        $nombre = $pdfService->nombreArchivo($pago);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nombre.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function descargar(PagoCobro $pago, ReciboCobroPdfService $pdfService): Response
    {
        $this->autorizarAcceso($pago);

        $bytes = $pdfService->renderizarBytes($pago);
        $nombre = $pdfService->nombreArchivo($pago);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$nombre.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function verSoporte(PagoCobro $pago): BinaryFileResponse
    {
        $ruta = $this->autorizarYValidarRutaSoporte($pago);
        $path = Storage::disk('public')->path($ruta);
        $mimeType = Storage::disk('public')->mimeType($ruta) ?: 'application/octet-stream';
        $nombreDescarga = $this->construirNombreDescargaSoporte($pago, $ruta);

        return response()->file($path, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="'.$nombreDescarga.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function descargarSoporte(PagoCobro $pago): StreamedResponse
    {
        $ruta = $this->autorizarYValidarRutaSoporte($pago);
        $nombreDescarga = $this->construirNombreDescargaSoporte($pago, $ruta);

        $response = Storage::disk('public')->download($ruta, $nombreDescarga, [
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function autorizarAcceso(PagoCobro $pago): void
    {
        $user = Auth::user();

        abort_unless($user !== null, 403);

        $esDocentePropietario = $user->docente !== null
            && (int) $user->docente->id === (int) $pago->docente_id;

        $esEstudianteTitular = $user->estudiante !== null
            && (int) $user->estudiante->id === (int) $pago->estudiante_id;

        abort_unless($esDocentePropietario || $esEstudianteTitular, 403);
    }

    private function autorizarYValidarRutaSoporte(PagoCobro $pago): string
    {
        $this->autorizarAcceso($pago);

        $ruta = trim((string) ($pago->soporte_ruta ?? ''));

        abort_unless(
            $ruta !== ''
            && str_starts_with($ruta, self::CARPETA_SOPORTES.'/')
            && ! str_contains($ruta, '..')
            && ! str_contains($ruta, '\\')
            && ! str_contains($ruta, "\0")
            && Storage::disk('public')->exists($ruta),
            404
        );

        return $ruta;
    }

    private function construirNombreDescargaSoporte(PagoCobro $pago, string $ruta): string
    {
        $nombreOriginal = trim((string) ($pago->soporte_nombre ?? ''));
        $nombreDescarga = basename(str_replace(["\r", "\n", "\0", '"', '\\', '/', ';'], '', $nombreOriginal));

        if ($nombreDescarga === '' || $nombreDescarga === '.' || $nombreDescarga === '..') {
            $nombreDescarga = basename($ruta);
        }

        if ($nombreDescarga === '' || $nombreDescarga === '.' || $nombreDescarga === '..') {
            $extension = preg_replace('/[^a-z0-9]/i', '', (string) ($pago->soporte_extension ?? '')) ?? '';

            return 'soporte-cobro-'.$pago->id.($extension !== '' ? '.'.strtolower($extension) : '');
        }

        return mb_substr($nombreDescarga, 0, 180, 'UTF-8');
    }
}
