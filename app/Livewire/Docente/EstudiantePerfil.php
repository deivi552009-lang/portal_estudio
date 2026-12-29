<?php

namespace App\Livewire\Docente;

use App\Models\Docente;
use App\Models\DocenteEstudiante;
use App\Models\EstudianteDocumento;
use App\Models\EstudianteObservacion;
use App\Services\CobrosService;
use App\Services\EstudiantePerfilService;
use App\Services\EstudiantesDirectorioService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class EstudiantePerfil extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $estudianteId;

    #[Locked]
    public bool $cobrosActivo = false;

    /**
     * @var array<string, mixed>
     */
    #[Locked]
    public array $perfil = [];

    public string $tabActiva = 'informacion';

    // Edición completa del perfil
    public bool $modalEditarAbierto = false;

    public string $formNombre = '';

    public string $formTipoDocumento = 'CC';

    public string $formDocumento = '';

    public string $formCelular = '';

    public string $formFechaNacimiento = '';

    public string $formLugarNacimiento = '';

    public string $formGenero = '';

    public string $formEstadoCivil = '';

    public string $formCelularSecundario = '';

    public string $formTelefonoFijo = '';

    public string $formCorreoPersonal = '';

    public string $formCanalPreferido = '';

    public string $formDireccion = '';

    public string $formCiudad = '';

    public string $formEstrato = '';

    public string $formTipoVivienda = '';

    public string $formTiempoResidencia = '';

    public string $formContactoEmergencia = '';

    public string $formCelularEmergencia = '';

    public string $formSegundoContacto = '';

    public string $formGrupoSanguineo = '';

    public string $formEps = '';

    public string $formAlergias = '';

    public string $formEnfasis = '';

    public string $formJornada = '';

    public string $formFechaIngreso = '';

    public string $formEstadoMatricula = DocenteEstudiante::ESTADO_SIN_MATRICULA;

    public string $formProgramaId = '';

    public string $formCicloCursando = '';

    // Estado de cuenta: Paz y Salvo
    public bool $modalPazYSalvoAbierto = false;

    public string $pysConcepto = 'Paz y Salvo Académico y Financiero';

    public string $pysPeriodoId = '';

    public string $pysProgramaId = '';

    public string $pysObservacion = '';

    #[Locked]
    public ?string $ultimoPazYSalvoUrl = null;

    #[Locked]
    public ?string $ultimoPazYSalvoNumero = null;

    // Estado de cuenta: Recibo Consolidado
    public bool $modalReciboConsolidadoAbierto = false;

    public string $reciboConsolidadoObservacion = '';

    #[Locked]
    public ?string $ultimoReciboConsolidadoUrl = null;

    #[Locked]
    public ?string $ultimoReciboConsolidadoNumero = null;

    // Estado de cuenta: Asignar cobro al estudiante
    public bool $modalAsignarCobroAbierto = false;

    public string $cobroAsignarTarifaId = '';

    // Documentos
    public string $docCategoria = EstudianteDocumento::CATEGORIA_FOTOCOPIA_CEDULA;

    public string $docTitulo = '';

    public string $docDescripcion = '';

    /**
     * @var TemporaryUploadedFile|null
     */
    public $documentoArchivo = null;

    public bool $modalEliminarDocAbierto = false;

    #[Locked]
    public ?int $docEliminarId = null;

    #[Locked]
    public string $docEliminarTitulo = '';

    // Seguimiento / Observaciones
    public string $filtroSeguimiento = 'todos';

    public string $obsTipo = EstudianteObservacion::TIPO_GENERAL;

    public string $obsGrupoId = '';

    public string $obsContenido = '';

    private ?Docente $docenteCache = null;

    public function mount(int $estudianteId, EstudiantePerfilService $service): void
    {
        $this->estudianteId = $estudianteId;
        $docente = $this->docente();
        abort_if($docente === null, 403);

        try {
            $this->cargarPerfil($service, $docente);
        } catch (AuthorizationException) {
            abort(403);
        }

        $tabInicial = (string) request()->query('tab', 'informacion');
        $this->cambiarTab($tabInicial);
    }

    public function cambiarTab(string $tab): void
    {
        $permitidos = $this->cobrosActivo
            ? ['informacion', 'notas', 'cuenta', 'documentos', 'seguimiento']
            : ['informacion', 'notas', 'documentos', 'seguimiento'];

        $this->tabActiva = in_array($tab, $permitidos, true) ? $tab : 'informacion';
    }

    // =========================================================
    // EDICIÓN COMPLETA DEL PERFIL
    // =========================================================

    public function abrirModalEditarPerfil(): void
    {
        $this->resetValidation();
        $info = $this->perfil['informacion_personal'] ?? [];
        $raw = is_array($this->perfil['datos_perfil_raw'] ?? null) ? $this->perfil['datos_perfil_raw'] : [];

        $this->formNombre = (string) ($info['identidad']['nombre_completo'] ?? '');
        $this->formTipoDocumento = (string) ($info['identidad']['tipo_documento_codigo'] ?? 'CC');
        $this->formDocumento = (string) ($info['identidad']['documento_numero'] ?? '');
        $this->formCelular = (string) ($info['contacto']['celular_principal'] ?? '');
        $this->formFechaNacimiento = (string) ($raw['fecha_nacimiento'] ?? '');
        $this->formLugarNacimiento = (string) ($raw['lugar_nacimiento'] ?? '');
        $this->formGenero = (string) ($raw['genero'] ?? '');
        $this->formEstadoCivil = (string) ($raw['estado_civil'] ?? '');
        $this->formCelularSecundario = (string) ($raw['celular_secundario'] ?? '');
        $this->formTelefonoFijo = (string) ($raw['telefono_fijo'] ?? '');
        $this->formCorreoPersonal = (string) ($raw['correo_personal'] ?? '');
        $this->formCanalPreferido = (string) ($raw['canal_preferido'] ?? '');
        $this->formDireccion = (string) ($raw['direccion'] ?? '');
        $this->formCiudad = (string) ($raw['ciudad'] ?? '');
        $this->formEstrato = (string) ($raw['estrato'] ?? '');
        $this->formTipoVivienda = (string) ($raw['tipo_vivienda'] ?? '');
        $this->formTiempoResidencia = (string) ($raw['tiempo_residencia'] ?? '');
        $this->formContactoEmergencia = (string) ($raw['contacto_emergencia'] ?? '');
        $this->formCelularEmergencia = (string) ($raw['celular_emergencia'] ?? '');
        $this->formSegundoContacto = (string) ($raw['segundo_contacto'] ?? '');
        $this->formGrupoSanguineo = (string) ($raw['grupo_sanguineo'] ?? '');
        $this->formEps = (string) ($raw['eps'] ?? '');
        $this->formAlergias = (string) ($raw['alergias'] ?? '');
        $this->formEnfasis = (string) ($raw['enfasis'] ?? '');
        $this->formJornada = (string) ($raw['jornada'] ?? '');
        $this->formFechaIngreso = (string) ($raw['fecha_ingreso'] ?? '');
        $this->formEstadoMatricula = (string) ($info['matricula_programa']['estado_matricula'] ?? DocenteEstudiante::ESTADO_SIN_MATRICULA);
        $this->formProgramaId = isset($info['matricula_programa']['programa_id']) && $info['matricula_programa']['programa_id'] !== null
            ? (string) $info['matricula_programa']['programa_id']
            : '';
        $this->formCicloCursando = isset($info['matricula_programa']['ciclo_cursando']) && $info['matricula_programa']['ciclo_cursando'] !== null
            ? (string) $info['matricula_programa']['ciclo_cursando']
            : '';

        $this->modalEditarAbierto = true;
    }

    public function cerrarModalEditarPerfil(): void
    {
        $this->modalEditarAbierto = false;
        $this->resetValidation();
    }

    public function guardarPerfilCompleto(EstudiantePerfilService $service): void
    {
        $docente = $this->docente();
        if (! $docente) {
            return;
        }

        $this->resetValidation();

        try {
            $service->actualizarPerfilCompleto($docente, $this->estudianteId, [
                'nombre' => $this->formNombre,
                'tipo_documento' => $this->formTipoDocumento,
                'documento_identidad' => $this->formDocumento,
                'celular' => $this->formCelular,
                'fecha_nacimiento' => $this->formFechaNacimiento !== '' ? $this->formFechaNacimiento : null,
                'lugar_nacimiento' => $this->formLugarNacimiento,
                'genero' => $this->formGenero,
                'estado_civil' => $this->formEstadoCivil,
                'celular_secundario' => $this->formCelularSecundario,
                'telefono_fijo' => $this->formTelefonoFijo,
                'correo_personal' => $this->formCorreoPersonal !== '' ? $this->formCorreoPersonal : null,
                'canal_preferido' => $this->formCanalPreferido,
                'direccion' => $this->formDireccion,
                'ciudad' => $this->formCiudad,
                'estrato' => $this->formEstrato,
                'tipo_vivienda' => $this->formTipoVivienda,
                'tiempo_residencia' => $this->formTiempoResidencia,
                'contacto_emergencia' => $this->formContactoEmergencia,
                'celular_emergencia' => $this->formCelularEmergencia,
                'segundo_contacto' => $this->formSegundoContacto,
                'grupo_sanguineo' => $this->formGrupoSanguineo,
                'eps' => $this->formEps,
                'alergias' => $this->formAlergias,
                'enfasis' => $this->formEnfasis,
                'jornada' => $this->formJornada,
                'fecha_ingreso' => $this->formFechaIngreso !== '' ? $this->formFechaIngreso : null,
                'estado_matricula' => $this->formEstadoMatricula,
                'programa_id' => is_numeric($this->formProgramaId) ? (int) $this->formProgramaId : null,
            ]);

            $this->modalEditarAbierto = false;
            $this->cargarPerfil($service, $docente);
            session()->flash('mensaje_perfil', 'Perfil del estudiante actualizado correctamente.');
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $mapa = [
                    'nombre' => 'formNombre',
                    'correo_personal' => 'formCorreoPersonal',
                    'documento_identidad' => 'formDocumento',
                    'celular' => 'formCelular',
                ];
                $this->addError($mapa[$campo] ?? $campo, $mensajes[0]);
            }
        } catch (AuthorizationException $e) {
            session()->flash('error_perfil', $e->getMessage());
        }
    }

    // =========================================================
    // ESTADO DE CUENTA: PAZ Y SALVO
    // =========================================================

    public function abrirModalPazYSalvo(): void
    {
        if (! $this->cobrosActivo) {
            return;
        }

        $this->resetValidation('pazYSalvo');
        $this->pysConcepto = 'Paz y Salvo Académico y Financiero';
        $this->pysPeriodoId = '';
        $this->pysProgramaId = isset($this->perfil['estado_cuenta']['programa_id']) && $this->perfil['estado_cuenta']['programa_id'] !== null
            ? (string) $this->perfil['estado_cuenta']['programa_id']
            : '';
        $this->pysObservacion = '';
        $this->modalPazYSalvoAbierto = true;
    }

    public function cerrarModalPazYSalvo(): void
    {
        $this->modalPazYSalvoAbierto = false;
        $this->resetValidation('pazYSalvo');
    }

    public function emitirPazYSalvo(EstudiantePerfilService $service): void
    {
        $docente = $this->docente();
        if (! $docente || ! $this->cobrosActivo) {
            return;
        }

        $this->resetValidation('pazYSalvo');

        try {
            $ps = $service->generarPazYSalvo($docente, $this->estudianteId, [
                'concepto' => $this->pysConcepto,
                'periodo_id' => is_numeric($this->pysPeriodoId) ? (int) $this->pysPeriodoId : null,
                'programa_id' => is_numeric($this->pysProgramaId) ? (int) $this->pysProgramaId : null,
                'observacion' => $this->pysObservacion,
            ]);

            $this->ultimoPazYSalvoUrl = route('docente.estudiantes.paz-salvo.ver', (int) $ps->id);
            $this->ultimoPazYSalvoNumero = (string) $ps->numero_certificado;
            $this->modalPazYSalvoAbierto = false;
            $this->cargarPerfil($service, $docente);
            session()->flash('mensaje_perfil', "Paz y Salvo {$ps->numero_certificado} emitido y guardado correctamente.");
        } catch (ValidationException $e) {
            foreach ($e->errors() as $msgs) {
                $this->addError('pazYSalvo', $msgs[0]);
            }
        } catch (AuthorizationException $e) {
            session()->flash('error_perfil', $e->getMessage());
        }
    }

    // =========================================================
    // ESTADO DE CUENTA: RECIBO CONSOLIDADO
    // =========================================================

    public function abrirModalReciboConsolidado(): void
    {
        if (! $this->cobrosActivo) {
            return;
        }

        $this->resetValidation('reciboConsolidado');
        $this->reciboConsolidadoObservacion = '';
        $this->modalReciboConsolidadoAbierto = true;
    }

    public function cerrarModalReciboConsolidado(): void
    {
        $this->modalReciboConsolidadoAbierto = false;
        $this->resetValidation('reciboConsolidado');
    }

    public function emitirReciboConsolidado(EstudiantePerfilService $service): void
    {
        $docente = $this->docente();
        if (! $docente || ! $this->cobrosActivo) {
            return;
        }

        $this->resetValidation('reciboConsolidado');

        try {
            $programaId = isset($this->perfil['estado_cuenta']['programa_id']) && $this->perfil['estado_cuenta']['programa_id'] !== null
                ? (int) $this->perfil['estado_cuenta']['programa_id']
                : null;

            $recibo = $service->generarReciboConsolidado(
                $docente,
                $this->estudianteId,
                $this->reciboConsolidadoObservacion,
                $programaId
            );

            $this->ultimoReciboConsolidadoUrl = route('docente.estudiantes.recibo-consolidado.ver', (int) $recibo->id);
            $this->ultimoReciboConsolidadoNumero = (string) $recibo->numero_recibo;
            $this->modalReciboConsolidadoAbierto = false;
            $this->cargarPerfil($service, $docente);
            session()->flash('mensaje_perfil', "Recibo consolidado {$recibo->numero_recibo} generado y guardado.");
        } catch (ValidationException $e) {
            foreach ($e->errors() as $msgs) {
                $this->addError('reciboConsolidado', $msgs[0]);
            }
        } catch (AuthorizationException $e) {
            session()->flash('error_perfil', $e->getMessage());
        }
    }

    // =========================================================
    // ESTADO DE CUENTA: ASIGNAR COBRO AL ESTUDIANTE
    // =========================================================

    public function abrirModalAsignarCobro(): void
    {
        if (! $this->cobrosActivo) {
            return;
        }

        $this->resetValidation('cobroAsignar');
        $this->cobroAsignarTarifaId = '';
        $this->modalAsignarCobroAbierto = true;
    }

    public function cerrarModalAsignarCobro(): void
    {
        $this->modalAsignarCobroAbierto = false;
        $this->cobroAsignarTarifaId = '';
        $this->resetValidation('cobroAsignar');
    }

    public function asignarCobroAlEstudiante(CobrosService $cobrosService, EstudiantePerfilService $service): void
    {
        $docente = $this->docente();
        if (! $docente || ! $this->cobrosActivo) {
            return;
        }

        $this->resetValidation('cobroAsignar');

        if (! is_numeric($this->cobroAsignarTarifaId) || (int) $this->cobroAsignarTarifaId <= 0) {
            $this->addError('cobroAsignar', 'Selecciona un concepto o tarifa para asignar.');

            return;
        }

        try {
            $creados = $cobrosService->asignarCobroAEstudiante(
                $docente,
                $this->estudianteId,
                (int) $this->cobroAsignarTarifaId
            );

            $this->modalAsignarCobroAbierto = false;
            $this->cobroAsignarTarifaId = '';
            $this->cargarPerfil($service, $docente);

            session()->flash(
                'mensaje_perfil',
                $creados > 0
                    ? "Cobro asignado al estudiante ({$creados} cargo(s) creado(s))."
                    : 'Este concepto ya estaba asignado al estudiante.'
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $msgs) {
                $this->addError('cobroAsignar', $msgs[0]);
            }
        }
    }

    // =========================================================
    // DOCUMENTOS
    // =========================================================

    public function subirDocumento(EstudiantePerfilService $service): void
    {
        $docente = $this->docente();
        if (! $docente) {
            return;
        }

        $this->resetValidation(['documentoArchivo', 'docTitulo', 'documento']);

        $this->validate([
            'docCategoria' => ['required', 'string'],
            'docTitulo' => ['required', 'string', 'max:180'],
            'documentoArchivo' => ['required', 'file', 'max:'.EstudianteDocumento::MAX_TAMANO_KB, 'mimes:'.implode(',', EstudianteDocumento::EXTENSIONES_PERMITIDAS)],
        ], [
            'docTitulo.required' => 'Ingresa un título para el documento.',
            'documentoArchivo.required' => 'Selecciona un archivo para subir.',
            'documentoArchivo.mimes' => 'Formato no permitido. Usa PDF, JPG, PNG, WEBP, DOC o DOCX.',
            'documentoArchivo.max' => 'El archivo no debe superar los 10 MB.',
        ]);

        try {
            $service->subirDocumento($docente, $this->estudianteId, $this->documentoArchivo, [
                'categoria' => $this->docCategoria,
                'titulo' => $this->docTitulo,
                'descripcion' => $this->docDescripcion,
            ]);

            $this->docTitulo = '';
            $this->docDescripcion = '';
            $this->documentoArchivo = null;
            $this->cargarPerfil($service, $docente);
            session()->flash('mensaje_perfil', 'Documento subido correctamente al expediente del estudiante.');
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $msgs) {
                $this->addError($campo, $msgs[0]);
            }
        } catch (AuthorizationException $e) {
            session()->flash('error_perfil', $e->getMessage());
        }
    }

    public function solicitarEliminarDocumento(int $docId, string $titulo): void
    {
        $this->docEliminarId = $docId;
        $this->docEliminarTitulo = $titulo;
        $this->modalEliminarDocAbierto = true;
    }

    public function cancelarEliminarDocumento(): void
    {
        $this->modalEliminarDocAbierto = false;
        $this->docEliminarId = null;
        $this->docEliminarTitulo = '';
    }

    public function confirmarEliminarDocumento(EstudiantePerfilService $service): void
    {
        $docente = $this->docente();
        if (! $docente || $this->docEliminarId === null) {
            return;
        }

        try {
            $service->eliminarDocumento($docente, $this->docEliminarId);
            $this->cancelarEliminarDocumento();
            $this->cargarPerfil($service, $docente);
            session()->flash('mensaje_perfil', 'Documento eliminado del expediente.');
        } catch (AuthorizationException $e) {
            session()->flash('error_perfil', $e->getMessage());
            $this->cancelarEliminarDocumento();
        }
    }

    // =========================================================
    // SEGUIMIENTO Y OBSERVACIONES
    // =========================================================

    public function cambiarFiltroSeguimiento(string $filtro): void
    {
        if (in_array($filtro, ['todos', 'observacion', 'reporte_docente', 'reporte_estudiante'], true)) {
            $this->filtroSeguimiento = $filtro;
        }
    }

    public function guardarObservacion(EstudiantesDirectorioService $directorioService, EstudiantePerfilService $perfilService): void
    {
        $docente = $this->docente();
        if (! $docente) {
            return;
        }

        $this->resetValidation('observacion');

        try {
            $grupoId = is_numeric($this->obsGrupoId) && (int) $this->obsGrupoId > 0
                ? (int) $this->obsGrupoId
                : null;

            $directorioService->guardarObservacion(
                $docente,
                $this->estudianteId,
                $this->obsContenido,
                $this->obsTipo,
                $grupoId
            );

            $this->obsContenido = '';
            $this->obsGrupoId = '';
            $this->cargarPerfil($perfilService, $docente);
            session()->flash('mensaje_perfil', 'Observación agregada al seguimiento del estudiante.');
        } catch (ValidationException $e) {
            foreach ($e->errors() as $msgs) {
                $this->addError('observacion', $msgs[0]);
            }
        } catch (AuthorizationException $e) {
            session()->flash('error_perfil', $e->getMessage());
        }
    }

    public function eliminarObservacion(int $observacionId, EstudiantePerfilService $service): void
    {
        $docente = $this->docente();
        if (! $docente) {
            return;
        }

        try {
            $service->eliminarObservacion($docente, $observacionId);
            $this->cargarPerfil($service, $docente);
            session()->flash('mensaje_perfil', 'Observación eliminada.');
        } catch (AuthorizationException $e) {
            session()->flash('error_perfil', $e->getMessage());
        }
    }

    // =========================================================
    // RENDER (0 SQL)
    // =========================================================

    public function render()
    {
        $itemsSeguimiento = (array) ($this->perfil['seguimiento']['items'] ?? []);

        if ($this->filtroSeguimiento !== 'todos') {
            $itemsSeguimiento = array_values(array_filter(
                $itemsSeguimiento,
                fn (array $item): bool => ($item['origen'] ?? '') === $this->filtroSeguimiento
            ));
        }

        return view('components.docente.⚡estudiante-perfil', [
            'seguimientoFiltrado' => $itemsSeguimiento,
        ])->layout('layouts.docente');
    }

    private function cargarPerfil(EstudiantePerfilService $service, Docente $docente): void
    {
        $datos = $service->cargarPerfilCompleto($docente, $this->estudianteId);
        $this->perfil = $datos;
        $this->cobrosActivo = (bool) $datos['cobros_activo'];

        if (! $this->cobrosActivo && $this->tabActiva === 'cuenta') {
            $this->tabActiva = 'informacion';
        }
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
