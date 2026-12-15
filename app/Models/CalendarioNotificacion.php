<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class CalendarioNotificacion extends Model
{
    public const ORIGEN_EVENTO = 'evento';

    public const ORIGEN_TALLER = 'taller';

    public const ORIGEN_EVALUACION_DIGITAL = 'evaluacion_digital';

    public const ORIGEN_EVALUACION = 'evaluacion';

    public const ORIGEN_EVENTO_CREADO = 'evento_creado';

    public const ORIGENES = [
        self::ORIGEN_EVENTO,
        self::ORIGEN_TALLER,
        self::ORIGEN_EVALUACION_DIGITAL,
        self::ORIGEN_EVALUACION,
    ];

    protected $table = 'calendario_notificaciones';

    protected $fillable = [
        'user_id',
        'origen_tipo',
        'origen_id',
        'fecha_evento',
        'hora_evento',
        'titulo',
        'mensaje',
        'meta',
        'leida_at',
        'mostrada_toast_at',
    ];

    protected $casts = [
        'fecha_evento' => 'date',
        'meta' => 'array',
        'leida_at' => 'datetime',
        'mostrada_toast_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeNoLeidas(Builder $query): Builder
    {
        return $query->whereNull('leida_at');
    }

    public function scopeDelDia(Builder $query, CarbonInterface|string|null $fecha = null): Builder
    {
        $fechaStr = match (true) {
            $fecha instanceof CarbonInterface => $fecha->copy()->setTimezone('America/Bogota')->toDateString(),
            is_string($fecha) && trim($fecha) !== '' => Carbon::parse(trim($fecha), 'America/Bogota')->toDateString(),
            default => Carbon::now('America/Bogota')->toDateString(),
        };

        return $query->whereDate('fecha_evento', $fechaStr);
    }
}
