<?php

namespace App\Livewire\Docente;

use App\Livewire\Docente\Concerns\ConFiltroPeriodoDocente;
use App\Models\CalendarioEvento;
use App\Models\Docente;
use App\Models\Grupo;
use App\Services\CalendarioNotificacionService;
use App\Services\CalendarioService;
use App\Support\CalendarioPresentacion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Calendario extends Component
{
    use ConFiltroPeriodoDocente;

    public string $tabActiva = 'calendario';

    public string $vistaCalendario = 'mes';

    public int $anio;

    public int $mes;

    public string $fechaSeleccionada;

    public ?int $grupoFiltroId = null;

    public string $filtroNotificaciones = 'todas';

    #[Locked]
    public bool $mostrarModalEvento = false;

    #[Locked]
    public ?int $eventoEditandoId = null;

    public string $formTitulo = '';

    public string $formFecha = '';

    public string $formHoraInicio = '08:00';

    public string $formHoraFin = '';

    public string $formUbicacion = '';

    public string $formDescripcion = '';

    public string $formTipo = CalendarioEvento::TIPO_EVENTO;

    public string $formAlcance = CalendarioEvento::ALCANCE_TODOS_GRUPOS;

    public array $formGrupoIds = [];

    public bool $formEsImportante = false;

    public bool $formNotificarElDia = true;

    #[Locked]
    public ?int $eventoEliminarId = null;

    #[Locked]
    public ?string $eventoEliminarTitulo = null;

    #[Locked]
    public bool $tablasDisponibles = true;

    #[Locked]
    public bool $tablaNotificacionesDisponible = true;

    #[Locked]
    public string $subtituloPeriodo = '';

    /**
     * @var array<int, array{id: int, materia: string, semestre: int, anio: int}>
     */
    #[Locked]
    public array $gruposOpciones = [];

    #[Locked]
    public ?string $rangoInicioCargado = null;

    #[Locked]
    public ?string $rangoFinCargado = null;

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $itemsRangoCargados = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $eventosImportantesProximos = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $eventosImportantesLista = [];

    #[Locked]
    public bool $importantesListaCargada = false;

    #[Locked]
    public int $noLeidasCount = 0;

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $notificacionesLista = [];

    #[Locked]
    public bool $notificacionesListaCargada = false;

    private ?Docente $docenteCache = null;

    /**
     * @var Collection<int, Grupo>|null
     */
    private ?Collection $gruposPropiosCache = null;

    public function mount(
        CalendarioService $calendarioService,
        CalendarioNotificacionService $notificacionService
    ): void {
        $this->docente();

        $ahora = Carbon::now(CalendarioService::ZONA_HORARIA);
        $this->anio = (int) $ahora->year;
        $this->mes = (int) $ahora->month;
        $this->fechaSeleccionada = $ahora->toDateString();
        $this->formFecha = $this->fechaSeleccionada;

        $tabQuery = request()->query('tab');
        if (is_string($tabQuery) && in_array($tabQuery, ['calendario', 'importantes', 'notificaciones'], true)) {
            $this->tabActiva = $tabQuery;
        }

        $fechaQuery = request()->query('fecha');
        if (is_string($fechaQuery) && Carbon::hasFormat(trim($fechaQuery), 'Y-m-d')) {
            $this->aplicarFechaSeleccionada(trim($fechaQuery));
        }

        $this->tablasDisponibles = CalendarioService::tablasDisponibles();
        $this->tablaNotificacionesDisponible = CalendarioNotificacionService::tablaDisponible();
        $this->inicializarFiltroPeriodo();
        $this->actualizarSubtituloPeriodo();

        $this->recargarGruposOpciones();

        $user = Auth::user();

        if (
            $this->tablaNotificacionesDisponible
            && $user
            && $notificacionService->debeSincronizarUsuario((int) $user->id, $ahora->toDateString())
        ) {
            $notificacionService->generarNotificacionesDelDiaParaUsuario($user);
        }

        $this->cargarDatosTabActiva($calendarioService);
        $this->cargarNotificaciones($this->tabActiva === 'notificaciones');
    }

    public function updatedGrupoFiltroId(mixed $valor): void
    {
        $this->resetValidation('grupoFiltro');

        if ($valor === null || $valor === '') {
            $this->grupoFiltroId = null;
        } else {
            $grupoId = is_numeric($valor) ? (int) $valor : 0;
            $idsValidos = array_column($this->gruposOpciones, 'id');

            if ($grupoId <= 0 || ! in_array($grupoId, $idsValidos, true)) {
                $this->grupoFiltroId = null;
                $this->addError('grupoFiltro', 'El grupo seleccionado no pertenece a tu cuenta.');
            } else {
                $this->grupoFiltroId = $grupoId;
            }
        }

        $this->rangoInicioCargado = null;
        $this->rangoFinCargado = null;
        $this->importantesListaCargada = false;
        $this->cargarDatosTabActiva(app(CalendarioService::class));
    }

    public function updatedFiltroNotificaciones(): void
    {
        $this->cargarNotificaciones(true);
    }

    public function updatedFormTipo(string $valor): void
    {
        if (in_array($valor, [
            CalendarioEvento::TIPO_IMPORTANTE,
            CalendarioEvento::TIPO_PARCIAL,
        ], true)) {
            $this->formEsImportante = true;
        }
    }

    public function cambiarTab(string $tab): void
    {
        if (! in_array($tab, ['calendario', 'importantes', 'notificaciones'], true)) {
            return;
        }

        $this->tabActiva = $tab;

        if ($tab === 'calendario') {
            $this->asegurarRangoCargado(app(CalendarioService::class));
        } elseif ($tab === 'importantes' && ! $this->importantesListaCargada) {
            $this->cargarImportantesLista(app(CalendarioService::class));
        } elseif ($tab === 'notificaciones' && ! $this->notificacionesListaCargada) {
            $this->cargarNotificaciones(true);
        }
    }

    public function cambiarVista(string $vista): void
    {
        if (! in_array($vista, ['mes', 'semana', 'dia'], true)) {
            return;
        }

        $this->vistaCalendario = $vista;
        $this->asegurarRangoCargado(app(CalendarioService::class));
    }

    public function anteriorPeriodo(): void
    {
        $this->moverPeriodo(-1);
    }

    public function siguientePeriodo(): void
    {
        $this->moverPeriodo(1);
    }

    public function irAHoy(): void
    {
        $hoy = Carbon::now(CalendarioService::ZONA_HORARIA);
        $this->anio = (int) $hoy->year;
        $this->mes = (int) $hoy->month;
        $this->fechaSeleccionada = $hoy->toDateString();

        $this->asegurarRangoCargado(app(CalendarioService::class));
    }

    public function seleccionarFecha(string $fecha): void
    {
        if (! $this->aplicarFechaSeleccionada($fecha)) {
            return;
        }

        $this->asegurarRangoCargado(app(CalendarioService::class));
    }

    protected function alCambiarPeriodoFiltro(): void
    {
        $this->gruposPropiosCache = null;
        $this->grupoFiltroId = null;
        $this->mostrarModalEvento = false;
        $this->eventoEditandoId = null;
        $this->eventoEliminarId = null;
        $this->eventoEliminarTitulo = null;
        $this->rangoInicioCargado = null;
        $this->rangoFinCargado = null;
        $this->importantesListaCargada = false;
        $this->itemsRangoCargados = [];
        $this->eventosImportantesProximos = [];
        $this->eventosImportantesLista = [];
        $this->resetValidation();

        $this->actualizarSubtituloPeriodo();
        $this->recargarGruposOpciones();
        $this->cargarDatosTabActiva(app(CalendarioService::class));
    }

    private function actualizarSubtituloPeriodo(): void
    {
        $this->subtituloPeriodo = $this->tienePeriodosConfigurados && $this->periodoSeleccionadoEtiqueta !== ''
            ? $this->periodoSeleccionadoEtiqueta
            : CalendarioPresentacion::subtituloPeriodoActivo($this->anio, $this->mes);
    }

    private function recargarGruposOpciones(): void
    {
        $grupos = $this->gruposPropios();
        $this->gruposOpciones = $grupos
            ->map(fn (Grupo $grupo): array => [
                'id' => (int) $grupo->id,
                'materia' => (string) ($grupo->materia?->nombre ?? 'Materia'),
                'semestre' => (int) $grupo->semestre,
                'anio' => (int) $grupo->anio,
            ])
            ->values()
            ->all();
    }

    public function abrirModalCrear(?string $fecha = null, bool $importante = false): void
    {
        $this->resetValidation();

        if (! $this->asegurarPeriodoEditable(null, 'evento')) {
            return;
        }

        if (! $this->tablasDisponibles) {
            $this->addError('evento', 'Las migraciones del módulo Calendario aún no han sido ejecutadas.');

            return;
        }

        $fechaDestino = is_string($fecha) && Carbon::hasFormat(trim($fecha), 'Y-m-d')
            ? trim($fecha)
            : $this->fechaSeleccionada;

        $this->eventoEditandoId = null;
        $this->formTitulo = '';
        $this->formFecha = $fechaDestino;
        $this->formHoraInicio = '08:00';
        $this->formHoraFin = '';
        $this->formUbicacion = '';
        $this->formDescripcion = '';
        $this->formTipo = $importante ? CalendarioEvento::TIPO_IMPORTANTE : CalendarioEvento::TIPO_EVENTO;
        $this->formAlcance = CalendarioEvento::ALCANCE_TODOS_GRUPOS;
        $this->formGrupoIds = [];
        $this->formEsImportante = $importante;
        $this->formNotificarElDia = true;
        $this->mostrarModalEvento = true;
    }

    public function abrirModalEditar(int $eventoId): void
    {
        $this->resetValidation();

        if (! $this->asegurarPeriodoEditable(null, 'evento')) {
            return;
        }

        if (! $this->tablasDisponibles) {
            $this->addError('evento', 'Las migraciones del módulo Calendario aún no han sido ejecutadas.');

            return;
        }

        $itemMemoria = $this->buscarEventoPropioEnMemoria($eventoId);

        if ($itemMemoria !== null) {
            $this->eventoEditandoId = (int) $itemMemoria['origen_id'];
            $this->formTitulo = (string) ($itemMemoria['titulo'] ?? '');
            $this->formFecha = (string) ($itemMemoria['fecha'] ?? $this->fechaSeleccionada);
            $this->formHoraInicio = (string) ($itemMemoria['hora_inicio'] ?? '08:00');
            $this->formHoraFin = (string) ($itemMemoria['hora_fin'] ?? '');
            $this->formUbicacion = (string) ($itemMemoria['ubicacion'] ?? '');
            $this->formDescripcion = (string) ($itemMemoria['descripcion'] ?? '');
            $this->formTipo = (string) ($itemMemoria['tipo'] ?? CalendarioEvento::TIPO_EVENTO);
            $this->formAlcance = (string) ($itemMemoria['alcance'] ?? CalendarioEvento::ALCANCE_TODOS_GRUPOS);
            $this->formGrupoIds = array_values(array_map('intval', (array) ($itemMemoria['grupo_ids'] ?? [])));
            $this->formEsImportante = (bool) ($itemMemoria['es_importante'] ?? false);
            $this->formNotificarElDia = (bool) ($itemMemoria['notificar_el_dia'] ?? true);
            $this->mostrarModalEvento = true;

            return;
        }

        $docente = $this->docente();

        $evento = CalendarioEvento::query()
            ->with('grupos')
            ->where('docente_id', $docente->id)
            ->findOrFail($eventoId);

        $this->eventoEditandoId = (int) $evento->id;
        $this->formTitulo = (string) $evento->titulo;
        $this->formFecha = $evento->fecha?->format('Y-m-d') ?? $this->fechaSeleccionada;
        $this->formHoraInicio = substr((string) $evento->hora_inicio, 0, 5);
        $this->formHoraFin = $evento->hora_fin ? substr((string) $evento->hora_fin, 0, 5) : '';
        $this->formUbicacion = (string) ($evento->ubicacion ?? '');
        $this->formDescripcion = (string) ($evento->descripcion ?? '');
        $this->formTipo = (string) $evento->tipo;
        $this->formAlcance = (string) $evento->alcance;
        $this->formGrupoIds = $evento->grupos
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
        $this->formEsImportante = (bool) $evento->es_importante;
        $this->formNotificarElDia = (bool) $evento->notificar_el_dia;
        $this->mostrarModalEvento = true;
    }

    public function cerrarModalEvento(): void
    {
        $this->mostrarModalEvento = false;
        $this->eventoEditandoId = null;
        $this->resetValidation();
    }

    public function guardarEvento(
        CalendarioService $calendarioService,
        CalendarioNotificacionService $notificacionService,
        bool $agregarOtro = false
    ): void {
        $this->resetValidation();

        if (! $this->asegurarPeriodoEditable(null, 'evento')) {
            return;
        }

        if (! $this->tablasDisponibles) {
            $this->addError('evento', 'Las migraciones del módulo Calendario aún no han sido ejecutadas.');

            return;
        }

        $docente = $this->docente();
        $esEdicion = $this->eventoEditandoId !== null;

        $datos = [
            'titulo' => $this->formTitulo,
            'descripcion' => $this->formDescripcion,
            'fecha' => $this->formFecha,
            'hora_inicio' => $this->formHoraInicio,
            'hora_fin' => $this->formHoraFin,
            'ubicacion' => $this->formUbicacion,
            'tipo' => $this->formTipo,
            'alcance' => $this->formAlcance,
            'grupo_ids' => $this->formGrupoIds,
            'es_importante' => $this->formEsImportante,
            'notificar_el_dia' => $this->formNotificarElDia,
        ];

        try {
            $evento = $esEdicion
                ? $calendarioService->actualizarEvento($docente, (int) $this->eventoEditandoId, $datos)
                : $calendarioService->crearEvento($docente, $datos);
        } catch (ValidationException $e) {
            $this->mapearErroresFormulario($e);

            return;
        }

        $fechaGuardada = $evento->fecha?->format('Y-m-d');

        if (is_string($fechaGuardada) && Carbon::hasFormat($fechaGuardada, 'Y-m-d')) {
            $this->aplicarFechaSeleccionada($fechaGuardada);
        }

        $hoyBogota = Carbon::now(CalendarioService::ZONA_HORARIA)->toDateString();

        if (
            $fechaGuardada === $hoyBogota
            && (bool) $evento->notificar_el_dia
            && $this->tablaNotificacionesDisponible
            && Auth::user()
        ) {
            $creadas = $notificacionService->crearNotificacionParaEventoDeHoy($evento, Auth::user());

            if ($creadas > 0) {
                $this->noLeidasCount += $creadas;
                $this->notificacionesListaCargada = false;
            }

            $this->dispatch('calendario-notificaciones-actualizadas');
        }

        if ($this->eventoEstaEnRangoCargado($fechaGuardada) && $this->tabActiva === 'calendario') {
            $itemNormalizado = $calendarioService->normalizarEventoParaDocente($evento);
            $this->sincronizarEventoEnMemoria($itemNormalizado);
        } else {
            $this->recargarDatosTrasMutacion($calendarioService);
        }

        if ($agregarOtro && ! $esEdicion) {
            $this->formTitulo = '';
            $this->formDescripcion = '';
            $this->formUbicacion = '';
            $this->formHoraFin = '';
            session()->flash('mensaje', 'Evento guardado correctamente. Ya puedes agregar otro evento para el mismo día.');

            return;
        }

        $this->cerrarModalEvento();
        session()->flash('mensaje', $esEdicion ? 'Evento actualizado correctamente.' : 'Evento creado correctamente.');
    }

    public function guardarYAgregarOtro(
        CalendarioService $calendarioService,
        CalendarioNotificacionService $notificacionService
    ): void {
        $this->guardarEvento($calendarioService, $notificacionService, true);
    }

    public function solicitarEliminarEvento(int $eventoId): void
    {
        if (! $this->asegurarPeriodoEditable(null, 'evento')) {
            return;
        }

        if (! $this->tablasDisponibles) {
            return;
        }

        $itemMemoria = $this->buscarEventoPropioEnMemoria($eventoId);

        if ($itemMemoria !== null) {
            $this->eventoEliminarId = (int) $itemMemoria['origen_id'];
            $this->eventoEliminarTitulo = (string) ($itemMemoria['titulo'] ?? '');

            return;
        }

        $docente = $this->docente();

        $evento = CalendarioEvento::query()
            ->where('docente_id', $docente->id)
            ->findOrFail($eventoId);

        $this->eventoEliminarId = (int) $evento->id;
        $this->eventoEliminarTitulo = (string) $evento->titulo;
    }

    public function cancelarEliminarEvento(): void
    {
        $this->eventoEliminarId = null;
        $this->eventoEliminarTitulo = null;
    }

    public function confirmarEliminarEvento(CalendarioService $calendarioService): void
    {
        $this->resetValidation('evento');

        if (! $this->asegurarPeriodoEditable(null, 'evento')) {
            $this->cancelarEliminarEvento();

            return;
        }

        if (! $this->tablasDisponibles || $this->eventoEliminarId === null) {
            $this->cancelarEliminarEvento();

            return;
        }

        $eliminadoId = $this->eventoEliminarId;
        $calendarioService->eliminarEvento($this->docente(), $eliminadoId);

        if ($this->eventoEditandoId === $eliminadoId) {
            $this->cerrarModalEvento();
        }

        $this->cancelarEliminarEvento();
        $this->removerEventoDeMemoria($eliminadoId);
        $this->cargarNotificaciones($this->tabActiva === 'notificaciones');
        $this->dispatch('calendario-notificaciones-actualizadas');
        session()->flash('mensaje', 'Evento eliminado correctamente.');
    }

    public function notificarEventoAhora(
        int $eventoId,
        CalendarioNotificacionService $notificacionService,
        CalendarioService $calendarioService
    ): void {
        $this->resetValidation('evento');

        if (! $this->tablasDisponibles || ! $this->tablaNotificacionesDisponible) {
            $this->addError('evento', 'Las tablas de calendario o notificaciones aún no están disponibles.');

            return;
        }

        $docente = $this->docente();

        $evento = CalendarioEvento::query()
            ->where('docente_id', $docente->id)
            ->findOrFail($eventoId);

        $notificacionService->notificarEventoManualmente($evento, $docente);
        $this->recargarDatosTrasMutacion($calendarioService);
        $this->cargarNotificaciones($this->tabActiva === 'notificaciones');
        $this->dispatch('calendario-notificaciones-actualizadas');
        session()->flash('mensaje', 'Aviso enviado correctamente a los destinatarios.');
    }

    public function alternarImportante(int $eventoId, CalendarioService $calendarioService): void
    {
        if (! $this->asegurarPeriodoEditable(null, 'evento')) {
            return;
        }

        if (! $this->tablasDisponibles) {
            return;
        }

        $evento = $calendarioService->alternarImportante($this->docente(), $eventoId);
        $itemActual = $this->buscarEventoPropioEnMemoria($eventoId);

        if ($itemActual !== null && $this->tabActiva === 'calendario') {
            $itemActual['es_importante'] = (bool) $evento->es_importante;
            $tipoItem = (string) ($itemActual['tipo'] ?? '');
            $esDestacadoRose = $itemActual['es_importante']
                || in_array($tipoItem, [
                    CalendarioEvento::TIPO_IMPORTANTE,
                    CalendarioEvento::TIPO_PARCIAL,
                ], true);
            $itemActual['color'] = match (true) {
                $esDestacadoRose => 'rose',
                $tipoItem === CalendarioEvento::TIPO_QUIZ => 'violet',
                in_array($tipoItem, [
                    CalendarioEvento::TIPO_INSTITUCIONAL,
                    CalendarioEvento::TIPO_REUNION,
                    CalendarioEvento::TIPO_TUTORIA,
                ], true) => 'amber',
                default => 'blue',
            };
            $itemActual['etiqueta'] = $esDestacadoRose && in_array($tipoItem, [
                CalendarioEvento::TIPO_EVENTO,
                CalendarioEvento::TIPO_IMPORTANTE,
            ], true)
                ? 'Importante'
                : $evento->etiquetaTipo();

            $this->sincronizarEventoEnMemoria($itemActual);
        } else {
            $this->recargarDatosTrasMutacion($calendarioService);
        }

        session()->flash('mensaje', 'Importancia del evento actualizada.');
    }

    public function marcarNotificacionLeida(int $id, CalendarioNotificacionService $notificacionService): void
    {
        $user = Auth::user();

        if (! $user || ! $this->tablaNotificacionesDisponible) {
            return;
        }

        $notificacionService->marcarLeida($user, $id);
        $notificacionService->marcarToastsMostrados($user, [$id]);
        $this->cargarNotificaciones($this->tabActiva === 'notificaciones');
        $this->dispatch('calendario-notificaciones-actualizadas');
    }

    public function marcarTodasNotificacionesLeidas(CalendarioNotificacionService $notificacionService): void
    {
        $user = Auth::user();

        if (! $user || ! $this->tablaNotificacionesDisponible) {
            return;
        }

        $notificacionService->marcarTodasLeidas($user);
        $this->cargarNotificaciones($this->tabActiva === 'notificaciones');
        $this->dispatch('calendario-notificaciones-actualizadas');
    }

    public function verDiaEnCalendario(string $fecha, ?int $notificacionId = null): void
    {
        if (
            $notificacionId !== null
            && ($user = Auth::user())
            && $this->tablaNotificacionesDisponible
        ) {
            $notificacionService = app(CalendarioNotificacionService::class);
            $notificacionService->marcarLeida($user, $notificacionId);
            $notificacionService->marcarToastsMostrados($user, [$notificacionId]);
            $this->cargarNotificaciones(false);
            $this->dispatch('calendario-notificaciones-actualizadas');
        }

        $this->tabActiva = 'calendario';
        $this->seleccionarFecha($fecha);
    }

    #[On('calendario-notif-sincronizar-pagina')]
    public function sincronizarNotificacionesVista(): void
    {
        $this->cargarNotificaciones($this->tabActiva === 'notificaciones');
    }

    #[On('ia-calendario-actualizado')]
    public function sincronizarDesdeAsistenteIa(CalendarioService $calendarioService): void
    {
        if ($this->tablasDisponibles) {
            $this->recargarDatosTrasMutacion($calendarioService);
        }

        if ($this->tablaNotificacionesDisponible) {
            $this->cargarNotificaciones($this->tabActiva === 'notificaciones');
        }
    }

    public function render()
    {
        $hoyStr = Carbon::now(CalendarioService::ZONA_HORARIA)->toDateString();

        $celdasMes = [];
        $diasSemana = [];
        $agendaDelDia = [];
        $itemsPorFecha = [];

        if ($this->tabActiva === 'calendario') {
            $itemsPorFecha = CalendarioPresentacion::agruparPorFecha($this->itemsRangoCargados);
            $agendaDelDia = $itemsPorFecha[$this->fechaSeleccionada] ?? [];

            if ($this->vistaCalendario === 'mes') {
                $celdasMes = CalendarioPresentacion::construirCeldasMes(
                    $this->anio,
                    $this->mes,
                    $itemsPorFecha,
                    $hoyStr,
                    $this->fechaSeleccionada
                );
            } elseif ($this->vistaCalendario === 'semana') {
                $diasSemana = CalendarioPresentacion::construirDiasSemana(
                    $this->fechaSeleccionada,
                    $itemsPorFecha,
                    $hoyStr,
                    $this->fechaSeleccionada
                );
            }
        }

        return view('components.docente.⚡calendario', [
            'tablasDisponibles' => $this->tablasDisponibles,
            'tablaNotificacionesDisponible' => $this->tablaNotificacionesDisponible,
            'grupos' => $this->gruposOpciones,
            'subtituloPeriodo' => $this->subtituloPeriodo,
            'tituloPeriodo' => CalendarioPresentacion::tituloPeriodo(
                $this->vistaCalendario,
                $this->anio,
                $this->mes,
                $this->fechaSeleccionada
            ),
            'fechaAgendaCorta' => CalendarioPresentacion::fechaCortaConDia($this->fechaSeleccionada),
            'fechaDiaCompleta' => CalendarioPresentacion::fechaCompleta($this->fechaSeleccionada),
            'eventosImportantesProximos' => $this->eventosImportantesProximos,
            'eventosImportantesLista' => $this->eventosImportantesLista,
            'celdasMes' => $celdasMes,
            'diasSemana' => $diasSemana,
            'agendaDelDia' => $agendaDelDia,
            'itemsPorFecha' => $itemsPorFecha,
            'noLeidasCount' => $this->noLeidasCount,
            'notificacionesLista' => $this->notificacionesLista,
        ])->layout('layouts.docente');
    }

    private function aplicarFechaSeleccionada(string $fecha): bool
    {
        $limpia = trim($fecha);

        if (! Carbon::hasFormat($limpia, 'Y-m-d')) {
            return false;
        }

        $parsed = Carbon::createFromFormat('Y-m-d', $limpia, CalendarioService::ZONA_HORARIA);

        if (! $parsed instanceof Carbon) {
            return false;
        }

        $this->fechaSeleccionada = $parsed->toDateString();
        $this->anio = (int) $parsed->year;
        $this->mes = (int) $parsed->month;

        return true;
    }

    private function cargarDatosTabActiva(CalendarioService $calendarioService): void
    {
        if ($this->tabActiva === 'calendario') {
            $this->asegurarRangoCargado($calendarioService, true);
        } elseif ($this->tabActiva === 'importantes') {
            $this->cargarImportantesLista($calendarioService);
        }
    }

    private function eventoEstaEnRangoCargado(?string $fechaYmd): bool
    {
        return is_string($fechaYmd)
            && $this->rangoInicioCargado !== null
            && $this->rangoFinCargado !== null
            && $fechaYmd >= $this->rangoInicioCargado
            && $fechaYmd <= $this->rangoFinCargado;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function sincronizarEventoEnMemoria(array $item): void
    {
        $clave = (string) ($item['clave'] ?? '');
        $coincideFiltro = $this->grupoFiltroId === null
            || ($item['alcance'] ?? null) !== CalendarioEvento::ALCANCE_GRUPOS
            || in_array($this->grupoFiltroId, (array) ($item['grupo_ids'] ?? []), true);

        $filtrados = array_values(array_filter(
            $this->itemsRangoCargados,
            fn (array $actual): bool => ($actual['clave'] ?? '') !== $clave
        ));

        if ($coincideFiltro && $this->eventoEstaEnRangoCargado((string) ($item['fecha'] ?? ''))) {
            $filtrados[] = $item;
        }

        $this->itemsRangoCargados = $this->ordenarItemsMemoria($filtrados);

        $hoy = Carbon::now(CalendarioService::ZONA_HORARIA)->startOfDay();
        $inicioImpStr = $hoy->toDateString();
        $finImpStr = $hoy->copy()->addDays(60)->toDateString();
        $fechaItem = (string) ($item['fecha'] ?? '');

        $importantes = array_values(array_filter(
            $this->eventosImportantesProximos,
            fn (array $actual): bool => ($actual['clave'] ?? '') !== $clave
        ));

        if (
            $coincideFiltro
            && ! empty($item['es_importante'])
            && $fechaItem >= $inicioImpStr
            && $fechaItem <= $finImpStr
        ) {
            $importantes[] = $item;
        }

        $this->eventosImportantesProximos = array_slice($this->ordenarItemsMemoria($importantes), 0, 3);
        $this->importantesListaCargada = false;
    }

    private function removerEventoDeMemoria(int $eventoId): void
    {
        $clave = "evento-{$eventoId}";

        $this->itemsRangoCargados = array_values(array_filter(
            $this->itemsRangoCargados,
            fn (array $item): bool => ($item['clave'] ?? '') !== $clave
        ));

        $this->eventosImportantesProximos = array_values(array_filter(
            $this->eventosImportantesProximos,
            fn (array $item): bool => ($item['clave'] ?? '') !== $clave
        ));

        $this->eventosImportantesLista = array_values(array_filter(
            $this->eventosImportantesLista,
            fn (array $item): bool => ($item['clave'] ?? '') !== $clave
        ));
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function ordenarItemsMemoria(array $items): array
    {
        usort($items, static function (array $a, array $b): int {
            return [
                $a['fecha'] ?? '',
                $a['orden_hora'] ?? '99:99',
                mb_strtolower((string) ($a['titulo'] ?? ''), 'UTF-8'),
                (string) ($a['titulo'] ?? ''),
                (string) ($a['clave'] ?? ''),
            ] <=> [
                $b['fecha'] ?? '',
                $b['orden_hora'] ?? '99:99',
                mb_strtolower((string) ($b['titulo'] ?? ''), 'UTF-8'),
                (string) ($b['titulo'] ?? ''),
                (string) ($b['clave'] ?? ''),
            ];
        });

        return $items;
    }

    private function recargarDatosTrasMutacion(CalendarioService $calendarioService): void
    {
        $this->rangoInicioCargado = null;
        $this->rangoFinCargado = null;
        $this->importantesListaCargada = false;
        $this->cargarDatosTabActiva($calendarioService);
    }

    private function asegurarRangoCargado(CalendarioService $calendarioService, bool $forzar = false): void
    {
        [$inicioRango, $finRango] = CalendarioPresentacion::rangoConsultaParaVista(
            $this->vistaCalendario,
            $this->anio,
            $this->mes,
            $this->fechaSeleccionada
        );

        $inicioStr = $inicioRango->toDateString();
        $finStr = $finRango->toDateString();

        if (
            ! $forzar
            && $this->rangoInicioCargado !== null
            && $this->rangoFinCargado !== null
            && $inicioStr >= $this->rangoInicioCargado
            && $finStr <= $this->rangoFinCargado
        ) {
            return;
        }

        $datos = $calendarioService->obtenerDatosCalendarioParaDocente(
            $this->docente(),
            $inicioRango,
            $finRango,
            $this->grupoFiltroId,
            3,
            null,
            $this->periodoFiltroIdInt()
        );

        $this->itemsRangoCargados = $datos['items_rango'];
        $this->eventosImportantesProximos = $datos['eventos_importantes'];
        $this->rangoInicioCargado = $inicioStr;
        $this->rangoFinCargado = $finStr;
    }

    private function cargarImportantesLista(CalendarioService $calendarioService): void
    {
        $this->eventosImportantesLista = $calendarioService->eventosImportantesProximosParaDocente(
            $this->docente(),
            30,
            null,
            $this->grupoFiltroId,
            $this->periodoFiltroIdInt()
        );
        $this->importantesListaCargada = true;
    }

    private function cargarNotificaciones(bool $cargarLista): void
    {
        $user = Auth::user();

        if (! $user) {
            $this->noLeidasCount = 0;
            $this->notificacionesLista = [];
            $this->notificacionesListaCargada = false;

            return;
        }

        $data = CalendarioPresentacion::notificacionesParaTab(
            $user,
            $this->filtroNotificaciones,
            $cargarLista
        );

        $this->noLeidasCount = $data['no_leidas'];

        if ($cargarLista) {
            $this->notificacionesLista = $data['lista'];
            $this->notificacionesListaCargada = true;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buscarEventoPropioEnMemoria(int $eventoId): ?array
    {
        foreach ([$this->itemsRangoCargados, $this->eventosImportantesLista, $this->eventosImportantesProximos] as $lista) {
            foreach ($lista as $item) {
                if (
                    ($item['origen_tipo'] ?? null) === 'evento'
                    && ! empty($item['editable'])
                    && (int) ($item['origen_id'] ?? 0) === $eventoId
                ) {
                    return $item;
                }
            }
        }

        return null;
    }

    private function moverPeriodo(int $direccion): void
    {
        $resultado = CalendarioPresentacion::calcularMovimientoPeriodo(
            $this->vistaCalendario,
            $this->anio,
            $this->mes,
            $this->fechaSeleccionada,
            $direccion
        );

        $this->anio = $resultado['anio'];
        $this->mes = $resultado['mes'];
        $this->fechaSeleccionada = $resultado['fecha_seleccionada'];

        $this->asegurarRangoCargado(app(CalendarioService::class));
    }

    private function mapearErroresFormulario(ValidationException $e): void
    {
        $mapa = [
            'titulo' => 'formTitulo',
            'descripcion' => 'formDescripcion',
            'fecha' => 'formFecha',
            'hora_inicio' => 'formHoraInicio',
            'hora_fin' => 'formHoraFin',
            'ubicacion' => 'formUbicacion',
            'tipo' => 'formTipo',
            'alcance' => 'formAlcance',
            'grupo_ids' => 'formGrupoIds',
        ];

        foreach ($e->errors() as $campo => $mensajes) {
            $destino = $mapa[$campo] ?? $campo;

            foreach ($mensajes as $mensaje) {
                $this->addError($destino, $mensaje);
            }
        }
    }

    private function docente(): Docente
    {
        if ($this->docenteCache !== null) {
            return $this->docenteCache;
        }

        $docente = Auth::user()?->docente;

        abort_unless(
            $docente,
            403,
            'El usuario no tiene un registro de docente.'
        );

        return $this->docenteCache = $docente;
    }

    /**
     * @return Collection<int, Grupo>
     */
    private function gruposPropios(): Collection
    {
        if ($this->gruposPropiosCache !== null) {
            return $this->gruposPropiosCache;
        }

        $docente = $this->docente();

        $grupos = $this->aplicarFiltroPeriodoAGruposQuery(
            $docente->grupos()->with('materia')
        )
            ->get()
            ->sortBy(fn (Grupo $grupo): string => mb_strtolower($grupo->materia?->nombre ?? '', 'UTF-8')
                .'|'.str_pad((string) $grupo->anio, 4, '0', STR_PAD_LEFT)
                .'|'.str_pad((string) $grupo->semestre, 2, '0', STR_PAD_LEFT)
                .'|'.$grupo->id)
            ->values();

        $docente->setRelation('grupos', $grupos);

        return $this->gruposPropiosCache = $grupos;
    }
}
