<?php

namespace App\Livewire\Docente;

use App\Livewire\Docente\Concerns\ConFiltroPeriodoDocente;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\GuiaEstudio;
use App\Models\RecursoReutilizacion;
use App\Services\GuiaEstudioService;
use App\Services\Ia\TemarioGuiaEstudioService;
use App\Services\PeriodoService;
use App\Services\RecursoReutilizacionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

class GuiasEstudio extends Component
{
    use ConFiltroPeriodoDocente;
    use WithFileUploads;

    public ?int $grupoFiltroId = null;

    public string $filtroVista = 'todas';

    public ?string $filtroEstado = null;

    public string $ordenFecha = 'mas_reciente';

    public bool $mostrarConsejos = true;

    #[Locked]
    public bool $mostrarModalGuia = false;

    #[Locked]
    public ?int $guiaEditandoId = null;

    #[Locked]
    public bool $guiaEditandoEstaPublicada = false;

    #[Locked]
    public ?string $archivoExistenteNombre = null;

    #[Locked]
    public int $archivoInputKey = 0;

    public ?int $formGrupoId = null;

    public string $formTitulo = '';

    public string $formDescripcion = '';

    public string $formContenidoDocumento = '';

    #[Locked]
    public bool $formTieneContenidoEditable = false;

    /**
     * @var array<int, array{clave: string, origen: string, titulo: string, nombre: ?string, ruta: ?string, mime: ?string, preview_data_uri: ?string}>
     */
    #[Locked]
    public array $formImagenesGuia = [];

    /**
     * Mapa interno bloqueado [clave => bloque_visual] para restaurar bloques `visual-ia` al compilar
     * sin exponer jamás código JSON en el editor del docente.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $formVisualesIaMapa = [];

    #[Locked]
    public int $formSiguienteNumeroImagen = 1;

    #[Locked]
    public int $editorContenidoVersion = 0;

    public $formImagenNueva = null;

    public string $formTema = '';

    public string $formFechaEnvio = '';

    public string $formHoraEnvio = '';

    public bool $formProgramarPublicacion = false;

    public string $formFechaPublicacion = '';

    public string $formHoraPublicacion = '';

    public $formArchivo = null;

    public bool $formEliminarArchivoExistente = false;

    public array $formEnlaces = [''];

    public bool $formEsIndividual = false;

    public array $formEstudianteIds = [];

    public string $formBusquedaEstudiante = '';

    #[Locked]
    public ?int $guiaEliminarId = null;

    #[Locked]
    public ?string $guiaEliminarTitulo = null;

    #[Locked]
    public ?int $guiaArchivarId = null;

    #[Locked]
    public ?string $guiaArchivarTitulo = null;

    #[Locked]
    public ?int $guiaTemarioId = null;

    #[Locked]
    public bool $editandoTemario = false;

    public string $formTemarioResumen = '';

    /**
     * @var array<int, array{titulo: string, duracion_horas: string, temas_texto: string, completado: bool}>
     */
    public array $formTemarioUnidades = [];

    // Modal Reutilizar en otro ciclo
    #[Locked]
    public bool $mostrarModalReutilizar = false;

    #[Locked]
    public ?int $reutilizarGuiaId = null;

    #[Locked]
    public string $reutilizarGuiaTitulo = '';

    public string $reutilizarPeriodoDestinoId = '';

    public string $reutilizarGrupoDestinoId = '';

    public bool $reutilizarPublicarInmediatamente = false;

    /**
     * @var array<int, array{id: int, etiqueta: string, grupos: array<int, array{id: int, materia_id: int, nombre: string, ciclo: string}>}>
     */
    #[Locked]
    public array $destinosReutilizacion = [];

    private ?Docente $docenteCache = null;

    /**
     * @var Collection<int, Grupo>|null
     */
    private ?Collection $gruposPropiosCache = null;

    /**
     * @var array<int, Collection<int, Estudiante>>
     */
    private array $estudiantesGrupoCache = [];

    private ?bool $tablaExisteCache = null;

    private ?bool $columnaProgramacionExisteCache = null;

    private ?bool $tablaTemariosExisteCache = null;

    public function mount(GuiaEstudioService $service, ?int $guia = null): void
    {
        $docente = $this->docente();
        $this->inicializarFiltroPeriodo();

        if ($this->tablaExiste()) {
            $debeMantener = app()->runningUnitTests()
                || Cache::add("guias_mantenimiento_docente:{$docente->id}", true, now()->addMinutes(5));

            if ($debeMantener) {
                $service->purgarArchivadasExpiradas($docente->id);

                if ($this->columnaProgramacionExiste()) {
                    $service->publicarProgramadasVencidas($docente->id);
                }
            }
        }

        if ($guia !== null) {
            if (! $this->tablaExiste()) {
                abort(404, 'La guía de estudio solicitada no existe.');
            }

            $guiaModel = GuiaEstudio::query()->with('grupo')->find($guia);

            if ($guiaModel === null) {
                abort(404, 'La guía de estudio solicitada no existe.');
            }

            if ((int) $guiaModel->docente_id !== (int) $docente->id) {
                abort(403, 'No tienes autorización para ver el temario de esta guía.');
            }

            if ($guiaModel->grupo !== null) {
                $this->inicializarFiltroPeriodo($guiaModel->grupo);
            }

            $this->guiaTemarioId = (int) $guiaModel->id;
            $this->editandoTemario = false;
        }

        $this->gruposPropios();
    }

    protected function alCambiarPeriodoFiltro(): void
    {
        $this->gruposPropiosCache = null;
        $this->estudiantesGrupoCache = [];
        $this->grupoFiltroId = null;
        $this->cerrarModalGuia();
        $this->cerrarVistaGuiaTemario();
        $this->cancelarArchivar();
        $this->cancelarEliminar();
        $this->cerrarModalReutilizar();
        $this->resetValidation();
    }

    public function abrirModalReutilizar(int $guiaId, RecursoReutilizacionService $reutilizacionService): void
    {
        $docente = $this->docente();
        $this->resetValidation('reutilizar');

        $guia = GuiaEstudio::query()
            ->with('grupo')
            ->where('docente_id', $docente->id)
            ->find($guiaId);

        if (! $guia) {
            return;
        }

        $destinos = $reutilizacionService->listarDestinosActivos(
            $docente,
            $guia->grupo?->periodo_id !== null ? (int) $guia->grupo->periodo_id : $this->periodoFiltroIdInt()
        );

        $this->destinosReutilizacion = $destinos;
        $this->reutilizarGuiaId = (int) $guia->id;
        $this->reutilizarGuiaTitulo = (string) $guia->titulo;
        $this->reutilizarPublicarInmediatamente = false;

        $primerPeriodo = $destinos[0] ?? null;
        $this->reutilizarPeriodoDestinoId = $primerPeriodo !== null ? (string) $primerPeriodo['id'] : '';
        $this->reutilizarGrupoDestinoId = $this->sugerirGrupoDestinoReutilizar($primerPeriodo, $guia->grupo?->materia_id);
        $this->mostrarModalReutilizar = true;
    }

    public function updatedReutilizarPeriodoDestinoId(): void
    {
        $periodo = collect($this->destinosReutilizacion)->firstWhere('id', (int) $this->reutilizarPeriodoDestinoId);
        $guia = $this->reutilizarGuiaId !== null
            ? GuiaEstudio::query()->with('grupo')->find($this->reutilizarGuiaId)
            : null;
        $this->reutilizarGrupoDestinoId = $this->sugerirGrupoDestinoReutilizar(
            is_array($periodo) ? $periodo : null,
            $guia?->grupo?->materia_id
        );
    }

