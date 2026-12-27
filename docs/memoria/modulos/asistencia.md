# Asistencia
Última actualización: 2026-12-27

## Qué hace
Registra la asistencia de un grupo por fecha con observaciones/notas en los 4 estados (`presente`, `tarde`, `excusa`, `ausente`), permite cambiar de grupo desde la vista, muestra 4 tarjetas KPI en vivo y mini historial de las últimas 5 sesiones por estudiante, presenta un historial semestral con columnas fijas `Estudiante` y `Nota Final`, permite al estudiante consultar su propia asistencia y se integra desde el 2026-12-16 con **Configuración de Inasistencias y Alertas de Riesgo** (`/docente/configuracion/inasistencias`) y con la autorización automática de excusas desde **Reportes** (`/docente/reportes`).

## Archivos clave
- `app/Livewire/Docente/GrupoAsistencia.php`: selección de grupo y fecha (`moverFecha(int $dias)`, `updatedFecha()` + evento `asistencias-cargadas`), carga de las últimas 5 sesiones (`ultimasSesionesPorEstudiante()`) y guardado.
- `app/Livewire/Docente/HistorialAsistencia.php`: historial, cambio de grupo y unión con la nota final.
- `app/Services/AsistenciasService.php`: consulta por fecha, `upsert` conservando y recortando `observacion` para los 4 estados (vacío → `null`), `ultimasSesionesPorEstudiante()` e historial semestral.
- `resources/views/components/docente/⚡grupo-asistencia.blade.php`: rediseño (2026-12-09) con barra superior en grilla simétrica de 3 columnas idéntica a Notas (selector de materia + pestañas centradas `Notas / Asistencia / Historial`), 4 tarjetas KPI en vivo, botones `P / T / E / A`, columna de notas de ancho fijo (`11.5rem`) con truncado (`...`) y tooltip completo al pasar el cursor, y modal Tailwind con botón `Eliminar nota`.
- `resources/views/components/docente/⚡historial-asistencia.blade.php`: rediseño (2026-12-09) con la misma barra superior y posición exacta de `Notas / Asistencia / Historial`, columnas fijas `Estudiante` (`sticky left-0 w-px`) y `Nota Final` (`sticky right-0 w-px`) usando `border-separate`, fechas autoajustadas al contenido agrupadas a la izquierda y paleta coherente.
- `app/Livewire/Estudiante/Asistencia.php`: consulta de la propia asistencia del estudiante.
- `resources/views/components/estudiante/⚡asistencia.blade.php`: vista de asistencia del estudiante.
- `tests/Feature/Services/AsistenciasServiceTest.php`: notas universales para los 4 estados, limpieza a `null`, mini historial de 5 puntos y flujo de servicio (3 pruebas / 13 aserciones PASS, validado tras Pint el 2026-12-09).
- `tests/Feature/Estudiante/AsistenciaTest.php`: asistencia del estudiante (7 pruebas, 18 aserciones).
- `app/Models/Asistencia.php`, `app/Models/ConfiguracionInasistencia.php`.
- `app/Livewire/Docente/ConfiguracionInasistencias.php`, `app/Services/ConfiguracionInasistenciasService.php` y `resources/views/components/docente/⚡configuracion-inasistencias.blade.php`: configuración de límites de alerta/crítico, 4 tratamientos de excusas, toggles de notificaciones y simulación en tiempo real (`/docente/configuracion/inasistencias`, enlace desde el menú flotante del pie de `layouts/docente.blade.php`; detalle en `[[modulos/reportes]]`).
- `app/Services/ReporteEstudianteService.php`: al aprobar un reporte de inasistencia en `/docente/reportes`, actualiza `asistencias` vía `upsert` a `presente = 'excusa'` con observación de soporte o docente (para el grupo específico o todos los grupos del docente compartidos con el estudiante cuando `grupo_id = null`).
- `tests/Feature/Docente/AsistenciaSelectorTest.php`: selector de grupos, redirecciones, grupo ajeno y layout.
- `tests/Feature/Docente/ConfiguracionInasistenciasTest.php`: steppers, 4 tratamientos de excusas, simulación en vivo y aislamiento (8 pruebas).
- Migraciones: `2026_08_20_185107_crear_tabla_asistencias_definitiva.php`, `2026_09_03_163436_add_observacion_to_asistencias_table.php`, `2026_12_16_000004_create_configuracion_inasistencias_table.php` (`[Reportado por el usuario]`), `2026_12_27_000002_add_ciclo_vida_periodos_schema.php` (`asistencias.hora_inicio`, `hora_fin`, `duracion_horas`; `[Pendiente de migración]`).

