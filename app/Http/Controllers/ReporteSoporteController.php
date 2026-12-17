<?php

namespace App\Http\Controllers;

use App\Models\ReporteEstudiante;
use App\Services\ReporteEstudianteService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteSoporteController extends Controller
{
    public function ver(ReporteEstudiante $reporte): BinaryFileResponse
    {
        $ruta = $this->autorizarYValidarRuta($reporte);
        $path = Storage::disk('public')->path($ruta);
        $mimeType = Storage::disk('public')->mimeType($ruta) ?: 'application/octet-stream';
        $nombreDescarga = $this->construirNombreDescarga($reporte, $ruta);

        return response()->file($path, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="'.$nombreDescarga.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function descargar(ReporteEstudiante $reporte): StreamedResponse
    {
        $ruta = $this->autorizarYValidarRuta($reporte);
        $nombreDescarga = $this->construirNombreDescarga($reporte, $ruta);

        $response = Storage::disk('public')->download($ruta, $nombreDescarga, [
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function autorizarYValidarRuta(ReporteEstudiante $reporte): string
    {
        $user = Auth::user();

        abort_unless($user !== null, 403);

        $esEstudianteDueno = $user->estudiante !== null
            && (int) $user->estudiante->id === (int) $reporte->estudiante_id;

        $esDocenteDestinatario = $user->docente !== null
            && (int) $user->docente->id === (int) $reporte->docente_id;

        abort_unless($esEstudianteDueno || $esDocenteDestinatario, 403);

        $ruta = trim((string) ($reporte->soporte_ruta ?? ''));

        abort_unless(
            $ruta !== ''
            && str_starts_with($ruta, ReporteEstudianteService::CARPETA_SOPORTES.'/')
            && ! str_contains($ruta, '..')
            && ! str_contains($ruta, '\\')
            && ! str_contains($ruta, "\0")
            && Storage::disk('public')->exists($ruta),
            404
        );

        return $ruta;
    }

    private function construirNombreDescarga(ReporteEstudiante $reporte, string $ruta): string
    {
        $nombreOriginal = trim((string) ($reporte->soporte_nombre ?? ''));
        $nombreDescarga = basename(str_replace(["\r", "\n", "\0", '"', '\\', '/', ';'], '', $nombreOriginal));

        if ($nombreDescarga === '' || $nombreDescarga === '.' || $nombreDescarga === '..') {
            $nombreDescarga = basename($ruta);
        }

        if ($nombreDescarga === '' || $nombreDescarga === '.' || $nombreDescarga === '..') {
            $extension = preg_replace('/[^a-z0-9]/i', '', (string) ($reporte->soporte_extension ?? '')) ?? '';

            return 'soporte-reporte-'.$reporte->id.($extension !== '' ? '.'.strtolower($extension) : '');
        }

        return mb_substr($nombreDescarga, 0, 180, 'UTF-8');
    }
}
