<?php

namespace App\Livewire\Docente;

use App\Livewire\Docente\Concerns\ConFiltroPeriodoDocente;
use App\Models\Actividad;
use App\Models\ActividadRespuesta;
use App\Models\CalendarioEvento;
use App\Models\Calificacion;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\IaBorradorTaller;
use App\Models\RecursoReutilizacion;
use App\Services\ActividadesService;
use App\Services\PeriodoService;
use App\Services\PonderacionService;
use App\Services\RecursoReutilizacionService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

class GrupoActividades extends Component
{
    use ConFiltroPeriodoDocente;
    use WithFileUploads;

    /**
     * @var array<string, bool>
     */
    private static array $tablaBorradoresDisponibleCache = [];

    public ?int $grupoSeleccionadoId = null;

    public ?int $filtroGrupoId = null;

    public string $tipo = '';

    public string $tipoPersonalizado = '';

    public string $titulo = '';

    public ?int $evaluacionConfiguradaId = null;

    public string $porcentajeTaller = '0';

    public string $descripcion = '';

    public string $fechaLimite = '';

    public string $horaLimite = '';

    public $archivo = null;

    public ?array $detalleRespuesta = null;

    public ?int $actividadEditandoId = null;

    #[Locked]
    public bool $mostrarModalEditarActividad = false;

    #[Locked]
    public ?string $actividadEditandoArchivo = null;

    #[Locked]
    public string $actividadEditandoFechaOriginal = '';

    #[Locked]
    public string $actividadEditandoHoraOriginal = '';

    #[Locked]
    public bool $actividadEditandoEsIndividual = false;

    /**
     * @var array<int, array{id: int, nombre: string, email: string}>
     */
    #[Locked]
    public array $actividadEditandoEstudiantes = [];

    public ?int $actividadEliminarId = null;

    public ?int $actividadRespuestasId = null;

    public ?int $respuestaSeleccionadaId = null;

    public bool $mostrarDetalleRespuesta = false;

    public bool $mostrarConfirmacionEliminar = false;

    public bool $mostrarRespuestas = false;

    public array $notas = [];

    public array $comentarios = [];

    public bool $mostrarModalMensaje = false;

    public ?int $actividadMensajeId = null;

    public string $mensajeDocente = '';

    public bool $mostrarModalMensajeIndividual = false;

    public ?int $respuestaMensajeId = null;

    public string $mensajeDocenteIndividual = '';

    #[Locked]
    public ?int $borradorPublicarId = null;

    #[Locked]
    public bool $mostrarModalPublicarBorrador = false;

    #[Locked]
    public ?int $borradorGrupoId = null;

    public string $borradorTipo = '';

    public string $borradorTipoPersonalizado = '';

    #[Locked]
    public ?int $borradorEvaluacionId = null;

    public string $borradorTitulo = '';

    public string $borradorDescripcion = '';

    public string $borradorContenidoDocumento = '';

    /**
     * @var array<int, array{clave: string, origen: string, titulo: string, nombre: ?string, ruta: ?string, mime: ?string, preview_data_uri: ?string}>
     */
    #[Locked]
    public array $borradorImagenes = [];

    /**
     * Mapa interno bloqueado [clave => bloque_visual] para restaurar bloques `visual-ia` al compilar.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $borradorVisualesIaMapa = [];

    #[Locked]
    public int $borradorSiguienteNumeroImagen = 1;

    #[Locked]
    public int $borradorEditorVersion = 0;

    public $borradorImagenNueva = null;

    public bool $borradorEsIndividual = false;

    public array $borradorEstudianteIds = [];

    public string $borradorBusquedaEstudiante = '';

    #[Locked]
    public bool $borradorTienePdf = false;

    public string $borradorFechaLimite = '';

    public string $borradorHoraLimite = '';

    public string $borradorPorcentaje = '0';

    public string $borradorTipoEventoCalendario = '';

    // Modal Reutilizar en otro ciclo
    #[Locked]
    public bool $mostrarModalReutilizar = false;

    #[Locked]
    public ?int $reutilizarActividadId = null;

    #[Locked]
    public string $reutilizarActividadTitulo = '';

    public string $reutilizarPeriodoDestinoId = '';

    public string $reutilizarGrupoDestinoId = '';

    public string $reutilizarFechaLimite = '';

    public string $reutilizarHoraLimite = '23:59';

    /**
     * @var array<int, array{id: int, etiqueta: string, grupos: array<int, array{id: int, materia_id: int, nombre: string, ciclo: string}>}>
     */
    #[Locked]
    public array $destinosReutilizacion = [];

    public function mount(?int $grupoId = null): void
    {
        $this->fechaLimite = today()->toDateString();
        $this->horaLimite = '23:59';

        $grupoContexto = null;

        if ($grupoId) {
            $grupoContexto = Grupo::query()
                ->whereKey($grupoId)
                ->whereHas('docente', function ($query) {
                    $query->where('user_id', Auth::id());
                })
                ->first();

            $this->grupoSeleccionadoId = $grupoId;

            session(['docente_ultimo_grupo' => $grupoId]);
        }

        $this->inicializarFiltroPeriodo($grupoContexto);
    }

