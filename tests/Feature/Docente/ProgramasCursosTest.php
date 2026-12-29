<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\CobrosPagos;
use App\Livewire\Docente\GrupoEstudiantes;
use App\Livewire\Docente\ProgramasCursos;
use App\Models\CobroEstudiante;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\PagoCobro;
use App\Models\Periodo;
use App\Models\Programa;
use App\Models\ProgramaEstudiante;
use App\Models\Role;
use App\Models\TarifaCobro;
use App\Models\User;
use App\Services\CobrosService;
use App\Services\ProgramaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProgramasCursosTest extends TestCase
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

    private Estudiante $estudiante2;

    private Periodo $cicloActivo;

    private Periodo $cicloCerrado;

    private CobrosService $cobrosService;

    protected function setUp(): void
    {
        parent::setUp();

        CobrosService::resetCacheTablas();
        ProgramaService::resetCacheTablas();
        Grupo::resetCacheColumnas();

        $this->cobrosService = app(CobrosService::class);

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->userDocenteA = User::factory()->create([
            'name' => 'Prof. Ana Pérez',
            'email' => 'ana.docente@example.com',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->userDocenteA->id]);

        $this->userDocenteB = User::factory()->create([
            'name' => 'Prof. Luis Gómez',
            'email' => 'luis.docente@example.com',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->userDocenteB->id]);

        $this->userEstudiante1 = User::factory()->create([
            'name' => 'Camila Rojas',
            'email' => 'camila@example.com',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante1 = Estudiante::create(['user_id' => $this->userEstudiante1->id]);

        $this->estudiante2 = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Mateo Silva',
                'email' => 'mateo@example.com',
                'role_id' => $this->rolEstudiante->id,
            ])->id,
        ]);

        $this->cicloActivo = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Curso Corto',
            'tipo_ciclo' => Periodo::TIPO_CURSOS_CORTOS,
            'nombre' => 'Curso Corto 60h',
            'codigo' => '2026-CC60',
            'anio' => 2026,
            'numero_ciclo' => 1,
            'numero_horas' => 60,
            'tipo_horas' => Periodo::HORAS_INTENSIVAS,
            'matricula_inicio' => '2026-07-01',
            'matricula_fin' => '2026-07-15',
            'clases_inicio' => '2026-07-16',
            'clases_fin' => '2026-10-15',
            'activo' => true,
        ]);

        $this->cicloCerrado = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 - 2026',
            'codigo' => '2026-1',
            'anio' => 2026,
            'numero_ciclo' => 1,
            'matricula_inicio' => '2026-01-10',
            'matricula_fin' => '2026-01-25',
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-06-15',
            'activo' => false,
        ]);
    }

    public function test_autorizacion_sidebar_programas_y_renombre_grupos_a_asignaturas(): void
    {
        $this->actingAs($this->userEstudiante1)
            ->get(route('docente.programas'))
            ->assertForbidden();

        // Con Cobros y Pagos desactivado, sidebar muestra Programas como Inactivo y Asignaturas (no Grupos)
        $this->actingAs($this->userDocenteA)
            ->get(route('docente.programas'))
            ->assertOk()
            ->assertSee('Programas y Cursos desactivado')
            ->assertSee('Ir a Cobros y Pagos')
            ->assertSee('title="Asignaturas"', false)
            ->assertDontSee('title="Grupos"', false)
            ->assertSee('Inactivo');
    }

    public function test_programas_se_bloquea_cuando_cobros_y_pagos_esta_desactivado(): void
    {
        $this->cobrosService->alternarModuloActivo($this->docenteA, false);
        $this->actingAs($this->userDocenteA);

        Livewire::test(ProgramasCursos::class)
            ->assertSet('cobrosModuloActivo', false)
            ->assertSee('Programas y Cursos desactivado')
            ->set('nombre', 'Programa Bloqueado')
            ->set('periodoId', (string) $this->cicloActivo->id)
            ->set('valorCop', '350000')
            ->call('guardarPrograma')
            ->assertSee('Activa primero el apartado de Cobros y Pagos');

        $this->assertDatabaseCount('programas', 0);
    }

    public function test_crud_vinculacion_cupos_unicos_filtros_y_aislamiento_multidocente(): void
    {
        $this->cobrosService->alternarModuloActivo($this->docenteA, true);

        $g1 = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'HTML y CSS'])->id,
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->cicloActivo->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-07-16',
        ]);
        $g2 = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'WordPress CMS'])->id,
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->cicloActivo->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-07-16',
        ]);

        // estudiante1 está en AMBAS asignaturas -> debe contar como 1 cupo único (no 2)
        $g1->estudiantes()->attach([$this->estudiante1->id]);
        $g2->estudiantes()->attach([$this->estudiante1->id, $this->estudiante2->id]);

        $this->actingAs($this->userDocenteA);

        $comp = Livewire::test(ProgramasCursos::class)
            ->assertSet('cobrosModuloActivo', true)
            ->set('nombre', 'Administrador de Sitios Web')
            ->set('periodoId', (string) $this->cicloActivo->id)
            ->set('cuposMaximos', 25)
            ->set('valorCop', '350000')
            ->set('modalidad', Programa::MODALIDAD_VIRTUAL_SINCRONICO)
            ->set('descripcion', 'Formación práctica en diseño web y servidores.')
            ->call('guardarPrograma')
            ->assertHasNoErrors()
            ->assertSee('Administrador de Sitios Web')
            ->assertSee('60h · Intensivas')
            ->assertSee('$350.000 COP');

        $programa = Programa::firstOrFail();
        $this->assertNull($programa->institucion_id);
        $this->assertSame(350000, $programa->valor_cop);

        // Vincular las dos asignaturas y validar conteo de cupos únicos = 2 / 25
        $comp->call('abrirModalVincular', $programa->id)
            ->set('gruposVincularSeleccionados', [(string) $g1->id, (string) $g2->id])
            ->call('guardarVinculacionGrupos')
            ->assertHasNoErrors()
            ->assertSee('HTML y CSS')
            ->assertSee('WordPress CMS');

        $datosPrograma = $comp->get('programas')[0];
        $this->assertSame(2, $datosPrograma['estudiantes_unicos_count']);
        $this->assertSame(2, $datosPrograma['asignaturas_count']);

        // Editar programa
        $comp->call('editarPrograma', $programa->id)
            ->set('nombre', 'Admin Sitios Web Pro')
            ->set('valorCop', '420000')
            ->call('guardarPrograma')
            ->assertHasNoErrors()
            ->assertSee('Admin Sitios Web Pro')
            ->assertSee('$420.000 COP');

        // Desactivar y filtrar por estado
        $comp->call('alternarActivo', $programa->id)
            ->set('estadoFiltro', 'activos')
            ->assertDontSee('Admin Sitios Web Pro')
            ->set('estadoFiltro', 'inactivos')
            ->assertSee('Admin Sitios Web Pro')
            ->call('alternarActivo', $programa->id)
            ->set('estadoFiltro', 'todos');

        // Aislamiento: Docente B no puede ver ni eliminar el programa de Docente A
        $this->cobrosService->alternarModuloActivo($this->docenteB, true);
        $this->actingAs($this->userDocenteB);
        Livewire::test(ProgramasCursos::class)
            ->assertDontSee('Admin Sitios Web Pro')
            ->call('confirmarEliminacion')
            ->assertHasNoErrors();
        $this->assertDatabaseHas('programas', ['id' => $programa->id]);

        // Eliminar programa desvincula asignaturas sin borrarlas
        $this->actingAs($this->userDocenteA);
        Livewire::test(ProgramasCursos::class)
            ->call('solicitarEliminacion', $programa->id)
            ->call('confirmarEliminacion')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('programas', ['id' => $programa->id]);
        $this->assertDatabaseHas('grupos', ['id' => $g1->id, 'programa_id' => null]);
        $this->assertDatabaseHas('grupos', ['id' => $g2->id, 'programa_id' => null]);
    }

    public function test_integracion_con_asignaturas_y_cobros_y_pagos(): void
    {
        $this->cobrosService->alternarModuloActivo($this->docenteA, true);

        $programa = Programa::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->cicloActivo->id,
            'nombre' => 'Desarrollo Web Full Stack',
            'cupos_maximos' => 30,
            'valor_cop' => 480000,
            'modalidad' => Programa::MODALIDAD_VIRTUAL_SINCRONICO,
            'activo' => true,
        ]);

        // Grupo vinculado al programa (con estudiante1) y grupo NO vinculado (con estudiante2)
        $gPrograma = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Laravel Avanzado'])->id,
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->cicloActivo->id,
            'programa_id' => $programa->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-07-16',
        ]);
        $gPrograma->estudiantes()->attach([$this->estudiante1->id]);

        $gOtro = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Matemática Discreta'])->id,
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->cicloActivo->id,
            'programa_id' => null,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-07-16',
        ]);
        $gOtro->estudiantes()->attach([$this->estudiante2->id]);

        $this->actingAs($this->userDocenteA);

        // Desde Asignaturas (GrupoEstudiantes) se muestra el programa vinculado
        Livewire::test(GrupoEstudiantes::class)
            ->assertSee('Desarrollo Web Full Stack');

        // En Cobros y Pagos, al elegir el programa se precarga ciclo, valor, nombre y alcance='programa'
        Livewire::test(CobrosPagos::class)
            ->call('abrirModalTarifa')
            ->call('seleccionarTipoTarifa', TarifaCobro::TIPO_PAGO_CONTADO)
            ->set('tarifaProgramaId', (string) $programa->id)
            ->assertSet('tarifaPeriodoId', (string) $this->cicloActivo->id)
            ->assertSet('tarifaValor', '480000')
            ->assertSet('tarifaNombre', 'Desarrollo Web Full Stack')
            ->assertSet('tarifaAlcance', TarifaCobro::ALCANCE_PROGRAMA)
            ->call('guardarTarifa')
            ->assertHasNoErrors();

        $tarifa = TarifaCobro::firstOrFail();
        $this->assertSame($programa->id, $tarifa->programa_id);
        $this->assertSame(TarifaCobro::ALCANCE_PROGRAMA, $tarifa->alcance);

        // Solo estudiante1 (inscrito en el programa) recibe cobro; estudiante2 no
        $cobros = CobroEstudiante::where('tarifa_cobro_id', $tarifa->id)->get();
        $this->assertCount(1, $cobros);
        $this->assertSame($this->estudiante1->id, $cobros->first()->estudiante_id);
        $this->assertSame(480000, $cobros->first()->valor_neto);

        // En CobrosPagos, la carrera/programa del estudiante se muestra como el nombre del programa
        $resumen = $this->cobrosService->cargarResumenEstudiante($this->docenteA, $this->estudiante1->id, $this->cicloActivo->id);
        $this->assertSame('Desarrollo Web Full Stack', $resumen['estudiante']['carrera']);
    }

    public function test_duracion_programa_etiquetas_ocultas_y_sincronizacion_automatica_de_tarifa(): void
    {
        $this->cobrosService->alternarModuloActivo($this->docenteA, true);

        $cicloSemestral = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 2 - 2026',
            'codigo' => '2026-2S',
            'anio' => 2026,
            'numero_ciclo' => 2,
            'matricula_inicio' => '2026-07-01',
            'matricula_fin' => '2026-07-15',
            'clases_inicio' => '2026-07-20',
            'clases_fin' => '2026-12-05',
            'activo' => true,
        ]);

        $this->actingAs($this->userDocenteA);

        $comp = Livewire::test(ProgramasCursos::class)
            ->assertDontSee('Docente Independiente')
            ->assertDontSee('Modo Autónomo')
            // En curso corto NO aparece «Duración del programa»
            ->set('periodoId', (string) $this->cicloActivo->id)
            ->assertDontSee('Duración del programa')
            ->set('nombre', 'Taller Express 60h')
            ->set('cuposMaximos', 20)
            ->set('valorCop', '250000')
            ->set('duracionCiclos', '5')
            ->call('guardarPrograma')
            ->assertHasNoErrors();

        $curso = Programa::query()->where('nombre', 'Taller Express 60h')->firstOrFail();
        $this->assertNull($curso->duracion_ciclos);

        // En ciclo semestral SÍ aparece «Duración del programa» y se exige 1..20
        $comp
            ->set('periodoId', (string) $cicloSemestral->id)
            ->assertSee('Duración del programa')
            ->assertSee('semestres')
            ->set('nombre', 'Tecnología en Software')
            ->set('cuposMaximos', 30)
            ->set('valorCop', '650000')
            ->set('duracionCiclos', '')
            ->call('guardarPrograma')
            ->assertHasErrors(['duracion_ciclos']);

        $comp
            ->set('duracionCiclos', '4')
            ->call('guardarPrograma')
            ->assertHasNoErrors()
            ->assertSee('4 semestres');

        $progSemestral = Programa::query()->where('nombre', 'Tecnología en Software')->firstOrFail();
        $this->assertSame(4, $progSemestral->duracion_ciclos);

        // Se sincroniza automáticamente la tarifa/concepto del programa con valor_cop > 0
        $this->assertDatabaseHas('tarifas_cobro', [
            'docente_id' => $this->docenteA->id,
            'programa_id' => $progSemestral->id,
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'alcance' => TarifaCobro::ALCANCE_PROGRAMA,
            'valor' => 650000,
            'activa' => true,
        ]);
    }

    public function test_asignaturas_exige_programa_solo_cuando_cobros_esta_activo(): void
    {
        $cicloSemestral = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 2 - 2026',
            'codigo' => '2026-2A',
            'anio' => 2026,
            'numero_ciclo' => 2,
            'clases_inicio' => '2026-07-20',
            'clases_fin' => '2026-12-05',
            'activo' => true,
        ]);

        // 1) Con Cobros y Pagos DESACTIVADO: se crea asignatura libremente sin programa
        $this->cobrosService->alternarModuloActivo($this->docenteA, false);
        $this->actingAs($this->userDocenteA);

        Livewire::test(GrupoEstudiantes::class)
            ->assertSee('Gestión de asignaturas')
            ->assertSee('CREAR NUEVA ASIGNATURA')
            ->assertDontSee('CREAR NUEVO GRUPO')
            ->set('nombreMateria', 'Lógica Básica')
            ->set('periodoId', (string) $this->cicloActivo->id)
            ->set('fechaCreacion', '2026-07-20')
            ->set('jornada', 'Diurna')
            ->set('diaClase', 'Lunes')
            ->set('horaInicio', '08:00')
            ->set('horaFin', '10:00')
            ->call('guardarGrupo')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('grupos', ['docente_id' => $this->docenteA->id, 'programa_id' => null]);

        // 2) Con Cobros y Pagos ACTIVADO y sin programas: muestra aviso y bloquea guardar sin programa
        $this->cobrosService->alternarModuloActivo($this->docenteA, true);

        Livewire::test(GrupoEstudiantes::class)
            ->assertSee('primero crea un programa o curso')
            ->assertSee('Ir a Programas y Cursos')
            ->set('nombreMateria', 'Programación I')
            ->set('fechaCreacion', '2026-07-20')
            ->set('jornada', 'Diurna')
            ->set('diaClase', 'Martes')
            ->set('horaInicio', '08:00')
            ->set('horaFin', '10:00')
            ->call('guardarGrupo')
            ->assertHasErrors(['programaId']);

        // 3) Al crear un programa y seleccionarlo, el ciclo se hereda automáticamente del programa
        $programa = Programa::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $cicloSemestral->id,
            'nombre' => 'Ingeniería Web',
            'cupos_maximos' => 25,
            'duracion_ciclos' => 6,
            'valor_cop' => 500000,
            'modalidad' => Programa::MODALIDAD_PRESENCIAL,
            'activo' => true,
        ]);

        Livewire::test(GrupoEstudiantes::class)
            ->set('nombreMateria', 'Frontend Moderno')
            ->set('programaId', (string) $programa->id)
            ->assertSet('periodoId', (string) $cicloSemestral->id)
            ->assertSee('Definido automáticamente por el programa seleccionado')
            ->set('fechaCreacion', '2026-07-20')
            ->set('jornada', 'Diurna')
            ->set('diaClase', 'Miércoles')
            ->set('horaInicio', '10:00')
            ->set('horaFin', '12:00')
            ->call('guardarGrupo')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('grupos', [
            'docente_id' => $this->docenteA->id,
            'programa_id' => $programa->id,
            'periodo_id' => $cicloSemestral->id,
        ]);
    }

    public function test_matricula_en_cobros_con_programa_semestral_curso_corto_y_nuevo_ingreso(): void
    {
        $this->cobrosService->alternarModuloActivo($this->docenteA, true);

        $cicloSemestral = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 2 - 2026',
            'codigo' => '2026-2M',
            'anio' => 2026,
            'numero_ciclo' => 2,
            'matricula_inicio' => '2026-07-01',
            'matricula_fin' => '2026-07-15',
            'clases_inicio' => '2026-07-20',
            'clases_fin' => '2026-12-05',
            'activo' => true,
        ]);

        $programaService = app(ProgramaService::class);
        $progSemestral = $programaService->guardarPrograma($this->docenteA, [
            'nombre' => 'Desarrollo Software',
            'periodo_id' => $cicloSemestral->id,
            'cupos_maximos' => 30,
            'duracion_ciclos' => 4,
            'valor_cop' => 600000,
            'modalidad' => Programa::MODALIDAD_VIRTUAL_SINCRONICO,
        ]);
        $progCurso = $programaService->guardarPrograma($this->docenteA, [
            'nombre' => 'PHP desde Cero',
            'periodo_id' => $this->cicloActivo->id,
            'cupos_maximos' => 20,
            'valor_cop' => 280000,
            'modalidad' => Programa::MODALIDAD_VIRTUAL_SINCRONICO,
        ]);

        $tarifaMatricula = $this->cobrosService->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'periodo_id' => $cicloSemestral->id,
            'nombre' => 'Matrícula 2026-2',
            'valor' => 100000,
            'abono_minimo' => 30000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ]);

        $grupoSem = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Bases de Datos II'])->id,
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $cicloSemestral->id,
            'programa_id' => $progSemestral->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-07-20',
        ]);

        $this->actingAs($this->userDocenteA);

        // Estudiante1 es NUEVO INGRESO (aún no está en ningún grupo del docente)
        $comp = Livewire::test(CobrosPagos::class)
            ->call('abrirModalPago')
            ->set('pagoBuscarEstudiante', 'Camila')
            ->call('seleccionarEstudiantePago', $this->estudiante1->id)
            ->set('pagoConceptoKey', 'tarifa:'.$tarifaMatricula->id)
            // Al elegir curso corto: muestra duración 60h · Intensivas, NO muestra selector de Semestre
            ->set('pagoProgramaId', (string) $progCurso->id)
            ->assertSee('60h · Intensivas')
            ->assertDontSee('id="pago-ciclo-cursando"', false)
            // Al elegir programa semestral: muestra 4 semestres + selector Semestre 1..4
            ->set('pagoProgramaId', (string) $progSemestral->id)
            ->assertSee('4 semestres')
            ->assertSee('id="pago-ciclo-cursando"', false)
            ->set('pagoCicloCursando', '3')
            ->set('pagoTipo', PagoCobro::TIPO_TOTAL)
            ->set('pagoMonto', '100000')
            ->set('pagoFecha', '2026-07-10')
            ->set('pagoMetodo', PagoCobro::METODO_EFECTIVO)
            ->call('confirmarPago')
            ->assertHasNoErrors();

        $inscripcion = ProgramaEstudiante::query()
            ->where('docente_id', $this->docenteA->id)
            ->where('programa_id', $progSemestral->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();
        $this->assertSame(3, $inscripcion->ciclo_cursando);

        // Se generó automáticamente el cobro del valor del programa ($600.000) para el estudiante
        $tarifaPrograma = TarifaCobro::query()
            ->where('docente_id', $this->docenteA->id)
            ->where('programa_id', $progSemestral->id)
            ->where('alcance', TarifaCobro::ALCANCE_PROGRAMA)
            ->firstOrFail();
        $this->assertDatabaseHas('cobros_estudiantes', [
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaPrograma->id,
            'estudiante_id' => $this->estudiante1->id,
            'valor_neto' => 600000,
        ]);

        // Al reabrir Registrar Pago Manual para Camila se ve «Semestre 3 de 4» en el Resumen
        $comp->call('abrirModalPago', $this->estudiante1->id)
            ->assertSee('Desarrollo Software')
            ->assertSee('Semestre 3 de 4');

        // Ahora puede agregarse al grupo del ciclo semestral en Asignaturas
        Livewire::test(GrupoEstudiantes::class, ['grupoId' => $grupoSem->id])
            ->set('busqueda', 'Camila')
            ->assertSee('Matriculado')
            ->call('agregar', $this->estudiante1->id)
            ->assertHasNoErrors();

        $this->assertTrue($grupoSem->fresh()->estudiantes->contains('id', $this->estudiante1->id));

        // Matricular a Mateo en el curso corto guarda ciclo_cursando = null
        $this->cobrosService->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante2->id,
            'tarifa_cobro_id' => $tarifaMatricula->id,
            'programa_id' => $progCurso->id,
            'ciclo_cursando' => 2,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 100000,
            'fecha_pago' => '2026-07-10',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
        ]);
        $insCurso = ProgramaEstudiante::query()
            ->where('docente_id', $this->docenteA->id)
            ->where('programa_id', $progCurso->id)
            ->where('estudiante_id', $this->estudiante2->id)
            ->firstOrFail();
        $this->assertNull($insCurso->ciclo_cursando);
    }
}
