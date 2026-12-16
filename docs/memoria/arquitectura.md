# Arquitectura
Última actualización: 2026-12-16

## Vista general
- Aplicación Laravel 12 + Livewire de página completa, Blade/Tailwind, PHP 8.2+ y Vite; no existe `routes/api.php` ni API REST visible.
- La lógica de notas, asistencia, actividades, estudiantes de grupo y el Asistente de IA docente está en `app/Services/` y `app/Services/Ia/`.
- Los paneles se separan por rol mediante el middleware `role` (`bootstrap/app.php`, `app/Http/Middleware/RoleMiddleware.php`).

## Dependencias PHP/Composer instaladas
- **Dependencias directas añadidas en `composer.json` / `composer.lock` (`package.json` sin cambios):**
  - `smalot/pdfparser` (`^2.15`, instalada `v2.15.0`): extracción de texto por página e inventario de imágenes (XObjects) en PDFs de Guías de Estudio sin OCR automático (`.docx` y `.pptx` se procesan con `ZipArchive` + `DOMDocument` nativo de PHP con bloqueo anti-XXE).
  - `barryvdh/laravel-dompdf` (`^3.1`, instalada `v3.1.2`): generación de PDFs independientes para borradores y publicaciones de talleres IA y vista previa/descarga PDF de Quizzes/Parciales con visuales SVG embebidos (`isRemoteEnabled => false`, `isPhpEnabled => false`, fuente `DejaVu Sans`, sin requerir `ext-gd` ni `ext-imagick`).
- **Dependencias transitivas añadidas en `composer.lock`:** `dompdf/dompdf` (`v3.1.6`), `dompdf/php-font-lib` (`1.0.2`), `dompdf/php-svg-lib` (`1.0.2`), `masterminds/html5` (`2.13.0`), `sabberworm/php-css-parser` (`v9.5.0`).
- **Instalación en nuevos entornos:** tras clonar o actualizar la rama, ejecutar `composer install` y `npm run build` (para compilar los estilos del asistente en `resources/css/app.css`).