    public function cerrarModalReutilizar(): void
    {
        $this->mostrarModalReutilizar = false;
        $this->reutilizarGuiaId = null;
        $this->reutilizarGuiaTitulo = '';
        $this->reutilizarPeriodoDestinoId = '';
        $this->reutilizarGrupoDestinoId = '';
        $this->reutilizarPublicarInmediatamente = false;
        $this->destinosReutilizacion = [];
        $this->resetValidation('reutilizar');
    }

    public function confirmarReutilizar(RecursoReutilizacionService $reutilizacionService): void
    {
        if ($this->reutilizarGuiaId === null) {
            return;
        }

        $this->resetValidation('reutilizar');

        if (! ctype_digit($this->reutilizarPeriodoDestinoId) || ! ctype_digit($this->reutilizarGrupoDestinoId)) {
            $this->addError('reutilizar', 'Selecciona un ciclo y una asignatura destino válidos.');

            return;
        }

        try {
            $reutilizacionService->reutilizarGuiaEstudio(
                $this->docente(),
                $this->reutilizarGuiaId,
                (int) $this->reutilizarPeriodoDestinoId,
                (int) $this->reutilizarGrupoDestinoId,
                $this->reutilizarPublicarInmediatamente
            );
        } catch (ValidationException $e) {
            $this->addError('reutilizar', collect($e->errors())->flatten()->first() ?? 'No se pudo reutilizar la guía.');

            return;
        }

        $periodoSel = collect($this->destinosReutilizacion)->firstWhere('id', (int) $this->reutilizarPeriodoDestinoId);
        $etiquetaDestino = is_array($periodoSel) ? (string) ($periodoSel['etiqueta'] ?? 'el nuevo ciclo') : 'el nuevo ciclo';

        $this->cerrarModalReutilizar();
        session()->flash('mensaje', "Guía de estudio reutilizada en {$etiquetaDestino} sin duplicar el archivo.");
    }

    /**
     * @param  array<string, mixed>|null  $periodo
     */
    private function sugerirGrupoDestinoReutilizar(?array $periodo, ?int $materiaId): string
    {
        $grupos = is_array($periodo['grupos'] ?? null) ? $periodo['grupos'] : [];
        if ($grupos === []) {
            return '';
        }

        if ($materiaId !== null) {
            foreach ($grupos as $g) {
                if ((int) ($g['materia_id'] ?? 0) === (int) $materiaId) {
                    return (string) $g['id'];
                }
            }
        }

        return (string) $grupos[0]['id'];
    }

    public function updatedGrupoFiltroId(mixed $valor): void
    {
        $this->resetValidation(['grupoFiltro', 'temario']);
        $this->cerrarVistaGuiaTemario();

        if ($valor === '' || $valor === null) {
            $this->grupoFiltroId = null;

            return;
        }

        $grupoId = is_numeric($valor) ? (int) $valor : 0;

        if (! $this->gruposPropios()->contains('id', $grupoId)) {
            $this->grupoFiltroId = null;
            $this->addError(
                'grupoFiltro',
                'La materia seleccionada no pertenece al docente autenticado.'
            );

            return;
        }

        $this->grupoFiltroId = $grupoId;
    }

    public function updatedOrdenFecha(mixed $valor): void
    {
        if (! in_array($valor, ['mas_reciente', 'esta_semana', 'este_mes', 'todos'], true)) {
            $this->ordenFecha = 'mas_reciente';
        }
    }

    public function seleccionarFiltroVista(string $vista): void
    {
        if (! in_array($vista, ['todas', 'individuales', 'temas', 'fecha'], true)) {
            return;
        }

        $this->cerrarVistaGuiaTemario();
        $this->filtroVista = $vista;
        $this->filtroEstado = null;
    }

    public function seleccionarEstado(string $estado): void
    {
        if (! in_array($estado, [
            GuiaEstudio::ESTADO_PUBLICADA,
            GuiaEstudio::ESTADO_BORRADOR,
            GuiaEstudio::ESTADO_ARCHIVADA,
        ], true)) {
            return;
        }

        $this->cerrarVistaGuiaTemario();
        $this->filtroEstado = $estado;
        $this->filtroVista = 'todas';
    }

    public function abrirVistaGuiaTemario(int $guiaId): void
    {
        $this->resetValidation(['guia', 'temario']);

        if (! $this->tablaExiste()) {
            return;
        }

        $guia = $this->buscarGuiaPropia($guiaId);

        if ($guia === null) {
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

            return;
        }

        $this->guiaTemarioId = (int) $guia->id;
        $this->editandoTemario = false;
        $this->limpiarEditorTemario();
    }

    #[On('ia-guias-estudio-actualizadas')]
    public function sincronizarDesdeAsistenteIa(): void
    {
        // Livewire vuelve a renderizar el listado, contadores y la vista de temario abierta.
    }

    public function cerrarVistaGuiaTemario(): void
    {
        $this->resetValidation('temario');
        $this->guiaTemarioId = null;
        $this->editandoTemario = false;
        $this->limpiarEditorTemario();
    }

    public function alternarUnidadCompletada(int $numeroUnidad): void
    {
        $this->resetValidation('temario');

        if (! $this->asegurarPeriodoEditable(null, 'temario')) {
            return;
        }

        if ($this->guiaTemarioId === null || ! $this->tablaExiste() || ! $this->tablaTemariosExiste()) {
            return;
        }

        $guia = $this->buscarGuiaPropia($this->guiaTemarioId);

        if ($guia === null) {
            $this->cerrarVistaGuiaTemario();
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

            return;
        }

        if (! $this->asegurarPeriodoEditable($guia->grupo, 'temario')) {
            return;
        }

        try {
            app(TemarioGuiaEstudioService::class)->alternarUnidadCompletada(
                $this->docente(),
                $guia,
                $numeroUnidad,
            );
        } catch (ValidationException $e) {
            foreach (collect($e->errors())->flatten() as $mensaje) {
                $this->addError('temario', (string) $mensaje);
            }
        }
    }

    public function iniciarEdicionTemario(): void
    {
        $this->resetValidation('temario');

        if (! $this->asegurarPeriodoEditable(null, 'temario')) {
            return;
        }

        if ($this->guiaTemarioId === null || ! $this->tablaExiste()) {
            return;
        }

        if (! $this->tablaTemariosExiste()) {
            $this->addError('temario', 'La tabla de temarios aún no ha sido creada en la base de datos.');

            return;
        }

        $guia = $this->buscarGuiaPropia($this->guiaTemarioId);

        if ($guia === null) {
            $this->cerrarVistaGuiaTemario();
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

            return;
        }

        if (! $this->asegurarPeriodoEditable($guia->grupo, 'temario')) {
            return;
        }

        $temario = $guia->temario;

        if ($temario !== null && is_array($temario->unidades) && $temario->unidades !== []) {
            $this->formTemarioResumen = (string) ($temario->resumen ?? '');
            $this->formTemarioUnidades = collect($temario->unidades)
                ->map(static function (mixed $unidad): array {
                    $u = is_array($unidad) ? $unidad : [];
                    $temas = array_map(
                        static fn (mixed $tema): string => trim((string) $tema),
                        (array) ($u['temas'] ?? [])
                    );

                    return [
                        'titulo' => (string) ($u['titulo'] ?? ''),
                        'duracion_horas' => isset($u['duracion_horas']) && $u['duracion_horas'] !== null
                            ? (string) (int) $u['duracion_horas']
                            : '',
                        'temas_texto' => implode("\n", array_filter($temas, static fn (string $t): bool => $t !== '')),
                        'completado' => (bool) ($u['completado'] ?? false),
                    ];
                })
                ->values()
                ->all();
        } else {
            $this->formTemarioResumen = '';
            $this->formTemarioUnidades = [[
                'titulo' => '',
                'duracion_horas' => '',
                'temas_texto' => '',
                'completado' => false,
            ]];
        }

        $this->editandoTemario = true;
    }

