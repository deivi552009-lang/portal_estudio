<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\GuiasEstudio;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\GuiaEstudio;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\GuiaEstudioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class GuiasEstudioTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $usuarioDocente;

    private Docente $docente;

    private User $otroUsuarioDocente;

    private Docente $otroDocente;

    private Grupo $grupoA;

    private Grupo $grupoB;

    private Grupo $grupoAjeno;

    private Estudiante $estudianteA1;

    private Estudiante $estudianteA2;

    private Estudiante $estudianteAjeno;

    private User $usuarioEstudiante;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocente = User::factory()->create([
            'name' => 'Docente Principal',
            'role_id' => $this->rolDocente->id,
        ]);

        $this->docente = Docente::create([
            'user_id' => $this->usuarioDocente->id,
        ]);

        $this->otroUsuarioDocente = User::factory()->create([
            'name' => 'Otro Docente',
            'role_id' => $this->rolDocente->id,
        ]);

        $this->otroDocente = Docente::create([
            'user_id' => $this->otroUsuarioDocente->id,
        ]);

        $this->grupoA = $this->crearGrupo($this->docente, 'Programación Web', 1, 2026, 'Lunes');
        $this->grupoB = $this->crearGrupo($this->docente, 'Bases de Datos', 2, 2026);
        $this->grupoAjeno = $this->crearGrupo($this->otroDocente, 'Física Cuántica', 1, 2026, 'Viernes');

        $this->usuarioEstudiante = User::factory()->create([
            'name' => 'Ana Estudiante',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudianteA1 = Estudiante::create([
            'user_id' => $this->usuarioEstudiante->id,
            'carrera' => 'Ingeniería',
        ]);

        $usuarioA2 = User::factory()->create([
            'name' => 'Carlos Estudiante',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudianteA2 = Estudiante::create([
            'user_id' => $usuarioA2->id,
            'carrera' => 'Ingeniería',
        ]);

        $usuarioAjeno = User::factory()->create([
            'name' => 'Zaira Ajena',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudianteAjeno = Estudiante::create([
            'user_id' => $usuarioAjeno->id,
            'carrera' => 'Derecho',
        ]);

        $this->grupoA->estudiantes()->attach([
            $this->estudianteA1->id,
            $this->estudianteA2->id,
        ]);
        $this->grupoAjeno->estudiantes()->attach($this->estudianteAjeno->id);

        // 2026-11-20 10:30 America/Bogota (15:30 UTC)
        Carbon::setTestNow(Carbon::parse('2026-11-20 15:30:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_rutas_y_control_de_acceso_docente_estudiante_y_sin_perfil(): void
    {
        $this->get(route('docente.guias-estudio'))
            ->assertRedirect(route('login'));

        $this->actingAs($this->usuarioEstudiante)
            ->get(route('docente.guias-estudio'))
            ->assertForbidden();

        $docenteSinPerfil = User::factory()->create([
            'role_id' => $this->rolDocente->id,
        ]);

        $this->actingAs($docenteSinPerfil)
            ->get(route('docente.guias-estudio'))
            ->assertForbidden();

        $response = $this->actingAs($this->usuarioDocente)
            ->get(route('docente.guias-estudio'))
            ->assertOk();

        $response->assertSee('Guías de Estudio');
        $response->assertSee('Panel de control');
        $response->assertSee('Programación Web, Semestre 1 · 2026, Lunes');
        $response->assertSee('Bases de Datos, Semestre 2 · 2026, Sin día');
        $response->assertSee(route('docente.guias-estudio'), false);
    }

    public function test_crear_guia_con_archivo_en_borrador_y_publicada_y_validar_archivo(): void
    {
        $this->actingAs($this->usuarioDocente);

        $pdf = UploadedFile::fake()->create('unidad-1.pdf', 500, 'application/pdf');

        Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Guía de Repaso - Unidad 1')
            ->set('formDescripcion', 'Conceptos básicos y ejercicios prácticos.')
            ->set('formTema', 'Programación Web')
            ->set('formArchivo', $pdf)
            ->call('guardarYPublicar')
            ->assertHasNoErrors();

        $guia = GuiaEstudio::query()->firstOrFail();

        $this->assertSame(GuiaEstudio::ESTADO_PUBLICADA, $guia->estado);
        $this->assertSame(GuiaEstudio::TIPO_ARCHIVO, $guia->tipo_recurso);
        $this->assertSame('unidad-1.pdf', $guia->archivo_nombre);
        $this->assertSame('pdf', $guia->archivo_extension);
        $this->assertNotNull($guia->publicada_at);
        $this->assertStringStartsWith('guias_estudio/', $guia->archivo);
        Storage::disk('public')->assertExists($guia->archivo);

        // Rechazar archivo .exe y archivo mayor a 10 MB
        $exe = UploadedFile::fake()->create('virus.exe', 100, 'application/octet-stream');

        Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Archivo inválido')
            ->set('formArchivo', $exe)
            ->call('guardarBorrador')
            ->assertHasErrors('formArchivo');

        $pesado = UploadedFile::fake()->create('pesado.pdf', 11000, 'application/pdf');

        Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Archivo muy pesado')
            ->set('formArchivo', $pesado)
            ->call('guardarBorrador')
            ->assertHasErrors('formArchivo');
    }

    public function test_crear_guia_con_enlace_externo_y_validar_esquema_http_https(): void
    {
        $this->actingAs($this->usuarioDocente);

        Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Recursos Adicionales')
            ->set('formTema', 'General')
            ->set('formEnlaces', ['https://laravel.com/docs'])
            ->call('guardarBorrador')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('guias_estudio', [
            'titulo' => 'Recursos Adicionales',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://laravel.com/docs',
            'estado' => GuiaEstudio::ESTADO_BORRADOR,
            'archivo' => null,
        ]);

        foreach (['javascript:alert(1)', 'ftp://servidor.local/archivo', 'no-es-url'] as $urlInvalida) {
            Livewire::test(GuiasEstudio::class)
                ->call('abrirNuevaGuia')
                ->set('formGrupoId', $this->grupoA->id)
                ->set('formTitulo', 'Enlace inválido')
                ->set('formEnlaces', [$urlInvalida])
                ->call('guardarBorrador')
                ->assertHasErrors('formEnlaces.0');
        }
    }

    public function test_solo_se_pueden_editar_borradores_y_reemplazar_archivo_limpia_el_anterior(): void
    {
        $this->actingAs($this->usuarioDocente);

        $service = app(GuiaEstudioService::class);
        $docxInicial = UploadedFile::fake()->create(
            'borrador-v1.docx',
            200,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        );

        $borrador = $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Borrador Inicial',
            'tema' => 'Unidad 1',
            'tipo_recurso' => GuiaEstudio::TIPO_ARCHIVO,
        ], $docxInicial, false);

        $rutaInicial = $borrador->archivo;
        Storage::disk('public')->assertExists($rutaInicial);

        $pdfNuevo = UploadedFile::fake()->create('borrador-v2.pdf', 300, 'application/pdf');

        Livewire::test(GuiasEstudio::class)
            ->call('abrirEditarGuia', $borrador->id)
            ->set('formTitulo', 'Borrador Editado')
            ->set('formArchivo', $pdfNuevo)
            ->call('guardarBorrador')
            ->assertHasNoErrors();

        $borrador->refresh();
        $this->assertSame('Borrador Editado', $borrador->titulo);
        $this->assertSame('pdf', $borrador->archivo_extension);
        Storage::disk('public')->assertMissing($rutaInicial);
        Storage::disk('public')->assertExists($borrador->archivo);

        // Publicar y editar guía publicada -> permitido sobre el mismo registro conservando estado publicada
        $service->publicarBorrador($borrador, $this->docente);
        $borrador->refresh();
        $publicadaAtOriginal = $borrador->publicada_at?->toIso8601String();
        $totalAntes = GuiaEstudio::count();

        Livewire::test(GuiasEstudio::class)
            ->call('abrirEditarGuia', $borrador->id)
            ->assertHasNoErrors()
            ->assertSet('mostrarModalGuia', true)
            ->assertSet('guiaEditandoEstaPublicada', true)
            ->set('formTitulo', 'Guía Publicada Actualizada')
            ->call('guardarYPublicar')
            ->assertHasNoErrors();

        $borrador->refresh();
        $this->assertSame($totalAntes, GuiaEstudio::count());
        $this->assertSame('Guía Publicada Actualizada', $borrador->titulo);
        $this->assertSame(GuiaEstudio::ESTADO_PUBLICADA, $borrador->estado);
        $this->assertSame($publicadaAtOriginal, $borrador->publicada_at?->toIso8601String());

        $actualizadaServicio = $service->actualizar($borrador->fresh(), $this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Guía Publicada Desde Servicio',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com',
            'eliminar_archivo' => true,
        ]);

        $this->assertSame($borrador->id, $actualizadaServicio->id);
        $this->assertSame(GuiaEstudio::ESTADO_PUBLICADA, $actualizadaServicio->estado);
        $this->assertSame('Guía Publicada Desde Servicio', $actualizadaServicio->titulo);
        $this->assertSame($totalAntes, GuiaEstudio::count());
    }

    public function test_no_se_puede_editar_guia_archivada(): void
    {
        $service = app(GuiaEstudioService::class);

        $guia = $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Guía Archivada',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com',
        ], null, false);

        $service->archivar($guia, $this->docente);

        $this->expectException(ValidationException::class);
        $service->actualizar($guia->fresh(), $this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Cambio prohibido',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com',
        ]);
    }

    public function test_guias_individuales_validan_estudiantes_y_scope_visibles_para_estudiante(): void
    {
        $this->actingAs($this->usuarioDocente);

        // Exige al menos 1 estudiante si es individual
        Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Guía Individual Inválida')
            ->set('formEnlaces', ['https://example.com/1'])
            ->set('formEsIndividual', true)
            ->set('formEstudianteIds', [])
            ->call('guardarYPublicar')
            ->assertHasErrors('formEstudianteIds');

        // Rechaza estudiante ajeno al grupo
        Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Guía con Estudiante Ajeno')
            ->set('formEnlaces', ['https://example.com/2'])
            ->set('formEsIndividual', true)
            ->set('formEstudianteIds', [$this->estudianteAjeno->id])
            ->call('guardarYPublicar')
            ->assertHasErrors('formEstudianteIds');

        // Crear guía individual válida solo para estudianteA1
        Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Refuerzo Ana')
            ->set('formEnlaces', ['https://example.com/ana'])
            ->set('formEsIndividual', true)
            ->set('formEstudianteIds', [$this->estudianteA1->id])
            ->call('guardarYPublicar')
            ->assertHasNoErrors();

        $service = app(GuiaEstudioService::class);

        // Guía grupal publicada en grupoA
        $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Guía Grupal Publicada',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com/grupal',
            'es_individual' => false,
        ], null, true);

        // Borrador y archivada no deben ser visibles para estudiantes
        $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Borrador Oculto',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com/borrador',
        ], null, false);

        $archivada = $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Archivada Oculta',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com/archivada',
        ], null, true);
        $service->archivar($archivada, $this->docente);

        // Guía de otro grupo donde A1 no está inscrito
        $service->crear($this->docente, [
            'grupo_id' => $this->grupoB->id,
            'titulo' => 'Guía Grupo B',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com/b',
        ], null, true);

        $visiblesA1 = GuiaEstudio::query()
            ->visiblesParaEstudiante($this->estudianteA1)
            ->pluck('titulo')
            ->all();

        $visiblesA2 = GuiaEstudio::query()
            ->visiblesParaEstudiante($this->estudianteA2)
            ->pluck('titulo')
            ->all();

        $visiblesAjeno = GuiaEstudio::query()
            ->visiblesParaEstudiante($this->estudianteAjeno)
            ->pluck('titulo')
            ->all();

        $this->assertEqualsCanonicalizing(['Refuerzo Ana', 'Guía Grupal Publicada'], $visiblesA1);
        $this->assertSame(['Guía Grupal Publicada'], $visiblesA2);
        $this->assertSame([], $visiblesAjeno);
    }

    public function test_filtros_del_panel_izquierdo_y_ordenar_por(): void
    {
        $this->actingAs($this->usuarioDocente);
        $service = app(GuiaEstudioService::class);

        // 1. Guía publicada hace 2 meses (Bases de Datos, tema Z-Álgebra)
        Carbon::setTestNow(Carbon::parse('2026-09-10 15:00:00', 'UTC'));
        $gAntigua = $service->crear($this->docente, [
            'grupo_id' => $this->grupoB->id,
            'titulo' => 'Guía Antigua',
            'tema' => 'Z-Álgebra',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com/antigua',
        ], null, true);

        // 2. Guía individual publicada al inicio del mes (Programación Web, tema B-Backend)
        Carbon::setTestNow(Carbon::parse('2026-11-05 15:00:00', 'UTC'));
        $gMes = $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Guía Este Mes',
            'tema' => 'B-Backend',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com/mes',
            'es_individual' => true,
            'estudiante_ids' => [$this->estudianteA1->id],
        ], null, true);

        // 3. Borrador esta semana (Programación Web, tema A-Algoritmos)
        Carbon::setTestNow(Carbon::parse('2026-11-18 15:00:00', 'UTC'));
        $gSemanaBorrador = $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Borrador Semana',
            'tema' => 'A-Algoritmos',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com/borrador',
        ], null, false);

        // 4. Archivada hoy (Programación Web, tema C-CSS)
        Carbon::setTestNow(Carbon::parse('2026-11-20 15:30:00', 'UTC'));
        $gArchivada = $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Archivada Hoy',
            'tema' => 'C-CSS',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com/archivada',
        ], null, true);
        $service->archivar($gArchivada, $this->docente);

        // Guía de otro docente (no debe aparecer ni contarse)
        $service->crear($this->otroDocente, [
            'grupo_id' => $this->grupoAjeno->id,
            'titulo' => 'Guía Ajena Secreta',
            'tema' => 'Secreto',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com/ajena',
        ], null, true);

        $component = Livewire::test(GuiasEstudio::class);

        // Todas las guías (4 propias) + KPI Última actualización Hoy
        $component->assertSee('Todas las guías (4)')
            ->assertSee('Publicadas (2)')
            ->assertSee('Borradores (1)')
            ->assertSee('Archivadas (1)')
            ->assertSee('Hoy, 10:30 AM')
            ->assertDontSee('Guía Ajena Secreta');

        // Filtro Guías individuales
        $component->call('seleccionarFiltroVista', 'individuales')
            ->assertSee('Guía Este Mes')
            ->assertDontSee('Guía Antigua')
            ->assertDontSee('Borrador Semana');

        // Filtro Por temas (A-Z)
        $component->call('seleccionarFiltroVista', 'temas');
        $this->assertSame([
            'Borrador Semana',
            'Guía Este Mes',
            'Archivada Hoy',
            'Guía Antigua',
        ], $component->viewData('guias')->pluck('titulo')->all());

        $htmlTemas = $component->html();
        $pos1 = mb_strpos($htmlTemas, 'Borrador Semana');
        $pos2 = mb_strpos($htmlTemas, 'Guía Este Mes');
        $pos3 = mb_strpos($htmlTemas, 'Archivada Hoy');
        $pos4 = mb_strpos($htmlTemas, 'Guía Antigua');
        $this->assertTrue($pos1 !== false && $pos1 < $pos2 && $pos2 < $pos3 && $pos3 < $pos4);

        // Filtro Por fecha (más reciente -> más antigua)
        $component->call('seleccionarFiltroVista', 'fecha');
        $this->assertSame([
            'Archivada Hoy',
            'Borrador Semana',
            'Guía Este Mes',
            'Guía Antigua',
        ], $component->viewData('guias')->pluck('titulo')->all());

        // Filtros por Estado
        $component->call('seleccionarEstado', GuiaEstudio::ESTADO_PUBLICADA)
            ->assertSee('Guía Antigua')
            ->assertSee('Guía Este Mes')
            ->assertDontSee('Borrador Semana')
            ->assertDontSee('Archivada Hoy');

        $component->call('seleccionarEstado', GuiaEstudio::ESTADO_BORRADOR)
            ->assertSee('Borrador Semana')
            ->assertDontSee('Guía Este Mes');

        $component->call('seleccionarEstado', GuiaEstudio::ESTADO_ARCHIVADA)
            ->assertSee('Archivada Hoy')
            ->assertDontSee('Guía Este Mes');

        // Volver a Todas + Ordenar por (Esta semana, Este mes, Todos, Más recientes)
        $component->call('seleccionarFiltroVista', 'todas')
            ->set('ordenFecha', 'esta_semana')
            ->assertSee('Archivada Hoy')
            ->assertSee('Borrador Semana')
            ->assertDontSee('Guía Este Mes')
            ->assertDontSee('Guía Antigua');

        $component->set('ordenFecha', 'este_mes')
            ->assertSee('Guía Este Mes')
            ->assertDontSee('Guía Antigua');

        $component->set('ordenFecha', 'todos')
            ->assertSee('Guía Antigua')
            ->assertSee('Archivada Hoy');

        // Filtro por materia/grupo
        $component->set('grupoFiltroId', $this->grupoB->id)
            ->assertSee('Todas las guías (1)')
            ->assertSee('Guía Antigua')
            ->assertDontSee('Guía Este Mes');

        // Verificar que las filas tienen solo iconos (sin texto dentro de los botones de acción Ver/Descargar/Editar/Eliminar/Restaurar)
        $component->call('seleccionarFiltroVista', 'todas')
            ->set('grupoFiltroId', '')
            ->assertSee('aria-label="Ver guía"', false)
            ->assertSee('aria-label="Eliminar guía"', false);
    }

    public function test_controlador_ver_y_descargar_con_autorizacion(): void
    {
        $service = app(GuiaEstudioService::class);

        $pdf = UploadedFile::fake()->create('manual-laravel.pdf', 250, 'application/pdf');
        $guiaArchivo = $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Manual Laravel',
            'tipo_recurso' => GuiaEstudio::TIPO_ARCHIVO,
        ], $pdf, true);

        $guiaEnlace = $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Documentación Oficial',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://laravel.com/docs',
        ], null, true);

        $this->actingAs($this->usuarioDocente);

        $verArchivo = $this->get(route('docente.guias-estudio.ver', $guiaArchivo));
        $verArchivo->assertOk();
        $verArchivo->assertHeader('Content-Disposition', 'inline');
        $verArchivo->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get(route('docente.guias-estudio.ver', $guiaEnlace))
            ->assertRedirect('https://laravel.com/docs');

        $descarga = $this->get(route('docente.guias-estudio.descargar', $guiaArchivo));
        $descarga->assertOk();
        $descarga->assertDownload('manual-laravel.pdf');
        $descarga->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get(route('docente.guias-estudio.descargar', $guiaEnlace))
            ->assertNotFound();

        // Otro docente recibe 403
        $this->actingAs($this->otroUsuarioDocente);

        $this->get(route('docente.guias-estudio.ver', $guiaArchivo))
            ->assertForbidden();
        $this->get(route('docente.guias-estudio.descargar', $guiaArchivo))
            ->assertForbidden();
    }

    public function test_archivar_restaurar_al_estado_previo_y_eliminar_con_borrado_en_disco(): void
    {
        $this->actingAs($this->usuarioDocente);
        $service = app(GuiaEstudioService::class);

        $pdf = UploadedFile::fake()->create('guia-eliminar.pdf', 150, 'application/pdf');
        $guiaPublicada = $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Guía Publicada Archivable',
            'tipo_recurso' => GuiaEstudio::TIPO_ARCHIVO,
        ], $pdf, true);

        $borrador = $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Borrador Archivable',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com/borrador',
        ], null, false);

        // Archivar publicada -> debe guardar estado_anterior = publicada
        Livewire::test(GuiasEstudio::class)
            ->call('solicitarArchivar', $guiaPublicada->id)
            ->assertSet('guiaArchivarId', $guiaPublicada->id)
            ->call('confirmarArchivar')
            ->assertHasNoErrors();

        $guiaPublicada->refresh();
        $this->assertTrue($guiaPublicada->estaArchivada());
        $this->assertSame(GuiaEstudio::ESTADO_PUBLICADA, $guiaPublicada->estado_anterior);
        $this->assertSame(30, $guiaPublicada->diasRestantesParaEliminacion());

        // Restaurar -> vuelve a publicada
        Livewire::test(GuiasEstudio::class)
            ->call('restaurarGuia', $guiaPublicada->id)
            ->assertHasNoErrors();

        $guiaPublicada->refresh();
        $this->assertTrue($guiaPublicada->estaPublicada());
        $this->assertNull($guiaPublicada->estado_anterior);
        $this->assertNull($guiaPublicada->archivada_at);

        // Archivar borrador y restaurar -> vuelve a borrador
        $service->archivar($borrador, $this->docente);
        $service->restaurar($borrador->fresh(), $this->docente);
        $this->assertTrue($borrador->fresh()->esBorrador());

        // Eliminar guía con archivo -> borra BD y archivo en disco
        $rutaArchivo = $guiaPublicada->archivo;
        Storage::disk('public')->assertExists($rutaArchivo);

        Livewire::test(GuiasEstudio::class)
            ->call('solicitarEliminar', $guiaPublicada->id)
            ->assertSet('guiaEliminarId', $guiaPublicada->id)
            ->call('confirmarEliminar')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('guias_estudio', ['id' => $guiaPublicada->id]);
        Storage::disk('public')->assertMissing($rutaArchivo);
    }

    public function test_purga_automatica_mayor_a_30_dias_en_servicio_comando_y_mount(): void
    {
        $service = app(GuiaEstudioService::class);

        $pdfExpirado1 = UploadedFile::fake()->create('expirado-1.pdf', 100, 'application/pdf');
        $pdfExpirado2 = UploadedFile::fake()->create('expirado-2.pdf', 100, 'application/pdf');
        $pdfVigente = UploadedFile::fake()->create('vigente.pdf', 100, 'application/pdf');

        $guiaExpiradaServicio = $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Expirada 31 días',
            'tipo_recurso' => GuiaEstudio::TIPO_ARCHIVO,
        ], $pdfExpirado1, true);
        $service->archivar($guiaExpiradaServicio, $this->docente);
        $guiaExpiradaServicio->forceFill([
            'archivada_at' => now()->subDays(31),
        ])->save();

        $guiaVigente = $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Archivada 15 días',
            'tipo_recurso' => GuiaEstudio::TIPO_ARCHIVO,
        ], $pdfVigente, true);
        $service->archivar($guiaVigente, $this->docente);
        $guiaVigente->forceFill([
            'archivada_at' => now()->subDays(15),
        ])->save();

        // Mount del componente ejecuta purga automática para el docente autenticado
        $this->actingAs($this->usuarioDocente);
        Livewire::test(GuiasEstudio::class)->assertOk();

        $this->assertDatabaseMissing('guias_estudio', ['id' => $guiaExpiradaServicio->id]);
        Storage::disk('public')->assertMissing($guiaExpiradaServicio->archivo);

        $this->assertDatabaseHas('guias_estudio', ['id' => $guiaVigente->id]);
        Storage::disk('public')->assertExists($guiaVigente->archivo);

        // Comando Artisan purga expiradas globalmente
        $guiaExpiradaComando = $service->crear($this->otroDocente, [
            'grupo_id' => $this->grupoAjeno->id,
            'titulo' => 'Expirada Otro Docente',
            'tipo_recurso' => GuiaEstudio::TIPO_ARCHIVO,
        ], $pdfExpirado2, true);
        $service->archivar($guiaExpiradaComando, $this->otroDocente);
        $guiaExpiradaComando->forceFill([
            'archivada_at' => now()->subDays(30),
        ])->save();

        $this->artisan('guias:purgar-archivadas')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('guias_estudio', ['id' => $guiaExpiradaComando->id]);
        Storage::disk('public')->assertMissing($guiaExpiradaComando->archivo);
        $this->assertDatabaseHas('guias_estudio', ['id' => $guiaVigente->id]);
    }

    public function test_propiedades_locked_no_pueden_ser_manipuladas_desde_cliente(): void
    {
        $this->actingAs($this->usuarioDocente);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(GuiasEstudio::class)
            ->set('guiaEditandoId', 999);
    }

    public function test_docente_no_puede_gestionar_guias_ajenas_y_puede_publicar_borrador_propio(): void
    {
        $service = app(GuiaEstudioService::class);

        $guiaAjena = $service->crear($this->otroDocente, [
            'grupo_id' => $this->grupoAjeno->id,
            'titulo' => 'Borrador Ajeno',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com/ajeno',
        ], null, false);

        $borradorPropio = $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Borrador Propio Publicable',
            'tipo_recurso' => GuiaEstudio::TIPO_ENLACE,
            'url_externa' => 'https://example.com/propio',
        ], null, false);

        $this->actingAs($this->usuarioDocente);

        Livewire::test(GuiasEstudio::class)
            ->call('abrirEditarGuia', $guiaAjena->id)
            ->assertHasErrors('guia')
            ->assertSet('mostrarModalGuia', false)
            ->call('solicitarArchivar', $guiaAjena->id)
            ->assertHasErrors('guia')
            ->assertSet('guiaArchivarId', null)
            ->call('solicitarEliminar', $guiaAjena->id)
            ->assertHasErrors('guia')
            ->assertSet('guiaEliminarId', null)
            ->call('publicarGuia', $guiaAjena->id)
            ->assertHasErrors('guia');

        $this->assertTrue($guiaAjena->fresh()->esBorrador());

        Livewire::test(GuiasEstudio::class)
            ->call('publicarGuia', $borradorPropio->id)
            ->assertHasNoErrors();

        $this->assertTrue($borradorPropio->fresh()->estaPublicada());
        $this->assertNotNull($borradorPropio->fresh()->publicada_at);
    }

    public function test_fecha_y_hora_de_envio_predeterminadas_en_america_bogota(): void
    {
        $this->actingAs($this->usuarioDocente);

        // setUp fija 2026-11-20 15:30:00 UTC -> 2026-11-20 10:30 America/Bogota
        $component = Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->assertSet('formFechaEnvio', '2026-11-20')
            ->assertSet('formHoraEnvio', '10:30')
            ->assertSet('formEnlaces', ['']);

        $component
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Guía con Envío Predeterminado')
            ->set('formEnlaces', ['https://youtube.com/watch?v=abc123'])
            ->call('guardarBorrador')
            ->assertHasNoErrors();

        $guia = GuiaEstudio::query()->where('titulo', 'Guía con Envío Predeterminado')->firstOrFail();

        $this->assertNotNull($guia->envio_at);
        $this->assertSame(
            '2026-11-20 10:30',
            $guia->envio_at->copy()->timezone('America/Bogota')->format('Y-m-d H:i')
        );

        // Al editar se precarga la fecha/hora de envío guardada en America/Bogota
        Livewire::test(GuiasEstudio::class)
            ->call('abrirEditarGuia', $guia->id)
            ->assertSet('formFechaEnvio', '2026-11-20')
            ->assertSet('formHoraEnvio', '10:30');
    }

    public function test_subida_combinada_de_archivo_y_multiples_enlaces_y_validaciones_de_material(): void
    {
        $this->actingAs($this->usuarioDocente);

        // Rechaza guardar sin archivo ni enlaces
        Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Guía Sin Material')
            ->set('formEnlaces', [''])
            ->call('guardarYPublicar')
            ->assertHasErrors('formMaterial');

        // agregarEnlace / eliminarEnlace y límite máximo de 10 enlaces
        $modal = Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->assertSet('formEnlaces', [''])
            ->call('agregarEnlace')
            ->assertSet('formEnlaces', ['', ''])
            ->call('eliminarEnlace', 0)
            ->assertSet('formEnlaces', [''])
            ->call('eliminarEnlace', 0)
            ->assertSet('formEnlaces', ['']);

        for ($i = 0; $i < 9; $i++) {
            $modal->call('agregarEnlace');
        }

        $modal->assertCount('formEnlaces', 10)
            ->call('agregarEnlace')
            ->assertHasErrors('formEnlaces')
            ->assertCount('formEnlaces', 10);

        // Subida combinada de archivo + múltiples enlaces (con vacíos y duplicados)
        $pdf = UploadedFile::fake()->create('taller-unidad-2.pdf', 320, 'application/pdf');

        $componente = Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Guía Mixta Unidad 2')
            ->set('formTema', 'Backend')
            ->set('formArchivo', $pdf)
            ->call('agregarEnlace')
            ->call('agregarEnlace')
            ->set('formEnlaces', [
                'https://youtube.com/watch?v=uno',
                '   ',
                'https://vimeo.com/123456',
                'https://youtube.com/watch?v=uno',
            ])
            ->call('guardarBorrador')
            ->assertHasNoErrors();

        $guia = GuiaEstudio::query()->where('titulo', 'Guía Mixta Unidad 2')->firstOrFail();

        $this->assertSame(GuiaEstudio::TIPO_MIXTO, $guia->tipo_recurso);
        $this->assertTrue($guia->tieneArchivo());
        $this->assertTrue($guia->esArchivo());
        $this->assertFalse($guia->esEnlace());
        $this->assertSame('https://youtube.com/watch?v=uno', $guia->url_externa);
        $this->assertSame([
            'https://youtube.com/watch?v=uno',
            'https://vimeo.com/123456',
        ], $guia->enlaces);
        $this->assertSame([
            'https://youtube.com/watch?v=uno',
            'https://vimeo.com/123456',
        ], $guia->enlacesLista());
        Storage::disk('public')->assertExists($guia->archivo);

        // El listado muestra ambos enlaces como chips clicables
        $componente->assertSee('https://youtube.com/watch?v=uno')
            ->assertSee('https://vimeo.com/123456');

        // Controlador ver() sirve archivo inline y descargar() lo descarga incluso siendo TIPO_MIXTO
        $this->get(route('docente.guias-estudio.ver', $guia))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get(route('docente.guias-estudio.descargar', $guia))
            ->assertOk()
            ->assertDownload('taller-unidad-2.pdf');

        // Editar borrador: quitar el archivo existente y dejar solo enlaces
        $rutaAnterior = $guia->archivo;

        Livewire::test(GuiasEstudio::class)
            ->call('abrirEditarGuia', $guia->id)
            ->assertSet('archivoExistenteNombre', 'taller-unidad-2.pdf')
            ->call('quitarArchivo')
            ->assertSet('formEliminarArchivoExistente', true)
            ->call('guardarBorrador')
            ->assertHasNoErrors();

        $guia->refresh();
        $this->assertFalse($guia->tieneArchivo());
        $this->assertTrue($guia->esEnlace());
        $this->assertSame(GuiaEstudio::TIPO_ENLACE, $guia->tipo_recurso);
        Storage::disk('public')->assertMissing($rutaAnterior);

        // Ahora ver() redirige al primer enlace
        $this->get(route('docente.guias-estudio.ver', $guia))
            ->assertRedirect('https://youtube.com/watch?v=uno');
    }

    public function test_publicacion_programada_validacion_visibilidad_comando_mount_y_borrador(): void
    {
        $this->actingAs($this->usuarioDocente);

        // 1. Rechaza programar sin fecha/hora o con fecha/hora pasada o actual
        Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Programada Sin Fecha')
            ->set('formProgramarPublicacion', true)
            ->set('formEnlaces', ['https://example.com/prog'])
            ->call('guardarYPublicar')
            ->assertHasErrors(['formFechaPublicacion', 'formHoraPublicacion']);

        Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Programada Pasada')
            ->set('formProgramarPublicacion', true)
            ->set('formFechaPublicacion', '2026-11-20')
            ->set('formHoraPublicacion', '10:30') // igual a ahora (10:30 Bogota)
            ->set('formEnlaces', ['https://example.com/prog'])
            ->call('guardarYPublicar')
            ->assertHasErrors('formFechaPublicacion');

        // 2. Programación futura válida (2026-11-22 08:00 AM Bogota = 13:00 UTC)
        $component = Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Guía Programada Domingo')
            ->set('formProgramarPublicacion', true)
            ->set('formFechaPublicacion', '2026-11-22')
            ->set('formHoraPublicacion', '08:00')
            ->set('formEnlaces', ['https://example.com/domingo'])
            ->call('guardarYPublicar')
            ->assertHasNoErrors();

        $component->assertSee(
            'La guía quedó programada y se publicará automáticamente el 22/11/2026 a las 08:00 AM.'
        );

        $guiaProgramada = GuiaEstudio::query()->where('titulo', 'Guía Programada Domingo')->firstOrFail();

        $this->assertTrue($guiaProgramada->esBorrador());
        $this->assertTrue($guiaProgramada->publicacion_programada);
        $this->assertTrue($guiaProgramada->estaProgramada());
        $this->assertNull($guiaProgramada->publicada_at);
        $this->assertSame('2026-11-22 13:00:00', $guiaProgramada->programada_at?->copy()->utc()->format('Y-m-d H:i:s'));

        $component->assertSee('Programada')
            ->assertSee('Programada: 22/11/2026 08:00');

        // 3. Guardar borrador con toggle encendido conserva fecha pero NO activa auto-publicación
        Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formTitulo', 'Borrador Con Fecha Guardada')
            ->set('formProgramarPublicacion', true)
            ->set('formFechaPublicacion', '2026-11-21')
            ->set('formHoraPublicacion', '09:15')
            ->set('formEnlaces', ['https://example.com/borrador-fecha'])
            ->call('guardarBorrador')
            ->assertHasNoErrors();

        $borradorFecha = GuiaEstudio::query()->where('titulo', 'Borrador Con Fecha Guardada')->firstOrFail();
        $this->assertTrue($borradorFecha->esBorrador());
        $this->assertFalse($borradorFecha->publicacion_programada);
        $this->assertFalse($borradorFecha->estaProgramada());
        $this->assertNotNull($borradorFecha->programada_at);

        // Al editar borrador precarga toggle y fecha/hora
        Livewire::test(GuiasEstudio::class)
            ->call('abrirEditarGuia', $borradorFecha->id)
            ->assertSet('formProgramarPublicacion', true)
            ->assertSet('formFechaPublicacion', '2026-11-21')
            ->assertSet('formHoraPublicacion', '09:15');

        // 4. Antes de la fecha, el estudiante NO ve ninguna de las dos guías
        $this->assertSame([], GuiaEstudio::query()->visiblesParaEstudiante($this->estudianteA1)->pluck('titulo')->all());

        // 5. Al llegar exactamente el 2026-11-22 08:00 AM Bogota (13:00 UTC):
        //    - scopeVisiblesParaEstudiante muestra automáticamente la programada (NO el borrador simple)
        Carbon::setTestNow(Carbon::parse('2026-11-22 13:00:00', 'UTC'));

        $visiblesAlVencer = GuiaEstudio::query()
            ->visiblesParaEstudiante($this->estudianteA1)
            ->pluck('titulo')
            ->all();

        $this->assertSame(['Guía Programada Domingo'], $visiblesAlVencer);

        // 6. El comando Artisan publica automáticamente las programadas vencidas y deja intacto el borrador
        $this->artisan('guias:publicar-programadas')
            ->assertExitCode(0);

        $guiaProgramada->refresh();
        $borradorFecha->refresh();

        $this->assertTrue($guiaProgramada->estaPublicada());
        $this->assertFalse($guiaProgramada->publicacion_programada);
        $this->assertSame('2026-11-22 13:00:00', $guiaProgramada->publicada_at?->copy()->utc()->format('Y-m-d H:i:s'));

        $this->assertTrue($borradorFecha->esBorrador());
        $this->assertFalse($borradorFecha->publicacion_programada);

        // 7. También mount() publica programadas vencidas del docente autenticado
        $service = app(GuiaEstudioService::class);
        $otraProgramada = $service->crear($this->docente, [
            'grupo_id' => $this->grupoA->id,
            'titulo' => 'Programada Para Mount',
            'enlaces' => ['https://example.com/mount'],
            'programar_publicacion' => true,
            'programada_at' => Carbon::parse('2026-11-22 14:00:00', 'UTC'),
        ], null, true);

        $this->assertTrue($otraProgramada->estaProgramada());

        Carbon::setTestNow(Carbon::parse('2026-11-22 14:05:00', 'UTC'));
        Livewire::test(GuiasEstudio::class)->assertOk();

        $otraProgramada->refresh();
        $this->assertTrue($otraProgramada->estaPublicada());
        $this->assertFalse($otraProgramada->publicacion_programada);
    }

    public function test_destinatarios_grupal_individual_buscador_y_cambio_de_grupo(): void
    {
        $usuarioB1 = User::factory()->create([
            'name' => 'Beatriz Grupo B',
            'email' => 'beatriz.b@portalestudio.com',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $estudianteB1 = Estudiante::create([
            'user_id' => $usuarioB1->id,
            'carrera' => 'Sistemas',
        ]);
        $this->grupoB->estudiantes()->attach($estudianteB1->id);

        $this->actingAs($this->usuarioDocente);

        $correoA2 = $this->estudianteA2->user->email;

        $component = Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id);

        // Por defecto es grupal y muestra a todos los del grupoA
        $component->assertSet('formEsIndividual', false)
            ->assertSee('Todos los estudiantes del grupo (2)')
            ->assertSee('Ana Estudiante')
            ->assertSee('Carlos Estudiante')
            ->assertSee($correoA2);

        // Activar individual, marcar a estudianteA1, luego buscar por nombre y por correo sin perder selección
        $component->set('formEsIndividual', true)
            ->set('formEstudianteIds', [$this->estudianteA1->id])
            ->assertSee('de 2 seleccionados')
            ->set('formBusquedaEstudiante', 'carlos')
            ->assertSee('Carlos Estudiante')
            ->assertDontSee('Ana Estudiante')
            ->assertSet('formEstudianteIds', [$this->estudianteA1->id]);

        // Buscar por correo del estudiante A2
        $component->set('formBusquedaEstudiante', strtoupper($correoA2))
            ->assertSee('Carlos Estudiante')
            ->assertDontSee('Ana Estudiante')
            ->set('formEstudianteIds', [$this->estudianteA1->id, $this->estudianteA2->id]);

        // Limpiar búsqueda y guardar individual
        $component->set('formBusquedaEstudiante', '')
            ->set('formTitulo', 'Guía Para Ambos Seleccionados')
            ->set('formEnlaces', ['https://example.com/ambos'])
            ->call('guardarYPublicar')
            ->assertHasNoErrors();

        $guia = GuiaEstudio::query()->where('titulo', 'Guía Para Ambos Seleccionados')->firstOrFail();
        $this->assertTrue($guia->es_individual);
        $this->assertCount(2, $guia->estudiantes);

        // Cambiar de grupo reinicia selección, búsqueda y actualiza lista del panel derecho
        Livewire::test(GuiasEstudio::class)
            ->call('abrirNuevaGuia')
            ->set('formGrupoId', $this->grupoA->id)
            ->set('formEsIndividual', true)
            ->set('formEstudianteIds', [$this->estudianteA1->id])
            ->set('formBusquedaEstudiante', 'Ana')
            ->set('formGrupoId', $this->grupoB->id)
            ->assertSet('formEstudianteIds', [])
            ->assertSet('formBusquedaEstudiante', '')
            ->assertSeeHtml('>0</span> de 1 seleccionados')
            ->assertSee('Beatriz Grupo B')
            ->assertDontSee('Ana Estudiante');
    }

    private function crearGrupo(
        Docente $docente,
        string $nombreMateria,
        int $semestre,
        int $anio,
        ?string $diaClase = null
    ): Grupo {
        $materia = Materia::create(['nombre' => $nombreMateria]);

        return Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $docente->id,
            'semestre' => $semestre,
            'anio' => $anio,
            'dia_clase' => $diaClase,
            'fecha_creacion' => now()->toDateString(),
        ]);
    }
}
