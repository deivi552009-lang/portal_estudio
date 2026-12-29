<?php

namespace App\Livewire\Docente;

use App\Livewire\Docente\Concerns\ConFiltroPeriodoDocente;
use App\Models\CobroEstudiante;
use App\Models\Docente;
use App\Models\DocenteEstudiante;
use App\Models\EstudianteObservacion;
use App\Services\EstudiantesDirectorioService;
use App\Services\Importacion\ImportadorEstudiantesIaService;
use App\Services\Importacion\LectorHojaCalculoService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Estudiantes extends Component
{
    use ConFiltroPeriodoDocente;
    use WithFileUploads;

    // Estado de carga principal (0 SQL en render())
    #[Locked]
    public bool $cobrosActivo = false;

    #[Locked]
    public bool $puedeUsarIa = false;

    #[Locked]
    public bool $tablasDirectorioDisponibles = false;

    #[Locked]
    public bool $tablasObservacionesDisponibles = false;

    #[Locked]
    public bool $columnasIdentidadDisponibles = false;

    #[Locked]
    public float $notaMinima = 3.0;

    #[Locked]
    public string $cicloEtiqueta = 'Período activo';

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $programasFiltro = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $asignaturasFiltro = [];

    /**
     * @var array{total: int, en_riesgo: int, en_mora: int, al_dia: int, asistencia_promedio: ?float}
     */
    #[Locked]
    public array $kpis = [
        'total' => 0,
        'en_riesgo' => 0,
        'en_mora' => 0,
        'al_dia' => 0,
        'asistencia_promedio' => null,
    ];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $estudiantes = [];

    // Filtros reactivos en memoria
    public string $busqueda = '';

    public string $programaFiltroId = '';

    public string $grupoFiltroId = '';

    public string $estadoFiltro = 'todos';

    public string $estadoMatriculaFiltro = '';

    public string $periodoSelector = '';

    // Vistas y tamaños
    public string $vistaTipo = 'lista';

    public string $vistaTamano = 'pequeno';

    // Vista rápida lateral derecha
    #[Locked]
    public ?int $estudianteSeleccionadoId = null;

    /**
     * @var array<string, mixed>|null
     */
    #[Locked]
    public ?array $perfilRapido = null;

    public string $tabPerfilRapido = 'archivos';

    // Observación rápida
    public bool $formObservacionAbierto = false;

    public string $observacionTipo = EstudianteObservacion::TIPO_GENERAL;

    public string $observacionGrupoId = '';

    public string $observacionContenido = '';

    // Modal crear estudiante
    public bool $modalCrearAbierto = false;

    public string $nuevoNombre = '';

    public string $nuevoEmail = '';

    public string $nuevoTipoDocumento = 'CC';

    public string $nuevoDocumento = '';

    public string $nuevoCelular = '';

    public string $nuevoProgramaId = '';

    public string $nuevoCicloCursando = '';

    public string $nuevoEstadoMatricula = DocenteEstudiante::ESTADO_SIN_MATRICULA;

    /**
     * @var array<int, string>
     */
    public array $nuevoGrupoIds = [];

    // Modal editar estudiante
    public bool $modalEditarAbierto = false;

    #[Locked]
    public ?int $editarEstudianteId = null;

    #[Locked]
    public string $editarEstudianteNombre = '';

    public string $editarTipoDocumento = 'CC';

    public string $editarDocumento = '';

    public string $editarCelular = '';

    public string $editarEstadoMatricula = DocenteEstudiante::ESTADO_SIN_MATRICULA;

    public string $editarProgramaId = '';

    public string $editarCicloCursando = '';

    #[Locked]
    public string $editarSemestreEtiqueta = '';

    // Modal importar desde Excel
    public bool $modalImportarAbierto = false;

    /**
     * @var TemporaryUploadedFile|null
     */
    public $archivoImportacion = null;

    #[Locked]
    public bool $importacionAnalizada = false;

    #[Locked]
    public bool $importacionUsadaIa = false;

    #[Locked]
    public bool $importacionFallbackIa = false;

    #[Locked]
    public ?string $importacionAviso = null;

    /**
     * @var array<int, string>
     */
    #[Locked]
    public array $importacionAdvertencias = [];

    /**
     * @var array{total: int, nuevos: int, existentes: int, errores: int}
     */
    #[Locked]
    public array $importacionResumen = [
        'total' => 0,
        'nuevos' => 0,
        'existentes' => 0,
        'errores' => 0,
    ];

    /**
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $importacionFilas = [];

    private ?Docente $docenteCache = null;

    public function mount(EstudiantesDirectorioService $service): void
    {
        $this->inicializarFiltroPeriodo();

        if ($this->tienePeriodosConfigurados && $this->periodoFiltroId !== '') {
            $this->periodoSelector = $this->periodoFiltroId;
        } else {
            $this->periodoSelector = 'todos';
        }

        $this->cargarDirectorio($service);
    }

    public function updatedPeriodoSelector(mixed $valor, EstudiantesDirectorioService $service): void
    {
        $val = trim((string) $valor);

        if ($val === 'todos' || $val === '') {
            $this->periodoSelector = 'todos';
        } elseif (is_numeric($val) && (int) $val > 0) {
            $this->periodoSelector = (string) (int) $val;
            $this->updatedPeriodoFiltroId((int) $val);
        }

        $this->programaFiltroId = '';
        $this->grupoFiltroId = '';
        $this->estudianteSeleccionadoId = null;
        $this->perfilRapido = null;
        $this->formObservacionAbierto = false;

        $this->cargarDirectorio($service);
    }

    public function cambiarEstadoFiltro(string $estado): void
    {
        $permitidos = $this->cobrosActivo
            ? ['todos', 'en_riesgo', 'en_mora', 'al_dia']
            : ['todos', 'en_riesgo', 'al_dia'];

        $this->estadoFiltro = in_array($estado, $permitidos, true) ? $estado : 'todos';
    }

    public function cambiarVistaTipo(string $tipo): void
    {
        if (in_array($tipo, ['lista', 'tarjetas'], true)) {
            $this->vistaTipo = $tipo;
        }
    }

    public function cambiarVistaTamano(string $tamano): void
    {
        if (in_array($tamano, ['pequeno', 'grande'], true)) {
            $this->vistaTamano = $tamano;
        }
    }

    public function cambiarTabPerfil(string $tab): void
    {
        if (in_array($tab, ['archivos', 'resumen', 'bitacora'], true)) {
            $this->tabPerfilRapido = $tab;
        }
    }

    public function seleccionarEstudiante(int $estudianteId, EstudiantesDirectorioService $service): void
    {
        $docente = $this->docente();
        if (! $docente) {
            return;
        }

        $filaBase = null;
        foreach ($this->estudiantes as $est) {
            if ((int) $est['id'] === $estudianteId) {
                $filaBase = $est;
                break;
            }
        }

        if ($filaBase === null) {
            session()->flash('error_estudiantes', 'No se encontró el estudiante seleccionado en este período.');

            return;
        }

        try {
            $todos = $this->periodoSelector === 'todos' || ! is_numeric($this->periodoSelector);
            $periodoId = $todos ? null : (int) $this->periodoSelector;

            $this->perfilRapido = $service->cargarPerfilRapido($docente, $estudianteId, $periodoId, $todos, $filaBase);
            $this->estudianteSeleccionadoId = $estudianteId;
            $this->tabPerfilRapido = 'archivos';
            $this->formObservacionAbierto = false;
            $this->observacionContenido = '';
            $this->observacionGrupoId = '';
        } catch (AuthorizationException $e) {
            session()->flash('error_estudiantes', $e->getMessage());
        }
    }

    public function cerrarPerfilRapido(): void
    {
        $this->estudianteSeleccionadoId = null;
        $this->perfilRapido = null;
        $this->formObservacionAbierto = false;
        $this->observacionContenido = '';
    }

    public function abrirFormObservacion(): void
    {
        if ($this->estudianteSeleccionadoId === null) {
            return;
        }

        $this->tabPerfilRapido = 'bitacora';
        $this->formObservacionAbierto = true;
        $this->observacionTipo = EstudianteObservacion::TIPO_GENERAL;
        $this->observacionContenido = '';
        $this->observacionGrupoId = '';
    }

    public function cancelarFormObservacion(): void
    {
        $this->formObservacionAbierto = false;
        $this->observacionContenido = '';
        $this->resetValidation('observacion');
    }

    public function guardarObservacion(EstudiantesDirectorioService $service): void
    {
        $docente = $this->docente();
        if (! $docente || $this->estudianteSeleccionadoId === null) {
            return;
        }

        $this->resetValidation('observacion');

        try {
            $grupoId = is_numeric($this->observacionGrupoId) && (int) $this->observacionGrupoId > 0
                ? (int) $this->observacionGrupoId
                : null;

            $service->guardarObservacion(
                $docente,
                $this->estudianteSeleccionadoId,
                $this->observacionContenido,
                $this->observacionTipo,
                $grupoId
            );

            $this->formObservacionAbierto = false;
            $this->observacionContenido = '';
            $this->observacionGrupoId = '';

            $this->recargarPerfilActual($service);
            session()->flash('mensaje_estudiantes', 'Observación registrada en la bitácora del estudiante.');
        } catch (ValidationException $e) {
            foreach ($e->errors() as $msgs) {
                $this->addError('observacion', $msgs[0]);
            }
        } catch (AuthorizationException $e) {
            session()->flash('error_estudiantes', $e->getMessage());
        }
    }

    // =========================================================
    // CREAR ESTUDIANTE
    // =========================================================

    public function abrirModalCrear(): void
    {
        $this->resetValidation();
        $this->nuevoNombre = '';
        $this->nuevoEmail = '';
        $this->nuevoTipoDocumento = 'CC';
        $this->nuevoDocumento = '';
        $this->nuevoCelular = '';
        $this->nuevoProgramaId = '';
        $this->nuevoCicloCursando = '';
        $this->nuevoEstadoMatricula = DocenteEstudiante::ESTADO_SIN_MATRICULA;
        $this->nuevoGrupoIds = [];
        $this->modalCrearAbierto = true;
    }

    public function cerrarModalCrear(): void
    {
        $this->modalCrearAbierto = false;
        $this->resetValidation();
    }

    public function crearEstudiante(EstudiantesDirectorioService $service): void
    {
        $docente = $this->docente();
        if (! $docente) {
            return;
        }

        $this->resetValidation();

        try {
            $periodoId = $this->periodoIdParaEscritura();

            $resultado = $service->crearEstudiante($docente, [
                'nombre' => $this->nuevoNombre,
                'email' => $this->nuevoEmail,
                'tipo_documento' => $this->nuevoTipoDocumento,
                'documento_identidad' => $this->nuevoDocumento,
                'celular' => $this->nuevoCelular,
                'programa_id' => is_numeric($this->nuevoProgramaId) ? (int) $this->nuevoProgramaId : null,
                'estado_matricula' => $this->nuevoEstadoMatricula,
                'grupo_ids' => $this->nuevoGrupoIds,
            ], $periodoId);

            $this->modalCrearAbierto = false;
            $this->cargarDirectorio($service);

            $nuevoEstId = (int) $resultado['estudiante']->id;
            $this->seleccionarEstudiante($nuevoEstId, $service);

            session()->flash(
                'mensaje_estudiantes',
                $resultado['creado']
                    ? 'Estudiante creado y agregado a tu directorio.'
                    : 'Estudiante existente vinculado y actualizado correctamente.'
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $mapa = [
                    'nombre' => 'nuevoNombre',
                    'email' => 'nuevoEmail',
                    'tipo_documento' => 'nuevoTipoDocumento',
                    'documento_identidad' => 'nuevoDocumento',
                    'celular' => 'nuevoCelular',
                    'programa_id' => 'nuevoProgramaId',
                    'ciclo_cursando' => 'nuevoCicloCursando',
                    'estado_matricula' => 'nuevoEstadoMatricula',
                ];
                $this->addError($mapa[$campo] ?? $campo, $mensajes[0]);
            }
        }
    }

    // =========================================================
    // EDITAR ESTUDIANTE
    // =========================================================

    public function abrirModalEditar(int $estudianteId): void
    {
        $fila = null;
        foreach ($this->estudiantes as $est) {
            if ((int) $est['id'] === $estudianteId) {
                $fila = $est;
                break;
            }
        }

        if ($fila === null) {
            return;
        }

        $this->resetValidation();
        $this->editarEstudianteId = $estudianteId;
        $this->editarEstudianteNombre = (string) $fila['nombre'];
        $this->editarTipoDocumento = (string) ($fila['tipo_documento'] ?? 'CC');
        $this->editarDocumento = (string) ($fila['documento_identidad'] ?? '');
        $this->editarCelular = (string) ($fila['celular'] ?? '');
        $this->editarEstadoMatricula = (string) ($fila['estado_matricula'] ?? DocenteEstudiante::ESTADO_SIN_MATRICULA);
        $this->editarProgramaId = $fila['programa_id'] !== null ? (string) $fila['programa_id'] : '';
        $this->editarCicloCursando = $fila['ciclo_cursando'] !== null ? (string) $fila['ciclo_cursando'] : '';
        $this->editarSemestreEtiqueta = trim((string) ($fila['semestre_etiqueta'] ?? ''));
        $this->modalEditarAbierto = true;
    }

    public function cerrarModalEditar(): void
    {
        $this->modalEditarAbierto = false;
        $this->editarEstudianteId = null;
        $this->resetValidation();
    }

    public function guardarEdicionEstudiante(EstudiantesDirectorioService $service): void
    {
        $docente = $this->docente();
        if (! $docente || $this->editarEstudianteId === null) {
            return;
        }

        $this->resetValidation();

        try {
            $service->actualizarEstudiante($docente, $this->editarEstudianteId, [
                'tipo_documento' => $this->editarTipoDocumento,
                'documento_identidad' => $this->editarDocumento,
                'celular' => $this->editarCelular,
                'estado_matricula' => $this->editarEstadoMatricula,
                'programa_id' => is_numeric($this->editarProgramaId) ? (int) $this->editarProgramaId : null,
            ], $this->periodoIdParaEscritura());

            $editadoId = $this->editarEstudianteId;
            $this->modalEditarAbierto = false;
            $this->editarEstudianteId = null;

            $this->cargarDirectorio($service);
            if ($this->estudianteSeleccionadoId === $editadoId) {
                $this->recargarPerfilActual($service);
            }

            session()->flash('mensaje_estudiantes', 'Datos del estudiante actualizados correctamente.');
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $mapa = [
                    'tipo_documento' => 'editarTipoDocumento',
                    'documento_identidad' => 'editarDocumento',
                    'celular' => 'editarCelular',
                    'estado_matricula' => 'editarEstadoMatricula',
                    'programa_id' => 'editarProgramaId',
                    'ciclo_cursando' => 'editarCicloCursando',
                ];
                $this->addError($mapa[$campo] ?? $campo, $mensajes[0]);
            }
        } catch (AuthorizationException $e) {
            session()->flash('error_estudiantes', $e->getMessage());
        }
    }

    // =========================================================
    // IMPORTAR DESDE EXCEL (CON ASISTENCIA IA / ESTÁNDAR)
    // =========================================================

    public function abrirModalImportar(): void
    {
        $this->resetValidation('archivoImportacion');
        $this->archivoImportacion = null;
        $this->importacionAnalizada = false;
        $this->importacionUsadaIa = false;
        $this->importacionFallbackIa = false;
        $this->importacionAviso = null;
        $this->importacionAdvertencias = [];
        $this->importacionResumen = ['total' => 0, 'nuevos' => 0, 'existentes' => 0, 'errores' => 0];
        $this->importacionFilas = [];
        $this->modalImportarAbierto = true;
    }

    public function cerrarModalImportar(): void
    {
        $this->modalImportarAbierto = false;
        $this->archivoImportacion = null;
        $this->importacionAnalizada = false;
        $this->importacionFilas = [];
        $this->resetValidation('archivoImportacion');
    }

    public function reiniciarAnalisisImportacion(): void
    {
        $this->archivoImportacion = null;
        $this->importacionAnalizada = false;
        $this->importacionFilas = [];
        $this->importacionAdvertencias = [];
        $this->importacionAviso = null;
        $this->importacionResumen = ['total' => 0, 'nuevos' => 0, 'existentes' => 0, 'errores' => 0];
        $this->resetValidation('archivoImportacion');
    }

    public function analizarArchivoImportacion(
        LectorHojaCalculoService $lector,
        ImportadorEstudiantesIaService $importador
    ): void {
        $docente = $this->docente();
        if (! $docente) {
            return;
        }

        $this->validate([
            'archivoImportacion' => ['required', 'file', 'max:5120', 'mimes:xlsx,csv,txt'],
        ], [
            'archivoImportacion.required' => 'Selecciona un archivo .xlsx o .csv.',
            'archivoImportacion.mimes' => 'Formato no permitido. Sube un archivo .xlsx o .csv.',
            'archivoImportacion.max' => 'El archivo no debe superar los 5 MB.',
        ]);

        try {
            $ruta = $this->archivoImportacion->getRealPath();
            $extension = strtolower((string) $this->archivoImportacion->getClientOriginalExtension());

            if ($ruta === false || $ruta === '') {
                throw new \RuntimeException('No se pudo acceder al archivo temporal.');
            }

            $leido = $lector->leerArchivo($ruta, $extension);
            $resultado = $importador->analizarFilas(
                $docente,
                $leido['encabezados'],
                $leido['filas'],
                $this->cobrosActivo,
                $this->programasFiltro,
                $this->asignaturasFiltro
            );

            $this->importacionAnalizada = true;
            $this->importacionUsadaIa = $resultado['usada_ia'];
            $this->importacionFallbackIa = $resultado['fallback_ia'];
            $this->importacionAviso = $resultado['aviso'];
            $this->importacionAdvertencias = $resultado['advertencias'];
            $this->importacionResumen = $resultado['resumen'];
            $this->importacionFilas = $resultado['filas'];
        } catch (\Throwable $e) {
            $this->addError('archivoImportacion', $e->getMessage());
        }
    }

    public function confirmarImportacionExcel(EstudiantesDirectorioService $service): void
    {
        $docente = $this->docente();
        if (! $docente || ! $this->importacionAnalizada || $this->importacionFilas === []) {
            return;
        }

        $resultado = $service->ejecutarImportacion(
            $docente,
            $this->importacionFilas,
            $this->periodoIdParaEscritura()
        );

        $this->modalImportarAbierto = false;
        $this->archivoImportacion = null;
        $this->importacionAnalizada = false;
        $this->importacionFilas = [];

        $this->cargarDirectorio($service);

        $partes = [];
        if ($resultado['creados'] > 0) {
            $partes[] = $resultado['creados'].' creados';
        }
        if ($resultado['actualizados'] > 0) {
            $partes[] = $resultado['actualizados'].' vinculados/actualizados';
        }
        if ($resultado['omitidos'] > 0) {
            $partes[] = $resultado['omitidos'].' omitidos';
        }
        if ($resultado['errores'] > 0) {
            $partes[] = $resultado['errores'].' con error';
        }

        $resumenTexto = $partes !== [] ? implode(', ', $partes) : 'sin cambios';
        session()->flash('mensaje_estudiantes', "Importación completada: {$resumenTexto}.");
    }

    // =========================================================
    // RENDER (0 SQL)
    // =========================================================

    public function render()
    {
        $filtrados = $this->estudiantesFiltrados();

        $conteosPills = [
            'todos' => count($this->estudiantes),
            'en_riesgo' => 0,
            'en_mora' => 0,
            'al_dia' => 0,
        ];

        foreach ($this->estudiantes as $est) {
            if (($est['estado_academico'] ?? '') === 'en_riesgo') {
                $conteosPills['en_riesgo']++;
            }
            if ($this->cobrosActivo) {
                if (($est['estado_cuenta'] ?? '') === CobroEstudiante::ESTADO_EN_MORA) {
                    $conteosPills['en_mora']++;
                }
                if (($est['estado_cuenta'] ?? '') === CobroEstudiante::ESTADO_AL_DIA && ($est['estado_academico'] ?? '') !== 'en_riesgo') {
                    $conteosPills['al_dia']++;
                }
            } elseif (($est['estado_academico'] ?? '') === 'al_dia') {
                $conteosPills['al_dia']++;
            }
        }

        return view('components.docente.⚡estudiantes', [
            'estudiantesFiltrados' => $filtrados,
            'conteosPills' => $conteosPills,
        ])->layout('layouts.docente');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function estudiantesFiltrados(): array
    {
        $busqueda = mb_strtolower(trim($this->busqueda), 'UTF-8');
        $busquedaDigitos = preg_replace('/\D+/', '', $busqueda) ?? '';
        $progId = is_numeric($this->programaFiltroId) && (int) $this->programaFiltroId > 0
            ? (int) $this->programaFiltroId
            : null;
        $grupoId = is_numeric($this->grupoFiltroId) && (int) $this->grupoFiltroId > 0
            ? (int) $this->grupoFiltroId
            : null;
        $estadoMat = trim($this->estadoMatriculaFiltro);

        return array_values(array_filter(
            $this->estudiantes,
            function (array $est) use ($busqueda, $busquedaDigitos, $progId, $grupoId, $estadoMat): bool {
                if ($busqueda !== '') {
                    $haystack = (string) ($est['busqueda_texto'] ?? '');
                    $coincide = str_contains($haystack, $busqueda);

                    if (! $coincide && $busquedaDigitos !== '' && strlen($busquedaDigitos) >= 3) {
                        $coincide = str_contains($haystack, $busquedaDigitos);
                    }

                    if (! $coincide) {
                        return false;
                    }
                }

                if ($this->cobrosActivo && $progId !== null && (int) ($est['programa_id'] ?? 0) !== $progId) {
                    return false;
                }

                if (! $this->cobrosActivo && $grupoId !== null && ! in_array($grupoId, (array) ($est['grupo_ids'] ?? []), true)) {
                    return false;
                }

                if ($this->cobrosActivo && $estadoMat !== '' && ($est['estado_matricula'] ?? '') !== $estadoMat) {
                    return false;
                }

                return match ($this->estadoFiltro) {
                    'en_riesgo' => ($est['estado_academico'] ?? '') === 'en_riesgo',
                    'en_mora' => $this->cobrosActivo && ($est['estado_cuenta'] ?? '') === CobroEstudiante::ESTADO_EN_MORA,
                    'al_dia' => $this->cobrosActivo
                        ? (($est['estado_cuenta'] ?? '') === CobroEstudiante::ESTADO_AL_DIA && ($est['estado_academico'] ?? '') !== 'en_riesgo')
                        : (($est['estado_academico'] ?? '') === 'al_dia'),
                    default => true,
                };
            }
        ));
    }

    private function cargarDirectorio(EstudiantesDirectorioService $service): void
    {
        $docente = $this->docente();
        if (! $docente) {
            return;
        }

        $todos = $this->periodoSelector === 'todos' || ! is_numeric($this->periodoSelector);
        $periodoId = $todos ? null : (int) $this->periodoSelector;

        $panel = $service->cargarPanelDocente($docente, $periodoId, $todos);

        $this->cobrosActivo = (bool) $panel['cobros_activo'];
        $this->puedeUsarIa = (bool) $panel['puede_usar_ia'];
        $this->tablasDirectorioDisponibles = (bool) $panel['tablas_directorio_disponibles'];
        $this->tablasObservacionesDisponibles = (bool) $panel['tablas_observaciones_disponibles'];
        $this->columnasIdentidadDisponibles = (bool) $panel['columnas_identidad_disponibles'];
        $this->notaMinima = (float) $panel['nota_minima'];
        $this->cicloEtiqueta = (string) $panel['ciclo_etiqueta'];
        $this->programasFiltro = (array) $panel['programas_filtro'];
        $this->asignaturasFiltro = (array) $panel['asignaturas_filtro'];
        $this->kpis = (array) $panel['kpis'];
        $this->estudiantes = (array) $panel['estudiantes'];
    }

    private function recargarPerfilActual(EstudiantesDirectorioService $service): void
    {
        $docente = $this->docente();
        if (! $docente || $this->estudianteSeleccionadoId === null) {
            return;
        }

        $filaBase = null;
        foreach ($this->estudiantes as $est) {
            if ((int) $est['id'] === $this->estudianteSeleccionadoId) {
                $filaBase = $est;
                break;
            }
        }

        if ($filaBase === null) {
            $this->perfilRapido = null;
            $this->estudianteSeleccionadoId = null;

            return;
        }

        $todos = $this->periodoSelector === 'todos' || ! is_numeric($this->periodoSelector);
        $periodoId = $todos ? null : (int) $this->periodoSelector;

        $this->perfilRapido = $service->cargarPerfilRapido($docente, $this->estudianteSeleccionadoId, $periodoId, $todos, $filaBase);
    }

    private function periodoIdParaEscritura(): ?int
    {
        if (is_numeric($this->periodoSelector) && (int) $this->periodoSelector > 0) {
            return (int) $this->periodoSelector;
        }

        return $this->periodoFiltroIdInt();
    }

    private function docente(): ?Docente
    {
        if ($this->docenteCache instanceof Docente) {
            return $this->docenteCache;
        }

        $this->docenteCache = Auth::user()?->docente;

        return $this->docenteCache;
    }
}
