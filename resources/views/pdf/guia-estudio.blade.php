<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }}</title>
    <style>
        @page {
            margin: 22mm 18mm 22mm 18mm;
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 10.5pt;
            line-height: 1.5;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }

        .encabezado {
            border-bottom: 2px solid #1d4ed8;
            padding-bottom: 12px;
            margin-bottom: 16px;
        }

        .encabezado-top {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        .encabezado-top td {
            vertical-align: middle;
            padding: 0;
        }

        .institucion {
            font-size: 9pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: #1d4ed8;
        }

        .badge-tema {
            display: inline-block;
            background-color: #eff6ff;
            color: #1e40af;
            border: 1px solid #bfdbfe;
            border-radius: 4px;
            padding: 2px 8px;
            font-size: 8.5pt;
            font-weight: bold;
        }

        .titulo-guia {
            font-size: 16pt;
            font-weight: bold;
            color: #0f172a;
            margin: 6px 0 4px 0;
            line-height: 1.25;
        }

        .subtitulo-materia {
            font-size: 10pt;
            color: #475569;
            margin: 0;
        }

        .meta-tabla {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
            margin-bottom: 16px;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
        }

        .meta-tabla td {
            padding: 7px 10px;
            font-size: 9pt;
            border: 1px solid #e2e8f0;
            vertical-align: top;
        }

        .meta-etiqueta {
            font-weight: bold;
            color: #475569;
            display: block;
            font-size: 8pt;
            text-transform: uppercase;
            margin-bottom: 2px;
        }

        .meta-valor {
            color: #0f172a;
        }

        .bloque-resumen {
            background-color: #f0f9ff;
            border-left: 3px solid #0284c7;
            padding: 10px 12px;
            margin-bottom: 18px;
        }

        .bloque-resumen-titulo {
            font-size: 9.5pt;
            font-weight: bold;
            color: #0369a1;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin: 0 0 6px 0;
        }

        .bloque-resumen p {
            margin: 0;
            font-size: 9.5pt;
            color: #1e293b;
        }

        .cuerpo {
            margin-top: 6px;
        }

        .seccion-h1 {
            font-size: 12.5pt;
            font-weight: bold;
            color: #0f172a;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 3px;
            margin: 16px 0 8px 0;
        }

        .seccion-h2 {
            font-size: 11.5pt;
            font-weight: bold;
            color: #1e3a8a;
            margin: 14px 0 6px 0;
        }

        .seccion-h3 {
            font-size: 10.5pt;
            font-weight: bold;
            color: #334155;
            margin: 11px 0 5px 0;
        }

        .parrafo {
            margin: 0 0 9px 0;
            text-align: left;
        }

        .lista-numerada {
            width: 100%;
            border-collapse: collapse;
            margin: 4px 0 12px 0;
        }

        .lista-numerada td {
            padding: 3px 0;
            vertical-align: top;
        }

        .lista-numero {
            width: 28px;
            font-weight: bold;
            color: #1d4ed8;
            padding-right: 6px;
        }

        .lista-vinetas {
            margin: 4px 0 12px 0;
            padding-left: 20px;
        }

        .lista-vinetas li {
            margin-bottom: 4px;
        }

        .visual-ia {
            margin: 12px 0 14px 0;
            padding: 10px;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            text-align: center;
            page-break-inside: avoid;
        }

        .visual-ia img {
            max-width: 100%;
            height: auto;
        }

        .visual-ia figcaption {
            margin-top: 6px;
            font-size: 8.5pt;
            color: #475569;
        }

        .visual-ia-titulo {
            font-weight: bold;
            color: #1e293b;
        }

        .bloque-enlaces {
            margin-top: 18px;
            padding: 10px 12px;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            page-break-inside: avoid;
        }

        .bloque-enlaces-titulo {
            font-size: 9.5pt;
            font-weight: bold;
            color: #1e3a8a;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin: 0 0 6px 0;
        }

        .bloque-enlaces ul {
            margin: 0;
            padding-left: 18px;
            font-size: 9pt;
        }

        .bloque-enlaces li {
            margin-bottom: 3px;
            word-break: break-all;
            color: #1d4ed8;
        }

        .pie {
            margin-top: 24px;
            padding-top: 8px;
            border-top: 1px solid #e2e8f0;
            font-size: 8pt;
            color: #64748b;
            text-align: right;
        }
    </style>
</head>
<body>
    <div class="encabezado">
        <table class="encabezado-top">
            <tr>
                <td>
                    <span class="institucion">Portal Estudio · Guía de Estudio</span>
                </td>
                <td style="text-align: right;">
                    <span class="badge-tema">{{ $tema }}</span>
                </td>
            </tr>
        </table>

        <h1 class="titulo-guia">{{ $titulo }}</h1>

        <p class="subtitulo-materia">
            {{ $materiaNombre }}@if ($semestre !== null && $anio !== null) · Semestre {{ $semestre }} — {{ $anio }}@endif
        </p>
    </div>

    <table class="meta-tabla">
        <tr>
            <td style="width: 50%;">
                <span class="meta-etiqueta">Docente</span>
                <span class="meta-valor">{{ $docenteNombre }}</span>
            </td>
            <td style="width: 50%;">
                <span class="meta-etiqueta">Tema</span>
                <span class="meta-valor">{{ $tema }}</span>
            </td>
        </tr>
    </table>

    @if ($descripcionLineas !== [])
        <div class="bloque-resumen">
            <p class="bloque-resumen-titulo">Resumen</p>
            <p>
                @foreach ($descripcionLineas as $lineaDescripcion)@if (! $loop->first)<br>@endif{{ $lineaDescripcion }}@endforeach
            </p>
        </div>
    @endif

    <div class="cuerpo">
        @foreach ($bloques as $bloque)
            @if ($bloque['tipo'] === 'titulo')
                @if (($bloque['nivel'] ?? 2) === 1)
                    <h2 class="seccion-h1">{{ $bloque['texto'] }}</h2>
                @elseif (($bloque['nivel'] ?? 2) === 2)
                    <h3 class="seccion-h2">{{ $bloque['texto'] }}</h3>
                @else
                    <h4 class="seccion-h3">{{ $bloque['texto'] }}</h4>
                @endif
            @elseif ($bloque['tipo'] === 'lista_numerada')
                <table class="lista-numerada">
                    @foreach ($bloque['items'] as $item)
                        <tr>
                            <td class="lista-numero">{{ $item['numero'] }}.</td>
                            <td>{{ $item['texto'] }}</td>
                        </tr>
                    @endforeach
                </table>
            @elseif ($bloque['tipo'] === 'lista_vinetas')
                <ul class="lista-vinetas">
                    @foreach ($bloque['items'] as $itemTexto)
                        <li>{{ $itemTexto }}</li>
                    @endforeach
                </ul>
            @elseif ($bloque['tipo'] === 'parrafo')
                <p class="parrafo">
                    @foreach ($bloque['lineas'] as $lineaParrafo)@if (! $loop->first)<br>@endif{{ $lineaParrafo }}@endforeach
                </p>
            @elseif ($bloque['tipo'] === 'visual_ia')
                <figure class="visual-ia">
                    <img src="{{ $bloque['data_uri'] }}" alt="{{ $bloque['titulo'] }}">
                    <figcaption>
                        <span class="visual-ia-titulo">{{ $bloque['titulo'] }}</span>
                        @if (! empty($bloque['descripcion']))
                            — {{ $bloque['descripcion'] }}
                        @endif
                    </figcaption>
                </figure>
            @elseif ($bloque['tipo'] === 'imagen_adjunta')
                <figure class="visual-ia">
                    <img src="{{ $bloque['data_uri'] }}" alt="{{ $bloque['alt'] }}" style="max-width: 100%; max-height: 460px; height: auto;" />
                    @if (! empty($bloque['titulo']))
                        <figcaption>{{ $bloque['titulo'] }}</figcaption>
                    @endif
                </figure>
            @endif
        @endforeach
    </div>

    @if ($enlaces !== [])
        <div class="bloque-enlaces">
            <p class="bloque-enlaces-titulo">Enlaces complementarios</p>
            <ul>
                @foreach ($enlaces as $enlace)
                    <li>{{ $enlace }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="pie">
        Generado en Portal Estudio · {{ $generadoEn }}
    </div>
</body>
</html>
