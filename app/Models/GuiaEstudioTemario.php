<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuiaEstudioTemario extends Model
{
    protected $table = 'guia_estudio_temarios';

    protected $fillable = [
        'guia_estudio_id',
        'docente_id',
        'conversacion_id',
        'resumen',
        'enfoque',
        'unidades',
        'unidades_count',
        'temas_count',
        'horas_estimadas',
        'generado_por_ia',
        'generado_at',
    ];

    protected $casts = [
        'guia_estudio_id' => 'integer',
        'docente_id' => 'integer',
        'conversacion_id' => 'integer',
        'unidades' => 'array',
        'unidades_count' => 'integer',
        'temas_count' => 'integer',
        'horas_estimadas' => 'integer',
        'generado_por_ia' => 'boolean',
        'generado_at' => 'datetime',
    ];

    public function guiaEstudio(): BelongsTo
    {
        return $this->belongsTo(GuiaEstudio::class, 'guia_estudio_id');
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class, 'docente_id');
    }

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(IaConversacion::class, 'conversacion_id');
    }
}
