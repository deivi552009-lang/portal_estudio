<?php

namespace App\Livewire\Docente;

use App\Models\Grupo;
use App\Services\AsistenciasService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class GrupoAsistencia extends Component
{
    public Grupo $grupo;

    public string $fecha = '';

    public array $asistencias = [];

    public function mount(int $grupoId): void
    {
        $this->grupo = $this->cargarGrupo($grupoId);

        session(['docente_ultimo_grupo' => $this->grupo->id]);

        $this->fecha = today()->toDateString();

        $this->cargarAsistencias();
    }

    public function seleccionarGrupo(int $grupoId): void
    {
        $this->cargarGrupo($grupoId);

        $this->redirectRoute(
            'docente.grupo.asistencia',
            ['grupoId' => $grupoId],
            navigate: true
        );
    }

    public function updatedFecha(): void
    {
        $this->cargarAsistencias();
    }

    public function moverFecha(int $dias): void
    {
        $this->resetErrorBag('fecha');

        try {
            $base = $this->fecha !== ''
                ? Carbon::parse($this->fecha)
                : today();
        } catch (\Throwable) {
            $base = today();
        }

        $this->fecha = $base->addDays($dias)->toDateString();

        $this->cargarAsistencias();
    }

    public function cargarAsistencias(): void
    {
        $this->validate([
            'fecha' => ['required', 'date'],
        ]);

        $this->grupo->loadMissing('estudiantes');

        $this->asistencias = $this->asistenciasService()
            ->asistenciaPorFecha(
                $this->grupo,
                $this->fecha
            );

        $this->dispatch(
            'asistencias-cargadas',
            asistencias: $this->asistencias,
            fecha: $this->fecha
        );
    }

    public function guardarAsistencias(array $asistencias): void
    {
        $this->validate([
            'fecha' => ['required', 'date'],
        ]);

        $this->grupo->loadMissing('estudiantes');

        $this->asistenciasService()
            ->guardarAsistencias(
                $this->grupo,
                $this->fecha,
                $asistencias
            );

        $this->asistencias = $this->asistenciasService()
            ->asistenciaPorFecha(
                $this->grupo,
                $this->fecha
            );
    }

    public function render()
    {
        $this->grupo->loadMissing([
            'materia',
            'docente.user',
            'estudiantes.user',
        ]);

        $docente = Auth::user()?->docente;

        $grupos = $docente
            ? $docente->grupos()
                ->with('materia')
                ->orderBy('anio')
                ->orderBy('semestre')
                ->orderBy('id')
                ->get()
                ->sortBy(fn (Grupo $grupo) => mb_strtolower($grupo->materia->nombre)
                    .'|'.$grupo->anio
                    .'|'.$grupo->semestre
                    .'|'.$grupo->id)
                ->values()
            : collect();

        if ($docente) {
            $docente->setRelation('grupos', $grupos);
        }

        $ultimasAsistencias = $this->asistenciasService()
            ->ultimasSesionesPorEstudiante($this->grupo);

        return view('components.docente.⚡grupo-asistencia', [
            'grupos' => $grupos,
            'ultimasAsistencias' => $ultimasAsistencias,
        ])->layout('layouts.docente');
    }

    private function cargarGrupo(int $grupoId): Grupo
    {
        return Grupo::query()
            ->with([
                'materia',
                'docente.user',
                'estudiantes.user',
            ])
            ->whereHas('docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->findOrFail($grupoId);
    }

    private function asistenciasService(): AsistenciasService
    {
        return app(AsistenciasService::class);
    }
}
