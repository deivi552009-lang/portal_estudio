# Períodos Académicos y Ciclo de Vida
Última actualización: 2026-12-27

## Qué hace
Permite al docente independiente configurar sus ciclos académicos en `/docente/configuracion/periodos` (4 modos visuales, reglas en `jsonb` y 7 hitos automáticos en Calendario) y gobernar su ciclo de vida completo: cierre lógico en solo lectura con respaldo inmutable en `periodo_cierre_actas` sin borrar datos, excepción de nivelaciones independientes, reactivación autónoma, filtros Año/Ciclo persistidos en sesión en todos los apartados operativos (incluido Calendario), limpieza de horas de clase en Asistencia, importación de estructura de grupos sin alumnos ni horas, y rutas operativas sin 404 cuando el período no tiene grupos.

## Archivos clave
- **Migraciones:**
  - `database/migrations/2026_12_26_000001_create_periodos_table.php`: tabla `periodos` (`docente_id`, `institucion_id` nullable, `nomenclatura`, `tipo_ciclo`, `nombre`, `codigo`, `anio`, `numero_ciclo`, `tipo_matricula`, `numero_horas`, `tipo_horas`, fechas de matrícula/extraordinaria/cierre de notas/clases, `activo`, `configuracion_reglas` `jsonb`, único `(docente_id, codigo)`) — reportada como aplicada (`[Reportado por el usuario]`).
  - `database/migrations/2026_12_27_000001_add_periodo_y_aula_to_grupos_table.php`: `grupos.periodo_id` y `grupos.aula` — reportada como aplicada (`[Reportado por el usuario]`).
  - `database/migrations/2026_12_27_000002_add_ciclo_vida_periodos_schema.php`: agrega `grupos.estado`/`cerrado_at` + `grupos_docente_periodo_estado_idx`, `asistencias.hora_inicio`/`hora_fin`/`duracion_horas`, tabla `periodo_cierre_actas` (`jsonb` en pgsql / `json` en sqlite, único `(periodo_id, grupo_id, estudiante_id)`), y backfill seguro para grupos con `periodo_id IS NULL` — **`[Pendiente de migración]` por confirmar en Supabase**.
- **Modelos:**
  - `app/Models/Periodo.php`: casts de `configuracion_reglas => array`, helpers `estaActivo()`, `estaCerrado()`, `materiasInicializadas()` (lee `configuracion_reglas['ciclo_vida']['materias_inicializadas']`), `notaMinimaAprobatoria()`, `permiteNivelaciones()` (lee `permitir_nivelaciones_docente` con alias `permitir_nivelaciones`), `etiquetaFiltro()`, `esModoInstitucion()`, `esInscripcionContinua()`, `tieneMatriculaExtraordinariaConfigurada()`, `fechaInicioEfectiva()`, `esVigenteEn()`, `etiquetaTipoVisual()` y `etiquetaParaCobro()`.
  - `app/Models/PeriodoCierreActa.php`: respaldo inmutable del cierre por `(periodo_id, grupo_id, estudiante_id)` con `evaluaciones_snapshot`, `nota_definitiva_original`, `nota_minima_aprobatoria`, `aprobado_original`, `nota_nivelacion`, `observacion_nivelacion`, `nivelacion_registrada_at`, `nota_final_efectiva`, `aprobado_final` y `cerrado_at`.
  - `app/Models/Grupo.php`: `ESTADO_ACTIVO`, `ESTADO_CERRADO`, `esEditable()`, `estaCerrado()`, `estaPendienteConfiguracionHorario()`, `permiteNivelaciones()`, `scopeDelPeriodo()`, `periodo()`, `actasCierre()` y guardas cacheadas de columna (`periodo_id`, `aula`, `estado`).
  - `app/Models/CalendarioEvento.php`: constantes `ORIGEN_PERIODO_*` y `ORIGENES_PERIODO` (7 hitos).
