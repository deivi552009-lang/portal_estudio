<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE evaluaciones DROP CONSTRAINT IF EXISTS evaluaciones_tipo_check');
        }

        Schema::table('evaluaciones', function (Blueprint $table) {
            $table->string('tipo', 50)->change();
            $table->decimal('porcentaje', 5, 2)->nullable()->change();
        });

        if (! Schema::hasColumn('evaluaciones_digitales', 'porcentaje')) {
            Schema::table('evaluaciones_digitales', function (Blueprint $table) {
                $table->decimal('porcentaje', 5, 2)->nullable()->after('parcial');
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE evaluaciones_digitales DROP CONSTRAINT IF EXISTS eval_digital_tipo_parcial_check');
            DB::statement('ALTER TABLE evaluaciones_digitales DROP CONSTRAINT IF EXISTS eval_digital_estado_publicacion_check');
            DB::statement(
                "ALTER TABLE evaluaciones_digitales
                 ADD CONSTRAINT eval_digital_estado_publicacion_check
                 CHECK (
                    (estado = 'borrador' AND publicada_at IS NULL)
                    OR (estado = 'publicada' AND evaluacion_id IS NOT NULL AND publicada_at IS NOT NULL)
                 )"
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE evaluaciones_digitales DROP CONSTRAINT IF EXISTS eval_digital_estado_publicacion_check');
            DB::statement(
                "ALTER TABLE evaluaciones_digitales
                 ADD CONSTRAINT eval_digital_estado_publicacion_check
                 CHECK (
                    (estado = 'borrador' AND evaluacion_id IS NULL AND publicada_at IS NULL)
                    OR (estado = 'publicada' AND evaluacion_id IS NOT NULL AND publicada_at IS NOT NULL)
                 )"
            );
            DB::statement(
                "ALTER TABLE evaluaciones_digitales
                 ADD CONSTRAINT eval_digital_tipo_parcial_check
                 CHECK (
                    (tipo = 'quiz' AND parcial IS NULL)
                    OR (tipo = 'parcial' AND parcial IN ('P1', 'P2', 'P3', 'P4'))
                 )"
            );
        }

        if (Schema::hasColumn('evaluaciones_digitales', 'porcentaje')) {
            Schema::table('evaluaciones_digitales', function (Blueprint $table) {
                $table->dropColumn('porcentaje');
            });
        }
    }
};