## Carpetas relevantes
- `app/Livewire/Docente/`: dashboard, grupos, notas, asistencia, actividades, Guías de Estudio (`GuiasEstudio`, incluida vista integrada de temarios), Calendario (`Calendario`), Configuración (`ConfiguracionPonderaciones`), Quiz/Parciales (`QuizParciales`, `RevisionQuizParciales`, `MonitoreoQuizParciales`, `NotificacionesMonitoreo`) y Asistente IA (`AsistenteIa`).
- `app/Livewire/Estudiante/`: dashboard, notas, talleres, asistencia (`Asistencia`), Calendario (`Calendario`, solo lectura) y evaluaciones digitales (`EvaluacionesDigitales`: mantiene la lógica del intento y entrega filtros, `grupos`, `grupoSeleccionado`, `evaluaciones`, `detalle` e `intentoActual`, renderizado de `recurso_visual`, más señales de monitoreo y avisos de anulación/cancelación).
- `app/Livewire/Calendario/`: `NotificacionesCalendario` (campana global en `<header>` de ambos paneles y toasts automáticos del día al entrar en `top-24 right-5`, con `abrirToastEnCalendario()` para cerrar inmediatamente el toast y marcarlo leído al pulsar «Ver calendario»).
- `app/Services/`: `CalificacionesService`, `AsistenciasService`, `GrupoEstudiantesService`, `ActividadesService`, `PonderacionService`, `GuiaEstudioService`, `CalendarioService`, `CalendarioNotificacionService`, `EvaluacionesDigitalesService`, `RespuestasDigitalesService`, `CorreccionDigitalService`, `TrasladoNotaParcialService`, `MonitoreoDigitalService`.
- `app/Services/Ia/`: orquestación (`AsistenteOrquestadorService`, incluyendo `construirResumenAccionesConfirmadas()`), enrutamiento multi-proveedor (`EnrutadorProveedorIaService`, `Proveedores/{OpenAiCompatibleAdapter,OpenAiAdapter,DeepSeekAdapter,OpenRouterAdapter}`), límites/observabilidad (`ObservabilidadLimitesIaService`), anonimización (`AnonimizadorContextoIa`), contratos (`ProveedorIaInterface`, `EvaluadorPoliticaLimitesIaInterface`, `GeneradorImagenIaInterface`), DTOs, `ErrorProveedorIaException`, motor de herramientas allow-list (`RegistroHerramientasIa`, `EjecutorHerramientasIa`, **17 herramientas** en `Herramientas/Lectura/` y `Herramientas/Escritura/`, `Soporte/SoporteCalificacionAsistida`), y servicios de guías/PDF/visuales (`ExtractorGuiaEstudioService`, `TemarioGuiaEstudioService`, `GuiaEstudioPdfGeneratorService`, `VisualizacionPdfIaService`, `TallerPdfGeneratorService`, `EvaluacionDigitalPdfGeneratorService`).
- `app/Support/`: `CalendarioPresentacion` (formateo en español en `America/Bogota`, armado de grillas y clases Tailwind estáticas; `./app/Support/**/*.php` incluido en `tailwind.config.js`).
- `app/Database/`: `PostgresEmulatedConnection` y `PostgresFastConnector` (capa opcional de rendimiento para PostgreSQL, registrada en `app/Providers/AppServiceProvider.php`).
- `app/Models/`: modelos Eloquent del dominio (incluidos `GuiaEstudio`, `GuiaEstudioExtracto`, `GuiaEstudioTemario`, `CalendarioEvento`, `CalendarioNotificacion`, `IaConversacion`, `IaMensaje`, `IaAccionPendiente`, `IaConsumo` e `IaBorradorTaller`).
- `app/Http/Controllers/`: perfil, autenticación y visualización/descarga controlada de archivos y PDFs (`ActividadArchivoController`, `EstudianteActividadArchivoController`, `GuiaEstudioArchivoController`, `IaBorradorTallerArchivoController`, `EvaluacionDigitalPdfController`).
- `app/Console/Commands/` y `routes/console.php`: comandos programados y operativos, incluidos `guias:purgar-archivadas` (`PurgarGuiasArchivadasCommand`, diario), `guias:publicar-programadas` (`PublicarGuiasProgramadasCommand`, cada minuto), `calendario:enviar-notificaciones-dia` (`EnviarNotificacionesCalendarioDiaCommand`, cada hora) e `ia:reporte-consumo` (`ReporteConsumoIaCommand`).
- `resources/views/components/{docente,estudiante,calendario}/`: vistas Livewire con prefijo `⚡` (incluidas `docente/⚡asistente-ia.blade.php`, `⚡calendario.blade.php` y `calendario/⚡notificaciones-calendario.blade.php`); `resources/views/pdf/` contiene las plantillas DomPDF (`guia-estudio.blade.php`, `taller-borrador.blade.php`, `evaluacion-digital.blade.php`); `resources/views/layouts/` contiene los layouts.
- `resources/js/`: `app.js` y `guia-editor-imagenes.js` (`window.crearEditorConImagenes($wire, opciones)` + `window.crearEditorContenidoGuia($wire)` retrocompatible), editor visual compartido por Guías de Estudio, Quiz/Parciales (Paso 2) y borradores IA de Actividades que reemplaza bloques `visual-ia` y fotos subidas por fichas `(× imgN)` con galería de miniaturas y conversión client-side a JPEG (`#ffffff`, máx. 1400 px, calidad 0.88) para compatibilidad DomPDF sin `ext-gd`/`ext-imagick`.
- `config/ia.php`, `routes/web.php` y `routes/auth.php`: configuración IA y rutas; `database/migrations/` y `database/seeders/`: esquema y roles.

## Rutas principales
| Ámbito | Rutas | Control |
|---|---|---|
| Público | `/`, `/login`, `/register`, recuperación de contraseña | `routes/auth.php`, `resources/views/inicio.blade.php` |
| Autenticado | `/dashboard`, `/profile` | redirección por rol; `ProfileController` |
| Docente | `/docente/dashboard`, `/docente/grupos`, `/docente/grupo/{id}/notas`, `/docente/grupo/{id}/asistencia`, `/docente/grupo/{id}/asistencia/historial`, `/docente/actividades`, `/docente/grupo/{id}/actividades`, `/docente/actividad/{id}/archivo`, `/docente/borradores-talleres/{borrador}/ver`, `/docente/borradores-talleres/{borrador}/descargar`, `/docente/quizzes`, `/docente/quizzes/{evaluacionDigital}/pdf`, `/docente/quizzes/{evaluacionDigital}/pdf/descargar`, `/docente/quizzes/revision`, `/docente/quizzes/monitoreo`, `/docente/guias-estudio`, `/docente/guias-estudio/{guia}/temario`, `/docente/guias-estudio/{guia}/ver`, `/docente/guias-estudio/{guia}/descargar`, `/docente/configuracion`, `/docente/calendario` | `auth` + `role:docente` |
| Estudiante | `/estudiante/dashboard`, `/estudiante/notas`, `/estudiante/talleres`, `/estudiante/actividad/{actividad}/archivo`, `/estudiante/actividad/{actividad}/descargar`, `/estudiante/asistencia`, `/estudiante/evaluaciones-digitales`, `/estudiante/calendario` | `auth` + `role:estudiante` |

