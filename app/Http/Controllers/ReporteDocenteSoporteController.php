<?php

namespace App\Http\Controllers;

use App\Models\ReporteDocente;
use App\Services\ReporteDocenteService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteDocenteSoporteController extends Controller
{
    public function ver(ReporteDocente $reporte): BinaryFileResponse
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

    public function descargar(ReporteDocente $reporte): StreamedResponse
    {
        $ruta = $this->autorizarYValidarRuta($reporte);
        $nombreDescarga = $this->construirNombreDescarga($reporte, $ruta);

        $response = Storage::disk('public')->download($ruta, $nombreDescarga, [
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function autorizarYValidarRuta(ReporteDocente $reporte): string
    {
        $user = Auth::user();

        abort_unless($user !== null, 403);

        $esDocenteEmisor = $user->docente !== null
            && (int) $user->docente->id === (int) $reporte->docente_id;

        $esEstudianteDestinatario = $user->estudiante !== null
            && $reporte->destinatario_tipo === ReporteDocente::DESTINATARIO_INDIVIDUAL
            && (int) $user->estudiante->id === (int) $reporte->estudiante_id;

        $esEstudianteDeGrupo = $user->estudiante !== null
            && $reporte->destinatario_tipo === ReporteDocente::DESTINATARIO_GRUPO
            && $reporte->grupo_id !== null
            && $user->estudiante->grupos()->where('grupos.id', $reporte->grupo_id)->exists();

        $esEstudianteDeTodosGrupos = $user->estudiante !== null
            && $reporte->destinatario_tipo === ReporteDocente::DESTINATARIO_TODOS_GRUPOS
            && $user->estudiante->grupos()->where('grupos.docente_id', $reporte->docente_id)->exists();

        abort_unless(
            $esDocenteEmisor || $esEstudianteDestinatario || $esEstudianteDeGrupo || $esEstudianteDeTodosGrupos,
            403
        );

        $ruta = trim((string) ($reporte->soporte_ruta ?? ''));

        abort_unless(
            $ruta !== ''
            && str_starts_with($ruta, ReporteDocenteService::CARPETA_SOPORTES.'/')
            && ! str_contains($ruta, '..')
            && ! str_contains($ruta, '\\')
            && ! str_contains($ruta, "\0")
            && Storage::disk('public')->exists($ruta),
            404
        );

        return $ruta;
    }

    private function construirNombreDescarga(ReporteDocente $reporte, string $ruta): string
    {
        $nombreOriginal = trim((string) ($reporte->soporte_nombre ?? ''));
        $nombreDescarga = basename(str_replace(["\r", "\n", "\0", '"', '\\', '/', ';'], '', $nombreOriginal));

        if ($nombreDescarga === '' || $nombreDescarga === '.' || $nombreDescarga === '..') {
            $nombreDescarga = basename($ruta);
        }

        if ($nombreDescarga === '' || $nombreDescarga === '.' || $nombreDescarga === '..') {
            $extension = preg_replace('/[^a-z0-9]/i', '', (string) ($reporte->soporte_extension ?? '')) ?? '';

            return 'soporte-reporte-docente-'.$reporte->id.($extension !== '' ? '.'.strtolower($extension) : '');
        }

        return mb_substr($nombreDescarga, 0, 180, 'UTF-8');
    }
}
