<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }}</title>
    <style>
        @page {
            margin: 15mm 14mm 15mm 14mm;
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8.5pt;
            line-height: 1.4;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }

        .encabezado {
            border-bottom: 2px solid #1d4ed8;
            padding-bottom: 10px;
            margin-bottom: 12px;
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
            font-size: 12.5pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 2px 0;
        }

        .marca-sub {
            font-size: 8.2pt;
            color: #64748b;
            margin: 0;
        }

        .badge-informe {
            display: inline-block;
            background-color: #eff6ff;
            color: #1e40af;
            border: 1px solid #bfdbfe;
            border-radius: 4px;
            padding: 4px 10px;
            font-size: 7.5pt;
            font-weight: bold;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .titulo-informe {
            font-size: 12pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 8px 0;
        }

        .meta-tabla {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
        }

        .meta-tabla td {
            padding: 6px 9px;
            border: 1px solid #e2e8f0;
            vertical-align: top;
            width: 33.33%;
        }

        .etiqueta {
            display: block;
            font-size: 6.8pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #64748b;
            margin-bottom: 2px;
        }

        .valor-meta {
            font-size: 8.4pt;
            font-weight: bold;
            color: #0f172a;
        }

        .seccion-titulo {
            font-size: 8.5pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #1e3a8a;
            margin: 14px 0 6px 0;
            padding-bottom: 3px;
            border-bottom: 1px solid #cbd5e1;
        }

        .kpi-tabla {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 12px -6px;
        }

        .kpi-card {
            width: 25%;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-top: 3px solid #1d4ed8;
            padding: 8px 9px;
            vertical-align: top;
        }

        .kpi-card-verde {
            border-top-color: #047857;
        }

        .kpi-card-ambar {
            border-top-color: #b45309;
        }

        .kpi-card-rojo {
            border-top-color: #b91c1c;
        }

        .kpi-valor {
            font-size: 11pt;
            font-weight: bold;
            color: #0f172a;
            margin: 2px 0;
        }

        .kpi-detalle {
            font-size: 7.2pt;
            color: #64748b;
            margin: 0;
        }

        .bloque-ia {
            background-color: #eff6ff;
            border: 1px solid #bfdbfe;
            border-left: 4px solid #1d4ed8;
            padding: 9px 12px;
            margin-bottom: 12px;
        }

        .bloque-ia-titulo {
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #1e3a8a;
            margin: 0 0 5px 0;
        }

        .bloque-ia-texto {
            font-size: 8.2pt;
            color: #1e293b;
            margin: 0 0 4px 0;
            line-height: 1.45;
        }

        .bloque-ia-texto:last-child {
            margin-bottom: 0;
        }

        .datos-tabla {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            border: 1px solid #cbd5e1;
        }

        .datos-tabla th {
            background-color: #1e3a8a;
            color: #ffffff;
            font-size: 7.2pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 6px 7px;
            text-align: left;
            border-bottom: 1px solid #1e3a8a;
        }

        .datos-tabla th.num,
        .datos-tabla td.num {
            text-align: right;
            white-space: nowrap;
        }

        .datos-tabla th.centro,
        .datos-tabla td.centro {
            text-align: center;
        }

        .datos-tabla td {
            padding: 5px 7px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
            font-size: 7.7pt;
            color: #1e293b;
        }

        .fila-alterna td {
            background-color: #f8fafc;
        }

        .fila-total td {
            background-color: #eff6ff;
            border-top: 1.5px solid #1d4ed8;
            font-weight: bold;
            color: #1e3a8a;
            padding: 6px 7px;
        }

        .texto-vacio {
            color: #64748b;
            font-style: italic;
            text-align: center;
            padding: 10px 7px;
        }

        .badge-mora {
            display: inline-block;
            background-color: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            border-radius: 3px;
            padding: 1px 5px;
            font-size: 6.8pt;
            font-weight: bold;
        }

        .pie {
            margin-top: 18px;
            padding-top: 7px;
            border-top: 1px solid #cbd5e1;
        }

        .pie-tabla {
            width: 100%;
            border-collapse: collapse;
        }

        .pie-tabla td {
            padding: 0;
            font-size: 7.2pt;
            color: #64748b;
            vertical-align: top;
        }
    </style>
</head>
<body>
    @php
        $fmtCop = static fn (int $valor): string => \App\Support\CobrosPresentacion::formatearCop($valor, true);
        $rangoTexto = ($fecha_inicio !== '' && $fecha_fin !== '')
            ? "{$fecha_inicio} al {$fecha_fin}"
            : ($fecha_inicio !== '' ? "Desde {$fecha_inicio}" : ($fecha_fin !== '' ? "Hasta {$fecha_fin}" : 'Período completo'));
    @endphp

    <div class="encabezado">
        <table class="encabezado-tabla">
            <tr>
                <td style="width: 68%;">
                    <p class="marca">Aula Digital — Portal Estudio</p>
                    <p class="marca-sub">Informe Financiero y Analítica</p>
                </td>
                <td style="width: 32%; text-align: right;">
                    <span class="badge-informe">INFORME FINANCIERO</span>
                </td>
            </tr>
        </table>
    </div>

    <p class="titulo-informe">{{ $titulo }}</p>

    <table class="meta-tabla">
        <tr>
            <td>
                <span class="etiqueta">Semestre / Período</span>
                <span class="valor-meta">{{ $semestre_etiqueta }}</span>
            </td>
            <td>
                <span class="etiqueta">Rango de fechas</span>
                <span class="valor-meta">{{ $rangoTexto }}</span>
            </td>
            <td>
                <span class="etiqueta">Fecha de generación</span>
                <span class="valor-meta">{{ $generado_en }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="etiqueta">Grupo</span>
                <span class="valor-meta">{{ $grupo_etiqueta }}</span>
            </td>
            <td>
                <span class="etiqueta">Concepto</span>
                <span class="valor-meta">{{ $concepto_etiqueta }}</span>
            </td>
            <td>
                <span class="etiqueta">Docente responsable</span>
                <span class="valor-meta">{{ $docente_nombre }}</span>
            </td>
        </tr>
    </table>

    @if (! empty($opciones['incluir_resumen']))
        <p class="seccion-titulo">Resumen ejecutivo y KPIs</p>
        <table class="kpi-tabla">
            <tr>
                <td class="kpi-card kpi-card-verde">
                    <span class="etiqueta">Ingresos recaudados</span>
                    <p class="kpi-valor">{{ $fmtCop((int) ($kpis['ingresos_recaudados'] ?? 0)) }}</p>
                    <p class="kpi-detalle">{{ (int) ($kpis['pagos_count'] ?? 0) }} pagos registrados</p>
                </td>
                <td class="kpi-card">
                    <span class="etiqueta">Cumplimiento meta</span>
                    <p class="kpi-valor">{{ number_format((float) ($kpis['porcentaje_meta'] ?? 0), 1, ',', '.') }}%</p>
                    <p class="kpi-detalle">Meta: {{ $fmtCop((int) ($kpis['meta'] ?? 0)) }}</p>
                </td>
                <td class="kpi-card kpi-card-ambar">
                    <span class="etiqueta">Por vencer</span>
                    <p class="kpi-valor">{{ $fmtCop((int) ($kpis['por_vencer'] ?? 0)) }}</p>
                    <p class="kpi-detalle">{{ (int) ($kpis['cuotas_por_vencer'] ?? 0) }} cuotas vigentes</p>
                </td>
                <td class="kpi-card kpi-card-rojo">
                    <span class="etiqueta">Cartera en mora</span>
                    <p class="kpi-valor">{{ $fmtCop((int) ($kpis['cartera_mora'] ?? 0)) }}</p>
                    <p class="kpi-detalle">{{ (int) ($kpis['estudiantes_en_mora'] ?? 0) }} en mora · {{ (int) ($kpis['estudiantes_saldo_pendiente'] ?? 0) }} con saldo</p>
                </td>
            </tr>
        </table>
    @endif

    @if (! empty($opciones['incluir_resumen_ia']) && ! empty($resumen_ia_texto))
        <div class="bloque-ia">
            <p class="bloque-ia-titulo">Resumen ejecutivo y análisis generado por IA</p>
            @foreach (preg_split('/\R+/', (string) $resumen_ia_texto) ?: [(string) $resumen_ia_texto] as $parrafo)
                @if (trim($parrafo) !== '')
                    <p class="bloque-ia-texto">{{ trim($parrafo) }}</p>
                @endif
            @endforeach
        </div>
    @endif

    @if (! empty($opciones['incluir_arqueo']))
        <p class="seccion-titulo">Arqueo por medio de pago</p>
        <table class="datos-tabla">
            <thead>
                <tr>
                    <th style="width: 44%;">Medio de pago</th>
                    <th class="centro" style="width: 16%;">Pagos</th>
                    <th class="num" style="width: 24%;">Total recaudado</th>
                    <th class="num" style="width: 16%;">Participación</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($arqueo_medios as $idx => $medio)
                    <tr class="{{ $idx % 2 === 1 ? 'fila-alterna' : '' }}">
                        <td>{{ $medio['etiqueta'] }}</td>
                        <td class="centro">{{ (int) $medio['cantidad'] }}</td>
                        <td class="num">{{ $fmtCop((int) $medio['total']) }}</td>
                        <td class="num">{{ number_format((float) $medio['porcentaje'], 1, ',', '.') }}%</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="texto-vacio">No hay pagos registrados para el arqueo en este período.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endif

    @if (! empty($opciones['incluir_auditoria']))
        <p class="seccion-titulo">Auditoría de caja</p>
        <table class="datos-tabla">
            <thead>
                <tr>
                    <th style="width: 46%;">Indicador</th>
                    <th class="centro" style="width: 18%;">Cantidad</th>
                    <th class="num" style="width: 36%;">Total registrado</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Descuentos aplicados</td>
                    <td class="centro">{{ (int) ($auditoria['descuentos_count'] ?? 0) }}</td>
                    <td class="num">{{ $fmtCop((int) ($auditoria['descuentos_total'] ?? 0)) }}</td>
                </tr>
                <tr class="fila-alterna">
                    <td>Becas aplicadas</td>
                    <td class="centro">{{ (int) ($auditoria['becas_count'] ?? 0) }}</td>
                    <td class="num">{{ $fmtCop((int) ($auditoria['becas_total'] ?? 0)) }}</td>
                </tr>
                <tr>
                    <td>Abonos parciales registrados</td>
                    <td class="centro">{{ (int) ($auditoria['abonos_count'] ?? 0) }}</td>
                    <td class="num">—</td>
                </tr>
            </tbody>
        </table>
    @endif

    @if (! empty($opciones['incluir_recaudos']))
        @php
            $sumaRecaudos = 0;
            $sumaDescuentos = 0;
        @endphp
        <p class="seccion-titulo">Desglose detallado de recaudos</p>
        <table class="datos-tabla">
            <thead>
                <tr>
                    <th style="width: 11%;">Fecha</th>
                    <th style="width: 13%;">Recibo</th>
                    <th style="width: 22%;">Estudiante</th>
                    <th style="width: 18%;">Concepto</th>
                    <th style="width: 12%;">Método</th>
                    <th class="num" style="width: 11%;">Descuento</th>
                    <th class="num" style="width: 13%;">Monto</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recaudos as $idx => $rec)
                    @php
                        $sumaRecaudos += (int) $rec['monto'];
                        $sumaDescuentos += (int) $rec['descuento'];
                    @endphp
                    <tr class="{{ $idx % 2 === 1 ? 'fila-alterna' : '' }}">
                        <td>{{ $rec['fecha'] }}</td>
                        <td>{{ $rec['numero_recibo'] }}</td>
                        <td>{{ $rec['estudiante'] }}</td>
                        <td>{{ $rec['concepto'] }}</td>
                        <td>{{ $rec['metodo'] }}</td>
                        <td class="num">{{ (int) $rec['descuento'] > 0 ? $fmtCop((int) $rec['descuento']) : '—' }}</td>
                        <td class="num">{{ $fmtCop((int) $rec['monto']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="texto-vacio">No se encontraron recaudos registrados para los filtros seleccionados.</td>
                    </tr>
                @endforelse
                @if (count($recaudos) > 0)
                    <tr class="fila-total">
                        <td colspan="5">Total ({{ count($recaudos) }} pagos)</td>
                        <td class="num">{{ $fmtCop($sumaDescuentos) }}</td>
                        <td class="num">{{ $fmtCop($sumaRecaudos) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    @endif

    @if (! empty($opciones['incluir_cartera']))
        @php
            $sumaCartera = 0;
        @endphp
        <p class="seccion-titulo">Cartera vencida, morosidad y antigüedad</p>
        <table class="datos-tabla">
            <thead>
                <tr>
                    <th style="width: 23%;">Estudiante</th>
                    <th style="width: 15%;">Grupo</th>
                    <th style="width: 17%;">Concepto</th>
                    <th style="width: 12%;">Vencimiento</th>
                    <th class="centro" style="width: 8%;">Días</th>
                    <th style="width: 12%;">Antigüedad</th>
                    <th class="num" style="width: 13%;">Saldo</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($cartera as $idx => $item)
                    @php
                        $sumaCartera += (int) $item['saldo'];
                    @endphp
                    <tr class="{{ $idx % 2 === 1 ? 'fila-alterna' : '' }}">
                        <td>{{ $item['estudiante'] }}</td>
                        <td>{{ $item['grupo'] }}</td>
                        <td>{{ $item['concepto'] }}</td>
                        <td>{{ $item['fecha_vencimiento'] }}</td>
                        <td class="centro">{{ (int) $item['dias_mora'] }}</td>
                        <td><span class="badge-mora">{{ $item['rango_etiqueta'] }}</span></td>
                        <td class="num">{{ $fmtCop((int) $item['saldo']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="texto-vacio">No hay cartera vencida registrada para los filtros seleccionados.</td>
                    </tr>
                @endforelse
                @if (count($cartera) > 0)
                    <tr class="fila-total">
                        <td colspan="6">Total cartera vencida ({{ count($cartera) }} registros)</td>
                        <td class="num">{{ $fmtCop($sumaCartera) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    @endif

    <div class="pie">
        <table class="pie-tabla">
            <tr>
                <td style="width: 62%;">
                    Documento confidencial emitido desde Aula Digital / Portal Estudio. Valores en pesos colombianos (COP).
                </td>
                <td style="width: 38%; text-align: right;">
                    Generado: {{ $generado_en }} (America/Bogota)
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
