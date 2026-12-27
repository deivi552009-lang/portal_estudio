<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuracion_cobros', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('docente_id')->unique()->constrained('docentes')->cascadeOnDelete();
            $table->boolean('modulo_activo')->default(false);
            $table->unsignedTinyInteger('dia_cobro_mensual')->default(1);
            $table->decimal('interes_mora_porcentaje', 5, 2)->default(0);
            $table->unsignedTinyInteger('dias_gracia_mora')->default(5);
            $table->timestamps();
        });

        Schema::create('tarifas_cobro', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
            $table->string('tipo', 30);
            $table->string('nombre', 160);
            $table->unsignedBigInteger('valor');
            $table->string('alcance', 30);
            $table->foreignId('grupo_id')->nullable()->constrained('grupos')->nullOnDelete();
            $table->date('fecha_limite')->nullable();
            $table->unsignedTinyInteger('dia_limite_pago')->nullable();
            $table->boolean('pago_a_cuotas')->default(false);
            $table->string('frecuencia_cobro', 20)->nullable();
            $table->unsignedTinyInteger('numero_cuotas')->nullable();
            $table->unsignedBigInteger('monto_cuota')->nullable();
            $table->boolean('permitir_abonos')->default(true);
            $table->unsignedBigInteger('abono_minimo')->nullable();
            $table->boolean('exigir_matricula_pagada')->default(false);
            $table->boolean('recordatorio_automatico')->default(false);
            $table->boolean('requerir_paz_salvo')->default(false);
            $table->text('descripcion')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();

            $table->index(['docente_id', 'activa'], 'tarifas_cobro_docente_activa_idx');
        });

        Schema::create('descuentos_cobro', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
            $table->foreignId('tarifa_cobro_id')->constrained('tarifas_cobro')->cascadeOnDelete();
            $table->string('nombre', 160);
            $table->string('tipo_valor', 20)->default('porcentaje');
            $table->unsignedBigInteger('valor');
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->boolean('enviar_alerta')->default(false);
            $table->string('alerta_alcance', 20)->nullable();
            $table->json('alerta_grupo_ids')->nullable();
            $table->timestamp('alerta_enviada_at')->nullable();
            $table->unsignedInteger('alerta_destinatarios_count')->default(0);
            $table->text('descripcion')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->index(['docente_id', 'tarifa_cobro_id', 'activo'], 'desc_cobro_doc_tarifa_act_idx');
        });

        Schema::create('cobros_estudiantes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
            $table->foreignId('tarifa_cobro_id')->constrained('tarifas_cobro')->cascadeOnDelete();
            $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
            $table->foreignId('grupo_id')->nullable()->constrained('grupos')->nullOnDelete();
            $table->unsignedTinyInteger('numero_cuota')->default(1);
            $table->unsignedTinyInteger('total_cuotas')->default(1);
            $table->string('etiqueta_concepto', 200);
            $table->unsignedBigInteger('valor_original');
            $table->foreignId('descuento_cobro_id')->nullable()->constrained('descuentos_cobro')->nullOnDelete();
            $table->unsignedBigInteger('descuento_aplicado')->default(0);
            $table->unsignedBigInteger('valor_neto');
            $table->unsignedBigInteger('pagado')->default(0);
            $table->unsignedBigInteger('saldo');
            $table->date('fecha_vencimiento')->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->timestamp('ultimo_recordatorio_at')->nullable();
            $table->timestamps();

            $table->unique(['tarifa_cobro_id', 'estudiante_id', 'numero_cuota'], 'cobros_est_tarifa_est_cuota_unique');
            $table->index(['docente_id', 'estado'], 'cobros_est_doc_estado_idx');
            $table->index(['docente_id', 'estudiante_id'], 'cobros_est_doc_est_idx');
        });

        Schema::create('pagos_cobro', function (Blueprint $table): void {
            $table->id();
            $table->string('numero_recibo', 30)->unique();
            $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
            $table->foreignId('cobro_estudiante_id')->constrained('cobros_estudiantes')->cascadeOnDelete();
            $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
            $table->foreignId('tarifa_cobro_id')->constrained('tarifas_cobro')->cascadeOnDelete();
            $table->foreignId('descuento_cobro_id')->nullable()->constrained('descuentos_cobro')->nullOnDelete();
            $table->unsignedBigInteger('descuento_aplicado_monto')->default(0);
            $table->string('tipo_pago', 20);
            $table->unsignedBigInteger('monto');
            $table->date('fecha_pago');
            $table->string('metodo_pago', 30);
            $table->string('referencia', 120)->nullable();
            $table->string('soporte_ruta', 255)->nullable();
            $table->string('soporte_nombre', 255)->nullable();
            $table->string('soporte_extension', 20)->nullable();
            $table->unsignedInteger('soporte_tamano')->nullable();
            $table->boolean('recibo_enviado')->default(false);
            $table->string('estado', 20)->default('aprobado');
            $table->timestamps();

            $table->index(['docente_id', 'estudiante_id', 'fecha_pago'], 'pagos_cobro_doc_est_fecha_idx');
        });

        Schema::create('cobros_notificaciones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();
            $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
            $table->string('tipo', 30);
            $table->string('titulo', 180);
            $table->text('mensaje');
            $table->foreignId('tarifa_cobro_id')->nullable()->constrained('tarifas_cobro')->nullOnDelete();
            $table->foreignId('descuento_cobro_id')->nullable()->constrained('descuentos_cobro')->nullOnDelete();
            $table->foreignId('pago_cobro_id')->nullable()->constrained('pagos_cobro')->nullOnDelete();
            $table->timestamp('leida_at')->nullable();
            $table->timestamp('mostrada_toast_at')->nullable();
            $table->timestamps();

            $table->index(['estudiante_id', 'leida_at'], 'cobros_notif_est_leida_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cobros_notificaciones');
        Schema::dropIfExists('pagos_cobro');
        Schema::dropIfExists('cobros_estudiantes');
        Schema::dropIfExists('descuentos_cobro');
        Schema::dropIfExists('tarifas_cobro');
        Schema::dropIfExists('configuracion_cobros');
    }
};
