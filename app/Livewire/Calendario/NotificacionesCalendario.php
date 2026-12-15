<?php

namespace App\Livewire\Calendario;

use App\Models\User;
use App\Services\CalendarioNotificacionService;
use App\Services\CalendarioService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class NotificacionesCalendario extends Component
{
    #[Locked]
    public int $noLeidas = 0;

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $notificaciones = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $toasts = [];

    #[Locked]
    public string $panelRol = '';

    public function mount(CalendarioNotificacionService $service): void
    {
        $user = Auth::user();

        if (! $user) {
            return;
        }

        $this->resolverPanelRol($user);

        if (! CalendarioNotificacionService::tablaDisponible()) {
            return;
        }

        $hoyStr = Carbon::now(CalendarioService::ZONA_HORARIA)->toDateString();

        if ($service->debeSincronizarUsuario((int) $user->id, $hoyStr)) {
            $service->generarNotificacionesDelDiaParaUsuario($user);
        }

        $this->cargarResumen($service, $user);
    }

    #[On('calendario-notificaciones-actualizadas')]
    public function refrescar(CalendarioNotificacionService $service): void
    {
        $user = Auth::user();

        if (! $user || ! CalendarioNotificacionService::tablaDisponible()) {
            return;
        }

        $this->resolverPanelRol($user);
        $this->cargarResumen($service, $user);
    }

    public function marcarLeida(int $notificacionId, CalendarioNotificacionService $service): void
    {
        $user = Auth::user();

        if (! $user || ! CalendarioNotificacionService::tablaDisponible()) {
            return;
        }

        $service->marcarLeida($user, $notificacionId);
        $service->marcarToastsMostrados($user, [$notificacionId]);
        $this->cargarResumen($service, $user);
        $this->dispatch('calendario-notif-sincronizar-pagina');
    }

    public function marcarTodasLeidas(CalendarioNotificacionService $service): void
    {
        $user = Auth::user();

        if (! $user || ! CalendarioNotificacionService::tablaDisponible()) {
            return;
        }

        $service->marcarTodasLeidas($user);
        $this->cargarResumen($service, $user);
        $this->dispatch('calendario-notif-sincronizar-pagina');
    }

    public function cerrarToast(int $notificacionId, CalendarioNotificacionService $service): void
    {
        $user = Auth::user();

        if (! $user || ! CalendarioNotificacionService::tablaDisponible()) {
            return;
        }

        $service->marcarToastsMostrados($user, [$notificacionId]);

        $this->toasts = array_values(array_filter(
            $this->toasts,
            fn (array $toast): bool => (int) ($toast['id'] ?? 0) !== $notificacionId
        ));
    }

    public function abrirToastEnCalendario(int $notificacionId, CalendarioNotificacionService $service): void
    {
        $user = Auth::user();

        if (! $user) {
            return;
        }

        $this->resolverPanelRol($user);

        $fechaEvento = null;

        foreach ($this->toasts as $toast) {
            if ((int) ($toast['id'] ?? 0) === $notificacionId) {
                $fechaCandidata = (string) ($toast['fecha_evento'] ?? '');
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaCandidata) === 1) {
                    $fechaEvento = $fechaCandidata;
                }

                break;
            }
        }

        if (CalendarioNotificacionService::tablaDisponible()) {
            $service->marcarToastsMostrados($user, [$notificacionId]);
            $service->marcarLeida($user, $notificacionId);
            $this->cargarResumen($service, $user);
        } else {
            $this->toasts = array_values(array_filter(
                $this->toasts,
                fn (array $toast): bool => (int) ($toast['id'] ?? 0) !== $notificacionId
            ));
        }

        $urlBase = $this->resolverUrlCalendario();

        if ($urlBase === '#') {
            return;
        }

        $destino = $fechaEvento !== null
            ? $urlBase.'?fecha='.urlencode($fechaEvento)
            : $urlBase;

        $this->redirect($destino);
    }

    public function descartarTodosToasts(CalendarioNotificacionService $service): void
    {
        $user = Auth::user();

        if (! $user || ! CalendarioNotificacionService::tablaDisponible()) {
            return;
        }

        $ids = array_values(array_filter(
            array_map(fn (array $toast): int => (int) ($toast['id'] ?? 0), $this->toasts),
            fn (int $id): bool => $id > 0
        ));

        if ($ids !== []) {
            $service->marcarToastsMostrados($user, $ids);
        }

        $this->toasts = [];
    }

    public function render()
    {
        $urlCalendario = $this->resolverUrlCalendario();
        $urlNotificaciones = '#';

        if ($this->panelRol === 'docente' && Route::has('docente.calendario')) {
            $urlNotificaciones = route('docente.calendario', ['tab' => 'notificaciones']);
        } elseif ($this->panelRol === 'estudiante' && Route::has('estudiante.calendario')) {
            $urlNotificaciones = route('estudiante.calendario', ['tab' => 'notificaciones']);
        }

        return view('components.calendario.⚡notificaciones-calendario', [
            'urlCalendario' => $urlCalendario,
            'urlNotificaciones' => $urlNotificaciones,
        ]);
    }

    private function resolverUrlCalendario(): string
    {
        if ($this->panelRol === 'docente' && Route::has('docente.calendario')) {
            return route('docente.calendario');
        }

        if ($this->panelRol === 'estudiante' && Route::has('estudiante.calendario')) {
            return route('estudiante.calendario');
        }

        return '#';
    }

    private function cargarResumen(CalendarioNotificacionService $service, User $user): void
    {
        $resumen = $service->obtenerResumenParaUsuario($user, 10);

        $this->noLeidas = (int) ($resumen['no_leidas'] ?? 0);
        $this->notificaciones = (array) ($resumen['notificaciones'] ?? []);
        $this->toasts = array_slice((array) ($resumen['toasts_pendientes'] ?? []), 0, 3);
    }

    private function resolverPanelRol(User $user): void
    {
        if ($this->panelRol !== '') {
            return;
        }

        $rolNombre = mb_strtolower(trim((string) ($user->role?->nombre ?? '')), 'UTF-8');

        if ($user->docente !== null || $rolNombre === 'docente') {
            $this->panelRol = 'docente';
        } elseif ($user->estudiante !== null || $rolNombre === 'estudiante') {
            $this->panelRol = 'estudiante';
        }
    }
}
