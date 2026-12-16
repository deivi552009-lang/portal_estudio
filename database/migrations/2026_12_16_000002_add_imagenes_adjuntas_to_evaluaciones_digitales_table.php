<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('evaluaciones_digitales')) {
            return;
        }

        if (! Schema::hasColumn('evaluaciones_digitales', 'imagenes_adjuntas')) {
            Schema::table('evaluaciones_digitales', function (Blueprint $table): void {
                $table->json('imagenes_adjuntas')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('evaluaciones_digitales')) {
            return;
        }

        if (Schema::hasColumn('evaluaciones_digitales', 'imagenes_adjuntas')) {
            Schema::table('evaluaciones_digitales', function (Blueprint $table): void {
                $table->dropColumn('imagenes_adjuntas');
            });
        }
    }
};
