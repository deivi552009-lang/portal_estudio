<?php

namespace App\Services;

use App\Models\CalendarioEvento;
use App\Models\CalendarioNotificacion;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CalendarioNotificacionService
{
    private const CACHE_SYNC_VERSION_KEY = 'calendario_notif_sync_version';

    private const SYNC_CACHE_TTL_SEGUNDOS = 600;

    private const RESUMEN_CACHE_TTL_SEGUNDOS = 60;

    /**
     * @var array<string, bool>
     */
    private static array $tablaDisponibleCache = [];

    public function __construct(
        private readonly CalendarioService $calendarioService
    ) {}

    public static function tablaDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('calendario_notificaciones');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:calendario_notificaciones";

        if (self::$tablaDisponibleCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$tablaDisponibleCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable('calendario_notificaciones');

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$tablaDisponibleCache[$clave] = true;
        }

        return $existe;
    }

    public static function invalidarCacheSyncGlobal(): void
    {
        Cache::put(
            self::CACHE_SYNC_VERSION_KEY,
            uniqid('v_', true),
            now()->addDays(7)
        );
    }

    public static function invalidarCacheResumenUsuario(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        Cache::put(
            self::claveVersionResumenUsuario($userId),
            uniqid('u_', true),
            now()->addDays(7)
        );
    }

    private static function claveVersionResumenUsuario(int $userId): string
    {
        return "calendario_notif_user_ver:{$userId}";
    }

    public function debeSincronizarUsuario(int $userId, string $fecha): bool
    {
        if (app()->runningUnitTests()) {
            return true;
        }

        $version = (string) Cache::get(self::CACHE_SYNC_VERSION_KEY, 'v0');
        $clave = "calendario_notif_sync:{$version}:{$userId}:{$fecha}";

        return Cache::add($clave, true, now()->addSeconds(self::SYNC_CACHE_TTL_SEGUNDOS));
    }

    /**
     * Genera notificaciones idempotentes del día para un usuario (docente o estudiante).
     */
    public function generarNotificacionesDelDiaParaUsuario(User $user, ?CarbonInterface $hoy = null): int
    {
        if (! self::tablaDisponible()) {
            return 0;
        }

        $hoyBogota = ($hoy ? Carbon::instance($hoy)->copy() : Carbon::now(CalendarioService::ZONA_HORARIA))
            ->setTimezone(CalendarioService::ZONA_HORARIA)
            ->startOfDay();

        $fechaStr = $hoyBogota->toDateString();

        $docente = $user->docente;

        if ($docente !== null) {
            $items = $this->calendarioService->obtenerItemsEnRangoParaDocente(
                $docente,
                $hoyBogota,
                $hoyBogota
            );
        } elseif (($estudiante = $user->estudiante) !== null) {
            $items = $this->calendarioService->obtenerItemsEnRangoParaEstudiante(
                $estudiante,
                $hoyBogota,
                $hoyBogota
            );
        } else {
            return 0;
        }

        $itemsNotificables = array_values(array_filter(
            $items,
            function (array $item): bool {
                if (! in_array($item['origen_tipo'], CalendarioNotificacion::ORIGENES, true)) {
                    return false;
                }

                if ($item['origen_tipo'] === CalendarioNotificacion::ORIGEN_EVENTO) {
                    return (bool) ($item['notificar_el_dia'] ?? false);
                }

                return true;
            }
        ));

        if ($itemsNotificables === []) {
            return 0;
        }

        $existentes = CalendarioNotificacion::query()
            ->where('user_id', $user->id)
            ->whereDate('fecha_evento', $fechaStr)
            ->get(['origen_tipo', 'origen_id'])
            ->mapWithKeys(fn (CalendarioNotificacion $notif): array => [
                "{$notif->origen_tipo}:{$notif->origen_id}" => true,
            ]);

        $modelo = new CalendarioNotificacion;
        $ahora = now();
        $fechaEventoDb = $modelo->fromDateTime($fechaStr);
        $timestampDb = $modelo->fromDateTime($ahora);

        $nuevas = 0;
        $eventosNotificadosIds = [];

        foreach ($itemsNotificables as $item) {
            $claveOrigen = "{$item['origen_tipo']}:{$item['origen_id']}";

            if ($existentes->has($claveOrigen)) {
                continue;
            }

            $horaEvento = $this->resolverHoraEvento($item);
            $meta = $this->construirMetaDesdeItem($item);

            $insertadas = CalendarioNotificacion::query()->insertOrIgnore([
                'user_id' => (int) $user->id,
                'origen_tipo' => (string) $item['origen_tipo'],
                'origen_id' => (int) $item['origen_id'],
                'fecha_evento' => $fechaEventoDb,
                'hora_evento' => $horaEvento,
                'titulo' => mb_substr((string) $item['titulo'], 0, 255, 'UTF-8'),
                'mensaje' => $this->construirMensajeDesdeItem($item),
                'meta' => json_encode($meta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'leida_at' => null,
                'mostrada_toast_at' => null,
                'created_at' => $timestampDb,
                'updated_at' => $timestampDb,
            ]);

            if ($insertadas > 0) {
                $nuevas += $insertadas;

                if ($item['origen_tipo'] === CalendarioNotificacion::ORIGEN_EVENTO) {
                    $eventosNotificadosIds[] = (int) $item['origen_id'];
                }
            }
        }

        if ($eventosNotificadosIds !== []) {
            CalendarioEvento::query()
                ->whereIn('id', array_values(array_unique($eventosNotificadosIds)))
                ->whereNull('aviso_enviado_at')
                ->update(['aviso_enviado_at' => $ahora]);
        }

        if ($nuevas > 0) {
            self::invalidarCacheResumenUsuario((int) $user->id);
        }

        return $nuevas;
    }

    /**
     * Crea directamente la notificación del día para un evento recién guardado sin re-consultar el calendario completo.
     */
    public function crearNotificacionParaEventoDeHoy(CalendarioEvento $evento, User $user): int
    {
        if (! self::tablaDisponible() || ! (bool) $evento->notificar_el_dia) {
            return 0;
        }

        $hoyStr = Carbon::now(CalendarioService::ZONA_HORARIA)->toDateString();
        $fechaStr = $evento->fecha?->format('Y-m-d');

        if ($fechaStr !== $hoyStr) {
            return 0;
        }

        $horaTexto = $this->formatearHorarioEvento($evento->hora_inicio, $evento->hora_fin);
        $horaCorta = $this->formatearHora12($evento->hora_inicio);
        $horaEvento = $horaCorta !== null ? mb_substr($horaCorta, 0, 30, 'UTF-8') : null;
        $subtitulo = $this->resolverSubtituloEventoManual($evento);
        $ubicacion = is_string($evento->ubicacion) && trim($evento->ubicacion) !== ''
            ? trim($evento->ubicacion)
            : null;

        $mensajePartes = array_filter([
            $subtitulo,
            $horaTexto,
            $ubicacion,
        ], fn (?string $parte): bool => is_string($parte) && $parte !== '');

        $mensaje = $mensajePartes !== []
            ? implode(' · ', $mensajePartes)
            : 'Recordatorio de evento para hoy.';

        $esDestacadoRose = (bool) $evento->es_importante
            || $evento->tipo === CalendarioEvento::TIPO_IMPORTANTE;

        $color = match (true) {
            $esDestacadoRose => 'rose',
            in_array($evento->tipo, [
                CalendarioEvento::TIPO_INSTITUCIONAL,
                CalendarioEvento::TIPO_REUNION,
                CalendarioEvento::TIPO_TUTORIA,
            ], true) => 'amber',
            default => 'blue',
        };

        $grupoIds = $evento->relationLoaded('grupos')
            ? $evento->grupos->pluck('id')->map(fn ($id): int => (int) $id)->values()->all()
            : [];

        $meta = [
            'clave' => "evento-{$evento->id}",
            'color' => $color,
            'etiqueta' => $evento->etiquetaTipo(),
            'subtitulo' => $subtitulo,
            'hora_texto' => $horaTexto,
            'ubicacion' => $ubicacion,
            'es_importante' => (bool) $evento->es_importante,
            'grupo_ids' => $grupoIds,
        ];

        $modelo = new CalendarioNotificacion;
        $ahora = now();
        $fechaEventoDb = $modelo->fromDateTime($fechaStr);
        $timestampDb = $modelo->fromDateTime($ahora);

        $insertadas = CalendarioNotificacion::query()->insertOrIgnore([
            'user_id' => (int) $user->id,
            'origen_tipo' => CalendarioNotificacion::ORIGEN_EVENTO,
            'origen_id' => (int) $evento->id,
            'fecha_evento' => $fechaEventoDb,
            'hora_evento' => $horaEvento,
            'titulo' => mb_substr((string) $evento->titulo, 0, 255, 'UTF-8'),
            'mensaje' => $mensaje,
            'meta' => json_encode($meta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'leida_at' => null,
            'mostrada_toast_at' => null,
            'created_at' => $timestampDb,
            'updated_at' => $timestampDb,
        ]);

        if ($insertadas > 0 && $evento->aviso_enviado_at === null) {
            CalendarioEvento::query()
                ->whereKey($evento->id)
                ->whereNull('aviso_enviado_at')
                ->update(['aviso_enviado_at' => $ahora]);
            $evento->aviso_enviado_at = $ahora;
        }

        if ($insertadas > 0) {
            self::invalidarCacheResumenUsuario((int) $user->id);
        }

        return $insertadas;
    }

    /**
     * Notifica al docente de forma idempotente cuando se añade un nuevo evento al calendario tras publicar desde IA.
     */
    public function notificarNuevoEventoCalendarioDocente(CalendarioEvento $evento, Docente $docente): int
    {
        if (! self::tablaDisponible() || $docente->user_id === null) {
            return 0;
        }

        $evento->loadMissing(['grupos.materia']);

        $fechaStr = $evento->fecha?->format('Y-m-d')
            ?? Carbon::now(CalendarioService::ZONA_HORARIA)->toDateString();

        $fechaCarbon = Carbon::createFromFormat('Y-m-d', $fechaStr, CalendarioService::ZONA_HORARIA);
        $fechaBonita = $fechaCarbon instanceof Carbon ? $fechaCarbon->format('d/m/Y') : $fechaStr;

        $horaTexto = $this->formatearHorarioEvento($evento->hora_inicio, $evento->hora_fin);
        $horaCorta = $this->formatearHora12($evento->hora_inicio);
        $horaEvento = $horaCorta !== null ? mb_substr($horaCorta, 0, 30, 'UTF-8') : null;
        $subtitulo = $this->resolverSubtituloEventoManual($evento);
        $etiqueta = $evento->etiquetaTipo();

        $mensajeBase = "Se añadió \"{$evento->titulo}\" ({$etiqueta}) al calendario para el {$fechaBonita}";
        $detalles = array_filter([
            $horaTexto !== '' ? $horaTexto : null,
            $subtitulo !== '' ? $subtitulo : null,
        ], fn (?string $parte): bool => is_string($parte) && $parte !== '');

        $mensaje = $detalles !== []
            ? $mensajeBase.' · '.implode(' · ', $detalles)
            : $mensajeBase.'.';

        $esDestacadoRose = (bool) $evento->es_importante
            || in_array($evento->tipo, [
                CalendarioEvento::TIPO_IMPORTANTE,
                CalendarioEvento::TIPO_PARCIAL,
            ], true);

        $color = match (true) {
            $esDestacadoRose => 'rose',
            $evento->tipo === CalendarioEvento::TIPO_QUIZ => 'violet',
            in_array($evento->tipo, [
                CalendarioEvento::TIPO_INSTITUCIONAL,
                CalendarioEvento::TIPO_REUNION,
                CalendarioEvento::TIPO_TUTORIA,
            ], true) => 'amber',
            default => 'blue',
        };

        $grupoIds = $evento->grupos
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        $meta = [
            'clave' => "evento-{$evento->id}",
            'color' => $color,
            'etiqueta' => $etiqueta,
            'subtitulo' => $subtitulo,
            'hora_texto' => $horaTexto,
            'es_importante' => (bool) $evento->es_importante,
            'grupo_ids' => $grupoIds,
            'evento_id' => (int) $evento->id,
        ];

        $modelo = new CalendarioNotificacion;
        $ahora = now();
        $fechaEventoDb = $modelo->fromDateTime($fechaStr);
        $timestampDb = $modelo->fromDateTime($ahora);

        $insertadas = CalendarioNotificacion::query()->insertOrIgnore([
            'user_id' => (int) $docente->user_id,
            'origen_tipo' => CalendarioNotificacion::ORIGEN_EVENTO_CREADO,
            'origen_id' => (int) $evento->id,
            'fecha_evento' => $fechaEventoDb,
            'hora_evento' => $horaEvento,
            'titulo' => 'Nuevo evento añadido al calendario',
            'mensaje' => $mensaje,
            'meta' => json_encode($meta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'leida_at' => null,
            'mostrada_toast_at' => null,
            'created_at' => $timestampDb,
            'updated_at' => $timestampDb,
        ]);

        if ($insertadas > 0 && $fechaStr === Carbon::now(CalendarioService::ZONA_HORARIA)->toDateString()) {
            self::invalidarCacheSyncGlobal();
        }

        return $insertadas;
    }

    /**
     * Genera las notificaciones del día para todos los docentes y estudiantes en bloques de 100.
     */
    public function generarNotificacionesDelDiaGlobal(?CarbonInterface $hoy = null): int
    {
        if (! self::tablaDisponible()) {
            return 0;
        }

        $total = 0;

        User::query()
            ->where(function ($query): void {
                $query->whereHas('docente')
                    ->orWhereHas('estudiante');
            })
            ->with(['docente', 'estudiante'])
            ->orderBy('id')
            ->chunkById(100, function ($usuarios) use (&$total, $hoy): void {
                foreach ($usuarios as $usuario) {
                    $total += $this->generarNotificacionesDelDiaParaUsuario($usuario, $hoy);
                }
            });

        return $total;
    }

    /**
     * Envía notificaciones manuales idempotentes para un evento del docente a sus destinatarios.
     */
    public function notificarEventoManualmente(CalendarioEvento $evento, Docente $docente): int
    {
        if ((int) $evento->docente_id !== (int) $docente->id) {
            abort(403, 'No tienes permiso para notificar este evento.');
        }

        if (! self::tablaDisponible()) {
            return 0;
        }

        $evento->loadMissing(['grupos.materia', 'docente.user']);

        $userIds = [];

        if ($docente->user_id !== null) {
            $userIds[] = (int) $docente->user_id;
        }

        if ($evento->alcance === CalendarioEvento::ALCANCE_GRUPOS) {
            $grupoIds = $evento->grupos->pluck('id')->map(fn ($id): int => (int) $id)->all();

            if ($grupoIds !== []) {
                $estudianteUserIds = Estudiante::query()
                    ->whereHas('grupos', fn ($query) => $query->whereIn('grupos.id', $grupoIds))
                    ->whereNotNull('user_id')
                    ->pluck('user_id')
                    ->all();

                $userIds = array_merge($userIds, $estudianteUserIds);
            }
        } elseif ($evento->alcance === CalendarioEvento::ALCANCE_TODOS_GRUPOS) {
            $estudianteUserIds = Estudiante::query()
                ->whereHas('grupos', fn ($query) => $query->where('grupos.docente_id', $docente->id))
                ->whereNotNull('user_id')
                ->pluck('user_id')
                ->all();

            $userIds = array_merge($userIds, $estudianteUserIds);
        } else {
            $estudianteUserIds = Estudiante::query()
                ->whereNotNull('user_id')
                ->pluck('user_id')
                ->all();

            $userIds = array_merge($userIds, $estudianteUserIds);
        }

        $userIds = array_values(array_unique(array_filter(
            array_map('intval', $userIds),
            fn (int $id): bool => $id > 0
        )));

        $fechaStr = $evento->fecha?->format('Y-m-d')
            ?? Carbon::now(CalendarioService::ZONA_HORARIA)->toDateString();

        $horaTexto = $this->formatearHorarioEvento($evento->hora_inicio, $evento->hora_fin);
        $horaCorta = $this->formatearHora12($evento->hora_inicio);
        $horaEvento = $horaCorta !== null ? mb_substr($horaCorta, 0, 30, 'UTF-8') : null;

        $subtitulo = $this->resolverSubtituloEventoManual($evento);
        $ubicacion = is_string($evento->ubicacion) && trim($evento->ubicacion) !== ''
            ? trim($evento->ubicacion)
            : null;

        $mensajePartes = array_filter([
            $subtitulo,
            $horaTexto,
            $ubicacion,
        ], fn (?string $parte): bool => is_string($parte) && $parte !== '');

        $mensaje = $mensajePartes !== []
            ? implode(' · ', $mensajePartes)
            : 'Evento programado en el calendario.';

        $esDestacadoRose = (bool) $evento->es_importante
            || $evento->tipo === CalendarioEvento::TIPO_IMPORTANTE;

        $color = match (true) {
            $esDestacadoRose => 'rose',
            in_array($evento->tipo, [
                CalendarioEvento::TIPO_INSTITUCIONAL,
                CalendarioEvento::TIPO_REUNION,
                CalendarioEvento::TIPO_TUTORIA,
            ], true) => 'amber',
            default => 'blue',
        };

        $meta = [
            'clave' => "evento-{$evento->id}",
            'color' => $color,
            'etiqueta' => $evento->etiquetaTipo(),
            'subtitulo' => $subtitulo,
            'hora_texto' => $horaTexto,
            'ubicacion' => $ubicacion,
            'es_importante' => (bool) $evento->es_importante,
            'grupo_ids' => $evento->grupos->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
        ];

        $metaJson = json_encode($meta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $modelo = new CalendarioNotificacion;
        $ahoraUtc = Carbon::now(CalendarioService::ZONA_HORARIA)->utc();
        $fechaEventoDb = $modelo->fromDateTime($fechaStr);
        $timestampDb = $modelo->fromDateTime($ahoraUtc);

        return DB::transaction(function () use (
            $evento,
            $userIds,
            $fechaStr,
            $fechaEventoDb,
            $horaEvento,
            $mensaje,
            $metaJson,
            $ahoraUtc,
            $timestampDb
        ): int {
            $creadas = 0;

            if ($userIds !== []) {
                $yaNotificados = CalendarioNotificacion::query()
                    ->where('origen_tipo', CalendarioNotificacion::ORIGEN_EVENTO)
                    ->where('origen_id', $evento->id)
                    ->whereDate('fecha_evento', $fechaStr)
                    ->whereIn('user_id', $userIds)
                    ->pluck('user_id')
                    ->map(fn ($id): int => (int) $id)
                    ->flip();

                foreach ($userIds as $userId) {
                    if ($yaNotificados->has($userId)) {
                        continue;
                    }

                    $insertadas = CalendarioNotificacion::query()->insertOrIgnore([
                        'user_id' => $userId,
                        'origen_tipo' => CalendarioNotificacion::ORIGEN_EVENTO,
                        'origen_id' => (int) $evento->id,
                        'fecha_evento' => $fechaEventoDb,
                        'hora_evento' => $horaEvento,
                        'titulo' => mb_substr((string) $evento->titulo, 0, 255, 'UTF-8'),
                        'mensaje' => $mensaje,
                        'meta' => $metaJson,
                        'leida_at' => null,
                        'mostrada_toast_at' => null,
                        'created_at' => $timestampDb,
                        'updated_at' => $timestampDb,
                    ]);

                    $creadas += $insertadas;
                }
            }

            $evento->aviso_enviado_at = $ahoraUtc;
            $evento->save();

            if ($creadas > 0) {
                foreach ($userIds as $uid) {
                    self::invalidarCacheResumenUsuario((int) $uid);
                }
            }

            return $creadas;
        });
    }

    /**
     * Devuelve el resumen de notificaciones (contador no leídas, recientes y toasts pendientes).
     *
     * @return array{
     *     no_leidas: int,
     *     notificaciones: array<int, array<string, mixed>>,
     *     toasts_pendientes: array<int, array<string, mixed>>
     * }
     */
    public function obtenerResumenParaUsuario(User $user, int $limite = 15): array
    {
        if (! self::tablaDisponible()) {
            return [
                'no_leidas' => 0,
                'notificaciones' => [],
                'toasts_pendientes' => [],
            ];
        }

        $limiteReal = max(1, $limite);

        if (app()->runningUnitTests()) {
            return $this->construirResumenParaUsuario($user, $limiteReal);
        }

        $versionGlobal = (string) Cache::get(self::CACHE_SYNC_VERSION_KEY, 'v0');
        $versionUsuario = (string) Cache::get(self::claveVersionResumenUsuario((int) $user->id), 'u0');
        $claveCache = "calendario_notif_resumen:{$versionGlobal}:{$versionUsuario}:{$user->id}:{$limiteReal}";

        return Cache::remember(
            $claveCache,
            now()->addSeconds(self::RESUMEN_CACHE_TTL_SEGUNDOS),
            fn (): array => $this->construirResumenParaUsuario($user, $limiteReal)
        );
    }

    /**
     * @return array{
     *     no_leidas: int,
     *     notificaciones: array<int, array<string, mixed>>,
     *     toasts_pendientes: array<int, array<string, mixed>>
     * }
     */
    private function construirResumenParaUsuario(User $user, int $limiteReal): array
    {

        $registros = CalendarioNotificacion::query()
            ->where('user_id', $user->id)
            ->orderByDesc('fecha_evento')
            ->orderByDesc('id')
            ->limit($limiteReal)
            ->get();

        $noLeidas = $registros->count() < $limiteReal
            ? $registros->whereNull('leida_at')->count()
            : CalendarioNotificacion::query()
                ->where('user_id', $user->id)
                ->noLeidas()
                ->count();

        $notificaciones = $registros
            ->map(fn (CalendarioNotificacion $notif): array => $this->normalizarNotificacion($notif))
            ->values()
            ->all();

        $haceDosDiasStr = Carbon::now(CalendarioService::ZONA_HORARIA)
            ->subDays(2)
            ->toDateString();
        $haceDosDiasUtc = now()->subDays(2);

        $toastsPendientes = $registros
            ->filter(function (CalendarioNotificacion $notif) use ($haceDosDiasStr, $haceDosDiasUtc): bool {
                if ($notif->leida_at !== null || $notif->mostrada_toast_at !== null) {
                    return false;
                }

                $fechaEvento = $notif->fecha_evento?->format('Y-m-d');

                return ($fechaEvento !== null && $fechaEvento >= $haceDosDiasStr)
                    || ($notif->created_at !== null && $notif->created_at->gte($haceDosDiasUtc));
            })
            ->sortByDesc('id')
            ->take(5)
            ->map(fn (CalendarioNotificacion $notif): array => $this->normalizarNotificacion($notif))
            ->values()
            ->all();

        return [
            'no_leidas' => $noLeidas,
            'notificaciones' => $notificaciones,
            'toasts_pendientes' => $toastsPendientes,
        ];
    }

    public function marcarLeida(User $user, int $notificacionId): void
    {
        if (! self::tablaDisponible()) {
            return;
        }

        CalendarioNotificacion::query()
            ->where('user_id', $user->id)
            ->whereKey($notificacionId)
            ->whereNull('leida_at')
            ->update(['leida_at' => now()]);

        self::invalidarCacheResumenUsuario((int) $user->id);
    }

    public function marcarTodasLeidas(User $user): void
    {
        if (! self::tablaDisponible()) {
            return;
        }

        CalendarioNotificacion::query()
            ->where('user_id', $user->id)
            ->whereNull('leida_at')
            ->update(['leida_at' => now()]);

        self::invalidarCacheResumenUsuario((int) $user->id);
    }

    /**
     * @param  array<int, mixed>  $ids
     */
    public function marcarToastsMostrados(User $user, array $ids): void
    {
        if (! self::tablaDisponible()) {
            return;
        }

        $idsLimpios = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            fn (int $id): bool => $id > 0
        )));

        if ($idsLimpios === []) {
            return;
        }

        CalendarioNotificacion::query()
            ->where('user_id', $user->id)
            ->whereIn('id', $idsLimpios)
            ->whereNull('mostrada_toast_at')
            ->update(['mostrada_toast_at' => now()]);

        self::invalidarCacheResumenUsuario((int) $user->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizarNotificacion(CalendarioNotificacion $notif): array
    {
        return [
            'id' => (int) $notif->id,
            'origen_tipo' => (string) $notif->origen_tipo,
            'origen_id' => (int) $notif->origen_id,
            'fecha_evento' => $notif->fecha_evento?->format('Y-m-d'),
            'hora_evento' => $notif->hora_evento,
            'titulo' => (string) $notif->titulo,
            'mensaje' => (string) $notif->mensaje,
            'meta' => is_array($notif->meta) ? $notif->meta : [],
            'leida' => $notif->leida_at !== null,
            'leida_at' => $notif->leida_at?->toIso8601String(),
            'mostrada_toast_at' => $notif->mostrada_toast_at?->toIso8601String(),
            'created_at' => $notif->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function resolverHoraEvento(array $item): ?string
    {
        $hora = $item['hora_corta'] ?? $item['hora_texto'] ?? null;

        if (! is_string($hora) || trim($hora) === '') {
            return null;
        }

        return mb_substr(trim($hora), 0, 30, 'UTF-8');
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function construirMetaDesdeItem(array $item): array
    {
        return [
            'clave' => $item['clave'] ?? null,
            'color' => $item['color'] ?? 'blue',
            'etiqueta' => $item['etiqueta'] ?? null,
            'subtitulo' => $item['subtitulo'] ?? null,
            'hora_texto' => $item['hora_texto'] ?? null,
            'ubicacion' => $item['ubicacion'] ?? null,
            'es_importante' => (bool) ($item['es_importante'] ?? false),
            'grupo_ids' => $item['grupo_ids'] ?? [],
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function construirMensajeDesdeItem(array $item): string
    {
        $subtitulo = is_string($item['subtitulo'] ?? null) ? trim($item['subtitulo']) : '';
        $horaTexto = is_string($item['hora_texto'] ?? null) ? trim($item['hora_texto']) : '';
        $ubicacion = is_string($item['ubicacion'] ?? null) ? trim($item['ubicacion']) : '';

        return match ($item['origen_tipo']) {
            CalendarioNotificacion::ORIGEN_TALLER => implode(' · ', array_filter([
                $horaTexto !== '' ? "Fecha límite hoy ({$horaTexto})" : 'Fecha límite hoy',
                $subtitulo,
            ])),
            CalendarioNotificacion::ORIGEN_EVALUACION_DIGITAL,
            CalendarioNotificacion::ORIGEN_EVALUACION => implode(' · ', array_filter([
                $horaTexto !== '' ? "Programado para hoy ({$horaTexto})" : 'Programado para hoy',
                $subtitulo,
            ])),
            default => implode(' · ', array_filter([
                $subtitulo,
                $horaTexto,
                $ubicacion,
            ])) ?: 'Recordatorio de evento para hoy.',
        };
    }

    private function resolverSubtituloEventoManual(CalendarioEvento $evento): string
    {
        if ($evento->alcance === CalendarioEvento::ALCANCE_TODOS_ALUMNOS) {
            return 'General · Todos los alumnos';
        }

        if ($evento->alcance === CalendarioEvento::ALCANCE_TODOS_GRUPOS) {
            return 'Todos los grupos';
        }

        $materias = $evento->grupos
            ->map(fn (Grupo $grupo): ?string => $grupo->materia?->nombre)
            ->filter(fn (?string $nombre): bool => is_string($nombre) && $nombre !== '')
            ->unique()
            ->values()
            ->all();

        return $materias !== [] ? implode(', ', $materias) : 'Grupos seleccionados';
    }

    private function formatearHora12(?string $hora): ?string
    {
        if (! is_string($hora) || trim($hora) === '') {
            return null;
        }

        $horaLimpia = trim($hora);

        foreach (['H:i:s', 'H:i'] as $formato) {
            if (Carbon::hasFormat($horaLimpia, $formato)) {
                $parsed = Carbon::createFromFormat($formato, $horaLimpia);

                if ($parsed instanceof Carbon) {
                    return $parsed->format('h:i A');
                }
            }
        }

        return null;
    }

    private function formatearHorarioEvento(?string $horaInicio, ?string $horaFin): string
    {
        $inicio12 = $this->formatearHora12($horaInicio);

        if ($inicio12 === null) {
            return 'Todo el día';
        }

        $fin12 = $this->formatearHora12($horaFin);

        return $fin12 !== null ? "{$inicio12} - {$fin12}" : $inicio12;
    }
}
