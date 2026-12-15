<?php

namespace Tests\Feature\Ia;

use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\IaConsumo;
use App\Models\IaConversacion;
use App\Models\IaMensaje;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\Ia\AsistenteOrquestadorService;
use App\Services\Ia\DTOs\MensajeIa;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;
use App\Services\Ia\ObservabilidadLimitesIaService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AsistenteOrquestadorTest extends TestCase
{
    use RefreshDatabase;

    private Docente $docenteA;

    private Docente $docenteB;

    private Grupo $grupoDocenteA;

    private Grupo $grupoDocenteB;

    protected function setUp(): void
    {
        parent::setUp();

        $rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $userDocenteA = User::factory()->create([
            'name' => 'Docente Orquestador A',
            'role_id' => $rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $userDocenteA->id]);

        $userDocenteB = User::factory()->create([
            'name' => 'Docente Orquestador B',
            'role_id' => $rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $userDocenteB->id]);

        $materia = Materia::create(['nombre' => 'Álgebra Lineal']);

        $this->grupoDocenteA = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
            'jornada' => 'Diurna',
            'dia_clase' => 'Lunes',
        ]);

        $this->grupoDocenteB = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteB->id,
            'semestre' => 3,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
        ]);

        // Estudiante con PII para validar que no se filtre en el contexto del grupo.
        $userEstudiante = User::factory()->create([
            'name' => 'Estudiante Confidencial PII',
            'email' => 'confidencial.pii@ejemplo.test',
            'role_id' => $rolEstudiante->id,
        ]);
        $estudiante = Estudiante::create([
            'user_id' => $userEstudiante->id,
            'telefono' => '3001234567',
            'carrera' => 'Ingeniería',
        ]);
        $this->grupoDocenteA->estudiantes()->attach($estudiante->id);

        Config::set('ia.habilitado', true);
        Config::set('ia.proveedores.deepseek.api_key', 'sk-orquestador-test-123');
        Config::set('ia.presupuesto_temporal.habilitado', true);
        Config::set('ia.presupuesto_temporal.limite_usd', 5.0);
        Config::set('ia.presupuesto_temporal.periodo', 'mensual');
        Config::set('ia.presupuesto_temporal.accion_al_superar', 'bloquear');
    }

    public function test_flujo_completo_crea_conversacion_mensajes_titulo_y_registra_consumo(): void
    {
        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Puedes organizar el parcial en tres secciones claras.',
                        ],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => [
                    'prompt_tokens' => 250,
                    'completion_tokens' => 100,
                    'total_tokens' => 350,
                ],
            ], 200),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);

        $resultado = $orquestador->enviarMensaje(
            docente: $this->docenteA,
            mensajeUsuario: 'Ayúdame a estructurar el primer parcial de matrices',
            grupoContextoId: $this->grupoDocenteA->id,
        );

        $conversacion = $resultado['conversacion'];
        $mensajeUsuario = $resultado['mensaje_usuario'];
        $mensajeAsistente = $resultado['mensaje_asistente'];

        $this->assertSame($this->docenteA->id, $conversacion->docente_id);
        $this->assertSame($this->grupoDocenteA->id, $conversacion->grupo_contexto_id);
        $this->assertSame('Ayúdame a estructurar el primer parcial de matrices', $conversacion->titulo);
        $this->assertSame(2, $conversacion->mensajes_count);
        $this->assertNotNull($conversacion->ultima_interaccion_at);

        $this->assertSame(IaMensaje::ROL_USER, $mensajeUsuario->rol);
        $this->assertSame(IaMensaje::ROL_ASSISTANT, $mensajeAsistente->rol);
        $this->assertSame('Puedes organizar el parcial en tres secciones claras.', $mensajeAsistente->contenido);
        $this->assertNull($resultado['alerta_presupuesto']);

        $consumo = IaConsumo::query()->first();
        $this->assertNotNull($consumo);
        $this->assertSame($this->docenteA->id, $consumo->docente_id);
        $this->assertSame($conversacion->id, $consumo->conversacion_id);
        $this->assertSame($mensajeAsistente->id, $consumo->mensaje_id);
        $this->assertSame(IaConsumo::OPERACION_CHAT_SIMPLE, $consumo->tipo_operacion);
        $this->assertSame('deepseek', $consumo->proveedor);
        $this->assertSame('deepseek-chat', $consumo->modelo);
        $this->assertSame(250, $consumo->tokens_entrada);
        $this->assertSame(100, $consumo->tokens_salida);
        $this->assertSame(350, $consumo->tokens_total);
        $this->assertSame(IaConsumo::FUENTE_ESTIMADO_LOCAL, $consumo->fuente_precio);
        $this->assertSame(IaConsumo::ESTADO_EXITOSO, $consumo->estado);

        Http::assertSent(function (Request $request): bool {
            $system = $request->data()['messages'][0]['content'] ?? '';

            return str_contains($system, 'Álgebra Lineal')
                && str_contains($system, 'Semestre: 2')
                && ! str_contains($system, 'Estudiante Confidencial PII')
                && ! str_contains($system, 'confidencial.pii@ejemplo.test')
                && ! str_contains($system, '3001234567');
        });

        // Segundo mensaje conserva el título generado e incrementa el contador.
        $segundo = $orquestador->enviarMensaje(
            docente: $this->docenteA,
            mensajeUsuario: '¿Cuántas preguntas recomiendas?',
            conversacionId: $conversacion->id,
        );

        $this->assertSame('Ayúdame a estructurar el primer parcial de matrices', $segundo['conversacion']->titulo);
        $this->assertSame(4, $segundo['conversacion']->mensajes_count);
    }

    public function test_rechaza_envio_cuando_asistente_esta_deshabilitado(): void
    {
        Config::set('ia.habilitado', false);
        Http::fake();

        $orquestador = app(AsistenteOrquestadorService::class);

        $this->expectException(ValidationException::class);

        try {
            $orquestador->enviarMensaje($this->docenteA, 'Hola asistente');
        } finally {
            Http::assertNothingSent();
            $this->assertSame(0, IaConversacion::count());
            $this->assertSame(0, IaMensaje::count());
        }
    }

    public function test_valida_mensaje_vacio_y_exceso_de_caracteres(): void
    {
        Config::set('ia.contexto.max_caracteres_mensaje_usuario', 20);
        Http::fake();

        $orquestador = app(AsistenteOrquestadorService::class);

        try {
            $orquestador->enviarMensaje($this->docenteA, '   ');
            $this->fail('Debió rechazar mensaje vacío.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('mensaje', $e->errors());
        }

        try {
            $orquestador->enviarMensaje($this->docenteA, str_repeat('a', 21));
            $this->fail('Debió rechazar mensaje que excede el máximo de caracteres.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('mensaje', $e->errors());
        }

        Http::assertNothingSent();
    }

    public function test_recorte_estricto_de_ventana_conservando_ultimo_mensaje_del_usuario(): void
    {
        Config::set('ia.contexto.max_mensajes_ventana', 4);
        Config::set('ia.contexto.max_caracteres_historial', 55);

        $orquestador = app(AsistenteOrquestadorService::class);
        $conversacion = $orquestador->crearConversacion(
            docente: $this->docenteA,
            grupoContextoId: $this->grupoDocenteA->id,
            titulo: 'Ventana estricta',
        );
        $conversacion->update(['resumen_contexto' => 'Resumen previo sobre matrices inversas.']);

        $m1 = IaMensaje::create([
            'conversacion_id' => $conversacion->id,
            'rol' => IaMensaje::ROL_USER,
            'contenido' => str_repeat('1', 25),
        ]);
        $m2 = IaMensaje::create([
            'conversacion_id' => $conversacion->id,
            'rol' => IaMensaje::ROL_ASSISTANT,
            'contenido' => str_repeat('2', 25),
        ]);
        $m3 = IaMensaje::create([
            'conversacion_id' => $conversacion->id,
            'rol' => IaMensaje::ROL_USER,
            'contenido' => str_repeat('3', 25),
        ]);
        $m4 = IaMensaje::create([
            'conversacion_id' => $conversacion->id,
            'rol' => IaMensaje::ROL_ASSISTANT,
            'contenido' => str_repeat('4', 25),
        ]);
        $m5 = IaMensaje::create([
            'conversacion_id' => $conversacion->id,
            'rol' => IaMensaje::ROL_USER,
            'contenido' => str_repeat('5', 25),
        ]);

        // Ventana de 4 toma [m2, m3, m4, m5]. Presupuesto de 55 chars toma m5 (25) + m4 (25) = 50 <= 55; m3 (25) excede 55.
        $contexto = $orquestador->construirMensajesContexto($conversacion);

        $this->assertSame(MensajeIa::ROL_SYSTEM, $contexto[0]->rol);
        $this->assertStringContainsString('inyección de prompts', $contexto[0]->contenido);
        $this->assertStringContainsString('Resumen previo sobre matrices inversas.', $contexto[0]->contenido);
        $this->assertStringContainsString('Álgebra Lineal', $contexto[0]->contenido);

        $contenidosHistorial = array_map(
            static fn (MensajeIa $msg): ?string => $msg->contenido,
            array_slice($contexto, 1),
        );

        $this->assertSame([$m4->contenido, $m5->contenido], $contenidosHistorial);
        $this->assertNotContains($m1->contenido, $contenidosHistorial);
        $this->assertNotContains($m2->contenido, $contenidosHistorial);
        $this->assertNotContains($m3->contenido, $contenidosHistorial);

        // Incluso si el último mensaje del usuario supera max_caracteres_historial, siempre se conserva.
        Config::set('ia.contexto.max_caracteres_historial', 10);
        $contextoAjustado = $orquestador->construirMensajesContexto($conversacion);
        $historialAjustado = array_slice($contextoAjustado, 1);

        $this->assertCount(1, $historialAjustado);
        $this->assertSame($m5->contenido, $historialAjustado[0]->contenido);
    }

    public function test_rechaza_conversacion_ajena_archivada_y_grupo_ajeno(): void
    {
        Http::fake();
        $orquestador = app(AsistenteOrquestadorService::class);

        $conversacionAjena = $orquestador->crearConversacion($this->docenteB, $this->grupoDocenteB->id);

        // Conversación ajena
        try {
            $orquestador->enviarMensaje($this->docenteA, 'Intento acceso', conversacionId: $conversacionAjena->id);
            $this->fail('Debió rechazar conversación ajena.');
        } catch (ModelNotFoundException) {
            $this->assertTrue(true);
        }

        // Grupo ajeno al crear o enviar
        try {
            $orquestador->crearConversacion($this->docenteA, $this->grupoDocenteB->id);
            $this->fail('Debió rechazar grupo ajeno al crear conversación.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        try {
            $orquestador->enviarMensaje($this->docenteA, 'Hola', grupoContextoId: $this->grupoDocenteB->id);
            $this->fail('Debió rechazar grupo ajeno al enviar mensaje.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // Conversación archivada
        $propia = $orquestador->crearConversacion($this->docenteA, $this->grupoDocenteA->id);
        $orquestador->archivarConversacion($this->docenteA, $propia->id);

        try {
            $orquestador->enviarMensaje($this->docenteA, 'Mensaje a archivada', conversacionId: $propia->id);
            $this->fail('Debió rechazar conversación archivada.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('conversacion', $e->errors());
        }

        Http::assertNothingSent();
    }

    public function test_archivar_y_eliminar_conversacion_propia_conservando_ia_consumos(): void
    {
        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Respuesta guardada'],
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

        $orquestador = app(AsistenteOrquestadorService::class);
        $resultado = $orquestador->enviarMensaje($this->docenteA, 'Prueba de borrado');
        $conversacion = $resultado['conversacion'];

        $archivada = $orquestador->archivarConversacion($this->docenteA, $conversacion->id);
        $this->assertTrue($archivada->estaArchivada());

        // Otro docente no puede archivar ni eliminar
        try {
            $orquestador->eliminarConversacion($this->docenteB, $conversacion->id);
            $this->fail('No debe permitir eliminar conversación ajena.');
        } catch (ModelNotFoundException) {
            $this->assertTrue(true);
        }

        $orquestador->eliminarConversacion($this->docenteA, $conversacion->id);

        $this->assertDatabaseMissing('ia_conversaciones', ['id' => $conversacion->id]);
        $this->assertSame(0, IaMensaje::where('conversacion_id', $conversacion->id)->count());

        $consumo = IaConsumo::query()->first();
        $this->assertNotNull($consumo);
        $this->assertNull($consumo->conversacion_id);
        $this->assertNull($consumo->mensaje_id);
        $this->assertSame($this->docenteA->id, $consumo->docente_id);
    }

    public function test_registra_estado_fallido_y_sanea_errores_del_proveedor(): void
    {
        $claveSecreta = 'sk-orquestador-secreto-456';
        Config::set('ia.proveedores.deepseek.api_key', $claveSecreta);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'error' => [
                    'message' => "Fallo temporal con clave {$claveSecreta} y Bearer tok_privado_999",
                ],
            ], 503),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);

        try {
            $orquestador->enviarMensaje($this->docenteA, '¿Qué temas faltan?');
            $this->fail('Debió lanzar ErrorProveedorIaException.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame(ErrorProveedorIaException::CATEGORIA_RECUPERABLE, $e->categoria);
            $this->assertSame('error_servidor', $e->codigoError);
            $this->assertStringNotContainsString($claveSecreta, $e->getMessage());
            $this->assertStringNotContainsString('tok_privado_999', $e->getMessage());
        }

        $consumo = IaConsumo::query()->first();
        $this->assertNotNull($consumo);
        $this->assertSame(IaConsumo::ESTADO_FALLIDO, $consumo->estado);
        $this->assertSame('error_servidor', $consumo->error_codigo);
        $this->assertSame('deepseek', $consumo->proveedor);
        $this->assertSame('deepseek-chat', $consumo->modelo);
        $this->assertIsArray($consumo->intentos_json);

        $serializado = json_encode($consumo->intentos_json, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($claveSecreta, $serializado);
        $this->assertStringNotContainsString('tok_privado_999', $serializado);
    }

    public function test_presupuesto_temporal_modo_bloquear_no_deja_mensaje_huerfano(): void
    {
        Config::set('ia.presupuesto_temporal.habilitado', true);
        Config::set('ia.presupuesto_temporal.limite_usd', 1.00);
        Config::set('ia.presupuesto_temporal.periodo', 'mensual');
        Config::set('ia.presupuesto_temporal.accion_al_superar', 'bloquear');

        // Consumo previo global que alcanza el límite.
        IaConsumo::create([
            'docente_id' => $this->docenteB->id,
            'tipo_operacion' => IaConsumo::OPERACION_CHAT_SIMPLE,
            'proveedor' => 'deepseek',
            'modelo' => 'deepseek-chat',
            'costo_usd' => 1.000000,
            'fuente_precio' => IaConsumo::FUENTE_ESTIMADO_LOCAL,
            'estado' => IaConsumo::ESTADO_EXITOSO,
        ]);

        Http::fake();
        $orquestador = app(AsistenteOrquestadorService::class);
        $conversacion = $orquestador->crearConversacion($this->docenteA);

        try {
            $orquestador->enviarMensaje(
                docente: $this->docenteA,
                mensajeUsuario: 'Este mensaje no debe persistirse',
                conversacionId: $conversacion->id,
            );
            $this->fail('Debió bloquear por presupuesto temporal superado.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame(ErrorProveedorIaException::CATEGORIA_DEFINITIVO, $e->categoria);
            $this->assertSame('presupuesto_temporal_superado', $e->codigoError);
        }

        Http::assertNothingSent();
        $this->assertSame(0, IaMensaje::count());

        $bloqueo = IaConsumo::query()
            ->where('estado', IaConsumo::ESTADO_BLOQUEADO_LIMITE)
            ->first();

        $this->assertNotNull($bloqueo);
        $this->assertSame($this->docenteA->id, $bloqueo->docente_id);
        $this->assertSame($conversacion->id, $bloqueo->conversacion_id);
        $this->assertSame('presupuesto_temporal_superado', $bloqueo->error_codigo);
    }

    public function test_presupuesto_temporal_modo_alertar_permite_enviar_con_alerta(): void
    {
        Config::set('ia.presupuesto_temporal.habilitado', true);
        Config::set('ia.presupuesto_temporal.limite_usd', 0.50);
        Config::set('ia.presupuesto_temporal.periodo', 'diario');
        Config::set('ia.presupuesto_temporal.accion_al_superar', 'alertar');

        IaConsumo::create([
            'docente_id' => $this->docenteA->id,
            'tipo_operacion' => IaConsumo::OPERACION_CHAT_SIMPLE,
            'proveedor' => 'deepseek',
            'modelo' => 'deepseek-chat',
            'costo_usd' => 0.750000,
            'fuente_precio' => IaConsumo::FUENTE_ESTIMADO_LOCAL,
            'estado' => IaConsumo::ESTADO_EXITOSO,
        ]);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Respuesta con alerta'],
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

        $orquestador = app(AsistenteOrquestadorService::class);
        $resultado = $orquestador->enviarMensaje($this->docenteA, 'Genera resumen breve');

        $this->assertNotNull($resultado['alerta_presupuesto']);
        $this->assertStringContainsString('diario', $resultado['alerta_presupuesto']);
        $this->assertSame('Respuesta con alerta', $resultado['mensaje_asistente']->contenido);
        $this->assertSame(
            1,
            IaConsumo::where('estado', IaConsumo::ESTADO_EXITOSO)->where('conversacion_id', $resultado['conversacion']->id)->count()
        );
    }

    public function test_consumo_actual_respeta_periodo_bogota_y_resuelve_modelo_por_operacion(): void
    {
        Config::set('ia.presupuesto_temporal.periodo', 'diario');
        Config::set('ia.modelos_por_operacion.generacion_contenido', 'deepseek-reasoner');

        // Consumo de ayer en America/Bogota no debe sumar al periodo diario actual.
        $consumoAyer = IaConsumo::create([
            'docente_id' => $this->docenteA->id,
            'tipo_operacion' => IaConsumo::OPERACION_CHAT_SIMPLE,
            'proveedor' => 'deepseek',
            'modelo' => 'deepseek-chat',
            'costo_usd' => 3.500000,
            'fuente_precio' => IaConsumo::FUENTE_ESTIMADO_LOCAL,
            'estado' => IaConsumo::ESTADO_EXITOSO,
        ]);
        $consumoAyer->forceFill([
            'created_at' => Carbon::now('America/Bogota')->subDay()->utc(),
        ])->saveQuietly();

        $observabilidad = app(ObservabilidadLimitesIaService::class);
        $this->assertSame(0.0, $observabilidad->consumoActualPeriodo());

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-reasoner',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Borrador generado'],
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

        $orquestador = app(AsistenteOrquestadorService::class);
        $resultado = $orquestador->enviarMensaje(
            docente: $this->docenteA,
            mensajeUsuario: 'Diseña 3 preguntas de álgebra',
            tipoOperacion: IaConsumo::OPERACION_GENERACION_CONTENIDO,
        );

        Http::assertSent(fn (Request $request): bool => ($request->data()['model'] ?? null) === 'deepseek-reasoner');
        $this->assertSame('deepseek-reasoner', $resultado['respuesta']->modelo);
    }
}
