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

        Schema::table('tarifas_cobro', function (Blueprint $table): void {
            if (! Schema::hasColumn('tarifas_cobro', 'periodo_id')) {
                $table->foreignId('periodo_id')->nullable()->constrained('periodos')->nullOnDelete();
            }

            if (! Schema::hasColumn('tarifas_cobro', 'iniciar_alertas_mes_siguiente')) {
                $table->boolean('iniciar_alertas_mes_siguiente')->default(true);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('tarifas_cobro')) {
            return;
        }

        Schema::table('tarifas_cobro', function (Blueprint $table): void {
            if (Schema::hasColumn('tarifas_cobro', 'periodo_id')) {
                $table->dropConstrainedForeignId('periodo_id');
            }

            if (Schema::hasColumn('tarifas_cobro', 'iniciar_alertas_mes_siguiente')) {
                $table->dropColumn('iniciar_alertas_mes_siguiente');
            }
        });
    }
};
