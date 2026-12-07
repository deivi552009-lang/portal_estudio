<?php

namespace App\Http\Controllers;

use App\Models\GuiaEstudio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GuiaEstudioArchivoController extends Controller
{
    public function ver(GuiaEstudio $guia): BinaryFileResponse|RedirectResponse
    {
        $guia->loadMissing('grupo.docente');

        abort_unless(
            $guia->grupo?->docente?->user_id === Auth::id(),
            403
        );

        if ($guia->tieneArchivo()) {
            abort_unless(
                Storage::disk('public')->exists($guia->archivo),
                404
            );

            $path = Storage::disk('public')->path($guia->archivo);

            $mimeType = Storage::disk('public')->mimeType($guia->archivo)
                ?? 'application/octet-stream';

            return response()->file($path, [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $enlaces = $guia->enlacesLista();
        $url = $enlaces[0] ?? '';
        $esquema = mb_strtolower((string) parse_url($url, PHP_URL_SCHEME), 'UTF-8');

        abort_unless(
            $url !== ''
            && filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array($esquema, ['http', 'https'], true),
            404
        );

        return redirect()->away($url);
    }

    public function descargar(GuiaEstudio $guia): StreamedResponse
    {
        $guia->loadMissing('grupo.docente');

        abort_unless(
            $guia->grupo?->docente?->user_id === Auth::id(),
            403
        );

        abort_unless(
            $guia->tieneArchivo()
            && Storage::disk('public')->exists($guia->archivo),
            404
        );

        $nombreOriginal = $guia->archivo_nombre ?: basename($guia->archivo);
        $nombreDescarga = basename(str_replace(["\r", "\n", '"', '\\', '/'], '', $nombreOriginal));

        if ($nombreDescarga === '' || $nombreDescarga === '.' || $nombreDescarga === '..') {
            $nombreDescarga = basename($guia->archivo);
        }

        return Storage::disk('public')->download($guia->archivo, $nombreDescarga, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
