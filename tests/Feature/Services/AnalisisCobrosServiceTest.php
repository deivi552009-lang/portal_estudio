<?php

namespace Tests\Feature\Services;

use App\Models\CobroEstudiante;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\InformeFinanciero;
use App\Models\Materia;
use App\Models\PagoCobro;
use App\Models\PeriodoAcademico;
use App\Models\Role;
use App\Models\TarifaCobro;
use App\Models\User;
use App\Services\AnalisisCobrosService;
use App\Services\CobrosService;
use App\Services\Ia\DTOs\RespuestaIa;
use App\Services\Ia\DTOs\SolicitudIa;
use App\Services\Ia\DTOs\UsoIa;
use App\Services\Ia\EnrutadorProveedorIaService;
use App\Services\InformeFinancieroExportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use ZipArchive;

class AnalisisCobrosServiceTest extends TestCase
{
    use RefreshDatabase;

    private AnalisisCobrosService $analisisService;

    private CobrosService $cobrosService;

    private InformeFinancieroExportService $exportService;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $userDocenteA;

    private Docente $docenteA;

    private User $userDocenteB;

    private Docente $docenteB;

    private Estudiante $estudiante1;

    private Estudiante $estudiante2;

    private Estudiante $estudiante3;

    private Estudiante $estudianteSoloB;

    private Grupo $grupoA1;

    private Grupo $grupoA2;

    private Grupo $grupoB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        CobrosService::resetCacheTablas();
        AnalisisCobrosService::resetCacheTablas();

        $this->cobrosService = app(CobrosService::class);
        $this->analisisService = app(AnalisisCobrosService::class);
        $this->exportService = app(InformeFinancieroExportService::class);

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->userDocenteA = User::factory()->create([
            'name' => 'Prof. Laura Gómez',
            'email' => 'laura.gomez@example.com',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->userDocenteA->id]);

        $this->userDocenteB = User::factory()->create([
            'name' => 'Prof. Carlos Ruiz',
            'email' => 'carlos.ruiz@example.com',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->userDocenteB->id]);

