<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\AsistenteIa;
use App\Livewire\Docente\NotificacionesMonitoreo;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\EvaluacionDigital;
use App\Models\EvaluacionDigitalIntento;
use App\Models\EvaluacionDigitalMonitoreoLog;
use App\Models\Grupo;
use App\Models\IaConsumo;
use App\Models\IaConversacion;
use App\Models\IaMensaje;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class AsistenteIaUiTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $usuarioDocenteA;

    private Docente $docenteA;

    private User $usuarioDocenteB;

    private Docente $docenteB;

    private User $usuarioEstudiante;

    private Estudiante $estudiante;

    private Grupo $grupoDocenteA;

    private Grupo $grupoDocenteB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocenteA = User::factory()->create([
            'name' => 'María Fernanda López',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create([
            'user_id' => $this->usuarioDocenteA->id,
        ]);

        $this->usuarioDocenteB = User::factory()->create([
            'name' => 'Carlos Pérez',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create([
            'user_id' => $this->usuarioDocenteB->id,
        ]);

        $this->usuarioEstudiante = User::factory()->create([
            'name' => 'Ana Estudiante',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante = Estudiante::create([
            'user_id' => $this->usuarioEstudiante->id,
            'carrera' => 'Ingeniería de Sistemas',
        ]);

        $materia = Materia::create(['nombre' => 'Arquitectura de Software']);

        $this->grupoDocenteA = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
            'jornada' => 'Diurna',
            'dia_clase' => 'Lunes',
        ]);

        $this->grupoDocenteB = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteB->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
            'jornada' => 'Nocturna',
            'dia_clase' => 'Martes',
        ]);

        $this->grupoDocenteA->estudiantes()->attach($this->estudiante->id);

        Config::set('ia.habilitado', true);
        Config::set('ia.proveedores.deepseek.api_key', 'sk-docente-ui-test-key');
        Config::set('ia.presupuesto_temporal.habilitado', true);
        Config::set('ia.presupuesto_temporal.limite_usd', 5.0);
        Config::set('ia.presupuesto_temporal.periodo', 'mensual');
        Config::set('ia.presupuesto_temporal.accion_al_superar', 'bloquear');
    }

    public function test_docente_ve_el_asistente_en_sus_apartados_y_estudiante_no_lo_ve_ni_puede_usarlo(): void
    {
        $this->actingAs($this->usuarioDocenteA)
            ->get(route('docente.dashboard'))
            ->assertOk()
            ->assertSeeLivewire(AsistenteIa::class)
            ->assertSee('id="docente-asistente-ia-root"', false)
            ->assertSee('Asistente de Portal Estudio');

        $this->actingAs($this->usuarioDocenteA)
            ->get(route('docente.guias-estudio'))
            ->assertOk()
            ->assertSeeLivewire(AsistenteIa::class)
            ->assertSee('id="docente-asistente-ia-root"', false);

        $this->actingAs($this->usuarioDocenteA)
            ->get(route('docente.grupo.notas', $this->grupoDocenteA->id))
            ->assertOk()
            ->assertSeeLivewire(AsistenteIa::class);

        $this->actingAs($this->usuarioEstudiante)
            ->get(route('estudiante.dashboard'))
            ->assertOk()
            ->assertDontSeeLivewire(AsistenteIa::class)
            ->assertDontSee('docente-asistente-ia-root', false)
            ->assertDontSee('Asistente de Portal Estudio');

        // Estudiante autenticado no puede invocar acciones de AsistenteIa (403).
        $this->actingAs($this->usuarioEstudiante);

        foreach ([
            ['cargarSiNecesario', []],
            ['seleccionarConversacion', [1]],
            ['nuevaConversacion', []],
            ['usarSugerencia', ['Hola']],
            ['enviarMensaje', []],
            ['archivarConversacion', [1]],
            ['eliminarConversacion', [1]],
            ['alternarArchivadas', []],
        ] as [$metodo, $params]) {
            Livewire::test(AsistenteIa::class)
                ->call($metodo, ...$params)
                ->assertForbidden();
        }

        // Invitado tampoco puede invocar acciones (403).
        auth()->logout();

        Livewire::test(AsistenteIa::class)
            ->call('cargarSiNecesario')
            ->assertForbidden();

        Livewire::test(AsistenteIa::class)
            ->set('mensajeInput', 'Intento sin sesión')
            ->call('enviarMensaje')
            ->assertForbidden();

        // Docente sin registro en tabla docentes tampoco (403).
        $docenteSinPerfil = User::factory()->create([
            'role_id' => $this->rolDocente->id,
        ]);
        $this->actingAs($docenteSinPerfil);

        Livewire::test(AsistenteIa::class)
            ->call('cargarSiNecesario')
            ->assertForbidden();
    }

    public function test_montar_en_estado_minimizado_ejecuta_cero_consultas_sql_a_tablas_ia(): void
    {
        IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Hilo previo que no debe cargarse al montar',
            'mensajes_count' => 1,
            'ultima_interaccion_at' => now(),
        ]);

        $this->actingAs($this->usuarioDocenteA);

        DB::flushQueryLog();
        DB::enableQueryLog();

        Livewire::test(AsistenteIa::class, ['grupoContextoId' => $this->grupoDocenteA->id])
            ->assertSet('cargado', false)
            ->assertSet('nombreDocente', 'María Fernanda López')
            ->assertSet('inicialesDocente', 'MF')
            ->assertSet('grupoContextoId', $this->grupoDocenteA->id)
            ->assertSet('iaHabilitada', true)
            ->assertSet('conversaciones', [])
            ->assertSet('mensajes', []);

        $queriesComponente = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queriesComponente);

        // En carga de página completa tampoco debe consultar tablas ia_*.
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->get(route('docente.dashboard'))->assertOk();

        $queriesDashboard = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $sql): bool => str_contains($sql, 'ia_'))
            ->values();
        DB::disableQueryLog();

        $this->assertCount(0, $queriesDashboard);
    }

    public function test_carga_perezosa_recupera_conversaciones_propias_y_sesion_o_mas_reciente_sin_reconsultar(): void
    {
        $convAntigua = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Conversación Antigua',
            'mensajes_count' => 1,
            'ultima_interaccion_at' => now()->subHours(2),
        ]);
        IaMensaje::create([
            'conversacion_id' => $convAntigua->id,
            'rol' => IaMensaje::ROL_USER,
            'contenido' => 'Mensaje antiguo',
        ]);

        $convReciente = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Conversación Reciente',
            'mensajes_count' => 2,
            'ultima_interaccion_at' => now(),
        ]);
        IaMensaje::create([
            'conversacion_id' => $convReciente->id,
            'rol' => IaMensaje::ROL_USER,
            'contenido' => 'Pregunta reciente',
        ]);
        IaMensaje::create([
            'conversacion_id' => $convReciente->id,
            'rol' => IaMensaje::ROL_ASSISTANT,
            'contenido' => 'Respuesta reciente',
        ]);

        $convAjena = IaConversacion::create([
            'docente_id' => $this->docenteB->id,
            'titulo' => 'Conversación Privada Docente B',
            'mensajes_count' => 1,
            'ultima_interaccion_at' => now(),
        ]);
        IaMensaje::create([
            'conversacion_id' => $convAjena->id,
            'rol' => IaMensaje::ROL_USER,
            'contenido' => 'Dato confidencial de B',
        ]);

        $this->actingAs($this->usuarioDocenteA);

        // Caso 1: sesión apunta a conversación propia activa -> recupera esa.
        session(['docente_ia_conversacion_activa' => $convAntigua->id]);

        $componente = Livewire::test(AsistenteIa::class)
            ->call('cargarSiNecesario')
            ->assertSet('cargado', true)
            ->assertSet('conversacionActivaId', $convAntigua->id)
            ->assertSee('Mensaje antiguo')
            ->assertDontSee('Conversación Privada Docente B')
            ->assertDontSee('Dato confidencial de B');

        $this->assertCount(2, $componente->get('conversaciones'));

        // Segunda llamada con $cargado === true no debe ejecutar consultas SQL a ia_*.
        DB::flushQueryLog();
        DB::enableQueryLog();
        $componente->call('cargarSiNecesario');
        $queriesExtra = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $sql): bool => str_contains($sql, 'ia_'))
            ->values();
        DB::disableQueryLog();

        $this->assertCount(0, $queriesExtra);

        // Caso 2: sesión apunta a conversación ajena -> ignora y cae en la más reciente activa.
        session(['docente_ia_conversacion_activa' => $convAjena->id]);

        Livewire::test(AsistenteIa::class)
            ->call('cargarSiNecesario')
            ->assertSet('conversacionActivaId', $convReciente->id)
            ->assertSee('Pregunta reciente')
            ->assertSee('Respuesta reciente')
            ->assertDontSee('Dato confidencial de B');

        $this->assertSame($convReciente->id, session('docente_ia_conversacion_activa'));

        // Caso 3: sesión apunta a conversación propia archivada -> ignora y cae en la más reciente activa.
        $convAntigua->forceFill(['archivada_at' => now()])->save();
        session(['docente_ia_conversacion_activa' => $convAntigua->id]);

        Livewire::test(AsistenteIa::class)
            ->call('cargarSiNecesario')
            ->assertSet('conversacionActivaId', $convReciente->id);
    }

    public function test_propiedades_locked_no_pueden_ser_manipuladas_desde_cliente(): void
    {
        $this->actingAs($this->usuarioDocenteA);

        foreach ([
            ['cargado', true],
            ['iaHabilitada', false],
            ['grupoContextoId', $this->grupoDocenteB->id],
            ['conversacionActivaId', 999],
            ['mostrarArchivadas', true],
            ['nombreDocente', 'Otro'],
        ] as [$propiedad, $valor]) {
            try {
                Livewire::test(AsistenteIa::class)
                    ->set($propiedad, $valor);
                $this->fail("La propiedad Locked '{$propiedad}' no debió permitir edición.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_flujo_de_envio_sugerencia_nueva_conversacion_y_alerta_presupuesto(): void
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
            'costo_usd' => 0.75,
            'fuente_precio' => IaConsumo::FUENTE_ESTIMADO_LOCAL,
            'estado' => IaConsumo::ESTADO_EXITOSO,
        ]);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::sequence()
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Puedes crear ponderaciones desde Configuración.',
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => [
                        'prompt_tokens' => 80,
                        'completion_tokens' => 40,
                        'total_tokens' => 120,
                    ],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Las guías se publican desde el panel izquierdo.',
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => [
                        'prompt_tokens' => 60,
                        'completion_tokens' => 30,
                        'total_tokens' => 90,
                    ],
                ], 200),
        ]);

        $this->actingAs($this->usuarioDocenteA);

        $componente = Livewire::test(AsistenteIa::class, ['grupoContextoId' => $this->grupoDocenteA->id])
            ->set('mensajeInput', '¿Cómo configuro los porcentajes del grupo?')
            ->call('enviarMensaje')
            ->assertSet('mensajeInput', '')
            ->assertSet('errorAsistente', null)
            ->assertDispatched('asistente-ia-scroll-abajo')
            ->assertSee('¿Cómo configuro los porcentajes del grupo?')
            ->assertSee('Puedes crear ponderaciones desde Configuración.');

        $conversacionId = $componente->get('conversacionActivaId');
        $this->assertNotNull($conversacionId);
        $this->assertSame($conversacionId, session('docente_ia_conversacion_activa'));
        $this->assertStringContainsString('límite de presupuesto', (string) $componente->get('alertaPresupuesto'));
        $this->assertCount(2, $componente->get('mensajes'));
        $this->assertCount(1, $componente->get('conversaciones'));

        // nuevaConversacion limpia estado y sesión sin crear registros vacíos en BD.
        $componente->call('nuevaConversacion')
            ->assertSet('conversacionActivaId', null)
            ->assertSet('mensajes', [])
            ->assertSet('alertaPresupuesto', null);

        $this->assertNull(session('docente_ia_conversacion_activa'));
        $this->assertSame(1, IaConversacion::count());

        // usarSugerencia inicia una nueva conversación al enviar.
        $componente->call('usarSugerencia', 'Explicarme cómo usar las guías')
            ->assertSet('mensajeInput', '')
            ->assertDispatched('asistente-ia-scroll-abajo')
            ->assertSee('Explicarme cómo usar las guías')
            ->assertSee('Las guías se publican desde el panel izquierdo.');

        $this->assertSame(2, IaConversacion::count());
        $this->assertNotSame($conversacionId, $componente->get('conversacionActivaId'));
    }

    public function test_aislamiento_docente_b_no_puede_seleccionar_archivar_ni_eliminar_de_docente_a(): void
    {
        $convA = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Hilo Privado A',
            'mensajes_count' => 1,
            'ultima_interaccion_at' => now(),
        ]);
        IaMensaje::create([
            'conversacion_id' => $convA->id,
            'rol' => IaMensaje::ROL_USER,
            'contenido' => 'Contenido secreto del docente A',
        ]);

        $this->actingAs($this->usuarioDocenteB);

        Livewire::test(AsistenteIa::class)
            ->call('seleccionarConversacion', $convA->id)
            ->assertSet('conversacionActivaId', null)
            ->assertSet('mensajes', [])
            ->assertSet('errorAsistente', 'No se encontró la conversación solicitada.')
            ->assertDontSee('Hilo Privado A')
            ->assertDontSee('Contenido secreto del docente A');

        Livewire::test(AsistenteIa::class)
            ->call('archivarConversacion', $convA->id)
            ->assertSet('errorAsistente', 'No se encontró la conversación solicitada.');

        Livewire::test(AsistenteIa::class)
            ->call('eliminarConversacion', $convA->id)
            ->assertSet('errorAsistente', 'No se encontró la conversación solicitada.');

        $convA->refresh();
        $this->assertNull($convA->archivada_at);
        $this->assertDatabaseHas('ia_conversaciones', ['id' => $convA->id]);
        $this->assertSame(1, IaMensaje::where('conversacion_id', $convA->id)->count());
    }

    public function test_archivar_y_eliminar_conversacion_propia_conserva_ia_consumos(): void
    {
        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Respuesta registrada'],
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

        $this->actingAs($this->usuarioDocenteA);

        $componente = Livewire::test(AsistenteIa::class)
            ->set('mensajeInput', 'Conversación para archivar y eliminar')
            ->call('enviarMensaje');

        $convId = (int) $componente->get('conversacionActivaId');
        $this->assertGreaterThan(0, $convId);
        $this->assertSame(1, IaConsumo::where('conversacion_id', $convId)->count());

        // Archivar: si era la activa limpia selección/sesión y desaparece de activas.
        $componente->call('archivarConversacion', $convId)
            ->assertSet('conversacionActivaId', null)
            ->assertSet('mensajes', [])
            ->assertSet('conversaciones', []);

        $this->assertNull(session('docente_ia_conversacion_activa'));
        $this->assertNotNull(IaConversacion::find($convId)?->archivada_at);

        // alternarArchivadas muestra archivadas en la lista.
        $componente->call('alternarArchivadas')
            ->assertSet('mostrarArchivadas', true);

        $lista = $componente->get('conversaciones');
        $this->assertCount(1, $lista);
        $this->assertSame($convId, $lista[0]['id']);
        $this->assertTrue($lista[0]['archivada']);

        // Seleccionar nuevamente y luego eliminar: borra mensajes y conserva ia_consumos.
        $componente->call('seleccionarConversacion', $convId)
            ->assertSet('conversacionActivaId', $convId)
            ->assertSee('Respuesta registrada')
            ->call('eliminarConversacion', $convId)
            ->assertSet('conversacionActivaId', null)
            ->assertSet('mensajes', [])
            ->assertSet('conversaciones', []);

        $this->assertNull(session('docente_ia_conversacion_activa'));
        $this->assertDatabaseMissing('ia_conversaciones', ['id' => $convId]);
        $this->assertSame(0, IaMensaje::where('conversacion_id', $convId)->count());

        $consumo = IaConsumo::query()->first();
        $this->assertNotNull($consumo);
        $this->assertSame($this->docenteA->id, $consumo->docente_id);
        $this->assertNull($consumo->conversacion_id);
        $this->assertNull($consumo->mensaje_id);
    }

    public function test_manejo_seguro_de_errores_no_expone_api_key_ni_stacktrace_en_401_ni_500(): void
    {
        $claveSecreta = 'sk-super-secreta-never-expose-987654';
        Config::set('ia.proveedores.deepseek.api_key', $claveSecreta);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::sequence()
                ->push([
                    'error' => [
                        'message' => "Unauthorized with key {$claveSecreta} and Bearer tok_secreto_abc",
                    ],
                ], 401)
                ->push([
                    'error' => [
                        'message' => "Internal failure using {$claveSecreta} at stack trace #0",
                    ],
                ], 500),
        ]);

        $this->actingAs($this->usuarioDocenteA);

        $componente401 = Livewire::test(AsistenteIa::class)
            ->set('mensajeInput', 'Primera prueba con error 401')
            ->call('enviarMensaje');

        $error401 = (string) $componente401->get('errorAsistente');
        $this->assertNotSame('', $error401);
        $this->assertStringNotContainsString($claveSecreta, $error401);
        $this->assertStringNotContainsString('tok_secreto_abc', $error401);
        $componente401->assertDontSee($claveSecreta)
            ->assertDontSee('tok_secreto_abc')
            ->assertDontSee('DEEPSEEK_API_KEY');

        $componente500 = Livewire::test(AsistenteIa::class)
            ->set('mensajeInput', 'Segunda prueba con error 500')
            ->call('enviarMensaje');

        $error500 = (string) $componente500->get('errorAsistente');
        $this->assertNotSame('', $error500);
        $this->assertStringNotContainsString($claveSecreta, $error500);
        $componente500->assertDontSee($claveSecreta)
            ->assertDontSee('stack trace #0');

        // También valida mensaje vacío e IA deshabilitada.
        Livewire::test(AsistenteIa::class)
            ->set('mensajeInput', '   ')
            ->call('enviarMensaje')
            ->assertSet('errorAsistente', 'El mensaje no puede estar vacío.');

        Config::set('ia.habilitado', false);

        Livewire::test(AsistenteIa::class)
            ->set('mensajeInput', 'Hola')
            ->call('enviarMensaje')
            ->assertSet('errorAsistente', 'El asistente de IA no está habilitado en este momento.');

        Config::set('ia.habilitado', true);

        // Conversación eliminada externamente (ModelNotFoundException) resetea estado y sesión.
        $convEliminada = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Conversación temporal',
            'mensajes_count' => 1,
            'ultima_interaccion_at' => now(),
        ]);
        IaMensaje::create([
            'conversacion_id' => $convEliminada->id,
            'rol' => IaMensaje::ROL_USER,
            'contenido' => 'Mensaje previo',
        ]);

        $compReset = Livewire::test(AsistenteIa::class)
            ->call('seleccionarConversacion', $convEliminada->id)
            ->assertSet('conversacionActivaId', $convEliminada->id);

        $convEliminada->delete();

        $compReset->set('mensajeInput', 'Segundo mensaje tras borrado')
            ->call('enviarMensaje')
            ->assertSet('conversacionActivaId', null)
            ->assertSet('mensajes', [])
            ->assertSet('errorAsistente', 'La conversación seleccionada ya no está disponible. Inicia una nueva conversación.');
        $this->assertNull(session('docente_ia_conversacion_activa'));

        // Grupo ajeno (AuthorizationException) muestra error seguro sin enviar al proveedor.
        Livewire::test(AsistenteIa::class, ['grupoContextoId' => $this->grupoDocenteB->id])
            ->set('mensajeInput', 'Consulta sobre grupo ajeno')
            ->call('enviarMensaje')
            ->assertSet('errorAsistente', 'No tienes autorización para usar el contexto seleccionado.');
    }

    public function test_renderizado_de_los_tres_modos_localstorage_layout_y_offset_monitoreo(): void
    {
        $this->actingAs($this->usuarioDocenteA);

        // Respuesta de dashboard docente incluye layout + 3 modos + contratos JS/localStorage.
        $respuesta = $this->get(route('docente.dashboard'));
        $respuesta->assertOk()
            ->assertSee('data-asistente-modo="minimizado"', false)
            ->assertSee('window.establecerSidebarDocente', false)
            ->assertSee('window.toggleSidebarDocente', false)
            ->assertSee('portal_estudio_ia_vista_modo', false)
            ->assertSee('portal_estudio_ia_burbuja_pos', false)
            ->assertSee('portal_estudio_ia_panel_ancho', false)
            ->assertSee('setPointerCapture', false)
            ->assertSee('Asistente de Portal Estudio')
            ->assertSee('¡Hola, María Fernanda López! Soy tu asistente de Portal Estudio. ¿En qué puedo ayudarte hoy?')
            ->assertSee('Portal Estudio puede cometer errores. Verifica la información.')
            ->assertSee('<textarea', false)
            ->assertSee('x-ref="inputMensajeIa"', false)
            ->assertSee('rows="1"', false)
            ->assertSee('wire:model="mensajeInput"', false)
            ->assertDontSee('wire:model.live="mensajeInput"', false)
            ->assertSee('ajustarAlturaInput', false)
            ->assertSee('enviarFormulario()', false)
            ->assertSee('mensajePendienteTexto', false)
            ->assertSee('x-ref="panelAsistenteIa"', false)
            ->assertSee('min-h-0', false)
            ->assertSee('estabaCercaDelFinal', false)
            ->assertSee('Nueva')
            ->assertSee('Explicarme cómo usar las guías')
            ->assertSee('Cómo configurar ponderaciones')
            ->assertSee('Resumen de mi trabajo docente');

        // Verifica que NotificacionesMonitoreo use bottom: 5.5rem y z-index: 60 al renderizar alertas.
        Carbon::setTestNow(Carbon::parse('2026-11-20 18:50:00', 'UTC'));

        try {
            $eval = EvaluacionDigital::create([
                'grupo_id' => $this->grupoDocenteA->id,
                'docente_id' => $this->docenteA->id,
                'titulo' => 'Parcial Monitoreo Offset',
                'tipo' => EvaluacionDigital::TIPO_PARCIAL,
                'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
                'fecha' => '2026-11-20',
                'hora_inicio' => '13:00',
                'hora_fin' => '15:00',
                'estado' => EvaluacionDigital::ESTADO_PUBLICADA,
                'publicada_at' => now(),
            ]);

            $intento = EvaluacionDigitalIntento::create([
                'evaluacion_digital_id' => $eval->id,
                'estudiante_id' => $this->estudiante->id,
                'estado' => EvaluacionDigitalIntento::ESTADO_EN_CURSO,
                'iniciado_at' => now(),
            ]);

            $notifComponent = Livewire::test(NotificacionesMonitoreo::class);

            EvaluacionDigitalMonitoreoLog::create([
                'evaluacion_digital_id' => $eval->id,
                'intento_id' => $intento->id,
                'estudiante_id' => $this->estudiante->id,
                'tipo_evento' => EvaluacionDigitalMonitoreoLog::TIPO_CAMBIO_PESTANA,
                'descripcion' => 'Cambió de pestaña durante el examen',
                'es_alerta' => true,
            ]);

            $notifComponent->call('consultarAlertasRecientes')
                ->assertSee('position: fixed; bottom: 5.5rem; right: 1.25rem; z-index: 60;', false);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_envio_optimista_con_parametro_directo_limpia_en_exito_y_restaura_en_error_manteniendo_cero_sql(): void
    {
        $this->actingAs($this->usuarioDocenteA);

        // 1. Verificar 0 SQL al montar minimizado
        DB::flushQueryLog();
        DB::enableQueryLog();

        $componenteMin = Livewire::test(AsistenteIa::class);
        $queriesMontaje = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queriesMontaje);
        $componenteMin->assertSet('cargado', false);

        // 2. Envío con parámetro directo exitoso limpia mensajeInput y persiste el turno
        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::sequence()
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Respuesta directa al mensaje optimista.',
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => [
                        'prompt_tokens' => 50,
                        'completion_tokens' => 25,
                        'total_tokens' => 75,
                    ],
                ], 200)
                ->push([
                    'error' => [
                        'message' => 'Internal server error',
                    ],
                ], 500),
        ]);

        $componente = Livewire::test(AsistenteIa::class, ['grupoContextoId' => $this->grupoDocenteA->id])
            ->call('enviarMensaje', 'Instrucción larga enviada de manera optimista')
            ->assertSet('mensajeInput', '')
            ->assertSet('errorAsistente', null)
            ->assertDispatched('asistente-ia-scroll-abajo')
            ->assertSee('Instrucción larga enviada de manera optimista')
            ->assertSee('Respuesta directa al mensaje optimista.');

        // 3. Si falla el proveedor IA, restaura el texto en mensajeInput para que el docente no lo pierda
        $textoQueFalla = 'Instrucción extensa que no debe perderse ante un error del proveedor';

        $componente
            ->call('enviarMensaje', $textoQueFalla)
            ->assertSet('mensajeInput', $textoQueFalla);

        $this->assertNotSame('', (string) $componente->get('errorAsistente'));
    }
}
