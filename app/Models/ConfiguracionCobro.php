<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConfiguracionCobro extends Model
{
    protected $table = 'configuracion_cobros';

    protected $fillable = [
        'docente_id',
        'modulo_activo',
        'dia_cobro_mensual',
        'interes_mora_porcentaje',
        'dias_gracia_mora',
    ];

    protected $casts = [
        'modulo_activo' => 'boolean',
        'dia_cobro_mensual' => 'integer',
        'interes_mora_porcentaje' => 'decimal:2',
        'dias_gracia_mora' => 'integer',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }
}