- **Servicios, trait y parciales:**
  - `app/Services/PeriodoService.php`: `tablaDisponible()` cacheada, `reglasPorDefecto()`, `normalizarReglasParaModal()`, `guardarReglas()`, `sugerirCodigo()`, CRUD completo, `sincronizarEventosCalendario()` (7 hitos automáticos), `desactivarPeriodo()`, `reactivarPeriodo()`, `generarRespaldoCierrePeriodo()`, `registrarNotaNivelacion()`, `importarEstructuraDesdePeriodoAnterior()`, `prepararMateriasLimpiasParaPeriodo()` y `marcarMateriasInicializadas()`.
  - `app/Services/ContextoPeriodoDocenteService.php`: resuelve Año/Ciclo activo y persiste en sesión (`docente_filtro_anio`, `docente_filtro_periodo_id`).
  - `app/Livewire/Docente/Concerns/ConFiltroPeriodoDocente.php`: trait compartido (soporta `Builder|Relation`) para filtrar consultas y validar editabilidad en los módulos operativos.
  - `resources/views/components/docente/partials/filtro-periodo.blade.php` y `banner-solo-lectura.blade.php`.
- **Livewire y vistas:**
  - `app/Livewire/Docente/ConfiguracionPeriodos.php` (`#[Locked]`, **0 SQL** en `render()`) + `resources/views/components/docente/⚡configuracion-periodos.blade.php`.
  - Integrado con filtro y solo lectura en `GrupoEstudiantes`, `GrupoNotas`, `GrupoAsistencia`, `HistorialAsistencia`, `GrupoActividades`, `GuiasEstudio`, `ConfiguracionPonderaciones`, `QuizParciales`, `RevisionQuizParciales`, `MonitoreoQuizParciales`, `Docente\Reportes`, `Docente\Calendario`, `CobrosPagos` (con excepción de recaudos sobre saldos existentes) y `AnalisisControl` (sincronización con `ContextoPeriodoDocenteService`).
- **Pruebas:** `PeriodoServiceTest`, `ConfiguracionPeriodosTest`, `CicloVidaPeriodoServiceTest` (6) y `CicloVidaPeriodoUiTest` (7 passed, 78 assertions tras el segundo bloque del 2026-12-27).

## Tablas/modelos que usa
`periodos`, `periodo_cierre_actas`, `grupos`, `asistencias`, `calificaciones`, `evaluaciones`, `calendario_eventos`, `tarifas_cobro` y `docentes`.

## Reglas y flujo principal
- **4 modos visuales en `/docente/configuracion/periodos`:** `semestral`, `periodos_cortos` (trimestral/cuatrimestral), `anual_modular` (fechas fijas o inscripción continua) y `cursos_cortos` (intensivas/flexibles). Incluye badge `Próximo` para ciclos activos futuros y modal inteligente único **«Configurar Reglas del Periodo»** que persiste los 4 bloques `jsonb`: `academico`, `asistencia_horas`, `inscripcion_cartera` y `notificaciones`.
- **7 hitos automáticos en `calendario_eventos`:** inicio/fin de matrícula, inicio/fin de matrícula extraordinaria, cierre de notas e inicio/fin de clases (`ORIGENES_PERIODO`, marcados `editable = false`, sincronizados al guardar y limpiados al desactivar/eliminar).
- **Cierre lógico con modal de confirmación y respaldo inmutable:** el switch Activo/Inactivo abre modal de confirmación. Al desactivar (`desactivarPeriodo()`), el período y sus grupos pasan a modo solo lectura (`grupos.estado = 'cerrado'`, `cerrado_at`) sin borrar datos y se genera el acta inmutable `periodo_cierre_actas` usando `Estudiante::notaFinal(?int $grupoId)` acotada estrictamente al grupo.
- **Excepción de nivelaciones independientes:** cuando el período cerrado tiene `permitir_nivelaciones_docente` (o alias `permitir_nivelaciones`) activo, `GrupoNotas` muestra «Nivelaciones / Recuperaciones Independientes» y permite registrar `nota_nivelacion` en `periodo_cierre_actas` sin alterar la nota original del snapshot.
- **Reactivación autónoma (Docente Independiente):** el docente independiente puede reactivar un período cerrado (`reactivarPeriodo()`) con confirmación modal, devolviendo editabilidad a sus grupos sin depender de un rol administrativo.
- **Filtros Año/Ciclo persistidos en sesión:** `ConFiltroPeriodoDocente` + `filtro-periodo.blade.php` mantienen el contexto Año/Ciclo seleccionado en sesión al navegar entre los módulos operativos, incluido `Docente\Calendario` (`CalendarioService` filtra estrictamente por `?int $periodoId`).
- **Limpieza operativa de nuevo semestre:**
  - En Asistencia, `AsistenciasService::sesionPorFecha()` devuelve horas vacías cuando la fecha no tiene registro, y al vaciar el input se limpian `hora_inicio`/`hora_fin`/`duracion_horas`; `historialSemestral()` expone `horas_por_fecha`.
  - En Grupos, «Importar estructura de período anterior» (`importarEstructuraDesdePeriodoAnterior()`) copia la estructura sin arrastrar alumnos ni horas previas. Además, al iniciar o abrir un ciclo activo sin grupos y con `materiasInicializadas() === false`, `PeriodoService::prepararMateriasLimpiasParaPeriodo()` conserva automáticamente las materias limpias (sin alumnos, aula, fecha, jornada, día ni horario) y marca `configuracion_reglas['ciclo_vida']['materias_inicializadas'] = true` (`marcarMateriasInicializadas()`) para evitar duplicados o reapariciones tras borrar un grupo; el cruce de horario se aísla por `periodo_id` excluyendo grupos `cerrado`.
