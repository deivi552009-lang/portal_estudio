<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Estudiante extends Model
{
    protected $fillable = [
        'user_id',
        'telefono',
        'carrera',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function grupos(): BelongsToMany
    {
        return $this->belongsToMany(
            Grupo::class,
            'grupo_estudiante'
        );
    }

    public function calificaciones(): HasMany
    {
        return $this->hasMany(Calificacion::class);
    }

    public function actividadRespuestas(): HasMany
    {
        return $this->hasMany(ActividadRespuesta::class);
    }

    public function intentosEvaluacionDigital(): HasMany
    {
        return $this->hasMany(EvaluacionDigitalIntento::class);
    }

    public function monitoreoLogs(): HasMany
    {
        return $this->hasMany(
            EvaluacionDigitalMonitoreoLog::class,
            'estudiante_id'
        );
    }

    public function guiasEstudio(): BelongsToMany
    {
        return $this->belongsToMany(
            GuiaEstudio::class,
            'guia_estudio_estudiante',
            'estudiante_id',
            'guia_estudio_id'
        )->withTimestamps();
    }

    public function reportesEstudiantes(): HasMany
    {
        return $this->hasMany(ReporteEstudiante::class);
    }

    public function reportesDocentesRecibidos(): HasMany
    {
        return $this->hasMany(ReporteDocente::class, 'estudiante_id');
    }

    public function lecturasReportesDocentes(): HasMany
    {
        return $this->hasMany(ReporteDocenteLectura::class, 'estudiante_id');
    }

    public function cobrosEstudiantes(): HasMany
    {
        return $this->hasMany(CobroEstudiante::class);
    }

    public function pagosCobro(): HasMany
    {
        return $this->hasMany(PagoCobro::class);
    }

    public function notificacionesCobro(): HasMany
    {
        return $this->hasMany(CobroNotificacion::class);
    }

    public function inscripcionesProgramas(): HasMany
    {
        return $this->hasMany(ProgramaEstudiante::class, 'estudiante_id');
    }

    /**
     * Calcula la nota final del estudiante acotada estrictamente al grupo indicado.
     */
    public function notaFinal(?int $grupoId = null): float
    {
        $query = $this->calificaciones()->with('evaluacion');

        if ($grupoId !== null) {
            $query->whereHas('evaluacion', function ($evaluacionQuery) use ($grupoId): void {
                $evaluacionQuery
                    ->where('grupo_id', $grupoId)
                    ->whereNotNull('porcentaje');
            });
        }

        $total = $query
            ->get()
            ->sum(function ($calificacion): float {
                if (
                    ! $calificacion->evaluacion
                    || $calificacion->nota === null
                    || $calificacion->evaluacion->porcentaje === null
                ) {
                    return 0.0;
                }

                return (float) $calificacion->nota
                    * ((float) $calificacion->evaluacion->porcentaje / 100);
            });

        return round((float) $total, 2);
    }
}
