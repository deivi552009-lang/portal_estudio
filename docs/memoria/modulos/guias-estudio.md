# Guías de Estudio
Última actualización: 2026-12-14

## Qué hace
Permite al docente crear, editar en borrador, publicar (de forma inmediata o programada), archivar, restaurar y eliminar guías de estudio para sus grupos o para estudiantes individuales dentro de un grupo. Cada guía admite un archivo adjunto (hasta 10 MB) y hasta 10 enlaces externos `http`/`https`, combinables en una misma guía (`tipo_recurso`: `archivo`, `enlace` o `mixto`). Desde el 2026-12-13/14 integra además extracción en caché SHA-256 sin OCR automático (`guia_estudio_extractos`, lectura en 2 modos + inventario visual por página) y temarios estructurados persistidos (`guia_estudio_temarios`, hasta 24 unidades) con vista y edición integradas en `/docente/guias-estudio/{guia}/temario` exclusivamente para guías con documento.

## Archivos clave
- `database/migrations/2026_12_06_000001_create_guias_estudio_table.php`: tabla `guias_estudio`.
- `database/migrations/2026_12_06_000002_create_guia_estudio_estudiante_table.php`: tabla pivote `guia_estudio_estudiante` para guías individuales.
- `database/migrations/2026_12_06_000003_add_programacion_y_enlaces_to_guias_estudio_table.php`: columnas `envio_at`, `publicacion_programada`, `programada_at`, `enlaces` e índice `guias_estudio_programadas_idx`.
- `database/migrations/2026_12_13_000001_create_guia_estudio_extractos_table.php` (Batch 37) y `database/migrations/2026_12_13_000003_create_guia_estudio_temarios_table.php` (Batch 38): tablas `guia_estudio_extractos` (`guia_ext_guia_unique`) y `guia_estudio_temarios` (`guia_tem_guia_unique`).
- `app/Models/GuiaEstudio.php`: constantes de estado (`ESTADO_BORRADOR`, `ESTADO_PUBLICADA`, `ESTADO_ARCHIVADA`), tipo (`TIPO_ARCHIVO`, `TIPO_ENLACE`, `TIPO_MIXTO`), `DIAS_EXPIRACION_ARCHIVADA = 30`, `enlacesLista()`, `estaProgramada()`, `diasRestantesParaEliminacion()`, `scopeVisiblesParaEstudiante()`, y relaciones `extracto()` y `temario()` (`app/Models/GuiaEstudioExtracto.php`, `app/Models/GuiaEstudioTemario.php`).
- `app/Services/Ia/ExtractorGuiaEstudioService.php` y `app/Services/Ia/TemarioGuiaEstudioService.php`: extracción de texto paginado (`smalot/pdfparser` `v2.15.0` para PDF + `ZipArchive`/`DOMDocument` anti-XXE para `.docx`/`.pptx`, sin OCR automático, marcadores `[[PAGINA:N|IMAGENES:M]]`, Modo 1 lectura completa hasta `55.000` chars/bloque paginado y Modo 2 búsqueda temática/rango/índice) y gestión de temarios persistidos (solo documentos, hasta `MAX_UNIDADES = 24`).
- `app/Models/Grupo.php`, `app/Models/Docente.php`, `app/Models/Estudiante.php`: relación `guiasEstudio()`.
- `app/Services/GuiaEstudioService.php`: gestión transaccional, validación de archivo (máx. 10 MB en `public/guias_estudio/`) y hasta 10 enlaces `http`/`https`, edición exclusiva de borradores, archivado con `estado_anterior`, restauración, eliminación con limpieza segura en disco, `purgarArchivadasExpiradas()` (> 30 días) y `publicarProgramadasVencidas()`.
- `app/Console/Commands/PurgarGuiasArchivadasCommand.php` (`guias:purgar-archivadas`) y `app/Console/Commands/PublicarGuiasProgramadasCommand.php` (`guias:publicar-programadas`), programados en `routes/console.php` (diario y cada minuto, respectivamente).
- `app/Http/Controllers/GuiaEstudioArchivoController.php`: `ver` (inline con `X-Content-Type-Options: nosniff` o redirección segura al primer enlace) y `descargar` (nombre sanitizado con `nosniff`), ambos verificando propiedad del docente (403 si es ajeno).
- `app/Livewire/Docente/GuiasEstudio.php`: componente Livewire en `/docente/guias-estudio`; en `mount()` ejecuta `purgarArchivadasExpiradas()` y `publicarProgramadasVencidas()`, usa memoización por petición y propiedades críticas `#[Locked]`, filtros de materia, vista, estado y ventana de fecha, y modal en 2 paneles.
- `resources/views/components/docente/⚡guias-estudio.blade.php`: vista de dos columnas con panel izquierdo («Panel de control»), panel derecho («Guías de Estudio»), modales de confirmación para archivar/eliminar y modal «Subir guía de estudio» en 2 paneles.
- `routes/web.php`: rutas `docente.guias-estudio`, `docente.guias-estudio.temario` (`/docente/guias-estudio/{guia}/temario`, 2026-12-13), `docente.guias-estudio.ver` y `docente.guias-estudio.descargar` bajo `auth` + `role:docente`.
- `resources/views/layouts/docente.blade.php`: enlace del sidebar «Guías de Estudio» conectado a `route('docente.guias-estudio')` (`docente.guias-estudio*`).
- `tests/Feature/Docente/GuiasEstudioTest.php` (16 pruebas, 251 aserciones), `tests/Feature/Ia/ExtractorGuiaEstudioTest.php`, `tests/Feature/Ia/TemarioGuiaEstudioYRestauracionTest.php` y `tests/Feature/Ia/LecturaGuiasPorModosTest.php`.