    public function cancelarEdicionTemario(): void
    {
        $this->resetValidation('temario');
        $this->editandoTemario = false;
        $this->limpiarEditorTemario();
    }

    public function agregarUnidadTemario(): void
    {
        $this->resetValidation('temario');

        if (! $this->asegurarPeriodoEditable(null, 'temario')) {
            return;
        }

        if (count($this->formTemarioUnidades) >= TemarioGuiaEstudioService::MAX_UNIDADES) {
            $this->addError(
                'temario',
                'El temario admite como máximo '.TemarioGuiaEstudioService::MAX_UNIDADES.' unidades.'
            );

            return;
        }

        $this->formTemarioUnidades[] = [
            'titulo' => '',
            'duracion_horas' => '',
            'temas_texto' => '',
            'completado' => false,
        ];
    }

    public function eliminarUnidadTemario(int $indice): void
    {
        $this->resetValidation('temario');

        if (! $this->asegurarPeriodoEditable(null, 'temario')) {
            return;
        }

        if (! array_key_exists($indice, $this->formTemarioUnidades)) {
            return;
        }

        if (count($this->formTemarioUnidades) <= 1) {
            $this->addError('temario', 'El temario debe tener al menos una unidad.');

            return;
        }

        unset($this->formTemarioUnidades[$indice]);
        $this->formTemarioUnidades = array_values($this->formTemarioUnidades);
    }

    public function guardarEdicionTemario(): void
    {
        $this->resetValidation('temario');

        if (! $this->asegurarPeriodoEditable(null, 'temario')) {
            return;
        }

        if ($this->guiaTemarioId === null || ! $this->tablaExiste()) {
            return;
        }

        if (! $this->tablaTemariosExiste()) {
            $this->addError('temario', 'La tabla de temarios aún no ha sido creada en la base de datos.');

            return;
        }

        $guia = $this->buscarGuiaPropia($this->guiaTemarioId);

        if ($guia === null) {
            $this->cerrarVistaGuiaTemario();
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

            return;
        }

        if (! $this->asegurarPeriodoEditable($guia->grupo, 'temario')) {
            return;
        }

        $unidadesPayload = [];

        foreach ($this->formTemarioUnidades as $item) {
            $lineas = preg_split('/\r\n|\r|\n/', (string) ($item['temas_texto'] ?? '')) ?: [];
            $temas = array_values(array_filter(
                array_map(static fn (string $linea): string => trim($linea), $lineas),
                static fn (string $linea): bool => $linea !== ''
            ));
            $horasRaw = trim((string) ($item['duracion_horas'] ?? ''));

            $unidadesPayload[] = [
                'titulo' => trim((string) ($item['titulo'] ?? '')),
                'duracion_horas' => $horasRaw === '' ? null : $horasRaw,
                'temas' => $temas,
                'completado' => (bool) ($item['completado'] ?? false),
            ];
        }

        try {
            app(TemarioGuiaEstudioService::class)->actualizarTemarioDocente(
                $this->docente(),
                $guia,
                $unidadesPayload,
                $this->formTemarioResumen,
            );
        } catch (ValidationException $e) {
            foreach (collect($e->errors())->flatten() as $mensaje) {
                $this->addError('temario', (string) $mensaje);
            }

            return;
        }

        $this->editandoTemario = false;
        $this->limpiarEditorTemario();
        session()->flash('mensaje', 'El temario de la guía fue actualizado correctamente.');
    }

    public function ocultarConsejos(): void
    {
        $this->mostrarConsejos = false;
    }

    public function abrirNuevaGuia(): void
    {
        $this->resetValidation();

        if (! $this->asegurarPeriodoEditable(null, 'guia')) {
            return;
        }

        $this->limpiarFormularioModal();

        $ahoraBogota = Carbon::now('America/Bogota');

        $this->formGrupoId = $this->grupoFiltroId ?? $this->gruposPropios()->first()?->id;
        $this->formFechaEnvio = $ahoraBogota->format('Y-m-d');
        $this->formHoraEnvio = $ahoraBogota->format('H:i');
        $this->formEnlaces = [''];
        $this->mostrarModalGuia = true;
    }

