<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }}</title>
    <style>
        @page {
            margin: 20mm 18mm 20mm 18mm;
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 10pt;
            line-height: 1.45;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }

        .encabezado {
            border-bottom: 2px solid #1d4ed8;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }

        .encabezado-top {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }

        .encabezado-top td {
            vertical-align: middle;
            padding: 0;
        }

        .institucion {
            font-size: 8.5pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            color: #1d4ed8;
        }

        .badge-tipo {
            display: inline-block;
            background-color: #eff6ff;
            color: #1e40af;
            border: 1px solid #bfdbfe;
            border-radius: 4px;
            padding: 2px 8px;
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
        }

        .titulo {
            font-size: 15.5pt;
            font-weight: bold;
            color: #0f172a;
            margin: 6px 0 3px 0;
            line-height: 1.25;
        }

        .subtitulo {
            font-size: 9.5pt;
            color: #475569;
            margin: 0;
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
            font-size: 8.8pt;
            border: 1px solid #e2e8f0;
            vertical-align: top;
        }

        .meta-etiqueta {
            font-weight: bold;
            color: #475569;
            display: block;
            font-size: 7.5pt;
            text-transform: uppercase;
            margin-bottom: 2px;
        }

        .instrucciones {
            background-color: #f0f9ff;
            border-left: 3px solid #0284c7;
            padding: 8px 11px;
            margin-bottom: 16px;
            font-size: 9pt;
            color: #1e293b;
        }

        .pregunta-card {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 11px 13px;
            margin-bottom: 14px;
            page-break-inside: avoid;
        }

        .pregunta-meta {
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #1d4ed8;
            margin: 0 0 4px 0;
        }

        .pregunta-enunciado {
            font-size: 10.2pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 8px 0;
        }

        .visual-ia {
            margin: 8px 0 10px 0;
            padding: 8px;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 5px;
            text-align: center;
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

        .opciones-tabla {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }

        .opciones-tabla td {
            padding: 4px 4px;
            vertical-align: top;
            font-size: 9.5pt;
        }

        .opcion-marca {
            width: 24px;
            font-weight: bold;
            color: #334155;
        }

        .lineas-respuesta {
            margin-top: 8px;
        }

        .linea-escritura {
            border-bottom: 1px solid #94a3b8;
            height: 20px;
            margin-bottom: 6px;
        }

        .pie {
            margin-top: 20px;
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
                    <span class="institucion">Portal Estudio · Evaluación Académica</span>
                </td>
                <td style="text-align: right;">
                    <span class="badge-tipo">{{ $tipoEtiqueta }} · {{ $estadoEtiqueta }}</span>
                </td>
            </tr>
        </table>

        <h1 class="titulo">{{ $titulo }}</h1>

        <p class="subtitulo">
            {{ $materiaNombre }}@if ($semestre !== null && $anio !== null) · Semestre {{ $semestre }} — {{ $anio }}@endif
        </p>
    </div>

    <table class="meta-tabla">
        <tr>
            <td style="width: 50%;">
                <span class="meta-etiqueta">Docente</span>
                <span>{{ $docenteNombre }}</span>
            </td>
            <td style="width: 50%;">
                <span class="meta-etiqueta">Fecha y horario</span>
                <span>{{ $fechaTexto }} · {{ $horarioTexto }}</span>
            </td>
        </tr>
        <tr>
            <td style="width: 50%;">
                <span class="meta-etiqueta">Nombre del estudiante</span>
                <span>________________________________________</span>
            </td>
            <td style="width: 50%;">
                <span class="meta-etiqueta">Ponderación</span>
                <span>{{ $porcentajeTexto }}</span>
            </td>
        </tr>
    </table>

    <div class="instrucciones">
        Lee cuidadosamente cada pregunta antes de responder. En las preguntas de selección marca una única respuesta; en las preguntas abiertas responde de forma clara y ordenada.
    </div>

    @forelse ($preguntas as $pregunta)
        <div class="pregunta-card">
            <p class="pregunta-meta">
                Pregunta {{ $pregunta['numero'] }} · {{ $pregunta['tipo_etiqueta'] }}
            </p>
            @if (! empty($pregunta['segmentos_enunciado']))
                @foreach ($pregunta['segmentos_enunciado'] as $segmento)
                    @if (($segmento['tipo'] ?? '') === 'imagen')
                        <figure class="visual-ia">
                            <img src="{{ $segmento['data_uri'] }}" alt="{{ $segmento['alt'] }}" style="max-width: 100%; max-height: 360px; height: auto;" />
                        </figure>
                    @else
                        <p class="pregunta-enunciado">{{ $segmento['contenido'] }}</p>
                    @endif
                @endforeach
            @else
                <p class="pregunta-enunciado">{{ $pregunta['enunciado'] }}</p>
            @endif

            @if (! empty($pregunta['visual']))
                <figure class="visual-ia">
                    <img src="{{ $pregunta['visual']['data_uri'] }}" alt="{{ $pregunta['visual']['titulo'] }}">
                    <figcaption>
                        <span class="visual-ia-titulo">{{ $pregunta['visual']['titulo'] }}</span>
                        @if (! empty($pregunta['visual']['descripcion']))
                            — {{ $pregunta['visual']['descripcion'] }}
                        @endif
                    </figcaption>
                </figure>
            @endif

            @if ($pregunta['tipo'] === 'oracion')
                <div class="lineas-respuesta">
                    <div class="linea-escritura"></div>
                    <div class="linea-escritura"></div>
                    <div class="linea-escritura"></div>
                </div>
            @else
                <table class="opciones-tabla">
                    @foreach ($pregunta['opciones'] as $opcion)
                        <tr>
                            <td class="opcion-marca">(&nbsp;&nbsp;) {{ $opcion['letra'] }}.</td>
                            <td>{{ $opcion['texto'] }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif
        </div>
    @empty
        <p>Esta evaluación aún no contiene preguntas registradas.</p>
    @endforelse

    <div class="pie">
        Generado en Portal Estudio · {{ $generadoEn }}
    </div>
</body>
</html>
