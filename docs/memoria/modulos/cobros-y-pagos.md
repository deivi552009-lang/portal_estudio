# Cobros y Pagos (y Análisis y Control)
Última actualización: 2026-12-29

## Qué hace
Permite al docente gestionar de forma opcional la cartera académica (`/docente/cobros-pagos`): configurar tarifas y conceptos (incluidas cuotas y dependencia de concepto base), administrar descuentos y becas independientes y simultáneos, registrar pagos manuales con recibo PDF y correo opcional, consolidar deudores por estudiante y consultar el subapartado analítico **«Análisis y Control»** (`/docente/cobros-pagos/analisis`) con KPIs, gráficos interactivos, mora por antigüedad, comparativa de semestres y resumen ejecutivo con IA.

## Archivos clave
- **Migraciones:**
  - `database/migrations/2026_12_21_000001_create_cobros_y_pagos_tables.php`: tablas `configuracion_cobros`, `tarifas_cobro`, `descuentos_cobro`, `cobros_estudiantes`, `pagos_cobro` y `cobros_notificaciones` (`[Reportado por el usuario]` como aplicada).
  - `database/migrations/2026_12_21_000002_add_matricula_distribucion_columns_to_cobros_estudiantes_table.php`: `distribuir_en_mensualidades`, `saldo_matricula_pendiente_distribuir` y `cuota_matricula_incluida` en `cobros_estudiantes`.
  - `database/migrations/2026_12_22_000001_add_tarifa_origen_id_to_tarifas_cobro_table.php`: `tarifas_cobro.tarifa_origen_id` (`nullOnDelete`).
  - `database/migrations/2026_12_22_000002_update_descuentos_cobro_for_becas_and_null_on_delete.php`: `descuentos_cobro.tarifa_cobro_id` nullable con `nullOnDelete()`, `es_beca`, `estudiante_id` e índice `desc_cobro_doc_beca_est_idx`.
  - `database/migrations/2026_12_22_000003_add_fechas_inicio_y_financiamiento_cobros.php`: `tarifas_cobro.fecha_inicio_pagos` y tabla `cobros_preferencias_estudiantes` (`financiar_a_meses`, único `(docente_id, estudiante_id)`).
  - `database/migrations/2026_12_22_000004_add_beca_breakdown_to_pagos_cobro_table.php`: `pagos_cobro.beca_cobro_id` y `beca_aplicada_monto`.
  - `database/migrations/2026_12_23_000001_create_informes_financieros_table.php`: tabla `informes_financieros`.
  - `database/migrations/2026_12_26_000002_add_periodo_y_alerta_mes_siguiente_to_tarifas_cobro_table.php`: `tarifas_cobro.periodo_id` (FK nullable a `periodos`, `nullOnDelete`) e `iniciar_alertas_mes_siguiente` (boolean default `true`).
  - `database/migrations/2026_12_27_000003_create_programas_table_and_links.php`: añade `tarifas_cobro.programa_id` (FK nullable a `programas`, `nullOnDelete`) junto con `programas` y `programa_estudiantes` (`[Comprobado en base remota]`).
  - Las migraciones previas fueron reportadas como aplicadas en PostgreSQL/Supabase (`[Reportado por el usuario]`).