    public function abrirEditarGuia(int $guiaId): void
    {
        $this->resetValidation();

        if (! $this->asegurarPeriodoEditable(null, 'guia')) {
            return;
        }

        if (! $this->tablaExiste()) {
            return;
        }

        $guia = $this->buscarGuiaPropia($guiaId);

        if ($guia === null) {
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

            return;
        }

        if (! $this->asegurarPeriodoEditable($guia->grupo, 'guia')) {
            return;
        }

        if (! $guia->esBorrador() && ! $guia->estaPublicada()) {
            $this->addError('guia', 'No se pueden editar guías archivadas. Restáurala primero para modificarla.');

            return;
        }

        $this->limpiarFormularioModal();

        $envioBogota = ($guia->envio_at ?? $guia->created_at ?? Carbon::now())
            ->copy()
            ->timezone('America/Bogota');

        $this->guiaEditandoId = $guia->id;
        $this->guiaEditandoEstaPublicada = $guia->estaPublicada();
        $this->formGrupoId = $guia->grupo_id;
        $this->formTitulo = $guia->titulo;
        $this->formDescripcion = $guia->descripcion ?? '';

        if (GuiaEstudioService::columnasContenidoIaDisponibles()) {
            $preparado = app(GuiaEstudioService::class)->prepararContenidoParaEditor(
                (string) ($guia->contenido_documento ?? ''),
                GuiaEstudioService::columnaImagenesAdjuntasDisponible() ? $guia->imagenesAdjuntasLista() : []
            );

            $this->formContenidoDocumento = $preparado['contenido_editor'];
            $this->cargarImagenesPreparadas($preparado['imagenes'], $preparado['siguiente_numero']);
            $this->formTieneContenidoEditable = $guia->tieneContenidoDocumento() || $guia->esGeneradaPorIa();
        } else {
            $this->formContenidoDocumento = '';
            $this->formTieneContenidoEditable = false;
        }

        $this->editorContenidoVersion++;

        $this->formTema = $guia->tema;
        $this->formFechaEnvio = $envioBogota->format('Y-m-d');
        $this->formHoraEnvio = $envioBogota->format('H:i');
        $this->formProgramarPublicacion = (bool) $guia->publicacion_programada || $guia->programada_at !== null;

        if ($guia->programada_at !== null) {
            $programadaBogota = $guia->programada_at->copy()->timezone('America/Bogota');
            $this->formFechaPublicacion = $programadaBogota->format('Y-m-d');
            $this->formHoraPublicacion = $programadaBogota->format('H:i');
        }

        $this->archivoExistenteNombre = $guia->archivo_nombre;
        $this->formEliminarArchivoExistente = false;

        $enlaces = $guia->enlacesLista();
        $this->formEnlaces = $enlaces !== [] ? $enlaces : [''];

        $this->formEsIndividual = (bool) $guia->es_individual;
        $this->formEstudianteIds = $guia->estudiantes()
            ->pluck('estudiantes.id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();
        $this->formBusquedaEstudiante = '';

        $this->mostrarModalGuia = true;
    }

    public function cerrarModalGuia(): void
    {
        $this->resetValidation();
        $this->limpiarFormularioModal();
        $this->mostrarModalGuia = false;
    }

    public function alternarEditorContenido(): void
    {
        $this->resetValidation(['formContenidoDocumento', 'formImagenNueva', 'formMaterial']);
        $this->formTieneContenidoEditable = ! $this->formTieneContenidoEditable;

        if ($this->formTieneContenidoEditable) {
            $this->editorContenidoVersion++;
        }
    }

    public function updatedFormImagenNueva(): void
    {
        $this->resetValidation(['formImagenNueva', 'formContenidoDocumento']);

        if ($this->formImagenNueva === null) {
            return;
        }

        if (! $this->asegurarPeriodoEditable(null, 'formImagenNueva')) {
            $this->formImagenNueva = null;

            return;
        }

        if (count($this->formImagenesGuia) >= GuiaEstudioService::MAX_IMAGENES_GUIA) {
            $this->formImagenNueva = null;
            $this->addError(
                'formImagenNueva',
                'Puedes agregar como máximo '.GuiaEstudioService::MAX_IMAGENES_GUIA.' imágenes por guía.'
            );

            return;
        }

        try {
            $info = app(GuiaEstudioService::class)->guardarImagenTemporalDocente(
                $this->docente(),
                $this->formImagenNueva
            );
        } catch (ValidationException $e) {
            $this->formImagenNueva = null;

            foreach (collect($e->errors())->flatten() as $mensaje) {
                $this->addError('formImagenNueva', (string) $mensaje);
            }

            return;
        }

        $numero = max(1, $this->formSiguienteNumeroImagen);

        while ($this->existeClaveImagen("img{$numero}")) {
            $numero++;
        }

        $clave = "img{$numero}";
        $this->formSiguienteNumeroImagen = $numero + 1;

        $this->formImagenesGuia[] = [
            'clave' => $clave,
            'origen' => 'archivo',
            'titulo' => $info['titulo'],
            'nombre' => $info['nombre'],
            'ruta' => $info['ruta'],
            'mime' => $info['mime'],
            'preview_data_uri' => $info['preview_data_uri'],
        ];

        $this->formImagenNueva = null;
        $this->formTieneContenidoEditable = true;
        $this->dispatch('guia-editor-imagen-agregada', clave: $clave);
    }

    public function eliminarImagenGuia(string $clave): void
    {
        $this->resetValidation('formImagenNueva');

        if (! $this->asegurarPeriodoEditable(null, 'formImagenNueva')) {
            return;
        }

        $claveNorm = mb_strtolower(trim($clave), 'UTF-8');

        if (preg_match('/^img\d+$/', $claveNorm) !== 1) {
            return;
        }

        $docenteId = (int) $this->docente()->id;
        $encontrada = false;
        $restantes = [];

        foreach ($this->formImagenesGuia as $img) {
            if (($img['clave'] ?? '') === $claveNorm) {
                $encontrada = true;

                if (($img['origen'] ?? '') === 'archivo' && is_string($img['ruta'] ?? null)) {
                    app(GuiaEstudioService::class)->eliminarImagenTemporalDeDocente($img['ruta'], $docenteId);
                }

                continue;
            }

            $restantes[] = $img;
        }

        if (! $encontrada) {
            return;
        }

        $this->formImagenesGuia = array_values($restantes);
        unset($this->formVisualesIaMapa[$claveNorm]);

        $claveEsc = preg_quote($claveNorm, '/');
        $limpio = (string) preg_replace(
            '/\[\[\s*IMAGEN\s*:\s*'.$claveEsc.'\s*\]\]|\(\s*[x×✕]?\s*'.$claveEsc.'\s*\)|\[\s*'.$claveEsc.'\s*\]/iu',
            '',
            $this->formContenidoDocumento
        );
        $limpio = (string) preg_replace("/[ \t]{2,}/", ' ', $limpio);
        $limpio = (string) preg_replace("/\n{3,}/", "\n\n", $limpio);
        $this->formContenidoDocumento = trim($limpio);

        $this->dispatch('guia-editor-quitar-imagen', clave: $claveNorm);
    }

    public function updatedFormGrupoId(mixed $valor): void
    {
        $this->resetValidation(['formGrupoId', 'formEstudianteIds']);
        $this->formEstudianteIds = [];
        $this->formBusquedaEstudiante = '';

        if ($valor === '' || $valor === null) {
            $this->formGrupoId = null;

            return;
        }

        $grupoId = is_numeric($valor) ? (int) $valor : 0;

        if (! $this->gruposPropios()->contains('id', $grupoId)) {
            $this->formGrupoId = null;
            $this->addError('formGrupoId', 'La materia seleccionada no pertenece al docente autenticado.');

            return;
        }

        $this->formGrupoId = $grupoId;
    }

    public function updatedFormProgramarPublicacion(): void
    {
        $this->resetValidation(['formFechaPublicacion', 'formHoraPublicacion']);
    }

    public function updatedFormArchivo(): void
    {
        $this->resetValidation(['formArchivo', 'formMaterial']);

        if ($this->formArchivo !== null) {
            $this->formEliminarArchivoExistente = false;
        }
    }

    public function quitarArchivo(): void
    {
        $this->resetValidation(['formArchivo', 'formMaterial']);

        if ($this->formArchivo !== null) {
            $this->formArchivo = null;
            $this->archivoInputKey++;

            return;
        }

        if ($this->archivoExistenteNombre !== null) {
            $this->formEliminarArchivoExistente = true;
            $this->archivoInputKey++;
        }
    }

    public function agregarEnlace(): void
    {
        $this->resetValidation(['formEnlaces', 'formMaterial']);

        if (count($this->formEnlaces) >= GuiaEstudioService::MAX_ENLACES) {
            $this->addError(
                'formEnlaces',
                'Puedes agregar como máximo '.GuiaEstudioService::MAX_ENLACES.' enlaces por guía.'
            );

            return;
        }

        $this->formEnlaces[] = '';
    }

    public function eliminarEnlace(int $indice): void
    {
        $this->resetValidation(['formEnlaces', 'formMaterial']);

        if (! array_key_exists($indice, $this->formEnlaces)) {
            return;
        }

        unset($this->formEnlaces[$indice]);
        $this->formEnlaces = array_values($this->formEnlaces);

        if ($this->formEnlaces === []) {
            $this->formEnlaces = [''];
        }
    }

    public function updatedFormEsIndividual(mixed $valor): void
    {
        $this->resetValidation('formEstudianteIds');

        if (! $valor) {
            $this->formEstudianteIds = [];
        }
    }

    public function guardarBorrador(GuiaEstudioService $service): void
    {
        $this->persistirGuia($service, false);
    }

    public function guardarYPublicar(GuiaEstudioService $service): void
    {
        $this->persistirGuia($service, true);
    }

    public function publicarGuia(int $guiaId, GuiaEstudioService $service): void
    {
        $this->resetValidation('guia');

        if (! $this->asegurarPeriodoEditable(null, 'guia')) {
            return;
        }

        if (! $this->tablaExiste()) {
            return;
        }

        $guia = $this->buscarGuiaPropia($guiaId);

        if ($guia === null) {
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

            return;
        }

        if (! $this->asegurarPeriodoEditable($guia->grupo, 'guia')) {
            return;
        }

        try {
            $service->publicarBorrador($guia, $this->docente());
            session()->flash('mensaje', 'La guía fue publicada correctamente.');
        } catch (ValidationException $e) {
            $this->mapearErroresValidacion($e);
        }
    }

    public function solicitarArchivar(int $guiaId): void
    {
        $this->resetValidation('guia');

        if (! $this->asegurarPeriodoEditable(null, 'guia')) {
            return;
        }

        if (! $this->tablaExiste()) {
            return;
        }

        $guia = $this->buscarGuiaPropia($guiaId);

        if ($guia === null) {
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

            return;
        }

        if (! $this->asegurarPeriodoEditable($guia->grupo, 'guia')) {
            return;
        }

        if ($guia->estaArchivada()) {
            $this->addError('guia', 'La guía ya se encuentra archivada.');

            return;
        }

        $this->guiaArchivarId = $guia->id;
        $this->guiaArchivarTitulo = $guia->titulo;
    }

    public function cancelarArchivar(): void
    {
        $this->guiaArchivarId = null;
        $this->guiaArchivarTitulo = null;
    }

    public function confirmarArchivar(GuiaEstudioService $service): void
    {
        $this->resetValidation('guia');

        if (! $this->asegurarPeriodoEditable(null, 'guia')) {
            $this->cancelarArchivar();

            return;
        }

        if (! $this->tablaExiste() || $this->guiaArchivarId === null) {
            $this->cancelarArchivar();

            return;
        }

        $guia = $this->buscarGuiaPropia($this->guiaArchivarId);

        if ($guia === null) {
            $this->cancelarArchivar();
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

            return;
        }

        if (! $this->asegurarPeriodoEditable($guia->grupo, 'guia')) {
            $this->cancelarArchivar();

            return;
        }

        try {
            $service->archivar($guia, $this->docente());
            $this->cancelarArchivar();

            session()->flash(
                'mensaje',
                'La guía fue archivada. Ya no es visible para los estudiantes y se eliminará automáticamente después de 30 días.'
            );
        } catch (ValidationException $e) {
            $this->cancelarArchivar();
            $this->mapearErroresValidacion($e);
        }
    }

    public function restaurarGuia(int $guiaId, GuiaEstudioService $service): void
    {
        $this->resetValidation('guia');

        if (! $this->asegurarPeriodoEditable(null, 'guia')) {
            return;
        }

        if (! $this->tablaExiste()) {
            return;
        }

        $guia = $this->buscarGuiaPropia($guiaId);

        if ($guia === null) {
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

            return;
        }

        if (! $this->asegurarPeriodoEditable($guia->grupo, 'guia')) {
            return;
        }

        try {
            $service->restaurar($guia, $this->docente());
            session()->flash('mensaje', 'La guía fue restaurada correctamente.');
        } catch (ValidationException $e) {
            $this->mapearErroresValidacion($e);
        }
    }

    public function solicitarEliminar(int $guiaId): void
    {
        $this->resetValidation('guia');

        if (! $this->asegurarPeriodoEditable(null, 'guia')) {
            return;
        }

        if (! $this->tablaExiste()) {
            return;
        }

        $guia = $this->buscarGuiaPropia($guiaId);

        if ($guia === null) {
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

            return;
        }

        if (! $this->asegurarPeriodoEditable($guia->grupo, 'guia')) {
            return;
        }

        $this->guiaEliminarId = $guia->id;
        $this->guiaEliminarTitulo = $guia->titulo;
    }

    public function cancelarEliminar(): void
    {
        $this->guiaEliminarId = null;
        $this->guiaEliminarTitulo = null;
    }

    public function confirmarEliminar(GuiaEstudioService $service): void
    {
        $this->resetValidation('guia');

        if (! $this->asegurarPeriodoEditable(null, 'guia')) {
            $this->cancelarEliminar();

            return;
        }

        if (! $this->tablaExiste() || $this->guiaEliminarId === null) {
            $this->cancelarEliminar();

            return;
        }

        $guia = $this->buscarGuiaPropia($this->guiaEliminarId);

        if ($guia === null) {
            $this->cancelarEliminar();
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

            return;
        }

        if (! $this->asegurarPeriodoEditable($guia->grupo, 'guia')) {
            $this->cancelarEliminar();

            return;
        }

        $eliminadaId = $guia->id;

        $service->eliminar($guia, $this->docente());

        if ($this->guiaEditandoId === $eliminadaId) {
            $this->cerrarModalGuia();
        }

        if ($this->guiaTemarioId === $eliminadaId) {
            $this->cerrarVistaGuiaTemario();
        }

        $this->cancelarEliminar();
        session()->flash('mensaje', 'La guía fue eliminada permanentemente.');
    }

    public function render()
    {
        $grupos = $this->gruposPropios();
        $tablaDisponible = $this->tablaExiste();
        $tablaTemariosDisponible = $tablaDisponible && $this->tablaTemariosExiste();

        $contadores = [
            'total' => 0,
            'publicadas' => 0,
            'borradores' => 0,
            'archivadas' => 0,
        ];
        $ultimaActualizacionTexto = 'Sin registros';
        $guias = collect();
        $estudiantesGrupoModal = collect();
        $estudiantesGrupoTotal = 0;
        $guiaTemario = null;
        $temarioActual = null;
        $elegibilidadTemarioIa = ['elegible' => false, 'motivo' => null];

        if ($tablaDisponible) {
            $docente = $this->docente();
            $grupoIdsPeriodo = $grupos->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            $sinGruposEnPeriodo = $this->tienePeriodosConfigurados && $grupoIdsPeriodo === [];

            $resumenPorEstado = $sinGruposEnPeriodo
                ? collect()
                : GuiaEstudio::query()
                    ->where('docente_id', $docente->id)
                    ->when(
                        $this->tienePeriodosConfigurados,
                        fn (Builder $query) => $query->whereIn('grupo_id', $grupoIdsPeriodo)
                    )
                    ->when(
                        $this->grupoFiltroId !== null,
                        fn (Builder $query) => $query->where('grupo_id', $this->grupoFiltroId)
                    )
                    ->selectRaw('estado, COUNT(*) as cantidad, MAX(updated_at) as ultima_fecha')
                    ->groupBy('estado')
                    ->get();

            $ultimaFecha = null;

            foreach ($resumenPorEstado as $fila) {
                $cantidad = (int) $fila->cantidad;

                if ($fila->estado === GuiaEstudio::ESTADO_PUBLICADA) {
                    $contadores['publicadas'] = $cantidad;
                } elseif ($fila->estado === GuiaEstudio::ESTADO_BORRADOR) {
                    $contadores['borradores'] = $cantidad;
                } elseif ($fila->estado === GuiaEstudio::ESTADO_ARCHIVADA) {
                    $contadores['archivadas'] = $cantidad;
                }

                if ($fila->ultima_fecha !== null) {
                    $fechaFila = Carbon::parse($fila->ultima_fecha, config('app.timezone'));

                    if ($ultimaFecha === null || $fechaFila->greaterThan($ultimaFecha)) {
                        $ultimaFecha = $fechaFila;
                    }
                }
            }

            $contadores['total'] = $contadores['publicadas']
                + $contadores['borradores']
                + $contadores['archivadas'];

            $ultimaActualizacionTexto = $this->formatearUltimaActualizacion($ultimaFecha);

            if ($this->guiaTemarioId !== null) {
                $relaciones = ['grupo.materia'];
                if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
                    $relaciones[] = 'grupo.periodo';
                }

                if ($tablaTemariosDisponible) {
                    $relaciones[] = 'temario';
                }

                $guiaTemario = $sinGruposEnPeriodo
                    ? null
                    : GuiaEstudio::query()
                        ->with($relaciones)
                        ->whereKey($this->guiaTemarioId)
                        ->where('docente_id', $docente->id)
                        ->when(
                            $this->tienePeriodosConfigurados,
                            fn (Builder $q) => $q->whereIn('grupo_id', $grupoIdsPeriodo)
                        )
                        ->first();

                if ($guiaTemario === null) {
                    $this->guiaTemarioId = null;
                    $this->editandoTemario = false;
                    $this->limpiarEditorTemario();
                } else {
                    $temarioActual = $tablaTemariosDisponible ? $guiaTemario->temario : null;
                    $elegibilidadTemarioIa = app(TemarioGuiaEstudioService::class)
                        ->esGuiaElegibleParaTemarioIa($guiaTemario);
                }
            }

            if ($guiaTemario === null) {
                if ($sinGruposEnPeriodo) {
                    $guias = collect();
                } else {
                    $relacionesGuias = ['grupo.materia'];
                    if (Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible()) {
                        $relacionesGuias[] = 'grupo.periodo';
                    }

                    $query = GuiaEstudio::query()
                        ->with($relacionesGuias)
                        ->withCount('estudiantes')
                        ->where('docente_id', $docente->id)
                        ->when(
                            $this->tienePeriodosConfigurados,
                            fn (Builder $q) => $q->whereIn('grupo_id', $grupoIdsPeriodo)
                        )
                        ->when(
                            $this->grupoFiltroId !== null,
                            fn (Builder $q) => $q->where('grupo_id', $this->grupoFiltroId)
                        );

                    if ($this->filtroEstado !== null) {
                        $query->where('estado', $this->filtroEstado);
                    } elseif ($this->filtroVista === 'individuales') {
                        $query->where('es_individual', true);
                    }

                    $this->aplicarFiltroVentanaFecha($query);

                    if ($this->filtroVista === 'temas') {
                        $guias = $query
                            ->get()
                            ->sort(function (GuiaEstudio $a, GuiaEstudio $b): int {
                                return [
                                    mb_strtolower((string) $a->tema, 'UTF-8'),
                                    mb_strtolower((string) $a->titulo, 'UTF-8'),
                                    $b->id,
                                ] <=> [
                                    mb_strtolower((string) $b->tema, 'UTF-8'),
                                    mb_strtolower((string) $b->titulo, 'UTF-8'),
                                    $a->id,
                                ];
                            })
                            ->values();
                    } else {
                        $guias = $query
                            ->orderByRaw('COALESCE(publicada_at, created_at) DESC, id DESC')
                            ->get();
                    }
                }
            }

            if ($this->mostrarModalGuia && $this->formGrupoId !== null) {
                $todosEstudiantes = $this->estudiantesDelGrupo($this->formGrupoId);
                $estudiantesGrupoTotal = $todosEstudiantes->count();

                $termino = mb_strtolower(trim($this->formBusquedaEstudiante), 'UTF-8');

                if ($termino === '') {
                    $estudiantesGrupoModal = $todosEstudiantes;
                } else {
                    $estudiantesGrupoModal = $todosEstudiantes
                        ->filter(function (Estudiante $est) use ($termino): bool {
                            $nombre = mb_strtolower((string) ($est->user?->name ?? ''), 'UTF-8');
                            $correo = mb_strtolower((string) ($est->user?->email ?? ''), 'UTF-8');

                            return str_contains($nombre, $termino) || str_contains($correo, $termino);
                        })
                        ->values();
                }
            }
        }

        $reutilizacionService = app(RecursoReutilizacionService::class);
        $reutilizacionesPorGuia = $reutilizacionService->mapaEtiquetasPorOrigen(
            (int) $this->docente()->id,
            RecursoReutilizacion::TIPO_GUIA_ESTUDIO,
            $guias->pluck('id')->map(static fn ($id): int => (int) $id)->all()
        );
        $tieneDestinosReutilizacion = $this->tienePeriodosConfigurados
            && $reutilizacionService->listarDestinosActivos($this->docente(), $this->periodoFiltroIdInt()) !== [];

        return view('components.docente.⚡guias-estudio', [
            'tablaDisponible' => $tablaDisponible,
            'tablaTemariosDisponible' => $tablaTemariosDisponible,
            'columnasContenidoIaDisponibles' => $tablaDisponible && GuiaEstudioService::columnasContenidoIaDisponibles(),
            'grupos' => $grupos,
            'contadores' => $contadores,
            'ultimaActualizacionTexto' => $ultimaActualizacionTexto,
            'guias' => $guias,
            'guiaTemario' => $guiaTemario,
            'temarioActual' => $temarioActual,
            'elegibilidadTemarioIa' => $elegibilidadTemarioIa,
            'estudiantesGrupoTotal' => $estudiantesGrupoTotal,
            'estudiantesGrupoModal' => $estudiantesGrupoModal,
            'reutilizacionesPorGuia' => $reutilizacionesPorGuia,
            'tieneDestinosReutilizacion' => $tieneDestinosReutilizacion,
        ])->layout('layouts.docente');
    }

