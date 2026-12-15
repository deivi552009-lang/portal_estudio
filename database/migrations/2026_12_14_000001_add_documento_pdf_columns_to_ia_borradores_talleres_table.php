<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ia_borradores_talleres', function (Blueprint $table): void {
            $table->longText('contenido_documento')->nullable();
            $table->string('archivo_pdf', 255)->nullable();
            $table->string('archivo_pdf_nombre', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ia_borradores_talleres', function (Blueprint $table): void {
            $table->dropColumn([
                'contenido_documento',
                'archivo_pdf',
                'archivo_pdf_nombre',
            ]);
        });
    }
};
