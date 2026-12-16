<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GuiaEstudio extends Model
{
    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_PUBLICADA = 'publicada';

    public const ESTADO_ARCHIVADA = 'archivada';

    public const TIPO_ARCHIVO = 'archivo';

    public const TIPO_ENLACE = 'enlace';

    public const TIPO_MIXTO = 'mixto';

    public const DIAS_EXPIRACION_ARCHIVADA = 30;

    protected $table = 'guias_estudio';

    protected $fillable = [
        'grupo_id',
        'docente_id',
        'titulo',
        'descripcion',
        'contenido_documento',
        'imagenes_adjuntas',
        'tema',
        'tipo_recurso',
        'archivo',
        'archivo_nombre',
        'archivo_extension',
        'archivo_tamano',
        'url_externa',
        'enlaces',
        'estado',
        'estado_anterior',
        'es_individual',
        'generada_por_ia',
        'envio_at',
        'publicacion_programada',
        'programada_at',
        'publicada_at',
        'archivada_at',
    ];

    protected $casts = [
        'es_individual' => 'boolean',
        'generada_por_ia' => 'boolean',
        'publicacion_programada' => 'boolean',
        'enlaces' => 'array',
        'imagenes_adjuntas' => 'array',
        'archivo_tamano' => 'integer',
        'envio_at' => 'datetime',
        'programada_at' => 'datetime',
        'publicada_at' => 'datetime',
        'archivada_at' => 'datetime',
    ];

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function estudiantes(): BelongsToMany
    {
        return $this->belongsToMany(
            Estudiante::class,
            'guia_estudio_estudiante',
            'guia_estudio_id',
            'estudiante_id'
        )->withTimestamps();
    }

    public function extracto(): HasOne
    {
        return $this->hasOne(GuiaEstudioExtracto::class, 'guia_estudio_id');
    }

    public function temario(): HasOne
    {
        return $this->hasOne(GuiaEstudioTemario::class, 'guia_estudio_id');
    }

    /**
     * Limita la consulta a las guías publicadas (o programadas ya vencidas) que el estudiante puede ver.
     */
    public function scopeVisiblesParaEstudiante(Builder $query, Estudiante $estudiante): Builder
    {
        $ahora = now();

        return $query
            ->where(function (Builder $q) use ($ahora): void {
                $q->where('estado', self::ESTADO_PUBLICADA)
                    ->orWhere(function (Builder $programada) use ($ahora): void {
                        $programada->where('estado', self::ESTADO_BORRADOR)
                            ->where('publicacion_programada', true)
                            ->whereNotNull('programada_at')
                            ->where('programada_at', '<=', $ahora);
                    });
            })
            ->whereHas('grupo.estudiantes', function (Builder $q) use ($estudiante): void {
                $q->where('estudiantes.id', $estudiante->id);
            })
            ->where(function (Builder $q) use ($estudiante): void {
                $q->where('es_individual', false)
                    ->orWhereHas('estudiantes', function (Builder $sub) use ($estudiante): void {
                        $sub->where('estudiantes.id', $estudiante->id);
                    });
            });
    }

    public function tieneArchivo(): bool
    {
        return is_string($this->archivo) && $this->archivo !== '';
    }

    public function tieneContenidoDocumento(): bool
    {
        return is_string($this->contenido_documento) && trim($this->contenido_documento) !== '';
    }

    public function esGeneradaPorIa(): bool
    {
        return (bool) $this->generada_por_ia;
    }

    /**
     * Devuelve la lista normalizada de imágenes adjuntas persistidas en la guía.
     *
     * @return array<int, array{clave: string, ruta: string, nombre: string, titulo: string, mime: string}>
     */
    public function imagenesAdjuntasLista(): array
    {
        if (! is_array($this->imagenes_adjuntas)) {
            return [];
        }

        $lista = [];
        $clavesVistas = [];

        foreach ($this->imagenes_adjuntas as $item) {
            if (! is_array($item)) {
                continue;
            }

            $clave = mb_strtolower(trim((string) ($item['clave'] ?? '')), 'UTF-8');
            $ruta = trim((string) ($item['ruta'] ?? ''));

            if (
                preg_match('/^img\d+$/', $clave) !== 1
                || isset($clavesVistas[$clave])
                || $ruta === ''
                || ! str_starts_with($ruta, 'guias_estudio_imagenes/')
                || str_contains($ruta, '..')
                || str_contains($ruta, '\\')
                || str_contains($ruta, "\0")
            ) {
                continue;
            }

            $nombre = trim((string) ($item['nombre'] ?? ''));

            if ($nombre === '') {
                $nombre = basename($ruta);
            }

            $titulo = trim((string) ($item['titulo'] ?? ''));
            $mimeRaw = mb_strtolower(trim((string) ($item['mime'] ?? '')), 'UTF-8');
            $mime = in_array($mimeRaw, ['image/jpeg', 'image/png'], true)
                ? $mimeRaw
                : (str_ends_with(mb_strtolower($ruta, 'UTF-8'), '.png') ? 'image/png' : 'image/jpeg');

            $clavesVistas[$clave] = true;
            $lista[] = [
                'clave' => $clave,
                'ruta' => $ruta,
                'nombre' => mb_substr($nombre, 0, 180, 'UTF-8'),
                'titulo' => mb_substr($titulo, 0, 160, 'UTF-8'),
                'mime' => $mime,
            ];
        }

        return $lista;
    }

    /**
     * Devuelve la lista limpia de enlaces externos asociados a la guía.
     *
     * @return array<int, string>
     */
    public function enlacesLista(): array
    {
        $lista = [];

        if (is_array($this->enlaces)) {
            foreach ($this->enlaces as $enlace) {
                if (! is_string($enlace)) {
                    continue;
                }

                $limpio = trim($enlace);

                if (
                    $limpio !== ''
                    && preg_match('#^https?://#i', $limpio) === 1
                    && ! in_array($limpio, $lista, true)
                ) {
                    $lista[] = $limpio;
                }
            }
        }

        if ($lista === [] && is_string($this->url_externa)) {
            $url = trim($this->url_externa);

            if ($url !== '' && preg_match('#^https?://#i', $url) === 1) {
                $lista[] = $url;
            }
        }

        return $lista;
    }

    public function esArchivo(): bool
    {
        return $this->tieneArchivo();
    }

    public function esEnlace(): bool
    {
        return ! $this->tieneArchivo() && $this->enlacesLista() !== [];
    }

    public function esBorrador(): bool
    {
        return $this->estado === self::ESTADO_BORRADOR;
    }

    public function estaPublicada(): bool
    {
        return $this->estado === self::ESTADO_PUBLICADA;
    }

    public function estaArchivada(): bool
    {
        return $this->estado === self::ESTADO_ARCHIVADA;
    }

    public function estaProgramada(): bool
    {
        return $this->esBorrador()
            && (bool) $this->publicacion_programada
            && $this->programada_at !== null;
    }

    /**
     * Días restantes antes de la eliminación automática de una guía archivada.
     */
    public function diasRestantesParaEliminacion(): ?int
    {
        if (! $this->estaArchivada() || $this->archivada_at === null) {
            return null;
        }

        $ahora = now();
        $expira = $this->archivada_at->copy()->addDays(self::DIAS_EXPIRACION_ARCHIVADA);

        if ($ahora->greaterThanOrEqualTo($expira)) {
            return 0;
        }

        return (int) ceil($ahora->diffInSeconds($expira) / 86400);
    }
}
