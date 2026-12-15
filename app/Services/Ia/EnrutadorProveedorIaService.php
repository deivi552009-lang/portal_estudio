<?php

namespace App\Services\Ia;

use App\Models\IaConsumo;
use App\Services\Ia\Contratos\ProveedorIaInterface;
use App\Services\Ia\DTOs\RespuestaIa;
use App\Services\Ia\DTOs\SolicitudIa;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;

class EnrutadorProveedorIaService implements ProveedorIaInterface
{
    /**
     * @var array<string, ProveedorIaInterface>
     */
    private array $proveedores = [];

    /**
     * @param  iterable<int|string, ProveedorIaInterface>  $proveedores
     */
    public function __construct(iterable $proveedores = [])
    {
        foreach ($proveedores as $adaptador) {
            if ($adaptador instanceof ProveedorIaInterface) {
                $this->registrarProveedor($adaptador);
            }
        }
    }

    public function registrarProveedor(ProveedorIaInterface $adaptador): self
    {
        $nombre = strtolower(trim($adaptador->nombre()));

        if ($nombre !== '') {
            $this->proveedores[$nombre] = $adaptador;
        }

        return $this;
    }

    public function obtenerProveedor(string $nombre): ?ProveedorIaInterface
    {
        $clave = strtolower(trim($nombre));

        return $this->proveedores[$clave] ?? null;
    }

    /**
     * @return array<string, ProveedorIaInterface>
     */
    public function proveedoresRegistrados(): array
    {
        return $this->proveedores;
    }

    public function nombre(): string
    {
        $principal = strtolower(trim((string) config('ia.proveedor_principal', 'deepseek')));

        return $principal !== '' ? $principal : 'deepseek';
    }

    public function soportaHerramientas(): bool
    {
        return $this->soportaHerramientasParaProveedor($this->nombre());
    }

    public function soportaHerramientasParaProveedor(string $proveedor): bool
    {
        $adaptador = $this->obtenerProveedor($proveedor);

        return $adaptador?->soportaHerramientas() ?? true;
    }

    /**
     * Resuelve el proveedor, modelo principal y modelos de fallback intra-proveedor para una operación.
     *
     * @return array{proveedor: string, modelo: string, modelos_fallback: array<int, string>}
     */
    public function resolverRutaParaOperacion(string $tipoOperacion): array
    {
        $proveedorPrincipal = $this->nombre();
        $rutaConfigurada = config("ia.rutas_por_operacion.{$tipoOperacion}");
        $ruta = is_array($rutaConfigurada) ? $rutaConfigurada : [];

        $proveedorRuta = strtolower(trim((string) ($ruta['proveedor'] ?? '')));
        $proveedor = $proveedorRuta !== '' ? $proveedorRuta : $proveedorPrincipal;

        $modeloRuta = trim((string) ($ruta['modelo'] ?? ''));
        $modeloProveedor = trim((string) config("ia.proveedores.{$proveedor}.modelo", ''));

        if ($modeloRuta !== '') {
            $modelo = $modeloRuta;
        } elseif ($proveedor !== $proveedorPrincipal) {
            $modelo = $modeloProveedor;
        } else {
            $modeloOperacion = trim((string) config("ia.modelos_por_operacion.{$tipoOperacion}", ''));

            if (
                $modeloOperacion !== ''
                && ! $this->esModeloPorDefectoDeOtroProveedor($modeloOperacion, $proveedor, $modeloProveedor)
            ) {
                $modelo = $modeloOperacion;
            } else {
                $modelo = $modeloProveedor;
            }
        }

        if ($modelo === '') {
            $modelo = 'deepseek-chat';
        }

        $modelosFallbackRuta = $this->normalizarLista($ruta['modelos_fallback'] ?? []);
        $modelosFallback = $modelosFallbackRuta !== []
            ? $modelosFallbackRuta
            : $this->normalizarLista(config("ia.proveedores.{$proveedor}.modelos_fallback", []));

        $modelosFallback = array_values(array_filter(
            $modelosFallback,
            static fn (string $candidato): bool => $candidato !== $modelo
        ));

        return [
            'proveedor' => $proveedor,
            'modelo' => $modelo,
            'modelos_fallback' => $modelosFallback,
        ];
    }