    private function persistirGuia(GuiaEstudioService $service, bool $publicar): void
    {
        $this->resetValidation();

        if (! $this->asegurarPeriodoEditable(null, 'guia')) {
            return;
        }

        if (! $this->tablaExiste()) {
            $this->addError('guia', 'La tabla guias_estudio aún no ha sido creada.');

            return;
        }

        $docente = $this->docente();
        $guiaExistente = null;

        if ($this->guiaEditandoId !== null) {
            $guiaExistente = $this->buscarGuiaPropia($this->guiaEditandoId);

            if ($guiaExistente === null) {
                $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

                return;
            }

            if (! $this->asegurarPeriodoEditable($guiaExistente->grupo, 'guia')) {
                return;
            }
        }

        if ($this->formGrupoId !== null) {
            $grupoDestino = $this->gruposPropios()->firstWhere('id', $this->formGrupoId);

            if ($grupoDestino !== null && ! $this->asegurarPeriodoEditable($grupoDestino, 'guia')) {
                return;
            }
        }

        $estabaEditandoPublicada = $guiaExistente !== null && $guiaExistente->estaPublicada();

        if ($estabaEditandoPublicada) {
            $publicar = true;
            $this->formProgramarPublicacion = false;
        }

        $envioAtUtc = $this->resolverFechaHoraEnvio();

        if ($envioAtUtc === false) {
            return;
        }

        $programadaAtUtc = $estabaEditandoPublicada ? null : $this->resolverFechaHoraPublicacion($publicar);

        if ($programadaAtUtc === false) {
            return;
        }

        $payloadGuia = [
            'grupo_id' => $this->formGrupoId,
            'titulo' => $this->formTitulo,
            'descripcion' => $this->formDescripcion,
            'tema' => $this->formTema,
            'enlaces' => $this->formEnlaces,
            'eliminar_archivo' => $this->formEliminarArchivoExistente,
            'envio_at' => $envioAtUtc,
            'programar_publicacion' => $this->formProgramarPublicacion,
            'programada_at' => $programadaAtUtc,
            'es_individual' => $this->formEsIndividual,
            'estudiante_ids' => $this->formEstudianteIds,
        ];

        $usarEditorContenido = GuiaEstudioService::columnasContenidoIaDisponibles()
            && $this->formArchivo === null
            && ! $this->formEliminarArchivoExistente
            && ($this->formTieneContenidoEditable || trim($this->formContenidoDocumento) !== '');

        if (
            $usarEditorContenido
            && $this->formTieneContenidoEditable
            && trim($this->formContenidoDocumento) === ''
        ) {
            $this->addError(
                'formContenidoDocumento',
                'El contenido de la guía no puede quedar vacío. Edita el texto o reemplaza/quita el archivo.'
            );

            return;
        }

        if ($usarEditorContenido && trim($this->formContenidoDocumento) !== '') {
            $compilado = $service->compilarContenidoDesdeEditor(
                $this->formContenidoDocumento,
                $this->imagenesParaCompilar()
            );

            if ($this->formTieneContenidoEditable && trim($compilado['contenido_documento']) === '') {
                $this->addError(
                    'formContenidoDocumento',
                    'El contenido de la guía no puede quedar vacío. Edita el texto o reemplaza/quita el archivo.'
                );

                return;
            }

            $payloadGuia['contenido_documento'] = $compilado['contenido_documento'];
            $payloadGuia['imagenes_adjuntas'] = $compilado['imagenes_archivo'];
        }

        try {
            $guiaGuardada = $service->guardarGuia(
                $docente,
                $payloadGuia,
                $this->formArchivo,
                $guiaExistente,
                $publicar
            );
        } catch (ValidationException $e) {
            $this->mapearErroresValidacion($e);

            return;
        }

        $estabaEditando = $guiaExistente !== null;
        $estabaProgramada = ! $estabaEditandoPublicada && $publicar && $this->formProgramarPublicacion;
        $this->resetValidation();
        $this->limpiarFormularioModal(false);
        $this->mostrarModalGuia = false;

        if ($estabaEditandoPublicada) {
            session()->flash('mensaje', 'Guía publicada actualizada correctamente.');
        } elseif ($estabaProgramada && $guiaGuardada->programada_at !== null) {
            $programadaBogota = $guiaGuardada->programada_at->copy()->timezone('America/Bogota');
            $fechaTexto = $programadaBogota->format('d/m/Y');
            $horaTexto = $programadaBogota->format('h:i A');

            session()->flash(
                'mensaje',
                "La guía quedó programada y se publicará automáticamente el {$fechaTexto} a las {$horaTexto}."
            );
        } elseif ($publicar) {
            session()->flash('mensaje', 'La guía fue publicada correctamente.');
        } elseif ($estabaEditando) {
            session()->flash('mensaje', 'Los cambios del borrador fueron guardados.');
        } else {
            session()->flash('mensaje', 'La guía se guardó como borrador.');
        }
    }

