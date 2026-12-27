<?php

namespace App\Services;

use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\ReporteDocente;
use App\Models\ReporteDocenteLectura;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReporteDocenteService
{
    public const ZONA_HORARIA = 'America/Bogota';

    public const CARPETA_SOPORTES = 'reportes_docentes_soportes';

    public const MIN_MENSAJE = 5;

    public const MAX_MENSAJE = 2000;

    public const CACHE_BADGE_TTL_SEGUNDOS = 30;

    /**
     * @var array<string, bool>
     */
    private static array $tablaDisponibleCache = [];

    public static function tablaDisponible(): bool
    {
        return self::verificarTablaDisponible('reportes_docentes');
    }

    public static function tablaLecturasDisponible(): bool
    {
        return self::verificarTablaDisponible('reporte_docente_lecturas');
    }

    public static function contarNoLeidosParaEstudiante(int $estudianteId): int
    {
        if ($estudianteId <= 0 || ! self::tablaDisponible() || ! self::tablaLecturasDisponible()) {
            return 0;
        }

        $contar = static function () use ($estudianteId): int {
            $query = ReporteDocente::query();
            self::aplicarFiltroVisiblesParaEstudiante($query, $estudianteId);

            return $query
                ->whereNotExists(function ($sub) use ($estudianteId): void {
                    $sub->selectRaw('1')
                        ->from('reporte_docente_lecturas')
                        ->whereColumn('reporte_docente_lecturas.reporte_docente_id', 'reportes_docentes.id')
                        ->where('reporte_docente_lecturas.estudiante_id', $estudianteId)
                        ->whereNotNull('reporte_docente_lecturas.leido_at');
                })
                ->count();
        };

        if (app()->runningUnitTests()) {
            return $contar();
        }

        return (int) Cache::remember(
            self::claveBadgeEstudiante($estudianteId),
            now()->addSeconds(self::CACHE_BADGE_TTL_SEGUNDOS),
            $contar
        );
    }

    public static function contarTotalNotificacionesEstudiante(int $estudianteId): int
    {
        if ($estudianteId <= 0) {
            return 0;
        }

        return ReporteEstudianteService::contarRespuestasNoLeidasEstudiante($estudianteId)
            + self::contarNoLeidosParaEstudiante($estudianteId);
    }

    public static function invalidarCacheEstudiante(int $estudianteId): void
    {
        if ($estudianteId <= 0) {
            return;
        }

        Cache::forget(self::claveBadgeEstudiante($estudianteId));
    }

    /**
     * @param  array<int, mixed>  $ids
     */
    public static function invalidarCacheEstudiantes(array $ids): void
    {
        $idsLimpios = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            fn (int $id): bool => $id > 0
        )));

        foreach ($idsLimpios as $id) {
            self::invalidarCacheEstudiante($id);
        }
    }

    /**
     * Valida y crea un reporte emitido por el docente (por grupo, individual o administración).
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function crearDesdeDocente(
        Docente $docente,
        array $datos,
        ?UploadedFile $soporte = null
    ): ReporteDocente {
        $destinatarioTipoRaw = $datos['destinatario_tipo'] ?? null;
        $destinatarioTipo = is_string($destinatarioTipoRaw) ? trim($destinatarioTipoRaw) : $destinatarioTipoRaw;

        $tipoRaw = $datos['tipo'] ?? null;
        $tipo = is_string($tipoRaw) ? trim($tipoRaw) : $tipoRaw;

        $grupoIdRaw = $datos['grupo_id'] ?? null;

        if (is_string($grupoIdRaw)) {
            $grupoIdRaw = trim($grupoIdRaw);

            if ($grupoIdRaw === '') {
                $grupoIdRaw = null;
            }
        }

        $estudianteIdRaw = $datos['estudiante_id'] ?? null;

        if (is_string($estudianteIdRaw)) {
            $estudianteIdRaw = trim($estudianteIdRaw);

            if ($estudianteIdRaw === '') {
                $estudianteIdRaw = null;
            }
        }

        $mensajeRaw = $datos['mensaje'] ?? null;
        $mensaje = is_string($mensajeRaw) ? trim($mensajeRaw) : $mensajeRaw;

        $copiaRaw = $datos['copia_administracion'] ?? false;
        $copiaAdministracion = filter_var($copiaRaw, FILTER_VALIDATE_BOOLEAN);

        $requiereGrupo = $destinatarioTipo === ReporteDocente::DESTINATARIO_GRUPO;

        $requiereEstudiante = $destinatarioTipo === ReporteDocente::DESTINATARIO_INDIVIDUAL;

        $reglas = [
            'destinatario_tipo' => ['required', 'string', Rule::in(ReporteDocente::DESTINATARIOS)],
            'tipo' => ['required', 'string', Rule::in(ReporteDocente::TIPOS)],
            'grupo_id' => $requiereGrupo ? ['required', 'integer', 'min:1'] : ['nullable', 'integer', 'min:1'],
            'estudiante_id' => $requiereEstudiante ? ['required', 'integer', 'min:1'] : ['nullable'],
            'mensaje' => ['required', 'string', 'min:'.self::MIN_MENSAJE, 'max:'.self::MAX_MENSAJE],
            'copia_administracion' => ['nullable', 'boolean'],
        ];

        $validator = Validator::make([
            'destinatario_tipo' => $destinatarioTipo,
            'tipo' => $tipo,
            'grupo_id' => $grupoIdRaw,
            'estudiante_id' => $estudianteIdRaw,
            'mensaje' => $mensaje,
            'copia_administracion' => $copiaRaw,
        ], $reglas, [
            'destinatario_tipo.required' => 'Debes seleccionar a quién va dirigido el reporte.',
            'destinatario_tipo.in' => 'El tipo de destinatario seleccionado no es válido.',
            'tipo.required' => 'Debes seleccionar el tipo de reporte.',
            'tipo.in' => 'El tipo de reporte seleccionado no es válido.',
            'grupo_id.required' => 'Debes seleccionar un grupo.',
            'grupo_id.integer' => 'El grupo seleccionado no es válido.',
            'grupo_id.min' => 'El grupo seleccionado no es válido.',
            'estudiante_id.required' => 'Debes seleccionar un estudiante.',
            'estudiante_id.integer' => 'El estudiante seleccionado no es válido.',
            'estudiante_id.min' => 'El estudiante seleccionado no es válido.',
            'mensaje.required' => 'Debes escribir el mensaje del reporte.',
            'mensaje.string' => 'El mensaje debe ser un texto válido.',
            'mensaje.min' => 'El mensaje debe tener al menos '.self::MIN_MENSAJE.' caracteres.',
            'mensaje.max' => 'El mensaje no puede superar los '.self::MAX_MENSAJE.' caracteres.',
            'copia_administracion.boolean' => 'La opción de copia a administración debe ser verdadera o falsa.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $grupoIdFinal = null;
        $estudianteIdFinal = null;

        if ($destinatarioTipo === ReporteDocente::DESTINATARIO_GRUPO) {
            $grupo = $this->obtenerGrupoPropio($docente, (int) $grupoIdRaw);
            $grupoIdFinal = (int) $grupo->id;
        } elseif ($destinatarioTipo === ReporteDocente::DESTINATARIO_TODOS_GRUPOS) {
            if (! $docente->grupos()->exists()) {
                throw ValidationException::withMessages([
                    'grupo_id' => 'No tienes grupos creados para enviar el reporte.',
                ]);
            }

            $grupoIdFinal = null;
            $estudianteIdFinal = null;
        } elseif ($destinatarioTipo === ReporteDocente::DESTINATARIO_INDIVIDUAL) {
            $estudianteIdCandidato = (int) $estudianteIdRaw;

            if ($grupoIdRaw !== null) {
                $grupo = $this->obtenerGrupoPropio($docente, (int) $grupoIdRaw);

                $estaInscrito = $grupo->estudiantes()
                    ->where('estudiantes.id', $estudianteIdCandidato)
                    ->exists();

                if (! $estaInscrito) {
                    throw ValidationException::withMessages([
                        'estudiante_id' => 'El estudiante seleccionado no está inscrito en el grupo.',
                    ]);
                }

                $grupoIdFinal = (int) $grupo->id;
            } else {
                $gruposDelEstudiante = $this->gruposPropiosDelEstudiante($docente, $estudianteIdCandidato);

                if ($gruposDelEstudiante === []) {
                    throw ValidationException::withMessages([
                        'estudiante_id' => 'El estudiante seleccionado no pertenece a ninguno de tus grupos.',
                    ]);
                }

                $grupoIdFinal = count($gruposDelEstudiante) === 1 ? $gruposDelEstudiante[0] : null;
            }

            $estudianteIdFinal = $estudianteIdCandidato;
        } else {
            $copiaAdministracion = true;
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

        try {
            /** @var ReporteDocente $reporte */
            $reporte = DB::transaction(function () use (
                $docente,
                $destinatarioTipo,
                $grupoIdFinal,
                $estudianteIdFinal,
                $tipo,
                $mensaje,
                $soporteRuta,
                $soporteNombre,
                $soporteExtension,
                $soporteTamano,
                $copiaAdministracion
            ): ReporteDocente {
                return ReporteDocente::create([
                    'docente_id' => (int) $docente->id,
                    'destinatario_tipo' => (string) $destinatarioTipo,
                    'grupo_id' => $grupoIdFinal,
                    'estudiante_id' => $estudianteIdFinal,
                    'tipo' => (string) $tipo,
                    'mensaje' => (string) $mensaje,
                    'soporte_ruta' => $soporteRuta,
                    'soporte_nombre' => $soporteNombre,
                    'soporte_extension' => $soporteExtension,
                    'soporte_tamano' => $soporteTamano,
                    'copia_administracion' => $copiaAdministracion,
                    'estado' => ReporteDocente::ESTADO_ENVIADO,
                ]);
            });
        } catch (\Throwable $e) {
            if ($soporteRuta !== null) {
                Storage::disk('public')->delete($soporteRuta);
            }

            throw $e;
        }

        if ($destinatarioTipo === ReporteDocente::DESTINATARIO_INDIVIDUAL && $estudianteIdFinal !== null) {
            self::invalidarCacheEstudiante($estudianteIdFinal);
        } elseif ($destinatarioTipo === ReporteDocente::DESTINATARIO_GRUPO && $grupoIdFinal !== null) {
            $estudiantesIds = DB::table('grupo_estudiante')
                ->where('grupo_id', $grupoIdFinal)
                ->pluck('estudiante_id')
                ->all();

            self::invalidarCacheEstudiantes($estudiantesIds);
        } elseif ($destinatarioTipo === ReporteDocente::DESTINATARIO_TODOS_GRUPOS) {
            $estudiantesIds = DB::table('grupo_estudiante')
                ->join('grupos', 'grupos.id', '=', 'grupo_estudiante.grupo_id')
                ->where('grupos.docente_id', (int) $docente->id)
                ->distinct()
                ->pluck('grupo_estudiante.estudiante_id')
                ->all();

            self::invalidarCacheEstudiantes($estudiantesIds);
        }

        return $reporte;
    }

    /**
     * Valida y crea reportes individuales del docente para uno o varios estudiantes únicos.
     *
     * @param  array<int, mixed>  $estudianteIds
     * @param  array<string, mixed>  $datos
     * @return Collection<int, ReporteDocente>
     *
     * @throws ValidationException
     */
    public function crearIndividualesDesdeDocente(
        Docente $docente,
        array $estudianteIds,
        array $datos,
        ?UploadedFile $soporte = null
    ): Collection {
        $tipoRaw = $datos['tipo'] ?? null;
        $tipo = is_string($tipoRaw) ? trim($tipoRaw) : $tipoRaw;

        $mensajeRaw = $datos['mensaje'] ?? null;
        $mensaje = is_string($mensajeRaw) ? trim($mensajeRaw) : $mensajeRaw;

        $copiaRaw = $datos['copia_administracion'] ?? false;
        $copiaAdministracion = filter_var($copiaRaw, FILTER_VALIDATE_BOOLEAN);

        $idsNormalizados = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $estudianteIds),
            static fn (int $id): bool => $id > 0
        )));

        $validator = Validator::make([
            'estudiante_ids' => $idsNormalizados,
            'tipo' => $tipo,
            'mensaje' => $mensaje,
            'copia_administracion' => $copiaRaw,
        ], [
            'estudiante_ids' => ['required', 'array', 'min:1'],
            'estudiante_ids.*' => ['integer', 'min:1'],
            'tipo' => ['required', 'string', Rule::in(ReporteDocente::TIPOS)],
            'mensaje' => ['required', 'string', 'min:'.self::MIN_MENSAJE, 'max:'.self::MAX_MENSAJE],
            'copia_administracion' => ['nullable', 'boolean'],
        ], [
            'estudiante_ids.required' => 'Debes seleccionar al menos un estudiante.',
            'estudiante_ids.array' => 'La selección de estudiantes no es válida.',
            'estudiante_ids.min' => 'Debes seleccionar al menos un estudiante.',
            'tipo.required' => 'Debes seleccionar el tipo de reporte.',
            'tipo.in' => 'El tipo de reporte seleccionado no es válido.',
            'mensaje.required' => 'Debes escribir el mensaje del reporte.',
            'mensaje.string' => 'El mensaje debe ser un texto válido.',
            'mensaje.min' => 'El mensaje debe tener al menos '.self::MIN_MENSAJE.' caracteres.',
            'mensaje.max' => 'El mensaje no puede superar los '.self::MAX_MENSAJE.' caracteres.',
            'copia_administracion.boolean' => 'La opción de copia a administración debe ser verdadera o falsa.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $gruposPorEstudiante = DB::table('grupo_estudiante')
            ->join('grupos', 'grupos.id', '=', 'grupo_estudiante.grupo_id')
            ->where('grupos.docente_id', (int) $docente->id)
            ->whereIn('grupo_estudiante.estudiante_id', $idsNormalizados)
            ->orderBy('grupos.id')
            ->get(['grupo_estudiante.estudiante_id', 'grupos.id as grupo_id'])
            ->groupBy('estudiante_id');

        $destinos = [];

        foreach ($idsNormalizados as $estId) {
            $filas = $gruposPorEstudiante->get($estId);

            if ($filas === null || $filas->isEmpty()) {
                throw ValidationException::withMessages([
                    'estudiante_ids' => 'Uno o más estudiantes seleccionados no pertenecen a tus grupos.',
                ]);
            }

            $gruposUnicos = $filas
                ->pluck('grupo_id')
                ->map(static fn (mixed $gId): int => (int) $gId)
                ->unique()
                ->values();

            $destinos[] = [
                'estudiante_id' => $estId,
                'grupo_id' => $gruposUnicos->count() === 1 ? $gruposUnicos->first() : null,
            ];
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

        try {
            /** @var Collection<int, ReporteDocente> $creados */
            $creados = DB::transaction(function () use (
                $docente,
                $destinos,
                $tipo,
                $mensaje,
                $soporteRuta,
                $soporteNombre,
                $soporteExtension,
                $soporteTamano,
                $copiaAdministracion
            ): Collection {
                $registros = [];

                foreach ($destinos as $destino) {
                    $registros[] = ReporteDocente::create([
                        'docente_id' => (int) $docente->id,
                        'destinatario_tipo' => ReporteDocente::DESTINATARIO_INDIVIDUAL,
                        'grupo_id' => $destino['grupo_id'],
                        'estudiante_id' => $destino['estudiante_id'],
                        'tipo' => (string) $tipo,
                        'mensaje' => (string) $mensaje,
                        'soporte_ruta' => $soporteRuta,
                        'soporte_nombre' => $soporteNombre,
                        'soporte_extension' => $soporteExtension,
                        'soporte_tamano' => $soporteTamano,
                        'copia_administracion' => $copiaAdministracion,
                        'estado' => ReporteDocente::ESTADO_ENVIADO,
                    ]);
                }

                return collect($registros);
            });
        } catch (\Throwable $e) {
            if ($soporteRuta !== null) {
                Storage::disk('public')->delete($soporteRuta);
            }

            throw $e;
        }

        self::invalidarCacheEstudiantes($idsNormalizados);

        return $creados;
    }

    /**
     * Obtiene los reportes docentes recibidos por un estudiante (individuales o de sus grupos).
     *
     * @return Collection<int, ReporteDocente>
     */
    public function obtenerRecibidosParaEstudiante(Estudiante $estudiante): Collection
    {
        if (! self::tablaDisponible()) {
            return collect();
        }

        $estudianteId = (int) $estudiante->id;

        if ($estudianteId <= 0) {
            return collect();
        }

        $relaciones = ['docente.user', 'grupo.materia'];

        if (self::tablaLecturasDisponible()) {
            $relaciones['lecturas'] = static function ($query) use ($estudianteId): void {
                $query->where('estudiante_id', $estudianteId);
            };
        }

        $query = ReporteDocente::query()->with($relaciones);
        self::aplicarFiltroVisiblesParaEstudiante($query, $estudianteId);

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Devuelve los reportes docentes nuevos que aún no han mostrado toast ni han sido leídos.
     *
     * @return array<int, array{
     *     origen: string,
     *     id: int,
     *     tipo: string,
     *     tipo_etiqueta: string,
     *     destinatario_tipo: string,
     *     destinatario_etiqueta: string,
     *     docente_nombre: string,
     *     materia_nombre: string,
     *     mensaje: string,
     *     fecha_creacion: string
     * }>
     */
    public function obtenerToastsPendientesEstudiante(Estudiante $estudiante, int $limite = 3): array
    {
        if (
            ! self::tablaDisponible()
            || ! self::tablaLecturasDisponible()
            || $limite <= 0
            || (int) $estudiante->id <= 0
        ) {
            return [];
        }

        $estudianteId = (int) $estudiante->id;

        $query = ReporteDocente::query()
            ->with(['docente.user', 'grupo.materia']);

        self::aplicarFiltroVisiblesParaEstudiante($query, $estudianteId);

        return $query
            ->whereNotExists(function ($sub) use ($estudianteId): void {
                $sub->selectRaw('1')
                    ->from('reporte_docente_lecturas')
                    ->whereColumn('reporte_docente_lecturas.reporte_docente_id', 'reportes_docentes.id')
                    ->where('reporte_docente_lecturas.estudiante_id', $estudianteId)
                    ->where(function ($cond): void {
                        $cond->whereNotNull('reporte_docente_lecturas.leido_at')
                            ->orWhereNotNull('reporte_docente_lecturas.toast_mostrado_at');
                    });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limite)
            ->get()
            ->map(function (ReporteDocente $reporte): array {
                $docenteNombre = trim((string) ($reporte->docente?->user?->name ?? ''));
                $materiaNombre = trim((string) ($reporte->grupo?->materia?->nombre ?? ''));

                $materiaTexto = $reporte->destinatario_tipo === ReporteDocente::DESTINATARIO_TODOS_GRUPOS
                    ? 'Todos los grupos'
                    : ($materiaNombre !== '' ? $materiaNombre : 'General');

                return [
                    'origen' => 'reporte_docente',
                    'id' => (int) $reporte->id,
                    'tipo' => (string) $reporte->tipo,
                    'tipo_etiqueta' => $reporte->etiquetaTipo(),
                    'destinatario_tipo' => (string) $reporte->destinatario_tipo,
                    'destinatario_etiqueta' => $reporte->etiquetaDestinatario(),
                    'docente_nombre' => $docenteNombre !== '' ? $docenteNombre : 'Docente',
                    'materia_nombre' => $materiaTexto,
                    'mensaje' => (string) $reporte->mensaje,
                    'fecha_creacion' => $reporte->created_at
                        ?->copy()
                        ->timezone(self::ZONA_HORARIA)
                        ->format('d/m/Y h:i A') ?? '',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Marca toast_mostrado_at sin alterar leido_at en reportes visibles para el estudiante.
     *
     * @param  array<int, mixed>  $ids
     */
    public function marcarToastsMostradosEstudiante(Estudiante $estudiante, array $ids): void
    {
        if (! self::tablaDisponible() || ! self::tablaLecturasDisponible()) {
            return;
        }

        $estudianteId = (int) $estudiante->id;

        if ($estudianteId <= 0) {
            return;
        }

        $idsLimpios = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            fn (int $id): bool => $id > 0
        )));

        if ($idsLimpios === []) {
            return;
        }

        $query = ReporteDocente::query()->whereIn('id', $idsLimpios);
        self::aplicarFiltroVisiblesParaEstudiante($query, $estudianteId);

        $visiblesIds = $query
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        if ($visiblesIds === []) {
            return;
        }

        $timestampDb = (new ReporteDocenteLectura)->fromDateTime(now());

        ReporteDocenteLectura::query()
            ->where('estudiante_id', $estudianteId)
            ->whereIn('reporte_docente_id', $visiblesIds)
            ->whereNull('toast_mostrado_at')
            ->update([
                'toast_mostrado_at' => $timestampDb,
                'updated_at' => $timestampDb,
            ]);

        $existentesIds = ReporteDocenteLectura::query()
            ->where('estudiante_id', $estudianteId)
            ->whereIn('reporte_docente_id', $visiblesIds)
            ->pluck('reporte_docente_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $faltantesIds = array_values(array_diff($visiblesIds, $existentesIds));

        if ($faltantesIds !== []) {
            $filas = array_map(static fn (int $reporteId): array => [
                'reporte_docente_id' => $reporteId,
                'estudiante_id' => $estudianteId,
                'leido_at' => null,
                'toast_mostrado_at' => $timestampDb,
                'created_at' => $timestampDb,
                'updated_at' => $timestampDb,
            ], $faltantesIds);

            ReporteDocenteLectura::query()->insertOrIgnore($filas);
        }
    }

    /**
     * Marca como leídos todos los reportes docentes visibles pendientes para el estudiante.
     */
    public function marcarLeidosParaEstudiante(Estudiante $estudiante): int
    {
        if (! self::tablaDisponible() || ! self::tablaLecturasDisponible()) {
            return 0;
        }

        $estudianteId = (int) $estudiante->id;

        if ($estudianteId <= 0) {
            return 0;
        }

        $query = ReporteDocente::query();
        self::aplicarFiltroVisiblesParaEstudiante($query, $estudianteId);

        $pendientesIds = $query
            ->whereNotExists(function ($sub) use ($estudianteId): void {
                $sub->selectRaw('1')
                    ->from('reporte_docente_lecturas')
                    ->whereColumn('reporte_docente_lecturas.reporte_docente_id', 'reportes_docentes.id')
                    ->where('reporte_docente_lecturas.estudiante_id', $estudianteId)
                    ->whereNotNull('reporte_docente_lecturas.leido_at');
            })
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        if ($pendientesIds === []) {
            self::invalidarCacheEstudiante($estudianteId);

            return 0;
        }

        $totalMarcados = DB::transaction(function () use ($estudianteId, $pendientesIds): int {
            $timestampDb = (new ReporteDocenteLectura)->fromDateTime(now());

            $existentesQuery = ReporteDocenteLectura::query()
                ->where('estudiante_id', $estudianteId)
                ->whereIn('reporte_docente_id', $pendientesIds)
                ->whereNull('leido_at');

            (clone $existentesQuery)
                ->whereNull('toast_mostrado_at')
                ->update([
                    'toast_mostrado_at' => $timestampDb,
                    'updated_at' => $timestampDb,
                ]);

            $actualizados = $existentesQuery->update([
                'leido_at' => $timestampDb,
                'updated_at' => $timestampDb,
            ]);

            $yaConFilaIds = ReporteDocenteLectura::query()
                ->where('estudiante_id', $estudianteId)
                ->whereIn('reporte_docente_id', $pendientesIds)
                ->pluck('reporte_docente_id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

            $faltantesIds = array_values(array_diff($pendientesIds, $yaConFilaIds));
            $insertados = 0;

            if ($faltantesIds !== []) {
                $filas = array_map(static fn (int $reporteId): array => [
                    'reporte_docente_id' => $reporteId,
                    'estudiante_id' => $estudianteId,
                    'leido_at' => $timestampDb,
                    'toast_mostrado_at' => $timestampDb,
                    'created_at' => $timestampDb,
                    'updated_at' => $timestampDb,
                ], $faltantesIds);

                $insertados = ReporteDocenteLectura::query()->insertOrIgnore($filas);
            }

            return $actualizados + $insertados;
        });

        self::invalidarCacheEstudiante($estudianteId);

        return $totalMarcados;
    }

    /**
     * @return array<int, int>
     */
    private function gruposPropiosDelEstudiante(Docente $docente, int $estudianteId): array
    {
        return DB::table('grupo_estudiante')
            ->join('grupos', 'grupos.id', '=', 'grupo_estudiante.grupo_id')
            ->where('grupos.docente_id', (int) $docente->id)
            ->where('grupo_estudiante.estudiante_id', $estudianteId)
            ->orderBy('grupos.id')
            ->pluck('grupos.id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @throws ValidationException
     */
    private function obtenerGrupoPropio(Docente $docente, int $grupoId): Grupo
    {
        $grupo = $docente->grupos()
            ->where('grupos.id', $grupoId)
            ->first(['grupos.id', 'grupos.docente_id']);

        if ($grupo === null) {
            throw ValidationException::withMessages([
                'grupo_id' => 'El grupo seleccionado no pertenece a tu cuenta.',
            ]);
        }

        return $grupo;
    }

    /**
     * @param  Builder<ReporteDocente>  $query
     * @return Builder<ReporteDocente>
     */
    private static function aplicarFiltroVisiblesParaEstudiante(Builder $query, int $estudianteId): Builder
    {
        return $query->where(function (Builder $q) use ($estudianteId): void {
            $q->where(function (Builder $individual) use ($estudianteId): void {
                $individual->where('destinatario_tipo', ReporteDocente::DESTINATARIO_INDIVIDUAL)
                    ->where('estudiante_id', $estudianteId);
            })->orWhere(function (Builder $grupal) use ($estudianteId): void {
                $grupal->where('destinatario_tipo', ReporteDocente::DESTINATARIO_GRUPO)
                    ->whereNotNull('grupo_id')
                    ->whereIn('grupo_id', function ($sub) use ($estudianteId): void {
                        $sub->select('grupo_id')
                            ->from('grupo_estudiante')
                            ->where('estudiante_id', $estudianteId);
                    });
            })->orWhere(function (Builder $todosGrupos) use ($estudianteId): void {
                $todosGrupos->where('destinatario_tipo', ReporteDocente::DESTINATARIO_TODOS_GRUPOS)
                    ->whereExists(function ($sub) use ($estudianteId): void {
                        $sub->selectRaw('1')
                            ->from('grupos')
                            ->join('grupo_estudiante', 'grupo_estudiante.grupo_id', '=', 'grupos.id')
                            ->whereColumn('grupos.docente_id', 'reportes_docentes.docente_id')
                            ->where('grupo_estudiante.estudiante_id', $estudianteId);
                    });
            });
        });
    }

    private static function verificarTablaDisponible(string $tabla): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable($tabla);
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:{$tabla}";

        if (self::$tablaDisponibleCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$tablaDisponibleCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable($tabla);

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$tablaDisponibleCache[$clave] = true;
        }

        return $existe;
    }

    private function validarSoporte(UploadedFile $soporte): void
    {
        $extensiones = implode(',', ReporteDocente::EXTENSIONES_PERMITIDAS);

        $validator = Validator::make(
            ['soporte' => $soporte],
            [
                'soporte' => [
                    'required',
                    'file',
                    'mimes:'.$extensiones,
                    'max:'.ReporteDocente::MAX_TAMANO_KB,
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

        if (! in_array($extension, ReporteDocente::EXTENSIONES_PERMITIDAS, true)) {
            throw ValidationException::withMessages([
                'soporte' => 'Formato de soporte no permitido. Usa PDF, JPG, JPEG, PNG, DOC o DOCX.',
            ]);
        }

        $tamanoBytes = $soporte->getSize();

        if (is_int($tamanoBytes) && ($tamanoBytes / 1024) > ReporteDocente::MAX_TAMANO_KB) {
            throw ValidationException::withMessages([
                'soporte' => 'El archivo de soporte no puede superar los 10 MB.',
            ]);
        }
    }

    private static function claveBadgeEstudiante(int $estudianteId): string
    {
        return "reportes_docentes_badge_estudiante:{$estudianteId}";
    }
}
