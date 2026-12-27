<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('informes_financieros')) {
            return;
        }

        Schema::create('informes_financieros', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
            $table->string('titulo', 180);
            $table->string('origen', 20)->default('manual');
            $table->string('formato', 10)->default('pdf');
            $table->string('semestre_clave', 20)->nullable();
            $table->date('fecha_inicio')->nullable();
            $table->date('fecha_fin')->nullable();
            $table->foreignId('grupo_id')->nullable()->constrained('grupos')->nullOnDelete();
            $table->string('concepto_filtro', 40)->nullable();
            $table->boolean('incluir_resumen_ia')->default(false);
            $table->text('resumen_ia_texto')->nullable();
            $table->json('opciones_json')->nullable();
            $table->string('archivo_ruta', 255);
            $table->string('archivo_nombre', 180);
            $table->unsignedBigInteger('archivo_tamano')->nullable();
            $table->boolean('enviado_correo')->default(false);
            $table->timestamps();

            $table->index(['docente_id', 'created_at'], 'informes_financieros_docente_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('informes_financieros');
    }
};
