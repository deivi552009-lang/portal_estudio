<?php

namespace App\Services;

use App\Models\DescuentoCobro;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\PagoCobro;
use App\Models\Programa;
use App\Models\ProgramaEstudiante;
use App\Models\TarifaCobro;
use App\Support\CobrosPresentacion;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class ReciboCobroPdfService
{
    /**
     * @return array<string, mixed>
     */
    public function prepararDatosVista(PagoCobro $pago): array
    {
        $soportaPrograma = ProgramaService::tablaDisponible();
        $soportaProgramaTarifa = $soportaPrograma && ProgramaService::columnaProgramaEnTarifasDisponible();
        $soportaProgramaGrupo = $soportaPrograma && Grupo::columnaProgramaDisponible();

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

        if ($soportaProgramaTarifa) {
            $relaciones[] = 'tarifa.programa.periodo';
        }

        if ($soportaProgramaGrupo) {
            $relaciones[] = 'estudiante.grupos.programa.periodo';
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
            $becaNombre = $this->formatearEtiquetaBeneficio($becaModel, 'Beca aplicada');
            $descuentoMonto = max(0, $totalReduccion - $becaMonto);
        } elseif ($totalReduccion > 0 && CobrosService::columnasBecasDisponibles() && (bool) ($descuento?->getAttribute('es_beca') ?? false)) {
            $becaMonto = $totalReduccion;
            $becaNombre = $this->formatearEtiquetaBeneficio($descuento, 'Beca aplicada');
            $descuentoMonto = 0;
            $descuentoNombre = '';
        }

        if ($descuentoMonto > 0) {
            $descuentoNombre = $this->formatearEtiquetaBeneficio($descuento, 'Descuento aplicado');
        }

        $totalDescontado = $becaMonto + $descuentoMonto;
        $montoPagado = max(0, (int) $pago->monto);

        if ($cobro !== null) {
            $valorOriginal = max(0, (int) $cobro->valor_original);
            $saldoRestante = max(0, (int) $cobro->saldo);
        } elseif ($tarifa !== null) {
            $valorOriginal = max(0, (int) $tarifa->valor);
            $saldoRestante = max(0, $valorOriginal - $totalDescontado - $montoPagado);
        } else {
            $valorOriginal = $montoPagado + $totalDescontado;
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

        $esPagoMatricula = $tarifa !== null && (string) $tarifa->tipo === TarifaCobro::TIPO_MATRICULA;
        $mostrarAsignaturas = ! $esPagoMatricula;

        $datosPrograma = $this->resolverDatosProgramaPago($pago, $estudiante, $tarifa);
        $periodoFiltroId = $this->resolverPeriodoIdParaAsignaturas($tarifa, $datosPrograma['periodo_id']);

        $cuotaMatriculaIncluida = $cobro !== null ? (int) ($cobro->getAttribute('cuota_matricula_incluida') ?? 0) : 0;

        return [
            'pago' => $pago,
            'fechaPagoTexto' => $pago->fecha_pago?->format('d/m/Y') ?? '—',
            'estadoEtiqueta' => $estadoEtiqueta,
            'estudianteNombre' => $estudianteNombre !== '' ? $estudianteNombre : 'Estudiante',
            'estudianteCorreo' => $estudianteCorreo !== '' ? $estudianteCorreo : '—',
            'estudianteCodigo' => $this->formatearCodigoEstudiante($estudiante),
            'esPagoMatricula' => $esPagoMatricula,
            'mostrarAsignaturas' => $mostrarAsignaturas,
            'estudianteAsignaturasTexto' => $mostrarAsignaturas
                ? $this->formatearAsignaturasEstudiante($estudiante, (int) $pago->docente_id, $periodoFiltroId)
                : null,
            'programaNombre' => $datosPrograma['nombre'],
            'programaDuracionTexto' => $datosPrograma['duracion'],
            'programaNivelTexto' => $datosPrograma['nivel'],
            'programaModalidadTexto' => $datosPrograma['modalidad'],
            'docenteNombre' => $docenteNombre !== '' ? $docenteNombre : 'Docente',
            'docenteArea' => $docente?->areaFormateada(),
            'conceptoTexto' => $concepto,
            'tipoPagoEtiqueta' => $tipoPagoEtiqueta,
            'metodoPagoEtiqueta' => CobrosPresentacion::etiquetaMetodoPago((string) $pago->metodo_pago),
            'referenciaTexto' => $referencia !== '' ? $referencia : null,
            'valorOriginalTexto' => CobrosPresentacion::formatearCop($valorOriginal, true),
            'becaAplicada' => $becaMonto > 0,
            'becaMonto' => $becaMonto,
            'becaNombre' => $becaNombre,
            'becaMontoTexto' => '- '.CobrosPresentacion::formatearCop($becaMonto, true),
            'descuentoAplicado' => $descuentoMonto > 0,
            'descuentoMonto' => $descuentoMonto,
            'descuentoNombre' => $descuentoNombre,
            'descuentoMontoTexto' => '- '.CobrosPresentacion::formatearCop($descuentoMonto, true),
            'totalDescontado' => $totalDescontado,
            'totalDescontadoTexto' => '- '.CobrosPresentacion::formatearCop($totalDescontado, true),
            'cuotaMatriculaIncluida' => $cuotaMatriculaIncluida,
            'cuotaMatriculaIncluidaTexto' => CobrosPresentacion::formatearCop($cuotaMatriculaIncluida, true),
            'montoPagado' => $montoPagado,
            'montoPagadoTexto' => CobrosPresentacion::formatearCop($montoPagado, true),
            'montoPagadoLetras' => CobrosPresentacion::montoEnLetras($montoPagado),
            'saldoRestante' => $saldoRestante,
            'saldoRestanteTexto' => CobrosPresentacion::formatearCop($saldoRestante, true),
            'generadoEn' => Carbon::now('America/Bogota')->format('d/m/Y H:i'),
        ];
    }

    public function renderizarBytes(PagoCobro $pago): string
    {
        $datos = $this->prepararDatosVista($pago);

        $pdf = Pdf::loadView('pdf.recibo-cobro', $datos)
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

    private function formatearEtiquetaBeneficio(?DescuentoCobro $beneficio, string $fallback): string
    {
        if ($beneficio === null) {
            return $fallback;
        }

        $nombre = trim((string) ($beneficio->nombre ?? ''));
        if ($nombre === '') {
            $nombre = $fallback;
        }

        if ($beneficio->tipo_valor === DescuentoCobro::TIPO_PORCENTAJE) {
            return $nombre.' ('.(int) $beneficio->valor.'%)';
        }

        if ((int) $beneficio->valor > 0) {
            return $nombre.' ('.CobrosPresentacion::formatearCop((int) $beneficio->valor).' fijo)';
        }

        return $nombre;
    }

    /**
     * @return array{nombre: ?string, duracion: ?string, nivel: ?string, modalidad: ?string, periodo_id: ?int}
     */
    private function resolverDatosProgramaPago(PagoCobro $pago, ?Estudiante $estudiante, ?TarifaCobro $tarifa): array
    {
        $vacio = [
            'nombre' => null,
            'duracion' => null,
            'nivel' => null,
            'modalidad' => null,
            'periodo_id' => null,
        ];

        $docenteId = (int) $pago->docente_id;
        $estudianteId = (int) $pago->estudiante_id;
        $tarifaProgramaId = ($tarifa !== null && ProgramaService::columnaProgramaEnTarifasDisponible() && $tarifa->programa_id !== null)
            ? (int) $tarifa->programa_id
            : null;
        $tarifaPeriodoId = ($tarifa !== null && CobrosService::columnasPeriodoYAlertaMesSiguienteDisponibles() && $tarifa->periodo_id !== null)
            ? (int) $tarifa->periodo_id
            : null;

        $inscripcion = null;
        if (ProgramaService::tablaProgramaEstudiantesDisponible() && $docenteId > 0 && $estudianteId > 0) {
            $inscripciones = ProgramaEstudiante::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->with('programa.periodo')
                ->orderByDesc('matriculado_at')
                ->orderByDesc('id')
                ->get();

            if ($inscripciones->isNotEmpty()) {
                if ($tarifaProgramaId !== null) {
                    $inscripcion = $inscripciones->firstWhere('programa_id', $tarifaProgramaId);
                }

                if ($inscripcion === null && $tarifaPeriodoId !== null) {
                    $inscripcion = $inscripciones->firstWhere('periodo_id', $tarifaPeriodoId);
                }

                $inscripcion ??= $inscripciones->first();
            }
        }

        if ($inscripcion instanceof ProgramaEstudiante && $inscripcion->programa instanceof Programa) {
            $programa = $inscripcion->programa;
            $nivel = null;

            if ($programa->usaDuracionCiclos() && $inscripcion->ciclo_cursando !== null && (int) $inscripcion->ciclo_cursando > 0) {
                $unidad = (string) ($programa->periodo?->unidadDuracionSingular() ?? 'Ciclo');
                $durTotal = (ProgramaService::columnaDuracionCiclosDisponible() && $programa->duracion_ciclos !== null)
                    ? (int) $programa->duracion_ciclos
                    : null;
                $nivel = $durTotal !== null
                    ? "{$unidad} {$inscripcion->ciclo_cursando} de {$durTotal}"
                    : "{$unidad} {$inscripcion->ciclo_cursando}";
            }

            return [
                'nombre' => (string) $programa->nombre,
                'duracion' => $programa->etiquetaDuracion(),
                'nivel' => $nivel,
                'modalidad' => $programa->etiquetaModalidad(),
                'periodo_id' => $inscripcion->periodo_id !== null ? (int) $inscripcion->periodo_id : ($programa->periodo_id !== null ? (int) $programa->periodo_id : null),
            ];
        }

        $programaFallback = null;
        if ($tarifa !== null && ProgramaService::columnaProgramaEnTarifasDisponible() && $tarifa->relationLoaded('programa') && $tarifa->programa instanceof Programa) {
            $programaFallback = $tarifa->programa;
        } elseif ($estudiante !== null && Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible()) {
            $grupoConProg = $estudiante->grupos->first(
                static fn (Grupo $g): bool => (int) $g->docente_id === $docenteId
                    && $g->relationLoaded('programa')
                    && $g->programa instanceof Programa
            );
            $programaFallback = $grupoConProg?->programa;
        }

        if ($programaFallback instanceof Programa) {
            return [
                'nombre' => (string) $programaFallback->nombre,
                'duracion' => $programaFallback->etiquetaDuracion(),
                'nivel' => null,
                'modalidad' => $programaFallback->etiquetaModalidad(),
                'periodo_id' => $programaFallback->periodo_id !== null ? (int) $programaFallback->periodo_id : null,
            ];
        }

        return $vacio;
    }

    private function resolverPeriodoIdParaAsignaturas(?TarifaCobro $tarifa, ?int $programaPeriodoId): ?int
    {
        if ($tarifa !== null && CobrosService::columnasPeriodoYAlertaMesSiguienteDisponibles() && $tarifa->periodo_id !== null) {
            return (int) $tarifa->periodo_id;
        }

        return $programaPeriodoId;
    }

    private function formatearCodigoEstudiante(?Estudiante $estudiante): string
    {
        if ($estudiante === null) {
            return '—';
        }

        return 'EST-'.str_pad((string) ((int) $estudiante->id), 4, '0', STR_PAD_LEFT);
    }

    private function formatearAsignaturasEstudiante(?Estudiante $estudiante, int $docenteId, ?int $periodoId): string
    {
        if ($estudiante === null || $estudiante->grupos->isEmpty()) {
            return 'Sin asignaturas asignadas';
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

        if ($periodoId !== null && Grupo::columnaPeriodoDisponible()) {
            $gruposDelPeriodo = $grupos->filter(
                static fn (Grupo $grupo): bool => (int) ($grupo->periodo_id ?? 0) === $periodoId
            );

            if ($gruposDelPeriodo->isNotEmpty()) {
                $grupos = $gruposDelPeriodo;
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

                return 'Asignatura #'.$grupo->id;
            })
            ->unique()
            ->values()
            ->all();

        return $etiquetas !== [] ? implode(', ', $etiquetas) : 'Sin asignaturas asignadas';
    }
}
