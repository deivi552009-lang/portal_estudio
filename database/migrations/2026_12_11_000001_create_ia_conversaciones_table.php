<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ia_conversaciones', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('docente_id')
                ->constrained('docentes')
                ->cascadeOnDelete();

            $table->string('espacio_tipo', 30)->default('personal');
            $table->unsignedBigInteger('espacio_id')->nullable();
            $table->string('titulo', 160)->default('Nueva conversación');

            $table->foreignId('grupo_contexto_id')
                ->nullable()
                ->constrained('grupos')
                ->nullOnDelete();

            $table->text('resumen_contexto')->nullable();
            $table->unsignedInteger('mensajes_count')->default(0);
            $table->timestamp('ultima_interaccion_at')->nullable();
            $table->timestamp('archivada_at')->nullable();

            $table->timestamps();

            $table->index(
                ['docente_id', 'archivada_at', 'ultima_interaccion_at'],
                'ia_conv_docente_arch_ult_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ia_conversaciones');
    }
};
