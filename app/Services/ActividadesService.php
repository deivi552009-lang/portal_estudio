<?php

namespace App\Services;

use App\Models\Actividad;
use App\Models\CalendarioEvento;
use App\Models\Docente;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\GuiaEstudio;
use App\Models\IaBorradorTaller;
use App\Models\IaConversacion;
use App\Services\Ia\TallerPdfGeneratorService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class ActividadesService
{
    public const TIPOS_CATEGORIA = [
        'taller',
        'proyecto',
        'actividad',
        'otro',
    ];

    public const TIPOS_PREDETERMINADOS = [
        'taller',
        'proyecto',
        'actividad',
    ];

    public const DESCRIPCION_DEFECTO_PDF = 'Consulta el documento PDF adjunto con las preguntas y ejercicios del taller.';

    private readonly TallerPdfGeneratorService $pdfGenerator;

    public function __construct(
        private readonly PonderacionService $ponderacionService,
        ?TallerPdfGeneratorService $pdfGenerator = null,
    ) {
        $this->pdfGenerator = $pdfGenerator ?? new TallerPdfGeneratorService;
    }

    /**
     * Crea una actividad publicada para el grupo y vincula o crea su evaluación.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function crearActividad(
        Docente $docente,
        Grupo $grupo,
        array $datos,
        ?UploadedFile $archivo = null,
        ?string $rutaArchivoPublico = null
    ): Actividad {
        $this->autorizarGrupoDocente($docente, $grupo);

        $tipoInfo = $this->validarYNormalizarTipo(
            $datos['tipo'] ?? null,
            $datos['tipo_personalizado'] ?? null,
            30
        );
        $titulo = $this->validarTitulo($datos['titulo'] ?? null);
        $descripcion = $this->normalizarDescripcion($datos['descripcion'] ?? null, false);
        $fechaLimite = $this->validarFechaLimite($datos['fecha_limite'] ?? null, true);
        $horaLimite = $this->validarHoraLimite($datos['hora_limite'] ?? null, true);
        $porcentaje = $this->normalizarPorcentaje($datos['porcentaje'] ?? null, 0.0);
        $evaluacionId = $this->normalizarEnteroOpcional($datos['evaluacion_id'] ?? null, 'evaluacion_id');

        $rutaArchivoValidada = null;
        if ($archivo === null && $rutaArchivoPublico !== null) {
            if (
                ! str_starts_with($rutaArchivoPublico, TallerPdfGeneratorService::PREFIJO_PUBLICO)
                || str_contains($rutaArchivoPublico, '..')
                || str_contains($rutaArchivoPublico, '\\')
            ) {
                throw ValidationException::withMessages([
                    'archivo' => 'La ruta del archivo adjunto de la actividad no es válida.',
                ]);
            }

            $rutaArchivoValidada = $rutaArchivoPublico;
        }

        $rutaArchivoGuardado = $rutaArchivoValidada;

        try {
            return DB::transaction(function () use (
                $docente,
                $grupo,
                $tipoInfo,
                $titulo,
                $descripcion,
                $fechaLimite,
                $horaLimite,
                $porcentaje,
                $evaluacionId,
                $archivo,
                &$rutaArchivoGuardado
            ): Actividad {
                $grupoActual = Grupo::query()
                    ->whereKey($grupo->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->autorizarGrupoDocente($docente, $grupoActual);

                $evaluacionExistente = null;

                if ($evaluacionId !== null) {
                    $evaluacionExistente = $this->obtenerEvaluacionLibreParaActividad(
                        $grupoActual,
                        $evaluacionId,
                        $tipoInfo['categoria'],
                        true
                    );
                }

                $porcentajeValidado = $this->ponderacionService->validarPorcentaje(
                    $grupoActual,
                    $porcentaje,
                    $evaluacionExistente?->id
                );

                if ($archivo !== null) {
                    $rutaArchivoGuardado = $archivo->store('actividades', 'public');
                }

                $actividad = $grupoActual->actividades()->create([
                    'tipo' => $tipoInfo['tipo_final_actividad'],
                    'titulo' => $titulo,
                    'descripcion' => $descripcion,
                    'fecha_limite' => $fechaLimite,
                    'hora_limite' => $horaLimite,
                    'archivo' => $rutaArchivoGuardado,
                ]);

                if ($evaluacionExistente !== null) {
                    $evaluacionExistente->update([
                        'actividad_id' => $actividad->id,
                        'nombre' => $titulo,
                        'porcentaje' => $porcentajeValidado,
                    ]);
                } else {
                    Evaluacion::create([
                        'grupo_id' => $grupoActual->id,
                        'actividad_id' => $actividad->id,
                        'nombre' => $titulo,
                        'porcentaje' => $porcentajeValidado,
                        'tipo' => $tipoInfo['categoria'],
                    ]);
                }

                return $actividad->fresh(['evaluacion']);
            });
        } catch (Throwable $e) {
            if ($rutaArchivoGuardado !== null) {
                Storage::disk('public')->delete($rutaArchivoGuardado);
            }

            throw $e;
        }
    }

    /**
     * Actualiza una actividad existente conservando su evaluación vinculada y notas.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function actualizarActividad(
        Docente $docente,
        Actividad $actividad,
        Grupo $grupoDestino,
        array $datos,
        ?UploadedFile $archivo = null
    ): Actividad {
        $actividad->loadMissing('grupo');
        $grupoOrigen = $actividad->grupo;

        if ($grupoOrigen === null || (int) $grupoOrigen->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('No tienes autorización para actualizar esta actividad.');
        }

        $this->autorizarGrupoDocente($docente, $grupoDestino);

        $tipoInfo = $this->validarYNormalizarTipo(
            $datos['tipo'] ?? null,
            $datos['tipo_personalizado'] ?? null,
            30
        );
        $titulo = $this->validarTitulo($datos['titulo'] ?? null);
        $descripcion = $this->normalizarDescripcion($datos['descripcion'] ?? null, false);
        $fechaLimite = $this->validarFechaLimite($datos['fecha_limite'] ?? null, true);
        $horaLimite = $this->validarHoraLimite($datos['hora_limite'] ?? null, true);
        $porcentaje = $this->normalizarPorcentaje($datos['porcentaje'] ?? null, 0.0);

        $rutaArchivoAnterior = $actividad->archivo;
        $rutaArchivoNueva = null;

        try {
            $actividadActualizada = DB::transaction(function () use (
                $docente,
                $actividad,
                $grupoDestino,
                $tipoInfo,
                $titulo,
                $descripcion,
                $fechaLimite,
                $horaLimite,
                $porcentaje,
                $archivo,
                &$rutaArchivoAnterior,
                &$rutaArchivoNueva
            ): Actividad {
                $actividadActual = Actividad::query()
                    ->with('grupo')
                    ->whereKey($actividad->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    $actividadActual->grupo === null
                    || (int) $actividadActual->grupo->docente_id !== (int) $docente->id
                ) {
                    throw new AuthorizationException('No tienes autorización para actualizar esta actividad.');
                }

                $grupoActual = Grupo::query()
                    ->whereKey($grupoDestino->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->autorizarGrupoDocente($docente, $grupoActual);

                $rutaArchivoAnterior = $actividadActual->archivo;
                $rutaFinal = $rutaArchivoAnterior;

                if ($archivo !== null) {
                    $rutaArchivoNueva = $archivo->store('actividades', 'public');
                    $rutaFinal = $rutaArchivoNueva;
                }

                $actividadActual->update([
                    'grupo_id' => $grupoActual->id,
                    'tipo' => $tipoInfo['tipo_final_actividad'],
                    'titulo' => $titulo,
                    'descripcion' => $descripcion,
                    'fecha_limite' => $fechaLimite,
                    'hora_limite' => $horaLimite,
                    'archivo' => $rutaFinal,
                ]);

                $evaluacion = Evaluacion::query()
                    ->where('actividad_id', $actividadActual->id)
                    ->lockForUpdate()
                    ->first();

                if ($evaluacion !== null) {
                    $excluirId = (int) $evaluacion->grupo_id === (int) $grupoActual->id
                        ? $evaluacion->id
                        : null;

                    $porcentajeValidado = $this->ponderacionService->validarPorcentaje(
                        $grupoActual,
                        $porcentaje,
                        $excluirId
                    );

                    $evaluacion->update([
                        'grupo_id' => $grupoActual->id,
                        'nombre' => $titulo,
                        'porcentaje' => $porcentajeValidado,
                    ]);
                } else {
                    $porcentajeValidado = $this->ponderacionService->validarPorcentaje(
                        $grupoActual,
                        $porcentaje
                    );

                    Evaluacion::create([
                        'grupo_id' => $grupoActual->id,
                        'actividad_id' => $actividadActual->id,
                        'nombre' => $titulo,
                        'porcentaje' => $porcentajeValidado,
                        'tipo' => $tipoInfo['categoria'],
                    ]);
                }

                return $actividadActual->fresh(['evaluacion']);
            });
        } catch (Throwable $e) {
            if ($rutaArchivoNueva !== null) {
                Storage::disk('public')->delete($rutaArchivoNueva);
            }

            throw $e;
        }

        if (
            $rutaArchivoNueva !== null
            && $rutaArchivoAnterior !== null
            && $rutaArchivoAnterior !== ''
            && $rutaArchivoAnterior !== $rutaArchivoNueva
        ) {
            Storage::disk('public')->delete($rutaArchivoAnterior);
        }

        return $actividadActualizada;
    }

    /**
     * Crea un borrador de taller generado por IA en la tabla independiente ia_borradores_talleres
     * y genera su documento PDF privado.
     * Nunca crea ni altera registros en actividades, evaluaciones ni evaluaciones_digitales.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws ValidationException
     */
    public function crearBorradorIa(Docente $docente, Grupo $grupo, array $datos): IaBorradorTaller
    {
        $this->autorizarGrupoDocente($docente, $grupo);

        $tipoInfo = $this->validarYNormalizarTipo(
            $datos['tipo'] ?? null,
            $datos['tipo_personalizado'] ?? null,
            100
        );
        $titulo = $this->validarTitulo($datos['titulo'] ?? null);
        $contenidoDocumento = $this->normalizarContenidoDocumento($datos['contenido_documento'] ?? null);
        $descripcion = $this->normalizarDescripcion($datos['descripcion'] ?? null, false);

        if ($contenidoDocumento !== null) {
            $descripcion ??= self::DESCRIPCION_DEFECTO_PDF;
        } else {
            if ($descripcion === null) {
                throw ValidationException::withMessages([
                    'descripcion' => 'La descripción o el contenido del documento del taller es obligatorio.',
                ]);
            }

            $contenidoDocumento = $descripcion;
        }

        $fechaLimite = $this->validarFechaLimite($datos['fecha_limite'] ?? null, false);
        $horaLimite = $this->validarHoraLimite($datos['hora_limite'] ?? null, false);

        $evaluacionId = $this->normalizarEnteroOpcional($datos['evaluacion_id'] ?? null, 'evaluacion_id');
        if ($evaluacionId !== null) {
            $this->obtenerEvaluacionLibreParaActividad(
                $grupo,
                $evaluacionId,
                $tipoInfo['categoria'],
                false
            );
        }

        $porcentaje = $this->normalizarPorcentaje($datos['porcentaje'] ?? null, null);
        if ($porcentaje !== null) {
            $porcentaje = $this->ponderacionService->validarPorcentaje(
                $grupo,
                $porcentaje,
                $evaluacionId
            );
        }

        $guiaEstudioId = $this->normalizarEnteroOpcional($datos['guia_estudio_id'] ?? null, 'guia_estudio_id');
        if ($guiaEstudioId !== null) {
            $this->verificarGuiaPropia($docente, $guiaEstudioId);
        }

        $conversacionId = $this->normalizarEnteroOpcional($datos['conversacion_id'] ?? null, 'conversacion_id');
        if ($conversacionId !== null) {
            $this->verificarConversacionPropia($docente, $conversacionId);
        }

        $rutaPdfGenerado = null;

        try {
            return DB::transaction(function () use (
                $docente,
                $grupo,
                $conversacionId,
                $guiaEstudioId,
                $evaluacionId,
                $tipoInfo,
                $titulo,
                $descripcion,
                $contenidoDocumento,
                $porcentaje,
                $fechaLimite,
                $horaLimite,
                &$rutaPdfGenerado
            ): IaBorradorTaller {
                $borrador = IaBorradorTaller::create([
                    'docente_id' => $docente->id,
                    'grupo_id' => $grupo->id,
                    'conversacion_id' => $conversacionId,
                    'guia_estudio_id' => $guiaEstudioId,
                    'evaluacion_id' => $evaluacionId,
                    'tipo' => $tipoInfo['categoria'],
                    'tipo_personalizado' => $tipoInfo['tipo_personalizado'],
                    'titulo' => $titulo,
                    'descripcion' => $descripcion,
                    'contenido_documento' => $contenidoDocumento,
                    'archivo_pdf' => null,
                    'archivo_pdf_nombre' => null,
                    'porcentaje' => $porcentaje,
                    'fecha_limite' => $fechaLimite,
                    'hora_limite' => $horaLimite,
                    'estado' => IaBorradorTaller::ESTADO_BORRADOR,
                    'actividad_id' => null,
                ]);

                $borrador->setRelation('grupo', $grupo);
                $borrador->setRelation('docente', $docente);

                $pdfInfo = $this->pdfGenerator->generarParaBorrador($borrador, false);
                $rutaPdfGenerado = $pdfInfo['ruta'];

                $borrador->forceFill([
                    'archivo_pdf' => $pdfInfo['ruta'],
                    'archivo_pdf_nombre' => $pdfInfo['nombre'],
                ])->save();

                return $borrador->fresh();
            });
        } catch (Throwable $e) {
            if ($rutaPdfGenerado !== null) {
                $this->pdfGenerator->eliminarPdfBorrador($rutaPdfGenerado);
            }

            throw $e;
        }
    }

    /**
     * Actualiza un borrador IA en estado borrador y regenera su PDF privado sin publicarlo.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function actualizarBorradorIa(
        Docente $docente,
        IaBorradorTaller $borrador,
        array $datos
    ): IaBorradorTaller {
        $archivoPdfAnterior = null;
        $rutaPdfNueva = null;

        try {
            $borradorActualizado = DB::transaction(function () use (
                $docente,
                $borrador,
                $datos,
                &$archivoPdfAnterior,
                &$rutaPdfNueva
            ): IaBorradorTaller {
                $borradorActual = IaBorradorTaller::query()
                    ->with(['grupo.materia', 'docente.user', 'guiaEstudio'])
                    ->whereKey($borrador->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((int) $borradorActual->docente_id !== (int) $docente->id) {
                    throw new AuthorizationException('No tienes autorización para editar este borrador.');
                }

                if ($borradorActual->estado !== IaBorradorTaller::ESTADO_BORRADOR) {
                    throw ValidationException::withMessages([
                        'borrador' => 'Solo se pueden editar borradores que aún no han sido publicados ni descartados.',
                    ]);
                }

                if ($borradorActual->grupo === null) {
                    throw ValidationException::withMessages([
                        'borrador' => 'El grupo asociado al borrador ya no existe.',
                    ]);
                }

                $tipoPersonalizado = array_key_exists('tipo_personalizado', $datos)
                    ? $datos['tipo_personalizado']
                    : $borradorActual->tipo_personalizado;
                $tipoInfo = $this->validarYNormalizarTipo(
                    $borradorActual->tipo,
                    $tipoPersonalizado,
                    100
                );

                $titulo = array_key_exists('titulo', $datos)
                    ? $this->validarTitulo($datos['titulo'])
                    : (string) $borradorActual->titulo;

                $contenidoDocumento = array_key_exists('contenido_documento', $datos)
                    ? $this->normalizarContenidoDocumento($datos['contenido_documento'])
                    : $this->normalizarContenidoDocumento($borradorActual->contenido_documento);

                $descripcion = array_key_exists('descripcion', $datos)
                    ? $this->normalizarDescripcion($datos['descripcion'], false)
                    : $this->normalizarDescripcion($borradorActual->descripcion, false);

                if ($contenidoDocumento !== null) {
                    $descripcion ??= self::DESCRIPCION_DEFECTO_PDF;
                } else {
                    if ($descripcion === null) {
                        throw ValidationException::withMessages([
                            'contenido_documento' => 'El contenido del documento PDF o la descripción es obligatorio.',
                        ]);
                    }

                    $contenidoDocumento = $descripcion;
                }

                $fechaLimite = array_key_exists('fecha_limite', $datos)
                    ? $this->validarFechaLimite($datos['fecha_limite'], false)
                    : $borradorActual->fecha_limite?->format('Y-m-d');

                $horaLimite = array_key_exists('hora_limite', $datos)
                    ? $this->validarHoraLimite($datos['hora_limite'], false)
                    : $borradorActual->hora_limite;

                $porcentaje = array_key_exists('porcentaje', $datos)
                    ? $this->normalizarPorcentaje($datos['porcentaje'], null)
                    : ($borradorActual->porcentaje !== null ? (float) $borradorActual->porcentaje : null);

                if ($porcentaje !== null) {
                    $porcentaje = $this->ponderacionService->validarPorcentaje(
                        $borradorActual->grupo,
                        $porcentaje,
                        $borradorActual->evaluacion_id
                    );
                }

                $archivoPdfAnterior = $borradorActual->archivo_pdf;

                $borradorActual->fill([
                    'tipo_personalizado' => $tipoInfo['tipo_personalizado'],
                    'titulo' => $titulo,
                    'descripcion' => $descripcion,
                    'contenido_documento' => $contenidoDocumento,
                    'porcentaje' => $porcentaje,
                    'fecha_limite' => $fechaLimite,
                    'hora_limite' => $horaLimite,
                ]);

                $pdfInfo = $this->pdfGenerator->generarParaBorrador($borradorActual, false);
                $rutaPdfNueva = $pdfInfo['ruta'];

                $borradorActual->forceFill([
                    'archivo_pdf' => $pdfInfo['ruta'],
                    'archivo_pdf_nombre' => $pdfInfo['nombre'],
                ])->save();

                return $borradorActual->fresh();
            });
        } catch (Throwable $e) {
            if ($rutaPdfNueva !== null) {
                $this->pdfGenerator->eliminarPdfBorrador($rutaPdfNueva);
            }

            throw $e;
        }

        if (
            $archivoPdfAnterior !== null
            && $archivoPdfAnterior !== ''
            && $archivoPdfAnterior !== $rutaPdfNueva
        ) {
            $this->pdfGenerator->eliminarPdfBorrador($archivoPdfAnterior);
        }

        return $borradorActualizado;
    }

    /**
     * Publica explícitamente un borrador IA en la tabla actividades (idempotente y transaccional),
     * adjuntando el PDF en disco público y limpiando el archivo privado temporal.
     *
     * @param  array<string, mixed>|null  $ajustes
     * @return array{borrador: IaBorradorTaller, actividad: ?Actividad, ya_publicado: bool, calendario_evento?: ?CalendarioEvento}
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function publicarBorradorEnActividades(
        Docente $docente,
        IaBorradorTaller $borrador,
        ?array $ajustes = null
    ): array {
        $rutaPdfPublica = null;
        $rutaPdfPrivadoNuevo = null;
        $archivoPdfAnterior = null;
        $grupoPublicado = null;
        $categoriaPublicada = null;

        try {
            $resultado = DB::transaction(function () use (
                $docente,
                $borrador,
                $ajustes,
                &$rutaPdfPublica,
                &$rutaPdfPrivadoNuevo,
                &$archivoPdfAnterior,
                &$grupoPublicado,
                &$categoriaPublicada
            ): array {
                $borradorActual = IaBorradorTaller::query()
                    ->with(['grupo.materia', 'docente.user', 'guiaEstudio', 'actividad.evaluacion'])
                    ->whereKey($borrador->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((int) $borradorActual->docente_id !== (int) $docente->id) {
                    throw new AuthorizationException('No tienes autorización para publicar este borrador.');
                }

                if (
                    $borradorActual->estado === IaBorradorTaller::ESTADO_PUBLICADO
                    && $borradorActual->actividad_id !== null
                ) {
                    return [
                        'borrador' => $borradorActual,
                        'actividad' => $borradorActual->actividad,
                        'ya_publicado' => true,
                    ];
                }

                if ($borradorActual->estado === IaBorradorTaller::ESTADO_DESCARTADO) {
                    throw ValidationException::withMessages([
                        'borrador' => 'Un borrador descartado no puede publicarse en Actividades.',
                    ]);
                }

                if ($borradorActual->estado !== IaBorradorTaller::ESTADO_BORRADOR) {
                    throw ValidationException::withMessages([
                        'borrador' => 'El borrador seleccionado no se encuentra en estado borrador.',
                    ]);
                }

                if ($borradorActual->grupo === null) {
                    throw ValidationException::withMessages([
                        'borrador' => 'El grupo asociado al borrador ya no existe.',
                    ]);
                }

                $ajustes = $ajustes ?? [];

                $tipo = array_key_exists('tipo', $ajustes)
                    ? $ajustes['tipo']
                    : $borradorActual->tipo;
                $tipoPersonalizado = array_key_exists('tipo_personalizado', $ajustes)
                    ? $ajustes['tipo_personalizado']
                    : $borradorActual->tipo_personalizado;
                $titulo = array_key_exists('titulo', $ajustes)
                    ? $ajustes['titulo']
                    : $borradorActual->titulo;
                $descripcionRaw = array_key_exists('descripcion', $ajustes)
                    ? $ajustes['descripcion']
                    : $borradorActual->descripcion;
                $contenidoRaw = array_key_exists('contenido_documento', $ajustes)
                    ? $ajustes['contenido_documento']
                    : $borradorActual->contenido_documento;
                $porcentaje = array_key_exists('porcentaje', $ajustes)
                    ? $ajustes['porcentaje']
                    : ($borradorActual->porcentaje !== null ? (float) $borradorActual->porcentaje : 0.0);
                $fechaLimite = array_key_exists('fecha_limite', $ajustes)
                    ? $ajustes['fecha_limite']
                    : $borradorActual->fecha_limite?->format('Y-m-d');
                $horaLimite = array_key_exists('hora_limite', $ajustes)
                    ? $ajustes['hora_limite']
                    : $borradorActual->hora_limite;
                $evaluacionId = array_key_exists('evaluacion_id', $ajustes)
                    ? $ajustes['evaluacion_id']
                    : $borradorActual->evaluacion_id;

                $tipoInfo = $this->validarYNormalizarTipo($tipo, $tipoPersonalizado, 30);
                $tituloValidado = $this->validarTitulo($titulo);
                $descripcionValidada = $this->normalizarDescripcion($descripcionRaw, false);
                $contenidoValidado = $this->normalizarContenidoDocumento($contenidoRaw);

                if ($contenidoValidado !== null) {
                    $descripcionValidada ??= self::DESCRIPCION_DEFECTO_PDF;
                } elseif ($descripcionValidada !== null) {
                    $contenidoValidado = $descripcionValidada;
                }

                $fechaLimiteValidada = $this->validarFechaLimite($fechaLimite, true);
                $horaLimiteValidada = $this->validarHoraLimite($horaLimite, true);
                $porcentajeValidadoInput = $this->normalizarPorcentaje($porcentaje, 0.0);
                $evaluacionIdAplicado = $this->normalizarEnteroOpcional($evaluacionId, 'evaluacion_id');

                $archivoPdfAnterior = $borradorActual->archivo_pdf;
                $pdfPrivadoFaltante = ! $this->pdfGenerator->esRutaBorradorValida($archivoPdfAnterior)
                    || ! Storage::disk('local')->exists((string) $archivoPdfAnterior);

                $porcentajePrevio = $borradorActual->porcentaje !== null
                    ? round((float) $borradorActual->porcentaje, 2)
                    : null;
                $porcentajeNuevo = $porcentajeValidadoInput !== null
                    ? round((float) $porcentajeValidadoInput, 2)
                    : null;

                $huboCambiosPdf = $tipoInfo['categoria'] !== (string) $borradorActual->tipo
                    || (string) ($tipoInfo['tipo_personalizado'] ?? '') !== (string) ($borradorActual->tipo_personalizado ?? '')
                    || $tituloValidado !== (string) $borradorActual->titulo
                    || (string) ($descripcionValidada ?? '') !== (string) ($borradorActual->descripcion ?? '')
                    || (string) ($contenidoValidado ?? '') !== (string) ($borradorActual->contenido_documento ?? '')
                    || $fechaLimiteValidada !== $borradorActual->fecha_limite?->format('Y-m-d')
                    || $horaLimiteValidada !== ($borradorActual->hora_limite ? substr((string) $borradorActual->hora_limite, 0, 5) : null)
                    || $porcentajeNuevo !== $porcentajePrevio;

                $borradorParaPdf = clone $borradorActual;
                $borradorParaPdf->fill([
                    'tipo' => $tipoInfo['categoria'],
                    'tipo_personalizado' => $tipoInfo['tipo_personalizado'],
                    'titulo' => $tituloValidado,
                    'descripcion' => (string) ($descripcionValidada ?? ''),
                    'contenido_documento' => $contenidoValidado,
                    'porcentaje' => $porcentajeNuevo,
                    'fecha_limite' => $fechaLimiteValidada,
                    'hora_limite' => $horaLimiteValidada,
                ]);

                $nombrePdfFinal = $borradorActual->archivo_pdf_nombre;

                if ($contenidoValidado !== null && ($huboCambiosPdf || $pdfPrivadoFaltante)) {
                    $pdfInfo = $this->pdfGenerator->generarParaBorrador($borradorParaPdf, false);
                    $rutaPdfPrivadoNuevo = $pdfInfo['ruta'];
                    $nombrePdfFinal = $pdfInfo['nombre'];
                    $borradorParaPdf->archivo_pdf = $pdfInfo['ruta'];
                    $borradorParaPdf->archivo_pdf_nombre = $pdfInfo['nombre'];
                }

                $rutaPdfPublica = $this->pdfGenerator->publicarPdfParaActividad($borradorParaPdf);

                $actividad = $this->crearActividad(
                    docente: $docente,
                    grupo: $borradorActual->grupo,
                    datos: [
                        'tipo' => $tipoInfo['categoria'],
                        'tipo_personalizado' => $tipoInfo['tipo_personalizado'],
                        'titulo' => $tituloValidado,
                        'descripcion' => $descripcionValidada,
                        'porcentaje' => $porcentajeValidadoInput,
                        'fecha_limite' => $fechaLimiteValidada,
                        'hora_limite' => $horaLimiteValidada,
                        'evaluacion_id' => $evaluacionIdAplicado,
                    ],
                    archivo: null,
                    rutaArchivoPublico: $rutaPdfPublica,
                );

                $porcentajeAplicado = $actividad->evaluacion?->porcentaje !== null
                    ? (float) $actividad->evaluacion->porcentaje
                    : 0.0;

                $borradorActual->update([
                    'tipo' => $tipoInfo['categoria'],
                    'tipo_personalizado' => $tipoInfo['tipo_personalizado'],
                    'titulo' => $actividad->titulo,
                    'descripcion' => (string) ($actividad->descripcion ?? ''),
                    'contenido_documento' => $contenidoValidado,
                    'archivo_pdf' => null,
                    'archivo_pdf_nombre' => $nombrePdfFinal,
                    'porcentaje' => $porcentajeAplicado,
                    'fecha_limite' => $actividad->fecha_limite->format('Y-m-d'),
                    'hora_limite' => substr((string) $actividad->hora_limite, 0, 5),
                    'evaluacion_id' => $evaluacionIdAplicado,
                    'estado' => IaBorradorTaller::ESTADO_PUBLICADO,
                    'actividad_id' => $actividad->id,
                ]);

                $grupoPublicado = $borradorActual->grupo;
                $categoriaPublicada = $tipoInfo['categoria'];

                return [
                    'borrador' => $borradorActual->fresh(),
                    'actividad' => $actividad,
                    'ya_publicado' => false,
                ];
            });
        } catch (Throwable $e) {
            if ($rutaPdfPublica !== null) {
                Storage::disk('public')->delete($rutaPdfPublica);
            }

            if ($rutaPdfPrivadoNuevo !== null) {
                $this->pdfGenerator->eliminarPdfBorrador($rutaPdfPrivadoNuevo);
            }

            throw $e;
        }

        $eventoCalendario = null;

        if (! ($resultado['ya_publicado'] ?? false)) {
            $this->pdfGenerator->eliminarPdfBorrador($archivoPdfAnterior);

            if ($rutaPdfPrivadoNuevo !== null && $rutaPdfPrivadoNuevo !== $archivoPdfAnterior) {
                $this->pdfGenerator->eliminarPdfBorrador($rutaPdfPrivadoNuevo);
            }

            $actividadPublicada = $resultado['actividad'] ?? null;

            if (
                $actividadPublicada instanceof Actividad
                && $grupoPublicado instanceof Grupo
                && CalendarioService::tablasDisponibles()
            ) {
                $ajustesArray = is_array($ajustes) ? $ajustes : [];
                $datosCalendario = [
                    'origen_tipo' => CalendarioEvento::ORIGEN_ACTIVIDAD_IA,
                    'origen_id' => (int) $actividadPublicada->id,
                    'tipo_origen' => (string) ($categoriaPublicada ?? $actividadPublicada->tipo),
                    'titulo' => (string) $actividadPublicada->titulo,
                    'descripcion' => $actividadPublicada->descripcion,
                    'fecha' => $actividadPublicada->fecha_limite?->format('Y-m-d'),
                    'hora_inicio' => $actividadPublicada->hora_limite
                        ? substr((string) $actividadPublicada->hora_limite, 0, 5)
                        : '23:59',
                    'hora_fin' => null,
                ];

                if (array_key_exists('tipo_evento_calendario', $ajustesArray)) {
                    $datosCalendario['tipo_seleccionado'] = $ajustesArray['tipo_evento_calendario'];
                }

                $registroCalendario = app(CalendarioService::class)->registrarEventoDesdePublicacionIa(
                    $docente,
                    $grupoPublicado,
                    $datosCalendario
                );

                $eventoCalendario = $registroCalendario['evento'];

                if ($registroCalendario['creado']) {
                    app(CalendarioNotificacionService::class)->notificarNuevoEventoCalendarioDocente(
                        $eventoCalendario,
                        $docente
                    );
                }
            }
        }

        $resultado['calendario_evento'] = $eventoCalendario;

        return $resultado;
    }

    /**
     * Marca como descartado un borrador IA perteneciente al docente y limpia su PDF privado.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function descartarBorradorIa(Docente $docente, IaBorradorTaller $borrador): IaBorradorTaller
    {
        $archivoPdfAnterior = null;

        $borradorDescartado = DB::transaction(function () use ($docente, $borrador, &$archivoPdfAnterior): IaBorradorTaller {
            $borradorActual = IaBorradorTaller::query()
                ->whereKey($borrador->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $borradorActual->docente_id !== (int) $docente->id) {
                throw new AuthorizationException('No tienes autorización para descartar este borrador.');
            }

            if ($borradorActual->estado === IaBorradorTaller::ESTADO_PUBLICADO) {
                throw ValidationException::withMessages([
                    'borrador' => 'No puedes descartar un borrador que ya fue publicado en Actividades.',
                ]);
            }

            $archivoPdfAnterior = $borradorActual->archivo_pdf;

            if ($borradorActual->estado !== IaBorradorTaller::ESTADO_DESCARTADO || $archivoPdfAnterior !== null) {
                $borradorActual->update([
                    'estado' => IaBorradorTaller::ESTADO_DESCARTADO,
                    'archivo_pdf' => null,
                ]);
            }

            return $borradorActual->fresh();
        });

        $this->pdfGenerator->eliminarPdfBorrador($archivoPdfAnterior);

        return $borradorDescartado;
    }

    /**
     * @throws AuthorizationException
     */
    private function autorizarGrupoDocente(Docente $docente, Grupo $grupo): void
    {
        if ((int) $grupo->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('No tienes autorización para gestionar actividades en este grupo.');
        }
    }

    /**
     * @return array{categoria: string, tipo_personalizado: ?string, tipo_final_actividad: string}
     *
     * @throws ValidationException
     */
    private function validarYNormalizarTipo(
        mixed $tipoRaw,
        mixed $tipoPersonalizadoRaw,
        int $maxPersonalizado
    ): array {
        $categoria = mb_strtolower(trim((string) ($tipoRaw ?? '')), 'UTF-8');

        if (! in_array($categoria, self::TIPOS_CATEGORIA, true)) {
            throw ValidationException::withMessages([
                'tipo' => 'El tipo de actividad debe ser taller, proyecto, actividad u otro.',
            ]);
        }

        if ($categoria === 'otro') {
            $personalizado = trim((string) ($tipoPersonalizadoRaw ?? ''));

            if ($personalizado === '') {
                throw ValidationException::withMessages([
                    'tipo_personalizado' => 'Especifica qué tipo de actividad es.',
                ]);
            }

            if (mb_strlen($personalizado, 'UTF-8') > $maxPersonalizado) {
                throw ValidationException::withMessages([
                    'tipo_personalizado' => "El tipo personalizado admite hasta {$maxPersonalizado} caracteres.",
                ]);
            }

            $normalizado = mb_strtolower((string) preg_replace('/\s+/u', ' ', $personalizado), 'UTF-8');

            if (in_array($normalizado, ['quiz', 'parcial'], true)) {
                throw ValidationException::withMessages([
                    'tipo_personalizado' => 'Los tipos Quiz y Parcial pertenecen al módulo Quiz / Parciales y no pueden crearse en Actividades.',
                ]);
            }

            return [
                'categoria' => 'otro',
                'tipo_personalizado' => $personalizado,
                'tipo_final_actividad' => $normalizado,
            ];
        }

        return [
            'categoria' => $categoria,
            'tipo_personalizado' => null,
            'tipo_final_actividad' => $categoria,
        ];
    }

    /**
     * @throws ValidationException
     */
    private function validarTitulo(mixed $tituloRaw): string
    {
        $titulo = trim((string) ($tituloRaw ?? ''));

        if ($titulo === '' || mb_strlen($titulo, 'UTF-8') > 255) {
            throw ValidationException::withMessages([
                'titulo' => 'El título es obligatorio y admite hasta 255 caracteres.',
            ]);
        }

        return $titulo;
    }

    /**
     * @throws ValidationException
     */
    private function normalizarDescripcion(mixed $descripcionRaw, bool $obligatoria): ?string
    {
        $descripcion = trim((string) ($descripcionRaw ?? ''));

        if ($obligatoria && $descripcion === '') {
            throw ValidationException::withMessages([
                'descripcion' => 'La descripción o consigna del taller es obligatoria.',
            ]);
        }

        if ($descripcion !== '' && mb_strlen($descripcion, 'UTF-8') > 15000) {
            throw ValidationException::withMessages([
                'descripcion' => 'La descripción admite hasta 15000 caracteres.',
            ]);
        }

        return $descripcion !== '' ? $descripcion : null;
    }

    /**
     * @throws ValidationException
     */
    private function normalizarContenidoDocumento(mixed $contenidoRaw): ?string
    {
        $contenido = trim((string) ($contenidoRaw ?? ''));

        if ($contenido === '') {
            return null;
        }

        if (mb_strlen($contenido, 'UTF-8') > 30000) {
            throw ValidationException::withMessages([
                'contenido_documento' => 'El contenido del documento PDF admite hasta 30000 caracteres.',
            ]);
        }

        return $contenido;
    }

    /**
     * @throws ValidationException
     */
    private function validarFechaLimite(mixed $valor, bool $obligatoria): ?string
    {
        if ($valor === null || (is_string($valor) && trim($valor) === '')) {
            if ($obligatoria) {
                throw ValidationException::withMessages([
                    'fecha_limite' => 'La fecha límite es obligatoria.',
                ]);
            }

            return null;
        }

        if (! is_string($valor)) {
            throw ValidationException::withMessages([
                'fecha_limite' => 'La fecha límite debe tener formato YYYY-MM-DD.',
            ]);
        }

        $fecha = trim($valor);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
            throw ValidationException::withMessages([
                'fecha_limite' => 'La fecha límite debe tener formato YYYY-MM-DD.',
            ]);
        }

        $parseada = Carbon::createFromFormat('!Y-m-d', $fecha);

        if (! $parseada instanceof Carbon || $parseada->format('Y-m-d') !== $fecha) {
            throw ValidationException::withMessages([
                'fecha_limite' => 'La fecha límite indicada no es válida en el calendario.',
            ]);
        }

        return $fecha;
    }

    /**
     * @throws ValidationException
     */
    private function validarHoraLimite(mixed $valor, bool $obligatoria): ?string
    {
        if ($valor === null || (is_string($valor) && trim($valor) === '')) {
            if ($obligatoria) {
                throw ValidationException::withMessages([
                    'hora_limite' => 'La hora límite es obligatoria.',
                ]);
            }

            return null;
        }

        if (! is_string($valor)) {
            throw ValidationException::withMessages([
                'hora_limite' => 'La hora límite debe tener formato HH:MM.',
            ]);
        }

        $hora = trim($valor);

        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $hora) !== 1) {
            throw ValidationException::withMessages([
                'hora_limite' => 'La hora límite debe tener formato HH:MM (24 horas).',
            ]);
        }

        return substr($hora, 0, 5);
    }

    /**
     * @throws ValidationException
     */
    private function normalizarPorcentaje(mixed $valor, ?float $defecto): ?float
    {
        if ($valor === null || (is_string($valor) && trim($valor) === '')) {
            return $defecto;
        }

        if (is_bool($valor) || ! is_numeric($valor)) {
            throw ValidationException::withMessages([
                'porcentaje' => 'El porcentaje debe ser un número válido entre 0 y 100.',
            ]);
        }

        $numero = round((float) $valor, 2);

        if ($numero < 0 || $numero > 100) {
            throw ValidationException::withMessages([
                'porcentaje' => 'El porcentaje debe estar entre 0 % y 100 %.',
            ]);
        }

        return $numero;
    }

    /**
     * @throws ValidationException
     */
    private function normalizarEnteroOpcional(mixed $valor, string $campo): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (
            is_bool($valor)
            || (! is_int($valor) && ! (is_string($valor) && preg_match('/^-?\d+$/', trim($valor)) === 1))
        ) {
            throw ValidationException::withMessages([
                $campo => "El campo {$campo} debe ser un número entero válido.",
            ]);
        }

        $entero = (int) $valor;

        if ($entero < 1) {
            throw ValidationException::withMessages([
                $campo => "El campo {$campo} debe ser mayor o igual a 1.",
            ]);
        }

        return $entero;
    }

    /**
     * @throws ValidationException
     */
    private function obtenerEvaluacionLibreParaActividad(
        Grupo $grupo,
        int $evaluacionId,
        string $categoria,
        bool $bloquear
    ): Evaluacion {
        $query = Evaluacion::query()
            ->where('grupo_id', $grupo->id)
            ->where('tipo', $categoria)
            ->whereNull('actividad_id')
            ->whereDoesntHave('evaluacionDigital')
            ->whereKey($evaluacionId);

        if ($bloquear) {
            $query->lockForUpdate();
        }

        $evaluacion = $query->first();

        if ($evaluacion === null) {
            throw ValidationException::withMessages([
                'evaluacion_id' => 'La evaluación seleccionada de Configuración ya fue vinculada, pertenece a una evaluación digital o no corresponde a esta categoría.',
            ]);
        }

        return $evaluacion;
    }

    /**
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    private function verificarGuiaPropia(Docente $docente, int $guiaEstudioId): void
    {
        $guia = GuiaEstudio::query()->find($guiaEstudioId);

        if ($guia === null) {
            throw (new ModelNotFoundException)->setModel(GuiaEstudio::class, [$guiaEstudioId]);
        }

        if ((int) $guia->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('No tienes autorización para asociar la guía de estudio seleccionada.');
        }
    }

    /**
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    private function verificarConversacionPropia(Docente $docente, int $conversacionId): void
    {
        $conversacion = IaConversacion::query()->find($conversacionId);

        if ($conversacion === null) {
            throw (new ModelNotFoundException)->setModel(IaConversacion::class, [$conversacionId]);
        }

        if ((int) $conversacion->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('No tienes autorización para asociar esta conversación.');
        }
    }
}
