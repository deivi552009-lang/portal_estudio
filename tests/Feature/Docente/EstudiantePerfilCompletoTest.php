<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\EstudiantePerfil;
use App\Models\Asistencia;
use App\Models\Calificacion;
use App\Models\CobroEstudiante;
use App\Models\ConfiguracionCobro;
use App\Models\Docente;
use App\Models\DocenteEstudiante;
use App\Models\Estudiante;
use App\Models\EstudianteDocumento;
use App\Models\EstudiantePazYSalvo;
use App\Models\EstudianteReciboConsolidado;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\PagoCobro;
use App\Models\Periodo;
use App\Models\PeriodoCierreActa;
use App\Models\Programa;
use App\Models\ProgramaEstudiante;
use App\Models\ReporteDocente;
use App\Models\ReporteEstudiante;
use App\Models\Role;
use App\Models\TarifaCobro;
use App\Models\User;
use App\Services\CobrosService;
use App\Services\EstudiantePerfilService;
use App\Services\EstudiantesDirectorioService;
use App\Services\ProgramaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class EstudiantePerfilCompletoTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $userDocenteA;

    private Docente $docenteA;

    private User $userDocenteB;

    private Docente $docenteB;

    private Estudiante $estudiante;

    private Periodo $periodoActivo;

    private Periodo $periodoCerrado;

    private Periodo $periodoCurso;

    private Programa $programa;

    private Grupo $grupoActivo;

    private Grupo $grupoCerrado;

    private Grupo $grupoCurso;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        CobrosService::resetCacheTablas();
        ProgramaService::resetCacheTablas();
        EstudiantesDirectorioService::resetCacheTablas();
        EstudiantePerfilService::resetCacheTablas();
        Grupo::resetCacheColumnas();

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->userDocenteA = User::factory()->create([
            'name' => 'Prof. Ana Perfil',
            'email' => 'ana.perfil@example.com',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->userDocenteA->id]);

        $this->userDocenteB = User::factory()->create([
            'name' => 'Prof. Luis Ajeno',
            'email' => 'luis.ajeno@example.com',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->userDocenteB->id]);

        $userEst = User::factory()->create([
            'name' => 'Juan David Perez',
            'email' => 'juan.david@aula.edu',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante = Estudiante::create([
            'user_id' => $userEst->id,
            'tipo_documento' => 'CC',
            'documento_identidad' => '1039284102',
            'celular' => '3124567890',
            'telefono' => '3124567890',
            'datos_perfil' => [
                'lugar_nacimiento' => 'Planeta Rica, Córdoba',
                'eps' => 'EPS Sanitas',
                'grupo_sanguineo' => 'O+',
                'direccion' => 'Calle 15 # 12-45',
            ],
        ]);

        $this->periodoActivo = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 - 2027',
            'codigo' => '2027-1',
            'anio' => 2027,
            'numero_ciclo' => 1,
            'tipo_matricula' => Periodo::MATRICULA_FECHAS_FIJAS,
            'clases_inicio' => '2027-01-15',
            'clases_fin' => '2027-06-30',
            'activo' => true,
            'configuracion_reglas' => ['academico' => ['nota_minima_aprobatoria' => 3.0]],
        ]);

        $this->periodoCerrado = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 2 - 2026',
            'codigo' => '2026-2',
            'anio' => 2026,
            'numero_ciclo' => 2,
            'tipo_matricula' => Periodo::MATRICULA_FECHAS_FIJAS,
            'clases_inicio' => '2026-07-15',
            'clases_fin' => '2026-12-10',
            'activo' => false,
            'configuracion_reglas' => ['academico' => ['nota_minima_aprobatoria' => 3.0]],
        ]);

        $this->periodoCurso = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Curso',
            'tipo_ciclo' => Periodo::TIPO_CURSOS_CORTOS,
            'nombre' => 'Curso Excel 2027',
            'codigo' => 'CUR-2027-1',
            'anio' => 2027,
            'numero_ciclo' => 1,
            'tipo_matricula' => Periodo::MATRICULA_INSCRIPCION_CONTINUA,
            'numero_horas' => 40,
            'tipo_horas' => Periodo::HORAS_INTENSIVAS,
            'clases_inicio' => '2027-02-01',
            'clases_fin' => '2027-03-01',
            'activo' => true,
        ]);

        $this->programa = Programa::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoActivo->id,
            'nombre' => 'Ingeniería de Sistemas',
            'cupos_maximos' => 30,
            'duracion_ciclos' => 8,
            'valor_cop' => 600000,
            'modalidad' => Programa::MODALIDAD_PRESENCIAL,
            'activo' => true,
        ]);

        $matProg = Materia::create(['nombre' => 'Programación Web']);
        $matAlgo = Materia::create(['nombre' => 'Algoritmos']);
        $matExcel = Materia::create(['nombre' => 'Excel Avanzado']);

        $this->grupoActivo = Grupo::create([
            'materia_id' => $matProg->id,
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoActivo->id,
            'programa_id' => $this->programa->id,
            'semestre' => 4,
            'anio' => 2027,
            'fecha_creacion' => '2027-01-20',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '10:00:00',
            'jornada' => 'Nocturna',
            'dia_clase' => 'Lunes',
            'estado' => Grupo::ESTADO_ACTIVO,
        ]);

        $this->grupoCerrado = Grupo::create([
            'materia_id' => $matAlgo->id,
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoCerrado->id,
            'programa_id' => $this->programa->id,
            'semestre' => 3,
            'anio' => 2026,
            'fecha_creacion' => '2026-07-20',
            'hora_inicio' => '10:00:00',
            'hora_fin' => '12:00:00',
            'jornada' => 'Nocturna',
            'dia_clase' => 'Martes',
            'estado' => Grupo::ESTADO_CERRADO,
        ]);

        $this->grupoCurso = Grupo::create([
            'materia_id' => $matExcel->id,
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoCurso->id,
            'semestre' => 1,
            'anio' => 2027,
            'fecha_creacion' => '2027-02-01',
            'hora_inicio' => '18:00:00',
            'hora_fin' => '20:00:00',
            'jornada' => 'Nocturna',
            'dia_clase' => 'Jueves',
            'estado' => Grupo::ESTADO_ACTIVO,
        ]);

        $this->grupoActivo->estudiantes()->attach($this->estudiante->id);
        $this->grupoCerrado->estudiantes()->attach($this->estudiante->id);
        $this->grupoCurso->estudiantes()->attach($this->estudiante->id);

        ProgramaEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'programa_id' => $this->programa->id,
            'estudiante_id' => $this->estudiante->id,
            'periodo_id' => $this->periodoActivo->id,
            'ciclo_cursando' => 4,
            'matriculado_at' => now(),
        ]);

        DocenteEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante->id,
            'estado_matricula' => DocenteEstudiante::ESTADO_MATRICULADO,
            'programa_id' => $this->programa->id,
            'ciclo_cursando' => 4,
        ]);
    }

    public function test_autorizacion_y_aislamiento_entre_docentes_en_perfil_y_pdfs(): void
    {
        $this->get(route('docente.estudiantes.perfil', $this->estudiante->id))
            ->assertRedirect('/login');

        $this->actingAs($this->estudiante->user)
            ->get(route('docente.estudiantes.perfil', $this->estudiante->id))
            ->assertForbidden();

        $this->actingAs($this->userDocenteB)
            ->get(route('docente.estudiantes.perfil', $this->estudiante->id))
            ->assertForbidden();

        $this->actingAs($this->userDocenteB)
            ->get(route('docente.estudiantes.perfil.pdf', $this->estudiante->id))
            ->assertForbidden();

        // Docente A sí accede al perfil y al PDF de ficha
        $this->actingAs($this->userDocenteA)
            ->get(route('docente.estudiantes.perfil', $this->estudiante->id))
            ->assertOk()
            ->assertSee('Juan David Perez');

        $pdf = $this->actingAs($this->userDocenteA)
            ->get(route('docente.estudiantes.perfil.pdf', $this->estudiante->id));

        $pdf->assertOk();
        $pdf->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
    }

    public function test_informacion_personal_y_edicion_completa(): void
    {
        Livewire::actingAs($this->userDocenteA)
            ->test(EstudiantePerfil::class, ['estudianteId' => $this->estudiante->id])
            ->assertSee('Planeta Rica, Córdoba')
            ->assertSee('EPS Sanitas')
            ->assertSee('Calle 15 # 12-45')
            ->call('abrirModalEditarPerfil')
            ->set('formLugarNacimiento', 'Montería, Córdoba')
            ->set('formCiudad', 'Montería')
            ->set('formEstrato', 'Estrato 3')
            ->set('formContactoEmergencia', 'Martha Pérez (Madre)')
            ->set('formCelularEmergencia', '3159876543')
            ->call('guardarPerfilCompleto')
            ->assertHasNoErrors()
            ->assertSee('Montería, Córdoba')
            ->assertSee('Estrato 3')
            ->assertSee('Martha Pérez (Madre)');

        $est = $this->estudiante->fresh();
        $this->assertSame('Montería, Córdoba', $est->datos_perfil['lugar_nacimiento'] ?? null);
        $this->assertSame('Estrato 3', $est->datos_perfil['estrato'] ?? null);

        // Con Cobros activo, el modal muestra el semestre como etiqueta no editable y lo conserva
        ConfiguracionCobro::updateOrCreate(
            ['docente_id' => $this->docenteA->id],
            ['modulo_activo' => true]
        );

        Livewire::actingAs($this->userDocenteA)
            ->test(EstudiantePerfil::class, ['estudianteId' => $this->estudiante->id])
            ->call('abrirModalEditarPerfil')
            ->assertSee('Sem. 4')
            ->assertSee('Solo se cambia desde Matrícula')
            ->set('formCelular', '3004445566')
            ->call('guardarPerfilCompleto')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('programa_estudiantes', [
            'estudiante_id' => $this->estudiante->id,
            'programa_id' => $this->programa->id,
            'ciclo_cursando' => 4,
        ]);
        $this->assertDatabaseHas('docente_estudiantes', [
            'estudiante_id' => $this->estudiante->id,
            'docente_id' => $this->docenteA->id,
            'ciclo_cursando' => 4,
        ]);
    }

    public function test_notas_y_calificaciones_segun_cobros_activo_o_desactivado_y_cursos_planos(): void
    {
        $evProg = Evaluacion::create(['grupo_id' => $this->grupoActivo->id, 'nombre' => 'P1', 'tipo' => 'parcial', 'porcentaje' => 100]);
        Calificacion::create(['evaluacion_id' => $evProg->id, 'estudiante_id' => $this->estudiante->id, 'nota' => 4.6]);

        PeriodoCierreActa::create([
            'periodo_id' => $this->periodoCerrado->id,
            'grupo_id' => $this->grupoCerrado->id,
            'estudiante_id' => $this->estudiante->id,
            'docente_id' => $this->docenteA->id,
            'evaluaciones_snapshot' => [],
            'nota_definitiva_original' => 4.2,
            'nota_minima_aprobatoria' => 3.0,
            'aprobado_original' => true,
            'nota_final_efectiva' => 4.2,
            'aprobado_final' => true,
            'cerrado_at' => now(),
        ]);

        $evExcel = Evaluacion::create(['grupo_id' => $this->grupoCurso->id, 'nombre' => 'Examen', 'tipo' => 'parcial', 'porcentaje' => 100]);
        Calificacion::create(['evaluacion_id' => $evExcel->id, 'estudiante_id' => $this->estudiante->id, 'nota' => 2.4]);

        Asistencia::create([
            'grupo_id' => $this->grupoActivo->id,
            'estudiante_id' => $this->estudiante->id,
            'fecha' => '2027-02-01',
            'presente' => 'presente',
        ]);

        // Caso 1: Cobros DESACTIVADO -> muestra nombre del estudiante, no pestaña Estado de Cuenta
        ConfiguracionCobro::create(['docente_id' => $this->docenteA->id, 'modulo_activo' => false]);

        Livewire::actingAs($this->userDocenteA)
            ->test(EstudiantePerfil::class, ['estudianteId' => $this->estudiante->id])
            ->assertDontSee('Estado de Cuenta')
            ->call('cambiarTab', 'notas')
            ->assertSee('Resumen académico del estudiante')
            ->assertSee('Semestre 1 - 2027')
            ->assertSee('Semestre 2 - 2026')
            ->assertSee('Algoritmos')
            ->assertSee('Cursos cortos y Diplomados')
            ->assertSee('Excel Avanzado')
            ->assertSee('2.40')
            ->assertSee('Reprobada')
            ->assertSee('Aprobada')
            ->assertSee('100.0%');

        // Caso 2: Cobros ACTIVADO -> muestra nombre del programa en la tarjeta superior
        ConfiguracionCobro::where('docente_id', $this->docenteA->id)->update(['modulo_activo' => true]);

        Livewire::actingAs($this->userDocenteA)
            ->test(EstudiantePerfil::class, ['estudianteId' => $this->estudiante->id])
            ->assertSee('Estado de Cuenta')
            ->call('cambiarTab', 'notas')
            ->assertSee('Programa académico')
            ->assertSee('Ingeniería de Sistemas');
    }

    public function test_estado_de_cuenta_paz_y_salvo_y_recibo_consolidado_con_pdf(): void
    {
        ConfiguracionCobro::create(['docente_id' => $this->docenteA->id, 'modulo_activo' => true]);

        $tarifa = TarifaCobro::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoActivo->id,
            'programa_id' => $this->programa->id,
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula 2027-1',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_PROGRAMA,
            'activa' => true,
        ]);

        $cobro = CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifa->id,
            'estudiante_id' => $this->estudiante->id,
            'etiqueta_concepto' => 'Matrícula 2027-1',
            'valor_original' => 500000,
            'valor_neto' => 500000,
            'pagado' => 300000,
            'saldo' => 200000,
            'estado' => CobroEstudiante::ESTADO_ABONO,
        ]);

        PagoCobro::create([
            'numero_recibo' => 'REC-2027-001',
            'docente_id' => $this->docenteA->id,
            'cobro_estudiante_id' => $cobro->id,
            'estudiante_id' => $this->estudiante->id,
            'tarifa_cobro_id' => $tarifa->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 300000,
            'fecha_pago' => '2027-01-20',
            'metodo_pago' => PagoCobro::METODO_TRANSFERENCIA,
            'estado' => PagoCobro::ESTADO_APROBADO,
        ]);

        // Con saldo pendiente > 0, no deja emitir Paz y Salvo, pero sí Recibo Consolidado
        Livewire::actingAs($this->userDocenteA)
            ->test(EstudiantePerfil::class, ['estudianteId' => $this->estudiante->id])
            ->call('cambiarTab', 'cuenta')
            ->assertSee('REC-2027-001')
            ->call('abrirModalPazYSalvo')
            ->call('emitirPazYSalvo')
            ->assertHasErrors(['pazYSalvo'])
            ->call('abrirModalReciboConsolidado')
            ->set('reciboConsolidadoObservacion', 'Acumulado enero')
            ->call('emitirReciboConsolidado')
            ->assertHasNoErrors();

        $reciboCon = EstudianteReciboConsolidado::first();
        $this->assertNotNull($reciboCon);
        $this->assertSame(300000, $reciboCon->total_pagado);

        // Docente B no puede ver el recibo consolidado
        $this->actingAs($this->userDocenteB)
            ->get(route('docente.estudiantes.recibo-consolidado.ver', $reciboCon->id))
            ->assertForbidden();

        // Docente A sí imprime PDF
        $respRec = $this->actingAs($this->userDocenteA)
            ->get(route('docente.estudiantes.recibo-consolidado.ver', $reciboCon->id));
        $respRec->assertOk();
        $respRec->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('application/pdf', (string) $respRec->headers->get('Content-Type'));

        // Saldar deuda -> ahora sí emite Paz y Salvo
        $cobro->update(['pagado' => 500000, 'saldo' => 0, 'estado' => CobroEstudiante::ESTADO_AL_DIA]);

        Livewire::actingAs($this->userDocenteA)
            ->test(EstudiantePerfil::class, ['estudianteId' => $this->estudiante->id])
            ->call('cambiarTab', 'cuenta')
            ->call('abrirModalPazYSalvo')
            ->set('pysConcepto', 'Paz y Salvo 2027-1')
            ->call('emitirPazYSalvo')
            ->assertHasNoErrors();

        $ps = EstudiantePazYSalvo::first();
        $this->assertNotNull($ps);
        $this->assertSame(500000, $ps->total_pagado);

        // Docente B no puede imprimir Paz y Salvo ajeno
        $this->actingAs($this->userDocenteB)
            ->get(route('docente.estudiantes.paz-salvo.ver', $ps->id))
            ->assertForbidden();

        $respPs = $this->actingAs($this->userDocenteA)
            ->get(route('docente.estudiantes.paz-salvo.ver', $ps->id));
        $respPs->assertOk();
        $respPs->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('application/pdf', (string) $respPs->headers->get('Content-Type'));
    }

    public function test_documentos_subida_visualizacion_descarga_aislamiento_y_eliminacion(): void
    {
        $archivo = UploadedFile::fake()->create('cedula.pdf', 120, 'application/pdf');

        Livewire::actingAs($this->userDocenteA)
            ->test(EstudiantePerfil::class, ['estudianteId' => $this->estudiante->id])
            ->call('cambiarTab', 'documentos')
            ->set('docCategoria', EstudianteDocumento::CATEGORIA_FOTOCOPIA_CEDULA)
            ->set('docTitulo', 'Fotocopia de cédula 150%')
            ->set('documentoArchivo', $archivo)
            ->call('subirDocumento')
            ->assertHasNoErrors()
            ->assertSee('Fotocopia de cédula 150%');

        $doc = EstudianteDocumento::first();
        $this->assertNotNull($doc);
        Storage::disk('local')->assertExists($doc->archivo_ruta);

        // Docente B bloqueado (403)
        $this->actingAs($this->userDocenteB)
            ->get(route('docente.estudiantes.documento.ver', $doc->id))
            ->assertForbidden();

        // Docente A ve y descarga
        $this->actingAs($this->userDocenteA)
            ->get(route('docente.estudiantes.documento.ver', $doc->id))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($this->userDocenteA)
            ->get(route('docente.estudiantes.documento.descargar', $doc->id))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Eliminar limpia BD y disco privado
        Livewire::actingAs($this->userDocenteA)
            ->test(EstudiantePerfil::class, ['estudianteId' => $this->estudiante->id])
            ->call('cambiarTab', 'documentos')
            ->call('solicitarEliminarDocumento', $doc->id, $doc->titulo)
            ->call('confirmarEliminarDocumento');

        $this->assertDatabaseMissing('estudiante_documentos', ['id' => $doc->id]);
        Storage::disk('local')->assertMissing($doc->archivo_ruta);
    }

    public function test_seguimiento_muestra_observaciones_y_reportes_bidireccionales(): void
    {
        ReporteDocente::create([
            'docente_id' => $this->docenteA->id,
            'destinatario_tipo' => ReporteDocente::DESTINATARIO_INDIVIDUAL,
            'estudiante_id' => $this->estudiante->id,
            'tipo' => ReporteDocente::TIPO_FELICITACION,
            'mensaje' => 'Gran desempeño en el laboratorio.',
            'estado' => ReporteDocente::ESTADO_ENVIADO,
        ]);

        ReporteDocente::create([
            'docente_id' => $this->docenteA->id,
            'destinatario_tipo' => ReporteDocente::DESTINATARIO_GRUPO,
            'grupo_id' => $this->grupoActivo->id,
            'tipo' => ReporteDocente::TIPO_ALERTA_ACADEMICA,
            'mensaje' => 'Recordatorio de entrega del proyecto.',
            'estado' => ReporteDocente::ESTADO_ENVIADO,
        ]);

        ReporteEstudiante::create([
            'estudiante_id' => $this->estudiante->id,
            'docente_id' => $this->docenteA->id,
            'grupo_id' => $this->grupoActivo->id,
            'tipo' => ReporteEstudiante::TIPO_INASISTENCIA,
            'fecha_evento' => '2027-02-05',
            'mensaje' => 'Cita médica en la mañana.',
            'estado' => ReporteEstudiante::ESTADO_APROBADO,
            'respuesta_docente' => 'Excusa aprobada.',
        ]);

        Livewire::actingAs($this->userDocenteA)
            ->test(EstudiantePerfil::class, ['estudianteId' => $this->estudiante->id])
            ->call('cambiarTab', 'seguimiento')
            ->assertSee('Gran desempeño en el laboratorio.')
            ->assertSee('Recordatorio de entrega del proyecto.')
            ->assertSee('Cita médica en la mañana.')
            ->assertSee('Excusa aprobada.')
            ->set('obsTipo', 'academica')
            ->set('obsContenido', 'Compromiso de tutoría el viernes.')
            ->call('guardarObservacion')
            ->assertHasNoErrors()
            ->assertSee('Compromiso de tutoría el viernes.');

        $this->assertDatabaseHas('estudiante_observaciones', [
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante->id,
            'contenido' => 'Compromiso de tutoría el viernes.',
        ]);
    }

    public function test_ciclo_cerrado_no_se_mezcla_con_periodo_activo_ni_promedio_actual(): void
    {
        $userSoloHist = User::factory()->create([
            'name' => 'Oscar Historico',
            'email' => 'oscar.hist@aula.edu',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $estHist = Estudiante::create([
            'user_id' => $userSoloHist->id,
            'tipo_documento' => 'CC',
            'documento_identidad' => '1088000111',
        ]);

        // Solo inscrito en el grupo cerrado 2026-2
        $this->grupoCerrado->estudiantes()->attach($estHist->id);

        PeriodoCierreActa::create([
            'periodo_id' => $this->periodoCerrado->id,
            'grupo_id' => $this->grupoCerrado->id,
            'estudiante_id' => $estHist->id,
            'docente_id' => $this->docenteA->id,
            'evaluaciones_snapshot' => [],
            'nota_definitiva_original' => 1.9,
            'nota_minima_aprobatoria' => 3.0,
            'aprobado_original' => false,
            'nota_final_efectiva' => 1.9,
            'aprobado_final' => false,
            'cerrado_at' => now(),
        ]);

        $service = app(EstudiantePerfilService::class);
        $perfil = $service->cargarPerfilCompleto($this->docenteA, $estHist->id);

        $this->assertNull($perfil['notas_calificaciones']['resumen']['promedio_general']);
        $this->assertSame(1.9, $perfil['notas_calificaciones']['resumen']['promedio_historico']);
        $this->assertSame(0, $perfil['notas_calificaciones']['resumen']['materias_en_curso']);
        $this->assertCount(0, $perfil['notas_calificaciones']['periodos_activos_lista']);
        $this->assertCount(1, $perfil['notas_calificaciones']['periodos_cerrados_lista']);

        Livewire::actingAs($this->userDocenteA)
            ->test(EstudiantePerfil::class, ['estudianteId' => $estHist->id])
            ->call('cambiarTab', 'notas')
            ->assertSee('Sin asignaturas inscritas en el período activo')
            ->assertSee('Promedio histórico (ciclos cerrados):')
            ->assertSee('1.90')
            ->assertSee('Historial de ciclos anteriores (cerrados)')
            ->assertSee('Ciclo cerrado · Histórico');
    }

    public function test_estado_cuenta_no_duplica_programa_con_contado_o_mensualidades_genericas_y_asigna_cobro(): void
    {
        ConfiguracionCobro::create(['docente_id' => $this->docenteA->id, 'modulo_activo' => true]);

        $tarifaPrograma = TarifaCobro::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoActivo->id,
            'programa_id' => $this->programa->id,
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Administrador web',
            'valor' => 650000,
            'alcance' => TarifaCobro::ALCANCE_PROGRAMA,
            'activa' => true,
        ]);

        $tarifaMatricula = TarifaCobro::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoActivo->id,
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula',
            'valor' => 67500,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => true,
        ]);

        $tarifaContadoGenerica = TarifaCobro::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoActivo->id,
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => true,
        ]);

        $tarifaMensualidadGenerica = TarifaCobro::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoActivo->id,
            'tarifa_origen_id' => $tarifaContadoGenerica->id,
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad',
            'valor' => 500000,
            'numero_cuotas' => 4,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => true,
        ]);

        $tarifaCargoExtra = TarifaCobro::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoActivo->id,
            'tipo' => TarifaCobro::TIPO_OTRO,
            'nombre' => 'Carnet estudiantil',
            'valor' => 25000,
            'alcance' => TarifaCobro::ALCANCE_SOLICITUD_INDIVIDUAL,
            'activa' => true,
        ]);

        // Crear cobros (incluyendo duplicados genéricos legados en BD)
        CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaPrograma->id,
            'estudiante_id' => $this->estudiante->id,
            'etiqueta_concepto' => 'Administrador web',
            'valor_original' => 650000,
            'valor_neto' => 650000,
            'pagado' => 0,
            'saldo' => 650000,
            'estado' => CobroEstudiante::ESTADO_EN_ESPERA,
        ]);

        $cobroMat = CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaMatricula->id,
            'estudiante_id' => $this->estudiante->id,
            'etiqueta_concepto' => 'Matrícula',
            'valor_original' => 67500,
            'valor_neto' => 67500,
            'pagado' => 67500,
            'saldo' => 0,
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);

        PagoCobro::create([
            'numero_recibo' => 'REC-MAT-001',
            'docente_id' => $this->docenteA->id,
            'cobro_estudiante_id' => $cobroMat->id,
            'estudiante_id' => $this->estudiante->id,
            'tarifa_cobro_id' => $tarifaMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 67500,
            'fecha_pago' => '2027-01-10',
            'metodo_pago' => PagoCobro::METODO_NEQUI_DAVIPLATA,
            'estado' => PagoCobro::ESTADO_APROBADO,
        ]);

        // Duplicados genéricos sin pagar
        CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaContadoGenerica->id,
            'estudiante_id' => $this->estudiante->id,
            'etiqueta_concepto' => 'Contado',
            'valor_original' => 500000,
            'valor_neto' => 500000,
            'pagado' => 0,
            'saldo' => 500000,
            'estado' => CobroEstudiante::ESTADO_EN_ESPERA,
        ]);
        for ($i = 1; $i <= 4; $i++) {
            CobroEstudiante::create([
                'docente_id' => $this->docenteA->id,
                'tarifa_cobro_id' => $tarifaMensualidadGenerica->id,
                'estudiante_id' => $this->estudiante->id,
                'numero_cuota' => $i,
                'total_cuotas' => 4,
                'etiqueta_concepto' => "Mensualidad — Cuota {$i}/4",
                'valor_original' => 125000,
                'valor_neto' => 125000,
                'pagado' => 0,
                'saldo' => 125000,
                'estado' => CobroEstudiante::ESTADO_EN_ESPERA,
            ]);
        }

        $perfil = app(EstudiantePerfilService::class)->cargarPerfilCompleto($this->docenteA, $this->estudiante->id);

        // Debe sumar ÚNICAMENTE Programa (650.000) + Matrícula (67.500) = 717.500
        $this->assertSame(717500, $perfil['estado_cuenta']['resumen']['total_facturado']);
        $this->assertSame(67500, $perfil['estado_cuenta']['resumen']['total_pagado']);
        $this->assertSame(650000, $perfil['estado_cuenta']['resumen']['saldo_pendiente']);
        $this->assertCount(2, $perfil['estado_cuenta']['cobros']);

        // Asignar cargo adicional directamente al estudiante desde el perfil
        Livewire::actingAs($this->userDocenteA)
            ->test(EstudiantePerfil::class, ['estudianteId' => $this->estudiante->id])
            ->call('cambiarTab', 'cuenta')
            ->assertSee('$717.500')
            ->assertDontSee('Mensualidad — Cuota 1/4')
            ->call('abrirModalAsignarCobro')
            ->set('cobroAsignarTarifaId', (string) $tarifaCargoExtra->id)
            ->call('asignarCobroAlEstudiante')
            ->assertHasNoErrors()
            ->assertSee('Carnet estudiantil')
            ->assertSee('$742.500');
    }

    public function test_tarifa_de_periodo_nuevo_no_se_asigna_a_grupos_cerrados(): void
    {
        ConfiguracionCobro::create(['docente_id' => $this->docenteA->id, 'modulo_activo' => true]);

        $userCerrado = User::factory()->create([
            'name' => 'Alumno Cerrado',
            'email' => 'cerrado@aula.edu',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $estCerrado = Estudiante::create(['user_id' => $userCerrado->id]);
        $this->grupoCerrado->estudiantes()->attach($estCerrado->id);

        $tarifa2027 = TarifaCobro::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoActivo->id,
            'tipo' => TarifaCobro::TIPO_OTRO,
            'nombre' => 'Cargo 2027',
            'valor' => 50000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => true,
        ]);

        app(CobrosService::class)->sincronizarCobrosParaTarifa($this->docenteA, $tarifa2027);

        $this->assertDatabaseMissing('cobros_estudiantes', [
            'tarifa_cobro_id' => $tarifa2027->id,
            'estudiante_id' => $estCerrado->id,
        ]);
    }
}
