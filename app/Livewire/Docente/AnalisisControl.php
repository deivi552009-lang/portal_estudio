<?php

namespace App\Livewire\Docente;

use App\Mail\InformeFinancieroMail;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\InformeFinanciero;
use App\Models\TarifaCobro;
use App\Services\AnalisisCobrosService;
use App\Services\CobrosService;
use App\Services\ContextoPeriodoDocenteService;
use App\Services\InformeFinancieroExportService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalisisControl extends Component
{
    #[Locked]
    public bool $tablasCobrosDisponibles = false;

    #[Locked]
    public bool $cobrosModuloActivo = false;

    #[Locked]
    public bool $tablaInformesDisponible = false;

    #[Locked]
    public string $emailDocente = '';

    /**
     * @var array<int, array{id: int, nombre: string}>
     */
    #[Locked]
    public array $gruposOpciones = [];

    /**
     * @var array<string, mixed>
     */
    #[Locked]
    public array $analitica = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $informesGuardados = [];

    /**
     * @var array<string, mixed>|null
     */
    #[Locked]
    public ?array $comparativa = null;

    /**
     * @var array<string, mixed>|null
     */
    #[Locked]
    public ?array $resumenIaResultado = null;

    // Filtros y estado interactivo del tablero
    public string $semestreSeleccionado = '';

    public ?string $mesSeleccionado = null;

    public ?int $semanaSeleccionada = null;

    public string $distribucionModo = 'concepto';

    public string $filtroMoraRango = 'todos';

    // Filtros independientes de «Recaudo y Cartera por Grupo»
    public string $gruposFiltroAnio = '';

    public string $gruposFiltroCiclo = 'todos';

    public string $gruposFiltroSemestreEstudiante = '';

    // Modales
    public bool $modalIaAbierto = false;

    public bool $modalInformeAbierto = false;

    public bool $modalCompararAbierto = false;

    // Campos del modal Generar Informe
    public string $infSemestreClave = '';

    public string $infFechaInicio = '';

    public string $infFechaFin = '';

    public string $infGrupoId = '';

    public string $infConceptoFiltro = 'todos';

    public bool $infIncluirResumen = true;

    public bool $infIncluirRecaudos = true;

    public bool $infIncluirCartera = true;

    public bool $infIncluirArqueo = true;

    public bool $infIncluirAuditoria = true;

    public bool $infIncluirResumenIa = false;

    public string $infFormato = InformeFinanciero::FORMATO_PDF;

    public bool $infEnviarCorreo = false;

    // Campos del modal Comparar Semestres
    public string $compSemestreBase = '';

    public string $compSemestreComparativo = '';

    public string $compGrupoId = '';

    public string $compModoFecha = 'semestre';

    public int $compMesIndex = 1;

    public string $compFechaInicioBase = '';

    public string $compFechaFinBase = '';

    public string $compFechaInicioComp = '';

    public string $compFechaFinComp = '';

    private ?Docente $docenteCache = null;

    public function mount(
        AnalisisCobrosService $analisis,
        CobrosService $cobrosService,
        ContextoPeriodoDocenteService $contextoService,
    ): void {
        $docente = $this->docente();

        $this->emailDocente = trim((string) (Auth::user()?->email ?? ''));
        $this->tablasCobrosDisponibles = CobrosService::tablasDisponibles();
        $this->tablaInformesDisponible = AnalisisCobrosService::tablaInformesDisponible();
        $this->cobrosModuloActivo = $this->tablasCobrosDisponibles
            ? CobrosService::moduloActivoParaDocente((int) $docente->id)
            : false;

        if (! $this->cobrosModuloActivo) {
            $this->analitica = [];
            $this->informesGuardados = [];
            $this->gruposOpciones = [];

            return;
        }

        $contexto = $contextoService->resolverContexto($docente, null, null, false);
        $periodoIdContexto = ($contexto['tiene_periodos'] ?? false) && ! empty($contexto['periodo_seleccionado_id'])
            ? (int) $contexto['periodo_seleccionado_id']
            : null;

        if ($periodoIdContexto !== null) {
            $this->semestreSeleccionado = "periodo:{$periodoIdContexto}";
            $this->gruposFiltroAnio = (string) ($contexto['anio_seleccionado'] ?? '');
            $this->gruposFiltroCiclo = "periodo:{$periodoIdContexto}";
        } else {
            $semestreActual = $analisis->resolverSemestre($docente);
            $this->semestreSeleccionado = (string) $semestreActual['clave'];
            $this->gruposFiltroAnio = (string) ($semestreActual['anio'] ?? '');
            $this->gruposFiltroCiclo = 'todos';
        }

        $this->analitica = $analisis->cargarAnaliticaDocente(
            $docente,
            $this->semestreSeleccionado,
            null,
            null,
            $this->gruposFiltroAnio,
            $this->gruposFiltroCiclo,
        );

        $semResuelto = (array) ($this->analitica['semestre_actual'] ?? []);
        $this->semestreSeleccionado = (string) ($semResuelto['clave'] ?? $this->semestreSeleccionado);
        $this->infSemestreClave = $this->semestreSeleccionado;
        $this->infFechaInicio = (string) ($semResuelto['fecha_inicio'] ?? '');
        $this->infFechaFin = (string) ($semResuelto['fecha_fin'] ?? '');

        $gf = (array) ($this->analitica['grupos_filtros'] ?? []);
        $this->gruposFiltroAnio = (string) ($gf['anio_seleccionado'] ?? $this->gruposFiltroAnio);
        $this->gruposFiltroCiclo = (string) ($gf['ciclo_seleccionado'] ?? $this->gruposFiltroCiclo);

        $this->gruposOpciones = [];
        $this->informesGuardados = [];
    }

    public function updatedSemestreSeleccionado(
        AnalisisCobrosService $analisis,
        ContextoPeriodoDocenteService $contextoService,
    ): void {
        if (! $this->cobrosModuloActivo) {
            return;
        }

        $this->mesSeleccionado = null;
        $this->semanaSeleccionada = null;
        $this->filtroMoraRango = 'todos';

        $docente = $this->docente();
        $periodoId = null;

        if (preg_match('/^periodo:(\d+)$/', trim($this->semestreSeleccionado), $m) === 1) {
            $periodoId = (int) $m[1];
            $contextoService->resolverContexto($docente, null, $periodoId, true);
            $this->gruposFiltroCiclo = "periodo:{$periodoId}";
            $this->gruposFiltroAnio = '';
        } else {
            $this->gruposFiltroCiclo = 'todos';
        }

        $this->analitica = $analisis->cargarAnaliticaDocente(
            $docente,
            $this->semestreSeleccionado,
            null,
            null,
            $this->gruposFiltroAnio,
            $this->gruposFiltroCiclo,
        );

        $semResuelto = (array) ($this->analitica['semestre_actual'] ?? []);
        $this->semestreSeleccionado = (string) ($semResuelto['clave'] ?? $this->semestreSeleccionado);
        $this->infSemestreClave = $this->semestreSeleccionado;
        $this->infFechaInicio = (string) ($semResuelto['fecha_inicio'] ?? '');
        $this->infFechaFin = (string) ($semResuelto['fecha_fin'] ?? '');

        $gf = (array) ($this->analitica['grupos_filtros'] ?? []);
        $this->gruposFiltroAnio = (string) ($gf['anio_seleccionado'] ?? $this->gruposFiltroAnio);
        $this->gruposFiltroCiclo = (string) ($gf['ciclo_seleccionado'] ?? $this->gruposFiltroCiclo);

        $periodoIdActual = isset($semResuelto['periodo_id']) ? (int) $semResuelto['periodo_id'] : $periodoId;
        $this->gruposOpciones = $this->cargarGruposOpciones($docente, $periodoIdActual);
    }

    public function updatedGruposFiltroAnio(AnalisisCobrosService $analisis): void
    {
        if (! $this->cobrosModuloActivo) {
            return;
        }

        $this->gruposFiltroCiclo = 'todos';
        $this->analitica = $analisis->cargarAnaliticaDocente(
            $this->docente(),
            $this->semestreSeleccionado,
            $this->mesSeleccionado,
            $this->semanaSeleccionada,
            $this->gruposFiltroAnio,
            $this->gruposFiltroCiclo,
        );

        $gf = (array) ($this->analitica['grupos_filtros'] ?? []);
        $this->gruposFiltroAnio = (string) ($gf['anio_seleccionado'] ?? $this->gruposFiltroAnio);
        $this->gruposFiltroCiclo = (string) ($gf['ciclo_seleccionado'] ?? $this->gruposFiltroCiclo);
    }

    public function updatedGruposFiltroCiclo(AnalisisCobrosService $analisis): void
    {
        if (! $this->cobrosModuloActivo) {
            return;
        }

        $this->analitica = $analisis->cargarAnaliticaDocente(
            $this->docente(),
            $this->semestreSeleccionado,
            $this->mesSeleccionado,
            $this->semanaSeleccionada,
            $this->gruposFiltroAnio,
            $this->gruposFiltroCiclo,
        );

        $gf = (array) ($this->analitica['grupos_filtros'] ?? []);
        $this->gruposFiltroCiclo = (string) ($gf['ciclo_seleccionado'] ?? $this->gruposFiltroCiclo);
    }

    public function seleccionarMes(string $mesClave, AnalisisCobrosService $analisis): void
    {
        if (! $this->cobrosModuloActivo) {
            return;
        }

        $mesLimpio = trim($mesClave);
        $meses = $this->analitica['semestre_actual']['meses'] ?? [];
        $existe = false;

        foreach ($meses as $mes) {
            if (($mes['clave'] ?? '') === $mesLimpio) {
                $existe = true;
                break;
            }
        }

        if (! $existe) {
            return;
        }

        $this->mesSeleccionado = $mesLimpio;
        $this->semanaSeleccionada = null;
        $this->filtroMoraRango = 'todos';

        $this->analitica = $analisis->cargarAnaliticaDocente(
            $this->docente(),
            $this->semestreSeleccionado,
            $this->mesSeleccionado,
            null,
            $this->gruposFiltroAnio,
            $this->gruposFiltroCiclo,
        );
    }

    public function volverAVistaMensual(AnalisisCobrosService $analisis): void
    {
        if (! $this->cobrosModuloActivo) {
            return;
        }

        $this->mesSeleccionado = null;
        $this->semanaSeleccionada = null;
        $this->filtroMoraRango = 'todos';

        $this->analitica = $analisis->cargarAnaliticaDocente(
            $this->docente(),
            $this->semestreSeleccionado,
            null,
            null,
            $this->gruposFiltroAnio,
            $this->gruposFiltroCiclo,
        );
    }

    public function seleccionarSemana(int $semanaNum, AnalisisCobrosService $analisis): void
    {
        if (! $this->cobrosModuloActivo) {
            return;
        }

        if ($this->mesSeleccionado === null || $semanaNum < 1) {
            return;
        }

        $semanas = $this->analitica['semanas_mes'] ?? [];
        $existe = false;

        foreach ($semanas as $sem) {
            if ((int) ($sem['num'] ?? 0) === $semanaNum) {
                $existe = true;
                break;
            }
        }

        if (! $existe) {
            return;
        }

        $this->semanaSeleccionada = $this->semanaSeleccionada === $semanaNum ? null : $semanaNum;

        $this->analitica = $analisis->cargarAnaliticaDocente(
            $this->docente(),
            $this->semestreSeleccionado,
            $this->mesSeleccionado,
            $this->semanaSeleccionada,
            $this->gruposFiltroAnio,
            $this->gruposFiltroCiclo,
        );
    }

    public function cambiarDistribucionModo(string $modo): void
    {
        if (in_array($modo, ['concepto', 'medio'], true)) {
            $this->distribucionModo = $modo;
        }
    }

    public function cambiarFiltroMoraRango(string $rango): void
    {
        if (in_array($rango, ['todos', '1_15', '16_30', '30_mas'], true)) {
            $this->filtroMoraRango = $rango;
        }
    }

    public function recordarPago(int $cobroId, CobrosService $service): void
    {
        if (! $this->cobrosModuloActivo || $cobroId <= 0) {
            return;
        }

        try {
            $service->enviarRecordatorioMora($this->docente(), $cobroId);
            session()->flash('mensaje_analisis', 'Recordatorio de pago enviado al estudiante.');
        } catch (ValidationException $e) {
            $mensaje = collect($e->errors())->flatten()->first() ?: 'No se pudo enviar el recordatorio de pago.';
            session()->flash('error_analisis', (string) $mensaje);
        } catch (\Throwable $e) {
            Log::warning('Error al enviar recordatorio desde Análisis y Control.', [
                'cobro_id' => $cobroId,
                'error' => $e->getMessage(),
            ]);
            session()->flash('error_analisis', 'Ocurrió un error al intentar enviar el recordatorio.');
        }
    }

    // -------------------------------------------------------------------------
    // Modal «Resumir con IA»
    // -------------------------------------------------------------------------

    public function abrirResumenIa(
        AnalisisCobrosService $analisis,
        InformeFinancieroExportService $exportService,
    ): void {
        if (! $this->cobrosModuloActivo) {
            return;
        }

        $docente = $this->docente();
        $resumen = $analisis->generarResumenEjecutivoIa($docente, $this->analitica);

        $semActual = $this->analitica['semestre_actual'] ?? $analisis->resolverSemestre($docente, $this->semestreSeleccionado);
        $fechaInicio = (string) ($semActual['fecha_inicio'] ?? '');
        $fechaFin = (string) ($semActual['fecha_fin'] ?? '');
        $etiquetaPeriodo = (string) ($semActual['etiqueta'] ?? $this->semestreSeleccionado);

        if ($this->mesSeleccionado !== null) {
            $mesInfo = $this->buscarMesInfo($this->mesSeleccionado);
            if ($mesInfo !== null) {
                $fechaInicio = (string) $mesInfo['inicio'];
                $fechaFin = (string) $mesInfo['fin'];
                $etiquetaPeriodo = (string) $mesInfo['nombre'].' '.(int) ($semActual['anio'] ?? '');
            }
        }

        $informeId = null;
        $archivoNombre = null;
        $descargaUrl = null;
        $verUrl = null;
        $guardado = false;
        $avisoGuardado = null;

        if ($this->tablaInformesDisponible) {
            try {
                // Evita doble invocación a la IA inyectando el resumen ya generado
                $datosRaw = $analisis->construirDatosInforme($docente, [
                    'semestre_clave' => (string) ($semActual['clave'] ?? $this->semestreSeleccionado),
                    'fecha_inicio' => $fechaInicio,
                    'fecha_fin' => $fechaFin,
                    'grupo_id' => null,
                    'concepto_filtro' => 'todos',
                    'incluir_resumen' => true,
                    'incluir_recaudos' => true,
                    'incluir_cartera' => true,
                    'incluir_arqueo' => true,
                    'incluir_auditoria' => true,
                    'incluir_resumen_ia' => false,
                ]);

                $datosRaw['opciones']['incluir_resumen_ia'] = true;
                $datosRaw['resumen_ia_texto'] = $resumen['texto'];
                $datosRaw['resumen_ia_usando_ia'] = $resumen['usando_ia'];
                $datosRaw['resumen_ia_modelo'] = $resumen['modelo'];

                $titulo = 'Resumen Ejecutivo IA — '.$etiquetaPeriodo;
                $datosExport = $this->adaptarDatosParaExportService($datosRaw, $titulo);

                $informe = $exportService->generarYGuardar(
                    $docente,
                    $datosExport,
                    InformeFinanciero::FORMATO_PDF,
                    InformeFinanciero::ORIGEN_IA,
                    $titulo,
                );

                $informeId = (int) $informe->id;
                $archivoNombre = (string) $informe->archivo_nombre;
                $guardado = true;

                if (Route::has('docente.cobros.analisis.informe.descargar')) {
                    $descargaUrl = route('docente.cobros.analisis.informe.descargar', $informeId);
                }
                if (Route::has('docente.cobros.analisis.informe.ver')) {
                    $verUrl = route('docente.cobros.analisis.informe.ver', $informeId);
                }

                $this->cargarInformesGuardados($docente);
            } catch (\Throwable $e) {
                Log::warning('No se pudo guardar automáticamente el PDF del resumen IA.', [
                    'docente_id' => (int) $docente->id,
                    'error' => $e->getMessage(),
                ]);
                $avisoGuardado = 'El resumen se generó correctamente, pero no fue posible guardar la copia PDF automáticamente.';
            }
        } else {
            $avisoGuardado = 'El historial de informes aún no está habilitado; ejecuta la migración de informes financieros para guardar automáticamente el PDF.';
        }

        $this->resumenIaResultado = [
            'texto' => (string) $resumen['texto'],
            'usando_ia' => (bool) $resumen['usando_ia'],
            'modelo' => $resumen['modelo'],
            'periodo_etiqueta' => $etiquetaPeriodo,
            'informe_id' => $informeId,
            'archivo_nombre' => $archivoNombre,
            'descarga_url' => $descargaUrl,
            'ver_url' => $verUrl,
            'guardado' => $guardado,
            'aviso_guardado' => $avisoGuardado,
        ];

        $this->modalIaAbierto = true;
    }

    public function cerrarModalIa(): void
    {
        $this->modalIaAbierto = false;
    }

    public function verEnGenerarInforme(): void
    {
        $this->modalIaAbierto = false;
        $this->abrirModalInforme(false);
    }

    // -------------------------------------------------------------------------
    // Modal «Generar Informe»
    // -------------------------------------------------------------------------

    public function abrirModalInforme(bool $activarAuditoria = false): void
    {
        if (! $this->cobrosModuloActivo) {
            return;
        }

        $docente = $this->docente();
        $semActual = $this->analitica['semestre_actual'] ?? [];

        $this->infSemestreClave = (string) ($semActual['clave'] ?? $this->semestreSeleccionado);
        $this->infFechaInicio = (string) ($semActual['fecha_inicio'] ?? '');
        $this->infFechaFin = (string) ($semActual['fecha_fin'] ?? '');

        if ($this->mesSeleccionado !== null) {
            $mesInfo = $this->buscarMesInfo($this->mesSeleccionado);
            if ($mesInfo !== null) {
                $this->infFechaInicio = (string) $mesInfo['inicio'];
                $this->infFechaFin = (string) $mesInfo['fin'];
            }
        }

        if ($activarAuditoria) {
            $this->infIncluirAuditoria = true;
        }

        $this->tablaInformesDisponible = AnalisisCobrosService::tablaInformesDisponible();
        $periodoIdActual = isset($semActual['periodo_id']) ? (int) $semActual['periodo_id'] : null;
        $this->gruposOpciones = $this->cargarGruposOpciones($docente, $periodoIdActual);
        $this->cargarInformesGuardados($docente);

        $this->resetValidation();
        $this->modalInformeAbierto = true;
    }

    public function updatedInfSemestreClave(): void
    {
        $sem = $this->buscarSemestreEnLista($this->infSemestreClave);
        if ($sem !== null) {
            $this->infFechaInicio = (string) ($sem['fecha_inicio'] ?? $this->infFechaInicio);
            $this->infFechaFin = (string) ($sem['fecha_fin'] ?? $this->infFechaFin);
        }
    }

    public function generarInforme(
        AnalisisCobrosService $analisis,
        InformeFinancieroExportService $exportService,
    ): ?StreamedResponse {
        if (! $this->cobrosModuloActivo) {
            return null;
        }

        $this->tablaInformesDisponible = AnalisisCobrosService::tablaInformesDisponible();

        if (! $this->tablaInformesDisponible) {
            session()->flash('error_analisis', 'La tabla de informes financieros aún no está disponible. Ejecuta las migraciones pendientes.');

            return null;
        }

        $this->validate([
            'infSemestreClave' => ['required', 'string', 'max:32'],
            'infFechaInicio' => ['required', 'date'],
            'infFechaFin' => ['required', 'date', 'after_or_equal:infFechaInicio'],
            'infGrupoId' => ['nullable', 'string'],
            'infConceptoFiltro' => ['required', Rule::in(array_merge(['todos'], TarifaCobro::TIPOS))],
            'infFormato' => ['required', Rule::in(InformeFinanciero::FORMATOS)],
        ], [
            'infFechaInicio.required' => 'Selecciona la fecha inicial.',
            'infFechaFin.required' => 'Selecciona la fecha final.',
            'infFechaFin.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
            'infFormato.in' => 'Selecciona un formato válido (PDF, Excel o CSV).',
        ]);

        $docente = $this->docente();
        $grupoId = $this->infGrupoId !== '' && ctype_digit($this->infGrupoId) ? (int) $this->infGrupoId : null;

        $datosRaw = $analisis->construirDatosInforme($docente, [
            'semestre_clave' => $this->infSemestreClave,
            'fecha_inicio' => $this->infFechaInicio,
            'fecha_fin' => $this->infFechaFin,
            'grupo_id' => $grupoId,
            'concepto_filtro' => $this->infConceptoFiltro,
            'incluir_resumen' => $this->infIncluirResumen,
            'incluir_recaudos' => $this->infIncluirRecaudos,
            'incluir_cartera' => $this->infIncluirCartera,
            'incluir_arqueo' => $this->infIncluirArqueo,
            'incluir_auditoria' => $this->infIncluirAuditoria,
            'incluir_resumen_ia' => $this->infIncluirResumenIa,
        ]);

        $semEtiqueta = (string) ($datosRaw['semestre']['etiqueta'] ?? $this->infSemestreClave);
        $titulo = "Informe Financiero — {$semEtiqueta}";
        $datosExport = $this->adaptarDatosParaExportService($datosRaw, $titulo);

        $informe = $exportService->generarYGuardar(
            $docente,
            $datosExport,
            $this->infFormato,
            InformeFinanciero::ORIGEN_MANUAL,
            $titulo,
        );

        $notaCorreo = '';
        if ($this->infEnviarCorreo && $this->emailDocente !== '') {
            try {
                Mail::to($this->emailDocente)->send(
                    new InformeFinancieroMail($informe, $datosExport['kpis'] ?? [])
                );
                $informe->update(['enviado_correo' => true]);
                $notaCorreo = " y enviado a {$this->emailDocente}";
            } catch (\Throwable $e) {
                Log::warning('No se pudo enviar el informe financiero por correo.', [
                    'informe_id' => (int) $informe->id,
                    'error' => $e->getMessage(),
                ]);
                $notaCorreo = ' (no fue posible enviarlo por correo en este momento)';
            }
        }

        $this->cargarInformesGuardados($docente);
        session()->flash(
            'mensaje_analisis',
            'Informe generado en '.InformeFinancieroExportService::etiquetaFormato($this->infFormato).$notaCorreo.'.'
        );

        $nombreDescarga = InformeFinancieroExportService::sanitizarNombreDescarga(
            $informe->archivo_nombre,
            (string) $informe->formato,
            (int) $informe->id,
        );

        return Storage::disk('local')->download(
            (string) $informe->archivo_ruta,
            $nombreDescarga,
            [
                'Content-Type' => InformeFinancieroExportService::mimeParaFormato((string) $informe->formato),
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function eliminarInformeGuardado(int $informeId, InformeFinancieroExportService $exportService): void
    {
        if (! $this->cobrosModuloActivo || ! $this->tablaInformesDisponible || $informeId <= 0) {
            return;
        }

        try {
            $exportService->eliminarInforme($this->docente(), $informeId);
            $this->cargarInformesGuardados($this->docente());

            if ($this->resumenIaResultado !== null && (int) ($this->resumenIaResultado['informe_id'] ?? 0) === $informeId) {
                $this->resumenIaResultado['informe_id'] = null;
                $this->resumenIaResultado['descarga_url'] = null;
                $this->resumenIaResultado['ver_url'] = null;
                $this->resumenIaResultado['guardado'] = false;
            }

            session()->flash('mensaje_analisis', 'Informe eliminado del historial.');
        } catch (\Throwable $e) {
            Log::warning('No se pudo eliminar informe financiero.', [
                'informe_id' => $informeId,
                'error' => $e->getMessage(),
            ]);
            session()->flash('error_analisis', 'No se pudo eliminar el informe seleccionado.');
        }
    }

    public function cerrarModalInforme(): void
    {
        $this->modalInformeAbierto = false;
    }

    // -------------------------------------------------------------------------
    // Modal «Comparar Semestres»
    // -------------------------------------------------------------------------

    public function abrirModalComparar(AnalisisCobrosService $analisis): void
    {
        if (! $this->cobrosModuloActivo) {
            return;
        }

        if ($this->gruposOpciones === []) {
            $semActual = $this->analitica['semestre_actual'] ?? [];
            $periodoIdActual = isset($semActual['periodo_id']) ? (int) $semActual['periodo_id'] : null;
            $this->gruposOpciones = $this->cargarGruposOpciones($this->docente(), $periodoIdActual);
        }

        $semestres = $this->analitica['semestres'] ?? [];
        $baseClave = $this->semestreSeleccionado !== ''
            ? $this->semestreSeleccionado
            : (string) ($semestres[0]['clave'] ?? '');

        $baseInfo = $this->buscarSemestreEnLista($baseClave);
        $compClave = $baseClave;

        if ($baseInfo !== null) {
            $esClavePeriodo = str_starts_with($baseClave, 'periodo:');
            if (! $esClavePeriodo) {
                $objetivoMismoSemAnioAnt = ((int) $baseInfo['anio'] - 1).'-'.(int) $baseInfo['semestre'];
                if ($this->buscarSemestreEnLista($objetivoMismoSemAnioAnt) !== null) {
                    $compClave = $objetivoMismoSemAnioAnt;
                } else {
                    foreach ($semestres as $sem) {
                        if (($sem['clave'] ?? '') !== $baseClave) {
                            $compClave = (string) $sem['clave'];
                            break;
                        }
                    }
                }
            } else {
                foreach ($semestres as $sem) {
                    if (($sem['clave'] ?? '') !== $baseClave) {
                        $compClave = (string) $sem['clave'];
                        break;
                    }
                }
            }
        }

        $this->compSemestreBase = $baseClave;
        $this->compSemestreComparativo = $compClave;
        $this->compGrupoId = '';
        $this->compModoFecha = 'semestre';
        $this->compMesIndex = 1;

        $this->sincronizarFechasComparacionPorDefecto();
        $this->resetValidation();
        $this->aplicarComparacion($analisis);
        $this->modalCompararAbierto = true;
    }

    public function updatedCompSemestreBase(): void
    {
        $sem = $this->buscarSemestreEnLista($this->compSemestreBase);
        if ($sem !== null) {
            $this->compFechaInicioBase = (string) ($sem['fecha_inicio'] ?? '');
            $this->compFechaFinBase = (string) ($sem['fecha_fin'] ?? '');
        }
    }

    public function updatedCompSemestreComparativo(): void
    {
        $sem = $this->buscarSemestreEnLista($this->compSemestreComparativo);
        if ($sem !== null) {
            $this->compFechaInicioComp = (string) ($sem['fecha_inicio'] ?? '');
            $this->compFechaFinComp = (string) ($sem['fecha_fin'] ?? '');
        }
    }

    public function aplicarComparacion(AnalisisCobrosService $analisis): void
    {
        if (! $this->cobrosModuloActivo) {
            return;
        }

        $docente = $this->docente();
        $grupoId = $this->compGrupoId !== '' && ctype_digit($this->compGrupoId) ? (int) $this->compGrupoId : null;

        $fechaInicioBase = null;
        $fechaFinBase = null;
        $fechaInicioComp = null;
        $fechaFinComp = null;

        if ($this->compModoFecha === 'mes') {
            $idx = max(0, min(5, $this->compMesIndex - 1));
            $semBase = $this->buscarSemestreEnLista($this->compSemestreBase) ?? $analisis->resolverSemestre($docente, $this->compSemestreBase);
            $semComp = $this->buscarSemestreEnLista($this->compSemestreComparativo) ?? $analisis->resolverSemestre($docente, $this->compSemestreComparativo);

            $mBase = $semBase['meses'][$idx] ?? null;
            $mComp = $semComp['meses'][$idx] ?? null;

            if ($mBase !== null) {
                $fechaInicioBase = (string) $mBase['inicio'];
                $fechaFinBase = (string) $mBase['fin'];
            }
            if ($mComp !== null) {
                $fechaInicioComp = (string) $mComp['inicio'];
                $fechaFinComp = (string) $mComp['fin'];
            }
        } elseif ($this->compModoFecha === 'fechas') {
            $this->validate([
                'compFechaInicioBase' => ['required', 'date'],
                'compFechaFinBase' => ['required', 'date', 'after_or_equal:compFechaInicioBase'],
                'compFechaInicioComp' => ['required', 'date'],
                'compFechaFinComp' => ['required', 'date', 'after_or_equal:compFechaInicioComp'],
            ], [
                'compFechaFinBase.after_or_equal' => 'La fecha final base debe ser igual o posterior a la inicial.',
                'compFechaFinComp.after_or_equal' => 'La fecha final comparativa debe ser igual o posterior a la inicial.',
            ]);

            $fechaInicioBase = $this->compFechaInicioBase;
            $fechaFinBase = $this->compFechaFinBase;
            $fechaInicioComp = $this->compFechaInicioComp;
            $fechaFinComp = $this->compFechaFinComp;
        }

        $this->comparativa = $analisis->compararSemestres(
            docente: $docente,
            semestreBaseClave: $this->compSemestreBase,
            semestreCompClave: $this->compSemestreComparativo,
            grupoId: $grupoId,
            fechaInicioBase: $fechaInicioBase,
            fechaFinBase: $fechaFinBase,
            fechaInicioComp: $fechaInicioComp,
            fechaFinComp: $fechaFinComp,
        );
    }

    public function exportarComparativa(
        AnalisisCobrosService $analisis,
        InformeFinancieroExportService $exportService,
    ): ?StreamedResponse {
        if (! $this->cobrosModuloActivo) {
            return null;
        }

        if ($this->comparativa === null) {
            $this->aplicarComparacion($analisis);
        }

        $payload = $this->comparativa ?? [];
        $grupoNombre = 'Todos los grupos';
        if ($this->compGrupoId !== '' && ctype_digit($this->compGrupoId)) {
            $gid = (int) $this->compGrupoId;
            foreach ($this->gruposOpciones as $grupo) {
                if ((int) $grupo['id'] === $gid) {
                    $grupoNombre = (string) $grupo['nombre'];
                    break;
                }
            }
        }
        $payload['grupo_etiqueta'] = $grupoNombre;

        $csvBytes = $exportService->renderizarComparativaCsvBytes($payload);
        $baseClave = preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($payload['base']['clave'] ?? 'base')) ?: 'base';
        $compClave = preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($payload['comparativo']['clave'] ?? 'comparativo')) ?: 'comparativo';
        $nombreArchivo = "comparativa-{$baseClave}-vs-{$compClave}.csv";

        return response()->streamDownload(
            static function () use ($csvBytes): void {
                echo $csvBytes;
            },
            $nombreArchivo,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function cerrarModalComparar(): void
    {
        $this->modalCompararAbierto = false;
    }

    public function cerrarModalSuperior(): void
    {
        if ($this->modalIaAbierto) {
            $this->modalIaAbierto = false;
        } elseif ($this->modalCompararAbierto) {
            $this->modalCompararAbierto = false;
        } elseif ($this->modalInformeAbierto) {
            $this->modalInformeAbierto = false;
        }
    }

    public function render()
    {
        $moraItemsTodos = (array) ($this->analitica['mora_antiguedad']['items'] ?? []);

        if ($this->filtroMoraRango === 'todos') {
            $moraItemsFiltrados = $moraItemsTodos;
        } else {
            $rangoActivo = $this->filtroMoraRango;
            $moraItemsFiltrados = array_values(array_filter(
                $moraItemsTodos,
                static fn (array $item): bool => ($item['rango'] ?? '') === $rangoActivo,
            ));
        }

        $mesActivoInfo = $this->mesSeleccionado !== null
            ? $this->buscarMesInfo($this->mesSeleccionado)
            : null;

        return view('components.docente.⚡analisis-control', [
            'moraItemsFiltrados' => $moraItemsFiltrados,
            'mesActivoInfo' => $mesActivoInfo,
        ])->layout('layouts.docente');
    }

    // -------------------------------------------------------------------------
    // Helpers internos (sin SQL dentro de render)
    // -------------------------------------------------------------------------

    private function docente(): Docente
    {
        if ($this->docenteCache !== null) {
            return $this->docenteCache;
        }

        $docente = Auth::user()?->docente;

        abort_unless($docente instanceof Docente, 403);

        $this->docenteCache = $docente;

        return $docente;
    }

    /**
     * @return array<int, array{id: int, nombre: string}>
     */
    private function cargarGruposOpciones(Docente $docente, ?int $periodoId = null): array
    {
        $query = Grupo::query()
            ->where('docente_id', (int) $docente->id)
            ->with('materia');

        if ($periodoId !== null && Grupo::columnaPeriodoDisponible()) {
            $query->where('periodo_id', $periodoId);
        }

        return $query
            ->orderByDesc('anio')
            ->orderByDesc('semestre')
            ->orderBy('id')
            ->get()
            ->map(static fn (Grupo $g): array => [
                'id' => (int) $g->id,
                'nombre' => ((string) ($g->materia?->nombre ?? 'Materia'))." — Semestre {$g->semestre} — {$g->anio}",
            ])
            ->values()
            ->all();
    }

    private function cargarInformesGuardados(Docente $docente): void
    {
        if (! $this->tablaInformesDisponible) {
            $this->informesGuardados = [];

            return;
        }

        $tieneVer = Route::has('docente.cobros.analisis.informe.ver');
        $tieneDescargar = Route::has('docente.cobros.analisis.informe.descargar');

        $this->informesGuardados = InformeFinanciero::query()
            ->where('docente_id', (int) $docente->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->map(static function (InformeFinanciero $inf) use ($tieneVer, $tieneDescargar): array {
                $id = (int) $inf->id;
                $tamano = (int) ($inf->archivo_tamano ?? 0);
                $tamanoTexto = $tamano >= 1048576
                    ? number_format($tamano / 1048576, 1, ',', '.').' MB'
                    : ($tamano >= 1024 ? round($tamano / 1024).' KB' : $tamano.' B');

                $rango = ($inf->fecha_inicio !== null && $inf->fecha_fin !== null)
                    ? $inf->fecha_inicio->format('d/m/Y').' – '.$inf->fecha_fin->format('d/m/Y')
                    : (string) ($inf->semestre_clave ?? 'Período completo');

                return [
                    'id' => $id,
                    'titulo' => (string) $inf->titulo,
                    'origen' => (string) $inf->origen,
                    'formato' => (string) $inf->formato,
                    'formato_etiqueta' => strtoupper((string) $inf->formato),
                    'rango' => $rango,
                    'archivo_nombre' => (string) $inf->archivo_nombre,
                    'tamano_texto' => $tamanoTexto,
                    'enviado_correo' => (bool) $inf->enviado_correo,
                    'creado_en' => ($inf->created_at ?? Carbon::now(AnalisisCobrosService::ZONA_HORARIA))
                        ->copy()
                        ->timezone(AnalisisCobrosService::ZONA_HORARIA)
                        ->format('d/m/Y H:i'),
                    'ver_url' => ($tieneVer && $inf->formato === InformeFinanciero::FORMATO_PDF)
                        ? route('docente.cobros.analisis.informe.ver', $id)
                        : null,
                    'descargar_url' => $tieneDescargar
                        ? route('docente.cobros.analisis.informe.descargar', $id)
                        : null,
                ];
            })
            ->all();
    }

    /**
     * Adapta la estructura de `AnalisisCobrosService::construirDatosInforme()`
     * al contrato esperado por `InformeFinancieroExportService::generarYGuardar()`.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function adaptarDatosParaExportService(array $datos, string $titulo): array
    {
        $filtros = (array) ($datos['filtros'] ?? []);
        $kpisRaw = (array) ($datos['kpis'] ?? []);
        $moraConteos = (array) ($datos['mora_conteos'] ?? []);

        $rangoEtiquetas = [
            '1_15' => '1–15 días',
            '16_30' => '16–30 días',
            '30_mas' => '+30 días',
        ];

        $recaudos = array_map(static fn (array $r): array => [
            'fecha' => (string) ($r['fecha_pago'] ?? $r['fecha'] ?? ''),
            'numero_recibo' => (string) ($r['numero_recibo'] ?? ''),
            'estudiante' => (string) ($r['estudiante_nombre'] ?? $r['estudiante'] ?? ''),
            'concepto' => (string) ($r['concepto'] ?? ''),
            'metodo' => (string) ($r['metodo_etiqueta'] ?? $r['metodo'] ?? ''),
            'monto' => (int) ($r['monto'] ?? 0),
            'descuento' => (int) ($r['descuento_aplicado_monto'] ?? $r['descuento'] ?? 0),
        ], (array) ($datos['recaudos'] ?? []));

        $cartera = array_map(static function (array $c) use ($rangoEtiquetas): array {
            $rangoKey = (string) ($c['rango'] ?? '');

            return [
                'estudiante' => (string) ($c['estudiante_nombre'] ?? $c['estudiante'] ?? ''),
                'grupo' => (string) ($c['grupo_nombre'] ?? $c['grupo'] ?? ''),
                'concepto' => (string) ($c['concepto'] ?? ''),
                'fecha_vencimiento' => (string) ($c['fecha_vencimiento'] ?? ''),
                'dias_mora' => (int) ($c['dias_mora'] ?? 0),
                'rango_etiqueta' => $rangoEtiquetas[$rangoKey] ?? (string) ($c['rango_etiqueta'] ?? $rangoKey),
                'saldo' => (int) ($c['saldo'] ?? 0),
            ];
        }, (array) ($datos['cartera'] ?? []));

        $estudiantesSaldo = count(array_unique(array_column((array) ($datos['cartera'] ?? []), 'estudiante_id')));

        return [
            'titulo' => $titulo,
            'docente_nombre' => (string) ($datos['docente_nombre'] ?? 'Docente'),
            'semestre_clave' => (string) ($filtros['semestre_clave'] ?? ($datos['semestre']['clave'] ?? '')),
            'semestre_etiqueta' => (string) ($datos['semestre']['etiqueta'] ?? ''),
            'fecha_inicio' => (string) ($filtros['fecha_inicio'] ?? ''),
            'fecha_fin' => (string) ($filtros['fecha_fin'] ?? ''),
            'grupo_id' => $filtros['grupo_id'] ?? null,
            'grupo_etiqueta' => (string) ($filtros['grupo_nombre'] ?? 'Todos los grupos'),
            'concepto_filtro' => (string) ($filtros['concepto_filtro'] ?? 'todos'),
            'concepto_etiqueta' => (string) ($filtros['concepto_etiqueta'] ?? 'Todos los conceptos'),
            'generado_en' => (string) ($datos['generado_at'] ?? Carbon::now(AnalisisCobrosService::ZONA_HORARIA)->format('d/m/Y H:i')),
            'opciones' => (array) ($datos['opciones'] ?? []),
            'kpis' => [
                'ingresos_recaudados' => (int) ($kpisRaw['recaudado'] ?? 0),
                'meta' => (int) ($kpisRaw['esperado'] ?? 0),
                'porcentaje_meta' => (float) ($kpisRaw['porcentaje_meta'] ?? 0.0),
                'pagos_count' => (int) ($kpisRaw['pagos_count'] ?? count($recaudos)),
                'por_vencer' => (int) ($kpisRaw['por_vencer'] ?? 0),
                'cuotas_por_vencer' => (int) ($kpisRaw['cuotas_por_vencer_count'] ?? 0),
                'cartera_mora' => (int) ($kpisRaw['cartera_mora'] ?? 0),
                'estudiantes_en_mora' => (int) ($kpisRaw['estudiantes_en_mora_count'] ?? ($moraConteos['todos'] ?? 0)),
                'estudiantes_saldo_pendiente' => (int) ($kpisRaw['estudiantes_saldo_pendiente_count'] ?? $estudiantesSaldo),
            ],
            'arqueo_medios' => (array) ($datos['arqueo'] ?? []),
            'auditoria' => (array) ($datos['auditoria'] ?? []),
            'recaudos' => $recaudos,
            'cartera' => $cartera,
            'resumen_ia_texto' => $datos['resumen_ia_texto'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buscarSemestreEnLista(string $clave): ?array
    {
        foreach (($this->analitica['semestres'] ?? []) as $sem) {
            if (($sem['clave'] ?? '') === $clave) {
                return $sem;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buscarMesInfo(string $mesClave): ?array
    {
        foreach (($this->analitica['semestre_actual']['meses'] ?? []) as $mes) {
            if (($mes['clave'] ?? '') === $mesClave) {
                return $mes;
            }
        }

        return null;
    }

    private function sincronizarFechasComparacionPorDefecto(): void
    {
        $base = $this->buscarSemestreEnLista($this->compSemestreBase);
        $comp = $this->buscarSemestreEnLista($this->compSemestreComparativo);

        $this->compFechaInicioBase = (string) ($base['fecha_inicio'] ?? '');
        $this->compFechaFinBase = (string) ($base['fecha_fin'] ?? '');
        $this->compFechaInicioComp = (string) ($comp['fecha_inicio'] ?? '');
        $this->compFechaFinComp = (string) ($comp['fecha_fin'] ?? '');
    }
}
