# Relevo — Sin tarea en curso
Última actualización: 2026-12-29

## Estado actual
**Sin tarea en curso.** Bloque `2026-12-29` (desde el commit `9a94c73`) implementado, verificado, documentado e integrado en `main` (excluyendo `.env.example`). Detalle completo en `[[bitacora/2026-12-29]]`, `[[modulos/programas-cursos]]`, `[[modulos/cobros-y-pagos]]`, `[[modulos/periodos-academicos]]`, `[[modulos/grupos-estudiantes]]`, `[[modulos/guias-estudio]]`, `[[modulos/actividades-talleres]]`, `[[modulos/quiz-parciales]]` y `[[modulos/reportes]]`.

## Resumen de cierre (2026-12-29)
- **Toasts globales y rendimiento docente:** nuevo `<x-toast-flash />` integrado en 15 vistas docentes y 2 estudiantiles; caché/memoización en `ContextoPeriodoDocenteService`, `CalendarioNotificacionService`, `CobrosService`, `AnalisisCobrosService`, `Grupo`, `Periodo` y `layouts/docente.blade.php`.
- **Programas y Cursos + renombre «Asignaturas»:** migración `2026_12_27_000003` aplicada en Supabase (`[Comprobado en base remota]`), `/docente/programas`, `duracion_ciclos` oculto en `cursos_cortos`, Asignaturas exige programa solo si Cobros está activo, y sincronización de tarifa por `periodo_id`.
- **Recibo PDF y modal enriquecidos:** `montoEnLetras()`, `prepararDatosVista()`, desglose explícito de beca/descuento (`No aplica`) y asignaturas ocultas en matrícula.
- **Ciclos consistentes y reutilización sin duplicar archivos:** migración `2026_12_28_000001` aplicada en Supabase (`[Comprobado en base remota]`), `RecursoReutilizacionService` + botón «Reutilizar» en Actividades, Quiz/Parciales y Guías con guardas de archivos/imágenes compartidos, aislamiento por ciclo en Dashboard/Inasistencias/Reportes generales, unificación de `$grupo->etiquetaCiclo()`, rediseño de tarjetas en Guías de Estudio y saneamiento **Opción A** ejecutado en Supabase (`portal_estudio`).
- **Verificaciones:** `ProgramasCursosTest` **7**, `ReciboCobroPdfTest` **4**, `TransicionCicloYReutilizacionTest` **3**, `GuiasEstudioTest` **16** (**30/494** en conjunto), `QuizParcialesTest` **34**, `TalleresPonderacionTest` **5**, `CalificacionAsistidaTest` allowlist **1/7**, `npm run build` (**1.75s**) y Pint en verde.

## Próximos pendientes reales
1. Validar en navegador los flujos de Programas, Recibo PDF y Reutilización.
2. Confirmar en navegador Cobros y Pagos, Análisis y Control y el Ciclo de Vida de Períodos.
3. Fase 10 del plan del Asistente de IA (`SeguridadPrivacidadIaTest` y medición WAN).
4. Motor nativo de generación de imágenes sobre `GeneradorImagenIaInterface`.
5. UI de configuración de perfil docente para `docentes.area` y filtro «Semestre estudiante» en «Recaudo y Cartera por Grupo» (`[Diseño pendiente]`).
