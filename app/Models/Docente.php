<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Docente extends Model
{
    protected $fillable = [
        'user_id',
        'telefono',
        'area',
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

    public function configuracionInasistencia(): HasOne
    {
        return $this->hasOne(ConfiguracionInasistencia::class);
    }

    public function reportesEstudiantes(): HasMany
    {
        return $this->hasMany(ReporteEstudiante::class);
    }

    public function reportesDocentes(): HasMany
    {
        return $this->hasMany(ReporteDocente::class);
    }

    public function configuracionCobro(): HasOne
    {
        return $this->hasOne(ConfiguracionCobro::class);
    }

    public function tarifasCobro(): HasMany
    {
        return $this->hasMany(TarifaCobro::class);
    }

    public function descuentosCobro(): HasMany
    {
        return $this->hasMany(DescuentoCobro::class);
    }

    public function cobrosEstudiantes(): HasMany
    {
        return $this->hasMany(CobroEstudiante::class);
    }

    public function pagosCobro(): HasMany
    {
        return $this->hasMany(PagoCobro::class);
    }

    public function periodos(): HasMany
    {
        return $this->hasMany(Periodo::class);
    }

    public function programas(): HasMany
    {
        return $this->hasMany(Programa::class);
    }

    public function docenteEstudiantes(): HasMany
    {
        return $this->hasMany(DocenteEstudiante::class);
    }

    public function observacionesEstudiantes(): HasMany
    {
        return $this->hasMany(EstudianteObservacion::class);
    }

    public function documentosEstudiantes(): HasMany
    {
        return $this->hasMany(EstudianteDocumento::class);
    }

    public function pazYSalvosEstudiantes(): HasMany
    {
        return $this->hasMany(EstudiantePazYSalvo::class);
    }

    public function recibosConsolidadosEstudiantes(): HasMany
    {
        return $this->hasMany(EstudianteReciboConsolidado::class);
    }

    public function areaFormateada(): ?string
    {
        $area = trim((string) ($this->getAttribute('area') ?? ''));

        return $area !== '' ? $area : null;
    }

    public function etiquetaConArea(): string
    {
        $nombre = trim((string) ($this->user?->name ?? ''));
        $nombreTexto = $nombre !== '' ? $nombre : 'Docente';
        $area = $this->areaFormateada();

        return $area !== null
            ? $nombreTexto.' ('.$area.')'
            : $nombreTexto;
    }
}
