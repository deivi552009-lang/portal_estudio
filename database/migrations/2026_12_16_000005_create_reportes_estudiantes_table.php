<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reportes_estudiantes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
            $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
            $table->foreignId('grupo_id')->nullable()->constrained('grupos')->nullOnDelete();
            $table->string('lote_uuid', 36)->nullable();
            $table->boolean('enviado_a_todos')->default(false);
            $table->string('tipo', 30)->default('inasistencia');
            $table->date('fecha_evento')->nullable();
            $table->text('mensaje');
            $table->string('soporte_ruta', 255)->nullable();
            $table->string('soporte_nombre', 255)->nullable();
            $table->string('soporte_extension', 20)->nullable();
            $table->unsignedBigInteger('soporte_tamano')->nullable();
            $table->string('estado', 25)->default('en_revision');
            $table->text('respuesta_docente')->nullable();
            $table->timestamp('respondido_at')->nullable();
            $table->timestamp('leido_docente_at')->nullable();
            $table->timestamp('leido_estudiante_at')->nullable();
            $table->timestamp('toast_estudiante_mostrado_at')->nullable();
            $table->timestamps();

            $table->index(['estudiante_id', 'estado', 'created_at'], 'rep_est_estado_idx');
            $table->index(['docente_id', 'estado', 'created_at'], 'rep_doc_estado_idx');
            $table->index(['estudiante_id', 'leido_estudiante_at'], 'rep_est_leido_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reportes_estudiantes');
    }
};
