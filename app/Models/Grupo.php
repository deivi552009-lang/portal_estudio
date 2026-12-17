<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Grupo extends Model
{
    protected $fillable = [
        'materia_id',
        'docente_id',
        'semestre',
        'anio',
        'fecha_creacion',
        'hora_inicio',
        'hora_fin',
        'jornada',
        'dia_clase',
    ];

    protected $casts = [
        'fecha_creacion' => 'date',
        'semestre' => 'integer',
        'anio' => 'integer',
    ];

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function estudiantes(): BelongsToMany
    {
        return $this->belongsToMany(
            Estudiante::class,
            'grupo_estudiante'
        );
    }

    public function evaluaciones(): HasMany
    {
        return $this->hasMany(Evaluacion::class);
    }

    public function asistencias(): HasMany
    {
        return $this->hasMany(Asistencia::class);
    }

    public function actividades(): HasMany
    {
        return $this->hasMany(Actividad::class);
    }

    public function evaluacionesDigitales(): HasMany
    {
        return $this->hasMany(EvaluacionDigital::class);
    }

    public function guiasEstudio(): HasMany
    {
        return $this->hasMany(GuiaEstudio::class);
    }

    public function reportesEstudiantes(): HasMany
    {
        return $this->hasMany(ReporteEstudiante::class);
    }

    public function reportesDocentes(): HasMany
    {
        return $this->hasMany(ReporteDocente::class);
    }

    public function calendarioEventos(): BelongsToMany
    {
        return $this->belongsToMany(
            CalendarioEvento::class,
            'calendario_evento_grupo',
            'grupo_id',
            'calendario_evento_id'
        )->withTimestamps();
    }
}
