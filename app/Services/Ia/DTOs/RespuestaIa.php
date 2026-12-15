<?php

namespace App\Services\Ia\DTOs;

use App\Services\Ia\Excepciones\ErrorProveedorIaException;

readonly class RespuestaIa
{
    /**
     * @var array<int, array<string, mixed>>
     */
    public array $intentos;

    /**
     * @param  array<int, LlamadaHerramientaIa>  $llamadasHerramientas
     * @param  array<int, array<string, mixed>>  $intentos
     */
    public function __construct(
        public ?string $contenido,
        public string $proveedor,
        public string $modelo,
        public UsoIa $uso,
        public int $latenciaMs = 0,
        public array $llamadasHerramientas = [],
        public ?string $finishReason = null,
        public bool $esFallback = false,
        array $intentos = [],
    ) {
        $this->intentos = ErrorProveedorIaException::sanearArreglo($intentos);
    }
}
