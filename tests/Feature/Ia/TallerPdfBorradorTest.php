<?php

namespace Tests\Feature\Ia;

use App\Livewire\Docente\GrupoActividades;
use App\Livewire\Docente\GrupoEstudiantes;
use App\Livewire\Estudiante\Dashboard as EstudianteDashboard;
use App\Livewire\Estudiante\Talleres;
use App\Models\Actividad;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Evaluacion;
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
use App\Services\Ia\Herramientas\Escritura\CrearBorradorTallerTool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

class TallerPdfBorradorTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $usuarioDocenteA;

    private User $usuarioDocenteB;

    private User $usuarioEstudianteInscrito;

    private User $usuarioEstudianteExterno;

    private Docente $docenteA;

    private Docente $docenteB;

    private Estudiante $estudianteInscrito;

    private Estudiante $estudianteExterno;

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
            'name' => 'Docente PDF A',
            'email' => 'docente.pdf.a@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->usuarioDocenteA->id]);

        $this->usuarioDocenteB = User::factory()->create([
            'name' => 'Docente PDF B',
            'email' => 'docente.pdf.b@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->usuarioDocenteB->id]);

        $this->usuarioEstudianteInscrito = User::factory()->create([
            'name' => 'Camila Inscrita',
            'email' => 'camila.inscrita@ejemplo.test',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudianteInscrito = Estudiante::create(['user_id' => $this->usuarioEstudianteInscrito->id]);

        $this->usuarioEstudianteExterno = User::factory()->create([
            'name' => 'Mateo Externo',
            'email' => 'mateo.externo@ejemplo.test',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudianteExterno = Estudiante::create(['user_id' => $this->usuarioEstudianteExterno->id]);

        $materia = Materia::create(['nombre' => 'Bases de Datos']);

        $this->grupoA = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 4,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
        ]);
        $this->grupoA->estudiantes()->attach($this->estudianteInscrito->id);

        $this->grupoB = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteB->id,
            'semestre' => 4,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
        ]);
        $this->grupoB->estudiantes()->attach($this->estudianteExterno->id);

        Config::set('ia.habilitado', true);
        Config::set('ia.proveedores.deepseek.api_key', 'sk-pdf-taller-test');
        Config::set('ia.presupuesto_temporal.habilitado', true);
        Config::set('ia.presupuesto_temporal.limite_usd', 10.0);
        Config::set('ia.acciones_pendientes.expiracion_minutos', 30);
    }

    public function test_generacion_en_dos_pasos_crea_pdf_independiente_en_disco_privado_con_preguntas_y_descripcion_breve(): void
    {
        $guia = GuiaEstudio::create([
            'grupo_id' => $this->grupoA->id,
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Guía Normalización SQL',
            'tema' => 'Normalización',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'enlaces' => ['https://ejemplo.test/normalizacion'],
            'estado' => GuiaEstudio::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        $instruccionesBreves = 'Entregar en parejas antes del viernes en formato PDF o SQL.';
        $contenidoDocumento = "## Objetivos\nAplicar primera, segunda y tercera forma normal.\n\n## Ejercicios del taller\n1. Identifica dependencias funcionales en la tabla Facturas.\n2. Normaliza el esquema de Biblioteca hasta 3FN.\n- Incluye diagrama entidad relacion y claves foraneas.";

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
                                        'id' => 'call_pdf_taller_1',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'crear_borrador_taller',
                                            'arguments' => json_encode([
                                                'tipo' => 'taller',
                                                'titulo' => 'Taller Práctico de Normalización 3FN',
                                                'descripcion' => $instruccionesBreves,
                                                'contenido_documento' => $contenidoDocumento,
                                                'porcentaje' => 15,
                                                'fecha_limite' => '2026-12-22',
                                                'hora_limite' => '23:59',
                                                'guia_estudio_id' => $guia->id,
                                            ], JSON_THROW_ON_ERROR),
                                        ],
                                    ],
                                ],
                            ],
                            'finish_reason' => 'tool_calls',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 210, 'completion_tokens' => 95, 'total_tokens' => 305],
                ], 200)
                ->push([
                    'model' => 'deepseek-chat',
                    'choices' => [
                        [
                            'message' => [
                                'role' => 'assistant',
                                'content' => 'Preparé la propuesta del taller PDF. Confírmala en la tarjeta del chat.',
                            ],
                            'finish_reason' => 'stop',
                        ],
                    ],
                    'usage' => ['prompt_tokens' => 310, 'completion_tokens' => 30, 'total_tokens' => 340],
                ], 200),
        ]);

        app(AsistenteOrquestadorService::class)->enviarMensaje(
            docente: $this->docenteA,
            mensajeUsuario: 'Crea un taller práctico de normalización a partir de mi guía',
            grupoContextoId: $this->grupoA->id,
        );

        // Paso 1: todavía no se ha creado ningún borrador ni PDF
        $this->assertSame(0, IaBorradorTaller::count());
        $this->assertSame(0, Actividad::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());

        $accion = IaAccionPendiente::query()->firstOrFail();
        $this->assertTrue((bool) ($accion->resumen_docente['genera_pdf'] ?? false));
        $this->assertStringContainsString('Entregar en parejas', (string) ($accion->resumen_docente['descripcion_resumen'] ?? ''));
        $this->assertStringContainsString('dependencias funcionales', (string) ($accion->resumen_docente['contenido_documento_resumen'] ?? ''));

        // Paso 2: confirmación crea el borrador y genera su PDF privado
        $confirmacion = app(EjecutorHerramientasIa::class)->confirmarAccionPendiente($this->docenteA, $accion->id);

        $this->assertFalse($confirmacion['ya_ejecutada']);
        $this->assertTrue((bool) ($confirmacion['resultado']['archivo_pdf_disponible'] ?? false));
        $this->assertNotEmpty($confirmacion['resultado']['url_ver_pdf']);
        $this->assertNotEmpty($confirmacion['resultado']['url_descargar_pdf']);

        $borrador = IaBorradorTaller::query()->firstOrFail();
        $this->assertSame(IaBorradorTaller::ESTADO_BORRADOR, $borrador->estado);
        $this->assertSame($instruccionesBreves, $borrador->descripcion);
        $this->assertSame($contenidoDocumento, $borrador->contenido_documento);
        $this->assertTrue($borrador->tienePdf());
        $this->assertStringStartsWith('ia_borradores_talleres/', (string) $borrador->archivo_pdf);
        $this->assertSame('taller-practico-de-normalizacion-3fn.pdf', $borrador->archivo_pdf_nombre);

        Storage::disk('local')->assertExists((string) $borrador->archivo_pdf);
        $this->assertSame([], Storage::disk('public')->allFiles());

        $bytes = Storage::disk('local')->get((string) $borrador->archivo_pdf);
        $this->assertStringStartsWith('%PDF-', $bytes);

        $textoExtraido = $this->extraerTextoPdf($bytes);
        $this->assertStringContainsString('Taller Práctico de Normalización 3FN', $textoExtraido);
        $this->assertStringContainsString('dependencias funcionales en la tabla Facturas', $textoExtraido);
        $this->assertStringContainsString('Normaliza el esquema de Biblioteca hasta 3FN', $textoExtraido);
        $this->assertStringContainsString('Entregar en parejas', $textoExtraido);
    }

    public function test_borrador_pdf_es_privado_e_invisible_para_estudiantes_y_otros_docentes(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', CalendarioService::ZONA_HORARIA));

        try {
            $borrador = app(ActividadesService::class)->crearBorradorIa($this->docenteA, $this->grupoA, [
                'tipo' => 'taller',
                'titulo' => 'Taller Privado Borrador PDF',
                'descripcion' => 'Solo para revisión interna del docente.',
                'contenido_documento' => "1. Pregunta confidencial sobre índices B-Tree.\n2. Pregunta sobre transacciones ACID.",
                'fecha_limite' => '2026-12-20',
                'hora_limite' => '23:59',
            ]);

            Storage::disk('local')->assertExists((string) $borrador->archivo_pdf);
            $this->assertSame([], Storage::disk('public')->allFiles());

            // Invisible en vistas y calendario del estudiante
            $this->actingAs($this->usuarioEstudianteInscrito);

            Livewire::test(Talleres::class)
                ->assertDontSee('Taller Privado Borrador PDF')
                ->assertViewHas('actividades', fn ($items): bool => $items->isEmpty());

            Livewire::test(EstudianteDashboard::class)
                ->assertDontSee('Taller Privado Borrador PDF')
                ->assertViewHas('actividades', fn ($items): bool => $items->isEmpty());

            $itemsCalendario = app(CalendarioService::class)->obtenerItemsEnRangoParaEstudiante(
                $this->estudianteInscrito,
                Carbon::parse('2026-12-14', CalendarioService::ZONA_HORARIA),
                Carbon::parse('2026-12-30', CalendarioService::ZONA_HORARIA)
            );
            $this->assertSame([], array_values(array_filter(
                $itemsCalendario,
                static fn (array $item): bool => str_contains((string) ($item['titulo'] ?? ''), 'Taller Privado Borrador PDF')
            )));

            // 403 para estudiante en rutas de borrador PDF
            $this->get(route('docente.borradores-talleres.ver', $borrador))->assertForbidden();
            $this->get(route('docente.borradores-talleres.descargar', $borrador))->assertForbidden();

            // 403 para Docente B en rutas de borrador PDF de Docente A
            $this->actingAs($this->usuarioDocenteB);
            $this->get(route('docente.borradores-talleres.ver', $borrador))->assertForbidden();
            $this->get(route('docente.borradores-talleres.descargar', $borrador))->assertForbidden();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_docente_puede_ver_descargar_y_editar_contenido_regenerando_pdf_sin_publicar(): void
    {
        $borrador = app(ActividadesService::class)->crearBorradorIa($this->docenteA, $this->grupoA, [
            'tipo' => 'taller',
            'titulo' => 'Taller Consultas SQL Inicial',
            'descripcion' => 'Instrucciones iniciales breves.',
            'contenido_documento' => "1. Escribe un SELECT con INNER JOIN.\n2. Agrupa ventas por mes.",
            'porcentaje' => 10,
            'fecha_limite' => '2026-12-22',
            'hora_limite' => '20:00',
        ]);

        $rutaPdfAnterior = (string) $borrador->archivo_pdf;
        Storage::disk('local')->assertExists($rutaPdfAnterior);

        $this->actingAs($this->usuarioDocenteA);

        // Ver PDF inline con cabeceras seguras
        $respuestaVer = $this->get(route('docente.borradores-talleres.ver', $borrador));
        $respuestaVer->assertOk();
        $respuestaVer->assertHeader('Content-Type', 'application/pdf');
        $respuestaVer->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', (string) $respuestaVer->headers->get('Content-Disposition'));
        $cacheVer = (string) $respuestaVer->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheVer);
        $this->assertStringContainsString('private', $cacheVer);

        // Descargar PDF como attachment con nombre .pdf
        $respuestaDescargar = $this->get(route('docente.borradores-talleres.descargar', $borrador));
        $respuestaDescargar->assertOk();
        $respuestaDescargar->assertHeader('X-Content-Type-Options', 'nosniff');
        $disposicionDescarga = (string) $respuestaDescargar->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment', $disposicionDescarga);
        $this->assertStringContainsString('.pdf', $disposicionDescarga);

        // Editar contenido_documento en modal y guardar SIN publicar
        $nuevoContenido = "## Sección Revisada por Docente\n1. Diseña una subconsulta correlacionada con EXISTS.\n2. Optimiza el índice compuesto en la tabla Pedidos.";

        Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoA->id])
            ->call('prepararPublicacionBorradorIa', $borrador->id)
            ->assertSet('mostrarModalPublicarBorrador', true)
            ->assertSet('borradorTienePdf', true)
            ->set('borradorTitulo', 'Taller Consultas SQL Editado')
            ->set('borradorDescripcion', 'Entrega individual antes del domingo.')
            ->set('borradorContenidoDocumento', $nuevoContenido)
            ->call('guardarCambiosBorradorIa')
            ->assertHasNoErrors()
            ->assertSet('borradorTienePdf', true);

        // Sigue en borrador y 0 actividades publicadas
        $this->assertSame(0, Actividad::count());
        $this->assertSame([], Storage::disk('public')->allFiles());

        $borrador->refresh();
        $this->assertSame(IaBorradorTaller::ESTADO_BORRADOR, $borrador->estado);
        $this->assertSame('Taller Consultas SQL Editado', $borrador->titulo);
        $this->assertSame('Entrega individual antes del domingo.', $borrador->descripcion);
        $this->assertSame($nuevoContenido, $borrador->contenido_documento);
        $this->assertNotSame($rutaPdfAnterior, $borrador->archivo_pdf);
        $this->assertSame('taller-consultas-sql-editado.pdf', $borrador->archivo_pdf_nombre);

        // PDF antiguo eliminado y nuevo PDF contiene el texto editado
        Storage::disk('local')->assertMissing($rutaPdfAnterior);
        Storage::disk('local')->assertExists((string) $borrador->archivo_pdf);

        $bytesNuevos = Storage::disk('local')->get((string) $borrador->archivo_pdf);
        $this->assertStringStartsWith('%PDF-', $bytesNuevos);
        $textoNuevo = $this->extraerTextoPdf($bytesNuevos);
        $this->assertStringContainsString('subconsulta correlacionada con EXISTS', $textoNuevo);
        $this->assertStringContainsString('Taller Consultas SQL Editado', $textoNuevo);
        $this->assertStringNotContainsString('INNER JOIN', $textoNuevo);
    }

    public function test_publicar_borrador_adjunta_pdf_publico_conserva_descripcion_breve_limpia_privado_y_autoriza_descarga(): void
    {
        $borrador = app(ActividadesService::class)->crearBorradorIa($this->docenteA, $this->grupoA, [
            'tipo' => 'taller',
            'titulo' => 'Taller Triggers y Procedimientos',
            'descripcion' => 'Revisa el PDF adjunto y sube tus scripts .sql.',
            'contenido_documento' => "1. Crea un trigger de auditoría AFTER INSERT.\n2. Implementa un procedimiento almacenado para cierre mensual.",
            'porcentaje' => 20,
            'fecha_limite' => '2026-12-23',
            'hora_limite' => '23:59',
        ]);

        $rutaPrivadaInicial = (string) $borrador->archivo_pdf;
        Storage::disk('local')->assertExists($rutaPrivadaInicial);

        $this->actingAs($this->usuarioDocenteA);

        $contenidoFinal = "1. Crea un trigger de auditoría AFTER INSERT en Ventas.\n2. Documenta un procedimiento almacenado transaccional con ROLLBACK.";

        Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoA->id])
            ->call('prepararPublicacionBorradorIa', $borrador->id)
            ->set('borradorDescripcion', 'Subir archivo comprimido con los scripts y capturas.')
            ->set('borradorContenidoDocumento', $contenidoFinal)
            ->call('confirmarPublicacionBorradorIa')
            ->assertHasNoErrors()
            ->assertSet('mostrarModalPublicarBorrador', false);

        $borrador->refresh();
        $this->assertSame(IaBorradorTaller::ESTADO_PUBLICADO, $borrador->estado);
        $this->assertNotNull($borrador->actividad_id);
        $this->assertNull($borrador->archivo_pdf);

        // El PDF privado temporal fue eliminado y sus rutas de borrador responden 404
        Storage::disk('local')->assertMissing($rutaPrivadaInicial);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->get(route('docente.borradores-talleres.ver', $borrador))->assertNotFound();
        $this->get(route('docente.borradores-talleres.descargar', $borrador))->assertNotFound();

        $actividad = Actividad::findOrFail($borrador->actividad_id);
        $this->assertSame('Subir archivo comprimido con los scripts y capturas.', $actividad->descripcion);
        $this->assertStringNotContainsString('ROLLBACK', (string) $actividad->descripcion);
        $this->assertNotNull($actividad->archivo);
        $this->assertStringStartsWith('actividades/', (string) $actividad->archivo);
        Storage::disk('public')->assertExists((string) $actividad->archivo);

        $bytesPublicos = Storage::disk('public')->get((string) $actividad->archivo);
        $this->assertStringStartsWith('%PDF-', $bytesPublicos);
        $textoPublico = $this->extraerTextoPdf($bytesPublicos);
        $this->assertStringContainsString('procedimiento almacenado transaccional con ROLLBACK', $textoPublico);

        // Docente propietario puede ver el archivo de la actividad publicada
        $this->get(route('docente.actividad.archivo', $actividad))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Estudiante inscrito ve los enlaces y puede ver y descargar el PDF
        $this->actingAs($this->usuarioEstudianteInscrito);

        Livewire::test(Talleres::class)
            ->assertSee('Taller Triggers y Procedimientos')
            ->assertSee(route('estudiante.actividad.archivo.ver', $actividad), false)
            ->assertSee(route('estudiante.actividad.archivo.descargar', $actividad), false);

        $verEstudiante = $this->get(route('estudiante.actividad.archivo.ver', $actividad));
        $verEstudiante->assertOk();
        $verEstudiante->assertHeader('Content-Type', 'application/pdf');
        $verEstudiante->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', (string) $verEstudiante->headers->get('Content-Disposition'));

        $descargarEstudiante = $this->get(route('estudiante.actividad.archivo.descargar', $actividad));
        $descargarEstudiante->assertOk();
        $descargarEstudiante->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment', (string) $descargarEstudiante->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.pdf', (string) $descargarEstudiante->headers->get('Content-Disposition'));

        // Estudiante NO inscrito recibe 403
        $this->actingAs($this->usuarioEstudianteExterno);
        $this->get(route('estudiante.actividad.archivo.ver', $actividad))->assertForbidden();
        $this->get(route('estudiante.actividad.archivo.descargar', $actividad))->assertForbidden();
    }

    public function test_descarte_y_eliminacion_de_grupo_limpian_pdf_privado_y_creacion_manual_sigue_intacta(): void
    {
        $servicio = app(ActividadesService::class);

        // 1. Descarte de borrador limpia el PDF privado
        $borradorDescartar = $servicio->crearBorradorIa($this->docenteA, $this->grupoA, [
            'tipo' => 'taller',
            'titulo' => 'Borrador Para Descartar',
            'descripcion' => 'Instrucciones breves.',
            'contenido_documento' => '1. Ejercicio que será descartado.',
        ]);
        $rutaDescartado = (string) $borradorDescartar->archivo_pdf;
        Storage::disk('local')->assertExists($rutaDescartado);

        $servicio->descartarBorradorIa($this->docenteA, $borradorDescartar);

        $borradorDescartar->refresh();
        $this->assertSame(IaBorradorTaller::ESTADO_DESCARTADO, $borradorDescartar->estado);
        $this->assertNull($borradorDescartar->archivo_pdf);
        Storage::disk('local')->assertMissing($rutaDescartado);

        // 2. Creación manual con y sin archivo sigue funcionando exactamente igual
        $this->actingAs($this->usuarioDocenteA);

        Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoA->id])
            ->set('tipo', 'taller')
            ->set('titulo', 'Taller Manual Sin Archivo')
            ->set('descripcion', 'Descripción manual sin archivo.')
            ->set('porcentajeTaller', '10')
            ->set('fechaLimite', '2026-12-25')
            ->set('horaLimite', '23:59')
            ->call('crearActividad')
            ->assertHasNoErrors();

        $archivoManual = UploadedFile::fake()->create('guia-manual.pdf', 120, 'application/pdf');

        Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoA->id])
            ->set('tipo', 'taller')
            ->set('titulo', 'Taller Manual Con Archivo')
            ->set('descripcion', 'Descripción manual con archivo.')
            ->set('porcentajeTaller', '15')
            ->set('fechaLimite', '2026-12-26')
            ->set('horaLimite', '23:59')
            ->set('archivo', $archivoManual)
            ->call('crearActividad')
            ->assertHasNoErrors();

        $manualSin = Actividad::where('titulo', 'Taller Manual Sin Archivo')->firstOrFail();
        $manualCon = Actividad::where('titulo', 'Taller Manual Con Archivo')->firstOrFail();

        $this->assertNull($manualSin->archivo);
        $this->assertNotNull($manualCon->archivo);
        $this->assertStringStartsWith('actividades/', (string) $manualCon->archivo);
        Storage::disk('public')->assertExists((string) $manualCon->archivo);
        $this->assertSame(2, Evaluacion::count());

        // 3. Al eliminar el grupo se limpia también el PDF privado de sus borradores IA
        $borradorEnGrupo = $servicio->crearBorradorIa($this->docenteA, $this->grupoA, [
            'tipo' => 'proyecto',
            'titulo' => 'Proyecto Borrador Antes de Eliminar Grupo',
            'descripcion' => 'Descripción breve.',
            'contenido_documento' => '1. Consigna del proyecto.',
        ]);
        $rutaPrivadaGrupo = (string) $borradorEnGrupo->archivo_pdf;
        Storage::disk('local')->assertExists($rutaPrivadaGrupo);

        Livewire::test(GrupoEstudiantes::class)
            ->call('solicitarEliminacion', $this->grupoA->id)
            ->call('confirmarEliminacion')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('grupos', ['id' => $this->grupoA->id]);
        Storage::disk('local')->assertMissing($rutaPrivadaGrupo);
        Storage::disk('public')->assertMissing((string) $manualCon->archivo);
    }

    public function test_descripcion_extensa_con_preguntas_o_duplicada_se_condensa_y_pdf_conserva_todo_el_contenido(): void
    {
        $contenidoCompleto = "## Objetivos\nDominar consultas avanzadas y optimización de índices en PostgreSQL.\n\n## Ejercicios del taller\n1. Diseña una consulta con CTE recursivo para jerarquías de categorías.\n2. Analiza el plan EXPLAIN ANALYZE y propone un índice compuesto.\n3. Documenta las mejoras de latencia en una tabla comparativa.\n- Entrega el script .sql y las capturas de ejecución.";

        $descripcionConIntroYPreguntas = "Resuelve el taller en parejas y sube un archivo ZIP con tus scripts SQL antes del cierre.\n\n## Ejercicios del taller\n1. Diseña una consulta con CTE recursivo para jerarquías de categorías.\n2. Analiza el plan EXPLAIN ANALYZE y propone un índice compuesto.";

        $ejecutor = app(EjecutorHerramientasIa::class);
        $servicio = app(ActividadesService::class);
        $conversacion = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'grupo_contexto_id' => $this->grupoA->id,
            'titulo' => 'Taller descripción breve PDF',
        ]);

        // Caso 1: descripcion incluye intro breve + encabezados/preguntas junto con contenido_documento
        $res1 = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('call_condensa_1', 'crear_borrador_taller', [
                'grupo_id' => $this->grupoA->id,
                'tipo' => 'taller',
                'titulo' => 'Taller Optimización SQL',
                'descripcion' => $descripcionConIntroYPreguntas,
                'contenido_documento' => $contenidoCompleto,
                'porcentaje' => 15,
                'fecha_limite' => '2026-12-27',
                'hora_limite' => '23:59',
            ]),
            conversacion: $conversacion,
        );

        $this->assertTrue($res1->exitoso);
        $accion1 = IaAccionPendiente::query()->latest('id')->firstOrFail();

        $descPropuesta1 = (string) ($accion1->parametros_validados['descripcion'] ?? '');
        $this->assertLessThanOrEqual(CrearBorradorTallerTool::MAX_DESCRIPCION_BREVE, mb_strlen($descPropuesta1, 'UTF-8'));
        $this->assertSame('Resuelve el taller en parejas y sube un archivo ZIP con tus scripts SQL antes del cierre.', $descPropuesta1);
        $this->assertStringNotContainsString('##', $descPropuesta1);
        $this->assertStringNotContainsString('1. Diseña', $descPropuesta1);
        $this->assertSame($contenidoCompleto, (string) ($accion1->parametros_validados['contenido_documento'] ?? ''));

        $conf1 = $ejecutor->confirmarAccionPendiente($this->docenteA, $accion1->id);
        $borrador1 = IaBorradorTaller::findOrFail($conf1['resultado']['borrador_taller_id']);

        $this->assertSame($descPropuesta1, $borrador1->descripcion);
        $this->assertSame($contenidoCompleto, $borrador1->contenido_documento);

        $textoPdf1 = $this->extraerTextoPdf((string) Storage::disk('local')->get((string) $borrador1->archivo_pdf));
        $this->assertStringContainsString('CTE recursivo para jerarquías de categorías', $textoPdf1);
        $this->assertStringContainsString('EXPLAIN ANALYZE', $textoPdf1);

        // Caso 2: descripcion duplicada exactamente igual a contenido_documento (sin intro previa)
        $res2 = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('call_condensa_2', 'crear_borrador_taller', [
                'grupo_id' => $this->grupoA->id,
                'tipo' => 'taller',
                'titulo' => 'Taller Duplicado en Descripción',
                'descripcion' => $contenidoCompleto,
                'contenido_documento' => $contenidoCompleto,
                'porcentaje' => 10,
                'fecha_limite' => '2026-12-28',
                'hora_limite' => '20:00',
            ]),
            conversacion: $conversacion,
        );

        $this->assertTrue($res2->exitoso);
        $accion2 = IaAccionPendiente::query()->latest('id')->firstOrFail();

        $descPropuesta2 = (string) ($accion2->parametros_validados['descripcion'] ?? '');
        $this->assertSame(ActividadesService::DESCRIPCION_DEFECTO_PDF, $descPropuesta2);
        $this->assertLessThanOrEqual(CrearBorradorTallerTool::MAX_DESCRIPCION_BREVE, mb_strlen($descPropuesta2, 'UTF-8'));
        $this->assertStringNotContainsString('##', $descPropuesta2);
        $this->assertStringNotContainsString('1. Diseña', $descPropuesta2);

        $conf2 = $ejecutor->confirmarAccionPendiente($this->docenteA, $accion2->id);
        $borrador2 = IaBorradorTaller::findOrFail($conf2['resultado']['borrador_taller_id']);
        $this->assertSame(ActividadesService::DESCRIPCION_DEFECTO_PDF, $borrador2->descripcion);
        $this->assertSame($contenidoCompleto, $borrador2->contenido_documento);

        // Al publicar el taller, actividades.descripcion conserva solo el resumen breve y el PDF adjunto tiene el desarrollo completo
        $publicacion = $servicio->publicarBorradorEnActividades($this->docenteA, $borrador2);
        $actividad = $publicacion['actividad'];

        $this->assertSame(ActividadesService::DESCRIPCION_DEFECTO_PDF, $actividad->descripcion);
        $this->assertLessThanOrEqual(CrearBorradorTallerTool::MAX_DESCRIPCION_BREVE, mb_strlen((string) $actividad->descripcion, 'UTF-8'));
        $this->assertStringNotContainsString('CTE recursivo', (string) $actividad->descripcion);
        Storage::disk('public')->assertExists((string) $actividad->archivo);

        $textoPdfPublico = $this->extraerTextoPdf((string) Storage::disk('public')->get((string) $actividad->archivo));
        $this->assertStringContainsString('CTE recursivo para jerarquías de categorías', $textoPdfPublico);
        $this->assertStringContainsString('EXPLAIN ANALYZE', $textoPdfPublico);
    }

    public function test_si_modelo_omite_contenido_documento_y_vuelca_preguntas_en_descripcion_pasa_al_pdf_y_condensa_descripcion(): void
    {
        $tallerCompletoEnDescripcion = "## Taller de Transacciones ACID\n1. Explica los niveles de aislamiento READ COMMITTED y SERIALIZABLE.\n2. Simula un deadlock entre dos sesiones concurrentes y explica cómo resolverlo.\n3. Entrega evidencias en SQL y conclusiones.";

        $ejecutor = app(EjecutorHerramientasIa::class);
        $servicio = app(ActividadesService::class);
        $conversacion = IaConversacion::create([
            'docente_id' => $this->docenteA->id,
            'grupo_contexto_id' => $this->grupoA->id,
            'titulo' => 'Fallback contenido PDF',
        ]);

        $res = $ejecutor->ejecutarLlamada(
            docente: $this->docenteA,
            llamada: new LlamadaHerramientaIa('call_fallback_pdf', 'crear_borrador_taller', [
                'grupo_id' => $this->grupoA->id,
                'tipo' => 'taller',
                'titulo' => 'Taller Transacciones ACID',
                'descripcion' => $tallerCompletoEnDescripcion,
                'porcentaje' => 20,
                'fecha_limite' => '2026-12-29',
                'hora_limite' => '23:59',
            ]),
            conversacion: $conversacion,
        );

        $this->assertTrue($res->exitoso);
        $accion = IaAccionPendiente::query()->latest('id')->firstOrFail();

        $descPropuesta = (string) ($accion->parametros_validados['descripcion'] ?? '');
        $docPropuesto = (string) ($accion->parametros_validados['contenido_documento'] ?? '');

        $this->assertSame($tallerCompletoEnDescripcion, $docPropuesto);
        $this->assertSame(ActividadesService::DESCRIPCION_DEFECTO_PDF, $descPropuesta);
        $this->assertLessThanOrEqual(CrearBorradorTallerTool::MAX_DESCRIPCION_BREVE, mb_strlen($descPropuesta, 'UTF-8'));
        $this->assertStringNotContainsString('deadlock', $descPropuesta);
        $this->assertStringNotContainsString('1. Explica', $descPropuesta);

        $conf = $ejecutor->confirmarAccionPendiente($this->docenteA, $accion->id);
        $borrador = IaBorradorTaller::findOrFail($conf['resultado']['borrador_taller_id']);

        $this->assertSame(ActividadesService::DESCRIPCION_DEFECTO_PDF, $borrador->descripcion);
        $this->assertSame($tallerCompletoEnDescripcion, $borrador->contenido_documento);

        $textoPdfPrivado = $this->extraerTextoPdf((string) Storage::disk('local')->get((string) $borrador->archivo_pdf));
        $this->assertStringContainsString('READ COMMITTED y SERIALIZABLE', $textoPdfPrivado);
        $this->assertStringContainsString('deadlock entre dos sesiones concurrentes', $textoPdfPrivado);

        $publicacion = $servicio->publicarBorradorEnActividades($this->docenteA, $borrador);
        $actividad = $publicacion['actividad'];

        $this->assertSame(ActividadesService::DESCRIPCION_DEFECTO_PDF, $actividad->descripcion);
        $this->assertStringNotContainsString('deadlock', (string) $actividad->descripcion);
        Storage::disk('public')->assertExists((string) $actividad->archivo);

        $textoPdfPublico = $this->extraerTextoPdf((string) Storage::disk('public')->get((string) $actividad->archivo));
        $this->assertStringContainsString('READ COMMITTED y SERIALIZABLE', $textoPdfPublico);
        $this->assertStringContainsString('deadlock entre dos sesiones concurrentes', $textoPdfPublico);
    }

    private function extraerTextoPdf(string $bytes): string
    {
        $parser = new Parser;
        $pdf = $parser->parseContent($bytes);

        return trim($pdf->getText());
    }
}
