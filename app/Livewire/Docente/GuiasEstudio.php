<?php

namespace App\Livewire\Docente;

use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\GuiaEstudio;
use App\Services\GuiaEstudioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class GuiasEstudio extends Component
{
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
    public ?string $archivoExistenteNombre = null;

    #[Locked]
    public int $archivoInputKey = 0;

    public ?int $formGrupoId = null;

    public string $formTitulo = '';

    public string $formDescripcion = '';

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

    public function mount(GuiaEstudioService $service): void
    {
        $docente = $this->docente();
        $this->gruposPropios();

        if ($this->tablaExiste()) {
            $service->purgarArchivadasExpiradas($docente->id);

            if ($this->columnaProgramacionExiste()) {
                $service->publicarProgramadasVencidas($docente->id);
            }
        }
    }

    public function updatedGrupoFiltroId(mixed $valor): void
    {
        $this->resetValidation('grupoFiltro');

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

        $this->filtroEstado = $estado;
        $this->filtroVista = 'todas';
    }

    public function ocultarConsejos(): void
    {
        $this->mostrarConsejos = false;
    }

    public function abrirNuevaGuia(): void
    {
        $this->resetValidation();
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

        if (! $this->tablaExiste()) {
            return;
        }

        $guia = $this->buscarGuiaPropia($guiaId);

        if ($guia === null) {
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

            return;
        }

        if (! $guia->esBorrador()) {
            $this->addError('guia', 'Solo se pueden editar guías en estado borrador.');

            return;
        }

        $this->limpiarFormularioModal();

        $envioBogota = ($guia->envio_at ?? $guia->created_at ?? Carbon::now())
            ->copy()
            ->timezone('America/Bogota');

        $this->guiaEditandoId = $guia->id;
        $this->formGrupoId = $guia->grupo_id;
        $this->formTitulo = $guia->titulo;
        $this->formDescripcion = $guia->descripcion ?? '';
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

        if (! $this->tablaExiste()) {
            return;
        }

        $guia = $this->buscarGuiaPropia($guiaId);

        if ($guia === null) {
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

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

        if (! $this->tablaExiste()) {
            return;
        }

        $guia = $this->buscarGuiaPropia($guiaId);

        if ($guia === null) {
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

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

        if (! $this->tablaExiste()) {
            return;
        }

        $guia = $this->buscarGuiaPropia($guiaId);

        if ($guia === null) {
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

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

        if (! $this->tablaExiste()) {
            return;
        }

        $guia = $this->buscarGuiaPropia($guiaId);

        if ($guia === null) {
            $this->addError('guia', 'La guía seleccionada no existe o no pertenece al docente.');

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

        $eliminadaId = $guia->id;

        $service->eliminar($guia, $this->docente());

        if ($this->guiaEditandoId === $eliminadaId) {
            $this->cerrarModalGuia();
        }

        $this->cancelarEliminar();
        session()->flash('mensaje', 'La guía fue eliminada permanentemente.');
    }

    public function render()
    {
        $grupos = $this->gruposPropios();
        $tablaDisponible = $this->tablaExiste();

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

        if ($tablaDisponible) {
            $docente = $this->docente();

            $resumenPorEstado = GuiaEstudio::query()
                ->where('docente_id', $docente->id)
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

            $query = GuiaEstudio::query()
                ->with(['grupo.materia'])
                ->withCount('estudiantes')
                ->where('docente_id', $docente->id)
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

        return view('components.docente.⚡guias-estudio', [
            'tablaDisponible' => $tablaDisponible,
            'grupos' => $grupos,
            'contadores' => $contadores,
            'ultimaActualizacionTexto' => $ultimaActualizacionTexto,
            'guias' => $guias,
            'estudiantesGrupoTotal' => $estudiantesGrupoTotal,
            'estudiantesGrupoModal' => $estudiantesGrupoModal,
        ])->layout('layouts.docente');
    }

    private function persistirGuia(GuiaEstudioService $service, bool $publicar): void
    {
        $this->resetValidation();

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
        }

        $envioAtUtc = $this->resolverFechaHoraEnvio();

        if ($envioAtUtc === false) {
            return;
        }

        $programadaAtUtc = $this->resolverFechaHoraPublicacion($publicar);

        if ($programadaAtUtc === false) {
            return;
        }

        try {
            $guiaGuardada = $service->guardarGuia(
                $docente,
                [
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
                ],
                $this->formArchivo,
                $guiaExistente,
                $publicar
            );
        } catch (ValidationException $e) {
            $this->mapearErroresValidacion($e);

            return;
        }

        $estabaEditando = $guiaExistente !== null;
        $estabaProgramada = $publicar && $this->formProgramarPublicacion;
        $this->cerrarModalGuia();

        if ($estabaProgramada && $guiaGuardada->programada_at !== null) {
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

    private function limpiarFormularioModal(): void
    {
        $this->guiaEditandoId = null;
        $this->archivoExistenteNombre = null;
        $this->formEliminarArchivoExistente = false;
        $this->formGrupoId = null;
        $this->formTitulo = '';
        $this->formDescripcion = '';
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

        return $this->tablaExisteCache = Schema::hasTable('guias_estudio');
    }

    private function columnaProgramacionExiste(): bool
    {
        if ($this->columnaProgramacionExisteCache !== null) {
            return $this->columnaProgramacionExisteCache;
        }

        return $this->columnaProgramacionExisteCache = Schema::hasColumn('guias_estudio', 'publicacion_programada')
            && Schema::hasColumn('guias_estudio', 'programada_at');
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

        $grupos = $docente
            ->grupos()
            ->with('materia')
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
