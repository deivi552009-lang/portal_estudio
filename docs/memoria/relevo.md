# Relevo — Sin tarea en curso
Última actualización: 2026-12-27

## Estado actual
**Sin tarea en curso.** Bloque implementado, cerrado e integrado en `main` el 2026-12-27 (excluyendo `.env.example`). Detalle completo en `[[bitacora/2026-12-27]]`, `[[modulos/cobros-y-pagos]]` y `[[modulos/periodos-academicos]]`.

## Resumen de cierre (2026-12-27)
- Implementados desde `29bd8e6`: **Cobros y Pagos** (`/docente/cobros-pagos`), **Análisis y Control** (`/docente/cobros-pagos/analisis`), **Configuración de Períodos y Calendario** (`/docente/configuracion/periodos`), ajustes en **Grupos** (`Ciclo académico`, `aula`, regla de matrícula con Cobros activo), **Ciclo de Vida de Períodos** (cierre lógico con `periodo_cierre_actas`, nivelaciones independientes, reactivación autónoma en Docente Independiente, filtros Año/Ciclo, horas por sesión en Asistencia, importación de estructura sin alumnos ni horas), **rutas sin 404** (`/docente/notas`, `/docente/asistencia`, `/docente/asistencia/historial`), **limpieza de Calendario por ciclo** y **`DESTINATARIO_TODOS_GRUPOS`** en Reportes.
- Verificaciones: suite completa previa **899 passed (9443 assertions)** en `107.40s`, `CicloVidaPeriodoUiTest` **6 passed (52 assertions)** (2 casos añadidos), Pint en verde, `npm run build` exitoso (`1.70s`) y `php artisan optimize:clear` ejecutado.

## Próximos pendientes reales
1. Confirmar/aplicar en PostgreSQL/Supabase `database/migrations/2026_12_27_000002_add_ciclo_vida_periodos_schema.php` + `php artisan cache:clear` (`2026_12_16_000002..2026_12_27_000001` reportadas como aplicadas `[Reportado por el usuario]`).
2. Confirmar en navegador Cobros y Pagos, Análisis y Control y el Ciclo de Vida de Períodos.
3. Fase 10 del plan del Asistente de IA (`SeguridadPrivacidadIaTest` y medición WAN).
4. Motor nativo de generación de imágenes sobre `GeneradorImagenIaInterface`.
5. UI de configuración de perfil docente para `docentes.area` (`[Diseño pendiente]`).
