<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PeriodoCierreActa extends Model
{
    protected $table = 'periodo_cierre_actas';

    protected $fillable = [
        'periodo_id',
        'grupo_id',
        'estudiante_id',
        'docente_id',
        'evaluaciones_snapshot',
        'nota_definitiva_original',
        'nota_minima_aprobatoria',
        'aprobado_original',
        'nota_nivelacion',
        'observacion_nivelacion',
        'nivelacion_registrada_at',
        'nota_final_efectiva',
        'aprobado_final',
        'cerrado_at',
    ];

    protected $casts = [
        'periodo_id' => 'integer',
        'grupo_id' => 'integer',
        'estudiante_id' => 'integer',
        'docente_id' => 'integer',
        'evaluaciones_snapshot' => 'array',
        'nota_definitiva_original' => 'float',
        'nota_minima_aprobatoria' => 'float',
        'aprobado_original' => 'boolean',
        'nota_nivelacion' => 'float',
        'nivelacion_registrada_at' => 'datetime',
        'nota_final_efectiva' => 'float',
        'aprobado_final' => 'boolean',
        'cerrado_at' => 'datetime',
    ];

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class, 'periodo_id');
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'grupo_id');
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class, 'estudiante_id');
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class, 'docente_id');
    }
}
