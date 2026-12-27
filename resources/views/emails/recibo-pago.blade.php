<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Comprobante de pago {{ $numeroRecibo }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f1f5f9;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;background-color:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
                    <tr>
                        <td style="background-color:#2563eb;padding:20px 24px;color:#ffffff;">
                            <p style="margin:0;font-size:12px;letter-spacing:0.8px;text-transform:uppercase;opacity:0.9;">Aula Digital — Portal Estudio</p>
                            <h1 style="margin:6px 0 0 0;font-size:20px;font-weight:bold;">Comprobante de pago</h1>
                            <p style="margin:4px 0 0 0;font-size:13px;opacity:0.95;">Recibo N° {{ $numeroRecibo }}</p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:24px;">
                            <p style="margin:0 0 12px 0;font-size:14px;line-height:1.5;">
                                Hola <strong>{{ $estudianteNombre }}</strong> ({{ $estudianteCodigo }}),
                            </p>
                            <p style="margin:0 0 18px 0;font-size:14px;line-height:1.5;color:#475569;">
                                El docente <strong>{{ $docenteNombre }}</strong> ha registrado tu pago correctamente. A continuación encontrarás el resumen y el comprobante oficial en formato PDF adjunto a este correo.
                            </p>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;font-size:13px;">
                                <tr style="background-color:#f8fafc;">
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;width:42%;">Concepto</td>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;font-weight:bold;color:#0f172a;text-align:right;">{{ $concepto }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;">Tipo de pago</td>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;text-align:right;">{{ $tipoPagoEtiqueta }}</td>
                                </tr>
                                <tr style="background-color:#f8fafc;">
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;">Método de pago</td>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;text-align:right;">{{ $metodoPagoEtiqueta }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;">Fecha de pago</td>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;text-align:right;">{{ $fechaPagoTexto }}</td>
                                </tr>
                                @if (! empty($referencia))
                                    <tr style="background-color:#f8fafc;">
                                        <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;">Referencia</td>
                                        <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;text-align:right;">{{ $referencia }}</td>
                                    </tr>
                                @endif
                                <tr>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;">Valor original del concepto</td>
                                    <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;text-align:right;">{{ $valorOriginal }}</td>
                                </tr>
                                @if (($cuotaMatriculaIncluida ?? 0) > 0)
                                    <tr style="background-color:#eff6ff;">
                                        <td style="padding:10px 14px;border-bottom:1px solid #bfdbfe;color:#1e3a8a;">Cuota de matrícula incluida en esta mensualidad</td>
                                        <td style="padding:10px 14px;border-bottom:1px solid #bfdbfe;color:#1d4ed8;font-weight:bold;text-align:right;">{{ $cuotaMatriculaIncluidaFormateado }}</td>
                                    </tr>
                                @endif
                                @if ($descuentoMonto > 0)
                                    <tr style="background-color:#ecfdf5;">
                                        <td style="padding:10px 14px;border-bottom:1px solid #d1fae5;color:#065f46;font-weight:bold;">
                                            Descuento{{ ! empty($descuentoNombre) ? ' ('.$descuentoNombre.')' : '' }}
                                        </td>
                                        <td style="padding:10px 14px;border-bottom:1px solid #d1fae5;color:#047857;font-weight:bold;text-align:right;">
                                            - {{ $descuentoFormateado }}
                                        </td>
                                    </tr>
                                @endif
                                <tr style="background-color:#eff6ff;">
                                    <td style="padding:12px 14px;border-bottom:1px solid #bfdbfe;color:#1e3a8a;font-weight:bold;font-size:14px;">Monto pagado</td>
                                    <td style="padding:12px 14px;border-bottom:1px solid #bfdbfe;color:#1d4ed8;font-weight:bold;font-size:15px;text-align:right;">{{ $montoPagado }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px;color:#64748b;">Saldo restante del concepto</td>
                                    <td style="padding:10px 14px;font-weight:bold;color:{{ $saldoRestante === 0 ? '#047857' : '#b45309' }};text-align:right;">
                                        @if ($saldoRestante === 0)
                                            {{ $saldoRestanteFormateado }} — Pagado en su totalidad
                                        @else
                                            {{ $saldoRestanteFormateado }}
                                        @endif
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:18px 0 0 0;font-size:12px;line-height:1.5;color:#64748b;">
                                Adjuntamos tu recibo en PDF (<strong>recibo-{{ $numeroRecibo }}.pdf</strong>) para tu control personal.
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <td style="background-color:#f8fafc;border-top:1px solid #e2e8f0;padding:14px 24px;font-size:11px;color:#94a3b8;text-align:center;">
                            Correo automático emitido desde Aula Digital / Portal Estudio. Por favor no respondas a este mensaje.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
