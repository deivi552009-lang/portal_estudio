<?php

namespace App\Services\Ia\Herramientas\Soporte;

use App\Models\Docente;
use App\Models\EvaluacionDigital;
use App\Models\EvaluacionDigitalIntento;
use App\Models\EvaluacionDigitalPregunta;
use App\Models\EvaluacionDigitalRespuesta;
use App\Models\GuiaEstudio;
use App\Models\GuiaEstudioExtracto;
use App\Services\Ia\AnonimizadorContextoIa;
use App\Services\Ia\ExtractorGuiaEstudioService;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class SoporteCalificacionAsistida
{
    public const ZONA_HORARIA = 'America/Bogota';

    public function __construct(
        private readonly AnonimizadorContextoIa $anonimizador,
        private readonly ExtractorGuiaEstudioService $extractorGuiaEstudio,
    ) {}

    /**
     * Carga un intento digital enviado o calificado validando pertenencia estricta al docente,
     * sin exponer opciones objetivas ni es_correcta.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws ValidationException
     */
    public function cargarIntentoParaDocente(
        Docente $docente,
        int $intentoId,
        bool $conPiiParaRedaccion = true,
    ): EvaluacionDigitalIntento {
        $relaciones = [
            'evaluacionDigital:id,grupo_id,evaluacion_id,tipo,parcial,titulo,estado',
            'evaluacionDigital.grupo:id,materia_id,docente_id,semestre,anio',
            'evaluacionDigital.grupo.materia:id,nombre',
            'evaluacionDigital.preguntas' => fn ($q) => $q
                ->select('id', 'evaluacion_digital_id', 'orden', 'enunciado', 'tipo')
                ->where('tipo', EvaluacionDigitalPregunta::TIPO_ORACION)
                ->orderBy('orden')
                ->orderBy('id'),
            'respuestas' => fn ($q) => $q
                ->select('id', 'intento_id', 'pregunta_id', 'respuesta_texto', 'valoracion_docente', 'revisada_por', 'revisada_at')
                ->with('pregunta:id,evaluacion_digital_id,orden,enunciado,tipo'),
        ];

        if ($conPiiParaRedaccion) {
            $relaciones['estudiante'] = fn ($q) => $q->select('id', 'user_id', 'telefono');
            $relaciones['estudiante.user'] = fn ($q) => $q->select('id', 'name');
        }

        $intento = EvaluacionDigitalIntento::query()
            ->with($relaciones)
            ->find($intentoId);

        if ($intento === null) {
            throw (new ModelNotFoundException)->setModel(EvaluacionDigitalIntento::class, [$intentoId]);
        }

        if ((int) $intento->evaluacionDigital?->grupo?->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('No tienes autorización para acceder a este intento.');
        }

        if ($intento->evaluacionDigital?->estado !== EvaluacionDigital::ESTADO_PUBLICADA) {
            throw ValidationException::withMessages([
                'intento_id' => 'Solo se pueden revisar intentos de evaluaciones digitales publicadas.',
            ]);
        }

        if (! in_array($intento->estado, [
            EvaluacionDigitalIntento::ESTADO_ENVIADA,
            EvaluacionDigitalIntento::ESTADO_CALIFICADA,
        ], true)) {
            throw ValidationException::withMessages([
                'intento_id' => 'Solo se admiten intentos en estado enviada o calificada (no en_curso ni anulada).',
            ]);
        }

        return $intento;
    }

    /**
     * Construye conteos y detalle de preguntas abiertas aplicando estrictamente:
     * - sin respuesta o texto vacío -> 'sin_responder' (valoracion_efectiva = 0, NO pendiente)
     * - con texto y valoracion_docente === null -> 'pendiente'
     * - con valoracion_docente !== null (incluido 0 explícito) -> 'valorada'
     *
     * @param  array<int, int>  $mapaSimulado
     * @return array{
     *     abiertas_pendientes_count: int,
     *     abiertas_sin_responder_count: int,
     *     abiertas_valoradas_count: int,
     *     preguntas_abiertas: array<int, array<string, mixed>>
     * }
     */
    public function construirDetallePreguntasAbiertas(
        EvaluacionDigitalIntento $intento,
        string $estudianteAlias,
        ?string $nombreReal = null,
        ?string $telefonoReal = null,
        bool $incluirTexto = false,
        int $maxCaracteresTexto = AnonimizadorContextoIa::MAX_CARACTERES_RESPUESTA,
        ?int $soloRespuestaId = null,
        array $mapaSimulado = [],
        bool $incluirCamposSimulacion = false,
    ): array {
        $digital = $intento->evaluacionDigital;
        $preguntasAbiertas = $digital?->preguntas
            ?->filter(fn (EvaluacionDigitalPregunta $p): bool => $p->tipo === EvaluacionDigitalPregunta::TIPO_ORACION)
            ->values()
            ?? collect();

        $respuestasPorPregunta = $intento->respuestas
            ->keyBy('pregunta_id');

        $pendientesCount = 0;
        $sinResponderCount = 0;
        $valoradasCount = 0;
        $items = [];

        foreach ($preguntasAbiertas as $pregunta) {
            /** @var EvaluacionDigitalRespuesta|null $respuesta */
            $respuesta = $respuestasPorPregunta->get($pregunta->id);
            $textoBruto = (string) ($respuesta?->respuesta_texto ?? '');
            $tieneTexto = trim($textoBruto) !== '';

            if ($respuesta === null || ! $tieneTexto) {
                $estadoRespuesta = 'sin_responder';
                $valoracionDocente = null;
                $valoracionEfectiva = 0;
                $sinResponderCount++;
            } elseif ($respuesta->valoracion_docente !== null) {
                $estadoRespuesta = 'valorada';
                $valoracionDocente = (int) $respuesta->valoracion_docente;
                $valoracionEfectiva = $valoracionDocente;
                $valoradasCount++;
            } else {
                $estadoRespuesta = 'pendiente';
                $valoracionDocente = null;
                $valoracionEfectiva = null;
                $pendientesCount++;
            }

            if ($soloRespuestaId !== null && ($respuesta === null || (int) $respuesta->id !== $soloRespuestaId)) {
                continue;
            }

            $item = [
                'respuesta_id' => $respuesta !== null ? (int) $respuesta->id : null,
                'pregunta_id' => (int) $pregunta->id,
                'pregunta_orden' => (int) $pregunta->orden,
                'enunciado' => (string) $pregunta->enunciado,
                'estado_respuesta' => $estadoRespuesta,
                'valoracion_docente' => $valoracionDocente,
                'valoracion_efectiva' => $valoracionEfectiva,
            ];

            if ($incluirCamposSimulacion) {
                $valoracionSimulada = ($respuesta !== null && array_key_exists((int) $respuesta->id, $mapaSimulado))
                    ? $mapaSimulado[(int) $respuesta->id]
                    : null;
                $item['valoracion_simulada'] = $valoracionSimulada;
            }

            if ($incluirTexto) {
                if ($tieneTexto && $respuesta !== null) {
                    $envuelto = $this->anonimizador->sanearYEnvolver(
                        texto: $textoBruto,
                        alias: $estudianteAlias,
                        tipo: 'respuesta_abierta_estudiante',
                        origen: 'evaluacion_digital_respuesta:'.$respuesta->id,
                        nombreReal: $nombreReal,
                        maxCaracteres: $maxCaracteresTexto,
                        telefonoReal: $telefonoReal,
                    );

                    $item['respuesta_no_confiable'] = $envuelto['contenido'];

                    if ($incluirCamposSimulacion) {
                        $item['respuesta_truncada'] = $envuelto['truncado'];
                        $item['respuesta_caracteres_originales'] = $envuelto['caracteres_originales'];
                    }
                } else {
                    $item['respuesta_no_confiable'] = null;
                }
            }

            $items[] = $item;
        }

        return [
            'abiertas_pendientes_count' => $pendientesCount,
            'abiertas_sin_responder_count' => $sinResponderCount,
            'abiertas_valoradas_count' => $valoradasCount,
            'preguntas_abiertas' => $items,
        ];
    }

    /**
     * Extrae o lee el extracto cacheado de una guía de estudio del docente sin usar OCR.
     *
     * @return array{
     *     id: int,
     *     titulo: string,
     *     tema: string,
     *     estado_extraccion: string,
     *     cache_hit: bool,
     *     paginas_total: ?int,
     *     caracteres_extraidos: int,
     *     truncado: bool,
     *     aviso: ?string,
     *     contenido_no_confiable: ?string
     * }
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function extraerContextoGuia(Docente $docente, int $guiaEstudioId): array
    {
        $guia = GuiaEstudio::query()
            ->with('grupo:id,docente_id')
            ->find($guiaEstudioId);

        if ($guia === null) {
            throw (new ModelNotFoundException)->setModel(GuiaEstudio::class, [$guiaEstudioId]);
        }

        if (
            (int) $guia->docente_id !== (int) $docente->id
            || ($guia->grupo !== null && (int) $guia->grupo->docente_id !== (int) $docente->id)
        ) {
            throw new AuthorizationException('No tienes autorización para usar la guía de estudio indicada.');
        }

        $extraccion = $this->extractorGuiaEstudio->extraerParaDocente($docente, $guia);

        return [
            'id' => (int) $guia->id,
            'titulo' => (string) $guia->titulo,
            'tema' => (string) $guia->tema,
            'estado_extraccion' => $extraccion['estado'],
            'cache_hit' => (bool) $extraccion['cache_hit'],
            'paginas_total' => $extraccion['paginas_total'],
            'caracteres_extraidos' => (int) $extraccion['caracteres_extraidos'],
            'truncado' => (bool) $extraccion['truncado'],
            'aviso' => $extraccion['aviso'],
            'contenido_no_confiable' => $extraccion['estado'] === GuiaEstudioExtracto::ESTADO_EXTRAIDO
                ? $extraccion['texto_contexto']
                : null,
        ];
    }

    /**
     * Valida estrictamente un entero sin admitir booleanos, flotantes ni texto no entero.
     *
     * @throws ValidationException
     */
    public function validarEnteroEstricto(mixed $valor, string $campo, int $min, int $max): int
    {
        if (
            is_bool($valor)
            || is_float($valor)
            || (! is_int($valor) && ! (is_string($valor) && preg_match('/^-?\d+$/', trim($valor)) === 1))
        ) {
            throw ValidationException::withMessages([
                $campo => "El campo {$campo} debe ser un número entero válido.",
            ]);
        }

        $entero = (int) $valor;

        if ($entero < $min || $entero > $max) {
            throw ValidationException::withMessages([
                $campo => "El campo {$campo} debe estar entre {$min} y {$max}.",
            ]);
        }

        return $entero;
    }

    public function formatearFechaBogota(?CarbonInterface $fecha): ?string
    {
        return $fecha?->copy()->setTimezone(self::ZONA_HORARIA)->toIso8601String();
    }
}
