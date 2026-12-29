<?php

namespace App\Livewire\Docente;

use App\Livewire\Docente\Concerns\ConFiltroPeriodoDocente;
use App\Models\Grupo;
use App\Services\AsistenciasService;
use App\Services\PeriodoService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;

class GrupoAsistencia extends Component
{
    use ConFiltroPeriodoDocente;

    public ?Grupo $grupo = null;

    public string $fecha = '';

    public array $asistencias = [];

    public string $horaInicioClase = '';

    public string $horaFinClase = '';

    public function mount(?int $grupoId = null): void
    {
        $this->fecha = today()->toDateString();

        if ($grupoId !== null) {
            $this->grupo = $this->cargarGrupo($grupoId);
            $this->inicializarFiltroPeriodo($this->grupo);

            session(['docente_ultimo_grupo' => $this->grupo->id]);

            $this->cargarAsistencias();

            return;
        }

        $this->inicializarFiltroPeriodo();
        $this->grupo = $this->obtenerPrimerGrupoDelPeriodo();

        if ($this->grupo !== null) {
            session(['docente_ultimo_grupo' => $this->grupo->id]);

            $this->cargarAsistencias();
        }
    }

    protected function alCambiarPeriodoFiltro(): void
    {
        $this->horaInicioClase = '';
        $this->horaFinClase = '';
        $this->asistencias = [];

        $primerGrupo = $this->obtenerPrimerGrupoDelPeriodo();

        if ($primerGrupo !== null) {
            $this->redirectRoute(
                'docente.grupo.asistencia',
                ['grupoId' => $primerGrupo->id],
                navigate: true
            );

            return;
        }

        $this->redirectRoute('docente.asistencia', navigate: true);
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
        if ($this->grupo === null) {
            return;
        }

        $this->cargarAsistencias();
    }

    public function moverFecha(int $dias): void
    {
        if ($this->grupo === null) {
            return;
        }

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
        if ($this->grupo === null) {
            $this->asistencias = [];
            $this->horaInicioClase = '';
            $this->horaFinClase = '';

            return;
        }

        $this->validate([
            'fecha' => ['required', 'date'],
        ]);

        $this->grupo->loadMissing('estudiantes');

        $sesion = $this->asistenciasService()
            ->sesionPorFecha(
                $this->grupo,
                $this->fecha
            );

        $this->asistencias = $sesion['asistencias'];
        $this->horaInicioClase = $sesion['hora_inicio'];
        $this->horaFinClase = $sesion['hora_fin'];

        $this->dispatch(
            'asistencias-cargadas',
            asistencias: $this->asistencias,
            fecha: $this->fecha,
            horaInicio: $this->horaInicioClase,
            horaFin: $this->horaFinClase,
            guardado: false
        );
    }

    public function guardarAsistencias(
        array $asistencias,
        ?string $horaInicio = null,
        ?string $horaFin = null
    ): void {
        if ($this->grupo === null) {
            return;
        }

        $this->resetErrorBag(['periodo', 'horaInicio', 'horaFin']);

        if (! $this->asegurarPeriodoEditable($this->grupo, 'periodo')) {
            return;
        }

        $this->validate([
            'fecha' => ['required', 'date'],
        ]);

        $horaInicioValor = trim((string) ($horaInicio ?? $this->horaInicioClase));
        $horaFinValor = trim((string) ($horaFin ?? $this->horaFinClase));

        Validator::make(
            [
                'horaInicio' => $horaInicioValor !== '' ? $horaInicioValor : null,
                'horaFin' => $horaFinValor !== '' ? $horaFinValor : null,
            ],
            [
                'horaInicio' => ['nullable', 'date_format:H:i'],
                'horaFin' => ['nullable', 'date_format:H:i'],
            ],
            [
                'horaInicio.date_format' => 'La hora de inicio debe tener formato HH:MM.',
                'horaFin.date_format' => 'La hora de fin debe tener formato HH:MM.',
            ]
        )->validate();

        $this->grupo->loadMissing('estudiantes');

        $this->asistenciasService()
            ->guardarAsistencias(
                $this->grupo,
                $this->fecha,
                $asistencias,
                $horaInicioValor !== '' ? $horaInicioValor : null,
                $horaFinValor !== '' ? $horaFinValor : null
            );

        $sesion = $this->asistenciasService()
            ->sesionPorFecha(
                $this->grupo,
                $this->fecha
            );

        $this->asistencias = $sesion['asistencias'];
        $this->horaInicioClase = $sesion['hora_inicio'];
        $this->horaFinClase = $sesion['hora_fin'];
    }

    public function render()
    {
        $docente = Auth::user()?->docente;

        $relacionesGrupos = ['materia'];
        $conPeriodo = Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible();
        if ($conPeriodo) {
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

        $ultimasAsistencias = [];

        if ($this->grupo !== null) {
            $relacionesGrupo = [
                'materia',
                'docente.user',
                'estudiantes.user',
            ];
            if ($conPeriodo) {
                $relacionesGrupo[] = 'periodo';
            }

            $this->grupo->loadMissing($relacionesGrupo);

            $ultimasAsistencias = $this->asistenciasService()
                ->ultimasSesionesPorEstudiante($this->grupo);
        }

        return view('components.docente.⚡grupo-asistencia', [
            'grupos' => $grupos,
            'ultimasAsistencias' => $ultimasAsistencias,
        ])->layout('layouts.docente');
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
}
