<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('estudiantes')) {
            Schema::table('estudiantes', function (Blueprint $table): void {
                if (! Schema::hasColumn('estudiantes', 'tipo_documento')) {
                    $table->string('tipo_documento', 15)->nullable();
                }

                if (! Schema::hasColumn('estudiantes', 'documento_identidad')) {
                    $table->string('documento_identidad', 40)->nullable();
                    $table->index('documento_identidad', 'estudiantes_documento_identidad_idx');
                }

                if (! Schema::hasColumn('estudiantes', 'celular')) {
                    $table->string('celular', 30)->nullable();
                    $table->index('celular', 'estudiantes_celular_idx');
                }
            });
        }

        if (! Schema::hasTable('docente_estudiantes')) {
            Schema::create('docente_estudiantes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
                $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
                $table->string('estado_matricula', 30)->nullable();
                $table->foreignId('programa_id')->nullable()->constrained('programas')->nullOnDelete();
                $table->unsignedTinyInteger('ciclo_cursando')->nullable();
                $table->foreignId('periodo_id')->nullable()->constrained('periodos')->nullOnDelete();
                $table->timestamps();

                $table->unique(['docente_id', 'estudiante_id'], 'docente_est_unique');
                $table->index(['docente_id', 'estado_matricula'], 'docente_est_estado_idx');
                $table->index(['docente_id', 'programa_id'], 'docente_est_programa_idx');
                $table->index(['docente_id', 'periodo_id'], 'docente_est_periodo_idx');
            });
        }

        if (! Schema::hasTable('estudiante_observaciones')) {
            Schema::create('estudiante_observaciones', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
                $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
                $table->foreignId('grupo_id')->nullable()->constrained('grupos')->nullOnDelete();
                $table->string('tipo', 30)->default('general');
                $table->text('contenido');
                $table->timestamps();

                $table->index(['docente_id', 'estudiante_id', 'created_at'], 'est_obs_doc_est_fecha_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('estudiante_observaciones');
        Schema::dropIfExists('docente_estudiantes');

        if (Schema::hasTable('estudiantes')) {
            Schema::table('estudiantes', function (Blueprint $table): void {
                if (Schema::hasColumn('estudiantes', 'celular')) {
                    $table->dropIndex('estudiantes_celular_idx');
                    $table->dropColumn('celular');
                }

                if (Schema::hasColumn('estudiantes', 'documento_identidad')) {
                    $table->dropIndex('estudiantes_documento_identidad_idx');
                    $table->dropColumn('documento_identidad');
                }

                if (Schema::hasColumn('estudiantes', 'tipo_documento')) {
                    $table->dropColumn('tipo_documento');
                }
            });
        }
    }
};
