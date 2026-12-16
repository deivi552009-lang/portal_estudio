<?php

namespace App\Livewire\Docente;

use App\Models\Docente;
use App\Models\Grupo;
use App\Models\IaAccionPendiente;
use App\Models\IaConversacion;
use App\Models\IaMensaje;
use App\Services\Ia\AsistenteOrquestadorService;
use App\Services\Ia\Excepciones\ErrorProveedorIaException;
use App\Services\Ia\Herramientas\EjecutorHerramientasIa;
use App\Services\Ia\ObservabilidadLimitesIaService;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class AsistenteIa extends Component
{
    private const SESION_CONVERSACION_ACTIVA = 'docente_ia_conversacion_activa';

    private const LIMITE_CONVERSACIONES = 30;

    #[Locked]
    public bool $cargado = false;

    #[Locked]
    public bool $tablasDisponibles = true;

    #[Locked]
    public bool $iaHabilitada = false;

    #[Locked]
    public ?int $grupoContextoId = null;

    #[Locked]
    public ?int $conversacionActivaId = null;

    #[Locked]
    public bool $conversacionActivaArchivada = false;

    #[Locked]
    public bool $mostrarArchivadas = false;

    /**
     * @var array<int, array{id: int, titulo: string, archivada: bool, ultima_interaccion: string, mensajes_count: int}>
     */
    #[Locked]
    public array $conversaciones = [];

    /**
     * @var array<int, array{id: int, rol: string, contenido: string, hora: string}>
     */
    #[Locked]
    public array $mensajes = [];

    #[Locked]
    public ?string $alertaPresupuesto = null;

    #[Locked]
    public ?string $errorAsistente = null;

    /**
     * @var array<int, array{
     *     id: int,
     *     herramienta: string,
     *     estado: string,
     *     resumen: array<string, mixed>,
     *     expira_at: string
     * }>
     */
    #[Locked]
    public array $accionesPendientes = [];

    /**
     * @var array{titulo?: string, tema?: string, descripcion?: string, contenido_documento?: string, fecha?: string, hora_inicio?: string, hora_fin?: string, fecha_limite?: string, hora_limite?: string, porcentaje?: string, valoraciones?: array<int, array{respuesta_id: int, pregunta_orden: int|string, enunciado_resumen: string, valoracion: string}>}
     */
    public array $edicionAccion = [];

    #[Locked]
    public ?int $accionEditandoId = null;

    #[Locked]
    public ?string $accionEditandoHerramienta = null;

    #[Locked]
    public ?string $avisoAccion = null;

    #[Locked]
    public ?string $urlAccionConfirmada = null;

    #[Locked]
    public ?string $textoUrlAccionConfirmada = null;

    #[Locked]
    public ?string $urlSecundariaAccionConfirmada = null;

    #[Locked]
    public ?string $textoUrlSecundariaAccionConfirmada = null;

    #[Locked]
    public ?string $urlTerciariaAccionConfirmada = null;

    #[Locked]
    public ?string $textoUrlTerciariaAccionConfirmada = null;

    #[Locked]
    public string $nombreDocente = 'Docente';

    #[Locked]
    public string $inicialesDocente = 'D';

    public string $mensajeInput = '';

    private ?Docente $docenteCache = null;

    /**
     * @var array<string, bool>
     */
    private static array $tablasDisponiblesCache = [];

    public function mount(?int $grupoContextoId = null): void
    {
        $usuario = Auth::user();
        $nombre = trim((string) ($usuario?->name ?? ''));

        $this->nombreDocente = $nombre !== '' ? $nombre : 'Docente';
        $this->inicialesDocente = $this->resolverIniciales($this->nombreDocente);
        $this->grupoContextoId = $grupoContextoId;
        $this->iaHabilitada = (bool) config('ia.habilitado', false);
        $this->cargado = false;
    }

    public static function tablasIaDisponibles(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('ia_conversaciones')
                && Schema::hasTable('ia_mensajes');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_tables:{$connection}:{$schema}:ia_conversaciones_mensajes";

        if (self::$tablasDisponiblesCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$tablasDisponiblesCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable('ia_conversaciones')
            && Schema::hasTable('ia_mensajes');

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$tablasDisponiblesCache[$clave] = true;
        }

        return $existe;
    }

    public function cargarSiNecesario(): void
    {
        $docente = $this->autorizarDocente();

        if ($this->cargado) {
            return;
        }

        if (! self::tablasIaDisponibles()) {
            $this->tablasDisponibles = false;
            $this->conversaciones = [];
            $this->mensajes = [];
            $this->conversacionActivaId = null;
            $this->cargado = true;

            return;
        }

        $this->tablasDisponibles = true;
        $this->iaHabilitada = (bool) config('ia.habilitado', false);

        $conversacionesColeccion = $this->consultarConversaciones($docente);
        $this->conversaciones = $this->mapearConversaciones($conversacionesColeccion);

        $activa = $this->resolverConversacionInicial($docente, $conversacionesColeccion);

        if ($activa !== null) {
            $this->conversacionActivaId = (int) $activa->id;
            $this->conversacionActivaArchivada = $activa->estaArchivada();
            session([self::SESION_CONVERSACION_ACTIVA => $this->conversacionActivaId]);
            $this->cargarMensajesDeConversacion($this->conversacionActivaId);
            $this->cargarAccionesPendientesDeConversacion($docente, $this->conversacionActivaId);
        } else {
            $this->conversacionActivaId = null;
            $this->conversacionActivaArchivada = false;
            $this->mensajes = [];
            $this->accionesPendientes = [];
            session()->forget(self::SESION_CONVERSACION_ACTIVA);
        }

        $this->cargado = true;
    }

    public function seleccionarConversacion(int $conversacionId): void
    {
        $docente = $this->autorizarDocente();
        $this->errorAsistente = null;

        if (! self::tablasIaDisponibles()) {
            $this->tablasDisponibles = false;
            $this->errorAsistente = 'El módulo del asistente aún no está disponible.';

            return;
        }

        $conversacion = IaConversacion::delDocente($docente)->find($conversacionId);

        if (! $conversacion) {
            $this->errorAsistente = 'No se encontró la conversación solicitada.';

            return;
        }

        $this->conversacionActivaId = (int) $conversacion->id;
        $this->conversacionActivaArchivada = $conversacion->estaArchivada();
        session([self::SESION_CONVERSACION_ACTIVA => $this->conversacionActivaId]);
        $this->accionEditandoId = null;
        $this->accionEditandoHerramienta = null;
        $this->edicionAccion = [];
        $this->avisoAccion = null;
        $this->limpiarUrlsAccionConfirmada();

        $this->cargarMensajesDeConversacion($this->conversacionActivaId);
        $this->cargarAccionesPendientesDeConversacion($docente, $this->conversacionActivaId);

        if (! $this->cargado) {
            $this->conversaciones = $this->mapearConversaciones($this->consultarConversaciones($docente));
            $this->cargado = true;
        }

        $this->dispatch('asistente-ia-scroll-abajo');
    }

    public function nuevaConversacion(): void
    {
        $docente = $this->autorizarDocente();

        $this->conversacionActivaId = null;
        $this->conversacionActivaArchivada = false;
        $this->mensajes = [];
        $this->accionesPendientes = [];
        $this->accionEditandoId = null;
        $this->accionEditandoHerramienta = null;
        $this->edicionAccion = [];
        $this->avisoAccion = null;
        $this->limpiarUrlsAccionConfirmada();
        session()->forget(self::SESION_CONVERSACION_ACTIVA);
        $this->errorAsistente = null;
        $this->alertaPresupuesto = null;

        if (! $this->cargado && self::tablasIaDisponibles()) {
            $this->tablasDisponibles = true;
            $this->conversaciones = $this->mapearConversaciones($this->consultarConversaciones($docente));
            $this->cargado = true;
        }
    }

    public function usarSugerencia(string $texto): void
    {
        $this->autorizarDocente();
        $this->enviarMensaje($texto);
    }

    public function enviarMensaje(?string $mensajeDirecto = null): void
    {
        $docente = $this->autorizarDocente();
        $textoEnviado = $mensajeDirecto !== null ? $mensajeDirecto : $this->mensajeInput;

        $this->errorAsistente = null;
        $this->avisoAccion = null;
        $this->limpiarUrlsAccionConfirmada();
        $this->accionEditandoId = null;
        $this->accionEditandoHerramienta = null;
        $this->edicionAccion = [];
        $this->iaHabilitada = (bool) config('ia.habilitado', false);

        if (! self::tablasIaDisponibles()) {
            $this->tablasDisponibles = false;
            $this->errorAsistente = 'El módulo del asistente aún no está disponible.';
            $this->restaurarMensajeInputSiNoVacio($textoEnviado);

            return;
        }

        $this->tablasDisponibles = true;

        try {
            $resultado = app(AsistenteOrquestadorService::class)->enviarMensaje(
                docente: $docente,
                mensajeUsuario: $textoEnviado,
                conversacionId: $this->conversacionActivaId,
                grupoContextoId: $this->grupoContextoId,
            );
        } catch (ValidationException $e) {
            $primerError = collect($e->errors())->flatten()->first();
            $this->errorAsistente = is_string($primerError) && $primerError !== ''
                ? $primerError
                : 'Verifica el mensaje ingresado e intenta nuevamente.';
            $this->restaurarMensajeInputSiNoVacio($textoEnviado);

            return;
        } catch (AuthorizationException) {
            $this->errorAsistente = 'No tienes autorización para usar el contexto seleccionado.';
            $this->restaurarMensajeInputSiNoVacio($textoEnviado);

            return;
        } catch (ModelNotFoundException) {
            $this->conversacionActivaId = null;
            $this->conversacionActivaArchivada = false;
            $this->mensajes = [];
            $this->accionesPendientes = [];
            session()->forget(self::SESION_CONVERSACION_ACTIVA);
            $this->errorAsistente = 'La conversación seleccionada ya no está disponible. Inicia una nueva conversación.';
            $this->conversaciones = $this->mapearConversaciones($this->consultarConversaciones($docente));
            $this->cargado = true;
            $this->restaurarMensajeInputSiNoVacio($textoEnviado);

            return;
        } catch (ErrorProveedorIaException $e) {
            $this->errorAsistente = $this->formatearErrorProveedorSeguro($e);
            $this->restaurarMensajeInputSiNoVacio($textoEnviado);

            return;
        }

        /** @var IaConversacion $conversacion */
        $conversacion = $resultado['conversacion'];
        /** @var IaMensaje $mensajeUsuario */
        $mensajeUsuario = $resultado['mensaje_usuario'];
        /** @var IaMensaje $mensajeAsistente */
        $mensajeAsistente = $resultado['mensaje_asistente'];

        $mismaConversacionCargada = $this->cargado
            && $this->conversacionActivaId !== null
            && $this->conversacionActivaId === (int) $conversacion->id;

        $this->mensajeInput = '';
        $this->conversacionActivaId = (int) $conversacion->id;
        $this->conversacionActivaArchivada = $conversacion->estaArchivada();
        session([self::SESION_CONVERSACION_ACTIVA => $this->conversacionActivaId]);
        $this->alertaPresupuesto = $resultado['alerta_presupuesto'] ?? null;

        $this->conversaciones = $this->mapearConversaciones($this->consultarConversaciones($docente));

        if ($mismaConversacionCargada) {
            $this->mensajes[] = $this->mapearMensaje($mensajeUsuario);
            if ($mensajeAsistente->contenido !== null && trim((string) $mensajeAsistente->contenido) !== '') {
                $this->mensajes[] = $this->mapearMensaje($mensajeAsistente);
            }
        } else {
            $this->cargarMensajesDeConversacion($this->conversacionActivaId);
        }

        $this->cargarAccionesPendientesDeConversacion($docente, $this->conversacionActivaId);
        $this->cargado = true;

        $this->notificarActualizacionDesdeHerramientasEjecutadas(
            is_array($resultado['herramientas_ejecutadas'] ?? null) ? $resultado['herramientas_ejecutadas'] : []
        );

        $this->dispatch('asistente-ia-scroll-abajo');
    }

    public function archivarConversacion(int $conversacionId): void
    {
        $docente = $this->autorizarDocente();
        $this->errorAsistente = null;

        if (! self::tablasIaDisponibles()) {
            $this->tablasDisponibles = false;
            $this->errorAsistente = 'El módulo del asistente aún no está disponible.';

            return;
        }

        try {
            app(AsistenteOrquestadorService::class)->archivarConversacion($docente, $conversacionId);
        } catch (ModelNotFoundException) {
            $this->errorAsistente = 'No se encontró la conversación solicitada.';

            return;
        }

        if ($this->conversacionActivaId === $conversacionId) {
            $this->conversacionActivaId = null;
            $this->conversacionActivaArchivada = false;
            $this->mensajes = [];
            $this->accionesPendientes = [];
            $this->accionEditandoId = null;
            $this->accionEditandoHerramienta = null;
            $this->edicionAccion = [];
            $this->avisoAccion = null;
            $this->limpiarUrlsAccionConfirmada();
            session()->forget(self::SESION_CONVERSACION_ACTIVA);
        } elseif ((int) session(self::SESION_CONVERSACION_ACTIVA) === $conversacionId) {
            session()->forget(self::SESION_CONVERSACION_ACTIVA);
        }

        $this->conversaciones = $this->mapearConversaciones($this->consultarConversaciones($docente));
        $this->cargado = true;
    }

    public function restaurarConversacion(int $conversacionId): void
    {
        $docente = $this->autorizarDocente();
        $this->errorAsistente = null;
        $this->avisoAccion = null;
        $this->limpiarUrlsAccionConfirmada();

        if (! self::tablasIaDisponibles()) {
            $this->tablasDisponibles = false;
            $this->errorAsistente = 'El módulo del asistente aún no está disponible.';

            return;
        }

        $this->tablasDisponibles = true;

        try {
            $conversacion = app(AsistenteOrquestadorService::class)
                ->restaurarConversacion($docente, $conversacionId);
        } catch (ModelNotFoundException) {
            $this->errorAsistente = 'No se encontró la conversación solicitada.';

            return;
        }

        $this->conversaciones = $this->mapearConversaciones($this->consultarConversaciones($docente));
        $this->conversacionActivaId = (int) $conversacion->id;
        $this->conversacionActivaArchivada = false;
        session([self::SESION_CONVERSACION_ACTIVA => $this->conversacionActivaId]);
        $this->accionEditandoId = null;
        $this->accionEditandoHerramienta = null;
        $this->edicionAccion = [];

        $this->cargarMensajesDeConversacion($this->conversacionActivaId);
        $this->cargarAccionesPendientesDeConversacion($docente, $this->conversacionActivaId);
        $this->cargado = true;
        $this->avisoAccion = 'Conversación restaurada correctamente.';

        $this->dispatch('asistente-ia-scroll-abajo');
    }

    public function prepararPromptContextual(string $prompt, ?int $grupoId = null): void
    {
        $docente = $this->autorizarDocente();
        $this->errorAsistente = null;
        $this->avisoAccion = null;
        $this->limpiarUrlsAccionConfirmada();
        $this->iaHabilitada = (bool) config('ia.habilitado', false);

        if (! $this->cargado) {
            $this->cargarSiNecesario();
        }

        if ($grupoId !== null) {
            $grupoPropio = Grupo::query()
                ->whereKey($grupoId)
                ->where('docente_id', $docente->id)
                ->exists();

            if (! $grupoPropio) {
                $this->errorAsistente = 'No tienes autorización para usar el grupo seleccionado.';

                return;
            }

            $this->grupoContextoId = $grupoId;
        }

        if ($this->conversacionActivaArchivada) {
            $this->nuevaConversacion();
        }

        $this->mensajeInput = mb_substr(trim($prompt), 0, 4000, 'UTF-8');
        $this->dispatch('asistente-ia-scroll-abajo');
    }

    public function eliminarConversacion(int $conversacionId): void
    {
        $docente = $this->autorizarDocente();
        $this->errorAsistente = null;

        if (! self::tablasIaDisponibles()) {
            $this->tablasDisponibles = false;
            $this->errorAsistente = 'El módulo del asistente aún no está disponible.';

            return;
        }

        try {
            app(AsistenteOrquestadorService::class)->eliminarConversacion($docente, $conversacionId);
        } catch (ModelNotFoundException) {
            $this->errorAsistente = 'No se encontró la conversación solicitada.';

            return;
        }

        if ($this->conversacionActivaId === $conversacionId) {
            $this->conversacionActivaId = null;
            $this->conversacionActivaArchivada = false;
            $this->mensajes = [];
            $this->accionesPendientes = [];
            $this->accionEditandoId = null;
            $this->accionEditandoHerramienta = null;
            $this->edicionAccion = [];
            $this->avisoAccion = null;
            $this->limpiarUrlsAccionConfirmada();
            session()->forget(self::SESION_CONVERSACION_ACTIVA);
        } elseif ((int) session(self::SESION_CONVERSACION_ACTIVA) === $conversacionId) {
            session()->forget(self::SESION_CONVERSACION_ACTIVA);
        }

        $this->conversaciones = $this->mapearConversaciones($this->consultarConversaciones($docente));
        $this->cargado = true;
    }

    public function alternarArchivadas(): void
    {
        $docente = $this->autorizarDocente();
        $this->errorAsistente = null;

        if (! self::tablasIaDisponibles()) {
            $this->tablasDisponibles = false;
            $this->errorAsistente = 'El módulo del asistente aún no está disponible.';

            return;
        }

        $this->mostrarArchivadas = ! $this->mostrarArchivadas;
        $this->conversaciones = $this->mapearConversaciones($this->consultarConversaciones($docente));
        $this->cargado = true;
    }

    public function limpiarError(): void
    {
        $this->autorizarDocente();
        $this->errorAsistente = null;
    }

    public function limpiarAvisoAccion(): void
    {
        $this->autorizarDocente();
        $this->avisoAccion = null;
        $this->limpiarUrlsAccionConfirmada();
    }

    public function iniciarEdicionAccion(int $accionId): void
    {
        $docente = $this->autorizarDocente();
        $this->errorAsistente = null;

        if (! self::tablasIaDisponibles()) {
            $this->tablasDisponibles = false;
            $this->errorAsistente = 'El módulo del asistente aún no está disponible.';

            return;
        }

        $accion = IaAccionPendiente::query()
            ->delDocente($docente)
            ->pendientes()
            ->when(
                $this->conversacionActivaId !== null,
                fn ($query) => $query->where('conversacion_id', $this->conversacionActivaId)
            )
            ->find($accionId);

        if ($accion === null) {
            $this->cargarAccionesPendientesDeConversacion($docente, $this->conversacionActivaId);
            $this->errorAsistente = 'La propuesta seleccionada ya no está pendiente de confirmación.';

            return;
        }

        if ($accion->expira_at !== null && $accion->expira_at->isPast()) {
            $accion->forceFill(['estado' => IaAccionPendiente::ESTADO_EXPIRADA])->save();
            $this->cargarAccionesPendientesDeConversacion($docente, $this->conversacionActivaId);
            $this->errorAsistente = 'Esta propuesta ha expirado y ya no puede editarse.';

            return;
        }

        $params = is_array($accion->parametros_validados) ? $accion->parametros_validados : [];
        $porcentaje = $params['porcentaje'] ?? null;
        $herramienta = (string) $accion->herramienta;

        if ($herramienta === 'eliminar_contenido_guia_estudio') {
            return;
        }

        $this->accionEditandoId = (int) $accion->id;
        $this->accionEditandoHerramienta = $herramienta;

        if (in_array($herramienta, ['crear_borrador_guia_estudio', 'editar_borrador_guia_estudio'], true)) {
            $resumen = is_array($accion->resumen_docente) ? $accion->resumen_docente : [];
            $this->edicionAccion = [
                'titulo' => (string) ($params['titulo'] ?? $resumen['titulo'] ?? ''),
                'tema' => (string) ($params['tema'] ?? $resumen['tema'] ?? ''),
                'descripcion' => (string) ($params['descripcion'] ?? ''),
                'contenido_documento' => (string) ($params['contenido_documento'] ?? ''),
            ];
        } elseif ($herramienta === 'crear_borrador_taller') {
            $this->edicionAccion = [
                'titulo' => (string) ($params['titulo'] ?? ''),
                'descripcion' => (string) ($params['descripcion'] ?? ''),
                'contenido_documento' => (string) ($params['contenido_documento'] ?? $params['descripcion'] ?? ''),
                'fecha_limite' => (string) ($params['fecha_limite'] ?? ''),
                'hora_limite' => isset($params['hora_limite']) && $params['hora_limite'] !== null
                    ? substr((string) $params['hora_limite'], 0, 5)
                    : '',
                'porcentaje' => $porcentaje !== null && $porcentaje !== '' ? (string) $porcentaje : '',
            ];
        } elseif ($herramienta === 'aplicar_valoracion_abierta_confirmada') {
            $valoracionesParams = is_array($params['valoraciones'] ?? null) ? $params['valoraciones'] : [];
            $resumenValoraciones = collect(is_array($accion->resumen_docente['valoraciones'] ?? null) ? $accion->resumen_docente['valoraciones'] : [])
                ->keyBy('respuesta_id');

            $itemsEdicion = [];
            foreach (array_values($valoracionesParams) as $indice => $item) {
                if (! is_array($item) || ! isset($item['respuesta_id'])) {
                    continue;
                }

                $respuestaId = (int) $item['respuesta_id'];
                $infoResumen = $resumenValoraciones->get($respuestaId, []);
                $itemsEdicion[$indice] = [
                    'respuesta_id' => $respuestaId,
                    'pregunta_orden' => $infoResumen['pregunta_orden'] ?? ($indice + 1),
                    'enunciado_resumen' => (string) ($infoResumen['enunciado_resumen'] ?? ''),
                    'valoracion' => array_key_exists('valoracion', $item) && $item['valoracion'] !== null
                        ? (string) (int) $item['valoracion']
                        : '',
                ];
            }

            $this->edicionAccion = [
                'valoraciones' => $itemsEdicion,
            ];
        } else {
            $this->edicionAccion = [
                'titulo' => (string) ($params['titulo'] ?? ''),
                'fecha' => (string) ($params['fecha'] ?? ''),
                'hora_inicio' => substr((string) ($params['hora_inicio'] ?? ''), 0, 5),
                'hora_fin' => substr((string) ($params['hora_fin'] ?? ''), 0, 5),
                'porcentaje' => $porcentaje !== null && $porcentaje !== '' ? (string) $porcentaje : '',
            ];
        }
    }

    public function cancelarEdicionAccion(): void
    {
        $this->autorizarDocente();
        $this->accionEditandoId = null;
        $this->accionEditandoHerramienta = null;
        $this->edicionAccion = [];
    }

    public function confirmarAccionPendiente(int $accionId): void
    {
        $docente = $this->autorizarDocente();
        $this->errorAsistente = null;
        $this->avisoAccion = null;
        $this->limpiarUrlsAccionConfirmada();

        if (! self::tablasIaDisponibles()) {
            $this->tablasDisponibles = false;
            $this->errorAsistente = 'El módulo del asistente aún no está disponible.';

            return;
        }

        $ajustes = null;

        if ($this->accionEditandoId === $accionId) {
            $herramientaAccion = $this->accionEditandoHerramienta
                ?? (string) (collect($this->accionesPendientes)->firstWhere('id', $accionId)['herramienta'] ?? '');
            $porcentajeRaw = trim((string) ($this->edicionAccion['porcentaje'] ?? ''));

            if (in_array($herramientaAccion, ['crear_borrador_guia_estudio', 'editar_borrador_guia_estudio'], true)) {
                $ajustes = [
                    'titulo' => trim((string) ($this->edicionAccion['titulo'] ?? '')),
                    'tema' => trim((string) ($this->edicionAccion['tema'] ?? '')),
                    'descripcion' => trim((string) ($this->edicionAccion['descripcion'] ?? '')),
                    'contenido_documento' => trim((string) ($this->edicionAccion['contenido_documento'] ?? '')),
                ];
            } elseif ($herramientaAccion === 'crear_borrador_taller') {
                $fechaLimiteRaw = trim((string) ($this->edicionAccion['fecha_limite'] ?? ''));
                $horaLimiteRaw = trim((string) ($this->edicionAccion['hora_limite'] ?? ''));

                $ajustes = [
                    'titulo' => trim((string) ($this->edicionAccion['titulo'] ?? '')),
                    'descripcion' => trim((string) ($this->edicionAccion['descripcion'] ?? '')),
                    'contenido_documento' => trim((string) ($this->edicionAccion['contenido_documento'] ?? '')),
                    'fecha_limite' => $fechaLimiteRaw === '' ? null : $fechaLimiteRaw,
                    'hora_limite' => $horaLimiteRaw === '' ? null : $horaLimiteRaw,
                    'porcentaje' => $porcentajeRaw === '' ? null : $porcentajeRaw,
                ];
            } elseif ($herramientaAccion === 'aplicar_valoracion_abierta_confirmada') {
                $accionOriginal = IaAccionPendiente::query()
                    ->delDocente($docente)
                    ->pendientes()
                    ->find($accionId);

                if ($accionOriginal !== null) {
                    $originales = is_array($accionOriginal->parametros_validados['valoraciones'] ?? null)
                        ? array_values($accionOriginal->parametros_validados['valoraciones'])
                        : [];
                    $editadas = is_array($this->edicionAccion['valoraciones'] ?? null)
                        ? $this->edicionAccion['valoraciones']
                        : [];

                    $valoracionesAjustadas = [];

                    foreach ($originales as $indice => $orig) {
                        if (! is_array($orig) || ! isset($orig['respuesta_id'])) {
                            continue;
                        }

                        $valorNuevo = $editadas[$indice]['valoracion'] ?? ($orig['valoracion'] ?? null);

                        if (is_string($valorNuevo)) {
                            $valorNuevo = trim($valorNuevo);
                        }

                        $entrada = [
                            'respuesta_id' => (int) $orig['respuesta_id'],
                            'valoracion' => $valorNuevo,
                        ];

                        if (array_key_exists('justificacion', $orig) && $orig['justificacion'] !== null) {
                            $entrada['justificacion'] = (string) $orig['justificacion'];
                        }

                        $valoracionesAjustadas[] = $entrada;
                    }

                    $ajustes = [
                        'valoraciones' => $valoracionesAjustadas,
                    ];
                }
            } else {
                $ajustes = [
                    'titulo' => trim((string) ($this->edicionAccion['titulo'] ?? '')),
                    'fecha' => trim((string) ($this->edicionAccion['fecha'] ?? '')),
                    'hora_inicio' => trim((string) ($this->edicionAccion['hora_inicio'] ?? '')),
                    'hora_fin' => trim((string) ($this->edicionAccion['hora_fin'] ?? '')),
                    'porcentaje' => $porcentajeRaw === '' ? null : $porcentajeRaw,
                ];
            }
        }

        try {
            $respuesta = app(EjecutorHerramientasIa::class)->confirmarAccionPendiente(
                docente: $docente,
                accionId: $accionId,
                ajustesDocente: $ajustes,
            );
        } catch (AuthorizationException) {
            $this->cargarAccionesPendientesDeConversacion($docente, $this->conversacionActivaId);
            $this->errorAsistente = 'No tienes autorización para confirmar esta propuesta.';

            return;
        } catch (ValidationException $e) {
            $primerError = collect($e->errors())->flatten()->first();
            $this->cargarAccionesPendientesDeConversacion($docente, $this->conversacionActivaId);
            $this->errorAsistente = is_string($primerError) && $primerError !== ''
                ? $primerError
                : 'No fue posible confirmar la propuesta.';

            return;
        } catch (ModelNotFoundException) {
            $this->cargarAccionesPendientesDeConversacion($docente, $this->conversacionActivaId);
            $this->errorAsistente = 'La propuesta solicitada ya no existe.';

            return;
        }

        $this->accionEditandoId = null;
        $this->accionEditandoHerramienta = null;
        $this->edicionAccion = [];
        $this->cargarAccionesPendientesDeConversacion($docente, $this->conversacionActivaId);

        $resultado = is_array($respuesta['resultado'] ?? null) ? $respuesta['resultado'] : [];
        $titulo = trim((string) ($resultado['titulo'] ?? 'Borrador'));
        $herramientaConfirmada = (string) ($respuesta['accion']->herramienta ?? '');

        if ($herramientaConfirmada === 'crear_borrador_guia_estudio') {
            $temarioCreado = ! empty($resultado['temario_creado']) && ! empty($resultado['url_temario']);
            $urlVerPdf = ! empty($resultado['url_ver_pdf']) ? (string) $resultado['url_ver_pdf'] : null;
            $urlTemario = $temarioCreado ? (string) $resultado['url_temario'] : null;
            $urlGuias = (string) ($resultado['url_guias'] ?? route('docente.guias-estudio'));

            if ($temarioCreado) {
                $unidadesCount = (int) ($resultado['temario_unidades_count'] ?? 0);
                $temasCount = (int) ($resultado['temario_temas_count'] ?? 0);
                $etiquetaUnidades = $unidadesCount === 1 ? 'unidad' : 'unidades';
                $etiquetaTemas = $temasCount === 1 ? 'tema' : 'temas';
                $detalleTemario = $unidadesCount > 0
                    ? " ({$unidadesCount} {$etiquetaUnidades}, {$temasCount} {$etiquetaTemas})"
                    : '';

                $this->avisoAccion = ($respuesta['ya_ejecutada'] ?? false)
                    ? "Esta propuesta ya había sido confirmada. La guía de estudio «{$titulo}» y su temario{$detalleTemario} quedaron guardados en estado borrador en Guías de Estudio (invisible para estudiantes)."
                    : "Borrador de guía de estudio «{$titulo}» creado con su PDF y su temario{$detalleTemario} en Guías de Estudio (invisible para estudiantes hasta que la publiques).";

                if ($urlVerPdf !== null) {
                    $this->urlAccionConfirmada = $urlVerPdf;
                    $this->textoUrlAccionConfirmada = 'Ver PDF de la guía';
                    $this->urlSecundariaAccionConfirmada = $urlTemario;
                    $this->textoUrlSecundariaAccionConfirmada = 'Ver temario';
                    $this->urlTerciariaAccionConfirmada = $urlGuias;
                    $this->textoUrlTerciariaAccionConfirmada = 'Ir a Guías de Estudio';
                } else {
                    $this->urlAccionConfirmada = $urlTemario;
                    $this->textoUrlAccionConfirmada = 'Ver temario';
                    $this->urlSecundariaAccionConfirmada = $urlGuias;
                    $this->textoUrlSecundariaAccionConfirmada = 'Ir a Guías de Estudio';
                }
            } else {
                $this->avisoAccion = ($respuesta['ya_ejecutada'] ?? false)
                    ? "Esta propuesta ya había sido confirmada. La guía de estudio «{$titulo}» quedó guardada en estado borrador en Guías de Estudio (invisible para estudiantes)."
                    : "Borrador de guía de estudio «{$titulo}» creado con su PDF en Guías de Estudio (invisible para estudiantes hasta que la publiques).";
                $this->urlAccionConfirmada = $urlVerPdf ?? $urlGuias;
                $this->textoUrlAccionConfirmada = $urlVerPdf !== null ? 'Ver PDF de la guía' : 'Ir a Guías de Estudio';
                $this->urlSecundariaAccionConfirmada = $urlVerPdf !== null ? $urlGuias : null;
                $this->textoUrlSecundariaAccionConfirmada = $urlVerPdf !== null ? 'Ir a Guías de Estudio' : null;
            }
        } elseif ($herramientaConfirmada === 'editar_borrador_guia_estudio') {
            $esPublicada = (($resultado['estado'] ?? '') === 'publicada');
            $this->avisoAccion = ($respuesta['ya_ejecutada'] ?? false)
                ? "Esta propuesta ya había sido confirmada. Los cambios en la guía «{$titulo}» ya estaban aplicados."
                : ($esPublicada
                    ? "Guía publicada «{$titulo}» actualizada y PDF regenerado correctamente en la misma guía (permanece publicada)."
                    : "Borrador de guía de estudio «{$titulo}» actualizado y PDF regenerado correctamente (permanece en borrador).");
            $urlVerPdf = ! empty($resultado['url_ver_pdf']) ? (string) $resultado['url_ver_pdf'] : null;
            $urlGuias = (string) ($resultado['url_guias'] ?? route('docente.guias-estudio'));
            $this->urlAccionConfirmada = $urlVerPdf ?? $urlGuias;
            $this->textoUrlAccionConfirmada = $urlVerPdf !== null ? 'Ver PDF actualizado' : 'Ir a Guías de Estudio';
            $this->urlSecundariaAccionConfirmada = $urlVerPdf !== null ? $urlGuias : null;
            $this->textoUrlSecundariaAccionConfirmada = $urlVerPdf !== null ? 'Ir a Guías de Estudio' : null;
        } elseif ($herramientaConfirmada === 'eliminar_contenido_guia_estudio') {
            $esPublicada = (($resultado['estado'] ?? '') === 'publicada');
            $this->avisoAccion = ($respuesta['ya_ejecutada'] ?? false)
                ? "Esta propuesta ya había sido confirmada. El contenido seleccionado ya fue retirado de «{$titulo}»."
                : ($esPublicada
                    ? "Contenido retirado de la guía publicada «{$titulo}» y PDF regenerado correctamente en la misma guía (permanece publicada)."
                    : "Contenido retirado del borrador «{$titulo}» y PDF regenerado correctamente (permanece en borrador).");
            $urlVerPdf = ! empty($resultado['url_ver_pdf']) ? (string) $resultado['url_ver_pdf'] : null;
            $urlGuias = (string) ($resultado['url_guias'] ?? route('docente.guias-estudio'));
            $this->urlAccionConfirmada = $urlVerPdf ?? $urlGuias;
            $this->textoUrlAccionConfirmada = $urlVerPdf !== null ? 'Ver PDF actualizado' : 'Ir a Guías de Estudio';
            $this->urlSecundariaAccionConfirmada = $urlVerPdf !== null ? $urlGuias : null;
            $this->textoUrlSecundariaAccionConfirmada = $urlVerPdf !== null ? 'Ir a Guías de Estudio' : null;
        } elseif ($herramientaConfirmada === 'crear_borrador_taller') {
            $this->avisoAccion = ($respuesta['ya_ejecutada'] ?? false)
                ? "Esta propuesta ya había sido confirmada. El borrador PDF «{$titulo}» quedó guardado en Borradores en Actividades (no visible para estudiantes)."
                : "Borrador PDF «{$titulo}» guardado en Borradores en Actividades (no visible para estudiantes).";
            $this->urlAccionConfirmada = (string) ($resultado['url_borradores'] ?? route('docente.actividades'));
            $this->textoUrlAccionConfirmada = 'Ir a Borradores en Actividades';
        } elseif ($herramientaConfirmada === 'aplicar_valoracion_abierta_confirmada') {
            $notaTexto = isset($resultado['nota']) && $resultado['nota'] !== null
                ? number_format((float) $resultado['nota'], 2)
                : null;
            $pendientesRestantes = (int) ($resultado['pendientes'] ?? 0);
            $trasladoPendiente = (bool) ($resultado['traslado_oficial_pendiente'] ?? false);

            if ($respuesta['ya_ejecutada'] ?? false) {
                $this->avisoAccion = 'Esta valoración ya había sido confirmada y guardada en la evaluación digital. La tabla oficial de calificaciones no fue modificada.';
            } else {
                $detalleNota = $notaTexto !== null
                    ? " Nota del intento recalculada: {$notaTexto} / 5.00."
                    : " Quedan {$pendientesRestantes} respuesta(s) abierta(s) pendiente(s) en este intento.";
                $detalleTraslado = $trasladoPendiente
                    ? ' La nota oficial en Calificaciones no se trasladó automáticamente; puedes trasladarla desde Revisión de Quiz / Parciales.'
                    : ' La tabla oficial de calificaciones no fue modificada.';
                $this->avisoAccion = "Valoración guardada en la evaluación digital.{$detalleNota}{$detalleTraslado}";
            }

            $this->urlAccionConfirmada = (string) ($resultado['url_revision'] ?? route('docente.quizzes.revision'));
            $this->textoUrlAccionConfirmada = 'Ir a Revisión de Quiz / Parciales';
        } else {
            $this->avisoAccion = ($respuesta['ya_ejecutada'] ?? false)
                ? "Esta propuesta ya había sido confirmada. El borrador «{$titulo}» está en Quiz / Parciales."
                : "Borrador «{$titulo}» creado en estado borrador en Quiz / Parciales (sin publicar).";
            $this->urlAccionConfirmada = (string) ($resultado['url_borradores'] ?? route('docente.quizzes'));
            $this->textoUrlAccionConfirmada = 'Ir a Mis borradores';
        }

        if (! ($respuesta['ya_ejecutada'] ?? false)) {
            $this->notificarActualizacionSeccionesPorHerramienta($herramientaConfirmada, $resultado);
        }

        $this->dispatch('asistente-ia-scroll-abajo');
    }

    public function rechazarAccionPendiente(int $accionId): void
    {
        $docente = $this->autorizarDocente();
        $this->errorAsistente = null;
        $this->avisoAccion = null;
        $this->limpiarUrlsAccionConfirmada();

        if (! self::tablasIaDisponibles()) {
            $this->tablasDisponibles = false;
            $this->errorAsistente = 'El módulo del asistente aún no está disponible.';

            return;
        }

        try {
            $accionRechazada = app(EjecutorHerramientasIa::class)->rechazarAccionPendiente($docente, $accionId);
        } catch (AuthorizationException) {
            $this->cargarAccionesPendientesDeConversacion($docente, $this->conversacionActivaId);
            $this->errorAsistente = 'No tienes autorización para rechazar esta propuesta.';

            return;
        } catch (ValidationException $e) {
            $primerError = collect($e->errors())->flatten()->first();
            $this->cargarAccionesPendientesDeConversacion($docente, $this->conversacionActivaId);
            $this->errorAsistente = is_string($primerError) && $primerError !== ''
                ? $primerError
                : 'No fue posible rechazar la propuesta.';

            return;
        } catch (ModelNotFoundException) {
            $this->cargarAccionesPendientesDeConversacion($docente, $this->conversacionActivaId);
            $this->errorAsistente = 'La propuesta solicitada ya no existe.';

            return;
        }

        if ($this->accionEditandoId === $accionId) {
            $this->accionEditandoId = null;
            $this->accionEditandoHerramienta = null;
            $this->edicionAccion = [];
        }

        $this->cargarAccionesPendientesDeConversacion($docente, $this->conversacionActivaId);
        $this->avisoAccion = match ($accionRechazada->herramienta) {
            'aplicar_valoracion_abierta_confirmada' => 'Propuesta rechazada. No se guardó ninguna valoración.',
            'editar_borrador_guia_estudio', 'eliminar_contenido_guia_estudio' => 'Propuesta rechazada. No se modificó la guía de estudio.',
            'crear_borrador_guia_estudio' => 'Propuesta rechazada. No se creó ningún borrador de guía de estudio.',
            default => 'Propuesta rechazada. No se creó ningún borrador.',
        };
    }

    public function render()
    {
        return view('components.docente.⚡asistente-ia');
    }

    /**
     * Escapa todo el texto del asistente con e() primero y convierte únicamente
     * enlaces Markdown seguros [texto](url), URLs http(s) o rutas internas /docente/...
     * en enlaces clicables seguros (sin permitir javascript:, data: ni XSS).
     */
    public function formatearMensajeAsistenteHtml(string $texto): string
    {
        $escapado = e($texto);
        $hostLocal = mb_strtolower((string) (parse_url((string) config('app.url', ''), PHP_URL_HOST) ?: ''), 'UTF-8');

        $construirAncla = static function (string $url, string $etiqueta) use ($hostLocal): ?string {
            $esHttp = preg_match('/^https?:\/\/[A-Za-z0-9.-]+/i', $url) === 1;
            $esRutaDocente = preg_match('/^\/docente(?:\/|$)/i', $url) === 1;

            if (! $esHttp && ! $esRutaDocente) {
                return null;
            }

            $esInterno = $esRutaDocente;

            if ($esHttp && $hostLocal !== '') {
                $urlDecodificada = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $hostUrl = mb_strtolower((string) (parse_url($urlDecodificada, PHP_URL_HOST) ?: ''), 'UTF-8');
                $rutaUrl = (string) (parse_url($urlDecodificada, PHP_URL_PATH) ?: '');

                if ($hostUrl === $hostLocal && preg_match('/^\/docente(?:\/|$)/i', $rutaUrl) === 1) {
                    $esInterno = true;
                }
            }

            $atributosExtra = $esInterno
                ? ''
                : ' target="_blank" rel="noopener noreferrer"';

            return '<a href="'.$url.'"'.$atributosExtra.' class="font-semibold text-blue-700 underline break-all hover:text-blue-900">'.$etiqueta.'</a>';
        };

        $marcadores = [];

        // 1. Enlaces Markdown [etiqueta](https://... o /docente/...)
        $conMarkdown = preg_replace_callback(
            '/\[([^\]\r\n]{1,160})\]\(((?:https?:\/\/(?:[^\s)&]|&amp;)+)|(?:\/docente(?:\/(?:[^\s)&]|&amp;)*)?))\)/i',
            static function (array $coincidencias) use (&$marcadores, $construirAncla): string {
                $etiqueta = trim($coincidencias[1]);
                $url = $coincidencias[2];

                if ($etiqueta === '') {
                    return $coincidencias[0];
                }

                $ancla = $construirAncla($url, $etiqueta);

                if ($ancla === null) {
                    return $coincidencias[0];
                }

                $token = '__IA_LINK_'.count($marcadores).'__';
                $marcadores[$token] = $ancla;

                return $token;
            },
            $escapado
        ) ?? $escapado;

        // 2. URLs sueltas http(s)://... y rutas internas /docente/...
        $patron = '/(https?:\/\/(?:[^\s&`*]|&amp;)+)|((?<![A-Za-z0-9._~:\/-])\/docente(?:\/(?:[^\s&`*]|&amp;)*)?)/i';

        $conEnlaces = preg_replace_callback($patron, static function (array $coincidencias) use ($construirAncla): string {
            $bruto = $coincidencias[0];
            $cola = '';

            while ($bruto !== '' && preg_match('/([.,;:!?)\]}]+)$/', $bruto, $mCola) === 1) {
                $cola = $mCola[1].$cola;
                $bruto = substr($bruto, 0, -strlen($mCola[1]));
            }

            if ($bruto === '') {
                return $coincidencias[0];
            }

            $ancla = $construirAncla($bruto, $bruto);

            return $ancla !== null ? $ancla.$cola : $coincidencias[0];
        }, $conMarkdown) ?? $conMarkdown;

        return $marcadores !== []
            ? strtr($conEnlaces, $marcadores)
            : $conEnlaces;
    }

    /**
     * @param  array<int, array<string, mixed>>  $herramientasEjecutadas
     */
    private function notificarActualizacionDesdeHerramientasEjecutadas(array $herramientasEjecutadas): void
    {
        $eventos = [];

        foreach ($herramientasEjecutadas as $item) {
            if (! is_array($item) || empty($item['exitoso'])) {
                continue;
            }

            $nombre = trim((string) ($item['nombre'] ?? ''));

            if ($nombre === 'guardar_temario_guia') {
                $eventos['ia-guias-estudio-actualizadas'] = true;
            } elseif (str_contains($nombre, 'calendario') && ! str_starts_with($nombre, 'consultar_')) {
                $eventos['ia-calendario-actualizado'] = true;
                $eventos['calendario-notificaciones-actualizadas'] = true;
            }
        }

        foreach (array_keys($eventos) as $evento) {
            $this->dispatch($evento);
        }
    }

    /**
     * Despacha eventos Livewire hacia los módulos docentes montados en pantalla
     * para refrescar automáticamente la vista sin recargar manualmente la página.
     *
     * @param  array<string, mixed>  $resultado
     */
    private function notificarActualizacionSeccionesPorHerramienta(string $herramienta, array $resultado = []): void
    {
        $eventos = match ($herramienta) {
            'crear_borrador_guia_estudio',
            'editar_borrador_guia_estudio',
            'eliminar_contenido_guia_estudio',
            'guardar_temario_guia' => ['ia-guias-estudio-actualizadas'],
            'crear_borrador_taller' => ['ia-actividades-actualizadas'],
            'crear_borrador_evaluacion_digital' => ['ia-evaluaciones-digitales-actualizadas'],
            'aplicar_valoracion_abierta_confirmada' => ['ia-revision-evaluaciones-actualizada'],
            default => [],
        };

        if (
            ! empty($resultado['calendario_evento_id'])
            || ! empty($resultado['calendario_actualizado'])
            || (str_contains($herramienta, 'calendario') && ! str_starts_with($herramienta, 'consultar_'))
        ) {
            $eventos[] = 'ia-calendario-actualizado';
            $eventos[] = 'calendario-notificaciones-actualizadas';
        }

        foreach (array_values(array_unique($eventos)) as $evento) {
            $this->dispatch($evento);
        }
    }

    private function limpiarUrlsAccionConfirmada(): void
    {
        $this->urlAccionConfirmada = null;
        $this->textoUrlAccionConfirmada = null;
        $this->urlSecundariaAccionConfirmada = null;
        $this->textoUrlSecundariaAccionConfirmada = null;
        $this->urlTerciariaAccionConfirmada = null;
        $this->textoUrlTerciariaAccionConfirmada = null;
    }

    private function restaurarMensajeInputSiNoVacio(string $texto): void
    {
        if (trim($texto) !== '') {
            $this->mensajeInput = $texto;
        }
    }

    private function autorizarDocente(): Docente
    {
        if ($this->docenteCache !== null) {
            return $this->docenteCache;
        }

        $usuario = Auth::user();

        if (! $usuario) {
            abort(403, 'Debes iniciar sesión como docente.');
        }

        $rolNombre = mb_strtolower(trim((string) ($usuario->role?->nombre ?? '')), 'UTF-8');
        $docente = $usuario->docente;

        if ($rolNombre !== 'docente' || ! $docente) {
            abort(403, 'No tienes permisos para acceder al asistente docente.');
        }

        return $this->docenteCache = $docente;
    }

    /**
     * @return Collection<int, IaConversacion>
     */
    private function consultarConversaciones(Docente $docente): Collection
    {
        return IaConversacion::delDocente($docente)
            ->when(! $this->mostrarArchivadas, fn ($query) => $query->activas())
            ->orderByDesc('ultima_interaccion_at')
            ->orderByDesc('id')
            ->limit(self::LIMITE_CONVERSACIONES)
            ->get(['id', 'titulo', 'archivada_at', 'ultima_interaccion_at', 'mensajes_count']);
    }

    /**
     * @param  Collection<int, IaConversacion>  $conversaciones
     * @return array<int, array{id: int, titulo: string, archivada: bool, ultima_interaccion: string, mensajes_count: int}>
     */
    private function mapearConversaciones(Collection $conversaciones): array
    {
        return $conversaciones
            ->map(function (IaConversacion $conversacion): array {
                return [
                    'id' => (int) $conversacion->id,
                    'titulo' => (string) $conversacion->titulo,
                    'archivada' => $conversacion->estaArchivada(),
                    'ultima_interaccion' => $this->formatearFechaHora($conversacion->ultima_interaccion_at),
                    'mensajes_count' => (int) $conversacion->mensajes_count,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, IaConversacion>  $conversaciones
     */
    private function resolverConversacionInicial(Docente $docente, Collection $conversaciones): ?IaConversacion
    {
        $sesionId = session(self::SESION_CONVERSACION_ACTIVA);

        if (is_numeric($sesionId)) {
            $sesionIdInt = (int) $sesionId;
            $desdeLista = $conversaciones->first(
                fn (IaConversacion $conv): bool => (int) $conv->id === $sesionIdInt && ! $conv->estaArchivada()
            );

            if ($desdeLista !== null) {
                return $desdeLista;
            }

            if ($conversaciones->count() >= self::LIMITE_CONVERSACIONES) {
                $desdeBd = IaConversacion::delDocente($docente)
                    ->activas()
                    ->whereKey($sesionIdInt)
                    ->first(['id', 'titulo', 'archivada_at', 'ultima_interaccion_at', 'mensajes_count']);

                if ($desdeBd !== null) {
                    return $desdeBd;
                }
            }
        }

        $reciente = $conversaciones->first(
            fn (IaConversacion $conv): bool => ! $conv->estaArchivada()
        );

        if ($reciente !== null || ! $this->mostrarArchivadas) {
            return $reciente;
        }

        return IaConversacion::delDocente($docente)
            ->activas()
            ->orderByDesc('ultima_interaccion_at')
            ->orderByDesc('id')
            ->first(['id', 'titulo', 'archivada_at', 'ultima_interaccion_at', 'mensajes_count']);
    }

    private function cargarAccionesPendientesDeConversacion(Docente $docente, ?int $conversacionId): void
    {
        if ($conversacionId === null) {
            $this->accionesPendientes = [];

            return;
        }

        $ahora = now();

        $this->accionesPendientes = IaAccionPendiente::query()
            ->delDocente($docente)
            ->where('conversacion_id', $conversacionId)
            ->where('tipo', IaAccionPendiente::TIPO_ESCRITURA)
            ->pendientes()
            ->where(function ($query) use ($ahora): void {
                $query->whereNull('expira_at')
                    ->orWhere('expira_at', '>', $ahora);
            })
            ->orderBy('id')
            ->get(['id', 'herramienta', 'estado', 'resumen_docente', 'expira_at'])
            ->map(function (IaAccionPendiente $accion): array {
                return [
                    'id' => (int) $accion->id,
                    'herramienta' => (string) $accion->herramienta,
                    'estado' => (string) $accion->estado,
                    'resumen' => is_array($accion->resumen_docente) ? $accion->resumen_docente : [],
                    'expira_at' => $this->formatearFechaHora($accion->expira_at),
                ];
            })
            ->values()
            ->all();
    }

    private function cargarMensajesDeConversacion(int $conversacionId): void
    {
        $this->mensajes = IaMensaje::query()
            ->where('conversacion_id', $conversacionId)
            ->whereIn('rol', [IaMensaje::ROL_USER, IaMensaje::ROL_ASSISTANT])
            ->whereNotNull('contenido')
            ->orderBy('id')
            ->get(['id', 'rol', 'contenido', 'metadata', 'created_at'])
            ->filter(function (IaMensaje $mensaje): bool {
                if (trim((string) $mensaje->contenido) === '') {
                    return false;
                }

                if (
                    $mensaje->rol === IaMensaje::ROL_ASSISTANT
                    && is_array($mensaje->metadata['tool_calls'] ?? null)
                    && $mensaje->metadata['tool_calls'] !== []
                ) {
                    return false;
                }

                return true;
            })
            ->map(fn (IaMensaje $mensaje): array => $this->mapearMensaje($mensaje))
            ->values()
            ->all();
    }

    /**
     * @return array{id: int, rol: string, contenido: string, hora: string}
     */
    private function mapearMensaje(IaMensaje $mensaje): array
    {
        return [
            'id' => (int) $mensaje->id,
            'rol' => (string) $mensaje->rol,
            'contenido' => (string) $mensaje->contenido,
            'hora' => $this->formatearHora($mensaje->created_at),
        ];
    }

    private function formatearFechaHora(?CarbonInterface $fecha): string
    {
        if (! $fecha) {
            return '';
        }

        return $fecha
            ->toMutable()
            ->timezone(ObservabilidadLimitesIaService::ZONA_HORARIA)
            ->format('d/m/Y g:i A');
    }

    private function formatearHora(?CarbonInterface $fecha): string
    {
        if (! $fecha) {
            return '';
        }

        return $fecha
            ->toMutable()
            ->timezone(ObservabilidadLimitesIaService::ZONA_HORARIA)
            ->format('g:i A');
    }

    private function resolverIniciales(string $nombre): string
    {
        $palabras = preg_split('/\s+/u', trim($nombre), -1, PREG_SPLIT_NO_EMPTY);

        if (! is_array($palabras) || $palabras === []) {
            return 'D';
        }

        $iniciales = '';
        foreach (array_slice($palabras, 0, 2) as $palabra) {
            $iniciales .= mb_strtoupper(mb_substr($palabra, 0, 1, 'UTF-8'), 'UTF-8');
        }

        return $iniciales !== '' ? $iniciales : 'D';
    }

    private function formatearErrorProveedorSeguro(ErrorProveedorIaException $e): string
    {
        $mensaje = match ($e->codigoError) {
            'presupuesto_temporal_superado' => ErrorProveedorIaException::sanearMensaje($e->getMessage()),
            'rate_limit_docente' => trim(ErrorProveedorIaException::sanearMensaje($e->getMessage()))
                ?: 'Has alcanzado temporalmente el límite de solicitudes al asistente. Espera unos segundos e intenta nuevamente.',
            'limite_peticiones_docente' => trim(ErrorProveedorIaException::sanearMensaje($e->getMessage()))
                ?: 'Has alcanzado el límite de solicitudes permitido para tu cuenta en este período.',
            'limite_operacion_docente' => trim(ErrorProveedorIaException::sanearMensaje($e->getMessage()))
                ?: 'Has alcanzado el límite de solicitudes permitido para este tipo de operación en este período.',
            'presupuesto_docente_superado' => trim(ErrorProveedorIaException::sanearMensaje($e->getMessage()))
                ?: 'Has alcanzado el presupuesto de consumo de IA asignado a tu cuenta para este período.',
            'politica_limite_superada' => trim(ErrorProveedorIaException::sanearMensaje($e->getMessage()))
                ?: 'La solicitud no pudo procesarse porque se alcanzó un límite de uso configurado.',
            'autenticacion_invalida', 'api_key_faltante', 'configuracion_invalida' => 'El asistente de IA no está disponible por un problema de configuración o autenticación del servicio.',
            'saldo_agotado' => 'El servicio del asistente de IA alcanzó su límite de saldo temporalmente.',
            'rate_limit' => 'El asistente está recibiendo muchas solicitudes en este momento. Intenta de nuevo en unos segundos.',
            'timeout_o_conexion' => 'No se pudo conectar con el servicio de IA en este momento. Intenta nuevamente.',
            'error_servidor', 'respuesta_invalida', 'respuesta_vacia' => 'El servicio de IA no pudo responder en este momento. Intenta nuevamente más tarde.',
            default => trim(ErrorProveedorIaException::sanearMensaje($e->getMessage())),
        };

        return $mensaje !== ''
            ? $mensaje
            : 'No fue posible obtener respuesta del asistente en este momento.';
    }
}
