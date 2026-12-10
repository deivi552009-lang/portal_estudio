<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendario_notificaciones', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->string('origen_tipo', 30);
            $table->unsignedBigInteger('origen_id');
            $table->date('fecha_evento');
            $table->string('hora_evento', 30)->nullable();
            $table->string('titulo', 255);
            $table->text('mensaje');
            $table->json('meta')->nullable();
            $table->timestamp('leida_at')->nullable();
            $table->timestamp('mostrada_toast_at')->nullable();

            $table->timestamps();

            $table->index(
                ['user_id', 'leida_at', 'fecha_evento'],
                'cal_notif_user_leida_fecha_idx'
            );

            $table->unique(
                ['user_id', 'origen_tipo', 'origen_id', 'fecha_evento'],
                'cal_notif_unica_por_dia'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendario_notificaciones');
    }
};
