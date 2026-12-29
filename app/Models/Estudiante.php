<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Estudiante extends Model
{
    /**
     * @var array<string, bool>
     */
    private static array $columnaDisponibleCache = [];

    protected $fillable = [
        'user_id',
        'telefono',
        'carrera',
        'tipo_documento',
        'documento_identidad',
        'celular',
        'datos_perfil',
    ];

    protected $casts = [
        'datos_perfil' => 'array',
    ];

    public static function columnaDatosPerfilDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('estudiantes')
                && Schema::hasColumn('estudiantes', 'datos_perfil');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_col:{$connection}:{$schema}:estudiantes:datos_perfil";

        if (array_key_exists($clave, self::$columnaDisponibleCache)) {
            return self::$columnaDisponibleCache[$clave];
        }

        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            self::$columnaDisponibleCache[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('estudiantes')
            && Schema::hasColumn('estudiantes', 'datos_perfil');

        Cache::put($clave, $existe, $existe ? now()->addHours(12) : now()->addSeconds(30));
        self::$columnaDisponibleCache[$clave] = $existe;

        return $existe;
    }

    public static function columnasIdentidadDisponibles(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('estudiantes')
                && Schema::hasColumn('estudiantes', 'tipo_documento')
                && Schema::hasColumn('estudiantes', 'documento_identidad')
                && Schema::hasColumn('estudiantes', 'celular');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_cols:{$connection}:{$schema}:estudiantes:identidad";

        if (array_key_exists($clave, self::$columnaDisponibleCache)) {
            return self::$columnaDisponibleCache[$clave];
        }

        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            self::$columnaDisponibleCache[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('estudiantes')
            && Schema::hasColumn('estudiantes', 'tipo_documento')
            && Schema::hasColumn('estudiantes', 'documento_identidad')
            && Schema::hasColumn('estudiantes', 'celular');

        Cache::put($clave, $existe, $existe ? now()->addHours(12) : now()->addSeconds(30));
        self::$columnaDisponibleCache[$clave] = $existe;

        return $existe;
    }

    public static function resetCacheColumnas(): void
    {
        self::$columnaDisponibleCache = [];

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');

        Cache::forget("schema_has_cols:{$connection}:{$schema}:estudiantes:identidad");
        Cache::forget("schema_has_col:{$connection}:{$schema}:estudiantes:datos_perfil");
    }

    public function celularEfectivo(): ?string
    {
        $celular = trim((string) ($this->getAttribute('celular') ?? ''));
        if ($celular !== '') {
            return $celular;
        }

        $telefono = trim((string) ($this->getAttribute('telefono') ?? ''));

        return $telefono !== '' ? $telefono : null;
    }

    public function documentoFormateado(): ?string
    {
        $numero = trim((string) ($this->getAttribute('documento_identidad') ?? ''));
        if ($numero === '') {
            return null;
        }

        $tipo = strtoupper(trim((string) ($this->getAttribute('tipo_documento') ?? '')));

        return $tipo !== '' ? "{$tipo} {$numero}" : $numero;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function grupos(): BelongsToMany
    {
        return $this->belongsToMany(
            Grupo::class,
            'grupo_estudiante'
        );
    }

    public function calificaciones(): HasMany
    {
        return $this->hasMany(Calificacion::class);
    }

    public function actividadRespuestas(): HasMany
    {
        return $this->hasMany(ActividadRespuesta::class);
    }

    public function intentosEvaluacionDigital(): HasMany
    {
        return $this->hasMany(EvaluacionDigitalIntento::class);
    }

    public function monitoreoLogs(): HasMany
    {
        return $this->hasMany(
            EvaluacionDigitalMonitoreoLog::class,
            'estudiante_id'
        );
    }

    public function guiasEstudio(): BelongsToMany
    {
        return $this->belongsToMany(
            GuiaEstudio::class,
            'guia_estudio_estudiante',
            'estudiante_id',
            'guia_estudio_id'
        )->withTimestamps();
    }

    public function reportesEstudiantes(): HasMany
    {
        return $this->hasMany(ReporteEstudiante::class);
    }

    public function reportesDocentesRecibidos(): HasMany
    {
        return $this->hasMany(ReporteDocente::class, 'estudiante_id');
    }

    public function lecturasReportesDocentes(): HasMany
    {
        return $this->hasMany(ReporteDocenteLectura::class, 'estudiante_id');
    }

    public function cobrosEstudiantes(): HasMany
    {
        return $this->hasMany(CobroEstudiante::class);
    }

    public function pagosCobro(): HasMany
    {
        return $this->hasMany(PagoCobro::class);
    }

    public function notificacionesCobro(): HasMany
    {
        return $this->hasMany(CobroNotificacion::class);
    }

    public function inscripcionesProgramas(): HasMany
    {
        return $this->hasMany(ProgramaEstudiante::class, 'estudiante_id');
    }

    public function vinculosDocentes(): HasMany
    {
        return $this->hasMany(DocenteEstudiante::class, 'estudiante_id');
    }

    public function observacionesDocentes(): HasMany
    {
        return $this->hasMany(EstudianteObservacion::class, 'estudiante_id');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(EstudianteDocumento::class, 'estudiante_id');
    }

    public function pazYSalvos(): HasMany
    {
        return $this->hasMany(EstudiantePazYSalvo::class, 'estudiante_id');
    }

    public function recibosConsolidados(): HasMany
    {
        return $this->hasMany(EstudianteReciboConsolidado::class, 'estudiante_id');
    }

    /**
     * Calcula la nota final del estudiante acotada estrictamente al grupo indicado.
     */
    public function notaFinal(?int $grupoId = null): float
    {
        $query = $this->calificaciones()->with('evaluacion');

        if ($grupoId !== null) {
            $query->whereHas('evaluacion', function ($evaluacionQuery) use ($grupoId): void {
                $evaluacionQuery
                    ->where('grupo_id', $grupoId)
                    ->whereNotNull('porcentaje');
            });
        }

        $total = $query
            ->get()
            ->sum(function ($calificacion): float {
                if (
                    ! $calificacion->evaluacion
                    || $calificacion->nota === null
                    || $calificacion->evaluacion->porcentaje === null
                ) {
                    return 0.0;
                }

                return (float) $calificacion->nota
                    * ((float) $calificacion->evaluacion->porcentaje / 100);
            });

        return round((float) $total, 2);
    }
}
