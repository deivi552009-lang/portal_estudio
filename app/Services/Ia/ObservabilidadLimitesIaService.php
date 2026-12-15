<?php

namespace App\Services\Ia;

use App\Models\Docente;
use App\Models\IaConsumo;
use App\Models\IaConversacion;
use App\Models\IaMensaje;
use App\Services\Ia\Contratos\EvaluadorPoliticaLimitesIaInterface;
use App\Services\Ia\DTOs\RespuestaIa;
use App\Services\Ia\DTOs\ResultadoEvaluacionLimiteIa;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;

class ObservabilidadLimitesIaService
{
    public const ZONA_HORARIA = 'America/Bogota';

    /**
     * @var array<int, EvaluadorPoliticaLimitesIaInterface>
     */
    private array $evaluadoresPolitica = [];

    /**
     * @param  iterable<int|string, EvaluadorPoliticaLimitesIaInterface>  $evaluadoresPolitica
     */
    public function __construct(iterable $evaluadoresPolitica = [])
    {
        foreach ($evaluadoresPolitica as $evaluador) {
            if ($evaluador instanceof EvaluadorPoliticaLimitesIaInterface) {
                $this->registrarEvaluadorPolitica($evaluador);
            }
        }
    }

    public function registrarEvaluadorPolitica(EvaluadorPoliticaLimitesIaInterface $evaluador): self
    {
        if (! in_array($evaluador, $this->evaluadoresPolitica, true)) {
            $this->evaluadoresPolitica[] = $evaluador;
        }

        return $this;
    }

    /**
     * @return array<int, EvaluadorPoliticaLimitesIaInterface>
     */
    public function evaluadoresPolitica(): array
    {
        return $this->evaluadoresPolitica;
    }

    /**
     * Calcula el costo estimado en USD usando las tarifas locales configuradas por modelo.
     *
     * @return array{costo_usd: ?float, fuente_precio: string}
     */
    public function calcularCostoEstimado(
        string $modelo,
        ?int $tokensEntrada,
        ?int $tokensSalida
    ): array {
        $tarifas = config('ia.tarifas_locales_usd_por_millon', []);
        $modeloNormalizado = trim($modelo);

        if (
            $modeloNormalizado === ''
            || ! is_array($tarifas)
            || ! is_array($tarifas[$modeloNormalizado] ?? null)
            || ($tokensEntrada === null && $tokensSalida === null)
        ) {
            return [
                'costo_usd' => null,
                'fuente_precio' => IaConsumo::FUENTE_NO_DISPONIBLE,
            ];
        }

        $tarifa = $tarifas[$modeloNormalizado];
        $tarifaEntrada = is_numeric($tarifa['entrada'] ?? null)
            ? max(0.0, (float) $tarifa['entrada'])
            : null;
        $tarifaSalida = is_numeric($tarifa['salida'] ?? null)
            ? max(0.0, (float) $tarifa['salida'])
            : null;

        if ($tarifaEntrada === null && $tarifaSalida === null) {
            return [
                'costo_usd' => null,
                'fuente_precio' => IaConsumo::FUENTE_NO_DISPONIBLE,
            ];
        }

        $costoEntrada = ($tokensEntrada !== null && $tarifaEntrada !== null)
            ? (max(0, $tokensEntrada) / 1_000_000) * $tarifaEntrada
            : 0.0;

        $costoSalida = ($tokensSalida !== null && $tarifaSalida !== null)
            ? (max(0, $tokensSalida) / 1_000_000) * $tarifaSalida
            : 0.0;

        return [
            'costo_usd' => round($costoEntrada + $costoSalida, 6),
            'fuente_precio' => IaConsumo::FUENTE_ESTIMADO_LOCAL,
        ];
    }

    /**
     * Suma el consumo exitoso en USD dentro del periodo configurado (America/Bogota).
     */
    public function consumoActualPeriodo(?Docente $docente = null): float
    {
        [$inicioUtc, $finUtc] = $this->rangoPeriodoUtc($this->periodoConfigurado());

        $consulta = IaConsumo::query()
            ->where('estado', IaConsumo::ESTADO_EXITOSO)
            ->whereNotNull('costo_usd')
            ->whereBetween('created_at', [$inicioUtc, $finUtc]);

        if ($docente !== null) {
            $consulta->delDocente($docente);
        }

        return round((float) $consulta->sum('costo_usd'), 6);
    }

