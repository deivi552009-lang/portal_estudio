<?php

namespace App\Livewire\Docente;

use App\Livewire\Docente\Concerns\ConFiltroPeriodoDocente;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\Periodo;
use App\Models\ReporteDocente;
use App\Models\ReporteEstudiante;
use App\Services\PeriodoService;
use App\Services\ReporteDocenteService;
use App\Services\ReporteEstudianteService;
use App\Support\ReportePresentacion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Reportes extends Component
{
    use ConFiltroPeriodoDocente;
    use WithFileUploads;

    public string $tabActiva = 'recibidos';

    public string $filtroEstado = 'todos';

    public ?int $grupoFiltroId = null;

    public string $filtroEnviados = 'todos';

    public string $respuestaTexto = '';

    public ?string $modoAccionInline = null;

    public string $destinatarioTipo = ReporteDocente::DESTINATARIO_INDIVIDUAL;

    public string $nuevoGrupoId = '';

    /**
     * @var array<int, int|string>
     */
    public array $nuevoEstudianteIds = [];

    public string $nuevoTipo = ReporteDocente::TIPO_ALERTA_ACADEMICA;

    public string $nuevoMensaje = '';

    public $nuevoSoporte = null;

    public bool $enviarCopiaAdministracion = false;

    #[Locked]
    public bool $tablaDisponible = true;

    #[Locked]
    public bool $tablaDocentesDisponible = true;

    #[Locked]
    public ?int $reporteSeleccionadoId = null;

    #[Locked]
    public int $soporteDocenteInputKey = 0;

    /**
     * @var array<int, array{id: int, nombre: string, nombre_corto: string, total_estudiantes: int}>
     */
    #[Locked]
    public array $gruposOpciones = [];

    /**
     * @var array<int, array{id: int, nombre: string, email: string, iniciales: string, color_avatar: string, busqueda: string}>
     */
    #[Locked]
    public array $estudiantesOpciones = [];

    /**
     * @var array<int, array{
     *     id: int,
     *     grupo_id: ?int,
     *     estudiante_id: int,
     *     estudiante_nombre: string,
     *     estudiante_email: string,
     *     materia_nombre: string,
     *     grupo_label: string,
     *     enviado_a_todos: bool,
     *     tipo: string,
     *     tipo_etiqueta: string,
     *     estado: string,
     *     estado_etiqueta: string,
     *     fecha_evento_ymd: ?string,
     *     fecha_evento_corta: ?string,
     *     fecha_creacion_corta: string,
     *     fecha_corta: string,
     *     mensaje: string,
     *     tiene_soporte: bool,
     *     soporte_nombre: ?string,
     *     soporte_extension: ?string,
     *     soporte_tamano: ?string,
     *     respuesta_docente: ?string,
     *     respondido_at_texto: ?string,
     *     leido_docente_at: ?string
     * }>
     */
    #[Locked]
    public array $reportesCargados = [];

    /**
     * @var array<int, array{
     *     id: int,
     *     destinatario_tipo: string,
     *     destinatario_etiqueta: string,
     *     destinatario_nombre: string,
     *     subtitulo_destino: string,
     *     grupo_id: ?int,
     *     estudiante_id: ?int,
     *     tipo: string,
     *     tipo_etiqueta: string,
     *     mensaje: string,
     *     copia_administracion: bool,
     *     estado: string,
     *     tiene_soporte: bool,
     *     soporte_nombre: ?string,
     *     soporte_extension: ?string,
     *     soporte_tamano: ?string,
     *     lecturas_leidas_count: int,
     *     estado_lectura_texto: string,
     *     fecha_corta: string,
     *     fecha_hora_texto: string
     * }>
     */
    #[Locked]
    public array $reportesEnviadosCargados = [];

    private ?Docente $docenteCache = null;

    public function mount(ReporteEstudianteService $service): void
    {
        $docente = $this->docente();
        $this->inicializarFiltroPeriodo();

        $this->tablaDisponible = ReporteEstudianteService::tablaDisponible();
        $this->tablaDocentesDisponible = ReporteDocenteService::tablaDisponible();

        $tabQuery = request()->query('tab');
        if (in_array($tabQuery, ['recibidos', 'enviados', 'administracion'], true)) {
            $this->tabActiva = $tabQuery;
        }

        $this->cargarGruposYOpciones($docente);

        if ($this->tablaDisponible) {
            $this->cargarReportes($docente);

            $primerPendiente = collect($this->reportesCargados)
                ->firstWhere('estado', ReporteEstudiante::ESTADO_EN_REVISION);

            $reporteInicial = $primerPendiente ?? ($this->reportesCargados[0] ?? null);

            if ($reporteInicial !== null) {
                $this->seleccionarReporteInterno((int) $reporteInicial['id'], $docente, $service);
            }
        }

        if ($this->tablaDocentesDisponible) {
            $this->cargarReportesEnviados($docente);
        }
    }

    protected function alCambiarPeriodoFiltro(): void
    {
        $docente = $this->docente();

        $this->grupoFiltroId = null;
        $this->nuevoGrupoId = '';
        $this->nuevoEstudianteIds = [];
        $this->reporteSeleccionadoId = null;
        $this->respuestaTexto = '';
        $this->modoAccionInline = null;
        $this->resetValidation();

        $this->cargarGruposYOpciones($docente);

        if ($this->tablaDisponible) {
            $this->cargarReportes($docente);
        }

        if ($this->tablaDocentesDisponible) {
            $this->cargarReportesEnviados($docente);
        }
    }

    private function cargarGruposYOpciones(Docente $docente): void
    {
        $query = Grupo::query()
            ->where('docente_id', $docente->id)
            ->with(
                Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()
                    ? ['materia', 'periodo', 'estudiantes.user']
                    : ['materia', 'estudiantes.user']
            )
            ->orderByDesc('anio')
            ->orderBy('semestre')
            ->orderBy('id');

        $this->aplicarFiltroPeriodoAGruposQuery($query);

        $grupos = $query->get();

        $docente->setRelation('grupos', $grupos);

        $gruposOpciones = [];
        $estudiantesPorId = [];
        $paletaAvatares = [
            'bg-blue-600',
            'bg-purple-600',
            'bg-emerald-500',
            'bg-amber-500',
            'bg-indigo-600',
            'bg-pink-600',
        ];

        foreach ($grupos as $grupo) {
            $materia = trim((string) ($grupo->materia?->nombre ?? ''));
            $materiaTexto = $materia !== '' ? $materia : 'Materia';
            $nombreCorto = $materiaTexto.' ('.$grupo->semestre.' - '.$grupo->anio.')';
            $estudiantesGrupo = $grupo->estudiantes
                ->sortBy(
                    fn (Estudiante $est): string => mb_strtolower(trim((string) ($est->user?->name ?? '')), 'UTF-8')
                )
                ->values();

            $gruposOpciones[] = [
                'id' => (int) $grupo->id,
                'nombre' => $materiaTexto.' · '.$grupo->etiquetaCiclo(),
                'nombre_corto' => $nombreCorto,
                'total_estudiantes' => $estudiantesGrupo->count(),
            ];

            foreach ($estudiantesGrupo as $est) {
                $estId = (int) $est->id;

                if (isset($estudiantesPorId[$estId])) {
                    continue;
                }

                $estNombre = trim((string) ($est->user?->name ?? ''));
                $estTexto = $estNombre !== '' ? $estNombre : 'Estudiante';
                $estEmail = trim((string) ($est->user?->email ?? ''));
                $partesNombre = preg_split('/\s+/u', $estTexto, -1, PREG_SPLIT_NO_EMPTY) ?: ['E'];
                $iniciales = count($partesNombre) >= 2
                    ? mb_strtoupper(mb_substr($partesNombre[0], 0, 1, 'UTF-8').mb_substr($partesNombre[1], 0, 1, 'UTF-8'), 'UTF-8')
                    : mb_strtoupper(mb_substr($partesNombre[0], 0, 2, 'UTF-8'), 'UTF-8');

                $estudiantesPorId[$estId] = [
                    'id' => $estId,
                    'nombre' => $estTexto,
                    'email' => $estEmail,
                    'iniciales' => $iniciales,
                    'color_avatar' => $paletaAvatares[$estId % count($paletaAvatares)],
                    'busqueda' => mb_strtolower($estTexto.' '.$estEmail, 'UTF-8'),
                ];
            }
        }

        usort(
            $estudiantesPorId,
            static fn (array $a, array $b): int => mb_strtolower($a['nombre'], 'UTF-8') <=> mb_strtolower($b['nombre'], 'UTF-8')
        );

        $this->gruposOpciones = $gruposOpciones;
        $this->estudiantesOpciones = array_values($estudiantesPorId);

        if ($this->gruposOpciones !== []) {
            $this->nuevoGrupoId = (string) $this->gruposOpciones[0]['id'];
        }

        if ($this->estudiantesOpciones !== []) {
            $this->destinatarioTipo = ReporteDocente::DESTINATARIO_INDIVIDUAL;
        } elseif ($this->gruposOpciones !== []) {
            $this->destinatarioTipo = ReporteDocente::DESTINATARIO_GRUPO;
        } else {
            $this->destinatarioTipo = ReporteDocente::DESTINATARIO_ADMINISTRACION;
        }
    }

    public function cambiarTab(string $tab): void
    {
        if (! in_array($tab, ['recibidos', 'enviados', 'administracion'], true)) {
            return;
        }

        $this->tabActiva = $tab;
    }

    public function cambiarFiltroEnviados(string $filtro): void
    {
        $filtrosValidos = [
            'todos',
            ReporteDocente::DESTINATARIO_GRUPO,
            ReporteDocente::DESTINATARIO_INDIVIDUAL,
            ReporteDocente::DESTINATARIO_ADMINISTRACION,
        ];

        if (! in_array($filtro, $filtrosValidos, true)) {
            return;
        }

        $this->filtroEnviados = $filtro;
    }

    public function updatedGrupoFiltroId(mixed $valor): void
    {
        $this->resetValidation(['grupoFiltro', 'decision', 'respuestaTexto']);
        $this->modoAccionInline = null;

        $service = app(ReporteEstudianteService::class);

        if ($valor === null || $valor === '') {
            $this->grupoFiltroId = null;
            $this->ajustarSeleccionAlFiltro($service);

            return;
        }

        $grupoId = is_numeric($valor) ? (int) $valor : 0;
        $idsPropios = array_map('intval', array_column($this->gruposOpciones, 'id'));

        if (! in_array($grupoId, $idsPropios, true)) {
            $this->grupoFiltroId = null;
            $this->addError('grupoFiltro', 'El grupo seleccionado no pertenece a tu cuenta.');
            $this->ajustarSeleccionAlFiltro($service);

            return;
        }

        $this->grupoFiltroId = $grupoId;
        $this->ajustarSeleccionAlFiltro($service);
    }

    public function cambiarFiltroEstado(string $estado): void
    {
        $estadosValidos = [
            'todos',
            ReporteEstudiante::ESTADO_EN_REVISION,
            'inasistencia',
            ReporteEstudiante::ESTADO_APROBADO,
            ReporteEstudiante::ESTADO_RECHAZADO,
            ReporteEstudiante::ESTADO_RESPONDIDO,
        ];

        if (! in_array($estado, $estadosValidos, true)) {
            return;
        }

        $this->resetValidation(['decision', 'respuestaTexto']);
        $this->modoAccionInline = null;
        $this->filtroEstado = $estado;
        $this->ajustarSeleccionAlFiltro(app(ReporteEstudianteService::class));
    }

    public function seleccionarReporte(int $reporteId): void
    {
        $this->resetValidation(['reporte', 'decision', 'respuestaTexto']);

        $docente = $this->docente();

        if (! $this->buscarReporteEnMemoria($reporteId)) {
            $this->addError('reporte', 'El reporte seleccionado no pertenece a tu cuenta.');

            return;
        }

        if ($this->reporteSeleccionadoId === $reporteId && $this->modoAccionInline !== null) {
            return;
        }

        $this->modoAccionInline = null;
        $this->seleccionarReporteInterno($reporteId, $docente, app(ReporteEstudianteService::class));
    }

    public function abrirAccionInline(int $reporteId, string $modo): void
    {
        if (! in_array($modo, ['responder', 'rechazar'], true)) {
            return;
        }

        $this->resetValidation(['reporte', 'decision', 'respuestaTexto']);

        $docente = $this->docente();
        $item = $this->buscarReporteEnMemoria($reporteId);

        if ($item === null) {
            $this->addError('reporte', 'El reporte seleccionado no pertenece a tu cuenta.');

            return;
        }

        $grupoReporte = ($item['grupo_id'] ?? null) !== null ? Grupo::find((int) $item['grupo_id']) : null;
        if (! $this->asegurarPeriodoEditable($grupoReporte)) {
            return;
        }

        $cambioReporte = $this->reporteSeleccionadoId !== $reporteId;
        $cambioModo = $this->modoAccionInline !== $modo;

        if ($cambioReporte || $item['leido_docente_at'] === null) {
            $this->seleccionarReporteInterno($reporteId, $docente, app(ReporteEstudianteService::class));
        } elseif ($cambioModo) {
            $this->respuestaTexto = (string) ($item['respuesta_docente'] ?? '');
        }

        $this->modoAccionInline = $modo;
    }

    public function cancelarAccionInline(): void
    {
        $this->modoAccionInline = null;
        $this->resetValidation(['decision', 'respuestaTexto']);

        $actual = $this->reporteActual();
        $this->respuestaTexto = (string) ($actual['respuesta_docente'] ?? '');
    }

    public function autorizarInasistencia(?int $reporteId = null): void
    {
        $service = app(ReporteEstudianteService::class);

        if (! $this->asegurarReporteParaAccion($reporteId, $service)) {
            return;
        }

        if ($reporteId !== null && $this->modoAccionInline === 'rechazar') {
            $this->respuestaTexto = '';
        }

        $actual = $this->reporteActual();

        if ($actual !== null && $actual['tipo'] !== ReporteEstudiante::TIPO_INASISTENCIA) {
            $this->addError('decision', 'Este reporte no corresponde a una inasistencia.');

            return;
        }

        $this->procesarDecision(
            $service,
            'aprobar',
            'Inasistencia autorizada y asistencia actualizada a Excusa.'
        );
    }

    public function noAutorizarInasistencia(?int $reporteId = null): void
    {
        $service = app(ReporteEstudianteService::class);

        if (! $this->asegurarReporteParaAccion($reporteId, $service)) {
            return;
        }

        $actual = $this->reporteActual();

        if ($actual !== null && $actual['tipo'] !== ReporteEstudiante::TIPO_INASISTENCIA) {
            $this->addError('decision', 'Este reporte no corresponde a una inasistencia.');

            return;
        }

        $this->procesarDecision(
            $service,
            'rechazar',
            'Reporte marcado como no autorizado.'
        );
    }

    public function enviarRespuesta(string $decision = 'responder', ?int $reporteId = null): void
    {
        $service = app(ReporteEstudianteService::class);

        if (! $this->asegurarReporteParaAccion($reporteId, $service)) {
            return;
        }

        $mensajeFlash = match (mb_strtolower(trim($decision), 'UTF-8')) {
            'aprobar' => 'Solicitud aprobada correctamente.',
            'rechazar' => 'Solicitud rechazada correctamente.',
            default => 'Respuesta enviada correctamente.',
        };

        $this->procesarDecision($service, $decision, $mensajeFlash);
    }

    public function seleccionarDestinatarioTipo(string $tipo): void
    {
        $tiposUi = [
            ReporteDocente::DESTINATARIO_GRUPO,
            ReporteDocente::DESTINATARIO_INDIVIDUAL,
            ReporteDocente::DESTINATARIO_ADMINISTRACION,
        ];

        if (! in_array($tipo, $tiposUi, true)) {
            return;
        }

        $this->destinatarioTipo = $tipo;
        $this->resetValidation(['destinatarioTipo', 'nuevoGrupoId', 'nuevoEstudianteIds', 'nuevoReporte']);
    }

    public function seleccionarNuevoTipo(string $tipo): void
    {
        if (! in_array($tipo, ReporteDocente::TIPOS, true)) {
            return;
        }

        $this->nuevoTipo = $tipo;
        $this->resetValidation('nuevoTipo');
    }

    public function updatedNuevoSoporte(): void
    {
        $this->resetValidation('nuevoSoporte');
    }

    public function quitarSoporteDocente(): void
    {
        $this->nuevoSoporte = null;
        $this->soporteDocenteInputKey++;
        $this->resetValidation('nuevoSoporte');
    }

    public function enviarReporteDocente(): void
    {
        $this->resetValidation([
            'destinatarioTipo',
            'nuevoGrupoId',
            'nuevoEstudianteIds',
            'nuevoTipo',
            'nuevoMensaje',
            'nuevoSoporte',
            'enviarCopiaAdministracion',
            'nuevoReporte',
        ]);

        if (! $this->tablaDocentesDisponible) {
            $this->addError(
                'nuevoReporte',
                'El envío de reportes docentes aún no está disponible porque la migración está pendiente.'
            );

            return;
        }

        $grupoDestino = ($this->destinatarioTipo === ReporteDocente::DESTINATARIO_GRUPO && is_numeric(trim($this->nuevoGrupoId)))
            ? Grupo::query()->where('docente_id', $this->docente()->id)->whereKey((int) $this->nuevoGrupoId)->first()
            : null;
        if (! $this->asegurarPeriodoEditable($grupoDestino)) {
            return;
        }

        $docente = $this->docente();
        $service = app(ReporteDocenteService::class);
        $soporteSubido = $this->nuevoSoporte instanceof UploadedFile ? $this->nuevoSoporte : null;

        $copiaAdministracion = $this->destinatarioTipo === ReporteDocente::DESTINATARIO_ADMINISTRACION
            ? true
            : $this->enviarCopiaAdministracion;

        $mapaCampos = [
            'destinatario_tipo' => 'destinatarioTipo',
            'grupo_id' => 'nuevoGrupoId',
            'estudiante_id' => 'nuevoEstudianteIds',
            'estudiante_ids' => 'nuevoEstudianteIds',
            'tipo' => 'nuevoTipo',
            'mensaje' => 'nuevoMensaje',
            'soporte' => 'nuevoSoporte',
            'copia_administracion' => 'enviarCopiaAdministracion',
        ];

        $totalCreados = 1;
        $enviadoTodosGrupos = false;

        try {
            if ($this->destinatarioTipo === ReporteDocente::DESTINATARIO_INDIVIDUAL) {
                $creados = $service->crearIndividualesDesdeDocente(
                    $docente,
                    $this->nuevoEstudianteIds,
                    [
                        'tipo' => $this->nuevoTipo,
                        'mensaje' => $this->nuevoMensaje,
                        'copia_administracion' => $copiaAdministracion,
                    ],
                    $soporteSubido
                );
                $totalCreados = $creados->count();
            } elseif ($this->destinatarioTipo === ReporteDocente::DESTINATARIO_GRUPO && trim($this->nuevoGrupoId) === 'todos') {
                $enviadoTodosGrupos = true;
                $service->crearDesdeDocente(
                    $docente,
                    [
                        'destinatario_tipo' => ReporteDocente::DESTINATARIO_TODOS_GRUPOS,
                        'grupo_id' => null,
                        'estudiante_id' => null,
                        'tipo' => $this->nuevoTipo,
                        'mensaje' => $this->nuevoMensaje,
                        'copia_administracion' => $copiaAdministracion,
                    ],
                    $soporteSubido
                );
            } else {
                $grupoId = $this->destinatarioTipo === ReporteDocente::DESTINATARIO_GRUPO && trim($this->nuevoGrupoId) !== ''
                    ? $this->nuevoGrupoId
                    : null;

                $service->crearDesdeDocente(
                    $docente,
                    [
                        'destinatario_tipo' => $this->destinatarioTipo,
                        'grupo_id' => $grupoId,
                        'estudiante_id' => null,
                        'tipo' => $this->nuevoTipo,
                        'mensaje' => $this->nuevoMensaje,
                        'copia_administracion' => $copiaAdministracion,
                    ],
                    $soporteSubido
                );
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $propiedad = $mapaCampos[$campo] ?? $campo;
                $this->addError($propiedad, $mensajes[0]);
            }

            return;
        }

        $this->nuevoMensaje = '';
        $this->nuevoEstudianteIds = [];
        $this->nuevoSoporte = null;
        $this->soporteDocenteInputKey++;
        $this->enviarCopiaAdministracion = false;

        $this->cargarReportesEnviados($docente);

        $mensajeFlash = match (true) {
            $this->destinatarioTipo === ReporteDocente::DESTINATARIO_ADMINISTRACION => 'Reporte enviado correctamente a Administración.',
            $enviadoTodosGrupos && $copiaAdministracion => 'Reporte enviado correctamente a todos tus grupos con copia a Administración.',
            $enviadoTodosGrupos => 'Reporte enviado correctamente a todos tus grupos.',
            $totalCreados > 1 && $copiaAdministracion => "Reportes enviados correctamente a {$totalCreados} estudiantes con copia a Administración.",
            $totalCreados > 1 => "Reportes enviados correctamente a {$totalCreados} estudiantes.",
            $copiaAdministracion => 'Reporte enviado correctamente con copia a Administración.',
            default => 'Reporte enviado correctamente.',
        };

        session()->flash('mensaje', $mensajeFlash);
    }

    public function render()
    {
        $calculado = $this->calcularContadoresYFiltro();
        $reportesFiltrados = $calculado['filtrados'];
        $reporteSeleccionado = null;

        if ($this->reporteSeleccionadoId !== null) {
            foreach ($reportesFiltrados as $item) {
                if ($item['id'] === $this->reporteSeleccionadoId) {
                    $reporteSeleccionado = $item;
                    break;
                }
            }
        }

        $contadoresEnviados = [
            'todos' => count($this->reportesEnviadosCargados),
            ReporteDocente::DESTINATARIO_GRUPO => 0,
            ReporteDocente::DESTINATARIO_INDIVIDUAL => 0,
            ReporteDocente::DESTINATARIO_ADMINISTRACION => 0,
        ];

        $enviadosFiltrados = [];
        $reportesAdministracion = [];

        foreach ($this->reportesEnviadosCargados as $enviado) {
            $destTipo = (string) ($enviado['destinatario_tipo'] ?? '');
            $destTipoFiltro = $destTipo === ReporteDocente::DESTINATARIO_TODOS_GRUPOS
                ? ReporteDocente::DESTINATARIO_GRUPO
                : $destTipo;

            if (array_key_exists($destTipoFiltro, $contadoresEnviados)) {
                $contadoresEnviados[$destTipoFiltro]++;
            }

            if ($this->filtroEnviados === 'todos' || $destTipoFiltro === $this->filtroEnviados) {
                $enviadosFiltrados[] = $enviado;
            }

            if (
                $destTipo === ReporteDocente::DESTINATARIO_ADMINISTRACION
                || ($enviado['copia_administracion'] ?? false) === true
            ) {
                $reportesAdministracion[] = $enviado;
            }
        }

        $contadoresTabs = [
            'recibidos' => count($this->reportesCargados),
            'enviados' => count($this->reportesEnviadosCargados),
            'administracion' => count($reportesAdministracion),
        ];

        return view('components.docente.⚡reportes', [
            'contadores' => $calculado['contadores'],
            'reportesFiltrados' => $reportesFiltrados,
            'reporteSeleccionado' => $reporteSeleccionado,
            'contadoresTabs' => $contadoresTabs,
            'contadoresEnviados' => $contadoresEnviados,
            'enviadosFiltrados' => $enviadosFiltrados,
            'reportesAdministracion' => $reportesAdministracion,
        ])->layout('layouts.docente');
    }

    private function asegurarReporteParaAccion(?int $reporteId, ReporteEstudianteService $service): bool
    {
        if ($reporteId === null) {
            return true;
        }

        if ($this->buscarReporteEnMemoria($reporteId) === null) {
            $this->resetValidation(['decision', 'respuestaTexto', 'reporte']);
            $this->addError('decision', 'El reporte seleccionado no pertenece a tu cuenta.');

            return false;
        }

        if ($this->reporteSeleccionadoId !== $reporteId) {
            $this->modoAccionInline = null;
            $this->seleccionarReporteInterno($reporteId, $this->docente(), $service);
        }

        return true;
    }

    private function procesarDecision(
        ReporteEstudianteService $service,
        string $decision,
        string $mensajeExito
    ): void {
        $this->resetValidation(['decision', 'respuestaTexto', 'reporte']);

        if (! $this->tablaDisponible) {
            $this->addError(
                'decision',
                'El módulo de reportes aún no está disponible porque la migración está pendiente.'
            );

            return;
        }

        if ($this->reporteSeleccionadoId === null) {
            $this->addError('decision', 'Debes seleccionar un reporte antes de continuar.');

            return;
        }

        $docente = $this->docente();
        $reporteId = $this->reporteSeleccionadoId;

        $itemReporte = $this->buscarReporteEnMemoria($reporteId);
        if ($itemReporte === null) {
            $this->addError('decision', 'El reporte seleccionado no pertenece a tu cuenta.');

            return;
        }

        $grupoReporte = ($itemReporte['grupo_id'] ?? null) !== null ? Grupo::find((int) $itemReporte['grupo_id']) : null;
        if (! $this->asegurarPeriodoEditable($grupoReporte)) {
            return;
        }

        $mapaCampos = [
            'respuesta_docente' => 'respuestaTexto',
            'decision' => 'decision',
        ];

        try {
            $service->responderDesdeDocente(
                $docente,
                $reporteId,
                $decision,
                $this->respuestaTexto
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $propiedad = $mapaCampos[$campo] ?? $campo;
                $this->addError($propiedad, $mensajes[0]);
            }

            return;
        }

        $this->modoAccionInline = null;
        $this->cargarReportes($docente);

        $pendientesTotales = count(array_filter(
            $this->reportesCargados,
            fn (array $item): bool => $item['estado'] === ReporteEstudiante::ESTADO_EN_REVISION
        ));

        $this->dispatch('reportes-docente-badge-actualizado', conteo: $pendientesTotales);

        $this->ajustarSeleccionAlFiltro($service);

        session()->flash('mensaje', $mensajeExito);
    }

    private function seleccionarReporteInterno(
        int $reporteId,
        Docente $docente,
        ReporteEstudianteService $service
    ): void {
        if ($this->tablaDisponible) {
            $actualizado = $service->marcarLeidoPorDocente($docente, $reporteId);
            $leidoIso = $actualizado->leido_docente_at?->toIso8601String();

            foreach ($this->reportesCargados as $indice => $item) {
                if ($item['id'] === $reporteId) {
                    $this->reportesCargados[$indice]['leido_docente_at'] = $leidoIso;
                    break;
                }
            }
        }

        $item = $this->buscarReporteEnMemoria($reporteId);
        $this->reporteSeleccionadoId = $reporteId;
        $this->respuestaTexto = (string) ($item['respuesta_docente'] ?? '');
    }

    private function ajustarSeleccionAlFiltro(ReporteEstudianteService $service): void
    {
        $filtrados = $this->calcularContadoresYFiltro()['filtrados'];

        if ($filtrados === []) {
            $this->reporteSeleccionadoId = null;
            $this->respuestaTexto = '';
            $this->modoAccionInline = null;

            return;
        }

        foreach ($filtrados as $item) {
            if ($item['id'] === $this->reporteSeleccionadoId) {
                $this->respuestaTexto = (string) ($item['respuesta_docente'] ?? '');

                return;
            }
        }

        $this->modoAccionInline = null;
        $primero = $filtrados[0];

        if ($primero['leido_docente_at'] === null) {
            $this->seleccionarReporteInterno((int) $primero['id'], $this->docente(), $service);

            return;
        }

        $this->reporteSeleccionadoId = (int) $primero['id'];
        $this->respuestaTexto = (string) ($primero['respuesta_docente'] ?? '');
    }

    /**
     * @return array{
     *     contadores: array{
     *         en_revision: int,
     *         aprobado: int,
     *         rechazado: int,
     *         respondido: int,
     *         inasistencia: int,
     *         todos: int
     *     },
     *     filtrados: array<int, array<string, mixed>>
     * }
     */
    private function calcularContadoresYFiltro(): array
    {
        $contadores = [
            ReporteEstudiante::ESTADO_EN_REVISION => 0,
            ReporteEstudiante::ESTADO_APROBADO => 0,
            ReporteEstudiante::ESTADO_RECHAZADO => 0,
            ReporteEstudiante::ESTADO_RESPONDIDO => 0,
            'inasistencia' => 0,
            'todos' => 0,
        ];

        $filtrados = [];

        foreach ($this->reportesCargados as $reporte) {
            if ($this->grupoFiltroId !== null && $reporte['grupo_id'] !== $this->grupoFiltroId) {
                continue;
            }

            $estado = (string) ($reporte['estado'] ?? '');
            $tipo = (string) ($reporte['tipo'] ?? '');
            $contadores['todos']++;

            if (array_key_exists($estado, $contadores)) {
                $contadores[$estado]++;
            }

            if ($tipo === ReporteEstudiante::TIPO_INASISTENCIA) {
                $contadores['inasistencia']++;
            }

            $coincide = match ($this->filtroEstado) {
                'todos' => true,
                'inasistencia' => $tipo === ReporteEstudiante::TIPO_INASISTENCIA,
                default => $estado === $this->filtroEstado,
            };

            if ($coincide) {
                $filtrados[] = $reporte;
            }
        }

        return [
            'contadores' => $contadores,
            'filtrados' => $filtrados,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function reporteActual(): ?array
    {
        if ($this->reporteSeleccionadoId === null) {
            return null;
        }

        return $this->buscarReporteEnMemoria($this->reporteSeleccionadoId);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buscarReporteEnMemoria(int $reporteId): ?array
    {
        foreach ($this->reportesCargados as $item) {
            if ($item['id'] === $reporteId) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @return array{inicio: ?Carbon, fin: ?Carbon}
     */
    private function resolverVentanaFechasPeriodo(Docente $docente, ?int $periodoId): array
    {
        if ($periodoId === null || ! PeriodoService::tablaDisponible()) {
            return ['inicio' => null, 'fin' => null];
        }

        $periodo = Periodo::query()
            ->delDocente((int) $docente->id)
            ->whereKey($periodoId)
            ->first();

        if (! $periodo) {
            return ['inicio' => null, 'fin' => null];
        }

        $inicio = $periodo->fechaInicioEfectiva()?->copy()->startOfDay();
        $fin = $periodo->clases_fin?->copy()->endOfDay()
            ?? $periodo->matricula_extra_fin?->copy()->endOfDay()
            ?? $periodo->matricula_fin?->copy()->endOfDay();

        return ['inicio' => $inicio, 'fin' => $fin];
    }

    private function docente(): Docente
    {
        if ($this->docenteCache !== null) {
            return $this->docenteCache;
        }

        $docente = Auth::user()?->docente;

        abort_unless(
            $docente,
            403,
            'El usuario no tiene un registro de docente.'
        );

        return $this->docenteCache = $docente;
    }

    private function cargarReportes(Docente $docente): void
    {
        if (! $this->tablaDisponible) {
            $this->reportesCargados = [];

            return;
        }

        $query = ReporteEstudiante::query()
            ->with(['estudiante.user', 'grupo.materia'])
            ->where('docente_id', $docente->id);

        if ($this->tienePeriodosConfigurados && $this->periodoFiltroIdInt() !== null && Grupo::columnaPeriodoDisponible()) {
            $periodoIdFiltro = $this->periodoFiltroIdInt();
            $grupoIdsPeriodo = array_map('intval', array_column($this->gruposOpciones, 'id'));
            $ventana = $this->resolverVentanaFechasPeriodo($docente, $periodoIdFiltro);

            $query->where(function ($q) use ($grupoIdsPeriodo, $ventana): void {
                if ($grupoIdsPeriodo !== []) {
                    $q->whereIn('grupo_id', $grupoIdsPeriodo);
                } else {
                    $q->whereRaw('1 = 0');
                }

                $q->orWhere(function ($sub) use ($ventana): void {
                    $sub->whereNull('grupo_id');
                    if ($ventana['inicio'] !== null) {
                        $sub->where('created_at', '>=', $ventana['inicio']);
                    }
                    if ($ventana['fin'] !== null) {
                        $sub->where('created_at', '<=', $ventana['fin']);
                    }
                    if ($ventana['inicio'] === null && $ventana['fin'] === null) {
                        $sub->whereRaw('1 = 0');
                    }
                });
            });
        }

        $this->reportesCargados = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (ReporteEstudiante $reporte): array {
                $estudianteNombre = trim((string) ($reporte->estudiante?->user?->name ?? ''));
                $estudianteTexto = $estudianteNombre !== '' ? $estudianteNombre : 'Estudiante';
                $estudianteEmail = trim((string) ($reporte->estudiante?->user?->email ?? ''));

                $materiaNombre = trim((string) ($reporte->grupo?->materia?->nombre ?? ''));
                $materiaTexto = $materiaNombre !== '' ? $materiaNombre : 'General';
                $grupoLabel = $reporte->grupo !== null
                    ? $materiaTexto.' · Semestre '.$reporte->grupo->semestre.' · '.$reporte->grupo->anio
                    : 'General';

                $fechaEventoCorta = ReportePresentacion::formatearFechaCorta($reporte->fecha_evento);
                $fechaCreacionBogota = $reporte->created_at?->copy()->timezone(ReporteEstudianteService::ZONA_HORARIA);
                $fechaCreacionCorta = ReportePresentacion::formatearFechaCorta($fechaCreacionBogota) ?? '';

                $soporteNombre = trim((string) ($reporte->soporte_nombre ?? ''));
                if ($soporteNombre === '' && $reporte->soporte_ruta) {
                    $soporteNombre = basename((string) $reporte->soporte_ruta);
                }

                $estado = (string) $reporte->estado;

                return [
                    'id' => (int) $reporte->id,
                    'grupo_id' => $reporte->grupo_id !== null ? (int) $reporte->grupo_id : null,
                    'estudiante_id' => (int) $reporte->estudiante_id,
                    'estudiante_nombre' => $estudianteTexto,
                    'estudiante_email' => $estudianteEmail,
                    'materia_nombre' => $materiaTexto,
                    'grupo_label' => $grupoLabel,
                    'enviado_a_todos' => (bool) $reporte->enviado_a_todos,
                    'tipo' => (string) $reporte->tipo,
                    'tipo_etiqueta' => $reporte->etiquetaTipo(),
                    'estado' => $estado,
                    'estado_etiqueta' => ReportePresentacion::etiquetaEstado($estado),
                    'fecha_evento_ymd' => $reporte->fecha_evento?->format('Y-m-d'),
                    'fecha_evento_corta' => $fechaEventoCorta,
                    'fecha_creacion_corta' => $fechaCreacionCorta,
                    'fecha_corta' => $fechaEventoCorta ?? $fechaCreacionCorta,
                    'mensaje' => (string) $reporte->mensaje,
                    'tiene_soporte' => $reporte->tieneSoporte(),
                    'soporte_nombre' => $soporteNombre !== '' ? $soporteNombre : null,
                    'soporte_extension' => $reporte->soporte_extension ? strtoupper((string) $reporte->soporte_extension) : null,
                    'soporte_tamano' => $reporte->tamanoFormateado(),
                    'respuesta_docente' => $reporte->respuesta_docente !== null && trim((string) $reporte->respuesta_docente) !== ''
                        ? (string) $reporte->respuesta_docente
                        : null,
                    'respondido_at_texto' => $reporte->respondido_at
                        ?->copy()
                        ->timezone(ReporteEstudianteService::ZONA_HORARIA)
                        ->format('d/m/Y h:i A'),
                    'leido_docente_at' => $reporte->leido_docente_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }

    private function cargarReportesEnviados(Docente $docente): void
    {
        if (! $this->tablaDocentesDisponible) {
            $this->reportesEnviadosCargados = [];

            return;
        }

        $totalPorGrupo = [];
        foreach ($this->gruposOpciones as $grupoOpc) {
            $totalPorGrupo[(int) $grupoOpc['id']] = (int) $grupoOpc['total_estudiantes'];
        }

        $query = ReporteDocente::query()
            ->with(['grupo.materia', 'estudiante.user'])
            ->where('docente_id', $docente->id);

        if ($this->tienePeriodosConfigurados && $this->periodoFiltroIdInt() !== null && Grupo::columnaPeriodoDisponible()) {
            $periodoIdFiltro = $this->periodoFiltroIdInt();
            $grupoIdsPeriodo = array_map('intval', array_column($this->gruposOpciones, 'id'));
            $ventana = $this->resolverVentanaFechasPeriodo($docente, $periodoIdFiltro);

            $query->where(function ($q) use ($grupoIdsPeriodo, $ventana): void {
                if ($grupoIdsPeriodo !== []) {
                    $q->whereIn('grupo_id', $grupoIdsPeriodo);
                } else {
                    $q->whereRaw('1 = 0');
                }

                $q->orWhere(function ($sub) use ($ventana): void {
                    $sub->whereNull('grupo_id');
                    if ($ventana['inicio'] !== null) {
                        $sub->where('created_at', '>=', $ventana['inicio']);
                    }
                    if ($ventana['fin'] !== null) {
                        $sub->where('created_at', '<=', $ventana['fin']);
                    }
                    if ($ventana['inicio'] === null && $ventana['fin'] === null) {
                        $sub->whereRaw('1 = 0');
                    }
                });
            });
        }

        if (ReporteDocenteService::tablaLecturasDisponible()) {
            $query->withCount([
                'lecturas as lecturas_leidas_count' => static fn ($q) => $q->whereNotNull('leido_at'),
            ]);
        }

        $this->reportesEnviadosCargados = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (ReporteDocente $reporte) use ($totalPorGrupo): array {
                $destTipo = (string) $reporte->destinatario_tipo;
                $grupoId = $reporte->grupo_id !== null ? (int) $reporte->grupo_id : null;
                $estudianteId = $reporte->estudiante_id !== null ? (int) $reporte->estudiante_id : null;

                $materiaNombre = trim((string) ($reporte->grupo?->materia?->nombre ?? ''));
                $materiaTexto = $materiaNombre !== '' ? $materiaNombre : 'Materia';
                $grupoCorto = $reporte->grupo !== null
                    ? $materiaTexto.' ('.$reporte->grupo->semestre.' - '.$reporte->grupo->anio.')'
                    : $materiaTexto;

                $estudianteNombre = trim((string) ($reporte->estudiante?->user?->name ?? ''));
                $estudianteTexto = $estudianteNombre !== '' ? $estudianteNombre : 'Estudiante';

                $lecturasLeidas = (int) ($reporte->lecturas_leidas_count ?? 0);

                if ($destTipo === ReporteDocente::DESTINATARIO_ADMINISTRACION) {
                    $destinatarioNombre = 'Administración Académica';
                    $subtituloDestino = 'Coordinación / Administración';
                    $estadoLecturaTexto = 'Registrado para Administración';
                } elseif ($destTipo === ReporteDocente::DESTINATARIO_INDIVIDUAL) {
                    $destinatarioNombre = $estudianteTexto;
                    $estudianteEmail = trim((string) ($reporte->estudiante?->user?->email ?? ''));
                    $subtituloDestino = $reporte->grupo !== null
                        ? $grupoCorto
                        : ($estudianteEmail !== '' ? $estudianteEmail : 'Estudiante');
                    $estadoLecturaTexto = $lecturasLeidas > 0
                        ? 'Leído por el estudiante'
                        : 'Pendiente de lectura';
                } elseif ($destTipo === ReporteDocente::DESTINATARIO_TODOS_GRUPOS) {
                    $destinatarioNombre = 'Todos los grupos';
                    $totalGrupos = count($this->gruposOpciones);
                    $totalEstudiantesUnicos = count($this->estudiantesOpciones);
                    $subtituloDestino = $totalGrupos.' '.($totalGrupos === 1 ? 'grupo' : 'grupos')
                        .' · '
                        .$totalEstudiantesUnicos.' '.($totalEstudiantesUnicos === 1 ? 'estudiante' : 'estudiantes');
                    $estadoLecturaTexto = $totalEstudiantesUnicos > 0
                        ? "Leído por {$lecturasLeidas} de {$totalEstudiantesUnicos}"
                        : ($lecturasLeidas > 0 ? "Leído por {$lecturasLeidas}" : 'Pendiente de lectura');
                } else {
                    $destinatarioNombre = $grupoCorto;
                    $totalEstudiantes = $grupoId !== null ? ($totalPorGrupo[$grupoId] ?? 0) : 0;
                    $subtituloDestino = $totalEstudiantes > 0
                        ? $totalEstudiantes.' '.($totalEstudiantes === 1 ? 'estudiante' : 'estudiantes')
                        : 'Grupo completo';
                    $estadoLecturaTexto = $totalEstudiantes > 0
                        ? "Leído por {$lecturasLeidas} de {$totalEstudiantes}"
                        : ($lecturasLeidas > 0 ? "Leído por {$lecturasLeidas}" : 'Pendiente de lectura');
                }

                $createdAtBogota = $reporte->created_at?->copy()->timezone(ReporteDocenteService::ZONA_HORARIA);
                $fechaCorta = ReportePresentacion::formatearFechaCorta($createdAtBogota) ?? '';

                $soporteNombre = trim((string) ($reporte->soporte_nombre ?? ''));
                if ($soporteNombre === '' && $reporte->soporte_ruta) {
                    $soporteNombre = basename((string) $reporte->soporte_ruta);
                }

                return [
                    'id' => (int) $reporte->id,
                    'destinatario_tipo' => $destTipo,
                    'destinatario_etiqueta' => $reporte->etiquetaDestinatario(),
                    'destinatario_nombre' => $destinatarioNombre,
                    'subtitulo_destino' => $subtituloDestino,
                    'grupo_id' => $grupoId,
                    'estudiante_id' => $estudianteId,
                    'tipo' => (string) $reporte->tipo,
                    'tipo_etiqueta' => $reporte->etiquetaTipo(),
                    'mensaje' => (string) $reporte->mensaje,
                    'copia_administracion' => (bool) $reporte->copia_administracion,
                    'estado' => (string) $reporte->estado,
                    'tiene_soporte' => $reporte->tieneSoporte(),
                    'soporte_nombre' => $soporteNombre !== '' ? $soporteNombre : null,
                    'soporte_extension' => $reporte->soporte_extension ? strtoupper((string) $reporte->soporte_extension) : null,
                    'soporte_tamano' => $reporte->tamanoFormateado(),
                    'lecturas_leidas_count' => $lecturasLeidas,
                    'estado_lectura_texto' => $estadoLecturaTexto,
                    'fecha_corta' => $fechaCorta,
                    'fecha_hora_texto' => $createdAtBogota?->format('d/m/Y h:i A') ?? '',
                ];
            })
            ->values()
            ->all();
    }
}
