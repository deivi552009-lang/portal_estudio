<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EstudianteDocumento extends Model
{
    public const CATEGORIA_FOTOCOPIA_CEDULA = 'fotocopia_cedula';

    public const CATEGORIA_DIPLOMA_BACHILLER = 'diploma_bachiller';

    public const CATEGORIA_REQUISITO_MATRICULA = 'requisito_matricula';

    public const CATEGORIA_CERTIFICADO_EPS = 'certificado_eps';

    public const CATEGORIA_FOTO_DOCUMENTO = 'foto_documento';

    public const CATEGORIA_OTRO = 'otro';

    public const CATEGORIAS = [
        self::CATEGORIA_FOTOCOPIA_CEDULA,
        self::CATEGORIA_DIPLOMA_BACHILLER,
        self::CATEGORIA_REQUISITO_MATRICULA,
        self::CATEGORIA_CERTIFICADO_EPS,
        self::CATEGORIA_FOTO_DOCUMENTO,
        self::CATEGORIA_OTRO,
    ];

    /**
     * @var array<string, string>
     */
    public const CATEGORIAS_LABELS = [
        self::CATEGORIA_FOTOCOPIA_CEDULA => 'Fotocopia de cédula / documento',
        self::CATEGORIA_DIPLOMA_BACHILLER => 'Diploma o acta de bachiller',
        self::CATEGORIA_REQUISITO_MATRICULA => 'Requisito de matrícula',
        self::CATEGORIA_CERTIFICADO_EPS => 'Certificado de EPS / Salud',
        self::CATEGORIA_FOTO_DOCUMENTO => 'Foto tipo documento',
        self::CATEGORIA_OTRO => 'Otro archivo',
    ];

    public const EXTENSIONES_PERMITIDAS = [
        'pdf',
        'jpg',
        'jpeg',
        'png',
        'webp',
        'doc',
        'docx',
    ];

    public const MAX_TAMANO_KB = 10240;

    public const CARPETA_PRIVADA = 'estudiantes_documentos';

    protected $table = 'estudiante_documentos';

    protected $fillable = [
        'docente_id',
        'estudiante_id',
        'categoria',
        'titulo',
        'descripcion',
        'archivo_ruta',
        'archivo_nombre',
        'archivo_extension',
        'archivo_tamano',
        'subido_por_user_id',
    ];

    protected $casts = [
        'docente_id' => 'integer',
        'estudiante_id' => 'integer',
        'archivo_tamano' => 'integer',
        'subido_por_user_id' => 'integer',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por_user_id');
    }

    public function etiquetaCategoria(): string
    {
        return self::CATEGORIAS_LABELS[(string) $this->categoria] ?? 'Otro archivo';
    }

    public function tamanoFormateado(): string
    {
        $bytes = max(0, (int) $this->archivo_tamano);

        if ($bytes < 1024) {
            return $bytes.' B';
        }

        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1, '.', '').' KB';
        }

        return number_format($bytes / 1048576, 2, '.', '').' MB';
    }
}
