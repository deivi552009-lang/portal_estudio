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

        if (! Schema::hasColumn('guias_estudio', 'imagenes_adjuntas')) {
            Schema::table('guias_estudio', function (Blueprint $table): void {
                $table->json('imagenes_adjuntas')->nullable()->after('contenido_documento');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('guias_estudio')) {
            return;
        }

        if (Schema::hasColumn('guias_estudio', 'imagenes_adjuntas')) {
            Schema::table('guias_estudio', function (Blueprint $table): void {
                $table->dropColumn('imagenes_adjuntas');
            });
        }
    }
};
