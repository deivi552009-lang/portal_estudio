<?php

namespace App\Livewire\Docente;

use App\Livewire\Docente\Concerns\ConFiltroPeriodoDocente;
use App\Models\ConfiguracionInasistencia;
use App\Models\Docente;
use App\Services\ConfiguracionInasistenciasService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ConfiguracionInasistencias extends Component
{
    use ConFiltroPeriodoDocente;

    public int $limiteAlerta = ConfiguracionInasistencia::DEFAULT_LIMITE_ALERTA;

    public int $limiteCritico = ConfiguracionInasistencia::DEFAULT_LIMITE_CRITICO;

    public string $tratamientoExcusas = ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA;

    public bool $notificarEstudiante = true;

    public int $umbralNotificarEstudiante = ConfiguracionInasistencia::DEFAULT_UMBRAL_NOTIFICAR;

    public bool $alertarCoordinacion = true;

    public ?int $grupoFiltroId = null;

    #[Locked]
    public bool $tablaDisponible = true;

    /**
     * @var array<int, array{id: int, nombre: string}>
     */
    #[Locked]
    public array $gruposOpciones = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $resumenEstudiantes = [];

    private ?Docente $docenteCache = null;

    public function mount(ConfiguracionInasistenciasService $service): void
    {
        $docente = $this->docente();
        $this->inicializarFiltroPeriodo();

        $this->tablaDisponible = ConfiguracionInasistenciasService::tablaDisponible();

        $config = $service->obtenerParaDocente($docente);
        $this->limiteAlerta = (int) $config['limite_alerta'];
        $this->limiteCritico = (int) $config['limite_critico'];
        $this->tratamientoExcusas = (string) $config['tratamiento_excusas'];
        $this->notificarEstudiante = (bool) $config['notificar_estudiante'];
        $this->umbralNotificarEstudiante = (int) $config['umbral_notificar_estudiante'];
        $this->alertarCoordinacion = (bool) $config['alertar_coordinacion'];

        $resumen = $service->cargarResumenAsistenciasDocente($docente, $this->periodoFiltroIdInt());
        $this->gruposOpciones = $resumen['grupos'];
        $this->resumenEstudiantes = $resumen['estudiantes'];
    }

    protected function alCambiarPeriodoFiltro(): void
    {
        $this->grupoFiltroId = null;
        $resumen = app(ConfiguracionInasistenciasService::class)->cargarResumenAsistenciasDocente(
            $this->docente(),
            $this->periodoFiltroIdInt()
        );
        $this->gruposOpciones = $resumen['grupos'];
        $this->resumenEstudiantes = $resumen['estudiantes'];
        $this->resetValidation('grupoFiltro');
    }

    public function incrementarLimiteAlerta(): void
    {
        $this->limiteAlerta = min(30, max(1, $this->limiteAlerta + 1));

        if ($this->limiteAlerta > $this->limiteCritico) {
            $this->limiteCritico = $this->limiteAlerta;
        }

        if ($this->umbralNotificarEstudiante > $this->limiteCritico) {
            $this->umbralNotificarEstudiante = $this->limiteCritico;
        }
    }

    public function decrementarLimiteAlerta(): void
    {
        $this->limiteAlerta = max(1, min(30, $this->limiteAlerta - 1));
    }

    public function incrementarLimiteCritico(): void
    {
        $minimo = max(1, min(30, $this->limiteAlerta));
        $this->limiteCritico = min(30, max($minimo, $this->limiteCritico + 1));
    }

    public function decrementarLimiteCritico(): void
    {
        $minimo = max(1, min(30, $this->limiteAlerta));
        $this->limiteCritico = max($minimo, min(30, $this->limiteCritico - 1));

        if ($this->umbralNotificarEstudiante > $this->limiteCritico) {
            $this->umbralNotificarEstudiante = $this->limiteCritico;
        }
    }

    public function incrementarUmbralNotificar(): void
    {
        $maximo = max(1, min(30, $this->limiteCritico));
        $this->umbralNotificarEstudiante = min($maximo, max(1, $this->umbralNotificarEstudiante + 1));
    }

    public function decrementarUmbralNotificar(): void
    {
        $maximo = max(1, min(30, $this->limiteCritico));
        $this->umbralNotificarEstudiante = min($maximo, max(1, $this->umbralNotificarEstudiante - 1));
    }

    public function updatedLimiteAlerta(mixed $valor): void
    {
        $numero = is_numeric($valor) ? (int) $valor : 1;
        $this->limiteAlerta = max(1, min(30, $numero));

        if ($this->limiteCritico < $this->limiteAlerta) {
            $this->limiteCritico = $this->limiteAlerta;
        }

        if ($this->umbralNotificarEstudiante > $this->limiteCritico) {
            $this->umbralNotificarEstudiante = $this->limiteCritico;
        }
    }

    public function updatedLimiteCritico(mixed $valor): void
    {
        $numero = is_numeric($valor) ? (int) $valor : $this->limiteAlerta;
        $minimo = max(1, min(30, $this->limiteAlerta));
        $this->limiteCritico = max($minimo, min(30, $numero));

        if ($this->umbralNotificarEstudiante > $this->limiteCritico) {
            $this->umbralNotificarEstudiante = $this->limiteCritico;
        }
    }

    public function updatedUmbralNotificarEstudiante(mixed $valor): void
    {
        $numero = is_numeric($valor) ? (int) $valor : 1;
        $maximo = max(1, min(30, $this->limiteCritico));
        $this->umbralNotificarEstudiante = max(1, min($maximo, $numero));
    }

    public function updatedGrupoFiltroId(mixed $valor): void
    {
        $this->resetValidation('grupoFiltro');

        if ($valor === null || $valor === '') {
            $this->grupoFiltroId = null;

            return;
        }

        $grupoId = is_numeric($valor) ? (int) $valor : 0;
        $idsPropios = array_map('intval', array_column($this->gruposOpciones, 'id'));

        if (! in_array($grupoId, $idsPropios, true)) {
            $this->grupoFiltroId = null;
            $this->addError('grupoFiltro', 'El grupo seleccionado no pertenece a tu cuenta.');

            return;
        }

        $this->grupoFiltroId = $grupoId;
    }

    public function guardarConfiguracion(ConfiguracionInasistenciasService $service): void
    {
        $this->resetValidation();

        if (! $this->tablaDisponible) {
            $this->addError(
                'configuracion',
                'La tabla de configuración de inasistencias aún no está disponible porque la migración está pendiente.'
            );

            return;
        }

        $mapaCampos = [
            'limite_alerta' => 'limiteAlerta',
            'limite_critico' => 'limiteCritico',
            'tratamiento_excusas' => 'tratamientoExcusas',
            'notificar_estudiante' => 'notificarEstudiante',
            'umbral_notificar_estudiante' => 'umbralNotificarEstudiante',
            'alertar_coordinacion' => 'alertarCoordinacion',
        ];

        try {
            $guardada = $service->guardarParaDocente($this->docente(), [
                'limite_alerta' => $this->limiteAlerta,
                'limite_critico' => $this->limiteCritico,
                'tratamiento_excusas' => $this->tratamientoExcusas,
                'notificar_estudiante' => $this->notificarEstudiante,
                'umbral_notificar_estudiante' => $this->umbralNotificarEstudiante,
                'alertar_coordinacion' => $this->alertarCoordinacion,
            ]);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $propiedad = $mapaCampos[$campo] ?? $campo;
                $this->addError($propiedad, $mensajes[0]);
            }

            return;
        }

        $this->limiteAlerta = (int) $guardada->limite_alerta;
        $this->limiteCritico = (int) $guardada->limite_critico;
        $this->tratamientoExcusas = (string) $guardada->tratamiento_excusas;
        $this->notificarEstudiante = (bool) $guardada->notificar_estudiante;
        $this->umbralNotificarEstudiante = (int) $guardada->umbral_notificar_estudiante;
        $this->alertarCoordinacion = (bool) $guardada->alertar_coordinacion;

        session()->flash('mensaje', 'Configuración de inasistencias guardada correctamente.');
    }

    public function render(ConfiguracionInasistenciasService $service)
    {
        $porcentajeAlerta = ConfiguracionInasistenciasService::porcentajeSemestreAproximado($this->limiteAlerta);
        $porcentajeCritico = ConfiguracionInasistenciasService::porcentajeSemestreAproximado($this->limiteCritico);

        $simulacion = $service->simularDesdeResumen(
            $this->resumenEstudiantes,
            [
                'limite_alerta' => $this->limiteAlerta,
                'limite_critico' => $this->limiteCritico,
                'tratamiento_excusas' => $this->tratamientoExcusas,
            ],
            $this->grupoFiltroId,
            10
        );

        $simulacion['filas'] = array_map(static function (array $fila): array {
            $porcentaje = (float) ($fila['porcentaje_asistencia'] ?? 0);
            $porcentajeTexto = abs($porcentaje - round($porcentaje)) < 0.0001
                ? (string) (int) round($porcentaje)
                : number_format($porcentaje, 1, '.', '');

            $estado = is_array($fila['estado'] ?? null) ? $fila['estado'] : [];

            return array_merge($fila, [
                'porcentaje_texto' => $porcentajeTexto,
                'estado_nivel' => (string) ($estado['nivel'] ?? 'normal'),
                'estado_etiqueta' => (string) ($estado['etiqueta'] ?? 'Al día (Normal)'),
            ]);
        }, $simulacion['filas']);

        return view('components.docente.⚡configuracion-inasistencias', [
            'porcentajeAlerta' => $porcentajeAlerta,
            'porcentajeCritico' => $porcentajeCritico,
            'simulacion' => $simulacion,
        ])->layout('layouts.docente');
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
