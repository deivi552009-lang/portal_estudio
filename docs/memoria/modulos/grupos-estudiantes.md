# Asignaturas (Grupos) y estudiantes
Última actualización: 2026-12-29

## Qué hace
Permite al docente crear, editar y eliminar sus grupos, definir materia, jornada, día de clase y horario, y agregar o quitar estudiantes. Desde el 2026-12-09, al crear un grupo ya no se generan automáticamente evaluaciones `P1–P4/A` (el docente configura sus ponderaciones por grupo en `/docente/configuracion`).

## Archivos clave
- `app/Livewire/Docente/GrupoEstudiantes.php`: CRUD de grupos y gestión de estudiantes.
- `app/Services/GrupoEstudiantesService.php`: búsqueda, alta y baja de estudiantes del grupo.
- `app/Models/Grupo.php`, `Materia.php`, `PeriodoAcademico.php`, `Estudiante.php`.
- `resources/views/components/docente/⚡grupo-estudiantes.blade.php`: interfaz de gestión.
- Migraciones: `2026_08_13_155103_create_grupos_table.php`, `2026_08_13_155456_create_grupo_estudiante_table.php`, `2026_09_10_165549_add_horario_to_grupos_table.php`, `2026_09_10_174931_create_periodos_academicos_table.php`, `2026_11_05_230849_add_jornada_and_dia_clase_to_grupos_table.php`.
- `tests/Feature/Docente/GrupoHorarioTest.php`: jornada, día y validación de cruces.
- `tests/Feature/Docente/GrupoEliminacionArchivosTest.php`: limpieza de archivos al eliminar.
- `tests/Feature/Docente/GrupoCicloAulaYMatriculaTest.php`: ciclo académico, aula y regla de matrícula con Cobros activo (2026-12-27).
- Migración adicional: `2026_12_27_000001_add_periodo_y_aula_to_grupos_table.php` (`grupos.periodo_id` FK nullable a `periodos`, `grupos.aula` `string(120)` nullable; `[Reportado por el usuario]`), `2026_12_27_000002_add_ciclo_vida_periodos_schema.php` (`grupos.estado`, `grupos.cerrado_at`; `[Reportado por el usuario]`) y `2026_12_27_000003_create_programas_table_and_links.php` (`grupos.programa_id`; `[Comprobado en base remota]`).

## Renombre «Asignaturas», vínculo con Programas y etiquetas de ciclo (2026-12-29)
- La sección «Grupos» se renombró a **«Asignaturas»** en navegación y UI (manteniendo la ruta `docente.grupos` y el componente `GrupoEstudiantes` / `⚡grupo-estudiantes.blade.php` con `<x-toast-flash />`).
- **Exigencia condicionada a Cobros y Pagos:** si «Cobros y Pagos» está activo, Asignaturas exige crear o seleccionar un programa (`grupos.programa_id`) y hereda su ciclo (`periodo_id`); si está desactivado, mantiene el flujo libre sin programa.
- `Grupo` añade `columnaProgramaDisponible()` y relación `programa()`; en `GrupoEstudiantes::confirmarEliminacion()` se respetan las guardas de archivos/imágenes compartidos (`RecursoReutilizacionService`) para no borrar recursos reutilizados en otros ciclos.
- En el resto de módulos docentes se unificó la etiqueta `$grupo->etiquetaCiclo()` con eager-loading de `periodo`.

