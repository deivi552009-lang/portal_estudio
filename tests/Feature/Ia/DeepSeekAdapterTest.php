<?php

namespace Tests\Feature\Ia;

use App\Models\IaConsumo;
use App\Services\Ia\Contratos\ProveedorIaInterface;
use App\Services\Ia\DTOs\LlamadaHerramientaIa;
use App\Services\Ia\DTOs\MensajeIa;
use App\Services\Ia\DTOs\SolicitudIa;
use App\Services\Ia\EnrutadorProveedorIaService;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;
use App\Services\Ia\Proveedores\DeepSeekAdapter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DeepSeekAdapterTest extends TestCase
{
    public function test_binding_resuelve_deepseek_adapter_y_expone_capacidades(): void
    {
        $proveedor = app(ProveedorIaInterface::class);

        $this->assertInstanceOf(EnrutadorProveedorIaService::class, $proveedor);
        $this->assertSame('deepseek', $proveedor->nombre());
        $this->assertTrue($proveedor->soportaHerramientas());

        $adaptadorDirecto = app(DeepSeekAdapter::class);
        $this->assertInstanceOf(DeepSeekAdapter::class, $adaptadorDirecto);
        $this->assertSame('deepseek', $adaptadorDirecto->nombre());
        $this->assertTrue($adaptadorDirecto->soportaHerramientas());
    }

    public function test_envio_exitoso_con_estimacion_local_de_costo_y_cabeceras(): void
    {
        Config::set('ia.proveedores.deepseek.api_key', 'sk-deepseek-prueba-123');
        Config::set('ia.proveedores.deepseek.base_url', 'https://api.deepseek.com');
        Config::set('ia.proveedores.deepseek.timeout', 25);
        Config::set('ia.proveedores.deepseek.connect_timeout', 8);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'id' => 'chatcmpl-1',
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'index' => 0,
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Hola docente, tienes 3 grupos activos.',
                        ],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => [
                    'prompt_tokens' => 1000,
                    'completion_tokens' => 500,
                    'total_tokens' => 1500,
                ],
            ], 200),
        ]);

        $adapter = app(DeepSeekAdapter::class);

        $solicitud = new SolicitudIa(
            mensajes: [
                new MensajeIa(rol: MensajeIa::ROL_SYSTEM, contenido: 'Eres un asistente académico.'),
                new MensajeIa(
                    rol: 'assistant',
                    contenido: null,
                    toolCalls: [
                        new LlamadaHerramientaIa(
                            id: 'call_prev_1',
                            nombre: 'listar_grupos',
                            argumentos: ['anio' => 2026],
                        ),
                    ],
                ),
                new MensajeIa(
                    rol: 'tool',
                    contenido: '{"total":3}',
                    toolCallId: 'call_prev_1',
                ),
                new MensajeIa(rol: 'user', contenido: '¿Cuántos grupos tengo?'),
            ],
            modelo: 'deepseek-chat',
            herramientas: [
                [
                    'type' => 'function',
                    'function' => [
                        'name' => 'listar_grupos',
                        'description' => 'Lista grupos del docente',
                    ],
                ],
            ],
            temperatura: 0.3,
            maxTokens: 600,
        );

        $respuesta = $adapter->enviar($solicitud);

        Http::assertSent(function (Request $request): bool {
            $datos = $request->data();

            return $request->url() === 'https://api.deepseek.com/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer sk-deepseek-prueba-123')
                && $request->hasHeader('Accept', 'application/json')
                && $datos['model'] === 'deepseek-chat'
                && $datos['tool_choice'] === 'auto'
                && count($datos['tools']) === 1
                && $datos['temperature'] === 0.3
                && $datos['max_tokens'] === 600
                && $datos['messages'][1]['tool_calls'][0]['id'] === 'call_prev_1'
                && $datos['messages'][1]['tool_calls'][0]['function']['name'] === 'listar_grupos'
                && $datos['messages'][2]['tool_call_id'] === 'call_prev_1';
        });

        $this->assertSame('Hola docente, tienes 3 grupos activos.', $respuesta->contenido);
        $this->assertSame('deepseek', $respuesta->proveedor);
        $this->assertSame('deepseek-chat', $respuesta->modelo);
        $this->assertSame('stop', $respuesta->finishReason);
        $this->assertSame(1000, $respuesta->uso->tokensEntrada);
        $this->assertSame(500, $respuesta->uso->tokensSalida);
        $this->assertSame(1500, $respuesta->uso->tokensTotal);
        $this->assertSame(IaConsumo::FUENTE_ESTIMADO_LOCAL, $respuesta->uso->fuentePrecio);
        // (1000 / 1_000_000) * 0.27 + (500 / 1_000_000) * 1.10 = 0.00027 + 0.00055 = 0.00082
        $this->assertEqualsWithDelta(0.00082, $respuesta->uso->costoUsd, 0.000001);
        $this->assertGreaterThanOrEqual(0, $respuesta->latenciaMs);
        $this->assertCount(1, $respuesta->intentos);
        $this->assertSame(IaConsumo::ESTADO_EXITOSO, $respuesta->intentos[0]['estado']);
    }

    public function test_usa_costo_real_cuando_proveedor_lo_reporta_y_no_disponible_sin_tarifa(): void
    {
        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::sequence()
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => ['role' => 'assistant', 'content' => 'Con costo real'],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => [
                        'prompt_tokens' => 100,
                        'completion_tokens' => 50,
                        'total_tokens' => 150,
                        'cost' => 0.0045,
                    ],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'cost' => 0.0021,
                    'choices' => [
                        [
                            'message' => ['role' => 'assistant', 'content' => 'Con costo raíz'],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => [
                        'prompt_tokens' => 100,
                        'completion_tokens' => 50,
                        'total_tokens' => 150,
                    ],
                ], 200)
                ->push([
                    'model' => 'modelo-personalizado-sin-tarifa',
                    'choices' => [
                        [
                            'message' => ['role' => 'assistant', 'content' => 'Sin tarifa'],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => [
                        'prompt_tokens' => 100,
                        'completion_tokens' => 50,
                        'total_tokens' => 150,
                    ],
                ], 200),
        ]);

        $adapter = new DeepSeekAdapter(['api_key' => 'sk-override-test']);

        $conCostoReal = $adapter->enviar(new SolicitudIa(
            mensajes: [new MensajeIa(rol: 'user', contenido: 'Uno')],
            modelo: 'deepseek-chat',
        ));

        $this->assertSame(IaConsumo::FUENTE_PROVEEDOR_REAL, $conCostoReal->uso->fuentePrecio);
        $this->assertEqualsWithDelta(0.0045, $conCostoReal->uso->costoUsd, 0.000001);

        $conCostoRaiz = $adapter->enviar(new SolicitudIa(
            mensajes: [new MensajeIa(rol: 'user', contenido: 'Uno bis')],
            modelo: 'deepseek-chat',
        ));

        $this->assertSame(IaConsumo::FUENTE_PROVEEDOR_REAL, $conCostoRaiz->uso->fuentePrecio);
        $this->assertEqualsWithDelta(0.0021, $conCostoRaiz->uso->costoUsd, 0.000001);

        $sinTarifa = $adapter->enviar(new SolicitudIa(
            mensajes: [new MensajeIa(rol: 'user', contenido: 'Dos')],
            modelo: 'modelo-personalizado-sin-tarifa',
        ));

        $this->assertSame(IaConsumo::FUENTE_NO_DISPONIBLE, $sinTarifa->uso->fuentePrecio);
        $this->assertNull($sinTarifa->uso->costoUsd);
    }

    public function test_parsea_tool_calls_y_maneja_argumentos_json_invalidos_de_forma_segura(): void
    {
        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [
                                [
                                    'id' => 'call_valid',
                                    'type' => 'function',
                                    'function' => [
                                        'name' => 'consultar_notas',
                                        'arguments' => '{"grupo_id":14,"incluir_pendientes":true}',
                                    ],
                                ],
                                [
                                    'id' => 'call_corrupt',
                                    'type' => 'function',
                                    'function' => [
                                        'name' => 'consultar_asistencia',
                                        'arguments' => '{json-corrupto',
                                    ],
                                ],
                            ],
                        ],
                        'finish_reason' => 'tool_calls',
                    ],
                ],
                'usage' => [
                    'prompt_tokens' => 80,
                    'completion_tokens' => 40,
                    'total_tokens' => 120,
                ],
            ], 200),
        ]);

        $adapter = new DeepSeekAdapter(['api_key' => 'sk-tools-test']);

        $respuesta = $adapter->enviar(new SolicitudIa(
            mensajes: [new MensajeIa(rol: 'user', contenido: 'Revisa notas y asistencia')],
            modelo: 'deepseek-chat',
        ));

        $this->assertNull($respuesta->contenido);
        $this->assertSame('tool_calls', $respuesta->finishReason);
        $this->assertCount(2, $respuesta->llamadasHerramientas);

        $this->assertSame('call_valid', $respuesta->llamadasHerramientas[0]->id);
        $this->assertSame('consultar_notas', $respuesta->llamadasHerramientas[0]->nombre);
        $this->assertSame(['grupo_id' => 14, 'incluir_pendientes' => true], $respuesta->llamadasHerramientas[0]->argumentos);

        $this->assertSame('call_corrupt', $respuesta->llamadasHerramientas[1]->id);
        $this->assertSame('consultar_asistencia', $respuesta->llamadasHerramientas[1]->nombre);
        $this->assertSame([], $respuesta->llamadasHerramientas[1]->argumentos);
    }

    public function test_lanza_excepcion_sin_enviar_http_cuando_falta_api_key(): void
    {
        Config::set('ia.proveedores.deepseek.api_key', '');
        Http::fake();

        $adapter = app(DeepSeekAdapter::class);

        try {
            $adapter->enviar(new SolicitudIa(
                mensajes: [new MensajeIa(rol: 'user', contenido: 'Hola')],
                modelo: 'deepseek-chat',
            ));
            $this->fail('Se esperaba ErrorProveedorIaException por api_key faltante.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame(ErrorProveedorIaException::CATEGORIA_DEFINITIVO, $e->categoria);
            $this->assertSame('api_key_faltante', $e->codigoError);
            $this->assertSame('deepseek', $e->proveedor);
            $this->assertSame('deepseek-chat', $e->modelo);
        }

        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>|string  $cuerpo
     */
    #[DataProvider('proveedorErroresHttpProvider')]
    public function test_clasifica_respuestas_http_no_exitosas(
        int $status,
        array|string $cuerpo,
        string $categoriaEsperada,
        string $codigoEsperado
    ): void {
        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response($cuerpo, $status),
        ]);

        $adapter = new DeepSeekAdapter(['api_key' => 'sk-test-clasificacion']);

        try {
            $adapter->enviar(new SolicitudIa(
                mensajes: [new MensajeIa(rol: 'user', contenido: 'Prueba error')],
                modelo: 'deepseek-chat',
            ));
            $this->fail("Se esperaba ErrorProveedorIaException para HTTP {$status}.");
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame($categoriaEsperada, $e->categoria);
            $this->assertSame($codigoEsperado, $e->codigoError);
            $this->assertSame($status, $e->httpStatus);
            $this->assertSame('deepseek', $e->proveedor);
            $this->assertSame('deepseek-chat', $e->modelo);
        }
    }

    /**
     * @return array<string, array{0: int, 1: array<string, mixed>|string, 2: string, 3: string}>
     */
    public static function proveedorErroresHttpProvider(): array
    {
        return [
            '401 autenticacion' => [
                401,
                ['error' => ['message' => 'Invalid API key']],
                ErrorProveedorIaException::CATEGORIA_DEFINITIVO,
                'autenticacion_invalida',
            ],
            '403 prohibido' => [
                403,
                ['error' => ['message' => 'Forbidden']],
                ErrorProveedorIaException::CATEGORIA_DEFINITIVO,
                'autenticacion_invalida',
            ],
            '402 saldo agotado' => [
                402,
                ['error' => ['message' => 'Payment Required']],
                ErrorProveedorIaException::CATEGORIA_SALDO_AGOTADO,
                'saldo_agotado',
            ],
            '400 insufficient_balance en cuerpo' => [
                400,
                ['error' => ['type' => 'insufficient_balance', 'message' => 'insufficient_balance']],
                ErrorProveedorIaException::CATEGORIA_SALDO_AGOTADO,
                'saldo_agotado',
            ],
            '429 insufficient_quota en cuerpo' => [
                429,
                ['error' => ['code' => 'insufficient_quota', 'message' => 'insufficient_quota']],
                ErrorProveedorIaException::CATEGORIA_SALDO_AGOTADO,
                'saldo_agotado',
            ],
            '400 quota_exceeded en cuerpo' => [
                400,
                'quota_exceeded for workspace',
                ErrorProveedorIaException::CATEGORIA_SALDO_AGOTADO,
                'saldo_agotado',
            ],
            '429 rate limit' => [
                429,
                ['error' => ['message' => 'Too many requests']],
                ErrorProveedorIaException::CATEGORIA_RECUPERABLE,
                'rate_limit',
            ],
            '500 error servidor' => [
                500,
                ['error' => ['message' => 'Internal server error']],
                ErrorProveedorIaException::CATEGORIA_RECUPERABLE,
                'error_servidor',
            ],
            '502 error servidor' => [
                502,
                ['error' => ['message' => 'Bad gateway']],
                ErrorProveedorIaException::CATEGORIA_RECUPERABLE,
                'error_servidor',
            ],
            '503 error servidor' => [
                503,
                ['error' => ['message' => 'Service unavailable']],
                ErrorProveedorIaException::CATEGORIA_RECUPERABLE,
                'error_servidor',
            ],
            '504 error servidor' => [
                504,
                ['error' => ['message' => 'Gateway timeout']],
                ErrorProveedorIaException::CATEGORIA_RECUPERABLE,
                'error_servidor',
            ],
            '404 modelo no encontrado' => [
                404,
                ['error' => ['message' => 'Model not found']],
                ErrorProveedorIaException::CATEGORIA_DEFINITIVO,
                'modelo_no_encontrado',
            ],
            '400 solicitud invalida' => [
                400,
                ['error' => ['message' => 'Invalid parameter max_tokens']],
                ErrorProveedorIaException::CATEGORIA_DEFINITIVO,
                'solicitud_invalida',
            ],
        ];
    }

    public function test_captura_connection_exception_como_recuperable_y_redacta_secretos(): void
    {
        $claveSecreta = 'clave-secreta-personalizada-xyz';

        Http::fake([
            'https://api.deepseek.com/chat/completions' => static function () use ($claveSecreta): never {
                throw new ConnectionException(
                    "cURL timeout enviando Authorization: Bearer {$claveSecreta} y sk-otrotoken9999"
                );
            },
        ]);

        $adapter = new DeepSeekAdapter(['api_key' => $claveSecreta]);

        try {
            $adapter->enviar(new SolicitudIa(
                mensajes: [new MensajeIa(rol: 'user', contenido: 'Hola')],
                modelo: 'deepseek-chat',
            ));
            $this->fail('Se esperaba ErrorProveedorIaException ante ConnectionException.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame(ErrorProveedorIaException::CATEGORIA_RECUPERABLE, $e->categoria);
            $this->assertSame('timeout_o_conexion', $e->codigoError);
            $this->assertSame('deepseek', $e->proveedor);
            $this->assertSame('deepseek-chat', $e->modelo);
            $this->assertStringNotContainsString($claveSecreta, $e->getMessage());
            $this->assertStringNotContainsString('sk-otrotoken9999', $e->getMessage());
        }
    }

    public function test_redacta_api_key_y_cabecera_authorization_en_error_http(): void
    {
        $claveSecreta = 'mi-token-sin-prefijo-987654';

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'error' => [
                    'message' => "Auth fallida con {$claveSecreta}, sk-oculto1234 y Authorization: Bearer jwt_secreto_111",
                ],
            ], 401),
        ]);

        $adapter = new DeepSeekAdapter(['api_key' => $claveSecreta]);

        try {
            $adapter->enviar(new SolicitudIa(
                mensajes: [new MensajeIa(rol: 'user', contenido: 'Hola')],
                modelo: 'deepseek-chat',
            ));
            $this->fail('Se esperaba ErrorProveedorIaException.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame(ErrorProveedorIaException::CATEGORIA_DEFINITIVO, $e->categoria);
            $this->assertSame('autenticacion_invalida', $e->codigoError);
            $this->assertStringNotContainsString($claveSecreta, $e->getMessage());
            $this->assertStringNotContainsString('sk-oculto1234', $e->getMessage());
            $this->assertStringNotContainsString('jwt_secreto_111', $e->getMessage());
        }
    }

    public function test_rechaza_respuesta_http_200_vacia_sin_contenido_ni_tool_calls(): void
    {
        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => null],
                        'finish_reason' => 'stop',
                    ],
                ],
            ], 200),
        ]);

        $adapter = new DeepSeekAdapter(['api_key' => 'sk-vacia-test']);

        try {
            $adapter->enviar(new SolicitudIa(
                mensajes: [new MensajeIa(rol: 'user', contenido: 'Hola')],
                modelo: 'deepseek-chat',
            ));
            $this->fail('Debió lanzar ErrorProveedorIaException por respuesta vacía.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame(ErrorProveedorIaException::CATEGORIA_RECUPERABLE, $e->categoria);
            $this->assertSame('respuesta_vacia', $e->codigoError);
            $this->assertSame(200, $e->httpStatus);
        }
    }
}
