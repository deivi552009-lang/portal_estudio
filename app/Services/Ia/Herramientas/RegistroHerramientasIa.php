<?php

namespace App\Services\Ia\Herramientas;

use InvalidArgumentException;

class RegistroHerramientasIa
{
    /**
     * @var array<string, HerramientaIaInterface>
     */
    private array $herramientas = [];

    /**
     * @param  iterable<HerramientaIaInterface>  $herramientas
     */
    public function __construct(iterable $herramientas = [])
    {
        foreach ($herramientas as $herramienta) {
            $this->registrar($herramienta);
        }
    }

    public function registrar(HerramientaIaInterface $herramienta): self
    {
        $nombre = trim($herramienta->nombre());

        if ($nombre === '') {
            throw new InvalidArgumentException('El nombre de la herramienta de IA no puede estar vacío.');
        }

        $this->herramientas[$nombre] = $herramienta;

        return $this;
    }

    public function obtener(string $nombre): ?HerramientaIaInterface
    {
        return $this->herramientas[$nombre] ?? null;
    }

    /**
     * @return array<int, HerramientaIaInterface>
     */
    public function todas(): array
    {
        return array_values($this->herramientas);
    }

    /**
     * Devuelve los esquemas compatibles con function calling de OpenAI/DeepSeek.
     *
     * @return array<int, array<string, mixed>>
     */
    public function esquemasOpenAi(?string $soloTipo = null): array
    {
        $esquemas = [];

        foreach ($this->herramientas as $herramienta) {
            if ($soloTipo !== null && $herramienta->tipo() !== $soloTipo) {
                continue;
            }

            $esquemas[] = [
                'type' => 'function',
                'function' => [
                    'name' => $herramienta->nombre(),
                    'description' => $herramienta->descripcion(),
                    'parameters' => $herramienta->esquemaParametros(),
                ],
            ];
        }

        return $esquemas;
    }
}