    private function resolverFechaHoraEnvio(): Carbon|null|false
    {
        $fecha = trim($this->formFechaEnvio);
        $hora = trim($this->formHoraEnvio);

        if ($fecha === '' && $hora === '') {
            return Carbon::now('UTC');
        }

        if ($fecha === '' || $hora === '') {
            if ($fecha === '') {
                $this->addError('formFechaEnvio', 'Indica la fecha de envío.');
            }
            if ($hora === '') {
                $this->addError('formHoraEnvio', 'Indica la hora de envío.');
            }

            return false;
        }

        $carbonBogota = $this->parsearFechaHoraBogota($fecha, $hora);

        if ($carbonBogota === null) {
            $this->addError('formFechaEnvio', 'La fecha u hora de envío no son válidas.');

            return false;
        }

        return $carbonBogota->utc();
    }

    private function resolverFechaHoraPublicacion(bool $publicar): Carbon|null|false
    {
        if (! $this->formProgramarPublicacion) {
            return null;
        }

        $fecha = trim($this->formFechaPublicacion);
        $hora = trim($this->formHoraPublicacion);

        if ($publicar) {
            if ($fecha === '') {
                $this->addError('formFechaPublicacion', 'Selecciona la fecha de publicación programada.');
            }
            if ($hora === '') {
                $this->addError('formHoraPublicacion', 'Selecciona la hora de publicación programada.');
            }
            if ($fecha === '' || $hora === '') {
                return false;
            }
        } elseif ($fecha === '' && $hora === '') {
            return null;
        } elseif ($fecha === '' || $hora === '') {
            if ($fecha === '') {
                $this->addError('formFechaPublicacion', 'Completa también la fecha de publicación.');
            }
            if ($hora === '') {
                $this->addError('formHoraPublicacion', 'Completa también la hora de publicación.');
            }

            return false;
        }

        $carbonBogota = $this->parsearFechaHoraBogota($fecha, $hora);

        if ($carbonBogota === null) {
            $this->addError('formFechaPublicacion', 'La fecha u hora de publicación programada no son válidas.');

            return false;
        }

        if ($publicar && $carbonBogota->lessThanOrEqualTo(Carbon::now('America/Bogota'))) {
            $this->addError(
                'formFechaPublicacion',
                'La fecha y hora de publicación programada debe ser posterior al momento actual.'
            );

            return false;
        }

        return $carbonBogota->utc();
    }

