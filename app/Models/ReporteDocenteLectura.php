<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReporteDocenteLectura extends Model
{
    protected $table = 'reporte_docente_lecturas';

    protected $fillable = [
        'reporte_docente_id',
        'estudiante_id',
        'leido_at',
        'toast_mostrado_at',
    ];

    protected $casts = [
        'leido_at' => 'datetime',
        'toast_mostrado_at' => 'datetime',
    ];

    public function reporteDocente(): BelongsTo
    {
        return $this->belongsTo(ReporteDocente::class, 'reporte_docente_id');
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }
}
