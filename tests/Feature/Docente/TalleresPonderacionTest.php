<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\GrupoActividades;
use App\Models\Actividad;
use App\Models\Docente;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\PonderacionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TalleresPonderacionTest extends TestCase
{
    use RefreshDatabase;

    private User $usuarioDocente;

    private Docente $docente;

    private Grupo $grupo;

    protected function setUp(): void
    {
        parent::setUp();

        $rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);

        $this->usuarioDocente = User::factory()->create(['role_id' => $rolDocente->id]);
        $this->docente = Docente::create(['user_id' => $this->usuarioDocente->id]);

        $this->grupo = Grupo::create([
            'materia_id' => Materia::create(['nombre' => 'Ingeniería de Software'])->id,
            'docente_id' => $this->docente->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
        ]);

        $this->actingAs($this->usuarioDocente);
    }

    public function test_crear_taller_nuevo_guarda_el_porcentaje_elegido_y_valida_saldo(): void
    {
        Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Parcial 1',
            'tipo' => 'parcial',
            'porcentaje' => 80,
        ]);

        Livewire::test(GrupoActividades::class)
            ->set('grupoSeleccionadoId', $this->grupo->id)
            ->set('tipo', 'taller')
            ->set('titulo', 'Taller Patrones')
            ->set('porcentajeTaller', '25')
            ->set('fechaLimite', today()->addDays(2)->toDateString())
            ->set('horaLimite', '23:59')
            ->call('crearActividad')
            ->assertHasErrors('porcentaje');

        $this->assertDatabaseCount('actividades', 0);

        Livewire::test(GrupoActividades::class)
            ->set('grupoSeleccionadoId', $this->grupo->id)
            ->set('tipo', 'taller')
            ->set('titulo', 'Taller Patrones')
            ->set('porcentajeTaller', '15')
            ->set('fechaLimite', today()->addDays(2)->toDateString())
            ->set('horaLimite', '23:59')
            ->call('crearActividad')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('evaluaciones', [
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Taller Patrones',
            'tipo' => 'taller',
            'porcentaje' => 15,
        ]);

        $this->assertSame(5.0, app(PonderacionService::class)->porcentajeDisponiblePara($this->grupo));
    }

    public function test_seleccionar_taller_de_configuracion_vincula_sin_duplicar_y_permite_editar_porcentaje(): void
    {
        $tallerConfig = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Taller SQL Inicial',
            'tipo' => 'taller',
            'porcentaje' => 12,
            'actividad_id' => null,
        ]);

        $componente = Livewire::test(GrupoActividades::class)
            ->set('grupoSeleccionadoId', $this->grupo->id)
            ->set('tipo', 'taller')
            ->assertSee('Taller SQL Inicial — 12 %')
            ->set('evaluacionConfiguradaId', $tallerConfig->id)
            ->assertSet('titulo', 'Taller SQL Inicial')
            ->assertSet('porcentajeTaller', '12')
            ->set('titulo', 'Taller SQL Avanzado')
            ->set('porcentajeTaller', '18')
            ->set('fechaLimite', today()->addDays(3)->toDateString())
            ->set('horaLimite', '20:00')
            ->call('crearActividad')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('evaluaciones', 1);
        $actividad = Actividad::firstOrFail();

        $this->assertDatabaseHas('evaluaciones', [
            'id' => $tallerConfig->id,
            'actividad_id' => $actividad->id,
            'nombre' => 'Taller SQL Avanzado',
            'porcentaje' => 18,
        ]);

        $componente
            ->call('editar', $actividad->id)
            ->assertSet('porcentajeTaller', '18')
            ->set('porcentajeTaller', '25')
            ->call('actualizarActividad')
            ->assertHasNoErrors();

        $this->assertSame(25.0, (float) $tallerConfig->fresh()->porcentaje);
        $this->assertSame(75.0, app(PonderacionService::class)->porcentajeDisponiblePara($this->grupo));
    }

    public function test_tipo_actividad_es_lista_sin_quiz_y_otro_habilita_campo_personalizado(): void
    {
        Livewire::test(GrupoActividades::class)
            ->assertSee('Taller')
            ->assertSee('Proyecto')
            ->assertSee('Actividad')
            ->assertSee('Otro')
            ->assertDontSee('Ej. Taller, Quiz, Proyecto...')
            ->assertDontSee('Especificar tipo de actividad')
            ->set('grupoSeleccionadoId', $this->grupo->id)
            ->set('tipo', 'quiz')
            ->set('titulo', 'Intento Quiz')
            ->set('fechaLimite', today()->addDays(2)->toDateString())
            ->set('horaLimite', '23:59')
            ->call('crearActividad')
            ->assertHasErrors('tipo');

        Livewire::test(GrupoActividades::class)
            ->set('grupoSeleccionadoId', $this->grupo->id)
            ->set('tipo', 'otro')
            ->assertSee('Especificar tipo de actividad')
            ->set('titulo', 'Exposición Arquitectura')
            ->set('fechaLimite', today()->addDays(2)->toDateString())
            ->set('horaLimite', '23:59')
            ->call('crearActividad')
            ->assertHasErrors('tipoPersonalizado')
            ->set('tipoPersonalizado', 'Exposición')
            ->call('crearActividad')
            ->assertHasNoErrors();

        $actividad = Actividad::where('titulo', 'Exposición Arquitectura')->firstOrFail();
        $this->assertSame('exposición', $actividad->tipo);

        Livewire::test(GrupoActividades::class)
            ->call('editar', $actividad->id)
            ->assertSet('tipo', 'otro')
            ->assertSet('tipoPersonalizado', 'exposición');
    }

    public function test_proyecto_actividad_y_otro_permiten_asignar_y_editar_porcentaje(): void
    {
        Livewire::test(GrupoActividades::class)
            ->set('grupoSeleccionadoId', $this->grupo->id)
            ->set('tipo', 'proyecto')
            ->assertSee('Porcentaje de la actividad')
            ->assertSee('Disponible: 100 %')
            ->set('titulo', 'Proyecto Final')
            ->set('porcentajeTaller', '30')
            ->set('fechaLimite', today()->addDays(5)->toDateString())
            ->set('horaLimite', '23:59')
            ->call('crearActividad')
            ->assertHasNoErrors();

        $proyecto = Actividad::where('titulo', 'Proyecto Final')->firstOrFail();

        $this->assertDatabaseHas('evaluaciones', [
            'grupo_id' => $this->grupo->id,
            'actividad_id' => $proyecto->id,
            'nombre' => 'Proyecto Final',
            'porcentaje' => 30,
        ]);

        Livewire::test(GrupoActividades::class)
            ->set('grupoSeleccionadoId', $this->grupo->id)
            ->set('tipo', 'actividad')
            ->assertSee('Disponible: 70 %')
            ->set('titulo', 'Actividad Lectura')
            ->set('porcentajeTaller', '10')
            ->set('fechaLimite', today()->addDays(3)->toDateString())
            ->set('horaLimite', '20:00')
            ->call('crearActividad')
            ->assertHasNoErrors();

        Livewire::test(GrupoActividades::class)
            ->set('grupoSeleccionadoId', $this->grupo->id)
            ->set('tipo', 'otro')
            ->assertSee('Porcentaje de la actividad')
            ->assertSee('Disponible: 60 %')
            ->set('tipoPersonalizado', 'Laboratorio')
            ->set('titulo', 'Lab Redes')
            ->set('porcentajeTaller', '20')
            ->set('fechaLimite', today()->addDays(4)->toDateString())
            ->set('horaLimite', '18:00')
            ->call('crearActividad')
            ->assertHasNoErrors();

        $this->assertSame(40.0, app(PonderacionService::class)->porcentajeDisponiblePara($this->grupo));

        Livewire::test(GrupoActividades::class)
            ->call('editar', $proyecto->id)
            ->assertSet('porcentajeTaller', '30')
            ->set('porcentajeTaller', '35')
            ->call('actualizarActividad')
            ->assertHasNoErrors();

        $this->assertSame(35.0, (float) $proyecto->evaluacion()->firstOrFail()->porcentaje);
        $this->assertSame(35.0, app(PonderacionService::class)->porcentajeDisponiblePara($this->grupo));
    }

    public function test_actividades_filtra_y_vincula_notas_configuradas_para_proyecto_actividad_y_otro(): void
    {
        $proyectoCfg = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Proyecto Semestral',
            'tipo' => 'proyecto',
            'porcentaje' => 25,
        ]);

        $actividadCfg = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Actividad Resumen',
            'tipo' => 'actividad',
            'porcentaje' => 10,
        ]);

        $otroCfg = Evaluacion::create([
            'grupo_id' => $this->grupo->id,
            'nombre' => 'Seminario Especial',
            'tipo' => 'otro',
            'porcentaje' => 15,
        ]);

        Livewire::test(GrupoActividades::class)
            ->set('grupoSeleccionadoId', $this->grupo->id)
            ->set('tipo', 'proyecto')
            ->assertSee('Proyecto planificado (Configuración)')
            ->assertSee('Proyecto Semestral — 25 %')
            ->assertDontSee('Actividad Resumen — 10 %')
            ->set('evaluacionConfiguradaId', $proyectoCfg->id)
            ->assertSet('titulo', 'Proyecto Semestral')
            ->assertSet('porcentajeTaller', '25')
            ->set('fechaLimite', today()->addDays(4)->toDateString())
            ->set('horaLimite', '23:59')
            ->call('crearActividad')
            ->assertHasNoErrors();

        $actividadProyecto = Actividad::where('titulo', 'Proyecto Semestral')->firstOrFail();
        $this->assertSame($actividadProyecto->id, $proyectoCfg->fresh()->actividad_id);
        $this->assertDatabaseCount('evaluaciones', 3);

        Livewire::test(GrupoActividades::class)
            ->set('grupoSeleccionadoId', $this->grupo->id)
            ->set('tipo', 'actividad')
            ->assertSee('Actividad Resumen — 10 %')
            ->assertDontSee('Seminario Especial — 15 %')
            ->set('tipo', 'otro')
            ->assertSee('Seminario Especial — 15 %')
            ->set('evaluacionConfiguradaId', $otroCfg->id)
            ->set('tipoPersonalizado', 'Seminario')
            ->set('fechaLimite', today()->addDays(5)->toDateString())
            ->set('horaLimite', '20:00')
            ->call('crearActividad')
            ->assertHasNoErrors();

        $actividadOtro = Actividad::where('titulo', 'Seminario Especial')->firstOrFail();
        $this->assertSame('seminario', $actividadOtro->tipo);
        $this->assertSame($actividadOtro->id, $otroCfg->fresh()->actividad_id);
        $this->assertSame($actividadCfg->id, $actividadCfg->fresh()->id);
        $this->assertDatabaseCount('evaluaciones', 3);
    }
}
