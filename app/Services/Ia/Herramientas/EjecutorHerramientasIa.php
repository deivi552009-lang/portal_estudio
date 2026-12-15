<?php

namespace App\Services\Ia\Herramientas;

use App\Models\Docente;
use App\Models\IaAccionPendiente;
use App\Models\IaConversacion;
use App\Models\IaMensaje;
use App\Services\Ia\DTOs\LlamadaHerramientaIa;
use App\Services\Ia\DTOs\ResultadoHerramientaIa;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use Throwable;

class EjecutorHerramientasIa
{
    public const MAX_CARACTERES_RESULTADO = 12000;

    public function __construct(
        private readonly RegistroHerramientasIa $registro,
    ) {}

    public function ejecutarLlamada(
        Docente $docente,
        LlamadaHerramientaIa $llamada,
        ?IaConversacion $conversacion = null,
        ?IaMensaje $mensaje = null,
    ): ResultadoHerramientaIa {
        $parametrosSaneados = ErrorProveedorIaException::sanearArreglo($llamada->argumentos);
        $conversacionValida = ($conversacion !== null && (int) $conversacion->docente_id === (int) $docente->id)
            ? $conversacion
            : null;

        $herramienta = $this->registro->obtener($llamada->nombre);

        if ($herramienta === null) {
            return $this->construirFallo(
                docente: $docente,
                llamada: $llamada,
                tipo: IaAccionPendiente::TIPO_LECTURA,
                descripcionHerramienta: 'Herramienta no registrada en la lista permitida',
                errorCodigo: 'herramienta_no_permitida',
                mensajeError: "La herramienta '{$llamada->nombre}' no está permitida.",
                parametrosSaneados: $parametrosSaneados,
                conversacion: $conversacionValida,
                mensaje: $mensaje,
            );
        }

        $tipoHerramienta = in_array($herramienta->tipo(), IaAccionPendiente::TIPOS, true)
            ? $herramienta->tipo()
            : IaAccionPendiente::TIPO_LECTURA;

        if ($herramienta instanceof HerramientaEscrituraIaInterface) {
            return $this->prepararPropuestaEscritura(
                docente: $docente,
                llamada: $llamada,
                herramienta: $herramienta,
                parametrosSaneados: $parametrosSaneados,
                conversacionValida: $conversacionValida,
                mensaje: $mensaje,
            );
        }

        if ($herramienta->requiereConfirmacion() || $tipoHerramienta === IaAccionPendiente::TIPO_ESCRITURA) {
            return $this->construirFallo(
                docente: $docente,
                llamada: $llamada,
                tipo: $tipoHerramienta,
                descripcionHerramienta: $herramienta->descripcion(),
                errorCodigo: 'requiere_confirmacion',
                mensajeError: 'Esta acción requiere confirmación explícita del docente y no puede ejecutarse automáticamente.',
                parametrosSaneados: $parametrosSaneados,
                conversacion: $conversacionValida,
                mensaje: $mensaje,
            );
        }

        $resultado = $this->ejecutarConCaptura(
            docente: $docente,
            llamada: $llamada,
            tipo: $tipoHerramienta,
            descripcionHerramienta: $herramienta->descripcion(),
            parametrosSaneados: $parametrosSaneados,
            conversacion: $conversacionValida,
            mensaje: $mensaje,
            callback: function () use ($docente, $llamada, $herramienta, $conversacion, $conversacionValida): array {
                if ($conversacion !== null && $conversacionValida === null) {
                    throw new AuthorizationException('La conversación no pertenece al docente autenticado.');
                }

                return $herramienta->ejecutar($docente, $llamada->argumentos, $conversacionValida);
            },
        );

        if ($resultado instanceof ResultadoHerramientaIa) {
            return $resultado;
        }

        $datosSaneados = ErrorProveedorIaException::sanearArreglo($resultado);
        $maxResultado = method_exists($herramienta, 'maxCaracteresResultado')
            ? max(self::MAX_CARACTERES_RESULTADO, min(70000, (int) $herramienta->maxCaracteresResultado()))
            : self::MAX_CARACTERES_RESULTADO;
        [$jsonContenido, $datosAcotados] = $this->serializarResultadoAcotado($datosSaneados, $maxResultado);

        $this->registrarTrazabilidad(
            docente: $docente,
            conversacion: $conversacionValida,
            mensaje: $mensaje,
            herramienta: $herramienta->nombre(),
            tipo: $tipoHerramienta,
            estado: IaAccionPendiente::ESTADO_EJECUTADA,
            resumenDocente: [
                'herramienta' => $herramienta->nombre(),
                'descripcion' => mb_substr($herramienta->descripcion(), 0, 200, 'UTF-8'),
                'estado' => IaAccionPendiente::ESTADO_EJECUTADA,
            ],
            parametrosValidados: $parametrosSaneados,
            resultadoResumen: $this->resumirParaTrazabilidad($datosAcotados, true, null),
            ejecutada: true,
            errorCodigo: null,
        );

        return new ResultadoHerramientaIa(
            toolCallId: $llamada->id,
            nombre: $llamada->nombre,
            exitoso: true,
            contenido: $jsonContenido,
            errorCodigo: null,
        );
    }

