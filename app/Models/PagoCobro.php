<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PagoCobro extends Model
{
    public const TIPO_TOTAL = 'total';

    public const TIPO_ABONO = 'abono';

    public const TIPOS_PAGO = [
        self::TIPO_TOTAL,
        self::TIPO_ABONO,
    ];

    public const METODO_EFECTIVO = 'efectivo';

    public const METODO_NEQUI_DAVIPLATA = 'nequi_daviplata';

    public const METODO_TRANSFERENCIA = 'transferencia';

    public const METODO_TARJETA = 'tarjeta';

    public const METODOS_PAGO = [
        self::METODO_EFECTIVO,
        self::METODO_NEQUI_DAVIPLATA,
        self::METODO_TRANSFERENCIA,
        self::METODO_TARJETA,
    ];

    public const ESTADO_APROBADO = 'aprobado';

    public const EXTENSIONES_PERMITIDAS = [
        'pdf',
        'jpg',
        'jpeg',
        'png',
    ];

    public const MAX_TAMANO_KB = 5120;

    protected $table = 'pagos_cobro';

    protected $fillable = [
        'numero_recibo',
        'docente_id',
        'cobro_estudiante_id',
        'estudiante_id',
        'tarifa_cobro_id',
        'descuento_cobro_id',
        'beca_cobro_id',
        'descuento_aplicado_monto',
        'beca_aplicada_monto',
        'tipo_pago',
        'monto',
        'fecha_pago',
        'metodo_pago',
        'referencia',
        'soporte_ruta',
        'soporte_nombre',
        'soporte_extension',
        'soporte_tamano',
        'recibo_enviado',
        'estado',
    ];

    protected $casts = [
        'descuento_aplicado_monto' => 'integer',
        'beca_aplicada_monto' => 'integer',
        'monto' => 'integer',
        'fecha_pago' => 'date',
        'soporte_tamano' => 'integer',
        'recibo_enviado' => 'boolean',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function cobroEstudiante(): BelongsTo
    {
        return $this->belongsTo(CobroEstudiante::class, 'cobro_estudiante_id');
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    public function tarifa(): BelongsTo
    {
        return $this->belongsTo(TarifaCobro::class, 'tarifa_cobro_id');
    }

    public function descuento(): BelongsTo
    {
        return $this->belongsTo(DescuentoCobro::class, 'descuento_cobro_id');
    }

    public function beca(): BelongsTo
    {
        return $this->belongsTo(DescuentoCobro::class, 'beca_cobro_id');
    }

    public function notificaciones(): HasMany
    {
        return $this->hasMany(CobroNotificacion::class, 'pago_cobro_id');
    }

    public function tieneSoporte(): bool
    {
        return is_string($this->soporte_ruta) && trim($this->soporte_ruta) !== '';
    }
}
