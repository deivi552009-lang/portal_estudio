<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgramaEstudiante extends Model
{
    protected $table = 'programa_estudiantes';

    protected $fillable = [
        'docente_id',
        'programa_id',
        'estudiante_id',
        'periodo_id',
        'ciclo_cursando',
        'matriculado_at',
    ];

    protected $casts = [
        'docente_id' => 'integer',
        'programa_id' => 'integer',
        'estudiante_id' => 'integer',
        'periodo_id' => 'integer',
        'ciclo_cursando' => 'integer',
        'matriculado_at' => 'datetime',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class, 'programa_id');
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class, 'estudiante_id');
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class, 'periodo_id');
    }
}
