<?php

namespace App\Support;

use App\Models\CobroEstudiante;
use App\Models\PagoCobro;
use App\Models\TarifaCobro;
use Carbon\Carbon;
use Carbon\CarbonInterface;

final class CobrosPresentacion
{
    private const COLORES_AVATAR = [
        'bg-blue-100 text-blue-700',
        'bg-emerald-100 text-emerald-700',
        'bg-violet-100 text-violet-700',
        'bg-amber-100 text-amber-700',
        'bg-rose-100 text-rose-700',
        'bg-cyan-100 text-cyan-700',
        'bg-indigo-100 text-indigo-700',
        'bg-teal-100 text-teal-700',
    ];

    public static function formatearCop(int $valor, bool $conMoneda = false): string
    {
        $prefijo = $valor < 0 ? '-$' : '$';
        $texto = $prefijo.number_format(abs($valor), 0, ',', '.');

        return $conMoneda ? $texto.' COP' : $texto;
    }

    public static function formatearCopCorto(int $valor): string
    {
        $prefijo = $valor < 0 ? '-$' : '$';
        $abs = abs($valor);

        if ($abs >= 1_000_000_000) {
            $num = number_format($abs / 1_000_000_000, 1, '.', '');

            return $prefijo.rtrim(rtrim($num, '0'), '.').'B';
        }

        if ($abs >= 1_000_000) {
            $num = number_format($abs / 1_000_000, 1, '.', '');

            return $prefijo.rtrim(rtrim($num, '0'), '.').'M';
        }

        if ($abs >= 1_000) {
            $miles = $abs / 1_000;
            $num = ($abs >= 100_000 || fmod($miles, 1.0) == 0.0)
                ? (string) round($miles)
                : rtrim(rtrim(number_format($miles, 1, '.', ''), '0'), '.');

            return $prefijo.$num.'K';
        }

        return $prefijo.$abs;
    }

    public static function etiquetaTipoTarifa(string $tipo): string
    {
        return match ($tipo) {
            TarifaCobro::TIPO_MATRICULA => 'Matrícula',
            TarifaCobro::TIPO_MENSUALIDAD => 'Mensualidad',
            TarifaCobro::TIPO_PAGO_CONTADO => 'Pago de contado',
            TarifaCobro::TIPO_DIPLOMADO => 'Diplomado',
            TarifaCobro::TIPO_DERECHOS_GRADO => 'Derechos de Grado',
            default => 'Otro',
        };
    }

    public static function etiquetaAlcanceTarifa(string $alcance): string
    {
        return match ($alcance) {
            TarifaCobro::ALCANCE_TODOS_GRUPOS => 'Todos los grupos',
            TarifaCobro::ALCANCE_GRUPO_ESPECIFICO => 'Grupo específico',
            TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION => 'Opcional / Inscripción',
            TarifaCobro::ALCANCE_SOLICITUD_INDIVIDUAL => 'Por solicitud individual',
            default => 'General',
        };
    }

    public static function etiquetaFrecuencia(?string $frecuencia): string
    {
        return match ($frecuencia) {
            TarifaCobro::FRECUENCIA_SEMANAL => 'Semanal',
            TarifaCobro::FRECUENCIA_QUINCENAL => 'Quincenal',
            TarifaCobro::FRECUENCIA_MENSUAL => 'Mensual',
            default => '—',
        };
    }

