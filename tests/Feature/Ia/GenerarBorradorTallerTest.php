<?php

namespace Tests\Feature\Ia;

use App\Livewire\Docente\AsistenteIa;
use App\Livewire\Docente\GrupoActividades;
use App\Livewire\Estudiante\Dashboard as EstudianteDashboard;
use App\Livewire\Estudiante\Talleres;
use App\Models\Actividad;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\Grupo;
use App\Models\GuiaEstudio;
use App\Models\IaAccionPendiente;
use App\Models\IaBorradorTaller;
use App\Models\IaConversacion;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\ActividadesService;
use App\Services\CalendarioService;
use App\Services\Ia\AsistenteOrquestadorService;
use App\Services\Ia\DTOs\LlamadaHerramientaIa;
use App\Services\Ia\Herramientas\EjecutorHerramientasIa;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class GenerarBorradorTallerTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $usuarioDocenteA;

    private User $usuarioDocenteB;

    private User $usuarioEstudiante;

    private Docente $docenteA;

    private Docente $docenteB;

    private Estudiante $estudiante;

    private Grupo $grupoA;

    private Grupo $grupoB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocenteA = User::factory()->create([
            'name' => 'Docente Talleres A',
            'email' => 'docente.taller.a@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->usuarioDocenteA->id]);

        $this->usuarioDocenteB = User::factory()->create([
            'name' => 'Docente Talleres B',
            'email' => 'docente.taller.b@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->usuarioDocenteB->id]);

        $this->usuarioEstudiante = User::factory()->create([
            'name' => 'Laura Estudiante',
            'email' => 'laura.estudiante@ejemplo.test',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante = Estudiante::create(['user_id' => $this->usuarioEstudiante->id]);

        $materia = Materia::create(['nombre' => 'Ingeniería Web']);

        $this->grupoA = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 5,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
        ]);
        $this->grupoA->estudiantes()->attach($this->estudiante->id);

        $this->grupoB = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteB->id,
            'semestre' => 5,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
        ]);

        Config::set('ia.habilitado', true);
        Config::set('ia.proveedores.deepseek.api_key', 'sk-fase8-taller-test');
        Config::set('ia.presupuesto_temporal.habilitado', true);
        Config::set('ia.presupuesto_temporal.limite_usd', 10.0);
        Config::set('ia.acciones_pendientes.expiracion_minutos', 30);
    }

    public function test_migracion_ia_borradores_talleres_es_reversible_y_no_altera_actividades(): void
    {
        $this->assertTrue(Schema::hasTable('ia_borradores_talleres'));

        $columnasActividadesAntes = Schema::getColumnListing('actividades');
        $columnasDigitalesAntes = Schema::getColumnListing('evaluaciones_digitales');

        $this->assertSame([
            'id',
            'grupo_id',
            'tipo',
            'titulo',
            'descripcion',
            'fecha_limite',
            'hora_limite',
            'created_at',
            'updated_at',
            'archivo',
            'mensaje_docente',
            'es_individual',
        ], $columnasActividadesAntes);

        $rutaMigracionImagenesIndividuales = 'database/migrations/2026_12_16_000003_add_imagenes_e_individuales_to_actividades_y_borradores_tables.php';
        $rutaMigracionPdf = 'database/migrations/2026_12_14_000001_add_documento_pdf_columns_to_ia_borradores_talleres_table.php';
        $rutaMigracionBase = 'database/migrations/2026_12_13_000002_create_ia_borradores_talleres_table.php';

        Artisan::call('migrate:rollback', ['--path' => $rutaMigracionImagenesIndividuales]);
        $this->assertFalse(Schema::hasTable('actividad_estudiante'));
        $this->assertFalse(Schema::hasColumn('actividades', 'es_individual'));
        $this->assertFalse(Schema::hasColumn('ia_borradores_talleres', 'imagenes_adjuntas'));

        Artisan::call('migrate:rollback', ['--path' => $rutaMigracionPdf]);
        $this->assertFalse(Schema::hasColumn('ia_borradores_talleres', 'contenido_documento'));
        $this->assertFalse(Schema::hasColumn('ia_borradores_talleres', 'archivo_pdf'));
        $this->assertFalse(Schema::hasColumn('ia_borradores_talleres', 'archivo_pdf_nombre'));

        Artisan::call('migrate:rollback', ['--path' => $rutaMigracionBase]);
        $this->assertFalse(Schema::hasTable('ia_borradores_talleres'));

        Artisan::call('migrate', ['--path' => $rutaMigracionBase]);
        Artisan::call('migrate', ['--path' => $rutaMigracionPdf]);
        Artisan::call('migrate', ['--path' => $rutaMigracionImagenesIndividuales]);
        $this->assertTrue(Schema::hasTable('ia_borradores_talleres'));
        $this->assertTrue(Schema::hasTable('actividad_estudiante'));

        $this->assertSame($columnasActividadesAntes, Schema::getColumnListing('actividades'));
        $this->assertSame($columnasDigitalesAntes, Schema::getColumnListing('evaluaciones_digitales'));
        $this->assertSame([
            'id',
            'docente_id',
            'grupo_id',
            'conversacion_id',
            'guia_estudio_id',
            'evaluacion_id',
            'tipo',
            'tipo_personalizado',
            'titulo',
            'descripcion',
            'porcentaje',
            'fecha_limite',
            'hora_limite',
            'estado',
            'actividad_id',
            'created_at',
            'updated_at',
            'contenido_documento',
            'archivo_pdf',
            'archivo_pdf_nombre',
            'imagenes_adjuntas',
            'es_individual',
            'estudiante_ids',
        ], Schema::getColumnListing('ia_borradores_talleres'));
    }

    public function test_flujo_en_dos_pasos_con_http_fake_crea_unicamente_en_ia_borradores_talleres(): void
    {
        $guia = GuiaEstudio::create([
            'grupo_id' => $this->grupoA->id,
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Guía APIs REST',
            'tema' => 'REST',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'enlaces' => ['https://ejemplo.test/rest'],
            'estado' => GuiaEstudio::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        $argumentosTaller = [
            'tipo' => 'taller',
            'titulo' => 'Taller Diseño de APIs REST',
            'descripcion' => "1. Define 4 recursos RESTful.\n2. Documenta códigos HTTP y validaciones.",
            'porcentaje' => 15,
            'fecha_limite' => '2026-12-22',
            'hora_limite' => '23:59',
            'guia_estudio_id' => $guia->id,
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
                                        'id' => 'call_taller_1',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'crear_borrador_taller',
                                            'arguments' => json_encode($argumentosTaller, JSON_THROW_ON_ERROR),
                                        ],
                                    ],
                                ],
                            ],
                            'finish_reason' => 'tool_calls',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 220, 'completion_tokens' => 75, 'total_tokens' => 295],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Preparé la propuesta del borrador de taller «Taller Diseño de APIs REST». Confírmala en la tarjeta del chat para guardarla como borrador independiente.',
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 360, 'completion_tokens' => 42, 'total_tokens' => 402],
                ], 200),
        ]);

        $orquestador = app(AsistenteOrquestadorService::class);
        $resultado = $orquestador->enviarMensaje(
            docente: $this->docenteA,
            mensajeUsuario: 'Propón un taller práctico sobre APIs REST basado en mi guía',
            grupoContextoId: $this->grupoA->id,
        );

        Http::assertSent(function (Request $request): bool {
            $system = (string) ($request->data()['messages'][0]['content'] ?? '');

            return str_contains($system, 'pendiente_confirmacion');
        });

        // Paso 1 (propuesta): 0 registros en todas las tablas de dominio y borradores
        $this->assertSame(0, IaBorradorTaller::count());
        $this->assertSame(0, Actividad::count());
        $this->assertSame(0, Evaluacion::count());
        $this->assertSame(0, EvaluacionDigital::count());
        $this->assertCount(1, $resultado['herramientas_ejecutadas']);
        $this->assertTrue($resultado['herramientas_ejecutadas'][0]['exitoso']);

        $accion = IaAccionPendiente::query()->firstOrFail();
        $this->assertSame(IaAccionPendiente::ESTADO_PENDIENTE_CONFIRMACION, $accion->estado);
        $this->assertSame('crear_borrador_taller', $accion->herramienta);
        $this->assertSame('Crear borrador de taller (tabla independiente)', $accion->resumen_docente['accion']);
        $this->assertSame(IaBorradorTaller::ESTADO_BORRADOR, $accion->resumen_docente['estado_destino']);

        // Paso 2 (confirmación): crea exclusivamente en ia_borradores_talleres
        $this->assertTrue(Auth::guest());
        $confirmacion = app(EjecutorHerramientasIa::class)->confirmarAccionPendiente($this->docenteA, $accion->id);
        $this->assertTrue(Auth::guest());

        $this->assertFalse($confirmacion['ya_ejecutada']);
        $this->assertSame(IaBorradorTaller::ESTADO_BORRADOR, $confirmacion['resultado']['estado']);
        $this->assertSame('taller', $confirmacion['resultado']['tipo']);
        $this->assertSame('Taller Diseño de APIs REST', $confirmacion['resultado']['titulo']);

        $this->assertSame(1, IaBorradorTaller::count());
        $this->assertSame(0, Actividad::count());
        $this->assertSame(0, Evaluacion::count());
        $this->assertSame(0, EvaluacionDigital::count());

        $borrador = IaBorradorTaller::firstOrFail();
        $this->assertSame($this->docenteA->id, $borrador->docente_id);
        $this->assertSame($this->grupoA->id, $borrador->grupo_id);
        $this->assertSame($resultado['conversacion']->id, $borrador->conversacion_id);
        $this->assertSame($guia->id, $borrador->guia_estudio_id);
        $this->assertNull($borrador->evaluacion_id);
        $this->assertNull($borrador->actividad_id);
        $this->assertSame(IaBorradorTaller::ESTADO_BORRADOR, $borrador->estado);
        $this->assertSame('taller', $borrador->tipoFinal());
        $this->assertEquals(15.0, (float) $borrador->porcentaje);
        $this->assertSame('2026-12-22', $borrador->fecha_limite->format('Y-m-d'));
        $this->assertSame('23:59', $borrador->hora_limite);
        $this->assertSame([$borrador->id], $this->docenteA->iaBorradoresTalleres->pluck('id')->all());
    }

    public function test_borrador_en_ia_borradores_talleres_es_completamente_invisible_para_estudiantes(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-13 10:00:00', CalendarioService::ZONA_HORARIA));

        try {
            $borrador = app(ActividadesService::class)->crearBorradorIa($this->docenteA, $this->grupoA, [
                'tipo' => 'taller',
                'titulo' => 'Taller Secreto En Borrador IA',
                'descripcion' => 'Este borrador no debe verlo ningún estudiante.',
                'porcentaje' => 20,
                'fecha_limite' => '2026-12-18',
                'hora_limite' => '23:59',
            ]);

            $this->assertSame(IaBorradorTaller::ESTADO_BORRADOR, $borrador->estado);
            $this->assertSame(0, Actividad::count());
            $this->assertSame(0, Evaluacion::count());

            $this->actingAs($this->usuarioEstudiante);

            Livewire::test(Talleres::class)
                ->assertDontSee('Taller Secreto En Borrador IA')
                ->assertViewHas('actividades', fn ($items): bool => $items->isEmpty());

            Livewire::test(EstudianteDashboard::class)
                ->assertDontSee('Taller Secreto En Borrador IA')
                ->assertViewHas('actividades', fn ($items): bool => $items->isEmpty());

            $itemsCalendario = app(CalendarioService::class)->obtenerItemsEnRangoParaEstudiante(
                $this->estudiante,
                Carbon::parse('2026-12-13', CalendarioService::ZONA_HORARIA),
                Carbon::parse('2026-12-30', CalendarioService::ZONA_HORARIA)
            );

            $this->assertSame([], array_values(array_filter(
                $itemsCalendario,
                static fn (array $item): bool => str_contains((string) ($item['titulo'] ?? ''), 'Taller Secreto En Borrador IA')
            )));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_separacion_estricta_frente_a_evaluaciones_digitales_y_tipos_quiz_parcial(): void
    {
        $evalQuiz = Evaluacion::create([
            'grupo_id' => $this->grupoA->id,
            'nombre' => 'Quiz 1',
            'tipo' => 'quiz',
            'porcentaje' => 15,
        ]);

        $evalTallerConDigital = Evaluacion::create([
            'grupo_id' => $this->grupoA->id,
            'nombre' => 'Evaluación Digital Vinculada',
            'tipo' => 'taller',
            'porcentaje' => 20,
        ]);

        EvaluacionDigital::create([
            'grupo_id' => $this->grupoA->id,
            'evaluacion_id' => $evalTallerConDigital->id,
            'tipo' => EvaluacionDigital::TIPO_QUIZ,
            'porcentaje' => 20,
            'titulo' => 'Digital Preexistente',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-20',
            'hora_inicio' => '09:00',
            'hora_fin' => '10:00',
            'estado' => EvaluacionDigital::ESTADO_BORRADOR,
        ]);

        $conversacion = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'grupo_contexto_id' => $this->grupoA->id,
            'titulo' => 'Separación estricta',
        ]);

        $ejecutor = app(EjecutorHerramientasIa::class);

        $casosRechazados = [
            ['tipo' => 'quiz', 'titulo' => 'Intento Quiz', 'descripcion' => 'No permitido'],
            ['tipo' => 'parcial', 'titulo' => 'Intento Parcial', 'descripcion' => 'No permitido'],
            ['tipo' => 'otro', 'tipo_personalizado' => 'Quiz', 'titulo' => 'Otro Quiz', 'descripcion' => 'No permitido'],
            ['tipo' => 'otro', 'tipo_personalizado' => ' PARCIAL ', 'titulo' => 'Otro Parcial', 'descripcion' => 'No permitido'],
            ['tipo' => 'taller', 'evaluacion_id' => $evalQuiz->id, 'titulo' => 'Evaluación Quiz', 'descripcion' => 'No compatible'],
            ['tipo' => 'taller', 'evaluacion_id' => $evalTallerConDigital->id, 'titulo' => 'Evaluación Digital', 'descripcion' => 'Vinculada a digital'],
        ];

        foreach ($casosRechazados as $indice => $args) {
            $res = $ejecutor->ejecutarLlamada(
                docente: $this->docenteA,
                llamada: new LlamadaHerramientaIa("sep_{$indice}", 'crear_borrador_taller', $args),
                conversacion: $conversacion,
            );

            $this->assertFalse($res->exitoso, "El caso {$indice} debió ser rechazado.");
            $this->assertSame('parametros_invalidos', $res->errorCodigo);
        }

        // También en ActividadesService::crearActividad() y crearBorradorIa() directamente
        $servicio = app(ActividadesService::class);

        foreach ([
            ['tipo' => 'quiz', 'titulo' => 'Quiz directo', 'descripcion' => 'Desc', 'fecha_limite' => '2026-12-20', 'hora_limite' => '23:59'],
            ['tipo' => 'otro', 'tipo_personalizado' => 'Parcial', 'titulo' => 'Otro parcial', 'descripcion' => 'Desc', 'fecha_limite' => '2026-12-20', 'hora_limite' => '23:59'],
            ['tipo' => 'taller', 'evaluacion_id' => $evalTallerConDigital->id, 'titulo' => 'Digital vinculada', 'descripcion' => 'Desc', 'fecha_limite' => '2026-12-20', 'hora_limite' => '23:59'],
        ] as $datosInvalidos) {
            try {
                $servicio->crearActividad($this->docenteA, $this->grupoA, $datosInvalidos);
                $this->fail('ActividadesService::crearActividad debió rechazar la entrada.');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }

        $this->assertSame(0, IaBorradorTaller::count());
        $this->assertSame(0, Actividad::count());
        $this->assertSame(1, EvaluacionDigital::count());
        $this->assertSame('Digital Preexistente', EvaluacionDigital::firstOrFail()->titulo);
    }

    public function test_ponderacion_service_e_idempotencia_en_propuesta_confirmacion_y_publicacion(): void
    {
        Evaluacion::create([
            'grupo_id' => $this->grupoA->id,
            'nombre' => 'Parcial 1',
            'tipo' => 'parcial',
            'porcentaje' => 85,
        ]);

        $conversacion = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'grupo_contexto_id' => $this->grupoA->id,
            'titulo' => 'Saldo e idempotencia',
        ]);

        $ejecutor = app(EjecutorHerramientasIa::class);
        $servicio = app(ActividadesService::class);

        // 1. Exceso > 100 % rechazado ya en propuesta
        $propuestaExceso = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c_exceso', 'crear_borrador_taller', [
                'tipo' => 'taller',
                'titulo' => 'Taller Imposible',
                'descripcion' => 'Supera el 100 %.',
                'porcentaje' => 20, // 85 + 20 = 105 %
            ]),
            conversacion: $conversacion,
        );

        $this->assertFalse($propuestaExceso->exitoso);
        $this->assertSame('parametros_invalidos', $propuestaExceso->errorCodigo);
        $this->assertStringContainsString('saldo disponible', $propuestaExceso->contenido);

        // 2. Propuesta válida con 15 % -> doble confirmación idempotente -> solo 1 borrador
        $propuestaValida = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c_ok', 'crear_borrador_taller', [
                'tipo' => 'proyecto',
                'titulo' => 'Proyecto Saldo Justo',
                'descripcion' => 'Consigna del proyecto.',
                'porcentaje' => 15,
                'fecha_limite' => '2026-12-23',
                'hora_limite' => '20:00',
            ]),
            conversacion: $conversacion,
        );
        $this->assertTrue($propuestaValida->exitoso);
        $accion = IaAccionPendiente::pendientes()->latest('id')->firstOrFail();

        $conf1 = $ejecutor->confirmarAccionPendiente($this->docenteA, $accion->id);
        $conf2 = $ejecutor->confirmarAccionPendiente($this->docenteA, $accion->id);

        $this->assertFalse($conf1['ya_ejecutada']);
        $this->assertTrue($conf2['ya_ejecutada']);
        $this->assertSame(1, IaBorradorTaller::count());
        $this->assertSame(
            $conf1['resultado']['borrador_taller_id'],
            $conf2['resultado']['borrador_taller_id']
        );

        $borrador = IaBorradorTaller::findOrFail($conf1['resultado']['borrador_taller_id']);

        // 3. Otra evaluación ocupa 10 % antes de publicar en Actividades -> publicarBorradorEnActividades rechaza exceso
        Evaluacion::create([
            'grupo_id' => $this->grupoA->id,
            'nombre' => 'Quiz Extra',
            'tipo' => 'quiz',
            'porcentaje' => 10,
        ]);

        try {
            $servicio->publicarBorradorEnActividades($this->docenteA, $borrador);
            $this->fail('Debió rechazar la publicación al exceder el 100 % disponible.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('porcentaje', $e->errors());
        }

        $this->assertSame(IaBorradorTaller::ESTADO_BORRADOR, $borrador->fresh()->estado);
        $this->assertSame(0, Actividad::count());

        // 4. Ajustando porcentaje a 5 % (85 + 10 + 5 = 100 %) publica y doble publicación es idempotente
        $pub1 = $servicio->publicarBorradorEnActividades($this->docenteA, $borrador, [
            'porcentaje' => 5,
        ]);
        $pub2 = $servicio->publicarBorradorEnActividades($this->docenteA, $borrador->fresh(), [
            'porcentaje' => 5,
        ]);

        $this->assertFalse($pub1['ya_publicado']);
        $this->assertTrue($pub2['ya_publicado']);
        $this->assertSame(1, Actividad::count());
        $this->assertSame($pub1['actividad']->id, $pub2['actividad']->id);
        $this->assertSame(IaBorradorTaller::ESTADO_PUBLICADO, $pub1['borrador']->estado);
        $this->assertSame($pub1['actividad']->id, $pub1['borrador']->actividad_id);
        $this->assertEquals(5.0, (float) $pub1['actividad']->evaluacion->porcentaje);
    }

    public function test_aislamiento_estricto_entre_docentes_en_propuesta_confirmacion_publicacion_y_descarte(): void
    {
        $guiaA = GuiaEstudio::create([
            'grupo_id' => $this->grupoA->id,
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Guía Privada A',
            'tema' => 'Privado',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'enlaces' => ['https://ejemplo.test/privada'],
            'estado' => GuiaEstudio::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        $conversacionA = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'grupo_contexto_id' => $this->grupoA->id,
            'titulo' => 'Aislamiento A',
        ]);
        $conversacionB = IaConversacion::create([
            'docente_id' => $this->docenteB->id,
            'grupo_contexto_id' => $this->grupoB->id,
            'titulo' => 'Aislamiento B',
        ]);

        $ejecutor = app(EjecutorHerramientasIa::class);
        $servicio = app(ActividadesService::class);

        // Docente B no puede proponer sobre grupo de Docente A
        $sobreGrupoAjeno = $ejecutor->ejecutarLlamada(
            docente: $this->docenteB,
            llamada: new LlamadaHerramientaIa('aj_grupo', 'crear_borrador_taller', [
                'grupo_id' => $this->grupoA->id,
                'tipo' => 'taller',
                'titulo' => 'Taller Ajeno',
                'descripcion' => 'No permitido.',
            ]),
            conversacion: $conversacionB,
        );
        $this->assertFalse($sobreGrupoAjeno->exitoso);
        $this->assertSame('acceso_denegado', $sobreGrupoAjeno->errorCodigo);

        // Docente B no puede proponer usando guía de Docente A
        $sobreGuiaAjena = $ejecutor->ejecutarLlamada(
            docente: $this->docenteB,
            llamada: new LlamadaHerramientaIa('aj_guia', 'crear_borrador_taller', [
                'grupo_id' => $this->grupoB->id,
                'tipo' => 'taller',
                'titulo' => 'Taller con Guía Ajena',
                'descripcion' => 'No permitido.',
                'guia_estudio_id' => $guiaA->id,
            ]),
            conversacion: $conversacionB,
        );
        $this->assertFalse($sobreGuiaAjena->exitoso);
        $this->assertSame('acceso_denegado', $sobreGuiaAjena->errorCodigo);

        // Propuesta válida de Docente A
        $propuestaA = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('ok_a', 'crear_borrador_taller', [
                'tipo' => 'taller',
                'titulo' => 'Taller Exclusivo A',
                'descripcion' => 'Consigna de A.',
                'fecha_limite' => '2026-12-22',
                'hora_limite' => '23:59',
            ]),
            conversacion: $conversacionA,
        );
        $this->assertTrue($propuestaA->exitoso);
        $accionA = IaAccionPendiente::query()->latest('id')->firstOrFail();

        // Docente B no puede confirmar acción pendiente de Docente A
        try {
            $ejecutor->confirmarAccionPendiente($this->docenteB, $accionA->id);
            $this->fail('Docente B no debió confirmar acción de Docente A.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $ejecutor->confirmarAccionPendiente($this->docenteA, $accionA->id);
        $borradorA = IaBorradorTaller::firstOrFail();

        // Docente B no puede publicar ni descartar borrador de Docente A en ActividadesService
        try {
            $servicio->publicarBorradorEnActividades($this->docenteB, $borradorA);
            $this->fail('Docente B no debió publicar borrador de Docente A.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        try {
            $servicio->descartarBorradorIa($this->docenteB, $borradorA);
            $this->fail('Docente B no debió descartar borrador de Docente A.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // Docente B tampoco puede operar desde GrupoActividades sobre borrador de Docente A
        $this->actingAs($this->usuarioDocenteB);

        Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoB->id])
            ->assertDontSee('Taller Exclusivo A')
            ->assertDontSee('Borradores del Asistente IA (no visibles para estudiantes)');

        try {
            Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoB->id])
                ->call('prepararPublicacionBorradorIa', $borradorA->id);
            $this->fail('Docente B no debió acceder al borrador de Docente A en Livewire.');
        } catch (ModelNotFoundException) {
            $this->assertTrue(true);
        }

        try {
            Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoB->id])
                ->call('descartarBorradorIa', $borradorA->id);
            $this->fail('Docente B no debió descartar el borrador de Docente A en Livewire.');
        } catch (ModelNotFoundException) {
            $this->assertTrue(true);
        }

        $this->assertSame(IaBorradorTaller::ESTADO_BORRADOR, $borradorA->fresh()->estado);
        $this->assertSame(0, Actividad::count());
    }

    public function test_publicacion_y_descarte_desde_grupo_actividades_y_visibilidad_posterior_para_estudiante(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-13 10:00:00', CalendarioService::ZONA_HORARIA));

        try {
            $servicio = app(ActividadesService::class);
            $evaluacionPlanificada = Evaluacion::create([
                'grupo_id' => $this->grupoA->id,
                'nombre' => 'Taller Planificado',
                'tipo' => 'taller',
                'porcentaje' => 25,
            ]);

            $this->actingAs($this->usuarioDocenteA);

            // Sin borradores IA la vista no muestra el bloque de borradores IA
            Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoA->id])
                ->assertDontSee('Borradores del Asistente IA (no visibles para estudiantes)')
                ->assertDontSee('Solo borrador · No visible para estudiantes');

            // Crear 2 borradores independientes: uno para publicar (sin fecha límite inicial) y otro para descartar
            $borradorPublicar = $servicio->crearBorradorIa($this->docenteA, $this->grupoA, [
                'tipo' => 'taller',
                'evaluacion_id' => $evaluacionPlanificada->id,
                'titulo' => 'Taller ORM Eloquent',
                'descripcion' => 'Modela relaciones 1:N y N:M.',
                'porcentaje' => 25,
            ]);
            $borradorDescartar = $servicio->crearBorradorIa($this->docenteA, $this->grupoA, [
                'tipo' => 'otro',
                'tipo_personalizado' => 'Laboratorio',
                'titulo' => 'Laboratorio Descartable',
                'descripcion' => 'Este borrador será descartado.',
            ]);

            $componente = Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoA->id])
                ->assertSee('Borradores del Asistente IA (no visibles para estudiantes)')
                ->assertSee('Solo borrador · No visible para estudiantes')
                ->assertSee('PDF listo')
                ->assertSee('Taller ORM Eloquent')
                ->assertSee('Laboratorio Descartable')
                ->assertSee('Ver PDF')
                ->assertSee('Descargar PDF')
                ->assertSee('Editar / Publicar')
                ->assertSee('Descartar');

            // Publicación directa sin fecha límite debe exigir fecha/hora
            $componente->call('publicarBorradorIa', $borradorPublicar->id)
                ->assertHasErrors('fecha_limite');
            $this->assertSame(0, Actividad::count());

            // Publicación directa cuando ya tiene fecha y hora límite válidas
            $borradorDirecto = $servicio->crearBorradorIa($this->docenteA, $this->grupoA, [
                'tipo' => 'actividad',
                'titulo' => 'Actividad Publicada Directo',
                'descripcion' => 'Consigna directa.',
                'fecha_limite' => '2026-12-21',
                'hora_limite' => '19:00',
            ]);
            $componente->call('publicarBorradorIa', $borradorDirecto->id)
                ->assertHasNoErrors();
            $this->assertSame(IaBorradorTaller::ESTADO_PUBLICADO, $borradorDirecto->fresh()->estado);
            $this->assertDatabaseHas('actividades', [
                'titulo' => 'Actividad Publicada Directo',
                'tipo' => 'actividad',
            ]);

            // Descartar el segundo borrador
            $componente->call('descartarBorradorIa', $borradorDescartar->id)
                ->assertDontSee('Laboratorio Descartable');
            $this->assertSame(IaBorradorTaller::ESTADO_DESCARTADO, $borradorDescartar->fresh()->estado);

            // Revisar, completar fecha/hora/título/% y confirmar publicación del primero
            $componente->call('prepararPublicacionBorradorIa', $borradorPublicar->id)
                ->assertSet('mostrarModalPublicarBorrador', true)
                ->set('borradorTitulo', 'Taller ORM Eloquent Definitivo')
                ->set('borradorFechaLimite', '2026-12-20')
                ->set('borradorHoraLimite', '22:30')
                ->set('borradorPorcentaje', '30')
                ->call('confirmarPublicacionBorradorIa')
                ->assertHasNoErrors()
                ->assertSet('mostrarModalPublicarBorrador', false)
                ->assertDontSee('Borradores del Asistente IA (no visibles para estudiantes)')
                ->assertSee('Taller ORM Eloquent Definitivo');

            $borradorPublicar->refresh();
            $this->assertSame(IaBorradorTaller::ESTADO_PUBLICADO, $borradorPublicar->estado);
            $this->assertNotNull($borradorPublicar->actividad_id);

            $actividad = Actividad::findOrFail($borradorPublicar->actividad_id);
            $this->assertSame('taller', $actividad->tipo);
            $this->assertSame('Taller ORM Eloquent Definitivo', $actividad->titulo);
            $this->assertSame('2026-12-20', $actividad->fecha_limite->format('Y-m-d'));
            $this->assertSame('22:30', substr((string) $actividad->hora_limite, 0, 5));

            // Vinculó la evaluación planificada sin duplicar registros (1 de directo + 1 planificada vinculada = 2)
            $this->assertSame(2, Evaluacion::count());
            $evaluacionPlanificada->refresh();
            $this->assertSame($actividad->id, $evaluacionPlanificada->actividad_id);
            $this->assertSame('Taller ORM Eloquent Definitivo', $evaluacionPlanificada->nombre);
            $this->assertEquals(30.0, (float) $evaluacionPlanificada->porcentaje);

            // Recién ahora el taller es visible para el estudiante en Talleres, Dashboard y Calendario
            $this->actingAs($this->usuarioEstudiante);

            Livewire::test(Talleres::class)
                ->assertSee('Taller ORM Eloquent Definitivo')
                ->assertDontSee('Laboratorio Descartable');

            Livewire::test(EstudianteDashboard::class)
                ->assertSee('Taller ORM Eloquent Definitivo');

            $itemsCalendario = app(CalendarioService::class)->obtenerItemsEnRangoParaEstudiante(
                $this->estudiante,
                Carbon::parse('2026-12-13', CalendarioService::ZONA_HORARIA),
                Carbon::parse('2026-12-25', CalendarioService::ZONA_HORARIA)
            );
            $this->assertNotEmpty(array_filter(
                $itemsCalendario,
                static fn (array $item): bool => str_contains((string) ($item['titulo'] ?? ''), 'Taller ORM Eloquent Definitivo')
            ));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_livewire_asistente_ia_soporta_propuesta_taller_edicion_rapida_confirmacion_rechazo_y_cero_sql_minimizado(): void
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
                                        'id' => 'call_ui_taller_1',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'crear_borrador_taller',
                                            'arguments' => json_encode([
                                                'tipo' => 'taller',
                                                'titulo' => 'Taller Inicial IA',
                                                'descripcion' => 'Consigna inicial propuesta por IA.',
                                                'porcentaje' => 10,
                                                'fecha_limite' => '2026-12-24',
                                                'hora_limite' => '18:00',
                                            ], JSON_THROW_ON_ERROR),
                                        ],
                                    ],
                                ],
                            ],
                            'finish_reason' => 'tool_calls',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 190, 'completion_tokens' => 65, 'total_tokens' => 255],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Propuesta de taller lista. Revísala en la tarjeta.',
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
                                        'id' => 'call_ui_taller_2',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'crear_borrador_taller',
                                            'arguments' => json_encode([
                                                'tipo' => 'actividad',
                                                'titulo' => 'Actividad Para Rechazar',
                                                'descripcion' => 'Consigna que será rechazada.',
                                            ], JSON_THROW_ON_ERROR),
                                        ],
                                    ],
                                ],
                            ],
                            'finish_reason' => 'tool_calls',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 190, 'completion_tokens' => 65, 'total_tokens' => 255],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Segunda propuesta de actividad lista.',
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 30, 'total_tokens' => 330],
                ], 200),
        ]);

        $this->actingAs($this->usuarioDocenteA);

        $componente = Livewire::test(AsistenteIa::class, ['grupoContextoId' => $this->grupoA->id])
            ->set('mensajeInput', 'Crea un taller de pruebas')
            ->call('enviarMensaje')
            ->assertSee('Pendiente de confirmación')
            ->assertSee('Taller Inicial IA')
            ->assertSee('Consigna inicial propuesta por IA.')
            ->assertSee('Confirmar y crear borrador')
            ->assertSee('Rechazar');

        $this->assertSame(0, IaBorradorTaller::count());
        $this->assertSame(0, Actividad::count());

        $acciones = $componente->get('accionesPendientes');
        $this->assertCount(1, $acciones);
        $this->assertArrayNotHasKey('parametros', $acciones[0]);
        $accionId = (int) $acciones[0]['id'];

        // Edición rápida antes de confirmar
        $componente->call('iniciarEdicionAccion', $accionId)
            ->assertSet('accionEditandoId', $accionId)
            ->set('edicionAccion.titulo', 'Taller Editado Desde UI')
            ->set('edicionAccion.descripcion', 'Consigna editada y ampliada por el docente.')
            ->set('edicionAccion.fecha_limite', '2026-12-27')
            ->set('edicionAccion.hora_limite', '21:30')
            ->set('edicionAccion.porcentaje', '20')
            ->call('confirmarAccionPendiente', $accionId)
            ->assertSet('accionEditandoId', null)
            ->assertSet('accionesPendientes', [])
            ->assertSet('urlAccionConfirmada', route('docente.grupo.actividades', ['grupoId' => $this->grupoA->id]))
            ->assertSee('Taller Editado Desde UI')
            ->assertSee('Ir a Borradores en Actividades');

        $this->assertSame(1, IaBorradorTaller::count());
        $this->assertSame(0, Actividad::count());
        $this->assertSame(0, Evaluacion::count());
        $this->assertSame(0, EvaluacionDigital::count());

        $borrador = IaBorradorTaller::firstOrFail();
        $this->assertSame('Taller Editado Desde UI', $borrador->titulo);
        $this->assertSame('Consigna editada y ampliada por el docente.', $borrador->descripcion);
        $this->assertSame('2026-12-27', $borrador->fecha_limite->format('Y-m-d'));
        $this->assertSame('21:30', $borrador->hora_limite);
        $this->assertEquals(20.0, (float) $borrador->porcentaje);
        $this->assertSame(IaBorradorTaller::ESTADO_BORRADOR, $borrador->estado);

        // Segunda propuesta para verificar 0 SQL al montar minimizado y rechazo
        $componente->set('mensajeInput', 'Propón otra actividad')
            ->call('enviarMensaje')
            ->assertSee('Actividad Para Rechazar');

        $accionRechazoId = (int) $componente->get('accionesPendientes')[0]['id'];

        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(AsistenteIa::class, ['grupoContextoId' => $this->grupoA->id])
            ->assertSet('cargado', false)
            ->assertSet('accionesPendientes', []);
        $queriesMinimizado = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(0, $queriesMinimizado);

        $componente->call('rechazarAccionPendiente', $accionRechazoId)
            ->assertSet('accionesPendientes', [])
            ->assertSet('avisoAccion', 'Propuesta rechazada. No se creó ningún borrador.')
            ->assertSet('urlAccionConfirmada', null);

        $this->assertSame(IaAccionPendiente::ESTADO_RECHAZADA, IaAccionPendiente::findOrFail($accionRechazoId)->estado);
        $this->assertSame(1, IaBorradorTaller::count());
        $this->assertSame(0, Actividad::count());
    }

    public function test_actividades_service_actualiza_conservando_evaluacion_y_ruta_minimizada_ejecuta_cero_sql_ia(): void
    {
        $servicio = app(ActividadesService::class);

        $actividad = $servicio->crearActividad($this->docenteA, $this->grupoA, [
            'tipo' => 'taller',
            'titulo' => 'Taller Original',
            'descripcion' => 'Descripción inicial',
            'fecha_limite' => '2026-12-20',
            'hora_limite' => '20:00',
            'porcentaje' => 20,
        ]);

        $evaluacionId = $actividad->evaluacion->id;

        $actualizada = $servicio->actualizarActividad($this->docenteA, $actividad, $this->grupoA, [
            'tipo' => 'proyecto',
            'titulo' => 'Proyecto Actualizado',
            'descripcion' => 'Nueva descripción',
            'fecha_limite' => '2026-12-22',
            'hora_limite' => '23:59',
            'porcentaje' => 25,
        ]);

        $this->assertSame('proyecto', $actualizada->tipo);
        $this->assertSame('Proyecto Actualizado', $actualizada->titulo);
        $this->assertSame($evaluacionId, $actualizada->evaluacion->id);
        $this->assertSame('taller', $actualizada->evaluacion->tipo);
        $this->assertEquals(25.0, (float) $actualizada->evaluacion->porcentaje);

        // Ruta completa docente con AsistenteIa minimizado ejecuta 0 consultas SQL a tablas ia_*
        $conversacion = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'grupo_contexto_id' => $this->grupoA->id,
            'titulo' => 'Chat con propuesta pendiente',
        ]);
        IaAccionPendiente::create([
            'conversacion_id' => $conversacion->id,
            'docente_id' => $this->docenteA->id,
            'herramienta' => 'crear_borrador_taller',
            'tipo' => IaAccionPendiente::TIPO_ESCRITURA,
            'idempotency_key' => 'uuid-test-min-0-sql',
            'estado' => IaAccionPendiente::ESTADO_PENDIENTE_CONFIRMACION,
            'resumen_docente' => ['titulo' => 'Taller Pendiente'],
            'parametros_validados' => ['titulo' => 'Taller Pendiente'],
            'expira_at' => now()->addMinutes(30),
        ]);

        $this->actingAs($this->usuarioDocenteA);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('docente.dashboard'))->assertOk();
        $queriesIaDashboard = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $sql): bool => str_contains($sql, 'ia_'))
            ->values();
        DB::disableQueryLog();

        $this->assertCount(0, $queriesIaDashboard);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('docente.grupo.actividades', $this->grupoA->id))->assertOk();
        $queriesAsistenteEnActividades = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $sql): bool => str_contains($sql, 'ia_conversaciones')
                || str_contains($sql, 'ia_mensajes')
                || str_contains($sql, 'ia_acciones_pendientes')
                || str_contains($sql, 'ia_consumos'))
            ->values();
        DB::disableQueryLog();

        $this->assertCount(0, $queriesAsistenteEnActividades);

        // Propiedades internas del modal de borrador IA están bloqueadas contra manipulación cliente
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoA->id])
            ->set('borradorPublicarId', 999);
    }
}
