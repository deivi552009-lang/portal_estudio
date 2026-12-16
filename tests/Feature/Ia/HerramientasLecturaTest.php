<?php

namespace Tests\Feature\Ia;

use App\Livewire\Docente\AsistenteIa;
use App\Models\Actividad;
use App\Models\CalendarioEvento;
use App\Models\Calificacion;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\EvaluacionDigitalIntento;
use App\Models\EvaluacionDigitalOpcion;
use App\Models\EvaluacionDigitalPregunta;
use App\Models\Grupo;
use App\Models\GuiaEstudio;
use App\Models\IaAccionPendiente;
use App\Models\IaConsumo;
use App\Models\IaConversacion;
use App\Models\IaMensaje;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\CalendarioService;
use App\Services\Ia\AsistenteOrquestadorService;
use App\Services\Ia\Contratos\ProveedorIaInterface;
use App\Services\Ia\DTOs\LlamadaHerramientaIa;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;
use App\Services\Ia\Herramientas\EjecutorHerramientasIa;
use App\Services\Ia\Herramientas\HerramientaIaInterface;
use App\Services\Ia\Herramientas\RegistroHerramientasIa;
use App\Services\Ia\ObservabilidadLimitesIaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class HerramientasLecturaTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $usuarioDocenteA;

    private Docente $docenteA;

    private Docente $docenteB;

    private Grupo $grupoA1;

    private Grupo $grupoA2;

    private Grupo $grupoB1;

    private Estudiante $estudiante1;

    private Estudiante $estudiante2;

    private Estudiante $estudiante3;

    private Estudiante $estudiante4;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocenteA = User::factory()->create([
            'name' => 'Docente Herramientas A',
            'email' => 'docente.a@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->usuarioDocenteA->id]);

        $usuarioDocenteB = User::factory()->create([
            'name' => 'Docente Herramientas B',
            'email' => 'docente.b@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $usuarioDocenteB->id]);

        $materiaCalculo = Materia::create(['nombre' => 'Cálculo Diferencial']);
        $materiaFisica = Materia::create(['nombre' => 'Física Mecánica']);

        $this->grupoA1 = Grupo::create([
            'materia_id' => $materiaCalculo->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
            'jornada' => 'Diurna',
            'dia_clase' => 'Lunes',
            'hora_inicio' => '08:00',
            'hora_fin' => '10:00',
        ]);

        $this->grupoA2 = Grupo::create([
            'materia_id' => $materiaFisica->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 2,
            'anio' => 2025,
            'fecha_creacion' => '2025-08-01',
            'jornada' => 'Nocturna',
            'dia_clase' => 'Miércoles',
            'hora_inicio' => '18:00',
            'hora_fin' => '20:00',
        ]);

        $this->grupoB1 = Grupo::create([
            'materia_id' => $materiaCalculo->id,
            'docente_id' => $this->docenteB->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
            'jornada' => 'Diurna',
            'dia_clase' => 'Martes',
            'hora_inicio' => '10:00',
            'hora_fin' => '12:00',
        ]);

        $this->estudiante1 = $this->crearEstudiante('Estudiante Secreto Uno', 'est1.pii@ejemplo.test', '3101112233');
        $this->estudiante2 = $this->crearEstudiante('Estudiante Secreto Dos', 'est2.pii@ejemplo.test', '3104445566');
        $this->estudiante3 = $this->crearEstudiante('Estudiante Secreto Tres', 'est3.pii@ejemplo.test', '3107778899');
        $this->estudiante4 = $this->crearEstudiante('Estudiante Secreto Cuatro', 'est4.pii@ejemplo.test', '3109990011');

        $this->grupoA1->estudiantes()->attach([
            $this->estudiante1->id,
            $this->estudiante2->id,
            $this->estudiante3->id,
            $this->estudiante4->id,
        ]);

        Config::set('ia.habilitado', true);
        Config::set('ia.proveedores.deepseek.api_key', 'sk-herramientas-test-123');
        Config::set('ia.contexto.max_iteraciones_herramientas', 4);
        Config::set('ia.presupuesto_temporal.habilitado', true);
        Config::set('ia.presupuesto_temporal.limite_usd', 5.0);
        Config::set('ia.presupuesto_temporal.periodo', 'mensual');
        Config::set('ia.presupuesto_temporal.accion_al_superar', 'bloquear');
    }

    public function test_registro_contiene_las_seis_herramientas_de_lectura_con_esquemas_openai_validos(): void
    {
        $registro = app(RegistroHerramientasIa::class);
        $nombresLecturaFase4 = [
            'listar_grupos_docente',
            'consultar_ponderaciones_grupo',
            'consultar_resumen_notas_grupo',
            'consultar_evaluaciones_digitales',
            'listar_guias_estudio',
            'consultar_calendario_docente',
        ];
        $nombresLecturaEsperados = array_merge($nombresLecturaFase4, [
            'leer_contenido_guia_estudio',
            'proponer_temario_desde_guia',
            'guardar_temario_guia',
            'consultar_entregas_pendientes_revision',
            'sugerir_calificacion_abierta',
        ]);

        $todas = $registro->todas();
        $this->assertGreaterThanOrEqual(count($nombresLecturaEsperados), count($todas));
        $this->assertCount(17, $todas);

        foreach ($nombresLecturaFase4 as $nombre) {
            $herramienta = $registro->obtener($nombre);
            $this->assertInstanceOf(HerramientaIaInterface::class, $herramienta);
            $this->assertSame(IaAccionPendiente::TIPO_LECTURA, $herramienta->tipo());
            $this->assertFalse($herramienta->requiereConfirmacion());

            $esquema = $herramienta->esquemaParametros();
            $this->assertSame('object', $esquema['type']);
            $this->assertArrayHasKey('properties', $esquema);
            $this->assertArrayHasKey('required', $esquema);
            $this->assertFalse($esquema['additionalProperties']);
        }

        $esquemasLectura = $registro->esquemasOpenAi(IaAccionPendiente::TIPO_LECTURA);
        $this->assertCount(count($nombresLecturaEsperados), $esquemasLectura);
        $this->assertSame('function', $esquemasLectura[0]['type']);
        $nombresRegistradosLectura = array_map(
            static fn (array $item): string => $item['function']['name'],
            $esquemasLectura
        );
        foreach ($nombresLecturaFase4 as $nombre) {
            $this->assertContains($nombre, $nombresRegistradosLectura);
        }

        $esquemasEscritura = $registro->esquemasOpenAi(IaAccionPendiente::TIPO_ESCRITURA);
        $this->assertSame(
            [
                'crear_borrador_evaluacion_digital',
                'crear_borrador_taller',
                'aplicar_valoracion_abierta_confirmada',
                'crear_borrador_guia_estudio',
                'editar_borrador_guia_estudio',
                'eliminar_contenido_guia_estudio',
            ],
            array_map(static fn (array $item): string => $item['function']['name'], $esquemasEscritura)
        );
    }

    public function test_ciclo_completo_de_tool_calling_con_http_fake_persiste_mensajes_acciones_y_consumos(): void
    {
        Evaluacion::create([
            'grupo_id' => $this->grupoA1->id,
            'nombre' => 'Parcial 1',
            'tipo' => 'parcial',
            'porcentaje' => 40,
        ]);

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
                                        'id' => 'call_grupos_1',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'listar_grupos_docente',
                                            'arguments' => '{"anio":2026}',
                                        ],
                                    ],
                                    [
                                        'id' => 'call_pond_2',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'consultar_ponderaciones_grupo',
                                            'arguments' => '{}',
                                        ],
                                    ],
                                ],
                            ],
                            'finish_reason' => 'tool_calls',
                        ],
                    ],
                    'usage' => [
                        'prompt_tokens' => 200,
                        'completion_tokens' => 60,
                        'total_tokens' => 260,
                    ],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Tienes el grupo Cálculo Diferencial (4 estudiantes) con 40% asignado y 60% disponible.',
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => [
                        'prompt_tokens' => 420,
                        'completion_tokens' => 90,
                        'total_tokens' => 510,
                    ],
                ], 200),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);
        $resultado = $orquestador->enviarMensaje(
            docente: $this->docenteA,
            mensajeUsuario: '¿Cómo van los grupos de 2026 y qué porcentaje hay asignado?',
            grupoContextoId: $this->grupoA1->id,
        );

        $conversacion = $resultado['conversacion'];
        $this->assertSame(
            'Tienes el grupo Cálculo Diferencial (4 estudiantes) con 40% asignado y 60% disponible.',
            $resultado['mensaje_asistente']->contenido
        );
        $this->assertCount(2, $resultado['herramientas_ejecutadas']);
        $this->assertTrue($resultado['herramientas_ejecutadas'][0]['exitoso']);
        $this->assertTrue($resultado['herramientas_ejecutadas'][1]['exitoso']);

        // 1 user + 1 intermediate assistant + 2 tool + 1 final assistant = 5 mensajes
        $this->assertSame(5, $conversacion->mensajes_count);
        $this->assertSame(5, IaMensaje::where('conversacion_id', $conversacion->id)->count());

        $mensajesOrdenados = IaMensaje::where('conversacion_id', $conversacion->id)->orderBy('id')->get();
        $this->assertSame(IaMensaje::ROL_USER, $mensajesOrdenados[0]->rol);
        $this->assertSame(IaMensaje::ROL_ASSISTANT, $mensajesOrdenados[1]->rol);
        $this->assertNull($mensajesOrdenados[1]->contenido);
        $this->assertCount(2, $mensajesOrdenados[1]->metadata['tool_calls']);
        $this->assertSame(IaMensaje::ROL_TOOL, $mensajesOrdenados[2]->rol);
        $this->assertSame('call_grupos_1', $mensajesOrdenados[2]->tool_call_id);
        $this->assertSame(IaMensaje::ROL_TOOL, $mensajesOrdenados[3]->rol);
        $this->assertSame('call_pond_2', $mensajesOrdenados[3]->tool_call_id);
        $this->assertSame(IaMensaje::ROL_ASSISTANT, $mensajesOrdenados[4]->rol);

        // Trazabilidad en ia_acciones_pendientes
        $acciones = IaAccionPendiente::where('conversacion_id', $conversacion->id)->orderBy('id')->get();
        $this->assertCount(2, $acciones);
        $this->assertSame('listar_grupos_docente', $acciones[0]->herramienta);
        $this->assertSame(IaAccionPendiente::ESTADO_EJECUTADA, $acciones[0]->estado);
        $this->assertNotNull($acciones[0]->ejecutada_at);
        $this->assertSame($mensajesOrdenados[1]->id, $acciones[0]->mensaje_id);
        $this->assertSame('consultar_ponderaciones_grupo', $acciones[1]->herramienta);
        $this->assertSame(IaAccionPendiente::ESTADO_EJECUTADA, $acciones[1]->estado);
        $this->assertNotSame($acciones[0]->idempotency_key, $acciones[1]->idempotency_key);

        // Ambas rondas registradas en ia_consumos
        $consumos = IaConsumo::where('conversacion_id', $conversacion->id)->orderBy('id')->get();
        $this->assertCount(2, $consumos);
        $this->assertSame(IaConsumo::OPERACION_CONSULTA_HERRAMIENTAS, $consumos[0]->tipo_operacion);
        $this->assertSame('listar_grupos_docente, consultar_ponderaciones_grupo', $consumos[0]->herramienta);
        $this->assertSame(IaConsumo::ESTADO_EXITOSO, $consumos[0]->estado);
        $this->assertSame(IaConsumo::OPERACION_CHAT_SIMPLE, $consumos[1]->tipo_operacion);
        $this->assertSame(IaConsumo::ESTADO_EXITOSO, $consumos[1]->estado);

        // Verificar el payload de la ronda 2 enviada al proveedor
        $peticiones = Http::recorded();
        $this->assertCount(2, $peticiones);

        /** @var Request $peticionRonda2 */
        $peticionRonda2 = $peticiones[1][0];
        $datosRonda2 = $peticionRonda2->data();

        $this->assertCount(count(app(RegistroHerramientasIa::class)->esquemasOpenAi()), $datosRonda2['tools']);
        $rolesEnviados = array_column($datosRonda2['messages'], 'role');
        $this->assertSame(['system', 'user', 'assistant', 'tool', 'tool'], $rolesEnviados);

        $jsonToolGrupos = json_decode($datosRonda2['messages'][3]['content'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $jsonToolGrupos['total']);
        $this->assertSame($this->grupoA1->id, $jsonToolGrupos['grupos'][0]['id']);

        $jsonToolPond = json_decode($datosRonda2['messages'][4]['content'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertEquals(40.0, $jsonToolPond['asignado']);
        $this->assertEquals(60.0, $jsonToolPond['disponible']);
    }

    public function test_herramienta_listar_grupos_filtra_por_anio_semestre_aisla_docente_y_no_filtra_pii(): void
    {
        $ejecutor = app(EjecutorHerramientasIa::class);

        $todos = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c1', 'listar_grupos_docente', [
                'docente_id' => $this->docenteB->id, // intento inyectar docente ajeno
            ]),
        );

        $this->assertTrue($todos->exitoso);
        $dataTodos = json_decode($todos->contenido, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(2, $dataTodos['total']);
        $ids = array_column($dataTodos['grupos'], 'id');
        $this->assertSame([$this->grupoA1->id, $this->grupoA2->id], $ids);
        $this->assertNotContains($this->grupoB1->id, $ids);
        $this->assertSame(4, $dataTodos['grupos'][0]['estudiantes_count']);
        $this->assertSinPii($todos->contenido);

        $filtrados = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c2', 'listar_grupos_docente', [
                'anio' => 2025,
                'semestre' => 2,
            ]),
        );

        $this->assertTrue($filtrados->exitoso);
        $dataFiltrados = json_decode($filtrados->contenido, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $dataFiltrados['total']);
        $this->assertSame($this->grupoA2->id, $dataFiltrados['grupos'][0]['id']);
        $this->assertSame('Física Mecánica', $dataFiltrados['grupos'][0]['materia']);
    }

    public function test_herramienta_consultar_ponderaciones_usa_fallback_y_valida_pertenencia(): void
    {
        $ejecutor = app(EjecutorHerramientasIa::class);

        $ev1 = Evaluacion::create([
            'grupo_id' => $this->grupoA1->id,
            'nombre' => 'Parcial 1',
            'tipo' => 'parcial',
            'porcentaje' => 35,
        ]);
        Evaluacion::create([
            'grupo_id' => $this->grupoA1->id,
            'nombre' => 'Taller 1',
            'tipo' => 'taller',
            'porcentaje' => 25,
        ]);
        Calificacion::create([
            'evaluacion_id' => $ev1->id,
            'estudiante_id' => $this->estudiante1->id,
            'nota' => 4.2,
        ]);
        Calificacion::create([
            'evaluacion_id' => $ev1->id,
            'estudiante_id' => $this->estudiante2->id,
            'nota' => null,
        ]);

        $conversacion = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'grupo_contexto_id' => $this->grupoA1->id,
            'titulo' => 'Ponderaciones',
        ]);

        $res = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c1', 'consultar_ponderaciones_grupo', []),
            conversacion: $conversacion,
        );

        $this->assertTrue($res->exitoso);
        $data = json_decode($res->contenido, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($this->grupoA1->id, $data['grupo']['id']);
        $this->assertEquals(60.0, $data['asignado']);
        $this->assertEquals(40.0, $data['disponible']);
        $this->assertCount(2, $data['evaluaciones']);
        $this->assertSame(1, $data['evaluaciones'][0]['notas_count']); // null no cuenta como nota

        // Sin grupo_id ni contexto -> parametros_invalidos
        $sinGrupo = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c2', 'consultar_ponderaciones_grupo', []),
        );
        $this->assertFalse($sinGrupo->exitoso);
        $this->assertSame('parametros_invalidos', $sinGrupo->errorCodigo);

        // Grupo ajeno -> acceso_denegado
        $ajeno = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c3', 'consultar_ponderaciones_grupo', ['grupo_id' => $this->grupoB1->id]),
        );
        $this->assertFalse($ajeno->exitoso);
        $this->assertSame('acceso_denegado', $ajeno->errorCodigo);
    }

    public function test_herramienta_resumen_notas_distingue_null_de_cero_y_no_expone_pii(): void
    {
        $ejecutor = app(EjecutorHerramientasIa::class);

        $p1 = Evaluacion::create([
            'grupo_id' => $this->grupoA1->id,
            'nombre' => 'Parcial 1',
            'tipo' => 'parcial',
            'porcentaje' => 60,
        ]);
        $p2 = Evaluacion::create([
            'grupo_id' => $this->grupoA1->id,
            'nombre' => 'Parcial 2',
            'tipo' => 'parcial',
            'porcentaje' => 40,
        ]);

        // Estudiante 1: 4.0 y 3.0 => definitiva 3.60 (aprobado)
        Calificacion::create(['evaluacion_id' => $p1->id, 'estudiante_id' => $this->estudiante1->id, 'nota' => 4.0]);
        Calificacion::create(['evaluacion_id' => $p2->id, 'estudiante_id' => $this->estudiante1->id, 'nota' => 3.0]);

        // Estudiante 2: 0.0 y 0.0 => definitiva 0.00 (reprobado, ceros explícitos)
        Calificacion::create(['evaluacion_id' => $p1->id, 'estudiante_id' => $this->estudiante2->id, 'nota' => 0.0]);
        Calificacion::create(['evaluacion_id' => $p2->id, 'estudiante_id' => $this->estudiante2->id, 'nota' => 0.0]);

        // Estudiante 3: 4.0 y null => sin_definitiva (null !== 0)
        Calificacion::create(['evaluacion_id' => $p1->id, 'estudiante_id' => $this->estudiante3->id, 'nota' => 4.0]);
        Calificacion::create(['evaluacion_id' => $p2->id, 'estudiante_id' => $this->estudiante3->id, 'nota' => null]);

        // Estudiante 4: sin filas => sin_definitiva

        $res = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c1', 'consultar_resumen_notas_grupo', [
                'grupo_id' => $this->grupoA1->id,
            ]),
        );

        $this->assertTrue($res->exitoso);
        $this->assertSinPii($res->contenido);

        $data = json_decode($res->contenido, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(4, $data['estudiantes_count']);
        $this->assertCount(2, $data['evaluaciones']);

        // P1: calificados 3 (4.0, 0.0, 4.0), pendientes 1, ceros_explicitos 1, promedio 2.67
        $this->assertSame(3, $data['evaluaciones'][0]['calificados']);
        $this->assertSame(1, $data['evaluaciones'][0]['pendientes']);
        $this->assertSame(1, $data['evaluaciones'][0]['ceros_explicitos']);
        $this->assertEqualsWithDelta(2.67, $data['evaluaciones'][0]['promedio'], 0.01);

        // P2: calificados 2 (3.0, 0.0), pendientes 2, ceros_explicitos 1, promedio 1.50
        $this->assertSame(2, $data['evaluaciones'][1]['calificados']);
        $this->assertSame(2, $data['evaluaciones'][1]['pendientes']);
        $this->assertSame(1, $data['evaluaciones'][1]['ceros_explicitos']);
        $this->assertEqualsWithDelta(1.5, $data['evaluaciones'][1]['promedio'], 0.01);

        // Definitiva grupal: est1=3.60, est2=0.00, est3 y est4 sin definitiva
        $this->assertSame(1, $data['definitiva_grupal']['aprobados']);
        $this->assertSame(1, $data['definitiva_grupal']['reprobados']);
        $this->assertSame(2, $data['definitiva_grupal']['sin_definitiva']);
        $this->assertEqualsWithDelta(1.8, $data['definitiva_grupal']['promedio'], 0.01);
        $this->assertSame('0.00-5.00', $data['definitiva_grupal']['escala']);
    }

    public function test_herramienta_evaluaciones_digitales_retorna_conteos_y_nunca_expone_es_correcta_ni_preguntas(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 10:00:00', 'America/Bogota'));

        try {
            $evalOficial = Evaluacion::create([
                'grupo_id' => $this->grupoA1->id,
                'nombre' => 'Quiz 1',
                'tipo' => 'quiz',
                'porcentaje' => 15,
            ]);

            $publicada = EvaluacionDigital::create([
                'grupo_id' => $this->grupoA1->id,
                'evaluacion_id' => $evalOficial->id,
                'tipo' => EvaluacionDigital::TIPO_QUIZ,
                'porcentaje' => 15,
                'titulo' => 'Quiz Derivadas En Curso',
                'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
                'fecha' => '2026-12-11',
                'hora_inicio' => '09:00',
                'hora_fin' => '11:00',
                'estado' => EvaluacionDigital::ESTADO_PUBLICADA,
                'publicada_at' => now(),
            ]);

            $pregunta = EvaluacionDigitalPregunta::create([
                'evaluacion_digital_id' => $publicada->id,
                'orden' => 1,
                'enunciado' => '¿Cuál es la derivada secreta de x^2?',
                'tipo' => EvaluacionDigitalPregunta::TIPO_MULTIPLE,
            ]);
            EvaluacionDigitalOpcion::create([
                'pregunta_id' => $pregunta->id,
                'orden' => 1,
                'texto' => '2x respuesta correcta oculta',
                'es_correcta' => true,
            ]);

            // Intento enviado (pendiente de revisión)
            EvaluacionDigitalIntento::create([
                'evaluacion_digital_id' => $publicada->id,
                'estudiante_id' => $this->estudiante1->id,
                'estado' => EvaluacionDigitalIntento::ESTADO_ENVIADA,
                'enviada_at' => now(),
            ]);

            // Intento calificado automáticamente sin revisión docente (pendiente de guardar)
            EvaluacionDigitalIntento::create([
                'evaluacion_digital_id' => $publicada->id,
                'estudiante_id' => $this->estudiante2->id,
                'estado' => EvaluacionDigitalIntento::ESTADO_CALIFICADA,
                'calificada_por' => null,
                'nota' => 5.0,
            ]);

            // Intento ya guardado por el docente (no pendiente)
            EvaluacionDigitalIntento::create([
                'evaluacion_digital_id' => $publicada->id,
                'estudiante_id' => $this->estudiante3->id,
                'estado' => EvaluacionDigitalIntento::ESTADO_CALIFICADA,
                'calificada_por' => $this->docenteA->id,
                'nota' => 4.5,
            ]);

            // Borrador en otro grupo propio
            EvaluacionDigital::create([
                'grupo_id' => $this->grupoA2->id,
                'tipo' => EvaluacionDigital::TIPO_PARCIAL,
                'parcial' => 'P1',
                'porcentaje' => 25,
                'titulo' => 'Borrador Dinámica',
                'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
                'fecha' => '2026-12-15',
                'hora_inicio' => '18:00',
                'hora_fin' => '19:30',
                'estado' => EvaluacionDigital::ESTADO_BORRADOR,
            ]);

            // Evaluación de otro docente (no debe aparecer)
            EvaluacionDigital::create([
                'grupo_id' => $this->grupoB1->id,
                'tipo' => EvaluacionDigital::TIPO_QUIZ,
                'titulo' => 'Quiz Ajeno Docente B',
                'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
                'fecha' => '2026-12-11',
                'hora_inicio' => '10:00',
                'hora_fin' => '11:00',
                'estado' => EvaluacionDigital::ESTADO_BORRADOR,
            ]);

            $ejecutor = app(EjecutorHerramientasIa::class);
            $res = $ejecutor->ejecutarLlamada(
                docente: $this->docenteA,
                llamada: new LlamadaHerramientaIa('c1', 'consultar_evaluaciones_digitales', [
                    'estado' => EvaluacionDigital::ESTADO_PUBLICADA,
                ]),
            );

            $this->assertTrue($res->exitoso);
            $this->assertStringNotContainsString('es_correcta', $res->contenido);
            $this->assertStringNotContainsString('derivada secreta', $res->contenido);
            $this->assertStringNotContainsString('2x respuesta correcta oculta', $res->contenido);
            $this->assertStringNotContainsString('Quiz Ajeno Docente B', $res->contenido);
            $this->assertSinPii($res->contenido);

            $data = json_decode($res->contenido, true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(1, $data['total']);
            $item = $data['evaluaciones'][0];

            $this->assertSame($publicada->id, $item['id']);
            $this->assertSame($this->grupoA1->id, $item['grupo_id']);
            $this->assertSame('Cálculo Diferencial', $item['materia']);
            $this->assertSame('quiz', $item['tipo']);
            $this->assertSame('Quiz Derivadas En Curso', $item['titulo']);
            $this->assertSame('publicada', $item['estado']);
            $this->assertEquals(15.0, $item['porcentaje']);
            $this->assertSame('2026-12-11', $item['fecha']);
            $this->assertSame('09:00', $item['hora_inicio']);
            $this->assertSame('11:00', $item['hora_fin']);
            $this->assertTrue($item['en_curso']);
            $this->assertSame(1, $item['preguntas_count']);
            $this->assertSame(3, $item['intentos_count']);
            $this->assertSame(2, $item['pendientes_revision_count']);
            $this->assertArrayNotHasKey('preguntas', $item);
            $this->assertArrayNotHasKey('opciones', $item);
            $this->assertArrayNotHasKey('es_correcta', $item);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_herramienta_listar_guias_estudio_retorna_metadatos_y_aisla_docente_sin_pii(): void
    {
        $guiaProgramada = GuiaEstudio::create([
            'grupo_id' => $this->grupoA1->id,
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Guía Límites y Continuidad',
            'tema' => 'Límites',
            'tipo_recurso' => GuiaEstudio::TIPO_MIXTO,
            'archivo' => 'guias_estudio/limites.pdf',
            'archivo_nombre' => 'limites.pdf',
            'archivo_extension' => 'pdf',
            'archivo_tamano' => 1024,
            'enlaces' => ['https://ejemplo.test/video-1', 'https://ejemplo.test/taller-2'],
            'estado' => GuiaEstudio::ESTADO_BORRADOR,
            'es_individual' => true,
            'publicacion_programada' => true,
            'programada_at' => Carbon::parse('2026-12-20 14:30:00', 'America/Bogota')->utc(),
        ]);
        $guiaProgramada->estudiantes()->attach($this->estudiante1->id);

        GuiaEstudio::create([
            'grupo_id' => $this->grupoA2->id,
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Guía Vectores Publicada',
            'tema' => 'Vectores',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'enlaces' => ['https://ejemplo.test/vectores'],
            'estado' => GuiaEstudio::ESTADO_PUBLICADA,
            'es_individual' => false,
            'publicacion_programada' => false,
            'publicada_at' => now(),
        ]);

        GuiaEstudio::create([
            'grupo_id' => $this->grupoB1->id,
            'docente_id' => $this->docenteB->id,
            'titulo' => 'Guía Privada Docente B',
            'tema' => 'Privado',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'enlaces' => ['https://ejemplo.test/b'],
            'estado' => GuiaEstudio::ESTADO_BORRADOR,
        ]);

        $ejecutor = app(EjecutorHerramientasIa::class);
        $res = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c1', 'listar_guias_estudio', [
                'grupo_id' => $this->grupoA1->id,
                'estado' => GuiaEstudio::ESTADO_BORRADOR,
            ]),
        );

        $this->assertTrue($res->exitoso);
        $this->assertSinPii($res->contenido);
        $this->assertStringNotContainsString('Guía Privada Docente B', $res->contenido);

        $data = json_decode($res->contenido, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $data['total']);
        $guia = $data['guias'][0];

        $this->assertSame($guiaProgramada->id, $guia['id']);
        $this->assertSame($this->grupoA1->id, $guia['grupo_id']);
        $this->assertSame('Cálculo Diferencial', $guia['materia']);
        $this->assertSame('Guía Límites y Continuidad', $guia['titulo']);
        $this->assertSame('Límites', $guia['tema']);
        $this->assertSame('borrador', $guia['estado']);
        $this->assertSame('mixto', $guia['tipo_recurso']);
        $this->assertTrue($guia['es_individual']);
        $this->assertTrue($guia['publicacion_programada']);
        $this->assertNotNull($guia['programada_at']);
        $this->assertTrue($guia['tiene_archivo']);
        $this->assertSame('limites.pdf', $guia['archivo_nombre']);
        $this->assertSame('pdf', $guia['archivo_extension']);
        $this->assertSame(2, $guia['enlaces_count']);
    }

    public function test_herramienta_calendario_docente_consulta_rango_acota_60_dias_y_valida_entradas(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 09:00:00', CalendarioService::ZONA_HORARIA));

        try {
            $evento = CalendarioEvento::create([
                'docente_id' => $this->docenteA->id,
                'titulo' => 'Asesoría Cálculo',
                'fecha' => '2026-12-14',
                'hora_inicio' => '15:00:00',
                'hora_fin' => '16:00:00',
                'tipo' => CalendarioEvento::TIPO_TUTORIA,
                'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
                'es_importante' => true,
                'notificar_el_dia' => true,
            ]);
            $evento->grupos()->attach($this->grupoA1->id);

            Actividad::create([
                'grupo_id' => $this->grupoA1->id,
                'titulo' => 'Taller Integrales',
                'tipo' => 'taller',
                'fecha_limite' => '2026-12-18',
                'hora_limite' => '23:59:00',
            ]);

            $eventoAjeno = CalendarioEvento::create([
                'docente_id' => $this->docenteB->id,
                'titulo' => 'Evento Privado B',
                'fecha' => '2026-12-14',
                'hora_inicio' => '11:00:00',
                'tipo' => CalendarioEvento::TIPO_EVENTO,
                'alcance' => CalendarioEvento::ALCANCE_TODOS_GRUPOS,
            ]);
            $this->assertNotNull($eventoAjeno->id);

            $ejecutor = app(EjecutorHerramientasIa::class);

            // Rango por defecto (hoy a +14 días en America/Bogota)
            $resDefecto = $ejecutor->ejecutarLlamada(
                docente: $this->docenteA,
                llamada: new LlamadaHerramientaIa('c1', 'consultar_calendario_docente', [
                    'grupo_id' => $this->grupoA1->id,
                ]),
            );

            $this->assertTrue($resDefecto->exitoso);
            $dataDefecto = json_decode($resDefecto->contenido, true, 512, JSON_THROW_ON_ERROR);
            $this->assertTrue($dataDefecto['calendario_disponible']);
            $this->assertSame('2026-12-11', $dataDefecto['rango']['fecha_inicio']);
            $this->assertSame('2026-12-25', $dataDefecto['rango']['fecha_fin']);
            $this->assertFalse($dataDefecto['rango']['acotado']);
            $this->assertStringNotContainsString('Evento Privado B', $resDefecto->contenido);

            $titulos = array_column($dataDefecto['items'], 'titulo');
            $this->assertContains('Asesoría Cálculo', $titulos);
            $this->assertContains('Entrega Taller: Taller Integrales', $titulos);

            $eventoItem = collect($dataDefecto['items'])->firstWhere('titulo', 'Asesoría Cálculo');
            $this->assertSame('2026-12-14', $eventoItem['fecha']);
            $this->assertSame('15:00', $eventoItem['hora_inicio']);
            $this->assertSame('16:00', $eventoItem['hora_fin']);
            $this->assertSame('tutoria', $eventoItem['tipo']);
            $this->assertSame('evento', $eventoItem['fuente']);
            $this->assertTrue($eventoItem['es_importante']);
            $this->assertSame($this->grupoA1->id, $eventoItem['grupos'][0]['id']);

            // Rango superior a 60 días se acota automáticamente a 60 días
            $resAcotado = $ejecutor->ejecutarLlamada(
                docente: $this->docenteA,
                llamada: new LlamadaHerramientaIa('c2', 'consultar_calendario_docente', [
                    'fecha_inicio' => '2026-12-11',
                    'fecha_fin' => '2027-04-01',
                ]),
            );

            $this->assertTrue($resAcotado->exitoso);
            $dataAcotado = json_decode($resAcotado->contenido, true, 512, JSON_THROW_ON_ERROR);
            $this->assertTrue($dataAcotado['rango']['acotado']);
            $this->assertSame('2027-02-09', $dataAcotado['rango']['fecha_fin']);
            $this->assertLessThanOrEqual(50, count($dataAcotado['items']));

            // Rango invertido -> parametros_invalidos
            $resInvalido = $ejecutor->ejecutarLlamada(
                docente: $this->docenteA,
                llamada: new LlamadaHerramientaIa('c3', 'consultar_calendario_docente', [
                    'fecha_inicio' => '2026-12-20',
                    'fecha_fin' => '2026-12-10',
                ]),
            );
            $this->assertFalse($resInvalido->exitoso);
            $this->assertSame('parametros_invalidos', $resInvalido->errorCodigo);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_seguridad_ejecutor_rechaza_herramienta_desconocida_escritura_grupo_ajeno_y_sanea_excepciones(): void
    {
        $conversacion = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Pruebas de seguridad',
        ]);

        // Registro personalizado con herramientas de escritura, confirmación y fallo con secreto
        $registro = new RegistroHerramientasIa(app(RegistroHerramientasIa::class)->todas());

        $herramientaEscritura = new class implements HerramientaIaInterface
        {
            public bool $fueEjecutada = false;

            public function nombre(): string
            {
                return 'accion_escritura_falsa';
            }

            public function descripcion(): string
            {
                return 'Herramienta de escritura simulada.';
            }

            public function tipo(): string
            {
                return IaAccionPendiente::TIPO_ESCRITURA;
            }

            public function requiereConfirmacion(): bool
            {
                return true;
            }

            public function esquemaParametros(): array
            {
                return ['type' => 'object', 'properties' => [], 'required' => [], 'additionalProperties' => false];
            }

            public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
            {
                $this->fueEjecutada = true;

                return ['ok' => true];
            }
        };

        $registro->registrar($herramientaEscritura);

        $registro->registrar(new class implements HerramientaIaInterface
        {
            public function nombre(): string
            {
                return 'herramienta_con_error_y_secreto';
            }

            public function descripcion(): string
            {
                return 'Falla con clave sensible.';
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
                return ['type' => 'object', 'properties' => [], 'required' => [], 'additionalProperties' => false];
            }

            public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
            {
                throw new RuntimeException('Fallo interno usando sk-clave-super-secreta-999 y Bearer tok_privado_abc');
            }
        });

        $registro->registrar(new class implements HerramientaIaInterface
        {
            public function nombre(): string
            {
                return 'herramienta_gigante';
            }

            public function descripcion(): string
            {
                return 'Retorna payload mayor a 12000 caracteres.';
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
                return ['type' => 'object', 'properties' => [], 'required' => [], 'additionalProperties' => false];
            }

            public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
            {
                return [
                    'items' => array_fill(0, 400, ['texto' => str_repeat('contenido largo ', 8)]),
                ];
            }
        });

        $ejecutor = new EjecutorHerramientasIa($registro);

        // 1. Herramienta no registrada -> herramienta_no_permitida
        $desconocida = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c1', 'borrar_base_datos', ['api_key' => 'sk-arg-secreto']),
            conversacion: $conversacion,
        );
        $this->assertFalse($desconocida->exitoso);
        $this->assertSame('herramienta_no_permitida', $desconocida->errorCodigo);

        // 2. Herramienta de escritura / confirmación -> requiere_confirmacion (no se ejecuta)
        $escritura = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c2', 'accion_escritura_falsa', []),
            conversacion: $conversacion,
        );
        $this->assertFalse($escritura->exitoso);
        $this->assertSame('requiere_confirmacion', $escritura->errorCodigo);
        $this->assertFalse($herramientaEscritura->fueEjecutada);

        // 3. Grupo ajeno pasado por el modelo -> acceso_denegado
        $ajeno = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c3', 'consultar_resumen_notas_grupo', ['grupo_id' => $this->grupoB1->id]),
            conversacion: $conversacion,
        );
        $this->assertFalse($ajeno->exitoso);
        $this->assertSame('acceso_denegado', $ajeno->errorCodigo);

        // 4. Grupo inexistente -> recurso_no_encontrado
        $noExiste = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c4', 'consultar_ponderaciones_grupo', ['grupo_id' => 999999]),
            conversacion: $conversacion,
        );
        $this->assertFalse($noExiste->exitoso);
        $this->assertSame('recurso_no_encontrado', $noExiste->errorCodigo);

        // 5. Throwable -> error_ejecucion con secretos redactados
        $errorSaneado = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c5', 'herramienta_con_error_y_secreto', []),
            conversacion: $conversacion,
        );
        $this->assertFalse($errorSaneado->exitoso);
        $this->assertSame('error_ejecucion', $errorSaneado->errorCodigo);
        $this->assertStringNotContainsString('sk-clave-super-secreta-999', $errorSaneado->contenido);
        $this->assertStringNotContainsString('tok_privado_abc', $errorSaneado->contenido);

        // 6. Resultado gigante -> JSON limpio acotado <= 12000 caracteres
        $gigante = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c6', 'herramienta_gigante', []),
            conversacion: $conversacion,
        );
        $this->assertTrue($gigante->exitoso);
        $this->assertLessThanOrEqual(EjecutorHerramientasIa::MAX_CARACTERES_RESULTADO, mb_strlen($gigante->contenido, 'UTF-8'));
        $decodificadoGigante = json_decode($gigante->contenido, true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($decodificadoGigante['truncado']);

        // Verifica trazabilidad en BD y ausencia de secretos sin redactar
        $acciones = IaAccionPendiente::where('conversacion_id', $conversacion->id)->orderBy('id')->get();
        $this->assertCount(6, $acciones);
        $this->assertSame('herramienta_no_permitida', $acciones[0]->error_codigo);
        $this->assertSame('[REDACTADO]', $acciones[0]->parametros_validados['api_key']);
        $this->assertSame('requiere_confirmacion', $acciones[1]->error_codigo);
        $this->assertSame('acceso_denegado', $acciones[2]->error_codigo);
        $this->assertSame('recurso_no_encontrado', $acciones[3]->error_codigo);
        $this->assertSame('error_ejecucion', $acciones[4]->error_codigo);
        $this->assertStringNotContainsString('sk-clave-super-secreta-999', json_encode($acciones[4]->resultado_resumen));
        $this->assertSame(IaAccionPendiente::ESTADO_EJECUTADA, $acciones[5]->estado);
    }

    public function test_orquestador_limita_bucle_de_herramientas_y_fuerza_cierre_sin_tools(): void
    {
        Config::set('ia.contexto.max_iteraciones_herramientas', 2);

        $respuestaSoloToolCall = static fn (string $callId): array => [
            'model' => 'deepseek-chat',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [
                            [
                                'id' => $callId,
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
                'prompt_tokens' => 100,
                'completion_tokens' => 25,
                'total_tokens' => 125,
            ],
        ];

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::sequence()
                ->push($respuestaSoloToolCall('call_loop_1'), 200)
                ->push($respuestaSoloToolCall('call_loop_2'), 200)
                // Ronda final sin herramientas: aunque aún intente llamar herramienta sin texto, no entra en bucle infinito
                ->push($respuestaSoloToolCall('call_loop_3_ignorado'), 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'No debería ejecutarse una cuarta petición.',
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                ], 200),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);
        $resultado = $orquestador->enviarMensaje($this->docenteA, 'Consulta en bucle');

        $peticiones = Http::recorded();
        $this->assertCount(3, $peticiones);

        // Rondas 1 y 2 incluyeron tools; la ronda 3 final se envió SIN tools
        $this->assertArrayHasKey('tools', $peticiones[0][0]->data());
        $this->assertArrayHasKey('tools', $peticiones[1][0]->data());
        $this->assertArrayNotHasKey('tools', $peticiones[2][0]->data());

        // Solo ejecutó las 2 llamadas de las rondas permitidas y devolvió mensaje seguro controlado
        $this->assertCount(2, $resultado['herramientas_ejecutadas']);
        $this->assertStringContainsString('límite máximo de consultas', $resultado['mensaje_asistente']->contenido);
        $this->assertSame(3, IaConsumo::where('conversacion_id', $resultado['conversacion']->id)->count());
    }

    public function test_presupuesto_temporal_detiene_ronda_adicional_de_herramientas(): void
    {
        Config::set('ia.presupuesto_temporal.habilitado', true);
        Config::set('ia.presupuesto_temporal.limite_usd', 0.0001);
        Config::set('ia.presupuesto_temporal.accion_al_superar', 'bloquear');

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
                                        'id' => 'call_budget_1',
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
                        'completion_tokens' => 500,
                        'total_tokens' => 1500,
                        'cost' => 0.0005, // supera el límite de 0.0001 USD tras la ronda 1
                    ],
                ], 200),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);

        try {
            $orquestador->enviarMensaje($this->docenteA, 'Consulta que agota presupuesto en ronda 1');
            $this->fail('Debió bloquear la ronda adicional al superar el presupuesto.');
        } catch (ErrorProveedorIaException $e) {
            $this->assertSame('presupuesto_temporal_superado', $e->codigoError);
        }

        $this->assertCount(1, Http::recorded());
        $this->assertSame(1, IaConsumo::where('estado', IaConsumo::ESTADO_BLOQUEADO_LIMITE)->count());
    }

    public function test_asistente_ia_ui_oculta_mensajes_tool_y_assistant_intermedios_vacios(): void
    {
        Evaluacion::create([
            'grupo_id' => $this->grupoA1->id,
            'nombre' => 'Quiz UI',
            'tipo' => 'quiz',
            'porcentaje' => 20,
        ]);

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::sequence()
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => '',
                                'tool_calls' => [
                                    [
                                        'id' => 'call_ui_1',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'consultar_ponderaciones_grupo',
                                            'arguments' => '{}',
                                        ],
                                    ],
                                ],
                            ],
                            'finish_reason' => 'tool_calls',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 30, 'total_tokens' => 130],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Tu grupo tiene configurado Quiz UI con 20%.',
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 220, 'completion_tokens' => 40, 'total_tokens' => 260],
                ], 200),
        ]);

        $this->actingAs($this->usuarioDocenteA);

        $componente = Livewire::test(AsistenteIa::class, ['grupoContextoId' => $this->grupoA1->id])
            ->set('mensajeInput', '¿Qué evaluaciones están configuradas?')
            ->call('enviarMensaje')
            ->assertSee('¿Qué evaluaciones están configuradas?')
            ->assertSee('Tu grupo tiene configurado Quiz UI con 20%.')
            ->assertDontSee('consultar_ponderaciones_grupo')
            ->assertDontSee('call_ui_1');

        $conversacionId = (int) $componente->get('conversacionActivaId');
        $this->assertCount(2, $componente->get('mensajes'));

        // Añadir explícitamente otro assistant intermedio vacío y otro ROL_TOOL en BD y recargar
        IaMensaje::create([
            'conversacion_id' => $conversacionId,
            'rol' => IaMensaje::ROL_ASSISTANT,
            'contenido' => '   ',
            'metadata' => ['tool_calls' => [['id' => 'call_extra']]],
        ]);
        IaMensaje::create([
            'conversacion_id' => $conversacionId,
            'rol' => IaMensaje::ROL_TOOL,
            'contenido' => '{"secreto_tool":"payload_interno_json"}',
            'tool_call_id' => 'call_extra',
        ]);

        session(['docente_ia_conversacion_activa' => $conversacionId]);

        $recargado = Livewire::test(AsistenteIa::class)
            ->call('cargarSiNecesario')
            ->assertSee('¿Qué evaluaciones están configuradas?')
            ->assertSee('Tu grupo tiene configurado Quiz UI con 20%.')
            ->assertDontSee('payload_interno_json')
            ->assertDontSee('call_ui_1')
            ->assertDontSee('disponible');

        $mensajesVisibles = $recargado->get('mensajes');
        $this->assertCount(2, $mensajesVisibles);
        $this->assertSame(['user', 'assistant'], array_column($mensajesVisibles, 'rol'));
    }

    public function test_aislamiento_grupo_ajeno_parametros_invalidos_y_tope_calendario_en_herramientas(): void
    {
        $ejecutor = app(EjecutorHerramientasIa::class);

        // Grupo ajeno rechazado en las herramientas con grupo_id opcional
        foreach (['consultar_evaluaciones_digitales', 'listar_guias_estudio', 'consultar_calendario_docente'] as $nombre) {
            $res = $ejecutor->ejecutarLlamada(
                docente: $this->docenteA,
                llamada: new LlamadaHerramientaIa("ajeno_{$nombre}", $nombre, ['grupo_id' => $this->grupoB1->id]),
            );

            $this->assertFalse($res->exitoso, "Herramienta {$nombre} debió rechazar grupo ajeno.");
            $this->assertSame('acceso_denegado', $res->errorCodigo);
        }

        // Parámetros inválidos rechazados cleanly
        foreach ([
            ['listar_grupos_docente', ['anio' => 'no-es-numero']],
            ['listar_grupos_docente', ['semestre' => 99]],
            ['consultar_evaluaciones_digitales', ['estado' => 'archivada']],
            ['listar_guias_estudio', ['estado' => 'eliminada']],
            ['consultar_calendario_docente', ['fecha_inicio' => '2026-02-31']],
        ] as [$nombre, $args]) {
            $res = $ejecutor->ejecutarLlamada(
                docente: $this->docenteA,
                llamada: new LlamadaHerramientaIa("inv_{$nombre}", $nombre, $args),
            );

            $this->assertFalse($res->exitoso);
            $this->assertSame('parametros_invalidos', $res->errorCodigo);
        }

        // Tope de 50 items en consultar_calendario_docente
        Carbon::setTestNow(Carbon::parse('2026-12-11 08:00:00', CalendarioService::ZONA_HORARIA));

        try {
            for ($i = 1; $i <= 55; $i++) {
                CalendarioEvento::create([
                    'docente_id' => $this->docenteA->id,
                    'titulo' => sprintf('Evento Masivo %02d', $i),
                    'fecha' => '2026-12-12',
                    'hora_inicio' => '08:00:00',
                    'tipo' => CalendarioEvento::TIPO_EVENTO,
                    'alcance' => CalendarioEvento::ALCANCE_TODOS_GRUPOS,
                ]);
            }

            $resCalendario = $ejecutor->ejecutarLlamada(
                docente: $this->docenteA,
                llamada: new LlamadaHerramientaIa('c_tope', 'consultar_calendario_docente', [
                    'fecha_inicio' => '2026-12-12',
                    'fecha_fin' => '2026-12-12',
                ]),
            );

            $this->assertTrue($resCalendario->exitoso);
            $dataCalendario = json_decode($resCalendario->contenido, true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(55, $dataCalendario['total']);
            $this->assertSame(50, $dataCalendario['mostrados']);
            $this->assertTrue($dataCalendario['truncado']);
            $this->assertCount(50, $dataCalendario['items']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_construir_mensajes_contexto_descarta_mensajes_tool_huerfanos_y_conserva_pares_validos(): void
    {
        Config::set('ia.contexto.max_mensajes_ventana', 10);
        Config::set('ia.contexto.max_caracteres_historial', 5000);

        $orquestador = app(AsistenteOrquestadorService::class);
        $conversacion = $orquestador->crearConversacion($this->docenteA, $this->grupoA1->id, 'Contexto tools');

        // Turno válido + un ROL_TOOL huérfano sin assistant(tool_calls) previo
        IaMensaje::create([
            'conversacion_id' => $conversacion->id,
            'rol' => IaMensaje::ROL_USER,
            'contenido' => 'Pregunta 1',
        ]);
        IaMensaje::create([
            'conversacion_id' => $conversacion->id,
            'rol' => IaMensaje::ROL_TOOL,
            'contenido' => '{"huerfano":true}',
            'tool_call_id' => 'call_huerfano',
        ]);
        IaMensaje::create([
            'conversacion_id' => $conversacion->id,
            'rol' => IaMensaje::ROL_ASSISTANT,
            'contenido' => null,
            'metadata' => [
                'tool_calls' => [
                    [
                        'id' => 'call_valido',
                        'type' => 'function',
                        'function' => ['name' => 'listar_grupos_docente', 'arguments' => '{}'],
                    ],
                ],
            ],
        ]);
        IaMensaje::create([
            'conversacion_id' => $conversacion->id,
            'rol' => IaMensaje::ROL_TOOL,
            'contenido' => '{"total":2}',
            'tool_call_id' => 'call_valido',
        ]);
        IaMensaje::create([
            'conversacion_id' => $conversacion->id,
            'rol' => IaMensaje::ROL_ASSISTANT,
            'contenido' => 'Tienes 2 grupos.',
        ]);

        $contexto = $orquestador->construirMensajesContexto($conversacion);
        $roles = array_map(static fn ($msg): string => $msg->rol, $contexto);

        $this->assertSame(['system', 'user', 'assistant', 'tool', 'assistant'], $roles);
        $this->assertSame('call_valido', $contexto[3]->toolCallId);
    }

    public function test_compatibilidad_orquestador_sin_registro_de_herramientas(): void
    {
        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Respuesta directa sin herramientas.'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 15, 'total_tokens' => 55],
            ], 200),
        ]);

        $orquestadorSinHerramientas = new AsistenteOrquestadorService(
            proveedor: app(ProveedorIaInterface::class),
            observabilidad: app(ObservabilidadLimitesIaService::class),
        );

        $resultado = $orquestadorSinHerramientas->enviarMensaje($this->docenteA, 'Hola');

        $this->assertSame('Respuesta directa sin herramientas.', $resultado['mensaje_asistente']->contenido);
        $this->assertSame([], $resultado['herramientas_ejecutadas']);
        Http::assertSent(fn (Request $req): bool => ! array_key_exists('tools', $req->data()));
    }

    private function crearEstudiante(string $nombre, string $correo, string $telefono): Estudiante
    {
        $user = User::factory()->create([
            'name' => $nombre,
            'email' => $correo,
            'role_id' => $this->rolEstudiante->id,
        ]);

        return Estudiante::create([
            'user_id' => $user->id,
            'telefono' => $telefono,
            'carrera' => 'Ingeniería',
        ]);
    }

    private function assertSinPii(string $json): void
    {
        foreach ([
            'Estudiante Secreto Uno',
            'Estudiante Secreto Dos',
            'Estudiante Secreto Tres',
            'Estudiante Secreto Cuatro',
            'est1.pii@ejemplo.test',
            'est2.pii@ejemplo.test',
            'est3.pii@ejemplo.test',
            'est4.pii@ejemplo.test',
            '3101112233',
            '3104445566',
            '3107778899',
            '3109990011',
            'docente.b@ejemplo.test',
        ] as $pii) {
            $this->assertStringNotContainsString($pii, $json, "No debe exponerse PII: {$pii}");
        }
    }
}
