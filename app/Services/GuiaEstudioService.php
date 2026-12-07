<?php

namespace App\Services;

use App\Models\Docente;
use App\Models\Grupo;
use App\Models\GuiaEstudio;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class GuiaEstudioService
{
    public const CARPETA_ARCHIVOS = 'guias_estudio';

    public const EXTENSIONES_PERMITIDAS = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'txt'];

    public const MAX_TAMANO_KB = 10240;

    public const MAX_ENLACES = 10;

    public function crear(
        Docente $docente,
        array $datos,
        ?UploadedFile $archivo = null,
        bool $publicar = false
    ): GuiaEstudio {
        return $this->guardarGuia($docente, $datos, $archivo, null, $publicar);
    }

    public function actualizar(
        GuiaEstudio $guia,
        Docente $docente,
        array $datos,
        ?UploadedFile $archivo = null,
        bool $publicar = false
    ): GuiaEstudio {
        return $this->guardarGuia($docente, $datos, $archivo, $guia, $publicar);
    }

    public function guardarGuia(
        Docente $docente,
        array $datos,
        ?UploadedFile $archivo = null,
        ?GuiaEstudio $guia = null,
        bool $publicar = false
    ): GuiaEstudio {
        if ($guia !== null) {
            $guia->loadMissing('grupo');
            $this->autorizarPropiedad($guia, $docente);

            if ($guia->estado !== GuiaEstudio::ESTADO_BORRADOR) {
                throw ValidationException::withMessages([
                    'guia' => 'Solo se pueden editar guías en estado borrador.',
                ]);
            }
        }

        $grupoId = isset($datos['grupo_id']) && is_numeric($datos['grupo_id'])
            ? (int) $datos['grupo_id']
            : 0;

        $grupo = Grupo::query()
            ->whereKey($grupoId)
            ->where('docente_id', $docente->id)
            ->first();

        if ($grupo === null) {
            throw ValidationException::withMessages([
                'grupo_id' => 'La materia seleccionada no pertenece al docente autenticado.',
            ]);
        }

        $titulo = trim((string) ($datos['titulo'] ?? ''));
        $descripcion = trim((string) ($datos['descripcion'] ?? ''));
        $tema = trim((string) ($datos['tema'] ?? ''));
        $esIndividual = (bool) ($datos['es_individual'] ?? false);
        $eliminarArchivo = (bool) ($datos['eliminar_archivo'] ?? false);
        $estudianteIds = array_values(array_unique(array_filter(
            array_map('intval', (array) ($datos['estudiante_ids'] ?? [])),
            fn (int $id): bool => $id > 0
        )));

        $validator = Validator::make([
            'titulo' => $titulo,
            'descripcion' => $descripcion !== '' ? $descripcion : null,
            'tema' => $tema !== '' ? $tema : 'General',
        ], [
            'titulo' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'tema' => ['required', 'string', 'max:120'],
        ], [
            'titulo.required' => 'El título de la guía es obligatorio.',
            'titulo.max' => 'El título no puede superar los 255 caracteres.',
            'tema.max' => 'El tema no puede superar los 120 caracteres.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $temaNormalizado = $tema !== '' ? $tema : 'General';

        if ($esIndividual) {
            if ($estudianteIds === []) {
                throw ValidationException::withMessages([
                    'estudiante_ids' => 'Debes seleccionar al menos un estudiante para una guía individual.',
                ]);
            }

            $estudiantesValidos = $grupo->estudiantes()
                ->whereIn('estudiantes.id', $estudianteIds)
                ->pluck('estudiantes.id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

            if (count($estudiantesValidos) !== count($estudianteIds)) {
                throw ValidationException::withMessages([
                    'estudiante_ids' => 'Todos los estudiantes seleccionados deben pertenecer a la materia elegida.',
                ]);
            }
        } else {
            $estudianteIds = [];
        }

        $enlacesLimpios = $this->normalizarYValidarEnlaces($datos);

        $envioAtUtc = $this->parsearFechaHoraUtc(
            $datos['envio_at'] ?? null,
            'envio_at',
            'La fecha y hora de envío no tienen un formato válido.'
        ) ?? now('UTC');

        $programarPublicacion = (bool) ($datos['programar_publicacion'] ?? false);
        $programadaAtUtc = $this->parsearFechaHoraUtc(
            $datos['programada_at'] ?? null,
            'programada_at',
            'La fecha y hora de publicación programada no tienen un formato válido.'
        );

        if ($publicar && $programarPublicacion) {
            if ($programadaAtUtc === null) {
                throw ValidationException::withMessages([
                    'programada_at' => 'Debes indicar la fecha y hora de publicación programada.',
                ]);
            }

            if ($programadaAtUtc->lessThanOrEqualTo(now('UTC'))) {
                throw ValidationException::withMessages([
                    'programada_at' => 'La fecha y hora de publicación programada debe ser posterior al momento actual.',
                ]);
            }
        }

        $nuevaRutaArchivo = null;
        $archivoNombre = null;
        $archivoExtension = null;
        $archivoTamano = null;
        $rutaArchivoFinal = null;

        if ($archivo !== null) {
            $this->validarArchivo($archivo);

            $nuevaRutaArchivo = $archivo->store(self::CARPETA_ARCHIVOS, 'public');
            $rutaArchivoFinal = $nuevaRutaArchivo;
            $archivoNombre = $archivo->getClientOriginalName();
            $archivoExtension = mb_strtolower($archivo->getClientOriginalExtension(), 'UTF-8');
            $archivoTamano = $archivo->getSize() ?: null;
        } elseif ($guia !== null && $guia->tieneArchivo() && ! $eliminarArchivo) {
            $rutaArchivoFinal = $guia->archivo;
            $archivoNombre = $guia->archivo_nombre;
            $archivoExtension = $guia->archivo_extension;
            $archivoTamano = $guia->archivo_tamano;
        }

        $tieneArchivoFinal = is_string($rutaArchivoFinal) && $rutaArchivoFinal !== '';
        $tieneEnlacesFinal = $enlacesLimpios !== [];

        if (! $tieneArchivoFinal && ! $tieneEnlacesFinal) {
            if ($nuevaRutaArchivo !== null) {
                $this->eliminarArchivoDeDisco($nuevaRutaArchivo);
            }

            throw ValidationException::withMessages([
                'material' => 'Debes adjuntar un archivo válido o ingresar al menos un enlace externo.',
            ]);
        }

        $tipoRecurso = match (true) {
            $tieneArchivoFinal && $tieneEnlacesFinal => GuiaEstudio::TIPO_MIXTO,
            $tieneArchivoFinal => GuiaEstudio::TIPO_ARCHIVO,
            default => GuiaEstudio::TIPO_ENLACE,
        };

        $rutaAnteriorParaEliminar = null;

        try {
            $registro = DB::transaction(function () use (
                $guia,
                $docente,
                $grupo,
                $titulo,
                $descripcion,
                $temaNormalizado,
                $tipoRecurso,
                $rutaArchivoFinal,
                $archivoNombre,
                $archivoExtension,
                $archivoTamano,
                $enlacesLimpios,
                $esIndividual,
                $estudianteIds,
                $envioAtUtc,
                $publicar,
                $programarPublicacion,
                $programadaAtUtc,
                $nuevaRutaArchivo,
                $eliminarArchivo,
                &$rutaAnteriorParaEliminar
            ): GuiaEstudio {
                if ($publicar && $programarPublicacion) {
                    $estadoFinal = GuiaEstudio::ESTADO_BORRADOR;
                    $publicacionProgramadaFinal = true;
                    $programadaAtFinal = $programadaAtUtc;
                    $publicadaAtFinal = null;
                } elseif ($publicar) {
                    $estadoFinal = GuiaEstudio::ESTADO_PUBLICADA;
                    $publicacionProgramadaFinal = false;
                    $programadaAtFinal = null;
                    $publicadaAtFinal = now();
                } else {
                    $estadoFinal = GuiaEstudio::ESTADO_BORRADOR;
                    $publicacionProgramadaFinal = false;
                    $programadaAtFinal = $programadaAtUtc;
                    $publicadaAtFinal = null;
                }

                $atributos = [
                    'grupo_id' => $grupo->id,
                    'docente_id' => $docente->id,
                    'titulo' => $titulo,
                    'descripcion' => $descripcion !== '' ? $descripcion : null,
                    'tema' => $temaNormalizado,
                    'tipo_recurso' => $tipoRecurso,
                    'archivo' => $rutaArchivoFinal,
                    'archivo_nombre' => $archivoNombre,
                    'archivo_extension' => $archivoExtension,
                    'archivo_tamano' => $archivoTamano,
                    'url_externa' => $enlacesLimpios[0] ?? null,
                    'enlaces' => $enlacesLimpios !== [] ? $enlacesLimpios : null,
                    'estado' => $estadoFinal,
                    'estado_anterior' => null,
                    'es_individual' => $esIndividual,
                    'envio_at' => $envioAtUtc,
                    'publicacion_programada' => $publicacionProgramadaFinal,
                    'programada_at' => $programadaAtFinal,
                    'publicada_at' => $publicadaAtFinal,
                    'archivada_at' => null,
                ];

                if ($guia !== null) {
                    $registro = GuiaEstudio::query()
                        ->with('grupo')
                        ->whereKey($guia->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $this->autorizarPropiedad($registro, $docente);

                    if ($registro->estado !== GuiaEstudio::ESTADO_BORRADOR) {
                        throw ValidationException::withMessages([
                            'guia' => 'Solo se pueden editar guías en estado borrador.',
                        ]);
                    }

                    $teniaArchivoAnterior = $registro->archivo;

                    if (
                        $teniaArchivoAnterior !== null
                        && ($nuevaRutaArchivo !== null || $eliminarArchivo)
                        && $teniaArchivoAnterior !== $rutaArchivoFinal
                    ) {
                        $rutaAnteriorParaEliminar = $teniaArchivoAnterior;
                    }

                    $registro->update($atributos);
                } else {
                    $registro = GuiaEstudio::create($atributos);
                }

                $registro->estudiantes()->sync($esIndividual ? $estudianteIds : []);

                return $registro;
            });
        } catch (\Throwable $e) {
            if ($nuevaRutaArchivo !== null) {
                $this->eliminarArchivoDeDisco($nuevaRutaArchivo);
            }

            throw $e;
        }

        if ($rutaAnteriorParaEliminar !== null) {
            $this->eliminarArchivoDeDisco($rutaAnteriorParaEliminar);
        }

        return $registro->fresh(['grupo.materia', 'estudiantes.user']);
    }

    public function archivar(GuiaEstudio $guia, Docente $docente): GuiaEstudio
    {
        $guia->loadMissing('grupo');
        $this->autorizarPropiedad($guia, $docente);

        return DB::transaction(function () use ($guia, $docente): GuiaEstudio {
            $registro = GuiaEstudio::query()
                ->with('grupo')
                ->whereKey($guia->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->autorizarPropiedad($registro, $docente);

            if ($registro->estaArchivada()) {
                throw ValidationException::withMessages([
                    'guia' => 'La guía ya se encuentra archivada.',
                ]);
            }

            $estadoAnterior = in_array(
                $registro->estado,
                [GuiaEstudio::ESTADO_PUBLICADA, GuiaEstudio::ESTADO_BORRADOR],
                true
            )
                ? $registro->estado
                : GuiaEstudio::ESTADO_BORRADOR;

            $registro->update([
                'estado_anterior' => $estadoAnterior,
                'estado' => GuiaEstudio::ESTADO_ARCHIVADA,
                'publicacion_programada' => false,
                'archivada_at' => now(),
            ]);

            return $registro->fresh(['grupo.materia', 'estudiantes.user']);
        });
    }

    public function restaurar(GuiaEstudio $guia, Docente $docente): GuiaEstudio
    {
        $guia->loadMissing('grupo');
        $this->autorizarPropiedad($guia, $docente);

        return DB::transaction(function () use ($guia, $docente): GuiaEstudio {
            $registro = GuiaEstudio::query()
                ->with('grupo')
                ->whereKey($guia->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->autorizarPropiedad($registro, $docente);

            if (! $registro->estaArchivada()) {
                throw ValidationException::withMessages([
                    'guia' => 'Solo se pueden restaurar guías que estén archivadas.',
                ]);
            }

            $estadoRestaurado = in_array(
                $registro->estado_anterior,
                [GuiaEstudio::ESTADO_PUBLICADA, GuiaEstudio::ESTADO_BORRADOR],
                true
            )
                ? $registro->estado_anterior
                : GuiaEstudio::ESTADO_BORRADOR;

            $registro->update([
                'estado' => $estadoRestaurado,
                'estado_anterior' => null,
                'archivada_at' => null,
                'publicada_at' => $estadoRestaurado === GuiaEstudio::ESTADO_PUBLICADA
                    ? ($registro->publicada_at ?? now())
                    : null,
            ]);

            return $registro->fresh(['grupo.materia', 'estudiantes.user']);
        });
    }

    public function publicarBorrador(GuiaEstudio $guia, Docente $docente): GuiaEstudio
    {
        $guia->loadMissing('grupo');
        $this->autorizarPropiedad($guia, $docente);

        return DB::transaction(function () use ($guia, $docente): GuiaEstudio {
            $registro = GuiaEstudio::query()
                ->with('grupo')
                ->whereKey($guia->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->autorizarPropiedad($registro, $docente);

            if (! $registro->esBorrador()) {
                throw ValidationException::withMessages([
                    'guia' => 'Solo se pueden publicar guías en estado borrador.',
                ]);
            }

            if ($registro->es_individual && ! $registro->estudiantes()->exists()) {
                throw ValidationException::withMessages([
                    'guia' => 'Una guía individual debe tener al menos un estudiante asignado antes de publicarse.',
                ]);
            }

            $registro->update([
                'estado' => GuiaEstudio::ESTADO_PUBLICADA,
                'publicacion_programada' => false,
                'publicada_at' => now(),
            ]);

            return $registro->fresh(['grupo.materia', 'estudiantes.user']);
        });
    }

    public function publicarProgramadasVencidas(?int $docenteId = null): int
    {
        $ahora = now();

        return DB::transaction(function () use ($docenteId, $ahora): int {
            $pendientes = GuiaEstudio::query()
                ->where('estado', GuiaEstudio::ESTADO_BORRADOR)
                ->where('publicacion_programada', true)
                ->whereNotNull('programada_at')
                ->where('programada_at', '<=', $ahora)
                ->when(
                    $docenteId !== null,
                    fn ($query) => $query->where('docente_id', $docenteId)
                )
                ->lockForUpdate()
                ->get();

            if ($pendientes->isEmpty()) {
                return 0;
            }

            $publicadas = 0;

            foreach ($pendientes as $guia) {
                if ($guia->es_individual && ! $guia->estudiantes()->exists()) {
                    continue;
                }

                $guia->update([
                    'estado' => GuiaEstudio::ESTADO_PUBLICADA,
                    'publicada_at' => $guia->programada_at ?? $ahora,
                    'publicacion_programada' => false,
                ]);

                $publicadas++;
            }

            return $publicadas;
        });
    }

    public function eliminar(GuiaEstudio $guia, Docente $docente): void
    {
        $guia->loadMissing('grupo');
        $this->autorizarPropiedad($guia, $docente);

        $rutaArchivo = null;

        DB::transaction(function () use ($guia, $docente, &$rutaArchivo): void {
            $registro = GuiaEstudio::query()
                ->with('grupo')
                ->whereKey($guia->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->autorizarPropiedad($registro, $docente);

            $rutaArchivo = $registro->archivo;
            $registro->delete();
        });

        $this->eliminarArchivoDeDisco($rutaArchivo);
    }

    public function purgarArchivadasExpiradas(?int $docenteId = null): int
    {
        $limite = now()->subDays(GuiaEstudio::DIAS_EXPIRACION_ARCHIVADA);

        $expiradas = GuiaEstudio::query()
            ->where('estado', GuiaEstudio::ESTADO_ARCHIVADA)
            ->whereNotNull('archivada_at')
            ->where('archivada_at', '<=', $limite)
            ->when(
                $docenteId !== null,
                fn ($query) => $query->where('docente_id', $docenteId)
            )
            ->get(['id', 'archivo']);

        if ($expiradas->isEmpty()) {
            return 0;
        }

        $ids = $expiradas->pluck('id')->all();
        $rutas = $expiradas->pluck('archivo')->filter()->all();

        $eliminadas = DB::transaction(function () use ($ids): int {
            return GuiaEstudio::query()
                ->whereIn('id', $ids)
                ->delete();
        });

        foreach ($rutas as $ruta) {
            $this->eliminarArchivoDeDisco($ruta);
        }

        return $eliminadas;
    }

    /**
     * @return array<int, string>
     */
    private function normalizarYValidarEnlaces(array $datos): array
    {
        $enlacesLimpios = [];

        if (array_key_exists('enlaces', $datos)) {
            $rawEnlaces = (array) ($datos['enlaces'] ?? []);

            foreach (array_values($rawEnlaces) as $indice => $raw) {
                $url = trim((string) $raw);

                if ($url === '') {
                    continue;
                }

                $this->validarUrlExterna($url, "enlaces.{$indice}");

                if (! in_array($url, $enlacesLimpios, true)) {
                    $enlacesLimpios[] = $url;
                }
            }

            if (count($enlacesLimpios) > self::MAX_ENLACES) {
                throw ValidationException::withMessages([
                    'enlaces' => 'Puedes agregar como máximo '.self::MAX_ENLACES.' enlaces por guía.',
                ]);
            }

            if ($enlacesLimpios === [] && isset($datos['url_externa'])) {
                $urlFallback = trim((string) $datos['url_externa']);

                if ($urlFallback !== '') {
                    $this->validarUrlExterna($urlFallback, 'url_externa');
                    $enlacesLimpios[] = $urlFallback;
                }
            }

            return $enlacesLimpios;
        }

        $urlExterna = trim((string) ($datos['url_externa'] ?? ''));

        if ($urlExterna !== '') {
            $this->validarUrlExterna($urlExterna, 'url_externa');
            $enlacesLimpios[] = $urlExterna;
        }

        return $enlacesLimpios;
    }

    private function parsearFechaHoraUtc(mixed $valor, string $campo, string $mensajeError): ?Carbon
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if ($valor instanceof CarbonInterface) {
            return Carbon::instance($valor)->utc();
        }

        if (! is_string($valor)) {
            throw ValidationException::withMessages([$campo => $mensajeError]);
        }

        $texto = trim($valor);

        if ($texto === '') {
            return null;
        }

        try {
            return Carbon::parse($texto, 'America/Bogota')->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages([$campo => $mensajeError]);
        }
    }

    private function validarArchivo(UploadedFile $archivo): void
    {
        $extensiones = implode(',', self::EXTENSIONES_PERMITIDAS);

        $validator = Validator::make(
            ['archivo' => $archivo],
            [
                'archivo' => [
                    'required',
                    'file',
                    'mimes:'.$extensiones,
                    'max:'.self::MAX_TAMANO_KB,
                ],
            ],
            [
                'archivo.mimes' => 'Formato no permitido. Usa PDF, DOC, DOCX, PPT, PPTX, XLS, XLSX o TXT.',
                'archivo.max' => 'El archivo no puede superar los 10 MB.',
            ]
        );

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $extension = mb_strtolower($archivo->getClientOriginalExtension(), 'UTF-8');

        if (! in_array($extension, self::EXTENSIONES_PERMITIDAS, true)) {
            throw ValidationException::withMessages([
                'archivo' => 'Formato no permitido. Usa PDF, DOC, DOCX, PPT, PPTX, XLS, XLSX o TXT.',
            ]);
        }
    }

    private function validarUrlExterna(string $url, string $campo = 'url_externa'): void
    {
        if ($url === '' || mb_strlen($url) > 1000) {
            throw ValidationException::withMessages([
                $campo => 'Ingresa una URL válida de hasta 1000 caracteres.',
            ]);
        }

        $esUrlValida = filter_var($url, FILTER_VALIDATE_URL) !== false;
        $esquema = mb_strtolower((string) parse_url($url, PHP_URL_SCHEME), 'UTF-8');
        $host = trim((string) parse_url($url, PHP_URL_HOST));

        if (! $esUrlValida || ! in_array($esquema, ['http', 'https'], true) || $host === '') {
            throw ValidationException::withMessages([
                $campo => 'La URL externa debe ser válida y usar el esquema http:// o https://.',
            ]);
        }
    }

    private function autorizarPropiedad(GuiaEstudio $guia, Docente $docente): void
    {
        if (
            (int) $guia->docente_id !== (int) $docente->id
            || (int) $guia->grupo?->docente_id !== (int) $docente->id
        ) {
            throw new AuthorizationException('No tienes permiso para gestionar esta guía de estudio.');
        }
    }

    private function eliminarArchivoDeDisco(?string $ruta): void
    {
        if (! is_string($ruta) || $ruta === '') {
            return;
        }

        if (! str_starts_with($ruta, self::CARPETA_ARCHIVOS.'/') || str_contains($ruta, '..')) {
            return;
        }

        Storage::disk('public')->delete($ruta);
    }
}