        $this->estudiante1 = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Sofía Díaz',
                'email' => 'sofia.diaz@privado.test',
                'role_id' => $this->rolEstudiante->id,
            ])->id,
        ]);

        $this->estudiante2 = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Mateo López',
                'email' => 'mateo.lopez@privado.test',
                'role_id' => $this->rolEstudiante->id,
            ])->id,
        ]);

        $this->estudiante3 = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Valentina Torres',
                'email' => 'valentina.torres@privado.test',
                'role_id' => $this->rolEstudiante->id,
            ])->id,
        ]);

        $this->estudianteSoloB = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Andrés Mejía',
                'email' => 'andres.mejia@privado.test',
                'role_id' => $this->rolEstudiante->id,
            ])->id,
        ]);

        $this->grupoA1 = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Algoritmos'])->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-07-01',
        ]);

        $this->grupoA2 = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Compiladores'])->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-07-01',
        ]);

        $this->grupoB = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Bases de Datos'])->id,
            'docente_id' => $this->docenteB->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-07-01',
        ]);

        $this->grupoA1->estudiantes()->attach([$this->estudiante1->id, $this->estudiante2->id]);
        $this->grupoA2->estudiantes()->attach([$this->estudiante3->id]);
        $this->grupoB->estudiantes()->attach([$this->estudianteSoloB->id]);

        $this->cobrosService->alternarModuloActivo($this->docenteA, true);
        $this->cobrosService->alternarModuloActivo($this->docenteB, true);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();

        parent::tearDown();
    }

    private function crearTarifaDirecta(Docente $docente, array $overrides = []): TarifaCobro
    {
        return TarifaCobro::create(array_merge([
            'docente_id' => $docente->id,
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Base',
            'valor' => 200000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => true,
        ], $overrides));
    }

    private function crearCobroDirecto(
        Docente $docente,
        TarifaCobro $tarifa,
        Estudiante $estudiante,
        Grupo $grupo,
        array $overrides = [],
    ): CobroEstudiante {
        $valorNeto = (int) ($overrides['valor_neto'] ?? $overrides['valor_original'] ?? $tarifa->valor);
        $pagado = (int) ($overrides['pagado'] ?? 0);
        $saldo = (int) ($overrides['saldo'] ?? max(0, $valorNeto - $pagado));

        return CobroEstudiante::create(array_merge([
            'docente_id' => $docente->id,
            'tarifa_cobro_id' => $tarifa->id,
            'estudiante_id' => $estudiante->id,
            'grupo_id' => $grupo->id,
            'numero_cuota' => 1,
            'total_cuotas' => 1,
            'etiqueta_concepto' => $tarifa->nombre,
            'valor_original' => $valorNeto,
            'descuento_aplicado' => 0,
            'valor_neto' => $valorNeto,
            'pagado' => $pagado,
            'saldo' => $saldo,
            'fecha_vencimiento' => '2026-09-20',
            'estado' => $saldo === 0 ? CobroEstudiante::ESTADO_AL_DIA : CobroEstudiante::ESTADO_PENDIENTE,
        ], $overrides));
    }

    private function crearPagoDirecto(
        Docente $docente,
        CobroEstudiante $cobro,
        array $overrides = [],
    ): PagoCobro {
        static $seq = 1;
        $num = $seq++;

        return PagoCobro::create(array_merge([
            'numero_recibo' => 'REC-TEST-'.str_pad((string) $num, 5, '0', STR_PAD_LEFT),
            'docente_id' => $docente->id,
            'cobro_estudiante_id' => $cobro->id,
            'estudiante_id' => $cobro->estudiante_id,
            'tarifa_cobro_id' => $cobro->tarifa_cobro_id,
            'descuento_aplicado_monto' => 0,
            'beca_aplicada_monto' => 0,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => (int) $cobro->valor_neto,
            'fecha_pago' => '2026-09-10',
            'metodo_pago' => PagoCobro::METODO_TRANSFERENCIA,
            'estado' => PagoCobro::ESTADO_APROBADO,
        ], $overrides));
    }

    public function test_listar_semestres_disponibles_devuelve_orden_descendente_e_incluye_actual_anterior_y_anio_previo(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));

        PeriodoAcademico::create([
            'anio' => 2024,
            'semestre' => 1,
            'activo' => false,
        ]);

        $tarifa = $this->crearTarifaDirecta($this->docenteA);
        $cobro = $this->crearCobroDirecto($this->docenteA, $tarifa, $this->estudiante1, $this->grupoA1, [
            'fecha_vencimiento' => '2023-10-15',
        ]);
        $this->crearPagoDirecto($this->docenteA, $cobro, [
            'fecha_pago' => '2023-03-10',
        ]);

        $semestres = $this->analisisService->listarSemestresDisponibles($this->docenteA);
        $claves = array_column($semestres, 'clave');

        // Actual (2026-2), anterior (2026-1), equivalentes año previo (2025-2, 2025-1),
        // más los detectados en periodos_academicos (2024-1), cobros (2023-2) y pagos (2023-1)
        $this->assertContains('2026-2', $claves);
        $this->assertContains('2026-1', $claves);
        $this->assertContains('2025-2', $claves);
        $this->assertContains('2025-1', $claves);
        $this->assertContains('2024-1', $claves);
        $this->assertContains('2023-2', $claves);
        $this->assertContains('2023-1', $claves);

        $ordenadas = $claves;
        rsort($ordenadas, SORT_STRING);
        $this->assertSame($ordenadas, $claves);
        $this->assertSame('2026-2', $claves[0]);
        $this->assertSame('Semestre 2 - 2026', $semestres[0]['etiqueta']);
        $this->assertSame('Jul - Dic 2026', $semestres[0]['rango_etiqueta']);
        $this->assertCount(6, $semestres[0]['meses']);
    }

    public function test_cargar_analitica_calcula_kpis_exactos_arqueo_distribucion_grupos_y_mora_antiguedad(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));

        $tarifaMensual = $this->crearTarifaDirecta($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Septiembre',
            'valor' => 300000,
        ]);
        $tarifaMatricula = $this->crearTarifaDirecta($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula 2026-2',
            'valor' => 500000,
        ]);
        $tarifaDocenteB = $this->crearTarifaDirecta($this->docenteB, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Docente B',
            'valor' => 999000,
        ]);

        // Estudiante 1 (Grupo A1): Matrícula pagada en Transferencia (500.000) + Mensualidad vencida 10 días (300.000 -> 1_15)
        $c1Mat = $this->crearCobroDirecto($this->docenteA, $tarifaMatricula, $this->estudiante1, $this->grupoA1, [
            'valor_neto' => 500000,
            'pagado' => 500000,
            'saldo' => 0,
            'fecha_vencimiento' => '2026-09-10',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        $this->crearPagoDirecto($this->docenteA, $c1Mat, [
            'monto' => 500000,
            'fecha_pago' => '2026-09-05',
            'metodo_pago' => PagoCobro::METODO_TRANSFERENCIA,
        ]);
        $this->crearCobroDirecto($this->docenteA, $tarifaMensual, $this->estudiante1, $this->grupoA1, [
            'valor_neto' => 300000,
            'pagado' => 0,
            'saldo' => 300000,
            'fecha_vencimiento' => '2026-09-05', // 10 días mora (1_15)
            'estado' => CobroEstudiante::ESTADO_EN_MORA,
        ]);

        // Estudiante 2 (Grupo A1): Abono Nequi (100.000) sobre cuota de 300.000 vencida hace 20 días (16_30) -> saldo 200.000
        $c2Men = $this->crearCobroDirecto($this->docenteA, $tarifaMensual, $this->estudiante2, $this->grupoA1, [
            'valor_neto' => 300000,
            'pagado' => 100000,
            'saldo' => 200000,
            'fecha_vencimiento' => '2026-08-26', // 20 días mora (16_30)
            'estado' => CobroEstudiante::ESTADO_EN_MORA,
        ]);
        $this->crearPagoDirecto($this->docenteA, $c2Men, [
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 100000,
            'fecha_pago' => '2026-08-28',
            'metodo_pago' => PagoCobro::METODO_NEQUI_DAVIPLATA,
        ]);

        // Estudiante 3 (Grupo A2): Pago Efectivo (200.000) sobre Matrícula de 200.000 + Mensualidad por vencer (2026-09-25, saldo 150.000) + mora +30 días (2026-08-01, saldo 250.000)
        $c3Mat = $this->crearCobroDirecto($this->docenteA, $tarifaMatricula, $this->estudiante3, $this->grupoA2, [
            'valor_neto' => 200000,
            'pagado' => 200000,
            'saldo' => 0,
            'fecha_vencimiento' => '2026-09-12',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        $this->crearPagoDirecto($this->docenteA, $c3Mat, [
            'monto' => 200000,
            'fecha_pago' => '2026-09-11',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
        ]);
        $this->crearCobroDirecto($this->docenteA, $tarifaMensual, $this->estudiante3, $this->grupoA2, [
            'numero_cuota' => 1,
            'total_cuotas' => 2,
            'valor_neto' => 150000,
            'pagado' => 0,
            'saldo' => 150000,
            'fecha_vencimiento' => '2026-09-25', // +10 días -> Por vencer (próx. 15 días)
            'estado' => CobroEstudiante::ESTADO_PENDIENTE,
        ]);
        $this->crearCobroDirecto($this->docenteA, $tarifaMensual, $this->estudiante3, $this->grupoA2, [
            'numero_cuota' => 2,
            'total_cuotas' => 2,
            'valor_neto' => 250000,
            'pagado' => 0,
            'saldo' => 250000,
            'fecha_vencimiento' => '2026-08-01', // 45 días mora (30_mas)
            'estado' => CobroEstudiante::ESTADO_EN_MORA,
        ]);

        // Pago y mora de Docente B (no deben contaminar Docente A)
        $cB = $this->crearCobroDirecto($this->docenteB, $tarifaDocenteB, $this->estudianteSoloB, $this->grupoB, [
            'valor_neto' => 999000,
            'pagado' => 999000,
            'saldo' => 0,
            'fecha_vencimiento' => '2026-09-01',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        $this->crearPagoDirecto($this->docenteB, $cB, [
            'monto' => 999000,
            'fecha_pago' => '2026-09-01',
            'metodo_pago' => PagoCobro::METODO_TARJETA,
        ]);

        // Ejecutar análisis del semestre completo 2026-2
        $data = $this->analisisService->cargarAnaliticaDocente($this->docenteA, '2026-2');

        // Totales esperados Docente A:
        // Recaudado = 500k + 100k + 200k = 800.000
        // Meta (valor_neto en 2026-2) = 500k + 300k + 300k + 200k + 150k + 250k = 1.700.000
        // Pagado en cobros = 500k + 100k + 200k = 800.000
        // Por vencer (2026-09-15 a 2026-09-30) = 150.000 (1 cuota)
        // Cartera mora = 300k + 200k + 250k = 750.000 (3 estudiantes en mora, 3 con saldo pendiente)
        $kpis = $data['kpis'];
        $this->assertSame(800000, $kpis['ingresos_recaudados']['total']);
        $this->assertSame(1700000, $kpis['ingresos_recaudados']['meta']);
        $this->assertSame(47.1, $kpis['ingresos_recaudados']['porcentaje_meta']);
        $this->assertSame(3, $kpis['ingresos_recaudados']['pagos_count']);

        $this->assertSame(150000, $kpis['por_vencer']['total']);
        $this->assertSame(1, $kpis['por_vencer']['cuotas_count']);
        $this->assertSame(47.1, $kpis['por_vencer']['porcentaje_pagado']);
        $this->assertSame(8.8, $kpis['por_vencer']['porcentaje_por_vencer']);

        $this->assertSame(750000, $kpis['cartera_mora']['total']);
        $this->assertSame(3, $kpis['cartera_mora']['estudiantes_en_mora_count']);
        $this->assertSame(3, $kpis['cartera_mora']['estudiantes_con_saldo_pendiente_count']);

        // Arqueo ordenado DESC con porcentajes exactos
        $arqueo = $kpis['arqueo_medios'];
        $this->assertCount(3, $arqueo);
        $this->assertSame(PagoCobro::METODO_TRANSFERENCIA, $arqueo[0]['metodo']);
        $this->assertSame(500000, $arqueo[0]['total']);
        $this->assertSame(62.5, $arqueo[0]['porcentaje']);

        $this->assertSame(PagoCobro::METODO_EFECTIVO, $arqueo[1]['metodo']);
        $this->assertSame(200000, $arqueo[1]['total']);
        $this->assertSame(25.0, $arqueo[1]['porcentaje']);

        $this->assertSame(PagoCobro::METODO_NEQUI_DAVIPLATA, $arqueo[2]['metodo']);
        $this->assertSame(100000, $arqueo[2]['total']);
        $this->assertSame(12.5, $arqueo[2]['porcentaje']);

        // Distribución por concepto y por medio
        $porConcepto = collect($data['distribucion']['por_concepto'])->keyBy('tipo');
        $this->assertSame(700000, $porConcepto[TarifaCobro::TIPO_MATRICULA]['total']);
        $this->assertSame(87.5, $porConcepto[TarifaCobro::TIPO_MATRICULA]['porcentaje']);
        $this->assertSame(100000, $porConcepto[TarifaCobro::TIPO_MENSUALIDAD]['total']);
        $this->assertSame(12.5, $porConcepto[TarifaCobro::TIPO_MENSUALIDAD]['porcentaje']);
        $this->assertSame($arqueo, $data['distribucion']['por_medio']);

        // Evolución mensual: 6 meses Jul–Dic
        $this->assertSame('mensual', $data['evolucion']['modo']);
        $this->assertCount(6, $data['evolucion']['items']);
        $this->assertSame(['Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'], array_column($data['evolucion']['items'], 'etiqueta'));
        $evolucionPorClave = collect($data['evolucion']['items'])->keyBy('clave');
        $this->assertSame(100000, $evolucionPorClave['2026-08']['recaudado']);
        $this->assertSame(550000, $evolucionPorClave['2026-08']['proyectado']);
        $this->assertSame(700000, $evolucionPorClave['2026-09']['recaudado']);
        $this->assertSame(1150000, $evolucionPorClave['2026-09']['proyectado']);

        // Grupos ordenados DESC por recaudado (A1: 600k vs A2: 200k; no incluye Grupo B)
        $grupos = $data['grupos'];
        $this->assertCount(2, $grupos);
        $this->assertSame($this->grupoA1->id, $grupos[0]['grupo_id']);
        $this->assertSame(600000, $grupos[0]['recaudado']);
        $this->assertSame(500000, $grupos[0]['cartera']);
        $this->assertSame($this->grupoA2->id, $grupos[1]['grupo_id']);
        $this->assertSame(200000, $grupos[1]['recaudado']);
        $this->assertSame(250000, $grupos[1]['cartera']);

        // Mora antigüedad: buckets 1_15 (10 días), 16_30 (20 días), 30_mas (45 días)
        $conteos = $data['mora_antiguedad']['conteos'];
        $this->assertSame(3, $conteos['todos']);
        $this->assertSame(1, $conteos['rango_1_15']);
        $this->assertSame(1, $conteos['rango_16_30']);
        $this->assertSame(1, $conteos['rango_30_mas']);

        $itemsMora = $data['mora_antiguedad']['items'];
        $this->assertSame([45, 20, 10], array_column($itemsMora, 'dias_mora'));
        $this->assertSame(['30_mas', '16_30', '1_15'], array_column($itemsMora, 'rango'));
    }

    public function test_no_duplica_cobros_entre_contado_base_y_mensualidades_dependientes(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 10, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));

        $tarifaContado = $this->crearTarifaDirecta($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Curso Contado',
            'valor' => 600000,
        ]);

        $tarifaMensualidadDep = $this->crearTarifaDirecta($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Financiada',
            'valor' => 200000,
            'tarifa_origen_id' => $tarifaContado->id,
        ]);

        // Estudiante 1 SIN financiar_a_meses -> solo cuenta Contado (600.000), NO sus 3 cuotas dependientes
        $this->crearCobroDirecto($this->docenteA, $tarifaContado, $this->estudiante1, $this->grupoA1, [
            'valor_neto' => 600000,
            'pagado' => 0,
            'saldo' => 600000,
            'fecha_vencimiento' => '2026-09-20',
            'estado' => CobroEstudiante::ESTADO_PENDIENTE,
        ]);
        foreach (['2026-09-20', '2026-10-20', '2026-11-20'] as $idx => $fecha) {
            $this->crearCobroDirecto($this->docenteA, $tarifaMensualidadDep, $this->estudiante1, $this->grupoA1, [
                'numero_cuota' => $idx + 1,
                'total_cuotas' => 3,
                'valor_neto' => 200000,
                'pagado' => 0,
                'saldo' => 200000,
                'fecha_vencimiento' => $fecha,
                'estado' => CobroEstudiante::ESTADO_PENDIENTE,
            ]);
        }

        $sinFinanciar = $this->analisisService->cargarAnaliticaDocente($this->docenteA, '2026-2');
        $this->assertSame(600000, $sinFinanciar['kpis']['ingresos_recaudados']['meta']);
        $this->assertSame(600000, $sinFinanciar['kpis']['por_vencer']['total']);

        // Activar financiar_a_meses para estudiante1 -> solo cuentan las 3 mensualidades dependientes (600.000), NO el contado
        DB::table('cobros_preferencias_estudiantes')->insert([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante1->id,
            'financiar_a_meses' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Verificar que la meta del semestre sigue siendo 600.000 (no 1.200.000), y por_vencer en 15 días es solo 200.000 (cuota de sep)
        $conFinanciar = $this->analisisService->cargarAnaliticaDocente($this->docenteA, '2026-2');
        $this->assertSame(600000, $conFinanciar['kpis']['ingresos_recaudados']['meta']);
        $this->assertSame(200000, $conFinanciar['kpis']['por_vencer']['total']);
    }

    public function test_drilldown_mensual_a_semanal_y_filtro_por_semana_mantiene_por_vencer_y_mora_mensuales(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));

        $tarifa = $this->crearTarifaDirecta($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Drilldown',
            'valor' => 200000,
        ]);

        // Agosto (mes distinto al actual): pago 400.000 en Sem 2 (2026-08-10) -> debe calcular comparacion_vs_actual_porcentaje
        $cAgo = $this->crearCobroDirecto($this->docenteA, $tarifa, $this->estudiante1, $this->grupoA1, [
            'valor_neto' => 400000,
            'pagado' => 400000,
            'saldo' => 0,
            'fecha_vencimiento' => '2026-08-10',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        $this->crearPagoDirecto($this->docenteA, $cAgo, [
            'monto' => 400000,
            'fecha_pago' => '2026-08-10',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
        ]);

        // Septiembre (mes actual): 30 días -> Sem 1..Sem 5 + Meta Mes
        // Pago Sem 1 (2026-09-03): 150.000 Transferencia
        $cSep1 = $this->crearCobroDirecto($this->docenteA, $tarifa, $this->estudiante1, $this->grupoA1, [
            'numero_cuota' => 2,
            'total_cuotas' => 2,
            'valor_neto' => 150000,
            'pagado' => 150000,
            'saldo' => 0,
            'fecha_vencimiento' => '2026-09-03',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        $this->crearPagoDirecto($this->docenteA, $cSep1, [
            'monto' => 150000,
            'fecha_pago' => '2026-09-03',
            'metodo_pago' => PagoCobro::METODO_TRANSFERENCIA,
        ]);

        // Pago Sem 2 (2026-09-10): 250.000 Efectivo
        $cSep2 = $this->crearCobroDirecto($this->docenteA, $tarifa, $this->estudiante2, $this->grupoA1, [
            'valor_neto' => 250000,
            'pagado' => 250000,
            'saldo' => 0,
            'fecha_vencimiento' => '2026-09-10',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        $this->crearPagoDirecto($this->docenteA, $cSep2, [
            'monto' => 250000,
            'fecha_pago' => '2026-09-10',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
        ]);

        // Cobro en mora en septiembre (2026-09-02): 180.000
        $this->crearCobroDirecto($this->docenteA, $tarifa, $this->estudiante3, $this->grupoA2, [
            'valor_neto' => 180000,
            'pagado' => 0,
            'saldo' => 180000,
            'fecha_vencimiento' => '2026-09-02',
            'estado' => CobroEstudiante::ESTADO_EN_MORA,
        ]);

        // Cobro por vencer en septiembre (2026-09-28): 220.000
        $this->crearCobroDirecto($this->docenteA, $tarifa, $this->estudiante3, $this->grupoA2, [
            'numero_cuota' => 2,
            'total_cuotas' => 2,
            'valor_neto' => 220000,
            'pagado' => 0,
            'saldo' => 220000,
            'fecha_vencimiento' => '2026-09-28',
            'estado' => CobroEstudiante::ESTADO_PENDIENTE,
        ]);

        // 1. Mes distinto al actual (Agosto 2026: 31 días -> Sem 1..Sem 5 + Meta Mes)
        $agoData = $this->analisisService->cargarAnaliticaDocente($this->docenteA, '2026-2', '2026-08');
        $this->assertSame('semanal', $agoData['evolucion']['modo']);
        $itemsAgo = $agoData['evolucion']['items'];
        $this->assertCount(6, $itemsAgo); // Sem 1..5 + Meta Mes
        $this->assertSame(['Sem 1', 'Sem 2', 'Sem 3', 'Sem 4', 'Sem 5', 'Meta Mes'], array_column($itemsAgo, 'etiqueta'));
        $this->assertTrue($itemsAgo[5]['es_meta_final']);
        $this->assertSame(400000, $itemsAgo[5]['proyectado']);
        $this->assertSame(0.0, $agoData['kpis']['ingresos_recaudados']['comparacion_vs_actual_porcentaje']);
        $this->assertNotNull($agoData['kpis']['ingresos_recaudados']['comparacion_vs_actual_label']);

        // 2. Mes actual (Septiembre 2026) sin semana
        $sepData = $this->analisisService->cargarAnaliticaDocente($this->docenteA, '2026-2', '2026-09');
        $this->assertSame('semanal', $sepData['evolucion']['modo']);
        $this->assertNull($sepData['kpis']['ingresos_recaudados']['comparacion_vs_actual_porcentaje']);
        $this->assertSame(400000, $sepData['kpis']['ingresos_recaudados']['total']);
        $this->assertSame(220000, $sepData['kpis']['por_vencer']['total']);
        $this->assertSame(180000, $sepData['kpis']['cartera_mora']['total']);
        $this->assertCount(2, $sepData['kpis']['arqueo_medios']);

        // 3. Seleccionar Semana 2 de Septiembre:
        //    - Ingresos recaudados = 250.000 (solo Sem 2)
        //    - Arqueo = solo Efectivo 250.000 (100%)
        //    - Por Vencer = 220.000 (ESTRICTO DEL MES)
        //    - Cartera y Mora = 180.000 (ESTRICTO DEL MES)
        $sem2Data = $this->analisisService->cargarAnaliticaDocente($this->docenteA, '2026-2', '2026-09', 2);
        $this->assertSame(250000, $sem2Data['kpis']['ingresos_recaudados']['total']);
        $this->assertCount(1, $sem2Data['kpis']['arqueo_medios']);
        $this->assertSame(PagoCobro::METODO_EFECTIVO, $sem2Data['kpis']['arqueo_medios'][0]['metodo']);
        $this->assertSame(100.0, $sem2Data['kpis']['arqueo_medios'][0]['porcentaje']);

        $this->assertSame(220000, $sem2Data['kpis']['por_vencer']['total']);
        $this->assertSame(180000, $sem2Data['kpis']['cartera_mora']['total']);
        $this->assertSame(1, $sem2Data['kpis']['cartera_mora']['estudiantes_en_mora_count']);
        $this->assertTrue($sem2Data['evolucion']['items'][1]['activo']);
        $this->assertFalse($sem2Data['evolucion']['items'][0]['activo']);
    }

    public function test_comparar_semestres_completo_por_mes_y_rango_personalizado(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));

        $tarifaMat = $this->crearTarifaDirecta($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula',
            'valor' => 400000,
        ]);
        $tarifaDip = $this->crearTarifaDirecta($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_DIPLOMADO,
            'nombre' => 'Diplomado IA',
            'valor' => 300000,
        ]);

        // Semestre base 2026-2: Sep = 400k (Matrícula) + Ago = 300k (Diplomado) = 700k; Mora = 100k
        $c26Sep = $this->crearCobroDirecto($this->docenteA, $tarifaMat, $this->estudiante1, $this->grupoA1, [
            'valor_neto' => 400000,
            'pagado' => 400000,
            'saldo' => 0,
            'fecha_vencimiento' => '2026-09-10',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        $this->crearPagoDirecto($this->docenteA, $c26Sep, ['monto' => 400000, 'fecha_pago' => '2026-09-10']);

        $c26Ago = $this->crearCobroDirecto($this->docenteA, $tarifaDip, $this->estudiante2, $this->grupoA1, [
            'valor_neto' => 300000,
            'pagado' => 300000,
            'saldo' => 0,
            'fecha_vencimiento' => '2026-08-15',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        $this->crearPagoDirecto($this->docenteA, $c26Ago, ['monto' => 300000, 'fecha_pago' => '2026-08-15']);

        $this->crearCobroDirecto($this->docenteA, $tarifaMat, $this->estudiante3, $this->grupoA2, [
            'valor_neto' => 100000,
            'pagado' => 0,
            'saldo' => 100000,
            'fecha_vencimiento' => '2026-09-01',
            'estado' => CobroEstudiante::ESTADO_EN_MORA,
        ]);

        // Semestre comparativo 2025-2: Sep = 200k (Matrícula) + Jul = 300k (Diplomado) = 500k; Mora = 200k (2 estudiantes)
        $c25Sep = $this->crearCobroDirecto($this->docenteA, $tarifaMat, $this->estudiante1, $this->grupoA1, [
            'numero_cuota' => 2,
            'total_cuotas' => 2,
            'valor_neto' => 200000,
            'pagado' => 200000,
            'saldo' => 0,
            'fecha_vencimiento' => '2025-09-10',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        $this->crearPagoDirecto($this->docenteA, $c25Sep, ['monto' => 200000, 'fecha_pago' => '2025-09-10']);

        $c25Jul = $this->crearCobroDirecto($this->docenteA, $tarifaDip, $this->estudiante2, $this->grupoA1, [
            'numero_cuota' => 2,
            'total_cuotas' => 2,
            'valor_neto' => 300000,
            'pagado' => 300000,
            'saldo' => 0,
            'fecha_vencimiento' => '2025-07-20',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        $this->crearPagoDirecto($this->docenteA, $c25Jul, ['monto' => 300000, 'fecha_pago' => '2025-07-20']);

        $this->crearCobroDirecto($this->docenteA, $tarifaMat, $this->estudiante2, $this->grupoA1, [
            'numero_cuota' => 1,
            'total_cuotas' => 1,
            'valor_neto' => 120000,
            'pagado' => 0,
            'saldo' => 120000,
            'fecha_vencimiento' => '2025-09-05',
            'estado' => CobroEstudiante::ESTADO_EN_MORA,
        ]);
        $this->crearCobroDirecto($this->docenteA, $tarifaMat, $this->estudiante3, $this->grupoA2, [
            'numero_cuota' => 2,
            'total_cuotas' => 2,
            'valor_neto' => 80000,
            'pagado' => 0,
            'saldo' => 80000,
            'fecha_vencimiento' => '2025-10-05',
            'estado' => CobroEstudiante::ESTADO_EN_MORA,
        ]);

        // 1. Semestre completo
        $compCompleto = $this->analisisService->compararSemestres($this->docenteA, '2026-2', '2025-2');
        $this->assertSame(700000, $compCompleto['kpis']['recaudado']['base']);
        $this->assertSame(500000, $compCompleto['kpis']['recaudado']['comparativo']);
        $this->assertSame(200000, $compCompleto['kpis']['recaudado']['delta']);
        $this->assertSame(40.0, $compCompleto['kpis']['recaudado']['variacion_pct']);

        $this->assertSame(100000, $compCompleto['kpis']['cartera']['base']);
        $this->assertSame(200000, $compCompleto['kpis']['cartera']['comparativo']);
        $this->assertSame(-100000, $compCompleto['kpis']['cartera']['delta']);
        $this->assertSame(-50.0, $compCompleto['kpis']['cartera']['variacion_pct']);

        $this->assertSame(1, $compCompleto['kpis']['en_mora']['base']);
        $this->assertSame(2, $compCompleto['kpis']['en_mora']['comparativo']);

        // 6 meses alineados
        $this->assertCount(6, $compCompleto['evolucion_mensual']);
        $this->assertSame(300000, $compCompleto['evolucion_mensual'][0]['comp_recaudado']); // Jul 2025
        $this->assertSame(300000, $compCompleto['evolucion_mensual'][1]['base_recaudado']); // Ago 2026
        $this->assertSame(400000, $compCompleto['evolucion_mensual'][2]['base_recaudado']); // Sep 2026
        $this->assertSame(200000, $compCompleto['evolucion_mensual'][2]['comp_recaudado']); // Sep 2025

        // Filas por concepto + Total General
        $porConcepto = collect($compCompleto['por_concepto'])->keyBy('tipo');
        $this->assertSame(400000, $porConcepto[TarifaCobro::TIPO_MATRICULA]['base']);
        $this->assertSame(200000, $porConcepto[TarifaCobro::TIPO_MATRICULA]['comparativo']);
        $this->assertSame(100.0, $porConcepto[TarifaCobro::TIPO_MATRICULA]['variacion_pct']);
        $this->assertSame('Total General', $porConcepto['total']['etiqueta']);
        $this->assertTrue($porConcepto['total']['es_total']);
        $this->assertSame(700000, $porConcepto['total']['base']);
        $this->assertSame(500000, $porConcepto['total']['comparativo']);

        // 2. Mes específico (solo septiembre)
        $compMes = $this->analisisService->compararSemestres(
            $this->docenteA,
            '2026-2',
            '2025-2',
            null,
            '2026-09-01',
            '2026-09-30',
            '2025-09-01',
            '2025-09-30',
        );
        $this->assertSame(400000, $compMes['kpis']['recaudado']['base']);
        $this->assertSame(200000, $compMes['kpis']['recaudado']['comparativo']);
        $this->assertSame('Septiembre 2026', $compMes['base']['etiqueta_rango']);

        // 3. Rango personalizado y filtro por grupo A1
        $compCustom = $this->analisisService->compararSemestres(
            $this->docenteA,
            '2026-2',
            '2025-2',
            $this->grupoA1->id,
            '2026-08-01',
            '2026-09-12',
            '2025-07-01',
            '2025-09-15',
        );
        $this->assertSame(700000, $compCustom['kpis']['recaudado']['base']);
        $this->assertSame(500000, $compCustom['kpis']['recaudado']['comparativo']);
        $this->assertSame(0, $compCustom['kpis']['cartera']['base']); // mora 2026 está en grupoA2
        $this->assertSame(120000, $compCustom['kpis']['cartera']['comparativo']); // solo grupoA1 en 2025
    }

    public function test_resumen_ejecutivo_ia_usa_fallback_sin_proveedor_y_no_filtra_pii_al_mock(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));

        $tarifa = $this->crearTarifaDirecta($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Privacidad',
            'valor' => 500000,
        ]);
        $c1 = $this->crearCobroDirecto($this->docenteA, $tarifa, $this->estudiante1, $this->grupoA1, [
            'valor_neto' => 500000,
            'pagado' => 500000,
            'saldo' => 0,
            'fecha_vencimiento' => '2026-09-10',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        $this->crearPagoDirecto($this->docenteA, $c1, [
            'monto' => 500000,
            'fecha_pago' => '2026-09-08',
            'metodo_pago' => PagoCobro::METODO_TRANSFERENCIA,
        ]);
        $this->crearCobroDirecto($this->docenteA, $tarifa, $this->estudiante2, $this->grupoA1, [
            'valor_neto' => 500000,
            'pagado' => 0,
            'saldo' => 500000,
            'fecha_vencimiento' => '2026-08-01',
            'estado' => CobroEstudiante::ESTADO_EN_MORA,
        ]);

        $analitica = $this->analisisService->cargarAnaliticaDocente($this->docenteA, '2026-2');

        // 1. Sin proveedor / fallback determinístico
        $fallback = $this->analisisService->generarResumenEjecutivoIa($this->docenteA, $analitica);
        $this->assertFalse($fallback['usando_ia']);
        $this->assertNull($fallback['modelo']);
        $this->assertStringContainsString('Resumen ejecutivo', $fallback['texto']);
        $this->assertStringContainsString('Recaudo y cumplimiento', $fallback['texto']);
        $this->assertStringContainsString('Cartera y mora', $fallback['texto']);
        $this->assertStringContainsString('Recomendaciones accionables', $fallback['texto']);
        $this->assertStringNotContainsString('Sofía Díaz', $fallback['texto']);
        $this->assertStringNotContainsString('Mateo López', $fallback['texto']);

        // 2. Mock de EnrutadorProveedorIaService: verificar que NO se envía ningún nombre ni correo de estudiantes
        $promptCapturado = '';
        $mockEnrutador = Mockery::mock(EnrutadorProveedorIaService::class);
        $mockEnrutador->shouldReceive('enviar')
            ->once()
            ->with(Mockery::on(function (SolicitudIa $solicitud) use (&$promptCapturado): bool {
                $promptCapturado = implode("\n", array_map(
                    static fn ($m): string => (string) $m->contenido,
                    $solicitud->mensajes
                ));

                return true;
            }))
            ->andReturn(new RespuestaIa(
                contenido: 'Análisis generado con IA sobre métricas agregadas.',
                proveedor: 'openai',
                modelo: 'gpt-test',
                uso: new UsoIa(tokensEntrada: 100, tokensSalida: 50, tokensTotal: 150),
            ));

        $this->app->instance(EnrutadorProveedorIaService::class, $mockEnrutador);

        $resultadoIa = $this->analisisService->generarResumenEjecutivoIa($this->docenteA, $analitica);
        $this->assertTrue($resultadoIa['usando_ia']);
        $this->assertSame('gpt-test', $resultadoIa['modelo']);
        $this->assertSame('Análisis generado con IA sobre métricas agregadas.', $resultadoIa['texto']);

        $this->assertNotSame('', $promptCapturado);
        $this->assertStringNotContainsString('Sofía Díaz', $promptCapturado);
        $this->assertStringNotContainsString('Mateo López', $promptCapturado);
        $this->assertStringNotContainsString('Valentina Torres', $promptCapturado);
        $this->assertStringNotContainsString('sofia.diaz@privado.test', $promptCapturado);
        $this->assertStringNotContainsString('mateo.lopez@privado.test', $promptCapturado);
        $this->assertStringNotContainsString('valentina.torres@privado.test', $promptCapturado);
        $this->assertStringContainsString('500000', $promptCapturado);
    }

    public function test_export_service_genera_pdf_xlsx_csv_guarda_y_elimina_y_exporta_comparativa(): void
    {
        $datosInforme = [
            'titulo' => 'Informe Semestral 2026-2',
            'docente_nombre' => 'Prof. Laura Gómez',
            'semestre_clave' => '2026-2',
            'semestre_etiqueta' => 'Semestre 2 - 2026',
            'fecha_inicio' => '2026-07-01',
            'fecha_fin' => '2026-12-31',
            'grupo_etiqueta' => 'Todos los grupos',
            'concepto_filtro' => 'todos',
            'concepto_etiqueta' => 'Todos los conceptos',
            'opciones' => [
                'incluir_resumen' => true,
                'incluir_recaudos' => true,
                'incluir_cartera' => true,
                'incluir_arqueo' => true,
                'incluir_auditoria' => true,
                'incluir_resumen_ia' => true,
            ],
            'kpis' => [
                'ingresos_recaudados' => 800000,
                'meta' => 1000000,
                'porcentaje_meta' => 80.0,
                'pagos_count' => 2,
                'por_vencer' => 100000,
                'cuotas_por_vencer' => 1,
                'cartera_mora' => 100000,
                'estudiantes_en_mora' => 1,
                'estudiantes_saldo_pendiente' => 2,
            ],
            'arqueo_medios' => [
                ['etiqueta' => 'Transferencia', 'cantidad' => 2, 'total' => 800000, 'porcentaje' => 100.0],
            ],
            'auditoria' => [
                'descuentos_count' => 1,
                'descuentos_total' => 50000,
                'becas_count' => 0,
                'becas_total' => 0,
                'abonos_count' => 1,
            ],
            'recaudos' => [
                [
                    'fecha' => '2026-09-10',
                    'numero_recibo' => 'REC-0001',
                    'estudiante' => 'Sofía Díaz',
                    'concepto' => 'Matrícula',
                    'metodo' => 'Transferencia',
                    'monto' => 500000,
                    'descuento' => 50000,
                ],
            ],
            'cartera' => [
                [
                    'estudiante' => 'Mateo López',
                    'grupo' => 'Algoritmos',
                    'concepto' => 'Mensualidad',
                    'fecha_vencimiento' => '2026-08-20',
                    'dias_mora' => 26,
                    'rango_etiqueta' => '16–30 días',
                    'saldo' => 100000,
                ],
            ],
            'resumen_ia_texto' => 'Resumen ejecutivo de prueba.',
        ];

        // 1. PDF válido (%PDF-)
        $pdfInforme = $this->exportService->generarYGuardar(
            $this->docenteA,
            $datosInforme,
            InformeFinanciero::FORMATO_PDF,
            InformeFinanciero::ORIGEN_MANUAL,
        );
        $this->assertStringStartsWith(InformeFinancieroExportService::PREFIJO_INFORMES, $pdfInforme->archivo_ruta);
        Storage::disk('local')->assertExists($pdfInforme->archivo_ruta);
        $pdfBytes = Storage::disk('local')->get($pdfInforme->archivo_ruta);
        $this->assertStringStartsWith('%PDF-', $pdfBytes);

        // 2. XLSX válido (ZipArchive con hojas XML bien formadas)
        $xlsxInforme = $this->exportService->generarYGuardar(
            $this->docenteA,
            $datosInforme,
            InformeFinanciero::FORMATO_XLSX,
            InformeFinanciero::ORIGEN_MANUAL,
        );
        Storage::disk('local')->assertExists($xlsxInforme->archivo_ruta);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path($xlsxInforme->archivo_ruta)) === true);
        $this->assertNotFalse($zip->getFromName('[Content_Types].xml'));
        $this->assertNotFalse($zip->getFromName('xl/workbook.xml'));
        foreach (['xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml', 'xl/worksheets/sheet3.xml'] as $hoja) {
            $xml = $zip->getFromName($hoja);
            $this->assertNotFalse($xml);
            $dom = new \DOMDocument;
            $this->assertTrue($dom->loadXML((string) $xml), "XML inválido en {$hoja}");
        }
        $zip->close();

        // 3. CSV con BOM UTF-8
        $csvInforme = $this->exportService->generarYGuardar(
            $this->docenteA,
            $datosInforme,
            InformeFinanciero::FORMATO_CSV,
            InformeFinanciero::ORIGEN_MANUAL,
        );
        Storage::disk('local')->assertExists($csvInforme->archivo_ruta);
        $csvBytes = Storage::disk('local')->get($csvInforme->archivo_ruta);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvBytes);
        $this->assertStringContainsString('RESUMEN EJECUTIVO Y KPIs', $csvBytes);
        $this->assertStringContainsString('REC-0001', $csvBytes);

        // 4. Otro docente NO puede eliminar informe de Docente A
        try {
            $this->exportService->eliminarInforme($this->docenteB, $pdfInforme->id);
            $this->fail('Se esperaba 403 al intentar eliminar un informe ajeno.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertDatabaseHas('informes_financieros', ['id' => $pdfInforme->id]);
        Storage::disk('local')->assertExists($pdfInforme->archivo_ruta);

        // 5. Docente propietario elimina archivo privado y registro BD
        $rutaEliminada = $pdfInforme->archivo_ruta;
        $this->exportService->eliminarInforme($this->docenteA, $pdfInforme->id);
        $this->assertDatabaseMissing('informes_financieros', ['id' => $pdfInforme->id]);
        Storage::disk('local')->assertMissing($rutaEliminada);

        // 6. Exportación CSV comparativa
        $comparativa = $this->analisisService->compararSemestres($this->docenteA, '2026-2', '2025-2');
        $comparativaCsv = $this->exportService->renderizarComparativaCsvBytes($comparativa);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $comparativaCsv);
        $this->assertStringContainsString('RESUMEN DE KPIs', $comparativaCsv);
        $this->assertStringContainsString('EVOLUCIÓN MENSUAL', $comparativaCsv);
        $this->assertStringContainsString('COMPARATIVA POR CONCEPTO', $comparativaCsv);
        $this->assertStringContainsString('Total General', $comparativaCsv);
    }
}
