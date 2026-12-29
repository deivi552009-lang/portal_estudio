<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Periodo extends Model
{
    private const ZONA_HORARIA = 'America/Bogota';

    public const TIPO_SEMESTRAL = 'semestral';

    public const TIPO_TRIMESTRAL = 'trimestral';

    public const TIPO_CUATRIMESTRAL = 'cuatrimestral';

    public const TIPO_ANUAL_MODULAR = 'anual_modular';

    public const TIPO_CURSOS_CORTOS = 'cursos_cortos';

    public const TIPOS_CICLO = [
        self::TIPO_SEMESTRAL,
        self::TIPO_TRIMESTRAL,
        self::TIPO_CUATRIMESTRAL,
        self::TIPO_ANUAL_MODULAR,
        self::TIPO_CURSOS_CORTOS,
    ];

    public const TIPOS_CON_DURACION_PROGRAMA = [
        self::TIPO_SEMESTRAL,
        self::TIPO_TRIMESTRAL,
        self::TIPO_CUATRIMESTRAL,
    ];

    public const MATRICULA_FECHAS_FIJAS = 'fechas_fijas';

    public const MATRICULA_INSCRIPCION_CONTINUA = 'inscripcion_continua';

    public const TIPOS_MATRICULA = [
        self::MATRICULA_FECHAS_FIJAS,
        self::MATRICULA_INSCRIPCION_CONTINUA,
    ];

    public const HORAS_INTENSIVAS = 'intensivas';

    public const HORAS_FLEXIBLES = 'flexibles';

    public const TIPOS_HORAS = [
        self::HORAS_INTENSIVAS,
        self::HORAS_FLEXIBLES,
    ];

    protected $table = 'periodos';

    protected $fillable = [
        'docente_id',
        'institucion_id',
        'nomenclatura',
        'tipo_ciclo',
        'nombre',
        'codigo',
        'anio',
        'numero_ciclo',
        'tipo_matricula',
        'numero_horas',
        'tipo_horas',
        'cierre_notas_fecha',
        'matricula_inicio',
        'matricula_fin',
        'tiene_matricula_extraordinaria',
        'matricula_extra_inicio',
        'matricula_extra_fin',
        'clases_inicio',
        'clases_fin',
        'activo',
        'configuracion_reglas',
    ];

    protected $casts = [
        'institucion_id' => 'integer',
        'anio' => 'integer',
        'numero_ciclo' => 'integer',
        'numero_horas' => 'integer',
        'tiene_matricula_extraordinaria' => 'boolean',
        'activo' => 'boolean',
        'cierre_notas_fecha' => 'date',
        'matricula_inicio' => 'date',
        'matricula_fin' => 'date',
        'matricula_extra_inicio' => 'date',
        'matricula_extra_fin' => 'date',
        'clases_inicio' => 'date',
        'clases_fin' => 'date',
        'configuracion_reglas' => 'array',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function tarifasCobro(): HasMany
    {
        return $this->hasMany(TarifaCobro::class, 'periodo_id');
    }

    public function grupos(): HasMany
    {
        return $this->hasMany(Grupo::class, 'periodo_id');
    }

    public function programas(): HasMany
    {
        return $this->hasMany(Programa::class, 'periodo_id');
    }

    public function actasCierre(): HasMany
    {
        return $this->hasMany(PeriodoCierreActa::class, 'periodo_id');
    }

    public function estaActivo(): bool
    {
        return (bool) $this->activo;
    }

    public function estaCerrado(): bool
    {
        return ! $this->estaActivo();
    }

    public function materiasInicializadas(): bool
    {
        $reglas = is_array($this->configuracion_reglas) ? $this->configuracion_reglas : [];

        return (bool) ($reglas['ciclo_vida']['materias_inicializadas'] ?? false);
    }

    public function notaMinimaAprobatoria(): float
    {
        $reglas = is_array($this->configuracion_reglas) ? $this->configuracion_reglas : [];
        $valor = $reglas['academico']['nota_minima_aprobatoria'] ?? 3.0;

        if (! is_numeric($valor)) {
            return 3.0;
        }

        return round(min(5.0, max(0.0, (float) $valor)), 2);
    }

    public function permiteNivelaciones(): bool
    {
        $reglas = is_array($this->configuracion_reglas) ? $this->configuracion_reglas : [];
        $academico = isset($reglas['academico']) && is_array($reglas['academico'])
            ? $reglas['academico']
            : [];

        if (array_key_exists('permitir_nivelaciones_docente', $academico)) {
            return (bool) $academico['permitir_nivelaciones_docente'];
        }

        if (array_key_exists('permitir_nivelaciones', $academico)) {
            return (bool) $academico['permitir_nivelaciones'];
        }

        return true;
    }

    public function etiquetaFiltro(): string
    {
        $base = $this->etiquetaCicloAcademico();
        $estado = $this->estaActivo()
            ? 'Activo'
            : 'Cerrado · Solo lectura';

        return "{$base} ({$estado})";
    }

    public function scopeDelDocente(Builder $query, int $docenteId): Builder
    {
        return $query->where('docente_id', $docenteId);
    }

    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    public function esModoInstitucion(): bool
    {
        return $this->institucion_id !== null;
    }

    public function esInscripcionContinua(): bool
    {
        return $this->tipo_ciclo === self::TIPO_ANUAL_MODULAR
            && $this->tipo_matricula === self::MATRICULA_INSCRIPCION_CONTINUA;
    }

    public function usaDuracionPrograma(): bool
    {
        return in_array((string) $this->tipo_ciclo, self::TIPOS_CON_DURACION_PROGRAMA, true);
    }

    public function unidadDuracionSingular(): ?string
    {
        return match ((string) $this->tipo_ciclo) {
            self::TIPO_SEMESTRAL => 'Semestre',
            self::TIPO_TRIMESTRAL => 'Trimestre',
            self::TIPO_CUATRIMESTRAL => 'Cuatrimestre',
            default => null,
        };
    }

    public function unidadDuracionPlural(): ?string
    {
        return match ((string) $this->tipo_ciclo) {
            self::TIPO_SEMESTRAL => 'semestres',
            self::TIPO_TRIMESTRAL => 'trimestres',
            self::TIPO_CUATRIMESTRAL => 'cuatrimestres',
            default => null,
        };
    }

    public function tieneMatriculaExtraordinariaConfigurada(): bool
    {
        return (bool) $this->tiene_matricula_extraordinaria
            && ($this->matricula_extra_inicio !== null || $this->matricula_extra_fin !== null);
    }

    public function fechaInicioEfectiva(): ?Carbon
    {
        $candidatas = [
            $this->matricula_inicio,
            $this->matricula_extra_inicio,
            $this->clases_inicio,
        ];

        $masTemprana = null;

        foreach ($candidatas as $fecha) {
            if (! $fecha instanceof CarbonInterface) {
                continue;
            }

            $normalizada = Carbon::parse($fecha->toDateString(), self::ZONA_HORARIA)->startOfDay();

            if ($masTemprana === null || $normalizada->lessThan($masTemprana)) {
                $masTemprana = $normalizada;
            }
        }

        return $masTemprana;
    }

    public function esVigenteEn(?CarbonInterface $hoy = null): bool
    {
        if (! (bool) $this->activo) {
            return false;
        }

        $inicio = $this->fechaInicioEfectiva();

        if ($inicio === null) {
            return false;
        }

        $hoyDia = $hoy !== null
            ? Carbon::instance($hoy)->setTimezone(self::ZONA_HORARIA)->startOfDay()
            : Carbon::now(self::ZONA_HORARIA)->startOfDay();

        return $inicio->lessThanOrEqualTo($hoyDia);
    }

    public function etiquetaTipoVisual(): string
    {
        return match ($this->tipo_ciclo) {
            self::TIPO_SEMESTRAL => 'Semestral',
            self::TIPO_TRIMESTRAL => 'Trimestral',
            self::TIPO_CUATRIMESTRAL => 'Cuatrimestral',
            self::TIPO_ANUAL_MODULAR => 'Anual / Modular',
            self::TIPO_CURSOS_CORTOS => $this->etiquetaCursoCorto(),
            default => ucfirst(str_replace('_', ' ', (string) $this->tipo_ciclo)),
        };
    }

    public function etiquetaCicloAcademico(): string
    {
        $nombreBase = trim((string) $this->nombre);
        if ($nombreBase === '') {
            $nombreBase = 'Período';
        }

        if ($this->tipo_ciclo === self::TIPO_CURSOS_CORTOS) {
            $partesExtra = [];

            if ($this->numero_horas !== null && $this->numero_horas > 0) {
                $horasTexto = "{$this->numero_horas}h";
                if (stripos($nombreBase, $horasTexto) === false) {
                    $partesExtra[] = $horasTexto;
                }
            }

            if (in_array($this->tipo_horas, self::TIPOS_HORAS, true)) {
                $tipoLabel = $this->tipo_horas === self::HORAS_INTENSIVAS ? 'Intensivo' : 'Flexible';
                if (stripos($nombreBase, $tipoLabel) === false) {
                    $partesExtra[] = $tipoLabel;
                }
            }

            if ($partesExtra === []) {
                return $nombreBase;
            }

            $yaTieneHoras = $this->numero_horas !== null
                && $this->numero_horas > 0
                && stripos($nombreBase, "{$this->numero_horas}h") !== false;

            return $yaTieneHoras
                ? $nombreBase.' '.implode(' ', $partesExtra)
                : $nombreBase.' - '.implode(' ', $partesExtra);
        }

        $anioTexto = $this->anio > 0 ? (string) $this->anio : '';

        if ($anioTexto !== '' && ! str_contains($nombreBase, $anioTexto)) {
            return "{$nombreBase} · {$anioTexto}";
        }

        return $nombreBase;
    }

    public function etiquetaParaCobro(): string
    {
        $nombreBase = trim((string) $this->nombre);
        if ($nombreBase === '') {
            $nombreBase = 'Período';
        }

        $anioTexto = $this->anio > 0 ? (string) $this->anio : '';

        if ($this->tipo_ciclo === self::TIPO_CURSOS_CORTOS) {
            if ($this->numero_horas !== null && $this->numero_horas > 0 && in_array($this->tipo_horas, self::TIPOS_HORAS, true)) {
                $tipoLabel = $this->tipo_horas === self::HORAS_INTENSIVAS ? 'Intensivas' : 'Flexibles';
                $horasTexto = "{$this->numero_horas}h";
                $etiqueta = stripos($nombreBase, $horasTexto) !== false
                    ? $nombreBase
                    : "{$nombreBase} - {$horasTexto}";
                $etiqueta = stripos($etiqueta, $tipoLabel) !== false
                    ? $etiqueta
                    : "{$etiqueta} {$tipoLabel}";

                if ($anioTexto !== '' && ! str_contains($etiqueta, $anioTexto)) {
                    $etiqueta .= " · {$anioTexto}";
                }

                return $etiqueta;
            }

            if ($anioTexto !== '' && ! str_contains($nombreBase, $anioTexto)) {
                return "{$nombreBase} · {$anioTexto}";
            }

            return $nombreBase;
        }

        if ($anioTexto !== '' && ! str_contains($nombreBase, $anioTexto)) {
            return "{$nombreBase} · {$anioTexto}";
        }

        return $nombreBase;
    }

    private function etiquetaCursoCorto(): string
    {
        if ($this->numero_horas !== null && $this->numero_horas > 0 && in_array($this->tipo_horas, self::TIPOS_HORAS, true)) {
            $tipo = $this->tipo_horas === self::HORAS_INTENSIVAS ? 'Intensivas' : 'Flexibles';

            return "Curso Corto - {$this->numero_horas}h {$tipo}";
        }

        return 'Curso Corto';
    }
}
