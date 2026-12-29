# Modos de operación según «Cobros y Pagos» (Activo vs. Desactivado)
Última actualización: 2026-12-29

Referencia transversal **`[Verificado en código]`** sobre qué apartados, herramientas, filtros, columnas, botones y flujos dependen del interruptor **Cobros y Pagos** (`configuracion_cobros.modulo_activo`), qué cambia cuando se desactiva y cómo opera el entorno completo del docente en cada modo.

## Mecanismo técnico de control
- El interruptor vive por docente en `configuracion_cobros.modulo_activo` (valor por defecto **`false`**).
- Se consulta mediante `CobrosService::moduloActivoParaDocente(int $docenteId)` (y el alias `ProgramaService::moduloHabilitadoParaDocente(int $docenteId)` / `GrupoEstudiantesService::cobrosActivoParaDocente(int $docenteId)`).
- **Integridad de datos:** activar o desactivar el interruptor **no elimina** datos académicos ni financieros previos; únicamente habilita, oculta o bloquea las reglas, columnas y pantallas condicionadas.

---

## 1. Matriz rápida: Activo (`true`) vs. Desactivado (`false`)

| Apartado / Herramienta | Con «Cobros y Pagos» ACTIVO (`true`) | Con «Cobros y Pagos» DESACTIVADO (`false`) |
|---|---|---|
| **Sidebar — Programas** (`docente.programas`) | Enlace normal, completamente activo. | Atenuado (`opacity-60`), pill **`Inactivo`** y tooltip *"Programas (inactivo: activa Cobros y Pagos)"*. |
| **Sidebar — Análisis y Control** (`docente.cobros.analisis`) | Enlace normal, completamente activo. | Atenuado (`opacity-60`), pill **`Inactivo`** y tooltip *"Análisis y Control (inactivo: activa Cobros y Pagos)"*. |
| **Sidebar — Cobros y Pagos** (`docente.cobros-pagos`) | Muestra badge ámbar con el contador de mora (`CobrosService::contarMoraDocente()`). | Badge oculto (`contarMoraDocente()` devuelve `0`). |
| **Cobros y Pagos** (`/docente/cobros-pagos`) | Gestión completa de tarifas, becas/descuentos simultáneos, matrículas, cuotas, pagos, recibos PDF, distribución y recordatorios. | Módulo en reposo: no genera cargos, bloquea pagos, recordatorios, distribución y asignación de cobros (`asignarCobroAEstudiante()`). |
| **Análisis y Control** (`/docente/cobros-pagos/analisis`) | KPIs financieros, evolución mensual↔semanal, dona por concepto/medio, recaudo y cartera por grupo, mora por antigüedad, comparativa, resumen IA y exportaciones PDF/XLSX/CSV. | Muestra pantalla **«Análisis y Control desactivado»** con CTA **«Ir a Cobros y Pagos»**. |
| **Programas y Cursos** (`/docente/programas`) | CRUD de programas y cursos (`cupos_maximos`, `duracion_ciclos` oculto en `cursos_cortos`, `valor_cop`, `modalidad`), vínculo con asignaturas, tarifa sincronizada por `periodo_id`, traslado limpio entre ciclos e inscripciones `programa_estudiantes`. | Muestra pantalla **«Programas y Cursos desactivado»** con CTA **«Ir a Cobros y Pagos»**. |
| **Asignaturas** (`/docente/grupos`) | **Exige** crear o seleccionar un **Programa** (`grupos.programa_id`) y hereda su `periodo_id`. Al inscribir un estudiante **exige matrícula previa estrictamente en `$grupo->periodo_id`** (badges `Matriculado` / `Sin matrícula`). | **Flujo académico libre:** no exige programa y permite inscribir cualquier estudiante registrado sin validar matrícula en Cobros y Pagos. |
| **Estudiantes — KPIs** (`/docente/estudiantes`) | `Total estudiantes`, `En riesgo académico`, **`En mora (Cobros)`**, `Al día y destacados`. | `Total estudiantes`, `En riesgo académico`, **`Aprobados (Al día)`**, **`Asistencia promedio`** (sin `En mora`). |
| **Estudiantes — Filtros** (`/docente/estudiantes`) | Selector de **Programa**, píldora **`En mora`** y selector de **Estado de matrícula** (`Matriculado`, `Sin matrícula`, `Preinscrito`, `Egresado`, `Retirado`). | Selector de **Asignatura** (reemplaza Programa), sin píldora `En mora` ni filtro de Estado de matrícula. |
| **Estudiantes — Lista y Tarjetas** | **Programa y Semestre** (`Sem. N`), **Matrícula** (5 estados), **Estado Académico** (`Promedio` + `Materias reprobadas: N`) y **Estado de Cuenta** (`Al día`, `En mora`, `En espera`, `Abono`, `Pendiente`). | **2 asignaturas inscritas + botón `Ver más (+N)` / `Ver menos`**, **Ciclo activo**, **Promedio general** y **Estado Académico**. |
| **Estudiantes — Vista rápida** | Badges de matrícula y estado de cuenta bajo el nombre; resumen financiero en pestaña `Resumen`. | Sin badges ni resumen financiero; enfoque 100 % académico. |
| **Estudiantes — Modales Crear/Editar** | Campos Programa y Estado de matrícula; etiqueta no editable **«Semestre que cursa»** (*«Solo se cambia desde Matrícula»*). | Permite inscribir directamente en asignaturas editables del ciclo; oculta Programa y Estado de matrícula. |
| **Estudiantes — Plantilla Excel** (`/docente/estudiantes/plantilla-importacion`) | Incluye columnas `Programa`, `Semestre`, `Estado matricula`. | Incluye columna `Asignatura` (en lugar de Programa/Semestre/Matrícula). |
| **Perfil Completo — Pestañas** (`/docente/estudiantes/{estudianteId}`) | **5 pestañas** (incluye **Estado de Cuenta**). | **4 pestañas** (**Estado de Cuenta** oculta y bloqueada en servidor para `+ Asignar cobro`, Paz y Salvo y Recibo Consolidado). |
| **Perfil Completo — Hero e Info Personal** | Muestra Programa, Semestre, badges de matrícula y estado de cuenta, Beca/Convenio y Estado financiero. | Omite Programa, Matrícula, Beca y Estado financiero. |
| **Perfil Completo — Notas y Calificaciones** | Tarjeta superior encabezada por el **nombre del Programa**. | Tarjeta superior encabezada por el **nombre del Estudiante**. |
| **Panel Estudiante (efecto indirecto)** | Alertas y recibos en `<livewire:cobros.notificaciones-cobros />` y `/estudiante/cobros/recibos/{pago}/{ver,descargar}`. | No se generan cobros ni notificaciones de mora o recibos. |

