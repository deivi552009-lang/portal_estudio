# Estudiantes y Perfil Completo del Estudiante
Última actualización: 2026-12-29

## Qué hace
Permite al docente consultar, filtrar, crear, importar (Excel/CSV asistido con IA o estándar) y gestionar el expediente integral de sus estudiantes en dos pantallas conectadas desde el sidebar docente (`resources/views/layouts/docente.blade.php`):
- **Directorio de Estudiantes (`/docente/estudiantes`, `docente.estudiantes`):** vistas **Lista** y **Tarjetas/Mosaico**, densidades **Pequeño** y **Grande**, buscador por nombre/documento/correo/celular/código, KPIs y filtros dinámicos según si **Cobros y Pagos** está activo o desactivado (ver `[[modos-cobros-y-pagos]]`), y **vista rápida lateral derecha**.
- **Perfil Completo del Estudiante (`/docente/estudiantes/{estudianteId}`, `docente.estudiantes.perfil`):** expediente modular de **5 pestañas** (4 cuando Cobros y Pagos está desactivado): **Información Personal**, **Notas y Calificaciones**, **Estado de Cuenta** (solo con Cobros activo), **Documentos** y **Seguimiento**, además de exportación a PDF.

## Archivos clave
- **Migraciones (aplicadas en Supabase, `[Reportado por el usuario]`):**
  - `database/migrations/2026_12_29_000001_add_estudiantes_directorio_schema.php`: añade columnas nullable `tipo_documento` (`string(15)`), `documento_identidad` (`string(40)`, índice `estudiantes_documento_identidad_idx`) y `celular` (`string(30)`, índice `estudiantes_celular_idx`) a `estudiantes`; crea `docente_estudiantes` (`docente_id`, `estudiante_id`, `estado_matricula`, `programa_id`, `ciclo_cursando`, `periodo_id`, unique `docente_est_unique`) y `estudiante_observaciones` (`docente_id`, `estudiante_id`, `grupo_id` nullable, `tipo`, `contenido`, índice `est_obs_doc_est_fecha_idx`).
  - `database/migrations/2026_12_29_000002_create_estudiante_perfil_completo_tables.php`: añade `datos_perfil` (`json` nullable) a `estudiantes`; crea `estudiante_documentos` (`categoria`, `titulo`, `descripcion`, `archivo_ruta`, `archivo_nombre`, `archivo_extension`, `archivo_tamano`, `subido_por_user_id`), `estudiante_paz_salvos` (`numero_certificado` único, `concepto`, `estado_al_emitir`, `total_pagado`, `saldo_al_emitir`, `observacion`, `emitido_at`) y `estudiante_recibos_consolidados` (`numero_recibo` único, `concepto`, `total_facturado`, `total_pagado`, `saldo_pendiente`, `cantidad_pagos`, `detalle_pagos_json`, `observacion`, `emitido_at`).
- **Modelos:** `app/Models/DocenteEstudiante.php`, `app/Models/EstudianteObservacion.php`, `app/Models/EstudianteDocumento.php`, `app/Models/EstudiantePazYSalvo.php`, `app/Models/EstudianteReciboConsolidado.php`; guardas cacheadas y helpers en `app/Models/Estudiante.php` (`columnasIdentidadDisponibles()`, `columnaDatosPerfilDisponible()`, `celularEfectivo()`, `documentoFormateado()`) y relaciones en `app/Models/Docente.php`.
- **Servicios y soporte:**
  - `app/Services/EstudiantesDirectorioService.php`: carga en lote sin N+1, guardas de esquema cacheadas (`tablaDocenteEstudiantesDisponible()`, `tablaObservacionesDisponible()`, `resetCacheTablas()`), adaptación Cobros ON/OFF, promedios ponderados/simples ignorando `null`, porcentaje de asistencia, vista rápida, `crearEstudiante()`, `actualizarEstudiante()` (resolviendo rol `Estudiante` por nombre), observaciones e importación masiva.
  - `app/Services/EstudiantePerfilService.php`: arma los 5 apartados del perfil (`actualizarPerfilCompleto()`, `construirEstadoCuenta()`, `generarPazYSalvo()`, `generarReciboConsolidado()`), separa ciclos activos de históricos cerrados, gestiona documentos privados y construye la bitácora unificada de seguimiento.
  - `app/Services/EstudianteDocumentosPdfService.php` y vistas DomPDF (`isRemoteEnabled => false`, `isPhpEnabled => false`, `DejaVu Sans`): `resources/views/pdf/paz-y-salvo.blade.php`, `resources/views/pdf/recibo-consolidado.blade.php` y `resources/views/pdf/perfil-estudiante.blade.php`.
  - `app/Services/Importacion/LectorHojaCalculoService.php`: lectura nativa de `.csv` y `.xlsx` (`ZipArchive` + `SimpleXML` con `LIBXML_NONET`) y `generarPlantillaXlsxBytes(bool $cobrosActivo)`.
  - `app/Services/Importacion/ImportadorEstudiantesIaService.php`: `puedeUsarIa()`, mapeo inteligente de encabezados vía `EnrutadorProveedorIaService` y fallback determinístico por sinónimos cuando no hay plan Pro/IA habilitada o falla el proveedor.
  - `app/Support/EstudiantePresentacion.php`: paleta determinística de avatar/tarjeta, `iniciales()`, `codigoEstudiante()`, `formatearDocumento()`, `formatearCelular()`, `urlWhatsapp()` y badges de matrícula, estado de cuenta, notas, ciclo y tipos de observación.
