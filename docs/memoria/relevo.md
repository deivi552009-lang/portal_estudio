# Relevo — Sin tarea en curso (2026-12-16, integrado en `main`)
Última actualización: 2026-12-16

## Estado actual del relevo
- **Sin tarea técnica en curso.** Todo el bloque acumulado del **2026-12-15 y 2026-12-16** (8 hitos sobre el commit previo `468d1bb`) quedó implementado, probado, documentado en `docs/memoria/` (`[[bitacora/2026-12-16]]`) e **integrado en `main`**, **excluyendo `.env.example`** por decisión del usuario.
- **Verificación en local:**
  - `php artisan test` (SQLite en memoria): **774 passed (6948 assertions)** en `91.13s`.
  - `vendor/bin/pint --test`: **passed**.
  - `npm run build`: **exitoso** (`1.65s`).

## Migraciones en PostgreSQL/Supabase
- **Aplicadas en este bloque:**
  - `database/migrations/2026_12_15_000001_add_contenido_documento_to_guias_estudio_table.php` — `[Reportado por el usuario]`.
  - `database/migrations/2026_12_16_000001_add_imagenes_adjuntas_to_guias_estudio_table.php` — `[Comprobado en base remota]`.
- **Pendientes por ejecutar en PostgreSQL/Supabase (`[Pendiente de migración]`, NO ejecutadas por indicación explícita del usuario; código protegido con guardas de esquema cacheadas):**
  1. `database/migrations/2026_12_16_000002_add_imagenes_adjuntas_to_evaluaciones_digitales_table.php` (`evaluaciones_digitales.imagenes_adjuntas` JSON nullable, reversible).
  2. `database/migrations/2026_12_16_000003_add_imagenes_e_individuales_to_actividades_y_borradores_tables.php` (`ia_borradores_talleres.imagenes_adjuntas`, `es_individual`, `estudiante_ids`; `actividades.es_individual`; tabla pivote `actividad_estudiante` con índice único `(actividad_id, estudiante_id)`, reversible).
  - Tras aplicar ambas migraciones en Supabase, ejecutar `php artisan cache:clear` para invalidar las guardas de esquema cacheadas.

## Siguientes pasos al retomar
1. Aplicar en PostgreSQL/Supabase las 2 migraciones pendientes (`2026_12_16_000002` y `2026_12_16_000003`) + `php artisan cache:clear` cuando el usuario lo autorice.
2. **Fase 10 del plan del Asistente de IA:** auditoría integral de seguridad y privacidad (`SeguridadPrivacidadIaTest`) y medición de rendimiento WAN.
3. **Motor nativo de generación de imágenes:** conectar el motor nativo del modelo de producción sobre `GeneradorImagenIaInterface` en reemplazo o complemento del motor vectorial SVG `VisualizacionPdfIaService`.

## Últimos cierres registrados
- **2026-12-16 (integrado en `main`):** 8 hitos del bloque 2026-12-15/2026-12-16 — CRUD de Guías PDF IA (17 herramientas) + temario automático, OpenAI `gpt-6-luna` (`OpenAiAdapter`) con respaldo `deepseek`, prevención de duplicados + edición de guías publicadas en el mismo registro, UX optimista/autoajustable del chat IA, sincronización en tiempo real por eventos Livewire en 6 secciones docentes, editor visual de imágenes sin código crudo (`guia-editor-imagenes.js`) en Guías de Estudio, Parciales/Quiz (Paso 2 + estudiante + PDF) y Actividades (panel flotante 2 columnas para borradores IA, destinatarios individuales y solo lectura de PDF/fecha en publicadas). Detalle completo en `[[bitacora/2026-12-16]]`.
- **2026-12-14 (commit `468d1bb`):** Integración en `main` del Asistente de IA docente (Fases 1–9 + ajustes post-Fase 9, excluyendo `.env.example`). Detalle en `[[modulos/asistente-ia]]` y `[[bitacora/2026-12-14]]`.
