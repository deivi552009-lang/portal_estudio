<?php

namespace App\Services;

use App\Models\DescuentoCobro;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\PagoCobro;
use App\Support\CobrosPresentacion;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class ReciboCobroPdfService
{
    public function renderizarBytes(PagoCobro $pago): string
    {
        $relaciones = [
            'docente.user',
            'estudiante.user',
            'estudiante.grupos.materia',
            'tarifa',
            'cobroEstudiante',
            'descuento',
        ];

        if (CobrosService::columnasBecaEnPagosDisponibles()) {
            $relaciones[] = 'beca';
        }

        $pago->loadMissing($relaciones);

        $estudiante = $pago->estudiante;
        $docente = $pago->docente;
        $cobro = $pago->cobroEstudiante;
        $tarifa = $pago->tarifa;
        $descuento = $pago->descuento;

        $estudianteNombre = trim((string) ($estudiante?->user?->name ?? ''));
        $estudianteCorreo = trim((string) ($estudiante?->user?->email ?? ''));
        $docenteNombre = trim((string) ($docente?->user?->name ?? ''));

        $concepto = trim((string) ($cobro?->etiqueta_concepto ?? ''));
        if ($concepto === '') {
            $concepto = trim((string) ($tarifa?->nombre ?? ''));
        }
        if ($concepto === '') {
            $concepto = 'Concepto de pago';
        }

        $totalReduccion = max(0, (int) $pago->descuento_aplicado_monto);
        $becaMonto = 0;
        $becaNombre = '';
        $descuentoMonto = $totalReduccion;
        $descuentoNombre = trim((string) ($descuento?->nombre ?? ''));

        if (CobrosService::columnasBecaEnPagosDisponibles() && (int) ($pago->getAttribute('beca_aplicada_monto') ?? 0) > 0) {
            $becaModel = $pago->beca;
            $becaMonto = max(0, (int) $pago->getAttribute('beca_aplicada_monto'));
            $becaNombre = trim((string) ($becaModel?->nombre ?? 'Beca aplicada'));
            if ($becaModel?->tipo_valor === DescuentoCobro::TIPO_PORCENTAJE) {
                $becaNombre .= ' ('.(int) $becaModel->valor.'%)';
            }
            $descuentoMonto = max(0, $totalReduccion - $becaMonto);
        } elseif ($totalReduccion > 0 && CobrosService::columnasBecasDisponibles() && (bool) ($descuento?->getAttribute('es_beca') ?? false)) {
            $becaMonto = $totalReduccion;
            $becaNombre = $descuentoNombre !== '' ? $descuentoNombre : 'Beca aplicada';
            if ($descuento?->tipo_valor === DescuentoCobro::TIPO_PORCENTAJE) {
                $becaNombre .= ' ('.(int) $descuento->valor.'%)';
            }
            $descuentoMonto = 0;
            $descuentoNombre = '';
        }

        if ($descuentoMonto > 0) {
            if ($descuentoNombre === '') {
                $descuentoNombre = 'Descuento aplicado';
            } elseif ($descuento?->tipo_valor === DescuentoCobro::TIPO_PORCENTAJE) {
                $descuentoNombre .= ' ('.(int) $descuento->valor.'%)';
            }
        }

        $montoPagado = max(0, (int) $pago->monto);

        if ($cobro !== null) {
            $valorOriginal = max(0, (int) $cobro->valor_original);
            $saldoRestante = max(0, (int) $cobro->saldo);
        } elseif ($tarifa !== null) {
            $valorOriginal = max(0, (int) $tarifa->valor);
            $saldoRestante = max(0, $valorOriginal - $descuentoMonto - $montoPagado);
        } else {
            $valorOriginal = $montoPagado + $descuentoMonto;
            $saldoRestante = 0;
        }

        $referencia = trim((string) ($pago->referencia ?? ''));

        $estadoEtiqueta = match ($pago->estado) {
            PagoCobro::ESTADO_APROBADO, null, '' => 'Aprobado',
            default => ucfirst((string) $pago->estado),
        };

        $tipoPagoEtiqueta = $pago->tipo_pago === PagoCobro::TIPO_ABONO
            ? 'Abono parcial'
            : 'Pago total';

        $pdf = Pdf::loadView('pdf.recibo-cobro', [
            'pago' => $pago,
            'fechaPagoTexto' => $pago->fecha_pago?->format('d/m/Y') ?? '—',
            'estadoEtiqueta' => $estadoEtiqueta,
            'estudianteNombre' => $estudianteNombre !== '' ? $estudianteNombre : 'Estudiante',
            'estudianteCorreo' => $estudianteCorreo !== '' ? $estudianteCorreo : '—',
            'estudianteCodigo' => $this->formatearCodigoEstudiante($estudiante),
            'estudianteGruposTexto' => $this->formatearGruposEstudiante($estudiante, (int) $pago->docente_id),
            'docenteNombre' => $docenteNombre !== '' ? $docenteNombre : 'Docente',
            'docenteArea' => $docente?->areaFormateada(),
            'conceptoTexto' => $concepto,
            'tipoPagoEtiqueta' => $tipoPagoEtiqueta,
            'metodoPagoEtiqueta' => CobrosPresentacion::etiquetaMetodoPago((string) $pago->metodo_pago),
            'referenciaTexto' => $referencia !== '' ? $referencia : null,
            'valorOriginalTexto' => CobrosPresentacion::formatearCop($valorOriginal, true),
            'becaMonto' => $becaMonto,
            'becaNombre' => $becaNombre,
            'becaMontoTexto' => '- '.CobrosPresentacion::formatearCop($becaMonto, true),
            'descuentoMonto' => $descuentoMonto,
            'descuentoNombre' => $descuentoNombre,
            'descuentoMontoTexto' => '- '.CobrosPresentacion::formatearCop($descuentoMonto, true),
            'cuotaMatriculaIncluida' => $cobro !== null ? (int) ($cobro->getAttribute('cuota_matricula_incluida') ?? 0) : 0,
            'cuotaMatriculaIncluidaTexto' => CobrosPresentacion::formatearCop($cobro !== null ? (int) ($cobro->getAttribute('cuota_matricula_incluida') ?? 0) : 0, true),
            'montoPagadoTexto' => CobrosPresentacion::formatearCop($montoPagado, true),
            'saldoRestante' => $saldoRestante,
            'saldoRestanteTexto' => CobrosPresentacion::formatearCop($saldoRestante, true),
            'generadoEn' => Carbon::now('America/Bogota')->format('d/m/Y H:i'),
        ])
            ->setPaper('letter', 'portrait')
            ->setOptions([
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'defaultFont' => 'DejaVu Sans',
            ]);

        return $pdf->output();
    }

    public function nombreArchivo(PagoCobro $pago): string
    {
        $numero = trim((string) ($pago->numero_recibo ?? ''));
        $numero = preg_replace('/[^a-zA-Z0-9._-]+/', '-', $numero) ?? '';
        $numero = trim($numero, '.-_');

        if ($numero === '') {
            $id = (int) ($pago->id ?? 0);
            $numero = $id > 0 ? (string) $id : 'pago';
        }

        $numero = substr($numero, 0, 120);

        return "recibo-{$numero}.pdf";
    }

    private function formatearCodigoEstudiante(?Estudiante $estudiante): string
    {
        if ($estudiante === null) {
            return '—';
        }

        return 'EST-'.str_pad((string) ((int) $estudiante->id), 4, '0', STR_PAD_LEFT);
    }

    private function formatearGruposEstudiante(?Estudiante $estudiante, int $docenteId): string
    {
        if ($estudiante === null || $estudiante->grupos->isEmpty()) {
            return 'Sin grupo asignado';
        }

        $grupos = $estudiante->grupos;

        if ($docenteId > 0) {
            $gruposDelDocente = $grupos->filter(
                static fn (Grupo $grupo): bool => (int) $grupo->docente_id === $docenteId
            );

            if ($gruposDelDocente->isNotEmpty()) {
                $grupos = $gruposDelDocente;
            }
        }

        $etiquetas = $grupos
            ->map(static function (Grupo $grupo): string {
                $materia = trim((string) ($grupo->materia?->nombre ?? ''));

                if ($materia !== '') {
                    $sufijo = [];
                    if ($grupo->semestre !== null) {
                        $sufijo[] = 'Sem. '.$grupo->semestre;
                    }
                    if ($grupo->anio !== null) {
                        $sufijo[] = (string) $grupo->anio;
                    }

                    return $sufijo !== []
                        ? $materia.' ('.implode(' · ', $sufijo).')'
                        : $materia;
                }

                return 'Grupo #'.$grupo->id;
            })
            ->unique()
            ->values()
            ->all();

        return $etiquetas !== [] ? implode(', ', $etiquetas) : 'Sin grupo asignado';
    }
}
