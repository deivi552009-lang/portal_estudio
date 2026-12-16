<?php

namespace Tests\Feature\Ia;

use App\Models\IaConsumo;
use App\Services\Ia\DTOs\MensajeIa;
use App\Services\Ia\DTOs\SolicitudIa;
use App\Services\Ia\EnrutadorProveedorIaService;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;
use App\Services\Ia\Proveedores\OpenAiAdapter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenAiAdapterTest extends TestCase
{
    public function test_envia_solicitud_gpt_6_luna_con_max_completion_tokens_y_reasoning_effort_none_en_tool_calling(): void
    {
        Config::set('ia.proveedores.openai.api_key', 'sk-openai-prueba-secreta');
        Config::set('ia.proveedores.openai.base_url', 'https://api.openai.com/v1');
        Config::set('ia.proveedores.openai.modelo', 'gpt-6-luna');
        Config::set('ia.proveedores.openai.reasoning_effort', 'medium');
        Config::set('ia.proveedores.openai.organization', 'org-portal-estudio');
        Config::set('ia.proveedores.openai.project', 'proj-portal-estudio');

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'id' => 'chatcmpl-test-1',
                'model' => 'gpt-6-luna-2026-11-01',
                'choices' => [
                    [
                        'index' => 0,
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [
                                [
                                    'id' => 'call_openai_1',
                                    'type' => 'function',
                                    'function' => [
                                        'name' => 'listar_grupos_docente',
                                        'arguments' => '{}',
                                    ],
                                ],
                            ],
                        ],
                        'finish_reason' => 'tool_calls',
                    ],
                ],
                'usage' => [
                    'prompt_tokens' => 1000,
                    'completion_tokens' => 200,
                    'total_tokens' => 1200,
                ],
            ], 200),
        ]);

        $adapter = app(OpenAiAdapter::class);
        $respuesta = $adapter->enviar(new SolicitudIa(
            mensajes: [new MensajeIa('user', 'Lista mis grupos')],
            modelo: 'gpt-6-luna',
            tipoOperacion: IaConsumo::OPERACION_CONSULTA_HERRAMIENTAS,
            herramientas: [
                [
                    'type' => 'function',
                    'function' => [
                        'name' => 'listar_grupos_docente',
                        'description' => 'Lista grupos del docente',
                        'parameters' => ['type' => 'object', 'properties' => []],
                    ],
                ],
            ],
            temperatura: 0.2,
            maxTokens: 1024,
        ));

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->url() === 'https://api.openai.com/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer sk-openai-prueba-secreta')
                && $request->hasHeader('OpenAI-Organization', 'org-portal-estudio')
                && $request->hasHeader('OpenAI-Project', 'proj-portal-estudio')
                && ($body['model'] ?? null) === 'gpt-6-luna'
                && ! array_key_exists('max_tokens', $body)
                && ($body['max_completion_tokens'] ?? null) === 1024
                && ($body['reasoning_effort'] ?? null) === 'none'
                && ($body['temperature'] ?? null) === 0.2;
        });

        $this->assertSame('openai', $respuesta->proveedor);
        $this->assertSame('gpt-6-luna-2026-11-01', $respuesta->modelo);
        $this->assertCount(1, $respuesta->llamadasHerramientas);
        $this->assertSame('listar_grupos_docente', $respuesta->llamadasHerramientas[0]->nombre);
        // Tarifa local de gpt-6-luna ($0.10/1M entrada + $0.50/1M salida): 1000*0.10/1M + 200*0.50/1M = 0.000200
        $this->assertSame(IaConsumo::FUENTE_ESTIMADO_LOCAL, $respuesta->uso->fuentePrecio);
        $this->assertEqualsWithDelta(0.0002, (float) $respuesta->uso->costoUsd, 0.000001);
    }

    public function test_sin_herramientas_respeta_reasoning_effort_y_omite_temperature_cuando_razona(): void
    {
        Config::set('ia.proveedores.openai.api_key', 'sk-openai-prueba-2');
        Config::set('ia.proveedores.openai.base_url', 'https://api.openai.com/v1');
        Config::set('ia.proveedores.openai.modelo', 'gpt-6-luna');
        Config::set('ia.proveedores.openai.reasoning_effort', 'low');

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-6-luna',
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Respuesta razonada de prueba.',
                        ],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => [
                    'prompt_tokens' => 500,
                    'completion_tokens' => 100,
                    'total_tokens' => 600,
                ],
            ], 200),
        ]);

        $adapter = app(OpenAiAdapter::class);
        $respuesta = $adapter->enviar(new SolicitudIa(
            mensajes: [new MensajeIa('user', 'Explica normalización')],
            modelo: 'gpt-6-luna',
            tipoOperacion: IaConsumo::OPERACION_CHAT_SIMPLE,
            temperatura: 0.7,
            maxTokens: 800,
        ));

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return ($body['reasoning_effort'] ?? null) === 'low'
                && ($body['max_completion_tokens'] ?? null) === 800
                && ! array_key_exists('temperature', $body);
        });

        $this->assertSame('Respuesta razonada de prueba.', $respuesta->contenido);
    }

    public function test_enrutador_usa_openai_como_principal_y_respalda_con_deepseek_si_falla(): void
    {
        Config::set('ia.proveedor_principal', 'openai');
        Config::set('ia.cadena_fallback', ['deepseek']);
        Config::set('ia.proveedores.openai.api_key', 'sk-openai-principal');
        Config::set('ia.proveedores.openai.base_url', 'https://api.openai.com/v1');
        Config::set('ia.proveedores.openai.modelo', 'gpt-6-luna');
        Config::set('ia.proveedores.deepseek.api_key', 'sk-deepseek-respaldo');
        Config::set('ia.proveedores.deepseek.base_url', 'https://api.deepseek.com');
        Config::set('ia.proveedores.deepseek.modelo', 'deepseek-chat');

        $enrutador = app(EnrutadorProveedorIaService::class);
        $ruta = $enrutador->resolverRutaParaOperacion(IaConsumo::OPERACION_CHAT_SIMPLE);

        $this->assertSame('openai', $ruta['proveedor']);
        $this->assertSame('gpt-6-luna', $ruta['modelo']);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'error' => ['message' => 'Rate limit exceeded'],
            ], 429),
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Respondido por respaldo DeepSeek.',
                        ],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => [
                    'prompt_tokens' => 40,
                    'completion_tokens' => 20,
                    'total_tokens' => 60,
                ],
            ], 200),
        ]);

        $respuesta = $enrutador->enviar(new SolicitudIa(
            mensajes: [new MensajeIa('user', 'Hola')],
            modelo: '',
            tipoOperacion: IaConsumo::OPERACION_CHAT_SIMPLE,
        ));

        $this->assertTrue($respuesta->esFallback);
        $this->assertSame('deepseek', $respuesta->proveedor);
        $this->assertSame('Respondido por respaldo DeepSeek.', $respuesta->contenido);
    }

    public function test_error_openai_no_filtra_api_key(): void
    {
        $claveSecreta = 'sk-openai-super-secreta-99999';
        Config::set('ia.proveedores.openai.api_key', $claveSecreta);
        Config::set('ia.proveedores.openai.base_url', 'https://api.openai.com/v1');
        Config::set('ia.proveedores.openai.modelo', 'gpt-6-luna');

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'error' => [
                    'message' => "Incorrect API key provided: {$claveSecreta}",
                ],
            ], 401),
        ]);

        $adapter = app(OpenAiAdapter::class);

        try {
            $adapter->enviar(new SolicitudIa(
                mensajes: [new MensajeIa('user', 'Hola')],
                modelo: 'gpt-6-luna',
            ));
            $this->fail('Se esperaba ErrorProveedorIaException por 401.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame('autenticacion_invalida', $e->codigoError);
            $this->assertStringNotContainsString($claveSecreta, $e->getMessage());
        }
    }
}