- **Controladores (`routes/web.php`, bajo `auth` + `role:docente`):**
  - `app/Http/Controllers/EstudiantePlantillaImportacionController.php` (`GET /docente/estudiantes/plantilla-importacion`, `docente.estudiantes.plantilla`, `nosniff`, `no-store, private`).
  - `app/Http/Controllers/EstudianteDocumentoController.php` (`GET /docente/estudiantes/documentos/{documento}/{ver,descargar}`, `docente.estudiantes.documento.{ver,descargar}`, disco privado `local`, validación estricta por `docente_id`, protección path-traversal, `nosniff`, `no-store, private`).
  - `app/Http/Controllers/EstudiantePerfilPdfController.php` (`GET /docente/estudiantes/{estudianteId}/pdf` → `docente.estudiantes.perfil.pdf`; `GET /docente/estudiantes/paz-y-salvos/{pazYSalvo}/{ver,descargar}` → `docente.estudiantes.paz-salvo.{ver,descargar}`; `GET /docente/estudiantes/recibos-consolidados/{recibo}/{ver,descargar}` → `docente.estudiantes.recibo-consolidado.{ver,descargar}`).
- **Livewire y vistas:**
  - `app/Livewire/Docente/Estudiantes.php` + `resources/views/components/docente/⚡estudiantes.blade.php` (`0` SQL en `render()`, estado `#[Locked]`, búsqueda en memoria y `<x-toast-flash />`).
  - `app/Livewire/Docente/EstudiantePerfil.php` + `resources/views/components/docente/⚡estudiante-perfil.blade.php` (`GET /docente/estudiantes/{estudianteId}`, `docente.estudiantes.perfil`).
- **Pruebas:** `tests/Feature/Docente/EstudiantesDirectorioTest.php` y `tests/Feature/Docente/EstudiantePerfilCompletoTest.php`.

## Tablas/modelos que usa
`estudiantes` (incl. `tipo_documento`, `documento_identidad`, `celular`, `datos_perfil` aplicadas `[Reportado por el usuario]`), `users`, `roles`, `docentes`, `docente_estudiantes`, `estudiante_observaciones`, `estudiante_documentos`, `estudiante_paz_salvos`, `estudiante_recibos_consolidados`, `grupos`, `periodos`, `programas`, `programa_estudiantes`, `evaluaciones`, `calificaciones`, `asistencias`, `actividades`, `actividad_respuestas`, `reportes_docentes`, `reportes_estudiantes`, `configuracion_cobros`, `tarifas_cobro`, `cobros_estudiantes` y `pagos_cobro`.

## Directorio `/docente/estudiantes`
- **Vistas y densidades:** alternancia entre **Lista** y **Tarjetas / Mosaico**, y tamaño **Pequeño** / **Grande**.
- **Buscador en memoria:** filtra sin consultas SQL adicionales por nombre, documento de identidad, correo, celular y código (`EST-YYYY-NNN`).
- **Barra de acciones en una sola fila (`flex-nowrap shrink-0 whitespace-nowrap`):**
  - **`+ Crear estudiante`:** crea el usuario con rol `Estudiante` (resuelto por nombre) y su perfil; si Cobros está desactivado permite inscribirlo directamente en asignaturas del ciclo.
  - **`Importar Excel`:** acepta `.xlsx` y `.csv`; incluye descarga de plantilla adaptada al modo Cobros ON (`Programa`, `Semestre`, `Estado matricula`) u OFF (`Asignatura`). Usa asistencia IA (`ImportadorEstudiantesIaService`) si el docente tiene plan Pro/IA habilitada; en caso contrario o ante error de proveedor importa automáticamente usando mapeo determinístico estándar sin IA.
  - **`Acciones en lote`:** botón presente en la cabecera; su lógica masiva (notificaciones, exportación y cambios de estado) queda marcada como `[Diseño pendiente]`.
