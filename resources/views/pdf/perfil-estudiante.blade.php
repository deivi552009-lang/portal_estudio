<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Perfil {{ $perfil['encabezado']['nombre'] ?? 'Estudiante' }}</title>
    <style>
        @page { margin: 15mm 15mm 16mm 15mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.8pt; line-height: 1.4; color: #1e293b; margin: 0; }
        .header { border-bottom: 2px solid #2563eb; padding-bottom: 10px; margin-bottom: 14px; }
        .header table { width: 100%; border-collapse: collapse; }
        .title { font-size: 13pt; font-weight: bold; color: #0f172a; margin: 0; }
        .sub { font-size: 8pt; color: #64748b; margin: 2px 0 0 0; }
        h2 { font-size: 9.5pt; color: #1d4ed8; border-bottom: 1px solid #dbeafe; padding-bottom: 3px; margin: 14px 0 6px 0; text-transform: uppercase; letter-spacing: 0.4px; }
        table.grid { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.grid td { padding: 5px 8px; border: 1px solid #e2e8f0; vertical-align: top; width: 50%; }
        .label { font-size: 7pt; font-weight: bold; color: #64748b; text-transform: uppercase; display: block; }
        table.list { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.list th { background: #f1f5f9; color: #334155; font-size: 7.5pt; text-transform: uppercase; padding: 5px 6px; border: 1px solid #e2e8f0; text-align: left; }
        table.list td { padding: 5px 6px; border: 1px solid #e2e8f0; font-size: 8.2pt; }
        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7pt; color: #94a3b8; text-align: center; border-top: 1px solid #e2e8f0; padding-top: 4px; }
    </style>
</head>
<body>
    @php
        $enc = $perfil['encabezado'];
        $info = $perfil['informacion_personal'];
        $notasRes = $perfil['notas_calificaciones']['resumen'];
        $periodosLista = $perfil['notas_calificaciones']['periodos_academicos_lista'];
        $cursosPlanos = $perfil['notas_calificaciones']['cursos_diplomados_planos'];
    @endphp

    <div class="header">
        <table>
            <tr>
                <td>
                    <p class="title">Ficha Integral del Estudiante</p>
                    <p class="sub">{{ $enc['nombre'] }} · ID: {{ $enc['codigo'] }} · Docente: {{ $docenteNombre }}</p>
                </td>
                <td style="text-align: right; font-size: 8pt; color: #64748b;">
                    Generado: {{ $fechaGeneracion }}
                </td>
            </tr>
        </table>
    </div>

    <h2>Datos de Identidad y Contacto</h2>
    <table class="grid">
        <tr>
            <td><span class="label">Nombre completo</span><strong>{{ $info['identidad']['nombre_completo'] }}</strong></td>
            <td><span class="label">Documento</span>{{ $info['identidad']['documento_formateado'] ?? 'No registrado' }}</td>
        </tr>
        <tr>
            <td><span class="label">Correo institucional</span>{{ $info['identidad']['correo_institucional'] }}</td>
            <td><span class="label">Celular principal</span>{{ $info['contacto']['celular_formateado'] ?? 'No registrado' }}</td>
        </tr>
        <tr>
            <td><span class="label">Fecha / Lugar de nacimiento</span>{{ $info['identidad']['fecha_nacimiento_texto'] ?? 'No registrado' }}{{ $info['identidad']['lugar_nacimiento'] ? ' · '.$info['identidad']['lugar_nacimiento'] : '' }}</td>
            <td><span class="label">Residencia</span>{{ $info['residencia']['direccion'] ?? 'No registrada' }}{{ $info['residencia']['ciudad'] ? ' · '.$info['residencia']['ciudad'] : '' }}</td>
        </tr>
        <tr>
            <td><span class="label">Contacto de emergencia</span>{{ $info['emergencia_salud']['contacto_emergencia'] ?? 'No registrado' }}{{ $info['emergencia_salud']['celular_emergencia'] ? ' · '.$info['emergencia_salud']['celular_emergencia'] : '' }}</td>
            <td><span class="label">EPS / Grupo sanguíneo</span>{{ $info['emergencia_salud']['eps'] ?? 'No registrada' }}{{ $info['emergencia_salud']['grupo_sanguineo'] ? ' · '.$info['emergencia_salud']['grupo_sanguineo'] : '' }}</td>
        </tr>
    </table>

    <h2>Resumen Académico</h2>
    <table class="grid">
        <tr>
            <td><span class="label">{{ $perfil['cobros_activo'] ? 'Programa' : 'Estudiante' }}</span><strong>{{ $notasRes['titulo_tarjeta'] }}</strong></td>
            <td><span class="label">Semestre / Ciclo</span>{{ $notasRes['semestre_etiqueta'] }}</td>
        </tr>
        <tr>
            <td><span class="label">Promedio general</span><strong>{{ $notasRes['promedio_general'] !== null ? number_format($notasRes['promedio_general'], 2, '.', '') : '—' }}</strong></td>
            <td><span class="label">Asistencia</span>{{ $notasRes['asistencia_porcentaje'] !== null ? number_format($notasRes['asistencia_porcentaje'], 1, '.', '').'%' : '—' }} · Aprobadas: {{ $notasRes['materias_aprobadas'] }} · En curso: {{ $notasRes['materias_en_curso'] }}</td>
        </tr>
    </table>

    <h2>Historial de Materias</h2>
    <table class="list">
        <thead>
            <tr>
                <th>Ciclo</th>
                <th>Asignatura / Curso</th>
                <th>Estado</th>
                <th>Nota Final</th>
                <th>Resultado</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($periodosLista as $bloque)
                @foreach ($bloque['materias'] as $mat)
                    <tr>
                        <td>{{ $bloque['etiqueta'] }}</td>
                        <td>{{ $mat['nombre'] }}</td>
                        <td>{{ $mat['en_curso'] ? 'En curso' : 'Finalizada' }}</td>
                        <td>{{ $mat['nota_final'] !== null ? number_format($mat['nota_final'], 2, '.', '') : '—' }}</td>
                        <td>{{ $mat['aprobada'] === true ? 'Aprobada' : ($mat['aprobada'] === false ? 'Reprobada' : 'Sin notas') }}</td>
                    </tr>
                @endforeach
            @endforeach
            @foreach ($cursosPlanos as $curso)
                <tr>
                    <td>{{ $curso['ciclo_etiqueta'] }}</td>
                    <td>{{ $curso['nombre'] }}</td>
                    <td>{{ $curso['en_curso'] ? 'En curso' : 'Finalizado' }}</td>
                    <td>{{ $curso['nota_final'] !== null ? number_format($curso['nota_final'], 2, '.', '') : '—' }}</td>
                    <td>{{ $curso['aprobada'] === true ? 'Aprobada' : ($curso['aprobada'] === false ? 'Reprobada' : 'Sin notas') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">
        Ficha generada desde Portal Estudio · {{ $enc['codigo'] }}
    </div>
</body>
</html>
