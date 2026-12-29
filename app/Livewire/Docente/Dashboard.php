<?php

namespace App\Livewire\Docente;

use App\Livewire\Docente\Concerns\ConFiltroPeriodoDocente;
use App\Models\Actividad;
use App\Models\Grupo;
use App\Services\PeriodoService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

class Dashboard extends Component
{
    use ConFiltroPeriodoDocente;

    public $grupos;

    public int $totalEstudiantes = 0;

    public int $totalTalleres = 0;

    public function mount(): void
    {
        $this->inicializarFiltroPeriodo();
        $this->cargarResumen();
    }

    protected function alCambiarPeriodoFiltro(): void
    {
        $this->cargarResumen();
    }

    #[On('ia-actividades-actualizadas')]
    #[On('ia-guias-estudio-actualizadas')]
    #[On('ia-evaluaciones-digitales-actualizadas')]
    #[On('ia-calendario-actualizado')]
    public function sincronizarDesdeAsistenteIa(): void
    {
        $this->cargarResumen();
    }

    private function cargarResumen(): void
    {
        $docente = Auth::user()?->docente;

        $relaciones = [
            'materia',
            'estudiantes',
        ];

        if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
            $relaciones[] = 'periodo';
        }

        $this->grupos = $docente
            ? $this->aplicarFiltroPeriodoAGruposQuery(
                $docente->grupos()->with($relaciones)
            )->get()
            : collect();

        if ($docente) {
            $docente->setRelation('grupos', $this->grupos);
        }

        $this->totalEstudiantes = $this->grupos
            ->flatMap(fn ($grupo) => $grupo->estudiantes)
            ->unique('id')
            ->count();

        $grupoIds = $this->grupos->pluck('id')->all();

        $this->totalTalleres = ($docente && $grupoIds !== [])
            ? Actividad::query()
                ->whereIn('grupo_id', $grupoIds)
                ->get()
                ->filter(function (Actividad $actividad) {
                    return mb_strtolower($actividad->tipo, 'UTF-8') === 'taller';
                })
                ->count()
            : 0;
    }

    public function render()
    {
        return view('components.docente.dashboard')
            ->layout('layouts.docente');
    }
}
