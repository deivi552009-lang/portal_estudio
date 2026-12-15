<?php

namespace Tests\Feature\Ia;

use App\Livewire\Docente\AsistenteIa;
use App\Livewire\Docente\GuiasEstudio;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\GuiaEstudio;
use App\Models\GuiaEstudioExtracto;
use App\Models\GuiaEstudioTemario;
use App\Models\IaMensaje;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\Ia\AsistenteOrquestadorService;
use App\Services\Ia\DTOs\LlamadaHerramientaIa;
use App\Services\Ia\Herramientas\EjecutorHerramientasIa;
use App\Services\Ia\TemarioGuiaEstudioService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class TemarioGuiaEstudioYRestauracionTest extends TestCase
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

        Storage::fake('public');

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocenteA = User::factory()->create([
            'name' => 'Docente Temario A',
            'email' => 'docente.temario.a@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->usuarioDocenteA->id]);

        $this->usuarioDocenteB = User::factory()->create([
            'name' => 'Docente Temario B',
            'email' => 'docente.temario.b@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->usuarioDocenteB->id]);

        $this->usuarioEstudiante = User::factory()->create([
            'name' => 'Estudiante Temario',
            'email' => 'estudiante.temario@ejemplo.test',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante = Estudiante::create([
            'user_id' => $this->usuarioEstudiante->id,
            'carrera' => 'Ingeniería',
        ]);

        $materiaA = Materia::create(['nombre' => 'Cálculo Integral']);
        $materiaB = Materia::create(['nombre' => 'Física Moderna']);

        $this->grupoA = Grupo::create([
            'materia_id' => $materiaA->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
            'jornada' => 'Diurna',
            'dia_clase' => 'Lunes',
        ]);

        $this->grupoB = Grupo::create([
            'materia_id' => $materiaB->id,
            'docente_id' => $this->docenteB->id,
            'semestre' => 3,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
            'jornada' => 'Nocturna',
            'dia_clase' => 'Martes',
        ]);

        $this->grupoA->estudiantes()->attach($this->estudiante->id);

        Config::set('ia.habilitado', true);
        Config::set('ia.proveedores.deepseek.api_key', 'sk-temario-test-123');
        Config::set('ia.presupuesto_temporal.habilitado', true);
        Config::set('ia.presupuesto_temporal.limite_usd', 10.0);
        Config::set('ia.contexto.max_iteraciones_herramientas', 4);
    }

    public function test_migracion_guia_estudio_temarios_es_reversible_y_respeta_indices(): void
    {
        $this->assertTrue(Schema::hasTable('guia_estudio_temarios'));

        $ruta = 'database/migrations/2026_12_13_000003_create_guia_estudio_temarios_table.php';
        Artisan::call('migrate:rollback', ['--path' => $ruta]);
        $this->assertFalse(Schema::hasTable('guia_estudio_temarios'));

        Artisan::call('migrate', ['--path' => $ruta]);
        $this->assertTrue(Schema::hasTable('guia_estudio_temarios'));
    }

    public function test_restaurar_conversacion_archivada_en_servicio_y_livewire_con_aislamiento(): void
    {
        $orquestador = app(AsistenteOrquestadorService::class);
        $conversacion = $orquestador->crearConversacion($this->docenteA, $this->grupoA->id, 'Hilo Archivável');
        IaMensaje::create([
            'conversacion_id' => $conversacion->id,
            'rol' => IaMensaje::ROL_USER,
            'contenido' => 'Mensaje original del hilo',
        ]);
        $conversacion->forceFill(['mensajes_count' => 1])->save();
        $orquestador->archivarConversacion($this->docenteA, $conversacion->id);
        $this->assertTrue($conversacion->fresh()->estaArchivada());

        // Docente B no puede restaurar conversación de Docente A en el servicio
        try {
            $orquestador->restaurarConversacion($this->docenteB, $conversacion->id);
            $this->fail('No debía permitir restaurar conversación ajena.');
        } catch (ModelNotFoundException) {
            $this->assertTrue($conversacion->fresh()->estaArchivada());
        }

        // Estudiante recibe 403 en restaurarConversacion y prepararPromptContextual
        $this->actingAs($this->usuarioEstudiante);
        Livewire::test(AsistenteIa::class)
            ->call('restaurarConversacion', $conversacion->id)
            ->assertForbidden();
        Livewire::test(AsistenteIa::class)
            ->call('prepararPromptContextual', 'Hola', $this->grupoA->id)
            ->assertForbidden();

        // Docente B recibe mensaje seguro en Livewire
        $this->actingAs($this->usuarioDocenteB);
        Livewire::test(AsistenteIa::class)
            ->call('restaurarConversacion', $conversacion->id)
            ->assertSet('errorAsistente', 'No se encontró la conversación solicitada.');
        $this->assertTrue($conversacion->fresh()->estaArchivada());

        // Docente A muestra archivadas, selecciona la conversación archivada, ve el banner + botón Restaurar conversación
        $this->actingAs($this->usuarioDocenteA);
        $componente = Livewire::test(AsistenteIa::class)
            ->call('cargarSiNecesario')
            ->call('alternarArchivadas')
            ->assertSet('mostrarArchivadas', true)
            ->assertSee('aria-label="Restaurar conversación"', false)
            ->call('seleccionarConversacion', $conversacion->id)
            ->assertSet('conversacionActivaId', $conversacion->id)
            ->assertSet('conversacionActivaArchivada', true)
            ->assertSee('Esta conversación está archivada.')
            ->assertSee('wire:click="restaurarConversacion('.$conversacion->id.')"', false);

        // Restaura la conversación desde Livewire
        $componente->call('restaurarConversacion', $conversacion->id)
            ->assertSet('conversacionActivaId', $conversacion->id)
            ->assertSet('conversacionActivaArchivada', false)
            ->assertSet('avisoAccion', 'Conversación restaurada correctamente.')
            ->assertSee('Conversación restaurada correctamente.')
            ->assertSee('Mensaje original del hilo')
            ->assertDontSee('Esta conversación está archivada.');

        $this->assertNull($conversacion->fresh()->archivada_at);
        $this->assertSame($conversacion->id, session('docente_ia_conversacion_activa'));

        // Puede volver a enviar mensajes en la conversación restaurada
        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Hilo retomado con éxito.'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 15, 'total_tokens' => 55],
            ], 200),
        ]);

        $componente->set('mensajeInput', 'Continuemos con este hilo')
            ->call('enviarMensaje')
            ->assertSet('errorAsistente', null)
            ->assertSee('Continuemos con este hilo')
            ->assertSee('Hilo retomado con éxito.');

        $this->assertSame(3, $conversacion->fresh()->mensajes_count);
    }

    public function test_regla_solo_documentos_no_videos_en_servicio_y_herramientas(): void
    {
        $servicio = app(TemarioGuiaEstudioService::class);
        $ejecutor = app(EjecutorHerramientasIa::class);

        // 1. Guía solo enlace (video YouTube) -> rechazada
        $guiaVideoEnlace = GuiaEstudio::create([
            'grupo_id' => $this->grupoA->id,
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Clase en video YouTube',
            'tema' => 'Integrales',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://youtube.com/watch?v=abc123',
            'enlaces' => ['https://youtube.com/watch?v=abc123'],
            'estado' => GuiaEstudio::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        $evalEnlace = $servicio->esGuiaElegibleParaTemarioIa($guiaVideoEnlace);
        $this->assertFalse($evalEnlace['elegible']);
        $this->assertStringContainsString('solo está disponible para documentos', (string) $evalEnlace['motivo']);
        $this->assertStringContainsString('no para videos', (string) $evalEnlace['motivo']);

        $resPropEnlace = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c_vid_1', 'proponer_temario_desde_guia', [
                'guia_estudio_id' => $guiaVideoEnlace->id,
            ]),
        );
        $this->assertFalse($resPropEnlace->exitoso);
        $this->assertSame('parametros_invalidos', $resPropEnlace->errorCodigo);
        $this->assertStringContainsString('no para videos', $resPropEnlace->contenido);

        $resGuardEnlace = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c_vid_2', 'guardar_temario_guia', [
                'guia_estudio_id' => $guiaVideoEnlace->id,
                'unidades' => [
                    ['titulo' => 'Unidad 1', 'temas' => ['Tema 1']],
                ],
            ]),
        );
        $this->assertFalse($resGuardEnlace->exitoso);
        $this->assertSame('parametros_invalidos', $resGuardEnlace->errorCodigo);

        // 2. Guía con archivo .mp4 -> rechazada
        Storage::disk('public')->put('guias_estudio/clase.mp4', 'video binario');
        $guiaArchivoVideo = GuiaEstudio::create([
            'grupo_id' => $this->grupoA->id,
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Grabación de clase MP4',
            'tema' => 'Video',
            'tipo_recurso' => GuiaEstudio::TIPO_ARCHIVO,
            'archivo' => 'guias_estudio/clase.mp4',
            'archivo_nombre' => 'clase.mp4',
            'archivo_extension' => 'mp4',
            'estado' => GuiaEstudio::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        $evalMp4 = $servicio->esGuiaElegibleParaTemarioIa($guiaArchivoVideo);
        $this->assertFalse($evalMp4['elegible']);
        $this->assertStringContainsString('video', mb_strtolower((string) $evalMp4['motivo'], 'UTF-8'));

        $resPropMp4 = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c_mp4_1', 'proponer_temario_desde_guia', [
                'guia_estudio_id' => $guiaArchivoVideo->id,
            ]),
        );
        $this->assertFalse($resPropMp4->exitoso);
        $this->assertSame('parametros_invalidos', $resPropMp4->errorCodigo);

        // 3. PDF escaneado sin texto -> proponer devuelve escaneado_sin_texto y guardar_temario_guia lo rechaza
        $rutaEscaneado = 'guias_estudio/escaneado_temario.pdf';
        Storage::disk('public')->put($rutaEscaneado, '%PDF-1.4 sin texto');
        $guiaEscaneada = GuiaEstudio::create([
            'grupo_id' => $this->grupoA->id,
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Lectura Escaneada',
            'tema' => 'Lectura',
            'tipo_recurso' => GuiaEstudio::TIPO_ARCHIVO,
            'archivo' => $rutaEscaneado,
            'archivo_nombre' => 'escaneado_temario.pdf',
            'archivo_extension' => 'pdf',
            'estado' => GuiaEstudio::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);
        GuiaEstudioExtracto::create([
            'guia_estudio_id' => $guiaEscaneada->id,
            'archivo_ruta' => $rutaEscaneado,
            'archivo_sha256' => hash_file('sha256', Storage::disk('public')->path($rutaEscaneado)),
            'archivo_tamano' => 18,
            'estado' => GuiaEstudioExtracto::ESTADO_ESCANEADO_SIN_TEXTO,
            'paginas_total' => 1,
            'caracteres_extraidos' => 0,
            'texto_extraido' => null,
            'extraido_at' => now(),
        ]);

        $resGuardEsc = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c_scan_1', 'guardar_temario_guia', [
                'guia_estudio_id' => $guiaEscaneada->id,
                'unidades' => [
                    ['titulo' => 'Unidad inventada', 'temas' => ['Tema alucinado']],
                ],
            ]),
        );
        $this->assertFalse($resGuardEsc->exitoso);
        $this->assertSame('parametros_invalidos', $resGuardEsc->errorCodigo);
        $this->assertSame(0, GuiaEstudioTemario::count());

        // 4. Guía mixta con documento real (.txt) + enlace de apoyo -> SÍ elegible
        Storage::disk('public')->put('guias_estudio/integrales_mixta.txt', "Unidad 1: Integral definida.\nUnidad 2: Técnicas de integración.");
        $guiaMixta = GuiaEstudio::create([
            'grupo_id' => $this->grupoA->id,
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Guía Mixta Integrales',
            'tema' => 'Integrales',
            'tipo_recurso' => GuiaEstudio::TIPO_MIXTO,
            'archivo' => 'guias_estudio/integrales_mixta.txt',
            'archivo_nombre' => 'integrales_mixta.txt',
            'archivo_extension' => 'txt',
            'url_externa' => 'https://youtube.com/watch?v=apoyo',
            'enlaces' => ['https://youtube.com/watch?v=apoyo'],
            'estado' => GuiaEstudio::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        $evalMixta = $servicio->esGuiaElegibleParaTemarioIa($guiaMixta);
        $this->assertTrue($evalMixta['elegible']);
        $this->assertNull($evalMixta['motivo']);

        $resGuardMixta = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c_mixta_1', 'guardar_temario_guia', [
                'guia_estudio_id' => $guiaMixta->id,
                'unidades' => [
                    ['titulo' => 'Integral definida', 'duracion_horas' => 4, 'temas' => ['Sumas de Riemann', 'Teorema fundamental']],
                ],
            ]),
        );
        $this->assertTrue($resGuardMixta->exitoso);
        $this->assertSame(1, GuiaEstudioTemario::where('guia_estudio_id', $guiaMixta->id)->count());
    }

    public function test_flujo_completo_orquestador_guarda_temario_y_renderiza_enlace_seguro_sin_xss(): void
    {
        $rutaDoc = 'guias_estudio/guia_calculo_txt.txt';
        Storage::disk('public')->put(
            $rutaDoc,
            "Unidad 1: Límites y continuidad.\nUnidad 2: Derivadas y regla de la cadena.\nUnidad 3: Aplicaciones de optimización."
        );

        $guia = GuiaEstudio::create([
            'grupo_id' => $this->grupoA->id,
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Guía Fundamental de Cálculo',
            'descripcion' => 'Material base del primer corte.',
            'tema' => 'Cálculo',
            'tipo_recurso' => GuiaEstudio::TIPO_ARCHIVO,
            'archivo' => $rutaDoc,
            'archivo_nombre' => 'guia_calculo_txt.txt',
            'archivo_extension' => 'txt',
            'estado' => GuiaEstudio::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        $urlEsperada = route('docente.guias-estudio.temario', $guia);
        $rutaRelativaEsperada = "/docente/guias-estudio/{$guia->id}/temario";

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
                                        'id' => 'call_prop_tem_1',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'proponer_temario_desde_guia',
                                            'arguments' => json_encode([
                                                'guia_estudio_id' => $guia->id,
                                                'cantidad_unidades' => 2,
                                                'enfoque' => 'Práctico',
                                            ], JSON_THROW_ON_ERROR),
                                        ],
                                    ],
                                ],
                            ],
                            'finish_reason' => 'tool_calls',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 150, 'completion_tokens' => 40, 'total_tokens' => 190],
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
                                        'id' => 'call_guard_tem_2',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'guardar_temario_guia',
                                            'arguments' => json_encode([
                                                'guia_estudio_id' => $guia->id,
                                                'resumen' => 'Ruta de aprendizaje sobre límites y derivadas.',
                                                'enfoque' => 'Práctico',
                                                'unidades' => [
                                                    [
                                                        'titulo' => 'Unidad 1: Límites',
                                                        'duracion_horas' => 4,
                                                        'temas' => ['Límites laterales', 'Continuidad'],
                                                    ],
                                                    [
                                                        'titulo' => 'Unidad 2: Derivadas',
                                                        'duracion_horas' => 6,
                                                        'temas' => ['Regla de la cadena', 'Optimización'],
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
                    'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 90, 'total_tokens' => 390],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => "Listo, guardé el temario (2 unidades, 4 temas). Consúltalo aquí: {$urlEsperada} o en {$rutaRelativaEsperada}.",
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 420, 'completion_tokens' => 35, 'total_tokens' => 455],
                ], 200),
        ]);

        $this->actingAs($this->usuarioDocenteA);

        $componente = Livewire::test(AsistenteIa::class, ['grupoContextoId' => $this->grupoA->id])
            ->set('mensajeInput', "Genera el temario de la guía {$guia->id}")
            ->call('enviarMensaje')
            ->assertSet('errorAsistente', null)
            ->assertSee('<a href="'.$urlEsperada.'"', false)
            ->assertSee('<a href="'.$rutaRelativaEsperada.'"', false)
            ->assertDontSee('Regla de la cadena');

        $temario = GuiaEstudioTemario::query()->where('guia_estudio_id', $guia->id)->first();
        $this->assertNotNull($temario);
        $this->assertSame($this->docenteA->id, $temario->docente_id);
        $this->assertSame((int) $componente->get('conversacionActivaId'), $temario->conversacion_id);
        $this->assertSame(2, $temario->unidades_count);
        $this->assertSame(4, $temario->temas_count);
        $this->assertSame(10, $temario->horas_estimadas);
        $this->assertTrue($temario->generado_por_ia);
        $this->assertNotNull($temario->generado_at);

        // Docente B no puede guardar temario sobre guía de Docente A
        $ejecutor = app(EjecutorHerramientasIa::class);
        $resAjeno = $ejecutor->ejecutarLlamada(
            docente: $this->docenteB,
            llamada: new LlamadaHerramientaIa('c_ajeno', 'guardar_temario_guia', [
                'guia_estudio_id' => $guia->id,
                'unidades' => [['titulo' => 'Hack', 'temas' => ['Tema']]],
            ]),
        );
        $this->assertFalse($resAjeno->exitoso);
        $this->assertSame('acceso_denegado', $resAjeno->errorCodigo);

        // Verificación XSS, esquemas peligrosos, Markdown [texto](url) y backticks en formatearMensajeAsistenteHtml()
        $conversacionId = (int) $componente->get('conversacionActivaId');
        IaMensaje::create([
            'conversacion_id' => $conversacionId,
            'rol' => IaMensaje::ROL_ASSISTANT,
            'contenido' => '<script>alert(1)</script> javascript:alert(2) data:text/html,<svg/onload=alert(3)> [Ver temario](/docente/guias-estudio/'.$guia->id.'/temario) [Malicioso](javascript:alert(5)) `'.$rutaRelativaEsperada.'` https://seguro.test/ok"onclick="alert(4)',
        ]);

        $componente->call('seleccionarConversacion', $conversacionId)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('href="javascript:', false)
            ->assertDontSee('href="data:', false)
            ->assertDontSee('"onclick="', false)
            ->assertSee('<a href="/docente/guias-estudio/'.$guia->id.'/temario" class="font-semibold text-blue-700 underline break-all hover:text-blue-900">Ver temario</a>', false)
            ->assertSee('<a href="'.$rutaRelativaEsperada.'" class="font-semibold text-blue-700 underline break-all hover:text-blue-900">'.$rutaRelativaEsperada.'</a>', false)
            ->assertSee('<a href="https://seguro.test/ok" target="_blank" rel="noopener noreferrer"', false);
    }

    public function test_vista_temario_en_guias_estudio_ruta_directa_edicion_completado_y_restriccion_video(): void
    {
        $rutaTxt = 'guias_estudio/poo_unidad.txt';
        Storage::disk('public')->put($rutaTxt, 'Contenido POO');

        $guiaDoc = GuiaEstudio::create([
            'grupo_id' => $this->grupoA->id,
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Guía POO Interfaces',
            'descripcion' => 'Conceptos de herencia e interfaces.',
            'tema' => 'POO',
            'tipo_recurso' => GuiaEstudio::TIPO_ARCHIVO,
            'archivo' => $rutaTxt,
            'archivo_nombre' => 'poo_unidad.txt',
            'archivo_extension' => 'txt',
            'estado' => GuiaEstudio::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        $guiaVideo = GuiaEstudio::create([
            'grupo_id' => $this->grupoA->id,
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Video Explicativo POO',
            'tema' => 'POO Video',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://youtube.com/watch?v=poo123',
            'enlaces' => ['https://youtube.com/watch?v=poo123'],
            'estado' => GuiaEstudio::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        $guiaAjena = GuiaEstudio::create([
            'grupo_id' => $this->grupoB->id,
            'docente_id' => $this->docenteB->id,
            'titulo' => 'Guía Privada B',
            'tema' => 'Física',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'enlaces' => ['https://ejemplo.test/fisica'],
            'estado' => GuiaEstudio::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        $temarioService = app(TemarioGuiaEstudioService::class);
        $temarioService->guardarTemarioDesdeIa(
            docente: $this->docenteA,
            guia: $guiaDoc,
            unidadesRaw: [
                ['titulo' => 'Interfaces y Contratos', 'duracion_horas' => 3, 'temas' => ['Definición', 'Polimorfismo']],
                ['titulo' => 'Clases Abstractas', 'duracion_horas' => 2, 'temas' => ['Herencia']],
            ],
            resumen: 'Resumen inicial POO.',
        );

        // 1. Ruta directa: control de acceso (200 propietario, 403 docente ajeno, 403 estudiante, 404 inexistente)
        $this->actingAs($this->usuarioEstudiante)
            ->get(route('docente.guias-estudio.temario', $guiaDoc))
            ->assertForbidden();

        $this->actingAs($this->usuarioDocenteB)
            ->get(route('docente.guias-estudio.temario', $guiaDoc))
            ->assertForbidden();

        $this->actingAs($this->usuarioDocenteA)
            ->get('/docente/guias-estudio/999999/temario')
            ->assertNotFound();

        $respDirecta = $this->actingAs($this->usuarioDocenteA)
            ->get(route('docente.guias-estudio.temario', $guiaDoc))
            ->assertOk();

        $respDirecta->assertSee('Temario de la guía')
            ->assertSee('Guía POO Interfaces')
            ->assertSee('Ruta del Temario')
            ->assertSee('2 Unidades')
            ->assertSee('3 Temas')
            ->assertSee('Interfaces y Contratos')
            ->assertSee('5 horas')
            ->assertSee("/docente/guias-estudio/{$guiaDoc->id}/temario")
            ->assertSee('Crear taller desde temario')
            ->assertSee('Crear parcial / quiz')
            ->assertSee('Regenerar con IA')
            ->assertSee('Regenera el temario de la guía de estudio (Guía POO Interfaces): ')
            ->assertDontSee('proponer_temario_desde_guia')
            ->assertDontSee('guardar_temario_guia')
            ->assertDontSee('Mis Guías de Estudio');

        // 2. Listado muestra Ver guía (solo enlace al archivo/recurso) separado del botón dedicado «Ver temas»; abrirVistaGuiaTemario/cerrarVistaGuiaTemario alternan la vista
        $componente = Livewire::test(GuiasEstudio::class)
            ->assertSee('Mis Guías de Estudio')
            ->assertSee(route('docente.guias-estudio.ver', $guiaDoc), false)
            ->assertSee('wire:click="abrirVistaGuiaTemario('.$guiaDoc->id.')"', false)
            ->assertSee('Ver temas')
            ->assertDontSee('Ver temario');

        $htmlListado = $componente->html();
        $urlVerGuiaDoc = route('docente.guias-estudio.ver', $guiaDoc);
        $this->assertSame(
            1,
            preg_match('/<a\b[^>]*href="'.preg_quote($urlVerGuiaDoc, '/').'"[^>]*>/s', $htmlListado, $enlaceVerGuia)
        );
        $this->assertStringContainsString('aria-label="Ver guía"', $enlaceVerGuia[0]);
        $this->assertStringNotContainsString('abrirVistaGuiaTemario', $enlaceVerGuia[0]);

        $this->assertSame(
            1,
            preg_match(
                '/<button\b[^>]*wire:click="abrirVistaGuiaTemario\('.$guiaDoc->id.'\)"[^>]*>.*?<\/button>/s',
                $htmlListado,
                $botonVerTemas
            )
        );
        $this->assertStringContainsString('Ver temas', $botonVerTemas[0]);
        $this->assertStringContainsString('aria-label="Ver temas"', $botonVerTemas[0]);

        $componente->call('abrirVistaGuiaTemario', $guiaDoc->id)
            ->assertSet('guiaTemarioId', $guiaDoc->id)
            ->assertSee('Ruta del Temario')
            ->assertDontSee('Mis Guías de Estudio')
            ->call('cerrarVistaGuiaTemario')
            ->assertSet('guiaTemarioId', null)
            ->assertSee('Mis Guías de Estudio');

        // 3. Alternar completado y edición manual persisten cambios
        $componente->call('abrirVistaGuiaTemario', $guiaDoc->id)
            ->call('alternarUnidadCompletada', 1)
            ->assertSee('✓ Completado');

        $temarioActualizado = $guiaDoc->temario()->firstOrFail();
        $this->assertTrue($temarioActualizado->unidades[0]['completado']);
        $this->assertFalse($temarioActualizado->unidades[1]['completado']);

        $componente->call('iniciarEdicionTemario')
            ->assertSet('editandoTemario', true);

        $htmlEdicion = $componente->html();
        $posTituloResumen = strpos($htmlEdicion, 'Resumen del Temario');
        $this->assertNotFalse($posTituloResumen);

        $posAsideInicio = strrpos(substr($htmlEdicion, 0, $posTituloResumen), '<aside');
        $this->assertNotFalse($posAsideInicio);

        $posAsideFin = strpos($htmlEdicion, '</aside>', $posTituloResumen);
        $this->assertNotFalse($posAsideFin);

        $asideHtml = substr($htmlEdicion, $posAsideInicio, ($posAsideFin + strlen('</aside>')) - $posAsideInicio);
        $this->assertStringContainsString('xl:sticky', $asideHtml);
        $this->assertStringContainsString('wire:click="agregarUnidadTemario"', $asideHtml);
        $this->assertStringContainsString('Agregar unidad', $asideHtml);
        $this->assertStringContainsString('wire:click="guardarEdicionTemario"', $asideHtml);
        $this->assertStringContainsString('Guardar cambios', $asideHtml);
        $this->assertStringContainsString('wire:click="cancelarEdicionTemario"', $asideHtml);
        $this->assertStringContainsString('Cancelar', $asideHtml);
        $this->assertStringNotContainsString('Editar temario', $asideHtml);
        $this->assertSame(
            1,
            preg_match('/<button\b[^>]*\bdisabled\b[^>]*>.*?Crear taller desde temario.*?<\/button>/s', $asideHtml)
        );
        $this->assertSame(
            1,
            preg_match('/<button\b[^>]*\bdisabled\b[^>]*>.*?Crear parcial \/ quiz.*?<\/button>/s', $asideHtml)
        );

        $posRegenerar = strpos($asideHtml, 'Regenerar con IA');
        $posAgregar = strpos($asideHtml, 'wire:click="agregarUnidadTemario"');
        $posGuardar = strpos($asideHtml, 'wire:click="guardarEdicionTemario"');
        $posCancelar = strpos($asideHtml, 'wire:click="cancelarEdicionTemario"');
        $this->assertNotFalse($posRegenerar);
        $this->assertNotFalse($posAgregar);
        $this->assertNotFalse($posGuardar);
        $this->assertNotFalse($posCancelar);
        $this->assertTrue($posRegenerar < $posAgregar && $posAgregar < $posGuardar && $posGuardar < $posCancelar);

        $posRuta = strpos($htmlEdicion, 'Ruta del Temario');
        $this->assertNotFalse($posRuta);
        $this->assertGreaterThan($posRuta, $posAsideInicio);
        $columnaIzquierdaHtml = substr($htmlEdicion, $posRuta, $posAsideInicio - $posRuta);
        $this->assertStringContainsString('items-start', $columnaIzquierdaHtml);
        $this->assertStringNotContainsString('agregarUnidadTemario', $columnaIzquierdaHtml);
        $this->assertStringNotContainsString('guardarEdicionTemario', $columnaIzquierdaHtml);
        $this->assertStringNotContainsString('cancelarEdicionTemario', $columnaIzquierdaHtml);
        $this->assertStringNotContainsString('Agregar unidad', $columnaIzquierdaHtml);
        $this->assertStringNotContainsString('Guardar cambios', $columnaIzquierdaHtml);
        $this->assertStringNotContainsString('Cancelar', $columnaIzquierdaHtml);

        $componente->set('formTemarioResumen', 'Resumen editado por docente.')
            ->set('formTemarioUnidades.0.titulo', 'Interfaces Avanzadas')
            ->set('formTemarioUnidades.0.duracion_horas', '4')
            ->set('formTemarioUnidades.0.temas_texto', "Definición\nComposición\nInyección")
            ->call('guardarEdicionTemario')
            ->assertSet('editandoTemario', false)
            ->assertHasNoErrors('temario')
            ->assertSee('Interfaces Avanzadas')
            ->assertSee('Resumen editado por docente.');

        $temarioTrasEdicion = $guiaDoc->temario()->firstOrFail();
        $this->assertSame('Resumen editado por docente.', $temarioTrasEdicion->resumen);
        $this->assertSame(4, $temarioTrasEdicion->temas_count);
        $this->assertSame(6, $temarioTrasEdicion->horas_estimadas);
        $this->assertTrue($temarioTrasEdicion->unidades[0]['completado']);

        // 4. Guía de solo video/enlace muestra aviso de solo documentos y deshabilita Regenerar con IA
        $componente->call('abrirVistaGuiaTemario', $guiaVideo->id)
            ->assertSet('guiaTemarioId', $guiaVideo->id)
            ->assertSee('solo está disponible para documentos')
            ->assertSee('Solo disponible para documentos (PDF, DOCX, PPTX o TXT), no para videos.');

        // 5. Al cambiar filtros del panel izquierdo se cierra la vista de temario
        $componente->call('seleccionarFiltroVista', 'todas')
            ->assertSet('guiaTemarioId', null)
            ->assertSee('Mis Guías de Estudio');

        // 6. Docente A no puede abrir ni manipular guía ajena y propiedades Locked están protegidas
        $componente->call('abrirVistaGuiaTemario', $guiaAjena->id)
            ->assertHasErrors('guia')
            ->assertSet('guiaTemarioId', null);

        Livewire::test(GuiasEstudio::class)
            ->call('abrirVistaGuiaTemario', $guiaVideo->id)
            ->assertSet('guiaTemarioId', $guiaVideo->id)
            ->call('abrirVistaGuiaTemario', $guiaAjena->id)
            ->assertHasErrors('guia')
            ->assertSet('guiaTemarioId', $guiaVideo->id);

        foreach ([
            ['guiaTemarioId', $guiaAjena->id],
            ['editandoTemario', true],
        ] as [$prop, $val]) {
            try {
                Livewire::test(GuiasEstudio::class)->set($prop, $val);
                $this->fail("La propiedad Locked '{$prop}' no debió modificarse.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->assertTrue(true);
            }
        }

        // 6. Conexión contextual con AsistenteIa valida grupo propio, rechaza grupo ajeno y conserva 0 SQL minimizado
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(AsistenteIa::class)
            ->assertSet('cargado', false);
        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();

        Livewire::test(AsistenteIa::class)
            ->call('prepararPromptContextual', 'Genera el temario de la guía '.$guiaDoc->id, $this->grupoB->id)
            ->assertSet('errorAsistente', 'No tienes autorización para usar el grupo seleccionado.')
            ->assertSet('mensajeInput', '');

        Livewire::test(AsistenteIa::class)
            ->call('prepararPromptContextual', 'Genera el temario de la guía '.$guiaDoc->id, $this->grupoA->id)
            ->assertSet('cargado', true)
            ->assertSet('grupoContextoId', $this->grupoA->id)
            ->assertSet('mensajeInput', 'Genera el temario de la guía '.$guiaDoc->id);
    }

    public function test_soporta_hasta_24_unidades_y_rescata_o_limpia_bloques_dsml_de_deepseek(): void
    {
        $rutaDoc = 'guias_estudio/guia_16_sesiones.txt';
        Storage::disk('public')->put($rutaDoc, 'Contenido completo para 16 clases de herramientas de informática.');

        $guia = GuiaEstudio::create([
            'grupo_id' => $this->grupoA->id,
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Herramientas de informática',
            'tema' => 'Ofimática y Hardware',
            'tipo_recurso' => GuiaEstudio::TIPO_ARCHIVO,
            'archivo' => $rutaDoc,
            'archivo_nombre' => 'guia_16_sesiones.txt',
            'archivo_extension' => 'txt',
            'estado' => GuiaEstudio::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        // 16 clases (unidades) dentro del nuevo límite de 24 emitidas en formato textual DSML por DeepSeek
        $unidades16 = [];
        for ($i = 1; $i <= 16; $i++) {
            $unidades16[] = [
                'titulo' => "Sesión {$i} – Tema {$i}",
                'duracion_horas' => 2,
                'temas' => ["Subtema {$i}.1", "Subtema {$i}.2"],
            ];
        }

        $unidadesJson = json_encode($unidades16, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $urlEsperada = route('docente.guias-estudio.temario', $guia);

        $contenidoDsml = "Reorganicé el temario en 16 sesiones.\n\n"
            ."<｜｜DSML｜｜ calls>\n"
            ."<｜｜DSML｜｜ invoke name=\"guardar_temario_guia\">\n"
            ."<｜｜DSML｜｜ parameter name=\"guia_estudio_id\" string=\"false\">{$guia->id}</｜｜DSML｜｜ parameter>\n"
            ."<｜｜DSML｜｜ parameter name=\"resumen\" string=\"true\">Temario de 16 sesiones.</｜｜DSML｜｜ parameter>\n"
            ."<｜｜DSML｜｜ parameter name=\"unidades\" string=\"false\">{$unidadesJson}</｜｜DSML｜｜ parameter>\n"
            ."</｜｜DSML｜｜ invoke>\n"
            .'</｜｜DSML｜｜ calls>';

        Http::fake([
            'https://api.deepseek.com/chat/completions' => Http::sequence()
                ->push([
                    'model' => 'deepseek-flash',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => $contenidoDsml,
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 200, 'completion_tokens' => 300, 'total_tokens' => 500],
                ], 200)
                ->push([
                    'model' => 'deepseek-flash',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => "Listo, actualicé el temario a 16 sesiones: {$urlEsperada}\n<｜｜DSML｜｜ calls>bloque_residual_incompleto",
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 250, 'completion_tokens' => 40, 'total_tokens' => 290],
                ], 200),
        ]);

        $this->actingAs($this->usuarioDocenteA);

        Livewire::test(AsistenteIa::class, ['grupoContextoId' => $this->grupoA->id])
            ->set('mensajeInput', 'Regenera el temario para 16 clases')
            ->call('enviarMensaje')
            ->assertSet('errorAsistente', null)
            ->assertSee('Listo, actualicé el temario a 16 sesiones:')
            ->assertSee('<a href="'.$urlEsperada.'"', false)
            ->assertDontSee('DSML')
            ->assertDontSee('bloque_residual_incompleto')
            ->assertDontSee('guardar_temario_guia');

        $temario = GuiaEstudioTemario::query()->where('guia_estudio_id', $guia->id)->first();
        $this->assertNotNull($temario);
        $this->assertSame(16, $temario->unidades_count);
        $this->assertSame(32, $temario->temas_count);
        $this->assertSame(32, $temario->horas_estimadas);

        // Más de 24 unidades sigue siendo rechazado limpiamente
        $unidades25 = [];
        for ($i = 1; $i <= 25; $i++) {
            $unidades25[] = ['titulo' => "Unidad {$i}", 'temas' => ["Tema {$i}"]];
        }
        $res25 = app(EjecutorHerramientasIa::class)->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('c_25', 'guardar_temario_guia', [
                'guia_estudio_id' => $guia->id,
                'unidades' => $unidades25,
            ]),
        );
        $this->assertFalse($res25->exitoso);
        $this->assertSame('parametros_invalidos', $res25->errorCodigo);
    }
}
