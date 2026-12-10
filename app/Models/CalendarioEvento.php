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

    public const TIPOS = [
        self::TIPO_EVENTO,
        self::TIPO_IMPORTANTE,
        self::TIPO_INSTITUCIONAL,
        self::TIPO_REUNION,
        self::TIPO_TUTORIA,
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
    ];

    protected $casts = [
        'fecha' => 'date',
        'es_importante' => 'boolean',
        'notificar_el_dia' => 'boolean',
        'aviso_enviado_at' => 'datetime',
    ];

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
