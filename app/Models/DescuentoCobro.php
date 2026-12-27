<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DescuentoCobro extends Model
{
    public const TIPO_PORCENTAJE = 'porcentaje';

    public const TIPO_MONTO_FIJO = 'monto_fijo';

    public const TIPOS_VALOR = [
        self::TIPO_PORCENTAJE,
        self::TIPO_MONTO_FIJO,
    ];

    public const ALERTA_TODOS = 'todos';

    public const ALERTA_GRUPOS = 'grupos';

    public const ALERTA_ALCANCES = [
        self::ALERTA_TODOS,
        self::ALERTA_GRUPOS,
    ];

    protected $table = 'descuentos_cobro';

    protected $fillable = [
        'docente_id',
        'tarifa_cobro_id',
        'es_beca',
        'estudiante_id',
        'nombre',
        'tipo_valor',
        'valor',
        'fecha_inicio',
        'fecha_fin',
        'enviar_alerta',
        'alerta_alcance',
        'alerta_grupo_ids',
        'alerta_enviada_at',
        'alerta_destinatarios_count',
        'descripcion',
        'activo',
    ];

    protected $casts = [
        'tarifa_cobro_id' => 'integer',
        'es_beca' => 'boolean',
        'estudiante_id' => 'integer',
        'valor' => 'integer',
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
        'enviar_alerta' => 'boolean',
        'alerta_grupo_ids' => 'array',
        'alerta_enviada_at' => 'datetime',
        'alerta_destinatarios_count' => 'integer',
        'activo' => 'boolean',
    ];

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function tarifa(): BelongsTo
    {
        return $this->belongsTo(TarifaCobro::class, 'tarifa_cobro_id');
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    public function cobrosEstudiantes(): HasMany
    {
        return $this->hasMany(CobroEstudiante::class, 'descuento_cobro_id');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(PagoCobro::class, 'descuento_cobro_id');
    }

    public function notificaciones(): HasMany
    {
        return $this->hasMany(CobroNotificacion::class, 'descuento_cobro_id');
    }

    public function estaVigente(?Carbon $fecha = null): bool
    {
        return $this->estadoVigencia($fecha) === 'vigente';
    }

    public function calcularDescuento(int $montoBase): int
    {
        if ($montoBase <= 0) {
            return 0;
        }

        if ($this->tipo_valor === self::TIPO_PORCENTAJE) {
            $calculado = (int) round(($montoBase * (int) $this->valor) / 100);
        } else {
            $calculado = (int) $this->valor;
        }

        return max(0, min($montoBase, $calculado));
    }

    public function aplicaAGrupos(array $grupoIds): bool
    {
        if ($this->alerta_alcance !== self::ALERTA_GRUPOS) {
            return true;
        }

        $configurados = array_values(array_filter(
            array_map('intval', (array) ($this->alerta_grupo_ids ?? [])),
            static fn (int $id): bool => $id > 0
        ));

        if ($configurados === []) {
            return true;
        }

        $objetivos = array_values(array_filter(
            array_map('intval', $grupoIds),
            static fn (int $id): bool => $id > 0
        ));

        if ($objetivos === []) {
            return false;
        }

        return count(array_intersect($configurados, $objetivos)) > 0;
    }

    public function estadoVigencia(?Carbon $fecha = null): string
    {
        if (! $this->activo || $this->fecha_inicio === null || $this->fecha_fin === null) {
            return 'inactivo';
        }

        $hoy = ($fecha ?? Carbon::now('America/Bogota'))
            ->copy()
            ->timezone('America/Bogota')
            ->toDateString();

        $inicio = $this->fecha_inicio->toDateString();
        $fin = $this->fecha_fin->toDateString();

        if ($hoy < $inicio) {
            return 'programado';
        }

        if ($hoy > $fin) {
            return 'vencido';
        }

        return 'vigente';
    }
}
