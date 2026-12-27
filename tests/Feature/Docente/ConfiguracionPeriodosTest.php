<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\ConfiguracionPeriodos;
use App\Models\CalendarioEvento;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Periodo;
use App\Models\Role;
use App\Models\User;
use App\Services\PeriodoService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class ConfiguracionPeriodosTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $usuarioDocenteA;

    private Docente $docenteA;

    private User $usuarioDocenteB;

    private Docente $docenteB;

    private User $usuarioEstudiante;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 3, 15, 9, 0, 0, PeriodoService::ZONA_HORARIA));
        PeriodoService::resetCacheTablas();

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocenteA = User::factory()->create([
            'name' => 'Docente Periodos A',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create([
            'user_id' => $this->usuarioDocenteA->id,
        ]);

        $this->usuarioDocenteB = User::factory()->create([
            'name' => 'Docente Periodos B',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create([
            'user_id' => $this->usuarioDocenteB->id,
        ]);

        $this->usuarioEstudiante = User::factory()->create([
            'name' => 'Estudiante Prueba',
            'role_id' => $this->rolEstudiante->id,
        ]);
        Estudiante::create([
            'user_id' => $this->usuarioEstudiante->id,
            'carrera' => 'Ingeniería',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_autorizacion_y_visibilidad_en_sidebar_y_encabezado(): void
    {
        $this->get(route('docente.configuracion.periodos'))
            ->assertRedirect(route('login'));

        $this->actingAs($this->usuarioEstudiante)
            ->get(route('docente.configuracion.periodos'))
            ->assertForbidden();

        $docenteSinPerfil = User::factory()->create([
            'role_id' => $this->rolDocente->id,
        ]);

        $this->actingAs($docenteSinPerfil)
            ->get(route('docente.configuracion.periodos'))
            ->assertForbidden();

        $this->actingAs($this->usuarioDocenteA)
            ->get(route('docente.configuracion.periodos'))
            ->assertOk()
            ->assertSee('Configuración de Períodos')
            ->assertSee(route('docente.configuracion.periodos'), false)
            ->assertSee('Configuración de Períodos y Calendario');
    }

    public function test_flujo_ui_crear_editar_filtrar_alternar_y_eliminar_semestral(): void
    {
        $this->actingAs($this->usuarioDocenteA);

        $component = Livewire::test(ConfiguracionPeriodos::class)
            ->assertSet('tarjetaCiclo', 'semestral')
            ->assertSet('codigo', '2026-1')
            ->set('matriculaInicio', '2026-01-10')
            ->set('matriculaFin', '2026-01-25')
            ->set('clasesInicio', '2026-02-01')
            ->set('clasesFin', '2026-06-15')
            ->set('cierreNotasFecha', '2026-06-20')
            ->call('guardarPeriodo')
            ->assertHasNoErrors()
            ->assertDispatched('calendario-notificaciones-actualizadas')
            ->assertSee('Semestre 1 — 2026');

        $periodo2026 = Periodo::query()->where('docente_id', $this->docenteA->id)->firstOrFail();
        $this->assertSame('2026-1', $periodo2026->codigo);
        $this->assertSame(5, CalendarioEvento::query()->where('origen_id', $periodo2026->id)->count());

        // Crear un segundo período en 2027 para probar filtro por año.
        $component
            ->set('anio', 2027)
            ->set('numeroCiclo', 1)
            ->set('matriculaInicio', '2027-01-10')
            ->set('matriculaFin', '2027-01-25')
            ->set('clasesInicio', '2027-02-01')
            ->set('clasesFin', '2027-06-15')
            ->call('guardarPeriodo')
            ->assertHasNoErrors();

        $periodo2027 = Periodo::query()->where('codigo', '2027-1')->firstOrFail();

        // Filtro 2026 (activo por defecto) solo lista 2026 en la tabla.
        $this->assertSame(['2026-1'], array_column($component->get('periodos'), 'codigo'));
        $component->assertSee('Semestre 1 — 2026');

        // Filtro 2027 solo lista 2027 en la tabla.
        $component->set('anioFiltro', '2027')
            ->assertSee('Semestre 1 — 2027');
        $this->assertSame(['2027-1'], array_column($component->get('periodos'), 'codigo'));

        // Filtro todos lista ambos en la tabla.
        $component->set('anioFiltro', 'todos')
            ->assertSee('Semestre 1 — 2026')
            ->assertSee('Semestre 1 — 2027');
        $this->assertEqualsCanonicalizing(['2026-1', '2027-1'], array_column($component->get('periodos'), 'codigo'));

        // Editar período 2026.
        $component->call('editarPeriodo', $periodo2026->id)
            ->assertSet('periodoEditandoId', $periodo2026->id)
            ->set('cierreNotasFecha', '2026-06-25')
            ->call('guardarPeriodo')
            ->assertHasNoErrors()
            ->assertSet('periodoEditandoId', null);

        $this->assertSame('2026-06-25', $periodo2026->fresh()->cierre_notas_fecha->format('Y-m-d'));

        // Alternar estado -> desactiva y borra hitos del calendario.
        $component->call('alternarEstado', $periodo2026->id)
            ->assertHasNoErrors()
            ->assertDispatched('calendario-notificaciones-actualizadas');
        $this->assertFalse($periodo2026->fresh()->activo);
        $this->assertSame(0, CalendarioEvento::query()->where('origen_id', $periodo2026->id)->count());

        // Eliminación con modal: primero cancelar, luego confirmar.
        $component->call('confirmarEliminacion', $periodo2027->id)
            ->assertSet('modalEliminarAbierto', true)
            ->assertSet('periodoEliminarId', $periodo2027->id)
            ->call('cancelarEliminacion')
            ->assertSet('modalEliminarAbierto', false);
        $this->assertDatabaseHas('periodos', ['id' => $periodo2027->id]);

        $component->call('confirmarEliminacion', $periodo2027->id)
            ->call('eliminarPeriodo')
            ->assertSet('modalEliminarAbierto', false)
            ->assertDispatched('calendario-notificaciones-actualizadas');
        $this->assertDatabaseMissing('periodos', ['id' => $periodo2027->id]);
    }

    public function test_flujos_ui_para_periodos_cortos_anual_modular_y_cursos_cortos(): void
    {
        $this->actingAs($this->usuarioDocenteA);

        $component = Livewire::test(ConfiguracionPeriodos::class);

        // Trimestral
        $component->call('seleccionarTarjetaCiclo', 'periodos_cortos')
            ->set('subtipoCorto', Periodo::TIPO_TRIMESTRAL)
            ->assertSet('codigo', '2026-T1')
            ->set('matriculaInicio', '2026-01-05')
            ->set('matriculaFin', '2026-01-12')
            ->set('clasesInicio', '2026-01-15')
            ->set('clasesFin', '2026-04-15')
            ->call('guardarPeriodo')
            ->assertHasNoErrors();

        // Cuatrimestral
        $component->call('seleccionarTarjetaCiclo', 'periodos_cortos')
            ->set('subtipoCorto', Periodo::TIPO_CUATRIMESTRAL)
            ->assertSet('codigo', '2026-C1')
            ->set('matriculaInicio', '2026-01-05')
            ->set('matriculaFin', '2026-01-12')
            ->set('clasesInicio', '2026-01-15')
            ->set('clasesFin', '2026-05-15')
            ->call('guardarPeriodo')
            ->assertHasNoErrors();

        // Anual / Modular fechas fijas
        $component->call('seleccionarTarjetaCiclo', 'anual_modular')
            ->assertSet('codigo', '2026-A1')
            ->call('seleccionarTipoMatricula', Periodo::MATRICULA_FECHAS_FIJAS)
            ->set('nombreCiclo', 'Año Fijo 2026')
            ->set('matriculaInicio', '2026-01-10')
            ->set('matriculaFin', '2026-01-25')
            ->set('clasesInicio', '2026-02-01')
            ->set('clasesFin', '2026-11-30')
            ->call('guardarPeriodo')
            ->assertHasNoErrors();

        // Anual / Modular inscripción continua (sin fechas de matrícula)
        $component->call('seleccionarTarjetaCiclo', 'anual_modular')
            ->assertSet('codigo', '2026-A2')
            ->call('seleccionarTipoMatricula', Periodo::MATRICULA_INSCRIPCION_CONTINUA)
            ->set('nombreCiclo', 'Año Continuo 2026')
            ->set('matriculaInicio', null)
            ->set('matriculaFin', null)
            ->set('clasesInicio', '2026-02-01')
            ->set('clasesFin', '2026-11-30')
            ->call('guardarPeriodo')
            ->assertHasNoErrors();

        // Curso corto intensivo
        $component->call('seleccionarTarjetaCiclo', 'cursos_cortos')
            ->assertSet('codigo', '2026-CC1')
            ->set('nombreCiclo', 'Excel Intensivo')
            ->set('numeroHoras', 40)
            ->set('tipoHoras', Periodo::HORAS_INTENSIVAS)
            ->set('matriculaInicio', '2026-03-01')
            ->set('matriculaFin', '2026-03-05')
            ->set('clasesInicio', '2026-03-10')
            ->set('clasesFin', '2026-03-30')
            ->call('guardarPeriodo')
            ->assertHasNoErrors();

        // Curso corto flexible
        $component->call('seleccionarTarjetaCiclo', 'cursos_cortos')
            ->assertSet('codigo', '2026-CC2')
            ->set('nombreCiclo', 'Python Flexible')
            ->set('numeroHoras', 60)
            ->set('tipoHoras', Periodo::HORAS_FLEXIBLES)
            ->set('matriculaInicio', '2026-03-01')
            ->set('matriculaFin', '2026-03-05')
            ->set('clasesInicio', '2026-03-10')
            ->set('clasesFin', '2026-05-10')
            ->call('guardarPeriodo')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('periodos', ['codigo' => '2026-T1', 'tipo_ciclo' => Periodo::TIPO_TRIMESTRAL]);
        $this->assertDatabaseHas('periodos', ['codigo' => '2026-C1', 'tipo_ciclo' => Periodo::TIPO_CUATRIMESTRAL]);
        $this->assertDatabaseHas('periodos', ['codigo' => '2026-A1', 'tipo_matricula' => Periodo::MATRICULA_FECHAS_FIJAS]);
        $this->assertDatabaseHas('periodos', [
            'codigo' => '2026-A2',
            'tipo_matricula' => Periodo::MATRICULA_INSCRIPCION_CONTINUA,
            'matricula_inicio' => null,
            'matricula_fin' => null,
        ]);
        $this->assertDatabaseHas('periodos', [
            'codigo' => '2026-CC1',
            'tipo_ciclo' => Periodo::TIPO_CURSOS_CORTOS,
            'numero_horas' => 40,
            'tipo_horas' => Periodo::HORAS_INTENSIVAS,
        ]);
        $this->assertDatabaseHas('periodos', [
            'codigo' => '2026-CC2',
            'tipo_ciclo' => Periodo::TIPO_CURSOS_CORTOS,
            'numero_horas' => 60,
            'tipo_horas' => Periodo::HORAS_FLEXIBLES,
        ]);
    }

    public function test_modal_reglas_caso_1_semestral_independiente_vs_institucion_y_extraordinaria(): void
    {
        $service = app(PeriodoService::class);

        $semIndepSinExtra = $service->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'anio' => 2026,
            'numero_ciclo' => 1,
            'codigo' => '2026-1',
            'institucion_id' => null,
            'matricula_inicio' => '2026-01-10',
            'matricula_fin' => '2026-01-25',
            'tiene_matricula_extraordinaria' => false,
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-06-15',
        ]);

        $semInstConExtra = $service->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'anio' => 2026,
            'numero_ciclo' => 2,
            'codigo' => '2026-2',
            'institucion_id' => 10,
            'matricula_inicio' => '2026-07-01',
            'matricula_fin' => '2026-07-15',
            'tiene_matricula_extraordinaria' => true,
            'matricula_extra_inicio' => '2026-07-16',
            'matricula_extra_fin' => '2026-07-22',
            'clases_inicio' => '2026-08-01',
            'clases_fin' => '2026-12-10',
        ]);

        $this->actingAs($this->usuarioDocenteA);

        // Docente independiente sin extraordinaria
        Livewire::test(ConfiguracionPeriodos::class)
            ->call('abrirModalReglas', $semIndepSinExtra->id)
            ->assertSet('modalReglasAbierto', true)
            ->assertSee('Configurar Reglas del Periodo')
            ->assertSee('Paz y Salvo Académico')
            ->assertSee('Control de notas y actas')
            ->assertSee('Asistencia y promoción')
            ->assertDontSee('editar notas tras el cierre solo con aval administrativo')
            ->assertDontSee('Matrícula extraordinaria');

        // Institución con extraordinaria
        Livewire::test(ConfiguracionPeriodos::class)
            ->call('abrirModalReglas', $semInstConExtra->id)
            ->assertSet('modalReglasAbierto', true)
            ->assertSee('editar notas tras el cierre solo con aval administrativo')
            ->assertSee('Matrícula extraordinaria')
            ->assertSee('Aplicar recargo automático por matrícula extemporánea')
            ->assertSee('Porcentaje de recargo (%)');
    }

    public function test_modal_reglas_caso_2_trimestral_y_cuatrimestral(): void
    {
        $service = app(PeriodoService::class);

        $trimestral = $service->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Trimestre',
            'tipo_ciclo' => Periodo::TIPO_TRIMESTRAL,
            'anio' => 2026,
            'numero_ciclo' => 1,
            'codigo' => '2026-T1',
            'matricula_inicio' => '2026-01-05',
            'matricula_fin' => '2026-01-12',
            'clases_inicio' => '2026-01-15',
            'clases_fin' => '2026-04-15',
        ]);

        $cuatrimestral = $service->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Cuatrimestre',
            'tipo_ciclo' => Periodo::TIPO_CUATRIMESTRAL,
            'anio' => 2026,
            'numero_ciclo' => 1,
            'codigo' => '2026-C1',
            'matricula_inicio' => '2026-01-05',
            'matricula_fin' => '2026-01-12',
            'clases_inicio' => '2026-01-15',
            'clases_fin' => '2026-05-15',
        ]);

        $this->actingAs($this->usuarioDocenteA);

        foreach ([$trimestral, $cuatrimestral] as $periodo) {
            Livewire::test(ConfiguracionPeriodos::class)
                ->call('abrirModalReglas', $periodo->id)
                ->assertSee('Esquema de cortes del período')
                ->assertSet('reglas.academico.dias_tolerancia_registro_notas', 3)
                ->assertSet('reglas.academico.dias_plazo_nivelaciones', 5)
                ->assertSet('reglas.asistencia_horas.porcentaje_asistencia_minima', 80.0);
        }
    }

    public function test_modal_reglas_caso_3_anual_modular_fechas_fijas_vs_inscripcion_continua(): void
    {
        $service = app(PeriodoService::class);

        $fijo = $service->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Año Lectivo',
            'tipo_ciclo' => Periodo::TIPO_ANUAL_MODULAR,
            'nombre' => 'Año Fijo 2026',
            'anio' => 2026,
            'codigo' => '2026-A1',
            'tipo_matricula' => Periodo::MATRICULA_FECHAS_FIJAS,
            'matricula_inicio' => '2026-01-10',
            'matricula_fin' => '2026-01-25',
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-11-30',
        ]);

        $continuo = $service->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Año Lectivo',
            'tipo_ciclo' => Periodo::TIPO_ANUAL_MODULAR,
            'nombre' => 'Año Continuo 2026',
            'anio' => 2026,
            'codigo' => '2026-A2',
            'tipo_matricula' => Periodo::MATRICULA_INSCRIPCION_CONTINUA,
            'matricula_inicio' => null,
            'matricula_fin' => null,
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-11-30',
        ]);

        $this->actingAs($this->usuarioDocenteA);

        Livewire::test(ConfiguracionPeriodos::class)
            ->call('abrirModalReglas', $fijo->id)
            ->assertSee('Estructura de evaluación')
            ->assertSee('Paz y Salvo Modular')
            ->assertDontSee('Reglas de inscripción continua');

        Livewire::test(ConfiguracionPeriodos::class)
            ->call('abrirModalReglas', $continuo->id)
            ->assertSee('Estructura de evaluación')
            ->assertSee('Paz y Salvo Modular')
            ->assertSee('Reglas de inscripción continua')
            ->assertSee('Permitir ingreso de estudiantes en cualquier fecha del ciclo')
            ->assertSee('Regla de cobro al ingresar tarde');
    }

    public function test_modal_reglas_caso_4_cursos_cortos_intensivas_vs_flexibles(): void
    {
        $service = app(PeriodoService::class);

        $intensivo = $service->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Curso Corto',
            'tipo_ciclo' => Periodo::TIPO_CURSOS_CORTOS,
            'nombre' => 'Excel Intensivo',
            'anio' => 2026,
            'codigo' => '2026-CC1',
            'numero_horas' => 40,
            'tipo_horas' => Periodo::HORAS_INTENSIVAS,
            'matricula_inicio' => '2026-03-01',
            'matricula_fin' => '2026-03-05',
            'clases_inicio' => '2026-03-10',
            'clases_fin' => '2026-03-30',
        ]);

        $flexible = $service->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Curso Corto',
            'tipo_ciclo' => Periodo::TIPO_CURSOS_CORTOS,
            'nombre' => 'Python Flexible',
            'anio' => 2026,
            'codigo' => '2026-CC2',
            'numero_horas' => 60,
            'tipo_horas' => Periodo::HORAS_FLEXIBLES,
            'matricula_inicio' => '2026-03-01',
            'matricula_fin' => '2026-03-05',
            'clases_inicio' => '2026-03-10',
            'clases_fin' => '2026-05-10',
        ]);

        $this->actingAs($this->usuarioDocenteA);

        Livewire::test(ConfiguracionPeriodos::class)
            ->call('abrirModalReglas', $intensivo->id)
            ->assertSee('Control de asistencia y horas')
            ->assertSee('Reglas de inscripción y cupos')
            ->assertSee('Criterio de aprobación del curso')
            ->assertDontSee('promoción automática de semestre')
            ->assertDontSee('recargo automático por matrícula extemporánea')
            ->assertSet('reglas.asistencia_horas.exigir_asistencia_minima', true)
            ->assertSee('80%');

        Livewire::test(ConfiguracionPeriodos::class)
            ->call('abrirModalReglas', $flexible->id)
            ->assertSee('Control de asistencia y horas')
            ->assertSee('Reglas de inscripción y cupos')
            ->assertSee('Criterio de aprobación del curso')
            ->assertDontSee('promoción automática de semestre')
            ->assertDontSee('recargo automático por matrícula extemporánea')
            ->assertSet('reglas.asistencia_horas.exigir_asistencia_minima', false)
            ->assertSee('Completar curso al acumular el 100% de las horas pactadas');
    }

    public function test_guardar_reglas_persiste_json_cierra_modal_y_preserva_anio_filtro(): void
    {
        $service = app(PeriodoService::class);

        $service->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'anio' => 2026,
            'numero_ciclo' => 1,
            'codigo' => '2026-1',
            'matricula_inicio' => '2026-01-10',
            'matricula_fin' => '2026-01-25',
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-06-15',
        ]);

        $periodo2027 = $service->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'anio' => 2027,
            'numero_ciclo' => 1,
            'codigo' => '2027-1',
            'matricula_inicio' => '2027-01-10',
            'matricula_fin' => '2027-01-25',
            'clases_inicio' => '2027-02-01',
            'clases_fin' => '2027-06-15',
        ]);

        $this->actingAs($this->usuarioDocenteA);

        $component = Livewire::test(ConfiguracionPeriodos::class)
            ->set('anioFiltro', '2027')
            ->assertSee('Semestre 1 — 2027');

        $this->assertSame(['2027-1'], array_column($component->get('periodos'), 'codigo'));

        $component
            ->call('abrirModalReglas', $periodo2027->id)
            ->set('reglas.academico.nota_minima_aprobatoria', 3.8)
            ->set('reglas.academico.dias_tolerancia_registro_notas', 7)
            ->set('reglas.inscripcion_cartera.mora_maxima_permitida_cop', 25000)
            ->set('reglas.notificaciones.alertas_automaticas_inasistencia_y_mora', false)
            ->call('guardarReglasPeriodo')
            ->assertHasNoErrors()
            ->assertSet('modalReglasAbierto', false)
            ->assertSet('anioFiltro', '2027')
            ->assertSee('Reglas del período guardadas correctamente.')
            ->assertSee('Semestre 1 — 2027');

        $this->assertSame(['2027-1'], array_column($component->get('periodos'), 'codigo'));

        $periodo2027->refresh();
        $this->assertSame(3.8, (float) $periodo2027->configuracion_reglas['academico']['nota_minima_aprobatoria']);
        $this->assertSame(7, $periodo2027->configuracion_reglas['academico']['dias_tolerancia_registro_notas']);
        $this->assertSame(25000, $periodo2027->configuracion_reglas['inscripcion_cartera']['mora_maxima_permitida_cop']);
        $this->assertFalse($periodo2027->configuracion_reglas['notificaciones']['alertas_automaticas_inasistencia_y_mora']);
    }

    public function test_aislamiento_multi_docente_en_livewire(): void
    {
        $periodoA = app(PeriodoService::class)->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Semestre Privado A',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'anio' => 2026,
            'numero_ciclo' => 1,
            'codigo' => '2026-1',
            'matricula_inicio' => '2026-01-10',
            'matricula_fin' => '2026-01-25',
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-06-15',
        ]);

        $this->actingAs($this->usuarioDocenteB);

        Livewire::test(ConfiguracionPeriodos::class)
            ->assertDontSee('Semestre Privado A');

        foreach (['editarPeriodo', 'abrirModalReglas', 'alternarEstado', 'confirmarEliminacion'] as $metodo) {
            try {
                Livewire::test(ConfiguracionPeriodos::class)->call($metodo, $periodoA->id);
                $this->fail("El docente B no debería poder ejecutar {$metodo} sobre el período de A.");
            } catch (ModelNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }

        foreach (['periodoEditandoId', 'reglasPeriodoId', 'periodoEliminarId'] as $propiedad) {
            try {
                Livewire::test(ConfiguracionPeriodos::class)->set($propiedad, $periodoA->id);
                $this->fail("La propiedad Locked {$propiedad} no debería poder manipularse.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertDatabaseHas('periodos', [
            'id' => $periodoA->id,
            'activo' => true,
        ]);
    }
}
