<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\QuizParciales;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\EvaluacionDigitalIntento;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\PonderacionService;
use App\Services\TrasladoNotaParcialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuizParcialesSeleccionEvaluacionTest extends TestCase
{
    use RefreshDatabase;

    private User $usuarioDocente;

    private Docente $docente;

    private Grupo $grupo;

    private Estudiante $estudiante;

    protected function setUp(): void
    {
        parent::setUp();

        $rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocente = User::factory()->create(['role_id' => $rolDocente->id]);
        $this->docente = Docente::create(['user_id' => $this->usuarioDocente->id]);

        $this->grupo = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Arquitectura de Datos'])->id,
            'docente_id' => $this->docente->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
        ]);

        $this->estudiante = Estudiante::create([
            'user_id' => User::factory()->create(['role_id' => $rolEstudiante->id])->id,
        ]);
        $this->grupo->estudiantes()->attach($this->estudiante->id);

        $this->actingAs($this->usuarioDocente);
    }

    public function test_paso_uno_muestra_quiz_y_parcial_sin_seleccionar_evaluacion_ni_filtro_y_crea_nuevo_parcial(): void
    {
        $componente = Livewire::test(QuizParciales::class)
            ->assertSee('Quiz')
            ->assertSee('Parcial')
            ->assertDontSee('Seleccionar evaluación')
            ->assertDontSee('Filtrar por categoría')
            ->set('grupoSeleccionadoId', $this->grupo->id)
            ->set('tipo', 'parcial')
            ->set('titulo', 'Primer Parcial Libre')
            ->set('porcentaje', '30')
            ->set('fecha', '2026-12-10')
            ->set('horaInicio', '08:00')
            ->set('horaFin', '09:00')
            ->call('generarConfiguracion')
            ->assertHasNoErrors()
            ->call('cambiarTipoPregunta', 'oracion')
            ->set('preguntaActual.enunciado', 'Explique normalización.')
            ->call('solicitarPublicacion')
            ->call('publicarConfirmado')
            ->assertHasNoErrors();

        $digital = EvaluacionDigital::findOrFail($componente->get('evaluacionPublicadaId'));
        $this->assertSame(EvaluacionDigital::ESTADO_PUBLICADA, $digital->estado);
        $this->assertDatabaseHas('evaluaciones', [
            'id' => $digital->evaluacion_id,
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Primer Parcial Libre',
            'tipo' => 'parcial',
            'porcentaje' => 30,
        ]);

        $this->assertSame(70.0, app(PonderacionService::class)->porcentajeDisponiblePara($this->grupo));
    }

    public function test_tipo_filtra_planificados_por_categoria_precarga_titulo_y_porcentaje_y_traslada_nota(): void
    {
        $quizConfig = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Quiz Modelado',
            'tipo' => 'quiz',
            'porcentaje' => 10,
        ]);

        $parcialConfig = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Parcial Midterm',
            'tipo' => 'parcial',
            'porcentaje' => 25,
        ]);

        // En modo Parcial solo muestra parciales planificados y precarga título + porcentaje
        Livewire::test(QuizParciales::class)
            ->set('grupoSeleccionadoId', $this->grupo->id)
            ->set('tipo', 'parcial')
            ->assertSee('Parciales planificados (en Notas)')
            ->assertSee('Parcial Midterm — 25 %')
            ->assertDontSee('Quiz Modelado — 10 %')
            ->set('evaluacionSeleccionadaId', $parcialConfig->id)
            ->assertSet('titulo', 'Parcial Midterm')
            ->assertSet('porcentaje', '25');

        // En modo Quiz solo muestra quizzes planificados, permite editar y publicar sin duplicar
        $componente = Livewire::test(QuizParciales::class)
            ->set('grupoSeleccionadoId', $this->grupo->id)
            ->set('tipo', 'quiz')
            ->assertSee('Quizzes planificados (en Notas)')
            ->assertSee('Quiz Modelado — 10 %')
            ->assertDontSee('Parcial Midterm — 25 %')
            ->set('evaluacionSeleccionadaId', $quizConfig->id)
            ->assertSet('titulo', 'Quiz Modelado')
            ->assertSet('tipo', 'quiz')
            ->assertSet('porcentaje', '10')
            ->set('titulo', 'Quiz Modelado Actualizado')
            ->set('porcentaje', '15')
            ->set('fecha', '2026-12-12')
            ->set('horaInicio', '10:00')
            ->set('horaFin', '11:00')
            ->call('generarConfiguracion')
            ->assertHasNoErrors()
            ->call('cambiarTipoPregunta', 'oracion')
            ->set('preguntaActual.enunciado', '¿Qué es una clave foránea?')
            ->call('solicitarPublicacion')
            ->call('publicarConfirmado')
            ->assertHasNoErrors();

        $digital = EvaluacionDigital::findOrFail($componente->get('evaluacionPublicadaId'));
        $this->assertSame($quizConfig->id, $digital->evaluacion_id);
        $this->assertDatabaseCount('evaluaciones', 2);
        $this->assertSame('Quiz Modelado Actualizado', $quizConfig->fresh()->nombre);
        $this->assertSame(15.0, (float) $quizConfig->fresh()->porcentaje);

        $intento = EvaluacionDigitalIntento::create([
            'evaluacion_digital_id' => $digital->id,
            'estudiante_id' => $this->estudiante->id,
            'estado' => EvaluacionDigitalIntento::ESTADO_CALIFICADA,
            'nota' => 4.25,
        ]);

        $calificacion = app(TrasladoNotaParcialService::class)->guardar($intento);

        $this->assertNotNull($calificacion);
        $this->assertDatabaseHas('calificaciones', [
            'evaluacion_id' => $quizConfig->id,
            'estudiante_id' => $this->estudiante->id,
            'nota' => 4.25,
        ]);
    }
}
