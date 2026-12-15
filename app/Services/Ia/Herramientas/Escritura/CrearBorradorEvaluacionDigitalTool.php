<?php

namespace App\Services\Ia\Herramientas\Escritura;

use App\Models\Docente;
use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\EvaluacionDigitalPregunta;
use App\Models\Grupo;
use App\Models\IaAccionPendiente;
use App\Models\IaConversacion;
use App\Services\EvaluacionesDigitalesService;
use App\Services\Ia\Herramientas\HerramientaEscrituraIaInterface;
use App\Services\Ia\VisualizacionPdfIaService;
use App\Services\PonderacionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use LogicException;

class CrearBorradorEvaluacionDigitalTool implements HerramientaEscrituraIaInterface
{
    private readonly VisualizacionPdfIaService $visualizacionService;

    public function __construct(
        private readonly EvaluacionesDigitalesService $evaluacionesDigitalesService,
        private readonly PonderacionService $ponderacionService,
        ?VisualizacionPdfIaService $visualizacionService = null,
    ) {
        $this->visualizacionService = $visualizacionService ?? new VisualizacionPdfIaService;
    }

    public function nombre(): string
    {
        return 'crear_borrador_evaluacion_digital';
    }

    public function descripcion(): string
    {
        return 'Prepara una propuesta de borrador de Quiz o Parcial digital (modalidad preguntas, siempre en estado borrador y sin publicar) para que el docente la revise y confirme antes de guardarla.';
    }

    public function tipo(): string
    {
        return IaAccionPendiente::TIPO_ESCRITURA;
    }

    public function requiereConfirmacion(): bool
    {
        return true;
    }

    /**
     * @return array<int, string>
     */
    public function camposEditablesConfirmacion(): array
    {
        return [
            'titulo',
            'fecha',
            'hora_inicio',
            'hora_fin',
            'porcentaje',
        ];
    }

