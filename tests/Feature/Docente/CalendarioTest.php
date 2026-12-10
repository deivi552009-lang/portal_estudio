<?php

namespace Tests\Feature\Docente;

use App\Livewire\Calendario\NotificacionesCalendario;
use App\Livewire\Docente\Calendario;
use App\Models\Actividad;
use App\Models\CalendarioEvento;
use App\Models\CalendarioNotificacion;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\CalendarioNotificacionService;
use App\Services\CalendarioService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CalendarioTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $usuarioDocente;

    private Docente $docente;

    private User $otroUsuarioDocente;

    private Docente $otroDocente;

    private Grupo $grupoA;

    private Grupo $grupoB;

    private Grupo $grupoAjeno;

    private User $usuarioEstudianteA1;

    private Estudiante $estudianteA1;

    private User $usuarioEstudianteA2;

    private Estudiante $estudianteA2;

    private User $usuarioEstudianteB;

    private Estudiante $estudianteB;

    private User $usuarioEstudianteAjeno;

    private Estudiante $estudianteAjeno;

    protected function setUp(): void
    {
        parent::setUp();

        // Miércoles 2026-12-09 09:30 AM en America/Bogota.
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 9, 30, 0, CalendarioService::ZONA_HORARIA));

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocente = User::factory()->create([
            'name' => 'Docente Calendario',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docente = Docente::create([
            'user_id' => $this->usuarioDocente->id,
        ]);

        $this->otroUsuarioDocente = User::factory()->create([
            'name' => 'Docente Externo',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->otroDocente = Docente::create([
            'user_id' => $this->otroUsuarioDocente->id,
        ]);

        $this->grupoA = $this->crearGrupo(
            $this->docente,
            'Programación Web',
            1,
            2026,
            'Miércoles',
            '08:00:00',
            '10:00:00',
            'Diurna'
        );

        $this->grupoB = $this->crearGrupo(
            $this->docente,
            'Bases de Datos',
            2,
            2026,
            'Viernes',
            '14:00:00',
            '16:00:00',
            'Nocturna'
        );

        $this->grupoAjeno = $this->crearGrupo(
            $this->otroDocente,
            'Física Cuántica',
            1,
            2026,
            'Lunes',
            '10:00:00',
            '12:00:00',
            'Diurna'
        );

        $this->usuarioEstudianteA1 = User::factory()->create([
            'name' => 'Ana Pérez',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudianteA1 = Estudiante::create([
            'user_id' => $this->usuarioEstudianteA1->id,
            'carrera' => 'Ingeniería',
        ]);

        $this->usuarioEstudianteA2 = User::factory()->create([
            'name' => 'Carlos Gómez',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudianteA2 = Estudiante::create([
            'user_id' => $this->usuarioEstudianteA2->id,
            'carrera' => 'Ingeniería',
        ]);

        $this->usuarioEstudianteB = User::factory()->create([
            'name' => 'Beatriz Ruiz',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudianteB = Estudiante::create([
            'user_id' => $this->usuarioEstudianteB->id,
            'carrera' => 'Sistemas',
        ]);

        $this->usuarioEstudianteAjeno = User::factory()->create([
            'name' => 'Zaira Externa',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudianteAjeno = Estudiante::create([
            'user_id' => $this->usuarioEstudianteAjeno->id,
            'carrera' => 'Física',
        ]);

        $this->grupoA->estudiantes()->attach([
            $this->estudianteA1->id,
            $this->estudianteA2->id,
        ]);
        $this->grupoB->estudiantes()->attach($this->estudianteB->id);
        $this->grupoAjeno->estudiantes()->attach($this->estudianteAjeno->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_acceso_autorizado_a_calendario_docente_y_bloqueos(): void
    {
        $this->get(route('docente.calendario'))
            ->assertRedirect(route('login'));

        $this->actingAs($this->usuarioEstudianteA1)
            ->get(route('docente.calendario'))
            ->assertForbidden();

        $docenteSinPerfil = User::factory()->create([
            'role_id' => $this->rolDocente->id,
        ]);

        $this->actingAs($docenteSinPerfil)
            ->get(route('docente.calendario'))
            ->assertForbidden();

        $response = $this->actingAs($this->usuarioDocente)
            ->get(route('docente.calendario'))
            ->assertOk();

        $response->assertSee('Calendario')
            ->assertSee(route('docente.calendario'), false)
            ->assertSee('Notificaciones del calendario');
    }

    public function test_creacion_de_evento_para_grupos_especificos_y_validacion_de_pertenencia(): void
    {
        $this->actingAs($this->usuarioDocente);

        // Requiere al menos un grupo cuando alcance = grupos.
        Livewire::test(Calendario::class)
            ->call('abrirModalCrear', '2026-12-10')
            ->set('formTitulo', 'Asesoría sin grupo')
            ->set('formFecha', '2026-12-10')
            ->set('formHoraInicio', '10:00')
            ->set('formHoraFin', '11:00')
            ->set('formAlcance', CalendarioEvento::ALCANCE_GRUPOS)
            ->set('formGrupoIds', [])
            ->call('guardarEvento')
            ->assertHasErrors('formGrupoIds')
            ->assertSet('mostrarModalEvento', true);

        // Rechaza grupo de otro docente (incluso mezclado con un grupo propio).
        Livewire::test(Calendario::class)
            ->call('abrirModalCrear', '2026-12-10')
            ->set('formTitulo', 'Asesoría grupo ajeno')
            ->set('formFecha', '2026-12-10')
            ->set('formHoraInicio', '10:00')
            ->set('formAlcance', CalendarioEvento::ALCANCE_GRUPOS)
            ->set('formGrupoIds', [$this->grupoA->id, $this->grupoAjeno->id])
            ->call('guardarEvento')
            ->assertHasErrors('formGrupoIds');

        $this->assertDatabaseCount('calendario_eventos', 0);

        // Crea correctamente para grupo propio.
        Livewire::test(Calendario::class)
            ->call('abrirModalCrear', '2026-12-10')
            ->set('formTitulo', 'Asesoría Programación Web')
            ->set('formFecha', '2026-12-10')
            ->set('formHoraInicio', '10:00')
            ->set('formHoraFin', '11:30')
            ->set('formUbicacion', 'Sala 204')
            ->set('formDescripcion', 'Revisión de proyectos')
            ->set('formTipo', CalendarioEvento::TIPO_TUTORIA)
            ->set('formAlcance', CalendarioEvento::ALCANCE_GRUPOS)
            ->set('formGrupoIds', [$this->grupoA->id])
            ->call('guardarEvento')
            ->assertHasNoErrors()
            ->assertSet('mostrarModalEvento', false)
            ->assertSet('fechaSeleccionada', '2026-12-10')
            ->assertSee('Asesoría Programación Web');

        $evento = CalendarioEvento::query()->firstOrFail();

        $this->assertSame($this->docente->id, $evento->docente_id);
        $this->assertSame(CalendarioEvento::ALCANCE_GRUPOS, $evento->alcance);
        $this->assertSame(CalendarioEvento::TIPO_TUTORIA, $evento->tipo);
        $this->assertSame('10:00:00', $evento->hora_inicio);
        $this->assertSame('11:30:00', $evento->hora_fin);
        $this->assertDatabaseHas('calendario_evento_grupo', [
            'calendario_evento_id' => $evento->id,
            'grupo_id' => $this->grupoA->id,
        ]);
        $this->assertDatabaseMissing('calendario_evento_grupo', [
            'calendario_evento_id' => $evento->id,
            'grupo_id' => $this->grupoB->id,
        ]);
    }

    public function test_creacion_de_evento_para_todos_mis_grupos_y_general_para_todos_los_alumnos(): void
    {
        $this->actingAs($this->usuarioDocente);

        Livewire::test(Calendario::class)
            ->call('abrirModalCrear', '2026-12-11')
            ->set('formTitulo', 'Reunión de cierre de semestre')
            ->set('formFecha', '2026-12-11')
            ->set('formHoraInicio', '16:00')
            ->set('formHoraFin', '17:00')
            ->set('formTipo', CalendarioEvento::TIPO_REUNION)
            ->set('formAlcance', CalendarioEvento::ALCANCE_TODOS_GRUPOS)
            ->set('formGrupoIds', [$this->grupoA->id])
            ->call('guardarEvento')
            ->assertHasNoErrors()
            ->assertSee('Reunión de cierre de semestre')
            ->assertSee('Todos mis grupos');

        $eventoGrupos = CalendarioEvento::query()
            ->where('titulo', 'Reunión de cierre de semestre')
            ->firstOrFail();

        $this->assertSame(CalendarioEvento::ALCANCE_TODOS_GRUPOS, $eventoGrupos->alcance);
        $this->assertCount(0, $eventoGrupos->grupos);

        Livewire::test(Calendario::class)
            ->call('abrirModalCrear', '2026-12-12')
            ->set('formTitulo', 'Jornada Académica Institucional')
            ->set('formFecha', '2026-12-12')
            ->set('formHoraInicio', '09:00')
            ->set('formTipo', CalendarioEvento::TIPO_IMPORTANTE)
            ->set('formAlcance', CalendarioEvento::ALCANCE_TODOS_ALUMNOS)
            ->assertSet('formEsImportante', true)
            ->call('guardarEvento')
            ->assertHasNoErrors()
            ->assertSee('Jornada Académica Institucional')
            ->assertSee('General · Todos los alumnos');

        $eventoGeneral = CalendarioEvento::query()
            ->where('titulo', 'Jornada Académica Institucional')
            ->firstOrFail();

        $this->assertSame(CalendarioEvento::ALCANCE_TODOS_ALUMNOS, $eventoGeneral->alcance);
        $this->assertTrue($eventoGeneral->es_importante);
        $this->assertCount(0, $eventoGeneral->grupos);
    }

    public function test_validacion_de_hora_inicio_obligatoria_y_hora_fin_posterior(): void
    {
        $this->actingAs($this->usuarioDocente);

        // Hora de inicio obligatoria.
        Livewire::test(Calendario::class)
            ->call('abrirModalCrear', '2026-12-10')
            ->set('formTitulo', 'Sin hora inicio')
            ->set('formFecha', '2026-12-10')
            ->set('formHoraInicio', '')
            ->call('guardarEvento')
            ->assertHasErrors('formHoraInicio');

        // Formato inválido en hora de inicio.
        Livewire::test(Calendario::class)
            ->call('abrirModalCrear', '2026-12-10')
            ->set('formTitulo', 'Hora inválida')
            ->set('formFecha', '2026-12-10')
            ->set('formHoraInicio', '25:99')
            ->call('guardarEvento')
            ->assertHasErrors('formHoraInicio');

        // Hora fin igual a hora inicio.
        Livewire::test(Calendario::class)
            ->call('abrirModalCrear', '2026-12-10')
            ->set('formTitulo', 'Hora fin igual')
            ->set('formFecha', '2026-12-10')
            ->set('formHoraInicio', '10:00')
            ->set('formHoraFin', '10:00')
            ->call('guardarEvento')
            ->assertHasErrors('formHoraFin');

        // Hora fin anterior a hora inicio.
        Livewire::test(Calendario::class)
            ->call('abrirModalCrear', '2026-12-10')
            ->set('formTitulo', 'Hora fin menor')
            ->set('formFecha', '2026-12-10')
            ->set('formHoraInicio', '10:00')
            ->set('formHoraFin', '09:15')
            ->call('guardarEvento')
            ->assertHasErrors('formHoraFin');

        $this->assertDatabaseCount('calendario_eventos', 0);

        // Hora fin opcional válida y hora fin posterior válida.
        Livewire::test(Calendario::class)
            ->call('abrirModalCrear', '2026-12-10')
            ->set('formTitulo', 'Evento sin hora fin')
            ->set('formFecha', '2026-12-10')
            ->set('formHoraInicio', '08:30')
            ->set('formHoraFin', '')
            ->call('guardarEvento')
            ->assertHasNoErrors();

        Livewire::test(Calendario::class)
            ->call('abrirModalCrear', '2026-12-10')
            ->set('formTitulo', 'Evento con rango válido')
            ->set('formFecha', '2026-12-10')
            ->set('formHoraInicio', '10:00')
            ->set('formHoraFin', '11:45')
            ->call('guardarEvento')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('calendario_eventos', 2);
    }

    public function test_multiples_eventos_en_un_mismo_dia_con_guardar_y_agregar_otro(): void
    {
        $this->actingAs($this->usuarioDocente);

        $component = Livewire::test(Calendario::class)
            ->call('abrirModalCrear', '2026-12-14')
            ->set('formTitulo', 'Sesión Mañana')
            ->set('formFecha', '2026-12-14')
            ->set('formHoraInicio', '08:00')
            ->set('formHoraFin', '09:30')
            ->set('formUbicacion', 'Aula 101')
            ->set('formAlcance', CalendarioEvento::ALCANCE_TODOS_GRUPOS)
            ->call('guardarYAgregarOtro')
            ->assertHasNoErrors()
            ->assertSet('mostrarModalEvento', true)
            ->assertSet('fechaSeleccionada', '2026-12-14')
            ->assertSet('formFecha', '2026-12-14')
            ->assertSet('formTitulo', '')
            ->assertSet('formHoraFin', '')
            ->assertSet('formUbicacion', '')
            ->assertSet('formDescripcion', '');

        $component
            ->set('formTitulo', 'Sesión Tarde')
            ->set('formHoraInicio', '15:00')
            ->set('formHoraFin', '16:30')
            ->set('formUbicacion', 'Aula 202')
            ->call('guardarEvento')
            ->assertHasNoErrors()
            ->assertSet('mostrarModalEvento', false)
            ->assertSet('fechaSeleccionada', '2026-12-14');

        $agenda = $component->viewData('agendaDelDia');
        $titulos = array_column($agenda, 'titulo');

        $this->assertSame(['Sesión Mañana', 'Sesión Tarde'], $titulos);
        $component->assertSee('Sesión Mañana')
            ->assertSee('Sesión Tarde')
            ->assertSee('2 eventos programados');
    }

    public function test_edicion_eliminacion_en_cascada_y_bloqueo_a_eventos_de_otro_docente(): void
    {
        $calendarioService = app(CalendarioService::class);
        $notificacionService = app(CalendarioNotificacionService::class);

        $eventoPropio = $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Evento Original',
            'descripcion' => 'Descripción inicial',
            'fecha' => '2026-12-15',
            'hora_inicio' => '09:00',
            'hora_fin' => '10:00',
            'ubicacion' => 'Lab 1',
            'tipo' => CalendarioEvento::TIPO_EVENTO,
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoA->id],
            'es_importante' => false,
            'notificar_el_dia' => true,
        ]);

        $notificacionService->notificarEventoManualmente($eventoPropio, $this->docente);

        $tallerNoRelacionado = Actividad::create([
            'grupo_id' => $this->grupoA->id,
            'tipo' => 'taller',
            'titulo' => 'Taller Independiente',
            'fecha_limite' => '2026-12-15',
            'hora_limite' => '23:59:00',
        ]);

        $notifNoRelacionada = CalendarioNotificacion::create([
            'user_id' => $this->usuarioDocente->id,
            'origen_tipo' => CalendarioNotificacion::ORIGEN_TALLER,
            'origen_id' => $tallerNoRelacionado->id,
            'fecha_evento' => '2026-12-15',
            'hora_evento' => '11:59 PM',
            'titulo' => 'Entrega Taller: Taller Independiente',
            'mensaje' => 'Recordatorio independiente',
        ]);

        $eventoAjeno = $calendarioService->crearEvento($this->otroDocente, [
            'titulo' => 'Evento Ajeno Secreto',
            'fecha' => '2026-12-15',
            'hora_inicio' => '11:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoAjeno->id],
        ]);

        $this->actingAs($this->usuarioDocente);

        // Editar evento propio.
        Livewire::test(Calendario::class)
            ->call('abrirModalEditar', $eventoPropio->id)
            ->assertSet('mostrarModalEvento', true)
            ->assertSet('eventoEditandoId', $eventoPropio->id)
            ->assertSet('formTitulo', 'Evento Original')
            ->assertSet('formFecha', '2026-12-15')
            ->assertSet('formHoraInicio', '09:00')
            ->assertSet('formHoraFin', '10:00')
            ->assertSet('formGrupoIds', [$this->grupoA->id])
            ->set('formTitulo', 'Evento Actualizado')
            ->set('formHoraInicio', '10:30')
            ->set('formHoraFin', '12:00')
            ->set('formGrupoIds', [$this->grupoB->id])
            ->call('guardarEvento')
            ->assertHasNoErrors()
            ->assertSet('mostrarModalEvento', false);

        $eventoPropio->refresh();
        $this->assertSame('Evento Actualizado', $eventoPropio->titulo);
        $this->assertSame('10:30:00', $eventoPropio->hora_inicio);
        $this->assertSame([$this->grupoB->id], $eventoPropio->grupos()->pluck('grupos.id')->all());

        // Eliminar evento propio borra evento, pivot y notificaciones del evento, conservando otras.
        $this->assertDatabaseHas('calendario_notificaciones', [
            'origen_tipo' => CalendarioNotificacion::ORIGEN_EVENTO,
            'origen_id' => $eventoPropio->id,
        ]);

        Livewire::test(Calendario::class)
            ->call('solicitarEliminarEvento', $eventoPropio->id)
            ->assertSet('eventoEliminarId', $eventoPropio->id)
            ->assertSet('eventoEliminarTitulo', 'Evento Actualizado')
            ->call('confirmarEliminarEvento')
            ->assertHasNoErrors()
            ->assertSet('eventoEliminarId', null)
            ->assertDispatched('calendario-notificaciones-actualizadas');

        $this->assertDatabaseMissing('calendario_eventos', ['id' => $eventoPropio->id]);
        $this->assertDatabaseMissing('calendario_evento_grupo', ['calendario_evento_id' => $eventoPropio->id]);
        $this->assertDatabaseMissing('calendario_notificaciones', [
            'origen_tipo' => CalendarioNotificacion::ORIGEN_EVENTO,
            'origen_id' => $eventoPropio->id,
        ]);
        $this->assertDatabaseHas('calendario_notificaciones', ['id' => $notifNoRelacionada->id]);

        // Bloqueo editar / eliminar / notificar evento de otro docente.
        try {
            Livewire::test(Calendario::class)->call('abrirModalEditar', $eventoAjeno->id);
            $this->fail('Debió lanzar ModelNotFoundException al abrirModalEditar de un evento ajeno.');
        } catch (ModelNotFoundException) {
            $this->addToAssertionCount(1);
        }

        try {
            Livewire::test(Calendario::class)->call('solicitarEliminarEvento', $eventoAjeno->id);
            $this->fail('Debió lanzar ModelNotFoundException al solicitarEliminarEvento de un evento ajeno.');
        } catch (ModelNotFoundException) {
            $this->addToAssertionCount(1);
        }

        try {
            Livewire::test(Calendario::class)->call('notificarEventoAhora', $eventoAjeno->id);
            $this->fail('Debió lanzar ModelNotFoundException al notificarEventoAhora de un evento ajeno.');
        } catch (ModelNotFoundException) {
            $this->addToAssertionCount(1);
        }

        try {
            $notificacionService->notificarEventoManualmente($eventoAjeno, $this->docente);
            $this->fail('Debió abortar con 403 al notificar manualmente un evento ajeno.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        try {
            Livewire::test(Calendario::class)->set('eventoEditandoId', $eventoAjeno->id);
            $this->fail('Debió bloquear la manipulación de propiedad Locked eventoEditandoId.');
        } catch (CannotUpdateLockedPropertyException) {
            $this->addToAssertionCount(1);
        }

        $this->assertDatabaseHas('calendario_eventos', ['id' => $eventoAjeno->id]);
    }

    public function test_alternar_importante_y_envio_manual_de_aviso_idempotente(): void
    {
        $calendarioService = app(CalendarioService::class);

        $eventoGrupos = $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Charla Especial Grupo A',
            'fecha' => '2026-12-16',
            'hora_inicio' => '14:00',
            'hora_fin' => '15:00',
            'ubicacion' => 'Auditorio',
            'tipo' => CalendarioEvento::TIPO_EVENTO,
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoA->id],
            'es_importante' => false,
            'notificar_el_dia' => true,
        ]);

        $this->actingAs($this->usuarioDocente);

        Livewire::test(Calendario::class)
            ->call('alternarImportante', $eventoGrupos->id)
            ->assertHasNoErrors();

        $this->assertTrue($eventoGrupos->fresh()->es_importante);

        Livewire::test(Calendario::class)
            ->call('alternarImportante', $eventoGrupos->id)
            ->assertHasNoErrors();

        $this->assertFalse($eventoGrupos->fresh()->es_importante);

        // Envío manual para grupos específicos.
        $this->assertNull($eventoGrupos->aviso_enviado_at);

        Livewire::test(Calendario::class)
            ->call('notificarEventoAhora', $eventoGrupos->id)
            ->assertHasNoErrors()
            ->assertDispatched('calendario-notificaciones-actualizadas');

        $eventoGrupos->refresh();
        $this->assertNotNull($eventoGrupos->aviso_enviado_at);

        $destinatariosEsperados = [
            $this->usuarioDocente->id,
            $this->usuarioEstudianteA1->id,
            $this->usuarioEstudianteA2->id,
        ];

        $userIdsNotificados = CalendarioNotificacion::query()
            ->where('origen_tipo', CalendarioNotificacion::ORIGEN_EVENTO)
            ->where('origen_id', $eventoGrupos->id)
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $this->assertEqualsCanonicalizing($destinatariosEsperados, $userIdsNotificados);
        $this->assertDatabaseMissing('calendario_notificaciones', [
            'origen_tipo' => CalendarioNotificacion::ORIGEN_EVENTO,
            'origen_id' => $eventoGrupos->id,
            'user_id' => $this->usuarioEstudianteB->id,
        ]);
        $this->assertDatabaseMissing('calendario_notificaciones', [
            'origen_tipo' => CalendarioNotificacion::ORIGEN_EVENTO,
            'origen_id' => $eventoGrupos->id,
            'user_id' => $this->usuarioEstudianteAjeno->id,
        ]);

        // Segunda ejecución es idempotente y no duplica.
        Livewire::test(Calendario::class)
            ->call('notificarEventoAhora', $eventoGrupos->id)
            ->assertHasNoErrors();

        $this->assertSame(
            3,
            CalendarioNotificacion::query()
                ->where('origen_tipo', CalendarioNotificacion::ORIGEN_EVENTO)
                ->where('origen_id', $eventoGrupos->id)
                ->count()
        );

        // Envío manual para todos mis grupos (excluye estudiantes de otro docente).
        $eventoTodosGrupos = $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Aviso Todos Mis Grupos',
            'fecha' => '2026-12-17',
            'hora_inicio' => '08:00',
            'alcance' => CalendarioEvento::ALCANCE_TODOS_GRUPOS,
        ]);

        Livewire::test(Calendario::class)
            ->call('notificarEventoAhora', $eventoTodosGrupos->id)
            ->assertHasNoErrors();

        $userIdsTodosGrupos = CalendarioNotificacion::query()
            ->where('origen_tipo', CalendarioNotificacion::ORIGEN_EVENTO)
            ->where('origen_id', $eventoTodosGrupos->id)
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $this->assertEqualsCanonicalizing([
            $this->usuarioDocente->id,
            $this->usuarioEstudianteA1->id,
            $this->usuarioEstudianteA2->id,
            $this->usuarioEstudianteB->id,
        ], $userIdsTodosGrupos);

        // Envío manual general para todos los alumnos (incluye estudiantes de otros docentes).
        $eventoTodosAlumnos = $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Aviso General Todos Los Alumnos',
            'fecha' => '2026-12-18',
            'hora_inicio' => '09:00',
            'alcance' => CalendarioEvento::ALCANCE_TODOS_ALUMNOS,
        ]);

        Livewire::test(Calendario::class)
            ->call('notificarEventoAhora', $eventoTodosAlumnos->id)
            ->assertHasNoErrors();

        $userIdsTodosAlumnos = CalendarioNotificacion::query()
            ->where('origen_tipo', CalendarioNotificacion::ORIGEN_EVENTO)
            ->where('origen_id', $eventoTodosAlumnos->id)
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $this->assertEqualsCanonicalizing([
            $this->usuarioDocente->id,
            $this->usuarioEstudianteA1->id,
            $this->usuarioEstudianteA2->id,
            $this->usuarioEstudianteB->id,
            $this->usuarioEstudianteAjeno->id,
        ], $userIdsTodosAlumnos);
    }

    public function test_integracion_clases_talleres_digitales_publicados_y_evaluaciones_manuales(): void
    {
        // Grupo adicional con día sin tilde ("Miercoles").
        $grupoSinTilde = $this->crearGrupo(
            $this->docente,
            'Arquitectura Limpia',
            1,
            2026,
            'Miercoles',
            '10:30:00',
            '12:00:00',
            'Diurna'
        );

        // Taller con fecha_limite y hora_limite (2026-12-10).
        $taller = Actividad::create([
            'grupo_id' => $this->grupoA->id,
            'tipo' => 'taller',
            'titulo' => 'Taller de APIs REST',
            'descripcion' => 'Subir colección Postman.',
            'fecha_limite' => '2026-12-10',
            'hora_limite' => '23:59:00',
        ]);

        // Evaluación vinculada al taller (no debe duplicarse como evaluación manual).
        Evaluacion::create([
            'grupo_id' => $this->grupoA->id,
            'actividad_id' => $taller->id,
            'nombre' => 'Taller de APIs REST',
            'tipo' => 'taller',
            'porcentaje' => 15,
            'fecha' => '2026-12-10',
        ]);

        // Parcial digital publicado (2026-12-11).
        $evalParcialVinculada = Evaluacion::create([
            'grupo_id' => $this->grupoA->id,
            'nombre' => 'P1',
            'tipo' => 'parcial',
            'porcentaje' => 25,
            'fecha' => '2026-12-11',
        ]);

        EvaluacionDigital::create([
            'grupo_id' => $this->grupoA->id,
            'evaluacion_id' => $evalParcialVinculada->id,
            'tipo' => EvaluacionDigital::TIPO_PARCIAL,
            'parcial' => 'P1',
            'porcentaje' => 25,
            'titulo' => 'Primer Parcial Web',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-11',
            'hora_inicio' => '14:00:00',
            'hora_fin' => '16:00:00',
            'estado' => EvaluacionDigital::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        // Quiz digital publicado (2026-12-11).
        $evalQuizVinculada = Evaluacion::create([
            'grupo_id' => $this->grupoB->id,
            'nombre' => 'Quiz SQL',
            'tipo' => 'personalizada',
            'porcentaje' => 10,
            'fecha' => '2026-12-11',
        ]);

        EvaluacionDigital::create([
            'grupo_id' => $this->grupoB->id,
            'evaluacion_id' => $evalQuizVinculada->id,
            'tipo' => EvaluacionDigital::TIPO_QUIZ,
            'parcial' => null,
            'porcentaje' => 10,
            'titulo' => 'Consultas Join',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-11',
            'hora_inicio' => '16:30:00',
            'hora_fin' => '17:00:00',
            'estado' => EvaluacionDigital::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        // Borrador digital (2026-12-12) -> debe quedar excluido.
        EvaluacionDigital::create([
            'grupo_id' => $this->grupoA->id,
            'evaluacion_id' => null,
            'tipo' => EvaluacionDigital::TIPO_QUIZ,
            'parcial' => null,
            'titulo' => 'Borrador Oculto',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-12',
            'hora_inicio' => '09:00:00',
            'hora_fin' => '09:30:00',
            'estado' => EvaluacionDigital::ESTADO_BORRADOR,
            'publicada_at' => null,
        ]);

        // Evaluación manual con fecha explícita (2026-12-15).
        Evaluacion::create([
            'grupo_id' => $this->grupoA->id,
            'nombre' => 'P2',
            'tipo' => 'parcial',
            'porcentaje' => 25,
            'fecha' => '2026-12-15',
        ]);

        // Evaluación manual sin fecha (no aparece).
        Evaluacion::create([
            'grupo_id' => $this->grupoA->id,
            'nombre' => 'Evaluación Sin Fecha',
            'tipo' => 'personalizada',
            'porcentaje' => 10,
            'fecha' => null,
        ]);

        // Items de grupo ajeno en diciembre (no deben verse).
        Actividad::create([
            'grupo_id' => $this->grupoAjeno->id,
            'tipo' => 'taller',
            'titulo' => 'Taller Ajeno',
            'fecha_limite' => '2026-12-10',
            'hora_limite' => '12:00:00',
        ]);

        $this->actingAs($this->usuarioDocente);

        // Miércoles 2026-12-09: clases con y sin tilde.
        $component = Livewire::test(Calendario::class)
            ->assertSee('Clase: Programación Web')
            ->assertSee('08:00 AM - 10:00 AM')
            ->assertSee('Clase: Arquitectura Limpia')
            ->assertSee('10:30 AM - 12:00 PM')
            ->assertDontSee('Borrador Oculto')
            ->assertDontSee('Evaluación Sin Fecha')
            ->assertDontSee('Taller Ajeno');

        $agendaMiercoles = $component->viewData('agendaDelDia');
        $this->assertCount(2, $agendaMiercoles);
        $this->assertSame([$this->grupoA->id, $grupoSinTilde->id], array_column($agendaMiercoles, 'origen_id'));

        // Jueves 2026-12-10: solo el taller (sin duplicar su evaluación vinculada).
        $component->call('seleccionarFecha', '2026-12-10');
        $agendaJueves = $component->viewData('agendaDelDia');
        $this->assertCount(1, $agendaJueves);
        $this->assertSame(CalendarioNotificacion::ORIGEN_TALLER, $agendaJueves[0]['origen_tipo']);
        $this->assertSame('Entrega Taller: Taller de APIs REST', $agendaJueves[0]['titulo']);
        $this->assertSame('11:59 PM', $agendaJueves[0]['hora_texto']);

        // Viernes 2026-12-11: parcial digital, quiz digital y clase de grupoB (sin duplicar las Evaluacion vinculadas).
        $component->call('seleccionarFecha', '2026-12-11');
        $agendaViernes = $component->viewData('agendaDelDia');
        $this->assertSame([
            'Clase: Bases de Datos',
            'P1 — Primer Parcial Web',
            'Quiz — Consultas Join',
        ], array_column($agendaViernes, 'titulo'));
        $this->assertSame('02:00 PM - 04:00 PM', $agendaViernes[1]['hora_texto']);
        $this->assertSame('04:30 PM - 05:00 PM', $agendaViernes[2]['hora_texto']);

        // Sábado 2026-12-12: borrador digital excluido.
        $component->call('seleccionarFecha', '2026-12-12');
        $this->assertSame([], $component->viewData('agendaDelDia'));

        // Martes 2026-12-15: evaluación manual con fecha.
        $component->call('seleccionarFecha', '2026-12-15');
        $agendaMartes = $component->viewData('agendaDelDia');
        $this->assertCount(1, $agendaMartes);
        $this->assertSame(CalendarioNotificacion::ORIGEN_EVALUACION, $agendaMartes[0]['origen_tipo']);
        $this->assertSame('P2 — Programación Web', $agendaMartes[0]['titulo']);

        // Siguiente miércoles 2026-12-16: recurrencia de clases (con y sin tilde).
        $component->call('seleccionarFecha', '2026-12-16');
        $agendaSiguienteMiercoles = $component->viewData('agendaDelDia');
        $this->assertSame([
            'Clase: Programación Web',
            'Clase: Arquitectura Limpia',
        ], array_column($agendaSiguienteMiercoles, 'titulo'));
    }

    public function test_navegacion_de_vistas_periodos_seleccion_de_fecha_y_filtro_por_grupo(): void
    {
        $calendarioService = app(CalendarioService::class);

        $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Evento Solo Grupo A',
            'fecha' => '2026-12-10',
            'hora_inicio' => '09:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoA->id],
        ]);

        $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Evento Solo Grupo B',
            'fecha' => '2026-12-10',
            'hora_inicio' => '11:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoB->id],
        ]);

        $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Evento Todos Mis Grupos',
            'fecha' => '2026-12-10',
            'hora_inicio' => '15:00',
            'alcance' => CalendarioEvento::ALCANCE_TODOS_GRUPOS,
        ]);

        $this->actingAs($this->usuarioDocente);

        $component = Livewire::test(Calendario::class)
            ->assertSet('vistaCalendario', 'mes')
            ->assertSet('anio', 2026)
            ->assertSet('mes', 12)
            ->assertSet('fechaSeleccionada', '2026-12-09');

        // Cambio de vista a semana y navegación de periodos.
        $component->call('cambiarVista', 'semana')
            ->assertSet('vistaCalendario', 'semana');
        $this->assertCount(7, $component->viewData('diasSemana'));

        $component->call('siguientePeriodo')
            ->assertSet('fechaSeleccionada', '2026-12-16')
            ->call('anteriorPeriodo')
            ->assertSet('fechaSeleccionada', '2026-12-09');

        // Cambio de vista a día y navegación de periodos.
        $component->call('cambiarVista', 'dia')
            ->assertSet('vistaCalendario', 'dia')
            ->call('siguientePeriodo')
            ->assertSet('fechaSeleccionada', '2026-12-10')
            ->assertSee('Evento Solo Grupo A')
            ->assertSee('Evento Solo Grupo B')
            ->assertSee('Evento Todos Mis Grupos')
            ->call('anteriorPeriodo')
            ->assertSet('fechaSeleccionada', '2026-12-09');

        // Cambio a vista mes, siguiente mes (enero 2027), selección de fecha e irAHoy.
        $component->call('cambiarVista', 'mes')
            ->assertSet('vistaCalendario', 'mes')
            ->call('siguientePeriodo')
            ->assertSet('anio', 2027)
            ->assertSet('mes', 1)
            ->call('seleccionarFecha', '2026-12-10')
            ->assertSet('anio', 2026)
            ->assertSet('mes', 12)
            ->assertSet('fechaSeleccionada', '2026-12-10');

        // Filtro por grupo A muestra grupo A + todos_grupos, oculta grupo B.
        $component->set('grupoFiltroId', $this->grupoA->id)
            ->assertHasNoErrors();

        $titulosFiltradosA = array_column($component->viewData('agendaDelDia'), 'titulo');
        $this->assertSame(['Evento Solo Grupo A', 'Evento Todos Mis Grupos'], $titulosFiltradosA);

        // Filtro con grupo de otro docente se rechaza y reinicia a null.
        $component->set('grupoFiltroId', $this->grupoAjeno->id)
            ->assertSet('grupoFiltroId', null)
            ->assertHasErrors('grupoFiltro');

        // Volver a hoy.
        $component->call('irAHoy')
            ->assertSet('anio', 2026)
            ->assertSet('mes', 12)
            ->assertSet('fechaSeleccionada', '2026-12-09');
    }

    public function test_notificaciones_automaticas_del_dia_idempotentes_y_exclusiones(): void
    {
        $calendarioService = app(CalendarioService::class);
        $notificacionService = app(CalendarioNotificacionService::class);

        // Evento de hoy con notificar_el_dia = true (incluido).
        $eventoHoyNotificar = $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Evento Hoy Con Aviso',
            'fecha' => '2026-12-09',
            'hora_inicio' => '10:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoA->id],
            'notificar_el_dia' => true,
        ]);

        // Evento de hoy con notificar_el_dia = false (excluido).
        $eventoHoySinAviso = $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Evento Hoy Sin Aviso',
            'fecha' => '2026-12-09',
            'hora_inicio' => '11:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoA->id],
            'notificar_el_dia' => false,
        ]);

        // Evento de mañana (excluido hoy).
        $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Evento Mañana',
            'fecha' => '2026-12-10',
            'hora_inicio' => '11:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoA->id],
            'notificar_el_dia' => true,
        ]);

        // Taller con entrega hoy (incluido).
        Actividad::create([
            'grupo_id' => $this->grupoA->id,
            'tipo' => 'taller',
            'titulo' => 'Taller De Hoy',
            'fecha_limite' => '2026-12-09',
            'hora_limite' => '23:59:00',
        ]);

        // Parcial digital publicado hoy (incluido).
        $evalParcial = Evaluacion::create([
            'grupo_id' => $this->grupoA->id,
            'nombre' => 'P1',
            'tipo' => 'parcial',
            'porcentaje' => 20,
            'fecha' => '2026-12-09',
        ]);

        EvaluacionDigital::create([
            'grupo_id' => $this->grupoA->id,
            'evaluacion_id' => $evalParcial->id,
            'tipo' => EvaluacionDigital::TIPO_PARCIAL,
            'parcial' => 'P1',
            'titulo' => 'Parcial Hoy',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-09',
            'hora_inicio' => '14:00:00',
            'hora_fin' => '16:00:00',
            'estado' => EvaluacionDigital::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        // Evaluación manual con fecha hoy (incluida).
        Evaluacion::create([
            'grupo_id' => $this->grupoB->id,
            'nombre' => 'Parcial Manual Hoy',
            'tipo' => 'parcial',
            'porcentaje' => 25,
            'fecha' => '2026-12-09',
        ]);

        // Nota: grupoA tiene clase los miércoles (2026-12-09), la cual NO debe generar notificación.
        $generadasPrimera = $notificacionService->generarNotificacionesDelDiaParaUsuario($this->usuarioDocente);
        $this->assertSame(4, $generadasPrimera);

        // Segunda ejecución es idempotente.
        $generadasSegunda = $notificacionService->generarNotificacionesDelDiaParaUsuario($this->usuarioDocente);
        $this->assertSame(0, $generadasSegunda);

        $notificaciones = CalendarioNotificacion::query()
            ->where('user_id', $this->usuarioDocente->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(4, $notificaciones);
        $this->assertNotNull($eventoHoyNotificar->fresh()->aviso_enviado_at);
        $this->assertNull($eventoHoySinAviso->fresh()->aviso_enviado_at);

        $titulos = $notificaciones->pluck('titulo')->all();
        $this->assertContains('Evento Hoy Con Aviso', $titulos);
        $this->assertContains('Entrega Taller: Taller De Hoy', $titulos);
        $this->assertContains('P1 — Parcial Hoy', $titulos);
        $this->assertContains('Parcial Manual Hoy — Bases de Datos', $titulos);
        $this->assertNotContains('Evento Hoy Sin Aviso', $titulos);
        $this->assertNotContains('Clase: Programación Web', $titulos);
    }

    public function test_comando_artisan_enviar_notificaciones_dia_con_y_sin_fecha(): void
    {
        $calendarioService = app(CalendarioService::class);

        $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Evento Hoy Comando',
            'fecha' => '2026-12-09',
            'hora_inicio' => '11:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoA->id],
            'notificar_el_dia' => true,
        ]);

        $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Evento Sábado Comando',
            'fecha' => '2026-12-12',
            'hora_inicio' => '09:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoB->id],
            'notificar_el_dia' => true,
        ]);

        // Sin --fecha: procesa hoy (docente + 2 estudiantes de grupoA = 3 notificaciones).
        $this->artisan('calendario:enviar-notificaciones-dia')
            ->expectsOutputToContain('2026-12-09: 3.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('calendario_notificaciones', 3);

        // Segunda corrida sin --fecha no duplica.
        $this->artisan('calendario:enviar-notificaciones-dia')
            ->expectsOutputToContain('2026-12-09: 0.')
            ->assertExitCode(0);

        // Con --fecha=2026-12-12: procesa ese día (docente + 1 estudiante de grupoB = 2 notificaciones).
        $this->artisan('calendario:enviar-notificaciones-dia', ['--fecha' => '2026-12-12'])
            ->expectsOutputToContain('2026-12-12: 2.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('calendario_notificaciones', 5);

        // Fecha inválida retorna FAILURE (1).
        $this->artisan('calendario:enviar-notificaciones-dia', ['--fecha' => '12/09/2026'])
            ->assertExitCode(1);
    }

    public function test_calendario_service_eventos_semana_para_usuario(): void
    {
        $calendarioService = app(CalendarioService::class);

        // Semana de 2026-12-09: lunes 2026-12-07 a domingo 2026-12-13.
        $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Evento Domingo Anterior',
            'fecha' => '2026-12-06',
            'hora_inicio' => '10:00',
            'alcance' => CalendarioEvento::ALCANCE_TODOS_GRUPOS,
        ]);

        $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Evento En La Semana',
            'fecha' => '2026-12-10',
            'hora_inicio' => '10:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoA->id],
        ]);

        $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Evento Lunes Siguiente',
            'fecha' => '2026-12-14',
            'hora_inicio' => '10:00',
            'alcance' => CalendarioEvento::ALCANCE_TODOS_GRUPOS,
        ]);

        $itemsDocente = $calendarioService->eventosSemanaParaUsuario($this->usuarioDocente);
        $titulosDocente = array_column($itemsDocente, 'titulo');

        $this->assertContains('Clase: Programación Web', $titulosDocente);
        $this->assertContains('Clase: Bases de Datos', $titulosDocente);
        $this->assertContains('Evento En La Semana', $titulosDocente);
        $this->assertNotContains('Evento Domingo Anterior', $titulosDocente);
        $this->assertNotContains('Evento Lunes Siguiente', $titulosDocente);

        $itemsEstudiante = $calendarioService->eventosSemanaParaUsuario($this->usuarioEstudianteA1);
        $titulosEstudiante = array_column($itemsEstudiante, 'titulo');

        $this->assertContains('Clase: Programación Web', $titulosEstudiante);
        $this->assertContains('Evento En La Semana', $titulosEstudiante);
        $this->assertNotContains('Clase: Bases de Datos', $titulosEstudiante);
        $this->assertNotContains('Evento Domingo Anterior', $titulosEstudiante);

        $usuarioSinPerfil = User::factory()->create(['role_id' => $this->rolDocente->id]);
        $this->assertSame([], $calendarioService->eventosSemanaParaUsuario($usuarioSinPerfil));
    }

    public function test_componente_global_notificaciones_calendario_sincroniza_marca_leidas_y_cierra_toast(): void
    {
        $calendarioService = app(CalendarioService::class);
        $notificacionService = app(CalendarioNotificacionService::class);

        $calendarioService->crearEvento($this->docente, [
            'titulo' => 'Evento Hoy Campana',
            'fecha' => '2026-12-09',
            'hora_inicio' => '13:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoA->id],
            'notificar_el_dia' => true,
        ]);

        Actividad::create([
            'grupo_id' => $this->grupoA->id,
            'tipo' => 'taller',
            'titulo' => 'Taller Campana',
            'fecha_limite' => '2026-12-09',
            'hora_limite' => '20:00:00',
        ]);

        // Notificación de otro docente (no debe mezclarse ni poder marcarse).
        $eventoAjeno = $calendarioService->crearEvento($this->otroDocente, [
            'titulo' => 'Evento Otro Docente',
            'fecha' => '2026-12-09',
            'hora_inicio' => '15:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoAjeno->id],
            'notificar_el_dia' => true,
        ]);
        $notificacionService->notificarEventoManualmente($eventoAjeno, $this->otroDocente);
        $notifAjena = CalendarioNotificacion::query()
            ->where('user_id', $this->otroUsuarioDocente->id)
            ->firstOrFail();

        $this->actingAs($this->usuarioDocente);

        $component = Livewire::test(NotificacionesCalendario::class)
            ->assertSet('panelRol', 'docente')
            ->assertSet('noLeidas', 2)
            ->assertViewHas('urlCalendario', route('docente.calendario'))
            ->assertViewHas('urlNotificaciones', route('docente.calendario', ['tab' => 'notificaciones']))
            ->assertSee('Evento Hoy Campana')
            ->assertSee('Taller Campana')
            ->assertDontSee('Evento Otro Docente');

        $toasts = $component->get('toasts');
        $this->assertCount(2, $toasts);

        $primerToastId = (int) $toasts[0]['id'];
        $segundoNotifId = (int) $toasts[1]['id'];

        // cerrarToast persiste mostrada_toast_at pero NO marca como leída la notificación.
        $component->call('cerrarToast', $primerToastId)
            ->assertSet('noLeidas', 2);

        $notifCerradaToast = CalendarioNotificacion::findOrFail($primerToastId);
        $this->assertNotNull($notifCerradaToast->mostrada_toast_at);
        $this->assertNull($notifCerradaToast->leida_at);
        $this->assertCount(1, $component->get('toasts'));

        // Al volver a montar el componente, el toast ya descartado no reaparece.
        $remounted = Livewire::test(NotificacionesCalendario::class)
            ->assertSet('noLeidas', 2);
        $this->assertCount(1, $remounted->get('toasts'));
        $this->assertSame($segundoNotifId, (int) $remounted->get('toasts')[0]['id']);

        // Intento de marcar notificación ajena es ignorado.
        $remounted->call('marcarLeida', $notifAjena->id)
            ->assertSet('noLeidas', 2);
        $this->assertNull($notifAjena->fresh()->leida_at);

        // Marcar una como leída.
        $remounted->call('marcarLeida', $primerToastId)
            ->assertSet('noLeidas', 1)
            ->assertDispatched('calendario-notif-sincronizar-pagina');
        $this->assertNotNull($notifCerradaToast->fresh()->leida_at);

        // Marcar todas como leídas.
        $remounted->call('marcarTodasLeidas')
            ->assertSet('noLeidas', 0)
            ->assertDispatched('calendario-notif-sincronizar-pagina');

        $this->assertSame(
            0,
            CalendarioNotificacion::query()
                ->where('user_id', $this->usuarioDocente->id)
                ->noLeidas()
                ->count()
        );
        $this->assertNull($notifAjena->fresh()->leida_at);
    }

    private function crearGrupo(
        Docente $docente,
        string $nombreMateria,
        int $semestre,
        int $anio,
        ?string $diaClase = null,
        ?string $horaInicio = null,
        ?string $horaFin = null,
        ?string $jornada = null
    ): Grupo {
        $materia = Materia::create(['nombre' => $nombreMateria]);

        return Grupo::create([
            'materia_id' => $materia->id,
            'docente_id' => $docente->id,
            'semestre' => $semestre,
            'anio' => $anio,
            'dia_clase' => $diaClase,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'jornada' => $jornada,
            'fecha_creacion' => now()->toDateString(),
        ]);
    }
}
