<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\ConfiguracionInasistencias;
use App\Models\Asistencia;
use App\Models\ConfiguracionInasistencia;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\ConfiguracionInasistenciasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class ConfiguracionInasistenciasTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $usuarioDocente;

    private Docente $docente;

    private User $otroUsuarioDocente;

    private Docente $otroDocente;

    private User $usuarioEstudiante;

    private Estudiante $estudiante;

    private Grupo $grupoUno;

    private Grupo $grupoDos;

    private Grupo $grupoAjeno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocente = User::factory()->create([
            'name' => 'Elena Martínez',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docente = Docente::create(['user_id' => $this->usuarioDocente->id]);

        $this->otroUsuarioDocente = User::factory()->create([
            'name' => 'Carlos Ramírez',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->otroDocente = Docente::create(['user_id' => $this->otroUsuarioDocente->id]);

        $this->grupoUno = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Bases de Datos'])->id,
            'docente_id' => $this->docente->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-08-01',
        ]);

        $this->grupoDos = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Redes de Datos'])->id,
            'docente_id' => $this->docente->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-08-01',
        ]);

        $this->grupoAjeno = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Compiladores'])->id,
            'docente_id' => $this->otroDocente->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-08-01',
        ]);

        $this->usuarioEstudiante = User::factory()->create([
            'name' => 'Estudiante Invitado',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante = Estudiante::create(['user_id' => $this->usuarioEstudiante->id]);
        $this->grupoUno->estudiantes()->attach($this->estudiante->id);
    }

    public function test_control_de_acceso_y_pie_de_menu_en_layout_docente(): void
    {
        $this->get(route('docente.configuracion.inasistencias'))
            ->assertRedirect(route('login'));

        $this->actingAs($this->usuarioEstudiante)
            ->get(route('docente.configuracion.inasistencias'))
            ->assertForbidden();

        $usuarioDocenteSinPerfil = User::factory()->create([
            'name' => 'Docente Sin Perfil',
            'role_id' => $this->rolDocente->id,
        ]);

        $this->actingAs($usuarioDocenteSinPerfil)
            ->get(route('docente.configuracion.inasistencias'))
            ->assertForbidden();

        $this->actingAs($this->usuarioDocente)
            ->get(route('docente.configuracion.inasistencias'))
            ->assertOk()
            ->assertSee('Configuración de Inasistencias y Alertas de Riesgo')
            ->assertSee($this->usuarioDocente->name)
            ->assertSee('Docente · Plan Premium')
            ->assertSee('id="btn-menu-configuracion-docente"', false)
            ->assertSee('Configuración de Inasistencias')
            ->assertSee(route('docente.configuracion.inasistencias'), false)
            ->assertSee('Ponderaciones de notas')
            ->assertSee(route('docente.configuracion'), false)
            ->assertDontSee('Ponderaciones de Notas (P1-P4, A)')
            ->assertSee('Cuenta y Perfil')
            ->assertSee(route('profile.edit'), false)
            ->assertSee('Cerrar sesión')
            ->assertSee(route('logout'), false);
    }

    public function test_valores_por_defecto_y_simulacion_de_ejemplo_reactiva(): void
    {
        $this->actingAs($this->usuarioDocente);

        $componente = Livewire::test(ConfiguracionInasistencias::class)
            ->assertSet('limiteAlerta', 3)
            ->assertSet('limiteCritico', 4)
            ->assertSet('tratamientoExcusas', ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA)
            ->assertSet('notificarEstudiante', true)
            ->assertSet('umbralNotificarEstudiante', 2)
            ->assertSet('alertarCoordinacion', true)
            ->assertSee('Datos de ejemplo')
            ->assertSee('Carlos Mendoza')
            ->assertSee('Sofía Ramírez')
            ->assertSee('Mateo López')
            ->assertViewHas('simulacion', function (array $simulacion): bool {
                if (($simulacion['es_ejemplo'] ?? false) !== true || count($simulacion['filas'] ?? []) !== 3) {
                    return false;
                }

                $filas = $simulacion['filas'];

                return $filas[0]['nombre'] === 'Carlos Mendoza'
                    && $filas[0]['estado_nivel'] === 'critico'
                    && $filas[0]['faltas_texto'] === '4'
                    && $filas[0]['porcentaje_texto'] === '69.2'
                    && $filas[1]['nombre'] === 'Sofía Ramírez'
                    && $filas[1]['estado_nivel'] === 'alerta'
                    && $filas[1]['faltas_texto'] === '3'
                    && $filas[2]['nombre'] === 'Mateo López'
                    && $filas[2]['estado_nivel'] === 'normal'
                    && $filas[2]['faltas_texto'] === '1';
            });

        $componente
            ->call('incrementarLimiteCritico')
            ->assertSet('limiteCritico', 5)
            ->assertViewHas('simulacion', function (array $simulacion): bool {
                $filas = $simulacion['filas'];

                return $simulacion['es_ejemplo'] === true
                    && $filas[0]['nombre'] === 'Carlos Mendoza'
                    && $filas[0]['estado_nivel'] === 'alerta'
                    && $filas[1]['nombre'] === 'Sofía Ramírez'
                    && $filas[1]['estado_nivel'] === 'alerta'
                    && $filas[2]['nombre'] === 'Mateo López'
                    && $filas[2]['estado_nivel'] === 'normal';
            })
            ->set('limiteAlerta', 1)
            ->set('limiteCritico', 3)
            ->assertViewHas('simulacion', function (array $simulacion): bool {
                $filas = $simulacion['filas'];

                return $simulacion['es_ejemplo'] === true
                    && $filas[0]['nombre'] === 'Carlos Mendoza'
                    && $filas[0]['estado_nivel'] === 'critico'
                    && $filas[1]['nombre'] === 'Sofía Ramírez'
                    && $filas[1]['estado_nivel'] === 'critico'
                    && $filas[2]['nombre'] === 'Mateo López'
                    && $filas[2]['estado_nivel'] === 'alerta';
            });
    }

    public function test_steppers_y_coherencia_de_limites(): void
    {
        $this->actingAs($this->usuarioDocente);

        Livewire::test(ConfiguracionInasistencias::class)
            ->call('incrementarLimiteAlerta')
            ->assertSet('limiteAlerta', 4)
            ->assertSet('limiteCritico', 4)
            ->call('incrementarLimiteAlerta')
            ->assertSet('limiteAlerta', 5)
            ->assertSet('limiteCritico', 5)
            ->call('incrementarUmbralNotificar')
            ->call('incrementarUmbralNotificar')
            ->call('incrementarUmbralNotificar')
            ->assertSet('umbralNotificarEstudiante', 5)
            ->call('incrementarUmbralNotificar')
            ->assertSet('umbralNotificarEstudiante', 5)
            ->call('decrementarLimiteAlerta')
            ->call('decrementarLimiteAlerta')
            ->assertSet('limiteAlerta', 3)
            ->assertSet('limiteCritico', 5)
            ->call('decrementarLimiteCritico')
            ->assertSet('limiteCritico', 4)
            ->assertSet('umbralNotificarEstudiante', 4)
            ->call('decrementarLimiteCritico')
            ->assertSet('limiteCritico', 3)
            ->assertSet('umbralNotificarEstudiante', 3)
            ->call('decrementarLimiteCritico')
            ->assertSet('limiteCritico', 3)
            ->assertSet('umbralNotificarEstudiante', 3)
            ->call('incrementarUmbralNotificar')
            ->assertSet('umbralNotificarEstudiante', 3)
            ->call('decrementarLimiteAlerta')
            ->call('decrementarLimiteAlerta')
            ->assertSet('limiteAlerta', 1)
            ->call('decrementarLimiteAlerta')
            ->assertSet('limiteAlerta', 1);
    }

    public function test_guardado_persistencia_y_aislamiento_entre_docentes(): void
    {
        $this->actingAs($this->usuarioDocente);

        Livewire::test(ConfiguracionInasistencias::class)
            ->set('limiteAlerta', 2)
            ->set('limiteCritico', 5)
            ->set('tratamientoExcusas', ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_50_PORCIENTO)
            ->set('notificarEstudiante', false)
            ->set('umbralNotificarEstudiante', 2)
            ->set('alertarCoordinacion', false)
            ->call('guardarConfiguracion')
            ->assertHasNoErrors()
            ->assertSee('Configuración de inasistencias guardada correctamente.');

        $this->assertDatabaseCount('configuracion_inasistencias', 1);
        $this->assertDatabaseHas('configuracion_inasistencias', [
            'docente_id' => $this->docente->id,
            'limite_alerta' => 2,
            'limite_critico' => 5,
            'tratamiento_excusas' => ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_50_PORCIENTO,
            'notificar_estudiante' => false,
            'umbral_notificar_estudiante' => 2,
            'alertar_coordinacion' => false,
        ]);

        Livewire::test(ConfiguracionInasistencias::class)
            ->set('limiteAlerta', 4)
            ->set('limiteCritico', 6)
            ->set('tratamientoExcusas', ConfiguracionInasistencia::TRATAMIENTO_CUALQUIER_EXCUSA_NO_CUENTA)
            ->set('notificarEstudiante', true)
            ->set('umbralNotificarEstudiante', 3)
            ->set('alertarCoordinacion', true)
            ->call('guardarConfiguracion')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('configuracion_inasistencias', 1);

        Livewire::test(ConfiguracionInasistencias::class)
            ->assertSet('limiteAlerta', 4)
            ->assertSet('limiteCritico', 6)
            ->assertSet('tratamientoExcusas', ConfiguracionInasistencia::TRATAMIENTO_CUALQUIER_EXCUSA_NO_CUENTA)
            ->assertSet('notificarEstudiante', true)
            ->assertSet('umbralNotificarEstudiante', 3)
            ->assertSet('alertarCoordinacion', true);

        $this->actingAs($this->otroUsuarioDocente);

        Livewire::test(ConfiguracionInasistencias::class)
            ->assertSet('limiteAlerta', 3)
            ->assertSet('limiteCritico', 4)
            ->assertSet('tratamientoExcusas', ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA)
            ->assertSet('notificarEstudiante', true)
            ->assertSet('umbralNotificarEstudiante', 2)
            ->assertSet('alertarCoordinacion', true)
            ->set('limiteAlerta', 1)
            ->set('limiteCritico', 2)
            ->set('tratamientoExcusas', ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CUENTA_IGUAL)
            ->set('notificarEstudiante', false)
            ->set('umbralNotificarEstudiante', 1)
            ->set('alertarCoordinacion', false)
            ->call('guardarConfiguracion')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('configuracion_inasistencias', 2);

        $this->actingAs($this->usuarioDocente);

        Livewire::test(ConfiguracionInasistencias::class)
            ->assertSet('limiteAlerta', 4)
            ->assertSet('limiteCritico', 6)
            ->assertSet('tratamientoExcusas', ConfiguracionInasistencia::TRATAMIENTO_CUALQUIER_EXCUSA_NO_CUENTA)
            ->assertSet('notificarEstudiante', true)
            ->assertSet('umbralNotificarEstudiante', 3)
            ->assertSet('alertarCoordinacion', true);
    }

    public function test_validaciones_del_servicio_y_formulario(): void
    {
        $service = app(ConfiguracionInasistenciasService::class);

        $this->assertValidacionServicioFalla($service, [
            'limite_alerta' => 5,
            'limite_critico' => 3,
            'tratamiento_excusas' => ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA,
            'notificar_estudiante' => true,
            'umbral_notificar_estudiante' => 2,
            'alertar_coordinacion' => true,
        ], ['limite_critico']);

        $this->assertValidacionServicioFalla($service, [
            'limite_alerta' => 3,
            'limite_critico' => 4,
            'tratamiento_excusas' => ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA,
            'notificar_estudiante' => true,
            'umbral_notificar_estudiante' => 5,
            'alertar_coordinacion' => true,
        ], ['umbral_notificar_estudiante']);

        $this->assertValidacionServicioFalla($service, [
            'limite_alerta' => 3,
            'limite_critico' => 4,
            'tratamiento_excusas' => 'tratamiento_invalido',
            'notificar_estudiante' => true,
            'umbral_notificar_estudiante' => 2,
            'alertar_coordinacion' => true,
        ], ['tratamiento_excusas']);

        $this->assertValidacionServicioFalla($service, [
            'limite_alerta' => 0,
            'limite_critico' => 0,
            'tratamiento_excusas' => ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA,
            'notificar_estudiante' => true,
            'umbral_notificar_estudiante' => 0,
            'alertar_coordinacion' => true,
        ], ['limite_alerta', 'limite_critico', 'umbral_notificar_estudiante']);

        $this->assertValidacionServicioFalla($service, [
            'limite_alerta' => 31,
            'limite_critico' => 31,
            'tratamiento_excusas' => ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA,
            'notificar_estudiante' => true,
            'umbral_notificar_estudiante' => 31,
            'alertar_coordinacion' => true,
        ], ['limite_alerta', 'limite_critico', 'umbral_notificar_estudiante']);

        $this->actingAs($this->usuarioDocente);

        Livewire::test(ConfiguracionInasistencias::class)
            ->set('tratamientoExcusas', 'tratamiento_invalido')
            ->call('guardarConfiguracion')
            ->assertHasErrors('tratamientoExcusas');

        $pruebaLimiteCritico = Livewire::test(ConfiguracionInasistencias::class);
        $instanciaCritico = $pruebaLimiteCritico->instance();
        $instanciaCritico->limiteAlerta = 6;
        $instanciaCritico->limiteCritico = 4;
        $instanciaCritico->guardarConfiguracion($service);
        $this->assertTrue($instanciaCritico->getErrorBag()->has('limiteCritico'));

        $pruebaUmbral = Livewire::test(ConfiguracionInasistencias::class);
        $instanciaUmbral = $pruebaUmbral->instance();
        $instanciaUmbral->limiteAlerta = 3;
        $instanciaUmbral->limiteCritico = 4;
        $instanciaUmbral->umbralNotificarEstudiante = 6;
        $instanciaUmbral->guardarConfiguracion($service);
        $this->assertTrue($instanciaUmbral->getErrorBag()->has('umbralNotificarEstudiante'));

        $pruebaRango = Livewire::test(ConfiguracionInasistencias::class);
        $instanciaRango = $pruebaRango->instance();
        $instanciaRango->limiteAlerta = 31;
        $instanciaRango->limiteCritico = 31;
        $instanciaRango->umbralNotificarEstudiante = 31;
        $instanciaRango->guardarConfiguracion($service);
        $this->assertTrue($instanciaRango->getErrorBag()->has('limiteAlerta'));
        $this->assertTrue($instanciaRango->getErrorBag()->has('limiteCritico'));
        $this->assertTrue($instanciaRango->getErrorBag()->has('umbralNotificarEstudiante'));

        Livewire::test(ConfiguracionInasistencias::class)
            ->set('limiteAlerta', 0)
            ->assertSet('limiteAlerta', 1)
            ->set('limiteAlerta', 35)
            ->assertSet('limiteAlerta', 30)
            ->assertSet('limiteCritico', 30)
            ->set('limiteAlerta', 3)
            ->set('limiteCritico', 1)
            ->assertSet('limiteCritico', 3)
            ->set('umbralNotificarEstudiante', 10)
            ->assertSet('umbralNotificarEstudiante', 3);

        $this->assertDatabaseCount('configuracion_inasistencias', 0);
    }

    public function test_cuatro_tratamientos_de_excusas_y_simulacion_real_sobre_asistencias(): void
    {
        $beatriz = $this->crearEstudianteEnGrupo($this->grupoUno, 'Beatriz Ríos');
        $daniela = $this->crearEstudianteEnGrupo($this->grupoUno, 'Daniela Cruz');
        $carlos = $this->crearEstudianteEnGrupo($this->grupoUno, 'Carlos Vega');
        $elena = $this->crearEstudianteEnGrupo($this->grupoUno, 'Elena Torres');

        $this->registrarAsistencias($this->grupoUno, $beatriz, [
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['tarde', 'Llegó 10 minutos tarde'],
            ['ausente', null],
            ['ausente', null],
            ['ausente', null],
            ['excusa', 'Incapacidad médica'],
            ['excusa', null],
        ]);

        $this->registrarAsistencias($this->grupoUno, $daniela, [
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['ausente', null],
            ['ausente', null],
            ['excusa', 'Certificado laboral'],
            ['excusa', '   '],
        ]);

        $this->registrarAsistencias($this->grupoUno, $carlos, [
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['tarde', null],
            ['ausente', null],
            ['ausente', null],
            ['excusa', 'Calamidad doméstica'],
        ]);

        $this->registrarAsistencias($this->grupoUno, $elena, [
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['tarde', null],
            ['excusa', 'Cita especialista'],
            ['excusa', 'Cita odontológica'],
            ['excusa', null],
        ]);

        $this->actingAs($this->usuarioDocente);

        $componente = Livewire::test(ConfiguracionInasistencias::class)
            ->assertDontSee('Datos de ejemplo')
            ->assertViewHas('simulacion', function (array $simulacion): bool {
                return $this->verificarFilasSimulacion($simulacion, [
                    ['nombre' => 'Beatriz Ríos', 'faltas_texto' => '4', 'porcentaje_texto' => '60', 'nivel' => 'critico'],
                    ['nombre' => 'Daniela Cruz', 'faltas_texto' => '3', 'porcentaje_texto' => '70', 'nivel' => 'alerta'],
                    ['nombre' => 'Carlos Vega', 'faltas_texto' => '2', 'porcentaje_texto' => '80', 'nivel' => 'normal'],
                    ['nombre' => 'Elena Torres', 'faltas_texto' => '1', 'porcentaje_texto' => '90', 'nivel' => 'normal'],
                ]);
            });

        $componente
            ->set('tratamientoExcusas', ConfiguracionInasistencia::TRATAMIENTO_CUALQUIER_EXCUSA_NO_CUENTA)
            ->assertViewHas('simulacion', function (array $simulacion): bool {
                return $this->verificarFilasSimulacion($simulacion, [
                    ['nombre' => 'Beatriz Ríos', 'faltas_texto' => '3', 'porcentaje_texto' => '70', 'nivel' => 'alerta'],
                    ['nombre' => 'Carlos Vega', 'faltas_texto' => '2', 'porcentaje_texto' => '80', 'nivel' => 'normal'],
                    ['nombre' => 'Daniela Cruz', 'faltas_texto' => '2', 'porcentaje_texto' => '80', 'nivel' => 'normal'],
                    ['nombre' => 'Elena Torres', 'faltas_texto' => '0', 'porcentaje_texto' => '100', 'nivel' => 'normal'],
                ]);
            });

        $componente
            ->set('tratamientoExcusas', ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_50_PORCIENTO)
            ->assertSee('2.5 Faltas (75% Asistencia)')
            ->assertSee('1.5 Faltas (85% Asistencia)')
            ->assertViewHas('simulacion', function (array $simulacion): bool {
                return $this->verificarFilasSimulacion($simulacion, [
                    ['nombre' => 'Beatriz Ríos', 'faltas_texto' => '4', 'porcentaje_texto' => '60', 'nivel' => 'critico'],
                    ['nombre' => 'Daniela Cruz', 'faltas_texto' => '3', 'porcentaje_texto' => '70', 'nivel' => 'alerta'],
                    ['nombre' => 'Carlos Vega', 'faltas_texto' => '2.5', 'porcentaje_texto' => '75', 'nivel' => 'normal'],
                    ['nombre' => 'Elena Torres', 'faltas_texto' => '1.5', 'porcentaje_texto' => '85', 'nivel' => 'normal'],
                ]);
            });

        $componente
            ->set('tratamientoExcusas', ConfiguracionInasistencia::TRATAMIENTO_EXCUSA_CUENTA_IGUAL)
            ->assertViewHas('simulacion', function (array $simulacion): bool {
                return $this->verificarFilasSimulacion($simulacion, [
                    ['nombre' => 'Beatriz Ríos', 'faltas_texto' => '5', 'porcentaje_texto' => '50', 'nivel' => 'critico'],
                    ['nombre' => 'Daniela Cruz', 'faltas_texto' => '4', 'porcentaje_texto' => '60', 'nivel' => 'critico'],
                    ['nombre' => 'Carlos Vega', 'faltas_texto' => '3', 'porcentaje_texto' => '70', 'nivel' => 'alerta'],
                    ['nombre' => 'Elena Torres', 'faltas_texto' => '3', 'porcentaje_texto' => '70', 'nivel' => 'alerta'],
                ]);
            });
    }

    public function test_filtro_por_grupo_y_rechazo_de_grupo_ajeno(): void
    {
        $estudianteGrupoUno = $this->crearEstudianteEnGrupo($this->grupoUno, 'Estudiante Grupo Uno');
        $estudianteGrupoDos = $this->crearEstudianteEnGrupo($this->grupoDos, 'Estudiante Grupo Dos');
        $estudianteAjeno = $this->crearEstudianteEnGrupo($this->grupoAjeno, 'Estudiante Ajeno');

        $this->registrarAsistencias($this->grupoUno, $estudianteGrupoUno, [
            ['ausente', null],
            ['ausente', null],
            ['ausente', null],
            ['presente', null],
        ]);

        $this->registrarAsistencias($this->grupoDos, $estudianteGrupoDos, [
            ['presente', null],
            ['presente', null],
            ['presente', null],
            ['presente', null],
        ]);

        $this->registrarAsistencias($this->grupoAjeno, $estudianteAjeno, [
            ['ausente', null],
            ['ausente', null],
            ['ausente', null],
            ['ausente', null],
        ]);

        $this->actingAs($this->usuarioDocente);

        $componente = Livewire::test(ConfiguracionInasistencias::class)
            ->assertSet('grupoFiltroId', null)
            ->assertSee('Estudiante Grupo Uno')
            ->assertSee('Estudiante Grupo Dos')
            ->assertDontSee('Estudiante Ajeno');

        $gruposOpciones = $componente->get('gruposOpciones');
        $grupoIds = array_column($gruposOpciones, 'id');
        $this->assertContains($this->grupoUno->id, $grupoIds);
        $this->assertContains($this->grupoDos->id, $grupoIds);
        $this->assertNotContains($this->grupoAjeno->id, $grupoIds);

        $componente
            ->set('grupoFiltroId', $this->grupoUno->id)
            ->assertHasNoErrors()
            ->assertSet('grupoFiltroId', $this->grupoUno->id)
            ->assertSee('Estudiante Grupo Uno')
            ->assertDontSee('Estudiante Grupo Dos')
            ->assertViewHas('simulacion', fn (array $simulacion): bool => $simulacion['es_ejemplo'] === false
                && count($simulacion['filas']) === 1
                && $simulacion['filas'][0]['grupo_id'] === $this->grupoUno->id)
            ->set('grupoFiltroId', $this->grupoDos->id)
            ->assertHasNoErrors()
            ->assertSet('grupoFiltroId', $this->grupoDos->id)
            ->assertSee('Estudiante Grupo Dos')
            ->assertDontSee('Estudiante Grupo Uno')
            ->assertViewHas('simulacion', fn (array $simulacion): bool => $simulacion['es_ejemplo'] === false
                && count($simulacion['filas']) === 1
                && $simulacion['filas'][0]['grupo_id'] === $this->grupoDos->id)
            ->set('grupoFiltroId', '')
            ->assertHasNoErrors()
            ->assertSet('grupoFiltroId', null)
            ->assertSee('Estudiante Grupo Uno')
            ->assertSee('Estudiante Grupo Dos')
            ->set('grupoFiltroId', $this->grupoAjeno->id)
            ->assertHasErrors('grupoFiltro')
            ->assertSet('grupoFiltroId', null)
            ->assertDontSee('Estudiante Ajeno');
    }

    public function test_propiedades_locked_lanzan_excepcion_al_modificarse_desde_cliente(): void
    {
        $this->actingAs($this->usuarioDocente);

        foreach ([
            ['tablaDisponible', false],
            ['gruposOpciones', [['id' => 999, 'nombre' => 'Manipulado']]],
            ['resumenEstudiantes', [['estudiante_id' => 1, 'grupo_id' => 1, 'total_sesiones' => 5]]],
        ] as [$propiedad, $valor]) {
            try {
                Livewire::test(ConfiguracionInasistencias::class)
                    ->set($propiedad, $valor);
                $this->fail("Debió lanzar CannotUpdateLockedPropertyException al modificar {$propiedad}.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  list<string>  $camposEsperados
     */
    private function assertValidacionServicioFalla(
        ConfiguracionInasistenciasService $service,
        array $datos,
        array $camposEsperados
    ): void {
        try {
            $service->guardarParaDocente($this->docente, $datos);
            $this->fail('Debió lanzar ValidationException para: '.implode(', ', $camposEsperados));
        } catch (ValidationException $e) {
            foreach ($camposEsperados as $campo) {
                $this->assertArrayHasKey($campo, $e->errors());
            }
        }
    }

    private function crearEstudianteEnGrupo(Grupo $grupo, string $nombre): Estudiante
    {
        $usuario = User::factory()->create([
            'name' => $nombre,
            'role_id' => $this->rolEstudiante->id,
        ]);

        $estudiante = Estudiante::create(['user_id' => $usuario->id]);
        $grupo->estudiantes()->attach($estudiante->id);

        return $estudiante;
    }

    /**
     * @param  list<array{0: string, 1: string|null}>  $registros
     */
    private function registrarAsistencias(Grupo $grupo, Estudiante $estudiante, array $registros): void
    {
        foreach ($registros as $indice => [$estado, $observacion]) {
            Asistencia::create([
                'grupo_id' => $grupo->id,
                'estudiante_id' => $estudiante->id,
                'fecha' => now()->subDays($indice + 1)->toDateString(),
                'presente' => $estado,
                'observacion' => $observacion,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $simulacion
     * @param  list<array{nombre: string, faltas_texto: string, porcentaje_texto: string, nivel: string}>  $esperadas
     */
    private function verificarFilasSimulacion(array $simulacion, array $esperadas): bool
    {
        if (($simulacion['es_ejemplo'] ?? true) !== false) {
            return false;
        }

        $filas = $simulacion['filas'] ?? [];

        if (count($filas) !== count($esperadas)) {
            return false;
        }

        foreach ($esperadas as $indice => $esperada) {
            $fila = $filas[$indice] ?? [];

            if (
                ($fila['nombre'] ?? null) !== $esperada['nombre']
                || ($fila['faltas_texto'] ?? null) !== $esperada['faltas_texto']
                || ($fila['porcentaje_texto'] ?? null) !== $esperada['porcentaje_texto']
                || ($fila['estado_nivel'] ?? null) !== $esperada['nivel']
            ) {
                return false;
            }
        }

        return true;
    }
}
