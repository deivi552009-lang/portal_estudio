<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('programas')) {
            Schema::create('programas', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
                $table->unsignedBigInteger('institucion_id')->nullable();
                $table->foreignId('periodo_id')->nullable()->constrained('periodos')->nullOnDelete();
                $table->string('nombre', 160);
                $table->unsignedInteger('cupos_maximos')->default(25);
                $table->unsignedTinyInteger('duracion_ciclos')->nullable();
                $table->unsignedBigInteger('valor_cop')->default(0);
                $table->string('modalidad', 40)->default('virtual_sincronico');
                $table->text('descripcion')->nullable();
                $table->boolean('activo')->default(true);
                $table->timestamps();

                $table->index(['docente_id', 'activo'], 'programas_docente_activo_idx');
                $table->index(['docente_id', 'periodo_id'], 'programas_docente_periodo_idx');
            });
        } elseif (! Schema::hasColumn('programas', 'duracion_ciclos')) {
            Schema::table('programas', function (Blueprint $table): void {
                $table->unsignedTinyInteger('duracion_ciclos')->nullable();
            });
        }

        if (! Schema::hasTable('programa_estudiantes')) {
            Schema::create('programa_estudiantes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
                $table->foreignId('programa_id')->constrained('programas')->cascadeOnDelete();
                $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
                $table->foreignId('periodo_id')->nullable()->constrained('periodos')->nullOnDelete();
                $table->unsignedTinyInteger('ciclo_cursando')->nullable();
                $table->timestamp('matriculado_at')->nullable();
                $table->timestamps();

                $table->unique(['docente_id', 'programa_id', 'estudiante_id'], 'prog_est_docente_prog_est_unique');
                $table->index(['docente_id', 'estudiante_id'], 'prog_est_docente_est_idx');
                $table->index(['docente_id', 'periodo_id'], 'prog_est_docente_periodo_idx');
            });
        }

        if (Schema::hasTable('grupos') && ! Schema::hasColumn('grupos', 'programa_id')) {
            Schema::table('grupos', function (Blueprint $table): void {
                $table->foreignId('programa_id')->nullable()->constrained('programas')->nullOnDelete();
                $table->index(['docente_id', 'programa_id'], 'grupos_docente_programa_idx');
            });
        }

        if (Schema::hasTable('tarifas_cobro') && ! Schema::hasColumn('tarifas_cobro', 'programa_id')) {
            Schema::table('tarifas_cobro', function (Blueprint $table): void {
                $table->foreignId('programa_id')->nullable()->constrained('programas')->nullOnDelete();
                $table->index(['docente_id', 'programa_id'], 'tarifas_cobro_docente_programa_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tarifas_cobro') && Schema::hasColumn('tarifas_cobro', 'programa_id')) {
            Schema::table('tarifas_cobro', function (Blueprint $table): void {
                $table->dropIndex('tarifas_cobro_docente_programa_idx');
                $table->dropConstrainedForeignId('programa_id');
            });
        }

        if (Schema::hasTable('grupos') && Schema::hasColumn('grupos', 'programa_id')) {
            Schema::table('grupos', function (Blueprint $table): void {
                $table->dropIndex('grupos_docente_programa_idx');
                $table->dropConstrainedForeignId('programa_id');
            });
        }

        Schema::dropIfExists('programa_estudiantes');
        Schema::dropIfExists('programas');
    }
};
