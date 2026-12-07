<?php

namespace App\Console\Commands;

use App\Services\GuiaEstudioService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class PublicarGuiasProgramadasCommand extends Command
{
    protected $signature = 'guias:publicar-programadas';

    protected $description = 'Publica automáticamente las guías de estudio programadas cuya fecha y hora ya se cumplieron';

    public function handle(GuiaEstudioService $service): int
    {
        if (
            ! Schema::hasTable('guias_estudio')
            || ! Schema::hasColumn('guias_estudio', 'publicacion_programada')
            || ! Schema::hasColumn('guias_estudio', 'programada_at')
        ) {
            $this->warn('La tabla guias_estudio aún no cuenta con las columnas de publicación programada.');

            return self::SUCCESS;
        }

        $publicadas = $service->publicarProgramadasVencidas();

        $this->info("Guías programadas publicadas: {$publicadas}.");

        return self::SUCCESS;
    }
}
