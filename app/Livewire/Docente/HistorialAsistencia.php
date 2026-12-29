<?php

namespace App\Livewire\Docente;

use App\Livewire\Docente\Concerns\ConFiltroPeriodoDocente;
use App\Models\Grupo;
use App\Services\AsistenciasService;
use App\Services\CalificacionesService;
use App\Services\PeriodoService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class HistorialAsistencia extends Component
{
    use ConFiltroPeriodoDocente;

    public ?Grupo $grupo = null;

    public array $historial = [
        'fechas' => [],
        'horas_por_fecha' => [],
        'estudiantes' => [],
    ];

    public function mount(?int $grupoId = null): void
    {
        if ($grupoId !== null) {
            $this->grupo = $this->cargarGrupo($grupoId);
            $this->inicializarFiltroPeriodo($this->grupo);

            session(['docente_ultimo_grupo' => $this->grupo->id]);

            $this->cargarHistorial();

            return;
        }

        $this->inicializarFiltroPeriodo();
        $this->grupo = $this->obtenerPrimerGrupoDelPeriodo();

        if ($this->grupo !== null) {
            session(['docente_ultimo_grupo' => $this->grupo->id]);

            $this->cargarHistorial();
        }
    }

    protected function alCambiarPeriodoFiltro(): void
    {
        $primerGrupo = $this->obtenerPrimerGrupoDelPeriodo();

        if ($primerGrupo !== null) {
            $this->redirectRoute(
                'docente.grupo.asistencia.historial',
                ['grupoId' => $primerGrupo->id],
                navigate: true
            );

            return;
        }

        $this->redirectRoute('docente.asistencia.historial', navigate: true);
    }

    public function seleccionarGrupo(int $grupoId): void
    {
        $this->cargarGrupo($grupoId);

        $this->redirectRoute(
            'docente.grupo.asistencia.historial',
            ['grupoId' => $grupoId],
            navigate: true
        );
    }

    public function render()
    {
        $docente = Auth::user()?->docente;

        $relacionesGrupos = ['materia'];
        if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
            $relacionesGrupos[] = 'periodo';
        }

        $grupos = $docente
            ? $this->aplicarFiltroPeriodoAGruposQuery(
                $docente->grupos()->with($relacionesGrupos)
            )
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

        return view('components.docente.⚡historial-asistencia', [
            'grupos' => $grupos,
        ])->layout('layouts.docente');
    }

    private function cargarHistorial(): void
    {
        if ($this->grupo === null) {
            $this->historial = [
                'fechas' => [],
                'horas_por_fecha' => [],
                'estudiantes' => [],
            ];

            return;
        }

        $this->historial = $this->asistenciasService()
            ->historialSemestral($this->grupo);

        $notasFinales = $this->calificacionesService()
            ->notasFinales($this->grupo);

        foreach ($this->historial['estudiantes'] as &$estudiante) {
            $estudiante['nota_final'] =
                $notasFinales[$estudiante['id']] ?? null;
        }

        unset($estudiante);
    }

    private function obtenerPrimerGrupoDelPeriodo(): ?Grupo
    {
        $docente = Auth::user()?->docente;

        if (! $docente) {
            return null;
        }

        $relaciones = [
            'materia',
            'docente.user',
            'estudiantes.user',
            'evaluaciones',
        ];
        if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
            $relaciones[] = 'periodo';
        }

        return $this->aplicarFiltroPeriodoAGruposQuery(
            $docente->grupos()->with($relaciones)
        )
            ->orderBy('anio')
            ->orderBy('semestre')
            ->orderBy('id')
            ->get()
            ->sortBy(fn (Grupo $grupo) => mb_strtolower($grupo->materia->nombre)
                .'|'.$grupo->anio
                .'|'.$grupo->semestre
                .'|'.$grupo->id)
            ->first();
    }

    private function cargarGrupo(int $grupoId): Grupo
    {
        $relaciones = [
            'materia',
            'docente.user',
            'estudiantes.user',
            'evaluaciones',
        ];
        if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
            $relaciones[] = 'periodo';
        }

        return Grupo::query()
            ->with($relaciones)
            ->whereHas('docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->findOrFail($grupoId);
    }

    private function asistenciasService(): AsistenciasService
    {
        return app(AsistenciasService::class);
    }

    private function calificacionesService(): CalificacionesService
    {
        return app(CalificacionesService::class);
    }
}
