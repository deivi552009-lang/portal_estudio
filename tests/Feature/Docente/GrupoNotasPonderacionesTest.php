<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\GrupoNotas;
use App\Models\Calificacion;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\CalificacionesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GrupoNotasPonderacionesTest extends TestCase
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
            'materia_id' => Materia::create(['nombre' => 'Física I'])->id,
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

    public function test_desplegable_de_porcentaje_recalcula_definitiva_conservando_notas(): void
    {
        $parcial = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Parcial 1',
            'tipo' => 'parcial',
            'porcentaje' => 20,
        ]);

        Calificacion::create([
            'evaluacion_id' => $parcial->id,
            'estudiante_id' => $this->estudiante->id,
            'nota' => 4.0,
        ]);

        Livewire::test(GrupoNotas::class, ['grupoId' => $this->grupo->id])
            ->assertSee('20 % asignado')
            ->assertSee('80 % disponible')
            ->call('actualizarPorcentaje', $parcial->id, '50')
            ->assertHasNoErrors()
            ->assertDispatched('ponderaciones-actualizadas')
            ->assertSee('50 % asignado')
            ->assertSee('50 % disponible');

        $this->assertSame(50.0, (float) $parcial->fresh()->porcentaje);
        $this->assertDatabaseHas('calificaciones', [
            'evaluacion_id' => $parcial->id,
            'estudiante_id' => $this->estudiante->id,
            'nota' => 4.0,
        ]);

        $finales = app(CalificacionesService::class)->notasFinales($this->grupo->fresh(['evaluaciones', 'estudiantes']));
        $this->assertSame(2.0, $finales[$this->estudiante->id]);
    }

    public function test_estado_en_espera_desaparece_al_registrar_nota_manual(): void
    {
        $quiz = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Quiz 1',
            'tipo' => 'quiz',
            'porcentaje' => 15,
        ]);

        $componente = Livewire::test(GrupoNotas::class, ['grupoId' => $this->grupo->id])
            ->assertSee('En espera');

        $componente
            ->call('solicitarGuardarNotas', [
                $this->estudiante->id => [$quiz->id => 0],
            ])
            ->assertHasNoErrors()
            ->assertDontSee('En espera');
    }

    public function test_modal_advertencia_al_eliminar_columna_con_notas_libera_saldo(): void
    {
        $parcial = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Parcial Final',
            'tipo' => 'parcial',
            'porcentaje' => 40,
        ]);

        Calificacion::create([
            'evaluacion_id' => $parcial->id,
            'estudiante_id' => $this->estudiante->id,
            'nota' => 4.5,
        ]);

        Livewire::test(GrupoNotas::class, ['grupoId' => $this->grupo->id])
            ->call('solicitarEliminarEvaluacion', $parcial->id)
            ->assertSet('evaluacionEliminarModal.id', $parcial->id)
            ->assertSet('evaluacionEliminarModal.notas_count', 1)
            ->assertSee('1 calificación registrada')
            ->call('confirmarEliminarEvaluacion')
            ->assertHasNoErrors()
            ->assertSee('0 % asignado')
            ->assertSee('100 % disponible');

        $this->assertDatabaseMissing('evaluaciones', ['id' => $parcial->id]);
    }

    public function test_permite_agregar_personalizada_con_nombre_libre_y_advierte_reemplazo_en_cualquier_parcial(): void
    {
        $parcialLibre = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Examen Midterm',
            'tipo' => 'parcial',
            'porcentaje' => 30,
        ]);

        Calificacion::create([
            'evaluacion_id' => $parcialLibre->id,
            'estudiante_id' => $this->estudiante->id,
            'nota' => 3.5,
        ]);

        Livewire::test(GrupoNotas::class, ['grupoId' => $this->grupo->id])
            ->set('nuevaEvaluacionNombre', 'P1')
            ->set('nuevaEvaluacionPorcentaje', '10')
            ->call('agregarEvaluacion')
            ->assertHasNoErrors()
            ->call('solicitarGuardarNotas', [
                $this->estudiante->id => [$parcialLibre->id => 4.5],
            ])
            ->assertSet('mostrarConfirmacionReemplazoNotas', true)
            ->assertCount('reemplazosNotas', 1);

        $this->assertDatabaseHas('evaluaciones', [
            'grupo_id' => $this->grupo->id,
            'nombre' => 'P1',
            'tipo' => 'personalizada',
            'porcentaje' => 10,
        ]);
    }

    public function test_fila_con_nota_nula_queda_pendiente_y_no_como_cero(): void
    {
        $parcial = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Parcial 1',
            'tipo' => 'parcial',
            'porcentaje' => 50,
        ]);

        Calificacion::create([
            'evaluacion_id' => $parcial->id,
            'estudiante_id' => $this->estudiante->id,
            'nota' => null,
        ]);

        $servicio = app(CalificacionesService::class);
        $grupo = $this->grupo->fresh(['evaluaciones', 'estudiantes']);

        $matriz = $servicio->matrizNotas($grupo);
        $this->assertNull($matriz[$this->estudiante->id][$parcial->id]);

        $finales = $servicio->notasFinales($grupo);
        $this->assertSame(0.0, $finales[$this->estudiante->id]);
    }
}
