<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReporteEstudiante extends Model
{
    public const TIPO_INASISTENCIA = 'inasistencia';

    public const TIPO_REVISION_NOTA = 'revision_nota';

    public const TIPO_SOLICITUD_PLAZO = 'solicitud_plazo';

    public const TIPO_PROBLEMA_TECNICO = 'problema_tecnico';

    public const TIPO_OTRO = 'otro';

    public const TIPOS = [
        self::TIPO_INASISTENCIA,
        self::TIPO_REVISION_NOTA,
        self::TIPO_SOLICITUD_PLAZO,
        self::TIPO_PROBLEMA_TECNICO,
        self::TIPO_OTRO,
    ];

    public const ESTADO_EN_REVISION = 'en_revision';

    public const ESTADO_APROBADO = 'aprobado';

    public const ESTADO_RECHAZADO = 'rechazado';

    public const ESTADO_RESPONDIDO = 'respondido';

    public const ESTADOS = [
        self::ESTADO_EN_REVISION,
        self::ESTADO_APROBADO,
        self::ESTADO_RECHAZADO,
        self::ESTADO_RESPONDIDO,
    ];

    public const EXTENSIONES_PERMITIDAS = [
        'pdf',
        'jpg',
        'jpeg',
        'png',
        'doc',
        'docx',
    ];

    public const MAX_TAMANO_KB = 10240;

    protected $table = 'reportes_estudiantes';

    protected $fillable = [
        'estudiante_id',
        'docente_id',
        'grupo_id',
        'lote_uuid',
        'enviado_a_todos',
        'tipo',
        'fecha_evento',
        'mensaje',
        'soporte_ruta',
        'soporte_nombre',
        'soporte_extension',
        'soporte_tamano',
        'estado',
        'respuesta_docente',
        'respondido_at',
        'leido_docente_at',
        'leido_estudiante_at',
        'toast_estudiante_mostrado_at',
    ];

    protected $casts = [
        'enviado_a_todos' => 'boolean',
        'fecha_evento' => 'date',
        'soporte_tamano' => 'integer',
        'respondido_at' => 'datetime',
        'leido_docente_at' => 'datetime',
        'leido_estudiante_at' => 'datetime',
        'toast_estudiante_mostrado_at' => 'datetime',
    ];

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }

    public function etiquetaTipo(): string
    {
        return match ($this->tipo) {
            self::TIPO_INASISTENCIA => 'Inasistencia',
            self::TIPO_REVISION_NOTA => 'Revisión de nota',
            self::TIPO_SOLICITUD_PLAZO => 'Solicitud de plazo',
            self::TIPO_PROBLEMA_TECNICO => 'Problema técnico',
            default => 'Otro',
        };
    }

    public function etiquetaEstado(): string
    {
        return match ($this->estado) {
            self::ESTADO_APROBADO => 'Aprobado',
            self::ESTADO_RECHAZADO => 'Rechazado',
            self::ESTADO_RESPONDIDO => 'Respondido',
            default => 'En revisión',
        };
    }

    public function tamanoFormateado(): ?string
    {
        if ($this->soporte_tamano === null) {
            return null;
        }

        $bytes = max(0, (int) $this->soporte_tamano);

        if ($bytes < 1024) {
            return $bytes.' B';
        }

        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1, '.', '').' KB';
        }

        return number_format($bytes / 1048576, 2, '.', '').' MB';
    }

    public function tieneSoporte(): bool
    {
        return is_string($this->soporte_ruta) && trim($this->soporte_ruta) !== '';
    }
}
