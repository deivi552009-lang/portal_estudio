<?php

namespace App\Services\Ia\DTOs;

use App\Models\IaConsumo;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;

readonly class SolicitudIa
{
    /**
     * @var array<string, mixed>
     */
    public array $metadatos;

    /**
     * @param  array<int, MensajeIa>  $mensajes
     * @param  array<int, array<string, mixed>>  $herramientas
     * @param  array<string, mixed>  $metadatos
     */
    public function __construct(
        public array $mensajes,
        public string $modelo,
        public string $tipoOperacion = IaConsumo::OPERACION_CHAT_SIMPLE,
        public array $herramientas = [],
        public ?float $temperatura = null,
        public ?int $maxTokens = null,
        array $metadatos = [],
    ) {
        $this->metadatos = ErrorProveedorIaException::sanearArreglo($metadatos);
    }
}
