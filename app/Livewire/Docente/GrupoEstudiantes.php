<?php

namespace App\Livewire\Docente;

use App\Livewire\Docente\Concerns\ConFiltroPeriodoDocente;
use App\Models\Calificacion;
use App\Models\Docente;
use App\Models\EvaluacionDigital;
use App\Models\Grupo;
use App\Models\IaBorradorTaller;
use App\Models\Materia;
use App\Models\Periodo;
use App\Models\PeriodoAcademico;
use App\Models\Programa;
use App\Services\ContextoPeriodoDocenteService;
use App\Services\GrupoEstudiantesService;
use App\Services\PeriodoService;
use App\Services\ProgramaService;
use App\Services\RecursoReutilizacionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class GrupoEstudiantes extends Component
{
    use ConFiltroPeriodoDocente;

    private const JORNADAS = [
        'Diurna',
        'Nocturna',
        'Sabatina',
    ];

    private const DIAS = [
        'Lunes',
        'Martes',
        'Miércoles',
        'Jueves',
        'Viernes',
        'Sábado',
        'Domingo',
    ];

    public ?Grupo $grupo = null;

    public ?int $grupoSeleccionadoId = null;

    public string $busqueda = '';

    /*
    |--------------------------------------------------------------------------
    | Datos para crear / editar grupo
    |--------------------------------------------------------------------------
    */

    public string $nombreMateria = '';

    public string $periodoId = '';

    public string $programaId = '';

    public string $aula = '';

    public string $fechaCreacion = '';

    public string $horaInicio = '';

    public string $horaFin = '';

    public string $jornada = '';

    public string $diaClase = '';

    /*
    |--------------------------------------------------------------------------
    | Estado de edición
    |--------------------------------------------------------------------------
    */

    public ?int $grupoEditandoId = null;

    /*
    |--------------------------------------------------------------------------
    | Estado de confirmación
    |--------------------------------------------------------------------------
    */

    public bool $mostrarConfirmacionGuardar = false;

    public bool $mostrarConfirmacionEliminar = false;

    public ?int $grupoEliminarId = null;

    public string $nombreGrupoEliminar = '';

    /*
    |--------------------------------------------------------------------------
    | Estado de importación de estructura
    |--------------------------------------------------------------------------
    */

    public bool $mostrarModalImportarEstructura = false;

    public string $importarPeriodoOrigenId = '';

    public bool $importarCopiarEvaluaciones = false;

    public function mount(?int $grupoId = null): void
    {
        $this->fechaCreacion = now()->toDateString();

        if ($grupoId) {
            $this->seleccionarGrupo($grupoId);
            $this->inicializarFiltroPeriodo($this->grupo);
        } else {
            $this->inicializarFiltroPeriodo();
        }

        $this->sincronizarMateriasLimpiasDelPeriodoActual();
        $this->preseleccionarCicloDisponible();
    }

    protected function alCambiarPeriodoFiltro(): void
    {
        $this->grupoEditandoId = null;
        $this->mostrarConfirmacionGuardar = false;
        $this->mostrarConfirmacionEliminar = false;
        $this->grupoEliminarId = null;
        $this->nombreGrupoEliminar = '';
        $this->cerrarModalImportarEstructura();

        $this->limpiarHorarioYAula();
        $this->busqueda = '';

        $filtroPeriodoId = $this->periodoFiltroIdInt();
        if (
            $this->grupo !== null
            && $this->tienePeriodosConfigurados
            && Grupo::columnaPeriodoDisponible()
            && $filtroPeriodoId !== null
            && (int) $this->grupo->periodo_id !== $filtroPeriodoId
        ) {
            $this->grupo = null;
            $this->grupoSeleccionadoId = null;
        }

        $this->sincronizarMateriasLimpiasDelPeriodoActual();
        $this->preseleccionarCicloDisponible();
        $this->resetValidation();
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
        $docente = Auth::user()?->docente;

        if ($periodoId === null || ! $docente) {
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
    }

    /*
    |--------------------------------------------------------------------------
    | Seleccionar grupo
    |--------------------------------------------------------------------------
    */

    public function seleccionarGrupo(int $grupoId): void
    {
        $relaciones = [
            'materia',
            'docente.user',
            'estudiantes.user',
        ];

        if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
            $relaciones[] = 'periodo';
        }

        if (Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible()) {
            $relaciones[] = 'programa:id,nombre';
        }

        $grupo = Grupo::query()
            ->with($relaciones)
            ->whereHas('docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->findOrFail($grupoId);

        $this->grupo = $grupo;

        $this->grupoSeleccionadoId = $grupo->id;

        $this->busqueda = '';
    }

    /*
    |--------------------------------------------------------------------------
    | Iniciar edición
    |--------------------------------------------------------------------------
    */

    public function editar(int $grupoId): void
    {
        $relaciones = ['materia'];
        if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
            $relaciones[] = 'periodo';
        }

        if (Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible()) {
            $relaciones[] = 'programa:id,nombre';
        }

        $grupo = Grupo::query()
            ->with($relaciones)
            ->whereHas('docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->findOrFail($grupoId);

        if (! $this->asegurarPeriodoEditable($grupo, 'periodo')) {
            return;
        }

        $this->grupoEditandoId = $grupo->id;

        $this->nombreMateria = $grupo->materia->nombre;

        $this->periodoId = Grupo::columnaPeriodoDisponible() && $grupo->periodo_id !== null
            ? (string) $grupo->periodo_id
            : '';

        $this->programaId = Grupo::columnaProgramaDisponible() && $grupo->programa_id !== null
            ? (string) $grupo->programa_id
            : '';

        if ($grupo->estaPendienteConfiguracionHorario()) {
            $this->aula = '';
            $this->fechaCreacion = '';
            $this->horaInicio = '';
            $this->horaFin = '';
            $this->jornada = '';
            $this->diaClase = '';
        } else {
            $this->aula = Grupo::columnaAulaDisponible()
                ? (string) ($grupo->aula ?? '')
                : '';

            $this->fechaCreacion = $grupo->fecha_creacion
                ? $grupo->fecha_creacion->format('Y-m-d')
                : now()->toDateString();

            $this->horaInicio = $grupo->hora_inicio
                ? substr($grupo->hora_inicio, 0, 5)
                : '';

            $this->horaFin = $grupo->hora_fin
                ? substr($grupo->hora_fin, 0, 5)
                : '';

            $this->jornada = $grupo->jornada ?? '';

            $this->diaClase = $grupo->dia_clase ?? '';
        }

        $this->resetValidation();
    }

    public function updatedProgramaId(): void
    {
        if (trim($this->programaId) === '' || ! ProgramaService::tablaDisponible()) {
            return;
        }

        $docente = Auth::user()?->docente;
        if (! $docente instanceof Docente) {
            return;
        }

        $programa = Programa::query()
            ->delDocente((int) $docente->id)
            ->independientes()
            ->whereKey((int) $this->programaId)
            ->first(['id', 'periodo_id']);

        if ($programa !== null && $programa->periodo_id !== null) {
            $this->periodoId = (string) $programa->periodo_id;
        }

        $this->resetValidation(['programaId', 'periodoId']);
    }

    /*
    |--------------------------------------------------------------------------
    | Cancelar edición
    |--------------------------------------------------------------------------
    */

    public function cancelarEdicion(): void
    {
        $this->grupoEditandoId = null;

        $this->resetFormulario();

        $this->resetValidation();
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar grupo
    |--------------------------------------------------------------------------
    */

    public function guardarGrupo(): void
    {
        $grupoContexto = null;
        if ($this->grupoEditandoId) {
            $queryGrupo = Grupo::query()
                ->whereHas('docente', function ($query) {
                    $query->where('user_id', Auth::id());
                });

            if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
                $queryGrupo->with('periodo');
            }

            $grupoContexto = $queryGrupo->find($this->grupoEditandoId);
        }

        if (! $this->asegurarPeriodoEditable($grupoContexto, 'periodo')) {
            $this->mostrarConfirmacionGuardar = false;

            return;
        }

        $docenteActual = Auth::user()?->docente;
        if (
            $docenteActual instanceof Docente
            && Grupo::columnaProgramaDisponible()
            && ProgramaService::tablaDisponible()
            && app(GrupoEstudiantesService::class)->cobrosActivoParaDocente((int) $docenteActual->id)
        ) {
            if (trim($this->programaId) === '') {
                $this->mostrarConfirmacionGuardar = false;
                $this->addError(
                    'programaId',
                    'Debes crear y seleccionar primero un programa o curso antes de registrar una asignatura (Cobros y Pagos está activo).'
                );

                return;
            }

            $programaSync = Programa::query()
                ->delDocente((int) $docenteActual->id)
                ->independientes()
                ->whereKey((int) $this->programaId)
                ->first(['id', 'periodo_id']);

            if ($programaSync !== null && $programaSync->periodo_id !== null) {
                $this->periodoId = (string) $programaSync->periodo_id;
            }
        }

        $this->validate([
            'nombreMateria' => [
                'required',
                'string',
                'min:2',
                'max:150',
            ],

            'periodoId' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'programaId' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'aula' => [
                'nullable',
                'string',
                'max:120',
            ],

            'fechaCreacion' => [
                'required',
                'date',
            ],

            'horaInicio' => [
                'required',
                'date_format:H:i',
            ],

            'horaFin' => [
                'required',
                'date_format:H:i',
                'after:horaInicio',
            ],

            'jornada' => [
                'required',
                'string',
                Rule::in(self::JORNADAS),
            ],

            'diaClase' => [
                'required',
                'string',
                Rule::in(self::DIAS),
            ],
        ]);

        $this->validarCruceDeHorario();

        /*
         * La confirmación se controla desde la interfaz.
         * Aquí realmente se realiza el guardado.
         */

        if ($this->grupoEditandoId) {
            $this->actualizarGrupo();

            return;
        }

        $this->crearNuevoGrupo();
    }

    /*
    |--------------------------------------------------------------------------
    | Crear grupo
    |--------------------------------------------------------------------------
    */

    private function crearNuevoGrupo(): void
    {
        if (! $this->asegurarPeriodoEditable(null, 'periodo')) {
            return;
        }

        $docente = Auth::user()->docente;

        if (! $docente) {
            abort(
                403,
                'El usuario autenticado no tiene un registro de docente.'
            );
        }

        $programaIdGuardar = null;
        if (Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible()) {
            $programaIdGuardar = $this->resolverProgramaIdValido($docente);
            if ($programaIdGuardar === false) {
                return;
            }
        }

        $anioGrupo = null;
        $semestreGrupo = null;
        $periodoIdGuardar = null;

        if (PeriodoService::tablaDisponible()) {
            $ciclosDisponibles = $this->ciclosActivosDocente($docente);

            if ($ciclosDisponibles->isNotEmpty()) {
                $periodoSel = $this->periodoId !== ''
                    ? $ciclosDisponibles->firstWhere('id', (int) $this->periodoId)
                    : null;

                if (! $periodoSel instanceof Periodo) {
                    $this->addError(
                        'periodoId',
                        'Selecciona un ciclo académico disponible.'
                    );

                    return;
                }

                $anioGrupo = (int) $periodoSel->anio;
                $semestreGrupo = in_array((int) $periodoSel->numero_ciclo, [1, 2, 3, 4], true)
                    ? (int) $periodoSel->numero_ciclo
                    : 1;
                $periodoIdGuardar = (int) $periodoSel->id;
            }
        }

        if ($anioGrupo === null || $semestreGrupo === null) {
            $periodo = PeriodoAcademico::query()
                ->where('activo', true)
                ->first();

            if (! $periodo) {
                $this->addError(
                    'nombreMateria',
                    'No existe un período académico activo. Contacta al administrador.'
                );

                return;
            }

            $anioGrupo = (int) $periodo->anio;
            $semestreGrupo = (int) $periodo->semestre;
        }

        $nombreMateria = Materia::normalizarNombre(
            $this->nombreMateria
        );

        $materia = Materia::query()
            ->whereRaw(
                'LOWER(nombre) = ?',
                [mb_strtolower($nombreMateria, 'UTF-8')]
            )
            ->first();

        if (! $materia) {
            $materia = Materia::create([
                'nombre' => $nombreMateria,
            ]);
        }

        $atributosGrupo = [
            'materia_id' => $materia->id,
            'docente_id' => $docente->id,
            'semestre' => $semestreGrupo,
            'anio' => $anioGrupo,
            'fecha_creacion' => $this->fechaCreacion,
            'hora_inicio' => $this->horaInicio,
            'hora_fin' => $this->horaFin,
            'jornada' => $this->jornada,
            'dia_clase' => $this->diaClase,
        ];

        if (Grupo::columnaPeriodoDisponible()) {
            $atributosGrupo['periodo_id'] = $periodoIdGuardar;
        }

        if (Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible()) {
            $atributosGrupo['programa_id'] = $programaIdGuardar;
        }

        if (Grupo::columnaAulaDisponible()) {
            $aulaLimpia = trim($this->aula);
            $atributosGrupo['aula'] = $aulaLimpia !== '' ? $aulaLimpia : null;
        }

        $grupo = DB::transaction(function () use ($atributosGrupo): Grupo {
            return Grupo::create($atributosGrupo);
        });

        ContextoPeriodoDocenteService::invalidarCacheNavegacionDocente((int) $docente->id);

        $this->resetFormulario();

        $this->seleccionarGrupo($grupo->id);

        session()->flash(
            'mensaje',
            'Asignatura creada correctamente.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Actualizar grupo
    |--------------------------------------------------------------------------
    */

    private function actualizarGrupo(): void
    {
        $queryGrupo = Grupo::query()
            ->whereHas('docente', function ($query) {
                $query->where('user_id', Auth::id());
            });

        if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
            $queryGrupo->with('periodo');
        }

        $grupo = $queryGrupo->findOrFail($this->grupoEditandoId);

        if (! $this->asegurarPeriodoEditable($grupo, 'periodo')) {
            $this->mostrarConfirmacionGuardar = false;

            return;
        }

        $nombreMateria = Materia::normalizarNombre($this->nombreMateria);

        $materia = Materia::query()
            ->whereRaw(
                'LOWER(nombre) = ?',
                [mb_strtolower($nombreMateria, 'UTF-8')]
            )
            ->first();

        if (! $materia) {
            $materia = Materia::create([
                'nombre' => $nombreMateria,
            ]);
        }

        $atributosUpdate = [
            'materia_id' => $materia->id,
            'fecha_creacion' => $this->fechaCreacion,
            'hora_inicio' => $this->horaInicio,
            'hora_fin' => $this->horaFin,
            'jornada' => $this->jornada,
            'dia_clase' => $this->diaClase,
        ];

        if (Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible()) {
            $docenteGrupo = Auth::user()?->docente;
            if ($docenteGrupo instanceof Docente) {
                $programaIdGuardar = $this->resolverProgramaIdValido($docenteGrupo, $grupo);
                if ($programaIdGuardar === false) {
                    $this->mostrarConfirmacionGuardar = false;

                    return;
                }
                $atributosUpdate['programa_id'] = $programaIdGuardar;
            }
        }

        if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible() && $this->periodoId !== '') {
            $periodoSel = Periodo::query()
                ->delDocente((int) $grupo->docente_id)
                ->whereKey((int) $this->periodoId)
                ->first();

            if (! $periodoSel) {
                $this->mostrarConfirmacionGuardar = false;
                $this->addError('periodoId', 'El ciclo académico seleccionado no existe o no te pertenece.');

                return;
            }

            if ((int) $grupo->periodo_id !== (int) $periodoSel->id && ! (bool) $periodoSel->activo) {
                $this->mostrarConfirmacionGuardar = false;
                $this->addError('periodoId', 'Solo puedes asignar un ciclo académico activo.');

                return;
            }

            $atributosUpdate['periodo_id'] = (int) $periodoSel->id;
            $atributosUpdate['anio'] = (int) $periodoSel->anio;
            $atributosUpdate['semestre'] = in_array((int) $periodoSel->numero_ciclo, [1, 2, 3, 4], true)
                ? (int) $periodoSel->numero_ciclo
                : 1;
        }

        if (Grupo::columnaAulaDisponible()) {
            $aulaLimpia = trim($this->aula);
            $atributosUpdate['aula'] = $aulaLimpia !== '' ? $aulaLimpia : null;
        }

        if (Grupo::columnaEstadoDisponible()) {
            $atributosUpdate['estado'] = Grupo::ESTADO_ACTIVO;
            $atributosUpdate['cerrado_at'] = null;
        }

        $grupo->update($atributosUpdate);

        ContextoPeriodoDocenteService::invalidarCacheNavegacionDocente((int) $grupo->docente_id);

        // Cerrar inmediatamente la ventana de confirmación
        $this->mostrarConfirmacionGuardar = false;

        $this->grupoEditandoId = null;

        $this->resetFormulario();

        $this->seleccionarGrupo($grupo->id);

        session()->flash('mensaje', 'Asignatura actualizada correctamente.');
    }

    /*
    |--------------------------------------------------------------------------
    | Solicitar eliminación
    |--------------------------------------------------------------------------
    */

    public function solicitarEliminacion(int $grupoId): void
    {
        $this->resetValidation('eliminarGrupo');

        $relaciones = ['materia'];
        if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
            $relaciones[] = 'periodo';
        }

        if (Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible()) {
            $relaciones[] = 'programa:id,nombre';
        }

        $grupo = Grupo::query()
            ->with($relaciones)
            ->whereHas('docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->findOrFail($grupoId);

        if (! $this->asegurarPeriodoEditable($grupo, 'periodo')) {
            return;
        }

        $this->grupoEliminarId = $grupo->id;

        $this->nombreGrupoEliminar = $grupo->materia->nombre;

        $this->mostrarConfirmacionEliminar = true;
    }

    /*
    |--------------------------------------------------------------------------
    | Cancelar eliminación
    |--------------------------------------------------------------------------
    */

    public function cancelarEliminacion(): void
    {
        $this->mostrarConfirmacionEliminar = false;

        $this->grupoEliminarId = null;

        $this->nombreGrupoEliminar = '';

        $this->resetValidation('eliminarGrupo');
    }

    /*
    |--------------------------------------------------------------------------
    | Confirmar eliminación
    |--------------------------------------------------------------------------
    */

    public function confirmarEliminacion(): void
    {
        if (! $this->grupoEliminarId) {
            return;
        }

        $relaciones = ['actividades.respuestas'];
        if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
            $relaciones[] = 'periodo';
        }

        if (Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible()) {
            $relaciones[] = 'programa:id,nombre';
        }

        $grupo = Grupo::query()
            ->with($relaciones)
            ->whereHas('docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->findOrFail($this->grupoEliminarId);

        if (! $this->asegurarPeriodoEditable($grupo, 'periodo')) {
            $this->mostrarConfirmacionEliminar = false;

            return;
        }

        if (
            Schema::hasTable('evaluaciones_digitales')
            && EvaluacionDigital::query()
                ->where('grupo_id', $grupo->id)
                ->exists()
        ) {
            $this->addError(
                'eliminarGrupo',
                'No se puede eliminar el grupo porque tiene evaluaciones digitales asociadas. Elimina o archiva primero ese contenido.'
            );

            return;
        }

        /*
         * Se recogen los archivos antes de eliminar los registros.
         * Solo se borran rutas de las carpetas que usa la aplicación.
         */
        $archivos = $grupo->actividades
            ->flatMap(function ($actividad) {
                return $actividad->respuestas
                    ->pluck('archivo')
                    ->prepend($actividad->archivo);
            })
            ->filter(fn ($archivo) => is_string($archivo) && $archivo !== '')
            ->filter(fn ($archivo) => str_starts_with($archivo, 'actividades/')
                || str_starts_with($archivo, 'entregas/'))
            ->unique()
            ->values()
            ->all();

        $archivosBorradoresIa = [];
        if (
            Schema::hasTable('ia_borradores_talleres')
            && Schema::hasColumn('ia_borradores_talleres', 'archivo_pdf')
        ) {
            $archivosBorradoresIa = IaBorradorTaller::query()
                ->where('grupo_id', $grupo->id)
                ->whereNotNull('archivo_pdf')
                ->pluck('archivo_pdf')
                ->filter(fn ($archivo) => is_string($archivo)
                    && str_starts_with($archivo, 'ia_borradores_talleres/')
                    && ! str_contains($archivo, '..')
                    && ! str_contains($archivo, '\\'))
                ->unique()
                ->values()
                ->all();
        }

        DB::transaction(function () use ($grupo): void {

            /*
             * Primero retiramos estudiantes del grupo.
             */
            $grupo->estudiantes()->detach();

            /*
             * Eliminamos asistencias.
             */
            $grupo->asistencias()->delete();

            /*
             * Eliminamos las calificaciones asociadas
             * a las evaluaciones del grupo.
             */
            $evaluacionesIds = $grupo->evaluaciones()
                ->pluck('id');

            if ($evaluacionesIds->isNotEmpty()) {
                Calificacion::query()
                    ->whereIn('evaluacion_id', $evaluacionesIds)
                    ->delete();
            }

            /*
             * Eliminamos evaluaciones.
             */
            $grupo->evaluaciones()->delete();

            /*
             * Finalmente eliminamos el grupo.
             */
            $periodoDelGrupo = (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible() && $grupo->periodo_id !== null)
                ? $grupo->periodo
                : null;

            if ($periodoDelGrupo instanceof Periodo && $periodoDelGrupo->estaActivo() && ! $periodoDelGrupo->materiasInicializadas()) {
                app(PeriodoService::class)->marcarMateriasInicializadas($periodoDelGrupo);
            }

            $grupo->delete();
        });

        ContextoPeriodoDocenteService::invalidarCacheNavegacionDocente((int) $grupo->docente_id);

        if ($archivos) {
            $archivosNoCompartidos = array_values(array_filter(
                $archivos,
                static fn (string $ruta): bool => ! RecursoReutilizacionService::archivoActividadCompartido($ruta)
            ));
            if ($archivosNoCompartidos !== []) {
                Storage::disk('public')->delete($archivosNoCompartidos);
            }
        }

        if ($archivosBorradoresIa !== []) {
            Storage::disk('local')->delete($archivosBorradoresIa);
        }

        if ($this->grupoSeleccionadoId === $grupo->id) {
            $this->grupo = null;
            $this->grupoSeleccionadoId = null;
        }

        if ($this->grupoEditandoId === $grupo->id) {
            $this->cancelarEdicion();
        }

        $this->mostrarConfirmacionEliminar = false;

        $this->grupoEliminarId = null;

        $nombre = $this->nombreGrupoEliminar;

        $this->nombreGrupoEliminar = '';

        session()->flash(
            'mensaje',
            "El grupo {$nombre} fue eliminado correctamente."
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Estudiantes
    |--------------------------------------------------------------------------
    */

    public function agregar(int $estudianteId): void
    {
        if (! $this->grupo) {
            return;
        }

        if (! $this->asegurarPeriodoEditable($this->grupo, 'periodo')) {
            return;
        }

        $this->resetValidation('agregarEstudiante');

        try {
            app(GrupoEstudiantesService::class)
                ->agregarEstudiante(
                    $this->grupo,
                    $estudianteId
                );
        } catch (ValidationException $e) {
            $this->addError(
                'agregarEstudiante',
                collect($e->errors())->flatten()->first() ?? 'No se pudo agregar al estudiante.'
            );

            return;
        }

        $this->grupo->load('estudiantes.user');

        session()->flash(
            'mensaje',
            'Estudiante agregado al grupo correctamente.'
        );
    }

    public function quitar(int $estudianteId): void
    {
        if (! $this->grupo) {
            return;
        }

        if (! $this->asegurarPeriodoEditable($this->grupo, 'periodo')) {
            return;
        }

        app(GrupoEstudiantesService::class)
            ->quitarEstudiante(
                $this->grupo,
                $estudianteId
            );

        $this->grupo->load('estudiantes.user');

        session()->flash(
            'mensaje',
            'Estudiante retirado del grupo correctamente.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Importar estructura de período anterior
    |--------------------------------------------------------------------------
    */

    public function abrirModalImportarEstructura(): void
    {
        if (! $this->asegurarPeriodoEditable(null, 'periodo')) {
            return;
        }

        $docente = Auth::user()?->docente;
        if (! $docente || ! $this->tienePeriodosConfigurados || ! PeriodoService::tablaDisponible()) {
            return;
        }

        $this->resetValidation(['importarPeriodoOrigenId', 'importar']);
        $this->importarCopiarEvaluaciones = false;

        $destinoId = $this->periodoFiltroIdInt();
        $primerOrigen = Periodo::query()
            ->delDocente((int) $docente->id)
            ->when($destinoId !== null, fn ($query) => $query->where('id', '!=', $destinoId))
            ->orderByDesc('anio')
            ->orderByDesc('clases_inicio')
            ->orderByDesc('id')
            ->first();

        $this->importarPeriodoOrigenId = $primerOrigen !== null ? (string) $primerOrigen->id : '';
        $this->mostrarModalImportarEstructura = true;
    }

    public function cerrarModalImportarEstructura(): void
    {
        $this->mostrarModalImportarEstructura = false;
        $this->importarPeriodoOrigenId = '';
        $this->importarCopiarEvaluaciones = false;
        $this->resetValidation(['importarPeriodoOrigenId', 'importar']);
    }

    public function confirmarImportarEstructura(PeriodoService $service): void
    {
        if (! $this->asegurarPeriodoEditable(null, 'periodo')) {
            $this->cerrarModalImportarEstructura();

            return;
        }

        $docente = Auth::user()?->docente;

        if (! $docente) {
            abort(
                403,
                'El usuario autenticado no tiene un registro de docente.'
            );
        }

        $this->resetValidation(['importarPeriodoOrigenId', 'importar']);

        $this->validate([
            'importarPeriodoOrigenId' => ['required', 'integer', 'min:1'],
        ], [
            'importarPeriodoOrigenId.required' => 'Selecciona un período de origen.',
            'importarPeriodoOrigenId.integer' => 'Selecciona un período de origen válido.',
        ]);

        $destinoId = $this->periodoFiltroIdInt();

        if ($destinoId === null) {
            $this->addError('importar', 'No hay un período destino activo seleccionado.');

            return;
        }

        try {
            $resultado = $service->importarEstructuraDesdePeriodoAnterior(
                $docente,
                (int) $this->importarPeriodoOrigenId,
                $destinoId,
                $this->importarCopiarEvaluaciones
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $this->addError('importar', $mensajes[0] ?? 'No se pudo importar la estructura.');
            }

            return;
        }

        $this->cerrarModalImportarEstructura();

        session()->flash(
            'mensaje',
            sprintf(
                'Estructura importada: %d %s, %d %s, %d %s.',
                $resultado['grupos_creados'],
                $resultado['grupos_creados'] === 1 ? 'grupo creado' : 'grupos creados',
                $resultado['grupos_omitidos'],
                $resultado['grupos_omitidos'] === 1 ? 'grupo omitido' : 'grupos omitidos',
                $resultado['evaluaciones_creadas'],
                $resultado['evaluaciones_creadas'] === 1 ? 'evaluación creada' : 'evaluaciones creadas'
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Formulario
    |--------------------------------------------------------------------------
    */

    private function limpiarHorarioYAula(): void
    {
        $this->aula = '';

        $this->horaInicio = '';

        $this->horaFin = '';

        $this->jornada = '';

        $this->diaClase = '';
    }

    private function resetFormulario(): void
    {
        $this->nombreMateria = '';

        $this->programaId = '';

        $this->fechaCreacion = now()->toDateString();

        $this->limpiarHorarioYAula();

        $this->preseleccionarCicloDisponible();
    }

    private function resolverProgramaIdValido(Docente $docente, ?Grupo $grupoActual = null): int|null|false
    {
        $cobrosActivo = app(GrupoEstudiantesService::class)->cobrosActivoParaDocente((int) $docente->id);

        if (trim($this->programaId) === '') {
            if ($cobrosActivo) {
                $this->addError('programaId', 'Debes crear y seleccionar primero un programa o curso antes de registrar una asignatura (Cobros y Pagos está activo).');

                return false;
            }

            return null;
        }

        $id = (int) $this->programaId;
        $programa = Programa::query()
            ->delDocente((int) $docente->id)
            ->independientes()
            ->whereKey($id)
            ->first();

        if (! $programa) {
            $this->addError('programaId', 'El programa seleccionado no existe o no te pertenece.');

            return false;
        }

        $esMismoActual = $grupoActual !== null && (int) ($grupoActual->programa_id ?? 0) === $id;
        if (! $esMismoActual && ! $programa->estaActivo()) {
            $this->addError('programaId', 'Solo puedes vincular la asignatura a un programa activo.');

            return false;
        }

        if ($programa->periodo_id !== null) {
            $this->periodoId = (string) $programa->periodo_id;
        }

        return $id;
    }

    private function preseleccionarCicloDisponible(): void
    {
        $docente = Auth::user()?->docente;

        if (! $docente || ! PeriodoService::tablaDisponible()) {
            $this->periodoId = '';

            return;
        }

        if ($this->tienePeriodosConfigurados && $this->periodoSoloLectura) {
            $this->periodoId = '';

            return;
        }

        $activos = $this->ciclosActivosDocente($docente);
        $filtroId = $this->periodoFiltroIdInt();

        if ($filtroId !== null) {
            $delFiltro = $activos->firstWhere('id', $filtroId);
            if ($delFiltro !== null) {
                $this->periodoId = (string) $delFiltro->id;

                return;
            }
        }

        $primero = $activos->first();
        $this->periodoId = $primero !== null ? (string) $primero->id : '';
    }

    /**
     * @return Collection<int, Periodo>
     */
    private function ciclosActivosDocente(Docente $docente): Collection
    {
        return app(ContextoPeriodoDocenteService::class)
            ->periodosDeDocente($docente)
            ->filter(static fn (Periodo $p): bool => (bool) $p->activo)
            ->values();
    }

    /*
    |--------------------------------------------------------------------------
    | Validación de cruces de horario
    |--------------------------------------------------------------------------
    */

    private function validarCruceDeHorario(): void
    {
        $docente = Auth::user()->docente;

        if (! $docente) {
            abort(
                403,
                'El usuario autenticado no tiene un registro de docente.'
            );
        }

        $nuevoInicio = Carbon::createFromFormat('H:i', $this->horaInicio);
        $nuevoFin = Carbon::createFromFormat('H:i', $this->horaFin);

        $periodoObjetivoId = is_numeric($this->periodoId) && (int) $this->periodoId > 0
            ? (int) $this->periodoId
            : $this->periodoFiltroIdInt();

        $gruposDelDia = Grupo::query()
            ->with('materia')
            ->where('docente_id', $docente->id)
            ->where('dia_clase', $this->diaClase)
            ->when(Grupo::columnaEstadoDisponible(), function ($query) {
                $query->where(function ($sub) {
                    $sub->whereNull('estado')
                        ->orWhere('estado', '!=', Grupo::ESTADO_CERRADO);
                });
            })
            ->when(Grupo::columnaPeriodoDisponible() && $periodoObjetivoId !== null, function ($query) use ($periodoObjetivoId) {
                $query->where('periodo_id', $periodoObjetivoId);
            })
            ->when($this->grupoEditandoId, function ($query) {
                $query->where('id', '!=', $this->grupoEditandoId);
            })
            ->get();

        foreach ($gruposDelDia as $grupo) {
            if (! $grupo->hora_inicio || ! $grupo->hora_fin) {
                continue;
            }

            $inicio = Carbon::parse($grupo->hora_inicio);
            $fin = Carbon::parse($grupo->hora_fin);

            if ($inicio->lt($nuevoFin) && $fin->gt($nuevoInicio)) {
                $horario = $inicio->format('H:i').'–'.$fin->format('H:i');

                throw ValidationException::withMessages([
                    'horaInicio' => 'El horario se cruza con '."{$grupo->materia->nombre} ({$grupo->dia_clase}, {$horario}).",
                ]);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Render
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        $docente = Auth::user()?->docente;
        $soportaPeriodo = Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible();
        $soportaPrograma = Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible();

        $relacionesGrupo = ['materia', 'estudiantes'];
        if ($soportaPeriodo) {
            $relacionesGrupo[] = 'periodo';
        }
        if ($soportaPrograma) {
            $relacionesGrupo[] = 'programa:id,nombre';
        }

        $gruposQuery = Grupo::query()
            ->with($relacionesGrupo)
            ->whereHas('docente', function ($query) {
                $query->where('user_id', Auth::id());
            });

        if ($this->tienePeriodosConfigurados) {
            $this->aplicarFiltroPeriodoAGruposQuery($gruposQuery);
        }

        $grupos = $gruposQuery
            ->orderByDesc('anio')
            ->orderBy('semestre')
            ->get();

        $periodosOrigenImportacion = collect();
        if (
            $this->tienePeriodosConfigurados
            && ! $this->periodoSoloLectura
            && $docente !== null
            && PeriodoService::tablaDisponible()
        ) {
            $destinoId = $this->periodoFiltroIdInt();
            $periodosOrigenImportacion = Periodo::query()
                ->delDocente((int) $docente->id)
                ->when($destinoId !== null, fn ($query) => $query->where('id', '!=', $destinoId))
                ->orderByDesc('anio')
                ->orderByDesc('clases_inicio')
                ->orderByDesc('id')
                ->get();
        }

        if ($this->grupo && $soportaPeriodo && ! $this->grupo->relationLoaded('periodo')) {
            $this->grupo->load('periodo');
        }

        $grupoEstudiantesService = app(GrupoEstudiantesService::class);
        $estudiantes = collect();

        $estudiantesGrupoIds = $this->grupo
            ? $this->grupo->estudiantes->pluck('id')->all()
            : [];

        if (
            $this->grupo &&
            trim($this->busqueda) !== ''
        ) {
            $estudiantes = $grupoEstudiantesService
                ->buscarEstudiantes($this->busqueda);
        }

        $cobrosActivo = $docente !== null
            ? $grupoEstudiantesService->cobrosActivoParaDocente((int) $docente->id)
            : false;

        $periodoGrupoSeleccionadoId = (Grupo::columnaPeriodoDisponible() && $this->grupo !== null && $this->grupo->periodo_id !== null)
            ? (int) $this->grupo->periodo_id
            : $this->periodoFiltroIdInt();

        $estudiantesMatriculadosMap = ($cobrosActivo && $docente !== null && $estudiantes->isNotEmpty())
            ? $grupoEstudiantesService->mapaEstudiantesMatriculados(
                (int) $docente->id,
                $estudiantes->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
                $periodoGrupoSeleccionadoId
            )
            : [];

        $ciclosDisponibles = ($docente !== null && PeriodoService::tablaDisponible())
            ? $this->ciclosActivosDocente($docente)
            : collect();

        if ($this->grupoEditandoId !== null && $this->periodoId !== '' && $docente !== null && PeriodoService::tablaDisponible()) {
            $yaIncluido = $ciclosDisponibles->contains('id', (int) $this->periodoId);
            if (! $yaIncluido) {
                $periodoActualEditando = Periodo::query()
                    ->delDocente((int) $docente->id)
                    ->whereKey((int) $this->periodoId)
                    ->first();

                if ($periodoActualEditando !== null) {
                    $ciclosDisponibles = $ciclosDisponibles->prepend($periodoActualEditando)->values();
                }
            }
        }

        $programasDisponibles = ($docente !== null && $soportaPrograma && $cobrosActivo)
            ? app(ProgramaService::class)->listarProgramasActivosParaSelector($docente, null)
            : [];

        if ($this->grupoEditandoId !== null && $this->programaId !== '' && $docente !== null && $soportaPrograma && $cobrosActivo) {
            $yaIncluidoProg = collect($programasDisponibles)->contains('id', (int) $this->programaId);
            if (! $yaIncluidoProg) {
                $progActual = Programa::query()
                    ->delDocente((int) $docente->id)
                    ->independientes()
                    ->with('periodo')
                    ->whereKey((int) $this->programaId)
                    ->first();

                if ($progActual !== null) {
                    array_unshift($programasDisponibles, [
                        'id' => (int) $progActual->id,
                        'nombre' => (string) $progActual->nombre,
                        'periodo_id' => $progActual->periodo_id !== null ? (int) $progActual->periodo_id : null,
                        'periodo_etiqueta' => $progActual->periodo ? $progActual->periodo->etiquetaCicloAcademico() : '',
                        'periodo_tipo_ciclo' => $progActual->periodo ? (string) $progActual->periodo->tipo_ciclo : null,
                        'usa_duracion_programa' => $progActual->usaDuracionCiclos(),
                        'unidad_duracion_singular' => $progActual->periodo?->unidadDuracionSingular(),
                        'unidad_duracion_plural' => $progActual->periodo?->unidadDuracionPlural(),
                        'duracion_ciclos' => ProgramaService::columnaDuracionCiclosDisponible() && $progActual->duracion_ciclos !== null ? (int) $progActual->duracion_ciclos : null,
                        'duracion_etiqueta' => $progActual->etiquetaDuracion(),
                        'valor_cop' => (int) $progActual->valor_cop,
                        'cupos_maximos' => (int) $progActual->cupos_maximos,
                        'modalidad_etiqueta' => $progActual->etiquetaModalidad(),
                        'modalidad_badge' => $progActual->badgeModalidad(),
                        'descripcion' => (string) ($progActual->descripcion ?? ''),
                    ]);
                }
            }
        }

        $programaSeleccionadoInfo = null;
        if ($this->programaId !== '') {
            foreach ($programasDisponibles as $progOpt) {
                if ((string) ($progOpt['id'] ?? '') === $this->programaId) {
                    $programaSeleccionadoInfo = $progOpt;
                    break;
                }
            }
        }

        $periodoActivo = $ciclosDisponibles->isEmpty()
            ? PeriodoAcademico::query()->where('activo', true)->first()
            : null;

        return view(
            'components.docente.⚡grupo-estudiantes',
            [
                'grupos' => $grupos,
                'estudiantes' => $estudiantes,
                'estudiantesGrupoIds' => $estudiantesGrupoIds,
                'periodoActivo' => $periodoActivo,
                'ciclosDisponibles' => $ciclosDisponibles,
                'programasDisponibles' => $programasDisponibles,
                'programaSeleccionadoInfo' => $programaSeleccionadoInfo,
                'periodosOrigenImportacion' => $periodosOrigenImportacion,
                'cobrosActivo' => $cobrosActivo,
                'estudiantesMatriculadosMap' => $estudiantesMatriculadosMap,
                'jornadas' => self::JORNADAS,
                'dias' => self::DIAS,
            ]
        )->layout('layouts.docente');
    }
}
