<?php

namespace App\Services\Ia\Herramientas\Lectura;

use App\Models\Docente;
use App\Models\Grupo;
use App\Models\IaConversacion;
use App\Services\CalendarioService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ConsultarCalendarioDocenteTool extends HerramientaLecturaBase
{
    public const MAX_DIAS_RANGO = 60;

    public const DIAS_POR_DEFECTO = 14;

    public const MAX_ITEMS_RETORNO = 50;

    public function __construct(
        private readonly CalendarioService $calendarioService,
    ) {}

    public function nombre(): string
    {
        return 'consultar_calendario_docente';
    }

    public function descripcion(): string
    {
        return 'Consulta la agenda del docente (eventos, clases, talleres, evaluaciones digitales publicadas y evaluaciones con fecha) en un rango de fechas en America/Bogota.';
    }

    public function esquemaParametros(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'fecha_inicio' => [
                    'type' => 'string',
                    'description' => 'Fecha de inicio en formato YYYY-MM-DD (America/Bogota). Por defecto hoy.',
                    'pattern' => '^\d{4}-\d{2}-\d{2}$',
                ],
                'fecha_fin' => [
                    'type' => 'string',
                    'description' => 'Fecha de fin en formato YYYY-MM-DD (America/Bogota). Por defecto 14 días después de fecha_inicio; máximo 60 días.',
                    'pattern' => '^\d{4}-\d{2}-\d{2}$',
                ],
                'grupo_id' => [
                    'type' => 'integer',
                    'description' => 'Identificador opcional de un grupo propio para filtrar la agenda.',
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
            usarFallbackConversacion: false,
            requerido: false,
        );

        $hoy = Carbon::now(CalendarioService::ZONA_HORARIA)->startOfDay();
        $fechaInicio = $this->parsearFechaOpcional($argumentos, 'fecha_inicio') ?? $hoy->copy();
        $fechaFinSolicitada = $this->parsearFechaOpcional($argumentos, 'fecha_fin');

        $fechaFin = $fechaFinSolicitada ?? $fechaInicio->copy()->addDays(self::DIAS_POR_DEFECTO);

        if ($fechaFin->lt($fechaInicio)) {
            throw ValidationException::withMessages([
                'fecha_fin' => 'La fecha_fin debe ser igual o posterior a fecha_inicio.',
            ]);
        }

        $rangoAcotado = false;

        if ($fechaInicio->diffInDays($fechaFin) > self::MAX_DIAS_RANGO) {
            $fechaFin = $fechaInicio->copy()->addDays(self::MAX_DIAS_RANGO);
            $rangoAcotado = true;
        }

        $rango = [
            'fecha_inicio' => $fechaInicio->toDateString(),
            'fecha_fin' => $fechaFin->toDateString(),
            'zona_horaria' => CalendarioService::ZONA_HORARIA,
            'acotado' => $rangoAcotado,
        ];

        if (! CalendarioService::tablasDisponibles()) {
            return [
                'calendario_disponible' => false,
                'rango' => $rango,
                'total' => 0,
                'mostrados' => 0,
                'truncado' => false,
                'items' => [],
            ];
        }

        if ($docente->relationLoaded('grupos')) {
            $gruposColeccion = $docente->getRelation('grupos');
            $gruposColeccion->loadMissing('materia:id,nombre');
        } else {
            $gruposColeccion = Grupo::query()
                ->where('docente_id', $docente->id)
                ->with('materia:id,nombre')
                ->get();
            $docente->setRelation('grupos', $gruposColeccion);
        }

        $gruposDocente = $gruposColeccion->keyBy('id');

        $todos = $this->calendarioService->obtenerItemsEnRangoParaDocente(
            docente: $docente,
            inicio: $fechaInicio,
            fin: $fechaFin,
            grupoFiltroId: $grupo?->id,
        );
        $total = count($todos);
        $recortados = array_slice($todos, 0, self::MAX_ITEMS_RETORNO);

        $items = array_map(function (array $item) use ($gruposDocente): array {
            $gruposItem = [];

            foreach ((array) ($item['grupo_ids'] ?? []) as $grupoId) {
                $grupoModelo = $gruposDocente->get((int) $grupoId);

                if ($grupoModelo !== null) {
                    $gruposItem[] = [
                        'id' => (int) $grupoModelo->id,
                        'materia' => (string) ($grupoModelo->materia?->nombre ?? 'Sin materia'),
                    ];
                }
            }

            return [
                'titulo' => (string) ($item['titulo'] ?? ''),
                'fecha' => (string) ($item['fecha'] ?? ''),
                'hora_inicio' => $item['hora_inicio'] ?? null,
                'hora_fin' => $item['hora_fin'] ?? null,
                'tipo' => (string) ($item['tipo'] ?? ''),
                'fuente' => (string) ($item['origen_tipo'] ?? ''),
                'es_importante' => (bool) ($item['es_importante'] ?? false),
                'grupos' => $gruposItem,
            ];
        }, $recortados);

        return [
            'calendario_disponible' => true,
            'rango' => $rango,
            'total' => $total,
            'mostrados' => count($items),
            'truncado' => $total > self::MAX_ITEMS_RETORNO,
            'items' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $argumentos
     *
     * @throws ValidationException
     */
    private function parsearFechaOpcional(array $argumentos, string $clave): ?Carbon
    {
        $valor = $this->parsearCadenaOpcional($argumentos, $clave);

        if ($valor === null) {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) !== 1) {
            throw ValidationException::withMessages([
                $clave => "El parámetro {$clave} debe tener el formato YYYY-MM-DD.",
            ]);
        }

        try {
            $fecha = Carbon::createFromFormat('Y-m-d', $valor, CalendarioService::ZONA_HORARIA);
        } catch (\Throwable) {
            $fecha = false;
        }

        if (! $fecha instanceof Carbon || $fecha->format('Y-m-d') !== $valor) {
            throw ValidationException::withMessages([
                $clave => "El parámetro {$clave} no corresponde a una fecha válida.",
            ]);
        }

        return $fecha->startOfDay();
    }
}