## Tablas/modelos que usa
`asistencias`, `configuracion_inasistencias`, `reportes_estudiantes`, `grupos`, `estudiantes`, `evaluaciones` y `calificaciones` (para la nota final del historial). Modelos `Asistencia`, `ConfiguracionInasistencia`.

## Flujo principal
1. `GrupoAsistencia::render()` e `HistorialAsistencia::render()` listan los grupos del docente autenticado (`whereHas('docente', user_id = Auth::id())`), con materia, ordenados por materia, año e id.
2. El selector «Materia» permite cambiar de grupo; `seleccionarGrupo()` valida la pertenencia y redirige a la asistencia o al historial del grupo.
3. El docente elige fecha directamente o con `moverFecha(int $dias)` (`updatedFecha()` recarga y despacha `asistencias-cargadas`).
4. `asistenciaPorFecha()` devuelve estado y observación por estudiante; si no hay registro, asume `presente`. Además `ultimasSesionesPorEstudiante()` entrega las últimas 5 sesiones para el mini historial visual.
5. La vista permite marcar `presente` (`P`), `tarde` (`T`), `excusa` (`E`) o `ausente` (`A`).
6. Desde el 2026-12-09, la observación/nota se habilita y conserva para los **4 estados** (`presente`, `tarde`, `excusa`, `ausente`; texto recortado, vacío → `null`); en la tabla ocupa ancho fijo (`11.5rem`) con truncado (`...`), tooltip al pasar el cursor y modal Tailwind con opción `Eliminar nota`.
7. `guardarAsistencias()` hace `upsert` por `grupo_id`, `estudiante_id` y `fecha` y refresca `$this->asistencias` inmediatamente.
8. El historial reúne todas las fechas con registros y arma una matriz por estudiante con columnas fijas `Estudiante` y `Nota Final`, compartiendo la misma barra superior (`Notas / Asistencia / Historial`) que Notas y Asistencia.
9. `HistorialAsistencia` añade `nota_final` usando `CalificacionesService::notasFinales()`.
10. `/estudiante/asistencia` (`estudiante.asistencia`) permite al estudiante consultar su propia asistencia: selector de sus materias inscritas, resumen por materia (presente, ausente, excusa, tarde) y detalle por fecha con estado y observación; el porcentaje es `(presente + tarde) / total de registros`, redondeado (`—` si no hay registros); solo lectura y solo sus registros.
11. **Configuración de Inasistencias y excusas desde Reportes (2026-12-16):** en `/docente/configuracion/inasistencias` el docente configura `limite_alerta`, `limite_critico`, el tratamiento de excusas (`excusa_con_soporte_no_cuenta` recomendado —evalúa `excusa` con `observacion` no vacía—, `cualquier_excusa_no_cuenta`, `excusa_50_porciento`, `excusa_cuenta_igual`) y simula en tiempo real sobre sus registros de `asistencias`. Cuando el docente aprueba un reporte de inasistencia en `/docente/reportes`, `ReporteEstudianteService::responderDesdeDocente()` actualiza `asistencias` a `presente = 'excusa'` registrando en `observacion` el respaldo del soporte (`Excusa autorizada con soporte (Reporte #...)` o `Excusa autorizada por el docente (Reporte #...)`).

## Actualización 2026-12-27 (horas por sesión, historial unificado, solo lectura y rutas sin grupo)
- `Asistencia::columnasHorasDisponibles()` resguarda `hora_inicio`, `hora_fin` y `duracion_horas`.
- `AsistenciasService::sesionPorFecha()` devuelve horas vacías cuando la fecha no tiene registros previos; `guardarAsistencias()` recibe `?string $horaInicio`, `?string $horaFin` y limpia las columnas cuando se vacían los inputs, además de validar `Grupo::esEditable()`.
- `historialSemestral()` entrega `horas_por_fecha` en una sola consulta unificada para visualizar la duración en `⚡historial-asistencia.blade.php`.
- Nuevas rutas `/docente/asistencia` (`docente.asistencia`) y `/docente/asistencia/historial` (`docente.asistencia.historial`) con estados vacíos navegables (pestañas `Notas / Asistencia / Historial` y botón **«Crear mis grupos»** hacia `docente.grupos`) para períodos sin grupos.

