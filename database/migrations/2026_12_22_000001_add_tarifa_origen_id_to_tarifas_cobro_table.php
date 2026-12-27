<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tarifas_cobro')) {
            return;
        }

        if (Schema::hasColumn('tarifas_cobro', 'tarifa_origen_id')) {
            return;
        }

        Schema::table('tarifas_cobro', function (Blueprint $table): void {
            $table->foreignId('tarifa_origen_id')
                ->nullable()
                ->after('grupo_id')
                ->constrained('tarifas_cobro')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('tarifas_cobro') || ! Schema::hasColumn('tarifas_cobro', 'tarifa_origen_id')) {
            return;
        }

        Schema::table('tarifas_cobro', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tarifa_origen_id');
        });
    }
};
