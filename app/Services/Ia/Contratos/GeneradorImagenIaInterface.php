<?php

namespace App\Services\Ia\Contratos;

interface GeneradorImagenIaInterface
{
    /**
     * Genera una imagen embebible a partir de una especificación visual estructurada.
     *
     * @param  array<string, mixed>  $especificacion
     * @return array{mime: string, data_uri: string, titulo: string, descripcion: ?string, ancho: int, alto: int}|null
     */
    public function generar(array $especificacion): ?array;
}