- **Adaptación dinámica según «Cobros y Pagos» (`configuracion_cobros.modulo_activo`):**
  - **ON:** KPIs `Total estudiantes`, `En riesgo académico`, `En mora (Cobros)` y `Al día y destacados`; filtros por **Programa**, píldora **`En mora`** y **Estado de matrícula** (`Matriculado`, `Sin matrícula`, `Preinscrito`, `Egresado`, `Retirado`); muestra Programa y Semestre (`Sem. N`), Estado de matrícula, Estado académico (`Promedio` + `Materias reprobadas: N`) y Estado de cuenta (`Al día`, `En mora`, `En espera`, `Abono`, `Pendiente`).
  - **OFF:** KPIs `Total estudiantes`, `En riesgo académico`, `Aprobados (Al día)` y `Asistencia promedio`; filtro por **Asignatura** (sin Programa, sin píldora `En mora` ni Matrícula); muestra **2 asignaturas inscritas + botón interactivo `Ver más (+N)` / `Ver menos`**, ciclo activo, promedio general y estado académico.
  - Ver matriz completa en `[[modos-cobros-y-pagos]]`.
- **Vista rápida lateral derecha:** al hacer clic en el nombre o avatar se abre el panel lateral con:
  - Avatar circular con borde blanco superpuesto al banner (`relative z-10` sobre `-mt-10`) mostrando **iniciales** cuando no hay foto.
  - Badges de estado (`Matriculado`, `En espera`, etc.) ubicados **debajo del nombre** del estudiante.
  - Campos `documento_identidad` y `celular` (listos para conectarse también con el futuro perfil del estudiante y pre-registro).
  - Botón `Ver perfil completo` (con flecha SVG inline blanca), accesos directos **WhatsApp**, **Correo** y **Observación**, y pestañas `Archivos y Entregas`, `Resumen` (incluye resumen financiero solo con Cobros ON) y `Bitácora`.
- **Regla de «Semestre que cursa» (`ciclo_cursando`):** este dato se asigna **exclusivamente desde Matrícula** (en Cobros y Pagos). En los modales Crear/Editar de Estudiantes y en Editar Perfil se muestra únicamente como etiqueta **no editable** con la leyenda *«Solo se cambia desde Matrícula»*. El servidor ignora y protege `ciclo_cursando` en `Estudiantes.php`, `EstudiantePerfil.php`, `EstudiantesDirectorioService::actualizarEstudiante()` y `EstudiantePerfilService::actualizarPerfilCompleto()`.

## Perfil Completo `/docente/estudiantes/{estudianteId}`
1. **Información Personal:** mosaico modular de 6 tarjetas (`datos_perfil` JSON + datos base). Con Cobros ON muestra Programa, Estado de matrícula, Beca/Convenio y Estado financiero; con Cobros OFF omite esos campos. Permite editar el perfil manteniendo el semestre en solo lectura.
2. **Notas y Calificaciones:**
   - Tarjeta resumen superior encabezada por el **nombre del Programa** si Cobros está activo, o el **nombre del Estudiante** si está desactivado, junto con semestre, promedio, porcentaje de asistencia, aprobadas y en curso.
   - **Separación de ciclos activos vs. históricos cerrados:** `periodos_activos_lista` (abiertos por defecto; alimentan `promedio_general`, mostrando `—` si `En curso: 0`) separados de `periodos_cerrados_lista` (colapsados por defecto con badge `Ciclo cerrado · Histórico` y `promedio_historico` aparte), evitando que materias cerradas de ciclos anteriores (p. ej. 2026) aparezcan como activas.
   - **Agrupación por tipo de ciclo:** programas por semestre, trimestre o cuatrimestre se muestran en **listas desplegables con flecha** (`Semestre 1 - 2027`, etc.); cursos cortos y diplomados se muestran sin listas (tabla plana). Muestra ciclo, nota final y estado aprobada/reprobada.
