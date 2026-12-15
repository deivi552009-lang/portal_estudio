# Actividades y talleres
Última actualización: 2026-12-14

## Qué hace
Permite al docente crear, editar y eliminar actividades de un grupo (`Taller`, `Proyecto`, `Actividad`, `Otro` — sin `Quiz`), definir su porcentaje o vincularlas automáticamente con evaluaciones planificadas en Configuración, adjuntar archivos, definir fecha/hora límite, publicar mensajes y revisar las entregas de los talleres. Desde el 2026-12-13/14 incluye además el servicio de dominio `ActividadesService`, la sección separada «Borradores del Asistente IA (no visibles para estudiantes)» respaldada por la tabla independiente `ia_borradores_talleres` con documento PDF privado (`TallerPdfGeneratorService`, `IaBorradorTallerArchivoController`), acceso protegido por inscripción para adjuntos del estudiante (`EstudianteActividadArchivoController`) y registro automático en Calendario al publicar borradores IA.

## Archivos clave
- `app/Livewire/Docente/GrupoActividades.php`: CRUD (delegando creación/edición en `ActividadesService`), selector cerrado de tipo (`TIPOS_PREDETERMINADOS`: `taller`, `proyecto`, `actividad` + `otro` con `tipoPersonalizado`), porcentaje editable (`$porcentajeTaller`), búsqueda/vinculación de evaluaciones planificadas en Configuración (`$evaluacionConfiguradaId`), archivos, mensajes, entregas, calificación y sección separada de borradores IA (propiedades del modal de publicación protegidas con `#[Locked]`, guarda `Schema::hasTable('ia_borradores_talleres')`, edición/regeneración de PDF borrador y publicación explícita en `actividades`).
- `app/Services/ActividadesService.php`: `crearActividad()`, `actualizarActividad()`, `crearBorradorIa()`, `actualizarBorradorIa()`, `publicarBorradorEnActividades()` (copia PDF del disco `local` al disco `public`, registra evento en Calendario vía `CalendarioService::registrarEventoDesdePublicacionIa()` y notifica al docente) y `descartarBorradorIa()`.
- `app/Services/Ia/TallerPdfGeneratorService.php` y `resources/views/pdf/taller-borrador.blade.php`: generación PDF con `barryvdh/laravel-dompdf` (`isRemoteEnabled => false`, `isPhpEnabled => false`, `DejaVu Sans`) y visuales vectoriales SVG (`VisualizacionPdfIaService`).
- `app/Services/PonderacionService.php`: `evaluacionesDisponiblesParaActividad()` y validación de porcentaje/saldo del grupo.
- `app/Models/Actividad.php` y `app/Models/IaBorradorTaller.php`: relaciones con grupo, respuestas, evaluación y borradores IA.
- `app/Http/Controllers/ActividadArchivoController.php`, `app/Http/Controllers/IaBorradorTallerArchivoController.php` (`docente.borradores-talleres.ver`/`.descargar`, disco privado `local`, solo docente propietario en estado `borrador`, `Cache-Control: no-store, private`) y `app/Http/Controllers/EstudianteActividadArchivoController.php` (`estudiante.actividad.archivo.ver`/`.descargar`, solo estudiante inscrito en el grupo).
- `resources/views/components/docente/⚡grupo-actividades.blade.php`: interfaz de actividades publicadas, borradores del Asistente IA (Ver/Descargar PDF, editar `contenido_documento` + regenerar PDF y «Revisar y publicar como actividad») y entregas.
- `config/filesystems.php`: disco `public` para actividades/entregas publicadas y disco privado `local` para PDFs de borradores IA.
- `tests/Feature/Docente/TalleresPonderacionTest.php`, `tests/Feature/Ia/GenerarBorradorTallerTest.php` y `tests/Feature/Ia/TallerPdfBorradorTest.php`.
- Migraciones: `2026_09_13_162848_create_actividads_table.php`, `2026_09_15_142022_add_archivo_to_actividades_table.php`, `2026_10_14_152329_add_mensaje_docente_and_leida_at_columns.php`, `2026_12_07_000001_adaptar_evaluaciones_para_ponderaciones_configurables.php`, `2026_12_13_000002_create_ia_borradores_talleres_table.php` (Batch 37) y `2026_12_14_000001_add_documento_pdf_columns_to_ia_borradores_talleres_table.php` (aplicada por el usuario el 2026-12-14).

## Tablas/modelos que usa
`actividades`, `ia_borradores_talleres`, `grupos`, `evaluaciones`, `actividad_respuestas`, `calificaciones`, `estudiantes`.

