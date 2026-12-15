<?php

namespace App\Services\Ia\DTOs;

use App\Services\Ia\Excepciones\ErrorProveedorIaException;

readonly class ResultadoEvaluacionLimiteIa
{
    public const ACCION_PERMITIR = 'permitir';

    public const ACCION_BLOQUEAR = 'bloquear';

    public const ACCION_ALERTAR = 'alertar';

    public string $accion;

    public ?string $codigoError;

    public ?string $mensajeSeguro;

    public function __construct(
        public bool $permitido = true,
        string $accion = self::ACCION_PERMITIR,
        ?string $codigoError = null,
        ?string $mensajeSeguro = null,
    ) {
        $accionNormalizada = strtolower(trim($accion));

        if (! in_array($accionNormalizada, [
            self::ACCION_PERMITIR,
            self::ACCION_BLOQUEAR,
            self::ACCION_ALERTAR,
        ], true)) {
            $accionNormalizada = $permitido
                ? self::ACCION_PERMITIR
                : self::ACCION_BLOQUEAR;
        }

        $this->accion = $accionNormalizada;

        $codigoLimpio = $codigoError !== null ? trim($codigoError) : '';
        $this->codigoError = $codigoLimpio !== '' ? mb_substr($codigoLimpio, 0, 60) : null;

        $mensajeLimpio = $mensajeSeguro !== null
            ? trim(ErrorProveedorIaException::sanearMensaje($mensajeSeguro))
            : '';
        $this->mensajeSeguro = $mensajeLimpio !== '' ? $mensajeLimpio : null;
    }

    public static function permitir(): self
    {
        return new self(
            permitido: true,
            accion: self::ACCION_PERMITIR,
        );
    }

    public static function bloquear(
        string $mensajeSeguro,
        string $codigoError = 'politica_limite_superada'
    ): self {
        return new self(
            permitido: false,
            accion: self::ACCION_BLOQUEAR,
            codigoError: $codigoError,
            mensajeSeguro: $mensajeSeguro,
        );
    }

    public static function alertar(
        string $mensajeSeguro,
        string $codigoError = 'politica_limite_superada'
    ): self {
        return new self(
            permitido: true,
            accion: self::ACCION_ALERTAR,
            codigoError: $codigoError,
            mensajeSeguro: $mensajeSeguro,
        );
    }
}
