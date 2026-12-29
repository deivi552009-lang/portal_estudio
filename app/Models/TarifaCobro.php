<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TarifaCobro extends Model
{
    public const TIPO_MATRICULA = 'matricula';

    public const TIPO_MENSUALIDAD = 'mensualidad';

    public const TIPO_PAGO_CONTADO = 'pago_contado';

    public const TIPO_DIPLOMADO = 'diplomado';

    public const TIPO_DERECHOS_GRADO = 'derechos_grado';

    public const TIPO_OTRO = 'otro';

    public const TIPOS = [
        self::TIPO_MATRICULA,
        self::TIPO_MENSUALIDAD,
        self::TIPO_PAGO_CONTADO,
        self::TIPO_DIPLOMADO,
        self::TIPO_DERECHOS_GRADO,
        self::TIPO_OTRO,
    ];

    public const ALCANCE_TODOS_GRUPOS = 'todos_grupos';

    public const ALCANCE_GRUPO_ESPECIFICO = 'grupo_especifico';

    public const ALCANCE_PROGRAMA = 'programa';

    public const ALCANCE_OPCIONAL_INSCRIPCION = 'opcional_inscripcion';

    public const ALCANCE_SOLICITUD_INDIVIDUAL = 'solicitud_individual';

    public const ALCANCES = [
        self::ALCANCE_TODOS_GRUPOS,
        self::ALCANCE_GRUPO_ESPECIFICO,
        self::ALCANCE_PROGRAMA,
        self::ALCANCE_OPCIONAL_INSCRIPCION,
        self::ALCANCE_SOLICITUD_INDIVIDUAL,
    ];

    public const FRECUENCIA_SEMANAL = 'semanal';

    public const FRECUENCIA_QUINCENAL = 'quincenal';

    public const FRECUENCIA_MENSUAL = 'mensual';

    public const FRECUENCIAS = [
        self::FRECUENCIA_SEMANAL,
        self::FRECUENCIA_QUINCENAL,
        self::FRECUENCIA_MENSUAL,
    ];

    protected $table = 'tarifas_cobro';

    protected $fillable = [
        'docente_id',
        'tipo',
        'nombre',
        'valor',
        'alcance',
        'grupo_id',
        'periodo_id',
        'programa_id',
        'tarifa_origen_id',
        'fecha_inicio_pagos',
        'fecha_limite',
        'dia_limite_pago',
        'pago_a_cuotas',
        'frecuencia_cobro',
        'numero_cuotas',
        'monto_cuota',
        'permitir_abonos',
        'abono_minimo',
        'exigir_matricula_pagada',
        'recordatorio_automatico',
        'iniciar_alertas_mes_siguiente',
        'requerir_paz_salvo',
        'descripcion',
        'activa',
    ];

    protected $casts = [
        'periodo_id' => 'integer',
        'programa_id' => 'integer',
        'tarifa_origen_id' => 'integer',
        'valor' => 'integer',
        'fecha_inicio_pagos' => 'date',
        'fecha_limite' => 'date',
        'dia_limite_pago' => 'integer',
        'pago_a_cuotas' => 'boolean',
        'numero_cuotas' => 'integer',
        'monto_cuota' => 'integer',
        'permitir_abonos' => 'boolean',
        'abono_minimo' => 'integer',
        'exigir_matricula_pagada' => 'boolean',
        'recordatorio_automatico' => 'boolean',
        'iniciar_alertas_mes_siguiente' => 'boolean',
        'requerir_paz_salvo' => 'boolean',
        'activa' => 'boolean',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class, 'periodo_id');
    }

    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class, 'programa_id');
    }

    public function tarifaOrigen(): BelongsTo
    {
        return $this->belongsTo(self::class, 'tarifa_origen_id');
    }

    public function descuentos(): HasMany
    {
        return $this->hasMany(DescuentoCobro::class, 'tarifa_cobro_id');
    }

    public function cobrosEstudiantes(): HasMany
    {
        return $this->hasMany(CobroEstudiante::class, 'tarifa_cobro_id');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(PagoCobro::class, 'tarifa_cobro_id');
    }
}
