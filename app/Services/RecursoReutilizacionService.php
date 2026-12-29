<?php

namespace App\Services;

use App\Models\Actividad;
use App\Models\Docente;
use App\Models\EvaluacionDigital;
use App\Models\EvaluacionDigitalOpcion;
use App\Models\EvaluacionDigitalPregunta;
use App\Models\Grupo;
use App\Models\GuiaEstudio;
use App\Models\GuiaEstudioTemario;
use App\Models\Periodo;
use App\Models\RecursoReutilizacion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class RecursoReutilizacionService
{
    /**
     * @var array<string, bool>
     */
    private static array $cacheEsquema = [];

    public static function tablaDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('recurso_reutilizaciones');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:recurso_reutilizaciones";

        if (array_key_exists($clave, self::$cacheEsquema)) {
            return self::$cacheEsquema[$clave];
        }

        $enCache = Cache::get($clave);
        if (is_bool($enCache)) {
            self::$cacheEsquema[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable('recurso_reutilizaciones');
        Cache::put($clave, $existe, $existe ? now()->addHours(12) : now()->addSeconds(30));
        self::$cacheEsquema[$clave] = $existe;

        return $existe;
    }

    public static function resetCacheTablas(): void
    {
        self::$cacheEsquema = [];
        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        Cache::forget("schema_has_table:{$connection}:{$schema}:recurso_reutilizaciones");
    }

    /**
     * Lista períodos activos destino (excluyendo opcionalmente el período consultado) con sus asignaturas.
     *
     * @return array<int, array{id: int, etiqueta: string, grupos: array<int, array{id: int, materia_id: int, nombre: string, ciclo: string}>}>
     */
    public function listarDestinosActivos(Docente $docente, ?int $excluirPeriodoId = null): array
    {
        if (! PeriodoService::tablaDisponible() || ! Grupo::columnaPeriodoDisponible()) {
            return [];
        }

        $periodos = Periodo::query()
            ->delDocente((int) $docente->id)
            ->activos()
            ->when($excluirPeriodoId !== null, static fn ($q) => $q->where('id', '!=', $excluirPeriodoId))
            ->orderByDesc('anio')
            ->orderByDesc('clases_inicio')
            ->orderByDesc('id')
            ->get();

        if ($periodos->isEmpty()) {
            return [];
        }

        $gruposPorPeriodo = Grupo::query()
            ->where('docente_id', (int) $docente->id)
            ->whereIn('periodo_id', $periodos->pluck('id')->all())
            ->with(['materia', 'periodo'])
            ->orderBy('id')
            ->get()
            ->groupBy('periodo_id');

        return $periodos->map(static function (Periodo $periodo) use ($gruposPorPeriodo): array {
            $grupos = $gruposPorPeriodo->get($periodo->id, collect())
                ->map(static fn (Grupo $g): array => [
                    'id' => (int) $g->id,
                    'materia_id' => (int) $g->materia_id,
                    'nombre' => trim((string) ($g->materia?->nombre ?? 'Asignatura')),
                    'ciclo' => $g->etiquetaCiclo(),
                ])
                ->sortBy(static fn (array $item): string => mb_strtolower($item['nombre'], 'UTF-8'))
                ->values()
                ->all();

            return [
                'id' => (int) $periodo->id,
                'etiqueta' => $periodo->etiquetaCicloAcademico(),
                'grupos' => $grupos,
            ];
        })->values()->all();
    }

    /**
     * Retorna un mapa [origen_id => ['Reutilizado en Semestre 1 — 2027', ...]].
     *
     * @param  array<int, int>  $origenIds
     * @return array<int, array<int, string>>
     */
    public function mapaEtiquetasPorOrigen(int $docenteId, string $tipo, array $origenIds): array
    {
        if ($origenIds === [] || ! self::tablaDisponible()) {
            return [];
        }

        $registros = RecursoReutilizacion::query()
            ->where('docente_id', $docenteId)
            ->where('recurso_tipo', $tipo)
            ->whereIn('origen_id', array_values(array_unique(array_map('intval', $origenIds))))
            ->with('periodoDestino')
            ->orderBy('id')
            ->get();

        $mapa = [];

        foreach ($registros as $reg) {
            if (! $reg->periodoDestino) {
                continue;
            }

            $etiqueta = 'Reutilizado en '.$reg->periodoDestino->etiquetaCicloAcademico();
            $oid = (int) $reg->origen_id;

            if (! isset($mapa[$oid]) || ! in_array($etiqueta, $mapa[$oid], true)) {
                $mapa[$oid][] = $etiqueta;
            }
        }

        return $mapa;
    }

    /**
     * Reutiliza una actividad sin duplicar el archivo físico.
     *
     * @throws ValidationException
     */
    public function reutilizarActividad(
        Docente $docente,
        int $actividadId,
        int $periodoDestinoId,
        int $grupoDestinoId,
        ?string $fechaLimite = null,
        ?string $horaLimite = '23:59'
    ): Actividad {
        $this->asegurarTablaDisponible();

        $docenteId = (int) $docente->id;
        $origen = Actividad::query()
            ->with('grupo')
            ->whereHas('grupo', static fn ($q) => $q->where('docente_id', $docenteId))
            ->find($actividadId);

        if (! $origen) {
            throw ValidationException::withMessages([
                'reutilizar' => 'La actividad seleccionada no existe o no te pertenece.',
            ]);
        }

        [$periodoDestino, $grupoDestino] = $this->validarDestinoActivo($docenteId, $periodoDestinoId, $grupoDestinoId);

        $yaExiste = RecursoReutilizacion::query()
            ->where('recurso_tipo', RecursoReutilizacion::TIPO_ACTIVIDAD)
            ->where('origen_id', (int) $origen->id)
            ->where('periodo_destino_id', (int) $periodoDestino->id)
            ->where('grupo_destino_id', (int) $grupoDestino->id)
            ->exists();

        if ($yaExiste) {
            throw ValidationException::withMessages([
                'reutilizar' => 'Esta actividad ya fue reutilizada en esa asignatura para el ciclo seleccionado.',
            ]);
        }

        if ($fechaLimite !== null && trim($fechaLimite) !== '') {
            try {
                $fechaGuardar = Carbon::parse(trim($fechaLimite), 'America/Bogota')->toDateString();
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'reutilizar' => 'La fecha límite ingresada no es válida.',
                ]);
            }
        } else {
            $fechaGuardar = Carbon::now('America/Bogota')->addDays(7)->toDateString();
        }

        if ($horaLimite !== null && trim($horaLimite) !== '') {
            $horaLimpia = trim($horaLimite);
            if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $horaLimpia) !== 1) {
                throw ValidationException::withMessages([
                    'reutilizar' => 'La hora límite ingresada no es válida.',
                ]);
            }

            $horaGuardar = substr($horaLimpia, 0, 5);
        } else {
            $horaGuardar = '23:59';
        }

        return DB::transaction(function () use (
            $docenteId,
            $origen,
            $periodoDestino,
            $grupoDestino,
            $fechaGuardar,
            $horaGuardar
        ): Actividad {
            $nueva = Actividad::query()->create([
                'grupo_id' => (int) $grupoDestino->id,
                'tipo' => (string) $origen->tipo,
                'titulo' => (string) $origen->titulo,
                'descripcion' => $origen->descripcion,
                'fecha_limite' => $fechaGuardar,
                'hora_limite' => $horaGuardar,
                'archivo' => $origen->archivo,
                'mensaje_docente' => $origen->mensaje_docente,
                'es_individual' => false,
            ]);

            RecursoReutilizacion::query()->create([
                'docente_id' => $docenteId,
                'recurso_tipo' => RecursoReutilizacion::TIPO_ACTIVIDAD,
                'origen_id' => (int) $origen->id,
                'destino_id' => (int) $nueva->id,
                'periodo_origen_id' => $origen->grupo?->periodo_id !== null ? (int) $origen->grupo->periodo_id : null,
                'periodo_destino_id' => (int) $periodoDestino->id,
                'grupo_destino_id' => (int) $grupoDestino->id,
            ]);

            return $nueva;
        });
    }

    /**
     * Reutiliza un quiz o parcial digital como borrador limpio, sin duplicar archivos físicos.
     *
     * @throws ValidationException
     */
    public function reutilizarEvaluacionDigital(
        Docente $docente,
        int $evaluacionDigitalId,
        int $periodoDestinoId,
        int $grupoDestinoId
    ): EvaluacionDigital {
        $this->asegurarTablaDisponible();

        $docenteId = (int) $docente->id;
        $origen = EvaluacionDigital::query()
            ->with(['grupo', 'preguntas.opciones'])
            ->whereHas('grupo', static fn ($q) => $q->where('docente_id', $docenteId))
            ->find($evaluacionDigitalId);

        if (! $origen) {
            throw ValidationException::withMessages([
                'reutilizar' => 'La evaluación seleccionada no existe o no te pertenece.',
            ]);
        }

        [$periodoDestino, $grupoDestino] = $this->validarDestinoActivo($docenteId, $periodoDestinoId, $grupoDestinoId);

        $yaExiste = RecursoReutilizacion::query()
            ->where('recurso_tipo', RecursoReutilizacion::TIPO_EVALUACION_DIGITAL)
            ->where('origen_id', (int) $origen->id)
            ->where('periodo_destino_id', (int) $periodoDestino->id)
            ->where('grupo_destino_id', (int) $grupoDestino->id)
            ->exists();

        if ($yaExiste) {
            throw ValidationException::withMessages([
                'reutilizar' => 'Este quiz o parcial ya fue reutilizado en esa asignatura para el ciclo seleccionado.',
            ]);
        }

        $hoy = Carbon::now('America/Bogota')->toDateString();
        $horaInicioGuardar = ($origen->hora_inicio !== null && trim((string) $origen->hora_inicio) !== '')
            ? (string) $origen->hora_inicio
            : '08:00:00';
        $horaFinGuardar = ($origen->hora_fin !== null && trim((string) $origen->hora_fin) !== '')
            ? (string) $origen->hora_fin
            : '09:00:00';

        return DB::transaction(function () use (
            $docenteId,
            $origen,
            $periodoDestino,
            $grupoDestino,
            $hoy,
            $horaInicioGuardar,
            $horaFinGuardar
        ): EvaluacionDigital {
            $nueva = EvaluacionDigital::query()->create([
                'grupo_id' => (int) $grupoDestino->id,
                'evaluacion_id' => null,
                'tipo' => (string) $origen->tipo,
                'parcial' => $origen->parcial,
                'porcentaje' => null,
                'titulo' => (string) $origen->titulo,
                'modalidad' => (string) $origen->modalidad,
                'fecha' => $hoy,
                'hora_inicio' => $horaInicioGuardar,
                'hora_fin' => $horaFinGuardar,
                'archivo' => $origen->archivo,
                'estado' => EvaluacionDigital::ESTADO_BORRADOR,
                'publicada_at' => null,
                'generada_por_ia' => (bool) $origen->generada_por_ia,
                'imagenes_adjuntas' => $origen->imagenes_adjuntas,
            ]);

            foreach ($origen->preguntas as $preguntaOrigen) {
                $preguntaNueva = EvaluacionDigitalPregunta::query()->create([
                    'evaluacion_digital_id' => (int) $nueva->id,
                    'orden' => (int) $preguntaOrigen->orden,
                    'tipo' => (string) $preguntaOrigen->tipo,
                    'enunciado' => (string) $preguntaOrigen->enunciado,
                    'recurso_visual' => $preguntaOrigen->recurso_visual,
                ]);

                foreach ($preguntaOrigen->opciones as $opcionOrigen) {
                    EvaluacionDigitalOpcion::query()->create([
                        'pregunta_id' => (int) $preguntaNueva->id,
                        'texto' => (string) $opcionOrigen->texto,
                        'es_correcta' => (bool) $opcionOrigen->es_correcta,
                        'orden' => (int) ($opcionOrigen->orden ?? 0),
                    ]);
                }
            }

            RecursoReutilizacion::query()->create([
                'docente_id' => $docenteId,
                'recurso_tipo' => RecursoReutilizacion::TIPO_EVALUACION_DIGITAL,
                'origen_id' => (int) $origen->id,
                'destino_id' => (int) $nueva->id,
                'periodo_origen_id' => $origen->grupo?->periodo_id !== null ? (int) $origen->grupo->periodo_id : null,
                'periodo_destino_id' => (int) $periodoDestino->id,
                'grupo_destino_id' => (int) $grupoDestino->id,
            ]);

            return $nueva;
        });
    }

    /**
     * Reutiliza una guía de estudio sin duplicar archivos físicos ni imágenes.
     *
     * @throws ValidationException
     */
    public function reutilizarGuiaEstudio(
        Docente $docente,
        int $guiaId,
        int $periodoDestinoId,
        int $grupoDestinoId,
        bool $publicarInmediatamente = false
    ): GuiaEstudio {
        $this->asegurarTablaDisponible();

        $docenteId = (int) $docente->id;
        $origen = GuiaEstudio::query()
            ->with(['grupo', 'temario'])
            ->where('docente_id', $docenteId)
            ->find($guiaId);

        if (! $origen) {
            throw ValidationException::withMessages([
                'reutilizar' => 'La guía de estudio seleccionada no existe o no te pertenece.',
            ]);
        }

        [$periodoDestino, $grupoDestino] = $this->validarDestinoActivo($docenteId, $periodoDestinoId, $grupoDestinoId);

        $yaExiste = RecursoReutilizacion::query()
            ->where('recurso_tipo', RecursoReutilizacion::TIPO_GUIA_ESTUDIO)
            ->where('origen_id', (int) $origen->id)
            ->where('periodo_destino_id', (int) $periodoDestino->id)
            ->where('grupo_destino_id', (int) $grupoDestino->id)
            ->exists();

        if ($yaExiste) {
            throw ValidationException::withMessages([
                'reutilizar' => 'Esta guía de estudio ya fue reutilizada en esa asignatura para el ciclo seleccionado.',
            ]);
        }

        $ahora = Carbon::now('America/Bogota');

        return DB::transaction(function () use (
            $docenteId,
            $origen,
            $periodoDestino,
            $grupoDestino,
            $publicarInmediatamente,
            $ahora
        ): GuiaEstudio {
            $nueva = GuiaEstudio::query()->create([
                'grupo_id' => (int) $grupoDestino->id,
                'docente_id' => $docenteId,
                'titulo' => (string) $origen->titulo,
                'descripcion' => $origen->descripcion,
                'contenido_documento' => $origen->contenido_documento,
                'imagenes_adjuntas' => $origen->imagenes_adjuntas,
                'tema' => ($origen->tema !== null && trim((string) $origen->tema) !== '') ? (string) $origen->tema : 'General',
                'tipo_recurso' => (string) $origen->tipo_recurso,
                'archivo' => $origen->archivo,
                'archivo_nombre' => $origen->archivo_nombre,
                'archivo_extension' => $origen->archivo_extension,
                'archivo_tamano' => $origen->archivo_tamano,
                'url_externa' => $origen->url_externa,
                'enlaces' => $origen->enlaces,
                'estado' => $publicarInmediatamente ? GuiaEstudio::ESTADO_PUBLICADA : GuiaEstudio::ESTADO_BORRADOR,
                'estado_anterior' => null,
                'es_individual' => false,
                'generada_por_ia' => (bool) $origen->generada_por_ia,
                'envio_at' => $ahora,
                'publicacion_programada' => false,
                'programada_at' => null,
                'publicada_at' => $publicarInmediatamente ? $ahora : null,
                'archivada_at' => null,
            ]);

            if ($origen->temario && GuiaEstudioService::tablaTemariosDisponible()) {
                GuiaEstudioTemario::query()->create([
                    'guia_estudio_id' => (int) $nueva->id,
                    'docente_id' => $docenteId,
                    'conversacion_id' => $origen->temario->conversacion_id,
                    'resumen' => $origen->temario->resumen,
                    'enfoque' => $origen->temario->enfoque,
                    'unidades' => is_array($origen->temario->unidades) ? $origen->temario->unidades : [],
                    'unidades_count' => (int) ($origen->temario->unidades_count ?? 0),
                    'temas_count' => (int) ($origen->temario->temas_count ?? 0),
                    'horas_estimadas' => $origen->temario->horas_estimadas,
                    'generado_por_ia' => (bool) $origen->temario->generado_por_ia,
                    'generado_at' => $origen->temario->generado_at,
                ]);
            }

            RecursoReutilizacion::query()->create([
                'docente_id' => $docenteId,
                'recurso_tipo' => RecursoReutilizacion::TIPO_GUIA_ESTUDIO,
                'origen_id' => (int) $origen->id,
                'destino_id' => (int) $nueva->id,
                'periodo_origen_id' => $origen->grupo?->periodo_id !== null ? (int) $origen->grupo->periodo_id : null,
                'periodo_destino_id' => (int) $periodoDestino->id,
                'grupo_destino_id' => (int) $grupoDestino->id,
            ]);

            return $nueva;
        });
    }

    public function eliminarVinculosDeDestino(string $tipo, int $destinoId): void
    {
        if (! self::tablaDisponible()) {
            return;
        }

        RecursoReutilizacion::query()
            ->where('recurso_tipo', $tipo)
            ->where('destino_id', $destinoId)
            ->delete();
    }

    public static function archivoActividadCompartido(string $ruta, ?int $ignorarId = null): bool
    {
        $rutaLimpia = trim($ruta);
        if ($rutaLimpia === '') {
            return false;
        }

        return Actividad::query()
            ->where('archivo', $rutaLimpia)
            ->when($ignorarId !== null, static fn ($q) => $q->where('id', '!=', $ignorarId))
            ->exists();
    }

    public static function archivoEvaluacionCompartido(string $ruta, ?int $ignorarId = null): bool
    {
        $rutaLimpia = trim($ruta);
        if ($rutaLimpia === '') {
            return false;
        }

        return EvaluacionDigital::query()
            ->where('archivo', $rutaLimpia)
            ->when($ignorarId !== null, static fn ($q) => $q->where('id', '!=', $ignorarId))
            ->exists();
    }

    public static function archivoGuiaCompartido(string $ruta, ?int $ignorarId = null): bool
    {
        $rutaLimpia = trim($ruta);
        if ($rutaLimpia === '') {
            return false;
        }

        return GuiaEstudio::query()
            ->where('archivo', $rutaLimpia)
            ->when($ignorarId !== null, static fn ($q) => $q->where('id', '!=', $ignorarId))
            ->exists();
    }

    public static function imagenGuiaCompartida(string $ruta, ?int $ignorarId = null): bool
    {
        $rutaLimpia = trim($ruta);
        if ($rutaLimpia === '' || ! GuiaEstudioService::columnaImagenesAdjuntasDisponible()) {
            return false;
        }

        $guias = GuiaEstudio::query()
            ->whereNotNull('imagenes_adjuntas')
            ->when($ignorarId !== null, static fn ($q) => $q->where('id', '!=', $ignorarId))
            ->get(['id', 'imagenes_adjuntas']);

        foreach ($guias as $guia) {
            foreach ($guia->imagenesAdjuntasLista() as $img) {
                if ($img['ruta'] === $rutaLimpia) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function imagenEvaluacionCompartida(string $ruta, ?int $ignorarId = null): bool
    {
        $rutaLimpia = trim($ruta);
        if ($rutaLimpia === '' || ! EvaluacionesDigitalesService::columnaImagenesAdjuntasDisponible()) {
            return false;
        }

        $evaluaciones = EvaluacionDigital::query()
            ->whereNotNull('imagenes_adjuntas')
            ->when($ignorarId !== null, static fn ($q) => $q->where('id', '!=', $ignorarId))
            ->get(['id', 'imagenes_adjuntas']);

        foreach ($evaluaciones as $evaluacion) {
            foreach ($evaluacion->imagenesAdjuntasLista() as $img) {
                if ($img['ruta'] === $rutaLimpia) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array{0: Periodo, 1: Grupo}
     *
     * @throws ValidationException
     */
    private function validarDestinoActivo(int $docenteId, int $periodoDestinoId, int $grupoDestinoId): array
    {
        $periodo = Periodo::query()
            ->delDocente($docenteId)
            ->whereKey($periodoDestinoId)
            ->first();

        if (! $periodo || ! $periodo->estaActivo()) {
            throw ValidationException::withMessages([
                'reutilizar' => 'El ciclo destino debe estar activo para recibir recursos reutilizados.',
            ]);
        }

        $grupo = Grupo::query()
            ->where('docente_id', $docenteId)
            ->whereKey($grupoDestinoId)
            ->first();

        if (! $grupo || (Grupo::columnaPeriodoDisponible() && (int) $grupo->periodo_id !== (int) $periodo->id)) {
            throw ValidationException::withMessages([
                'reutilizar' => 'La asignatura destino no pertenece al ciclo seleccionado.',
            ]);
        }

        return [$periodo, $grupo];
    }

    /**
     * @throws ValidationException
     */
    private function asegurarTablaDisponible(): void
    {
        if (! self::tablaDisponible()) {
            throw ValidationException::withMessages([
                'reutilizar' => 'La tabla de reutilización de recursos aún no está disponible. Ejecuta las migraciones pendientes.',
            ]);
        }
    }
}
