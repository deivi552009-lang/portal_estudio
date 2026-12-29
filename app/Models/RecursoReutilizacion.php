<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecursoReutilizacion extends Model
{
    public const TIPO_ACTIVIDAD = 'actividad';

    public const TIPO_EVALUACION_DIGITAL = 'evaluacion_digital';

    public const TIPO_GUIA_ESTUDIO = 'guia_estudio';

    protected $table = 'recurso_reutilizaciones';

    protected $fillable = [
        'docente_id',
        'recurso_tipo',
        'origen_id',
        'destino_id',
        'periodo_origen_id',
        'periodo_destino_id',
        'grupo_destino_id',
    ];

    protected $casts = [
        'docente_id' => 'integer',
        'origen_id' => 'integer',
        'destino_id' => 'integer',
        'periodo_origen_id' => 'integer',
        'periodo_destino_id' => 'integer',
        'grupo_destino_id' => 'integer',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function periodoOrigen(): BelongsTo
    {
        return $this->belongsTo(Periodo::class, 'periodo_origen_id');
    }

    public function periodoDestino(): BelongsTo
    {
        return $this->belongsTo(Periodo::class, 'periodo_destino_id');
    }

    public function grupoDestino(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'grupo_destino_id');
    }
}