    /**
     * Coordina en orden estricto los límites previos a un turno del usuario:
     * 1) Validación rápida de rate limit (sin consumir hit ni consultar presupuesto si ya está saturado),
     * 2) Presupuesto temporal global,
     * 3) Límites ampliados/políticas por docente,
     * 4) Registro del hit de rate limit únicamente cuando todas las validaciones pasan.
     *
     * @return array{permitido: bool, alerta: ?string, alertas: array<int, string>}
     *
     * @throws ErrorProveedorIaException
     */
    public function verificarLimitesAntesDeTurno(
        Docente $docente,
        string $tipoOperacion,
        string $proveedor,
        string $modelo,
        ?IaConversacion $conversacion = null
    ): array {
        $contextoRateLimit = $this->asegurarDentroDeRateLimitDocente(
            docente: $docente,
            tipoOperacion: $tipoOperacion,
            proveedor: $proveedor,
            modelo: $modelo,
            conversacion: $conversacion,
        );

        $estadoGlobal = $this->verificarPresupuestoTemporal(
            docente: $docente,
            tipoOperacion: $tipoOperacion,
            proveedor: $proveedor,
            modelo: $modelo,
            conversacion: $conversacion,
        );

        $estadoDocente = $this->verificarLimitesAmpliadosDocente(
            docente: $docente,
            tipoOperacion: $tipoOperacion,
            proveedor: $proveedor,
            modelo: $modelo,
            conversacion: $conversacion,
            soloCostoUsd: false,
        );

        $this->registrarHitRateLimitDocente($contextoRateLimit);

        $alertas = $this->combinarAlertas(
            $estadoGlobal['alerta'] ?? null,
            ...($estadoDocente['alertas'] ?? []),
        );

        return [
            'permitido' => true,
            'alerta' => $alertas !== [] ? implode(' ', $alertas) : null,
            'alertas' => $alertas,
        ];
    }

    /**
     * Evalúa únicamente límites de presupuesto (global y por docente en USD) en rondas internas de tool calling,
     * sin volver a consumir cuota de rate limit ni límites de conteo por turno.
     *
     * @return array{permitido: bool, alerta: ?string, alertas: array<int, string>}
     *
     * @throws ErrorProveedorIaException
     */
    public function verificarLimitesEnRondaAdicional(
        Docente $docente,
        string $tipoOperacion,
        string $proveedor,
        string $modelo,
        ?IaConversacion $conversacion = null
    ): array {
        $estadoGlobal = $this->verificarPresupuestoTemporal(
            docente: $docente,
            tipoOperacion: $tipoOperacion,
            proveedor: $proveedor,
            modelo: $modelo,
            conversacion: $conversacion,
        );

        $estadoDocente = $this->verificarLimitesAmpliadosDocente(
            docente: $docente,
            tipoOperacion: $tipoOperacion,
            proveedor: $proveedor,
            modelo: $modelo,
            conversacion: $conversacion,
            soloCostoUsd: true,
        );

        $alertas = $this->combinarAlertas(
            $estadoGlobal['alerta'] ?? null,
            ...($estadoDocente['alertas'] ?? []),
        );

        return [
            'permitido' => true,
            'alerta' => $alertas !== [] ? implode(' ', $alertas) : null,
            'alertas' => $alertas,
        ];
    }

