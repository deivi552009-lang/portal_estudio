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
use App\Services\Ia\VisualizacionPdfIaService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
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

    public const CARPETA_IMAGENES_BORRADORES = 'ia_borradores_talleres_imagenes';

    public const MAX_IMAGENES_BORRADOR = 12;

    public const MAX_TAMANO_IMAGEN_KB = 4096;

    /**
     * @var array<string, bool>
     */
    private static array $schemaCache = [];

    private readonly TallerPdfGeneratorService $pdfGenerator;

    public function __construct(
        private readonly PonderacionService $ponderacionService,
        ?TallerPdfGeneratorService $pdfGenerator = null,
    ) {
        $this->pdfGenerator = $pdfGenerator ?? new TallerPdfGeneratorService;
    }

    public static function columnaImagenesBorradorDisponible(): bool
    {
        return self::tieneColumna('ia_borradores_talleres', 'imagenes_adjuntas');
    }

    public static function columnasIndividualesBorradorDisponibles(): bool
    {
        return self::tieneColumna('ia_borradores_talleres', 'es_individual')
            && self::tieneColumna('ia_borradores_talleres', 'estudiante_ids');
    }

    public static function columnasIndividualesDisponibles(): bool
    {
        return self::tieneColumna('actividades', 'es_individual')
            && self::tieneTabla('actividad_estudiante');
    }

    private static function tieneTabla(string $tabla): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable($tabla);
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:{$tabla}";

        if (self::$schemaCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$schemaCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable($tabla);

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$schemaCache[$clave] = true;
        }

        return $existe;
    }

    private static function tieneColumna(string $tabla, string $columna): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable($tabla) && Schema::hasColumn($tabla, $columna);
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_col:{$connection}:{$schema}:{$tabla}.{$columna}";

        if (self::$schemaCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$schemaCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable($tabla) && Schema::hasColumn($tabla, $columna);

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$schemaCache[$clave] = true;
        }

        return $existe;
    }

    public static function esRutaImagenBorradorValida(?string $ruta): bool
    {
        if (! is_string($ruta) || $ruta === '') {
            return false;
        }

        if (
            ! str_starts_with($ruta, self::CARPETA_IMAGENES_BORRADORES.'/')
            || str_contains($ruta, '..')
            || str_contains($ruta, '\\')
            || str_contains($ruta, "\0")
        ) {
            return false;
        }

        return preg_match(
            '/^'.preg_quote(self::CARPETA_IMAGENES_BORRADORES, '/').'\/(?:tmp\/[a-zA-Z0-9._-]+|borrador-\d+\/[a-zA-Z0-9._-]+)$/',
            $ruta
        ) === 1;
    }

    public static function esRutaImagenTemporalDeDocente(?string $ruta, int $docenteId): bool
    {
        if ($docenteId <= 0 || ! self::esRutaImagenBorradorValida($ruta)) {
            return false;
        }

        return str_starts_with((string) $ruta, self::CARPETA_IMAGENES_BORRADORES."/tmp/docente-{$docenteId}-");
    }

    public static function esRutaImagenDeBorrador(?string $ruta, int $borradorId): bool
    {
        if ($borradorId <= 0 || ! self::esRutaImagenBorradorValida($ruta)) {
            return false;
        }

        return str_starts_with((string) $ruta, self::CARPETA_IMAGENES_BORRADORES."/borrador-{$borradorId}/");
    }

    /**
     * Valida y guarda temporalmente una imagen subida por el docente para un borrador IA de taller.
     *
     * @return array{ruta: string, nombre: string, titulo: string, mime: string, preview_data_uri: string}
     */
    public function guardarImagenTemporalDocente(Docente $docente, UploadedFile $archivo): array
    {
        $gdDisponible = extension_loaded('gd');
        $mimesPermitidos = $gdDisponible ? 'jpg,jpeg,png' : 'jpg,jpeg';
        $mensajeFormato = $gdDisponible
            ? 'Formato de imagen no permitido. Usa JPG, JPEG o PNG.'
            : 'Formato de imagen no compatible con el generador PDF de este servidor. Usa una imagen JPG o JPEG.';

        $validator = Validator::make(
            ['imagen' => $archivo],
            [
                'imagen' => [
                    'required',
                    'file',
                    'image',
                    'mimes:'.$mimesPermitidos,
                    'max:'.self::MAX_TAMANO_IMAGEN_KB,
                ],
            ],
            [
                'imagen.required' => 'Selecciona una imagen válida.',
                'imagen.file' => 'El archivo seleccionado no es válido.',
                'imagen.image' => 'El archivo debe ser una imagen válida.',
                'imagen.mimes' => $mensajeFormato,
                'imagen.max' => 'La imagen no puede superar los 4 MB.',
            ]
        );

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $rutaReal = $archivo->getRealPath();

        if (! is_string($rutaReal) || $rutaReal === '' || ! is_file($rutaReal)) {
            throw ValidationException::withMessages([
                'imagen' => 'No se pudo leer la imagen subida. Inténtalo de nuevo.',
            ]);
        }

        $bytes = @file_get_contents($rutaReal);

        if (! is_string($bytes) || $bytes === '') {
            throw ValidationException::withMessages([
                'imagen' => 'La imagen seleccionada está vacía o dañada.',
            ]);
        }

        $infoImagen = @getimagesizefromstring($bytes);

        if (! is_array($infoImagen) || ! isset($infoImagen[2])) {
            throw ValidationException::withMessages([
                'imagen' => 'El archivo no corresponde a una imagen válida.',
            ]);
        }

        [$extFinal, $mimeFinal] = match ($infoImagen[2]) {
            IMAGETYPE_JPEG => ['jpg', 'image/jpeg'],
            IMAGETYPE_PNG => $gdDisponible ? ['png', 'image/png'] : [null, null],
            default => [null, null],
        };

        if ($extFinal === null || $mimeFinal === null) {
            throw ValidationException::withMessages([
                'imagen' => $mensajeFormato,
            ]);
        }

        $token = Str::lower(Str::random(16));
        $rutaTmp = self::CARPETA_IMAGENES_BORRADORES."/tmp/docente-{$docente->id}-{$token}.{$extFinal}";

        Storage::disk('local')->put($rutaTmp, $bytes);

        $nombreOriginal = trim((string) $archivo->getClientOriginalName());
        $nombreLimpio = $nombreOriginal !== ''
            ? mb_substr($nombreOriginal, 0, 180, 'UTF-8')
            : "imagen.{$extFinal}";

        return [
            'ruta' => $rutaTmp,
            'nombre' => $nombreLimpio,
            'titulo' => '',
            'mime' => $mimeFinal,
            'preview_data_uri' => "data:{$mimeFinal};base64,".base64_encode($bytes),
        ];
    }

    public function eliminarImagenTemporalDeDocente(?string $ruta, int $docenteId): void
    {
        if (! self::esRutaImagenTemporalDeDocente($ruta, $docenteId)) {
            return;
        }

        Storage::disk('local')->delete((string) $ruta);
    }

    public function eliminarImagenesDeBorrador(IaBorradorTaller $borrador): void
    {
        if (self::columnaImagenesBorradorDisponible()) {
            foreach ($borrador->imagenesAdjuntasLista() as $img) {
                if (self::esRutaImagenDeBorrador($img['ruta'], (int) $borrador->id)) {
                    Storage::disk('local')->delete($img['ruta']);
                }
            }
        }

        $directorio = self::CARPETA_IMAGENES_BORRADORES.'/borrador-'.(int) $borrador->id;

        if (Storage::disk('local')->exists($directorio)) {
            Storage::disk('local')->deleteDirectory($directorio);
        }
    }

    /**
     * Convierte `contenido_documento` + `imagenes_adjuntas` de un borrador IA al formato visual del editor,
     * ocultando bloques cercados `visual-ia` bajo claves `img1`, `img2`...
     *
     * @param  array<int, array<string, mixed>>  $imagenesAdjuntas
     * @return array{
     *     contenido_editor: string,
     *     imagenes: array<int, array<string, mixed>>,
     *     siguiente_numero: int
     * }
     */
    public function prepararContenidoBorradorParaEditor(string $contenidoDocumento, array $imagenesAdjuntas = []): array
    {
        $normalizado = str_replace(["\r\n", "\r"], "\n", $contenidoDocumento);

        $imagenesArchivo = [];
        $clavesUsadas = [];
        $maxNumero = 0;

        foreach ($imagenesAdjuntas as $item) {
            if (! is_array($item)) {
                continue;
            }

            $clave = mb_strtolower(trim((string) ($item['clave'] ?? '')), 'UTF-8');
            $ruta = trim((string) ($item['ruta'] ?? ''));

            if (
                preg_match('/^img(\d+)$/', $clave, $coincidencia) !== 1
                || isset($clavesUsadas[$clave])
                || ! self::esRutaImagenBorradorValida($ruta)
                || ! Storage::disk('local')->exists($ruta)
            ) {
                continue;
            }

            $bytes = Storage::disk('local')->get($ruta);

            if (! is_string($bytes) || $bytes === '') {
                continue;
            }

            $infoImagen = @getimagesizefromstring($bytes);
            $mime = match ($infoImagen[2] ?? null) {
                IMAGETYPE_JPEG => 'image/jpeg',
                IMAGETYPE_PNG => 'image/png',
                default => null,
            };

            if ($mime === null) {
                continue;
            }

            $numero = (int) $coincidencia[1];
            $maxNumero = max($maxNumero, $numero);
            $clavesUsadas[$clave] = true;

            $nombre = trim((string) ($item['nombre'] ?? ''));
            $titulo = trim((string) ($item['titulo'] ?? ''));

            $imagenesArchivo[] = [
                'clave' => $clave,
                'origen' => 'archivo',
                'titulo' => $titulo,
                'ruta' => $ruta,
                'nombre' => $nombre !== '' ? $nombre : basename($ruta),
                'mime' => $mime,
                'preview_data_uri' => "data:{$mime};base64,".base64_encode($bytes),
            ];
        }

        $siguienteParaVisual = 1;
        $reservarClaveVisual = static function () use (&$siguienteParaVisual, &$clavesUsadas, &$maxNumero): string {
            while (isset($clavesUsadas['img'.$siguienteParaVisual])) {
                $siguienteParaVisual++;
            }

            $clave = 'img'.$siguienteParaVisual;
            $clavesUsadas[$clave] = true;
            $maxNumero = max($maxNumero, $siguienteParaVisual);
            $siguienteParaVisual++;

            return $clave;
        };

        $visualService = app(VisualizacionPdfIaService::class);
        $lineas = explode("\n", $normalizado);
        $lineasSalida = [];
        $imagenesVisuales = [];
        $enBloqueVisual = false;
        $bufferVisual = [];

        foreach ($lineas as $lineaRaw) {
            $lineaTrim = trim($lineaRaw);

            if (! $enBloqueVisual) {
                if (preg_match('/^```visual-ia\s*$/i', $lineaTrim) === 1) {
                    $enBloqueVisual = true;
                    $bufferVisual = [];

                    continue;
                }

                $lineasSalida[] = $lineaRaw;

                continue;
            }

            if ($lineaTrim === '```') {
                $jsonCrudo = trim(implode("\n", $bufferVisual));
                $enBloqueVisual = false;
                $bufferVisual = [];

                if ($jsonCrudo === '') {
                    continue;
                }

                $clave = $reservarClaveVisual();
                $decodificado = json_decode($jsonCrudo, true);
                $visual = is_array($decodificado) ? $visualService->generar($decodificado) : null;

                $titulo = is_array($visual) && ! empty($visual['titulo'])
                    ? trim((string) $visual['titulo'])
                    : (is_array($decodificado) && ! empty($decodificado['titulo'])
                        ? trim((string) $decodificado['titulo'])
                        : "Visual IA ({$clave})");

                $imagenesVisuales[] = [
                    'clave' => $clave,
                    'origen' => 'visual_ia',
                    'titulo' => mb_substr($titulo, 0, 160, 'UTF-8'),
                    'bloque_visual' => "```visual-ia\n{$jsonCrudo}\n```",
                    'preview_data_uri' => is_array($visual) ? ($visual['data_uri'] ?? null) : null,
                ];

                $lineasSalida[] = "[[IMAGEN:{$clave}]]";

                continue;
            }

            $bufferVisual[] = $lineaRaw;
        }

        if ($enBloqueVisual && $bufferVisual !== []) {
            $jsonCrudo = trim(implode("\n", $bufferVisual));

            if ($jsonCrudo !== '') {
                $clave = $reservarClaveVisual();
                $decodificado = json_decode($jsonCrudo, true);
                $visual = is_array($decodificado) ? $visualService->generar($decodificado) : null;
                $titulo = is_array($visual) && ! empty($visual['titulo'])
                    ? trim((string) $visual['titulo'])
                    : (is_array($decodificado) && ! empty($decodificado['titulo'])
                        ? trim((string) $decodificado['titulo'])
                        : "Visual IA ({$clave})");

                $imagenesVisuales[] = [
                    'clave' => $clave,
                    'origen' => 'visual_ia',
                    'titulo' => mb_substr($titulo, 0, 160, 'UTF-8'),
                    'bloque_visual' => "```visual-ia\n{$jsonCrudo}\n```",
                    'preview_data_uri' => is_array($visual) ? ($visual['data_uri'] ?? null) : null,
                ];

                $lineasSalida[] = "[[IMAGEN:{$clave}]]";
            }
        }

        $todasImagenes = array_merge($imagenesVisuales, $imagenesArchivo);
        usort($todasImagenes, static function (array $a, array $b): int {
            $numA = preg_match('/^img(\d+)$/', (string) ($a['clave'] ?? ''), $ma) === 1 ? (int) $ma[1] : PHP_INT_MAX;
            $numB = preg_match('/^img(\d+)$/', (string) ($b['clave'] ?? ''), $mb) === 1 ? (int) $mb[1] : PHP_INT_MAX;

            return $numA <=> $numB;
        });

        $contenidoEditor = trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lineasSalida)));

        return [
            'contenido_editor' => $contenidoEditor,
            'imagenes' => array_values($todasImagenes),
            'siguiente_numero' => $maxNumero > 0 ? $maxNumero + 1 : 1,
        ];
    }

    /**
     * Compila el contenido del editor visual restaurando bloques `visual-ia` y conservando `[[IMAGEN:imgN]]`
     * para imágenes cargadas por el docente.
     *
     * @param  array<int, array<string, mixed>>  $imagenesEditor
     * @return array{
     *     contenido_documento: string,
     *     imagenes_archivo: array<int, array{clave: string, ruta: string, nombre: string, titulo: string, mime: string}>
     * }
     */
    public function compilarContenidoBorradorDesdeEditor(string $contenidoEditor, array $imagenesEditor): array
    {
        $normalizado = str_replace(["\r\n", "\r"], "\n", $contenidoEditor);
        $mapaImagenes = [];
        $imagenesArchivo = [];

        foreach ($imagenesEditor as $item) {
            if (! is_array($item)) {
                continue;
            }

            $clave = mb_strtolower(trim((string) ($item['clave'] ?? '')), 'UTF-8');
            $origen = (string) ($item['origen'] ?? '');

            if (preg_match('/^img\d+$/', $clave) !== 1 || isset($mapaImagenes[$clave])) {
                continue;
            }

            if ($origen === 'visual_ia') {
                $bloqueVisual = trim((string) ($item['bloque_visual'] ?? ''));

                if ($bloqueVisual === '') {
                    continue;
                }

                $mapaImagenes[$clave] = [
                    'clave' => $clave,
                    'origen' => 'visual_ia',
                    'bloque_visual' => $bloqueVisual,
                ];
            } elseif ($origen === 'archivo') {
                $ruta = trim((string) ($item['ruta'] ?? ''));

                if (! self::esRutaImagenBorradorValida($ruta)) {
                    continue;
                }

                $nombre = trim((string) ($item['nombre'] ?? ''));
                $titulo = trim((string) ($item['titulo'] ?? ''));
                $mimeRaw = mb_strtolower(trim((string) ($item['mime'] ?? '')), 'UTF-8');
                $mime = in_array($mimeRaw, ['image/jpeg', 'image/png'], true)
                    ? $mimeRaw
                    : (str_ends_with(mb_strtolower($ruta, 'UTF-8'), '.png') ? 'image/png' : 'image/jpeg');

                $metaArchivo = [
                    'clave' => $clave,
                    'ruta' => $ruta,
                    'nombre' => $nombre !== '' ? mb_substr($nombre, 0, 180, 'UTF-8') : basename($ruta),
                    'titulo' => mb_substr($titulo, 0, 160, 'UTF-8'),
                    'mime' => $mime,
                ];

                $mapaImagenes[$clave] = array_merge($metaArchivo, ['origen' => 'archivo']);
                $imagenesArchivo[] = $metaArchivo;
            }
        }

        if ($mapaImagenes === []) {
            return [
                'contenido_documento' => trim((string) preg_replace("/\n{3,}/", "\n\n", $normalizado)),
                'imagenes_archivo' => [],
            ];
        }

        $claves = array_keys($mapaImagenes);
        usort($claves, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $clavesPatron = implode('|', array_map(static fn (string $c): string => preg_quote($c, '/'), $claves));

        $patron = '/(https?:\/\/\S+)|\[\[\s*IMAGEN\s*:\s*('.$clavesPatron.')\s*\]\]|\(\s*[x×✕]?\s*('.$clavesPatron.')\s*\)|\[\s*('.$clavesPatron.')\s*\]|(?<![\p{L}\p{N}_\/.-])('.$clavesPatron.')(?![\p{L}\p{N}_\/.-])/iu';

        $compilado = preg_replace_callback($patron, static function (array $m) use ($mapaImagenes): string {
            if (($m[1] ?? '') !== '') {
                return $m[0];
            }

            $claveDetectada = mb_strtolower(
                (string) ($m[2] ?: ($m[3] ?: ($m[4] ?: ($m[5] ?? '')))),
                'UTF-8'
            );

            $info = $mapaImagenes[$claveDetectada] ?? null;

            if ($info === null) {
                return $m[0];
            }

            if ($info['origen'] === 'visual_ia') {
                return "\n\n".$info['bloque_visual']."\n\n";
            }

            return "\n\n[[IMAGEN:{$claveDetectada}]]\n\n";
        }, $normalizado);

        $resultado = is_string($compilado) ? $compilado : $normalizado;
        $resultado = (string) preg_replace("/[ \t]+\n/", "\n", $resultado);
        $resultado = (string) preg_replace("/\n{3,}/", "\n\n", $resultado);
        $resultado = (string) preg_replace("/(\[\[IMAGEN:img\d+\]\]|```)\n\n[ \t]+/u", "$1\n\n", $resultado);

        return [
            'contenido_documento' => trim($resultado),
            'imagenes_archivo' => array_values($imagenesArchivo),
        ];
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

        if (! $grupo->esEditable()) {
            throw ValidationException::withMessages([
                'periodo' => 'El período está cerrado en modo solo lectura. No se pueden crear actividades.',
            ]);
        }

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
        $esIndividual = (bool) ($datos['es_individual'] ?? false);
        $estudianteIds = $this->normalizarYValidarDestinatariosIndividuales(
            $grupo,
            $esIndividual,
            (array) ($datos['estudiante_ids'] ?? [])
        );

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
                $esIndividual,
                $estudianteIds,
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

                $atributosActividad = [
                    'tipo' => $tipoInfo['tipo_final_actividad'],
                    'titulo' => $titulo,
                    'descripcion' => $descripcion,
                    'fecha_limite' => $fechaLimite,
                    'hora_limite' => $horaLimite,
                    'archivo' => $rutaArchivoGuardado,
                ];

                $individualesDisponibles = self::columnasIndividualesDisponibles();

                if ($individualesDisponibles) {
                    $atributosActividad['es_individual'] = $esIndividual;
                }

                $actividad = $grupoActual->actividades()->create($atributosActividad);

                if ($individualesDisponibles) {
                    $actividad->estudiantes()->sync($esIndividual ? $estudianteIds : []);
                }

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

        if (! $grupoOrigen->esEditable() || ! $grupoDestino->esEditable()) {
            throw ValidationException::withMessages([
                'periodo' => 'El período está cerrado en modo solo lectura. No se pueden editar actividades.',
            ]);
        }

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

                $cambioDeGrupo = (int) $actividadActual->grupo_id !== (int) $grupoActual->id;
                $atributosActividad = [
                    'grupo_id' => $grupoActual->id,
                    'tipo' => $tipoInfo['tipo_final_actividad'],
                    'titulo' => $titulo,
                    'descripcion' => $descripcion,
                    'fecha_limite' => $fechaLimite,
                    'hora_limite' => $horaLimite,
                    'archivo' => $rutaFinal,
                ];

                if (
                    $cambioDeGrupo
                    && self::columnasIndividualesDisponibles()
                    && (bool) $actividadActual->es_individual
                ) {
                    $atributosActividad['es_individual'] = false;
                }

                $actividadActual->update($atributosActividad);

                if (
                    $cambioDeGrupo
                    && self::columnasIndividualesDisponibles()
                    && isset($atributosActividad['es_individual'])
                ) {
                    $actividadActual->estudiantes()->detach();
                }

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
            && ! RecursoReutilizacionService::archivoActividadCompartido($rutaArchivoAnterior)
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
        $rutasImagenesMovidasNuevas = [];
        $rutasTemporalesConsumidas = [];
        $rutasImagenesHuerfanas = [];

        try {
            $borradorActualizado = DB::transaction(function () use (
                $docente,
                $borrador,
                $datos,
                &$archivoPdfAnterior,
                &$rutaPdfNueva,
                &$rutasImagenesMovidasNuevas,
                &$rutasTemporalesConsumidas,
                &$rutasImagenesHuerfanas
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

                $tipoSolicitado = array_key_exists('tipo', $datos)
                    ? $datos['tipo']
                    : $borradorActual->tipo;
                $tipoPersonalizado = array_key_exists('tipo_personalizado', $datos)
                    ? $datos['tipo_personalizado']
                    : $borradorActual->tipo_personalizado;
                $tipoInfo = $this->validarYNormalizarTipo(
                    $tipoSolicitado,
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

                $esIndividual = array_key_exists('es_individual', $datos)
                    ? (bool) $datos['es_individual']
                    : (bool) ($borradorActual->es_individual ?? false);
                $estudianteIdsRaw = array_key_exists('estudiante_ids', $datos)
                    ? (array) ($datos['estudiante_ids'] ?? [])
                    : $borradorActual->estudianteIdsLista();
                $estudianteIdsValidados = $this->normalizarYValidarDestinatariosIndividuales(
                    $borradorActual->grupo,
                    $esIndividual,
                    $estudianteIdsRaw
                );

                $columnaImagenesDisponible = self::columnaImagenesBorradorDisponible();
                $imagenesEnviadas = $columnaImagenesDisponible && array_key_exists('imagenes_adjuntas', $datos);
                $imagenesConsolidadas = $columnaImagenesDisponible
                    ? $borradorActual->imagenesAdjuntasLista()
                    : [];

                if ($imagenesEnviadas) {
                    $imagenesAnteriores = $borradorActual->imagenesAdjuntasLista();
                    $imagenesValidadas = $this->normalizarYValidarImagenesBorrador(
                        (array) ($datos['imagenes_adjuntas'] ?? []),
                        $docente,
                        $borradorActual,
                        $imagenesAnteriores
                    );

                    $imagenesConsolidadas = $this->consolidarImagenesParaBorrador(
                        (int) $borradorActual->id,
                        $docente,
                        $imagenesValidadas,
                        $imagenesAnteriores,
                        $rutasImagenesMovidasNuevas,
                        $rutasTemporalesConsumidas,
                        $rutasImagenesHuerfanas
                    );
                }

                $archivoPdfAnterior = $borradorActual->archivo_pdf;

                $atributosActualizar = [
                    'tipo' => $tipoInfo['categoria'],
                    'tipo_personalizado' => $tipoInfo['tipo_personalizado'],
                    'titulo' => $titulo,
                    'descripcion' => $descripcion,
                    'contenido_documento' => $contenidoDocumento,
                    'porcentaje' => $porcentaje,
                    'fecha_limite' => $fechaLimite,
                    'hora_limite' => $horaLimite,
                ];

                if ($imagenesEnviadas) {
                    $atributosActualizar['imagenes_adjuntas'] = $imagenesConsolidadas !== [] ? $imagenesConsolidadas : null;
                }

                if (self::columnasIndividualesBorradorDisponibles()) {
                    $atributosActualizar['es_individual'] = $esIndividual;
                    $atributosActualizar['estudiante_ids'] = $esIndividual ? $estudianteIdsValidados : null;
                }

                $borradorActual->fill($atributosActualizar);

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

            foreach ($rutasImagenesMovidasNuevas as $rutaNueva) {
                $this->eliminarImagenBorradorDeDisco($rutaNueva);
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

        foreach (array_values(array_unique(array_merge($rutasTemporalesConsumidas, $rutasImagenesHuerfanas))) as $rutaLimpiar) {
            $this->eliminarImagenBorradorDeDisco($rutaLimpiar);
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
        $borrador->loadMissing('grupo');
        if ($borrador->grupo !== null && ! $borrador->grupo->esEditable()) {
            throw ValidationException::withMessages([
                'periodo' => 'El período está cerrado en modo solo lectura. No se pueden publicar actividades.',
            ]);
        }

        $rutaPdfPublica = null;
        $rutaPdfPrivadoNuevo = null;
        $archivoPdfAnterior = null;
        $grupoPublicado = null;
        $categoriaPublicada = null;
        $rutasImagenesMovidasNuevas = [];
        $rutasTemporalesConsumidas = [];
        $rutasImagenesHuerfanas = [];

        try {
            $resultado = DB::transaction(function () use (
                $docente,
                $borrador,
                $ajustes,
                &$rutaPdfPublica,
                &$rutaPdfPrivadoNuevo,
                &$archivoPdfAnterior,
                &$grupoPublicado,
                &$categoriaPublicada,
                &$rutasImagenesMovidasNuevas,
                &$rutasTemporalesConsumidas,
                &$rutasImagenesHuerfanas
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

                $esIndividual = array_key_exists('es_individual', $ajustes)
                    ? (bool) $ajustes['es_individual']
                    : (bool) ($borradorActual->es_individual ?? false);
                $estudianteIdsRaw = array_key_exists('estudiante_ids', $ajustes)
                    ? (array) ($ajustes['estudiante_ids'] ?? [])
                    : $borradorActual->estudianteIdsLista();
                $estudianteIdsValidados = $this->normalizarYValidarDestinatariosIndividuales(
                    $borradorActual->grupo,
                    $esIndividual,
                    $estudianteIdsRaw
                );

                $columnaImagenesDisponible = self::columnaImagenesBorradorDisponible();
                $imagenesAnteriores = $columnaImagenesDisponible ? $borradorActual->imagenesAdjuntasLista() : [];
                $imagenesEnviadas = $columnaImagenesDisponible && array_key_exists('imagenes_adjuntas', $ajustes);
                $imagenesConsolidadas = $imagenesAnteriores;

                if ($imagenesEnviadas) {
                    $imagenesValidadas = $this->normalizarYValidarImagenesBorrador(
                        (array) ($ajustes['imagenes_adjuntas'] ?? []),
                        $docente,
                        $borradorActual,
                        $imagenesAnteriores
                    );

                    $imagenesConsolidadas = $this->consolidarImagenesParaBorrador(
                        (int) $borradorActual->id,
                        $docente,
                        $imagenesValidadas,
                        $imagenesAnteriores,
                        $rutasImagenesMovidasNuevas,
                        $rutasTemporalesConsumidas,
                        $rutasImagenesHuerfanas
                    );
                }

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
                    || $porcentajeNuevo !== $porcentajePrevio
                    || ($imagenesEnviadas && $imagenesConsolidadas !== $imagenesAnteriores);

                $borradorParaPdf = clone $borradorActual;
                $atributosParaPdf = [
                    'tipo' => $tipoInfo['categoria'],
                    'tipo_personalizado' => $tipoInfo['tipo_personalizado'],
                    'titulo' => $tituloValidado,
                    'descripcion' => (string) ($descripcionValidada ?? ''),
                    'contenido_documento' => $contenidoValidado,
                    'porcentaje' => $porcentajeNuevo,
                    'fecha_limite' => $fechaLimiteValidada,
                    'hora_limite' => $horaLimiteValidada,
                ];

                if ($columnaImagenesDisponible) {
                    $atributosParaPdf['imagenes_adjuntas'] = $imagenesConsolidadas !== [] ? $imagenesConsolidadas : null;
                }

                $borradorParaPdf->fill($atributosParaPdf);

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
                        'es_individual' => $esIndividual,
                        'estudiante_ids' => $estudianteIdsValidados,
                    ],
                    archivo: null,
                    rutaArchivoPublico: $rutaPdfPublica,
                );

                $porcentajeAplicado = $actividad->evaluacion?->porcentaje !== null
                    ? (float) $actividad->evaluacion->porcentaje
                    : 0.0;

                $atributosFinalesBorrador = [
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
                ];

                if ($columnaImagenesDisponible) {
                    $atributosFinalesBorrador['imagenes_adjuntas'] = $imagenesConsolidadas !== [] ? $imagenesConsolidadas : null;
                }

                if (self::columnasIndividualesBorradorDisponibles()) {
                    $atributosFinalesBorrador['es_individual'] = $esIndividual;
                    $atributosFinalesBorrador['estudiante_ids'] = $esIndividual ? $estudianteIdsValidados : null;
                }

                $borradorActual->update($atributosFinalesBorrador);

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

            foreach ($rutasImagenesMovidasNuevas as $rutaNueva) {
                $this->eliminarImagenBorradorDeDisco($rutaNueva);
            }

            throw $e;
        }

        foreach (array_values(array_unique(array_merge($rutasTemporalesConsumidas, $rutasImagenesHuerfanas))) as $rutaLimpiar) {
            $this->eliminarImagenBorradorDeDisco($rutaLimpiar);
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
        $this->eliminarImagenesDeBorrador($borradorDescartado);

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

    /**
     * @param  array<int, mixed>  $estudianteIdsRaw
     * @return array<int, int>
     */
    private function normalizarYValidarDestinatariosIndividuales(
        Grupo $grupo,
        bool $esIndividual,
        array $estudianteIdsRaw
    ): array {
        if (! $esIndividual) {
            return [];
        }

        $estudianteIds = array_values(array_unique(array_filter(
            array_map('intval', $estudianteIdsRaw),
            static fn (int $id): bool => $id > 0
        )));

        if ($estudianteIds === []) {
            throw ValidationException::withMessages([
                'estudiante_ids' => 'Debes seleccionar al menos un estudiante cuando la actividad es individual.',
            ]);
        }

        $validos = $grupo->estudiantes()
            ->whereIn('estudiantes.id', $estudianteIds)
            ->pluck('estudiantes.id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if (count($validos) !== count($estudianteIds)) {
            throw ValidationException::withMessages([
                'estudiante_ids' => 'Todos los estudiantes seleccionados deben pertenecer al grupo de la actividad.',
            ]);
        }

        return $estudianteIds;
    }

    /**
     * @param  array<int, mixed>  $imagenesRaw
     * @param  array<int, array<string, mixed>>  $imagenesAnteriores
     * @return array<int, array{clave: string, ruta: string, nombre: string, titulo: string, mime: string}>
     */
    private function normalizarYValidarImagenesBorrador(
        array $imagenesRaw,
        Docente $docente,
        IaBorradorTaller $borrador,
        array $imagenesAnteriores
    ): array {
        if (count($imagenesRaw) > self::MAX_IMAGENES_BORRADOR) {
            throw ValidationException::withMessages([
                'imagenes_adjuntas' => 'Puedes adjuntar como máximo '.self::MAX_IMAGENES_BORRADOR.' imágenes por taller.',
            ]);
        }

        $rutasExistentes = [];

        foreach ($imagenesAnteriores as $anterior) {
            $rutaAnterior = trim((string) ($anterior['ruta'] ?? ''));

            if (self::esRutaImagenDeBorrador($rutaAnterior, (int) $borrador->id)) {
                $rutasExistentes[$rutaAnterior] = true;
            }
        }

        $validadas = [];
        $clavesVistas = [];

        foreach ($imagenesRaw as $item) {
            if (! is_array($item)) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => 'Una de las imágenes adjuntas tiene un formato inválido.',
                ]);
            }

            $clave = mb_strtolower(trim((string) ($item['clave'] ?? '')), 'UTF-8');
            $ruta = trim((string) ($item['ruta'] ?? ''));

            if (preg_match('/^img\d+$/', $clave) !== 1 || isset($clavesVistas[$clave])) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => 'Una de las imágenes adjuntas tiene un identificador inválido o duplicado.',
                ]);
            }

            $esTemporalPropia = self::esRutaImagenTemporalDeDocente($ruta, (int) $docente->id);
            $esExistentePropia = isset($rutasExistentes[$ruta])
                && self::esRutaImagenDeBorrador($ruta, (int) $borrador->id);

            if (! $esTemporalPropia && ! $esExistentePropia) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => 'Una de las imágenes adjuntas no es válida o no pertenece al docente autenticado.',
                ]);
            }

            if (! Storage::disk('local')->exists($ruta)) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => "La imagen {$clave} ya no está disponible en el servidor. Súbela nuevamente.",
                ]);
            }

            $bytes = Storage::disk('local')->get($ruta);
            $infoImagen = is_string($bytes) && $bytes !== '' ? @getimagesizefromstring($bytes) : false;

            if (! is_array($infoImagen) || ! isset($infoImagen[2])) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => "El archivo de la imagen {$clave} no corresponde a una imagen válida.",
                ]);
            }

            $mime = match ($infoImagen[2]) {
                IMAGETYPE_JPEG => 'image/jpeg',
                IMAGETYPE_PNG => extension_loaded('gd') ? 'image/png' : null,
                default => null,
            };

            if ($mime === null) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => "El formato de la imagen {$clave} no es compatible.",
                ]);
            }

            $nombre = trim((string) ($item['nombre'] ?? ''));
            $titulo = trim((string) ($item['titulo'] ?? ''));

            $clavesVistas[$clave] = true;
            $validadas[] = [
                'clave' => $clave,
                'ruta' => $ruta,
                'nombre' => $nombre !== '' ? mb_substr($nombre, 0, 180, 'UTF-8') : basename($ruta),
                'titulo' => mb_substr($titulo, 0, 160, 'UTF-8'),
                'mime' => $mime,
            ];
        }

        return $validadas;
    }

    /**
     * @param  array<int, array{clave: string, ruta: string, nombre: string, titulo: string, mime: string}>  $imagenesValidadas
     * @param  array<int, array<string, mixed>>  $imagenesAnteriores
     * @param  array<int, string>  $rutasMovidasNuevas
     * @param  array<int, string>  $rutasTemporalesConsumidas
     * @param  array<int, string>  $rutasHuerfanas
     * @return array<int, array{clave: string, ruta: string, nombre: string, titulo: string, mime: string}>
     */
    private function consolidarImagenesParaBorrador(
        int $borradorId,
        Docente $docente,
        array $imagenesValidadas,
        array $imagenesAnteriores,
        array &$rutasMovidasNuevas,
        array &$rutasTemporalesConsumidas,
        array &$rutasHuerfanas
    ): array {
        $consolidadas = [];
        $rutasConservadas = [];

        foreach ($imagenesValidadas as $img) {
            $rutaActual = $img['ruta'];

            if (self::esRutaImagenTemporalDeDocente($rutaActual, (int) $docente->id)) {
                $ext = $img['mime'] === 'image/png' ? 'png' : 'jpg';
                $token = Str::lower(Str::random(16));
                $rutaDefinitiva = self::CARPETA_IMAGENES_BORRADORES."/borrador-{$borradorId}/{$img['clave']}-{$token}.{$ext}";
                $bytes = Storage::disk('local')->get($rutaActual);

                if (! is_string($bytes) || $bytes === '') {
                    throw ValidationException::withMessages([
                        'imagenes_adjuntas' => "No se pudo leer la imagen {$img['clave']} al guardar el borrador.",
                    ]);
                }

                Storage::disk('local')->put($rutaDefinitiva, $bytes);
                $rutasMovidasNuevas[] = $rutaDefinitiva;
                $rutasTemporalesConsumidas[] = $rutaActual;

                $img['ruta'] = $rutaDefinitiva;
            }

            $rutasConservadas[$img['ruta']] = true;
            $consolidadas[] = $img;
        }

        foreach ($imagenesAnteriores as $anterior) {
            $rutaAnterior = trim((string) ($anterior['ruta'] ?? ''));

            if ($rutaAnterior !== '' && ! isset($rutasConservadas[$rutaAnterior])) {
                $rutasHuerfanas[] = $rutaAnterior;
            }
        }

        return $consolidadas;
    }

    private function eliminarImagenBorradorDeDisco(?string $ruta): void
    {
        if (! self::esRutaImagenBorradorValida($ruta)) {
            return;
        }

        Storage::disk('local')->delete((string) $ruta);
    }
}
