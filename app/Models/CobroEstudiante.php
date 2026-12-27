<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CobroEstudiante extends Model
{
    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_EN_ESPERA = 'en_espera';

    public const ESTADO_ABONO = 'abono';

    public const ESTADO_AL_DIA = 'al_dia';

    public const ESTADO_EN_MORA = 'en_mora';

    public const ESTADOS = [
        self::ESTADO_PENDIENTE,
        self::ESTADO_EN_ESPERA,
        self::ESTADO_ABONO,
        self::ESTADO_AL_DIA,
        self::ESTADO_EN_MORA,
    ];

    protected $table = 'cobros_estudiantes';

    protected $fillable = [
        'docente_id',
        'tarifa_cobro_id',
        'estudiante_id',
        'grupo_id',
        'numero_cuota',
        'total_cuotas',
        'etiqueta_concepto',
        'valor_original',
        'descuento_cobro_id',
        'descuento_aplicado',
        'valor_neto',
        'pagado',
        'saldo',
        'fecha_vencimiento',
        'estado',
        'ultimo_recordatorio_at',
        'distribuir_en_mensualidades',
        'saldo_matricula_pendiente_distribuir',
        'cuota_matricula_incluida',
    ];

    protected $casts = [
        'numero_cuota' => 'integer',
        'total_cuotas' => 'integer',
        'valor_original' => 'integer',
        'descuento_aplicado' => 'integer',
        'valor_neto' => 'integer',
        'pagado' => 'integer',
        'saldo' => 'integer',
        'fecha_vencimiento' => 'date',
        'ultimo_recordatorio_at' => 'datetime',
        'distribuir_en_mensualidades' => 'boolean',
        'saldo_matricula_pendiente_distribuir' => 'integer',
        'cuota_matricula_incluida' => 'integer',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function tarifa(): BelongsTo
    {
        return $this->belongsTo(TarifaCobro::class, 'tarifa_cobro_id');
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }

    public function descuento(): BelongsTo
    {
        return $this->belongsTo(DescuentoCobro::class, 'descuento_cobro_id');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(PagoCobro::class, 'cobro_estudiante_id');
    }
}