    private function parsearFechaHoraBogota(string $fecha, string $hora): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            return null;
        }

        if (! preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $hora)) {
            return null;
        }

        $formato = strlen($hora) === 5 ? 'Y-m-d H:i' : 'Y-m-d H:i:s';

        try {
            $dt = Carbon::createFromFormat($formato, "{$fecha} {$hora}", 'America/Bogota');

            if ($dt === false || $dt->format($formato) !== "{$fecha} {$hora}") {
                return null;
            }

            return $dt;
        } catch (\Throwable) {
            return null;
        }
    }

    private function mapearErroresValidacion(ValidationException $e): void
    {
        $mapa = [
            'grupo_id' => 'formGrupoId',
            'titulo' => 'formTitulo',
            'descripcion' => 'formDescripcion',
            'contenido_documento' => 'formContenidoDocumento',
            'imagenes_adjuntas' => 'formImagenNueva',
            'imagen' => 'formImagenNueva',
            'tema' => 'formTema',
            'archivo' => 'formArchivo',
            'material' => 'formMaterial',
            'enlaces' => 'formEnlaces',
            'url_externa' => 'formEnlaces.0',
            'envio_at' => 'formFechaEnvio',
            'programada_at' => 'formFechaPublicacion',
            'estudiante_ids' => 'formEstudianteIds',
        ];

        foreach ($e->errors() as $campo => $mensajes) {
            if (str_starts_with($campo, 'enlaces.')) {
                $destino = 'formEnlaces.'.substr($campo, strlen('enlaces.'));
            } else {
                $destino = $mapa[$campo] ?? $campo;
            }

            foreach ($mensajes as $mensaje) {
                $this->addError($destino, $mensaje);
            }
        }
    }

    private function aplicarFiltroVentanaFecha(Builder $query): void
    {
        if ($this->ordenFecha === 'esta_semana') {
            $inicio = Carbon::now('America/Bogota')
                ->startOfWeek(Carbon::MONDAY)
                ->utc()
                ->format('Y-m-d H:i:s');

            $query->whereRaw('COALESCE(publicada_at, created_at) >= ?', [$inicio]);
        } elseif ($this->ordenFecha === 'este_mes') {
            $inicio = Carbon::now('America/Bogota')
                ->startOfMonth()
                ->utc()
                ->format('Y-m-d H:i:s');

            $query->whereRaw('COALESCE(publicada_at, created_at) >= ?', [$inicio]);
        }
    }

    private function formatearUltimaActualizacion(?Carbon $fecha): string
    {
        if ($fecha === null) {
            return 'Sin registros';
        }

        $fechaBogota = $fecha->copy()->timezone('America/Bogota');
        $ahoraBogota = Carbon::now('America/Bogota');

        if ($fechaBogota->isSameDay($ahoraBogota)) {
            return 'Hoy, '.$fechaBogota->format('g:i A');
        }

        if ($fechaBogota->isSameDay($ahoraBogota->copy()->subDay())) {
            return 'Ayer, '.$fechaBogota->format('g:i A');
        }

        return $fechaBogota->format('d/m/Y, g:i A');
    }

    private function limpiarEditorTemario(): void
    {
        $this->formTemarioResumen = '';
        $this->formTemarioUnidades = [];
    }

    private function limpiarFormularioModal(bool $limpiarTemporales = true): void
    {
        if ($limpiarTemporales && $this->formImagenesGuia !== []) {
            $docenteId = (int) $this->docente()->id;
            $service = app(GuiaEstudioService::class);

            foreach ($this->formImagenesGuia as $img) {
                if (($img['origen'] ?? '') === 'archivo' && is_string($img['ruta'] ?? null)) {
                    $service->eliminarImagenTemporalDeDocente($img['ruta'], $docenteId);
                }
            }
        }

        $this->guiaEditandoId = null;
        $this->guiaEditandoEstaPublicada = false;
        $this->archivoExistenteNombre = null;
        $this->formEliminarArchivoExistente = false;
        $this->formGrupoId = null;
        $this->formTitulo = '';
        $this->formDescripcion = '';
        $this->formContenidoDocumento = '';
        $this->formTieneContenidoEditable = false;
        $this->formImagenesGuia = [];
        $this->formVisualesIaMapa = [];
        $this->formSiguienteNumeroImagen = 1;
        $this->formImagenNueva = null;
        $this->editorContenidoVersion++;
        $this->formTema = '';
        $this->formFechaEnvio = '';
        $this->formHoraEnvio = '';
        $this->formProgramarPublicacion = false;
        $this->formFechaPublicacion = '';
        $this->formHoraPublicacion = '';
        $this->formArchivo = null;
        $this->archivoInputKey++;
        $this->formEnlaces = [''];
        $this->formEsIndividual = false;
        $this->formEstudianteIds = [];
        $this->formBusquedaEstudiante = '';
    }

    /**
     * @param  array<int, array<string, mixed>>  $imagenes
     */
    private function cargarImagenesPreparadas(array $imagenes, int $siguienteNumero): void
    {
        $lista = [];
        $mapaVisuales = [];

        foreach ($imagenes as $img) {
            $clave = (string) ($img['clave'] ?? '');
            $origen = (string) ($img['origen'] ?? '');

            if ($clave === '') {
                continue;
            }

            if ($origen === 'visual_ia' && is_string($img['bloque_visual'] ?? null)) {
                $mapaVisuales[$clave] = $img['bloque_visual'];
            }

            $lista[] = [
                'clave' => $clave,
                'origen' => $origen,
                'titulo' => (string) ($img['titulo'] ?? ''),
                'nombre' => isset($img['nombre']) ? (string) $img['nombre'] : null,
                'ruta' => isset($img['ruta']) ? (string) $img['ruta'] : null,
                'mime' => isset($img['mime']) ? (string) $img['mime'] : null,
                'preview_data_uri' => isset($img['preview_data_uri']) ? (string) $img['preview_data_uri'] : null,
            ];
        }

        $this->formImagenesGuia = $lista;
        $this->formVisualesIaMapa = $mapaVisuales;
        $this->formSiguienteNumeroImagen = max(1, $siguienteNumero);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function imagenesParaCompilar(): array
    {
        $lista = [];

        foreach ($this->formImagenesGuia as $img) {
            $clave = (string) ($img['clave'] ?? '');
            $item = $img;

            if (($img['origen'] ?? '') === 'visual_ia' && isset($this->formVisualesIaMapa[$clave])) {
                $item['bloque_visual'] = $this->formVisualesIaMapa[$clave];
            }

            $lista[] = $item;
        }

        return $lista;
    }

    private function existeClaveImagen(string $clave): bool
    {
        foreach ($this->formImagenesGuia as $img) {
            if (($img['clave'] ?? '') === $clave) {
                return true;
            }
        }

        return false;
    }

    private function buscarGuiaPropia(int $guiaId): ?GuiaEstudio
    {
        return GuiaEstudio::query()
            ->with('grupo')
            ->whereKey($guiaId)
            ->where('docente_id', $this->docente()->id)
            ->first();
    }

    private function tablaExiste(): bool
    {
        if ($this->tablaExisteCache !== null) {
            return $this->tablaExisteCache;
        }

        if (app()->runningUnitTests()) {
            return $this->tablaExisteCache = Schema::hasTable('guias_estudio');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:guias_estudio";
        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            return $this->tablaExisteCache = $enCache;
        }

        $existe = Schema::hasTable('guias_estudio');
        Cache::put($clave, $existe, $existe ? now()->addHours(12) : now()->addSeconds(30));

        return $this->tablaExisteCache = $existe;
    }

    private function columnaProgramacionExiste(): bool
    {
        if ($this->columnaProgramacionExisteCache !== null) {
            return $this->columnaProgramacionExisteCache;
        }

        if (app()->runningUnitTests()) {
            return $this->columnaProgramacionExisteCache = Schema::hasColumn('guias_estudio', 'publicacion_programada')
                && Schema::hasColumn('guias_estudio', 'programada_at');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_cols:{$connection}:{$schema}:guias_estudio:programacion";
        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            return $this->columnaProgramacionExisteCache = $enCache;
        }

        $existe = Schema::hasColumn('guias_estudio', 'publicacion_programada')
            && Schema::hasColumn('guias_estudio', 'programada_at');
        Cache::put($clave, $existe, $existe ? now()->addHours(12) : now()->addSeconds(30));

        return $this->columnaProgramacionExisteCache = $existe;
    }

    private function tablaTemariosExiste(): bool
    {
        if ($this->tablaTemariosExisteCache !== null) {
            return $this->tablaTemariosExisteCache;
        }

        if (app()->runningUnitTests()) {
            return $this->tablaTemariosExisteCache = Schema::hasTable('guia_estudio_temarios');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:guia_estudio_temarios";
        $enCache = Cache::get($clave);

        if (is_bool($enCache)) {
            return $this->tablaTemariosExisteCache = $enCache;
        }

        $existe = Schema::hasTable('guia_estudio_temarios');
        Cache::put($clave, $existe, $existe ? now()->addHours(12) : now()->addSeconds(30));

        return $this->tablaTemariosExisteCache = $existe;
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

    /**
     * @return Collection<int, Grupo>
     */
    private function gruposPropios(): Collection
    {
        if ($this->gruposPropiosCache !== null) {
            return $this->gruposPropiosCache;
        }

        $docente = $this->docente();

        $query = Grupo::query()
            ->where('docente_id', $docente->id)
            ->with('materia')
            ->when(
                Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible(),
                fn (Builder $q) => $q->with('periodo')
            );

        if ($this->tienePeriodosConfigurados) {
            $this->aplicarFiltroPeriodoAGruposQuery($query);
        }

        $grupos = $query
            ->get()
            ->sortBy(fn (Grupo $grupo): string => mb_strtolower($grupo->materia?->nombre ?? '')
                .'|'.str_pad((string) $grupo->anio, 4, '0', STR_PAD_LEFT)
                .'|'.str_pad((string) $grupo->semestre, 2, '0', STR_PAD_LEFT)
                .'|'.$grupo->id)
            ->values();

        $docente->setRelation('grupos', $grupos);

        return $this->gruposPropiosCache = $grupos;
    }

    /**
     * @return Collection<int, Estudiante>
     */
    private function estudiantesDelGrupo(int $grupoId): Collection
    {
        if (isset($this->estudiantesGrupoCache[$grupoId])) {
            return $this->estudiantesGrupoCache[$grupoId];
        }

        $grupo = $this->gruposPropios()->firstWhere('id', $grupoId);

        if ($grupo === null) {
            return $this->estudiantesGrupoCache[$grupoId] = collect();
        }

        $estudiantes = $grupo
            ->estudiantes()
            ->with('user')
            ->get()
            ->sortBy(fn (Estudiante $estudiante): string => mb_strtolower($estudiante->user?->name ?? '', 'UTF-8'))
            ->values();

        return $this->estudiantesGrupoCache[$grupoId] = $estudiantes;
    }
}
