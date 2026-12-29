<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Recibo N° {{ $pago->numero_recibo }}</title>
    <style>
        @page {
            margin: 18mm 18mm 18mm 18mm;
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9.5pt;
            line-height: 1.45;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }

        .encabezado {
            border-bottom: 2px solid #1d4ed8;
            padding-bottom: 12px;
            margin-bottom: 16px;
        }

        .encabezado-tabla {
            width: 100%;
            border-collapse: collapse;
        }

        .encabezado-tabla td {
            vertical-align: middle;
            padding: 0;
        }

        .marca {
            font-size: 13pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 2px 0;
            letter-spacing: -0.2px;
        }

        .marca-sub {
            font-size: 8.5pt;
            color: #64748b;
            margin: 0;
        }

        .badge-comprobante {
            display: inline-block;
            background-color: #eff6ff;
            color: #1e40af;
            border: 1px solid #bfdbfe;
            border-radius: 4px;
            padding: 4px 10px;
            font-size: 8pt;
            font-weight: bold;
            letter-spacing: 0.6px;
            text-transform: uppercase;
        }

        .resumen-recibo {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
        }

        .resumen-recibo td {
            padding: 9px 12px;
            border: 1px solid #e2e8f0;
            vertical-align: top;
        }

        .etiqueta {
            display: block;
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #64748b;
            margin-bottom: 2px;
        }

        .valor-fuerte {
            font-size: 10.5pt;
            font-weight: bold;
            color: #0f172a;
        }

        .badge-estado {
            display: inline-block;
            background-color: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            border-radius: 4px;
            padding: 2px 8px;
            font-size: 8pt;
            font-weight: bold;
        }

        .partes-tabla {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
            border: 1px solid #e2e8f0;
        }

        .partes-tabla th {
            background-color: #f1f5f9;
            color: #334155;
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            text-align: left;
            padding: 7px 12px;
            border: 1px solid #e2e8f0;
        }

        .partes-tabla td {
            width: 50%;
            padding: 10px 12px;
            border: 1px solid #e2e8f0;
            vertical-align: top;
            background-color: #ffffff;
        }

        .parte-nombre {
            font-size: 10.5pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 5px 0;
        }

        .parte-dato {
            font-size: 8.8pt;
            color: #334155;
            margin: 0 0 3px 0;
        }

        .parte-dato-label {
            color: #64748b;
            font-weight: bold;
        }

        .seccion-titulo {
            font-size: 9pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #1e3a8a;
            margin: 0 0 6px 0;
        }

        .detalle-tabla {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
            border: 1px solid #cbd5e1;
        }

        .detalle-tabla th {
            background-color: #1e3a8a;
            color: #ffffff;
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 8px 12px;
            text-align: left;
        }

        .detalle-tabla th.col-valor {
            text-align: right;
            width: 38%;
        }

        .detalle-tabla td {
            padding: 8px 12px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
            font-size: 9.2pt;
        }

        .detalle-tabla td.col-label {
            color: #475569;
            width: 62%;
        }

        .detalle-tabla td.col-valor {
            text-align: right;
            color: #0f172a;
            font-weight: bold;
            width: 38%;
        }

        .fila-alterna td {
            background-color: #f8fafc;
        }

        .fila-beca td {
            background-color: #f5f3ff;
            color: #5b21b6;
            border-top: 1px solid #ddd6fe;
            border-bottom: 1px solid #ddd6fe;
        }

        .fila-beca td.col-label,
        .fila-beca td.col-valor {
            color: #6d28d9;
            font-weight: bold;
        }

        .fila-descuento td {
            background-color: #ecfdf5;
            color: #065f46;
            border-top: 1px solid #a7f3d0;
            border-bottom: 1px solid #a7f3d0;
        }

        .fila-descuento td.col-label,
        .fila-descuento td.col-valor {
            color: #047857;
            font-weight: bold;
        }

        .fila-no-aplica td.col-valor {
            color: #64748b;
            font-weight: normal;
        }

        .fila-total-descuento td {
            background-color: #f8fafc;
            border-top: 1px solid #cbd5e1;
            border-bottom: 1px solid #cbd5e1;
        }

        .fila-total-descuento td.col-label,
        .fila-total-descuento td.col-valor {
            color: #0f172a;
            font-weight: bold;
        }

        .fila-pagado td {
            background-color: #eff6ff;
            border-top: 2px solid #1d4ed8;
            border-bottom: 2px solid #1d4ed8;
            padding: 11px 12px;
        }

        .fila-pagado td.col-label {
            color: #1e3a8a;
            font-size: 10pt;
            font-weight: bold;
        }

        .fila-pagado td.col-valor {
            color: #1d4ed8;
            font-size: 12pt;
            font-weight: bold;
        }

        .monto-letras {
            display: block;
            margin-top: 3px;
            font-size: 8.2pt;
            font-weight: normal;
            color: #1e40af;
        }

        .fila-saldo td {
            background-color: #f8fafc;
            border-bottom: none;
        }

        .texto-pagado-total {
            color: #047857;
            font-weight: bold;
        }

        .texto-pendiente {
            color: #b45309;
            font-weight: bold;
        }

        .nota-discreta {
            font-size: 8pt;
            color: #64748b;
            margin: 14px 0 0 0;
            line-height: 1.4;
        }

        .pie {
            margin-top: 24px;
            padding-top: 8px;
            border-top: 1px solid #cbd5e1;
            font-size: 8pt;
            color: #64748b;
        }

        .pie-tabla {
            width: 100%;
            border-collapse: collapse;
        }

        .pie-tabla td {
            padding: 0;
            vertical-align: top;
            font-size: 7.8pt;
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="encabezado">
        <table class="encabezado-tabla">
            <tr>
                <td style="width: 65%;">
                    <p class="marca">Aula Digital — Portal Estudio</p>
                    <p class="marca-sub">Comprobante digital de pago académico</p>
                </td>
                <td style="width: 35%; text-align: right;">
                    <span class="badge-comprobante">COMPROBANTE DE PAGO</span>
                </td>
            </tr>
        </table>
    </div>

    <table class="resumen-recibo">
        <tr>
            <td style="width: 44%;">
                <span class="etiqueta">Número de recibo</span>
                <span class="valor-fuerte">Recibo N° {{ $pago->numero_recibo }}</span>
            </td>
            <td style="width: 30%;">
                <span class="etiqueta">Fecha de pago</span>
                <span class="valor-fuerte">{{ $fechaPagoTexto }}</span>
            </td>
            <td style="width: 26%; text-align: right;">
                <span class="etiqueta">Estado</span>
                <span class="badge-estado">{{ $estadoEtiqueta }}</span>
            </td>
        </tr>
    </table>

    <table class="partes-tabla">
        <thead>
            <tr>
                <th>Estudiante</th>
                <th>Docente / Emisor</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <p class="parte-nombre">{{ $estudianteNombre }}</p>
                    <p class="parte-dato">
                        <span class="parte-dato-label">Correo:</span> {{ $estudianteCorreo }}
                    </p>
                    <p class="parte-dato">
                        <span class="parte-dato-label">Código:</span> {{ $estudianteCodigo }}
                    </p>
                    @if (! empty($programaNombre))
                        <p class="parte-dato">
                            <span class="parte-dato-label">Programa / Curso:</span> {{ $programaNombre }}
                        </p>
                    @endif
                    @if (! empty($programaNivelTexto))
                        <p class="parte-dato">
                            <span class="parte-dato-label">Ciclo cursando:</span> {{ $programaNivelTexto }}
                        </p>
                    @endif
                    @if (! empty($programaDuracionTexto))
                        <p class="parte-dato">
                            <span class="parte-dato-label">Duración:</span> {{ $programaDuracionTexto }}
                        </p>
                    @endif
                    @if ($mostrarAsignaturas)
                        <p class="parte-dato" style="margin-bottom: 0;">
                            <span class="parte-dato-label">Asignatura(s):</span> {{ $estudianteAsignaturasTexto }}
                        </p>
                    @endif
                </td>
                <td>
                    <p class="parte-nombre">{{ $docenteNombre }}</p>
                    @if ($docenteArea !== null)
                        <p class="parte-dato" style="margin-bottom: 0;">
                            <span class="parte-dato-label">Área:</span> {{ $docenteArea }}
                        </p>
                    @else
                        <p class="parte-dato" style="margin-bottom: 0; color: #64748b;">
                            Emisor registrado en Portal Estudio
                        </p>
                    @endif
                </td>
            </tr>
        </tbody>
    </table>

    <p class="seccion-titulo">Detalle del pago</p>
    <table class="detalle-tabla">
        <thead>
            <tr>
                <th>Descripción</th>
                <th class="col-valor">Valor / Información</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="col-label">Concepto</td>
                <td class="col-valor">{{ $conceptoTexto }}</td>
            </tr>
            @if (! empty($programaNombre))
                <tr class="fila-alterna">
                    <td class="col-label">Programa / Curso</td>
                    <td class="col-valor">
                        {{ $programaNombre }}@if (! empty($programaNivelTexto)) — {{ $programaNivelTexto }}@elseif (! empty($programaDuracionTexto)) ({{ $programaDuracionTexto }})@endif
                    </td>
                </tr>
            @endif
            <tr class="{{ ! empty($programaNombre) ? '' : 'fila-alterna' }}">
                <td class="col-label">Tipo de pago</td>
                <td class="col-valor">{{ $tipoPagoEtiqueta }}</td>
            </tr>
            <tr class="{{ ! empty($programaNombre) ? 'fila-alterna' : '' }}">
                <td class="col-label">Método de pago</td>
                <td class="col-valor">{{ $metodoPagoEtiqueta }}</td>
            </tr>
            @if ($referenciaTexto !== null)
                <tr class="fila-alterna">
                    <td class="col-label">Referencia</td>
                    <td class="col-valor">{{ $referenciaTexto }}</td>
                </tr>
            @endif
            <tr>
                <td class="col-label">Valor original del concepto</td>
                <td class="col-valor">{{ $valorOriginalTexto }}</td>
            </tr>
            @if (($cuotaMatriculaIncluida ?? 0) > 0)
                <tr class="fila-alterna">
                    <td class="col-label">Cuota de matrícula incluida en esta mensualidad</td>
                    <td class="col-valor">{{ $cuotaMatriculaIncluidaTexto }}</td>
                </tr>
            @endif
            @if (($becaMonto ?? 0) > 0)
                <tr class="fila-beca">
                    <td class="col-label">Beca aplicada: {{ $becaNombre }}</td>
                    <td class="col-valor">{{ $becaMontoTexto }}</td>
                </tr>
            @else
                <tr class="fila-no-aplica">
                    <td class="col-label">Beca aplicada</td>
                    <td class="col-valor">No aplica</td>
                </tr>
            @endif
            @if (($descuentoMonto ?? 0) > 0)
                <tr class="fila-descuento">
                    <td class="col-label">Descuento aplicado: {{ $descuentoNombre }}</td>
                    <td class="col-valor">{{ $descuentoMontoTexto }}</td>
                </tr>
            @else
                <tr class="fila-no-aplica">
                    <td class="col-label">Descuento aplicado</td>
                    <td class="col-valor">No aplica</td>
                </tr>
            @endif
            @if (($becaMonto ?? 0) > 0 && ($descuentoMonto ?? 0) > 0)
                <tr class="fila-total-descuento">
                    <td class="col-label">Total descontado (beca + descuento)</td>
                    <td class="col-valor">{{ $totalDescontadoTexto }}</td>
                </tr>
            @endif
            <tr class="fila-pagado">
                <td class="col-label">
                    Monto pagado en este recibo
                    <span class="monto-letras">{{ $montoPagadoLetras }}</span>
                </td>
                <td class="col-valor">{{ $montoPagadoTexto }}</td>
            </tr>
            <tr class="fila-saldo">
                <td class="col-label">Saldo restante del concepto</td>
                <td class="col-valor">
                    @if ($saldoRestante === 0)
                        <span class="texto-pagado-total">$0 COP — Pagado en su totalidad</span>
                    @else
                        <span class="texto-pendiente">{{ $saldoRestanteTexto }}</span>
                    @endif
                </td>
            </tr>
        </tbody>
    </table>

    <p class="nota-discreta">
        Conserve este comprobante como constancia de su transacción. Los valores están expresados en pesos colombianos (COP).
    </p>

    <div class="pie">
        <table class="pie-tabla">
            <tr>
                <td style="width: 60%;">
                    Comprobante emitido desde Aula Digital / Portal Estudio
                </td>
                <td style="width: 40%; text-align: right;">
                    Generado: {{ $generadoEn }} (America/Bogota)
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
