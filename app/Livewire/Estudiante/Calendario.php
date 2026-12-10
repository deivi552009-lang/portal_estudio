<?php

namespace App\Livewire\Estudiante;

use App\Models\Estudiante;
use App\Models\Grupo;
use App\Services\CalendarioNotificacionService;
use App\Services\CalendarioService;
use App\Support\CalendarioPresentacion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Calendario extends Component
{
    public string $tabActiva = 'calendario';

    public string $vistaCalendario = 'mes';

    public int $anio;

    public int $mes;

    public string $fechaSeleccionada;

    public ?int $grupoFiltroId = null;

    public string $filtroNotificaciones = 'todas';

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

    private ?Estudiante $estudianteCache = null;

    /**
     * @var Collection<int, Grupo>|null
     */
    private ?Collection $gruposInscritosCache = null;

    public function mount(
        CalendarioService $calendarioService,
        CalendarioNotificacionService $notificacionService
    ): void {
        $this->estudiante();

        $ahora = Carbon::now(CalendarioService::ZONA_HORARIA);
        $this->anio = (int) $ahora->year;
        $this->mes = (int) $ahora->month;
        $this->fechaSeleccionada = $ahora->toDateString();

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
        $this->subtituloPeriodo = CalendarioPresentacion::subtituloPeriodoActivo($this->anio, $this->mes);

        $grupos = $this->gruposInscritos();
        $this->gruposOpciones = $grupos
            ->map(fn (Grupo $grupo): array => [
                'id' => (int) $grupo->id,
                'materia' => (string) ($grupo->materia?->nombre ?? 'Materia'),
                'semestre' => (int) $grupo->semestre,
                'anio' => (int) $grupo->anio,
            ])
            ->values()
            ->all();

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
                $this->addError('grupoFiltro', 'La materia seleccionada no pertenece a tus inscripciones.');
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

        return view('components.estudiante.⚡calendario', [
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
        ])->layout('layouts.estudiante');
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

        $datos = $calendarioService->obtenerDatosCalendarioParaEstudiante(
            $this->estudiante(),
            $inicioRango,
            $finRango,
            $this->grupoFiltroId,
            3
        );

        $this->itemsRangoCargados = $datos['items_rango'];
        $this->eventosImportantesProximos = $datos['eventos_importantes'];
        $this->rangoInicioCargado = $inicioStr;
        $this->rangoFinCargado = $finStr;
    }

    private function cargarImportantesLista(CalendarioService $calendarioService): void
    {
        $this->eventosImportantesLista = $calendarioService->eventosImportantesProximosParaEstudiante(
            $this->estudiante(),
            30,
            null,
            $this->grupoFiltroId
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

    private function estudiante(): Estudiante
    {
        if ($this->estudianteCache !== null) {
            return $this->estudianteCache;
        }

        $estudiante = Auth::user()?->estudiante;

        abort_unless(
            $estudiante,
            403,
            'El usuario no tiene un registro de estudiante.'
        );

        return $this->estudianteCache = $estudiante;
    }

    /**
     * @return Collection<int, Grupo>
     */
    private function gruposInscritos(): Collection
    {
        if ($this->gruposInscritosCache !== null) {
            return $this->gruposInscritosCache;
        }

        $estudiante = $this->estudiante();

        $grupos = Grupo::query()
            ->with('materia')
            ->whereHas('estudiantes', fn ($query) => $query->where('estudiantes.id', $estudiante->id))
            ->get()
            ->sortBy(fn (Grupo $grupo): string => mb_strtolower($grupo->materia?->nombre ?? '', 'UTF-8')
                .'|'.str_pad((string) $grupo->anio, 4, '0', STR_PAD_LEFT)
                .'|'.str_pad((string) $grupo->semestre, 2, '0', STR_PAD_LEFT)
                .'|'.$grupo->id)
            ->values();

        $estudiante->setRelation('grupos', $grupos);

        return $this->gruposInscritosCache = $grupos;
    }
}