    public function enviar(SolicitudIa $solicitud): RespuestaIa
    {
        $ruta = $this->resolverRutaParaOperacion($solicitud->tipoOperacion);
        $proveedorPrincipal = $ruta['proveedor'];
        $modeloSolicitado = trim($solicitud->modelo);
        $modeloInicial = $modeloSolicitado !== '' ? $modeloSolicitado : $ruta['modelo'];

        if (! isset($this->proveedores[$proveedorPrincipal])) {
            throw new ErrorProveedorIaException(
                mensaje: "El proveedor de IA '{$proveedorPrincipal}' no está registrado en el enrutador.",
                categoria: ErrorProveedorIaException::CATEGORIA_DEFINITIVO,
                proveedor: $proveedorPrincipal,
                codigoError: 'configuracion_invalida',
                modelo: $modeloInicial !== '' ? $modeloInicial : null,
            );
        }

        $candidatos = $this->construirCandidatos($modeloInicial, $ruta);
        $maxIntentos = max(1, (int) config('ia.reintentos.max_intentos_totales', 4));

        /** @var array<int, array<string, mixed>> $intentos */
        $intentos = [];
        /** @var array<string, bool> $proveedoresSinSaldo */
        $proveedoresSinSaldo = [];
        $intentosEjecutados = 0;
        $ultimoError = null;

        foreach ($candidatos as $indice => $candidato) {
            $proveedorNombre = $candidato['proveedor'];
            $modeloNombre = $candidato['modelo'];

            if (isset($proveedoresSinSaldo[$proveedorNombre])) {
                continue;
            }

            if ($intentosEjecutados >= $maxIntentos) {
                break;
            }

            $adaptador = $this->proveedores[$proveedorNombre] ?? null;
            if (! $adaptador instanceof ProveedorIaInterface) {
                continue;
            }

            $solicitudCandidato = new SolicitudIa(
                mensajes: $solicitud->mensajes,
                modelo: $modeloNombre,
                tipoOperacion: $solicitud->tipoOperacion,
                herramientas: $solicitud->herramientas,
                temperatura: $solicitud->temperatura,
                maxTokens: $solicitud->maxTokens,
                metadatos: $solicitud->metadatos,
            );

            $intentosEjecutados++;
            $inicioNs = hrtime(true);

            try {
                $respuesta = $adaptador->enviar($solicitudCandidato);
                $latenciaMs = max(0, (int) round((hrtime(true) - $inicioNs) / 1_000_000));

                $proveedorFinal = $respuesta->proveedor !== '' ? $respuesta->proveedor : $proveedorNombre;
                $modeloFinal = $respuesta->modelo !== '' ? $respuesta->modelo : $modeloNombre;

                $esFallbackNativo = $this->usaFallbackNativo($proveedorNombre)
                    && $modeloFinal !== $modeloNombre
                    && in_array($modeloFinal, $this->modelosFallbackNativosPara($proveedorNombre), true);

                $intentosExito = $respuesta->intentos !== []
                    ? $respuesta->intentos
                    : [
                        [
                            'proveedor' => $proveedorFinal,
                            'modelo' => $modeloFinal,
                            'estado' => IaConsumo::ESTADO_EXITOSO,
                            'http_status' => null,
                            'latencia_ms' => $respuesta->latenciaMs > 0 ? $respuesta->latenciaMs : $latenciaMs,
                        ],
                    ];

                return new RespuestaIa(
                    contenido: $respuesta->contenido,
                    proveedor: $proveedorFinal,
                    modelo: $modeloFinal,
                    uso: $respuesta->uso,
                    latenciaMs: $respuesta->latenciaMs > 0 ? $respuesta->latenciaMs : $latenciaMs,
                    llamadasHerramientas: $respuesta->llamadasHerramientas,
                    finishReason: $respuesta->finishReason,
                    esFallback: count($intentos) > 0 || $esFallbackNativo,
                    intentos: array_merge($intentos, $intentosExito),
                );
            } catch (ErrorProveedorIaException $e) {
                $latenciaMs = max(0, (int) round((hrtime(true) - $inicioNs) / 1_000_000));
                $proveedorError = strtolower(trim($e->proveedor ?: $proveedorNombre));
                $modeloError = $e->modelo ?: $modeloNombre;

                $intentos[] = ErrorProveedorIaException::sanearArreglo([
                    'proveedor' => $proveedorError,
                    'modelo' => $modeloError,
                    'estado' => IaConsumo::ESTADO_FALLIDO,
                    'categoria' => $e->categoria,
                    'codigo_error' => $e->codigoError,
                    'http_status' => $e->httpStatus,
                    'latencia_ms' => $latenciaMs,
                    'mensaje' => $e->getMessage(),
                ]);

                $ultimoError = $e;

                if ($e->esDefinitivo()) {
                    throw $this->enriquecerExcepcionConIntentos(
                        error: $e,
                        proveedor: $proveedorError,
                        modelo: $modeloError,
                        intentos: $intentos,
                    );
                }

                if ($e->esSaldoAgotado()) {
                    $proveedoresSinSaldo[$proveedorError] = true;

                    $hayProveedorIndependiente = $this->existeProveedorIndependienteDisponible(
                        candidatos: $candidatos,
                        desdeIndice: $indice + 1,
                        proveedoresSinSaldo: $proveedoresSinSaldo,
                    );

                    if (! $hayProveedorIndependiente || $intentosEjecutados >= $maxIntentos) {
                        throw new ErrorProveedorIaException(
                            mensaje: "El servicio de IA no está disponible porque {$proveedorError} agotó su saldo y no existe otro proveedor independiente disponible.",
                            categoria: ErrorProveedorIaException::CATEGORIA_SALDO_AGOTADO,
                            proveedor: $proveedorError,
                            codigoError: 'saldo_agotado',
                            httpStatus: $e->httpStatus,
                            modelo: $modeloError,
                            code: $e->getCode(),
                            previous: $e,
                            intentos: $intentos,
                        );
                    }
                }
            }
        }

        if ($ultimoError !== null) {
            throw $this->enriquecerExcepcionConIntentos(
                error: $ultimoError,
                proveedor: $ultimoError->proveedor ?: $proveedorPrincipal,
                modelo: $ultimoError->modelo ?: $modeloInicial,
                intentos: $intentos,
            );
        }

        throw new ErrorProveedorIaException(
            mensaje: 'No hay proveedores o modelos configurados para procesar la solicitud de IA.',
            categoria: ErrorProveedorIaException::CATEGORIA_DEFINITIVO,
            proveedor: $proveedorPrincipal,
            codigoError: 'configuracion_invalida',
            modelo: $modeloInicial !== '' ? $modeloInicial : null,
            intentos: $intentos,
        );
    }

