<?php

namespace App\Livewire\Docente;

use App\Models\Actividad;
use App\Models\ActividadRespuesta;
use App\Models\CalendarioEvento;
use App\Models\Calificacion;
use App\Models\Docente;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\IaBorradorTaller;
use App\Services\ActividadesService;
use App\Services\PonderacionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class GrupoActividades extends Component
{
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

    #[Locked]
    public string $borradorTipo = '';

    public string $borradorTipoPersonalizado = '';

    #[Locked]
    public ?int $borradorEvaluacionId = null;

    public string $borradorTitulo = '';

    public string $borradorDescripcion = '';

    public string $borradorContenidoDocumento = '';

    #[Locked]
    public bool $borradorTienePdf = false;

    public string $borradorFechaLimite = '';

    public string $borradorHoraLimite = '';

    public string $borradorPorcentaje = '0';

    public string $borradorTipoEventoCalendario = '';

    public function mount(?int $grupoId = null): void
    {
        $this->fechaLimite = today()->toDateString();
        $this->horaLimite = '23:59';

        if ($grupoId) {
            $this->grupoSeleccionadoId = $grupoId;

            session(['docente_ultimo_grupo' => $grupoId]);
        }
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
        $datos = $this->validarFormulario();

        $grupo = $this->obtenerGrupoSeleccionado();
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
        $actividad = Actividad::query()
            ->with('evaluacion')
            ->whereKey($actividadId)
            ->whereHas('grupo', function ($query) {
                $query->whereHas('docente', function ($q) {
                    $q->where('user_id', Auth::id());
                });
            })
            ->firstOrFail();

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
        $this->horaLimite = substr($actividad->hora_limite, 0, 5);

        $this->archivo = null;
    }

    public function actualizarActividad(): void
    {
        if (! $this->actividadEditandoId) {
            return;
        }

        $datos = $this->validarFormulario();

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
        $docente = $this->obtenerDocenteParaGrupo($grupo);
        $porcentaje = $this->porcentajeTaller === '' ? 0.0 : (float) $this->porcentajeTaller;

        try {
            app(ActividadesService::class)->actualizarActividad(
                docente: $docente,
                actividad: $actividad,
                grupoDestino: $grupo,
                datos: [
                    'tipo' => $this->tipo,
                    'tipo_personalizado' => $this->tipoPersonalizado,
                    'titulo' => $datos['titulo'],
                    'descripcion' => $datos['descripcion'] ?? null,
                    'fecha_limite' => $datos['fechaLimite'],
                    'hora_limite' => $datos['horaLimite'],
                    'porcentaje' => $porcentaje,
                ],
                archivo: $this->archivo,
            );
        } catch (ValidationException $e) {
            throw $this->mapearValidacionServicio($e, [
                'tipo_personalizado' => 'tipoPersonalizado',
                'fecha_limite' => 'fechaLimite',
                'hora_limite' => 'horaLimite',
            ]);
        }

        $this->actividadEditandoId = null;
        $this->limpiarFormulario();

        session()->flash(
            'mensaje',
            'La actividad fue actualizada correctamente.'
        );
    }

    public function abrirModalMensaje(int $actividadId): void
    {
        $actividad = Actividad::query()
            ->whereKey($actividadId)
            ->whereHas('grupo.docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->firstOrFail();

        if (mb_strtolower($actividad->tipo, 'UTF-8') !== 'taller') {
            abort(403, 'Esta opción solo está disponible para talleres.');
        }

        $this->actividadMensajeId = $actividad->id;
        $this->mensajeDocente = $actividad->mensaje_docente ?? '';
        $this->mostrarModalMensaje = true;
    }

    public function guardarMensajeDocente(): void
    {
        $datos = $this->validate([
            'mensajeDocente' => ['nullable', 'string', 'max:5000'],
        ]);

        $actividad = Actividad::query()
            ->whereKey($this->actividadMensajeId)
            ->whereHas('grupo.docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->firstOrFail();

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
        $actividad = Actividad::query()
            ->whereKey($actividadId)
            ->whereHas('grupo', function ($query) {
                $query->whereHas('docente', function ($q) {
                    $q->where('user_id', Auth::id());
                });
            })
            ->firstOrFail();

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

        $actividad = Actividad::query()
            ->whereKey($this->actividadEliminarId)
            ->whereHas('grupo', function ($query) {
                $query->whereHas('docente', function ($q) {
                    $q->where('user_id', Auth::id());
                });
            })
            ->firstOrFail();

        $archivo = $actividad->archivo;
        $actividadId = $actividad->id;

        DB::transaction(function () use ($actividad) {
            $actividad->delete();
        });

        if ($archivo) {
            Storage::disk('public')->delete($archivo);
        }

        $this->actividadEliminarId = null;
        $this->mostrarConfirmacionEliminar = false;

        if ($this->actividadEditandoId === $actividadId) {
            $this->limpiarFormulario();
        }

        session()->flash(
            'mensaje',
            'La actividad fue eliminada correctamente.'
        );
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

        $docente = $this->autorizarDocenteBorradores();
        $borrador = IaBorradorTaller::delDocente($docente)
            ->borradores()
            ->findOrFail($borradorId);

        $this->borradorPublicarId = (int) $borrador->id;
        $this->borradorGrupoId = (int) $borrador->grupo_id;
        $this->borradorTipo = (string) $borrador->tipo;
        $this->borradorTipoPersonalizado = (string) ($borrador->tipo_personalizado ?? '');
        $this->borradorEvaluacionId = $borrador->evaluacion_id !== null ? (int) $borrador->evaluacion_id : null;
        $this->borradorTitulo = (string) $borrador->titulo;
        $this->borradorDescripcion = (string) $borrador->descripcion;
        $this->borradorContenidoDocumento = $borrador->contenidoParaDocumento();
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

        $this->mostrarModalPublicarBorrador = true;
        $this->resetValidation();
    }

    public function cancelarPublicacionBorradorIa(): void
    {
        $this->borradorPublicarId = null;
        $this->mostrarModalPublicarBorrador = false;
        $this->borradorGrupoId = null;
        $this->borradorTipo = '';
        $this->borradorTipoPersonalizado = '';
        $this->borradorEvaluacionId = null;
        $this->borradorTitulo = '';
        $this->borradorDescripcion = '';
        $this->borradorContenidoDocumento = '';
        $this->borradorTienePdf = false;
        $this->borradorFechaLimite = '';
        $this->borradorHoraLimite = '';
        $this->borradorPorcentaje = '0';
        $this->borradorTipoEventoCalendario = '';
        $this->resetErrorBag();
    }

    public function guardarCambiosBorradorIa(): void
    {
        if (! $this->borradorPublicarId || ! self::tablaBorradoresIaDisponible()) {
            return;
        }

        $docente = $this->autorizarDocenteBorradores();
        $borrador = IaBorradorTaller::delDocente($docente)
            ->borradores()
            ->findOrFail($this->borradorPublicarId);

        $this->borradorTipoPersonalizado = trim($this->borradorTipoPersonalizado);

        $reglas = [
            'borradorTitulo' => ['required', 'string', 'max:255'],
            'borradorDescripcion' => ['nullable', 'string', 'max:15000'],
            'borradorContenidoDocumento' => ['required', 'string', 'max:30000'],
            'borradorFechaLimite' => ['nullable', 'date'],
            'borradorHoraLimite' => ['nullable', 'date_format:H:i'],
            'borradorPorcentaje' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];

        if ($borrador->tipo === IaBorradorTaller::TIPO_OTRO) {
            $reglas['borradorTipoPersonalizado'] = ['required', 'string', 'max:30'];
        }

        $datos = $this->validate($reglas);
        $porcentajeRaw = trim($this->borradorPorcentaje);
        $fechaLimiteRaw = trim((string) ($datos['borradorFechaLimite'] ?? ''));
        $horaLimiteRaw = trim((string) ($datos['borradorHoraLimite'] ?? ''));

        $ajustes = [
            'titulo' => trim($datos['borradorTitulo']),
            'descripcion' => trim((string) ($datos['borradorDescripcion'] ?? '')),
            'contenido_documento' => trim($datos['borradorContenidoDocumento']),
            'fecha_limite' => $fechaLimiteRaw === '' ? null : $fechaLimiteRaw,
            'hora_limite' => $horaLimiteRaw === '' ? null : $horaLimiteRaw,
            'porcentaje' => $porcentajeRaw === '' ? null : (float) $porcentajeRaw,
        ];

        if ($borrador->tipo === IaBorradorTaller::TIPO_OTRO) {
            $ajustes['tipo_personalizado'] = $datos['borradorTipoPersonalizado'];
        }

        try {
            $actualizado = app(ActividadesService::class)->actualizarBorradorIa(
                docente: $docente,
                borrador: $borrador,
                datos: $ajustes,
            );
        } catch (ValidationException $e) {
            throw $this->mapearValidacionServicio($e, [
                'titulo' => 'borradorTitulo',
                'descripcion' => 'borradorDescripcion',
                'contenido_documento' => 'borradorContenidoDocumento',
                'fecha_limite' => 'borradorFechaLimite',
                'hora_limite' => 'borradorHoraLimite',
                'porcentaje' => 'borradorPorcentaje',
                'tipo_personalizado' => 'borradorTipoPersonalizado',
                'borrador' => 'borradorPublicar',
            ]);
        }

        $this->borradorTitulo = (string) $actualizado->titulo;
        $this->borradorDescripcion = (string) $actualizado->descripcion;
        $this->borradorContenidoDocumento = $actualizado->contenidoParaDocumento();
        $this->borradorTienePdf = $actualizado->tienePdf();
        $this->borradorTipoPersonalizado = (string) ($actualizado->tipo_personalizado ?? '');
        $this->borradorFechaLimite = $actualizado->fecha_limite?->format('Y-m-d') ?? '';
        $this->borradorHoraLimite = $actualizado->hora_limite
            ? substr((string) $actualizado->hora_limite, 0, 5)
            : '';
        $this->borradorPorcentaje = $actualizado->porcentaje !== null
            ? rtrim(rtrim(number_format((float) $actualizado->porcentaje, 2, '.', ''), '0'), '.')
            : '0';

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

        $docente = $this->autorizarDocenteBorradores();
        $borrador = IaBorradorTaller::delDocente($docente)->findOrFail($this->borradorPublicarId);

        $this->borradorTipoPersonalizado = trim($this->borradorTipoPersonalizado);

        $reglas = [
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

        if ($borrador->tipo === IaBorradorTaller::TIPO_OTRO) {
            $reglas['borradorTipoPersonalizado'] = ['required', 'string', 'max:30'];
        }

        $datos = $this->validate($reglas);

        $descripcionLimpia = trim((string) ($datos['borradorDescripcion'] ?? ''));
        $contenidoLimpio = trim((string) ($datos['borradorContenidoDocumento'] ?? ''));

        if ($descripcionLimpia === '' && $contenidoLimpio === '') {
            throw ValidationException::withMessages([
                'borradorContenidoDocumento' => 'Debes ingresar el contenido del documento PDF o una descripción breve.',
            ]);
        }

        $porcentaje = $this->borradorPorcentaje === '' ? 0.0 : (float) $this->borradorPorcentaje;

        $ajustes = [
            'titulo' => trim($datos['borradorTitulo']),
            'descripcion' => $descripcionLimpia,
            'contenido_documento' => $contenidoLimpio,
            'fecha_limite' => $datos['borradorFechaLimite'],
            'hora_limite' => $datos['borradorHoraLimite'],
            'porcentaje' => $porcentaje,
            'tipo_evento_calendario' => (string) ($datos['borradorTipoEventoCalendario'] ?? ''),
        ];

        if ($borrador->tipo === IaBorradorTaller::TIPO_OTRO) {
            $ajustes['tipo_personalizado'] = $datos['borradorTipoPersonalizado'];
        }

        try {
            $resultado = app(ActividadesService::class)->publicarBorradorEnActividades(
                docente: $docente,
                borrador: $borrador,
                ajustes: $ajustes,
            );
        } catch (ValidationException $e) {
            throw $this->mapearValidacionServicio($e, [
                'titulo' => 'borradorTitulo',
                'descripcion' => 'borradorDescripcion',
                'contenido_documento' => 'borradorContenidoDocumento',
                'fecha_limite' => 'borradorFechaLimite',
                'hora_limite' => 'borradorHoraLimite',
                'porcentaje' => 'borradorPorcentaje',
                'tipo_personalizado' => 'borradorTipoPersonalizado',
                'evaluacion_id' => 'borradorPublicar',
                'borrador' => 'borradorPublicar',
            ]);
        }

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

    public function publicarBorradorIa(int $borradorId): void
    {
        if (! self::tablaBorradoresIaDisponible()) {
            return;
        }

        $docente = $this->autorizarDocenteBorradores();
        $borrador = IaBorradorTaller::delDocente($docente)->findOrFail($borradorId);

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

        $docente = $this->autorizarDocenteBorradores();
        $borrador = IaBorradorTaller::delDocente($docente)->findOrFail($borradorId);

        app(ActividadesService::class)->descartarBorradorIa($docente, $borrador);

        if ($this->borradorPublicarId === $borradorId) {
            $this->cancelarPublicacionBorradorIa();
        }

        if (! ($resultado['ya_publicado'] ?? false)) {
            $this->dispatch('calendario-notificaciones-actualizadas');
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
        $nota = $this->notas[$respuestaId] ?? null;
        $comentario = $this->comentarios[$respuestaId] ?? null;
        $respuesta = ActividadRespuesta::query()
            ->with('actividad')
            ->whereKey($respuestaId)
            ->whereHas('actividad.grupo.docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->firstOrFail();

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
        $respuesta = ActividadRespuesta::query()
            ->with('actividad')
            ->whereKey($respuestaId)
            ->whereHas('actividad.grupo.docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->firstOrFail();

        if (mb_strtolower($respuesta->actividad->tipo, 'UTF-8') !== 'taller') {
            abort(403, 'Los mensajes individuales solo están disponibles para talleres.');
        }

        $this->respuestaMensajeId = $respuesta->id;
        $this->mensajeDocenteIndividual = $respuesta->mensaje_docente ?? '';
        $this->mostrarModalMensajeIndividual = true;
    }

    public function guardarMensajeIndividual(): void
    {
        $datos = $this->validate([
            'mensajeDocenteIndividual' => ['nullable', 'string', 'max:5000'],
        ]);

        if (! $this->respuestaMensajeId) {
            return;
        }

        $respuesta = ActividadRespuesta::query()
            ->with('actividad')
            ->whereKey($this->respuestaMensajeId)
            ->whereHas('actividad.grupo.docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->firstOrFail();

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

    public function render()
    {

        $grupos = Grupo::query()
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
            ->whereHas('docente', function ($query) {
                $query->where('user_id', Auth::id());
            })
            ->orderByDesc('anio')
            ->orderBy('semestre')
            ->get();

        $actividades = $grupos
            ->flatMap(function ($grupo) {
                return $grupo->actividades->map(function ($actividad) use ($grupo) {
                    $actividad->materia_nombre = $grupo->materia->nombre;
                    $actividad->semestre_grupo = $grupo->semestre;
                    $actividad->anio_grupo = $grupo->anio;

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
            $borradoresIa = IaBorradorTaller::delDocente($docenteActual)
                ->borradores()
                ->with(['grupo.materia', 'guiaEstudio:id,titulo'])
                ->when(
                    $this->filtroGrupoId !== null,
                    fn ($query) => $query->where('grupo_id', $this->filtroGrupoId)
                )
                ->latest('id')
                ->get();
        }

        $disponibleBorrador = 0.0;
        if ($this->mostrarModalPublicarBorrador && $this->borradorGrupoId !== null) {
            $grupoBorrador = $grupos->firstWhere('id', $this->borradorGrupoId);
            if ($grupoBorrador !== null) {
                $disponibleBorrador = $ponderaciones->porcentajeDisponiblePara(
                    $grupoBorrador,
                    $this->borradorEvaluacionId
                );
            }
        }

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
            ]
        )->layout('layouts.docente');
    }
}
