<?php

namespace App\Services;

use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\Grupo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PonderacionService
{
    public const CATEGORIAS_CONFIGURACION = [
        'parcial',
        'quiz',
        'taller',
        'proyecto',
        'actividad',
        'otro',
    ];

    public const CATEGORIAS_ACTIVIDAD = [
        'taller',
        'proyecto',
        'actividad',
        'otro',
    ];

    /**
     * Resumen del estado de ponderación de un grupo sobre el 100 %.
     *
     * @return array{
     *     asignado: float,
     *     disponible: float,
     *     evaluaciones: Collection<int, Evaluacion>
     * }
     */
    public function resumenGrupo(Grupo $grupo): array
    {
        $evaluaciones = Evaluacion::query()
            ->where('grupo_id', $grupo->id)
            ->with([
                'actividad:id,titulo',
                'evaluacionDigital:id,evaluacion_id,estado',
            ])
            ->withCount([
                'calificaciones as notas_count' => fn ($query) => $query->whereNotNull('nota'),
            ])
            ->orderBy('id')
            ->get();

        $asignado = round(
            (float) $evaluaciones
                ->whereNotNull('porcentaje')
                ->sum(fn (Evaluacion $evaluacion): float => (float) $evaluacion->porcentaje),
            2
        );

        return [
            'asignado' => $asignado,
            'disponible' => max(0.0, round(100.0 - $asignado, 2)),
            'evaluaciones' => $evaluaciones,
        ];
    }

    /**
     * Porcentaje disponible en el grupo, excluyendo opcionalmente una evaluación
     * existente para evitar descontarla dos veces al editarla.
     */
    public function porcentajeDisponiblePara(
        Grupo $grupo,
        ?int $excluirEvaluacionId = null
    ): float {
        $asignado = Evaluacion::query()
            ->where('grupo_id', $grupo->id)
            ->whereNotNull('porcentaje')
            ->when(
                $excluirEvaluacionId !== null,
                fn ($query) => $query->whereKeyNot($excluirEvaluacionId)
            )
            ->sum('porcentaje');

        return max(0.0, round(100.0 - round((float) $asignado, 2), 2));
    }

    /**
     * Valida un porcentaje contra el saldo disponible del grupo.
     */
    public function validarPorcentaje(
        Grupo $grupo,
        ?float $porcentaje,
        ?int $excluirEvaluacionId = null
    ): ?float {
        if ($porcentaje === null) {
            return null;
        }

        $valor = round((float) $porcentaje, 2);

        if ($valor < 0 || $valor > 100) {
            throw ValidationException::withMessages([
                'porcentaje' => 'El porcentaje debe estar entre 0 % y 100 %.',
            ]);
        }

        $disponible = $this->porcentajeDisponiblePara($grupo, $excluirEvaluacionId);

        if ($valor > $disponible + 0.0001) {
            throw ValidationException::withMessages([
                'porcentaje' => 'El porcentaje ('
                    .$this->formatearNumero($valor)
                    .' %) supera el saldo disponible del grupo ('
                    .$this->formatearNumero($disponible)
                    .' %).',
            ]);
        }

        return $valor;
    }

    /**
     * Actualiza el porcentaje de una evaluación perteneciente al grupo.
     */
    public function actualizarPorcentaje(
        Grupo $grupo,
        int $evaluacionId,
        ?float $porcentaje
    ): Evaluacion {
        $this->asegurarGrupoEditable($grupo);

        return DB::transaction(function () use ($grupo, $evaluacionId, $porcentaje): Evaluacion {
            $grupoActual = Grupo::query()
                ->whereKey($grupo->id)
                ->lockForUpdate()
                ->firstOrFail();

            $evaluacion = Evaluacion::query()
                ->where('grupo_id', $grupoActual->id)
                ->whereKey($evaluacionId)
                ->lockForUpdate()
                ->firstOrFail();

            $porcentajeValidado = $this->validarPorcentaje(
                $grupoActual,
                $porcentaje,
                $evaluacion->id
            );

            $evaluacion->porcentaje = $porcentajeValidado;
            $evaluacion->save();

            if (
                Schema::hasTable('evaluaciones_digitales')
                && Schema::hasColumn('evaluaciones_digitales', 'porcentaje')
            ) {
                EvaluacionDigital::query()
                    ->where('evaluacion_id', $evaluacion->id)
                    ->update(['porcentaje' => $porcentajeValidado]);
            }

            return $evaluacion->fresh();
        });
    }

    /**
     * Crea múltiples evaluaciones en lote para uno o varios grupos,
     * validando el saldo individual de cada grupo de forma transaccional.
     *
     * @param  Collection<int, Grupo>  $grupos
     * @param  array<int, array{tipo: mixed, nombre: mixed, porcentaje: mixed}>  $items
     * @return Collection<int, Evaluacion>
     */
    public function crearMultiples(Collection $grupos, array $items): Collection
    {
        if ($grupos->isEmpty()) {
            throw ValidationException::withMessages([
                'grupo' => 'Selecciona al menos un grupo para configurar.',
            ]);
        }

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Agrega al menos una actividad antes de guardar.',
            ]);
        }

        $itemsNormalizados = [];
        $totalNuevo = 0.0;

        foreach ($items as $indice => $item) {
            $tipo = mb_strtolower(trim((string) ($item['tipo'] ?? '')), 'UTF-8');
            $nombre = trim((string) ($item['nombre'] ?? ''));
            $porcentajeRaw = $item['porcentaje'] ?? null;

            if (! in_array($tipo, self::CATEGORIAS_CONFIGURACION, true)) {
                throw ValidationException::withMessages([
                    "items.{$indice}.tipo" => 'La categoría debe ser Parcial, Quiz, Taller, Proyecto, Actividad u Otro.',
                ]);
            }

            if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 255) {
                throw ValidationException::withMessages([
                    "items.{$indice}.nombre" => 'El nombre es obligatorio y admite hasta 255 caracteres.',
                ]);
            }

            if ($porcentajeRaw === null || $porcentajeRaw === '' || ! is_numeric($porcentajeRaw)) {
                throw ValidationException::withMessages([
                    "items.{$indice}.porcentaje" => 'Selecciona un porcentaje válido.',
                ]);
            }

            $porcentaje = round((float) $porcentajeRaw, 2);

            if ($porcentaje < 0 || $porcentaje > 100) {
                throw ValidationException::withMessages([
                    "items.{$indice}.porcentaje" => 'El porcentaje debe estar entre 0 % y 100 %.',
                ]);
            }

            $totalNuevo = round($totalNuevo + $porcentaje, 2);

            $itemsNormalizados[] = [
                'tipo' => $tipo,
                'nombre' => $nombre,
                'porcentaje' => $porcentaje,
            ];
        }

        foreach ($grupos as $grupoObjetivo) {
            if ($grupoObjetivo instanceof Grupo) {
                $this->asegurarGrupoEditable($grupoObjetivo);
            }
        }

        return DB::transaction(function () use ($grupos, $itemsNormalizados, $totalNuevo): Collection {
            $grupoIds = $grupos->pluck('id')->unique()->values();

            $gruposBloqueados = Grupo::query()
                ->with('materia')
                ->whereIn('id', $grupoIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $creadas = collect();

            foreach ($gruposBloqueados as $grupo) {
                $disponible = $this->porcentajeDisponiblePara($grupo);

                if ($totalNuevo > $disponible + 0.0001) {
                    $nombreGrupo = $grupo->materia?->nombre ?? "Grupo #{$grupo->id}";

                    throw ValidationException::withMessages([
                        'porcentaje' => "La suma configurada ({$this->formatearNumero($totalNuevo)} %) supera el saldo disponible ({$this->formatearNumero($disponible)} %) en {$nombreGrupo}.",
                    ]);
                }

                foreach ($itemsNormalizados as $item) {
                    $creadas->push(Evaluacion::create([
                        'grupo_id' => $grupo->id,
                        'nombre' => $item['nombre'],
                        'tipo' => $item['tipo'],
                        'porcentaje' => $item['porcentaje'],
                    ]));
                }
            }

            return $creadas;
        });
    }

    /**
     * Evaluaciones configuradas del grupo aún sin evaluación digital ni actividad vinculada
     * (excepto la evaluación indicada si se está editando un borrador ya vinculado).
     *
     * @return Collection<int, Evaluacion>
     */
    public function evaluacionesDisponiblesParaQuizParcial(
        Grupo $grupo,
        ?int $incluirEvaluacionId = null,
        ?string $categoria = null
    ): Collection {
        $categoriaNormalizada = $categoria !== null
            ? mb_strtolower(trim($categoria), 'UTF-8')
            : null;

        return Evaluacion::query()
            ->where('grupo_id', $grupo->id)
            ->whereIn('tipo', self::CATEGORIAS_CONFIGURACION)
            ->when(
                $categoriaNormalizada !== null
                && $categoriaNormalizada !== ''
                && $categoriaNormalizada !== 'todas'
                && in_array($categoriaNormalizada, self::CATEGORIAS_CONFIGURACION, true),
                fn ($query) => $query->where('tipo', $categoriaNormalizada)
            )
            ->where(function ($query) use ($incluirEvaluacionId): void {
                $query->where(function ($disponible): void {
                    $disponible->whereNull('actividad_id')
                        ->whereDoesntHave('evaluacionDigital');
                });

                if ($incluirEvaluacionId !== null) {
                    $query->orWhere('id', $incluirEvaluacionId);
                }
            })
            ->orderBy('id')
            ->get();
    }

    /**
     * Evaluaciones de una categoría de actividad (taller, proyecto, actividad, otro)
     * del grupo aún sin actividad ni evaluación digital vinculada.
     *
     * @return Collection<int, Evaluacion>
     */
    public function evaluacionesDisponiblesParaActividad(
        Grupo $grupo,
        string $categoria,
        ?int $incluirEvaluacionId = null
    ): Collection {
        $categoriaNormalizada = mb_strtolower(trim($categoria), 'UTF-8');

        if (! in_array($categoriaNormalizada, self::CATEGORIAS_ACTIVIDAD, true)) {
            return collect();
        }

        return Evaluacion::query()
            ->where('grupo_id', $grupo->id)
            ->where('tipo', $categoriaNormalizada)
            ->where(function ($query) use ($incluirEvaluacionId): void {
                $query->where(function ($disponible): void {
                    $disponible->whereNull('actividad_id')
                        ->whereDoesntHave('evaluacionDigital');
                });

                if ($incluirEvaluacionId !== null) {
                    $query->orWhere('id', $incluirEvaluacionId);
                }
            })
            ->orderBy('id')
            ->get();
    }

    /**
     * Evaluaciones de tipo taller del grupo aún sin actividad vinculada
     * (excepto la evaluación indicada si se está editando un taller ya vinculado).
     *
     * @return Collection<int, Evaluacion>
     */
    public function evaluacionesDisponiblesParaTaller(
        Grupo $grupo,
        ?int $incluirEvaluacionId = null
    ): Collection {
        return $this->evaluacionesDisponiblesParaActividad($grupo, 'taller', $incluirEvaluacionId);
    }

    /**
     * Elimina una evaluación del grupo protegiendo evaluaciones digitales publicadas
     * y desvinculando borradores digitales antes de borrar.
     */
    public function eliminarEvaluacion(Grupo $grupo, int $evaluacionId): void
    {
        $this->asegurarGrupoEditable($grupo);

        DB::transaction(function () use ($grupo, $evaluacionId): void {
            $evaluacion = Evaluacion::query()
                ->where('grupo_id', $grupo->id)
                ->whereKey($evaluacionId)
                ->lockForUpdate()
                ->first();

            if ($evaluacion === null) {
                return;
            }

            if (Schema::hasTable('evaluaciones_digitales')) {
                $tienePublicada = EvaluacionDigital::query()
                    ->where('evaluacion_id', $evaluacion->id)
                    ->where('estado', EvaluacionDigital::ESTADO_PUBLICADA)
                    ->exists();

                if ($tienePublicada) {
                    throw ValidationException::withMessages([
                        'eliminarEvaluacion' => 'No se puede eliminar esta evaluación porque tiene una publicación digital vinculada.',
                    ]);
                }

                EvaluacionDigital::query()
                    ->where('evaluacion_id', $evaluacion->id)
                    ->where('estado', EvaluacionDigital::ESTADO_BORRADOR)
                    ->update(['evaluacion_id' => null]);
            }

            $evaluacion->delete();
        });
    }

    private function asegurarGrupoEditable(Grupo $grupo): void
    {
        if (! $grupo->esEditable()) {
            throw ValidationException::withMessages([
                'periodo' => 'El período está cerrado en modo solo lectura. No se pueden modificar las ponderaciones de este grupo.',
            ]);
        }
    }

    private function formatearNumero(float $valor): string
    {
        return fmod($valor, 1.0) === 0.0
            ? (string) (int) $valor
            : number_format($valor, 2, '.', '');
    }
}
