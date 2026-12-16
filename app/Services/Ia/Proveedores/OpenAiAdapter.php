<?php

namespace App\Services\Ia\Proveedores;

use App\Services\Ia\DTOs\SolicitudIa;
use App\Services\Ia\ObservabilidadLimitesIaService;

class OpenAiAdapter extends OpenAiCompatibleAdapter
{
    /**
     * Niveles de razonamiento válidos en la API de OpenAI para modelos de razonamiento / GPT-6.
     *
     * @var array<int, string>
     */
    private const NIVELES_RAZONAMIENTO = ['none', 'low', 'medium', 'high', 'xhigh', 'max'];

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
        return 'openai';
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
        $base = config('ia.proveedores.openai', []);

        return array_merge(is_array($base) ? $base : [], $this->configuracion);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    protected function cabecerasAdicionales(array $config): array
    {
        $cabeceras = [];

        $organization = trim((string) ($config['organization'] ?? ''));
        if ($organization !== '') {
            $cabeceras['OpenAI-Organization'] = $organization;
        }

        $project = trim((string) ($config['project'] ?? ''));
        if ($project !== '') {
            $cabeceras['OpenAI-Project'] = $project;
        }

        return $cabeceras;
    }

    /**
     * Ajusta el payload para compatibilidad con OpenAI Chat Completions (incluyendo gpt-6-luna):
     * - Usa `max_completion_tokens` en lugar del parámetro legado `max_tokens`.
     * - Configura `reasoning_effort` (`none` cuando hay herramientas activas en Chat Completions
     *   para evitar rechazos de la API en modelos GPT-6 / razonamiento).
     * - Omite `temperature` cuando el esfuerzo de razonamiento es distinto de `none`.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    protected function enriquecerPayload(array $payload, SolicitudIa $solicitud, array $config): array
    {
        $modelo = strtolower(trim((string) ($payload['model'] ?? '')));

        if (array_key_exists('max_tokens', $payload)) {
            $payload['max_completion_tokens'] = $payload['max_tokens'];
            unset($payload['max_tokens']);
        }

        if (! $this->esModeloConRazonamiento($modelo)) {
            return $payload;
        }

        $esfuerzoConfigurado = $this->normalizarEsfuerzoRazonamiento($config['reasoning_effort'] ?? null);
        $tieneHerramientas = ! empty($payload['tools']);

        if ($tieneHerramientas) {
            // En Chat Completions, gpt-6-luna requiere reasoning_effort = "none" para tool calling.
            $esfuerzoFinal = 'none';
        } else {
            $esfuerzoFinal = $esfuerzoConfigurado ?? 'none';
        }

        $payload['reasoning_effort'] = $esfuerzoFinal;

        if ($esfuerzoFinal !== 'none') {
            unset($payload['temperature']);
        }

        return $payload;
    }

    private function esModeloConRazonamiento(string $modelo): bool
    {
        if ($modelo === '') {
            return false;
        }

        return (bool) preg_match('/^(?:gpt-6|gpt-5|o1|o3|o4)(?:$|-|\.)/', $modelo);
    }

    private function normalizarEsfuerzoRazonamiento(mixed $valor): ?string
    {
        if (! is_string($valor)) {
            return null;
        }

        $limpio = strtolower(trim($valor));

        return in_array($limpio, self::NIVELES_RAZONAMIENTO, true) ? $limpio : null;
    }
}
