<?php

namespace App\Services\Ia\Excepciones;

use RuntimeException;
use Throwable;

class ErrorProveedorIaException extends RuntimeException
{
    public const CATEGORIA_RECUPERABLE = 'recuperable';

    public const CATEGORIA_SALDO_AGOTADO = 'saldo_agotado';

    public const CATEGORIA_DEFINITIVO = 'definitivo';

    public const CATEGORIAS = [
        self::CATEGORIA_RECUPERABLE,
        self::CATEGORIA_SALDO_AGOTADO,
        self::CATEGORIA_DEFINITIVO,
    ];

    public readonly string $categoria;

    public readonly ?string $proveedor;

    public readonly ?string $modelo;

    public readonly ?string $codigoError;

    public readonly ?int $httpStatus;

    /**
     * @var array<int, array<string, mixed>>
     */
    public readonly array $intentos;

    /**
     * @param  array<int, array<string, mixed>>  $intentos
     */
    public function __construct(
        string $mensaje,
        string $categoria = self::CATEGORIA_DEFINITIVO,
        ?string $proveedor = null,
        ?string $codigoError = null,
        ?int $httpStatus = null,
        ?string $modelo = null,
        int $code = 0,
        ?Throwable $previous = null,
        array $intentos = [],
    ) {
        $this->categoria = in_array($categoria, self::CATEGORIAS, true)
            ? $categoria
            : self::CATEGORIA_DEFINITIVO;
        $this->proveedor = $proveedor;
        $this->modelo = $modelo;
        $this->codigoError = $codigoError;
        $this->httpStatus = $httpStatus;
        $this->intentos = self::sanearArreglo($intentos);

        parent::__construct(
            self::sanearMensaje($mensaje),
            $code,
            $previous
        );
    }

    public function esRecuperable(): bool
    {
        return $this->categoria === self::CATEGORIA_RECUPERABLE;
    }

    public function esSaldoAgotado(): bool
    {
        return $this->categoria === self::CATEGORIA_SALDO_AGOTADO;
    }

    public function esDefinitivo(): bool
    {
        return $this->categoria === self::CATEGORIA_DEFINITIVO;
    }

    /**
     * Elimina posibles API keys o tokens Bearer del mensaje de error.
     */
    public static function sanearMensaje(string $mensaje): string
    {
        $saneado = preg_replace(
            '/Bearer\s+[A-Za-z0-9._\-~+\/=]+/i',
            'Bearer [REDACTADO]',
            $mensaje
        ) ?? $mensaje;

        $saneado = preg_replace(
            '/\bsk-[A-Za-z0-9_\-]{4,}/i',
            '[API_KEY_REDACTADA]',
            $saneado
        ) ?? $saneado;

        $saneado = preg_replace(
            '/\b(x-api-key|api[_-]?key|apikey|access_token|auth_token|secret_key)\s*[:=]\s*["\']?[^\s"\',;&]+["\']?/i',
            '$1=[REDACTADO]',
            $saneado
        ) ?? $saneado;

        return $saneado;
    }

    /**
     * Redacta claves sensibles y tokens dentro de arreglos de contexto o intentos.
     *
     * @param  array<array-key, mixed>  $datos
     * @return array<array-key, mixed>
     */
    public static function sanearArreglo(array $datos): array
    {
        $resultado = [];

        foreach ($datos as $clave => $valor) {
            if (
                is_string($clave)
                && preg_match(
                    '/(?:api[_-]?key|apikey|secret|password|authorization|credenciales|private_key|^(?:access_|auth_|bearer_|refresh_)?token$)/i',
                    $clave
                ) === 1
            ) {
                $resultado[$clave] = '[REDACTADO]';

                continue;
            }

            if (is_array($valor)) {
                $resultado[$clave] = self::sanearArreglo($valor);

                continue;
            }

            if (is_string($valor)) {
                $resultado[$clave] = self::sanearMensaje($valor);

                continue;
            }

            $resultado[$clave] = $valor;
        }

        return $resultado;
    }
}
