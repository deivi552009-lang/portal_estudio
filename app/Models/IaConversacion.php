<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IaConversacion extends Model
{
    public const ESPACIO_PERSONAL = 'personal';

    public const ESPACIO_INSTITUCIONAL = 'institucional';

    public const ESPACIOS = [
        self::ESPACIO_PERSONAL,
        self::ESPACIO_INSTITUCIONAL,
    ];

    protected $table = 'ia_conversaciones';

    protected $attributes = [
        'espacio_tipo' => self::ESPACIO_PERSONAL,
        'titulo' => 'Nueva conversación',
        'mensajes_count' => 0,
    ];

    protected $fillable = [
        'docente_id',
        'espacio_tipo',
        'espacio_id',
        'titulo',
        'grupo_contexto_id',
        'resumen_contexto',
        'mensajes_count',
        'ultima_interaccion_at',
        'archivada_at',
    ];

    protected $casts = [
        'docente_id' => 'integer',
        'espacio_id' => 'integer',
        'grupo_contexto_id' => 'integer',
        'mensajes_count' => 'integer',
        'ultima_interaccion_at' => 'datetime',
        'archivada_at' => 'datetime',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function grupoContexto(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'grupo_contexto_id');
    }

    public function mensajes(): HasMany
    {
        return $this->hasMany(IaMensaje::class, 'conversacion_id');
    }

    public function accionesPendientes(): HasMany
    {
        return $this->hasMany(IaAccionPendiente::class, 'conversacion_id');
    }

    public function consumos(): HasMany
    {
        return $this->hasMany(IaConsumo::class, 'conversacion_id');
    }

    /**
     * Limita la consulta a conversaciones del docente indicado.
     */
    public function scopeDelDocente(Builder $query, Docente|int $docente): Builder
    {
        $docenteId = $docente instanceof Docente ? $docente->id : $docente;

        return $query->where($query->qualifyColumn('docente_id'), $docenteId);
    }

    /**
     * Limita la consulta a conversaciones activas (no archivadas).
     */
    public function scopeActivas(Builder $query): Builder
    {
        return $query->whereNull($query->qualifyColumn('archivada_at'));
    }

    /**
     * Limita la consulta a conversaciones archivadas.
     */
    public function scopeArchivadas(Builder $query): Builder
    {
        return $query->whereNotNull($query->qualifyColumn('archivada_at'));
    }

    /**
     * Indica si la conversación fue archivada.
     */
    public function estaArchivada(): bool
    {
        return $this->archivada_at !== null;
    }
}
