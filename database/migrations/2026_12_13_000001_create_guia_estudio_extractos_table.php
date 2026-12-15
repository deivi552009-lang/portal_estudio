<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guia_estudio_extractos', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('guia_estudio_id')
                ->constrained('guias_estudio')
                ->cascadeOnDelete();

            $table->string('archivo_ruta', 500);
            $table->string('archivo_sha256', 64);
            $table->unsignedBigInteger('archivo_tamano')->default(0);
            $table->string('estado', 40);
            $table->unsignedInteger('paginas_total')->nullable();
            $table->unsignedInteger('caracteres_extraidos')->default(0);
            $table->longText('texto_extraido')->nullable();
            $table->timestamp('extraido_at')->nullable();
            $table->timestamps();

            $table->unique('guia_estudio_id', 'guia_ext_guia_unique');
            $table->index('estado', 'guia_ext_estado_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guia_estudio_extractos');
    }
};