3. **Estado de Cuenta (solo si Cobros y Pagos está activo; oculto y bloqueado en servidor si está desactivado):**
   - Aplica `CobrosService::filtrarCobrosContablesPorEstudiante()` para evitar doble conteo: cuando el estudiante tiene un cargo activo de Programa (`ALCANCE_PROGRAMA`), se excluyen cobros genéricos impagos de `Contado`/`Mensualidad` y otros programas impagos, sumando **Programa + Matrícula + cargos propios asignados + pagos realizados**.
   - Botón **`+ Asignar cobro`** (`CobrosService::asignarCobroAEstudiante()`): asigna conceptos de cobro **al estudiante** (no estudiantes a conceptos).
   - Botón **`Imprimir Paz y Salvo`**: emite un nuevo certificado validando saldo `$0` y permite abrir/imprimir en PDF cualquiera de los paz y salvos registrados al estudiante.
   - Botón **`Generar Recibo`**: genera, guarda y permite imprimir en PDF un recibo consolidado con los valores pagados hasta la fecha (`detalle_pagos_json`).
   - Listado de movimientos/pagos registrados con sus soportes y recibos PDF individuales.
4. **Documentos:** permite subir, ver y descargar archivos (fotocopia de cédula, diploma de bachiller, documentos requeridos en matrícula y otros) almacenados en disco privado `local` y servidos mediante `EstudianteDocumentoController` con aislamiento estricto por `docente_id`, anti path-traversal, `nosniff` y `no-store, private`.
5. **Seguimiento:** línea de tiempo unificada que reúne observaciones del docente (`estudiante_observaciones`), reportes emitidos por el docente hacia el estudiante (`reportes_docentes`) y reportes enviados por el estudiante al docente (`reportes_estudiantes`) con sus fechas.

## Estado
**Implementado, verificado localmente e integrado en `main` (excluyendo `.env.example`).** Migraciones `2026_12_29_000001` y `2026_12_29_000002` reportadas como aplicadas en PostgreSQL/Supabase (`[Reportado por el usuario]`). Pendiente confirmación visual final en navegador (`[Verificación pendiente]`).

## Verificaciones y pruebas (`[Comprobado localmente]`)
- `tests/Feature/Docente/EstudiantesDirectorioTest.php` + `tests/Feature/Docente/EstudiantePerfilCompletoTest.php`: **17 passed (173 assertions)**.
- Regresión Cobros (`CobrosServiceTest|CobrosPagosTest|AnalisisCobrosServiceTest|EstudiantePerfilCompletoTest`): **64 passed (1087 assertions)**.
- Regresión Programas/Recibos (`ProgramasCursosTest|CobrosPagosTest|ReciboCobroPdfTest`): **31 passed (621 assertions)**.
- `vendor\bin\pint --test --cache-file=NUL`: **passed**.
- `tests/Feature/Ia/CalificacionAsistidaTest.php` (allowlist): **1 passed (7 assertions)**.
- `php -l`: **0 errores** en todos los archivos PHP creados y modificados.
- `npm run build`: **✓ built in 1.86s**.

## Puntos delicados o reglas que no se deben romper
- Mantener las guardas de esquema cacheadas en `EstudiantesDirectorioService`, `EstudiantePerfilService` y `Estudiante` hasta aplicar ambas migraciones en Supabase.
- **No permitir editar `ciclo_cursando` fuera de Matrícula:** mantener solo lectura en UI y protección en servidor.
- **Precedencia contable del Programa:** nunca sumar `cobros_estudiantes` en bruto en Estado de Cuenta ni en el directorio; usar siempre `CobrosService::filtrarCobrosContablesPorEstudiante()`.
- Los cobros se asignan **a los estudiantes** (`asignarCobroAEstudiante()`), no al revés.
- Mantener la separación estricta entre ciclos activos e históricos cerrados (`periodos_activos_lista` vs `periodos_cerrados_lista`) en Notas y Calificaciones.
- Mantener los documentos de estudiantes en disco privado `local` servidos solo mediante `EstudianteDocumentoController` (nunca `asset('storage/...')`).

## Por confirmar / Pendientes
- Confirmación visual en navegador del directorio (Lista/Tarjetas, Pequeño/Grande, vista rápida, botones en una sola fila), Perfil Completo (5 y 4 pestañas), Estado de Cuenta, Paz y Salvo y Recibo Consolidado (`[Verificación pendiente]`).
- Funcionalidad masiva del botón **`Acciones en lote`** (`[Diseño pendiente]`).
- Conexión de `documento_identidad`, `celular` y `datos_perfil` en el perfil propio del estudiante y en el futuro flujo de pre-registro (`[Diseño pendiente]`).