    /**
     * Confirma de forma transaccional e idempotente una propuesta pendiente del docente.
     *
     * @param  array<string, mixed>|null  $ajustesDocente
     * @return array{accion: IaAccionPendiente, ya_ejecutada: bool, resultado: array<string, mixed>}
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws ValidationException
     */
    public function confirmarAccionPendiente(Docente $docente, int $accionId, ?array $ajustesDocente = null): array
    {
        $resultadoTx = DB::transaction(function () use ($docente, $accionId, $ajustesDocente): array {
            $accion = IaAccionPendiente::query()
                ->with('conversacion')
                ->whereKey($accionId)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $accion->docente_id !== (int) $docente->id) {
                throw new AuthorizationException('No tienes autorización para confirmar esta acción.');
            }

            if ($accion->estado === IaAccionPendiente::ESTADO_EJECUTADA) {
                return [
                    'expirada' => false,
                    'accion' => $accion,
                    'ya_ejecutada' => true,
                    'resultado' => is_array($accion->resultado_resumen) ? $accion->resultado_resumen : [],
                ];
            }

            if (in_array($accion->estado, [
                IaAccionPendiente::ESTADO_RECHAZADA,
                IaAccionPendiente::ESTADO_EXPIRADA,
                IaAccionPendiente::ESTADO_FALLIDA,
            ], true)) {
                throw ValidationException::withMessages([
                    'accion' => 'Esta propuesta ya no está pendiente de confirmación.',
                ]);
            }

            if ($accion->expira_at !== null && $accion->expira_at->isPast()) {
                $accion->forceFill([
                    'estado' => IaAccionPendiente::ESTADO_EXPIRADA,
                ])->save();

                return [
                    'expirada' => true,
                ];
            }

            $herramienta = $this->registro->obtener((string) $accion->herramienta);

            if (! $herramienta instanceof HerramientaEscrituraIaInterface) {
                throw ValidationException::withMessages([
                    'accion' => 'La herramienta asociada no soporta confirmación en dos pasos.',
                ]);
            }

            $parametros = is_array($accion->parametros_validados) ? $accion->parametros_validados : [];
            $resumenDocente = is_array($accion->resumen_docente) ? $accion->resumen_docente : [];

            if (is_array($ajustesDocente) && $ajustesDocente !== []) {
                $ajustesPermitidos = $this->filtrarAjustesPermitidos($herramienta, $ajustesDocente);

                if ($ajustesPermitidos !== []) {
                    $parametrosEditados = array_merge($parametros, $ajustesPermitidos);
                    $propuestaActualizada = $herramienta->prepararPropuesta(
                        $docente,
                        $parametrosEditados,
                        $accion->conversacion
                    );

                    $resumenDocente = ErrorProveedorIaException::sanearArreglo(
                        (array) ($propuestaActualizada['resumen_docente'] ?? $resumenDocente)
                    );
                    $parametros = ErrorProveedorIaException::sanearArreglo(
                        (array) ($propuestaActualizada['parametros_validados'] ?? $parametrosEditados)
                    );
                }
            }

            $resultadoEjecucion = $herramienta->ejecutarConfirmada(
                $docente,
                $parametros,
                $accion->conversacion
            );
            $resultadoSaneado = ErrorProveedorIaException::sanearArreglo($resultadoEjecucion);

            $accion->forceFill([
                'estado' => IaAccionPendiente::ESTADO_EJECUTADA,
                'resumen_docente' => $resumenDocente,
                'parametros_validados' => $parametros,
                'confirmada_por_user_id' => $docente->user_id,
                'confirmada_at' => now(),
                'ejecutada_at' => now(),
                'resultado_resumen' => $resultadoSaneado,
                'error_codigo' => null,
            ])->save();

            return [
                'expirada' => false,
                'accion' => $accion,
                'ya_ejecutada' => false,
                'resultado' => $resultadoSaneado,
            ];
        });

