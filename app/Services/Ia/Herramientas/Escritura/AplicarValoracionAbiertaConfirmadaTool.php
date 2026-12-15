<?php

namespace App\Services\Ia\Herramientas\Escritura;

use App\Models\Docente;
use App\Models\EvaluacionDigitalIntento;
use App\Models\EvaluacionDigitalPregunta;
use App\Models\EvaluacionDigitalRespuesta;
use App\Models\IaAccionPendiente;
use App\Models\IaConversacion;
use App\Services\CorreccionDigitalService;
use App\Services\Ia\AnonimizadorContextoIa;
use App\Services\Ia\Herramientas\HerramientaEscrituraIaInterface;
use App\Services\Ia\Herramientas\Soporte\SoporteCalificacionAsistida;
use App\Services\TrasladoNotaParcialService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class AplicarValoracionAbiertaConfirmadaTool implements HerramientaEscrituraIaInterface
{
    public function __construct(
        private readonly AnonimizadorContextoIa $anonimizador,
        private readonly CorreccionDigitalService $correccionDigitalService,
        private readonly TrasladoNotaParcialService $trasladoNotaParcialService,
        private readonly SoporteCalificacionAsistida $soporte,
    ) {}

    public function nombre(): string
    {
        return 'aplicar_valoracion_abierta_confirmada';
    }

    public function descripcion(): string
    {
        return 'Prepara una propuesta confirmable en dos pasos para guardar valoraciones enteras (0 a 10) de respuestas abiertas con contenido en una evaluación digital del docente, sin trasladar nunca la nota oficial a calificaciones.';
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
        return ['valoraciones'];
    }

    public function esquemaParametros(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'intento_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador del intento de evaluación digital en estado enviada o calificada.',
                    'minimum' => 1,
                ],
                'valoraciones' => [
                    'type' => 'array',
                    'description' => 'Lista de 1 a 50 valoraciones enteras (0 a 10) para respuestas abiertas con contenido no vacío.',
                    'minItems' => 1,
                    'maxItems' => 50,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'respuesta_id' => [
                                'type' => 'integer',
                                'description' => 'Identificador de la respuesta abierta del intento.',
                                'minimum' => 1,
                            ],
                            'valoracion' => [
                                'type' => 'integer',
                                'description' => 'Valoración entera entre 0 y 10 (puntos = valoracion / 10).',
                                'minimum' => 0,
                                'maximum' => 10,
                            ],
                            'justificacion' => [
                                'type' => 'string',
                                'description' => 'Justificación breve opcional de la valoración (máximo 600 caracteres).',
                                'maxLength' => 600,
                            ],
                        ],
                        'required' => ['respuesta_id', 'valoracion'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['intento_id', 'valoraciones'],
            'additionalProperties' => false,
        ];
    }

    public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
    {
        throw new LogicException('Esta herramienta de escritura requiere confirmación explícita en dos pasos.');
    }

    public function prepararPropuesta(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
    {
        $validado = $this->validarYPrepararConIntento($docente, $argumentos, true);

        return [
            'resumen_docente' => $validado['resumen_docente'],
            'parametros_validados' => $validado['parametros_validados'],
        ];
    }

    public function ejecutarConfirmada(Docente $docente, array $parametrosValidados, ?IaConversacion $conversacion = null): array
    {
        if (Auth::check() && (int) Auth::id() !== (int) $docente->user_id) {
            throw new AuthorizationException('El usuario autenticado no coincide con el docente propietario.');
        }

        $revalidado = $this->validarYPrepararConIntento($docente, $parametrosValidados, false);
        $datos = $revalidado['parametros_validados'];
        $intento = $revalidado['intento'];

        $mapaConfirmado = [];
        foreach ($datos['valoraciones'] as $item) {
            $mapaConfirmado[(int) $item['respuesta_id']] = (int) $item['valoracion'];
        }

        $abiertasRespondidas = $intento->respuestas->filter(
            static fn (EvaluacionDigitalRespuesta $respuesta): bool => $respuesta->pregunta !== null
                && (int) $respuesta->pregunta->evaluacion_digital_id === (int) $intento->evaluacion_digital_id
                && $respuesta->pregunta->tipo === EvaluacionDigitalPregunta::TIPO_ORACION
                && trim((string) $respuesta->respuesta_texto) !== ''
        );

        $mapaCompleto = [];
        $quedanSinValorar = false;

        foreach ($abiertasRespondidas as $abierta) {
            $respId = (int) $abierta->id;

            if (array_key_exists($respId, $mapaConfirmado)) {
                $mapaCompleto[$respId] = $mapaConfirmado[$respId];
            } elseif ($abierta->valoracion_docente !== null) {
                $mapaCompleto[$respId] = (int) $abierta->valoracion_docente;
            } else {
                $quedanSinValorar = true;
            }
        }

        if (! $quedanSinValorar && $mapaCompleto !== []) {
            $resultadoCorreccion = $this->correccionDigitalService->guardarValoraciones(
                $intento,
                $mapaCompleto,
                $docente
            );
        } else {
            $resultadoCorreccion = DB::transaction(function () use ($intento, $mapaConfirmado, $docente): array {
                $ultimo = [];

                foreach ($mapaConfirmado as $respuestaId => $valoracion) {
                    $ultimo = $this->correccionDigitalService->calificarAbierta(
                        $intento,
                        (int) $respuestaId,
                        (int) $valoracion,
                        $docente
                    );
                }

                return $ultimo;
            });
        }

        $intentoActualizado = EvaluacionDigitalIntento::query()
            ->with('evaluacionDigital')
            ->findOrFail($intento->id);

        // Solo lectura: consulta destino sin ejecutar TrasladoNotaParcialService::guardar().
        $destino = $this->trasladoNotaParcialService->destino($intentoActualizado);
        $trasladoPendiente = $destino !== null
            && (
                $destino['nota_anterior'] === null
                || abs($destino['nota_anterior'] - $destino['nota']) >= 0.005
            );

        return [
            'intento_id' => (int) $intentoActualizado->id,
            'evaluacion_digital_id' => (int) $intentoActualizado->evaluacion_digital_id,
            'evaluacion_titulo' => (string) ($intentoActualizado->evaluacionDigital?->titulo ?? ''),
            'estado' => (string) $intentoActualizado->estado,
            'nota' => $intentoActualizado->nota !== null ? round((float) $intentoActualizado->nota, 2) : null,
            'puntaje_total' => $intentoActualizado->puntaje_total !== null
                ? round((float) $intentoActualizado->puntaje_total, 2)
                : null,
            'pendientes' => (int) ($resultadoCorreccion['pendientes'] ?? 0),
            'valoraciones_aplicadas' => count($mapaConfirmado),
            'traslado_oficial_pendiente' => $trasladoPendiente,
            'nota_oficial_modificada' => false,
            'url_revision' => route('docente.quizzes.revision'),
        ];
    }

    /**
     * Valida parámetros, pertenencia y estado del intento reutilizando la instancia cargada.
     *
     * @param  array<string, mixed>  $argumentos
     * @return array{
     *     intento: EvaluacionDigitalIntento,
     *     resumen_docente: array<string, mixed>,
     *     parametros_validados: array<string, mixed>
     * }
     */
    private function validarYPrepararConIntento(
        Docente $docente,
        array $argumentos,
        bool $conSimulacion,
    ): array {
        $intentoId = $this->soporte->validarEnteroEstricto(
            $argumentos['intento_id'] ?? null,
            'intento_id',
            1,
            PHP_INT_MAX
        );

        $intento = $this->soporte->cargarIntentoParaDocente($docente, $intentoId, true);
        $digital = $intento->evaluacionDigital;

        $valoracionesRaw = $argumentos['valoraciones'] ?? null;

        if (! is_array($valoracionesRaw) || $valoracionesRaw === []) {
            throw ValidationException::withMessages([
                'valoraciones' => 'Debes indicar al menos una valoración de respuesta abierta.',
            ]);
        }

        if (count($valoracionesRaw) > 50) {
            throw ValidationException::withMessages([
                'valoraciones' => 'Se admiten hasta 50 valoraciones por propuesta.',
            ]);
        }

        $mapaAliases = $this->anonimizador->construirMapaAliases([$intento->estudiante_id]);
        $estudianteAlias = $mapaAliases[(int) $intento->estudiante_id] ?? 'Estudiante #1';
        $nombreReal = $intento->estudiante?->user?->name;
        $telefonoReal = $intento->estudiante?->telefono;

        $respuestasPorId = $intento->respuestas->keyBy('id');
        $mapaSimulado = [];
        $valoracionesValidas = [];
        $valoracionesResumen = [];

        foreach (array_values($valoracionesRaw) as $indice => $item) {
            if (! is_array($item)) {
                throw ValidationException::withMessages([
                    'valoraciones' => "La valoración en la posición {$indice} no tiene un formato válido.",
                ]);
            }

            $respuestaId = $this->soporte->validarEnteroEstricto(
                $item['respuesta_id'] ?? null,
                'respuesta_id',
                1,
                PHP_INT_MAX
            );

            if (array_key_exists($respuestaId, $mapaSimulado)) {
                throw ValidationException::withMessages([
                    'valoraciones' => "La respuesta_id {$respuestaId} está duplicada en la solicitud.",
                ]);
            }

            $valoracion = $this->soporte->validarEnteroEstricto(
                $item['valoracion'] ?? null,
                'valoracion',
                CorreccionDigitalService::VALORACION_MINIMA,
                CorreccionDigitalService::VALORACION_MAXIMA
            );

            /** @var EvaluacionDigitalRespuesta|null $respuesta */
            $respuesta = $respuestasPorId->get($respuestaId);

            if ($respuesta === null) {
                throw ValidationException::withMessages([
                    'valoraciones' => "La respuesta {$respuestaId} no pertenece a este intento.",
                ]);
            }

            $pregunta = $respuesta->pregunta;

            if (
                $pregunta === null
                || (int) $pregunta->evaluacion_digital_id !== (int) $intento->evaluacion_digital_id
                || $pregunta->tipo !== EvaluacionDigitalPregunta::TIPO_ORACION
            ) {
                throw ValidationException::withMessages([
                    'valoraciones' => "Solo se pueden valorar preguntas abiertas de esta evaluación (respuesta {$respuestaId}).",
                ]);
            }

            if (trim((string) $respuesta->respuesta_texto) === '') {
                throw ValidationException::withMessages([
                    'valoraciones' => "La respuesta abierta {$respuestaId} no tiene contenido; cuenta automáticamente con 0 puntos.",
                ]);
            }

            $justificacion = null;
            if (array_key_exists('justificacion', $item) && $item['justificacion'] !== null) {
                if (! is_string($item['justificacion'])) {
                    throw ValidationException::withMessages([
                        'valoraciones' => "La justificación de la respuesta {$respuestaId} debe ser texto.",
                    ]);
                }

                $justificacionTrim = trim($item['justificacion']);

                if (mb_strlen($justificacionTrim, 'UTF-8') > 600) {
                    throw ValidationException::withMessages([
                        'valoraciones' => "La justificación de la respuesta {$respuestaId} admite hasta 600 caracteres.",
                    ]);
                }

                if ($justificacionTrim !== '') {
                    $justificacion = $this->anonimizador->sanearTextoEstudiante(
                        texto: $justificacionTrim,
                        alias: $estudianteAlias,
                        nombreReal: $nombreReal,
                        maxCaracteres: 600,
                        telefonoReal: $telefonoReal,
                    )['texto'];
                }
            }

            $mapaSimulado[$respuestaId] = $valoracion;

            $entradaValida = [
                'respuesta_id' => $respuestaId,
                'valoracion' => $valoracion,
            ];
            if ($justificacion !== null) {
                $entradaValida['justificacion'] = $justificacion;
            }
            $valoracionesValidas[] = $entradaValida;

            if ($conSimulacion) {
                $valoracionesResumen[] = [
                    'respuesta_id' => $respuestaId,
                    'pregunta_id' => (int) $pregunta->id,
                    'pregunta_orden' => (int) $pregunta->orden,
                    'enunciado_resumen' => mb_substr((string) $pregunta->enunciado, 0, 140, 'UTF-8'),
                    'valoracion_anterior' => $respuesta->valoracion_docente !== null ? (int) $respuesta->valoracion_docente : null,
                    'valoracion' => $valoracion,
                    'justificacion' => $justificacion,
                ];
            }
        }

        $parametrosValidados = [
            'intento_id' => (int) $intento->id,
            'valoraciones' => $valoracionesValidas,
        ];

        $resumenDocente = [];

        if ($conSimulacion) {
            $simulacion = $this->correccionDigitalService->calcularNotaSugerida($intento, $mapaSimulado);

            $resumenDocente = [
                'accion' => 'Aplicar valoración de respuestas abiertas',
                'intento_id' => (int) $intento->id,
                'evaluacion_digital_id' => (int) $intento->evaluacion_digital_id,
                'evaluacion_titulo' => (string) ($digital?->titulo ?? ''),
                'evaluacion_tipo' => (string) ($digital?->tipo ?? ''),
                'grupo_id' => (int) ($digital?->grupo_id ?? 0),
                'materia' => (string) ($digital?->grupo?->materia?->nombre ?? 'Sin materia'),
                'semestre' => $digital?->grupo?->semestre !== null ? (int) $digital->grupo->semestre : null,
                'anio' => $digital?->grupo?->anio !== null ? (int) $digital->grupo->anio : null,
                'estudiante_alias' => $estudianteAlias,
                'nota_actual' => $intento->nota !== null ? round((float) $intento->nota, 2) : null,
                'nota_sugerida' => $simulacion['nota'],
                'simulacion_completa' => (bool) $simulacion['completa'],
                'abiertas_pendientes_restantes' => (int) $simulacion['pendientes'],
                'valoraciones' => $valoracionesResumen,
                'traslado_oficial_vinculado' => $digital?->evaluacion_id !== null,
                'nota_seguridad' => 'Solo actualiza las valoraciones en la evaluación digital. NO traslada automáticamente la nota oficial a la tabla calificaciones; el traslado oficial sigue siendo exclusivo de Revisión de Quiz / Parciales.',
            ];
        }

        return [
            'intento' => $intento,
            'resumen_docente' => $resumenDocente,
            'parametros_validados' => $parametrosValidados,
        ];
    }
}