- El sidebar docente enlaza «Quiz / Parciales», «Guías de Estudio», «Calendario» y «Configuración»; `layouts/docente.blade.php` monta además `<livewire:docente.asistente-ia />` (exclusivo para docentes, 0 SQL al montar minimizado). El sidebar del estudiante enlaza «Evaluaciones» y «Calendario» (también en su barra móvil; «Guías de Estudio» y «Mensajes» siguen con `href="#"`). Ambos encabezados montan `<livewire:calendario.notificaciones-calendario />`.

## Roles y autorización
- `RoleSeeder` crea `Superadministrador`, `Administrativo`, `Docente` y `Estudiante` con `updateOrInsert`; el orden no garantiza IDs concretos.
- `RegisteredUserController` obtiene el ID de `Estudiante` dinámicamente con `Role::firstOrCreate` y crea el perfil en `estudiantes`.
- `GrupoEstudiantesService` identifica a los estudiantes por el nombre del rol (`Estudiante`), no por un ID fijo (2026-11-03).
- Solo existen rutas y vistas para docente y estudiante; no hay panel administrativo ni flujo de alta de docentes.
- `User` no implementa `MustVerifyEmail`; la verificación de correo está por decidir.

## Modelo de datos
| Tabla | Relación principal |
|---|---|
| `users` | pertenece a `roles`; tiene un `docente` o `estudiante` |
| `docentes` | pertenece a `users`; tiene muchos `grupos` |
| `estudiantes` | pertenece a `users`; muchos a muchos con `grupos` vía `grupo_estudiante` |
| `materias` | tiene muchos `grupos` |
| `grupos` | pertenece a `materia` y `docente`; tiene evaluaciones, asistencias y actividades |
| `evaluaciones` | pertenece a `grupo` y, opcionalmente, a `actividad`; tiene calificaciones |
| `calificaciones` | pertenece a `evaluacion` y `estudiante`; única por pareja |
| `asistencias` | pertenece a `grupo` y `estudiante`; única por grupo, estudiante y fecha |
| `actividades` | pertenece a `grupo`; tiene respuestas, una evaluación opcional y `es_individual` (`[Pendiente de migración]` `2026_12_16_000003`) con pivote `actividad_estudiante` |
| `actividad_estudiante` | pivote única (`actividad_id`, `estudiante_id`, `actividad_estudiante_unique`) para destinatarios individuales de `actividades` (`[Pendiente de migración]` `2026_12_16_000003`) |
| `actividad_respuestas` | pertenece a `actividad` y `estudiante`; única por pareja |
| `guias_estudio` | pertenece a `grupo` y `docente`; soporta archivo + hasta 10 enlaces (`enlaces` JSON), publicación programada (`envio_at`, `publicacion_programada`, `programada_at`), archivado/purga a 30 días, `contenido_documento` + `generada_por_ia` (`2026_12_15_000001`, aplicada) e `imagenes_adjuntas` JSON (`2026_12_16_000001`, aplicada) |
| `guia_estudio_estudiante` | pivote única (`guia_estudio_id`, `estudiante_id`) para destinatarios individuales de `guias_estudio` |
| `evaluaciones_digitales` | evaluaciones digitales por grupo; soporta `porcentaje`, `generada_por_ia`, preguntas con `recurso_visual` e `imagenes_adjuntas` JSON (`[Pendiente de migración]` `2026_12_16_000002`) |
| `calendario_eventos` | pertenece a `docente`; soporta `tipo` (`evento`, `importante`, `institucional`, `reunion`, `tutoria`, `taller`, `proyecto`, `actividad`, `quiz`, `parcial`), `alcance` (`grupos`, `todos_grupos`, `todos_alumnos`), `es_importante`, `notificar_el_dia`, `aviso_enviado_at` y `origen_tipo`/`origen_id` (`cal_eventos_origen_unique`) |
| `calendario_evento_grupo` | pivote única (`calendario_evento_id`, `grupo_id`, `cal_evento_grupo_unique`) para eventos con alcance `grupos` |
| `calendario_notificaciones` | pertenece a `user`; almacena avisos del día y de eventos creados por `origen_tipo` (`evento`, `evento_creado`, `taller`, `evaluacion_digital`, `evaluacion`) e idempotencia diaria (`cal_notif_unica_por_dia`) |
| `ia_conversaciones` | pertenece a `docente` (y `grupo` opcional); agrupa hilos del Asistente IA con estado activo/archivado y contador de mensajes |
| `ia_mensajes` | pertenece a `ia_conversaciones`; almacena turnos `user`/`assistant`/`tool` y metadatos de herramientas |
| `ia_acciones_pendientes` | pertenece a `ia_conversaciones` y `docente`; registra propuestas de escritura confirmables en 2 pasos con `idempotency_key` único (`ia_acc_idempotency_unique`) y auditoría |
| `ia_consumos` | pertenece a `docente` (`nullOnDelete` sobre conversación/mensaje); registra tokens, latencia, proveedor, modelo, fallback, costo real/estimado y estado por llamada |
| `guia_estudio_extractos` | relación 1:1 con `guias_estudio` (`guia_ext_guia_unique`); caché SHA-256 de texto paginado `[[PAGINA:N|IMAGENES:M]]` e inventario visual sin OCR automático |
| `guia_estudio_temarios` | relación 1:1 con `guias_estudio` (`guia_tem_guia_unique`); almacena el temario estructurado (hasta 24 unidades) solo para guías con documento |
| `ia_borradores_talleres` | pertenece a `docente` y `grupo` (`actividad_id` al publicar); separa borradores de talleres IA (`descripcion` breve, `contenido_documento`, `archivo_pdf` en disco privado `local`, más `imagenes_adjuntas`, `es_individual` y `estudiante_ids` en migración pendiente `2026_12_16_000003`) de `actividades` |
| `periodos_academicos` | sin relaciones; se usa el período `activo` al crear grupos |

