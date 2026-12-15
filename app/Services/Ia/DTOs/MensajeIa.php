<?php

namespace App\Services\Ia\DTOs;

readonly class MensajeIa
{
    public const ROL_SYSTEM = 'system';

    /**
     * @param  array<int, LlamadaHerramientaIa|array<string, mixed>>  $toolCalls
     */
    public function __construct(
        public string $rol,
        public ?string $contenido = null,
        public ?string $toolCallId = null,
        public array $toolCalls = [],
    ) {}
}
