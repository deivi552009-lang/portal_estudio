<?php

namespace App\Console\Commands;

use App\Models\Docente;
use App\Models\IaConsumo;
use App\Services\Ia\ObservabilidadLimitesIaService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class ReporteConsumoIaCommand extends Command
{
    protected $signature = 'ia:reporte-consumo
        {--periodo=mes : hoy|mes|todo}
        {--desde= : Fecha inicio YYYY-MM-DD (America/Bogota)}
        {--hasta= : Fecha fin YYYY-MM-DD (America/Bogota)}
        {--docente= : ID del docente}
        {--proveedor= : Nombre del proveedor}
        {--operacion= : Tipo de operación}
        {--json : Mostrar salida en JSON}';

    protected $description = 'Muestra el resumen operativo de consumo, latencias, fallbacks y costos del asistente de IA';

    public function handle(ObservabilidadLimitesIaService $observabilidad): int
    {
        if (! Schema::hasTable('ia_consumos')) {
            $this->error('La tabla ia_consumos no está disponible.');

            return self::FAILURE;
        }

        $periodo = strtolower(trim((string) ($this->option('periodo') ?? 'mes')));
        if (! in_array($periodo, ['hoy', 'mes', 'todo'], true)) {
            $this->error("El parámetro --periodo debe ser 'hoy', 'mes' o 'todo'.");

            return self::FAILURE;
        }

        $desdeOpcion = trim((string) ($this->option('desde') ?? ''));
        $hastaOpcion = trim((string) ($this->option('hasta') ?? ''));

        $desde = null;
        if ($desdeOpcion !== '') {
            $desde = $this->parsearFechaBogota($desdeOpcion, inicioDia: true);
            if ($desde === null) {
                $this->error('La opción --desde debe tener formato válido YYYY-MM-DD.');

                return self::FAILURE;
            }
        }

        $hasta = null;
        if ($hastaOpcion !== '') {
            $hasta = $this->parsearFechaBogota($hastaOpcion, inicioDia: false);
            if ($hasta === null) {
                $this->error('La opción --hasta debe tener formato válido YYYY-MM-DD.');

                return self::FAILURE;
            }
        }

        if ($desde !== null && $hasta !== null && $desde->gt($hasta)) {
            $this->error('La fecha --desde no puede ser posterior a --hasta.');

            return self::FAILURE;
        }

        if ($desde === null && $hasta === null) {
            [$desde, $hasta] = $this->rangoPorPeriodo($periodo);
        }

        $docente = null;
        $docenteOpcion = trim((string) ($this->option('docente') ?? ''));
        if ($docenteOpcion !== '') {
            if (! ctype_digit($docenteOpcion) || (int) $docenteOpcion <= 0) {
                $this->error('La opción --docente debe ser un identificador numérico positivo.');

                return self::FAILURE;
            }

            $docente = Docente::query()->find((int) $docenteOpcion);
            if ($docente === null) {
                $this->error("No existe un docente con ID {$docenteOpcion}.");

                return self::FAILURE;
            }
        }

        $proveedorOpcion = strtolower(trim((string) ($this->option('proveedor') ?? '')));
        $proveedor = $proveedorOpcion !== '' ? $proveedorOpcion : null;

        $operacionOpcion = strtolower(trim((string) ($this->option('operacion') ?? '')));
        $operacion = $operacionOpcion !== '' ? $operacionOpcion : null;

        if ($operacion !== null && ! in_array($operacion, IaConsumo::OPERACIONES, true)) {
            $this->error('La opción --operacion no corresponde a un tipo de operación válido ('.implode(', ', IaConsumo::OPERACIONES).').');

            return self::FAILURE;
        }

        $resumen = $observabilidad->obtenerResumenConsumo(
            desde: $desde,
            hasta: $hasta,
            docente: $docente,
            proveedor: $proveedor,
            tipoOperacion: $operacion,
        );

        if ((bool) $this->option('json')) {
            $this->line(json_encode(
                $resumen,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ));

            return self::SUCCESS;
        }

        $this->renderizarTablas($resumen);

        return self::SUCCESS;
    }

    private function parsearFechaBogota(string $fecha, bool $inicioDia): ?Carbon
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
            return null;
        }

        $parsed = Carbon::createFromFormat(
            '!Y-m-d',
            $fecha,
            ObservabilidadLimitesIaService::ZONA_HORARIA
        );

        if (! $parsed instanceof Carbon || $parsed->format('Y-m-d') !== $fecha) {
            return null;
        }

        return $inicioDia ? $parsed->startOfDay() : $parsed->endOfDay();
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function rangoPorPeriodo(string $periodo): array
    {
        $ahora = Carbon::now(ObservabilidadLimitesIaService::ZONA_HORARIA);

        return match ($periodo) {
            'hoy' => [$ahora->copy()->startOfDay(), $ahora->copy()->endOfDay()],
            'mes' => [$ahora->copy()->startOfMonth()->startOfDay(), $ahora->copy()->endOfMonth()->endOfDay()],
            default => [null, null],
        };
    }

    /**
     * @param  array<string, mixed>  $resumen
     */
    private function renderizarTablas(array $resumen): void
    {
        $filtros = $resumen['filtros'];
        $totales = $resumen['totales'];

        $this->info('Reporte de consumo del Asistente de IA (America/Bogota)');
        $this->line(sprintf(
            'Rango: %s → %s | Docente ID: %s | Proveedor: %s | Operación: %s',
            $filtros['desde'] ?? 'sin inicio',
            $filtros['hasta'] ?? 'sin fin',
            $filtros['docente_id'] ?? 'todos',
            $filtros['proveedor'] ?? 'todos',
            $filtros['tipo_operacion'] ?? 'todas',
        ));

        $this->newLine();
        $this->comment('Totales generales');
        $this->table(
            ['Métrica', 'Valor'],
            [
                ['Llamadas', $totales['llamadas']],
                ['Exitosas', $totales['exitosas']],
                ['Fallidas', $totales['fallidas']],
                ['Bloqueadas por límite', $totales['bloqueadas_limite']],
                ['Con fallback', $totales['con_fallback']],
                ['Tasa de éxito (%)', number_format((float) $totales['tasa_exito_pct'], 2, '.', '').'%'],
                ['Tasa de fallback (%)', number_format((float) $totales['tasa_fallback_pct'], 2, '.', '').'%'],
                ['Tokens entrada', $totales['tokens_entrada']],
                ['Tokens salida', $totales['tokens_salida']],
                ['Tokens total', $totales['tokens_total']],
                ['Latencia promedio (ms)', number_format((float) $totales['latencia_promedio_ms'], 2, '.', '')],
                ['Latencia máxima (ms)', $totales['latencia_max_ms']],
                ['Costo total (USD)', '$'.number_format((float) $totales['costo_total_usd'], 6, '.', '')],
            ]
        );

        $this->comment('Costos por fuente de precio');
        $filasFuente = [];
        foreach ($resumen['costos_por_fuente'] as $fuente => $datos) {
            $filasFuente[] = [
                $fuente,
                $datos['llamadas'],
                '$'.number_format((float) $datos['costo_usd'], 6, '.', ''),
            ];
        }
        $this->table(['Fuente de precio', 'Llamadas', 'Costo USD'], $filasFuente);

        $this->comment('Desglose por proveedor y modelo');
        if ($resumen['por_proveedor_modelo'] === []) {
            $this->line('Sin registros por proveedor/modelo para los filtros indicados.');
        } else {
            $this->table(
                ['Proveedor', 'Modelo', 'Llamadas', 'Exitosas', 'Fallidas', 'Fallback', 'Tokens', 'Costo USD', 'Latencia prom. (ms)'],
                array_map(static fn (array $fila): array => [
                    $fila['proveedor'],
                    $fila['modelo'],
                    $fila['llamadas'],
                    $fila['exitosas'],
                    $fila['fallidas'],
                    $fila['con_fallback'],
                    $fila['tokens_total'],
                    '$'.number_format((float) $fila['costo_usd'], 6, '.', ''),
                    number_format((float) $fila['latencia_promedio_ms'], 2, '.', ''),
                ], $resumen['por_proveedor_modelo'])
            );
        }

        $this->comment('Desglose por tipo de operación');
        if ($resumen['por_operacion'] === []) {
            $this->line('Sin registros por operación para los filtros indicados.');
        } else {
            $this->table(
                ['Operación', 'Llamadas', 'Exitosas', 'Bloqueadas', 'Tokens', 'Costo USD'],
                array_map(static fn (array $fila): array => [
                    $fila['tipo_operacion'],
                    $fila['llamadas'],
                    $fila['exitosas'],
                    $fila['bloqueadas_limite'],
                    $fila['tokens_total'],
                    '$'.number_format((float) $fila['costo_usd'], 6, '.', ''),
                ], $resumen['por_operacion'])
            );
        }
    }
}
