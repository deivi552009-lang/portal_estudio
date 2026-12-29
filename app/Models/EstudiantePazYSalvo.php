<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EstudiantePazYSalvo extends Model
{
    protected $table = 'estudiante_paz_salvos';

    protected $fillable = [
        'numero_certificado',
        'docente_id',
        'estudiante_id',
        'periodo_id',
        'programa_id',
        'concepto',
        'estado_al_emitir',
        'total_pagado',
        'saldo_al_emitir',
        'observacion',
        'emitido_at',
    ];

    protected $casts = [
        'docente_id' => 'integer',
        'estudiante_id' => 'integer',
        'periodo_id' => 'integer',
        'programa_id' => 'integer',
        'total_pagado' => 'integer',
        'saldo_al_emitir' => 'integer',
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