- **Modelos:** `ConfiguracionCobro`, `TarifaCobro`, `DescuentoCobro`, `CobroEstudiante`, `PagoCobro`, `CobroNotificacion` e `InformeFinanciero`. Relaciones en `Docente`, `Estudiante` y `Periodo`.
- **Servicios y soporte:**
  - `app/Services/CobrosService.php`: guardas de esquema cacheadas (`columnasDistribucionDisponibles()`, `columnaTarifaOrigenDisponible()`, `columnasBecasDisponibles()`, `columnasBecaEnPagosDisponibles()`, `columnasPeriodoYAlertaMesSiguienteDisponibles()`), lógica de tarifas, becas/descuentos, distribución de matrícula, `estudianteEstaMatriculado()` con filtro opcional por `periodo_id`, `resolverPeriodoIdDeTarifa()`, `resolverEstadoConsolidadoEstudiante()`, `registrarPagoManual()`, `cargarResumenEstudiante()` (con `$periodoId` opcional) y `eliminarPago()`.
  - `app/Support/CobrosPresentacion.php`: formato COP (`formatearCop()`, `formatearCopCorto()`), conversión a texto (`montoEnLetras()`), etiquetas de tipos/alcances/frecuencias/métodos y badges de estado (`Al día`, `En mora`, `En espera`, `Abono`, `Pendiente`).
  - `app/Services/ReciboCobroPdfService.php` y `resources/views/pdf/recibo-cobro.blade.php`: comprobantes PDF y datos de vista previa (`prepararDatosVista()`) con programa/curso, duración y nivel, tipo de pago, valor en cifra y letras, desglose explícito de **Beca** y **Descuento** (`No aplica` si no tiene) y asignaturas ocultas en pagos de matrícula (visibles en semestre/mensualidad).
  - `app/Services/AnalisisCobrosService.php`: `listarCiclosFinancierosDocente()` (claves `periodo:{id}` y aislamiento por ciclo), KPIs, evolución mensual↔semanal, dona SVG, ranking de grupos con filtros independientes (`grupos_filtros`), mora por antigüedad, comparativa de semestres y resumen IA anonimizado vía `EnrutadorProveedorIaService` con fallback determinista.
  - `app/Services/InformeFinancieroExportService.php` y `resources/views/pdf/informe-financiero.blade.php`: exportación PDF (DomPDF), XLSX OOXML nativo (`ZipArchive`), CSV UTF-8 BOM anti-inyección de fórmulas y CSV de comparativa.
- **Controladores y correos:**
  - `app/Http/Controllers/CobroReciboController.php`: `ver`, `descargar`, `verSoporte` y `descargarSoporte` (`docente.cobros.recibo.*`, `docente.cobros.soporte.*`, `estudiante.cobros.recibo.*`).
  - `app/Http/Controllers/InformeFinancieroController.php`: `ver` y `descargar` en disco privado `local` con `nosniff`, `no-store, private` y validación `docente_id`.
  - `app/Mail/ReciboPagoMail.php` (`resources/views/emails/recibo-pago.blade.php`) e `app/Mail/InformeFinancieroMail.php` (`resources/views/emails/informe-financiero.blade.php`).
- **Livewire y vistas:**
  - `app/Livewire/Docente/CobrosPagos.php` + `resources/views/components/docente/⚡cobros-pagos.blade.php`.
  - `app/Livewire/Docente/AnalisisControl.php` + `resources/views/components/docente/⚡analisis-control.blade.php`.
  - `app/Livewire/Cobros/NotificacionesCobros.php` + `resources/views/components/cobros/⚡notificaciones-cobros.blade.php` (alertas en `layouts/estudiante.blade.php`).
- **Pruebas:** `CobrosServiceTest`, `CobrosPagosTest`, `AnalisisCobrosServiceTest`, `AnalisisControlTest` (12 pruebas, incluye 4 nuevas de acoplamiento, ciclos y filtros) y `tests/Feature/Services/ReciboCobroPdfTest.php` (**4 passed**).

## Tablas/modelos que usa
`configuracion_cobros`, `tarifas_cobro`, `descuentos_cobro`, `cobros_estudiantes`, `pagos_cobro`, `cobros_notificaciones`, `cobros_preferencias_estudiantes`, `informes_financieros`, además de `periodos`, `grupos`, `estudiantes`, `docentes` y `calendario_eventos`.