- Un taller se vincula a su evaluación mediante `evaluaciones.actividad_id` (nullable y único); la nota vive en `calificaciones`, no en `actividad_respuestas`.
- `CalificacionesService::matrizNotas()` devuelve `null` cuando no existe fila de calificación, pero una fila existente con `nota = null` se muestra como `0` (defecto diagnosticado y no corregido, 2026-11-16); la definitiva excluye pendientes y muestra `—`.
- Verificado en solo lectura (2026-11-03): el ID 3 no existe en la base remota y no hay P1 duplicados por grupo; no se modificaron registros.

## Transacciones y archivos
- `GrupoActividades::crearActividad()` y `actualizarActividad()` usan `DB::transaction` para la actividad y su evaluación.
- `GrupoEstudiantes::crearNuevoGrupo()` no usa transacción: crea el grupo y luego inserta las evaluaciones iniciales P1–P4/A.
- `confirmarEliminacion()` borra relaciones, asistencias, calificaciones, evaluaciones y grupo, pero no archivos del disco.
- Actividades y entregas usan el disco `public` (`config/filesystems.php`); los archivos de actividades se sirven con control de propiedad en `ActividadArchivoController`.
- `GuiaEstudioService` gestiona en transacción las guías de estudio y su pivote `guia_estudio_estudiante`, almacena archivos (máx. 10 MB) bajo `guias_estudio/` en el disco `public` y limpia de forma segura los archivos anteriores al reemplazar, eliminar o purgar (> 30 días); `GuiaEstudioArchivoController` sirve archivos inline o redirige al primer enlace (`ver`) y permite descarga sanitizada (`descargar`) con `X-Content-Type-Options: nosniff` y validación de propiedad del docente (403 si es ajeno).
- La revisión docente traslada la nota digital a `calificaciones` tanto para Parciales P1–P4 como (desde el 2026-11-24) para Quizzes (`tipo = 'quiz'`) vinculados a su evaluación `tipo = 'personalizada'` del mismo grupo mediante `TrasladoNotaParcialService`, sin modificar `CalificacionesService` ni los porcentajes (excluye `A` y evaluaciones sin vínculo válido). No hay rutas ni migraciones nuevas para este traslado.
- `CalendarioService` ejecuta en `DB::transaction` únicamente cuando requiere sincronizar `calendario_evento_grupo` o eliminar un evento junto con sus notificaciones en `calendario_notificaciones`; `CalendarioNotificacionService::notificarEventoManualmente()` envuelve en transacción la inserción idempotente (`insertOrIgnore`) y la actualización de `aviso_enviado_at`. Al publicar borradores de talleres IA o evaluaciones digitales IA (`generada_por_ia = true`), `CalendarioService::registrarEventoDesdePublicacionIa()` registra de forma idempotente el evento (con `evento` por defecto si no se selecciona tipo y deduplicación en `agregarFuentesAcademicas()`) y `CalendarioNotificacionService::notificarNuevoEventoCalendarioDocente()` avisa al docente.
- Los borradores de talleres IA (`IaBorradorTaller` + `TallerPdfGeneratorService`) almacenan su PDF en el disco privado `local` (`ia_borradores_talleres/...pdf`) servido solo al docente propietario en estado `borrador` por `IaBorradorTallerArchivoController` (`Cache-Control: no-store, private`); al publicar mediante `ActividadesService::publicarBorradorEnActividades()`, el PDF se copia al disco `public` (`actividades/taller-ia-...pdf`), se borra el temporal privado y el estudiante accede por `EstudianteActividadArchivoController` con verificación de inscripción al grupo. Los PDFs de Quizzes/Parciales se generan bajo demanda en `EvaluacionDigitalPdfGeneratorService` y se sirven al docente propietario desde `EvaluacionDigitalPdfController` sin exponer `es_correcta`.
- `AppServiceProvider` registra el `RateLimiter::for('ia-docente')`, los singletons del módulo IA (`EnrutadorProveedorIaService` con `OpenAiAdapter`, `DeepSeekAdapter` y `OpenRouterAdapter`, `RegistroHerramientasIa` con **17 herramientas** allow-list, `ObservabilidadLimitesIaService`, `EjecutorHerramientasIa`) y los bindings `ProveedorIaInterface` → `EnrutadorProveedorIaService` y `GeneradorImagenIaInterface` → `VisualizacionPdfIaService`.
- Las imágenes adjuntas del editor visual (`guia-editor-imagenes.js`) se validan binariamente en servidor con `getimagesizefromstring()` y se almacenan únicamente en el disco privado `local` (`guias_estudio_imagenes/`, `evaluaciones_digitales_imagenes/` e `ia_borradores_talleres_imagenes/`), embebiéndose como data URI base64 al generar PDFs o al renderizar vistas autorizadas sin exponer rutas privadas.

