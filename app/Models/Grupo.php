<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Grupo extends Model
{
    public const ESTADO_ACTIVO = 'activo';

    public const ESTADO_CERRADO = 'cerrado';

    /**
     * @var array<string, bool>
     */
    private static array $columnaDisponibleCache = [];

    protected $fillable = [
        'materia_id',
        'docente_id',
        'periodo_id',
        'programa_id',
        'semestre',
        'anio',
        'fecha_creacion',
        'hora_inicio',
        'hora_fin',
        'jornada',
        'dia_clase',
        'aula',
        'estado',
        'cerrado_at',
    ];

    protected $casts = [
        'periodo_id' => 'integer',
        'programa_id' => 'integer',
        'fecha_creacion' => 'date',
        'semestre' => 'integer',
        'anio' => 'integer',
        'cerrado_at' => 'datetime',
    ];

    public static function columnaPeriodoDisponible(): bool
    {
        return self::verificarColumnaDisponible('periodo_id');
    }

    public static function columnaAulaDisponible(): bool
    {
        return self::verificarColumnaDisponible('aula');
    }

    public static function columnaEstadoDisponible(): bool
    {
        return self::verificarColumnaDisponible('estado');
    }

    public static function columnaProgramaDisponible(): bool
    {
        return self::verificarColumnaDisponible('programa_id');
    }

    public static function resetCacheColumnas(): void
    {
        self::$columnaDisponibleCache = [];

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');

        Cache::forget("schema_has_col:{$connection}:{$schema}:grupos:periodo_id");
        Cache::forget("schema_has_col:{$connection}:{$schema}:grupos:programa_id");
        Cache::forget("schema_has_col:{$connection}:{$schema}:grupos:aula");
        Cache::forget("schema_has_col:{$connection}:{$schema}:grupos:estado");
    }

    private static function verificarColumnaDisponible(string $columna): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('grupos') && Schema::hasColumn('grupos', $columna);
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_col:{$connection}:{$schema}:grupos:{$columna}";

        if (array_key_exists($clave, self::$columnaDisponibleCache)) {
            return self::$columnaDisponibleCache[$clave];
        }

        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            self::$columnaDisponibleCache[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('grupos') && Schema::hasColumn('grupos', $columna);
        Cache::put($clave, $existe, $existe ? now()->addHours(12) : now()->addSeconds(30));
        self::$columnaDisponibleCache[$clave] = $existe;

        return $existe;
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class, 'periodo_id');
    }

    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class, 'programa_id');
    }

    public function actasCierre(): HasMany
    {
        return $this->hasMany(PeriodoCierreActa::class, 'grupo_id');
    }

    public function scopeDelPeriodo(Builder $query, ?int $periodoId): Builder
    {
        if ($periodoId === null || ! self::columnaPeriodoDisponible()) {
            return $query;
        }

        return $query->where('periodo_id', $periodoId);
    }

    public function esEditable(): bool
    {
        if (self::columnaEstadoDisponible() && (string) ($this->estado ?? self::ESTADO_ACTIVO) === self::ESTADO_CERRADO) {
            return false;
        }

        if (self::columnaPeriodoDisponible() && $this->periodo_id !== null) {
            $periodo = $this->relationLoaded('periodo') ? $this->getRelation('periodo') : $this->periodo;

            if ($periodo instanceof Periodo) {
                return $periodo->estaActivo();
            }
        }

        return true;
    }

    public function estaCerrado(): bool
    {
        return ! $this->esEditable();
    }

    public function estaPendienteConfiguracionHorario(): bool
    {
        return $this->jornada === null
            && $this->dia_clase === null
            && $this->hora_inicio === null
            && $this->hora_fin === null;
    }

    public function permiteNivelaciones(): bool
    {
        if (! $this->estaCerrado() || ! self::columnaPeriodoDisponible() || $this->periodo_id === null) {
            return false;
        }

        $periodo = $this->relationLoaded('periodo') ? $this->getRelation('periodo') : $this->periodo;

        return $periodo instanceof Periodo && $periodo->permiteNivelaciones();
    }

    public function etiquetaCiclo(): string
    {
        if (self::columnaPeriodoDisponible() && $this->periodo_id !== null) {
            $periodo = $this->relationLoaded('periodo') ? $this->getRelation('periodo') : $this->periodo;

            if ($periodo instanceof Periodo) {
                return $periodo->etiquetaCicloAcademico();
            }
        }

        return "Semestre {$this->semestre} · {$this->anio}";
    }

    public function estudiantes(): BelongsToMany
    {
        return $this->belongsToMany(
            Estudiante::class,
            'grupo_estudiante'
        );
    }

    public function evaluaciones(): HasMany
    {
        return $this->hasMany(Evaluacion::class);
    }

    public function asistencias(): HasMany
    {
        return $this->hasMany(Asistencia::class);
    }

    public function actividades(): HasMany
    {
        return $this->hasMany(Actividad::class);
    }

    public function evaluacionesDigitales(): HasMany
    {
        return $this->hasMany(EvaluacionDigital::class);
    }

    public function guiasEstudio(): HasMany
    {
        return $this->hasMany(GuiaEstudio::class);
    }

    public function reportesEstudiantes(): HasMany
    {
        return $this->hasMany(ReporteEstudiante::class);
    }

    public function reportesDocentes(): HasMany
    {
        return $this->hasMany(ReporteDocente::class);
    }

    public function calendarioEventos(): BelongsToMany
    {
        return $this->belongsToMany(
            CalendarioEvento::class,
            'calendario_evento_grupo',
            'grupo_id',
            'calendario_evento_id'
        )->withTimestamps();
    }
}