    public static function subtituloTarifa(array $tarifa): string
    {
        $alcance = (string) ($tarifa['alcance'] ?? '');
        $tipo = (string) ($tarifa['tipo'] ?? '');
        $pagoACuotas = (bool) ($tarifa['pago_a_cuotas'] ?? false);
        $numeroCuotas = isset($tarifa['numero_cuotas']) ? (int) $tarifa['numero_cuotas'] : 0;
        $frecuencia = isset($tarifa['frecuencia_cobro']) ? (string) $tarifa['frecuencia_cobro'] : '';
        $diaLimite = isset($tarifa['dia_limite_pago']) ? (int) $tarifa['dia_limite_pago'] : 0;
        $fechaLimite = $tarifa['fecha_limite'] ?? null;

        if ($alcance === TarifaCobro::ALCANCE_SOLICITUD_INDIVIDUAL) {
            return 'Por solicitud individual';
        }

        $partes = [];

        if ($alcance === TarifaCobro::ALCANCE_OPCIONAL_INSCRIPCION) {
            $partes[] = 'Opcional';
        } elseif ($tipo === TarifaCobro::TIPO_MENSUALIDAD) {
            $partes[] = 'Recurrente';
        } else {
            $partes[] = 'Único pago';
        }

        if ($pagoACuotas && $numeroCuotas > 1) {
            $frecuenciaPlural = match ($frecuencia) {
                TarifaCobro::FRECUENCIA_SEMANAL => 'semanales',
                TarifaCobro::FRECUENCIA_QUINCENAL => 'quincenales',
                TarifaCobro::FRECUENCIA_MENSUAL => 'mensuales',
                default => '',
            };
            $partes[] = trim($numeroCuotas.' cuotas '.$frecuenciaPlural);
        } elseif ($diaLimite >= 1 && $diaLimite <= 31) {
            $partes[] = sprintf('Vence día %02d', $diaLimite);
        } elseif ($fechaLimite instanceof CarbonInterface) {
            $partes[] = 'Vence '.$fechaLimite->format('d/m/Y');
        } elseif (is_string($fechaLimite) && trim($fechaLimite) !== '') {
            try {
                $partes[] = 'Vence '.Carbon::parse($fechaLimite)->format('d/m/Y');
            } catch (\Throwable) {
                // Ignorar formato de fecha inválido
            }
        }

        return implode(' • ', $partes);
    }

    public static function etiquetaMetodoPago(string $metodo): string
    {
        return match ($metodo) {
            PagoCobro::METODO_EFECTIVO => 'Efectivo',
            PagoCobro::METODO_NEQUI_DAVIPLATA => 'Nequi / Daviplata',
            PagoCobro::METODO_TRANSFERENCIA => 'Transferencia',
            PagoCobro::METODO_TARJETA => 'Tarjeta',
            default => 'Otro',
        };
    }

    public static function badgeEstadoCobro(string $estado): array
    {
        return match ($estado) {
            CobroEstudiante::ESTADO_AL_DIA => [
                'label' => 'Al día',
                'clases' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
            ],
            CobroEstudiante::ESTADO_EN_MORA => [
                'label' => 'En mora',
                'clases' => 'border-rose-200 bg-rose-50 text-rose-700',
            ],
            CobroEstudiante::ESTADO_EN_ESPERA => [
                'label' => 'En espera',
                'clases' => 'border-slate-200 bg-slate-100 text-slate-600',
            ],
            CobroEstudiante::ESTADO_ABONO => [
                'label' => 'Abono',
                'clases' => 'border-blue-200 bg-blue-50 text-blue-700',
            ],
            default => [
                'label' => 'Pendiente',
                'clases' => 'border-amber-200 bg-amber-50 text-amber-700',
            ],
        };
    }

    public static function badgeEstadoVigenciaDescuento(string $estado): array
    {
        return match ($estado) {
            'vigente' => [
                'label' => 'Vigente',
                'clases' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
            ],
            'programado' => [
                'label' => 'Programado',
                'clases' => 'border-blue-200 bg-blue-50 text-blue-700',
            ],
            'vencido' => [
                'label' => 'Vencido',
                'clases' => 'border-slate-200 bg-slate-100 text-slate-600',
            ],
            default => [
                'label' => 'Inactivo',
                'clases' => 'border-amber-200 bg-amber-50 text-amber-700',
            ],
        };
    }

    public static function iniciales(string $nombre): string
    {
        $limpio = trim($nombre);

        if ($limpio === '') {
            return 'E';
        }

        $partes = preg_split('/\s+/', $limpio) ?: [];
        $iniciales = '';

        foreach (array_slice($partes, 0, 2) as $parte) {
            $iniciales .= mb_strtoupper(mb_substr($parte, 0, 1));
        }

        return $iniciales !== '' ? $iniciales : 'E';
    }

    public static function colorAvatar(int $seed): string
    {
        $indice = abs($seed) % count(self::COLORES_AVATAR);

        return self::COLORES_AVATAR[$indice];
    }
}
