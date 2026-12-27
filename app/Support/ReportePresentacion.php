<?php

namespace App\Support;

use App\Models\ReporteDocente;
use App\Models\ReporteEstudiante;
use Carbon\CarbonInterface;

final class ReportePresentacion
{
    public static function etiquetaEstado(string $estado): string
    {
        return match ($estado) {
            ReporteEstudiante::ESTADO_APROBADO => 'Aprobado',
            ReporteEstudiante::ESTADO_RECHAZADO => 'No autorizado',
            ReporteEstudiante::ESTADO_RESPONDIDO => 'Respondido',
            default => 'En revisión',
        };
    }

    public static function clasesBadgeEstado(string $estado): string
    {
        return match ($estado) {
            ReporteEstudiante::ESTADO_APROBADO => 'border-emerald-200 bg-emerald-50 text-emerald-700',
            ReporteEstudiante::ESTADO_RECHAZADO => 'border-red-200 bg-red-50 text-red-700',
            ReporteEstudiante::ESTADO_RESPONDIDO => 'border-blue-200 bg-blue-50 text-blue-700',
            default => 'border-amber-200 bg-amber-50 text-amber-700',
        };
    }

    public static function clasesBadgeTipoEstudiante(string $tipo): string
    {
        return match ($tipo) {
            ReporteEstudiante::TIPO_INASISTENCIA => 'border-blue-200 bg-blue-50 text-blue-700',
            ReporteEstudiante::TIPO_REVISION_NOTA => 'border-purple-200 bg-purple-50 text-purple-700',
            ReporteEstudiante::TIPO_SOLICITUD_PLAZO => 'border-indigo-200 bg-indigo-50 text-indigo-700',
            ReporteEstudiante::TIPO_PROBLEMA_TECNICO => 'border-orange-200 bg-orange-50 text-orange-700',
            default => 'border-slate-200 bg-slate-100 text-slate-700',
        };
    }

    public static function etiquetaTipoDocente(string $tipo): string
    {
        return match ($tipo) {
            ReporteDocente::TIPO_ALERTA_ACADEMICA => 'Alerta académica',
            ReporteDocente::TIPO_INASISTENCIA => 'Inasistencia',
            ReporteDocente::TIPO_FELICITACION => 'Felicitación',
            ReporteDocente::TIPO_INFORME_ADMINISTRATIVO => 'Informe administrativo',
            default => 'Reporte',
        };
    }

    public static function clasesBadgeTipoDocente(string $tipo): string
    {
        return match ($tipo) {
            ReporteDocente::TIPO_ALERTA_ACADEMICA => 'border-amber-200 bg-amber-50 text-amber-700',
            ReporteDocente::TIPO_INASISTENCIA => 'border-rose-200 bg-rose-50 text-rose-700',
            ReporteDocente::TIPO_FELICITACION => 'border-emerald-200 bg-emerald-50 text-emerald-700',
            ReporteDocente::TIPO_INFORME_ADMINISTRATIVO => 'border-indigo-200 bg-indigo-50 text-indigo-700',
            default => 'border-slate-200 bg-slate-100 text-slate-700',
        };
    }

    public static function etiquetaDestinatarioDocente(string $destinatario): string
    {
        return match ($destinatario) {
            ReporteDocente::DESTINATARIO_GRUPO => 'Por grupo',
            ReporteDocente::DESTINATARIO_TODOS_GRUPOS => 'Todos los grupos',
            ReporteDocente::DESTINATARIO_INDIVIDUAL => 'Individual',
            ReporteDocente::DESTINATARIO_ADMINISTRACION => 'Administración',
            default => 'Destinatario',
        };
    }

    public static function clasesBadgeDestinatarioDocente(string $destinatario): string
    {
        return match ($destinatario) {
            ReporteDocente::DESTINATARIO_GRUPO => 'border-sky-200 bg-sky-50 text-sky-700',
            ReporteDocente::DESTINATARIO_TODOS_GRUPOS => 'border-blue-200 bg-blue-50 text-blue-700',
            ReporteDocente::DESTINATARIO_INDIVIDUAL => 'border-violet-200 bg-violet-50 text-violet-700',
            ReporteDocente::DESTINATARIO_ADMINISTRACION => 'border-indigo-200 bg-indigo-50 text-indigo-700',
            default => 'border-slate-200 bg-slate-100 text-slate-700',
        };
    }

    public static function formatearFechaCorta(?CarbonInterface $fecha): ?string
    {
        if ($fecha === null) {
            return null;
        }

        return sprintf(
            '%d %s %04d',
            $fecha->day,
            CalendarioPresentacion::nombreMesCorto($fecha->month),
            $fecha->year
        );
    }
}
