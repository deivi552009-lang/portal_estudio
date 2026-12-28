<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\GrupoEstudiantes;
use App\Models\CobroEstudiante;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\PagoCobro;
use App\Models\Periodo;
use App\Models\Role;
use App\Models\TarifaCobro;
use App\Models\User;
use App\Services\CobrosService;
use App\Services\GrupoEstudiantesService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class GrupoCicloAulaYMatriculaTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $userDocenteA;

    private Docente $docenteA;

    private User $userDocenteB;

    private Docente $docenteB;

    private Estudiante $estudianteMatriculado;

    private Estudiante $estudianteSinMatricula;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 2, 15, 10, 0, 0, 'America/Bogota'));

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->userDocenteA = User::factory()->create([
            'name' => 'Prof. Ana',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->userDocenteA->id]);

        $this->userDocenteB = User::factory()->create([
            'name' => 'Prof. Luis',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->userDocenteB->id]);

        $this->estudianteMatriculado = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Sofía Matriculada',
                'email' => 'sofia.mat@example.com',
                'role_id' => $this->rolEstudiante->id,
            ])->id,
        ]);

        $this->estudianteSinMatricula = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Diego Pendiente',
                'email' => 'diego.pend@example.com',
                'role_id' => $this->rolEstudiante->id,
            ])->id,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_selector_ciclo_academico_lista_solo_vigentes_y_guarda_periodo_y_aula(): void
    {
        $cicloVigente = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 — 2026',
            'codigo' => '2026-1',
            'anio' => 2026,
            'numero_ciclo' => 1,
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-06-15',
            'activo' => true,
        ]);

        $cicloCursoCorto = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Curso Corto',
            'tipo_ciclo' => Periodo::TIPO_CURSOS_CORTOS,
            'nombre' => 'Curso corto',
            'codigo' => '2026-CC1',
            'anio' => 2026,
            'numero_horas' => 40,
            'tipo_horas' => Periodo::HORAS_INTENSIVAS,
            'clases_inicio' => '2026-03-01',
            'clases_fin' => '2026-04-15',
            'activo' => true,
        ]);

        Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre Inactivo — 2026',
            'codigo' => '2026-INACT',
            'anio' => 2026,
            'numero_ciclo' => 2,
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-06-15',
            'activo' => false,
        ]);

        $cicloAjeno = Periodo::create([
            'docente_id' => $this->docenteB->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Ciclo Ajeno B — 2026',
            'codigo' => '2026-B1',
            'anio' => 2026,
            'numero_ciclo' => 1,
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-06-15',
            'activo' => true,
        ]);

        $this->actingAs($this->userDocenteA);

        $comp = Livewire::test(GrupoEstudiantes::class)
            ->assertSee('Ciclo académico')
            ->assertSee('Nombre del aula para la clase')
            ->assertSee('Semestre 1 — 2026')
            ->assertSee('Curso corto - 40h Intensivo')
            ->assertDontSee('Ciclo Ajeno B — 2026');

        $htmlSelectCiclo = '';
        if (preg_match('/<select[^>]*id="periodoId"[^>]*>.*?<\/select>/s', $comp->html(), $match) === 1) {
            $htmlSelectCiclo = $match[0];
        }
        $this->assertNotSame('', $htmlSelectCiclo);
        $this->assertStringContainsString('Semestre 1 — 2026', $htmlSelectCiclo);
        $this->assertStringContainsString('Curso corto - 40h Intensivo', $htmlSelectCiclo);
        $this->assertStringNotContainsString('Semestre Inactivo — 2026', $htmlSelectCiclo);

        $comp
            ->set('periodoId', (string) $cicloVigente->id)
            ->set('nombreMateria', 'Arquitectura')
            ->set('aula', 'Salón 302 - Bloque B')
            ->set('fechaCreacion', '2026-02-15')
            ->set('horaInicio', '08:00')
            ->set('horaFin', '10:00')
            ->set('jornada', 'Diurna')
            ->set('diaClase', 'Lunes')
            ->call('guardarGrupo')
            ->assertHasNoErrors();

        $grupo = Grupo::query()->firstOrFail();
        $this->assertSame($cicloVigente->id, $grupo->periodo_id);
        $this->assertSame('Salón 302 - Bloque B', $grupo->aula);
        $this->assertSame(2026, $grupo->anio);
        $this->assertSame(1, $grupo->semestre);

        $comp->assertSee('Aula: Salón 302 - Bloque B');

        // Editar y validar actualización al curso corto 40h activo + bloqueo de ciclo ajeno
        $comp->call('editar', $grupo->id)
            ->assertSet('aula', 'Salón 302 - Bloque B')
            ->set('periodoId', (string) $cicloAjeno->id)
            ->set('aula', 'Lab 101')
            ->call('guardarGrupo')
            ->assertHasErrors(['periodoId']);

        $comp->set('periodoId', (string) $cicloCursoCorto->id)
            ->set('aula', 'Lab 101')
            ->call('guardarGrupo')
            ->assertHasNoErrors();

        $grupo->refresh();
        $this->assertSame('Lab 101', $grupo->aula);
        $this->assertSame($cicloCursoCorto->id, $grupo->periodo_id);
        $comp->assertSee('Curso corto - 40h Intensivo');
    }

    public function test_con_cobros_desactivado_permite_agregar_estudiante_sin_matricula(): void
    {
        $grupo = $this->crearGrupoDocenteA();

        app(CobrosService::class)->alternarModuloActivo($this->docenteA, false);

        $this->actingAs($this->userDocenteA);

        Livewire::test(GrupoEstudiantes::class, ['grupoId' => $grupo->id])
            ->set('busqueda', 'Diego')
            ->assertDontSee('Sin matrícula')
            ->call('agregar', $this->estudianteSinMatricula->id)
            ->assertHasNoErrors();

        $this->assertTrue($grupo->fresh()->estudiantes->contains('id', $this->estudianteSinMatricula->id));
    }

    public function test_con_cobros_activo_exige_matricula_para_agregar_al_grupo(): void
    {
        $grupo = $this->crearGrupoDocenteA();

        $cobrosService = app(CobrosService::class);
        $cobrosService->alternarModuloActivo($this->docenteA, true);

        $tarifaMatricula = $cobrosService->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula 2026-1',
            'valor' => 100000,
            'abono_minimo' => 30000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ]);

        // Matricular a Sofía con pago mínimo de matrícula (sin pertenecer aún al grupo)
        $cobroSofia = CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaMatricula->id,
            'estudiante_id' => $this->estudianteMatriculado->id,
            'grupo_id' => null,
            'numero_cuota' => 1,
            'total_cuotas' => 1,
            'etiqueta_concepto' => 'Matrícula 2026-1',
            'valor_original' => 100000,
            'descuento_aplicado' => 0,
            'valor_neto' => 100000,
            'pagado' => 30000,
            'saldo' => 70000,
            'estado' => CobroEstudiante::ESTADO_ABONO,
        ]);
        PagoCobro::create([
            'numero_recibo' => 'REC-GRP-0001',
            'docente_id' => $this->docenteA->id,
            'cobro_estudiante_id' => $cobroSofia->id,
            'estudiante_id' => $this->estudianteMatriculado->id,
            'tarifa_cobro_id' => $tarifaMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 30000,
            'fecha_pago' => '2026-02-15',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'estado' => PagoCobro::ESTADO_APROBADO,
        ]);

        // Servicio bloquea estudiante sin matrícula
        try {
            app(GrupoEstudiantesService::class)->agregarEstudiante($grupo, $this->estudianteSinMatricula->id);
            $this->fail('Se esperaba ValidationException al agregar un estudiante sin matrícula.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('agregarEstudiante', $e->errors());
        }

        $this->actingAs($this->userDocenteA);

        // UI muestra bloqueo para Diego y permite agregar a Sofía
        $comp = Livewire::test(GrupoEstudiantes::class, ['grupoId' => $grupo->id])
            ->assertSee('Cobros y Pagos está activo: solo se pueden agregar estudiantes matriculados.')
            ->set('busqueda', 'Diego')
            ->assertSee('Sin matrícula')
            ->assertSee('No matriculado')
            ->call('agregar', $this->estudianteSinMatricula->id)
            ->assertHasErrors(['agregarEstudiante']);

        $this->assertFalse($grupo->fresh()->estudiantes->contains('id', $this->estudianteSinMatricula->id));

        $comp->set('busqueda', 'Sofía')
            ->assertSee('Matriculado')
            ->call('agregar', $this->estudianteMatriculado->id)
            ->assertHasNoErrors();

        $this->assertTrue($grupo->fresh()->estudiantes->contains('id', $this->estudianteMatriculado->id));
    }

    public function test_matricula_se_valida_estrictamente_por_ciclo(): void
    {
        $periodo2026 = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 2 — 2026',
            'codigo' => '2026-2',
            'anio' => 2026,
            'numero_ciclo' => 2,
            'clases_inicio' => '2026-07-15',
            'clases_fin' => '2026-12-10',
            'activo' => true,
        ]);

        $periodo2027 = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 — 2027',
            'codigo' => '2027-1',
            'anio' => 2027,
            'numero_ciclo' => 1,
            'clases_inicio' => '2027-01-15',
            'clases_fin' => '2027-06-15',
            'activo' => true,
        ]);

        $materia = Materia::create(['nombre' => 'Algoritmos']);

        $grupo2026 = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $periodo2026->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-07-15',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '10:00:00',
            'jornada' => 'Diurna',
            'dia_clase' => 'Lunes',
        ]);

        $grupo2027 = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $periodo2027->id,
            'semestre' => 1,
            'anio' => 2027,
            'fecha_creacion' => '2027-01-15',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '10:00:00',
            'jornada' => 'Diurna',
            'dia_clase' => 'Lunes',
        ]);

        $cobrosService = app(CobrosService::class);
        $cobrosService->alternarModuloActivo($this->docenteA, true);

        $tarifaMatricula2027 = $cobrosService->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'periodo_id' => $periodo2027->id,
            'nombre' => 'Matrícula 2027-1',
            'valor' => 100000,
            'abono_minimo' => 30000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ]);

        $tarifaContado2026 = $cobrosService->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'periodo_id' => $periodo2026->id,
            'nombre' => 'Contado 2026-2',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ]);

        // Matricular al estudiante ÚNICAMENTE en Semestre 1 — 2027
        $cobro2027 = CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaMatricula2027->id,
            'estudiante_id' => $this->estudianteMatriculado->id,
            'grupo_id' => null,
            'numero_cuota' => 1,
            'total_cuotas' => 1,
            'etiqueta_concepto' => 'Matrícula 2027-1',
            'valor_original' => 100000,
            'descuento_aplicado' => 0,
            'valor_neto' => 100000,
            'pagado' => 100000,
            'saldo' => 0,
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        PagoCobro::create([
            'numero_recibo' => 'REC-CICLO-2027',
            'docente_id' => $this->docenteA->id,
            'cobro_estudiante_id' => $cobro2027->id,
            'estudiante_id' => $this->estudianteMatriculado->id,
            'tarifa_cobro_id' => $tarifaMatricula2027->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 100000,
            'fecha_pago' => '2027-01-10',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'estado' => PagoCobro::ESTADO_APROBADO,
        ]);

        // Validación directa en CobrosService
        $this->assertFalse($cobrosService->estudianteEstaMatriculado($this->docenteA->id, $this->estudianteMatriculado->id, $periodo2026->id));
        $this->assertTrue($cobrosService->estudianteEstaMatriculado($this->docenteA->id, $this->estudianteMatriculado->id, $periodo2027->id));

        $this->actingAs($this->userDocenteA);

        // En Semestre 2 — 2026 NO aparece matriculado y NO se puede agregar
        Livewire::test(GrupoEstudiantes::class, ['grupoId' => $grupo2026->id])
            ->set('busqueda', 'Sofía')
            ->assertSee('Sin matrícula')
            ->assertSee('No matriculado')
            ->call('agregar', $this->estudianteMatriculado->id)
            ->assertHasErrors(['agregarEstudiante']);

        $this->assertFalse($grupo2026->fresh()->estudiantes->contains('id', $this->estudianteMatriculado->id));

        // En Semestre 1 — 2027 SÍ aparece matriculado y SÍ se puede agregar
        Livewire::test(GrupoEstudiantes::class, ['grupoId' => $grupo2027->id])
            ->set('busqueda', 'Sofía')
            ->assertSee('Matriculado')
            ->call('agregar', $this->estudianteMatriculado->id)
            ->assertHasNoErrors();

        $this->assertTrue($grupo2027->fresh()->estudiantes->contains('id', $this->estudianteMatriculado->id));

        // En Cobros, pagar Contado 2026-2 exige matrícula de 2026-2 (aunque esté matriculado en 2027-1)
        try {
            $cobrosService->registrarPagoManual($this->docenteA, [
                'estudiante_id' => $this->estudianteMatriculado->id,
                'tarifa_cobro_id' => $tarifaContado2026->id,
                'tipo_pago' => PagoCobro::TIPO_TOTAL,
                'monto' => 500000,
                'fecha_pago' => '2026-07-20',
                'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            ]);
            $this->fail('Se esperaba ValidationException por falta de matrícula en el ciclo 2026-2.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cobro_estudiante_id', $e->errors());
        }

        // cargarResumenEstudiante también respeta el ciclo
        $resumen2026 = $cobrosService->cargarResumenEstudiante($this->docenteA, $this->estudianteMatriculado->id, $periodo2026->id);
        $resumen2027 = $cobrosService->cargarResumenEstudiante($this->docenteA, $this->estudianteMatriculado->id, $periodo2027->id);
        $this->assertFalse($resumen2026['esta_matriculado']);
        $this->assertTrue($resumen2027['esta_matriculado']);
    }

    private function crearGrupoDocenteA(): Grupo
    {
        $materia = Materia::create(['nombre' => 'Redes']);

        return Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-15',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '10:00:00',
            'jornada' => 'Diurna',
            'dia_clase' => 'Lunes',
        ]);
    }
}
