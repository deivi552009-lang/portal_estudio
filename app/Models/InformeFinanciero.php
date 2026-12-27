<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InformeFinanciero extends Model
{
    public const ORIGEN_MANUAL = 'manual';

    public const ORIGEN_IA = 'ia';

    public const ORIGEN_COMPARATIVA = 'comparativa';

    public const ORIGENES = [
        self::ORIGEN_MANUAL,
        self::ORIGEN_IA,
        self::ORIGEN_COMPARATIVA,
    ];

    public const FORMATO_PDF = 'pdf';

    public const FORMATO_XLSX = 'xlsx';

    public const FORMATO_CSV = 'csv';

    public const FORMATOS = [
        self::FORMATO_PDF,
        self::FORMATO_XLSX,
        self::FORMATO_CSV,
    ];

    protected $table = 'informes_financieros';

    protected $fillable = [
        'docente_id',
        'titulo',
        'origen',
        'formato',
        'semestre_clave',
        'fecha_inicio',
        'fecha_fin',
        'grupo_id',
        'concepto_filtro',
        'incluir_resumen_ia',
        'resumen_ia_texto',
        'opciones_json',
        'archivo_ruta',
        'archivo_nombre',
        'archivo_tamano',
        'enviado_correo',
    ];

    protected $casts = [
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
        'incluir_resumen_ia' => 'boolean',
        'opciones_json' => 'array',
        'archivo_tamano' => 'integer',
        'enviado_correo' => 'boolean',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }
}
