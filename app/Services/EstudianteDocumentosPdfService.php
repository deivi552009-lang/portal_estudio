<?php

namespace App\Services;

use App\Models\Docente;
use App\Models\EstudiantePazYSalvo;
use App\Models\EstudianteReciboConsolidado;
use App\Support\CobrosPresentacion;
use App\Support\EstudiantePresentacion;
use Barryvdh\DomPDF\Facade\Pdf;

class EstudianteDocumentosPdfService
{
    public function renderizarPazYSalvoBytes(EstudiantePazYSalvo $pazYSalvo): string
    {
        $pazYSalvo->loadMissing(['docente.user', 'estudiante.user', 'periodo', 'programa']);

        $est = $pazYSalvo->estudiante;
        $doc = $pazYSalvo->docente;

        $datos = [
            'pazYSalvo' => $pazYSalvo,
            'estudianteNombre' => (string) ($est?->user?->name ?? 'Estudiante'),
            'estudianteCorreo' => (string) ($est?->user?->email ?? ''),
            'estudianteDocumento' => $est ? (EstudiantePresentacion::formatearDocumento(
                $est->getAttribute('tipo_documento') ? (string) $est->getAttribute('tipo_documento') : null,
                $est->getAttribute('documento_identidad') ? (string) $est->getAttribute('documento_identidad') : null
            ) ?? 'No registrado') : 'No registrado',
            'estudianteCodigo' => $est ? EstudiantePresentacion::codigoEstudiante((int) $est->id) : '—',
            'docenteNombre' => (string) ($doc?->user?->name ?? 'Docente'),
            'programaNombre' => $pazYSalvo->programa?->nombre ?? ($est?->carrera ?: 'Programa académico'),
            'periodoEtiqueta' => $pazYSalvo->periodo?->etiquetaCicloAcademico() ?? 'General (Todos los períodos)',
            'totalPagadoTexto' => CobrosPresentacion::formatearCop((int) $pazYSalvo->total_pagado, true),
            'totalPagadoLetras' => CobrosPresentacion::montoEnLetras((int) $pazYSalvo->total_pagado),
            'fechaEmision' => $pazYSalvo->emitido_at?->copy()->timezone('America/Bogota')->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i'),
        ];

        $pdf = Pdf::loadView('pdf.paz-y-salvo', $datos);
        $pdf->setOption('isRemoteEnabled', false);
        $pdf->setOption('isPhpEnabled', false);
        $pdf->setOption('defaultFont', 'DejaVu Sans');
        $pdf->setPaper('letter', 'portrait');

        return $pdf->output();
    }

    public function renderizarReciboConsolidadoBytes(EstudianteReciboConsolidado $recibo): string
    {
        $recibo->loadMissing(['docente.user', 'estudiante.user', 'periodo', 'programa']);

        $est = $recibo->estudiante;
        $doc = $recibo->docente;

        $datos = [
            'recibo' => $recibo,
            'estudianteNombre' => (string) ($est?->user?->name ?? 'Estudiante'),
            'estudianteCorreo' => (string) ($est?->user?->email ?? ''),
            'estudianteDocumento' => $est ? (EstudiantePresentacion::formatearDocumento(
                $est->getAttribute('tipo_documento') ? (string) $est->getAttribute('tipo_documento') : null,
                $est->getAttribute('documento_identidad') ? (string) $est->getAttribute('documento_identidad') : null
            ) ?? 'No registrado') : 'No registrado',
            'estudianteCodigo' => $est ? EstudiantePresentacion::codigoEstudiante((int) $est->id) : '—',
            'docenteNombre' => (string) ($doc?->user?->name ?? 'Docente'),
            'programaNombre' => $recibo->programa?->nombre ?? ($est?->carrera ?: 'General'),
            'detalles' => is_array($recibo->detalle_pagos_json) ? $recibo->detalle_pagos_json : [],
            'totalFacturadoTexto' => CobrosPresentacion::formatearCop((int) $recibo->total_facturado, true),
            'totalPagadoTexto' => CobrosPresentacion::formatearCop((int) $recibo->total_pagado, true),
            'totalPagadoLetras' => CobrosPresentacion::montoEnLetras((int) $recibo->total_pagado),
            'saldoPendienteTexto' => CobrosPresentacion::formatearCop((int) $recibo->saldo_pendiente, true),
            'fechaEmision' => $recibo->emitido_at?->copy()->timezone('America/Bogota')->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i'),
        ];

        $pdf = Pdf::loadView('pdf.recibo-consolidado', $datos);
        $pdf->setOption('isRemoteEnabled', false);
        $pdf->setOption('isPhpEnabled', false);
        $pdf->setOption('defaultFont', 'DejaVu Sans');
        $pdf->setPaper('letter', 'portrait');

        return $pdf->output();
    }

    /**
     * @param  array<string, mixed>  $perfilData
     */
    public function renderizarPerfilEstudianteBytes(array $perfilData, Docente $docente): string
    {
        $docente->loadMissing('user');

        $pdf = Pdf::loadView('pdf.perfil-estudiante', [
            'perfil' => $perfilData,
            'docenteNombre' => (string) ($docente->user?->name ?? 'Docente'),
            'fechaGeneracion' => now()->timezone('America/Bogota')->format('d/m/Y H:i'),
        ]);
        $pdf->setOption('isRemoteEnabled', false);
        $pdf->setOption('isPhpEnabled', false);
        $pdf->setOption('defaultFont', 'DejaVu Sans');
        $pdf->setPaper('letter', 'portrait');

        return $pdf->output();
    }
}
