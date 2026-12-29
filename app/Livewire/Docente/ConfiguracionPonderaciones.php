<?php

namespace App\Livewire\Docente;

use App\Livewire\Docente\Concerns\ConFiltroPeriodoDocente;
use App\Models\Calificacion;
use App\Models\Docente;
use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\Grupo;
use App\Models\Periodo;
use App\Services\PeriodoService;
use App\Services\PonderacionService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ConfiguracionPonderaciones extends Component
{
    use ConFiltroPeriodoDocente;

    public string $alcance = '';

    /**
     * @var array<int, array{tipo: string, nombre: string, porcentaje: string}>
     */
    public array $filas = [];

    #[Locked]
    public ?array $evaluacionEliminarModal = null;

    private ?Docente $docenteCache = null;

    /**
     * @var Collection<int, Grupo>|null
     */
    private ?Collection $gruposPropiosCache = null;

    public function mount(?int $grupoId = null): void
    {
        $docente = $this->docente();
        $grupoContexto = $grupoId !== null
            ? Grupo::query()
                ->whereKey($grupoId)
                ->where('docente_id', $docente->id)
                ->first()
            : null;

        $this->inicializarFiltroPeriodo($grupoContexto);
        $this->sincronizarMateriasLimpiasDelPeriodoActual();

        $grupos = $this->gruposPropios();

        if ($grupoId !== null && $grupos->contains('id', $grupoId)) {
            $this->alcance = (string) $grupoId;
        } elseif ($grupos->isNotEmpty()) {
            $this->alcance = (string) $grupos->first()->id;
        } else {
            $this->alcance = 'todos';
        }

        $this->reiniciarFilas();
    }

    protected function alCambiarPeriodoFiltro(): void
    {
        $this->gruposPropiosCache = null;
        $this->evaluacionEliminarModal = null;
        $this->resetValidation();
        $this->sincronizarMateriasLimpiasDelPeriodoActual();

        $grupos = $this->gruposPropios();
        $this->alcance = $grupos->isNotEmpty()
            ? (string) $grupos->first()->id
            : 'todos';

        $this->reiniciarFilas();
    }

    private function sincronizarMateriasLimpiasDelPeriodoActual(): void
    {
        if (
            ! $this->tienePeriodosConfigurados
            || $this->periodoSoloLectura
            || ! Grupo::columnaPeriodoDisponible()
            || ! PeriodoService::tablaDisponible()
        ) {
            return;
        }

        $periodoId = $this->periodoFiltroIdInt();
        $docente = $this->docente();

        if ($periodoId === null) {
            return;
        }

        $periodo = Periodo::query()
            ->delDocente((int) $docente->id)
            ->whereKey($periodoId)
            ->first();

        if (! $periodo || ! $periodo->estaActivo() || $periodo->materiasInicializadas()) {
            return;
        }

        app(PeriodoService::class)->prepararMateriasLimpiasParaPeriodo($docente, $periodo);
        $this->gruposPropiosCache = null;
    }

    public function updatedAlcance(string $valor): void
    {
        $this->resetValidation();
        $this->evaluacionEliminarModal = null;

        foreach ($this->filas as $indice => $fila) {
            $this->filas[$indice]['porcentaje'] = '0';
        }

        if ($valor === 'todos') {
            return;
        }

        $grupo = $this->grupoPropio((int) $valor);

        if (! $grupo) {
            $this->alcance = $this->gruposPropios()->isNotEmpty()
                ? (string) $this->gruposPropios()->first()->id
                : 'todos';

            $this->addError('alcance', 'El grupo seleccionado no pertenece a tu cuenta.');
        }
    }

    public function agregarFila(): void
    {
        if (! $this->asegurarPeriodoEditable($this->grupoSeleccionado())) {
            return;
        }

        $this->filas[] = [
            'tipo' => 'quiz',
            'nombre' => '',
            'porcentaje' => '0',
        ];
    }

    public function eliminarFila(int $indice): void
    {
        if (! $this->asegurarPeriodoEditable($this->grupoSeleccionado())) {
            return;
        }

        if (count($this->filas) <= 1 || ! array_key_exists($indice, $this->filas)) {
            return;
        }

        unset($this->filas[$indice]);
        $this->filas = array_values($this->filas);
    }

    public function guardarConfiguracion(): void
    {
        $this->resetValidation();

        if (! $this->asegurarPeriodoEditable($this->grupoSeleccionado())) {
            return;
        }

        $gruposObjetivo = $this->gruposObjetivo();

        if ($gruposObjetivo->isEmpty()) {
            $this->addError('alcance', 'Debes tener al menos un grupo válido para guardar la configuración.');

            return;
        }

        foreach ($gruposObjetivo as $grupoObjetivo) {
            if (! $this->asegurarPeriodoEditable($grupoObjetivo)) {
                return;
            }
        }

        try {
            $creadas = $this->ponderaciones()->crearMultiples($gruposObjetivo, $this->filas);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $this->addError($campo, $mensajes[0]);
            }

            return;
        }

        $this->reiniciarFilas();

        $cantidad = $creadas->count();
        session()->flash(
            'mensaje',
            $this->alcance === 'todos'
                ? "Configuración guardada en todos tus grupos ({$cantidad} actividades registradas)."
                : 'Configuración guardada correctamente.'
        );
    }

    public function actualizarPorcentaje(int $evaluacionId, mixed $porcentaje): void
    {
        $this->resetValidation('porcentaje_edicion');

        $grupo = $this->grupoSeleccionado();

        if (! $this->asegurarPeriodoEditable($grupo, 'porcentaje_edicion')) {
            return;
        }

        if (! $grupo) {
            $this->addError('porcentaje_edicion', 'Selecciona un grupo específico para editar ponderaciones.');

            return;
        }

        $evaluacion = Evaluacion::query()
            ->where('grupo_id', $grupo->id)
            ->whereKey($evaluacionId)
            ->first();

        if (! $evaluacion) {
            $this->addError('porcentaje_edicion', 'La evaluación seleccionada no pertenece al grupo.');

            return;
        }

        $valor = ($porcentaje === '' || $porcentaje === null) ? null : (float) $porcentaje;

        if ($valor === null && $evaluacion->tipo !== 'personalizada') {
            $this->addError('porcentaje_edicion', 'Solo las evaluaciones personalizadas admiten la opción «Sin %».');

            return;
        }

        try {
            $this->ponderaciones()->actualizarPorcentaje($grupo, $evaluacionId, $valor);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $mensajes) {
                $this->addError('porcentaje_edicion', $mensajes[0]);
            }

            return;
        }

        session()->flash('mensaje', 'Porcentaje actualizado correctamente.');
    }

    public function solicitarEliminarEvaluacion(int $evaluacionId): void
    {
        $this->resetValidation('eliminarEvaluacion');

        $grupo = $this->grupoSeleccionado();

        if (! $this->asegurarPeriodoEditable($grupo, 'eliminarEvaluacion')) {
            return;
        }

        if (! $grupo) {
            $this->addError('eliminarEvaluacion', 'Selecciona un grupo específico para eliminar evaluaciones.');

            return;
        }

        $evaluacion = Evaluacion::query()
            ->where('grupo_id', $grupo->id)
            ->whereKey($evaluacionId)
            ->firstOrFail();

        if (
            Schema::hasTable('evaluaciones_digitales')
            && EvaluacionDigital::query()
                ->where('evaluacion_id', $evaluacion->id)
                ->where('estado', EvaluacionDigital::ESTADO_PUBLICADA)
                ->exists()
        ) {
            $this->addError(
                'eliminarEvaluacion',
                'No se puede eliminar esta evaluación porque tiene una publicación digital vinculada.'
            );

            return;
        }

        $notasCount = Calificacion::query()
            ->where('evaluacion_id', $evaluacion->id)
            ->whereNotNull('nota')
            ->count();

        $this->evaluacionEliminarModal = [
            'id' => $evaluacion->id,
            'nombre' => $evaluacion->nombre,
            'porcentaje' => $evaluacion->porcentaje !== null ? (float) $evaluacion->porcentaje : null,
            'notas_count' => $notasCount,
        ];
    }

    public function cancelarEliminarEvaluacion(): void
    {
        $this->evaluacionEliminarModal = null;
        $this->resetValidation('eliminarEvaluacion');
    }

    public function confirmarEliminarEvaluacion(): void
    {
        if ($this->evaluacionEliminarModal === null) {
            return;
        }

        if (! $this->asegurarPeriodoEditable($this->grupoSeleccionado(), 'eliminarEvaluacion')) {
            $this->evaluacionEliminarModal = null;

            return;
        }

        $evaluacionId = (int) $this->evaluacionEliminarModal['id'];
        $this->evaluacionEliminarModal = null;

        $this->eliminarEvaluacion($evaluacionId);
    }

    public function eliminarEvaluacion(int $evaluacionId): void
    {
        $this->resetValidation('eliminarEvaluacion');

        $grupo = $this->grupoSeleccionado();

        if (! $this->asegurarPeriodoEditable($grupo, 'eliminarEvaluacion')) {
            return;
        }

        if (! $grupo) {
            $this->addError('eliminarEvaluacion', 'Selecciona un grupo específico para eliminar evaluaciones.');

            return;
        }

        try {
            $this->ponderaciones()->eliminarEvaluacion($grupo, $evaluacionId);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $mensajes) {
                $this->addError('eliminarEvaluacion', $mensajes[0]);
            }

            return;
        }

        session()->flash('mensaje', 'Evaluación eliminada correctamente.');
    }

    public function render()
    {
        $grupos = $this->gruposPropios();
        $servicio = $this->ponderaciones();

        $resumenesPorGrupo = $grupos->mapWithKeys(
            fn (Grupo $grupo): array => [$grupo->id => $servicio->resumenGrupo($grupo)]
        );

        $grupoSeleccionado = $this->grupoSeleccionado();
        $resumenActual = $grupoSeleccionado
            ? $resumenesPorGrupo->get($grupoSeleccionado->id)
            : null;

        if ($this->alcance === 'todos') {
            $disponibleBase = $grupos->isEmpty()
                ? 0.0
                : (float) $resumenesPorGrupo->min('disponible');
            $asignadoBase = round(100.0 - $disponibleBase, 2);
        } else {
            $disponibleBase = (float) ($resumenActual['disponible'] ?? 0.0);
            $asignadoBase = (float) ($resumenActual['asignado'] ?? 0.0);
        }

        $sumaFilas = round((float) collect($this->filas)->sum(
            fn (array $fila): float => is_numeric($fila['porcentaje'] ?? null)
                ? (float) $fila['porcentaje']
                : 0.0
        ), 2);

        $disponibleTrasFilas = max(0.0, round($disponibleBase - $sumaFilas, 2));

        $maximosPorFila = [];

        foreach ($this->filas as $indice => $fila) {
            $otrasFilas = round((float) collect($this->filas)
                ->reject(fn (array $item, int $i): bool => $i === $indice)
                ->sum(fn (array $item): float => is_numeric($item['porcentaje'] ?? null)
                    ? (float) $item['porcentaje']
                    : 0.0), 2);

            $maximosPorFila[$indice] = max(0, (int) floor($disponibleBase - $otrasFilas));
        }

        return view('components.docente.⚡configuracion-ponderaciones', [
            'grupos' => $grupos,
            'grupoSeleccionado' => $grupoSeleccionado,
            'resumenActual' => $resumenActual,
            'resumenesPorGrupo' => $resumenesPorGrupo,
            'asignadoBase' => $asignadoBase,
            'disponibleBase' => $disponibleBase,
            'sumaFilas' => $sumaFilas,
            'disponibleTrasFilas' => $disponibleTrasFilas,
            'maximosPorFila' => $maximosPorFila,
        ])->layout('layouts.docente');
    }

    private function reiniciarFilas(): void
    {
        $this->filas = [
            [
                'tipo' => 'parcial',
                'nombre' => '',
                'porcentaje' => '0',
            ],
        ];
    }

    /**
     * @return Collection<int, Grupo>
     */
    private function gruposObjetivo(): Collection
    {
        if ($this->alcance === 'todos') {
            return $this->gruposPropios();
        }

        $grupo = $this->grupoSeleccionado();

        return $grupo ? collect([$grupo]) : collect();
    }

    private function grupoSeleccionado(): ?Grupo
    {
        if ($this->alcance === 'todos' || ! is_numeric($this->alcance)) {
            return null;
        }

        return $this->grupoPropio((int) $this->alcance);
    }

    /**
     * @return Collection<int, Grupo>
     */
    private function gruposPropios(): Collection
    {
        if ($this->gruposPropiosCache !== null) {
            return $this->gruposPropiosCache;
        }

        $docente = $this->docente();

        $query = Grupo::query()
            ->where('docente_id', $docente->id)
            ->with('materia')
            ->when(
                $this->tienePeriodosConfigurados && Grupo::columnaPeriodoDisponible(),
                fn ($q) => $q->with('periodo')
            );

        if ($this->tienePeriodosConfigurados) {
            $this->aplicarFiltroPeriodoAGruposQuery($query);
        }

        $grupos = $query
            ->get()
            ->sortBy(fn (Grupo $grupo) => mb_strtolower($grupo->materia->nombre)
                .'|'.$grupo->anio
                .'|'.$grupo->semestre
                .'|'.$grupo->id)
            ->values();

        $docente->setRelation('grupos', $grupos);

        return $this->gruposPropiosCache = $grupos;
    }

    private function grupoPropio(int $grupoId): ?Grupo
    {
        return $this->gruposPropios()->firstWhere('id', $grupoId);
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

    private function ponderaciones(): PonderacionService
    {
        return app(PonderacionService::class);
    }
}
