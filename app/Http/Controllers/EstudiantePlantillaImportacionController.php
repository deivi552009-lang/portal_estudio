<?php

namespace App\Http\Controllers;

use App\Services\CobrosService;
use App\Services\Importacion\LectorHojaCalculoService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class EstudiantePlantillaImportacionController extends Controller
{
    public function __invoke(LectorHojaCalculoService $lector): Response
    {
        $docente = Auth::user()?->docente;
        abort_if($docente === null, 403);

        $cobrosActivo = CobrosService::moduloActivoParaDocente((int) $docente->id);
        $bytes = $lector->generarPlantillaXlsxBytes($cobrosActivo);
        $nombreArchivo = $cobrosActivo
            ? 'plantilla-estudiantes-cobros.xlsx'
            : 'plantilla-estudiantes.xlsx';

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$nombreArchivo.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
