<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendario_eventos', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('docente_id')
                ->constrained('docentes')
                ->cascadeOnDelete();

            $table->string('titulo', 180);
            $table->text('descripcion')->nullable();
            $table->date('fecha');
            $table->time('hora_inicio');
            $table->time('hora_fin')->nullable();
            $table->string('ubicacion', 120)->nullable();
            $table->string('tipo', 30)->default('evento');
            $table->string('alcance', 30)->default('todos_grupos');
            $table->boolean('es_importante')->default(false);
            $table->boolean('notificar_el_dia')->default(true);
            $table->timestamp('aviso_enviado_at')->nullable();

            $table->timestamps();

            $table->index(['docente_id', 'fecha'], 'cal_eventos_docente_fecha_idx');
            $table->index(['alcance', 'fecha'], 'cal_eventos_alcance_fecha_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendario_eventos');
    }
};