---

## 2. Apartados, herramientas y opciones que dependen de tener «Cobros y Pagos» ACTIVO
Requieren `configuracion_cobros.modulo_activo = true`:
1. **Gestión financiera (`Cobros y Pagos`):** tarifas (`Matrícula`, `Contado`, `Mensualidad`, `Diplomado`, `Derechos de Grado`, `Otro`), cuotas (`tarifa_origen_id`), descuentos y becas independientes y simultáneos, fechas de inicio/límite con estado `En espera`, distribución de saldo de matrícula sobre Contado/Mensualidad, switch «Financiar a meses», registro y eliminación de pagos, recibos PDF, recordatorios de mora y excepción de recaudo sobre saldos existentes en períodos cerrados.
2. **Matrícula estructurada por programa y ciclo:** única vía autorizada para asignar **Programa** y **Semestre que cursa (`ciclo_cursando`)** a un estudiante (`programa_estudiantes`).
3. **Programas y Cursos (`/docente/programas`):** organización de asignaturas bajo programas, cupos, duración por ciclos (`semestral`, `trimestral`, `cuatrimestral`, oculta en `cursos_cortos`), valor COP sincronizado automáticamente como tarifa por `periodo_id` y traslado limpio entre ciclos sin tocar historial.
4. **Control académico-financiero en Asignaturas (`/docente/grupos`):** obligatoriedad de vincular cada asignatura a un programa y bloqueo de inscripción de estudiantes que no estén matriculados en ese `periodo_id`.
5. **Análisis y Control (`/docente/cobros-pagos/analisis`):** KPIs financieros, evolución mensual↔semanal, dona por concepto/medio, ranking de recaudo y cartera por grupo, mora por antigüedad (`1–15`, `16–30`, `+30`), comparativa de ciclos, resumen ejecutivo IA y exportaciones PDF/XLSX/CSV.
6. **Estado de Cuenta del estudiante (`/docente/estudiantes/{estudianteId}`):** precedencia contable del Programa (`CobrosService::filtrarCobrosContablesPorEstudiante()`), botón **`+ Asignar cobro`** (`CobrosService::asignarCobroAEstudiante()`), **`Imprimir Paz y Salvo`** (validación de saldo `$0` + historial imprimible en PDF) y **`Generar Recibo`** consolidado hasta la fecha (guarda snapshot imprimible en PDF).
7. **Filtros, badges y plantillas financieras en Estudiantes:** KPI `En mora (Cobros)`, filtro por Programa, píldora `En mora`, filtro por Estado de matrícula, badge de mora en el sidebar y columnas `Programa`/`Semestre`/`Estado matricula` en la plantilla Excel.

