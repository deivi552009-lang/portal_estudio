<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuiaEstudioExtracto extends Model
{
    public const ESTADO_EXTRAIDO = 'extraido';

    public const ESTADO_ESCANEADO_SIN_TEXTO = 'escaneado_sin_texto';

    public const ESTADO_NO_SOPORTADO = 'no_soportado';

    public const ESTADO_ERROR = 'error';

    public const ESTADOS = [
        self::ESTADO_EXTRAIDO,
        self::ESTADO_ESCANEADO_SIN_TEXTO,
        self::ESTADO_NO_SOPORTADO,
        self::ESTADO_ERROR,
    ];

    protected $table = 'guia_estudio_extractos';

    protected $fillable = [
        'guia_estudio_id',
        'archivo_ruta',
        'archivo_sha256',
        'archivo_tamano',
        'estado',
        'paginas_total',
        'caracteres_extraidos',
        'texto_extraido',
        'extraido_at',
    ];

    protected $casts = [
        'guia_estudio_id' => 'integer',
        'archivo_tamano' => 'integer',
        'paginas_total' => 'integer',
        'caracteres_extraidos' => 'integer',
        'extraido_at' => 'datetime',
    ];

    public function guiaEstudio(): BelongsTo
    {
        return $this->belongsTo(GuiaEstudio::class, 'guia_estudio_id');
    }
}
