<?php

namespace Tests\Feature\Docente;

use App\Livewire\Cobros\NotificacionesCobros;
use App\Livewire\Docente\CobrosPagos;
use App\Mail\ReciboPagoMail;
use App\Models\CobroEstudiante;
use App\Models\CobroNotificacion;
use App\Models\DescuentoCobro;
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
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CobrosPagosTest extends TestCase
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

    private User $userEstudiante2;

    private Estudiante $estudiante2;

    private User $userEstudianteExterno;

    private Estudiante $estudianteExterno;

    private Grupo $grupoA1;

    private Grupo $grupoA2;

    private Grupo $grupoB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        CobrosService::resetCacheTablas();

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->userDocenteA = User::factory()->create([
            'name' => 'Prof. Laura Gómez',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->userDocenteA->id]);

        $this->userDocenteB = User::factory()->create([
            'name' => 'Prof. Carlos Ruiz',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->userDocenteB->id]);

        $this->userEstudiante1 = User::factory()->create([
            'name' => 'Sofía Díaz',
            'email' => 'sofia.diaz@example.com',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante1 = Estudiante::create(['user_id' => $this->userEstudiante1->id]);

        $this->userEstudiante2 = User::factory()->create([
            'name' => 'Mateo López',
            'email' => 'mateo.lopez@example.com',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante2 = Estudiante::create(['user_id' => $this->userEstudiante2->id]);

        $this->userEstudianteExterno = User::factory()->create([
            'name' => 'Andrés Mejía',
            'email' => 'andres.mejia@example.com',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudianteExterno = Estudiante::create(['user_id' => $this->userEstudianteExterno->id]);

        $this->grupoA1 = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Algoritmos'])->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-08-01',
        ]);

        $this->grupoA2 = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Compiladores'])->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 2,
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

        $this->grupoA1->estudiantes()->attach($this->estudiante1->id);
        $this->grupoA2->estudiantes()->attach($this->estudiante2->id);
        $this->grupoB->estudiantes()->attach($this->estudianteExterno->id);
    }

    public function test_autorizacion_de_rutas_y_ausencia_de_breadcrumb(): void
    {
        // Invitado redirige a login
        $this->get('/docente/cobros-pagos')
            ->assertRedirect(route('login'));

        // Estudiante recibe 403
        $this->actingAs($this->userEstudiante1)
            ->get('/docente/cobros-pagos')
            ->assertForbidden();

        // Docente autenticado recibe 200 y ve controles principales sin breadcrumb antiguo
        $this->actingAs($this->userDocenteA)
            ->get('/docente/cobros-pagos')
            ->assertOk()
            ->assertSeeLivewire(CobrosPagos::class)
            ->assertSee('Cobros y Pagos')
            ->assertSee('role="switch"', false)
            ->assertSee('aria-label="Activar o desactivar el módulo Cobros y Pagos"', false)
            ->assertSee('Descuentos y becas')
            ->assertSee('Tarifa / Concepto')
            ->assertSee('Registrar Pago')
            ->assertDontSee('Configurar Tarifa / Concepto')
            ->assertDontSee('Registrar Pago Manual')
            ->assertDontSee('Portal Estudio / Gestión Financiera / Cobros y Pagos')
            ->assertDontSee('Gestión de Cobros (Docente Independiente)');
    }

    public function test_switch_de_activacion_en_ui_y_generacion_de_cobros(): void
    {
        $this->actingAs($this->userDocenteA);

        // Arranca desactivado, muestra aviso y bloquea apertura/registro de pago manual
        $componente = Livewire::test(CobrosPagos::class)
            ->assertSet('moduloActivo', false)
            ->assertSee('El módulo Cobros y Pagos está desactivado')
            ->assertSee('Desactivado')
            ->call('abrirModalPago')
            ->assertSet('modalPagoAbierto', false)
            ->call('confirmarPago');

        $this->assertDatabaseCount('pagos_cobro', 0);

        // Al activar sin tarifas, cobros queda vacío y muestra estado vacío
        $componente
            ->call('alternarModuloActivo')
            ->assertSet('moduloActivo', true)
            ->assertSet('cobros', [])
            ->assertSee('Aún no se han generado cobros')
            ->assertDispatched('cobros-docente-badge-actualizado', conteo: 0);

        $this->assertDatabaseCount('cobros_estudiantes', 0);

        // Desactivar y preparar una tarifa automática activa y una opcional (inscripción)
        $componente
            ->call('alternarModuloActivo')
            ->assertSet('moduloActivo', false);

        $service = app(CobrosService::class);
        $tarifaAutomatica = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula 2026-II',
            'valor' => 250000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'fecha_limite' => Carbon::now(CobrosService::ZONA_HORARIA)->addDays(15)->toDateString(),
            'permitir_abonos' => true,
            'activa' => true,
        ]);

        $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_DIPLOMADO,
            'nombre' => 'Diplomado Cloud Opcional',
            'valor' => 600000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'pago_a_cuotas' => true,
            'frecuencia_cobro' => TarifaCobro::FRECUENCIA_MENSUAL,
            'numero_cuotas' => 3,
            'monto_cuota' => 200000,
            'activa' => true,
        ]);

        $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_OTRO,
            'nombre' => 'Tarifa Inactiva',
            'valor' => 50000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => false,
        ]);

        // Mientras el módulo está desactivado, no se generaron cobros
        $this->assertDatabaseCount('cobros_estudiantes', 0);

        // Al activar el módulo, solo se generan cobros para la tarifa activa automática (2 estudiantes)
        $componente
            ->call('alternarModuloActivo')
            ->assertSet('moduloActivo', true);

        $this->assertDatabaseCount('cobros_estudiantes', 2);
        $this->assertCount(2, $componente->get('cobros'));
        $this->assertSame(
            [$tarifaAutomatica->id, $tarifaAutomatica->id],
            CobroEstudiante::query()->pluck('tarifa_cobro_id')->all()
        );
    }

    public function test_modal_configurar_tarifa_sin_descuento_contado_y_cuotas_diplomado(): void
    {
        $this->actingAs($this->userDocenteA);

        $componente = Livewire::test(CobrosPagos::class)
            ->call('abrirModalTarifa')
            ->assertSet('modalTarifaAbierto', true)
            // En mensualidad no deben aparecer opciones de descuento por pago de contado
            ->assertSet('tarifaTipo', TarifaCobro::TIPO_MENSUALIDAD)
            ->assertDontSee('Descuento por pago de contado')
            ->assertDontSee('Aplicar descuento por pago de contado')
            // En pago_contado tampoco deben aparecer
            ->call('seleccionarTipoTarifa', TarifaCobro::TIPO_PAGO_CONTADO)
            ->assertSet('tarifaTipo', TarifaCobro::TIPO_PAGO_CONTADO)
            ->assertDontSee('Descuento por pago de contado')
            ->assertDontSee('Aplicar descuento por pago de contado')
            // Al seleccionar diplomado aparecen los dos <select> separados
            ->call('seleccionarTipoTarifa', TarifaCobro::TIPO_DIPLOMADO)
            ->assertSet('tarifaTipo', TarifaCobro::TIPO_DIPLOMADO)
            ->assertSeeHtml('id="tarifa-frecuencia"')
            ->assertSeeHtml('wire:model.live="tarifaFrecuenciaCobro"')
            ->assertSee('Semanal')
            ->assertSee('Quincenal')
            ->assertSee('Mensual')
            ->assertSeeHtml('id="tarifa-num-cuotas"')
            ->assertSeeHtml('wire:model.live="tarifaNumeroCuotas"')
            ->assertSee('2 cuotas')
            ->assertSee('12 cuotas');

        // Confirmar que son dos <select> independientes en el HTML renderizado
        $html = $componente->html();
        $this->assertMatchesRegularExpression('/<select[^>]*id="tarifa-frecuencia"[^>]*>.*<\/select>/s', $html);
        $this->assertMatchesRegularExpression('/<select[^>]*id="tarifa-num-cuotas"[^>]*>.*<\/select>/s', $html);
        for ($c = 2; $c <= 12; $c++) {
            $componente->assertSee($c.' cuotas');
        }

        // Cálculo automático de tarifaMontoCuota al cambiar valor y número de cuotas
        $componente
            ->set('tarifaNombre', 'Diplomado Ingeniería Web')
            ->set('tarifaValor', '600000')
            ->assertSet('tarifaMontoCuota', '300000')
            ->set('tarifaNumeroCuotas', '4')
            ->assertSet('tarifaMontoCuota', '150000')
            ->assertSet('tarifaMontoCuotaEditadoManual', false)
            // Edición manual deshabilita el recálculo automático
            ->set('tarifaMontoCuota', '160000')
            ->assertSet('tarifaMontoCuotaEditadoManual', true)
            ->assertSee('Restablecer cálculo automático')
            ->set('tarifaNumeroCuotas', '6')
            ->assertSet('tarifaMontoCuota', '160000')
            // Restablecer cálculo automático vuelve a calcular (600000 / 6 = 100000)
            ->call('restablecerMontoCuotaAutomatico')
            ->assertSet('tarifaMontoCuotaEditadoManual', false)
            ->assertSet('tarifaMontoCuota', '100000')
            // Guardar tarifa persiste en BD y actualiza la lista $tarifas
            ->set('tarifaFrecuenciaCobro', TarifaCobro::FRECUENCIA_MENSUAL)
            ->call('guardarTarifa')
            ->assertHasNoErrors()
            ->assertSet('modalTarifaAbierto', false);

        $tarifa = TarifaCobro::query()->where('nombre', 'Diplomado Ingeniería Web')->firstOrFail();
        $this->assertSame($this->docenteA->id, (int) $tarifa->docente_id);
        $this->assertSame(TarifaCobro::TIPO_DIPLOMADO, $tarifa->tipo);
        $this->assertSame(600000, (int) $tarifa->valor);
        $this->assertTrue((bool) $tarifa->pago_a_cuotas);
        $this->assertSame(TarifaCobro::FRECUENCIA_MENSUAL, $tarifa->frecuencia_cobro);
        $this->assertSame(6, (int) $tarifa->numero_cuotas);
        $this->assertSame(100000, (int) $tarifa->monto_cuota);

        $tarifasEstado = $componente->get('tarifas');
        $this->assertCount(1, $tarifasEstado);
        $this->assertSame($tarifa->id, (int) $tarifasEstado[0]['id']);
    }

    public function test_modal_descuentos_alertas_y_flujo_pago_manual_con_toggle_descuento(): void
    {
        $service = app(CobrosService::class);
        $hoy = Carbon::now(CobrosService::ZONA_HORARIA);

        $service->alternarModuloActivo($this->docenteA, true);

        $tarifaMatricula = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Semestral',
            'valor' => 200000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'fecha_limite' => $hoy->copy()->addDays(20)->toDateString(),
            'permitir_abonos' => true,
            'activa' => true,
        ]);

        $tarifaCertificado = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_OTRO,
            'nombre' => 'Certificado de Notas',
            'valor' => 100000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'fecha_limite' => $hoy->copy()->addDays(20)->toDateString(),
            'permitir_abonos' => false,
            'activa' => true,
        ]);

        $this->actingAs($this->userDocenteA);

        $componente = Livewire::test(CobrosPagos::class)
            // 1. Crear descuento para TODOS los estudiantes sobre Matrícula (10% = $20.000)
            ->call('abrirModalDescuentos', $tarifaMatricula->id)
            ->assertSet('modalDescuentosAbierto', true)
            ->set('descNombre', 'Pronto pago matrícula')
            ->set('descTipoValor', DescuentoCobro::TIPO_PORCENTAJE)
            ->set('descValor', '10')
            ->set('descFechaInicio', $hoy->copy()->subDay()->toDateString())
            ->set('descFechaFin', $hoy->copy()->addDays(10)->toDateString())
            ->set('descEnviarAlerta', true)
            ->set('descAlertaAlcance', DescuentoCobro::ALERTA_TODOS)
            ->call('guardarDescuento')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('descuentos_cobro', [
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaMatricula->id,
            'nombre' => 'Pronto pago matrícula',
            'valor' => 10,
        ]);

        // Deben crearse alertas para estudiante1 y estudiante2 (y NO para estudianteExterno de Docente B)
        $this->assertSame(
            2,
            CobroNotificacion::query()
                ->where('tipo', CobroNotificacion::TIPO_DESCUENTO)
                ->where('tarifa_cobro_id', $tarifaMatricula->id)
                ->count()
        );
        $this->assertDatabaseMissing('cobros_notificaciones', [
            'estudiante_id' => $this->estudianteExterno->id,
            'tarifa_cobro_id' => $tarifaMatricula->id,
        ]);

        // 2. Crear descuento dirigido solo al grupo A1 sobre Certificado ($15.000 monto fijo)
        $componente
            ->set('descTarifaId', (string) $tarifaCertificado->id)
            ->set('descNombre', 'Beca Grupo Algoritmos')
            ->set('descTipoValor', DescuentoCobro::TIPO_MONTO_FIJO)
            ->set('descValor', '15000')
            ->set('descFechaInicio', $hoy->copy()->subDay()->toDateString())
            ->set('descFechaFin', $hoy->copy()->addDays(10)->toDateString())
            ->set('descEnviarAlerta', true)
            ->set('descAlertaAlcance', DescuentoCobro::ALERTA_GRUPOS)
            ->set('descAlertaGrupoIds', [(string) $this->grupoA1->id])
            ->call('guardarDescuento')
            ->assertHasNoErrors()
            ->call('cerrarModalDescuentos')
            ->assertSet('modalDescuentosAbierto', false);

        // Solo estudiante1 (en grupoA1) recibe la alerta del descuento grupal
        $this->assertDatabaseHas('cobros_notificaciones', [
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $tarifaCertificado->id,
            'tipo' => CobroNotificacion::TIPO_DESCUENTO,
        ]);
        $this->assertDatabaseMissing('cobros_notificaciones', [
            'estudiante_id' => $this->estudiante2->id,
            'tarifa_cobro_id' => $tarifaCertificado->id,
            'tipo' => CobroNotificacion::TIPO_DESCUENTO,
        ]);

        $cobroEst1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMatricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $cobroEst2 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMatricula->id)
            ->where('estudiante_id', $this->estudiante2->id)
            ->firstOrFail();

        // 3. Abrir pago manual para estudiante1 con descuento activo -> ON por defecto
        $componente
            ->call('abrirModalPago', $this->estudiante1->id, $cobroEst1->id)
            ->assertSet('modalPagoAbierto', true)
            ->assertSet('aplicarDescuento', true)
            ->assertSet('pagoMonto', '180000');

        $descuentoActivo = $componente->get('descuentoActivoPago');
        $this->assertIsArray($descuentoActivo);
        $this->assertSame('Pronto pago matrícula', $descuentoActivo['nombre']);
        $this->assertSame(20000, (int) $descuentoActivo['monto_descuento']);

        // Confirmar pago dejando aplicarDescuento = true
        $componente
            ->set('pagoMetodo', PagoCobro::METODO_TRANSFERENCIA)
            ->set('pagoReferencia', 'TRX-DESC-001')
            ->call('confirmarPago')
            ->assertHasNoErrors()
            ->assertDispatched('cobros-docente-badge-actualizado')
            ->assertSet('modalPagoAbierto', false)
            ->assertSet('modalReciboAbierto', true);

        $reciboId1 = $componente->get('reciboEmitidoId');
        $this->assertNotNull($reciboId1);

        $pagoConDescuento = PagoCobro::query()->findOrFail($reciboId1);
        $this->assertSame(180000, (int) $pagoConDescuento->monto);
        $this->assertSame(20000, (int) $pagoConDescuento->descuento_aplicado_monto);
        $this->assertNotNull($pagoConDescuento->descuento_cobro_id);

        $this->assertSame(CobroEstudiante::ESTADO_AL_DIA, $cobroEst1->fresh()->estado);
        $this->assertSame(0, (int) $cobroEst1->fresh()->saldo);

        // 4. En estudiante2, desactivar el toggle de descuento -> vuelve al valor completo ($200.000)
        $componente
            ->call('cerrarModalRecibo')
            ->call('abrirModalPago', $this->estudiante2->id, $cobroEst2->id)
            ->assertSet('aplicarDescuento', true)
            ->assertSet('pagoMonto', '180000')
            ->call('alternarAplicarDescuento')
            ->assertSet('aplicarDescuento', false)
            ->assertSet('pagoMonto', '200000')
            ->set('pagoMetodo', PagoCobro::METODO_EFECTIVO)
            ->call('confirmarPago')
            ->assertHasNoErrors()
            ->assertDispatched('cobros-docente-badge-actualizado')
            ->assertSet('modalReciboAbierto', true);

        $reciboId2 = $componente->get('reciboEmitidoId');
        $this->assertNotNull($reciboId2);

        $pagoSinDescuento = PagoCobro::query()->findOrFail($reciboId2);
        $this->assertSame(200000, (int) $pagoSinDescuento->monto);
        $this->assertSame(0, (int) $pagoSinDescuento->descuento_aplicado_monto);
        $this->assertNull($pagoSinDescuento->descuento_cobro_id);
    }

    public function test_control_recibos_pdf_y_soportes_con_autorizacion_y_cabeceras_seguras(): void
    {
        $service = app(CobrosService::class);
        $service->alternarModuloActivo($this->docenteA, true);

        $tarifa = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula con Soporte',
            'valor' => 150000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => true,
        ]);

        $soportePdf = UploadedFile::fake()->createWithContent(
            'comprobante_pago.pdf',
            "%PDF-1.4\n1 0 obj <<>> endobj\ntrailer <<>>\n%%EOF"
        );

        $pagoPdf = $service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $tarifa->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 150000,
            'fecha_pago' => Carbon::now(CobrosService::ZONA_HORARIA)->toDateString(),
            'metodo_pago' => PagoCobro::METODO_NEQUI_DAVIPLATA,
            'referencia' => 'NQ-77889',
            'enviar_recibo' => true,
        ], $soportePdf);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $soportePng = UploadedFile::fake()->createWithContent('baucher.png', $pngBytes);

        $pagoPng = $service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante2->id,
            'tarifa_cobro_id' => $tarifa->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 150000,
            'fecha_pago' => Carbon::now(CobrosService::ZONA_HORARIA)->toDateString(),
            'metodo_pago' => PagoCobro::METODO_TRANSFERENCIA,
            'referencia' => 'TR-99001',
            'enviar_recibo' => true,
        ], $soportePng);

        Storage::disk('public')->assertExists((string) $pagoPdf->soporte_ruta);
        Storage::disk('public')->assertExists((string) $pagoPng->soporte_ruta);

        // Docente propietario: ver y descargar recibo PDF
        $resVerDoc = $this->actingAs($this->userDocenteA)
            ->get(route('docente.cobros.recibo.ver', $pagoPdf))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $resVerDoc->headers->get('Cache-Control'));
        $this->assertStringStartsWith('inline;', (string) $resVerDoc->headers->get('Content-Disposition'));

        $resDescDoc = $this->actingAs($this->userDocenteA)
            ->get(route('docente.cobros.recibo.descargar', $pagoPdf))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $resDescDoc->headers->get('Cache-Control'));
        $this->assertStringStartsWith('attachment;', (string) $resDescDoc->headers->get('Content-Disposition'));

        // Estudiante titular: ver y descargar recibo PDF
        $resVerEst = $this->actingAs($this->userEstudiante1)
            ->get(route('estudiante.cobros.recibo.ver', $pagoPdf))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $resVerEst->headers->get('Cache-Control'));

        $resDescEst = $this->actingAs($this->userEstudiante1)
            ->get(route('estudiante.cobros.recibo.descargar', $pagoPdf))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $resDescEst->headers->get('Cache-Control'));

        // Docente propietario: ver y descargar soporte PDF y PNG
        foreach ([$pagoPdf, $pagoPng] as $pagoConSoporte) {
            $resSoporteVer = $this->actingAs($this->userDocenteA)
                ->get(route('docente.cobros.soporte.ver', $pagoConSoporte))
                ->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('no-store', (string) $resSoporteVer->headers->get('Cache-Control'));

            $resSoporteDesc = $this->actingAs($this->userDocenteA)
                ->get(route('docente.cobros.soporte.descargar', $pagoConSoporte))
                ->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('no-store', (string) $resSoporteDesc->headers->get('Cache-Control'));
        }

        // Docente ajeno (Docente B): 403 en recibo y soporte de Docente A
        $this->actingAs($this->userDocenteB)
            ->get(route('docente.cobros.recibo.ver', $pagoPdf))
            ->assertForbidden();
        $this->actingAs($this->userDocenteB)
            ->get(route('docente.cobros.recibo.descargar', $pagoPdf))
            ->assertForbidden();
        $this->actingAs($this->userDocenteB)
            ->get(route('docente.cobros.soporte.ver', $pagoPdf))
            ->assertForbidden();
        $this->actingAs($this->userDocenteB)
            ->get(route('docente.cobros.soporte.descargar', $pagoPdf))
            ->assertForbidden();
        $this->actingAs($this->userDocenteB)
            ->get(route('docente.cobros.soporte.ver', $pagoPng))
            ->assertForbidden();

        // Otro estudiante (estudiante2): 403 en recibo de estudiante1
        $this->actingAs($this->userEstudiante2)
            ->get(route('estudiante.cobros.recibo.ver', $pagoPdf))
            ->assertForbidden();
        $this->actingAs($this->userEstudiante2)
            ->get(route('estudiante.cobros.recibo.descargar', $pagoPdf))
            ->assertForbidden();
    }

    public function test_recordatorio_de_mora_y_filtros_en_memoria(): void
    {
        $service = app(CobrosService::class);
        $hoy = Carbon::now(CobrosService::ZONA_HORARIA);

        $service->alternarModuloActivo($this->docenteA, true);

        // Tarifa vencida hace 20 días para generar estado en_mora
        $tarifaVencida = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Vencida',
            'valor' => 300000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'fecha_limite' => $hoy->copy()->subDays(20)->toDateString(),
            'permitir_abonos' => true,
            'activa' => true,
        ]);

        // Tarifa futura de pago de contado que incluye matrícula para tener un registro al_dia
        $tarifaFutura = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Matrícula y Carné Contado',
            'valor' => 45000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'fecha_limite' => $hoy->copy()->addDays(20)->toDateString(),
            'permitir_abonos' => false,
            'activa' => true,
        ]);

        $cobroMoraEst1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaVencida->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $this->assertSame(CobroEstudiante::ESTADO_EN_MORA, $cobroMoraEst1->estado);

        $cobroPendienteEst2 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaFutura->id)
            ->where('estudiante_id', $this->estudiante2->id)
            ->firstOrFail();

        // Pagar cobro futuro de estudiante1 para tener un registro al_dia
        $service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $tarifaFutura->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 45000,
            'fecha_pago' => $hoy->toDateString(),
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $this->actingAs($this->userDocenteA);

        $componente = Livewire::test(CobrosPagos::class)
            ->call('recordarPago', $cobroMoraEst1->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('cobros_notificaciones', [
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $tarifaVencida->id,
            'tipo' => CobroNotificacion::TIPO_RECORDATORIO_MORA,
        ]);
        $this->assertNotNull($cobroMoraEst1->fresh()->ultimo_recordatorio_at);

        // Filtros en memoria (consolidado por estudiante: 1 fila por estudiante)
        $componente
            ->set('busqueda', 'Mateo')
            ->assertViewHas('totalFiltrados', 1)
            ->assertViewHas('cobrosPagina', function (array $items): bool {
                return count($items) === 1
                    && $items[0]['estudiante_id'] === $this->estudiante2->id
                    && (int) $items[0]['valor_neto'] === 345000
                    && (int) $items[0]['pagado'] === 0
                    && (int) $items[0]['saldo'] === 345000
                    && $items[0]['conceptos_label'] === 'Matrícula Vencida + Matrícula y Carné Contado';
            })
            ->set('filtroConcepto', (string) $tarifaFutura->id)
            ->assertViewHas('totalFiltrados', 1)
            ->assertViewHas('cobrosPagina', fn (array $items): bool => array_column($items, 'estudiante_id') === [$this->estudiante2->id] && (int) $items[0]['saldo'] === 45000)
            ->call('limpiarFiltros')
            ->assertSet('busqueda', '')
            ->assertSet('filtroConcepto', 'todos')
            ->assertSet('filtroEstado', 'todos')
            ->assertViewHas('totalFiltrados', 2)
            ->set('filtroEstado', CobroEstudiante::ESTADO_EN_MORA)
            ->assertViewHas('totalFiltrados', 2)
            ->set('filtroEstado', CobroEstudiante::ESTADO_AL_DIA)
            ->assertViewHas('totalFiltrados', 0)
            ->set('filtroEstado', CobroEstudiante::ESTADO_PENDIENTE)
            ->assertViewHas('totalFiltrados', 0)
            ->set('filtroConcepto', (string) $tarifaFutura->id)
            ->set('filtroEstado', CobroEstudiante::ESTADO_AL_DIA)
            ->assertViewHas('totalFiltrados', 1)
            ->set('filtroEstado', CobroEstudiante::ESTADO_PENDIENTE)
            ->assertViewHas('totalFiltrados', 1)
            ->assertViewHas('cobrosPagina', fn (array $items): bool => $items[0]['estudiante_id'] === $this->estudiante2->id && (int) $items[0]['cobro_principal_id'] === $cobroPendienteEst2->id);
    }

    public function test_deudores_consolida_estudiantes_sin_duplicar_con_mas_opciones_y_detalles_pago(): void
    {
        $service = app(CobrosService::class);
        $hoy = Carbon::now(CobrosService::ZONA_HORARIA);
        $service->alternarModuloActivo($this->docenteA, true);

        $tarifaMat = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula 2026',
            'valor' => 250000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'fecha_limite' => $hoy->copy()->subDays(15)->toDateString(),
            'permitir_abonos' => true,
            'activa' => true,
        ]);

        $tarifaOtro = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_OTRO,
            'nombre' => 'Carné Estudiantil',
            'valor' => 50000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'fecha_limite' => $hoy->copy()->subDays(15)->toDateString(),
            'permitir_abonos' => true,
            'activa' => true,
        ]);

        // Abonar $100.000 a Matrícula de estudiante1 -> sigue en mora por $150.000 + debe Carné $50.000
        $pagoEst1 = $service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $tarifaMat->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 100000,
            'fecha_pago' => $hoy->toDateString(),
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        // Pagar todo para estudiante2 -> Al Día (NO debe mostrar Recordar en Más opciones)
        $service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante2->id,
            'tarifa_cobro_id' => $tarifaMat->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 250000,
            'fecha_pago' => $hoy->toDateString(),
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);
        $service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante2->id,
            'tarifa_cobro_id' => $tarifaOtro->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 50000,
            'fecha_pago' => $hoy->toDateString(),
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $this->actingAs($this->userDocenteA);

        $comp = Livewire::test(CobrosPagos::class)
            ->assertViewHas('totalFiltrados', 2)
            ->assertSee('Valor')
            ->assertSee('Pagado')
            ->assertSee('Saldo')
            ->assertSee('Más opciones')
            ->assertSee('Matrícula 2026 + Carné Estudiantil')
            ->assertSee('$300.000')
            ->assertSee('$100.000')
            ->assertSee('$200.000')
            ->assertViewHas('cobrosPagina', function (array $items): bool {
                $porEst = collect($items)->keyBy('estudiante_id');

                return count($items) === 2
                    && $porEst[$this->estudiante1->id]['estado'] === CobroEstudiante::ESTADO_EN_MORA
                    && $porEst[$this->estudiante1->id]['cobro_mora_id'] !== null
                    && $porEst[$this->estudiante2->id]['estado'] === CobroEstudiante::ESTADO_AL_DIA
                    && $porEst[$this->estudiante2->id]['cobro_mora_id'] === null;
            });

        // Verificar en el HTML de la fila de estudiante2 (Al Día) que NO aparece "Recordar"
        $html = $comp->html();
        $filaEst2 = explode('</tr>', explode('wire:key="deudor-fila-'.$this->estudiante2->id.'"', $html, 2)[1], 2)[0];
        $this->assertStringNotContainsString('Recordar', $filaEst2);
        $this->assertStringContainsString('Detalles de pago', $filaEst2);

        $filaEst1 = explode('</tr>', explode('wire:key="deudor-fila-'.$this->estudiante1->id.'"', $html, 2)[1], 2)[0];
        $this->assertStringContainsString('Recordar', $filaEst1);
        $this->assertStringContainsString('Pagar', $filaEst1);
        $this->assertStringContainsString('Detalles de pago', $filaEst1);

        // Abrir modal Detalles de pago para estudiante1
        $comp->call('abrirModalDetallesPago', $this->estudiante1->id)
            ->assertSet('modalDetallesPagoAbierto', true)
            ->assertSee('Detalles de pago — '.$this->userEstudiante1->name)
            ->assertSee($pagoEst1->numero_recibo)
            ->assertSee('Ver recibo')
            ->assertSee('Matrícula 2026')
            ->assertSee('Carné Estudiantil');
    }

    public function test_notificaciones_cobros_estudiante_toasts_lectura_y_aislamiento(): void
    {
        $service = app(CobrosService::class);
        $hoy = Carbon::now(CobrosService::ZONA_HORARIA);

        $service->alternarModuloActivo($this->docenteA, true);

        $tarifa = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Alertas',
            'valor' => 120000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'fecha_limite' => $hoy->copy()->subDays(10)->toDateString(),
            'activa' => true,
        ]);

        $pago = $service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $tarifa->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 120000,
            'fecha_pago' => $hoy->toDateString(),
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $notifDescuento = CobroNotificacion::query()->create([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante1->id,
            'tipo' => CobroNotificacion::TIPO_DESCUENTO,
            'titulo' => 'Descuento disponible: 15%',
            'mensaje' => 'Aprovecha el descuento vigente en matrícula.',
            'tarifa_cobro_id' => $tarifa->id,
        ]);

        $notifMora = CobroNotificacion::query()->create([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante1->id,
            'tipo' => CobroNotificacion::TIPO_RECORDATORIO_MORA,
            'titulo' => 'Recordatorio de mora pendiente',
            'mensaje' => 'Tienes una cuota vencida pendiente de pago.',
            'tarifa_cobro_id' => $tarifa->id,
        ]);

        $notifRecibo = CobroNotificacion::query()->create([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante1->id,
            'tipo' => CobroNotificacion::TIPO_RECIBO_PAGO,
            'titulo' => 'Comprobante de pago emitido',
            'mensaje' => 'Se registró tu pago correctamente.',
            'tarifa_cobro_id' => $tarifa->id,
            'pago_cobro_id' => $pago->id,
        ]);

        // Otro estudiante NO debe ver las notificaciones de estudiante1
        $this->actingAs($this->userEstudiante2);
        Livewire::test(NotificacionesCobros::class)
            ->assertSet('toasts', [])
            ->assertDontSee('Descuento disponible: 15%')
            ->assertDontSee('Recordatorio de mora pendiente')
            ->assertDontSee('Comprobante de pago emitido');

        // Estudiante1 ve los 3 toasts
        $this->actingAs($this->userEstudiante1);
        $toastComp = Livewire::test(NotificacionesCobros::class)
            ->assertSee('Descuento disponible: 15%')
            ->assertSee('Recordatorio de mora pendiente')
            ->assertSee('Comprobante de pago emitido')
            ->assertSee('Descuento')
            ->assertSee('Recordatorio de pago')
            ->assertSee('Comprobante')
            ->assertSee('Ver recibo');

        $this->assertCount(3, $toastComp->get('toasts'));

        // marcarLeida persiste leida_at y mostrada_toast_at y quita el toast
        $toastComp
            ->call('marcarLeida', $notifDescuento->id)
            ->assertDontSee('Descuento disponible: 15%');

        $notifDescuento->refresh();
        $this->assertNotNull($notifDescuento->leida_at);
        $this->assertNotNull($notifDescuento->mostrada_toast_at);
        $this->assertCount(2, $toastComp->get('toasts'));

        // cerrarToast persiste mostrada_toast_at sin marcar leida_at y quita el toast
        $toastComp
            ->call('cerrarToast', $notifMora->id)
            ->assertDontSee('Recordatorio de mora pendiente');

        $notifMora->refresh();
        $this->assertNotNull($notifMora->mostrada_toast_at);
        $this->assertNull($notifMora->leida_at);
        $this->assertCount(1, $toastComp->get('toasts'));

        // Al volver a montar, solo queda el recibo sin cerrar ni leer
        Livewire::test(NotificacionesCobros::class)
            ->assertSee('Comprobante de pago emitido')
            ->assertDontSee('Descuento disponible: 15%')
            ->assertDontSee('Recordatorio de mora pendiente')
            ->call('marcarLeida', $notifRecibo->id)
            ->assertSet('toasts', []);

        $this->assertNotNull($notifRecibo->fresh()->leida_at);
    }

    public function test_tabla_deudores_muestra_solo_carrera_sin_grupos_ni_codigo(): void
    {
        $this->estudiante1->update(['carrera' => 'Ingeniería de Sistemas']);
        $this->estudiante2->update(['carrera' => null]);

        $service = app(CobrosService::class);
        $service->alternarModuloActivo($this->docenteA, true);

        $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Única',
            'valor' => 250000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'permitir_abonos' => true,
            'activa' => true,
        ]);

        $codigoEst1 = 'EST-'.str_pad((string) $this->estudiante1->id, 4, '0', STR_PAD_LEFT);
        $grupoA1Texto = $this->grupoA1->materia->nombre.' — Semestre '.$this->grupoA1->semestre.' — '.$this->grupoA1->anio;

        $this->actingAs($this->userDocenteA);

        $componente = Livewire::test(CobrosPagos::class)
            ->assertSee('table-fixed', false)
            ->assertSee('Ingeniería de Sistemas')
            ->assertSee('Carrera sin asignar');

        // Confirmar que la celda de estudiante dentro de tbody no concatena el código ni el nombre completo del grupo
        $html = $componente->html();
        $this->assertStringContainsString('<tbody', $html);
        $tbodyHtml = explode('</tbody>', explode('<tbody', $html, 2)[1], 2)[0];
        $this->assertStringNotContainsString($codigoEst1, $tbodyHtml);
        $this->assertStringNotContainsString($grupoA1Texto, $tbodyHtml);
    }

    public function test_buscador_sin_lista_inicial_matricula_distribucion_mensualidades_y_correo(): void
    {
        Mail::fake();

        $this->estudiante1->update(['carrera' => 'Ingeniería de Sistemas']);
        $this->estudiante2->update(['carrera' => 'Contaduría Pública']);

        $service = app(CobrosService::class);
        $service->alternarModuloActivo($this->docenteA, true);

        $tarifaMatricula = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Semestre 1',
            'valor' => 75000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'permitir_abonos' => true,
            'abono_minimo' => 15000,
            'activa' => true,
        ]);

        $tarifaMensualidad = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad 2026',
            'valor' => 100000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 3,
            'activa' => true,
        ]);

        $cobroMatriculaEst1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMatricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $codigoEst1 = 'EST-'.str_pad((string) $this->estudiante1->id, 4, '0', STR_PAD_LEFT);
        $periodoGrupoA1 = 'Semestre '.$this->grupoA1->semestre.' · '.$this->grupoA1->anio;

        $this->actingAs($this->userDocenteA);

        $comp = Livewire::test(CobrosPagos::class)
            ->call('abrirModalPago')
            ->assertSet('modalPagoAbierto', true)
            ->assertSet('pagoBuscarEstudiante', '')
            // Sin texto de búsqueda NO se despliega la lista de estudiantes dentro del modal
            ->assertViewHas('estudiantesFiltradosPago', []);

        $modalHtmlVacio = explode('</form>', explode('id="modal-pago-titulo"', $comp->html(), 2)[1], 2)[0];
        $this->assertStringNotContainsString('seleccionarEstudiantePago(', $modalHtmlVacio);

        $comp
            // Al buscar aparece con código EST-0001, carrera y semestre/año
            ->set('pagoBuscarEstudiante', 'Ingeniería')
            ->assertSee($codigoEst1)
            ->assertSee('Ingeniería de Sistemas')
            ->assertSee($periodoGrupoA1)
            // Seleccionar estudiante y matrícula
            ->call('seleccionarEstudiantePago', $this->estudiante1->id)
            ->set('pagoConceptoKey', 'cobro:'.$cobroMatriculaEst1->id)
            // Tarjeta Pago total muestra valor / mín
            ->assertSee('$75.000')
            ->assertSee('/ mín $15.000')
            // Al elegir Abono parcial se precarga el mínimo y aparece el switch de distribución
            ->call('seleccionarTipoPago', PagoCobro::TIPO_ABONO)
            ->assertSet('pagoMonto', '15000')
            ->assertSet('distribuirSaldoMensualidades', false)
            ->assertSee('Distribuir saldo restante en mensualidades')
            // Activar switch y confirmar pago con envío de recibo por correo
            ->call('alternarDistribuirSaldoMensualidades')
            ->assertSet('distribuirSaldoMensualidades', true)
            ->set('pagoEnviarRecibo', true)
            ->call('confirmarPago')
            ->assertHasNoErrors();

        $this->assertNotNull($comp->get('reciboEmitidoId'));

        $cobroMatriculaEst1->refresh();
        $this->assertSame(CobroEstudiante::ESTADO_AL_DIA, $cobroMatriculaEst1->estado);
        $this->assertSame(0, $cobroMatriculaEst1->saldo);

        $saldosMensualidades = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->pluck('saldo')
            ->all();
        // $60.000 / 3 = +$20.000 en cada mensualidad
        $this->assertSame([120000, 120000, 120000], $saldosMensualidades);

        $emailEst1 = (string) $this->userEstudiante1->email;
        Mail::assertSent(ReciboPagoMail::class, static function (ReciboPagoMail $mail) use ($emailEst1): bool {
            return $mail->hasTo($emailEst1) && count($mail->attachments()) === 1;
        });

        // Al abrir pago del mes siguiente para estudiante1, aparece automáticamente el desglose de cuota de matrícula
        $cuotaMes1Est1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->firstOrFail();

        Livewire::test(CobrosPagos::class)
            ->call('abrirModalPago', $this->estudiante1->id, $cuotaMes1Est1->id)
            ->assertSee('Cuota automática de matrícula incluida')
            ->assertSee('$20.000')
            ->assertSet('pagoMonto', '120000');

        // Estudiante sin matricular (estudiante2): agregarlo a grupoA1 y sincronizar mensualidad
        $this->grupoA1->estudiantes()->attach($this->estudiante2->id);
        $service->sincronizarCobrosParaTarifa($this->docenteA, $tarifaMensualidad);

        $cuotaMes1Est2 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMensualidad->id)
            ->where('estudiante_id', $this->estudiante2->id)
            ->orderBy('numero_cuota')
            ->firstOrFail();

        $pagosAntes = PagoCobro::query()->count();

        $compMensualidadBloqueada = Livewire::test(CobrosPagos::class)
            ->call('abrirModalPago', $this->estudiante2->id, $cuotaMes1Est2->id)
            ->assertSee('Matrícula previa requerida')
            ->assertSee('Este estudiante debe matricularse antes de realizar pagos.')
            ->assertSee('wire:key="btn-confirmar-pago-bloqueado"', false)
            ->assertDontSee('wire:key="btn-confirmar-pago-activo"', false)
            ->call('confirmarPago')
            ->assertHasErrors(['pagoConceptoKey']);

        $this->assertMatchesRegularExpression(
            '/wire:key="btn-confirmar-pago-bloqueado"[^>]*disabled/',
            $compMensualidadBloqueada->html()
        );
        $this->assertSame($pagosAntes, PagoCobro::query()->count());

        // También se bloquea cualquier otro concepto (Diplomado / Pago de contado simple) sin matrícula previa
        $tarifaDiplomado = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_DIPLOMADO,
            'nombre' => 'Diplomado Python',
            'valor' => 300000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'pago_a_cuotas' => false,
            'activa' => true,
        ]);

        $tarifaContadoSimple = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Semestre 1 - Pago de Contado',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ]);

        $cobroMatriculaEst2 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMatricula->id)
            ->where('estudiante_id', $this->estudiante2->id)
            ->firstOrFail();

        $compDipBloqueado = Livewire::test(CobrosPagos::class)
            ->call('abrirModalPago', $this->estudiante2->id)
            ->set('pagoConceptoKey', 'tarifa:'.$tarifaDiplomado->id)
            ->assertSee('Matrícula previa requerida')
            ->assertSee('Este estudiante debe matricularse antes de realizar pagos.')
            ->assertSee('wire:key="btn-confirmar-pago-bloqueado"', false)
            ->assertDontSee('wire:key="btn-confirmar-pago-activo"', false)
            ->call('confirmarPago')
            ->assertHasErrors(['pagoConceptoKey']);

        $this->assertMatchesRegularExpression(
            '/wire:key="btn-confirmar-pago-bloqueado"[^>]*disabled/',
            $compDipBloqueado->html()
        );
        $this->assertSame($pagosAntes, PagoCobro::query()->count());

        $compContadoBloqueado = Livewire::test(CobrosPagos::class)
            ->call('abrirModalPago', $this->estudiante2->id)
            ->set('pagoConceptoKey', 'tarifa:'.$tarifaContadoSimple->id)
            ->assertSee('Matrícula previa requerida')
            ->assertSee('Este estudiante debe matricularse antes de realizar pagos.')
            ->assertSee('wire:key="btn-confirmar-pago-bloqueado"', false)
            ->assertDontSee('wire:key="btn-confirmar-pago-activo"', false)
            ->call('confirmarPago')
            ->assertHasErrors(['pagoConceptoKey']);

        $this->assertMatchesRegularExpression(
            '/wire:key="btn-confirmar-pago-bloqueado"[^>]*disabled/',
            $compContadoBloqueado->html()
        );
        $this->assertSame($pagosAntes, PagoCobro::query()->count());

        // Al cambiar a la matrícula del estudiante, desaparece la alerta y se habilita el botón
        $compContadoBloqueado
            ->set('pagoConceptoKey', 'cobro:'.$cobroMatriculaEst2->id)
            ->assertDontSee('wire:key="alerta-matricula-requerida"', false)
            ->assertDontSee('wire:key="btn-confirmar-pago-bloqueado"', false)
            ->assertSee('wire:key="btn-confirmar-pago-activo"', false);
    }

    public function test_modal_pago_muestra_cuota_matricula_en_mensualidad_opcional(): void
    {
        $service = app(CobrosService::class);
        $service->alternarModuloActivo($this->docenteA, true);

        $tarifaMatricula = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula 2026 - semestre 2',
            'valor' => 75000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'permitir_abonos' => true,
            'abono_minimo' => 15000,
            'activa' => true,
        ]);

        $tarifaMensualidadOpcional = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad - Semestre 1',
            'valor' => 125000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 4,
            'activa' => true,
        ]);

        $cobroMatricula = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMatricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 15000,
            'fecha_pago' => Carbon::now(CobrosService::ZONA_HORARIA)->toDateString(),
            'metodo_pago' => PagoCobro::METODO_NEQUI_DAVIPLATA,
            'distribuir_saldo_mensualidades' => true,
            'enviar_recibo' => false,
        ]);

        $this->actingAs($this->userDocenteA);

        Livewire::test(CobrosPagos::class)
            ->call('abrirModalPago', $this->estudiante1->id)
            ->set('pagoConceptoKey', 'tarifa:'.$tarifaMensualidadOpcional->id)
            ->assertSet('pagoMonto', '140000')
            ->assertSee('$140.000')
            ->assertSee('Cuota automática de matrícula incluida: +$15.000 COP')
            ->assertSee('Mensualidad base')
            ->assertSee('$125.000')
            ->call('confirmarPago')
            ->assertHasNoErrors();

        $cuotasCreadas = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMensualidadOpcional->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->get();

        $this->assertCount(4, $cuotasCreadas);
        $this->assertSame(CobroEstudiante::ESTADO_AL_DIA, $cuotasCreadas[0]->estado);
        $this->assertSame(140000, (int) $cuotasCreadas[0]->pagado);
        $this->assertSame([0, 140000, 140000, 140000], $cuotasCreadas->pluck('saldo')->all());
        $this->assertSame([15000, 15000, 15000, 15000], $cuotasCreadas->pluck('cuota_matricula_incluida')->all());

        $cobroMatricula->refresh();
        $this->assertSame(CobroEstudiante::ESTADO_AL_DIA, $cobroMatricula->estado);
        $this->assertSame(0, (int) $cobroMatricula->saldo);
        $this->assertSame(0, (int) $cobroMatricula->saldo_matricula_pendiente_distribuir);
    }

    public function test_mensualidad_usa_lista_concepto_base_y_multiples_descuentos_en_tarjetas(): void
    {
        $service = app(CobrosService::class);
        $hoy = Carbon::now(CobrosService::ZONA_HORARIA);
        $service->alternarModuloActivo($this->docenteA, true);

        $semestre = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Semestre 2026 Base',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ]);

        $this->actingAs($this->userDocenteA);

        // 1. En Modal Configurar Tarifa / Concepto -> Mensualidad usa <select id="tarifa-origen">, no id="tarifa-valor"
        Livewire::test(CobrosPagos::class)
            ->call('abrirModalTarifa')
            ->assertSet('tarifaTipo', TarifaCobro::TIPO_MENSUALIDAD)
            ->assertSeeHtml('id="tarifa-origen"')
            ->assertDontSeeHtml('id="tarifa-valor"')
            ->set('tarifaNombre', 'Mensualidad Semestre 2026')
            ->set('tarifaOrigenId', (string) $semestre->id)
            ->set('tarifaNumeroCuotas', '4')
            ->assertSet('tarifaValor', '125000')
            ->assertSee('$125.000 COP / mes')
            ->call('guardarTarifa')
            ->assertHasNoErrors();

        $mensualidad = TarifaCobro::query()->where('nombre', 'Mensualidad Semestre 2026')->firstOrFail();
        $this->assertSame($semestre->id, (int) $mensualidad->tarifa_origen_id);
        $this->assertSame(125000, (int) $mensualidad->valor);

        // 2. Múltiples descuentos vigentes sobre el mismo concepto (Matrícula)
        $matricula = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Descuentos',
            'valor' => 200000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => true,
        ]);

        $compDesc = Livewire::test(CobrosPagos::class)
            ->call('abrirModalDescuentos', $matricula->id)
            ->set('descNombre', 'Descuento 10%')
            ->set('descTipoValor', DescuentoCobro::TIPO_PORCENTAJE)
            ->set('descValor', '10')
            ->set('descFechaInicio', $hoy->copy()->subDay()->toDateString())
            ->set('descFechaFin', $hoy->copy()->addDays(15)->toDateString())
            ->call('guardarDescuento')
            ->assertHasNoErrors()
            ->set('descTarifaId', (string) $matricula->id)
            ->set('descNombre', 'Bono Fijo 50k')
            ->set('descTipoValor', DescuentoCobro::TIPO_MONTO_FIJO)
            ->set('descValor', '50000')
            ->set('descFechaInicio', $hoy->copy()->subDay()->toDateString())
            ->set('descFechaFin', $hoy->copy()->addDays(15)->toDateString())
            ->call('guardarDescuento')
            ->assertHasNoErrors();

        $this->assertCount(2, $compDesc->get('descuentos'));
        $tarifaMatEstado = collect($compDesc->get('tarifas'))->firstWhere('id', $matricula->id);
        $this->assertIsArray($tarifaMatEstado['descuento_vigente']);

        $desc1 = DescuentoCobro::query()->where('nombre', 'Descuento 10%')->firstOrFail();
        $desc2 = DescuentoCobro::query()->where('nombre', 'Bono Fijo 50k')->firstOrFail();

        // Desactivar y eliminar también actualizan $descuentos y descuento_vigente en $tarifas
        $compDesc->call('alternarDescuentoActivo', $desc2->id)->assertHasNoErrors();
        $this->assertFalse((bool) $desc2->fresh()->activo);
        $compDesc->call('alternarDescuentoActivo', $desc2->id)->assertHasNoErrors();
        $this->assertTrue((bool) $desc2->fresh()->activo);

        $cobroMat = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $matricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        // En Registrar Pago Manual: aparecen ambas tarjetas con scroll horizontal, ninguno forzado al inicio
        $compPago = Livewire::test(CobrosPagos::class)
            ->call('abrirModalPago', $this->estudiante1->id, $cobroMat->id)
            ->assertSee('Descuentos disponibles (2)')
            ->assertSeeHtml('overflow-x-auto')
            ->assertSee('wire:key="desc-pago-card-'.$desc1->id.'"', false)
            ->assertSee('wire:key="desc-pago-card-'.$desc2->id.'"', false)
            ->assertSet('aplicarDescuento', false)
            ->assertSet('pagoMonto', '200000')
            // Activar el segundo descuento (Bono Fijo 50k -> $150.000)
            ->call('alternarDescuentoPago', $desc2->id)
            ->assertSet('aplicarDescuento', true)
            ->assertSet('pagoMonto', '150000')
            // Cambiar al primero (Descuento 10% -> $180.000)
            ->call('alternarDescuentoPago', $desc1->id)
            ->assertSet('aplicarDescuento', true)
            ->assertSet('pagoMonto', '180000')
            // Desactivar el primero -> vuelve a $200.000
            ->call('alternarDescuentoPago', $desc1->id)
            ->assertSet('aplicarDescuento', false)
            ->assertSet('pagoMonto', '200000')
            // Volver a activar el segundo y confirmar pago -> aplica $50.000
            ->call('alternarDescuentoPago', $desc2->id)
            ->call('confirmarPago')
            ->assertHasNoErrors();

        $pago = PagoCobro::query()->where('cobro_estudiante_id', $cobroMat->id)->firstOrFail();
        $this->assertSame($desc2->id, (int) $pago->descuento_cobro_id);
        $this->assertSame(50000, (int) $pago->descuento_aplicado_monto);
        $this->assertSame(150000, (int) $pago->monto);
        $this->assertNotNull($compPago->get('reciboEmitidoId'));
    }

    public function test_becas_por_estudiante_y_primera_cuota_en_modal_pago(): void
    {
        $service = app(CobrosService::class);
        $hoy = Carbon::now(CobrosService::ZONA_HORARIA);
        $service->alternarModuloActivo($this->docenteA, true);

        $matricula = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Beca',
            'valor' => 75000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $contado = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado Base Beca',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Beca',
            'tarifa_origen_id' => $contado->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 4,
            'activa' => true,
        ]);

        $cobroMat = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $matricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMat->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 75000,
            'fecha_pago' => $hoy->toDateString(),
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $this->actingAs($this->userDocenteA);

        // Crear una beca para estudiante1 desde la pestaña "Becas"
        Livewire::test(CobrosPagos::class)
            ->call('abrirModalDescuentos', null, 'becas')
            ->assertSet('modalDescuentosTab', 'becas')
            ->assertSee('Descuentos y Becas')
            ->set('descEstudianteId', (string) $this->estudiante1->id)
            ->set('descNombre', 'Beca Talento 50%')
            ->set('descTarifaId', (string) $mensualidad->id)
            ->set('descTipoValor', DescuentoCobro::TIPO_PORCENTAJE)
            ->set('descValor', '50')
            ->set('descFechaInicio', $hoy->copy()->subDay()->toDateString())
            ->set('descFechaFin', $hoy->copy()->addDays(20)->toDateString())
            ->call('guardarDescuento')
            ->assertHasNoErrors();

        $beca = DescuentoCobro::query()->where('nombre', 'Beca Talento 50%')->firstOrFail();
        $this->assertTrue((bool) $beca->es_beca);
        $this->assertSame($this->estudiante1->id, (int) $beca->estudiante_id);

        $cuota1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->where('numero_cuota', 1)
            ->firstOrFail();

        // En Registrar Pago: solo aparece Cuota 1/4, la beca aparece debajo de Estado de matrícula con switch activo
        $comp = Livewire::test(CobrosPagos::class)
            ->call('abrirModalPago', $this->estudiante1->id, $cuota1->id)
            ->assertSee('Cuota 1/4')
            ->assertDontSee('Cuota 2/4')
            ->assertDontSee('Cuota 3/4')
            ->assertDontSee('Cuota 4/4')
            ->assertSee('Becas del estudiante (1)')
            ->assertSee('Beca Talento 50%')
            ->assertSee($hoy->copy()->subDay()->format('d/m/Y'))
            ->assertSee($hoy->copy()->addDays(20)->format('d/m/Y'))
            ->assertSet('aplicarBeca', true)
            ->assertSet('pagoMonto', '62500')
            // Desactivar la beca -> vuelve a $125.000
            ->call('alternarBecaPago', $beca->id)
            ->assertSet('aplicarBeca', false)
            ->assertSet('pagoMonto', '125000')
            // Reactivar la beca y pagar -> aplica descuento de $62.500
            ->call('alternarBecaPago', $beca->id)
            ->assertSet('aplicarBeca', true)
            ->assertSet('pagoMonto', '62500')
            ->call('confirmarPago')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('pagos_cobro', [
            'cobro_estudiante_id' => $cuota1->id,
            'descuento_cobro_id' => $beca->id,
            'beca_cobro_id' => $beca->id,
            'beca_aplicada_monto' => 62500,
            'descuento_aplicado_monto' => 62500,
            'monto' => 62500,
        ]);

        // Ahora al abrir Registrar Pago para el mismo estudiante en el selector aparece SOLO Cuota 2/4 (no Cuota 1/4 ni 3/4)
        $comp
            ->call('cerrarModalRecibo')
            ->call('abrirModalPago', $this->estudiante1->id);

        $htmlDespues = $comp->html();
        $this->assertMatchesRegularExpression('/<select[^>]*id="pago-concepto"[^>]*>.*?<\/select>/s', $htmlDespues);
        preg_match('/<select[^>]*id="pago-concepto"[^>]*>(.*?)<\/select>/s', $htmlDespues, $matches);
        $selectHtml = $matches[1] ?? '';

        $this->assertStringContainsString('Cuota 2/4', $selectHtml);
        $this->assertStringNotContainsString('Cuota 1/4', $selectHtml);
        $this->assertStringNotContainsString('Cuota 3/4', $selectHtml);
        $this->assertStringNotContainsString('Cuota 4/4', $selectHtml);
    }

    public function test_buscador_becas_fechas_inicio_fin_y_switch_financiar_a_meses(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $service = app(CobrosService::class);
        $service->alternarModuloActivo($this->docenteA, true);

        $this->actingAs($this->userDocenteA);

        // 1. Configurar Matrícula y Contado con fecha de inicio futura y fin
        $comp = Livewire::test(CobrosPagos::class)
            ->call('abrirModalTarifa')
            ->call('seleccionarTipoTarifa', TarifaCobro::TIPO_MATRICULA)
            ->assertSeeHtml('id="tarifa-fecha-inicio"')
            ->assertSeeHtml('id="tarifa-fecha-limite"')
            ->set('tarifaNombre', 'Matrícula 2027')
            ->set('tarifaValor', '75000')
            ->set('tarifaFechaInicioPagos', '2027-02-01')
            ->set('tarifaFechaLimite', '2027-06-30')
            ->set('tarifaAlcance', TarifaCobro::ALCANCE_GRUPO_ESPECIFICO)
            ->set('tarifaGrupoId', (string) $this->grupoA1->id)
            ->call('guardarTarifa')
            ->assertHasNoErrors();

        $contado = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado 2027',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'fecha_inicio_pagos' => '2027-02-01',
            'fecha_limite' => '2027-06-30',
            'activa' => true,
        ]);

        // 2. En Mensualidad no se muestran inputs de fecha inicio/fin y se hereda fecha del concepto base
        Livewire::test(CobrosPagos::class)
            ->call('abrirModalTarifa')
            ->assertDontSeeHtml('id="tarifa-fecha-inicio"')
            ->assertDontSeeHtml('id="tarifa-fecha-limite"')
            ->set('tarifaNombre', 'Mensualidad 2027')
            ->set('tarifaOrigenId', (string) $contado->id)
            ->set('tarifaNumeroCuotas', '4')
            ->set('tarifaAlcance', TarifaCobro::ALCANCE_GRUPO_ESPECIFICO)
            ->set('tarifaGrupoId', (string) $this->grupoA1->id)
            ->assertSee('01/02/2027')
            ->call('guardarTarifa')
            ->assertHasNoErrors();

        // 3. Buscador de estudiantes en pestaña Becas (sin lista inicial)
        $codigoEst1 = 'EST-'.str_pad((string) $this->estudiante1->id, 4, '0', STR_PAD_LEFT);
        Livewire::test(CobrosPagos::class)
            ->call('abrirModalDescuentos', null, 'becas')
            ->assertSeeHtml('id="beca-buscar-estudiante"')
            ->assertDontSeeHtml('id="beca-estudiante"')
            ->assertViewHas('estudiantesFiltradosBeca', [])
            ->set('descBuscarEstudiante', $codigoEst1)
            ->assertSee($codigoEst1)
            ->call('seleccionarEstudianteBeca', $this->estudiante1->id)
            ->assertSet('descEstudianteId', (string) $this->estudiante1->id);

        // 4. En Registrar Pago: se ven los 3 conceptos (Matrícula, Contado, Cuota 1/4 Mensualidad) + switch Financiar a meses
        $compPago = Livewire::test(CobrosPagos::class)
            ->call('abrirModalPago', $this->estudiante1->id)
            ->assertSee('Financiar a meses')
            ->assertSee('aria-label="Financiar a meses"', false)
            ->assertSet('financiarAMesesPago', false)
            ->call('alternarFinanciarAMesesEstudiante')
            ->assertSet('financiarAMesesPago', true);

        $this->assertTrue($service->obtenerFinanciarAMesesEstudiante($this->docenteA->id, $this->estudiante1->id));

        preg_match('/<select[^>]*id="pago-concepto"[^>]*>(.*?)<\/select>/s', $compPago->html(), $matches);
        $selectHtml = $matches[1] ?? '';
        $this->assertStringContainsString('Matrícula 2027', $selectHtml);
        $this->assertStringContainsString('Contado 2027', $selectHtml);
        $this->assertStringContainsString('Cuota 1/4', $selectHtml);
        $this->assertStringNotContainsString('Cuota 2/4', $selectHtml);

        // 5. En tabla Estado de Cuenta y Control de Deudores se muestra estado "En espera"
        $compPago
            ->call('cerrarModalPago')
            ->assertSee('En espera');
    }

    public function test_modal_pago_muestra_contado_mas_matricula_y_permite_pagar_matricula_distribuida(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $service = app(CobrosService::class);
        $service->alternarModuloActivo($this->docenteA, true);

        $matricula = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula UI',
            'valor' => 75000,
            'abono_minimo' => 15000,
            'permitir_abonos' => true,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $contado = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado UI',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad UI',
            'tarifa_origen_id' => $contado->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 4,
            'activa' => true,
        ]);

        $cobroMatricula = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $matricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $cobroContado = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $contado->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 15000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'distribuir_saldo_mensualidades' => true,
            'enviar_recibo' => false,
        ]);

        $this->actingAs($this->userDocenteA);

        $comp = Livewire::test(CobrosPagos::class)
            ->call('abrirModalPago', $this->estudiante1->id);

        preg_match('/<select[^>]*id="pago-concepto"[^>]*>(.*?)<\/select>/s', $comp->html(), $matches);
        $selectHtml = $matches[1] ?? '';

        $this->assertStringContainsString('Contado UI', $selectHtml);
        $this->assertStringContainsString('$560.000', $selectHtml);
        $this->assertStringContainsString('+$60.000 matrícula', $selectHtml);
        $this->assertStringContainsString('Cuota 1/4', $selectHtml);
        $this->assertStringContainsString('$140.000', $selectHtml);
        $this->assertStringContainsString('Matrícula UI (saldo distribuido)', $selectHtml);
        $this->assertStringContainsString('$60.000', $selectHtml);

        // Seleccionar Contado muestra el desglose y precarga 560000
        $comp
            ->set('pagoConceptoKey', 'cobro:'.$cobroContado->id)
            ->assertSee('Saldo de matrícula incluido: +$60.000 COP')
            ->assertSet('pagoMonto', '560000');

        // Seleccionar Matrícula distribuida precarga 60000, oculta switch de distribución y al pagar reduce Contado y cuotas
        $comp
            ->set('pagoConceptoKey', 'cobro:'.$cobroMatricula->id)
            ->assertSet('pagoMonto', '60000')
            ->assertDontSee('Distribuir saldo restante en mensualidades')
            ->assertSee('Matrícula con saldo distribuido')
            ->call('confirmarPago')
            ->assertHasNoErrors();

        $cobroContado->refresh();
        $this->assertSame(500000, (int) $cobroContado->saldo);
        $this->assertSame(0, (int) $cobroContado->cuota_matricula_incluida);

        $saldosCuotas = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->pluck('saldo')
            ->all();
        $this->assertSame([125000, 125000, 125000, 125000], $saldosCuotas);
    }

    public function test_beca_sobre_contado_aparece_activa_con_switch_en_pagos_mensuales(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $service = app(CobrosService::class);
        $service->alternarModuloActivo($this->docenteA, true);

        $matricula = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Beca UI',
            'valor' => 75000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $contado = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado Beca UI',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Beca UI',
            'tarifa_origen_id' => $contado->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 4,
            'activa' => true,
        ]);

        $cobroMat = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $matricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMat->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 75000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $beca = $service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $contado->id,
            'es_beca' => true,
            'estudiante_id' => $this->estudiante1->id,
            'nombre' => 'Beca 10% Semestre UI',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 10,
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2027-12-01',
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        $cuota1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->where('numero_cuota', 1)
            ->firstOrFail();

        $this->actingAs($this->userDocenteA);

        $comp = Livewire::test(CobrosPagos::class)
            ->call('abrirModalPago', $this->estudiante1->id, $cuota1->id)
            ->assertSee('Becas del estudiante (1)')
            ->assertSee('Beca 10% Semestre UI')
            ->assertSee('Aplicada sobre mensualidad')
            ->assertSee('Beca aplicada')
            ->assertSee('(Beca activa)')
            ->assertSet('aplicarBeca', true)
            ->assertSet('pagoMonto', '112500')
            // Apagar el switch -> vuelve a $125.000
            ->call('alternarBecaPago', $beca->id)
            ->assertSet('aplicarBeca', false)
            ->assertSet('pagoMonto', '125000')
            // Volver a activar -> $112.500 y confirmar
            ->call('alternarBecaPago', $beca->id)
            ->assertSet('aplicarBeca', true)
            ->assertSet('pagoMonto', '112500')
            ->call('confirmarPago')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('pagos_cobro', [
            'cobro_estudiante_id' => $cuota1->id,
            'descuento_cobro_id' => $beca->id,
            'beca_cobro_id' => $beca->id,
            'beca_aplicada_monto' => 12500,
            'descuento_aplicado_monto' => 12500,
            'monto' => 112500,
        ]);
    }

    public function test_modal_pago_permite_activar_beca_y_descuento_al_mismo_tiempo(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $service = app(CobrosService::class);
        $service->alternarModuloActivo($this->docenteA, true);

        $matricula = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Dual',
            'valor' => 75000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $contado = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado Dual',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Dual',
            'tarifa_origen_id' => $contado->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 4,
            'activa' => true,
        ]);

        $cobroMat = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $matricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMat->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 75000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $beca = $service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $contado->id,
            'es_beca' => true,
            'estudiante_id' => $this->estudiante1->id,
            'nombre' => 'Beca Dual 10%',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 10,
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2027-12-01',
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        $descuento = $service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $mensualidad->id,
            'nombre' => 'Descuento Pronto Pago 10%',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 10,
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2027-12-01',
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        $cuota1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->where('numero_cuota', 1)
            ->firstOrFail();

        $this->actingAs($this->userDocenteA);

        Livewire::test(CobrosPagos::class)
            ->call('abrirModalPago', $this->estudiante1->id, $cuota1->id)
            ->assertSet('aplicarBeca', true)
            ->assertSet('aplicarDescuento', true)
            ->assertSet('pagoMonto', '100000')
            ->assertSee('Beca aplicada')
            ->assertSee('Descuento aplicado')
            ->assertSee('Incluye beca de -$12.500')
            ->assertSee('Incluye descuento de -$12.500')
            // Apagar solo el descuento: la beca sigue activa ($112.500)
            ->call('alternarDescuentoPago', $descuento->id)
            ->assertSet('aplicarDescuento', false)
            ->assertSet('aplicarBeca', true)
            ->assertSet('pagoMonto', '112500')
            // Reactivar descuento y apagar solo la beca: el descuento sigue activo ($112.500)
            ->call('alternarDescuentoPago', $descuento->id)
            ->assertSet('aplicarDescuento', true)
            ->assertSet('pagoMonto', '100000')
            ->call('alternarBecaPago', $beca->id)
            ->assertSet('aplicarBeca', false)
            ->assertSet('aplicarDescuento', true)
            ->assertSet('pagoMonto', '112500')
            // Volver a encender beca y confirmar ambos juntos ($100.000)
            ->call('alternarBecaPago', $beca->id)
            ->assertSet('aplicarBeca', true)
            ->assertSet('aplicarDescuento', true)
            ->assertSet('pagoMonto', '100000')
            ->call('confirmarPago')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('pagos_cobro', [
            'cobro_estudiante_id' => $cuota1->id,
            'descuento_cobro_id' => $descuento->id,
            'beca_cobro_id' => $beca->id,
            'beca_aplicada_monto' => 12500,
            'descuento_aplicado_monto' => 25000,
            'monto' => 100000,
        ]);
    }

    public function test_modal_tarifa_muestra_solo_ciclos_activos_precarga_fechas_y_switch_mes_siguiente(): void
    {
        $service = app(CobrosService::class);
        $service->alternarModuloActivo($this->docenteA, true);

        $periodoActivo = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 — 2027',
            'codigo' => 'SEM-1-2027-UI',
            'anio' => 2027,
            'numero_ciclo' => 1,
            'matricula_inicio' => '2027-01-05',
            'matricula_fin' => '2027-01-31',
            'clases_inicio' => '2027-02-01',
            'clases_fin' => '2027-06-12',
            'activo' => true,
        ]);

        Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 2 — 2027',
            'codigo' => 'SEM-2-2027-UI',
            'anio' => 2027,
            'numero_ciclo' => 2,
            'matricula_inicio' => '2027-07-05',
            'matricula_fin' => '2027-07-31',
            'clases_inicio' => '2027-08-01',
            'clases_fin' => '2027-12-12',
            'activo' => false,
        ]);

        $contado = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'periodo_id' => $periodoActivo->id,
            'nombre' => 'Contado Semestre UI',
            'valor' => 400000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $this->actingAs($this->userDocenteA);

        $comp = Livewire::test(CobrosPagos::class)
            ->call('abrirModalTarifa')
            ->assertSeeHtml('id="tarifa-periodo"')
            ->assertSee('Semestre 1 — 2027')
            ->assertDontSee('Sin ciclo asignado');

        $htmlSelectTarifaPeriodo = '';
        if (preg_match('/<select[^>]*id="tarifa-periodo"[^>]*>.*?<\/select>/s', $comp->html(), $match) === 1) {
            $htmlSelectTarifaPeriodo = $match[0];
        }
        $this->assertNotSame('', $htmlSelectTarifaPeriodo);
        $this->assertStringContainsString('Semestre 1 — 2027', $htmlSelectTarifaPeriodo);
        $this->assertStringNotContainsString('Semestre 2 — 2027', $htmlSelectTarifaPeriodo);

        $comp
            ->call('seleccionarTipoTarifa', TarifaCobro::TIPO_MATRICULA)
            ->assertSet('tarifaFechaInicioPagos', '2027-01-05')
            ->assertSet('tarifaFechaLimite', '2027-01-31')
            ->call('seleccionarTipoTarifa', TarifaCobro::TIPO_PAGO_CONTADO)
            ->assertSet('tarifaFechaInicioPagos', '2027-02-01')
            ->assertSet('tarifaFechaLimite', '2027-06-12')
            ->call('seleccionarTipoTarifa', TarifaCobro::TIPO_DIPLOMADO)
            ->assertDontSeeHtml('id="tarifa-periodo"')
            ->call('seleccionarTipoTarifa', TarifaCobro::TIPO_DERECHOS_GRADO)
            ->assertDontSeeHtml('id="tarifa-periodo"')
            ->call('seleccionarTipoTarifa', TarifaCobro::TIPO_MENSUALIDAD)
            ->assertSeeHtml('id="tarifa-iniciar-mes-siguiente"')
            ->assertSet('tarifaIniciarAlertasMesSiguiente', true)
            ->set('tarifaIniciarAlertasMesSiguiente', false)
            ->assertSet('tarifaIniciarAlertasMesSiguiente', false)
            ->set('tarifaNombre', 'Mensualidad UI Ciclo')
            ->set('tarifaOrigenId', (string) $contado->id)
            ->set('tarifaNumeroCuotas', '4')
            ->set('tarifaDiaLimitePago', '5')
            ->set('tarifaAlcance', TarifaCobro::ALCANCE_GRUPO_ESPECIFICO)
            ->set('tarifaGrupoId', (string) $this->grupoA1->id)
            ->call('guardarTarifa')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('tarifas_cobro', [
            'docente_id' => $this->docenteA->id,
            'nombre' => 'Mensualidad UI Ciclo',
            'periodo_id' => $periodoActivo->id,
            'iniciar_alertas_mes_siguiente' => false,
        ]);

        // En Registrar Pago Manual, el <select id="pago-concepto"> incluye concepto + ciclo y año
        $comp->call('abrirModalPago', $this->estudiante1->id);
        preg_match('/<select[^>]*id="pago-concepto"[^>]*>(.*?)<\/select>/s', $comp->html(), $matches);
        $selectHtml = $matches[1] ?? '';

        $this->assertStringContainsString('Contado Semestre UI', $selectHtml);
        $this->assertStringContainsString('Semestre 1 — 2027', $selectHtml);
    }

    public function test_sidebar_docente_renderiza_secciones_colapsables_con_aria_expanded(): void
    {
        $this->actingAs($this->userDocenteA)
            ->get(route('docente.cobros-pagos'))
            ->assertOk()
            ->assertSee('portal_estudio_sidebar_docente_secciones', false)
            ->assertSee("alternarSeccion('principal')", false)
            ->assertSee("alternarSeccion('gestion_academica')", false)
            ->assertSee("alternarSeccion('configuracion')", false)
            ->assertSee('aria-expanded', false);
    }

    public function test_modal_detalles_pago_permite_eliminar_registro_de_pago(): void
    {
        $service = app(CobrosService::class);
        $service->alternarModuloActivo($this->docenteA, true);

        $matricula = $service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Borrable',
            'valor' => 90000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $cobro = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $matricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $pago = $service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobro->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 90000,
            'fecha_pago' => now(CobrosService::ZONA_HORARIA)->toDateString(),
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $this->actingAs($this->userDocenteA);

        Livewire::test(CobrosPagos::class)
            ->call('abrirModalDetallesPago', $this->estudiante1->id)
            ->assertSet('modalDetallesPagoAbierto', true)
            ->assertSee('Historial de pagos (1)')
            ->assertSee('Eliminar')
            ->call('solicitarEliminarPago', $pago->id)
            ->assertSet('pagoEliminarId', $pago->id)
            ->assertSee('Eliminar registro de pago')
            ->assertSee('Sí, eliminar pago')
            ->call('confirmarEliminarPago')
            ->assertSet('pagoEliminarId', null)
            ->assertSee('Registro de pago eliminado correctamente.')
            ->assertSee('Historial de pagos (0)');

        $this->assertDatabaseMissing('pagos_cobro', ['id' => $pago->id]);
        $cobro->refresh();
        $this->assertSame(0, (int) $cobro->pagado);
        $this->assertSame(90000, (int) $cobro->saldo);
    }
}
