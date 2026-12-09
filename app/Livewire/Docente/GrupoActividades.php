<?php

namespace App\Livewire\Docente;

use App\Models\Actividad;
use App\Models\ActividadRespuesta;
use App\Models\Calificacion;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Services\PonderacionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

class GrupoActividades extends Component
{
    use WithFileUploads;

    private const TIPOS_PREDETERMINADOS = [
        'taller',
        'proyecto',
        'actividad',
    ];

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
        $ponderaciones = $this->ponderaciones();

        DB::transaction(function () use ($datos, $grupo, $ponderaciones) {

            $rutaArchivo = null;

            if ($this->archivo) {
                $rutaArchivo = $this->archivo->store(
                    'actividades',
                    'public'
                );
            }

            $categoriaSeleccionada = mb_strtolower(trim($this->tipo), 'UTF-8');
            $tipo = $this->tipoFinal();
            $titulo = trim($datos['titulo']);
            $porcentaje = $this->porcentajeTaller === '' ? 0.0 : (float) $this->porcentajeTaller;

            $evaluacionExistente = null;

            if ($this->evaluacionConfiguradaId !== null) {
                $evaluacionExistente = Evaluacion::query()
                    ->where('grupo_id', $grupo->id)
                    ->where('tipo', $categoriaSeleccionada)
                    ->whereNull('actividad_id')
                    ->whereDoesntHave('evaluacionDigital')
                    ->whereKey($this->evaluacionConfiguradaId)
                    ->lockForUpdate()
                    ->first();

                if (! $evaluacionExistente) {
                    throw ValidationException::withMessages([
                        'evaluacionConfiguradaId' => 'La evaluación seleccionada de Configuración ya fue vinculada o no pertenece a esta categoría.',
                    ]);
                }
            }

            $porcentajeValidado = $ponderaciones->validarPorcentaje(
                $grupo,
                $porcentaje,
                $evaluacionExistente?->id
            );

            $actividad = $grupo->actividades()->create([
                'tipo' => $tipo,
                'titulo' => $titulo,
                'descripcion' => $datos['descripcion'] !== ''
                    ? trim($datos['descripcion'])
                    : null,
                'fecha_limite' => $datos['fechaLimite'],
                'hora_limite' => $datos['horaLimite'],
                'archivo' => $rutaArchivo,
            ]);

            /*
             * Si se seleccionó una evaluación planificada desde Configuración se vincula ese registro;
             * en los demás casos se crea su evaluación con la categoría seleccionada.
             */
            if ($evaluacionExistente) {
                $evaluacionExistente->update([
                    'actividad_id' => $actividad->id,
                    'nombre' => $titulo,
                    'porcentaje' => $porcentajeValidado,
                ]);
            } else {
                Evaluacion::create([
                    'grupo_id' => $grupo->id,
                    'actividad_id' => $actividad->id,
                    'nombre' => $titulo,
                    'porcentaje' => $porcentajeValidado,
                    'tipo' => $categoriaSeleccionada,
                ]);
            }
        });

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
        if (in_array($tipoExistente, self::TIPOS_PREDETERMINADOS, true)) {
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
        $ponderaciones = $this->ponderaciones();

        DB::transaction(function () use ($datos, $actividad, $grupo, $ponderaciones) {

            $tipoNuevo = $this->tipoFinal();

            $tituloNuevo = trim($datos['titulo']);

            $rutaArchivo = $actividad->archivo;

            if ($this->archivo) {
                if ($rutaArchivo) {
                    Storage::disk('public')->delete($rutaArchivo);
                }

                $rutaArchivo = $this->archivo->store(
                    'actividades',
                    'public'
                );
            }

            $actividad->update([
                'grupo_id' => $grupo->id,
                'tipo' => $tipoNuevo,
                'titulo' => $tituloNuevo,
                'descripcion' => $datos['descripcion'] !== ''
                    ? trim($datos['descripcion'])
                    : null,
                'fecha_limite' => $datos['fechaLimite'],
                'hora_limite' => $datos['horaLimite'],
                'archivo' => $rutaArchivo,
            ]);

            /*
             * Si la actividad ya era un taller, buscamos su evaluación
             * vinculada mediante actividad_id.
             */
            $evaluacion = Evaluacion::query()
                ->where('actividad_id', $actividad->id)
                ->lockForUpdate()
                ->first();

            $porcentaje = $this->porcentajeTaller === '' ? 0.0 : (float) $this->porcentajeTaller;

            if ($evaluacion) {
                $excluirId = (int) $evaluacion->grupo_id === (int) $grupo->id
                    ? $evaluacion->id
                    : null;

                $porcentajeValidado = $ponderaciones->validarPorcentaje(
                    $grupo,
                    $porcentaje,
                    $excluirId
                );

                $evaluacion->update([
                    'grupo_id' => $grupo->id,
                    'nombre' => $tituloNuevo,
                    'porcentaje' => $porcentajeValidado,
                ]);
            } else {
                $porcentajeValidado = $ponderaciones->validarPorcentaje($grupo, $porcentaje);

                Evaluacion::create([
                    'grupo_id' => $grupo->id,
                    'actividad_id' => $actividad->id,
                    'nombre' => $tituloNuevo,
                    'porcentaje' => $porcentajeValidado,
                    'tipo' => mb_strtolower(trim($this->tipo), 'UTF-8'),
                ]);
            }
        });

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
                Rule::in([...self::TIPOS_PREDETERMINADOS, 'otro']),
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

    private function tipoFinal(): string
    {
        $seleccion = mb_strtolower(trim($this->tipo), 'UTF-8');

        if ($seleccion === 'otro') {
            return mb_strtolower(trim($this->tipoPersonalizado), 'UTF-8');
        }

        return $seleccion;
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
            ]
        )->layout('layouts.docente');
    }
}
