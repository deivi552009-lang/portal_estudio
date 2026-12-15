<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ia_borradores_talleres', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('docente_id')
                ->constrained('docentes')
                ->cascadeOnDelete();

            $table->foreignId('grupo_id')
                ->constrained('grupos')
                ->cascadeOnDelete();

            $table->foreignId('conversacion_id')
                ->nullable()
                ->constrained('ia_conversaciones')
                ->nullOnDelete();

            $table->foreignId('guia_estudio_id')
                ->nullable()
                ->constrained('guias_estudio')
                ->nullOnDelete();

            $table->foreignId('evaluacion_id')
                ->nullable()
                ->constrained('evaluaciones')
                ->nullOnDelete();

            $table->string('tipo', 40);
            $table->string('tipo_personalizado', 100)->nullable();
            $table->string('titulo', 255);
            $table->longText('descripcion');
            $table->decimal('porcentaje', 5, 2)->nullable();
            $table->date('fecha_limite')->nullable();
            $table->string('hora_limite', 8)->nullable();
            $table->string('estado', 40)->default('borrador');

            $table->foreignId('actividad_id')
                ->nullable()
                ->constrained('actividades')
                ->nullOnDelete();

            $table->timestamps();

            $table->index(
                ['docente_id', 'estado', 'created_at'],
                'ia_borr_tall_docente_estado_idx'
            );
            $table->index(
                ['grupo_id', 'estado'],
                'ia_borr_tall_grupo_estado_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ia_borradores_talleres');
    }
};
