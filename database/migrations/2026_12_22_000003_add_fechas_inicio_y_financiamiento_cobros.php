<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tarifas_cobro') && ! Schema::hasColumn('tarifas_cobro', 'fecha_inicio_pagos')) {
            Schema::table('tarifas_cobro', function (Blueprint $table): void {
                $table->date('fecha_inicio_pagos')
                    ->nullable()
                    ->after('grupo_id');
            });
        }

        if (! Schema::hasTable('cobros_preferencias_estudiantes')) {
            Schema::create('cobros_preferencias_estudiantes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
                $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
                $table->boolean('financiar_a_meses')->default(false);
                $table->timestamps();

                $table->unique(['docente_id', 'estudiante_id'], 'cobros_pref_doc_est_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cobros_preferencias_estudiantes');

        if (Schema::hasTable('tarifas_cobro') && Schema::hasColumn('tarifas_cobro', 'fecha_inicio_pagos')) {
            Schema::table('tarifas_cobro', function (Blueprint $table): void {
                $table->dropColumn('fecha_inicio_pagos');
            });
        }
    }
};
