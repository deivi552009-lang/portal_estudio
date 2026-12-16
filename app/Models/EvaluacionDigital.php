<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class EvaluacionDigital extends Model
{
    public const TIPO_QUIZ = 'quiz';

    public const TIPO_PARCIAL = 'parcial';

    public const PARCIALES = ['P1', 'P2', 'P3', 'P4'];

    public const MODALIDAD_PREGUNTAS = 'preguntas';

    public const MODALIDAD_ARCHIVO = 'archivo';

    public const MODALIDAD_MIXTA = 'mixta';

    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_PUBLICADA = 'publicada';

    protected $table = 'evaluaciones_digitales';

    protected $fillable = [
        'grupo_id',
        'evaluacion_id',
        'tipo',
        'parcial',
        'porcentaje',
        'titulo',
        'modalidad',
        'fecha',
        'hora_inicio',
        'hora_fin',
        'archivo',
        'estado',
        'publicada_at',
        'generada_por_ia',
        'imagenes_adjuntas',
    ];

    protected $casts = [
        'fecha' => 'date',
        'publicada_at' => 'datetime',
        'generada_por_ia' => 'boolean',
        'imagenes_adjuntas' => 'array',
    ];

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }

    public function evaluacion(): BelongsTo
    {
        return $this->belongsTo(Evaluacion::class);
    }

    public function preguntas(): HasMany
    {
        return $this->hasMany(EvaluacionDigitalPregunta::class)
            ->orderBy('orden');
    }

    public function intentos(): HasMany
    {
        return $this->hasMany(EvaluacionDigitalIntento::class);
    }

    public function monitoreoLogs(): HasMany
    {
        return $this->hasMany(
            EvaluacionDigitalMonitoreoLog::class,
            'evaluacion_digital_id'
        );
    }

    /**
     * Devuelve la lista normalizada y sanitizada de imágenes adjuntas persistidas en la evaluación.
     *
     * @return array<int, array{nombre: string, clave: string, ruta: string, mime: string, nombre_original: string, tamano_bytes: int}>
     */
    public function imagenesAdjuntasLista(): array
    {
        if (! is_array($this->imagenes_adjuntas)) {
            return [];
        }

        $lista = [];
        $nombresVistos = [];

        foreach ($this->imagenes_adjuntas as $item) {
            if (! is_array($item)) {
                continue;
            }

            $nombre = mb_strtolower(trim((string) ($item['nombre'] ?? $item['clave'] ?? '')), 'UTF-8');
            $ruta = trim((string) ($item['ruta'] ?? ''));

            if (
                preg_match('/^img\d+$/', $nombre) !== 1
                || isset($nombresVistos[$nombre])
                || $ruta === ''
                || ! str_starts_with($ruta, 'evaluaciones_digitales_imagenes/')
                || str_contains($ruta, '..')
                || str_contains($ruta, '\\')
                || str_contains($ruta, "\0")
            ) {
                continue;
            }

            $nombreOriginal = trim((string) ($item['nombre_original'] ?? ''));

            if ($nombreOriginal === '') {
                $nombreOriginal = basename($ruta);
            }

            $mimeRaw = mb_strtolower(trim((string) ($item['mime'] ?? '')), 'UTF-8');
            $mime = in_array($mimeRaw, ['image/jpeg', 'image/png'], true)
                ? $mimeRaw
                : (str_ends_with(mb_strtolower($ruta, 'UTF-8'), '.png') ? 'image/png' : 'image/jpeg');

            $tamanoBytes = isset($item['tamano_bytes']) && is_numeric($item['tamano_bytes'])
                ? max(0, (int) $item['tamano_bytes'])
                : 0;

            $nombresVistos[$nombre] = true;
            $lista[] = [
                'nombre' => $nombre,
                'clave' => $nombre,
                'ruta' => $ruta,
                'mime' => $mime,
                'nombre_original' => mb_substr($nombreOriginal, 0, 180, 'UTF-8'),
                'tamano_bytes' => $tamanoBytes,
            ];
        }

        return $lista;
    }

    /**
     * Indica si la evaluación publicada se encuentra actualmente en curso (America/Bogota).
     */
    public function estaEnCurso(?Carbon $ahora = null): bool
    {
        if (
            $this->estado !== self::ESTADO_PUBLICADA
            || $this->fecha === null
            || $this->hora_inicio === null
            || $this->hora_inicio === ''
            || $this->hora_fin === null
            || $this->hora_fin === ''
        ) {
            return false;
        }

        $horaInicio = strlen((string) $this->hora_inicio) === 5
            ? $this->hora_inicio.':00'
            : (string) $this->hora_inicio;

        $horaFin = strlen((string) $this->hora_fin) === 5
            ? $this->hora_fin.':00'
            : (string) $this->hora_fin;

        $fecha = $this->fecha->format('Y-m-d');

        try {
            $inicio = Carbon::createFromFormat(
                'Y-m-d H:i:s',
                $fecha.' '.$horaInicio,
                'America/Bogota'
            );
            $cierre = Carbon::createFromFormat(
                'Y-m-d H:i:s',
                $fecha.' '.$horaFin,
                'America/Bogota'
            );
        } catch (\Throwable) {
            return false;
        }

        if (! $inicio instanceof Carbon || ! $cierre instanceof Carbon) {
            return false;
        }

        $referencia = ($ahora ? $ahora->copy() : Carbon::now('America/Bogota'))
            ->setTimezone('America/Bogota');

        return $cierre->gt($inicio)
            && $referencia->gte($inicio)
            && $referencia->lt($cierre);
    }
}
