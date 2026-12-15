<?php

namespace App\Services\Ia\DTOs;

readonly class LlamadaHerramientaIa
{
    /**
     * @param  array<string, mixed>  $argumentos
     */
    public function __construct(
        public string $id,
        public string $nombre,
        public array $argumentos = [],
    ) {}
}