## Estado
**Actualizado e integrado en `main` (2026-12-16).** El registro (con notas universales para los 4 estados, KPIs en vivo, mini historial de 5 puntos y navegación de fecha), el historial semestral rediseñado, la consulta del estudiante, el apartado `/docente/configuracion/inasistencias` (`2026_12_16_000004` `[Reportado por el usuario]`) y la integración de excusas aprobadas desde Reportes están implementados, probados e integrados en `main`.

## Puntos delicados o reglas que no se deben romper
- El unique `grupo_id` + `estudiante_id` + `fecha` evita duplicados; se usa `upsert`.
- Los estados válidos son `presente`, `ausente`, `excusa` y `tarde`.
- Desde el 2026-12-09, `observacion` se conserva para los 4 estados (trim; vacío → `null`). No volver a borrar la observación en `presente` o `ausente`.
- Si no existe registro, la interfaz muestra `presente` por defecto; guardar confirma ese estado.
- `GrupoAsistencia::mount()` e `HistorialAsistencia::mount()` solo cargan grupos del docente autenticado (`whereHas('docente', ...)` sobre `user_id = Auth::id()`); un docente ajeno recibe 404.
- `seleccionarGrupo()` valida la pertenencia con el helper privado `cargarGrupo()`, compartido con `mount()` (ajeno → 404), y redirige con `navigate: true` a `docente.grupo.asistencia` o `docente.grupo.asistencia.historial`.
- En Notas, Asistencia e Historial, la barra superior mantiene la grilla simétrica (`lg:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]`) para conservar `Notas / Asistencia / Historial` en la misma posición exacta.
- La nota final del historial solo considera evaluaciones con porcentaje no nulo y calificaciones con `nota !== null`.
- La vista de asistencia del estudiante (`/estudiante/asistencia`) es de solo lectura y muestra únicamente los registros propios; un grupo ajeno responde 404 y un usuario sin perfil de estudiante, 403; el porcentaje es `(presente + tarde) / total de registros`, redondeado.

## Hallazgos clasificados
- **[Comprobado localmente]** Validación de pertenencia implementada en los dos `mount()` docentes (2026-11-03); cubierta por `tests/Feature/Docente/GrupoPropiedadTest.php`.
- **[Comprobado localmente]** Selector de grupos en asistencia e historial (2026-11-05): `tests/Feature/Docente/AsistenciaSelectorTest.php` actualizado y en verde junto con la suite completa el 2026-12-09.
- **[Verificado en código] [Comprobado localmente] [Reportado por el usuario]** Rediseño de Asistencia e Historial, barra superior unificada, notas universales para los 4 estados (modal `Eliminar nota` y columna `11.5rem` truncada con tooltip), mini historial de 5 puntos y `AsistenciasServiceTest` (3/13 PASS tras Pint) confirmados en navegador el 2026-12-09 e integrados en `main`.
- **[Comprobado localmente]** Vista de asistencia del estudiante implementada (2026-11-10): `/estudiante/asistencia` (`estudiante.asistencia`, `App\Livewire\Estudiante\Asistencia`), cubierta por `tests/Feature/Estudiante/AsistenciaTest.php` (7 pruebas, 18 aserciones) y confirmada por el usuario en el navegador.
- **[Verificado en código] [Comprobado localmente] [Reportado por el usuario]** Apartado «Configuración de Inasistencias y Alertas de Riesgo» (`/docente/configuracion/inasistencias`, migración `2026_12_16_000004` `[Reportado por el usuario]`) e integración automática de excusas aprobadas desde `/docente/reportes` en `asistencias` cerrados e integrados en `main` el 2026-12-16 (`ConfiguracionInasistenciasTest` **8**, `ReporteEstudianteServiceTest` **6**, `ReportesEstudiantesTest` **8**).

## Por confirmar
- Si el estado por defecto debe ser `presente` o quedar vacío hasta que el docente guarde.
