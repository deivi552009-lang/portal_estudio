<?php

namespace App\Http\Controllers;

use App\Models\EstudiantePazYSalvo;
use App\Models\EstudianteReciboConsolidado;
use App\Services\EstudianteDocumentosPdfService;
use App\Services\EstudiantePerfilService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class EstudiantePerfilPdfController extends Controller
{
    public function perfil(
        int $estudianteId,
        EstudiantePerfilService $perfilService,
        EstudianteDocumentosPdfService $pdfService
    ): Response {
        $docente = Auth::user()?->docente;
        abort_if($docente === null, 403);

        try {
            $datos = $perfilService->cargarPerfilCompleto($docente, $estudianteId);
        } catch (AuthorizationException) {
            abort(403);
        }

        $bytes = $pdfService->renderizarPerfilEstudianteBytes($datos, $docente);
        $codigo = (string) ($datos['encabezado']['codigo'] ?? "EST-{$estudianteId}");
        $nombreArchivo = 'perfil-'.strtolower(preg_replace('/[^A-Za-z0-9\-]+/', '-', $codigo) ?? 'estudiante').'.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nombreArchivo.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function verPazYSalvo(
        EstudiantePazYSalvo $pazYSalvo,
        EstudianteDocumentosPdfService $pdfService
    ): Response {
        $this->autorizarDocente((int) $pazYSalvo->docente_id);

        $bytes = $pdfService->renderizarPazYSalvoBytes($pazYSalvo);
        $nombre = 'paz-y-salvo-'.$pazYSalvo->numero_certificado.'.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nombre.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function descargarPazYSalvo(
        EstudiantePazYSalvo $pazYSalvo,
        EstudianteDocumentosPdfService $pdfService
    ): Response {
        $this->autorizarDocente((int) $pazYSalvo->docente_id);

        $bytes = $pdfService->renderizarPazYSalvoBytes($pazYSalvo);
        $nombre = 'paz-y-salvo-'.$pazYSalvo->numero_certificado.'.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$nombre.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function verReciboConsolidado(
        EstudianteReciboConsolidado $recibo,
        EstudianteDocumentosPdfService $pdfService
    ): Response {
        $this->autorizarDocente((int) $recibo->docente_id);

        $bytes = $pdfService->renderizarReciboConsolidadoBytes($recibo);
        $nombre = 'recibo-'.$recibo->numero_recibo.'.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nombre.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function descargarReciboConsolidado(
        EstudianteReciboConsolidado $recibo,
        EstudianteDocumentosPdfService $pdfService
    ): Response {
        $this->autorizarDocente((int) $recibo->docente_id);

        $bytes = $pdfService->renderizarReciboConsolidadoBytes($recibo);
        $nombre = 'recibo-'.$recibo->numero_recibo.'.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$nombre.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function autorizarDocente(int $propietarioDocenteId): void
    {
        $docente = Auth::user()?->docente;
        abort_unless($docente !== null && (int) $docente->id === $propietarioDocenteId, 403);
    }
}
