<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EstudianteReciboConsolidado extends Model
{
    protected $table = 'estudiante_recibos_consolidados';

    protected $fillable = [
        'numero_recibo',
        'docente_id',
        'estudiante_id',
        'periodo_id',
        'programa_id',
        'concepto',
        'total_facturado',
        'total_pagado',
        'saldo_pendiente',
        'cantidad_pagos',
        'detalle_pagos_json',
        'observacion',
        'emitido_at',
    ];

    protected $casts = [
        'docente_id' => 'integer',
        'estudiante_id' => 'integer',
        'periodo_id' => 'integer',
        'programa_id' => 'integer',
        'total_facturado' => 'integer',
        'total_pagado' => 'integer',
        'saldo_pendiente' => 'integer',
        'cantidad_pagos' => 'integer',
        'detalle_pagos_json' => 'array',
        'emitido_at' => 'datetime',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class, 'periodo_id');
    }

    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class, 'programa_id');
    }
}
