<?php

namespace App\Services;

use App\Models\Docente;
use App\Models\Grupo;
use App\Models\GuiaEstudio;
use App\Models\RecursoReutilizacion;
use App\Services\Ia\GuiaEstudioPdfGeneratorService;
use App\Services\Ia\VisualizacionPdfIaService;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GuiaEstudioService
{
    public const CARPETA_ARCHIVOS = 'guias_estudio';

    public const CARPETA_IMAGENES = 'guias_estudio_imagenes';

    public const EXTENSIONES_PERMITIDAS = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'txt'];

    public const MAX_TAMANO_KB = 10240;

    public const MAX_IMAGENES_GUIA = 12;

    public const MAX_TAMANO_IMAGEN_KB = 4096;

    public const MAX_ENLACES = 10;

    public const MAX_CONTENIDO_DOCUMENTO = 30000;

    public const MODO_EDICION_REEMPLAZAR = 'reemplazar';

    public const MODO_EDICION_AGREGAR = 'agregar';

    public const MODO_EDICION_ELIMINAR = 'eliminar_contenido';

    /**
     * @var array<string, bool>
     */
    private static array $columnasIaCache = [];

    /**
     * @var array<string, bool>
     */
    private static array $columnaImagenesCache = [];

    /**
     * @var array<string, bool>
     */
    private static array $tablaTemariosCache = [];

    public function __construct(
        private readonly ?GuiaEstudioPdfGeneratorService $pdfGenerator = null,
    ) {}

    public static function columnasContenidoIaDisponibles(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('guias_estudio')
                && Schema::hasColumn('guias_estudio', 'contenido_documento')
                && Schema::hasColumn('guias_estudio', 'generada_por_ia');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_cols:{$connection}:{$schema}:guias_estudio.contenido_documento_generada_por_ia";

        if (self::$columnasIaCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$columnasIaCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable('guias_estudio')
            && Schema::hasColumn('guias_estudio', 'contenido_documento')
            && Schema::hasColumn('guias_estudio', 'generada_por_ia');

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$columnasIaCache[$clave] = true;
        }

        return $existe;
    }

    public static function columnaImagenesAdjuntasDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('guias_estudio')
                && Schema::hasColumn('guias_estudio', 'imagenes_adjuntas');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_cols:{$connection}:{$schema}:guias_estudio.imagenes_adjuntas";

        if (self::$columnaImagenesCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$columnaImagenesCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable('guias_estudio')
            && Schema::hasColumn('guias_estudio', 'imagenes_adjuntas');

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$columnaImagenesCache[$clave] = true;
        }

        return $existe;
    }

    public static function tablaTemariosDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('guia_estudio_temarios');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:guia_estudio_temarios";

        if (self::$tablaTemariosCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$tablaTemariosCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable('guia_estudio_temarios');

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$tablaTemariosCache[$clave] = true;
        }

        return $existe;
    }

    public static function esRutaImagenValida(?string $ruta): bool
    {
        if (! is_string($ruta) || $ruta === '') {
            return false;
        }

        if (
            ! str_starts_with($ruta, self::CARPETA_IMAGENES.'/')
            || str_contains($ruta, '..')
            || str_contains($ruta, '\\')
            || str_contains($ruta, "\0")
        ) {
            return false;
        }

        return preg_match('/^'.preg_quote(self::CARPETA_IMAGENES, '/').'\/(?:tmp\/)?[a-zA-Z0-9._-]+$/', $ruta) === 1;
    }

    public static function esRutaImagenTemporalDeDocente(?string $ruta, int $docenteId): bool
    {
        if ($docenteId <= 0 || ! self::esRutaImagenValida($ruta)) {
            return false;
        }

        $prefijo = self::CARPETA_IMAGENES."/tmp/docente-{$docenteId}-";

        return str_starts_with((string) $ruta, $prefijo);
    }

    /**
     * Valida y almacena temporalmente una imagen subida por el docente para el editor de guías.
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
        $rutaTmp = self::CARPETA_IMAGENES."/tmp/docente-{$docente->id}-{$token}.{$extFinal}";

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

    /**
     * Convierte `contenido_documento` + `imagenes_adjuntas` a una representación amigable para el editor,
     * ocultando los bloques cercados `visual-ia` y asignando claves correlativas `img1`, `img2`, ...
     *
     * @param  array<int, array<string, mixed>>  $imagenesAdjuntas
     * @return array{
     *     contenido_editor: string,
     *     imagenes: array<int, array<string, mixed>>,
     *     siguiente_numero: int
     * }
     */
    public function prepararContenidoParaEditor(string $contenidoDocumento, array $imagenesAdjuntas = []): array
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
                || ! self::esRutaImagenValida($ruta)
            ) {
                continue;
            }

            if (! Storage::disk('local')->exists($ruta)) {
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

                $titulo = '';

                if (is_array($visual) && ! empty($visual['titulo'])) {
                    $titulo = trim((string) $visual['titulo']);
                } elseif (is_array($decodificado) && ! empty($decodificado['titulo'])) {
                    $titulo = trim((string) $decodificado['titulo']);
                }

                if ($titulo === '') {
                    $titulo = "Visual IA ({$clave})";
                }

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

        // Si un bloque visual-ia quedó sin cerrar al final del documento, no exponer el JSON en crudo
        if ($enBloqueVisual && $bufferVisual !== []) {
            $jsonCrudo = trim(implode("\n", $bufferVisual));

            if ($jsonCrudo !== '') {
                $clave = $reservarClaveVisual();
                $decodificado = json_decode($jsonCrudo, true);
                $visual = is_array($decodificado) ? $visualService->generar($decodificado) : null;
                $titulo = is_array($visual) && ! empty($visual['titulo'])
                    ? trim((string) $visual['titulo'])
                    : (is_array($decodificado) && ! empty($decodificado['titulo']) ? trim((string) $decodificado['titulo']) : "Visual IA ({$clave})");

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
     * Compila el contenido del editor amigable (`[[IMAGEN:imgN]]`, `(× imgN)`, `(imgN)`, `[imgN]`, `imgN`)
     * de vuelta a `contenido_documento` (restaurando bloques `visual-ia` y conservando `[[IMAGEN:imgN]]`
     * para imágenes cargadas por el docente) y la lista limpia de imágenes de archivo a persistir.
     *
     * @param  array<int, array<string, mixed>>  $imagenesEditor
     * @return array{
     *     contenido_documento: string,
     *     imagenes_archivo: array<int, array{clave: string, ruta: string, nombre: string, titulo: string, mime: string}>
     * }
     */
    public function compilarContenidoDesdeEditor(string $contenidoEditor, array $imagenesEditor): array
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

                if (! self::esRutaImagenValida($ruta)) {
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
            $limpioSinImagenes = trim((string) preg_replace("/\n{3,}/", "\n\n", $normalizado));

            return [
                'contenido_documento' => $limpioSinImagenes,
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

            if (! in_array($guia->estado, [GuiaEstudio::ESTADO_BORRADOR, GuiaEstudio::ESTADO_PUBLICADA], true)) {
                throw ValidationException::withMessages([
                    'guia' => 'No se pueden editar guías archivadas. Restáurala primero para modificarla.',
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

        if (! $grupo->esEditable() || ($guia?->grupo !== null && ! $guia->grupo->esEditable())) {
            throw ValidationException::withMessages([
                'periodo' => 'El período está cerrado en modo solo lectura. No se pueden crear ni editar guías de estudio.',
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

        $contenidoDocumentoEnviado = array_key_exists('contenido_documento', $datos)
            && $datos['contenido_documento'] !== null;
        $contenidoDocumentoLimpio = $contenidoDocumentoEnviado
            ? trim((string) $datos['contenido_documento'])
            : '';

        if ($contenidoDocumentoLimpio !== '' && mb_strlen($contenidoDocumentoLimpio, 'UTF-8') > self::MAX_CONTENIDO_DOCUMENTO) {
            throw ValidationException::withMessages([
                'contenido_documento' => 'El contenido de la guía no puede superar los '.self::MAX_CONTENIDO_DOCUMENTO.' caracteres.',
            ]);
        }

        $regenerarPdfDesdeContenido = $archivo === null
            && ! $eliminarArchivo
            && $contenidoDocumentoLimpio !== '';

        $imagenesAdjuntasEnviadas = array_key_exists('imagenes_adjuntas', $datos);
        $imagenesAdjuntasValidadas = [];

        if ($regenerarPdfDesdeContenido && $imagenesAdjuntasEnviadas) {
            $imagenesAdjuntasValidadas = $this->normalizarYValidarImagenesAdjuntas(
                (array) ($datos['imagenes_adjuntas'] ?? []),
                $docente,
                $guia
            );
        }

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

        $tieneArchivoFinal = $regenerarPdfDesdeContenido || (is_string($rutaArchivoFinal) && $rutaArchivoFinal !== '');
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
        $rutaPdfGenerado = null;
        $columnasIaDisponibles = self::columnasContenidoIaDisponibles();
        $columnaImagenesDisponible = self::columnaImagenesAdjuntasDisponible();
        $rutasImagenesMovidasNuevas = [];
        $rutasTemporalesConsumidas = [];
        $rutasImagenesHuerfanas = [];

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
                $regenerarPdfDesdeContenido,
                $contenidoDocumentoLimpio,
                $imagenesAdjuntasEnviadas,
                $imagenesAdjuntasValidadas,
                $columnasIaDisponibles,
                $columnaImagenesDisponible,
                &$rutaAnteriorParaEliminar,
                &$rutaPdfGenerado,
                &$rutasImagenesMovidasNuevas,
                &$rutasTemporalesConsumidas,
                &$rutasImagenesHuerfanas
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

                if ($columnasIaDisponibles) {
                    if ($regenerarPdfDesdeContenido) {
                        $atributos['contenido_documento'] = $contenidoDocumentoLimpio;
                    } elseif ($nuevaRutaArchivo !== null || $eliminarArchivo) {
                        $atributos['contenido_documento'] = null;
                    }
                }

                if ($guia !== null) {
                    $registro = GuiaEstudio::query()
                        ->with(['grupo.materia', 'docente.user'])
                        ->whereKey($guia->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $this->autorizarPropiedad($registro, $docente);

                    if (! in_array($registro->estado, [GuiaEstudio::ESTADO_BORRADOR, GuiaEstudio::ESTADO_PUBLICADA], true)) {
                        throw ValidationException::withMessages([
                            'guia' => 'No se pueden editar guías archivadas. Restáurala primero para modificarla.',
                        ]);
                    }

                    if ($registro->estado === GuiaEstudio::ESTADO_PUBLICADA) {
                        $atributos['estado'] = GuiaEstudio::ESTADO_PUBLICADA;
                        $atributos['publicacion_programada'] = false;
                        $atributos['programada_at'] = null;
                        $atributos['publicada_at'] = $registro->publicada_at ?? now();
                    }

                    $teniaArchivoAnterior = $registro->archivo;
                    $imagenesAnteriores = $columnaImagenesDisponible ? $registro->imagenesAdjuntasLista() : [];

                    if ($regenerarPdfDesdeContenido) {
                        if ($imagenesAdjuntasEnviadas) {
                            $consolidadas = $this->consolidarImagenesAdjuntasParaGuia(
                                $registro->id,
                                $docente,
                                $imagenesAdjuntasValidadas,
                                $imagenesAnteriores,
                                $rutasImagenesMovidasNuevas,
                                $rutasTemporalesConsumidas,
                                $rutasImagenesHuerfanas
                            );

                            if ($columnaImagenesDisponible) {
                                $atributos['imagenes_adjuntas'] = $consolidadas !== [] ? $consolidadas : null;
                            }
                        }

                        $registro->fill($atributos);
                        $registro->setRelation('grupo', $grupo->loadMissing('materia'));
                        $registro->setRelation('docente', $docente->loadMissing('user'));

                        $pdfInfo = $this->pdfGenerator()->generarParaGuia($registro, $contenidoDocumentoLimpio);
                        $rutaPdfGenerado = $pdfInfo['ruta'];

                        $atributos['archivo'] = $pdfInfo['ruta'];
                        $atributos['archivo_nombre'] = $pdfInfo['nombre'];
                        $atributos['archivo_extension'] = 'pdf';
                        $atributos['archivo_tamano'] = $pdfInfo['tamano'];

                        if ($teniaArchivoAnterior !== null && $teniaArchivoAnterior !== $rutaPdfGenerado) {
                            $rutaAnteriorParaEliminar = $teniaArchivoAnterior;
                        }
                    } elseif ($nuevaRutaArchivo !== null || $eliminarArchivo) {
                        if ($columnaImagenesDisponible) {
                            $atributos['imagenes_adjuntas'] = null;

                            foreach ($imagenesAnteriores as $imgAnt) {
                                $rutasImagenesHuerfanas[] = $imgAnt['ruta'];
                            }
                        }

                        if ($teniaArchivoAnterior !== null && $teniaArchivoAnterior !== $rutaArchivoFinal) {
                            $rutaAnteriorParaEliminar = $teniaArchivoAnterior;
                        }
                    }

                    $registro->update($atributos);

                    if ($regenerarPdfDesdeContenido || $nuevaRutaArchivo !== null || $eliminarArchivo) {
                        $this->invalidarExtractoCache($registro);
                    }
                } else {
                    $registro = GuiaEstudio::create($atributos);

                    if ($regenerarPdfDesdeContenido) {
                        $atributosActualizacionPdf = [];

                        if ($imagenesAdjuntasEnviadas) {
                            $consolidadas = $this->consolidarImagenesAdjuntasParaGuia(
                                $registro->id,
                                $docente,
                                $imagenesAdjuntasValidadas,
                                [],
                                $rutasImagenesMovidasNuevas,
                                $rutasTemporalesConsumidas,
                                $rutasImagenesHuerfanas
                            );

                            if ($columnaImagenesDisponible) {
                                $atributosActualizacionPdf['imagenes_adjuntas'] = $consolidadas !== [] ? $consolidadas : null;
                                $registro->imagenes_adjuntas = $atributosActualizacionPdf['imagenes_adjuntas'];
                            }
                        }

                        $registro->setRelation('grupo', $grupo->loadMissing('materia'));
                        $registro->setRelation('docente', $docente->loadMissing('user'));

                        $pdfInfo = $this->pdfGenerator()->generarParaGuia($registro, $contenidoDocumentoLimpio);
                        $rutaPdfGenerado = $pdfInfo['ruta'];

                        $atributosActualizacionPdf['archivo'] = $pdfInfo['ruta'];
                        $atributosActualizacionPdf['archivo_nombre'] = $pdfInfo['nombre'];
                        $atributosActualizacionPdf['archivo_extension'] = 'pdf';
                        $atributosActualizacionPdf['archivo_tamano'] = $pdfInfo['tamano'];

                        $registro->update($atributosActualizacionPdf);
                    }
                }

                $registro->estudiantes()->sync($esIndividual ? $estudianteIds : []);

                return $registro;
            });
        } catch (\Throwable $e) {
            if ($nuevaRutaArchivo !== null) {
                $this->eliminarArchivoDeDisco($nuevaRutaArchivo);
            }

            if ($rutaPdfGenerado !== null) {
                $this->eliminarArchivoDeDisco($rutaPdfGenerado);
            }

            foreach ($rutasImagenesMovidasNuevas as $rutaNuevaImg) {
                $this->eliminarImagenDeDisco($rutaNuevaImg);
            }

            throw $e;
        }

        if ($rutaAnteriorParaEliminar !== null) {
            $this->eliminarArchivoDeDisco($rutaAnteriorParaEliminar);
        }

        foreach (array_values(array_unique(array_merge($rutasTemporalesConsumidas, $rutasImagenesHuerfanas))) as $rutaImgEliminar) {
            $this->eliminarImagenDeDisco($rutaImgEliminar);
        }

        return $registro->fresh(['grupo.materia', 'estudiantes.user']);
    }

    /**
     * Crea una guía de estudio generada desde el Asistente de IA siempre en estado borrador
     * y genera automáticamente su documento PDF en disco público.
     */
    public function crearBorradorDesdeIa(Docente $docente, Grupo $grupo, array $datos): GuiaEstudio
    {
        if ((int) $grupo->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('No tienes permiso para crear guías de estudio en este grupo.');
        }

        $titulo = trim((string) ($datos['titulo'] ?? ''));
        $tema = trim((string) ($datos['tema'] ?? ''));
        $descripcion = trim((string) ($datos['descripcion'] ?? ''));
        $contenidoDocumento = trim((string) ($datos['contenido_documento'] ?? ''));

        $validator = Validator::make([
            'titulo' => $titulo,
            'tema' => $tema !== '' ? $tema : 'General',
            'descripcion' => $descripcion !== '' ? $descripcion : null,
            'contenido_documento' => $contenidoDocumento,
        ], [
            'titulo' => ['required', 'string', 'max:255'],
            'tema' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'contenido_documento' => ['required', 'string', 'max:'.self::MAX_CONTENIDO_DOCUMENTO],
        ], [
            'titulo.required' => 'El título de la guía es obligatorio.',
            'titulo.max' => 'El título no puede superar los 255 caracteres.',
            'tema.max' => 'El tema no puede superar los 120 caracteres.',
            'descripcion.max' => 'La descripción no puede superar los 5000 caracteres.',
            'contenido_documento.required' => 'El contenido del documento de la guía es obligatorio.',
            'contenido_documento.max' => 'El contenido de la guía no puede superar los '.self::MAX_CONTENIDO_DOCUMENTO.' caracteres.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $temaNormalizado = $tema !== '' ? $tema : 'General';
        $enlacesLimpios = $this->normalizarYValidarEnlaces($datos);
        $tipoRecurso = $enlacesLimpios !== []
            ? GuiaEstudio::TIPO_MIXTO
            : GuiaEstudio::TIPO_ARCHIVO;

        $columnasIaDisponibles = self::columnasContenidoIaDisponibles();
        $rutaPdfNueva = null;

        try {
            $registro = DB::transaction(function () use (
                $docente,
                $grupo,
                $titulo,
                $temaNormalizado,
                $descripcion,
                $contenidoDocumento,
                $enlacesLimpios,
                $tipoRecurso,
                $columnasIaDisponibles,
                &$rutaPdfNueva
            ): GuiaEstudio {
                $atributos = [
                    'grupo_id' => $grupo->id,
                    'docente_id' => $docente->id,
                    'titulo' => $titulo,
                    'descripcion' => $descripcion !== '' ? $descripcion : null,
                    'tema' => $temaNormalizado,
                    'tipo_recurso' => $tipoRecurso,
                    'archivo' => null,
                    'archivo_nombre' => null,
                    'archivo_extension' => null,
                    'archivo_tamano' => null,
                    'url_externa' => $enlacesLimpios[0] ?? null,
                    'enlaces' => $enlacesLimpios !== [] ? $enlacesLimpios : null,
                    'estado' => GuiaEstudio::ESTADO_BORRADOR,
                    'estado_anterior' => null,
                    'es_individual' => false,
                    'envio_at' => now('UTC'),
                    'publicacion_programada' => false,
                    'programada_at' => null,
                    'publicada_at' => null,
                    'archivada_at' => null,
                ];

                if ($columnasIaDisponibles) {
                    $atributos['contenido_documento'] = $contenidoDocumento;
                    $atributos['generada_por_ia'] = true;
                }

                $guia = GuiaEstudio::create($atributos);
                $guia->setRelation('grupo', $grupo->loadMissing('materia'));
                $guia->setRelation('docente', $docente->loadMissing('user'));

                $pdfInfo = $this->pdfGenerator()->generarParaGuia($guia, $contenidoDocumento);
                $rutaPdfNueva = $pdfInfo['ruta'];

                $guia->update([
                    'archivo' => $pdfInfo['ruta'],
                    'archivo_nombre' => $pdfInfo['nombre'],
                    'archivo_extension' => 'pdf',
                    'archivo_tamano' => $pdfInfo['tamano'],
                    'tipo_recurso' => $tipoRecurso,
                ]);

                return $guia;
            });
        } catch (\Throwable $e) {
            if ($rutaPdfNueva !== null) {
                $this->eliminarArchivoDeDisco($rutaPdfNueva);
            }

            throw $e;
        }

        return $registro->fresh(['grupo.materia', 'docente.user', 'estudiantes.user']);
    }

    /**
     * Edita contenido y/o metadatos de una guía en estado borrador, regenera el PDF,
     * limpia el PDF anterior e invalida el caché de extracción.
     */
    public function editarContenidoBorrador(GuiaEstudio $guia, Docente $docente, array $datos): GuiaEstudio
    {
        $guia->loadMissing(['grupo.materia', 'docente.user']);
        $this->autorizarPropiedad($guia, $docente);

        if (! in_array($guia->estado, [GuiaEstudio::ESTADO_BORRADOR, GuiaEstudio::ESTADO_PUBLICADA], true)) {
            throw ValidationException::withMessages([
                'guia' => 'No se pueden editar guías archivadas. Restáurala primero para modificarla.',
            ]);
        }

        $modoEdicion = mb_strtolower(
            trim((string) ($datos['modo_edicion'] ?? self::MODO_EDICION_REEMPLAZAR)),
            'UTF-8'
        );

        if (! in_array($modoEdicion, [
            self::MODO_EDICION_REEMPLAZAR,
            self::MODO_EDICION_AGREGAR,
            self::MODO_EDICION_ELIMINAR,
        ], true)) {
            throw ValidationException::withMessages([
                'modo_edicion' => 'El modo de edición indicado no es válido.',
            ]);
        }

        $titulo = array_key_exists('titulo', $datos) && $datos['titulo'] !== null
            ? trim((string) $datos['titulo'])
            : (string) $guia->titulo;

        $temaRaw = array_key_exists('tema', $datos) && $datos['tema'] !== null
            ? trim((string) $datos['tema'])
            : (string) $guia->tema;
        $temaNormalizado = $temaRaw !== '' ? $temaRaw : 'General';

        $descripcion = array_key_exists('descripcion', $datos)
            ? trim((string) ($datos['descripcion'] ?? ''))
            : (string) ($guia->descripcion ?? '');

        $validator = Validator::make([
            'titulo' => $titulo,
            'tema' => $temaNormalizado,
            'descripcion' => $descripcion !== '' ? $descripcion : null,
        ], [
            'titulo' => ['required', 'string', 'max:255'],
            'tema' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
        ], [
            'titulo.required' => 'El título de la guía es obligatorio.',
            'titulo.max' => 'El título no puede superar los 255 caracteres.',
            'tema.max' => 'El tema no puede superar los 120 caracteres.',
            'descripcion.max' => 'La descripción no puede superar los 5000 caracteres.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $enlacesLimpios = (array_key_exists('enlaces', $datos) || array_key_exists('url_externa', $datos))
            ? $this->normalizarYValidarEnlaces($datos)
            : $guia->enlacesLista();

        $contenidoActual = (string) ($guia->contenido_documento ?? '');

        if ($modoEdicion === self::MODO_EDICION_REEMPLAZAR) {
            if (array_key_exists('contenido_documento', $datos) && $datos['contenido_documento'] !== null) {
                $contenidoFinal = trim((string) $datos['contenido_documento']);
            } else {
                $contenidoFinal = trim($contenidoActual);
            }

            if ($contenidoFinal === '') {
                throw ValidationException::withMessages([
                    'contenido_documento' => 'El contenido de la guía no puede quedar vacío.',
                ]);
            }

            if (mb_strlen($contenidoFinal, 'UTF-8') > self::MAX_CONTENIDO_DOCUMENTO) {
                throw ValidationException::withMessages([
                    'contenido_documento' => 'El contenido de la guía no puede superar los '.self::MAX_CONTENIDO_DOCUMENTO.' caracteres.',
                ]);
            }
        } elseif ($modoEdicion === self::MODO_EDICION_AGREGAR) {
            $adicional = trim((string) ($datos['contenido_adicional'] ?? $datos['contenido_documento'] ?? ''));

            if ($adicional === '') {
                throw ValidationException::withMessages([
                    'contenido_documento' => 'Debes indicar el contenido adicional que deseas agregar a la guía.',
                ]);
            }

            $base = trim($contenidoActual);

            if ($base === '' && isset($datos['contenido_base']) && is_string($datos['contenido_base'])) {
                $base = trim($datos['contenido_base']);
            }

            $despuesDeSeccion = trim((string) ($datos['despues_de_seccion'] ?? ''));

            if ($despuesDeSeccion !== '') {
                if ($base === '') {
                    throw ValidationException::withMessages([
                        'despues_de_seccion' => 'La guía no tiene secciones previas para insertar después de la sección indicada.',
                    ]);
                }

                $contenidoFinal = $this->insertarContenidoDespuesDeSeccion($base, $adicional, $despuesDeSeccion);
            } else {
                $contenidoFinal = $base !== '' ? $base."\n\n".$adicional : $adicional;
            }

            if (mb_strlen($contenidoFinal, 'UTF-8') > self::MAX_CONTENIDO_DOCUMENTO) {
                throw ValidationException::withMessages([
                    'contenido_documento' => 'El contenido resultante supera el límite de '.self::MAX_CONTENIDO_DOCUMENTO.' caracteres.',
                ]);
            }
        } else {
            $baseEliminar = trim($contenidoActual);

            if ($baseEliminar === '' && isset($datos['contenido_base']) && is_string($datos['contenido_base'])) {
                $baseEliminar = trim($datos['contenido_base']);
            }

            if ($baseEliminar === '') {
                throw ValidationException::withMessages([
                    'contenido' => 'Esta guía no tiene contenido editable registrado para eliminar secciones o fragmentos.',
                ]);
            }

            $secciones = is_array($datos['secciones_a_eliminar'] ?? null) ? $datos['secciones_a_eliminar'] : [];
            $fragmentos = is_array($datos['fragmentos_a_eliminar'] ?? null) ? $datos['fragmentos_a_eliminar'] : [];

            $resultadoEliminacion = $this->aplicarEliminacionDeContenido($baseEliminar, $secciones, $fragmentos);
            $contenidoFinal = $resultadoEliminacion['contenido_resultante'];
        }

        $tipoRecurso = $enlacesLimpios !== []
            ? GuiaEstudio::TIPO_MIXTO
            : GuiaEstudio::TIPO_ARCHIVO;

        $columnasIaDisponibles = self::columnasContenidoIaDisponibles();
        $rutaPdfNueva = null;
        $rutaAnteriorParaEliminar = null;

        try {
            $registro = DB::transaction(function () use (
                $guia,
                $docente,
                $titulo,
                $temaNormalizado,
                $descripcion,
                $enlacesLimpios,
                $tipoRecurso,
                $contenidoFinal,
                $columnasIaDisponibles,
                &$rutaPdfNueva,
                &$rutaAnteriorParaEliminar
            ): GuiaEstudio {
                $registro = GuiaEstudio::query()
                    ->with(['grupo.materia', 'docente.user'])
                    ->whereKey($guia->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->autorizarPropiedad($registro, $docente);

                if (! in_array($registro->estado, [GuiaEstudio::ESTADO_BORRADOR, GuiaEstudio::ESTADO_PUBLICADA], true)) {
                    throw ValidationException::withMessages([
                        'guia' => 'No se pueden editar guías archivadas. Restáurala primero para modificarla.',
                    ]);
                }

                $rutaAnterior = $registro->archivo;

                $atributos = [
                    'titulo' => $titulo,
                    'tema' => $temaNormalizado,
                    'descripcion' => $descripcion !== '' ? $descripcion : null,
                    'url_externa' => $enlacesLimpios[0] ?? null,
                    'enlaces' => $enlacesLimpios !== [] ? $enlacesLimpios : null,
                    'tipo_recurso' => $tipoRecurso,
                ];

                if ($columnasIaDisponibles) {
                    $atributos['contenido_documento'] = $contenidoFinal;
                }

                $registro->fill($atributos);

                $pdfInfo = $this->pdfGenerator()->generarParaGuia($registro, $contenidoFinal);
                $rutaPdfNueva = $pdfInfo['ruta'];

                $atributos['archivo'] = $pdfInfo['ruta'];
                $atributos['archivo_nombre'] = $pdfInfo['nombre'];
                $atributos['archivo_extension'] = 'pdf';
                $atributos['archivo_tamano'] = $pdfInfo['tamano'];

                $registro->update($atributos);
                $this->invalidarExtractoCache($registro);

                if ($rutaAnterior !== null && $rutaAnterior !== $rutaPdfNueva) {
                    $rutaAnteriorParaEliminar = $rutaAnterior;
                }

                return $registro;
            });
        } catch (\Throwable $e) {
            if ($rutaPdfNueva !== null) {
                $this->eliminarArchivoDeDisco($rutaPdfNueva);
            }

            throw $e;
        }

        if ($rutaAnteriorParaEliminar !== null) {
            $this->eliminarArchivoDeDisco($rutaAnteriorParaEliminar);
        }

        return $registro->fresh(['grupo.materia', 'docente.user', 'estudiantes.user']);
    }

    /**
     * Helper puro para retirar secciones por encabezado (#/##/###) y/o fragmentos textuales
     * de un documento Markdown ligero de guía de estudio.
     *
     * @param  array<int, mixed>  $secciones
     * @param  array<int, mixed>  $fragmentos
     * @return array{contenido_resultante: string, elementos_eliminados: array<int, string>}
     */
    public function aplicarEliminacionDeContenido(
        string $contenidoActual,
        array $secciones,
        array $fragmentos
    ): array {
        $normalizado = str_replace(["\r\n", "\r"], "\n", $contenidoActual);

        $seccionesLimpias = array_values(array_filter(
            array_map(static fn (mixed $item): string => is_scalar($item) ? trim((string) $item) : '', $secciones),
            static fn (string $texto): bool => $texto !== ''
        ));

        $fragmentosLimpios = array_values(array_filter(
            array_map(static fn (mixed $item): string => is_scalar($item) ? trim((string) $item) : '', $fragmentos),
            static fn (string $texto): bool => $texto !== ''
        ));

        if ($seccionesLimpias === [] && $fragmentosLimpios === []) {
            throw ValidationException::withMessages([
                'contenido' => 'Debes indicar al menos una sección o fragmento de texto para eliminar.',
            ]);
        }

        $elementosEliminados = [];
        $textoTrabajo = $normalizado;

        if ($seccionesLimpias !== []) {
            $lineas = explode("\n", $textoTrabajo);
            $lineasConservadas = [];
            $enBloqueCercado = false;
            $nivelEliminando = null;

            foreach ($lineas as $lineaRaw) {
                $lineaTrim = trim($lineaRaw);

                if (str_starts_with($lineaTrim, '```')) {
                    $enBloqueCercado = ! $enBloqueCercado;

                    if ($nivelEliminando === null) {
                        $lineasConservadas[] = $lineaRaw;
                    }

                    continue;
                }

                if (! $enBloqueCercado && preg_match('/^(#{1,3})\s+(.+)$/u', $lineaTrim, $coincidencia) === 1) {
                    $nivelActual = strlen($coincidencia[1]);
                    $tituloEncabezado = trim($coincidencia[2]);

                    if ($nivelEliminando !== null && $nivelActual <= $nivelEliminando) {
                        $nivelEliminando = null;
                    }

                    if ($nivelEliminando === null && $this->coincideTituloSeccion($tituloEncabezado, $seccionesLimpias)) {
                        $nivelEliminando = $nivelActual;
                        $elementosEliminados[] = "Sección: {$tituloEncabezado}";

                        continue;
                    }
                }

                if ($nivelEliminando !== null) {
                    continue;
                }

                $lineasConservadas[] = $lineaRaw;
            }

            $textoTrabajo = implode("\n", $lineasConservadas);
        }

        if ($fragmentosLimpios !== []) {
            foreach ($fragmentosLimpios as $fragmento) {
                $fragmentoNorm = str_replace(["\r\n", "\r"], "\n", $fragmento);
                $reemplazado = false;

                if (str_contains($textoTrabajo, $fragmentoNorm)) {
                    $textoTrabajo = str_replace($fragmentoNorm, '', $textoTrabajo);
                    $reemplazado = true;
                } else {
                    $patronExacto = '/'.preg_quote($fragmentoNorm, '/').'/iu';
                    $nuevoTexto = preg_replace($patronExacto, '', $textoTrabajo, -1, $conteo);

                    if (is_string($nuevoTexto) && $conteo > 0) {
                        $textoTrabajo = $nuevoTexto;
                        $reemplazado = true;
                    } else {
                        $partes = preg_split('/\s+/u', $fragmentoNorm, -1, PREG_SPLIT_NO_EMPTY);

                        if (is_array($partes) && $partes !== []) {
                            $patronFlexible = '/'.implode('\s+', array_map(
                                static fn (string $parte): string => preg_quote($parte, '/'),
                                $partes
                            )).'/iu';
                            $nuevoFlexible = preg_replace($patronFlexible, '', $textoTrabajo, -1, $conteoFlex);

                            if (is_string($nuevoFlexible) && $conteoFlex > 0) {
                                $textoTrabajo = $nuevoFlexible;
                                $reemplazado = true;
                            }
                        }
                    }
                }

                if ($reemplazado) {
                    $resumenFrag = Str::limit(
                        trim((string) preg_replace('/\s+/u', ' ', $fragmentoNorm)),
                        80,
                        '...'
                    );
                    $elementosEliminados[] = "Fragmento: {$resumenFrag}";
                }
            }
        }

        $lineasLimpias = array_map(
            static fn (string $linea): string => rtrim($linea),
            explode("\n", $textoTrabajo)
        );
        $resultado = trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lineasLimpias)));

        if ($elementosEliminados === []) {
            throw ValidationException::withMessages([
                'contenido' => 'No se encontró ninguna sección o fragmento coincidente para eliminar en la guía.',
            ]);
        }

        if ($resultado === '') {
            throw ValidationException::withMessages([
                'contenido' => 'No se puede eliminar todo el contenido de la guía; debe quedar al menos una sección o párrafo.',
            ]);
        }

        return [
            'contenido_resultante' => $resultado,
            'elementos_eliminados' => array_values(array_unique($elementosEliminados)),
        ];
    }

    public function archivar(GuiaEstudio $guia, Docente $docente): GuiaEstudio
    {
        $guia->loadMissing('grupo');
        $this->autorizarPropiedad($guia, $docente);

        if ($guia->grupo !== null && ! $guia->grupo->esEditable()) {
            throw ValidationException::withMessages([
                'periodo' => 'El período está cerrado en modo solo lectura. No se pueden archivar guías de estudio.',
            ]);
        }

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

        if ($guia->grupo !== null && ! $guia->grupo->esEditable()) {
            throw ValidationException::withMessages([
                'periodo' => 'El período está cerrado en modo solo lectura. No se pueden restaurar guías de estudio.',
            ]);
        }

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

        if ($guia->grupo !== null && ! $guia->grupo->esEditable()) {
            throw ValidationException::withMessages([
                'periodo' => 'El período está cerrado en modo solo lectura. No se pueden publicar guías de estudio.',
            ]);
        }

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

        if ($guia->grupo !== null && ! $guia->grupo->esEditable()) {
            throw ValidationException::withMessages([
                'periodo' => 'El período está cerrado en modo solo lectura. No se pueden eliminar guías de estudio.',
            ]);
        }

        $rutaArchivo = null;
        $rutasImagenes = [];
        $columnaImagenesDisponible = self::columnaImagenesAdjuntasDisponible();

        DB::transaction(function () use ($guia, $docente, $columnaImagenesDisponible, &$rutaArchivo, &$rutasImagenes): void {
            $registro = GuiaEstudio::query()
                ->with('grupo')
                ->whereKey($guia->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->autorizarPropiedad($registro, $docente);

            $rutaArchivo = $registro->archivo;

            if ($columnaImagenesDisponible) {
                foreach ($registro->imagenesAdjuntasLista() as $img) {
                    $rutasImagenes[] = $img['ruta'];
                }
            }

            $registro->delete();
            app(RecursoReutilizacionService::class)->eliminarVinculosDeDestino(
                RecursoReutilizacion::TIPO_GUIA_ESTUDIO,
                (int) $registro->id
            );
        });

        $this->eliminarArchivoDeDisco($rutaArchivo);

        foreach ($rutasImagenes as $rutaImagen) {
            $this->eliminarImagenDeDisco($rutaImagen);
        }
    }

    public function purgarArchivadasExpiradas(?int $docenteId = null): int
    {
        $limite = now()->subDays(GuiaEstudio::DIAS_EXPIRACION_ARCHIVADA);
        $columnaImagenesDisponible = self::columnaImagenesAdjuntasDisponible();
        $columnas = $columnaImagenesDisponible ? ['id', 'archivo', 'imagenes_adjuntas'] : ['id', 'archivo'];

        $expiradas = GuiaEstudio::query()
            ->where('estado', GuiaEstudio::ESTADO_ARCHIVADA)
            ->whereNotNull('archivada_at')
            ->where('archivada_at', '<=', $limite)
            ->when(
                $docenteId !== null,
                fn ($query) => $query->where('docente_id', $docenteId)
            )
            ->get($columnas);

        if ($expiradas->isEmpty()) {
            return 0;
        }

        $ids = $expiradas->pluck('id')->all();
        $rutas = $expiradas->pluck('archivo')->filter()->all();
        $rutasImagenes = [];

        if ($columnaImagenesDisponible) {
            foreach ($expiradas as $expirada) {
                foreach ($expirada->imagenesAdjuntasLista() as $img) {
                    $rutasImagenes[] = $img['ruta'];
                }
            }
        }

        $eliminadas = DB::transaction(function () use ($ids): int {
            return GuiaEstudio::query()
                ->whereIn('id', $ids)
                ->delete();
        });

        foreach ($rutas as $ruta) {
            $this->eliminarArchivoDeDisco($ruta);
        }

        foreach (array_values(array_unique($rutasImagenes)) as $rutaImagen) {
            $this->eliminarImagenDeDisco($rutaImagen);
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

    public function eliminarImagenDeDisco(?string $ruta): void
    {
        if (! self::esRutaImagenValida($ruta)) {
            return;
        }

        if (RecursoReutilizacionService::imagenGuiaCompartida((string) $ruta)) {
            return;
        }

        Storage::disk('local')->delete((string) $ruta);
    }

    public function eliminarImagenTemporalDeDocente(?string $ruta, int $docenteId): void
    {
        if (! self::esRutaImagenTemporalDeDocente($ruta, $docenteId)) {
            return;
        }

        Storage::disk('local')->delete((string) $ruta);
    }

    /**
     * Valida la lista de imágenes adjuntas recibidas antes de persistir la guía,
     * garantizando pertenencia estricta al docente o a la guía actual (anti-IDOR y anti-path traversal).
     *
     * @param  array<int, mixed>  $imagenesRaw
     * @return array<int, array{clave: string, ruta: string, nombre: string, titulo: string, mime: string}>
     */
    private function normalizarYValidarImagenesAdjuntas(
        array $imagenesRaw,
        Docente $docente,
        ?GuiaEstudio $guia
    ): array {
        if (count($imagenesRaw) > self::MAX_IMAGENES_GUIA) {
            throw ValidationException::withMessages([
                'imagenes_adjuntas' => 'Puedes adjuntar como máximo '.self::MAX_IMAGENES_GUIA.' imágenes por guía.',
            ]);
        }

        $rutasExistentesGuia = [];

        if ($guia !== null) {
            foreach ($guia->imagenesAdjuntasLista() as $imgExistente) {
                $rutasExistentesGuia[$imgExistente['ruta']] = true;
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

            $esExistentePropia = isset($rutasExistentesGuia[$ruta]) && self::esRutaImagenValida($ruta);
            $esTemporalPropia = self::esRutaImagenTemporalDeDocente($ruta, (int) $docente->id);

            if (! $esExistentePropia && ! $esTemporalPropia) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => 'Una de las imágenes adjuntas no es válida o no pertenece al docente autenticado.',
                ]);
            }

            if (! Storage::disk('local')->exists($ruta)) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => "La imagen {$clave} ya no está disponible en el servidor. Súbela nuevamente.",
                ]);
            }

            $nombre = trim((string) ($item['nombre'] ?? ''));
            $titulo = trim((string) ($item['titulo'] ?? ''));
            $mimeRaw = mb_strtolower(trim((string) ($item['mime'] ?? '')), 'UTF-8');
            $mime = in_array($mimeRaw, ['image/jpeg', 'image/png'], true)
                ? $mimeRaw
                : (str_ends_with(mb_strtolower($ruta, 'UTF-8'), '.png') ? 'image/png' : 'image/jpeg');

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
     * Copia imágenes temporales nuevas a rutas definitivas de la guía y registra huérfanas para limpieza post-commit.
     *
     * @param  array<int, array{clave: string, ruta: string, nombre: string, titulo: string, mime: string}>  $imagenesValidadas
     * @param  array<int, array{clave: string, ruta: string, nombre: string, titulo: string, mime: string}>  $imagenesAnteriores
     * @param  array<int, string>  $rutasMovidasNuevas
     * @param  array<int, string>  $rutasTemporalesConsumidas
     * @param  array<int, string>  $rutasHuerfanas
     * @return array<int, array{clave: string, ruta: string, nombre: string, titulo: string, mime: string}>
     */
    private function consolidarImagenesAdjuntasParaGuia(
        int $guiaId,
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
                $ext = mb_strtolower((string) pathinfo($rutaActual, PATHINFO_EXTENSION), 'UTF-8');

                if (! in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
                    $ext = $img['mime'] === 'image/png' ? 'png' : 'jpg';
                }

                $token = Str::lower(Str::random(16));
                $rutaDefinitiva = self::CARPETA_IMAGENES."/guia-{$guiaId}-{$img['clave']}-{$token}.{$ext}";
                $bytes = Storage::disk('local')->get($rutaActual);

                if (! is_string($bytes) || $bytes === '') {
                    throw ValidationException::withMessages([
                        'imagenes_adjuntas' => "No se pudo leer la imagen {$img['clave']} al guardar la guía.",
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
            if (! isset($rutasConservadas[$anterior['ruta']])) {
                $rutasHuerfanas[] = $anterior['ruta'];
            }
        }

        return $consolidadas;
    }

    private function eliminarArchivoDeDisco(?string $ruta): void
    {
        if (! is_string($ruta) || $ruta === '') {
            return;
        }

        if (! str_starts_with($ruta, self::CARPETA_ARCHIVOS.'/') || str_contains($ruta, '..')) {
            return;
        }

        if (RecursoReutilizacionService::archivoGuiaCompartido($ruta)) {
            return;
        }

        Storage::disk('public')->delete($ruta);
    }

    private function pdfGenerator(): GuiaEstudioPdfGeneratorService
    {
        return $this->pdfGenerator ?? app(GuiaEstudioPdfGeneratorService::class);
    }

    private function invalidarExtractoCache(GuiaEstudio $guia): void
    {
        if (Schema::hasTable('guia_estudio_extractos')) {
            $guia->extracto()->delete();
        }
    }

    /**
     * Inserta texto adicional al final de la sección indicada (antes del siguiente encabezado de nivel igual o superior).
     */
    public function insertarContenidoDespuesDeSeccion(
        string $contenidoActual,
        string $adicional,
        string $despuesDeSeccion
    ): string {
        $normalizado = str_replace(["\r\n", "\r"], "\n", trim($contenidoActual));
        $lineas = explode("\n", $normalizado);
        $enBloqueCercado = false;
        $nivelSeccion = null;
        $indiceInsercion = null;

        foreach ($lineas as $indice => $lineaRaw) {
            $lineaTrim = trim($lineaRaw);

            if (str_starts_with($lineaTrim, '```')) {
                $enBloqueCercado = ! $enBloqueCercado;

                continue;
            }

            if (! $enBloqueCercado && preg_match('/^(#{1,3})\s+(.+)$/u', $lineaTrim, $coincidencia) === 1) {
                $nivelActual = strlen($coincidencia[1]);
                $tituloEncabezado = trim($coincidencia[2]);

                if ($nivelSeccion !== null && $nivelActual <= $nivelSeccion) {
                    $indiceInsercion = $indice;

                    break;
                }

                if ($nivelSeccion === null && $this->coincideTituloSeccion($tituloEncabezado, [$despuesDeSeccion])) {
                    $nivelSeccion = $nivelActual;
                }
            }
        }

        if ($nivelSeccion === null) {
            throw ValidationException::withMessages([
                'despues_de_seccion' => 'No se encontró la sección indicada en la guía de estudio.',
            ]);
        }

        if ($indiceInsercion === null) {
            return $normalizado."\n\n".trim($adicional);
        }

        $antes = rtrim(implode("\n", array_slice($lineas, 0, $indiceInsercion)));
        $despues = ltrim(implode("\n", array_slice($lineas, $indiceInsercion)));

        return $antes."\n\n".trim($adicional)."\n\n".$despues;
    }

    /**
     * @param  array<int, string>  $objetivos
     */
    private function coincideTituloSeccion(string $tituloEncabezado, array $objetivos): bool
    {
        $encabezadoNorm = $this->normalizarTituloSeccion($tituloEncabezado);
        $encabezadoSinNumero = (string) preg_replace('/^\d+[.)]\s*/u', '', $encabezadoNorm);

        foreach ($objetivos as $objetivo) {
            $objetivoNorm = $this->normalizarTituloSeccion($objetivo);

            if ($objetivoNorm === '') {
                continue;
            }

            if ($encabezadoNorm === $objetivoNorm || ($encabezadoSinNumero !== '' && $encabezadoSinNumero === $objetivoNorm)) {
                return true;
            }
        }

        return false;
    }

    private function normalizarTituloSeccion(string $texto): string
    {
        $sinAlmohadillas = (string) preg_replace('/^#{1,6}\s*/u', '', trim($texto));
        $sinEspaciosExtra = (string) preg_replace('/\s+/u', ' ', $sinAlmohadillas);
        $sinDosPuntos = rtrim(trim($sinEspaciosExtra), ':');

        return mb_strtolower($sinDosPuntos, 'UTF-8');
    }
}
