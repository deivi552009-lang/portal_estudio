<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f1f5f9;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;background-color:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
                    <tr>
                        <td style="background-color:#1e3a8a;padding:20px 24px;color:#ffffff;">
                            <p style="margin:0;font-size:12px;letter-spacing:0.8px;text-transform:uppercase;opacity:0.9;">Aula Digital — Portal Estudio</p>
                            <h1 style="margin:6px 0 0 0;font-size:20px;font-weight:bold;">Informe financiero</h1>
                            <p style="margin:4px 0 0 0;font-size:13px;opacity:0.95;">{{ $titulo }}</p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:24px;">
                            <p style="margin:0 0 12px 0;font-size:14px;line-height:1.5;">
                                Hola <strong>{{ $docenteNombre }}</strong>,
                            </p>
                            <p style="margin:0 0 18px 0;font-size:14px;line-height:1.5;color:#475569;">
                                Tu informe de <strong>Análisis y Control</strong> ha sido generado correctamente y se encuentra adjunto a este correo.
                            </p>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;font-size:13px;margin-bottom:18px;">
                                <tr style="background-color:#f8fafc;">
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;width:40%;">Título</td>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;font-weight:bold;color:#0f172a;text-align:right;">{{ $titulo }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;">Período analizado</td>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;text-align:right;">{{ $periodoTexto }}</td>
                                </tr>
                                <tr style="background-color:#f8fafc;">
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;">Formato del archivo</td>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;font-weight:bold;color:#1d4ed8;text-align:right;">{{ $formatoEtiqueta }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px;color:#64748b;">Generado el</td>
                                    <td style="padding:10px 14px;color:#0f172a;text-align:right;">{{ $generadoEn }} (America/Bogota)</td>
                                </tr>
                            </table>

                            @if (! empty($kpis['disponible']))
                                <p style="margin:0 0 8px 0;font-size:12px;font-weight:bold;letter-spacing:0.5px;text-transform:uppercase;color:#1e3a8a;">
                                    Resumen de indicadores
                                </p>
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;border:1px solid #bfdbfe;border-radius:8px;overflow:hidden;font-size:13px;margin-bottom:18px;">
                                    <tr style="background-color:#eff6ff;">
                                        <td style="padding:10px 14px;border-bottom:1px solid #bfdbfe;color:#1e3a8a;font-weight:bold;">Ingresos recaudados</td>
                                        <td style="padding:10px 14px;border-bottom:1px solid #bfdbfe;color:#047857;font-weight:bold;text-align:right;">
                                            {{ $kpis['ingresos_recaudados'] }} ({{ $kpis['pagos_count'] }} pagos)
                                        </td>
                                    </tr>
                                    <tr>
                                        <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;">Cumplimiento de meta</td>
                                        <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;text-align:right;">
                                            {{ $kpis['porcentaje_meta'] }} de {{ $kpis['meta'] }}
                                        </td>
                                    </tr>
                                    <tr style="background-color:#f8fafc;">
                                        <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;">Por vencer</td>
                                        <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#b45309;font-weight:bold;text-align:right;">{{ $kpis['por_vencer'] }}</td>
                                    </tr>
                                    <tr>
                                        <td style="padding:10px 14px;color:#64748b;">Cartera en mora</td>
                                        <td style="padding:10px 14px;color:#b91c1c;font-weight:bold;text-align:right;">
                                            {{ $kpis['cartera_mora'] }} ({{ $kpis['estudiantes_en_mora'] }} est.)
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            @if (! empty($resumenIaTexto))
                                <div style="background-color:#eff6ff;border-left:4px solid #1d4ed8;padding:12px 14px;margin-bottom:18px;border-radius:4px;">
                                    <p style="margin:0 0 6px 0;font-size:11px;font-weight:bold;letter-spacing:0.5px;text-transform:uppercase;color:#1e3a8a;">
                                        Análisis ejecutivo generado por IA
                                    </p>
                                    @foreach (preg_split('/\R+/', (string) $resumenIaTexto) ?: [(string) $resumenIaTexto] as $linea)
                                        @if (trim($linea) !== '')
                                            <p style="margin:0 0 5px 0;font-size:12.5px;line-height:1.5;color:#1e293b;">{{ trim($linea) }}</p>
                                        @endif
                                    @endforeach
                                </div>
                            @endif

                            <p style="margin:0;font-size:12px;line-height:1.5;color:#64748b;">
                                Archivo adjunto: <strong>{{ $archivoNombre }}</strong>. Conserva este reporte para tu control financiero y académico.
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <td style="background-color:#f8fafc;border-top:1px solid #e2e8f0;padding:14px 24px;font-size:11px;color:#94a3b8;text-align:center;">
                            Correo automático confidencial emitido desde Aula Digital / Portal Estudio. Por favor no respondas a este mensaje.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