---

## 3. Apartados siempre disponibles e independientes del interruptor
Funcionan de forma idéntica tanto con «Cobros y Pagos» activo como desactivado:
- **Dashboard** (`/docente/dashboard`)
- **Configuración de Períodos y Calendario** (`/docente/configuracion/periodos`)
- **Ponderaciones de notas** (`/docente/configuracion`)
- **Notas** (`/docente/notas`, `/docente/grupo/{id}/notas`)
- **Tomar asistencia** (`/docente/asistencia`, `/docente/grupo/{id}/asistencia`) e **Historial** (`/docente/asistencia/historial`, `/docente/grupo/{id}/asistencia/historial`)
- **Configuración de Inasistencias** (`/docente/configuracion/inasistencias`)
- **Actividades / Talleres** (`/docente/actividades`, `/docente/grupo/{id}/actividades`)
- **Quiz / Parciales**, **Revisión** y **Monitoreo** (`/docente/quizzes*`)
- **Guías de Estudio** y temarios (`/docente/guias-estudio*`)
- **Calendario** (`/docente/calendario`)
- **Reportes** (`/docente/reportes`)
- **Asistente de IA docente** (`<livewire:docente.asistente-ia />`)

---

## 4. Cómo funciona el entorno para un docente SIN «Cobros y Pagos» activado (Modo Académico Puro)
Es el modo por defecto (`modulo_activo = false`). Está pensado para docentes que solo necesitan gestión académica sin control de cartera ni matrículas pagas:

1. **Configura su ciclo académico** en `/docente/configuracion/periodos` (semestral, trimestral, cuatrimestral o cursos cortos).
2. **Crea sus Asignaturas libremente** en `/docente/grupos`: no necesita crear programas previos ni pagar/registrar matrículas; cualquier estudiante registrado puede inscribirse directamente en la asignatura.
3. **Registra o importa sus Estudiantes** en `/docente/estudiantes`:
   - Usa **`+ Crear estudiante`** (pudiendo asignarlo directo a asignaturas del ciclo) o **`Importar Excel`** (con asistencia IA o estándar) descargando la plantilla con columna `Asignatura`.
   - Consulta indicadores puramente académicos (`Total estudiantes`, `En riesgo académico`, `Aprobados (Al día)`, `Asistencia promedio`), filtra por asignatura y visualiza en cada fila/tarjeta **2 asignaturas + `Ver más`**, el ciclo activo, el promedio general y el estado académico.
4. **Gestiona el día a día académico:** ponderaciones de notas, calificación, asistencia e inasistencias, actividades/talleres, quizzes/parciales con monitoreo y revisión, guías de estudio, calendario, reportes bidireccionales y asistente IA.
5. **Revisa el Perfil Completo (4 pestañas):** Información Personal (sin bloque financiero/programa), Notas y Calificaciones (encabezada por el nombre del estudiante, separando ciclos activos de históricos cerrados), Documentos y Seguimiento.
6. **Cierra el ciclo y pasa al siguiente:** el cierre lógico respalda el histórico en `periodo_cierre_actas` y el nuevo ciclo arranca con materias limpias pendientes de horario, manteniendo el historial intacto.

