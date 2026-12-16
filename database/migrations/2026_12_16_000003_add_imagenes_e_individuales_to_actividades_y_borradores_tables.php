<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ia_borradores_talleres')) {
            Schema::table('ia_borradores_talleres', function (Blueprint $table): void {
                if (! Schema::hasColumn('ia_borradores_talleres', 'imagenes_adjuntas')) {
                    $table->json('imagenes_adjuntas')->nullable();
                }

                if (! Schema::hasColumn('ia_borradores_talleres', 'es_individual')) {
                    $table->boolean('es_individual')->default(false);
                }

                if (! Schema::hasColumn('ia_borradores_talleres', 'estudiante_ids')) {
                    $table->json('estudiante_ids')->nullable();
                }
            });
        }

        if (Schema::hasTable('actividades') && ! Schema::hasColumn('actividades', 'es_individual')) {
            Schema::table('actividades', function (Blueprint $table): void {
                $table->boolean('es_individual')->default(false);
            });
        }

        if (! Schema::hasTable('actividad_estudiante')) {
            Schema::create('actividad_estudiante', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('actividad_id')->constrained('actividades')->cascadeOnDelete();
                $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['actividad_id', 'estudiante_id'], 'actividad_estudiante_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('actividad_estudiante');

        if (Schema::hasTable('actividades') && Schema::hasColumn('actividades', 'es_individual')) {
            Schema::table('actividades', function (Blueprint $table): void {
                $table->dropColumn('es_individual');
            });
        }

        if (Schema::hasTable('ia_borradores_talleres')) {
            $columnas = array_values(array_filter(
                ['imagenes_adjuntas', 'es_individual', 'estudiante_ids'],
                static fn (string $col): bool => Schema::hasColumn('ia_borradores_talleres', $col)
            ));

            if ($columnas !== []) {
                Schema::table('ia_borradores_talleres', function (Blueprint $table) use ($columnas): void {
                    $table->dropColumn($columnas);
                });
            }
        }
    }
};
