<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuracion_inasistencias', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('docente_id')->unique()->constrained('docentes')->cascadeOnDelete();
            $table->unsignedSmallInteger('limite_alerta')->default(3);
            $table->unsignedSmallInteger('limite_critico')->default(4);
            $table->string('tratamiento_excusas', 40)->default('excusa_con_soporte_no_cuenta');
            $table->boolean('notificar_estudiante')->default(true);
            $table->unsignedSmallInteger('umbral_notificar_estudiante')->default(2);
            $table->boolean('alertar_coordinacion')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('configuracion_inasistencias');
    }
};
