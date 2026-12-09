<?php

namespace Tests\Feature\Estudiante;

use App\Livewire\Estudiante\Dashboard;
use App\Livewire\Estudiante\EvaluacionesDigitales;
use App\Livewire\Estudiante\Notas;
use App\Livewire\Estudiante\Talleres;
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

class EstudianteNotasVisibilidadTest extends TestCase
{
    use RefreshDatabase;

    private User $usuarioEstudiante;

    private Estudiante $estudiante;

    private Grupo $grupo;

    protected function setUp(): void
    {
        parent::setUp();

        $rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $docente = Docente::create([
            'user_id' => User::factory()->create(['role_id' => $rolDocente->id])->id,
        ]);

        $this->grupo = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Programación Web'])->id,
            'docente_id' => $docente->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
        ]);

        $this->usuarioEstudiante = User::factory()->create(['role_id' => $rolEstudiante->id]);
        $this->estudiante = Estudiante::create(['user_id' => $this->usuarioEstudiante->id]);
        $this->grupo->estudiantes()->attach($this->estudiante->id);

        $this->actingAs($this->usuarioEstudiante);
    }

    public function test_notas_del_estudiante_oculta_evaluaciones_sin_calificacion_o_en_espera(): void
    {
        $calificada = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Parcial Calificado',
            'tipo' => 'parcial',
            'porcentaje' => 40,
        ]);

        $sinCalificar = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Quiz En Espera',
            'tipo' => 'quiz',
            'porcentaje' => 20,
        ]);

        $conNotaNula = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Taller Nulo',
            'tipo' => 'taller',
            'porcentaje' => 20,
        ]);

        Calificacion::create([
            'evaluacion_id' => $calificada->id,
            'estudiante_id' => $this->estudiante->id,
            'nota' => 4.5,
        ]);

        Calificacion::create([
            'evaluacion_id' => $conNotaNula->id,
            'estudiante_id' => $this->estudiante->id,
            'nota' => null,
        ]);

        Livewire::test(Notas::class)
            ->assertSee('Parcial Calificado')
            ->assertSee('4.5')
            ->assertDontSee('Quiz En Espera')
            ->assertDontSee('Taller Nulo')
            ->assertSee('1.8');

        Livewire::test(Dashboard::class)
            ->assertSee('1.8');
    }

    public function test_actividades_planificadas_desde_configuracion_no_aparecen_en_talleres_ni_evaluaciones_digitales(): void
    {
        $tallerPlanificado = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Taller Planificado Config',
            'tipo' => 'taller',
            'porcentaje' => 15,
            'actividad_id' => null,
        ]);

        $quizPlanificado = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Quiz Planificado Config',
            'tipo' => 'quiz',
            'porcentaje' => 15,
        ]);

        EvaluacionDigital::create([
            'grupo_id' => $this->grupo->id,
            'evaluacion_id' => $quizPlanificado->id,
            'tipo' => EvaluacionDigital::TIPO_QUIZ,
            'titulo' => 'Quiz Planificado Config',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => today()->toDateString(),
            'hora_inicio' => '08:00:00',
            'hora_fin' => '09:00:00',
            'estado' => EvaluacionDigital::ESTADO_BORRADOR,
            'publicada_at' => null,
        ]);

        Livewire::test(Talleres::class)
            ->assertDontSee($tallerPlanificado->nombre);

        Livewire::test(EvaluacionesDigitales::class)
            ->assertDontSee($quizPlanificado->nombre);
    }
}
