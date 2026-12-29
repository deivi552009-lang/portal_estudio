# Programas y Cursos
Última actualización: 2026-12-29

## Qué hace
Permite al docente gestionar **Programas y Cursos** en `/docente/programas` (`docente.programas`) cuando el módulo **Cobros y Pagos** (`configuracion_cobros.modulo_activo`) está activo. Organiza asignaturas (`grupos`) bajo un programa vinculado a un ciclo académico (`periodos`), controla `cupos_maximos`, `duracion_ciclos` (visible solo en `semestral`, `trimestral` o `cuatrimestral`; oculto en `cursos_cortos`), `valor_cop`, `modalidad` y `descripcion`, sincroniza automáticamente tarifas en Cobros y Pagos cuando `valor_cop > 0`, y registra el programa y nivel de ciclo cursando por estudiante (`programa_estudiantes`).

## Archivos clave
- **Migración:** `database/migrations/2026_12_27_000003_create_programas_table_and_links.php` — crea `programas` (incl. `duracion_ciclos`), `programa_estudiantes` (`prog_est_docente_prog_est_unique`), y añade `grupos.programa_id` y `tarifas_cobro.programa_id`. Aplicada y verificada en Supabase en el esquema `portal_estudio` (`[Comprobado en base remota]`).
- **Modelos:** `app/Models/Programa.php` (constantes de modalidad, `usaDuracionCiclos()`, `etiquetaDuracion()`, `etiquetaModalidad()`, `badgeModalidad()`, relaciones `docente`, `periodo`, `grupos`, `tarifasCobro`, `inscripciones`), `app/Models/ProgramaEstudiante.php` (`docente`, `programa`, `estudiante`, `periodo`, `ciclo_cursando`, `matriculado_at`), y relaciones en `Grupo::programa()`, `Periodo::programas()` y `TarifaCobro`.
- **Servicio:** `app/Services/ProgramaService.php` (`moduloHabilitadoParaDocente()`, `cargarPanelDocente()` con eager-loading de `periodo`, `listarProgramasActivosParaSelector()`, `guardarPrograma()`, `sincronizarTarifaDePrograma()`, `alternarActivo()`, `vincularGruposAPrograma()`, `eliminarPrograma()`, y guardas de esquema cacheadas).
- **Livewire y vista:** `app/Livewire/Docente/ProgramasCursos.php` y `resources/views/components/docente/⚡programas-cursos.blade.php` (con `<x-toast-flash />`).
- **Ruta y navegación:** `GET /docente/programas` (`docente.programas`, `auth` + `role:docente`) en `routes/web.php` y enlace «Programas» en `resources/views/layouts/docente.blade.php` (atenuado/indicando activación de Cobros y Pagos cuando está desactivado).
- **Pruebas:** `tests/Feature/Docente/ProgramasCursosTest.php` (**7 passed**).

## Tablas/modelos que usa
`programas`, `programa_estudiantes`, `grupos`, `tarifas_cobro`, `periodos`, `configuracion_cobros`, `docentes`, `estudiantes`.

## Reglas y flujo principal
- **Activación condicionada a Cobros y Pagos:** si `configuracion_cobros.modulo_activo` está desactivado, el módulo muestra estado inactivo y el sidebar avisa que requiere activar Cobros y Pagos; en **Asignaturas** (`/docente/grupos`) se mantiene el flujo libre sin programa.
- **Asignaturas vinculadas:** con Cobros y Pagos activo, **Asignaturas** exige crear o seleccionar un programa primero y hereda su ciclo (`periodo_id`).
- **UI limpia:** sin etiquetas «Docente Independiente / Modo Autónomo» en Programas.
- **Duración por tipo de ciclo:** `duracion_ciclos` se muestra y aplica solo para ciclos `semestral`, `trimestral` o `cuatrimestral` (`Periodo::usaDuracionPrograma()`), y se oculta en `cursos_cortos`.
- **Sincronización con Cobros y Pagos:** al crear o editar un programa con `valor_cop > 0`, `sincronizarTarifaDePrograma()` crea o actualiza automáticamente la tarifa correspondiente aislada por `periodo_id`. En matrícula permite seleccionar programa/curso y nivel de ciclo cursando (omitido en cursos cortos), guardado en `programa_estudiantes`.
- **Transición de ciclo:** al mover un programa existente a otro ciclo activo desde `ProgramaService::guardarPrograma()`, se crean asignaturas limpias en el ciclo destino sin tocar el historial previo.

## Estado
**Implementado, verificado y migración aplicada en Supabase (`[Comprobado en base remota]`).** Pendiente verificación visual en navegador.

## Puntos delicados o reglas que no se deben romper
- Mantener las guardas de esquema cacheadas en `ProgramaService` y `Grupo::columnaProgramaDisponible()`.
- No mostrar `duracion_ciclos` en `cursos_cortos` ni exigir programa en Asignaturas cuando Cobros y Pagos esté desactivado.
- Al mover un programa a otro ciclo activo, nunca borrar ni sobrescribir asignaturas ni calificaciones del ciclo histórico.
- Mantener la sincronización automática de tarifas aislada por `periodo_id`.

## Por confirmar
- Confirmación visual en navegador del flujo completo Programas → Asignaturas → Matrícula → Estudiantes.
- Ver `[[modulos/estudiantes]]` (semestre que cursa `ciclo_cursando` solo editable desde Matrícula) y `[[modos-cobros-y-pagos]]` (dependencia completa de `configuracion_cobros.modulo_activo`).
