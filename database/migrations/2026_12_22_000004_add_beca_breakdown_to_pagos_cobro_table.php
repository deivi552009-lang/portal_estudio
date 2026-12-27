<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pagos_cobro')) {
            return;
        }

        Schema::table('pagos_cobro', function (Blueprint $table): void {
            if (! Schema::hasColumn('pagos_cobro', 'beca_cobro_id')) {
                $table->foreignId('beca_cobro_id')
                    ->nullable()
                    ->after('descuento_cobro_id')
                    ->constrained('descuentos_cobro')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('pagos_cobro', 'beca_aplicada_monto')) {
                $table->unsignedBigInteger('beca_aplicada_monto')
                    ->default(0)
                    ->after('descuento_aplicado_monto');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pagos_cobro')) {
            return;
        }

        Schema::table('pagos_cobro', function (Blueprint $table): void {
            if (Schema::hasColumn('pagos_cobro', 'beca_cobro_id')) {
                $table->dropConstrainedForeignId('beca_cobro_id');
            }

            if (Schema::hasColumn('pagos_cobro', 'beca_aplicada_monto')) {
                $table->dropColumn('beca_aplicada_monto');
            }
        });
    }
};
