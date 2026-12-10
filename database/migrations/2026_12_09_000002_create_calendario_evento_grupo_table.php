<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendario_evento_grupo', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('calendario_evento_id')
                ->constrained('calendario_eventos')
                ->cascadeOnDelete();

            $table->foreignId('grupo_id')
                ->constrained('grupos')
                ->cascadeOnDelete();

            $table->timestamps();

            $table->unique(
                ['calendario_evento_id', 'grupo_id'],
                'cal_evento_grupo_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendario_evento_grupo');
    }
};
