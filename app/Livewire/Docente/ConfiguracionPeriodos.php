<?php

namespace App\Livewire\Docente;

use App\Models\Docente;
use App\Models\Periodo;
use App\Services\ContextoPeriodoDocenteService;
use App\Services\PeriodoService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ConfiguracionPeriodos extends Component
{
    public const TARJETAS_VALIDAS = [
        'semestral',
        'anual_modular',
        'periodos_cortos',
        'cursos_cortos',
    ];

    // Formulario izquierdo
    public string $nomenclatura = 'Semestre';

    public string $tarjetaCiclo = 'semestral';

    public string $subtipoCorto = Periodo::TIPO_TRIMESTRAL;

    public int $anio;

    public int $numeroCiclo = 1;

    public string $nombreCiclo = '';

    public string $codigo = '';

    public string $tipoMatricula = Periodo::MATRICULA_FECHAS_FIJAS;

    public int $numeroHoras = 40;

    public string $tipoHoras = Periodo::HORAS_INTENSIVAS;

    public ?string $cierreNotasFecha = null;

    public ?string $matriculaInicio = null;

    public ?string $matriculaFin = null;

    public bool $tieneMatriculaExtraordinaria = false;

    public ?string $matriculaExtraInicio = null;

    public ?string $matriculaExtraFin = null;

    public ?string $clasesInicio = null;

    public ?string $clasesFin = null;

    #[Locked]
    public ?int $periodoEditandoId = null;

    public bool $nomenclaturaEditadaManualmente = false;

    public bool $codigoEditadoManualmente = false;

    // Panel derecho
    public string $anioFiltro;

    #[Locked]
    public bool $tablaDisponible = true;

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $periodos = [];

    /**
     * @var array<int, int>
     */
    #[Locked]
    public array $aniosDisponibles = [];

    /**
     * @var array{total: int, activos: int}
     */
    #[Locked]
    public array $resumen = [
        'total' => 0,
        'activos' => 0,
    ];

    #[Locked]
    public bool $modoInstitucion = false;

    // Eliminación
    public bool $modalEliminarAbierto = false;

    #[Locked]
    public ?int $periodoEliminarId = null;

    #[Locked]
    public string $periodoEliminarNombre = '';

    // Confirmación de cambio de estado (Cierre / Reactivación)
    public bool $modalConfirmarEstadoAbierto = false;

    #[Locked]
    public ?int $periodoCambioEstadoId = null;

    #[Locked]
    public string $periodoCambioEstadoNombre = '';

    #[Locked]
    public bool $periodoCambioEstadoActualActivo = true;

    // Modal inteligente de Reglas
    public bool $modalReglasAbierto = false;

    #[Locked]
    public ?int $reglasPeriodoId = null;

    /**
     * @var array<string, mixed>
     */
    #[Locked]
    public array $reglasPeriodoMeta = [];

    /**
     * @var array<string, mixed>
     */
    public array $reglas = [];

    private ?Docente $docenteCache = null;

    public function mount(PeriodoService $service): void
    {
        $anioActual = $this->anioActualBogota();

        $this->anio = $anioActual;
        $this->anioFiltro = (string) $anioActual;
        $this->tablaDisponible = PeriodoService::tablaDisponible();

        if ($this->tablaDisponible) {
            $this->cargarListado($service);
            $this->actualizarCodigoSugerido($service);
        } else {
            $this->aniosDisponibles = [$anioActual];
            $this->codigo = "{$anioActual}-1";
        }
    }

    public function tipoCicloActual(): string
    {
        if ($this->tarjetaCiclo === 'periodos_cortos') {
            return in_array($this->subtipoCorto, [
                Periodo::TIPO_TRIMESTRAL,
                Periodo::TIPO_CUATRIMESTRAL,
            ], true)
                ? $this->subtipoCorto
                : Periodo::TIPO_TRIMESTRAL;
        }

        return in_array($this->tarjetaCiclo, [
            Periodo::TIPO_SEMESTRAL,
            Periodo::TIPO_ANUAL_MODULAR,
            Periodo::TIPO_CURSOS_CORTOS,
        ], true)
            ? $this->tarjetaCiclo
            : Periodo::TIPO_SEMESTRAL;
    }

    public function seleccionarTarjetaCiclo(string $tarjeta, PeriodoService $service): void
    {
        if (! in_array($tarjeta, self::TARJETAS_VALIDAS, true)) {
            return;
        }

        $this->tarjetaCiclo = $tarjeta;
        $this->resetValidation([
            'tarjetaCiclo',
            'numeroCiclo',
            'nombreCiclo',
            'tipoMatricula',
            'numeroHoras',
            'tipoHoras',
            'matriculaInicio',
            'matriculaFin',
            'matriculaExtraInicio',
            'matriculaExtraFin',
        ]);

        if ($this->tarjetaCiclo !== 'anual_modular') {
            $this->tipoMatricula = Periodo::MATRICULA_FECHAS_FIJAS;
        }

        if ($this->tarjetaCiclo === 'semestral') {
            if ($this->numeroCiclo < 1 || $this->numeroCiclo > 2) {
                $this->numeroCiclo = 1;
            }
        } elseif ($this->tarjetaCiclo === 'periodos_cortos') {
            if (! in_array($this->subtipoCorto, [Periodo::TIPO_TRIMESTRAL, Periodo::TIPO_CUATRIMESTRAL], true)) {
                $this->subtipoCorto = Periodo::TIPO_TRIMESTRAL;
            }

            $maxCiclo = $this->subtipoCorto === Periodo::TIPO_CUATRIMESTRAL ? 3 : 4;

            if ($this->numeroCiclo < 1 || $this->numeroCiclo > $maxCiclo) {
                $this->numeroCiclo = 1;
            }
        } elseif ($this->tarjetaCiclo === 'anual_modular') {
            if (trim($this->nombreCiclo) === '') {
                $this->nombreCiclo = "Año Lectivo {$this->anio}";
            }
        } elseif ($this->tarjetaCiclo === 'cursos_cortos') {
            if ($this->numeroHoras < 1) {
                $this->numeroHoras = 40;
            }

            if (! in_array($this->tipoHoras, Periodo::TIPOS_HORAS, true)) {
                $this->tipoHoras = Periodo::HORAS_INTENSIVAS;
            }

            $this->tieneMatriculaExtraordinaria = false;
            $this->matriculaExtraInicio = null;
            $this->matriculaExtraFin = null;
        }

        if (! $this->nomenclaturaEditadaManualmente && $this->periodoEditandoId === null) {
            $this->nomenclatura = $this->nomenclaturaSugerida();
        }

        if ($this->periodoEditandoId === null && ! $this->codigoEditadoManualmente) {
            $this->actualizarCodigoSugerido($service);
        }
    }

    public function updatedSubtipoCorto(mixed $valor, PeriodoService $service): void
    {
        $subtipo = is_string($valor) ? $valor : Periodo::TIPO_TRIMESTRAL;

        if (! in_array($subtipo, [Periodo::TIPO_TRIMESTRAL, Periodo::TIPO_CUATRIMESTRAL], true)) {
            $subtipo = Periodo::TIPO_TRIMESTRAL;
        }

        $this->subtipoCorto = $subtipo;

        $maxCiclo = $this->subtipoCorto === Periodo::TIPO_CUATRIMESTRAL ? 3 : 4;

        if ($this->numeroCiclo < 1 || $this->numeroCiclo > $maxCiclo) {
            $this->numeroCiclo = 1;
        }

        if (! $this->nomenclaturaEditadaManualmente && $this->periodoEditandoId === null) {
            $this->nomenclatura = $this->nomenclaturaSugerida();
        }

        if ($this->periodoEditandoId === null && ! $this->codigoEditadoManualmente) {
            $this->actualizarCodigoSugerido($service);
        }
    }

    public function updatedAnio(mixed $valor, PeriodoService $service): void
    {
        $anio = is_numeric($valor) ? (int) $valor : $this->anioActualBogota();
        $this->anio = max(2020, min(2100, $anio));

        if (
            $this->tarjetaCiclo === 'anual_modular'
            && $this->periodoEditandoId === null
            && preg_match('/^Año Lectivo \d{4}$/u', trim($this->nombreCiclo)) === 1
        ) {
            $this->nombreCiclo = "Año Lectivo {$this->anio}";
        }

        if ($this->periodoEditandoId === null && ! $this->codigoEditadoManualmente) {
            $this->actualizarCodigoSugerido($service);
        }
    }

    public function updatedNumeroCiclo(mixed $valor, PeriodoService $service): void
    {
        $this->normalizarNumeroCiclo($valor);

        if ($this->periodoEditandoId === null && ! $this->codigoEditadoManualmente) {
            $this->actualizarCodigoSugerido($service);
        }
    }

    public function seleccionarNumeroCiclo(int $numero, PeriodoService $service): void
    {
        $this->normalizarNumeroCiclo($numero);

        if ($this->periodoEditandoId === null && ! $this->codigoEditadoManualmente) {
            $this->actualizarCodigoSugerido($service);
        }
    }

    public function seleccionarTipoMatricula(string $tipo): void
    {
        if ($this->tarjetaCiclo !== 'anual_modular') {
            $this->tipoMatricula = Periodo::MATRICULA_FECHAS_FIJAS;

            return;
        }

        if (in_array($tipo, Periodo::TIPOS_MATRICULA, true)) {
            $this->tipoMatricula = $tipo;
            $this->resetValidation(['tipoMatricula', 'matriculaInicio', 'matriculaFin']);
        }
    }

    public function updatedNomenclatura(): void
    {
        $this->nomenclaturaEditadaManualmente = true;
    }

    public function updatedCodigo(): void
    {
        $this->codigoEditadoManualmente = true;
    }

    public function updatedTieneMatriculaExtraordinaria(mixed $valor): void
    {
        if (! (bool) $valor) {
            $this->matriculaExtraInicio = null;
            $this->matriculaExtraFin = null;
            $this->resetValidation(['matriculaExtraInicio', 'matriculaExtraFin']);
        }
    }

    public function updatedAnioFiltro(PeriodoService $service): void
    {
        $filtro = trim($this->anioFiltro);

        if ($filtro !== 'todos' && ! ctype_digit($filtro)) {
            $this->anioFiltro = (string) $this->anioActualBogota();
        } else {
            $this->anioFiltro = $filtro;
        }

        $this->cargarListado($service);
    }

    public function nuevoPeriodo(PeriodoService $service): void
    {
        $this->resetValidation();
        $this->resetearFormulario($service);
    }

    public function guardarPeriodo(PeriodoService $service): void
    {
        $this->resetValidation();

        if (! $this->tablaDisponible) {
            session()->flash('error_periodos', 'La tabla de períodos aún no está disponible. Ejecuta la migración correspondiente antes de guardar.');

            return;
        }

        $tipoCiclo = $this->tipoCicloActual();
        $esCursoCorto = $tipoCiclo === Periodo::TIPO_CURSOS_CORTOS;
        $esAnualModular = $tipoCiclo === Periodo::TIPO_ANUAL_MODULAR;
        $tieneExtra = ! $esCursoCorto && $this->tieneMatriculaExtraordinaria;

        $payload = [
            'nomenclatura' => $this->nomenclatura,
            'tipo_ciclo' => $tipoCiclo,
            'anio' => $this->anio,
            'numero_ciclo' => in_array($tipoCiclo, [
                Periodo::TIPO_SEMESTRAL,
                Periodo::TIPO_TRIMESTRAL,
                Periodo::TIPO_CUATRIMESTRAL,
            ], true) ? $this->numeroCiclo : null,
            'nombre' => ($esAnualModular || $esCursoCorto) ? trim($this->nombreCiclo) : '',
            'codigo' => $this->codigo,
            'tipo_matricula' => $esAnualModular ? $this->tipoMatricula : Periodo::MATRICULA_FECHAS_FIJAS,
            'numero_horas' => $esCursoCorto ? $this->numeroHoras : null,
            'tipo_horas' => $esCursoCorto ? $this->tipoHoras : null,
            'cierre_notas_fecha' => $this->fechaOpcional($this->cierreNotasFecha),
            'matricula_inicio' => $this->fechaOpcional($this->matriculaInicio),
            'matricula_fin' => $this->fechaOpcional($this->matriculaFin),
            'tiene_matricula_extraordinaria' => $tieneExtra,
            'matricula_extra_inicio' => $tieneExtra ? $this->fechaOpcional($this->matriculaExtraInicio) : null,
            'matricula_extra_fin' => $tieneExtra ? $this->fechaOpcional($this->matriculaExtraFin) : null,
            'clases_inicio' => $this->fechaOpcional($this->clasesInicio),
            'clases_fin' => $this->fechaOpcional($this->clasesFin),
        ];

        $mapaCampos = [
            'nomenclatura' => 'nomenclatura',
            'tipo_ciclo' => 'tarjetaCiclo',
            'anio' => 'anio',
            'numero_ciclo' => 'numeroCiclo',
            'nombre' => 'nombreCiclo',
            'codigo' => 'codigo',
            'tipo_matricula' => 'tipoMatricula',
            'numero_horas' => 'numeroHoras',
            'tipo_horas' => 'tipoHoras',
            'cierre_notas_fecha' => 'cierreNotasFecha',
            'matricula_inicio' => 'matriculaInicio',
            'matricula_fin' => 'matriculaFin',
            'tiene_matricula_extraordinaria' => 'tieneMatriculaExtraordinaria',
            'matricula_extra_inicio' => 'matriculaExtraInicio',
            'matricula_extra_fin' => 'matriculaExtraFin',
            'clases_inicio' => 'clasesInicio',
            'clases_fin' => 'clasesFin',
        ];

        $fueEdicion = $this->periodoEditandoId !== null;
        $docente = $this->docente();

        try {
            $periodo = $fueEdicion
                ? $service->actualizarPeriodo($docente, (int) $this->periodoEditandoId, $payload)
                : $service->crearPeriodo($docente, $payload);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $propiedad = $mapaCampos[$campo] ?? $campo;
                $this->addError($propiedad, $mensajes[0]);
            }

            return;
        }

        $this->resetearFormulario($service);
        $this->cargarListado($service);

        if (! $fueEdicion && $periodo->activo) {
            session([
                ContextoPeriodoDocenteService::SESSION_ANIO => (int) $periodo->anio,
                ContextoPeriodoDocenteService::SESSION_PERIODO_ID => (int) $periodo->id,
            ]);
            session()->forget([
                'docente_ultimo_grupo',
                'docente_monitoreo_ultimo_grupo',
                'docente_revision_ultimo_grupo',
            ]);
            ContextoPeriodoDocenteService::limpiarCacheMemoria((int) $docente->id);
            ContextoPeriodoDocenteService::invalidarCacheNavegacionDocente((int) $docente->id);
            $service->prepararMateriasLimpiasParaPeriodo($docente, $periodo);
        }

        $accion = $fueEdicion ? 'actualizado' : 'creado';

        if (! $periodo->activo) {
            $mensaje = "Período «{$periodo->nombre}» {$accion} en estado inactivo.";
        } elseif ($periodo->esVigenteEn()) {
            $mensaje = "Período «{$periodo->nombre}» {$accion} y sincronizado con el Calendario.";
        } else {
            $inicio = $periodo->fechaInicioEfectiva();
            $detalleInicio = $inicio !== null ? " (inicia el {$inicio->format('d/m/Y')})" : '';
            $mensaje = "Período «{$periodo->nombre}» {$accion}. Permanecerá como próximo{$detalleInicio} y sus hitos ya están en el Calendario.";
        }

        session()->flash('mensaje_periodos', $mensaje);
        $this->dispatch('calendario-notificaciones-actualizadas');
    }

    public function editarPeriodo(int $periodoId, PeriodoService $service): void
    {
        if (! $this->tablaDisponible) {
            return;
        }

        $this->resetValidation();

        $periodo = Periodo::query()
            ->delDocente((int) $this->docente()->id)
            ->findOrFail($periodoId);

        $this->periodoEditandoId = (int) $periodo->id;
        $this->nomenclatura = (string) $periodo->nomenclatura;
        $this->nomenclaturaEditadaManualmente = true;
        $this->codigo = (string) $periodo->codigo;
        $this->codigoEditadoManualmente = true;
        $this->anio = (int) $periodo->anio;

        if (in_array($periodo->tipo_ciclo, [Periodo::TIPO_TRIMESTRAL, Periodo::TIPO_CUATRIMESTRAL], true)) {
            $this->tarjetaCiclo = 'periodos_cortos';
            $this->subtipoCorto = (string) $periodo->tipo_ciclo;
        } elseif (in_array($periodo->tipo_ciclo, [
            Periodo::TIPO_SEMESTRAL,
            Periodo::TIPO_ANUAL_MODULAR,
            Periodo::TIPO_CURSOS_CORTOS,
        ], true)) {
            $this->tarjetaCiclo = (string) $periodo->tipo_ciclo;
        } else {
            $this->tarjetaCiclo = 'semestral';
        }

        $this->numeroCiclo = $periodo->numero_ciclo !== null ? (int) $periodo->numero_ciclo : 1;
        $this->nombreCiclo = in_array($periodo->tipo_ciclo, [
            Periodo::TIPO_ANUAL_MODULAR,
            Periodo::TIPO_CURSOS_CORTOS,
        ], true)
            ? (string) $periodo->nombre
            : '';

        $this->tipoMatricula = in_array($periodo->tipo_matricula, Periodo::TIPOS_MATRICULA, true)
            ? (string) $periodo->tipo_matricula
            : Periodo::MATRICULA_FECHAS_FIJAS;

        $this->numeroHoras = ($periodo->numero_horas !== null && $periodo->numero_horas > 0)
            ? (int) $periodo->numero_horas
            : 40;

        $this->tipoHoras = in_array($periodo->tipo_horas, Periodo::TIPOS_HORAS, true)
            ? (string) $periodo->tipo_horas
            : Periodo::HORAS_INTENSIVAS;

        $this->cierreNotasFecha = $periodo->cierre_notas_fecha?->format('Y-m-d');
        $this->matriculaInicio = $periodo->matricula_inicio?->format('Y-m-d');
        $this->matriculaFin = $periodo->matricula_fin?->format('Y-m-d');
        $this->tieneMatriculaExtraordinaria = (bool) $periodo->tiene_matricula_extraordinaria;
        $this->matriculaExtraInicio = $periodo->matricula_extra_inicio?->format('Y-m-d');
        $this->matriculaExtraFin = $periodo->matricula_extra_fin?->format('Y-m-d');
        $this->clasesInicio = $periodo->clases_inicio?->format('Y-m-d');
        $this->clasesFin = $periodo->clases_fin?->format('Y-m-d');
    }

    public function solicitarCambioEstado(int $periodoId): void
    {
        if (! $this->tablaDisponible) {
            return;
        }

        $periodo = Periodo::query()
            ->delDocente((int) $this->docente()->id)
            ->findOrFail($periodoId);

        $this->periodoCambioEstadoId = (int) $periodo->id;
        $this->periodoCambioEstadoNombre = (string) $periodo->nombre;
        $this->periodoCambioEstadoActualActivo = (bool) $periodo->activo;
        $this->modalConfirmarEstadoAbierto = true;
    }

    public function cancelarCambioEstado(): void
    {
        $this->modalConfirmarEstadoAbierto = false;
        $this->periodoCambioEstadoId = null;
        $this->periodoCambioEstadoNombre = '';
        $this->periodoCambioEstadoActualActivo = true;
    }

    public function confirmarCambioEstado(PeriodoService $service): void
    {
        if (! $this->tablaDisponible || $this->periodoCambioEstadoId === null) {
            $this->cancelarCambioEstado();

            return;
        }

        $periodoId = (int) $this->periodoCambioEstadoId;
        $this->cancelarCambioEstado();

        $this->alternarEstado($periodoId, $service);
    }

    public function alternarEstado(int $periodoId, PeriodoService $service): void
    {
        if (! $this->tablaDisponible) {
            return;
        }

        $docente = $this->docente();
        $periodo = $service->alternarEstado($docente, $periodoId);
        $this->cargarListado($service);

        session()->forget([
            'docente_ultimo_grupo',
            'docente_monitoreo_ultimo_grupo',
            'docente_revision_ultimo_grupo',
        ]);
        ContextoPeriodoDocenteService::limpiarCacheMemoria((int) $docente->id);
        ContextoPeriodoDocenteService::invalidarCacheNavegacionDocente((int) $docente->id);

        if ($periodo->activo) {
            session([
                ContextoPeriodoDocenteService::SESSION_ANIO => (int) $periodo->anio,
                ContextoPeriodoDocenteService::SESSION_PERIODO_ID => (int) $periodo->id,
            ]);
            $service->prepararMateriasLimpiasParaPeriodo($docente, $periodo);
        } elseif ((int) session(ContextoPeriodoDocenteService::SESSION_PERIODO_ID, 0) === (int) $periodo->id) {
            $otroActivo = Periodo::query()
                ->delDocente((int) $docente->id)
                ->activos()
                ->orderByDesc('anio')
                ->orderByDesc('clases_inicio')
                ->orderByDesc('id')
                ->first();

            if ($otroActivo !== null) {
                session([
                    ContextoPeriodoDocenteService::SESSION_ANIO => (int) $otroActivo->anio,
                    ContextoPeriodoDocenteService::SESSION_PERIODO_ID => (int) $otroActivo->id,
                ]);
                $service->prepararMateriasLimpiasParaPeriodo($docente, $otroActivo, (int) $periodo->id);
            } else {
                session()->forget(ContextoPeriodoDocenteService::SESSION_PERIODO_ID);
            }
        }

        if ($periodo->activo) {
            $mensaje = $periodo->esVigenteEn()
                ? "Período «{$periodo->nombre}» reactivado con permisos de edición y sincronizado con el Calendario."
                : "Período «{$periodo->nombre}» reactivado (marcado como próximo hasta su fecha de inicio) y sincronizado con el Calendario.";
        } else {
            $mensaje = "Período «{$periodo->nombre}» desactivado. Sus grupos, notas, asistencias y actividades pasaron a modo solo lectura con respaldo consolidado.";
        }

        session()->flash('mensaje_periodos', $mensaje);
        $this->dispatch('calendario-notificaciones-actualizadas');
    }

    public function confirmarEliminacion(int $periodoId): void
    {
        if (! $this->tablaDisponible) {
            return;
        }

        $periodo = Periodo::query()
            ->delDocente((int) $this->docente()->id)
            ->findOrFail($periodoId);

        $this->periodoEliminarId = (int) $periodo->id;
        $this->periodoEliminarNombre = (string) $periodo->nombre;
        $this->modalEliminarAbierto = true;
    }

    public function cancelarEliminacion(): void
    {
        $this->modalEliminarAbierto = false;
        $this->periodoEliminarId = null;
        $this->periodoEliminarNombre = '';
    }

    public function eliminarPeriodo(PeriodoService $service): void
    {
        if (! $this->tablaDisponible || $this->periodoEliminarId === null) {
            $this->cancelarEliminacion();

            return;
        }

        $id = (int) $this->periodoEliminarId;
        $nombre = $this->periodoEliminarNombre;

        $service->eliminarPeriodo($this->docente(), $id);

        if ($this->periodoEditandoId === $id) {
            $this->resetearFormulario($service);
        }

        $this->cancelarEliminacion();
        $this->cargarListado($service);

        session()->flash('mensaje_periodos', "Período «{$nombre}» y sus hitos de calendario fueron eliminados.");
        $this->dispatch('calendario-notificaciones-actualizadas');
    }

    public function abrirModalReglas(int $periodoId, PeriodoService $service): void
    {
        if (! $this->tablaDisponible) {
            return;
        }

        $this->resetValidation();

        $periodo = Periodo::query()
            ->delDocente((int) $this->docente()->id)
            ->findOrFail($periodoId);

        $this->reglasPeriodoId = (int) $periodo->id;
        $this->reglasPeriodoMeta = [
            'nombre' => (string) $periodo->nombre,
            'anio' => (int) $periodo->anio,
            'tipo_ciclo' => (string) $periodo->tipo_ciclo,
            'tipo_etiqueta' => $periodo->etiquetaTipoVisual(),
            'tipo_horas' => $periodo->tipo_horas !== null ? (string) $periodo->tipo_horas : null,
            'tiene_matricula_extraordinaria' => $periodo->tieneMatriculaExtraordinariaConfigurada(),
            'es_inscripcion_continua' => $periodo->esInscripcionContinua(),
            'es_institucion' => $periodo->esModoInstitucion(),
        ];
        $this->reglas = $service->normalizarReglasParaModal($periodo);
        $this->modalReglasAbierto = true;
    }

    public function cerrarModalReglas(): void
    {
        $this->modalReglasAbierto = false;
        $this->reglasPeriodoId = null;
        $this->reglasPeriodoMeta = [];
        $this->reglas = [];
        $this->resetValidation();
    }

    public function guardarReglasPeriodo(PeriodoService $service): void
    {
        if (! $this->tablaDisponible || $this->reglasPeriodoId === null) {
            return;
        }

        $this->resetValidation();

        try {
            $service->guardarReglas($this->docente(), (int) $this->reglasPeriodoId, $this->reglas);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $clave = str_starts_with($campo, 'reglas.') ? $campo : "reglas.{$campo}";
                $this->addError($clave, $mensajes[0]);
            }

            return;
        }

        $this->cerrarModalReglas();
        $this->cargarListado($service);

        session()->flash('mensaje_periodos', 'Reglas del período guardadas correctamente.');
    }

    public function render()
    {
        return view('components.docente.⚡configuracion-periodos')
            ->layout('layouts.docente');
    }

    private function cargarListado(PeriodoService $service): void
    {
        if (! $this->tablaDisponible) {
            $this->periodos = [];
            $this->aniosDisponibles = [$this->anioActualBogota()];
            $this->resumen = ['total' => 0, 'activos' => 0];

            return;
        }

        $anioConsulta = $this->anioFiltro === 'todos'
            ? null
            : (int) $this->anioFiltro;

        $resultado = $service->listarParaDocente($this->docente(), $anioConsulta);

        $this->periodos = $resultado['items'];
        $this->aniosDisponibles = $resultado['anios'];
        $this->resumen = $resultado['resumen'];
    }

    private function resetearFormulario(PeriodoService $service): void
    {
        $anioActual = $this->anioActualBogota();

        $this->periodoEditandoId = null;
        $this->tarjetaCiclo = 'semestral';
        $this->subtipoCorto = Periodo::TIPO_TRIMESTRAL;
        $this->nomenclatura = 'Semestre';
        $this->nomenclaturaEditadaManualmente = false;
        $this->codigoEditadoManualmente = false;
        $this->anio = $anioActual;
        $this->numeroCiclo = 1;
        $this->nombreCiclo = '';
        $this->tipoMatricula = Periodo::MATRICULA_FECHAS_FIJAS;
        $this->numeroHoras = 40;
        $this->tipoHoras = Periodo::HORAS_INTENSIVAS;
        $this->cierreNotasFecha = null;
        $this->matriculaInicio = null;
        $this->matriculaFin = null;
        $this->tieneMatriculaExtraordinaria = false;
        $this->matriculaExtraInicio = null;
        $this->matriculaExtraFin = null;
        $this->clasesInicio = null;
        $this->clasesFin = null;

        if ($this->tablaDisponible) {
            $this->actualizarCodigoSugerido($service);
        } else {
            $this->codigo = "{$anioActual}-1";
        }
    }

    private function actualizarCodigoSugerido(PeriodoService $service): void
    {
        if (! $this->tablaDisponible) {
            return;
        }

        $this->codigo = $service->sugerirCodigo(
            $this->docente(),
            $this->tipoCicloActual(),
            $this->anio,
            $this->numeroCiclo,
            $this->periodoEditandoId
        );
    }

    private function nomenclaturaSugerida(): string
    {
        return match ($this->tarjetaCiclo) {
            'periodos_cortos' => $this->subtipoCorto === Periodo::TIPO_CUATRIMESTRAL
                ? 'Cuatrimestre'
                : 'Trimestre',
            'anual_modular' => 'Año Lectivo / Módulo',
            'cursos_cortos' => 'Curso Corto / Módulo',
            default => 'Semestre',
        };
    }

    private function normalizarNumeroCiclo(mixed $valor): void
    {
        $numero = is_numeric($valor) ? (int) $valor : 1;

        $max = match ($this->tipoCicloActual()) {
            Periodo::TIPO_SEMESTRAL => 2,
            Periodo::TIPO_CUATRIMESTRAL => 3,
            Periodo::TIPO_TRIMESTRAL => 4,
            default => 1,
        };

        $this->numeroCiclo = max(1, min($max, $numero));
    }

    private function fechaOpcional(?string $fecha): ?string
    {
        if ($fecha === null) {
            return null;
        }

        $limpia = trim($fecha);

        return $limpia !== '' ? $limpia : null;
    }

    private function anioActualBogota(): int
    {
        return (int) Carbon::now(PeriodoService::ZONA_HORARIA)->year;
    }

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
}
