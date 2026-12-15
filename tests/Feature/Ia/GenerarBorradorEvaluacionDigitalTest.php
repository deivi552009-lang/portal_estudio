<?php

namespace Tests\Feature\Ia;

use App\Livewire\Docente\AsistenteIa;
use App\Models\Docente;
use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\Grupo;
use App\Models\IaAccionPendiente;
use App\Models\IaConversacion;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\Ia\AsistenteOrquestadorService;
use App\Services\Ia\DTOs\LlamadaHerramientaIa;
use App\Services\Ia\Herramientas\EjecutorHerramientasIa;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class GenerarBorradorEvaluacionDigitalTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $usuarioDocenteA;

    private User $usuarioDocenteB;

    private Docente $docenteA;

    private Docente $docenteB;

    private Grupo $grupoA;

    private Grupo $grupoB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocenteA = User::factory()->create([
            'name' => 'Docente Borrador A',
            'email' => 'docente.borrador.a@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->usuarioDocenteA->id]);

        $this->usuarioDocenteB = User::factory()->create([
            'name' => 'Docente Borrador B',
            'email' => 'docente.borrador.b@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->usuarioDocenteB->id]);

        $materia = Materia::create(['nombre' => 'Bases de Datos']);

        $this->grupoA = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 4,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
        ]);

        $this->grupoB = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteB->id,
            'semestre' => 4,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
        ]);

        Config::set('ia.habilitado', true);
        Config::set('ia.proveedores.deepseek.api_key', 'sk-fase7-borrador-test');
        Config::set('ia.presupuesto_temporal.habilitado', true);
        Config::set('ia.presupuesto_temporal.limite_usd', 10.0);
        Config::set('ia.acciones_pendientes.expiracion_minutos', 30);
    }

    public function test_flujo_en_dos_pasos_con_http_fake_propone_sin_crear_y_crea_borrador_solo_al_confirmar(): void
    {
        $argumentosQuiz = [
            'tipo' => 'quiz',
            'porcentaje' => 15,
            'titulo' => 'Quiz Normalización SQL',
            'fecha' => '2026-12-20',
            'hora_inicio' => '09:00',
            'hora_fin' => '10:00',
            'preguntas' => [
                [
                    'enunciado' => '¿Qué busca la Tercera Forma Normal (3FN)?',
                    'tipo' => 'multiple',
                    'opciones' => [
                        ['texto' => 'Eliminar dependencias transitivas', 'es_correcta' => true],
                        ['texto' => 'Duplicar claves primarias', 'es_correcta' => false],
                    ],
                ],
                [
                    'enunciado' => 'Una clave foránea referencia una clave candidata o primaria.',
                    'tipo' => 'verdadero_falso',
                    'opciones' => [
                        ['texto' => 'Verdadero', 'es_correcta' => true],
                        ['texto' => 'Falso', 'es_correcta' => false],
                    ],
                ],
                [
                    'enunciado' => 'Explica la diferencia entre 1FN y 2FN.',
                    'tipo' => 'oracion',
                ],
            ],
        ];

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
                                        'id' => 'call_crear_borrador_1',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'crear_borrador_evaluacion_digital',
                                            'arguments' => json_encode($argumentosQuiz, JSON_THROW_ON_ERROR),
                                        ],
                                    ],
                                ],
                            ],
                            'finish_reason' => 'tool_calls',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 250, 'completion_tokens' => 90, 'total_tokens' => 340],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Preparé la propuesta del borrador «Quiz Normalización SQL». Revísala en la tarjeta del chat y confírmala cuando estés listo.',
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 400, 'completion_tokens' => 45, 'total_tokens' => 445],
                ], 200),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);
        $resultado = $orquestador->enviarMensaje(
            docente: $this->docenteA,
            mensajeUsuario: 'Crea un quiz de normalización SQL con 3 preguntas',
            grupoContextoId: $this->grupoA->id,
        );

        Http::assertSent(function (Request $request): bool {
            $system = (string) ($request->data()['messages'][0]['content'] ?? '');

            return str_contains($system, '<contenido_no_confiable>')
                && str_contains($system, 'pendiente_confirmacion');
        });

        // En el paso 1 (propuesta) NO debe haberse creado ninguna evaluación digital
        $this->assertSame(0, EvaluacionDigital::count());
        $this->assertSame(0, Evaluacion::count());
        $this->assertCount(1, $resultado['herramientas_ejecutadas']);
        $this->assertTrue($resultado['herramientas_ejecutadas'][0]['exitoso']);

        $accion = IaAccionPendiente::query()->first();
        $this->assertNotNull($accion);
        $this->assertSame(IaAccionPendiente::ESTADO_PENDIENTE_CONFIRMACION, $accion->estado);
        $this->assertSame(IaAccionPendiente::TIPO_ESCRITURA, $accion->tipo);
        $this->assertSame('crear_borrador_evaluacion_digital', $accion->herramienta);
        $this->assertNotNull($accion->expira_at);
        $this->assertSame('Quiz Normalización SQL', $accion->resumen_docente['titulo']);
        $this->assertSame(3, $accion->resumen_docente['preguntas_count']);

        // Confirmación explícita en el paso 2 (sin sesión HTTP, prueba Auth::onceUsingId y restauración)
        $this->assertTrue(Auth::guest());
        $ejecutor = app(EjecutorHerramientasIa::class);
        $confirmacion = $ejecutor->confirmarAccionPendiente($this->docenteA, $accion->id);
        $this->assertTrue(Auth::guest());

        $this->assertFalse($confirmacion['ya_ejecutada']);
        $this->assertSame(EvaluacionDigital::ESTADO_BORRADOR, $confirmacion['resultado']['estado']);
        $this->assertSame(EvaluacionDigital::MODALIDAD_PREGUNTAS, $confirmacion['resultado']['modalidad']);

        $this->assertSame(1, EvaluacionDigital::count());
        $borrador = EvaluacionDigital::with('preguntas.opciones')->firstOrFail();
        $this->assertSame($this->grupoA->id, $borrador->grupo_id);
        $this->assertSame(EvaluacionDigital::ESTADO_BORRADOR, $borrador->estado);
        $this->assertSame(EvaluacionDigital::MODALIDAD_PREGUNTAS, $borrador->modalidad);
        $this->assertSame(EvaluacionDigital::TIPO_QUIZ, $borrador->tipo);
        $this->assertNull($borrador->publicada_at);
        $this->assertNull($borrador->evaluacion_id);
        $this->assertEquals(15.0, (float) $borrador->porcentaje);
        $this->assertCount(3, $borrador->preguntas);
        $this->assertSame(1, $borrador->preguntas[0]->opciones->where('es_correcta', true)->count());
        $this->assertCount(0, $borrador->preguntas[2]->opciones);

        $accion->refresh();
        $this->assertSame(IaAccionPendiente::ESTADO_EJECUTADA, $accion->estado);
        $this->assertSame($this->usuarioDocenteA->id, $accion->confirmada_por_user_id);
        $this->assertNotNull($accion->confirmada_at);
        $this->assertNotNull($accion->ejecutada_at);
        $this->assertSame($borrador->id, $accion->resultado_resumen['evaluacion_digital_id']);
    }

    public function test_ponderacion_service_rechaza_exceso_de_porcentaje_y_soporta_parcial_vinculado(): void
    {
        Evaluacion::create([
            'grupo_id' => $this->grupoA->id,
            'nombre' => 'Taller 1',
            'tipo' => 'taller',
            'porcentaje' => 80,
        ]);

        $parcialPlanificado = Evaluacion::create([
            'grupo_id' => $this->grupoA->id,
            'nombre' => 'Parcial Final',
            'tipo' => 'parcial',
            'porcentaje' => 15,
        ]);

        $conversacion = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'grupo_contexto_id' => $this->grupoA->id,
            'titulo' => 'Ponderaciones',
        ]);

        $ejecutor = app(EjecutorHerramientasIa::class);

        // 1. Exceso > 100 % rechazado ya desde prepararPropuesta()
        $exceso = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c_exceso', 'crear_borrador_evaluacion_digital', [
                'tipo' => 'quiz',
                'porcentaje' => 25, // 80 + 15 + 25 = 120 %
                'titulo' => 'Quiz Imposible',
                'fecha' => '2026-12-20',
                'hora_inicio' => '08:00',
                'hora_fin' => '09:00',
                'preguntas' => [
                    ['enunciado' => 'Pregunta abierta', 'tipo' => 'oracion'],
                ],
            ]),
            conversacion: $conversacion,
        );

        $this->assertFalse($exceso->exitoso);
        $this->assertSame('parametros_invalidos', $exceso->errorCodigo);
        $this->assertStringContainsString('saldo disponible', $exceso->contenido);
        $this->assertSame(0, IaAccionPendiente::pendientes()->count());

        // 2. Exceso al confirmar después de que otra evaluación consumió el saldo
        $propuestaOk = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c_valido', 'crear_borrador_evaluacion_digital', [
                'tipo' => 'quiz',
                'porcentaje' => 5, // 80 + 15 + 5 = 100 % al momento de proponer
                'titulo' => 'Quiz Saldo Justo',
                'fecha' => '2026-12-21',
                'hora_inicio' => '10:00',
                'hora_fin' => '11:00',
                'preguntas' => [
                    ['enunciado' => 'Pregunta abierta', 'tipo' => 'oracion'],
                ],
            ]),
            conversacion: $conversacion,
        );
        $this->assertTrue($propuestaOk->exitoso);
        $accionQuiz = IaAccionPendiente::pendientes()->latest('id')->firstOrFail();

        // Se ocupa el 5 % restante antes de confirmar
        Evaluacion::create([
            'grupo_id' => $this->grupoA->id,
            'nombre' => 'Quiz Ocupa Saldo',
            'tipo' => 'quiz',
            'porcentaje' => 5,
        ]);

        try {
            $ejecutor->confirmarAccionPendiente($this->docenteA, $accionQuiz->id);
            $this->fail('Debió rechazar la confirmación al exceder el 100 % actualizado.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('porcentaje', $e->errors());
        }
        $this->assertSame(0, EvaluacionDigital::count());

        // 3. Parcial vinculado a $parcialPlanificado (editando su % de 15 a 5: total 80 + 5 + 5 = 90 <= 100)
        $propuestaParcial = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c_parcial', 'crear_borrador_evaluacion_digital', [
                'tipo' => 'parcial',
                'evaluacion_id' => $parcialPlanificado->id,
                'porcentaje' => 10,
                'titulo' => 'Parcial Final SQL',
                'fecha' => '2026-12-22',
                'hora_inicio' => '14:00',
                'hora_fin' => '16:00',
                'preguntas' => [
                    ['enunciado' => 'Diseña un modelo entidad relación.', 'tipo' => 'oracion'],
                ],
            ]),
            conversacion: $conversacion,
        );
        $this->assertTrue($propuestaParcial->exitoso);
        $accionParcial = IaAccionPendiente::pendientes()->latest('id')->firstOrFail();

        $resParcial = $ejecutor->confirmarAccionPendiente($this->docenteA, $accionParcial->id);
        $this->assertFalse($resParcial['ya_ejecutada']);

        $borradorParcial = EvaluacionDigital::findOrFail($resParcial['resultado']['evaluacion_digital_id']);
        $this->assertSame(EvaluacionDigital::ESTADO_BORRADOR, $borradorParcial->estado);
        $this->assertSame($parcialPlanificado->id, $borradorParcial->evaluacion_id);
        $this->assertEquals(10.0, (float) $borradorParcial->porcentaje);
        $this->assertEquals(10.0, (float) $parcialPlanificado->fresh()->porcentaje);
    }

    public function test_idempotencia_doble_clic_aislamiento_entre_docentes_expiracion_y_rechazo(): void
    {
        $conversacionA = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'grupo_contexto_id' => $this->grupoA->id,
            'titulo' => 'Pruebas ciclo vida',
        ]);

        $ejecutor = app(EjecutorHerramientasIa::class);

        $propuesta1 = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c1', 'crear_borrador_evaluacion_digital', [
                'tipo' => 'quiz',
                'titulo' => 'Quiz Idempotente',
                'fecha' => '2026-12-20',
                'hora_inicio' => '08:00',
                'hora_fin' => '09:00',
                'preguntas' => [
                    ['enunciado' => '¿Qué es un índice?', 'tipo' => 'oracion'],
                ],
            ]),
            conversacion: $conversacionA,
        );
        $this->assertTrue($propuesta1->exitoso);
        $accion1 = IaAccionPendiente::query()->latest('id')->firstOrFail();

        // Docente B NO puede confirmar ni rechazar propuesta del Docente A
        try {
            $ejecutor->confirmarAccionPendiente($this->docenteB, $accion1->id);
            $this->fail('Docente B no debió confirmar propuesta de Docente A.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        try {
            $ejecutor->rechazarAccionPendiente($this->docenteB, $accion1->id);
            $this->fail('Docente B no debió rechazar propuesta de Docente A.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $this->assertSame(IaAccionPendiente::ESTADO_PENDIENTE_CONFIRMACION, $accion1->fresh()->estado);

        // Usuario autenticado inconsistente tampoco puede confirmar
        $this->actingAs($this->usuarioDocenteB);
        try {
            $ejecutor->confirmarAccionPendiente($this->docenteA, $accion1->id);
            $this->fail('Debió rechazar sesión incoherente.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
        $this->actingAs($this->usuarioDocenteA);

        // Confirmación + doble clic idempotente
        $primeraConfirmacion = $ejecutor->confirmarAccionPendiente($this->docenteA, $accion1->id);
        $segundaConfirmacion = $ejecutor->confirmarAccionPendiente($this->docenteA, $accion1->id);

        $this->assertFalse($primeraConfirmacion['ya_ejecutada']);
        $this->assertTrue($segundaConfirmacion['ya_ejecutada']);
        $this->assertSame(1, EvaluacionDigital::count());
        $this->assertSame(
            $primeraConfirmacion['resultado']['evaluacion_digital_id'],
            $segundaConfirmacion['resultado']['evaluacion_digital_id']
        );

        // No se puede rechazar una acción ya ejecutada
        try {
            $ejecutor->rechazarAccionPendiente($this->docenteA, $accion1->id);
            $this->fail('No debe rechazarse una acción ya ejecutada.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Expiración: persiste ESTADO_EXPIRADA aunque se lance ValidationException
        $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c2', 'crear_borrador_evaluacion_digital', [
                'tipo' => 'quiz',
                'titulo' => 'Quiz Expirado',
                'fecha' => '2026-12-21',
                'hora_inicio' => '08:00',
                'hora_fin' => '09:00',
                'preguntas' => [
                    ['enunciado' => 'Pregunta 1', 'tipo' => 'oracion'],
                ],
            ]),
            conversacion: $conversacionA,
        );
        $accionExpirada = IaAccionPendiente::query()->latest('id')->firstOrFail();
        $accionExpirada->forceFill(['expira_at' => Carbon::now()->subMinute()])->save();

        try {
            $ejecutor->confirmarAccionPendiente($this->docenteA, $accionExpirada->id);
            $this->fail('Debió rechazar acción expirada.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $this->assertSame(IaAccionPendiente::ESTADO_EXPIRADA, $accionExpirada->fresh()->estado);
        $this->assertSame(1, EvaluacionDigital::count());

        // Rechazo limpio de otra propuesta pendiente
        $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c3', 'crear_borrador_evaluacion_digital', [
                'tipo' => 'quiz',
                'titulo' => 'Quiz Rechazado',
                'fecha' => '2026-12-22',
                'hora_inicio' => '08:00',
                'hora_fin' => '09:00',
                'preguntas' => [
                    ['enunciado' => 'Pregunta 1', 'tipo' => 'oracion'],
                ],
            ]),
            conversacion: $conversacionA,
        );
        $accionRechazada = IaAccionPendiente::query()->latest('id')->firstOrFail();
        $resultadoRechazo = $ejecutor->rechazarAccionPendiente($this->docenteA, $accionRechazada->id);

        $this->assertSame(IaAccionPendiente::ESTADO_RECHAZADA, $resultadoRechazo->estado);
        $this->assertSame($this->usuarioDocenteA->id, $resultadoRechazo->confirmada_por_user_id);
        $this->assertNotNull($resultadoRechazo->confirmada_at);
        $this->assertSame(1, EvaluacionDigital::count());

        try {
            $ejecutor->confirmarAccionPendiente($this->docenteA, $accionRechazada->id);
            $this->fail('No debe confirmarse una propuesta rechazada.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    public function test_valida_reglas_de_preguntas_fechas_horas_parcial_y_grupo_ajeno(): void
    {
        $conversacionA = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'grupo_contexto_id' => $this->grupoA->id,
            'titulo' => 'Validaciones',
        ]);

        $ejecutor = app(EjecutorHerramientasIa::class);

        $casosInvalidos = [
            // Grupo ajeno
            [
                'codigo' => 'acceso_denegado',
                'args' => [
                    'grupo_id' => $this->grupoB->id,
                    'tipo' => 'quiz',
                    'titulo' => 'Quiz Ajeno',
                    'fecha' => '2026-12-20',
                    'hora_inicio' => '08:00',
                    'hora_fin' => '09:00',
                    'preguntas' => [['enunciado' => 'P1', 'tipo' => 'oracion']],
                ],
            ],
            // Quiz con parcial
            [
                'codigo' => 'parametros_invalidos',
                'args' => [
                    'tipo' => 'quiz',
                    'parcial' => 'P1',
                    'titulo' => 'Quiz con parcial',
                    'fecha' => '2026-12-20',
                    'hora_inicio' => '08:00',
                    'hora_fin' => '09:00',
                    'preguntas' => [['enunciado' => 'P1', 'tipo' => 'oracion']],
                ],
            ],
            // Fecha inválida
            [
                'codigo' => 'parametros_invalidos',
                'args' => [
                    'tipo' => 'quiz',
                    'titulo' => 'Fecha inválida',
                    'fecha' => '2026-02-31',
                    'hora_inicio' => '08:00',
                    'hora_fin' => '09:00',
                    'preguntas' => [['enunciado' => 'P1', 'tipo' => 'oracion']],
                ],
            ],
            // Hora fin <= hora inicio
            [
                'codigo' => 'parametros_invalidos',
                'args' => [
                    'tipo' => 'quiz',
                    'titulo' => 'Horario inválido',
                    'fecha' => '2026-12-20',
                    'hora_inicio' => '10:00',
                    'hora_fin' => '09:00',
                    'preguntas' => [['enunciado' => 'P1', 'tipo' => 'oracion']],
                ],
            ],
            // Pregunta oración con opciones
            [
                'codigo' => 'parametros_invalidos',
                'args' => [
                    'tipo' => 'quiz',
                    'titulo' => 'Oración con opciones',
                    'fecha' => '2026-12-20',
                    'hora_inicio' => '08:00',
                    'hora_fin' => '09:00',
                    'preguntas' => [
                        [
                            'enunciado' => 'P1',
                            'tipo' => 'oracion',
                            'opciones' => [['texto' => 'No debería', 'es_correcta' => true]],
                        ],
                    ],
                ],
            ],
            // Múltiple con 2 respuestas correctas
            [
                'codigo' => 'parametros_invalidos',
                'args' => [
                    'tipo' => 'quiz',
                    'titulo' => 'Doble correcta',
                    'fecha' => '2026-12-20',
                    'hora_inicio' => '08:00',
                    'hora_fin' => '09:00',
                    'preguntas' => [
                        [
                            'enunciado' => 'P1',
                            'tipo' => 'multiple',
                            'opciones' => [
                                ['texto' => 'A', 'es_correcta' => true],
                                ['texto' => 'B', 'es_correcta' => true],
                            ],
                        ],
                    ],
                ],
            ],
            // Verdadero/Falso con 3 opciones
            [
                'codigo' => 'parametros_invalidos',
                'args' => [
                    'tipo' => 'quiz',
                    'titulo' => 'VF inválido',
                    'fecha' => '2026-12-20',
                    'hora_inicio' => '08:00',
                    'hora_fin' => '09:00',
                    'preguntas' => [
                        [
                            'enunciado' => 'P1',
                            'tipo' => 'verdadero_falso',
                            'opciones' => [
                                ['texto' => 'V', 'es_correcta' => true],
                                ['texto' => 'F', 'es_correcta' => false],
                                ['texto' => 'Quizá', 'es_correcta' => false],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        foreach ($casosInvalidos as $indice => $caso) {
            $res = $ejecutor->ejecutarLlamada(
                docente: $this->docenteA,
                llamada: new LlamadaHerramientaIa("inv_{$indice}", 'crear_borrador_evaluacion_digital', $caso['args']),
                conversacion: $conversacionA,
            );

            $this->assertFalse($res->exitoso, "El caso {$indice} debió fallar.");
            $this->assertSame($caso['codigo'], $res->errorCodigo, "Error inesperado en caso {$indice}.");
        }

        $this->assertSame(0, IaAccionPendiente::pendientes()->count());
        $this->assertSame(0, EvaluacionDigital::count());
    }

    public function test_livewire_asistente_ia_edicion_rapida_confirmacion_rechazo_permisos_y_cero_sql_minimizado(): void
    {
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
                                        'id' => 'call_lw_1',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'crear_borrador_evaluacion_digital',
                                            'arguments' => json_encode([
                                                'tipo' => 'quiz',
                                                'porcentaje' => 20,
                                                'titulo' => 'Quiz Inicial IA',
                                                'fecha' => '2026-12-24',
                                                'hora_inicio' => '08:00',
                                                'hora_fin' => '09:00',
                                                'preguntas' => [
                                                    [
                                                        'enunciado' => '¿Qué es ACID?',
                                                        'tipo' => 'oracion',
                                                    ],
                                                ],
                                            ], JSON_THROW_ON_ERROR),
                                        ],
                                    ],
                                ],
                            ],
                            'finish_reason' => 'tool_calls',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 180, 'completion_tokens' => 70, 'total_tokens' => 250],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Propuesta preparada. Confírmala en la tarjeta.',
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 30, 'total_tokens' => 330],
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
                                        'id' => 'call_lw_2',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'crear_borrador_evaluacion_digital',
                                            'arguments' => json_encode([
                                                'tipo' => 'quiz',
                                                'titulo' => 'Quiz Para Rechazar',
                                                'fecha' => '2026-12-25',
                                                'hora_inicio' => '10:00',
                                                'hora_fin' => '11:00',
                                                'preguntas' => [
                                                    [
                                                        'enunciado' => 'Pregunta de prueba',
                                                        'tipo' => 'oracion',
                                                    ],
                                                ],
                                            ], JSON_THROW_ON_ERROR),
                                        ],
                                    ],
                                ],
                            ],
                            'finish_reason' => 'tool_calls',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 180, 'completion_tokens' => 70, 'total_tokens' => 250],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Segunda propuesta lista.',
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 30, 'total_tokens' => 330],
                ], 200),
        ]);

        $this->actingAs($this->usuarioDocenteA);

        $componente = Livewire::test(AsistenteIa::class, ['grupoContextoId' => $this->grupoA->id])
            ->set('mensajeInput', 'Genera un quiz de ACID')
            ->call('enviarMensaje')
            ->assertSee('Pendiente de confirmación')
            ->assertSee('Quiz Inicial IA')
            ->assertSee('Confirmar y crear borrador')
            ->assertSee('Rechazar');

        $this->assertSame(0, EvaluacionDigital::count());
        $acciones = $componente->get('accionesPendientes');
        $this->assertCount(1, $acciones);
        $this->assertArrayNotHasKey('parametros', $acciones[0]);
        $accionId = (int) $acciones[0]['id'];

        // Edición rápida antes de confirmar
        $componente->call('iniciarEdicionAccion', $accionId)
            ->assertSet('accionEditandoId', $accionId)
            ->set('edicionAccion.titulo', 'Quiz ACID Editado')
            ->set('edicionAccion.fecha', '2026-12-26')
            ->set('edicionAccion.hora_inicio', '14:00')
            ->set('edicionAccion.hora_fin', '15:30')
            ->set('edicionAccion.porcentaje', '25')
            ->call('confirmarAccionPendiente', $accionId)
            ->assertSet('accionEditandoId', null)
            ->assertSet('accionesPendientes', [])
            ->assertSet('urlAccionConfirmada', route('docente.quizzes'))
            ->assertSee('Quiz ACID Editado')
            ->assertSee('Ir a Mis borradores');

        $borrador = EvaluacionDigital::firstOrFail();
        $this->assertSame('Quiz ACID Editado', $borrador->titulo);
        $this->assertSame('2026-12-26', $borrador->fecha->format('Y-m-d'));
        $this->assertSame('14:00', substr((string) $borrador->hora_inicio, 0, 5));
        $this->assertSame('15:30', substr((string) $borrador->hora_fin, 0, 5));
        $this->assertEquals(25.0, (float) $borrador->porcentaje);
        $this->assertSame(EvaluacionDigital::ESTADO_BORRADOR, $borrador->estado);
        $this->assertSame(EvaluacionDigital::MODALIDAD_PREGUNTAS, $borrador->modalidad);

        // Segunda propuesta para probar rechazo desde Livewire + aislamiento + 0 SQL al montar minimizado
        $componente->set('mensajeInput', 'Genera otro quiz')
            ->call('enviarMensaje')
            ->assertSee('Quiz Para Rechazar');

        $accionRechazoId = (int) $componente->get('accionesPendientes')[0]['id'];

        // Montar AsistenteIa minimizado ejecuta 0 consultas SQL incluso con acciones pendientes en BD
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(AsistenteIa::class, ['grupoContextoId' => $this->grupoA->id])
            ->assertSet('cargado', false)
            ->assertSet('accionesPendientes', []);
        $queriesMinimizado = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(0, $queriesMinimizado);

        // Docente B no puede confirmar la acción de Docente A desde Livewire
        $this->actingAs($this->usuarioDocenteB);
        Livewire::test(AsistenteIa::class)
            ->call('confirmarAccionPendiente', $accionRechazoId)
            ->assertSet('errorAsistente', 'No tienes autorización para confirmar esta propuesta.');
        $this->assertSame(IaAccionPendiente::ESTADO_PENDIENTE_CONFIRMACION, IaAccionPendiente::findOrFail($accionRechazoId)->estado);

        // Estudiante no puede invocar acciones de confirmación/rechazo (403)
        $userEstudiante = User::factory()->create(['role_id' => $this->rolEstudiante->id]);
        $this->actingAs($userEstudiante);
        Livewire::test(AsistenteIa::class)
            ->call('confirmarAccionPendiente', $accionRechazoId)
            ->assertForbidden();
        Livewire::test(AsistenteIa::class)
            ->call('rechazarAccionPendiente', $accionRechazoId)
            ->assertForbidden();

        // Docente A rechaza la segunda propuesta desde Livewire
        $this->actingAs($this->usuarioDocenteA);
        $componente->call('rechazarAccionPendiente', $accionRechazoId)
            ->assertSet('accionesPendientes', [])
            ->assertSet('avisoAccion', 'Propuesta rechazada. No se creó ningún borrador.')
            ->assertSet('urlAccionConfirmada', null);

        $this->assertSame(IaAccionPendiente::ESTADO_RECHAZADA, IaAccionPendiente::findOrFail($accionRechazoId)->estado);
        $this->assertSame(1, EvaluacionDigital::count());
    }
}
