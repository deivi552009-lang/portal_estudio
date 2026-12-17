<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConfiguracionInasistencia extends Model
{
    public const DEFAULT_LIMITE_ALERTA = 3;

    public const DEFAULT_LIMITE_CRITICO = 4;

    public const DEFAULT_UMBRAL_NOTIFICAR = 2;

    public const SESIONES_SEMESTRE_REFERENCIA = 13;

    public const TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA = 'excusa_con_soporte_no_cuenta';

    public const TRATAMIENTO_CUALQUIER_EXCUSA_NO_CUENTA = 'cualquier_excusa_no_cuenta';

    public const TRATAMIENTO_EXCUSA_50_PORCIENTO = 'excusa_50_porciento';

    public const TRATAMIENTO_EXCUSA_CUENTA_IGUAL = 'excusa_cuenta_igual';

    public const TRATAMIENTOS = [
        self::TRATAMIENTO_EXCUSA_CON_SOPORTE_NO_CUENTA,
        self::TRATAMIENTO_CUALQUIER_EXCUSA_NO_CUENTA,
        self::TRATAMIENTO_EXCUSA_50_PORCIENTO,
        self::TRATAMIENTO_EXCUSA_CUENTA_IGUAL,
    ];

    protected $table = 'configuracion_inasistencias';

    protected $fillable = [
        'docente_id',
        'limite_alerta',
        'limite_critico',
        'tratamiento_excusas',
        'notificar_estudiante',
        'umbral_notificar_estudiante',
        'alertar_coordinacion',
    ];

    protected $casts = [
        'limite_alerta' => 'integer',
        'limite_critico' => 'integer',
        'notificar_estudiante' => 'boolean',
        'umbral_notificar_estudiante' => 'integer',
        'alertar_coordinacion' => 'boolean',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }
}