## Reglas y flujo principal
- **Activación opcional:** `configuracion_cobros.modulo_activo` inicia en `false`; desactivado no genera cobros ni permite registrar pagos. Al activarlo sin tarifas tampoco genera cargos.
- **Tarifas y cuotas:** en **Diplomado** (y cuotas de Derechos de Grado / Otro) soporta switch `Activar pago a cuotas` (ON por defecto en Diplomado) con frecuencia (`Semanal`, `Quincenal`, `Mensual`) y cuotas (`2`–`12`). `Mensualidad` reemplaza el valor total por **Concepto base** (`tarifa_origen_id`), dividiendo el monto entre las cuotas con ajuste de residuo en la última y recalculando al editar el origen.
- **Vínculo con períodos y alertas:** selector `Ciclo / Período activo` (`tarifas_cobro.periodo_id`) con herencia de fechas desde `matricula_inicio`/`matricula_fin` y `clases_inicio`/`clases_fin`; switch `Iniciar alertas de pagos el siguiente mes` (`iniciar_alertas_mes_siguiente`, ON por defecto); sincronización de vencimientos mensuales en `calendario_eventos` (`cobro_mensualidad_cuota_*`, `TIPO_IMPORTANTE`, solo lectura).
- **Fechas de inicio/fin y estado `En espera`:** `tarifas_cobro.fecha_inicio_pagos` y `fecha_limite` (heredadas por Mensualidad desde su concepto base). Antes de `fecha_inicio_pagos` los cobros quedan `en_espera` y no emiten recordatorios automáticos.
- **Descuentos y becas independientes y simultáneos:** modal «Descuentos y becas» con pestañas separadas (`Descuentos` | `Becas`), buscador de estudiantes en Becas (`id="beca-buscar-estudiante"`), preservación al eliminar tarifas (`nullOnDelete()`), herencia de becas sobre **Contado** en cuotas de **Mensualidad** y aplicación simultánea independiente (`aplicarBeca` y `aplicarDescuento`) guardando el desglose en `pagos_cobro.beca_cobro_id`/`beca_aplicada_monto` y mostrándolo por separado en recibo PDF y UI.
- **Regla de matrícula previa y distribución (estricta por ciclo):** no se permiten pagos de mensualidad/diplomado/derechos de grado/otro ni contado sin matrícula previa en el **mismo ciclo** (`periodo_id` resuelto en `CobrosService::resolverPeriodoIdDeTarifa()` y validado en `estudianteEstaMatriculado()`, `registrarPagoManual()` y `cargarResumenEstudiante()`, recibiendo `$this->periodoFiltroIdInt()` desde `CobrosPagos`). En abono parcial de matrícula se puede activar **Distribuir saldo restante en mensualidades**; el saldo se suma al cobro de **Contado**, se divide entre cuotas pendientes de **Mensualidad** y mantiene visible la matrícula distribuida como pagable por aparte sin duplicar totales ni `saldo_pendiente`. Al pagarla por aparte se descuenta automáticamente de Contado y Mensualidades pendientes.
- **Financiamiento y tabla de deudores:** switch **«Financiar a meses»** por estudiante (`cobros_preferencias_estudiantes`). La tabla «Estado de Cuenta y Control de Deudores» consolida 1 fila por estudiante con estados `En espera`, `Al día`, `Abono`, `En mora` o `Pendiente`, menú de acciones (`Pagar`, `Recordar` si está en mora y `Detalles de pago`).
- **Eliminación de pagos:** botón **«Eliminar»** en Historial de pagos con confirmación modal que ejecuta `CobrosService::eliminarPago()` en transacción: borra el pago y sus notificaciones, elimina soporte en disco `public`, revierte descuentos/becas, saldos y distribución de matrícula sobre Contado/Mensualidad y limpia cobros opcionales sin otros pagos.
- **Excepción en período cerrado:** cuando un período está cerrado en solo lectura, Cobros y Pagos bloquea la creación/edición de tarifas, descuentos, becas y nuevos cargos, pero **sí permite** ejecutar `registrarPagoManual()` sobre `cobro_estudiante_id` existentes para recaudar saldos pendientes.
- **Análisis y Control (`/docente/cobros-pagos/analisis`):** 4 KPIs (`Ingresos Recaudados` con sparkline, `Por Vencer`, `Cartera y Mora`, `Arqueo por Medio de Pago`), gráfico interactivo mensual↔semanal con `Meta Mes`, dona SVG por concepto/medio, ranking de grupos, mora por antigüedad (`1–15`, `16–30`, `+30`) con `Pagar` (preseleccionando estudiante y cobro) y `Recordar`, comparativa de semestres/meses/fechas, resumen ejecutivo IA (con fallback determinista) y gestión de informes guardados (PDF/XLSX/CSV y envío por correo). Desde el segundo bloque del 2026-12-27 (desde `1b85a5e`, integrado en `main`):
  - **Sincronización y aislamiento por ciclo:** `AnalisisControl::mount()` sincroniza con `ContextoPeriodoDocenteService` (`periodo:{id}`) y `AnalisisCobrosService::listarCiclosFinancierosDocente()` aísla KPIs, pagos, cobros y opciones de grupos por ciclo.
  - **Dependencia de `modulo_activo`:** si `configuracion_cobros.modulo_activo` está en `false`, `AnalisisControl` desactiva acciones y selector superior, muestra estado **«Análisis y Control desactivado»** con CTA **«Ir a Cobros y Pagos»**, y el sidebar (`layouts/docente.blade.php`) atenúa el enlace y muestra el badge **`Inactivo`**.
  - **Selector superior agrupado:** lista ciclos agrupados en `Ciclos activos` por defecto y `Ciclos desactivados (histórico)`.
  - **Filtros independientes en «Recaudo y Cartera por Grupo»:** selectores de **Año** (`gruposFiltroAnio`), **Ciclo** (`gruposFiltroCiclo`) y **«Semestre estudiante (Próx.)»** visible pero deshabilitado hasta implementar semestre del estudiante (`[Diseño pendiente]`).