    /**
     * Evalúa el presupuesto técnico temporal antes de llamar al proveedor.
     *
     * @return array{permitido: bool, alerta: ?string, consumido_usd: float, limite_usd: float}
     */
    public function verificarPresupuestoTemporal(
        Docente $docente,
        string $tipoOperacion,
        string $proveedor,
        string $modelo,
        ?IaConversacion $conversacion = null
    ): array {
        $config = config('ia.presupuesto_temporal', []);
        $habilitado = filter_var($config['habilitado'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $limiteUsd = is_numeric($config['limite_usd'] ?? null)
            ? max(0.0, (float) $config['limite_usd'])
            : 5.0;

        if (! $habilitado) {
            return [
                'permitido' => true,
                'alerta' => null,
                'consumido_usd' => 0.0,
                'limite_usd' => $limiteUsd,
            ];
        }

        $consumido = $this->consumoActualPeriodo();
        $periodo = $this->periodoConfigurado();
        $accion = strtolower(trim((string) ($config['accion_al_superar'] ?? 'bloquear')));

        if ($consumido < $limiteUsd) {
            return [
                'permitido' => true,
                'alerta' => null,
                'consumido_usd' => $consumido,
                'limite_usd' => $limiteUsd,
            ];
        }

        if ($accion === 'alertar') {
            return [
                'permitido' => true,
                'alerta' => sprintf(
                    'Se alcanzó el límite de presupuesto %s de IA ($%s / $%s USD).',
                    $periodo,
                    number_format($consumido, 4, '.', ''),
                    number_format($limiteUsd, 2, '.', ''),
                ),
                'consumido_usd' => $consumido,
                'limite_usd' => $limiteUsd,
            ];
        }

        $this->registrarBloqueoLimite(
            docente: $docente,
            tipoOperacion: $tipoOperacion,
            proveedor: $proveedor,
            modelo: $modelo,
            errorCodigo: 'presupuesto_temporal_superado',
            conversacion: $conversacion,
        );

        throw new ErrorProveedorIaException(
            mensaje: "Se alcanzó el límite temporal de presupuesto del asistente de IA ({$periodo}).",
            categoria: ErrorProveedorIaException::CATEGORIA_DEFINITIVO,
            proveedor: $proveedor,
            codigoError: 'presupuesto_temporal_superado',
            httpStatus: null,
            modelo: $modelo,
        );
    }

    /**
     * Evalúa el rate limit anti-abuso por docente (ventanas de 1 minuto y 1 hora).
     * Verifica ambas ventanas antes de registrar hits para evitar consumir cuota innecesariamente.
     *
     * @throws ErrorProveedorIaException
     */
    public function verificarRateLimitDocente(
        Docente $docente,
        string $tipoOperacion,
        string $proveedor,
        string $modelo,
        ?IaConversacion $conversacion = null
    ): void {
        $contextoRateLimit = $this->asegurarDentroDeRateLimitDocente(
            docente: $docente,
            tipoOperacion: $tipoOperacion,
            proveedor: $proveedor,
            modelo: $modelo,
            conversacion: $conversacion,
        );

        $this->registrarHitRateLimitDocente($contextoRateLimit);
    }

    /**
     * Verifica ambas ventanas de rate limit (minuto y hora) sin consumir hits todavía.
     *
     * @return ?array{clave_minuto: string, clave_hora: string, por_hora: int}
     *
     * @throws ErrorProveedorIaException
     */
    private function asegurarDentroDeRateLimitDocente(
        Docente $docente,
        string $tipoOperacion,
        string $proveedor,
        string $modelo,
        ?IaConversacion $conversacion = null
    ): ?array {
        $config = config('ia.rate_limit', []);
        $habilitado = filter_var($config['habilitado'] ?? true, FILTER_VALIDATE_BOOLEAN);

        if (! $habilitado) {
            return null;
        }

        $porMinutoRaw = $config['peticiones_por_minuto'] ?? 20;
        $porMinuto = is_numeric($porMinutoRaw) ? max(1, (int) $porMinutoRaw) : 20;

        $porHoraRaw = $config['peticiones_por_hora'] ?? 120;
        if ($porHoraRaw === null || (is_string($porHoraRaw) && trim($porHoraRaw) === '')) {
            $porHora = 0;
        } elseif (is_numeric($porHoraRaw)) {
            $porHora = max(0, (int) $porHoraRaw);
        } else {
            $porHora = 120;
        }

        $claveMinuto = "ia:docente:{$docente->id}:minuto";
        $claveHora = "ia:docente:{$docente->id}:hora";

        if (RateLimiter::tooManyAttempts($claveMinuto, $porMinuto)) {
            $segundos = max(1, RateLimiter::availableIn($claveMinuto));

            $this->registrarBloqueoLimite(
                docente: $docente,
                tipoOperacion: $tipoOperacion,
                proveedor: $proveedor,
                modelo: $modelo,
                errorCodigo: 'rate_limit_docente',
                conversacion: $conversacion,
            );

            throw new ErrorProveedorIaException(
                mensaje: "Has superado el límite de {$porMinuto} solicitudes por minuto al asistente. Espera aproximadamente {$segundos} segundos antes de intentarlo de nuevo.",
                categoria: ErrorProveedorIaException::CATEGORIA_DEFINITIVO,
                proveedor: $proveedor,
                codigoError: 'rate_limit_docente',
                httpStatus: 429,
                modelo: $modelo,
            );
        }

        if ($porHora > 0 && RateLimiter::tooManyAttempts($claveHora, $porHora)) {
            $segundos = max(1, RateLimiter::availableIn($claveHora));

            $this->registrarBloqueoLimite(
                docente: $docente,
                tipoOperacion: $tipoOperacion,
                proveedor: $proveedor,
                modelo: $modelo,
                errorCodigo: 'rate_limit_docente',
                conversacion: $conversacion,
            );

            throw new ErrorProveedorIaException(
                mensaje: "Has superado el límite de {$porHora} solicitudes por hora al asistente. Espera aproximadamente {$segundos} segundos antes de intentarlo de nuevo.",
                categoria: ErrorProveedorIaException::CATEGORIA_DEFINITIVO,
                proveedor: $proveedor,
                codigoError: 'rate_limit_docente',
                httpStatus: 429,
                modelo: $modelo,
            );
        }

        return [
            'clave_minuto' => $claveMinuto,
            'clave_hora' => $claveHora,
            'por_hora' => $porHora,
        ];
    }

    /**
     * @param  ?array{clave_minuto: string, clave_hora: string, por_hora: int}  $contextoRateLimit
     */
    private function registrarHitRateLimitDocente(?array $contextoRateLimit): void
    {
        if ($contextoRateLimit === null) {
            return;
        }

        RateLimiter::hit($contextoRateLimit['clave_minuto'], 60);

        if ($contextoRateLimit['por_hora'] > 0) {
            RateLimiter::hit($contextoRateLimit['clave_hora'], 3600);
        }
    }

    /**
     * Evalúa límites ampliados por docente/operación y políticas extensibles registradas.
     *
     * @return array{permitido: bool, alerta: ?string, alertas: array<int, string>}
     *
     * @throws ErrorProveedorIaException
     */
    public function verificarLimitesAmpliadosDocente(
        Docente $docente,
        string $tipoOperacion,
        string $proveedor,
        string $modelo,
        ?IaConversacion $conversacion = null,
        bool $soloCostoUsd = false
    ): array {
        $config = config('ia.limites_docente', []);
        $habilitado = filter_var($config['habilitado'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $periodo = strtolower(trim((string) ($config['periodo'] ?? 'mensual'))) === 'diario'
            ? 'diario'
            : 'mensual';
        $accion = strtolower(trim((string) ($config['accion_al_superar'] ?? 'bloquear'))) === 'alertar'
            ? 'alertar'
            : 'bloquear';

        /** @var array<int, string> $alertas */
        $alertas = [];

        if ($habilitado) {
            $maxPeticiones = ! $soloCostoUsd
                ? $this->normalizarTopeEntero($config['max_peticiones_periodo'] ?? null)
                : null;
            $maxOperacion = ! $soloCostoUsd
                ? $this->normalizarTopeEntero($config['max_peticiones_por_operacion'][$tipoOperacion] ?? null)
                : null;
            $maxCostoUsd = $this->normalizarTopeFloat($config['max_costo_usd_periodo'] ?? null);

            if ($maxPeticiones !== null || $maxOperacion !== null || $maxCostoUsd !== null) {
                [$inicioUtc, $finUtc] = $this->rangoPeriodoUtc($periodo);

                $metricas = IaConsumo::query()
                    ->delDocente($docente)
                    ->where('estado', IaConsumo::ESTADO_EXITOSO)
                    ->whereBetween('created_at', [$inicioUtc, $finUtc])
                    ->selectRaw(
                        'COUNT(*) as total_peticiones,
                        COALESCE(SUM(CASE WHEN tipo_operacion = ? THEN 1 ELSE 0 END), 0) as peticiones_operacion,
                        COALESCE(SUM(costo_usd), 0) as costo_total_usd',
                        [$tipoOperacion]
                    )
                    ->first();

                $peticionesActuales = (int) ($metricas->total_peticiones ?? 0);
                $operacionActuales = (int) ($metricas->peticiones_operacion ?? 0);
                $costoActual = round((float) ($metricas->costo_total_usd ?? 0), 6);

                if ($maxPeticiones !== null && $peticionesActuales >= $maxPeticiones) {
                    $alertaPeticiones = $this->procesarIncumplimientoLimiteDocente(
                        docente: $docente,
                        tipoOperacion: $tipoOperacion,
                        proveedor: $proveedor,
                        modelo: $modelo,
                        conversacion: $conversacion,
                        accion: $accion,
                        codigoError: 'limite_peticiones_docente',
                        mensajeBloqueo: "Has alcanzado el límite de {$maxPeticiones} solicitudes al asistente en el período {$periodo} para tu cuenta.",
                        mensajeAlerta: "Se alcanzó el límite de {$maxPeticiones} solicitudes del docente en el período {$periodo} ({$peticionesActuales}/{$maxPeticiones}).",
                    );

                    if ($alertaPeticiones !== null) {
                        $alertas[] = $alertaPeticiones;
                    }
                }

                if ($maxOperacion !== null && $operacionActuales >= $maxOperacion) {
                    $alertaOperacion = $this->procesarIncumplimientoLimiteDocente(
                        docente: $docente,
                        tipoOperacion: $tipoOperacion,
                        proveedor: $proveedor,
                        modelo: $modelo,
                        conversacion: $conversacion,
                        accion: $accion,
                        codigoError: 'limite_operacion_docente',
                        mensajeBloqueo: "Has alcanzado el límite de {$maxOperacion} solicitudes para la operación '{$tipoOperacion}' en el período {$periodo}.",
                        mensajeAlerta: "Se alcanzó el límite de {$maxOperacion} solicitudes de '{$tipoOperacion}' en el período {$periodo} ({$operacionActuales}/{$maxOperacion}).",
                    );

                    if ($alertaOperacion !== null) {
                        $alertas[] = $alertaOperacion;
                    }
                }

                if ($maxCostoUsd !== null) {
                    $limiteUsdComparacion = $maxCostoUsd >= 0.000001
                        ? round($maxCostoUsd, 6)
                        : $maxCostoUsd;

                    if ($costoActual >= $limiteUsdComparacion) {
                        $alertaCosto = $this->procesarIncumplimientoLimiteDocente(
                            docente: $docente,
                            tipoOperacion: $tipoOperacion,
                            proveedor: $proveedor,
                            modelo: $modelo,
                            conversacion: $conversacion,
                            accion: $accion,
                            codigoError: 'presupuesto_docente_superado',
                            mensajeBloqueo: "Has alcanzado el presupuesto de consumo de IA del período {$periodo} asignado a tu cuenta.",
                            mensajeAlerta: sprintf(
                                'Se alcanzó el presupuesto de IA del docente en el período %s ($%s / $%s USD).',
                                $periodo,
                                number_format($costoActual, 4, '.', ''),
                                number_format($maxCostoUsd, 2, '.', ''),
                            ),
                        );

                        if ($alertaCosto !== null) {
                            $alertas[] = $alertaCosto;
                        }
                    }
                }
            }
        }

        if (! $soloCostoUsd && $this->evaluadoresPolitica !== []) {
            foreach ($this->evaluadoresPolitica as $evaluador) {
                $resultado = $evaluador->evaluar(
                    docente: $docente,
                    tipoOperacion: $tipoOperacion,
                    proveedor: $proveedor,
                    modelo: $modelo,
                    conversacion: $conversacion,
                );

                $debeBloquear = $resultado->accion === ResultadoEvaluacionLimiteIa::ACCION_BLOQUEAR
                    || (! $resultado->permitido && $resultado->accion !== ResultadoEvaluacionLimiteIa::ACCION_ALERTAR);

                if ($debeBloquear) {
                    $codigo = $resultado->codigoError ?? 'politica_limite_superada';
                    $mensaje = $resultado->mensajeSeguro
                        ?? 'La solicitud no pudo procesarse porque se alcanzó una política de límite configurada.';

                    $this->registrarBloqueoLimite(
                        docente: $docente,
                        tipoOperacion: $tipoOperacion,
                        proveedor: $proveedor,
                        modelo: $modelo,
                        errorCodigo: $codigo,
                        conversacion: $conversacion,
                    );

                    throw new ErrorProveedorIaException(
                        mensaje: $mensaje,
                        categoria: ErrorProveedorIaException::CATEGORIA_DEFINITIVO,
                        proveedor: $proveedor,
                        codigoError: $codigo,
                        httpStatus: null,
                        modelo: $modelo,
                    );
                }

                if ($resultado->accion === ResultadoEvaluacionLimiteIa::ACCION_ALERTAR) {
                    $alertas[] = $resultado->mensajeSeguro
                        ?? 'Se alcanzó una alerta preventiva configurada en la política de consumo de IA.';
                }
            }
        }

        $alertasUnicas = $this->combinarAlertas(...$alertas);

        return [
            'permitido' => true,
            'alerta' => $alertasUnicas !== [] ? implode(' ', $alertasUnicas) : null,
            'alertas' => $alertasUnicas,
        ];
    }

    /**
     * Genera un resumen operativo de consumo de IA compatible con PostgreSQL y SQLite.
     *
     * @return array{
     *     filtros: array{
     *         desde: ?string,
     *         hasta: ?string,
     *         docente_id: ?int,
     *         proveedor: ?string,
     *         tipo_operacion: ?string
     *     },
     *     totales: array{
     *         llamadas: int,
     *         exitosas: int,
     *         fallidas: int,
     *         bloqueadas_limite: int,
     *         con_fallback: int,
     *         tasa_exito_pct: float,
     *         tasa_fallback_pct: float,
     *         tokens_entrada: int,
     *         tokens_salida: int,
     *         tokens_total: int,
     *         latencia_promedio_ms: float,
     *         latencia_max_ms: int,
     *         costo_total_usd: float
     *     },
     *     costos_por_fuente: array<string, array{llamadas: int, costo_usd: float}>,
     *     por_proveedor_modelo: array<int, array{
     *         proveedor: string,
     *         modelo: string,
     *         llamadas: int,
     *         exitosas: int,
     *         fallidas: int,
     *         con_fallback: int,
     *         tokens_total: int,
     *         costo_usd: float,
     *         latencia_promedio_ms: float
     *     }>,
     *     por_operacion: array<int, array{
     *         tipo_operacion: string,
     *         llamadas: int,
     *         exitosas: int,
     *         bloqueadas_limite: int,
     *         tokens_total: int,
     *         costo_usd: float
     *     }>
     * }
     */
    public function obtenerResumenConsumo(
        ?Carbon $desde = null,
        ?Carbon $hasta = null,
        ?Docente $docente = null,
        ?string $proveedor = null,
        ?string $tipoOperacion = null
    ): array {
        $tzApp = (string) config('app.timezone', 'UTC');
        $desdeQuery = $desde?->copy()->setTimezone($tzApp);
        $hastaQuery = $hasta?->copy()->setTimezone($tzApp);

        $proveedorLimpio = $proveedor !== null ? strtolower(trim($proveedor)) : '';
        $proveedorFiltro = $proveedorLimpio !== '' ? $proveedorLimpio : null;

        $operacionLimpia = $tipoOperacion !== null ? strtolower(trim($tipoOperacion)) : '';
        $operacionFiltro = $operacionLimpia !== '' ? $operacionLimpia : null;

        $baseQuery = IaConsumo::query()
            ->when(
                $desdeQuery !== null && $hastaQuery !== null,
                fn (Builder $q) => $q->whereBetween('created_at', [$desdeQuery, $hastaQuery])
            )
            ->when(
                $desdeQuery !== null && $hastaQuery === null,
                fn (Builder $q) => $q->where('created_at', '>=', $desdeQuery)
            )
            ->when(
                $desdeQuery === null && $hastaQuery !== null,
                fn (Builder $q) => $q->where('created_at', '<=', $hastaQuery)
            )
            ->when($docente !== null, fn (Builder $q) => $q->delDocente($docente))
            ->when($proveedorFiltro !== null, fn (Builder $q) => $q->where('proveedor', $proveedorFiltro))
            ->when($operacionFiltro !== null, fn (Builder $q) => $q->where('tipo_operacion', $operacionFiltro));

        $resumenGlobal = (clone $baseQuery)
            ->selectRaw(
                'COUNT(*) as llamadas,
                COALESCE(SUM(CASE WHEN estado = ? THEN 1 ELSE 0 END), 0) as exitosas,
                COALESCE(SUM(CASE WHEN estado = ? THEN 1 ELSE 0 END), 0) as fallidas,
                COALESCE(SUM(CASE WHEN estado = ? THEN 1 ELSE 0 END), 0) as bloqueadas_limite,
                COALESCE(SUM(CASE WHEN es_fallback = true THEN 1 ELSE 0 END), 0) as con_fallback,
                COALESCE(SUM(tokens_entrada), 0) as tokens_entrada,
                COALESCE(SUM(tokens_salida), 0) as tokens_salida,
                COALESCE(SUM(tokens_total), 0) as tokens_total,
                COALESCE(AVG(latencia_ms), 0) as latencia_promedio_ms,
                COALESCE(MAX(latencia_ms), 0) as latencia_max_ms,
                COALESCE(SUM(costo_usd), 0) as costo_total_usd',
                [
                    IaConsumo::ESTADO_EXITOSO,
                    IaConsumo::ESTADO_FALLIDO,
                    IaConsumo::ESTADO_BLOQUEADO_LIMITE,
                ]
            )
            ->first();

        $llamadas = (int) ($resumenGlobal->llamadas ?? 0);
        $exitosas = (int) ($resumenGlobal->exitosas ?? 0);
        $fallidas = (int) ($resumenGlobal->fallidas ?? 0);
        $bloqueadasLimite = (int) ($resumenGlobal->bloqueadas_limite ?? 0);
        $conFallback = (int) ($resumenGlobal->con_fallback ?? 0);

        $costosPorFuente = [
            IaConsumo::FUENTE_PROVEEDOR_REAL => ['llamadas' => 0, 'costo_usd' => 0.0],
            IaConsumo::FUENTE_ESTIMADO_LOCAL => ['llamadas' => 0, 'costo_usd' => 0.0],
            IaConsumo::FUENTE_NO_DISPONIBLE => ['llamadas' => 0, 'costo_usd' => 0.0],
        ];

        $filasFuente = (clone $baseQuery)
            ->selectRaw('fuente_precio, COUNT(*) as llamadas, COALESCE(SUM(costo_usd), 0) as costo_usd')
            ->groupBy('fuente_precio')
            ->get();

        foreach ($filasFuente as $fila) {
            $fuenteRaw = strtolower(trim((string) ($fila->fuente_precio ?? '')));
            $claveFuente = match ($fuenteRaw) {
                IaConsumo::FUENTE_PROVEEDOR_REAL => IaConsumo::FUENTE_PROVEEDOR_REAL,
                IaConsumo::FUENTE_ESTIMADO_LOCAL, 'estimado_tabla_local' => IaConsumo::FUENTE_ESTIMADO_LOCAL,
                default => IaConsumo::FUENTE_NO_DISPONIBLE,
            };

            $costosPorFuente[$claveFuente]['llamadas'] += (int) ($fila->llamadas ?? 0);

            if ($claveFuente !== IaConsumo::FUENTE_NO_DISPONIBLE) {
                $costosPorFuente[$claveFuente]['costo_usd'] = round(
                    $costosPorFuente[$claveFuente]['costo_usd'] + (float) ($fila->costo_usd ?? 0),
                    6
                );
            }
        }

        $porProveedorModelo = (clone $baseQuery)
            ->selectRaw(
                'proveedor,
                modelo,
                COUNT(*) as llamadas,
                COALESCE(SUM(CASE WHEN estado = ? THEN 1 ELSE 0 END), 0) as exitosas,
                COALESCE(SUM(CASE WHEN estado = ? THEN 1 ELSE 0 END), 0) as fallidas,
                COALESCE(SUM(CASE WHEN es_fallback = true THEN 1 ELSE 0 END), 0) as con_fallback,
                COALESCE(SUM(tokens_total), 0) as tokens_total,
                COALESCE(SUM(costo_usd), 0) as costo_usd,
                COALESCE(AVG(latencia_ms), 0) as latencia_promedio_ms',
                [
                    IaConsumo::ESTADO_EXITOSO,
                    IaConsumo::ESTADO_FALLIDO,
                ]
            )
            ->groupBy('proveedor', 'modelo')
            ->orderByDesc('llamadas')
            ->orderBy('proveedor')
            ->orderBy('modelo')
            ->get()
            ->map(static fn (IaConsumo $fila): array => [
                'proveedor' => (string) $fila->proveedor,
                'modelo' => (string) $fila->modelo,
                'llamadas' => (int) ($fila->llamadas ?? 0),
                'exitosas' => (int) ($fila->exitosas ?? 0),
                'fallidas' => (int) ($fila->fallidas ?? 0),
                'con_fallback' => (int) ($fila->con_fallback ?? 0),
                'tokens_total' => (int) ($fila->tokens_total ?? 0),
                'costo_usd' => round((float) ($fila->costo_usd ?? 0), 6),
                'latencia_promedio_ms' => round((float) ($fila->latencia_promedio_ms ?? 0), 2),
            ])
            ->values()
            ->all();

        $porOperacion = (clone $baseQuery)
            ->selectRaw(
                'tipo_operacion,
                COUNT(*) as llamadas,
                COALESCE(SUM(CASE WHEN estado = ? THEN 1 ELSE 0 END), 0) as exitosas,
                COALESCE(SUM(CASE WHEN estado = ? THEN 1 ELSE 0 END), 0) as bloqueadas_limite,
                COALESCE(SUM(tokens_total), 0) as tokens_total,
                COALESCE(SUM(costo_usd), 0) as costo_usd',
                [
                    IaConsumo::ESTADO_EXITOSO,
                    IaConsumo::ESTADO_BLOQUEADO_LIMITE,
                ]
            )
            ->groupBy('tipo_operacion')
            ->orderByDesc('llamadas')
            ->orderBy('tipo_operacion')
            ->get()
            ->map(static fn (IaConsumo $fila): array => [
                'tipo_operacion' => (string) $fila->tipo_operacion,
                'llamadas' => (int) ($fila->llamadas ?? 0),
                'exitosas' => (int) ($fila->exitosas ?? 0),
                'bloqueadas_limite' => (int) ($fila->bloqueadas_limite ?? 0),
                'tokens_total' => (int) ($fila->tokens_total ?? 0),
                'costo_usd' => round((float) ($fila->costo_usd ?? 0), 6),
            ])
            ->values()
            ->all();

        return [
            'filtros' => [
                'desde' => $desde?->copy()->setTimezone(self::ZONA_HORARIA)->toIso8601String(),
                'hasta' => $hasta?->copy()->setTimezone(self::ZONA_HORARIA)->toIso8601String(),
                'docente_id' => $docente?->id,
                'proveedor' => $proveedorFiltro,
                'tipo_operacion' => $operacionFiltro,
            ],
            'totales' => [
                'llamadas' => $llamadas,
                'exitosas' => $exitosas,
                'fallidas' => $fallidas,
                'bloqueadas_limite' => $bloqueadasLimite,
                'con_fallback' => $conFallback,
                'tasa_exito_pct' => $llamadas > 0 ? round(($exitosas / $llamadas) * 100, 2) : 0.0,
                'tasa_fallback_pct' => $llamadas > 0 ? round(($conFallback / $llamadas) * 100, 2) : 0.0,
                'tokens_entrada' => (int) ($resumenGlobal->tokens_entrada ?? 0),
                'tokens_salida' => (int) ($resumenGlobal->tokens_salida ?? 0),
                'tokens_total' => (int) ($resumenGlobal->tokens_total ?? 0),
                'latencia_promedio_ms' => round((float) ($resumenGlobal->latencia_promedio_ms ?? 0), 2),
                'latencia_max_ms' => (int) ($resumenGlobal->latencia_max_ms ?? 0),
                'costo_total_usd' => round((float) ($resumenGlobal->costo_total_usd ?? 0), 6),
            ],
            'costos_por_fuente' => $costosPorFuente,
            'por_proveedor_modelo' => $porProveedorModelo,
            'por_operacion' => $porOperacion,
        ];
    }

    /**
     * Registra una ejecución exitosa del proveedor en `ia_consumos`.
     */
    public function registrarExito(
        Docente $docente,
        RespuestaIa $respuesta,
        string $tipoOperacion,
        ?IaConversacion $conversacion = null,
        ?IaMensaje $mensaje = null,
        ?string $herramienta = null
    ): IaConsumo {
        $intentosSaneados = $respuesta->intentos !== []
            ? ErrorProveedorIaException::sanearArreglo($respuesta->intentos)
            : null;

        return IaConsumo::create([
            'docente_id' => $docente->id,
            'espacio_tipo' => $conversacion?->espacio_tipo ?? IaConversacion::ESPACIO_PERSONAL,
            'espacio_id' => $conversacion?->espacio_id,
            'conversacion_id' => $conversacion?->id,
            'mensaje_id' => $mensaje?->id,
            'tipo_operacion' => $tipoOperacion,
            'herramienta' => $herramienta,
            'proveedor' => $respuesta->proveedor,
            'modelo' => $respuesta->modelo,
            'es_fallback' => $respuesta->esFallback,
            'intentos_json' => $intentosSaneados,
            'tokens_entrada' => $respuesta->uso->tokensEntrada,
            'tokens_salida' => $respuesta->uso->tokensSalida,
            'tokens_total' => $respuesta->uso->tokensTotal,
            'costo_usd' => $respuesta->uso->costoUsd,
            'moneda' => $respuesta->uso->moneda,
            'fuente_precio' => $respuesta->uso->fuentePrecio,
            'latencia_ms' => max(0, $respuesta->latenciaMs),
            'estado' => IaConsumo::ESTADO_EXITOSO,
            'error_codigo' => null,
        ]);
    }

    /**
     * Registra un fallo del proveedor en `ia_consumos` con los intentos saneados.
     *
     * @param  array<int, array<string, mixed>>  $intentos
     */
    public function registrarFallo(
        Docente $docente,
        ErrorProveedorIaException $error,
        string $tipoOperacion,
        string $proveedor,
        string $modelo,
        int $latenciaMs = 0,
        ?IaConversacion $conversacion = null,
        ?IaMensaje $mensaje = null,
        ?string $herramienta = null,
        array $intentos = [],
        bool $esFallback = false
    ): IaConsumo {
        $intentosSaneados = $intentos !== []
            ? ErrorProveedorIaException::sanearArreglo($intentos)
            : null;

        $errorCodigo = $error->codigoError !== null
            ? mb_substr($error->codigoError, 0, 60)
            : null;

        return IaConsumo::create([
            'docente_id' => $docente->id,
            'espacio_tipo' => $conversacion?->espacio_tipo ?? IaConversacion::ESPACIO_PERSONAL,
            'espacio_id' => $conversacion?->espacio_id,
            'conversacion_id' => $conversacion?->id,
            'mensaje_id' => $mensaje?->id,
            'tipo_operacion' => $tipoOperacion,
            'herramienta' => $herramienta,
            'proveedor' => $error->proveedor ?: $proveedor,
            'modelo' => $error->modelo ?: $modelo,
            'es_fallback' => $esFallback,
            'intentos_json' => $intentosSaneados,
            'tokens_entrada' => null,
            'tokens_salida' => null,
            'tokens_total' => null,
            'costo_usd' => null,
            'moneda' => 'USD',
            'fuente_precio' => IaConsumo::FUENTE_NO_DISPONIBLE,
            'latencia_ms' => max(0, $latenciaMs),
            'estado' => IaConsumo::ESTADO_FALLIDO,
            'error_codigo' => $errorCodigo,
        ]);
    }

    /**
     * @throws ErrorProveedorIaException
     */
    private function procesarIncumplimientoLimiteDocente(
        Docente $docente,
        string $tipoOperacion,
        string $proveedor,
        string $modelo,
        ?IaConversacion $conversacion,
        string $accion,
        string $codigoError,
        string $mensajeBloqueo,
        string $mensajeAlerta
    ): ?string {
        if ($accion === 'alertar') {
            return $mensajeAlerta;
        }

        $this->registrarBloqueoLimite(
            docente: $docente,
            tipoOperacion: $tipoOperacion,
            proveedor: $proveedor,
            modelo: $modelo,
            errorCodigo: $codigoError,
            conversacion: $conversacion,
        );

        throw new ErrorProveedorIaException(
            mensaje: $mensajeBloqueo,
            categoria: ErrorProveedorIaException::CATEGORIA_DEFINITIVO,
            proveedor: $proveedor,
            codigoError: $codigoError,
            httpStatus: null,
            modelo: $modelo,
        );
    }

    private function registrarBloqueoLimite(
        Docente $docente,
        string $tipoOperacion,
        string $proveedor,
        string $modelo,
        string $errorCodigo,
        ?IaConversacion $conversacion = null
    ): IaConsumo {
        return IaConsumo::create([
            'docente_id' => $docente->id,
            'espacio_tipo' => $conversacion?->espacio_tipo ?? IaConversacion::ESPACIO_PERSONAL,
            'espacio_id' => $conversacion?->espacio_id,
            'conversacion_id' => $conversacion?->id,
            'mensaje_id' => null,
            'tipo_operacion' => $tipoOperacion,
            'herramienta' => null,
            'proveedor' => $proveedor,
            'modelo' => $modelo,
            'es_fallback' => false,
            'intentos_json' => null,
            'tokens_entrada' => null,
            'tokens_salida' => null,
            'tokens_total' => null,
            'costo_usd' => null,
            'moneda' => 'USD',
            'fuente_precio' => IaConsumo::FUENTE_NO_DISPONIBLE,
            'latencia_ms' => 0,
            'estado' => IaConsumo::ESTADO_BLOQUEADO_LIMITE,
            'error_codigo' => mb_substr($errorCodigo, 0, 60),
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function combinarAlertas(?string ...$alertas): array
    {
        $limpias = [];

        foreach ($alertas as $alerta) {
            if (! is_string($alerta)) {
                continue;
            }

            $texto = trim($alerta);
            if ($texto !== '') {
                $limpias[] = $texto;
            }
        }

        return array_values(array_unique($limpias));
    }

    private function normalizarTopeEntero(mixed $valor): ?int
    {
        if ($valor === null || (is_string($valor) && trim($valor) === '') || ! is_numeric($valor)) {
            return null;
        }

        $entero = (int) $valor;

        return $entero > 0 ? $entero : null;
    }

    private function normalizarTopeFloat(mixed $valor): ?float
    {
        if ($valor === null || (is_string($valor) && trim($valor) === '') || ! is_numeric($valor)) {
            return null;
        }

        $flotante = (float) $valor;

        return $flotante > 0.0 ? $flotante : null;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function rangoPeriodoUtc(string $periodo): array
    {
        $ahoraBogota = Carbon::now(self::ZONA_HORARIA);
        $tzApp = (string) config('app.timezone', 'UTC');

        if ($periodo === 'diario') {
            $inicio = $ahoraBogota->copy()->startOfDay()->setTimezone($tzApp);
            $fin = $ahoraBogota->copy()->endOfDay()->setTimezone($tzApp);

            return [$inicio, $fin];
        }

        $inicio = $ahoraBogota->copy()->startOfMonth()->startOfDay()->setTimezone($tzApp);
        $fin = $ahoraBogota->copy()->endOfMonth()->endOfDay()->setTimezone($tzApp);

        return [$inicio, $fin];
    }

    private function periodoConfigurado(): string
    {
        $periodo = strtolower(trim((string) config('ia.presupuesto_temporal.periodo', 'mensual')));

        return $periodo === 'diario' ? 'diario' : 'mensual';
    }
}
