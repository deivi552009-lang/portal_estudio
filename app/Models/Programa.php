<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Programa extends Model
{
    public const MODALIDAD_VIRTUAL_SINCRONICO = 'virtual_sincronico';

    public const MODALIDAD_PRESENCIAL = 'presencial';

    public const MODALIDAD_HIBRIDO = 'hibrido';

    public const MODALIDAD_VIRTUAL_ASINCRONICO = 'virtual_asincronico';

    public const MODALIDADES = [
        self::MODALIDAD_VIRTUAL_SINCRONICO,
        self::MODALIDAD_PRESENCIAL,
        self::MODALIDAD_HIBRIDO,
        self::MODALIDAD_VIRTUAL_ASINCRONICO,
    ];

    /**
     * @var array<string, string>
     */
    public const MODALIDADES_LABELS = [
        self::MODALIDAD_VIRTUAL_SINCRONICO => 'Virtual en vivo / Sincrónico',
        self::MODALIDAD_PRESENCIAL => 'Presencial',
        self::MODALIDAD_HIBRIDO => 'Híbrido / Mixto',
        self::MODALIDAD_VIRTUAL_ASINCRONICO => 'Virtual asincrónico',
    ];

    /**
     * @var array<string, string>
     */
    public const MODALIDADES_BADGE = [
        self::MODALIDAD_VIRTUAL_SINCRONICO => 'Virtual',
        self::MODALIDAD_PRESENCIAL => 'Presencial',
        self::MODALIDAD_HIBRIDO => 'Híbrido',
        self::MODALIDAD_VIRTUAL_ASINCRONICO => 'Virtual asinc.',
    ];

    protected $table = 'programas';

    protected $fillable = [
        'docente_id',
        'institucion_id',
        'periodo_id',
        'nombre',
        'cupos_maximos',
        'duracion_ciclos',
        'valor_cop',
        'modalidad',
        'descripcion',
        'activo',
    ];

    protected $casts = [
        'institucion_id' => 'integer',
        'periodo_id' => 'integer',
        'cupos_maximos' => 'integer',
        'duracion_ciclos' => 'integer',
        'valor_cop' => 'integer',
        'activo' => 'boolean',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class, 'periodo_id');
    }

    public function grupos(): HasMany
    {
        return $this->hasMany(Grupo::class, 'programa_id');
    }

    public function tarifasCobro(): HasMany
    {
        return $this->hasMany(TarifaCobro::class, 'programa_id');
    }

    public function inscripciones(): HasMany
    {
        return $this->hasMany(ProgramaEstudiante::class, 'programa_id');
    }

    public function scopeDelDocente(Builder $query, int $docenteId): Builder
    {
        return $query->where('docente_id', $docenteId);
    }

    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    public function scopeIndependientes(Builder $query): Builder
    {
        return $query->whereNull('institucion_id');
    }

    public function estaActivo(): bool
    {
        return (bool) $this->activo;
    }

    public function usaDuracionCiclos(): bool
    {
        return $this->periodo?->usaDuracionPrograma() ?? false;
    }

    public function etiquetaDuracion(): ?string
    {
        $periodo = $this->periodo;

        if ($periodo === null) {
            return null;
        }

        if ($periodo->usaDuracionPrograma()) {
            $duracion = (int) ($this->duracion_ciclos ?? 0);
            if ($duracion <= 0) {
                return null;
            }

            $unidad = $duracion === 1
                ? mb_strtolower((string) $periodo->unidadDuracionSingular(), 'UTF-8')
                : (string) $periodo->unidadDuracionPlural();

            return "{$duracion} {$unidad}";
        }

        if ($periodo->tipo_ciclo === Periodo::TIPO_CURSOS_CORTOS) {
            $partes = [];
            if ($periodo->numero_horas !== null && $periodo->numero_horas > 0) {
                $partes[] = "{$periodo->numero_horas}h";
            }
            if (in_array($periodo->tipo_horas, Periodo::TIPOS_HORAS, true)) {
                $partes[] = $periodo->tipo_horas === Periodo::HORAS_INTENSIVAS ? 'Intensivas' : 'Flexibles';
            }

            return $partes !== [] ? implode(' · ', $partes) : 'Curso Corto';
        }

        return null;
    }

    public function etiquetaModalidad(): string
    {
        return self::MODALIDADES_LABELS[(string) $this->modalidad] ?? 'Virtual en vivo / Sincrónico';
    }

    public function badgeModalidad(): string
    {
        return self::MODALIDADES_BADGE[(string) $this->modalidad] ?? 'Virtual';
    }
}
