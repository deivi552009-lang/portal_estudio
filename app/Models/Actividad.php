<?php

namespace App\Models;

use App\Services\ActividadesService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Actividad extends Model
{
    protected $table = 'actividades';

    protected $fillable = [
        'grupo_id',
        'tipo',
        'titulo',
        'descripcion',
        'fecha_limite',
        'hora_limite',
        'archivo',
        'mensaje_docente',
        'es_individual',
    ];

    protected $casts = [
        'fecha_limite' => 'date',
        'es_individual' => 'boolean',
    ];

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }

    public function respuestas(): HasMany
    {
        return $this->hasMany(ActividadRespuesta::class);
    }

    public function evaluacion(): HasOne
    {
        return $this->hasOne(Evaluacion::class);
    }

    public function estudiantes(): BelongsToMany
    {
        return $this->belongsToMany(
            Estudiante::class,
            'actividad_estudiante',
            'actividad_id',
            'estudiante_id'
        )->withTimestamps();
    }

    public function scopeVisiblesParaEstudiante(Builder $query, int $estudianteId): Builder
    {
        if (! ActividadesService::columnasIndividualesDisponibles()) {
            return $query;
        }

        return $query->where(function (Builder $sub) use ($estudianteId): void {
            $sub->where($sub->qualifyColumn('es_individual'), false)
                ->orWhereNull($sub->qualifyColumn('es_individual'))
                ->orWhereHas('estudiantes', function (Builder $estQuery) use ($estudianteId): void {
                    $estQuery->where('estudiantes.id', $estudianteId);
                });
        });
    }
}
