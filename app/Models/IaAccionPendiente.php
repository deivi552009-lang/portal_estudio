<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IaAccionPendiente extends Model
{
    public const TIPO_LECTURA = 'lectura';

    public const TIPO_ESCRITURA = 'escritura';

    public const TIPOS = [
        self::TIPO_LECTURA,
        self::TIPO_ESCRITURA,
    ];

    public const ESTADO_PENDIENTE_CONFIRMACION = 'pendiente_confirmacion';

    public const ESTADO_EJECUTADA = 'ejecutada';

    public const ESTADO_RECHAZADA = 'rechazada';

    public const ESTADO_FALLIDA = 'fallida';

    public const ESTADO_EXPIRADA = 'expirada';

    public const ESTADOS = [
        self::ESTADO_PENDIENTE_CONFIRMACION,
        self::ESTADO_EJECUTADA,
        self::ESTADO_RECHAZADA,
        self::ESTADO_FALLIDA,
        self::ESTADO_EXPIRADA,
    ];

    protected $table = 'ia_acciones_pendientes';

    protected $fillable = [
        'conversacion_id',
        'mensaje_id',
        'docente_id',
        'herramienta',
        'tipo',
        'idempotency_key',
        'estado',
        'resumen_docente',
        'parametros_validados',
        'resultado_resumen',
        'confirmada_por_user_id',
        'confirmada_at',
        'ejecutada_at',
        'expira_at',
        'error_codigo',
    ];

    protected $casts = [
        'conversacion_id' => 'integer',
        'mensaje_id' => 'integer',
        'docente_id' => 'integer',
        'resumen_docente' => 'array',
        'parametros_validados' => 'array',
        'resultado_resumen' => 'array',
        'confirmada_por_user_id' => 'integer',
        'confirmada_at' => 'datetime',
        'ejecutada_at' => 'datetime',
        'expira_at' => 'datetime',
    ];

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(IaConversacion::class, 'conversacion_id');
    }

    public function mensaje(): BelongsTo
    {
        return $this->belongsTo(IaMensaje::class, 'mensaje_id');
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function confirmadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmada_por_user_id');
    }

    /**
     * Limita la consulta a acciones del docente indicado.
     */
    public function scopeDelDocente(Builder $query, Docente|int $docente): Builder
    {
        $docenteId = $docente instanceof Docente ? $docente->id : $docente;

        return $query->where($query->qualifyColumn('docente_id'), $docenteId);
    }

    /**
     * Limita la consulta a acciones pendientes de confirmación.
     */
    public function scopePendientes(Builder $query): Builder
    {
        return $query->where(
            $query->qualifyColumn('estado'),
            self::ESTADO_PENDIENTE_CONFIRMACION
        );
    }
}