- **Sincronización con «Análisis y Control»:** `AnalisisControl` lee el ciclo activo en sesión desde `ContextoPeriodoDocenteService` y agrupa ciclos activos por defecto y desactivados como histórico.
- **Rutas sin 404 y estados vacíos:** `/docente/notas` (`docente.notas`), `/docente/asistencia` (`docente.asistencia`) y `/docente/asistencia/historial` (`docente.asistencia.historial`) muestran estados vacíos navegables (pestañas `Notas / Asistencia / Historial` y botón **«Crear mis grupos»** hacia `docente.grupos`) cuando el período seleccionado no tiene grupos.

## Estado
**Implementado, verificado e integrado en `main` (2026-12-27).** `2026_12_26_000001` y `2026_12_27_000001` reportadas como aplicadas (`[Reportado por el usuario]`); `2026_12_27_000002_add_ciclo_vida_periodos_schema.php` queda **por confirmar / `[Pendiente de migración]`** en PostgreSQL/Supabase (seguida de `php artisan cache:clear`).

## Puntos delicados o reglas que no se deben romper
- No editar migraciones ya ejecutadas (`2026_12_26_000001`, `2026_12_27_000001`); los cambios de ciclo de vida residen exclusivamente en `2026_12_27_000002_add_ciclo_vida_periodos_schema.php`.
- Al cerrar un período nunca borrar grupos, notas, asistencias ni evidencias; solo marcar cierre lógico y generar `periodo_cierre_actas`.
- `Estudiante::notaFinal(?int $grupoId = null)` debe permanecer acotada al grupo cuando se recibe `$grupoId`.
- Conservar la excepción de pagos en `CobrosService::registrarPagoManual()` sobre `cobro_estudiante_id` existentes en períodos cerrados.
- Mantener la navegación hacia `/docente/notas`, `/docente/asistencia` y `/docente/asistencia/historial` cuando un período no tiene grupos (evitar 404).

## Por confirmar
- Estado de aplicación de `2026_12_27_000002_add_ciclo_vida_periodos_schema.php` en PostgreSQL/Supabase y ejecución posterior de `php artisan cache:clear`.
- Confirmación visual en navegador del Ciclo de Vida de Períodos (modales de desactivación/reactivación, nivelaciones independientes, filtros Año/Ciclo, limpieza de horas en Asistencia, importación de estructura en Grupos, estados vacíos sin 404 y Calendario limpio por ciclo).
