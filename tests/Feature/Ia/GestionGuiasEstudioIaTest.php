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
use App\Models\IaAccionPendiente;
use App\Models\IaConversacion;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\GuiaEstudioService;
use App\Services\Ia\AsistenteOrquestadorService;
use App\Services\Ia\Contratos\ProveedorIaInterface;
use App\Services\Ia\DTOs\LlamadaHerramientaIa;
use App\Services\Ia\DTOs\RespuestaIa;
use App\Services\Ia\DTOs\SolicitudIa;
use App\Services\Ia\DTOs\UsoIa;
use App\Services\Ia\Herramientas\EjecutorHerramientasIa;
use App\Services\Ia\Herramientas\RegistroHerramientasIa;
use App\Services\Ia\ObservabilidadLimitesIaService;
use App\Services\Ia\TemarioGuiaEstudioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

class GestionGuiasEstudioIaTest extends TestCase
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

    private Estudiante $estudianteA;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocenteA = User::factory()->create([
            'name' => 'Profesora Laura Méndez',
            'email' => 'laura.guias@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->usuarioDocenteA->id]);

        $this->usuarioDocenteB = User::factory()->create([
            'name' => 'Profesor Andrés Ruiz',
            'email' => 'andres.guias@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->usuarioDocenteB->id]);

        $materia = Materia::create(['nombre' => 'Algoritmos y Estructuras']);

        $this->grupoA = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 3,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
            'jornada' => 'Diurna',
            'dia_clase' => 'Martes',
            'hora_inicio' => '08:00',
            'hora_fin' => '10:00',
        ]);

        $this->grupoB = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteB->id,
            'semestre' => 3,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
            'jornada' => 'Nocturna',
            'dia_clase' => 'Jueves',
            'hora_inicio' => '18:00',
            'hora_fin' => '20:00',
        ]);

        $usuarioEst = User::factory()->create([
            'name' => 'Estudiante Sofía Pardo',
            'email' => 'sofia.est@ejemplo.test',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudianteA = Estudiante::create(['user_id' => $usuarioEst->id]);
        $this->grupoA->estudiantes()->attach($this->estudianteA->id);

        Config::set('ia.habilitado', true);
    }

    public function test_crear_borrador_guia_con_ia_en_dos_pasos_genera_pdf_valido_con_visual_y_respeto_de_visibilidad(): void
    {
        $conversacion = $this->crearConversacion($this->docenteA, $this->grupoA->id);
        $ejecutor = app(EjecutorHerramientasIa::class);

        $llamada = new LlamadaHerramientaIa(
            id: 'call_guia_crear_1',
            nombre: 'crear_borrador_guia_estudio',
            argumentos: [
                'titulo' => 'Guía de Árboles Binarios',
                'tema' => 'Unidad 2 · Árboles',
                'descripcion' => 'Material de apoyo sobre recorridos y balanceo en árboles binarios.',
                'contenido_documento' => "# Introducción a Árboles Binarios\n\nUn árbol binario es una estructura jerárquica donde cada nodo tiene como máximo dos hijos.\n\n## Recorridos principales\n1. Preorden (raíz, izquierda, derecha)\n2. Inorden (izquierda, raíz, derecha)\n3. Postorden (izquierda, derecha, raíz)",
                'visuales' => [
                    [
                        'tipo' => 'diagrama_flujo',
                        'titulo' => 'Flujo de búsqueda en ABB',
                        'descripcion' => 'Comparación recursiva por nodo',
                        'pasos' => [
                            ['titulo' => 'Comparar clave', 'tipo' => 'inicio'],
                            ['titulo' => 'Ir a subárbol izquierdo o derecho', 'tipo' => 'decision'],
                            ['titulo' => 'Retornar nodo encontrado', 'tipo' => 'fin'],
                        ],
                    ],
                ],
                'enlaces' => ['https://ejemplo.edu/arboles-binarios'],
            ],
        );

        $resultadoPropuesta = $ejecutor->ejecutarLlamada($this->docenteA, $llamada, $conversacion);

        $this->assertTrue($resultadoPropuesta->exitoso);
        $payload = json_decode($resultadoPropuesta->contenido, true);
        $this->assertSame(IaAccionPendiente::ESTADO_PENDIENTE_CONFIRMACION, $payload['estado']);
        $this->assertSame(0, GuiaEstudio::count());
        $this->assertSame(1, $payload['resumen']['visuales_count']);
        $this->assertSame(1, $payload['resumen']['enlaces_count']);
        $this->assertSame(GuiaEstudio::ESTADO_BORRADOR, $payload['resumen']['estado_destino']);

        $this->actingAs($this->usuarioDocenteA);
        $confirmacion = $ejecutor->confirmarAccionPendiente($this->docenteA, (int) $payload['accion_pendiente_id']);

        $this->assertFalse($confirmacion['ya_ejecutada']);
        $this->assertSame(1, GuiaEstudio::count());

        $guia = GuiaEstudio::query()->firstOrFail();
        $this->assertSame(GuiaEstudio::ESTADO_BORRADOR, $guia->estado);
        $this->assertTrue($guia->esGeneradaPorIa());
        $this->assertTrue($guia->tieneContenidoDocumento());
        $this->assertFalse((bool) $guia->publicacion_programada);
        $this->assertNull($guia->publicada_at);
        $this->assertSame(GuiaEstudio::TIPO_MIXTO, $guia->tipo_recurso);
        $this->assertSame('pdf', $guia->archivo_extension);
        $this->assertNotNull($guia->archivo);
        $this->assertTrue(Storage::disk('public')->exists($guia->archivo));

        // Validar PDF con Smalot\PdfParser\Parser incluyendo título del visual SVG
        $bytesPdf = Storage::disk('public')->get($guia->archivo);
        $this->assertStringStartsWith('%PDF-', $bytesPdf);

        $textoPdf = (new Parser)->parseContent($bytesPdf)->getText();
        $this->assertStringContainsString('Guía de Árboles Binarios', $textoPdf);
        $this->assertStringContainsString('Preorden', $textoPdf);
        $this->assertStringContainsString('Flujo de búsqueda en ABB', $textoPdf);
        $this->assertStringContainsString('https://ejemplo.edu/arboles-binarios', $textoPdf);

        // No visible para estudiante mientras esté en borrador
        $this->assertSame(0, GuiaEstudio::query()->visiblesParaEstudiante($this->estudianteA)->count());

        // Propietario accede 200, otro docente recibe 403
        $this->actingAs($this->usuarioDocenteA)
            ->get(route('docente.guias-estudio.ver', $guia))
            ->assertOk();

        $this->actingAs($this->usuarioDocenteB)
            ->get(route('docente.guias-estudio.ver', $guia))
            ->assertForbidden();
    }

    public function test_editar_borrador_guia_con_ia_reemplazar_y_agregar_regenera_pdf_limpia_anterior_e_invalida_extracto(): void
    {
        $service = app(GuiaEstudioService::class);
        $guia = $service->crearBorradorDesdeIa($this->docenteA, $this->grupoA, [
            'titulo' => 'Guía de Grafos',
            'tema' => 'Unidad 3',
            'descripcion' => 'Conceptos base de grafos.',
            'contenido_documento' => "# Guía de Grafos\n\n## Conceptos Básicos\n\nUn grafo está compuesto por vértices y aristas.\n\n## Ejercicios\n1. Construye una matriz de adyacencia.",
        ]);

        $rutaInicial = (string) $guia->archivo;
        $this->assertTrue(Storage::disk('public')->exists($rutaInicial));

        // Simular caché en guia_estudio_extractos
        GuiaEstudioExtracto::create([
            'guia_estudio_id' => $guia->id,
            'archivo_ruta' => $rutaInicial,
            'archivo_sha256' => hash('sha256', 'v1'),
            'archivo_tamano' => (int) ($guia->archivo_tamano ?? 100),
            'estado' => GuiaEstudioExtracto::ESTADO_EXTRAIDO,
            'paginas_total' => 1,
            'caracteres_extraidos' => 24,
            'texto_extraido' => 'Texto cacheado versión 1',
            'extraido_at' => now(),
        ]);
        $this->assertSame(1, GuiaEstudioExtracto::where('guia_estudio_id', $guia->id)->count());

        $conversacion = $this->crearConversacion($this->docenteA, $this->grupoA->id);
        $ejecutor = app(EjecutorHerramientasIa::class);

        // 1. Modo agregar después de sección "Conceptos Básicos"
        $resAgregar = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_guia_add_1',
            nombre: 'editar_borrador_guia_estudio',
            argumentos: [
                'guia_estudio_id' => $guia->id,
                'modo_edicion' => 'agregar',
                'despues_de_seccion' => 'Conceptos Básicos',
                'contenido_documento' => 'Los grafos pueden ser dirigidos o no dirigidos según el sentido de sus aristas.',
            ],
        ), $conversacion);

        $this->assertTrue($resAgregar->exitoso);
        $payloadAgregar = json_decode($resAgregar->contenido, true);

        $this->actingAs($this->usuarioDocenteA);
        $ejecutor->confirmarAccionPendiente($this->docenteA, (int) $payloadAgregar['accion_pendiente_id']);

        $guia->refresh();
        $rutaSegunda = (string) $guia->archivo;
        $this->assertNotSame($rutaInicial, $rutaSegunda);
        $this->assertFalse(Storage::disk('public')->exists($rutaInicial));
        $this->assertTrue(Storage::disk('public')->exists($rutaSegunda));
        $this->assertSame(0, GuiaEstudioExtracto::where('guia_estudio_id', $guia->id)->count());

        $posAgregado = mb_strpos((string) $guia->contenido_documento, 'dirigidos o no dirigidos');
        $posEjercicios = mb_strpos((string) $guia->contenido_documento, '## Ejercicios');
        $this->assertNotFalse($posAgregado);
        $this->assertNotFalse($posEjercicios);
        $this->assertLessThan($posEjercicios, $posAgregado);

        // 2. Modo reemplazar
        $resReemplazar = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_guia_rep_1',
            nombre: 'editar_borrador_guia_estudio',
            argumentos: [
                'guia_estudio_id' => $guia->id,
                'modo_edicion' => 'reemplazar',
                'titulo' => 'Guía de Grafos Ponderados',
                'contenido_documento' => "# Grafos Ponderados\n\nCada arista tiene un peso numérico asociado.\n\n## Algoritmo de Dijkstra\nCalcula caminos mínimos desde un origen.",
            ],
        ), $conversacion);

        $this->assertTrue($resReemplazar->exitoso);
        $payloadRep = json_decode($resReemplazar->contenido, true);
        $ejecutor->confirmarAccionPendiente($this->docenteA, (int) $payloadRep['accion_pendiente_id']);

        $guia->refresh();
        $this->assertSame('Guía de Grafos Ponderados', $guia->titulo);
        $this->assertFalse(Storage::disk('public')->exists($rutaSegunda));
        $this->assertTrue(Storage::disk('public')->exists((string) $guia->archivo));

        $textoPdf = (new Parser)->parseContent(Storage::disk('public')->get((string) $guia->archivo))->getText();
        $this->assertStringContainsString('Algoritmo de Dijkstra', $textoPdf);
        $this->assertStringNotContainsString('matriz de adyacencia', $textoPdf);

        // 3. Bloqueo a otro docente
        $convB = $this->crearConversacion($this->docenteB, $this->grupoB->id);
        $resAjeno = $ejecutor->ejecutarLlamada($this->docenteB, new LlamadaHerramientaIa(
            id: 'call_guia_ajeno',
            nombre: 'editar_borrador_guia_estudio',
            argumentos: [
                'guia_estudio_id' => $guia->id,
                'titulo' => 'Intento no autorizado',
            ],
        ), $convB);
        $this->assertFalse($resAjeno->exitoso);
        $this->assertSame('acceso_denegado', $resAjeno->errorCodigo);

        // 4. Edición permitida cuando ya está publicada: se actualiza en la MISMA guía sin crear una nueva
        $service->publicarBorrador($guia, $this->docenteA);
        $guia->refresh();
        $rutaAntesPub = (string) $guia->archivo;

        $resPublicada = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_guia_pub',
            nombre: 'editar_borrador_guia_estudio',
            argumentos: [
                'guia_estudio_id' => $guia->id,
                'modo_edicion' => 'agregar',
                'contenido_documento' => "## Aplicaciones Reales\nRutas óptimas en redes y mapas.",
            ],
        ), $conversacion);
        $this->assertTrue($resPublicada->exitoso);
        $payloadPub = json_decode($resPublicada->contenido, true);
        $this->assertSame(GuiaEstudio::ESTADO_PUBLICADA, $payloadPub['resumen']['estado_destino']);

        $ejecutor->confirmarAccionPendiente($this->docenteA, (int) $payloadPub['accion_pendiente_id']);

        $guia->refresh();
        $this->assertSame(1, GuiaEstudio::count());
        $this->assertSame(GuiaEstudio::ESTADO_PUBLICADA, $guia->estado);
        $this->assertNotSame($rutaAntesPub, (string) $guia->archivo);
        $this->assertFalse(Storage::disk('public')->exists($rutaAntesPub));
        $this->assertStringContainsString('Rutas óptimas en redes y mapas.', (string) $guia->contenido_documento);

        // 5. Bloqueo únicamente cuando está archivada
        $service->archivar($guia, $this->docenteA);
        $resArchivada = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_guia_arch',
            nombre: 'editar_borrador_guia_estudio',
            argumentos: [
                'guia_estudio_id' => $guia->id,
                'titulo' => 'Intento sobre archivada',
            ],
        ), $conversacion);
        $this->assertFalse($resArchivada->exitoso);
        $this->assertSame('parametros_invalidos', $resArchivada->errorCodigo);
    }

    public function test_eliminar_contenido_guia_con_ia_retira_secciones_y_fragmentos_y_valida_casos_borde(): void
    {
        $service = app(GuiaEstudioService::class);
        $guia = $service->crearBorradorDesdeIa($this->docenteA, $this->grupoA, [
            'titulo' => 'Guía de Recursividad',
            'tema' => 'Unidad 1',
            'contenido_documento' => "# Fundamentos de Recursividad\n\nUna función recursiva se invoca a sí misma con un caso base claro.\n\nNota obsoleta para eliminar.\n\n## Sección Temporal\nEste contenido debe desaparecer por completo.\n\n### Subsección Temporal\nTambién debe desaparecer con su sección padre.\n\n## Ejercicios Propuestos\n1. Implementar factorial recursivo.",
        ]);

        $rutaAnterior = (string) $guia->archivo;
        $conversacion = $this->crearConversacion($this->docenteA, $this->grupoA->id);
        $ejecutor = app(EjecutorHerramientasIa::class);

        // 1. Rechaza si no hay coincidencia
        $resSinMatch = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_del_nomatch',
            nombre: 'eliminar_contenido_guia_estudio',
            argumentos: [
                'guia_estudio_id' => $guia->id,
                'secciones_a_eliminar' => ['Sección Inexistente'],
            ],
        ), $conversacion);
        $this->assertFalse($resSinMatch->exitoso);
        $this->assertSame('parametros_invalidos', $resSinMatch->errorCodigo);

        // 2. Rechaza si dejaría el documento vacío
        $resVacio = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_del_empty',
            nombre: 'eliminar_contenido_guia_estudio',
            argumentos: [
                'guia_estudio_id' => $guia->id,
                'secciones_a_eliminar' => ['Fundamentos de Recursividad'],
            ],
        ), $conversacion);
        $this->assertFalse($resVacio->exitoso);
        $this->assertSame('parametros_invalidos', $resVacio->errorCodigo);

        // 3. Eliminación válida de sección + fragmento
        $resOk = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_del_ok',
            nombre: 'eliminar_contenido_guia_estudio',
            argumentos: [
                'guia_estudio_id' => $guia->id,
                'secciones_a_eliminar' => ['Sección Temporal'],
                'fragmentos_a_eliminar' => ['Nota obsoleta para eliminar.'],
            ],
        ), $conversacion);

        $this->assertTrue($resOk->exitoso);
        $payload = json_decode($resOk->contenido, true);
        $this->assertCount(2, $payload['resumen']['elementos_eliminados']);
        $this->assertGreaterThan($payload['resumen']['caracteres_despues'], $payload['resumen']['caracteres_antes']);

        $this->actingAs($this->usuarioDocenteA);
        $ejecutor->confirmarAccionPendiente($this->docenteA, (int) $payload['accion_pendiente_id']);

        $guia->refresh();
        $this->assertFalse(Storage::disk('public')->exists($rutaAnterior));
        $this->assertTrue(Storage::disk('public')->exists((string) $guia->archivo));
        $this->assertStringNotContainsString('Sección Temporal', (string) $guia->contenido_documento);
        $this->assertStringNotContainsString('Subsección Temporal', (string) $guia->contenido_documento);
        $this->assertStringNotContainsString('Nota obsoleta para eliminar.', (string) $guia->contenido_documento);
        $this->assertStringContainsString('Ejercicios Propuestos', (string) $guia->contenido_documento);

        $textoPdf = (new Parser)->parseContent(Storage::disk('public')->get((string) $guia->archivo))->getText();
        $this->assertStringNotContainsString('Sección Temporal', $textoPdf);
        $this->assertStringNotContainsString('Nota obsoleta para eliminar', $textoPdf);
        $this->assertStringContainsString('Implementar factorial recursivo', $textoPdf);

        // 4. Bloqueo a docente ajeno
        $convB = $this->crearConversacion($this->docenteB, $this->grupoB->id);
        $resAjeno = $ejecutor->ejecutarLlamada($this->docenteB, new LlamadaHerramientaIa(
            id: 'call_del_ajeno',
            nombre: 'eliminar_contenido_guia_estudio',
            argumentos: [
                'guia_estudio_id' => $guia->id,
                'secciones_a_eliminar' => ['Ejercicios Propuestos'],
            ],
        ), $convB);
        $this->assertFalse($resAjeno->exitoso);
        $this->assertSame('acceso_denegado', $resAjeno->errorCodigo);

        // 5. Eliminar contenido también funciona sobre guía publicada en el MISMO registro
        $service->publicarBorrador($guia, $this->docenteA);
        $guia->refresh();
        $rutaPubAntes = (string) $guia->archivo;

        $resPub = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_del_pub',
            nombre: 'eliminar_contenido_guia_estudio',
            argumentos: [
                'guia_estudio_id' => $guia->id,
                'secciones_a_eliminar' => ['Ejercicios Propuestos'],
            ],
        ), $conversacion);
        $this->assertTrue($resPub->exitoso);
        $payloadDelPub = json_decode($resPub->contenido, true);
        $this->assertSame(GuiaEstudio::ESTADO_PUBLICADA, $payloadDelPub['resumen']['estado_destino']);

        $ejecutor->confirmarAccionPendiente($this->docenteA, (int) $payloadDelPub['accion_pendiente_id']);

        $guia->refresh();
        $this->assertSame(1, GuiaEstudio::count());
        $this->assertSame(GuiaEstudio::ESTADO_PUBLICADA, $guia->estado);
        $this->assertFalse(Storage::disk('public')->exists($rutaPubAntes));
        $this->assertStringNotContainsString('Ejercicios Propuestos', (string) $guia->contenido_documento);

        // 6. Bloqueo cuando está archivada
        $service->archivar($guia, $this->docenteA);
        $resArch = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_del_arch',
            nombre: 'eliminar_contenido_guia_estudio',
            argumentos: [
                'guia_estudio_id' => $guia->id,
                'fragmentos_a_eliminar' => ['Una función recursiva'],
            ],
        ), $conversacion);
        $this->assertFalse($resArch->exitoso);
        $this->assertSame('parametros_invalidos', $resArch->errorCodigo);
    }

    public function test_docente_edita_contenido_en_livewire_guias_estudio_regenera_pdf_y_publica_al_aprobar(): void
    {
        $service = app(GuiaEstudioService::class);
        $guia = $service->crearBorradorDesdeIa($this->docenteA, $this->grupoA, [
            'titulo' => 'Guía de Listas Enlazadas',
            'tema' => 'Unidad 1',
            'descripcion' => 'Borrador generado por IA.',
            'contenido_documento' => "# Listas Simples\n\nContenido inicial del borrador IA.",
        ]);

        $rutaOriginal = (string) $guia->archivo;

        $this->actingAs($this->usuarioDocenteA);

        Livewire::test(GuiasEstudio::class)
            ->assertSee('Generada con IA')
            ->call('abrirEditarGuia', $guia->id)
            ->assertSet('formTieneContenidoEditable', true)
            ->assertSet('formContenidoDocumento', "# Listas Simples\n\nContenido inicial del borrador IA.")
            ->set('formTitulo', 'Guía de Listas Enlazadas (Revisada)')
            ->set('formContenidoDocumento', "# Listas Simples y Dobles\n\nTexto revisado y aprobado por la docente.")
            ->call('guardarBorrador')
            ->assertHasNoErrors();

        $guia->refresh();
        $rutaEditada = (string) $guia->archivo;

        $this->assertSame(GuiaEstudio::ESTADO_BORRADOR, $guia->estado);
        $this->assertSame('Guía de Listas Enlazadas (Revisada)', $guia->titulo);
        $this->assertNotSame($rutaOriginal, $rutaEditada);
        $this->assertFalse(Storage::disk('public')->exists($rutaOriginal));
        $this->assertTrue(Storage::disk('public')->exists($rutaEditada));
        $this->assertSame(0, GuiaEstudio::query()->visiblesParaEstudiante($this->estudianteA)->count());

        $textoPdf = (new Parser)->parseContent(Storage::disk('public')->get($rutaEditada))->getText();
        $this->assertStringContainsString('Texto revisado y aprobado por la docente', $textoPdf);
        $this->assertStringNotContainsString('Contenido inicial del borrador IA', $textoPdf);

        // Docente aprueba y publica la guía desde Livewire
        Livewire::test(GuiasEstudio::class)
            ->call('publicarGuia', $guia->id)
            ->assertHasNoErrors();

        $guia->refresh();
        $this->assertSame(GuiaEstudio::ESTADO_PUBLICADA, $guia->estado);
        $this->assertNotNull($guia->publicada_at);
        $this->assertSame(1, GuiaEstudio::query()->visiblesParaEstudiante($this->estudianteA)->count());

        // Ya publicada, el docente SÍ puede editarla en el mismo registro y regenerar su PDF conservando el estado publicada
        $rutaPublicadaInicial = (string) $guia->archivo;

        Livewire::test(GuiasEstudio::class)
            ->call('abrirEditarGuia', $guia->id)
            ->assertHasNoErrors()
            ->assertSet('mostrarModalGuia', true)
            ->assertSet('guiaEditandoEstaPublicada', true)
            ->set('formContenidoDocumento', "# Listas Simples, Dobles y Circulares\n\nActualización directa sobre la guía publicada.")
            ->call('guardarYPublicar')
            ->assertHasNoErrors();

        $guia->refresh();
        $this->assertSame(1, GuiaEstudio::count());
        $this->assertSame(GuiaEstudio::ESTADO_PUBLICADA, $guia->estado);
        $this->assertNotSame($rutaPublicadaInicial, (string) $guia->archivo);
        $this->assertFalse(Storage::disk('public')->exists($rutaPublicadaInicial));
        $textoPdfPub = (new Parser)->parseContent(Storage::disk('public')->get((string) $guia->archivo))->getText();
        $this->assertStringContainsString('Actualización directa sobre la guía publicada', $textoPdfPub);

        // Si se archiva, ahí sí se bloquea la edición hasta restaurarla
        $service->archivar($guia, $this->docenteA);

        Livewire::test(GuiasEstudio::class)
            ->call('abrirEditarGuia', $guia->id)
            ->assertHasErrors('guia')
            ->assertSet('mostrarModalGuia', false);

        $this->expectException(ValidationException::class);
        $service->editarContenidoBorrador($guia->fresh(), $this->docenteA, [
            'modo_edicion' => GuiaEstudioService::MODO_EDICION_REEMPLAZAR,
            'contenido_documento' => '# Intento sobre archivada',
        ]);
    }

    public function test_tarjetas_confirmacion_y_edicion_previa_en_asistente_ia_con_cero_sql_al_montar_minimizado(): void
    {
        $this->actingAs($this->usuarioDocenteA);

        // 1. Verificar 0 SQL al montar minimizado
        DB::flushQueryLog();
        DB::enableQueryLog();

        $componenteMin = Livewire::test(AsistenteIa::class);
        $consultasAlMontar = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $consultasAlMontar);
        $componenteMin->assertSet('cargado', false);

        // 2. Preparar conversación y propuesta crear_borrador_guia_estudio
        $conversacion = $this->crearConversacion($this->docenteA, $this->grupoA->id);
        $ejecutor = app(EjecutorHerramientasIa::class);

        $resCrear = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_ui_crear',
            nombre: 'crear_borrador_guia_estudio',
            argumentos: [
                'titulo' => 'Guía de Pilas y Colas',
                'tema' => 'Estructuras Lineales',
                'descripcion' => 'Resumen de pilas LIFO y colas FIFO.',
                'contenido_documento' => "# Pilas\n\nEstructura LIFO.\n\n## Colas\nEstructura FIFO.",
            ],
        ), $conversacion);
        $accionCrearId = (int) json_decode($resCrear->contenido, true)['accion_pendiente_id'];

        $componente = Livewire::test(AsistenteIa::class)
            ->call('seleccionarConversacion', $conversacion->id)
            ->assertSee('Guía de Pilas y Colas')
            ->assertSee('Solo borrador · Guía PDF')
            ->assertSee('Editar antes de confirmar');

        // Verificar que no se exponen 'parametros' en accionesPendientes
        $pendientes = $componente->get('accionesPendientes');
        $this->assertCount(1, $pendientes);
        $this->assertArrayNotHasKey('parametros', $pendientes[0]);
        $this->assertArrayNotHasKey('parametros_validados', $pendientes[0]);

        // Editar antes de confirmar y confirmar creación
        $componente
            ->call('iniciarEdicionAccion', $accionCrearId)
            ->assertSet('accionEditandoId', $accionCrearId)
            ->set('edicionAccion.titulo', 'Guía de Pilas y Colas Editada')
            ->set('edicionAccion.tema', 'Unidad 2')
            ->set('edicionAccion.contenido_documento', "# Pilas\n\nEstructura LIFO revisada.\n\n## Sección Descartable\nTexto a eliminar luego.")
            ->call('confirmarAccionPendiente', $accionCrearId)
            ->assertSet('errorAsistente', null)
            ->assertSee('Ver PDF de la guía')
            ->assertSee('Ver temario')
            ->assertSee('Ir a Guías de Estudio');

        $guiaCreada = GuiaEstudio::query()->firstOrFail();
        $this->assertSame('Guía de Pilas y Colas Editada', $guiaCreada->titulo);
        $this->assertSame('Unidad 2', $guiaCreada->tema);
        $this->assertSame(GuiaEstudio::ESTADO_BORRADOR, $guiaCreada->estado);

        // El temario generado automáticamente refleja el contenido editado por la docente antes de confirmar
        $temarioEditado = GuiaEstudioTemario::query()->where('guia_estudio_id', $guiaCreada->id)->first();
        $this->assertNotNull($temarioEditado);
        $titulosUnidadesEditadas = array_column($temarioEditado->unidades ?? [], 'titulo');
        $this->assertContains('Pilas', $titulosUnidadesEditadas);
        $this->assertContains('Sección Descartable', $titulosUnidadesEditadas);
        $this->assertNotContains('Colas', $titulosUnidadesEditadas);

        // 3. Probar tarjeta de editar_borrador_guia_estudio con edición previa
        $resEditar = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_ui_editar',
            nombre: 'editar_borrador_guia_estudio',
            argumentos: [
                'guia_estudio_id' => $guiaCreada->id,
                'modo_edicion' => 'agregar',
                'contenido_documento' => "## Ejemplos\nUso en navegadores web.",
            ],
        ), $conversacion);
        $accionEditarId = (int) json_decode($resEditar->contenido, true)['accion_pendiente_id'];

        $componente
            ->call('seleccionarConversacion', $conversacion->id)
            ->assertSee('Edición de borrador · Guía PDF')
            ->assertSee('Confirmar cambios')
            ->call('iniciarEdicionAccion', $accionEditarId)
            ->set('edicionAccion.contenido_documento', "## Ejemplos Prácticos\nUso en historial del navegador.")
            ->call('confirmarAccionPendiente', $accionEditarId)
            ->assertSet('errorAsistente', null)
            ->assertSee('Ver PDF actualizado');

        $guiaCreada->refresh();
        $this->assertStringContainsString('Ejemplos Prácticos', (string) $guiaCreada->contenido_documento);

        // 4. Probar tarjeta de eliminar_contenido_guia_estudio (sin botón editar antes de confirmar)
        $resEliminar = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_ui_eliminar',
            nombre: 'eliminar_contenido_guia_estudio',
            argumentos: [
                'guia_estudio_id' => $guiaCreada->id,
                'secciones_a_eliminar' => ['Sección Descartable'],
            ],
        ), $conversacion);
        $accionEliminarId = (int) json_decode($resEliminar->contenido, true)['accion_pendiente_id'];

        $componente
            ->call('seleccionarConversacion', $conversacion->id)
            ->assertSee('Eliminar contenido · Borrador')
            ->assertSee('Sección: Sección Descartable')
            ->assertSee('Confirmar eliminación')
            ->assertDontSee('Editar antes de confirmar')
            ->call('confirmarAccionPendiente', $accionEliminarId)
            ->assertSet('errorAsistente', null)
            ->assertSee('Ver PDF actualizado');

        $guiaCreada->refresh();
        $this->assertStringNotContainsString('Sección Descartable', (string) $guiaCreada->contenido_documento);
        $this->assertSame(GuiaEstudio::ESTADO_BORRADOR, $guiaCreada->estado);
    }

    public function test_migracion_aditiva_guias_estudio_ia_es_reversible_limpiamente(): void
    {
        $ruta = 'database/migrations/2026_12_15_000001_add_contenido_documento_to_guias_estudio_table.php';

        $this->assertTrue(Schema::hasColumn('guias_estudio', 'contenido_documento'));
        $this->assertTrue(Schema::hasColumn('guias_estudio', 'generada_por_ia'));

        Artisan::call('migrate:rollback', ['--path' => $ruta]);

        $this->assertFalse(Schema::hasColumn('guias_estudio', 'contenido_documento'));
        $this->assertFalse(Schema::hasColumn('guias_estudio', 'generada_por_ia'));

        Artisan::call('migrate', ['--path' => $ruta]);

        $this->assertTrue(Schema::hasColumn('guias_estudio', 'contenido_documento'));
        $this->assertTrue(Schema::hasColumn('guias_estudio', 'generada_por_ia'));
    }

    public function test_reemplazar_archivo_en_borrador_ia_limpia_contenido_documento_y_vaciar_textarea_muestra_error_de_validacion(): void
    {
        $service = app(GuiaEstudioService::class);
        $guia = $service->crearBorradorDesdeIa($this->docenteA, $this->grupoA, [
            'titulo' => 'Guía de Ordenamiento',
            'tema' => 'Unidad 4',
            'descripcion' => 'Borrador inicial IA.',
            'contenido_documento' => "# Ordenamiento\n\nContenido editable original.",
        ]);

        $this->actingAs($this->usuarioDocenteA);

        // Vaciar el textarea en un borrador IA sin subir ni eliminar archivo debe reportar error de validación
        Livewire::test(GuiasEstudio::class)
            ->call('abrirEditarGuia', $guia->id)
            ->set('formContenidoDocumento', '   ')
            ->call('guardarBorrador')
            ->assertHasErrors('formContenidoDocumento');

        $guia->refresh();
        $this->assertStringContainsString('Contenido editable original.', (string) $guia->contenido_documento);

        // Si el docente sube un archivo manual para reemplazar el PDF generado por IA,
        // contenido_documento debe limpiarse para evitar sobreescrituras obsoletas en ediciones posteriores
        $archivoManual = UploadedFile::fake()->create('guia-manual.pdf', 32, 'application/pdf');
        $actualizada = $service->guardarGuia($this->docenteA, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => $guia->titulo,
            'tema' => $guia->tema,
            'descripcion' => $guia->descripcion,
            'enlaces' => [],
            'estado_destino' => GuiaEstudio::ESTADO_BORRADOR,
            'contenido_documento' => $guia->contenido_documento,
        ], $archivoManual, $guia);

        $this->assertNull($actualizada->contenido_documento);
        $this->assertNotNull($actualizada->archivo);
        $this->assertTrue(Storage::disk('public')->exists((string) $actualizada->archivo));
    }

    public function test_editar_borrador_manual_desde_extracto_con_ia_elimina_marcadores_de_pagina_internos(): void
    {
        Storage::disk('public')->put('guias_estudio/manual-base.pdf', '%PDF-1.4 base');

        $guia = GuiaEstudio::create([
            'grupo_id' => $this->grupoA->id,
            'docente_id' => $this->docenteA->id,
            'titulo' => 'Guía Manual Base',
            'tema' => 'Unidad 5',
            'descripcion' => 'Subida manualmente como borrador.',
            'tipo_recurso' => GuiaEstudio::TIPO_ARCHIVO,
            'archivo' => 'guias_estudio/manual-base.pdf',
            'archivo_nombre_original' => 'manual-base.pdf',
            'archivo_extension' => 'pdf',
            'archivo_mime' => 'application/pdf',
            'archivo_tamano' => 14,
            'estado' => GuiaEstudio::ESTADO_BORRADOR,
            'contenido_documento' => null,
            'generada_por_ia' => false,
        ]);

        GuiaEstudioExtracto::create([
            'guia_estudio_id' => $guia->id,
            'archivo_ruta' => 'guias_estudio/manual-base.pdf',
            'archivo_sha256' => hash('sha256', '%PDF-1.4 base'),
            'archivo_tamano' => 14,
            'estado' => GuiaEstudioExtracto::ESTADO_EXTRAIDO,
            'paginas_total' => 2,
            'caracteres_extraidos' => 120,
            'texto_extraido' => "[[PAGINA:1|IMAGENES:2]]\nIntroducción a bases de datos relacionales.\n\n[[PAGINA:2]]\nNormalización hasta tercera forma normal.",
            'extraido_at' => now(),
        ]);

        $conversacion = $this->crearConversacion($this->docenteA, $this->grupoA->id);
        $ejecutor = app(EjecutorHerramientasIa::class);

        $res = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_guia_extracto_limpio',
            nombre: 'editar_borrador_guia_estudio',
            argumentos: [
                'guia_estudio_id' => $guia->id,
                'modo_edicion' => 'agregar',
                'contenido_documento' => "## Práctica Guiada\nDiseñar un modelo entidad-relación.",
            ],
        ), $conversacion);

        $this->assertTrue($res->exitoso);
        $payload = json_decode($res->contenido, true);

        $this->actingAs($this->usuarioDocenteA);
        $ejecutor->confirmarAccionPendiente($this->docenteA, (int) $payload['accion_pendiente_id']);

        $guia->refresh();
        $contenido = (string) $guia->contenido_documento;
        $this->assertStringContainsString('Introducción a bases de datos relacionales.', $contenido);
        $this->assertStringContainsString('Normalización hasta tercera forma normal.', $contenido);
        $this->assertStringContainsString('Diseñar un modelo entidad-relación.', $contenido);
        $this->assertStringNotContainsString('[[PAGINA:', $contenido);

        $textoPdf = (new Parser)->parseContent(Storage::disk('public')->get((string) $guia->archivo))->getText();
        $this->assertStringContainsString('Introducción a bases de datos relacionales', $textoPdf);
        $this->assertStringContainsString('Práctica Guiada', $textoPdf);
        $this->assertStringNotContainsString('[[PAGINA:', $textoPdf);
    }

    public function test_crear_borrador_guia_con_temario_explicito_guarda_pdf_y_temario_oculto_a_estudiantes(): void
    {
        $conversacion = $this->crearConversacion($this->docenteA, $this->grupoA->id);
        $ejecutor = app(EjecutorHerramientasIa::class);

        $llamada = new LlamadaHerramientaIa(
            id: 'call_guia_temario_explicito',
            nombre: 'crear_borrador_guia_estudio',
            argumentos: [
                'titulo' => 'Guía Completa de Bases de Datos',
                'tema' => 'Diseño Relacional y SQL',
                'descripcion' => 'Guía integral para modelado relacional y consultas.',
                'contenido_documento' => "# Bases de Datos\n\n## Modelado Entidad-Relación\nDefinición de entidades y relaciones.\n\n## Consultas SQL\nSentencias SELECT y JOIN.",
                'temario' => [
                    'resumen' => 'Ruta estructurada en dos unidades prácticas de bases de datos.',
                    'enfoque' => 'Aprendizaje basado en problemas',
                    'unidades' => [
                        [
                            'titulo' => 'Unidad 1: Modelo Entidad-Relación',
                            'duracion_horas' => 4,
                            'temas' => ['Entidades fuertes y débiles', 'Cardinalidad y claves primarias'],
                        ],
                        [
                            'titulo' => 'Unidad 2: Consultas SQL',
                            'duracion_horas' => 6,
                            'temas' => ['Filtros WHERE y ORDER BY', 'Combinaciones INNER y LEFT JOIN', 'Funciones de agregación'],
                        ],
                    ],
                ],
            ],
        );

        $resultadoPropuesta = $ejecutor->ejecutarLlamada($this->docenteA, $llamada, $conversacion);

        $this->assertTrue($resultadoPropuesta->exitoso);
        $payload = json_decode($resultadoPropuesta->contenido, true);
        $this->assertSame(IaAccionPendiente::ESTADO_PENDIENTE_CONFIRMACION, $payload['estado']);
        $this->assertTrue($payload['resumen']['genera_temario']);
        $this->assertSame(2, $payload['resumen']['temario_unidades_count']);
        $this->assertSame(5, $payload['resumen']['temario_temas_count']);
        $this->assertSame(10, $payload['resumen']['temario_horas_estimadas']);
        $this->assertSame(0, GuiaEstudio::count());
        $this->assertSame(0, GuiaEstudioTemario::count());

        $this->actingAs($this->usuarioDocenteA);
        $confirmacion = $ejecutor->confirmarAccionPendiente($this->docenteA, (int) $payload['accion_pendiente_id']);

        $guia = GuiaEstudio::query()->firstOrFail();
        $temario = GuiaEstudioTemario::query()->where('guia_estudio_id', $guia->id)->first();

        $this->assertNotNull($temario);
        $this->assertSame(GuiaEstudio::ESTADO_BORRADOR, $guia->estado);
        $this->assertTrue($guia->tieneArchivo());
        $this->assertTrue(Storage::disk('public')->exists((string) $guia->archivo));

        $this->assertTrue($confirmacion['resultado']['temario_creado']);
        $this->assertSame((int) $temario->id, $confirmacion['resultado']['temario_id']);
        $this->assertSame(2, $confirmacion['resultado']['temario_unidades_count']);
        $this->assertSame(5, $confirmacion['resultado']['temario_temas_count']);
        $this->assertSame(10, $confirmacion['resultado']['temario_horas_estimadas']);
        $this->assertSame(route('docente.guias-estudio.temario', $guia), $confirmacion['resultado']['url_temario']);

        $this->assertSame('Ruta estructurada en dos unidades prácticas de bases de datos.', $temario->resumen);
        $this->assertSame('Aprendizaje basado en problemas', $temario->enfoque);
        $this->assertSame(2, $temario->unidades_count);
        $this->assertSame(5, $temario->temas_count);
        $this->assertSame(10, $temario->horas_estimadas);
        $this->assertSame('Unidad 1: Modelo Entidad-Relación', $temario->unidades[0]['titulo']);
        $this->assertSame(4, $temario->unidades[0]['duracion_horas']);
        $this->assertSame(['Entidades fuertes y débiles', 'Cardinalidad y claves primarias'], $temario->unidades[0]['temas']);

        // La guía permanece oculta para estudiantes mientras siga en borrador
        $this->assertSame(0, GuiaEstudio::query()->visiblesParaEstudiante($this->estudianteA)->count());
    }

    public function test_crear_borrador_guia_sin_temario_deriva_temario_desde_markdown_sin_filtrar_bloques_visual_ia(): void
    {
        $conversacion = $this->crearConversacion($this->docenteA, $this->grupoA->id);
        $ejecutor = app(EjecutorHerramientasIa::class);

        $contenido = <<<'MD'
# Guía de Estadística Descriptiva

## Medidas de Tendencia Central
### Media aritmética
- Mediana y sus propiedades
- Moda en datos agrupados

```visual-ia
{"tipo":"grafico_barras","titulo":"Distribución Secreta Visual","categorias":["A","B"],"valores":[10,20]}
```

## Medidas de Dispersión
1. Rango intercuartílico
2. Varianza muestral
3. Desviación estándar
MD;

        $llamada = new LlamadaHerramientaIa(
            id: 'call_guia_temario_auto',
            nombre: 'crear_borrador_guia_estudio',
            argumentos: [
                'titulo' => 'Guía de Estadística Descriptiva',
                'tema' => 'Estadística Básica',
                'descripcion' => 'Conceptos fundamentales de tendencia central y dispersión.',
                'contenido_documento' => $contenido,
            ],
        );

        $resultadoPropuesta = $ejecutor->ejecutarLlamada($this->docenteA, $llamada, $conversacion);

        $this->assertTrue($resultadoPropuesta->exitoso);
        $payload = json_decode($resultadoPropuesta->contenido, true);
        $this->assertTrue($payload['resumen']['genera_temario']);
        $this->assertSame(2, $payload['resumen']['temario_unidades_count']);
        $this->assertSame(6, $payload['resumen']['temario_temas_count']);

        $this->actingAs($this->usuarioDocenteA);
        $confirmacion = $ejecutor->confirmarAccionPendiente($this->docenteA, (int) $payload['accion_pendiente_id']);

        $guia = GuiaEstudio::query()->firstOrFail();
        $temario = GuiaEstudioTemario::query()->where('guia_estudio_id', $guia->id)->first();

        $this->assertNotNull($temario);
        $this->assertTrue($confirmacion['resultado']['temario_creado']);
        $this->assertSame(route('docente.guias-estudio.temario', $guia), $confirmacion['resultado']['url_temario']);
        $this->assertSame(2, $temario->unidades_count);
        $this->assertSame(6, $temario->temas_count);
        $this->assertSame('Medidas de Tendencia Central', $temario->unidades[0]['titulo']);
        $this->assertSame(['Media aritmética', 'Mediana y sus propiedades', 'Moda en datos agrupados'], $temario->unidades[0]['temas']);
        $this->assertSame('Medidas de Dispersión', $temario->unidades[1]['titulo']);
        $this->assertSame(['Rango intercuartílico', 'Varianza muestral', 'Desviación estándar'], $temario->unidades[1]['temas']);

        // Ningún dato del bloque ```visual-ia``` se filtra al temario
        $temarioJson = json_encode($temario->unidades, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('grafico_barras', (string) $temarioJson);
        $this->assertStringNotContainsString('Distribución Secreta Visual', (string) $temarioJson);
    }

    public function test_editar_contenido_antes_de_confirmar_en_asistente_ia_sincroniza_temario_y_muestra_tres_enlaces(): void
    {
        $conversacion = $this->crearConversacion($this->docenteA, $this->grupoA->id);
        $ejecutor = app(EjecutorHerramientasIa::class);

        $res = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_guia_edit_sync_temario',
            nombre: 'crear_borrador_guia_estudio',
            argumentos: [
                'titulo' => 'Guía de Redes',
                'tema' => 'Capa de Transporte',
                'contenido_documento' => "# Redes\n\n## Protocolo TCP\n- Handshake de tres vías",
                'temario' => [
                    'unidades' => [
                        [
                            'titulo' => 'Unidad Original TCP',
                            'duracion_horas' => 2,
                            'temas' => ['Handshake original'],
                        ],
                    ],
                ],
            ],
        ), $conversacion);

        $accionId = (int) json_decode($res->contenido, true)['accion_pendiente_id'];
        $this->actingAs($this->usuarioDocenteA);

        $componente = Livewire::test(AsistenteIa::class)
            ->call('seleccionarConversacion', $conversacion->id)
            ->assertSee('Solo borrador · Guía PDF + Temario')
            ->assertSee('1 unidad · 1 tema')
            ->call('iniciarEdicionAccion', $accionId)
            ->set('edicionAccion.contenido_documento', "# Guía de Redes Actualizada\n\n## Capa de Aplicación\n- Protocolo HTTP y HTTPS\n- Resolución DNS\n\n## Seguridad en Redes\n- Certificados TLS")
            ->call('confirmarAccionPendiente', $accionId)
            ->assertSet('errorAsistente', null)
            ->assertSee('Ver PDF de la guía')
            ->assertSee('Ver temario')
            ->assertSee('Ir a Guías de Estudio');

        $guia = GuiaEstudio::query()->firstOrFail();
        $temario = GuiaEstudioTemario::query()->where('guia_estudio_id', $guia->id)->first();

        $this->assertNotNull($temario);
        $this->assertSame(2, $temario->unidades_count);
        $this->assertSame(3, $temario->temas_count);
        $this->assertSame('Capa de Aplicación', $temario->unidades[0]['titulo']);
        $this->assertSame(['Protocolo HTTP y HTTPS', 'Resolución DNS'], $temario->unidades[0]['temas']);
        $this->assertSame('Seguridad en Redes', $temario->unidades[1]['titulo']);
        $this->assertSame(['Certificados TLS'], $temario->unidades[1]['temas']);

        $this->assertSame(route('docente.guias-estudio.ver', $guia), $componente->get('urlAccionConfirmada'));
        $this->assertSame('Ver PDF de la guía', $componente->get('textoUrlAccionConfirmada'));
        $this->assertSame(route('docente.guias-estudio.temario', $guia), $componente->get('urlSecundariaAccionConfirmada'));
        $this->assertSame('Ver temario', $componente->get('textoUrlSecundariaAccionConfirmada'));
        $this->assertSame(route('docente.guias-estudio'), $componente->get('urlTerciariaAccionConfirmada'));
        $this->assertSame('Ir a Guías de Estudio', $componente->get('textoUrlTerciariaAccionConfirmada'));
    }

    public function test_orquestador_inyecta_guia_confirmada_en_prompt_para_que_la_ia_edite_el_mismo_documento(): void
    {
        $conversacion = $this->crearConversacion($this->docenteA, $this->grupoA->id);
        $ejecutor = app(EjecutorHerramientasIa::class);

        $resCrear = $ejecutor->ejecutarLlamada($this->docenteA, new LlamadaHerramientaIa(
            id: 'call_ctx_crear',
            nombre: 'crear_borrador_guia_estudio',
            argumentos: [
                'titulo' => 'Guía de SQL Básico',
                'tema' => 'Consultas',
                'contenido_documento' => "# SQL Básico\n\n## SELECT\n- Proyección de columnas",
            ],
        ), $conversacion);

        $accionId = (int) json_decode($resCrear->contenido, true)['accion_pendiente_id'];
        $this->actingAs($this->usuarioDocenteA);
        $ejecutor->confirmarAccionPendiente($this->docenteA, $accionId);

        $guia = GuiaEstudio::query()->firstOrFail();
        app(GuiaEstudioService::class)->publicarBorrador($guia, $this->docenteA);

        $promptCapturado = '';

        $proveedorFalso = new class($promptCapturado) implements ProveedorIaInterface
        {
            public function __construct(public string &$prompt) {}

            public function nombre(): string
            {
                return 'openai';
            }

            public function soportaHerramientas(): bool
            {
                return true;
            }

            public function enviar(SolicitudIa $solicitud): RespuestaIa
            {
                $this->prompt = (string) ($solicitud->mensajes[0]->contenido ?? '');

                return new RespuestaIa(
                    contenido: 'Entendido, editaré la guía existente.',
                    proveedor: 'openai',
                    modelo: 'gpt-6-luna',
                    uso: new UsoIa(20, 10, 30, 0.00001, 'estimado_local'),
                    latenciaMs: 12,
                );
            }
        };

        $orquestador = new AsistenteOrquestadorService(
            proveedor: $proveedorFalso,
            observabilidad: app(ObservabilidadLimitesIaService::class),
            registroHerramientas: app(RegistroHerramientasIa::class),
            ejecutorHerramientas: $ejecutor,
        );

        $orquestador->enviarMensaje(
            docente: $this->docenteA,
            mensajeUsuario: 'Edita la guía y agrega una sección de JOINs',
            conversacionId: $conversacion->id,
            grupoContextoId: $this->grupoA->id,
        );

        $this->assertStringContainsString("guia_estudio_id={$guia->id}", $promptCapturado);
        $this->assertStringContainsString('Guía de SQL Básico', $promptCapturado);
        $this->assertStringContainsString('estado actual: publicada', $promptCapturado);
        $this->assertStringContainsString('NO crees una guía nueva', $promptCapturado);
    }

    public function test_abrir_editar_guia_con_visual_ia_oculta_codigo_bruto_y_muestra_ficha_y_miniatura_svg(): void
    {
        Storage::fake('local');

        $contenidoConVisual = <<<'MD'
# Estructuras de Árboles

Explicación inicial del recorrido en profundidad.

```visual-ia
{"tipo":"diagrama_flujo","titulo":"Flujo de búsqueda en ABB","descripcion":"Pasos recursivos","pasos":[{"titulo":"Comparar clave","tipo":"inicio"},{"titulo":"Descender por subárbol","tipo":"decision"},{"titulo":"Devolver nodo","tipo":"fin"}]}
```

Conclusión sobre complejidad O(log n).
MD;

        $service = app(GuiaEstudioService::class);
        $guia = $service->crearBorradorDesdeIa($this->docenteA, $this->grupoA, [
            'titulo' => 'Guía Visual de Árboles',
            'tema' => 'Unidad 2',
            'descripcion' => 'Incluye diagrama generado por IA.',
            'contenido_documento' => $contenidoConVisual,
        ]);

        $this->actingAs($this->usuarioDocenteA);

        $componente = Livewire::test(GuiasEstudio::class)
            ->call('abrirEditarGuia', $guia->id)
            ->assertHasNoErrors()
            ->assertSet('formTieneContenidoEditable', true)
            ->assertSet('formSiguienteNumeroImagen', 2)
            ->assertSee('Insertar imagen')
            ->assertSee('img1')
            ->assertDontSee('```visual-ia')
            ->assertDontSee('"diagrama_flujo"');

        $contenidoEditor = (string) $componente->get('formContenidoDocumento');
        $this->assertStringContainsString('[[IMAGEN:img1]]', $contenidoEditor);
        $this->assertStringNotContainsString('visual-ia', $contenidoEditor);
        $this->assertStringNotContainsString('diagrama_flujo', $contenidoEditor);

        $imagenes = $componente->get('formImagenesGuia');
        $this->assertCount(1, $imagenes);
        $this->assertSame('img1', $imagenes[0]['clave']);
        $this->assertSame('visual_ia', $imagenes[0]['origen']);
        $this->assertSame('Flujo de búsqueda en ABB', $imagenes[0]['titulo']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', (string) $imagenes[0]['preview_data_uri']);
        $this->assertArrayNotHasKey('bloque_visual', $imagenes[0]);

        $mapaVisuales = $componente->get('formVisualesIaMapa');
        $this->assertArrayHasKey('img1', $mapaVisuales);
        $this->assertStringContainsString('```visual-ia', $mapaVisuales['img1']);
    }

    public function test_subir_imagen_jpeg_en_editor_asigna_clave_correlativa_y_genera_pdf_valido(): void
    {
        Storage::fake('local');

        $contenidoConVisual = <<<'MD'
# Guía de Redes

Introducción al modelo OSI.

```visual-ia
{"tipo":"grafico_barras","titulo":"Tráfico por Capa","datos":[{"etiqueta":"HTTP","valor":45},{"etiqueta":"DNS","valor":20}]}
```

Cierre inicial.
MD;

        $service = app(GuiaEstudioService::class);
        $guia = $service->crearBorradorDesdeIa($this->docenteA, $this->grupoA, [
            'titulo' => 'Guía de Redes con Imágenes',
            'tema' => 'Modelo OSI',
            'contenido_documento' => $contenidoConVisual,
        ]);

        $this->actingAs($this->usuarioDocenteA);

        $jpegSubido = UploadedFile::fake()->createWithContent('topologia-red.jpg', $this->bytesJpegMinimo());

        $componente = Livewire::test(GuiasEstudio::class)
            ->call('abrirEditarGuia', $guia->id)
            ->set('formImagenNueva', $jpegSubido)
            ->assertHasNoErrors();

        $imagenes = $componente->get('formImagenesGuia');
        $this->assertCount(2, $imagenes);
        $this->assertSame('img1', $imagenes[0]['clave']);
        $this->assertSame('visual_ia', $imagenes[0]['origen']);
        $this->assertSame('img2', $imagenes[1]['clave']);
        $this->assertSame('archivo', $imagenes[1]['origen']);
        $this->assertStringStartsWith('data:image/jpeg;base64,', (string) $imagenes[1]['preview_data_uri']);
        $this->assertStringStartsWith("guias_estudio_imagenes/tmp/docente-{$this->docenteA->id}-", (string) $imagenes[1]['ruta']);
        $rutaTmp = (string) $imagenes[1]['ruta'];
        Storage::disk('local')->assertExists($rutaTmp);

        // Insertar img2 por su nombre en el texto y guardar como publicada
        $componente
            ->set('formContenidoDocumento', "# Guía de Redes\n\nIntroducción al modelo OSI.\n\n[[IMAGEN:img1]]\n\nObserva la siguiente topología:\n\nimg2\n\nConclusión final de la guía.")
            ->call('guardarYPublicar')
            ->assertHasNoErrors();

        $guia->refresh();
        $this->assertSame(GuiaEstudio::ESTADO_PUBLICADA, $guia->estado);
        $this->assertStringContainsString('```visual-ia', (string) $guia->contenido_documento);
        $this->assertStringContainsString('[[IMAGEN:img2]]', (string) $guia->contenido_documento);

        // El archivo temporal fue consolidado a ruta definitiva de la guía y eliminado de tmp/
        Storage::disk('local')->assertMissing($rutaTmp);
        $adjuntas = $guia->imagenesAdjuntasLista();
        $this->assertCount(1, $adjuntas);
        $this->assertSame('img2', $adjuntas[0]['clave']);
        $this->assertStringStartsWith("guias_estudio_imagenes/guia-{$guia->id}-img2-", $adjuntas[0]['ruta']);
        Storage::disk('local')->assertExists($adjuntas[0]['ruta']);

        // PDF generado es válido, contiene el texto y embebe el objeto de imagen JPEG (/DCTDecode)
        $bytesPdf = (string) Storage::disk('public')->get((string) $guia->archivo);
        $this->assertStringStartsWith('%PDF-', $bytesPdf);
        $this->assertStringContainsString('/DCTDecode', $bytesPdf);

        $textoPdf = (new Parser)->parseContent($bytesPdf)->getText();
        $this->assertStringContainsString('Guía de Redes con Imágenes', $textoPdf);
        $this->assertStringContainsString('Tráfico por Capa', $textoPdf);
        $this->assertStringContainsString('Observa la siguiente topología', $textoPdf);
        $this->assertStringContainsString('Conclusión final de la guía', $textoPdf);
        $this->assertStringNotContainsString('[[IMAGEN:img2]]', $textoPdf);

        // También verificar nombre correlativo img1 en guía nueva sin visuales previos
        $jpegNueva = UploadedFile::fake()->createWithContent('esquema-nuevo.jpg', $this->bytesJpegMinimo());
        Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->call('alternarEditorContenido')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Guía Nueva con Foto Propia')
            ->set('formImagenNueva', $jpegNueva)
            ->assertHasNoErrors()
            ->assertSet('formImagenesGuia.0.clave', 'img1')
            ->set('formContenidoDocumento', "# Nueva Guía\n\nTexto antes (img1) texto después.")
            ->call('guardarBorrador')
            ->assertHasNoErrors();

        $guiaNueva = GuiaEstudio::query()->where('titulo', 'Guía Nueva con Foto Propia')->firstOrFail();
        $this->assertSame(GuiaEstudio::ESTADO_BORRADOR, $guiaNueva->estado);
        $this->assertCount(1, $guiaNueva->imagenesAdjuntasLista());
        $this->assertSame('img1', $guiaNueva->imagenesAdjuntasLista()[0]['clave']);
        $bytesPdfNueva = (string) Storage::disk('public')->get((string) $guiaNueva->archivo);
        $this->assertStringStartsWith('%PDF-', $bytesPdfNueva);
        $this->assertStringContainsString('/DCTDecode', $bytesPdfNueva);
    }

    public function test_mover_y_eliminar_imagenes_en_editor_actualiza_orden_pdf_y_limpia_disco(): void
    {
        Storage::fake('local');

        $contenidoInicial = <<<'MD'
# Unidad de Algoritmos

```visual-ia
{"tipo":"diagrama_flujo","titulo":"Diagrama Inicial Movible","pasos":[{"titulo":"Inicio","tipo":"inicio"},{"titulo":"Fin","tipo":"fin"}]}
```

Párrafo Primero.

Párrafo Segundo.
MD;

        $service = app(GuiaEstudioService::class);
        $guia = $service->crearBorradorDesdeIa($this->docenteA, $this->grupoA, [
            'titulo' => 'Guía Reordenable',
            'tema' => 'Algoritmos',
            'contenido_documento' => $contenidoInicial,
        ]);

        $this->actingAs($this->usuarioDocenteA);
        $jpeg = UploadedFile::fake()->createWithContent('grafo.jpg', $this->bytesJpegMinimo());

        // Paso 1: Subir img2, quitar img1 de arriba y reubicarla entre Párrafo Primero y Párrafo Segundo
        Livewire::test(GuiasEstudio::class)
            ->call('abrirEditarGuia', $guia->id)
            ->set('formImagenNueva', $jpeg)
            ->set('formContenidoDocumento', "# Unidad de Algoritmos\n\nPárrafo Primero.\n\n(× img1)\n\nPárrafo Segundo.\n\n[[IMAGEN:img2]]")
            ->call('guardarBorrador')
            ->assertHasNoErrors();

        $guia->refresh();
        $contenidoReordenado = (string) $guia->contenido_documento;
        $posP1 = mb_strpos($contenidoReordenado, 'Párrafo Primero.');
        $posVisual = mb_strpos($contenidoReordenado, '```visual-ia');
        $posP2 = mb_strpos($contenidoReordenado, 'Párrafo Segundo.');
        $this->assertNotFalse($posP1);
        $this->assertNotFalse($posVisual);
        $this->assertNotFalse($posP2);
        $this->assertLessThan($posVisual, $posP1);
        $this->assertLessThan($posP2, $posVisual);

        $rutaImg2Guardada = $guia->imagenesAdjuntasLista()[0]['ruta'];
        Storage::disk('local')->assertExists($rutaImg2Guardada);

        // Paso 2: Eliminar img2 desde la miniatura (eliminarImagenGuia) y guardar -> desaparece de galería, texto y disco
        $componenteEliminar = Livewire::test(GuiasEstudio::class)
            ->call('abrirEditarGuia', $guia->id)
            ->call('eliminarImagenGuia', 'img2')
            ->assertDispatched('guia-editor-quitar-imagen', clave: 'img2');

        $this->assertCount(1, $componenteEliminar->get('formImagenesGuia'));
        $this->assertSame('img1', $componenteEliminar->get('formImagenesGuia.0.clave'));
        $this->assertStringNotContainsString('[[IMAGEN:img2]]', (string) $componenteEliminar->get('formContenidoDocumento'));

        $componenteEliminar
            ->call('guardarBorrador')
            ->assertHasNoErrors();

        $guia->refresh();
        $this->assertSame([], $guia->imagenesAdjuntasLista());
        $this->assertStringNotContainsString('[[IMAGEN:img2]]', (string) $guia->contenido_documento);
        Storage::disk('local')->assertMissing($rutaImg2Guardada);

        // El temario derivado nunca incluye marcadores [[IMAGEN:imgN]]
        $temarioDerivado = app(TemarioGuiaEstudioService::class)
            ->construirTemarioDesdeContenidoMarkdown(
                "# Unidad de Algoritmos\n\n## Sección 1\n[[IMAGEN:img1]]\n- Complejidad temporal",
                'Guía Reordenable'
            );
        $this->assertStringNotContainsString('IMAGEN', (string) json_encode($temarioDerivado));
    }

    public function test_seguridad_rutas_imagenes_rechazo_no_imagen_y_migracion_imagenes_adjuntas_reversible(): void
    {
        Storage::fake('local');
        $this->actingAs($this->usuarioDocenteA);

        // 1. Rechaza archivo no-imagen (texto plano disfrazado de .jpg y .txt)
        $archivoFalso = UploadedFile::fake()->createWithContent('malicioso.jpg', 'esto no es una imagen real');
        Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->call('alternarEditorContenido')
            ->set('formImagenNueva', $archivoFalso)
            ->assertHasErrors('formImagenNueva')
            ->assertSet('formImagenesGuia', []);

        // 2. Rechaza rutas con path traversal o pertenecientes a otro docente en GuiaEstudioService::guardarGuia
        $service = app(GuiaEstudioService::class);
        $rutaDocenteB = "guias_estudio_imagenes/tmp/docente-{$this->docenteB->id}-secreto1234567890.jpg";
        Storage::disk('local')->put($rutaDocenteB, $this->bytesJpegMinimo());

        foreach ([
            'guias_estudio_imagenes/../secretos.jpg',
            $rutaDocenteB,
            'guias_estudio_imagenes/guia-999-img1-ajena.jpg',
        ] as $rutaInvalida) {
            $lanzo = false;

            try {
                $service->guardarGuia($this->docenteA, [
                    'grupo_id' => $this->grupoA->id,
                    'titulo' => 'Intento Ruta Inválida',
                    'tema' => 'Seguridad',
                    'contenido_documento' => "# Seguridad\n\n[[IMAGEN:img1]]",
                    'imagenes_adjuntas' => [[
                        'clave' => 'img1',
                        'ruta' => $rutaInvalida,
                        'nombre' => 'ajena.jpg',
                        'titulo' => '',
                        'mime' => 'image/jpeg',
                    ]],
                ]);
            } catch (ValidationException $e) {
                $lanzo = true;
                $this->assertArrayHasKey('imagenes_adjuntas', $e->errors());
            }

            $this->assertTrue($lanzo, "Debió rechazarse la ruta inválida: {$rutaInvalida}");
        }

        // La imagen temporal de docente B permanece intacta
        Storage::disk('local')->assertExists($rutaDocenteB);

        // 3. Reversibilidad limpia de la nueva migración imagenes_adjuntas
        $rutaMigracion = 'database/migrations/2026_12_16_000001_add_imagenes_adjuntas_to_guias_estudio_table.php';
        $this->assertTrue(Schema::hasColumn('guias_estudio', 'imagenes_adjuntas'));

        Artisan::call('migrate:rollback', ['--path' => $rutaMigracion]);
        $this->assertFalse(Schema::hasColumn('guias_estudio', 'imagenes_adjuntas'));

        Artisan::call('migrate', ['--path' => $rutaMigracion]);
        $this->assertTrue(Schema::hasColumn('guias_estudio', 'imagenes_adjuntas'));
    }

    private function bytesJpegMinimo(): string
    {
        return (string) base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=',
            true
        );
    }

    private function crearConversacion(Docente $docente, ?int $grupoId = null): IaConversacion
    {
        return IaConversacion::create([
            'docente_id' => $docente->id,
            'espacio_tipo' => IaConversacion::ESPACIO_PERSONAL,
            'titulo' => 'Prueba guías IA',
            'grupo_contexto_id' => $grupoId,
            'mensajes_count' => 0,
            'ultima_interaccion_at' => now(),
        ]);
    }
}
