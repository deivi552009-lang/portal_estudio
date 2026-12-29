<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EstudianteObservacion extends Model
{
    public const TIPO_GENERAL = 'general';

    public const TIPO_ACADEMICA = 'academica';

    public const TIPO_CONVIVENCIA = 'convivencia';

    public const TIPO_FINANCIERA = 'financiera';

    public const TIPO_FELICITACION = 'felicitacion';

    public const TIPOS = [
        self::TIPO_GENERAL,
        self::TIPO_ACADEMICA,
        self::TIPO_CONVIVENCIA,
        self::TIPO_FINANCIERA,
        self::TIPO_FELICITACION,
    ];

    protected $table = 'estudiante_observaciones';

    protected $fillable = [
        'docente_id',
        'estudiante_id',
        'grupo_id',
        'tipo',
        'contenido',
    ];

    protected $casts = [
        'docente_id' => 'integer',
        'estudiante_id' => 'integer',
        'grupo_id' => 'integer',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }
}
