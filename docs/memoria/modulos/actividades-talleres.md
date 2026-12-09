# Actividades y talleres
Última actualización: 2026-12-09

## Qué hace
Permite al docente crear, editar y eliminar actividades de un grupo (`Taller`, `Proyecto`, `Actividad`, `Otro` — sin `Quiz`), definir su porcentaje o vincularlas automáticamente con evaluaciones planificadas en Configuración, adjuntar archivos, definir fecha/hora límite, publicar mensajes y revisar las entregas de los talleres.

## Archivos clave
- `app/Livewire/Docente/GrupoActividades.php`: CRUD, selector cerrado de tipo (`TIPOS_PREDETERMINADOS`: `taller`, `proyecto`, `actividad` + `otro` con `tipoPersonalizado`), porcentaje editable (`$porcentajeTaller`), búsqueda/vinculación de evaluaciones planificadas en Configuración (`$evaluacionConfiguradaId`), archivos, mensajes, entregas y calificación.
- `app/Services/PonderacionService.php`: `evaluacionesDisponiblesParaActividad()` y validación de porcentaje/saldo del grupo.
- `app/Models/Actividad.php`: relaciones con grupo, respuestas y evaluación.
- `app/Http/Controllers/ActividadArchivoController.php`: visualización inline del archivo de una actividad, con control de propiedad.
- `resources/views/components/docente/⚡grupo-actividades.blade.php`: interfaz de actividades y entregas.
- `config/filesystems.php`: disco `public` para archivos.
- `tests/Feature/Docente/TalleresPonderacionTest.php`: pruebas de porcentaje y vinculación desde Configuración (2026-12-09).
- Migraciones: `2026_09_13_162848_create_actividads_table.php`, `2026_09_15_142022_add_archivo_to_actividades_table.php`, `2026_10_14_152329_add_mensaje_docente_and_leida_at_columns.php`, `2026_12_07_000001_adaptar_evaluaciones_para_ponderaciones_configurables.php`.

## Tablas/modelos que usa
`actividades`, `grupos`, `evaluaciones`, `actividad_respuestas`, `calificaciones`, `estudiantes`.

## Flujo principal
1. El docente elige un grupo propio y selecciona «Tipo de actividad» de una lista cerrada: `Taller`, `Proyecto`, `Actividad` u `Otro` (sin `Quiz`; al elegir `Otro` se habilita `$tipoPersonalizado`).
2. Al elegir grupo y tipo, el formulario consulta `PonderacionService::evaluacionesDisponiblesParaActividad()` para listar evaluaciones planificadas en Configuración de esa misma categoría que aún no tengan actividad ni evaluación digital vinculada; al elegir una (`updatedEvaluacionConfiguradaId()`), precarga título y porcentaje.
3. El docente define o ajusta título, porcentaje (`$porcentajeTaller`), descripción, fecha/hora límite y archivo opcional (`actividades/` del disco público).
4. Al guardar (`crearActividad()`), dentro de `DB::transaction`, se valida el porcentaje contra el saldo del grupo y se vincula la evaluación planificada seleccionada (actualizando `actividad_id`, `nombre` y `porcentaje` sin duplicar) o se crea una nueva `Evaluacion` con `tipo = categoriaSeleccionada` (`taller`, `proyecto`, `actividad` u `otro`) y el porcentaje validado.
5. En `actualizarActividad()` (también en `DB::transaction`), se sincroniza el título, grupo y porcentaje validado de la `Evaluacion` vinculada (o se crea si no existía).
6. Al eliminar, se borra la actividad y su archivo; las respuestas y la evaluación caen por cascade.
7. El docente puede abrir las respuestas, ver el detalle, calificar y escribir mensajes generales o individuales (los mensajes aplican a talleres).

## Estado
**Actualizado e integrado en `main` (2026-12-09).** El CRUD, la integración con ponderaciones configurables (selector cerrado sin `Quiz`, porcentaje editable y vinculación automática desde Configuración) y las entregas están implementados, probados y confirmados en navegador por el usuario; falta la sección global de talleres del sidebar si se requiere.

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
- **[Verificado en código] [Comprobado localmente] [Reportado por el usuario]** Integración de Actividades con ponderaciones configurables (2026-12-09, `TalleresPonderacionTest`): selector cerrado `Taller, Proyecto, Actividad, Otro` (sin `Quiz`, `tipoPersonalizado` en `Otro`), porcentaje editable para los 4 tipos y vinculación automática desde Configuración por categoría sin duplicar; confirmado en navegador e integrado en `main`.
- **[Verificado en código]** Transacción en creación/edición de actividades.
- **[Comprobado localmente]** `guardarNota()` guarda nota y comentario de la calificación en `calificaciones` desde «Ver respuestas»; cubierto por `tests/Feature/Docente/CalificacionComentarioTest.php` (2026-11-10).
- **[Comprobado localmente]** La eliminación de grupos limpia los archivos de actividades y entregas desde 2026-11-12; cubierta por `tests/Feature/Docente/GrupoEliminacionArchivosTest.php` (5 pruebas).
- **[Propuesta de mejora]** Añadir pruebas de creación, edición y eliminación de talleres.

## Por confirmar
- Si se implementará la sección global de talleres del sidebar.
- Si se permitirán más tipos de archivo o un límite distinto.