    public function esquemaParametros(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'grupo_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador opcional del grupo propio; si se omite, se usa el grupo activo de la conversación.',
                    'minimum' => 1,
                ],
                'tipo' => [
                    'type' => 'string',
                    'description' => 'Tipo de evaluación digital a crear en borrador.',
                    'enum' => [
                        EvaluacionDigital::TIPO_QUIZ,
                        EvaluacionDigital::TIPO_PARCIAL,
                    ],
                ],
                'parcial' => [
                    'type' => 'string',
                    'description' => 'Código opcional de parcial oficial (P1, P2, P3 o P4), solo aplicable cuando tipo es parcial.',
                    'enum' => EvaluacionDigital::PARCIALES,
                ],
                'evaluacion_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador opcional de la evaluación planificada en Configuración a la que se vinculará.',
                    'minimum' => 1,
                ],
                'porcentaje' => [
                    'type' => 'number',
                    'description' => 'Porcentaje opcional (0 a 100) validado contra el saldo disponible del grupo.',
                    'minimum' => 0,
                    'maximum' => 100,
                ],
                'titulo' => [
                    'type' => 'string',
                    'description' => 'Título de la evaluación digital (máximo 255 caracteres).',
                    'maxLength' => 255,
                ],
                'fecha' => [
                    'type' => 'string',
                    'description' => 'Fecha de aplicación en formato YYYY-MM-DD.',
                ],
                'hora_inicio' => [
                    'type' => 'string',
                    'description' => 'Hora de inicio en formato HH:MM (24 horas).',
                ],
                'hora_fin' => [
                    'type' => 'string',
                    'description' => 'Hora de cierre en formato HH:MM (24 horas), posterior a hora_inicio.',
                ],
                'preguntas' => [
                    'type' => 'array',
                    'description' => 'Lista de 1 a 30 preguntas con enunciado, tipo y opciones (cuando apliquen).',
                    'minItems' => 1,
                    'maxItems' => 30,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'enunciado' => [
                                'type' => 'string',
                                'description' => 'Texto del enunciado de la pregunta.',
                            ],
                            'tipo' => [
                                'type' => 'string',
                                'description' => 'Tipo de pregunta.',
                                'enum' => [
                                    EvaluacionDigitalPregunta::TIPO_MULTIPLE,
                                    EvaluacionDigitalPregunta::TIPO_VERDADERO_FALSO,
                                    EvaluacionDigitalPregunta::TIPO_ORACION,
                                ],
                            ],
                            'opciones' => [
                                'type' => 'array',
                                'description' => 'Opciones de respuesta (2..6 en multiple, 2 en verdadero_falso, omitir o vacía en oracion).',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'texto' => [
                                            'type' => 'string',
                                            'description' => 'Texto de la opción.',
                                        ],
                                        'es_correcta' => [
                                            'type' => 'boolean',
                                            'description' => 'Indica si esta opción es la correcta (exactamente una verdadera por pregunta objetiva).',
                                        ],
                                    ],
                                    'required' => ['texto', 'es_correcta'],
                                    'additionalProperties' => false,
                                ],
                            ],
                            'recurso_visual' => VisualizacionPdfIaService::esquemaEspecificacionVisual(),
                        ],
                        'required' => ['enunciado', 'tipo'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['tipo', 'titulo', 'fecha', 'hora_inicio', 'hora_fin', 'preguntas'],
            'additionalProperties' => false,
        ];
    }

    public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
    {
        throw new LogicException('Esta herramienta de escritura requiere confirmación explícita en dos pasos.');
    }

    public function prepararPropuesta(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
    {
        $grupo = $this->resolverGrupoPropio($docente, $argumentos, $conversacion);

        $tipo = mb_strtolower(trim((string) ($argumentos['tipo'] ?? '')), 'UTF-8');
        if (! in_array($tipo, [EvaluacionDigital::TIPO_QUIZ, EvaluacionDigital::TIPO_PARCIAL], true)) {
            throw ValidationException::withMessages([
                'tipo' => 'El tipo de evaluación digital debe ser quiz o parcial.',
            ]);
        }

        $parcialRaw = $argumentos['parcial'] ?? null;
        $parcial = ($parcialRaw !== null && trim((string) $parcialRaw) !== '')
            ? mb_strtoupper(trim((string) $parcialRaw), 'UTF-8')
            : null;

        if ($tipo === EvaluacionDigital::TIPO_QUIZ && $parcial !== null) {
            throw ValidationException::withMessages([
                'parcial' => 'Un Quiz no puede tener número de parcial.',
            ]);
        }

        if (
            $tipo === EvaluacionDigital::TIPO_PARCIAL
            && $parcial !== null
            && ! in_array($parcial, EvaluacionDigital::PARCIALES, true)
        ) {
            throw ValidationException::withMessages([
                'parcial' => 'El parcial debe ser P1, P2, P3 o P4.',
            ]);
        }

        $titulo = trim((string) ($argumentos['titulo'] ?? ''));
        if ($titulo === '' || mb_strlen($titulo, 'UTF-8') > 255) {
            throw ValidationException::withMessages([
                'titulo' => 'El título es obligatorio y admite hasta 255 caracteres.',
            ]);
        }

        $fecha = $this->validarFecha($argumentos['fecha'] ?? null);
        $horaInicio = $this->validarHora($argumentos['hora_inicio'] ?? null, 'hora_inicio');
        $horaFin = $this->validarHora($argumentos['hora_fin'] ?? null, 'hora_fin');

        if ($horaFin <= $horaInicio) {
            throw ValidationException::withMessages([
                'hora_fin' => 'La hora de fin debe ser posterior a la hora de inicio.',
            ]);
        }

        $evaluacionId = $this->parsearEnteroOpcional($argumentos, 'evaluacion_id');

        if ($evaluacionId !== null) {
            $evaluacion = Evaluacion::query()
                ->where('grupo_id', $grupo->id)
                ->whereKey($evaluacionId)
                ->first();

            if ($evaluacion === null || ! $this->esTipoEvaluacionCompatible($evaluacion, $tipo)) {
                throw ValidationException::withMessages([
                    'evaluacion_id' => 'La evaluación seleccionada no pertenece al grupo o no coincide con el tipo.',
                ]);
            }

            $yaVinculada = EvaluacionDigital::query()
                ->where('evaluacion_id', $evaluacion->id)
                ->exists();

            if ($yaVinculada) {
                throw ValidationException::withMessages([
                    'evaluacion_id' => 'La evaluación seleccionada ya tiene otra evaluación digital vinculada.',
                ]);
            }
        } elseif ($tipo === EvaluacionDigital::TIPO_PARCIAL && $parcial !== null) {
            $oficiales = Evaluacion::query()
                ->where('grupo_id', $grupo->id)
                ->where('nombre', $parcial)
                ->where('tipo', 'parcial')
                ->get();

            if ($oficiales->isEmpty()) {
                throw ValidationException::withMessages([
                    'parcial' => 'No existe la evaluación oficial indicada en el grupo.',
                ]);
            }

            if ($oficiales->count() > 1) {
                throw ValidationException::withMessages([
                    'parcial' => 'Hay más de una evaluación oficial con ese nombre en el grupo.',
                ]);
            }
        }

        $porcentaje = $this->parsearPorcentajeOpcional($argumentos['porcentaje'] ?? null);

        if ($porcentaje !== null) {
            $porcentaje = $this->ponderacionService->validarPorcentaje(
                $grupo,
                $porcentaje,
                $evaluacionId
            );
        }

        $preguntas = $this->validarYNormalizarPreguntas($argumentos['preguntas'] ?? null);
        $visualesCount = count(array_filter(
            $preguntas,
            static fn (array $p): bool => ! empty($p['recurso_visual'])
        ));

        $parametrosValidados = [
            'grupo_id' => (int) $grupo->id,
            'tipo' => $tipo,
            'parcial' => $parcial,
            'evaluacion_id' => $evaluacionId,
            'porcentaje' => $porcentaje,
            'titulo' => $titulo,
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => $fecha,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'preguntas' => $preguntas,
        ];

        $muestraPreguntas = array_map(
            static fn (array $pregunta, int $indice): array => [
                'numero' => $indice + 1,
                'tipo' => $pregunta['tipo'],
                'enunciado' => mb_substr($pregunta['enunciado'], 0, 140, 'UTF-8'),
            ],
            array_slice($preguntas, 0, 5),
            array_keys(array_slice($preguntas, 0, 5))
        );

        $resumenDocente = [
            'accion' => 'Crear borrador en Quiz / Parciales',
            'grupo_id' => (int) $grupo->id,
            'materia' => (string) ($grupo->materia?->nombre ?? 'Sin materia'),
            'semestre' => (int) $grupo->semestre,
            'anio' => (int) $grupo->anio,
            'tipo' => $tipo,
            'parcial' => $parcial,
            'evaluacion_id' => $evaluacionId,
            'porcentaje' => $porcentaje,
            'titulo' => $titulo,
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'estado_destino' => EvaluacionDigital::ESTADO_BORRADOR,
            'fecha' => $fecha,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'preguntas_count' => count($preguntas),
            'visuales_count' => $visualesCount,
            'muestra_preguntas' => $muestraPreguntas,
            'nota_seguridad' => 'Se guardará únicamente como borrador en Quiz / Parciales; nunca se publica automáticamente.',
        ];

        return [
            'resumen_docente' => $resumenDocente,
            'parametros_validados' => $parametrosValidados,
        ];
    }

    public function ejecutarConfirmada(Docente $docente, array $parametrosValidados, ?IaConversacion $conversacion = null): array
    {
        $revalidado = $this->prepararPropuesta($docente, $parametrosValidados, $conversacion);
        $datos = $revalidado['parametros_validados'];

        $grupo = Grupo::query()->with('docente')->findOrFail($datos['grupo_id']);

        if ((int) $grupo->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('No tienes autorización para crear borradores en este grupo.');
        }

        $autenticoTemporalmente = false;

        if (Auth::check()) {
            if ((int) Auth::id() !== (int) $docente->user_id) {
                throw new AuthorizationException('El usuario autenticado no coincide con el docente propietario.');
            }
        } else {
            if (! Auth::onceUsingId($docente->user_id)) {
                throw new AuthorizationException('No fue posible verificar la identidad del docente.');
            }

            $autenticoTemporalmente = true;
        }

        try {
            $borrador = $this->evaluacionesDigitalesService->crearBorrador($grupo, [
                'tipo' => $datos['tipo'],
                'parcial' => $datos['parcial'],
                'evaluacion_id' => $datos['evaluacion_id'],
                'porcentaje' => $datos['porcentaje'],
                'titulo' => $datos['titulo'],
                'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
                'fecha' => $datos['fecha'],
                'hora_inicio' => $datos['hora_inicio'],
                'hora_fin' => $datos['hora_fin'],
                'preguntas' => $datos['preguntas'],
                'generada_por_ia' => true,
            ]);
        } finally {
            if ($autenticoTemporalmente) {
                Auth::guard()->forgetUser();
            }
        }

        $visualesCount = $borrador->preguntas
            ->filter(static fn (EvaluacionDigitalPregunta $p): bool => is_array($p->recurso_visual) && $p->recurso_visual !== [])
            ->count();

        return [
            'evaluacion_digital_id' => (int) $borrador->id,
            'estado' => (string) $borrador->estado,
            'modalidad' => (string) $borrador->modalidad,
            'tipo' => (string) $borrador->tipo,
            'titulo' => (string) $borrador->titulo,
            'preguntas_count' => $borrador->preguntas->count(),
            'visuales_count' => $visualesCount,
            'url_ver_pdf' => route('docente.quizzes.pdf.ver', $borrador),
            'url_descargar_pdf' => route('docente.quizzes.pdf.descargar', $borrador),
            'url_borradores' => route('docente.quizzes'),
        ];
    }

    private function resolverGrupoPropio(Docente $docente, array $argumentos, ?IaConversacion $conversacion): Grupo
    {
        $grupoId = $this->parsearEnteroOpcional($argumentos, 'grupo_id');

        if ($grupoId === null) {
            $grupoId = $conversacion?->grupo_contexto_id;
        }

        if ($grupoId === null) {
            throw ValidationException::withMessages([
                'grupo_id' => 'Debes especificar el parámetro grupo_id o tener un grupo activo en la conversación.',
            ]);
        }

        $grupo = Grupo::query()
            ->with('materia:id,nombre')
            ->find($grupoId);

        if ($grupo === null) {
            throw (new ModelNotFoundException)->setModel(Grupo::class, [$grupoId]);
        }

        if ((int) $grupo->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('No tienes autorización para acceder al grupo solicitado.');
        }

        return $grupo;
    }

    private function parsearEnteroOpcional(array $argumentos, string $clave): ?int
    {
        if (! array_key_exists($clave, $argumentos) || $argumentos[$clave] === null || $argumentos[$clave] === '') {
            return null;
        }

        $valor = $argumentos[$clave];

        if (is_bool($valor) || (! is_int($valor) && ! (is_string($valor) && preg_match('/^-?\d+$/', trim($valor)) === 1))) {
            throw ValidationException::withMessages([
                $clave => "El parámetro {$clave} debe ser un número entero válido.",
            ]);
        }

        $entero = (int) $valor;

        if ($entero < 1) {
            throw ValidationException::withMessages([
                $clave => "El parámetro {$clave} debe ser mayor o igual a 1.",
            ]);
        }

        return $entero;
    }

    private function parsearPorcentajeOpcional(mixed $valor): ?float
    {
        if ($valor === null || (is_string($valor) && trim($valor) === '')) {
            return null;
        }

        if (is_bool($valor) || ! is_numeric($valor)) {
            throw ValidationException::withMessages([
                'porcentaje' => 'El porcentaje debe ser un número válido entre 0 y 100.',
            ]);
        }

        $numero = round((float) $valor, 2);

        if ($numero < 0 || $numero > 100) {
            throw ValidationException::withMessages([
                'porcentaje' => 'El porcentaje debe estar entre 0 % y 100 %.',
            ]);
        }

        return $numero;
    }

    private function validarFecha(mixed $valor): string
    {
        if (! is_string($valor)) {
            throw ValidationException::withMessages([
                'fecha' => 'La fecha es obligatoria y debe tener formato YYYY-MM-DD.',
            ]);
        }

        $fecha = trim($valor);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
            throw ValidationException::withMessages([
                'fecha' => 'La fecha debe tener formato YYYY-MM-DD.',
            ]);
        }

        $parseada = Carbon::createFromFormat('!Y-m-d', $fecha);

        if (! $parseada instanceof Carbon || $parseada->format('Y-m-d') !== $fecha) {
            throw ValidationException::withMessages([
                'fecha' => 'La fecha indicada no es válida en el calendario.',
            ]);
        }

        return $fecha;
    }

    private function validarHora(mixed $valor, string $campo): string
    {
        if (! is_string($valor)) {
            throw ValidationException::withMessages([
                $campo => "El campo {$campo} es obligatorio y debe tener formato HH:MM.",
            ]);
        }

        $hora = trim($valor);

        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $hora) !== 1) {
            throw ValidationException::withMessages([
                $campo => "El campo {$campo} debe tener formato HH:MM (24 horas).",
            ]);
        }

        return substr($hora, 0, 5);
    }

    private function esTipoEvaluacionCompatible(Evaluacion $evaluacion, string $tipoDigital): bool
    {
        if ($evaluacion->actividad_id !== null) {
            return false;
        }

        if ($tipoDigital === EvaluacionDigital::TIPO_PARCIAL) {
            return $evaluacion->tipo === 'parcial';
        }

        if ($tipoDigital === EvaluacionDigital::TIPO_QUIZ) {
            return in_array(
                $evaluacion->tipo,
                ['quiz', 'personalizada', 'taller', 'proyecto', 'actividad', 'otro'],
                true
            );
        }

        return false;
    }

    /**
     * @return array<int, array{enunciado: string, tipo: string, opciones: array<int, array{texto: string, es_correcta: bool}>}>
     */
    private function validarYNormalizarPreguntas(mixed $preguntasRaw): array
    {
        if (! is_array($preguntasRaw)) {
            throw ValidationException::withMessages([
                'preguntas' => 'Las preguntas deben enviarse como una lista.',
            ]);
        }

        $cantidad = count($preguntasRaw);
        if ($cantidad < 1 || $cantidad > 30) {
            throw ValidationException::withMessages([
                'preguntas' => 'Debes incluir entre 1 y 30 preguntas.',
            ]);
        }

        $normalizadas = [];

        foreach (array_values($preguntasRaw) as $indice => $pregunta) {
            if (! is_array($pregunta)) {
                throw ValidationException::withMessages([
                    'preguntas' => 'Cada pregunta debe tener una estructura válida.',
                ]);
            }

            $numero = $indice + 1;
            $enunciado = trim((string) ($pregunta['enunciado'] ?? ''));

            if ($enunciado === '' || mb_strlen($enunciado, 'UTF-8') > 5000) {
                throw ValidationException::withMessages([
                    'preguntas' => "El enunciado de la pregunta {$numero} es obligatorio y admite hasta 5000 caracteres.",
                ]);
            }

            $tipoPregunta = mb_strtolower(trim((string) ($pregunta['tipo'] ?? '')), 'UTF-8');

            if (! in_array($tipoPregunta, [
                EvaluacionDigitalPregunta::TIPO_MULTIPLE,
                EvaluacionDigitalPregunta::TIPO_VERDADERO_FALSO,
                EvaluacionDigitalPregunta::TIPO_ORACION,
            ], true)) {
                throw ValidationException::withMessages([
                    'preguntas' => "El tipo de la pregunta {$numero} debe ser multiple, verdadero_falso u oracion.",
                ]);
            }

            $opcionesRaw = $pregunta['opciones'] ?? [];
            if (! is_array($opcionesRaw)) {
                throw ValidationException::withMessages([
                    'preguntas' => "Las opciones de la pregunta {$numero} deben enviarse como lista.",
                ]);
            }

            $recursoVisual = null;

            if (array_key_exists('recurso_visual', $pregunta) && $pregunta['recurso_visual'] !== null) {
                if (! is_array($pregunta['recurso_visual'])) {
                    throw ValidationException::withMessages([
                        'preguntas' => "El recurso visual de la pregunta {$numero} debe ser un objeto válido.",
                    ]);
                }

                $recursoVisual = $this->visualizacionService->normalizarEspecificacion($pregunta['recurso_visual']);

                if ($recursoVisual === null) {
                    throw ValidationException::withMessages([
                        'preguntas' => "El recurso visual de la pregunta {$numero} no es válido o contiene elementos no permitidos.",
                    ]);
                }
            }

            if ($tipoPregunta === EvaluacionDigitalPregunta::TIPO_ORACION) {
                if ($opcionesRaw !== []) {
                    throw ValidationException::withMessages([
                        'preguntas' => "La pregunta {$numero} de tipo oración no debe incluir opciones.",
                    ]);
                }

                $itemPregunta = [
                    'enunciado' => $enunciado,
                    'tipo' => $tipoPregunta,
                    'opciones' => [],
                ];

                if ($recursoVisual !== null) {
                    $itemPregunta['recurso_visual'] = $recursoVisual;
                }

                $normalizadas[] = $itemPregunta;

                continue;
            }

            $cantidadOpciones = count($opcionesRaw);

            if ($tipoPregunta === EvaluacionDigitalPregunta::TIPO_MULTIPLE && ($cantidadOpciones < 2 || $cantidadOpciones > 6)) {
                throw ValidationException::withMessages([
                    'preguntas' => "La pregunta {$numero} de selección múltiple debe tener entre 2 y 6 opciones.",
                ]);
            }

            if ($tipoPregunta === EvaluacionDigitalPregunta::TIPO_VERDADERO_FALSO && $cantidadOpciones !== 2) {
                throw ValidationException::withMessages([
                    'preguntas' => "La pregunta {$numero} de verdadero/falso debe tener exactamente 2 opciones.",
                ]);
            }

            $opcionesNormalizadas = [];
            $correctas = 0;

            foreach (array_values($opcionesRaw) as $opcion) {
                if (! is_array($opcion)) {
                    throw ValidationException::withMessages([
                        'preguntas' => "Cada opción de la pregunta {$numero} debe tener una estructura válida.",
                    ]);
                }

                $textoOpcion = trim((string) ($opcion['texto'] ?? ''));

                if ($textoOpcion === '' || mb_strlen($textoOpcion, 'UTF-8') > 500) {
                    throw ValidationException::withMessages([
                        'preguntas' => "El texto de cada opción en la pregunta {$numero} es obligatorio y admite hasta 500 caracteres.",
                    ]);
                }

                $esCorrecta = $this->normalizarBooleano($opcion['es_correcta'] ?? null, $numero);

                if ($esCorrecta) {
                    $correctas++;
                }

                $opcionesNormalizadas[] = [
                    'texto' => $textoOpcion,
                    'es_correcta' => $esCorrecta,
                ];
            }

            if ($correctas !== 1) {
                throw ValidationException::withMessages([
                    'preguntas' => "La pregunta {$numero} debe tener exactamente una opción correcta.",
                ]);
            }

            $itemPregunta = [
                'enunciado' => $enunciado,
                'tipo' => $tipoPregunta,
                'opciones' => $opcionesNormalizadas,
            ];

            if ($recursoVisual !== null) {
                $itemPregunta['recurso_visual'] = $recursoVisual;
            }

            $normalizadas[] = $itemPregunta;
        }

        return $normalizadas;
    }

    private function normalizarBooleano(mixed $valor, int $numeroPregunta): bool
    {
        if (is_bool($valor)) {
            return $valor;
        }

        if ($valor === 0 || $valor === '0') {
            return false;
        }

        if ($valor === 1 || $valor === '1') {
            return true;
        }

        throw ValidationException::withMessages([
            'preguntas' => "El campo es_correcta de la pregunta {$numeroPregunta} debe ser booleano.",
        ]);
    }
}
