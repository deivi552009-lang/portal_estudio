<?php

namespace App\Services;

use App\Models\Asistencia;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\ReporteEstudiante;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReporteEstudianteService
{
    public const ZONA_HORARIA = 'America/Bogota';

    public const CARPETA_SOPORTES = 'reportes_soportes';

    public const MIN_MENSAJE = 5;

    public const MAX_MENSAJE = 2000;

    public const MAX_RESPUESTA_DOCENTE = 2000;

    public const CACHE_BADGE_TTL_SEGUNDOS = 30;

    /**
     * @var array<string, bool>
     */
    private static array $tablaDisponibleCache = [];

    public static function tablaDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('reportes_estudiantes');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:reportes_estudiantes";

        if (self::$tablaDisponibleCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$tablaDisponibleCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable('reportes_estudiantes');

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$tablaDisponibleCache[$clave] = true;
        }

        return $existe;
    }

    public static function contarPendientesDocente(int $docenteId): int
    {
        if ($docenteId <= 0 || ! self::tablaDisponible()) {
            return 0;
        }

        $contar = static fn (): int => ReporteEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estado', ReporteEstudiante::ESTADO_EN_REVISION)
            ->count();

        if (app()->runningUnitTests()) {
            return $contar();
        }

        return (int) Cache::remember(
            self::claveBadgeDocente($docenteId),
            now()->addSeconds(self::CACHE_BADGE_TTL_SEGUNDOS),
            $contar
        );
    }

    public static function contarRespuestasNoLeidasEstudiante(int $estudianteId): int
    {
        if ($estudianteId <= 0 || ! self::tablaDisponible()) {
            return 0;
        }

        $contar = static fn (): int => ReporteEstudiante::query()
            ->where('estudiante_id', $estudianteId)
            ->whereNotNull('respondido_at')
            ->whereNull('leido_estudiante_at')
            ->count();

        if (app()->runningUnitTests()) {
            return $contar();
        }

        return (int) Cache::remember(
            self::claveBadgeEstudiante($estudianteId),
            now()->addSeconds(self::CACHE_BADGE_TTL_SEGUNDOS),
            $contar
        );
    }

    public static function invalidarCacheDocente(int $docenteId): void
    {
        if ($docenteId <= 0) {
            return;
        }

        Cache::forget(self::claveBadgeDocente($docenteId));
    }

    public static function invalidarCacheEstudiante(int $estudianteId): void
    {
        if ($estudianteId <= 0) {
            return;
        }

        Cache::forget(self::claveBadgeEstudiante($estudianteId));
    }

    /**
     * Valida y crea uno o varios reportes desde el estudiante (uno por grupo destinatario).
     *
     * @param  array<string, mixed>  $datos
     * @return Collection<int, ReporteEstudiante>
     *
     * @throws ValidationException
     */
    public function crearDesdeEstudiante(
        Estudiante $estudiante,
        array $datos,
        ?UploadedFile $soporte = null
    ): Collection {
        $tipoRaw = $datos['tipo'] ?? null;
        $tipo = is_string($tipoRaw) ? trim($tipoRaw) : $tipoRaw;

        $enviarATodosRaw = $datos['enviar_a_todos'] ?? false;
        $enviarATodos = filter_var($enviarATodosRaw, FILTER_VALIDATE_BOOLEAN);

        $grupoIdRaw = $datos['grupo_id'] ?? null;

        if (is_string($grupoIdRaw) && trim($grupoIdRaw) === '') {
            $grupoIdRaw = null;
        }

        $usaModoDocente = array_key_exists('docente_id', $datos) && $grupoIdRaw === null;

        $docenteIdRaw = $datos['docente_id'] ?? null;

        if (is_string($docenteIdRaw) && trim($docenteIdRaw) === '') {
            $docenteIdRaw = null;
        }

        $fechaRaw = $datos['fecha_evento'] ?? null;

        if (is_string($fechaRaw)) {
            $fechaRaw = trim($fechaRaw);

            if ($fechaRaw === '') {
                $fechaRaw = null;
            }
        }

        $mensajeRaw = $datos['mensaje'] ?? null;
        $mensaje = is_string($mensajeRaw) ? trim($mensajeRaw) : $mensajeRaw;

        $reglas = [
            'tipo' => ['required', 'string', Rule::in(ReporteEstudiante::TIPOS)],
            'enviar_a_todos' => ['nullable', 'boolean'],
            'docente_id' => (! $enviarATodos && $usaModoDocente) ? ['required', 'integer', 'min:1'] : ['nullable', 'integer', 'min:1'],
            'grupo_id' => (! $enviarATodos && ! $usaModoDocente) ? ['required', 'integer', 'min:1'] : ['nullable', 'integer'],
            'fecha_evento' => $tipo === ReporteEstudiante::TIPO_INASISTENCIA
                ? ['required', 'date']
                : ['nullable', 'date'],
            'mensaje' => ['required', 'string', 'min:'.self::MIN_MENSAJE, 'max:'.self::MAX_MENSAJE],
        ];

        $validator = Validator::make([
            'tipo' => $tipo,
            'enviar_a_todos' => $enviarATodosRaw,
            'docente_id' => $docenteIdRaw,
            'grupo_id' => $grupoIdRaw,
            'fecha_evento' => $fechaRaw,
            'mensaje' => $mensaje,
        ], $reglas, [
            'tipo.required' => 'Debes seleccionar el tipo de reporte.',
            'tipo.in' => 'El tipo de reporte seleccionado no es válido.',
            'enviar_a_todos.boolean' => 'La opción de enviar a todos tus docentes debe ser verdadera o falsa.',
            'docente_id.required' => 'Debes seleccionar un docente para enviar el reporte.',
            'docente_id.integer' => 'El docente seleccionado no es válido.',
            'docente_id.min' => 'El docente seleccionado no es válido.',
            'grupo_id.required' => 'Debes seleccionar una materia para enviar el reporte.',
            'grupo_id.integer' => 'La materia seleccionada no es válida.',
            'grupo_id.min' => 'La materia seleccionada no es válida.',
            'fecha_evento.required' => 'Debes indicar la fecha de la inasistencia.',
            'fecha_evento.date' => 'La fecha del evento no tiene un formato válido.',
            'mensaje.required' => 'Debes escribir una descripción o motivo.',
            'mensaje.string' => 'El mensaje debe ser un texto válido.',
            'mensaje.min' => 'El mensaje debe tener al menos '.self::MIN_MENSAJE.' caracteres.',
            'mensaje.max' => 'El mensaje no puede superar los '.self::MAX_MENSAJE.' caracteres.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $fechaEvento = $this->normalizarFechaEvento($fechaRaw);

        /** @var Collection<int, array{docente_id: int, grupo_id: ?int}> $destinos */
        if ($enviarATodos) {
            /** @var Collection<int, Grupo> $gruposInscritos */
            $gruposInscritos = $estudiante->grupos()
                ->orderBy('grupos.id')
                ->get(['grupos.id', 'grupos.docente_id'])
                ->unique('id')
                ->values();

            if ($gruposInscritos->isEmpty()) {
                $campoError = $usaModoDocente ? 'docente_id' : 'grupo_id';
                $mensajeError = $usaModoDocente
                    ? 'No tienes docentes asignados para enviar el reporte.'
                    : 'No estás inscrito en ninguna materia para enviar el reporte.';

                throw ValidationException::withMessages([
                    $campoError => $mensajeError,
                ]);
            }

            $destinos = $gruposInscritos
                ->groupBy('docente_id')
                ->map(static function (Collection $gruposDocente, mixed $docenteId): array {
                    return [
                        'docente_id' => (int) $docenteId,
                        'grupo_id' => $gruposDocente->count() === 1
                            ? (int) $gruposDocente->first()->id
                            : null,
                    ];
                })
                ->values();
        } elseif ($usaModoDocente) {
            $docenteIdObjetivo = (int) $docenteIdRaw;

            /** @var Collection<int, Grupo> $gruposDelDocente */
            $gruposDelDocente = $estudiante->grupos()
                ->where('grupos.docente_id', $docenteIdObjetivo)
                ->orderBy('grupos.id')
                ->get(['grupos.id', 'grupos.docente_id'])
                ->unique('id')
                ->values();

            if ($gruposDelDocente->isEmpty()) {
                throw ValidationException::withMessages([
                    'docente_id' => 'No tienes materias inscritas con el docente seleccionado.',
                ]);
            }

            $destinos = collect([[
                'docente_id' => $docenteIdObjetivo,
                'grupo_id' => $gruposDelDocente->count() === 1
                    ? (int) $gruposDelDocente->first()->id
                    : null,
            ]]);
        } else {
            $grupo = $estudiante->grupos()
                ->where('grupos.id', (int) $grupoIdRaw)
                ->first(['grupos.id', 'grupos.docente_id']);

            if ($grupo === null) {
                throw ValidationException::withMessages([
                    'grupo_id' => 'No estás inscrito en la materia seleccionada.',
                ]);
            }

            $destinos = collect([[
                'docente_id' => (int) $grupo->docente_id,
                'grupo_id' => (int) $grupo->id,
            ]]);
        }

        $soporteRuta = null;
        $soporteNombre = null;
        $soporteExtension = null;
        $soporteTamano = null;

        if ($soporte !== null) {
            $this->validarSoporte($soporte);

            $rutaGuardada = Storage::disk('public')->putFile(self::CARPETA_SOPORTES, $soporte);

            if (! is_string($rutaGuardada) || $rutaGuardada === '') {
                throw ValidationException::withMessages([
                    'soporte' => 'No se pudo guardar el archivo de soporte. Inténtalo nuevamente.',
                ]);
            }

            $soporteRuta = $rutaGuardada;
            $nombreOriginal = trim((string) $soporte->getClientOriginalName());
            $soporteNombre = $nombreOriginal !== ''
                ? mb_substr($nombreOriginal, 0, 255, 'UTF-8')
                : basename($rutaGuardada);
            $soporteExtension = strtolower($soporte->getClientOriginalExtension());
            $tamanoBytes = $soporte->getSize();
            $soporteTamano = is_int($tamanoBytes) ? $tamanoBytes : null;
        }

        $loteUuid = $enviarATodos ? (string) Str::uuid() : null;

        try {
            /** @var Collection<int, ReporteEstudiante> $reportesCreados */
            $reportesCreados = DB::transaction(function () use (
                $estudiante,
                $destinos,
                $loteUuid,
                $enviarATodos,
                $tipo,
                $fechaEvento,
                $mensaje,
                $soporteRuta,
                $soporteNombre,
                $soporteExtension,
                $soporteTamano
            ): Collection {
                $creados = [];

                foreach ($destinos as $destino) {
                    $creados[] = ReporteEstudiante::create([
                        'estudiante_id' => (int) $estudiante->id,
                        'docente_id' => (int) $destino['docente_id'],
                        'grupo_id' => $destino['grupo_id'],
                        'lote_uuid' => $loteUuid,
                        'enviado_a_todos' => $enviarATodos,
                        'tipo' => (string) $tipo,
                        'fecha_evento' => $fechaEvento,
                        'mensaje' => (string) $mensaje,
                        'soporte_ruta' => $soporteRuta,
                        'soporte_nombre' => $soporteNombre,
                        'soporte_extension' => $soporteExtension,
                        'soporte_tamano' => $soporteTamano,
                        'estado' => ReporteEstudiante::ESTADO_EN_REVISION,
                    ]);
                }

                return collect($creados);
            });
        } catch (\Throwable $e) {
            if ($soporteRuta !== null) {
                Storage::disk('public')->delete($soporteRuta);
            }

            throw $e;
        }

        $docentesIds = $destinos
            ->pluck('docente_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values();

        foreach ($docentesIds as $docenteId) {
            self::invalidarCacheDocente($docenteId);
        }

        return $reportesCreados;
    }

    public function marcarLeidoPorDocente(Docente $docente, int $reporteId): ReporteEstudiante
    {
        $reporte = ReporteEstudiante::query()
            ->where('docente_id', $docente->id)
            ->findOrFail($reporteId);

        if ($reporte->leido_docente_at === null) {
            $reporte->forceFill([
                'leido_docente_at' => now(),
            ])->save();
        }

        return $reporte;
    }

    /**
     * Registra la decisión y respuesta del docente, integrando excusas aprobadas en Asistencia.
     *
     * @throws ValidationException
     */
    public function responderDesdeDocente(
        Docente $docente,
        int $reporteId,
        string $decision,
        ?string $respuesta = null
    ): ReporteEstudiante {
        $reporte = ReporteEstudiante::query()
            ->where('docente_id', $docente->id)
            ->findOrFail($reporteId);

        $decisionNormalizada = mb_strtolower(trim($decision), 'UTF-8');

        if (! in_array($decisionNormalizada, ['aprobar', 'rechazar', 'responder'], true)) {
            throw ValidationException::withMessages([
                'decision' => 'La decisión seleccionada no es válida.',
            ]);
        }

        $respuestaLimpia = trim((string) $respuesta);

        if (
            in_array($decisionNormalizada, ['rechazar', 'responder'], true)
            && $respuestaLimpia === ''
        ) {
            throw ValidationException::withMessages([
                'respuesta_docente' => 'Debes escribir una respuesta o motivo para el estudiante.',
            ]);
        }

        if (mb_strlen($respuestaLimpia, 'UTF-8') > self::MAX_RESPUESTA_DOCENTE) {
            throw ValidationException::withMessages([
                'respuesta_docente' => 'La respuesta no puede superar los '.self::MAX_RESPUESTA_DOCENTE.' caracteres.',
            ]);
        }

        if ($decisionNormalizada === 'aprobar' && $respuestaLimpia === '') {
            $respuestaLimpia = $reporte->tipo === ReporteEstudiante::TIPO_INASISTENCIA
                ? 'Excusa validada, asistencia actualizada a Excusa.'
                : 'Solicitud aprobada por el docente.';
        }

        $estadoFinal = match ($decisionNormalizada) {
            'aprobar' => ReporteEstudiante::ESTADO_APROBADO,
            'rechazar' => ReporteEstudiante::ESTADO_RECHAZADO,
            default => ReporteEstudiante::ESTADO_RESPONDIDO,
        };

        $registro = DB::transaction(function () use (
            $docente,
            $reporte,
            $decisionNormalizada,
            $estadoFinal,
            $respuestaLimpia
        ): ReporteEstudiante {
            $ahora = now();

            $registro = ReporteEstudiante::query()
                ->where('docente_id', $docente->id)
                ->lockForUpdate()
                ->findOrFail($reporte->id);

            $registro->update([
                'estado' => $estadoFinal,
                'respuesta_docente' => $respuestaLimpia,
                'respondido_at' => $ahora,
                'leido_docente_at' => $registro->leido_docente_at ?? $ahora,
                'leido_estudiante_at' => null,
                'toast_estudiante_mostrado_at' => null,
            ]);

            if (
                $registro->tipo === ReporteEstudiante::TIPO_INASISTENCIA
                && $decisionNormalizada === 'aprobar'
                && $registro->fecha_evento !== null
            ) {
                $fechaEventoYmd = $registro->fecha_evento->format('Y-m-d');
                $observacion = $registro->tieneSoporte()
                    ? 'Excusa autorizada con soporte (Reporte #'.$registro->id.')'
                    : 'Excusa autorizada por el docente (Reporte #'.$registro->id.')';

                $gruposIdsExcusa = $registro->grupo_id !== null
                    ? [(int) $registro->grupo_id]
                    : DB::table('grupo_estudiante')
                        ->join('grupos', 'grupos.id', '=', 'grupo_estudiante.grupo_id')
                        ->where('grupos.docente_id', (int) $docente->id)
                        ->where('grupo_estudiante.estudiante_id', (int) $registro->estudiante_id)
                        ->pluck('grupos.id')
                        ->map(fn (mixed $id): int => (int) $id)
                        ->unique()
                        ->values()
                        ->all();

                $filasUpsert = [];

                foreach ($gruposIdsExcusa as $grupoIdExcusa) {
                    $this->normalizarFechaLegacyEnSqlite(
                        $grupoIdExcusa,
                        (int) $registro->estudiante_id,
                        $fechaEventoYmd
                    );

                    $filasUpsert[] = [
                        'grupo_id' => $grupoIdExcusa,
                        'estudiante_id' => (int) $registro->estudiante_id,
                        'fecha' => $fechaEventoYmd,
                        'presente' => 'excusa',
                        'observacion' => $observacion,
                        'created_at' => $ahora,
                        'updated_at' => $ahora,
                    ];
                }

                if ($filasUpsert !== []) {
                    Asistencia::upsert(
                        $filasUpsert,
                        ['grupo_id', 'estudiante_id', 'fecha'],
                        ['presente', 'observacion', 'updated_at']
                    );
                }
            }

            return $registro;
        });

        self::invalidarCacheDocente((int) $docente->id);
        self::invalidarCacheEstudiante((int) $registro->estudiante_id);

        return $registro->fresh() ?? $registro;
    }

    public function marcarRespuestasLeidasEstudiante(Estudiante $estudiante, ?int $reporteId = null): int
    {
        if (! self::tablaDisponible()) {
            return 0;
        }

        $ahora = now();

        $baseQuery = ReporteEstudiante::query()
            ->where('estudiante_id', $estudiante->id)
            ->whereNotNull('respondido_at')
            ->whereNull('leido_estudiante_at')
            ->when($reporteId !== null, fn ($query) => $query->whereKey($reporteId));

        (clone $baseQuery)
            ->whereNull('toast_estudiante_mostrado_at')
            ->update(['toast_estudiante_mostrado_at' => $ahora]);

        $actualizados = $baseQuery->update(['leido_estudiante_at' => $ahora]);

        self::invalidarCacheEstudiante((int) $estudiante->id);

        return $actualizados;
    }

    /**
     * Devuelve los reportes respondidos recientemente que aún no han mostrado toast al estudiante.
     *
     * @return array<int, array{
     *     id: int,
     *     tipo_etiqueta: string,
     *     estado: string,
     *     estado_etiqueta: string,
     *     docente_nombre: string,
     *     materia_nombre: string,
     *     respuesta_docente: string,
     *     fecha_respuesta: string
     * }>
     */
    public function obtenerToastsPendientesEstudiante(Estudiante $estudiante, int $limite = 3): array
    {
        if (! self::tablaDisponible() || $limite <= 0) {
            return [];
        }

        return ReporteEstudiante::query()
            ->with(['docente.user', 'grupo.materia'])
            ->where('estudiante_id', $estudiante->id)
            ->whereNotNull('respondido_at')
            ->whereNull('leido_estudiante_at')
            ->whereNull('toast_estudiante_mostrado_at')
            ->orderByDesc('respondido_at')
            ->orderByDesc('id')
            ->limit($limite)
            ->get()
            ->map(function (ReporteEstudiante $reporte): array {
                $docenteNombre = trim((string) ($reporte->docente?->user?->name ?? ''));
                $materiaNombre = trim((string) ($reporte->grupo?->materia?->nombre ?? ''));
                $areaDocente = $reporte->docente?->areaFormateada();

                return [
                    'id' => (int) $reporte->id,
                    'tipo_etiqueta' => $reporte->etiquetaTipo(),
                    'estado' => (string) $reporte->estado,
                    'estado_etiqueta' => $reporte->etiquetaEstado(),
                    'docente_nombre' => $docenteNombre !== '' ? $docenteNombre : 'Docente',
                    'materia_nombre' => $materiaNombre !== '' ? $materiaNombre : ($areaDocente ?? 'General'),
                    'respuesta_docente' => (string) ($reporte->respuesta_docente ?? ''),
                    'fecha_respuesta' => $reporte->respondido_at
                        ?->copy()
                        ->timezone(self::ZONA_HORARIA)
                        ->format('d/m/Y h:i A') ?? '',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<int, mixed>  $ids
     */
    public function marcarToastsMostradosEstudiante(Estudiante $estudiante, array $ids): void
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

        ReporteEstudiante::query()
            ->where('estudiante_id', $estudiante->id)
            ->whereIn('id', $idsLimpios)
            ->whereNull('toast_estudiante_mostrado_at')
            ->update(['toast_estudiante_mostrado_at' => now()]);
    }

    private function validarSoporte(UploadedFile $soporte): void
    {
        $extensiones = implode(',', ReporteEstudiante::EXTENSIONES_PERMITIDAS);

        $validator = Validator::make(
            ['soporte' => $soporte],
            [
                'soporte' => [
                    'required',
                    'file',
                    'mimes:'.$extensiones,
                    'max:'.ReporteEstudiante::MAX_TAMANO_KB,
                ],
            ],
            [
                'soporte.file' => 'El archivo de soporte no es válido.',
                'soporte.mimes' => 'Formato de soporte no permitido. Usa PDF, JPG, JPEG, PNG, DOC o DOCX.',
                'soporte.max' => 'El archivo de soporte no puede superar los 10 MB.',
            ]
        );

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $extension = strtolower($soporte->getClientOriginalExtension());

        if (! in_array($extension, ReporteEstudiante::EXTENSIONES_PERMITIDAS, true)) {
            throw ValidationException::withMessages([
                'soporte' => 'Formato de soporte no permitido. Usa PDF, JPG, JPEG, PNG, DOC o DOCX.',
            ]);
        }

        $tamanoBytes = $soporte->getSize();

        if (is_int($tamanoBytes) && ($tamanoBytes / 1024) > ReporteEstudiante::MAX_TAMANO_KB) {
            throw ValidationException::withMessages([
                'soporte' => 'El archivo de soporte no puede superar los 10 MB.',
            ]);
        }
    }

    private function normalizarFechaEvento(mixed $fechaRaw): ?string
    {
        if ($fechaRaw === null || $fechaRaw === '') {
            return null;
        }

        try {
            if ($fechaRaw instanceof CarbonInterface) {
                return Carbon::instance($fechaRaw)
                    ->copy()
                    ->setTimezone(self::ZONA_HORARIA)
                    ->toDateString();
            }

            return Carbon::parse((string) $fechaRaw, self::ZONA_HORARIA)
                ->setTimezone(self::ZONA_HORARIA)
                ->toDateString();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'fecha_evento' => 'La fecha del evento no tiene un formato válido.',
            ]);
        }
    }

    /**
     * En SQLite (entorno de pruebas), Eloquent::create con cast 'date' guarda 'Y-m-d 00:00:00',
     * mientras upsert guarda 'Y-m-d'. Normaliza el registro previo para evitar duplicados en el índice único.
     */
    private function normalizarFechaLegacyEnSqlite(int $grupoId, int $estudianteId, string $fechaYmd): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        $filaLegacy = DB::table('asistencias')
            ->where('grupo_id', $grupoId)
            ->where('estudiante_id', $estudianteId)
            ->whereDate('fecha', $fechaYmd)
            ->where('fecha', '!=', $fechaYmd)
            ->first(['id']);

        if ($filaLegacy === null) {
            return;
        }

        $existeYmd = DB::table('asistencias')
            ->where('grupo_id', $grupoId)
            ->where('estudiante_id', $estudianteId)
            ->where('fecha', $fechaYmd)
            ->exists();

        if ($existeYmd) {
            DB::table('asistencias')->where('id', $filaLegacy->id)->delete();

            return;
        }

        DB::table('asistencias')
            ->where('id', $filaLegacy->id)
            ->update(['fecha' => $fechaYmd]);
    }

    private static function claveBadgeDocente(int $docenteId): string
    {
        return "reportes_badge_docente:{$docenteId}";
    }

    private static function claveBadgeEstudiante(int $estudianteId): string
    {
        return "reportes_badge_estudiante:{$estudianteId}";
    }
}
