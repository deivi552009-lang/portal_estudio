<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\ConfiguracionInasistencias;
use App\Livewire\Docente\ConfiguracionPeriodos;
use App\Livewire\Docente\ConfiguracionPonderaciones;
use App\Livewire\Docente\Dashboard;
use App\Livewire\Docente\GrupoActividades;
use App\Livewire\Docente\GrupoEstudiantes;
use App\Livewire\Docente\GrupoNotas;
use App\Livewire\Docente\GuiasEstudio;
use App\Livewire\Docente\QuizParciales;
use App\Livewire\Docente\Reportes;
use App\Models\Actividad;
use App\Models\Asistencia;
use App\Models\Calificacion;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\EvaluacionDigitalOpcion;
use App\Models\EvaluacionDigitalPregunta;
use App\Models\Grupo;
use App\Models\GuiaEstudio;
use App\Models\GuiaEstudioTemario;
use App\Models\Materia;
use App\Models\Periodo;
use App\Models\Programa;
use App\Models\RecursoReutilizacion;
use App\Models\ReporteDocente;
use App\Models\Role;
use App\Models\User;
use App\Services\CobrosService;
use App\Services\ContextoPeriodoDocenteService;
use App\Services\GuiaEstudioService;
use App\Services\PeriodoService;
use App\Services\ProgramaService;
use App\Services\RecursoReutilizacionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class TransicionCicloYReutilizacionTest extends TestCase
{
    use RefreshDatabase;

    private User $userDocente;

    private Docente $docente;

    private Estudiante $estudiante;

    private Periodo $periodo2026;

    private Programa $programa;

    private Materia $materiaWeb;

    private Grupo $grupo2026;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 2, 15, 10, 0, 0, 'America/Bogota'));
        Storage::fake('public');

        CobrosService::resetCacheTablas();
        ProgramaService::resetCacheTablas();
        RecursoReutilizacionService::resetCacheTablas();
        Grupo::resetCacheColumnas();
        ContextoPeriodoDocenteService::limpiarCacheMemoria();

        $rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->userDocente = User::factory()->create([
            'name' => 'Prof. Camilo',
            'role_id' => $rolDocente->id,
        ]);
        $this->docente = Docente::create(['user_id' => $this->userDocente->id]);

        $this->estudiante = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Valentina Cruz',
                'role_id' => $rolEstudiante->id,
            ])->id,
        ]);

        app(CobrosService::class)->alternarModuloActivo($this->docente, true);

        $this->periodo2026 = Periodo::create([
            'docente_id' => $this->docente->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 — 2026',
            'codigo' => '2026-1',
            'anio' => 2026,
            'numero_ciclo' => 1,
            'matricula_inicio' => '2026-01-10',
            'matricula_fin' => '2026-01-30',
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-06-15',
            'activo' => true,
        ]);

        $this->programa = Programa::create([
            'docente_id' => $this->docente->id,
            'periodo_id' => $this->periodo2026->id,
            'nombre' => 'Desarrollo Web',
            'cupos_maximos' => 25,
            'duracion_ciclos' => 4,
            'valor_cop' => 400000,
            'modalidad' => Programa::MODALIDAD_VIRTUAL_SINCRONICO,
            'activo' => true,
        ]);

        $this->materiaWeb = Materia::create(['nombre' => 'Programación Web']);

        $this->grupo2026 = Grupo::create([
            'materia_id' => $this->materiaWeb->id,
            'docente_id' => $this->docente->id,
            'periodo_id' => $this->periodo2026->id,
            'programa_id' => $this->programa->id,
            'semestre' => 1,
            'anio' => 2026,
            'aula' => 'Lab 201',
            'fecha_creacion' => '2026-02-01',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '10:00:00',
            'jornada' => 'Diurna',
            'dia_clase' => 'Lunes',
        ]);
        $this->grupo2026->estudiantes()->attach($this->estudiante->id);

        $evaluacion = Evaluacion::create([
            'grupo_id' => $this->grupo2026->id,
            'nombre' => 'Parcial 1',
            'tipo' => 'parcial',
            'porcentaje' => 40,
            'fecha' => '2026-03-10',
        ]);
        Calificacion::create([
            'evaluacion_id' => $evaluacion->id,
            'estudiante_id' => $this->estudiante->id,
            'nota' => 4.5,
        ]);
        Asistencia::create([
            'grupo_id' => $this->grupo2026->id,
            'estudiante_id' => $this->estudiante->id,
            'fecha' => '2026-02-10',
            'presente' => 'ausente',
        ]);

        ReporteDocente::create([
            'docente_id' => $this->docente->id,
            'grupo_id' => null,
            'destinatario_tipo' => ReporteDocente::DESTINATARIO_ADMINISTRACION,
            'tipo' => ReporteDocente::TIPO_ALERTA_ACADEMICA,
            'mensaje' => 'Reporte general antiguo de 2026',
            'estado' => 'enviado',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_transicion_de_ciclo_migra_programa_limpia_asignaturas_ponderaciones_dashboard_inasistencias_y_reportes(): void
    {
        $this->actingAs($this->userDocente);

        // Desactivar Semestre 1 — 2026
        Livewire::test(ConfiguracionPeriodos::class)
            ->call('alternarEstado', $this->periodo2026->id)
            ->assertHasNoErrors();

        $this->assertFalse($this->periodo2026->fresh()->activo);

        // Crear Semestre 1 — 2027 (activo)
        Livewire::test(ConfiguracionPeriodos::class)
            ->set('tarjetaCiclo', 'semestral')
            ->set('nomenclatura', 'Semestre')
            ->set('anio', 2027)
            ->set('numeroCiclo', 1)
            ->set('codigo', '2027-1')
            ->set('matriculaInicio', '2027-01-10')
            ->set('matriculaFin', '2027-01-30')
            ->set('clasesInicio', '2027-02-01')
            ->set('clasesFin', '2027-06-15')
            ->call('guardarPeriodo')
            ->assertHasNoErrors();

        $periodo2027 = Periodo::query()->where('codigo', '2027-1')->firstOrFail();

        // 1) El programa NO se borra ni se duplica: conserva ID y cambia su ciclo a 2027
        $this->assertSame(1, Programa::query()->where('docente_id', $this->docente->id)->count());
        $this->assertSame($periodo2027->id, $this->programa->fresh()->periodo_id);

        // 2) Se crea asignatura limpia en 2027 con nombre y programa asociados, sin estudiantes ni horario ni ponderaciones
        $grupo2027 = Grupo::query()
            ->where('docente_id', $this->docente->id)
            ->where('periodo_id', $periodo2027->id)
            ->firstOrFail();

        $this->assertSame($this->materiaWeb->id, $grupo2027->materia_id);
        $this->assertSame($this->programa->id, $grupo2027->programa_id);
        $this->assertNull($grupo2027->aula);
        $this->assertNull($grupo2027->hora_inicio);
        $this->assertNull($grupo2027->hora_fin);
        $this->assertSame(0, $grupo2027->estudiantes()->count());
        $this->assertSame(0, $grupo2027->evaluaciones()->count());

        // 3) Ponderaciones muestra solo la asignatura del nuevo ciclo y 0% asignado
        Livewire::test(ConfiguracionPonderaciones::class)
            ->assertSee('Programación Web')
            ->assertSee('Semestre 1 — 2027')
            ->assertDontSee('Semestre 1 — 2026')
            ->assertSee('Sin actividades configuradas')
            ->assertSee('0 registradas');

        // 4) Notas arranca limpia (sin evaluaciones ni estudiantes de 2026)
        Livewire::test(GrupoNotas::class, ['grupoId' => $grupo2027->id])
            ->assertDontSee('Parcial 1')
            ->assertDontSee('Valentina Cruz');

        // 5) Asignaturas muestra la materia limpia con el programa y ciclo 2027
        Livewire::test(GrupoEstudiantes::class)
            ->assertSee('Programación Web')
            ->assertSee('Desarrollo Web')
            ->assertSee('Semestre 1 — 2027');

        // 6) Dashboard muestra 0 estudiantes y 0 talleres en el nuevo ciclo
        Livewire::test(Dashboard::class)
            ->assertSet('totalEstudiantes', 0)
            ->assertSet('totalTalleres', 0);

        // 7) Configuración de Inasistencias no arrastra estudiantes ni ausencias de 2026
        Livewire::test(ConfiguracionInasistencias::class)
            ->assertSet('resumenEstudiantes', [])
            ->assertDontSee('Valentina Cruz');

        // 8) Reportes no arrastra reportes generales (grupo_id = null) creados antes del inicio de 2027
        Livewire::test(Reportes::class)
            ->assertSet('reportesCargados', [])
            ->assertSet('reportesEnviadosCargados', []);
    }

    public function test_reutilizar_actividades_quizzes_y_guias_sin_duplicar_archivo_y_con_etiqueta(): void
    {
        $periodo2027 = Periodo::create([
            'docente_id' => $this->docente->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 — 2027',
            'codigo' => '2027-1-R',
            'anio' => 2027,
            'numero_ciclo' => 1,
            'matricula_inicio' => '2027-01-10',
            'matricula_fin' => '2027-01-30',
            'clases_inicio' => '2027-02-01',
            'clases_fin' => '2027-06-15',
            'activo' => true,
        ]);

        $grupo2027 = Grupo::create([
            'materia_id' => $this->materiaWeb->id,
            'docente_id' => $this->docente->id,
            'periodo_id' => $periodo2027->id,
            'programa_id' => $this->programa->id,
            'semestre' => 1,
            'anio' => 2027,
            'fecha_creacion' => '2027-02-01',
        ]);

        // Crear archivos físicos simulados en el ciclo 2026
        Storage::fake('local');
        Storage::disk('public')->put('actividades/taller-html.pdf', 'contenido-taller');
        Storage::disk('public')->put('guias_estudio/guia-css.pdf', 'contenido-guia');
        $rutaImagenGuia = 'guias_estudio_imagenes/guia-demo/img1.png';
        $rutaImagenEval = 'evaluaciones_digitales_imagenes/evaluacion-99/img1.png';
        Storage::disk('local')->put($rutaImagenGuia, 'png-guia');
        Storage::disk('local')->put($rutaImagenEval, 'png-eval');

        $actividad2026 = Actividad::create([
            'grupo_id' => $this->grupo2026->id,
            'tipo' => 'Taller',
            'titulo' => 'Taller HTML Semántico',
            'descripcion' => 'Construye una página accesible.',
            'fecha_limite' => '2026-03-01',
            'hora_limite' => '23:59',
            'archivo' => 'actividades/taller-html.pdf',
            'es_individual' => false,
        ]);

        $recursoVisual = ['tipo' => 'diagrama', 'titulo' => 'Estructura DOM'];
        $eval2026 = EvaluacionDigital::create([
            'grupo_id' => $this->grupo2026->id,
            'tipo' => EvaluacionDigital::TIPO_QUIZ,
            'titulo' => 'Quiz HTML5',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-03-05',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '08:45:00',
            'estado' => EvaluacionDigital::ESTADO_PUBLICADA,
            'publicada_at' => '2026-03-05 07:00:00',
            'imagenes_adjuntas' => [
                [
                    'nombre' => 'img1',
                    'clave' => 'img1',
                    'ruta' => $rutaImagenEval,
                    'mime' => 'image/png',
                    'nombre_original' => 'dom.png',
                    'tamano_bytes' => 8,
                ],
            ],
        ]);
        $preg = EvaluacionDigitalPregunta::create([
            'evaluacion_digital_id' => $eval2026->id,
            'orden' => 1,
            'tipo' => EvaluacionDigitalPregunta::TIPO_MULTIPLE,
            'enunciado' => '¿Qué etiqueta define el encabezado principal?',
            'recurso_visual' => $recursoVisual,
        ]);
        EvaluacionDigitalOpcion::create([
            'pregunta_id' => $preg->id,
            'texto' => '<h1>',
            'es_correcta' => true,
            'orden' => 1,
        ]);

        $guia2026 = GuiaEstudio::create([
            'grupo_id' => $this->grupo2026->id,
            'docente_id' => $this->docente->id,
            'titulo' => 'Guía CSS Grid',
            'descripcion' => 'Fundamentos de CSS Grid.',
            'tema' => 'CSS Layout',
            'tipo_recurso' => GuiaEstudio::TIPO_ARCHIVO,
            'archivo' => 'guias_estudio/guia-css.pdf',
            'archivo_nombre' => 'guia-css.pdf',
            'archivo_extension' => 'pdf',
            'archivo_tamano' => 1200,
            'imagenes_adjuntas' => [
                [
                    'clave' => 'img1',
                    'ruta' => $rutaImagenGuia,
                    'nombre' => 'grid.png',
                    'titulo' => 'Ejemplo Grid',
                    'mime' => 'image/png',
                ],
            ],
            'estado' => GuiaEstudio::ESTADO_PUBLICADA,
            'es_individual' => false,
        ]);

        GuiaEstudioTemario::create([
            'guia_estudio_id' => $guia2026->id,
            'docente_id' => $this->docente->id,
            'resumen' => 'Resumen de CSS Grid.',
            'enfoque' => 'Práctico',
            'unidades' => [
                ['titulo' => 'Unidad 1', 'temas' => ['Filas', 'Columnas']],
            ],
            'unidades_count' => 1,
            'temas_count' => 2,
            'horas_estimadas' => 4,
            'generado_por_ia' => true,
        ]);

        // Desactivar ciclo 2026 (modo solo lectura)
        $this->periodo2026->update(['activo' => false]);
        $this->grupo2026->update(['estado' => Grupo::ESTADO_CERRADO]);

        $this->actingAs($this->userDocente);
        session([
            ContextoPeriodoDocenteService::SESSION_ANIO => 2026,
            ContextoPeriodoDocenteService::SESSION_PERIODO_ID => $this->periodo2026->id,
        ]);

        // 1) Reutilizar ACTIVIDAD: rechaza fecha inválida sin 500 y reutiliza con fecha válida
        Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupo2026->id])
            ->assertSee('Reutilizar')
            ->call('abrirModalReutilizar', $actividad2026->id)
            ->set('reutilizarPeriodoDestinoId', (string) $periodo2027->id)
            ->set('reutilizarGrupoDestinoId', (string) $grupo2027->id)
            ->set('reutilizarFechaLimite', 'fecha-invalida')
            ->call('confirmarReutilizar')
            ->assertHasErrors(['reutilizar']);

        Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupo2026->id])
            ->assertSee('Reutilizar')
            ->call('abrirModalReutilizar', $actividad2026->id)
            ->set('reutilizarPeriodoDestinoId', (string) $periodo2027->id)
            ->set('reutilizarGrupoDestinoId', (string) $grupo2027->id)
            ->set('reutilizarFechaLimite', '2027-03-10')
            ->call('confirmarReutilizar')
            ->assertHasNoErrors()
            ->assertSee('Reutilizado en Semestre 1 — 2027');

        $actividad2027 = Actividad::query()
            ->where('grupo_id', $grupo2027->id)
            ->firstOrFail();
        $this->assertSame('actividades/taller-html.pdf', $actividad2027->archivo);
        $this->assertCount(1, Storage::disk('public')->allFiles('actividades'));

        // Bloquea reutilización duplicada en la misma asignatura/ciclo
        Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupo2026->id])
            ->call('abrirModalReutilizar', $actividad2026->id)
            ->set('reutilizarPeriodoDestinoId', (string) $periodo2027->id)
            ->set('reutilizarGrupoDestinoId', (string) $grupo2027->id)
            ->call('confirmarReutilizar')
            ->assertHasErrors(['reutilizar']);

        // 2) Reutilizar QUIZ desde ciclo cerrado 2026 hacia 2027
        Livewire::test(QuizParciales::class)
            ->assertSee('Reutilizar')
            ->call('abrirModalReutilizar', $eval2026->id)
            ->set('reutilizarPeriodoDestinoId', (string) $periodo2027->id)
            ->set('reutilizarGrupoDestinoId', (string) $grupo2027->id)
            ->call('confirmarReutilizar')
            ->assertHasNoErrors()
            ->assertSee('Reutilizado en Semestre 1 — 2027');

        $eval2027 = EvaluacionDigital::query()
            ->where('grupo_id', $grupo2027->id)
            ->firstOrFail();
        $this->assertSame(EvaluacionDigital::ESTADO_BORRADOR, $eval2027->estado);
        $this->assertSame(1, $eval2027->preguntas()->count());
        $this->assertSame($recursoVisual, $eval2027->preguntas()->firstOrFail()->recurso_visual);
        $this->assertSame($rutaImagenEval, $eval2027->imagenesAdjuntasLista()[0]['ruta'] ?? null);

        // 3) Reutilizar GUÍA desde ciclo cerrado 2026 hacia 2027 (incluye temario e imagen compartida)
        Livewire::test(GuiasEstudio::class)
            ->assertSee('Reutilizar')
            ->call('abrirModalReutilizar', $guia2026->id)
            ->set('reutilizarPeriodoDestinoId', (string) $periodo2027->id)
            ->set('reutilizarGrupoDestinoId', (string) $grupo2027->id)
            ->set('reutilizarPublicarInmediatamente', true)
            ->call('confirmarReutilizar')
            ->assertHasNoErrors()
            ->assertSee('Reutilizado en Semestre 1 — 2027');

        $guia2027 = GuiaEstudio::query()
            ->with('temario')
            ->where('grupo_id', $grupo2027->id)
            ->firstOrFail();
        $this->assertSame('guias_estudio/guia-css.pdf', $guia2027->archivo);
        $this->assertSame(GuiaEstudio::ESTADO_PUBLICADA, $guia2027->estado);
        $this->assertCount(1, Storage::disk('public')->allFiles('guias_estudio'));
        $this->assertNotNull($guia2027->temario);
        $this->assertSame($this->docente->id, (int) $guia2027->temario->docente_id);
        $this->assertSame('Resumen de CSS Grid.', $guia2027->temario->resumen);
        $this->assertSame('Práctico', $guia2027->temario->enfoque);
        $this->assertSame(1, (int) $guia2027->temario->unidades_count);
        $this->assertSame(2, (int) $guia2027->temario->temas_count);
        $this->assertSame(4, (int) $guia2027->temario->horas_estimadas);
        $this->assertSame($rutaImagenGuia, $guia2027->imagenesAdjuntasLista()[0]['ruta'] ?? null);

        // 4) Eliminar la actividad, borrador y guía reutilizados en 2027 NO borra archivos ni imágenes compartidas
        session([
            ContextoPeriodoDocenteService::SESSION_ANIO => 2027,
            ContextoPeriodoDocenteService::SESSION_PERIODO_ID => $periodo2027->id,
        ]);

        Livewire::test(GrupoActividades::class, ['grupoId' => $grupo2027->id])
            ->call('solicitarEliminacion', $actividad2027->id)
            ->call('eliminarActividad');

        $this->assertNull(Actividad::find($actividad2027->id));
        $this->assertTrue(Storage::disk('public')->exists('actividades/taller-html.pdf'));
        $this->assertDatabaseMissing('recurso_reutilizaciones', [
            'recurso_tipo' => RecursoReutilizacion::TIPO_ACTIVIDAD,
            'destino_id' => $actividad2027->id,
        ]);

        Livewire::test(QuizParciales::class)
            ->call('solicitarEliminarBorrador', $eval2027->id)
            ->call('eliminarBorrador', $eval2027->id);

        $this->assertNull(EvaluacionDigital::find($eval2027->id));
        $this->assertTrue(Storage::disk('local')->exists($rutaImagenEval));

        app(GuiaEstudioService::class)->eliminar($guia2027, $this->docente);
        $this->assertNull(GuiaEstudio::find($guia2027->id));
        $this->assertTrue(Storage::disk('public')->exists('guias_estudio/guia-css.pdf'));
        $this->assertTrue(Storage::disk('local')->exists($rutaImagenGuia));
    }

    public function test_dashboard_muestra_etiqueta_ciclo_y_servicios_respetan_tipo_ciclo_y_movimiento_de_programa(): void
    {
        $this->actingAs($this->userDocente);

        // 1) Dashboard muestra etiquetaCiclo() aunque las columnas heredadas anio/semestre difieran
        $periodo2027 = Periodo::create([
            'docente_id' => $this->docente->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 — 2027',
            'codigo' => '2027-1',
            'anio' => 2027,
            'numero_ciclo' => 1,
            'matricula_inicio' => '2027-01-10',
            'matricula_fin' => '2027-01-30',
            'clases_inicio' => '2027-02-01',
            'clases_fin' => '2027-06-15',
            'activo' => true,
            'configuracion_reglas' => [
                'ciclo_vida' => ['materias_inicializadas' => true],
            ],
        ]);

        $grupoEtiqueta = Grupo::create([
            'materia_id' => $this->materiaWeb->id,
            'docente_id' => $this->docente->id,
            'periodo_id' => $periodo2027->id,
            'programa_id' => $this->programa->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-08-01',
            'estado' => Grupo::ESTADO_ACTIVO,
        ]);

        session([
            ContextoPeriodoDocenteService::SESSION_ANIO => 2027,
            ContextoPeriodoDocenteService::SESSION_PERIODO_ID => $periodo2027->id,
        ]);

        Livewire::test(Dashboard::class)
            ->assertSee('Semestre 1 — 2027')
            ->assertDontSee('2 - 2026');

        // 2) Mover un Programa a un nuevo ciclo activo crea asignaturas limpias y preserva historial
        $periodo2027S2 = Periodo::create([
            'docente_id' => $this->docente->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 2 — 2027',
            'codigo' => '2027-2',
            'anio' => 2027,
            'numero_ciclo' => 2,
            'matricula_inicio' => '2027-07-01',
            'matricula_fin' => '2027-07-25',
            'clases_inicio' => '2027-08-01',
            'clases_fin' => '2027-11-30',
            'activo' => true,
            'configuracion_reglas' => [
                'ciclo_vida' => ['materias_inicializadas' => true],
            ],
        ]);

        app(ProgramaService::class)->guardarPrograma($this->docente, [
            'nombre' => $this->programa->nombre,
            'periodo_id' => $periodo2027S2->id,
            'cupos_maximos' => $this->programa->cupos_maximos,
            'duracion_ciclos' => 4,
            'valor_cop' => $this->programa->valor_cop,
            'modalidad' => $this->programa->modalidad,
            'descripcion' => $this->programa->descripcion,
        ], $this->programa->id);

        $grupoNuevoS2 = Grupo::query()
            ->where('docente_id', $this->docente->id)
            ->where('periodo_id', $periodo2027S2->id)
            ->firstOrFail();

        $this->assertSame($this->programa->id, (int) $grupoNuevoS2->programa_id);
        $this->assertSame(0, $grupoNuevoS2->estudiantes()->count());
        $this->assertNull($grupoNuevoS2->aula);
        $this->assertNull($grupoNuevoS2->hora_inicio);
        $this->assertNull($grupoNuevoS2->hora_fin);
        $this->assertNull($grupoNuevoS2->jornada);
        $this->assertNull($grupoNuevoS2->dia_clase);
        $this->assertSame(1, $this->grupo2026->estudiantes()->count());

        // 3) prepararMateriasLimpiasParaPeriodo prefiere origen del mismo tipo_ciclo y preserva programa ya en destino
        $periodoCurso = Periodo::create([
            'docente_id' => $this->docente->id,
            'nomenclatura' => 'Curso Corto',
            'tipo_ciclo' => Periodo::TIPO_CURSOS_CORTOS,
            'nombre' => 'Curso Excel 40h',
            'codigo' => '2028-CC1',
            'anio' => 2028,
            'numero_horas' => 40,
            'tipo_horas' => Periodo::HORAS_INTENSIVAS,
            'matricula_inicio' => '2028-01-05',
            'matricula_fin' => '2028-01-15',
            'clases_inicio' => '2028-01-20',
            'clases_fin' => '2028-02-20',
            'activo' => true,
            'configuracion_reglas' => [
                'ciclo_vida' => ['materias_inicializadas' => true],
            ],
        ]);
        $materiaCurso = Materia::create(['nombre' => 'Excel Rápido']);
        Grupo::create([
            'materia_id' => $materiaCurso->id,
            'docente_id' => $this->docente->id,
            'periodo_id' => $periodoCurso->id,
            'semestre' => 1,
            'anio' => 2028,
            'fecha_creacion' => '2028-01-20',
            'estado' => Grupo::ESTADO_ACTIVO,
        ]);

        $periodo2028S1 = Periodo::create([
            'docente_id' => $this->docente->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 — 2028',
            'codigo' => '2028-1',
            'anio' => 2028,
            'numero_ciclo' => 1,
            'matricula_inicio' => '2028-01-10',
            'matricula_fin' => '2028-01-30',
            'clases_inicio' => '2028-02-01',
            'clases_fin' => '2028-06-15',
            'activo' => true,
        ]);

        // Pre-asignar programa al periodo destino para verificar que programa_id se preserva igualmente
        $this->programa->update(['periodo_id' => $periodo2028S1->id]);

        app(PeriodoService::class)->prepararMateriasLimpiasParaPeriodo($this->docente, $periodo2028S1);

        $grupos2028 = Grupo::query()
            ->where('docente_id', $this->docente->id)
            ->where('periodo_id', $periodo2028S1->id)
            ->get();

        $this->assertCount(1, $grupos2028);
        $this->assertSame($this->materiaWeb->id, (int) $grupos2028->first()->materia_id);
        $this->assertSame($this->programa->id, (int) $grupos2028->first()->programa_id);
        $this->assertNotSame($materiaCurso->id, (int) $grupos2028->first()->materia_id);

        // 4) actualizarPeriodo sincroniza anio/semestre heredados de los grupos del periodo
        app(PeriodoService::class)->actualizarPeriodo($this->docente, $periodo2027->id, [
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 — 2027',
            'codigo' => '2027-1',
            'anio' => 2027,
            'numero_ciclo' => 1,
            'matricula_inicio' => '2027-01-10',
            'matricula_fin' => '2027-01-30',
            'clases_inicio' => '2027-02-01',
            'clases_fin' => '2027-06-15',
            'activo' => true,
        ]);
        $grupoEtiqueta->refresh();
        $this->assertSame(2027, (int) $grupoEtiqueta->anio);
        $this->assertSame(1, (int) $grupoEtiqueta->semestre);
    }
}
