<?php

namespace App\Console\Commands;

use App\Services\GuiaEstudioService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class PurgarGuiasArchivadasCommand extends Command
{
    protected $signature = 'guias:purgar-archivadas';

    protected $description = 'Elimina permanentemente las guías de estudio archivadas con más de 30 días de antigüedad';

    public function handle(GuiaEstudioService $service): int
    {
        if (! Schema::hasTable('guias_estudio')) {
            $this->warn('La tabla guias_estudio aún no existe.');

            return self::SUCCESS;
        }

        $eliminadas = $service->purgarArchivadasExpiradas();

        $this->info("Guías archivadas expiradas eliminadas: {$eliminadas}.");

        return self::SUCCESS;
    }
}
