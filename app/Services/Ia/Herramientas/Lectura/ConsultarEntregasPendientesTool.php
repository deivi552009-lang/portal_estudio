<?php

namespace App\Services\Ia\Herramientas\Lectura;

use App\Models\Actividad;
use App\Models\ActividadRespuesta;
use App\Models\Docente;
use App\Models\EvaluacionDigital;
use App\Models\EvaluacionDigitalIntento;
use App\Models\EvaluacionDigitalPregunta;
use App\Models\IaConversacion;
use App\Services\Ia\AnonimizadorContextoIa;
use App\Services\Ia\Herramientas\Soporte\SoporteCalificacionAsistida;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class ConsultarEntregasPendientesTool extends HerramientaLecturaBase
{
    private const MAX_CARACTERES_LISTA = 1200;

    public function __construct(
        private readonly AnonimizadorContextoIa $anonimizador,
        private readonly SoporteCalificacionAsistida $soporte,
    ) {}

    public function nombre(): string
    {
        return 'consultar_entregas_pendientes_revision';
    }

    public function descripcion(): string
    {
        return 'Lista las entregas pendientes de revisión o calificación en evaluaciones digitales publicadas (preguntas abiertas pendientes o intentos sin revisión docente) y talleres/actividades sin calificación, anonimizando estudiantes y sin exponer respuestas correctas.';
    }

    public function esquemaParametros(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'tipo' => [
                    'type' => 'string',
                    'description' => 'Filtro opcional del tipo de entregas pendientes: todos, evaluacion_digital o taller.',
                    'enum' => ['todos', 'evaluacion_digital', 'taller'],
                ],
                'grupo_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador opcional de un grupo propio del docente.',
                    'minimum' => 1,
                ],
                'evaluacion_digital_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador opcional de una evaluación digital publicada perteneciente al docente.',
                    'minimum' => 1,
                ],
                'actividad_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador opcional de una actividad o taller perteneciente al docente.',
                    'minimum' => 1,
                ],
                'incluir_texto' => [
                    'type' => 'boolean',
                    'description' => 'Indica si se debe incluir el texto saneado y envuelto en <contenido_no_confiable> de las respuestas.',
                ],
                'limite' => [
                    'type' => 'integer',
                    'description' => 'Cantidad máxima de entregas a devolver (entre 1 y 25; por defecto 15).',
                    'minimum' => 1,
                    'maximum' => 25,
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
    {
        $tipo = $this->parsearCadenaOpcional($argumentos, 'tipo', ['todos', 'evaluacion_digital', 'taller']) ?? 'todos';
        $evaluacionDigitalId = $this->parsearEnteroOpcional($argumentos, 'evaluacion_digital_id', 1);
        $actividadId = $this->parsearEnteroOpcional($argumentos, 'actividad_id', 1);
        $incluirTexto = $this->parsearBooleanoOpcional($argumentos, 'incluir_texto', false);
        $limite = $this->parsearEnteroOpcional($argumentos, 'limite', 1, 25) ?? 15;

        if ($evaluacionDigitalId !== null && $actividadId !== null) {
            throw ValidationException::withMessages([
                'evaluacion_digital_id' => 'Indica solo evaluacion_digital_id o actividad_id, no ambos simultáneamente.',
            ]);
        }

        if ($tipo === 'taller' && $evaluacionDigitalId !== null) {
            throw ValidationException::withMessages([
                'tipo' => 'No puedes filtrar por evaluacion_digital_id cuando tipo es taller.',
            ]);
        }

        if ($tipo === 'evaluacion_digital' && $actividadId !== null) {
            throw ValidationException::withMessages([
                'tipo' => 'No puedes filtrar por actividad_id cuando tipo es evaluacion_digital.',
            ]);
        }

        $usarFallbackConversacion = $evaluacionDigitalId === null && $actividadId === null;
        $grupo = $this->resolverGrupoPropio(
            docente: $docente,
            argumentos: $argumentos,
            conversacion: $conversacion,
            usarFallbackConversacion: $usarFallbackConversacion,
            requerido: false,
        );

        if ($evaluacionDigitalId !== null) {
            $evaluacionDigital = EvaluacionDigital::query()
                ->with('grupo:id,docente_id')
                ->find($evaluacionDigitalId);

            if ($evaluacionDigital === null) {
                throw (new ModelNotFoundException)->setModel(EvaluacionDigital::class, [$evaluacionDigitalId]);
            }

            if ((int) $evaluacionDigital->grupo?->docente_id !== (int) $docente->id) {
                throw new AuthorizationException('No tienes autorización para consultar esta evaluación digital.');
            }

            if ($evaluacionDigital->estado !== EvaluacionDigital::ESTADO_PUBLICADA) {
                throw ValidationException::withMessages([
                    'evaluacion_digital_id' => 'La evaluación digital indicada no está publicada.',
                ]);
            }

            if ($grupo !== null && (int) $evaluacionDigital->grupo_id !== (int) $grupo->id) {
                throw ValidationException::withMessages([
                    'evaluacion_digital_id' => 'La evaluación digital no pertenece al grupo especificado.',
                ]);
            }
        }

        if ($actividadId !== null) {
            $actividad = Actividad::query()
                ->with('grupo:id,docente_id')
                ->find($actividadId);

            if ($actividad === null) {
                throw (new ModelNotFoundException)->setModel(Actividad::class, [$actividadId]);
            }

            if ((int) $actividad->grupo?->docente_id !== (int) $docente->id) {
                throw new AuthorizationException('No tienes autorización para consultar esta actividad.');
            }

            if ($grupo !== null && (int) $actividad->grupo_id !== (int) $grupo->id) {
                throw ValidationException::withMessages([
                    'actividad_id' => 'La actividad no pertenece al grupo especificado.',
                ]);
            }
        }

        $consultarDigitales = ($tipo === 'todos' || $tipo === 'evaluacion_digital') && $actividadId === null;
        $consultarTalleres = ($tipo === 'todos' || $tipo === 'taller') && $evaluacionDigitalId === null;

        $totalDigitales = 0;
        $intentos = collect();

        if ($consultarDigitales) {
            $queryDigitales = EvaluacionDigitalIntento::query()
                ->whereHas('evaluacionDigital', function ($query) use ($docente, $grupo, $evaluacionDigitalId): void {
                    $query->where('estado', EvaluacionDigital::ESTADO_PUBLICADA)
                        ->whereHas('grupo', fn ($g) => $g->where('docente_id', $docente->id));

                    if ($grupo !== null) {
                        $query->where('grupo_id', $grupo->id);
                    }

                    if ($evaluacionDigitalId !== null) {
                        $query->whereKey($evaluacionDigitalId);
                    }
                })
                ->where(function ($query): void {
                    $query->where('estado', EvaluacionDigitalIntento::ESTADO_ENVIADA)
                        ->orWhere(function ($auto): void {
                            $auto->where('estado', EvaluacionDigitalIntento::ESTADO_CALIFICADA)
                                ->whereNull('calificada_por');
                        });
                });

            $totalDigitales = (clone $queryDigitales)->count();

            if ($totalDigitales > 0) {
                $relacionesDigitales = [
                    'evaluacionDigital:id,grupo_id,evaluacion_id,tipo,titulo,estado',
                    'evaluacionDigital.grupo:id,materia_id,docente_id',
                    'evaluacionDigital.grupo.materia:id,nombre',
                    'evaluacionDigital.preguntas' => fn ($q) => $q
                        ->select('id', 'evaluacion_digital_id', 'orden', 'enunciado', 'tipo')
                        ->where('tipo', EvaluacionDigitalPregunta::TIPO_ORACION)
                        ->orderBy('orden')
                        ->orderBy('id'),
                    'respuestas' => fn ($q) => $q
                        ->select('id', 'intento_id', 'pregunta_id', 'respuesta_texto', 'valoracion_docente', 'revisada_por', 'revisada_at')
                        ->whereHas('pregunta', fn ($p) => $p->where('tipo', EvaluacionDigitalPregunta::TIPO_ORACION)),
                ];

                if ($incluirTexto) {
                    $relacionesDigitales['estudiante'] = fn ($q) => $q->select('id', 'user_id', 'telefono');
                    $relacionesDigitales['estudiante.user'] = fn ($q) => $q->select('id', 'name');
                }

                $intentos = $queryDigitales
                    ->with($relacionesDigitales)
                    ->orderByDesc('enviada_at')
                    ->orderByDesc('id')
                    ->limit($limite)
                    ->get();
            }
        }

        $totalTalleres = 0;
        $entregas = collect();

        if ($consultarTalleres) {
            $queryTalleres = ActividadRespuesta::query()
                ->whereHas('actividad', function ($query) use ($docente, $grupo, $actividadId): void {
                    $query->whereHas('grupo', fn ($g) => $g->where('docente_id', $docente->id));

                    if ($grupo !== null) {
                        $query->where('grupo_id', $grupo->id);
                    }

                    if ($actividadId !== null) {
                        $query->whereKey($actividadId);
                    }
                })
                ->whereNotExists(function ($sub): void {
                    $sub->selectRaw('1')
                        ->from('evaluaciones')
                        ->join('calificaciones', 'calificaciones.evaluacion_id', '=', 'evaluaciones.id')
                        ->whereColumn('evaluaciones.actividad_id', 'actividad_respuestas.actividad_id')
                        ->whereColumn('calificaciones.estudiante_id', 'actividad_respuestas.estudiante_id')
                        ->whereNotNull('calificaciones.nota');
                });

            $totalTalleres = (clone $queryTalleres)->count();

            if ($totalTalleres > 0) {
                $relacionesTalleres = [
                    'actividad:id,grupo_id,tipo,titulo',
                    'actividad.grupo:id,materia_id,docente_id',
                    'actividad.grupo.materia:id,nombre',
                    'actividad.evaluacion:id,actividad_id',
                ];

                if ($incluirTexto) {
                    $relacionesTalleres['estudiante'] = fn ($q) => $q->select('id', 'user_id', 'telefono');
                    $relacionesTalleres['estudiante.user'] = fn ($q) => $q->select('id', 'name');
                }

                $entregas = $queryTalleres
                    ->with($relacionesTalleres)
                    ->orderByDesc('updated_at')
                    ->orderByDesc('id')
                    ->limit($limite)
                    ->get();
            }
        }

        // Acota la suma total de elementos devueltos al parámetro limite manteniendo balance entre ambos tipos.
        $countDigitales = $intentos->count();
        $countTalleres = $entregas->count();

        if (($countDigitales + $countTalleres) > $limite) {
            if ($countDigitales > 0 && $countTalleres > 0) {
                $cupoDigital = min($countDigitales, (int) ceil($limite / 2));
                $cupoTaller = min($countTalleres, $limite - $cupoDigital);

                if (($cupoDigital + $cupoTaller) < $limite) {
                    $restante = $limite - ($cupoDigital + $cupoTaller);
                    if ($countDigitales > $cupoDigital) {
                        $cupoDigital += min($restante, $countDigitales - $cupoDigital);
                    } else {
                        $cupoTaller += min($restante, $countTalleres - $cupoTaller);
                    }
                }

                $intentos = $intentos->take($cupoDigital);
                $entregas = $entregas->take($cupoTaller);
            } elseif ($countDigitales > $limite) {
                $intentos = $intentos->take($limite);
            } else {
                $entregas = $entregas->take($limite);
            }
        }

        $todosEstudianteIds = $intentos->pluck('estudiante_id')
            ->merge($entregas->pluck('estudiante_id'))
            ->all();
        $mapaAliases = $this->anonimizador->construirMapaAliases($todosEstudianteIds);

        $digitalesFormateadas = $intentos->map(function (EvaluacionDigitalIntento $intento) use ($mapaAliases, $incluirTexto): array {
            $digital = $intento->evaluacionDigital;
            $alias = $mapaAliases[(int) $intento->estudiante_id] ?? 'Estudiante #1';
            $nombreReal = $incluirTexto ? $intento->estudiante?->user?->name : null;
            $telefonoReal = $incluirTexto ? $intento->estudiante?->telefono : null;

            $detalleAbiertas = $this->soporte->construirDetallePreguntasAbiertas(
                intento: $intento,
                estudianteAlias: $alias,
                nombreReal: $nombreReal,
                telefonoReal: $telefonoReal,
                incluirTexto: $incluirTexto,
                maxCaracteresTexto: self::MAX_CARACTERES_LISTA,
            );

            return [
                'intento_id' => (int) $intento->id,
                'evaluacion_digital_id' => (int) $intento->evaluacion_digital_id,
                'evaluacion_titulo' => (string) ($digital?->titulo ?? ''),
                'evaluacion_tipo' => (string) ($digital?->tipo ?? ''),
                'grupo_id' => (int) ($digital?->grupo_id ?? 0),
                'materia' => (string) ($digital?->grupo?->materia?->nombre ?? 'Sin materia'),
                'estudiante_alias' => $alias,
                'estado_intento' => (string) $intento->estado,
                'enviada_at' => $this->soporte->formatearFechaBogota($intento->enviada_at),
                'nota_actual' => $intento->nota !== null ? round((float) $intento->nota, 2) : null,
                'abiertas_pendientes_count' => $detalleAbiertas['abiertas_pendientes_count'],
                'abiertas_sin_responder_count' => $detalleAbiertas['abiertas_sin_responder_count'],
                'abiertas_valoradas_count' => $detalleAbiertas['abiertas_valoradas_count'],
                'preguntas_abiertas' => $detalleAbiertas['preguntas_abiertas'],
            ];
        })->values()->all();

        $talleresFormateados = $entregas->map(function (ActividadRespuesta $entrega) use ($mapaAliases, $incluirTexto): array {
            $actividad = $entrega->actividad;
            $alias = $mapaAliases[(int) $entrega->estudiante_id] ?? 'Estudiante #1';

            $item = [
                'actividad_respuesta_id' => (int) $entrega->id,
                'actividad_id' => (int) $entrega->actividad_id,
                'actividad_titulo' => (string) ($actividad?->titulo ?? ''),
                'actividad_tipo' => (string) ($actividad?->tipo ?? ''),
                'grupo_id' => (int) ($actividad?->grupo_id ?? 0),
                'materia' => (string) ($actividad?->grupo?->materia?->nombre ?? 'Sin materia'),
                'evaluacion_id' => $actividad?->evaluacion !== null ? (int) $actividad->evaluacion->id : null,
                'estudiante_alias' => $alias,
                'estado_calificacion' => 'pendiente',
                'tiene_archivo' => trim((string) ($entrega->archivo ?? '')) !== '',
                'enviada_at' => $this->soporte->formatearFechaBogota($entrega->updated_at ?? $entrega->created_at),
            ];

            if ($incluirTexto) {
                $nombreReal = $entrega->estudiante?->user?->name;
                $telefonoReal = $entrega->estudiante?->telefono;
                $asuntoBruto = trim((string) ($entrega->asunto ?? ''));
                $respuestaBruta = trim((string) ($entrega->respuesta ?? ''));

                $item['asunto_no_confiable'] = $asuntoBruto !== ''
                    ? $this->anonimizador->sanearYEnvolver(
                        texto: $asuntoBruto,
                        alias: $alias,
                        tipo: 'entrega_taller_asunto',
                        origen: 'actividad_respuesta:'.$entrega->id,
                        nombreReal: $nombreReal,
                        maxCaracteres: 300,
                        telefonoReal: $telefonoReal,
                    )['contenido']
                    : null;

                $item['respuesta_no_confiable'] = $respuestaBruta !== ''
                    ? $this->anonimizador->sanearYEnvolver(
                        texto: $respuestaBruta,
                        alias: $alias,
                        tipo: 'entrega_taller_respuesta',
                        origen: 'actividad_respuesta:'.$entrega->id,
                        nombreReal: $nombreReal,
                        maxCaracteres: self::MAX_CARACTERES_LISTA,
                        telefonoReal: $telefonoReal,
                    )['contenido']
                    : null;
            }

            return $item;
        })->values()->all();

        $totalPendientes = $totalDigitales + $totalTalleres;
        $mostradosDigitales = count($digitalesFormateadas);
        $mostradosTalleres = count($talleresFormateados);

        return [
            'tipo' => $tipo,
            'grupo_filtrado_id' => $grupo !== null ? (int) $grupo->id : null,
            'total_digitales_pendientes' => $totalDigitales,
            'total_talleres_pendientes' => $totalTalleres,
            'total_pendientes' => $totalPendientes,
            'mostrados_digitales' => $mostradosDigitales,
            'mostrados_talleres' => $mostradosTalleres,
            'truncado' => ($mostradosDigitales < $totalDigitales) || ($mostradosTalleres < $totalTalleres),
            'evaluaciones_digitales' => $digitalesFormateadas,
            'talleres' => $talleresFormateados,
        ];
    }
}
