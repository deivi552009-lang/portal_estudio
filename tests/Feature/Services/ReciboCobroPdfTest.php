<?php

namespace Tests\Feature\Services;

use App\Models\DescuentoCobro;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\PagoCobro;
use App\Models\Periodo;
use App\Models\Programa;
use App\Models\Role;
use App\Models\TarifaCobro;
use App\Models\User;
use App\Services\CobrosService;
use App\Services\ProgramaService;
use App\Services\ReciboCobroPdfService;
use App\Support\CobrosPresentacion;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReciboCobroPdfTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private Docente $docente;

    private Estudiante $estudiante;

    private Periodo $cicloSemestral;

    private Periodo $cicloCursoCorto;

    private Programa $progSemestral;

    private Programa $progCurso;

    private CobrosService $cobrosService;

    private ReciboCobroPdfService $pdfService;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 7, 10, 10, 0, 0, 'America/Bogota'));

        CobrosService::resetCacheTablas();
        ProgramaService::resetCacheTablas();
        Grupo::resetCacheColumnas();

        $this->cobrosService = app(CobrosService::class);
        $this->pdfService = app(ReciboCobroPdfService::class);

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->docente = Docente::create([
            'user_id' => User::factory()->create([
                'name' => 'Prof. Laura Méndez',
                'email' => 'laura.doc@example.com',
                'role_id' => $this->rolDocente->id,
            ])->id,
        ]);

        $this->estudiante = Estudiante::create([
            'user_id' => User::factory()->create([
                'name' => 'Andrés Torres',
                'email' => 'andres@example.com',
                'role_id' => $this->rolEstudiante->id,
            ])->id,
        ]);

        $this->cicloSemestral = Periodo::create([
            'docente_id' => $this->docente->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 2 - 2026',
            'codigo' => '2026-2-REC',
            'anio' => 2026,
            'numero_ciclo' => 2,
            'matricula_inicio' => '2026-07-01',
            'matricula_fin' => '2026-07-15',
            'clases_inicio' => '2026-07-20',
            'clases_fin' => '2026-12-05',
            'activo' => true,
        ]);

        $this->cicloCursoCorto = Periodo::create([
            'docente_id' => $this->docente->id,
            'nomenclatura' => 'Curso Corto',
            'tipo_ciclo' => Periodo::TIPO_CURSOS_CORTOS,
            'nombre' => 'Curso Corto 60h',
            'codigo' => '2026-CC60-REC',
            'anio' => 2026,
            'numero_ciclo' => 1,
            'numero_horas' => 60,
            'tipo_horas' => Periodo::HORAS_INTENSIVAS,
            'matricula_inicio' => '2026-07-01',
            'matricula_fin' => '2026-07-15',
            'clases_inicio' => '2026-07-20',
            'clases_fin' => '2026-10-15',
            'activo' => true,
        ]);

        $this->cobrosService->alternarModuloActivo($this->docente, true);

        $programaService = app(ProgramaService::class);
        $this->progSemestral = $programaService->guardarPrograma($this->docente, [
            'nombre' => 'Desarrollo Software',
            'periodo_id' => $this->cicloSemestral->id,
            'cupos_maximos' => 30,
            'duracion_ciclos' => 4,
            'valor_cop' => 500000,
            'modalidad' => Programa::MODALIDAD_VIRTUAL_SINCRONICO,
        ]);

        $this->progCurso = $programaService->guardarPrograma($this->docente, [
            'nombre' => 'Excel Avanzado',
            'periodo_id' => $this->cicloCursoCorto->id,
            'cupos_maximos' => 20,
            'valor_cop' => 200000,
            'modalidad' => Programa::MODALIDAD_PRESENCIAL,
        ]);

        $grupo = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Arquitectura de Software'])->id,
            'docente_id' => $this->docente->id,
            'periodo_id' => $this->cicloSemestral->id,
            'programa_id' => $this->progSemestral->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-07-20',
        ]);
        $grupo->estudiantes()->attach($this->estudiante->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_monto_en_letras_en_espanol_colombiano(): void
    {
        $this->assertSame('Cero pesos', CobrosPresentacion::montoEnLetras(0));
        $this->assertSame('Un peso', CobrosPresentacion::montoEnLetras(1));
        $this->assertSame('Siete mil pesos', CobrosPresentacion::montoEnLetras(7000));
        $this->assertSame('Quince mil pesos', CobrosPresentacion::montoEnLetras(15000));
        $this->assertSame('Veintiún mil pesos', CobrosPresentacion::montoEnLetras(21000));
        $this->assertSame('Cien mil pesos', CobrosPresentacion::montoEnLetras(100000));
        $this->assertSame('Ciento veinticinco mil quinientos pesos', CobrosPresentacion::montoEnLetras(125500));
        $this->assertSame('Un millón de pesos', CobrosPresentacion::montoEnLetras(1000000));
        $this->assertSame('Dos millones quinientos mil pesos', CobrosPresentacion::montoEnLetras(2500000));
        $this->assertSame('Menos siete mil pesos', CobrosPresentacion::montoEnLetras(-7000));
    }

    public function test_recibo_pdf_matricula_semestral_con_beca_y_descuento_oculta_asignaturas(): void
    {
        $tarifaMatricula = $this->cobrosService->guardarTarifa($this->docente, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'periodo_id' => $this->cicloSemestral->id,
            'nombre' => 'Matrícula 2026-2',
            'valor' => 10000,
            'abono_minimo' => 5000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ]);

        $beca = $this->cobrosService->guardarDescuento($this->docente, [
            'tarifa_cobro_id' => $tarifaMatricula->id,
            'es_beca' => true,
            'estudiante_id' => $this->estudiante->id,
            'nombre' => 'Beca Mérito',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 20,
            'fecha_inicio' => '2026-07-01',
            'fecha_fin' => '2026-07-31',
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        $descuento = $this->cobrosService->guardarDescuento($this->docente, [
            'tarifa_cobro_id' => $tarifaMatricula->id,
            'es_beca' => false,
            'nombre' => 'Pronto Pago',
            'tipo_valor' => DescuentoCobro::TIPO_MONTO_FIJO,
            'valor' => 1000,
            'fecha_inicio' => '2026-07-01',
            'fecha_fin' => '2026-07-31',
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        // Valor 10.000 - beca 2.000 (20%) - descuento 1.000 = 7.000
        $pago = $this->cobrosService->registrarPagoManual($this->docente, [
            'estudiante_id' => $this->estudiante->id,
            'tarifa_cobro_id' => $tarifaMatricula->id,
            'programa_id' => $this->progSemestral->id,
            'ciclo_cursando' => 3,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 7000,
            'fecha_pago' => '2026-07-10',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'aplicar_beca' => true,
            'beca_cobro_id' => $beca->id,
            'aplicar_descuento' => true,
            'descuento_cobro_id' => $descuento->id,
            'enviar_recibo' => false,
        ]);

        $datos = $this->pdfService->prepararDatosVista($pago);

        $this->assertTrue($datos['esPagoMatricula']);
        $this->assertFalse($datos['mostrarAsignaturas']);
        $this->assertNull($datos['estudianteAsignaturasTexto']);
        $this->assertSame('Desarrollo Software', $datos['programaNombre']);
        $this->assertSame('Semestre 3 de 4', $datos['programaNivelTexto']);
        $this->assertSame('4 semestres', $datos['programaDuracionTexto']);
        $this->assertSame('Pago total', $datos['tipoPagoEtiqueta']);
        $this->assertSame('$7.000 COP', $datos['montoPagadoTexto']);
        $this->assertSame('Siete mil pesos', $datos['montoPagadoLetras']);
        $this->assertTrue($datos['becaAplicada']);
        $this->assertSame(2000, $datos['becaMonto']);
        $this->assertStringContainsString('Beca Mérito (20%)', $datos['becaNombre']);
        $this->assertTrue($datos['descuentoAplicado']);
        $this->assertSame(1000, $datos['descuentoMonto']);
        $this->assertStringContainsString('Pronto Pago', $datos['descuentoNombre']);
        $this->assertSame(3000, $datos['totalDescontado']);

        $html = view('pdf.recibo-cobro', $datos)->render();
        $this->assertStringContainsString('Desarrollo Software', $html);
        $this->assertStringContainsString('Semestre 3 de 4', $html);
        $this->assertStringContainsString('4 semestres', $html);
        $this->assertStringContainsString('Siete mil pesos', $html);
        $this->assertStringContainsString('Beca Mérito (20%)', $html);
        $this->assertStringContainsString('Pronto Pago', $html);
        $this->assertStringContainsString('Total descontado (beca + descuento)', $html);
        $this->assertStringNotContainsString('Arquitectura de Software', $html);
        $this->assertStringNotContainsString('Asignatura(s):', $html);

        $bytes = $this->pdfService->renderizarBytes($pago);
        $this->assertStringStartsWith('%PDF-', $bytes);
    }

    public function test_recibo_pdf_matricula_curso_corto_sin_beneficios_muestra_no_aplica_y_oculta_asignaturas(): void
    {
        $tarifaMatriculaCurso = $this->cobrosService->guardarTarifa($this->docente, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'periodo_id' => $this->cicloCursoCorto->id,
            'nombre' => 'Matrícula Curso Excel',
            'valor' => 50000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ]);

        $pago = $this->cobrosService->registrarPagoManual($this->docente, [
            'estudiante_id' => $this->estudiante->id,
            'tarifa_cobro_id' => $tarifaMatriculaCurso->id,
            'programa_id' => $this->progCurso->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 50000,
            'fecha_pago' => '2026-07-10',
            'metodo_pago' => PagoCobro::METODO_TRANSFERENCIA,
            'enviar_recibo' => false,
        ]);

        $datos = $this->pdfService->prepararDatosVista($pago);

        $this->assertTrue($datos['esPagoMatricula']);
        $this->assertFalse($datos['mostrarAsignaturas']);
        $this->assertSame('Excel Avanzado', $datos['programaNombre']);
        $this->assertNull($datos['programaNivelTexto']);
        $this->assertSame('60h · Intensivas', $datos['programaDuracionTexto']);
        $this->assertFalse($datos['becaAplicada']);
        $this->assertFalse($datos['descuentoAplicado']);
        $this->assertSame('Cincuenta mil pesos', $datos['montoPagadoLetras']);

        $html = view('pdf.recibo-cobro', $datos)->render();
        $this->assertStringContainsString('Excel Avanzado', $html);
        $this->assertStringContainsString('60h · Intensivas', $html);
        $this->assertStringContainsString('No aplica', $html);
        $this->assertStringContainsString('Cincuenta mil pesos', $html);
        $this->assertStringNotContainsString('Asignatura(s):', $html);
        $this->assertStringNotContainsString('Ciclo cursando:', $html);
        $this->assertStringNotContainsString('Arquitectura de Software', $html);
    }

    public function test_recibo_pdf_pago_semestre_si_muestra_asignaturas_beneficios_y_monto_en_letras(): void
    {
        $tarifaMatricula = $this->cobrosService->guardarTarifa($this->docente, [
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'periodo_id' => $this->cicloSemestral->id,
            'nombre' => 'Matrícula 2026-2',
            'valor' => 50000,
            'alcance' => TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            'activa' => true,
        ]);

        $this->cobrosService->registrarPagoManual($this->docente, [
            'estudiante_id' => $this->estudiante->id,
            'tarifa_cobro_id' => $tarifaMatricula->id,
            'programa_id' => $this->progSemestral->id,
            'ciclo_cursando' => 2,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 50000,
            'fecha_pago' => '2026-07-05',
            'metodo_pago' => PagoCobro::METODO_EFECTIVO,
            'enviar_recibo' => false,
        ]);

        $tarifaSemestre = TarifaCobro::query()
            ->where('docente_id', $this->docente->id)
            ->where('programa_id', $this->progSemestral->id)
            ->where('alcance', TarifaCobro::ALCANCE_PROGRAMA)
            ->firstOrFail();

        $beca = $this->cobrosService->guardarDescuento($this->docente, [
            'tarifa_cobro_id' => $tarifaSemestre->id,
            'es_beca' => true,
            'estudiante_id' => $this->estudiante->id,
            'nombre' => 'Beca Excelencia',
            'tipo_valor' => DescuentoCobro::TIPO_PORCENTAJE,
            'valor' => 10,
            'fecha_inicio' => '2026-07-01',
            'fecha_fin' => '2026-12-31',
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        $descuento = $this->cobrosService->guardarDescuento($this->docente, [
            'tarifa_cobro_id' => $tarifaSemestre->id,
            'es_beca' => false,
            'nombre' => 'Descuento Convenio',
            'tipo_valor' => DescuentoCobro::TIPO_MONTO_FIJO,
            'valor' => 50000,
            'fecha_inicio' => '2026-07-01',
            'fecha_fin' => '2026-12-31',
            'enviar_alerta' => false,
            'activo' => true,
        ]);

        // Valor 500.000 - beca 50.000 (10%) - descuento 50.000 = 400.000
        $pago = $this->cobrosService->registrarPagoManual($this->docente, [
            'estudiante_id' => $this->estudiante->id,
            'tarifa_cobro_id' => $tarifaSemestre->id,
            'tipo_pago' => PagoCobro::TIPO_TOTAL,
            'monto' => 400000,
            'fecha_pago' => '2026-07-10',
            'metodo_pago' => PagoCobro::METODO_NEQUI_DAVIPLATA,
            'aplicar_beca' => true,
            'beca_cobro_id' => $beca->id,
            'aplicar_descuento' => true,
            'descuento_cobro_id' => $descuento->id,
            'enviar_recibo' => false,
        ]);

        $datos = $this->pdfService->prepararDatosVista($pago);

        $this->assertFalse($datos['esPagoMatricula']);
        $this->assertTrue($datos['mostrarAsignaturas']);
        $this->assertStringContainsString('Arquitectura de Software', (string) $datos['estudianteAsignaturasTexto']);
        $this->assertSame('Desarrollo Software', $datos['programaNombre']);
        $this->assertSame('Semestre 2 de 4', $datos['programaNivelTexto']);
        $this->assertSame('Cuatrocientos mil pesos', $datos['montoPagadoLetras']);

        $html = view('pdf.recibo-cobro', $datos)->render();
        $this->assertStringContainsString('Asignatura(s):', $html);
        $this->assertStringContainsString('Arquitectura de Software', $html);
        $this->assertStringContainsString('Beca Excelencia (10%)', $html);
        $this->assertStringContainsString('Descuento Convenio', $html);
        $this->assertStringContainsString('Cuatrocientos mil pesos', $html);

        $bytes = $this->pdfService->renderizarBytes($pago);
        $this->assertStringStartsWith('%PDF-', $bytes);
    }
}
