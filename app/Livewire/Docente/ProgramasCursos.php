<?php

namespace App\Livewire\Docente;

use App\Models\Docente;
use App\Models\Programa;
use App\Services\ProgramaService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ProgramasCursos extends Component
{
    #[Locked]
    public bool $tablasDisponibles = false;

    #[Locked]
    public bool $cobrosModuloActivo = false;

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $programas = [];

    /**
     * @var array{total: int, activos: int}
     */
    #[Locked]
    public array $resumen = [
        'total' => 0,
        'activos' => 0,
    ];

    /**
     * @var array<int, int>
     */
    #[Locked]
    public array $aniosDisponibles = [];

    /**
     * @var array<int, array{id: int, etiqueta: string, activo: bool}>
     */
    #[Locked]
    public array $periodosFiltro = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $ciclosFormulario = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $gruposDisponiblesVincular = [];

    // Formulario izquierdo
    #[Locked]
    public ?int $programaEditandoId = null;

    public string $nombre = '';

    public string $periodoId = '';

    public int $cuposMaximos = 25;

    public string $duracionCiclos = '';

    public string $valorCop = '';

    public string $modalidad = Programa::MODALIDAD_VIRTUAL_SINCRONICO;

    public string $descripcion = '';

    // Filtros derechos
    public string $anioFiltro = '';

    public string $periodoFiltro = 'activos';

    public string $busqueda = '';

    public string $estadoFiltro = 'todos';

    public ?int $expandidoId = null;

    // Modal vincular asignaturas
    public bool $modalVincularAbierto = false;

    #[Locked]
    public ?int $programaVincularId = null;

    #[Locked]
    public string $programaVincularNombre = '';

    #[Locked]
    public ?int $programaVincularPeriodoId = null;

    /**
     * @var array<int, string>
     */
    public array $gruposVincularSeleccionados = [];

    // Modal eliminar programa
    public bool $modalEliminarAbierto = false;

    #[Locked]
    public ?int $programaEliminarId = null;

    #[Locked]
    public string $programaEliminarNombre = '';

    private ?Docente $docenteCache = null;

    public function mount(ProgramaService $service): void
    {
        $docente = $this->docente();
        $this->tablasDisponibles = ProgramaService::tablaDisponible();
        $this->cobrosModuloActivo = $service->moduloHabilitadoParaDocente($docente);

        if (! $this->cobrosModuloActivo) {
            return;
        }

        $this->cargarDatos($service);

        if ($this->expandidoId === null && $this->programas !== []) {
            $this->expandidoId = (int) $this->programas[0]['id'];
        }

        if ($this->periodoId === '' && $this->ciclosFormulario !== []) {
            $this->periodoId = (string) $this->ciclosFormulario[0]['id'];
            $this->cuposMaximos = (int) ($this->ciclosFormulario[0]['cupo_sugerido'] ?? 25);
        }
    }

    public function updatedPeriodoId(): void
    {
        $cicloSeleccionado = null;
        foreach ($this->ciclosFormulario as $ciclo) {
            if ((string) $ciclo['id'] === $this->periodoId) {
                $cicloSeleccionado = $ciclo;
                break;
            }
        }

        if (! (bool) ($cicloSeleccionado['usa_duracion_programa'] ?? false)) {
            $this->duracionCiclos = '';
        }

        if ($this->programaEditandoId !== null || $this->periodoId === '' || $cicloSeleccionado === null) {
            return;
        }

        $this->cuposMaximos = (int) ($cicloSeleccionado['cupo_sugerido'] ?? 25);
    }

    public function updatedAnioFiltro(ProgramaService $service): void
    {
        if (! $this->cobrosModuloActivo) {
            return;
        }

        $this->periodoFiltro = 'activos';
        $this->cargarDatos($service);
    }

    public function updatedPeriodoFiltro(ProgramaService $service): void
    {
        if (! $this->cobrosModuloActivo) {
            return;
        }

        $this->cargarDatos($service);
    }

    public function updatedBusqueda(ProgramaService $service): void
    {
        if (! $this->cobrosModuloActivo) {
            return;
        }

        $this->cargarDatos($service);
    }

    public function updatedEstadoFiltro(ProgramaService $service): void
    {
        if (! $this->cobrosModuloActivo) {
            return;
        }

        $this->cargarDatos($service);
    }

    public function toggleExpandir(int $programaId): void
    {
        $this->expandidoId = $this->expandidoId === $programaId ? null : $programaId;
    }

    public function guardarPrograma(ProgramaService $service): void
    {
        if (! $this->cobrosModuloActivo || ! $this->tablasDisponibles) {
            session()->flash('error_programas', 'Activa primero el apartado de Cobros y Pagos para gestionar programas y cursos.');

            return;
        }

        $this->resetValidation();

        try {
            $editando = $this->programaEditandoId !== null;
            $programa = $service->guardarPrograma($this->docente(), [
                'nombre' => $this->nombre,
                'periodo_id' => $this->periodoId,
                'cupos_maximos' => $this->cuposMaximos,
                'duracion_ciclos' => $this->duracionCiclos,
                'valor_cop' => $this->valorCop,
                'modalidad' => $this->modalidad,
                'descripcion' => $this->descripcion,
            ], $this->programaEditandoId);

            $this->limpiarFormulario();
            $this->expandidoId = (int) $programa->id;
            $this->cargarDatos($service);

            session()->flash(
                'mensaje_programas',
                $editando
                    ? "Programa «{$programa->nombre}» actualizado correctamente."
                    : "Programa «{$programa->nombre}» creado correctamente."
            );
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
            $primero = collect($e->errors())->flatten()->first();
            if ($primero) {
                session()->flash('error_programas', (string) $primero);
            }
        }
    }

    public function editarPrograma(int $programaId): void
    {
        if (! $this->cobrosModuloActivo || ! $this->tablasDisponibles) {
            return;
        }

        foreach ($this->programas as $programa) {
            if ((int) $programa['id'] === $programaId) {
                $this->programaEditandoId = $programaId;
                $this->nombre = (string) $programa['nombre'];
                $this->periodoId = $programa['periodo_id'] !== null ? (string) $programa['periodo_id'] : '';
                $this->cuposMaximos = (int) $programa['cupos_maximos'];
                $this->duracionCiclos = ($programa['duracion_ciclos'] ?? null) !== null ? (string) $programa['duracion_ciclos'] : '';
                $this->valorCop = (string) ((int) $programa['valor_cop']);
                $this->modalidad = (string) $programa['modalidad'];
                $this->descripcion = (string) ($programa['descripcion'] ?? '');
                $this->resetValidation();

                return;
            }
        }
    }

    public function cancelarEdicion(): void
    {
        $this->limpiarFormulario();
        $this->resetValidation();
    }

    public function alternarActivo(int $programaId, ProgramaService $service): void
    {
        if (! $this->cobrosModuloActivo || ! $this->tablasDisponibles) {
            session()->flash('error_programas', 'Activa primero el apartado de Cobros y Pagos para modificar programas.');

            return;
        }

        try {
            $programa = $service->alternarActivo($this->docente(), $programaId);
            $this->cargarDatos($service);

            session()->flash(
                'mensaje_programas',
                $programa->estaActivo()
                    ? "Programa «{$programa->nombre}» activado."
                    : "Programa «{$programa->nombre}» desactivado."
            );
        } catch (ValidationException $e) {
            session()->flash('error_programas', (string) (collect($e->errors())->flatten()->first() ?? 'No se pudo actualizar el estado del programa.'));
        }
    }

    public function abrirModalVincular(int $programaId): void
    {
        if (! $this->cobrosModuloActivo || ! $this->tablasDisponibles) {
            session()->flash('error_programas', 'Activa primero el apartado de Cobros y Pagos para vincular asignaturas.');

            return;
        }

        foreach ($this->programas as $programa) {
            if ((int) $programa['id'] === $programaId) {
                $this->programaVincularId = $programaId;
                $this->programaVincularNombre = (string) $programa['nombre'];
                $this->programaVincularPeriodoId = $programa['periodo_id'] !== null ? (int) $programa['periodo_id'] : null;
                $this->gruposVincularSeleccionados = array_map('strval', (array) ($programa['grupo_ids'] ?? []));
                $this->resetValidation();
                $this->modalVincularAbierto = true;

                return;
            }
        }
    }

    public function cerrarModalVincular(): void
    {
        $this->modalVincularAbierto = false;
        $this->programaVincularId = null;
        $this->programaVincularNombre = '';
        $this->programaVincularPeriodoId = null;
        $this->gruposVincularSeleccionados = [];
    }

    public function guardarVinculacionGrupos(ProgramaService $service): void
    {
        if (! $this->cobrosModuloActivo || ! $this->tablasDisponibles || $this->programaVincularId === null) {
            return;
        }

        try {
            $service->vincularGruposAPrograma(
                $this->docente(),
                $this->programaVincularId,
                $this->gruposVincularSeleccionados,
            );
            $nombre = $this->programaVincularNombre;
            $pid = $this->programaVincularId;
            $this->cerrarModalVincular();
            $this->expandidoId = $pid;
            $this->cargarDatos($service);

            session()->flash('mensaje_programas', "Asignaturas vinculadas a «{$nombre}» actualizadas.");
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
            $primero = collect($e->errors())->flatten()->first();
            if ($primero) {
                session()->flash('error_programas', (string) $primero);
            }
        }
    }

    public function solicitarEliminacion(int $programaId): void
    {
        if (! $this->cobrosModuloActivo || ! $this->tablasDisponibles) {
            session()->flash('error_programas', 'Activa primero el apartado de Cobros y Pagos para eliminar programas.');

            return;
        }

        foreach ($this->programas as $programa) {
            if ((int) $programa['id'] === $programaId) {
                $this->programaEliminarId = $programaId;
                $this->programaEliminarNombre = (string) $programa['nombre'];
                $this->modalEliminarAbierto = true;

                return;
            }
        }
    }

    public function cerrarModalEliminar(): void
    {
        $this->modalEliminarAbierto = false;
        $this->programaEliminarId = null;
        $this->programaEliminarNombre = '';
    }

    public function confirmarEliminacion(ProgramaService $service): void
    {
        if (! $this->cobrosModuloActivo || ! $this->tablasDisponibles || $this->programaEliminarId === null) {
            return;
        }

        try {
            $id = $this->programaEliminarId;
            $nombre = $this->programaEliminarNombre;
            $service->eliminarPrograma($this->docente(), $id);

            if ($this->programaEditandoId === $id) {
                $this->limpiarFormulario();
            }
            if ($this->expandidoId === $id) {
                $this->expandidoId = null;
            }

            $this->cerrarModalEliminar();
            $this->cargarDatos($service);

            session()->flash('mensaje_programas', "Programa «{$nombre}» eliminado. Las asignaturas vinculadas quedaron conservadas sin programa.");
        } catch (ValidationException $e) {
            session()->flash('error_programas', (string) (collect($e->errors())->flatten()->first() ?? 'No se pudo eliminar el programa.'));
        }
    }

    public function render()
    {
        return view('components.docente.⚡programas-cursos', [
            'modalidadesOpciones' => Programa::MODALIDADES_LABELS,
        ])->layout('layouts.docente');
    }

    private function cargarDatos(ProgramaService $service): void
    {
        $panel = $service->cargarPanelDocente(
            $this->docente(),
            $this->anioFiltro !== '' ? $this->anioFiltro : null,
            $this->periodoFiltro,
            $this->busqueda,
            $this->estadoFiltro,
        );

        $this->programas = $panel['programas'];
        $this->resumen = $panel['resumen'];
        $this->aniosDisponibles = $panel['anios_disponibles'];
        $this->anioFiltro = (string) $panel['anio_seleccionado'];
        $this->periodosFiltro = $panel['periodos_filtro'];
        $this->ciclosFormulario = $panel['ciclos_formulario'];
        $this->gruposDisponiblesVincular = $panel['grupos_disponibles_vincular'];
    }

    private function limpiarFormulario(): void
    {
        $this->programaEditandoId = null;
        $this->nombre = '';
        $this->periodoId = $this->ciclosFormulario !== [] ? (string) $this->ciclosFormulario[0]['id'] : '';
        $this->cuposMaximos = $this->ciclosFormulario !== [] ? (int) ($this->ciclosFormulario[0]['cupo_sugerido'] ?? 25) : 25;
        $this->duracionCiclos = '';
        $this->valorCop = '';
        $this->modalidad = Programa::MODALIDAD_VIRTUAL_SINCRONICO;
        $this->descripcion = '';
    }

    private function docente(): Docente
    {
        if ($this->docenteCache !== null) {
            return $this->docenteCache;
        }

        $docente = Auth::user()?->docente;
        abort_unless($docente instanceof Docente, 403);

        $this->docenteCache = $docente;

        return $docente;
    }
}
