<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ia_mensajes', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('conversacion_id')
                ->constrained('ia_conversaciones')
                ->cascadeOnDelete();

            $table->string('rol', 30);
            $table->text('contenido')->nullable();
            $table->string('tool_call_id', 120)->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedInteger('tokens_estimados')->nullable();

            $table->timestamps();

            $table->index(['conversacion_id', 'id'], 'ia_msg_conv_id_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ia_mensajes');
    }
};
