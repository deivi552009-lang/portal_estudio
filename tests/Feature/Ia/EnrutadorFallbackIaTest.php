<?php

namespace Tests\Feature\Ia;

use App\Models\Docente;
use App\Models\IaAccionPendiente;
use App\Models\IaConsumo;
use App\Models\IaConversacion;
use App\Models\IaMensaje;
use App\Models\Role;
use App\Models\User;
use App\Services\Ia\AsistenteOrquestadorService;
use App\Services\Ia\Contratos\ProveedorIaInterface;
use App\Services\Ia\DTOs\MensajeIa;
use App\Services\Ia\DTOs\RespuestaIa;
use App\Services\Ia\DTOs\SolicitudIa;
use App\Services\Ia\DTOs\UsoIa;
use App\Services\Ia\EnrutadorProveedorIaService;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;
use App\Services\Ia\Herramientas\EjecutorHerramientasIa;
use App\Services\Ia\Herramientas\HerramientaIaInterface;
use App\Services\Ia\Herramientas\RegistroHerramientasIa;
use App\Services\Ia\ObservabilidadLimitesIaService;
use App\Services\Ia\Proveedores\OpenRouterAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EnrutadorFallbackIaTest extends TestCase
{
    use RefreshDatabase;

    private Docente $docente;

    protected function setUp(): void
    {
        parent::setUp();

        $rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $user = User::factory()->create([
            'name' => 'Docente MultiProveedor',
            'role_id' => $rolDocente->id,
        ]);
        $this->docente = Docente::create(['user_id' => $user->id]);

        Config::set('ia.habilitado', true);
        Config::set('ia.proveedor_principal', 'deepseek');
        Config::set('ia.cadena_fallback', []);
        Config::set('ia.rutas_por_operacion', []);
        Config::set('ia.reintentos.max_intentos_totales', 4);
        Config::set('ia.proveedores.deepseek.api_key', 'sk-deepseek-fase5-test');
        Config::set('ia.proveedores.deepseek.modelo', 'deepseek-chat');
        Config::set('ia.proveedores.deepseek.modelos_fallback', []);
        Config::set('ia.proveedores.openrouter.api_key', 'sk-openrouter-fase5-test');
        Config::set('ia.proveedores.openrouter.modelo', 'deepseek/deepseek-chat');
        Config::set('ia.proveedores.openrouter.modelos_fallback', []);
        Config::set('ia.proveedores.openrouter.usar_fallback_nativo', false);
        Config::set('ia.presupuesto_temporal.habilitado', true);
        Config::set('ia.presupuesto_temporal.limite_usd', 10.0);
    }

    public function test_cambio_de_proveedor_principal_por_configuracion_sin_tocar_servicios(): void
    {
        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'model' => 'openai/gpt-4o-mini',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Respuesta desde OpenRouter'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 25, 'total_tokens' => 75, 'cost' => 0.0005],
            ], 200),
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Respuesta desde DeepSeek'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 25, 'total_tokens' => 75],
            ], 200),
        ]);

        Config::set('ia.proveedor_principal', 'openrouter');
        Config::set('ia.proveedores.openrouter.modelo', 'openai/gpt-4o-mini');

        $proveedor = app(ProveedorIaInterface::class);
        $this->assertInstanceOf(EnrutadorProveedorIaService::class, $proveedor);
        $this->assertSame('openrouter', $proveedor->nombre());

        $orquestador = app(AsistenteOrquestadorService::class);
        $resOpenRouter = $orquestador->enviarMensaje($this->docente, 'Hola usando OpenRouter');

        $this->assertSame('Respuesta desde OpenRouter', $resOpenRouter['mensaje_asistente']->contenido);
        $this->assertSame('openrouter', $resOpenRouter['respuesta']->proveedor);
        $this->assertSame('openai/gpt-4o-mini', $resOpenRouter['respuesta']->modelo);

        // Cambio de vuelta a DeepSeek únicamente mediante config('ia')
        Config::set('ia.proveedor_principal', 'deepseek');
        $this->assertSame('deepseek', $proveedor->nombre());

        $resDeepSeek = $orquestador->enviarMensaje($this->docente, 'Hola usando DeepSeek');

        $this->assertSame('Respuesta desde DeepSeek', $resDeepSeek['mensaje_asistente']->contenido);
        $this->assertSame('deepseek', $resDeepSeek['respuesta']->proveedor);
        $this->assertSame('deepseek-chat', $resDeepSeek['respuesta']->modelo);

        $consumos = IaConsumo::orderBy('id')->get();
        $this->assertCount(2, $consumos);
        $this->assertSame('openrouter', $consumos[0]->proveedor);
        $this->assertSame('deepseek', $consumos[1]->proveedor);

        $peticiones = Http::recorded();
        $this->assertCount(2, $peticiones);
        $this->assertSame('https://openrouter.ai/api/v1/chat/completions', $peticiones[0][0]->url());
        $this->assertSame('openai/gpt-4o-mini', $peticiones[0][0]->data()['model']);
        $this->assertSame('https://api.deepseek.com/chat/completions', $peticiones[1][0]->url());
        $this->assertSame('deepseek-chat', $peticiones[1][0]->data()['model']);
    }

    public function test_openrouter_adapter_envia_cabeceras_payload_models_nativo_y_costo_real(): void
    {
        Config::set('ia.proveedores.openrouter.referer', 'https://portal-estudio.edu.co');
        Config::set('ia.proveedores.openrouter.titulo', 'Portal Estudio Docente');
        Config::set('ia.proveedores.openrouter.modelos_fallback', [
            'google/gemini-2.5-flash',
            'deepseek/deepseek-chat',
            'meta-llama/llama-3.3-70b-instruct',
        ]);
        Config::set('ia.proveedores.openrouter.usar_fallback_nativo', true);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::sequence()
                ->push([
                    'model' => 'google/gemini-2.5-flash',
                    'choices' => [
                        [
                            'message' => ['role' => 'assistant', 'content' => 'Ok nativo'],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => [
                        'prompt_tokens' => 120,
                        'completion_tokens' => 60,
                        'total_tokens' => 180,
                        'cost' => 0.001234,
                    ],
                ], 200)
                ->push([
                    'model' => 'deepseek/deepseek-chat',
                    'choices' => [
                        [
                            'message' => ['role' => 'assistant', 'content' => 'Ok sin nativo'],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => [
                        'prompt_tokens' => 40,
                        'completion_tokens' => 20,
                        'total_tokens' => 60,
                    ],
                ], 200)
                ->push([
                    'model' => 'anthropic/claude-3.5-sonnet',
                    'cost' => 0.00075,
                    'choices' => [
                        [
                            'message' => ['role' => 'assistant', 'content' => 'Ok modelos_fallback_nativos'],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => [
                        'prompt_tokens' => 50,
                        'completion_tokens' => 25,
                        'total_tokens' => 75,
                    ],
                ], 200),
        ]);

        $adapter = app(OpenRouterAdapter::class);
        $this->assertSame('openrouter', $adapter->nombre());
        $this->assertTrue($adapter->soportaHerramientas());

        $respuestaNativa = $adapter->enviar(new SolicitudIa(
            mensajes: [new MensajeIa(rol: IaMensaje::ROL_USER, contenido: 'Prueba OpenRouter')],
            modelo: 'deepseek/deepseek-chat',
        ));

        $this->assertSame('openrouter', $respuestaNativa->proveedor);
        $this->assertSame('google/gemini-2.5-flash', $respuestaNativa->modelo);
        $this->assertSame(IaConsumo::FUENTE_PROVEEDOR_REAL, $respuestaNativa->uso->fuentePrecio);
        $this->assertEqualsWithDelta(0.001234, $respuestaNativa->uso->costoUsd, 0.000001);

        // Con usar_fallback_nativo = false no envía 'models' salvo que modelos_fallback_nativos esté presente
        $adapterSinNativo = new OpenRouterAdapter([
            'api_key' => 'sk-or-override',
            'referer' => '',
            'titulo' => '',
            'usar_fallback_nativo' => false,
            'modelos_fallback' => ['google/gemini-2.5-flash'],
        ]);

        $adapterSinNativo->enviar(new SolicitudIa(
            mensajes: [new MensajeIa(rol: IaMensaje::ROL_USER, contenido: 'Sin fallback nativo')],
            modelo: 'deepseek/deepseek-chat',
        ));

        $adapterNativosDirecto = new OpenRouterAdapter([
            'api_key' => 'sk-or-nativos-directo',
            'usar_fallback_nativo' => false,
            'modelos_fallback_nativos' => ['anthropic/claude-3.5-sonnet'],
        ]);

        $respuestaNativosDirecto = $adapterNativosDirecto->enviar(new SolicitudIa(
            mensajes: [new MensajeIa(rol: IaMensaje::ROL_USER, contenido: 'Con modelos_fallback_nativos')],
            modelo: 'openai/gpt-4o-mini',
        ));

        $this->assertSame(IaConsumo::FUENTE_PROVEEDOR_REAL, $respuestaNativosDirecto->uso->fuentePrecio);
        $this->assertEqualsWithDelta(0.00075, $respuestaNativosDirecto->uso->costoUsd, 0.000001);

        $peticiones = Http::recorded();
        $this->assertCount(3, $peticiones);

        /** @var Request $reqNativa */
        $reqNativa = $peticiones[0][0];
        $this->assertSame('https://openrouter.ai/api/v1/chat/completions', $reqNativa->url());
        $this->assertTrue($reqNativa->hasHeader('Authorization', 'Bearer sk-openrouter-fase5-test'));
        $this->assertTrue($reqNativa->hasHeader('HTTP-Referer', 'https://portal-estudio.edu.co'));
        $this->assertTrue($reqNativa->hasHeader('X-Title', 'Portal Estudio Docente'));
        $this->assertSame([
            'deepseek/deepseek-chat',
            'google/gemini-2.5-flash',
            'meta-llama/llama-3.3-70b-instruct',
        ], $reqNativa->data()['models']);

        /** @var Request $reqSinNativo */
        $reqSinNativo = $peticiones[1][0];
        $this->assertTrue($reqSinNativo->hasHeader('Authorization', 'Bearer sk-or-override'));
        $this->assertFalse($reqSinNativo->hasHeader('HTTP-Referer'));
        $this->assertFalse($reqSinNativo->hasHeader('X-Title'));
        $this->assertArrayNotHasKey('models', $reqSinNativo->data());

        /** @var Request $reqNativosDirecto */
        $reqNativosDirecto = $peticiones[2][0];
        $this->assertSame([
            'openai/gpt-4o-mini',
            'anthropic/claude-3.5-sonnet',
        ], $reqNativosDirecto->data()['models']);
    }

    public function test_enrutamiento_por_tipo_operacion_rutas_por_operacion(): void
    {
        Config::set('ia.proveedor_principal', 'deepseek');
        Config::set('ia.rutas_por_operacion.calificacion_asistida', [
            'proveedor' => 'openrouter',
            'modelo' => 'anthropic/claude-3.5-sonnet',
        ]);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Chat simple desde DeepSeek'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 20, 'total_tokens' => 60],
            ], 200),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'model' => 'anthropic/claude-3.5-sonnet',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Rúbrica desde OpenRouter'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 80, 'completion_tokens' => 40, 'total_tokens' => 120, 'cost' => 0.0021],
            ], 200),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);

        $resChat = $orquestador->enviarMensaje(
            docente: $this->docente,
            mensajeUsuario: 'Resume la planeación de la semana',
            tipoOperacion: IaConsumo::OPERACION_CHAT_SIMPLE,
        );

        $resCalificacion = $orquestador->enviarMensaje(
            docente: $this->docente,
            mensajeUsuario: 'Sugiere valoración para esta respuesta abierta',
            tipoOperacion: IaConsumo::OPERACION_CALIFICACION_ASISTIDA,
        );

        $this->assertSame('deepseek', $resChat['respuesta']->proveedor);
        $this->assertSame('deepseek-chat', $resChat['respuesta']->modelo);
        $this->assertSame('openrouter', $resCalificacion['respuesta']->proveedor);
        $this->assertSame('anthropic/claude-3.5-sonnet', $resCalificacion['respuesta']->modelo);

        $consumos = IaConsumo::orderBy('id')->get();
        $this->assertCount(2, $consumos);

        $this->assertSame(IaConsumo::OPERACION_CHAT_SIMPLE, $consumos[0]->tipo_operacion);
        $this->assertSame('deepseek', $consumos[0]->proveedor);
        $this->assertSame('deepseek-chat', $consumos[0]->modelo);
        $this->assertFalse($consumos[0]->es_fallback);

        $this->assertSame(IaConsumo::OPERACION_CALIFICACION_ASISTIDA, $consumos[1]->tipo_operacion);
        $this->assertSame('openrouter', $consumos[1]->proveedor);
        $this->assertSame('anthropic/claude-3.5-sonnet', $consumos[1]->modelo);
        $this->assertFalse($consumos[1]->es_fallback);
    }

    public function test_fallback_nivel_1_intra_proveedor_ante_error_recuperable(): void
    {
        Config::set('ia.proveedor_principal', 'openrouter');
        Config::set('ia.proveedores.openrouter.modelo', 'openai/gpt-4o-mini');
        Config::set('ia.proveedores.openrouter.modelos_fallback', ['google/gemini-2.5-flash']);

        $intento = 0;

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => static function () use (&$intento) {
                $intento++;

                if ($intento === 1) {
                    return Http::response([
                        'error' => ['message' => 'Service temporarily unavailable'],
                    ], 503);
                }

                return Http::response([
                    'model' => 'google/gemini-2.5-flash',
                    'choices' => [
                        [
                            'message' => ['role' => 'assistant', 'content' => 'Respondido con modelo alternativo'],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 60, 'completion_tokens' => 30, 'total_tokens' => 90, 'cost' => 0.0003],
                ], 200);
            },
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);
        $resultado = $orquestador->enviarMensaje($this->docente, 'Prueba fallback nivel 1');

        $this->assertSame('openrouter', $resultado['respuesta']->proveedor);
        $this->assertSame('google/gemini-2.5-flash', $resultado['respuesta']->modelo);
        $this->assertTrue($resultado['respuesta']->esFallback);
        $this->assertCount(2, $resultado['respuesta']->intentos);

        $peticiones = Http::recorded();
        $this->assertCount(2, $peticiones);
        $this->assertSame('openai/gpt-4o-mini', $peticiones[0][0]->data()['model']);
        $this->assertSame('google/gemini-2.5-flash', $peticiones[1][0]->data()['model']);

        $consumo = IaConsumo::first();
        $this->assertNotNull($consumo);
        $this->assertSame(IaConsumo::ESTADO_EXITOSO, $consumo->estado);
        $this->assertTrue($consumo->es_fallback);
        $this->assertSame('openrouter', $consumo->proveedor);
        $this->assertSame('google/gemini-2.5-flash', $consumo->modelo);
        $this->assertCount(2, $consumo->intentos_json);
        $this->assertSame(IaConsumo::ESTADO_FALLIDO, $consumo->intentos_json[0]['estado']);
        $this->assertSame(503, $consumo->intentos_json[0]['http_status']);
        $this->assertSame(IaConsumo::ESTADO_EXITOSO, $consumo->intentos_json[1]['estado']);
        $this->assertSame(200, $consumo->intentos_json[1]['http_status']);
    }

    public function test_fallback_nivel_2_entre_proveedores_independientes_openrouter_a_deepseek(): void
    {
        Config::set('ia.proveedor_principal', 'openrouter');
        Config::set('ia.proveedores.openrouter.modelo', 'openai/gpt-4o-mini');
        Config::set('ia.proveedores.openrouter.modelos_fallback', ['google/gemini-2.5-flash']);
        Config::set('ia.cadena_fallback', ['deepseek']);

        $llamadasOpenRouter = 0;
        $modelosIntentadosOpenRouter = [];

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => static function (Request $request) use (&$llamadasOpenRouter, &$modelosIntentadosOpenRouter) {
                $llamadasOpenRouter++;
                $modelosIntentadosOpenRouter[] = $request->data()['model'] ?? null;

                if ($llamadasOpenRouter === 1) {
                    return Http::response(['error' => ['message' => 'Overloaded']], 503);
                }

                throw new ConnectionException('Read timeout contacting openrouter');
            },
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Resuelto por DeepSeek directo'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50, 'total_tokens' => 150],
            ], 200),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);
        $resultado = $orquestador->enviarMensaje($this->docente, 'Prueba fallback nivel 2');

        $this->assertSame('deepseek', $resultado['respuesta']->proveedor);
        $this->assertSame('deepseek-chat', $resultado['respuesta']->modelo);
        $this->assertTrue($resultado['respuesta']->esFallback);
        $this->assertSame(['openai/gpt-4o-mini', 'google/gemini-2.5-flash'], $modelosIntentadosOpenRouter);

        // Http::recorded registra las peticiones que devolvieron respuesta HTTP (503 de OpenRouter y 200 de DeepSeek)
        $peticiones = Http::recorded();
        $this->assertCount(2, $peticiones);
        $this->assertSame('openai/gpt-4o-mini', $peticiones[0][0]->data()['model']);
        $this->assertSame('deepseek-chat', $peticiones[1][0]->data()['model']);

        $consumo = IaConsumo::first();
        $this->assertNotNull($consumo);
        $this->assertSame(IaConsumo::ESTADO_EXITOSO, $consumo->estado);
        $this->assertSame('deepseek', $consumo->proveedor);
        $this->assertSame('deepseek-chat', $consumo->modelo);
        $this->assertTrue($consumo->es_fallback);
        $this->assertCount(3, $consumo->intentos_json);
        $this->assertSame('openrouter', $consumo->intentos_json[0]['proveedor']);
        $this->assertSame('error_servidor', $consumo->intentos_json[0]['codigo_error']);
        $this->assertSame('openrouter', $consumo->intentos_json[1]['proveedor']);
        $this->assertSame('timeout_o_conexion', $consumo->intentos_json[1]['codigo_error']);
        $this->assertSame('deepseek', $consumo->intentos_json[2]['proveedor']);
        $this->assertSame(IaConsumo::ESTADO_EXITOSO, $consumo->intentos_json[2]['estado']);
    }

    /**
     * @param  array<string, mixed>  $cuerpoError
     */
    #[DataProvider('proveedorSaldoAgotadoProvider')]
    public function test_saldo_agotado_salta_modelos_restantes_de_misma_cuenta_y_conmuta_a_proveedor_independiente(
        int $status,
        array $cuerpoError
    ): void {
        Config::set('ia.proveedor_principal', 'openrouter');
        Config::set('ia.proveedores.openrouter.modelo', 'openai/gpt-4o-mini');
        Config::set('ia.proveedores.openrouter.modelos_fallback', [
            'google/gemini-2.5-flash',
            'anthropic/claude-3.5-sonnet',
        ]);
        Config::set('ia.cadena_fallback', ['deepseek']);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response($cuerpoError, $status),
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Respondido por cuenta independiente DeepSeek'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 25, 'total_tokens' => 75],
            ], 200),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);
        $resultado = $orquestador->enviarMensaje($this->docente, 'Consulta con saldo agotado en OpenRouter');

        // Solo 2 peticiones HTTP: 1 a OpenRouter y 1 a DeepSeek (NO intenta otros modelos de OpenRouter)
        $peticiones = Http::recorded();
        $this->assertCount(2, $peticiones);
        $this->assertSame('https://openrouter.ai/api/v1/chat/completions', $peticiones[0][0]->url());
        $this->assertSame('https://api.deepseek.com/chat/completions', $peticiones[1][0]->url());

        $this->assertSame('deepseek', $resultado['respuesta']->proveedor);
        $this->assertTrue($resultado['respuesta']->esFallback);

        $consumo = IaConsumo::first();
        $this->assertNotNull($consumo);
        $this->assertSame('deepseek', $consumo->proveedor);
        $this->assertTrue($consumo->es_fallback);
        $this->assertCount(2, $consumo->intentos_json);
        $this->assertSame('saldo_agotado', $consumo->intentos_json[0]['codigo_error']);
        $this->assertSame(IaConsumo::ESTADO_EXITOSO, $consumo->intentos_json[1]['estado']);
    }

    /**
     * @param  array<string, mixed>  $cuerpoError
     */
    #[DataProvider('proveedorSaldoAgotadoProvider')]
    public function test_saldo_agotado_sin_proveedor_independiente_no_llama_otros_modelos_y_registra_fallo(
        int $status,
        array $cuerpoError
    ): void {
        Config::set('ia.proveedor_principal', 'openrouter');
        Config::set('ia.proveedores.openrouter.modelo', 'openai/gpt-4o-mini');
        Config::set('ia.proveedores.openrouter.modelos_fallback', [
            'google/gemini-2.5-flash',
            'anthropic/claude-3.5-sonnet',
        ]);
        Config::set('ia.cadena_fallback', []);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response($cuerpoError, $status),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);

        try {
            $orquestador->enviarMensaje($this->docente, 'Sin proveedor independiente');
            $this->fail('Debió lanzar ErrorProveedorIaException por saldo agotado.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame(ErrorProveedorIaException::CATEGORIA_SALDO_AGOTADO, $e->categoria);
            $this->assertSame('saldo_agotado', $e->codigoError);
            $this->assertSame('openrouter', $e->proveedor);
            $this->assertCount(1, $e->intentos);
        }

        // Verifica estrictamente 1 sola petición HTTP (no intentó los otros modelos de OpenRouter)
        $this->assertCount(1, Http::recorded());

        $consumo = IaConsumo::first();
        $this->assertNotNull($consumo);
        $this->assertSame(IaConsumo::ESTADO_FALLIDO, $consumo->estado);
        $this->assertSame('saldo_agotado', $consumo->error_codigo);
        $this->assertFalse($consumo->es_fallback);
        $this->assertCount(1, $consumo->intentos_json);
    }

    /**
     * @return array<string, array{0: int, 1: array<string, mixed>}>
     */
    public static function proveedorSaldoAgotadoProvider(): array
    {
        return [
            '402 payment required' => [
                402,
                ['error' => ['message' => 'Insufficient credits on OpenRouter']],
            ],
            '400 insufficient_balance' => [
                400,
                ['error' => ['type' => 'insufficient_balance', 'message' => 'insufficient_balance']],
            ],
            '429 quota_exceeded' => [
                429,
                ['error' => ['code' => 'quota_exceeded', 'message' => 'quota_exceeded']],
            ],
        ];
    }

    #[DataProvider('proveedorErroresDefinitivosProvider')]
    public function test_errores_definitivos_no_reintentan_ni_activan_fallback(int $status, string $codigoEsperado): void
    {
        Config::set('ia.proveedor_principal', 'openrouter');
        Config::set('ia.proveedores.openrouter.modelo', 'openai/gpt-4o-mini');
        Config::set('ia.proveedores.openrouter.modelos_fallback', ['google/gemini-2.5-flash']);
        Config::set('ia.cadena_fallback', ['deepseek']);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'error' => ['message' => "Error definitivo HTTP {$status}"],
            ], $status),
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'No debería ejecutarse'],
                        'finish_reason' => 'stop',
                    ],
                ],
            ], 200),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);

        try {
            $orquestador->enviarMensaje($this->docente, 'Prueba error definitivo');
            $this->fail("Debió fallar sin reintentos para HTTP {$status}.");
        } catch (ErrorProveedorIaException $e) {
            $this->assertTrue($e->esDefinitivo());
            $this->assertSame($codigoEsperado, $e->codigoError);
            $this->assertSame($status, $e->httpStatus);
            $this->assertCount(1, $e->intentos);
        }

        $this->assertCount(1, Http::recorded());

        $consumo = IaConsumo::first();
        $this->assertNotNull($consumo);
        $this->assertSame(IaConsumo::ESTADO_FALLIDO, $consumo->estado);
        $this->assertSame($codigoEsperado, $consumo->error_codigo);
        $this->assertFalse($consumo->es_fallback);
        $this->assertCount(1, $consumo->intentos_json);
    }

    /**
     * @return array<string, array{0: int, 1: string}>
     */
    public static function proveedorErroresDefinitivosProvider(): array
    {
        return [
            '400 solicitud invalida' => [400, 'solicitud_invalida'],
            '401 autenticacion invalida' => [401, 'autenticacion_invalida'],
            '404 modelo no encontrado' => [404, 'modelo_no_encontrado'],
        ];
    }

    public function test_limite_max_intentos_totales_detiene_reintentos_y_redacta_secretos_en_intentos_json(): void
    {
        $secretoOpenRouter = 'sk-or-v1-secreto-no-filtrar-987654';
        $secretoDeepSeek = 'sk-ds-secreto-no-filtrar-123456';

        Config::set('ia.proveedor_principal', 'openrouter');
        Config::set('ia.proveedores.openrouter.api_key', $secretoOpenRouter);
        Config::set('ia.proveedores.openrouter.modelo', 'modelo-or-1');
        Config::set('ia.proveedores.openrouter.modelos_fallback', ['modelo-or-2', 'modelo-or-3']);
        Config::set('ia.cadena_fallback', ['deepseek']);
        Config::set('ia.proveedores.deepseek.api_key', $secretoDeepSeek);
        Config::set('ia.proveedores.deepseek.modelos_fallback', ['deepseek-reasoner']);
        Config::set('ia.reintentos.max_intentos_totales', 2);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'error' => [
                    'message' => "Fallo 503 con {$secretoOpenRouter}, Bearer tok_privado_or_999 y api_key=clave_or_oculta",
                ],
            ], 503),
            'https://api.deepseek.com/chat/completions' => Http::response([
                'error' => [
                    'message' => "No debería alcanzarse {$secretoDeepSeek}",
                ],
            ], 503),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);

        try {
            $orquestador->enviarMensaje($this->docente, 'Prueba límite max_intentos_totales');
            $this->fail('Debió detenerse al alcanzar max_intentos_totales.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertTrue($e->esRecuperable());
            $this->assertCount(2, $e->intentos);
            $this->assertStringNotContainsString($secretoOpenRouter, $e->getMessage());
            $this->assertStringNotContainsString('tok_privado_or_999', $e->getMessage());
            $this->assertStringNotContainsString('clave_or_oculta', $e->getMessage());
        }

        // Exactamente 2 intentos HTTP ejecutados (acotado por max_intentos_totales = 2)
        $peticiones = Http::recorded();
        $this->assertCount(2, $peticiones);
        $this->assertSame('modelo-or-1', $peticiones[0][0]->data()['model']);
        $this->assertSame('modelo-or-2', $peticiones[1][0]->data()['model']);

        $consumo = IaConsumo::first();
        $this->assertNotNull($consumo);
        $this->assertSame(IaConsumo::ESTADO_FALLIDO, $consumo->estado);
        $this->assertTrue($consumo->es_fallback);
        $this->assertCount(2, $consumo->intentos_json);

        $jsonIntentos = json_encode($consumo->intentos_json, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($secretoOpenRouter, $jsonIntentos);
        $this->assertStringNotContainsString($secretoDeepSeek, $jsonIntentos);
        $this->assertStringNotContainsString('tok_privado_or_999', $jsonIntentos);
        $this->assertStringNotContainsString('clave_or_oculta', $jsonIntentos);
    }

    public function test_seguridad_tool_calling_fallback_en_segunda_ronda_no_re_ejecuta_herramienta_ronda_1(): void
    {
        Config::set('ia.proveedor_principal', 'openrouter');
        Config::set('ia.proveedores.openrouter.modelo', 'openai/gpt-4o-mini');
        Config::set('ia.cadena_fallback', ['deepseek']);

        $ejecucionesHerramienta = 0;

        $herramientaEspia = new class($ejecucionesHerramienta) implements HerramientaIaInterface
        {
            public function __construct(private int &$contador) {}

            public function nombre(): string
            {
                return 'consultar_resumen_espia';
            }

            public function descripcion(): string
            {
                return 'Herramienta de lectura controlada para verificar no duplicación ante fallback.';
            }

            public function tipo(): string
            {
                return IaAccionPendiente::TIPO_LECTURA;
            }

            public function requiereConfirmacion(): bool
            {
                return false;
            }

            public function esquemaParametros(): array
            {
                return [
                    'type' => 'object',
                    'properties' => [],
                    'required' => [],
                    'additionalProperties' => false,
                ];
            }

            public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
            {
                $this->contador++;

                return [
                    'grupos_activos' => 3,
                    'ejecucion_numero' => $this->contador,
                ];
            }
        };

        $registro = new RegistroHerramientasIa([$herramientaEspia]);

        $llamadasOpenRouter = 0;

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => static function () use (&$llamadasOpenRouter) {
                $llamadasOpenRouter++;

                if ($llamadasOpenRouter === 1) {
                    return Http::response([
                        'model' => 'openai/gpt-4o-mini',
                        'choices' => [
                            [
                                'message' => [
                                    'role' => 'assistant',
                                    'content' => null,
                                    'tool_calls' => [
                                        [
                                            'id' => 'call_ronda1_espia',
                                            'type' => 'function',
                                            'function' => [
                                                'name' => 'consultar_resumen_espia',
                                                'arguments' => '{}',
                                            ],
                                        ],
                                    ],
                                ],
                                'finish_reason' => 'tool_calls',
                            ],
                        ],
                        'usage' => ['prompt_tokens' => 90, 'completion_tokens' => 30, 'total_tokens' => 120, 'cost' => 0.0004],
                    ], 200);
                }

                // En la segunda ronda OpenRouter falla con 503 para disparar fallback hacia DeepSeek
                return Http::response(['error' => ['message' => 'Upstream timeout']], 503);
            },
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Tienes 3 grupos activos según el resumen obtenido.',
                        ],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 180, 'completion_tokens' => 45, 'total_tokens' => 225],
            ], 200),
        ]);

        $orquestador = new AsistenteOrquestadorService(
            proveedor: app(ProveedorIaInterface::class),
            observabilidad: app(ObservabilidadLimitesIaService::class),
            registroHerramientas: $registro,
            ejecutorHerramientas: new EjecutorHerramientasIa($registro),
        );

        $resultado = $orquestador->enviarMensaje($this->docente, '¿Cuántos grupos activos tengo?');

        // La herramienta de la ronda 1 se ejecutó exactamente UNA vez
        $this->assertSame(1, $ejecucionesHerramienta);
        $this->assertCount(1, $resultado['herramientas_ejecutadas']);
        $this->assertSame('call_ronda1_espia', $resultado['herramientas_ejecutadas'][0]['tool_call_id']);
        $this->assertSame(1, IaAccionPendiente::count());

        $this->assertSame('Tienes 3 grupos activos según el resumen obtenido.', $resultado['mensaje_asistente']->contenido);
        $this->assertSame('deepseek', $resultado['respuesta']->proveedor);
        $this->assertTrue($resultado['respuesta']->esFallback);

        // 3 peticiones HTTP en total: OpenRouter ronda 1 (200), OpenRouter ronda 2 (503), DeepSeek ronda 2 (200)
        $peticiones = Http::recorded();
        $this->assertCount(3, $peticiones);
        $this->assertSame('https://openrouter.ai/api/v1/chat/completions', $peticiones[0][0]->url());
        $this->assertSame('https://openrouter.ai/api/v1/chat/completions', $peticiones[1][0]->url());
        $this->assertSame('https://api.deepseek.com/chat/completions', $peticiones[2][0]->url());
        $this->assertSame(
            ['system', 'user', 'assistant', 'tool'],
            array_column($peticiones[2][0]->data()['messages'], 'role')
        );

        $consumos = IaConsumo::orderBy('id')->get();
        $this->assertCount(2, $consumos);
        $this->assertSame('openrouter', $consumos[0]->proveedor);
        $this->assertFalse($consumos[0]->es_fallback);
        $this->assertSame('deepseek', $consumos[1]->proveedor);
        $this->assertTrue($consumos[1]->es_fallback);
        $this->assertCount(2, $consumos[1]->intentos_json);
    }

    public function test_tool_calling_en_ruta_por_operacion_mantiene_proveedor_de_la_operacion_en_ronda_2(): void
    {
        Config::set('ia.proveedor_principal', 'deepseek');
        Config::set('ia.rutas_por_operacion.calificacion_asistida', [
            'proveedor' => 'openrouter',
            'modelo' => 'anthropic/claude-3.5-sonnet',
        ]);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::sequence()
                ->push([
                    'model' => 'anthropic/claude-3.5-sonnet',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => null,
                                'tool_calls' => [
                                    [
                                        'id' => 'call_calif_1',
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
                    'usage' => ['prompt_tokens' => 80, 'completion_tokens' => 25, 'total_tokens' => 105, 'cost' => 0.0008],
                ], 200)
                ->push([
                    'model' => 'anthropic/claude-3.5-sonnet',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Evaluación asistida completada con OpenRouter.',
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 35, 'total_tokens' => 155, 'cost' => 0.0012],
                ], 200),
            'https://api.deepseek.com/chat/completions' => Http::response([
                'error' => ['message' => 'No debería enrutarse a DeepSeek con modelo de OpenRouter'],
            ], 404),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);
        $resultado = $orquestador->enviarMensaje(
            docente: $this->docente,
            mensajeUsuario: 'Revisa grupos para calificación asistida',
            tipoOperacion: IaConsumo::OPERACION_CALIFICACION_ASISTIDA,
        );

        $this->assertSame('Evaluación asistida completada con OpenRouter.', $resultado['mensaje_asistente']->contenido);
        $this->assertSame('openrouter', $resultado['respuesta']->proveedor);
        $this->assertSame('anthropic/claude-3.5-sonnet', $resultado['respuesta']->modelo);

        $peticiones = Http::recorded();
        $this->assertCount(2, $peticiones);
        $this->assertSame('https://openrouter.ai/api/v1/chat/completions', $peticiones[0][0]->url());
        $this->assertSame('https://openrouter.ai/api/v1/chat/completions', $peticiones[1][0]->url());
        $this->assertSame('anthropic/claude-3.5-sonnet', $peticiones[1][0]->data()['model']);
    }

    public function test_enrutador_es_extensible_via_registrar_proveedor_sin_modificar_servicios(): void
    {
        $enrutador = new EnrutadorProveedorIaService;
        $enrutador->registrarProveedor(new class implements ProveedorIaInterface
        {
            public function nombre(): string
            {
                return 'proveedor_personalizado';
            }

            public function enviar(SolicitudIa $solicitud): RespuestaIa
            {
                return new RespuestaIa(
                    contenido: "Respondido por {$solicitud->modelo}",
                    proveedor: $this->nombre(),
                    modelo: $solicitud->modelo,
                    uso: new UsoIa(10, 5, 15, 0.0, 'USD', IaConsumo::FUENTE_NO_DISPONIBLE),
                    latenciaMs: 12,
                );
            }

            public function soportaHerramientas(): bool
            {
                return false;
            }
        });

        Config::set('ia.proveedor_principal', 'proveedor_personalizado');
        Config::set('ia.proveedores.proveedor_personalizado.modelo', 'custom-model-v1');

        $this->assertSame('proveedor_personalizado', $enrutador->nombre());
        $this->assertFalse($enrutador->soportaHerramientas());

        $respuesta = $enrutador->enviar(new SolicitudIa(
            mensajes: [new MensajeIa(rol: IaMensaje::ROL_USER, contenido: 'Hola')],
            modelo: '',
        ));

        $this->assertSame('Respondido por custom-model-v1', $respuesta->contenido);
        $this->assertSame('proveedor_personalizado', $respuesta->proveedor);
        $this->assertSame('custom-model-v1', $respuesta->modelo);
        $this->assertFalse($respuesta->esFallback);
        $this->assertCount(1, $respuesta->intentos);
    }

    public function test_openrouter_con_fallback_nativo_evita_reintentos_duplicados_y_detecta_modelo_alternativo(): void
    {
        Config::set('ia.proveedor_principal', 'openrouter');
        Config::set('ia.proveedores.openrouter.modelo', 'openai/gpt-4o-mini');
        Config::set('ia.proveedores.openrouter.modelos_fallback', ['google/gemini-2.5-flash']);
        Config::set('ia.proveedores.openrouter.usar_fallback_nativo', true);
        Config::set('ia.cadena_fallback', ['deepseek']);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::sequence()
                ->push(['error' => ['message' => 'Native models temporarily unavailable']], 503)
                ->push([
                    'model' => 'google/gemini-2.5-flash',
                    'choices' => [
                        [
                            'message' => ['role' => 'assistant', 'content' => 'Resuelto por fallback nativo de OpenRouter'],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 20, 'total_tokens' => 60, 'cost' => 0.0002],
                ], 200),
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Resuelto por DeepSeek nivel 2'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 20, 'total_tokens' => 60],
            ], 200),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);

        // Escenario 1: OpenRouter 503 con fallback nativo salta directo a DeepSeek sin reintentar google/gemini-2.5-flash en OpenRouter
        $resNivel2 = $orquestador->enviarMensaje($this->docente, 'Prueba salto directo nivel 2 con nativo');
        $this->assertSame('deepseek', $resNivel2['respuesta']->proveedor);
        $this->assertTrue($resNivel2['respuesta']->esFallback);
        $this->assertCount(2, $resNivel2['respuesta']->intentos);

        // Escenario 2: OpenRouter responde 200 usando un modelo de la lista nativa -> marca esFallback = true
        $resNativo = $orquestador->enviarMensaje($this->docente, 'Prueba detección de fallback nativo');
        $this->assertSame('openrouter', $resNativo['respuesta']->proveedor);
        $this->assertSame('google/gemini-2.5-flash', $resNativo['respuesta']->modelo);
        $this->assertTrue($resNativo['respuesta']->esFallback);

        $peticiones = Http::recorded();
        $this->assertCount(3, $peticiones);
        $this->assertSame('https://openrouter.ai/api/v1/chat/completions', $peticiones[0][0]->url());
        $this->assertSame(['openai/gpt-4o-mini', 'google/gemini-2.5-flash'], $peticiones[0][0]->data()['models']);
        $this->assertSame('https://api.deepseek.com/chat/completions', $peticiones[1][0]->url());
        $this->assertSame('https://openrouter.ai/api/v1/chat/completions', $peticiones[2][0]->url());
    }

    public function test_saldo_agotado_omite_proveedor_fallback_sin_api_key_y_preserva_error_original(): void
    {
        Config::set('ia.proveedor_principal', 'deepseek');
        Config::set('ia.proveedores.deepseek.modelo', 'deepseek-chat');
        Config::set('ia.cadena_fallback', ['openrouter']);
        Config::set('ia.proveedores.openrouter.api_key', '');

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'error' => ['message' => 'Insufficient Balance'],
            ], 402),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);

        try {
            $orquestador->enviarMensaje($this->docente, 'Prueba saldo agotado con openrouter sin clave');
            $this->fail('Debió conservar el error saldo_agotado de DeepSeek.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame(ErrorProveedorIaException::CATEGORIA_SALDO_AGOTADO, $e->categoria);
            $this->assertSame('saldo_agotado', $e->codigoError);
            $this->assertSame('deepseek', $e->proveedor);
            $this->assertCount(1, $e->intentos);
        }

        $this->assertCount(1, Http::recorded());

        $consumo = IaConsumo::first();
        $this->assertNotNull($consumo);
        $this->assertSame('saldo_agotado', $consumo->error_codigo);
        $this->assertSame('deepseek', $consumo->proveedor);
        $this->assertFalse($consumo->es_fallback);
    }
}