---

## 5. Cómo funciona el entorno para un docente QUE ACTIVA «Cobros y Pagos» (Modo Académico + Financiero Integrado)
Al activar `modulo_activo = true` en `/docente/cobros-pagos`, el sistema conecta el flujo académico con la gestión de programas, matrículas, cobros y cartera:

1. **Configura su ciclo académico** en `/docente/configuracion/periodos` (incluyendo fechas de matrícula, ordinaria/extraordinaria y clases).
2. **Activa «Cobros y Pagos»** en `/docente/cobros-pagos`: se habilitan **Programas y Cursos** y **Análisis y Control** (desaparecen las pills `Inactivo` del sidebar). Configura tarifas, cuotas, descuentos y becas simultáneos según sus reglas.
3. **Crea sus Programas y Cursos** en `/docente/programas`: define cupos, modalidad, valor COP y duración en ciclos (solo para semestral/trimestral/cuatrimestral). Al guardar un programa con `valor_cop > 0`, se sincroniza automáticamente su tarifa en `tarifas_cobro` aislada por `periodo_id`.
4. **Matricula a cada estudiante en Cobros y Pagos:** esta es la **única vía** que asigna al estudiante su **Programa** y su **Semestre que cursa (`ciclo_cursando`)** en `programa_estudiantes`. En los modales de Estudiantes y Perfil Completo el semestre aparece como etiqueta no editable (*«Solo se cambia desde Matrícula»*).
5. **Crea Asignaturas vinculadas a un Programa** en `/docente/grupos`: el sistema exige elegir el programa (heredando su `periodo_id`) y solo permite inscribir estudiantes que estén matriculados en ese mismo ciclo (`Matriculado` / `Sin matrícula`).
6. **Administra Estudiantes y Estado de Cuenta (5 pestañas):**
   - El directorio muestra `En mora (Cobros)`, filtros por Programa / `En mora` / Estado de matrícula, columnas de Programa + Semestre, Matrícula, Estado Académico y Estado de Cuenta, y vista rápida con badges y resumen financiero.
   - En el **Perfil Completo**, la pestaña **Estado de Cuenta** aplica `CobrosService::filtrarCobrosContablesPorEstudiante()` para evitar doble conteo (cuando el estudiante tiene un cargo de Programa, no suma cobros genéricos impagos de `Contado`/`Mensualidad` ni otros programas impagos). Desde ahí el docente puede usar **`+ Asignar cobro`** (asignando cobros al estudiante, no estudiantes a conceptos), **`Generar Recibo`** consolidado PDF y **`Imprimir Paz y Salvo`** (emitiendo con saldo `$0` o reimprimiendo cualquiera emitido antes).
   - Los estudiantes reciben notificaciones/recibos en `<livewire:cobros.notificaciones-cobros />` y pueden ver/descargar sus recibos.
7. **Supervisa el desempeño financiero en «Análisis y Control»** (`/docente/cobros-pagos/analisis`): indicadores por ciclo, evolución de recaudo, arqueo por medio, cartera por grupo, mora por antigüedad, comparativa de ciclos, resumen IA y exportaciones PDF/XLSX/CSV.
8. **Transición entre ciclos:** al cerrar un ciclo se conserva el respaldo inmutable `periodo_cierre_actas` y se siguen permitiendo recaudos (`registrarPagoManual()`) sobre saldos pendientes existentes; el nuevo ciclo recibe programas y materias limpias sin tocar los registros históricos ni las notas cerradas.

## Enlaces relacionados
- `[[modulos/cobros-y-pagos]]`
- `[[modulos/programas-cursos]]`
- `[[modulos/grupos-estudiantes]]`
- `[[modulos/estudiantes]]`
- `[[modulos/panel-docente]]`
- `[[modulos/periodos-academicos]]`
