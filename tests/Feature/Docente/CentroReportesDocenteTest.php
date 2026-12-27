<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\Reportes as DocenteReportes;
use App\Livewire\Estudiante\Reportes as EstudianteReportes;
use App\Livewire\Reportes\NotificacionesReportes;
use App\Models\Asistencia;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\ReporteDocente;
use App\Models\ReporteDocenteLectura;
use App\Models\ReporteEstudiante;
use App\Models\Role;
use App\Models\User;
use App\Services\AsistenciasService;
use App\Services\ReporteDocenteService;
use App\Services\ReporteEstudianteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CentroReportesDocenteTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $userDocenteA;

    private Docente $docenteA;

    private User $userDocenteB;

    private Docente $docenteB;

    private User $userEstudiante1;

    private Estudiante $estudiante1;

    private User $userEstudiante2;

    private Estudiante $estudiante2;

    private User $userEstudianteExterno;

    private Estudiante $estudianteExterno;

    private Grupo $grupoA;

    private Grupo $grupoOtroMismoDocente;

    private Grupo $grupoB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->userDocenteA = User::factory()->create([
            'name' => 'Prof. Laura Gómez',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->userDocenteA->id]);

        $this->userDocenteB = User::factory()->create([
            'name' => 'Prof. Carlos Ruiz',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->userDocenteB->id]);

        $this->userEstudiante1 = User::factory()->create([
            'name' => 'Sofía Díaz',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante1 = Estudiante::create(['user_id' => $this->userEstudiante1->id]);

        $this->userEstudiante2 = User::factory()->create([
            'name' => 'Mateo López',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante2 = Estudiante::create(['user_id' => $this->userEstudiante2->id]);

        $this->userEstudianteExterno = User::factory()->create([
            'name' => 'Andrés Mejía',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudianteExterno = Estudiante::create(['user_id' => $this->userEstudianteExterno->id]);

        $this->grupoA = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Algoritmos'])->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-08-01',
        ]);

        $this->grupoOtroMismoDocente = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Compiladores'])->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-08-01',
        ]);

        $this->grupoB = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Bases de Datos'])->id,
            'docente_id' => $this->docenteB->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-08-01',
        ]);

        $this->grupoA->estudiantes()->attach([$this->estudiante1->id, $this->estudiante2->id]);
        $this->grupoOtroMismoDocente->estudiantes()->attach($this->estudianteExterno->id);
        $this->grupoB->estudiantes()->attach([$this->estudiante1->id, $this->estudianteExterno->id]);
    }

    public function test_envio_individual_por_grupo_administracion_pestanas_y_filtros_enviados(): void
    {
        $this->actingAs($this->userDocenteA);

        $pdfIndividual = UploadedFile::fake()->createWithContent(
            'seguimiento_individual.pdf',
            '%PDF-1.4 soporte individual docente'
        );

        $componente = Livewire::test(DocenteReportes::class)
            ->assertSet('tabActiva', 'recibidos')
            ->assertSee('Centro de Reportes')
            ->assertSee('Recibidos de Estudiantes (0)')
            ->assertSee('Enviados por mí (0)')
            ->assertSee('Administración (0)')
            ->call('seleccionarDestinatarioTipo', ReporteDocente::DESTINATARIO_INDIVIDUAL)
            ->set('nuevoEstudianteIds', [$this->estudiante1->id])
            ->call('seleccionarNuevoTipo', ReporteDocente::TIPO_ALERTA_ACADEMICA)
            ->set('nuevoMensaje', 'Alerta académica individual por acumulación de entregas pendientes.')
            ->set('nuevoSoporte', $pdfIndividual)
            ->set('enviarCopiaAdministracion', false)
            ->call('enviarReporteDocente')
            ->assertHasNoErrors();

        $repIndividual = ReporteDocente::query()
            ->where('destinatario_tipo', ReporteDocente::DESTINATARIO_INDIVIDUAL)
            ->firstOrFail();

        $this->assertSame($this->docenteA->id, $repIndividual->docente_id);
        $this->assertSame($this->grupoA->id, $repIndividual->grupo_id);
        $this->assertSame($this->estudiante1->id, $repIndividual->estudiante_id);
        $this->assertSame(ReporteDocente::TIPO_ALERTA_ACADEMICA, $repIndividual->tipo);
        $this->assertFalse($repIndividual->copia_administracion);
        $this->assertSame(ReporteDocente::ESTADO_ENVIADO, $repIndividual->estado);
        $this->assertSame('seguimiento_individual.pdf', $repIndividual->soporte_nombre);
        $this->assertSame('pdf', $repIndividual->soporte_extension);
        $this->assertNotNull($repIndividual->soporte_ruta);
        $this->assertStringStartsWith(ReporteDocenteService::CARPETA_SOPORTES.'/', (string) $repIndividual->soporte_ruta);
        Storage::disk('public')->assertExists((string) $repIndividual->soporte_ruta);

        // En Enviados por mí aparece el individual, y NO en Administración
        $componente
            ->call('cambiarTab', 'enviados')
            ->assertSet('tabActiva', 'enviados')
            ->assertSee('Enviados por mí (1)')
            ->assertSee($this->userEstudiante1->name)
            ->assertSee($repIndividual->mensaje)
            ->assertSee('seguimiento_individual.pdf')
            ->assertSee('Pendiente de lectura')
            ->call('cambiarTab', 'administracion')
            ->assertSet('tabActiva', 'administracion')
            ->assertSee('Administración (0)')
            ->assertSee('Aún no has enviado reportes a Administración')
            ->assertDontSee($repIndividual->mensaje);

        // Envío Por Grupo con copia a Administración
        $componente
            ->call('seleccionarDestinatarioTipo', ReporteDocente::DESTINATARIO_GRUPO)
            ->set('nuevoGrupoId', (string) $this->grupoA->id)
            ->call('seleccionarNuevoTipo', ReporteDocente::TIPO_FELICITACION)
            ->set('nuevoMensaje', 'Felicitaciones al grupo por su desempeño en el laboratorio.')
            ->set('enviarCopiaAdministracion', true)
            ->call('enviarReporteDocente')
            ->assertHasNoErrors();

        $repGrupal = ReporteDocente::query()
            ->where('destinatario_tipo', ReporteDocente::DESTINATARIO_GRUPO)
            ->firstOrFail();

        $this->assertSame($this->grupoA->id, $repGrupal->grupo_id);
        $this->assertNull($repGrupal->estudiante_id);
        $this->assertTrue($repGrupal->copia_administracion);

        $componente
            ->call('cambiarTab', 'enviados')
            ->assertSee('Enviados por mí (2)')
            ->assertSee('Algoritmos (1 - 2026)')
            ->assertSee('2 estudiantes')
            ->assertSee('Copia a Administración')
            ->assertSee($repGrupal->mensaje)
            ->call('cambiarTab', 'administracion')
            ->assertSee('Administración (1)')
            ->assertSee('Copia a Administración')
            ->assertSee('Destinatario original (Por grupo):')
            ->assertSee($repGrupal->mensaje)
            ->assertDontSee($repIndividual->mensaje);

        // Envío directo a Administración (Informe administrativo)
        $componente
            ->call('seleccionarDestinatarioTipo', ReporteDocente::DESTINATARIO_ADMINISTRACION)
            ->call('seleccionarNuevoTipo', ReporteDocente::TIPO_INFORME_ADMINISTRATIVO)
            ->set('enviarCopiaAdministracion', false)
            ->set('nuevoMensaje', 'Informe administrativo de novedades en el laboratorio de Algoritmos.')
            ->call('enviarReporteDocente')
            ->assertHasNoErrors();

        $repAdmin = ReporteDocente::query()
            ->where('destinatario_tipo', ReporteDocente::DESTINATARIO_ADMINISTRACION)
            ->firstOrFail();

        $this->assertNull($repAdmin->grupo_id);
        $this->assertNull($repAdmin->estudiante_id);
        $this->assertTrue($repAdmin->copia_administracion);
        $this->assertSame(ReporteDocente::TIPO_INFORME_ADMINISTRATIVO, $repAdmin->tipo);

        // Verifica pestañas y filtros de Enviados por mí
        $componente
            ->call('cambiarTab', 'enviados')
            ->assertSee('Recibidos de Estudiantes (0)')
            ->assertSee('Enviados por mí (3)')
            ->assertSee('Administración (2)')
            ->assertSee('Todos (3)')
            ->assertSee('Por Grupo (1)')
            ->assertSee('Individual (1)')
            ->assertSee('Administración (1)')
            ->assertSee('Administración Académica')
            ->assertSee('Registrado para Administración')
            ->assertViewHas('enviadosFiltrados', fn (array $items): bool => count($items) === 3)
            ->call('cambiarFiltroEnviados', ReporteDocente::DESTINATARIO_GRUPO)
            ->assertSet('filtroEnviados', ReporteDocente::DESTINATARIO_GRUPO)
            ->assertViewHas('enviadosFiltrados', fn (array $items): bool => array_column($items, 'id') === [$repGrupal->id])
            ->assertSee($repGrupal->mensaje)
            ->assertDontSee($repIndividual->mensaje)
            ->assertDontSee($repAdmin->mensaje)
            ->call('cambiarFiltroEnviados', ReporteDocente::DESTINATARIO_INDIVIDUAL)
            ->assertSet('filtroEnviados', ReporteDocente::DESTINATARIO_INDIVIDUAL)
            ->assertViewHas('enviadosFiltrados', fn (array $items): bool => array_column($items, 'id') === [$repIndividual->id])
            ->assertSee($repIndividual->mensaje)
            ->assertDontSee($repGrupal->mensaje)
            ->assertDontSee($repAdmin->mensaje)
            ->call('cambiarFiltroEnviados', ReporteDocente::DESTINATARIO_ADMINISTRACION)
            ->assertSet('filtroEnviados', ReporteDocente::DESTINATARIO_ADMINISTRACION)
            ->assertViewHas('enviadosFiltrados', fn (array $items): bool => array_column($items, 'id') === [$repAdmin->id])
            ->assertSee($repAdmin->mensaje)
            ->assertDontSee($repIndividual->mensaje)
            ->assertDontSee($repGrupal->mensaje)
            ->call('cambiarFiltroEnviados', 'todos')
            ->assertSet('filtroEnviados', 'todos')
            ->call('cambiarFiltroEnviados', 'filtro_no_valido')
            ->assertSet('filtroEnviados', 'todos')
            ->assertViewHas('enviadosFiltrados', fn (array $items): bool => count($items) === 3)
            ->call('cambiarTab', 'administracion')
            ->assertSet('tabActiva', 'administracion')
            ->assertSee('Directo a Administración')
            ->assertSee('Copia a Administración')
            ->assertSee($repAdmin->mensaje)
            ->assertSee($repGrupal->mensaje)
            ->assertDontSee($repIndividual->mensaje)
            ->call('cambiarTab', 'recibidos')
            ->assertSet('tabActiva', 'recibidos')
            ->call('cambiarTab', 'tab_inexistente')
            ->assertSet('tabActiva', 'recibidos');

        // Un reporte directo a Administración no genera notificaciones ni es visible a estudiantes (ni del mismo docente)
        $this->assertSame(0, ReporteDocenteService::contarNoLeidosParaEstudiante($this->estudianteExterno->id));
        $this->assertSame(0, ReporteDocenteService::contarTotalNotificacionesEstudiante($this->estudianteExterno->id));

        $this->actingAs($this->userEstudianteExterno);
        Livewire::test(NotificacionesReportes::class)
            ->assertSet('toasts', []);
        Livewire::withQueryParams(['tab' => 'recibidos'])
            ->test(EstudianteReportes::class)
            ->assertSet('reportesRecibidosDocentes', [])
            ->assertSee('Recibidos de Docentes (0)')
            ->assertDontSee($repAdmin->mensaje);

        // Tampoco si el otro docente envía a Administración es visible para estudiante1 (inscrito en grupoB)
        $this->actingAs($this->userDocenteB);
        Livewire::test(DocenteReportes::class)
            ->call('seleccionarDestinatarioTipo', ReporteDocente::DESTINATARIO_ADMINISTRACION)
            ->call('seleccionarNuevoTipo', ReporteDocente::TIPO_INFORME_ADMINISTRATIVO)
            ->set('nuevoMensaje', 'Informe administrativo de docente B sin destinatario estudiantil.')
            ->call('enviarReporteDocente')
            ->assertHasNoErrors();

        $this->actingAs($this->userEstudiante1);
        $recibidosEst1 = Livewire::withQueryParams(['tab' => 'recibidos'])
            ->test(EstudianteReportes::class)
            ->get('reportesRecibidosDocentes');
        $this->assertSame([$repGrupal->id, $repIndividual->id], array_column($recibidosEst1, 'id'));
    }

    public function test_validaciones_de_propiedad_y_seguridad_al_crear_reporte_docente(): void
    {
        $this->actingAs($this->userDocenteA);

        // Grupo perteneciente a otro docente (Por Grupo)
        Livewire::test(DocenteReportes::class)
            ->call('seleccionarDestinatarioTipo', ReporteDocente::DESTINATARIO_GRUPO)
            ->set('nuevoGrupoId', (string) $this->grupoB->id)
            ->set('nuevoMensaje', 'Intento de enviar reporte a un grupo de otro docente.')
            ->call('enviarReporteDocente')
            ->assertHasErrors('nuevoGrupoId');

        // Selección individual vacía -> error en nuevoEstudianteIds
        Livewire::test(DocenteReportes::class)
            ->call('seleccionarDestinatarioTipo', ReporteDocente::DESTINATARIO_INDIVIDUAL)
            ->set('nuevoEstudianteIds', [])
            ->set('nuevoMensaje', 'Intento de enviar sin seleccionar ningún estudiante.')
            ->call('enviarReporteDocente')
            ->assertHasErrors('nuevoEstudianteIds');

        // Estudiante perteneciente únicamente a un grupo de otro docente (docenteB)
        $userSoloDocenteB = User::factory()->create([
            'name' => 'Valeria Rojas',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $estudianteSoloDocenteB = Estudiante::create(['user_id' => $userSoloDocenteB->id]);
        $this->grupoB->estudiantes()->attach($estudianteSoloDocenteB->id);

        Livewire::test(DocenteReportes::class)
            ->call('seleccionarDestinatarioTipo', ReporteDocente::DESTINATARIO_INDIVIDUAL)
            ->set('nuevoEstudianteIds', [$estudianteSoloDocenteB->id])
            ->set('nuevoMensaje', 'Intento de enviar reporte individual a un estudiante de otro docente.')
            ->call('enviarReporteDocente')
            ->assertHasErrors('nuevoEstudianteIds');

        // Archivo con extensión prohibida (.exe)
        $ejecutable = UploadedFile::fake()->create('ejecutable_peligroso.exe', 80);

        Livewire::test(DocenteReportes::class)
            ->call('seleccionarDestinatarioTipo', ReporteDocente::DESTINATARIO_INDIVIDUAL)
            ->set('nuevoEstudianteIds', [$this->estudiante1->id])
            ->set('nuevoMensaje', 'Intento de adjuntar un ejecutable no permitido.')
            ->set('nuevoSoporte', $ejecutable)
            ->call('enviarReporteDocente')
            ->assertHasErrors('nuevoSoporte');

        // Mensaje vacío y mensaje corto
        Livewire::test(DocenteReportes::class)
            ->call('seleccionarDestinatarioTipo', ReporteDocente::DESTINATARIO_INDIVIDUAL)
            ->set('nuevoEstudianteIds', [$this->estudiante1->id])
            ->set('nuevoMensaje', '   ')
            ->call('enviarReporteDocente')
            ->assertHasErrors('nuevoMensaje')
            ->set('nuevoMensaje', 'Hola')
            ->call('enviarReporteDocente')
            ->assertHasErrors('nuevoMensaje');

        $this->assertDatabaseCount('reportes_docentes', 0);
        $this->assertSame([], Storage::disk('public')->files(ReporteDocenteService::CARPETA_SOPORTES));
    }

    public function test_controlador_soportes_reportes_docentes_ver_y_descargar_con_aislamiento(): void
    {
        $service = app(ReporteDocenteService::class);

        $repIndividual = $service->crearDesdeDocente($this->docenteA, [
            'destinatario_tipo' => ReporteDocente::DESTINATARIO_INDIVIDUAL,
            'grupo_id' => $this->grupoA->id,
            'estudiante_id' => $this->estudiante1->id,
            'tipo' => ReporteDocente::TIPO_ALERTA_ACADEMICA,
            'mensaje' => 'Soporte de reporte individual para estudiante 1.',
            'copia_administracion' => false,
        ], UploadedFile::fake()->createWithContent('individual_soporte.pdf', '%PDF-1.4 individual'));

        $repGrupal = $service->crearDesdeDocente($this->docenteA, [
            'destinatario_tipo' => ReporteDocente::DESTINATARIO_GRUPO,
            'grupo_id' => $this->grupoA->id,
            'tipo' => ReporteDocente::TIPO_FELICITACION,
            'mensaje' => 'Soporte de reporte grupal para Algoritmos.',
            'copia_administracion' => false,
        ], UploadedFile::fake()->createWithContent('grupal_soporte.pdf', '%PDF-1.4 grupal'));

        $repAdmin = $service->crearDesdeDocente($this->docenteA, [
            'destinatario_tipo' => ReporteDocente::DESTINATARIO_ADMINISTRACION,
            'tipo' => ReporteDocente::TIPO_INFORME_ADMINISTRATIVO,
            'mensaje' => 'Soporte reservado para Administración.',
            'copia_administracion' => true,
        ], UploadedFile::fake()->createWithContent('admin_soporte.pdf', '%PDF-1.4 admin'));

        // 1. Reporte Individual con soporte
        $verIndDoc = $this->actingAs($this->userDocenteA)
            ->get(route('docente.reportes.docente.soporte.ver', $repIndividual))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline;', (string) $verIndDoc->headers->get('Content-Disposition'));

        $descIndDoc = $this->actingAs($this->userDocenteA)
            ->get(route('docente.reportes.docente.soporte.descargar', $repIndividual))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment;', (string) $descIndDoc->headers->get('Content-Disposition'));

        $verIndEst = $this->actingAs($this->userEstudiante1)
            ->get(route('estudiante.reportes.docente.soporte.ver', $repIndividual))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline;', (string) $verIndEst->headers->get('Content-Disposition'));

        $descIndEst = $this->actingAs($this->userEstudiante1)
            ->get(route('estudiante.reportes.docente.soporte.descargar', $repIndividual))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment;', (string) $descIndEst->headers->get('Content-Disposition'));

        // Otro estudiante del mismo grupo y otro docente -> 403
        $this->actingAs($this->userEstudiante2)
            ->get(route('estudiante.reportes.docente.soporte.ver', $repIndividual))
            ->assertForbidden();
        $this->actingAs($this->userEstudiante2)
            ->get(route('estudiante.reportes.docente.soporte.descargar', $repIndividual))
            ->assertForbidden();

        $this->actingAs($this->userDocenteB)
            ->get(route('docente.reportes.docente.soporte.ver', $repIndividual))
            ->assertForbidden();
        $this->actingAs($this->userDocenteB)
            ->get(route('docente.reportes.docente.soporte.descargar', $repIndividual))
            ->assertForbidden();

        // 2. Reporte Por Grupo con soporte
        $this->actingAs($this->userDocenteA)
            ->get(route('docente.reportes.docente.soporte.ver', $repGrupal))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->userDocenteA)
            ->get(route('docente.reportes.docente.soporte.descargar', $repGrupal))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        foreach ([$this->userEstudiante1, $this->userEstudiante2] as $usuarioInscrito) {
            $this->actingAs($usuarioInscrito)
                ->get(route('estudiante.reportes.docente.soporte.ver', $repGrupal))
                ->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff');

            $this->actingAs($usuarioInscrito)
                ->get(route('estudiante.reportes.docente.soporte.descargar', $repGrupal))
                ->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff');
        }

        // Estudiante no inscrito en grupoA y otro docente -> 403
        $this->actingAs($this->userEstudianteExterno)
            ->get(route('estudiante.reportes.docente.soporte.ver', $repGrupal))
            ->assertForbidden();
        $this->actingAs($this->userEstudianteExterno)
            ->get(route('estudiante.reportes.docente.soporte.descargar', $repGrupal))
            ->assertForbidden();

        $this->actingAs($this->userDocenteB)
            ->get(route('docente.reportes.docente.soporte.ver', $repGrupal))
            ->assertForbidden();
        $this->actingAs($this->userDocenteB)
            ->get(route('docente.reportes.docente.soporte.descargar', $repGrupal))
            ->assertForbidden();

        // 3. Reporte Administración con soporte
        $this->actingAs($this->userDocenteA)
            ->get(route('docente.reportes.docente.soporte.ver', $repAdmin))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->userDocenteA)
            ->get(route('docente.reportes.docente.soporte.descargar', $repAdmin))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        foreach ([$this->userEstudiante1, $this->userEstudianteExterno] as $usuarioEstudiante) {
            $this->actingAs($usuarioEstudiante)
                ->get(route('estudiante.reportes.docente.soporte.ver', $repAdmin))
                ->assertForbidden();
            $this->actingAs($usuarioEstudiante)
                ->get(route('estudiante.reportes.docente.soporte.descargar', $repAdmin))
                ->assertForbidden();
        }

        $this->actingAs($this->userDocenteB)
            ->get(route('docente.reportes.docente.soporte.ver', $repAdmin))
            ->assertForbidden();
        $this->actingAs($this->userDocenteB)
            ->get(route('docente.reportes.docente.soporte.descargar', $repAdmin))
            ->assertForbidden();
    }

    public function test_acciones_inline_en_recibidos_de_estudiantes(): void
    {
        $this->grupoA->load('estudiantes');
        $asistenciasService = app(AsistenciasService::class);
        $asistenciasService->guardarAsistencias($this->grupoA, '2026-12-10', [
            $this->estudiante1->id => ['estado' => 'ausente', 'observacion' => null],
        ]);
        $asistenciasService->guardarAsistencias($this->grupoA, '2026-12-11', [
            $this->estudiante1->id => ['estado' => 'ausente', 'observacion' => 'Falta registrada sin excusa'],
        ]);

        $reporteService = app(ReporteEstudianteService::class);

        $repAutorizar = $reporteService->crearDesdeEstudiante($this->estudiante1, [
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'fecha_evento' => '2026-12-10',
            'mensaje' => 'Adjunto certificado médico para justificar inasistencia.',
        ], UploadedFile::fake()->create('certificado.pdf', 90, 'application/pdf'))->firstOrFail();

        $repRechazar = $reporteService->crearDesdeEstudiante($this->estudiante1, [
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'fecha_evento' => '2026-12-11',
            'mensaje' => 'Falté por diligencia personal sin soporte.',
        ])->firstOrFail();

        $repResponder = $reporteService->crearDesdeEstudiante($this->estudiante1, [
            'tipo' => ReporteEstudiante::TIPO_REVISION_NOTA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'mensaje' => 'Solicito revisión del punto 3 del parcial.',
        ])->firstOrFail();

        $this->actingAs($this->userDocenteA);

        // 1. Autorizar inasistencia en 1 clic (incluso cuando otro reporte está seleccionado al montar)
        $componente = Livewire::test(DocenteReportes::class)
            ->assertSet('reporteSeleccionadoId', $repResponder->id)
            ->call('autorizarInasistencia', $repAutorizar->id)
            ->assertHasNoErrors()
            ->assertDispatched('reportes-docente-badge-actualizado', conteo: 2);

        $repAutorizar->refresh();
        $this->assertSame(ReporteEstudiante::ESTADO_APROBADO, $repAutorizar->estado);
        $this->assertNotNull($repAutorizar->respondido_at);

        $asistenciaAutorizada = Asistencia::query()
            ->where('grupo_id', $this->grupoA->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->whereDate('fecha', '2026-12-10')
            ->firstOrFail();
        $this->assertSame('excusa', $asistenciaAutorizada->presente);
        $this->assertStringContainsString('soporte', mb_strtolower((string) $asistenciaAutorizada->observacion, 'UTF-8'));

        // 2. Acción inline rechazar con motivo obligatorio, sin alterar asistencia previa
        $componente
            ->call('abrirAccionInline', $repRechazar->id, 'rechazar')
            ->assertSet('reporteSeleccionadoId', $repRechazar->id)
            ->assertSet('modoAccionInline', 'rechazar')
            ->assertSee('Motivo del rechazo (obligatorio)')
            ->set('respuestaTexto', '   ')
            ->call('noAutorizarInasistencia', $repRechazar->id)
            ->assertHasErrors('respuestaTexto');

        $this->assertSame(ReporteEstudiante::ESTADO_EN_REVISION, $repRechazar->fresh()->estado);

        $componente
            ->set('respuestaTexto', 'No adjunta soporte válido para justificar la ausencia.')
            ->call('noAutorizarInasistencia', $repRechazar->id)
            ->assertHasNoErrors()
            ->assertSet('modoAccionInline', null)
            ->assertDispatched('reportes-docente-badge-actualizado', conteo: 1);

        $repRechazar->refresh();
        $this->assertSame(ReporteEstudiante::ESTADO_RECHAZADO, $repRechazar->estado);
        $this->assertSame('No adjunta soporte válido para justificar la ausencia.', $repRechazar->respuesta_docente);

        $asistenciaNoAutorizada = Asistencia::query()
            ->where('grupo_id', $this->grupoA->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->whereDate('fecha', '2026-12-11')
            ->firstOrFail();
        $this->assertSame('ausente', $asistenciaNoAutorizada->presente);
        $this->assertSame('Falta registrada sin excusa', $asistenciaNoAutorizada->observacion);

        // 3. Acción inline responder
        $componente
            ->call('abrirAccionInline', $repResponder->id, 'responder')
            ->assertSet('reporteSeleccionadoId', $repResponder->id)
            ->assertSet('modoAccionInline', 'responder')
            ->assertSee('Respuesta para el estudiante')
            ->set('respuestaTexto', 'Revisado el punto 3; la nota final fue verificada.')
            ->call('enviarRespuesta', 'responder', $repResponder->id)
            ->assertHasNoErrors()
            ->assertSet('modoAccionInline', null)
            ->assertDispatched('reportes-docente-badge-actualizado', conteo: 0);

        $repResponder->refresh();
        $this->assertSame(ReporteEstudiante::ESTADO_RESPONDIDO, $repResponder->estado);
        $this->assertSame('Revisado el punto 3; la nota final fue verificada.', $repResponder->respuesta_docente);
        $this->assertNotNull($repResponder->respondido_at);
    }

    public function test_recepcion_en_estudiante_badge_toast_pestana_recibidos_y_lectura_en_docente(): void
    {
        $docenteService = app(ReporteDocenteService::class);
        $estudianteService = app(ReporteEstudianteService::class);

        $repGrupal = $docenteService->crearDesdeDocente($this->docenteA, [
            'destinatario_tipo' => ReporteDocente::DESTINATARIO_GRUPO,
            'grupo_id' => $this->grupoA->id,
            'tipo' => ReporteDocente::TIPO_ALERTA_ACADEMICA,
            'mensaje' => 'Recordatorio grupal de entrega final en Algoritmos.',
            'copia_administracion' => false,
        ], UploadedFile::fake()->createWithContent('guia_alerta.pdf', '%PDF-1.4 grupal'));

        $repIndividualEst1 = $docenteService->crearDesdeDocente($this->docenteA, [
            'destinatario_tipo' => ReporteDocente::DESTINATARIO_INDIVIDUAL,
            'grupo_id' => $this->grupoA->id,
            'estudiante_id' => $this->estudiante1->id,
            'tipo' => ReporteDocente::TIPO_FELICITACION,
            'mensaje' => 'Excelente desempeño en la sustentación de Algoritmos.',
            'copia_administracion' => false,
        ], UploadedFile::fake()->createWithContent('reconocimiento_est1.pdf', '%PDF-1.4 reconocimiento'));

        $repIndividualEst2 = $docenteService->crearDesdeDocente($this->docenteA, [
            'destinatario_tipo' => ReporteDocente::DESTINATARIO_INDIVIDUAL,
            'grupo_id' => $this->grupoA->id,
            'estudiante_id' => $this->estudiante2->id,
            'tipo' => ReporteDocente::TIPO_INASISTENCIA,
            'mensaje' => 'Aviso individual de inasistencia para Mateo.',
            'copia_administracion' => false,
        ]);

        // Conteo aislado por estudiante del mismo grupo
        $this->assertSame(2, ReporteDocenteService::contarNoLeidosParaEstudiante($this->estudiante1->id));
        $this->assertSame(2, ReporteDocenteService::contarNoLeidosParaEstudiante($this->estudiante2->id));
        $this->assertSame(2, ReporteDocenteService::contarTotalNotificacionesEstudiante($this->estudiante1->id));
        $this->assertSame(2, ReporteDocenteService::contarTotalNotificacionesEstudiante($this->estudiante2->id));

        $this->actingAs($this->userEstudiante1)
            ->get(route('estudiante.dashboard'))
            ->assertOk()
            ->assertSee('x-data="{ conteo: 2 }"', false)
            ->assertSee('>2</span>', false);

        $this->actingAs($this->userEstudiante2)
            ->get(route('estudiante.dashboard'))
            ->assertOk()
            ->assertSee('x-data="{ conteo: 2 }"', false)
            ->assertSee('>2</span>', false);

        // Respuesta a un reporte del estudiante1 suma ambos orígenes en el badge (1 + 2 = 3)
        $repDeEst1 = $estudianteService->crearDesdeEstudiante($this->estudiante1, [
            'tipo' => ReporteEstudiante::TIPO_REVISION_NOTA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'mensaje' => 'Solicito revisión de la nota del quiz.',
        ])->firstOrFail();

        $estudianteService->responderDesdeDocente(
            $this->docenteA,
            $repDeEst1->id,
            'responder',
            'Se ajustó tu nota del quiz a 4.6.'
        );

        $this->assertSame(1, ReporteEstudianteService::contarRespuestasNoLeidasEstudiante($this->estudiante1->id));
        $this->assertSame(2, ReporteDocenteService::contarNoLeidosParaEstudiante($this->estudiante1->id));
        $this->assertSame(3, ReporteDocenteService::contarTotalNotificacionesEstudiante($this->estudiante1->id));
        $this->assertSame(2, ReporteDocenteService::contarTotalNotificacionesEstudiante($this->estudiante2->id));

        $this->actingAs($this->userEstudiante1)
            ->get(route('estudiante.dashboard'))
            ->assertOk()
            ->assertSee('x-data="{ conteo: 3 }"', false)
            ->assertSee('>3</span>', false)
            ->assertSeeLivewire(NotificacionesReportes::class)
            ->assertSee('Nuevo reporte de tu docente')
            ->assertSee('Respuesta a tu reporte');

        // NotificacionesReportes combina ambos orígenes y cerrarToast persiste toast_mostrado_at sin marcar leido_at
        $toastComp = Livewire::test(NotificacionesReportes::class)
            ->assertSee('Nuevo reporte de tu docente')
            ->assertSee('Respuesta a tu reporte')
            ->assertSee($repGrupal->mensaje)
            ->assertSee($repIndividualEst1->mensaje)
            ->assertSee('Se ajustó tu nota del quiz a 4.6.')
            ->assertDontSee($repIndividualEst2->mensaje);

        $this->assertCount(3, $toastComp->get('toasts'));

        $toastComp
            ->call('cerrarToast', $repGrupal->id, 'reporte_docente')
            ->assertHasNoErrors();

        $this->assertCount(2, $toastComp->get('toasts'));

        $lecturaToast = ReporteDocenteLectura::query()
            ->where('reporte_docente_id', $repGrupal->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $this->assertNotNull($lecturaToast->toast_mostrado_at);
        $this->assertNull($lecturaToast->leido_at);

        // El badge NO baja al cerrar solo el toast
        $this->assertSame(2, ReporteDocenteService::contarNoLeidosParaEstudiante($this->estudiante1->id));
        $this->assertSame(3, ReporteDocenteService::contarTotalNotificacionesEstudiante($this->estudiante1->id));

        $this->actingAs($this->userEstudiante1)
            ->get(route('estudiante.dashboard'))
            ->assertOk()
            ->assertSee('x-data="{ conteo: 3 }"', false)
            ->assertSee('>3</span>', false);

        $this->assertCount(2, Livewire::test(NotificacionesReportes::class)->get('toasts'));

        // Al entrar a Estudiante\Reportes con ?tab=recibidos ve ambos reportes, marca leido_at y despacha conteo: 0
        Livewire::withQueryParams(['tab' => 'recibidos'])
            ->test(EstudianteReportes::class)
            ->assertSet('vistaDerecha', 'recibidos')
            ->assertSee('Recibidos de Docentes (2)')
            ->assertSee($this->userDocenteA->name)
            ->assertSee('Algoritmos')
            ->assertSee('Alerta académica')
            ->assertSee('Felicitación')
            ->assertSee('Por grupo')
            ->assertSee('Individual')
            ->assertSee($repGrupal->mensaje)
            ->assertSee($repIndividualEst1->mensaje)
            ->assertSee('guia_alerta.pdf')
            ->assertSee('reconocimiento_est1.pdf')
            ->assertSee(route('estudiante.reportes.docente.soporte.ver', $repGrupal->id), false)
            ->assertSee(route('estudiante.reportes.docente.soporte.ver', $repIndividualEst1->id), false)
            ->assertDontSee($repIndividualEst2->mensaje)
            ->assertDispatched('reportes-badge-actualizado', conteo: 0)
            ->call('cambiarVistaDerecha', 'enviados')
            ->assertSet('vistaDerecha', 'enviados')
            ->assertSee('Mis Reportes Enviados')
            ->call('cambiarVistaDerecha', 'recibidos')
            ->assertSet('vistaDerecha', 'recibidos')
            ->assertSee('Recibidos de Docentes');

        $lecturaGrupal = ReporteDocenteLectura::query()
            ->where('reporte_docente_id', $repGrupal->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();
        $this->assertNotNull($lecturaGrupal->leido_at);
        $this->assertNotNull($lecturaGrupal->toast_mostrado_at);

        $lecturaIndividual = ReporteDocenteLectura::query()
            ->where('reporte_docente_id', $repIndividualEst1->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();
        $this->assertNotNull($lecturaIndividual->leido_at);
        $this->assertNotNull($lecturaIndividual->toast_mostrado_at);

        $this->assertNull(
            ReporteDocenteLectura::query()
                ->where('reporte_docente_id', $repIndividualEst2->id)
                ->where('estudiante_id', $this->estudiante1->id)
                ->first()
        );

        $this->assertSame(0, ReporteDocenteService::contarNoLeidosParaEstudiante($this->estudiante1->id));
        $this->assertSame(0, ReporteDocenteService::contarTotalNotificacionesEstudiante($this->estudiante1->id));
        $this->assertSame(2, ReporteDocenteService::contarNoLeidosParaEstudiante($this->estudiante2->id));

        $this->actingAs($this->userEstudiante1)
            ->get(route('estudiante.dashboard'))
            ->assertOk()
            ->assertSee('x-data="{ conteo: 0 }"', false);

        // En Enviados por mí del docente, el conteo de lecturas refleja lectura parcial del grupo e individual
        $this->actingAs($this->userDocenteA);

        $enviadosDocente = Livewire::test(DocenteReportes::class)
            ->call('cambiarTab', 'enviados')
            ->assertSee('Leído por el estudiante')
            ->assertSee('Pendiente de lectura')
            ->assertSee('Leído por 1 de 2')
            ->get('reportesEnviadosCargados');

        $porId = collect($enviadosDocente)->keyBy('id');
        $this->assertSame(1, $porId[$repGrupal->id]['lecturas_leidas_count']);
        $this->assertSame('Leído por 1 de 2', $porId[$repGrupal->id]['estado_lectura_texto']);
        $this->assertSame(1, $porId[$repIndividualEst1->id]['lecturas_leidas_count']);
        $this->assertSame('Leído por el estudiante', $porId[$repIndividualEst1->id]['estado_lectura_texto']);
        $this->assertSame(0, $porId[$repIndividualEst2->id]['lecturas_leidas_count']);
        $this->assertSame('Pendiente de lectura', $porId[$repIndividualEst2->id]['estado_lectura_texto']);

        // Estudiante 2 abre Recibidos mediante cambiarVistaDerecha('recibidos') y actualiza lectura a 2 de 2
        $this->actingAs($this->userEstudiante2);

        Livewire::withQueryParams([])
            ->test(EstudianteReportes::class)
            ->assertSet('vistaDerecha', 'enviados')
            ->assertDispatched('reportes-badge-actualizado', conteo: 0)
            ->call('cambiarVistaDerecha', 'recibidos')
            ->assertSet('vistaDerecha', 'recibidos')
            ->assertSee('Recibidos de Docentes (2)')
            ->assertSee($repGrupal->mensaje)
            ->assertSee($repIndividualEst2->mensaje)
            ->assertDontSee($repIndividualEst1->mensaje);

        $this->assertSame(0, ReporteDocenteService::contarNoLeidosParaEstudiante($this->estudiante2->id));

        $this->actingAs($this->userDocenteA);
        $enviadosTrasEst2 = Livewire::test(DocenteReportes::class)
            ->call('cambiarTab', 'enviados')
            ->assertSee('Leído por 2 de 2')
            ->assertDontSee('Pendiente de lectura')
            ->get('reportesEnviadosCargados');

        $porIdTrasEst2 = collect($enviadosTrasEst2)->keyBy('id');
        $this->assertSame(2, $porIdTrasEst2[$repGrupal->id]['lecturas_leidas_count']);
        $this->assertSame('Leído por 2 de 2', $porIdTrasEst2[$repGrupal->id]['estado_lectura_texto']);
        $this->assertSame(1, $porIdTrasEst2[$repIndividualEst2->id]['lecturas_leidas_count']);
        $this->assertSame('Leído por el estudiante', $porIdTrasEst2[$repIndividualEst2->id]['estado_lectura_texto']);
    }

    public function test_seleccion_individual_deduplica_estudiantes_multimateria_y_permite_multiples_destinatarios(): void
    {
        // Inscribir al estudiante1 también en grupoOtroMismoDocente (ya está en grupoA -> 2 materias del mismo docenteA)
        $this->grupoOtroMismoDocente->estudiantes()->attach($this->estudiante1->id);

        // Crear un estudiante que solo está con docenteB (no debe aparecer en las opciones de docenteA)
        $userAjenoDocenteB = User::factory()->create([
            'name' => 'Camila Torres',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $estAjenoDocenteB = Estudiante::create(['user_id' => $userAjenoDocenteB->id]);
        $this->grupoB->estudiantes()->attach($estAjenoDocenteB->id);

        $this->actingAs($this->userDocenteA);

        $componente = Livewire::test(DocenteReportes::class)
            ->assertSet('destinatarioTipo', ReporteDocente::DESTINATARIO_INDIVIDUAL)
            ->assertSee('Seleccionar estudiantes')
            ->assertSee($this->userEstudiante1->name)
            ->assertSee($this->userEstudiante2->name)
            ->assertSee($this->userEstudianteExterno->name)
            ->assertDontSee('Camila Torres');

        // estudiante1 está en 2 materias del docenteA, pero aparece UNA SOLA VEZ (total 3 alumnos únicos del docenteA)
        $opciones = $componente->get('estudiantesOpciones');
        $this->assertCount(3, $opciones);
        $this->assertEqualsCanonicalizing(
            [$this->estudiante1->id, $this->estudiante2->id, $this->estudianteExterno->id],
            array_column($opciones, 'id')
        );

        // Enviar a ambos estudiantes individuales en un solo envío con soporte compartido
        $soporte = UploadedFile::fake()->createWithContent('seguimiento_multi.pdf', '%PDF-1.4 multi');

        $componente
            ->set('nuevoEstudianteIds', [$this->estudiante1->id, $this->estudiante2->id])
            ->call('seleccionarNuevoTipo', ReporteDocente::TIPO_ALERTA_ACADEMICA)
            ->set('nuevoMensaje', 'Recordatorio individual para agendar tutoría de refuerzo esta semana.')
            ->set('nuevoSoporte', $soporte)
            ->call('enviarReporteDocente')
            ->assertHasNoErrors()
            ->assertSet('nuevoEstudianteIds', []);

        $creados = ReporteDocente::query()->orderBy('id')->get();
        $this->assertCount(2, $creados);

        $repEst1 = $creados->firstWhere('estudiante_id', $this->estudiante1->id);
        $repEst2 = $creados->firstWhere('estudiante_id', $this->estudiante2->id);

        $this->assertNotNull($repEst1);
        $this->assertNotNull($repEst2);
        // estudiante1 tiene 2 grupos con docenteA -> grupo_id es null; estudiante2 tiene solo grupoA -> grupoA->id
        $this->assertNull($repEst1->grupo_id);
        $this->assertSame($this->grupoA->id, $repEst2->grupo_id);
        $this->assertSame($repEst1->soporte_ruta, $repEst2->soporte_ruta);
        $this->assertCount(1, Storage::disk('public')->files(ReporteDocenteService::CARPETA_SOPORTES));

        // estudiante1 recibe notificación, toast, reporte en Recibidos y puede ver/descargar soporte aunque grupo_id sea null
        $this->assertSame(1, ReporteDocenteService::contarNoLeidosParaEstudiante($this->estudiante1->id));

        $this->actingAs($this->userEstudiante1)
            ->get(route('estudiante.reportes.docente.soporte.ver', $repEst1))
            ->assertOk();

        $this->actingAs($this->userEstudiante1);
        Livewire::withQueryParams(['tab' => 'recibidos'])
            ->test(EstudianteReportes::class)
            ->assertSee('Recibidos de Docentes (1)')
            ->assertSee($repEst1->mensaje)
            ->assertSee('seguimiento_multi.pdf');
    }

    public function test_envio_por_grupo_todos_crea_reporte_unico_sin_duplicados_aislado_y_con_lectura(): void
    {
        // estudiante1 cursa 2 grupos con docenteA (grupoA y grupoOtroMismoDocente).
        // docenteA tiene 3 estudiantes únicos: estudiante1, estudiante2 y estudianteExterno.
        $this->grupoOtroMismoDocente->estudiantes()->attach($this->estudiante1->id);

        // Estudiante inscrito únicamente con docenteB (no debe ver reportes de docenteA)
        $userSoloDocenteB = User::factory()->create([
            'name' => 'Valeria Rojas',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $estSoloDocenteB = Estudiante::create(['user_id' => $userSoloDocenteB->id]);
        $this->grupoB->estudiantes()->attach($estSoloDocenteB->id);

        $this->actingAs($this->userDocenteA);

        $soporteTodos = UploadedFile::fake()->createWithContent(
            'cronograma_general.pdf',
            '%PDF-1.4 todos los grupos'
        );

        $componente = Livewire::test(DocenteReportes::class)
            ->call('seleccionarDestinatarioTipo', ReporteDocente::DESTINATARIO_GRUPO)
            ->assertSet('destinatarioTipo', ReporteDocente::DESTINATARIO_GRUPO)
            // seleccionarDestinatarioTipo permanece restringido a las 3 pestañas UI
            ->call('seleccionarDestinatarioTipo', ReporteDocente::DESTINATARIO_TODOS_GRUPOS)
            ->assertSet('destinatarioTipo', ReporteDocente::DESTINATARIO_GRUPO)
            ->set('nuevoGrupoId', 'todos')
            ->call('seleccionarNuevoTipo', ReporteDocente::TIPO_ALERTA_ACADEMICA)
            ->set('nuevoMensaje', 'Aviso general para todos los grupos sobre el cronograma final.')
            ->set('nuevoSoporte', $soporteTodos)
            ->set('enviarCopiaAdministracion', false)
            ->call('enviarReporteDocente')
            ->assertHasNoErrors()
            ->assertSee('Reporte enviado correctamente a todos tus grupos.');

        $this->assertDatabaseCount('reportes_docentes', 1);

        $repTodos = ReporteDocente::query()->firstOrFail();
        $this->assertSame($this->docenteA->id, $repTodos->docente_id);
        $this->assertSame(ReporteDocente::DESTINATARIO_TODOS_GRUPOS, $repTodos->destinatario_tipo);
        $this->assertNull($repTodos->grupo_id);
        $this->assertNull($repTodos->estudiante_id);
        $this->assertFalse($repTodos->copia_administracion);
        $this->assertSame('Todos los grupos', $repTodos->etiquetaDestinatario());
        Storage::disk('public')->assertExists((string) $repTodos->soporte_ruta);

        // En Enviados por mí aparece bajo Todos y Por Grupo, con subtítulo y conteo de lectura
        $componente
            ->call('cambiarTab', 'enviados')
            ->assertSee('Enviados por mí (1)')
            ->assertSee('Todos (1)')
            ->assertSee('Por Grupo (1)')
            ->assertSee('Individual (0)')
            ->assertSee('Administración (0)')
            ->assertSee('Todos los grupos')
            ->assertSee('2 grupos · 3 estudiantes')
            ->assertSee('Leído por 0 de 3')
            ->call('cambiarFiltroEnviados', ReporteDocente::DESTINATARIO_GRUPO)
            ->assertViewHas('enviadosFiltrados', fn (array $items): bool => array_column($items, 'id') === [$repTodos->id])
            ->assertSee($repTodos->mensaje)
            ->call('cambiarFiltroEnviados', ReporteDocente::DESTINATARIO_INDIVIDUAL)
            ->assertViewHas('enviadosFiltrados', fn (array $items): bool => $items === [])
            ->assertDontSee($repTodos->mensaje);

        // estudiante1 (en 2 grupos del docenteA) recibe exactamente 1 reporte, badge +1, toast y soporte 200
        $this->assertSame(1, ReporteDocenteService::contarNoLeidosParaEstudiante($this->estudiante1->id));
        $this->assertSame(1, ReporteDocenteService::contarTotalNotificacionesEstudiante($this->estudiante1->id));

        $this->actingAs($this->userEstudiante1)
            ->get(route('estudiante.dashboard'))
            ->assertOk()
            ->assertSee('x-data="{ conteo: 1 }"', false)
            ->assertSee('>1</span>', false)
            ->assertSee('Nuevo reporte de tu docente')
            ->assertSee('Todos los grupos');

        $toastComp = Livewire::test(NotificacionesReportes::class)
            ->assertSee('Nuevo reporte de tu docente')
            ->assertSee('Todos los grupos')
            ->assertSee($repTodos->mensaje);

        $this->assertCount(1, $toastComp->get('toasts'));

        $this->actingAs($this->userEstudiante1)
            ->get(route('estudiante.reportes.docente.soporte.ver', $repTodos))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($this->userEstudiante1)
            ->get(route('estudiante.reportes.docente.soporte.descargar', $repTodos))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $recibidosEst1 = Livewire::withQueryParams(['tab' => 'recibidos'])
            ->test(EstudianteReportes::class)
            ->assertSee('Recibidos de Docentes (1)')
            ->assertSee('Todos los grupos')
            ->assertSee($repTodos->mensaje)
            ->assertDispatched('reportes-badge-actualizado', conteo: 0)
            ->get('reportesRecibidosDocentes');

        $this->assertCount(1, $recibidosEst1);
        $this->assertSame([$repTodos->id], array_column($recibidosEst1, 'id'));
        $this->assertSame('Todos los grupos', $recibidosEst1[0]['grupo_label']);
        $this->assertSame(0, ReporteDocenteService::contarNoLeidosParaEstudiante($this->estudiante1->id));

        // Estudiante de otro docente no lo ve y recibe 403 al consultar el soporte
        $this->assertSame(0, ReporteDocenteService::contarNoLeidosParaEstudiante($estSoloDocenteB->id));

        $this->actingAs($userSoloDocenteB);
        Livewire::test(NotificacionesReportes::class)
            ->assertSet('toasts', []);

        Livewire::withQueryParams(['tab' => 'recibidos'])
            ->test(EstudianteReportes::class)
            ->assertSet('reportesRecibidosDocentes', [])
            ->assertSee('Recibidos de Docentes (0)')
            ->assertDontSee($repTodos->mensaje);

        $this->actingAs($userSoloDocenteB)
            ->get(route('estudiante.reportes.docente.soporte.ver', $repTodos))
            ->assertForbidden();

        $this->actingAs($userSoloDocenteB)
            ->get(route('estudiante.reportes.docente.soporte.descargar', $repTodos))
            ->assertForbidden();

        // Al leerlo estudiante1, el contador en Enviados por mí del docente sube a "Leído por 1 de 3"
        $this->actingAs($this->userDocenteA);

        $enviadosDocente = Livewire::test(DocenteReportes::class)
            ->call('cambiarTab', 'enviados')
            ->assertSee('Leído por 1 de 3')
            ->get('reportesEnviadosCargados');

        $this->assertSame(1, $enviadosDocente[0]['lecturas_leidas_count']);
        $this->assertSame('Leído por 1 de 3', $enviadosDocente[0]['estado_lectura_texto']);

        // También soporta enviar a "todos" con copia a Administración
        Livewire::test(DocenteReportes::class)
            ->call('seleccionarDestinatarioTipo', ReporteDocente::DESTINATARIO_GRUPO)
            ->set('nuevoGrupoId', 'todos')
            ->call('seleccionarNuevoTipo', ReporteDocente::TIPO_FELICITACION)
            ->set('nuevoMensaje', 'Felicitación general con copia a coordinación académica.')
            ->set('enviarCopiaAdministracion', true)
            ->call('enviarReporteDocente')
            ->assertHasNoErrors()
            ->assertSee('Reporte enviado correctamente a todos tus grupos con copia a Administración.')
            ->call('cambiarTab', 'enviados')
            ->assertSee('Enviados por mí (2)')
            ->assertSee('Por Grupo (2)')
            ->call('cambiarTab', 'administracion')
            ->assertSee('Administración (1)')
            ->assertSee('Copia a Administración')
            ->assertSee('Destinatario original (Todos los grupos):')
            ->assertSee('Felicitación general con copia a coordinación académica.');

        $this->assertDatabaseCount('reportes_docentes', 2);

        $repConCopia = ReporteDocente::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame(ReporteDocente::DESTINATARIO_TODOS_GRUPOS, $repConCopia->destinatario_tipo);
        $this->assertNull($repConCopia->grupo_id);
        $this->assertTrue($repConCopia->copia_administracion);

        // Docente sin grupos recibe error de validación al intentar enviar a "todos"
        $userDocenteSinGrupos = User::factory()->create([
            'name' => 'Prof. Sin Grupos',
            'role_id' => $this->rolDocente->id,
        ]);
        Docente::create(['user_id' => $userDocenteSinGrupos->id]);

        $this->actingAs($userDocenteSinGrupos);

        Livewire::test(DocenteReportes::class)
            ->call('seleccionarDestinatarioTipo', ReporteDocente::DESTINATARIO_GRUPO)
            ->assertSee('No tienes grupos creados')
            ->set('nuevoGrupoId', 'todos')
            ->set('nuevoMensaje', 'Intento de envío sin tener grupos creados.')
            ->call('enviarReporteDocente')
            ->assertHasErrors('nuevoGrupoId');

        $this->assertDatabaseCount('reportes_docentes', 2);
    }

    public function test_paginacion_ver_mas_en_individual_y_tarjeta_todos_en_por_grupo(): void
    {
        // estudiante1 en 2 grupos de docenteA + 9 estudiantes adicionales => 12 estudiantes únicos
        $this->grupoOtroMismoDocente->estudiantes()->attach($this->estudiante1->id);

        for ($i = 1; $i <= 9; $i++) {
            $user = User::factory()->create([
                'name' => sprintf('Estudiante Extra %02d', $i),
                'role_id' => $this->rolEstudiante->id,
            ]);
            $est = Estudiante::create(['user_id' => $user->id]);
            $this->grupoA->estudiantes()->attach($est->id);
        }

        $this->actingAs($this->userDocenteA);

        $componente = Livewire::test(DocenteReportes::class)
            ->assertSet('destinatarioTipo', ReporteDocente::DESTINATARIO_INDIVIDUAL);

        $opciones = $componente->get('estudiantesOpciones');
        $this->assertCount(12, $opciones);

        $componente
            ->assertSee('de 12 seleccionados')
            ->assertSee('limite: 5', false)
            ->assertSee('Ver más')
            ->assertSee('limite += 5', false)
            ->assertSee('Ver menos')
            ->assertSee('No se encontraron estudiantes con ese criterio.')
            ->assertSee('esVisible(0)', false)
            ->assertSee('esVisible(11)', false)
            ->call('seleccionarDestinatarioTipo', ReporteDocente::DESTINATARIO_GRUPO)
            ->assertSee('value="todos"', false)
            ->assertSee('Todos')
            ->assertSee('Enviar a todos tus grupos (2 grupos · 12 estudiantes)')
            ->assertSee('Algoritmos (1 - 2026)')
            ->assertSee('Compiladores (2 - 2026)')
            ->assertSee('est.')
            ->assertDontSee('id="docente-nuevo-grupo"', false);
    }
}
