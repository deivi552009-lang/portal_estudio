<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ia_acciones_pendientes', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('conversacion_id')
                ->constrained('ia_conversaciones')
                ->cascadeOnDelete();

            $table->foreignId('mensaje_id')
                ->nullable()
                ->constrained('ia_mensajes')
                ->nullOnDelete();

            $table->foreignId('docente_id')
                ->constrained('docentes')
                ->cascadeOnDelete();

            $table->string('herramienta', 80);
            $table->string('tipo', 20);
            $table->string('idempotency_key', 64);
            $table->string('estado', 30);
            $table->json('resumen_docente');
            $table->json('parametros_validados');
            $table->json('resultado_resumen')->nullable();

            $table->foreignId('confirmada_por_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('confirmada_at')->nullable();
            $table->timestamp('ejecutada_at')->nullable();
            $table->timestamp('expira_at')->nullable();
            $table->string('error_codigo', 60)->nullable();

            $table->timestamps();

            $table->unique('idempotency_key', 'ia_acc_idempotency_unique');
            $table->index(
                ['docente_id', 'estado', 'created_at'],
                'ia_acc_docente_est_created_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ia_acciones_pendientes');
    }
};
