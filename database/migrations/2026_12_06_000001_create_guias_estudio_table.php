<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guias_estudio', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('grupo_id')
                ->constrained('grupos')
                ->cascadeOnDelete();

            $table->foreignId('docente_id')
                ->constrained('docentes')
                ->cascadeOnDelete();

            $table->string('titulo', 255);
            $table->text('descripcion')->nullable();
            $table->string('tema', 120)->default('General');
            $table->string('tipo_recurso', 20)->default('archivo');

            $table->string('archivo', 500)->nullable();
            $table->string('archivo_nombre', 255)->nullable();
            $table->string('archivo_extension', 20)->nullable();
            $table->unsignedBigInteger('archivo_tamano')->nullable();

            $table->string('url_externa', 1000)->nullable();

            $table->string('estado', 20)->default('borrador');
            $table->string('estado_anterior', 20)->nullable();
            $table->boolean('es_individual')->default(false);

            $table->timestamp('publicada_at')->nullable();
            $table->timestamp('archivada_at')->nullable();
            $table->timestamps();

            $table->index(['docente_id', 'estado'], 'guias_estudio_docente_estado_idx');
            $table->index(['grupo_id', 'estado'], 'guias_estudio_grupo_estado_idx');
            $table->index(['docente_id', 'es_individual'], 'guias_estudio_docente_individual_idx');
            $table->index(['estado', 'archivada_at'], 'guias_estudio_estado_archivada_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guias_estudio');
    }
};
