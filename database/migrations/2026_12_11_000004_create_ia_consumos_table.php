<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ia_consumos', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('docente_id')
                ->constrained('docentes')
                ->cascadeOnDelete();

            $table->string('espacio_tipo', 30)->default('personal');
            $table->unsignedBigInteger('espacio_id')->nullable();

            $table->foreignId('conversacion_id')
                ->nullable()
                ->constrained('ia_conversaciones')
                ->nullOnDelete();

            $table->foreignId('mensaje_id')
                ->nullable()
                ->constrained('ia_mensajes')
                ->nullOnDelete();

            $table->string('tipo_operacion', 40);
            $table->string('herramienta', 80)->nullable();
            $table->string('proveedor', 40);
            $table->string('modelo', 120);
            $table->boolean('es_fallback')->default(false);
            $table->json('intentos_json')->nullable();
            $table->unsignedInteger('tokens_entrada')->nullable();
            $table->unsignedInteger('tokens_salida')->nullable();
            $table->unsignedInteger('tokens_total')->nullable();
            $table->decimal('costo_usd', 12, 6)->nullable();
            $table->string('moneda', 8)->default('USD');
            $table->string('fuente_precio', 30)->default('no_disponible');
            $table->unsignedInteger('latencia_ms')->default(0);
            $table->string('estado', 30);
            $table->string('error_codigo', 60)->nullable();

            $table->timestamps();

            $table->index(['docente_id', 'created_at'], 'ia_cons_docente_created_idx');
            $table->index(
                ['proveedor', 'modelo', 'created_at'],
                'ia_cons_prov_mod_created_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ia_consumos');
    }
};
