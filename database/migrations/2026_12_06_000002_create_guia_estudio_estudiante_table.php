<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guia_estudio_estudiante', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('guia_estudio_id')
                ->constrained('guias_estudio')
                ->cascadeOnDelete();

            $table->foreignId('estudiante_id')
                ->constrained('estudiantes')
                ->cascadeOnDelete();

            $table->timestamps();

            $table->unique(
                ['guia_estudio_id', 'estudiante_id'],
                'guia_estudio_estudiante_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guia_estudio_estudiante');
    }
};
