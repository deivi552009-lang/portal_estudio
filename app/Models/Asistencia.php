<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Asistencia extends Model
{
    /**
     * @var array<string, bool>
     */
    private static array $columnasCache = [];

    protected $fillable = [
        'grupo_id',
        'estudiante_id',
        'fecha',
        'presente',
        'observacion',
        'hora_inicio',
        'hora_fin',
        'duracion_horas',
    ];

    protected $casts = [
        'fecha' => 'date',
        'duracion_horas' => 'float',
    ];

    public static function columnasHorasDisponibles(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('asistencias')
                && Schema::hasColumn('asistencias', 'hora_inicio')
                && Schema::hasColumn('asistencias', 'hora_fin')
                && Schema::hasColumn('asistencias', 'duracion_horas');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_cols:{$connection}:{$schema}:asistencias:horas";

        if (array_key_exists($clave, self::$columnasCache)) {
            return self::$columnasCache[$clave];
        }

        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            self::$columnasCache[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('asistencias')
            && Schema::hasColumn('asistencias', 'hora_inicio')
            && Schema::hasColumn('asistencias', 'hora_fin')
            && Schema::hasColumn('asistencias', 'duracion_horas');

        Cache::put($clave, $existe, $existe ? now()->addHours(12) : now()->addSeconds(30));
        self::$columnasCache[$clave] = $existe;

        return $existe;
    }

    public static function resetCacheColumnas(): void
    {
        self::$columnasCache = [];

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');

        Cache::forget("schema_has_cols:{$connection}:{$schema}:asistencias:horas");
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }
}
