<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IaBorradorTaller extends Model
{
    public const TIPO_TALLER = 'taller';

    public const TIPO_PROYECTO = 'proyecto';

    public const TIPO_ACTIVIDAD = 'actividad';

    public const TIPO_OTRO = 'otro';

    public const TIPOS_PERMITIDOS = [
        self::TIPO_TALLER,
        self::TIPO_PROYECTO,
        self::TIPO_ACTIVIDAD,
        self::TIPO_OTRO,
    ];

    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_PUBLICADO = 'publicado_en_actividades';

    public const ESTADO_DESCARTADO = 'descartado';

    public const ESTADOS = [
        self::ESTADO_BORRADOR,
        self::ESTADO_PUBLICADO,
        self::ESTADO_DESCARTADO,
    ];

    protected $table = 'ia_borradores_talleres';

    protected $fillable = [
        'docente_id',
        'grupo_id',
        'conversacion_id',
        'guia_estudio_id',
        'evaluacion_id',
        'tipo',
        'tipo_personalizado',
        'titulo',
        'descripcion',
        'contenido_documento',
        'imagenes_adjuntas',
        'archivo_pdf',
        'archivo_pdf_nombre',
        'porcentaje',
        'fecha_limite',
        'hora_limite',
        'es_individual',
        'estudiante_ids',
        'estado',
        'actividad_id',
    ];

    protected $casts = [
        'docente_id' => 'integer',
        'grupo_id' => 'integer',
        'conversacion_id' => 'integer',
        'guia_estudio_id' => 'integer',
        'evaluacion_id' => 'integer',
        'actividad_id' => 'integer',
        'porcentaje' => 'decimal:2',
        'fecha_limite' => 'date',
        'imagenes_adjuntas' => 'array',
        'es_individual' => 'boolean',
        'estudiante_ids' => 'array',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(IaConversacion::class, 'conversacion_id');
    }

    public function guiaEstudio(): BelongsTo
    {
        return $this->belongsTo(GuiaEstudio::class, 'guia_estudio_id');
    }

    public function evaluacion(): BelongsTo
    {
        return $this->belongsTo(Evaluacion::class, 'evaluacion_id');
    }

    public function actividad(): BelongsTo
    {
        return $this->belongsTo(Actividad::class, 'actividad_id');
    }

    /**
     * Limita la consulta a borradores pertenecientes al docente indicado.
     */
    public function scopeDelDocente(Builder $query, Docente|int $docente): Builder
    {
        $docenteId = $docente instanceof Docente ? $docente->id : $docente;

        return $query->where($query->qualifyColumn('docente_id'), $docenteId);
    }

    /**
     * Limita la consulta a registros vigentes en estado borrador.
     */
    public function scopeBorradores(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('estado'), self::ESTADO_BORRADOR);
    }

    /**
     * Devuelve el tipo final visible de la actividad o taller.
     */
    public function tipoFinal(): string
    {
        if ($this->tipo === self::TIPO_OTRO) {
            $personalizado = trim((string) ($this->tipo_personalizado ?? ''));

            if ($personalizado !== '') {
                return $personalizado;
            }
        }

        return (string) $this->tipo;
    }

    /**
     * Indica si el borrador cuenta con un archivo PDF generado en almacenamiento privado.
     */
    public function tienePdf(): bool
    {
        return is_string($this->archivo_pdf) && trim($this->archivo_pdf) !== '';
    }

    /**
     * Devuelve el contenido completo para renderizar el documento PDF del taller.
     */
    public function contenidoParaDocumento(): string
    {
        $contenido = trim((string) ($this->contenido_documento ?? ''));

        if ($contenido !== '') {
            return $contenido;
        }

        return trim((string) ($this->descripcion ?? ''));
    }

    /**
     * Devuelve la lista limpia de imágenes adjuntas persistidas en el borrador.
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
                || ! str_starts_with($ruta, 'ia_borradores_talleres_imagenes/')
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
     * Devuelve los IDs de estudiantes individuales asignados al borrador.
     *
     * @return array<int, int>
     */
    public function estudianteIdsLista(): array
    {
        if (! is_array($this->estudiante_ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map('intval', $this->estudiante_ids),
            static fn (int $id): bool => $id > 0
        )));
    }
}
