<?php

namespace App\Services\Ia\Proveedores;

use App\Models\IaConsumo;
use App\Services\Ia\Contratos\ProveedorIaInterface;
use App\Services\Ia\DTOs\LlamadaHerramientaIa;
use App\Services\Ia\DTOs\MensajeIa;
use App\Services\Ia\DTOs\RespuestaIa;
use App\Services\Ia\DTOs\SolicitudIa;
use App\Services\Ia\DTOs\UsoIa;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;
use App\Services\Ia\ObservabilidadLimitesIaService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

abstract class OpenAiCompatibleAdapter implements ProveedorIaInterface
{
    protected readonly ObservabilidadLimitesIaService $observabilidad;

    public function __construct(?ObservabilidadLimitesIaService $observabilidad = null)
    {
        $this->observabilidad = $observabilidad ?? app(ObservabilidadLimitesIaService::class);
    }

    public function enviar(SolicitudIa $solicitud): RespuestaIa
    {
        $config = $this->configuracion();
        $modelo = trim($solicitud->modelo) !== ''
            ? trim($solicitud->modelo)
            : trim((string) ($config['modelo'] ?? ''));

        $apiKey = trim((string) ($config['api_key'] ?? ''));
        if ($apiKey === '') {
            throw new ErrorProveedorIaException(
                mensaje: "No hay API key configurada para el proveedor {$this->nombre()}.",
                categoria: ErrorProveedorIaException::CATEGORIA_DEFINITIVO,
                proveedor: $this->nombre(),
                codigoError: 'api_key_faltante',
                modelo: $modelo !== '' ? $modelo : null,
            );
        }

        $baseUrl = rtrim(trim((string) ($config['base_url'] ?? '')), '/');
        if ($baseUrl === '') {
            throw new ErrorProveedorIaException(
                mensaje: "La URL base del proveedor {$this->nombre()} no está configurada.",
                categoria: ErrorProveedorIaException::CATEGORIA_DEFINITIVO,
                proveedor: $this->nombre(),
                codigoError: 'configuracion_invalida',
                modelo: $modelo !== '' ? $modelo : null,
            );
        }

        $url = $baseUrl.'/'.ltrim($this->endpoint(), '/');
        $payload = $this->enriquecerPayload(
            $this->construirPayload($solicitud, $modelo),
            $solicitud,
            $config,
        );

        $connectTimeout = is_numeric($config['connect_timeout'] ?? null)
            ? max(1, (int) $config['connect_timeout'])
            : 10;
        $timeout = is_numeric($config['timeout'] ?? null)
            ? max(1, (int) $config['timeout'])
            : 30;

        $peticion = Http::connectTimeout($connectTimeout)
            ->timeout($timeout)
            ->acceptJson()
            ->asJson()
            ->withToken($apiKey);

        $cabecerasExtra = $this->cabecerasAdicionales($config);
        if ($cabecerasExtra !== []) {
            $peticion = $peticion->withHeaders($cabecerasExtra);
        }

        $inicioNs = hrtime(true);

        try {
            $respuestaHttp = $peticion->post($url, $payload);
        } catch (ConnectionException $e) {
            throw new ErrorProveedorIaException(
                mensaje: $this->sanearTextoConClave(
                    "Error de conexión o tiempo de espera agotado al contactar con {$this->nombre()}: {$e->getMessage()}",
                    $apiKey
                ),
                categoria: ErrorProveedorIaException::CATEGORIA_RECUPERABLE,
                proveedor: $this->nombre(),
                codigoError: 'timeout_o_conexion',
                httpStatus: null,
                modelo: $modelo !== '' ? $modelo : null,
                previous: $e,
            );
        }

        $latenciaMs = max(0, (int) round((hrtime(true) - $inicioNs) / 1_000_000));

        if (! $respuestaHttp->successful()) {
            $this->lanzarExcepcionPorRespuesta($respuestaHttp, $modelo, $apiKey);
        }

        return $this->parsearRespuestaExitosa(
            $respuestaHttp,
            $modelo,
            $latenciaMs,
            ! empty($solicitud->herramientas)
        );
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function configuracion(): array;

    protected function endpoint(): string
    {
        return '/chat/completions';
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    protected function cabecerasAdicionales(array $config): array
    {
        return [];
    }

    /**
     * Permite que adaptadores concretos ajusten el payload antes de enviarlo.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    protected function enriquecerPayload(array $payload, SolicitudIa $solicitud, array $config): array
    {
        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function construirPayload(SolicitudIa $solicitud, string $modelo): array
    {
        $mensajes = [];

        foreach ($solicitud->mensajes as $mensaje) {
            $mensajes[] = $this->convertirMensaje($mensaje);
        }

        $payload = [
            'model' => $modelo,
            'messages' => $mensajes,
        ];

        if (! empty($solicitud->herramientas)) {
            $payload['tools'] = array_values($solicitud->herramientas);
            $payload['tool_choice'] = 'auto';
        }

        if ($solicitud->temperatura !== null) {
            $payload['temperature'] = $solicitud->temperatura;
        }

        if ($solicitud->maxTokens !== null) {
            $payload['max_tokens'] = $solicitud->maxTokens;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function convertirMensaje(MensajeIa $mensaje): array
    {
        $item = [
            'role' => $mensaje->rol,
            'content' => $mensaje->contenido,
        ];

        if ($mensaje->toolCallId !== null && $mensaje->toolCallId !== '') {
            $item['tool_call_id'] = $mensaje->toolCallId;
        }

        if ($mensaje->toolCalls !== []) {
            $item['tool_calls'] = $this->convertirToolCalls($mensaje->toolCalls);
        }

        return $item;
    }

    /**
     * @param  array<int, LlamadaHerramientaIa|array<string, mixed>>  $toolCalls
     * @return array<int, array<string, mixed>>
     */
    private function convertirToolCalls(array $toolCalls): array
    {
        $convertidos = [];

        foreach ($toolCalls as $toolCall) {
            if ($toolCall instanceof LlamadaHerramientaIa) {
                $argumentosJson = $toolCall->argumentos === []
                    ? '{}'
                    : (json_encode($toolCall->argumentos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}');

                $convertidos[] = [
                    'id' => $toolCall->id,
                    'type' => 'function',
                    'function' => [
                        'name' => $toolCall->nombre,
                        'arguments' => $argumentosJson,
                    ],
                ];

                continue;
            }

            if (! is_array($toolCall)) {
                continue;
            }

            if (isset($toolCall['type'], $toolCall['function']) && is_array($toolCall['function'])) {
                $funcion = $toolCall['function'];
                $args = $funcion['arguments'] ?? '{}';

                if (is_array($args)) {
                    $args = $args === []
                        ? '{}'
                        : (json_encode($args, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}');
                }

                $convertidos[] = [
                    'id' => (string) ($toolCall['id'] ?? ''),
                    'type' => (string) $toolCall['type'],
                    'function' => [
                        'name' => (string) ($funcion['name'] ?? ''),
                        'arguments' => (string) $args,
                    ],
                ];

                continue;
            }

            $nombre = (string) ($toolCall['nombre'] ?? $toolCall['name'] ?? '');
            $args = $toolCall['argumentos'] ?? $toolCall['arguments'] ?? [];
            $argumentosJson = is_array($args)
                ? ($args === []
                    ? '{}'
                    : (json_encode($args, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'))
                : (string) $args;

            $convertidos[] = [
                'id' => (string) ($toolCall['id'] ?? ''),
                'type' => 'function',
                'function' => [
                    'name' => $nombre,
                    'arguments' => $argumentosJson,
                ],
            ];
        }

        return $convertidos;
    }

    private function lanzarExcepcionPorRespuesta(
        Response $respuestaHttp,
        string $modelo,
        string $apiKey
    ): never {
        $status = $respuestaHttp->status();
        $cuerpoTexto = $respuestaHttp->body();
        $cuerpoLower = strtolower($cuerpoTexto);
        $json = $respuestaHttp->json();
        $datos = is_array($json) ? $json : [];

        $esSaldoAgotado = $status === 402
            || str_contains($cuerpoLower, 'insufficient_balance')
            || str_contains($cuerpoLower, 'insufficient_quota')
            || str_contains($cuerpoLower, 'quota_exceeded');

        if ($esSaldoAgotado) {
            $categoria = ErrorProveedorIaException::CATEGORIA_SALDO_AGOTADO;
            $codigoError = 'saldo_agotado';
        } elseif ($status === 429) {
            $categoria = ErrorProveedorIaException::CATEGORIA_RECUPERABLE;
            $codigoError = 'rate_limit';
        } elseif (in_array($status, [500, 502, 503, 504], true) || $status >= 500) {
            $categoria = ErrorProveedorIaException::CATEGORIA_RECUPERABLE;
            $codigoError = 'error_servidor';
        } elseif (in_array($status, [401, 403], true)) {
            $categoria = ErrorProveedorIaException::CATEGORIA_DEFINITIVO;
            $codigoError = 'autenticacion_invalida';
        } elseif ($status === 404) {
            $categoria = ErrorProveedorIaException::CATEGORIA_DEFINITIVO;
            $codigoError = 'modelo_no_encontrado';
        } else {
            $categoria = ErrorProveedorIaException::CATEGORIA_DEFINITIVO;
            $codigoError = 'solicitud_invalida';
        }

        $detalle = data_get($datos, 'error.message') ?? data_get($datos, 'message');
        $detalleTexto = is_string($detalle) && trim($detalle) !== ''
            ? ': '.trim($detalle)
            : '';

        $mensaje = $this->sanearTextoConClave(
            "Error HTTP {$status} del proveedor {$this->nombre()}{$detalleTexto}",
            $apiKey
        );

        throw new ErrorProveedorIaException(
            mensaje: $mensaje,
            categoria: $categoria,
            proveedor: $this->nombre(),
            codigoError: $codigoError,
            httpStatus: $status,
            modelo: $modelo !== '' ? $modelo : null,
        );
    }

    private function parsearRespuestaExitosa(
        Response $respuestaHttp,
        string $modeloSolicitado,
        int $latenciaMs,
        bool $herramientasHabilitadas = false,
    ): RespuestaIa {
        $datos = $respuestaHttp->json();
        $choice = is_array($datos['choices'][0] ?? null) ? $datos['choices'][0] : null;

        if (! is_array($datos) || $choice === null) {
            throw new ErrorProveedorIaException(
                mensaje: "Respuesta inválida o incompleta del proveedor {$this->nombre()}.",
                categoria: ErrorProveedorIaException::CATEGORIA_RECUPERABLE,
                proveedor: $this->nombre(),
                codigoError: 'respuesta_invalida',
                httpStatus: $respuestaHttp->status(),
                modelo: $modeloSolicitado !== '' ? $modeloSolicitado : null,
            );
        }

        $mensaje = is_array($choice['message'] ?? null) ? $choice['message'] : [];
        $contenido = isset($mensaje['content']) && is_string($mensaje['content'])
            ? $mensaje['content']
            : null;
        $finishReason = isset($choice['finish_reason']) && is_string($choice['finish_reason'])
            ? $choice['finish_reason']
            : null;

        $llamadasHerramientas = $this->parsearLlamadasHerramientas($mensaje['tool_calls'] ?? []);

        if ($contenido !== null && $this->contieneBloqueDsml($contenido)) {
            if ($llamadasHerramientas === [] && $herramientasHabilitadas) {
                $llamadasHerramientas = $this->extraerLlamadasDesdeDsml($contenido);
            }

            $contenidoLimpio = $this->limpiarBloquesDsml($contenido);
            $contenido = $contenidoLimpio !== '' ? $contenidoLimpio : null;
        }

        if ($contenido === null && $llamadasHerramientas === []) {
            throw new ErrorProveedorIaException(
                mensaje: "Respuesta vacía del proveedor {$this->nombre()}.",
                categoria: ErrorProveedorIaException::CATEGORIA_RECUPERABLE,
                proveedor: $this->nombre(),
                codigoError: 'respuesta_vacia',
                httpStatus: $respuestaHttp->status(),
                modelo: $modeloSolicitado !== '' ? $modeloSolicitado : null,
            );
        }

        $modeloRespuesta = is_string($datos['model'] ?? null) && trim($datos['model']) !== ''
            ? trim($datos['model'])
            : $modeloSolicitado;

        $usage = is_array($datos['usage'] ?? null) ? $datos['usage'] : [];
        $tokensEntrada = isset($usage['prompt_tokens']) && is_numeric($usage['prompt_tokens'])
            ? max(0, (int) $usage['prompt_tokens'])
            : null;
        $tokensSalida = isset($usage['completion_tokens']) && is_numeric($usage['completion_tokens'])
            ? max(0, (int) $usage['completion_tokens'])
            : null;
        $tokensTotal = isset($usage['total_tokens']) && is_numeric($usage['total_tokens'])
            ? max(0, (int) $usage['total_tokens'])
            : null;

        if ($tokensTotal === null && $tokensEntrada !== null && $tokensSalida !== null) {
            $tokensTotal = $tokensEntrada + $tokensSalida;
        }

        $costoProveedor = $usage['cost'] ?? $datos['cost'] ?? null;

        if ($costoProveedor !== null && is_numeric($costoProveedor) && (float) $costoProveedor >= 0) {
            $costoUsd = (float) $costoProveedor;
            $fuentePrecio = IaConsumo::FUENTE_PROVEEDOR_REAL;
        } else {
            $estimacion = $this->observabilidad->calcularCostoEstimado(
                $modeloRespuesta,
                $tokensEntrada,
                $tokensSalida
            );

            if (
                $estimacion['fuente_precio'] === IaConsumo::FUENTE_NO_DISPONIBLE
                && $modeloRespuesta !== $modeloSolicitado
            ) {
                $estimacion = $this->observabilidad->calcularCostoEstimado(
                    $modeloSolicitado,
                    $tokensEntrada,
                    $tokensSalida
                );
            }

            $costoUsd = $estimacion['costo_usd'];
            $fuentePrecio = $estimacion['fuente_precio'];
        }

        $uso = new UsoIa(
            tokensEntrada: $tokensEntrada,
            tokensSalida: $tokensSalida,
            tokensTotal: $tokensTotal,
            costoUsd: $costoUsd,
            moneda: 'USD',
            fuentePrecio: $fuentePrecio,
        );

        return new RespuestaIa(
            contenido: $contenido,
            proveedor: $this->nombre(),
            modelo: $modeloRespuesta,
            uso: $uso,
            latenciaMs: $latenciaMs,
            llamadasHerramientas: $llamadasHerramientas,
            finishReason: $finishReason,
            esFallback: false,
            intentos: [
                [
                    'proveedor' => $this->nombre(),
                    'modelo' => $modeloRespuesta,
                    'estado' => IaConsumo::ESTADO_EXITOSO,
                    'http_status' => $respuestaHttp->status(),
                    'latencia_ms' => $latenciaMs,
                ],
            ],
        );
    }

    /**
     * @return array<int, LlamadaHerramientaIa>
     */
    private function parsearLlamadasHerramientas(mixed $rawToolCalls): array
    {
        if (! is_array($rawToolCalls)) {
            return [];
        }

        $llamadas = [];

        foreach ($rawToolCalls as $item) {
            if (! is_array($item)) {
                continue;
            }

            $funcion = is_array($item['function'] ?? null) ? $item['function'] : [];
            $nombre = trim((string) ($funcion['name'] ?? $item['name'] ?? ''));

            if ($nombre === '') {
                continue;
            }

            $id = (string) ($item['id'] ?? '');
            $rawArgs = $funcion['arguments'] ?? $item['arguments'] ?? [];
            $argumentos = $this->decodificarArgumentos($rawArgs);

            $llamadas[] = new LlamadaHerramientaIa(
                id: $id,
                nombre: $nombre,
                argumentos: $argumentos,
            );
        }

        return $llamadas;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodificarArgumentos(mixed $rawArgs): array
    {
        if (is_array($rawArgs)) {
            return $rawArgs;
        }

        if (! is_string($rawArgs) || trim($rawArgs) === '') {
            return [];
        }

        $decodificado = json_decode($rawArgs, true);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decodificado)) {
            return [];
        }

        return $decodificado;
    }

    private function contieneBloqueDsml(string $texto): bool
    {
        return preg_match('/<[\|｜]{1,2}\s*DSML\s*[\|｜]{1,2}/iu', $texto) === 1;
    }

    /**
     * Rescata llamadas a herramientas cuando DeepSeek las emite en formato textual DSML
     * en lugar del arreglo estándar tool_calls.
     *
     * @return array<int, LlamadaHerramientaIa>
     */
    private function extraerLlamadasDesdeDsml(string $texto): array
    {
        $patronInvoke = '/<[\|｜]{1,2}\s*DSML\s*[\|｜]{1,2}\s*invoke\s+name="([^"]+)"\s*>(.*?)<\/[\|｜]{1,2}\s*DSML\s*[\|｜]{1,2}\s*invoke\s*>/isu';

        if (preg_match_all($patronInvoke, $texto, $coincidencias, PREG_SET_ORDER) < 1) {
            return [];
        }

        $patronParam = '/<[\|｜]{1,2}\s*DSML\s*[\|｜]{1,2}\s*parameter\s+name="([^"]+)"(?:\s+string="(true|false)")?\s*>(.*?)<\/[\|｜]{1,2}\s*DSML\s*[\|｜]{1,2}\s*parameter\s*>/isu';
        $llamadas = [];

        foreach ($coincidencias as $bloque) {
            $nombre = trim($bloque[1]);

            if ($nombre === '') {
                continue;
            }

            $cuerpo = $bloque[2];
            $argumentos = [];

            if (preg_match_all($patronParam, $cuerpo, $params, PREG_SET_ORDER) > 0) {
                foreach ($params as $param) {
                    $clave = trim($param[1]);

                    if ($clave === '') {
                        continue;
                    }

                    $esString = strtolower($param[2]) !== 'false';
                    $valorBruto = $param[3];

                    if (! $esString) {
                        $decodificado = json_decode(trim($valorBruto), true);
                        $argumentos[$clave] = json_last_error() === JSON_ERROR_NONE
                            ? $decodificado
                            : trim($valorBruto);
                    } else {
                        $argumentos[$clave] = $valorBruto;
                    }
                }
            }

            $llamadas[] = new LlamadaHerramientaIa(
                id: '',
                nombre: $nombre,
                argumentos: $argumentos,
            );
        }

        return $llamadas;
    }

    private function limpiarBloquesDsml(string $texto): string
    {
        $sinBloques = preg_replace(
            '/<[\|｜]{1,2}\s*DSML\s*[\|｜]{1,2}\s*(?:function_)?calls\b[^>]*>[\s\S]*?<\/[\|｜]{1,2}\s*DSML\s*[\|｜]{1,2}\s*(?:function_)?calls\s*>/iu',
            '',
            $texto
        ) ?? $texto;

        $sinRestos = preg_replace(
            '/<[\|｜]{1,2}\s*DSML\s*[\|｜]{1,2}[\s\S]*$/iu',
            '',
            $sinBloques
        ) ?? $sinBloques;

        return trim($sinRestos);
    }

    private function sanearTextoConClave(string $texto, string $apiKey): string
    {
        $limpio = $apiKey !== ''
            ? str_replace($apiKey, '[API_KEY_REDACTADA]', $texto)
            : $texto;

        $limpio = preg_replace(
            '/\bAuthorization\s*[:=]\s*["\']?[^\r\n"\',;&]+["\']?/i',
            'Authorization: [REDACTADO]',
            $limpio
        ) ?? $limpio;

        return ErrorProveedorIaException::sanearMensaje($limpio);
    }
}