## Ciclo académico, aula, regla de matrícula, importación y solo lectura (2026-12-27)
- El campo «Período académico» se renombró a **«Ciclo académico»** como `<select>` de ciclos activos y vigentes de `PeriodoService` (`grupos.periodo_id`); se añadió **«Nombre del aula para la clase»** (`grupos.aula`). Ambos se muestran en encabezado y tarjetas de `MIS GRUPOS`.
- En `GrupoEstudiantesService`: `cobrosActivoParaDocente()` y `mapaEstudiantesMatriculados($docenteId, $estudianteIds, ?int $periodoId = null)`. Cuando **Cobros y Pagos** está activo, `agregarEstudiante()` exige estudiante matriculado estrictamente en **`$grupo->periodo_id`** (badges `Matriculado`/`Sin matrícula` en UI); si está desactivado, no restringe. `buscarEstudiantes()` usa `ilike` en PostgreSQL y `like` en SQLite.
- «Importar estructura de período anterior» (`PeriodoService::importarEstructuraDesdePeriodoAnterior()`) copia estructura de grupos sin arrastrar alumnos ni horas previas.
- **Materias limpias al iniciar ciclo (segundo bloque del 2026-12-27):** `GrupoEstudiantes` ejecuta `PeriodoService::prepararMateriasLimpiasParaPeriodo()` en un ciclo activo con `materiasInicializadas() === false`, mostrando los grupos pendientes con el badge **«Pendiente de configurar fecha y horario»** (`Grupo::estaPendienteConfiguracionHorario()`). Al pulsar Editar en uno de esos grupos se limpian los campos `aula`, `fechaCreacion`, `horaInicio`, `horaFin`, `jornada` y `diaClase`; al guardar se marca `estado = activo` (`cerrado_at = null`); y al eliminar un grupo (`confirmarEliminacion()`), se llama a `PeriodoService::marcarMateriasInicializadas()` para que no reaparezca.
- Con `ConFiltroPeriodoDocente`, los grupos filtran por Año/Ciclo en sesión y quedan en modo solo lectura (`banner-solo-lectura`) cuando el período está cerrado (`Grupo::esEditable()` bloquea agregar/quitar estudiantes en `GrupoEstudiantesService`).

## Campos de jornada y día
- `grupos.jornada` string(20) nullable: `Diurna`, `Nocturna` o `Sabatina`.
- `grupos.dia_clase` string(20) nullable: `Lunes` a `Domingo`.
- Migración **aplicada en Supabase** el 2026-11-05: las columnas existen y los 6 grupos existentes quedaron con ambos valores en NULL, sin backfill. **[Comprobado en base remota]**
- Ambos campos están en `$fillable` de `Grupo` y son **obligatorios** en el formulario (crear y editar).

## Tablas/modelos que usa
`grupos`, `materias`, `periodos_academicos`, `docentes`, `estudiantes`, `grupo_estudiante`, `evaluaciones`, `calificaciones`, `asistencias`, `actividades`.

## Flujo principal
1. El docente selecciona o crea un grupo.
2. Para crear, se exige un período académico `activo`.
3. El nombre de la materia se normaliza y se busca sin distinguir mayúsculas; si no existe, se crea.
4. Se crea el grupo con semestre, año, fecha, horario, jornada y día de clase del formulario.
5. El grupo se crea dentro de `DB::transaction` sin insertar evaluaciones automáticas (el bloque `P1–P4/A` fue retirado en `crearNuevoGrupo()` el 2026-12-09 en favor de `/docente/configuracion`).
6. Antes de guardar, se valida que el docente no tenga otro grupo solapado ese día (ver reglas de cruce).
7. Para agregar estudiantes, se buscan perfiles cuyo rol se llame `Estudiante` y se adjuntan a la pivote.
8. Al eliminar, se desvinculan estudiantes, se borran asistencias, calificaciones, evaluaciones, actividades, entregas y el grupo, y después se eliminan del disco los archivos de actividades y entregas.

## Estado
**En progreso.** El CRUD, la jornada/día con validación de cruces y la inscripción están implementados; faltan la gestión global de estudiantes y la administración de períodos.

## Reglas de cruce de horario
- Se comparan solo grupos del **mismo docente** (`docente_id`), **mismo `dia_clase`** y **mismo ciclo (`periodo_id`)** (`$periodoObjetivoId` cuando `grupos.periodo_id` está disponible).
- Se excluyen grupos con `estado = 'cerrado'` (`Grupo::ESTADO_CERRADO`).
- Solapamiento estricto: `inicio_existente < fin_nuevo && fin_existente > inicio_nuevo`. Los horarios consecutivos (fin = inicio) se permiten.
- La **jornada no excluye** la comparación: un cruce entre Diurna y Nocturna también se rechaza.
- Al editar se excluye el grupo actual.
- El error se asocia al campo `horaInicio` y el mensaje indica la materia, el día y el horario en conflicto.
- Grupos legados sin horario (`hora_inicio`/`hora_fin` nulos) se omiten en la comparación.

