<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Recibo Consolidado {{ $recibo->numero_recibo }}</title>
    <style>
        @page { margin: 16mm 15mm 18mm 15mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; line-height: 1.4; color: #1e293b; margin: 0; }
        .header { border-bottom: 2px solid #1d4ed8; padding-bottom: 10px; margin-bottom: 14px; }
        .header table { width: 100%; border-collapse: collapse; }
        .brand { font-size: 13pt; font-weight: bold; color: #0f172a; margin: 0; }
        .sub { font-size: 8pt; color: #64748b; margin: 2px 0 0 0; }
        .badge { display: inline-block; background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; padding: 4px 10px; border-radius: 4px; font-size: 8pt; font-weight: bold; text-transform: uppercase; }
        .info { width: 100%; border-collapse: collapse; background: #f8fafc; border: 1px solid #e2e8f0; margin-bottom: 14px; }
        .info td { padding: 7px 10px; border: 1px solid #e2e8f0; vertical-align: top; }
        .label { font-size: 7pt; font-weight: bold; color: #64748b; text-transform: uppercase; display: block; margin-bottom: 1px; }
        table.pagos { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.pagos th { background: #1e3a8a; color: #ffffff; font-size: 7.5pt; text-transform: uppercase; padding: 7px 6px; text-align: left; }
        table.pagos td { padding: 6px; border-bottom: 1px solid #e2e8f0; font-size: 8.5pt; }
        .text-right { text-align: right; }
        .totales { width: 100%; border-collapse: collapse; margin-top: 14px; }
        .totales td { padding: 6px 10px; border: 1px solid #e2e8f0; }
        .total-destacado { background: #eff6ff; color: #1e40af; font-weight: bold; font-size: 11pt; }
        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #94a3b8; text-align: center; border-top: 1px solid #e2e8f0; padding-top: 5px; }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td>
                    <p class="brand">Aula Digital · Portal Estudio</p>
                    <p class="sub">Emitido por {{ $docenteNombre }} · Fecha de corte: {{ $fechaEmision }}</p>
                </td>
                <td style="text-align: right;">
                    <span class="badge">Recibo Consolidado</span>
                </td>
            </tr>
        </table>
    </div>

    <table class="info">
        <tr>
            <td style="width: 34%;">
                <span class="label">N° Recibo Consolidado</span>
                <strong>{{ $recibo->numero_recibo }}</strong>
            </td>
            <td style="width: 36%;">
                <span class="label">Estudiante</span>
                <strong>{{ $estudianteNombre }}</strong> ({{ $estudianteCodigo }})
            </td>
            <td style="width: 30%;">
                <span class="label">Documento</span>
                {{ $estudianteDocumento }}
            </td>
        </tr>
        <tr>
            <td>
                <span class="label">Programa / Curso</span>
                {{ $programaNombre }}
            </td>
            <td colspan="2">
                <span class="label">Concepto</span>
                {{ $recibo->concepto }} · {{ $estudianteCorreo }}
            </td>
        </tr>
    </table>

    <p style="font-size: 8.5pt; font-weight: bold; margin: 10px 0 4px 0; color: #0f172a;">Detalle de pagos registrados hasta la fecha ({{ count($detalles) }})</p>
    <table class="pagos">
        <thead>
            <tr>
                <th>Recibo</th>
                <th>Fecha</th>
                <th>Concepto</th>
                <th>Método</th>
                <th>Tipo</th>
                <th class="text-right">Monto pagado</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($detalles as $item)
                <tr>
                    <td>{{ $item['numero_recibo'] ?? '—' }}</td>
                    <td>{{ $item['fecha_pago'] ?? '—' }}</td>
                    <td>{{ $item['concepto'] ?? 'Concepto' }}</td>
                    <td>{{ $item['metodo_pago'] ?? '—' }}</td>
                    <td>{{ $item['tipo_pago'] ?? '—' }}</td>
                    <td class="text-right"><strong>${{ number_format((int) ($item['monto'] ?? 0), 0, ',', '.') }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totales">
        <tr>
            <td style="width: 65%;"><span class="label">Total facturado</span><strong>{{ $totalFacturadoTexto }}</strong></td>
            <td style="width: 35%;" class="text-right"><span class="label">Saldo pendiente</span><strong style="color: {{ (int) $recibo->saldo_pendiente > 0 ? '#be123c' : '#047857' }};">{{ $saldoPendienteTexto }}</strong></td>
        </tr>
        <tr class="total-destacado">
            <td>TOTAL PAGADO HASTA LA FECHA<br><span style="font-size: 7.5pt; font-weight: normal; color: #475569;">Son: {{ $totalPagadoLetras }}.</span></td>
            <td class="text-right">{{ $totalPagadoTexto }}</td>
        </tr>
    </table>

    @if ($recibo->observacion)
        <p style="font-size: 8.5pt; color: #475569; margin-top: 10px;">
            <strong>Observación:</strong> {{ $recibo->observacion }}
        </p>
    @endif

    <div class="footer">
        Comprobante consolidado generado desde Portal Estudio · {{ $recibo->numero_recibo }}
    </div>
</body>
</html>
