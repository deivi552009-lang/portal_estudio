<?php

namespace App\Livewire\Reportes;

use App\Services\ReporteDocenteService;
use App\Services\ReporteEstudianteService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class NotificacionesReportes extends Component
{
    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $toasts = [];

    public function mount(): void
    {
        $estudiante = Auth::user()?->estudiante;

        if (! $estudiante) {
            return;
        }

        if (ReporteDocenteService::contarTotalNotificacionesEstudiante((int) $estudiante->id) === 0) {
            return;
        }

        $toastsRespuestas = array_map(
            static function (array $toast): array {
                $toast['origen'] = 'respuesta_estudiante';

                return $toast;
            },
            app(ReporteEstudianteService::class)->obtenerToastsPendientesEstudiante($estudiante, 3)
        );

        $toastsDocentes = app(ReporteDocenteService::class)
            ->obtenerToastsPendientesEstudiante($estudiante, 3);

        $combinados = array_merge($toastsRespuestas, $toastsDocentes);

        usort($combinados, static function (array $a, array $b): int {
            $tsA = self::timestampToast($a);
            $tsB = self::timestampToast($b);

            if ($tsA !== $tsB) {
                return $tsB <=> $tsA;
            }

            return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
        });

        $this->toasts = array_slice($combinados, 0, 3);
    }

    public function cerrarToast(int $reporteId, string $origen = 'respuesta_estudiante'): void
    {
        $estudiante = Auth::user()?->estudiante;

        if (! $estudiante) {
            return;
        }

        if ($reporteId > 0) {
            if ($origen === 'reporte_docente') {
                app(ReporteDocenteService::class)->marcarToastsMostradosEstudiante($estudiante, [$reporteId]);
            } else {
                app(ReporteEstudianteService::class)->marcarToastsMostradosEstudiante($estudiante, [$reporteId]);
            }
        }

        $this->toasts = array_values(array_filter(
            $this->toasts,
            static fn (array $toast): bool => ! (
                (int) ($toast['id'] ?? 0) === $reporteId
                && (string) ($toast['origen'] ?? 'respuesta_estudiante') === $origen
            )
        ));
    }

    public function descartarTodosToasts(): void
    {
        $estudiante = Auth::user()?->estudiante;

        if (! $estudiante) {
            return;
        }

        $idsRespuestas = [];
        $idsDocentes = [];

        foreach ($this->toasts as $toast) {
            $id = (int) ($toast['id'] ?? 0);

            if ($id <= 0) {
                continue;
            }

            if (($toast['origen'] ?? 'respuesta_estudiante') === 'reporte_docente') {
                $idsDocentes[] = $id;
            } else {
                $idsRespuestas[] = $id;
            }
        }

        if ($idsRespuestas !== []) {
            app(ReporteEstudianteService::class)->marcarToastsMostradosEstudiante($estudiante, $idsRespuestas);
        }

        if ($idsDocentes !== []) {
            app(ReporteDocenteService::class)->marcarToastsMostradosEstudiante($estudiante, $idsDocentes);
        }

        $this->toasts = [];
    }

    public function render()
    {
        return view('components.reportes.⚡notificaciones-reportes');
    }

    /**
     * @param  array<string, mixed>  $toast
     */
    private static function timestampToast(array $toast): int
    {
        $fechaTexto = trim((string) ($toast['fecha_creacion'] ?? $toast['fecha_respuesta'] ?? ''));

        if ($fechaTexto === '') {
            return 0;
        }

        try {
            $fecha = Carbon::createFromFormat('d/m/Y h:i A', $fechaTexto, ReporteDocenteService::ZONA_HORARIA);

            return $fecha !== false ? $fecha->getTimestamp() : 0;
        } catch (\Throwable) {
            return 0;
        }
    }
}
