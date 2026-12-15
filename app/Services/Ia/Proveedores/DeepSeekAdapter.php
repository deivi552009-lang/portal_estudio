<?php

namespace App\Services\Ia\Proveedores;

use App\Services\Ia\ObservabilidadLimitesIaService;

class DeepSeekAdapter extends OpenAiCompatibleAdapter
{
    /**
     * @param  array<string, mixed>  $configuracion
     */
    public function __construct(
        private readonly array $configuracion = [],
        ?ObservabilidadLimitesIaService $observabilidad = null,
    ) {
        parent::__construct($observabilidad);
    }

    public function nombre(): string
    {
        return 'deepseek';
    }

    public function soportaHerramientas(): bool
    {
        return true;
    }

    protected function endpoint(): string
    {
        return '/chat/completions';
    }

    /**
     * @return array<string, mixed>
     */
    protected function configuracion(): array
    {
        $base = config('ia.proveedores.deepseek', []);

        return array_merge(is_array($base) ? $base : [], $this->configuracion);
    }
}
