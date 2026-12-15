<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('calendario_eventos')) {
            Schema::table('calendario_eventos', function (Blueprint $table): void {
                if (! Schema::hasColumn('calendario_eventos', 'origen_tipo')) {
                    $table->string('origen_tipo', 40)->nullable();
                }

                if (! Schema::hasColumn('calendario_eventos', 'origen_id')) {
                    $table->unsignedBigInteger('origen_id')->nullable();
                }

                $table->unique(['origen_tipo', 'origen_id'], 'cal_eventos_origen_unique');
            });
        }

        if (Schema::hasTable('evaluaciones_digitales') && ! Schema::hasColumn('evaluaciones_digitales', 'generada_por_ia')) {
            Schema::table('evaluaciones_digitales', function (Blueprint $table): void {
                $table->boolean('generada_por_ia')->default(false);
            });
        }

        if (Schema::hasTable('evaluacion_digital_preguntas') && ! Schema::hasColumn('evaluacion_digital_preguntas', 'recurso_visual')) {
            Schema::table('evaluacion_digital_preguntas', function (Blueprint $table): void {
                $table->json('recurso_visual')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('evaluacion_digital_preguntas') && Schema::hasColumn('evaluacion_digital_preguntas', 'recurso_visual')) {
            Schema::table('evaluacion_digital_preguntas', function (Blueprint $table): void {
                $table->dropColumn('recurso_visual');
            });
        }

        if (Schema::hasTable('evaluaciones_digitales') && Schema::hasColumn('evaluaciones_digitales', 'generada_por_ia')) {
            Schema::table('evaluaciones_digitales', function (Blueprint $table): void {
                $table->dropColumn('generada_por_ia');
            });
        }

        if (Schema::hasTable('calendario_eventos')) {
            $tieneOrigenTipo = Schema::hasColumn('calendario_eventos', 'origen_tipo');
            $tieneOrigenId = Schema::hasColumn('calendario_eventos', 'origen_id');

            if ($tieneOrigenTipo && $tieneOrigenId) {
                Schema::table('calendario_eventos', function (Blueprint $table): void {
                    $table->dropUnique('cal_eventos_origen_unique');
                });
            }

            $columnasAEliminar = array_values(array_filter([
                $tieneOrigenTipo ? 'origen_tipo' : null,
                $tieneOrigenId ? 'origen_id' : null,
            ]));

            if ($columnasAEliminar !== []) {
                Schema::table('calendario_eventos', function (Blueprint $table) use ($columnasAEliminar): void {
                    $table->dropColumn($columnasAEliminar);
                });
            }
        }
    }
};
