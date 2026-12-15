<?php

namespace App\Services\Ia\Contratos;

use App\Services\Ia\DTOs\RespuestaIa;
use App\Services\Ia\DTOs\SolicitudIa;

interface ProveedorIaInterface
{
    public function nombre(): string;

    public function enviar(SolicitudIa $solicitud): RespuestaIa;

    public function soportaHerramientas(): bool;
}
