<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cobros_estudiantes', function (Blueprint $table): void {
            $table->boolean('distribuir_en_mensualidades')->default(false);
            $table->unsignedBigInteger('saldo_matricula_pendiente_distribuir')->default(0);
            $table->unsignedBigInteger('cuota_matricula_incluida')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('cobros_estudiantes', function (Blueprint $table): void {
            $table->dropColumn([
                'distribuir_en_mensualidades',
                'saldo_matricula_pendiente_distribuir',
                'cuota_matricula_incluida',
            ]);
        });
    }
};