    protected function alCambiarPeriodoFiltro(): void
    {
        $gruposQuery = Grupo::query()
            ->whereHas('docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->orderByDesc('anio')
            ->orderBy('semestre')
            ->orderBy('id');

        if ($this->tienePeriodosConfigurados) {
            $this->aplicarFiltroPeriodoAGruposQuery($gruposQuery);
        }

        $primerGrupoId = $gruposQuery->value('id');

        $this->grupoSeleccionadoId = $primerGrupoId !== null ? (int) $primerGrupoId : null;
        $this->filtroGrupoId = $primerGrupoId !== null ? (int) $primerGrupoId : null;

        $this->limpiarFormulario();
        $this->cancelarPublicacionBorradorIa();
        $this->cancelarEliminacion();
        $this->cancelarModalMensaje();
        $this->cancelarMensajeIndividual();
        $this->cerrarRespuestas();
        $this->cerrarDetalleRespuesta();
        $this->cerrarModalReutilizar();
        $this->resetValidation();
    }

    public function updatedGrupoSeleccionadoId($valor): void
    {
        if (! $this->actividadEditandoId) {
            $this->evaluacionConfiguradaId = null;
            $this->porcentajeTaller = '0';
        }
    }

    public function updatedTipo(): void
    {
        if ($this->tipo !== 'otro') {
            $this->tipoPersonalizado = '';
            $this->resetValidation('tipoPersonalizado');
        }

        $this->evaluacionConfiguradaId = null;
        $this->resetValidation('evaluacionConfiguradaId');

        if ($this->tipo === '') {
            $this->porcentajeTaller = '0';
        }
    }

    public function updatedEvaluacionConfiguradaId($valor): void
    {
        if ($valor === '' || $valor === null) {
            $this->evaluacionConfiguradaId = null;

            return;
        }

        $grupo = $this->grupoSeleccionadoId ? $this->obtenerGrupoSeleccionado() : null;

        if (! $grupo || $this->tipo === '') {
            $this->evaluacionConfiguradaId = null;

            return;
        }

        $evaluacion = $this->ponderaciones()
            ->evaluacionesDisponiblesParaActividad($grupo, $this->tipo)
            ->firstWhere('id', (int) $valor);

        if (! $evaluacion) {
            $this->evaluacionConfiguradaId = null;
            $this->addError('evaluacionConfiguradaId', 'La evaluación seleccionada ya no está disponible.');

            return;
        }

        $this->evaluacionConfiguradaId = $evaluacion->id;
        $this->titulo = $evaluacion->nombre;
        $this->porcentajeTaller = $evaluacion->porcentaje !== null
            ? (string) (int) round((float) $evaluacion->porcentaje)
            : '0';
    }

    public function crearActividad(): void
    {
        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $datos = $this->validarFormulario();

        $grupo = $this->obtenerGrupoSeleccionado();

        if (! $this->asegurarPeriodoEditable($grupo)) {
            return;
        }

        $docente = $this->obtenerDocenteParaGrupo($grupo);
        $porcentaje = $this->porcentajeTaller === '' ? 0.0 : (float) $this->porcentajeTaller;

        try {
            app(ActividadesService::class)->crearActividad(
                docente: $docente,
                grupo: $grupo,
                datos: [
                    'tipo' => $this->tipo,
                    'tipo_personalizado' => $this->tipoPersonalizado,
                    'titulo' => $datos['titulo'],
                    'descripcion' => $datos['descripcion'] ?? null,
                    'fecha_limite' => $datos['fechaLimite'],
                    'hora_limite' => $datos['horaLimite'],
                    'porcentaje' => $porcentaje,
                    'evaluacion_id' => $this->evaluacionConfiguradaId,
                ],
                archivo: $this->archivo,
            );
        } catch (ValidationException $e) {
            throw $this->mapearValidacionServicio($e, [
                'evaluacion_id' => 'evaluacionConfiguradaId',
                'tipo_personalizado' => 'tipoPersonalizado',
                'fecha_limite' => 'fechaLimite',
                'hora_limite' => 'horaLimite',
            ]);
        }

        $this->limpiarFormulario();

        session()->flash(
            'mensaje',
            'La actividad fue creada correctamente.'
        );
    }

    public function editar(int $actividadId): void
    {
        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $relaciones = ['evaluacion', 'grupo'];

        if (ActividadesService::columnasIndividualesDisponibles()) {
            $relaciones[] = 'estudiantes.user:id,name,email';
        }

        $actividad = Actividad::query()
            ->with($relaciones)
            ->whereKey($actividadId)
            ->whereHas('grupo', function ($query) {
                $query->whereHas('docente', function ($q) {
                    $q->where('user_id', Auth::id());
                });
            })
            ->firstOrFail();

        if (! $this->asegurarPeriodoEditable($actividad->grupo)) {
            return;
        }

        $this->actividadEditandoId = $actividad->id;

        $this->grupoSeleccionadoId = $actividad->grupo_id;
        $tipoExistente = mb_strtolower(trim((string) $actividad->tipo), 'UTF-8');
        if (in_array($tipoExistente, ActividadesService::TIPOS_PREDETERMINADOS, true)) {
            $this->tipo = $tipoExistente;
            $this->tipoPersonalizado = '';
        } else {
            $this->tipo = 'otro';
            $this->tipoPersonalizado = trim((string) $actividad->tipo);
        }
        $this->titulo = $actividad->titulo;
        $this->evaluacionConfiguradaId = null;
        $this->porcentajeTaller = $actividad->evaluacion?->porcentaje !== null
            ? (string) (int) round((float) $actividad->evaluacion->porcentaje)
            : '0';
        $this->descripcion = $actividad->descripcion ?? '';
        $this->fechaLimite = $actividad->fecha_limite->format('Y-m-d');
        $this->horaLimite = substr((string) $actividad->hora_limite, 0, 5);
        $this->archivo = null;

        $this->actividadEditandoArchivo = $actividad->archivo;
        $this->actividadEditandoFechaOriginal = $actividad->fecha_limite->format('Y-m-d');
        $this->actividadEditandoHoraOriginal = substr((string) $actividad->hora_limite, 0, 5);
        $this->actividadEditandoEsIndividual = ActividadesService::columnasIndividualesDisponibles()
            && (bool) $actividad->es_individual;
        $this->actividadEditandoEstudiantes = $this->actividadEditandoEsIndividual
            ? $actividad->estudiantes
                ->map(static fn (Estudiante $est): array => [
                    'id' => (int) $est->id,
                    'nombre' => trim((string) ($est->user?->name ?? 'Estudiante')),
                    'email' => (string) ($est->user?->email ?? ''),
                ])
                ->sortBy('nombre')
                ->values()
                ->all()
            : [];

        $this->mostrarModalEditarActividad = true;
        $this->resetValidation();
    }

    public function cerrarModalEditarActividad(): void
    {
        $this->mostrarModalEditarActividad = false;
        $this->limpiarFormulario();
        $this->resetValidation();
    }

    public function actualizarActividad(): void
    {
        if (! $this->actividadEditandoId) {
            return;
        }

        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $datos = $this->validarFormularioEdicionPublicada();

        $actividad = Actividad::query()
            ->with('grupo.docente')
            ->whereKey($this->actividadEditandoId)
            ->whereHas('grupo', function ($query) {
                $query->whereHas('docente', function ($q) {
                    $q->where('user_id', Auth::id());
                });
            })
            ->firstOrFail();

        // Verificamos que el nuevo grupo seleccionado
        // también pertenezca al docente.
        $grupo = $this->obtenerGrupoSeleccionado();

        if (! $this->asegurarPeriodoEditable($actividad->grupo) || ! $this->asegurarPeriodoEditable($grupo)) {
            return;
        }

        $docente = $this->obtenerDocenteParaGrupo($grupo);
        $porcentaje = $this->porcentajeTaller === '' ? 0.0 : (float) $this->porcentajeTaller;

        try {
            // Protección server-side: una actividad publicada NO permite modificar
            // fecha límite, hora límite ni el documento PDF adjunto.
            app(ActividadesService::class)->actualizarActividad(
                docente: $docente,
                actividad: $actividad,
                grupoDestino: $grupo,
                datos: [
                    'tipo' => $this->tipo,
                    'tipo_personalizado' => $this->tipoPersonalizado,
                    'titulo' => $datos['titulo'],
                    'descripcion' => $datos['descripcion'] ?? null,
                    'fecha_limite' => $actividad->fecha_limite->format('Y-m-d'),
                    'hora_limite' => substr((string) $actividad->hora_limite, 0, 5),
                    'porcentaje' => $porcentaje,
                ],
                archivo: null,
            );
        } catch (ValidationException $e) {
            throw $this->mapearValidacionServicio($e, [
                'tipo_personalizado' => 'tipoPersonalizado',
                'fecha_limite' => 'fechaLimite',
                'hora_limite' => 'horaLimite',
            ]);
        }

        $this->cerrarModalEditarActividad();

        session()->flash(
            'mensaje',
            'La actividad fue actualizada correctamente.'
        );
    }

    public function abrirModalMensaje(int $actividadId): void
    {
        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $actividad = Actividad::query()
            ->with('grupo')
            ->whereKey($actividadId)
            ->whereHas('grupo.docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->firstOrFail();

        if (! $this->asegurarPeriodoEditable($actividad->grupo)) {
            return;
        }

        if (mb_strtolower($actividad->tipo, 'UTF-8') !== 'taller') {
            abort(403, 'Esta opción solo está disponible para talleres.');
        }

        $this->actividadMensajeId = $actividad->id;
        $this->mensajeDocente = $actividad->mensaje_docente ?? '';
        $this->mostrarModalMensaje = true;
    }

    public function guardarMensajeDocente(): void
    {
        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $datos = $this->validate([
            'mensajeDocente' => ['nullable', 'string', 'max:5000'],
        ]);

        $actividad = Actividad::query()
            ->with('grupo')
            ->whereKey($this->actividadMensajeId)
            ->whereHas('grupo.docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->firstOrFail();

        if (! $this->asegurarPeriodoEditable($actividad->grupo)) {
            return;
        }

        if (mb_strtolower($actividad->tipo, 'UTF-8') !== 'taller') {
            abort(403, 'Esta opción solo está disponible para talleres.');
        }

        $actividad->update([
            'mensaje_docente' => trim($datos['mensajeDocente'] ?? '') ?: null,
        ]);

        $this->cancelarModalMensaje();

        session()->flash('mensaje', 'El mensaje del taller se guardó correctamente.');
    }

    public function cancelarModalMensaje(): void
    {
        $this->mostrarModalMensaje = false;
        $this->actividadMensajeId = null;
        $this->mensajeDocente = '';
        $this->resetValidation('mensajeDocente');
    }

    public function verRespuestas(int $actividadId): void
    {
        $actividad = Actividad::query()
            ->whereKey($actividadId)
            ->whereHas('grupo', function ($query) {
                $query->whereHas('docente', function ($q) {
                    $q->where('user_id', Auth::id());
                });
            })
            ->with('evaluacion.calificaciones')
            ->firstOrFail();

        $this->actividadRespuestasId = $actividadId;
        $this->mostrarRespuestas = true;

        /*
         * Precarga la nota y el comentario ya guardados para que el docente
         * pueda editarlos sin volver a escribirlos.
         */
        $this->notas = [];
        $this->comentarios = [];

        $respuestas = $actividad->respuestas()->get();

        foreach ($respuestas as $respuesta) {
            $calificacion = $actividad->evaluacion?->calificaciones
                ->firstWhere('estudiante_id', $respuesta->estudiante_id);

            $this->notas[$respuesta->id] = $calificacion
                ? (float) $calificacion->nota
                : null;

            $this->comentarios[$respuesta->id] = $calificacion?->comentario ?? '';
        }
    }

    public function cerrarRespuestas(): void
    {
        $this->actividadRespuestasId = null;
        $this->mostrarRespuestas = false;
    }

    public function solicitarEliminacion(int $actividadId): void
    {
        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $actividad = Actividad::query()
            ->with('grupo')
            ->whereKey($actividadId)
            ->whereHas('grupo', function ($query) {
                $query->whereHas('docente', function ($q) {
                    $q->where('user_id', Auth::id());
                });
            })
            ->firstOrFail();

        if (! $this->asegurarPeriodoEditable($actividad->grupo)) {
            return;
        }

        $this->actividadEliminarId = $actividad->id;
        $this->mostrarConfirmacionEliminar = true;
    }

    public function cancelarEliminacion(): void
    {
        $this->actividadEliminarId = null;
        $this->mostrarConfirmacionEliminar = false;
    }

    public function eliminarActividad(): void
    {
        if (! $this->actividadEliminarId) {
            return;
        }

        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $actividad = Actividad::query()
            ->with('grupo')
            ->whereKey($this->actividadEliminarId)
            ->whereHas('grupo', function ($query) {
                $query->whereHas('docente', function ($q) {
                    $q->where('user_id', Auth::id());
                });
            })
            ->firstOrFail();

        if (! $this->asegurarPeriodoEditable($actividad->grupo)) {
            return;
        }

        $archivo = $actividad->archivo;
        $actividadId = $actividad->id;

        DB::transaction(function () use ($actividad, $actividadId) {
            $actividad->delete();
            app(RecursoReutilizacionService::class)->eliminarVinculosDeDestino(
                RecursoReutilizacion::TIPO_ACTIVIDAD,
                (int) $actividadId
            );
        });

        if ($archivo && ! RecursoReutilizacionService::archivoActividadCompartido($archivo)) {
            Storage::disk('public')->delete($archivo);
        }

        $this->actividadEliminarId = null;
        $this->mostrarConfirmacionEliminar = false;

        if ($this->actividadEditandoId === $actividadId) {
            $this->cerrarModalEditarActividad();
        }

        session()->flash(
            'mensaje',
            'La actividad fue eliminada correctamente.'
        );
    }

    public function abrirModalReutilizar(int $actividadId, RecursoReutilizacionService $reutilizacionService): void
    {
        $docente = Auth::user()?->docente;
        if (! $docente) {
            return;
        }

        $this->resetValidation('reutilizar');

        $actividad = Actividad::query()
            ->with('grupo')
            ->whereKey($actividadId)
            ->whereHas('grupo', static fn ($q) => $q->where('docente_id', $docente->id))
            ->first();

        if (! $actividad) {
            return;
        }

        $destinos = $reutilizacionService->listarDestinosActivos(
            $docente,
            $actividad->grupo?->periodo_id !== null ? (int) $actividad->grupo->periodo_id : $this->periodoFiltroIdInt()
        );

        $this->destinosReutilizacion = $destinos;
        $this->reutilizarActividadId = (int) $actividad->id;
        $this->reutilizarActividadTitulo = (string) $actividad->titulo;
        $this->reutilizarFechaLimite = today()->addDays(7)->toDateString();
        $this->reutilizarHoraLimite = $actividad->hora_limite ? substr((string) $actividad->hora_limite, 0, 5) : '23:59';

        $primerPeriodo = $destinos[0] ?? null;
        $this->reutilizarPeriodoDestinoId = $primerPeriodo !== null ? (string) $primerPeriodo['id'] : '';
        $this->reutilizarGrupoDestinoId = $this->sugerirGrupoDestino($primerPeriodo, $actividad->grupo?->materia_id);
        $this->mostrarModalReutilizar = true;
    }

    public function updatedReutilizarPeriodoDestinoId(): void
    {
        $periodo = collect($this->destinosReutilizacion)->firstWhere('id', (int) $this->reutilizarPeriodoDestinoId);
        $actividad = $this->reutilizarActividadId !== null
            ? Actividad::query()->with('grupo')->find($this->reutilizarActividadId)
            : null;
        $this->reutilizarGrupoDestinoId = $this->sugerirGrupoDestino(
            is_array($periodo) ? $periodo : null,
            $actividad?->grupo?->materia_id
        );
    }

    public function cerrarModalReutilizar(): void
    {
        $this->mostrarModalReutilizar = false;
        $this->reutilizarActividadId = null;
        $this->reutilizarActividadTitulo = '';
        $this->reutilizarPeriodoDestinoId = '';
        $this->reutilizarGrupoDestinoId = '';
        $this->reutilizarFechaLimite = '';
        $this->reutilizarHoraLimite = '23:59';
        $this->destinosReutilizacion = [];
        $this->resetValidation('reutilizar');
    }

    public function confirmarReutilizar(RecursoReutilizacionService $reutilizacionService): void
    {
        $docente = Auth::user()?->docente;
        if (! $docente || $this->reutilizarActividadId === null) {
            return;
        }

        $this->resetValidation('reutilizar');

        if (! ctype_digit($this->reutilizarPeriodoDestinoId) || ! ctype_digit($this->reutilizarGrupoDestinoId)) {
            $this->addError('reutilizar', 'Selecciona un ciclo y una asignatura destino válidos.');

            return;
        }

        try {
            $reutilizacionService->reutilizarActividad(
                $docente,
                $this->reutilizarActividadId,
                (int) $this->reutilizarPeriodoDestinoId,
                (int) $this->reutilizarGrupoDestinoId,
                $this->reutilizarFechaLimite,
                $this->reutilizarHoraLimite
            );
        } catch (ValidationException $e) {
            $this->addError('reutilizar', collect($e->errors())->flatten()->first() ?? 'No se pudo reutilizar la actividad.');

            return;
        }

        $periodoSel = collect($this->destinosReutilizacion)->firstWhere('id', (int) $this->reutilizarPeriodoDestinoId);
        $etiquetaDestino = is_array($periodoSel) ? (string) ($periodoSel['etiqueta'] ?? 'el nuevo ciclo') : 'el nuevo ciclo';

        $this->cerrarModalReutilizar();
        session()->flash('mensaje', "Actividad reutilizada en {$etiquetaDestino} sin duplicar el archivo.");
    }

    /**
     * @param  array<string, mixed>|null  $periodo
     */
    private function sugerirGrupoDestino(?array $periodo, ?int $materiaId): string
    {
        $grupos = is_array($periodo['grupos'] ?? null) ? $periodo['grupos'] : [];
        if ($grupos === []) {
            return '';
        }

        if ($materiaId !== null) {
            foreach ($grupos as $g) {
                if ((int) ($g['materia_id'] ?? 0) === (int) $materiaId) {
                    return (string) $g['id'];
                }
            }
        }

        return (string) $grupos[0]['id'];
    }

    private function validarFormulario(): array
    {
        $this->tipoPersonalizado = trim($this->tipoPersonalizado);

        return $this->validate([
            'grupoSeleccionadoId' => [
                'required',
                'integer',
                'exists:grupos,id',
            ],

            'tipo' => [
                'required',
                'string',
                Rule::in([...ActividadesService::TIPOS_PREDETERMINADOS, 'otro']),
            ],

            'tipoPersonalizado' => [
                'nullable',
                'required_if:tipo,otro',
                'string',
                'max:30',
            ],

            'titulo' => [
                'required',
                'string',
                'max:255',
            ],

            'descripcion' => [
                'nullable',
                'string',
            ],

            'fechaLimite' => [
                'required',
                'date',
            ],

            'horaLimite' => [
                'required',
                'date_format:H:i',
            ],

            'archivo' => [
                'nullable',
                'file',
                'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,zip',
                'max:10240',
            ],
        ], [
            'tipoPersonalizado.required_if' => 'Especifica qué tipo de actividad es.',
        ]);
    }

    private function validarFormularioEdicionPublicada(): array
    {
        $this->tipoPersonalizado = trim($this->tipoPersonalizado);

        return $this->validate([
            'grupoSeleccionadoId' => [
                'required',
                'integer',
                'exists:grupos,id',
            ],

            'tipo' => [
                'required',
                'string',
                Rule::in([...ActividadesService::TIPOS_PREDETERMINADOS, 'otro']),
            ],

            'tipoPersonalizado' => [
                'nullable',
                'required_if:tipo,otro',
                'string',
                'max:30',
            ],

            'titulo' => [
                'required',
                'string',
                'max:255',
            ],

            'descripcion' => [
                'nullable',
                'string',
            ],
        ], [
            'tipoPersonalizado.required_if' => 'Especifica qué tipo de actividad es.',
        ]);
    }

    private function obtenerGrupoSeleccionado(): Grupo
    {
        return Grupo::query()
            ->with([
                'materia',
                'docente.user',
            ])
            ->whereKey($this->grupoSeleccionadoId)
            ->whereHas('docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->firstOrFail();
    }

    public function limpiarFormulario(): void
    {
        $this->tipo = '';
        $this->tipoPersonalizado = '';
        $this->titulo = '';
        $this->evaluacionConfiguradaId = null;
        $this->porcentajeTaller = '0';
        $this->descripcion = '';
        $this->fechaLimite = today()->toDateString();
        $this->horaLimite = '23:59';
        $this->archivo = null;
        $this->actividadEditandoId = null;
        $this->mostrarModalEditarActividad = false;
        $this->actividadEditandoArchivo = null;
        $this->actividadEditandoFechaOriginal = '';
        $this->actividadEditandoHoraOriginal = '';
        $this->actividadEditandoEsIndividual = false;
        $this->actividadEditandoEstudiantes = [];
    }

    private function obtenerDocenteParaGrupo(Grupo $grupo): Docente
    {
        $docente = Auth::user()?->docente ?? $grupo->docente;

        if (! $docente instanceof Docente) {
            abort(403, 'El usuario no tiene perfil de docente.');
        }

        return $docente;
    }

    private function autorizarDocenteBorradores(): Docente
    {
        $docente = Auth::user()?->docente;

        if (! $docente instanceof Docente) {
            abort(403, 'El usuario no tiene perfil de docente.');
        }

        return $docente;
    }

    /**
     * @param  array<string, string>  $mapaCampos
     */
    private function mapearValidacionServicio(ValidationException $e, array $mapaCampos): ValidationException
    {
        $mensajes = [];

        foreach ($e->errors() as $campo => $errores) {
            $destino = $mapaCampos[$campo] ?? $campo;
            $mensajes[$destino] = $errores;
        }

        return ValidationException::withMessages($mensajes);
    }

    public static function tablaBorradoresIaDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('ia_borradores_talleres');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_tables:{$connection}:{$schema}:ia_borradores_talleres";

        if (self::$tablaBorradoresDisponibleCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$tablaBorradoresDisponibleCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable('ia_borradores_talleres');

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$tablaBorradoresDisponibleCache[$clave] = true;
        }

        return $existe;
    }

    public function prepararPublicacionBorradorIa(int $borradorId): void
    {
        if (! self::tablaBorradoresIaDisponible()) {
            return;
        }

        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $docente = $this->autorizarDocenteBorradores();
        $this->limpiarImagenesTemporalesBorrador($docente);

        $borrador = IaBorradorTaller::delDocente($docente)
            ->borradores()
            ->with('grupo')
            ->findOrFail($borradorId);

        if (! $this->asegurarPeriodoEditable($borrador->grupo)) {
            return;
        }

        $this->borradorPublicarId = (int) $borrador->id;
        $this->borradorGrupoId = (int) $borrador->grupo_id;
        $this->borradorTipo = (string) $borrador->tipo;
        $this->borradorTipoPersonalizado = (string) ($borrador->tipo_personalizado ?? '');
        $this->borradorEvaluacionId = $borrador->evaluacion_id !== null ? (int) $borrador->evaluacion_id : null;
        $this->borradorTitulo = (string) $borrador->titulo;
        $this->borradorDescripcion = (string) $borrador->descripcion;

        $preparado = app(ActividadesService::class)->prepararContenidoBorradorParaEditor(
            $borrador->contenidoParaDocumento(),
            ActividadesService::columnaImagenesBorradorDisponible() ? $borrador->imagenesAdjuntasLista() : []
        );
        $this->borradorContenidoDocumento = $preparado['contenido_editor'];
        $this->cargarImagenesBorradorPreparadas($preparado['imagenes'], $preparado['siguiente_numero']);
        $this->borradorImagenNueva = null;
        $this->borradorEditorVersion++;

        $this->borradorTienePdf = $borrador->tienePdf();
        $this->borradorFechaLimite = $borrador->fecha_limite?->format('Y-m-d') ?? today()->toDateString();
        $this->borradorHoraLimite = $borrador->hora_limite
            ? substr((string) $borrador->hora_limite, 0, 5)
            : '23:59';
        $this->borradorPorcentaje = $borrador->porcentaje !== null
            ? rtrim(rtrim(number_format((float) $borrador->porcentaje, 2, '.', ''), '0'), '.')
            : '0';
        $this->borradorTipoEventoCalendario = in_array($borrador->tipo, [
            CalendarioEvento::TIPO_TALLER,
            CalendarioEvento::TIPO_PROYECTO,
            CalendarioEvento::TIPO_ACTIVIDAD,
        ], true) ? (string) $borrador->tipo : '';

        $this->borradorEsIndividual = ActividadesService::columnasIndividualesBorradorDisponibles()
            && (bool) $borrador->es_individual;
        $this->borradorEstudianteIds = $this->borradorEsIndividual
            ? array_map('strval', $borrador->estudianteIdsLista())
            : [];
        $this->borradorBusquedaEstudiante = '';

        $this->mostrarModalPublicarBorrador = true;
        $this->resetValidation();
    }

    public function cancelarPublicacionBorradorIa(): void
    {
        $docente = Auth::user()?->docente;

        if ($docente instanceof Docente) {
            $this->limpiarImagenesTemporalesBorrador($docente);
        }

        $this->borradorPublicarId = null;
        $this->mostrarModalPublicarBorrador = false;
        $this->borradorGrupoId = null;
        $this->borradorTipo = '';
        $this->borradorTipoPersonalizado = '';
        $this->borradorEvaluacionId = null;
        $this->borradorTitulo = '';
        $this->borradorDescripcion = '';
        $this->borradorContenidoDocumento = '';
        $this->borradorImagenes = [];
        $this->borradorVisualesIaMapa = [];
        $this->borradorSiguienteNumeroImagen = 1;
        $this->borradorImagenNueva = null;
        $this->borradorEsIndividual = false;
        $this->borradorEstudianteIds = [];
        $this->borradorBusquedaEstudiante = '';
        $this->borradorTienePdf = false;
        $this->borradorFechaLimite = '';
        $this->borradorHoraLimite = '';
        $this->borradorPorcentaje = '0';
        $this->borradorTipoEventoCalendario = '';
        $this->resetErrorBag();
    }

    public function updatedBorradorTipo(): void
    {
        if ($this->borradorTipo !== IaBorradorTaller::TIPO_OTRO) {
            $this->borradorTipoPersonalizado = '';
            $this->resetValidation('borradorTipoPersonalizado');
        }
    }

    public function updatedBorradorEsIndividual(mixed $valor): void
    {
        $this->resetValidation('borradorEstudianteIds');

        if (! $valor) {
            $this->borradorEstudianteIds = [];
        }
    }

    public function seleccionarTodosEstudiantesBorrador(): void
    {
        if (! $this->borradorGrupoId) {
            return;
        }

        $docente = $this->autorizarDocenteBorradores();
        $grupo = Grupo::query()
            ->whereKey($this->borradorGrupoId)
            ->where('docente_id', $docente->id)
            ->first();

        if ($grupo === null) {
            return;
        }

        $this->borradorEsIndividual = true;
        $this->borradorEstudianteIds = $grupo->estudiantes()
            ->pluck('estudiantes.id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();
        $this->resetValidation('borradorEstudianteIds');
    }

    public function limpiarEstudiantesBorrador(): void
    {
        $this->borradorEstudianteIds = [];
        $this->resetValidation('borradorEstudianteIds');
    }

    public function updatedBorradorImagenNueva(): void
    {
        $this->resetValidation(['borradorImagenNueva', 'borradorContenidoDocumento']);

        if ($this->borradorImagenNueva === null) {
            return;
        }

        if (! $this->asegurarPeriodoEditable()) {
            $this->borradorImagenNueva = null;

            return;
        }

        if (! $this->mostrarModalPublicarBorrador || ! $this->borradorPublicarId) {
            $this->borradorImagenNueva = null;

            return;
        }

        if (count($this->borradorImagenes) >= ActividadesService::MAX_IMAGENES_BORRADOR) {
            $this->borradorImagenNueva = null;
            $this->addError(
                'borradorImagenNueva',
                'Puedes agregar como máximo '.ActividadesService::MAX_IMAGENES_BORRADOR.' imágenes por taller.'
            );

            return;
        }

        try {
            $info = app(ActividadesService::class)->guardarImagenTemporalDocente(
                $this->autorizarDocenteBorradores(),
                $this->borradorImagenNueva
            );
        } catch (ValidationException $e) {
            $this->borradorImagenNueva = null;

            foreach (collect($e->errors())->flatten() as $mensaje) {
                $this->addError('borradorImagenNueva', (string) $mensaje);
            }

            return;
        }

        $numero = max(1, $this->borradorSiguienteNumeroImagen);

        while ($this->existeClaveImagenBorrador("img{$numero}")) {
            $numero++;
        }

        $clave = "img{$numero}";
        $this->borradorSiguienteNumeroImagen = $numero + 1;

        $this->borradorImagenes[] = [
            'clave' => $clave,
            'origen' => 'archivo',
            'titulo' => $info['titulo'],
            'nombre' => $info['nombre'],
            'ruta' => $info['ruta'],
            'mime' => $info['mime'],
            'preview_data_uri' => $info['preview_data_uri'],
        ];

        $this->borradorImagenNueva = null;
        $this->dispatch('borrador-taller-editor-imagen-agregada', clave: $clave);
    }

    public function eliminarImagenBorradorIa(string $clave): void
    {
        $this->resetValidation('borradorImagenNueva');

        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $claveNorm = mb_strtolower(trim($clave), 'UTF-8');

        if (preg_match('/^img\d+$/', $claveNorm) !== 1) {
            return;
        }

        $docenteId = (int) $this->autorizarDocenteBorradores()->id;
        $encontrada = false;
        $restantes = [];

        foreach ($this->borradorImagenes as $img) {
            if (($img['clave'] ?? '') === $claveNorm) {
                $encontrada = true;

                if (($img['origen'] ?? '') === 'archivo' && is_string($img['ruta'] ?? null)) {
                    app(ActividadesService::class)->eliminarImagenTemporalDeDocente($img['ruta'], $docenteId);
                }

                continue;
            }

            $restantes[] = $img;
        }

        if (! $encontrada) {
            return;
        }

        $this->borradorImagenes = array_values($restantes);
        unset($this->borradorVisualesIaMapa[$claveNorm]);

        $claveEsc = preg_quote($claveNorm, '/');
        $limpio = (string) preg_replace(
            '/\[\[\s*IMAGEN\s*:\s*'.$claveEsc.'\s*\]\]|\(\s*[x×✕]?\s*'.$claveEsc.'\s*\)|\[\s*'.$claveEsc.'\s*\]/iu',
            '',
            $this->borradorContenidoDocumento
        );
        $limpio = (string) preg_replace("/[ \t]{2,}/", ' ', $limpio);
        $limpio = (string) preg_replace("/\n{3,}/", "\n\n", $limpio);
        $this->borradorContenidoDocumento = trim($limpio);

        $this->dispatch('borrador-taller-editor-quitar-imagen', clave: $claveNorm);
    }

    public function guardarCambiosBorradorIa(): void
    {
        if (! $this->borradorPublicarId || ! self::tablaBorradoresIaDisponible()) {
            return;
        }

        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $docente = $this->autorizarDocenteBorradores();
        $borrador = IaBorradorTaller::delDocente($docente)
            ->borradores()
            ->with('grupo')
            ->findOrFail($this->borradorPublicarId);

        if (! $this->asegurarPeriodoEditable($borrador->grupo)) {
            return;
        }

        $this->borradorTipoPersonalizado = trim($this->borradorTipoPersonalizado);

        $reglas = [
            'borradorTipo' => ['required', 'string', Rule::in(ActividadesService::TIPOS_CATEGORIA)],
            'borradorTitulo' => ['required', 'string', 'max:255'],
            'borradorDescripcion' => ['nullable', 'string', 'max:15000'],
            'borradorContenidoDocumento' => ['required', 'string', 'max:30000'],
            'borradorFechaLimite' => ['nullable', 'date'],
            'borradorHoraLimite' => ['nullable', 'date_format:H:i'],
            'borradorPorcentaje' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];

        if ($this->borradorTipo === IaBorradorTaller::TIPO_OTRO) {
            $reglas['borradorTipoPersonalizado'] = ['required', 'string', 'max:30'];
        }

        $datos = $this->validate($reglas, [
            'borradorTipoPersonalizado.required' => 'Especifica qué tipo de actividad es.',
        ]);

        $servicio = app(ActividadesService::class);
        $compilado = $servicio->compilarContenidoBorradorDesdeEditor(
            $datos['borradorContenidoDocumento'],
            $this->construirImagenesEditorParaCompilar()
        );

        $porcentajeRaw = trim($this->borradorPorcentaje);
        $fechaLimiteRaw = trim((string) ($datos['borradorFechaLimite'] ?? ''));
        $horaLimiteRaw = trim((string) ($datos['borradorHoraLimite'] ?? ''));

        $ajustes = [
            'tipo' => $datos['borradorTipo'],
            'tipo_personalizado' => $datos['borradorTipo'] === IaBorradorTaller::TIPO_OTRO
                ? $datos['borradorTipoPersonalizado']
                : null,
            'titulo' => trim($datos['borradorTitulo']),
            'descripcion' => trim((string) ($datos['borradorDescripcion'] ?? '')),
            'contenido_documento' => $compilado['contenido_documento'],
            'imagenes_adjuntas' => $compilado['imagenes_archivo'],
            'fecha_limite' => $fechaLimiteRaw === '' ? null : $fechaLimiteRaw,
            'hora_limite' => $horaLimiteRaw === '' ? null : $horaLimiteRaw,
            'porcentaje' => $porcentajeRaw === '' ? null : (float) $porcentajeRaw,
            'es_individual' => $this->borradorEsIndividual,
            'estudiante_ids' => $this->borradorEsIndividual ? $this->borradorEstudianteIds : [],
        ];

        try {
            $actualizado = $servicio->actualizarBorradorIa(
                docente: $docente,
                borrador: $borrador,
                datos: $ajustes,
            );
        } catch (ValidationException $e) {
            throw $this->mapearValidacionServicio($e, [
                'tipo' => 'borradorTipo',
                'titulo' => 'borradorTitulo',
                'descripcion' => 'borradorDescripcion',
                'contenido_documento' => 'borradorContenidoDocumento',
                'imagenes_adjuntas' => 'borradorImagenNueva',
                'fecha_limite' => 'borradorFechaLimite',
                'hora_limite' => 'borradorHoraLimite',
                'porcentaje' => 'borradorPorcentaje',
                'tipo_personalizado' => 'borradorTipoPersonalizado',
                'estudiante_ids' => 'borradorEstudianteIds',
                'borrador' => 'borradorPublicar',
            ]);
        }

        $this->borradorTipo = (string) $actualizado->tipo;
        $this->borradorTitulo = (string) $actualizado->titulo;
        $this->borradorDescripcion = (string) $actualizado->descripcion;

        $preparado = $servicio->prepararContenidoBorradorParaEditor(
            $actualizado->contenidoParaDocumento(),
            ActividadesService::columnaImagenesBorradorDisponible() ? $actualizado->imagenesAdjuntasLista() : []
        );
        $this->borradorContenidoDocumento = $preparado['contenido_editor'];
        $this->cargarImagenesBorradorPreparadas($preparado['imagenes'], $preparado['siguiente_numero']);
        $this->borradorEditorVersion++;

        $this->borradorTienePdf = $actualizado->tienePdf();
        $this->borradorTipoPersonalizado = (string) ($actualizado->tipo_personalizado ?? '');
        $this->borradorFechaLimite = $actualizado->fecha_limite?->format('Y-m-d') ?? '';
        $this->borradorHoraLimite = $actualizado->hora_limite
            ? substr((string) $actualizado->hora_limite, 0, 5)
            : '';
        $this->borradorPorcentaje = $actualizado->porcentaje !== null
            ? rtrim(rtrim(number_format((float) $actualizado->porcentaje, 2, '.', ''), '0'), '.')
            : '0';
        $this->borradorEsIndividual = ActividadesService::columnasIndividualesBorradorDisponibles()
            && (bool) $actualizado->es_individual;
        $this->borradorEstudianteIds = $this->borradorEsIndividual
            ? array_map('strval', $actualizado->estudianteIdsLista())
            : [];

        session()->flash(
            'mensaje_borrador',
            'Borrador guardado y documento PDF actualizado (sigue sin publicarse para estudiantes).'
        );
        session()->flash(
            'mensaje',
            'Borrador guardado y documento PDF actualizado correctamente.'
        );
    }

    public function confirmarPublicacionBorradorIa(): void
    {
        if (! $this->borradorPublicarId || ! self::tablaBorradoresIaDisponible()) {
            return;
        }

        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $docente = $this->autorizarDocenteBorradores();
        $borrador = IaBorradorTaller::delDocente($docente)
            ->with('grupo')
            ->findOrFail($this->borradorPublicarId);

        if (! $this->asegurarPeriodoEditable($borrador->grupo)) {
            return;
        }

        $this->borradorTipoPersonalizado = trim($this->borradorTipoPersonalizado);

        $reglas = [
            'borradorTipo' => ['required', 'string', Rule::in(ActividadesService::TIPOS_CATEGORIA)],
            'borradorTitulo' => ['required', 'string', 'max:255'],
            'borradorDescripcion' => ['nullable', 'string', 'max:15000'],
            'borradorContenidoDocumento' => ['nullable', 'string', 'max:30000'],
            'borradorFechaLimite' => ['required', 'date'],
            'borradorHoraLimite' => ['required', 'date_format:H:i'],
            'borradorPorcentaje' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'borradorTipoEventoCalendario' => [
                'nullable',
                'string',
                Rule::in([
                    '',
                    CalendarioEvento::TIPO_TALLER,
                    CalendarioEvento::TIPO_PROYECTO,
                    CalendarioEvento::TIPO_ACTIVIDAD,
                    CalendarioEvento::TIPO_EVENTO,
                    CalendarioEvento::TIPO_IMPORTANTE,
                ]),
            ],
        ];

        if ($this->borradorTipo === IaBorradorTaller::TIPO_OTRO) {
            $reglas['borradorTipoPersonalizado'] = ['required', 'string', 'max:30'];
        }

        $datos = $this->validate($reglas, [
            'borradorTipoPersonalizado.required' => 'Especifica qué tipo de actividad es.',
        ]);

        $servicio = app(ActividadesService::class);
        $descripcionLimpia = trim((string) ($datos['borradorDescripcion'] ?? ''));
        $contenidoEditor = trim((string) ($datos['borradorContenidoDocumento'] ?? ''));

        if ($descripcionLimpia === '' && $contenidoEditor === '') {
            throw ValidationException::withMessages([
                'borradorContenidoDocumento' => 'Debes ingresar el contenido del documento PDF o una descripción breve.',
            ]);
        }

        $compilado = $contenidoEditor !== ''
            ? $servicio->compilarContenidoBorradorDesdeEditor(
                $contenidoEditor,
                $this->construirImagenesEditorParaCompilar()
            )
            : ['contenido_documento' => '', 'imagenes_archivo' => []];

        $porcentaje = $this->borradorPorcentaje === '' ? 0.0 : (float) $this->borradorPorcentaje;

        $ajustes = [
            'tipo' => $datos['borradorTipo'],
            'tipo_personalizado' => $datos['borradorTipo'] === IaBorradorTaller::TIPO_OTRO
                ? $datos['borradorTipoPersonalizado']
                : null,
            'titulo' => trim($datos['borradorTitulo']),
            'descripcion' => $descripcionLimpia,
            'contenido_documento' => $compilado['contenido_documento'],
            'imagenes_adjuntas' => $compilado['imagenes_archivo'],
            'fecha_limite' => $datos['borradorFechaLimite'],
            'hora_limite' => $datos['borradorHoraLimite'],
            'porcentaje' => $porcentaje,
            'es_individual' => $this->borradorEsIndividual,
            'estudiante_ids' => $this->borradorEsIndividual ? $this->borradorEstudianteIds : [],
            'tipo_evento_calendario' => (string) ($datos['borradorTipoEventoCalendario'] ?? ''),
        ];

        try {
            $resultado = $servicio->publicarBorradorEnActividades(
                docente: $docente,
                borrador: $borrador,
                ajustes: $ajustes,
            );
        } catch (ValidationException $e) {
            throw $this->mapearValidacionServicio($e, [
                'tipo' => 'borradorTipo',
                'titulo' => 'borradorTitulo',
                'descripcion' => 'borradorDescripcion',
                'contenido_documento' => 'borradorContenidoDocumento',
                'imagenes_adjuntas' => 'borradorImagenNueva',
                'fecha_limite' => 'borradorFechaLimite',
                'hora_limite' => 'borradorHoraLimite',
                'porcentaje' => 'borradorPorcentaje',
                'tipo_personalizado' => 'borradorTipoPersonalizado',
                'estudiante_ids' => 'borradorEstudianteIds',
                'evaluacion_id' => 'borradorPublicar',
                'borrador' => 'borradorPublicar',
            ]);
        }

        $this->borradorImagenes = [];
        $this->cancelarPublicacionBorradorIa();

        if (! ($resultado['ya_publicado'] ?? false)) {
            $this->dispatch('calendario-notificaciones-actualizadas');
        }

        session()->flash(
            'mensaje',
            ($resultado['ya_publicado'] ?? false)
                ? 'Este borrador ya había sido publicado en Actividades.'
                : 'El borrador fue publicado correctamente en Actividades.'
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $imagenesPreparadas
     */
    private function cargarImagenesBorradorPreparadas(array $imagenesPreparadas, int $siguienteNumero): void
    {
        $listaPublica = [];
        $mapaVisuales = [];

        foreach ($imagenesPreparadas as $item) {
            $clave = (string) ($item['clave'] ?? '');
            $origen = (string) ($item['origen'] ?? '');

            if ($clave === '') {
                continue;
            }

            if ($origen === 'visual_ia' && is_string($item['bloque_visual'] ?? null)) {
                $mapaVisuales[$clave] = $item['bloque_visual'];
            }

            $listaPublica[] = [
                'clave' => $clave,
                'origen' => $origen,
                'titulo' => (string) ($item['titulo'] ?? ''),
                'nombre' => isset($item['nombre']) ? (string) $item['nombre'] : null,
                'ruta' => isset($item['ruta']) ? (string) $item['ruta'] : null,
                'mime' => isset($item['mime']) ? (string) $item['mime'] : null,
                'preview_data_uri' => isset($item['preview_data_uri']) ? (string) $item['preview_data_uri'] : null,
            ];
        }

        $this->borradorImagenes = $listaPublica;
        $this->borradorVisualesIaMapa = $mapaVisuales;
        $this->borradorSiguienteNumeroImagen = max(1, $siguienteNumero);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function construirImagenesEditorParaCompilar(): array
    {
        $resultado = [];

        foreach ($this->borradorImagenes as $item) {
            $clave = (string) ($item['clave'] ?? '');
            $origen = (string) ($item['origen'] ?? '');

            if ($origen === 'visual_ia') {
                $bloque = $this->borradorVisualesIaMapa[$clave] ?? null;

                if (! is_string($bloque) || $bloque === '') {
                    continue;
                }

                $resultado[] = [
                    'clave' => $clave,
                    'origen' => 'visual_ia',
                    'bloque_visual' => $bloque,
                ];
            } elseif ($origen === 'archivo') {
                $resultado[] = [
                    'clave' => $clave,
                    'origen' => 'archivo',
                    'ruta' => (string) ($item['ruta'] ?? ''),
                    'nombre' => (string) ($item['nombre'] ?? ''),
                    'titulo' => (string) ($item['titulo'] ?? ''),
                    'mime' => (string) ($item['mime'] ?? 'image/jpeg'),
                ];
            }
        }

        return $resultado;
    }

    private function existeClaveImagenBorrador(string $clave): bool
    {
        foreach ($this->borradorImagenes as $img) {
            if (($img['clave'] ?? '') === $clave) {
                return true;
            }
        }

        return false;
    }

    private function limpiarImagenesTemporalesBorrador(Docente $docente): void
    {
        $service = app(ActividadesService::class);

        foreach ($this->borradorImagenes as $img) {
            if (($img['origen'] ?? '') === 'archivo' && is_string($img['ruta'] ?? null)) {
                $service->eliminarImagenTemporalDeDocente($img['ruta'], (int) $docente->id);
            }
        }
    }

    public function publicarBorradorIa(int $borradorId): void
    {
        if (! self::tablaBorradoresIaDisponible()) {
            return;
        }

        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $docente = $this->autorizarDocenteBorradores();
        $borrador = IaBorradorTaller::delDocente($docente)
            ->with('grupo')
            ->findOrFail($borradorId);

        if (! $this->asegurarPeriodoEditable($borrador->grupo)) {
            return;
        }

        $resultado = app(ActividadesService::class)->publicarBorradorEnActividades(
            docente: $docente,
            borrador: $borrador,
        );

        if ($this->borradorPublicarId === $borradorId) {
            $this->cancelarPublicacionBorradorIa();
        }

        if (! ($resultado['ya_publicado'] ?? false)) {
            $this->dispatch('calendario-notificaciones-actualizadas');
        }

        session()->flash(
            'mensaje',
            ($resultado['ya_publicado'] ?? false)
                ? 'Este borrador ya había sido publicado en Actividades.'
                : 'El borrador fue publicado correctamente en Actividades.'
        );
    }

    public function descartarBorradorIa(int $borradorId): void
    {
        if (! self::tablaBorradoresIaDisponible()) {
            return;
        }

        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $docente = $this->autorizarDocenteBorradores();
        $borrador = IaBorradorTaller::delDocente($docente)
            ->with('grupo')
            ->findOrFail($borradorId);

        if (! $this->asegurarPeriodoEditable($borrador->grupo)) {
            return;
        }

        app(ActividadesService::class)->descartarBorradorIa($docente, $borrador);

        if ($this->borradorPublicarId === $borradorId) {
            $this->cancelarPublicacionBorradorIa();
        }

        session()->flash('mensaje', 'El borrador del asistente fue descartado.');
    }

    private function esTipoTaller(): bool
    {
        return mb_strtolower(trim($this->tipo), 'UTF-8') === 'taller';
    }

    private function ponderaciones(): PonderacionService
    {
        return app(PonderacionService::class);
    }

    public function verRespuesta(int $respuestaId): ActividadRespuesta
    {
        return ActividadRespuesta::query()
            ->with(['actividad', 'estudiante'])
            ->whereKey($respuestaId)
            ->whereHas('actividad.grupo.docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->firstOrFail();
    }

    public function abrirDetalleRespuesta(int $respuestaId): void
    {
        $respuesta = ActividadRespuesta::query()
            ->with(['actividad.evaluacion', 'estudiante'])
            ->whereKey($respuestaId)
            ->whereHas('actividad.grupo.docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->firstOrFail();

        if ($respuesta->leida_at === null) {
            $respuesta->leida_at = now();
            $respuesta->save();
        }

        $this->respuestaSeleccionadaId = $respuesta->id;
        $this->detalleRespuesta = [
            'asunto' => $respuesta->asunto,
            'respuesta' => $respuesta->respuesta,
            'archivo' => $respuesta->archivo,
            'estudiante' => $respuesta->estudiante->nombre
                ?? $respuesta->estudiante->user->name
                ?? 'Estudiante',
            'actividad' => $respuesta->actividad->titulo,
        ];

        $this->mostrarDetalleRespuesta = true;
    }

    public function cerrarDetalleRespuesta(): void
    {
        $this->respuestaSeleccionadaId = null;
        $this->detalleRespuesta = null;
        $this->mostrarDetalleRespuesta = false;
    }

    public function guardarNota(int $respuestaId): void
    {
        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $nota = $this->notas[$respuestaId] ?? null;
        $comentario = $this->comentarios[$respuestaId] ?? null;
        $respuesta = ActividadRespuesta::query()
            ->with('actividad.grupo')
            ->whereKey($respuestaId)
            ->whereHas('actividad.grupo.docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->firstOrFail();

        if (! $this->asegurarPeriodoEditable($respuesta->actividad?->grupo)) {
            return;
        }

        if (
            mb_strtolower($respuesta->actividad->tipo, 'UTF-8') !== 'taller'
        ) {
            throw ValidationException::withMessages([
                'nota' => 'Solo se pueden calificar talleres desde esta sección.',
            ]);
        }

        if (! $respuesta->actividad || ! $respuesta->actividad->evaluacion) {
            throw ValidationException::withMessages([
                'nota' => 'Esta actividad no tiene una evaluación vinculada.',
            ]);
        }

        $datos = validator(
            [
                'nota' => $nota,
                'comentario' => $comentario,
            ],
            [
                'nota' => ['required', 'numeric', 'min:0', 'max:5'],
                'comentario' => ['nullable', 'string', 'max:2000'],
            ]
        )->validate();

        $estudianteId = $respuesta->estudiante_id;
        $evaluacionId = $respuesta->actividad->evaluacion->id;
        $comentario = trim($datos['comentario'] ?? '');

        DB::transaction(function () use (
            $estudianteId,
            $evaluacionId,
            $datos,
            $comentario
        ) {
            Calificacion::updateOrCreate(
                [
                    'evaluacion_id' => $evaluacionId,
                    'estudiante_id' => $estudianteId,
                ],
                [
                    'nota' => $datos['nota'],
                    'comentario' => $comentario === '' ? null : $comentario,
                ]
            );
        });

        session()->flash('mensaje', 'La calificación se guardó correctamente.');
    }

    public function abrirMensajeIndividual(int $respuestaId): void
    {
        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $respuesta = ActividadRespuesta::query()
            ->with('actividad.grupo')
            ->whereKey($respuestaId)
            ->whereHas('actividad.grupo.docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->firstOrFail();

        if (! $this->asegurarPeriodoEditable($respuesta->actividad?->grupo)) {
            return;
        }

        if (mb_strtolower($respuesta->actividad->tipo, 'UTF-8') !== 'taller') {
            abort(403, 'Los mensajes individuales solo están disponibles para talleres.');
        }

        $this->respuestaMensajeId = $respuesta->id;
        $this->mensajeDocenteIndividual = $respuesta->mensaje_docente ?? '';
        $this->mostrarModalMensajeIndividual = true;
    }

    public function guardarMensajeIndividual(): void
    {
        if (! $this->asegurarPeriodoEditable()) {
            return;
        }

        $datos = $this->validate([
            'mensajeDocenteIndividual' => ['nullable', 'string', 'max:5000'],
        ]);

        if (! $this->respuestaMensajeId) {
            return;
        }

        $respuesta = ActividadRespuesta::query()
            ->with('actividad.grupo')
            ->whereKey($this->respuestaMensajeId)
            ->whereHas('actividad.grupo.docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->firstOrFail();

        if (! $this->asegurarPeriodoEditable($respuesta->actividad?->grupo)) {
            return;
        }

        if (mb_strtolower($respuesta->actividad->tipo, 'UTF-8') !== 'taller') {
            abort(403, 'Los mensajes individuales solo están disponibles para talleres.');
        }

        $respuesta->mensaje_docente = trim($datos['mensajeDocenteIndividual'] ?? '') ?: null;
        $respuesta->save();

        $this->cancelarMensajeIndividual();

        session()->flash('mensaje', 'El mensaje individual se guardó correctamente.');
    }

    public function cancelarMensajeIndividual(): void
    {
        $this->mostrarModalMensajeIndividual = false;
        $this->respuestaMensajeId = null;
        $this->mensajeDocenteIndividual = '';
        $this->resetValidation('mensajeDocenteIndividual');
    }

    #[On('ia-actividades-actualizadas')]
    public function sincronizarDesdeAsistenteIa(): void
    {
        // Livewire vuelve a consultar borradores IA y actividades publicadas del docente.
    }

    public function render()
    {
        $gruposQuery = Grupo::query()
            ->with([
                'materia',
                'docente.user',
                'actividades' => function ($query) {
                    $query
                        ->withCount('respuestas')
                        ->withCount([
                            'respuestas as respuestas_sin_leer_count' => function ($respuestaQuery) {
                                $respuestaQuery->whereNull('leida_at');
                            },
                        ]);
                },
            ])
            ->when(
                Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible(),
                fn ($query) => $query->with('periodo')
            )
            ->whereHas('docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->orderByDesc('anio')
            ->orderBy('semestre');

        if ($this->tienePeriodosConfigurados) {
            $this->aplicarFiltroPeriodoAGruposQuery($gruposQuery);
        }

        $grupos = $gruposQuery->get();

        $actividades = $grupos
            ->flatMap(function ($grupo) {
                return $grupo->actividades->map(function ($actividad) use ($grupo) {
                    $actividad->materia_nombre = $grupo->materia->nombre;
                    $actividad->semestre_grupo = $grupo->semestre;
                    $actividad->anio_grupo = $grupo->anio;
                    $actividad->etiqueta_ciclo_grupo = $grupo->etiquetaCiclo();

                    return $actividad;
                });
            })
            ->sortBy(function ($actividad) {
                return $actividad->fecha_limite->format('Y-m-d')
                    .' '
                    .$actividad->hora_limite;
            })
            ->values();

        /*
        |--------------------------------------------------------------------------
        | Actividades próximas a vencer
        |--------------------------------------------------------------------------
        */

        $ahora = now();
        $limiteProximo = now()->addDays(3);

        $actividadesProximas = $actividades
            ->filter(function ($actividad) use ($ahora, $limiteProximo) {

                $fechaHoraLimite = Carbon::parse(
                    $actividad->fecha_limite->format('Y-m-d')
                    .' '
                    .$actividad->hora_limite
                );

                return $fechaHoraLimite->greaterThan($ahora)
                    && $fechaHoraLimite->lessThanOrEqualTo($limiteProximo);
            })
            ->sortBy(function ($actividad) {
                return $actividad->fecha_limite->format('Y-m-d')
                    .' '
                    .$actividad->hora_limite;
            })
            ->values();

        /*
        |--------------------------------------------------------------------------
        | Filtro de actividades publicadas
        |--------------------------------------------------------------------------
        */

        $actividadesPublicadas = $actividades;

        if ($this->filtroGrupoId !== null) {
            $actividadesPublicadas = $actividades
                ->filter(function ($actividad) {
                    return $actividad->grupo_id === $this->filtroGrupoId;
                })
                ->values();
        }
        $actividadSeleccionada = null;
        $respuestas = collect();

        if ($this->mostrarRespuestas && $this->actividadRespuestasId) {
            $actividadSeleccionada = $actividades
                ->firstWhere('id', $this->actividadRespuestasId);

            if ($actividadSeleccionada) {
                $respuestas = $actividadSeleccionada->respuestas()
                    ->with(['estudiante', 'actividad.evaluacion.calificaciones'])
                    ->latest()
                    ->get();
            }
        }

        $grupoActual = $this->grupoSeleccionadoId
            ? $grupos->firstWhere('id', $this->grupoSeleccionadoId)
            : null;

        $esTipoTaller = $this->esTipoTaller();
        $ponderaciones = $this->ponderaciones();
        $talleresConfigurados = collect();
        $disponibleTaller = 0.0;

        if ($grupoActual && $this->tipo !== '') {
            $evaluacionEditando = $this->actividadEditandoId
                ? Evaluacion::query()->where('actividad_id', $this->actividadEditandoId)->first()
                : null;

            $excluirId = null;

            if ($evaluacionEditando && (int) $evaluacionEditando->grupo_id === (int) $grupoActual->id) {
                $excluirId = $evaluacionEditando->id;
            } elseif ($this->evaluacionConfiguradaId !== null) {
                $excluirId = $this->evaluacionConfiguradaId;
            }

            $disponibleTaller = $ponderaciones->porcentajeDisponiblePara($grupoActual, $excluirId);

            if (! $this->actividadEditandoId) {
                $talleresConfigurados = $ponderaciones->evaluacionesDisponiblesParaActividad(
                    $grupoActual,
                    $this->tipo
                );
            }
        }

        $borradoresIa = collect();
        $docenteActual = $grupos->first()?->docente ?? Auth::user()?->docente;

        if ($docenteActual instanceof Docente && self::tablaBorradoresIaDisponible()) {
            $gruposIdsPeriodo = $grupos->pluck('id')->map(static fn ($id): int => (int) $id)->all();

            if ($this->tienePeriodosConfigurados && $gruposIdsPeriodo === []) {
                $borradoresIa = collect();
            } else {
                $relacionesBorradores = ['grupo.materia', 'guiaEstudio:id,titulo'];
                if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
                    $relacionesBorradores[] = 'grupo.periodo';
                }

                $borradoresIa = IaBorradorTaller::delDocente($docenteActual)
                    ->borradores()
                    ->with($relacionesBorradores)
                    ->when(
                        $this->tienePeriodosConfigurados,
                        fn ($query) => $query->whereIn('grupo_id', $gruposIdsPeriodo)
                    )
                    ->when(
                        $this->filtroGrupoId !== null,
                        fn ($query) => $query->where('grupo_id', $this->filtroGrupoId)
                    )
                    ->latest('id')
                    ->get();
            }
        }

        $disponibleBorrador = 0.0;
        /** @var Collection<int, Estudiante> $estudiantesGrupoBorrador */
        $estudiantesGrupoBorrador = collect();
        $estudiantesGrupoBorradorTotal = 0;

        if ($this->mostrarModalPublicarBorrador && $this->borradorGrupoId !== null) {
            $grupoBorrador = $grupos->firstWhere('id', $this->borradorGrupoId);
            if ($grupoBorrador !== null) {
                $disponibleBorrador = $ponderaciones->porcentajeDisponiblePara(
                    $grupoBorrador,
                    $this->borradorEvaluacionId
                );

                $todosEstudiantesBorrador = $grupoBorrador->estudiantes()
                    ->with('user:id,name,email')
                    ->get()
                    ->sortBy(static fn (Estudiante $e): string => mb_strtolower((string) ($e->user?->name ?? ''), 'UTF-8'))
                    ->values();
                $estudiantesGrupoBorradorTotal = $todosEstudiantesBorrador->count();

                $busqueda = mb_strtolower(trim($this->borradorBusquedaEstudiante), 'UTF-8');
                $estudiantesGrupoBorrador = $busqueda === ''
                    ? $todosEstudiantesBorrador
                    : $todosEstudiantesBorrador->filter(static function (Estudiante $est) use ($busqueda): bool {
                        $nombre = mb_strtolower((string) ($est->user?->name ?? ''), 'UTF-8');
                        $email = mb_strtolower((string) ($est->user?->email ?? ''), 'UTF-8');

                        return str_contains($nombre, $busqueda) || str_contains($email, $busqueda);
                    })->values();
            }
        }

        $reutilizacionService = app(RecursoReutilizacionService::class);
        $reutilizacionesPorActividad = $docenteActual !== null
            ? $reutilizacionService->mapaEtiquetasPorOrigen(
                (int) $docenteActual->id,
                RecursoReutilizacion::TIPO_ACTIVIDAD,
                $actividadesPublicadas->pluck('id')->map(static fn ($id): int => (int) $id)->all()
            )
            : [];
        $tieneDestinosReutilizacion = $docenteActual !== null
            && $this->tienePeriodosConfigurados
            && $reutilizacionService->listarDestinosActivos($docenteActual, $this->periodoFiltroIdInt()) !== [];

        return view(
            'components.docente.⚡grupo-actividades',
            [
                'grupos' => $grupos,
                'actividades' => $actividadesPublicadas,
                'actividadesProximas' => $actividadesProximas,
                'actividadSeleccionada' => $actividadSeleccionada,
                'respuestas' => $respuestas,
                'esTipoTaller' => $esTipoTaller,
                'disponibleTaller' => $disponibleTaller,
                'talleresConfigurados' => $talleresConfigurados,
                'borradoresIa' => $borradoresIa,
                'disponibleBorrador' => $disponibleBorrador,
                'estudiantesGrupoBorrador' => $estudiantesGrupoBorrador,
                'estudiantesGrupoBorradorTotal' => $estudiantesGrupoBorradorTotal,
                'reutilizacionesPorActividad' => $reutilizacionesPorActividad,
                'tieneDestinosReutilizacion' => $tieneDestinosReutilizacion,
            ]
        )->layout('layouts.docente');
    }
}
