<?php

namespace App\Livewire\Docente;

use App\Livewire\Docente\Concerns\ConFiltroPeriodoDocente;
use App\Models\Calificacion;
use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\Grupo;
use App\Models\PeriodoCierreActa;
use App\Services\CalificacionesService;
use App\Services\PeriodoService;
use App\Services\PonderacionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class GrupoNotas extends Component
{
    use ConFiltroPeriodoDocente;

    public ?Grupo $grupo = null;

    public string $nuevaEvaluacionNombre = '';

    public string $nuevaEvaluacionPorcentaje = '';

    public array $matrizNotas = [];

    /**
     * @var array<int, string>
     */
    public array $nivelacionNotas = [];

    /**
     * @var array<int, string>
     */
    public array $nivelacionObservaciones = [];

    #[Locked]
    public ?array $evaluacionEliminarModal = null;

    #[Locked]
    public bool $mostrarConfirmacionReemplazoNotas = false;

    #[Locked]
    public array $notasPendientes = [];

    #[Locked]
    public array $reemplazosNotas = [];

    public function mount(?int $grupoId = null): void
    {
        if ($grupoId !== null) {
            $this->grupo = $this->cargarGrupo($grupoId);
            $this->inicializarFiltroPeriodo($this->grupo);
            session(['docente_ultimo_grupo' => $this->grupo->id]);
            $this->cargarNotas();
            $this->cargarActasNivelacionSiCorresponde();

            return;
        }

        $this->inicializarFiltroPeriodo();
        $primerGrupo = $this->primerGrupoDelPeriodoFiltro();

        if ($primerGrupo !== null) {
            $this->grupo = $this->cargarGrupo((int) $primerGrupo->id);
            session(['docente_ultimo_grupo' => $this->grupo->id]);
            $this->cargarNotas();
            $this->cargarActasNivelacionSiCorresponde();
        } else {
            $this->grupo = null;
            $this->matrizNotas = [];
        }
    }

    protected function alCambiarPeriodoFiltro(): void
    {
        $primerGrupo = $this->primerGrupoDelPeriodoFiltro();

        if ($primerGrupo !== null) {
            $this->redirectRoute(
                'docente.grupo.notas',
                ['grupoId' => $primerGrupo->id],
                navigate: true
            );

            return;
        }

        $this->redirect(route('docente.notas'), navigate: true);
    }

    public function seleccionarGrupo(int $grupoId): void
    {
        $this->cargarGrupo($grupoId);

        $this->redirectRoute(
            'docente.grupo.notas',
            ['grupoId' => $grupoId],
            navigate: true
        );
    }

    public function cargarNotas(): void
    {
        if (! $this->grupo) {
            $this->matrizNotas = [];

            return;
        }

        $this->matrizNotas = $this->calificaciones()->matrizNotas($this->grupo);
    }

    public function agregarEvaluacion(): void
    {
        if (! $this->grupo || ! $this->asegurarPeriodoEditable($this->grupo, 'periodo')) {
            return;
        }

        $this->resetValidation();

        $this->validate([
            'nuevaEvaluacionNombre' => 'required|string|max:50',
            'nuevaEvaluacionPorcentaje' => 'nullable|numeric|min:0|max:100',
        ]);

        $nombre = trim($this->nuevaEvaluacionNombre);
        $porcentaje = $this->nuevaEvaluacionPorcentaje === ''
            ? null
            : (float) $this->nuevaEvaluacionPorcentaje;

        try {
            $this->calificaciones()->crearActividad($this->grupo, $nombre, $porcentaje);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $mensajes) {
                $this->addError('nuevaEvaluacionPorcentaje', $mensajes[0]);
            }

            return;
        }

        $this->nuevaEvaluacionNombre = '';
        $this->nuevaEvaluacionPorcentaje = '';
        $this->grupo->load(['evaluaciones' => fn ($query) => $query->orderBy('id')]);
        $this->cargarNotas();
    }

    public function actualizarPorcentaje(int $evaluacionId, mixed $porcentaje): void
    {
        if (! $this->grupo || ! $this->asegurarPeriodoEditable($this->grupo, 'periodo')) {
            return;
        }

        $this->resetValidation('actualizarPorcentaje');

        $evaluacion = $this->grupo->evaluaciones->firstWhere('id', $evaluacionId);

        if (! $evaluacion instanceof Evaluacion) {
            $this->addError('actualizarPorcentaje', 'La evaluación no pertenece al grupo.');

            return;
        }

        $valor = ($porcentaje === '' || $porcentaje === null)
            ? null
            : (float) $porcentaje;

        if ($valor === null && $evaluacion->tipo !== 'personalizada') {
            $this->addError(
                'actualizarPorcentaje',
                'Solo las evaluaciones personalizadas admiten la opción «Sin %».'
            );

            return;
        }

        try {
            $this->ponderaciones()->actualizarPorcentaje($this->grupo, $evaluacionId, $valor);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $mensajes) {
                $this->addError('actualizarPorcentaje', $mensajes[0]);
            }

            return;
        }

        $this->grupo->load(['evaluaciones' => fn ($query) => $query->orderBy('id')]);
        $this->dispatch('ponderaciones-actualizadas', evaluaciones: $this->grupo->evaluaciones->toArray());
    }

    public function solicitarEliminarEvaluacion(int $evaluacionId): void
    {
        if (! $this->grupo || ! $this->asegurarPeriodoEditable($this->grupo, 'periodo')) {
            return;
        }

        $this->resetValidation('eliminarEvaluacion');

        $evaluacion = Evaluacion::query()
            ->where('grupo_id', $this->grupo->id)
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
        if (! $this->grupo || ! $this->asegurarPeriodoEditable($this->grupo, 'periodo')) {
            $this->evaluacionEliminarModal = null;

            return;
        }

        if ($this->evaluacionEliminarModal === null) {
            return;
        }

        $evaluacionId = (int) $this->evaluacionEliminarModal['id'];
        $this->evaluacionEliminarModal = null;

        $this->eliminarEvaluacion($evaluacionId);
    }

    public function eliminarEvaluacion(int $evaluacionId): void
    {
        if (! $this->grupo || ! $this->asegurarPeriodoEditable($this->grupo, 'periodo')) {
            return;
        }

        $this->resetValidation('eliminarEvaluacion');

        try {
            $this->ponderaciones()->eliminarEvaluacion($this->grupo, $evaluacionId);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $mensajes) {
                $this->addError('eliminarEvaluacion', $mensajes[0]);
            }

            return;
        }

        $this->grupo->load(['evaluaciones' => fn ($query) => $query->orderBy('id')]);
        $this->cargarNotas();
    }

    public function guardarNotas(array $datosNotas): void
    {
        if (! $this->grupo || ! $this->asegurarPeriodoEditable($this->grupo, 'periodo')) {
            return;
        }

        $this->solicitarGuardarNotas($datosNotas);
    }

    public function solicitarGuardarNotas(array $datosNotas): void
    {
        if (! $this->grupo || ! $this->asegurarPeriodoEditable($this->grupo, 'periodo')) {
            return;
        }

        $this->resetValidation();

        $reemplazos = $this->detectarReemplazosDeParciales($datosNotas);

        if ($reemplazos === []) {
            $this->persistirNotas($datosNotas);
            $this->dispatch('notas-guardadas');

            return;
        }

        $this->notasPendientes = $datosNotas;
        $this->reemplazosNotas = $reemplazos;
        $this->mostrarConfirmacionReemplazoNotas = true;
    }

    public function confirmarReemplazoNotas(): void
    {
        if (! $this->grupo || ! $this->asegurarPeriodoEditable($this->grupo, 'periodo')) {
            $this->limpiarConfirmacionReemplazoNotas();

            return;
        }

        if (
            ! $this->mostrarConfirmacionReemplazoNotas
            || $this->notasPendientes === []
        ) {
            return;
        }

        $datosNotas = $this->notasPendientes;

        $this->limpiarConfirmacionReemplazoNotas();

        $this->persistirNotas($datosNotas);
        $this->dispatch('notas-guardadas');
    }

    public function cancelarReemplazoNotas(): void
    {
        $this->limpiarConfirmacionReemplazoNotas();
        $this->dispatch('notas-reemplazo-cancelado');
    }

    public function guardarNivelacion(int $estudianteId, PeriodoService $service): void
    {
        $this->resetValidation([
            'nivelacion',
            "nivelacionNotas.{$estudianteId}",
            "nivelacionObservaciones.{$estudianteId}",
        ]);

        if (! $this->grupo || ! $this->periodoSoloLectura || ! $this->periodoPermiteNivelaciones) {
            $this->addError('nivelacion', 'Las nivelaciones independientes no están habilitadas para este grupo.');

            return;
        }

        $docente = Auth::user()?->docente;

        if (! $docente) {
            abort(403, 'El usuario autenticado no tiene un registro de docente.');
        }

        $valorRaw = $this->nivelacionNotas[$estudianteId] ?? '';
        $valorNormalizado = is_string($valorRaw) ? trim($valorRaw) : $valorRaw;
        $this->nivelacionNotas[$estudianteId] = $valorNormalizado === '' || $valorNormalizado === null
            ? ''
            : (string) $valorNormalizado;

        $this->validate([
            "nivelacionNotas.{$estudianteId}" => ['nullable', 'numeric', 'min:0', 'max:5'],
            "nivelacionObservaciones.{$estudianteId}" => ['nullable', 'string', 'max:1000'],
        ], [
            "nivelacionNotas.{$estudianteId}.numeric" => 'La nota de nivelación debe ser un número.',
            "nivelacionNotas.{$estudianteId}.min" => 'La nota de nivelación debe estar entre 0.0 y 5.0.',
            "nivelacionNotas.{$estudianteId}.max" => 'La nota de nivelación debe estar entre 0.0 y 5.0.',
            "nivelacionObservaciones.{$estudianteId}.max" => 'La observación no puede superar 1000 caracteres.',
        ]);

        $nota = $this->nivelacionNotas[$estudianteId] === ''
            ? null
            : (float) $this->nivelacionNotas[$estudianteId];

        $observacion = isset($this->nivelacionObservaciones[$estudianteId])
            ? trim((string) $this->nivelacionObservaciones[$estudianteId])
            : null;

        try {
            $acta = $service->registrarNotaNivelacion(
                $docente,
                $this->grupo,
                $estudianteId,
                $nota,
                $observacion !== '' ? $observacion : null
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $mensajes) {
                $this->addError('nivelacion', $mensajes[0] ?? 'No se pudo guardar la nivelación.');
            }

            return;
        }

        $this->nivelacionNotas[$estudianteId] = $acta->nota_nivelacion !== null
            ? (string) round((float) $acta->nota_nivelacion, 2)
            : '';
        $this->nivelacionObservaciones[$estudianteId] = (string) ($acta->observacion_nivelacion ?? '');

        session()->flash('mensaje_nivelacion', 'Nivelación guardada correctamente sin modificar las calificaciones regulares.');
    }

    /**
     * @return array<int, array{estudiante: string, evaluacion: string, anterior: mixed, nueva: mixed}>
     */
    private function detectarReemplazosDeParciales(array $datosNotas): array
    {
        $evaluaciones = $this->grupo->evaluaciones->keyBy('id');
        $estudiantes = $this->grupo->estudiantes->keyBy('id');
        $reemplazos = [];

        foreach ($datosNotas as $estudianteId => $notas) {
            $estudianteId = (int) $estudianteId;

            if (
                ! $estudiantes->has($estudianteId)
                || ! is_array($notas)
            ) {
                continue;
            }

            foreach ($notas as $evaluacionId => $nuevaNota) {
                $evaluacionId = (int) $evaluacionId;
                $evaluacion = $evaluaciones->get($evaluacionId);

                if (
                    ! $evaluacion instanceof Evaluacion
                    || ! $this->esParcialOficial($evaluacion)
                    || $nuevaNota === null
                    || $nuevaNota === ''
                    || ! is_numeric($nuevaNota)
                ) {
                    continue;
                }

                $existente = Calificacion::query()
                    ->where('evaluacion_id', $evaluacionId)
                    ->where('estudiante_id', $estudianteId)
                    ->first();

                if (
                    ! $existente
                    || $existente->nota === null
                ) {
                    continue;
                }

                $reemplazos[] = [
                    'estudiante' => $estudiantes->get($estudianteId)
                        ?->user
                        ?->name ?? 'Estudiante',
                    'evaluacion' => $evaluacion->nombre,
                    'anterior' => $existente->nota,
                    'nueva' => $nuevaNota,
                ];
            }
        }

        return $reemplazos;
    }

    private function esParcialOficial(Evaluacion $evaluacion): bool
    {
        return $evaluacion->tipo === 'parcial';
    }

    private function persistirNotas(array $datosNotas): void
    {
        $this->calificaciones()->guardarNotas($this->grupo, $datosNotas);
        $this->cargarNotas();
    }

    private function limpiarConfirmacionReemplazoNotas(): void
    {
        $this->mostrarConfirmacionReemplazoNotas = false;
        $this->notasPendientes = [];
        $this->reemplazosNotas = [];
    }

    public function render()
    {
        $docente = Auth::user()?->docente;

        $grupos = collect();

        if ($docente) {
            $relacionesGrupos = ['materia'];
            if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
                $relacionesGrupos[] = 'periodo';
            }

            $gruposQuery = Grupo::query()
                ->where('docente_id', (int) $docente->id)
                ->with($relacionesGrupos)
                ->orderBy('anio')
                ->orderBy('semestre')
                ->orderBy('id');

            if ($this->tienePeriodosConfigurados) {
                $this->aplicarFiltroPeriodoAGruposQuery($gruposQuery);
            }

            $grupos = $gruposQuery
                ->get()
                ->sortBy(fn (Grupo $grupo) => mb_strtolower($grupo->materia->nombre)
                    .'|'.$grupo->anio
                    .'|'.$grupo->semestre
                    .'|'.$grupo->id)
                ->values();

            $docente->setRelation('grupos', $grupos);
        }

        $comentariosNotas = [];
        $evaluacionesConNotas = [];
        $resumenPonderacion = [
            'asignado' => 0.0,
            'disponible' => 100.0,
        ];
        $notasSoloLectura = $this->periodoSoloLectura;
        $actasReprobados = collect();
        $tablaActasDisponible = PeriodoService::tablaActasCierreDisponible();

        if ($this->grupo !== null) {
            $notasSoloLectura = $this->periodoSoloLectura || ! $this->grupo->esEditable();
            $evaluacionIds = $this->grupo->evaluaciones->pluck('id')->all();

            if ($evaluacionIds !== []) {
                $calificacionesConComentario = Calificacion::query()
                    ->whereIn('evaluacion_id', $evaluacionIds)
                    ->whereNotNull('comentario')
                    ->get(['estudiante_id', 'evaluacion_id', 'comentario']);

                foreach ($calificacionesConComentario as $calificacion) {
                    $comentarioLimpio = trim((string) $calificacion->comentario);

                    if ($comentarioLimpio !== '') {
                        $comentariosNotas[$calificacion->estudiante_id][$calificacion->evaluacion_id] = $comentarioLimpio;
                    }
                }

                $evaluacionesConNotas = Calificacion::query()
                    ->whereIn('evaluacion_id', $evaluacionIds)
                    ->whereNotNull('nota')
                    ->distinct()
                    ->pluck('evaluacion_id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();
            }

            $resumenPonderacion = $this->ponderaciones()->resumenGrupo($this->grupo);

            if (
                $this->periodoSoloLectura
                && $this->periodoPermiteNivelaciones
                && $tablaActasDisponible
                && Grupo::columnaPeriodoDisponible()
                && $this->grupo->periodo_id !== null
            ) {
                $actasReprobados = PeriodoCierreActa::query()
                    ->with('estudiante.user')
                    ->where('periodo_id', (int) $this->grupo->periodo_id)
                    ->where('grupo_id', (int) $this->grupo->id)
                    ->where('aprobado_original', false)
                    ->get()
                    ->sortBy(fn (PeriodoCierreActa $acta) => mb_strtolower($acta->estudiante?->user?->name ?? ''))
                    ->values();
            }
        }

        return view('components.docente.⚡grupo-notas', [
            'grupos' => $grupos,
            'comentariosNotas' => $comentariosNotas,
            'evaluacionesConNotas' => $evaluacionesConNotas,
            'resumenPonderacion' => $resumenPonderacion,
            'notasSoloLectura' => $notasSoloLectura,
            'actasReprobados' => $actasReprobados,
            'tablaActasDisponible' => $tablaActasDisponible,
        ])->layout('layouts.docente');
    }

    private function cargarActasNivelacionSiCorresponde(): void
    {
        if (
            $this->grupo === null
            || ! $this->periodoSoloLectura
            || ! $this->periodoPermiteNivelaciones
            || ! PeriodoService::tablaActasCierreDisponible()
            || ! Grupo::columnaPeriodoDisponible()
            || $this->grupo->periodo_id === null
        ) {
            return;
        }

        $this->grupo->loadMissing('periodo');

        if (! $this->grupo->estaCerrado() || $this->grupo->periodo === null) {
            return;
        }

        $actasExistentes = PeriodoCierreActa::query()
            ->where('periodo_id', (int) $this->grupo->periodo_id)
            ->where('grupo_id', (int) $this->grupo->id)
            ->get();

        $estudiantesIds = $this->grupo->estudiantes->pluck('id')->map(fn ($id): int => (int) $id);
        $idsConActa = $actasExistentes->pluck('estudiante_id')->map(fn ($id): int => (int) $id);

        if ($estudiantesIds->isNotEmpty() && $estudiantesIds->diff($idsConActa)->isNotEmpty()) {
            app(PeriodoService::class)->generarRespaldoCierrePeriodo(
                $this->grupo->periodo,
                $this->grupo->cerrado_at ?? now()
            );

            $actasExistentes = PeriodoCierreActa::query()
                ->where('periodo_id', (int) $this->grupo->periodo_id)
                ->where('grupo_id', (int) $this->grupo->id)
                ->get();
        }

        foreach ($actasExistentes as $acta) {
            $estId = (int) $acta->estudiante_id;
            $this->nivelacionNotas[$estId] = $acta->nota_nivelacion !== null
                ? (string) round((float) $acta->nota_nivelacion, 2)
                : '';
            $this->nivelacionObservaciones[$estId] = (string) ($acta->observacion_nivelacion ?? '');
        }
    }

    private function primerGrupoDelPeriodoFiltro(): ?Grupo
    {
        $docente = Auth::user()?->docente;

        if (! $docente) {
            return null;
        }

        $relacionesGrupos = ['materia'];
        if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
            $relacionesGrupos[] = 'periodo';
        }

        $query = Grupo::query()
            ->where('docente_id', (int) $docente->id)
            ->with($relacionesGrupos);

        if ($this->tienePeriodosConfigurados) {
            $this->aplicarFiltroPeriodoAGruposQuery($query);
        }

        return $query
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
            'evaluaciones' => fn ($query) => $query->orderBy('id'),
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

    private function calificaciones(): CalificacionesService
    {
        return app(CalificacionesService::class);
    }

    private function ponderaciones(): PonderacionService
    {
        return app(PonderacionService::class);
    }
}
