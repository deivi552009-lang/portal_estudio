<?php

namespace App\Support;

use App\Models\CalendarioNotificacion;
use App\Models\PeriodoAcademico;
use App\Models\User;
use App\Services\CalendarioNotificacionService;
use App\Services\CalendarioService;
use App\Services\PeriodoService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

final class CalendarioPresentacion
{
    /**
     * @var array<int, string>
     */
    public const MESES = [
        1 => 'Enero',
        2 => 'Febrero',
        3 => 'Marzo',
        4 => 'Abril',
        5 => 'Mayo',
        6 => 'Junio',
        7 => 'Julio',
        8 => 'Agosto',
        9 => 'Septiembre',
        10 => 'Octubre',
        11 => 'Noviembre',
        12 => 'Diciembre',
    ];

    /**
     * @var array<int, string>
     */
    public const MESES_CORTOS = [
        1 => 'Ene',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Abr',
        5 => 'May',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Ago',
        9 => 'Sep',
        10 => 'Oct',
        11 => 'Nov',
        12 => 'Dic',
    ];

    /**
     * @var array<int, string>
     */
    public const DIAS_SEMANA_CORTOS = [
        1 => 'Lun',
        2 => 'Mar',
        3 => 'Mié',
        4 => 'Jue',
        5 => 'Vie',
        6 => 'Sáb',
        7 => 'Dom',
    ];

    /**
     * @var array<int, string>
     */
    public const DIAS_SEMANA_LARGOS = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    public static function nombreMes(int $mes): string
    {
        return self::MESES[$mes] ?? 'Mes';
    }

    public static function nombreMesCorto(int $mes): string
    {
        return self::MESES_CORTOS[$mes] ?? 'Mes';
    }

    public static function tituloMesAnio(int $anio, int $mes): string
    {
        return self::nombreMes($mes).' '.$anio;
    }

    public static function tituloPeriodo(string $vista, int $anio, int $mes, string $fechaSeleccionada): string
    {
        if ($vista === 'mes') {
            return self::tituloMesAnio($anio, $mes);
        }

        $ref = self::parsearFechaBogota($fechaSeleccionada);

        if ($vista === 'dia') {
            return self::fechaCortaConDia($ref->toDateString()).' '.$ref->year;
        }

        $inicio = $ref->copy()->startOfWeek(CarbonInterface::MONDAY);
        $fin = $ref->copy()->endOfWeek(CarbonInterface::SUNDAY);

        if ($inicio->year === $fin->year && $inicio->month === $fin->month) {
            return $inicio->day.' – '.$fin->day.' '.self::nombreMesCorto($fin->month).' '.$fin->year;
        }

        if ($inicio->year === $fin->year) {
            return $inicio->day.' '.self::nombreMesCorto($inicio->month)
                .' – '.$fin->day.' '.self::nombreMesCorto($fin->month).' '.$fin->year;
        }

        return $inicio->day.' '.self::nombreMesCorto($inicio->month).' '.$inicio->year
            .' – '.$fin->day.' '.self::nombreMesCorto($fin->month).' '.$fin->year;
    }

    public static function fechaCortaConDia(?string $fechaYmd): string
    {
        $fecha = self::parsearFechaBogota($fechaYmd);
        $diaCorto = self::DIAS_SEMANA_CORTOS[$fecha->dayOfWeekIso] ?? 'Día';
        $mesCorto = self::nombreMesCorto((int) $fecha->month);

        return "{$diaCorto}, {$fecha->day} {$mesCorto}";
    }

    public static function fechaConDiaYHora(?string $fechaYmd, ?string $horaCorta): string
    {
        $base = self::fechaCortaConDia($fechaYmd);
        $horaLimpia = is_string($horaCorta) ? trim($horaCorta) : '';

        return $horaLimpia !== '' ? "{$base} · {$horaLimpia}" : $base;
    }

    public static function fechaCompleta(?string $fechaYmd): string
    {
        $fecha = self::parsearFechaBogota($fechaYmd);
        $diaLargo = self::DIAS_SEMANA_LARGOS[$fecha->dayOfWeekIso] ?? 'Día';
        $mesLargo = mb_strtolower(self::nombreMes((int) $fecha->month), 'UTF-8');

        return "{$diaLargo}, {$fecha->day} de {$mesLargo} de {$fecha->year}";
    }

