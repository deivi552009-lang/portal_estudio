<?php

namespace Tests\Feature\Services;

use App\Mail\ReciboPagoMail;
use App\Models\CalendarioEvento;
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
use App\Services\CalendarioService;
use App\Services\CobrosService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CobrosServiceTest extends TestCase
{
    use RefreshDatabase;

    private CobrosService $service;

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

        Storage::fake('public');

        $this->service = app(CobrosService::class);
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

        $this->estudiante1 = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Sofía Díaz',
                'role_id' => $this->rolEstudiante->id,
            ])->id,
        ]);

        $this->estudiante2 = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Mateo López',
                'role_id' => $this->rolEstudiante->id,
            ])->id,
        ]);

        $this->estudiante3 = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Valentina Torres',
                'role_id' => $this->rolEstudiante->id,
            ])->id,
        ]);

        $this->estudianteSoloB = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Andrés Mejía',
                'role_id' => $this->rolEstudiante->id,
            ])->id,
        ]);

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

        // estudiante1 está inscrito en DOS grupos del docenteA para probar deduplicación
        $this->grupoA1->estudiantes()->attach([$this->estudiante1->id, $this->estudiante2->id]);
        $this->grupoA2->estudiantes()->attach([$this->estudiante1->id, $this->estudiante3->id]);
        $this->grupoB->estudiantes()->attach([$this->estudianteSoloB->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_modulo_inactivo_por_defecto_no_genera_cobros_bloquea_pagos_y_mora_es_cero(): void
    {
        $config = $this->service->obtenerConfiguracion($this->docenteA);
        $this->assertFalse($config->modulo_activo);
        $this->assertSame(1, $config->dia_cobro_mensual);
        $this->assertSame(5, $config->dias_gracia_mora);

        $tarifaTodos = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula 2026',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'fecha_limite' => '2026-12-31',
            'activa' => true,
        ]);

        $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Taller Algoritmos',
            'valor' => 120000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'fecha_limite' => '2026-12-31',
            'activa' => true,
        ]);

        $this->assertDatabaseCount('cobros_estudiantes', 0);
        $this->assertSame(0, $this->service->sincronizarCobrosDocente($this->docenteA));
        $this->assertSame(0, CobrosService::contarMoraDocente($this->docenteA->id));

        // Incluso si existiera un registro en_mora en BD, con módulo inactivo el badge es 0
        CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaTodos->id,
            'estudiante_id' => $this->estudiante1->id,
            'grupo_id' => $this->grupoA1->id,
            'numero_cuota' => 1,
            'total_cuotas' => 1,
            'etiqueta_concepto' => 'Matrícula 2026',
            'valor_original' => 500000,
            'descuento_aplicado' => 0,
            'valor_neto' => 500000,
            'pagado' => 0,
            'saldo' => 500000,
            'fecha_vencimiento' => Carbon::now(CobrosService::ZONA_HORARIA)->subDays(20)->toDateString(),
            'estado' => CobroEstudiante::ESTADO_EN_MORA,
        ]);

        $this->assertSame(0, CobrosService::contarMoraDocente($this->docenteA->id));

        $this->expectException(ValidationException::class);

        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $tarifaTodos->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 500000,
            'fecha_pago' => Carbon::now(CobrosService::ZONA_HORARIA)->toDateString(),
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
        ]);
    }

    public function test_modulo_activo_sin_tarifas_genera_cero_cobros(): void
    {
        $config = $this->service->alternarModuloActivo($this->docenteA, true);

        $this->assertTrue($config->modulo_activo);
        $this->assertDatabaseCount('cobros_estudiantes', 0);
        $this->assertSame(0, $this->service->sincronizarCobrosDocente($this->docenteA));
        $this->assertSame(0, CobrosService::contarMoraDocente($this->docenteA->id));
    }

    public function test_generacion_automatica_e_idempotente_de_cobros_y_exclusion_de_alcances_opcionales(): void
    {
        $hoy = Carbon::now(CobrosService::ZONA_HORARIA)->addDays(15)->toDateString();

        $tarifaTodos = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula General',
            'valor' => 400000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'fecha_limite' => $hoy,
            'activa' => true,
        ]);

        $tarifaGrupo = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Laboratorio Grupo A1',
            'valor' => 80000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'fecha_limite' => $hoy,
            'activa' => true,
        ]);

        $tarifaOpcional = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_DIPLOMADO,
            'nombre' => 'Diplomado Opcional',
            'valor' => 600000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'fecha_limite' => $hoy,
            'activa' => true,
        ]);

        $tarifaSolicitud = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_OTRO,
            'nombre' => 'Certificado de Notas',
            'valor' => 25000,
            'alcance' => TarifaCobro::ALCANCE_SOLICITUD_INDIVIDUAL,
            'fecha_limite' => $hoy,
            'activa' => true,
        ]);

        $this->assertDatabaseCount('cobros_estudiantes', 0);

        $this->service->alternarModuloActivo($this->docenteA, true);

        // todos_grupos: 3 estudiantes únicos (estudiante1 no se duplica aunque esté en grupoA1 y grupoA2)
        $this->assertSame(
            3,
            CobroEstudiante::query()->where('tarifa_cobro_id', $tarifaTodos->id)->count()
        );
        $this->assertSame(
            1,
            CobroEstudiante::query()
                ->where('tarifa_cobro_id', $tarifaTodos->id)
                ->where('estudiante_id', $this->estudiante1->id)
                ->count()
        );
        $this->assertSame(
            0,
            CobroEstudiante::query()
                ->where('tarifa_cobro_id', $tarifaTodos->id)
                ->where('estudiante_id', $this->estudianteSoloB->id)
                ->count()
        );

        // grupo_especifico (grupoA1): solo estudiante1 y estudiante2
        $idsGrupo = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaGrupo->id)
            ->pluck('estudiante_id')
            ->sort()
            ->values()
            ->all();
        $this->assertSame([$this->estudiante1->id, $this->estudiante2->id], $idsGrupo);

        // opcional_inscripcion y solicitud_individual: 0 cobros automáticos
        $this->assertSame(
            0,
            CobroEstudiante::query()->whereIn('tarifa_cobro_id', [$tarifaOpcional->id, $tarifaSolicitud->id])->count()
        );

        $totalAntes = CobroEstudiante::query()->count();
        $this->assertSame(5, $totalAntes);

        // Idempotencia al volver a sincronizar
        $creadosSegundaVez = $this->service->sincronizarCobrosDocente($this->docenteA);
        $this->assertSame(0, $creadosSegundaVez);
        $this->assertSame($totalAntes, CobroEstudiante::query()->count());
    }

    public function test_seis_tipos_tarifa_cuotas_frecuencias_sin_descuentos_y_eliminacion(): void
    {
        $this->service->alternarModuloActivo($this->docenteA, true);
        Carbon::setTestNow(Carbon::create(2026, 5, 10, 10, 0, 0, CobrosService::ZONA_HORARIA));

        // 1. Matrícula (con claves de descuento espurias que deben ignorarse)
        $matricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Semestral',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'fecha_limite' => '2026-06-10',
            'permitir_abonos' => true,
            'abono_minimo' => 150000,
            'descuento' => 50,
            'descuento_porcentaje' => 25,
            'descuento_valor' => 100000,
        ]);
        $this->assertSame(500000, $matricula->valor);
        $this->assertSame(TarifaCobro::TIPO_MATRICULA, $matricula->tipo);
        $this->assertDatabaseCount('descuentos_cobro', 0);

        $cobroMatricula = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $matricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();
        $this->assertSame(500000, $cobroMatricula->valor_original);
        $this->assertSame(0, $cobroMatricula->descuento_aplicado);
        $this->assertSame(500000, $cobroMatricula->valor_neto);

        // Editar matrícula
        $matriculaEditada = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Semestral Editada',
            'valor' => 520000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'fecha_limite' => '2026-06-15',
            'permitir_abonos' => true,
            'abono_minimo' => 160000,
            'descuento_porcentaje' => 40,
        ], $matricula->id);
        $this->assertSame('Matrícula Semestral Editada', $matriculaEditada->nombre);
        $this->assertSame(520000, $matriculaEditada->valor);
        $this->assertDatabaseCount('descuentos_cobro', 0);

        // 2. Mensualidad
        $mensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad',
            'valor' => 180000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA2->id,
            'dia_limite_pago' => 15,
        ]);
        $this->assertSame(TarifaCobro::FRECUENCIA_MENSUAL, $mensualidad->frecuencia_cobro);
        $this->assertFalse($mensualidad->pago_a_cuotas);
        $this->assertSame(180000, $mensualidad->monto_cuota);
        $this->assertSame(1, $mensualidad->numero_cuotas);

        // 3. Pago de contado (no permite pago_a_cuotas)
        $contado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Seminario Contado',
            'valor' => 200000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA2->id,
            'fecha_limite' => '2026-06-01',
            'pago_a_cuotas' => true,
            'frecuencia_cobro' => TarifaCobro::FRECUENCIA_SEMANAL,
            'numero_cuotas' => 2,
        ]);
        $this->assertFalse($contado->pago_a_cuotas);
        $this->assertNull($contado->numero_cuotas);
        $this->assertNull($contado->frecuencia_cobro);
        $this->assertNull($contado->monto_cuota);

        // 4. Diplomado: semanal, 3 cuotas con ajuste automático de redondeo (100000 / 3 -> 33333, 33333, 33334)
        $diplomadoSemanal = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_DIPLOMADO,
            'nombre' => 'Diplomado IA',
            'valor' => 100000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'fecha_limite' => '2026-05-15',
            'pago_a_cuotas' => true,
            'frecuencia_cobro' => TarifaCobro::FRECUENCIA_SEMANAL,
            'numero_cuotas' => 3,
        ]);
        $this->assertSame(33333, $diplomadoSemanal->monto_cuota);

        $cuotasSemanal = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $diplomadoSemanal->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->get();
        $this->assertCount(3, $cuotasSemanal);
        $this->assertSame([33333, 33333, 33334], $cuotasSemanal->pluck('valor_original')->all());
        $this->assertSame(
            ['2026-05-15', '2026-05-22', '2026-05-29'],
            $cuotasSemanal->map(fn (CobroEstudiante $c): string => $c->fecha_vencimiento->toDateString())->all()
        );

        // 5. Derechos de grado: quincenal, 2 cuotas con monto_cuota manual
        $derechos = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_DERECHOS_GRADO,
            'nombre' => 'Derechos de Grado',
            'valor' => 300000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA2->id,
            'fecha_limite' => '2026-05-20',
            'pago_a_cuotas' => true,
            'frecuencia_cobro' => TarifaCobro::FRECUENCIA_QUINCENAL,
            'numero_cuotas' => 2,
            'monto_cuota' => 140000,
        ]);
        $this->assertSame(140000, $derechos->monto_cuota);

        $cuotasQuincenal = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $derechos->id)
            ->where('estudiante_id', $this->estudiante3->id)
            ->orderBy('numero_cuota')
            ->get();
        $this->assertCount(2, $cuotasQuincenal);
        $this->assertSame([140000, 140000], $cuotasQuincenal->pluck('valor_original')->all());
        $this->assertSame(
            ['2026-05-20', '2026-06-04'],
            $cuotasQuincenal->map(fn (CobroEstudiante $c): string => $c->fecha_vencimiento->toDateString())->all()
        );

        // 6. Otro: mensual, 4 cuotas con cálculo automático
        $otroMensual = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_OTRO,
            'nombre' => 'Material Didáctico',
            'valor' => 200000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'fecha_limite' => '2026-05-31',
            'pago_a_cuotas' => true,
            'frecuencia_cobro' => TarifaCobro::FRECUENCIA_MENSUAL,
            'numero_cuotas' => 4,
        ]);
        $this->assertSame(50000, $otroMensual->monto_cuota);

        $cuotasMensual = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $otroMensual->id)
            ->where('estudiante_id', $this->estudiante2->id)
            ->orderBy('numero_cuota')
            ->get();
        $this->assertCount(4, $cuotasMensual);
        $this->assertSame([50000, 50000, 50000, 50000], $cuotasMensual->pluck('valor_original')->all());
        $this->assertSame(
            ['2026-05-31', '2026-06-30', '2026-07-31', '2026-08-31'],
            $cuotasMensual->map(fn (CobroEstudiante $c): string => $c->fecha_vencimiento->toDateString())->all()
        );

        // Edición manual de monto_cuota sobre tarifa existente
        $otroEditado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_OTRO,
            'nombre' => 'Material Didáctico',
            'valor' => 200000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'fecha_limite' => '2026-05-31',
            'pago_a_cuotas' => true,
            'frecuencia_cobro' => TarifaCobro::FRECUENCIA_MENSUAL,
            'numero_cuotas' => 4,
            'monto_cuota' => 45000,
        ], $otroMensual->id);
        $this->assertSame(45000, $otroEditado->monto_cuota);

        // eliminarTarifa() elimina si no hay pagos
        $this->service->eliminarTarifa($this->docenteA, $contado->id);
        $this->assertDatabaseMissing('tarifas_cobro', ['id' => $contado->id]);

        // eliminarTarifa() rechaza si tiene pagos registrados
        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => $cobroMatricula->saldo,
            'fecha_pago' => '2026-05-10',
            'metodo_pago' => PagoCobro::METODO_TRANSFERENCIA,
        ]);

        try {
            $this->service->eliminarTarifa($this->docenteA, $matricula->id);
            $this->fail('Se esperaba ValidationException al eliminar una tarifa con pagos.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('tarifa', $e->errors());
        }

        $this->assertDatabaseHas('tarifas_cobro', ['id' => $matricula->id]);
    }

    public function test_descuentos_alertas_deduplicacion_y_vigencia_por_grupo(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 9, 0, 0, CobrosService::ZONA_HORARIA));

        $tarifa = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Descuento Test',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'fecha_limite' => '2026-07-30',
        ]);

        // Descuento con alerta a 'todos'
        $descuentoTodos = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $tarifa->id,
            'nombre' => 'Pronto Pago Junio',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 10,
            'fecha_inicio' => '2026-06-01',
            'fecha_fin' => '2026-06-30',
            'enviar_alerta' => true,
            'alerta_alcance' => DescuentoCobro::ALERTA_TODOS,
            'activo' => true,
        ]);

        // 3 estudiantes únicos de docenteA (estudiante1 no duplicado), NO estudianteSoloB
        $notificadosTodos = CobroNotificacion::query()
            ->where('tipo', CobroNotificacion::TIPO_DESCUENTO)
            ->where('descuento_cobro_id', $descuentoTodos->id)
            ->pluck('estudiante_id')
            ->sort()
            ->values()
            ->all();
        $this->assertSame(
            [$this->estudiante1->id, $this->estudiante2->id, $this->estudiante3->id],
            $notificadosTodos
        );
        $this->assertSame(3, $descuentoTodos->alerta_destinatarios_count);
        $this->assertNotNull($descuentoTodos->alerta_enviada_at);

        // Volver a guardar el mismo descuento NO duplica notificaciones
        $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $tarifa->id,
            'nombre' => 'Pronto Pago Junio Actualizado',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 12,
            'fecha_inicio' => '2026-06-01',
            'fecha_fin' => '2026-06-30',
            'enviar_alerta' => true,
            'alerta_alcance' => DescuentoCobro::ALERTA_TODOS,
            'activo' => true,
        ], $descuentoTodos->id);

        $this->assertSame(
            3,
            CobroNotificacion::query()
                ->where('tipo', CobroNotificacion::TIPO_DESCUENTO)
                ->where('descuento_cobro_id', $descuentoTodos->id)
                ->count()
        );

        // Descuento con alerta a 'grupos' (solo grupoA2: estudiante1 y estudiante3)
        $descuentoGrupo = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $tarifa->id,
            'nombre' => 'Bono Grupo A2',
            'tipo_valor' => DescuentoCobro::TIPO_MONTO_FIJO,
            'valor' => 50000,
            'fecha_inicio' => '2026-06-10',
            'fecha_fin' => '2026-06-20',
            'enviar_alerta' => true,
            'alerta_alcance' => DescuentoCobro::ALERTA_GRUPOS,
            'alerta_grupo_ids' => [$this->grupoA2->id],
            'activo' => true,
        ]);

        $notificadosGrupo = CobroNotificacion::query()
            ->where('tipo', CobroNotificacion::TIPO_DESCUENTO)
            ->where('descuento_cobro_id', $descuentoGrupo->id)
            ->pluck('estudiante_id')
            ->sort()
            ->values()
            ->all();
        $this->assertSame([$this->estudiante1->id, $this->estudiante3->id], $notificadosGrupo);
        $this->assertSame(2, $descuentoGrupo->alerta_destinatarios_count);

        // obtenerDescuentoActivoParaConcepto() respeta restricción por grupos:
        // estudiante3 (en grupoA2) obtiene Bono Grupo A2 (id mayor); estudiante2 (solo en grupoA1) obtiene Pronto Pago Junio
        $this->assertSame(
            $descuentoGrupo->id,
            $this->service->obtenerDescuentoActivoParaConcepto($this->docenteA, $tarifa->id, $this->estudiante3->id)?->id
        );
        $this->assertSame(
            $descuentoTodos->id,
            $this->service->obtenerDescuentoActivoParaConcepto($this->docenteA, $tarifa->id, $this->estudiante2->id)?->id
        );

        // Con una tarifa nueva, probar vencido, futuro e inactivo
        $tarifaVigencia = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Curso Vigencia',
            'valor' => 200000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
        ]);

        // Vencido
        $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $tarifaVigencia->id,
            'nombre' => 'Descuento Vencido',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 15,
            'fecha_inicio' => '2026-05-01',
            'fecha_fin' => '2026-06-14',
            'activo' => true,
        ]);

        // Futuro
        $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $tarifaVigencia->id,
            'nombre' => 'Descuento Futuro',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 20,
            'fecha_inicio' => '2026-06-16',
            'fecha_fin' => '2026-06-30',
            'activo' => true,
        ]);

        // Inactivo (en rango de fechas hoy)
        $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $tarifaVigencia->id,
            'nombre' => 'Descuento Inactivo',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 25,
            'fecha_inicio' => '2026-06-01',
            'fecha_fin' => '2026-06-30',
            'activo' => false,
        ]);

        $this->assertNull(
            $this->service->obtenerDescuentoActivoParaConcepto($this->docenteA, $tarifaVigencia->id, $this->estudiante1->id)
        );
    }

    public function test_registro_pago_manual_con_sin_descuento_invalidos_y_bajo_demanda(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 10, 12, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);

        $tarifa = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Matrícula y Curso Intensivo',
            'valor' => 400000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'fecha_limite' => '2026-07-31',
        ]);

        $descuentoVigente = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $tarifa->id,
            'nombre' => 'Descuento 25%',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 25,
            'fecha_inicio' => '2026-07-01',
            'fecha_fin' => '2026-07-20',
            'activo' => true,
        ]);

        $descuentoVencido = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $tarifa->id,
            'nombre' => 'Vencido',
            'tipo_valor' => DescuentoCobro::TIPO_MONTO_FIJO,
            'valor' => 50000,
            'fecha_inicio' => '2026-06-01',
            'fecha_fin' => '2026-06-30',
            'activo' => true,
        ]);

        $descuentoFuturo = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $tarifa->id,
            'nombre' => 'Futuro',
            'tipo_valor' => DescuentoCobro::TIPO_MONTO_FIJO,
            'valor' => 50000,
            'fecha_inicio' => '2026-07-15',
            'fecha_fin' => '2026-07-30',
            'activo' => true,
        ]);

        $descuentoInactivo = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $tarifa->id,
            'nombre' => 'Inactivo',
            'tipo_valor' => DescuentoCobro::TIPO_MONTO_FIJO,
            'valor' => 50000,
            'fecha_inicio' => '2026-07-01',
            'fecha_fin' => '2026-07-20',
            'activo' => false,
        ]);

        // 1. Con aplicar_descuento = true y descuento vigente -> aplica 25% (100000), neto 300000, al_dia
        $cobroEst1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifa->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $pagoConDescuento = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroEst1->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 300000,
            'fecha_pago' => '2026-07-10',
            'metodo_pago' => PagoCobro::METODO_NEQUI_DAVIPLATA,
            'aplicar_descuento' => true,
        ]);

        $this->assertSame($descuentoVigente->id, $pagoConDescuento->descuento_cobro_id);
        $this->assertSame(100000, $pagoConDescuento->descuento_aplicado_monto);
        $this->assertSame(300000, $pagoConDescuento->monto);

        $cobroEst1->refresh();
        $this->assertSame($descuentoVigente->id, $cobroEst1->descuento_cobro_id);
        $this->assertSame(100000, $cobroEst1->descuento_aplicado);
        $this->assertSame(300000, $cobroEst1->valor_neto);
        $this->assertSame(300000, $cobroEst1->pagado);
        $this->assertSame(0, $cobroEst1->saldo);
        $this->assertSame(CobroEstudiante::ESTADO_AL_DIA, $cobroEst1->estado);

        // 2. Con aplicar_descuento = false aunque exista descuento vigente -> cobra valor completo
        $cobroEst2 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifa->id)
            ->where('estudiante_id', $this->estudiante2->id)
            ->firstOrFail();

        $pagoSinDescuento = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante2->id,
            'cobro_estudiante_id' => $cobroEst2->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 400000,
            'fecha_pago' => '2026-07-10',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'aplicar_descuento' => false,
        ]);

        $this->assertNull($pagoSinDescuento->descuento_cobro_id);
        $this->assertSame(0, $pagoSinDescuento->descuento_aplicado_monto);
        $this->assertSame(400000, $pagoSinDescuento->monto);

        $cobroEst2->refresh();
        $this->assertNull($cobroEst2->descuento_cobro_id);
        $this->assertSame(0, $cobroEst2->descuento_aplicado);
        $this->assertSame(400000, $cobroEst2->valor_neto);
        $this->assertSame(CobroEstudiante::ESTADO_AL_DIA, $cobroEst2->estado);

        // 3. No aplica descuentos vencidos, futuros o inactivos aunque se envíe aplicar_descuento = true y su ID
        $cobroEst3 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifa->id)
            ->where('estudiante_id', $this->estudiante3->id)
            ->firstOrFail();

        foreach ([$descuentoVencido, $descuentoFuturo, $descuentoInactivo] as $descInvalido) {
            try {
                $this->service->registrarPagoManual($this->docenteA, [
                    'estudiante_id' => $this->estudiante3->id,
                    'cobro_estudiante_id' => $cobroEst3->id,
                    'tipo_pago' => PagoCobro::TIPO_TOTAL,
                    'monto' => 350000,
                    'fecha_pago' => '2026-07-10',
                    'metodo_pago' => PagoCobro::METODO_EFECTIVO,
                    'aplicar_descuento' => true,
                    'descuento_cobro_id' => $descInvalido->id,
                ]);
                $this->fail("Se esperaba ValidationException para descuento {$descInvalido->nombre}.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('descuento_cobro_id', $e->errors());
            }
        }

        $this->assertSame(0, $cobroEst3->fresh()->pagado);

        // 4. Pago bajo demanda para tarifas opcional_inscripcion y solicitud_individual
        $tarifaOpcional = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_DIPLOMADO,
            'nombre' => 'Diplomado Opcional Bajo Demanda',
            'valor' => 600000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
        ]);

        $tarifaSolicitud = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_OTRO,
            'nombre' => 'Constancia de Estudio',
            'valor' => 30000,
            'alcance' => TarifaCobro::ALCANCE_SOLICITUD_INDIVIDUAL,
        ]);

        $this->assertSame(
            0,
            CobroEstudiante::query()->whereIn('tarifa_cobro_id', [$tarifaOpcional->id, $tarifaSolicitud->id])->count()
        );

        $pagoOpcional = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $tarifaOpcional->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 600000,
            'fecha_pago' => '2026-07-10',
            'metodo_pago' => PagoCobro::METODO_TARJETA,
        ]);

        $this->assertDatabaseHas('cobros_estudiantes', [
            'id' => $pagoOpcional->cobro_estudiante_id,
            'tarifa_cobro_id' => $tarifaOpcional->id,
            'estudiante_id' => $this->estudiante1->id,
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
            'saldo' => 0,
        ]);

        $pagoSolicitud = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante2->id,
            'tarifa_cobro_id' => $tarifaSolicitud->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 30000,
            'fecha_pago' => '2026-07-10',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
        ]);

        $this->assertDatabaseHas('cobros_estudiantes', [
            'id' => $pagoSolicitud->cobro_estudiante_id,
            'tarifa_cobro_id' => $tarifaSolicitud->id,
            'estudiante_id' => $this->estudiante2->id,
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
            'saldo' => 0,
        ]);
    }

    public function test_abonos_abono_minimo_sobrepago_soporte_recibo_y_numero_unico(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 8, 5, 14, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);

        $matricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula con Abono Mínimo',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'fecha_limite' => '2026-08-30',
            'permitir_abonos' => true,
            'abono_minimo' => 200000,
        ]);

        $sinAbonos = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Evento sin Abonos',
            'valor' => 150000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'fecha_limite' => '2026-08-30',
            'permitir_abonos' => false,
        ]);

        $cobroMatricula = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $matricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $cobroSinAbonos = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $sinAbonos->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        // 1. Rechaza primer abono inferior al mínimo
        try {
            $this->service->registrarPagoManual($this->docenteA, [
                'estudiante_id' => $this->estudiante1->id,
                'cobro_estudiante_id' => $cobroMatricula->id,
                'tipo_pago' => PagoCobro::TIPO_ABONO,
                'monto' => 150000,
                'fecha_pago' => '2026-08-05',
                'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            ]);
            $this->fail('Se esperaba ValidationException por abono inferior al mínimo.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('monto', $e->errors());
        }

        // 2. Acepta abono >= mínimo con soporte PDF y enviar_recibo = true -> estado 'abono'
        $soportePdf = UploadedFile::fake()->createWithContent(
            'comprobante_abono.pdf',
            '%PDF-1.4 soporte de abono matrícula'
        );

        $pago1 = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 200000,
            'fecha_pago' => '2026-08-05',
            'metodo_pago' => PagoCobro::METODO_TRANSFERENCIA,
            'referencia' => 'TRF-001',
            'enviar_recibo' => true,
        ], $soportePdf);

        $this->assertTrue($pago1->recibo_enviado);
        $this->assertNotNull($pago1->soporte_ruta);
        $this->assertStringStartsWith(CobrosService::CARPETA_SOPORTES.'/', (string) $pago1->soporte_ruta);
        $this->assertSame('comprobante_abono.pdf', $pago1->soporte_nombre);
        $this->assertSame('pdf', $pago1->soporte_extension);
        Storage::disk('public')->assertExists((string) $pago1->soporte_ruta);

        $this->assertDatabaseHas('cobros_notificaciones', [
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante1->id,
            'tipo' => CobroNotificacion::TIPO_RECIBO_PAGO,
            'pago_cobro_id' => $pago1->id,
        ]);

        $cobroMatricula->refresh();
        $this->assertSame(200000, $cobroMatricula->pagado);
        $this->assertSame(300000, $cobroMatricula->saldo);
        $this->assertSame(CobroEstudiante::ESTADO_ABONO, $cobroMatricula->estado);

        // 3. Rechaza sobrepago (monto > saldo)
        try {
            $this->service->registrarPagoManual($this->docenteA, [
                'estudiante_id' => $this->estudiante1->id,
                'cobro_estudiante_id' => $cobroMatricula->id,
                'tipo_pago' => PagoCobro::TIPO_ABONO,
                'monto' => 350000,
                'fecha_pago' => '2026-08-05',
                'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            ]);
            $this->fail('Se esperaba ValidationException por sobrepago.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('monto', $e->errors());
        }

        // 4. Segundo abono con soporte PNG (inferior al mínimo inicial permitido porque ya pagado > 0)
        $pngBinario = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            true
        );
        $soportePng = UploadedFile::fake()->createWithContent('comprobante_2.png', (string) $pngBinario);

        $pago2 = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 100000,
            'fecha_pago' => '2026-08-05',
            'metodo_pago' => PagoCobro::METODO_NEQUI_DAVIPLATA,
            'enviar_recibo' => false,
        ], $soportePng);

        $this->assertFalse($pago2->recibo_enviado);
        $this->assertSame('png', $pago2->soporte_extension);
        $this->assertStringStartsWith(CobrosService::CARPETA_SOPORTES.'/', (string) $pago2->soporte_ruta);
        Storage::disk('public')->assertExists((string) $pago2->soporte_ruta);
        $this->assertNotSame($pago1->numero_recibo, $pago2->numero_recibo);
        $this->assertDatabaseMissing('cobros_notificaciones', [
            'pago_cobro_id' => $pago2->id,
        ]);

        // Pago final completa el saldo y genera un tercer recibo único
        $pago3 = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 200000,
            'fecha_pago' => '2026-08-05',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => true,
        ]);

        $recibos = [$pago1->numero_recibo, $pago2->numero_recibo, $pago3->numero_recibo];
        $this->assertCount(3, array_unique($recibos));
        $this->assertSame(CobroEstudiante::ESTADO_AL_DIA, $cobroMatricula->fresh()->estado);

        // 5. Rechaza abono cuando permitir_abonos = false
        try {
            $this->service->registrarPagoManual($this->docenteA, [
                'estudiante_id' => $this->estudiante1->id,
                'cobro_estudiante_id' => $cobroSinAbonos->id,
                'tipo_pago' => PagoCobro::TIPO_ABONO,
                'monto' => 50000,
                'fecha_pago' => '2026-08-05',
                'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            ]);
            $this->fail('Se esperaba ValidationException cuando permitir_abonos es false.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('tipo_pago', $e->errors());
        }
    }

    public function test_mora_dias_de_gracia_conteo_y_recordatorios(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 20, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);
        $this->service->actualizarReglasGlobales($this->docenteA, [
            'dia_cobro_mensual' => 5,
            'interes_mora_porcentaje' => 2.5,
            'dias_gracia_mora' => 5,
        ]);

        // Vencimiento exacto al límite de gracia (2026-09-15 + 5 = 2026-09-20) -> aún pendiente
        $tarifaEnGracia = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Cobro en Gracia',
            'valor' => 100000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'fecha_limite' => '2026-09-15',
        ]);

        // Vencido más allá de días de gracia (2026-09-14 + 5 = 2026-09-19 < 2026-09-20) -> en_mora
        $tarifaEnMora = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Cobro en Mora',
            'valor' => 150000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'fecha_limite' => '2026-09-14',
        ]);

        $this->service->sincronizarCobrosDocente($this->docenteA);

        $cobroGracia = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaEnGracia->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();
        $this->assertSame(CobroEstudiante::ESTADO_PENDIENTE, $cobroGracia->estado);

        $cobrosMora = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaEnMora->id)
            ->get();
        $this->assertCount(2, $cobrosMora);
        $this->assertTrue($cobrosMora->every(fn (CobroEstudiante $c): bool => $c->estado === CobroEstudiante::ESTADO_EN_MORA));
        $this->assertSame(2, CobrosService::contarMoraDocente($this->docenteA->id));

        // enviarRecordatorioMora crea notificación recordatorio_mora y actualiza ultimo_recordatorio_at
        $cobroMoraEst1 = $cobrosMora->firstWhere('estudiante_id', $this->estudiante1->id);
        $this->assertNull($cobroMoraEst1->ultimo_recordatorio_at);

        $notificacion = $this->service->enviarRecordatorioMora($this->docenteA, $cobroMoraEst1->id);

        $this->assertSame(CobroNotificacion::TIPO_RECORDATORIO_MORA, $notificacion->tipo);
        $this->assertSame($this->docenteA->id, $notificacion->docente_id);
        $this->assertSame($this->estudiante1->id, $notificacion->estudiante_id);
        $this->assertSame($tarifaEnMora->id, $notificacion->tarifa_cobro_id);

        $cobroMoraEst1->refresh();
        $this->assertNotNull($cobroMoraEst1->ultimo_recordatorio_at);
    }

    public function test_aislamiento_multi_docente_en_tarifas_descuentos_pagos_y_recordatorios(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 5, 9, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);
        $this->service->alternarModuloActivo($this->docenteB, true);

        $tarifaA = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Docente A',
            'valor' => 450000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'fecha_limite' => '2026-09-01',
        ]);

        $cobroA = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaA->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        // Docente B no puede editar tarifa de Docente A
        try {
            $this->service->guardarTarifa($this->docenteB, [
                'tipo' => TarifaCobro::TIPO_MATRICULA,
                'nombre' => 'Intento Hack',
                'valor' => 1000,
                'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            ], $tarifaA->id);
            $this->fail('Docente B no debería poder editar tarifa de Docente A.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('tarifa', $e->errors());
        }

        // Docente B no puede eliminar tarifa de Docente A
        try {
            $this->service->eliminarTarifa($this->docenteB, $tarifaA->id);
            $this->fail('Docente B no debería poder eliminar tarifa de Docente A.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('tarifa', $e->errors());
        }

        // Docente B no puede crear descuento sobre tarifa de Docente A
        try {
            $this->service->guardarDescuento($this->docenteB, [
                'tarifa_cobro_id' => $tarifaA->id,
                'nombre' => 'Descuento Ajeno',
                'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
                'valor' => 50,
                'fecha_inicio' => '2026-10-01',
                'fecha_fin' => '2026-10-31',
                'activo' => true,
            ]);
            $this->fail('Docente B no debería poder crear descuento sobre tarifa de Docente A.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('tarifa_cobro_id', $e->errors());
        }

        // Docente B no puede registrar pago sobre estudiante/cobro de Docente A
        try {
            $this->service->registrarPagoManual($this->docenteB, [
                'estudiante_id' => $this->estudiante1->id,
                'cobro_estudiante_id' => $cobroA->id,
                'tipo_pago' => PagoCobro::TIPO_TOTAL,
                'monto' => 450000,
                'fecha_pago' => '2026-10-05',
                'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            ]);
            $this->fail('Docente B no debería poder registrar pago sobre estudiante de Docente A.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('estudiante_id', $e->errors());
        }

        // Docente B tampoco puede registrar pago sobre cobroA usando un estudiante propio (estudianteSoloB)
        try {
            $this->service->registrarPagoManual($this->docenteB, [
                'estudiante_id' => $this->estudianteSoloB->id,
                'cobro_estudiante_id' => $cobroA->id,
                'tipo_pago' => PagoCobro::TIPO_TOTAL,
                'monto' => 450000,
                'fecha_pago' => '2026-10-05',
                'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            ]);
            $this->fail('Docente B no debería poder pagar un cobro ajeno usando su propio estudiante.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cobro_estudiante_id', $e->errors());
        }

        // Docente B no puede enviar recordatorio sobre cobro de Docente A
        try {
            $this->service->enviarRecordatorioMora($this->docenteB, $cobroA->id);
            $this->fail('Docente B no debería poder enviar recordatorio sobre cobro de Docente A.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cobro', $e->errors());
        }

        // Verificar que los datos de Docente A siguen intactos
        $this->assertSame('Matrícula Docente A', $tarifaA->fresh()->nombre);
        $this->assertSame(450000, $tarifaA->fresh()->valor);
        $this->assertDatabaseCount('descuentos_cobro', 0);
        $this->assertDatabaseCount('pagos_cobro', 0);
        $this->assertDatabaseCount('cobros_notificaciones', 0);
        $this->assertNull($cobroA->fresh()->ultimo_recordatorio_at);
    }

    public function test_mensualidades_multiples_distribucion_saldo_matricula_y_envio_correo(): void
    {
        Mail::fake();
        $this->service->alternarModuloActivo($this->docenteA, true);

        $hoy = Carbon::now(CobrosService::ZONA_HORARIA)->toDateString();

        // 1. Mensualidad con 5 cuotas genera 5 mensualidades consecutivas
        $tarifaMensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad 2026',
            'valor' => 100000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 5,
            'activa' => true,
        ]);

        $mensualidadesEst1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->get();

        $this->assertCount(5, $mensualidadesEst1);
        $this->assertSame([1, 2, 3, 4, 5], $mensualidadesEst1->pluck('numero_cuota')->all());
        $this->assertStringContainsString('Cuota 1/5', $mensualidadesEst1[0]->etiqueta_concepto);
        $this->assertStringContainsString('Cuota 5/5', $mensualidadesEst1[4]->etiqueta_concepto);

        // 2. Tarifa Matrícula ($75.000, mín $15.000) -> saldo restante $60.000 o caso con residuo ($75.000 - $15.002 = $59.998 / 5)
        $tarifaMatricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula 2026',
            'valor' => 75000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'permitir_abonos' => true,
            'abono_minimo' => 15000,
            'activa' => true,
        ]);

        $cobroMatriculaEst1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMatricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $cobroMatriculaEst3 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMatricula->id)
            ->where('estudiante_id', $this->estudiante3->id)
            ->firstOrFail();

        $carteraAntes = (int) CobroEstudiante::query()
            ->where('docente_id', $this->docenteA->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->sum('saldo');

        // 2a. Distribuir saldo restante con residuo ($75.000 - $15.002 = $59.998 entre 5 = 11.999 x4 + 12.002 x1)
        $pagoDistribuido = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatriculaEst1->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 15002,
            'fecha_pago' => $hoy,
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'distribuir_saldo_mensualidades' => true,
            'enviar_recibo' => true,
        ]);

        $cobroMatriculaEst1->refresh();
        $this->assertSame(CobroEstudiante::ESTADO_AL_DIA, $cobroMatriculaEst1->estado);
        $this->assertSame(0, $cobroMatriculaEst1->saldo);
        $this->assertSame(15002, $cobroMatriculaEst1->pagado);
        $this->assertSame(15002, $cobroMatriculaEst1->valor_neto);
        $this->assertSame(75000, $cobroMatriculaEst1->valor_original);
        $this->assertStringContainsString('(saldo distribuido)', $cobroMatriculaEst1->etiqueta_concepto);

        $resumenEst1 = $this->service->cargarResumenEstudiante($this->docenteA, $this->estudiante1->id);
        $this->assertTrue($resumenEst1['esta_matriculado']);

        $mensualidadesActualizadas = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->get();

        $this->assertSame([111999, 111999, 111999, 111999, 112002], $mensualidadesActualizadas->pluck('saldo')->all());
        $this->assertSame([11999, 11999, 11999, 11999, 12002], $mensualidadesActualizadas->pluck('cuota_matricula_incluida')->all());
        $this->assertStringContainsString('(+cuota matrícula)', $mensualidadesActualizadas[0]->etiqueta_concepto);

        $recaudadoDespues = (int) PagoCobro::query()
            ->where('docente_id', $this->docenteA->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->sum('monto');
        $porRecaudarDespues = (int) CobroEstudiante::query()
            ->where('docente_id', $this->docenteA->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->sum('saldo');
        $this->assertSame($carteraAntes, $recaudadoDespues + $porRecaudarDespues);

        // Correo enviado con PDF adjunto
        $emailEst1 = (string) $this->estudiante1->user->email;
        Mail::assertSent(ReciboPagoMail::class, static function (ReciboPagoMail $mail) use ($emailEst1, $pagoDistribuido): bool {
            return $mail->hasTo($emailEst1)
                && $mail->pago->id === $pagoDistribuido->id
                && count($mail->attachments()) === 1;
        });

        // 2b. Sin mensualidades pendientes (estudiante3 solo está en grupoA2): guarda la configuración diferida
        Mail::fake();
        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante3->id,
            'cobro_estudiante_id' => $cobroMatriculaEst3->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 15000,
            'fecha_pago' => $hoy,
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'distribuir_saldo_mensualidades' => true,
            'enviar_recibo' => false,
        ]);

        $cobroMatriculaEst3->refresh();
        $this->assertSame(CobroEstudiante::ESTADO_ABONO, $cobroMatriculaEst3->estado);
        $this->assertSame(60000, $cobroMatriculaEst3->saldo);
        $this->assertTrue((bool) $cobroMatriculaEst3->distribuir_en_mensualidades);
        $this->assertSame(60000, (int) $cobroMatriculaEst3->saldo_matricula_pendiente_distribuir);
        Mail::assertNothingSent();

        // Al crear luego mensualidades para grupoA2, la distribución diferida se aplica automáticamente
        $tarifaMensA2 = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Compiladores',
            'valor' => 100000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA2->id,
            'dia_limite_pago' => 10,
            'numero_cuotas' => 4,
            'activa' => true,
        ]);

        $cobroMatriculaEst3->refresh();
        $this->assertSame(CobroEstudiante::ESTADO_AL_DIA, $cobroMatriculaEst3->estado);
        $this->assertSame(0, $cobroMatriculaEst3->saldo);
        $this->assertSame(0, (int) $cobroMatriculaEst3->saldo_matricula_pendiente_distribuir);

        $cuotasEst3 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMensA2->id)
            ->where('estudiante_id', $this->estudiante3->id)
            ->orderBy('numero_cuota')
            ->get();

        // $60.000 / 4 = +$15.000 en cada una de las 4 cuotas
        $this->assertSame([115000, 115000, 115000, 115000], $cuotasEst3->pluck('saldo')->all());
        $this->assertSame([15000, 15000, 15000, 15000], $cuotasEst3->pluck('cuota_matricula_incluida')->all());

        // Al pagar el mes 1 de estudiante3, se cobra automáticamente $115.000 (incluyendo la cuota de matrícula)
        $pagoMes1 = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante3->id,
            'cobro_estudiante_id' => $cuotasEst3[0]->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 115000,
            'fecha_pago' => $hoy,
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);
        $this->assertSame(115000, $pagoMes1->monto);
    }

    public function test_regla_matricula_previa_a_mensualidad_combinado_y_distribucion_solo_en_meses_pendientes(): void
    {
        $this->service->alternarModuloActivo($this->docenteA, true);
        $hoy = Carbon::now(CobrosService::ZONA_HORARIA)->toDateString();

        $tarifaMatricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Semestre',
            'valor' => 75000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'permitir_abonos' => true,
            'abono_minimo' => 15000,
            'activa' => true,
        ]);

        $tarifaMensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Algoritmos',
            'valor' => 100000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 5,
            'activa' => true,
        ]);

        $cobroMatEst1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMatricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $cuotasEst1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->get();

        // 1. Sin matricularse, NO puede pagar mensualidad ni ningún otro concepto (diplomado, derechos de grado, otro)
        $this->assertFalse($this->service->estudianteEstaMatriculado($this->docenteA->id, $this->estudiante1->id));

        $tarifaDip = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_DIPLOMADO,
            'nombre' => 'Diplomado Web',
            'valor' => 400000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'pago_a_cuotas' => false,
            'activa' => true,
        ]);
        $tarifaGrado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_DERECHOS_GRADO,
            'nombre' => 'Derechos Grado',
            'valor' => 150000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ]);
        $tarifaOtro = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_OTRO,
            'nombre' => 'Certificado Notas',
            'valor' => 30000,
            'alcance' => TarifaCobro::ALCANCE_SOLICITUD_INDIVIDUAL,
            'activa' => true,
        ]);
        $tarifaContadoSinMatricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Semestre 1 - Pago de Contado',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ]);

        foreach ([
            ['cobro_estudiante_id' => $cuotasEst1[0]->id, 'monto' => 100000, 'label' => 'mensualidad'],
            ['tarifa_cobro_id' => $tarifaDip->id, 'monto' => 400000, 'label' => 'diplomado'],
            ['tarifa_cobro_id' => $tarifaGrado->id, 'monto' => 150000, 'label' => 'derechos_grado'],
            ['tarifa_cobro_id' => $tarifaOtro->id, 'monto' => 30000, 'label' => 'otro'],
            ['tarifa_cobro_id' => $tarifaContadoSinMatricula->id, 'monto' => 500000, 'label' => 'pago_contado_sin_matricula'],
        ] as $casoBloqueado) {
            try {
                $this->service->registrarPagoManual($this->docenteA, [
                    'estudiante_id' => $this->estudiante1->id,
                    'cobro_estudiante_id' => $casoBloqueado['cobro_estudiante_id'] ?? null,
                    'tarifa_cobro_id' => $casoBloqueado['tarifa_cobro_id'] ?? null,
                    'tipo_pago' => PagoCobro::TIPO_TOTAL,
                    'monto' => $casoBloqueado['monto'],
                    'fecha_pago' => $hoy,
                    'metodo_pago' => PagoCobro::METODO_EFECTIVO,
                    'enviar_recibo' => false,
                ]);
                $this->fail('No debería permitir pagar '.$casoBloqueado['label'].' sin matrícula previa.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('cobro_estudiante_id', $e->errors());
            }
        }

        // 2. Pagar cuota mínima (sin distribuir aún) SÍ habilita el estado matriculado y pagar mes 1
        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatEst1->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 15000,
            'fecha_pago' => $hoy,
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'distribuir_saldo_mensualidades' => false,
            'enviar_recibo' => false,
        ]);

        $this->assertTrue($this->service->estudianteEstaMatriculado($this->docenteA->id, $this->estudiante1->id));

        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cuotasEst1[0]->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 100000,
            'fecha_pago' => $hoy,
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        // 3. Ahora solo debe 4 meses (cuotas 2..5). Al distribuir el saldo restante ($60.000), se divide solo entre los 4 meses pendientes (+$15.000 c/u)
        $resultado = $this->service->distribuirSaldoMatriculaExistente($this->docenteA, $cobroMatEst1->id);
        $this->assertTrue($resultado['distribuido']);
        $this->assertSame(60000, $resultado['monto_distribuido']);
        $this->assertSame(4, $resultado['cuotas_actualizadas']);

        $cuotasEst1Actualizadas = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->get();

        // Mes 1 sigue pagado sin cambios; meses 2..5 aumentaron +$15.000
        $this->assertSame([0, 115000, 115000, 115000, 115000], $cuotasEst1Actualizadas->pluck('saldo')->all());
        $this->assertSame([0, 15000, 15000, 15000, 15000], $cuotasEst1Actualizadas->pluck('cuota_matricula_incluida')->all());

        // 4. Concepto combinado (Pago de contado: Matrícula y Semestre juntos) sí se permite aunque no tenga matrícula previa
        $tarifaCombinada = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Matrícula y Semestre 2026',
            'valor' => 575000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ]);

        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante3->id,
            'tarifa_cobro_id' => $tarifaCombinada->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 575000,
            'fecha_pago' => $hoy,
            'metodo_pago' => PagoCobro::METODO_TRANSFERENCIA,
            'enviar_recibo' => false,
        ]);

        $this->assertTrue($this->service->estudianteEstaMatriculado($this->docenteA->id, $this->estudiante3->id));
    }

    public function test_distribucion_diferida_matricula_en_mensualidad_opcional(): void
    {
        $hoy = Carbon::now(CobrosService::ZONA_HORARIA)->toDateString();
        $this->service->alternarModuloActivo($this->docenteA, true);

        $tarifaMatricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula 2026 - semestre 2',
            'valor' => 75000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'permitir_abonos' => true,
            'abono_minimo' => 15000,
            'activa' => true,
        ]);

        // Mensualidad opcional (sin cobros previos en cobros_estudiantes)
        $tarifaMensualidadOpcional = $this->service->guardarTarifa($this->docenteA, [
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

        // Pagar cuota mínima ($15.000) activando distribución diferida ($60.000 pendientes)
        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 15000,
            'fecha_pago' => $hoy,
            'metodo_pago' => PagoCobro::METODO_NEQUI_DAVIPLATA,
            'distribuir_saldo_mensualidades' => true,
            'enviar_recibo' => false,
        ]);

        $cobroMatricula->refresh();
        $this->assertTrue((bool) $cobroMatricula->distribuir_en_mensualidades);
        $this->assertSame(60000, (int) $cobroMatricula->saldo_matricula_pendiente_distribuir);

        // El resumen del estudiante debe incluir la cuarta parte ($15.000) en la mensualidad opcional
        $resumen = $this->service->cargarResumenEstudiante($this->docenteA, $this->estudiante1->id);
        $tarifaOpcResumen = collect($resumen['tarifas_opcionales'])->firstWhere('id', $tarifaMensualidadOpcional->id);
        $this->assertNotNull($tarifaOpcResumen);
        $this->assertSame(4, $tarifaOpcResumen['numero_cuotas']);
        $this->assertSame(15000, $tarifaOpcResumen['cuota_matricula_incluida']);

        // Al registrar el pago de la cuota 1 por $140.000, se crean las 4 cuotas y se distribuyen los $60.000
        $pagoMensualidad = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $tarifaMensualidadOpcional->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 140000,
            'fecha_pago' => $hoy,
            'metodo_pago' => PagoCobro::METODO_NEQUI_DAVIPLATA,
            'enviar_recibo' => false,
        ]);

        $this->assertSame(140000, (int) $pagoMensualidad->monto);

        $cuotasCreadas = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $tarifaMensualidadOpcional->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->get();

        $this->assertCount(4, $cuotasCreadas);
        $this->assertSame(CobroEstudiante::ESTADO_AL_DIA, $cuotasCreadas[0]->estado);
        $this->assertSame(140000, (int) $cuotasCreadas[0]->pagado);
        $this->assertSame(0, (int) $cuotasCreadas[0]->saldo);
        $this->assertSame([15000, 15000, 15000, 15000], $cuotasCreadas->pluck('cuota_matricula_incluida')->all());
        $this->assertSame([0, 140000, 140000, 140000], $cuotasCreadas->pluck('saldo')->all());

        $cobroMatricula->refresh();
        $this->assertSame(CobroEstudiante::ESTADO_AL_DIA, $cobroMatricula->estado);
        $this->assertSame(0, (int) $cobroMatricula->saldo);
        $this->assertSame(0, (int) $cobroMatricula->saldo_matricula_pendiente_distribuir);
    }

    public function test_mensualidad_dependiente_de_concepto_base_y_actualizacion_en_cascada(): void
    {
        $this->service->alternarModuloActivo($this->docenteA, true);

        $semestre = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Semestre Ingeniería 2026',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ]);

        // División exacta: $500.000 / 4 = $125.000
        $mensualidadExacta = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad 4 Meses',
            'tarifa_origen_id' => $semestre->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 4,
            'activa' => true,
        ]);

        $this->assertSame($semestre->id, (int) $mensualidadExacta->tarifa_origen_id);
        $this->assertSame(125000, (int) $mensualidadExacta->valor);
        $this->assertSame(125000, (int) $mensualidadExacta->monto_cuota);

        $cuotasEst1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidadExacta->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->pluck('valor_original')
            ->all();
        $this->assertSame([125000, 125000, 125000, 125000], $cuotasEst1);

        // División con residuo: $500.000 / 3 = 166666, 166666, 166668 (suma exacta = 500000)
        $mensualidadResiduo = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad 3 Meses',
            'tarifa_origen_id' => $semestre->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 3,
            'activa' => true,
        ]);

        $cuotasResiduo = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidadResiduo->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->pluck('valor_original')
            ->all();
        $this->assertSame([166666, 166666, 166668], $cuotasResiduo);
        $this->assertSame(500000, array_sum($cuotasResiduo));

        // Editar el concepto base actualiza el valor calculado de las mensualidades dependientes
        $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Semestre Ingeniería 2026',
            'valor' => 600000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ], $semestre->id);

        $this->assertSame(150000, (int) $mensualidadExacta->fresh()->valor);
        $this->assertSame(200000, (int) $mensualidadResiduo->fresh()->valor);
    }

    public function test_multiples_descuentos_vigentes_en_resumen_e_invalidacion_cache_en_lote(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 10, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);

        $tarifa = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Multi-Descuento',
            'valor' => 300000,
            'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
            'activa' => true,
        ]);

        $desc1 = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $tarifa->id,
            'nombre' => 'Descuento 10%',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 10,
            'fecha_inicio' => '2026-11-01',
            'fecha_fin' => '2026-11-30',
            'enviar_alerta' => true,
            'alerta_alcance' => DescuentoCobro::ALERTA_TODOS,
            'activo' => true,
        ]);

        $desc2 = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $tarifa->id,
            'nombre' => 'Bono Fijo 50k',
            'tipo_valor' => DescuentoCobro::TIPO_MONTO_FIJO,
            'valor' => 50000,
            'fecha_inicio' => '2026-11-01',
            'fecha_fin' => '2026-11-30',
            'enviar_alerta' => true,
            'alerta_alcance' => DescuentoCobro::ALERTA_TODOS,
            'activo' => true,
        ]);

        $resumen = $this->service->cargarResumenEstudiante($this->docenteA, $this->estudiante1->id);
        $cobro = collect($resumen['cobros_pendientes'])->firstWhere('tarifa_cobro_id', $tarifa->id);
        $this->assertNotNull($cobro);
        $this->assertCount(2, $cobro['descuentos_activos']);
        $this->assertSame([$desc2->id, $desc1->id], array_column($cobro['descuentos_activos'], 'id'));

        // Probar invalidación de caché tanto con store array como con database (si la tabla cache existe)
        CobrosService::invalidarCacheNotificacionesEstudiantes([$this->estudiante1->id, $this->estudiante2->id]);

        if (Schema::hasTable('cache')) {
            config(['cache.default' => 'database']);
            Cache::store('database')->put('cobros_badge_notificaciones_estudiante:'.$this->estudiante1->id, 5, 60);
            CobrosService::invalidarCacheNotificacionesEstudiantes([$this->estudiante1->id, $this->estudiante2->id]);
            $this->assertNull(Cache::store('database')->get('cobros_badge_notificaciones_estudiante:'.$this->estudiante1->id));
        }
    }

    public function test_solo_primera_cuota_pendiente_sin_duplicar_totales_preserva_descuentos_y_becas(): void
    {
        $hoy = Carbon::now(CobrosService::ZONA_HORARIA)->toDateString();
        $this->service->alternarModuloActivo($this->docenteA, true);

        // 1. Matrícula $75.000 + Contado $500.000 + Mensualidad dependiente ($125.000 x 4)
        $matricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula S2',
            'valor' => 75000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'permitir_abonos' => true,
            'abono_minimo' => 15000,
            'activa' => true,
        ]);

        $contado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado Semestre 2',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad S2',
            'tarifa_origen_id' => $contado->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 4,
            'activa' => true,
        ]);

        // Verificar que los KPIs y saldo pendiente NO duplican $500.000 contado + $500.000 mensualidades
        // Grupo A1 tiene 2 estudiantes: 2 x ($75.000 + $500.000) = $1.150.000 (NO $2.150.000)
        $dashboard = $this->service->cargarDashboardDocente($this->docenteA);
        $this->assertSame(1150000, (int) $dashboard['kpis']['por_recaudar']);

        $resumenEst1 = $this->service->cargarResumenEstudiante($this->docenteA, $this->estudiante1->id);
        $this->assertSame(575000, (int) $resumenEst1['saldo_pendiente']);
        $this->assertSame(575000, (int) $resumenEst1['valor_total']);

        // En cobros_pendientes solo aparece la PRIMERA cuota de la mensualidad (Cuota 1/4), NO las 4
        $cuotasEnSelector = array_values(array_filter(
            $resumenEst1['cobros_pendientes'],
            static fn (array $c): bool => (int) $c['tarifa_cobro_id'] === (int) $mensualidad->id
        ));
        $this->assertCount(1, $cuotasEnSelector);
        $this->assertStringContainsString('Cuota 1/4', $cuotasEnSelector[0]['etiqueta_concepto']);

        // Pagar matrícula mínima para habilitar pagos y pagar Cuota 1/4
        $cobroMat1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $matricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMat1->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 15000,
            'fecha_pago' => $hoy,
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cuotasEnSelector[0]['id'],
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 125000,
            'fecha_pago' => $hoy,
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        // Tras pagar Cuota 1/4: se elimina cobro impago de Contado y en el selector aparece SOLO Cuota 2/4
        $this->assertDatabaseMissing('cobros_estudiantes', [
            'tarifa_cobro_id' => $contado->id,
            'estudiante_id' => $this->estudiante1->id,
            'pagado' => 0,
        ]);

        $resumenEst1Despues = $this->service->cargarResumenEstudiante($this->docenteA, $this->estudiante1->id);
        $cuotasSelector2 = array_values(array_filter(
            $resumenEst1Despues['cobros_pendientes'],
            static fn (array $c): bool => (int) $c['tarifa_cobro_id'] === (int) $mensualidad->id
        ));
        $this->assertCount(1, $cuotasSelector2);
        $this->assertStringContainsString('Cuota 2/4', $cuotasSelector2[0]['etiqueta_concepto']);

        // 2. Eliminar una tarifa con descuentos asociados NO borra los descuentos
        $tarifaTemporal = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_OTRO,
            'nombre' => 'Tarifa Temporal Con Descuento',
            'valor' => 80000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ]);

        $descAsociado = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $tarifaTemporal->id,
            'nombre' => 'Descuento Conservado',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 20,
            'fecha_inicio' => $hoy,
            'fecha_fin' => Carbon::now(CobrosService::ZONA_HORARIA)->addDays(15)->toDateString(),
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        $this->service->eliminarTarifa($this->docenteA, $tarifaTemporal->id);
        $this->assertDatabaseMissing('tarifas_cobro', ['id' => $tarifaTemporal->id]);
        $this->assertDatabaseHas('descuentos_cobro', [
            'id' => $descAsociado->id,
            'tarifa_cobro_id' => null,
            'nombre' => 'Descuento Conservado',
        ]);

        // 3. Beca por estudiante: solo aplica al estudiante asignado y rechaza si otro intenta usarla
        $beca = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $mensualidad->id,
            'es_beca' => true,
            'estudiante_id' => $this->estudiante1->id,
            'nombre' => 'Beca Excelencia',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 20,
            'fecha_inicio' => $hoy,
            'fecha_fin' => Carbon::now(CobrosService::ZONA_HORARIA)->addDays(30)->toDateString(),
            'enviar_alerta' => true,
            'activo' => true,
        ]);

        $this->assertTrue((bool) $beca->es_beca);
        $this->assertSame($this->estudiante1->id, (int) $beca->estudiante_id);
        $this->assertDatabaseHas('cobros_notificaciones', [
            'descuento_cobro_id' => $beca->id,
            'estudiante_id' => $this->estudiante1->id,
        ]);
        $this->assertDatabaseMissing('cobros_notificaciones', [
            'descuento_cobro_id' => $beca->id,
            'estudiante_id' => $this->estudiante2->id,
        ]);

        $this->assertSame($beca->id, $this->service->obtenerDescuentoActivoParaConcepto($this->docenteA, $mensualidad->id, $this->estudiante1->id)?->id);
        $this->assertNull($this->service->obtenerDescuentoActivoParaConcepto($this->docenteA, $mensualidad->id, $this->estudiante2->id));
    }

    public function test_fechas_inicio_en_espera_recordatorios_financiar_a_meses_y_estados(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);

        // Concepto base con fecha de inicio futura (01/02/2027) y fin (30/06/2027)
        $contado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Semestre 2027-I',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'fecha_inicio_pagos' => '2027-02-01',
            'fecha_limite' => '2027-06-30',
            'activa' => true,
        ]);

        // Mensualidad dependiente hereda fecha_inicio_pagos = 2027-02-01
        $mensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad 2027-I',
            'tarifa_origen_id' => $contado->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 4,
            'iniciar_alertas_mes_siguiente' => false,
            'recordatorio_automatico' => true,
            'activa' => true,
        ]);

        $this->assertSame('2027-02-01', $mensualidad->fecha_inicio_pagos?->toDateString());

        $cuotasEst1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->get();

        // Primera cuota vence el 05/02/2027 y antes del 01/02/2027 está en_espera
        $this->assertSame('2027-02-05', $cuotasEst1[0]->fecha_vencimiento?->toDateString());
        $this->assertSame(CobroEstudiante::ESTADO_EN_ESPERA, $cuotasEst1[0]->estado);

        // Antes de fecha_inicio_pagos NO se disparan recordatorios automáticos
        $this->assertSame(0, $this->service->procesarRecordatoriosAutomaticosDocente($this->docenteA));

        // Activar "Financiar a meses" para estudiante1
        $this->assertTrue($this->service->actualizarFinanciarAMesesEstudiante($this->docenteA, $this->estudiante1->id, true));
        $this->assertTrue($this->service->obtenerFinanciarAMesesEstudiante($this->docenteA->id, $this->estudiante1->id));

        // Estado consolidado antes de fecha de inicio -> EN_ESPERA
        $dashboardEspera = $this->service->cargarDashboardDocente($this->docenteA);
        $cobrosActivosEst1 = array_values(array_filter(
            $dashboardEspera['cobros'],
            fn (array $c): bool => (int) $c['estudiante_id'] === (int) $this->estudiante1->id
                && ! (bool) $c['excluido_por_plan_dependiente']
        ));
        $this->assertSame(
            CobroEstudiante::ESTADO_EN_ESPERA,
            CobrosService::resolverEstadoConsolidadoEstudiante($cobrosActivosEst1, true)
        );

        // En Registrar Pago siguen apareciendo TODOS los conceptos (Contado y Cuota 1/4 de Mensualidad)
        $resumenEst1 = $this->service->cargarResumenEstudiante($this->docenteA, $this->estudiante1->id);
        $tarifaIdsSelector = array_column($resumenEst1['cobros_pendientes'], 'tarifa_cobro_id');
        $this->assertContains((int) $contado->id, $tarifaIdsSelector);
        $this->assertContains((int) $mensualidad->id, $tarifaIdsSelector);

        // Avanzar al 03/02/2027 (ya comenzó fecha de pagos y faltan 2 días para día límite 05/02/2027)
        Carbon::setTestNow(Carbon::create(2027, 2, 3, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->sincronizarCobrosDocente($this->docenteA);
        $this->assertDatabaseHas('cobros_notificaciones', [
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $mensualidad->id,
            'tipo' => CobroNotificacion::TIPO_RECORDATORIO_MORA,
        ]);

        // Matricular con pago combinado o crear matrícula pagada para permitir pagos
        $matricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula 2027',
            'valor' => 50000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);
        $cobroMat1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $matricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();
        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMat1->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 50000,
            'fecha_pago' => '2027-02-03',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        // Abono parcial en Cuota 1/4 -> estado consolidado ABONO
        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cuotasEst1[0]->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 50000,
            'fecha_pago' => '2027-02-03',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $dashboardAbono = $this->service->cargarDashboardDocente($this->docenteA);
        $cobrosActivosEst1 = array_values(array_filter(
            $dashboardAbono['cobros'],
            fn (array $c): bool => (int) $c['estudiante_id'] === (int) $this->estudiante1->id
                && ! (bool) $c['excluido_por_plan_dependiente']
        ));
        $this->assertSame(
            CobroEstudiante::ESTADO_ABONO,
            CobrosService::resolverEstadoConsolidadoEstudiante($cobrosActivosEst1, true)
        );

        // Completar pago de Cuota 1/4 -> financiado a meses pasa a AL_DIA
        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cuotasEst1[0]->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 75000,
            'fecha_pago' => '2027-02-03',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $dashboardAlDia = $this->service->cargarDashboardDocente($this->docenteA);
        $cobrosActivosEst1 = array_values(array_filter(
            $dashboardAlDia['cobros'],
            fn (array $c): bool => (int) $c['estudiante_id'] === (int) $this->estudiante1->id
                && ! (bool) $c['excluido_por_plan_dependiente']
        ));
        $this->assertSame(
            CobroEstudiante::ESTADO_AL_DIA,
            CobrosService::resolverEstadoConsolidadoEstudiante($cobrosActivosEst1, true)
        );
        $this->assertSame(1, (int) $dashboardAlDia['kpis']['estudiantes_al_dia']);

        // Avanzar después del vencimiento + gracia de Cuota 2/4 (05/03/2027 + 5 días -> 15/03/2027) -> EN_MORA
        Carbon::setTestNow(Carbon::create(2027, 3, 15, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->sincronizarCobrosDocente($this->docenteA);
        $dashboardMora = $this->service->cargarDashboardDocente($this->docenteA);
        $cobrosActivosEst1 = array_values(array_filter(
            $dashboardMora['cobros'],
            fn (array $c): bool => (int) $c['estudiante_id'] === (int) $this->estudiante1->id
                && ! (bool) $c['excluido_por_plan_dependiente']
        ));
        $this->assertSame(
            CobroEstudiante::ESTADO_EN_MORA,
            CobrosService::resolverEstadoConsolidadoEstudiante($cobrosActivosEst1, true)
        );
    }

    public function test_distribucion_matricula_se_suma_a_contado_divide_cuotas_y_mantiene_matricula_pagable(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);

        $matricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula 2026-II',
            'valor' => 75000,
            'abono_minimo' => 15000,
            'permitir_abonos' => true,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $contado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado 2026-II',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad 2026-II',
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

        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 15000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'distribuir_saldo_mensualidades' => true,
            'enviar_recibo' => false,
        ]);

        // Contado recibe +$60.000 -> $560.000
        $cobroContado = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $contado->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();
        $this->assertSame(560000, (int) $cobroContado->valor_original);
        $this->assertSame(560000, (int) $cobroContado->valor_neto);
        $this->assertSame(560000, (int) $cobroContado->saldo);
        $this->assertSame(60000, (int) $cobroContado->cuota_matricula_incluida);

        // Las 4 cuotas se dividen desde $560.000 -> $140.000 cada una
        $cuotas = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->get();
        $this->assertSame([140000, 140000, 140000, 140000], $cuotas->pluck('saldo')->all());
        $this->assertSame([15000, 15000, 15000, 15000], $cuotas->pluck('cuota_matricula_incluida')->all());

        // Matrícula en BD queda al_dia y saldo = 0 para NO duplicar KPIs ni saldos
        $cobroMatricula->refresh();
        $this->assertSame(CobroEstudiante::ESTADO_AL_DIA, $cobroMatricula->estado);
        $this->assertSame(0, (int) $cobroMatricula->saldo);
        $this->assertTrue((bool) $cobroMatricula->distribuir_en_mensualidades);

        $dashboard = $this->service->cargarDashboardDocente($this->docenteA);
        // estudiante1 ($560.000) + estudiante2 ($75.000 matrícula + $500.000 contado = $575.000)
        $this->assertSame(1135000, (int) $dashboard['kpis']['por_recaudar']);

        $resumen = $this->service->cargarResumenEstudiante($this->docenteA, $this->estudiante1->id);
        $this->assertSame(560000, (int) $resumen['saldo_pendiente']);
        $this->assertSame(575000, (int) $resumen['valor_total']);
        $this->assertSame(60000, (int) $resumen['saldo_matricula_distribuido_pendiente']);

        // En cobros_pendientes aparecen Contado ($560.000), Mensualidad Cuota 1/4 ($140.000) y Matrícula ($60.000)
        $itemContado = collect($resumen['cobros_pendientes'])->firstWhere('tarifa_cobro_id', $contado->id);
        $itemMensualidad = collect($resumen['cobros_pendientes'])->firstWhere('tarifa_cobro_id', $mensualidad->id);
        $itemMatricula = collect($resumen['cobros_pendientes'])->firstWhere('tarifa_cobro_id', $matricula->id);

        $this->assertNotNull($itemContado);
        $this->assertSame(560000, (int) $itemContado['saldo']);
        $this->assertSame(60000, (int) $itemContado['cuota_matricula_incluida']);

        $this->assertNotNull($itemMensualidad);
        $this->assertSame(140000, (int) $itemMensualidad['saldo']);
        $this->assertStringContainsString('Cuota 1/4', (string) $itemMensualidad['etiqueta_concepto']);

        $this->assertNotNull($itemMatricula);
        $this->assertSame(60000, (int) $itemMatricula['saldo']);
        $this->assertTrue((bool) $itemMatricula['es_matricula_distribuida_pagable']);
    }

    public function test_pago_independiente_matricula_distribuida_tras_cuota_uno_descuenta_cuotas_restantes(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);

        $matricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Test',
            'valor' => 75000,
            'abono_minimo' => 15000,
            'permitir_abonos' => true,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $contado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado Test',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Test',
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

        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 15000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'distribuir_saldo_mensualidades' => true,
            'enviar_recibo' => false,
        ]);

        $cuota1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->where('numero_cuota', 1)
            ->firstOrFail();

        // Pagar cuota 1/4 ($140.000 = $125.000 + $15.000 matrícula)
        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cuota1->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 140000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $resumenTrasCuota1 = $this->service->cargarResumenEstudiante($this->docenteA, $this->estudiante1->id);
        $this->assertSame(45000, (int) $resumenTrasCuota1['saldo_matricula_distribuido_pendiente']);
        $itemMat45 = collect($resumenTrasCuota1['cobros_pendientes'])->firstWhere('tarifa_cobro_id', $matricula->id);
        $this->assertNotNull($itemMat45);
        $this->assertSame(45000, (int) $itemMat45['saldo']);

        // Pagar los $45.000 restantes de Matrícula por aparte
        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 45000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $cobroMatricula->refresh();
        $this->assertSame(60000, (int) $cobroMatricula->pagado);
        $this->assertSame(0, (int) $cobroMatricula->saldo);

        $cuotasDespues = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->get();
        $this->assertSame([0, 125000, 125000, 125000], $cuotasDespues->pluck('saldo')->all());
        $this->assertSame([0, 0, 0], $cuotasDespues->slice(1)->pluck('cuota_matricula_incluida')->all());
        $this->assertStringNotContainsString('(+cuota matrícula)', (string) $cuotasDespues[1]->etiqueta_concepto);

        $resumenFinal = $this->service->cargarResumenEstudiante($this->docenteA, $this->estudiante1->id);
        $this->assertSame(0, (int) $resumenFinal['saldo_matricula_distribuido_pendiente']);
        $this->assertNull(collect($resumenFinal['cobros_pendientes'])->firstWhere('tarifa_cobro_id', $matricula->id));
        $this->assertSame(200000, (int) $resumenFinal['total_pagado']);
        $this->assertSame(375000, (int) $resumenFinal['saldo_pendiente']);
    }

    public function test_abono_y_pago_total_matricula_distribuida_antes_de_cuotas_reduce_contado_y_mensualidades(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);

        $matricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Abono',
            'valor' => 75000,
            'abono_minimo' => 15000,
            'permitir_abonos' => true,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $contado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado Abono',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Abono',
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

        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 15000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'distribuir_saldo_mensualidades' => true,
            'enviar_recibo' => false,
        ]);

        // Abono parcial de $30.000 sobre Matrícula distribuida
        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 30000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $cobroContado = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $contado->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();
        $this->assertSame(530000, (int) $cobroContado->saldo);
        $this->assertSame(30000, (int) $cobroContado->cuota_matricula_incluida);

        $cuotasParcial = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->pluck('saldo')
            ->all();
        $this->assertSame([132500, 132500, 132500, 132500], $cuotasParcial);

        // Pago total de los $30.000 restantes de Matrícula distribuida
        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMatricula->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 30000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $cobroContado->refresh();
        $this->assertSame(500000, (int) $cobroContado->saldo);
        $this->assertSame(0, (int) $cobroContado->cuota_matricula_incluida);

        $cuotasFinales = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->pluck('saldo')
            ->all();
        $this->assertSame([125000, 125000, 125000, 125000], $cuotasFinales);
    }

    public function test_reconcilia_registros_legados_y_pago_contado_liquida_matricula_distribuida(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);

        $matricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Legada',
            'valor' => 75000,
            'abono_minimo' => 15000,
            'permitir_abonos' => true,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $contado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado Legado',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Legada',
            'tarifa_origen_id' => $contado->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 4,
            'activa' => true,
        ]);

        // Simular estado legado ya persistido en BD (Matrícula con saldo 0 distribuida, 4 cuotas con +$15.000, Contado aún en $500.000)
        CobroEstudiante::query()
            ->where('tarifa_cobro_id', $matricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->update([
                'valor_neto' => 15000,
                'pagado' => 15000,
                'saldo' => 0,
                'estado' => CobroEstudiante::ESTADO_AL_DIA,
                'distribuir_en_mensualidades' => true,
                'saldo_matricula_pendiente_distribuir' => 0,
            ]);

        CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->update([
                'valor_original' => 140000,
                'valor_neto' => 140000,
                'saldo' => 140000,
                'cuota_matricula_incluida' => 15000,
            ]);

        $resumen = $this->service->cargarResumenEstudiante($this->docenteA, $this->estudiante1->id);

        $cobroContado = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $contado->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $this->assertSame(560000, (int) $cobroContado->saldo);
        $this->assertSame(60000, (int) $cobroContado->cuota_matricula_incluida);
        $this->assertSame(60000, (int) $resumen['saldo_matricula_distribuido_pendiente']);

        // Al pagar Contado ($560.000), se liquida Contado, se borran mensualidades impagas y Matrícula desaparece de pendientes
        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroContado->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 560000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $resumenFinal = $this->service->cargarResumenEstudiante($this->docenteA, $this->estudiante1->id);
        $this->assertSame(0, (int) $resumenFinal['saldo_pendiente']);
        $this->assertSame(0, (int) $resumenFinal['saldo_matricula_distribuido_pendiente']);
        $this->assertSame([], $resumenFinal['cobros_pendientes']);
    }

    public function test_beca_sobre_contado_se_hereda_a_mensualidades_respeta_vigencia_y_switch(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);

        $matricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Beca Herencia',
            'valor' => 75000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $contado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado Semestre',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Semestre',
            'tarifa_origen_id' => $contado->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 4,
            'activa' => true,
        ]);

        // Beca del 10% sobre Contado con vigencia de 1 año (2 semestres)
        $beca = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $contado->id,
            'es_beca' => true,
            'estudiante_id' => $this->estudiante1->id,
            'nombre' => 'Beca 10% Semestre',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 10,
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2027-12-01',
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        // Aislamiento: estudiante2 NO recibe la beca
        $this->assertSame($beca->id, $this->service->obtenerDescuentoActivoParaConcepto($this->docenteA, $mensualidad->id, $this->estudiante1->id)?->id);
        $this->assertNull($this->service->obtenerDescuentoActivoParaConcepto($this->docenteA, $mensualidad->id, $this->estudiante2->id));

        // En resumen del estudiante1 la beca aparece tanto en Contado como en Mensualidad Cuota 1/4
        $resumen = $this->service->cargarResumenEstudiante($this->docenteA, $this->estudiante1->id);
        $itemContado = collect($resumen['cobros_pendientes'])->firstWhere('tarifa_cobro_id', $contado->id);
        $itemMensualidad = collect($resumen['cobros_pendientes'])->firstWhere('tarifa_cobro_id', $mensualidad->id);

        $this->assertNotEmpty($itemContado['becas_activas']);
        $this->assertFalse((bool) $itemContado['becas_activas'][0]['heredada_de_origen']);
        $this->assertNotEmpty($itemMensualidad['becas_activas']);
        $this->assertTrue((bool) $itemMensualidad['becas_activas'][0]['heredada_de_origen']);
        $this->assertSame($contado->id, (int) $itemMensualidad['tarifa_origen_id']);

        // Matricular a estudiante1
        $cobroMat = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $matricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();
        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMat->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 75000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $cuotas = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->get();

        // Cuota 1/4 con beca activa -> 10% de $125.000 = $12.500 -> paga $112.500
        $pago1 = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cuotas[0]->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 112500,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'aplicar_descuento' => true,
            'descuento_cobro_id' => $beca->id,
            'enviar_recibo' => false,
        ]);
        $this->assertSame(12500, (int) $pago1->descuento_aplicado_monto);
        $this->assertSame(112500, (int) $pago1->monto);

        // Cuota 2/4 con beca desactivada -> paga $125.000 completo
        $pago2 = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cuotas[1]->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 125000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'aplicar_descuento' => false,
            'enviar_recibo' => false,
        ]);
        $this->assertSame(0, (int) $pago2->descuento_aplicado_monto);
        $this->assertSame(125000, (int) $pago2->monto);

        // Cuota 3/4 con fecha de pago Y vencimiento fuera de vigencia -> ValidationException
        $beca->fecha_inicio = '2025-01-01';
        $beca->fecha_fin = '2025-06-30';
        $beca->save();

        $this->expectException(ValidationException::class);
        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cuotas[2]->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 112500,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'aplicar_descuento' => true,
            'descuento_cobro_id' => $beca->id,
            'enviar_recibo' => false,
        ]);
    }

    public function test_beca_monto_fijo_heredado_se_divide_y_porcentaje_no_aplica_sobre_matricula_distribuida(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);

        $matricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Beca Mat',
            'valor' => 75000,
            'abono_minimo' => 15000,
            'permitir_abonos' => true,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $contado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado Beca Mat',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Beca Mat',
            'tarifa_origen_id' => $contado->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 4,
            'activa' => true,
        ]);

        // Matricular con mínimo $15.000 y distribuir $60.000 -> cada cuota queda en $140.000 ($125.000 + $15.000 matrícula)
        $cobroMat = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $matricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMat->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 15000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'distribuir_saldo_mensualidades' => true,
            'enviar_recibo' => false,
        ]);

        $cuotas = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->get();

        // 1. Beca porcentual 10% sobre Contado: aplica sobre $125.000 (NO sobre $15.000 de matrícula) -> -$12.500 -> paga $127.500
        $becaPct = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $contado->id,
            'es_beca' => true,
            'estudiante_id' => $this->estudiante1->id,
            'nombre' => 'Beca 10% Sin Matrícula',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 10,
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2027-06-30',
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        $pagoPct = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cuotas[0]->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 127500,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'aplicar_descuento' => true,
            'descuento_cobro_id' => $becaPct->id,
            'enviar_recibo' => false,
        ]);
        $this->assertSame(12500, (int) $pagoPct->descuento_aplicado_monto);
        $this->assertSame(127500, (int) $pagoPct->monto);

        // 2. Beca monto fijo $100.000 sobre Contado: se divide entre 4 cuotas -> -$25.000 en cuota 2/4 -> paga $115.000
        $becaFija = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $contado->id,
            'es_beca' => true,
            'estudiante_id' => $this->estudiante1->id,
            'nombre' => 'Beca Fija $100k',
            'tipo_valor' => DescuentoCobro::TIPO_MONTO_FIJO,
            'valor' => 100000,
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2027-06-30',
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        $pagoFija = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cuotas[1]->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 115000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'aplicar_descuento' => true,
            'descuento_cobro_id' => $becaFija->id,
            'enviar_recibo' => false,
        ]);
        $this->assertSame(25000, (int) $pagoFija->descuento_aplicado_monto);
        $this->assertSame(115000, (int) $pagoFija->monto);
    }

    public function test_pago_permite_aplicar_beca_y_descuento_simultaneamente(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);

        $matricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Beca+Desc',
            'valor' => 75000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $contado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado Beca+Desc',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Beca+Desc',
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

        $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMat->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 75000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $beca = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $contado->id,
            'es_beca' => true,
            'estudiante_id' => $this->estudiante1->id,
            'nombre' => 'Beca 10%',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 10,
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2027-12-01',
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        $descuento = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $mensualidad->id,
            'nombre' => 'Descuento 10%',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 10,
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2027-12-01',
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        $cuotas = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->get();

        // 1. Beca 10% (-$12.500) + Descuento 10% (-$12.500) sobre $125.000 -> paga $100.000
        $pago = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cuotas[0]->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 100000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'aplicar_beca' => true,
            'beca_cobro_id' => $beca->id,
            'aplicar_descuento' => true,
            'descuento_cobro_id' => $descuento->id,
            'enviar_recibo' => false,
        ]);

        $this->assertSame(100000, (int) $pago->monto);
        $this->assertSame($descuento->id, (int) $pago->descuento_cobro_id);
        $this->assertSame($beca->id, (int) $pago->beca_cobro_id);
        $this->assertSame(12500, (int) $pago->beca_aplicada_monto);
        $this->assertSame(25000, (int) $pago->descuento_aplicado_monto);

        $cuotas[0]->refresh();
        $this->assertSame(25000, (int) $cuotas[0]->descuento_aplicado);
        $this->assertSame(100000, (int) $cuotas[0]->valor_neto);
        $this->assertSame(0, (int) $cuotas[0]->saldo);
        $this->assertSame(CobroEstudiante::ESTADO_AL_DIA, $cuotas[0]->estado);

        // 2. Tope (cap) + protección de matrícula: Beca 80% + Descuento 50% sobre $125.000 (+ $15.000 matrícula = $140.000)
        // no exceden $125.000 ni invaden la matrícula de $15.000
        $cuotas[1]->valor_original = 140000;
        $cuotas[1]->valor_neto = 140000;
        $cuotas[1]->saldo = 140000;
        $cuotas[1]->cuota_matricula_incluida = 15000;
        $cuotas[1]->save();

        $beca80 = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $contado->id,
            'es_beca' => true,
            'estudiante_id' => $this->estudiante1->id,
            'nombre' => 'Beca 80%',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 80,
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2027-12-01',
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        $desc50 = $this->service->guardarDescuento($this->docenteA, [
            'tarifa_cobro_id' => $mensualidad->id,
            'nombre' => 'Descuento 50%',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 50,
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2027-12-01',
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        $pagoCap = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cuotas[1]->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 15000,
            'fecha_pago' => '2026-12-22',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'aplicar_beca' => true,
            'beca_cobro_id' => $beca80->id,
            'aplicar_descuento' => true,
            'descuento_cobro_id' => $desc50->id,
            'enviar_recibo' => false,
        ]);
        // Beca 80% = $100.000, Descuento acotado = $25.000 (total $125.000, se respeta $15.000 matrícula)
        $this->assertSame(100000, (int) $pagoCap->beca_aplicada_monto);
        $this->assertSame(125000, (int) $pagoCap->descuento_aplicado_monto);
        $this->assertSame(15000, (int) $pagoCap->monto);
    }

    public function test_tarifa_hereda_fechas_automaticas_desde_periodo_activo(): void
    {
        $periodo = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 — 2027',
            'codigo' => 'SEM-1-2027',
            'anio' => 2027,
            'numero_ciclo' => 1,
            'matricula_inicio' => '2027-01-05',
            'matricula_fin' => '2027-01-31',
            'clases_inicio' => '2027-02-01',
            'clases_fin' => '2027-06-12',
            'activo' => true,
        ]);

        $matricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'periodo_id' => $periodo->id,
            'nombre' => 'Matrícula 2027-I',
            'valor' => 100000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $this->assertSame($periodo->id, (int) $matricula->periodo_id);
        $this->assertSame('2027-01-05', $matricula->fecha_inicio_pagos?->toDateString());
        $this->assertSame('2027-01-31', $matricula->fecha_limite?->toDateString());

        $contado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'periodo_id' => $periodo->id,
            'nombre' => 'Pago Contado 2027-I',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $this->assertSame($periodo->id, (int) $contado->periodo_id);
        $this->assertSame('2027-02-01', $contado->fecha_inicio_pagos?->toDateString());
        $this->assertSame('2027-06-12', $contado->fecha_limite?->toDateString());

        $periodoOtroDocente = Periodo::create([
            'docente_id' => $this->docenteB->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre Ajeno 2027',
            'codigo' => 'SEM-AJENO-2027',
            'anio' => 2027,
            'numero_ciclo' => 1,
            'clases_inicio' => '2027-02-01',
            'clases_fin' => '2027-06-12',
            'activo' => true,
        ]);

        try {
            $this->service->guardarTarifa($this->docenteA, [
                'tipo' => TarifaCobro::TIPO_MATRICULA,
                'periodo_id' => $periodoOtroDocente->id,
                'nombre' => 'Matrícula Inválida',
                'valor' => 100000,
                'alcance' => TarifaCobro::ALCANCE_TODOS_GRUPOS,
                'activa' => true,
            ]);
            $this->fail('Se esperaba ValidationException al usar un periodo_id de otro docente.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('periodo_id', $e->errors());
        }
    }

    public function test_mensualidad_iniciar_alertas_mes_siguiente_y_eventos_calendario(): void
    {
        Carbon::setTestNow(Carbon::create(2027, 2, 3, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);

        $periodo = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 — 2027',
            'codigo' => 'SEM-1-2027-CAL',
            'anio' => 2027,
            'numero_ciclo' => 1,
            'clases_inicio' => '2027-02-01',
            'clases_fin' => '2027-06-12',
            'activo' => true,
        ]);

        $contado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'periodo_id' => $periodo->id,
            'nombre' => 'Contado 2027-I',
            'valor' => 400000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad 2027-I',
            'tarifa_origen_id' => $contado->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 4,
            'iniciar_alertas_mes_siguiente' => true,
            'recordatorio_automatico' => true,
            'activa' => true,
        ]);

        $cuotasEst1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->orderBy('numero_cuota')
            ->get();

        $this->assertCount(4, $cuotasEst1);
        $this->assertSame('2027-03-05', $cuotasEst1[0]->fecha_vencimiento?->toDateString());
        $this->assertSame('2027-06-05', $cuotasEst1[3]->fecha_vencimiento?->toDateString());

        // El 2027-02-03 no debe enviarse recordatorio porque las alertas inician el mes siguiente
        $this->assertSame(0, $this->service->procesarRecordatoriosAutomaticosDocente($this->docenteA));

        // El 2027-03-03 sí debe enviarse recordatorio (2 estudiantes en grupoA1)
        Carbon::setTestNow(Carbon::create(2027, 3, 3, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $enviados = $this->service->procesarRecordatoriosAutomaticosDocente($this->docenteA);
        $this->assertSame(2, $enviados);
        $this->assertDatabaseHas('cobros_notificaciones', [
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $this->estudiante1->id,
            'tarifa_cobro_id' => $mensualidad->id,
            'tipo' => CobroNotificacion::TIPO_RECORDATORIO_MORA,
        ]);

        // Verificar los 4 eventos creados en calendario_eventos
        $fechasEsperadas = ['2027-03-05', '2027-04-05', '2027-05-05', '2027-06-05'];
        for ($i = 1; $i <= 4; $i++) {
            $evento = CalendarioEvento::query()
                ->where('origen_tipo', CalendarioEvento::ORIGEN_COBRO_MENSUALIDAD_PREFIJO.$i)
                ->where('origen_id', $mensualidad->id)
                ->first();

            $this->assertNotNull($evento, "Falta evento de calendario para cuota {$i}.");
            $this->assertSame(CalendarioEvento::TIPO_IMPORTANTE, $evento->tipo);
            $this->assertTrue((bool) $evento->es_importante);
            $this->assertSame($fechasEsperadas[$i - 1], $evento->fecha?->toDateString());
        }

        // Desactivar el módulo elimina esos eventos
        $this->service->alternarModuloActivo($this->docenteA, false);
        $this->assertSame(
            0,
            CalendarioEvento::query()
                ->where('origen_id', $mensualidad->id)
                ->where('origen_tipo', 'like', CalendarioEvento::ORIGEN_COBRO_MENSUALIDAD_PREFIJO.'%')
                ->count()
        );

        // Reactivar el módulo vuelve a crearlos
        $this->service->alternarModuloActivo($this->docenteA, true);
        $this->assertSame(
            4,
            CalendarioEvento::query()
                ->where('origen_id', $mensualidad->id)
                ->where('origen_tipo', 'like', CalendarioEvento::ORIGEN_COBRO_MENSUALIDAD_PREFIJO.'%')
                ->count()
        );

        // Eliminar la tarifa los elimina
        $this->service->eliminarTarifa($this->docenteA, $mensualidad->id);
        $this->assertSame(
            0,
            CalendarioEvento::query()
                ->where('origen_id', $mensualidad->id)
                ->where('origen_tipo', 'like', CalendarioEvento::ORIGEN_COBRO_MENSUALIDAD_PREFIJO.'%')
                ->count()
        );
    }

    public function test_calendario_oculta_pagos_mensualidad_de_periodo_futuro(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 1, 10, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $this->service->alternarModuloActivo($this->docenteA, true);

        $periodoFuturo = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 2 — 2027',
            'codigo' => 'SEM-2-2027-FUT',
            'anio' => 2027,
            'numero_ciclo' => 2,
            'clases_inicio' => '2027-08-01',
            'clases_fin' => '2027-12-01',
            'activo' => true,
        ]);

        $contado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'periodo_id' => $periodoFuturo->id,
            'nombre' => 'Contado Futuro 2027-II',
            'valor' => 400000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Futuro 2027-II',
            'tarifa_origen_id' => $contado->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 3,
            'iniciar_alertas_mes_siguiente' => true,
            'activa' => true,
        ]);

        $calendarioService = app(CalendarioService::class);
        $inicioSep = Carbon::create(2027, 9, 1, 0, 0, 0, CobrosService::ZONA_HORARIA);
        $finSep = Carbon::create(2027, 9, 30, 0, 0, 0, CobrosService::ZONA_HORARIA);

        // Antes de que inicie el período (hoy = 2026-01-10), NO aparecen eventos cobro_mensualidad_cuota_*
        $itemsAntes = $calendarioService->obtenerItemsEnRangoParaDocente($this->docenteA, $inicioSep, $finSep);
        $coincidenciasAntes = array_values(array_filter(
            $itemsAntes,
            fn (array $item): bool => str_contains((string) ($item['titulo'] ?? ''), $mensualidad->nombre)
        ));
        $this->assertSame([], $coincidenciasAntes);

        // Una vez iniciado el período (hoy = 2027-08-05), SÍ aparecen y con editable = false
        Carbon::setTestNow(Carbon::create(2027, 8, 5, 10, 0, 0, CobrosService::ZONA_HORARIA));
        $itemsDespues = $calendarioService->obtenerItemsEnRangoParaDocente($this->docenteA, $inicioSep, $finSep);
        $coincidenciasDespues = array_values(array_filter(
            $itemsDespues,
            fn (array $item): bool => str_contains((string) ($item['titulo'] ?? ''), $mensualidad->nombre)
        ));

        $this->assertCount(1, $coincidenciasDespues);
        $this->assertFalse((bool) $coincidenciasDespues[0]['editable']);
        $this->assertSame('2027-09-05', $coincidenciasDespues[0]['fecha']);
    }

    public function test_resumen_estudiante_incluye_etiqueta_selector_con_ciclo_y_anio(): void
    {
        $this->service->alternarModuloActivo($this->docenteA, true);

        $periodoSemestral = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 — 2026',
            'codigo' => 'SEM-1-2026-ETQ',
            'anio' => 2026,
            'numero_ciclo' => 1,
            'clases_inicio' => '2026-02-01',
            'clases_fin' => '2026-06-15',
            'activo' => true,
        ]);

        $periodoCursoCorto = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Curso Corto',
            'tipo_ciclo' => Periodo::TIPO_CURSOS_CORTOS,
            'nombre' => 'Curso Corto — 40h',
            'codigo' => 'CC-40H-2026',
            'anio' => 2026,
            'numero_horas' => 40,
            'tipo_horas' => Periodo::HORAS_FLEXIBLES,
            'clases_inicio' => '2026-03-01',
            'clases_fin' => '2026-04-30',
            'activo' => true,
        ]);

        $matriculaSem = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'periodo_id' => $periodoSemestral->id,
            'nombre' => 'Matrícula Ingeniería',
            'valor' => 120000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $matriculaCurso = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'periodo_id' => $periodoCursoCorto->id,
            'nombre' => 'Matrícula Taller',
            'valor' => 80000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $resumen = $this->service->cargarResumenEstudiante($this->docenteA, $this->estudiante1->id);
        $pendientes = collect($resumen['cobros_pendientes']);

        $itemSem = $pendientes->firstWhere('tarifa_cobro_id', $matriculaSem->id);
        $this->assertNotNull($itemSem);
        $this->assertStringContainsString('Matrícula Ingeniería', (string) $itemSem['etiqueta_selector']);
        $this->assertStringContainsString('Semestre 1 — 2026', (string) $itemSem['etiqueta_selector']);

        $itemCurso = $pendientes->firstWhere('tarifa_cobro_id', $matriculaCurso->id);
        $this->assertNotNull($itemCurso);
        $this->assertStringContainsString('Matrícula Taller', (string) $itemCurso['etiqueta_selector']);
        $this->assertStringContainsString('Flexibles', (string) $itemCurso['etiqueta_selector']);
        $this->assertStringContainsString('2026', (string) $itemCurso['etiqueta_selector']);
    }

    public function test_eliminar_pago_revierte_saldo_descuento_matricula_distribuida_soporte_y_permite_borrar_tarifa(): void
    {
        $this->service->alternarModuloActivo($this->docenteA, true);

        // 1. Pago con descuento + soporte + notificación -> eliminar revierte todo y permite eliminar tarifa
        $matricula = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula Reversión',
            'valor' => 100000,
            'abono_minimo' => 20000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $descuento = DescuentoCobro::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $matricula->id,
            'nombre' => 'Desc 20%',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 20,
            'fecha_inicio' => now(CobrosService::ZONA_HORARIA)->subDays(2)->toDateString(),
            'fecha_fin' => now(CobrosService::ZONA_HORARIA)->addDays(10)->toDateString(),
            'activo' => true,
        ]);

        $cobroMat1 = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $matricula->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();

        $soporte = UploadedFile::fake()->create('soporte.pdf', 20, 'application/pdf');
        $pago1 = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMat1->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 80000,
            'fecha_pago' => now(CobrosService::ZONA_HORARIA)->toDateString(),
            'metodo_pago' => PagoCobro::METODO_TRANSFERENCIA,
            'aplicar_descuento' => true,
            'descuento_cobro_id' => $descuento->id,
            'enviar_recibo' => true,
        ], $soporte);

        $rutaSoporte = $pago1->soporte_ruta;
        $this->assertNotNull($rutaSoporte);
        Storage::disk('public')->assertExists($rutaSoporte);
        $this->assertDatabaseHas('cobros_notificaciones', ['pago_cobro_id' => $pago1->id]);

        // Aislamiento multi-docente: otro docente no puede eliminar este pago
        try {
            $this->service->eliminarPago($this->docenteB, $pago1->id);
            $this->fail('Docente B no debería poder eliminar un pago de Docente A.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('pagos_cobro', ['id' => $pago1->id]);
        }

        // Eliminar como propietario revierte cobro, borra soporte y notificación
        $this->service->eliminarPago($this->docenteA, $pago1->id);

        $this->assertDatabaseMissing('pagos_cobro', ['id' => $pago1->id]);
        $this->assertDatabaseMissing('cobros_notificaciones', ['pago_cobro_id' => $pago1->id]);
        Storage::disk('public')->assertMissing($rutaSoporte);

        $cobroMat1->refresh();
        $this->assertSame(0, (int) $cobroMat1->pagado);
        $this->assertSame(100000, (int) $cobroMat1->saldo);
        $this->assertSame(0, (int) $cobroMat1->descuento_aplicado);
        $this->assertNull($cobroMat1->descuento_cobro_id);

        // 2. Matrícula distribuida en Contado + Mensualidades -> eliminar pago revierte distribución
        $contado = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_PAGO_CONTADO,
            'nombre' => 'Contado Test',
            'valor' => 400000,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'activa' => true,
        ]);

        $mensualidad = $this->service->guardarTarifa($this->docenteA, [
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad Test',
            'tarifa_origen_id' => $contado->id,
            'alcance' => TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            'grupo_id' => $this->grupoA1->id,
            'dia_limite_pago' => 5,
            'numero_cuotas' => 4,
            'activa' => true,
        ]);

        $pagoDist = $this->service->registrarPagoManual($this->docenteA, [
            'estudiante_id' => $this->estudiante1->id,
            'cobro_estudiante_id' => $cobroMat1->id,
            'tipo_pago' => PagoCobro::TIPO_ABONO,
            'monto' => 20000,
            'fecha_pago' => now(CobrosService::ZONA_HORARIA)->toDateString(),
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'distribuir_saldo_mensualidades' => true,
            'enviar_recibo' => false,
        ]);

        $cobroContado = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $contado->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->firstOrFail();
        $this->assertSame(80000, (int) $cobroContado->getAttribute('cuota_matricula_incluida'));
        $this->assertSame(480000, (int) $cobroContado->saldo);

        $this->service->eliminarPago($this->docenteA, $pagoDist->id);

        $cobroMat1->refresh();
        $cobroContado->refresh();
        $this->assertSame(0, (int) $cobroMat1->pagado);
        $this->assertSame(100000, (int) $cobroMat1->saldo);
        $this->assertFalse((bool) $cobroMat1->getAttribute('distribuir_en_mensualidades'));
        $this->assertSame(0, (int) $cobroContado->getAttribute('cuota_matricula_incluida'));
        $this->assertSame(400000, (int) $cobroContado->saldo);

        $cuotasRestauradas = CobroEstudiante::query()
            ->where('tarifa_cobro_id', $mensualidad->id)
            ->where('estudiante_id', $this->estudiante1->id)
            ->get();
        $this->assertSame(400000, (int) $cuotasRestauradas->sum('saldo'));
        $this->assertSame(0, (int) $cuotasRestauradas->sum('cuota_matricula_incluida'));

        // Ahora que no hay pagos registrados, la tarifa se puede eliminar
        $this->service->eliminarTarifa($this->docenteA, $matricula->id);
        $this->assertDatabaseMissing('tarifas_cobro', ['id' => $matricula->id]);
    }
}
