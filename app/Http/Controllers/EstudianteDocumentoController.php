<?php

namespace App\Http\Controllers;

use App\Models\EstudianteDocumento;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EstudianteDocumentoController extends Controller
{
    public function ver(EstudianteDocumento $documento): BinaryFileResponse
    {
        $ruta = $this->autorizarYValidarRuta($documento);
        $path = Storage::disk('local')->path($ruta);
        $mimeType = Storage::disk('local')->mimeType($ruta) ?: 'application/octet-stream';
        $nombre = $this->nombreSeguro($documento);

        return response()->file($path, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="'.$nombre.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function descargar(EstudianteDocumento $documento): StreamedResponse
    {
        $ruta = $this->autorizarYValidarRuta($documento);
        $nombre = $this->nombreSeguro($documento);

        $response = Storage::disk('local')->download($ruta, $nombre, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function autorizarYValidarRuta(EstudianteDocumento $documento): string
    {
        $docente = Auth::user()?->docente;
        abort_unless($docente !== null && (int) $docente->id === (int) $documento->docente_id, 403);

        $ruta = trim((string) $documento->archivo_ruta);

        abort_unless(
            $ruta !== ''
            && str_starts_with($ruta, EstudianteDocumento::CARPETA_PRIVADA.'/')
            && ! str_contains($ruta, '..')
            && ! str_contains($ruta, '\\')
            && ! str_contains($ruta, "\0")
            && Storage::disk('local')->exists($ruta),
            404
        );

        return $ruta;
    }

    private function nombreSeguro(EstudianteDocumento $documento): string
    {
        $raw = basename(str_replace(["\r", "\n", "\0", '"', '\\', '/', ';'], '', (string) $documento->archivo_nombre));

        if ($raw === '' || $raw === '.' || $raw === '..') {
            $ext = preg_replace('/[^a-z0-9]/i', '', (string) $documento->archivo_extension) ?? 'bin';

            return 'documento-'.$documento->id.'.'.strtolower($ext);
        }

        return mb_substr($raw, 0, 180, 'UTF-8');
    }
}
