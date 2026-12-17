# Relevo — Sin tarea en curso
Última actualización: 2026-12-16

## Estado actual del relevo
- **Sin tarea en curso.** El segundo bloque del **2026-12-16** (Pie de layouts con menú flotante + Configuración de Inasistencias + Módulo completo de Reportes Estudiante/Docente + deduplicación docente/estudiante + `docentes.area`) quedó cerrado, verificado e **integrado en `main`** (excluyendo `.env.example`).

## Migraciones en PostgreSQL/Supabase
- **Reportadas como aplicadas en el cierre de este bloque (`[Reportado por el usuario]`):**
  - `database/migrations/2026_12_16_000004_create_configuracion_inasistencias_table.php` (`configuracion_inasistencias`, 1 registro único por `docente_id`).
  - `database/migrations/2026_12_16_000005_create_reportes_estudiantes_table.php` (`reportes_estudiantes`).
  - `database/migrations/2026_12_16_000006_create_reportes_docentes_table.php` (`reportes_docentes` + `reporte_docente_lecturas` con índice único `(reporte_docente_id, estudiante_id)`).
  - `database/migrations/2026_12_16_000007_add_area_to_docentes_table.php` (`docentes.area` `string(120)` nullable).
- **Aplicadas previamente:**
  - `database/migrations/2026_12_15_000001_add_contenido_documento_to_guias_estudio_table.php` (`[Reportado por el usuario]`).
  - `database/migrations/2026_12_16_000001_add_imagenes_adjuntas_to_guias_estudio_table.php` (`[Comprobado en base remota]`).
- **Pendientes por ejecutar en PostgreSQL/Supabase (`[Pendiente de migración]`, del bloque anterior; código protegido con guardas de esquema cacheadas):**
  1. `database/migrations/2026_12_16_000002_add_imagenes_adjuntas_to_evaluaciones_digitales_table.php` (`evaluaciones_digitales.imagenes_adjuntas` JSON nullable, reversible).
  2. `database/migrations/2026_12_16_000003_add_imagenes_e_individuales_to_actividades_y_borradores_tables.php` (`ia_borradores_talleres.imagenes_adjuntas`, `es_individual`, `estudiante_ids`; `actividades.es_individual`; tabla pivote `actividad_estudiante` con índice único `(actividad_id, estudiante_id)`, reversible).
  - Tras aplicar las migraciones pendientes en Supabase, ejecutar `php artisan cache:clear` para invalidar las guardas de esquema cacheadas.

## Siguientes pasos al retomar
1. Aplicar en PostgreSQL/Supabase las 2 migraciones pendientes (`2026_12_16_000002` y `2026_12_16_000003`) + `php artisan cache:clear` cuando el usuario lo autorice.
2. **Fase 10 del plan del Asistente de IA:** auditoría integral de seguridad y privacidad (`SeguridadPrivacidadIaTest`) y medición de rendimiento WAN.
3. **Motor nativo de generación de imágenes:** conectar el motor nativo del modelo de producción sobre `GeneradorImagenIaInterface` en reemplazo o complemento del motor vectorial SVG `VisualizacionPdfIaService`.
4. **UI de configuración de perfil docente (`docentes.area`):** formulario en el perfil del docente para configurar su área académica (`[Diseño pendiente]`, columna ya aplicada `[Reportado por el usuario]`).

## Últimos cierres registrados
- **2026-12-16 (segundo bloque, integrado en `main`):** Nuevo pie de `layouts/docente.blade.php` y `layouts/estudiante.blade.php` con menú flotante de configuración (`bg-white`, `72px`), apartado `/docente/configuracion/inasistencias`, módulo bidireccional completo de Reportes (`/estudiante/reportes` y `/docente/reportes`, deduplicación docente con `docentes.area` y selector individual multi-selección, actualización automática de `asistencias` a `excusa`, soportes protegidos con `nosniff`, badges reactivos y toasts `NotificacionesReportes`). Pruebas: `ConfiguracionInasistenciasTest` (8), `ReporteEstudianteServiceTest` (6), `ReportesEstudiantesTest` (8), `CentroReportesDocenteTest` (6) y suite completa **802 passed (7809 assertions)** en `78.17s`. Detalle en `[[modulos/reportes]]` y `[[bitacora/2026-12-16]]`.
- **2026-12-16 (primer bloque, integrado en `main`):** 8 hitos sobre Guías PDF IA (17 herramientas) + temario automático, OpenAI `gpt-6-luna`, prevención de duplicados + edición de guías publicadas, UX optimista del chat IA, sincronización en vivo en 6 secciones docentes, editor visual de imágenes (`guia-editor-imagenes.js`) en Guías/Quiz/Actividades y panel flotante + individuales en Actividades (`774 passed`). Detalle en `[[bitacora/2026-12-16]]`.
- **2026-12-14 (commit `468d1bb`):** Integración en `main` del Asistente de IA docente (Fases 1–9 + ajustes post-Fase 9, excluyendo `.env.example`). Detalle en `[[modulos/asistente-ia]]` y `[[bitacora/2026-12-14]]`.