## Tablas/modelos que usa
`guias_estudio`, `guia_estudio_estudiante`, `guia_estudio_extractos`, `guia_estudio_temarios`, `grupos`, `materias`, `docentes`, `estudiantes`, `users`. Modelos `GuiaEstudio`, `GuiaEstudioExtracto`, `GuiaEstudioTemario`.

## Flujo principal
1. Al montar `GuiasEstudio`, si existen la tabla y columnas, se purgan las guías archivadas con más de 30 días (`purgarArchivadasExpiradas()`) y se publican las programadas vencidas del docente (`publicarProgramadasVencidas()`).
2. El panel izquierdo («Panel de control») ofrece selector de materia en formato `Materia, Semestre N, Año, Día` (o `Sin día`), filtros `Todas las guías (N)`, `Guías individuales`, `Por temas` (A–Z) y `Por fecha` (reciente a antigua), estados `Publicadas`/`Borradores`/`Archivadas` con contadores y un cuadro informativo.
3. El panel derecho («Guías de Estudio») incluye el botón `Subir Guía`, un banner descartable `Consejos`, 4 tarjetas KPI (`Total de guías`, `Publicadas`, `Borrador`, `Última actualización` en `America/Bogota`) y el listado `Mis Guías de Estudio` con filtro `Ordenar por` (`Más recientes`, `Esta semana`, `Este mes`, `Todos`).
4. Cada fila del listado usa grilla fija de 4 columnas (`md:grid-cols-[minmax(0,1fr)_188px_116px_112px]`), muestra los enlaces como chips acortados a 22 caracteres con `title` de URL completa, botones visibles por iconos SVG (**Ver** en publicadas/archivadas; **Ver** + **Editar** en borradores/programadas) y menú **Más opciones (`⋮`)** con Descargar (si tiene archivo), Publicar (en borrador), Archivar (con modal advirtiendo eliminación tras 30 días), Restaurar (en archivadas) y Eliminar (con modal de confirmación).
5. El modal «Subir guía de estudio» tiene 2 paneles: a la izquierda nombre, grupo (`Materia, Semestre N, Año, Día`), tema, fecha/hora de envío predeterminadas en `America/Bogota`, switch «Programar publicación» con fecha/hora futuras, descripción, archivo y hasta 10 enlaces (`+ Añadir otro enlace`); a la derecha destinatarios del grupo, casilla «Seleccionar estudiantes individualmente», buscador por nombre/correo, contador dinámico y avatares con iniciales; en el footer `Cancelar`, `Guardar borrador` y `Publicar guía`.
6. **Temario integrado y lectura IA (2026-12-13/14):** cada guía con documento ofrece el botón dedicado «Ver temas» (separado de «Ver guía») que abre `/docente/guias-estudio/{guia}/temario` dentro de `GuiasEstudio` (con guarda `Schema::hasTable('guia_estudio_temarios')`), permitiendo ver/editar hasta 24 unidades (`+ Agregar unidad`, `Guardar cambios`, `Cancelar`), regenerar con el Asistente IA o lanzar «Crear taller desde temario» / «Crear parcial / quiz». Las guías compuestas solo de videos/enlaces sin archivo no admiten temario persistido.

