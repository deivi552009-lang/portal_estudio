<?php

namespace App\Livewire\Docente;

use App\Livewire\Docente\Concerns\ConFiltroPeriodoDocente;
use App\Models\CobroEstudiante;
use App\Models\DescuentoCobro;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\PagoCobro;
use App\Models\TarifaCobro;
use App\Services\CobrosService;
use App\Services\ReciboCobroPdfService;
use App\Support\CobrosPresentacion;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class CobrosPagos extends Component
{
    use ConFiltroPeriodoDocente;
    use WithFileUploads;

    #[Locked]
    public bool $tablasDisponibles = true;

    #[Locked]
    public bool $moduloActivo = false;

    /**
     * @var array{dia_cobro_mensual: int, interes_mora_porcentaje: float|int, dias_gracia_mora: int}
     */
    #[Locked]
    public array $reglaCobro = [
        'dia_cobro_mensual' => 1,
        'interes_mora_porcentaje' => 0,
        'dias_gracia_mora' => 5,
    ];

    /**
     * @var array<string, int>
     */
    #[Locked]
    public array $kpis = [
        'recaudado_total' => 0,
        'por_recaudar' => 0,
        'pagos_recibidos_count' => 0,
        'porcentaje_recaudo' => 0,
        'estudiantes_en_mora' => 0,
        'estudiantes_al_dia' => 0,
        'total_estudiantes' => 0,
        'porcentaje_al_dia' => 0,
    ];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $gruposOpciones = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $periodosActivos = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $programasActivos = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $estudiantesOpciones = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $tarifas = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $descuentos = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $cobros = [];

    /**
     * @var array<string, mixed>|null
     */
    #[Locked]
    public ?array $resumenEstudiantePago = null;

    /**
     * @var array<string, mixed>|null
     */
    #[Locked]
    public ?array $descuentoActivoPago = null;

    /**
     * @var array<string, mixed>|null
     */
    #[Locked]
    public ?array $becaActivaPago = null;

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $descuentosDisponiblesPago = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $becasEstudiantePago = [];

    /**
     * @var array<string, mixed>|null
     */
    #[Locked]
    public ?array $reciboPreview = null;

    #[Locked]
    public ?int $reciboEmitidoId = null;

    // Filtros y paginación en memoria
    public string $busqueda = '';

    public string $filtroConcepto = 'todos';

    public string $filtroEstado = 'todos';

    public int $paginaActual = 1;

    public int $porPagina = 5;

    // Modal Tarifa / Concepto
    public bool $modalTarifaAbierto = false;

    #[Locked]
    public ?int $tarifaEditandoId = null;

    public string $tarifaTipo = TarifaCobro::TIPO_MENSUALIDAD;

    public string $tarifaPeriodoId = '';

    public bool $tarifaIniciarAlertasMesSiguiente = true;

    public string $tarifaNombre = '';

    public string $tarifaValor = '';

    public string $tarifaAlcance = TarifaCobro::ALCANCE_TODOS_GRUPOS;

    public string $tarifaGrupoId = '';

    public string $tarifaProgramaId = '';

    public string $tarifaOrigenId = '';

    public string $tarifaFechaInicioPagos = '';

    public string $tarifaFechaLimite = '';

    public string $tarifaDiaLimitePago = '5';

    public bool $tarifaPagoACuotas = false;

    public string $tarifaFrecuenciaCobro = TarifaCobro::FRECUENCIA_QUINCENAL;

    public string $tarifaNumeroCuotas = '2';

    public string $tarifaMontoCuota = '';

    public bool $tarifaMontoCuotaEditadoManual = false;

    public bool $tarifaPermitirAbonos = true;

    public string $tarifaAbonoMinimo = '';

    public bool $tarifaExigirMatriculaPagada = false;

    public bool $tarifaRecordatorioAutomatico = true;

    public bool $tarifaRequerirPazSalvo = false;

    public string $tarifaDescripcion = '';

    public bool $tarifaActiva = true;

    #[Locked]
    public ?int $tarifaEliminarId = null;

    #[Locked]
    public ?int $pagoEliminarId = null;

    #[Locked]
    public string $pagoEliminarResumen = '';

    #[Locked]
    public ?int $pagoEliminarEstudianteId = null;

    // Modal Detalles de pago (consolidado por estudiante)
    public bool $modalDetallesPagoAbierto = false;

    /**
     * @var array<string, mixed>|null
     */
    #[Locked]
    public ?array $detallesPagoEstudiante = null;

    // Modal Regla global de cobro
    public bool $modalReglaAbierto = false;

    public int $reglaDiaCobroMensual = 1;

    public string $reglaInteresMora = '0';

    public int $reglaDiasGraciaMora = 5;

    // Modal Descuentos y Becas
    public bool $modalDescuentosAbierto = false;

    public string $modalDescuentosTab = 'descuentos';

    public string $descEstudianteId = '';

    public string $descBuscarEstudiante = '';

    #[Locked]
    public ?int $descuentoEditandoId = null;

    public string $descNombre = '';

    public string $descTarifaId = '';

    public string $descTipoValor = DescuentoCobro::TIPO_PORCENTAJE;

    public string $descValor = '10';

    public string $descFechaInicio = '';

    public string $descFechaFin = '';

    public bool $descEnviarAlerta = true;

    public string $descAlertaAlcance = DescuentoCobro::ALERTA_TODOS;

    /**
     * @var array<int, string|int>
     */
    public array $descAlertaGrupoIds = [];

    public string $descDescripcion = '';

    public bool $descActivo = true;

    // Modal Registrar Pago Manual
    public bool $modalPagoAbierto = false;

    public string $pagoBuscarEstudiante = '';

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $estudiantesBusquedaExternosPago = [];

    public ?int $pagoEstudianteId = null;

    public string $pagoConceptoKey = '';

    public string $pagoProgramaId = '';

    public string $pagoCicloCursando = '';

    public bool $aplicarDescuento = false;

    public bool $aplicarBeca = false;

    public bool $distribuirSaldoMensualidades = false;

    public bool $financiarAMesesPago = false;

    public string $pagoTipo = PagoCobro::TIPO_TOTAL;

    public string $pagoMonto = '';

    public string $pagoFecha = '';

    public string $pagoMetodo = PagoCobro::METODO_NEQUI_DAVIPLATA;

    public string $pagoReferencia = '';

    public $pagoSoporte = null;

    #[Locked]
    public int $pagoSoporteInputKey = 0;

    public bool $pagoEnviarRecibo = true;

    // Modal Vista Previa / Recibo Emitido
    public bool $modalReciboAbierto = false;

    private ?Docente $docenteCache = null;

    public function mount(CobrosService $service): void
    {
        $this->docente();
        $this->inicializarFiltroPeriodo();
        $this->pagoFecha = $this->fechaHoyBogota();
        $this->tablasDisponibles = CobrosService::tablasDisponibles();

        if (! $this->tablasDisponibles) {
            return;
        }

        $this->cargarDatos($service);

        $pagarEstudiante = (int) request()->query('pagar_estudiante', 0);
        $pagarCobro = (int) request()->query('cobro', 0);

        if ($pagarEstudiante > 0 && $this->moduloActivo) {
            $this->abrirModalPago($pagarEstudiante, $pagarCobro > 0 ? $pagarCobro : null);
        }
    }

    protected function alCambiarPeriodoFiltro(): void
    {
        $this->modalTarifaAbierto = false;
        $this->modalDescuentosAbierto = false;
        $this->modalPagoAbierto = false;
        $this->modalReciboAbierto = false;
        $this->modalReglaAbierto = false;
        $this->modalDetallesPagoAbierto = false;
        $this->tarifaEditandoId = null;
        $this->tarifaEliminarId = null;
        $this->descuentoEditandoId = null;
        $this->pagoEliminarId = null;
        $this->pagoEliminarResumen = '';
        $this->pagoEliminarEstudianteId = null;
        $this->detallesPagoEstudiante = null;
        $this->resumenEstudiantePago = null;
        $this->reciboPreview = null;
        $this->reciboEmitidoId = null;
        $this->pagoEstudianteId = null;
        $this->pagoConceptoKey = '';
        $this->pagoProgramaId = '';
        $this->pagoCicloCursando = '';
        $this->estudiantesBusquedaExternosPago = [];
        $this->pagoSoporte = null;
        $this->paginaActual = 1;
        $this->resetValidation();

        if ($this->tablasDisponibles) {
            $this->cargarDatos(app(CobrosService::class));
            $this->despacharBadgeMora();
        }
    }

    public function updatedBusqueda(): void
    {
        $this->paginaActual = 1;
    }

    public function updatedFiltroConcepto(): void
    {
        $this->paginaActual = 1;
    }

    public function updatedFiltroEstado(): void
    {
        $this->paginaActual = 1;
    }

    public function irAPagina(int $pagina): void
    {
        $totalPaginas = $this->calcularTotalPaginas($this->filtrarCobrosEnMemoria());
        $this->paginaActual = max(1, min($totalPaginas, $pagina));
    }

    public function paginaAnterior(): void
    {
        $this->irAPagina($this->paginaActual - 1);
    }

    public function paginaSiguiente(): void
    {
        $this->irAPagina($this->paginaActual + 1);
    }

    public function limpiarFiltros(): void
    {
        $this->busqueda = '';
        $this->filtroConcepto = 'todos';
        $this->filtroEstado = 'todos';
        $this->paginaActual = 1;
    }

    public function alternarModuloActivo(CobrosService $service): void
    {
        if (! $this->tablasDisponibles) {
            session()->flash('error_cobros', 'Las tablas del módulo de cobros aún no están disponibles en la base de datos.');

            return;
        }

        $nuevoEstado = ! $this->moduloActivo;

        try {
            $service->alternarModuloActivo($this->docente(), $nuevoEstado);
            $this->cargarDatos($service);
            $this->despacharBadgeMora();

            if ($nuevoEstado) {
                $mensaje = $this->tarifas === []
                    ? 'Módulo Cobros y Pagos activado. Configura al menos una tarifa o concepto para comenzar a generar cobros.'
                    : 'Módulo Cobros y Pagos activado. Los cobros aplicables se han sincronizado correctamente.';
            } else {
                $mensaje = 'Módulo Cobros y Pagos desactivado. No se generarán nuevos cobros ni se habilitará el registro manual de pagos.';
            }

            session()->flash('mensaje_cobros', $mensaje);
        } catch (ValidationException $e) {
            session()->flash('error_cobros', collect($e->errors())->flatten()->first() ?? 'No fue posible actualizar el estado del módulo.');
        }
    }

    // -------------------------------------------------------------------------
    // Modal Tarifa / Concepto
    // -------------------------------------------------------------------------

    public function abrirModalTarifa(?int $tarifaId = null): void
    {
        if (! $this->tablasDisponibles) {
            session()->flash('error_cobros', 'Las tablas del módulo de cobros aún no están disponibles.');

            return;
        }

        if (! $this->asegurarPeriodoEditable()) {
            session()->flash('error_cobros', 'Período cerrado: no puedes crear ni editar tarifas en este período.');

            return;
        }

        $this->resetValidation();
        $this->tarifaEditandoId = null;
        $this->tarifaMontoCuotaEditadoManual = false;

        if ($tarifaId !== null) {
            $encontrada = $this->buscarTarifaPorId($tarifaId);

            if ($encontrada === null) {
                session()->flash('error_cobros', 'La tarifa indicada no existe o no está disponible.');

                return;
            }

            $this->tarifaEditandoId = (int) $encontrada['id'];
            $this->tarifaTipo = (string) ($encontrada['tipo'] ?? TarifaCobro::TIPO_MENSUALIDAD);
            $this->tarifaPeriodoId = ($encontrada['periodo_id'] ?? null) !== null ? (string) $encontrada['periodo_id'] : '';
            $this->tarifaIniciarAlertasMesSiguiente = (bool) ($encontrada['iniciar_alertas_mes_siguiente'] ?? true);
            $this->tarifaNombre = (string) ($encontrada['nombre'] ?? '');
            $this->tarifaValor = (string) ((int) ($encontrada['valor'] ?? 0));
            $this->tarifaAlcance = (string) ($encontrada['alcance'] ?? TarifaCobro::ALCANCE_TODOS_GRUPOS);
            $this->tarifaGrupoId = $encontrada['grupo_id'] !== null ? (string) $encontrada['grupo_id'] : '';
            $this->tarifaProgramaId = ($encontrada['programa_id'] ?? null) !== null ? (string) $encontrada['programa_id'] : '';
            $this->tarifaOrigenId = $encontrada['tarifa_origen_id'] !== null ? (string) $encontrada['tarifa_origen_id'] : '';
            $this->tarifaFechaInicioPagos = (string) ($encontrada['fecha_inicio_pagos'] ?? '');
            $this->tarifaFechaLimite = (string) ($encontrada['fecha_limite'] ?? '');
            $this->tarifaDiaLimitePago = $encontrada['dia_limite_pago'] !== null ? (string) $encontrada['dia_limite_pago'] : '5';
            $this->tarifaPagoACuotas = (bool) ($encontrada['pago_a_cuotas'] ?? false);
            $this->tarifaFrecuenciaCobro = (string) ($encontrada['frecuencia_cobro'] ?: TarifaCobro::FRECUENCIA_QUINCENAL);
            $this->tarifaNumeroCuotas = $encontrada['numero_cuotas'] !== null ? (string) $encontrada['numero_cuotas'] : '2';
            $this->tarifaMontoCuota = $encontrada['monto_cuota'] !== null ? (string) $encontrada['monto_cuota'] : '';

            $valorEntero = $this->limpiarEnteroCop($this->tarifaValor);
            $cuotasEntero = max(2, min(12, (int) $this->tarifaNumeroCuotas));
            $autoMonto = $valorEntero > 0 ? (int) round($valorEntero / $cuotasEntero) : 0;
            $this->tarifaMontoCuotaEditadoManual = $this->tarifaPagoACuotas
                && $this->limpiarEnteroCop($this->tarifaMontoCuota) > 0
                && $this->limpiarEnteroCop($this->tarifaMontoCuota) !== $autoMonto;

            $this->tarifaPermitirAbonos = (bool) ($encontrada['permitir_abonos'] ?? true);
            $this->tarifaAbonoMinimo = $encontrada['abono_minimo'] !== null ? (string) $encontrada['abono_minimo'] : '';
            $this->tarifaExigirMatriculaPagada = (bool) ($encontrada['exigir_matricula_pagada'] ?? false);
            $this->tarifaRecordatorioAutomatico = (bool) ($encontrada['recordatorio_automatico'] ?? true);
            $this->tarifaRequerirPazSalvo = (bool) ($encontrada['requerir_paz_salvo'] ?? false);
            $this->tarifaDescripcion = (string) ($encontrada['descripcion'] ?? '');
            $this->tarifaActiva = (bool) ($encontrada['activa'] ?? true);
        } else {
            $this->tarifaTipo = TarifaCobro::TIPO_MENSUALIDAD;
            $this->tarifaPeriodoId = '';
            $this->tarifaIniciarAlertasMesSiguiente = true;
            $this->tarifaNombre = '';
            $this->tarifaValor = '';
            $this->tarifaAlcance = TarifaCobro::ALCANCE_TODOS_GRUPOS;
            $this->tarifaGrupoId = '';
            $this->tarifaProgramaId = '';
            $this->tarifaOrigenId = '';
            $this->tarifaFechaInicioPagos = '';
            $this->tarifaFechaLimite = '';
            $this->tarifaDiaLimitePago = '5';
            $this->tarifaPagoACuotas = false;
            $this->tarifaFrecuenciaCobro = TarifaCobro::FRECUENCIA_QUINCENAL;
            $this->tarifaNumeroCuotas = '5';
            $this->tarifaMontoCuota = '';
            $this->tarifaPermitirAbonos = true;
            $this->tarifaAbonoMinimo = '';
            $this->tarifaExigirMatriculaPagada = false;
            $this->tarifaRecordatorioAutomatico = true;
            $this->tarifaRequerirPazSalvo = false;
            $this->tarifaDescripcion = '';
            $this->tarifaActiva = true;

            if (count($this->periodosActivos) === 1 && $this->tipoTarifaUsaPeriodo($this->tarifaTipo)) {
                $this->tarifaPeriodoId = (string) $this->periodosActivos[0]['id'];
                $this->aplicarFechasDesdePeriodoSeleccionado(true);
            }
        }

        $this->modalTarifaAbierto = true;
    }

    public function cerrarModalTarifa(): void
    {
        $this->modalTarifaAbierto = false;
        $this->resetValidation();
    }

    public function seleccionarTipoTarifa(string $tipo): void
    {
        if (! in_array($tipo, TarifaCobro::TIPOS, true)) {
            return;
        }

        $this->tarifaTipo = $tipo;
        $this->tarifaOrigenId = '';
        $this->tarifaFechaInicioPagos = '';
        $this->tarifaMontoCuotaEditadoManual = false;
        $this->resetValidation();

        match ($tipo) {
            TarifaCobro::TIPO_DIPLOMADO => (function (): void {
                $this->tarifaAlcance = TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION;
                $this->tarifaPagoACuotas = true;
                $this->tarifaFrecuenciaCobro = TarifaCobro::FRECUENCIA_QUINCENAL;
                $this->tarifaNumeroCuotas = '2';
                $this->tarifaExigirMatriculaPagada = false;
                $this->tarifaRequerirPazSalvo = false;
                $this->tarifaPermitirAbonos = true;
                $this->recalcularMontoCuotaAuto();
            })(),
            TarifaCobro::TIPO_OTRO => (function (): void {
                $this->tarifaAlcance = TarifaCobro::ALCANCE_SOLICITUD_INDIVIDUAL;
                $this->tarifaPagoACuotas = false;
                $this->tarifaFrecuenciaCobro = TarifaCobro::FRECUENCIA_QUINCENAL;
                $this->tarifaNumeroCuotas = '2';
                $this->tarifaMontoCuota = '';
                $this->tarifaExigirMatriculaPagada = false;
                $this->tarifaRequerirPazSalvo = false;
                $this->tarifaPermitirAbonos = true;
            })(),
            TarifaCobro::TIPO_MENSUALIDAD => (function (): void {
                $this->tarifaAlcance = TarifaCobro::ALCANCE_TODOS_GRUPOS;
                $this->tarifaValor = '';
                $this->tarifaDiaLimitePago = '5';
                $this->tarifaPagoACuotas = false;
                $this->tarifaNumeroCuotas = '5';
                $this->tarifaMontoCuota = '';
                $this->tarifaExigirMatriculaPagada = false;
                $this->tarifaRequerirPazSalvo = false;
                $this->tarifaPermitirAbonos = true;
            })(),
            TarifaCobro::TIPO_MATRICULA => (function (): void {
                $this->tarifaAlcance = TarifaCobro::ALCANCE_TODOS_GRUPOS;
                $this->tarifaPagoACuotas = false;
                $this->tarifaMontoCuota = '';
                $this->tarifaPermitirAbonos = true;
                $this->tarifaExigirMatriculaPagada = false;
                $this->tarifaRequerirPazSalvo = false;
            })(),
            TarifaCobro::TIPO_PAGO_CONTADO => (function (): void {
                $this->tarifaAlcance = TarifaCobro::ALCANCE_TODOS_GRUPOS;
                $this->tarifaPagoACuotas = false;
                $this->tarifaMontoCuota = '';
                $this->tarifaExigirMatriculaPagada = false;
                $this->tarifaRequerirPazSalvo = false;
            })(),
            TarifaCobro::TIPO_DERECHOS_GRADO => (function (): void {
                $this->tarifaAlcance = TarifaCobro::ALCANCE_TODOS_GRUPOS;
                $this->tarifaPagoACuotas = false;
                $this->tarifaFrecuenciaCobro = TarifaCobro::FRECUENCIA_MENSUAL;
                $this->tarifaNumeroCuotas = '2';
                $this->tarifaMontoCuota = '';
                $this->tarifaExigirMatriculaPagada = false;
                $this->tarifaRequerirPazSalvo = true;
                $this->tarifaPermitirAbonos = true;
            })(),
            default => null,
        };

        if ($this->tipoTarifaUsaPeriodo($tipo)) {
            if ($this->tarifaPeriodoId === '' && count($this->periodosActivos) === 1) {
                $this->tarifaPeriodoId = (string) $this->periodosActivos[0]['id'];
            }

            if ($tipo === TarifaCobro::TIPO_MATRICULA || $tipo === TarifaCobro::TIPO_PAGO_CONTADO) {
                $this->aplicarFechasDesdePeriodoSeleccionado(true);
            }

            if ($tipo === TarifaCobro::TIPO_MENSUALIDAD) {
                $this->tarifaIniciarAlertasMesSiguiente = true;
            }
        } else {
            $this->tarifaPeriodoId = '';
            $this->tarifaIniciarAlertasMesSiguiente = false;
        }
    }

    public function updatedTarifaPeriodoId(): void
    {
        $this->aplicarFechasDesdePeriodoSeleccionado(true);
    }

    public function updatedTarifaValor(): void
    {
        $this->recalcularMontoCuotaAuto();
    }

    public function updatedTarifaProgramaId(): void
    {
        if ($this->tarifaProgramaId === '') {
            if ($this->tarifaAlcance === TarifaCobro::ALCANCE_PROGRAMA) {
                $this->tarifaAlcance = TarifaCobro::ALCANCE_TODOS_GRUPOS;
            }

            return;
        }

        $programa = collect($this->programasActivos)->firstWhere('id', (int) $this->tarifaProgramaId);
        if (! is_array($programa)) {
            return;
        }

        if (($programa['periodo_id'] ?? null) !== null && $this->tipoTarifaUsaPeriodo($this->tarifaTipo)) {
            $this->tarifaPeriodoId = (string) $programa['periodo_id'];
            $this->aplicarFechasDesdePeriodoSeleccionado(true);
        }

        if ($this->tarifaTipo !== TarifaCobro::TIPO_MENSUALIDAD && (int) ($programa['valor_cop'] ?? 0) > 0) {
            $this->tarifaValor = (string) ((int) $programa['valor_cop']);
            $this->recalcularMontoCuotaAuto();
        }

        if (trim($this->tarifaNombre) === '') {
            $this->tarifaNombre = (string) ($programa['nombre'] ?? '');
        }

        $this->tarifaAlcance = TarifaCobro::ALCANCE_PROGRAMA;
    }

    public function updatedTarifaOrigenId(): void
    {
        if ($this->tarifaOrigenId !== '' && $this->tarifaPeriodoId === '') {
            $base = $this->buscarTarifaPorId((int) $this->tarifaOrigenId);

            if ($base !== null && ($base['periodo_id'] ?? null) !== null) {
                $this->tarifaPeriodoId = (string) $base['periodo_id'];
            }
        }

        $this->recalcularValorMensualidadDesdeOrigen();
    }

    public function updatedTarifaNumeroCuotas(): void
    {
        if ($this->tarifaTipo === TarifaCobro::TIPO_MENSUALIDAD) {
            $this->recalcularValorMensualidadDesdeOrigen();

            return;
        }

        $this->recalcularMontoCuotaAuto();
    }

    public function updatedTarifaPagoACuotas(bool $activo): void
    {
        if ($activo) {
            if (! in_array($this->tarifaFrecuenciaCobro, TarifaCobro::FRECUENCIAS, true)) {
                $this->tarifaFrecuenciaCobro = TarifaCobro::FRECUENCIA_QUINCENAL;
            }

            if ((int) $this->tarifaNumeroCuotas < 2 || (int) $this->tarifaNumeroCuotas > 12) {
                $this->tarifaNumeroCuotas = '2';
            }

            $this->recalcularMontoCuotaAuto();
        } else {
            $this->tarifaMontoCuota = '';
            $this->tarifaMontoCuotaEditadoManual = false;
        }
    }

    public function updatedTarifaMontoCuota(): void
    {
        $this->tarifaMontoCuotaEditadoManual = true;
    }

    public function restablecerMontoCuotaAutomatico(): void
    {
        $this->tarifaMontoCuotaEditadoManual = false;
        $this->recalcularMontoCuotaAuto(true);
    }

    public function guardarTarifa(CobrosService $service): void
    {
        $this->resetValidation();

        if (! $this->asegurarPeriodoEditable(null, 'tarifaGeneral')) {
            session()->flash('error_cobros', 'Período cerrado: no puedes crear ni editar tarifas en este período.');

            return;
        }

        $esMatricula = $this->tarifaTipo === TarifaCobro::TIPO_MATRICULA;
        $esMensualidad = $this->tarifaTipo === TarifaCobro::TIPO_MENSUALIDAD;
        $esPagoContado = $this->tarifaTipo === TarifaCobro::TIPO_PAGO_CONTADO;
        $usaCuotas = ! $esMatricula && ! $esMensualidad && ! $esPagoContado && $this->tarifaPagoACuotas;

        if ($esMensualidad) {
            if ($this->tarifaOrigenId === '') {
                $this->addError('tarifaOrigenId', 'Selecciona el concepto base para calcular la mensualidad.');

                return;
            }

            $this->recalcularValorMensualidadDesdeOrigen();
        }

        $valor = $this->limpiarEnteroCopONull($this->tarifaValor);
        $numeroCuotas = $this->tarifaNumeroCuotas !== '' ? (int) $this->tarifaNumeroCuotas : null;
        $montoCuota = $usaCuotas ? $this->limpiarEnteroCopONull($this->tarifaMontoCuota) : null;

        if ($usaCuotas && ($montoCuota === null || $montoCuota <= 0) && $valor !== null && $numeroCuotas !== null && $numeroCuotas >= 2) {
            $montoCuota = (int) round($valor / $numeroCuotas);
        }

        $payload = [
            'tipo' => $this->tarifaTipo,
            'periodo_id' => ($this->tipoTarifaUsaPeriodo($this->tarifaTipo) && $this->tarifaPeriodoId !== '')
                ? (int) $this->tarifaPeriodoId
                : null,
            'iniciar_alertas_mes_siguiente' => $esMensualidad ? $this->tarifaIniciarAlertasMesSiguiente : false,
            'nombre' => trim($this->tarifaNombre),
            'valor' => $valor,
            'tarifa_origen_id' => $esMensualidad && $this->tarifaOrigenId !== '' ? (int) $this->tarifaOrigenId : null,
            'alcance' => $this->tarifaAlcance,
            'grupo_id' => $this->tarifaAlcance === TarifaCobro::ALCANCE_GRUPO_ESPECIFICO
                ? ($this->tarifaGrupoId !== '' ? (int) $this->tarifaGrupoId : null)
                : null,
            'programa_id' => $this->tarifaProgramaId !== '' ? (int) $this->tarifaProgramaId : null,
            'fecha_inicio_pagos' => (! $esMensualidad && $this->tarifaFechaInicioPagos !== '') ? $this->tarifaFechaInicioPagos : null,
            'fecha_limite' => (! $esMensualidad && $this->tarifaFechaLimite !== '') ? $this->tarifaFechaLimite : null,
            'dia_limite_pago' => $esMensualidad
                ? ($this->tarifaDiaLimitePago !== '' ? (int) $this->tarifaDiaLimitePago : null)
                : null,
            'pago_a_cuotas' => $usaCuotas,
            'frecuencia_cobro' => $usaCuotas ? $this->tarifaFrecuenciaCobro : null,
            'numero_cuotas' => ($usaCuotas || $esMensualidad) ? $numeroCuotas : null,
            'monto_cuota' => $usaCuotas ? $montoCuota : null,
            'permitir_abonos' => $this->tarifaPermitirAbonos,
            'abono_minimo' => ($this->tarifaTipo === TarifaCobro::TIPO_MATRICULA && $this->tarifaPermitirAbonos)
                ? $this->limpiarEnteroCopONull($this->tarifaAbonoMinimo)
                : null,
            'exigir_matricula_pagada' => $esMatricula ? $this->tarifaExigirMatriculaPagada : false,
            'recordatorio_automatico' => $this->tarifaRecordatorioAutomatico,
            'requerir_paz_salvo' => $this->tarifaTipo === TarifaCobro::TIPO_DERECHOS_GRADO
                ? $this->tarifaRequerirPazSalvo
                : false,
            'descripcion' => trim($this->tarifaDescripcion) !== '' ? trim($this->tarifaDescripcion) : null,
            'activa' => $this->tarifaActiva,
        ];

        try {
            $editando = $this->tarifaEditandoId !== null;
            $service->guardarTarifa($this->docente(), $payload, $this->tarifaEditandoId);
            $this->cargarDatos($service);
            $this->despacharBadgeMora();
            $this->modalTarifaAbierto = false;
            $this->tarifaEditandoId = null;

            session()->flash(
                'mensaje_cobros',
                $editando
                    ? 'Tarifa / concepto actualizado correctamente.'
                    : 'Tarifa / concepto configurado correctamente.'
            );
        } catch (ValidationException $e) {
            $this->agregarErroresMapeados($e, [
                'tipo' => 'tarifaTipo',
                'periodo_id' => 'tarifaPeriodoId',
                'nombre' => 'tarifaNombre',
                'valor' => 'tarifaValor',
                'tarifa_origen_id' => 'tarifaOrigenId',
                'alcance' => 'tarifaAlcance',
                'grupo_id' => 'tarifaGrupoId',
                'programa_id' => 'tarifaProgramaId',
                'fecha_inicio_pagos' => 'tarifaFechaInicioPagos',
                'fecha_limite' => 'tarifaFechaLimite',
                'dia_limite_pago' => 'tarifaDiaLimitePago',
                'frecuencia_cobro' => 'tarifaFrecuenciaCobro',
                'numero_cuotas' => 'tarifaNumeroCuotas',
                'monto_cuota' => 'tarifaMontoCuota',
                'abono_minimo' => 'tarifaAbonoMinimo',
                'descripcion' => 'tarifaDescripcion',
                'tarifa' => 'tarifaGeneral',
            ]);
        }
    }

    public function solicitarEliminarTarifa(int $tarifaId): void
    {
        if (! $this->asegurarPeriodoEditable()) {
            session()->flash('error_cobros', 'Período cerrado: no puedes eliminar tarifas en este período.');

            return;
        }

        if ($this->buscarTarifaPorId($tarifaId) === null) {
            return;
        }

        $this->tarifaEliminarId = $tarifaId;
    }

    public function cancelarEliminarTarifa(): void
    {
        $this->tarifaEliminarId = null;
    }

    public function confirmarEliminarTarifa(CobrosService $service): void
    {
        if ($this->tarifaEliminarId === null) {
            return;
        }

        if (! $this->asegurarPeriodoEditable()) {
            $this->tarifaEliminarId = null;
            session()->flash('error_cobros', 'Período cerrado: no puedes eliminar tarifas en este período.');

            return;
        }

        try {
            $service->eliminarTarifa($this->docente(), $this->tarifaEliminarId);
            $this->tarifaEliminarId = null;
            $this->modalTarifaAbierto = false;
            $this->tarifaEditandoId = null;
            $this->cargarDatos($service);
            $this->despacharBadgeMora();
            session()->flash('mensaje_cobros', 'Tarifa eliminada correctamente.');
        } catch (ValidationException $e) {
            $this->tarifaEliminarId = null;
            session()->flash('error_cobros', collect($e->errors())->flatten()->first() ?? 'No fue posible eliminar la tarifa.');
        }
    }

    // -------------------------------------------------------------------------
    // Modal Regla global de cobro
    // -------------------------------------------------------------------------

    public function abrirModalRegla(): void
    {
        if (! $this->tablasDisponibles) {
            return;
        }

        if (! $this->asegurarPeriodoEditable()) {
            session()->flash('error_cobros', 'Período cerrado: no puedes modificar la regla global de cobro en este período.');

            return;
        }

        $this->resetValidation();
        $this->reglaDiaCobroMensual = (int) ($this->reglaCobro['dia_cobro_mensual'] ?? 1);
        $this->reglaInteresMora = (string) ($this->reglaCobro['interes_mora_porcentaje'] ?? 0);
        $this->reglaDiasGraciaMora = (int) ($this->reglaCobro['dias_gracia_mora'] ?? 5);
        $this->modalReglaAbierto = true;
    }

    public function cerrarModalRegla(): void
    {
        $this->modalReglaAbierto = false;
        $this->resetValidation();
    }

    public function guardarReglaCobro(CobrosService $service): void
    {
        $this->resetValidation();

        if (! $this->asegurarPeriodoEditable()) {
            session()->flash('error_cobros', 'Período cerrado: no puedes modificar la regla global de cobro en este período.');

            return;
        }

        try {
            $interesTexto = str_replace(',', '.', trim($this->reglaInteresMora));
            $service->actualizarReglasGlobales($this->docente(), [
                'dia_cobro_mensual' => $this->reglaDiaCobroMensual,
                'interes_mora_porcentaje' => $interesTexto === '' ? 0 : $interesTexto,
                'dias_gracia_mora' => $this->reglaDiasGraciaMora,
            ]);

            $this->cargarDatos($service);
            $this->despacharBadgeMora();
            $this->modalReglaAbierto = false;
            session()->flash('mensaje_cobros', 'Regla global de cobro actualizada correctamente.');
        } catch (ValidationException $e) {
            $this->agregarErroresMapeados($e, [
                'dia_cobro_mensual' => 'reglaDiaCobroMensual',
                'interes_mora_porcentaje' => 'reglaInteresMora',
                'dias_gracia_mora' => 'reglaDiasGraciaMora',
            ]);
        }
    }

    // -------------------------------------------------------------------------
    // Modal Descuentos
    // -------------------------------------------------------------------------

    public function abrirModalDescuentos(?int $tarifaId = null, string $tab = 'descuentos'): void
    {
        if (! $this->tablasDisponibles) {
            session()->flash('error_cobros', 'Las tablas del módulo de cobros aún no están disponibles.');

            return;
        }

        $this->modalDescuentosTab = in_array($tab, ['descuentos', 'becas'], true) ? $tab : 'descuentos';
        $this->nuevoDescuento();

        if ($tarifaId !== null && $this->buscarTarifaPorId($tarifaId) !== null) {
            $this->descTarifaId = (string) $tarifaId;
        } elseif ($this->tarifas !== []) {
            $this->descTarifaId = (string) ($this->tarifas[0]['id'] ?? '');
        }

        $this->modalDescuentosAbierto = true;
    }

    public function cambiarTabDescuentos(string $tab): void
    {
        if (! in_array($tab, ['descuentos', 'becas'], true)) {
            return;
        }

        $this->modalDescuentosTab = $tab;
        $this->nuevoDescuento();
    }

    public function seleccionarEstudianteBeca(int $estudianteId): void
    {
        $this->descEstudianteId = (string) $estudianteId;
        $this->descBuscarEstudiante = '';
        $this->resetValidation('descEstudianteId');
    }

    public function limpiarEstudianteBeca(): void
    {
        $this->descEstudianteId = '';
        $this->descBuscarEstudiante = '';
        $this->resetValidation('descEstudianteId');
    }

    public function cerrarModalDescuentos(): void
    {
        $this->modalDescuentosAbierto = false;
        $this->resetValidation();
    }

    public function nuevoDescuento(): void
    {
        $this->resetValidation();
        $this->descuentoEditandoId = null;
        $this->descEstudianteId = '';
        $this->descBuscarEstudiante = '';
        $this->descNombre = '';
        $this->descTarifaId = $this->tarifas !== [] ? (string) ($this->tarifas[0]['id'] ?? '') : '';
        $this->descTipoValor = DescuentoCobro::TIPO_PORCENTAJE;
        $this->descValor = '10';
        $this->descFechaInicio = $this->fechaHoyBogota();
        $this->descFechaFin = Carbon::now(CobrosService::ZONA_HORARIA)->addDays(30)->toDateString();
        $this->descEnviarAlerta = true;
        $this->descAlertaAlcance = DescuentoCobro::ALERTA_TODOS;
        $this->descAlertaGrupoIds = [];
        $this->descDescripcion = '';
        $this->descActivo = true;
    }

    public function editarDescuento(int $descuentoId): void
    {
        $encontrado = null;

        foreach ($this->descuentos as $item) {
            if ((int) ($item['id'] ?? 0) === $descuentoId) {
                $encontrado = $item;
                break;
            }
        }

        if ($encontrado === null) {
            return;
        }

        $this->resetValidation();
        $esBeca = (bool) ($encontrado['es_beca'] ?? false);
        $this->modalDescuentosTab = $esBeca ? 'becas' : 'descuentos';
        $this->descuentoEditandoId = (int) $encontrado['id'];
        $this->descEstudianteId = $encontrado['estudiante_id'] !== null ? (string) $encontrado['estudiante_id'] : '';
        $this->descBuscarEstudiante = '';
        $this->descNombre = (string) ($encontrado['nombre'] ?? '');
        $this->descTarifaId = $encontrado['tarifa_cobro_id'] !== null ? (string) $encontrado['tarifa_cobro_id'] : '';
        $this->descTipoValor = (string) ($encontrado['tipo_valor'] ?? DescuentoCobro::TIPO_PORCENTAJE);
        $this->descValor = (string) ((int) ($encontrado['valor'] ?? 0));
        $this->descFechaInicio = (string) ($encontrado['fecha_inicio'] ?? '');
        $this->descFechaFin = (string) ($encontrado['fecha_fin'] ?? '');
        $this->descEnviarAlerta = (bool) ($encontrado['enviar_alerta'] ?? false);
        $this->descAlertaAlcance = (string) ($encontrado['alerta_alcance'] ?: DescuentoCobro::ALERTA_TODOS);
        $this->descAlertaGrupoIds = array_map('strval', (array) ($encontrado['alerta_grupo_ids'] ?? []));
        $this->descDescripcion = (string) ($encontrado['descripcion'] ?? '');
        $this->descActivo = (bool) ($encontrado['activo'] ?? true);
    }

    public function guardarDescuento(CobrosService $service): void
    {
        $this->resetValidation();

        if (! $this->asegurarPeriodoEditable(null, 'descGeneral')) {
            session()->flash('error_descuentos', 'Período cerrado: no puedes crear ni editar descuentos o becas en este período.');

            return;
        }

        $esBeca = $this->modalDescuentosTab === 'becas';
        $valor = $this->limpiarEnteroCopONull($this->descValor);

        $payload = [
            'tarifa_cobro_id' => $this->descTarifaId !== '' ? (int) $this->descTarifaId : null,
            'es_beca' => $esBeca,
            'estudiante_id' => $esBeca && $this->descEstudianteId !== '' ? (int) $this->descEstudianteId : null,
            'nombre' => trim($this->descNombre),
            'tipo_valor' => $this->descTipoValor,
            'valor' => $valor,
            'fecha_inicio' => $this->descFechaInicio !== '' ? $this->descFechaInicio : null,
            'fecha_fin' => $this->descFechaFin !== '' ? $this->descFechaFin : null,
            'enviar_alerta' => $this->descEnviarAlerta,
            'alerta_alcance' => (! $esBeca && $this->descEnviarAlerta) ? $this->descAlertaAlcance : null,
            'alerta_grupo_ids' => (! $esBeca && $this->descEnviarAlerta && $this->descAlertaAlcance === DescuentoCobro::ALERTA_GRUPOS)
                ? array_values(array_map('intval', $this->descAlertaGrupoIds))
                : [],
            'descripcion' => trim($this->descDescripcion) !== '' ? trim($this->descDescripcion) : null,
            'activo' => $this->descActivo,
        ];

        try {
            $editando = $this->descuentoEditandoId !== null;
            $descuento = $service->guardarDescuento($this->docente(), $payload, $this->descuentoEditandoId);
            $this->recargarSoloDescuentos($service);
            $this->nuevoDescuento();

            $extra = ($descuento->enviar_alerta && $descuento->activo && (int) $descuento->alerta_destinatarios_count > 0)
                ? ($esBeca ? ' Notificación enviada al estudiante.' : ' Alerta enviada a '.(int) $descuento->alerta_destinatarios_count.' estudiante(s).')
                : '';

            $etiqueta = $esBeca ? 'Beca' : 'Descuento';

            session()->flash(
                'mensaje_descuentos',
                ($editando ? $etiqueta.' actualizado correctamente.' : $etiqueta.' creado correctamente.').$extra
            );
        } catch (ValidationException $e) {
            $this->agregarErroresMapeados($e, [
                'tarifa_cobro_id' => 'descTarifaId',
                'estudiante_id' => 'descEstudianteId',
                'nombre' => 'descNombre',
                'tipo_valor' => 'descTipoValor',
                'valor' => 'descValor',
                'fecha_inicio' => 'descFechaInicio',
                'fecha_fin' => 'descFechaFin',
                'alerta_alcance' => 'descAlertaAlcance',
                'alerta_grupo_ids' => 'descAlertaGrupoIds',
                'descripcion' => 'descDescripcion',
                'descuento' => 'descGeneral',
            ]);
        }
    }

    public function alternarDescuentoActivo(int $descuentoId, CobrosService $service): void
    {
        if (! $this->asegurarPeriodoEditable(null, 'descGeneral')) {
            session()->flash('error_descuentos', 'Período cerrado: no puedes modificar descuentos o becas en este período.');

            return;
        }

        try {
            $descuento = $service->alternarDescuentoActivo($this->docente(), $descuentoId);
            $this->recargarSoloDescuentos($service);

            session()->flash(
                'mensaje_descuentos',
                $descuento->activo
                    ? 'Descuento activado correctamente.'
                    : 'Descuento desactivado.'
            );
        } catch (ValidationException $e) {
            session()->flash('error_descuentos', collect($e->errors())->flatten()->first() ?? 'No fue posible actualizar el descuento.');
        }
    }

    public function eliminarDescuento(int $descuentoId, CobrosService $service): void
    {
        if (! $this->asegurarPeriodoEditable(null, 'descGeneral')) {
            session()->flash('error_descuentos', 'Período cerrado: no puedes eliminar descuentos o becas en este período.');

            return;
        }

        try {
            $service->eliminarDescuento($this->docente(), $descuentoId);

            if ($this->descuentoEditandoId === $descuentoId) {
                $this->nuevoDescuento();
            }

            $this->recargarSoloDescuentos($service);
            session()->flash('mensaje_descuentos', 'Descuento eliminado correctamente.');
        } catch (ValidationException $e) {
            session()->flash('error_descuentos', collect($e->errors())->flatten()->first() ?? 'No fue posible eliminar el descuento.');
        }
    }

    // -------------------------------------------------------------------------
    // Modal Registrar Pago Manual
    // -------------------------------------------------------------------------

    public function abrirModalPago(?int $estudianteId = null, ?int $cobroId = null): void
    {
        if (! $this->tablasDisponibles) {
            session()->flash('error_cobros', 'Las tablas del módulo de cobros aún no están disponibles.');

            return;
        }

        if (! $this->moduloActivo) {
            session()->flash('error_cobros', 'Activa el módulo Cobros y Pagos antes de registrar un pago manual.');

            return;
        }

        $service = app(CobrosService::class);

        $this->resetValidation();
        $this->pagoBuscarEstudiante = '';
        $this->estudiantesBusquedaExternosPago = [];
        $this->pagoEstudianteId = null;
        $this->resumenEstudiantePago = null;
        $this->pagoConceptoKey = '';
        $this->pagoProgramaId = '';
        $this->pagoCicloCursando = '';
        $this->descuentoActivoPago = null;
        $this->becaActivaPago = null;
        $this->descuentosDisponiblesPago = [];
        $this->becasEstudiantePago = [];
        $this->financiarAMesesPago = false;
        $this->aplicarDescuento = false;
        $this->aplicarBeca = false;
        $this->distribuirSaldoMensualidades = false;
        $this->pagoTipo = PagoCobro::TIPO_TOTAL;
        $this->pagoMonto = '';
        $this->pagoFecha = $this->fechaHoyBogota();
        $this->pagoMetodo = PagoCobro::METODO_NEQUI_DAVIPLATA;
        $this->pagoReferencia = '';
        $this->pagoSoporte = null;
        $this->pagoSoporteInputKey++;
        $this->pagoEnviarRecibo = true;
        $this->modalPagoAbierto = true;

        if ($estudianteId !== null) {
            $this->seleccionarEstudiantePago($estudianteId, $service);

            if ($cobroId !== null && is_array($this->resumenEstudiantePago)) {
                foreach ($this->resumenEstudiantePago['cobros_pendientes'] ?? [] as $cobro) {
                    if ((int) ($cobro['id'] ?? 0) === $cobroId) {
                        $this->pagoConceptoKey = 'cobro:'.$cobroId;
                        $this->sincronizarConceptoPagoSeleccionado();
                        break;
                    }
                }
            }
        }
    }

    public function cerrarModalPago(): void
    {
        $this->modalPagoAbierto = false;
        $this->pagoProgramaId = '';
        $this->pagoCicloCursando = '';
        $this->estudiantesBusquedaExternosPago = [];
        $this->distribuirSaldoMensualidades = false;
        $this->pagoSoporte = null;
        $this->pagoSoporteInputKey++;
        $this->resetValidation();
    }

    public function updatedPagoBuscarEstudiante(): void
    {
        $busqueda = trim($this->pagoBuscarEstudiante);

        if ($busqueda === '') {
            $this->estudiantesBusquedaExternosPago = [];

            return;
        }

        $idsExistentes = array_map(
            static fn (array $e): int => (int) ($e['id'] ?? 0),
            $this->estudiantesOpciones
        );

        $operadorLike = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $idDesdeCodigo = null;
        if (preg_match('/^EST-?(\d+)$/i', $busqueda, $matches) === 1) {
            $idDesdeCodigo = (int) $matches[1];
        }

        $this->estudiantesBusquedaExternosPago = Estudiante::query()
            ->with('user')
            ->whereHas('user.role', static fn ($q) => $q->where('nombre', 'Estudiante'))
            ->when($idsExistentes !== [], static fn ($q) => $q->whereNotIn('id', $idsExistentes))
            ->where(static function ($q) use ($busqueda, $operadorLike, $idDesdeCodigo): void {
                $q->whereHas('user', static function ($uq) use ($busqueda, $operadorLike): void {
                    $uq->where('name', $operadorLike, "%{$busqueda}%")
                        ->orWhere('email', $operadorLike, "%{$busqueda}%");
                });

                if ($idDesdeCodigo !== null && $idDesdeCodigo > 0) {
                    $q->orWhere('id', $idDesdeCodigo);
                }
            })
            ->orderBy('id')
            ->limit(8)
            ->get()
            ->map(static function (Estudiante $est): array {
                $estId = (int) $est->id;
                $nombre = trim((string) ($est->user?->name ?? 'Estudiante'));

                return [
                    'id' => $estId,
                    'nombre' => $nombre,
                    'email' => (string) ($est->user?->email ?? ''),
                    'codigo' => 'EST-'.str_pad((string) $estId, 4, '0', STR_PAD_LEFT),
                    'carrera' => trim((string) ($est->carrera ?? '')),
                    'periodos_label' => 'Nuevo ingreso',
                    'grupos_label' => '',
                    'iniciales' => CobrosPresentacion::iniciales($nombre),
                    'color_avatar' => CobrosPresentacion::colorAvatar($estId),
                ];
            })
            ->values()
            ->all();
    }

    public function updatedPagoProgramaId(): void
    {
        $this->resetValidation(['pagoProgramaId', 'pagoCicloCursando']);

        if ($this->pagoProgramaId === '') {
            $this->pagoCicloCursando = '';

            return;
        }

        $prog = collect($this->programasActivos)->firstWhere('id', (int) $this->pagoProgramaId);
        if (! is_array($prog) || ! (bool) ($prog['usa_duracion_programa'] ?? false) || (int) ($prog['duracion_ciclos'] ?? 0) <= 0) {
            $this->pagoCicloCursando = '';

            return;
        }

        // Si el estudiante ya tiene una inscripción en este programa, precargar su ciclo cursando
        $cicloPrevio = null;
        foreach ((array) ($this->resumenEstudiantePago['inscripciones_programas'] ?? []) as $ins) {
            if ((int) ($ins['programa_id'] ?? 0) === (int) $this->pagoProgramaId && ($ins['ciclo_cursando'] ?? null) !== null) {
                $cicloPrevio = (int) $ins['ciclo_cursando'];
                break;
            }
        }

        $this->pagoCicloCursando = (string) ($cicloPrevio !== null ? min((int) $prog['duracion_ciclos'], max(1, $cicloPrevio)) : 1);
    }

    public function seleccionarEstudiantePago(int $estudianteId, CobrosService $service): void
    {
        $this->resetValidation();

        try {
            $resumen = $service->cargarResumenEstudiante($this->docente(), $estudianteId, $this->periodoFiltroIdInt(), true);
        } catch (ValidationException $e) {
            $this->addError('pagoEstudianteId', collect($e->errors())->flatten()->first() ?? 'Estudiante no válido.');

            return;
        }

        $this->pagoEstudianteId = $estudianteId;
        $this->pagoBuscarEstudiante = '';
        $this->estudiantesBusquedaExternosPago = [];
        $this->resumenEstudiantePago = $resumen;
        $this->becasEstudiantePago = (array) ($resumen['becas_activas'] ?? []);
        $this->financiarAMesesPago = (bool) ($resumen['financiar_a_meses'] ?? false);
        $this->distribuirSaldoMensualidades = false;
        $this->pagoTipo = PagoCobro::TIPO_TOTAL;

        $inscripcionActual = is_array($resumen['inscripcion_programa'] ?? null) ? $resumen['inscripcion_programa'] : null;
        if ($inscripcionActual !== null && (int) ($inscripcionActual['programa_id'] ?? 0) > 0) {
            $this->pagoProgramaId = (string) $inscripcionActual['programa_id'];
            $this->pagoCicloCursando = ($inscripcionActual['usa_duracion_programa'] ?? false) && ($inscripcionActual['ciclo_cursando'] ?? null) !== null
                ? (string) $inscripcionActual['ciclo_cursando']
                : '';
        } else {
            $this->pagoProgramaId = '';
            $this->pagoCicloCursando = '';
        }

        $pendientes = (array) ($resumen['cobros_pendientes'] ?? []);
        $opcionales = (array) ($resumen['tarifas_opcionales'] ?? []);
        $estaMatriculado = (bool) ($resumen['esta_matriculado'] ?? false);

        if ($pendientes !== []) {
            $seleccionInicial = $pendientes[0];

            if (! $estaMatriculado) {
                foreach ($pendientes as $pend) {
                    if (CobrosService::esConceptoQueIncluyeMatricula(
                        (string) ($pend['tarifa_tipo'] ?? ''),
                        (string) ($pend['tarifa_nombre'] ?? $pend['etiqueta_concepto'] ?? '')
                    )) {
                        $seleccionInicial = $pend;
                        break;
                    }
                }
            }

            $this->pagoConceptoKey = 'cobro:'.(int) $seleccionInicial['id'];
        } elseif (! $this->periodoSoloLectura && $opcionales !== []) {
            $this->pagoConceptoKey = 'tarifa:'.(int) $opcionales[0]['id'];
        } else {
            $this->pagoConceptoKey = '';
        }

        $this->sincronizarConceptoPagoSeleccionado();
    }

    public function limpiarEstudiantePago(): void
    {
        $this->pagoEstudianteId = null;
        $this->resumenEstudiantePago = null;
        $this->pagoConceptoKey = '';
        $this->pagoProgramaId = '';
        $this->pagoCicloCursando = '';
        $this->estudiantesBusquedaExternosPago = [];
        $this->descuentoActivoPago = null;
        $this->becaActivaPago = null;
        $this->descuentosDisponiblesPago = [];
        $this->becasEstudiantePago = [];
        $this->financiarAMesesPago = false;
        $this->aplicarDescuento = false;
        $this->aplicarBeca = false;
        $this->distribuirSaldoMensualidades = false;
        $this->pagoMonto = '';
        $this->pagoTipo = PagoCobro::TIPO_TOTAL;
        $this->resetValidation();
    }

    public function updatedPagoConceptoKey(): void
    {
        $this->distribuirSaldoMensualidades = false;
        $this->resetValidation(['pagoConceptoKey', 'pagoMonto', 'pagoTipo', 'distribuirSaldoMensualidades']);
        $this->sincronizarConceptoPagoSeleccionado();
    }

    public function updatedPagoFecha(): void
    {
        $this->sincronizarConceptoPagoSeleccionado();
    }

    public function sincronizarConceptoPagoSeleccionado(): void
    {
        $seleccion = $this->obtenerConceptoSeleccionado();
        $this->distribuirSaldoMensualidades = false;

        if ($seleccion === null) {
            $this->descuentoActivoPago = null;
            $this->becaActivaPago = null;
            $this->descuentosDisponiblesPago = [];
            $this->aplicarDescuento = false;
            $this->aplicarBeca = false;
            $this->pagoMonto = '';

            return;
        }

        $saldoBase = (int) $seleccion['saldo_base'];
        $candidatos = is_array($seleccion['descuentos_activos'] ?? null)
            ? $seleccion['descuentos_activos']
            : (is_array($seleccion['descuento_activo'] ?? null) ? [$seleccion['descuento_activo']] : []);

        $disponibles = [];

        foreach ($candidatos as $descuento) {
            if (! is_array($descuento)) {
                continue;
            }

            $montoDescuento = $this->calcularMontoDescuentoParaConcepto($descuento, $seleccion);

            if ($montoDescuento > 0) {
                $descuento['monto_descuento'] = $montoDescuento;
                $descuento['saldo_base'] = $saldoBase;
                $descuento['total_con_descuento'] = max(0, $saldoBase - $montoDescuento);
                $disponibles[] = $descuento;
            }
        }

        $this->descuentosDisponiblesPago = $disponibles;

        $becasCandidatas = [];
        $becasIdsVistos = [];

        foreach ((array) ($seleccion['becas_activas'] ?? []) as $beca) {
            if (is_array($beca)) {
                $bid = (int) ($beca['id'] ?? 0);
                $becasCandidatas[] = $beca;
                $becasIdsVistos[$bid] = true;
            }
        }

        if ((int) ($seleccion['pagado'] ?? 0) === 0 && $this->becasEstudiantePago !== []) {
            $tidSel = (int) ($seleccion['tarifa_cobro_id'] ?? 0);
            $origenSel = (int) ($seleccion['tarifa_origen_id'] ?? 0);

            foreach ($this->becasEstudiantePago as $becaEst) {
                if (! is_array($becaEst)) {
                    continue;
                }

                $bid = (int) ($becaEst['id'] ?? 0);
                $bTid = (int) ($becaEst['tarifa_cobro_id'] ?? 0);

                if (isset($becasIdsVistos[$bid]) || $bTid <= 0) {
                    continue;
                }

                $esDirecta = $bTid === $tidSel;
                $esHeredada = $origenSel > 0 && $bTid === $origenSel;

                if ($esDirecta || $esHeredada) {
                    $becaEst['heredada_de_origen'] = $esHeredada && ! $esDirecta;
                    $becasCandidatas[] = $becaEst;
                    $becasIdsVistos[$bid] = true;
                }
            }
        }

        $becasAplicables = [];

        foreach ($becasCandidatas as $beca) {
            if (! $this->becaVigenteParaSeleccion($beca, $seleccion)) {
                continue;
            }

            $montoBeca = $this->calcularMontoDescuentoParaConcepto($beca, $seleccion);

            if ($montoBeca > 0) {
                $beca['monto_descuento'] = $montoBeca;
                $beca['saldo_base'] = $saldoBase;
                $beca['total_con_descuento'] = max(0, $saldoBase - $montoBeca);
                $becasAplicables[] = $beca;
            }
        }

        // Descuento independiente
        if (count($disponibles) === 1) {
            $this->descuentoActivoPago = $disponibles[0];
            $this->aplicarDescuento = true;
        } else {
            $this->descuentoActivoPago = null;
            $this->aplicarDescuento = false;
        }

        // Beca independiente (puede estar activa simultáneamente con un descuento)
        if (count($becasAplicables) === 1) {
            $this->becaActivaPago = $becasAplicables[0];
            $this->aplicarBeca = true;
        } else {
            $this->becaActivaPago = null;
            $this->aplicarBeca = false;
        }

        if (! (bool) ($seleccion['permitir_abonos'] ?? true) && $this->pagoTipo === PagoCobro::TIPO_ABONO) {
            $this->pagoTipo = PagoCobro::TIPO_TOTAL;
        }

        $this->recalcularMontoPago();
    }

    public function updatedAplicarDescuento(): void
    {
        $this->recalcularMontoPago();
    }

    public function alternarAplicarDescuento(): void
    {
        if ($this->descuentoActivoPago === null) {
            if ($this->descuentosDisponiblesPago === []) {
                return;
            }

            $this->descuentoActivoPago = $this->descuentosDisponiblesPago[0];
            $this->aplicarDescuento = true;
            $this->recalcularMontoPago();

            return;
        }

        $this->aplicarDescuento = ! $this->aplicarDescuento;
        $this->recalcularMontoPago();
    }

    public function alternarDescuentoPago(int $descuentoId): void
    {
        $actualId = $this->aplicarDescuento && $this->descuentoActivoPago !== null
            ? (int) ($this->descuentoActivoPago['id'] ?? 0)
            : 0;

        if ($actualId === $descuentoId) {
            $this->aplicarDescuento = false;
            $this->descuentoActivoPago = count($this->descuentosDisponiblesPago) === 1
                ? $this->descuentosDisponiblesPago[0]
                : null;
            $this->recalcularMontoPago();

            return;
        }

        $encontrado = null;

        foreach ($this->descuentosDisponiblesPago as $item) {
            if ((int) ($item['id'] ?? 0) === $descuentoId) {
                $encontrado = $item;
                break;
            }
        }

        if ($encontrado === null) {
            return;
        }

        $this->descuentoActivoPago = $encontrado;
        $this->aplicarDescuento = true;
        $this->recalcularMontoPago();
    }

    public function alternarBecaPago(int $becaId): void
    {
        $seleccion = $this->obtenerConceptoSeleccionado();

        if ($seleccion === null || (int) ($seleccion['pagado'] ?? 0) > 0) {
            return;
        }

        $actualId = $this->aplicarBeca && $this->becaActivaPago !== null
            ? (int) ($this->becaActivaPago['id'] ?? 0)
            : 0;

        if ($actualId === $becaId) {
            $this->aplicarBeca = false;
            $this->becaActivaPago = null;
            $this->recalcularMontoPago();

            return;
        }

        $encontrada = null;

        foreach ((array) ($seleccion['becas_activas'] ?? []) as $item) {
            if (is_array($item) && (int) ($item['id'] ?? 0) === $becaId) {
                $encontrada = $item;
                break;
            }
        }

        if ($encontrada === null) {
            $tidSel = (int) ($seleccion['tarifa_cobro_id'] ?? 0);
            $origenSel = (int) ($seleccion['tarifa_origen_id'] ?? 0);

            foreach ($this->becasEstudiantePago as $item) {
                if (! is_array($item) || (int) ($item['id'] ?? 0) !== $becaId) {
                    continue;
                }

                $bTid = (int) ($item['tarifa_cobro_id'] ?? 0);
                $esDirecta = $bTid > 0 && $bTid === $tidSel;
                $esHeredada = $origenSel > 0 && $bTid === $origenSel;

                if ($esDirecta || $esHeredada) {
                    $item['heredada_de_origen'] = $esHeredada && ! $esDirecta;
                    $encontrada = $item;
                }

                break;
            }
        }

        if ($encontrada === null || ! $this->becaVigenteParaSeleccion($encontrada, $seleccion)) {
            return;
        }

        $saldoBase = (int) $seleccion['saldo_base'];
        $montoBeca = $this->calcularMontoDescuentoParaConcepto($encontrada, $seleccion);

        if ($montoBeca <= 0) {
            return;
        }

        $encontrada['monto_descuento'] = $montoBeca;
        $encontrada['saldo_base'] = $saldoBase;
        $encontrada['total_con_descuento'] = max(0, $saldoBase - $montoBeca);
        $this->becaActivaPago = $encontrada;
        $this->aplicarBeca = true;
        $this->recalcularMontoPago();
    }

    public function alternarDistribuirSaldoMensualidades(): void
    {
        $this->distribuirSaldoMensualidades = ! $this->distribuirSaldoMensualidades;
        $this->resetValidation('distribuirSaldoMensualidades');
    }

    public function alternarFinanciarAMesesEstudiante(CobrosService $service): void
    {
        if ($this->pagoEstudianteId === null) {
            return;
        }

        if (! $this->asegurarPeriodoEditable(null, 'financiarAMesesPago')) {
            return;
        }

        $nuevoValor = ! $this->financiarAMesesPago;
        $conceptoPrevio = $this->pagoConceptoKey;

        try {
            $this->financiarAMesesPago = $service->actualizarFinanciarAMesesEstudiante(
                $this->docente(),
                $this->pagoEstudianteId,
                $nuevoValor
            );
            $this->resumenEstudiantePago = $service->cargarResumenEstudiante($this->docente(), $this->pagoEstudianteId, $this->periodoFiltroIdInt());
            $this->becasEstudiantePago = (array) ($this->resumenEstudiantePago['becas_activas'] ?? []);
            $this->pagoConceptoKey = $conceptoPrevio;
            $this->sincronizarConceptoPagoSeleccionado();
            $this->cargarDatos($service);
            $this->despacharBadgeMora();
        } catch (ValidationException $e) {
            $this->addError('financiarAMesesPago', collect($e->errors())->flatten()->first() ?? 'No fue posible actualizar la preferencia.');
        }
    }

    public function distribuirMatriculaPendiente(int $cobroMatriculaId, CobrosService $service): void
    {
        $this->resetValidation('distribuirSaldoMensualidades');

        if (! $this->asegurarPeriodoEditable(null, 'distribuirSaldoMensualidades')) {
            return;
        }

        try {
            $resultado = $service->distribuirSaldoMatriculaExistente($this->docente(), $cobroMatriculaId);

            if ($this->pagoEstudianteId !== null) {
                $this->resumenEstudiantePago = $service->cargarResumenEstudiante($this->docente(), $this->pagoEstudianteId, $this->periodoFiltroIdInt());
            }

            $this->cargarDatos($service);
            $this->despacharBadgeMora();
            $this->sincronizarConceptoPagoSeleccionado();

            if ($resultado['distribuido']) {
                session()->flash(
                    'mensaje_cobros',
                    'Saldo de matrícula ('.CobrosPresentacion::formatearCop($resultado['monto_distribuido'], true).') distribuido en '.$resultado['cuotas_actualizadas'].' mensualidad(es) pendiente(s).'
                );
            } else {
                session()->flash(
                    'mensaje_cobros',
                    'Configuración guardada: el saldo de matrícula ('.CobrosPresentacion::formatearCop($resultado['monto_distribuido'], true).') se dividirá automáticamente cuando se generen las mensualidades.'
                );
            }
        } catch (ValidationException $e) {
            $this->addError('distribuirSaldoMensualidades', collect($e->errors())->flatten()->first() ?? 'No se pudo distribuir el saldo de matrícula.');
        }
    }

    public function seleccionarTipoPago(string $tipo): void
    {
        if (! in_array($tipo, PagoCobro::TIPOS_PAGO, true)) {
            return;
        }

        $seleccion = $this->obtenerConceptoSeleccionado();

        if ($tipo === PagoCobro::TIPO_ABONO && $seleccion !== null && ! (bool) ($seleccion['permitir_abonos'] ?? true)) {
            $this->addError('pagoTipo', 'Este concepto no permite abonos parciales.');

            return;
        }

        $this->resetValidation(['pagoTipo', 'pagoMonto', 'distribuirSaldoMensualidades']);
        $this->pagoTipo = $tipo;

        if ($tipo === PagoCobro::TIPO_TOTAL) {
            $this->distribuirSaldoMensualidades = false;
        } elseif ($seleccion !== null) {
            $saldoBase = (int) $seleccion['saldo_base'];
            $desglose = $this->calcularDesgloseReduccionesPago($seleccion);
            $totalAPagar = max(0, $saldoBase - $desglose['total_reduccion']);
            $abonoMinimo = (int) ($seleccion['abono_minimo'] ?? 0);

            if (
                ($seleccion['tarifa_tipo'] ?? '') === TarifaCobro::TIPO_MATRICULA
                && (int) ($seleccion['pagado'] ?? 0) === 0
                && $abonoMinimo > 0
                && $abonoMinimo < $totalAPagar
            ) {
                $this->pagoMonto = (string) $abonoMinimo;
            }
        }

        $this->recalcularMontoPago();
    }

    public function seleccionarMetodoPago(string $metodo): void
    {
        if (! in_array($metodo, PagoCobro::METODOS_PAGO, true)) {
            return;
        }

        $this->pagoMetodo = $metodo;
    }

    public function quitarSoportePago(): void
    {
        $this->pagoSoporte = null;
        $this->pagoSoporteInputKey++;
        $this->resetValidation('pagoSoporte');
    }

    public function recalcularMontoPago(): void
    {
        $seleccion = $this->obtenerConceptoSeleccionado();

        if ($seleccion === null) {
            $this->pagoMonto = '';

            return;
        }

        $saldoBase = (int) $seleccion['saldo_base'];
        $desglose = $this->calcularDesgloseReduccionesPago($seleccion);
        $totalConDescuento = max(0, $saldoBase - $desglose['total_reduccion']);

        if ($this->pagoTipo === PagoCobro::TIPO_TOTAL) {
            $this->pagoMonto = (string) $totalConDescuento;
        } else {
            $actual = $this->limpiarEnteroCopONull($this->pagoMonto);

            if ($actual !== null && $actual > $totalConDescuento) {
                $this->pagoMonto = (string) $totalConDescuento;
            }
        }
    }

    public function confirmarPago(CobrosService $service): void
    {
        $this->resetValidation();

        if (! $this->moduloActivo) {
            session()->flash('error_cobros', 'Activa el módulo Cobros y Pagos antes de registrar pagos.');

            return;
        }

        if ($this->pagoEstudianteId === null) {
            $this->addError('pagoEstudianteId', 'Selecciona un estudiante para registrar el pago.');

            return;
        }

        $parsed = $this->parsearConceptoKey($this->pagoConceptoKey);

        if ($parsed === null) {
            $this->addError('pagoConceptoKey', 'Selecciona el concepto o cobro a pagar.');

            return;
        }

        if ($parsed['tipo'] === 'tarifa' && $this->periodoSoloLectura) {
            $this->addError('pagoConceptoKey', 'Período cerrado: no puedes generar nuevos cargos. Solo puedes registrar pagos o abonos sobre saldos pendientes o en mora existentes.');
            $this->asegurarPeriodoEditable(null, 'periodo');

            return;
        }

        $conceptoSeleccionado = $this->obtenerConceptoSeleccionado();
        $resumenPagoCalc = $this->calcularResumenPagoActual($conceptoSeleccionado);

        $programaSeleccionadoPago = null;
        if ($this->pagoProgramaId !== '') {
            foreach ($this->programasActivos as $progOpt) {
                if ((string) ($progOpt['id'] ?? '') === $this->pagoProgramaId) {
                    $programaSeleccionadoPago = $progOpt;
                    break;
                }
            }
        }

        if ((bool) ($resumenPagoCalc['bloqueado_por_matricula'] ?? false)) {
            $this->addError('pagoConceptoKey', 'El estudiante debe matricularse antes de realizar pagos.');

            return;
        }

        $soporte = $this->pagoSoporte instanceof UploadedFile ? $this->pagoSoporte : null;

        $payload = [
            'estudiante_id' => $this->pagoEstudianteId,
            'cobro_estudiante_id' => $parsed['tipo'] === 'cobro' ? $parsed['id'] : null,
            'tarifa_cobro_id' => $parsed['tipo'] === 'tarifa' ? $parsed['id'] : null,
            'tipo_pago' => $this->pagoTipo,
            'monto' => $this->limpiarEnteroCopONull($this->pagoMonto),
            'fecha_pago' => $this->pagoFecha !== '' ? $this->pagoFecha : $this->fechaHoyBogota(),
            'metodo_pago' => $this->pagoMetodo,
            'referencia' => trim($this->pagoReferencia) !== '' ? trim($this->pagoReferencia) : null,
            'aplicar_descuento' => $this->aplicarDescuento && $this->descuentoActivoPago !== null,
            'descuento_cobro_id' => ($this->aplicarDescuento && $this->descuentoActivoPago !== null)
                ? (int) ($this->descuentoActivoPago['id'] ?? 0)
                : null,
            'aplicar_beca' => $this->aplicarBeca && $this->becaActivaPago !== null,
            'beca_cobro_id' => ($this->aplicarBeca && $this->becaActivaPago !== null)
                ? (int) ($this->becaActivaPago['id'] ?? 0)
                : null,
            'programa_id' => $this->pagoProgramaId !== '' ? (int) $this->pagoProgramaId : null,
            'ciclo_cursando' => $this->pagoCicloCursando !== '' ? (int) $this->pagoCicloCursando : null,
            'distribuir_saldo_mensualidades' => $this->distribuirSaldoMensualidades,
            'enviar_recibo' => $this->pagoEnviarRecibo,
        ];

        try {
            $pago = $service->registrarPagoManual($this->docente(), $payload, $soporte);

            $this->reciboPreview = $this->construirArrayReciboDesdeModelo($pago);
            $this->reciboEmitidoId = (int) $pago->id;
            $this->modalPagoAbierto = false;
            $this->modalReciboAbierto = true;

            $this->pagoSoporte = null;
            $this->pagoSoporteInputKey++;

            $this->cargarDatos($service);
            $this->despacharBadgeMora();

            session()->flash('mensaje_cobros', 'Pago registrado correctamente. Comprobante '.$pago->numero_recibo.'.');
        } catch (ValidationException $e) {
            $this->agregarErroresMapeados($e, [
                'estudiante_id' => 'pagoEstudianteId',
                'cobro_estudiante_id' => 'pagoConceptoKey',
                'tarifa_cobro_id' => 'pagoConceptoKey',
                'tipo_pago' => 'pagoTipo',
                'monto' => 'pagoMonto',
                'fecha_pago' => 'pagoFecha',
                'metodo_pago' => 'pagoMetodo',
                'referencia' => 'pagoReferencia',
                'descuento_cobro_id' => 'aplicarDescuento',
                'beca_cobro_id' => 'aplicarBeca',
                'programa_id' => 'pagoProgramaId',
                'ciclo_cursando' => 'pagoCicloCursando',
                'distribuir_saldo_mensualidades' => 'distribuirSaldoMensualidades',
                'soporte' => 'pagoSoporte',
                'modulo' => 'pagoGeneral',
            ]);
        }
    }

    // -------------------------------------------------------------------------
    // Modal Vista Previa / Recibo Emitido
    // -------------------------------------------------------------------------

    public function abrirVistaPreviaRecibo(): void
    {
        $seleccion = $this->obtenerConceptoSeleccionado();

        if ($this->resumenEstudiantePago === null || $seleccion === null) {
            $this->addError('pagoConceptoKey', 'Selecciona un estudiante y un concepto para previsualizar el comprobante.');

            return;
        }

        $saldoBase = (int) $seleccion['saldo_base'];
        $desglose = $this->calcularDesgloseReduccionesPago($seleccion);
        $becaMonto = $desglose['beca_monto'];
        $descuentoMonto = $desglose['descuento_monto'];
        $totalConDescuento = max(0, $saldoBase - $desglose['total_reduccion']);
        $montoRecibido = $this->limpiarEnteroCop($this->pagoMonto);

        if ($montoRecibido <= 0 && $this->pagoTipo === PagoCobro::TIPO_TOTAL) {
            $montoRecibido = $totalConDescuento;
        }

        $estudiante = (array) ($this->resumenEstudiantePago['estudiante'] ?? []);
        $esPagoMatricula = (string) ($seleccion['tarifa_tipo'] ?? '') === TarifaCobro::TIPO_MATRICULA;

        $programaNombrePreview = null;
        $programaDuracionPreview = null;
        $programaNivelPreview = null;

        if ($this->pagoProgramaId !== '') {
            foreach ($this->programasActivos as $progOpt) {
                if ((string) ($progOpt['id'] ?? '') === $this->pagoProgramaId) {
                    $programaNombrePreview = (string) ($progOpt['nombre'] ?? '');
                    $programaDuracionPreview = $progOpt['duracion_etiqueta'] ?? null;
                    if ((bool) ($progOpt['usa_duracion_programa'] ?? false) && $this->pagoCicloCursando !== '') {
                        $unidad = (string) ($progOpt['unidad_duracion_singular'] ?? 'Ciclo');
                        $durTotal = (int) ($progOpt['duracion_ciclos'] ?? 0);
                        $programaNivelPreview = $durTotal > 0
                            ? "{$unidad} {$this->pagoCicloCursando} de {$durTotal}"
                            : "{$unidad} {$this->pagoCicloCursando}";
                    }
                    break;
                }
            }
        } elseif (is_array($this->resumenEstudiantePago['inscripcion_programa'] ?? null)) {
            $ins = $this->resumenEstudiantePago['inscripcion_programa'];
            $programaNombrePreview = ($ins['programa_nombre'] ?? '') !== '' ? (string) $ins['programa_nombre'] : null;
            $programaDuracionPreview = $ins['duracion_etiqueta'] ?? null;
            $programaNivelPreview = $ins['nivel_etiqueta'] ?? null;
        }

        $fechaTexto = $this->pagoFecha !== ''
            ? Carbon::parse($this->pagoFecha, CobrosService::ZONA_HORARIA)->format('d/m/Y')
            : Carbon::now(CobrosService::ZONA_HORARIA)->format('d/m/Y');

        $this->reciboEmitidoId = null;
        $this->reciboPreview = [
            'emitido' => false,
            'numero_recibo' => 'VISTA PREVIA',
            'docente_nombre' => (string) (Auth::user()?->name ?? 'Docente'),
            'estudiante_nombre' => (string) ($estudiante['nombre'] ?? 'Estudiante'),
            'estudiante_codigo' => (string) ($estudiante['codigo'] ?? ''),
            'estudiante_email' => (string) ($estudiante['email'] ?? ''),
            'es_pago_matricula' => $esPagoMatricula,
            'programa_nombre' => $programaNombrePreview,
            'programa_duracion' => $programaDuracionPreview,
            'programa_nivel' => $programaNivelPreview,
            'asignaturas_label' => $esPagoMatricula ? null : (string) ($estudiante['grupos_label'] ?? ''),
            'grupos_label' => $esPagoMatricula ? '' : (string) ($estudiante['grupos_label'] ?? ''),
            'concepto' => (string) ($seleccion['etiqueta'] ?? 'Concepto'),
            'valor_base' => $saldoBase,
            'beca_nombre' => ($becaMonto > 0 && $this->becaActivaPago !== null)
                ? (string) ($this->becaActivaPago['nombre'] ?? 'Beca')
                : null,
            'beca_monto' => $becaMonto,
            'descuento_nombre' => ($descuentoMonto > 0 && $this->descuentoActivoPago !== null)
                ? (string) ($this->descuentoActivoPago['nombre'] ?? 'Descuento')
                : null,
            'descuento_monto' => $descuentoMonto,
            'total_a_pagar' => $totalConDescuento,
            'monto_pagado' => $montoRecibido,
            'monto_pagado_letras' => CobrosPresentacion::montoEnLetras($montoRecibido),
            'saldo_restante' => max(0, $totalConDescuento - $montoRecibido),
            'tipo_pago_etiqueta' => $this->pagoTipo === PagoCobro::TIPO_ABONO ? 'Abono parcial' : 'Pago total',
            'metodo_etiqueta' => CobrosPresentacion::etiquetaMetodoPago($this->pagoMetodo),
            'fecha_texto' => $fechaTexto,
            'referencia' => trim($this->pagoReferencia) !== '' ? trim($this->pagoReferencia) : null,
        ];
        $this->modalReciboAbierto = true;
    }

    public function verReciboEmitido(int $pagoId): void
    {
        $relaciones = ['estudiante.user', 'tarifa', 'cobroEstudiante', 'descuento', 'docente.user'];

        if (CobrosService::columnasBecaEnPagosDisponibles()) {
            $relaciones[] = 'beca';
        }

        $pago = PagoCobro::query()
            ->where('docente_id', (int) $this->docente()->id)
            ->where('id', $pagoId)
            ->with($relaciones)
            ->first();

        if (! $pago) {
            session()->flash('error_cobros', 'El recibo solicitado no existe o no te pertenece.');

            return;
        }

        $this->reciboPreview = $this->construirArrayReciboDesdeModelo($pago);
        $this->reciboEmitidoId = (int) $pago->id;
        $this->modalReciboAbierto = true;
    }

    public function cerrarModalRecibo(): void
    {
        $this->modalReciboAbierto = false;
        $this->reciboPreview = null;
        $this->reciboEmitidoId = null;
    }

    // -------------------------------------------------------------------------
    // Modal Detalles de pago por estudiante
    // -------------------------------------------------------------------------

    public function abrirModalDetallesPago(int $estudianteId, CobrosService $service): void
    {
        if (! $this->tablasDisponibles) {
            session()->flash('error_cobros', 'Las tablas del módulo de cobros aún no están disponibles.');

            return;
        }

        try {
            $this->detallesPagoEstudiante = $service->cargarResumenEstudiante($this->docente(), $estudianteId, $this->periodoFiltroIdInt());
            $this->modalDetallesPagoAbierto = true;
        } catch (ValidationException $e) {
            session()->flash('error_cobros', collect($e->errors())->flatten()->first() ?? 'No se pudieron cargar los detalles de pago.');
        }
    }

    public function cerrarModalDetallesPago(): void
    {
        $this->modalDetallesPagoAbierto = false;
        $this->detallesPagoEstudiante = null;
    }

    public function pagarDesdeDetalles(int $estudianteId, ?int $cobroId = null): void
    {
        $this->cerrarModalDetallesPago();
        $this->abrirModalPago($estudianteId, $cobroId);
    }

    public function solicitarEliminarPago(int $pagoId): void
    {
        $resumen = '';
        $estudianteId = null;

        if (is_array($this->detallesPagoEstudiante)) {
            $estudianteId = isset($this->detallesPagoEstudiante['estudiante']['id'])
                ? (int) $this->detallesPagoEstudiante['estudiante']['id']
                : null;

            foreach ((array) ($this->detallesPagoEstudiante['pagos_anteriores'] ?? []) as $pago) {
                if ((int) ($pago['id'] ?? 0) === $pagoId) {
                    $recibo = (string) ($pago['numero_recibo'] ?? '#'.$pagoId);
                    $concepto = (string) ($pago['concepto'] ?? 'Pago');
                    $monto = CobrosPresentacion::formatearCop((int) ($pago['monto'] ?? 0), true);
                    $resumen = "{$recibo} · {$concepto} ({$monto})";
                    break;
                }
            }
        }

        if ($resumen === '') {
            $resumen = "Pago #{$pagoId}";
        }

        $this->pagoEliminarId = $pagoId;
        $this->pagoEliminarResumen = $resumen;
        $this->pagoEliminarEstudianteId = $estudianteId;
    }

    public function cancelarEliminarPago(): void
    {
        $this->pagoEliminarId = null;
        $this->pagoEliminarResumen = '';
        $this->pagoEliminarEstudianteId = null;
    }

    public function confirmarEliminarPago(CobrosService $service): void
    {
        if ($this->pagoEliminarId === null) {
            return;
        }

        $pagoId = $this->pagoEliminarId;
        $estudianteId = $this->pagoEliminarEstudianteId;

        try {
            $service->eliminarPago($this->docente(), $pagoId);
            $this->cancelarEliminarPago();
            $this->cargarDatos($service);
            $this->despacharBadgeMora();

            if ($this->modalDetallesPagoAbierto && $estudianteId !== null && $estudianteId > 0) {
                $this->detallesPagoEstudiante = $service->cargarResumenEstudiante($this->docente(), $estudianteId, $this->periodoFiltroIdInt());
            }

            session()->flash('mensaje_cobros', 'Registro de pago eliminado correctamente.');
        } catch (ValidationException $e) {
            $this->cancelarEliminarPago();
            session()->flash('error_cobros', collect($e->errors())->flatten()->first() ?? 'No fue posible eliminar el pago.');
        }
    }

    // -------------------------------------------------------------------------
    // Recordatorio de mora y Escape
    // -------------------------------------------------------------------------

    public function recordarPago(int $cobroId, CobrosService $service): void
    {
        try {
            $service->enviarRecordatorioMora($this->docente(), $cobroId);
            $this->cargarDatos($service);
            session()->flash('mensaje_cobros', 'Recordatorio de pago enviado al estudiante.');
        } catch (ValidationException $e) {
            session()->flash('error_cobros', collect($e->errors())->flatten()->first() ?? 'No fue posible enviar el recordatorio.');
        }
    }

    public function cerrarModalSuperior(): void
    {
        if ($this->pagoEliminarId !== null) {
            $this->cancelarEliminarPago();

            return;
        }

        if ($this->tarifaEliminarId !== null) {
            $this->cancelarEliminarTarifa();

            return;
        }

        if ($this->modalReciboAbierto) {
            $this->cerrarModalRecibo();

            return;
        }

        if ($this->modalDetallesPagoAbierto) {
            $this->cerrarModalDetallesPago();

            return;
        }

        if ($this->modalPagoAbierto) {
            $this->cerrarModalPago();

            return;
        }

        if ($this->modalDescuentosAbierto) {
            $this->cerrarModalDescuentos();

            return;
        }

        if ($this->modalReglaAbierto) {
            $this->cerrarModalRegla();

            return;
        }

        if ($this->modalTarifaAbierto) {
            $this->cerrarModalTarifa();
        }
    }

    // -------------------------------------------------------------------------
    // Renderizado (0 SQL)
    // -------------------------------------------------------------------------

    public function render()
    {
        $cobrosFiltrados = $this->filtrarCobrosEnMemoria();
        $totalFiltrados = count($cobrosFiltrados);
        $totalPaginas = $this->calcularTotalPaginas($cobrosFiltrados);
        $pagina = max(1, min($totalPaginas, $this->paginaActual));
        $offset = ($pagina - 1) * $this->porPagina;
        $cobrosPagina = array_slice($cobrosFiltrados, $offset, $this->porPagina);

        $descuentosVigentesCount = count(array_filter(
            $this->descuentos,
            static fn (array $d): bool => ($d['estado_vigencia'] ?? '') === 'vigente'
        ));

        $estudiantesFiltradosPago = $this->filtrarEstudiantesPagoEnMemoria();
        $estudiantesFiltradosBeca = $this->filtrarEstudiantesBecaEnMemoria();
        $estudianteBecaSeleccionado = null;

        if ($this->descEstudianteId !== '') {
            $estBecaId = (int) $this->descEstudianteId;

            foreach ($this->estudiantesOpciones as $estOpt) {
                if ((int) ($estOpt['id'] ?? 0) === $estBecaId) {
                    $estudianteBecaSeleccionado = $estOpt;
                    break;
                }
            }
        }

        $conceptoSeleccionado = $this->obtenerConceptoSeleccionado();
        $resumenPagoCalc = $this->calcularResumenPagoActual($conceptoSeleccionado);

        $programaSeleccionadoPago = null;
        if ($this->pagoProgramaId !== '') {
            foreach ($this->programasActivos as $progOpt) {
                if ((string) ($progOpt['id'] ?? '') === $this->pagoProgramaId) {
                    $programaSeleccionadoPago = $progOpt;
                    break;
                }
            }
        }

        $tarifaEliminarNombre = '';

        if ($this->tarifaEliminarId !== null) {
            $tarifaEliminar = $this->buscarTarifaPorId($this->tarifaEliminarId);
            $tarifaEliminarNombre = (string) ($tarifaEliminar['nombre'] ?? '');
        }

        $tarifaEditandoTieneDescuento = false;

        if ($this->tarifaEditandoId !== null) {
            $tarifaActual = $this->buscarTarifaPorId($this->tarifaEditandoId);
            $tarifaEditandoTieneDescuento = is_array($tarifaActual['descuento_vigente'] ?? null);
        }

        return view('components.docente.⚡cobros-pagos', [
            'cobrosPagina' => $cobrosPagina,
            'totalFiltrados' => $totalFiltrados,
            'pagina' => $pagina,
            'totalPaginas' => $totalPaginas,
            'desdeItem' => $totalFiltrados > 0 ? $offset + 1 : 0,
            'hastaItem' => min($offset + $this->porPagina, $totalFiltrados),
            'descuentosVigentesCount' => $descuentosVigentesCount,
            'estudiantesFiltradosPago' => $estudiantesFiltradosPago,
            'estudiantesFiltradosBeca' => $estudiantesFiltradosBeca,
            'estudianteBecaSeleccionado' => $estudianteBecaSeleccionado,
            'conceptoSeleccionado' => $conceptoSeleccionado,
            'programaSeleccionadoPago' => $programaSeleccionadoPago,
            'resumenPagoCalc' => $resumenPagoCalc,
            'tarifaEliminarNombre' => $tarifaEliminarNombre,
            'tarifaEditandoTieneDescuento' => $tarifaEditandoTieneDescuento,
        ])->layout('layouts.docente');
    }

    // -------------------------------------------------------------------------
    // Helpers internos
    // -------------------------------------------------------------------------

    private function docente(): Docente
    {
        if ($this->docenteCache !== null) {
            return $this->docenteCache;
        }

        $docente = Auth::user()?->docente;

        abort_unless(
            $docente,
            403,
            'El usuario no tiene un registro de docente.'
        );

        return $this->docenteCache = $docente;
    }

    private function cargarDatos(CobrosService $service): void
    {
        $datos = $service->cargarDashboardDocente($this->docente());

        $config = (array) ($datos['configuracion'] ?? []);
        $this->moduloActivo = (bool) ($config['modulo_activo'] ?? false);
        $this->reglaCobro = [
            'dia_cobro_mensual' => (int) ($config['dia_cobro_mensual'] ?? 1),
            'interes_mora_porcentaje' => (float) ($config['interes_mora_porcentaje'] ?? 0),
            'dias_gracia_mora' => (int) ($config['dias_gracia_mora'] ?? 5),
        ];
        $this->kpis = (array) ($datos['kpis'] ?? $this->kpis);
        $this->gruposOpciones = (array) ($datos['grupos'] ?? []);
        $this->periodosActivos = (array) ($datos['periodos_activos'] ?? []);
        $this->programasActivos = (array) ($datos['programas_activos'] ?? []);
        $this->estudiantesOpciones = (array) ($datos['estudiantes'] ?? []);

        $tarifas = (array) ($datos['tarifas'] ?? []);
        $descuentos = (array) ($datos['descuentos'] ?? []);
        $cobros = (array) ($datos['cobros'] ?? []);

        $periodoId = $this->periodoFiltroIdInt();
        if ($periodoId !== null && CobrosService::columnasPeriodoYAlertaMesSiguienteDisponibles()) {
            $this->filtrarDatosPorPeriodo($periodoId, $tarifas, $descuentos, $cobros);
            $this->kpis = $this->recalcularKpisDesdeCobros($cobros);
        }

        $this->tarifas = $tarifas;
        $this->descuentos = $descuentos;
        $this->cobros = $cobros;
    }

    /**
     * @param  array<int, array<string, mixed>>  $tarifas
     * @param  array<int, array<string, mixed>>  $descuentos
     * @param  array<int, array<string, mixed>>  $cobros
     */
    private function filtrarDatosPorPeriodo(int $periodoId, array &$tarifas, array &$descuentos, array &$cobros): void
    {
        $soportaGrupoPeriodo = Grupo::columnaPeriodoDisponible();
        $grupoIdsPeriodo = $soportaGrupoPeriodo
            ? Grupo::query()
                ->where('docente_id', (int) $this->docente()->id)
                ->where('periodo_id', $periodoId)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all()
            : [];

        $tarifaPorId = [];
        foreach ($tarifas as $t) {
            $tarifaPorId[(int) ($t['id'] ?? 0)] = $t;
        }

        $tarifasFiltradas = [];
        $tarifaIdsFiltradas = [];
        $tarifaTienePeriodoExplicito = [];

        foreach ($tarifas as $tarifa) {
            $tid = (int) ($tarifa['id'] ?? 0);
            $pId = $tarifa['periodo_id'] ?? null;

            if ($pId === null && ! empty($tarifa['tarifa_origen_id'])) {
                $origen = $tarifaPorId[(int) $tarifa['tarifa_origen_id']] ?? null;
                $pId = $origen['periodo_id'] ?? null;
            }

            $gId = $tarifa['grupo_id'] ?? null;

            if ($pId !== null) {
                $coincide = (int) $pId === $periodoId;
                $tarifaTienePeriodoExplicito[$tid] = true;
            } else {
                // Tarifa legada sin periodo_id: se mantiene visible salvo que esté ligada a un grupo de otro período.
                $coincide = $gId === null || ! $soportaGrupoPeriodo || in_array((int) $gId, $grupoIdsPeriodo, true);
                $tarifaTienePeriodoExplicito[$tid] = false;
            }

            if ($coincide) {
                $tarifasFiltradas[] = $tarifa;
                $tarifaIdsFiltradas[$tid] = true;
            }
        }

        $descuentosFiltrados = array_values(array_filter(
            $descuentos,
            static function (array $desc) use ($tarifaIdsFiltradas): bool {
                $tid = $desc['tarifa_cobro_id'] ?? null;

                return $tid === null || isset($tarifaIdsFiltradas[(int) $tid]);
            }
        ));

        $cobrosFiltrados = array_values(array_filter(
            $cobros,
            static function (array $cobro) use ($tarifaIdsFiltradas, $tarifaTienePeriodoExplicito, $soportaGrupoPeriodo, $grupoIdsPeriodo): bool {
                $tid = (int) ($cobro['tarifa_cobro_id'] ?? 0);

                if (! isset($tarifaIdsFiltradas[$tid])) {
                    return false;
                }

                if (! ($tarifaTienePeriodoExplicito[$tid] ?? false) && $soportaGrupoPeriodo) {
                    $gId = $cobro['grupo_id'] ?? null;

                    return $gId === null || in_array((int) $gId, $grupoIdsPeriodo, true);
                }

                return true;
            }
        ));

        $tarifas = $tarifasFiltradas;
        $descuentos = $descuentosFiltrados;
        $cobros = $cobrosFiltrados;
    }

    /**
     * @param  array<int, array<string, mixed>>  $cobros
     * @return array<string, int>
     */
    private function recalcularKpisDesdeCobros(array $cobros): array
    {
        $cobrosContables = array_values(array_filter(
            $cobros,
            static fn (array $c): bool => ! (bool) ($c['excluido_por_plan_dependiente'] ?? false)
        ));

        $cobroIds = array_values(array_filter(array_map(
            static fn (array $c): int => (int) ($c['id'] ?? 0),
            $cobros
        )));

        $pagosResumen = $cobroIds !== []
            ? PagoCobro::query()
                ->where('docente_id', (int) $this->docente()->id)
                ->whereIn('cobro_estudiante_id', $cobroIds)
                ->selectRaw('COALESCE(SUM(monto), 0) as total, COUNT(*) as cantidad')
                ->first()
            : null;

        $recaudadoTotal = (int) ($pagosResumen?->total ?? 0);
        $pagosRecibidosCount = (int) ($pagosResumen?->cantidad ?? 0);
        $porRecaudar = 0;
        $idsEnMora = [];
        $cobrosPorEst = [];

        foreach ($cobrosContables as $c) {
            $estId = (int) ($c['estudiante_id'] ?? 0);
            $saldo = (int) ($c['saldo'] ?? 0);
            $estado = (string) ($c['estado'] ?? '');
            $porRecaudar += $saldo;

            $cobrosPorEst[$estId][] = [
                'saldo' => $saldo,
                'pagado' => (int) ($c['pagado'] ?? 0),
                'estado' => $estado,
                'tarifa_tipo' => (string) ($c['tarifa_tipo'] ?? TarifaCobro::TIPO_OTRO),
                'financiar_a_meses' => (bool) ($c['financiar_a_meses'] ?? false),
            ];

            if ($estado === CobroEstudiante::ESTADO_EN_MORA && $saldo > 0) {
                $idsEnMora[$estId] = true;
            }
        }

        $baseRecaudo = $recaudadoTotal + $porRecaudar;
        $porcentajeRecaudo = $baseRecaudo > 0 ? (int) round(($recaudadoTotal / $baseRecaudo) * 100) : 0;

        $totalEstudiantes = count($cobrosPorEst);
        $estudiantesAlDia = 0;

        foreach ($cobrosPorEst as $items) {
            $financiarEst = (bool) ($items[0]['financiar_a_meses'] ?? false);
            $estadoCons = CobrosService::resolverEstadoConsolidadoEstudiante($items, $financiarEst);

            if ($estadoCons === CobroEstudiante::ESTADO_AL_DIA) {
                $estudiantesAlDia++;
            }
        }

        return [
            'recaudado_total' => $recaudadoTotal,
            'por_recaudar' => $porRecaudar,
            'pagos_recibidos_count' => $pagosRecibidosCount,
            'porcentaje_recaudo' => $porcentajeRecaudo,
            'estudiantes_en_mora' => count($idsEnMora),
            'estudiantes_al_dia' => $estudiantesAlDia,
            'total_estudiantes' => $totalEstudiantes,
            'porcentaje_al_dia' => $totalEstudiantes > 0 ? (int) round(($estudiantesAlDia / $totalEstudiantes) * 100) : 0,
        ];
    }

    private function despacharBadgeMora(): void
    {
        $conteo = 0;

        if ($this->moduloActivo) {
            foreach ($this->cobros as $cobro) {
                if (
                    ! (bool) ($cobro['excluido_por_plan_dependiente'] ?? false)
                    && ($cobro['estado'] ?? '') === CobroEstudiante::ESTADO_EN_MORA
                    && (int) ($cobro['saldo'] ?? 0) > 0
                ) {
                    $conteo++;
                }
            }
        }

        $this->dispatch('cobros-docente-badge-actualizado', conteo: $conteo);
    }

    private function recargarSoloDescuentos(CobrosService $service): void
    {
        $datos = $service->cargarDescuentosDocente($this->docente());
        $descuentos = $datos['descuentos'];
        $vigentePorTarifa = $datos['descuento_vigente_por_tarifa'];

        if ($this->periodoFiltroIdInt() !== null && CobrosService::columnasPeriodoYAlertaMesSiguienteDisponibles()) {
            $tarifaIdsFiltradas = [];
            foreach ($this->tarifas as $t) {
                $tarifaIdsFiltradas[(int) ($t['id'] ?? 0)] = true;
            }
            $descuentos = array_values(array_filter(
                $descuentos,
                static function (array $desc) use ($tarifaIdsFiltradas): bool {
                    $tid = $desc['tarifa_cobro_id'] ?? null;

                    return $tid === null || isset($tarifaIdsFiltradas[(int) $tid]);
                }
            ));
        }

        $this->descuentos = $descuentos;

        foreach ($this->tarifas as $idx => $tarifa) {
            $tid = (int) ($tarifa['id'] ?? 0);
            $this->tarifas[$idx]['descuento_vigente'] = $vigentePorTarifa[$tid] ?? null;
        }
    }

    private function tipoTarifaUsaPeriodo(string $tipo): bool
    {
        return in_array($tipo, [
            TarifaCobro::TIPO_MATRICULA,
            TarifaCobro::TIPO_MENSUALIDAD,
            TarifaCobro::TIPO_PAGO_CONTADO,
            TarifaCobro::TIPO_OTRO,
        ], true);
    }

    private function aplicarFechasDesdePeriodoSeleccionado(bool $forzar = false): void
    {
        if ($this->tarifaPeriodoId === '') {
            return;
        }

        $periodo = null;

        foreach ($this->periodosActivos as $p) {
            if ((int) ($p['id'] ?? 0) === (int) $this->tarifaPeriodoId) {
                $periodo = $p;
                break;
            }
        }

        if ($periodo === null) {
            return;
        }

        if ($this->tarifaTipo === TarifaCobro::TIPO_MATRICULA) {
            if ($forzar || $this->tarifaFechaInicioPagos === '') {
                $this->tarifaFechaInicioPagos = (string) ($periodo['matricula_inicio'] ?? '');
            }

            if ($forzar || $this->tarifaFechaLimite === '') {
                $this->tarifaFechaLimite = (string) ($periodo['matricula_fin'] ?? '');
            }
        } elseif ($this->tarifaTipo === TarifaCobro::TIPO_PAGO_CONTADO) {
            if ($forzar || $this->tarifaFechaInicioPagos === '') {
                $this->tarifaFechaInicioPagos = (string) ($periodo['clases_inicio'] ?? '');
            }

            if ($forzar || $this->tarifaFechaLimite === '') {
                $this->tarifaFechaLimite = (string) ($periodo['clases_fin'] ?? '');
            }
        }
    }

    private function recalcularValorMensualidadDesdeOrigen(): void
    {
        if ($this->tarifaTipo !== TarifaCobro::TIPO_MENSUALIDAD) {
            return;
        }

        if ($this->tarifaOrigenId === '') {
            $this->tarifaValor = '';

            return;
        }

        $tarifaOrigen = $this->buscarTarifaPorId((int) $this->tarifaOrigenId);

        if ($tarifaOrigen === null) {
            $this->tarifaValor = '';

            return;
        }

        $numCuotas = max(1, min(12, (int) $this->tarifaNumeroCuotas));
        $valorOrigen = (int) ($tarifaOrigen['valor'] ?? 0);
        $this->tarifaValor = $valorOrigen > 0
            ? (string) max(1, (int) round($valorOrigen / $numCuotas))
            : '';
    }

    private function recalcularMontoCuotaAuto(bool $forzar = false): void
    {
        if ($this->tarifaMontoCuotaEditadoManual && ! $forzar) {
            return;
        }

        $usaCuotas = ! in_array($this->tarifaTipo, [
            TarifaCobro::TIPO_MATRICULA,
            TarifaCobro::TIPO_MENSUALIDAD,
            TarifaCobro::TIPO_PAGO_CONTADO,
        ], true) && $this->tarifaPagoACuotas;

        if (! $usaCuotas) {
            return;
        }

        $valor = $this->limpiarEnteroCop($this->tarifaValor);
        $cuotas = max(2, min(12, (int) $this->tarifaNumeroCuotas));

        if ($valor <= 0) {
            $this->tarifaMontoCuota = '';

            return;
        }

        $this->tarifaMontoCuota = (string) ((int) round($valor / $cuotas));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function filtrarCobrosEnMemoria(): array
    {
        $busqueda = mb_strtolower(trim($this->busqueda));
        $filtroConcepto = $this->filtroConcepto;
        $filtroEstado = $this->filtroEstado;

        $porConcepto = array_values(array_filter(
            $this->cobros,
            static fn (array $cobro): bool => $filtroConcepto === 'todos'
                ? ! (bool) ($cobro['excluido_por_plan_dependiente'] ?? false)
                : (string) ($cobro['tarifa_cobro_id'] ?? '') === $filtroConcepto
        ));

        $agrupados = [];

        foreach ($porConcepto as $cobro) {
            $estId = (int) ($cobro['estudiante_id'] ?? 0);

            if (! isset($agrupados[$estId])) {
                $agrupados[$estId] = [
                    'estudiante_id' => $estId,
                    'estudiante_nombre' => (string) ($cobro['estudiante_nombre'] ?? 'Estudiante'),
                    'estudiante_email' => (string) ($cobro['estudiante_email'] ?? ''),
                    'estudiante_codigo' => (string) ($cobro['estudiante_codigo'] ?? ''),
                    'estudiante_carrera' => (string) ($cobro['estudiante_carrera'] ?? ''),
                    'grupos_label' => (string) ($cobro['grupos_label'] ?? ''),
                    'iniciales' => (string) ($cobro['iniciales'] ?? 'E'),
                    'color_avatar' => (string) ($cobro['color_avatar'] ?? 'bg-blue-100 text-blue-700'),
                    'cobros' => [],
                ];
            }

            $agrupados[$estId]['cobros'][] = $cobro;
        }

        $filasConsolidadas = [];

        foreach ($agrupados as $grupo) {
            /** @var array<int, array<string, mixed>> $lista */
            $lista = $grupo['cobros'];

            $valorNeto = 0;
            $pagado = 0;
            $saldo = 0;
            $descuentoAplicado = 0;
            $cuotaMatriculaIncluida = 0;
            $cobrosPendientes = [];
            $ultimoPagoId = null;
            $ultimoRecordatorioTexto = null;
            $cobroMoraId = null;
            $proximaFecha = null;

            foreach ($lista as $c) {
                $cSaldo = (int) ($c['saldo'] ?? 0);
                $valorNeto += (int) ($c['valor_neto'] ?? 0);
                $pagado += (int) ($c['pagado'] ?? 0);
                $saldo += $cSaldo;
                $descuentoAplicado += (int) ($c['descuento_aplicado'] ?? 0);

                if ($cSaldo > 0) {
                    $cobrosPendientes[] = $c;
                    $cuotaMatriculaIncluida += (int) ($c['cuota_matricula_incluida'] ?? 0);

                    if (($c['estado'] ?? '') === CobroEstudiante::ESTADO_EN_MORA && $cobroMoraId === null) {
                        $cobroMoraId = (int) $c['id'];
                    }

                    $fechaVenc = $c['fecha_vencimiento'] ?? null;

                    if (is_string($fechaVenc) && $fechaVenc !== '' && ($proximaFecha === null || $fechaVenc < $proximaFecha)) {
                        $proximaFecha = $fechaVenc;
                    }
                }

                $pagoId = isset($c['ultimo_pago_id']) ? (int) $c['ultimo_pago_id'] : 0;

                if ($pagoId > 0 && ($ultimoPagoId === null || $pagoId > $ultimoPagoId)) {
                    $ultimoPagoId = $pagoId;
                }

                $rec = $c['ultimo_recordatorio_texto'] ?? null;

                if (is_string($rec) && $rec !== '' && $ultimoRecordatorioTexto === null) {
                    $ultimoRecordatorioTexto = $rec;
                }
            }

            if ($filtroConcepto === 'todos') {
                $fuenteConceptos = $cobrosPendientes !== [] ? $cobrosPendientes : $lista;
                usort($fuenteConceptos, static function (array $a, array $b): int {
                    $prioA = ($a['tarifa_tipo'] ?? '') === TarifaCobro::TIPO_MATRICULA ? 0 : 1;
                    $prioB = ($b['tarifa_tipo'] ?? '') === TarifaCobro::TIPO_MATRICULA ? 0 : 1;

                    if ($prioA !== $prioB) {
                        return $prioA <=> $prioB;
                    }

                    return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
                });

                $nombresUnicos = [];

                foreach ($fuenteConceptos as $c) {
                    $nombreTarifa = trim((string) ($c['tarifa_nombre'] ?? $c['etiqueta_concepto'] ?? ''));

                    if ($nombreTarifa !== '' && ! in_array($nombreTarifa, $nombresUnicos, true)) {
                        $nombresUnicos[] = $nombreTarifa;
                    }
                }

                $conceptosLabel = $nombresUnicos !== [] ? implode(' + ', $nombresUnicos) : '—';
            } else {
                if (count($lista) === 1) {
                    $conceptosLabel = (string) ($lista[0]['etiqueta_concepto'] ?? $lista[0]['tarifa_nombre'] ?? '—');
                } else {
                    $nombreBase = (string) ($lista[0]['tarifa_nombre'] ?? 'Concepto');
                    $pendCount = count($cobrosPendientes);
                    $conceptosLabel = $pendCount > 0
                        ? $nombreBase.' ('.$pendCount.' '.($pendCount === 1 ? 'cuota pendiente' : 'cuotas pendientes').')'
                        : $nombreBase.' ('.count($lista).' cuotas)';
                }
            }

            $cobroPrincipalId = null;

            if ($cobrosPendientes !== []) {
                usort($cobrosPendientes, static function (array $a, array $b): int {
                    $prioA = match (true) {
                        ($a['estado'] ?? '') === CobroEstudiante::ESTADO_EN_MORA => 0,
                        ($a['tarifa_tipo'] ?? '') === TarifaCobro::TIPO_MATRICULA => 1,
                        default => 2,
                    };
                    $prioB = match (true) {
                        ($b['estado'] ?? '') === CobroEstudiante::ESTADO_EN_MORA => 0,
                        ($b['tarifa_tipo'] ?? '') === TarifaCobro::TIPO_MATRICULA => 1,
                        default => 2,
                    };

                    if ($prioA !== $prioB) {
                        return $prioA <=> $prioB;
                    }

                    $fechaA = (string) ($a['fecha_vencimiento'] ?? '9999-12-31');
                    $fechaB = (string) ($b['fecha_vencimiento'] ?? '9999-12-31');

                    return $fechaA <=> $fechaB;
                });
                $cobroPrincipalId = (int) $cobrosPendientes[0]['id'];
            }

            $financiarAMesesEst = (bool) ($lista[0]['financiar_a_meses'] ?? false);
            $estadoConsolidado = CobrosService::resolverEstadoConsolidadoEstudiante($lista, $financiarAMesesEst);

            $fila = [
                'id' => (int) $grupo['estudiante_id'],
                'estudiante_id' => (int) $grupo['estudiante_id'],
                'estudiante_nombre' => $grupo['estudiante_nombre'],
                'estudiante_email' => $grupo['estudiante_email'],
                'estudiante_codigo' => $grupo['estudiante_codigo'],
                'estudiante_carrera' => $grupo['estudiante_carrera'],
                'grupos_label' => $grupo['grupos_label'],
                'iniciales' => $grupo['iniciales'],
                'color_avatar' => $grupo['color_avatar'],
                'conceptos_label' => $conceptosLabel,
                'valor_neto' => $valorNeto,
                'pagado' => $pagado,
                'saldo' => $saldo,
                'descuento_aplicado' => $descuentoAplicado,
                'cuota_matricula_incluida' => $cuotaMatriculaIncluida,
                'cobros_pendientes_count' => count($cobrosPendientes),
                'proxima_fecha_vencimiento' => $proximaFecha,
                'cobro_principal_id' => $cobroPrincipalId,
                'cobro_mora_id' => $cobroMoraId,
                'ultimo_pago_id' => $ultimoPagoId,
                'ultimo_recordatorio_texto' => $ultimoRecordatorioTexto,
                'estado' => $estadoConsolidado,
            ];

            if ($filtroEstado !== 'todos' && $fila['estado'] !== $filtroEstado) {
                continue;
            }

            if ($busqueda !== '') {
                $texto = mb_strtolower(implode(' ', [
                    $fila['estudiante_nombre'],
                    $fila['estudiante_email'],
                    $fila['estudiante_codigo'],
                    $fila['estudiante_carrera'],
                    $fila['conceptos_label'],
                    $fila['grupos_label'],
                ]));

                if (! str_contains($texto, $busqueda)) {
                    continue;
                }
            }

            $filasConsolidadas[] = $fila;
        }

        usort($filasConsolidadas, static function (array $a, array $b): int {
            $ordenEstado = [
                CobroEstudiante::ESTADO_EN_MORA => 0,
                CobroEstudiante::ESTADO_ABONO => 1,
                CobroEstudiante::ESTADO_PENDIENTE => 2,
                CobroEstudiante::ESTADO_EN_ESPERA => 3,
                CobroEstudiante::ESTADO_AL_DIA => 4,
            ];
            $pA = $ordenEstado[$a['estado']] ?? 5;
            $pB = $ordenEstado[$b['estado']] ?? 5;

            if ($pA !== $pB) {
                return $pA <=> $pB;
            }

            return strcasecmp((string) $a['estudiante_nombre'], (string) $b['estudiante_nombre']);
        });

        return $filasConsolidadas;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function calcularTotalPaginas(array $items): int
    {
        return max(1, (int) ceil(count($items) / max(1, $this->porPagina)));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function filtrarEstudiantesPagoEnMemoria(): array
    {
        if (trim($this->pagoBuscarEstudiante) === '') {
            return [];
        }

        $locales = $this->filtrarEstudiantesEnMemoriaPorQuery($this->pagoBuscarEstudiante);
        if ($this->estudiantesBusquedaExternosPago === []) {
            return $locales;
        }

        $idsLocales = array_fill_keys(
            array_map(static fn (array $e): int => (int) ($e['id'] ?? 0), $locales),
            true
        );

        foreach ($this->estudiantesBusquedaExternosPago as $ext) {
            $extId = (int) ($ext['id'] ?? 0);
            if ($extId > 0 && ! isset($idsLocales[$extId])) {
                $locales[] = $ext;
            }
        }

        return array_slice($locales, 0, 12);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function filtrarEstudiantesBecaEnMemoria(): array
    {
        return $this->filtrarEstudiantesEnMemoriaPorQuery($this->descBuscarEstudiante);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function filtrarEstudiantesEnMemoriaPorQuery(string $query): array
    {
        $busqueda = mb_strtolower(trim($query));

        if ($busqueda === '') {
            return [];
        }

        return array_values(array_slice(array_filter(
            $this->estudiantesOpciones,
            static function (array $est) use ($busqueda): bool {
                $texto = mb_strtolower(implode(' ', [
                    (string) ($est['nombre'] ?? ''),
                    (string) ($est['email'] ?? ''),
                    (string) ($est['codigo'] ?? ''),
                    (string) ($est['carrera'] ?? ''),
                    (string) ($est['periodos_label'] ?? ''),
                    (string) ($est['grupos_label'] ?? ''),
                ]));

                return str_contains($texto, $busqueda);
            }
        ), 0, 12));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buscarTarifaPorId(int $tarifaId): ?array
    {
        foreach ($this->tarifas as $tarifa) {
            if ((int) ($tarifa['id'] ?? 0) === $tarifaId) {
                return $tarifa;
            }
        }

        return null;
    }

    /**
     * @return array{tipo: string, id: int}|null
     */
    private function parsearConceptoKey(string $key): ?array
    {
        if (! str_contains($key, ':')) {
            return null;
        }

        [$tipo, $idRaw] = explode(':', $key, 2);
        $id = (int) $idRaw;

        if (! in_array($tipo, ['cobro', 'tarifa'], true) || $id <= 0) {
            return null;
        }

        return ['tipo' => $tipo, 'id' => $id];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function obtenerConceptoSeleccionado(): ?array
    {
        if ($this->resumenEstudiantePago === null) {
            return null;
        }

        $parsed = $this->parsearConceptoKey($this->pagoConceptoKey);

        if ($parsed === null) {
            return null;
        }

        if ($parsed['tipo'] === 'cobro') {
            foreach ($this->resumenEstudiantePago['cobros_pendientes'] ?? [] as $cobro) {
                if ((int) ($cobro['id'] ?? 0) === $parsed['id']) {
                    return [
                        'tipo_key' => 'cobro',
                        'id' => (int) $cobro['id'],
                        'tarifa_cobro_id' => (int) ($cobro['tarifa_cobro_id'] ?? 0),
                        'tarifa_origen_id' => isset($cobro['tarifa_origen_id']) && $cobro['tarifa_origen_id'] !== null
                            ? (int) $cobro['tarifa_origen_id']
                            : null,
                        'tarifa_tipo' => (string) ($cobro['tarifa_tipo'] ?? TarifaCobro::TIPO_OTRO),
                        'tarifa_nombre' => (string) ($cobro['tarifa_nombre'] ?? $cobro['etiqueta_concepto'] ?? ''),
                        'etiqueta' => (string) ($cobro['etiqueta_concepto'] ?? 'Cobro'),
                        'numero_cuota' => max(1, (int) ($cobro['numero_cuota'] ?? 1)),
                        'total_cuotas' => max(1, (int) ($cobro['total_cuotas'] ?? 1)),
                        'saldo_base' => (int) ($cobro['saldo'] ?? 0),
                        'valor_original' => (int) ($cobro['valor_original'] ?? 0),
                        'pagado' => (int) ($cobro['pagado'] ?? 0),
                        'permitir_abonos' => (bool) ($cobro['permitir_abonos'] ?? true),
                        'abono_minimo' => $cobro['abono_minimo'] ?? null,
                        'cuota_matricula_incluida' => (int) ($cobro['cuota_matricula_incluida'] ?? 0),
                        'distribuir_en_mensualidades' => (bool) ($cobro['distribuir_en_mensualidades'] ?? false),
                        'es_matricula_distribuida_pagable' => (bool) ($cobro['es_matricula_distribuida_pagable'] ?? false),
                        'fecha_vencimiento' => $cobro['fecha_vencimiento'] ?? null,
                        'becas_activas' => is_array($cobro['becas_activas'] ?? null) ? $cobro['becas_activas'] : [],
                        'descuentos_activos' => is_array($cobro['descuentos_activos'] ?? null)
                            ? $cobro['descuentos_activos']
                            : (is_array($cobro['descuento_activo'] ?? null) ? [$cobro['descuento_activo']] : []),
                        'descuento_activo' => $cobro['descuento_activo'] ?? null,
                    ];
                }
            }

            return null;
        }

        foreach ($this->resumenEstudiantePago['tarifas_opcionales'] ?? [] as $tarifa) {
            if ((int) ($tarifa['id'] ?? 0) === $parsed['id']) {
                $valorBase = ((bool) ($tarifa['pago_a_cuotas'] ?? false) && (int) ($tarifa['monto_cuota'] ?? 0) > 0)
                    ? (int) $tarifa['monto_cuota']
                    : (int) ($tarifa['valor'] ?? 0);
                $cuotaMatriculaIncluida = (int) ($tarifa['cuota_matricula_incluida'] ?? 0);
                $valorTotal = $valorBase + $cuotaMatriculaIncluida;

                return [
                    'tipo_key' => 'tarifa',
                    'id' => (int) $tarifa['id'],
                    'tarifa_cobro_id' => (int) $tarifa['id'],
                    'tarifa_origen_id' => isset($tarifa['tarifa_origen_id']) && $tarifa['tarifa_origen_id'] !== null
                        ? (int) $tarifa['tarifa_origen_id']
                        : null,
                    'tarifa_tipo' => (string) ($tarifa['tipo'] ?? TarifaCobro::TIPO_OTRO),
                    'tarifa_nombre' => (string) ($tarifa['nombre'] ?? ''),
                    'etiqueta' => (string) ($tarifa['nombre'] ?? 'Concepto'),
                    'numero_cuota' => 1,
                    'total_cuotas' => max(1, (int) ($tarifa['total_cuotas'] ?? $tarifa['numero_cuotas'] ?? 1)),
                    'saldo_base' => $valorTotal,
                    'valor_original' => $valorTotal,
                    'pagado' => 0,
                    'permitir_abonos' => (bool) ($tarifa['permitir_abonos'] ?? true),
                    'abono_minimo' => $tarifa['abono_minimo'] ?? null,
                    'cuota_matricula_incluida' => $cuotaMatriculaIncluida,
                    'fecha_vencimiento' => null,
                    'becas_activas' => is_array($tarifa['becas_activas'] ?? null) ? $tarifa['becas_activas'] : [],
                    'descuentos_activos' => is_array($tarifa['descuentos_activos'] ?? null)
                        ? $tarifa['descuentos_activos']
                        : (is_array($tarifa['descuento_activo'] ?? null) ? [$tarifa['descuento_activo']] : []),
                    'descuento_activo' => $tarifa['descuento_activo'] ?? null,
                ];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $descuento
     */
    private function calcularMontoDescuento(array $descuento, int $montoBase): int
    {
        if ($montoBase <= 0) {
            return 0;
        }

        $valor = (int) ($descuento['valor'] ?? 0);

        if (($descuento['tipo_valor'] ?? '') === DescuentoCobro::TIPO_PORCENTAJE) {
            $calculado = (int) round(($montoBase * $valor) / 100);
        } else {
            $calculado = $valor;
        }

        return max(0, min($montoBase, $calculado));
    }

    /**
     * @param  array<string, mixed>  $descuento
     * @param  array<string, mixed>  $seleccion
     */
    private function calcularMontoDescuentoParaConcepto(array $descuento, array $seleccion): int
    {
        $origenSel = (int) ($seleccion['tarifa_origen_id'] ?? 0);
        $esHeredado = (bool) ($descuento['heredada_de_origen'] ?? false)
            || ($origenSel > 0 && (int) ($descuento['tarifa_cobro_id'] ?? 0) === $origenSel);

        return CobrosService::calcularMontoDescuentoCobro(
            (string) ($descuento['tipo_valor'] ?? ''),
            (int) ($descuento['valor'] ?? 0),
            (int) ($seleccion['saldo_base'] ?? 0),
            (int) ($seleccion['cuota_matricula_incluida'] ?? 0),
            $esHeredado,
            max(1, (int) ($seleccion['total_cuotas'] ?? 1)),
            max(1, (int) ($seleccion['numero_cuota'] ?? 1))
        );
    }

    /**
     * @param  array<string, mixed>  $beca
     * @param  array<string, mixed>  $seleccion
     */
    private function becaVigenteParaSeleccion(array $beca, array $seleccion): bool
    {
        $fi = (string) ($beca['fecha_inicio'] ?? '');
        $ff = (string) ($beca['fecha_fin'] ?? '');

        if ($fi === '' || $ff === '') {
            return false;
        }

        $fechaPagoRef = $this->pagoFecha !== '' ? $this->pagoFecha : $this->fechaHoyBogota();

        if ($fechaPagoRef >= $fi && $fechaPagoRef <= $ff) {
            return true;
        }

        $fechaVencRef = (string) ($seleccion['fecha_vencimiento'] ?? '');

        return $fechaVencRef !== '' && $fechaVencRef >= $fi && $fechaVencRef <= $ff;
    }

    /**
     * @param  array<string, mixed>|null  $concepto
     * @return array{beca_monto: int, descuento_monto: int, total_reduccion: int}
     */
    private function calcularDesgloseReduccionesPago(?array $concepto): array
    {
        $saldoBase = (int) ($concepto['saldo_base'] ?? 0);
        $cuotaMat = (int) ($concepto['cuota_matricula_incluida'] ?? 0);
        $baseCalculo = $cuotaMat > 0 ? max(0, $saldoBase - $cuotaMat) : max(0, $saldoBase);

        $becaMonto = ($this->aplicarBeca && $this->becaActivaPago !== null)
            ? min($baseCalculo, (int) ($this->becaActivaPago['monto_descuento'] ?? 0))
            : 0;
        $descRaw = ($this->aplicarDescuento && $this->descuentoActivoPago !== null)
            ? (int) ($this->descuentoActivoPago['monto_descuento'] ?? 0)
            : 0;
        $descuentoMonto = min($descRaw, max(0, $baseCalculo - $becaMonto));

        return [
            'beca_monto' => $becaMonto,
            'descuento_monto' => $descuentoMonto,
            'total_reduccion' => $becaMonto + $descuentoMonto,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $concepto
     * @return array<string, mixed>
     */
    private function calcularResumenPagoActual(?array $concepto): array
    {
        $saldoBase = (int) ($concepto['saldo_base'] ?? 0);
        $desglose = $this->calcularDesgloseReduccionesPago($concepto);
        $becaMonto = $desglose['beca_monto'];
        $descuentoMonto = $desglose['descuento_monto'];
        $totalAPagar = max(0, $saldoBase - $desglose['total_reduccion']);
        $montoRecibido = $this->limpiarEnteroCop($this->pagoMonto);
        $abonoMinimo = (int) ($concepto['abono_minimo'] ?? 0);
        $tarifaTipo = (string) ($concepto['tarifa_tipo'] ?? '');
        $tarifaNombre = (string) ($concepto['tarifa_nombre'] ?? $concepto['etiqueta'] ?? '');
        $estaMatriculado = (bool) ($this->resumenEstudiantePago['esta_matriculado'] ?? false);
        $bloqueadoPorMatricula = $concepto !== null
            && CobrosService::tipoRequiereMatriculaPrevia($tarifaTipo, $tarifaNombre)
            && ! $estaMatriculado;
        $mensualidadesPendientesCount = (int) ($this->resumenEstudiantePago['mensualidades_pendientes_count'] ?? 0);
        $cuotaMatriculaIncluida = (int) ($concepto['cuota_matricula_incluida'] ?? 0);
        $columnasDistribucionDisponibles = CobrosService::columnasDistribucionDisponibles();

        return [
            'saldo_base' => $saldoBase,
            'beca_monto' => $becaMonto,
            'descuento_monto' => $descuentoMonto,
            'total_reduccion' => $desglose['total_reduccion'],
            'es_beca_aplicada' => $becaMonto > 0,
            'total_a_pagar' => $totalAPagar,
            'monto_recibido' => $montoRecibido,
            'monto_ingresado' => $montoRecibido,
            'saldo_restante_abono' => max(0, $totalAPagar - $montoRecibido),
            'saldo_despues' => max(0, $totalAPagar - $montoRecibido),
            'tarifa_tipo' => $tarifaTipo,
            'abono_minimo' => $abonoMinimo,
            'pagado' => (int) ($concepto['pagado'] ?? 0),
            'permitir_abonos' => (bool) ($concepto['permitir_abonos'] ?? true),
            'esta_matriculado' => $estaMatriculado,
            'bloqueado_por_matricula' => $bloqueadoPorMatricula,
            'cuota_matricula_incluida' => $cuotaMatriculaIncluida,
            'es_matricula_distribuida_pagable' => (bool) ($concepto['es_matricula_distribuida_pagable'] ?? false),
            'columnas_distribucion_disponibles' => $columnasDistribucionDisponibles,
            'mensualidades_pendientes_count' => $mensualidadesPendientesCount,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function construirArrayReciboDesdeModelo(PagoCobro $pago): array
    {
        $datos = app(ReciboCobroPdfService::class)->prepararDatosVista($pago);
        $cobro = $pago->cobroEstudiante;
        $valorBase = $cobro !== null ? (int) $cobro->valor_original : (int) $pago->monto + (int) $datos['totalDescontado'];
        $totalNeto = $cobro !== null ? (int) $cobro->valor_neto : max(0, $valorBase - (int) $datos['totalDescontado']);

        return [
            'emitido' => true,
            'numero_recibo' => (string) $pago->numero_recibo,
            'docente_nombre' => (string) $datos['docenteNombre'],
            'estudiante_nombre' => (string) $datos['estudianteNombre'],
            'estudiante_codigo' => (string) $datos['estudianteCodigo'],
            'estudiante_email' => (string) ($pago->estudiante?->user?->email ?? ''),
            'es_pago_matricula' => (bool) $datos['esPagoMatricula'],
            'programa_nombre' => $datos['programaNombre'],
            'programa_duracion' => $datos['programaDuracionTexto'],
            'programa_nivel' => $datos['programaNivelTexto'],
            'asignaturas_label' => $datos['mostrarAsignaturas'] ? $datos['estudianteAsignaturasTexto'] : null,
            'grupos_label' => $datos['mostrarAsignaturas'] ? (string) ($datos['estudianteAsignaturasTexto'] ?? '') : '',
            'concepto' => (string) $datos['conceptoTexto'],
            'valor_base' => $valorBase,
            'beca_nombre' => $datos['becaAplicada'] ? (string) $datos['becaNombre'] : null,
            'beca_monto' => (int) $datos['becaMonto'],
            'descuento_nombre' => $datos['descuentoAplicado'] ? (string) $datos['descuentoNombre'] : null,
            'descuento_monto' => (int) $datos['descuentoMonto'],
            'total_a_pagar' => $totalNeto,
            'monto_pagado' => (int) $datos['montoPagado'],
            'monto_pagado_letras' => (string) $datos['montoPagadoLetras'],
            'saldo_restante' => (int) $datos['saldoRestante'],
            'tipo_pago_etiqueta' => (string) $datos['tipoPagoEtiqueta'],
            'metodo_etiqueta' => (string) $datos['metodoPagoEtiqueta'],
            'fecha_texto' => $pago->fecha_pago?->format('d/m/Y') ?? '',
            'referencia' => $pago->referencia,
        ];
    }

    /**
     * @param  array<string, string>  $mapa
     */
    private function agregarErroresMapeados(ValidationException $e, array $mapa): void
    {
        foreach ($e->errors() as $campo => $mensajes) {
            $propiedad = $mapa[$campo] ?? $campo;
            $this->addError($propiedad, $mensajes[0] ?? 'Dato no válido.');
        }
    }

    private function limpiarEnteroCop(string|int|float|null $valor): int
    {
        if ($valor === null) {
            return 0;
        }

        $soloDigitos = preg_replace('/\D+/', '', (string) $valor);

        return $soloDigitos === '' || $soloDigitos === null ? 0 : (int) $soloDigitos;
    }

    private function limpiarEnteroCopONull(string|int|float|null $valor): ?int
    {
        if ($valor === null) {
            return null;
        }

        $soloDigitos = preg_replace('/\D+/', '', (string) $valor);

        if ($soloDigitos === '' || $soloDigitos === null) {
            return null;
        }

        return (int) $soloDigitos;
    }

    private function fechaHoyBogota(): string
    {
        return Carbon::now(CobrosService::ZONA_HORARIA)->toDateString();
    }
}