    /**
     * Construye la lista ordenada de candidatos (principal, Nivel 1 intra-proveedor y Nivel 2 entre proveedores).
     *
     * @param  array{proveedor: string, modelo: string, modelos_fallback: array<int, string>}  $ruta
     * @return array<int, array{proveedor: string, modelo: string}>
     */
    private function construirCandidatos(string $modeloPrincipal, array $ruta): array
    {
        $candidatos = [];
        $vistos = [];

        $agregar = static function (string $proveedor, string $modelo) use (&$candidatos, &$vistos): void {
            $prov = strtolower(trim($proveedor));
            $mod = trim($modelo);

            if ($prov === '' || $mod === '') {
                return;
            }

            $clave = "{$prov}::{$mod}";
            if (isset($vistos[$clave])) {
                return;
            }

            $vistos[$clave] = true;
            $candidatos[] = [
                'proveedor' => $prov,
                'modelo' => $mod,
            ];
        };

        $proveedorPrincipal = $ruta['proveedor'];

        // Candidato principal
        $agregar($proveedorPrincipal, $modeloPrincipal);

        // Nivel 1: modelos alternativos dentro del mismo proveedor (omitir los ya cubiertos por fallback nativo)
        $modelosNativosPrincipal = $this->usaFallbackNativo($proveedorPrincipal)
            ? $this->modelosFallbackNativosPara($proveedorPrincipal)
            : [];

        foreach ($ruta['modelos_fallback'] as $modeloAlternativo) {
            if (in_array($modeloAlternativo, $modelosNativosPrincipal, true)) {
                continue;
            }

            $agregar($proveedorPrincipal, $modeloAlternativo);
        }

        // Nivel 2: proveedores independientes configurados en cadena_fallback
        $cadenaFallback = $this->normalizarLista(config('ia.cadena_fallback', []), minusculas: true);

        foreach ($cadenaFallback as $proveedorFallback) {
            if (
                $proveedorFallback === $proveedorPrincipal
                || ! isset($this->proveedores[$proveedorFallback])
                || ! $this->proveedorFallbackDisponible($proveedorFallback)
            ) {
                continue;
            }

            $modeloFallbackPrincipal = trim((string) config("ia.proveedores.{$proveedorFallback}.modelo", ''));
            if ($modeloFallbackPrincipal !== '') {
                $agregar($proveedorFallback, $modeloFallbackPrincipal);
            }

            if ($this->usaFallbackNativo($proveedorFallback)) {
                continue;
            }

            $modelosFallbackNivel2 = $this->normalizarLista(
                config("ia.proveedores.{$proveedorFallback}.modelos_fallback", [])
            );

            foreach ($modelosFallbackNivel2 as $modeloNivel2) {
                $agregar($proveedorFallback, $modeloNivel2);
            }
        }

        return $candidatos;
    }

