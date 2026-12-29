<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocenteEstudiante extends Model
{
    public const ESTADO_MATRICULADO = 'matriculado';

    public const ESTADO_SIN_MATRICULA = 'sin_matricula';

    public const ESTADO_PREINSCRITO = 'preinscrito';

    public const ESTADO_EGRESADO = 'egresado';

    public const ESTADO_RETIRADO = 'retirado';

    public const ESTADOS_MATRICULA = [
        self::ESTADO_MATRICULADO,
        self::ESTADO_SIN_MATRICULA,
        self::ESTADO_PREINSCRITO,
        self::ESTADO_EGRESADO,
        self::ESTADO_RETIRADO,
    ];

    protected $table = 'docente_estudiantes';

    protected $fillable = [
        'docente_id',
        'estudiante_id',
        'estado_matricula',
        'programa_id',
        'ciclo_cursando',
        'periodo_id',
    ];

    protected $casts = [
        'docente_id' => 'integer',
        'estudiante_id' => 'integer',
        'programa_id' => 'integer',
        'ciclo_cursando' => 'integer',
        'periodo_id' => 'integer',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class, 'programa_id');
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class, 'periodo_id');
    }
}
