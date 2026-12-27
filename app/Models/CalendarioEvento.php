<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CalendarioEvento extends Model
{
    public const TIPO_EVENTO = 'evento';

    public const TIPO_IMPORTANTE = 'importante';

    public const TIPO_INSTITUCIONAL = 'institucional';

    public const TIPO_REUNION = 'reunion';

    public const TIPO_TUTORIA = 'tutoria';

    public const TIPO_TALLER = 'taller';

    public const TIPO_PROYECTO = 'proyecto';

    public const TIPO_ACTIVIDAD = 'actividad';

    public const TIPO_QUIZ = 'quiz';

    public const TIPO_PARCIAL = 'parcial';

    public const TIPOS = [
        self::TIPO_EVENTO,
        self::TIPO_IMPORTANTE,
        self::TIPO_INSTITUCIONAL,
        self::TIPO_REUNION,
        self::TIPO_TUTORIA,
        self::TIPO_TALLER,
        self::TIPO_PROYECTO,
        self::TIPO_ACTIVIDAD,
        self::TIPO_QUIZ,
        self::TIPO_PARCIAL,
    ];

    public const ORIGEN_ACTIVIDAD_IA = 'actividad_ia';

    public const ORIGEN_EVALUACION_DIGITAL_IA = 'evaluacion_digital_ia';

    public const ORIGEN_PERIODO_MATRICULA_INICIO = 'periodo_matricula_inicio';

    public const ORIGEN_PERIODO_MATRICULA_FIN = 'periodo_matricula_fin';

    public const ORIGEN_PERIODO_MATRICULA_EXTRA_INICIO = 'periodo_matricula_extra_inicio';

    public const ORIGEN_PERIODO_MATRICULA_EXTRA_FIN = 'periodo_matricula_extra_fin';

    public const ORIGEN_PERIODO_CIERRE_NOTAS = 'periodo_cierre_notas';

    public const ORIGEN_PERIODO_CLASES_INICIO = 'periodo_clases_inicio';

    public const ORIGEN_PERIODO_CLASES_FIN = 'periodo_clases_fin';

    public const ORIGEN_COBRO_MENSUALIDAD_PREFIJO = 'cobro_mensualidad_cuota_';

    public const ORIGENES_PERIODO = [
        self::ORIGEN_PERIODO_MATRICULA_INICIO,
        self::ORIGEN_PERIODO_MATRICULA_FIN,
        self::ORIGEN_PERIODO_MATRICULA_EXTRA_INICIO,
        self::ORIGEN_PERIODO_MATRICULA_EXTRA_FIN,
        self::ORIGEN_PERIODO_CIERRE_NOTAS,
        self::ORIGEN_PERIODO_CLASES_INICIO,
        self::ORIGEN_PERIODO_CLASES_FIN,
    ];

    public const ALCANCE_GRUPOS = 'grupos';

    public const ALCANCE_TODOS_GRUPOS = 'todos_grupos';

    public const ALCANCE_TODOS_ALUMNOS = 'todos_alumnos';

    public const ALCANCES = [
        self::ALCANCE_GRUPOS,
        self::ALCANCE_TODOS_GRUPOS,
        self::ALCANCE_TODOS_ALUMNOS,
    ];

    protected $table = 'calendario_eventos';

    protected $fillable = [
        'docente_id',
        'titulo',
        'descripcion',
        'fecha',
        'hora_inicio',
        'hora_fin',
        'ubicacion',
        'tipo',
        'alcance',
        'es_importante',
        'notificar_el_dia',
        'aviso_enviado_at',
        'origen_tipo',
        'origen_id',
    ];

    protected $casts = [
        'fecha' => 'date',
        'es_importante' => 'boolean',
        'notificar_el_dia' => 'boolean',
        'aviso_enviado_at' => 'datetime',
    ];

    public static function esOrigenCobroMensualidad(?string $origenTipo): bool
    {
        return is_string($origenTipo)
            && str_starts_with($origenTipo, self::ORIGEN_COBRO_MENSUALIDAD_PREFIJO);
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function grupos(): BelongsToMany
    {
        return $this->belongsToMany(
            Grupo::class,
            'calendario_evento_grupo',
            'calendario_evento_id',
            'grupo_id'
        )->withTimestamps();
    }

    public function etiquetaTipo(): string
    {
        return match ($this->tipo) {
            self::TIPO_IMPORTANTE => 'Importante',
            self::TIPO_INSTITUCIONAL => 'Institucional',
            self::TIPO_REUNION => 'Reunión',
            self::TIPO_TUTORIA => 'Tutoría',
            self::TIPO_TALLER => 'Taller',
            self::TIPO_PROYECTO => 'Proyecto',
            self::TIPO_ACTIVIDAD => 'Actividad',
            self::TIPO_QUIZ => 'Quiz',
            self::TIPO_PARCIAL => 'Parcial',
            default => 'Evento',
        };
    }

    public function etiquetaAlcance(): string
    {
        return match ($this->alcance) {
            self::ALCANCE_GRUPOS => 'Grupos seleccionados',
            self::ALCANCE_TODOS_ALUMNOS => 'Todos los alumnos',
            default => 'Todos mis grupos',
        };
    }
}
