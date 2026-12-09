<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\ConfiguracionPonderaciones;
use App\Models\Calificacion;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ConfiguracionPonderacionesTest extends TestCase
{
    use RefreshDatabase;

    private User $usuarioDocente;

    private User $usuarioEstudiante;

    private Docente $docente;

    private Grupo $grupoUno;

    private Grupo $grupoDos;

    private Grupo $grupoAjeno;

    private Estudiante $estudiante;

    protected function setUp(): void
    {
        parent::setUp();

        $rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocente = User::factory()->create(['role_id' => $rolDocente->id]);
        $this->docente = Docente::create(['user_id' => $this->usuarioDocente->id]);

        $this->grupoUno = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Bases de Datos'])->id,
            'docente_id' => $this->docente->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
        ]);

        $this->grupoDos = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Redes'])->id,
            'docente_id' => $this->docente->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
        ]);

        $otroDocente = Docente::create([
            'user_id' => User::factory()->create(['role_id' => $rolDocente->id])->id,
        ]);
        $this->grupoAjeno = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Compiladores'])->id,
            'docente_id' => $otroDocente->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
        ]);

        $this->usuarioEstudiante = User::factory()->create(['role_id' => $rolEstudiante->id]);
        $this->estudiante = Estudiante::create(['user_id' => $this->usuarioEstudiante->id]);
        $this->grupoUno->estudiantes()->attach($this->estudiante->id);
    }

    public function test_control_de_acceso_y_enlace_sidebar(): void
    {
        $this->get(route('docente.configuracion'))
            ->assertRedirect(route('login'));

        $this->actingAs($this->usuarioEstudiante)
            ->get(route('docente.configuracion'))
            ->assertForbidden();

        $this->actingAs($this->usuarioDocente)
            ->get(route('docente.configuracion'))
            ->assertOk()
            ->assertSee('Configuración de ponderaciones')
            ->assertSee(route('docente.configuracion'), false)
            ->assertSee('Todos los grupos')
            ->assertSee('Añadir otro examen');
    }

    public function test_creacion_multiple_incompleta_sin_asistencia_y_bloqueo_de_exceso(): void
    {
        $this->actingAs($this->usuarioDocente);

        Livewire::test(ConfiguracionPonderaciones::class)
            ->set('alcance', (string) $this->grupoUno->id)
            ->set('filas.0', ['tipo' => 'parcial', 'nombre' => 'Parcial 1', 'porcentaje' => '25'])
            ->call('agregarFila')
            ->set('filas.1', ['tipo' => 'quiz', 'nombre' => 'Quiz 1', 'porcentaje' => '15'])
            ->call('agregarFila')
            ->set('filas.2', ['tipo' => 'taller', 'nombre' => 'Taller ER', 'porcentaje' => '20'])
            ->call('guardarConfiguracion')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('evaluaciones', 3);
        $this->assertDatabaseHas('evaluaciones', [
            'grupo_id' => $this->grupoUno->id,
            'nombre' => 'Parcial 1',
            'tipo' => 'parcial',
            'porcentaje' => 25,
        ]);

        Livewire::test(ConfiguracionPonderaciones::class)
            ->set('alcance', (string) $this->grupoUno->id)
            ->set('filas.0', ['tipo' => 'asistencia_final', 'nombre' => 'A', 'porcentaje' => '10'])
            ->call('guardarConfiguracion')
            ->assertHasErrors('items.0.tipo');

        Livewire::test(ConfiguracionPonderaciones::class)
            ->set('alcance', (string) $this->grupoUno->id)
            ->set('filas.0', ['tipo' => 'parcial', 'nombre' => 'Excedido', 'porcentaje' => '50'])
            ->call('guardarConfiguracion')
            ->assertHasErrors('porcentaje');
    }

    public function test_todos_los_grupos_crea_registros_independientes_solo_para_docente(): void
    {
        $this->actingAs($this->usuarioDocente);

        Livewire::test(ConfiguracionPonderaciones::class)
            ->set('alcance', 'todos')
            ->set('filas.0', ['tipo' => 'parcial', 'nombre' => 'Parcial Inicial', 'porcentaje' => '30'])
            ->call('guardarConfiguracion')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('evaluaciones', [
            'grupo_id' => $this->grupoUno->id,
            'nombre' => 'Parcial Inicial',
            'porcentaje' => 30,
        ]);
        $this->assertDatabaseHas('evaluaciones', [
            'grupo_id' => $this->grupoDos->id,
            'nombre' => 'Parcial Inicial',
            'porcentaje' => 30,
        ]);
        $this->assertDatabaseMissing('evaluaciones', [
            'grupo_id' => $this->grupoAjeno->id,
        ]);
    }

    public function test_edicion_y_eliminacion_con_advertencia_cuando_tiene_notas(): void
    {
        $eval = Evaluacion::create([
            'grupo_id' => $this->grupoUno->id,
            'nombre' => 'Parcial 1',
            'tipo' => 'parcial',
            'porcentaje' => 40,
        ]);

        Calificacion::create([
            'evaluacion_id' => $eval->id,
            'estudiante_id' => $this->estudiante->id,
            'nota' => 4.2,
        ]);

        $this->actingAs($this->usuarioDocente);

        Livewire::test(ConfiguracionPonderaciones::class)
            ->set('alcance', (string) $this->grupoUno->id)
            ->call('actualizarPorcentaje', $eval->id, '60')
            ->assertHasNoErrors()
            ->call('solicitarEliminarEvaluacion', $eval->id)
            ->assertSet('evaluacionEliminarModal.id', $eval->id)
            ->assertSet('evaluacionEliminarModal.notas_count', 1)
            ->assertSee('1 calificación registrada')
            ->call('confirmarEliminarEvaluacion')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('evaluaciones', ['id' => $eval->id]);
        $this->assertDatabaseCount('calificaciones', 0);
    }

    public function test_no_permite_eliminar_con_digital_publicada_pero_si_con_borrador(): void
    {
        $evalPublicada = Evaluacion::create([
            'grupo_id' => $this->grupoUno->id,
            'nombre' => 'Parcial Publicado',
            'tipo' => 'parcial',
            'porcentaje' => 30,
        ]);

        EvaluacionDigital::create([
            'grupo_id' => $this->grupoUno->id,
            'evaluacion_id' => $evalPublicada->id,
            'tipo' => EvaluacionDigital::TIPO_PARCIAL,
            'titulo' => 'Parcial Publicado',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-01',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '09:00:00',
            'estado' => EvaluacionDigital::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        $evalBorrador = Evaluacion::create([
            'grupo_id' => $this->grupoUno->id,
            'nombre' => 'Quiz Borrador',
            'tipo' => 'quiz',
            'porcentaje' => 15,
        ]);

        $borrador = EvaluacionDigital::create([
            'grupo_id' => $this->grupoUno->id,
            'evaluacion_id' => $evalBorrador->id,
            'tipo' => EvaluacionDigital::TIPO_QUIZ,
            'titulo' => 'Quiz Borrador',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-01',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '09:00:00',
            'estado' => EvaluacionDigital::ESTADO_BORRADOR,
            'publicada_at' => null,
        ]);

        $this->actingAs($this->usuarioDocente);

        Livewire::test(ConfiguracionPonderaciones::class)
            ->set('alcance', (string) $this->grupoUno->id)
            ->call('solicitarEliminarEvaluacion', $evalPublicada->id)
            ->assertHasErrors('eliminarEvaluacion')
            ->assertSet('evaluacionEliminarModal', null)
            ->call('solicitarEliminarEvaluacion', $evalBorrador->id)
            ->assertSet('evaluacionEliminarModal.id', $evalBorrador->id)
            ->call('confirmarEliminarEvaluacion')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('evaluaciones', ['id' => $evalPublicada->id]);
        $this->assertDatabaseMissing('evaluaciones', ['id' => $evalBorrador->id]);
        $this->assertNull($borrador->fresh()->evaluacion_id);
    }

    public function test_acepta_categorias_proyecto_actividad_y_otro_en_configuracion(): void
    {
        $this->actingAs($this->usuarioDocente);

        Livewire::test(ConfiguracionPonderaciones::class)
            ->assertSee('Proyecto')
            ->assertSee('Actividad')
            ->assertSee('Otro')
            ->set('alcance', (string) $this->grupoUno->id)
            ->set('filas.0', ['tipo' => 'proyecto', 'nombre' => 'Proyecto Final', 'porcentaje' => '30'])
            ->call('agregarFila')
            ->set('filas.1', ['tipo' => 'actividad', 'nombre' => 'Actividad 1', 'porcentaje' => '15'])
            ->call('agregarFila')
            ->set('filas.2', ['tipo' => 'otro', 'nombre' => 'Exposición Oral', 'porcentaje' => '10'])
            ->call('guardarConfiguracion')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('evaluaciones', [
            'grupo_id' => $this->grupoUno->id,
            'nombre' => 'Proyecto Final',
            'tipo' => 'proyecto',
            'porcentaje' => 30,
        ]);
        $this->assertDatabaseHas('evaluaciones', [
            'grupo_id' => $this->grupoUno->id,
            'nombre' => 'Actividad 1',
            'tipo' => 'actividad',
            'porcentaje' => 15,
        ]);
        $this->assertDatabaseHas('evaluaciones', [
            'grupo_id' => $this->grupoUno->id,
            'nombre' => 'Exposición Oral',
            'tipo' => 'otro',
            'porcentaje' => 10,
        ]);
    }
}