        if ($resultadoTx['expirada'] ?? false) {
            throw ValidationException::withMessages([
                'accion' => 'Esta propuesta ha expirado y ya no puede confirmarse. Solicita una nueva al asistente.',
            ]);
        }

        return [
            'accion' => $resultadoTx['accion'],
            'ya_ejecutada' => (bool) $resultadoTx['ya_ejecutada'],
            'resultado' => $resultadoTx['resultado'],
        ];
    }

    /**
     * Rechaza una acción pendiente perteneciente al docente.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws ValidationException
     */
    public function rechazarAccionPendiente(Docente $docente, int $accionId): IaAccionPendiente
    {
        return DB::transaction(function () use ($docente, $accionId): IaAccionPendiente {
            $accion = IaAccionPendiente::query()
                ->whereKey($accionId)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $accion->docente_id !== (int) $docente->id) {
                throw new AuthorizationException('No tienes autorización para rechazar esta acción.');
            }

            if ($accion->estado === IaAccionPendiente::ESTADO_EJECUTADA) {
                throw ValidationException::withMessages([
                    'accion' => 'Esta acción ya fue ejecutada y no puede rechazarse.',
                ]);
            }

            $accion->forceFill([
                'estado' => IaAccionPendiente::ESTADO_RECHAZADA,
                'confirmada_por_user_id' => $docente->user_id,
                'confirmada_at' => now(),
            ])->save();

            return $accion;
        });
    }

    /**
     * @param  array<string, mixed>  $parametrosSaneados
     */
    private function prepararPropuestaEscritura(
        Docente $docente,
        LlamadaHerramientaIa $llamada,
        HerramientaEscrituraIaInterface $herramienta,
        array $parametrosSaneados,
        ?IaConversacion $conversacionValida,
        ?IaMensaje $mensaje,
    ): ResultadoHerramientaIa {
        $propuesta = $this->ejecutarConCaptura(
            docente: $docente,
            llamada: $llamada,
            tipo: IaAccionPendiente::TIPO_ESCRITURA,
            descripcionHerramienta: $herramienta->descripcion(),
            parametrosSaneados: $parametrosSaneados,
            conversacion: $conversacionValida,
            mensaje: $mensaje,
            callback: function () use ($docente, $llamada, $herramienta, $conversacionValida): array {
                if ($conversacionValida === null) {
                    throw new AuthorizationException('Las acciones confirmables requieren una conversación válida del docente.');
                }

                return $herramienta->prepararPropuesta($docente, $llamada->argumentos, $conversacionValida);
            },
        );

        if ($propuesta instanceof ResultadoHerramientaIa) {
            return $propuesta;
        }

        $resumenDocente = ErrorProveedorIaException::sanearArreglo((array) ($propuesta['resumen_docente'] ?? []));
        $parametrosValidados = ErrorProveedorIaException::sanearArreglo((array) ($propuesta['parametros_validados'] ?? []));
        $expiracionMinutos = max(1, (int) config('ia.acciones_pendientes.expiracion_minutos', 30));

        $accionPendiente = IaAccionPendiente::create([
            'conversacion_id' => $conversacionValida->id,
            'mensaje_id' => $mensaje?->id,
            'docente_id' => $docente->id,
            'herramienta' => mb_substr($herramienta->nombre(), 0, 80, 'UTF-8'),
            'tipo' => IaAccionPendiente::TIPO_ESCRITURA,
            'idempotency_key' => Str::uuid()->toString(),
            'estado' => IaAccionPendiente::ESTADO_PENDIENTE_CONFIRMACION,
            'resumen_docente' => $resumenDocente,
            'parametros_validados' => $parametrosValidados,
            'resultado_resumen' => null,
            'expira_at' => now()->addMinutes($expiracionMinutos),
            'error_codigo' => null,
        ]);

        $payload = [
            'ok' => true,
            'estado' => IaAccionPendiente::ESTADO_PENDIENTE_CONFIRMACION,
            'requiere_confirmacion_docente' => true,
            'accion_pendiente_id' => (int) $accionPendiente->id,
            'resumen' => $resumenDocente,
            'mensaje' => 'Propuesta preparada y pendiente de confirmación explícita del docente. NO afirmes que ya fue creada; solicita al docente revisarla y confirmarla en la tarjeta del chat.',
        ];

        [$jsonContenido] = $this->serializarResultadoAcotado($payload);

        return new ResultadoHerramientaIa(
            toolCallId: $llamada->id,
            nombre: $llamada->nombre,
            exitoso: true,
            contenido: $jsonContenido,
            errorCodigo: null,
        );
    }

    /**
     * @param  array<string, mixed>  $parametrosSaneados
     * @param  callable(): array<string, mixed>  $callback
     * @return array<string, mixed>|ResultadoHerramientaIa
     */
    private function ejecutarConCaptura(
        Docente $docente,
        LlamadaHerramientaIa $llamada,
        string $tipo,
        string $descripcionHerramienta,
        array $parametrosSaneados,
        ?IaConversacion $conversacion,
        ?IaMensaje $mensaje,
        callable $callback,
    ): array|ResultadoHerramientaIa {
        try {
            return $callback();
        } catch (AuthorizationException $e) {
            $detalle = trim(ErrorProveedorIaException::sanearMensaje($e->getMessage()));

            return $this->construirFallo(
                docente: $docente,
                llamada: $llamada,
                tipo: $tipo,
                descripcionHerramienta: $descripcionHerramienta,
                errorCodigo: 'acceso_denegado',
                mensajeError: $detalle !== '' ? $detalle : 'No tienes autorización para acceder al recurso solicitado.',
                parametrosSaneados: $parametrosSaneados,
                conversacion: $conversacion,
                mensaje: $mensaje,
            );
        } catch (ValidationException $e) {
            $primerError = collect($e->errors())->flatten()->first();
            $detalle = is_string($primerError) && trim($primerError) !== ''
                ? trim(ErrorProveedorIaException::sanearMensaje($primerError))
                : 'Los parámetros enviados a la herramienta no son válidos.';

            return $this->construirFallo(
                docente: $docente,
                llamada: $llamada,
                tipo: $tipo,
                descripcionHerramienta: $descripcionHerramienta,
                errorCodigo: 'parametros_invalidos',
                mensajeError: $detalle,
                parametrosSaneados: $parametrosSaneados,
                conversacion: $conversacion,
                mensaje: $mensaje,
            );
        } catch (ModelNotFoundException) {
            return $this->construirFallo(
                docente: $docente,
                llamada: $llamada,
                tipo: $tipo,
                descripcionHerramienta: $descripcionHerramienta,
                errorCodigo: 'recurso_no_encontrado',
                mensajeError: 'El recurso académico solicitado no existe o no está disponible.',
                parametrosSaneados: $parametrosSaneados,
                conversacion: $conversacion,
                mensaje: $mensaje,
            );
        } catch (Throwable $e) {
            $detalle = trim(ErrorProveedorIaException::sanearMensaje($e->getMessage()));

            return $this->construirFallo(
                docente: $docente,
                llamada: $llamada,
                tipo: $tipo,
                descripcionHerramienta: $descripcionHerramienta,
                errorCodigo: 'error_ejecucion',
                mensajeError: $detalle !== '' ? $detalle : 'Ocurrió un error interno al ejecutar la herramienta.',
                parametrosSaneados: $parametrosSaneados,
                conversacion: $conversacion,
                mensaje: $mensaje,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $ajustesDocente
     * @return array<string, mixed>
     */
    private function filtrarAjustesPermitidos(HerramientaEscrituraIaInterface $herramienta, array $ajustesDocente): array
    {
        if (method_exists($herramienta, 'camposEditablesConfirmacion')) {
            /** @var array<int, string> $permitidos */
            $permitidos = $herramienta->camposEditablesConfirmacion();

            return array_intersect_key($ajustesDocente, array_flip($permitidos));
        }

        $bloqueados = ['docente_id', 'user_id', 'conversacion_id', 'idempotency_key', 'grupo_id'];

        return array_diff_key($ajustesDocente, array_flip($bloqueados));
    }

    /**
     * @param  array<string, mixed>  $parametrosSaneados
     */
    private function construirFallo(
        Docente $docente,
        LlamadaHerramientaIa $llamada,
        string $tipo,
        string $descripcionHerramienta,
        string $errorCodigo,
        string $mensajeError,
        array $parametrosSaneados,
        ?IaConversacion $conversacion,
        ?IaMensaje $mensaje,
    ): ResultadoHerramientaIa {
        $mensajeLimpio = ErrorProveedorIaException::sanearMensaje($mensajeError);
        $payloadError = [
            'ok' => false,
            'error_codigo' => $errorCodigo,
            'mensaje' => $mensajeLimpio,
        ];

        [$jsonError] = $this->serializarResultadoAcotado($payloadError);

        $this->registrarTrazabilidad(
            docente: $docente,
            conversacion: $conversacion,
            mensaje: $mensaje,
            herramienta: $llamada->nombre !== '' ? $llamada->nombre : 'desconocida',
            tipo: $tipo,
            estado: IaAccionPendiente::ESTADO_FALLIDA,
            resumenDocente: [
                'herramienta' => $llamada->nombre !== '' ? $llamada->nombre : 'desconocida',
                'descripcion' => mb_substr($descripcionHerramienta, 0, 200, 'UTF-8'),
                'estado' => IaAccionPendiente::ESTADO_FALLIDA,
                'error_codigo' => $errorCodigo,
            ],
            parametrosValidados: $parametrosSaneados,
            resultadoResumen: $this->resumirParaTrazabilidad($payloadError, false, $errorCodigo),
            ejecutada: false,
            errorCodigo: $errorCodigo,
        );

        return new ResultadoHerramientaIa(
            toolCallId: $llamada->id,
            nombre: $llamada->nombre,
            exitoso: false,
            contenido: $jsonError,
            errorCodigo: $errorCodigo,
        );
    }

    /**
     * @param  array<string, mixed>  $resumenDocente
     * @param  array<array-key, mixed>  $parametrosValidados
     * @param  array<array-key, mixed>|null  $resultadoResumen
     */
    private function registrarTrazabilidad(
        Docente $docente,
        ?IaConversacion $conversacion,
        ?IaMensaje $mensaje,
        string $herramienta,
        string $tipo,
        string $estado,
        array $resumenDocente,
        array $parametrosValidados,
        ?array $resultadoResumen,
        bool $ejecutada,
        ?string $errorCodigo,
    ): void {
        if ($conversacion === null) {
            return;
        }

        IaAccionPendiente::create([
            'conversacion_id' => $conversacion->id,
            'mensaje_id' => $mensaje?->id,
            'docente_id' => $docente->id,
            'herramienta' => mb_substr($herramienta, 0, 80, 'UTF-8'),
            'tipo' => in_array($tipo, IaAccionPendiente::TIPOS, true)
                ? $tipo
                : IaAccionPendiente::TIPO_LECTURA,
            'idempotency_key' => Str::uuid()->toString(),
            'estado' => $estado,
            'resumen_docente' => $resumenDocente,
            'parametros_validados' => $parametrosValidados,
            'resultado_resumen' => $resultadoResumen,
            'ejecutada_at' => $ejecutada ? now() : null,
            'error_codigo' => $errorCodigo !== null
                ? mb_substr($errorCodigo, 0, 60, 'UTF-8')
                : null,
        ]);
    }

    /**
     * Serializa un arreglo a JSON válido sin superar el límite indicado (por defecto MAX_CARACTERES_RESULTADO).
     *
     * @param  array<array-key, mixed>  $datos
     * @return array{0: string, 1: array<array-key, mixed>}
     */
    private function serializarResultadoAcotado(array $datos, int $maxCaracteres = self::MAX_CARACTERES_RESULTADO): array
    {
        $limite = max(500, $maxCaracteres);
        $json = $this->codificarJsonSeguro($datos);

        if (mb_strlen($json, 'UTF-8') <= $limite) {
            return [$json, $datos];
        }

        $acotado = $datos;
        $clavesLista = [];

        foreach ($acotado as $clave => $valor) {
            if (is_array($valor) && array_is_list($valor) && count($valor) > 1) {
                $clavesLista[] = $clave;
            }
        }

        if ($clavesLista !== []) {
            $acotado['truncado'] = true;
            $acotado['nota_truncado'] = 'Resultado acotado por superar el límite de tamaño.';

            for ($intento = 0; $intento < 20; $intento++) {
                $redujoAlgo = false;

                foreach ($clavesLista as $clave) {
                    $lista = $acotado[$clave];
                    $cantidad = count($lista);

                    if ($cantidad <= 1) {
                        continue;
                    }

                    $nuevoTamano = max(1, (int) floor($cantidad / 2));
                    $acotado[$clave] = array_slice($lista, 0, $nuevoTamano);
                    $redujoAlgo = true;
                }

                $jsonAcotado = $this->codificarJsonSeguro($acotado);

                if (mb_strlen($jsonAcotado, 'UTF-8') <= $limite) {
                    return [$jsonAcotado, $acotado];
                }

                if (! $redujoAlgo) {
                    break;
                }
            }
        }

        $longitudOriginal = mb_strlen($json, 'UTF-8');
        $tamanoExtracto = max(100, $limite - 300);

        while ($tamanoExtracto >= 50) {
            $resumen = [
                'truncado' => true,
                'longitud_original' => $longitudOriginal,
                'extracto' => mb_substr($json, 0, $tamanoExtracto, 'UTF-8'),
            ];
            $jsonResumen = $this->codificarJsonSeguro($resumen);

            if (mb_strlen($jsonResumen, 'UTF-8') <= $limite) {
                return [$jsonResumen, $resumen];
            }

            $tamanoExtracto = (int) floor($tamanoExtracto * 0.75);
        }

        $resumenMinimo = [
            'truncado' => true,
            'longitud_original' => $longitudOriginal,
        ];

        return [$this->codificarJsonSeguro($resumenMinimo), $resumenMinimo];
    }

    /**
     * @param  array<array-key, mixed>  $datos
     */
    private function codificarJsonSeguro(array $datos): string
    {
        try {
            return json_encode(
                $datos,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            return '{"ok":false,"error_codigo":"error_serializacion","mensaje":"No fue posible serializar el resultado."}';
        }
    }

    /**
     * @param  array<array-key, mixed>  $datos
     * @return array<string, mixed>
     */
    private function resumirParaTrazabilidad(array $datos, bool $exitoso, ?string $errorCodigo): array
    {
        $resumen = [
            'exitoso' => $exitoso,
        ];

        if ($errorCodigo !== null) {
            $resumen['error_codigo'] = $errorCodigo;
        }

        if (isset($datos['mensaje']) && is_string($datos['mensaje'])) {
            $resumen['mensaje'] = mb_substr(
                ErrorProveedorIaException::sanearMensaje($datos['mensaje']),
                0,
                300,
                'UTF-8'
            );
        }

        foreach (['total', 'estudiantes_count', 'asignado', 'disponible', 'mostrados', 'truncado'] as $clave) {
            if (array_key_exists($clave, $datos)) {
                $resumen[$clave] = $datos[$clave];
            }
        }

        $resumen['claves'] = array_values(array_map('strval', array_keys($datos)));

        return ErrorProveedorIaException::sanearArreglo($resumen);
    }
}
