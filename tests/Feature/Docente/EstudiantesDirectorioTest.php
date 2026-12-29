<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\Estudiantes;
use App\Models\Actividad;
use App\Models\ActividadRespuesta;
use App\Models\Asistencia;
use App\Models\Calificacion;
use App\Models\CobroEstudiante;
use App\Models\ConfiguracionCobro;
use App\Models\Docente;
use App\Models\DocenteEstudiante;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Periodo;
use App\Models\PeriodoAcademico;
use App\Models\Programa;
use App\Models\ProgramaEstudiante;
use App\Models\Role;
use App\Models\TarifaCobro;
use App\Models\User;
use App\Services\CobrosService;
use App\Services\EstudiantesDirectorioService;
use App\Services\Ia\DTOs\RespuestaIa;
use App\Services\Ia\DTOs\UsoIa;
use App\Services\Ia\EnrutadorProveedorIaService;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;
use App\Services\Importacion\LectorHojaCalculoService;
use App\Services\ProgramaService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class EstudiantesDirectorioTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $userDocenteA;

    private Docente $docenteA;

    private User $userDocenteB;

    private Docente $docenteB;

    private Periodo $periodoA;

    private Programa $programaWeb;

    private Grupo $grupoWeb;

    private Grupo $grupoBd;

    private Grupo $grupoRedes;

    protected function setUp(): void
    {
        parent::setUp();

        CobrosService::resetCacheTablas();
        ProgramaService::resetCacheTablas();
        EstudiantesDirectorioService::resetCacheTablas();
        Grupo::resetCacheColumnas();

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        PeriodoAcademico::create([
            'semestre' => 1,
            'anio' => 2027,
            'activo' => true,
        ]);

        $this->userDocenteA = User::factory()->create([
            'name' => 'Prof. Ana Prueba',
            'email' => 'ana.prof@example.com',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->userDocenteA->id]);

        $this->userDocenteB = User::factory()->create([
            'name' => 'Prof. Luis Ajeno',
            'email' => 'luis.prof@example.com',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->userDocenteB->id]);

        $this->periodoA = Periodo::create([
            'docente_id' => $this->docenteA->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 - 2027',
            'codigo' => '2027-1',
            'anio' => 2027,
            'numero_ciclo' => 1,
            'tipo_matricula' => Periodo::MATRICULA_FECHAS_FIJAS,
            'clases_inicio' => '2027-01-15',
            'clases_fin' => '2027-06-30',
            'activo' => true,
            'configuracion_reglas' => [
                'academico' => ['nota_minima_aprobatoria' => 3.0],
            ],
        ]);

        $this->programaWeb = Programa::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoA->id,
            'nombre' => 'Programación Web',
            'cupos_maximos' => 30,
            'duracion_ciclos' => 6,
            'valor_cop' => 500000,
            'modalidad' => Programa::MODALIDAD_VIRTUAL_SINCRONICO,
            'activo' => true,
        ]);

        $matWeb = Materia::create(['nombre' => 'Desarrollo Web']);
        $matBd = Materia::create(['nombre' => 'Bases de datos']);
        $matRedes = Materia::create(['nombre' => 'Redes I']);

        $this->grupoWeb = Grupo::create([
            'materia_id' => $matWeb->id,
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoA->id,
            'programa_id' => $this->programaWeb->id,
            'semestre' => 1,
            'anio' => 2027,
            'fecha_creacion' => '2027-01-20',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '10:00:00',
            'jornada' => 'Diurna',
            'dia_clase' => 'Lunes',
            'estado' => Grupo::ESTADO_ACTIVO,
        ]);

        $this->grupoBd = Grupo::create([
            'materia_id' => $matBd->id,
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoA->id,
            'programa_id' => $this->programaWeb->id,
            'semestre' => 1,
            'anio' => 2027,
            'fecha_creacion' => '2027-01-20',
            'hora_inicio' => '10:00:00',
            'hora_fin' => '12:00:00',
            'jornada' => 'Diurna',
            'dia_clase' => 'Martes',
            'estado' => Grupo::ESTADO_ACTIVO,
        ]);

        $this->grupoRedes = Grupo::create([
            'materia_id' => $matRedes->id,
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoA->id,
            'programa_id' => $this->programaWeb->id,
            'semestre' => 1,
            'anio' => 2027,
            'fecha_creacion' => '2027-01-20',
            'hora_inicio' => '14:00:00',
            'hora_fin' => '16:00:00',
            'jornada' => 'Diurna',
            'dia_clase' => 'Miércoles',
            'estado' => Grupo::ESTADO_ACTIVO,
        ]);
    }

    private function crearEstudiante(
        string $nombre,
        string $email,
        ?string $doc = null,
        ?string $celular = null,
        string $tipoDoc = 'CC'
    ): Estudiante {
        $user = User::factory()->create([
            'name' => $nombre,
            'email' => $email,
            'role_id' => $this->rolEstudiante->id,
        ]);

        return Estudiante::create([
            'user_id' => $user->id,
            'tipo_documento' => $doc !== null ? $tipoDoc : null,
            'documento_identidad' => $doc,
            'celular' => $celular,
            'telefono' => $celular,
        ]);
    }

    public function test_control_de_acceso_y_aislamiento_entre_docentes(): void
    {
        $this->get('/docente/estudiantes')->assertRedirect('/login');

        $estA = $this->crearEstudiante('Juan Perez', 'juan@aula.edu', '1039284102', '3124567890');
        $this->grupoWeb->estudiantes()->attach($estA->id);

        $this->actingAs($estA->user)
            ->get('/docente/estudiantes')
            ->assertForbidden();

        // Estudiante del docente B
        $estB = $this->crearEstudiante('Pedro Ajeno', 'pedro.ajeno@aula.edu', '999999999', '3000000000');
        DocenteEstudiante::create([
            'docente_id' => $this->docenteB->id,
            'estudiante_id' => $estB->id,
            'estado_matricula' => DocenteEstudiante::ESTADO_MATRICULADO,
        ]);

        Livewire::actingAs($this->userDocenteA)
            ->test(Estudiantes::class)
            ->assertStatus(200)
            ->assertSee('Juan Perez')
            ->assertDontSee('Pedro Ajeno');

        $service = app(EstudiantesDirectorioService::class);
        $this->expectException(AuthorizationException::class);
        $service->cargarPerfilRapido($this->docenteA, $estB->id, $this->periodoA->id);
    }

    public function test_modo_cobros_activo_muestra_programa_matricula_cuenta_y_estado_academico(): void
    {
        ConfiguracionCobro::create([
            'docente_id' => $this->docenteA->id,
            'modulo_activo' => true,
        ]);

        $tarifaMat = TarifaCobro::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoA->id,
            'programa_id' => $this->programaWeb->id,
            'tipo' => TarifaCobro::TIPO_MATRICULA,
            'nombre' => 'Matrícula 2027-1',
            'valor' => 500000,
            'alcance' => TarifaCobro::ALCANCE_PROGRAMA,
            'activa' => true,
        ]);

        $tarifaMens = TarifaCobro::create([
            'docente_id' => $this->docenteA->id,
            'periodo_id' => $this->periodoA->id,
            'programa_id' => $this->programaWeb->id,
            'tipo' => TarifaCobro::TIPO_MENSUALIDAD,
            'nombre' => 'Mensualidad 1',
            'valor' => 250000,
            'alcance' => TarifaCobro::ALCANCE_PROGRAMA,
            'activa' => true,
        ]);

        $estAlDia = $this->crearEstudiante('Juan David Perez', 'juan@aula.edu', '1039284102', '3124567890');
        $estMora = $this->crearEstudiante('Carlos Ruiz', 'carlos@aula.edu', '1053412304', '3206549870');
        $estPre = $this->crearEstudiante('Laura Preinscrita', 'laura@aula.edu', '1061234567', '3109876543');
        $estEgr = $this->crearEstudiante('Sofia Egresada', 'sofia@aula.edu', '1019876543', '3145551234');
        $estRet = $this->crearEstudiante('Diego Retirado', 'diego@aula.edu', '1022456789', '3184321098');
        $estSinMat = $this->crearEstudiante('Ana Sin Matricula', 'ana.sin@aula.edu', '1099888777', '3012223344');

        foreach ([$estAlDia, $estMora] as $est) {
            $this->grupoWeb->estudiantes()->attach($est->id);
            $this->grupoBd->estudiantes()->attach($est->id);

            ProgramaEstudiante::create([
                'docente_id' => $this->docenteA->id,
                'programa_id' => $this->programaWeb->id,
                'estudiante_id' => $est->id,
                'periodo_id' => $this->periodoA->id,
                'ciclo_cursando' => 4,
                'matriculado_at' => now(),
            ]);
        }

        // Cobros Al día
        CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaMat->id,
            'estudiante_id' => $estAlDia->id,
            'etiqueta_concepto' => 'Matrícula 2027-1',
            'valor_original' => 500000,
            'valor_neto' => 500000,
            'pagado' => 500000,
            'saldo' => 0,
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);

        // Cobros En mora (matricula pagada, mensualidad vencida)
        CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaMat->id,
            'estudiante_id' => $estMora->id,
            'etiqueta_concepto' => 'Matrícula 2027-1',
            'valor_original' => 500000,
            'valor_neto' => 500000,
            'pagado' => 500000,
            'saldo' => 0,
            'estado' => CobroEstudiante::ESTADO_AL_DIA,
        ]);
        CobroEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'tarifa_cobro_id' => $tarifaMens->id,
            'estudiante_id' => $estMora->id,
            'etiqueta_concepto' => 'Mensualidad 1',
            'valor_original' => 250000,
            'valor_neto' => 250000,
            'pagado' => 0,
            'saldo' => 250000,
            'estado' => CobroEstudiante::ESTADO_EN_MORA,
        ]);

        // Vínculos con los otros estados de matrícula
        DocenteEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $estPre->id,
            'programa_id' => $this->programaWeb->id,
            'estado_matricula' => DocenteEstudiante::ESTADO_PREINSCRITO,
            'periodo_id' => $this->periodoA->id,
        ]);
        DocenteEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $estEgr->id,
            'programa_id' => $this->programaWeb->id,
            'estado_matricula' => DocenteEstudiante::ESTADO_EGRESADO,
            'periodo_id' => $this->periodoA->id,
        ]);
        DocenteEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $estRet->id,
            'programa_id' => $this->programaWeb->id,
            'estado_matricula' => DocenteEstudiante::ESTADO_RETIRADO,
            'periodo_id' => $this->periodoA->id,
        ]);
        DocenteEstudiante::create([
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $estSinMat->id,
            'programa_id' => $this->programaWeb->id,
            'estado_matricula' => DocenteEstudiante::ESTADO_SIN_MATRICULA,
            'periodo_id' => $this->periodoA->id,
        ]);

        // Evaluaciones y notas (Juan aprueba 2 materias, Carlos reprueba 2 materias)
        $evWeb = Evaluacion::create(['grupo_id' => $this->grupoWeb->id, 'nombre' => 'P1', 'tipo' => 'parcial', 'porcentaje' => 100]);
        $evBd = Evaluacion::create(['grupo_id' => $this->grupoBd->id, 'nombre' => 'P1', 'tipo' => 'parcial', 'porcentaje' => 100]);

        Calificacion::create(['evaluacion_id' => $evWeb->id, 'estudiante_id' => $estAlDia->id, 'nota' => 4.6]);
        Calificacion::create(['evaluacion_id' => $evBd->id, 'estudiante_id' => $estAlDia->id, 'nota' => 4.4]);

        Calificacion::create(['evaluacion_id' => $evWeb->id, 'estudiante_id' => $estMora->id, 'nota' => 2.5]);
        Calificacion::create(['evaluacion_id' => $evBd->id, 'estudiante_id' => $estMora->id, 'nota' => 2.8]);

        Livewire::actingAs($this->userDocenteA)
            ->test(Estudiantes::class)
            ->assertSee('Programación Web')
            ->assertSee('Sem. 4')
            ->assertSee('Matriculado')
            ->assertSee('Sin matrícula')
            ->assertSee('Preinscrito')
            ->assertSee('Egresado')
            ->assertSee('Retirado')
            ->assertSee('Al día')
            ->assertSee('En mora')
            ->assertSee('En espera')
            ->assertSee('Materias reprobadas: 0')
            ->assertSee('Materias reprobadas: 2')
            ->assertSee('Promedio: 4.50')
            ->assertSee('Promedio: 2.65')
            // Filtro en mora
            ->call('cambiarEstadoFiltro', 'en_mora')
            ->assertSee('Carlos Ruiz')
            ->assertDontSee('Juan David Perez')
            // Modal editar muestra semestre como etiqueta no editable y conserva ciclo_cursando
            ->call('abrirModalEditar', $estMora->id)
            ->assertSee('Sem. 4')
            ->assertSee('Solo se cambia desde Matrícula')
            ->set('editarCelular', '3209998877')
            ->call('guardarEdicionEstudiante');

        $this->assertDatabaseHas('programa_estudiantes', [
            'estudiante_id' => $estMora->id,
            'programa_id' => $this->programaWeb->id,
            'ciclo_cursando' => 4,
        ]);
    }

    public function test_modo_cobros_desactivado_muestra_dos_asignaturas_ver_mas_ciclo_y_promedio(): void
    {
        ConfiguracionCobro::create([
            'docente_id' => $this->docenteA->id,
            'modulo_activo' => false,
        ]);

        $est = $this->crearEstudiante('Maria Gomez', 'maria@aula.edu', '1042855912', '3157891234');
        $this->grupoWeb->estudiantes()->attach($est->id);
        $this->grupoBd->estudiantes()->attach($est->id);
        $this->grupoRedes->estudiantes()->attach($est->id);

        $evWeb = Evaluacion::create(['grupo_id' => $this->grupoWeb->id, 'nombre' => 'P1', 'tipo' => 'parcial', 'porcentaje' => 50]);
        $evWeb2 = Evaluacion::create(['grupo_id' => $this->grupoWeb->id, 'nombre' => 'P2', 'tipo' => 'parcial', 'porcentaje' => 50]);
        // Solo P1 calificada, P2 es null -> no debe contarse como 0
        Calificacion::create(['evaluacion_id' => $evWeb->id, 'estudiante_id' => $est->id, 'nota' => 4.0]);
        Calificacion::create(['evaluacion_id' => $evWeb2->id, 'estudiante_id' => $est->id, 'nota' => null]);

        Livewire::actingAs($this->userDocenteA)
            ->test(Estudiantes::class)
            ->assertSee('Maria Gomez')
            ->assertSee('Desarrollo Web')
            ->assertSee('Bases de datos')
            ->assertSee('Ver más (+1)')
            ->assertSee('4.00')
            ->assertSee('Semestre 1 - 2027')
            ->assertDontSee('En mora (Cobros)')
            ->assertDontSee('Estado de Cuenta');
    }

    public function test_buscador_vistas_y_perfil_rapido_con_observacion(): void
    {
        $est = $this->crearEstudiante('Juan David Perez', 'juan.david@aula.edu', '1039284102', '3124567890');
        $this->grupoWeb->estudiantes()->attach($est->id);

        Asistencia::create([
            'grupo_id' => $this->grupoWeb->id,
            'estudiante_id' => $est->id,
            'fecha' => '2027-02-01',
            'presente' => 'presente',
        ]);

        $actividad = Actividad::create([
            'grupo_id' => $this->grupoWeb->id,
            'titulo' => 'Taller Factura',
            'tipo' => 'taller',
            'fecha_limite' => '2027-02-15',
            'hora_limite' => '23:59:00',
        ]);
        ActividadRespuesta::create([
            'actividad_id' => $actividad->id,
            'estudiante_id' => $est->id,
            'asunto' => 'Entrega',
            'respuesta' => 'Adjunto solución',
            'archivo' => 'entregas/taller.pdf',
        ]);

        $componente = Livewire::actingAs($this->userDocenteA)
            ->test(Estudiantes::class)
            // Búsqueda por documento con puntos
            ->set('busqueda', '1.039.284.102')
            ->assertSee('Juan David Perez')
            // Búsqueda por celular con espacios
            ->set('busqueda', '312 456 7890')
            ->assertSee('Juan David Perez')
            // Búsqueda por correo
            ->set('busqueda', 'juan.david@aula.edu')
            ->assertSee('Juan David Perez')
            // Búsqueda sin coincidencia
            ->set('busqueda', 'inexistente@xyz.com')
            ->assertSee('No hay estudiantes para mostrar')
            ->set('busqueda', '')
            // Cambio a vista mosaico / grande
            ->call('cambiarVistaTipo', 'tarjetas')
            ->call('cambiarVistaTamano', 'grande')
            ->assertSee('Perfiles de Estudiantes')
            // Abrir vista rápida lateral
            ->call('seleccionarEstudiante', $est->id)
            ->assertSee('CC 1.039.284.102')
            ->assertSee('312 456 7890')
            ->assertSee('Taller Factura')
            ->assertSee('100.0%')
            // Agregar observación a la bitácora
            ->call('abrirFormObservacion')
            ->set('observacionTipo', 'academica')
            ->set('observacionContenido', 'Excelente participación en clase.')
            ->call('guardarObservacion')
            ->assertSee('Excelente participación en clase.');

        $this->assertDatabaseHas('estudiante_observaciones', [
            'docente_id' => $this->docenteA->id,
            'estudiante_id' => $est->id,
            'tipo' => 'academica',
            'contenido' => 'Excelente participación en clase.',
        ]);

        // Editar documento y celular desde el modal
        $componente
            ->call('abrirModalEditar', $est->id)
            ->set('editarDocumento', '1040000111')
            ->set('editarCelular', '3001112233')
            ->call('guardarEdicionEstudiante');

        $this->assertDatabaseHas('estudiantes', [
            'id' => $est->id,
            'documento_identidad' => '1040000111',
            'celular' => '3001112233',
        ]);
    }

    public function test_crear_estudiante_nuevo_y_rechazar_correo_de_otro_rol(): void
    {
        Livewire::actingAs($this->userDocenteA)
            ->test(Estudiantes::class)
            ->call('abrirModalCrear')
            ->set('nuevoNombre', 'Andres Nuevo')
            ->set('nuevoEmail', 'andres.nuevo@aula.edu')
            ->set('nuevoTipoDocumento', 'CC')
            ->set('nuevoDocumento', '1020304050')
            ->set('nuevoCelular', '3112223344')
            ->set('nuevoGrupoIds', [(string) $this->grupoWeb->id])
            ->call('crearEstudiante')
            ->assertHasNoErrors()
            ->assertSee('Andres Nuevo');

        $userCreado = User::where('email', 'andres.nuevo@aula.edu')->first();
        $this->assertNotNull($userCreado);
        $this->assertSame($this->rolEstudiante->id, $userCreado->role_id);
        $this->assertDatabaseHas('estudiantes', [
            'user_id' => $userCreado->id,
            'documento_identidad' => '1020304050',
            'celular' => '3112223344',
        ]);

        // Rechaza correo perteneciente a un docente
        Livewire::actingAs($this->userDocenteA)
            ->test(Estudiantes::class)
            ->call('abrirModalCrear')
            ->set('nuevoNombre', 'Intento Docente')
            ->set('nuevoEmail', 'luis.prof@example.com')
            ->call('crearEstudiante')
            ->assertHasErrors(['nuevoEmail']);
    }

    public function test_descarga_plantilla_xlsx_valida_y_con_nosniff(): void
    {
        $respuesta = $this->actingAs($this->userDocenteA)
            ->get(route('docente.estudiantes.plantilla'));

        $respuesta->assertOk();
        $respuesta->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $respuesta->headers->get('Content-Type'));

        $tmp = tempnam(sys_get_temp_dir(), 'test_plantilla_');
        file_put_contents($tmp, $respuesta->getContent());

        $leido = app(LectorHojaCalculoService::class)->leerArchivo($tmp, 'xlsx');
        @unlink($tmp);

        $this->assertNotEmpty($leido['encabezados']);
        $this->assertCount(2, $leido['filas']);
    }

    public function test_importacion_estandar_sin_ia_con_csv_y_xlsx(): void
    {
        config(['ia.habilitado' => false]);

        $csv = "Nombre completo;Correo;Tipo documento;Documento;Celular;Asignatura\n"
            ."Elena CSV;elena.csv@aula.edu;CC;1077111222;3101112233;Desarrollo Web\n"
            ."Sin Correo;;CC;1077333444;3104445566;Desarrollo Web\n";

        $archivoCsv = UploadedFile::fake()->createWithContent('estudiantes.csv', $csv);

        Livewire::actingAs($this->userDocenteA)
            ->test(Estudiantes::class)
            ->call('abrirModalImportar')
            ->set('archivoImportacion', $archivoCsv)
            ->call('analizarArchivoImportacion')
            ->assertSee('Importación estándar sin asistencia de IA')
            ->call('confirmarImportacionExcel');

        $this->assertDatabaseHas('users', ['email' => 'elena.csv@aula.edu']);
        $this->assertDatabaseHas('estudiantes', ['documento_identidad' => '1077111222']);

        // También probar .xlsx real generado por el lector
        $bytes = app(LectorHojaCalculoService::class)->generarPlantillaXlsxBytes(false);
        $archivoXlsx = UploadedFile::fake()->createWithContent('estudiantes.xlsx', $bytes);

        Livewire::actingAs($this->userDocenteA)
            ->test(Estudiantes::class)
            ->call('abrirModalImportar')
            ->set('archivoImportacion', $archivoXlsx)
            ->call('analizarArchivoImportacion')
            ->assertSee('Juan David Perez')
            ->call('confirmarImportacionExcel');

        $this->assertDatabaseHas('users', ['email' => 'juan.ejemplo@aula.edu']);
    }

    public function test_importacion_asistida_con_ia_mapea_columnas_y_hace_fallback_si_falla(): void
    {
        config(['ia.habilitado' => true]);
        $this->userDocenteA->forceFill(['email_verified_at' => now()])->save();

        $mockIa = Mockery::mock(EnrutadorProveedorIaService::class);
        $mockIa->shouldReceive('resolverRutaParaOperacion')
            ->andReturn(['proveedor' => 'openai', 'modelo' => 'gpt-6-luna', 'modelos_fallback' => []]);
        $mockIa->shouldReceive('enviar')
            ->once()
            ->andReturn(new RespuestaIa(
                contenido: json_encode([
                    'mapeo' => [
                        'nombre' => 0,
                        'correo' => 1,
                        'documento' => 2,
                        'celular' => 3,
                    ],
                    'advertencias' => ['Columna Tel. mapeada a celular'],
                ]),
                proveedor: 'openai',
                modelo: 'gpt-6-luna',
                uso: new UsoIa(50, 20, 70),
            ));
        $this->app->instance(EnrutadorProveedorIaService::class, $mockIa);

        $csvRaro = "Alumno_X,Mail_Contacto,ID_Col,Tel_WA\n"
            ."Mateo IA,mateo.ia@aula.edu,CC 1088555666,3156667788\n";
        $archivo = UploadedFile::fake()->createWithContent('raro.csv', $csvRaro);

        Livewire::actingAs($this->userDocenteA)
            ->test(Estudiantes::class)
            ->call('abrirModalImportar')
            ->set('archivoImportacion', $archivo)
            ->call('analizarArchivoImportacion')
            ->assertSee('Columnas verificadas y alineadas con asistencia de IA.')
            ->assertSee('Mateo IA')
            ->call('confirmarImportacionExcel');

        $this->assertDatabaseHas('users', ['email' => 'mateo.ia@aula.edu']);
        $this->assertDatabaseHas('estudiantes', [
            'tipo_documento' => 'CC',
            'documento_identidad' => '1088555666',
            'celular' => '3156667788',
        ]);

        // Fallback cuando el proveedor de IA falla
        $mockIaFallo = Mockery::mock(EnrutadorProveedorIaService::class);
        $mockIaFallo->shouldReceive('resolverRutaParaOperacion')
            ->andReturn(['proveedor' => 'openai', 'modelo' => 'gpt-6-luna', 'modelos_fallback' => []]);
        $mockIaFallo->shouldReceive('enviar')
            ->once()
            ->andThrow(new ErrorProveedorIaException('Timeout', ErrorProveedorIaException::CATEGORIA_RECUPERABLE, 'openai'));
        $this->app->instance(EnrutadorProveedorIaService::class, $mockIaFallo);

        $csvNormal = "Nombre,Correo,Documento,Celular\n"
            ."Lucia Fallback,lucia.fb@aula.edu,1099111222,3120001122\n";
        $archivo2 = UploadedFile::fake()->createWithContent('normal.csv', $csvNormal);

        Livewire::actingAs($this->userDocenteA)
            ->test(Estudiantes::class)
            ->call('abrirModalImportar')
            ->set('archivoImportacion', $archivo2)
            ->call('analizarArchivoImportacion')
            ->assertSee('se aplicó la importación estándar automáticamente')
            ->assertSee('Lucia Fallback')
            ->call('confirmarImportacionExcel');

        $this->assertDatabaseHas('users', ['email' => 'lucia.fb@aula.edu']);
    }
}
