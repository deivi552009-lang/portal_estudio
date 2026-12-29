<?php

namespace App\Services;

use App\Mail\ReciboPagoMail;
use App\Models\CalendarioEvento;
use App\Models\CalendarioNotificacion;
use App\Models\CobroEstudiante;
use App\Models\CobroNotificacion;
use App\Models\ConfiguracionCobro;
use App\Models\DescuentoCobro;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\PagoCobro;
use App\Models\Periodo;
use App\Models\Programa;
use App\Models\ProgramaEstudiante;
use App\Models\TarifaCobro;
use App\Support\CobrosPresentacion;
use Carbon\Carbon;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CobrosService
{
    public const ZONA_HORARIA = 'America/Bogota';

    public const CARPETA_SOPORTES = 'cobros_soportes';

    public const CACHE_BADGE_TTL_SEGUNDOS = 30;

    /**
     * @var array<int, string>
     */
    private const TABLAS_PRINCIPALES = [
        'configuracion_cobros',
        'tarifas_cobro',
        'descuentos_cobro',
        'cobros_estudiantes',
        'pagos_cobro',
    ];

    private const CACHE_CONFIG_TTL_MINUTOS = 10;

    /**
     * @var array<string, bool>
     */
    private static array $tablaDisponibleCache = [];

    /**
     * @var array<int, bool>
     */
    private static array $moduloActivoCache = [];

    /**
     * @var array<int, ConfiguracionCobro>
     */
    private array $configuracionPorDocenteCache = [];

    public static function tablasDisponibles(): bool
    {
        if (app()->runningUnitTests()) {
            foreach (self::TABLAS_PRINCIPALES as $tabla) {
                if (! Schema::hasTable($tabla)) {
                    return false;
                }
            }

            return true;
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $claveAgrupada = "schema_has_tables:{$connection}:{$schema}:cobros_principales";

        if (array_key_exists($claveAgrupada, self::$tablaDisponibleCache)) {
            return self::$tablaDisponibleCache[$claveAgrupada];
        }

        $enCache = Cache::get($claveAgrupada);

        if (is_bool($enCache)) {
            self::$tablaDisponibleCache[$claveAgrupada] = $enCache;

            return $enCache;
        }

        $todasExisten = true;

        foreach (self::TABLAS_PRINCIPALES as $tabla) {
            if (! Schema::hasTable($tabla)) {
                $todasExisten = false;
                break;
            }
        }

        Cache::put(
            $claveAgrupada,
            $todasExisten,
            $todasExisten ? now()->addHours(12) : now()->addSeconds(30)
        );
        self::$tablaDisponibleCache[$claveAgrupada] = $todasExisten;

        return $todasExisten;
    }

    public static function moduloActivoParaDocente(int $docenteId): bool
    {
        if ($docenteId <= 0 || ! self::tablasDisponibles()) {
            return false;
        }

        if (app()->runningUnitTests()) {
            return (bool) (ConfiguracionCobro::query()
                ->where('docente_id', $docenteId)
                ->value('modulo_activo') ?? false);
        }

        if (array_key_exists($docenteId, self::$moduloActivoCache)) {
            return self::$moduloActivoCache[$docenteId];
        }

        $activo = (bool) Cache::remember(
            self::claveModuloActivoDocente($docenteId),
            now()->addMinutes(self::CACHE_CONFIG_TTL_MINUTOS),
            static fn (): bool => (bool) (ConfiguracionCobro::query()
                ->where('docente_id', $docenteId)
                ->value('modulo_activo') ?? false)
        );

        self::$moduloActivoCache[$docenteId] = $activo;

        return $activo;
    }

    public static function invalidarCacheConfigDocente(int $docenteId): void
    {
        if ($docenteId <= 0) {
            return;
        }

        unset(self::$moduloActivoCache[$docenteId]);
        Cache::forget(self::claveModuloActivoDocente($docenteId));
    }

    public static function tablaNotificacionesDisponible(): bool
    {
        return self::verificarTablaDisponible('cobros_notificaciones');
    }

    public static function columnasDistribucionDisponibles(): bool
    {
        $columnas = [
            'distribuir_en_mensualidades',
            'saldo_matricula_pendiente_distribuir',
            'cuota_matricula_incluida',
        ];

        if (app()->runningUnitTests()) {
            if (! Schema::hasTable('cobros_estudiantes')) {
                return false;
            }

            foreach ($columnas as $columna) {
                if (! Schema::hasColumn('cobros_estudiantes', $columna)) {
                    return false;
                }
            }

            return true;
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_cols:{$connection}:{$schema}:cobros_estudiantes:distribucion";

        if (array_key_exists($clave, self::$tablaDisponibleCache)) {
            return self::$tablaDisponibleCache[$clave];
        }

        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            self::$tablaDisponibleCache[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('cobros_estudiantes');

        if ($existe) {
            foreach ($columnas as $columna) {
                if (! Schema::hasColumn('cobros_estudiantes', $columna)) {
                    $existe = false;
                    break;
                }
            }
        }

        $ttl = $existe ? now()->addHours(12) : now()->addSeconds(30);
        Cache::put($clave, $existe, $ttl);
        self::$tablaDisponibleCache[$clave] = $existe;

        return $existe;
    }

    public static function columnaTarifaOrigenDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('tarifas_cobro')
                && Schema::hasColumn('tarifas_cobro', 'tarifa_origen_id');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_cols:{$connection}:{$schema}:tarifas_cobro:tarifa_origen_id";

        if (array_key_exists($clave, self::$tablaDisponibleCache)) {
            return self::$tablaDisponibleCache[$clave];
        }

        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            self::$tablaDisponibleCache[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('tarifas_cobro')
            && Schema::hasColumn('tarifas_cobro', 'tarifa_origen_id');

        $ttl = $existe ? now()->addHours(12) : now()->addSeconds(30);
        Cache::put($clave, $existe, $ttl);
        self::$tablaDisponibleCache[$clave] = $existe;

        return $existe;
    }

    public static function columnasBecasDisponibles(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('descuentos_cobro')
                && Schema::hasColumn('descuentos_cobro', 'es_beca')
                && Schema::hasColumn('descuentos_cobro', 'estudiante_id');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_cols:{$connection}:{$schema}:descuentos_cobro:becas";

        if (array_key_exists($clave, self::$tablaDisponibleCache)) {
            return self::$tablaDisponibleCache[$clave];
        }

        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            self::$tablaDisponibleCache[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('descuentos_cobro')
            && Schema::hasColumn('descuentos_cobro', 'es_beca')
            && Schema::hasColumn('descuentos_cobro', 'estudiante_id');

        $ttl = $existe ? now()->addHours(12) : now()->addSeconds(30);
        Cache::put($clave, $existe, $ttl);
        self::$tablaDisponibleCache[$clave] = $existe;

        return $existe;
    }

    public static function columnasBecaEnPagosDisponibles(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('pagos_cobro')
                && Schema::hasColumn('pagos_cobro', 'beca_cobro_id')
                && Schema::hasColumn('pagos_cobro', 'beca_aplicada_monto');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_cols:{$connection}:{$schema}:pagos_cobro:beca";

        if (array_key_exists($clave, self::$tablaDisponibleCache)) {
            return self::$tablaDisponibleCache[$clave];
        }

        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            self::$tablaDisponibleCache[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('pagos_cobro')
            && Schema::hasColumn('pagos_cobro', 'beca_cobro_id')
            && Schema::hasColumn('pagos_cobro', 'beca_aplicada_monto');

        $ttl = $existe ? now()->addHours(12) : now()->addSeconds(30);
        Cache::put($clave, $existe, $ttl);
        self::$tablaDisponibleCache[$clave] = $existe;

        return $existe;
    }

    public static function columnaFechaInicioPagosDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('tarifas_cobro')
                && Schema::hasColumn('tarifas_cobro', 'fecha_inicio_pagos');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_cols:{$connection}:{$schema}:tarifas_cobro:fecha_inicio_pagos";

        if (array_key_exists($clave, self::$tablaDisponibleCache)) {
            return self::$tablaDisponibleCache[$clave];
        }

        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            self::$tablaDisponibleCache[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('tarifas_cobro')
            && Schema::hasColumn('tarifas_cobro', 'fecha_inicio_pagos');

        $ttl = $existe ? now()->addHours(12) : now()->addSeconds(30);
        Cache::put($clave, $existe, $ttl);
        self::$tablaDisponibleCache[$clave] = $existe;

        return $existe;
    }

    public static function columnasPeriodoYAlertaMesSiguienteDisponibles(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('tarifas_cobro')
                && Schema::hasColumn('tarifas_cobro', 'periodo_id')
                && Schema::hasColumn('tarifas_cobro', 'iniciar_alertas_mes_siguiente');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_cols:{$connection}:{$schema}:tarifas_cobro:periodo_y_alerta";

        if (array_key_exists($clave, self::$tablaDisponibleCache)) {
            return self::$tablaDisponibleCache[$clave];
        }

        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            self::$tablaDisponibleCache[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('tarifas_cobro')
            && Schema::hasColumn('tarifas_cobro', 'periodo_id')
            && Schema::hasColumn('tarifas_cobro', 'iniciar_alertas_mes_siguiente');

        $ttl = $existe ? now()->addHours(12) : now()->addSeconds(30);
        Cache::put($clave, $existe, $ttl);
        self::$tablaDisponibleCache[$clave] = $existe;

        return $existe;
    }

    public static function tablaPreferenciasEstudiantesDisponible(): bool
    {
        return self::verificarTablaDisponible('cobros_preferencias_estudiantes');
    }

    public static function resetCacheTablas(): void
    {
        self::$tablaDisponibleCache = [];
        self::$moduloActivoCache = [];

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');

        $tablas = array_merge(self::TABLAS_PRINCIPALES, ['cobros_notificaciones', 'cobros_preferencias_estudiantes']);

        Cache::forget("schema_has_tables:{$connection}:{$schema}:cobros_principales");

        foreach ($tablas as $tabla) {
            Cache::forget("schema_has_table:{$connection}:{$schema}:{$tabla}");
        }

        Cache::forget("schema_has_cols:{$connection}:{$schema}:cobros_estudiantes:distribucion");
        Cache::forget("schema_has_cols:{$connection}:{$schema}:tarifas_cobro:tarifa_origen_id");
        Cache::forget("schema_has_cols:{$connection}:{$schema}:descuentos_cobro:becas");
        Cache::forget("schema_has_cols:{$connection}:{$schema}:pagos_cobro:beca");
        Cache::forget("schema_has_cols:{$connection}:{$schema}:tarifas_cobro:fecha_inicio_pagos");
        Cache::forget("schema_has_cols:{$connection}:{$schema}:tarifas_cobro:periodo_y_alerta");
    }

    /**
     * @return array<int, bool>
     */
    public function obtenerMapaFinanciarAMeses(int $docenteId): array
    {
        if ($docenteId <= 0 || ! self::tablaPreferenciasEstudiantesDisponible()) {
            return [];
        }

        return DB::table('cobros_preferencias_estudiantes')
            ->where('docente_id', $docenteId)
            ->pluck('financiar_a_meses', 'estudiante_id')
            ->map(static fn ($valor): bool => (bool) $valor)
            ->all();
    }

    public function obtenerFinanciarAMesesEstudiante(int $docenteId, int $estudianteId): bool
    {
        if ($docenteId <= 0 || $estudianteId <= 0 || ! self::tablaPreferenciasEstudiantesDisponible()) {
            return false;
        }

        return (bool) DB::table('cobros_preferencias_estudiantes')
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->value('financiar_a_meses');
    }

    /**
     * @throws ValidationException
     */
    public function actualizarFinanciarAMesesEstudiante(Docente $docente, int $estudianteId, bool $activo): bool
    {
        if (! self::tablaPreferenciasEstudiantesDisponible()) {
            throw ValidationException::withMessages([
                'financiar_a_meses' => 'La tabla de preferencias de financiamiento aún no está disponible. Ejecuta la migración pendiente.',
            ]);
        }

        $docenteId = (int) $docente->id;

        if ($estudianteId <= 0 || $this->obtenerGrupoIdsEstudianteDocente($docenteId, $estudianteId) === []) {
            throw ValidationException::withMessages([
                'estudiante_id' => 'El estudiante seleccionado no pertenece a tus grupos.',
            ]);
        }

        $ahora = now();
        $existe = DB::table('cobros_preferencias_estudiantes')
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->exists();

        if ($existe) {
            DB::table('cobros_preferencias_estudiantes')
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->update([
                    'financiar_a_meses' => $activo,
                    'updated_at' => $ahora,
                ]);
        } else {
            DB::table('cobros_preferencias_estudiantes')->insert([
                'docente_id' => $docenteId,
                'estudiante_id' => $estudianteId,
                'financiar_a_meses' => $activo,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }

        self::invalidarCacheMoraDocente($docenteId);

        return $activo;
    }

    /**
     * @param  array<int, array<string, mixed>>  $cobrosActivos
     */
    public static function resolverEstadoConsolidadoEstudiante(array $cobrosActivos, bool $financiarAMeses): string
    {
        $saldoTotal = 0;
        $pagadoTotal = 0;
        $tieneEnMora = false;
        $tieneAbono = false;
        $tieneMensualidadPagada = false;
        $todosPendientesEnEspera = true;
        $hayPendientes = false;

        foreach ($cobrosActivos as $c) {
            $saldo = (int) ($c['saldo'] ?? 0);
            $pagado = (int) ($c['pagado'] ?? 0);
            $estado = (string) ($c['estado'] ?? CobroEstudiante::ESTADO_PENDIENTE);
            $tipo = (string) ($c['tarifa_tipo'] ?? '');

            $saldoTotal += $saldo;
            $pagadoTotal += $pagado;

            if ($saldo > 0) {
                $hayPendientes = true;

                if ($estado === CobroEstudiante::ESTADO_EN_MORA) {
                    $tieneEnMora = true;
                }

                if ($estado === CobroEstudiante::ESTADO_ABONO) {
                    $tieneAbono = true;
                }

                if ($estado !== CobroEstudiante::ESTADO_EN_ESPERA) {
                    $todosPendientesEnEspera = false;
                }
            } elseif ($tipo === TarifaCobro::TIPO_MENSUALIDAD && $pagado > 0) {
                $tieneMensualidadPagada = true;
            }
        }

        if ($tieneEnMora) {
            return CobroEstudiante::ESTADO_EN_MORA;
        }

        if ($saldoTotal === 0) {
            return CobroEstudiante::ESTADO_AL_DIA;
        }

        if ($hayPendientes && $todosPendientesEnEspera && ($pagadoTotal === 0 || ($financiarAMeses && ! $tieneMensualidadPagada))) {
            return CobroEstudiante::ESTADO_EN_ESPERA;
        }

        if ($tieneAbono) {
            return CobroEstudiante::ESTADO_ABONO;
        }

        if ($financiarAMeses && $tieneMensualidadPagada) {
            return CobroEstudiante::ESTADO_AL_DIA;
        }

        if (! $financiarAMeses && $pagadoTotal > 0) {
            return CobroEstudiante::ESTADO_ABONO;
        }

        return CobroEstudiante::ESTADO_PENDIENTE;
    }

    public static function contarMoraDocente(int $docenteId): int
    {
        if ($docenteId <= 0 || ! self::tablasDisponibles()) {
            return 0;
        }

        $contar = static function () use ($docenteId): int {
            $moduloActivo = (bool) ConfiguracionCobro::query()
                ->where('docente_id', $docenteId)
                ->value('modulo_activo');

            if (! $moduloActivo) {
                return 0;
            }

            return CobroEstudiante::query()
                ->where('docente_id', $docenteId)
                ->where('estado', CobroEstudiante::ESTADO_EN_MORA)
                ->where('saldo', '>', 0)
                ->count();
        };

        if (app()->runningUnitTests()) {
            return $contar();
        }

        return (int) Cache::remember(
            self::claveBadgeMoraDocente($docenteId),
            now()->addSeconds(self::CACHE_BADGE_TTL_SEGUNDOS),
            $contar
        );
    }

    public static function invalidarCacheMoraDocente(int $docenteId): void
    {
        if ($docenteId <= 0) {
            return;
        }

        Cache::forget(self::claveBadgeMoraDocente($docenteId));
    }

    public static function contarNotificacionesEstudiante(int $estudianteId): int
    {
        if ($estudianteId <= 0 || ! self::tablaNotificacionesDisponible()) {
            return 0;
        }

        $contar = static function () use ($estudianteId): int {
            return CobroNotificacion::query()
                ->where('estudiante_id', $estudianteId)
                ->whereNull('leida_at')
                ->count();
        };

        if (app()->runningUnitTests()) {
            return $contar();
        }

        return (int) Cache::remember(
            self::claveBadgeNotificacionesEstudiante($estudianteId),
            now()->addSeconds(self::CACHE_BADGE_TTL_SEGUNDOS),
            $contar
        );
    }

    public static function invalidarCacheNotificacionesEstudiante(int $estudianteId): void
    {
        if ($estudianteId <= 0) {
            return;
        }

        Cache::forget(self::claveBadgeNotificacionesEstudiante($estudianteId));
    }

    /**
     * @param  array<int, mixed>  $ids
     */
    public static function invalidarCacheNotificacionesEstudiantes(array $ids): void
    {
        $idsLimpios = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));

        if ($idsLimpios === []) {
            return;
        }

        $claves = array_map(
            static fn (int $id): string => self::claveBadgeNotificacionesEstudiante($id),
            $idsLimpios
        );

        $store = Cache::getStore();

        if ($store instanceof DatabaseStore) {
            $prefijo = $store->getPrefix();
            $clavesPrefijadas = array_map(
                static fn (string $clave): string => $prefijo.$clave,
                $claves
            );
            $conexion = config('cache.stores.database.connection');
            $tabla = (string) config('cache.stores.database.table', 'cache');

            DB::connection($conexion)
                ->table($tabla)
                ->whereIn('key', $clavesPrefijadas)
                ->delete();

            return;
        }

        Cache::deleteMultiple($claves);
    }

    /**
     * @return array<int, array{
     *     id: int,
     *     tipo: string,
     *     titulo: string,
     *     mensaje: string,
     *     tarifa_cobro_id: int|null,
     *     descuento_cobro_id: int|null,
     *     pago_cobro_id: int|null,
     *     fecha_texto: string,
     *     ver_recibo_url: string|null,
     *     descargar_recibo_url: string|null
     * }>
     */
    public function obtenerToastsPendientesEstudiante(Estudiante $estudiante, int $limite = 3): array
    {
        if (
            ! self::tablaNotificacionesDisponible()
            || $limite <= 0
            || (int) $estudiante->id <= 0
        ) {
            return [];
        }

        $notificaciones = CobroNotificacion::query()
            ->where('estudiante_id', (int) $estudiante->id)
            ->whereNull('mostrada_toast_at')
            ->whereNull('leida_at')
            ->orderByDesc('id')
            ->limit($limite)
            ->get();

        $tieneRutaVer = Route::has('estudiante.cobros.recibo.ver');
        $tieneRutaDescargar = Route::has('estudiante.cobros.recibo.descargar');

        return $notificaciones
            ->map(static function (CobroNotificacion $notificacion) use ($tieneRutaVer, $tieneRutaDescargar): array {
                $pagoId = $notificacion->pago_cobro_id !== null ? (int) $notificacion->pago_cobro_id : null;

                return [
                    'id' => (int) $notificacion->id,
                    'tipo' => (string) $notificacion->tipo,
                    'titulo' => (string) $notificacion->titulo,
                    'mensaje' => (string) $notificacion->mensaje,
                    'tarifa_cobro_id' => $notificacion->tarifa_cobro_id !== null ? (int) $notificacion->tarifa_cobro_id : null,
                    'descuento_cobro_id' => $notificacion->descuento_cobro_id !== null ? (int) $notificacion->descuento_cobro_id : null,
                    'pago_cobro_id' => $pagoId,
                    'fecha_texto' => $notificacion->created_at
                        ? $notificacion->created_at->copy()->timezone(self::ZONA_HORARIA)->format('d/m/Y H:i')
                        : '',
                    'ver_recibo_url' => ($pagoId !== null && $tieneRutaVer)
                        ? route('estudiante.cobros.recibo.ver', $pagoId)
                        : null,
                    'descargar_recibo_url' => ($pagoId !== null && $tieneRutaDescargar)
                        ? route('estudiante.cobros.recibo.descargar', $pagoId)
                        : null,
                ];
            })
            ->values()
            ->all();
    }

    public function marcarToastMostrado(Estudiante $estudiante, int $notificacionId): void
    {
        if (! self::tablaNotificacionesDisponible() || (int) $estudiante->id <= 0 || $notificacionId <= 0) {
            return;
        }

        $actualizado = CobroNotificacion::query()
            ->where('id', $notificacionId)
            ->where('estudiante_id', (int) $estudiante->id)
            ->whereNull('mostrada_toast_at')
            ->update(['mostrada_toast_at' => now()]);

        if ($actualizado > 0) {
            self::invalidarCacheNotificacionesEstudiante((int) $estudiante->id);
        }
    }

    public function marcarNotificacionLeida(Estudiante $estudiante, int $notificacionId): void
    {
        if (! self::tablaNotificacionesDisponible() || (int) $estudiante->id <= 0 || $notificacionId <= 0) {
            return;
        }

        $notificacion = CobroNotificacion::query()
            ->where('id', $notificacionId)
            ->where('estudiante_id', (int) $estudiante->id)
            ->first();

        if (! $notificacion) {
            return;
        }

        $ahora = now();
        $modificada = false;

        if ($notificacion->leida_at === null) {
            $notificacion->leida_at = $ahora;
            $modificada = true;
        }

        if ($notificacion->mostrada_toast_at === null) {
            $notificacion->mostrada_toast_at = $ahora;
            $modificada = true;
        }

        if ($modificada) {
            $notificacion->save();
            self::invalidarCacheNotificacionesEstudiante((int) $estudiante->id);
        }
    }

    /**
     * @param  array<int, mixed>  $ids
     */
    public function descartarTodosToasts(Estudiante $estudiante, array $ids): void
    {
        if (! self::tablaNotificacionesDisponible() || (int) $estudiante->id <= 0) {
            return;
        }

        $idsLimpios = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));

        if ($idsLimpios === []) {
            return;
        }

        CobroNotificacion::query()
            ->where('estudiante_id', (int) $estudiante->id)
            ->whereIn('id', $idsLimpios)
            ->whereNull('mostrada_toast_at')
            ->update(['mostrada_toast_at' => now()]);

        self::invalidarCacheNotificacionesEstudiante((int) $estudiante->id);
    }

    public function obtenerConfiguracion(Docente $docente): ConfiguracionCobro
    {
        $docenteId = (int) $docente->id;

        if (! app()->runningUnitTests() && isset($this->configuracionPorDocenteCache[$docenteId])) {
            return $this->configuracionPorDocenteCache[$docenteId];
        }

        $config = ConfiguracionCobro::query()
            ->where('docente_id', $docenteId)
            ->first();

        if ($config === null) {
            $config = new ConfiguracionCobro([
                'docente_id' => $docenteId,
                'modulo_activo' => false,
                'dia_cobro_mensual' => 1,
                'interes_mora_porcentaje' => 0,
                'dias_gracia_mora' => 5,
            ]);
        }

        if (! app()->runningUnitTests()) {
            $this->configuracionPorDocenteCache[$docenteId] = $config;
            self::$moduloActivoCache[$docenteId] = (bool) $config->modulo_activo;
        }

        return $config;
    }

    public function alternarModuloActivo(Docente $docente, bool $activo): ConfiguracionCobro
    {
        $docenteId = (int) $docente->id;
        $existente = ConfiguracionCobro::query()
            ->where('docente_id', $docenteId)
            ->first();

        $config = ConfiguracionCobro::query()->updateOrCreate(
            ['docente_id' => $docenteId],
            [
                'modulo_activo' => $activo,
                'dia_cobro_mensual' => (int) ($existente?->dia_cobro_mensual ?? 1),
                'interes_mora_porcentaje' => $existente?->interes_mora_porcentaje ?? 0,
                'dias_gracia_mora' => (int) ($existente?->dias_gracia_mora ?? 5),
            ]
        );

        if ($activo) {
            $this->sincronizarCobrosDocente($docente);

            $mensualidadesActivas = TarifaCobro::query()
                ->where('docente_id', $docenteId)
                ->where('tipo', TarifaCobro::TIPO_MENSUALIDAD)
                ->where('activa', true)
                ->get();

            foreach ($mensualidadesActivas as $tarifaMensualidad) {
                $this->sincronizarEventosPagoMensualidadEnCalendario($docente, $tarifaMensualidad);
            }
        } else {
            $tarifaIds = TarifaCobro::query()
                ->where('docente_id', $docenteId)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $this->eliminarEventosCalendarioDeTarifas($tarifaIds);
        }

        $this->configuracionPorDocenteCache[$docenteId] = $config;
        self::invalidarCacheConfigDocente($docenteId);
        self::invalidarCacheMoraDocente($docenteId);

        return $config;
    }

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function actualizarReglasGlobales(Docente $docente, array $datos): ConfiguracionCobro
    {
        $validator = Validator::make(
            $datos,
            [
                'dia_cobro_mensual' => ['required', 'integer', 'min:1', 'max:28'],
                'interes_mora_porcentaje' => ['required', 'numeric', 'min:0', 'max:50'],
                'dias_gracia_mora' => ['required', 'integer', 'min:0', 'max:60'],
            ],
            [
                'dia_cobro_mensual.required' => 'Indica el día de cobro mensual.',
                'dia_cobro_mensual.integer' => 'El día de cobro mensual debe ser un número entero.',
                'dia_cobro_mensual.min' => 'El día de cobro mensual debe estar entre 1 y 28.',
                'dia_cobro_mensual.max' => 'El día de cobro mensual debe estar entre 1 y 28.',
                'interes_mora_porcentaje.required' => 'Indica el porcentaje de interés por mora.',
                'interes_mora_porcentaje.numeric' => 'El interés por mora debe ser un número.',
                'interes_mora_porcentaje.min' => 'El interés por mora no puede ser negativo.',
                'interes_mora_porcentaje.max' => 'El interés por mora no puede superar el 50%.',
                'dias_gracia_mora.required' => 'Indica los días de gracia antes de mora.',
                'dias_gracia_mora.integer' => 'Los días de gracia deben ser un número entero.',
                'dias_gracia_mora.min' => 'Los días de gracia no pueden ser negativos.',
                'dias_gracia_mora.max' => 'Los días de gracia no pueden superar 60.',
            ]
        );

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $validados = $validator->validated();
        $docenteId = (int) $docente->id;
        $existente = ConfiguracionCobro::query()
            ->where('docente_id', $docenteId)
            ->first();

        $config = ConfiguracionCobro::query()->updateOrCreate(
            ['docente_id' => $docenteId],
            [
                'modulo_activo' => (bool) ($existente?->modulo_activo ?? false),
                'dia_cobro_mensual' => (int) $validados['dia_cobro_mensual'],
                'interes_mora_porcentaje' => round((float) $validados['interes_mora_porcentaje'], 2),
                'dias_gracia_mora' => (int) $validados['dias_gracia_mora'],
            ]
        );

        if ($config->modulo_activo) {
            $this->sincronizarCobrosDocente($docente);
        }

        $this->configuracionPorDocenteCache[$docenteId] = $config;
        self::invalidarCacheConfigDocente($docenteId);
        self::invalidarCacheMoraDocente($docenteId);

        return $config;
    }

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function guardarTarifa(Docente $docente, array $datos, ?int $tarifaId = null): TarifaCobro
    {
        $docenteId = (int) $docente->id;
        $tarifaExistente = null;

        if ($tarifaId !== null) {
            $tarifaExistente = TarifaCobro::query()
                ->where('id', $tarifaId)
                ->where('docente_id', $docenteId)
                ->first();

            if (! $tarifaExistente) {
                throw ValidationException::withMessages([
                    'tarifa' => 'La tarifa indicada no existe o no te pertenece.',
                ]);
            }
        }

        $normalizados = $this->normalizarDatosTarifa($datos);

        $validator = Validator::make(
            $normalizados,
            [
                'tipo' => ['required', 'string', Rule::in(TarifaCobro::TIPOS)],
                'nombre' => ['required', 'string', 'min:2', 'max:160'],
                'valor' => ['required_without:tarifa_origen_id', 'nullable', 'integer', 'min:1'],
                'tarifa_origen_id' => ['nullable', 'integer', 'min:1'],
                'periodo_id' => ['nullable', 'integer', 'min:1'],
                'iniciar_alertas_mes_siguiente' => ['nullable', 'boolean'],
                'alcance' => ['required', 'string', Rule::in(TarifaCobro::ALCANCES)],
                'grupo_id' => ['nullable', 'integer'],
                'programa_id' => ['nullable', 'integer', 'min:1'],
                'fecha_inicio_pagos' => ['nullable', 'date'],
                'fecha_limite' => ['nullable', 'date'],
                'dia_limite_pago' => ['nullable', 'integer', 'min:1', 'max:28'],
                'pago_a_cuotas' => ['boolean'],
                'frecuencia_cobro' => ['nullable', 'string', Rule::in(TarifaCobro::FRECUENCIAS)],
                'numero_cuotas' => ['nullable', 'integer', 'min:1', 'max:12'],
                'monto_cuota' => ['nullable', 'integer', 'min:1'],
                'permitir_abonos' => ['boolean'],
                'abono_minimo' => ['nullable', 'integer', 'min:0'],
                'exigir_matricula_pagada' => ['boolean'],
                'recordatorio_automatico' => ['boolean'],
                'requerir_paz_salvo' => ['boolean'],
                'descripcion' => ['nullable', 'string', 'max:1000'],
                'activa' => ['boolean'],
            ],
            [
                'tipo.required' => 'Selecciona el tipo de tarifa.',
                'tipo.in' => 'El tipo de tarifa seleccionado no es válido.',
                'nombre.required' => 'Ingresa el nombre del concepto.',
                'nombre.min' => 'El nombre debe tener al menos 2 caracteres.',
                'nombre.max' => 'El nombre no puede superar 160 caracteres.',
                'valor.required' => 'Ingresa el valor en pesos COP.',
                'valor.integer' => 'El valor debe ser un número entero en pesos COP.',
                'valor.min' => 'El valor debe ser mayor o igual a $1 COP.',
                'alcance.required' => 'Selecciona el alcance del cobro.',
                'alcance.in' => 'El alcance seleccionado no es válido.',
                'dia_limite_pago.min' => 'El día límite debe estar entre 1 y 28.',
                'dia_limite_pago.max' => 'El día límite debe estar entre 1 y 28.',
                'frecuencia_cobro.in' => 'La frecuencia de cobro no es válida.',
                'numero_cuotas.min' => 'El número de cuotas debe estar entre 1 y 12.',
                'numero_cuotas.max' => 'El número de cuotas debe estar entre 1 y 12.',
                'monto_cuota.min' => 'El valor de la cuota debe ser mayor o igual a $1 COP.',
                'abono_minimo.min' => 'El abono mínimo no puede ser negativo.',
                'descripcion.max' => 'La descripción no puede superar 1000 caracteres.',
            ]
        );

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $v = $validator->validated();
        $tipo = (string) $v['tipo'];
        $valor = isset($v['valor']) ? (int) $v['valor'] : 0;
        $tarifaOrigenId = isset($v['tarifa_origen_id']) ? (int) $v['tarifa_origen_id'] : null;
        $soportaTarifaOrigen = self::columnaTarifaOrigenDisponible();
        $soportaPeriodoYAlerta = self::columnasPeriodoYAlertaMesSiguienteDisponibles();
        $tablaPeriodosDisponible = PeriodoService::tablaDisponible();
        $periodoId = isset($v['periodo_id']) ? (int) $v['periodo_id'] : null;
        $periodoSeleccionado = null;

        if ($periodoId !== null && $tablaPeriodosDisponible) {
            $periodoSeleccionado = Periodo::query()
                ->delDocente($docenteId)
                ->whereKey($periodoId)
                ->first();

            if (! $periodoSeleccionado) {
                throw ValidationException::withMessages([
                    'periodo_id' => 'El ciclo o período seleccionado no existe o no te pertenece.',
                ]);
            }

            if ($periodoSeleccionado->estaCerrado()) {
                throw ValidationException::withMessages([
                    'periodo_id' => 'El período está cerrado en modo solo lectura. No se pueden crear ni editar tarifas o nuevos cargos en un período cerrado.',
                ]);
            }
        }

        if ($tarifaExistente && $soportaPeriodoYAlerta && $tablaPeriodosDisponible && $tarifaExistente->periodo_id !== null) {
            $periodoActualTarifa = Periodo::query()
                ->delDocente($docenteId)
                ->whereKey((int) $tarifaExistente->periodo_id)
                ->first();

            if ($periodoActualTarifa && $periodoActualTarifa->estaCerrado()) {
                throw ValidationException::withMessages([
                    'periodo_id' => 'La tarifa pertenece a un período cerrado en modo solo lectura. Solo se permite registrar pagos o abonos sobre saldos existentes.',
                ]);
            }
        }

        $alcance = (string) $v['alcance'];
        $grupoId = isset($v['grupo_id']) ? (int) $v['grupo_id'] : null;
        $programaId = isset($v['programa_id']) ? (int) $v['programa_id'] : null;
        $soportaPrograma = ProgramaService::columnaProgramaEnTarifasDisponible() && ProgramaService::tablaDisponible();
        $programaSeleccionado = null;
        $soportaFechaInicio = self::columnaFechaInicioPagosDisponible();
        $fechaInicioPagos = $v['fecha_inicio_pagos'] ?? null;
        $fechaLimite = $v['fecha_limite'] ?? null;
        $diaLimitePago = isset($v['dia_limite_pago']) ? (int) $v['dia_limite_pago'] : null;
        $iniciarAlertasMesSiguiente = false;

        if ($tipo !== TarifaCobro::TIPO_MENSUALIDAD && $fechaInicioPagos !== null && $fechaLimite !== null && $fechaLimite < $fechaInicioPagos) {
            throw ValidationException::withMessages([
                'fecha_limite' => 'La fecha de finalización de pagos debe ser igual o posterior a la fecha de inicio.',
            ]);
        }
        $pagoACuotas = (bool) ($v['pago_a_cuotas'] ?? false);
        $frecuenciaCobro = $v['frecuencia_cobro'] ?? null;
        $numeroCuotas = isset($v['numero_cuotas']) ? (int) $v['numero_cuotas'] : null;
        $montoCuota = isset($v['monto_cuota']) ? (int) $v['monto_cuota'] : null;
        $permitirAbonos = array_key_exists('permitir_abonos', $v) ? (bool) $v['permitir_abonos'] : true;
        $abonoMinimo = isset($v['abono_minimo']) ? (int) $v['abono_minimo'] : null;
        $exigirMatriculaPagada = (bool) ($v['exigir_matricula_pagada'] ?? false);
        $recordatorioAutomatico = (bool) ($v['recordatorio_automatico'] ?? false);
        $requerirPazSalvo = (bool) ($v['requerir_paz_salvo'] ?? false);
        $descripcion = isset($v['descripcion']) ? trim((string) $v['descripcion']) : null;
        $descripcion = $descripcion !== '' ? $descripcion : null;
        $activa = array_key_exists('activa', $v) ? (bool) $v['activa'] : true;

        if ($alcance === TarifaCobro::ALCANCE_GRUPO_ESPECIFICO) {
            if ($grupoId === null || $grupoId <= 0) {
                throw ValidationException::withMessages([
                    'grupo_id' => 'Selecciona el grupo al que aplica esta tarifa.',
                ]);
            }

            $grupoExiste = Grupo::query()
                ->where('id', $grupoId)
                ->where('docente_id', $docenteId)
                ->exists();

            if (! $grupoExiste) {
                throw ValidationException::withMessages([
                    'grupo_id' => 'El grupo seleccionado no te pertenece.',
                ]);
            }
            $programaId = null;
        } elseif ($alcance === TarifaCobro::ALCANCE_PROGRAMA) {
            if (! $soportaPrograma) {
                throw ValidationException::withMessages([
                    'programa_id' => 'La tabla de programas aún no está disponible. Ejecuta las migraciones pendientes.',
                ]);
            }

            if ($programaId === null || $programaId <= 0) {
                throw ValidationException::withMessages([
                    'programa_id' => 'Selecciona el programa o curso al que aplica esta tarifa.',
                ]);
            }

            $programaSeleccionado = Programa::query()
                ->delDocente($docenteId)
                ->independientes()
                ->whereKey($programaId)
                ->first();

            if (! $programaSeleccionado) {
                throw ValidationException::withMessages([
                    'programa_id' => 'El programa seleccionado no existe o no te pertenece.',
                ]);
            }

            $grupoId = null;
        } else {
            $grupoId = null;
            if ($programaId !== null && $soportaPrograma) {
                $programaSeleccionado = Programa::query()
                    ->delDocente($docenteId)
                    ->independientes()
                    ->whereKey($programaId)
                    ->first();

                if (! $programaSeleccionado) {
                    throw ValidationException::withMessages([
                        'programa_id' => 'El programa seleccionado no existe o no te pertenece.',
                    ]);
                }
            } else {
                $programaId = null;
            }
        }

        $tarifaOrigen = null;

        if ($tipo === TarifaCobro::TIPO_MENSUALIDAD) {
            if ($diaLimitePago === null || $diaLimitePago < 1 || $diaLimitePago > 28) {
                throw ValidationException::withMessages([
                    'dia_limite_pago' => 'Para una mensualidad debes indicar un día límite de pago entre 1 y 28.',
                ]);
            }

            $numeroCuotas = $numeroCuotas !== null ? max(1, min(12, $numeroCuotas)) : 1;

            if ($tarifaOrigenId !== null) {
                if ($tarifaExistente !== null && $tarifaOrigenId === (int) $tarifaExistente->id) {
                    throw ValidationException::withMessages([
                        'tarifa_origen_id' => 'La mensualidad no puede depender de sí misma.',
                    ]);
                }

                $tarifaOrigen = TarifaCobro::query()
                    ->where('id', $tarifaOrigenId)
                    ->where('docente_id', $docenteId)
                    ->first();

                if (! $tarifaOrigen || $tarifaOrigen->tipo === TarifaCobro::TIPO_MENSUALIDAD) {
                    throw ValidationException::withMessages([
                        'tarifa_origen_id' => 'Selecciona un concepto base válido distinto a mensualidad.',
                    ]);
                }

                $valor = max(1, (int) round(((int) $tarifaOrigen->valor) / $numeroCuotas));
            } elseif ($valor <= 0) {
                throw ValidationException::withMessages([
                    'tarifa_origen_id' => 'Selecciona el concepto base para calcular la mensualidad.',
                ]);
            }

            if ($periodoId === null && $tarifaOrigen !== null && $soportaPeriodoYAlerta && $tarifaOrigen->periodo_id !== null) {
                $periodoId = (int) $tarifaOrigen->periodo_id;
            }

            $iniciarAlertasMesSiguiente = array_key_exists('iniciar_alertas_mes_siguiente', $v) && $v['iniciar_alertas_mes_siguiente'] !== null
                ? (bool) $v['iniciar_alertas_mes_siguiente']
                : true;

            if ($periodoSeleccionado === null && $periodoId !== null && $tablaPeriodosDisponible) {
                $periodoSeleccionado = Periodo::query()
                    ->delDocente($docenteId)
                    ->whereKey($periodoId)
                    ->first();
            }

            $fechaInicioDesdeOrigen = ($soportaFechaInicio && $tarifaOrigen !== null)
                ? $tarifaOrigen->fecha_inicio_pagos?->toDateString()
                : null;
            $fechaInicioPagos = $fechaInicioDesdeOrigen
                ?? $periodoSeleccionado?->clases_inicio?->toDateString();
            $fechaLimite = null;
            $frecuenciaCobro = TarifaCobro::FRECUENCIA_MENSUAL;
            $pagoACuotas = false;
            $montoCuota = $valor;
            $abonoMinimo = null;
            $exigirMatriculaPagada = false;
            $requerirPazSalvo = false;
        } else {
            $tarifaOrigenId = null;
            $iniciarAlertasMesSiguiente = false;

            if ($valor <= 0) {
                throw ValidationException::withMessages([
                    'valor' => 'Ingresa el valor en pesos COP.',
                ]);
            }

            if ($tipo === TarifaCobro::TIPO_MATRICULA && $periodoSeleccionado !== null) {
                if ($fechaInicioPagos === null) {
                    $fechaInicioPagos = $periodoSeleccionado->matricula_inicio?->toDateString();
                }

                if ($fechaLimite === null) {
                    $fechaLimite = $periodoSeleccionado->matricula_fin?->toDateString();
                }
            } elseif ($tipo === TarifaCobro::TIPO_PAGO_CONTADO && $periodoSeleccionado !== null) {
                if ($fechaInicioPagos === null) {
                    $fechaInicioPagos = $periodoSeleccionado->clases_inicio?->toDateString();
                }

                if ($fechaLimite === null) {
                    $fechaLimite = $periodoSeleccionado->clases_fin?->toDateString();
                }
            }

            if ($tipo === TarifaCobro::TIPO_PAGO_CONTADO) {
                $pagoACuotas = false;
            }

            if ($pagoACuotas) {
                if (! in_array($frecuenciaCobro, TarifaCobro::FRECUENCIAS, true)) {
                    throw ValidationException::withMessages([
                        'frecuencia_cobro' => 'Selecciona la frecuencia de pago para las cuotas (semanal, quincenal o mensual).',
                    ]);
                }

                if ($numeroCuotas === null || $numeroCuotas < 2 || $numeroCuotas > 12) {
                    throw ValidationException::withMessages([
                        'numero_cuotas' => 'El número de cuotas debe estar entre 2 y 12.',
                    ]);
                }

                if ($montoCuota === null || $montoCuota <= 0) {
                    $montoCuota = (int) round($valor / $numeroCuotas);
                }

                if ($montoCuota > $valor) {
                    throw ValidationException::withMessages([
                        'monto_cuota' => 'El monto de cada cuota no puede superar el valor total de la tarifa.',
                    ]);
                }
            } else {
                $frecuenciaCobro = null;
                $numeroCuotas = null;
                $montoCuota = null;
            }

            if ($tipo === TarifaCobro::TIPO_MATRICULA) {
                if (! $permitirAbonos) {
                    $abonoMinimo = null;
                } elseif ($abonoMinimo !== null && $abonoMinimo > $valor) {
                    throw ValidationException::withMessages([
                        'abono_minimo' => 'El abono mínimo no puede superar el valor de la matrícula.',
                    ]);
                }
            } elseif (! $permitirAbonos) {
                $abonoMinimo = null;
            } elseif ($abonoMinimo !== null && $abonoMinimo > $valor) {
                throw ValidationException::withMessages([
                    'abono_minimo' => 'El abono mínimo no puede superar el valor de la tarifa.',
                ]);
            }
        }

        $atributos = [
            'docente_id' => $docenteId,
            'tipo' => $tipo,
            'nombre' => trim((string) $v['nombre']),
            'valor' => $valor,
            'alcance' => $alcance,
            'grupo_id' => $grupoId,
            'fecha_limite' => $fechaLimite,
            'dia_limite_pago' => $diaLimitePago,
            'pago_a_cuotas' => $pagoACuotas,
            'frecuencia_cobro' => $frecuenciaCobro,
            'numero_cuotas' => $numeroCuotas,
            'monto_cuota' => $montoCuota,
            'permitir_abonos' => $permitirAbonos,
            'abono_minimo' => $abonoMinimo,
            'exigir_matricula_pagada' => $exigirMatriculaPagada,
            'recordatorio_automatico' => $recordatorioAutomatico,
            'requerir_paz_salvo' => $requerirPazSalvo,
            'descripcion' => $descripcion,
            'activa' => $activa,
        ];

        if ($soportaTarifaOrigen) {
            $atributos['tarifa_origen_id'] = $tarifaOrigenId;
        }

        if ($soportaFechaInicio) {
            $atributos['fecha_inicio_pagos'] = $fechaInicioPagos;
        }

        if ($soportaPeriodoYAlerta) {
            $atributos['periodo_id'] = $periodoId;
            $atributos['iniciar_alertas_mes_siguiente'] = $iniciarAlertasMesSiguiente;
        }

        if ($soportaPrograma) {
            $atributos['programa_id'] = $programaId;
        }

        $valorAnterior = $tarifaExistente !== null ? (int) $tarifaExistente->valor : null;
        $fechaInicioAnterior = ($soportaFechaInicio && $tarifaExistente !== null)
            ? $tarifaExistente->fecha_inicio_pagos?->toDateString()
            : null;
        $periodoAnterior = ($soportaPeriodoYAlerta && $tarifaExistente !== null && $tarifaExistente->getAttribute('periodo_id') !== null)
            ? (int) $tarifaExistente->getAttribute('periodo_id')
            : null;

        if ($tarifaExistente !== null) {
            $tarifaExistente->fill($atributos);
            $tarifaExistente->save();
            $tarifa = $tarifaExistente;
        } else {
            $tarifa = TarifaCobro::query()->create($atributos);
        }

        if ($tarifaOrigen !== null) {
            $tarifa->setRelation('tarifaOrigen', $tarifaOrigen);
        }

        if ($soportaPeriodoYAlerta && $tablaPeriodosDisponible) {
            $tarifa->setRelation('periodo', $periodoSeleccionado);
        }

        $config = $this->obtenerConfiguracion($docente);
        $cambioPeriodo = $soportaPeriodoYAlerta && $periodoAnterior !== $periodoId;

        if (
            $soportaTarifaOrigen
            && $tarifaExistente !== null
            && $tarifa->tipo !== TarifaCobro::TIPO_MENSUALIDAD
            && ($valorAnterior !== (int) $tarifa->valor || $fechaInicioAnterior !== $fechaInicioPagos || $cambioPeriodo)
        ) {
            $dependientes = TarifaCobro::query()
                ->where('docente_id', $docenteId)
                ->where('tipo', TarifaCobro::TIPO_MENSUALIDAD)
                ->where('tarifa_origen_id', (int) $tarifa->id)
                ->get();

            foreach ($dependientes as $dep) {
                $cuotasDep = max(1, min(12, (int) ($dep->numero_cuotas ?? 1)));
                $nuevoValorDep = max(1, (int) round(((int) $tarifa->valor) / $cuotasDep));
                $dep->valor = $nuevoValorDep;
                $dep->monto_cuota = $nuevoValorDep;

                if ($soportaFechaInicio) {
                    $dep->fecha_inicio_pagos = $fechaInicioPagos;
                }

                if ($soportaPeriodoYAlerta) {
                    if ($cambioPeriodo || ($dep->getAttribute('periodo_id') === null && $periodoId !== null)) {
                        $dep->setAttribute('periodo_id', $periodoId);
                        $dep->setRelation('periodo', $periodoSeleccionado);
                    }
                }

                $dep->save();
                $dep->setRelation('tarifaOrigen', $tarifa);

                if ($config->modulo_activo && $dep->activa) {
                    $this->sincronizarCobrosParaTarifa($docente, $dep);
                }

                $this->sincronizarEventosPagoMensualidadEnCalendario($docente, $dep);
            }
        }

        if ($config->modulo_activo && $tarifa->activa) {
            $this->sincronizarCobrosParaTarifa($docente, $tarifa);
        }

        $this->sincronizarEventosPagoMensualidadEnCalendario($docente, $tarifa);

        self::invalidarCacheMoraDocente($docenteId);

        $relacionesFresh = ['grupo.materia'];
        if ($soportaTarifaOrigen) {
            $relacionesFresh[] = 'tarifaOrigen';
        }
        if ($soportaPeriodoYAlerta && $tablaPeriodosDisponible) {
            $relacionesFresh[] = 'periodo';
        }
        if ($soportaPrograma) {
            $relacionesFresh[] = 'programa:id,nombre';
        }

        return $tarifa->fresh($relacionesFresh) ?? $tarifa;
    }

    /**
     * Elimina un registro de pago propio del docente y revierte el saldo del cobro asociado.
     *
     * @throws ValidationException
     */
    public function eliminarPago(Docente $docente, int $pagoId): void
    {
        $docenteId = (int) $docente->id;

        $pago = PagoCobro::query()
            ->where('id', $pagoId)
            ->where('docente_id', $docenteId)
            ->with(['cobroEstudiante', 'tarifa'])
            ->first();

        if (! $pago) {
            throw ValidationException::withMessages([
                'pago' => 'El pago indicado no existe o no te pertenece.',
            ]);
        }

        $config = $this->obtenerConfiguracion($docente);
        $hoy = Carbon::now(self::ZONA_HORARIA)->startOfDay();
        $soporteRuta = is_string($pago->soporte_ruta) ? $pago->soporte_ruta : null;
        $estudianteId = (int) $pago->estudiante_id;
        $tarifaId = (int) $pago->tarifa_cobro_id;
        $montoEliminado = (int) $pago->monto;
        $soportaDistribucion = self::columnasDistribucionDisponibles();

        DB::transaction(function () use (
            $pago,
            $docenteId,
            $estudianteId,
            $tarifaId,
            $montoEliminado,
            $config,
            $hoy,
            $soportaDistribucion
        ): void {
            $cobro = CobroEstudiante::query()
                ->where('id', (int) $pago->cobro_estudiante_id)
                ->where('docente_id', $docenteId)
                ->with(self::columnaTarifaOrigenDisponible() ? ['tarifa.tarifaOrigen'] : ['tarifa'])
                ->lockForUpdate()
                ->first();

            if (self::tablaNotificacionesDisponible()) {
                CobroNotificacion::query()
                    ->where('pago_cobro_id', (int) $pago->id)
                    ->delete();
            }

            $pago->delete();

            if (! $cobro) {
                return;
            }

            $tarifa = $cobro->tarifa;
            $pagosRestantes = PagoCobro::query()
                ->where('cobro_estudiante_id', (int) $cobro->id)
                ->where('estado', PagoCobro::ESTADO_APROBADO)
                ->orderBy('id')
                ->get();

            $nuevoPagado = (int) $pagosRestantes->sum('monto');

            if ($pagosRestantes->isEmpty()) {
                if (
                    $soportaDistribucion
                    && $tarifa?->tipo === TarifaCobro::TIPO_MATRICULA
                    && (bool) $cobro->getAttribute('distribuir_en_mensualidades')
                ) {
                    $cobrosConMatricula = CobroEstudiante::query()
                        ->where('docente_id', $docenteId)
                        ->where('estudiante_id', $estudianteId)
                        ->where('pagado', 0)
                        ->where('cuota_matricula_incluida', '>', 0)
                        ->lockForUpdate()
                        ->get();

                    foreach ($cobrosConMatricula as $cobroAfectado) {
                        $incluida = (int) ($cobroAfectado->getAttribute('cuota_matricula_incluida') ?? 0);

                        if ($incluida <= 0) {
                            continue;
                        }

                        $nuevoOriginal = max(0, (int) $cobroAfectado->valor_original - $incluida);
                        $nuevoNeto = max(0, (int) $cobroAfectado->valor_neto - $incluida);
                        $nuevoSaldo = max(0, (int) $cobroAfectado->saldo - $incluida);

                        $etiquetaLimpia = $this->quitarSufijoEtiqueta((string) $cobroAfectado->etiqueta_concepto, ' (+cuota matrícula)');
                        $etiquetaLimpia = $this->quitarSufijoEtiqueta($etiquetaLimpia, ' (+matrícula)');

                        $cobroAfectado->valor_original = $nuevoOriginal;
                        $cobroAfectado->valor_neto = $nuevoNeto;
                        $cobroAfectado->saldo = $nuevoSaldo;
                        $cobroAfectado->setAttribute('cuota_matricula_incluida', 0);
                        $cobroAfectado->etiqueta_concepto = $etiquetaLimpia;
                        $cobroAfectado->save();
                    }

                    $cobro->setAttribute('distribuir_en_mensualidades', false);
                    $cobro->setAttribute('saldo_matricula_pendiente_distribuir', 0);
                    $cobro->etiqueta_concepto = $this->quitarSufijoEtiqueta((string) $cobro->etiqueta_concepto, ' (saldo distribuido)');
                }

                $esOpcional = $tarifa !== null && in_array($tarifa->alcance, [
                    TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
                    TarifaCobro::ALCANCE_SOLICITUD_INDIVIDUAL,
                ], true);

                if ($esOpcional) {
                    $hayOtrosPagados = CobroEstudiante::query()
                        ->where('docente_id', $docenteId)
                        ->where('tarifa_cobro_id', $tarifaId)
                        ->where('estudiante_id', $estudianteId)
                        ->where('pagado', '>', 0)
                        ->exists();

                    if (! $hayOtrosPagados) {
                        CobroEstudiante::query()
                            ->where('docente_id', $docenteId)
                            ->where('tarifa_cobro_id', $tarifaId)
                            ->where('estudiante_id', $estudianteId)
                            ->delete();

                        return;
                    }
                }

                $fechaVenc = $cobro->fecha_vencimiento
                    ? Carbon::parse($cobro->fecha_vencimiento->toDateString(), self::ZONA_HORARIA)->startOfDay()
                    : null;
                $fechaInicioPagos = $this->resolverFechaInicioPagosTarifa($tarifa);

                $cobro->descuento_cobro_id = null;
                $cobro->descuento_aplicado = 0;
                $cobro->valor_neto = (int) $cobro->valor_original;
                $cobro->pagado = 0;
                $cobro->saldo = (int) $cobro->valor_original;
                $cobro->estado = $this->resolverEstadoCobro(
                    (int) $cobro->saldo,
                    0,
                    $fechaVenc,
                    (int) $config->dias_gracia_mora,
                    $hoy,
                    $fechaInicioPagos
                );
                $cobro->save();

                return;
            }

            if (
                $soportaDistribucion
                && $tarifa?->tipo === TarifaCobro::TIPO_MATRICULA
                && (bool) $cobro->getAttribute('distribuir_en_mensualidades')
                && (int) $cobro->valor_neto > $nuevoPagado
            ) {
                $cobro->valor_neto = max($nuevoPagado, (int) $cobro->valor_neto - $montoEliminado);
                $cobro->pagado = $nuevoPagado;
                $cobro->saldo = 0;
                $cobro->save();

                $redistribuido = $this->distribuirSaldoEnMensualidadesPendientes(
                    $docenteId,
                    $estudianteId,
                    $cobro,
                    $montoEliminado,
                    true
                );

                if (! $redistribuido) {
                    $cobro->saldo = $montoEliminado;
                    $cobro->estado = CobroEstudiante::ESTADO_ABONO;
                    $cobro->save();
                }

                return;
            }

            $descTotal = (int) $pagosRestantes->sum('descuento_aplicado_monto');
            $pagoConDesc = $pagosRestantes->first(static fn (PagoCobro $p): bool => $p->descuento_cobro_id !== null);
            $descId = $pagoConDesc !== null ? (int) $pagoConDesc->descuento_cobro_id : null;
            $nuevoNeto = max(0, (int) $cobro->valor_original - $descTotal);
            $nuevoSaldo = max(0, $nuevoNeto - $nuevoPagado);

            $cobro->descuento_cobro_id = $descId;
            $cobro->descuento_aplicado = $descTotal;
            $cobro->valor_neto = $nuevoNeto;
            $cobro->pagado = $nuevoPagado;
            $cobro->saldo = $nuevoSaldo;
            $cobro->estado = $nuevoSaldo === 0
                ? CobroEstudiante::ESTADO_AL_DIA
                : CobroEstudiante::ESTADO_ABONO;
            $cobro->save();
        });

        if ($soporteRuta !== null && str_starts_with($soporteRuta, self::CARPETA_SOPORTES.'/')) {
            Storage::disk('public')->delete($soporteRuta);
        }

        $this->sincronizarCobrosDocente($docente);
        self::invalidarCacheMoraDocente($docenteId);
        self::invalidarCacheNotificacionesEstudiante($estudianteId);
    }

    /**
     * @throws ValidationException
     */
    public function eliminarTarifa(Docente $docente, int $tarifaId): void
    {
        $docenteId = (int) $docente->id;

        $tarifa = TarifaCobro::query()
            ->where('id', $tarifaId)
            ->where('docente_id', $docenteId)
            ->first();

        if (! $tarifa) {
            throw ValidationException::withMessages([
                'tarifa' => 'La tarifa indicada no existe o no te pertenece.',
            ]);
        }

        $this->asegurarTarifaDePeriodoEditable($docenteId, $tarifa, 'tarifa');

        if ($tarifa->pagos()->exists()) {
            throw ValidationException::withMessages([
                'tarifa' => 'No puedes eliminar una tarifa con pagos registrados. Desactívala en su lugar.',
            ]);
        }

        if (self::columnasBecasDisponibles()) {
            DescuentoCobro::query()
                ->where('docente_id', $docenteId)
                ->where('tarifa_cobro_id', $tarifaId)
                ->update(['tarifa_cobro_id' => null]);
        } elseif ($tarifa->descuentos()->exists()) {
            throw ValidationException::withMessages([
                'tarifa' => 'Este concepto tiene descuentos asociados. Aplica la migración pendiente o reasigna/elimina los descuentos primero para no perderlos.',
            ]);
        }

        $idTarifaEliminada = (int) $tarifa->id;
        $tarifa->delete();

        $this->eliminarEventosCalendarioDeTarifa($idTarifaEliminada);

        self::invalidarCacheMoraDocente($docenteId);
    }

    public function sincronizarEventosPagoMensualidadEnCalendario(Docente $docente, TarifaCobro $tarifa): void
    {
        if (! CalendarioService::tablasDisponibles() || ! CalendarioService::columnasOrigenDisponibles()) {
            return;
        }

        $tarifaId = (int) $tarifa->id;

        if ($tarifa->tipo !== TarifaCobro::TIPO_MENSUALIDAD || ! $tarifa->activa) {
            $this->eliminarEventosCalendarioDeTarifa($tarifaId);

            return;
        }

        $config = $this->obtenerConfiguracion($docente);

        if (! $config->modulo_activo) {
            $this->eliminarEventosCalendarioDeTarifa($tarifaId);

            return;
        }

        $relacionesCargar = [];
        $soportaOrigen = self::columnaTarifaOrigenDisponible();
        $soportaPeriodo = self::columnasPeriodoYAlertaMesSiguienteDisponibles() && PeriodoService::tablaDisponible();

        if ($soportaOrigen && $tarifa->tarifa_origen_id !== null && ! $tarifa->relationLoaded('tarifaOrigen')) {
            $relacionesCargar[] = 'tarifaOrigen';
        }

        if ($soportaPeriodo) {
            if (! $tarifa->relationLoaded('periodo')) {
                $relacionesCargar[] = 'periodo';
            }

            if ($soportaOrigen && $tarifa->tarifa_origen_id !== null) {
                $relacionesCargar[] = 'tarifaOrigen.periodo';
            }
        }

        if ($relacionesCargar !== []) {
            $tarifa->loadMissing($relacionesCargar);
        }

        $hoy = Carbon::now(self::ZONA_HORARIA)->startOfDay();
        $hoyStr = $hoy->toDateString();
        $cuotas = $this->construirPlanCuotas($tarifa, $config, $hoy);
        $totalCuotasConFecha = count(array_filter(
            $cuotas,
            static fn (array $cuota): bool => ! empty($cuota['fecha_vencimiento'])
        ));
        $alcance = ($tarifa->alcance === TarifaCobro::ALCANCE_GRUPO_ESPECIFICO && $tarifa->grupo_id !== null)
            ? CalendarioEvento::ALCANCE_GRUPOS
            : CalendarioEvento::ALCANCE_TODOS_GRUPOS;

        $origenesVigentes = [];
        $tocaHoy = false;

        foreach ($cuotas as $cuota) {
            if (empty($cuota['fecha_vencimiento'])) {
                continue;
            }

            $fechaVenc = (string) $cuota['fecha_vencimiento'];
            $origenTipo = CalendarioEvento::ORIGEN_COBRO_MENSUALIDAD_PREFIJO.$cuota['numero'];
            $origenesVigentes[] = $origenTipo;

            $tituloBase = $totalCuotasConFecha > 1
                ? "Día límite de pago · {$tarifa->nombre} (Cuota {$cuota['numero']}/{$cuota['total']})"
                : "Día límite de pago · {$tarifa->nombre}";
            $titulo = mb_substr($tituloBase, 0, 180, 'UTF-8');
            $descripcion = "Fecha límite de pago para {$tarifa->nombre} ({$cuota['etiqueta']}). Valor: "
                .CobrosPresentacion::formatearCop((int) $cuota['valor'], true).'.';

            $existente = CalendarioEvento::query()
                ->where('origen_tipo', $origenTipo)
                ->where('origen_id', $tarifaId)
                ->first();

            if ($existente !== null && $existente->fecha?->toDateString() === $hoyStr) {
                $tocaHoy = true;
            }

            $evento = CalendarioEvento::query()->updateOrCreate(
                [
                    'origen_tipo' => $origenTipo,
                    'origen_id' => $tarifaId,
                ],
                [
                    'docente_id' => (int) $docente->id,
                    'titulo' => $titulo,
                    'descripcion' => $descripcion,
                    'fecha' => $fechaVenc,
                    'hora_inicio' => '08:00:00',
                    'hora_fin' => null,
                    'tipo' => CalendarioEvento::TIPO_IMPORTANTE,
                    'alcance' => $alcance,
                    'es_importante' => true,
                    'notificar_el_dia' => true,
                ]
            );

            if ($alcance === CalendarioEvento::ALCANCE_GRUPOS) {
                $evento->grupos()->sync([(int) $tarifa->grupo_id]);
            } else {
                $evento->grupos()->detach();
            }

            if ($fechaVenc === $hoyStr) {
                $tocaHoy = true;
            }
        }

        $eventosObsoletos = CalendarioEvento::query()
            ->where('origen_id', $tarifaId)
            ->where('origen_tipo', 'like', 'cobro%')
            ->get()
            ->filter(static fn (CalendarioEvento $ev): bool => CalendarioEvento::esOrigenCobroMensualidad($ev->origen_tipo)
                && ! in_array((string) $ev->origen_tipo, $origenesVigentes, true))
            ->values();

        if ($eventosObsoletos->isNotEmpty()) {
            $idsObsoletos = $eventosObsoletos->pluck('id')->map(static fn ($id): int => (int) $id)->all();

            if ($eventosObsoletos->contains(static fn (CalendarioEvento $ev): bool => $ev->fecha?->toDateString() === $hoyStr)) {
                $tocaHoy = true;
            }

            $this->eliminarRegistrosEventosCalendario($idsObsoletos);
        }

        if ($tocaHoy) {
            CalendarioNotificacionService::invalidarCacheSyncGlobal();
        }
    }

    public function eliminarEventosCalendarioDeTarifa(int $tarifaId): void
    {
        if ($tarifaId <= 0) {
            return;
        }

        $this->eliminarEventosCalendarioDeTarifas([$tarifaId]);
    }

    /**
     * @param  array<int, int>  $tarifaIds
     */
    private function eliminarEventosCalendarioDeTarifas(array $tarifaIds): void
    {
        $idsLimpios = array_values(array_unique(array_filter(
            array_map('intval', $tarifaIds),
            static fn (int $id): bool => $id > 0
        )));

        if (
            $idsLimpios === []
            || ! CalendarioService::tablasDisponibles()
            || ! CalendarioService::columnasOrigenDisponibles()
        ) {
            return;
        }

        $eventos = CalendarioEvento::query()
            ->whereIn('origen_id', $idsLimpios)
            ->where('origen_tipo', 'like', 'cobro%')
            ->get(['id', 'origen_tipo', 'fecha'])
            ->filter(static fn (CalendarioEvento $ev): bool => CalendarioEvento::esOrigenCobroMensualidad($ev->origen_tipo))
            ->values();

        if ($eventos->isEmpty()) {
            return;
        }

        $hoyStr = Carbon::now(self::ZONA_HORARIA)->toDateString();
        $tocaHoy = $eventos->contains(static fn (CalendarioEvento $ev): bool => $ev->fecha?->toDateString() === $hoyStr);
        $eventoIds = $eventos->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $this->eliminarRegistrosEventosCalendario($eventoIds);

        if ($tocaHoy) {
            CalendarioNotificacionService::invalidarCacheSyncGlobal();
        }
    }

    /**
     * @param  array<int, int>  $eventoIds
     */
    private function eliminarRegistrosEventosCalendario(array $eventoIds): void
    {
        if ($eventoIds === []) {
            return;
        }

        if (CalendarioNotificacionService::tablaDisponible()) {
            CalendarioNotificacion::query()
                ->whereIn('origen_tipo', [
                    CalendarioNotificacion::ORIGEN_EVENTO,
                    CalendarioNotificacion::ORIGEN_EVENTO_CREADO,
                ])
                ->whereIn('origen_id', $eventoIds)
                ->delete();
        }

        DB::table('calendario_evento_grupo')
            ->whereIn('calendario_evento_id', $eventoIds)
            ->delete();

        CalendarioEvento::query()
            ->whereIn('id', $eventoIds)
            ->delete();
    }

    public function sincronizarCobrosDocente(Docente $docente): int
    {
        $config = $this->obtenerConfiguracion($docente);

        if (! $config->modulo_activo) {
            return 0;
        }

        $docenteId = (int) $docente->id;

        $tarifas = TarifaCobro::query()
            ->where('docente_id', $docenteId)
            ->where('activa', true)
            ->get();

        if ($tarifas->isEmpty()) {
            return 0;
        }

        $creados = 0;

        foreach ($tarifas as $tarifa) {
            if (in_array($tarifa->alcance, [
                TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
                TarifaCobro::ALCANCE_SOLICITUD_INDIVIDUAL,
            ], true)) {
                continue;
            }

            $creados += $this->sincronizarCobrosParaTarifa($docente, $tarifa);
        }

        $this->recalcularEstadosMoraDocente($docenteId, (int) $config->dias_gracia_mora);
        $this->procesarRecordatoriosAutomaticosDocente($docente);

        self::invalidarCacheMoraDocente($docenteId);

        return $creados;
    }

    public function sincronizarCobrosParaTarifa(Docente $docente, TarifaCobro $tarifa): int
    {
        $config = $this->obtenerConfiguracion($docente);
        $docenteId = (int) $docente->id;

        if (! $config->modulo_activo || ! $tarifa->activa || (int) $tarifa->docente_id !== $docenteId) {
            return 0;
        }

        if (in_array($tarifa->alcance, [
            TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
            TarifaCobro::ALCANCE_SOLICITUD_INDIVIDUAL,
        ], true)) {
            return 0;
        }

        $destinatarios = $this->resolverDestinatariosTarifa($docenteId, $tarifa);

        if ($destinatarios === []) {
            return 0;
        }

        $hoy = Carbon::now(self::ZONA_HORARIA)->startOfDay();
        $diasGracia = max(0, (int) $config->dias_gracia_mora);
        $fechaInicioPagos = $this->resolverFechaInicioPagosTarifa($tarifa);
        $cuotas = $this->construirPlanCuotas($tarifa, $config, $hoy);

        $creados = 0;
        $soportaOrigen = self::columnaTarifaOrigenDisponible();
        $estudiantesConOrigenPagado = [];

        if ($soportaOrigen && $tarifa->tipo === TarifaCobro::TIPO_MENSUALIDAD && $tarifa->tarifa_origen_id !== null) {
            $estudiantesConOrigenPagado = CobroEstudiante::query()
                ->where('docente_id', $docenteId)
                ->where('tarifa_cobro_id', (int) $tarifa->tarifa_origen_id)
                ->where('pagado', '>', 0)
                ->pluck('estudiante_id')
                ->map(static fn ($id): int => (int) $id)
                ->flip()
                ->all();
        }

        foreach ($destinatarios as $estudianteId => $grupoId) {
            if (isset($estudiantesConOrigenPagado[(int) $estudianteId])) {
                continue;
            }

            foreach ($cuotas as $cuota) {
                $fechaVencimiento = $cuota['fecha_vencimiento'] !== null
                    ? Carbon::parse($cuota['fecha_vencimiento'], self::ZONA_HORARIA)->startOfDay()
                    : null;

                $estadoInicial = $this->resolverEstadoCobro(
                    $cuota['valor'],
                    0,
                    $fechaVencimiento,
                    $diasGracia,
                    $hoy,
                    $fechaInicioPagos
                );

                $cobro = CobroEstudiante::query()->firstOrCreate(
                    [
                        'tarifa_cobro_id' => (int) $tarifa->id,
                        'estudiante_id' => (int) $estudianteId,
                        'numero_cuota' => (int) $cuota['numero'],
                    ],
                    [
                        'docente_id' => $docenteId,
                        'grupo_id' => $grupoId,
                        'total_cuotas' => (int) $cuota['total'],
                        'etiqueta_concepto' => (string) $cuota['etiqueta'],
                        'valor_original' => (int) $cuota['valor'],
                        'descuento_cobro_id' => null,
                        'descuento_aplicado' => 0,
                        'valor_neto' => (int) $cuota['valor'],
                        'pagado' => 0,
                        'saldo' => (int) $cuota['valor'],
                        'fecha_vencimiento' => $cuota['fecha_vencimiento'],
                        'estado' => $estadoInicial,
                    ]
                );

                if ($cobro->wasRecentlyCreated) {
                    $creados++;
                } elseif ((int) $cobro->saldo > 0) {
                    $cambio = false;

                    if ((int) $cobro->pagado === 0 && $cuota['fecha_vencimiento'] !== null && $cobro->fecha_vencimiento?->toDateString() !== $cuota['fecha_vencimiento']) {
                        $cobro->fecha_vencimiento = $cuota['fecha_vencimiento'];
                        $cambio = true;
                    }

                    $fechaActual = $cobro->fecha_vencimiento
                        ? Carbon::parse($cobro->fecha_vencimiento->toDateString(), self::ZONA_HORARIA)->startOfDay()
                        : null;

                    $nuevoEstado = $this->resolverEstadoCobro(
                        (int) $cobro->saldo,
                        (int) $cobro->pagado,
                        $fechaActual,
                        $diasGracia,
                        $hoy,
                        $fechaInicioPagos
                    );

                    if ($cobro->estado !== $nuevoEstado) {
                        $cobro->estado = $nuevoEstado;
                        $cambio = true;
                    }

                    if ($cambio) {
                        $cobro->save();
                    }
                }
            }

            if ($tarifa->tipo === TarifaCobro::TIPO_MENSUALIDAD && self::columnasDistribucionDisponibles()) {
                $this->aplicarDistribucionesPendientesEstudiante($docenteId, (int) $estudianteId);
            }
        }

        return $creados;
    }

    public static function esConceptoQueIncluyeMatricula(string $tipo, ?string $nombreConcepto = null): bool
    {
        if ($tipo === TarifaCobro::TIPO_MATRICULA) {
            return true;
        }

        if ($tipo === TarifaCobro::TIPO_PAGO_CONTADO && $nombreConcepto !== null) {
            return preg_match('/matr[ií]cula/iu', $nombreConcepto) === 1;
        }

        return false;
    }

    public static function tipoRequiereMatriculaPrevia(string $tipo, ?string $nombreConcepto = null): bool
    {
        return ! self::esConceptoQueIncluyeMatricula($tipo, $nombreConcepto);
    }

    public function estudianteEstaMatriculado(int $docenteId, int $estudianteId, ?int $periodoId = null): bool
    {
        $filtrarPorPeriodo = $periodoId !== null
            && self::columnasPeriodoYAlertaMesSiguienteDisponibles();

        $cobrosPagoContado = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->where('pagado', '>', 0)
            ->whereHas('tarifa', static function ($query) use ($filtrarPorPeriodo, $periodoId): void {
                $query->where('tipo', TarifaCobro::TIPO_PAGO_CONTADO);

                if ($filtrarPorPeriodo) {
                    $query->where('periodo_id', $periodoId);
                }
            })
            ->with('tarifa')
            ->get();

        $tienePagoContadoConMatricula = $cobrosPagoContado->contains(
            static fn (CobroEstudiante $cobro): bool => self::esConceptoQueIncluyeMatricula(
                (string) ($cobro->tarifa?->tipo ?? ''),
                (string) ($cobro->tarifa?->nombre ?? '')
            )
        );

        if ($tienePagoContadoConMatricula) {
            return true;
        }

        $cobrosMatricula = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->whereHas('tarifa', static function ($query) use ($filtrarPorPeriodo, $periodoId): void {
                $query->where('tipo', TarifaCobro::TIPO_MATRICULA);

                if ($filtrarPorPeriodo) {
                    $query->where('periodo_id', $periodoId);
                }
            })
            ->with('tarifa')
            ->get();

        if ($cobrosMatricula->isNotEmpty()) {
            return $cobrosMatricula->every(
                fn (CobroEstudiante $cobro): bool => $this->cobroMatriculaCumpleIngreso($cobro)
            );
        }

        return false;
    }

    private function resolverPeriodoIdDeTarifa(TarifaCobro $tarifa): ?int
    {
        if (! self::columnasPeriodoYAlertaMesSiguienteDisponibles()) {
            return null;
        }

        if ($tarifa->periodo_id !== null) {
            return (int) $tarifa->periodo_id;
        }

        if (self::columnaTarifaOrigenDisponible()) {
            $tarifa->loadMissing('tarifaOrigen');

            if ($tarifa->tarifaOrigen?->periodo_id !== null) {
                return (int) $tarifa->tarifaOrigen->periodo_id;
            }
        }

        return null;
    }

    /**
     * @return array{distribuido: bool, monto_distribuido: int, cuotas_actualizadas: int}
     *
     * @throws ValidationException
     */
    public function distribuirSaldoMatriculaExistente(Docente $docente, int $cobroMatriculaId): array
    {
        $config = $this->obtenerConfiguracion($docente);

        if (! $config->modulo_activo) {
            throw ValidationException::withMessages([
                'modulo' => 'Activa el apartado Cobros y Pagos antes de distribuir saldos.',
            ]);
        }

        $docenteId = (int) $docente->id;

        $cobro = CobroEstudiante::query()
            ->where('id', $cobroMatriculaId)
            ->where('docente_id', $docenteId)
            ->with('tarifa')
            ->first();

        if (! $cobro || $cobro->tarifa?->tipo !== TarifaCobro::TIPO_MATRICULA) {
            throw ValidationException::withMessages([
                'cobro_matricula' => 'El cobro seleccionado no corresponde a una matrícula válida.',
            ]);
        }

        if ((int) $cobro->pagado <= 0 || (int) $cobro->saldo <= 0) {
            throw ValidationException::withMessages([
                'cobro_matricula' => 'Solo puedes distribuir el saldo restante de una matrícula con un abono previo y saldo pendiente.',
            ]);
        }

        $estudianteId = (int) $cobro->estudiante_id;
        $this->asegurarMensualidadesEstudiante($docente, $estudianteId);

        $resultado = DB::transaction(function () use ($docenteId, $estudianteId, $cobroMatriculaId): array {
            $cobroLocked = CobroEstudiante::query()
                ->where('id', $cobroMatriculaId)
                ->where('docente_id', $docenteId)
                ->lockForUpdate()
                ->firstOrFail();

            $saldoRestante = (int) $cobroLocked->saldo;
            $cuotas = 0;

            $distribuido = $this->distribuirSaldoEnMensualidadesPendientes(
                $docenteId,
                $estudianteId,
                $cobroLocked,
                $saldoRestante,
                true,
                $cuotas
            );

            return [
                'distribuido' => $distribuido,
                'monto_distribuido' => $saldoRestante,
                'cuotas_actualizadas' => $cuotas,
            ];
        });

        self::invalidarCacheMoraDocente($docenteId);

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function guardarDescuento(Docente $docente, array $datos, ?int $descuentoId = null): DescuentoCobro
    {
        $docenteId = (int) $docente->id;
        $descuentoExistente = null;

        if ($descuentoId !== null) {
            $descuentoExistente = DescuentoCobro::query()
                ->where('id', $descuentoId)
                ->where('docente_id', $docenteId)
                ->first();

            if (! $descuentoExistente) {
                throw ValidationException::withMessages([
                    'descuento' => 'El descuento indicado no existe o no te pertenece.',
                ]);
            }
        }

        $normalizados = $this->normalizarDatosDescuento($datos);

        $validator = Validator::make(
            $normalizados,
            [
                'tarifa_cobro_id' => ['required', 'integer'],
                'es_beca' => ['boolean'],
                'estudiante_id' => ['nullable', 'integer', 'min:1'],
                'nombre' => ['required', 'string', 'min:2', 'max:160'],
                'tipo_valor' => ['required', 'string', Rule::in(DescuentoCobro::TIPOS_VALOR)],
                'valor' => ['required', 'integer', 'min:1'],
                'fecha_inicio' => ['required', 'date'],
                'fecha_fin' => ['required', 'date', 'after_or_equal:fecha_inicio'],
                'enviar_alerta' => ['boolean'],
                'alerta_alcance' => ['nullable', 'string', Rule::in(DescuentoCobro::ALERTA_ALCANCES)],
                'alerta_grupo_ids' => ['nullable', 'array'],
                'alerta_grupo_ids.*' => ['integer', 'min:1'],
                'descripcion' => ['nullable', 'string', 'max:1000'],
                'activo' => ['boolean'],
            ],
            [
                'tarifa_cobro_id.required' => 'Selecciona la tarifa o concepto al que aplica el descuento.',
                'nombre.required' => 'Ingresa el nombre del descuento.',
                'nombre.min' => 'El nombre del descuento debe tener al menos 2 caracteres.',
                'nombre.max' => 'El nombre del descuento no puede superar 160 caracteres.',
                'tipo_valor.required' => 'Selecciona si el descuento es porcentaje o monto fijo.',
                'tipo_valor.in' => 'El tipo de descuento no es válido.',
                'valor.required' => 'Ingresa el valor del descuento.',
                'valor.integer' => 'El valor del descuento debe ser un número entero.',
                'valor.min' => 'El valor del descuento debe ser mayor o igual a 1.',
                'fecha_inicio.required' => 'Selecciona la fecha de inicio.',
                'fecha_inicio.date' => 'La fecha de inicio no es válida.',
                'fecha_fin.required' => 'Selecciona la fecha de fin.',
                'fecha_fin.date' => 'La fecha de fin no es válida.',
                'fecha_fin.after_or_equal' => 'La fecha de fin debe ser igual o posterior a la fecha de inicio.',
                'alerta_alcance.in' => 'El alcance de la alerta no es válido.',
                'descripcion.max' => 'La descripción no puede superar 1000 caracteres.',
            ]
        );

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $v = $validator->validated();
        $tarifa = TarifaCobro::query()
            ->where('id', (int) $v['tarifa_cobro_id'])
            ->where('docente_id', $docenteId)
            ->first();

        if (! $tarifa) {
            throw ValidationException::withMessages([
                'tarifa_cobro_id' => 'La tarifa seleccionada no existe o no te pertenece.',
            ]);
        }

        $this->asegurarTarifaDePeriodoEditable($docenteId, $tarifa, 'descuento');

        $tipoValor = (string) $v['tipo_valor'];
        $valor = (int) $v['valor'];

        if ($tipoValor === DescuentoCobro::TIPO_PORCENTAJE && $valor > 100) {
            throw ValidationException::withMessages([
                'valor' => 'El porcentaje de descuento debe estar entre 1 y 100.',
            ]);
        }

        if ($tipoValor === DescuentoCobro::TIPO_MONTO_FIJO && $valor > (int) $tarifa->valor) {
            throw ValidationException::withMessages([
                'valor' => 'El monto fijo de descuento no puede superar el valor de la tarifa ('.CobrosPresentacion::formatearCop((int) $tarifa->valor, true).').',
            ]);
        }

        $enviarAlerta = (bool) ($v['enviar_alerta'] ?? false);
        $esBeca = (bool) ($v['es_beca'] ?? false);
        $soportaBecas = self::columnasBecasDisponibles();
        $estudianteBecaId = null;
        $estudianteBeca = null;
        $alertaAlcance = $v['alerta_alcance'] ?? null;
        $alertaGrupoIds = null;

        if ($esBeca) {
            if (! $soportaBecas) {
                throw ValidationException::withMessages([
                    'descuento' => 'Las columnas para becas aún no están disponibles. Ejecuta la migración pendiente.',
                ]);
            }

            $estudianteBecaId = isset($v['estudiante_id']) ? (int) $v['estudiante_id'] : 0;

            if ($estudianteBecaId <= 0 || $this->obtenerGrupoIdsEstudianteDocente($docenteId, $estudianteBecaId) === []) {
                throw ValidationException::withMessages([
                    'estudiante_id' => 'Selecciona un estudiante válido que pertenezca a tus grupos.',
                ]);
            }

            $estudianteBeca = Estudiante::query()->with('user')->find($estudianteBecaId);
            $alertaAlcance = null;
            $alertaGrupoIds = null;
        } else {
            if ($enviarAlerta && ! in_array($alertaAlcance, DescuentoCobro::ALERTA_ALCANCES, true)) {
                throw ValidationException::withMessages([
                    'alerta_alcance' => 'Selecciona a quién enviar la alerta del descuento.',
                ]);
            }

            if ($alertaAlcance === DescuentoCobro::ALERTA_GRUPOS) {
                $idsGrupoSolicitados = array_values(array_unique(array_filter(
                    array_map('intval', (array) ($v['alerta_grupo_ids'] ?? [])),
                    static fn (int $id): bool => $id > 0
                )));

                if ($idsGrupoSolicitados === []) {
                    throw ValidationException::withMessages([
                        'alerta_grupo_ids' => 'Selecciona al menos un grupo para este descuento.',
                    ]);
                }

                $idsValidos = Grupo::query()
                    ->where('docente_id', $docenteId)
                    ->whereIn('id', $idsGrupoSolicitados)
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();

                if (count($idsValidos) !== count($idsGrupoSolicitados)) {
                    throw ValidationException::withMessages([
                        'alerta_grupo_ids' => 'Uno o más grupos seleccionados no te pertenecen.',
                    ]);
                }

                $alertaGrupoIds = $idsGrupoSolicitados;
            }
        }

        $activo = array_key_exists('activo', $v) ? (bool) $v['activo'] : true;
        $descripcion = isset($v['descripcion']) ? trim((string) $v['descripcion']) : null;
        $descripcion = $descripcion !== '' ? $descripcion : null;

        $esNuevo = $descuentoExistente === null;
        $nuevosNotificadosIds = [];

        /** @var DescuentoCobro $descuento */
        $descuento = DB::transaction(function () use (
            $docente,
            $docenteId,
            $descuentoExistente,
            $esNuevo,
            $tarifa,
            $v,
            $tipoValor,
            $valor,
            $enviarAlerta,
            $esBeca,
            $soportaBecas,
            $estudianteBecaId,
            $alertaAlcance,
            $alertaGrupoIds,
            $descripcion,
            $activo,
            &$nuevosNotificadosIds
        ): DescuentoCobro {
            $atributos = [
                'docente_id' => $docenteId,
                'tarifa_cobro_id' => (int) $tarifa->id,
                'nombre' => trim((string) $v['nombre']),
                'tipo_valor' => $tipoValor,
                'valor' => $valor,
                'fecha_inicio' => (string) $v['fecha_inicio'],
                'fecha_fin' => (string) $v['fecha_fin'],
                'enviar_alerta' => $enviarAlerta,
                'alerta_alcance' => $alertaAlcance,
                'alerta_grupo_ids' => $alertaGrupoIds,
                'descripcion' => $descripcion,
                'activo' => $activo,
            ];

            if ($soportaBecas) {
                $atributos['es_beca'] = $esBeca;
                $atributos['estudiante_id'] = $esBeca ? $estudianteBecaId : null;
            }

            if ($descuentoExistente !== null) {
                $descuentoExistente->fill($atributos);
                $descuentoExistente->save();
                $descuento = $descuentoExistente;
            } else {
                $descuento = DescuentoCobro::query()->create($atributos);
            }

            if ($descuento->enviar_alerta && $descuento->activo) {
                $this->enviarAlertaDescuento($docente, $descuento, $tarifa, $esNuevo, $nuevosNotificadosIds);
            }

            return $descuento;
        });

        if ($nuevosNotificadosIds !== []) {
            self::invalidarCacheNotificacionesEstudiantes($nuevosNotificadosIds);
        }

        $descuento->setRelation('tarifa', $tarifa);

        if ($estudianteBeca !== null) {
            $descuento->setRelation('estudiante', $estudianteBeca);
        }

        return $descuento;
    }

    /**
     * @throws ValidationException
     */
    public function alternarDescuentoActivo(Docente $docente, int $descuentoId): DescuentoCobro
    {
        $descuento = DescuentoCobro::query()
            ->where('id', $descuentoId)
            ->where('docente_id', (int) $docente->id)
            ->first();

        if (! $descuento) {
            throw ValidationException::withMessages([
                'descuento' => 'El descuento indicado no existe o no te pertenece.',
            ]);
        }

        if ($descuento->tarifa_cobro_id !== null) {
            $tarifaDesc = TarifaCobro::query()
                ->where('id', (int) $descuento->tarifa_cobro_id)
                ->where('docente_id', (int) $docente->id)
                ->first();

            if ($tarifaDesc) {
                $this->asegurarTarifaDePeriodoEditable((int) $docente->id, $tarifaDesc, 'descuento');
            }
        }

        $descuento->activo = ! $descuento->activo;
        $descuento->save();

        return $descuento;
    }

    /**
     * @throws ValidationException
     */
    public function eliminarDescuento(Docente $docente, int $descuentoId): void
    {
        $descuento = DescuentoCobro::query()
            ->where('id', $descuentoId)
            ->where('docente_id', (int) $docente->id)
            ->first();

        if (! $descuento) {
            throw ValidationException::withMessages([
                'descuento' => 'El descuento indicado no existe o no te pertenece.',
            ]);
        }

        if ($descuento->tarifa_cobro_id !== null) {
            $tarifaDesc = TarifaCobro::query()
                ->where('id', (int) $descuento->tarifa_cobro_id)
                ->where('docente_id', (int) $docente->id)
                ->first();

            if ($tarifaDesc) {
                $this->asegurarTarifaDePeriodoEditable((int) $docente->id, $tarifaDesc, 'descuento');
            }
        }

        $descuento->delete();
    }

    private function asegurarTarifaDePeriodoEditable(int $docenteId, TarifaCobro $tarifa, string $campoError): void
    {
        if (
            ! self::columnasPeriodoYAlertaMesSiguienteDisponibles()
            || ! PeriodoService::tablaDisponible()
            || $tarifa->periodo_id === null
        ) {
            return;
        }

        $periodo = Periodo::query()
            ->delDocente($docenteId)
            ->whereKey((int) $tarifa->periodo_id)
            ->first();

        if ($periodo && $periodo->estaCerrado()) {
            throw ValidationException::withMessages([
                $campoError => 'El período está cerrado en modo solo lectura. No se pueden modificar tarifas, descuentos ni generar nuevos cargos; solo puedes registrar pagos o abonos sobre saldos existentes.',
            ]);
        }
    }

    public static function calcularMontoDescuentoCobro(
        string $tipoValor,
        int $valorDescuento,
        int $valorOriginal,
        int $cuotaMatriculaIncluida = 0,
        bool $esHeredadoDeOrigen = false,
        int $totalCuotas = 1,
        int $numeroCuota = 1
    ): int {
        $baseCalculo = $cuotaMatriculaIncluida > 0
            ? max(0, $valorOriginal - $cuotaMatriculaIncluida)
            : max(0, $valorOriginal);

        if ($baseCalculo <= 0 || $valorDescuento <= 0) {
            return 0;
        }

        if ($tipoValor === DescuentoCobro::TIPO_PORCENTAJE) {
            $calculado = (int) round(($baseCalculo * $valorDescuento) / 100);
        } elseif ($esHeredadoDeOrigen && $totalCuotas > 1) {
            $baseCuota = intdiv($valorDescuento, $totalCuotas);
            $residuo = $valorDescuento - ($baseCuota * $totalCuotas);
            $calculado = $baseCuota + ($numeroCuota === $totalCuotas ? $residuo : 0);
        } else {
            $calculado = $valorDescuento;
        }

        return max(0, min($baseCalculo, $calculado));
    }

    private function becaAplicaAFechaOCobro(
        DescuentoCobro $beca,
        Carbon $fechaPago,
        ?Carbon $fechaReferenciaCobro = null
    ): bool {
        if (! $beca->activo) {
            return false;
        }

        if ($beca->estaVigente($fechaPago)) {
            return true;
        }

        return $fechaReferenciaCobro !== null && $beca->estaVigente($fechaReferenciaCobro);
    }

    public function obtenerDescuentoActivoParaConcepto(
        Docente $docente,
        int $tarifaId,
        ?int $estudianteId = null,
        ?Carbon $fecha = null,
        ?Carbon $fechaReferenciaCobro = null
    ): ?DescuentoCobro {
        $docenteId = (int) $docente->id;
        $fechaCarbon = ($fecha ?? Carbon::now(self::ZONA_HORARIA))
            ->copy()
            ->timezone(self::ZONA_HORARIA)
            ->startOfDay();
        $soportaBecas = self::columnasBecasDisponibles();
        $tarifaOrigenId = null;

        if ($soportaBecas && $estudianteId !== null && self::columnaTarifaOrigenDisponible()) {
            $tarifaObj = TarifaCobro::query()
                ->where('id', $tarifaId)
                ->where('docente_id', $docenteId)
                ->first(['id', 'tipo', 'tarifa_origen_id']);

            if ($tarifaObj && $tarifaObj->tipo === TarifaCobro::TIPO_MENSUALIDAD && $tarifaObj->tarifa_origen_id !== null) {
                $tarifaOrigenId = (int) $tarifaObj->tarifa_origen_id;
            }
        }

        $candidatos = DescuentoCobro::query()
            ->where('docente_id', $docenteId)
            ->where('activo', true)
            ->where(static function ($query) use ($tarifaId, $tarifaOrigenId, $soportaBecas, $estudianteId): void {
                $query->where('tarifa_cobro_id', $tarifaId);

                if ($tarifaOrigenId !== null && $tarifaOrigenId > 0 && $soportaBecas && $estudianteId !== null) {
                    $query->orWhere(static function ($sub) use ($tarifaOrigenId, $estudianteId): void {
                        $sub->where('es_beca', true)
                            ->where('estudiante_id', $estudianteId)
                            ->where('tarifa_cobro_id', $tarifaOrigenId);
                    });
                }
            })
            ->orderByDesc('id')
            ->get();

        if ($candidatos->isEmpty()) {
            return null;
        }

        if ($estudianteId === null) {
            return $candidatos->first(
                static fn (DescuentoCobro $d): bool => (int) $d->tarifa_cobro_id === $tarifaId && $d->estaVigente($fechaCarbon)
            );
        }

        $grupoIds = $this->obtenerGrupoIdsEstudianteDocente($docenteId, $estudianteId);

        // Priorizar descuentos/becas directos de la tarifa y luego becas heredadas desde tarifa_origen_id
        $directos = $candidatos->filter(static fn (DescuentoCobro $d): bool => (int) $d->tarifa_cobro_id === $tarifaId);
        $heredados = $tarifaOrigenId !== null
            ? $candidatos->filter(static fn (DescuentoCobro $d): bool => (int) $d->tarifa_cobro_id === $tarifaOrigenId)
            : collect();

        foreach ($directos->concat($heredados) as $descuento) {
            $esBecaDesc = $soportaBecas && (bool) ($descuento->getAttribute('es_beca') ?? false);

            if ($esBecaDesc) {
                if (
                    (int) ($descuento->getAttribute('estudiante_id') ?? 0) === $estudianteId
                    && $this->becaAplicaAFechaOCobro($descuento, $fechaCarbon, $fechaReferenciaCobro)
                ) {
                    return $descuento;
                }

                continue;
            }

            if (
                (int) $descuento->tarifa_cobro_id === $tarifaId
                && $descuento->estaVigente($fechaCarbon)
                && $descuento->aplicaAGrupos($grupoIds)
            ) {
                return $descuento;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function registrarPagoManual(Docente $docente, array $datos, ?UploadedFile $soporte = null): PagoCobro
    {
        $config = $this->obtenerConfiguracion($docente);

        if (! $config->modulo_activo) {
            throw ValidationException::withMessages([
                'modulo' => 'Activa el apartado Cobros y Pagos antes de registrar pagos.',
            ]);
        }

        $docenteId = (int) $docente->id;
        $normalizados = $this->normalizarDatosPago($datos);

        $validator = Validator::make(
            $normalizados,
            [
                'estudiante_id' => ['required', 'integer', 'min:1'],
                'cobro_estudiante_id' => ['nullable', 'integer', 'min:1'],
                'tarifa_cobro_id' => ['required_without:cobro_estudiante_id', 'nullable', 'integer', 'min:1'],
                'tipo_pago' => ['required', 'string', Rule::in(PagoCobro::TIPOS_PAGO)],
                'monto' => ['required', 'integer', 'min:1'],
                'fecha_pago' => ['required', 'date'],
                'metodo_pago' => ['required', 'string', Rule::in(PagoCobro::METODOS_PAGO)],
                'referencia' => ['nullable', 'string', 'max:120'],
                'aplicar_descuento' => ['boolean'],
                'descuento_cobro_id' => ['nullable', 'integer', 'min:1'],
                'aplicar_beca' => ['boolean'],
                'beca_cobro_id' => ['nullable', 'integer', 'min:1'],
                'programa_id' => ['nullable', 'integer', 'min:1'],
                'ciclo_cursando' => ['nullable', 'integer', 'min:1', 'max:20'],
                'distribuir_saldo_mensualidades' => ['boolean'],
                'enviar_recibo' => ['boolean'],
            ],
            [
                'estudiante_id.required' => 'Selecciona el estudiante.',
                'tarifa_cobro_id.required_without' => 'Selecciona el concepto o cobro a pagar.',
                'tipo_pago.required' => 'Selecciona el tipo de pago.',
                'tipo_pago.in' => 'El tipo de pago no es válido.',
                'monto.required' => 'Ingresa el monto recibido.',
                'monto.integer' => 'El monto debe ser un número entero en pesos COP.',
                'monto.min' => 'El monto debe ser mayor o igual a $1 COP.',
                'fecha_pago.required' => 'Selecciona la fecha de pago.',
                'fecha_pago.date' => 'La fecha de pago no es válida.',
                'metodo_pago.required' => 'Selecciona el método de pago.',
                'metodo_pago.in' => 'El método de pago no es válido.',
                'referencia.max' => 'La referencia no puede superar 120 caracteres.',
                'ciclo_cursando.integer' => 'El ciclo a cursar debe ser un número entero.',
                'ciclo_cursando.min' => 'Selecciona un ciclo válido (mínimo 1).',
                'ciclo_cursando.max' => 'El ciclo a cursar no puede superar 20.',
            ]
        );

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $v = $validator->validated();
        $estudianteId = (int) $v['estudiante_id'];
        $cobroEstudianteId = isset($v['cobro_estudiante_id']) ? (int) $v['cobro_estudiante_id'] : null;
        $tarifaCobroId = isset($v['tarifa_cobro_id']) ? (int) $v['tarifa_cobro_id'] : null;
        $tipoPago = (string) $v['tipo_pago'];
        $monto = (int) $v['monto'];
        $fechaPagoCarbon = Carbon::parse((string) $v['fecha_pago'], self::ZONA_HORARIA)->startOfDay();
        $metodoPago = (string) $v['metodo_pago'];
        $referencia = isset($v['referencia']) ? trim((string) $v['referencia']) : null;
        $referencia = $referencia !== '' ? $referencia : null;
        $aplicarDescuento = (bool) ($v['aplicar_descuento'] ?? false);
        $descuentoIdSolicitado = isset($v['descuento_cobro_id']) ? (int) $v['descuento_cobro_id'] : null;
        $aplicarBeca = (bool) ($v['aplicar_beca'] ?? false);
        $becaIdSolicitada = isset($v['beca_cobro_id']) ? (int) $v['beca_cobro_id'] : null;
        $programaIdSolicitado = isset($v['programa_id']) ? (int) $v['programa_id'] : null;
        $cicloCursando = isset($v['ciclo_cursando']) ? (int) $v['ciclo_cursando'] : null;
        $distribuirSaldoMensualidades = (bool) ($v['distribuir_saldo_mensualidades'] ?? false);
        $enviarRecibo = array_key_exists('enviar_recibo', $v) ? (bool) $v['enviar_recibo'] : true;

        $programaSeleccionado = null;
        if ($programaIdSolicitado !== null && ProgramaService::tablaDisponible()) {
            $programaSeleccionado = Programa::query()
                ->delDocente($docenteId)
                ->independientes()
                ->with('periodo')
                ->whereKey($programaIdSolicitado)
                ->first();

            if (! $programaSeleccionado) {
                throw ValidationException::withMessages([
                    'programa_id' => 'El programa o curso seleccionado no existe o no te pertenece.',
                ]);
            }

            if ($programaSeleccionado->usaDuracionCiclos()) {
                $maxCiclo = (int) ((ProgramaService::columnaDuracionCiclosDisponible() ? $programaSeleccionado->duracion_ciclos : null) ?: 20);
                $unidadSingular = (string) ($programaSeleccionado->periodo?->unidadDuracionSingular() ?? 'ciclo');

                if ($cicloCursando === null || $cicloCursando < 1 || $cicloCursando > $maxCiclo) {
                    throw ValidationException::withMessages([
                        'ciclo_cursando' => "Selecciona el {$unidadSingular} al que se matricula el estudiante (1 a {$maxCiclo}).",
                    ]);
                }
            } else {
                $cicloCursando = null;
            }
        } else {
            $cicloCursando = null;
        }

        $grupoIdsEstudiante = $this->obtenerGrupoIdsEstudianteDocente($docenteId, $estudianteId);
        $enProgramaDocente = $this->estudianteInscritoEnProgramaDocente($docenteId, $estudianteId);
        $tieneCobroPropio = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->exists();

        $esNuevoIngresoMatricula = false;
        if ($grupoIdsEstudiante === [] && ! $enProgramaDocente && ! $tieneCobroPropio && $cobroEstudianteId === null && $tarifaCobroId !== null && $programaSeleccionado !== null) {
            $tarifaPrevia = TarifaCobro::query()
                ->where('id', $tarifaCobroId)
                ->where('docente_id', $docenteId)
                ->where('activa', true)
                ->first(['id', 'tipo', 'nombre']);

            $existeEstudianteValido = Estudiante::query()
                ->whereKey($estudianteId)
                ->whereHas('user.role', static fn ($q) => $q->where('nombre', 'Estudiante'))
                ->exists();

            $esNuevoIngresoMatricula = $tarifaPrevia !== null
                && $existeEstudianteValido
                && self::esConceptoQueIncluyeMatricula((string) $tarifaPrevia->tipo, (string) $tarifaPrevia->nombre);
        }

        if ($grupoIdsEstudiante === [] && ! $enProgramaDocente && ! $tieneCobroPropio && ! $esNuevoIngresoMatricula) {
            throw ValidationException::withMessages([
                'estudiante_id' => 'El estudiante seleccionado no pertenece a tus grupos.',
            ]);
        }

        if ($soporte !== null) {
            $this->validarSoporte($soporte);
        }

        if ($distribuirSaldoMensualidades) {
            $this->asegurarMensualidadesEstudiante($docente, $estudianteId);
        }

        $this->sincronizarContadoConMatriculaDistribuida($docenteId, $estudianteId);

        $soporteRuta = null;
        $soporteNombre = null;
        $soporteExtension = null;
        $soporteTamano = null;

        try {
            if ($soporte !== null) {
                $soporteRuta = Storage::disk('public')->putFile(self::CARPETA_SOPORTES, $soporte);
                $soporteNombre = $soporte->getClientOriginalName();
                $soporteExtension = strtolower((string) $soporte->getClientOriginalExtension());
                $soporteTamano = $soporte->getSize() ?: null;
            }

            /** @var PagoCobro $pago */
            $pago = DB::transaction(function () use (
                $docente,
                $docenteId,
                $estudianteId,
                $cobroEstudianteId,
                $tarifaCobroId,
                $grupoIdsEstudiante,
                $tipoPago,
                $monto,
                $fechaPagoCarbon,
                $metodoPago,
                $referencia,
                $aplicarDescuento,
                $descuentoIdSolicitado,
                $aplicarBeca,
                $becaIdSolicitada,
                $programaSeleccionado,
                $cicloCursando,
                $distribuirSaldoMensualidades,
                $enviarRecibo,
                $soporteRuta,
                $soporteNombre,
                $soporteExtension,
                $soporteTamano
            ): PagoCobro {
                $esPagoMatriculaDistribuida = false;
                $saldoDistribuidoAntesPago = 0;

                if ($cobroEstudianteId !== null) {
                    $cobro = CobroEstudiante::query()
                        ->where('id', $cobroEstudianteId)
                        ->where('docente_id', $docenteId)
                        ->where('estudiante_id', $estudianteId)
                        ->lockForUpdate()
                        ->first();

                    if (! $cobro) {
                        throw ValidationException::withMessages([
                            'cobro_estudiante_id' => 'El cobro seleccionado no existe o no pertenece al estudiante.',
                        ]);
                    }

                    $tarifa = TarifaCobro::query()
                        ->where('id', (int) $cobro->tarifa_cobro_id)
                        ->where('docente_id', $docenteId)
                        ->first();

                    if (! $tarifa) {
                        throw ValidationException::withMessages([
                            'tarifa_cobro_id' => 'La tarifa asociada al cobro no existe.',
                        ]);
                    }

                    $esPagoMatriculaDistribuida = self::columnasDistribucionDisponibles()
                        && $tarifa->tipo === TarifaCobro::TIPO_MATRICULA
                        && (int) $cobro->saldo === 0
                        && (bool) ($cobro->getAttribute('distribuir_en_mensualidades') ?? false);
                } else {
                    $tarifa = TarifaCobro::query()
                        ->where('id', (int) $tarifaCobroId)
                        ->where('docente_id', $docenteId)
                        ->where('activa', true)
                        ->first();

                    if (! $tarifa) {
                        throw ValidationException::withMessages([
                            'tarifa_cobro_id' => 'La tarifa seleccionada no está activa o no te pertenece.',
                        ]);
                    }

                    $this->asegurarTarifaDePeriodoEditable($docenteId, $tarifa, 'tarifa_cobro_id');

                    $periodoTarifaId = $this->resolverPeriodoIdDeTarifa($tarifa);

                    if (self::tipoRequiereMatriculaPrevia((string) $tarifa->tipo, (string) $tarifa->nombre) && ! $this->estudianteEstaMatriculado($docenteId, $estudianteId, $periodoTarifaId)) {
                        throw ValidationException::withMessages([
                            'cobro_estudiante_id' => 'El estudiante debe matricularse en este ciclo antes de realizar pagos. Registra primero la matrícula (total o cuota mínima) o un concepto combinado que incluya matrícula.',
                        ]);
                    }

                    $config = $this->obtenerConfiguracion($docente);
                    $hoy = Carbon::now(self::ZONA_HORARIA)->startOfDay();
                    $diasGracia = max(0, (int) $config->dias_gracia_mora);
                    $fechaInicioPagos = $this->resolverFechaInicioPagosTarifa($tarifa);
                    $cuotas = $this->construirPlanCuotas($tarifa, $config, $hoy);
                    $cobroPrimeraCuotaId = null;

                    foreach ($cuotas as $cuota) {
                        $fechaVencimiento = $cuota['fecha_vencimiento'] !== null
                            ? Carbon::parse($cuota['fecha_vencimiento'], self::ZONA_HORARIA)->startOfDay()
                            : null;

                        $estadoInicial = $this->resolverEstadoCobro(
                            (int) $cuota['valor'],
                            0,
                            $fechaVencimiento,
                            $diasGracia,
                            $hoy,
                            $fechaInicioPagos
                        );

                        $cobroCreado = CobroEstudiante::query()->firstOrCreate(
                            [
                                'tarifa_cobro_id' => (int) $tarifa->id,
                                'estudiante_id' => $estudianteId,
                                'numero_cuota' => (int) $cuota['numero'],
                            ],
                            [
                                'docente_id' => $docenteId,
                                'grupo_id' => $grupoIdsEstudiante[0] ?? null,
                                'total_cuotas' => (int) $cuota['total'],
                                'etiqueta_concepto' => (string) $cuota['etiqueta'],
                                'valor_original' => (int) $cuota['valor'],
                                'descuento_cobro_id' => null,
                                'descuento_aplicado' => 0,
                                'valor_neto' => (int) $cuota['valor'],
                                'pagado' => 0,
                                'saldo' => (int) $cuota['valor'],
                                'fecha_vencimiento' => $cuota['fecha_vencimiento'],
                                'estado' => $estadoInicial,
                            ]
                        );

                        if ((int) $cuota['numero'] === 1 || $cobroPrimeraCuotaId === null) {
                            $cobroPrimeraCuotaId = (int) $cobroCreado->id;
                        }
                    }

                    if ($tarifa->tipo === TarifaCobro::TIPO_MENSUALIDAD && self::columnasDistribucionDisponibles()) {
                        $this->aplicarDistribucionesPendientesEstudianteEnTransaccion($docenteId, $estudianteId);
                    }

                    $cobro = CobroEstudiante::query()
                        ->where('id', (int) $cobroPrimeraCuotaId)
                        ->lockForUpdate()
                        ->firstOrFail();
                }

                if ($esPagoMatriculaDistribuida) {
                    $cobrosEstLock = CobroEstudiante::query()
                        ->where('docente_id', $docenteId)
                        ->where('estudiante_id', $estudianteId)
                        ->with('tarifa')
                        ->lockForUpdate()
                        ->get();
                    $financiarEst = $this->obtenerFinanciarAMesesEstudiante($docenteId, $estudianteId);
                    $saldoDistribuidoAntesPago = $this->calcularSaldoMatriculaDistribuidoPendiente(
                        $cobrosEstLock,
                        [$estudianteId => $financiarEst]
                    );

                    if ($saldoDistribuidoAntesPago <= 0) {
                        throw ValidationException::withMessages([
                            'cobro_estudiante_id' => 'Este cobro ya se encuentra pagado en su totalidad.',
                        ]);
                    }
                } elseif ((int) $cobro->saldo <= 0) {
                    throw ValidationException::withMessages([
                        'cobro_estudiante_id' => 'Este cobro ya se encuentra pagado en su totalidad.',
                    ]);
                }

                $periodoTarifaId = $this->resolverPeriodoIdDeTarifa($tarifa);

                if (self::tipoRequiereMatriculaPrevia((string) $tarifa->tipo, (string) $tarifa->nombre) && ! $this->estudianteEstaMatriculado($docenteId, $estudianteId, $periodoTarifaId)) {
                    throw ValidationException::withMessages([
                        'cobro_estudiante_id' => 'El estudiante debe matricularse en este ciclo antes de realizar pagos. Registra primero la matrícula (total o cuota mínima) o un concepto combinado que incluya matrícula.',
                    ]);
                }

                $descuentoAplicadoEnEstePagoId = null;
                $descuentoAplicadoEnEstePagoMonto = 0;
                $becaAplicadaEnEstePagoId = null;
                $becaAplicadaEnEstePagoMonto = 0;

                if (
                    ($aplicarDescuento || $aplicarBeca)
                    && $cobro->descuento_cobro_id === null
                    && (int) $cobro->pagado === 0
                ) {
                    $soportaBecas = self::columnasBecasDisponibles();
                    $fechaReferenciaCobro = $cobro->fecha_vencimiento !== null
                        ? Carbon::parse($cobro->fecha_vencimiento->toDateString(), self::ZONA_HORARIA)->startOfDay()
                        : $this->resolverFechaInicioPagosTarifa($tarifa);
                    $cuotaMatIncluidaCobro = self::columnasDistribucionDisponibles()
                        ? (int) ($cobro->getAttribute('cuota_matricula_incluida') ?? 0)
                        : 0;
                    $baseCalculo = $cuotaMatIncluidaCobro > 0
                        ? max(0, (int) $cobro->valor_original - $cuotaMatIncluidaCobro)
                        : max(0, (int) $cobro->valor_original);
                    $totalCuotasCobro = max(1, (int) ($cobro->total_cuotas ?: $tarifa->numero_cuotas ?: 1));
                    $numeroCuotaCobro = max(1, (int) ($cobro->numero_cuota ?: 1));

                    // A) Resolver beca independiente (si se solicitó)
                    if ($aplicarBeca && $becaIdSolicitada !== null) {
                        $beca = DescuentoCobro::query()
                            ->where('id', $becaIdSolicitada)
                            ->where('docente_id', $docenteId)
                            ->first();

                        $esBecaValida = $beca !== null
                            && $soportaBecas
                            && (bool) ($beca->getAttribute('es_beca') ?? false);
                        $esBecaHeredada = $esBecaValida
                            && self::columnaTarifaOrigenDisponible()
                            && $tarifa->tipo === TarifaCobro::TIPO_MENSUALIDAD
                            && $tarifa->tarifa_origen_id !== null
                            && (int) $beca->tarifa_cobro_id === (int) $tarifa->tarifa_origen_id;
                        $tarifaBecaValida = $esBecaValida
                            && ((int) $beca->tarifa_cobro_id === (int) $cobro->tarifa_cobro_id || $esBecaHeredada);

                        if (
                            ! $esBecaValida
                            || ! $tarifaBecaValida
                            || (int) ($beca->getAttribute('estudiante_id') ?? 0) !== $estudianteId
                            || ! $this->becaAplicaAFechaOCobro($beca, $fechaPagoCarbon, $fechaReferenciaCobro)
                        ) {
                            throw ValidationException::withMessages([
                                'beca_cobro_id' => 'La beca seleccionada no está vigente o no corresponde a este estudiante.',
                            ]);
                        }

                        $becaMontoCalc = self::calcularMontoDescuentoCobro(
                            (string) $beca->tipo_valor,
                            (int) $beca->valor,
                            (int) $cobro->valor_original,
                            $cuotaMatIncluidaCobro,
                            $esBecaHeredada,
                            $totalCuotasCobro,
                            $numeroCuotaCobro
                        );

                        if ($becaMontoCalc > 0) {
                            $becaAplicadaEnEstePagoId = (int) $beca->id;
                            $becaAplicadaEnEstePagoMonto = $becaMontoCalc;
                        }
                    }

                    // B) Resolver descuento independiente (con compatibilidad si se envió beca en descuento_cobro_id)
                    if ($aplicarDescuento) {
                        $descuento = null;
                        $esBecaEnCampoDesc = false;
                        $esBecaHeredadaDeOrigen = false;

                        if ($descuentoIdSolicitado !== null) {
                            $descuento = DescuentoCobro::query()
                                ->where('id', $descuentoIdSolicitado)
                                ->where('docente_id', $docenteId)
                                ->first();

                            $esBecaEnCampoDesc = $soportaBecas && (bool) ($descuento?->getAttribute('es_beca') ?? false);
                            $esBecaHeredadaDeOrigen = $descuento !== null
                                && $esBecaEnCampoDesc
                                && self::columnaTarifaOrigenDisponible()
                                && $tarifa->tipo === TarifaCobro::TIPO_MENSUALIDAD
                                && $tarifa->tarifa_origen_id !== null
                                && (int) $descuento->tarifa_cobro_id === (int) $tarifa->tarifa_origen_id;

                            if ($esBecaEnCampoDesc && $becaAplicadaEnEstePagoId !== null) {
                                throw ValidationException::withMessages([
                                    'descuento_cobro_id' => 'No puedes aplicar dos veces una beca usando el campo de descuento.',
                                ]);
                            }

                            $tarifaValida = $descuento !== null
                                && ((int) $descuento->tarifa_cobro_id === (int) $cobro->tarifa_cobro_id || $esBecaHeredadaDeOrigen);

                            if (
                                ! $descuento
                                || ! $tarifaValida
                                || ($esBecaEnCampoDesc
                                    ? ((int) ($descuento->getAttribute('estudiante_id') ?? 0) !== $estudianteId
                                        || ! $this->becaAplicaAFechaOCobro($descuento, $fechaPagoCarbon, $fechaReferenciaCobro))
                                    : (! $descuento->estaVigente($fechaPagoCarbon)
                                        || ! $descuento->aplicaAGrupos($grupoIdsEstudiante)))
                            ) {
                                throw ValidationException::withMessages([
                                    'descuento_cobro_id' => $esBecaEnCampoDesc
                                        ? 'La beca seleccionada no está vigente o no corresponde a este estudiante.'
                                        : 'El descuento seleccionado no está vigente o no aplica para este estudiante.',
                                ]);
                            }
                        } else {
                            $descuento = $this->obtenerDescuentoActivoParaConcepto(
                                $docente,
                                (int) $cobro->tarifa_cobro_id,
                                $estudianteId,
                                $fechaPagoCarbon,
                                $fechaReferenciaCobro
                            );

                            if ($descuento !== null) {
                                $esBecaEnCampoDesc = $soportaBecas && (bool) ($descuento->getAttribute('es_beca') ?? false);

                                if ($esBecaEnCampoDesc && $becaAplicadaEnEstePagoId !== null) {
                                    $descuento = null;
                                } else {
                                    $esBecaHeredadaDeOrigen = $esBecaEnCampoDesc
                                        && self::columnaTarifaOrigenDisponible()
                                        && $tarifa->tipo === TarifaCobro::TIPO_MENSUALIDAD
                                        && $tarifa->tarifa_origen_id !== null
                                        && (int) $descuento->tarifa_cobro_id === (int) $tarifa->tarifa_origen_id;
                                }
                            }
                        }

                        if ($descuento !== null) {
                            $montoCalc = self::calcularMontoDescuentoCobro(
                                (string) $descuento->tipo_valor,
                                (int) $descuento->valor,
                                (int) $cobro->valor_original,
                                $cuotaMatIncluidaCobro,
                                $esBecaHeredadaDeOrigen,
                                $totalCuotasCobro,
                                $numeroCuotaCobro
                            );
                            $montoAcotado = min($montoCalc, max(0, $baseCalculo - $becaAplicadaEnEstePagoMonto));

                            if ($montoAcotado > 0) {
                                if ($esBecaEnCampoDesc) {
                                    $becaAplicadaEnEstePagoId = (int) $descuento->id;
                                    $becaAplicadaEnEstePagoMonto = $montoAcotado;
                                } else {
                                    $descuentoAplicadoEnEstePagoId = (int) $descuento->id;
                                    $descuentoAplicadoEnEstePagoMonto = $montoAcotado;
                                }
                            }
                        }
                    }

                    // C) Persistir reducción total (beca + descuento independientes)
                    $totalReduccion = $becaAplicadaEnEstePagoMonto + $descuentoAplicadoEnEstePagoMonto;

                    if ($totalReduccion > 0) {
                        $cobro->descuento_cobro_id = $descuentoAplicadoEnEstePagoId ?? $becaAplicadaEnEstePagoId;
                        $cobro->descuento_aplicado = $totalReduccion;
                        $cobro->valor_neto = max(0, (int) $cobro->valor_original - $totalReduccion);
                        $cobro->saldo = max(0, (int) $cobro->valor_neto - (int) $cobro->pagado);
                    }
                }

                $saldoDisponible = $esPagoMatriculaDistribuida
                    ? $saldoDistribuidoAntesPago
                    : (int) $cobro->saldo;

                if ($monto > $saldoDisponible) {
                    throw ValidationException::withMessages([
                        'monto' => 'El monto no puede superar el saldo pendiente ('.CobrosPresentacion::formatearCop($saldoDisponible, true).').',
                    ]);
                }

                if ($tipoPago === PagoCobro::TIPO_ABONO) {
                    if (! $tarifa->permitir_abonos) {
                        throw ValidationException::withMessages([
                            'tipo_pago' => 'Este concepto no permite abonos parciales.',
                        ]);
                    }

                    if (
                        $tarifa->tipo === TarifaCobro::TIPO_MATRICULA
                        && (int) $cobro->pagado === 0
                        && $tarifa->abono_minimo !== null
                        && (int) $tarifa->abono_minimo > 0
                        && $monto < (int) $tarifa->abono_minimo
                        && $monto < $saldoDisponible
                    ) {
                        throw ValidationException::withMessages([
                            'monto' => 'El abono inicial mínimo para matrícula es '.CobrosPresentacion::formatearCop((int) $tarifa->abono_minimo, true).'.',
                        ]);
                    }
                } elseif ($monto !== $saldoDisponible) {
                    throw ValidationException::withMessages([
                        'monto' => 'Para un pago total debes registrar el saldo exacto de '.CobrosPresentacion::formatearCop($saldoDisponible, true).'. Usa la opción "Abono parcial" para pagos menores.',
                    ]);
                }

                $debeDistribuir = $distribuirSaldoMensualidades
                    && ! $esPagoMatriculaDistribuida
                    && $tarifa->tipo === TarifaCobro::TIPO_MATRICULA
                    && $tipoPago === PagoCobro::TIPO_ABONO
                    && ($saldoDisponible - $monto) > 0;

                $saldoRestanteDistribuir = max(0, $saldoDisponible - $monto);
                $reciboEnviado = $enviarRecibo && self::tablaNotificacionesDisponible();

                $atributosPago = [
                    'numero_recibo' => $this->generarNumeroRecibo(),
                    'docente_id' => $docenteId,
                    'cobro_estudiante_id' => (int) $cobro->id,
                    'estudiante_id' => $estudianteId,
                    'tarifa_cobro_id' => (int) $tarifa->id,
                    'descuento_cobro_id' => $descuentoAplicadoEnEstePagoId ?? $becaAplicadaEnEstePagoId,
                    'descuento_aplicado_monto' => $becaAplicadaEnEstePagoMonto + $descuentoAplicadoEnEstePagoMonto,
                    'tipo_pago' => $tipoPago,
                    'monto' => $monto,
                    'fecha_pago' => $fechaPagoCarbon->toDateString(),
                    'metodo_pago' => $metodoPago,
                    'referencia' => $referencia,
                    'soporte_ruta' => $soporteRuta,
                    'soporte_nombre' => $soporteNombre,
                    'soporte_extension' => $soporteExtension,
                    'soporte_tamano' => $soporteTamano,
                    'recibo_enviado' => $reciboEnviado,
                    'estado' => PagoCobro::ESTADO_APROBADO,
                ];

                if (self::columnasBecaEnPagosDisponibles()) {
                    $atributosPago['beca_cobro_id'] = $becaAplicadaEnEstePagoId;
                    $atributosPago['beca_aplicada_monto'] = $becaAplicadaEnEstePagoMonto;
                }

                $pago = PagoCobro::query()->create($atributosPago);

                $cobro->pagado = (int) $cobro->pagado + $monto;
                $distribuidoInmediatamente = false;

                if ($esPagoMatriculaDistribuida) {
                    $cobro->valor_neto = (int) $cobro->valor_neto + $monto;
                    $cobro->saldo = 0;
                    $cobro->estado = CobroEstudiante::ESTADO_AL_DIA;

                    if ($monto >= $saldoDistribuidoAntesPago) {
                        $cobro->etiqueta_concepto = $this->quitarSufijoEtiqueta((string) $cobro->etiqueta_concepto, ' (saldo distribuido)');
                    }

                    $cobro->save();
                    $this->descontarMatriculaDistribuidaEnCobrosEnTransaccion($docenteId, $estudianteId, $monto);
                } elseif ($debeDistribuir) {
                    $distribuidoInmediatamente = $this->distribuirSaldoEnMensualidadesPendientes(
                        $docenteId,
                        $estudianteId,
                        $cobro,
                        $saldoRestanteDistribuir,
                        true
                    );

                    if (! $distribuidoInmediatamente) {
                        $cobro->saldo = $saldoRestanteDistribuir;
                        $cobro->estado = CobroEstudiante::ESTADO_ABONO;
                        $cobro->save();
                    }
                } else {
                    $cobro->saldo = max(0, (int) $cobro->valor_neto - (int) $cobro->pagado);
                    $cobro->estado = (int) $cobro->saldo === 0
                        ? CobroEstudiante::ESTADO_AL_DIA
                        : CobroEstudiante::ESTADO_ABONO;

                    $esConceptoBaseNoMatricula = self::columnasDistribucionDisponibles()
                        && $tarifa->tipo !== TarifaCobro::TIPO_MENSUALIDAD
                        && $tarifa->tipo !== TarifaCobro::TIPO_MATRICULA;

                    if ($esConceptoBaseNoMatricula) {
                        $incluidaActual = (int) ($cobro->getAttribute('cuota_matricula_incluida') ?? 0);

                        if ($incluidaActual > (int) $cobro->saldo) {
                            $cobro->setAttribute('cuota_matricula_incluida', max(0, (int) $cobro->saldo));
                        }
                    }

                    $cobro->save();

                    if ($esConceptoBaseNoMatricula && (int) $cobro->saldo === 0) {
                        CobroEstudiante::query()
                            ->where('docente_id', $docenteId)
                            ->where('estudiante_id', $estudianteId)
                            ->where('distribuir_en_mensualidades', true)
                            ->where('saldo_matricula_pendiente_distribuir', '>', 0)
                            ->whereHas('tarifa', static function ($query): void {
                                $query->where('tipo', TarifaCobro::TIPO_MATRICULA);
                            })
                            ->update(['saldo_matricula_pendiente_distribuir' => 0]);
                    }
                }

                // Evitar cobros duplicados al confirmar modalidad (mensualidad vs concepto base de contado)
                if (self::columnaTarifaOrigenDisponible()) {
                    if ($tarifa->tipo === TarifaCobro::TIPO_MENSUALIDAD && $tarifa->tarifa_origen_id !== null) {
                        CobroEstudiante::query()
                            ->where('docente_id', $docenteId)
                            ->where('estudiante_id', $estudianteId)
                            ->where('tarifa_cobro_id', (int) $tarifa->tarifa_origen_id)
                            ->where('pagado', 0)
                            ->delete();
                    } elseif ($tarifa->tipo !== TarifaCobro::TIPO_MENSUALIDAD) {
                        $idsMensualidadesHijas = TarifaCobro::query()
                            ->where('docente_id', $docenteId)
                            ->where('tipo', TarifaCobro::TIPO_MENSUALIDAD)
                            ->where('tarifa_origen_id', (int) $tarifa->id)
                            ->pluck('id')
                            ->all();

                        if ($idsMensualidadesHijas !== []) {
                            CobroEstudiante::query()
                                ->where('docente_id', $docenteId)
                                ->where('estudiante_id', $estudianteId)
                                ->whereIn('tarifa_cobro_id', $idsMensualidadesHijas)
                                ->where('pagado', 0)
                                ->delete();
                        }
                    }
                }

                if ($reciboEnviado) {
                    $etiquetaTipo = $tipoPago === PagoCobro::TIPO_ABONO ? 'Abono registrado' : 'Pago registrado';
                    $mensajeDistribucion = '';

                    if ($esPagoMatriculaDistribuida) {
                        $restanteDistribuido = max(0, $saldoDistribuidoAntesPago - $monto);
                        $mensajeDistribucion = $restanteDistribuido === 0
                            ? ' El saldo restante de matrícula quedó cubierto y se descontó de tu valor de contado y mensualidades pendientes.'
                            : ' El abono se descontó automáticamente de tu valor de contado y mensualidades pendientes. Saldo de matrícula restante: '.CobrosPresentacion::formatearCop($restanteDistribuido, true).'.';
                    } elseif ($debeDistribuir && $distribuidoInmediatamente) {
                        $mensajeDistribucion = ' El saldo restante de '.CobrosPresentacion::formatearCop($saldoRestanteDistribuir, true).' se distribuyó en las mensualidades pendientes.';
                    } elseif ($debeDistribuir) {
                        $mensajeDistribucion = ' Se guardó la configuración para dividir el saldo restante de '.CobrosPresentacion::formatearCop($saldoRestanteDistribuir, true).' entre tus próximas mensualidades.';
                    }

                    CobroNotificacion::query()->create([
                        'docente_id' => $docenteId,
                        'estudiante_id' => $estudianteId,
                        'tipo' => CobroNotificacion::TIPO_RECIBO_PAGO,
                        'titulo' => $etiquetaTipo.': '.$cobro->etiqueta_concepto,
                        'mensaje' => 'Se registró un pago por '.CobrosPresentacion::formatearCop($monto, true)
                            .' mediante '.CobrosPresentacion::etiquetaMetodoPago($metodoPago)
                            .'. Comprobante '.$pago->numero_recibo.'.'.$mensajeDistribucion,
                        'tarifa_cobro_id' => (int) $tarifa->id,
                        'descuento_cobro_id' => $descuentoAplicadoEnEstePagoId ?? $becaAplicadaEnEstePagoId,
                        'pago_cobro_id' => (int) $pago->id,
                    ]);
                }

                if (
                    $programaSeleccionado instanceof Programa
                    && ProgramaService::tablaProgramaEstudiantesDisponible()
                    && self::esConceptoQueIncluyeMatricula((string) $tarifa->tipo, (string) $tarifa->nombre)
                ) {
                    ProgramaEstudiante::query()->updateOrCreate(
                        [
                            'docente_id' => $docenteId,
                            'programa_id' => (int) $programaSeleccionado->id,
                            'estudiante_id' => $estudianteId,
                        ],
                        [
                            'periodo_id' => $programaSeleccionado->periodo_id ?? $periodoTarifaId,
                            'ciclo_cursando' => $cicloCursando,
                            'matriculado_at' => $fechaPagoCarbon,
                        ]
                    );
                }

                return $pago;
            });
        } catch (\Throwable $e) {
            if ($soporteRuta !== null) {
                Storage::disk('public')->delete($soporteRuta);
            }

            throw $e;
        }

        if ($programaSeleccionado instanceof Programa && (int) $programaSeleccionado->valor_cop > 0) {
            app(ProgramaService::class)->sincronizarTarifaDePrograma($docente, $programaSeleccionado);
        }

        self::invalidarCacheMoraDocente($docenteId);
        self::invalidarCacheNotificacionesEstudiante($estudianteId);

        $relacionesPago = ['estudiante.user', 'estudiante.grupos.materia', 'tarifa', 'cobroEstudiante', 'descuento', 'docente.user'];

        if (self::columnasBecaEnPagosDisponibles()) {
            $relacionesPago[] = 'beca';
        }

        $pagoCargado = $pago->load($relacionesPago);

        if ($enviarRecibo) {
            $this->enviarReciboPorCorreo($pagoCargado);
        }

        return $pagoCargado;
    }

    /**
     * @throws ValidationException
     */
    public function enviarRecordatorioMora(Docente $docente, int $cobroEstudianteId): CobroNotificacion
    {
        $config = $this->obtenerConfiguracion($docente);

        if (! $config->modulo_activo) {
            throw ValidationException::withMessages([
                'modulo' => 'Activa el apartado Cobros y Pagos antes de enviar recordatorios.',
            ]);
        }

        if (! self::tablaNotificacionesDisponible()) {
            throw ValidationException::withMessages([
                'notificaciones' => 'El sistema de notificaciones de cobros aún no está disponible.',
            ]);
        }

        $docenteId = (int) $docente->id;

        $cobro = CobroEstudiante::query()
            ->where('id', $cobroEstudianteId)
            ->where('docente_id', $docenteId)
            ->first();

        if (! $cobro) {
            throw ValidationException::withMessages([
                'cobro' => 'El cobro indicado no existe o no te pertenece.',
            ]);
        }

        if ((int) $cobro->saldo <= 0) {
            throw ValidationException::withMessages([
                'cobro' => 'Este cobro ya se encuentra al día y no requiere recordatorio.',
            ]);
        }

        $mensajeVencimiento = $cobro->fecha_vencimiento
            ? ' Fecha de vencimiento: '.$cobro->fecha_vencimiento->format('d/m/Y').'.'
            : '';

        $notificacion = CobroNotificacion::query()->create([
            'docente_id' => $docenteId,
            'estudiante_id' => (int) $cobro->estudiante_id,
            'tipo' => CobroNotificacion::TIPO_RECORDATORIO_MORA,
            'titulo' => 'Recordatorio de pago: '.$cobro->etiqueta_concepto,
            'mensaje' => 'Tienes un saldo pendiente de '.CobrosPresentacion::formatearCop((int) $cobro->saldo, true)
                .' correspondiente a '.$cobro->etiqueta_concepto.'.'.$mensajeVencimiento,
            'tarifa_cobro_id' => (int) $cobro->tarifa_cobro_id,
            'descuento_cobro_id' => $cobro->descuento_cobro_id !== null ? (int) $cobro->descuento_cobro_id : null,
        ]);

        $cobro->ultimo_recordatorio_at = now();
        $cobro->save();

        self::invalidarCacheNotificacionesEstudiante((int) $cobro->estudiante_id);

        return $notificacion;
    }

    /**
     * @return array<string, mixed>
     */
    public function cargarDashboardDocente(Docente $docente): array
    {
        $docenteId = (int) $docente->id;
        $config = $this->obtenerConfiguracion($docente);

        $soportaProgramaEnGrupos = Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible();
        $gruposWith = ['materia', 'estudiantes.user'];
        if ($soportaProgramaEnGrupos) {
            $gruposWith[] = 'programa:id,nombre';
        }

        $grupos = Grupo::query()
            ->where('docente_id', $docenteId)
            ->with($gruposWith)
            ->orderBy('id')
            ->get();

        $estudiantesMap = [];
        $gruposResumen = [];
        $financiarPorEstudiante = $this->obtenerMapaFinanciarAMeses($docenteId);

        foreach ($grupos as $grupo) {
            $nombreGrupo = $this->formatearNombreGrupo($grupo);
            $programaNombreGrupo = ($soportaProgramaEnGrupos && $grupo->relationLoaded('programa') && $grupo->programa)
                ? trim((string) $grupo->programa->nombre)
                : '';
            $gruposResumen[] = [
                'id' => (int) $grupo->id,
                'nombre' => $nombreGrupo,
                'total_estudiantes' => $grupo->estudiantes->count(),
            ];

            foreach ($grupo->estudiantes as $estudiante) {
                $estId = (int) $estudiante->id;

                if (! isset($estudiantesMap[$estId])) {
                    $nombre = trim((string) ($estudiante->user?->name ?? 'Estudiante'));
                    $email = (string) ($estudiante->user?->email ?? '');
                    $estudiantesMap[$estId] = [
                        'id' => $estId,
                        'nombre' => $nombre,
                        'email' => $email,
                        'codigo' => $this->formatearCodigoEstudiante($estId),
                        'carrera' => trim((string) ($estudiante->carrera ?? '')),
                        'programas_nombres' => [],
                        'financiar_a_meses' => (bool) ($financiarPorEstudiante[$estId] ?? false),
                        'iniciales' => CobrosPresentacion::iniciales($nombre),
                        'color_avatar' => CobrosPresentacion::colorAvatar($estId),
                        'grupo_ids' => [],
                        'grupos_nombres' => [],
                        'periodos_map' => [],
                    ];
                }

                if ($programaNombreGrupo !== '' && ! in_array($programaNombreGrupo, $estudiantesMap[$estId]['programas_nombres'], true)) {
                    $estudiantesMap[$estId]['programas_nombres'][] = $programaNombreGrupo;
                }

                if (! in_array((int) $grupo->id, $estudiantesMap[$estId]['grupo_ids'], true)) {
                    $estudiantesMap[$estId]['grupo_ids'][] = (int) $grupo->id;
                    $estudiantesMap[$estId]['grupos_nombres'][] = $nombreGrupo;

                    $clavePeriodo = $grupo->anio.'-'.str_pad((string) $grupo->semestre, 2, '0', STR_PAD_LEFT);
                    $estudiantesMap[$estId]['periodos_map'][$clavePeriodo] = [
                        'anio' => (int) $grupo->anio,
                        'semestre' => (int) $grupo->semestre,
                        'etiqueta' => 'Semestre '.$grupo->semestre.' · '.$grupo->anio,
                    ];
                }
            }
        }

        $inscripcionesDocente = $this->cargarInscripcionesProgramasDocente($docenteId);
        foreach ($inscripcionesDocente as $inscripcion) {
            $estModel = $inscripcion->estudiante;
            $progModel = $inscripcion->programa;
            if (! $estModel || ! $progModel) {
                continue;
            }

            $estId = (int) $estModel->id;
            if (! isset($estudiantesMap[$estId])) {
                $nombre = trim((string) ($estModel->user?->name ?? 'Estudiante'));
                $email = (string) ($estModel->user?->email ?? '');
                $estudiantesMap[$estId] = [
                    'id' => $estId,
                    'nombre' => $nombre,
                    'email' => $email,
                    'codigo' => $this->formatearCodigoEstudiante($estId),
                    'carrera' => trim((string) ($estModel->carrera ?? '')),
                    'programas_nombres' => [],
                    'financiar_a_meses' => (bool) ($financiarPorEstudiante[$estId] ?? false),
                    'iniciales' => CobrosPresentacion::iniciales($nombre),
                    'color_avatar' => CobrosPresentacion::colorAvatar($estId),
                    'grupo_ids' => [],
                    'grupos_nombres' => [],
                    'periodos_map' => [],
                ];
            }

            $nombreProg = trim((string) $progModel->nombre);
            if ($nombreProg !== '' && ! in_array($nombreProg, $estudiantesMap[$estId]['programas_nombres'], true)) {
                $estudiantesMap[$estId]['programas_nombres'][] = $nombreProg;
            }

            if ($progModel->usaDuracionCiclos() && $inscripcion->ciclo_cursando !== null && (int) $inscripcion->ciclo_cursando > 0) {
                $unidad = (string) ($progModel->periodo?->unidadDuracionSingular() ?? 'Ciclo');
                $durTotal = (ProgramaService::columnaDuracionCiclosDisponible() && $progModel->duracion_ciclos !== null)
                    ? (int) $progModel->duracion_ciclos
                    : null;
                $etiquetaNivel = $durTotal !== null
                    ? "{$unidad} {$inscripcion->ciclo_cursando} de {$durTotal}"
                    : "{$unidad} {$inscripcion->ciclo_cursando}";
                $estudiantesMap[$estId]['periodos_map']['prog-'.$progModel->id] = [
                    'anio' => (int) ($progModel->periodo?->anio ?? 0),
                    'semestre' => (int) $inscripcion->ciclo_cursando,
                    'etiqueta' => $etiquetaNivel,
                ];
            } elseif ($progModel->periodo !== null && empty($estudiantesMap[$estId]['periodos_map'])) {
                $estudiantesMap[$estId]['periodos_map']['prog-'.$progModel->id] = [
                    'anio' => (int) $progModel->periodo->anio,
                    'semestre' => (int) ($progModel->periodo->numero_ciclo ?? 1),
                    'etiqueta' => $progModel->periodo->etiquetaCicloAcademico(),
                ];
            }
        }

        $estudiantes = array_values(array_map(static function (array $est): array {
            $est['grupos_label'] = implode(', ', $est['grupos_nombres']);

            if ($est['carrera'] === '' && $est['programas_nombres'] !== []) {
                $est['carrera'] = implode(' + ', $est['programas_nombres']);
            }

            $periodos = array_values($est['periodos_map']);
            usort($periodos, static function (array $a, array $b): int {
                if ($a['anio'] !== $b['anio']) {
                    return $b['anio'] <=> $a['anio'];
                }

                return $a['semestre'] <=> $b['semestre'];
            });
            $est['periodos_label'] = implode(', ', array_column($periodos, 'etiqueta'));

            unset($est['grupos_nombres'], $est['periodos_map'], $est['programas_nombres']);

            return $est;
        }, $estudiantesMap));

        usort($estudiantes, static fn (array $a, array $b): int => strcasecmp($a['nombre'], $b['nombre']));

        $soportaTarifaOrigen = self::columnaTarifaOrigenDisponible();
        $soportaPeriodo = self::columnasPeriodoYAlertaMesSiguienteDisponibles();
        $soportaProgramaTarifa = ProgramaService::columnaProgramaEnTarifasDisponible() && ProgramaService::tablaDisponible();
        $tablaPeriodosDisponible = PeriodoService::tablaDisponible();
        $tarifaWith = ['grupo.materia'];
        if ($soportaTarifaOrigen) {
            $tarifaWith[] = 'tarifaOrigen';
        }
        if ($soportaPeriodo && $tablaPeriodosDisponible) {
            $tarifaWith[] = 'periodo';
            if ($soportaTarifaOrigen) {
                $tarifaWith[] = 'tarifaOrigen.periodo';
            }
        }
        if ($soportaProgramaTarifa) {
            $tarifaWith[] = 'programa:id,nombre';
        }

        $tarifas = TarifaCobro::query()
            ->where('docente_id', $docenteId)
            ->with($tarifaWith)
            ->orderByDesc('activa')
            ->orderByDesc('id')
            ->get();

        $descuentosData = $this->cargarDescuentosDocente($docente);
        $descuentoVigentePorTarifa = $descuentosData['descuento_vigente_por_tarifa'];
        $hoy = Carbon::now(self::ZONA_HORARIA);

        $soportaFechaInicio = self::columnaFechaInicioPagosDisponible();
        $tarifasArray = $tarifas
            ->map(fn (TarifaCobro $tarifa): array => $this->formatearTarifaArray(
                $tarifa,
                $descuentoVigentePorTarifa,
                $soportaTarifaOrigen,
                $soportaFechaInicio,
                $soportaPeriodo
            ))
            ->values()
            ->all();

        $periodosActivos = [];

        if ($tablaPeriodosDisponible) {
            $periodosActivos = Periodo::query()
                ->delDocente($docenteId)
                ->activos()
                ->orderByDesc('anio')
                ->orderByDesc('clases_inicio')
                ->orderByDesc('id')
                ->get()
                ->map(static function (Periodo $p): array {
                    return [
                        'id' => (int) $p->id,
                        'nombre' => (string) $p->nombre,
                        'codigo' => (string) $p->codigo,
                        'anio' => (int) $p->anio,
                        'tipo_ciclo' => (string) $p->tipo_ciclo,
                        'tipo_etiqueta' => $p->etiquetaTipoVisual(),
                        'etiqueta_cobro' => $p->etiquetaParaCobro(),
                        'matricula_inicio' => $p->matricula_inicio?->toDateString(),
                        'matricula_fin' => $p->matricula_fin?->toDateString(),
                        'clases_inicio' => $p->clases_inicio?->toDateString(),
                        'clases_fin' => $p->clases_fin?->toDateString(),
                        'es_inscripcion_continua' => $p->esInscripcionContinua(),
                    ];
                })
                ->values()
                ->all();
        }

        $descuentosArray = $descuentosData['descuentos'];

        if ($config->modulo_activo) {
            $this->sincronizarContadoConMatriculaDistribuida($docenteId);
        }

        $cobros = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->with([
                'estudiante.user',
                'tarifa',
                'grupo.materia',
                'descuento',
                'pagos' => static function ($query): void {
                    $query->select(['id', 'cobro_estudiante_id'])->orderByDesc('id');
                },
            ])
            ->orderByDesc('id')
            ->get();

        $pagosResumen = PagoCobro::query()
            ->where('docente_id', $docenteId)
            ->selectRaw('COALESCE(SUM(monto), 0) as total, COUNT(*) as cantidad')
            ->first();

        $excluidosMap = $this->calcularIdsCobrosExcluidosPorPlanDependiente($cobros, $financiarPorEstudiante);
        $cobrosContables = $cobros->reject(
            static fn (CobroEstudiante $c): bool => isset($excluidosMap[(int) $c->id])
        );

        $recaudadoTotal = (int) ($pagosResumen?->total ?? 0);
        $pagosRecibidosCount = (int) ($pagosResumen?->cantidad ?? 0);
        $porRecaudar = (int) $cobrosContables->sum('saldo');
        $baseRecaudo = $recaudadoTotal + $porRecaudar;
        $porcentajeRecaudo = $baseRecaudo > 0 ? (int) round(($recaudadoTotal / $baseRecaudo) * 100) : 0;

        $idsEnMora = [];
        $cobrosActivosPorEst = [];

        $cobrosArray = $cobros
            ->map(function (CobroEstudiante $cobro) use ($estudiantesMap, $financiarPorEstudiante, $excluidosMap, &$idsEnMora, &$cobrosActivosPorEst): array {
                $estId = (int) $cobro->estudiante_id;
                $excluidoPorPlan = isset($excluidosMap[(int) $cobro->id]);
                $financiarEst = (bool) ($financiarPorEstudiante[$estId] ?? false);

                if (! $excluidoPorPlan) {
                    $cobrosActivosPorEst[$estId][] = [
                        'saldo' => (int) $cobro->saldo,
                        'pagado' => (int) $cobro->pagado,
                        'estado' => (string) $cobro->estado,
                        'tarifa_tipo' => (string) ($cobro->tarifa?->tipo ?? TarifaCobro::TIPO_OTRO),
                    ];

                    if ($cobro->estado === CobroEstudiante::ESTADO_EN_MORA && (int) $cobro->saldo > 0) {
                        $idsEnMora[$estId] = true;
                    }
                }

                $estInfo = $estudiantesMap[$estId] ?? null;
                $nombre = $estInfo['nombre'] ?? trim((string) ($cobro->estudiante?->user?->name ?? 'Estudiante'));
                $email = $estInfo['email'] ?? (string) ($cobro->estudiante?->user?->email ?? '');
                $gruposLabel = $estInfo
                    ? implode(', ', $estInfo['grupos_nombres'])
                    : ($cobro->grupo ? $this->formatearNombreGrupo($cobro->grupo) : '—');
                $ultimoPago = $cobro->pagos->first();

                return [
                    'id' => (int) $cobro->id,
                    'estudiante_id' => $estId,
                    'estudiante_nombre' => $nombre,
                    'estudiante_email' => $email,
                    'estudiante_codigo' => $this->formatearCodigoEstudiante($estId),
                    'estudiante_carrera' => $estInfo['carrera'] ?? trim((string) ($cobro->estudiante?->carrera ?? '')),
                    'grupo_id' => $cobro->grupo_id !== null ? (int) $cobro->grupo_id : null,
                    'grupos_label' => $gruposLabel,
                    'iniciales' => CobrosPresentacion::iniciales($nombre),
                    'color_avatar' => CobrosPresentacion::colorAvatar($estId),
                    'tarifa_cobro_id' => (int) $cobro->tarifa_cobro_id,
                    'tarifa_nombre' => (string) ($cobro->tarifa?->nombre ?? $cobro->etiqueta_concepto),
                    'tarifa_tipo' => (string) ($cobro->tarifa?->tipo ?? TarifaCobro::TIPO_OTRO),
                    'etiqueta_concepto' => (string) $cobro->etiqueta_concepto,
                    'numero_cuota' => (int) $cobro->numero_cuota,
                    'total_cuotas' => (int) $cobro->total_cuotas,
                    'ultimo_pago_id' => $ultimoPago ? (int) $ultimoPago->id : null,
                    'descuento_cobro_id' => $cobro->descuento_cobro_id !== null ? (int) $cobro->descuento_cobro_id : null,
                    'descuento_aplicado' => (int) $cobro->descuento_aplicado,
                    'valor_original' => (int) $cobro->valor_original,
                    'valor_neto' => (int) $cobro->valor_neto,
                    'pagado' => (int) $cobro->pagado,
                    'saldo' => (int) $cobro->saldo,
                    'estado' => (string) $cobro->estado,
                    'fecha_vencimiento' => $cobro->fecha_vencimiento?->toDateString(),
                    'cuota_matricula_incluida' => (int) ($cobro->getAttribute('cuota_matricula_incluida') ?? 0),
                    'distribuir_en_mensualidades' => (bool) ($cobro->getAttribute('distribuir_en_mensualidades') ?? false),
                    'saldo_matricula_pendiente_distribuir' => (int) ($cobro->getAttribute('saldo_matricula_pendiente_distribuir') ?? 0),
                    'financiar_a_meses' => $financiarEst,
                    'excluido_por_plan_dependiente' => $excluidoPorPlan,
                    'ultimo_recordatorio_texto' => $cobro->ultimo_recordatorio_at
                        ? $cobro->ultimo_recordatorio_at->copy()->timezone(self::ZONA_HORARIA)->format('d/m/Y H:i')
                        : null,
                ];
            })
            ->values()
            ->all();

        $totalEstudiantes = count($estudiantes);
        $estudiantesEnMora = count($idsEnMora);
        $estudiantesAlDia = 0;

        foreach ($cobrosActivosPorEst as $estId => $cobrosEstActivos) {
            $estadoEst = self::resolverEstadoConsolidadoEstudiante(
                $cobrosEstActivos,
                (bool) ($financiarPorEstudiante[$estId] ?? false)
            );

            if ($estadoEst === CobroEstudiante::ESTADO_AL_DIA) {
                $estudiantesAlDia++;
            }
        }

        $porcentajeAlDia = $totalEstudiantes > 0
            ? (int) round(($estudiantesAlDia / $totalEstudiantes) * 100)
            : 0;

        return [
            'configuracion' => [
                'modulo_activo' => (bool) $config->modulo_activo,
                'dia_cobro_mensual' => (int) $config->dia_cobro_mensual,
                'interes_mora_porcentaje' => (float) $config->interes_mora_porcentaje,
                'dias_gracia_mora' => (int) $config->dias_gracia_mora,
            ],
            'kpis' => [
                'recaudado_total' => $recaudadoTotal,
                'por_recaudar' => $porRecaudar,
                'pagos_recibidos_count' => $pagosRecibidosCount,
                'porcentaje_recaudo' => $porcentajeRecaudo,
                'estudiantes_en_mora' => $estudiantesEnMora,
                'estudiantes_al_dia' => $estudiantesAlDia,
                'total_estudiantes' => $totalEstudiantes,
                'porcentaje_al_dia' => $porcentajeAlDia,
            ],
            'grupos' => $gruposResumen,
            'periodos_activos' => $periodosActivos,
            'programas_activos' => app(ProgramaService::class)->listarProgramasActivosParaSelector($docente),
            'estudiantes' => $estudiantes,
            'tarifas' => $tarifasArray,
            'descuentos' => $descuentosArray,
            'cobros' => $cobrosArray,
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function cargarResumenEstudiante(Docente $docente, int $estudianteId, ?int $periodoId = null, bool $permitirNuevoIngreso = false): array
    {
        $docenteId = (int) $docente->id;

        $soportaProgramaResumen = Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible();
        $gruposResumenWith = ['materia'];
        if ($soportaProgramaResumen) {
            $gruposResumenWith[] = 'programa:id,nombre';
        }

        $gruposEstudiante = Grupo::query()
            ->where('docente_id', $docenteId)
            ->whereHas('estudiantes', static function ($query) use ($estudianteId): void {
                $query->where('estudiantes.id', $estudianteId);
            })
            ->with($gruposResumenWith)
            ->orderBy('id')
            ->get();

        $inscripcionesModelos = $this->cargarInscripcionesProgramasDocente($docenteId, $estudianteId);
        $tieneCobroPropio = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->exists();

        if ($gruposEstudiante->isEmpty() && $inscripcionesModelos->isEmpty() && ! $tieneCobroPropio) {
            $esNuevoIngresoValido = $permitirNuevoIngreso
                && Estudiante::query()
                    ->whereKey($estudianteId)
                    ->whereHas('user.role', static fn ($q) => $q->where('nombre', 'Estudiante'))
                    ->exists();

            if (! $esNuevoIngresoValido) {
                throw ValidationException::withMessages([
                    'estudiante_id' => 'El estudiante seleccionado no pertenece a tus grupos.',
                ]);
            }
        }

        $estudiante = Estudiante::query()
            ->with('user')
            ->findOrFail($estudianteId);

        if ($this->obtenerConfiguracion($docente)->modulo_activo) {
            $this->asegurarMensualidadesEstudiante($docente, $estudianteId);
        }

        $this->sincronizarContadoConMatriculaDistribuida($docenteId, $estudianteId);

        $grupoIds = $gruposEstudiante->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $gruposNombres = $gruposEstudiante
            ->map(fn (Grupo $grupo): string => $this->formatearNombreGrupo($grupo))
            ->all();

        $cobrosWith = ['tarifa', 'descuento'];
        $soportaOrigenResumen = self::columnaTarifaOrigenDisponible();
        $soportaPeriodoResumen = self::columnasPeriodoYAlertaMesSiguienteDisponibles() && PeriodoService::tablaDisponible();

        if ($soportaOrigenResumen) {
            $cobrosWith[] = 'tarifa.tarifaOrigen';
        }

        if ($soportaPeriodoResumen) {
            $cobrosWith[] = 'tarifa.periodo';

            if ($soportaOrigenResumen) {
                $cobrosWith[] = 'tarifa.tarifaOrigen.periodo';
            }
        }

        $cobros = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->with($cobrosWith)
            ->orderBy('fecha_vencimiento')
            ->orderBy('id')
            ->get();

        if ($periodoId !== null && $soportaPeriodoResumen) {
            $cobros = $cobros
                ->filter(function (CobroEstudiante $c) use ($periodoId): bool {
                    $tarifa = $c->tarifa;
                    if (! $tarifa instanceof TarifaCobro) {
                        return false;
                    }

                    $periodoTarifa = $this->resolverPeriodoIdDeTarifa($tarifa);

                    return $periodoTarifa === null || $periodoTarifa === $periodoId;
                })
                ->values();
        }

        $pagos = PagoCobro::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->with(['tarifa', 'cobroEstudiante'])
            ->orderByDesc('fecha_pago')
            ->orderByDesc('id')
            ->get();

        $hoy = Carbon::now(self::ZONA_HORARIA)->startOfDay();
        $soportaBecas = self::columnasBecasDisponibles();
        $soportaOrigen = self::columnaTarifaOrigenDisponible();

        $descuentosQuery = DescuentoCobro::query()
            ->where('docente_id', $docenteId)
            ->where('activo', true)
            ->whereNotNull('tarifa_cobro_id')
            ->whereDate('fecha_inicio', '<=', $hoy->toDateString())
            ->whereDate('fecha_fin', '>=', $hoy->toDateString())
            ->with($soportaBecas ? ['tarifa', 'estudiante.user'] : ['tarifa'])
            ->orderByDesc('id');

        if ($soportaBecas) {
            $descuentosQuery->where('es_beca', false);
        }

        $descuentosVigentes = $descuentosQuery->get();
        $descuentosPorTarifa = [];

        foreach ($descuentosVigentes as $descuento) {
            $tid = (int) $descuento->tarifa_cobro_id;

            if ($descuento->aplicaAGrupos($grupoIds)) {
                $descuentosPorTarifa[$tid][] = $this->formatearDescuentoArray($descuento, $hoy);
            }
        }

        $becasEstudianteModelos = collect();
        $becasEstudiante = [];

        if ($soportaBecas) {
            $fechasVencimientoPendientes = $cobros
                ->filter(static fn (CobroEstudiante $c): bool => (int) $c->saldo > 0 && $c->fecha_vencimiento !== null)
                ->map(static fn (CobroEstudiante $c): Carbon => Carbon::parse($c->fecha_vencimiento->toDateString(), self::ZONA_HORARIA)->startOfDay())
                ->values();

            $becasEstudianteModelos = DescuentoCobro::query()
                ->where('docente_id', $docenteId)
                ->where('activo', true)
                ->where('es_beca', true)
                ->where('estudiante_id', $estudianteId)
                ->whereNotNull('tarifa_cobro_id')
                ->with(['tarifa', 'estudiante.user'])
                ->orderByDesc('id')
                ->get()
                ->filter(static function (DescuentoCobro $beca) use ($hoy, $fechasVencimientoPendientes): bool {
                    if ($beca->fecha_fin !== null && $beca->fecha_fin->copy()->timezone(self::ZONA_HORARIA)->startOfDay()->gte($hoy)) {
                        return true;
                    }

                    return $fechasVencimientoPendientes->contains(
                        static fn (Carbon $fechaVenc): bool => $beca->estaVigente($fechaVenc)
                    );
                })
                ->values();

            $becasEstudiante = $becasEstudianteModelos
                ->map(fn (DescuentoCobro $beca): array => $this->formatearDescuentoArray($beca, $hoy))
                ->all();
        }

        $cobrosMatricula = $cobros->filter(
            static function (CobroEstudiante $c) use ($periodoId, $soportaPeriodoResumen): bool {
                if ($c->tarifa?->tipo !== TarifaCobro::TIPO_MATRICULA) {
                    return false;
                }

                if ($periodoId !== null && $soportaPeriodoResumen) {
                    return (int) ($c->tarifa->periodo_id ?? 0) === $periodoId;
                }

                return true;
            }
        );
        $saldoMatricula = (int) $cobrosMatricula->sum('saldo');
        $saldoMatriculaPendienteDistribuir = (int) $cobrosMatricula->sum(
            static function (CobroEstudiante $c): int {
                if (! (bool) ($c->getAttribute('distribuir_en_mensualidades') ?? false)) {
                    return 0;
                }

                $pendienteDiferido = (int) ($c->getAttribute('saldo_matricula_pendiente_distribuir') ?? 0);

                return $pendienteDiferido > 0 ? $pendienteDiferido : max(0, (int) $c->saldo);
            }
        );
        $cobroMatriculaPendiente = $cobrosMatricula->first(
            static fn (CobroEstudiante $c): bool => (int) $c->pagado > 0
                && (int) $c->saldo > 0
                && ! (bool) ($c->getAttribute('distribuir_en_mensualidades') ?? false)
        );
        $cobroMatriculaPendienteId = $cobroMatriculaPendiente ? (int) $cobroMatriculaPendiente->id : null;

        $tienePagoContadoConMatricula = $cobros->contains(
            static function (CobroEstudiante $c) use ($periodoId, $soportaPeriodoResumen): bool {
                if ((int) $c->pagado <= 0) {
                    return false;
                }

                if ($periodoId !== null && $soportaPeriodoResumen) {
                    if ((int) ($c->tarifa?->periodo_id ?? 0) !== $periodoId) {
                        return false;
                    }
                }

                return self::esConceptoQueIncluyeMatricula(
                    (string) ($c->tarifa?->tipo ?? ''),
                    (string) ($c->tarifa?->nombre ?? '')
                );
            }
        );

        $estaMatriculado = $tienePagoContadoConMatricula || (
            $cobrosMatricula->isNotEmpty()
            && $cobrosMatricula->every(
                fn (CobroEstudiante $c): bool => $this->cobroMatriculaCumpleIngreso($c)
            )
        );

        $financiarAMeses = $this->obtenerFinanciarAMesesEstudiante($docenteId, $estudianteId);
        $saldoMatriculaDistribuidoPendiente = $this->calcularSaldoMatriculaDistribuidoPendiente(
            $cobros,
            [$estudianteId => $financiarAMeses]
        );
        $excluidosResumenMap = $this->calcularIdsCobrosExcluidosPorPlanDependiente($cobros, [$estudianteId => $financiarAMeses]);
        $cobrosActivosResumen = $cobros->reject(
            static fn (CobroEstudiante $c): bool => isset($excluidosResumenMap[(int) $c->id])
        );

        // Mostrar TODOS los conceptos pendientes (Matrícula, Contado, y solo la primera cuota pendiente de Mensualidad)
        $primeraCuotaPorTarifa = [];

        $candidatosPendientes = $cobros
            ->filter(static fn (CobroEstudiante $c): bool => (int) $c->saldo > 0)
            ->sortBy([
                ['numero_cuota', 'asc'],
                ['id', 'asc'],
            ]);

        foreach ($candidatosPendientes as $cand) {
            $tid = (int) $cand->tarifa_cobro_id;

            if (! isset($primeraCuotaPorTarifa[$tid])) {
                $primeraCuotaPorTarifa[$tid] = $cand;
            }
        }

        $cobrosPendientes = collect(array_values($primeraCuotaPorTarifa))
            ->sortBy([
                ['fecha_vencimiento', 'asc'],
                ['id', 'asc'],
            ])
            ->map(function (CobroEstudiante $cobro) use ($descuentosPorTarifa, $becasEstudianteModelos, $hoy, $soportaOrigen): array {
                $tid = (int) $cobro->tarifa_cobro_id;
                $tarifaOrigenId = ($soportaOrigen
                    && $cobro->tarifa?->tipo === TarifaCobro::TIPO_MENSUALIDAD
                    && $cobro->tarifa?->tarifa_origen_id !== null)
                    ? (int) $cobro->tarifa->tarifa_origen_id
                    : null;
                $puedeAplicarDesc = $cobro->descuento_cobro_id === null && (int) $cobro->pagado === 0;
                $descuentosActivos = $puedeAplicarDesc ? ($descuentosPorTarifa[$tid] ?? []) : [];
                $becasActivas = [];

                if ($puedeAplicarDesc && $becasEstudianteModelos->isNotEmpty()) {
                    $fechaRefCobro = $cobro->fecha_vencimiento !== null
                        ? Carbon::parse($cobro->fecha_vencimiento->toDateString(), self::ZONA_HORARIA)->startOfDay()
                        : $this->resolverFechaInicioPagosTarifa($cobro->tarifa);

                    $directas = [];
                    $heredadas = [];

                    foreach ($becasEstudianteModelos as $becaModelo) {
                        $bTid = (int) $becaModelo->tarifa_cobro_id;
                        $esDirecta = $bTid === $tid;
                        $esHeredada = $tarifaOrigenId !== null && $bTid === $tarifaOrigenId;

                        if ((! $esDirecta && ! $esHeredada) || ! $this->becaAplicaAFechaOCobro($becaModelo, $hoy, $fechaRefCobro)) {
                            continue;
                        }

                        $becaArr = $this->formatearDescuentoArray($becaModelo, $hoy);
                        $becaArr['heredada_de_origen'] = $esHeredada && ! $esDirecta;

                        if ($esDirecta) {
                            $directas[] = $becaArr;
                        } else {
                            $heredadas[] = $becaArr;
                        }
                    }

                    $becasActivas = array_merge($directas, $heredadas);
                }

                $periodoEtiqueta = $this->resolverEtiquetaPeriodoTarifa($cobro->tarifa);

                return [
                    'id' => (int) $cobro->id,
                    'tarifa_cobro_id' => $tid,
                    'tarifa_origen_id' => $tarifaOrigenId,
                    'tarifa_tipo' => (string) ($cobro->tarifa?->tipo ?? TarifaCobro::TIPO_OTRO),
                    'tarifa_nombre' => (string) ($cobro->tarifa?->nombre ?? $cobro->etiqueta_concepto),
                    'etiqueta_concepto' => (string) $cobro->etiqueta_concepto,
                    'periodo_etiqueta' => $periodoEtiqueta,
                    'etiqueta_selector' => $this->construirEtiquetaSelectorCobro((string) $cobro->etiqueta_concepto, $periodoEtiqueta),
                    'numero_cuota' => max(1, (int) ($cobro->numero_cuota ?: 1)),
                    'total_cuotas' => max(1, (int) ($cobro->total_cuotas ?: $cobro->tarifa?->numero_cuotas ?: 1)),
                    'valor_original' => (int) $cobro->valor_original,
                    'descuento_aplicado' => (int) $cobro->descuento_aplicado,
                    'valor_neto' => (int) $cobro->valor_neto,
                    'pagado' => (int) $cobro->pagado,
                    'saldo' => (int) $cobro->saldo,
                    'estado' => (string) $cobro->estado,
                    'fecha_vencimiento' => $cobro->fecha_vencimiento?->toDateString(),
                    'permitir_abonos' => (bool) ($cobro->tarifa?->permitir_abonos ?? true),
                    'abono_minimo' => $cobro->tarifa?->abono_minimo !== null ? (int) $cobro->tarifa->abono_minimo : null,
                    'cuota_matricula_incluida' => (int) ($cobro->getAttribute('cuota_matricula_incluida') ?? 0),
                    'distribuir_en_mensualidades' => (bool) ($cobro->getAttribute('distribuir_en_mensualidades') ?? false),
                    'saldo_matricula_pendiente_distribuir' => (int) ($cobro->getAttribute('saldo_matricula_pendiente_distribuir') ?? 0),
                    'es_matricula_distribuida_pagable' => false,
                    'becas_activas' => $becasActivas,
                    'descuentos_activos' => $descuentosActivos,
                    'descuento_activo' => $descuentosActivos[0] ?? null,
                ];
            })
            ->values()
            ->all();

        $cobroMatriculaDistribuida = $cobrosMatricula->first(
            static fn (CobroEstudiante $c): bool => (int) $c->saldo === 0
                && (bool) ($c->getAttribute('distribuir_en_mensualidades') ?? false)
        );

        if (
            $cobroMatriculaDistribuida !== null
            && $saldoMatriculaDistribuidoPendiente > 0
            && ! isset($primeraCuotaPorTarifa[(int) $cobroMatriculaDistribuida->tarifa_cobro_id])
        ) {
            $nombreMatriculaDist = (string) ($cobroMatriculaDistribuida->tarifa?->nombre ?? $cobroMatriculaDistribuida->etiqueta_concepto);
            $etiquetaMatriculaDist = trim(str_replace('(saldo distribuido)', '', $nombreMatriculaDist)).' (saldo distribuido)';
            $periodoEtiquetaDist = $this->resolverEtiquetaPeriodoTarifa($cobroMatriculaDistribuida->tarifa);

            $cobrosPendientes[] = [
                'id' => (int) $cobroMatriculaDistribuida->id,
                'tarifa_cobro_id' => (int) $cobroMatriculaDistribuida->tarifa_cobro_id,
                'tarifa_origen_id' => null,
                'tarifa_tipo' => TarifaCobro::TIPO_MATRICULA,
                'tarifa_nombre' => $nombreMatriculaDist,
                'etiqueta_concepto' => $etiquetaMatriculaDist,
                'periodo_etiqueta' => $periodoEtiquetaDist,
                'etiqueta_selector' => $this->construirEtiquetaSelectorCobro($etiquetaMatriculaDist, $periodoEtiquetaDist),
                'numero_cuota' => 1,
                'total_cuotas' => 1,
                'valor_original' => (int) $cobroMatriculaDistribuida->valor_original,
                'descuento_aplicado' => (int) $cobroMatriculaDistribuida->descuento_aplicado,
                'valor_neto' => (int) $cobroMatriculaDistribuida->pagado + $saldoMatriculaDistribuidoPendiente,
                'pagado' => (int) $cobroMatriculaDistribuida->pagado,
                'saldo' => $saldoMatriculaDistribuidoPendiente,
                'estado' => CobroEstudiante::ESTADO_ABONO,
                'fecha_vencimiento' => $cobroMatriculaDistribuida->fecha_vencimiento?->toDateString(),
                'permitir_abonos' => (bool) ($cobroMatriculaDistribuida->tarifa?->permitir_abonos ?? true),
                'abono_minimo' => null,
                'cuota_matricula_incluida' => 0,
                'distribuir_en_mensualidades' => true,
                'saldo_matricula_pendiente_distribuir' => 0,
                'es_matricula_distribuida_pagable' => true,
                'becas_activas' => [],
                'descuentos_activos' => [],
                'descuento_activo' => null,
            ];
        }

        $tarifasConCobroIds = $cobros->pluck('tarifa_cobro_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->all();

        $opcWith = [];
        if ($soportaOrigen) {
            $opcWith[] = 'tarifaOrigen';
        }
        if (self::columnasPeriodoYAlertaMesSiguienteDisponibles() && PeriodoService::tablaDisponible()) {
            $opcWith[] = 'periodo';
            if ($soportaOrigen) {
                $opcWith[] = 'tarifaOrigen.periodo';
            }
        }

        $tarifasOpcionalesQuery = TarifaCobro::query()
            ->where('docente_id', $docenteId)
            ->where('activa', true)
            ->where(function ($q) use ($gruposEstudiante): void {
                $q->whereIn('alcance', [
                    TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION,
                    TarifaCobro::ALCANCE_SOLICITUD_INDIVIDUAL,
                ]);

                if ($gruposEstudiante->isEmpty()) {
                    $q->orWhere('tipo', TarifaCobro::TIPO_MATRICULA);
                }
            })
            ->whereNotIn('id', $tarifasConCobroIds);

        if ($opcWith !== []) {
            $tarifasOpcionalesQuery->with($opcWith);
        }

        $tarifasOpcionales = $tarifasOpcionalesQuery
            ->orderBy('nombre')
            ->get()
            ->filter(function (TarifaCobro $tarifa) use ($periodoId, $gruposEstudiante): bool {
                if ($gruposEstudiante->isEmpty() && $periodoId !== null && self::columnasPeriodoYAlertaMesSiguienteDisponibles()) {
                    $pTarifa = $this->resolverPeriodoIdDeTarifa($tarifa);

                    return $pTarifa === null || $pTarifa === $periodoId;
                }

                return true;
            })
            ->values()
            ->map(function (TarifaCobro $tarifa) use ($descuentosPorTarifa, $becasEstudianteModelos, $saldoMatriculaPendienteDistribuir, $hoy, $soportaOrigen): array {
                $totalCuotasTarifa = max(1, (int) ($tarifa->numero_cuotas ?? 1));
                $cuotaMatriculaIncluida = 0;

                if ($tarifa->tipo === TarifaCobro::TIPO_MENSUALIDAD && $saldoMatriculaPendienteDistribuir > 0) {
                    $cuotaMatriculaIncluida = $totalCuotasTarifa === 1
                        ? $saldoMatriculaPendienteDistribuir
                        : intdiv($saldoMatriculaPendienteDistribuir, $totalCuotasTarifa);
                }

                $tarifaOrigenId = ($soportaOrigen
                    && $tarifa->tipo === TarifaCobro::TIPO_MENSUALIDAD
                    && $tarifa->tarifa_origen_id !== null)
                    ? (int) $tarifa->tarifa_origen_id
                    : null;

                $descuentosActivos = $descuentosPorTarifa[(int) $tarifa->id] ?? [];
                $becasActivas = [];

                if ($becasEstudianteModelos->isNotEmpty()) {
                    $fechaRefTarifa = $this->resolverFechaInicioPagosTarifa($tarifa);
                    $directas = [];
                    $heredadas = [];

                    foreach ($becasEstudianteModelos as $becaModelo) {
                        $bTid = (int) $becaModelo->tarifa_cobro_id;
                        $esDirecta = $bTid === (int) $tarifa->id;
                        $esHeredada = $tarifaOrigenId !== null && $bTid === $tarifaOrigenId;

                        if ((! $esDirecta && ! $esHeredada) || ! $this->becaAplicaAFechaOCobro($becaModelo, $hoy, $fechaRefTarifa)) {
                            continue;
                        }

                        $becaArr = $this->formatearDescuentoArray($becaModelo, $hoy);
                        $becaArr['heredada_de_origen'] = $esHeredada && ! $esDirecta;

                        if ($esDirecta) {
                            $directas[] = $becaArr;
                        } else {
                            $heredadas[] = $becaArr;
                        }
                    }

                    $becasActivas = array_merge($directas, $heredadas);
                }

                $periodoEtiqueta = $this->resolverEtiquetaPeriodoTarifa($tarifa);

                return [
                    'id' => (int) $tarifa->id,
                    'tarifa_origen_id' => $tarifaOrigenId,
                    'tipo' => (string) $tarifa->tipo,
                    'tipo_etiqueta' => CobrosPresentacion::etiquetaTipoTarifa((string) $tarifa->tipo),
                    'nombre' => (string) $tarifa->nombre,
                    'periodo_etiqueta' => $periodoEtiqueta,
                    'etiqueta_selector' => $this->construirEtiquetaSelectorCobro((string) $tarifa->nombre, $periodoEtiqueta),
                    'valor' => (int) $tarifa->valor,
                    'alcance' => (string) $tarifa->alcance,
                    'pago_a_cuotas' => (bool) $tarifa->pago_a_cuotas,
                    'numero_cuota' => 1,
                    'total_cuotas' => $totalCuotasTarifa,
                    'numero_cuotas' => $tarifa->numero_cuotas !== null ? (int) $tarifa->numero_cuotas : null,
                    'monto_cuota' => $tarifa->monto_cuota !== null ? (int) $tarifa->monto_cuota : null,
                    'cuota_matricula_incluida' => $cuotaMatriculaIncluida,
                    'permitir_abonos' => (bool) $tarifa->permitir_abonos,
                    'abono_minimo' => $tarifa->abono_minimo !== null ? (int) $tarifa->abono_minimo : null,
                    'becas_activas' => $becasActivas,
                    'descuentos_activos' => $descuentosActivos,
                    'descuento_activo' => $descuentosActivos[0] ?? null,
                ];
            })
            ->values()
            ->all();

        $pagosAnteriores = $pagos
            ->map(static function (PagoCobro $pago): array {
                return [
                    'id' => (int) $pago->id,
                    'numero_recibo' => (string) $pago->numero_recibo,
                    'concepto' => (string) ($pago->cobroEstudiante?->etiqueta_concepto ?? $pago->tarifa?->nombre ?? 'Pago'),
                    'fecha_texto' => $pago->fecha_pago?->format('d/m/Y') ?? '',
                    'monto' => (int) $pago->monto,
                    'estado' => (string) $pago->estado,
                    'metodo_etiqueta' => CobrosPresentacion::etiquetaMetodoPago((string) $pago->metodo_pago),
                    'referencia' => $pago->referencia,
                    'descuento_aplicado_monto' => (int) $pago->descuento_aplicado_monto,
                    'tiene_soporte' => $pago->tieneSoporte(),
                ];
            })
            ->values()
            ->all();

        $todosCobros = $cobrosActivosResumen
            ->map(static function (CobroEstudiante $cobro): array {
                return [
                    'id' => (int) $cobro->id,
                    'tarifa_cobro_id' => (int) $cobro->tarifa_cobro_id,
                    'tarifa_tipo' => (string) ($cobro->tarifa?->tipo ?? TarifaCobro::TIPO_OTRO),
                    'etiqueta_concepto' => (string) $cobro->etiqueta_concepto,
                    'valor_original' => (int) $cobro->valor_original,
                    'descuento_aplicado' => (int) $cobro->descuento_aplicado,
                    'valor_neto' => (int) $cobro->valor_neto,
                    'pagado' => (int) $cobro->pagado,
                    'saldo' => (int) $cobro->saldo,
                    'estado' => (string) $cobro->estado,
                    'fecha_vencimiento' => $cobro->fecha_vencimiento?->toDateString(),
                    'cuota_matricula_incluida' => (int) ($cobro->getAttribute('cuota_matricula_incluida') ?? 0),
                ];
            })
            ->values()
            ->all();

        $nombre = trim((string) ($estudiante->user?->name ?? 'Estudiante'));
        $totalPagado = (int) $pagos->sum('monto');
        $valorTotal = (int) $cobrosActivosResumen->sum('valor_neto');
        $totalAbonos = (int) $pagos
            ->where('tipo_pago', PagoCobro::TIPO_ABONO)
            ->sum('monto');

        $mensualidadesPendientesCount = $cobrosActivosResumen
            ->filter(static fn (CobroEstudiante $c): bool => (int) $c->saldo > 0 && $c->tarifa?->tipo === TarifaCobro::TIPO_MENSUALIDAD)
            ->count();

        $inscripcionesProgramas = $inscripcionesModelos
            ->map(static function (ProgramaEstudiante $ins): ?array {
                $prog = $ins->programa;
                if (! $prog) {
                    return null;
                }

                $duracionCiclos = (ProgramaService::columnaDuracionCiclosDisponible() && $prog->duracion_ciclos !== null)
                    ? (int) $prog->duracion_ciclos
                    : null;
                $usaDuracion = $prog->usaDuracionCiclos();
                $unidadSingular = $prog->periodo?->unidadDuracionSingular();
                $cicloCursando = ($usaDuracion && $ins->ciclo_cursando !== null) ? (int) $ins->ciclo_cursando : null;
                $nivelEtiqueta = null;

                if ($usaDuracion && $cicloCursando !== null) {
                    $nivelEtiqueta = $duracionCiclos !== null
                        ? "{$unidadSingular} {$cicloCursando} de {$duracionCiclos}"
                        : "{$unidadSingular} {$cicloCursando}";
                }

                return [
                    'programa_id' => (int) $prog->id,
                    'programa_nombre' => (string) $prog->nombre,
                    'periodo_id' => $ins->periodo_id !== null ? (int) $ins->periodo_id : ($prog->periodo_id !== null ? (int) $prog->periodo_id : null),
                    'periodo_etiqueta' => $prog->periodo ? $prog->periodo->etiquetaCicloAcademico() : '',
                    'ciclo_cursando' => $cicloCursando,
                    'duracion_ciclos' => $duracionCiclos,
                    'duracion_etiqueta' => $prog->etiquetaDuracion(),
                    'usa_duracion_programa' => $usaDuracion,
                    'unidad_singular' => $unidadSingular,
                    'nivel_etiqueta' => $nivelEtiqueta,
                ];
            })
            ->filter()
            ->values()
            ->all();

        $inscripcionProgramaActual = null;
        if ($inscripcionesProgramas !== []) {
            if ($periodoId !== null) {
                foreach ($inscripcionesProgramas as $insArr) {
                    if ((int) ($insArr['periodo_id'] ?? 0) === $periodoId) {
                        $inscripcionProgramaActual = $insArr;
                        break;
                    }
                }
            }
            $inscripcionProgramaActual ??= $inscripcionesProgramas[0];
        }

        $carreraResumen = trim((string) ($estudiante->carrera ?? ''));
        if ($carreraResumen === '' && $inscripcionProgramaActual !== null) {
            $carreraResumen = (string) ($inscripcionProgramaActual['programa_nombre'] ?? '');
        }
        if ($carreraResumen === '' && $soportaProgramaResumen) {
            $programasEst = $gruposEstudiante
                ->map(static fn (Grupo $g): string => $g->relationLoaded('programa') && $g->programa ? trim((string) $g->programa->nombre) : '')
                ->filter(static fn (string $n): bool => $n !== '')
                ->unique()
                ->values()
                ->all();
            $carreraResumen = implode(' + ', $programasEst);
        }

        return [
            'estudiante' => [
                'id' => $estudianteId,
                'nombre' => $nombre,
                'email' => (string) ($estudiante->user?->email ?? ''),
                'codigo' => $this->formatearCodigoEstudiante($estudianteId),
                'carrera' => $carreraResumen,
                'nivel_programa_label' => $inscripcionProgramaActual['nivel_etiqueta'] ?? null,
                'iniciales' => CobrosPresentacion::iniciales($nombre),
                'color_avatar' => CobrosPresentacion::colorAvatar($estudianteId),
                'grupo_ids' => $grupoIds,
                'grupos_label' => implode(', ', $gruposNombres),
                'periodos_label' => $this->formatearPeriodosGrupos($gruposEstudiante),
            ],
            'inscripciones_programas' => $inscripcionesProgramas,
            'inscripcion_programa' => $inscripcionProgramaActual,
            'valor_total' => $valorTotal,
            'total_pagado' => $totalPagado,
            'saldo_pendiente' => (int) $cobrosActivosResumen->sum('saldo'),
            'total_abonos' => $totalAbonos,
            'esta_matriculado' => $estaMatriculado,
            'saldo_matricula' => $saldoMatricula,
            'saldo_matricula_distribuido_pendiente' => $saldoMatriculaDistribuidoPendiente,
            'cobro_matricula_pendiente_id' => $cobroMatriculaPendienteId,
            'mensualidades_pendientes_count' => $mensualidadesPendientesCount,
            'financiar_a_meses' => $financiarAMeses,
            'tabla_preferencias_disponible' => self::tablaPreferenciasEstudiantesDisponible(),
            'becas_activas' => $becasEstudiante,
            'cobros_pendientes' => $cobrosPendientes,
            'todos_cobros' => $todosCobros,
            'tarifas_opcionales' => $tarifasOpcionales,
            'pagos_anteriores' => $pagosAnteriores,
        ];
    }

    /**
     * @return array{descuentos: array<int, array<string, mixed>>, descuento_vigente_por_tarifa: array<int, array<string, mixed>>}
     */
    public function cargarDescuentosDocente(Docente $docente): array
    {
        $docenteId = (int) $docente->id;
        $soportaBecas = self::columnasBecasDisponibles();
        $descuentos = DescuentoCobro::query()
            ->where('docente_id', $docenteId)
            ->with($soportaBecas ? ['tarifa', 'estudiante.user'] : ['tarifa'])
            ->orderByDesc('activo')
            ->orderByDesc('id')
            ->get();

        $hoy = Carbon::now(self::ZONA_HORARIA);
        $descuentoVigentePorTarifa = [];

        foreach ($descuentos as $descuento) {
            $esBecaDesc = $soportaBecas && (bool) ($descuento->getAttribute('es_beca') ?? false);
            $tid = $descuento->tarifa_cobro_id !== null ? (int) $descuento->tarifa_cobro_id : 0;

            if (! $esBecaDesc && $tid > 0 && ! isset($descuentoVigentePorTarifa[$tid]) && $descuento->estaVigente($hoy)) {
                $descuentoVigentePorTarifa[$tid] = $this->formatearDescuentoArray($descuento, $hoy);
            }
        }

        return [
            'descuentos' => $descuentos
                ->map(fn (DescuentoCobro $descuento): array => $this->formatearDescuentoArray($descuento, $hoy))
                ->values()
                ->all(),
            'descuento_vigente_por_tarifa' => $descuentoVigentePorTarifa,
        ];
    }

    /**
     * @param  array<int, int>  $nuevosNotificadosIds
     */
    private function enviarAlertaDescuento(
        Docente $docente,
        DescuentoCobro $descuento,
        TarifaCobro $tarifa,
        bool $esNuevo = false,
        array &$nuevosNotificadosIds = []
    ): int {
        $nuevosNotificadosIds = [];

        if (! self::tablaNotificacionesDisponible()) {
            return 0;
        }

        $docenteId = (int) $docente->id;
        $esBecaDesc = self::columnasBecasDisponibles() && (bool) ($descuento->getAttribute('es_beca') ?? false);

        if ($esBecaDesc) {
            $estBecaId = (int) ($descuento->getAttribute('estudiante_id') ?? 0);
            $estudianteIds = $estBecaId > 0 ? [$estBecaId] : [];
        } elseif ($descuento->alerta_alcance === DescuentoCobro::ALERTA_GRUPOS) {
            $grupoIds = array_values(array_unique(array_filter(
                array_map('intval', (array) ($descuento->alerta_grupo_ids ?? [])),
                static fn (int $id): bool => $id > 0
            )));

            $estudianteIds = $grupoIds === []
                ? []
                : DB::table('grupo_estudiante')
                    ->join('grupos', 'grupos.id', '=', 'grupo_estudiante.grupo_id')
                    ->where('grupos.docente_id', $docenteId)
                    ->whereIn('grupo_estudiante.grupo_id', $grupoIds)
                    ->distinct()
                    ->pluck('grupo_estudiante.estudiante_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();
        } else {
            $estudianteIds = DB::table('grupo_estudiante')
                ->join('grupos', 'grupos.id', '=', 'grupo_estudiante.grupo_id')
                ->where('grupos.docente_id', $docenteId)
                ->distinct()
                ->pluck('grupo_estudiante.estudiante_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
        }

        if ($estudianteIds === []) {
            return 0;
        }

        if ($esNuevo) {
            $yaNotificados = [];
        } else {
            $yaNotificados = CobroNotificacion::query()
                ->where('tipo', CobroNotificacion::TIPO_DESCUENTO)
                ->where('descuento_cobro_id', (int) $descuento->id)
                ->whereIn('estudiante_id', $estudianteIds)
                ->pluck('estudiante_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
        }

        $yaNotificadosMap = array_flip($yaNotificados);
        $valorTexto = $descuento->tipo_valor === DescuentoCobro::TIPO_PORCENTAJE
            ? (int) $descuento->valor.'%'
            : CobrosPresentacion::formatearCop((int) $descuento->valor, true);
        $inicioTexto = $descuento->fecha_inicio?->format('d/m/Y') ?? '';
        $finTexto = $descuento->fecha_fin?->format('d/m/Y') ?? '';

        $ahora = now();
        $filas = [];
        $nuevosIds = [];

        foreach ($estudianteIds as $estId) {
            if (isset($yaNotificadosMap[$estId])) {
                continue;
            }

            $nuevosIds[] = $estId;
            $filas[] = [
                'docente_id' => $docenteId,
                'estudiante_id' => $estId,
                'tipo' => CobroNotificacion::TIPO_DESCUENTO,
                'titulo' => ($esBecaDesc ? 'Beca asignada: ' : 'Descuento disponible: ').$descuento->nombre,
                'mensaje' => ($esBecaDesc
                    ? 'Se te asignó una beca de '.$valorTexto.' en '.$tarifa->nombre
                    : 'Obtén '.$valorTexto.' de descuento en '.$tarifa->nombre)
                    .' del '.$inicioTexto.' al '.$finTexto.'.',
                'tarifa_cobro_id' => (int) $tarifa->id,
                'descuento_cobro_id' => (int) $descuento->id,
                'pago_cobro_id' => null,
                'leida_at' => null,
                'mostrada_toast_at' => null,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        if ($filas !== []) {
            CobroNotificacion::query()->insert($filas);
            $nuevosNotificadosIds = $nuevosIds;
        }

        $totalNotificados = count($yaNotificados) + count($nuevosIds);

        $descuento->alerta_enviada_at = $descuento->alerta_enviada_at ?? $ahora;
        $descuento->alerta_destinatarios_count = $totalNotificados;
        $descuento->save();

        return $totalNotificados;
    }

    /**
     * @return array<int, int> Mapa estudiante_id => grupo_id
     */
    private function resolverDestinatariosTarifa(int $docenteId, TarifaCobro $tarifa): array
    {
        $query = DB::table('grupo_estudiante')
            ->join('grupos', 'grupos.id', '=', 'grupo_estudiante.grupo_id')
            ->where('grupos.docente_id', $docenteId)
            ->orderBy('grupos.id')
            ->select(['grupo_estudiante.estudiante_id', 'grupo_estudiante.grupo_id']);

        if (Grupo::columnaEstadoDisponible()) {
            $query->where(static function ($q): void {
                $q->whereNull('grupos.estado')
                    ->orWhere('grupos.estado', '!=', Grupo::ESTADO_CERRADO);
            });
        }

        $soportaPeriodoGrupo = Grupo::columnaPeriodoDisponible();
        $periodoTarifaId = $this->resolverPeriodoIdDeTarifa($tarifa);

        if ($soportaPeriodoGrupo && $periodoTarifaId !== null) {
            $query->where(static function ($q) use ($periodoTarifaId): void {
                $q->where('grupos.periodo_id', $periodoTarifaId)
                    ->orWhereNull('grupos.periodo_id');
            });
        }

        if ($tarifa->alcance === TarifaCobro::ALCANCE_GRUPO_ESPECIFICO) {
            if ($tarifa->grupo_id === null) {
                return [];
            }

            $query->where('grupos.id', (int) $tarifa->grupo_id);
        } elseif ($tarifa->alcance === TarifaCobro::ALCANCE_PROGRAMA) {
            if (! ProgramaService::columnaProgramaEnGruposDisponible() || ! ProgramaService::columnaProgramaEnTarifasDisponible() || $tarifa->programa_id === null) {
                return [];
            }

            $query->where('grupos.programa_id', (int) $tarifa->programa_id);
        }

        $destinatarios = [];

        foreach ($query->get() as $fila) {
            $estId = (int) $fila->estudiante_id;

            if (! isset($destinatarios[$estId])) {
                $destinatarios[$estId] = (int) $fila->grupo_id;
            }
        }

        if (
            $tarifa->alcance === TarifaCobro::ALCANCE_PROGRAMA
            && $tarifa->programa_id !== null
            && ProgramaService::tablaProgramaEstudiantesDisponible()
        ) {
            $inscritosPrograma = ProgramaEstudiante::query()
                ->where('docente_id', $docenteId)
                ->where('programa_id', (int) $tarifa->programa_id)
                ->pluck('estudiante_id');

            foreach ($inscritosPrograma as $estIdRaw) {
                $estId = (int) $estIdRaw;
                if (! array_key_exists($estId, $destinatarios)) {
                    $destinatarios[$estId] = null;
                }
            }
        }

        // Evitar asignar Contado/Mensualidad genérica (sin programa) a estudiantes con Programa de pago en ese mismo ciclo
        if (
            $destinatarios !== []
            && $tarifa->alcance === TarifaCobro::ALCANCE_TODOS_GRUPOS
            && in_array($tarifa->tipo, [TarifaCobro::TIPO_PAGO_CONTADO, TarifaCobro::TIPO_MENSUALIDAD], true)
            && ProgramaService::columnaProgramaEnTarifasDisponible()
            && ProgramaService::tablaProgramaEstudiantesDisponible()
        ) {
            $progRaw = $tarifa->getAttribute('programa_id');
            $esGenerica = $progRaw === null || (int) $progRaw <= 0;

            if ($esGenerica && $tarifa->tipo === TarifaCobro::TIPO_MENSUALIDAD && self::columnaTarifaOrigenDisponible() && $tarifa->tarifa_origen_id !== null) {
                $tarifa->loadMissing('tarifaOrigen');
                $origProg = $tarifa->tarifaOrigen?->getAttribute('programa_id');
                if ($origProg !== null && (int) $origProg > 0) {
                    $esGenerica = false;
                }
            }

            if ($esGenerica) {
                $conProgramaQuery = ProgramaEstudiante::query()
                    ->where('docente_id', $docenteId)
                    ->whereIn('estudiante_id', array_keys($destinatarios))
                    ->whereHas('programa', static fn ($q) => $q->where('valor_cop', '>', 0));

                if ($periodoTarifaId !== null) {
                    $conProgramaQuery->where(static function ($q) use ($periodoTarifaId): void {
                        $q->whereNull('periodo_id')->orWhere('periodo_id', $periodoTarifaId);
                    });
                }

                foreach ($conProgramaQuery->pluck('estudiante_id') as $estConProgId) {
                    unset($destinatarios[(int) $estConProgId]);
                }
            }
        }

        return $destinatarios;
    }

    /**
     * @return array<int, array{
     *     numero: int,
     *     total: int,
     *     etiqueta: string,
     *     valor: int,
     *     fecha_vencimiento: string|null
     * }>
     */
    public function procesarRecordatoriosAutomaticosDocente(Docente $docente): int
    {
        if (! self::tablaNotificacionesDisponible()) {
            return 0;
        }

        $docenteId = (int) $docente->id;
        $hoy = Carbon::now(self::ZONA_HORARIA)->startOfDay();
        $limiteAviso = $hoy->copy()->addDays(3);

        $cobrosRecordatorioWith = ['tarifa'];
        if (self::columnaTarifaOrigenDisponible()) {
            $cobrosRecordatorioWith[] = 'tarifa.tarifaOrigen';
        }
        if (self::columnasPeriodoYAlertaMesSiguienteDisponibles() && PeriodoService::tablaDisponible()) {
            $cobrosRecordatorioWith[] = 'tarifa.periodo';
            if (self::columnaTarifaOrigenDisponible()) {
                $cobrosRecordatorioWith[] = 'tarifa.tarifaOrigen.periodo';
            }
        }

        $cobros = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('saldo', '>', 0)
            ->whereNotNull('fecha_vencimiento')
            ->whereHas('tarifa', static function ($query): void {
                $query->where('activa', true)
                    ->where('recordatorio_automatico', true)
                    ->where('tipo', TarifaCobro::TIPO_MENSUALIDAD);
            })
            ->with($cobrosRecordatorioWith)
            ->get();

        $creados = 0;
        $soportaPeriodoYAlerta = self::columnasPeriodoYAlertaMesSiguienteDisponibles();

        foreach ($cobros as $cobro) {
            $tarifa = $cobro->tarifa;

            if (! $tarifa) {
                continue;
            }

            $fechaInicio = $this->resolverFechaInicioPagosTarifa($tarifa);
            $iniciarMesSiguiente = $soportaPeriodoYAlerta
                ? (bool) ($tarifa->getAttribute('iniciar_alertas_mes_siguiente') ?? true)
                : false;

            if ($iniciarMesSiguiente && $fechaInicio !== null) {
                $primerMesAlertas = $fechaInicio->copy()->startOfMonth()->addMonthNoOverflow();

                if ($hoy->lt($primerMesAlertas->copy()->subDays(3))) {
                    continue;
                }
            } elseif ($fechaInicio !== null && $hoy->lt($fechaInicio)) {
                continue;
            }

            $fechaVenc = Carbon::parse($cobro->fecha_vencimiento->toDateString(), self::ZONA_HORARIA)->startOfDay();

            if ($fechaVenc->gt($limiteAviso) || $fechaVenc->lt($hoy)) {
                continue;
            }

            $yaExiste = CobroNotificacion::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', (int) $cobro->estudiante_id)
                ->where('tarifa_cobro_id', (int) $cobro->tarifa_cobro_id)
                ->where('tipo', CobroNotificacion::TIPO_RECORDATORIO_MORA)
                ->whereDate('created_at', '>=', $fechaVenc->copy()->subDays(5)->toDateString())
                ->exists();

            if ($yaExiste) {
                continue;
            }

            CobroNotificacion::query()->create([
                'docente_id' => $docenteId,
                'estudiante_id' => (int) $cobro->estudiante_id,
                'tipo' => CobroNotificacion::TIPO_RECORDATORIO_MORA,
                'titulo' => 'Próximo pago: '.$cobro->etiqueta_concepto,
                'mensaje' => 'Tu mensualidad de '.CobrosPresentacion::formatearCop((int) $cobro->saldo, true)
                    .' vence el '.$fechaVenc->format('d/m/Y').'.',
                'tarifa_cobro_id' => (int) $cobro->tarifa_cobro_id,
                'descuento_cobro_id' => $cobro->descuento_cobro_id !== null ? (int) $cobro->descuento_cobro_id : null,
            ]);

            self::invalidarCacheNotificacionesEstudiante((int) $cobro->estudiante_id);
            $creados++;
        }

        return $creados;
    }

    private function resolverFechaInicioPagosTarifa(?TarifaCobro $tarifa): ?Carbon
    {
        if (! $tarifa) {
            return null;
        }

        $fecha = null;

        if (self::columnaFechaInicioPagosDisponible()) {
            $fecha = $tarifa->fecha_inicio_pagos;

            if ($fecha === null && $tarifa->tipo === TarifaCobro::TIPO_MENSUALIDAD && $tarifa->tarifa_origen_id !== null) {
                $fecha = $tarifa->tarifaOrigen?->fecha_inicio_pagos;
            }
        }

        if (
            $fecha === null
            && $tarifa->tipo === TarifaCobro::TIPO_MENSUALIDAD
            && self::columnasPeriodoYAlertaMesSiguienteDisponibles()
            && PeriodoService::tablaDisponible()
        ) {
            if ($tarifa->getAttribute('periodo_id') !== null) {
                $fecha = $tarifa->periodo?->clases_inicio;
            }

            if (
                $fecha === null
                && self::columnaTarifaOrigenDisponible()
                && $tarifa->tarifa_origen_id !== null
                && $tarifa->tarifaOrigen?->getAttribute('periodo_id') !== null
            ) {
                $fecha = $tarifa->tarifaOrigen?->periodo?->clases_inicio;
            }
        }

        return $fecha ? Carbon::parse($fecha->toDateString(), self::ZONA_HORARIA)->startOfDay() : null;
    }

    private function construirPlanCuotas(TarifaCobro $tarifa, ConfiguracionCobro $config, Carbon $hoy): array
    {
        $fechaInicioPagos = $this->resolverFechaInicioPagosTarifa($tarifa);

        if ($tarifa->tipo === TarifaCobro::TIPO_MENSUALIDAD) {
            $dia = max(1, min(28, (int) ($tarifa->dia_limite_pago ?: $config->dia_cobro_mensual ?: 1)));
            $totalCuotas = max(1, (int) ($tarifa->numero_cuotas ?? 1));
            $iniciarMesSiguiente = self::columnasPeriodoYAlertaMesSiguienteDisponibles()
                ? (bool) ($tarifa->getAttribute('iniciar_alertas_mes_siguiente') ?? true)
                : false;

            $baseMes = $fechaInicioPagos ? $fechaInicioPagos->copy() : $hoy->copy();

            if ($fechaInicioPagos !== null && $iniciarMesSiguiente) {
                $baseMes = $fechaInicioPagos->copy()->startOfMonth()->addMonthNoOverflow();
            } else {
                $primerVenc = $baseMes->copy()->day(min($dia, $baseMes->daysInMonth));

                if ($fechaInicioPagos !== null && $primerVenc->lt($fechaInicioPagos)) {
                    $baseMes->addMonthNoOverflow();
                }
            }

            if ($totalCuotas === 1) {
                $fechaVencimiento = $baseMes->copy()->day(min($dia, $baseMes->daysInMonth))->toDateString();
                $mesCorto = rtrim(ucfirst(mb_strtolower($baseMes->copy()->locale('es')->translatedFormat('M'))), '.');

                return [[
                    'numero' => 1,
                    'total' => 1,
                    'etiqueta' => (string) $tarifa->nombre.' ('.$mesCorto.')',
                    'valor' => (int) $tarifa->valor,
                    'fecha_vencimiento' => $fechaVencimiento,
                ]];
            }

            $cuotas = [];
            $valorOrigen = ($tarifa->tarifa_origen_id !== null && self::columnaTarifaOrigenDisponible())
                ? (int) ($tarifa->tarifaOrigen?->valor ?? 0)
                : 0;
            $cuotaBaseOrigen = $valorOrigen > 0 ? intdiv($valorOrigen, $totalCuotas) : 0;

            for ($i = 1; $i <= $totalCuotas; $i++) {
                $fechaMes = $baseMes->copy()->addMonthsNoOverflow($i - 1);
                $fechaVencimiento = $fechaMes->copy()->day(min($dia, $fechaMes->daysInMonth))->toDateString();
                $mesCorto = rtrim(ucfirst(mb_strtolower($fechaMes->copy()->locale('es')->translatedFormat('M'))), '.');
                $valorCuotaMes = $valorOrigen > 0
                    ? ($i === $totalCuotas
                        ? max(1, $valorOrigen - ($cuotaBaseOrigen * ($totalCuotas - 1)))
                        : max(1, $cuotaBaseOrigen))
                    : (int) $tarifa->valor;

                $cuotas[] = [
                    'numero' => $i,
                    'total' => $totalCuotas,
                    'etiqueta' => (string) $tarifa->nombre.' — Cuota '.$i.'/'.$totalCuotas.' ('.$mesCorto.')',
                    'valor' => $valorCuotaMes,
                    'fecha_vencimiento' => $fechaVencimiento,
                ];
            }

            return $cuotas;
        }

        if ($tarifa->pago_a_cuotas) {
            $totalCuotas = max(1, (int) ($tarifa->numero_cuotas ?? 1));
            $valorTotal = (int) $tarifa->valor;
            $autoMonto = (int) round($valorTotal / $totalCuotas);
            $montoBase = ($tarifa->monto_cuota !== null && (int) $tarifa->monto_cuota > 0)
                ? (int) $tarifa->monto_cuota
                : $autoMonto;
            $esAutoCalculado = ($montoBase === $autoMonto);
            $baseFecha = $fechaInicioPagos
                ? $fechaInicioPagos->copy()
                : ($tarifa->fecha_limite
                    ? Carbon::parse($tarifa->fecha_limite->toDateString(), self::ZONA_HORARIA)->startOfDay()
                    : $hoy->copy());

            $cuotas = [];

            for ($i = 1; $i <= $totalCuotas; $i++) {
                $valorCuota = ($esAutoCalculado && $i === $totalCuotas)
                    ? max(1, $valorTotal - ($montoBase * ($totalCuotas - 1)))
                    : $montoBase;

                $fechaCuota = match ($tarifa->frecuencia_cobro) {
                    TarifaCobro::FRECUENCIA_SEMANAL => $baseFecha->copy()->addDays(7 * ($i - 1)),
                    TarifaCobro::FRECUENCIA_QUINCENAL => $baseFecha->copy()->addDays(15 * ($i - 1)),
                    default => $baseFecha->copy()->addMonthsNoOverflow($i - 1),
                };

                $cuotas[] = [
                    'numero' => $i,
                    'total' => $totalCuotas,
                    'etiqueta' => (string) $tarifa->nombre.' — Cuota '.$i.'/'.$totalCuotas,
                    'valor' => $valorCuota,
                    'fecha_vencimiento' => $fechaCuota->toDateString(),
                ];
            }

            return $cuotas;
        }

        return [[
            'numero' => 1,
            'total' => 1,
            'etiqueta' => (string) $tarifa->nombre,
            'valor' => (int) $tarifa->valor,
            'fecha_vencimiento' => $tarifa->fecha_limite?->toDateString(),
        ]];
    }

    private function recalcularEstadosMoraDocente(int $docenteId, int $diasGracia): void
    {
        $hoy = Carbon::now(self::ZONA_HORARIA)->startOfDay();

        /** @var Collection<int, CobroEstudiante> $cobros */
        $cobros = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('saldo', '>', 0)
            ->with(self::columnaTarifaOrigenDisponible() ? ['tarifa.tarifaOrigen'] : ['tarifa'])
            ->get();

        foreach ($cobros as $cobro) {
            $fechaVenc = $cobro->fecha_vencimiento
                ? Carbon::parse($cobro->fecha_vencimiento->toDateString(), self::ZONA_HORARIA)->startOfDay()
                : null;
            $fechaInicio = $this->resolverFechaInicioPagosTarifa($cobro->tarifa);
            $nuevoEstado = $this->resolverEstadoCobro(
                (int) $cobro->saldo,
                (int) $cobro->pagado,
                $fechaVenc,
                max(0, $diasGracia),
                $hoy,
                $fechaInicio
            );

            if ($cobro->estado !== $nuevoEstado) {
                $cobro->estado = $nuevoEstado;
                $cobro->save();
            }
        }
    }

    private function resolverEstadoCobro(
        int $saldo,
        int $pagado,
        ?Carbon $fechaVencimiento,
        int $diasGracia,
        Carbon $hoy,
        ?Carbon $fechaInicioPagos = null
    ): string {
        if ($saldo <= 0) {
            return CobroEstudiante::ESTADO_AL_DIA;
        }

        if ($pagado > 0) {
            if ($fechaVencimiento !== null && $fechaVencimiento->copy()->addDays($diasGracia)->lt($hoy)) {
                return CobroEstudiante::ESTADO_EN_MORA;
            }

            return CobroEstudiante::ESTADO_ABONO;
        }

        if ($fechaInicioPagos !== null && $hoy->lt($fechaInicioPagos)) {
            return CobroEstudiante::ESTADO_EN_ESPERA;
        }

        if ($fechaVencimiento !== null && $fechaVencimiento->copy()->addDays($diasGracia)->lt($hoy)) {
            return CobroEstudiante::ESTADO_EN_MORA;
        }

        return CobroEstudiante::ESTADO_PENDIENTE;
    }

    /**
     * @return array<int, int>
     */
    private function obtenerGrupoIdsEstudianteDocente(int $docenteId, int $estudianteId): array
    {
        return DB::table('grupo_estudiante')
            ->join('grupos', 'grupos.id', '=', 'grupo_estudiante.grupo_id')
            ->where('grupos.docente_id', $docenteId)
            ->where('grupo_estudiante.estudiante_id', $estudianteId)
            ->orderBy('grupos.id')
            ->pluck('grupo_estudiante.grupo_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private function estudianteInscritoEnProgramaDocente(int $docenteId, int $estudianteId): bool
    {
        if (! ProgramaService::tablaProgramaEstudiantesDisponible()) {
            return false;
        }

        return ProgramaEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->exists();
    }

    /**
     * @return Collection<int, ProgramaEstudiante>
     */
    private function cargarInscripcionesProgramasDocente(int $docenteId, ?int $estudianteId = null): Collection
    {
        if (! ProgramaService::tablaProgramaEstudiantesDisponible()) {
            return collect();
        }

        return ProgramaEstudiante::query()
            ->where('docente_id', $docenteId)
            ->when($estudianteId !== null, static fn ($q) => $q->where('estudiante_id', $estudianteId))
            ->with(['programa.periodo', 'estudiante.user'])
            ->orderByDesc('matriculado_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  Collection<int, CobroEstudiante>  $cobros
     * @param  array<int, bool>  $financiarPorEstudiante
     * @return array<int, true>
     */
    public function obtenerIdsCobrosExcluidosPorPlanDependiente(Collection $cobros, array $financiarPorEstudiante = []): array
    {
        return $this->calcularIdsCobrosExcluidosPorPlanDependiente($cobros, $financiarPorEstudiante);
    }

    /**
     * Filtra cobros contables evitando duplicar Contado + Mensualidades dependientes
     * y evitando sumar tarifas genéricas cuando el estudiante tiene tarifa de Programa.
     *
     * @param  Collection<int, CobroEstudiante>  $cobros
     * @param  array<int, bool>  $financiarPorEstudiante
     * @param  array<int, int|null>  $programaPorEstudiante
     * @return array{contables: Collection<int, CobroEstudiante>, excluidos_ids: array<int, true>}
     */
    public function filtrarCobrosContablesPorEstudiante(
        Collection $cobros,
        array $financiarPorEstudiante = [],
        array $programaPorEstudiante = []
    ): array {
        if ($cobros->isEmpty()) {
            return [
                'contables' => $cobros,
                'excluidos_ids' => [],
            ];
        }

        $excluidos = $this->calcularIdsCobrosExcluidosPorPlanDependiente($cobros, $financiarPorEstudiante);
        $soportaProgramaTarifa = ProgramaService::columnaProgramaEnTarifasDisponible();
        $soportaOrigen = self::columnaTarifaOrigenDisponible();

        if ($soportaProgramaTarifa) {
            $porEstudiante = $cobros->groupBy(static fn (CobroEstudiante $c): int => (int) $c->estudiante_id);

            foreach ($porEstudiante as $estId => $cobrosEst) {
                $estIdInt = (int) $estId;
                $programasActivosEst = [];

                $progParam = $programaPorEstudiante[$estIdInt] ?? null;
                if (is_numeric($progParam) && (int) $progParam > 0) {
                    $programasActivosEst[(int) $progParam] = true;
                }

                $tieneTarifaPrograma = false;
                foreach ($cobrosEst as $cobro) {
                    $tarifa = $cobro->tarifa;
                    if (! $tarifa instanceof TarifaCobro) {
                        continue;
                    }

                    $tProgId = $tarifa->getAttribute('programa_id');
                    if (
                        $tarifa->alcance === TarifaCobro::ALCANCE_PROGRAMA
                        && $tProgId !== null
                        && (int) $tProgId > 0
                    ) {
                        $tieneTarifaPrograma = true;
                        if ($programasActivosEst === [] || isset($programasActivosEst[(int) $tProgId])) {
                            $programasActivosEst[(int) $tProgId] = true;
                        }
                    }
                }

                if (! $tieneTarifaPrograma || $programasActivosEst === []) {
                    continue;
                }

                foreach ($cobrosEst as $cobro) {
                    if ((int) $cobro->pagado > 0) {
                        continue;
                    }

                    $tarifa = $cobro->tarifa;
                    if (! $tarifa instanceof TarifaCobro) {
                        continue;
                    }

                    $tipo = (string) $tarifa->tipo;
                    $alcance = (string) $tarifa->alcance;
                    $tProgRaw = $tarifa->getAttribute('programa_id');
                    $tProgId = $tProgRaw !== null ? (int) $tProgRaw : null;

                    if ($tProgId !== null && $tProgId > 0 && ! isset($programasActivosEst[$tProgId])) {
                        if (in_array($tipo, [TarifaCobro::TIPO_PAGO_CONTADO, TarifaCobro::TIPO_MENSUALIDAD], true)) {
                            $excluidos[(int) $cobro->id] = true;
                        }

                        continue;
                    }

                    $esGenerico = ($tProgId === null || $tProgId <= 0)
                        && $alcance !== TarifaCobro::ALCANCE_PROGRAMA;

                    if (! $esGenerico) {
                        continue;
                    }

                    if ($tipo === TarifaCobro::TIPO_PAGO_CONTADO) {
                        $excluidos[(int) $cobro->id] = true;

                        continue;
                    }

                    if ($tipo === TarifaCobro::TIPO_MENSUALIDAD) {
                        $origenProgId = null;
                        if ($soportaOrigen && $tarifa->tarifa_origen_id !== null) {
                            $tarifa->loadMissing('tarifaOrigen');
                            $rawOrigenProg = $tarifa->tarifaOrigen?->getAttribute('programa_id');
                            $origenProgId = $rawOrigenProg !== null ? (int) $rawOrigenProg : null;
                        }

                        if ($origenProgId === null || ! isset($programasActivosEst[$origenProgId])) {
                            $excluidos[(int) $cobro->id] = true;
                        }
                    }
                }
            }
        }

        $contables = $cobros
            ->reject(static fn (CobroEstudiante $c): bool => isset($excluidos[(int) $c->id]))
            ->values();

        return [
            'contables' => $contables,
            'excluidos_ids' => $excluidos,
        ];
    }

    /**
     * Asigna manualmente una tarifa/concepto activo directamente a un estudiante específico.
     *
     * @throws ValidationException
     */
    public function asignarCobroAEstudiante(Docente $docente, int $estudianteId, int $tarifaId): int
    {
        $config = $this->obtenerConfiguracion($docente);
        $docenteId = (int) $docente->id;

        if (! $config->modulo_activo) {
            throw ValidationException::withMessages([
                'cobroAsignar' => 'Activa el módulo Cobros y Pagos antes de asignar cobros.',
            ]);
        }

        $tarifa = TarifaCobro::query()
            ->where('docente_id', $docenteId)
            ->where('activa', true)
            ->find($tarifaId);

        if (! $tarifa instanceof TarifaCobro) {
            throw ValidationException::withMessages([
                'cobroAsignar' => 'La tarifa o concepto seleccionado no existe o no está activo.',
            ]);
        }

        if (! app(EstudiantesDirectorioService::class)->estudiantePerteneceADocente($docenteId, $estudianteId)) {
            throw ValidationException::withMessages([
                'cobroAsignar' => 'El estudiante seleccionado no pertenece a tu directorio.',
            ]);
        }

        $hoy = Carbon::now(self::ZONA_HORARIA)->startOfDay();
        $diasGracia = max(0, (int) $config->dias_gracia_mora);
        $fechaInicioPagos = $this->resolverFechaInicioPagosTarifa($tarifa);
        $cuotas = $this->construirPlanCuotas($tarifa, $config, $hoy);

        $grupoId = DB::table('grupo_estudiante')
            ->join('grupos', 'grupos.id', '=', 'grupo_estudiante.grupo_id')
            ->where('grupos.docente_id', $docenteId)
            ->where('grupo_estudiante.estudiante_id', $estudianteId)
            ->orderByDesc('grupos.id')
            ->value('grupo_estudiante.grupo_id');

        $creados = 0;

        foreach ($cuotas as $cuota) {
            $fechaVencimiento = $cuota['fecha_vencimiento'] !== null
                ? Carbon::parse($cuota['fecha_vencimiento'], self::ZONA_HORARIA)->startOfDay()
                : null;

            $estadoInicial = $this->resolverEstadoCobro(
                $cuota['valor'],
                0,
                $fechaVencimiento,
                $diasGracia,
                $hoy,
                $fechaInicioPagos
            );

            $cobro = CobroEstudiante::query()->firstOrCreate(
                [
                    'tarifa_cobro_id' => (int) $tarifa->id,
                    'estudiante_id' => $estudianteId,
                    'numero_cuota' => (int) $cuota['numero'],
                ],
                [
                    'docente_id' => $docenteId,
                    'grupo_id' => $grupoId !== null ? (int) $grupoId : null,
                    'total_cuotas' => (int) $cuota['total'],
                    'etiqueta_concepto' => (string) $cuota['etiqueta'],
                    'valor_original' => (int) $cuota['valor'],
                    'descuento_cobro_id' => null,
                    'descuento_aplicado' => 0,
                    'valor_neto' => (int) $cuota['valor'],
                    'pagado' => 0,
                    'saldo' => (int) $cuota['valor'],
                    'fecha_vencimiento' => $cuota['fecha_vencimiento'],
                    'estado' => $estadoInicial,
                ]
            );

            if ($cobro->wasRecentlyCreated) {
                $creados++;
            }
        }

        self::invalidarCacheMoraDocente($docenteId);

        return $creados;
    }

    /**
     * @param  Collection<int, CobroEstudiante>  $cobros
     * @param  array<int, bool>  $financiarPorEstudiante
     * @return array<int, true>
     */
    private function calcularIdsCobrosExcluidosPorPlanDependiente(Collection $cobros, array $financiarPorEstudiante = []): array
    {
        if (! self::columnaTarifaOrigenDisponible() || $cobros->isEmpty()) {
            return [];
        }

        $excluidos = [];
        $porEstudiante = $cobros->groupBy(static fn (CobroEstudiante $c): int => (int) $c->estudiante_id);

        foreach ($porEstudiante as $estId => $cobrosEst) {
            $financiarEst = (bool) ($financiarPorEstudiante[(int) $estId] ?? false);
            $porTarifa = $cobrosEst->groupBy(static fn (CobroEstudiante $c): int => (int) $c->tarifa_cobro_id);
            $mensualidadesPorOrigen = [];

            foreach ($cobrosEst as $cobro) {
                $tarifa = $cobro->tarifa;
                $origenId = (int) ($tarifa?->tarifa_origen_id ?? 0);

                if ($tarifa?->tipo === TarifaCobro::TIPO_MENSUALIDAD && $origenId > 0) {
                    $mensualidadesPorOrigen[$origenId][] = $cobro;
                }
            }

            foreach ($mensualidadesPorOrigen as $origenId => $cobrosHijos) {
                $cobrosOrigen = $porTarifa->get($origenId);

                if ($cobrosOrigen === null || $cobrosOrigen->isEmpty()) {
                    continue;
                }

                $origenTienePagos = $cobrosOrigen->contains(
                    static fn (CobroEstudiante $c): bool => (int) $c->pagado > 0
                );
                $hijosTienenMovimiento = collect($cobrosHijos)->contains(
                    static fn (CobroEstudiante $c): bool => (int) $c->pagado > 0
                        || (int) ($c->getAttribute('cuota_matricula_incluida') ?? 0) > 0
                );

                if ($origenTienePagos) {
                    foreach ($cobrosHijos as $hijo) {
                        if ((int) $hijo->pagado === 0) {
                            $excluidos[(int) $hijo->id] = true;
                        }
                    }
                } elseif ($financiarEst || $hijosTienenMovimiento) {
                    foreach ($cobrosOrigen as $origen) {
                        if ((int) $origen->pagado === 0) {
                            $excluidos[(int) $origen->id] = true;
                        }
                    }
                } else {
                    foreach ($cobrosHijos as $hijo) {
                        if ((int) $hijo->pagado === 0) {
                            $excluidos[(int) $hijo->id] = true;
                        }
                    }
                }
            }
        }

        return $excluidos;
    }

    /**
     * @param  array<int, array<string, mixed>>  $descuentoVigentePorTarifa
     * @return array<string, mixed>
     */
    private function formatearTarifaArray(
        TarifaCobro $tarifa,
        array $descuentoVigentePorTarifa = [],
        ?bool $soportaTarifaOrigen = null,
        ?bool $soportaFechaInicio = null,
        ?bool $soportaPeriodo = null
    ): array {
        $soportaTarifaOrigen ??= self::columnaTarifaOrigenDisponible();
        $soportaFechaInicio ??= self::columnaFechaInicioPagosDisponible();
        $soportaPeriodo ??= self::columnasPeriodoYAlertaMesSiguienteDisponibles();
        $soportaPrograma = ProgramaService::columnaProgramaEnTarifasDisponible() && ProgramaService::tablaDisponible();

        $tarifaOrigen = $soportaTarifaOrigen ? $tarifa->tarifaOrigen : null;
        $fechaInicioResuelta = $soportaFechaInicio
            ? ($tarifa->fecha_inicio_pagos ?? $tarifaOrigen?->fecha_inicio_pagos)
            : null;
        $programaTarifa = ($soportaPrograma && $tarifa->relationLoaded('programa')) ? $tarifa->programa : null;

        $arr = [
            'id' => (int) $tarifa->id,
            'tipo' => (string) $tarifa->tipo,
            'tipo_etiqueta' => CobrosPresentacion::etiquetaTipoTarifa((string) $tarifa->tipo),
            'nombre' => (string) $tarifa->nombre,
            'valor' => (int) $tarifa->valor,
            'valor_formateado' => CobrosPresentacion::formatearCop((int) $tarifa->valor),
            'alcance' => (string) $tarifa->alcance,
            'alcance_etiqueta' => CobrosPresentacion::etiquetaAlcanceTarifa((string) $tarifa->alcance),
            'grupo_id' => $tarifa->grupo_id !== null ? (int) $tarifa->grupo_id : null,
            'grupo_nombre' => $tarifa->grupo ? $this->formatearNombreGrupo($tarifa->grupo) : null,
            'programa_id' => $soportaPrograma
                ? ($tarifa->getAttribute('programa_id') !== null ? (int) $tarifa->getAttribute('programa_id') : null)
                : null,
            'programa_nombre' => $programaTarifa ? (string) $programaTarifa->nombre : null,
            'periodo_id' => $soportaPeriodo
                ? ($tarifa->getAttribute('periodo_id') !== null ? (int) $tarifa->getAttribute('periodo_id') : null)
                : null,
            'periodo_etiqueta' => $this->resolverEtiquetaPeriodoTarifa($tarifa),
            'iniciar_alertas_mes_siguiente' => $soportaPeriodo
                ? (bool) ($tarifa->getAttribute('iniciar_alertas_mes_siguiente') ?? true)
                : false,
            'tarifa_origen_id' => $soportaTarifaOrigen && $tarifa->tarifa_origen_id !== null
                ? (int) $tarifa->tarifa_origen_id
                : null,
            'tarifa_origen_nombre' => $tarifaOrigen ? (string) $tarifaOrigen->nombre : null,
            'tarifa_origen_valor' => $tarifaOrigen ? (int) $tarifaOrigen->valor : null,
            'fecha_inicio_pagos' => $fechaInicioResuelta?->toDateString(),
            'fecha_limite' => $tarifa->fecha_limite?->toDateString(),
            'dia_limite_pago' => $tarifa->dia_limite_pago !== null ? (int) $tarifa->dia_limite_pago : null,
            'pago_a_cuotas' => (bool) $tarifa->pago_a_cuotas,
            'frecuencia_cobro' => $tarifa->frecuencia_cobro,
            'frecuencia_etiqueta' => CobrosPresentacion::etiquetaFrecuencia($tarifa->frecuencia_cobro),
            'numero_cuotas' => $tarifa->numero_cuotas !== null ? (int) $tarifa->numero_cuotas : null,
            'monto_cuota' => $tarifa->monto_cuota !== null ? (int) $tarifa->monto_cuota : null,
            'permitir_abonos' => (bool) $tarifa->permitir_abonos,
            'abono_minimo' => $tarifa->abono_minimo !== null ? (int) $tarifa->abono_minimo : null,
            'exigir_matricula_pagada' => (bool) $tarifa->exigir_matricula_pagada,
            'recordatorio_automatico' => (bool) $tarifa->recordatorio_automatico,
            'requerir_paz_salvo' => (bool) $tarifa->requerir_paz_salvo,
            'descripcion' => $tarifa->descripcion,
            'activa' => (bool) $tarifa->activa,
            'descuento_vigente' => $descuentoVigentePorTarifa[(int) $tarifa->id] ?? null,
        ];
        $arr['subtitulo'] = CobrosPresentacion::subtituloTarifa($arr);

        return $arr;
    }

    private function resolverEtiquetaPeriodoTarifa(?TarifaCobro $tarifa): ?string
    {
        if (! $tarifa || ! self::columnasPeriodoYAlertaMesSiguienteDisponibles() || ! PeriodoService::tablaDisponible()) {
            return null;
        }

        $periodo = null;

        if ($tarifa->getAttribute('periodo_id') !== null) {
            $periodo = $tarifa->periodo;
        }

        if (
            $periodo === null
            && $tarifa->tipo === TarifaCobro::TIPO_MENSUALIDAD
            && self::columnaTarifaOrigenDisponible()
            && $tarifa->tarifa_origen_id !== null
            && $tarifa->tarifaOrigen?->getAttribute('periodo_id') !== null
        ) {
            $periodo = $tarifa->tarifaOrigen->periodo;
        }

        return $periodo instanceof Periodo ? $periodo->etiquetaParaCobro() : null;
    }

    private function construirEtiquetaSelectorCobro(string $etiquetaBase, ?string $periodoEtiqueta): string
    {
        if ($periodoEtiqueta === null || trim($periodoEtiqueta) === '') {
            return $etiquetaBase;
        }

        $periodoEtiqueta = trim($periodoEtiqueta);

        if (str_contains(mb_strtolower($etiquetaBase, 'UTF-8'), mb_strtolower($periodoEtiqueta, 'UTF-8'))) {
            return $etiquetaBase;
        }

        return "{$etiquetaBase} - {$periodoEtiqueta}";
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearDescuentoArray(DescuentoCobro $descuento, Carbon $hoy): array
    {
        $estadoVigencia = $descuento->estadoVigencia($hoy);
        $soportaBecas = self::columnasBecasDisponibles();
        $esBeca = $soportaBecas && (bool) ($descuento->getAttribute('es_beca') ?? false);
        $estudianteId = $soportaBecas && $descuento->getAttribute('estudiante_id') !== null
            ? (int) $descuento->getAttribute('estudiante_id')
            : null;
        $estudianteNombre = ($esBeca && $estudianteId !== null)
            ? trim((string) ($descuento->estudiante?->user?->name ?? 'Estudiante'))
            : null;

        return [
            'id' => (int) $descuento->id,
            'tarifa_cobro_id' => $descuento->tarifa_cobro_id !== null ? (int) $descuento->tarifa_cobro_id : null,
            'tarifa_nombre' => $descuento->tarifa !== null
                ? (string) $descuento->tarifa->nombre
                : 'Sin concepto asignado',
            'es_beca' => $esBeca,
            'estudiante_id' => $estudianteId,
            'estudiante_nombre' => $estudianteNombre,
            'estudiante_codigo' => $estudianteId !== null ? $this->formatearCodigoEstudiante($estudianteId) : null,
            'nombre' => (string) $descuento->nombre,
            'tipo_valor' => (string) $descuento->tipo_valor,
            'valor' => (int) $descuento->valor,
            'valor_etiqueta' => $descuento->tipo_valor === DescuentoCobro::TIPO_PORCENTAJE
                ? (int) $descuento->valor.'%'
                : CobrosPresentacion::formatearCop((int) $descuento->valor),
            'fecha_inicio' => $descuento->fecha_inicio?->toDateString(),
            'fecha_fin' => $descuento->fecha_fin?->toDateString(),
            'enviar_alerta' => (bool) $descuento->enviar_alerta,
            'alerta_alcance' => $descuento->alerta_alcance,
            'alerta_grupo_ids' => $descuento->alerta_grupo_ids,
            'alerta_enviada_at' => $descuento->alerta_enviada_at
                ? $descuento->alerta_enviada_at->copy()->timezone(self::ZONA_HORARIA)->format('d/m/Y H:i')
                : null,
            'alerta_destinatarios_count' => (int) $descuento->alerta_destinatarios_count,
            'descripcion' => $descuento->descripcion,
            'activo' => (bool) $descuento->activo,
            'estado_vigencia' => $estadoVigencia,
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function normalizarDatosTarifa(array $datos): array
    {
        $camposNullable = [
            'grupo_id',
            'programa_id',
            'tarifa_origen_id',
            'periodo_id',
            'fecha_inicio_pagos',
            'fecha_limite',
            'dia_limite_pago',
            'frecuencia_cobro',
            'numero_cuotas',
            'monto_cuota',
            'abono_minimo',
            'descripcion',
        ];

        $resultado = [];
        $permitidos = array_merge($camposNullable, [
            'tipo',
            'nombre',
            'valor',
            'alcance',
            'iniciar_alertas_mes_siguiente',
            'pago_a_cuotas',
            'permitir_abonos',
            'exigir_matricula_pagada',
            'recordatorio_automatico',
            'requerir_paz_salvo',
            'activa',
        ]);

        foreach ($permitidos as $campo) {
            if (! array_key_exists($campo, $datos)) {
                continue;
            }

            $valor = $datos[$campo];

            if (in_array($campo, $camposNullable, true) && is_string($valor) && trim($valor) === '') {
                $valor = null;
            }

            $resultado[$campo] = $valor;
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function normalizarDatosDescuento(array $datos): array
    {
        $camposNullable = ['alerta_alcance', 'descripcion', 'estudiante_id'];
        $permitidos = [
            'tarifa_cobro_id',
            'es_beca',
            'estudiante_id',
            'nombre',
            'tipo_valor',
            'valor',
            'fecha_inicio',
            'fecha_fin',
            'enviar_alerta',
            'alerta_alcance',
            'alerta_grupo_ids',
            'descripcion',
            'activo',
        ];

        $resultado = [];

        foreach ($permitidos as $campo) {
            if (! array_key_exists($campo, $datos)) {
                continue;
            }

            $valor = $datos[$campo];

            if (in_array($campo, $camposNullable, true) && is_string($valor) && trim($valor) === '') {
                $valor = null;
            }

            $resultado[$campo] = $valor;
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function normalizarDatosPago(array $datos): array
    {
        $camposNullable = ['cobro_estudiante_id', 'tarifa_cobro_id', 'referencia', 'descuento_cobro_id', 'beca_cobro_id', 'programa_id', 'ciclo_cursando'];
        $permitidos = [
            'estudiante_id',
            'cobro_estudiante_id',
            'tarifa_cobro_id',
            'tipo_pago',
            'monto',
            'fecha_pago',
            'metodo_pago',
            'referencia',
            'aplicar_descuento',
            'descuento_cobro_id',
            'aplicar_beca',
            'beca_cobro_id',
            'programa_id',
            'ciclo_cursando',
            'distribuir_saldo_mensualidades',
            'enviar_recibo',
        ];

        $resultado = [];

        foreach ($permitidos as $campo) {
            if (! array_key_exists($campo, $datos)) {
                continue;
            }

            $valor = $datos[$campo];

            if (in_array($campo, $camposNullable, true) && is_string($valor) && trim($valor) === '') {
                $valor = null;
            }

            $resultado[$campo] = $valor;
        }

        return $resultado;
    }

    /**
     * @throws ValidationException
     */
    private function validarSoporte(UploadedFile $soporte): void
    {
        $extensiones = implode(',', PagoCobro::EXTENSIONES_PERMITIDAS);

        $validator = Validator::make(
            ['soporte' => $soporte],
            [
                'soporte' => [
                    'required',
                    'file',
                    'mimes:'.$extensiones,
                    'max:'.PagoCobro::MAX_TAMANO_KB,
                ],
            ],
            [
                'soporte.file' => 'El archivo de soporte no es válido.',
                'soporte.mimes' => 'Formato de soporte no permitido. Usa PDF, JPG, JPEG o PNG.',
                'soporte.max' => 'El archivo de soporte no puede superar los 5 MB.',
            ]
        );

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $extension = strtolower($soporte->getClientOriginalExtension());

        if (! in_array($extension, PagoCobro::EXTENSIONES_PERMITIDAS, true)) {
            throw ValidationException::withMessages([
                'soporte' => 'Formato de soporte no permitido. Usa PDF, JPG, JPEG o PNG.',
            ]);
        }

        $tamanoBytes = $soporte->getSize();

        if (is_int($tamanoBytes) && ($tamanoBytes / 1024) > PagoCobro::MAX_TAMANO_KB) {
            throw ValidationException::withMessages([
                'soporte' => 'El archivo de soporte no puede superar los 5 MB.',
            ]);
        }
    }

    private function generarNumeroRecibo(): string
    {
        $prefijo = 'REC-'.Carbon::now(self::ZONA_HORARIA)->format('Ym').'-';

        do {
            $numero = $prefijo.strtoupper(Str::random(6));
        } while (PagoCobro::query()->where('numero_recibo', $numero)->exists());

        return $numero;
    }

    private function formatearNombreGrupo(Grupo $grupo): string
    {
        $materia = (string) ($grupo->materia?->nombre ?? 'Materia');

        return "{$materia} — Semestre {$grupo->semestre} — {$grupo->anio}";
    }

    private function formatearCodigoEstudiante(int $estudianteId): string
    {
        return 'EST-'.str_pad((string) $estudianteId, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param  Collection<int, Grupo>  $grupos
     */
    private function formatearPeriodosGrupos(Collection $grupos): string
    {
        $periodos = [];

        foreach ($grupos as $grupo) {
            $clave = $grupo->anio.'-'.str_pad((string) $grupo->semestre, 2, '0', STR_PAD_LEFT);
            $periodos[$clave] = [
                'anio' => (int) $grupo->anio,
                'semestre' => (int) $grupo->semestre,
                'etiqueta' => 'Semestre '.$grupo->semestre.' · '.$grupo->anio,
            ];
        }

        $lista = array_values($periodos);
        usort($lista, static function (array $a, array $b): int {
            if ($a['anio'] !== $b['anio']) {
                return $b['anio'] <=> $a['anio'];
            }

            return $a['semestre'] <=> $b['semestre'];
        });

        return implode(', ', array_column($lista, 'etiqueta'));
    }

    private function cobroMatriculaCumpleIngreso(CobroEstudiante $cobro): bool
    {
        if ((int) $cobro->saldo === 0) {
            return true;
        }

        if ((int) $cobro->pagado <= 0) {
            return false;
        }

        if (! (bool) ($cobro->tarifa?->permitir_abonos ?? false)) {
            return false;
        }

        $abonoMinimo = (int) ($cobro->tarifa?->abono_minimo ?? 0);

        return (int) $cobro->pagado >= $abonoMinimo;
    }

    private function asegurarMensualidadesEstudiante(Docente $docente, int $estudianteId): void
    {
        $config = $this->obtenerConfiguracion($docente);

        if (! $config->modulo_activo) {
            return;
        }

        $docenteId = (int) $docente->id;
        $grupoIdsEstudiante = $this->obtenerGrupoIdsEstudianteDocente($docenteId, $estudianteId);

        if ($grupoIdsEstudiante === []) {
            return;
        }

        $tarifasMensualidad = TarifaCobro::query()
            ->where('docente_id', $docenteId)
            ->where('activa', true)
            ->where('tipo', TarifaCobro::TIPO_MENSUALIDAD)
            ->whereIn('alcance', [
                TarifaCobro::ALCANCE_TODOS_GRUPOS,
                TarifaCobro::ALCANCE_GRUPO_ESPECIFICO,
            ])
            ->get();

        if ($tarifasMensualidad->isEmpty()) {
            return;
        }

        $hoy = Carbon::now(self::ZONA_HORARIA)->startOfDay();
        $diasGracia = max(0, (int) $config->dias_gracia_mora);
        $soportaOrigen = self::columnaTarifaOrigenDisponible();
        $origenesPagadosIds = [];

        if ($soportaOrigen) {
            $origenIds = $tarifasMensualidad
                ->pluck('tarifa_origen_id')
                ->filter(static fn ($id): bool => $id !== null && (int) $id > 0)
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($origenIds !== []) {
                $origenesPagadosIds = CobroEstudiante::query()
                    ->where('docente_id', $docenteId)
                    ->where('estudiante_id', $estudianteId)
                    ->whereIn('tarifa_cobro_id', $origenIds)
                    ->where('pagado', '>', 0)
                    ->pluck('tarifa_cobro_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->flip()
                    ->all();
            }
        }

        foreach ($tarifasMensualidad as $tarifa) {
            if ($soportaOrigen && $tarifa->tarifa_origen_id !== null && isset($origenesPagadosIds[(int) $tarifa->tarifa_origen_id])) {
                continue;
            }

            $grupoDestino = null;

            if ($tarifa->alcance === TarifaCobro::ALCANCE_GRUPO_ESPECIFICO) {
                if ($tarifa->grupo_id === null || ! in_array((int) $tarifa->grupo_id, $grupoIdsEstudiante, true)) {
                    continue;
                }

                $grupoDestino = (int) $tarifa->grupo_id;
            } else {
                $grupoDestino = $grupoIdsEstudiante[0] ?? null;
            }

            $fechaInicioPagosTarifa = $this->resolverFechaInicioPagosTarifa($tarifa);
            $cuotas = $this->construirPlanCuotas($tarifa, $config, $hoy);

            foreach ($cuotas as $cuota) {
                $fechaVencimiento = $cuota['fecha_vencimiento'] !== null
                    ? Carbon::parse($cuota['fecha_vencimiento'], self::ZONA_HORARIA)->startOfDay()
                    : null;

                $estadoInicial = $this->resolverEstadoCobro(
                    $cuota['valor'],
                    0,
                    $fechaVencimiento,
                    $diasGracia,
                    $hoy,
                    $fechaInicioPagosTarifa
                );

                CobroEstudiante::query()->firstOrCreate(
                    [
                        'tarifa_cobro_id' => (int) $tarifa->id,
                        'estudiante_id' => $estudianteId,
                        'numero_cuota' => (int) $cuota['numero'],
                    ],
                    [
                        'docente_id' => $docenteId,
                        'grupo_id' => $grupoDestino,
                        'total_cuotas' => (int) $cuota['total'],
                        'etiqueta_concepto' => (string) $cuota['etiqueta'],
                        'valor_original' => (int) $cuota['valor'],
                        'descuento_cobro_id' => null,
                        'descuento_aplicado' => 0,
                        'valor_neto' => (int) $cuota['valor'],
                        'pagado' => 0,
                        'saldo' => (int) $cuota['valor'],
                        'fecha_vencimiento' => $cuota['fecha_vencimiento'],
                        'estado' => $estadoInicial,
                    ]
                );
            }
        }

        if (self::columnasDistribucionDisponibles()) {
            $this->aplicarDistribucionesPendientesEstudiante($docenteId, $estudianteId);
        }
    }

    private function aplicarDistribucionesPendientesEstudiante(int $docenteId, int $estudianteId): void
    {
        if (! self::columnasDistribucionDisponibles()) {
            return;
        }

        DB::transaction(function () use ($docenteId, $estudianteId): void {
            $this->aplicarDistribucionesPendientesEstudianteEnTransaccion($docenteId, $estudianteId);
        });
    }

    private function aplicarDistribucionesPendientesEstudianteEnTransaccion(int $docenteId, int $estudianteId): void
    {
        if (! self::columnasDistribucionDisponibles()) {
            return;
        }

        $matriculasConPendiente = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->where('distribuir_en_mensualidades', true)
            ->where(static function ($query): void {
                $query->where('saldo_matricula_pendiente_distribuir', '>', 0)
                    ->orWhere('saldo', '>', 0);
            })
            ->whereHas('tarifa', static function ($query): void {
                $query->where('tipo', TarifaCobro::TIPO_MATRICULA);
            })
            ->pluck('id')
            ->all();

        foreach ($matriculasConPendiente as $cobroMatriculaId) {
            $cobroMatricula = CobroEstudiante::query()
                ->where('id', (int) $cobroMatriculaId)
                ->where('docente_id', $docenteId)
                ->lockForUpdate()
                ->first();

            if (! $cobroMatricula) {
                continue;
            }

            $saldoPendiente = (int) $cobroMatricula->getAttribute('saldo_matricula_pendiente_distribuir');

            if ($saldoPendiente <= 0) {
                $saldoPendiente = max(0, (int) $cobroMatricula->saldo);
            }

            if ($saldoPendiente <= 0) {
                continue;
            }

            $this->distribuirSaldoEnMensualidadesPendientes(
                $docenteId,
                $estudianteId,
                $cobroMatricula,
                $saldoPendiente,
                true
            );
        }
    }

    /**
     * @throws ValidationException
     */
    private function distribuirSaldoEnMensualidadesPendientes(
        int $docenteId,
        int $estudianteId,
        CobroEstudiante $cobroMatricula,
        int $saldoRestante,
        bool $soportarDiferido,
        int &$cuotasActualizadas = 0
    ): bool {
        $cuotasActualizadas = 0;

        if ($saldoRestante <= 0) {
            return false;
        }

        $soportarColumnas = self::columnasDistribucionDisponibles();

        $mensualidadesPendientes = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->where('saldo', '>', 0)
            ->whereHas('tarifa', static function ($query): void {
                $query->where('tipo', TarifaCobro::TIPO_MENSUALIDAD);
            })
            ->with('tarifa')
            ->orderBy('fecha_vencimiento')
            ->orderBy('numero_cuota')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($mensualidadesPendientes->isEmpty()) {
            if ($soportarDiferido && $soportarColumnas) {
                $cobroMatricula->setAttribute('distribuir_en_mensualidades', true);
                $cobroMatricula->setAttribute('saldo_matricula_pendiente_distribuir', $saldoRestante);
                $cobroMatricula->save();

                return false;
            }

            throw ValidationException::withMessages([
                'distribuir_saldo_mensualidades' => 'El estudiante no tiene mensualidades pendientes para distribuir el saldo restante de la matrícula.',
            ]);
        }

        $cobroContado = $this->buscarCobroContadoParaDistribucion($docenteId, $estudianteId, $mensualidadesPendientes);
        $totalMatIncluidaContado = $saldoRestante;

        if ($cobroContado !== null) {
            $cobroContado->valor_original = (int) $cobroContado->valor_original + $saldoRestante;
            $cobroContado->valor_neto = (int) $cobroContado->valor_neto + $saldoRestante;
            $cobroContado->saldo = (int) $cobroContado->saldo + $saldoRestante;

            if ($soportarColumnas) {
                $totalMatIncluidaContado = (int) ($cobroContado->getAttribute('cuota_matricula_incluida') ?? 0) + $saldoRestante;
                $cobroContado->setAttribute('cuota_matricula_incluida', $totalMatIncluidaContado);
            }

            $cobroContado->save();
        }

        $cantidadMensualidades = $mensualidadesPendientes->count();
        $sufijoMensualidad = ' (+cuota matrícula)';

        $tarifaIdsMensualidades = $mensualidadesPendientes->pluck('tarifa_cobro_id')->unique();
        $puedeDividirDesdeContado = $cobroContado !== null
            && self::columnaTarifaOrigenDisponible()
            && $tarifaIdsMensualidades->count() === 1
            && $mensualidadesPendientes->every(
                static fn (CobroEstudiante $m): bool => (int) ($m->tarifa?->tarifa_origen_id ?? 0) === (int) $cobroContado->tarifa_cobro_id
                    && (int) $m->pagado === 0
                    && $m->descuento_cobro_id === null
            );

        if ($puedeDividirDesdeContado) {
            $totalContadoConMatricula = (int) $cobroContado->valor_neto;
            $nuevoValorCuotaBase = intdiv($totalContadoConMatricula, $cantidadMensualidades);
            $residuoTotal = $totalContadoConMatricula - ($nuevoValorCuotaBase * $cantidadMensualidades);
            $matCuotaBase = intdiv($totalMatIncluidaContado, $cantidadMensualidades);
            $matResiduo = $totalMatIncluidaContado - ($matCuotaBase * $cantidadMensualidades);

            foreach ($mensualidadesPendientes->values() as $indice => $mensualidad) {
                $esUltima = $indice === $cantidadMensualidades - 1;
                $valorCuota = $nuevoValorCuotaBase + ($esUltima ? $residuoTotal : 0);
                $matCuota = $matCuotaBase + ($esUltima ? $matResiduo : 0);

                $mensualidad->valor_original = $valorCuota;
                $mensualidad->valor_neto = $valorCuota;
                $mensualidad->saldo = $valorCuota;

                if ($soportarColumnas) {
                    $mensualidad->setAttribute('cuota_matricula_incluida', $matCuota);
                }

                $etiquetaActual = (string) $mensualidad->etiqueta_concepto;

                if (! str_contains($etiquetaActual, $sufijoMensualidad)) {
                    $mensualidad->etiqueta_concepto = $this->anexarSufijoEtiqueta($etiquetaActual, $sufijoMensualidad);
                }

                $mensualidad->save();
                $cuotasActualizadas++;
            }
        } else {
            $cuotaBase = intdiv($saldoRestante, $cantidadMensualidades);
            $residuo = $saldoRestante - ($cuotaBase * $cantidadMensualidades);

            foreach ($mensualidadesPendientes->values() as $indice => $mensualidad) {
                $adicional = $cuotaBase + ($indice === $cantidadMensualidades - 1 ? $residuo : 0);
                $mensualidad->valor_original = (int) $mensualidad->valor_original + $adicional;
                $mensualidad->valor_neto = (int) $mensualidad->valor_neto + $adicional;
                $mensualidad->saldo = (int) $mensualidad->saldo + $adicional;

                if ($soportarColumnas) {
                    $previa = (int) ($mensualidad->getAttribute('cuota_matricula_incluida') ?? 0);
                    $mensualidad->setAttribute('cuota_matricula_incluida', $previa + $adicional);
                }

                $etiquetaActual = (string) $mensualidad->etiqueta_concepto;

                if (! str_contains($etiquetaActual, $sufijoMensualidad)) {
                    $mensualidad->etiqueta_concepto = $this->anexarSufijoEtiqueta($etiquetaActual, $sufijoMensualidad);
                }

                $mensualidad->save();
                $cuotasActualizadas++;
            }
        }

        $cobroMatricula->valor_neto = (int) $cobroMatricula->pagado;
        $cobroMatricula->saldo = 0;
        $cobroMatricula->estado = CobroEstudiante::ESTADO_AL_DIA;

        if ($soportarColumnas) {
            $cobroMatricula->setAttribute('distribuir_en_mensualidades', true);
            $cobroMatricula->setAttribute('saldo_matricula_pendiente_distribuir', 0);
        }

        $sufijoMatricula = ' (saldo distribuido)';

        if (! str_contains((string) $cobroMatricula->etiqueta_concepto, $sufijoMatricula)) {
            $cobroMatricula->etiqueta_concepto = $this->anexarSufijoEtiqueta((string) $cobroMatricula->etiqueta_concepto, $sufijoMatricula);
        }

        $cobroMatricula->save();

        return true;
    }

    /**
     * @param  Collection<int, CobroEstudiante>  $mensualidadesPendientes
     */
    private function buscarCobroContadoParaDistribucion(
        int $docenteId,
        int $estudianteId,
        Collection $mensualidadesPendientes
    ): ?CobroEstudiante {
        if (self::columnaTarifaOrigenDisponible()) {
            $origenIds = $mensualidadesPendientes
                ->map(static fn (CobroEstudiante $m): int => (int) ($m->tarifa?->tarifa_origen_id ?? 0))
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->values()
                ->all();

            if ($origenIds !== []) {
                $cobroOrigen = CobroEstudiante::query()
                    ->where('docente_id', $docenteId)
                    ->where('estudiante_id', $estudianteId)
                    ->whereIn('tarifa_cobro_id', $origenIds)
                    ->where('pagado', 0)
                    ->where('saldo', '>', 0)
                    ->with('tarifa')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();

                if ($cobroOrigen !== null) {
                    return $cobroOrigen;
                }
            }
        }

        $candidatosContado = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->where('pagado', 0)
            ->where('saldo', '>', 0)
            ->whereHas('tarifa', static function ($query): void {
                $query->where('tipo', TarifaCobro::TIPO_PAGO_CONTADO);
            })
            ->with('tarifa')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        return $candidatosContado->first(
            static fn (CobroEstudiante $c): bool => ! self::esConceptoQueIncluyeMatricula(
                (string) ($c->tarifa?->tipo ?? ''),
                (string) ($c->tarifa?->nombre ?? '')
            )
        );
    }

    private function sincronizarContadoConMatriculaDistribuida(int $docenteId, ?int $estudianteId = null): void
    {
        if (! self::columnasDistribucionDisponibles()) {
            return;
        }

        $query = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('saldo', '>', 0)
            ->where('cuota_matricula_incluida', '>', 0)
            ->whereHas('tarifa', static function ($q): void {
                $q->where('tipo', TarifaCobro::TIPO_MENSUALIDAD);
            })
            ->with('tarifa');

        if ($estudianteId !== null) {
            $query->where('estudiante_id', $estudianteId);
        }

        $mensualidades = $query->get();

        if ($mensualidades->isEmpty()) {
            return;
        }

        $porEstudiante = $mensualidades->groupBy(static fn (CobroEstudiante $m): int => (int) $m->estudiante_id);

        foreach ($porEstudiante as $estId => $cuotasEst) {
            $porOrigen = $cuotasEst->groupBy(
                static fn (CobroEstudiante $m): int => self::columnaTarifaOrigenDisponible()
                    ? (int) ($m->tarifa?->tarifa_origen_id ?? 0)
                    : 0
            );

            foreach ($porOrigen as $origenId => $cuotasGrupo) {
                $matriculaEnCuotas = (int) $cuotasGrupo->sum(
                    static fn (CobroEstudiante $m): int => min((int) $m->saldo, (int) ($m->getAttribute('cuota_matricula_incluida') ?? 0))
                );

                if ($matriculaEnCuotas <= 0) {
                    continue;
                }

                DB::transaction(function () use ($docenteId, $estId, $origenId, $matriculaEnCuotas, $cuotasGrupo): void {
                    $cobroContado = null;

                    if ($origenId > 0) {
                        $cobroContado = CobroEstudiante::query()
                            ->where('docente_id', $docenteId)
                            ->where('estudiante_id', (int) $estId)
                            ->where('tarifa_cobro_id', (int) $origenId)
                            ->where('pagado', 0)
                            ->where('saldo', '>', 0)
                            ->lockForUpdate()
                            ->first();
                    } else {
                        $cobroContado = $this->buscarCobroContadoParaDistribucion($docenteId, (int) $estId, $cuotasGrupo);
                    }

                    if (! $cobroContado) {
                        return;
                    }

                    $actual = (int) ($cobroContado->getAttribute('cuota_matricula_incluida') ?? 0);

                    if ($actual >= $matriculaEnCuotas) {
                        return;
                    }

                    $delta = $matriculaEnCuotas - $actual;
                    $cobroContado->valor_original = (int) $cobroContado->valor_original + $delta;
                    $cobroContado->valor_neto = (int) $cobroContado->valor_neto + $delta;
                    $cobroContado->saldo = (int) $cobroContado->saldo + $delta;
                    $cobroContado->setAttribute('cuota_matricula_incluida', $matriculaEnCuotas);
                    $cobroContado->save();
                });
            }
        }
    }

    /**
     * @param  Collection<int, CobroEstudiante>  $cobros
     * @param  array<int, bool>  $financiarPorEstudiante
     */
    private function calcularSaldoMatriculaDistribuidoPendiente(Collection $cobros, array $financiarPorEstudiante = []): int
    {
        if (! self::columnasDistribucionDisponibles() || $cobros->isEmpty()) {
            return 0;
        }

        $excluidos = $this->calcularIdsCobrosExcluidosPorPlanDependiente($cobros, $financiarPorEstudiante);

        return (int) $cobros
            ->reject(static fn (CobroEstudiante $c): bool => isset($excluidos[(int) $c->id]))
            ->filter(static fn (CobroEstudiante $c): bool => (int) $c->saldo > 0
                && (int) ($c->getAttribute('cuota_matricula_incluida') ?? 0) > 0)
            ->sum(static fn (CobroEstudiante $c): int => min(
                (int) $c->saldo,
                (int) ($c->getAttribute('cuota_matricula_incluida') ?? 0)
            ));
    }

    private function descontarMatriculaDistribuidaEnCobrosEnTransaccion(int $docenteId, int $estudianteId, int $montoPagado): void
    {
        if (! self::columnasDistribucionDisponibles() || $montoPagado <= 0) {
            return;
        }

        $mensualidades = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->where('saldo', '>', 0)
            ->where('cuota_matricula_incluida', '>', 0)
            ->whereHas('tarifa', static function ($query): void {
                $query->where('tipo', TarifaCobro::TIPO_MENSUALIDAD);
            })
            ->orderBy('fecha_vencimiento')
            ->orderBy('numero_cuota')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($mensualidades->isNotEmpty()) {
            $capacidades = [];
            $descuentos = [];

            foreach ($mensualidades as $m) {
                $mid = (int) $m->id;
                $capacidades[$mid] = min((int) $m->saldo, (int) ($m->getAttribute('cuota_matricula_incluida') ?? 0));
                $descuentos[$mid] = 0;
            }

            $restante = $montoPagado;

            while ($restante > 0) {
                $disponibles = array_filter($capacidades, static fn (int $cap): bool => $cap > 0);

                if ($disponibles === []) {
                    break;
                }

                $cantidad = count($disponibles);
                $base = intdiv($restante, $cantidad);
                $residuo = $restante - ($base * $cantidad);
                $claves = array_keys($disponibles);
                $progreso = false;

                foreach ($claves as $indice => $mid) {
                    if ($restante <= 0) {
                        break;
                    }

                    $objetivo = $base > 0
                        ? $base + ($indice === $cantidad - 1 ? $residuo : 0)
                        : 1;
                    $aplicar = min($restante, $capacidades[$mid], $objetivo);

                    if ($aplicar > 0) {
                        $descuentos[$mid] += $aplicar;
                        $capacidades[$mid] -= $aplicar;
                        $restante -= $aplicar;
                        $progreso = true;
                    }
                }

                if (! $progreso) {
                    break;
                }
            }

            $sufijoMensualidad = ' (+cuota matrícula)';

            foreach ($mensualidades as $m) {
                $reduccion = $descuentos[(int) $m->id] ?? 0;

                if ($reduccion <= 0) {
                    continue;
                }

                $m->valor_original = max(0, (int) $m->valor_original - $reduccion);
                $m->valor_neto = max(0, (int) $m->valor_neto - $reduccion);
                $m->saldo = max(0, (int) $m->saldo - $reduccion);
                $nuevaMat = max(0, (int) ($m->getAttribute('cuota_matricula_incluida') ?? 0) - $reduccion);
                $m->setAttribute('cuota_matricula_incluida', $nuevaMat);

                if ($nuevaMat === 0) {
                    $m->etiqueta_concepto = $this->quitarSufijoEtiqueta((string) $m->etiqueta_concepto, $sufijoMensualidad);
                }

                if ((int) $m->saldo === 0) {
                    $m->estado = CobroEstudiante::ESTADO_AL_DIA;
                }

                $m->save();
            }
        }

        $cobrosNoMensualidad = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->where('saldo', '>', 0)
            ->where('cuota_matricula_incluida', '>', 0)
            ->whereHas('tarifa', static function ($query): void {
                $query->whereNotIn('tipo', [TarifaCobro::TIPO_MENSUALIDAD, TarifaCobro::TIPO_MATRICULA]);
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $restanteContado = $montoPagado;

        foreach ($cobrosNoMensualidad as $cobroBase) {
            if ($restanteContado <= 0) {
                break;
            }

            $capBase = min((int) $cobroBase->saldo, (int) ($cobroBase->getAttribute('cuota_matricula_incluida') ?? 0));
            $reduccion = min($restanteContado, $capBase);

            if ($reduccion <= 0) {
                continue;
            }

            $cobroBase->valor_original = max(0, (int) $cobroBase->valor_original - $reduccion);
            $cobroBase->valor_neto = max(0, (int) $cobroBase->valor_neto - $reduccion);
            $cobroBase->saldo = max(0, (int) $cobroBase->saldo - $reduccion);
            $cobroBase->setAttribute(
                'cuota_matricula_incluida',
                max(0, (int) ($cobroBase->getAttribute('cuota_matricula_incluida') ?? 0) - $reduccion)
            );

            if ((int) $cobroBase->saldo === 0) {
                $cobroBase->estado = CobroEstudiante::ESTADO_AL_DIA;
            }

            $cobroBase->save();
            $restanteContado -= $reduccion;
        }
    }

    private function quitarSufijoEtiqueta(string $etiqueta, string $sufijo): string
    {
        return trim(str_replace($sufijo, '', $etiqueta));
    }

    private function anexarSufijoEtiqueta(string $etiqueta, string $sufijo): string
    {
        $limite = 200;

        if (mb_strlen($etiqueta.$sufijo, 'UTF-8') <= $limite) {
            return $etiqueta.$sufijo;
        }

        $base = mb_substr($etiqueta, 0, max(0, $limite - mb_strlen($sufijo, 'UTF-8')), 'UTF-8');

        return rtrim($base).$sufijo;
    }

    private function enviarReciboPorCorreo(PagoCobro $pago): void
    {
        $email = trim((string) ($pago->estudiante?->user?->email ?? ''));

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        try {
            Mail::to($email)->send(new ReciboPagoMail($pago));
        } catch (\Throwable $e) {
            Log::warning('No se pudo enviar el recibo de pago por correo.', [
                'pago_id' => (int) $pago->id,
                'numero_recibo' => (string) $pago->numero_recibo,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private static function verificarTablaDisponible(string $tabla): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable($tabla);
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:{$tabla}";

        if (array_key_exists($clave, self::$tablaDisponibleCache)) {
            return self::$tablaDisponibleCache[$clave];
        }

        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            self::$tablaDisponibleCache[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable($tabla);
        $ttl = $existe ? now()->addHours(12) : now()->addSeconds(30);
        Cache::put($clave, $existe, $ttl);
        self::$tablaDisponibleCache[$clave] = $existe;

        return $existe;
    }

    private static function claveModuloActivoDocente(int $docenteId): string
    {
        return "cobros_modulo_activo_docente:{$docenteId}";
    }

    private static function claveBadgeMoraDocente(int $docenteId): string
    {
        return "cobros_badge_mora_docente:{$docenteId}";
    }

    private static function claveBadgeNotificacionesEstudiante(int $estudianteId): string
    {
        return "cobros_badge_notificaciones_estudiante:{$estudianteId}";
    }
}
