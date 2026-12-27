<?php

namespace App\Livewire\Estudiante;

use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\ReporteDocente;
use App\Models\ReporteEstudiante;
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
    use WithFileUploads;

    public string $docenteId = '';

    public bool $enviarATodos = false;

    public string $tipo = ReporteEstudiante::TIPO_INASISTENCIA;

    public string $fechaEvento = '';

    public string $mensaje = '';

    public $soporte = null;

    public string $filtroEstado = 'todos';

    public string $vistaDerecha = 'enviados';

    #[Locked]
    public bool $tablaDisponible = true;

    #[Locked]
    public bool $tablaDocentesDisponible = true;

    #[Locked]
    public int $soporteInputKey = 0;

    /**
     * @var array<int, array{id: int, label: string, docente: string, area: ?string}>
     */
    #[Locked]
    public array $docentesOpciones = [];

    /**
     * @var array<int, array{
     *     id: int,
     *     tipo: string,
     *     tipo_etiqueta: string,
     *     estado: string,
     *     estado_etiqueta: string,
     *     enviado_a_todos: bool,
     *     docente_nombre: string,
     *     materia_nombre: string,
     *     titulo: string,
     *     subtitulo: string,
     *     fecha_corta: string,
     *     fecha_evento_corta: ?string,
     *     mensaje: string,
     *     tiene_soporte: bool,
     *     soporte_nombre: ?string,
     *     soporte_tamano: ?string,
     *     respuesta_docente: ?string,
     *     respondido_at_texto: ?string
     * }>
     */
    #[Locked]
    public array $reportesCargados = [];

    /**
     * @var array<int, array{
     *     id: int,
     *     tipo: string,
     *     tipo_etiqueta: string,
     *     destinatario_tipo: string,
     *     destinatario_etiqueta: string,
     *     docente_nombre: string,
     *     materia_nombre: string,
     *     grupo_label: string,
     *     fecha_corta: string,
     *     fecha_hora_texto: string,
     *     mensaje: string,
     *     tiene_soporte: bool,
     *     soporte_nombre: ?string,
     *     soporte_tamano: ?string,
     *     es_nuevo: bool
     * }>
     */
    #[Locked]
    public array $reportesRecibidosDocentes = [];

    private ?Estudiante $estudianteCache = null;

    public function mount(ReporteEstudianteService $service, ReporteDocenteService $docenteService): void
    {
        $estudiante = $this->estudiante();

        $this->fechaEvento = Carbon::now(ReporteEstudianteService::ZONA_HORARIA)->toDateString();
        $this->tablaDisponible = ReporteEstudianteService::tablaDisponible();
        $this->tablaDocentesDisponible = ReporteDocenteService::tablaDisponible();

        if (request()->query('tab') === 'recibidos') {
            $this->vistaDerecha = 'recibidos';
        }

        $grupos = $estudiante->grupos()
            ->with(['docente.user'])
            ->orderByDesc('anio')
            ->orderBy('semestre')
            ->orderBy('grupos.id')
            ->get()
            ->unique('id')
            ->values();

        $this->docentesOpciones = $grupos
            ->filter(static fn (Grupo $grupo): bool => $grupo->docente !== null)
            ->groupBy('docente_id')
            ->map(static function ($gruposDocente): array {
                /** @var Grupo $primerGrupo */
                $primerGrupo = $gruposDocente->first();
                /** @var Docente $docente */
                $docente = $primerGrupo->docente;
                $docenteNombre = trim((string) ($docente->user?->name ?? ''));
                $docenteTexto = $docenteNombre !== '' ? $docenteNombre : 'Docente';

                return [
                    'id' => (int) $docente->id,
                    'label' => $docente->etiquetaConArea(),
                    'docente' => $docenteTexto,
                    'area' => $docente->areaFormateada(),
                ];
            })
            ->sortBy(static fn (array $item): string => mb_strtolower($item['docente'], 'UTF-8'))
            ->values()
            ->all();

        if ($this->docentesOpciones !== []) {
            $this->docenteId = (string) $this->docentesOpciones[0]['id'];
        }

        if ($this->tablaDisponible) {
            $this->cargarReportes($estudiante);
            $service->marcarRespuestasLeidasEstudiante($estudiante);
        }

        if ($this->tablaDocentesDisponible) {
            $this->cargarReportesRecibidosDocentes($estudiante, $docenteService);
            $docenteService->marcarLeidosParaEstudiante($estudiante);
        }

        if ($this->tablaDisponible || $this->tablaDocentesDisponible) {
            $this->dispatch('reportes-badge-actualizado', conteo: 0);
        }
    }

    public function updatedEnviarATodos(): void
    {
        $this->resetValidation('docenteId');
    }

    public function updatedSoporte(): void
    {
        $this->resetValidation('soporte');
    }

    public function seleccionarTipo(string $tipo): void
    {
        if (! in_array($tipo, ReporteEstudiante::TIPOS, true)) {
            return;
        }

        $this->tipo = $tipo;
        $this->resetValidation(['tipo', 'fechaEvento']);
    }

    public function quitarSoporte(): void
    {
        $this->soporte = null;
        $this->soporteInputKey++;
        $this->resetValidation('soporte');
    }

    public function enviarReporte(ReporteEstudianteService $service): void
    {
        $this->resetValidation();

        if (! $this->tablaDisponible) {
            $this->addError(
                'reporte',
                'El módulo de reportes aún no está disponible porque la migración está pendiente.'
            );

            return;
        }

        $estudiante = $this->estudiante();

        $mapaCampos = [
            'docente_id' => 'docenteId',
            'grupo_id' => 'docenteId',
            'enviar_a_todos' => 'enviarATodos',
            'fecha_evento' => 'fechaEvento',
            'mensaje' => 'mensaje',
            'tipo' => 'tipo',
            'soporte' => 'soporte',
        ];

        try {
            $creados = $service->crearDesdeEstudiante(
                $estudiante,
                [
                    'tipo' => $this->tipo,
                    'enviar_a_todos' => $this->enviarATodos,
                    'docente_id' => $this->enviarATodos ? null : $this->docenteId,
                    'fecha_evento' => $this->fechaEvento,
                    'mensaje' => $this->mensaje,
                ],
                $this->soporte instanceof UploadedFile ? $this->soporte : null
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $propiedad = $mapaCampos[$campo] ?? $campo;
                $this->addError($propiedad, $mensajes[0]);
            }

            return;
        }

        $this->mensaje = '';
        $this->soporte = null;
        $this->soporteInputKey++;

        $this->cargarReportes($estudiante);

        session()->flash(
            'mensaje',
            $creados->count() > 1
                ? 'Reportes enviados correctamente a todos tus docentes.'
                : 'Reporte enviado correctamente.'
        );
    }

    public function cambiarFiltro(string $filtro): void
    {
        if (! in_array($filtro, ['todos', 'en_revision', 'aprobados', 'respondidos'], true)) {
            return;
        }

        $this->filtroEstado = $filtro;
    }

    public function cambiarVistaDerecha(string $vista): void
    {
        if (! in_array($vista, ['enviados', 'recibidos'], true)) {
            return;
        }

        $this->vistaDerecha = $vista;
    }

    public function render()
    {
        $contadores = [
            'todos' => count($this->reportesCargados),
            'en_revision' => 0,
            'aprobados' => 0,
            'respondidos' => 0,
        ];

        $reportesFiltrados = [];

        foreach ($this->reportesCargados as $reporte) {
            $estado = (string) ($reporte['estado'] ?? '');

            if ($estado === ReporteEstudiante::ESTADO_EN_REVISION) {
                $contadores['en_revision']++;
            } elseif ($estado === ReporteEstudiante::ESTADO_APROBADO) {
                $contadores['aprobados']++;
            } elseif (in_array($estado, [ReporteEstudiante::ESTADO_RESPONDIDO, ReporteEstudiante::ESTADO_RECHAZADO], true)) {
                $contadores['respondidos']++;
            }

            $coincide = match ($this->filtroEstado) {
                'en_revision' => $estado === ReporteEstudiante::ESTADO_EN_REVISION,
                'aprobados' => $estado === ReporteEstudiante::ESTADO_APROBADO,
                'respondidos' => in_array($estado, [ReporteEstudiante::ESTADO_RESPONDIDO, ReporteEstudiante::ESTADO_RECHAZADO], true),
                default => true,
            };

            if ($coincide) {
                $reportesFiltrados[] = $reporte;
            }
        }

        return view('components.estudiante.⚡reportes', [
            'contadores' => $contadores,
            'reportesFiltrados' => $reportesFiltrados,
        ])->layout('layouts.estudiante');
    }

    private function estudiante(): Estudiante
    {
        if ($this->estudianteCache !== null) {
            return $this->estudianteCache;
        }

        $estudiante = Auth::user()?->estudiante;

        abort_unless(
            $estudiante,
            403,
            'El usuario no tiene un registro de estudiante.'
        );

        return $this->estudianteCache = $estudiante;
    }

    private function cargarReportes(Estudiante $estudiante): void
    {
        if (! $this->tablaDisponible) {
            $this->reportesCargados = [];

            return;
        }

        $this->reportesCargados = ReporteEstudiante::query()
            ->with(['docente.user', 'grupo.materia'])
            ->where('estudiante_id', $estudiante->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (ReporteEstudiante $reporte): array {
                $docenteNombre = trim((string) ($reporte->docente?->user?->name ?? ''));
                $docenteTexto = $docenteNombre !== '' ? $docenteNombre : 'Docente';
                $docenteConArea = $reporte->docente?->etiquetaConArea() ?? $docenteTexto;
                $areaDocente = $reporte->docente?->areaFormateada();
                $materiaNombre = trim((string) ($reporte->grupo?->materia?->nombre ?? ''));
                $materiaTexto = $materiaNombre !== '' ? $materiaNombre : ($areaDocente ?? 'General');
                $tipoEtiqueta = $reporte->etiquetaTipo();

                $titulo = $reporte->enviado_a_todos
                    ? $tipoEtiqueta.' · Todos los docentes'
                    : $tipoEtiqueta.' · '.$docenteTexto;

                if ($reporte->enviado_a_todos) {
                    $subtitulo = $materiaNombre !== ''
                        ? $docenteConArea.' · '.$materiaNombre
                        : $docenteConArea;
                } else {
                    $subtitulo = $materiaNombre !== ''
                        ? $materiaNombre
                        : ($areaDocente ?? 'General');
                }

                $fechaEventoCorta = ReportePresentacion::formatearFechaCorta($reporte->fecha_evento);
                $fechaCreacionBogota = $reporte->created_at?->copy()->timezone(ReporteEstudianteService::ZONA_HORARIA);
                $fechaCreacionCorta = ReportePresentacion::formatearFechaCorta($fechaCreacionBogota);

                $soporteNombre = trim((string) ($reporte->soporte_nombre ?? ''));
                if ($soporteNombre === '' && $reporte->soporte_ruta) {
                    $soporteNombre = basename((string) $reporte->soporte_ruta);
                }

                $estado = (string) $reporte->estado;

                return [
                    'id' => (int) $reporte->id,
                    'tipo' => (string) $reporte->tipo,
                    'tipo_etiqueta' => $tipoEtiqueta,
                    'estado' => $estado,
                    'estado_etiqueta' => ReportePresentacion::etiquetaEstado($estado),
                    'enviado_a_todos' => (bool) $reporte->enviado_a_todos,
                    'docente_nombre' => $docenteTexto,
                    'materia_nombre' => $materiaTexto,
                    'titulo' => $titulo,
                    'subtitulo' => $subtitulo,
                    'fecha_corta' => $fechaEventoCorta ?? ($fechaCreacionCorta ?? ''),
                    'fecha_evento_corta' => $fechaEventoCorta,
                    'mensaje' => (string) $reporte->mensaje,
                    'tiene_soporte' => $reporte->tieneSoporte(),
                    'soporte_nombre' => $soporteNombre !== '' ? $soporteNombre : null,
                    'soporte_tamano' => $reporte->tamanoFormateado(),
                    'respuesta_docente' => $reporte->respuesta_docente !== null && trim((string) $reporte->respuesta_docente) !== ''
                        ? (string) $reporte->respuesta_docente
                        : null,
                    'respondido_at_texto' => $reporte->respondido_at
                        ?->copy()
                        ->timezone(ReporteEstudianteService::ZONA_HORARIA)
                        ->format('d/m/Y h:i A'),
                ];
            })
            ->values()
            ->all();
    }

    private function cargarReportesRecibidosDocentes(Estudiante $estudiante, ReporteDocenteService $docenteService): void
    {
        if (! $this->tablaDocentesDisponible) {
            $this->reportesRecibidosDocentes = [];

            return;
        }

        $this->reportesRecibidosDocentes = $docenteService
            ->obtenerRecibidosParaEstudiante($estudiante)
            ->map(function (ReporteDocente $reporte): array {
                $docenteNombre = trim((string) ($reporte->docente?->user?->name ?? ''));
                $docenteTexto = $docenteNombre !== '' ? $docenteNombre : 'Docente';
                $areaDocente = $reporte->docente?->areaFormateada();
                $materiaNombre = trim((string) ($reporte->grupo?->materia?->nombre ?? ''));

                if ($reporte->destinatario_tipo === ReporteDocente::DESTINATARIO_TODOS_GRUPOS) {
                    $materiaTexto = 'Todos los grupos';
                    $grupoLabel = 'Todos los grupos';
                } else {
                    $materiaTexto = $materiaNombre !== '' ? $materiaNombre : ($areaDocente ?? 'Reporte individual');
                    $grupoLabel = $reporte->grupo !== null
                        ? $materiaTexto.' ('.$reporte->grupo->semestre.' - '.$reporte->grupo->anio.')'
                        : ($areaDocente ?? 'Reporte individual');
                }

                $createdAtBogota = $reporte->created_at?->copy()->timezone(ReporteDocenteService::ZONA_HORARIA);
                $fechaCorta = ReportePresentacion::formatearFechaCorta($createdAtBogota) ?? '';

                $soporteNombre = trim((string) ($reporte->soporte_nombre ?? ''));
                if ($soporteNombre === '' && $reporte->soporte_ruta) {
                    $soporteNombre = basename((string) $reporte->soporte_ruta);
                }

                $lectura = $reporte->relationLoaded('lecturas')
                    ? $reporte->lecturas->first()
                    : null;

                return [
                    'id' => (int) $reporte->id,
                    'tipo' => (string) $reporte->tipo,
                    'tipo_etiqueta' => $reporte->etiquetaTipo(),
                    'destinatario_tipo' => (string) $reporte->destinatario_tipo,
                    'destinatario_etiqueta' => $reporte->etiquetaDestinatario(),
                    'docente_nombre' => $docenteTexto,
                    'materia_nombre' => $materiaTexto,
                    'grupo_label' => $grupoLabel,
                    'fecha_corta' => $fechaCorta,
                    'fecha_hora_texto' => $createdAtBogota?->format('d/m/Y h:i A') ?? '',
                    'mensaje' => (string) $reporte->mensaje,
                    'tiene_soporte' => $reporte->tieneSoporte(),
                    'soporte_nombre' => $soporteNombre !== '' ? $soporteNombre : null,
                    'soporte_tamano' => $reporte->tamanoFormateado(),
                    'es_nuevo' => $lectura === null || $lectura->leido_at === null,
                ];
            })
            ->values()
            ->all();
    }
}
