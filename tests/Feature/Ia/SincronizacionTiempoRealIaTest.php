<?php

namespace Tests\Feature\Ia;

use App\Livewire\Docente\AsistenteIa;
use App\Livewire\Docente\Calendario;
use App\Livewire\Docente\GrupoActividades;
use App\Livewire\Docente\GuiasEstudio;
use App\Livewire\Docente\QuizParciales;
use App\Models\CalendarioEvento;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\IaConversacion;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\GuiaEstudioService;
use App\Services\Ia\DTOs\LlamadaHerramientaIa;
use App\Services\Ia\Herramientas\EjecutorHerramientasIa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SincronizacionTiempoRealIaTest extends TestCase
{
    use RefreshDatabase;

    private User $usuarioDocente;

    private Docente $docente;

    private Grupo $grupo;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');

        $rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->usuarioDocente = User::factory()->create([
            'name' => 'Profesora Clara Ríos',
            'email' => 'clara.sync@ejemplo.test',
            'role_id' => $rolDocente->id,
        ]);
        $this->docente = Docente::create(['user_id' => $this->usuarioDocente->id]);

        $materia = Materia::create(['nombre' => 'Programación Avanzada']);
        $this->grupo = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docente->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
            'jornada' => 'Diurna',
            'dia_clase' => 'Miércoles',
            'hora_inicio' => '08:00',
            'hora_fin' => '10:00',
        ]);

        Config::set('ia.habilitado', true);
    }

    public function test_confirmar_guia_despacha_evento_y_actualiza_guias_estudio_en_vivo(): void
    {
        $this->actingAs($this->usuarioDocente);

        $vistaGuias = Livewire::test(GuiasEstudio::class)
            ->assertDontSee('Guía Sincronizada en Vivo');

        $conversacion = $this->crearConversacion();
        $ejecutor = app(EjecutorHerramientasIa::class);

        $res = $ejecutor->ejecutarLlamada($this->docente, new LlamadaHerramientaIa(
            id: 'call_sync_guia',
            nombre: 'crear_borrador_guia_estudio',
            argumentos: [
                'titulo' => 'Guía Sincronizada en Vivo',
                'tema' => 'Patrones',
                'contenido_documento' => "# Patrones de Diseño\n\n## Singleton\n- Instancia única",
            ],
        ), $conversacion);

        $accionId = (int) json_decode($res->contenido, true)['accion_pendiente_id'];

        Livewire::test(AsistenteIa::class)
            ->call('seleccionarConversacion', $conversacion->id)
            ->call('confirmarAccionPendiente', $accionId)
            ->assertDispatched('ia-guias-estudio-actualizadas');

        $vistaGuias
            ->dispatch('ia-guias-estudio-actualizadas')
            ->assertSee('Guía Sincronizada en Vivo');
    }

    public function test_guardar_temario_en_chat_despacha_evento_y_actualiza_vista_temario_en_vivo(): void
    {
        $this->actingAs($this->usuarioDocente);

        $guia = app(GuiaEstudioService::class)->crearBorradorDesdeIa($this->docente, $this->grupo, [
            'titulo' => 'Guía de Arquitectura',
            'tema' => 'Capas',
            'contenido_documento' => "# Arquitectura\n\n## Capas\n- Presentación y dominio",
        ]);

        $vistaTemario = Livewire::test(GuiasEstudio::class, ['guia' => $guia->id])
            ->assertDontSee('Unidad Sincronizada por Chat');

        Config::set('ia.proveedor_principal', 'deepseek');
        Config::set('ia.proveedores.deepseek.api_key', 'sk-deepseek-test');
        Config::set('ia.proveedores.deepseek.base_url', 'https://api.deepseek.com');
        Config::set('ia.proveedores.deepseek.modelo', 'deepseek-chat');

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::sequence()
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [[
                                'id' => 'call_save_temario_live',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'guardar_temario_guia',
                                    'arguments' => json_encode([
                                        'guia_estudio_id' => $guia->id,
                                        'resumen' => 'Temario actualizado en vivo.',
                                        'unidades' => [[
                                            'titulo' => 'Unidad Sincronizada por Chat',
                                            'duracion_horas' => 2,
                                            'temas' => ['Separación de responsabilidades'],
                                        ]],
                                    ], JSON_UNESCAPED_UNICODE),
                                ],
                            ]],
                        ],
                        'finish_reason' => 'tool_calls',
                    ]],
                    'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 20, 'total_tokens' => 60],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Listo, tu temario quedó guardado.',
                        ],
                        'finish_reason' => 'stop',
                    ]],
                    'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 15, 'total_tokens' => 65],
                ], 200),
        ]);

        Livewire::test(AsistenteIa::class, ['grupoContextoId' => $this->grupo->id])
            ->call('enviarMensaje', "Guarda el temario de la guía {$guia->id}")
            ->assertDispatched('ia-guias-estudio-actualizadas');

        $vistaTemario
            ->dispatch('ia-guias-estudio-actualizadas')
            ->assertSee('Unidad Sincronizada por Chat');
    }

    public function test_confirmar_taller_y_quiz_despachan_eventos_y_actualizan_actividades_y_quizzes_en_vivo(): void
    {
        $this->actingAs($this->usuarioDocente);

        $vistaActividades = Livewire::test(GrupoActividades::class)
            ->assertDontSee('Taller PDF en Tiempo Real');

        $vistaQuizzes = Livewire::test(QuizParciales::class)
            ->assertDontSee('Quiz Digital en Tiempo Real');

        $conversacion = $this->crearConversacion();
        $ejecutor = app(EjecutorHerramientasIa::class);

        // 1. Borrador de taller PDF
        $resTaller = $ejecutor->ejecutarLlamada($this->docente, new LlamadaHerramientaIa(
            id: 'call_sync_taller',
            nombre: 'crear_borrador_taller',
            argumentos: [
                'titulo' => 'Taller PDF en Tiempo Real',
                'tipo' => 'taller',
                'descripcion' => 'Desarrolla los ejercicios del documento adjunto y sube tu solución.',
                'contenido_documento' => "# Taller de Práctica\n\n1. Implementar una cola circular.",
            ],
        ), $conversacion);

        $accionTallerId = (int) json_decode($resTaller->contenido, true)['accion_pendiente_id'];

        Livewire::test(AsistenteIa::class)
            ->call('seleccionarConversacion', $conversacion->id)
            ->call('confirmarAccionPendiente', $accionTallerId)
            ->assertDispatched('ia-actividades-actualizadas');

        $vistaActividades
            ->dispatch('ia-actividades-actualizadas')
            ->assertSee('Taller PDF en Tiempo Real');

        // 2. Borrador de quiz digital
        $resQuiz = $ejecutor->ejecutarLlamada($this->docente, new LlamadaHerramientaIa(
            id: 'call_sync_quiz',
            nombre: 'crear_borrador_evaluacion_digital',
            argumentos: [
                'titulo' => 'Quiz Digital en Tiempo Real',
                'tipo' => 'quiz',
                'fecha' => '2026-12-20',
                'hora_inicio' => '08:00',
                'hora_fin' => '09:00',
                'preguntas' => [
                    [
                        'enunciado' => '¿Qué es el polimorfismo?',
                        'tipo' => 'oracion',
                    ],
                ],
            ],
        ), $conversacion);

        $accionQuizId = (int) json_decode($resQuiz->contenido, true)['accion_pendiente_id'];

        Livewire::test(AsistenteIa::class)
            ->call('seleccionarConversacion', $conversacion->id)
            ->call('confirmarAccionPendiente', $accionQuizId)
            ->assertDispatched('ia-evaluaciones-digitales-actualizadas');

        $vistaQuizzes
            ->dispatch('ia-evaluaciones-digitales-actualizadas')
            ->assertSee('Quiz Digital en Tiempo Real');
    }

    public function test_calendario_se_actualiza_en_vivo_al_recibir_evento_ia_calendario_actualizado(): void
    {
        $this->actingAs($this->usuarioDocente);
        Carbon::setTestNow(Carbon::parse('2026-12-16 14:00:00', 'UTC'));

        try {
            $vistaCalendario = Livewire::test(Calendario::class)
                ->assertDontSee('Fecha Especial Sincronizada');

            CalendarioEvento::create([
                'docente_id' => $this->docente->id,
                'titulo' => 'Fecha Especial Sincronizada',
                'descripcion' => 'Registrada mientras el docente tenía el calendario abierto.',
                'fecha' => '2026-12-16',
                'hora_inicio' => '10:00:00',
                'tipo' => CalendarioEvento::TIPO_EVENTO,
                'alcance' => CalendarioEvento::ALCANCE_TODOS_GRUPOS,
                'es_importante' => true,
                'notificar_el_dia' => false,
            ]);

            $vistaCalendario
                ->dispatch('ia-calendario-actualizado')
                ->assertSee('Fecha Especial Sincronizada');
        } finally {
            Carbon::setTestNow();
        }
    }

    private function crearConversacion(): IaConversacion
    {
        return IaConversacion::create([
            'docente_id' => $this->docente->id,
            'espacio_tipo' => IaConversacion::ESPACIO_PERSONAL,
            'titulo' => 'Prueba sincronización en vivo',
            'grupo_contexto_id' => $this->grupo->id,
            'mensajes_count' => 0,
            'ultima_interaccion_at' => now(),
        ]);
    }
}
