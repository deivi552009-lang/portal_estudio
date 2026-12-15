<?php

namespace App\Services\Ia\DTOs;

readonly class ResultadoHerramientaIa
{
    public function __construct(
        public string $toolCallId,
        public string $nombre,
        public bool $exitoso,
        public string $contenido,
        public ?string $errorCodigo = null,
    ) {}
}
