<?php

namespace Tests\Feature;

use App\Livewire\Docente\Reportes as DocenteReportes;
use App\Livewire\Estudiante\Reportes as EstudianteReportes;
use App\Livewire\Reportes\NotificacionesReportes;
use App\Models\Asistencia;
use App\Models\ConfiguracionInasistencia;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\ReporteEstudiante;
use App\Models\Role;
use App\Models\User;
use App\Services\AsistenciasService;
use App\Services\ConfiguracionInasistenciasService;
use App\Services\ReporteEstudianteService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class ReportesEstudiantesTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $userDocenteA;

    private Docente $docenteA;

    private User $userDocenteB;

    private Docente $docenteB;

    private User $userEstudiante;

    private Estudiante $estudiante;

    private User $otroUserEstudiante;

    private Estudiante $otroEstudiante;

    private Grupo $grupoA;

    private Grupo $grupoB;

    private Grupo $grupoOtroMismoDocente;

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
        $this->docenteA = Docente::create([
            'user_id' => $this->userDocenteA->id,
        ]);

        $this->userDocenteB = User::factory()->create([
            'name' => 'Prof. Carlos Ruiz',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create([
            'user_id' => $this->userDocenteB->id,
        ]);

        $this->userEstudiante = User::factory()->create([
            'name' => 'Sofía Díaz',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante = Estudiante::create([
            'user_id' => $this->userEstudiante->id,
        ]);

        $this->otroUserEstudiante = User::factory()->create([
            'name' => 'Andrés Mejía',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->otroEstudiante = Estudiante::create([
            'user_id' => $this->otroUserEstudiante->id,
        ]);

        $this->grupoA = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Algoritmos'])->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 1,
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

        $this->grupoOtroMismoDocente = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Compiladores'])->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-08-01',
        ]);

        $this->grupoA->estudiantes()->attach($this->estudiante->id);
        $this->grupoB->estudiantes()->attach($this->estudiante->id);
        $this->grupoOtroMismoDocente->estudiantes()->attach($this->otroEstudiante->id);
    }

    public function test_control_de_acceso_layout_estudiante_y_badge_en_layout_docente(): void
    {
        $this->get(route('estudiante.reportes'))
            ->assertRedirect(route('login'));

        $this->get(route('docente.reportes'))
            ->assertRedirect(route('login'));

        $this->actingAs($this->userEstudiante)
            ->get(route('docente.reportes'))
            ->assertForbidden();

        $this->actingAs($this->userDocenteA)
            ->get(route('estudiante.reportes'))
            ->assertForbidden();

        $estudianteSinPerfil = User::factory()->create([
            'name' => 'Estudiante Sin Perfil',
            'role_id' => $this->rolEstudiante->id,
        ]);

        $this->actingAs($estudianteSinPerfil)
            ->get(route('estudiante.reportes'))
            ->assertForbidden();

        $docenteSinPerfil = User::factory()->create([
            'name' => 'Docente Sin Perfil',
            'role_id' => $this->rolDocente->id,
        ]);

        $this->actingAs($docenteSinPerfil)
            ->get(route('docente.reportes'))
            ->assertForbidden();

        $respuestaEstudiante = $this->actingAs($this->userEstudiante)
            ->get(route('estudiante.reportes'))
            ->assertOk();

        $respuestaEstudiante
            ->assertSee('Reportes y Justificaciones')
            ->assertSee($this->userEstudiante->name)
            ->assertSee('Estudiante')
            ->assertSee('id="btn-menu-configuracion-estudiante"', false)
            ->assertSee('Mi Perfil')
            ->assertSee(route('profile.edit'), false)
            ->assertSee('Cerrar sesión')
            ->assertSee(route('logout'), false)
            ->assertSee('Reportes')
            ->assertSee(route('estudiante.reportes'), false);

        $this->actingAs($this->userDocenteA)
            ->get(route('docente.dashboard'))
            ->assertOk()
            ->assertSee('x-data="{ conteo: 0 }"', false);

        $this->actingAs($this->userEstudiante);

        Livewire::test(EstudianteReportes::class)
            ->call('seleccionarTipo', ReporteEstudiante::TIPO_INASISTENCIA)
            ->set('docenteId', (string) $this->docenteA->id)
            ->set('enviarATodos', false)
            ->set('fechaEvento', '2026-12-10')
            ->set('mensaje', 'No podré asistir por cita médica programada.')
            ->call('enviarReporte')
            ->assertHasNoErrors();

        $this->assertSame(1, ReporteEstudianteService::contarPendientesDocente($this->docenteA->id));

        $dashboardDocente = $this->actingAs($this->userDocenteA)
            ->get(route('docente.dashboard'))
            ->assertOk();

        $dashboardDocente
            ->assertSee(route('docente.reportes'), false)
            ->assertSee('x-data="{ conteo: 1 }"', false)
            ->assertSee('>1</span>', false);

        $bandejaDocente = $this->actingAs($this->userDocenteA)
            ->get(route('docente.reportes'))
            ->assertOk();

        $bandejaDocente
            ->assertSee('Centro de Reportes')
            ->assertSee('Recibidos de Estudiantes (1)')
            ->assertSee('x-data="{ conteo: 1 }"', false)
            ->assertSee('>1</span>', false);

        $this->actingAs($this->userDocenteB)
            ->get(route('docente.dashboard'))
            ->assertOk()
            ->assertSee('x-data="{ conteo: 0 }"', false);
    }

    public function test_creacion_de_reporte_individual_con_soporte_y_rechazo_de_invalidos(): void
    {
        $this->actingAs($this->userEstudiante);

        $pdf = UploadedFile::fake()->create('incapacidad_medica.pdf', 120, 'application/pdf');

        Livewire::test(EstudianteReportes::class)
            ->call('seleccionarTipo', ReporteEstudiante::TIPO_INASISTENCIA)
            ->set('docenteId', (string) $this->docenteA->id)
            ->set('enviarATodos', false)
            ->set('fechaEvento', '2026-12-10')
            ->set('mensaje', 'Adjunto incapacidad médica de 48 horas por urgencia.')
            ->set('soporte', $pdf)
            ->call('enviarReporte')
            ->assertHasNoErrors()
            ->assertSee('Mis Reportes Enviados')
            ->assertSee('Inasistencia · Prof. Laura Gómez')
            ->assertSee('Algoritmos')
            ->assertSee('Adjunto incapacidad médica de 48 horas por urgencia.')
            ->assertSee('incapacidad_medica.pdf')
            ->assertSee('En revisión')
            ->assertSee('Todos (1)')
            ->assertSee('En revisión (1)');

        $reporte = ReporteEstudiante::query()->firstOrFail();

        $this->assertSame($this->estudiante->id, $reporte->estudiante_id);
        $this->assertSame($this->docenteA->id, $reporte->docente_id);
        $this->assertSame($this->grupoA->id, $reporte->grupo_id);
        $this->assertFalse($reporte->enviado_a_todos);
        $this->assertNull($reporte->lote_uuid);
        $this->assertSame(ReporteEstudiante::TIPO_INASISTENCIA, $reporte->tipo);
        $this->assertSame('2026-12-10', $reporte->fecha_evento?->format('Y-m-d'));
        $this->assertSame('incapacidad_medica.pdf', $reporte->soporte_nombre);
        $this->assertSame('pdf', $reporte->soporte_extension);
        $this->assertSame(120 * 1024, $reporte->soporte_tamano);
        $this->assertSame(ReporteEstudiante::ESTADO_EN_REVISION, $reporte->estado);
        $this->assertNotNull($reporte->soporte_ruta);
        Storage::disk('public')->assertExists((string) $reporte->soporte_ruta);

        // Rechazo de archivo con extensión .exe
        $ejecutable = UploadedFile::fake()->create('archivo_malicioso.exe', 80);

        Livewire::test(EstudianteReportes::class)
            ->call('seleccionarTipo', ReporteEstudiante::TIPO_INASISTENCIA)
            ->set('docenteId', (string) $this->docenteA->id)
            ->set('fechaEvento', '2026-12-11')
            ->set('mensaje', 'Intento de adjuntar un archivo no permitido.')
            ->set('soporte', $ejecutable)
            ->call('enviarReporte')
            ->assertHasErrors('soporte');

        $this->assertDatabaseCount('reportes_estudiantes', 1);

        // Rechazo de docente con el que el estudiante no tiene materias inscritas
        $userDocenteSinClase = User::factory()->create([
            'name' => 'Prof. Externo',
            'role_id' => $this->rolDocente->id,
        ]);
        $docenteSinClase = Docente::create([
            'user_id' => $userDocenteSinClase->id,
            'area' => 'Física',
        ]);

        Livewire::test(EstudianteReportes::class)
            ->call('seleccionarTipo', ReporteEstudiante::TIPO_INASISTENCIA)
            ->set('docenteId', (string) $docenteSinClase->id)
            ->set('enviarATodos', false)
            ->set('fechaEvento', '2026-12-11')
            ->set('mensaje', 'Intento de enviar a un docente con el que no tengo materias.')
            ->call('enviarReporte')
            ->assertHasErrors('docenteId');

        $this->assertDatabaseCount('reportes_estudiantes', 1);
    }

    public function test_envio_a_todos_mis_docentes_crea_lote_compartido_con_aislamiento(): void
    {
        $this->actingAs($this->userEstudiante);

        $soporte = UploadedFile::fake()->create('soporte_lote.pdf', 90, 'application/pdf');

        Livewire::test(EstudianteReportes::class)
            ->call('seleccionarTipo', ReporteEstudiante::TIPO_INASISTENCIA)
            ->set('enviarATodos', true)
            ->set('fechaEvento', '2026-12-11')
            ->set('mensaje', 'No podré asistir hoy a ninguna clase por calamidad doméstica.')
            ->set('soporte', $soporte)
            ->call('enviarReporte')
            ->assertHasNoErrors()
            ->assertSee('Inasistencia · Todos los docentes')
            ->assertSee('Reportes enviados correctamente a todos tus docentes.');

        $reportes = ReporteEstudiante::query()->orderBy('id')->get();
        $this->assertCount(2, $reportes);

        $reporteDocA = $reportes->firstWhere('docente_id', $this->docenteA->id);
        $reporteDocB = $reportes->firstWhere('docente_id', $this->docenteB->id);

        $this->assertNotNull($reporteDocA);
        $this->assertNotNull($reporteDocB);
        $this->assertSame($this->grupoA->id, $reporteDocA->grupo_id);
        $this->assertSame($this->grupoB->id, $reporteDocB->grupo_id);
        $this->assertTrue($reporteDocA->enviado_a_todos);
        $this->assertTrue($reporteDocB->enviado_a_todos);
        $this->assertNotNull($reporteDocA->lote_uuid);
        $this->assertSame($reporteDocA->lote_uuid, $reporteDocB->lote_uuid);
        $this->assertSame($reporteDocA->soporte_ruta, $reporteDocB->soporte_ruta);
        Storage::disk('public')->assertExists((string) $reporteDocA->soporte_ruta);
        $this->assertCount(1, Storage::disk('public')->files(ReporteEstudianteService::CARPETA_SOPORTES));

        $this->actingAs($this->userDocenteA);
        $compDocA = Livewire::test(DocenteReportes::class)
            ->assertSee('Algoritmos')
            ->assertSee('Enviado a todos')
            ->assertDontSee('Bases de Datos');
        $cargadosA = $compDocA->get('reportesCargados');
        $this->assertCount(1, $cargadosA);
        $this->assertSame($reporteDocA->id, $cargadosA[0]['id']);

        $this->actingAs($this->userDocenteB);
        $compDocB = Livewire::test(DocenteReportes::class)
            ->assertSee('Bases de Datos')
            ->assertSee('Enviado a todos')
            ->assertDontSee('Algoritmos');
        $cargadosB = $compDocB->get('reportesCargados');
        $this->assertCount(1, $cargadosB);
        $this->assertSame($reporteDocB->id, $cargadosB[0]['id']);
    }

    public function test_controlador_de_soportes_ver_y_descargar_con_aislamiento_estricto(): void
    {
        $this->actingAs($this->userEstudiante);

        $soporte = UploadedFile::fake()->createWithContent('incapacidad_oficial.pdf', '%PDF-1.4 contenido valido');

        Livewire::test(EstudianteReportes::class)
            ->call('seleccionarTipo', ReporteEstudiante::TIPO_INASISTENCIA)
            ->set('docenteId', (string) $this->docenteA->id)
            ->set('fechaEvento', '2026-12-12')
            ->set('mensaje', 'Envío de soporte para verificación del controlador.')
            ->set('soporte', $soporte)
            ->call('enviarReporte')
            ->assertHasNoErrors();

        $reporte = ReporteEstudiante::query()->firstOrFail();

        // Estudiante dueño
        $verEst = $this->actingAs($this->userEstudiante)
            ->get(route('estudiante.reportes.soporte.ver', $reporte));
        $verEst->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline;', (string) $verEst->headers->get('Content-Disposition'));

        $descEst = $this->actingAs($this->userEstudiante)
            ->get(route('estudiante.reportes.soporte.descargar', $reporte));
        $descEst->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment;', (string) $descEst->headers->get('Content-Disposition'));

        // Docente destinatario
        $verDoc = $this->actingAs($this->userDocenteA)
            ->get(route('docente.reportes.soporte.ver', $reporte));
        $verDoc->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline;', (string) $verDoc->headers->get('Content-Disposition'));

        $descDoc = $this->actingAs($this->userDocenteA)
            ->get(route('docente.reportes.soporte.descargar', $reporte));
        $descDoc->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment;', (string) $descDoc->headers->get('Content-Disposition'));

        // Otro estudiante ajeno -> 403
        $this->actingAs($this->otroUserEstudiante)
            ->get(route('estudiante.reportes.soporte.ver', $reporte))
            ->assertForbidden();

        $this->actingAs($this->otroUserEstudiante)
            ->get(route('estudiante.reportes.soporte.descargar', $reporte))
            ->assertForbidden();

        // Otro docente ajeno -> 403
        $this->actingAs($this->userDocenteB)
            ->get(route('docente.reportes.soporte.ver', $reporte))
            ->assertForbidden();

        $this->actingAs($this->userDocenteB)
            ->get(route('docente.reportes.soporte.descargar', $reporte))
            ->assertForbidden();
    }

    public function test_flujo_docente_autorizar_no_autorizar_enviar_respuesta_asistencia_y_aislamiento(): void
    {
        $this->grupoA->load('estudiantes');
        $asistenciasService = app(AsistenciasService::class);
        $asistenciasService->guardarAsistencias($this->grupoA, '2026-12-10', [
            $this->estudiante->id => ['estado' => 'ausente', 'observacion' => null],
        ]);

        $reporteService = app(ReporteEstudianteService::class);

        $soporte = UploadedFile::fake()->create('incapacidad_soporte.pdf', 100, 'application/pdf');
        $reporteInasistenciaAprobar = $reporteService->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'fecha_evento' => '2026-12-10',
            'mensaje' => 'Adjunto incapacidad médica de la EPS.',
        ], $soporte)->firstOrFail();

        $reporteInasistenciaRechazar = $reporteService->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'fecha_evento' => '2026-12-12',
            'mensaje' => 'Falté por un trámite personal sin soporte.',
        ])->firstOrFail();

        $reporteRevisionNota = $reporteService->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_REVISION_NOTA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'mensaje' => 'Solicito revisar la nota del punto 2 del parcial.',
        ])->firstOrFail();

        $this->actingAs($this->userDocenteA);

        $componenteDocente = Livewire::test(DocenteReportes::class)
            ->call('seleccionarReporte', $reporteInasistenciaAprobar->id)
            ->set('respuestaTexto', 'Incapacidad médica verificada, queda justificada la falta.')
            ->call('autorizarInasistencia')
            ->assertHasNoErrors()
            ->assertDispatched('reportes-docente-badge-actualizado', conteo: 2);

        $reporteInasistenciaAprobar->refresh();
        $this->assertSame(ReporteEstudiante::ESTADO_APROBADO, $reporteInasistenciaAprobar->estado);
        $this->assertSame('Incapacidad médica verificada, queda justificada la falta.', $reporteInasistenciaAprobar->respuesta_docente);
        $this->assertNotNull($reporteInasistenciaAprobar->respondido_at);

        $asistenciaActualizada = Asistencia::query()
            ->where('grupo_id', $this->grupoA->id)
            ->where('estudiante_id', $this->estudiante->id)
            ->whereDate('fecha', '2026-12-10')
            ->firstOrFail();

        $this->assertSame('excusa', $asistenciaActualizada->presente);
        $this->assertStringContainsString('soporte', mb_strtolower((string) $asistenciaActualizada->observacion, 'UTF-8'));

        $resumenAsistencias = app(ConfiguracionInasistenciasService::class)
            ->cargarResumenAsistenciasDocente($this->docenteA);
        $filaEstudiante = collect($resumenAsistencias['estudiantes'])
            ->first(fn (array $fila): bool => $fila['grupo_id'] === $this->grupoA->id
                && $fila['estudiante_id'] === $this->estudiante->id);

        $this->assertNotNull($filaEstudiante);
        $this->assertSame(0, $filaEstudiante['ausentes']);
        $this->assertSame(1, $filaEstudiante['excusas_con_soporte']);
        $this->assertSame(
            0.0,
            ConfiguracionInasistenciasService::calcularFaltasDesdeConteos(
                $filaEstudiante['ausentes'],
                $filaEstudiante['excusas_con_soporte'],
                $filaEstudiante['excusas_sin_soporte'],
                ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA
            )
        );

        // Registrar ausencia previa el 2026-12-12 y comprobar que noAutorizarInasistencia no la sobrescribe
        $asistenciasService->guardarAsistencias($this->grupoA, '2026-12-12', [
            $this->estudiante->id => ['estado' => 'ausente', 'observacion' => 'Falta registrada en clase'],
        ]);

        $componenteDocente
            ->call('seleccionarReporte', $reporteInasistenciaRechazar->id)
            ->set('respuestaTexto', '   ')
            ->call('noAutorizarInasistencia')
            ->assertHasErrors('respuestaTexto');

        $this->assertSame(
            ReporteEstudiante::ESTADO_EN_REVISION,
            $reporteInasistenciaRechazar->fresh()->estado
        );

        $componenteDocente
            ->set('respuestaTexto', 'No se adjunta soporte válido para justificar la ausencia.')
            ->call('noAutorizarInasistencia')
            ->assertHasNoErrors()
            ->assertDispatched('reportes-docente-badge-actualizado', conteo: 1);

        $reporteInasistenciaRechazar->refresh();
        $this->assertSame(ReporteEstudiante::ESTADO_RECHAZADO, $reporteInasistenciaRechazar->estado);
        $this->assertSame(
            'No se adjunta soporte válido para justificar la ausencia.',
            $reporteInasistenciaRechazar->respuesta_docente
        );

        $asistenciaNoAutorizada = Asistencia::query()
            ->where('grupo_id', $this->grupoA->id)
            ->where('estudiante_id', $this->estudiante->id)
            ->whereDate('fecha', '2026-12-12')
            ->firstOrFail();

        $this->assertSame('ausente', $asistenciaNoAutorizada->presente);
        $this->assertSame('Falta registrada en clase', $asistenciaNoAutorizada->observacion);

        // Reporte de revisión de nota -> enviarRespuesta cambia a respondido
        $componenteDocente
            ->call('seleccionarReporte', $reporteRevisionNota->id)
            ->set('respuestaTexto', 'Revisado el punto 2; la calificación registrada corresponde.')
            ->call('enviarRespuesta')
            ->assertHasNoErrors()
            ->assertDispatched('reportes-docente-badge-actualizado', conteo: 0);

        $reporteRevisionNota->refresh();
        $this->assertSame(ReporteEstudiante::ESTADO_RESPONDIDO, $reporteRevisionNota->estado);
        $this->assertSame(
            'Revisado el punto 2; la calificación registrada corresponde.',
            $reporteRevisionNota->respuesta_docente
        );

        // Docente ajeno no puede seleccionar ni responder reporte de otro docente
        $this->actingAs($this->userDocenteB);

        Livewire::test(DocenteReportes::class)
            ->assertSet('reportesCargados', [])
            ->assertSet('reporteSeleccionadoId', null)
            ->call('seleccionarReporte', $reporteInasistenciaAprobar->id)
            ->assertHasErrors('reporte')
            ->assertSet('reporteSeleccionadoId', null)
            ->set('respuestaTexto', 'Intento no autorizado')
            ->call('autorizarInasistencia')
            ->assertHasErrors('decision')
            ->call('enviarRespuesta')
            ->assertHasErrors('decision');

        try {
            $reporteService->marcarLeidoPorDocente($this->docenteB, $reporteInasistenciaAprobar->id);
            $this->fail('Debió lanzar ModelNotFoundException al intentar leer un reporte ajeno.');
        } catch (ModelNotFoundException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(ModelNotFoundException::class);
        $reporteService->responderDesdeDocente($this->docenteB, $reporteRevisionNota->id, 'responder', 'Ajeno');
    }

    public function test_notificaciones_al_estudiante_toast_badge_y_limpieza_al_leer(): void
    {
        $reporteService = app(ReporteEstudianteService::class);

        $reporte = $reporteService->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_REVISION_NOTA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'mensaje' => 'Solicito revisión de la nota del quiz.',
        ])->firstOrFail();

        $this->actingAs($this->userDocenteA);

        Livewire::test(DocenteReportes::class)
            ->call('seleccionarReporte', $reporte->id)
            ->set('respuestaTexto', 'Revisado, tu nota fue corregida a 4.5.')
            ->call('enviarRespuesta')
            ->assertHasNoErrors();

        $this->assertSame(1, ReporteEstudianteService::contarRespuestasNoLeidasEstudiante($this->estudiante->id));

        $dashboard = $this->actingAs($this->userEstudiante)
            ->get(route('estudiante.dashboard'))
            ->assertOk();

        $dashboard
            ->assertSee(route('estudiante.reportes'), false)
            ->assertSee('x-data="{ conteo: 1 }"', false)
            ->assertSee('>1</span>', false)
            ->assertSeeLivewire(NotificacionesReportes::class)
            ->assertSee('Respuesta a tu reporte');

        $toastComponente = Livewire::test(NotificacionesReportes::class)
            ->assertSee('Respuesta a tu reporte')
            ->assertSee('Revisión de nota · Prof. Laura Gómez')
            ->assertSee('Revisado, tu nota fue corregida a 4.5.');

        $this->assertCount(1, $toastComponente->get('toasts'));

        $toastComponente
            ->call('cerrarToast', $reporte->id)
            ->assertSet('toasts', []);

        $reporte->refresh();
        $this->assertNotNull($reporte->toast_estudiante_mostrado_at);
        $this->assertNull($reporte->leido_estudiante_at);
        $this->assertSame(1, ReporteEstudianteService::contarRespuestasNoLeidasEstudiante($this->estudiante->id));

        $this->assertSame([], Livewire::test(NotificacionesReportes::class)->get('toasts'));

        $this->actingAs($this->userEstudiante)
            ->get(route('estudiante.dashboard'))
            ->assertOk()
            ->assertSee('x-data="{ conteo: 1 }"', false)
            ->assertSee('>1</span>', false);

        // Al entrar a Estudiante\Reportes marca leido_estudiante_at, despacha conteo 0 y el badge baja a 0
        Livewire::test(EstudianteReportes::class)
            ->assertDispatched('reportes-badge-actualizado', conteo: 0);

        $reporte->refresh();
        $this->assertNotNull($reporte->leido_estudiante_at);
        $this->assertSame(0, ReporteEstudianteService::contarRespuestasNoLeidasEstudiante($this->estudiante->id));

        $this->actingAs($this->userEstudiante)
            ->get(route('estudiante.reportes'))
            ->assertOk()
            ->assertSee('x-data="{ conteo: 0 }"', false);

        $this->actingAs($this->userEstudiante)
            ->get(route('estudiante.dashboard'))
            ->assertOk()
            ->assertSee('x-data="{ conteo: 0 }"', false);
    }

    public function test_filtros_y_propiedades_locked_en_estudiante_y_docente(): void
    {
        $reporteService = app(ReporteEstudianteService::class);

        $repRevision = $reporteService->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'fecha_evento' => '2026-12-08',
            'mensaje' => 'Mensaje filtro estudiante en revision',
        ])->firstOrFail();

        $repAprobado = $reporteService->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'fecha_evento' => '2026-12-09',
            'mensaje' => 'Mensaje filtro estudiante aprobado',
        ])->firstOrFail();
        $reporteService->responderDesdeDocente($this->docenteA, $repAprobado->id, 'aprobar', 'Aprobado en filtro.');

        $repRespondido = $reporteService->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_REVISION_NOTA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'mensaje' => 'Mensaje filtro estudiante respondido',
        ])->firstOrFail();
        $reporteService->responderDesdeDocente($this->docenteA, $repRespondido->id, 'responder', 'Respondido en filtro.');

        $repRechazado = $reporteService->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_SOLICITUD_PLAZO,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'mensaje' => 'Mensaje filtro estudiante rechazado',
        ])->firstOrFail();
        $reporteService->responderDesdeDocente($this->docenteA, $repRechazado->id, 'rechazar', 'No aplica el plazo.');

        // Reporte en otro grupo del mismo docenteA (Compiladores) enviado por otroEstudiante
        $repGrupoOtro = $reporteService->crearDesdeEstudiante($this->otroEstudiante, [
            'tipo' => ReporteEstudiante::TIPO_PROBLEMA_TECNICO,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoOtroMismoDocente->id,
            'mensaje' => 'Mensaje grupo compiladores docente A',
        ])->firstOrFail();

        // Filtros en Estudiante\Reportes
        $this->actingAs($this->userEstudiante);

        Livewire::test(EstudianteReportes::class)
            ->assertSet('filtroEstado', 'todos')
            ->assertSee('Todos (4)')
            ->assertSee('En revisión (1)')
            ->assertSee('Aprobados (1)')
            ->assertSee('Respondidos (2)')
            ->assertSee($repRevision->mensaje)
            ->assertSee($repAprobado->mensaje)
            ->assertSee($repRespondido->mensaje)
            ->assertSee($repRechazado->mensaje)
            ->call('cambiarFiltro', 'en_revision')
            ->assertSet('filtroEstado', 'en_revision')
            ->assertSee($repRevision->mensaje)
            ->assertDontSee($repAprobado->mensaje)
            ->assertDontSee($repRespondido->mensaje)
            ->assertDontSee($repRechazado->mensaje)
            ->call('cambiarFiltro', 'aprobados')
            ->assertSet('filtroEstado', 'aprobados')
            ->assertSee($repAprobado->mensaje)
            ->assertDontSee($repRevision->mensaje)
            ->assertDontSee($repRespondido->mensaje)
            ->assertDontSee($repRechazado->mensaje)
            ->call('cambiarFiltro', 'respondidos')
            ->assertSet('filtroEstado', 'respondidos')
            ->assertSee($repRespondido->mensaje)
            ->assertSee($repRechazado->mensaje)
            ->assertDontSee($repRevision->mensaje)
            ->assertDontSee($repAprobado->mensaje)
            ->call('cambiarFiltro', 'todos')
            ->assertSet('filtroEstado', 'todos')
            ->call('cambiarFiltro', 'filtro_inexistente')
            ->assertSet('filtroEstado', 'todos');

        // Filtros en Docente\Reportes (por estado, por grupo propio y rechazo de grupo ajeno)
        $this->actingAs($this->userDocenteA);

        Livewire::test(DocenteReportes::class)
            ->assertSet('tabActiva', 'recibidos')
            ->assertSet('filtroEstado', 'todos')
            ->assertSet('grupoFiltroId', null)
            ->assertSee('Recibidos de Estudiantes (5)')
            ->assertSee('Todos')
            ->assertSee('Pendientes (2)')
            ->assertSee('Inasistencias')
            ->assertSee('Aprobados')
            ->assertSee('No autorizados (1)')
            ->assertSee('Respondidos (1)')
            ->assertViewHas('reportesFiltrados', fn (array $items): bool => count($items) === 5)
            ->assertSee($this->userEstudiante->name)
            ->assertSee($this->otroUserEstudiante->name)
            ->assertSee($repGrupoOtro->mensaje)
            ->assertSee($repRevision->mensaje)
            ->call('cambiarFiltroEstado', ReporteEstudiante::ESTADO_EN_REVISION)
            ->assertSet('filtroEstado', ReporteEstudiante::ESTADO_EN_REVISION)
            ->assertViewHas('reportesFiltrados', fn (array $items): bool => array_column($items, 'id') === [$repGrupoOtro->id, $repRevision->id])
            ->call('seleccionarReporte', $repRevision->id)
            ->assertSet('reporteSeleccionadoId', $repRevision->id)
            ->assertSee($repRevision->mensaje)
            ->call('cambiarFiltroEstado', 'inasistencia')
            ->assertSet('filtroEstado', 'inasistencia')
            ->assertViewHas('reportesFiltrados', fn (array $items): bool => array_column($items, 'id') === [$repAprobado->id, $repRevision->id])
            ->assertSee($repRevision->mensaje)
            ->assertSee($repAprobado->mensaje)
            ->assertDontSee($repRespondido->mensaje)
            ->assertDontSee($repGrupoOtro->mensaje)
            ->call('cambiarFiltroEstado', ReporteEstudiante::ESTADO_APROBADO)
            ->assertSet('filtroEstado', ReporteEstudiante::ESTADO_APROBADO)
            ->assertViewHas('reportesFiltrados', fn (array $items): bool => array_column($items, 'id') === [$repAprobado->id])
            ->assertSee($repAprobado->mensaje)
            ->assertDontSee($repRevision->mensaje)
            ->call('cambiarFiltroEstado', ReporteEstudiante::ESTADO_RECHAZADO)
            ->assertSet('filtroEstado', ReporteEstudiante::ESTADO_RECHAZADO)
            ->assertViewHas('reportesFiltrados', fn (array $items): bool => array_column($items, 'id') === [$repRechazado->id])
            ->assertSee($repRechazado->mensaje)
            ->call('cambiarFiltroEstado', ReporteEstudiante::ESTADO_RESPONDIDO)
            ->assertSet('filtroEstado', ReporteEstudiante::ESTADO_RESPONDIDO)
            ->assertViewHas('reportesFiltrados', fn (array $items): bool => array_column($items, 'id') === [$repRespondido->id])
            ->assertSee($repRespondido->mensaje)
            ->call('cambiarFiltroEstado', 'todos')
            ->assertSet('filtroEstado', 'todos')
            ->assertViewHas('reportesFiltrados', fn (array $items): bool => count($items) === 5)
            ->set('grupoFiltroId', $this->grupoA->id)
            ->assertHasNoErrors()
            ->assertSet('grupoFiltroId', $this->grupoA->id)
            ->assertSee('Pendientes (1)')
            ->assertSee('No autorizados (1)')
            ->assertSee('Respondidos (1)')
            ->assertViewHas('reportesFiltrados', fn (array $items): bool => count($items) === 4
                && count(array_unique(array_column($items, 'grupo_id'))) === 1
                && $items[0]['grupo_id'] === $this->grupoA->id)
            ->assertSee($this->userEstudiante->name)
            ->assertSee($repRevision->mensaje)
            ->assertDontSee($repGrupoOtro->mensaje)
            ->set('grupoFiltroId', $this->grupoOtroMismoDocente->id)
            ->assertHasNoErrors()
            ->assertSet('grupoFiltroId', $this->grupoOtroMismoDocente->id)
            ->assertSee('Pendientes (1)')
            ->assertDontSee('No autorizados')
            ->assertDontSee('Respondidos')
            ->assertViewHas('reportesFiltrados', fn (array $items): bool => array_column($items, 'id') === [$repGrupoOtro->id])
            ->assertSee($this->otroUserEstudiante->name)
            ->assertSee($repGrupoOtro->mensaje)
            ->assertDontSee($repRevision->mensaje)
            ->assertDontSee($repAprobado->mensaje)
            ->assertDontSee($repRespondido->mensaje)
            ->assertDontSee($repRechazado->mensaje)
            ->set('grupoFiltroId', '')
            ->assertHasNoErrors()
            ->assertSet('grupoFiltroId', null)
            ->assertSee('Pendientes (2)')
            ->assertViewHas('reportesFiltrados', fn (array $items): bool => count($items) === 5)
            ->set('grupoFiltroId', $this->grupoB->id)
            ->assertHasErrors('grupoFiltro')
            ->assertSet('grupoFiltroId', null);

        // Propiedades #[Locked] en Estudiante\Reportes
        $this->actingAs($this->userEstudiante);

        foreach ([
            ['tablaDisponible', false],
            ['tablaDocentesDisponible', false],
            ['soporteInputKey', 99],
            ['docentesOpciones', [['id' => 999, 'label' => 'Manipulado', 'docente' => 'Y', 'area' => null]]],
            ['reportesCargados', [['id' => 999]]],
            ['reportesRecibidosDocentes', [['id' => 999]]],
        ] as [$propiedad, $valor]) {
            try {
                Livewire::test(EstudianteReportes::class)
                    ->set($propiedad, $valor);
                $this->fail("Estudiante\\Reportes debió lanzar CannotUpdateLockedPropertyException para {$propiedad}.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }

        // Propiedades #[Locked] en NotificacionesReportes
        foreach ([
            ['toasts', [['id' => 999]]],
        ] as [$propiedad, $valor]) {
            try {
                Livewire::test(NotificacionesReportes::class)
                    ->set($propiedad, $valor);
                $this->fail("NotificacionesReportes debió lanzar CannotUpdateLockedPropertyException para {$propiedad}.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }

        // Propiedades #[Locked] en Docente\Reportes
        $this->actingAs($this->userDocenteA);

        foreach ([
            ['tablaDisponible', false],
            ['tablaDocentesDisponible', false],
            ['reporteSeleccionadoId', 999],
            ['soporteDocenteInputKey', 99],
            ['gruposOpciones', [['id' => 999, 'nombre' => 'Manipulado']]],
            ['estudiantesOpciones', [['id' => 999, 'nombre' => 'Manipulado', 'email' => '', 'iniciales' => 'MA', 'color_avatar' => 'bg-blue-600', 'busqueda' => 'manipulado']]],
            ['reportesCargados', [['id' => 999]]],
            ['reportesEnviadosCargados', [['id' => 999]]],
        ] as [$propiedad, $valor]) {
            try {
                Livewire::test(DocenteReportes::class)
                    ->set($propiedad, $valor);
                $this->fail("Docente\\Reportes debió lanzar CannotUpdateLockedPropertyException para {$propiedad}.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_dirigido_a_muestra_docentes_unicos_con_area_sin_repetir_materias_y_autoriza_excusa_multigrupo(): void
    {
        $this->docenteA->update(['area' => 'Sistemas']);
        $this->docenteB->update(['area' => 'Matemáticas']);

        // Inscribir al estudiante en una segunda materia con el mismo docenteA (Compiladores)
        $this->grupoOtroMismoDocente->estudiantes()->attach($this->estudiante->id);

        // Crear un tercer docente sin materias con el estudiante (no debe aparecer)
        $userDocenteC = User::factory()->create([
            'name' => 'Prof. Externo',
            'role_id' => $this->rolDocente->id,
        ]);
        Docente::create([
            'user_id' => $userDocenteC->id,
            'area' => 'Inglés',
        ]);

        $this->actingAs($this->userEstudiante);

        $componente = Livewire::test(EstudianteReportes::class)
            ->assertSee('Prof. Laura Gómez (Sistemas)')
            ->assertSee('Prof. Carlos Ruiz (Matemáticas)')
            ->assertDontSee('Prof. Externo')
            ->assertDontSee('Prof. Laura Gómez — Algoritmos')
            ->assertDontSee('Prof. Laura Gómez — Compiladores');

        $opciones = $componente->get('docentesOpciones');
        $this->assertCount(2, $opciones);
        $this->assertSame(
            ['Prof. Carlos Ruiz (Matemáticas)', 'Prof. Laura Gómez (Sistemas)'],
            array_column($opciones, 'label')
        );

        // Si un docente no tiene área configurada todavía, muestra solo su nombre sin paréntesis vacíos
        $this->docenteB->update(['area' => null]);

        $opcionesSinArea = Livewire::test(EstudianteReportes::class)->get('docentesOpciones');
        $this->assertSame(
            ['Prof. Carlos Ruiz', 'Prof. Laura Gómez (Sistemas)'],
            array_column($opcionesSinArea, 'label')
        );

        // Enviar inasistencia dirigida a docenteA (2 materias compartidas) crea 1 reporte con grupo_id = null
        Livewire::test(EstudianteReportes::class)
            ->call('seleccionarTipo', ReporteEstudiante::TIPO_INASISTENCIA)
            ->set('docenteId', (string) $this->docenteA->id)
            ->set('enviarATodos', false)
            ->set('fechaEvento', '2026-12-15')
            ->set('mensaje', 'Incapacidad médica general para las clases del día.')
            ->call('enviarReporte')
            ->assertHasNoErrors();

        $reporteMulti = ReporteEstudiante::query()->firstOrFail();
        $this->assertSame($this->docenteA->id, $reporteMulti->docente_id);
        $this->assertNull($reporteMulti->grupo_id);
        $this->assertDatabaseCount('reportes_estudiantes', 1);

        // Al autorizar el docenteA, actualiza asistencia a excusa en los 2 grupos donde está inscrito el estudiante
        $this->actingAs($this->userDocenteA);
        Livewire::test(DocenteReportes::class)
            ->call('autorizarInasistencia', $reporteMulti->id)
            ->assertHasNoErrors();

        foreach ([$this->grupoA->id, $this->grupoOtroMismoDocente->id] as $grupoId) {
            $asistencia = Asistencia::query()
                ->where('grupo_id', $grupoId)
                ->where('estudiante_id', $this->estudiante->id)
                ->whereDate('fecha', '2026-12-15')
                ->first();

            $this->assertNotNull($asistencia);
            $this->assertSame('excusa', $asistencia->presente);
        }

        // Enviar a todos mis docentes crea 1 reporte por docente único (2 total, no 3)
        $this->actingAs($this->userEstudiante);
        Livewire::test(EstudianteReportes::class)
            ->call('seleccionarTipo', ReporteEstudiante::TIPO_OTRO)
            ->set('enviarATodos', true)
            ->set('mensaje', 'Aviso general enviado una sola vez a cada docente.')
            ->call('enviarReporte')
            ->assertHasNoErrors();

        $lote = ReporteEstudiante::query()->where('enviado_a_todos', true)->get();
        $this->assertCount(2, $lote);
        $this->assertEqualsCanonicalizing(
            [$this->docenteA->id, $this->docenteB->id],
            $lote->pluck('docente_id')->all()
        );
    }
}