    /**
     * @param  array<int, array{proveedor: string, modelo: string}>  $candidatos
     * @param  array<string, bool>  $proveedoresSinSaldo
     */
    private function existeProveedorIndependienteDisponible(
        array $candidatos,
        int $desdeIndice,
        array $proveedoresSinSaldo
    ): bool {
        $total = count($candidatos);

        for ($i = $desdeIndice; $i < $total; $i++) {
            $proveedor = $candidatos[$i]['proveedor'];

            if (! isset($proveedoresSinSaldo[$proveedor]) && isset($this->proveedores[$proveedor])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, mixed>>  $intentos
     */
    private function enriquecerExcepcionConIntentos(
        ErrorProveedorIaException $error,
        string $proveedor,
        ?string $modelo,
        array $intentos
    ): ErrorProveedorIaException {
        return new ErrorProveedorIaException(
            mensaje: $error->getMessage(),
            categoria: $error->categoria,
            proveedor: $proveedor,
            codigoError: $error->codigoError,
            httpStatus: $error->httpStatus,
            modelo: $modelo,
            code: $error->getCode(),
            previous: $error,
            intentos: $intentos,
        );
    }

    private function esModeloPorDefectoDeOtroProveedor(
        string $modeloOperacion,
        string $proveedorActual,
        string $modeloProveedorActual
    ): bool {
        if ($modeloProveedorActual === '' || $modeloOperacion === $modeloProveedorActual) {
            return false;
        }

        $proveedores = config('ia.proveedores', []);
        if (! is_array($proveedores)) {
            return false;
        }

        foreach ($proveedores as $nombre => $conf) {
            if (! is_string($nombre) || strtolower(trim($nombre)) === $proveedorActual || ! is_array($conf)) {
                continue;
            }

            $modeloOtro = trim((string) ($conf['modelo'] ?? ''));
            if ($modeloOtro !== '' && $modeloOperacion === $modeloOtro) {
                return true;
            }
        }

        return false;
    }

    private function usaFallbackNativo(string $proveedor): bool
    {
        return filter_var(
            config("ia.proveedores.{$proveedor}.usar_fallback_nativo", false),
            FILTER_VALIDATE_BOOLEAN
        );
    }

    /**
     * @return array<int, string>
     */
    private function modelosFallbackNativosPara(string $proveedor): array
    {
        $nativos = $this->normalizarLista(
            config("ia.proveedores.{$proveedor}.modelos_fallback_nativos", [])
        );

        if ($nativos !== []) {
            return $nativos;
        }

        return $this->normalizarLista(
            config("ia.proveedores.{$proveedor}.modelos_fallback", [])
        );
    }

    private function proveedorFallbackDisponible(string $proveedor): bool
    {
        $configProveedor = config("ia.proveedores.{$proveedor}");

        if (! is_array($configProveedor) || ! array_key_exists('api_key', $configProveedor)) {
            return true;
        }

        return trim((string) ($configProveedor['api_key'] ?? '')) !== '';
    }

    /**
     * @return array<int, string>
     */
    private function normalizarLista(mixed $valor, bool $minusculas = false): array
    {
        $items = is_array($valor)
            ? $valor
            : explode(',', (string) $valor);

        return array_values(array_unique(array_filter(
            array_map(
                static function (mixed $item) use ($minusculas): string {
                    if (! is_scalar($item)) {
                        return '';
                    }

                    $limpio = trim((string) $item);

                    return $minusculas ? strtolower($limpio) : $limpio;
                },
                $items
            ),
            static fn (string $item): bool => $item !== ''
        )));
    }
}
