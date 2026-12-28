# Relevo — Sin tarea en curso
Última actualización: 2026-12-27

## Estado actual
**Sin tarea en curso.** Segundo bloque del 2026-12-27 (desde `1b85a5e`) implementado, verificado e integrado en `main` (excluyendo `.env.example`). Detalle completo en `[[bitacora/2026-12-27]]`, `[[modulos/cobros-y-pagos]]`, `[[modulos/periodos-academicos]]` y `[[modulos/grupos-estudiantes]]`.

## Resumen de cierre (2026-12-27)
- **Primer bloque (desde `29bd8e6`):** Cobros y Pagos, Análisis y Control, Configuración de Períodos, ajustes en Grupos, Ciclo de Vida de Períodos, rutas sin 404, Calendario por ciclo y `DESTINATARIO_TODOS_GRUPOS` en Reportes. Suite **899 passed (9443 assertions)** en `107.40s`, `CicloVidaPeriodoUiTest` **6 passed (52 assertions)**, Pint y `npm run build` (`1.70s`).
- **Segundo bloque (desde `1b85a5e`):** conservación automática de materias limpias entre ciclos (`materias_inicializadas`, badge «Pendiente de configurar fecha y horario», limpieza al editar, no reaparición tras borrar) y cruce horario aislado por `periodo_id` excluyendo `cerrado`; validación estricta de matrícula por ciclo (`CobrosService`, `CobrosPagos`, `GrupoEstudiantesService`); y 4 ajustes en «Análisis y Control» (sincronización/aislamiento con `ContextoPeriodoDocenteService` y claves `periodo:{id}`, dependencia de `modulo_activo` con CTA y badge `Inactivo`, selector `Ciclos activos`/`Ciclos desactivados (histórico)` y filtros Año/Ciclo/«Semestre estudiante (Próx.)» deshabilitado en «Recaudo y Cartera por Grupo»).
- **Verificaciones del segundo bloque:** `CicloVidaPeriodoUiTest` **7 passed (78 assertions)**, `GrupoCicloAulaYMatriculaTest|CobrosPagosTest|CobrosServiceTest|CicloVidaPeriodo` **72 passed (1183 assertions)**, `AnalisisControlTest` **12 passed (164 assertions)**, suite `Analisis|Cobros|Periodo|CicloVida` **105/105 passed**, `vendor\bin\pint --test` `passed`, `npm run build` (`1.87s`) y `php artisan optimize:clear` ejecutado.

## Próximos pendientes reales
1. Confirmar/aplicar en PostgreSQL/Supabase `database/migrations/2026_12_27_000002_add_ciclo_vida_periodos_schema.php` + `php artisan cache:clear` (`2026_12_16_000002..2026_12_27_000001` reportadas como aplicadas `[Reportado por el usuario]`).
2. Confirmar en navegador Cobros y Pagos, Análisis y Control (incl. los 4 ajustes) y el Ciclo de Vida de Períodos.
3. Fase 10 del plan del Asistente de IA (`SeguridadPrivacidadIaTest` y medición WAN).
4. Motor nativo de generación de imágenes sobre `GeneradorImagenIaInterface`.
5. UI de configuración de perfil docente para `docentes.area` y filtro «Semestre estudiante» en «Recaudo y Cartera por Grupo» (`[Diseño pendiente]`).
