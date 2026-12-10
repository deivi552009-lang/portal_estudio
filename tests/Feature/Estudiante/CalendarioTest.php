<?php

namespace Tests\Feature\Estudiante;

use App\Livewire\Calendario\NotificacionesCalendario;
use App\Livewire\Estudiante\Calendario;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class CalendarioTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $usuarioDocenteInscrito;

    private Docente $docenteInscrito;

    private User $usuarioDocenteAjeno;

    private Docente $docenteAjeno;

    private Grupo $grupoInscrito1;

    private Grupo $grupoInscrito2;

    private Grupo $grupoNoInscritoMismoDocente;

    private Grupo $grupoOtroDocente;

    private User $usuarioEstudiante;

    private Estudiante $estudiante;

    private User $otroUsuarioEstudiante;

    private Estudiante $otroEstudiante;

    protected function setUp(): void
    {
        parent::setUp();

        // Miércoles 2026-12-09 09:30 AM en America/Bogota.
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 9, 30, 0, CalendarioService::ZONA_HORARIA));

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocenteInscrito = User::factory()->create([
            'name' => 'Docente Inscrito',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteInscrito = Docente::create([
            'user_id' => $this->usuarioDocenteInscrito->id,
        ]);

        $this->usuarioDocenteAjeno = User::factory()->create([
            'name' => 'Docente Ajeno',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteAjeno = Docente::create([
            'user_id' => $this->usuarioDocenteAjeno->id,
        ]);

        $this->grupoInscrito1 = $this->crearGrupo(
            $this->docenteInscrito,
            'Cálculo I',
            1,
            2026,
            'Miércoles',
            '08:00:00',
            '10:00:00',
            'Diurna'
        );

        $this->grupoInscrito2 = $this->crearGrupo(
            $this->docenteInscrito,
            'Estructuras de Datos',
            2,
            2026,
            'Viernes',
            '14:00:00',
            '16:00:00',
            'Nocturna'
        );

        $this->grupoNoInscritoMismoDocente = $this->crearGrupo(
            $this->docenteInscrito,
            'Redes Avanzadas',
            3,
            2026,
            'Jueves',
            '10:00:00',
            '12:00:00',
            'Diurna'
        );

        $this->grupoOtroDocente = $this->crearGrupo(
            $this->docenteAjeno,
            'Historia del Arte',
            1,
            2026,
            'Martes',
            '16:00:00',
            '18:00:00',
            'Nocturna'
        );

        $this->usuarioEstudiante = User::factory()->create([
            'name' => 'Estudiante Principal',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante = Estudiante::create([
            'user_id' => $this->usuarioEstudiante->id,
            'carrera' => 'Ingeniería',
        ]);

        $this->otroUsuarioEstudiante = User::factory()->create([
            'name' => 'Otro Estudiante',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->otroEstudiante = Estudiante::create([
            'user_id' => $this->otroUsuarioEstudiante->id,
            'carrera' => 'Derecho',
        ]);

        $this->grupoInscrito1->estudiantes()->attach($this->estudiante->id);
        $this->grupoInscrito2->estudiantes()->attach($this->estudiante->id);

        $this->grupoNoInscritoMismoDocente->estudiantes()->attach($this->otroEstudiante->id);
        $this->grupoOtroDocente->estudiantes()->attach($this->otroEstudiante->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_acceso_autorizado_a_calendario_estudiante_y_bloqueos(): void
    {
        $this->get(route('estudiante.calendario'))
            ->assertRedirect(route('login'));

        $this->actingAs($this->usuarioDocenteInscrito)
            ->get(route('estudiante.calendario'))
            ->assertForbidden();

        $estudianteSinPerfil = User::factory()->create([
            'role_id' => $this->rolEstudiante->id,
        ]);

        $this->actingAs($estudianteSinPerfil)
            ->get(route('estudiante.calendario'))
            ->assertForbidden();

        $response = $this->actingAs($this->usuarioEstudiante)
            ->get(route('estudiante.calendario'))
            ->assertOk();

        $response->assertSee('Calendario')
            ->assertSee(route('estudiante.calendario'), false)
            ->assertSee('Notificaciones del calendario');
    }

    public function test_visibilidad_estricta_de_eventos_segun_alcance_e_inscripcion(): void
    {
        $calendarioService = app(CalendarioService::class);

        // 1. Visible: alcance = grupos en grupoInscrito1.
        $calendarioService->crearEvento($this->docenteInscrito, [
            'titulo' => 'Monitoría Cálculo I',
            'fecha' => '2026-12-10',
            'hora_inicio' => '09:00',
            'hora_fin' => '10:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoInscrito1->id],
        ]);

        // 2. Oculto: alcance = grupos en grupo no inscrito del mismo docente.
        $calendarioService->crearEvento($this->docenteInscrito, [
            'titulo' => 'Laboratorio Redes No Inscrito',
            'fecha' => '2026-12-10',
            'hora_inicio' => '10:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoNoInscritoMismoDocente->id],
        ]);

        // 3. Oculto: alcance = grupos en grupo de otro docente.
        $calendarioService->crearEvento($this->docenteAjeno, [
            'titulo' => 'Exposición Arte Ajena',
            'fecha' => '2026-12-10',
            'hora_inicio' => '11:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoOtroDocente->id],
        ]);

        // 4. Visible: alcance = todos_grupos de docente cuyos grupos cursa.
        $calendarioService->crearEvento($this->docenteInscrito, [
            'titulo' => 'Aviso Docente Propio',
            'fecha' => '2026-12-10',
            'hora_inicio' => '13:00',
            'alcance' => CalendarioEvento::ALCANCE_TODOS_GRUPOS,
        ]);

        // 5. Oculto: alcance = todos_grupos de docente ajeno sin materias cursadas.
        $calendarioService->crearEvento($this->docenteAjeno, [
            'titulo' => 'Aviso Docente Ajeno',
            'fecha' => '2026-12-10',
            'hora_inicio' => '14:00',
            'alcance' => CalendarioEvento::ALCANCE_TODOS_GRUPOS,
        ]);

        // 6. Visible: alcance = todos_alumnos (general, incluso creado por otro docente).
        $calendarioService->crearEvento($this->docenteAjeno, [
            'titulo' => 'Asamblea General Estudiantil',
            'fecha' => '2026-12-10',
            'hora_inicio' => '16:00',
            'alcance' => CalendarioEvento::ALCANCE_TODOS_ALUMNOS,
            'es_importante' => true,
        ]);

        $this->actingAs($this->usuarioEstudiante);

        $component = Livewire::test(Calendario::class)
            ->call('seleccionarFecha', '2026-12-10');

        $agenda = $component->viewData('agendaDelDia');
        $titulos = array_column($agenda, 'titulo');

        $this->assertSame([
            'Monitoría Cálculo I',
            'Aviso Docente Propio',
            'Asamblea General Estudiantil',
        ], $titulos);

        foreach ($agenda as $item) {
            $this->assertFalse($item['editable']);
        }

        $component->assertSee('Monitoría Cálculo I')
            ->assertSee('Aviso Docente Propio')
            ->assertSee('Asamblea General Estudiantil')
            ->assertDontSee('Laboratorio Redes No Inscrito')
            ->assertDontSee('Exposición Arte Ajena')
            ->assertDontSee('Aviso Docente Ajeno')
            ->assertDontSee('Crear evento');
    }

    public function test_visibilidad_de_clases_talleres_digitales_y_evaluaciones_manuales_solo_inscritos(): void
    {
        // Fuentes visibles de grupos inscritos.
        $tallerInscrito = Actividad::create([
            'grupo_id' => $this->grupoInscrito1->id,
            'tipo' => 'taller',
            'titulo' => 'Taller Límites',
            'fecha_limite' => '2026-12-10',
            'hora_limite' => '18:00:00',
        ]);

        // Evaluación vinculada al taller (no debe duplicarse).
        Evaluacion::create([
            'grupo_id' => $this->grupoInscrito1->id,
            'actividad_id' => $tallerInscrito->id,
            'nombre' => 'Taller Límites',
            'tipo' => 'taller',
            'porcentaje' => 15,
            'fecha' => '2026-12-10',
        ]);

        // Parcial digital publicado (2026-12-11).
        $evalParcialInscrita = Evaluacion::create([
            'grupo_id' => $this->grupoInscrito1->id,
            'nombre' => 'P1',
            'tipo' => 'parcial',
            'porcentaje' => 25,
            'fecha' => '2026-12-11',
        ]);

        EvaluacionDigital::create([
            'grupo_id' => $this->grupoInscrito1->id,
            'evaluacion_id' => $evalParcialInscrita->id,
            'tipo' => EvaluacionDigital::TIPO_PARCIAL,
            'parcial' => 'P1',
            'titulo' => 'Parcial Derivadas',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-11',
            'hora_inicio' => '09:00:00',
            'hora_fin' => '11:00:00',
            'estado' => EvaluacionDigital::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        // Quiz digital publicado en grupoInscrito2 (2026-12-11).
        $evalQuizInscrita = Evaluacion::create([
            'grupo_id' => $this->grupoInscrito2->id,
            'nombre' => 'Quiz Árboles',
            'tipo' => 'personalizada',
            'porcentaje' => 10,
            'fecha' => '2026-12-11',
        ]);

        EvaluacionDigital::create([
            'grupo_id' => $this->grupoInscrito2->id,
            'evaluacion_id' => $evalQuizInscrita->id,
            'tipo' => EvaluacionDigital::TIPO_QUIZ,
            'parcial' => null,
            'titulo' => 'Árboles Binarios',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-11',
            'hora_inicio' => '11:30:00',
            'hora_fin' => '12:00:00',
            'estado' => EvaluacionDigital::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        // Borrador digital en grupo inscrito (excluido).
        EvaluacionDigital::create([
            'grupo_id' => $this->grupoInscrito1->id,
            'evaluacion_id' => null,
            'tipo' => EvaluacionDigital::TIPO_PARCIAL,
            'parcial' => 'P2',
            'titulo' => 'Borrador Parcial Secreto',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-12',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '10:00:00',
            'estado' => EvaluacionDigital::ESTADO_BORRADOR,
            'publicada_at' => null,
        ]);

        // Evaluación manual con fecha en grupo inscrito (2026-12-14).
        Evaluacion::create([
            'grupo_id' => $this->grupoInscrito1->id,
            'nombre' => 'Sustentación Oral',
            'tipo' => 'personalizada',
            'porcentaje' => 20,
            'fecha' => '2026-12-14',
        ]);

        // Fuentes de grupos NO inscritos (todas deben ocultarse).
        Actividad::create([
            'grupo_id' => $this->grupoNoInscritoMismoDocente->id,
            'tipo' => 'taller',
            'titulo' => 'Taller Redes Oculto',
            'fecha_limite' => '2026-12-10',
            'hora_limite' => '20:00:00',
        ]);

        $evalNoInscritaDigital = Evaluacion::create([
            'grupo_id' => $this->grupoOtroDocente->id,
            'nombre' => 'P1',
            'tipo' => 'parcial',
            'porcentaje' => 30,
            'fecha' => '2026-12-11',
        ]);

        EvaluacionDigital::create([
            'grupo_id' => $this->grupoOtroDocente->id,
            'evaluacion_id' => $evalNoInscritaDigital->id,
            'tipo' => EvaluacionDigital::TIPO_PARCIAL,
            'parcial' => 'P1',
            'titulo' => 'Parcial Arte Oculto',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-11',
            'hora_inicio' => '09:00:00',
            'hora_fin' => '11:00:00',
            'estado' => EvaluacionDigital::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        Evaluacion::create([
            'grupo_id' => $this->grupoNoInscritoMismoDocente->id,
            'nombre' => 'Examen Redes Manual Oculto',
            'tipo' => 'parcial',
            'porcentaje' => 25,
            'fecha' => '2026-12-14',
        ]);

        $this->actingAs($this->usuarioEstudiante);

        // Miércoles 2026-12-09: clase de Cálculo I con hora inicio/fin.
        $component = Livewire::test(Calendario::class)
            ->assertSee('Clase: Cálculo I')
            ->assertSee('08:00 AM - 10:00 AM')
            ->assertDontSee('Clase: Redes Avanzadas')
            ->assertDontSee('Clase: Historia del Arte')
            ->assertDontSee('Borrador Parcial Secreto');

        // Jueves 2026-12-10: taller Cálculo I (no clase Redes Avanzadas ni taller Redes).
        $component->call('seleccionarFecha', '2026-12-10');
        $agendaJueves = $component->viewData('agendaDelDia');
        $this->assertCount(1, $agendaJueves);
        $this->assertSame('Entrega Taller: Taller Límites', $agendaJueves[0]['titulo']);
        $this->assertSame('06:00 PM', $agendaJueves[0]['hora_texto']);

        // Viernes 2026-12-11: parcial digital Cálculo I + quiz digital Estructuras + clase Estructuras.
        $component->call('seleccionarFecha', '2026-12-11');
        $agendaViernes = $component->viewData('agendaDelDia');
        $this->assertSame([
            'P1 — Parcial Derivadas',
            'Quiz — Árboles Binarios',
            'Clase: Estructuras de Datos',
        ], array_column($agendaViernes, 'titulo'));
        $this->assertSame('09:00 AM - 11:00 AM', $agendaViernes[0]['hora_texto']);
        $this->assertSame('11:30 AM - 12:00 PM', $agendaViernes[1]['hora_texto']);
        $component->assertDontSee('Parcial Arte Oculto');

        // Sábado 2026-12-12: borrador excluido.
        $component->call('seleccionarFecha', '2026-12-12');
        $this->assertSame([], $component->viewData('agendaDelDia'));

        // Lunes 2026-12-14: evaluación manual Cálculo I (sin evaluación manual de grupo no inscrito).
        $component->call('seleccionarFecha', '2026-12-14');
        $agendaLunes = $component->viewData('agendaDelDia');
        $this->assertCount(1, $agendaLunes);
        $this->assertSame('Sustentación Oral — Cálculo I', $agendaLunes[0]['titulo']);
        $component->assertDontSee('Examen Redes Manual Oculto');
    }

    public function test_filtro_por_materia_inscrita_y_rechazo_de_grupo_ajeno(): void
    {
        $calendarioService = app(CalendarioService::class);

        $calendarioService->crearEvento($this->docenteInscrito, [
            'titulo' => 'Evento Cálculo',
            'fecha' => '2026-12-10',
            'hora_inicio' => '09:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoInscrito1->id],
        ]);

        $calendarioService->crearEvento($this->docenteInscrito, [
            'titulo' => 'Evento Estructuras',
            'fecha' => '2026-12-10',
            'hora_inicio' => '11:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoInscrito2->id],
        ]);

        Actividad::create([
            'grupo_id' => $this->grupoInscrito2->id,
            'tipo' => 'taller',
            'titulo' => 'Taller Estructuras',
            'fecha_limite' => '2026-12-10',
            'hora_limite' => '22:00:00',
        ]);

        $this->actingAs($this->usuarioEstudiante);

        $component = Livewire::test(Calendario::class)
            ->call('seleccionarFecha', '2026-12-10');

        $this->assertSame(
            ['Evento Cálculo', 'Evento Estructuras', 'Entrega Taller: Taller Estructuras'],
            array_column($component->viewData('agendaDelDia'), 'titulo')
        );

        // Filtrar por grupoInscrito1 oculta items exclusivos de grupoInscrito2.
        $component->set('grupoFiltroId', $this->grupoInscrito1->id)
            ->assertHasNoErrors();

        $this->assertSame(
            ['Evento Cálculo'],
            array_column($component->viewData('agendaDelDia'), 'titulo')
        );

        // Quitar filtro vuelve a mostrar ambas materias.
        $component->set('grupoFiltroId', '')
            ->assertSet('grupoFiltroId', null);
        $this->assertCount(3, $component->viewData('agendaDelDia'));

        // Intentar filtrar por grupo no inscrito genera error y restablece a null.
        $component->set('grupoFiltroId', $this->grupoNoInscritoMismoDocente->id)
            ->assertSet('grupoFiltroId', null)
            ->assertHasErrors('grupoFiltro');

        $component->set('grupoFiltroId', $this->grupoOtroDocente->id)
            ->assertSet('grupoFiltroId', null)
            ->assertHasErrors('grupoFiltro');

        // A nivel de servicio, un grupo ajeno devuelve colección vacía.
        $itemsGrupoAjeno = $calendarioService->obtenerItemsEnRangoParaEstudiante(
            $this->estudiante,
            Carbon::create(2026, 12, 1, 0, 0, 0, CalendarioService::ZONA_HORARIA),
            Carbon::create(2026, 12, 31, 0, 0, 0, CalendarioService::ZONA_HORARIA),
            $this->grupoNoInscritoMismoDocente->id
        );

        $this->assertSame([], $itemsGrupoAjeno);
    }

    public function test_notificaciones_automaticas_al_entrar_idempotentes_y_aislamiento_por_usuario(): void
    {
        $calendarioService = app(CalendarioService::class);
        $notificacionService = app(CalendarioNotificacionService::class);

        // Evento de hoy notificable en grupo inscrito.
        $calendarioService->crearEvento($this->docenteInscrito, [
            'titulo' => 'Tutoría Hoy Cálculo',
            'fecha' => '2026-12-09',
            'hora_inicio' => '11:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoInscrito1->id],
            'notificar_el_dia' => true,
        ]);

        // Evento de hoy sin aviso el día (excluido).
        $calendarioService->crearEvento($this->docenteInscrito, [
            'titulo' => 'Evento Hoy Sin Notificar',
            'fecha' => '2026-12-09',
            'hora_inicio' => '12:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoInscrito1->id],
            'notificar_el_dia' => false,
        ]);

        // Evento de hoy de docente ajeno con todos_grupos (excluido para este estudiante).
        $eventoAjeno = $calendarioService->crearEvento($this->docenteAjeno, [
            'titulo' => 'Aviso Ajeno Hoy',
            'fecha' => '2026-12-09',
            'hora_inicio' => '15:00',
            'alcance' => CalendarioEvento::ALCANCE_TODOS_GRUPOS,
            'notificar_el_dia' => true,
        ]);

        // Taller de hoy en grupo inscrito.
        Actividad::create([
            'grupo_id' => $this->grupoInscrito1->id,
            'tipo' => 'taller',
            'titulo' => 'Taller Hoy Estudiante',
            'fecha_limite' => '2026-12-09',
            'hora_limite' => '23:59:00',
        ]);

        // Parcial digital publicado hoy en grupo inscrito.
        $evalParcial = Evaluacion::create([
            'grupo_id' => $this->grupoInscrito1->id,
            'nombre' => 'P1',
            'tipo' => 'parcial',
            'porcentaje' => 25,
            'fecha' => '2026-12-09',
        ]);

        EvaluacionDigital::create([
            'grupo_id' => $this->grupoInscrito1->id,
            'evaluacion_id' => $evalParcial->id,
            'tipo' => EvaluacionDigital::TIPO_PARCIAL,
            'parcial' => 'P1',
            'titulo' => 'Parcial Hoy Cálculo',
            'modalidad' => EvaluacionDigital::MODALIDAD_PREGUNTAS,
            'fecha' => '2026-12-09',
            'hora_inicio' => '14:00:00',
            'hora_fin' => '16:00:00',
            'estado' => EvaluacionDigital::ESTADO_PUBLICADA,
            'publicada_at' => now(),
        ]);

        // Evaluación manual hoy en grupo inscrito.
        Evaluacion::create([
            'grupo_id' => $this->grupoInscrito2->id,
            'nombre' => 'Exposición Hoy',
            'tipo' => 'personalizada',
            'porcentaje' => 15,
            'fecha' => '2026-12-09',
        ]);

        // Notificación de otro estudiante (no debe poder marcarse).
        $notificacionService->notificarEventoManualmente($eventoAjeno, $this->docenteAjeno);
        $notifOtroEstudiante = CalendarioNotificacion::query()
            ->where('user_id', $this->otroUsuarioEstudiante->id)
            ->firstOrFail();

        $this->actingAs($this->usuarioEstudiante);

        // 1. Al montar NotificacionesCalendario se generan las 4 notificaciones del día.
        $campana = Livewire::test(NotificacionesCalendario::class)
            ->assertSet('panelRol', 'estudiante')
            ->assertSet('noLeidas', 4)
            ->assertViewHas('urlCalendario', route('estudiante.calendario'))
            ->assertSee('Tutoría Hoy Cálculo')
            ->assertSee('Entrega Taller: Taller Hoy Estudiante')
            ->assertSee('P1 — Parcial Hoy Cálculo')
            ->assertSee('Exposición Hoy — Estructuras de Datos')
            ->assertDontSee('Evento Hoy Sin Notificar')
            ->assertDontSee('Aviso Ajeno Hoy')
            ->assertDontSee('Clase: Cálculo I');

        // 2. Al montar Calendario del estudiante no se duplican notificaciones.
        $calendario = Livewire::test(Calendario::class)
            ->assertViewHas('noLeidasCount', 4);

        $notifsEstudiante = CalendarioNotificacion::query()
            ->where('user_id', $this->usuarioEstudiante->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(4, $notifsEstudiante);

        // 3. Intentar marcar la notificación de otro usuario no surte efecto.
        $calendario->call('marcarNotificacionLeida', $notifOtroEstudiante->id)
            ->assertViewHas('noLeidasCount', 4);
        $campana->call('marcarLeida', $notifOtroEstudiante->id)
            ->assertSet('noLeidas', 4);
        $this->assertNull($notifOtroEstudiante->fresh()->leida_at);

        // 4. Marcar una notificación propia como leída.
        $primeraNotif = $notifsEstudiante->first();
        $calendario->call('marcarNotificacionLeida', $primeraNotif->id)
            ->assertDispatched('calendario-notificaciones-actualizadas')
            ->assertViewHas('noLeidasCount', 3);
        $this->assertNotNull($primeraNotif->fresh()->leida_at);

        // 5. Marcar todas como leídas solo afecta al usuario autenticado.
        $calendario->call('marcarTodasNotificacionesLeidas')
            ->assertDispatched('calendario-notificaciones-actualizadas')
            ->assertViewHas('noLeidasCount', 0);

        $this->assertSame(
            0,
            CalendarioNotificacion::query()
                ->where('user_id', $this->usuarioEstudiante->id)
                ->noLeidas()
                ->count()
        );
        $this->assertNull($notifOtroEstudiante->fresh()->leida_at);
    }

    public function test_navegacion_en_pestanas_y_vistas_del_estudiante(): void
    {
        $calendarioService = app(CalendarioService::class);

        $calendarioService->crearEvento($this->docenteInscrito, [
            'titulo' => 'Evento Importante Próximo',
            'fecha' => '2026-12-15',
            'hora_inicio' => '10:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoInscrito1->id],
            'es_importante' => true,
            'notificar_el_dia' => true,
        ]);

        $calendarioService->crearEvento($this->docenteInscrito, [
            'titulo' => 'Evento Regular No Importante',
            'fecha' => '2026-12-16',
            'hora_inicio' => '11:00',
            'alcance' => CalendarioEvento::ALCANCE_GRUPOS,
            'grupo_ids' => [$this->grupoInscrito1->id],
            'es_importante' => false,
            'notificar_el_dia' => false,
        ]);

        Actividad::create([
            'grupo_id' => $this->grupoInscrito1->id,
            'tipo' => 'taller',
            'titulo' => 'Taller Importante',
            'fecha_limite' => '2026-12-17',
            'hora_limite' => '23:59:00',
        ]);

        $notifHoy = CalendarioNotificacion::create([
            'user_id' => $this->usuarioEstudiante->id,
            'origen_tipo' => CalendarioNotificacion::ORIGEN_EVENTO,
            'origen_id' => 999,
            'fecha_evento' => '2026-12-09',
            'hora_evento' => '08:00 AM',
            'titulo' => 'Notificación Hoy',
            'mensaje' => 'Recordatorio de hoy',
        ]);

        $notifAyer = CalendarioNotificacion::create([
            'user_id' => $this->usuarioEstudiante->id,
            'origen_tipo' => CalendarioNotificacion::ORIGEN_EVENTO,
            'origen_id' => 998,
            'fecha_evento' => '2026-12-08',
            'hora_evento' => '09:00 AM',
            'titulo' => 'Notificación Ayer Leída',
            'mensaje' => 'Ya leída',
            'leida_at' => now()->subDay(),
        ]);

        $this->actingAs($this->usuarioEstudiante);

        $component = Livewire::test(Calendario::class)
            ->assertSet('tabActiva', 'calendario')
            ->assertSet('vistaCalendario', 'mes');

        // Pestaña inválida no cambia estado.
        $component->call('cambiarTab', 'invalida')
            ->assertSet('tabActiva', 'calendario');

        // Pestaña Eventos importantes muestra importantes y entregas, oculta regulares.
        $component->call('cambiarTab', 'importantes')
            ->assertSet('tabActiva', 'importantes')
            ->assertSee('Evento Importante Próximo')
            ->assertSee('Entrega Taller: Taller Importante')
            ->assertDontSee('Evento Regular No Importante');

        // Pestaña Notificaciones y sus filtros.
        $component->call('cambiarTab', 'notificaciones')
            ->assertSet('tabActiva', 'notificaciones')
            ->assertSee('Notificación Hoy')
            ->assertSee('Notificación Ayer Leída')
            ->set('filtroNotificaciones', 'no_leidas')
            ->assertSee('Notificación Hoy')
            ->assertDontSee('Notificación Ayer Leída')
            ->set('filtroNotificaciones', 'hoy')
            ->assertSee('Notificación Hoy')
            ->assertDontSee('Notificación Ayer Leída');

        // Ver día en calendario marca leída la notificación y regresa a pestaña calendario.
        $component->call('verDiaEnCalendario', '2026-12-15', $notifHoy->id)
            ->assertSet('tabActiva', 'calendario')
            ->assertSet('fechaSeleccionada', '2026-12-15')
            ->assertDispatched('calendario-notificaciones-actualizadas')
            ->assertSee('Evento Importante Próximo');

        $this->assertNotNull($notifHoy->fresh()->leida_at);
        $this->assertNotNull($notifAyer->fresh()->leida_at);

        // Vistas semana / día / mes y navegación de periodos.
        $component->call('cambiarVista', 'semana')
            ->assertSet('vistaCalendario', 'semana');
        $this->assertCount(7, $component->viewData('diasSemana'));

        $component->call('siguientePeriodo')
            ->assertSet('fechaSeleccionada', '2026-12-22')
            ->call('anteriorPeriodo')
            ->assertSet('fechaSeleccionada', '2026-12-15');

        $component->call('cambiarVista', 'dia')
            ->assertSet('vistaCalendario', 'dia')
            ->assertSee('Evento Importante Próximo')
            ->call('siguientePeriodo')
            ->assertSet('fechaSeleccionada', '2026-12-16')
            ->assertSee('Evento Regular No Importante')
            ->call('anteriorPeriodo')
            ->assertSet('fechaSeleccionada', '2026-12-15');

        $component->call('cambiarVista', 'mes')
            ->assertSet('vistaCalendario', 'mes')
            ->call('irAHoy')
            ->assertSet('anio', 2026)
            ->assertSet('mes', 12)
            ->assertSet('fechaSeleccionada', '2026-12-09');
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
