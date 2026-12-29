<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Paz y Salvo {{ $pazYSalvo->numero_certificado }}</title>
    <style>
        @page { margin: 20mm 18mm 20mm 18mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; line-height: 1.5; color: #1e293b; margin: 0; }
        .header { border-bottom: 2px solid #1d4ed8; padding-bottom: 12px; margin-bottom: 20px; }
        .header table { width: 100%; border-collapse: collapse; }
        .brand { font-size: 14pt; font-weight: bold; color: #0f172a; margin: 0; }
        .sub { font-size: 8.5pt; color: #64748b; margin: 2px 0 0 0; }
        .badge { display: inline-block; background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; padding: 4px 10px; border-radius: 4px; font-size: 8.5pt; font-weight: bold; text-transform: uppercase; }
        .titulo { text-align: center; font-size: 16pt; font-weight: bold; color: #0f172a; margin: 24px 0 6px 0; letter-spacing: 0.5px; }
        .num { text-align: center; font-size: 9pt; color: #475569; margin: 0 0 22px 0; }
        .card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 16px; margin-bottom: 18px; }
        .grid { width: 100%; border-collapse: collapse; }
        .grid td { padding: 5px 8px; vertical-align: top; font-size: 9.5pt; }
        .label { color: #64748b; font-size: 8pt; font-weight: bold; text-transform: uppercase; display: block; }
        .cuerpo { text-align: justify; margin: 18px 0; font-size: 10.5pt; line-height: 1.65; }
        .monto-box { background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 6px; padding: 12px 16px; margin: 16px 0; }
        .firma { margin-top: 56px; width: 100%; }
        .firma td { text-align: center; vertical-align: bottom; }
        .linea-firma { border-top: 1px solid #334155; width: 220px; margin: 0 auto 6px auto; }
        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #94a3b8; text-align: center; border-top: 1px solid #e2e8f0; padding-top: 6px; }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td>
                    <p class="brand">Aula Digital · Portal Estudio</p>
                    <p class="sub">Certificación Oficial Emitida por {{ $docenteNombre }}</p>
                </td>
                <td style="text-align: right;">
                    <span class="badge">Paz y Salvo</span>
                </td>
            </tr>
        </table>
    </div>

    <h1 class="titulo">CERTIFICADO DE PAZ Y SALVO</h1>
    <p class="num">N° {{ $pazYSalvo->numero_certificado }} · Fecha de emisión: {{ $fechaEmision }}</p>

    <div class="card">
        <table class="grid">
            <tr>
                <td style="width: 55%;">
                    <span class="label">Estudiante</span>
                    <strong>{{ $estudianteNombre }}</strong>
                </td>
                <td style="width: 45%;">
                    <span class="label">Código</span>
                    <strong>{{ $estudianteCodigo }}</strong>
                </td>
            </tr>
            <tr>
                <td>
                    <span class="label">Documento de identidad</span>
                    {{ $estudianteDocumento }}
                </td>
                <td>
                    <span class="label">Correo electrónico</span>
                    {{ $estudianteCorreo }}
                </td>
            </tr>
            <tr>
                <td>
                    <span class="label">Programa / Curso</span>
                    {{ $programaNombre }}
                </td>
                <td>
                    <span class="label">Período / Alcance</span>
                    {{ $periodoEtiqueta }}
                </td>
            </tr>
        </table>
    </div>

    <p class="cuerpo">
        Por medio de la presente se certifica que <strong>{{ $estudianteNombre }}</strong>, identificado(a) con
        <strong>{{ $estudianteDocumento }}</strong>, se encuentra a <strong>PAZ Y SALVO</strong> por concepto de
        <strong>{{ $pazYSalvo->concepto }}</strong> correspondiente al alcance <strong>{{ $periodoEtiqueta }}</strong>,
        sin registrar saldos pendientes a la fecha de expedición de este documento.
    </p>

    <div class="monto-box">
        <span class="label">Total pagado registrado</span>
        <strong style="font-size: 13pt; color: #1e40af;">{{ $totalPagadoTexto }}</strong><br>
        <span style="font-size: 8.5pt; color: #475569;">Son: {{ $totalPagadoLetras }}. · Saldo pendiente: $0 COP</span>
    </div>

    @if ($pazYSalvo->observacion)
        <p style="font-size: 9pt; color: #475569; margin-top: 12px;">
            <strong>Observación:</strong> {{ $pazYSalvo->observacion }}
        </p>
    @endif

    <table class="firma">
        <tr>
            <td>
                <div class="linea-firma"></div>
                <strong>{{ $docenteNombre }}</strong><br>
                <span style="font-size: 8.5pt; color: #64748b;">Docente / Responsable Académico</span>
            </td>
        </tr>
    </table>

    <div class="footer">
        Documento generado electrónicamente desde Portal Estudio · {{ $pazYSalvo->numero_certificado }}
    </div>
</body>
</html>
