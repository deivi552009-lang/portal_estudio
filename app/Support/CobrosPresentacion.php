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

    public static function montoEnLetras(int $valor): string
    {
        if ($valor === 0) {
            return 'Cero pesos';
        }

        $esNegativo = $valor < 0;
        $abs = abs($valor);

        if ($abs === 1) {
            return $esNegativo ? 'Menos un peso' : 'Un peso';
        }

        $texto = self::enteroEnLetras($abs);

        if ($abs >= 1_000_000 && $abs % 1_000_000 === 0) {
            $resultado = $texto.' de pesos';
        } else {
            $resultado = $texto.' pesos';
        }

        if ($esNegativo) {
            $resultado = 'menos '.$resultado;
        }

        return mb_strtoupper(mb_substr($resultado, 0, 1, 'UTF-8'), 'UTF-8')
            .mb_substr($resultado, 1, null, 'UTF-8');
    }

    private static function enteroEnLetras(int $numero): string
    {
        if ($numero === 0) {
            return 'cero';
        }

        if ($numero >= 1_000_000_000_000) {
            $billones = intdiv($numero, 1_000_000_000_000);
            $resto = $numero % 1_000_000_000_000;
            $prefijo = $billones === 1 ? 'un billón' : self::enteroEnLetras($billones).' billones';

            return $resto > 0 ? $prefijo.' '.self::enteroEnLetras($resto) : $prefijo;
        }

        if ($numero >= 1_000_000) {
            $millones = intdiv($numero, 1_000_000);
            $resto = $numero % 1_000_000;
            $prefijo = $millones === 1 ? 'un millón' : self::enteroEnLetras($millones).' millones';

            return $resto > 0 ? $prefijo.' '.self::enteroEnLetras($resto) : $prefijo;
        }

        if ($numero >= 1_000) {
            $miles = intdiv($numero, 1_000);
            $resto = $numero % 1_000;
            $prefijo = $miles === 1 ? 'mil' : self::enteroEnLetras($miles).' mil';

            return $resto > 0 ? $prefijo.' '.self::enteroEnLetras($resto) : $prefijo;
        }

        return self::convertirMenorAMil($numero);
    }

    private static function convertirMenorAMil(int $numero): string
    {
        $unidades = [
            1 => 'un',
            2 => 'dos',
            3 => 'tres',
            4 => 'cuatro',
            5 => 'cinco',
            6 => 'seis',
            7 => 'siete',
            8 => 'ocho',
            9 => 'nueve',
        ];

        $especiales = [
            10 => 'diez',
            11 => 'once',
            12 => 'doce',
            13 => 'trece',
            14 => 'catorce',
            15 => 'quince',
            16 => 'dieciséis',
            17 => 'diecisiete',
            18 => 'dieciocho',
            19 => 'diecinueve',
            20 => 'veinte',
            21 => 'veintiún',
            22 => 'veintidós',
            23 => 'veintitrés',
            24 => 'veinticuatro',
            25 => 'veinticinco',
            26 => 'veintiséis',
            27 => 'veintisiete',
            28 => 'veintiocho',
            29 => 'veintinueve',
        ];

        $decenas = [
            3 => 'treinta',
            4 => 'cuarenta',
            5 => 'cincuenta',
            6 => 'sesenta',
            7 => 'setenta',
            8 => 'ochenta',
            9 => 'noventa',
        ];

        $centenas = [
            1 => 'ciento',
            2 => 'doscientos',
            3 => 'trescientos',
            4 => 'cuatrocientos',
            5 => 'quinientos',
            6 => 'seiscientos',
            7 => 'setecientos',
            8 => 'ochocientos',
            9 => 'novecientos',
        ];

        if ($numero === 100) {
            return 'cien';
        }

        $partes = [];

        if ($numero >= 100) {
            $partes[] = $centenas[intdiv($numero, 100)];
            $numero %= 100;
        }

        if ($numero >= 10 && $numero <= 29) {
            $partes[] = $especiales[$numero];
        } elseif ($numero >= 30) {
            $dec = intdiv($numero, 10);
            $uni = $numero % 10;
            $partes[] = $uni > 0 ? $decenas[$dec].' y '.$unidades[$uni] : $decenas[$dec];
        } elseif ($numero > 0) {
            $partes[] = $unidades[$numero];
        }

        return implode(' ', $partes);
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
            TarifaCobro::ALCANCE_PROGRAMA => 'Programa / Curso específico',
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
