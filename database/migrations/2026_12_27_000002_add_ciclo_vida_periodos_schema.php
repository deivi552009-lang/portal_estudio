<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('grupos')) {
            Schema::table('grupos', function (Blueprint $table): void {
                if (! Schema::hasColumn('grupos', 'estado')) {
                    $table->string('estado', 20)->default('activo');
                }

                if (! Schema::hasColumn('grupos', 'cerrado_at')) {
                    $table->timestamp('cerrado_at')->nullable();
                }
            });

            if (
                Schema::hasColumn('grupos', 'docente_id')
                && Schema::hasColumn('grupos', 'periodo_id')
                && Schema::hasColumn('grupos', 'estado')
            ) {
                $this->crearIndiceSiNoExiste(
                    'grupos',
                    'grupos_docente_periodo_estado_idx',
                    ['docente_id', 'periodo_id', 'estado']
                );
            }
        }

        if (Schema::hasTable('asistencias')) {
            Schema::table('asistencias', function (Blueprint $table): void {
                if (! Schema::hasColumn('asistencias', 'hora_inicio')) {
                    $table->time('hora_inicio')->nullable();
                }

                if (! Schema::hasColumn('asistencias', 'hora_fin')) {
                    $table->time('hora_fin')->nullable();
                }

                if (! Schema::hasColumn('asistencias', 'duracion_horas')) {
                    $table->decimal('duracion_horas', 4, 2)->nullable();
                }
            });
        }

        if (! Schema::hasTable('periodo_cierre_actas') && Schema::hasTable('periodos') && Schema::hasTable('grupos') && Schema::hasTable('estudiantes') && Schema::hasTable('docentes')) {
            Schema::create('periodo_cierre_actas', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('periodo_id')->constrained('periodos')->cascadeOnDelete();
                $table->foreignId('grupo_id')->constrained('grupos')->cascadeOnDelete();
                $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
                $table->foreignId('docente_id')->constrained('docentes')->cascadeOnDelete();

                if (DB::connection()->getDriverName() === 'pgsql') {
                    $table->jsonb('evaluaciones_snapshot')->nullable();
                } else {
                    $table->json('evaluaciones_snapshot')->nullable();
                }

                $table->decimal('nota_definitiva_original', 4, 2)->nullable();
                $table->decimal('nota_minima_aprobatoria', 4, 2)->default(3.00);
                $table->boolean('aprobado_original')->default(false);
                $table->decimal('nota_nivelacion', 4, 2)->nullable();
                $table->text('observacion_nivelacion')->nullable();
                $table->timestamp('nivelacion_registrada_at')->nullable();
                $table->decimal('nota_final_efectiva', 4, 2)->nullable();
                $table->boolean('aprobado_final')->default(false);
                $table->timestamp('cerrado_at')->nullable();
                $table->timestamps();

                $table->unique(['periodo_id', 'grupo_id', 'estudiante_id'], 'periodo_cierre_actas_unique');
                $table->index(['periodo_id', 'grupo_id'], 'periodo_cierre_actas_periodo_grupo_idx');
            });
        }

        $this->backfillGruposSinPeriodo();
    }

    public function down(): void
    {
        if (Schema::hasTable('periodo_cierre_actas')) {
            Schema::dropIfExists('periodo_cierre_actas');
        }

        if (Schema::hasTable('asistencias')) {
            Schema::table('asistencias', function (Blueprint $table): void {
                $columnas = [];

                foreach (['hora_inicio', 'hora_fin', 'duracion_horas'] as $col) {
                    if (Schema::hasColumn('asistencias', $col)) {
                        $columnas[] = $col;
                    }
                }

                if ($columnas !== []) {
                    $table->dropColumn($columnas);
                }
            });
        }

        if (Schema::hasTable('grupos')) {
            $this->eliminarIndiceSiExiste('grupos', 'grupos_docente_periodo_estado_idx');

            Schema::table('grupos', function (Blueprint $table): void {
                $columnas = [];

                foreach (['estado', 'cerrado_at'] as $col) {
                    if (Schema::hasColumn('grupos', $col)) {
                        $columnas[] = $col;
                    }
                }

                if ($columnas !== []) {
                    $table->dropColumn($columnas);
                }
            });
        }
    }

    private function backfillGruposSinPeriodo(): void
    {
        if (
            ! Schema::hasTable('grupos')
            || ! Schema::hasTable('periodos')
            || ! Schema::hasColumn('grupos', 'periodo_id')
            || ! Schema::hasColumn('grupos', 'docente_id')
        ) {
            return;
        }

        $tieneEstado = Schema::hasColumn('grupos', 'estado');
        $tieneCerradoAt = Schema::hasColumn('grupos', 'cerrado_at');

        $gruposHuerfanos = DB::table('grupos')
            ->whereNull('periodo_id')
            ->whereNotNull('docente_id')
            ->orderByDesc('anio')
            ->orderByDesc('semestre')
            ->orderByDesc('id')
            ->get(['id', 'docente_id', 'anio', 'semestre']);

        if ($gruposHuerfanos->isEmpty()) {
            return;
        }

        $ahora = now();

        foreach ($gruposHuerfanos->groupBy('docente_id') as $docenteId => $gruposDocente) {
            $docenteId = (int) $docenteId;
            if ($docenteId <= 0) {
                continue;
            }

            $periodo = DB::table('periodos')
                ->where('docente_id', $docenteId)
                ->where('activo', true)
                ->orderByDesc('anio')
                ->orderByDesc('clases_inicio')
                ->orderByDesc('id')
                ->first(['id', 'activo']);

            if ($periodo === null) {
                $periodo = DB::table('periodos')
                    ->where('docente_id', $docenteId)
                    ->orderByDesc('anio')
                    ->orderByDesc('clases_inicio')
                    ->orderByDesc('id')
                    ->first(['id', 'activo']);
            }

            if ($periodo === null) {
                $grupoRef = $gruposDocente->first();
                $anio = (int) ($grupoRef->anio ?? $ahora->year);
                if ($anio < 2020 || $anio > 2100) {
                    $anio = (int) $ahora->year;
                }

                $semestreRaw = (int) ($grupoRef->semestre ?? 1);
                $semestre = ($semestreRaw >= 1 && $semestreRaw <= 2) ? $semestreRaw : 1;

                $codigoBase = "{$anio}-{$semestre}";
                $codigo = $codigoBase;
                $sufijo = 1;

                while (DB::table('periodos')
                    ->where('docente_id', $docenteId)
                    ->where('codigo', $codigo)
                    ->exists()
                ) {
                    $codigo = "{$codigoBase}-{$sufijo}";
                    $sufijo++;
                }

                $reglasPorDefecto = [
                    'academico' => [
                        'nota_minima_aprobatoria' => 3.0,
                        'permitir_nivelaciones_docente' => true,
                        'bloquear_matricula_por_reprobadas' => true,
                        'max_materias_reprobadas_permitidas' => 0,
                        'dias_tolerancia_registro_notas' => 5,
                        'dias_plazo_nivelaciones' => 10,
                        'editar_notas_tras_cierre_con_aval_admin' => false,
                        'promocion_automatica_semestre' => true,
                        'esquema_cortes' => '4_cortes',
                        'exigir_aprobacion_modulo_anterior' => true,
                        'criterio_aprobacion_curso' => 'nota_y_asistencia',
                    ],
                    'asistencia_horas' => [
                        'exigir_asistencia_minima' => false,
                        'porcentaje_asistencia_minima' => 75,
                        'registrar_duracion_horas_sesion' => true,
                        'completar_por_horas_pactadas' => false,
                    ],
                    'inscripcion_cartera' => [
                        'bloquear_matricula_por_mora' => true,
                        'mora_maxima_permitida_cop' => 0,
                        'aplicar_recargo_matricula_extemporanea' => false,
                        'porcentaje_recargo_matricula_extemporanea' => 10,
                        'permitir_ingreso_cualquier_fecha' => true,
                        'regla_cobro_ingreso_tarde' => 'tarifa_completa',
                        'cupo_maximo_grupo' => 25,
                        'cerrar_inscripciones_al_agotar_cupos' => true,
                        'permitir_inscripcion_extemporanea_sin_autorizacion' => false,
                    ],
                    'notificaciones' => [
                        'alertas_automaticas_inasistencia_y_mora' => true,
                    ],
                ];

                $clasesInicio = $semestre === 2 ? "{$anio}-07-01" : "{$anio}-01-15";
                $clasesFin = $semestre === 2 ? "{$anio}-12-15" : "{$anio}-06-15";

                $periodoId = DB::table('periodos')->insertGetId([
                    'docente_id' => $docenteId,
                    'institucion_id' => null,
                    'nomenclatura' => 'Semestre',
                    'tipo_ciclo' => 'semestral',
                    'nombre' => "Semestre {$semestre} — {$anio}",
                    'codigo' => $codigo,
                    'anio' => $anio,
                    'numero_ciclo' => $semestre,
                    'tipo_matricula' => 'fechas_fijas',
                    'numero_horas' => null,
                    'tipo_horas' => null,
                    'cierre_notas_fecha' => null,
                    'matricula_inicio' => null,
                    'matricula_fin' => null,
                    'tiene_matricula_extraordinaria' => false,
                    'matricula_extra_inicio' => null,
                    'matricula_extra_fin' => null,
                    'clases_inicio' => $clasesInicio,
                    'clases_fin' => $clasesFin,
                    'activo' => true,
                    'configuracion_reglas' => json_encode($reglasPorDefecto, JSON_UNESCAPED_UNICODE),
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);

                $periodo = (object) [
                    'id' => $periodoId,
                    'activo' => true,
                ];
            }

            $actualizacion = [
                'periodo_id' => (int) $periodo->id,
                'updated_at' => $ahora,
            ];

            if ($tieneEstado) {
                $actualizacion['estado'] = ((bool) $periodo->activo) ? 'activo' : 'cerrado';
            }

            if ($tieneCerradoAt) {
                $actualizacion['cerrado_at'] = ((bool) $periodo->activo) ? null : $ahora;
            }

            DB::table('grupos')
                ->whereIn('id', $gruposDocente->pluck('id')->all())
                ->update($actualizacion);
        }
    }

    /**
     * @param  array<int, string>  $columnas
     */
    private function crearIndiceSiNoExiste(string $tabla, string $nombreIndice, array $columnas): void
    {
        try {
            Schema::table($tabla, function (Blueprint $table) use ($columnas, $nombreIndice): void {
                $table->index($columnas, $nombreIndice);
            });
        } catch (Throwable) {
            // Índice ya existente
        }
    }

    private function eliminarIndiceSiExiste(string $tabla, string $nombreIndice): void
    {
        try {
            Schema::table($tabla, function (Blueprint $table) use ($nombreIndice): void {
                $table->dropIndex($nombreIndice);
            });
        } catch (Throwable) {
            // Índice no existente
        }
    }
};
