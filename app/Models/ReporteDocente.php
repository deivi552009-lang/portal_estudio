<?php

namespace App\Models;

use App\Support\ReportePresentacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReporteDocente extends Model
{
    public const DESTINATARIO_GRUPO = 'grupo';

    public const DESTINATARIO_TODOS_GRUPOS = 'todos_grupos';

    public const DESTINATARIO_INDIVIDUAL = 'individual';

    public const DESTINATARIO_ADMINISTRACION = 'administracion';

    public const DESTINATARIOS = [
        self::DESTINATARIO_GRUPO,
        self::DESTINATARIO_TODOS_GRUPOS,
        self::DESTINATARIO_INDIVIDUAL,
        self::DESTINATARIO_ADMINISTRACION,
    ];

    public const TIPO_ALERTA_ACADEMICA = 'alerta_academica';

    public const TIPO_INASISTENCIA = 'inasistencia';

    public const TIPO_FELICITACION = 'felicitacion';

    public const TIPO_INFORME_ADMINISTRATIVO = 'informe_administrativo';

    public const TIPOS = [
        self::TIPO_ALERTA_ACADEMICA,
        self::TIPO_INASISTENCIA,
        self::TIPO_FELICITACION,
        self::TIPO_INFORME_ADMINISTRATIVO,
    ];

    public const ESTADO_ENVIADO = 'enviado';

    public const ESTADO_REVISADO = 'revisado';

    public const ESTADOS = [
        self::ESTADO_ENVIADO,
        self::ESTADO_REVISADO,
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

    protected $table = 'reportes_docentes';

    protected $fillable = [
        'docente_id',
        'destinatario_tipo',
        'grupo_id',
        'estudiante_id',
        'tipo',
        'mensaje',
        'soporte_ruta',
        'soporte_nombre',
        'soporte_extension',
        'soporte_tamano',
        'copia_administracion',
        'estado',
    ];

    protected $casts = [
        'soporte_tamano' => 'integer',
        'copia_administracion' => 'boolean',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    public function lecturas(): HasMany
    {
        return $this->hasMany(ReporteDocenteLectura::class, 'reporte_docente_id');
    }

    public function etiquetaTipo(): string
    {
        return ReportePresentacion::etiquetaTipoDocente((string) $this->tipo);
    }

    public function etiquetaDestinatario(): string
    {
        return ReportePresentacion::etiquetaDestinatarioDocente((string) $this->destinatario_tipo);
    }

    public function tieneSoporte(): bool
    {
        return is_string($this->soporte_ruta) && trim($this->soporte_ruta) !== '';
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
}
