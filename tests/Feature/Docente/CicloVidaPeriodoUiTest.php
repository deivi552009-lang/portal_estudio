<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\Calendario;
use App\Livewire\Docente\ConfiguracionPeriodos;
use App\Livewire\Docente\GrupoAsistencia;
use App\Livewire\Docente\GrupoEstudiantes;
use App\Livewire\Docente\GrupoNotas;
use App\Livewire\Docente\HistorialAsistencia;
use App\Models\Asistencia;
use App\Models\CalendarioEvento;
use App\Models\Calificacion;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Periodo;
use App\Models\Role;
use App\Models\User;
use App\Services\ContextoPeriodoDocenteService;
use App\Services\PeriodoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CicloVidaPeriodoUiTest extends TestCase
{
    use RefreshDatabase;

    private User $userDocente;

    private Docente $docente;

    private Estudiante $estudiante;

    private Materia $materia;

    private Periodo $periodo1;

    private Periodo $periodo2;

    private Grupo $grupoP1;

    protected function setUp(): void
    {
        parent::setUp();

        $rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->userDocente = User::factory()->create(['role_id' => $rolDocente->id]);
        $this->docente = Docente::create(['user_id' => $this->userDocente->id]);

        $userEst = User::factory()->create(['name' => 'Carlos Estudiante', 'role_id' => $rolEstudiante->id]);
        $this->estudiante = Estudiante::create(['user_id' => $userEst->id]);

        $this->materia = Materia::create(['nombre' => 'Estructuras de Datos']);

        $periodoService = app(PeriodoService::class);

        $this->periodo1 = Periodo::create([
            'docente_id' => $this->docente->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 1 — 2026',
            'codigo' => '2026-1',
            'anio' => 2026,
            'numero_ciclo' => 1,
            'tipo_matricula' => Periodo::MATRICULA_FECHAS_FIJAS,
            'clases_inicio' => '2026-01-15',
            'clases_fin' => '2026-06-15',
            'activo' => true,
            'configuracion_reglas' => $periodoService->reglasPorDefecto(Periodo::TIPO_SEMESTRAL),
        ]);

        $this->periodo2 = Periodo::create([
            'docente_id' => $this->docente->id,
            'nomenclatura' => 'Semestre',
            'tipo_ciclo' => Periodo::TIPO_SEMESTRAL,
            'nombre' => 'Semestre 2 — 2026',
            'codigo' => '2026-2',
            'anio' => 2026,
            'numero_ciclo' => 2,
            'tipo_matricula' => Periodo::MATRICULA_FECHAS_FIJAS,
            'clases_inicio' => '2026-07-15',
            'clases_fin' => '2026-12-10',
            'activo' => true,
            'configuracion_reglas' => $periodoService->reglasPorDefecto(Periodo::TIPO_SEMESTRAL),
        ]);

        $this->grupoP1 = Grupo::create([
            'materia_id' => $this->materia->id,
            'docente_id' => $this->docente->id,
            'periodo_id' => $this->periodo1->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-01-15',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '10:00:00',
            'jornada' => 'Diurna',
            'dia_clase' => 'Lunes',
            'estado' => Grupo::ESTADO_ACTIVO,
        ]);
        $this->grupoP1->estudiantes()->attach([$this->estudiante->id]);
    }

    public function test_switch_en_configuracion_periodos_abre_modal_desactiva_y_reactiva(): void
    {
        Livewire::actingAs($this->userDocente)
            ->test(ConfiguracionPeriodos::class)
            ->call('solicitarCambioEstado', $this->periodo1->id)
            ->assertSet('modalConfirmarEstadoAbierto', true)
            ->assertSee('Desactivar período')
            ->assertSee('modo solo lectura')
            ->call('confirmarCambioEstado')
            ->assertSet('modalConfirmarEstadoAbierto', false);

        $this->assertFalse($this->periodo1->fresh()->estaActivo());
        $this->assertSame(Grupo::ESTADO_CERRADO, $this->grupoP1->fresh()->estado);

        Livewire::actingAs($this->userDocente)
            ->test(ConfiguracionPeriodos::class)
            ->call('solicitarCambioEstado', $this->periodo1->id)
            ->assertSet('modalConfirmarEstadoAbierto', true)
            ->assertSee('Reactivar período')
            ->call('confirmarCambioEstado');

        $this->assertTrue($this->periodo1->fresh()->estaActivo());
        $this->assertSame(Grupo::ESTADO_ACTIVO, $this->grupoP1->fresh()->estado);
    }

    public function test_notas_en_periodo_cerrado_bloquea_evaluaciones_y_permite_nivelacion_independiente(): void
    {
        $eval = Evaluacion::create([
            'grupo_id' => $this->grupoP1->id,
            'nombre' => 'Parcial Único',
            'tipo' => 'parcial',
            'porcentaje' => 100,
        ]);
        Calificacion::create([
            'evaluacion_id' => $eval->id,
            'estudiante_id' => $this->estudiante->id,
            'nota' => 2.2,
        ]);

        app(PeriodoService::class)->desactivarPeriodo($this->docente, $this->periodo1->id);

        Livewire::actingAs($this->userDocente)
            ->test(GrupoNotas::class, ['grupoId' => $this->grupoP1->id])
            ->assertSee('Período cerrado · Modo solo lectura')
            ->assertSee('Nivelaciones / Recuperaciones Independientes')
            ->set('nuevaEvaluacionNombre', 'Intento Bloqueado')
            ->call('agregarEvaluacion')
            ->assertHasErrors('periodo')
            ->set("nivelacionNotas.{$this->estudiante->id}", '3.5')
            ->set("nivelacionObservaciones.{$this->estudiante->id}", 'Aprobó recuperación')
            ->call('guardarNivelacion', $this->estudiante->id)
            ->assertHasNoErrors();

        $this->assertSame(1, Evaluacion::where('grupo_id', $this->grupoP1->id)->count());
        $this->assertEquals(2.2, (float) Calificacion::where('evaluacion_id', $eval->id)->value('nota'));
    }

    public function test_asistencia_reinicia_horas_en_fecha_nueva_y_conserva_historial_en_solo_lectura(): void
    {
        Asistencia::create([
            'grupo_id' => $this->grupoP1->id,
            'estudiante_id' => $this->estudiante->id,
            'fecha' => '2026-03-10',
            'presente' => 'presente',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '10:00:00',
            'duracion_horas' => 2.0,
        ]);

        $componente = Livewire::actingAs($this->userDocente)
            ->test(GrupoAsistencia::class, ['grupoId' => $this->grupoP1->id])
            ->set('fecha', '2026-03-10')
            ->assertSet('horaInicioClase', '08:00')
            ->assertSet('horaFinClase', '10:00')
            ->set('fecha', '2026-03-11')
            ->assertSet('horaInicioClase', '')
            ->assertSet('horaFinClase', '');

        app(PeriodoService::class)->desactivarPeriodo($this->docente, $this->periodo1->id);

        Livewire::actingAs($this->userDocente)
            ->test(HistorialAsistencia::class, ['grupoId' => $this->grupoP1->id])
            ->assertSee('Período cerrado · Modo solo lectura')
            ->assertSee('08:00–10:00');
    }

    public function test_filtro_periodo_persiste_y_periodo_nuevo_conserva_materias_limpias(): void
    {
        session([
            ContextoPeriodoDocenteService::SESSION_ANIO => 2026,
            ContextoPeriodoDocenteService::SESSION_PERIODO_ID => $this->periodo2->id,
        ]);

        Livewire::actingAs($this->userDocente)
            ->test(GrupoEstudiantes::class)
            ->assertSet('periodoFiltroId', (string) $this->periodo2->id)
            ->assertSet('horaInicio', '')
            ->assertSet('horaFin', '')
            ->assertSee('Estructuras de Datos')
            ->assertSee('Pendiente de configurar fecha y horario')
            ->assertSee('Importar estructura de período anterior');

        // El grupo original del ciclo anterior permanece intacto
        $this->grupoP1->refresh();
        $this->assertSame('08:00:00', $this->grupoP1->hora_inicio);
        $this->assertSame(1, $this->grupoP1->estudiantes()->count());

        // El grupo copiado al nuevo ciclo está limpio y sin estudiantes ni horario
        $grupoNuevo = Grupo::query()
            ->where('periodo_id', $this->periodo2->id)
            ->where('materia_id', $this->materia->id)
            ->firstOrFail();

        $this->assertNull($grupoNuevo->hora_inicio);
        $this->assertNull($grupoNuevo->hora_fin);
        $this->assertNull($grupoNuevo->jornada);
        $this->assertNull($grupoNuevo->dia_clase);
        $this->assertSame(0, $grupoNuevo->estudiantes()->count());

        // Al pulsar editar, los campos de fecha y horario aparecen vacíos para completar
        Livewire::actingAs($this->userDocente)
            ->test(GrupoEstudiantes::class)
            ->call('editar', $grupoNuevo->id)
            ->assertSet('fechaCreacion', '')
            ->assertSet('jornada', '')
            ->assertSet('diaClase', '')
            ->assertSet('horaInicio', '')
            ->assertSet('horaFin', '')
            ->assertSet('aula', '');

        // En el nuevo ciclo, Notas/Asistencia/Historial muestran el grupo limpio sin estudiantes
        Livewire::actingAs($this->userDocente)
            ->test(GrupoNotas::class)
            ->assertSet('grupo.id', $grupoNuevo->id);

        Livewire::actingAs($this->userDocente)
            ->test(GrupoAsistencia::class)
            ->assertSet('grupo.id', $grupoNuevo->id);

        Livewire::actingAs($this->userDocente)
            ->test(HistorialAsistencia::class)
            ->assertSet('grupo.id', $grupoNuevo->id);
    }

    public function test_cruce_horario_solo_valida_en_el_mismo_ciclo_y_eliminacion_no_reaparece(): void
    {
        $materiaAuditoria = Materia::create(['nombre' => 'Auditoria y control de sistemas']);
        Grupo::create([
            'materia_id' => $materiaAuditoria->id,
            'docente_id' => $this->docente->id,
            'periodo_id' => $this->periodo1->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-01-15',
            'hora_inicio' => '07:45:00',
            'hora_fin' => '08:30:00',
            'jornada' => 'Sabatina',
            'dia_clase' => 'Sábado',
            'estado' => Grupo::ESTADO_ACTIVO,
        ]);

        session([
            ContextoPeriodoDocenteService::SESSION_ANIO => 2026,
            ContextoPeriodoDocenteService::SESSION_PERIODO_ID => $this->periodo2->id,
        ]);

        $componente = Livewire::actingAs($this->userDocente)
            ->test(GrupoEstudiantes::class)
            ->assertSee('Auditoria y control de sistemas')
            ->assertSee('Estructuras de Datos');

        $grupoAuditoriaNuevo = Grupo::query()
            ->where('periodo_id', $this->periodo2->id)
            ->where('materia_id', $materiaAuditoria->id)
            ->firstOrFail();

        // Configurar Sábado 07:00-08:30 en el ciclo 2 NO debe cruzarse con el ciclo 1 (07:45-08:30)
        $componente
            ->call('editar', $grupoAuditoriaNuevo->id)
            ->set('periodoId', (string) $this->periodo2->id)
            ->set('fechaCreacion', '2026-07-20')
            ->set('jornada', 'Sabatina')
            ->set('diaClase', 'Sábado')
            ->set('horaInicio', '07:00')
            ->set('horaFin', '08:30')
            ->call('guardarGrupo')
            ->assertHasNoErrors();

        $grupoAuditoriaNuevo->refresh();
        $this->assertSame('07:00', substr((string) $grupoAuditoriaNuevo->hora_inicio, 0, 5));
        $this->assertSame('08:30', substr((string) $grupoAuditoriaNuevo->hora_fin, 0, 5));

        // Configurar otra materia en el MISMO ciclo 2 con horario solapado SÍ debe marcar cruce
        $grupoEstructurasNuevo = Grupo::query()
            ->where('periodo_id', $this->periodo2->id)
            ->where('materia_id', $this->materia->id)
            ->firstOrFail();

        $componente
            ->call('editar', $grupoEstructurasNuevo->id)
            ->set('periodoId', (string) $this->periodo2->id)
            ->set('fechaCreacion', '2026-07-20')
            ->set('jornada', 'Sabatina')
            ->set('diaClase', 'Sábado')
            ->set('horaInicio', '07:30')
            ->set('horaFin', '09:00')
            ->call('guardarGrupo')
            ->assertHasErrors('horaInicio');

        // Eliminar una materia en el nuevo ciclo y recargar NO la regenera
        $componente
            ->call('solicitarEliminacion', $grupoEstructurasNuevo->id)
            ->call('confirmarEliminacion');

        $this->assertNull(Grupo::find($grupoEstructurasNuevo->id));

        Livewire::actingAs($this->userDocente)
            ->test(GrupoEstudiantes::class)
            ->assertDontSee('Estructuras de Datos')
            ->assertSee('Auditoria y control de sistemas');
    }

    public function test_rutas_notas_asistencia_e_historial_sin_grupos_responden_200_con_boton_crear_grupos(): void
    {
        $this->actingAs($this->userDocente)
            ->withSession([
                ContextoPeriodoDocenteService::SESSION_ANIO => 2026,
                ContextoPeriodoDocenteService::SESSION_PERIODO_ID => $this->periodo2->id,
            ]);

        foreach ([
            route('docente.notas'),
            route('docente.asistencia'),
            route('docente.asistencia.historial'),
        ] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('Aún no tienes grupos en este ciclo')
                ->assertSee('Crear mis grupos')
                ->assertSee(route('docente.grupos'), false);
        }
    }

    public function test_calendario_se_limpia_al_cambiar_a_nuevo_ciclo_y_bloquea_edicion_en_cerrado(): void
    {
        $fechaHoy = now()->toDateString();
        $eventoP1 = CalendarioEvento::create([
            'docente_id' => $this->docente->id,
            'titulo' => 'Evento exclusivo del Semestre 1',
            'fecha' => $fechaHoy,
            'hora_inicio' => '09:00:00',
            'tipo' => CalendarioEvento::TIPO_EVENTO,
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'es_importante' => false,
            'notificar_el_dia' => false,
        ]);
        $eventoP1->grupos()->attach([$this->grupoP1->id]);

        $this->periodo1->forceFill(['created_at' => now()->subDays(5)])->save();
        $this->periodo2->forceFill(['created_at' => now()])->save();

        // Al entrar al período 1, ve el evento del grupo de P1
        session([
            ContextoPeriodoDocenteService::SESSION_ANIO => 2026,
            ContextoPeriodoDocenteService::SESSION_PERIODO_ID => $this->periodo1->id,
        ]);

        $comp = Livewire::actingAs($this->userDocente)
            ->test(Calendario::class)
            ->assertSet('periodoFiltroId', (string) $this->periodo1->id)
            ->assertSee('Evento exclusivo del Semestre 1');

        // Al cambiar al nuevo ciclo P2 (sin grupos), el calendario arranca limpio
        $comp->set('periodoFiltroId', (string) $this->periodo2->id)
            ->assertSet('gruposOpciones', [])
            ->assertDontSee('Evento exclusivo del Semestre 1');

        // En período cerrado, el calendario entra en modo solo lectura y bloquea creación
        app(PeriodoService::class)->desactivarPeriodo($this->docente, $this->periodo1->id);

        session([
            ContextoPeriodoDocenteService::SESSION_ANIO => 2026,
            ContextoPeriodoDocenteService::SESSION_PERIODO_ID => $this->periodo1->id,
        ]);

        Livewire::actingAs($this->userDocente)
            ->test(Calendario::class)
            ->assertSee('Período cerrado · Modo solo lectura')
            ->call('abrirModalCrear', $fechaHoy)
            ->assertSet('mostrarModalEvento', false)
            ->assertHasErrors('evento');
    }
}
