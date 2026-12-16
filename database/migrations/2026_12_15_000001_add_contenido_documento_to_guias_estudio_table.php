<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('guias_estudio')) {
            return;
        }

        Schema::table('guias_estudio', function (Blueprint $table): void {
            if (! Schema::hasColumn('guias_estudio', 'contenido_documento')) {
                $table->longText('contenido_documento')->nullable();
            }

            if (! Schema::hasColumn('guias_estudio', 'generada_por_ia')) {
                $table->boolean('generada_por_ia')->default(false);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('guias_estudio')) {
            return;
        }

        $columnasAEliminar = array_values(array_filter([
            Schema::hasColumn('guias_estudio', 'contenido_documento') ? 'contenido_documento' : null,
            Schema::hasColumn('guias_estudio', 'generada_por_ia') ? 'generada_por_ia' : null,
        ]));

        if ($columnasAEliminar !== []) {
            Schema::table('guias_estudio', function (Blueprint $table) use ($columnasAEliminar): void {
                $table->dropColumn($columnasAEliminar);
            });
        }
    }
};
