<?php

namespace Tests\Feature\Services;

use App\Http\Controllers\ReporteSoporteController;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ReporteEstudianteServiceTest extends TestCase
{
    use RefreshDatabase;

    private ReporteEstudianteService $service;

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

    private Grupo $grupoNoInscrito;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->userDocenteA = User::factory()->create([
            'name' => 'Prof. Laura Gómez',
            'role_id' => $rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->userDocenteA->id]);

        $this->userDocenteB = User::factory()->create([
            'name' => 'Prof. Carlos Ruiz',
            'role_id' => $rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->userDocenteB->id]);

        $this->userEstudiante = User::factory()->create([
            'name' => 'Sofía Díaz',
            'role_id' => $rolEstudiante->id,
        ]);
        $this->estudiante = Estudiante::create(['user_id' => $this->userEstudiante->id]);

        $this->otroUserEstudiante = User::factory()->create([
            'name' => 'Andrés Mejía',
            'role_id' => $rolEstudiante->id,
        ]);
        $this->otroEstudiante = Estudiante::create(['user_id' => $this->otroUserEstudiante->id]);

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

        $this->grupoNoInscrito = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Compiladores'])->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-08-01',
        ]);

        $this->grupoA->estudiantes()->attach($this->estudiante->id);
        $this->grupoB->estudiantes()->attach($this->estudiante->id);

        $this->service = app(ReporteEstudianteService::class);
    }

    public function test_esquema_relaciones_y_helpers_del_modelo(): void
    {
        $this->assertTrue(ReporteEstudianteService::tablaDisponible());
        $this->assertTrue(Schema::hasColumns('reportes_estudiantes', [
            'id',
            'estudiante_id',
            'docente_id',
            'grupo_id',
            'lote_uuid',
            'enviado_a_todos',
            'tipo',
            'fecha_evento',
            'mensaje',
            'soporte_ruta',
            'soporte_nombre',
            'soporte_extension',
            'soporte_tamano',
            'estado',
            'respuesta_docente',
            'respondido_at',
            'leido_docente_at',
            'leido_estudiante_at',
            'toast_estudiante_mostrado_at',
            'created_at',
            'updated_at',
        ]));

        $reporte = ReporteEstudiante::create([
            'estudiante_id' => $this->estudiante->id,
            'docente_id' => $this->docenteA->id,
            'grupo_id' => $this->grupoA->id,
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'fecha_evento' => '2026-12-10',
            'mensaje' => 'Presento incapacidad médica por urgencia.',
            'soporte_ruta' => 'reportes_soportes/test.pdf',
            'soporte_nombre' => 'incapacidad.pdf',
            'soporte_extension' => 'pdf',
            'soporte_tamano' => 1536,
            'estado' => ReporteEstudiante::ESTADO_EN_REVISION,
        ]);

        $this->assertTrue($reporte->estudiante->is($this->estudiante));
        $this->assertTrue($reporte->docente->is($this->docenteA));
        $this->assertTrue($reporte->grupo->is($this->grupoA));
        $this->assertSame(1, $this->estudiante->reportesEstudiantes()->count());
        $this->assertSame(1, $this->docenteA->reportesEstudiantes()->count());
        $this->assertSame(1, $this->grupoA->reportesEstudiantes()->count());
        $this->assertSame('Inasistencia', $reporte->etiquetaTipo());
        $this->assertSame('En revisión', $reporte->etiquetaEstado());
        $this->assertSame('1.5 KB', $reporte->tamanoFormateado());
        $this->assertTrue($reporte->tieneSoporte());

        $sinSoporte = new ReporteEstudiante([
            'tipo' => ReporteEstudiante::TIPO_REVISION_NOTA,
            'estado' => ReporteEstudiante::ESTADO_APROBADO,
        ]);
        $this->assertSame('Revisión de nota', $sinSoporte->etiquetaTipo());
        $this->assertSame('Aprobado', $sinSoporte->etiquetaEstado());
        $this->assertNull($sinSoporte->tamanoFormateado());
        $this->assertFalse($sinSoporte->tieneSoporte());
    }

    public function test_crear_reporte_individual_con_soporte_y_envio_a_todos_en_lote(): void
    {
        $soporte = UploadedFile::fake()->create('incapacidad.pdf', 500, 'application/pdf');

        $individual = $this->service->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'fecha_evento' => Carbon::parse('2026-12-17 03:00:00', 'UTC'), // 2026-12-16 22:00 America/Bogota
            'mensaje' => '  No pude asistir por incapacidad médica.  ',
        ], $soporte);

        $this->assertCount(1, $individual);
        $rep = $individual->first();
        $this->assertNotNull($rep);
        $this->assertFalse($rep->enviado_a_todos);
        $this->assertNull($rep->lote_uuid);
        $this->assertSame('2026-12-16', $rep->fecha_evento?->format('Y-m-d'));
        $this->assertSame('No pude asistir por incapacidad médica.', $rep->mensaje);
        $this->assertSame(ReporteEstudiante::ESTADO_EN_REVISION, $rep->estado);
        $this->assertSame('incapacidad.pdf', $rep->soporte_nombre);
        $this->assertSame('pdf', $rep->soporte_extension);
        $this->assertSame(512000, $rep->soporte_tamano);
        $this->assertStringStartsWith('reportes_soportes/', (string) $rep->soporte_ruta);
        Storage::disk('public')->assertExists((string) $rep->soporte_ruta);

        // Envío a todos con un solo archivo compartido y mismo lote_uuid
        $soporteLote = UploadedFile::fake()->create('certificado.docx', 200);

        $lote = $this->service->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_SOLICITUD_PLAZO,
            'enviar_a_todos' => true,
            'fecha_evento' => '',
            'mensaje' => 'Solicito plazo adicional por calamidad doméstica.',
        ], $soporteLote);

        $this->assertCount(2, $lote);
        $primero = $lote[0];
        $segundo = $lote[1];
        $this->assertTrue($primero->enviado_a_todos);
        $this->assertTrue($segundo->enviado_a_todos);
        $this->assertNotNull($primero->lote_uuid);
        $this->assertSame($primero->lote_uuid, $segundo->lote_uuid);
        $this->assertNull($primero->fecha_evento);
        $this->assertSame($primero->soporte_ruta, $segundo->soporte_ruta);
        $this->assertNotSame($primero->docente_id, $segundo->docente_id);
        Storage::disk('public')->assertExists((string) $primero->soporte_ruta);
        $this->assertCount(2, Storage::disk('public')->files('reportes_soportes'));

        $this->assertSame(2, ReporteEstudianteService::contarPendientesDocente($this->docenteA->id));
        $this->assertSame(1, ReporteEstudianteService::contarPendientesDocente($this->docenteB->id));
    }

    public function test_validaciones_al_crear_reporte_y_limpieza_si_falla_transaccion(): void
    {
        // Grupo no inscrito
        try {
            $this->service->crearDesdeEstudiante($this->estudiante, [
                'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
                'enviar_a_todos' => false,
                'grupo_id' => $this->grupoNoInscrito->id,
                'fecha_evento' => '2026-12-10',
                'mensaje' => 'Mensaje suficientemente largo',
            ]);
            $this->fail('Debió lanzar ValidationException por grupo no inscrito.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('grupo_id', $e->errors());
        }

        // Estudiante sin grupos con enviar_a_todos
        try {
            $this->service->crearDesdeEstudiante($this->otroEstudiante, [
                'tipo' => ReporteEstudiante::TIPO_OTRO,
                'enviar_a_todos' => true,
                'mensaje' => 'Mensaje suficientemente largo',
            ]);
            $this->fail('Debió lanzar ValidationException por estudiante sin grupos.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('grupo_id', $e->errors());
        }

        // Fecha obligatoria en inasistencia
        try {
            $this->service->crearDesdeEstudiante($this->estudiante, [
                'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
                'enviar_a_todos' => false,
                'grupo_id' => $this->grupoA->id,
                'mensaje' => 'Mensaje suficientemente largo',
            ]);
            $this->fail('Debió lanzar ValidationException por fecha faltante en inasistencia.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('fecha_evento', $e->errors());
        }

        // Extensión inválida
        try {
            $exe = UploadedFile::fake()->create('script.exe', 100);
            $this->service->crearDesdeEstudiante($this->estudiante, [
                'tipo' => ReporteEstudiante::TIPO_PROBLEMA_TECNICO,
                'enviar_a_todos' => false,
                'grupo_id' => $this->grupoA->id,
                'mensaje' => 'Problema al cargar archivo en el aula.',
            ], $exe);
            $this->fail('Debió rechazar extensión .exe.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('soporte', $e->errors());
        }

        // Tamaño superior a 10 MB
        try {
            $grande = UploadedFile::fake()->create('pesado.pdf', 10241, 'application/pdf');
            $this->service->crearDesdeEstudiante($this->estudiante, [
                'tipo' => ReporteEstudiante::TIPO_PROBLEMA_TECNICO,
                'enviar_a_todos' => false,
                'grupo_id' => $this->grupoA->id,
                'mensaje' => 'Problema con soporte pesado.',
            ], $grande);
            $this->fail('Debió rechazar archivo > 10 MB.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('soporte', $e->errors());
        }

        $this->assertSame([], Storage::disk('public')->files('reportes_soportes'));

        // Si falla la transacción en BD, borra el archivo recién subido
        ReporteEstudiante::creating(static function (): bool {
            throw new \RuntimeException('Fallo simulado de BD');
        });

        try {
            $pdf = UploadedFile::fake()->create('valido.pdf', 100, 'application/pdf');

            try {
                $this->service->crearDesdeEstudiante($this->estudiante, [
                    'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
                    'enviar_a_todos' => false,
                    'grupo_id' => $this->grupoA->id,
                    'fecha_evento' => '2026-12-10',
                    'mensaje' => 'Prueba de rollback con soporte.',
                ], $pdf);
                $this->fail('Debió propagar la excepción de transacción.');
            } catch (\RuntimeException) {
                $this->assertSame([], Storage::disk('public')->files('reportes_soportes'));
            }
        } finally {
            ReporteEstudiante::flushEventListeners();
        }
    }

    public function test_marcar_leido_y_responder_desde_docente_con_integracion_asistencia(): void
    {
        // Crear ausencia previa con Asistencia::create (caso legacy SQLite 'Y-m-d 00:00:00')
        Asistencia::create([
            'grupo_id' => $this->grupoA->id,
            'estudiante_id' => $this->estudiante->id,
            'fecha' => '2026-12-11',
            'presente' => 'ausente',
        ]);

        // Crear ausencia previa vía AsistenciasService (formato 'Y-m-d')
        $this->grupoA->load('estudiantes');
        app(AsistenciasService::class)->guardarAsistencias($this->grupoA, '2026-12-12', [
            $this->estudiante->id => ['estado' => 'ausente', 'observacion' => 'No asistió'],
        ]);

        $pdf = UploadedFile::fake()->create('excusa.pdf', 150, 'application/pdf');

        $reporteConSoporte = $this->service->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'fecha_evento' => '2026-12-11',
            'mensaje' => 'Adjunto excusa médica de urgencias.',
        ], $pdf)->first();

        $reporteSinSoporte = $this->service->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'fecha_evento' => '2026-12-12',
            'mensaje' => 'Tuve calamidad familiar ese día.',
        ])->first();

        $leido = $this->service->marcarLeidoPorDocente($this->docenteA, $reporteConSoporte->id);
        $this->assertNotNull($leido->leido_docente_at);

        $primeraLectura = $leido->leido_docente_at->toIso8601String();
        Carbon::setTestNow(now()->addMinutes(5));
        $leidoOtraVez = $this->service->marcarLeidoPorDocente($this->docenteA, $reporteConSoporte->id);
        Carbon::setTestNow();
        $this->assertSame($primeraLectura, $leidoOtraVez->leido_docente_at->toIso8601String());

        // Docente ajeno no puede marcar leído ni responder
        try {
            $this->service->responderDesdeDocente($this->docenteB, $reporteSinSoporte->id, 'aprobar');
            $this->fail('Docente ajeno no debería poder responder.');
        } catch (ModelNotFoundException) {
            // Esperado
        }

        $this->expectException(ModelNotFoundException::class);
        $this->service->marcarLeidoPorDocente($this->docenteB, $reporteConSoporte->id);
    }

    public function test_responder_aprobar_rechazar_responder_y_calculo_de_inasistencias(): void
    {
        Asistencia::create([
            'grupo_id' => $this->grupoA->id,
            'estudiante_id' => $this->estudiante->id,
            'fecha' => '2026-12-11',
            'presente' => 'ausente',
        ]);

        $this->grupoA->load('estudiantes');
        app(AsistenciasService::class)->guardarAsistencias($this->grupoA, '2026-12-12', [
            $this->estudiante->id => ['estado' => 'ausente', 'observacion' => null],
        ]);

        $pdf = UploadedFile::fake()->create('excusa.pdf', 150, 'application/pdf');

        $rep1 = $this->service->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'fecha_evento' => '2026-12-11',
            'mensaje' => 'Adjunto excusa médica de urgencias.',
        ], $pdf)->first();

        $rep2 = $this->service->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'fecha_evento' => '2026-12-12',
            'mensaje' => 'No pude asistir por cita prioritaria.',
        ])->first();

        $rep3 = $this->service->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_REVISION_NOTA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'mensaje' => 'Solicito revisar el punto 3 del parcial.',
        ])->first();

        $rep4 = $this->service->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_SOLICITUD_PLAZO,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'mensaje' => 'Solicito ampliar plazo de taller por calamidad.',
        ])->first();

        $rep5 = $this->service->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'fecha_evento' => '2026-12-13',
            'mensaje' => 'Falté por viaje personal sin soporte.',
        ])->first();

        // Decisión inválida
        try {
            $this->service->responderDesdeDocente($this->docenteA, $rep1->id, 'archivar');
            $this->fail('Debió rechazar decisión inválida.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('decision', $e->errors());
        }

        // Rechazar o responder sin motivo falla
        foreach (['rechazar', 'responder'] as $decisionObligatoria) {
            try {
                $this->service->responderDesdeDocente($this->docenteA, $rep2->id, $decisionObligatoria, '   ');
                $this->fail("Debió exigir motivo para {$decisionObligatoria}.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('respuesta_docente', $e->errors());
            }
        }

        // Respuesta > 2000 caracteres falla
        try {
            $this->service->responderDesdeDocente($this->docenteA, $rep2->id, 'responder', str_repeat('x', 2001));
            $this->fail('Debió rechazar respuesta > 2000 caracteres.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('respuesta_docente', $e->errors());
        }

        // Aprobar inasistencia con soporte usando respuesta por defecto
        $aprobado1 = $this->service->responderDesdeDocente($this->docenteA, $rep1->id, 'aprobar');
        $this->assertSame(ReporteEstudiante::ESTADO_APROBADO, $aprobado1->estado);
        $this->assertSame('Excusa validada, asistencia actualizada a Excusa.', $aprobado1->respuesta_docente);
        $this->assertNotNull($aprobado1->respondido_at);
        $this->assertNotNull($aprobado1->leido_docente_at);
        $this->assertNull($aprobado1->leido_estudiante_at);
        $this->assertNull($aprobado1->toast_estudiante_mostrado_at);

        // Aprobar inasistencia sin soporte
        $aprobado2 = $this->service->responderDesdeDocente($this->docenteA, $rep2->id, 'aprobar', 'Excusa aceptada.');
        $this->assertSame(ReporteEstudiante::ESTADO_APROBADO, $aprobado2->estado);
        $this->assertSame('Excusa aceptada.', $aprobado2->respuesta_docente);

        // Aprobar solicitud que no es inasistencia con texto vacío usa default general y no toca asistencias
        $aprobado4 = $this->service->responderDesdeDocente($this->docenteA, $rep4->id, 'aprobar', '');
        $this->assertSame(ReporteEstudiante::ESTADO_APROBADO, $aprobado4->estado);
        $this->assertSame('Solicitud aprobada por el docente.', $aprobado4->respuesta_docente);

        // Rechazar inasistencia no crea ni actualiza asistencias
        $rechazado5 = $this->service->responderDesdeDocente($this->docenteA, $rep5->id, 'rechazar', 'No aplica justificación.');
        $this->assertSame(ReporteEstudiante::ESTADO_RECHAZADO, $rechazado5->estado);

        // Verificar que no hubo duplicados en asistencias y ambos quedaron en excusa con observación
        $asistencias = Asistencia::query()
            ->where('grupo_id', $this->grupoA->id)
            ->where('estudiante_id', $this->estudiante->id)
            ->orderBy('fecha')
            ->get();

        $this->assertCount(2, $asistencias);
        $this->assertSame('excusa', $asistencias[0]->presente);
        $this->assertSame('Excusa autorizada con soporte (Reporte #'.$rep1->id.')', $asistencias[0]->observacion);
        $this->assertSame('excusa', $asistencias[1]->presente);
        $this->assertSame('Excusa autorizada por el docente (Reporte #'.$rep2->id.')', $asistencias[1]->observacion);

        // Verificar integración con ConfiguracionInasistenciasService
        $resumenAsistencias = app(ConfiguracionInasistenciasService::class)
            ->cargarResumenAsistenciasDocente($this->docenteA);
        $filaEst = collect($resumenAsistencias['estudiantes'])
            ->firstWhere('grupo_id', $this->grupoA->id);
        $this->assertSame(0, $filaEst['ausentes']);
        $this->assertSame(2, $filaEst['excusas_con_soporte']);
        $faltas = ConfiguracionInasistenciasService::calcularFaltasDesdeConteos(
            $filaEst['ausentes'],
            $filaEst['excusas_con_soporte'],
            $filaEst['excusas_sin_soporte'],
            ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA
        );
        $this->assertSame(0.0, $faltas);

        // Responder otro tipo (revisión de nota) no crea asistencia
        $respondido3 = $this->service->responderDesdeDocente($this->docenteA, $rep3->id, 'responder', 'Revisado, se mantiene la nota.');
        $this->assertSame(ReporteEstudiante::ESTADO_RESPONDIDO, $respondido3->estado);
        $this->assertCount(2, Asistencia::all());

        // Contadores actualizados
        $this->assertSame(0, ReporteEstudianteService::contarPendientesDocente($this->docenteA->id));
        $this->assertSame(5, ReporteEstudianteService::contarRespuestasNoLeidasEstudiante($this->estudiante->id));
        $this->assertSame(0, ReporteEstudianteService::contarPendientesDocente(0));
        $this->assertSame(0, ReporteEstudianteService::contarRespuestasNoLeidasEstudiante(0));

        // Toasts pendientes (límite 3)
        $toasts = $this->service->obtenerToastsPendientesEstudiante($this->estudiante, 3);
        $this->assertCount(3, $toasts);
        $this->assertArrayHasKey('id', $toasts[0]);
        $this->assertArrayHasKey('tipo_etiqueta', $toasts[0]);
        $this->assertArrayHasKey('estado', $toasts[0]);
        $this->assertArrayHasKey('estado_etiqueta', $toasts[0]);
        $this->assertArrayHasKey('docente_nombre', $toasts[0]);
        $this->assertArrayHasKey('materia_nombre', $toasts[0]);
        $this->assertArrayHasKey('respuesta_docente', $toasts[0]);
        $this->assertArrayHasKey('fecha_respuesta', $toasts[0]);
        $this->assertSame('Prof. Laura Gómez', $toasts[0]['docente_nombre']);
        $this->assertSame('Algoritmos', $toasts[0]['materia_nombre']);

        // Marcar toasts mostrados conserva fecha previa y no marca reportes ajenos
        $this->service->marcarToastsMostradosEstudiante($this->otroEstudiante, [$toasts[0]['id']]);
        $this->assertNull(ReporteEstudiante::find($toasts[0]['id'])?->toast_estudiante_mostrado_at);

        $this->service->marcarToastsMostradosEstudiante($this->estudiante, [$toasts[0]['id']]);
        $toastMarcadoAt = ReporteEstudiante::find($toasts[0]['id'])?->toast_estudiante_mostrado_at?->toIso8601String();
        $this->assertNotNull($toastMarcadoAt);
        $this->assertSame(5, ReporteEstudianteService::contarRespuestasNoLeidasEstudiante($this->estudiante->id));
        $toastsRestantes = $this->service->obtenerToastsPendientesEstudiante($this->estudiante, 5);
        $this->assertCount(4, $toastsRestantes);

        // Marcar leído uno ajeno no afecta nada
        $this->assertSame(0, $this->service->marcarRespuestasLeidasEstudiante($this->otroEstudiante, $rep1->id));

        // Marcar uno específico conserva toast_estudiante_mostrado_at previo
        Carbon::setTestNow(now()->addMinutes(10));
        $this->assertSame(1, $this->service->marcarRespuestasLeidasEstudiante($this->estudiante, $toasts[0]['id']));
        Carbon::setTestNow();
        $this->assertSame($toastMarcadoAt, ReporteEstudiante::find($toasts[0]['id'])?->toast_estudiante_mostrado_at?->toIso8601String());
        $this->assertSame(4, ReporteEstudianteService::contarRespuestasNoLeidasEstudiante($this->estudiante->id));

        $this->assertSame(4, $this->service->marcarRespuestasLeidasEstudiante($this->estudiante));
        $this->assertSame(0, ReporteEstudianteService::contarRespuestasNoLeidasEstudiante($this->estudiante->id));
        $this->assertSame([], $this->service->obtenerToastsPendientesEstudiante($this->estudiante, 3));
    }

    public function test_controlador_seguro_de_soportes_autoriza_y_sirve_archivos(): void
    {
        Route::middleware('web')->group(function (): void {
            Route::get('/_test/reportes/{reporte}/ver', [ReporteSoporteController::class, 'ver']);
            Route::get('/_test/reportes/{reporte}/descargar', [ReporteSoporteController::class, 'descargar']);
        });

        $soporte = UploadedFile::fake()->createWithContent("mi\"soporte\r\n;..pdf", '%PDF-1.4 contenido');

        $reporte = $this->service->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'fecha_evento' => '2026-12-15',
            'mensaje' => 'Soporte para prueba del controlador.',
        ], $soporte)->first();

        $urlVer = "/_test/reportes/{$reporte->id}/ver";
        $urlDescargar = "/_test/reportes/{$reporte->id}/descargar";

        // Estudiante dueño puede ver y descargar
        $verEst = $this->actingAs($this->userEstudiante)->get($urlVer);
        $verEst->assertOk();
        $verEst->assertHeader('X-Content-Type-Options', 'nosniff');
        $dispositionVer = (string) $verEst->headers->get('Content-Disposition');
        $this->assertStringStartsWith('inline;', $dispositionVer);
        $this->assertStringNotContainsString("\n", $dispositionVer);

        $descEst = $this->actingAs($this->userEstudiante)->get($urlDescargar);
        $descEst->assertOk();
        $descEst->assertHeader('X-Content-Type-Options', 'nosniff');
        $dispositionDesc = (string) $descEst->headers->get('Content-Disposition');
        $this->assertStringStartsWith('attachment;', $dispositionDesc);
        $this->assertStringNotContainsString("\n", $dispositionDesc);

        // Docente destinatario puede ver y descargar
        $this->actingAs($this->userDocenteA)->get($urlVer)->assertOk();
        $this->actingAs($this->userDocenteA)->get($urlDescargar)->assertOk();

        // Otro estudiante, otro docente y usuario sin perfil -> 403
        $this->actingAs($this->otroUserEstudiante)->get($urlVer)->assertForbidden();
        $this->actingAs($this->userDocenteB)->get($urlDescargar)->assertForbidden();

        $sinPerfil = User::factory()->create();
        $this->actingAs($sinPerfil)->get($urlVer)->assertForbidden();

        // Rutas inválidas o inexistentes -> 404
        $reporteSinSoporte = $this->service->crearDesdeEstudiante($this->estudiante, [
            'tipo' => ReporteEstudiante::TIPO_OTRO,
            'enviar_a_todos' => false,
            'grupo_id' => $this->grupoA->id,
            'mensaje' => 'Reporte sin archivo adjunto.',
        ])->first();

        $this->actingAs($this->userEstudiante)
            ->get("/_test/reportes/{$reporteSinSoporte->id}/ver")
            ->assertNotFound();

        $reporteTraversal = ReporteEstudiante::create([
            'estudiante_id' => $this->estudiante->id,
            'docente_id' => $this->docenteA->id,
            'grupo_id' => $this->grupoA->id,
            'tipo' => ReporteEstudiante::TIPO_OTRO,
            'mensaje' => 'Intento de traversal en ruta.',
            'soporte_ruta' => 'reportes_soportes/../otro.pdf',
        ]);

        $this->actingAs($this->userDocenteA)
            ->get("/_test/reportes/{$reporteTraversal->id}/ver")
            ->assertNotFound();
    }
}
