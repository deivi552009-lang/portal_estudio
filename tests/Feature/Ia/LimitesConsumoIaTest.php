<?php

namespace Tests\Feature\Ia;

use App\Livewire\Docente\AsistenteIa;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\IaConsumo;
use App\Models\IaConversacion;
use App\Models\IaMensaje;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\Ia\AsistenteOrquestadorService;
use App\Services\Ia\Contratos\EvaluadorPoliticaLimitesIaInterface;
use App\Services\Ia\Contratos\ProveedorIaInterface;
use App\Services\Ia\DTOs\ResultadoEvaluacionLimiteIa;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;
use App\Services\Ia\Herramientas\EjecutorHerramientasIa;
use App\Services\Ia\Herramientas\RegistroHerramientasIa;
use App\Services\Ia\ObservabilidadLimitesIaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class LimitesConsumoIaTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private User $usuarioDocenteA;

    private User $usuarioDocenteB;

    private Docente $docenteA;

    private Docente $docenteB;

    private Grupo $grupoDocenteA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);

        $this->usuarioDocenteA = User::factory()->create([
            'name' => 'Docente Límites A',
            'email' => 'docente.limites.a@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->usuarioDocenteA->id]);

        $this->usuarioDocenteB = User::factory()->create([
            'name' => 'Docente Límites B',
            'email' => 'docente.limites.b@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->usuarioDocenteB->id]);

        $materia = Materia::create(['nombre' => 'Matemáticas Discretas']);
        $this->grupoDocenteA = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
        ]);

        RateLimiter::clear("ia:docente:{$this->docenteA->id}:minuto");
        RateLimiter::clear("ia:docente:{$this->docenteA->id}:hora");
        RateLimiter::clear("ia:docente:{$this->docenteB->id}:minuto");
        RateLimiter::clear("ia:docente:{$this->docenteB->id}:hora");

        Config::set('ia.habilitado', true);
        Config::set('ia.proveedor_principal', 'deepseek');
        Config::set('ia.cadena_fallback', []);
        Config::set('ia.rutas_por_operacion', []);
        Config::set('ia.proveedores.deepseek.api_key', 'sk-limites-deepseek-test');
        Config::set('ia.proveedores.openrouter.api_key', 'sk-limites-openrouter-test');
        Config::set('ia.presupuesto_temporal.habilitado', true);
        Config::set('ia.presupuesto_temporal.limite_usd', 10.0);
        Config::set('ia.presupuesto_temporal.periodo', 'mensual');
        Config::set('ia.presupuesto_temporal.accion_al_superar', 'bloquear');

        Config::set('ia.rate_limit.habilitado', true);
        Config::set('ia.rate_limit.peticiones_por_minuto', 20);
        Config::set('ia.rate_limit.peticiones_por_hora', 120);

        Config::set('ia.limites_docente.habilitado', false);
        Config::set('ia.limites_docente.periodo', 'mensual');
        Config::set('ia.limites_docente.accion_al_superar', 'bloquear');
        Config::set('ia.limites_docente.max_peticiones_periodo', null);
        Config::set('ia.limites_docente.max_costo_usd_periodo', null);
        Config::set('ia.limites_docente.max_peticiones_por_operacion', [
            IaConsumo::OPERACION_CHAT_SIMPLE => null,
            IaConsumo::OPERACION_CONSULTA_HERRAMIENTAS => null,
            IaConsumo::OPERACION_GENERACION_CONTENIDO => null,
            IaConsumo::OPERACION_CALIFICACION_ASISTIDA => null,
        ]);
    }

    public function test_rate_limit_por_minuto_bloquea_sin_huerfanos_y_aisla_por_docente(): void
    {
        Config::set('ia.rate_limit.peticiones_por_minuto', 2);
        Config::set('ia.rate_limit.peticiones_por_hora', 10);

        $limiter = RateLimiter::limiter('ia-docente');
        $this->assertNotNull($limiter);
        $requestA = Request::create('/docente/dashboard', 'POST');
        $requestA->setUserResolver(fn (): User => $this->usuarioDocenteA);
        $limitesConfigurados = $limiter($requestA);
        $this->assertCount(2, $limitesConfigurados);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Respuesta ok'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 20, 'total_tokens' => 60],
            ], 200),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);
        $conversacionA = $orquestador->crearConversacion($this->docenteA, $this->grupoDocenteA->id);

        $orquestador->enviarMensaje($this->docenteA, 'Mensaje 1', conversacionId: $conversacionA->id);
        $orquestador->enviarMensaje($this->docenteA, 'Mensaje 2', conversacionId: $conversacionA->id);

        $this->assertSame(4, IaMensaje::where('conversacion_id', $conversacionA->id)->count());

        try {
            $orquestador->enviarMensaje($this->docenteA, 'Mensaje 3 bloqueado', conversacionId: $conversacionA->id);
            $this->fail('Debió bloquear al docente A por superar peticiones_por_minuto.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame(ErrorProveedorIaException::CATEGORIA_DEFINITIVO, $e->categoria);
            $this->assertSame('rate_limit_docente', $e->codigoError);
            $this->assertSame(429, $e->httpStatus);
            $this->assertStringContainsString('segundos', $e->getMessage());
        }

        // No debe quedar mensaje huérfano ni ejecutarse una 3ra llamada HTTP para docente A
        $this->assertCount(2, Http::recorded());
        $this->assertSame(4, IaMensaje::where('conversacion_id', $conversacionA->id)->count());

        $bloqueo = IaConsumo::query()
            ->where('docente_id', $this->docenteA->id)
            ->where('estado', IaConsumo::ESTADO_BLOQUEADO_LIMITE)
            ->first();

        $this->assertNotNull($bloqueo);
        $this->assertSame('rate_limit_docente', $bloqueo->error_codigo);
        $this->assertSame(0, $bloqueo->latencia_ms);
        $this->assertSame(IaConsumo::FUENTE_NO_DISPONIBLE, $bloqueo->fuente_precio);

        // El docente B mantiene su propio cupo aislado
        $resB = $orquestador->enviarMensaje($this->docenteB, 'Mensaje docente B sin bloqueo');
        $this->assertSame('Respuesta ok', $resB['mensaje_asistente']->contenido);
        $this->assertCount(3, Http::recorded());
    }

    public function test_rate_limit_por_hora_bloquea_sin_consumir_hit_de_minuto_y_viceversa(): void
    {
        // Caso 1: tope por hora (2) menor que tope por minuto (10)
        Config::set('ia.rate_limit.peticiones_por_minuto', 10);
        Config::set('ia.rate_limit.peticiones_por_hora', 2);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Ok'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 10, 'total_tokens' => 30],
            ], 200),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);
        $orquestador->enviarMensaje($this->docenteA, 'Turno 1');
        $orquestador->enviarMensaje($this->docenteA, 'Turno 2');

        $claveMinutoA = "ia:docente:{$this->docenteA->id}:minuto";
        $claveHoraA = "ia:docente:{$this->docenteA->id}:hora";

        $this->assertSame(2, RateLimiter::attempts($claveMinutoA));
        $this->assertSame(2, RateLimiter::attempts($claveHoraA));

        try {
            $orquestador->enviarMensaje($this->docenteA, 'Turno 3 excede hora');
            $this->fail('Debió bloquear por peticiones_por_hora.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame('rate_limit_docente', $e->codigoError);
            $this->assertSame(429, $e->httpStatus);
        }

        // No debe haber incrementado la ventana de minuto ni la de hora al bloquear
        $this->assertSame(2, RateLimiter::attempts($claveMinutoA));
        $this->assertSame(2, RateLimiter::attempts($claveHoraA));

        // Caso 2 (docente B): tope por minuto (1) menor que tope por hora (5)
        Config::set('ia.rate_limit.peticiones_por_minuto', 1);
        Config::set('ia.rate_limit.peticiones_por_hora', 5);

        $orquestador->enviarMensaje($this->docenteB, 'Turno 1 B');

        try {
            $orquestador->enviarMensaje($this->docenteB, 'Turno 2 B excede minuto');
            $this->fail('Debió bloquear por peticiones_por_minuto.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame('rate_limit_docente', $e->codigoError);
        }

        // No debe haber consumido un segundo hit de la ventana horaria
        $this->assertSame(1, RateLimiter::attempts("ia:docente:{$this->docenteB->id}:minuto"));
        $this->assertSame(1, RateLimiter::attempts("ia:docente:{$this->docenteB->id}:hora"));

        // Deshabilitar rate limit permite continuar inmediatamente
        Config::set('ia.rate_limit.habilitado', false);
        $resLibre = $orquestador->enviarMensaje($this->docenteA, 'Sin rate limit');
        $this->assertSame('Ok', $resLibre['mensaje_asistente']->contenido);
    }

    public function test_tool_calling_multirronda_solo_consume_un_hit_de_rate_limit_por_turno(): void
    {
        Config::set('ia.rate_limit.peticiones_por_minuto', 2);
        Config::set('ia.rate_limit.peticiones_por_hora', 5);
        Config::set('ia.limites_docente.habilitado', true);
        Config::set('ia.limites_docente.max_peticiones_periodo', 2);
        Config::set('ia.limites_docente.max_peticiones_por_operacion', [
            IaConsumo::OPERACION_CONSULTA_HERRAMIENTAS => 1,
        ]);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::sequence()
                // Turno 1: 3 rondas LLM (tool_call 1 -> tool_call 2 -> respuesta final)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => null,
                                'tool_calls' => [
                                    [
                                        'id' => 'call_r1',
                                        'type' => 'function',
                                        'function' => ['name' => 'listar_grupos_docente', 'arguments' => '{}'],
                                    ],
                                ],
                            ],
                            'finish_reason' => 'tool_calls',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 80, 'completion_tokens' => 20, 'total_tokens' => 100],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => null,
                                'tool_calls' => [
                                    [
                                        'id' => 'call_r2',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'consultar_ponderaciones_grupo',
                                            'arguments' => json_encode(['grupo_id' => $this->grupoDocenteA->id], JSON_THROW_ON_ERROR),
                                        ],
                                    ],
                                ],
                            ],
                            'finish_reason' => 'tool_calls',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 25, 'total_tokens' => 145],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => ['role' => 'assistant', 'content' => 'Resumen tras 2 herramientas.'],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 160, 'completion_tokens' => 30, 'total_tokens' => 190],
                ], 200),
        ]);

        $orquestador = new AsistenteOrquestadorService(
            proveedor: app(ProveedorIaInterface::class),
            observabilidad: app(ObservabilidadLimitesIaService::class),
            registroHerramientas: app(RegistroHerramientasIa::class),
            ejecutorHerramientas: app(EjecutorHerramientasIa::class),
        );

        $resultado = $orquestador->enviarMensaje($this->docenteA, 'Consulta mis grupos y ponderaciones');

        $this->assertSame('Resumen tras 2 herramientas.', $resultado['mensaje_asistente']->contenido);
        $this->assertCount(2, $resultado['herramientas_ejecutadas']);
        $this->assertCount(3, Http::recorded());

        // Solo consumió 1 hit de minuto y 1 hit de hora en todo el turno de 3 rondas LLM
        $this->assertSame(1, RateLimiter::attempts("ia:docente:{$this->docenteA->id}:minuto"));
        $this->assertSame(1, RateLimiter::attempts("ia:docente:{$this->docenteA->id}:hora"));
    }

    public function test_limites_docente_peticiones_operacion_costo_en_modos_bloquear_y_alertar_y_ventanas_bogota(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 15:00:00', ObservabilidadLimitesIaService::ZONA_HORARIA));

        try {
            Http::fake([
                'https://api.deepseek.com/chat/completions' => Http::response([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => ['role' => 'assistant', 'content' => 'Respuesta permitida'],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 25, 'total_tokens' => 75],
                ], 200),
            ]);

            $orquestador = app(AsistenteOrquestadorService::class);

            // Consumo de ayer en America/Bogota y otro del mes anterior
            $consumoMesAnterior = IaConsumo::create([
                'docente_id' => $this->docenteA->id,
                'tipo_operacion' => IaConsumo::OPERACION_CHAT_SIMPLE,
                'proveedor' => 'deepseek',
                'modelo' => 'deepseek-chat',
                'costo_usd' => 5.00,
                'fuente_precio' => IaConsumo::FUENTE_ESTIMADO_LOCAL,
                'estado' => IaConsumo::ESTADO_EXITOSO,
            ]);
            $consumoMesAnterior->forceFill([
                'created_at' => Carbon::parse('2026-11-28 20:00:00', ObservabilidadLimitesIaService::ZONA_HORARIA)->utc(),
            ])->saveQuietly();

            $consumoAyer = IaConsumo::create([
                'docente_id' => $this->docenteA->id,
                'tipo_operacion' => IaConsumo::OPERACION_GENERACION_CONTENIDO,
                'proveedor' => 'deepseek',
                'modelo' => 'deepseek-chat',
                'costo_usd' => 0.40,
                'fuente_precio' => IaConsumo::FUENTE_ESTIMADO_LOCAL,
                'estado' => IaConsumo::ESTADO_EXITOSO,
            ]);
            $consumoAyer->forceFill([
                'created_at' => Carbon::parse('2026-12-11 23:50:00', ObservabilidadLimitesIaService::ZONA_HORARIA)->utc(),
            ])->saveQuietly();

            // 1) Periodo diario: ayer no cuenta, entonces max_peticiones_periodo = 1 permite 1 hoy y bloquea la 2da
            Config::set('ia.limites_docente.habilitado', true);
            Config::set('ia.limites_docente.periodo', 'diario');
            Config::set('ia.limites_docente.accion_al_superar', 'bloquear');
            Config::set('ia.limites_docente.max_peticiones_periodo', 1);

            $okHoy = $orquestador->enviarMensaje($this->docenteA, 'Primera de hoy');
            $this->assertSame('Respuesta permitida', $okHoy['mensaje_asistente']->contenido);

            try {
                $orquestador->enviarMensaje($this->docenteA, 'Segunda de hoy bloqueada');
                $this->fail('Debió bloquear por limite_peticiones_docente diario.');
            } catch (ErrorProveedorIaException $e) {
                $this->assertSame('limite_peticiones_docente', $e->codigoError);
                $this->assertStringContainsString('diario', $e->getMessage());
            }

            // 2) Periodo mensual: consumoAyer sí cuenta para generacion_contenido, max_peticiones_por_operacion bloquea solo esa operación
            Config::set('ia.limites_docente.periodo', 'mensual');
            Config::set('ia.limites_docente.max_peticiones_periodo', null);
            Config::set('ia.limites_docente.max_peticiones_por_operacion', [
                IaConsumo::OPERACION_GENERACION_CONTENIDO => 1,
            ]);

            try {
                $orquestador->enviarMensaje(
                    docente: $this->docenteA,
                    mensajeUsuario: 'Generar otro parcial',
                    tipoOperacion: IaConsumo::OPERACION_GENERACION_CONTENIDO,
                );
                $this->fail('Debió bloquear por limite_operacion_docente.');
            } catch (ErrorProveedorIaException $e) {
                $this->assertSame('limite_operacion_docente', $e->codigoError);
            }

            // Otra operación sigue habilitada
            $resChat = $orquestador->enviarMensaje(
                docente: $this->docenteA,
                mensajeUsuario: 'Chat simple permitido',
                tipoOperacion: IaConsumo::OPERACION_CHAT_SIMPLE,
            );
            $this->assertSame('Respuesta permitida', $resChat['mensaje_asistente']->contenido);

            // 3) max_costo_usd_periodo en modo bloquear
            Config::set('ia.limites_docente.max_peticiones_por_operacion', []);
            Config::set('ia.limites_docente.max_costo_usd_periodo', 0.40);

            try {
                $orquestador->enviarMensaje($this->docenteA, 'Bloqueado por costo docente');
                $this->fail('Debió bloquear por presupuesto_docente_superado.');
            } catch (ErrorProveedorIaException $e) {
                $this->assertSame('presupuesto_docente_superado', $e->codigoError);
            }

            // 4) Modo alertar combinando presupuesto temporal global + límites docente
            Config::set('ia.presupuesto_temporal.limite_usd', 0.10);
            Config::set('ia.presupuesto_temporal.accion_al_superar', 'alertar');
            Config::set('ia.limites_docente.accion_al_superar', 'alertar');
            Config::set('ia.limites_docente.max_peticiones_periodo', 1);
            Config::set('ia.limites_docente.max_peticiones_por_operacion', [
                IaConsumo::OPERACION_CHAT_SIMPLE => 1,
            ]);

            $resAlertas = $orquestador->enviarMensaje(
                docente: $this->docenteA,
                mensajeUsuario: 'Con alertas combinadas',
                tipoOperacion: IaConsumo::OPERACION_CHAT_SIMPLE,
            );

            $alerta = (string) $resAlertas['alerta_presupuesto'];
            $this->assertStringContainsString('límite de presupuesto mensual', $alerta);
            $this->assertStringContainsString('solicitudes del docente', $alerta);
            $this->assertStringContainsString('presupuesto de IA del docente', $alerta);

            // Verifica que los bloqueos quedaron persistidos sin mensajes huérfanos en esas iteraciones
            $codigosBloqueo = IaConsumo::query()
                ->where('docente_id', $this->docenteA->id)
                ->where('estado', IaConsumo::ESTADO_BLOQUEADO_LIMITE)
                ->pluck('error_codigo')
                ->all();

            $this->assertSame([
                'limite_peticiones_docente',
                'limite_operacion_docente',
                'presupuesto_docente_superado',
            ], $codigosBloqueo);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_hook_extensible_evaluador_politica_limites_funciona_en_bloquear_y_alertar_sin_tocar_orquestador(): void
    {
        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Ok con política alertar'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 30, 'completion_tokens' => 15, 'total_tokens' => 45],
            ], 200),
        ]);

        $politicaAlerta = new class implements EvaluadorPoliticaLimitesIaInterface
        {
            public function evaluar(
                Docente $docente,
                string $tipoOperacion,
                string $proveedor,
                string $modelo,
                ?IaConversacion $conversacion = null
            ): ResultadoEvaluacionLimiteIa {
                return ResultadoEvaluacionLimiteIa::alertar(
                    mensajeSeguro: 'Tu espacio se acerca a su cuota institucional.',
                    codigoError: 'politica_limite_superada',
                );
            }
        };

        $observabilidad = app(ObservabilidadLimitesIaService::class);
        $observabilidad->registrarEvaluadorPolitica($politicaAlerta);

        $orquestador = app(AsistenteOrquestadorService::class);
        $resAlerta = $orquestador->enviarMensaje($this->docenteA, 'Consulta con alerta de política');

        $this->assertSame('Ok con política alertar', $resAlerta['mensaje_asistente']->contenido);
        $this->assertStringContainsString('cuota institucional', (string) $resAlerta['alerta_presupuesto']);

        // Agregar política bloqueante para docente B (y probar saneamiento de posibles secretos)
        $politicaBloqueo = new class($this->docenteB->id) implements EvaluadorPoliticaLimitesIaInterface
        {
            public function __construct(private readonly int $docenteBloqueadoId) {}

            public function evaluar(
                Docente $docente,
                string $tipoOperacion,
                string $proveedor,
                string $modelo,
                ?IaConversacion $conversacion = null
            ): ResultadoEvaluacionLimiteIa {
                if ($docente->id === $this->docenteBloqueadoId) {
                    return ResultadoEvaluacionLimiteIa::bloquear(
                        mensajeSeguro: 'Límite institucional alcanzado con clave sk-no-exponer-999.',
                        codigoError: 'politica_limite_superada',
                    );
                }

                return ResultadoEvaluacionLimiteIa::permitir();
            }
        };

        $observabilidad->registrarEvaluadorPolitica($politicaBloqueo);

        try {
            $orquestador->enviarMensaje($this->docenteB, 'Bloqueado por política externa');
            $this->fail('Debió bloquear al docente B por EvaluadorPoliticaLimitesIaInterface.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame(ErrorProveedorIaException::CATEGORIA_DEFINITIVO, $e->categoria);
            $this->assertSame('politica_limite_superada', $e->codigoError);
            $this->assertStringNotContainsString('sk-no-exponer-999', $e->getMessage());
            $this->assertStringContainsString('[API_KEY_REDACTADA]', $e->getMessage());
        }

        $this->assertSame(0, IaMensaje::whereHas('conversacion', fn ($q) => $q->where('docente_id', $this->docenteB->id))->count());
        $this->assertDatabaseHas('ia_consumos', [
            'docente_id' => $this->docenteB->id,
            'estado' => IaConsumo::ESTADO_BLOQUEADO_LIMITE,
            'error_codigo' => 'politica_limite_superada',
        ]);
    }

    public function test_obtener_resumen_consumo_distingue_fuentes_estados_latencias_y_filtros(): void
    {
        $fechaObjetivo = Carbon::parse('2026-12-10 10:00:00', ObservabilidadLimitesIaService::ZONA_HORARIA)->utc();
        $fechaFueraRango = Carbon::parse('2026-11-15 10:00:00', ObservabilidadLimitesIaService::ZONA_HORARIA)->utc();

        $r1 = IaConsumo::create([
            'docente_id' => $this->docenteA->id,
            'tipo_operacion' => IaConsumo::OPERACION_CHAT_SIMPLE,
            'proveedor' => 'openrouter',
            'modelo' => 'openai/gpt-4o-mini',
            'es_fallback' => false,
            'tokens_entrada' => 100,
            'tokens_salida' => 50,
            'tokens_total' => 150,
            'costo_usd' => 0.002500,
            'fuente_precio' => IaConsumo::FUENTE_PROVEEDOR_REAL,
            'latencia_ms' => 400,
            'estado' => IaConsumo::ESTADO_EXITOSO,
        ]);
        $r1->forceFill(['created_at' => $fechaObjetivo])->saveQuietly();

        $r2 = IaConsumo::create([
            'docente_id' => $this->docenteA->id,
            'tipo_operacion' => IaConsumo::OPERACION_CONSULTA_HERRAMIENTAS,
            'proveedor' => 'deepseek',
            'modelo' => 'deepseek-chat',
            'es_fallback' => true,
            'tokens_entrada' => 200,
            'tokens_salida' => 100,
            'tokens_total' => 300,
            'costo_usd' => 0.001200,
            'fuente_precio' => IaConsumo::FUENTE_ESTIMADO_LOCAL,
            'latencia_ms' => 800,
            'estado' => IaConsumo::ESTADO_EXITOSO,
        ]);
        $r2->forceFill(['created_at' => $fechaObjetivo])->saveQuietly();

        $r3 = IaConsumo::create([
            'docente_id' => $this->docenteA->id,
            'tipo_operacion' => IaConsumo::OPERACION_GENERACION_CONTENIDO,
            'proveedor' => 'deepseek',
            'modelo' => 'modelo-sin-tarifa',
            'es_fallback' => false,
            'tokens_entrada' => 80,
            'tokens_salida' => 40,
            'tokens_total' => 120,
            'costo_usd' => null,
            'fuente_precio' => IaConsumo::FUENTE_NO_DISPONIBLE,
            'latencia_ms' => 300,
            'estado' => IaConsumo::ESTADO_EXITOSO,
        ]);
        $r3->forceFill(['created_at' => $fechaObjetivo])->saveQuietly();

        $r4 = IaConsumo::create([
            'docente_id' => $this->docenteA->id,
            'tipo_operacion' => IaConsumo::OPERACION_CHAT_SIMPLE,
            'proveedor' => 'deepseek',
            'modelo' => 'deepseek-chat',
            'es_fallback' => true,
            'intentos_json' => [['api_key' => 'sk-oculta', 'estado' => 'fallido']],
            'costo_usd' => null,
            'fuente_precio' => IaConsumo::FUENTE_NO_DISPONIBLE,
            'latencia_ms' => 1200,
            'estado' => IaConsumo::ESTADO_FALLIDO,
            'error_codigo' => 'error_servidor',
        ]);
        $r4->forceFill(['created_at' => $fechaObjetivo])->saveQuietly();

        $r5 = IaConsumo::create([
            'docente_id' => $this->docenteA->id,
            'tipo_operacion' => IaConsumo::OPERACION_CHAT_SIMPLE,
            'proveedor' => 'openrouter',
            'modelo' => 'openai/gpt-4o-mini',
            'es_fallback' => false,
            'costo_usd' => null,
            'fuente_precio' => IaConsumo::FUENTE_NO_DISPONIBLE,
            'latencia_ms' => 0,
            'estado' => IaConsumo::ESTADO_BLOQUEADO_LIMITE,
            'error_codigo' => 'rate_limit_docente',
        ]);
        $r5->forceFill(['created_at' => $fechaObjetivo])->saveQuietly();

        // Registro de docente B fuera del rango diciembre
        $r6 = IaConsumo::create([
            'docente_id' => $this->docenteB->id,
            'tipo_operacion' => IaConsumo::OPERACION_CHAT_SIMPLE,
            'proveedor' => 'deepseek',
            'modelo' => 'deepseek-chat',
            'es_fallback' => false,
            'tokens_entrada' => 50,
            'tokens_salida' => 50,
            'tokens_total' => 100,
            'costo_usd' => 0.005000,
            'fuente_precio' => IaConsumo::FUENTE_ESTIMADO_LOCAL,
            'latencia_ms' => 200,
            'estado' => IaConsumo::ESTADO_EXITOSO,
        ]);
        $r6->forceFill(['created_at' => $fechaFueraRango])->saveQuietly();

        $observabilidad = app(ObservabilidadLimitesIaService::class);
        $desde = Carbon::parse('2026-12-01', ObservabilidadLimitesIaService::ZONA_HORARIA)->startOfDay();
        $hasta = Carbon::parse('2026-12-31', ObservabilidadLimitesIaService::ZONA_HORARIA)->endOfDay();

        $resumen = $observabilidad->obtenerResumenConsumo(
            desde: $desde,
            hasta: $hasta,
            docente: $this->docenteA,
        );

        $this->assertSame($this->docenteA->id, $resumen['filtros']['docente_id']);
        $this->assertStringContainsString('-05:00', (string) $resumen['filtros']['desde']);

        $this->assertSame(5, $resumen['totales']['llamadas']);
        $this->assertSame(3, $resumen['totales']['exitosas']);
        $this->assertSame(1, $resumen['totales']['fallidas']);
        $this->assertSame(1, $resumen['totales']['bloqueadas_limite']);
        $this->assertSame(2, $resumen['totales']['con_fallback']);
        $this->assertEqualsWithDelta(60.0, $resumen['totales']['tasa_exito_pct'], 0.01);
        $this->assertEqualsWithDelta(40.0, $resumen['totales']['tasa_fallback_pct'], 0.01);
        $this->assertSame(380, $resumen['totales']['tokens_entrada']);
        $this->assertSame(190, $resumen['totales']['tokens_salida']);
        $this->assertSame(570, $resumen['totales']['tokens_total']);
        $this->assertEqualsWithDelta(540.0, $resumen['totales']['latencia_promedio_ms'], 0.01);
        $this->assertSame(1200, $resumen['totales']['latencia_max_ms']);
        $this->assertEqualsWithDelta(0.0037, $resumen['totales']['costo_total_usd'], 0.000001);

        // Costos por fuente de precio
        $fuentes = $resumen['costos_por_fuente'];
        $this->assertSame(1, $fuentes[IaConsumo::FUENTE_PROVEEDOR_REAL]['llamadas']);
        $this->assertEqualsWithDelta(0.0025, $fuentes[IaConsumo::FUENTE_PROVEEDOR_REAL]['costo_usd'], 0.000001);
        $this->assertSame(1, $fuentes[IaConsumo::FUENTE_ESTIMADO_LOCAL]['llamadas']);
        $this->assertEqualsWithDelta(0.0012, $fuentes[IaConsumo::FUENTE_ESTIMADO_LOCAL]['costo_usd'], 0.000001);
        $this->assertSame(3, $fuentes[IaConsumo::FUENTE_NO_DISPONIBLE]['llamadas']);
        $this->assertSame(0.0, $fuentes[IaConsumo::FUENTE_NO_DISPONIBLE]['costo_usd']);

        // Desglose proveedor/modelo y por operación
        $this->assertCount(3, $resumen['por_proveedor_modelo']);
        $this->assertCount(3, $resumen['por_operacion']);

        // Filtros por proveedor y tipo de operación
        $resumenDeepSeekChat = $observabilidad->obtenerResumenConsumo(
            docente: $this->docenteA,
            proveedor: 'deepseek',
            tipoOperacion: IaConsumo::OPERACION_CHAT_SIMPLE,
        );
        $this->assertSame(1, $resumenDeepSeekChat['totales']['llamadas']);
        $this->assertSame(1, $resumenDeepSeekChat['totales']['fallidas']);

        // Sin PII ni secretos en JSON serializado
        $serializado = json_encode($resumen, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('docente.limites.a@ejemplo.test', $serializado);
        $this->assertStringNotContainsString('Docente Límites A', $serializado);
        $this->assertStringNotContainsString('sk-oculta', $serializado);
    }

    public function test_comando_artisan_ia_reporte_consumo_soporta_tablas_json_filtros_y_valida_errores(): void
    {
        $registroDiciembre = IaConsumo::create([
            'docente_id' => $this->docenteA->id,
            'tipo_operacion' => IaConsumo::OPERACION_CALIFICACION_ASISTIDA,
            'proveedor' => 'openrouter',
            'modelo' => 'anthropic/claude-3.5-sonnet',
            'es_fallback' => false,
            'tokens_entrada' => 300,
            'tokens_salida' => 150,
            'tokens_total' => 450,
            'costo_usd' => 0.004200,
            'fuente_precio' => IaConsumo::FUENTE_PROVEEDOR_REAL,
            'latencia_ms' => 520,
            'estado' => IaConsumo::ESTADO_EXITOSO,
        ]);
        $registroDiciembre->forceFill([
            'created_at' => Carbon::parse('2026-12-10 12:00:00', ObservabilidadLimitesIaService::ZONA_HORARIA)->utc(),
        ])->saveQuietly();

        IaConsumo::create([
            'docente_id' => $this->docenteB->id,
            'tipo_operacion' => IaConsumo::OPERACION_CHAT_SIMPLE,
            'proveedor' => 'deepseek',
            'modelo' => 'deepseek-chat',
            'tokens_total' => 100,
            'costo_usd' => 0.000500,
            'fuente_precio' => IaConsumo::FUENTE_ESTIMADO_LOCAL,
            'latencia_ms' => 210,
            'estado' => IaConsumo::ESTADO_EXITOSO,
        ]);

        // Salida tabular sin --json
        $this->artisan('ia:reporte-consumo', [
            '--periodo' => 'todo',
            '--docente' => (string) $this->docenteA->id,
            '--proveedor' => 'openrouter',
            '--operacion' => IaConsumo::OPERACION_CALIFICACION_ASISTIDA,
        ])
            ->assertSuccessful()
            ->expectsOutputToContain('Reporte de consumo del Asistente de IA')
            ->expectsOutputToContain('anthropic/claude-3.5-sonnet')
            ->expectsOutputToContain('calificacion_asistida');

        // Salida --json con rango --desde / --hasta
        $codigoSalida = Artisan::call('ia:reporte-consumo', [
            '--desde' => '2026-12-01',
            '--hasta' => '2026-12-15',
            '--docente' => (string) $this->docenteA->id,
            '--json' => true,
        ]);
        $this->assertSame(0, $codigoSalida);

        $jsonDecodificado = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $jsonDecodificado['totales']['llamadas']);
        $this->assertEqualsWithDelta(0.0042, $jsonDecodificado['totales']['costo_total_usd'], 0.000001);
        $this->assertSame(1, $jsonDecodificado['costos_por_fuente'][IaConsumo::FUENTE_PROVEEDOR_REAL]['llamadas']);

        // Validaciones de parámetros inválidos -> assertFailed()
        $this->artisan('ia:reporte-consumo', ['--periodo' => 'anual'])->assertFailed();
        $this->artisan('ia:reporte-consumo', ['--desde' => '2026-02-30'])->assertFailed();
        $this->artisan('ia:reporte-consumo', ['--hasta' => 'fecha-invalida'])->assertFailed();
        $this->artisan('ia:reporte-consumo', [
            '--desde' => '2026-12-20',
            '--hasta' => '2026-12-10',
        ])->assertFailed();
        $this->artisan('ia:reporte-consumo', ['--docente' => 'abc'])->assertFailed();
        $this->artisan('ia:reporte-consumo', ['--docente' => '999999'])->assertFailed();
        $this->artisan('ia:reporte-consumo', ['--operacion' => 'operacion_desconocida'])->assertFailed();
    }

    public function test_ui_asistente_ia_muestra_mensaje_claro_y_seguro_al_exceder_rate_limit_y_limites_docente(): void
    {
        Config::set('ia.rate_limit.peticiones_por_minuto', 1);
        Config::set('ia.rate_limit.peticiones_por_hora', 10);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Primera respuesta'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 20, 'total_tokens' => 60],
            ], 200),
        ]);

        $this->actingAs($this->usuarioDocenteA);

        $componente = Livewire::test(AsistenteIa::class, ['grupoContextoId' => $this->grupoDocenteA->id])
            ->set('mensajeInput', 'Primera pregunta')
            ->call('enviarMensaje')
            ->assertSet('errorAsistente', null)
            ->assertSee('Primera respuesta');

        $componente->set('mensajeInput', 'Segunda pregunta bloqueada por rate limit')
            ->call('enviarMensaje');

        $errorRateLimit = (string) $componente->get('errorAsistente');
        $this->assertNotSame('', $errorRateLimit);
        $this->assertStringContainsString('límite', $errorRateLimit);
        $this->assertStringContainsString('segundos', $errorRateLimit);
        $this->assertStringNotContainsString('sk-limites-deepseek-test', $errorRateLimit);
        $this->assertStringNotContainsString('Exception', $errorRateLimit);

        // No dejó mensaje huérfano del segundo intento
        $this->assertCount(2, $componente->get('mensajes'));
        $this->assertSame(2, IaMensaje::count());

        // Verifica mensajes saneados para límites ampliados y políticas personalizadas
        RateLimiter::clear("ia:docente:{$this->docenteA->id}:minuto");
        Config::set('ia.rate_limit.peticiones_por_minuto', 20);

        $observabilidad = app(ObservabilidadLimitesIaService::class);
        $observabilidad->registrarEvaluadorPolitica(new class implements EvaluadorPoliticaLimitesIaInterface
        {
            public function evaluar(
                Docente $docente,
                string $tipoOperacion,
                string $proveedor,
                string $modelo,
                ?IaConversacion $conversacion = null
            ): ResultadoEvaluacionLimiteIa {
                return ResultadoEvaluacionLimiteIa::bloquear(
                    mensajeSeguro: 'Has alcanzado el límite de tu política actual con clave sk-secreta-ui-999.',
                    codigoError: 'politica_limite_superada',
                );
            }
        });

        $componente->set('mensajeInput', 'Tercera pregunta bloqueada por política')
            ->call('enviarMensaje');

        $errorPolitica = (string) $componente->get('errorAsistente');
        $this->assertStringContainsString('límite de tu política actual', $errorPolitica);
        $this->assertStringNotContainsString('sk-secreta-ui-999', $errorPolitica);
    }

    public function test_config_rate_limit_y_limites_docente_y_ronda_adicional_detenida_por_costo_docente(): void
    {
        $configArchivo = require base_path('config/ia.php');
        $configRateLimit = $configArchivo['rate_limit'];
        $this->assertIsArray($configRateLimit);
        $this->assertTrue($configRateLimit['habilitado']);
        $this->assertSame(60, $configRateLimit['peticiones_por_minuto']);
        $this->assertSame(300, $configRateLimit['peticiones_por_hora']);

        $configLimitesDocente = $configArchivo['limites_docente'];
        $this->assertIsArray($configLimitesDocente);
        $this->assertFalse($configLimitesDocente['habilitado']);
        $this->assertSame('mensual', $configLimitesDocente['periodo']);
        $this->assertSame('bloquear', $configLimitesDocente['accion_al_superar']);
        $this->assertNull($configLimitesDocente['max_peticiones_periodo']);
        $this->assertNull($configLimitesDocente['max_costo_usd_periodo']);
        $this->assertSame([
            IaConsumo::OPERACION_CHAT_SIMPLE => null,
            IaConsumo::OPERACION_CONSULTA_HERRAMIENTAS => null,
            IaConsumo::OPERACION_GENERACION_CONTENIDO => null,
            IaConsumo::OPERACION_CALIFICACION_ASISTIDA => null,
        ], $configLimitesDocente['max_peticiones_por_operacion']);

        // Ronda adicional detenida cuando la ronda 1 supera max_costo_usd_periodo del docente
        Config::set('ia.limites_docente.habilitado', true);
        Config::set('ia.limites_docente.max_costo_usd_periodo', 0.0002);
        Config::set('ia.limites_docente.accion_al_superar', 'bloquear');

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::sequence()
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => null,
                                'tool_calls' => [
                                    [
                                        'id' => 'call_cost_1',
                                        'type' => 'function',
                                        'function' => ['name' => 'listar_grupos_docente', 'arguments' => '{}'],
                                    ],
                                ],
                            ],
                            'finish_reason' => 'tool_calls',
                        ],
                    ],
                    'usage' => [
                        'prompt_tokens' => 1000,
                        'completion_tokens' => 500,
                        'total_tokens' => 1500,
                        'cost' => 0.0010,
                    ],
                ], 200),
        ]);

        $orquestador = new AsistenteOrquestadorService(
            proveedor: app(ProveedorIaInterface::class),
            observabilidad: app(ObservabilidadLimitesIaService::class),
            registroHerramientas: app(RegistroHerramientasIa::class),
            ejecutorHerramientas: app(EjecutorHerramientasIa::class),
        );

        try {
            $orquestador->enviarMensaje($this->docenteA, 'Consulta que excede presupuesto docente en ronda 1');
            $this->fail('Debió bloquear ronda 2 al superar presupuesto_docente_superado.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame('presupuesto_docente_superado', $e->codigoError);
        }

        $this->assertCount(1, Http::recorded());
        $this->assertSame(1, RateLimiter::attempts("ia:docente:{$this->docenteA->id}:minuto"));
        $this->assertDatabaseHas('ia_consumos', [
            'docente_id' => $this->docenteA->id,
            'estado' => IaConsumo::ESTADO_BLOQUEADO_LIMITE,
            'error_codigo' => 'presupuesto_docente_superado',
        ]);

        // Comando reporte-consumo sobre rango sin filas también funciona limpio
        $this->artisan('ia:reporte-consumo', [
            '--desde' => '2025-01-01',
            '--hasta' => '2025-01-31',
        ])
            ->assertSuccessful()
            ->expectsOutputToContain('Sin registros por proveedor/modelo');

        // UI maneja también limite_peticiones_docente y presupuesto_docente_superado
        Config::set('ia.limites_docente.max_costo_usd_periodo', null);
        Config::set('ia.limites_docente.max_peticiones_periodo', 1);

        $this->actingAs($this->usuarioDocenteA);
        Livewire::test(AsistenteIa::class)
            ->set('mensajeInput', 'Bloqueado por limite_peticiones_docente')
            ->call('enviarMensaje')
            ->assertSet('errorAsistente', 'Has alcanzado el límite de 1 solicitudes al asistente en el período mensual para tu cuenta.');
    }

    public function test_bloqueo_por_presupuesto_no_consume_rate_limit_y_rate_limit_saturado_responde_antes_de_presupuesto(): void
    {
        Config::set('ia.rate_limit.peticiones_por_minuto', 1);
        Config::set('ia.rate_limit.peticiones_por_hora', 5);
        Config::set('ia.presupuesto_temporal.habilitado', true);
        Config::set('ia.presupuesto_temporal.limite_usd', 0.0);
        Config::set('ia.presupuesto_temporal.accion_al_superar', 'bloquear');

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Ok'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 10, 'total_tokens' => 30],
            ], 200),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);
        $claveMinuto = "ia:docente:{$this->docenteA->id}:minuto";

        // 1) Bloqueado por presupuesto temporal NO quema un intento del rate limit
        try {
            $orquestador->enviarMensaje($this->docenteA, 'Bloqueado por presupuesto');
            $this->fail('Debió bloquear por presupuesto_temporal_superado.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame('presupuesto_temporal_superado', $e->codigoError);
        }

        $this->assertSame(0, RateLimiter::attempts($claveMinuto));

        // 2) Si el rate limit ya está saturado, bloquea inmediatamente con rate_limit_docente antes de consultar presupuesto
        RateLimiter::hit($claveMinuto, 60);

        try {
            $orquestador->enviarMensaje($this->docenteA, 'Bloqueado fail-fast por rate limit');
            $this->fail('Debió bloquear primero por rate_limit_docente.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame('rate_limit_docente', $e->codigoError);
            $this->assertSame(429, $e->httpStatus);
        }

        $this->assertCount(0, Http::recorded());
    }
}
