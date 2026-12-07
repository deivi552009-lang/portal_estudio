<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guias_estudio', function (Blueprint $table): void {
            $table->timestamp('envio_at')->nullable();
            $table->boolean('publicacion_programada')->default(false);
            $table->timestamp('programada_at')->nullable();
            $table->json('enlaces')->nullable();

            $table->index(
                ['estado', 'publicacion_programada', 'programada_at'],
                'guias_estudio_programadas_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('guias_estudio', function (Blueprint $table): void {
            $table->dropIndex('guias_estudio_programadas_idx');
        });

        Schema::table('guias_estudio', function (Blueprint $table): void {
            $table->dropColumn([
                'envio_at',
                'publicacion_programada',
                'programada_at',
                'enlaces',
            ]);
        });
    }
};
