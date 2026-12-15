<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IaConsumo extends Model
{
    public const OPERACION_CHAT_SIMPLE = 'chat_simple';

    public const OPERACION_CONSULTA_HERRAMIENTAS = 'consulta_herramientas';

    public const OPERACION_GENERACION_CONTENIDO = 'generacion_contenido';

    public const OPERACION_CALIFICACION_ASISTIDA = 'calificacion_asistida';

    public const OPERACIONES = [
        self::OPERACION_CHAT_SIMPLE,
        self::OPERACION_CONSULTA_HERRAMIENTAS,
        self::OPERACION_GENERACION_CONTENIDO,
        self::OPERACION_CALIFICACION_ASISTIDA,
    ];

    public const FUENTE_PROVEEDOR_REAL = 'proveedor_real';

    public const FUENTE_ESTIMADO_LOCAL = 'estimado_local';

    public const FUENTE_NO_DISPONIBLE = 'no_disponible';

    public const FUENTES_PRECIO = [
        self::FUENTE_PROVEEDOR_REAL,
        self::FUENTE_ESTIMADO_LOCAL,
        self::FUENTE_NO_DISPONIBLE,
    ];

    public const ESTADO_EXITOSO = 'exitoso';

    public const ESTADO_FALLIDO = 'fallido';

    public const ESTADO_BLOQUEADO_LIMITE = 'bloqueado_limite';

    public const ESTADOS = [
        self::ESTADO_EXITOSO,
        self::ESTADO_FALLIDO,
        self::ESTADO_BLOQUEADO_LIMITE,
    ];

    protected $table = 'ia_consumos';

    protected $attributes = [
        'espacio_tipo' => IaConversacion::ESPACIO_PERSONAL,
        'es_fallback' => false,
        'moneda' => 'USD',
        'fuente_precio' => self::FUENTE_NO_DISPONIBLE,
        'latencia_ms' => 0,
    ];

    protected $fillable = [
        'docente_id',
        'espacio_tipo',
        'espacio_id',
        'conversacion_id',
        'mensaje_id',
        'tipo_operacion',
        'herramienta',
        'proveedor',
        'modelo',
        'es_fallback',
        'intentos_json',
        'tokens_entrada',
        'tokens_salida',
        'tokens_total',
        'costo_usd',
        'moneda',
        'fuente_precio',
        'latencia_ms',
        'estado',
        'error_codigo',
    ];

    protected $casts = [
        'docente_id' => 'integer',
        'espacio_id' => 'integer',
        'conversacion_id' => 'integer',
        'mensaje_id' => 'integer',
        'es_fallback' => 'boolean',
        'intentos_json' => 'array',
        'tokens_entrada' => 'integer',
        'tokens_salida' => 'integer',
        'tokens_total' => 'integer',
        'costo_usd' => 'decimal:6',
        'latencia_ms' => 'integer',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(IaConversacion::class, 'conversacion_id');
    }

    public function mensaje(): BelongsTo
    {
        return $this->belongsTo(IaMensaje::class, 'mensaje_id');
    }

    /**
     * Limita la consulta a consumos del docente indicado.
     */
    public function scopeDelDocente(Builder $query, Docente|int $docente): Builder
    {
        $docenteId = $docente instanceof Docente ? $docente->id : $docente;

        return $query->where($query->qualifyColumn('docente_id'), $docenteId);
    }
}
