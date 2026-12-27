<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('periodos')) {
            return;
        }

        Schema::create('periodos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
            $table->unsignedBigInteger('institucion_id')->nullable()->index();
            $table->string('nomenclatura', 80);
            $table->string('tipo_ciclo', 30);
            $table->string('nombre', 150);
            $table->string('codigo', 40);
            $table->unsignedSmallInteger('anio');
            $table->unsignedTinyInteger('numero_ciclo')->nullable();
            $table->string('tipo_matricula', 30)->default('fechas_fijas');
            $table->unsignedSmallInteger('numero_horas')->nullable();
            $table->string('tipo_horas', 20)->nullable();
            $table->date('cierre_notas_fecha')->nullable();
            $table->date('matricula_inicio')->nullable();
            $table->date('matricula_fin')->nullable();
            $table->boolean('tiene_matricula_extraordinaria')->default(false);
            $table->date('matricula_extra_inicio')->nullable();
            $table->date('matricula_extra_fin')->nullable();
            $table->date('clases_inicio');
            $table->date('clases_fin');
            $table->boolean('activo')->default(true);
            $table->jsonb('configuracion_reglas')->nullable();
            $table->timestamps();

            $table->index(['docente_id', 'anio'], 'periodos_docente_anio_idx');
            $table->index(['docente_id', 'activo'], 'periodos_docente_activo_idx');
            $table->unique(['docente_id', 'codigo'], 'periodos_docente_codigo_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periodos');
    }
};
