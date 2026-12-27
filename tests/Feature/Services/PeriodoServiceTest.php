<?php

namespace Tests\Feature\Services;

use App\Models\CalendarioEvento;
use App\Models\CalendarioNotificacion;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Periodo;
use App\Models\Role;
use App\Models\User;
use App\Services\AnalisisCobrosService;
use App\Services\CalendarioService;
use App\Services\PeriodoService;
use App\Support\CalendarioPresentacion;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PeriodoServiceTest extends TestCase
{
    use RefreshDatabase;

    private PeriodoService $service;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $usuarioDocenteA;

    private Docente $docenteA;

    private User $usuarioDocenteB;

    private Docente $docenteB;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 3, 15, 9, 0, 0, PeriodoService::ZONA_HORARIA));
        PeriodoService::resetCacheTablas();

        $this->service = app(PeriodoService::class);
        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocenteA = User::factory()->create([
            'name' => 'Docente A',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create([
            'user_id' => $this->usuarioDocenteA->id,
        ]);

        $this->usuarioDocenteB = User::factory()->create([
            'name' => 'Docente B',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create([
            'user_id' => $this->usuarioDocenteB->id,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_reglas_por_defecto_para_los_cinco_tipos_de_ciclo(): void
    {
        $escenarios = [
            ['tipo' => Periodo::TIPO_SEMESTRAL, 'horas' => null],
            ['tipo' => Periodo::TIPO_TRIMESTRAL, 'horas' => null],
            ['tipo' => Periodo::TIPO_CUATRIMESTRAL, 'horas' => null],
            ['tipo' => Periodo::TIPO_ANUAL_MODULAR, 'horas' => null],
            ['tipo' => Periodo::TIPO_CURSOS_CORTOS, 'horas' => Periodo::HORAS_INTENSIVAS],
            ['tipo' => Periodo::TIPO_CURSOS_CORTOS, 'horas' => Periodo::HORAS_FLEXIBLES],
        ];

        foreach ($escenarios as $escenario) {
            $reglas = $this->service->reglasPorDefecto($escenario['tipo'], $escenario['horas']);

            $this->assertSame(
                ['academico', 'asistencia_horas', 'inscripcion_cartera', 'notificaciones'],
                array_keys($reglas)
            );

            $this->assertSame(3.0, $reglas['academico']['nota_minima_aprobatoria']);
            $this->assertTrue($reglas['academico']['permitir_nivelaciones_docente']);
            $this->assertTrue($reglas['inscripcion_cartera']['bloquear_matricula_por_mora']);
            $this->assertSame(0, $reglas['inscripcion_cartera']['mora_maxima_permitida_cop']);
            $this->assertTrue($reglas['notificaciones']['alertas_automaticas_inasistencia_y_mora']);
            $this->assertFalse($reglas['academico']['editar_notas_tras_cierre_con_aval_admin']);
        }

        // Semestral
        $semestral = $this->service->reglasPorDefecto(Periodo::TIPO_SEMESTRAL);
        $this->assertSame(5, $semestral['academico']['dias_tolerancia_registro_notas']);
        $this->assertSame(10, $semestral['academico']['dias_plazo_nivelaciones']);
        $this->assertSame(75, $semestral['asistencia_horas']['porcentaje_asistencia_minima']);
        $this->assertFalse($semestral['asistencia_horas']['exigir_asistencia_minima']);
        $this->assertTrue($semestral['academico']['promocion_automatica_semestre']);

        // Trimestral y cuatrimestral
        foreach ([Periodo::TIPO_TRIMESTRAL, Periodo::TIPO_CUATRIMESTRAL] as $tipoCorto) {
            $reglas = $this->service->reglasPorDefecto($tipoCorto);
            $this->assertSame(3, $reglas['academico']['dias_tolerancia_registro_notas']);
            $this->assertSame(5, $reglas['academico']['dias_plazo_nivelaciones']);
            $this->assertSame(80, $reglas['asistencia_horas']['porcentaje_asistencia_minima']);
        }

        // Cursos cortos - intensivas
        $intensivas = $this->service->reglasPorDefecto(Periodo::TIPO_CURSOS_CORTOS, Periodo::HORAS_INTENSIVAS);
        $this->assertTrue($intensivas['asistencia_horas']['exigir_asistencia_minima']);
        $this->assertSame(80, $intensivas['asistencia_horas']['porcentaje_asistencia_minima']);
        $this->assertFalse($intensivas['asistencia_horas']['completar_por_horas_pactadas']);
        $this->assertSame(25, $intensivas['inscripcion_cartera']['cupo_maximo_grupo']);

        // Cursos cortos - flexibles
        $flexibles = $this->service->reglasPorDefecto(Periodo::TIPO_CURSOS_CORTOS, Periodo::HORAS_FLEXIBLES);
        $this->assertFalse($flexibles['asistencia_horas']['exigir_asistencia_minima']);
        $this->assertTrue($flexibles['asistencia_horas']['completar_por_horas_pactadas']);
        $this->assertSame(25, $flexibles['inscripcion_cartera']['cupo_maximo_grupo']);
    }

    public function test_normalizar_reglas_para_modal_maneja_json_null_e_incompleto(): void
    {
        $periodoNull = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'institucion_id' => null,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 — 2026',
            'codigo' => '2026-1',
            'anio' => 2026,
            'numero_ciclo' => 1,
            'tipo_matricula' => Periodo::MATRICULA_FECHAS_FIJAS,
            'matricula_inicio' => '2026-01-10',
            'matricula_fin' => '2026-01-25',
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-06-15',
            'activo' => true,
            'configuracion_reglas' => null,
        ]);

        $normNull = $this->service->normalizarReglasParaModal($periodoNull);
        $this->assertSame(['academico', 'asistencia_horas', 'inscripcion_cartera', 'notificaciones'], array_keys($normNull));
        $this->assertSame(3.0, $normNull['academico']['nota_minima_aprobatoria']);
        $this->assertSame(5, $normNull['academico']['dias_tolerancia_registro_notas']);
        $this->assertSame(75.0, $normNull['asistencia_horas']['porcentaje_asistencia_minima']);
        $this->assertFalse($normNull['academico']['editar_notas_tras_cierre_con_aval_admin']);

        $periodoIncompleto = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'institucion_id' => null,
            'nomenclatura' => 'Trimestre',
            'tipo_ciclo' => Periodo::TIPO_TRIMESTRAL,
            'nombre' => 'Trimestre 1 — 2026',
            'codigo' => '2026-T1',
            'anio' => 2026,
            'numero_ciclo' => 1,
            'tipo_matricula' => Periodo::MATRICULA_FECHAS_FIJAS,
            'matricula_inicio' => '2026-01-10',
            'matricula_fin' => '2026-01-20',
            'clases_inicio' => '2026-01-25',
            'clases_fin' => '2026-04-20',
            'activo' => true,
            'configuracion_reglas' => [
                'academico' => [
                    'nota_minima_aprobatoria' => '3.7',
                    'editar_notas_tras_cierre_con_aval_admin' => true,
                ],
            ],
        ]);

        $normIncompleto = $this->service->normalizarReglasParaModal($periodoIncompleto);
        $this->assertSame(3.7, $normIncompleto['academico']['nota_minima_aprobatoria']);
        $this->assertSame(3, $normIncompleto['academico']['dias_tolerancia_registro_notas']);
        $this->assertSame(5, $normIncompleto['academico']['dias_plazo_nivelaciones']);
        $this->assertSame(80.0, $normIncompleto['asistencia_horas']['porcentaje_asistencia_minima']);
        $this->assertTrue($normIncompleto['inscripcion_cartera']['bloquear_matricula_por_mora']);
        $this->assertTrue($normIncompleto['notificaciones']['alertas_automaticas_inasistencia_y_mora']);
        // Al no tener institucion_id debe forzarse a false.
        $this->assertFalse($normIncompleto['academico']['editar_notas_tras_cierre_con_aval_admin']);

        // Con institucion_id sí se preserva true.
        $periodoIncompleto->update(['institucion_id' => 10]);
        $normInst = $this->service->normalizarReglasParaModal($periodoIncompleto->fresh());
        $this->assertTrue($normInst['academico']['editar_notas_tras_cierre_con_aval_admin']);
    }

    public function test_codigos_sugeridos_unicos_secuenciales_por_tipo(): void
    {
        $this->assertSame('2026-1', $this->service->sugerirCodigo($this->docenteA, Periodo::TIPO_SEMESTRAL, 2026, 1));
        $this->assertSame('2026-T1', $this->service->sugerirCodigo($this->docenteA, Periodo::TIPO_TRIMESTRAL, 2026, 1));
        $this->assertSame('2026-C1', $this->service->sugerirCodigo($this->docenteA, Periodo::TIPO_CUATRIMESTRAL, 2026, 1));
        $this->assertSame('2026-A1', $this->service->sugerirCodigo($this->docenteA, Periodo::TIPO_ANUAL_MODULAR, 2026));
        $this->assertSame('2026-CC1', $this->service->sugerirCodigo($this->docenteA, Periodo::TIPO_CURSOS_CORTOS, 2026));

        $pSem = $this->crearPeriodoSemestral($this->docenteA, '2026-1', 1);
        $this->crearPeriodoPorTipo($this->docenteA, Periodo::TIPO_TRIMESTRAL, '2026-T1', 1);
        $this->crearPeriodoPorTipo($this->docenteA, Periodo::TIPO_CUATRIMESTRAL, '2026-C1', 1);
        $this->crearPeriodoPorTipo($this->docenteA, Periodo::TIPO_ANUAL_MODULAR, '2026-A1', null);
        $this->crearPeriodoPorTipo($this->docenteA, Periodo::TIPO_CURSOS_CORTOS, '2026-CC1', null, 40, Periodo::HORAS_INTENSIVAS);

        $this->assertSame('2026-1-2', $this->service->sugerirCodigo($this->docenteA, Periodo::TIPO_SEMESTRAL, 2026, 1));
        $this->assertSame('2026-1', $this->service->sugerirCodigo($this->docenteA, Periodo::TIPO_SEMESTRAL, 2026, 1, $pSem->id));
        $this->assertSame('2026-2', $this->service->sugerirCodigo($this->docenteA, Periodo::TIPO_SEMESTRAL, 2026, 2));
        $this->assertSame('2026-T1-2', $this->service->sugerirCodigo($this->docenteA, Periodo::TIPO_TRIMESTRAL, 2026, 1));
        $this->assertSame('2026-T2', $this->service->sugerirCodigo($this->docenteA, Periodo::TIPO_TRIMESTRAL, 2026, 2));
        $this->assertSame('2026-C1-2', $this->service->sugerirCodigo($this->docenteA, Periodo::TIPO_CUATRIMESTRAL, 2026, 1));
        $this->assertSame('2026-A2', $this->service->sugerirCodigo($this->docenteA, Periodo::TIPO_ANUAL_MODULAR, 2026));
        $this->assertSame('2026-CC2', $this->service->sugerirCodigo($this->docenteA, Periodo::TIPO_CURSOS_CORTOS, 2026));

        // Independencia entre docentes: Docente B sigue recibiendo 2026-1.
        $this->assertSame('2026-1', $this->service->sugerirCodigo($this->docenteB, Periodo::TIPO_SEMESTRAL, 2026, 1));
    }

    public function test_crud_completo_y_conservacion_de_reglas_base_al_cambiar_tipo_o_horas(): void
    {
        $periodo = $this->crearPeriodoSemestral($this->docenteA, '2026-1', 1);

        $this->assertDatabaseHas('periodos', [
            'id' => $periodo->id,
            'docente_id' => $this->docenteA->id,
            'codigo' => '2026-1',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'activo' => true,
        ]);

        // Personalizamos las 5 reglas base y una específica semestral.
        $this->service->guardarReglas($this->docenteA, $periodo->id, [
            'academico' => [
                'nota_minima_aprobatoria' => 3.5,
                'permitir_nivelaciones_docente' => false,
                'max_materias_reprobadas_permitidas' => 2,
                'dias_tolerancia_registro_notas' => 9,
                'dias_plazo_nivelaciones' => 14,
            ],
            'asistencia_horas' => [
                'exigir_asistencia_minima' => true,
                'porcentaje_asistencia_minima' => 85,
            ],
            'inscripcion_cartera' => [
                'bloquear_matricula_por_mora' => false,
                'mora_maxima_permitida_cop' => 50000,
            ],
            'notificaciones' => [
                'alertas_automaticas_inasistencia_y_mora' => false,
            ],
        ]);

        // Cambiar semestral -> trimestral debe conservar las 5 reglas base y recalcular los defaults específicos.
        $trimestral = $this->service->actualizarPeriodo($this->docenteA, $periodo->id, [
            'nomenclatura' => 'Trimestre',
            'tipo_ciclo' => Periodo::TIPO_TRIMESTRAL,
            'anio' => 2026,
            'numero_ciclo' => 1,
            'codigo' => '2026-T1',
            'matricula_inicio' => '2026-01-10',
            'matricula_fin' => '2026-01-20',
            'clases_inicio' => '2026-01-25',
            'clases_fin' => '2026-04-25',
        ]);

        $this->assertSame(Periodo::TIPO_TRIMESTRAL, $trimestral->tipo_ciclo);
        $this->assertSame(3.5, (float) $trimestral->configuracion_reglas['academico']['nota_minima_aprobatoria']);
        $this->assertFalse($trimestral->configuracion_reglas['academico']['permitir_nivelaciones_docente']);
        $this->assertFalse($trimestral->configuracion_reglas['inscripcion_cartera']['bloquear_matricula_por_mora']);
        $this->assertSame(50000, $trimestral->configuracion_reglas['inscripcion_cartera']['mora_maxima_permitida_cop']);
        $this->assertFalse($trimestral->configuracion_reglas['notificaciones']['alertas_automaticas_inasistencia_y_mora']);
        // Específicas recalculadas para trimestral.
        $this->assertSame(3, $trimestral->configuracion_reglas['academico']['dias_tolerancia_registro_notas']);
        $this->assertSame(5, $trimestral->configuracion_reglas['academico']['dias_plazo_nivelaciones']);
        $this->assertSame(80, $trimestral->configuracion_reglas['asistencia_horas']['porcentaje_asistencia_minima']);

        // Cambiar a cursos_cortos + intensivas -> flexibles conserva reglas base y actualiza flags de horas.
        $intensivo = $this->service->actualizarPeriodo($this->docenteA, $periodo->id, [
            'nomenclatura' => 'Curso Corto',
            'tipo_ciclo' => Periodo::TIPO_CURSOS_CORTOS,
            'nombre' => 'Curso Intensivo',
            'anio' => 2026,
            'codigo' => '2026-CC1',
            'numero_horas' => 40,
            'tipo_horas' => Periodo::HORAS_INTENSIVAS,
            'matricula_inicio' => '2026-02-01',
            'matricula_fin' => '2026-02-10',
            'clases_inicio' => '2026-02-15',
            'clases_fin' => '2026-03-15',
        ]);
        $this->assertTrue($intensivo->configuracion_reglas['asistencia_horas']['exigir_asistencia_minima']);
        $this->assertFalse($intensivo->configuracion_reglas['asistencia_horas']['completar_por_horas_pactadas']);

        $flexible = $this->service->actualizarPeriodo($this->docenteA, $periodo->id, [
            'nomenclatura' => 'Curso Corto',
            'tipo_ciclo' => Periodo::TIPO_CURSOS_CORTOS,
            'nombre' => 'Curso Flexible',
            'anio' => 2026,
            'codigo' => '2026-CC1',
            'numero_horas' => 60,
            'tipo_horas' => Periodo::HORAS_FLEXIBLES,
            'matricula_inicio' => '2026-02-01',
            'matricula_fin' => '2026-02-10',
            'clases_inicio' => '2026-02-15',
            'clases_fin' => '2026-04-15',
        ]);
        $this->assertSame(3.5, (float) $flexible->configuracion_reglas['academico']['nota_minima_aprobatoria']);
        $this->assertFalse($flexible->configuracion_reglas['academico']['permitir_nivelaciones_docente']);
        $this->assertFalse($flexible->configuracion_reglas['inscripcion_cartera']['bloquear_matricula_por_mora']);
        $this->assertSame(50000, $flexible->configuracion_reglas['inscripcion_cartera']['mora_maxima_permitida_cop']);
        $this->assertFalse($flexible->configuracion_reglas['notificaciones']['alertas_automaticas_inasistencia_y_mora']);
        $this->assertFalse($flexible->configuracion_reglas['asistencia_horas']['exigir_asistencia_minima']);
        $this->assertTrue($flexible->configuracion_reglas['asistencia_horas']['completar_por_horas_pactadas']);

        // Alternar estado
        $inactivo = $this->service->alternarEstado($this->docenteA, $periodo->id);
        $this->assertFalse($inactivo->activo);

        $activo = $this->service->alternarEstado($this->docenteA, $periodo->id);
        $this->assertTrue($activo->activo);

        // Eliminar
        $this->service->eliminarPeriodo($this->docenteA, $periodo->id);
        $this->assertDatabaseMissing('periodos', ['id' => $periodo->id]);
    }

    public function test_validaciones_de_fechas_en_crear_periodo(): void
    {
        $base = [
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'anio' => 2026,
            'numero_ciclo' => 1,
            'codigo' => '2026-VAL',
            'matricula_inicio' => '2026-02-10',
            'matricula_fin' => '2026-02-05',
            'clases_inicio' => '2026-02-15',
            'clases_fin' => '2026-06-15',
        ];

        $this->assertValidationErrorKeys(
            fn () => $this->service->crearPeriodo($this->docenteA, $base),
            ['matricula_fin']
        );

        $this->assertValidationErrorKeys(
            fn () => $this->service->crearPeriodo($this->docenteA, array_merge($base, [
                'matricula_fin' => '2026-02-12',
                'tiene_matricula_extraordinaria' => true,
                'matricula_extra_inicio' => null,
                'matricula_extra_fin' => null,
            ])),
            ['matricula_extra_inicio', 'matricula_extra_fin']
        );

        $this->assertValidationErrorKeys(
            fn () => $this->service->crearPeriodo($this->docenteA, array_merge($base, [
                'matricula_fin' => '2026-02-12',
                'clases_inicio' => '2026-06-20',
                'clases_fin' => '2026-06-10',
            ])),
            ['clases_fin']
        );

        // Inscripción continua en anual_modular permite matrículas nullable.
        $continua = $this->service->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Año Lectivo',
            'tipo_ciclo' => Periodo::TIPO_ANUAL_MODULAR,
            'nombre' => 'Año Abierto 2026',
            'anio' => 2026,
            'codigo' => '2026-A1',
            'tipo_matricula' => Periodo::MATRICULA_INSCRIPCION_CONTINUA,
            'matricula_inicio' => null,
            'matricula_fin' => null,
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-11-30',
        ]);

        $this->assertNull($continua->matricula_inicio);
        $this->assertNull($continua->matricula_fin);
        $this->assertTrue($continua->esInscripcionContinua());
    }

    public function test_validaciones_de_reglas_y_aval_administrativo_por_institucion(): void
    {
        $semIndep = $this->crearPeriodoSemestral($this->docenteA, '2026-1', 1, [
            'institucion_id' => null,
            'tiene_matricula_extraordinaria' => true,
            'matricula_extra_inicio' => '2026-01-26',
            'matricula_extra_fin' => '2026-01-31',
        ]);

        $this->assertValidationErrorKeys(
            fn () => $this->service->guardarReglas($this->docenteA, $semIndep->id, [
                'academico' => [
                    'nota_minima_aprobatoria' => 5.5,
                    'max_materias_reprobadas_permitidas' => -1,
                    'dias_tolerancia_registro_notas' => -2,
                    'dias_plazo_nivelaciones' => -3,
                ],
                'asistencia_horas' => [
                    'porcentaje_asistencia_minima' => 105,
                ],
                'inscripcion_cartera' => [
                    'mora_maxima_permitida_cop' => -1000,
                    'porcentaje_recargo_matricula_extemporanea' => 120,
                ],
            ]),
            [
                'academico.nota_minima_aprobatoria',
                'academico.max_materias_reprobadas_permitidas',
                'academico.dias_tolerancia_registro_notas',
                'academico.dias_plazo_nivelaciones',
                'asistencia_horas.porcentaje_asistencia_minima',
                'inscripcion_cartera.mora_maxima_permitida_cop',
                'inscripcion_cartera.porcentaje_recargo_matricula_extemporanea',
            ]
        );

        // Nota < 0 y porcentaje < 0
        $this->assertValidationErrorKeys(
            fn () => $this->service->guardarReglas($this->docenteA, $semIndep->id, [
                'academico' => ['nota_minima_aprobatoria' => -0.5],
                'asistencia_horas' => ['porcentaje_asistencia_minima' => -10],
            ]),
            ['academico.nota_minima_aprobatoria', 'asistencia_horas.porcentaje_asistencia_minima']
        );

        // Cupo mínimo >= 1 en cursos_cortos
        $curso = $this->crearPeriodoPorTipo($this->docenteA, Periodo::TIPO_CURSOS_CORTOS, '2026-CC1', null, 30, Periodo::HORAS_INTENSIVAS);
        $this->assertValidationErrorKeys(
            fn () => $this->service->guardarReglas($this->docenteA, $curso->id, [
                'inscripcion_cartera' => ['cupo_maximo_grupo' => 0],
            ]),
            ['inscripcion_cartera.cupo_maximo_grupo']
        );

        // Aval admin forzado a false cuando institucion_id es null
        $reglasIndep = $this->service->normalizarReglasParaModal($semIndep);
        $reglasIndep['academico']['nota_minima_aprobatoria'] = 3.2;
        $reglasIndep['academico']['editar_notas_tras_cierre_con_aval_admin'] = true;

        $guardadoIndep = $this->service->guardarReglas($this->docenteA, $semIndep->id, $reglasIndep);
        $this->assertFalse($guardadoIndep->configuracion_reglas['academico']['editar_notas_tras_cierre_con_aval_admin']);

        // Con institucion_id = 10 sí permite guardar true
        $semInst = $this->crearPeriodoSemestral($this->docenteA, '2026-2', 2, [
            'institucion_id' => 10,
        ]);
        $reglasInst = $this->service->normalizarReglasParaModal($semInst);
        $reglasInst['academico']['nota_minima_aprobatoria'] = 3.2;
        $reglasInst['academico']['editar_notas_tras_cierre_con_aval_admin'] = true;

        $guardadoInst = $this->service->guardarReglas($this->docenteA, $semInst->id, $reglasInst);
        $this->assertTrue($guardadoInst->configuracion_reglas['academico']['editar_notas_tras_cierre_con_aval_admin']);
    }

    public function test_sincronizacion_de_los_siete_hitos_con_calendario_eventos(): void
    {
        $periodo = $this->crearPeriodoSemestral($this->docenteA, '2026-1', 1, [
            'matricula_inicio' => '2026-01-10',
            'matricula_fin' => '2026-01-25',
            'tiene_matricula_extraordinaria' => true,
            'matricula_extra_inicio' => '2026-01-26',
            'matricula_extra_fin' => '2026-01-31',
            'cierre_notas_fecha' => '2026-06-20',
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-06-15',
        ]);

        $eventos = CalendarioEvento::query()
            ->where('origen_id', $periodo->id)
            ->whereIn('origen_tipo', CalendarioEvento::ORIGENES_PERIODO)
            ->get()
            ->keyBy('origen_tipo');

        $this->assertCount(7, $eventos);

        $importantes = [
            CalendarioEvento::ORIGEN_PERIODO_MATRICULA_INICIO,
            CalendarioEvento::ORIGEN_PERIODO_MATRICULA_FIN,
            CalendarioEvento::ORIGEN_PERIODO_MATRICULA_EXTRA_INICIO,
            CalendarioEvento::ORIGEN_PERIODO_MATRICULA_EXTRA_FIN,
            CalendarioEvento::ORIGEN_PERIODO_CIERRE_NOTAS,
        ];

        foreach ($importantes as $origen) {
            $this->assertSame(CalendarioEvento::TIPO_IMPORTANTE, $eventos[$origen]->tipo);
            $this->assertTrue($eventos[$origen]->es_importante);
        }

        $institucionales = [
            CalendarioEvento::ORIGEN_PERIODO_CLASES_INICIO,
            CalendarioEvento::ORIGEN_PERIODO_CLASES_FIN,
        ];

        foreach ($institucionales as $origen) {
            $this->assertSame(CalendarioEvento::TIPO_INSTITUCIONAL, $eventos[$origen]->tipo);
            $this->assertFalse($eventos[$origen]->es_importante);
        }

        // Creamos una notificación ligada al hito de cierre de notas para validar limpieza en cascada.
        $notif = CalendarioNotificacion::create([
            'user_id' => $this->usuarioDocenteA->id,
            'origen_tipo' => CalendarioNotificacion::ORIGEN_EVENTO,
            'origen_id' => $eventos[CalendarioEvento::ORIGEN_PERIODO_CIERRE_NOTAS]->id,
            'fecha_evento' => '2026-06-20',
            'titulo' => 'Cierre de notas',
            'mensaje' => 'Recordatorio de cierre',
        ]);

        // Desactivar elimina los 7 hitos y la notificación.
        $this->service->alternarEstado($this->docenteA, $periodo->id, false);
        $this->assertSame(
            0,
            CalendarioEvento::query()
                ->where('origen_id', $periodo->id)
                ->whereIn('origen_tipo', CalendarioEvento::ORIGENES_PERIODO)
                ->count()
        );
        $this->assertDatabaseMissing('calendario_notificaciones', ['id' => $notif->id]);

        // Reactivar vuelve a crear los 7 hitos.
        $this->service->alternarEstado($this->docenteA, $periodo->id, true);
        $this->assertSame(
            7,
            CalendarioEvento::query()
                ->where('origen_id', $periodo->id)
                ->whereIn('origen_tipo', CalendarioEvento::ORIGENES_PERIODO)
                ->count()
        );

        // Desmarcar extraordinaria y borrar cierre_notas_fecha elimina los 3 hitos sobrantes.
        $this->service->actualizarPeriodo($this->docenteA, $periodo->id, [
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'anio' => 2026,
            'numero_ciclo' => 1,
            'codigo' => '2026-1',
            'matricula_inicio' => '2026-01-10',
            'matricula_fin' => '2026-01-25',
            'tiene_matricula_extraordinaria' => false,
            'cierre_notas_fecha' => null,
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-06-15',
        ]);

        $restantes = CalendarioEvento::query()
            ->where('origen_id', $periodo->id)
            ->whereIn('origen_tipo', CalendarioEvento::ORIGENES_PERIODO)
            ->pluck('origen_tipo')
            ->all();

        $this->assertEqualsCanonicalizing([
            CalendarioEvento::ORIGEN_PERIODO_MATRICULA_INICIO,
            CalendarioEvento::ORIGEN_PERIODO_MATRICULA_FIN,
            CalendarioEvento::ORIGEN_PERIODO_CLASES_INICIO,
            CalendarioEvento::ORIGEN_PERIODO_CLASES_FIN,
        ], $restantes);

        // Eliminar el período borra también sus eventos y notificaciones.
        $eventoClasesId = CalendarioEvento::query()
            ->where('origen_id', $periodo->id)
            ->where('origen_tipo', CalendarioEvento::ORIGEN_PERIODO_CLASES_INICIO)
            ->value('id');

        $notifFinal = CalendarioNotificacion::create([
            'user_id' => $this->usuarioDocenteA->id,
            'origen_tipo' => CalendarioNotificacion::ORIGEN_EVENTO,
            'origen_id' => $eventoClasesId,
            'fecha_evento' => '2026-02-01',
            'titulo' => 'Inicio de clases',
            'mensaje' => 'Recordatorio de clases',
        ]);

        $this->service->eliminarPeriodo($this->docenteA, $periodo->id);

        $this->assertDatabaseMissing('periodos', ['id' => $periodo->id]);
        $this->assertSame(
            0,
            CalendarioEvento::query()
                ->where('origen_id', $periodo->id)
                ->whereIn('origen_tipo', CalendarioEvento::ORIGENES_PERIODO)
                ->count()
        );
        $this->assertDatabaseMissing('calendario_notificaciones', ['id' => $notifFinal->id]);
    }

    public function test_regla_de_fecha_de_inicio_futura_en_uso_y_calendario(): void
    {
        $materia = Materia::create(['nombre' => 'Álgebra Lineal']);
        $grupo = Grupo::create([
            'docente_id' => $this->docenteA->id,
            'materia_id' => $materia->id,
            'anio' => 2027,
            'semestre' => 2,
            'fecha_creacion' => now()->toDateString(),
        ]);
        $userEst = User::factory()->create(['role_id' => $this->rolEstudiante->id]);
        $estudiante = Estudiante::create(['user_id' => $userEst->id, 'carrera' => 'Ingeniería']);
        $grupo->estudiantes()->attach($estudiante->id);

        Carbon::setTestNow(Carbon::create(2026, 1, 1, 9, 0, 0, PeriodoService::ZONA_HORARIA));

        $periodoFuturo = $this->service->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'anio' => 2027,
            'numero_ciclo' => 2,
            'codigo' => '2027-2',
            'matricula_inicio' => '2027-08-01',
            'matricula_fin' => '2027-08-15',
            'clases_inicio' => '2027-08-20',
            'clases_fin' => '2027-12-10',
            'activo' => true,
        ]);

        $calendario = app(CalendarioService::class);
        $rangoInicio = Carbon::create(2027, 8, 1, 0, 0, 0, PeriodoService::ZONA_HORARIA);
        $rangoFin = Carbon::create(2027, 12, 31, 0, 0, 0, PeriodoService::ZONA_HORARIA);

        // El 2026-01-01 aún no ha iniciado -> NO aparece en uso ni en calendarios.
        $this->assertFalse(
            $this->service->listarDisponiblesParaUso($this->docenteA)->contains('id', $periodoFuturo->id)
        );
        $itemsDocAntes = $calendario->obtenerItemsEnRangoParaDocente($this->docenteA, $rangoInicio, $rangoFin);
        $itemsEstAntes = $calendario->obtenerItemsEnRangoParaEstudiante($estudiante, $rangoInicio, $rangoFin);

        $this->assertCount(
            0,
            array_filter($itemsDocAntes, fn (array $item): bool => str_contains($item['titulo'], 'Semestre 2 — 2027'))
        );
        $this->assertCount(
            0,
            array_filter($itemsEstAntes, fn (array $item): bool => str_contains($item['titulo'], 'Semestre 2 — 2027'))
        );

        // Al avanzar al día de inicio (2027-08-01) aparece automáticamente y con editable = false.
        Carbon::setTestNow(Carbon::create(2027, 8, 1, 9, 0, 0, PeriodoService::ZONA_HORARIA));

        $this->assertTrue(
            $this->service->listarDisponiblesParaUso($this->docenteA)->contains('id', $periodoFuturo->id)
        );

        $itemsDocDespues = array_values(array_filter(
            $calendario->obtenerItemsEnRangoParaDocente($this->docenteA, $rangoInicio, $rangoFin),
            fn (array $item): bool => str_contains($item['titulo'], 'Semestre 2 — 2027')
        ));
        $itemsEstDespues = array_values(array_filter(
            $calendario->obtenerItemsEnRangoParaEstudiante($estudiante, $rangoInicio, $rangoFin),
            fn (array $item): bool => str_contains($item['titulo'], 'Semestre 2 — 2027')
        ));

        $this->assertCount(4, $itemsDocDespues);
        $this->assertCount(4, $itemsEstDespues);

        foreach (array_merge($itemsDocDespues, $itemsEstDespues) as $item) {
            $this->assertFalse($item['editable']);
        }
    }

    public function test_integracion_con_analisis_cobros_y_calendario_presentacion(): void
    {
        // Período semestral vigente para 2027-1 (inició antes del 2026-03-15) -> debe sumarse a cobros y subtítulo.
        $periodoVigente = $this->service->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Ciclo Especial',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'anio' => 2027,
            'numero_ciclo' => 1,
            'codigo' => '2027-1',
            'matricula_inicio' => '2026-03-01',
            'matricula_fin' => '2026-03-20',
            'clases_inicio' => '2026-04-01',
            'clases_fin' => '2026-08-30',
            'activo' => true,
        ]);

        // Período futuro 2028-2 -> NO debe aparecer en cobros ni desplazar el subtítulo.
        $this->service->crearPeriodo($this->docenteA, [
            'nomenclatura' => 'Semestre Futuro',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'anio' => 2028,
            'numero_ciclo' => 2,
            'codigo' => '2028-2',
            'matricula_inicio' => '2028-07-01',
            'matricula_fin' => '2028-07-20',
            'clases_inicio' => '2028-08-01',
            'clases_fin' => '2028-12-10',
            'activo' => true,
        ]);

        $semestres = app(AnalisisCobrosService::class)->listarSemestresDisponibles($this->docenteA);
        $claves = array_column($semestres, 'clave');

        $this->assertContains('2027-1', $claves);
        $this->assertNotContains('2028-2', $claves);

        $this->actingAs($this->usuarioDocenteA);
        $this->assertSame(
            $periodoVigente->nombre,
            CalendarioPresentacion::subtituloPeriodoActivo(2026, 3)
        );
    }

    public function test_aislamiento_multi_docente(): void
    {
        $periodoA = $this->crearPeriodoSemestral($this->docenteA, '2026-1', 1);

        $listadoB = $this->service->listarParaDocente($this->docenteB);
        $this->assertSame([], $listadoB['items']);

        $this->assertThrows(
            fn () => $this->service->actualizarPeriodo($this->docenteB, $periodoA->id, [
                'nomenclatura' => 'Intrusión',
                'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
                'anio' => 2026,
                'numero_ciclo' => 1,
                'codigo' => '2026-1',
                'matricula_inicio' => '2026-01-10',
                'matricula_fin' => '2026-01-20',
                'clases_inicio' => '2026-02-01',
                'clases_fin' => '2026-06-15',
            ]),
            ModelNotFoundException::class
        );

        $this->assertThrows(
            fn () => $this->service->alternarEstado($this->docenteB, $periodoA->id),
            ModelNotFoundException::class
        );

        $this->assertThrows(
            fn () => $this->service->eliminarPeriodo($this->docenteB, $periodoA->id),
            ModelNotFoundException::class
        );

        $this->assertThrows(
            fn () => $this->service->guardarReglas($this->docenteB, $periodoA->id, [
                'academico' => ['nota_minima_aprobatoria' => 1.0],
            ]),
            ModelNotFoundException::class
        );

        $periodoA->refresh();
        $this->assertSame('Semestre', $periodoA->nomenclatura);
        $this->assertTrue($periodoA->activo);
    }

    /**
     * @param  array<string, mixed>  $sobrescrituras
     */
    private function crearPeriodoSemestral(Docente $docente, string $codigo, int $numeroCiclo, array $sobrescrituras = []): Periodo
    {
        return $this->service->crearPeriodo($docente, array_merge([
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'anio' => 2026,
            'numero_ciclo' => $numeroCiclo,
            'codigo' => $codigo,
            'matricula_inicio' => '2026-01-10',
            'matricula_fin' => '2026-01-25',
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-06-15',
            'activo' => true,
        ], $sobrescrituras));
    }

    private function crearPeriodoPorTipo(
        Docente $docente,
        string $tipoCiclo,
        string $codigo,
        ?int $numeroCiclo,
        ?int $numeroHoras = null,
        ?string $tipoHoras = null
    ): Periodo {
        $datos = [
            'nomenclatura' => match ($tipoCiclo) {
                Periodo::TIPO_TRIMESTRAL => 'Trimestre',
                Periodo::TIPO_CUATRIMESTRAL => 'Cuatrimestre',
                Periodo::TIPO_ANUAL_MODULAR => 'Año Lectivo',
                Periodo::TIPO_CURSOS_CORTOS => 'Curso Corto',
                default => 'Semestre',
            },
            'tipo_ciclo' => $tipoCiclo,
            'anio' => 2026,
            'numero_ciclo' => $numeroCiclo,
            'codigo' => $codigo,
            'matricula_inicio' => '2026-01-10',
            'matricula_fin' => '2026-01-25',
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-05-15',
            'activo' => true,
        ];

        if ($tipoCiclo === Periodo::TIPO_CURSOS_CORTOS) {
            $datos['numero_horas'] = $numeroHoras ?? 40;
            $datos['tipo_horas'] = $tipoHoras ?? Periodo::HORAS_INTENSIVAS;
            $datos['nombre'] = "Curso {$codigo}";
        }

        return $this->service->crearPeriodo($docente, $datos);
    }

    /**
     * @param  array<int, string>  $clavesEsperadas
     */
    private function assertValidationErrorKeys(callable $accion, array $clavesEsperadas): void
    {
        try {
            $accion();
            $this->fail('Se esperaba ValidationException con claves: '.implode(', ', $clavesEsperadas));
        } catch (ValidationException $e) {
            foreach ($clavesEsperadas as $clave) {
                $this->assertArrayHasKey($clave, $e->errors(), "Falta el error de validación esperado para '{$clave}'.");
            }
        }
    }
}
