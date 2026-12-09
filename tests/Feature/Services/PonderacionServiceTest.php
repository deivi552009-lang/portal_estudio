<?php

namespace Tests\Feature\Services;

use App\Models\Calificacion;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\PonderacionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PonderacionServiceTest extends TestCase
{
    use RefreshDatabase;

    private PonderacionService $servicio;

    private Docente $docente;

    private Grupo $grupo;

    private Grupo $grupoDos;

    private Estudiante $estudiante;

    protected function setUp(): void
    {
        parent::setUp();

        $rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $userDocente = User::factory()->create(['role_id' => $rolDocente->id]);
        $this->docente = Docente::create(['user_id' => $userDocente->id]);

        $this->grupo = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Cálculo'])->id,
            'docente_id' => $this->docente->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
        ]);

        $this->grupoDos = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Álgebra'])->id,
            'docente_id' => $this->docente->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
        ]);

        $userEstudiante = User::factory()->create(['role_id' => $rolEstudiante->id]);
        $this->estudiante = Estudiante::create(['user_id' => $userEstudiante->id]);
        $this->grupo->estudiantes()->attach($this->estudiante->id);

        $this->servicio = app(PonderacionService::class);
    }

    public function test_saldo_inicia_en_cien_y_descuenta_sin_doble_descuento_al_editar(): void
    {
        $this->assertSame(100.0, $this->servicio->porcentajeDisponiblePara($this->grupo));

        $parcial = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Parcial 1',
            'tipo' => 'parcial',
            'porcentaje' => 30,
        ]);

        $quiz = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Quiz 1',
            'tipo' => 'quiz',
            'porcentaje' => 20,
        ]);

        $this->assertSame(50.0, $this->servicio->porcentajeDisponiblePara($this->grupo));
        $this->assertSame(80.0, $this->servicio->porcentajeDisponiblePara($this->grupo, $parcial->id));

        $actualizado = $this->servicio->actualizarPorcentaje($this->grupo, $parcial->id, 80);

        $this->assertSame(80.0, (float) $actualizado->porcentaje);
        $this->assertSame(0.0, $this->servicio->porcentajeDisponiblePara($this->grupo));
        $this->assertSame(20.0, $this->servicio->porcentajeDisponiblePara($this->grupo, $quiz->id));
    }

    public function test_bloquea_exceso_de_cien_y_permite_configuracion_incompleta(): void
    {
        Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Parcial 1',
            'tipo' => 'parcial',
            'porcentaje' => 70,
        ]);

        $this->assertSame(30.0, $this->servicio->validarPorcentaje($this->grupo, 30));

        $this->expectException(ValidationException::class);
        $this->servicio->validarPorcentaje($this->grupo, 31);
    }

    public function test_crear_multiples_aplica_a_todos_los_grupos_con_independencia_posterior(): void
    {
        $creadas = $this->servicio->crearMultiples(
            collect([$this->grupo, $this->grupoDos]),
            [
                ['tipo' => 'parcial', 'nombre' => 'Parcial 1', 'porcentaje' => 25],
                ['tipo' => 'quiz', 'nombre' => 'Quiz 1', 'porcentaje' => 15],
                ['tipo' => 'taller', 'nombre' => 'Taller 1', 'porcentaje' => 10],
            ]
        );

        $this->assertCount(6, $creadas);
        $this->assertSame(50.0, $this->servicio->porcentajeDisponiblePara($this->grupo));
        $this->assertSame(50.0, $this->servicio->porcentajeDisponiblePara($this->grupoDos));

        $parcialGrupoUno = $this->grupo->evaluaciones()->where('nombre', 'Parcial 1')->firstOrFail();
        $this->servicio->actualizarPorcentaje($this->grupo, $parcialGrupoUno->id, 40);

        $this->assertSame(35.0, $this->servicio->porcentajeDisponiblePara($this->grupo));
        $this->assertSame(50.0, $this->servicio->porcentajeDisponiblePara($this->grupoDos));
    }

    public function test_crear_multiples_revierte_si_algun_grupo_no_tiene_saldo_suficiente(): void
    {
        Evaluacion::create([
            'grupo_id' => $this->grupoDos->id,
            'nombre' => 'Previo',
            'tipo' => 'parcial',
            'porcentaje' => 80,
        ]);

        try {
            $this->servicio->crearMultiples(
                collect([$this->grupo, $this->grupoDos]),
                [
                    ['tipo' => 'parcial', 'nombre' => 'Parcial 1', 'porcentaje' => 30],
                ]
            );
            $this->fail('Debía rechazar por saldo insuficiente en el segundo grupo.');
        } catch (ValidationException) {
            $this->assertSame(0, $this->grupo->evaluaciones()->count());
            $this->assertSame(1, $this->grupoDos->evaluaciones()->count());
        }
    }

    public function test_eliminar_evaluacion_desvincula_borrador_y_protege_publicada(): void
    {
        $evalConBorrador = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Quiz borrador',
            'tipo' => 'quiz',
            'porcentaje' => 15,
        ]);

        $borrador = EvaluacionDigital::create([
            'grupo_id' => $this->grupo->id,
            'evaluacion_id' => $evalConBorrador->id,
            'tipo' => EvaluacionDigital::TIPO_QUIZ,
            'titulo' => 'Quiz borrador',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-01',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '09:00:00',
            'estado' => EvaluacionDigital::ESTADO_BORRADOR,
            'publicada_at' => null,
        ]);

        Calificacion::create([
            'evaluacion_id' => $evalConBorrador->id,
            'estudiante_id' => $this->estudiante->id,
            'nota' => 4.0,
        ]);

        $this->servicio->eliminarEvaluacion($this->grupo, $evalConBorrador->id);

        $this->assertDatabaseMissing('evaluaciones', ['id' => $evalConBorrador->id]);
        $this->assertNull($borrador->fresh()->evaluacion_id);

        $evalPublicada = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Parcial publicado',
            'tipo' => 'parcial',
            'porcentaje' => 30,
        ]);

        EvaluacionDigital::create([
            'grupo_id' => $this->grupo->id,
            'evaluacion_id' => $evalPublicada->id,
            'tipo' => EvaluacionDigital::TIPO_PARCIAL,
            'titulo' => 'Parcial publicado',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-01',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '09:00:00',
            'estado' => EvaluacionDigital::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        $this->expectException(ValidationException::class);
        $this->servicio->eliminarEvaluacion($this->grupo, $evalPublicada->id);
    }

    public function test_listas_de_disponibles_para_quiz_parcial_y_taller(): void
    {
        $quizLibre = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Quiz Libre',
            'tipo' => 'quiz',
            'porcentaje' => 10,
        ]);
        $parcialVinculado = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Parcial Vinculado',
            'tipo' => 'parcial',
            'porcentaje' => 25,
        ]);
        $tallerLibre = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Taller Libre',
            'tipo' => 'taller',
            'porcentaje' => 15,
        ]);

        $proyectoLibre = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Proyecto Integrador',
            'tipo' => 'proyecto',
            'porcentaje' => 20,
        ]);

        EvaluacionDigital::create([
            'grupo_id' => $this->grupo->id,
            'evaluacion_id' => $parcialVinculado->id,
            'tipo' => EvaluacionDigital::TIPO_PARCIAL,
            'titulo' => 'Parcial Vinculado',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-01',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '09:00:00',
            'estado' => EvaluacionDigital::ESTADO_BORRADOR,
            'publicada_at' => null,
        ]);

        $disponiblesQP = $this->servicio->evaluacionesDisponiblesParaQuizParcial($this->grupo);
        $this->assertSame([$quizLibre->id, $tallerLibre->id, $proyectoLibre->id], $disponiblesQP->pluck('id')->all());

        $soloProyecto = $this->servicio->evaluacionesDisponiblesParaQuizParcial($this->grupo, null, 'proyecto');
        $this->assertSame([$proyectoLibre->id], $soloProyecto->pluck('id')->all());

        $conActual = $this->servicio->evaluacionesDisponiblesParaQuizParcial($this->grupo, $parcialVinculado->id, 'parcial');
        $this->assertSame([$parcialVinculado->id], $conActual->pluck('id')->all());

        $disponiblesTaller = $this->servicio->evaluacionesDisponiblesParaTaller($this->grupo);
        $this->assertSame([$tallerLibre->id], $disponiblesTaller->pluck('id')->all());

        $disponiblesProyecto = $this->servicio->evaluacionesDisponiblesParaActividad($this->grupo, 'proyecto');
        $this->assertSame([$proyectoLibre->id], $disponiblesProyecto->pluck('id')->all());
    }

    public function test_actualizar_porcentaje_sincroniza_evaluacion_digital_vinculada(): void
    {
        $parcial = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Parcial Sincronizado',
            'tipo' => 'parcial',
            'porcentaje' => 20,
        ]);

        $digital = EvaluacionDigital::create([
            'grupo_id' => $this->grupo->id,
            'evaluacion_id' => $parcial->id,
            'tipo' => EvaluacionDigital::TIPO_PARCIAL,
            'porcentaje' => 20,
            'titulo' => 'Parcial Sincronizado',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-01',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '09:00:00',
            'estado' => EvaluacionDigital::ESTADO_BORRADOR,
            'publicada_at' => null,
        ]);

        $this->servicio->actualizarPorcentaje($this->grupo, $parcial->id, 35);

        $this->assertSame(35.0, (float) $parcial->fresh()->porcentaje);
        $this->assertSame(35.0, (float) $digital->fresh()->porcentaje);
    }
}
