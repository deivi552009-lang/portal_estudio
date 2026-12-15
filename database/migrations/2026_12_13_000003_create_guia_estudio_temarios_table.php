<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guia_estudio_temarios', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('guia_estudio_id')
                ->constrained('guias_estudio')
                ->cascadeOnDelete();

            $table->foreignId('docente_id')
                ->constrained('docentes')
                ->cascadeOnDelete();

            $table->foreignId('conversacion_id')
                ->nullable()
                ->constrained('ia_conversaciones')
                ->nullOnDelete();

            $table->text('resumen')->nullable();
            $table->string('enfoque', 200)->nullable();
            $table->json('unidades');
            $table->unsignedSmallInteger('unidades_count')->default(0);
            $table->unsignedSmallInteger('temas_count')->default(0);
            $table->unsignedSmallInteger('horas_estimadas')->nullable();
            $table->boolean('generado_por_ia')->default(true);
            $table->timestamp('generado_at')->nullable();
            $table->timestamps();

            $table->unique('guia_estudio_id', 'guia_tem_guia_unique');
            $table->index(['docente_id', 'updated_at'], 'guia_tem_docente_upd_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guia_estudio_temarios');
    }
};