## Puntos delicados o reglas que no se deben romper
- Sin período activo no se puede crear un grupo.
- Los nombres `P1`, `P2`, `P3`, `P4` y `A` están reservados en `GrupoNotas`.
- La búsqueda de estudiantes filtra por el nombre del rol (`Estudiante`), no por ID; no volver a fijar `role_id`.
- `crearNuevoGrupo()` guarda el grupo dentro de `DB::transaction` sin insertar evaluaciones `P1–P4/A` (decisión del usuario cerrada el 2026-12-09; actualizado en `tests/Feature/Docente/GrupoCreacionTest.php`).
- La eliminación borra los archivos de actividades y entregas del grupo desde el disco `public`; solo elimina rutas bajo `actividades/` o `entregas/` y conserva archivos de otros grupos o no referenciados. El modal avisa de la eliminación de los documentos enviados y recibidos.
- Jornada y día son obligatorios al crear o editar, aunque las columnas sean nullable para conservar los grupos legados en NULL; no asignarles valores arbitrarios.
- La validación de cruces compara solo grupos con el mismo `dia_clase`; los grupos legados con NULL no entran en la comparación hasta que se les asigne un día.
- Verificado en solo lectura (2026-11-03): el ID 3 no existe en la base remota y no hay P1 duplicados por grupo; no se modificaron registros.
- La relación grupo-estudiante es muchos a muchos con unique por pareja.

## Hallazgos clasificados
- **[Verificado en código]** Jornada y día de clase por grupo, obligatorios en el formulario y con validación de cruces por docente y día (`GrupoHorarioTest`, 9 pruebas). La migración está aplicada en Supabase y los grupos existentes quedaron en NULL.
- **[Comprobado en base remota]** Migración `2026_11_05_230849_...` aplicada: existen `grupos.jornada` y `grupos.dia_clase`; los 6 grupos previos tienen ambos campos en NULL y no se hizo backfill.
- **[Verificado en código]** La creación de grupo es transaccional y desde el 2026-12-09 crea el grupo sin evaluaciones iniciales `P1–P4/A`; cubierta por `tests/Feature/Docente/GrupoCreacionTest.php`.
- **[Comprobado localmente]** Limpieza de archivos al eliminar grupos implementada el 2026-11-12; cubierta por `tests/Feature/Docente/GrupoEliminacionArchivosTest.php` (5 pruebas, 17 aserciones).
- **[Comprobado localmente]** El filtro por rol se hace por nombre (`Estudiante`) desde 2026-11-03; cubierto por `tests/Feature/Services/GrupoEstudiantesServiceTest.php`.
- **[Comprobado en base remota]** El supuesto duplicado de P1 con IDs 3 y 4 no se reproduce: el ID 3 no existe y no hay P1 duplicados por grupo. No se modificaron registros.
- **[Verificado en código]** Ponderación configurable por grupo implementada el 2026-12-09 (sustituye la ponderación fija `P1–P4/A`).
- **[Verificado en código] [Comprobado localmente]** Ciclo académico (`grupos.periodo_id`), aula (`grupos.aula`), validación de matrícula estricta por ciclo (`$grupo->periodo_id`) cuando Cobros y Pagos está activo (`GrupoEstudiantesService`, `GrupoCicloAulaYMatriculaTest`), materias limpias conservadas al iniciar ciclo con badge «Pendiente de configurar fecha y horario», limpieza de campos al editar, no reaparición tras borrado, cruce horario aislado por ciclo excluyendo `cerrado`, compatibilidad `ilike`/`like`, importación de estructura sin alumnos ni horas y modo solo lectura en período cerrado implementados el 2026-12-27. Migraciones `2026_12_27_000001` y `2026_12_27_000002` reportadas como aplicadas (`[Reportado por el usuario]`); `2026_12_27_000003` aplicada y verificada en `portal_estudio` (`[Comprobado en base remota]`).

## Por confirmar
- Cómo evolucionará la administración avanzada de períodos académicos y la acción masiva `Acciones en lote` en `[[modulos/estudiantes]]`.
- Referencias cruzadas: `[[modulos/estudiantes]]` (directorio y perfil completo; semestre `ciclo_cursando` solo editable desde Matrícula) y `[[modos-cobros-y-pagos]]` (flujo libre sin programa ni matrícula cuando Cobros y Pagos está desactivado).
- Cuál P1 es correcto y cuál podría ser duplicado; revisar antes de cualquier cambio y no modificar registros.
