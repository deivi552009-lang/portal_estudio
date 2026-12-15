<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Docente extends Model
{
    protected $fillable = [
        'user_id',
        'telefono',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function grupos(): HasMany
    {
        return $this->hasMany(Grupo::class);
    }

    public function guiasEstudio(): HasMany
    {
        return $this->hasMany(GuiaEstudio::class);
    }

    public function calendarioEventos(): HasMany
    {
        return $this->hasMany(CalendarioEvento::class);
    }

    public function iaConversaciones(): HasMany
    {
        return $this->hasMany(IaConversacion::class);
    }

    public function iaAccionesPendientes(): HasMany
    {
        return $this->hasMany(IaAccionPendiente::class);
    }

    public function iaConsumos(): HasMany
    {
        return $this->hasMany(IaConsumo::class);
    }

    public function iaBorradoresTalleres(): HasMany
    {
        return $this->hasMany(IaBorradorTaller::class);
    }

    public function guiaEstudioTemarios(): HasMany
    {
        return $this->hasMany(GuiaEstudioTemario::class);
    }
}