## Estado
**Implementado (panel docente).** Migraciones aplicadas en PostgreSQL/Supabase (Batches 32 y 33 para Guías; Batches 37 y 38 para `guia_estudio_extractos` y `guia_estudio_temarios`), pruebas en verde (`GuiasEstudioTest`, `ExtractorGuiaEstudioTest`, `TemarioGuiaEstudioYRestauracionTest` y `LecturaGuiasPorModosTest`) y confirmado por el usuario. El apartado del estudiante aún no está implementado (`resources/views/layouts/estudiante.blade.php` conserva `href="#"`).

## Puntos delicados o reglas que no se deben romper
- Solo se pueden editar guías en estado `borrador`; las publicadas y archivadas no son editables.
- El acceso a `GuiaEstudioArchivoController::ver` y `descargar` y todas las operaciones de `GuiaEstudioService` validan propiedad del docente autenticado (403 o `AuthorizationException` para guías o grupos ajenos).
- Los archivos se guardan únicamente bajo `guias_estudio/` en el disco `public` (máx. 10 MB; extensiones `pdf`, `doc`, `docx`, `ppt`, `pptx`, `xls`, `xlsx`, `txt`) y se limpian del disco solo dentro de `guias_estudio/` sin `..` al reemplazar o eliminar.
- Los enlaces aceptan exclusivamente esquemas `http://` y `https://` (máximo 10 por guía, hasta 1000 caracteres cada uno).
- Al archivar una guía se guarda `estado_anterior` y se desactiva `publicacion_programada`; al restaurar vuelve a `estado_anterior` y la purga automática elimina las archivadas con más de 30 días (`DIAS_EXPIRACION_ARCHIVADA = 30`).
- `scopeVisiblesParaEstudiante()` incluye `publicada` y programadas ya vencidas (`programada_at <= now()`), respetando si la guía es grupal (`es_individual = false`) o asignada por pivote (`guia_estudio_estudiante`).

## Hallazgos clasificados
- **[Verificado en código] [Comprobado localmente] [Comprobado en base remota] [Reportado por el usuario]** Apartado docente «Guías de Estudio» implementado, con migraciones aplicadas en PostgreSQL/Supabase (Batches 32 y 33), `GuiasEstudioTest` **16 passed (251 assertions)** y confirmado por el usuario en el navegador el 2026-12-07.
- **[Verificado en código] [Comprobado localmente] [Comprobado en base remota]** Extracción paginada sin OCR automático (`guia_estudio_extractos`, Batch 37, lectura en 2 modos + inventario visual) y vista integrada de temarios persistidos (`guia_estudio_temarios`, Batch 38, `/docente/guias-estudio/{guia}/temario`, solo documentos, hasta 24 unidades) implementados y probados el 2026-12-13/14 (`ExtractorGuiaEstudioTest`, `TemarioGuiaEstudioYRestauracionTest`, `LecturaGuiasPorModosTest`).
- **[Diseño pendiente]** Apartado estudiantil de «Guías de Estudio» aún no implementado (`resources/views/layouts/estudiante.blade.php` mantiene `href="#"`); en el modelo existe `scopeVisiblesParaEstudiante()` y la relación `Estudiante::guiasEstudio()`.

## Por confirmar
- Alcance, diseño e interfaz del apartado de «Guías de Estudio» para el panel del estudiante (`resources/views/layouts/estudiante.blade.php` mantiene `href="#"`).
