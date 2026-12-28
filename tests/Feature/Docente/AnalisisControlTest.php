<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\AnalisisControl;
use App\Mail\InformeFinancieroMail;
use App\Models\CobroEstudiante;
use App\Models\CobroNotificacion;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\InformeFinanciero;
use App\Models\Materia;
use App\Models\PagoCobro;
use App\Models\Periodo;
use App\Models\Role;
use App\Models\TarifaCobro;
use App\Models\User;
use App\Services\AnalisisCobrosService;
use App\Services\CobrosService;
use App\Services\ContextoPeriodoDocenteService;
use App\Services\InformeFinancieroExportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AnalisisControlTest extends TestCase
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

    private Estudiante $estudiante3;

    private Estudiante $estudianteExterno;

    private Grupo $grupoA1;

    private Grupo $grupoA2;

    private Grupo $grupoB;

    private CobrosService $cobrosService;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        CobrosService::resetCacheTablas();
        AnalisisCobrosService::resetCacheTablas();

        $this->cobrosService = app(CobrosService::class);

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->userDocenteA = User::factory()->create([
            'name' => 'Prof. Laura Gómez',
            'email' => 'laura.docente@example.com',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->userDocenteA->id]);

        $this->userDocenteB = User::factory()->create([
            'name' => 'Prof. Carlos Ruiz',
            'email' => 'carlos.docente@example.com',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->userDocenteB->id]);

        $this->userEstudiante1 = User::factory()->create([
            'name' => 'Sofía Díaz',
            'email' => 'sofia.diaz@example.com',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante1 = Estudiante::create(['user_id' => $this->userEstudiante1->id]);

        $this->estudiante2 = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Mateo López',
                'email' => 'mateo.lopez@example.com',
                'role_id' => $this->rolEstudiante->id,
            ])->id,
        ]);

        $this->estudiante3 = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Valentina Torres',
                'email' => 'valentina.torres@example.com',
                'role_id' => $this->rolEstudiante->id,
            ])->id,
        ]);

        $this->estudianteExterno = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Andrés Mejía',
                'email' => 'andres.mejia@example.com',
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
        $this->grupoB->estudiantes()->attach([$this->estudianteExterno->id]);

        $this->cobrosService->alternarModuloActivo($this->docenteA, true);
        $this->cobrosService->alternarModuloActivo($this->docenteB, true);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Crea datos realistas de prueba en 2026-2 (sep) y 2025-2.
     *
     * @return array{mora_10: CobroEstudiante, mora_20: CobroEstudiante, mora_45: CobroEstudiante, cobro_b: CobroEstudiante}
     */
    private function sembrarEscenarioFinanciero(): array
    {
        $tarifaMat = TarifaCobro::create([
            'docente_id' => $this->docenteA->id,
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula 2026-2',
            'valor' => 400000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => true,
        ]);

        $tarifaMen = TarifaCobro::create([
            'docente_id' => $this->docenteA->id,
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad',
            'valor' => 200000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => true,
        ]);

        // Pago Sem 1 Sep (2026-09-03): 400k Transferencia
        $c1 = CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaMat->id,
            'estudiante_id' => $this->estudiante1->id,
            'grupo_id' => $this->grupoA1->id,
            'numero_cuota' => 1,
            'total_cuotas' => 1,
            'etiqueta_concepto' => 'Matrícula 2026-2',
            'valor_original' => 400000,
            'descuento_aplicado' => 0,
            'valor_neto' => 400000,
            'pagado' => 400000,
            'saldo' => 0,
            'fecha_vencimiento' => '2026-09-03',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        PagoCobro::create([
            'numero_recibo' => 'REC-UI-0001',
            'docente_id' => $this->docenteA->id,
            'cobro_estudiante_id' => $c1->id,
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $tarifaMat->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 400000,
            'fecha_pago' => '2026-09-03',
            'metodo_pago' => PagoCobro::METODO_TRANSFERENCIA,
            'estado' => PagoCobro::ESTADO_APROBADO,
        ]);

        // Pago Sem 2 Sep (2026-09-10): 200k Efectivo
        $c2 = CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaMen->id,
            'estudiante_id' => $this->estudiante2->id,
            'grupo_id' => $this->grupoA1->id,
            'numero_cuota' => 1,
            'total_cuotas' => 1,
            'etiqueta_concepto' => 'Mensualidad Sep',
            'valor_original' => 200000,
            'descuento_aplicado' => 0,
            'valor_neto' => 200000,
            'pagado' => 200000,
            'saldo' => 0,
            'fecha_vencimiento' => '2026-09-10',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        PagoCobro::create([
            'numero_recibo' => 'REC-UI-0002',
            'docente_id' => $this->docenteA->id,
            'cobro_estudiante_id' => $c2->id,
            'estudiante_id' => $this->estudiante2->id,
            'tarifa_cobro_id' => $tarifaMen->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 200000,
            'fecha_pago' => '2026-09-10',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'estado' => PagoCobro::ESTADO_APROBADO,
        ]);

        // Por vencer en Sep (2026-09-25): 250k
        CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaMen->id,
            'estudiante_id' => $this->estudiante3->id,
            'grupo_id' => $this->grupoA2->id,
            'numero_cuota' => 1,
            'total_cuotas' => 1,
            'etiqueta_concepto' => 'Mensualidad Próxima',
            'valor_original' => 250000,
            'descuento_aplicado' => 0,
            'valor_neto' => 250000,
            'pagado' => 0,
            'saldo' => 250000,
            'fecha_vencimiento' => '2026-09-25',
            'estado' => CobroEstudiante::ESTADO_PENDIENTE,
        ]);

        // Mora 10 días (1_15) en Sep: Sofía
        $mora10 = CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaMen->id,
            'estudiante_id' => $this->estudiante1->id,
            'grupo_id' => $this->grupoA1->id,
            'numero_cuota' => 2,
            'total_cuotas' => 2,
            'etiqueta_concepto' => 'Cuota 10 días',
            'valor_original' => 150000,
            'descuento_aplicado' => 0,
            'valor_neto' => 150000,
            'pagado' => 0,
            'saldo' => 150000,
            'fecha_vencimiento' => '2026-09-05',
            'estado' => CobroEstudiante::ESTADO_EN_MORA,
        ]);

        // Mora 20 días (16_30) en Ago: Mateo
        $mora20 = CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaMen->id,
            'estudiante_id' => $this->estudiante2->id,
            'grupo_id' => $this->grupoA1->id,
            'numero_cuota' => 2,
            'total_cuotas' => 2,
            'etiqueta_concepto' => 'Cuota 20 días',
            'valor_original' => 180000,
            'descuento_aplicado' => 0,
            'valor_neto' => 180000,
            'pagado' => 0,
            'saldo' => 180000,
            'fecha_vencimiento' => '2026-08-26',
            'estado' => CobroEstudiante::ESTADO_EN_MORA,
        ]);

        // Mora 45 días (30_mas) en Ago: Valentina
        $mora45 = CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaMen->id,
            'estudiante_id' => $this->estudiante3->id,
            'grupo_id' => $this->grupoA2->id,
            'numero_cuota' => 2,
            'total_cuotas' => 2,
            'etiqueta_concepto' => 'Cuota 45 días',
            'valor_original' => 220000,
            'descuento_aplicado' => 0,
            'valor_neto' => 220000,
            'pagado' => 0,
            'saldo' => 220000,
            'fecha_vencimiento' => '2026-08-01',
            'estado' => CobroEstudiante::ESTADO_EN_MORA,
        ]);

        // Datos del año anterior (2025-2) para comparativa
        $c25 = CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaMat->id,
            'estudiante_id' => $this->estudiante1->id,
            'grupo_id' => $this->grupoA1->id,
            'numero_cuota' => 2,
            'total_cuotas' => 2,
            'etiqueta_concepto' => 'Matrícula 2025-2',
            'valor_original' => 300000,
            'descuento_aplicado' => 0,
            'valor_neto' => 300000,
            'pagado' => 300000,
            'saldo' => 0,
            'fecha_vencimiento' => '2025-09-10',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        PagoCobro::create([
            'numero_recibo' => 'REC-UI-2025',
            'docente_id' => $this->docenteA->id,
            'cobro_estudiante_id' => $c25->id,
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $tarifaMat->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 300000,
            'fecha_pago' => '2025-09-10',
            'metodo_pago' => PagoCobro::METODO_TRANSFERENCIA,
            'estado' => PagoCobro::ESTADO_APROBADO,
        ]);

        // Datos aislados del Docente B
        $tarifaB = TarifaCobro::create([
            'docente_id' => $this->docenteB->id,
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Externa B',
            'valor' => 950000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => true,
        ]);
        $cobroB = CobroEstudiante::create([
            'docente_id' => $this->docenteB->id,
            'tarifa_cobro_id' => $tarifaB->id,
            'estudiante_id' => $this->estudianteExterno->id,
            'grupo_id' => $this->grupoB->id,
            'numero_cuota' => 1,
            'total_cuotas' => 1,
            'etiqueta_concepto' => 'Cobro Exclusivo Docente B',
            'valor_original' => 950000,
            'descuento_aplicado' => 0,
            'valor_neto' => 950000,
            'pagado' => 0,
            'saldo' => 950000,
            'fecha_vencimiento' => '2026-08-10',
            'estado' => CobroEstudiante::ESTADO_EN_MORA,
        ]);

        return [
            'mora_10' => $mora10,
            'mora_20' => $mora20,
            'mora_45' => $mora45,
            'cobro_b' => $cobroB,
        ];
    }

    public function test_autorizacion_de_ruta_sidebar_encabezado_botones_icono_robot_y_kpis(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));
        $this->sembrarEscenarioFinanciero();

        // Invitado redirige a login
        $this->get('/docente/cobros-pagos/analisis')
            ->assertRedirect(route('login'));

        // Estudiante recibe 403
        $this->actingAs($this->userEstudiante1)
            ->get('/docente/cobros-pagos/analisis')
            ->assertForbidden();

        // Docente recibe 200, ve el sub-enlace en el sidebar, encabezado, 4 botones y 4 KPI cards
        $response = $this->actingAs($this->userDocenteA)
            ->get('/docente/cobros-pagos/analisis')
            ->assertOk()
            ->assertSeeLivewire(AnalisisControl::class)
            ->assertSee('Cobros y Pagos')
            ->assertSee('Análisis y Control')
            ->assertSee('Control Financiero y Analítica')
            ->assertSee('Semestre 2 - 2026')
            ->assertSee('Resumir con IA')
            ->assertSee('Generar Informe')
            ->assertSee('Comparar Semestres')
            ->assertSee('Ingresos Recaudados')
            ->assertSee('Por Vencer')
            ->assertSee('Cartera y Mora')
            ->assertSee('Arqueo por Medio de Pago');

        $html = $response->getContent();

        // Verificar que el sub-enlace aparece después de Cobros y Pagos en el sidebar
        $posCobros = strpos($html, route('docente.cobros-pagos'));
        $posAnalisis = strpos($html, route('docente.cobros.analisis'));
        $this->assertNotFalse($posCobros);
        $this->assertNotFalse($posAnalisis);
        $this->assertGreaterThan($posCobros, $posAnalisis);

        // Verificar SVG cara de robot del botón Resumir con IA y ausencia de ícono sparkle Gemini
        $this->assertStringContainsString('M12 3v2m-4 4h8a4 4 0 014 4v3a4 4 0 01-4 4H8a4 4 0 01-4-4v-3a4 4 0 014-4z', $html);
        $this->assertStringContainsString('<circle cx="9.5" cy="13.5" r="1"', $html);
        $this->assertStringContainsString('<circle cx="14.5" cy="13.5" r="1"', $html);
        $this->assertStringNotContainsString('M9.813 15.904', $html);
        $this->assertStringNotContainsString('sparkle', strtolower($html));
    }

    public function test_drilldown_interactivo_mensual_semanal_distribucion_y_filtros_mora(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));
        $this->sembrarEscenarioFinanciero();

        $this->actingAs($this->userDocenteA);

        $componente = Livewire::test(AnalisisControl::class)
            ->assertSet('mesSeleccionado', null)
            ->assertSee('Evolución Mensual (Recaudado vs. Proyectado)')
            ->assertSee('1–15 días (1)')
            ->assertSee('16–30 días (1)')
            ->assertSee('+30 días (1)')
            // 1. Click en mes septiembre -> Evolución por Semana con Meta Mes y botón volver
            ->call('seleccionarMes', '2026-09')
            ->assertSet('mesSeleccionado', '2026-09')
            ->assertSee('Evolución por Semana')
            ->assertSee('Meta Mes')
            ->assertSee('←')
            ->assertSee('Volver a vista mensual');

        $kpisMes = $componente->get('analitica')['kpis'];
        $this->assertSame(600000, $kpisMes['ingresos_recaudados']['total']);
        $this->assertSame(250000, $kpisMes['por_vencer']['total']);
        $this->assertSame(150000, $kpisMes['cartera_mora']['total']);

        // 2. Seleccionar semana 2 -> ingresos cambian a 200k (solo Efectivo), Por Vencer y Cartera se mantienen mensuales
        $componente->call('seleccionarSemana', 2)
            ->assertSet('semanaSeleccionada', 2)
            ->assertSee('Semana 2 seleccionada');

        $kpisSem2 = $componente->get('analitica')['kpis'];
        $this->assertSame(200000, $kpisSem2['ingresos_recaudados']['total']);
        $this->assertSame(PagoCobro::METODO_EFECTIVO, $kpisSem2['arqueo_medios'][0]['metodo']);
        $this->assertSame(250000, $kpisSem2['por_vencer']['total']);
        $this->assertSame(150000, $kpisSem2['cartera_mora']['total']);

        // 3. Volver a vista mensual y alternar Distribución Por Concepto / Por Medio
        $componente->call('volverAVistaMensual')
            ->assertSet('mesSeleccionado', null)
            ->assertSet('semanaSeleccionada', null)
            ->assertSee('Evolución Mensual (Recaudado vs. Proyectado)')
            ->call('cambiarDistribucionModo', 'medio')
            ->assertSet('distribucionModo', 'medio')
            ->assertSee('Transferencia')
            ->call('cambiarDistribucionModo', 'concepto')
            ->assertSet('distribucionModo', 'concepto')
            ->assertSee('Matrículas');

        // 4. Filtrar pills de mora por antigüedad
        $componente->call('cambiarFiltroMoraRango', '1_15')
            ->assertViewHas('moraItemsFiltrados', fn (array $items): bool => count($items) === 1 && $items[0]['concepto'] === 'Cuota 10 días')
            ->call('cambiarFiltroMoraRango', '16_30')
            ->assertViewHas('moraItemsFiltrados', fn (array $items): bool => count($items) === 1 && $items[0]['concepto'] === 'Cuota 20 días')
            ->call('cambiarFiltroMoraRango', '30_mas')
            ->assertViewHas('moraItemsFiltrados', fn (array $items): bool => count($items) === 1 && $items[0]['concepto'] === 'Cuota 45 días');
    }

    public function test_abrir_resumen_ia_guarda_pdf_en_historial_y_lo_muestra_en_generar_informe(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));
        $this->sembrarEscenarioFinanciero();

        $this->actingAs($this->userDocenteA);

        $componente = Livewire::test(AnalisisControl::class)
            ->call('abrirResumenIa')
            ->assertSet('modalIaAbierto', true)
            ->assertSee('Resumen Ejecutivo')
            ->assertSee('Este informe PDF se guardó automáticamente en');

        $informe = InformeFinanciero::query()
            ->where('docente_id', $this->docenteA->id)
            ->where('origen', InformeFinanciero::ORIGEN_IA)
            ->firstOrFail();

        $this->assertSame(InformeFinanciero::FORMATO_PDF, $informe->formato);
        $this->assertTrue($informe->incluir_resumen_ia);
        Storage::disk('local')->assertExists($informe->archivo_ruta);

        // Verificar que aparece en «Generar Informe → Informes generados»
        $componente->call('verEnGenerarInforme')
            ->assertSet('modalIaAbierto', false)
            ->assertSet('modalInformeAbierto', true)
            ->assertSee('Informes generados')
            ->assertSee($informe->titulo)
            ->assertSee('IA');
    }

    public function test_generar_informe_pdf_xlsx_csv_con_correo_y_eliminar_informe(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));
        Mail::fake();
        $this->sembrarEscenarioFinanciero();

        $this->actingAs($this->userDocenteA);

        $componente = Livewire::test(AnalisisControl::class)
            ->call('abrirModalInforme')
            ->assertSet('modalInformeAbierto', true);

        // 1. Generar PDF con copia por correo
        $componente
            ->set('infFormato', InformeFinanciero::FORMATO_PDF)
            ->set('infEnviarCorreo', true)
            ->call('generarInforme')
            ->assertHasNoErrors();

        $infPdf = InformeFinanciero::query()->where('formato', InformeFinanciero::FORMATO_PDF)->firstOrFail();
        $this->assertTrue($infPdf->enviado_correo);
        Storage::disk('local')->assertExists($infPdf->archivo_ruta);
        Mail::assertSent(InformeFinancieroMail::class, fn (InformeFinancieroMail $mail): bool => $mail->hasTo($this->userDocenteA->email));

        // 2. Generar XLSX sin correo
        $componente
            ->set('infFormato', InformeFinanciero::FORMATO_XLSX)
            ->set('infEnviarCorreo', false)
            ->call('generarInforme')
            ->assertHasNoErrors();

        $infXlsx = InformeFinanciero::query()->where('formato', InformeFinanciero::FORMATO_XLSX)->firstOrFail();
        $this->assertFalse($infXlsx->enviado_correo);
        Storage::disk('local')->assertExists($infXlsx->archivo_ruta);

        // 3. Generar CSV
        $componente
            ->set('infFormato', InformeFinanciero::FORMATO_CSV)
            ->call('generarInforme')
            ->assertHasNoErrors();

        $infCsv = InformeFinanciero::query()->where('formato', InformeFinanciero::FORMATO_CSV)->firstOrFail();
        Storage::disk('local')->assertExists($infCsv->archivo_ruta);

        // 4. Eliminar informe guardado borra registro BD y archivo privado
        $rutaCsv = $infCsv->archivo_ruta;
        $componente->call('eliminarInformeGuardado', $infCsv->id);
        $this->assertDatabaseMissing('informes_financieros', ['id' => $infCsv->id]);
        Storage::disk('local')->assertMissing($rutaCsv);
    }

    public function test_controlador_informe_financiero_ver_y_descargar_con_cabeceras_y_autorizacion(): void
    {
        $exportService = app(InformeFinancieroExportService::class);
        $informeA = $exportService->generarYGuardar(
            $this->docenteA,
            [
                'titulo' => 'Informe Privado Docente A',
                'docente_nombre' => $this->userDocenteA->name,
                'semestre_clave' => '2026-2',
                'semestre_etiqueta' => 'Semestre 2 - 2026',
                'fecha_inicio' => '2026-07-01',
                'fecha_fin' => '2026-12-31',
                'opciones' => ['incluir_resumen' => true],
                'kpis' => ['ingresos_recaudados' => 500000, 'meta' => 500000, 'porcentaje_meta' => 100.0],
            ],
            InformeFinanciero::FORMATO_PDF,
            InformeFinanciero::ORIGEN_MANUAL,
        );

        // Propietario: ver -> 200, nosniff, no-store, private, inline
        $resVer = $this->actingAs($this->userDocenteA)
            ->get(route('docente.cobros.analisis.informe.ver', $informeA))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $cacheVer = (string) $resVer->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheVer);
        $this->assertStringContainsString('private', $cacheVer);
        $this->assertStringStartsWith('inline;', (string) $resVer->headers->get('Content-Disposition'));

        // Propietario: descargar -> 200, nosniff, no-store, private, attachment
        $resDesc = $this->actingAs($this->userDocenteA)
            ->get(route('docente.cobros.analisis.informe.descargar', $informeA))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $cacheDesc = (string) $resDesc->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheDesc);
        $this->assertStringContainsString('private', $cacheDesc);
        $this->assertStringStartsWith('attachment;', (string) $resDesc->headers->get('Content-Disposition'));

        // Otro docente -> 403
        $this->actingAs($this->userDocenteB)
            ->get(route('docente.cobros.analisis.informe.ver', $informeA))
            ->assertForbidden();
        $this->actingAs($this->userDocenteB)
            ->get(route('docente.cobros.analisis.informe.descargar', $informeA))
            ->assertForbidden();

        // Estudiante -> 403
        $this->actingAs($this->userEstudiante1)
            ->get(route('docente.cobros.analisis.informe.ver', $informeA))
            ->assertForbidden();
        $this->actingAs($this->userEstudiante1)
            ->get(route('docente.cobros.analisis.informe.descargar', $informeA))
            ->assertForbidden();
    }

    public function test_comparar_semestres_flujo_completo_y_exportar_csv(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));
        $this->sembrarEscenarioFinanciero();

        $this->actingAs($this->userDocenteA);

        $componente = Livewire::test(AnalisisControl::class)
            ->call('abrirModalComparar')
            ->assertSet('modalCompararAbierto', true)
            ->assertSet('compSemestreBase', '2026-2')
            ->assertSet('compSemestreComparativo', '2025-2')
            ->assertSee('Comparar Semestres Financieros')
            ->assertSee('Total General');

        $comp = $componente->get('comparativa');
        $this->assertSame(600000, $comp['kpis']['recaudado']['base']);
        $this->assertSame(300000, $comp['kpis']['recaudado']['comparativo']);
        $this->assertSame(100.0, $comp['kpis']['recaudado']['variacion_pct']);

        // Cambiar a modo mes (Mes 3 = Septiembre) y aplicar
        $componente
            ->set('compModoFecha', 'mes')
            ->set('compMesIndex', 3)
            ->call('aplicarComparacion')
            ->assertHasNoErrors();

        $compMes = $componente->get('comparativa');
        $this->assertSame('Septiembre 2026', $compMes['base']['etiqueta_rango']);
        $this->assertSame(600000, $compMes['kpis']['recaudado']['base']);

        // Exportar comparativa CSV
        $componente
            ->call('exportarComparativa')
            ->assertFileDownloaded('comparativa-2026-2-vs-2025-2.csv');
    }

    public function test_recordar_pago_envia_notificacion_y_muestra_flash(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));
        $datos = $this->sembrarEscenarioFinanciero();
        $mora10 = $datos['mora_10'];

        $this->actingAs($this->userDocenteA);

        Livewire::test(AnalisisControl::class)
            ->call('recordarPago', $mora10->id)
            ->assertSee('Recordatorio de pago enviado al estudiante.');

        $this->assertDatabaseHas('cobros_notificaciones', [
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $mora10->tarifa_cobro_id,
            'tipo' => CobroNotificacion::TIPO_RECORDATORIO_MORA,
        ]);
        $this->assertNotNull($mora10->fresh()->ultimo_recordatorio_at);
    }

    public function test_aislamiento_multidocente_en_analitica_grupos_mora_e_informes(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));
        $datos = $this->sembrarEscenarioFinanciero();

        $exportService = app(InformeFinancieroExportService::class);
        $informeA = $exportService->generarYGuardar(
            $this->docenteA,
            [
                'titulo' => 'Informe Secreto A',
                'docente_nombre' => $this->userDocenteA->name,
                'semestre_clave' => '2026-2',
                'semestre_etiqueta' => 'Semestre 2 - 2026',
                'fecha_inicio' => '2026-07-01',
                'fecha_fin' => '2026-12-31',
                'opciones' => ['incluir_resumen' => true],
                'kpis' => ['ingresos_recaudados' => 600000, 'meta' => 1000000, 'porcentaje_meta' => 60.0],
            ],
            InformeFinanciero::FORMATO_PDF,
            InformeFinanciero::ORIGEN_MANUAL,
        );

        // Docente B solo ve sus propios datos (Bases de Datos, Andrés Mejía, mora 950k), NO los de Docente A
        $this->actingAs($this->userDocenteB);

        $compB = Livewire::test(AnalisisControl::class)
            ->assertSee('Bases de Datos')
            ->assertSee('Andrés Mejía')
            ->assertDontSee('Algoritmos')
            ->assertDontSee('Compiladores')
            ->assertDontSee('Sofía Díaz')
            ->assertDontSee('Mateo López')
            ->assertDontSee('Valentina Torres')
            ->call('abrirModalInforme')
            ->assertDontSee('Informe Secreto A');

        $analiticaB = $compB->get('analitica');
        $this->assertSame(0, $analiticaB['kpis']['ingresos_recaudados']['total']);
        $this->assertSame(950000, $analiticaB['kpis']['cartera_mora']['total']);
        $this->assertCount(1, $analiticaB['grupos']);
        $this->assertSame($this->grupoB->id, $analiticaB['grupos'][0]['grupo_id']);

        // Docente B no puede eliminar el informe de Docente A ni enviar recordatorio sobre cobro de A
        $compB->call('eliminarInformeGuardado', $informeA->id);
        $this->assertDatabaseHas('informes_financieros', ['id' => $informeA->id]);
        Storage::disk('local')->assertExists($informeA->archivo_ruta);

        $compB->call('recordarPago', $datos['mora_10']->id)
            ->assertSee('El cobro indicado no existe o no te pertenece.');
    }

    public function test_analisis_y_control_se_desactiva_cuando_cobros_y_pagos_esta_desactivado(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));
        $this->cobrosService->alternarModuloActivo($this->docenteA, false);

        $this->actingAs($this->userDocenteA);

        $comp = Livewire::test(AnalisisControl::class)
            ->assertSet('cobrosModuloActivo', false)
            ->assertSee('Análisis y Control desactivado')
            ->assertSee('Ir a Cobros y Pagos')
            ->assertDontSee('Ingresos Recaudados')
            ->call('abrirResumenIa')
            ->assertSet('modalIaAbierto', false)
            ->call('abrirModalInforme')
            ->assertSet('modalInformeAbierto', false)
            ->call('abrirModalComparar')
            ->assertSet('modalCompararAbierto', false);

        $this->assertSame([], $comp->get('analitica'));

        $this->get(route('docente.cobros.analisis'))
            ->assertOk()
            ->assertSee('Análisis y Control desactivado')
            ->assertSee('Inactivo');

        $this->cobrosService->alternarModuloActivo($this->docenteA, true);

        Livewire::test(AnalisisControl::class)
            ->assertSet('cobrosModuloActivo', true)
            ->assertSee('Ingresos Recaudados')
            ->assertDontSee('Análisis y Control desactivado');
    }

    public function test_analisis_y_control_sincroniza_con_el_ciclo_en_sesion_y_aisla_datos_entre_ciclos(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));

        $cicloA = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 2 - 2026',
            'codigo' => '2026-2',
            'anio' => 2026,
            'numero_ciclo' => 2,
            'matricula_inicio' => '2026-07-01',
            'matricula_fin' => '2026-07-15',
            'clases_inicio' => '2026-07-16',
            'clases_fin' => '2026-12-10',
            'activo' => true,
        ]);

        $cicloB = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Curso Corto',
            'tipo_ciclo' => Periodo::TIPO_CURSOS_CORTOS,
            'nombre' => 'Curso Corto 40h',
            'codigo' => '2026-CC40',
            'anio' => 2026,
            'numero_ciclo' => 1,
            'numero_horas' => 40,
            'tipo_horas' => Periodo::HORAS_INTENSIVAS,
            'matricula_inicio' => '2026-08-01',
            'matricula_fin' => '2026-08-10',
            'clases_inicio' => '2026-08-11',
            'clases_fin' => '2026-10-15',
            'activo' => true,
        ]);

        $this->grupoA1->update(['periodo_id' => $cicloA->id]);
        $this->grupoA2->update(['periodo_id' => $cicloB->id]);

        $tarifaA = TarifaCobro::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $cicloA->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Semestre 2',
            'valor' => 200000,
            'frecuencia_cobro' => null,
            'activa' => true,
        ]);
        $cobroA = CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $tarifaA->id,
            'grupo_id' => $this->grupoA1->id,
            'numero_cuota' => 1,
            'total_cuotas' => 1,
            'etiqueta_concepto' => 'Matrícula Semestre 2',
            'valor_original' => 200000,
            'descuento_aplicado' => 0,
            'valor_neto' => 200000,
            'pagado' => 200000,
            'saldo' => 0,
            'fecha_vencimiento' => '2026-09-10',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        PagoCobro::create([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroA->id,
            'tarifa_cobro_id' => $tarifaA->id,
            'numero_recibo' => 'REC-CICLO-A',
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'monto' => 200000,
            'fecha_pago' => '2026-09-05',
            'estado' => PagoCobro::ESTADO_APROBADO,
        ]);

        $tarifaB = TarifaCobro::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $cicloB->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA2->id,
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Curso 40h',
            'valor' => 75000,
            'frecuencia_cobro' => null,
            'activa' => true,
        ]);
        $cobroB = CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante3->id,
            'tarifa_cobro_id' => $tarifaB->id,
            'grupo_id' => $this->grupoA2->id,
            'numero_cuota' => 1,
            'total_cuotas' => 1,
            'etiqueta_concepto' => 'Matrícula Curso 40h',
            'valor_original' => 75000,
            'descuento_aplicado' => 0,
            'valor_neto' => 75000,
            'pagado' => 75000,
            'saldo' => 0,
            'fecha_vencimiento' => '2026-09-10',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        PagoCobro::create([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante3->id,
            'cobro_estudiante_id' => $cobroB->id,
            'tarifa_cobro_id' => $tarifaB->id,
            'numero_recibo' => 'REC-CICLO-B',
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'metodo_pago' => PagoCobro::METODO_TRANSFERENCIA,
            'monto' => 75000,
            'fecha_pago' => '2026-09-06',
            'estado' => PagoCobro::ESTADO_APROBADO,
        ]);

        // Simular que el docente cambió al Ciclo B en el panel docente
        session([
            ContextoPeriodoDocenteService::SESSION_ANIO => 2026,
            ContextoPeriodoDocenteService::SESSION_PERIODO_ID => $cicloB->id,
        ]);

        $this->actingAs($this->userDocenteA);

        $comp = Livewire::test(AnalisisControl::class)
            ->assertSet('semestreSeleccionado', 'periodo:'.$cicloB->id);

        $this->assertSame(75000, $comp->get('analitica')['kpis']['ingresos_recaudados']['total']);
        $this->assertSame(75000, $comp->get('analitica')['kpis']['ingresos_recaudados']['meta']);

        // Cambiar al Ciclo A desde el selector superior y confirmar actualización + sesión
        $comp->set('semestreSeleccionado', 'periodo:'.$cicloA->id);

        $this->assertSame(200000, $comp->get('analitica')['kpis']['ingresos_recaudados']['total']);
        $this->assertSame(200000, $comp->get('analitica')['kpis']['ingresos_recaudados']['meta']);
        $this->assertSame($cicloA->id, session(ContextoPeriodoDocenteService::SESSION_PERIODO_ID));
    }

    public function test_filtro_superior_lista_ciclos_activos_por_defecto_y_desactivados_para_historico(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));

        $cicloDesactivado = Periodo::create([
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

        $cicloActivo = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 2 - 2026',
            'codigo' => '2026-2',
            'anio' => 2026,
            'numero_ciclo' => 2,
            'matricula_inicio' => '2026-07-01',
            'matricula_fin' => '2026-07-15',
            'clases_inicio' => '2026-07-16',
            'clases_fin' => '2026-12-10',
            'activo' => true,
        ]);

        $this->grupoA1->update(['periodo_id' => $cicloDesactivado->id]);
        $this->grupoA2->update(['periodo_id' => $cicloActivo->id]);

        $tarifaHist = TarifaCobro::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $cicloDesactivado->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Histórica',
            'valor' => 120000,
            'frecuencia_cobro' => null,
            'activa' => true,
        ]);
        $cobroHist = CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $tarifaHist->id,
            'grupo_id' => $this->grupoA1->id,
            'numero_cuota' => 1,
            'total_cuotas' => 1,
            'etiqueta_concepto' => 'Matrícula Histórica',
            'valor_original' => 120000,
            'descuento_aplicado' => 0,
            'valor_neto' => 120000,
            'pagado' => 120000,
            'saldo' => 0,
            'fecha_vencimiento' => '2026-02-10',
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        PagoCobro::create([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroHist->id,
            'tarifa_cobro_id' => $tarifaHist->id,
            'numero_recibo' => 'REC-HIST-1',
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'monto' => 120000,
            'fecha_pago' => '2026-02-10',
            'estado' => PagoCobro::ESTADO_APROBADO,
        ]);

        $this->actingAs($this->userDocenteA);

        $comp = Livewire::test(AnalisisControl::class)
            ->assertSet('semestreSeleccionado', 'periodo:'.$cicloActivo->id)
            ->assertSee('Ciclos activos')
            ->assertSee('Ciclos desactivados (histórico)')
            ->assertSee('Semestre 2 - 2026 (Activo)')
            ->assertSee('Semestre 1 - 2026 (Desactivado)');

        $this->assertSame(0, $comp->get('analitica')['kpis']['ingresos_recaudados']['total']);

        // Seleccionar el ciclo desactivado muestra sus movimientos históricos
        $comp->set('semestreSeleccionado', 'periodo:'.$cicloDesactivado->id);
        $this->assertSame(120000, $comp->get('analitica')['kpis']['ingresos_recaudados']['total']);
    }

    public function test_recaudo_y_cartera_por_grupo_filtra_por_anio_ciclo_y_muestra_semestre_estudiante_deshabilitado(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10, 0, 0, AnalisisCobrosService::ZONA_HORARIA));

        $ciclo2026Activo = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 2 - 2026',
            'codigo' => '2026-2',
            'anio' => 2026,
            'numero_ciclo' => 2,
            'clases_inicio' => '2026-07-16',
            'clases_fin' => '2026-12-10',
            'activo' => true,
        ]);

        $ciclo2026CerradoConCurso = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 - 2026',
            'codigo' => '2026-1',
            'anio' => 2026,
            'numero_ciclo' => 1,
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-06-15',
            'activo' => false,
        ]);

        $ciclo2026CerradoSinCurso = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Curso',
            'tipo_ciclo' => Periodo::TIPO_CURSOS_CORTOS,
            'nombre' => 'Curso Vacío Desactivado',
            'codigo' => '2026-V',
            'anio' => 2026,
            'numero_ciclo' => 1,
            'clases_inicio' => '2026-03-01',
            'clases_fin' => '2026-04-01',
            'activo' => false,
        ]);

        $ciclo2025ConCurso = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 2 - 2025',
            'codigo' => '2025-2',
            'anio' => 2025,
            'numero_ciclo' => 2,
            'clases_inicio' => '2025-07-16',
            'clases_fin' => '2025-12-10',
            'activo' => false,
        ]);

        $this->grupoA1->update(['periodo_id' => $ciclo2026Activo->id]);
        $this->grupoA2->update(['periodo_id' => $ciclo2026CerradoConCurso->id]);

        $grupo2025 = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Historia del Software'])->id,
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $ciclo2025ConCurso->id,
            'semestre' => 2,
            'anio' => 2025,
            'fecha_creacion' => '2025-07-16',
        ]);

        $this->actingAs($this->userDocenteA);

        $comp = Livewire::test(AnalisisControl::class)
            ->assertSee('Semestre estudiante (Próx.)')
            ->assertSeeHtml('aria-label="Filtrar grupos por semestre del estudiante (próximamente)"');

        $clavesCiclos2026 = array_column($comp->get('analitica')['grupos_filtros']['ciclos'], 'clave');
        $this->assertContains('periodo:'.$ciclo2026Activo->id, $clavesCiclos2026);
        $this->assertContains('periodo:'.$ciclo2026CerradoConCurso->id, $clavesCiclos2026);
        $this->assertNotContains('periodo:'.$ciclo2026CerradoSinCurso->id, $clavesCiclos2026);
        $this->assertNotContains('periodo:'.$ciclo2025ConCurso->id, $clavesCiclos2026);

        // Todos los ciclos del año 2026: muestra grupoA1 y grupoA2, NO grupo2025
        $comp->set('gruposFiltroCiclo', 'todos');
        $grupoIds2026 = array_column($comp->get('analitica')['grupos'], 'grupo_id');
        $this->assertContains($this->grupoA1->id, $grupoIds2026);
        $this->assertContains($this->grupoA2->id, $grupoIds2026);
        $this->assertNotContains($grupo2025->id, $grupoIds2026);

        // Filtrar por ciclo específico 2026 cerrado con curso
        $comp->set('gruposFiltroCiclo', 'periodo:'.$ciclo2026CerradoConCurso->id);
        $grupoIdsEspecifico = array_column($comp->get('analitica')['grupos'], 'grupo_id');
        $this->assertSame([$this->grupoA2->id], $grupoIdsEspecifico);

        // Filtrar por año 2025: solo grupo2025
        $comp->set('gruposFiltroAnio', '2025');
        $grupoIds2025 = array_column($comp->get('analitica')['grupos'], 'grupo_id');
        $this->assertSame([$grupo2025->id], $grupoIds2025);
    }
}
