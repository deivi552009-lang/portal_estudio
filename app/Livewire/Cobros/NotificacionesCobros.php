<?php

namespace App\Livewire\Cobros;

use App\Services\CobrosService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class NotificacionesCobros extends Component
{
    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $toasts = [];

    public function mount(CobrosService $service): void
    {
        $estudiante = Auth::user()?->estudiante;

        if (! $estudiante) {
            return;
        }

        if (! CobrosService::tablaNotificacionesDisponible()) {
            return;
        }

        if (CobrosService::contarNotificacionesEstudiante((int) $estudiante->id) === 0) {
            return;
        }

        $this->toasts = $service->obtenerToastsPendientesEstudiante($estudiante, 3);
    }

    public function cerrarToast(int $notificacionId, CobrosService $service): void
    {
        $estudiante = Auth::user()?->estudiante;

        if (! $estudiante) {
            return;
        }

        if ($notificacionId > 0) {
            $service->marcarToastMostrado($estudiante, $notificacionId);
        }

        $this->toasts = array_values(array_filter(
            $this->toasts,
            static fn (array $toast): bool => (int) ($toast['id'] ?? 0) !== $notificacionId
        ));
    }

    public function marcarLeida(int $notificacionId, CobrosService $service): void
    {
        $estudiante = Auth::user()?->estudiante;

        if (! $estudiante) {
            return;
        }

        if ($notificacionId > 0) {
            $service->marcarNotificacionLeida($estudiante, $notificacionId);
        }

        $this->toasts = array_values(array_filter(
            $this->toasts,
            static fn (array $toast): bool => (int) ($toast['id'] ?? 0) !== $notificacionId
        ));
    }

    public function descartarTodosToasts(CobrosService $service): void
    {
        $estudiante = Auth::user()?->estudiante;

        if (! $estudiante) {
            return;
        }

        $ids = array_values(array_filter(
            array_map(
                static fn (array $toast): int => (int) ($toast['id'] ?? 0),
                $this->toasts
            ),
            static fn (int $id): bool => $id > 0
        ));

        if ($ids !== []) {
            $service->descartarTodosToasts($estudiante, $ids);
        }

        $this->toasts = [];
    }

    public function render()
    {
        return view('components.cobros.⚡notificaciones-cobros');
    }
}
