<?php

namespace App\Console\Commands;

use App\Services\CalendarioNotificacionService;
use App\Services\CalendarioService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class EnviarNotificacionesCalendarioDiaCommand extends Command
{
    protected $signature = 'calendario:enviar-notificaciones-dia {--fecha= : Fecha objetivo en formato Y-m-d (zona America/Bogota)}';

    protected $description = 'Genera las notificaciones del día para eventos, talleres y evaluaciones del calendario';

    public function handle(CalendarioNotificacionService $notificacionService): int
    {
        if (! CalendarioNotificacionService::tablaDisponible()) {
            $this->warn('La tabla calendario_notificaciones aún no existe.');

            return self::SUCCESS;
        }

        $fechaOpcion = $this->option('fecha');
        $fechaObjetivo = null;

        if (is_string($fechaOpcion) && trim($fechaOpcion) !== '') {
            $fechaLimpia = trim($fechaOpcion);

            if (! Carbon::hasFormat($fechaLimpia, 'Y-m-d')) {
                $this->error('La opción --fecha debe tener formato Y-m-d.');

                return self::FAILURE;
            }

            $fechaObjetivo = Carbon::createFromFormat(
                'Y-m-d',
                $fechaLimpia,
                CalendarioService::ZONA_HORARIA
            )->startOfDay();
        } else {
            $fechaObjetivo = Carbon::now(CalendarioService::ZONA_HORARIA)->startOfDay();
        }

        $generadas = $notificacionService->generarNotificacionesDelDiaGlobal($fechaObjetivo);

        $this->info("Notificaciones del calendario generadas para {$fechaObjetivo->toDateString()}: {$generadas}.");

        return self::SUCCESS;
    }
}
