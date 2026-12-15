<?php

namespace App\Services\Ia\Proveedores;

use App\Services\Ia\DTOs\SolicitudIa;
use App\Services\Ia\ObservabilidadLimitesIaService;

class OpenRouterAdapter extends OpenAiCompatibleAdapter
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
        return 'openrouter';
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
        $base = config('ia.proveedores.openrouter', []);

        return array_merge(is_array($base) ? $base : [], $this->configuracion);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    protected function cabecerasAdicionales(array $config): array
    {
        $cabeceras = [];

        $referer = trim((string) ($config['referer'] ?? ''));
        if ($referer !== '') {
            $cabeceras['HTTP-Referer'] = $referer;
        }

        $titulo = trim((string) ($config['titulo'] ?? ''));
        if ($titulo !== '') {
            $cabeceras['X-Title'] = $titulo;
        }

        return $cabeceras;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    protected function enriquecerPayload(array $payload, SolicitudIa $solicitud, array $config): array
    {
        $modelosFallback = $this->normalizarModelos($config['modelos_fallback_nativos'] ?? []);

        if ($modelosFallback === []) {
            $usarFallbackNativo = filter_var(
                $config['usar_fallback_nativo'] ?? false,
                FILTER_VALIDATE_BOOLEAN
            );

            if ($usarFallbackNativo) {
                $modelosFallback = $this->normalizarModelos($config['modelos_fallback'] ?? []);
            }
        }

        if ($modelosFallback === []) {
            return $payload;
        }

        $modeloPrincipal = trim((string) ($payload['model'] ?? ''));
        $modelos = $modeloPrincipal !== ''
            ? array_merge([$modeloPrincipal], $modelosFallback)
            : $modelosFallback;

        $payload['models'] = array_values(array_unique($modelos));

        return $payload;
    }

    /**
     * @return array<int, string>
     */
    private function normalizarModelos(mixed $valor): array
    {
        $items = is_array($valor)
            ? $valor
            : explode(',', (string) $valor);

        return array_values(array_unique(array_filter(
            array_map(
                static fn (mixed $item): string => is_scalar($item) ? trim((string) $item) : '',
                $items
            ),
            static fn (string $modelo): bool => $modelo !== ''
        )));
    }
}
