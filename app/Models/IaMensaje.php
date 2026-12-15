<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IaMensaje extends Model
{
    public const ROL_USER = 'user';

    public const ROL_ASSISTANT = 'assistant';

    public const ROL_TOOL = 'tool';

    public const ROL_SYSTEM_SUMMARY = 'system_summary';

    public const ROLES = [
        self::ROL_USER,
        self::ROL_ASSISTANT,
        self::ROL_TOOL,
        self::ROL_SYSTEM_SUMMARY,
    ];

    protected $table = 'ia_mensajes';

    protected $fillable = [
        'conversacion_id',
        'rol',
        'contenido',
        'tool_call_id',
        'metadata',
        'tokens_estimados',
    ];

    protected $casts = [
        'conversacion_id' => 'integer',
        'metadata' => 'array',
        'tokens_estimados' => 'integer',
    ];

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(IaConversacion::class, 'conversacion_id');
    }
}
