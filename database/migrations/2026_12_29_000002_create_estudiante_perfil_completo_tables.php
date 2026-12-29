<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('estudiantes') && ! Schema::hasColumn('estudiantes', 'datos_perfil')) {
            Schema::table('estudiantes', function (Blueprint $table): void {
                $table->json('datos_perfil')->nullable();
            });
        }

        if (! Schema::hasTable('estudiante_documentos')) {
            Schema::create('estudiante_documentos', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
                $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
                $table->string('categoria', 40)->default('otro');
                $table->string('titulo', 180);
                $table->text('descripcion')->nullable();
                $table->string('archivo_ruta', 255);
                $table->string('archivo_nombre', 255);
                $table->string('archivo_extension', 15);
                $table->unsignedBigInteger('archivo_tamano')->default(0);
                $table->foreignId('subido_por_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['docente_id', 'estudiante_id', 'categoria'], 'est_docs_doc_est_cat_idx');
            });
        }

        if (! Schema::hasTable('estudiante_paz_salvos')) {
            Schema::create('estudiante_paz_salvos', function (Blueprint $table): void {
                $table->id();
                $table->string('numero_certificado', 40)->unique();
                $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
                $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
                $table->foreignId('periodo_id')->nullable()->constrained('periodos')->nullOnDelete();
                $table->foreignId('programa_id')->nullable()->constrained('programas')->nullOnDelete();
                $table->string('concepto', 180);
                $table->string('estado_al_emitir', 30)->default('al_dia');
                $table->unsignedBigInteger('total_pagado')->default(0);
                $table->unsignedBigInteger('saldo_al_emitir')->default(0);
                $table->text('observacion')->nullable();
                $table->timestamp('emitido_at');
                $table->timestamps();

                $table->index(['docente_id', 'estudiante_id', 'emitido_at'], 'est_pys_doc_est_fecha_idx');
            });
        }

        if (! Schema::hasTable('estudiante_recibos_consolidados')) {
            Schema::create('estudiante_recibos_consolidados', function (Blueprint $table): void {
                $table->id();
                $table->string('numero_recibo', 40)->unique();
                $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
                $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
                $table->foreignId('periodo_id')->nullable()->constrained('periodos')->nullOnDelete();
                $table->foreignId('programa_id')->nullable()->constrained('programas')->nullOnDelete();
                $table->string('concepto', 180);
                $table->unsignedBigInteger('total_facturado')->default(0);
                $table->unsignedBigInteger('total_pagado')->default(0);
                $table->unsignedBigInteger('saldo_pendiente')->default(0);
                $table->unsignedInteger('cantidad_pagos')->default(0);
                $table->json('detalle_pagos_json')->nullable();
                $table->text('observacion')->nullable();
                $table->timestamp('emitido_at');
                $table->timestamps();

                $table->index(['docente_id', 'estudiante_id', 'emitido_at'], 'est_rec_con_doc_est_fecha_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('estudiante_recibos_consolidados');
        Schema::dropIfExists('estudiante_paz_salvos');
        Schema::dropIfExists('estudiante_documentos');

        if (Schema::hasTable('estudiantes') && Schema::hasColumn('estudiantes', 'datos_perfil')) {
            Schema::table('estudiantes', function (Blueprint $table): void {
                $table->dropColumn('datos_perfil');
            });
        }
    }
};
