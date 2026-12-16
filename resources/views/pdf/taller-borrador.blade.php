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

        .badge-tipo {
            display: inline-block;
            background-color: #eff6ff;
            color: #1e40af;
            border: 1px solid #bfdbfe;
            border-radius: 4px;
            padding: 2px 8px;
            font-size: 8.5pt;
            font-weight: bold;
            text-transform: uppercase;
        }

        .titulo-taller {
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

        .bloque-instrucciones {
            background-color: #f0f9ff;
            border-left: 3px solid #0284c7;
            padding: 10px 12px;
            margin-bottom: 18px;
        }

        .bloque-instrucciones-titulo {
            font-size: 9.5pt;
            font-weight: bold;
            color: #0369a1;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin: 0 0 6px 0;
        }

        .bloque-instrucciones p {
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
                    <span class="institucion">Portal Estudio · Documento Académico</span>
                </td>
                <td style="text-align: right;">
                    <span class="badge-tipo">{{ $tipoEtiqueta }}</span>
                </td>
            </tr>
        </table>

        <h1 class="titulo-taller">{{ $titulo }}</h1>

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
                <span class="meta-etiqueta">Fecha y hora límite</span>
                <span class="meta-valor">
                    @if ($fechaLimiteTexto || $horaLimiteTexto)
                        {{ $fechaLimiteTexto ?: 'Por definir' }}@if ($horaLimiteTexto) · {{ $horaLimiteTexto }}@endif
                    @else
                        Por definir
                    @endif
                </span>
            </td>
        </tr>
        @if ($guiaTitulo || $porcentajeTexto)
            <tr>
                <td style="width: 50%;">
                    <span class="meta-etiqueta">Guía de estudio de referencia</span>
                    <span class="meta-valor">{{ $guiaTitulo ?: 'No asociada' }}</span>
                </td>
                <td style="width: 50%;">
                    <span class="meta-etiqueta">Ponderación</span>
                    <span class="meta-valor">{{ $porcentajeTexto ?: 'Sin porcentaje asignado' }}</span>
                </td>
            </tr>
        @endif
    </table>

    @if ($instruccionesLineas !== [])
        <div class="bloque-instrucciones">
            <p class="bloque-instrucciones-titulo">Instrucciones generales</p>
            <p>
                @foreach ($instruccionesLineas as $lineaInstruccion)@if (! $loop->first)<br>@endif{{ $lineaInstruccion }}@endforeach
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

    <div class="pie">
        Generado en Portal Estudio · {{ $generadoEn }}
    </div>
</body>
</html>