    public static function parsearFechaBogota(?string $fechaYmd): Carbon
    {
        if (is_string($fechaYmd)) {
            $limpia = trim($fechaYmd);

            if (Carbon::hasFormat($limpia, 'Y-m-d')) {
                $parsed = Carbon::createFromFormat('Y-m-d', $limpia, CalendarioService::ZONA_HORARIA);

                if ($parsed instanceof Carbon) {
                    return $parsed->startOfDay();
                }
            }
        }

        return Carbon::now(CalendarioService::ZONA_HORARIA)->startOfDay();
    }

    /**
     * @return array{anio: int, mes: int, fecha_seleccionada: string}
     */
    public static function calcularMovimientoPeriodo(
        string $vista,
        int $anio,
        int $mes,
        string $fechaSeleccionada,
        int $direccion
    ): array {
        $fechaActual = self::parsearFechaBogota($fechaSeleccionada);

        if ($vista === 'semana') {
            $nuevaFecha = $direccion > 0
                ? $fechaActual->copy()->addDays(7)
                : $fechaActual->copy()->subDays(7);
        } elseif ($vista === 'dia') {
            $nuevaFecha = $direccion > 0
                ? $fechaActual->copy()->addDay()
                : $fechaActual->copy()->subDay();
        } else {
            $referenciaMes = Carbon::create(
                $anio,
                $mes,
                1,
                0,
                0,
                0,
                CalendarioService::ZONA_HORARIA
            );

            $nuevoMes = $direccion > 0
                ? $referenciaMes->copy()->addMonth()
                : $referenciaMes->copy()->subMonth();

            $diaObjetivo = min((int) $fechaActual->day, (int) $nuevoMes->daysInMonth);
            $nuevaFecha = $nuevoMes->copy()->day($diaObjetivo);
        }

        return [
            'anio' => (int) $nuevaFecha->year,
            'mes' => (int) $nuevaFecha->month,
            'fecha_seleccionada' => $nuevaFecha->toDateString(),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function rangoConsultaParaVista(
        string $vista,
        int $anio,
        int $mes,
        string $fechaSeleccionada
    ): array {
        $fechaSel = self::parsearFechaBogota($fechaSeleccionada);

        if ($vista === 'dia') {
            return [$fechaSel->copy(), $fechaSel->copy()];
        }

        if ($vista === 'semana') {
            return [
                $fechaSel->copy()->startOfWeek(CarbonInterface::MONDAY)->startOfDay(),
                $fechaSel->copy()->endOfWeek(CarbonInterface::SUNDAY)->startOfDay(),
            ];
        }

        $primerDiaMes = Carbon::create($anio, $mes, 1, 0, 0, 0, CalendarioService::ZONA_HORARIA)->startOfDay();
        $inicioGrid = $primerDiaMes->copy()->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
        $finGrid = $primerDiaMes->copy()->endOfMonth()->startOfDay()->endOfWeek(CarbonInterface::SUNDAY)->startOfDay();

        if ($fechaSel->lt($inicioGrid)) {
            $inicioGrid = $fechaSel->copy();
        }

        if ($fechaSel->gt($finGrid)) {
            $finGrid = $fechaSel->copy();
        }

        return [$inicioGrid, $finGrid];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function agruparPorFecha(array $items): array
    {
        $agrupados = [];

        foreach ($items as $item) {
            $fecha = (string) ($item['fecha'] ?? '');

            if ($fecha === '') {
                continue;
            }

            $agrupados[$fecha][] = $item;
        }

        return $agrupados;
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $itemsPorFecha
     * @return array<int, array<string, mixed>>
     */
    public static function construirCeldasMes(
        int $anio,
        int $mes,
        array $itemsPorFecha,
        string $hoyStr,
        string $fechaSeleccionada
    ): array {
        $primerDiaMes = Carbon::create($anio, $mes, 1, 0, 0, 0, CalendarioService::ZONA_HORARIA)->startOfDay();
        $inicioGrid = $primerDiaMes->copy()->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
        $finGrid = $primerDiaMes->copy()->endOfMonth()->startOfDay()->endOfWeek(CarbonInterface::SUNDAY)->startOfDay();

        $celdas = [];
        $cursor = $inicioGrid->copy();

        while ($cursor->lte($finGrid)) {
            $fechaStr = $cursor->toDateString();

            $celdas[] = [
                'fecha' => $fechaStr,
                'dia' => (int) $cursor->day,
                'en_mes' => (int) $cursor->month === $mes && (int) $cursor->year === $anio,
                'es_hoy' => $fechaStr === $hoyStr,
                'seleccionada' => $fechaStr === $fechaSeleccionada,
                'items' => $itemsPorFecha[$fechaStr] ?? [],
            ];

            $cursor->addDay();
        }

        return $celdas;
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $itemsPorFecha
     * @return array<int, array<string, mixed>>
     */
    public static function construirDiasSemana(
        string $fechaReferencia,
        array $itemsPorFecha,
        string $hoyStr,
        string $fechaSeleccionada
    ): array {
        $ref = self::parsearFechaBogota($fechaReferencia);
        $inicio = $ref->copy()->startOfWeek(CarbonInterface::MONDAY)->startOfDay();

        $dias = [];

        for ($i = 0; $i < 7; $i++) {
            $dia = $inicio->copy()->addDays($i);
            $fechaStr = $dia->toDateString();

            $dias[] = [
                'fecha' => $fechaStr,
                'dia' => (int) $dia->day,
                'dia_corto' => self::DIAS_SEMANA_CORTOS[$dia->dayOfWeekIso] ?? 'Día',
                'mes_corto' => self::nombreMesCorto((int) $dia->month),
                'es_hoy' => $fechaStr === $hoyStr,
                'seleccionada' => $fechaStr === $fechaSeleccionada,
                'items' => $itemsPorFecha[$fechaStr] ?? [],
            ];
        }

        return $dias;
    }

    /**
     * @return array{
     *     borde_superior: string,
     *     barra_bg: string,
     *     chip: string,
     *     badge: string,
     *     punto: string
     * }
     */
    public static function clasesColor(string $color): array
    {
        return match ($color) {
            'rose' => [
                'borde_superior' => 'border-t-rose-500',
                'barra_bg' => 'bg-rose-500',
                'chip' => 'border-rose-200 bg-rose-50 text-rose-700',
                'badge' => 'bg-rose-100 text-rose-700',
                'punto' => 'bg-rose-500',
            ],
            'amber' => [
                'borde_superior' => 'border-t-amber-500',
                'barra_bg' => 'bg-amber-500',
                'chip' => 'border-amber-200 bg-amber-50 text-amber-700',
                'badge' => 'bg-amber-100 text-amber-700',
                'punto' => 'bg-amber-500',
            ],
            'emerald' => [
                'borde_superior' => 'border-t-emerald-500',
                'barra_bg' => 'bg-emerald-500',
                'chip' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
                'badge' => 'bg-emerald-100 text-emerald-700',
                'punto' => 'bg-emerald-500',
            ],
            'violet' => [
                'borde_superior' => 'border-t-violet-500',
                'barra_bg' => 'bg-violet-500',
                'chip' => 'border-violet-200 bg-violet-50 text-violet-700',
                'badge' => 'bg-violet-100 text-violet-700',
                'punto' => 'bg-violet-500',
            ],
            default => [
                'borde_superior' => 'border-t-blue-500',
                'barra_bg' => 'bg-blue-500',
                'chip' => 'border-blue-200 bg-blue-50 text-blue-700',
                'badge' => 'bg-blue-100 text-blue-700',
                'punto' => 'bg-blue-500',
            ],
        };
    }

    public static function etiquetaOrigenNotificacion(string $origenTipo): string
    {
        return match ($origenTipo) {
            CalendarioNotificacion::ORIGEN_TALLER => 'Taller',
            CalendarioNotificacion::ORIGEN_EVALUACION_DIGITAL => 'Evaluación digital',
            CalendarioNotificacion::ORIGEN_EVALUACION => 'Evaluación',
            CalendarioNotificacion::ORIGEN_EVENTO_CREADO => 'Nuevo evento',
            default => 'Evento',
        };
    }

    public static function subtituloPeriodoActivo(int $anio, int $mes): string
    {
        if (PeriodoService::tablaDisponible()) {
            $docente = Auth::user()?->docente;

            if ($docente !== null) {
                $resolverDocente = static function () use ($docente): ?string {
                    try {
                        $periodoConfigurado = app(PeriodoService::class)->obtenerPeriodoVigenteParaDocente($docente);

                        if ($periodoConfigurado !== null && trim((string) $periodoConfigurado->nombre) !== '') {
                            return (string) $periodoConfigurado->nombre;
                        }
                    } catch (\Throwable) {
                        // Respaldo seguro a PeriodoAcademico o al mes actual.
                    }

                    return null;
                };

                $etiquetaDocente = app()->runningUnitTests()
                    ? $resolverDocente()
                    : Cache::remember("calendario_periodo_activo_label:docente:{$docente->id}", 300, $resolverDocente);

                if (is_string($etiquetaDocente) && $etiquetaDocente !== '') {
                    return $etiquetaDocente;
                }
            }
        }

        $resolver = static function (): ?string {
            try {
                $periodo = PeriodoAcademico::query()
                    ->where('activo', true)
                    ->orderByDesc('anio')
                    ->orderByDesc('semestre')
                    ->first();

                if ($periodo !== null) {
                    return "Semestre {$periodo->semestre} - {$periodo->anio}";
                }
            } catch (\Throwable) {
                // Respaldo seguro al mes actual si la tabla no está disponible.
            }

            return null;
        };

        $etiqueta = app()->runningUnitTests()
            ? $resolver()
            : Cache::remember('calendario_periodo_activo_label', 300, $resolver);

        return is_string($etiqueta) && $etiqueta !== ''
            ? $etiqueta
            : self::tituloMesAnio($anio, $mes);
    }

    /**
     * @return array{
     *     no_leidas: int,
     *     lista: array<int, array<string, mixed>>
     * }
     */
    public static function notificacionesParaTab(User $user, string $filtro, bool $cargarLista): array
    {
        if (! CalendarioNotificacionService::tablaDisponible()) {
            return [
                'no_leidas' => 0,
                'lista' => [],
            ];
        }

        $noLeidas = CalendarioNotificacion::query()
            ->where('user_id', $user->id)
            ->noLeidas()
            ->count();

        if (! $cargarLista) {
            return [
                'no_leidas' => $noLeidas,
                'lista' => [],
            ];
        }

        $query = CalendarioNotificacion::query()
            ->where('user_id', $user->id);

        if ($filtro === 'no_leidas') {
            $query->noLeidas();
        } elseif ($filtro === 'hoy') {
            $query->delDia(Carbon::now(CalendarioService::ZONA_HORARIA)->toDateString());
        }

        $lista = $query
            ->orderByDesc('fecha_evento')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(function (CalendarioNotificacion $notif): array {
                $fechaEvento = $notif->fecha_evento?->format('Y-m-d');
                $meta = is_array($notif->meta) ? $notif->meta : [];
                $color = (string) ($meta['color'] ?? 'blue');

                return [
                    'id' => (int) $notif->id,
                    'origen_tipo' => (string) $notif->origen_tipo,
                    'origen_etiqueta' => self::etiquetaOrigenNotificacion((string) $notif->origen_tipo),
                    'origen_id' => (int) $notif->origen_id,
                    'fecha_evento' => $fechaEvento,
                    'fecha_corta' => $fechaEvento !== null ? self::fechaCortaConDia($fechaEvento) : '',
                    'hora_evento' => $notif->hora_evento,
                    'titulo' => (string) $notif->titulo,
                    'mensaje' => (string) $notif->mensaje,
                    'color' => $color,
                    'leida' => $notif->leida_at !== null,
                    'leida_at' => $notif->leida_at?->copy()->timezone(CalendarioService::ZONA_HORARIA)->format('d/m/Y h:i A'),
                ];
            })
            ->values()
            ->all();

        return [
            'no_leidas' => $noLeidas,
            'lista' => $lista,
        ];
    }
}
