<?php

namespace App\Support;

use App\Models\CobroEstudiante;
use App\Models\DocenteEstudiante;
use App\Models\EstudianteObservacion;
use App\Models\Periodo;

final class EstudiantePresentacion
{
    /**
     * Paleta determinista de tarjetas y avatares fiel al diseño de referencia.
     *
     * @var array<int, array{banner: string, avatar: string, avatar_lista: string}>
     */
    private const PALETA_TARJETAS = [
        [
            'banner' => 'bg-gradient-to-r from-[#2563EB] to-[#6366F1]',
            'avatar' => 'bg-[#2563EB] text-white',
            'avatar_lista' => 'bg-[#2563EB] text-white',
        ],
        [
            'banner' => 'bg-gradient-to-r from-[#EC4899] to-[#F43F5E]',
            'avatar' => 'bg-[#EC4899] text-white',
            'avatar_lista' => 'bg-[#EC4899] text-white',
        ],
        [
            'banner' => 'bg-gradient-to-r from-[#F59E0B] to-[#F97316]',
            'avatar' => 'bg-[#F59E0B] text-white',
            'avatar_lista' => 'bg-[#F59E0B] text-white',
        ],
        [
            'banner' => 'bg-gradient-to-r from-[#8B5CF6] to-[#A855F7]',
            'avatar' => 'bg-[#8B5CF6] text-white',
            'avatar_lista' => 'bg-[#8B5CF6] text-white',
        ],
        [
            'banner' => 'bg-gradient-to-r from-[#06B6D4] to-[#0EA5E9]',
            'avatar' => 'bg-[#06B6D4] text-white',
            'avatar_lista' => 'bg-[#06B6D4] text-white',
        ],
        [
            'banner' => 'bg-gradient-to-r from-[#4F46E5] to-[#7C3AED]',
            'avatar' => 'bg-[#4F46E5] text-white',
            'avatar_lista' => 'bg-[#4F46E5] text-white',
        ],
    ];

    /**
     * @return array{banner: string, avatar: string, avatar_lista: string}
     */
    public static function colorTarjeta(int $estudianteId): array
    {
        $indice = abs($estudianteId) % count(self::PALETA_TARJETAS);

        return self::PALETA_TARJETAS[$indice];
    }

    public static function iniciales(string $nombre): string
    {
        $limpio = trim((string) preg_replace('/\s+/', ' ', $nombre));

        if ($limpio === '') {
            return 'ES';
        }

        $partes = explode(' ', $limpio);

        if (count($partes) === 1) {
            return mb_strtoupper(mb_substr($partes[0], 0, 2, 'UTF-8'), 'UTF-8');
        }

        return mb_strtoupper(
            mb_substr($partes[0], 0, 1, 'UTF-8').mb_substr($partes[1], 0, 1, 'UTF-8'),
            'UTF-8'
        );
    }

    public static function codigoEstudiante(int $estudianteId, ?int $anio = null): string
    {
        $anioValor = $anio !== null && $anio >= 2000 ? $anio : (int) date('Y');

        return sprintf('EST-%d-%03d', $anioValor, max(0, $estudianteId));
    }

    public static function formatearDocumento(?string $tipo, ?string $numero): ?string
    {
        $numLimpio = trim((string) ($numero ?? ''));
        if ($numLimpio === '') {
            return null;
        }

        $tipoLimpio = strtoupper(trim((string) ($tipo ?? '')));
        $soloDigitos = preg_replace('/\D+/', '', $numLimpio) ?? '';

        if (
            $soloDigitos !== ''
            && preg_match('/^[0-9.\-\s]+$/', $numLimpio) === 1
            && in_array($tipoLimpio, ['', 'CC', 'TI', 'RC', 'NUIP', 'NIT'], true)
        ) {
            $formateado = number_format((int) $soloDigitos, 0, ',', '.');

            return $tipoLimpio !== '' ? "{$tipoLimpio} {$formateado}" : $formateado;
        }

        return $tipoLimpio !== '' ? "{$tipoLimpio} {$numLimpio}" : $numLimpio;
    }

    public static function formatearCelular(?string $celular): ?string
    {
        $limpio = trim((string) ($celular ?? ''));
        if ($limpio === '') {
            return null;
        }

        $digitos = preg_replace('/\D+/', '', $limpio) ?? '';

        if (strlen($digitos) === 10) {
            return substr($digitos, 0, 3).' '.substr($digitos, 3, 3).' '.substr($digitos, 6, 4);
        }

        if (strlen($digitos) === 12 && str_starts_with($digitos, '57')) {
            return '+57 '.substr($digitos, 2, 3).' '.substr($digitos, 5, 3).' '.substr($digitos, 8, 4);
        }

        return $limpio;
    }

    public static function urlWhatsapp(?string $celular): ?string
    {
        $limpio = trim((string) ($celular ?? ''));
        if ($limpio === '') {
            return null;
        }

        $digitos = preg_replace('/\D+/', '', $limpio) ?? '';

        if (strlen($digitos) < 7) {
            return null;
        }

        if (strlen($digitos) === 10 && str_starts_with($digitos, '3')) {
            $digitos = '57'.$digitos;
        }

        return 'https://wa.me/'.$digitos;
    }

