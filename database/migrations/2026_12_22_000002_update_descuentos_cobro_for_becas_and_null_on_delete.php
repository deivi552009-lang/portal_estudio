<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('descuentos_cobro')) {
            return;
        }

        if (Schema::hasColumn('descuentos_cobro', 'tarifa_cobro_id')) {
            Schema::table('descuentos_cobro', function (Blueprint $table): void {
                $table->dropForeign(['tarifa_cobro_id']);
            });

            Schema::table('descuentos_cobro', function (Blueprint $table): void {
                $table->foreignId('tarifa_cobro_id')->nullable()->change();
                $table->foreign('tarifa_cobro_id')
                    ->references('id')
                    ->on('tarifas_cobro')
                    ->nullOnDelete();
            });
        }

        Schema::table('descuentos_cobro', function (Blueprint $table): void {
            if (! Schema::hasColumn('descuentos_cobro', 'es_beca')) {
                $table->boolean('es_beca')->default(false)->after('tarifa_cobro_id');
            }

            if (! Schema::hasColumn('descuentos_cobro', 'estudiante_id')) {
                $table->foreignId('estudiante_id')
                    ->nullable()
                    ->after('es_beca')
                    ->constrained('estudiantes')
                    ->nullOnDelete();
            }
        });

        Schema::table('descuentos_cobro', function (Blueprint $table): void {
            $table->index(['docente_id', 'es_beca', 'estudiante_id', 'activo'], 'desc_cobro_doc_beca_est_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('descuentos_cobro')) {
            return;
        }

        Schema::table('descuentos_cobro', function (Blueprint $table): void {
            $table->dropIndex('desc_cobro_doc_beca_est_idx');

            if (Schema::hasColumn('descuentos_cobro', 'estudiante_id')) {
                $table->dropConstrainedForeignId('estudiante_id');
            }

            if (Schema::hasColumn('descuentos_cobro', 'es_beca')) {
                $table->dropColumn('es_beca');
            }
        });

        if (Schema::hasColumn('descuentos_cobro', 'tarifa_cobro_id')) {
            $tieneNulos = DB::table('descuentos_cobro')
                ->whereNull('tarifa_cobro_id')
                ->exists();

            if (! $tieneNulos) {
                Schema::table('descuentos_cobro', function (Blueprint $table): void {
                    $table->dropForeign(['tarifa_cobro_id']);
                });

                Schema::table('descuentos_cobro', function (Blueprint $table): void {
                    $table->foreignId('tarifa_cobro_id')->nullable(false)->change();
                    $table->foreign('tarifa_cobro_id')
                        ->references('id')
                        ->on('tarifas_cobro')
                        ->cascadeOnDelete();
                });
            }
        }
    }
};
