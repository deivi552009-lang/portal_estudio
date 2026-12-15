<?php

namespace App\Services\Ia\Herramientas\Lectura;

use App\Models\Docente;
use App\Models\Evaluacion;
use App\Models\IaConversacion;
use App\Services\CalificacionesService;

class ConsultarResumenNotasGrupoTool extends HerramientaLecturaBase
{
    public function __construct(
        private readonly CalificacionesService $calificacionesService,
    ) {}

    public function nombre(): string
    {
        return 'consultar_resumen_notas_grupo';
    }

    public function descripcion(): string
    {
        return 'Consulta métricas agregadas de calificaciones y definitiva grupal (escala 0.00-5.00) para un grupo del docente, sin exponer datos personales de estudiantes.';
    }

    public function esquemaParametros(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'grupo_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador del grupo del docente. Opcional si la conversación ya tiene un grupo de contexto.',
                    'minimum' => 1,
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ejecutar(Docente $docente, array $argumentos, ?IaConversacion $conversacion = null): array
    {
        $grupo = $this->resolverGrupoPropio(
            docente: $docente,
            argumentos: $argumentos,
            conversacion: $conversacion,
            usarFallbackConversacion: true,
            requerido: true,
        );

        $grupo->load([
            'evaluaciones' => fn ($query) => $query->orderBy('id'),
            'estudiantes' => fn ($query) => $query->select('estudiantes.id'),
        ]);

        $matriz = $this->calificacionesService->matrizNotas($grupo);
        $notasFinales = $this->calificacionesService->notasFinales($grupo);

        $estudiantes = $grupo->estudiantes;
        $estudiantesCount = $estudiantes->count();
        $evaluacionesResumen = [];

        foreach ($grupo->evaluaciones as $evaluacion) {
            $calificados = 0;
            $pendientes = 0;
            $cerosExplicitos = 0;
            $sumaNotas = 0.0;

            foreach ($estudiantes as $estudiante) {
                $nota = $matriz[$estudiante->id][$evaluacion->id] ?? null;

                if ($nota === null) {
                    $pendientes++;

                    continue;
                }

                $valor = (float) $nota;
                $calificados++;
                $sumaNotas += $valor;

                if (abs($valor) < 0.0001) {
                    $cerosExplicitos++;
                }
            }

            $evaluacionesResumen[] = [
                'id' => (int) $evaluacion->id,
                'nombre' => (string) $evaluacion->nombre,
                'tipo' => (string) $evaluacion->tipo,
                'porcentaje' => $evaluacion->porcentaje !== null ? round((float) $evaluacion->porcentaje, 2) : null,
                'calificados' => $calificados,
                'pendientes' => $pendientes,
                'ceros_explicitos' => $cerosExplicitos,
                'promedio' => $calificados > 0 ? round($sumaNotas / $calificados, 2) : null,
            ];
        }

        $evaluacionesPonderadas = $grupo->evaluaciones->filter(
            static fn (Evaluacion $evaluacion): bool => $evaluacion->porcentaje !== null && (float) $evaluacion->porcentaje > 0
        );

        $aprobados = 0;
        $reprobados = 0;
        $sinDefinitiva = 0;
        $definitivasValidas = [];

        foreach ($estudiantes as $estudiante) {
            if ($evaluacionesPonderadas->isEmpty() || ! array_key_exists($estudiante->id, $notasFinales)) {
                $sinDefinitiva++;

                continue;
            }

            $tienePendientePonderada = false;

            foreach ($evaluacionesPonderadas as $evaluacionPonderada) {
                if (($matriz[$estudiante->id][$evaluacionPonderada->id] ?? null) === null) {
                    $tienePendientePonderada = true;

                    break;
                }
            }

            if ($tienePendientePonderada) {
                $sinDefinitiva++;

                continue;
            }

            $definitiva = round((float) $notasFinales[$estudiante->id], 2);
            $definitivasValidas[] = $definitiva;

            if ($definitiva >= 3.0) {
                $aprobados++;
            } else {
                $reprobados++;
            }
        }

        return [
            'grupo' => [
                'id' => (int) $grupo->id,
                'materia' => (string) ($grupo->materia?->nombre ?? 'Sin materia'),
                'semestre' => (int) $grupo->semestre,
                'anio' => (int) $grupo->anio,
            ],
            'estudiantes_count' => $estudiantesCount,
            'evaluaciones' => $evaluacionesResumen,
            'definitiva_grupal' => [
                'promedio' => $definitivasValidas !== []
                    ? round(array_sum($definitivasValidas) / count($definitivasValidas), 2)
                    : null,
                'aprobados' => $aprobados,
                'reprobados' => $reprobados,
                'sin_definitiva' => $sinDefinitiva,
                'escala' => '0.00-5.00',
            ],
        ];
    }
}
