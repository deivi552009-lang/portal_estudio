<?php

namespace App\Services;

use App\Models\Docente;
use App\Models\Grupo;
use App\Models\Periodo;
use Illuminate\Support\Collection;

class ContextoPeriodoDocenteService
{
    public const SESSION_ANIO = 'docente_filtro_anio';

    public const SESSION_PERIODO_ID = 'docente_filtro_periodo_id';

    /**
     * Resuelve el año y período/ciclo seleccionados para el docente,
     * manteniendo persistencia en sesión y compatibilidad cuando aún no existen períodos.
     *
     * @return array{
     *     tiene_periodos: bool,
     *     anios: array<int, int>,
     *     periodos_todos: Collection<int, Periodo>,
     *     periodos_opciones: array<int, array{id: int, anio: int, nombre: string, etiqueta: string, activo: bool, solo_lectura: bool}>,
     *     anio_seleccionado: ?int,
     *     periodo_seleccionado_id: ?int,
     *     periodo_seleccionado: ?Periodo,
     *     periodo_etiqueta: string,
     *     solo_lectura: bool,
     *     permite_nivelaciones: bool,
     *     nota_minima_aprobatoria: float
     * }
     */
    public function resolverContexto(
        Docente $docente,
        ?int $anioSolicitado = null,
        ?int $periodoSolicitadoId = null,
        bool $persistir = true
    ): array {
        if (! PeriodoService::tablaDisponible()) {
            return $this->contextoVacio();
        }

        $periodos = Periodo::query()
            ->delDocente((int) $docente->id)
            ->orderByDesc('anio')
            ->orderByDesc('activo')
            ->orderByDesc('clases_inicio')
            ->orderByDesc('id')
            ->get();

        if ($periodos->isEmpty()) {
            return $this->contextoVacio();
        }

        $anios = $periodos
            ->pluck('anio')
            ->map(static fn ($anio): int => (int) $anio)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        $periodoSesionId = session(self::SESSION_PERIODO_ID);
        $anioSesion = session(self::SESSION_ANIO);

        $periodoSeleccionado = null;

        if ($periodoSolicitadoId !== null) {
            $periodoSeleccionado = $periodos->firstWhere('id', $periodoSolicitadoId);
        }

        if (! $periodoSeleccionado && $anioSolicitado !== null && in_array($anioSolicitado, $anios, true)) {
            $delAnio = $periodos
                ->filter(static fn (Periodo $p): bool => (int) $p->anio === $anioSolicitado)
                ->values();

            $periodoSeleccionado = $delAnio->firstWhere('activo', true) ?? $delAnio->first();
        }

        if (! $periodoSeleccionado && is_numeric($periodoSesionId)) {
            $periodoSeleccionado = $periodos->firstWhere('id', (int) $periodoSesionId);
        }

        if (! $periodoSeleccionado && is_numeric($anioSesion) && in_array((int) $anioSesion, $anios, true)) {
            $delAnioSesion = $periodos
                ->filter(static fn (Periodo $p): bool => (int) $p->anio === (int) $anioSesion)
                ->values();

            $periodoSeleccionado = $delAnioSesion->firstWhere('activo', true) ?? $delAnioSesion->first();
        }

        if (! $periodoSeleccionado) {
            $periodoSeleccionado = $periodos->firstWhere('activo', true) ?? $periodos->first();
        }

        $anioSeleccionado = $periodoSeleccionado
            ? (int) $periodoSeleccionado->anio
            : ($anios[0] ?? null);

        $opciones = $periodos
            ->filter(static fn (Periodo $p): bool => (int) $p->anio === $anioSeleccionado)
            ->sort(static function (Periodo $a, Periodo $b): int {
                if ((bool) $a->activo !== (bool) $b->activo) {
                    return $a->activo ? -1 : 1;
                }

                $cmpInicio = strcmp(
                    (string) ($b->clases_inicio?->toDateString() ?? ''),
                    (string) ($a->clases_inicio?->toDateString() ?? '')
                );

                return $cmpInicio !== 0 ? $cmpInicio : ((int) $b->id <=> (int) $a->id);
            })
            ->map(static fn (Periodo $p): array => [
                'id' => (int) $p->id,
                'anio' => (int) $p->anio,
                'nombre' => (string) $p->nombre,
                'etiqueta' => $p->etiquetaFiltro(),
                'activo' => $p->estaActivo(),
                'solo_lectura' => $p->estaCerrado(),
            ])
            ->values()
            ->all();

        if ($persistir && $periodoSeleccionado) {
            session([
                self::SESSION_ANIO => (int) $periodoSeleccionado->anio,
                self::SESSION_PERIODO_ID => (int) $periodoSeleccionado->id,
            ]);
        }

        return [
            'tiene_periodos' => true,
            'anios' => $anios,
            'periodos_todos' => $periodos,
            'periodos_opciones' => $opciones,
            'anio_seleccionado' => $anioSeleccionado,
            'periodo_seleccionado_id' => $periodoSeleccionado ? (int) $periodoSeleccionado->id : null,
            'periodo_seleccionado' => $periodoSeleccionado,
            'periodo_etiqueta' => $periodoSeleccionado ? $periodoSeleccionado->etiquetaFiltro() : '',
            'solo_lectura' => $periodoSeleccionado ? $periodoSeleccionado->estaCerrado() : false,
            'permite_nivelaciones' => $periodoSeleccionado ? $periodoSeleccionado->permiteNivelaciones() : false,
            'nota_minima_aprobatoria' => $periodoSeleccionado ? $periodoSeleccionado->notaMinimaAprobatoria() : 3.0,
        ];
    }

    /**
     * Alinea la sesión de filtro con el período al que pertenece un grupo abierto directamente.
     *
     * @return array<string, mixed>
     */
    public function sincronizarDesdeGrupo(Docente $docente, Grupo $grupo): array
    {
        if (Grupo::columnaPeriodoDisponible() && $grupo->periodo_id !== null) {
            return $this->resolverContexto(
                $docente,
                null,
                (int) $grupo->periodo_id,
                true
            );
        }

        return $this->resolverContexto($docente, null, null, true);
    }

    /**
     * Retorna los IDs de grupos del docente que pertenecen al período indicado.
     * Si $periodoId es null, devuelve todos los grupos del docente.
     *
     * @return array<int, int>
     */
    public function grupoIdsDePeriodo(Docente $docente, ?int $periodoId): array
    {
        $query = Grupo::query()->where('docente_id', (int) $docente->id);

        if ($periodoId !== null && Grupo::columnaPeriodoDisponible()) {
            $query->where('periodo_id', $periodoId);
        }

        return $query->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function contextoVacio(): array
    {
        return [
            'tiene_periodos' => false,
            'anios' => [],
            'periodos_todos' => collect(),
            'periodos_opciones' => [],
            'anio_seleccionado' => null,
            'periodo_seleccionado_id' => null,
            'periodo_seleccionado' => null,
            'periodo_etiqueta' => '',
            'solo_lectura' => false,
            'permite_nivelaciones' => false,
            'nota_minima_aprobatoria' => 3.0,
        ];
    }
}
