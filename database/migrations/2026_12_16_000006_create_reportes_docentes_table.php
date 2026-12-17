<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reportes_docentes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
            $table->string('destinatario_tipo', 20);
            $table->foreignId('grupo_id')->nullable()->constrained('grupos')->nullOnDelete();
            $table->foreignId('estudiante_id')->nullable()->constrained('estudiantes')->nullOnDelete();
            $table->string('tipo', 40);
            $table->text('mensaje');
            $table->string('soporte_ruta', 255)->nullable();
            $table->string('soporte_nombre', 255)->nullable();
            $table->string('soporte_extension', 15)->nullable();
            $table->unsignedBigInteger('soporte_tamano')->nullable();
            $table->boolean('copia_administracion')->default(false);
            $table->string('estado', 20)->default('enviado');
            $table->timestamps();

            $table->index(['docente_id', 'created_at'], 'rep_docente_docente_created_idx');
            $table->index(['destinatario_tipo', 'created_at'], 'rep_docente_dest_created_idx');
            $table->index(['grupo_id', 'created_at'], 'rep_docente_grupo_created_idx');
            $table->index(['estudiante_id', 'created_at'], 'rep_docente_est_created_idx');
        });

        Schema::create('reporte_docente_lecturas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reporte_docente_id')->constrained('reportes_docentes')->cascadeOnDelete();
            $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
            $table->timestamp('leido_at')->nullable();
            $table->timestamp('toast_mostrado_at')->nullable();
            $table->timestamps();

            $table->unique(['reporte_docente_id', 'estudiante_id'], 'reporte_docente_lecturas_unico');
            $table->index(['estudiante_id', 'leido_at'], 'reporte_docente_lecturas_est_leido_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reporte_docente_lecturas');
        Schema::dropIfExists('reportes_docentes');
    }
};