## Flujo principal
1. El docente elige un grupo propio y selecciona «Tipo de actividad» de una lista cerrada: `Taller`, `Proyecto`, `Actividad` u `Otro` (sin `Quiz`; al elegir `Otro` se habilita `$tipoPersonalizado`).
2. Al elegir grupo y tipo, el formulario consulta `PonderacionService::evaluacionesDisponiblesParaActividad()` para listar evaluaciones planificadas en Configuración de esa misma categoría que aún no tengan actividad ni evaluación digital vinculada; al elegir una (`updatedEvaluacionConfiguradaId()`), precarga título y porcentaje.
3. El docente define o ajusta título, porcentaje (`$porcentajeTaller`), descripción, fecha/hora límite y archivo opcional (`actividades/` del disco público).
4. Al guardar (`crearActividad()`), dentro de `DB::transaction`, se valida el porcentaje contra el saldo del grupo y se vincula la evaluación planificada seleccionada (actualizando `actividad_id`, `nombre` y `porcentaje` sin duplicar) o se crea una nueva `Evaluacion` con `tipo = categoriaSeleccionada` (`taller`, `proyecto`, `actividad` u `otro`) y el porcentaje validado.
5. En `actualizarActividad()` (también en `DB::transaction`), se sincroniza el título, grupo y porcentaje validado de la `Evaluacion` vinculada (o se crea si no existía).
6. Al eliminar, se borra la actividad y su archivo; las respuestas y la evaluación caen por cascade.
7. El docente puede abrir las respuestas, ver el detalle, calificar y escribir mensajes generales o individuales (los mensajes aplican a talleres).
8. **Borradores de talleres IA en PDF (2026-12-13/14):** los borradores creados tras confirmación en el Asistente IA se guardan únicamente en `ia_borradores_talleres` (`descripcion <= 280` chars + `contenido_documento` + PDF privado en disco `local`) y aparecen en la sección separada «Borradores del Asistente IA (no visibles para estudiantes)». El docente puede ver/descargar el PDF privado, editar `contenido_documento` regenerando el PDF, descartar o confirmar «Revisar y publicar como actividad» (`ActividadesService::publicarBorradorEnActividades()`), que copia el PDF al disco `public` en `actividades.archivo`, elimina el PDF privado temporal, crea la fila en `actividades` y registra automáticamente el evento en Calendario notificando al docente.

## Estado
**Actualizado y listo para integración en `main` (2026-12-14).** El CRUD, la integración con ponderaciones configurables (2026-12-09), la separación de borradores IA en `ia_borradores_talleres` con PDF privado (`ActividadesService`, `TallerPdfGeneratorService`, `IaBorradorTallerArchivoController`, `EstudianteActividadArchivoController`) y el registro automático en Calendario están implementados y probados (`GenerarBorradorTallerTest`, `TallerPdfBorradorTest`, `VisualesPdfYCalendarioIaTest`). Falta la sección global de talleres del sidebar si se requiere.

## Puntos delicados o reglas que no se deben romper
- El selector de «Tipo de actividad» es cerrado (`Taller`, `Proyecto`, `Actividad`, `Otro`); `Quiz` no se crea aquí sino en `/docente/quizzes`. El tipo se guarda en minúsculas (`tipoPersonalizado` en `Otro`).
- El porcentaje se valida con `PonderacionService::validarPorcentaje()` para todos los tipos (`taller`, `proyecto`, `actividad`, `otro`) y se sincroniza con la `Evaluacion` vinculada por `actividad_id` sin duplicarla cuando proviene de Configuración.
- La evaluación del taller es única por `actividad_id` y se conserva si la actividad cambia de tipo.
- Los archivos permiten PDF, Word, Excel, PowerPoint y ZIP; máximo 10 MB.
- El archivo de una actividad se sirve con control de propiedad en `ActividadArchivoController`; las entregas se enlazan directo a `storage/`.
- Eliminar una actividad borra su archivo; eliminar un grupo borra los archivos de sus actividades y entregas (`actividades/` y `entregas/`) después de eliminar los registros, conservando los de otros grupos o no referenciados.
- `guardarNota()` guarda la nota y el comentario de la calificación en `calificaciones`, desde «Ver respuestas»: el comentario es nullable, string de máximo 2000 caracteres y un valor vacío o solo con espacios se guarda como `null`. Mantenerlo separado de los dos `mensaje_docente`.
- No confundir `calificaciones.comentario` (observación de la nota) con `actividades.mensaje_docente` (mensaje general) ni con `actividad_respuestas.mensaje_docente` (mensaje individual).
- Los mensajes generales e individuales solo aplican a talleres.
- La calificación de una entrega se guarda en `calificaciones`, no en la respuesta.

## Hallazgos clasificados
- **[Verificado en código] [Comprobado localmente] [Comprobado en base remota] [Reportado por el usuario]** Separación de borradores de talleres IA en tabla independiente `ia_borradores_talleres` (Batch 37 + `2026_12_14_000001`), refactor en `ActividadesService`, PDFs privados (`TallerPdfGeneratorService`, `IaBorradorTallerArchivoController`), acceso estudiantil protegido por inscripción (`EstudianteActividadArchivoController`), visuales SVG y registro automático en Calendario al publicar implementados y probados (2026-12-13/14: `GenerarBorradorTallerTest` 9 PASS, `TallerPdfBorradorTest` 7 PASS, `VisualesPdfYCalendarioIaTest` 6 PASS).
- **[Verificado en código] [Comprobado localmente] [Reportado por el usuario]** Integración de Actividades con ponderaciones configurables (2026-12-09, `TalleresPonderacionTest`): selector cerrado `Taller, Proyecto, Actividad, Otro` (sin `Quiz`, `tipoPersonalizado` en `Otro`), porcentaje editable para los 4 tipos y vinculación automática desde Configuración por categoría sin duplicar; confirmado en navegador e integrado en `main`.
- **[Verificado en código]** Transacción en creación/edición de actividades.
- **[Comprobado localmente]** `guardarNota()` guarda nota y comentario de la calificación en `calificaciones` desde «Ver respuestas»; cubierto por `tests/Feature/Docente/CalificacionComentarioTest.php` (2026-11-10).
- **[Comprobado localmente]** La eliminación de grupos limpia los archivos de actividades y entregas desde 2026-11-12; cubierta por `tests/Feature/Docente/GrupoEliminacionArchivosTest.php` (5 pruebas).
- **[Propuesta de mejora]** Añadir pruebas de creación, edición y eliminación de talleres.

## Por confirmar
- Si se implementará la sección global de talleres del sidebar.
- Si se permitirán más tipos de archivo o un límite distinto.
