<?php

namespace App\Services\Ia\Herramientas;

use App\Models\Docente;
use App\Models\IaConversacion;

interface HerramientaIaInterface
{
    public function nombre(): string;

    public function descripcion(): string;

    public function tipo(): string;

    public function requiereConfirmacion(): bool;

    /**
     * Esquema JSON válido (type: object, properties, required, additionalProperties: false).
     *
     * @return array<string, mixed>
     */
    public function esquemaParametros(): array;

    /**
     * Ejecuta la herramienta para el docente autenticado y retorna datos estructurados sin PII sensible.
     *
     * @param  array<string, mixed>  $argumentos
     * @return array<string, mixed>
     */
    public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array;
}