## Actualización 2026-12-29 (Programas, recibo enriquecido, matrícula y caché)
- **Integración con Programas y Cursos:** al crear o editar un programa con `valor_cop > 0`, `ProgramaService::sincronizarTarifaDePrograma()` sincroniza automáticamente su tarifa en `tarifas_cobro` aislada por `periodo_id` (`tarifas_cobro.programa_id`). En matrícula (`CobrosPagos` / `CobrosService`) se permite seleccionar programa/curso y nivel de ciclo (semestre/trimestre/cuatrimestre) asociado al estudiante (omitido en cursos cortos), guardado en `programa_estudiantes`.
- **Recibo PDF y modal de vista previa enriquecidos:** `CobrosPresentacion::montoEnLetras()` + `ReciboCobroPdfService::prepararDatosVista()` (helpers `formatearEtiquetaBeneficio()`, `resolverDatosProgramaPago()`, `resolverPeriodoIdParaAsignaturas()`, `formatearAsignaturasEstudiante()`), `resources/views/pdf/recibo-cobro.blade.php`, `CobrosPagos` y `⚡cobros-pagos.blade.php`. Muestran programa/curso, duración y nivel, tipo de pago, valor pagado en cifra y en letras, desglose explícito de beca y descuento (`No aplica` si no tiene) y ocultan asignaturas en pagos de matrícula (las muestran en semestre/mensualidad).
- **Rendimiento y toasts:** caché/memoización añadida en `CobrosService` y `AnalisisCobrosService`, y `<x-toast-flash />` integrado en `⚡cobros-pagos.blade.php` y `⚡analisis-control.blade.php`.

## Estado
**Implementado y verificado (incl. bloque `2026-12-29`).** `2026_12_27_000003` aplicada en Supabase (`[Comprobado en base remota]`); migraciones previas reportadas aplicadas (`[Reportado por el usuario]`). Pendiente confirmación visual en navegador del flujo completo, recibo PDF y los 4 ajustes de «Análisis y Control».

## Puntos delicados o reglas que no se deben romper
- Mantener `modulo_activo = false` por defecto y las guardas de esquema cacheadas en `CobrosService` y `AnalisisCobrosService`.
- No duplicar `POR RECAUDAR`, `saldo_pendiente` ni `Estado de Cuenta` al mantener visible la matrícula distribuida pagable por aparte ni entre concepto base y mensualidad dependiente.
- En períodos cerrados, no bloquear `registrarPagoManual()` sobre cobros existentes; bloquear solo configuración (tarifas, descuentos, becas) y creación de nuevos cargos.
- En `AnalisisCobrosService`, `construirDatosInforme()` es la fuente única para los conteos filtrados enviados a exportación (`AnalisisControl::adaptarDatosParaExportService()`).

## Por confirmar
- Confirmación visual en navegador del módulo Cobros y Pagos, Análisis y Control y la excepción de recaudos en período cerrado.
