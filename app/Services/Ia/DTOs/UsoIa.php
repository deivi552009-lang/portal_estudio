<?php

namespace App\Services\Ia\DTOs;

use App\Models\IaConsumo;

readonly class UsoIa
{
    public function __construct(
        public ?int $tokensEntrada = null,
        public ?int $tokensSalida = null,
        public ?int $tokensTotal = null,
        public ?float $costoUsd = null,
        public string $moneda = 'USD',
        public string $fuentePrecio = IaConsumo::FUENTE_NO_DISPONIBLE,
    ) {}
}
