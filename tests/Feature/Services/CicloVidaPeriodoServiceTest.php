<?php

namespace Tests\Feature\Services;

use App\Models\Asistencia;
use App\Models\Calificacion;
use App\Models\CobroEstudiante;
use App\Models\ConfiguracionCobro;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\PagoCobro;
use App\Models\Periodo;
use App\Models\PeriodoCierreActa;
use App\Models\Role;
use App\Models\TarifaCobro;
use App\Models\User;
use App\Services\AsistenciasService;
use App\Services\CalificacionesService;
use App\Services\CobrosService;
use App\Services\GrupoEstudiantesService;
use App\Services\PeriodoService;
use App\Services\PonderacionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CicloVidaPeriodoServiceTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private Docente $docente;

    private Estudiante $estudianteAprobado;

    private Estudiante $estudianteReprobado;

    private Materia $materia;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $userDocente = User::factory()->create(['role_id' => $this->rolDocente->id]);
        $this->docente = Docente::create(['user_id' => $userDocente->id]);

        $userA = User::factory()->create(['name' => 'Ana Aprobada', 'role_id' => $this->rolEstudiante->id]);
        $this->estudianteAprobado = Estudiante::create(['user_id' => $userA->id]);

        $userB = User::factory()->create(['name' => 'Beto Reprobado', 'role_id' => $this->rolEstudiante->id]);
        $this->estudianteReprobado = Estudiante::create(['user_id' => $userB->id]);

        $this->materia = Materia::create(['nombre' => 'Programación Web']);
    }

    private function crearPeriodo(array $override = []): Periodo
    {
        $service = app(PeriodoService::class);
        $tipo = $override['tipo_ciclo'] ?? Periodo::TIPO_SEMESTRAL;

        return Periodo::create(array_merge([
            'docente_id' => $this->docente->id,
            'institucion_id' => null,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => $tipo,
            'nombre' => 'Semestre 1 — 2026',
            'codigo' => '2026-1',
            'anio' => 2026,
            'numero_ciclo' => 1,
            'tipo_matricula' => Periodo::MATRICULA_FECHAS_FIJAS,
            'clases_inicio' => '2026-01-15',
            'clases_fin' => '2026-06-15',
            'activo' => true,
            'configuracion_reglas' => $service->reglasPorDefecto($tipo),
        ], $override));
    }

    public function test_backfill_crea_periodo_inicial_para_docente_sin_periodos_y_asigna_grupos(): void
    {
        $grupoLegacy = Grupo::create([
            'materia_id' => $this->materia->id,
            'docente_id' => $this->docente->id,
            'periodo_id' => null,
            'semestre' => 2,
            'anio' => 2025,
            'fecha_creacion' => '2025-07-01',
        ]);

        $this->assertSame(0, Periodo::where('docente_id', $this->docente->id)->count());

        $migration = require database_path('migrations/2026_12_27_000002_add_ciclo_vida_periodos_schema.php');
        $migration->up();

        $grupoLegacy->refresh();
        $this->assertNotNull($grupoLegacy->periodo_id);
        $this->assertSame(Grupo::ESTADO_ACTIVO, $grupoLegacy->estado);

        $periodoCreado = Periodo::findOrFail($grupoLegacy->periodo_id);
        $this->assertSame(2025, (int) $periodoCreado->anio);
        $this->assertSame(2, (int) $periodoCreado->numero_ciclo);
        $this->assertTrue($periodoCreado->estaActivo());
    }

    public function test_desactivar_periodo_cierra_grupos_genera_respaldo_inmutable_y_reactivar_restaura(): void
    {
        $periodo = $this->crearPeriodo();
        $grupo = Grupo::create([
            'materia_id' => $this->materia->id,
            'docente_id' => $this->docente->id,
            'periodo_id' => $periodo->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-01-15',
            'estado' => Grupo::ESTADO_ACTIVO,
        ]);

        $grupo->estudiantes()->attach([$this->estudianteAprobado->id, $this->estudianteReprobado->id]);

        $eval1 = Evaluacion::create(['grupo_id' => $grupo->id, 'nombre' => 'Taller Dinámico 1', 'tipo' => 'taller', 'porcentaje' => 40]);
        $eval2 = Evaluacion::create(['grupo_id' => $grupo->id, 'nombre' => 'Examen Final', 'tipo' => 'parcial', 'porcentaje' => 60]);

        Calificacion::create(['evaluacion_id' => $eval1->id, 'estudiante_id' => $this->estudianteAprobado->id, 'nota' => 4.5]);
        Calificacion::create(['evaluacion_id' => $eval2->id, 'estudiante_id' => $this->estudianteAprobado->id, 'nota' => 4.0]);

        Calificacion::create(['evaluacion_id' => $eval1->id, 'estudiante_id' => $this->estudianteReprobado->id, 'nota' => 2.0]);
        Calificacion::create(['evaluacion_id' => $eval2->id, 'estudiante_id' => $this->estudianteReprobado->id, 'nota' => 2.5]);

        Asistencia::create([
            'grupo_id' => $grupo->id,
            'estudiante_id' => $this->estudianteAprobado->id,
            'fecha' => '2026-02-10',
            'presente' => 'presente',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '10:00:00',
            'duracion_horas' => 2.0,
        ]);

        $service = app(PeriodoService::class);
        $cerrado = $service->desactivarPeriodo($this->docente, $periodo->id);

        $this->assertFalse($cerrado->estaActivo());
        $grupo->refresh();
        $this->assertSame(Grupo::ESTADO_CERRADO, $grupo->estado);
        $this->assertNotNull($grupo->cerrado_at);
        $this->assertTrue($grupo->estaCerrado());

        // Datos originales intactos
        $this->assertSame(2, Evaluacion::where('grupo_id', $grupo->id)->count());
        $this->assertSame(4, Calificacion::whereIn('evaluacion_id', [$eval1->id, $eval2->id])->count());
        $this->assertSame(1, Asistencia::where('grupo_id', $grupo->id)->count());

        // Actas generadas con snapshot dinámico
        $actaA = PeriodoCierreActa::where('grupo_id', $grupo->id)->where('estudiante_id', $this->estudianteAprobado->id)->firstOrFail();
        $this->assertEquals(4.2, $actaA->nota_definitiva_original);
        $this->assertTrue($actaA->aprobado_original);
        $this->assertCount(2, $actaA->evaluaciones_snapshot);
        $this->assertSame('Taller Dinámico 1', $actaA->evaluaciones_snapshot[0]['nombre']);

        $actaB = PeriodoCierreActa::where('grupo_id', $grupo->id)->where('estudiante_id', $this->estudianteReprobado->id)->firstOrFail();
        $this->assertEquals(2.3, $actaB->nota_definitiva_original);
        $this->assertFalse($actaB->aprobado_original);

        // Guardas backend bloquean escritura en período cerrado
        $this->assertLanzaValidacion(fn () => app(CalificacionesService::class)->guardarNotas($grupo, [
            $this->estudianteReprobado->id => [$eval1->id => 5.0],
        ]));
        $this->assertLanzaValidacion(fn () => app(CalificacionesService::class)->crearActividad($grupo, 'Extra', 10));
        $this->assertLanzaValidacion(fn () => app(PonderacionService::class)->actualizarPorcentaje($grupo, $eval1->id, 50));
        $this->assertLanzaValidacion(fn () => app(PonderacionService::class)->eliminarEvaluacion($grupo, $eval1->id));
        $this->assertLanzaValidacion(fn () => app(AsistenciasService::class)->guardarAsistencias($grupo, '2026-02-11', [
            $this->estudianteAprobado->id => ['estado' => 'ausente', 'observacion' => ''],
        ]));
        $this->assertLanzaValidacion(fn () => app(GrupoEstudiantesService::class)->quitarEstudiante($grupo, $this->estudianteAprobado->id));

        // Nivelación independiente: rechazada para aprobado, permitida para reprobado sin tocar calificaciones
        $this->assertLanzaValidacion(fn () => $service->registrarNotaNivelacion($this->docente, $grupo, $this->estudianteAprobado->id, 4.8));

        $actaNivelada = $service->registrarNotaNivelacion(
            $this->docente,
            $grupo,
            $this->estudianteReprobado->id,
            3.6,
            'Sustentación de nivelación aprobada'
        );

        $this->assertEquals(3.6, $actaNivelada->nota_nivelacion);
        $this->assertEquals(3.6, $actaNivelada->nota_final_efectiva);
        $this->assertTrue($actaNivelada->aprobado_final);
        $this->assertEquals(2.3, $actaNivelada->nota_definitiva_original);
        // La nota original en calificaciones NO fue alterada
        $this->assertEquals(2.0, (float) Calificacion::where('evaluacion_id', $eval1->id)->where('estudiante_id', $this->estudianteReprobado->id)->value('nota'));

        // Reactivar como Docente Independiente
        $reactivado = $service->reactivarPeriodo($this->docente, $periodo->id);
        $this->assertTrue($reactivado->estaActivo());
        $grupo->refresh();
        $this->assertSame(Grupo::ESTADO_ACTIVO, $grupo->estado);
        $this->assertNull($grupo->cerrado_at);
        $this->assertTrue($grupo->esEditable());
    }

    public function test_nivelacion_bloqueada_si_periodo_no_permite_nivelaciones(): void
    {
        $service = app(PeriodoService::class);
        $reglas = $service->reglasPorDefecto(Periodo::TIPO_SEMESTRAL);
        $reglas['academico']['permitir_nivelaciones_docente'] = false;

        $periodo = $this->crearPeriodo(['configuracion_reglas' => $reglas]);
        $grupo = Grupo::create([
            'materia_id' => $this->materia->id,
            'docente_id' => $this->docente->id,
            'periodo_id' => $periodo->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-01-15',
            'estado' => Grupo::ESTADO_ACTIVO,
        ]);
        $grupo->estudiantes()->attach([$this->estudianteReprobado->id]);
        $eval = Evaluacion::create(['grupo_id' => $grupo->id, 'nombre' => 'Parcial', 'tipo' => 'parcial', 'porcentaje' => 100]);
        Calificacion::create(['evaluacion_id' => $eval->id, 'estudiante_id' => $this->estudianteReprobado->id, 'nota' => 1.5]);

        $service->desactivarPeriodo($this->docente, $periodo->id);
        $grupo->refresh();

        $this->assertFalse($grupo->permiteNivelaciones());
        $this->assertLanzaValidacion(fn () => $service->registrarNotaNivelacion($this->docente, $grupo, $this->estudianteReprobado->id, 4.0));
    }

    public function test_importar_estructura_crea_grupos_limpios_sin_horas_ni_estudiantes_y_copia_evaluaciones_opcionalmente(): void
    {
        $p1 = $this->crearPeriodo(['nombre' => 'Semestre 1 — 2026', 'codigo' => '2026-1', 'numero_ciclo' => 1]);
        $p2 = $this->crearPeriodo([
            'nombre' => 'Semestre 2 — 2026',
            'codigo' => '2026-2',
            'numero_ciclo' => 2,
            'clases_inicio' => '2026-07-15',
            'clases_fin' => '2026-12-10',
        ]);

        $grupoOrigen = Grupo::create([
            'materia_id' => $this->materia->id,
            'docente_id' => $this->docente->id,
            'periodo_id' => $p1->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-01-15',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '10:00:00',
            'jornada' => 'Diurna',
            'dia_clase' => 'Lunes',
            'aula' => 'Salón 101',
        ]);
        $grupoOrigen->estudiantes()->attach([$this->estudianteAprobado->id]);
        $eval = Evaluacion::create(['grupo_id' => $grupoOrigen->id, 'nombre' => 'Proyecto Web', 'tipo' => 'proyecto', 'porcentaje' => 50]);
        Calificacion::create(['evaluacion_id' => $eval->id, 'estudiante_id' => $this->estudianteAprobado->id, 'nota' => 4.8]);

        $res = app(PeriodoService::class)->importarEstructuraDesdePeriodoAnterior($this->docente, $p1->id, $p2->id, true);

        $this->assertSame(1, $res['grupos_creados']);
        $this->assertSame(0, $res['grupos_omitidos']);
        $this->assertSame(1, $res['evaluaciones_creadas']);

        $nuevoGrupo = Grupo::where('periodo_id', $p2->id)->firstOrFail();
        $this->assertSame($this->materia->id, $nuevoGrupo->materia_id);
        $this->assertNull($nuevoGrupo->hora_inicio);
        $this->assertNull($nuevoGrupo->hora_fin);
        $this->assertNull($nuevoGrupo->dia_clase);
        $this->assertNull($nuevoGrupo->jornada);
        $this->assertNull($nuevoGrupo->aula);
        $this->assertSame(0, $nuevoGrupo->estudiantes()->count());

        $evalCopiada = $nuevoGrupo->evaluaciones()->firstOrFail();
        $this->assertSame('Proyecto Web', $evalCopiada->nombre);
        $this->assertEquals(50.0, (float) $evalCopiada->porcentaje);
        $this->assertSame(0, Calificacion::where('evaluacion_id', $evalCopiada->id)->count());

        // Reintento omite duplicados de materia
        $res2 = app(PeriodoService::class)->importarEstructuraDesdePeriodoAnterior($this->docente, $p1->id, $p2->id, true);
        $this->assertSame(0, $res2['grupos_creados']);
        $this->assertSame(1, $res2['grupos_omitidos']);
    }

    public function test_estudiante_nota_final_filtra_estrictamente_por_grupo(): void
    {
        $p1 = $this->crearPeriodo(['codigo' => '2026-1']);
        $p2 = $this->crearPeriodo(['codigo' => '2026-2', 'numero_ciclo' => 2]);

        $g1 = Grupo::create([
            'materia_id' => $this->materia->id,
            'docente_id' => $this->docente->id,
            'periodo_id' => $p1->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-01-15',
        ]);
        $g2 = Grupo::create([
            'materia_id' => $this->materia->id,
            'docente_id' => $this->docente->id,
            'periodo_id' => $p2->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-07-15',
        ]);

        $e1 = Evaluacion::create(['grupo_id' => $g1->id, 'nombre' => 'P1', 'tipo' => 'parcial', 'porcentaje' => 100]);
        $e2 = Evaluacion::create(['grupo_id' => $g2->id, 'nombre' => 'P1', 'tipo' => 'parcial', 'porcentaje' => 100]);

        Calificacion::create(['evaluacion_id' => $e1->id, 'estudiante_id' => $this->estudianteAprobado->id, 'nota' => 4.5]);
        Calificacion::create(['evaluacion_id' => $e2->id, 'estudiante_id' => $this->estudianteAprobado->id, 'nota' => 2.1]);

        $this->assertEquals(4.5, $this->estudianteAprobado->notaFinal($g1->id));
        $this->assertEquals(2.1, $this->estudianteAprobado->notaFinal($g2->id));
    }

    public function test_cobros_en_periodo_cerrado_bloquea_tarifas_pero_permite_pagos_de_saldos_existentes(): void
    {
        $periodo = $this->crearPeriodo();
        $grupo = Grupo::create([
            'materia_id' => $this->materia->id,
            'docente_id' => $this->docente->id,
            'periodo_id' => $periodo->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-01-15',
        ]);
        $grupo->estudiantes()->attach([$this->estudianteAprobado->id]);

        ConfiguracionCobro::create([
            'docente_id' => $this->docente->id,
            'modulo_activo' => true,
            'dia_cobro_mensual' => 1,
            'interes_mora_porcentaje' => 0,
            'dias_gracia_mora' => 5,
        ]);

        $cobrosService = app(CobrosService::class);
        $tarifa = $cobrosService->guardarTarifa($this->docente, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula S1',
            'valor' => 100000,
            'periodo_id' => $periodo->id,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => true,
        ]);

        $cobro = CobroEstudiante::where('tarifa_cobro_id', $tarifa->id)
            ->where('estudiante_id', $this->estudianteAprobado->id)
            ->firstOrFail();

        // Cerrar período
        app(PeriodoService::class)->desactivarPeriodo($this->docente, $periodo->id);

        // Bloquea crear nueva tarifa en período cerrado
        $this->assertLanzaValidacion(fn () => $cobrosService->guardarTarifa($this->docente, [
            'tipo' => TarifaCobro::TIPO_OTRO,
            'nombre' => 'Cargo Nuevo Cerrado',
            'valor' => 50000,
            'periodo_id' => $periodo->id,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => true,
        ]));

        // Bloquea editar tarifa existente de período cerrado
        $this->assertLanzaValidacion(fn () => $cobrosService->guardarTarifa($this->docente, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Editada',
            'valor' => 120000,
            'periodo_id' => $periodo->id,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => true,
        ], $tarifa->id));

        // Bloquea eliminar tarifa de período cerrado
        $this->assertLanzaValidacion(fn () => $cobrosService->eliminarTarifa($this->docente, $tarifa->id));

        // Bloquea crear nuevo cargo desde tarifa en período cerrado (sin cobro_estudiante_id)
        $this->assertLanzaValidacion(fn () => $cobrosService->registrarPagoManual($this->docente, [
            'estudiante_id' => $this->estudianteAprobado->id,
            'tarifa_cobro_id' => $tarifa->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 100000,
            'fecha_pago' => '2026-06-20',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
        ]));

        // SÍ permite registrar pago sobre saldo pendiente preexistente
        $pago = $cobrosService->registrarPagoManual($this->docente, [
            'estudiante_id' => $this->estudianteAprobado->id,
            'cobro_estudiante_id' => $cobro->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 100000,
            'fecha_pago' => '2026-06-20',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
        ]);

        $this->assertSame(100000, (int) $pago->monto);
        $cobro->refresh();
        $this->assertSame(0, (int) $cobro->saldo);
        $this->assertSame(CobroEstudiante::ESTADO_AL_DIA, $cobro->estado);
    }

    private function assertLanzaValidacion(callable $accion): void
    {
        try {
            $accion();
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }
}
