<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CobroNotificacion extends Model
{
    public const TIPO_DESCUENTO = 'descuento';

    public const TIPO_RECORDATORIO_MORA = 'recordatorio_mora';

    public const TIPO_RECIBO_PAGO = 'recibo_pago';

    public const TIPOS = [
        self::TIPO_DESCUENTO,
        self::TIPO_RECORDATORIO_MORA,
        self::TIPO_RECIBO_PAGO,
    ];

    protected $table = 'cobros_notificaciones';

    protected $fillable = [
        'docente_id',
        'estudiante_id',
        'tipo',
        'titulo',
        'mensaje',
        'tarifa_cobro_id',
        'descuento_cobro_id',
        'pago_cobro_id',
        'leida_at',
        'mostrada_toast_at',
    ];

    protected $casts = [
        'leida_at' => 'datetime',
        'mostrada_toast_at' => 'datetime',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    public function tarifa(): BelongsTo
    {
        return $this->belongsTo(TarifaCobro::class, 'tarifa_cobro_id');
    }

    public function descuento(): BelongsTo
    {
        return $this->belongsTo(DescuentoCobro::class, 'descuento_cobro_id');
    }

    public function pago(): BelongsTo
    {
        return $this->belongsTo(PagoCobro::class, 'pago_cobro_id');
    }
}