    /**
     * @return array{texto: string, clases: string}
     */
    public static function badgeMatricula(string $estado): array
    {
        return match ($estado) {
            DocenteEstudiante::ESTADO_MATRICULADO => [
                'texto' => 'Matriculado',
                'clases' => 'bg-blue-50 text-blue-700 border border-blue-200',
            ],
            DocenteEstudiante::ESTADO_PREINSCRITO => [
                'texto' => 'Preinscrito',
                'clases' => 'bg-violet-50 text-violet-700 border border-violet-200',
            ],
            DocenteEstudiante::ESTADO_EGRESADO => [
                'texto' => 'Egresado',
                'clases' => 'bg-emerald-50 text-emerald-700 border border-emerald-200',
            ],
            DocenteEstudiante::ESTADO_RETIRADO => [
                'texto' => 'Retirado',
                'clases' => 'bg-rose-50 text-rose-700 border border-rose-200',
            ],
            default => [
                'texto' => 'Sin matrícula',
                'clases' => 'bg-slate-100 text-slate-600 border border-slate-200',
            ],
        };
    }

    /**
     * @return array{texto: string, clases: string}
     */
    public static function badgeEstadoCuenta(string $estado): array
    {
        return match ($estado) {
            CobroEstudiante::ESTADO_AL_DIA => [
                'texto' => 'Al día',
                'clases' => 'bg-emerald-50 text-emerald-700 border border-emerald-200',
            ],
            CobroEstudiante::ESTADO_EN_MORA => [
                'texto' => 'En mora',
                'clases' => 'bg-rose-50 text-rose-700 border border-rose-200',
            ],
            CobroEstudiante::ESTADO_ABONO => [
                'texto' => 'Abono',
                'clases' => 'bg-sky-50 text-sky-700 border border-sky-200',
            ],
            CobroEstudiante::ESTADO_PENDIENTE => [
                'texto' => 'Pendiente',
                'clases' => 'bg-amber-50 text-amber-700 border border-amber-200',
            ],
            default => [
                'texto' => 'En espera',
                'clases' => 'bg-amber-50 text-amber-700 border border-amber-200',
            ],
        };
    }

    /**
     * @return array{texto: string, texto_clase: string, pill_clase: string}
     */
    public static function estiloPromedio(?float $promedio, float $notaMinima = 3.0): array
    {
        if ($promedio === null) {
            return [
                'texto' => '—',
                'texto_clase' => 'text-slate-400',
                'pill_clase' => 'bg-slate-100 text-slate-600',
            ];
        }

        $formateado = number_format($promedio, 2, '.', '');

        if ($promedio < $notaMinima) {
            return [
                'texto' => $formateado,
                'texto_clase' => 'text-rose-600',
                'pill_clase' => 'bg-rose-50 text-rose-700',
            ];
        }

        if ($promedio < 4.0) {
            return [
                'texto' => $formateado,
                'texto_clase' => 'text-amber-600',
                'pill_clase' => 'bg-amber-50 text-amber-700',
            ];
        }

        return [
            'texto' => $formateado,
            'texto_clase' => 'text-emerald-600',
            'pill_clase' => 'bg-emerald-50 text-emerald-700',
        ];
    }

    public static function etiquetaNivelCiclo(?int $nivel, ?string $tipoCiclo): ?string
    {
        if ($nivel === null || $nivel <= 0 || $tipoCiclo === Periodo::TIPO_CURSOS_CORTOS) {
            return null;
        }

        return match ($tipoCiclo) {
            Periodo::TIPO_TRIMESTRAL => "Trim. {$nivel}",
            Periodo::TIPO_CUATRIMESTRAL => "Cuat. {$nivel}",
            Periodo::TIPO_ANUAL_MODULAR => "Mód. {$nivel}",
            default => "Sem. {$nivel}",
        };
    }

    /**
     * @return array{texto: string, clases: string}
     */
    public static function badgeTipoObservacion(string $tipo): array
    {
        return match ($tipo) {
            EstudianteObservacion::TIPO_ACADEMICA => [
                'texto' => 'Académica',
                'clases' => 'bg-blue-50 text-blue-700 border border-blue-200',
            ],
            EstudianteObservacion::TIPO_CONVIVENCIA => [
                'texto' => 'Convivencia',
                'clases' => 'bg-amber-50 text-amber-700 border border-amber-200',
            ],
            EstudianteObservacion::TIPO_FINANCIERA => [
                'texto' => 'Financiera',
                'clases' => 'bg-violet-50 text-violet-700 border border-violet-200',
            ],
            EstudianteObservacion::TIPO_FELICITACION => [
                'texto' => 'Felicitación',
                'clases' => 'bg-emerald-50 text-emerald-700 border border-emerald-200',
            ],
            default => [
                'texto' => 'General',
                'clases' => 'bg-slate-100 text-slate-600 border border-slate-200',
            ],
        };
    }
}
