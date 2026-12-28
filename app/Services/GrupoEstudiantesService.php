<?php

namespace App\Services;

use App\Models\ConfiguracionCobro;
use App\Models\Estudiante;
use App\Models\Grupo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GrupoEstudiantesService
{
    public function cobrosActivoParaDocente(int $docenteId): bool
    {
        if ($docenteId <= 0 || ! CobrosService::tablasDisponibles()) {
            return false;
        }

        return (bool) (ConfiguracionCobro::query()
            ->where('docente_id', $docenteId)
            ->value('modulo_activo') ?? false);
    }

    /**
     * @param  array<int, int>  $estudianteIds
     * @return array<int, bool>
     */
    public function mapaEstudiantesMatriculados(int $docenteId, array $estudianteIds, ?int $periodoId = null): array
    {
        if ($estudianteIds === [] || ! $this->cobrosActivoParaDocente($docenteId)) {
            return [];
        }

        $cobrosService = app(CobrosService::class);
        $mapa = [];

        foreach ($estudianteIds as $estudianteId) {
            $id = (int) $estudianteId;
            if ($id > 0) {
                $mapa[$id] = $cobrosService->estudianteEstaMatriculado($docenteId, $id, $periodoId);
            }
        }

        return $mapa;
    }

    /**
     * Buscar estudiantes registrados.
     */
    public function buscarEstudiantes(string $busqueda = '')
    {
        $busqueda = trim($busqueda);

        return Estudiante::query()
            ->with('user')
            ->whereHas('user.role', function ($query) {
                $query->where('nombre', 'Estudiante');
            })
            ->when($busqueda !== '', function ($query) use ($busqueda) {
                $operadorLike = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

                $query->whereHas('user', function ($q) use ($busqueda, $operadorLike) {
                    $q->where(function ($subQuery) use ($busqueda, $operadorLike) {
                        $subQuery
                            ->where('name', $operadorLike, "%{$busqueda}%")
                            ->orWhere('email', $operadorLike, "%{$busqueda}%");
                    });
                });
            })
            ->orderBy('id')
            ->limit(20)
            ->get();
    }

    /**
     * Agregar un estudiante al grupo.
     *
     * @throws ValidationException
     */
    public function agregarEstudiante(
        Grupo $grupo,
        int $estudianteId
    ): void {
        if (! $grupo->esEditable()) {
            throw ValidationException::withMessages([
                'agregarEstudiante' => 'El período está cerrado en modo solo lectura. No se pueden agregar estudiantes al grupo.',
            ]);
        }

        $estudiante = Estudiante::query()
            ->whereKey($estudianteId)
            ->whereHas('user.role', function ($query) {
                $query->where('nombre', 'Estudiante');
            })
            ->firstOrFail();

        $periodoGrupoId = Grupo::columnaPeriodoDisponible() && $grupo->periodo_id !== null
            ? (int) $grupo->periodo_id
            : null;

        if (
            $this->cobrosActivoParaDocente((int) $grupo->docente_id)
            && ! app(CobrosService::class)->estudianteEstaMatriculado((int) $grupo->docente_id, (int) $estudiante->id, $periodoGrupoId)
        ) {
            throw ValidationException::withMessages([
                'agregarEstudiante' => $periodoGrupoId !== null
                    ? 'No se puede agregar a este estudiante porque no se encuentra matriculado para este ciclo en Cobros y Pagos.'
                    : 'No se puede agregar a este estudiante porque no se encuentra matriculado en Cobros y Pagos.',
            ]);
        }

        $grupo->estudiantes()->syncWithoutDetaching([
            $estudiante->id,
        ]);
    }

    /**
     * Quitar un estudiante del grupo.
     *
     * Solo elimina la relación en grupo_estudiante.
     */
    public function quitarEstudiante(
        Grupo $grupo,
        int $estudianteId
    ): void {
        if (! $grupo->esEditable()) {
            throw ValidationException::withMessages([
                'quitarEstudiante' => 'El período está cerrado en modo solo lectura. No se pueden retirar estudiantes del grupo.',
            ]);
        }

        $grupo->estudiantes()->detach($estudianteId);
    }
}