## Base de datos y rendimiento (actualizado 2026-11-24)
- **Entorno medido en auditoría:** Laravel 12, PHP 8.2.12 ZTS (XAMPP Windows), `php artisan serve`, Supabase PostgreSQL 17.6 en Ohio (`us-east-2`), conexión Supavisor Session Mode (puerto 5432), esquema `portal_estudio` (28 tablas, 0 vistas, 0 rutinas).
- **Configuración de sesión y caché:** en `.env` local se activaron `SESSION_DRIVER=file` (`FileSessionHandler`) y `CACHE_STORE=file` (`FileStore`, `0` SQL a `sessions`); `QUEUE_CONNECTION=database` permanece sin cambios.
- **Capa de conexión PostgreSQL (`config/database.php` + `AppServiceProvider.php`):**
  - `app/Database/PostgresEmulatedConnection.php`: extiende `PostgresConnection` y sobrescribe `prepareBindings()` convirtiendo únicamente `bool` a `'true'`/`'false'` solo cuando `PDO::ATTR_EMULATE_PREPARES` está activo (evitando `SQLSTATE[42883]: operator does not exist: boolean = integer` sin alterar otros tipos ni el comportamiento estándar cuando está en `false`). Registrada con `Connection::resolverFor('pgsql', ...)` en `AppServiceProvider.php`, controlada por `DB_PGSQL_EMULATE_PREPARES` (defecto `false` en `config/database.php`, `true` solo en `.env` local).
  - `app/Database/PostgresFastConnector.php`: extiende `PostgresConnector` y se registra como `db.connector.pgsql` en `AppServiceProvider.php`. Cuando `DB_PGSQL_SEARCH_PATH_IN_DSN` (defecto `false`, `true` solo en `.env` local) está activo y el esquema es un identificador simple válido (`^[A-Za-z_][A-Za-z0-9_]*$`), añade `;options='--search_path=portal_estudio'` al DSN y omite el `SET search_path` redundante, conservando `search_path` intacto en `config/database.php` para `PostgresBuilder`/migraciones y `MonitoreoDigitalService`.
  - `DB_PGSQL_PERSISTENT` (defecto `false` en `config/database.php`, `true` solo en `.env` local con `php artisan serve`): habilita `PDO::ATTR_PERSISTENT`. Debe mantenerse en `false` en producción/multi-worker y usarse con prudencia en Apache XAMPP (`ThreadsPerChild 150`) por el límite `pool_size` de Supavisor Session Mode.
