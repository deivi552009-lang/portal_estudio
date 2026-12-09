<?php

namespace Tests\Feature\Services;

use App\Models\Asistencia;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\AsistenciasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AsistenciasServiceTest extends TestCase
{
    use RefreshDatabase;

    private AsistenciasService $servicio;

    private Grupo $grupo;

    private Grupo $otroGrupo;

    private array $estudiantes = [];

    protected function setUp(): void
    {
        parent::setUp();

        $rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $usuarioDocente = User::factory()->create([
            'role_id' => $rolDocente->id,
        ]);

        $docente = Docente::create(['user_id' => $usuarioDocente->id]);

        $materia = Materia::create(['nombre' => 'Auditoría']);
        $otraMateria = Materia::create(['nombre' => 'Redes']);

        $this->grupo = Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $docente->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
        ]);

        $this->otroGrupo = Grupo::create([
            'materia_id' => $otraMateria->id,
            'docente_id' => $docente->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => now()->toDateString(),
        ]);

        for ($i = 0; $i < 4; $i++) {
            $user = User::factory()->create([
                'role_id' => $rolEstudiante->id,
            ]);

            $estudiante = Estudiante::create(['user_id' => $user->id]);
            $this->grupo->estudiantes()->attach($estudiante->id);
            $this->estudiantes[] = $estudiante;
        }

        $this->otroGrupo->estudiantes()->attach($this->estudiantes[0]->id);
        $this->grupo->load('estudiantes');

        $this->servicio = app(AsistenciasService::class);
    }

    public function test_guardar_asistencias_conserva_observacion_para_todos_los_estados(): void
    {
        $fecha = '2026-12-07';

        $this->servicio->guardarAsistencias($this->grupo, $fecha, [
            $this->estudiantes[0]->id => [
                'estado' => 'presente',
                'observacion' => '  Participó activamente  ',
            ],
            $this->estudiantes[1]->id => [
                'estado' => 'ausente',
                'observacion' => '  No avisó  ',
            ],
            $this->estudiantes[2]->id => [
                'estado' => 'tarde',
                'observacion' => 'Llegó 10 min tarde',
            ],
            $this->estudiantes[3]->id => [
                'estado' => 'excusa',
                'observacion' => 'Cita médica',
            ],
        ]);

        $this->assertDatabaseHas('asistencias', [
            'grupo_id' => $this->grupo->id,
            'estudiante_id' => $this->estudiantes[0]->id,
            'fecha' => $fecha,
            'presente' => 'presente',
            'observacion' => 'Participó activamente',
        ]);

        $this->assertDatabaseHas('asistencias', [
            'grupo_id' => $this->grupo->id,
            'estudiante_id' => $this->estudiantes[1]->id,
            'fecha' => $fecha,
            'presente' => 'ausente',
            'observacion' => 'No avisó',
        ]);

        $this->assertDatabaseHas('asistencias', [
            'grupo_id' => $this->grupo->id,
            'estudiante_id' => $this->estudiantes[2]->id,
            'fecha' => $fecha,
            'presente' => 'tarde',
            'observacion' => 'Llegó 10 min tarde',
        ]);

        $this->assertDatabaseHas('asistencias', [
            'grupo_id' => $this->grupo->id,
            'estudiante_id' => $this->estudiantes[3]->id,
            'fecha' => $fecha,
            'presente' => 'excusa',
            'observacion' => 'Cita médica',
        ]);

        $cargadas = $this->servicio->asistenciaPorFecha($this->grupo, $fecha);

        $this->assertSame('Participó activamente', $cargadas[$this->estudiantes[0]->id]['observacion']);
        $this->assertSame('No avisó', $cargadas[$this->estudiantes[1]->id]['observacion']);
        $this->assertSame('Llegó 10 min tarde', $cargadas[$this->estudiantes[2]->id]['observacion']);
        $this->assertSame('Cita médica', $cargadas[$this->estudiantes[3]->id]['observacion']);
    }

    public function test_guardar_asistencias_guarda_null_cuando_la_observacion_esta_vacia(): void
    {
        $fecha = '2026-12-07';

        $this->servicio->guardarAsistencias($this->grupo, $fecha, [
            $this->estudiantes[0]->id => [
                'estado' => 'presente',
                'observacion' => '   ',
            ],
            $this->estudiantes[1]->id => [
                'estado' => 'ausente',
                'observacion' => '',
            ],
        ]);

        $this->assertDatabaseHas('asistencias', [
            'grupo_id' => $this->grupo->id,
            'estudiante_id' => $this->estudiantes[0]->id,
            'fecha' => $fecha,
            'presente' => 'presente',
            'observacion' => null,
        ]);

        $this->assertDatabaseHas('asistencias', [
            'grupo_id' => $this->grupo->id,
            'estudiante_id' => $this->estudiantes[1]->id,
            'fecha' => $fecha,
            'presente' => 'ausente',
            'observacion' => null,
        ]);
    }

    public function test_ultimas_sesiones_por_estudiante_devuelve_historial_reciente_ordenado_cronologicamente(): void
    {
        $est0 = $this->estudiantes[0];
        $est1 = $this->estudiantes[1];
        $est2 = $this->estudiantes[2];

        $registrosEst0 = [
            '2026-11-10' => 'ausente',
            '2026-11-17' => 'presente',
            '2026-11-24' => 'tarde',
            '2026-12-01' => 'excusa',
            '2026-12-03' => 'presente',
            '2026-12-05' => 'tarde',
            '2026-12-07' => 'presente',
        ];

        foreach ($registrosEst0 as $fecha => $estado) {
            Asistencia::create([
                'grupo_id' => $this->grupo->id,
                'estudiante_id' => $est0->id,
                'fecha' => $fecha,
                'presente' => $estado,
            ]);
        }

        // Registro en otro grupo no debe mezclarse
        Asistencia::create([
            'grupo_id' => $this->otroGrupo->id,
            'estudiante_id' => $est0->id,
            'fecha' => '2026-12-08',
            'presente' => 'ausente',
        ]);

        Asistencia::create([
            'grupo_id' => $this->grupo->id,
            'estudiante_id' => $est1->id,
            'fecha' => '2026-12-06',
            'presente' => 'excusa',
        ]);

        Asistencia::create([
            'grupo_id' => $this->grupo->id,
            'estudiante_id' => $est1->id,
            'fecha' => '2026-12-01',
            'presente' => 'presente',
        ]);

        $historial = $this->servicio->ultimasSesionesPorEstudiante($this->grupo);

        $this->assertSame([
            ['fecha' => '2026-11-24', 'estado' => 'tarde'],
            ['fecha' => '2026-12-01', 'estado' => 'excusa'],
            ['fecha' => '2026-12-03', 'estado' => 'presente'],
            ['fecha' => '2026-12-05', 'estado' => 'tarde'],
            ['fecha' => '2026-12-07', 'estado' => 'presente'],
        ], $historial[$est0->id]);

        $this->assertSame([
            ['fecha' => '2026-12-01', 'estado' => 'presente'],
            ['fecha' => '2026-12-06', 'estado' => 'excusa'],
        ], $historial[$est1->id]);

        $this->assertSame([], $historial[$est2->id]);
    }
}
