<?php

namespace Tests\Feature\Ia;

use App\Livewire\Calendario\NotificacionesCalendario;
use App\Livewire\Docente\GrupoActividades;
use App\Livewire\Docente\QuizParciales;
use App\Livewire\Estudiante\EvaluacionesDigitales as EstudianteEvaluacionesDigitales;
use App\Models\Actividad;
use App\Models\CalendarioEvento;
use App\Models\CalendarioNotificacion;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\EvaluacionDigital;
use App\Models\Grupo;
use App\Models\IaAccionPendiente;
use App\Models\IaBorradorTaller;
use App\Models\IaConversacion;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\ActividadesService;
use App\Services\CalendarioService;
use App\Services\EvaluacionesDigitalesService;
use App\Services\Ia\Contratos\GeneradorImagenIaInterface;
use App\Services\Ia\DTOs\LlamadaHerramientaIa;
use App\Services\Ia\Herramientas\EjecutorHerramientasIa;
use App\Services\Ia\VisualizacionPdfIaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

class VisualesPdfYCalendarioIaTest extends TestCase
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
            'name' => 'Docente Visuales A',
            'email' => 'docente.visuales.a@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->usuarioDocenteA->id]);

        $this->usuarioDocenteB = User::factory()->create([
            'name' => 'Docente Visuales B',
            'email' => 'docente.visuales.b@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->usuarioDocenteB->id]);

        $this->usuarioEstudiante = User::factory()->create([
            'name' => 'Sofía Estudiante Visuales',
            'email' => 'sofia.visuales@ejemplo.test',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante = Estudiante::create(['user_id' => $this->usuarioEstudiante->id]);

        $materia = Materia::create(['nombre' => 'Arquitectura de Datos']);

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
        Config::set('ia.acciones_pendientes.expiracion_minutos', 30);
    }

    public function test_generacion_pdf_taller_con_graficos_diagrama_y_svg_sanitizado_seguro(): void
    {
        $generador = app(GeneradorImagenIaInterface::class);
        $this->assertInstanceOf(VisualizacionPdfIaService::class, $generador);

        // 1. Sanitización estricta de ilustracion_svg: bloquea <script>, onclick, href externo y conserva geometría segura
        $svgMalicioso = '<svg viewBox="0 0 300 180" onclick="alert(1)">'
            .'<script>alert("xss")</script>'
            .'<foreignObject><body xmlns="http://www.w3.org/1999/xhtml"><script>hack()</script></body></foreignObject>'
            .'<image href="https://evil.example/tracker.png" width="50" height="50"/>'
            .'<rect x="20" y="20" width="120" height="70" fill="#2563eb" onclick="evil()" style="background:url(https://evil.example/x)"/>'
            .'<text x="80" y="60" text-anchor="middle" fill="#ffffff">Nodo Seguro</text>'
            .'</svg>';

        $resSvg = $generador->generar([
            'tipo' => VisualizacionPdfIaService::TIPO_ILUSTRACION_SVG,
            'titulo' => 'Diagrama de Nodo Seguro',
            'descripcion' => 'Verificación de sanitización SVG.',
            'svg' => $svgMalicioso,
        ]);

        $this->assertNotNull($resSvg);
        $this->assertSame('image/svg+xml', $resSvg['mime']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $resSvg['data_uri']);

        $svgDecodificado = base64_decode(substr($resSvg['data_uri'], strlen('data:image/svg+xml;base64,')), true);
        $this->assertIsString($svgDecodificado);
        $this->assertStringContainsString('<rect', $svgDecodificado);
        $this->assertStringContainsString('Nodo Seguro', $svgDecodificado);
        $this->assertStringNotContainsString('<script', $svgDecodificado);
        $this->assertStringNotContainsString('foreignObject', $svgDecodificado);
        $this->assertStringNotContainsString('<image', $svgDecodificado);
        $this->assertStringNotContainsString('onclick', $svgDecodificado);
        $this->assertStringNotContainsString('evil.example', $svgDecodificado);
        $this->assertStringNotContainsString('style=', $svgDecodificado);

        // XXE / DOCTYPE rechazado por completo
        $this->assertNull($generador->generar([
            'tipo' => VisualizacionPdfIaService::TIPO_ILUSTRACION_SVG,
            'titulo' => 'XXE bloqueado',
            'svg' => '<!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><svg><text>&xxe;</text></svg>',
        ]));

        // Atributos con prefijo XML no permitido y anidación excesiva acotada de forma segura
        $svgAnidadoProfundo = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:evil="http://evil.example" viewBox="0 0 200 100">'
            .'<rect x="5" y="5" width="40" height="40" fill="#2563eb" evil:fill="#ff0000"/>'
            .str_repeat('<g>', 20).'<circle cx="100" cy="50" r="10" fill="#059669"/>'.str_repeat('</g>', 20)
            .'</svg>';
        $resAnidado = $generador->generar([
            'tipo' => VisualizacionPdfIaService::TIPO_ILUSTRACION_SVG,
            'titulo' => 'SVG con prefijo y profundidad acotada',
            'svg' => $svgAnidadoProfundo,
        ]);
        $this->assertNotNull($resAnidado);
        $svgAnidadoDecodificado = base64_decode(substr($resAnidado['data_uri'], strlen('data:image/svg+xml;base64,')), true);
        $this->assertIsString($svgAnidadoDecodificado);
        $this->assertStringNotContainsString('evil:', $svgAnidadoDecodificado);
        $this->assertStringNotContainsString('<circle', $svgAnidadoDecodificado);

        // 2. Herramienta CrearBorradorTallerTool con múltiples visuales + bloque malformado seguro
        $this->actingAs($this->usuarioDocenteA);
        $ejecutor = app(EjecutorHerramientasIa::class);
        $conversacion = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'grupo_contexto_id' => $this->grupoA->id,
            'titulo' => 'Taller con visuales',
        ]);

        $contenidoConBloqueMalformado = "# Taller de Análisis de Rendimiento\n\n"
            ."1. Analiza la gráfica de latencias por consulta.\n"
            ."2. Explica la distribución de tráfico por servicio.\n\n"
            ."```visual-ia\n{json_roto_sin_cerrar\n```\n\n"
            .'3. Describe el flujo de ejecución de una transacción.';

        $propuesta = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('call_vis_taller', 'crear_borrador_taller', [
                'grupo_id' => $this->grupoA->id,
                'tipo' => 'taller',
                'titulo' => 'Taller Visual de Rendimiento SQL',
                'descripcion' => 'Revisa los gráficos del PDF y entrega tu informe técnico.',
                'contenido_documento' => $contenidoConBloqueMalformado,
                'fecha_limite' => '2026-12-22',
                'hora_limite' => '23:59',
                'visuales' => [
                    [
                        'tipo' => 'grafico_barras',
                        'titulo' => 'Latencia promedio por consulta (ms)',
                        'eje_x' => 'Consulta',
                        'eje_y' => 'Milisegundos',
                        'datos' => [
                            ['etiqueta' => 'Q1 Index', 'valor' => 14],
                            ['etiqueta' => 'Q2 Join', 'valor' => 42],
                            ['etiqueta' => 'Q3 Scan', 'valor' => 128],
                        ],
                    ],
                    [
                        'tipo' => 'grafico_torta',
                        'titulo' => 'Distribución de carga SQL',
                        'datos' => [
                            ['etiqueta' => 'SELECT', 'valor' => 65],
                            ['etiqueta' => 'INSERT', 'valor' => 20],
                            ['etiqueta' => 'UPDATE', 'valor' => 15],
                        ],
                    ],
                    [
                        'tipo' => 'diagrama_flujo',
                        'titulo' => 'Ciclo de Transacción ACID',
                        'pasos' => [
                            ['titulo' => 'BEGIN', 'tipo' => 'inicio'],
                            ['titulo' => 'Validar restricciones', 'tipo' => 'decision', 'detalle' => 'FK y UNIQUE'],
                            ['titulo' => 'COMMIT', 'tipo' => 'fin'],
                        ],
                    ],
                    [
                        'tipo' => 'ilustracion_svg',
                        'titulo' => 'Esquema de Nodo Seguro',
                        'svg' => $svgMalicioso,
                    ],
                ],
            ]),
            conversacion: $conversacion,
        );

        $this->assertTrue($propuesta->exitoso, $propuesta->contenido);
        $payloadPropuesta = json_decode($propuesta->contenido, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('pendiente_confirmacion', $payloadPropuesta['estado']);
        $this->assertSame(4, $payloadPropuesta['resumen']['visuales_count']);

        $accion = IaAccionPendiente::findOrFail($payloadPropuesta['accion_pendiente_id']);
        $confirmacion = $ejecutor->confirmarAccionPendiente($this->docenteA, $accion->id);
        $this->assertFalse($confirmacion['ya_ejecutada']);

        $borrador = IaBorradorTaller::findOrFail($confirmacion['resultado']['borrador_taller_id']);
        $this->assertLessThanOrEqual(280, mb_strlen((string) $borrador->descripcion, 'UTF-8'));
        $this->assertStringNotContainsString('visual-ia', (string) $borrador->descripcion);
        $this->assertTrue($borrador->tienePdf());
        Storage::disk('local')->assertExists((string) $borrador->archivo_pdf);

        $bytesPdf = Storage::disk('local')->get((string) $borrador->archivo_pdf);
        $this->assertStringStartsWith('%PDF-', $bytesPdf);

        $parser = new Parser;
        $textoPdf = $parser->parseContent($bytesPdf)->getText();
        $this->assertStringContainsString('Taller Visual de Rendimiento SQL', $textoPdf);
        $this->assertStringContainsString('Latencia promedio por consulta (ms)', $textoPdf);
        $this->assertStringContainsString('Distribución de carga SQL', $textoPdf);
        $this->assertStringContainsString('Ciclo de Transacción ACID', $textoPdf);
        $this->assertStringContainsString('Esquema de Nodo Seguro', $textoPdf);
    }

    public function test_borrador_quiz_ia_con_recurso_visual_pdf_autorizado_y_vista_estudiante_sin_es_correcta(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 20, 9, 30, 0, 'America/Bogota'));

        try {
            $this->actingAs($this->usuarioDocenteA);
            $ejecutor = app(EjecutorHerramientasIa::class);
            $conversacion = IaConversacion::create([
                'docente_id' => $this->docenteA->id,
                'grupo_contexto_id' => $this->grupoA->id,
                'titulo' => 'Quiz con visuales',
            ]);

            $propuesta = $ejecutor->ejecutarLlamada(
                docente: $this->docenteA,
                llamada: new LlamadaHerramientaIa('call_vis_quiz', 'crear_borrador_evaluacion_digital', [
                    'grupo_id' => $this->grupoA->id,
                    'tipo' => EvaluacionDigital::TIPO_QUIZ,
                    'titulo' => 'Quiz Visual de Estructuras',
                    'fecha' => '2026-12-20',
                    'hora_inicio' => '09:00',
                    'hora_fin' => '11:00',
                    'porcentaje' => 15,
                    'preguntas' => [
                        [
                            'enunciado' => 'Según el gráfico de barras, ¿qué estructura tiene menor costo de búsqueda?',
                            'tipo' => 'multiple',
                            'opciones' => [
                                ['texto' => 'Tabla Hash', 'es_correcta' => true],
                                ['texto' => 'Lista Enlazada', 'es_correcta' => false],
                                ['texto' => 'Arreglo desordenado', 'es_correcta' => false],
                            ],
                            'recurso_visual' => [
                                'tipo' => 'grafico_barras',
                                'titulo' => 'Comparación de operaciones promedio',
                                'eje_x' => 'Estructura',
                                'eje_y' => 'Pasos',
                                'datos' => [
                                    ['etiqueta' => 'Hash', 'valor' => 1],
                                    ['etiqueta' => 'B-Tree', 'valor' => 4],
                                    ['etiqueta' => 'Lista', 'valor' => 25],
                                ],
                            ],
                        ],
                        [
                            'enunciado' => 'Analiza la tabla comparativa y justifica cuándo usarías un índice B-Tree.',
                            'tipo' => 'oracion',
                            'recurso_visual' => [
                                'tipo' => 'tabla_comparativa',
                                'titulo' => 'Índices Hash vs B-Tree',
                                'columnas' => ['Criterio', 'Hash', 'B-Tree'],
                                'filas' => [
                                    ['Igualdad (=)', 'O(1)', 'O(log n)'],
                                    ['Rangos (BETWEEN)', 'No soporta', 'Óptimo'],
                                ],
                            ],
                        ],
                    ],
                ]),
                conversacion: $conversacion,
            );

            $this->assertTrue($propuesta->exitoso, $propuesta->contenido);
            $payloadPropuesta = json_decode($propuesta->contenido, true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(2, $payloadPropuesta['resumen']['visuales_count']);

            $accion = IaAccionPendiente::findOrFail($payloadPropuesta['accion_pendiente_id']);
            $confirmacion = $ejecutor->confirmarAccionPendiente($this->docenteA, $accion->id);
            $this->assertFalse($confirmacion['ya_ejecutada']);

            $resultado = $confirmacion['resultado'];
            $borrador = EvaluacionDigital::with('preguntas.opciones')->findOrFail($resultado['evaluacion_digital_id']);

            $this->assertTrue((bool) $borrador->generada_por_ia);
            $this->assertSame(2, $resultado['visuales_count']);
            $this->assertSame(route('docente.quizzes.pdf.ver', $borrador), $resultado['url_ver_pdf']);
            $this->assertSame(route('docente.quizzes.pdf.descargar', $borrador), $resultado['url_descargar_pdf']);

            // Docente propietario puede ver (inline) y descargar (attachment) el PDF
            $resVer = $this->get(route('docente.quizzes.pdf.ver', $borrador));
            $resVer->assertOk();
            $resVer->assertHeader('Content-Type', 'application/pdf');
            $resVer->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('inline', (string) $resVer->headers->get('Content-Disposition'));
            $this->assertStringContainsString('no-store', (string) $resVer->headers->get('Cache-Control'));

            $bytesPdf = (string) $resVer->getContent();
            $this->assertStringStartsWith('%PDF-', $bytesPdf);
            $textoPdf = (new Parser)->parseContent($bytesPdf)->getText();
            $this->assertStringContainsString('Quiz Visual de Estructuras', $textoPdf);
            $this->assertStringContainsString('Comparación de operaciones promedio', $textoPdf);
            $this->assertStringContainsString('Índices Hash vs B-Tree', $textoPdf);
            $this->assertStringNotContainsString('es_correcta', $textoPdf);
            $this->assertStringNotContainsString('Correcta', $textoPdf);

            $resDesc = $this->get(route('docente.quizzes.pdf.descargar', $borrador));
            $resDesc->assertOk();
            $resDesc->assertHeader('Content-Type', 'application/pdf');
            $resDesc->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('attachment', (string) $resDesc->headers->get('Content-Disposition'));
            $this->assertStringContainsString('.pdf', (string) $resDesc->headers->get('Content-Disposition'));

            // Otro docente -> 403
            $this->actingAs($this->usuarioDocenteB);
            $this->get(route('docente.quizzes.pdf.ver', $borrador))->assertForbidden();
            $this->get(route('docente.quizzes.pdf.descargar', $borrador))->assertForbidden();

            // Estudiante -> 403
            $this->actingAs($this->usuarioEstudiante);
            $this->get(route('docente.quizzes.pdf.ver', $borrador))->assertForbidden();
            $this->get(route('docente.quizzes.pdf.descargar', $borrador))->assertForbidden();

            // Docente propietario edita enunciado en Livewire QuizParciales y conserva recurso_visual + botones PDF
            $this->actingAs($this->usuarioDocenteA);
            Livewire::test(QuizParciales::class)
                ->call('solicitarEditarBorrador', $borrador->id)
                ->assertSee('Ver PDF')
                ->assertSee('Descargar PDF')
                ->assertSee('data:image/svg+xml;base64,', false)
                ->call('editarPregunta', 0)
                ->set('preguntaActual.enunciado', 'Según el gráfico de barras actualizado, ¿qué estructura es más rápida?')
                ->call('solicitarAgregarPregunta')
                ->call('confirmarAgregarPregunta')
                ->assertHasNoErrors();

            $borrador->refresh()->load('preguntas');
            $this->assertNotNull($borrador->preguntas->first()->recurso_visual);
            $this->assertSame('grafico_barras', $borrador->preguntas->first()->recurso_visual['tipo']);

            // Publicar evaluación y verificar vista del estudiante con visual y sin es_correcta
            $servicioDigital = app(EvaluacionesDigitalesService::class);
            $huella = $servicioDigital->huellaBorrador($borrador);
            $publicada = $servicioDigital->publicar($borrador, $huella);

            $this->actingAs($this->usuarioEstudiante);
            $componenteEstudiante = Livewire::test(EstudianteEvaluacionesDigitales::class)
                ->call('seleccionarEvaluacion', $publicada->id)
                ->assertSee('Quiz Visual de Estructuras')
                ->assertSee('data:image/svg+xml;base64,', false)
                ->assertSee('Comparación de operaciones promedio')
                ->assertDontSee('es_correcta');

            $detalle = $componenteEstudiante->viewData('detalle');
            $this->assertNotEmpty($detalle['preguntas'][0]['visual']['data_uri'] ?? null);
            $this->assertArrayNotHasKey('es_correcta', $detalle['preguntas'][0]['opciones'][0]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_publicar_borrador_ia_taller_crea_evento_calendario_sin_duplicar_tipo_defecto_evento_y_notifica_docente(): void
    {
        $actividadesService = app(ActividadesService::class);
        $calendarioService = app(CalendarioService::class);

        // Caso A: tipo explícito 'taller'
        $borradorA = $actividadesService->crearBorradorIa($this->docenteA, $this->grupoA, [
            'tipo' => 'taller',
            'titulo' => 'Taller IA de Índices',
            'descripcion' => 'Resuelve el PDF adjunto.',
            'contenido_documento' => '1. Crea un índice compuesto.',
            'fecha_limite' => '2026-12-21',
            'hora_limite' => '18:00',
        ]);

        $resA = $actividadesService->publicarBorradorEnActividades($this->docenteA, $borradorA, [
            'tipo_evento_calendario' => CalendarioEvento::TIPO_TALLER,
        ]);

        $this->assertFalse($resA['ya_publicado']);
        $this->assertInstanceOf(CalendarioEvento::class, $resA['calendario_evento']);
        $this->assertSame(CalendarioEvento::TIPO_TALLER, $resA['calendario_evento']->tipo);
        $this->assertSame('Taller', $resA['calendario_evento']->etiquetaTipo());
        $this->assertSame(CalendarioEvento::ORIGEN_ACTIVIDAD_IA, $resA['calendario_evento']->origen_tipo);
        $this->assertSame($resA['actividad']->id, $resA['calendario_evento']->origen_id);

        // Re-publicación idempotente no duplica ni evento ni notificación
        $resARepetido = $actividadesService->publicarBorradorEnActividades($this->docenteA, $borradorA);
        $this->assertTrue($resARepetido['ya_publicado']);
        $this->assertSame(1, CalendarioEvento::count());
        $this->assertSame(1, CalendarioNotificacion::where('origen_tipo', CalendarioNotificacion::ORIGEN_EVENTO_CREADO)->count());

        // Caso B: tipo sin seleccionar '' desde Livewire GrupoActividades -> «evento» / «Evento» por defecto
        $borradorB = $actividadesService->crearBorradorIa($this->docenteA, $this->grupoA, [
            'tipo' => 'taller',
            'titulo' => 'Taller IA Tipo Por Defecto',
            'descripcion' => 'Entrega tu resumen del taller.',
            'contenido_documento' => '1. Analiza las dependencias funcionales.',
            'fecha_limite' => '2026-12-22',
            'hora_limite' => '19:30',
        ]);

        $this->actingAs($this->usuarioDocenteA);
        Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoA->id])
            ->call('prepararPublicacionBorradorIa', $borradorB->id)
            ->assertSet('borradorTipoEventoCalendario', CalendarioEvento::TIPO_TALLER)
            ->set('borradorTipoEventoCalendario', '')
            ->call('confirmarPublicacionBorradorIa')
            ->assertHasNoErrors()
            ->assertDispatched('calendario-notificaciones-actualizadas');

        $eventoB = CalendarioEvento::where('titulo', 'Taller IA Tipo Por Defecto')->firstOrFail();
        $this->assertSame(CalendarioEvento::TIPO_EVENTO, $eventoB->tipo);
        $this->assertSame('Evento', $eventoB->etiquetaTipo());

        // Verificar que docente y estudiante ven cada actividad UNA SOLA VEZ (sin duplicar Actividad + CalendarioEvento)
        $inicio = Carbon::parse('2026-12-20', CalendarioService::ZONA_HORARIA);
        $fin = Carbon::parse('2026-12-24', CalendarioService::ZONA_HORARIA);

        $itemsDocente = $calendarioService->obtenerItemsEnRangoParaDocente($this->docenteA, $inicio, $fin);
        $itemsEstudiante = $calendarioService->obtenerItemsEnRangoParaEstudiante($this->estudiante, $inicio, $fin);

        $coincidenciasADoc = array_values(array_filter(
            $itemsDocente,
            static fn (array $item): bool => str_contains((string) $item['titulo'], 'Taller IA de Índices')
        ));
        $coincidenciasBDoc = array_values(array_filter(
            $itemsDocente,
            static fn (array $item): bool => str_contains((string) $item['titulo'], 'Taller IA Tipo Por Defecto')
        ));
        $coincidenciasAEst = array_values(array_filter(
            $itemsEstudiante,
            static fn (array $item): bool => str_contains((string) $item['titulo'], 'Taller IA de Índices')
        ));
        $coincidenciasBEst = array_values(array_filter(
            $itemsEstudiante,
            static fn (array $item): bool => str_contains((string) $item['titulo'], 'Taller IA Tipo Por Defecto')
        ));

        $this->assertCount(1, $coincidenciasADoc);
        $this->assertSame('Taller', $coincidenciasADoc[0]['etiqueta']);
        $this->assertCount(1, $coincidenciasBDoc);
        $this->assertSame('Evento', $coincidenciasBDoc[0]['etiqueta']);
        $this->assertCount(1, $coincidenciasAEst);
        $this->assertCount(1, $coincidenciasBEst);

        // Verificar notificaciones creadas al docente (1 por evento creado)
        $notifs = CalendarioNotificacion::where('user_id', $this->usuarioDocenteA->id)
            ->where('origen_tipo', CalendarioNotificacion::ORIGEN_EVENTO_CREADO)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $notifs);
        $this->assertSame('Nuevo evento añadido al calendario', $notifs[0]->titulo);
        $this->assertStringContainsString('Taller IA de Índices', $notifs[0]->mensaje);
        $this->assertStringContainsString('Taller IA Tipo Por Defecto', $notifs[1]->mensaje);
        $this->assertStringContainsString('(Evento)', $notifs[1]->mensaje);

        // Al hacer click en «Ver calendario» en la notificación (abrirToastEnCalendario),
        // se persiste mostrada_toast_at + leida_at, desaparece inmediatamente y redirige al calendario sin reaparecer.
        $notifTallerA = $notifs[0];
        $notifTallerB = $notifs[1];

        $campana = Livewire::test(NotificacionesCalendario::class)
            ->assertSee('Ver calendario')
            ->assertSee('Calendario actualizado');

        $campana->call('abrirToastEnCalendario', $notifTallerA->id)
            ->assertRedirect(route('docente.calendario').'?fecha=2026-12-21');

        $notifTallerA->refresh();
        $this->assertNotNull($notifTallerA->mostrada_toast_at);
        $this->assertNotNull($notifTallerA->leida_at);

        // Al entrar al calendario, la notificación abierta no vuelve a aparecer como toast
        // y la otra notificación sigue pendiente para desaparecer en su lapso normal (cerrarToast).
        $campanaCalendario = Livewire::test(NotificacionesCalendario::class);
        $idsToastsRestantes = array_map(
            static fn (array $t): int => (int) $t['id'],
            $campanaCalendario->get('toasts')
        );
        $this->assertNotContains($notifTallerA->id, $idsToastsRestantes);
        $this->assertContains($notifTallerB->id, $idsToastsRestantes);

        // Otro docente no puede cerrar ni marcar leída la notificación ajena
        $this->actingAs($this->usuarioDocenteB);
        Livewire::test(NotificacionesCalendario::class)
            ->call('abrirToastEnCalendario', $notifTallerB->id);
        $this->assertNull($notifTallerB->fresh()->mostrada_toast_at);
        $this->assertNull($notifTallerB->fresh()->leida_at);
    }

    public function test_publicar_borrador_ia_quiz_y_parcial_registra_calendario_sin_duplicar_y_notifica_docente(): void
    {
        $this->actingAs($this->usuarioDocenteA);
        $servicioDigital = app(EvaluacionesDigitalesService::class);
        $calendarioService = app(CalendarioService::class);

        // 1. Parcial IA publicado con tipo automático (null -> 'parcial', etiqueta 'Parcial', color 'rose')
        $borradorParcial = $servicioDigital->crearBorrador($this->grupoA, [
            'tipo' => EvaluacionDigital::TIPO_PARCIAL,
            'titulo' => 'Parcial IA Modelo Relacional',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-23',
            'hora_inicio' => '08:00',
            'hora_fin' => '10:00',
            'generada_por_ia' => true,
            'preguntas' => [
                ['enunciado' => 'Explica 3FN.', 'tipo' => 'oracion', 'opciones' => []],
            ],
        ]);

        $huellaParcial = $servicioDigital->huellaBorrador($borradorParcial);
        $publicadoParcial = $servicioDigital->publicar($borradorParcial, $huellaParcial);

        // Doble publicación idempotente: no debe duplicar ni evento ni notificación
        $servicioDigital->publicar($publicadoParcial, $huellaParcial);

        $eventoParcial = CalendarioEvento::where('origen_tipo', CalendarioEvento::ORIGEN_EVALUACION_DIGITAL_IA)
            ->where('origen_id', $publicadoParcial->id)
            ->firstOrFail();

        $this->assertSame(CalendarioEvento::TIPO_PARCIAL, $eventoParcial->tipo);
        $this->assertTrue((bool) $eventoParcial->es_importante);
        $this->assertSame('Parcial', $eventoParcial->etiquetaTipo());

        // 2. Quiz IA publicado desde Livewire QuizParciales dejando tipo sin seleccionar '' -> «Evento» por defecto
        $borradorQuiz = $servicioDigital->crearBorrador($this->grupoA, [
            'tipo' => EvaluacionDigital::TIPO_QUIZ,
            'titulo' => 'Quiz IA Normalización',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-24',
            'hora_inicio' => '10:00',
            'hora_fin' => '11:00',
            'generada_por_ia' => true,
            'preguntas' => [
                ['enunciado' => 'Define clave primaria.', 'tipo' => 'oracion', 'opciones' => []],
            ],
        ]);

        Livewire::test(QuizParciales::class)
            ->call('solicitarEditarBorrador', $borradorQuiz->id)
            ->assertSet('borradorGeneradaPorIa', true)
            ->call('solicitarPublicacion')
            ->assertSet('mostrarConfirmacionPublicacion', true)
            ->assertSet('tipoEventoCalendarioPublicacion', CalendarioEvento::TIPO_QUIZ)
            ->set('tipoEventoCalendarioPublicacion', '')
            ->call('publicarConfirmado')
            ->assertHasNoErrors()
            ->assertDispatched('calendario-notificaciones-actualizadas');

        $quizPublicado = $borradorQuiz->fresh();
        $eventoQuiz = CalendarioEvento::where('origen_tipo', CalendarioEvento::ORIGEN_EVALUACION_DIGITAL_IA)
            ->where('origen_id', $quizPublicado->id)
            ->firstOrFail();

        $this->assertSame(CalendarioEvento::TIPO_EVENTO, $eventoQuiz->tipo);
        $this->assertSame('Evento', $eventoQuiz->etiquetaTipo());

        // Verificar que no hay duplicados en calendario docente ni estudiante y la etiqueta de Parcial es 'Parcial'
        $inicio = Carbon::parse('2026-12-22', CalendarioService::ZONA_HORARIA);
        $fin = Carbon::parse('2026-12-25', CalendarioService::ZONA_HORARIA);

        $itemsDocente = $calendarioService->obtenerItemsEnRangoParaDocente($this->docenteA, $inicio, $fin);
        $itemsEstudiante = $calendarioService->obtenerItemsEnRangoParaEstudiante($this->estudiante, $inicio, $fin);

        $parcialDoc = array_values(array_filter(
            $itemsDocente,
            static fn (array $item): bool => str_contains((string) $item['titulo'], 'Parcial IA Modelo Relacional')
        ));
        $quizDoc = array_values(array_filter(
            $itemsDocente,
            static fn (array $item): bool => str_contains((string) $item['titulo'], 'Quiz IA Normalización')
        ));
        $parcialEst = array_values(array_filter(
            $itemsEstudiante,
            static fn (array $item): bool => str_contains((string) $item['titulo'], 'Parcial IA Modelo Relacional')
        ));
        $quizEst = array_values(array_filter(
            $itemsEstudiante,
            static fn (array $item): bool => str_contains((string) $item['titulo'], 'Quiz IA Normalización')
        ));

        $this->assertCount(1, $parcialDoc);
        $this->assertSame('Parcial', $parcialDoc[0]['etiqueta']);
        $this->assertSame('rose', $parcialDoc[0]['color']);
        $this->assertCount(1, $quizDoc);
        $this->assertSame('Evento', $quizDoc[0]['etiqueta']);
        $this->assertCount(1, $parcialEst);
        $this->assertCount(1, $quizEst);

        $this->assertSame(2, CalendarioNotificacion::where('user_id', $this->usuarioDocenteA->id)
            ->where('origen_tipo', CalendarioNotificacion::ORIGEN_EVENTO_CREADO)
            ->count());
    }

    public function test_flujos_manuales_no_crean_eventos_ni_notificacion_evento_creado_y_siguen_visibles_una_sola_vez(): void
    {
        $this->actingAs($this->usuarioDocenteA);
        $actividadesService = app(ActividadesService::class);
        $servicioDigital = app(EvaluacionesDigitalesService::class);
        $calendarioService = app(CalendarioService::class);

        // 1. Actividad manual
        $actividadManual = $actividadesService->crearActividad($this->docenteA, $this->grupoA, [
            'tipo' => 'taller',
            'titulo' => 'Taller Manual Tradicional',
            'descripcion' => 'Creado manualmente por el docente.',
            'fecha_limite' => '2026-12-26',
            'hora_limite' => '23:59',
            'porcentaje' => 10,
        ]);

        // 2. Quiz digital manual (generada_por_ia = false por defecto)
        $quizManual = $servicioDigital->crearBorrador($this->grupoA, [
            'tipo' => EvaluacionDigital::TIPO_QUIZ,
            'titulo' => 'Quiz Manual Tradicional',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-27',
            'hora_inicio' => '14:00',
            'hora_fin' => '15:00',
            'preguntas' => [
                ['enunciado' => 'Pregunta manual.', 'tipo' => 'oracion', 'opciones' => []],
            ],
        ]);
        $this->assertFalse((bool) $quizManual->generada_por_ia);

        $huellaManual = $servicioDigital->huellaBorrador($quizManual);
        $servicioDigital->publicar($quizManual, $huellaManual);

        // 0 filas en calendario_eventos y 0 notificaciones evento_creado
        $this->assertSame(0, CalendarioEvento::count());
        $this->assertSame(0, CalendarioNotificacion::where('origen_tipo', CalendarioNotificacion::ORIGEN_EVENTO_CREADO)->count());

        // Siguen apareciendo normalmente una sola vez en el calendario para docente y estudiante
        $inicio = Carbon::parse('2026-12-25', CalendarioService::ZONA_HORARIA);
        $fin = Carbon::parse('2026-12-28', CalendarioService::ZONA_HORARIA);

        $itemsDocente = $calendarioService->obtenerItemsEnRangoParaDocente($this->docenteA, $inicio, $fin);
        $itemsEstudiante = $calendarioService->obtenerItemsEnRangoParaEstudiante($this->estudiante, $inicio, $fin);

        $this->assertCount(1, array_filter($itemsDocente, static fn (array $i): bool => $i['clave'] === "taller-{$actividadManual->id}"));
        $this->assertCount(1, array_filter($itemsDocente, static fn (array $i): bool => $i['clave'] === "digital-{$quizManual->id}"));
        $this->assertCount(1, array_filter($itemsEstudiante, static fn (array $i): bool => $i['clave'] === "taller-{$actividadManual->id}"));
        $this->assertCount(1, array_filter($itemsEstudiante, static fn (array $i): bool => $i['clave'] === "digital-{$quizManual->id}"));
    }

    public function test_migracion_aditiva_es_reversible_limpiamente(): void
    {
        $ruta = 'database/migrations/2026_12_14_000002_add_ia_visuales_y_calendario_origen_columns.php';

        $this->assertTrue(Schema::hasColumn('calendario_eventos', 'origen_tipo'));
        $this->assertTrue(Schema::hasColumn('calendario_eventos', 'origen_id'));
        $this->assertTrue(Schema::hasColumn('evaluaciones_digitales', 'generada_por_ia'));
        $this->assertTrue(Schema::hasColumn('evaluacion_digital_preguntas', 'recurso_visual'));

        Artisan::call('migrate:rollback', ['--path' => $ruta]);

        $this->assertFalse(Schema::hasColumn('calendario_eventos', 'origen_tipo'));
        $this->assertFalse(Schema::hasColumn('calendario_eventos', 'origen_id'));
        $this->assertFalse(Schema::hasColumn('evaluaciones_digitales', 'generada_por_ia'));
        $this->assertFalse(Schema::hasColumn('evaluacion_digital_preguntas', 'recurso_visual'));

        Artisan::call('migrate', ['--path' => $ruta]);

        $this->assertTrue(Schema::hasColumn('calendario_eventos', 'origen_tipo'));
        $this->assertTrue(Schema::hasColumn('calendario_eventos', 'origen_id'));
        $this->assertTrue(Schema::hasColumn('evaluaciones_digitales', 'generada_por_ia'));
        $this->assertTrue(Schema::hasColumn('evaluacion_digital_preguntas', 'recurso_visual'));
    }
}