- **Caché de aplicación y memoización en Livewire (Fase 2, 2026-11-24):**
  - `RoleMiddleware`: caché local en archivo para el catálogo estático de roles (`role_id -> nombre`, omitida en pruebas unitarias).
  - `MonitoreoDigitalService::tablaLogsDisponible()`: cacheado en archivo fuera de pruebas unitarias; `resumenEstudiante()` acepta parámetro opcional `$intentoPrecargado`.
  - `NotificacionesMonitoreo`: usa `tablaLogsDisponible()`, caché de 15 s en `tieneEvaluacionEnCurso()` (invalidada al publicar en `QuizParciales`) y guarda `document.hidden` en el cliente.
  - `MonitoreoQuizParciales`: memoización privada por petición (`docente`, `gruposPropios`, `evaluaciones`, `estudiantes`) y `wire:poll.visible.5s`.
  - `RevisionQuizParciales`, `QuizParciales` y `EvaluacionesDigitales`: memoización por petición eliminando consultas duplicadas entre `mount()` y `render()` (`dup_extra = 0`), y guarda `document.hidden || consultandoEstado` en `EvaluacionesDigitales`.
  - `resources/views/layouts/docente.blade.php` (junto a `Dashboard` y `GrupoNotas`): el sidebar reutiliza `$docente->getRelation('grupos')` cuando ya está cargada en memoria.
- **Caché, consultas ligeras e interacciones en cliente en Calendario (2026-12-10):**
  - `CalendarioService::tablasDisponibles()` y `CalendarioNotificacionService::tablaDisponible()` cachean la existencia de tablas (en memoria por petición y en archivo), `CalendarioNotificacionService::debeSincronizarUsuario()` aplica TTL de 60 s en caché con invalidación global (`invalidarCacheSyncGlobal()`) al crear/editar/eliminar eventos de hoy, y `CalendarioPresentacion::subtituloPeriodoActivo()` cachea 5 min (`calendario_periodo_activo_label`).
  - `CalendarioService::obtenerDatosCalendarioParaDocente()` / `ParaEstudiante()` unifican rango visible + próximos 60 días en una sola pasada y `cargarGruposPorEvento()` consulta `calendario_evento_grupo` en una lectura ligera sobre los grupos en memoria (sin eager loading redundante); `CalendarioNotificacionService` añade `crearNotificacionParaEventoDeHoy()`, consolida `obtenerResumenParaUsuario()` a 1–2 consultas y resuelve `$user->estudiante` de forma perezosa solo si no es docente.
  - `Docente\Calendario` y `Estudiante\Calendario` almacenan el estado cargado en propiedades `#[Locked]` (`render()` = **0 SQL**; mutaciones actualizan memoria vía `normalizarEventoParaDocente()`), y en `⚡calendario.blade.php` la selección de día dentro del mismo mes/semana + `formTipo` / `formAlcance` del modal se ejecutan en cliente con Alpine.js (**0 ms, 0 peticiones HTTP**).

## Por confirmar
- Esquema remoto completo y diferencias heredadas de Supabase (p. ej., `evaluaciones.orden`); están aplicadas las migraciones hasta el commit `468d1bb`, más `2026_12_15_000001_add_contenido_documento_to_guias_estudio_table.php` (`[Reportado por el usuario]`) y `2026_12_16_000001_add_imagenes_adjuntas_to_guias_estudio_table.php` (`[Comprobado en base remota]`); quedan **pendientes de aplicar en Supabase** (`[Pendiente de migración]`, protegidas con guardas de esquema cacheadas) `2026_12_16_000002_add_imagenes_adjuntas_to_evaluaciones_digitales_table.php` y `2026_12_16_000003_add_imagenes_e_individuales_to_actividades_y_borradores_tables.php` (más `php artisan cache:clear` tras migrar).
- Reemplazo o extensión del motor temporal de generación de imágenes (`VisualizacionPdfIaService`) al motor nativo del modelo de producción sobre `GeneradorImagenIaInterface`.
- Estado de los duplicados P1 (verificado en solo lectura el 2026-11-03: ID 3 no existe) y definición de períodos académicos.
- Alcance del panel administrativo y de la verificación de correo.
