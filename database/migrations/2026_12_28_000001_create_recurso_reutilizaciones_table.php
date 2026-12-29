<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('recurso_reutilizaciones')) {
            Schema::create('recurso_reutilizaciones', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
                $table->string('recurso_tipo', 40);
                $table->unsignedBigInteger('origen_id');
                $table->unsignedBigInteger('destino_id');
                $table->foreignId('periodo_origen_id')->nullable()->constrained('periodos')->nullOnDelete();
                $table->foreignId('periodo_destino_id')->constrained('periodos')->cascadeOnDelete();
                $table->foreignId('grupo_destino_id')->constrained('grupos')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['recurso_tipo', 'origen_id', 'periodo_destino_id', 'grupo_destino_id'], 'recurso_reut_unico_idx');
                $table->index(['docente_id', 'recurso_tipo', 'origen_id'], 'recurso_reut_origen_idx');
                $table->index(['docente_id', 'recurso_tipo', 'destino_id'], 'recurso_reut_destino_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('recurso_reutilizaciones');
    }
};
