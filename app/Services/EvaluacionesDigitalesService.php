<?php

namespace App\Services;

use App\Models\CalendarioEvento;
use App\Models\Docente;
use App\Models\Evaluacion;
use App\Models\EvaluacionDigital;
use App\Models\EvaluacionDigitalOpcion;
use App\Models\EvaluacionDigitalPregunta;
use App\Models\Grupo;
use App\Services\Ia\VisualizacionPdfIaService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use Throwable;

class EvaluacionesDigitalesService
{
    public const CARPETA_IMAGENES = 'evaluaciones_digitales_imagenes';

    public const MAX_IMAGENES_POR_EVALUACION = 20;

    public const MAX_BYTES_IMAGEN = 4 * 1024 * 1024;

    public const MAX_TAMANO_IMAGEN_KB = 4096;

    /**
     * @var array<string, bool>
     */
    private static array $columnasCache = [];

    public static function columnaGeneradaPorIaDisponible(): bool
    {
        return self::tieneColumna('evaluaciones_digitales', 'generada_por_ia');
    }

    public static function columnaRecursoVisualDisponible(): bool
    {
        return self::tieneColumna('evaluacion_digital_preguntas', 'recurso_visual');
    }

    public static function columnaImagenesAdjuntasDisponible(): bool
    {
        return self::tieneColumna('evaluaciones_digitales', 'imagenes_adjuntas');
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

        return preg_match(
            '/^'.preg_quote(self::CARPETA_IMAGENES, '/').'\/(?:tmp\/[a-zA-Z0-9._-]+|evaluacion-\d+\/[a-zA-Z0-9._-]+)$/',
            $ruta
        ) === 1;
    }

    public static function esRutaImagenTemporalDeDocente(?string $ruta, int $docenteId): bool
    {
        if ($docenteId <= 0 || ! self::esRutaImagenValida($ruta)) {
            return false;
        }

        return str_starts_with((string) $ruta, self::CARPETA_IMAGENES."/tmp/docente-{$docenteId}-");
    }

    public static function esRutaImagenDeEvaluacion(?string $ruta, int $evaluacionId): bool
    {
        if ($evaluacionId <= 0 || ! self::esRutaImagenValida($ruta)) {
            return false;
        }

        return str_starts_with((string) $ruta, self::CARPETA_IMAGENES."/evaluacion-{$evaluacionId}/");
    }

    /**
     * Valida y guarda temporalmente una imagen subida por el docente para una evaluación digital.
     *
     * @param  array<int, array<string, mixed>>  $imagenesExistentes
     * @return array{nombre: string, clave: string, ruta: string, mime: string, nombre_original: string, tamano_bytes: int, preview_data_uri: string}
     */
    public function guardarImagenTemporalDocente(
        Docente $docente,
        UploadedFile $archivo,
        array $imagenesExistentes = []
    ): array {
        if (count($imagenesExistentes) >= self::MAX_IMAGENES_POR_EVALUACION) {
            throw ValidationException::withMessages([
                'imagen' => 'Puedes agregar como máximo '.self::MAX_IMAGENES_POR_EVALUACION.' imágenes por evaluación.',
            ]);
        }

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

        if (strlen($bytes) > self::MAX_BYTES_IMAGEN) {
            throw ValidationException::withMessages([
                'imagen' => 'La imagen no puede superar los 4 MB.',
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

        $usadas = [];

        foreach ($imagenesExistentes as $item) {
            if (! is_array($item)) {
                continue;
            }

            $claveItem = mb_strtolower(trim((string) ($item['nombre'] ?? $item['clave'] ?? '')), 'UTF-8');

            if (preg_match('/^img\d+$/', $claveItem) === 1) {
                $usadas[$claveItem] = true;
            }
        }

        $numero = 1;

        while (isset($usadas['img'.$numero])) {
            $numero++;
        }

        $nombreClave = 'img'.$numero;
        $uuid = (string) Str::uuid();
        $rutaTmp = self::CARPETA_IMAGENES."/tmp/docente-{$docente->id}-{$uuid}.{$extFinal}";

        Storage::disk('local')->put($rutaTmp, $bytes);

        $nombreOriginal = trim((string) $archivo->getClientOriginalName());
        $nombreLimpio = $nombreOriginal !== ''
            ? mb_substr($nombreOriginal, 0, 180, 'UTF-8')
            : "{$nombreClave}.{$extFinal}";

        return [
            'nombre' => $nombreClave,
            'clave' => $nombreClave,
            'ruta' => $rutaTmp,
            'mime' => $mimeFinal,
            'nombre_original' => $nombreLimpio,
            'tamano_bytes' => strlen($bytes),
            'preview_data_uri' => "data:{$mimeFinal};base64,".base64_encode($bytes),
        ];
    }

    /**
     * Construye la estructura con `preview_data_uri` en memoria para mostrar miniaturas en el editor.
     *
     * @param  array<int, array<string, mixed>>  $imagenesGuardadas
     * @return array<int, array{nombre: string, clave: string, ruta: string, mime: string, nombre_original: string, tamano_bytes: int, preview_data_uri: string}>
     */
    public function construirImagenesParaEditor(array $imagenesGuardadas): array
    {
        $lista = [];
        $nombresVistos = [];

        foreach ($imagenesGuardadas as $item) {
            if (! is_array($item)) {
                continue;
            }

            $nombre = mb_strtolower(trim((string) ($item['nombre'] ?? $item['clave'] ?? '')), 'UTF-8');
            $ruta = trim((string) ($item['ruta'] ?? ''));

            if (
                preg_match('/^img\d+$/', $nombre) !== 1
                || isset($nombresVistos[$nombre])
                || ! self::esRutaImagenValida($ruta)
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

            $nombreOriginal = trim((string) ($item['nombre_original'] ?? ''));
            $nombresVistos[$nombre] = true;

            $lista[] = [
                'nombre' => $nombre,
                'clave' => $nombre,
                'ruta' => $ruta,
                'mime' => $mime,
                'nombre_original' => $nombreOriginal !== '' ? mb_substr($nombreOriginal, 0, 180, 'UTF-8') : basename($ruta),
                'tamano_bytes' => strlen($bytes),
                'preview_data_uri' => "data:{$mime};base64,".base64_encode($bytes),
            ];
        }

        usort($lista, static function (array $a, array $b): int {
            $numA = preg_match('/^img(\d+)$/', $a['nombre'], $ma) === 1 ? (int) $ma[1] : PHP_INT_MAX;
            $numB = preg_match('/^img(\d+)$/', $b['nombre'], $mb) === 1 ? (int) $mb[1] : PHP_INT_MAX;

            return $numA <=> $numB;
        });

        return $lista;
    }

    /**
     * Valida y consolida las imágenes de una evaluación digital (moviendo temporales a carpeta definitiva
     * y limpiando huérfanas).
     *
     * @param  array<int, array<string, mixed>>  $imagenesSolicitadas
     * @param  array<int, array<string, mixed>>  $imagenesAnteriores
     * @return array<int, array{nombre: string, ruta: string, mime: string, nombre_original: string, tamano_bytes: int}>
     */
    public function consolidarImagenesEvaluacion(
        Docente $docente,
        EvaluacionDigital $evaluacion,
        array $imagenesSolicitadas,
        array $imagenesAnteriores = []
    ): array {
        $validadas = $this->normalizarYValidarImagenesSolicitadas(
            $imagenesSolicitadas,
            $docente,
            $evaluacion,
            $imagenesAnteriores
        );

        $rutasNuevas = [];
        $rutasTemporalesConsumidas = [];
        $rutasHuerfanas = [];

        try {
            $consolidadas = $this->copiarImagenesADefinitiva(
                (int) $evaluacion->id,
                $docente,
                $validadas,
                $imagenesAnteriores,
                $rutasNuevas,
                $rutasTemporalesConsumidas,
                $rutasHuerfanas
            );

            if (self::columnaImagenesAdjuntasDisponible()) {
                $evaluacion->forceFill([
                    'imagenes_adjuntas' => $consolidadas !== [] ? $consolidadas : null,
                ])->save();
            }
        } catch (Throwable $e) {
            foreach ($rutasNuevas as $rutaNueva) {
                $this->eliminarImagenDeDisco($rutaNueva);
            }

            throw $e;
        }

        foreach (array_values(array_unique(array_merge($rutasTemporalesConsumidas, $rutasHuerfanas))) as $rutaLimpiar) {
            $this->eliminarImagenDeDisco($rutaLimpiar);
        }

        return $consolidadas;
    }

    /**
     * @param  array<int, array<string, mixed>>  $imagenes
     */
    public function limpiarImagenesTemporalesDocente(Docente $docente, array $imagenes): void
    {
        foreach ($imagenes as $item) {
            if (! is_array($item)) {
                continue;
            }

            $ruta = is_string($item['ruta'] ?? null) ? $item['ruta'] : null;
            $this->eliminarImagenTemporalDocente($docente, $ruta);
        }
    }

    public function eliminarImagenTemporalDocente(Docente $docente, ?string $ruta): void
    {
        if (! self::esRutaImagenTemporalDeDocente($ruta, (int) $docente->id)) {
            return;
        }

        Storage::disk('local')->delete((string) $ruta);
    }

    public function eliminarImagenesDeEvaluacion(EvaluacionDigital $evaluacion): void
    {
        if (self::columnaImagenesAdjuntasDisponible()) {
            foreach ($evaluacion->imagenesAdjuntasLista() as $img) {
                if (
                    self::esRutaImagenDeEvaluacion($img['ruta'], (int) $evaluacion->id)
                    && ! RecursoReutilizacionService::imagenEvaluacionCompartida($img['ruta'], (int) $evaluacion->id)
                ) {
                    Storage::disk('local')->delete($img['ruta']);
                }
            }
        }

        $directorio = self::CARPETA_IMAGENES.'/evaluacion-'.(int) $evaluacion->id;

        if (
            Storage::disk('local')->exists($directorio)
            && Storage::disk('local')->files($directorio) === []
        ) {
            Storage::disk('local')->deleteDirectory($directorio);
        }
    }

    /**
     * Normaliza referencias `(× img1)`, `(x img1)`, `[img1]`, `[[IMAGEN:img1]]` a `[[IMAGEN:img1]]`
     * conservando solo imágenes válidas y eliminando tokens de imágenes borradas/inexistentes.
     *
     * @param  array<int, array<string, mixed>>  $imagenes
     */
    public function compilarEnunciadoConImagenes(string $enunciado, array $imagenes): string
    {
        $normalizado = str_replace(["\r\n", "\r"], "\n", $enunciado);
        $validas = $this->extraerMapaClavesImagenes($imagenes);

        $patronTokens = '/(https?:\/\/\S+)|\[\[\s*IMAGEN\s*:\s*(img\d+)\s*\]\]|\(\s*[x×✕]\s*(img\d+)\s*\)|\(\s*(img\d+)\s*\)|\[\s*(img\d+)\s*\]/iu';

        $compilado = preg_replace_callback($patronTokens, static function (array $m) use ($validas): string {
            if (($m[1] ?? '') !== '') {
                return $m[0];
            }

            $clave = mb_strtolower(
                (string) ($m[2] ?: ($m[3] ?: ($m[4] ?: ($m[5] ?? '')))),
                'UTF-8'
            );

            if (isset($validas[$clave])) {
                return "[[IMAGEN:{$clave}]]";
            }

            // Si era un token explícito [[IMAGEN:imgN]] o (× imgN) de una imagen borrada, se limpia.
            if (($m[2] ?? '') !== '' || ($m[3] ?? '') !== '') {
                return '';
            }

            return $m[0];
        }, $normalizado);

        $resultado = is_string($compilado) ? $compilado : $normalizado;

        if ($validas !== []) {
            $claves = array_keys($validas);
            usort($claves, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
            $clavesPatron = implode('|', array_map(static fn (string $c): string => preg_quote($c, '/'), $claves));

            $patronSueltas = '/(https?:\/\/\S+)|(\[\[\s*IMAGEN\s*:\s*img\d+\s*\]\])|(?<![\p{L}\p{N}_\/.-])('.$clavesPatron.')(?![\p{L}\p{N}_\/.-])/iu';
            $compiladoSueltas = preg_replace_callback($patronSueltas, static function (array $m): string {
                if (($m[1] ?? '') !== '' || ($m[2] ?? '') !== '') {
                    return $m[0];
                }

                $clave = mb_strtolower((string) ($m[3] ?? ''), 'UTF-8');

                return $clave !== '' ? "[[IMAGEN:{$clave}]]" : $m[0];
            }, $resultado);

            if (is_string($compiladoSueltas)) {
                $resultado = $compiladoSueltas;
            }
        }

        $resultado = (string) preg_replace("/[ \t]{2,}/", ' ', $resultado);
        $resultado = (string) preg_replace("/\n{3,}/", "\n\n", $resultado);

        return trim($resultado);
    }

    /**
     * Prepara un enunciado para cargarse en el editor visual con chips.
     *
     * @param  array<int, array<string, mixed>>  $imagenes
     */
    public function prepararEnunciadoParaEditor(string $enunciado, array $imagenes): string
    {
        return $this->compilarEnunciadoConImagenes($enunciado, $imagenes);
    }

    /**
     * Divide un enunciado con tokens `[[IMAGEN:imgN]]` en segmentos ordenados seguros para UI y PDF,
     * embebiendo data URIs desde disco privado `local` sin exponer rutas de almacenamiento.
     *
     * @param  array<int, array<string, mixed>>  $imagenes
     * @return array<int, array{tipo: 'texto', contenido: string}|array{tipo: 'imagen', nombre: string, data_uri: string, alt: string}>
     */
    public function construirSegmentosEnunciado(
        string $enunciado,
        array $imagenes,
        bool $paraPdf = false
    ): array {
        $normalizado = str_replace(["\r\n", "\r"], "\n", trim($enunciado));

        if ($normalizado === '') {
            return [];
        }

        $mapaImagenes = [];

        foreach ($imagenes as $item) {
            if (! is_array($item)) {
                continue;
            }

            $nombre = mb_strtolower(trim((string) ($item['nombre'] ?? $item['clave'] ?? '')), 'UTF-8');

            if (preg_match('/^img\d+$/', $nombre) === 1 && ! isset($mapaImagenes[$nombre])) {
                $mapaImagenes[$nombre] = $item;
            }
        }

        $partes = preg_split(
            '/(\[\[\s*IMAGEN\s*:\s*img\d+\s*\]\])/iu',
            $normalizado,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );

        if (! is_array($partes)) {
            return [['tipo' => 'texto', 'contenido' => $normalizado]];
        }

        $segmentos = [];
        $gdDisponible = extension_loaded('gd');

        foreach ($partes as $parte) {
            if ($parte === '') {
                continue;
            }

            if (preg_match('/^\[\[\s*IMAGEN\s*:\s*(img\d+)\s*\]\]$/iu', $parte, $m) === 1) {
                $nombre = mb_strtolower($m[1], 'UTF-8');
                $info = $mapaImagenes[$nombre] ?? null;

                if (! is_array($info)) {
                    continue;
                }

                $dataUri = $this->resolverDataUriImagenEvaluacion($info, $paraPdf, $gdDisponible);

                if ($dataUri === null) {
                    continue;
                }

                $alt = trim((string) ($info['nombre_original'] ?? ''));

                $segmentos[] = [
                    'tipo' => 'imagen',
                    'nombre' => $nombre,
                    'data_uri' => $dataUri,
                    'alt' => $alt !== '' ? $alt : $nombre,
                ];

                continue;
            }

            if (trim($parte) !== '') {
                $segmentos[] = [
                    'tipo' => 'texto',
                    'contenido' => $parte,
                ];
            }
        }

        return $segmentos;
    }

    private static function tieneColumna(string $tabla, string $columna): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable($tabla) && Schema::hasColumn($tabla, $columna);
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_col:{$connection}:{$schema}:{$tabla}.{$columna}";

        if (self::$columnasCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$columnasCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable($tabla) && Schema::hasColumn($tabla, $columna);

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$columnasCache[$clave] = true;
        }

        return $existe;
    }

    public function crearBorrador(Grupo $grupo, array $datos): EvaluacionDigital
    {
        $this->autorizarGrupo($grupo);

        if (! $grupo->esEditable()) {
            throw ValidationException::withMessages([
                'periodo' => 'El período está cerrado en modo solo lectura. No se pueden crear evaluaciones digitales.',
            ]);
        }

        $datos = $this->normalizarDatos($datos);
        $configuracion = $this->configuracionDesde($datos, null);

        $this->validarConfiguracion($configuracion);
        $this->validarOficialParaBorrador($grupo, $configuracion);

        $preguntas = $datos['preguntas'] ?? [];
        $this->validarPreguntasBorrador($preguntas);
        $generadaPorIa = (bool) ($datos['generada_por_ia'] ?? false);
        $imagenesEnviadas = array_key_exists('imagenes_adjuntas', $datos) && self::columnaImagenesAdjuntasDisponible();
        $imagenesRaw = $imagenesEnviadas ? (array) ($datos['imagenes_adjuntas'] ?? []) : [];
        $rutasNuevas = [];
        $rutasTemporalesConsumidas = [];

        try {
            $creada = DB::transaction(function () use (
                $grupo,
                $configuracion,
                $preguntas,
                $generadaPorIa,
                $imagenesEnviadas,
                $imagenesRaw,
                &$rutasNuevas,
                &$rutasTemporalesConsumidas
            ) {
                /*
                 * Se relee el grupo y su docente dentro de la transacción
                 * para que la autorización use el estado actual y no una
                 * instancia cargada previamente.
                 */
                $grupoActual = Grupo::query()
                    ->with('docente')
                    ->whereKey($grupo->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->autorizarGrupo($grupoActual);
                $this->validarOficialParaBorrador($grupoActual, $configuracion);

                $imagenesValidadas = [];

                if ($imagenesEnviadas && $imagenesRaw !== []) {
                    $imagenesValidadas = $this->normalizarYValidarImagenesSolicitadas(
                        $imagenesRaw,
                        $grupoActual->docente,
                        null,
                        []
                    );
                }

                if ($configuracion['evaluacion_id'] !== null) {
                    $this->sincronizarEvaluacionConfigurada(
                        $grupoActual,
                        (int) $configuracion['evaluacion_id'],
                        (string) $configuracion['titulo'],
                        $configuracion['porcentaje'],
                        $configuracion['fecha']
                    );
                }

                $atributosCreacion = array_merge(
                    $configuracion,
                    [
                        'grupo_id' => $grupoActual->id,
                        'estado' => EvaluacionDigital::ESTADO_BORRADOR,
                        'publicada_at' => null,
                    ]
                );

                if (self::columnaGeneradaPorIaDisponible()) {
                    $atributosCreacion['generada_por_ia'] = $generadaPorIa;
                }

                $digital = EvaluacionDigital::create($atributosCreacion);

                $imagenesConsolidadas = [];

                if ($imagenesEnviadas) {
                    $rutasHuerfanas = [];
                    $imagenesConsolidadas = $this->copiarImagenesADefinitiva(
                        (int) $digital->id,
                        $grupoActual->docente,
                        $imagenesValidadas,
                        [],
                        $rutasNuevas,
                        $rutasTemporalesConsumidas,
                        $rutasHuerfanas
                    );

                    $digital->forceFill([
                        'imagenes_adjuntas' => $imagenesConsolidadas !== [] ? $imagenesConsolidadas : null,
                    ])->save();
                }

                $preguntasCompiladas = $this->compilarEnunciadosDePreguntas($preguntas, $imagenesConsolidadas);
                $this->sincronizarPreguntas($digital, $preguntasCompiladas);

                return $digital->fresh(['preguntas.opciones']);
            });
        } catch (QueryException $e) {
            foreach ($rutasNuevas as $rutaNueva) {
                $this->eliminarImagenDeDisco($rutaNueva);
            }

            $this->convertirConflictoDeIntegridad($e);
        } catch (Throwable $e) {
            foreach ($rutasNuevas as $rutaNueva) {
                $this->eliminarImagenDeDisco($rutaNueva);
            }

            throw $e;
        }

        foreach (array_values(array_unique($rutasTemporalesConsumidas)) as $rutaTmp) {
            $this->eliminarImagenDeDisco($rutaTmp);
        }

        return $creada;
    }

    public function actualizarBorrador(
        EvaluacionDigital $borrador,
        array $datos
    ): EvaluacionDigital {
        $borrador->loadMissing('grupo.docente');
        $this->autorizarGrupo($borrador->grupo);

        if (! $borrador->grupo->esEditable()) {
            throw ValidationException::withMessages([
                'periodo' => 'El período está cerrado en modo solo lectura. No se pueden editar evaluaciones digitales.',
            ]);
        }

        $datos = $this->normalizarDatos($datos);

        $imagenesEnviadas = array_key_exists('imagenes_adjuntas', $datos) && self::columnaImagenesAdjuntasDisponible();
        $imagenesRaw = $imagenesEnviadas ? (array) ($datos['imagenes_adjuntas'] ?? []) : [];
        $rutasNuevas = [];
        $rutasTemporalesConsumidas = [];
        $rutasHuerfanas = [];

        try {
            $actualizada = DB::transaction(function () use (
                $borrador,
                $datos,
                $imagenesEnviadas,
                $imagenesRaw,
                &$rutasNuevas,
                &$rutasTemporalesConsumidas,
                &$rutasHuerfanas
            ) {
                $digital = EvaluacionDigital::query()
                    ->with('grupo.docente')
                    ->whereKey($borrador->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->autorizarGrupo($digital->grupo);

                if ($digital->estado === EvaluacionDigital::ESTADO_PUBLICADA) {
                    throw ValidationException::withMessages([
                        'evaluacion' => 'Una evaluación publicada no se puede editar.',
                    ]);
                }

                $configuracion = $this->configuracionDesde($datos, $digital);

                $this->validarConfiguracion($configuracion);
                $this->validarOficialParaBorrador(
                    $digital->grupo,
                    $configuracion,
                    $digital
                );

                $imagenesAnteriores = self::columnaImagenesAdjuntasDisponible()
                    ? $digital->imagenesAdjuntasLista()
                    : [];
                $imagenesFinales = $imagenesAnteriores;

                if ($imagenesEnviadas) {
                    $imagenesValidadas = $this->normalizarYValidarImagenesSolicitadas(
                        $imagenesRaw,
                        $digital->grupo->docente,
                        $digital,
                        $imagenesAnteriores
                    );

                    $imagenesFinales = $this->copiarImagenesADefinitiva(
                        (int) $digital->id,
                        $digital->grupo->docente,
                        $imagenesValidadas,
                        $imagenesAnteriores,
                        $rutasNuevas,
                        $rutasTemporalesConsumidas,
                        $rutasHuerfanas
                    );
                }

                if ($configuracion['evaluacion_id'] !== null) {
                    $this->sincronizarEvaluacionConfigurada(
                        $digital->grupo,
                        (int) $configuracion['evaluacion_id'],
                        (string) $configuracion['titulo'],
                        $configuracion['porcentaje'],
                        $configuracion['fecha']
                    );
                }

                $preguntas = null;

                if (array_key_exists('preguntas', $datos)) {
                    $preguntas = $datos['preguntas'];
                    $this->validarPreguntasBorrador($preguntas);
                }

                $digital->fill($configuracion);

                if ($imagenesEnviadas) {
                    $digital->imagenes_adjuntas = $imagenesFinales !== [] ? $imagenesFinales : null;
                }

                $digital->save();

                if ($preguntas !== null) {
                    $preguntasCompiladas = $this->compilarEnunciadosDePreguntas($preguntas, $imagenesFinales);
                    $this->sincronizarPreguntas($digital, $preguntasCompiladas);
                }

                return $digital->fresh(['preguntas.opciones']);
            });
        } catch (QueryException $e) {
            foreach ($rutasNuevas as $rutaNueva) {
                $this->eliminarImagenDeDisco($rutaNueva);
            }

            $this->convertirConflictoDeIntegridad($e);
        } catch (Throwable $e) {
            foreach ($rutasNuevas as $rutaNueva) {
                $this->eliminarImagenDeDisco($rutaNueva);
            }

            throw $e;
        }

        foreach (array_values(array_unique(array_merge($rutasTemporalesConsumidas, $rutasHuerfanas))) as $rutaLimpiar) {
            $this->eliminarImagenDeDisco($rutaLimpiar);
        }

        return $actualizada;
    }

    /**
     * Publica un borrador de forma transaccional e idempotente.
     *
     * La huella esperada corresponde a la versión de contenido confirmada
     * por el docente. Se vuelve a calcular después de bloquear el registro
     * para impedir publicar una versión modificada por otra sesión.
     *
     * SQLite no aplica bloqueos de fila reales: las pruebas cubren la
     * secuencialidad y la idempotencia. La validación concurrente
     * definitiva debe realizarse en PostgreSQL.
     */
    public function publicar(
        EvaluacionDigital $borrador,
        string $huellaEsperada,
        ?string $tipoEventoCalendario = null
    ): EvaluacionDigital {
        if (trim($huellaEsperada) === '') {
            throw ValidationException::withMessages([
                'evaluacion' => 'La solicitud de publicación no contiene una huella de versión válida.',
            ]);
        }

        $borrador->loadMissing('grupo.docente');
        $this->autorizarGrupo($borrador->grupo);

        if (! $borrador->grupo->esEditable()) {
            throw ValidationException::withMessages([
                'periodo' => 'El período está cerrado en modo solo lectura. No se pueden publicar evaluaciones digitales.',
            ]);
        }

        $recienPublicada = false;

        try {
            $publicada = DB::transaction(function () use ($borrador, $huellaEsperada, &$recienPublicada) {
                $digital = EvaluacionDigital::query()
                    ->with('grupo.docente')
                    ->whereKey($borrador->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->autorizarGrupo($digital->grupo);

                try {
                    $huellaBloqueada = $this->huellaBorrador($digital);
                } catch (JsonException) {
                    throw ValidationException::withMessages([
                        'evaluacion' => 'No se pudo verificar la versión del borrador.',
                    ]);
                }

                if (! hash_equals($huellaEsperada, $huellaBloqueada)) {
                    throw ValidationException::withMessages([
                        'evaluacion' => 'La versión del borrador cambió antes de publicar. Vuelve a confirmar la publicación.',
                    ]);
                }

                /*
                 * Doble clic o reintento: la segunda solicitud encuentra
                 * la evaluación ya publicada y devuelve la misma, con las
                 * mismas relaciones que la primera publicación.
                 */
                if ($digital->estado === EvaluacionDigital::ESTADO_PUBLICADA) {
                    if (
                        $digital->evaluacion_id === null
                        || $digital->publicada_at === null
                    ) {
                        throw ValidationException::withMessages([
                            'evaluacion' => 'La publicación existente no tiene un vínculo válido.',
                        ]);
                    }

                    $digital->loadMissing('evaluacion');
                    $this->validarVinculoPublicacion($digital);

                    return $digital->load([
                        'preguntas.opciones',
                        'evaluacion',
                    ]);
                }

                if ($digital->estado !== EvaluacionDigital::ESTADO_BORRADOR) {
                    throw ValidationException::withMessages([
                        'evaluacion' => 'La evaluación no está en estado de borrador.',
                    ]);
                }

                $configuracion = $this->configuracionDesde(
                    [],
                    $digital
                );

                $this->validarConfiguracion($configuracion);

                $preguntas = $digital->preguntas()
                    ->with('opciones')
                    ->get();

                $this->validarPreguntasPublicacion(
                    $preguntas->toArray(),
                    $preguntas->isNotEmpty()
                );

                $this->validarContenidoPublicable(
                    $digital,
                    $preguntas->count()
                );

                if ($digital->evaluacion_id !== null) {
                    $evaluacion = Evaluacion::query()
                        ->where('grupo_id', $digital->grupo_id)
                        ->whereKey($digital->evaluacion_id)
                        ->lockForUpdate()
                        ->first();

                    if (
                        $evaluacion === null
                        || ! $this->esTipoEvaluacionCompatibleConDigital($evaluacion, (string) $digital->tipo)
                    ) {
                        throw ValidationException::withMessages([
                            'evaluacion' => 'La evaluación seleccionada no es válida para esta publicación.',
                        ]);
                    }

                    $existeOtra = EvaluacionDigital::query()
                        ->where('evaluacion_id', $evaluacion->id)
                        ->whereKeyNot($digital->id)
                        ->lockForUpdate()
                        ->first();

                    if ($existeOtra) {
                        throw ValidationException::withMessages([
                            'evaluacion' => 'La evaluación seleccionada ya tiene otra evaluación digital vinculada.',
                        ]);
                    }

                    $porcentajeFinal = $digital->porcentaje !== null
                        ? (float) $digital->porcentaje
                        : ($evaluacion->porcentaje !== null ? (float) $evaluacion->porcentaje : null);

                    if ($porcentajeFinal !== null) {
                        $porcentajeFinal = app(PonderacionService::class)->validarPorcentaje(
                            $digital->grupo,
                            $porcentajeFinal,
                            $evaluacion->id
                        );
                    }

                    $evaluacion->update([
                        'nombre' => $digital->titulo,
                        'porcentaje' => $porcentajeFinal,
                        'fecha' => $digital->fecha?->format('Y-m-d'),
                    ]);

                    $digital->evaluacion_id = $evaluacion->id;
                } elseif (
                    $digital->tipo === EvaluacionDigital::TIPO_PARCIAL
                    && $digital->parcial !== null
                ) {
                    $oficial = $this->obtenerEvaluacionOficial(
                        $digital->grupo_id,
                        $digital->parcial,
                        true
                    );

                    $existeOtra = EvaluacionDigital::query()
                        ->where('evaluacion_id', $oficial->id)
                        ->whereKeyNot($digital->id)
                        ->lockForUpdate()
                        ->first();

                    if ($existeOtra) {
                        throw ValidationException::withMessages([
                            'evaluacion' => 'Ya existe una evaluación digital para este parcial.',
                        ]);
                    }

                    $digital->evaluacion_id = $oficial->id;
                } else {
                    $evaluacion = $this->crearEvaluacionDigitalVinculada($digital);
                    $digital->evaluacion_id = $evaluacion->id;
                }

                $digital->estado = EvaluacionDigital::ESTADO_PUBLICADA;
                $digital->publicada_at = now();
                $digital->save();
                $recienPublicada = true;

                return $digital->fresh([
                    'preguntas.opciones',
                    'evaluacion',
                ]);
            });
        } catch (QueryException $e) {
            $this->convertirConflictoDeIntegridad($e);
        }

        if (
            $recienPublicada
            && self::columnaGeneradaPorIaDisponible()
            && (bool) $publicada->generada_por_ia
            && CalendarioService::tablasDisponibles()
        ) {
            $publicada->loadMissing(['grupo.docente', 'grupo.materia']);

            if ($publicada->grupo !== null && $publicada->grupo->docente !== null) {
                $registro = app(CalendarioService::class)->registrarEventoDesdePublicacionIa(
                    $publicada->grupo->docente,
                    $publicada->grupo,
                    [
                        'origen_tipo' => CalendarioEvento::ORIGEN_EVALUACION_DIGITAL_IA,
                        'origen_id' => (int) $publicada->id,
                        'tipo_seleccionado' => $tipoEventoCalendario,
                        'tipo_origen' => (string) $publicada->tipo,
                        'titulo' => (string) $publicada->titulo,
                        'descripcion' => null,
                        'fecha' => $publicada->fecha?->format('Y-m-d'),
                        'hora_inicio' => $publicada->hora_inicio
                            ? substr((string) $publicada->hora_inicio, 0, 5)
                            : '08:00',
                        'hora_fin' => $publicada->hora_fin
                            ? substr((string) $publicada->hora_fin, 0, 5)
                            : null,
                    ]
                );

                if ($registro['creado']) {
                    app(CalendarioNotificacionService::class)->notificarNuevoEventoCalendarioDocente(
                        $registro['evento'],
                        $publicada->grupo->docente
                    );
                }
            }
        }

        return $publicada;
    }

    /**
     * Huella HMAC del contenido y la configuración del borrador.
     *
     * Excluye estado, publicada_at y evaluacion_id para que la misma
     * versión de contenido siga siendo válida después de publicar y
     * permita un reintento idempotente.
     *
     * @throws JsonException
     */
    public function huellaBorrador(EvaluacionDigital $borrador): string
    {
        $borrador->loadMissing(['preguntas.opciones']);

        $preguntas = $borrador->preguntas
            ->sortBy('orden')
            ->map(function (EvaluacionDigitalPregunta $pregunta) {
                $opciones = $pregunta->opciones->sortBy('orden')->values();
                $correcta = $opciones->search(
                    fn ($opcion) => (bool) $opcion->es_correcta
                );

                $item = [
                    'enunciado' => $pregunta->enunciado,
                    'tipo' => $pregunta->tipo,
                    'opciones' => $opciones->pluck('texto')->all(),
                    'correcta' => $correcta === false ? null : $correcta,
                ];

                if (
                    self::columnaRecursoVisualDisponible()
                    && is_array($pregunta->recurso_visual)
                    && $pregunta->recurso_visual !== []
                ) {
                    $item['recurso_visual'] = $pregunta->recurso_visual;
                }

                return $item;
            })
            ->values()
            ->all();

        $payloadBorrador = [
            'id' => $borrador->id,
            'grupo_id' => $borrador->grupo_id,
            'tipo' => $borrador->tipo,
            'parcial' => $borrador->parcial,
            'porcentaje' => $borrador->porcentaje !== null
                ? round((float) $borrador->porcentaje, 2)
                : null,
            'titulo' => $borrador->titulo,
            'modalidad' => $borrador->modalidad,
            'fecha' => $borrador->fecha?->format('Y-m-d'),
            'hora_inicio' => substr((string) $borrador->hora_inicio, 0, 5),
            'hora_fin' => substr((string) $borrador->hora_fin, 0, 5),
            'archivo' => $borrador->archivo,
            'preguntas' => $preguntas,
        ];

        if (self::columnaImagenesAdjuntasDisponible()) {
            $imagenesCanonicas = array_map(
                static fn (array $img): array => [
                    'nombre' => $img['nombre'],
                    'ruta' => $img['ruta'],
                ],
                $borrador->imagenesAdjuntasLista()
            );

            if ($imagenesCanonicas !== []) {
                $payloadBorrador['imagenes_adjuntas'] = $imagenesCanonicas;
            }
        }

        $json = json_encode([
            'usuario' => Auth::id(),
            'borrador' => $payloadBorrador,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return hash_hmac(
            'sha256',
            $json,
            (string) config('app.key')
        );
    }

    /**
     * Verifica que la evaluación vinculada corresponda realmente a la
     * evaluación digital publicada. No crea ni modifica evaluaciones.
     */
    private function validarVinculoPublicacion(
        EvaluacionDigital $digital
    ): void {
        $evaluacion = $digital->evaluacion;

        if ($evaluacion === null) {
            throw ValidationException::withMessages([
                'evaluacion' => 'La publicación existente no tiene una evaluación vinculada.',
            ]);
        }

        if ((int) $evaluacion->id !== (int) $digital->evaluacion_id) {
            throw ValidationException::withMessages([
                'evaluacion' => 'El vínculo de publicación no corresponde a la evaluación cargada.',
            ]);
        }

        if ((int) $evaluacion->grupo_id !== (int) $digital->grupo_id) {
            throw ValidationException::withMessages([
                'evaluacion' => 'La evaluación vinculada no pertenece al grupo del borrador.',
            ]);
        }

        if ($digital->tipo === EvaluacionDigital::TIPO_QUIZ) {
            $porcentajeDigital = $digital->porcentaje !== null
                ? round((float) $digital->porcentaje, 2)
                : null;
            $porcentajeEvaluacion = $evaluacion->porcentaje !== null
                ? round((float) $evaluacion->porcentaje, 2)
                : null;

            if (
                ! in_array($evaluacion->tipo, ['quiz', 'personalizada', 'taller', 'proyecto', 'actividad', 'otro'], true)
                || $evaluacion->nombre !== $digital->titulo
                || $porcentajeDigital !== $porcentajeEvaluacion
            ) {
                throw ValidationException::withMessages([
                    'evaluacion' => 'La evaluación vinculada no corresponde al Quiz publicado.',
                ]);
            }

            return;
        }

        if ($digital->tipo === EvaluacionDigital::TIPO_PARCIAL) {
            if ($digital->parcial !== null) {
                $oficial = $this->obtenerEvaluacionOficial(
                    $digital->grupo_id,
                    $digital->parcial,
                    false
                );

                if (
                    (int) $evaluacion->id !== (int) $oficial->id
                    || $evaluacion->tipo !== 'parcial'
                    || $evaluacion->nombre !== $digital->parcial
                ) {
                    throw ValidationException::withMessages([
                        'evaluacion' => 'La evaluación vinculada no corresponde al Parcial publicado.',
                    ]);
                }

                return;
            }

            if (
                $evaluacion->tipo !== 'parcial'
                || $evaluacion->nombre !== $digital->titulo
            ) {
                throw ValidationException::withMessages([
                    'evaluacion' => 'La evaluación vinculada no corresponde al Parcial publicado.',
                ]);
            }

            return;
        }

        throw ValidationException::withMessages([
            'evaluacion' => 'El tipo de evaluación digital no es válido.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizarDatos(array $datos): array
    {
        $normalizados = [];

        if (array_key_exists('tipo', $datos)) {
            $normalizados['tipo'] = mb_strtolower(
                trim((string) $datos['tipo']),
                'UTF-8'
            );
        }

        if (array_key_exists('parcial', $datos)) {
            $parcial = trim((string) $datos['parcial']);

            $normalizados['parcial'] = $parcial === ''
                ? null
                : mb_strtoupper($parcial, 'UTF-8');
        }

        if (array_key_exists('evaluacion_id', $datos)) {
            $normalizados['evaluacion_id'] = ($datos['evaluacion_id'] === null || $datos['evaluacion_id'] === '')
                ? null
                : (int) $datos['evaluacion_id'];
        }

        if (array_key_exists('porcentaje', $datos)) {
            $normalizados['porcentaje'] = ($datos['porcentaje'] === null || $datos['porcentaje'] === '')
                ? null
                : round((float) $datos['porcentaje'], 2);
        }

        if (array_key_exists('titulo', $datos)) {
            $normalizados['titulo'] = trim((string) $datos['titulo']);
        }

        if (array_key_exists('modalidad', $datos)) {
            $normalizados['modalidad'] = mb_strtolower(
                trim((string) $datos['modalidad']),
                'UTF-8'
            );
        }

        if (array_key_exists('fecha', $datos)) {
            $normalizados['fecha'] = trim((string) $datos['fecha']);
        }

        foreach (['hora_inicio', 'hora_fin'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $normalizados[$campo] = $this->normalizarHora(
                    (string) $datos[$campo]
                );
            }
        }

        if (array_key_exists('archivo', $datos)) {
            $archivo = trim((string) $datos['archivo']);

            $normalizados['archivo'] = $archivo === '' ? null : $archivo;
        }

        if (array_key_exists('generada_por_ia', $datos)) {
            $normalizados['generada_por_ia'] = (bool) $datos['generada_por_ia'];
        }

        if (array_key_exists('imagenes_adjuntas', $datos)) {
            if (! is_array($datos['imagenes_adjuntas'])) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => 'Las imágenes adjuntas deben enviarse como una lista.',
                ]);
            }

            $normalizados['imagenes_adjuntas'] = $datos['imagenes_adjuntas'];
        }

        if (array_key_exists('preguntas', $datos)) {
            if (! is_array($datos['preguntas'])) {
                throw ValidationException::withMessages([
                    'preguntas' => 'Las preguntas deben enviarse como una lista.',
                ]);
            }

            $normalizados['preguntas'] = array_map(
                fn ($pregunta) => is_array($pregunta)
                    ? $this->normalizarPregunta($pregunta)
                    : $pregunta,
                $datos['preguntas']
            );
        }

        return $normalizados;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizarPregunta(array $pregunta): array
    {
        $normalizada = [
            'enunciado' => array_key_exists('enunciado', $pregunta)
                ? trim((string) $pregunta['enunciado'])
                : '',
            'tipo' => array_key_exists('tipo', $pregunta)
                ? mb_strtolower(trim((string) $pregunta['tipo']), 'UTF-8')
                : '',
            'opciones' => [],
        ];

        if (array_key_exists('recurso_visual', $pregunta)) {
            if ($pregunta['recurso_visual'] === null || $pregunta['recurso_visual'] === '') {
                $normalizada['recurso_visual'] = null;
            } elseif (is_array($pregunta['recurso_visual'])) {
                $visualNormalizado = app(VisualizacionPdfIaService::class)
                    ->normalizarEspecificacion($pregunta['recurso_visual']);

                if ($visualNormalizado === null) {
                    throw ValidationException::withMessages([
                        'preguntas' => 'El recurso visual de una pregunta no es válido o contiene elementos no permitidos.',
                    ]);
                }

                $normalizada['recurso_visual'] = $visualNormalizado;
            } else {
                throw ValidationException::withMessages([
                    'preguntas' => 'El recurso visual de cada pregunta debe tener una estructura válida.',
                ]);
            }
        }

        if (! array_key_exists('opciones', $pregunta)) {
            return $normalizada;
        }

        if (! is_array($pregunta['opciones'])) {
            throw ValidationException::withMessages([
                'preguntas' => 'Las opciones de cada pregunta deben ser una lista.',
            ]);
        }

        $normalizada['opciones'] = array_map(function ($opcion) {
            if (! is_array($opcion)) {
                return $opcion;
            }

            return [
                'texto' => array_key_exists('texto', $opcion)
                    ? trim((string) $opcion['texto'])
                    : '',
                'es_correcta' => array_key_exists('es_correcta', $opcion)
                    ? $this->normalizarEsCorrecta($opcion['es_correcta'])
                    : false,
            ];
        }, $pregunta['opciones']);

        return $normalizada;
    }

    private function normalizarEsCorrecta(mixed $valor): bool
    {
        if (is_bool($valor)) {
            return $valor;
        }

        if ($valor === 0 || $valor === '0') {
            return false;
        }

        if ($valor === 1 || $valor === '1') {
            return true;
        }

        throw ValidationException::withMessages([
            'preguntas' => 'El valor de es_correcta debe ser booleano o 0/1.',
        ]);
    }

    private function normalizarHora(string $hora): string
    {
        $hora = trim($hora);

        foreach (['H:i:s', 'H:i'] as $formato) {
            if (Carbon::hasFormat($hora, $formato)) {
                return Carbon::createFromFormat($formato, $hora)
                    ->format('H:i:s');
            }
        }

        return $hora;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function configuracionDesde(
        array $datos,
        ?EvaluacionDigital $actual
    ): array {
        return [
            'tipo' => $datos['tipo'] ?? $actual?->tipo,
            'parcial' => array_key_exists('parcial', $datos)
                ? $datos['parcial']
                : $actual?->parcial,
            'evaluacion_id' => array_key_exists('evaluacion_id', $datos)
                ? $datos['evaluacion_id']
                : $actual?->evaluacion_id,
            'porcentaje' => array_key_exists('porcentaje', $datos)
                ? $datos['porcentaje']
                : ($actual?->porcentaje !== null ? (float) $actual->porcentaje : null),
            'titulo' => $datos['titulo'] ?? $actual?->titulo,
            'modalidad' => $datos['modalidad'] ?? $actual?->modalidad,
            'fecha' => $datos['fecha'] ?? $actual?->fecha?->format('Y-m-d'),
            'hora_inicio' => $datos['hora_inicio'] ?? $actual?->hora_inicio,
            'hora_fin' => $datos['hora_fin'] ?? $actual?->hora_fin,
            'archivo' => array_key_exists('archivo', $datos)
                ? $datos['archivo']
                : $actual?->archivo,
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function validarConfiguracion(array $datos): void
    {
        $tipo = $datos['tipo'] ?? null;
        $parcial = $datos['parcial'] ?? null;

        if (! in_array($tipo, [
            EvaluacionDigital::TIPO_QUIZ,
            EvaluacionDigital::TIPO_PARCIAL,
        ], true)) {
            throw ValidationException::withMessages([
                'tipo' => 'El tipo debe ser quiz o parcial.',
            ]);
        }

        if ($tipo === EvaluacionDigital::TIPO_QUIZ && $parcial !== null) {
            throw ValidationException::withMessages([
                'parcial' => 'Un Quiz no puede tener número de parcial.',
            ]);
        }

        if (
            $tipo === EvaluacionDigital::TIPO_PARCIAL
            && $parcial !== null
            && ! in_array($parcial, EvaluacionDigital::PARCIALES, true)
        ) {
            throw ValidationException::withMessages([
                'parcial' => 'El parcial debe ser P1, P2, P3 o P4.',
            ]);
        }

        $porcentaje = $datos['porcentaje'] ?? null;

        if ($porcentaje !== null && (! is_numeric($porcentaje) || (float) $porcentaje < 0 || (float) $porcentaje > 100)) {
            throw ValidationException::withMessages([
                'porcentaje' => 'El porcentaje debe estar entre 0 % y 100 %.',
            ]);
        }

        $titulo = (string) ($datos['titulo'] ?? '');

        if ($titulo === '' || mb_strlen($titulo, 'UTF-8') > 255) {
            throw ValidationException::withMessages([
                'titulo' => 'El título es obligatorio y admite hasta 255 caracteres.',
            ]);
        }

        if (! in_array($datos['modalidad'] ?? null, [
            EvaluacionDigital::MODALIDAD_PREGUNTAS,
            EvaluacionDigital::MODALIDAD_ARCHIVO,
            EvaluacionDigital::MODALIDAD_MIXTA,
        ], true)) {
            throw ValidationException::withMessages([
                'modalidad' => 'La modalidad no es válida.',
            ]);
        }

        $fecha = $datos['fecha'] ?? '';

        if (
            ! is_string($fecha)
            || ! Carbon::hasFormat($fecha, 'Y-m-d')
        ) {
            throw ValidationException::withMessages([
                'fecha' => 'La fecha no es válida.',
            ]);
        }

        $inicio = $datos['hora_inicio'] ?? '';
        $fin = $datos['hora_fin'] ?? '';

        foreach ([
            'hora_inicio' => $inicio,
            'hora_fin' => $fin,
        ] as $campo => $hora) {
            if (! is_string($hora) || ! Carbon::hasFormat($hora, 'H:i:s')) {
                throw ValidationException::withMessages([
                    $campo => 'La hora no es válida.',
                ]);
            }
        }

        if ($fin <= $inicio) {
            throw ValidationException::withMessages([
                'hora_fin' => 'La hora final debe ser posterior a la inicial.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $configuracion
     */
    private function validarOficialParaBorrador(
        Grupo $grupo,
        array $configuracion,
        ?EvaluacionDigital $actual = null
    ): void {
        if ($configuracion['evaluacion_id'] !== null) {
            $evaluacion = Evaluacion::query()
                ->where('grupo_id', $grupo->id)
                ->whereKey($configuracion['evaluacion_id'])
                ->first();

            if (
                $evaluacion === null
                || ! $this->esTipoEvaluacionCompatibleConDigital($evaluacion, (string) $configuracion['tipo'])
            ) {
                throw ValidationException::withMessages([
                    'evaluacion_id' => 'La evaluación seleccionada no pertenece al grupo o no coincide con el tipo.',
                ]);
            }

            $yaVinculada = EvaluacionDigital::query()
                ->where('evaluacion_id', $evaluacion->id)
                ->when($actual !== null, fn ($query) => $query->whereKeyNot($actual->id))
                ->exists();

            if ($yaVinculada) {
                throw ValidationException::withMessages([
                    'evaluacion_id' => 'La evaluación seleccionada ya tiene una evaluación digital vinculada.',
                ]);
            }

            if ($configuracion['porcentaje'] !== null) {
                app(PonderacionService::class)->validarPorcentaje(
                    $grupo,
                    (float) $configuracion['porcentaje'],
                    $evaluacion->id
                );
            }

            return;
        }

        if ($configuracion['porcentaje'] !== null) {
            app(PonderacionService::class)->validarPorcentaje(
                $grupo,
                (float) $configuracion['porcentaje']
            );
        }

        if (
            $configuracion['tipo'] === EvaluacionDigital::TIPO_PARCIAL
            && $configuracion['parcial'] !== null
        ) {
            $this->obtenerEvaluacionOficial(
                $grupo->id,
                $configuracion['parcial'],
                false
            );
        }
    }

    private function esTipoEvaluacionCompatibleConDigital(
        Evaluacion $evaluacion,
        string $tipoDigital
    ): bool {
        if ($evaluacion->actividad_id !== null) {
            return false;
        }

        if ($tipoDigital === EvaluacionDigital::TIPO_PARCIAL) {
            return $evaluacion->tipo === 'parcial';
        }

        if ($tipoDigital === EvaluacionDigital::TIPO_QUIZ) {
            return in_array(
                $evaluacion->tipo,
                ['quiz', 'personalizada', 'taller', 'proyecto', 'actividad', 'otro'],
                true
            );
        }

        return false;
    }

    /**
     * @param  array<int, mixed>  $preguntas
     */
    private function validarPreguntasBorrador(array $preguntas): void
    {
        foreach ($preguntas as $pregunta) {
            if (! is_array($pregunta)) {
                throw ValidationException::withMessages([
                    'preguntas' => 'Cada pregunta debe tener una estructura válida.',
                ]);
            }

            if (! in_array($pregunta['tipo'] ?? null, [
                EvaluacionDigitalPregunta::TIPO_ORACION,
                EvaluacionDigitalPregunta::TIPO_MULTIPLE,
                EvaluacionDigitalPregunta::TIPO_VERDADERO_FALSO,
            ], true) && ($pregunta['tipo'] ?? '') !== '') {
                throw ValidationException::withMessages([
                    'preguntas' => 'El tipo de pregunta no es válido.',
                ]);
            }

            $correctas = 0;

            foreach ($pregunta['opciones'] ?? [] as $opcion) {
                if (! is_array($opcion)) {
                    throw ValidationException::withMessages([
                        'preguntas' => 'Cada opción debe tener una estructura válida.',
                    ]);
                }

                if ($opcion['es_correcta'] ?? false) {
                    $correctas++;
                }
            }

            if ($correctas > 1) {
                throw ValidationException::withMessages([
                    'preguntas' => 'Solo se permite una opción correcta por pregunta.',
                ]);
            }
        }
    }

    /**
     * @param  array<int, mixed>  $preguntas
     */
    private function validarPreguntasPublicacion(
        array $preguntas,
        bool $exigirPreguntas
    ): void {
        if ($exigirPreguntas && $preguntas === []) {
            throw ValidationException::withMessages([
                'preguntas' => 'Debes agregar al menos una pregunta.',
            ]);
        }

        foreach ($preguntas as $pregunta) {
            if (! is_array($pregunta)) {
                throw ValidationException::withMessages([
                    'preguntas' => 'Cada pregunta debe tener una estructura válida.',
                ]);
            }

            $this->validarPreguntaCompleta($pregunta);
        }
    }

    /**
     * @param  array<string, mixed>  $pregunta
     */
    private function validarPreguntaCompleta(array $pregunta): void
    {
        if (trim((string) ($pregunta['enunciado'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'preguntas' => 'El enunciado de cada pregunta es obligatorio.',
            ]);
        }

        $tipo = $pregunta['tipo'] ?? null;
        $opciones = $pregunta['opciones'] ?? [];

        if (! is_array($opciones)) {
            throw ValidationException::withMessages([
                'preguntas' => 'Las opciones deben ser una lista.',
            ]);
        }

        if ($tipo === EvaluacionDigitalPregunta::TIPO_ORACION) {
            if ($opciones !== []) {
                throw ValidationException::withMessages([
                    'preguntas' => 'Una pregunta de oración no debe tener opciones.',
                ]);
            }

            return;
        }

        if (! in_array($tipo, [
            EvaluacionDigitalPregunta::TIPO_MULTIPLE,
            EvaluacionDigitalPregunta::TIPO_VERDADERO_FALSO,
        ], true)) {
            throw ValidationException::withMessages([
                'preguntas' => 'El tipo de pregunta no es válido.',
            ]);
        }

        $cantidad = count($opciones);

        if ($tipo === EvaluacionDigitalPregunta::TIPO_MULTIPLE
            && ($cantidad < 2 || $cantidad > 6)) {
            throw ValidationException::withMessages([
                'preguntas' => 'La selección múltiple debe tener entre 2 y 6 opciones.',
            ]);
        }

        if ($tipo === EvaluacionDigitalPregunta::TIPO_VERDADERO_FALSO
            && $cantidad !== 2) {
            throw ValidationException::withMessages([
                'preguntas' => 'Verdadero/Falso debe tener exactamente dos opciones.',
            ]);
        }

        $correctas = 0;

        foreach ($opciones as $opcion) {
            if (! is_array($opcion)) {
                throw ValidationException::withMessages([
                    'preguntas' => 'Cada opción debe tener una estructura válida.',
                ]);
            }

            if (trim((string) ($opcion['texto'] ?? '')) === '') {
                throw ValidationException::withMessages([
                    'preguntas' => 'El texto de cada opción es obligatorio.',
                ]);
            }

            if ($opcion['es_correcta'] ?? false) {
                $correctas++;
            }
        }

        if ($correctas !== 1) {
            throw ValidationException::withMessages([
                'preguntas' => 'Debe haber exactamente una opción correcta.',
            ]);
        }
    }

    private function validarContenidoPublicable(
        EvaluacionDigital $digital,
        int $cantidadPreguntas
    ): void {
        $tieneArchivo = is_string($digital->archivo)
            && trim($digital->archivo) !== '';

        if ($digital->modalidad === EvaluacionDigital::MODALIDAD_PREGUNTAS) {
            if ($tieneArchivo) {
                throw ValidationException::withMessages([
                    'archivo' => 'La modalidad de preguntas no admite archivo; usa mixta.',
                ]);
            }

            if ($cantidadPreguntas === 0) {
                throw ValidationException::withMessages([
                    'preguntas' => 'Debes agregar al menos una pregunta.',
                ]);
            }
        }

        if ($digital->modalidad === EvaluacionDigital::MODALIDAD_ARCHIVO) {
            if (! $tieneArchivo) {
                throw ValidationException::withMessages([
                    'archivo' => 'La modalidad de archivo requiere un documento.',
                ]);
            }

            if ($cantidadPreguntas > 0) {
                throw ValidationException::withMessages([
                    'preguntas' => 'La modalidad de archivo no admite preguntas; usa mixta.',
                ]);
            }
        }

        if ($digital->modalidad === EvaluacionDigital::MODALIDAD_MIXTA) {
            if (! $tieneArchivo) {
                throw ValidationException::withMessages([
                    'archivo' => 'La modalidad mixta requiere un documento.',
                ]);
            }

            if ($cantidadPreguntas === 0) {
                throw ValidationException::withMessages([
                    'preguntas' => 'La modalidad mixta requiere al menos una pregunta.',
                ]);
            }
        }
    }

    private function obtenerEvaluacionOficial(
        int $grupoId,
        ?string $parcial,
        bool $bloquear
    ): Evaluacion {
        $consulta = Evaluacion::query()
            ->where('grupo_id', $grupoId)
            ->where('nombre', $parcial)
            ->where('tipo', 'parcial');

        if ($bloquear) {
            $consulta->lockForUpdate();
        }

        $oficiales = $consulta->get();

        if ($oficiales->isEmpty()) {
            throw ValidationException::withMessages([
                'parcial' => 'No existe la evaluación oficial indicada en el grupo.',
            ]);
        }

        if ($oficiales->count() > 1) {
            throw ValidationException::withMessages([
                'parcial' => 'Hay más de una evaluación oficial con ese nombre; corrígelo antes de continuar.',
            ]);
        }

        return $oficiales->first();
    }

    private function sincronizarEvaluacionConfigurada(
        Grupo $grupo,
        int $evaluacionId,
        string $titulo,
        ?float $porcentaje,
        ?string $fecha
    ): void {
        $evaluacion = Evaluacion::query()
            ->where('grupo_id', $grupo->id)
            ->whereKey($evaluacionId)
            ->lockForUpdate()
            ->firstOrFail();

        $porcentajeFinal = $porcentaje !== null
            ? app(PonderacionService::class)->validarPorcentaje($grupo, $porcentaje, $evaluacion->id)
            : ($evaluacion->porcentaje !== null ? (float) $evaluacion->porcentaje : null);

        $evaluacion->update([
            'nombre' => $titulo,
            'porcentaje' => $porcentajeFinal,
            'fecha' => $fecha,
        ]);
    }

    private function crearEvaluacionDigitalVinculada(
        EvaluacionDigital $digital
    ): Evaluacion {
        $porcentaje = $digital->porcentaje !== null
            ? app(PonderacionService::class)->validarPorcentaje(
                $digital->grupo,
                (float) $digital->porcentaje
            )
            : null;

        return Evaluacion::create([
            'grupo_id' => $digital->grupo_id,
            'nombre' => $digital->titulo,
            'tipo' => $digital->tipo,
            'porcentaje' => $porcentaje,
            'fecha' => $digital->fecha?->format('Y-m-d'),
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $preguntas
     */
    private function sincronizarPreguntas(
        EvaluacionDigital $digital,
        array $preguntas
    ): void {
        $digital->preguntas()->delete();
        $guardarVisual = self::columnaRecursoVisualDisponible();

        foreach ($preguntas as $indice => $datosPregunta) {
            $atributosPregunta = [
                'orden' => $indice + 1,
                'enunciado' => $datosPregunta['enunciado'],
                'tipo' => $datosPregunta['tipo'],
            ];

            if ($guardarVisual) {
                $atributosPregunta['recurso_visual'] = $datosPregunta['recurso_visual'] ?? null;
            }

            $pregunta = $digital->preguntas()->create($atributosPregunta);

            $opcionCorrectaId = null;

            foreach ($datosPregunta['opciones'] as $indiceOpcion => $datosOpcion) {
                /*
                 * Se insertan todas como incorrectas y la correcta se
                 * marca al final. Así el índice único parcial no entra
                 * en conflicto al reemplazar opciones de un borrador.
                 */
                $opcion = $pregunta->opciones()->create([
                    'texto' => $datosOpcion['texto'],
                    'es_correcta' => false,
                    'orden' => $indiceOpcion + 1,
                ]);

                if (
                    $opcionCorrectaId === null
                    && ($datosOpcion['es_correcta'] ?? false)
                ) {
                    $opcionCorrectaId = $opcion->id;
                }
            }

            if ($opcionCorrectaId !== null) {
                EvaluacionDigitalOpcion::query()
                    ->whereKey($opcionCorrectaId)
                    ->update(['es_correcta' => true]);
            }
        }
    }

    private function autorizarGrupo(Grupo $grupo): void
    {
        $grupo->loadMissing('docente');

        if (
            ! $grupo->docente
            || (int) $grupo->docente->user_id !== (int) Auth::id()
        ) {
            throw new AuthorizationException(
                'No tienes permiso para administrar este grupo.'
            );
        }
    }

    private function convertirConflictoDeIntegridad(QueryException $e): never
    {
        if ($this->esConflictoDeIntegridad($e)) {
            throw ValidationException::withMessages([
                'evaluacion' => 'La evaluación ya fue publicada o existe un conflicto de integridad.',
            ]);
        }

        throw $e;
    }

    private function esConflictoDeIntegridad(QueryException $e): bool
    {
        $codigo = (string) $e->getCode();
        $mensaje = mb_strtolower($e->getMessage(), 'UTF-8');

        return in_array($codigo, ['23000', '23505'], true)
            || str_contains($mensaje, 'unique')
            || str_contains($mensaje, 'duplicate');
    }

    /**
     * @param  array<int, array<string, mixed>>  $imagenes
     * @return array<string, true>
     */
    private function extraerMapaClavesImagenes(array $imagenes): array
    {
        $validas = [];

        foreach ($imagenes as $item) {
            if (! is_array($item)) {
                continue;
            }

            $clave = mb_strtolower(trim((string) ($item['nombre'] ?? $item['clave'] ?? '')), 'UTF-8');

            if (preg_match('/^img\d+$/', $clave) === 1) {
                $validas[$clave] = true;
            }
        }

        return $validas;
    }

    /**
     * @param  array<int, array<string, mixed>>  $preguntas
     * @param  array<int, array<string, mixed>>  $imagenes
     * @return array<int, array<string, mixed>>
     */
    private function compilarEnunciadosDePreguntas(array $preguntas, array $imagenes): array
    {
        return array_map(function (array $pregunta) use ($imagenes): array {
            if (isset($pregunta['enunciado']) && is_string($pregunta['enunciado'])) {
                $pregunta['enunciado'] = $this->compilarEnunciadoConImagenes($pregunta['enunciado'], $imagenes);
            }

            return $pregunta;
        }, $preguntas);
    }

    /**
     * @param  array<string, mixed>  $info
     */
    private function resolverDataUriImagenEvaluacion(array $info, bool $paraPdf, bool $gdDisponible): ?string
    {
        if (
            ! $paraPdf
            && is_string($info['preview_data_uri'] ?? null)
            && str_starts_with($info['preview_data_uri'], 'data:image/')
        ) {
            return $info['preview_data_uri'];
        }

        $ruta = trim((string) ($info['ruta'] ?? ''));

        if (! self::esRutaImagenValida($ruta) || ! Storage::disk('local')->exists($ruta)) {
            return null;
        }

        $bytes = Storage::disk('local')->get($ruta);

        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        $infoImagen = @getimagesizefromstring($bytes);

        if (! is_array($infoImagen) || ! isset($infoImagen[2])) {
            return null;
        }

        $mime = match ($infoImagen[2]) {
            IMAGETYPE_JPEG => 'image/jpeg',
            IMAGETYPE_PNG => (! $paraPdf || $gdDisponible) ? 'image/png' : null,
            default => null,
        };

        if ($mime === null) {
            return null;
        }

        return "data:{$mime};base64,".base64_encode($bytes);
    }

    /**
     * @param  array<int, mixed>  $imagenesRaw
     * @param  array<int, array<string, mixed>>  $imagenesAnteriores
     * @return array<int, array{nombre: string, ruta: string, mime: string, nombre_original: string, tamano_bytes: int}>
     */
    private function normalizarYValidarImagenesSolicitadas(
        array $imagenesRaw,
        Docente $docente,
        ?EvaluacionDigital $evaluacion,
        array $imagenesAnteriores
    ): array {
        if (count($imagenesRaw) > self::MAX_IMAGENES_POR_EVALUACION) {
            throw ValidationException::withMessages([
                'imagenes_adjuntas' => 'Puedes adjuntar como máximo '.self::MAX_IMAGENES_POR_EVALUACION.' imágenes por evaluación.',
            ]);
        }

        $rutasAnterioresValidas = [];

        if ($evaluacion !== null) {
            foreach ($imagenesAnteriores as $anterior) {
                $rutaAnterior = trim((string) ($anterior['ruta'] ?? ''));

                if (
                    self::esRutaImagenDeEvaluacion($rutaAnterior, (int) $evaluacion->id)
                    || self::esRutaImagenValida($rutaAnterior)
                ) {
                    $rutasAnterioresValidas[$rutaAnterior] = true;
                }
            }
        }

        $validadas = [];
        $nombresVistos = [];

        foreach ($imagenesRaw as $item) {
            if (! is_array($item)) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => 'Una de las imágenes adjuntas tiene un formato inválido.',
                ]);
            }

            $nombre = mb_strtolower(trim((string) ($item['nombre'] ?? $item['clave'] ?? '')), 'UTF-8');
            $ruta = trim((string) ($item['ruta'] ?? ''));

            if (preg_match('/^img\d+$/', $nombre) !== 1 || isset($nombresVistos[$nombre])) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => 'Una de las imágenes adjuntas tiene un identificador inválido o duplicado.',
                ]);
            }

            $esTemporalPropia = self::esRutaImagenTemporalDeDocente($ruta, (int) $docente->id);
            $esExistentePropia = $evaluacion !== null
                && isset($rutasAnterioresValidas[$ruta])
                && (
                    self::esRutaImagenDeEvaluacion($ruta, (int) $evaluacion->id)
                    || self::esRutaImagenValida($ruta)
                );

            if (! $esTemporalPropia && ! $esExistentePropia) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => 'Una de las imágenes adjuntas no es válida o no pertenece al docente autenticado.',
                ]);
            }

            if (! Storage::disk('local')->exists($ruta)) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => "La imagen {$nombre} ya no está disponible en el servidor. Súbela nuevamente.",
                ]);
            }

            $bytes = Storage::disk('local')->get($ruta);
            $infoImagen = is_string($bytes) && $bytes !== '' ? @getimagesizefromstring($bytes) : false;

            if (! is_array($infoImagen) || ! isset($infoImagen[2])) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => "El archivo de la imagen {$nombre} no corresponde a una imagen válida.",
                ]);
            }

            $mime = match ($infoImagen[2]) {
                IMAGETYPE_JPEG => 'image/jpeg',
                IMAGETYPE_PNG => extension_loaded('gd') ? 'image/png' : null,
                default => null,
            };

            if ($mime === null) {
                throw ValidationException::withMessages([
                    'imagenes_adjuntas' => "El formato de la imagen {$nombre} no es compatible.",
                ]);
            }

            $nombreOriginal = trim((string) ($item['nombre_original'] ?? ''));
            $nombresVistos[$nombre] = true;

            $validadas[] = [
                'nombre' => $nombre,
                'ruta' => $ruta,
                'mime' => $mime,
                'nombre_original' => $nombreOriginal !== '' ? mb_substr($nombreOriginal, 0, 180, 'UTF-8') : basename($ruta),
                'tamano_bytes' => strlen((string) $bytes),
            ];
        }

        return $validadas;
    }

    /**
     * @param  array<int, array{nombre: string, ruta: string, mime: string, nombre_original: string, tamano_bytes: int}>  $validadas
     * @param  array<int, array<string, mixed>>  $imagenesAnteriores
     * @param  array<int, string>  $rutasNuevas
     * @param  array<int, string>  $rutasTemporalesConsumidas
     * @param  array<int, string>  $rutasHuerfanas
     * @return array<int, array{nombre: string, ruta: string, mime: string, nombre_original: string, tamano_bytes: int}>
     */
    private function copiarImagenesADefinitiva(
        int $evaluacionId,
        Docente $docente,
        array $validadas,
        array $imagenesAnteriores,
        array &$rutasNuevas,
        array &$rutasTemporalesConsumidas,
        array &$rutasHuerfanas
    ): array {
        $consolidadas = [];
        $rutasConservadas = [];

        foreach ($validadas as $img) {
            $rutaActual = $img['ruta'];

            if (self::esRutaImagenTemporalDeDocente($rutaActual, (int) $docente->id)) {
                $ext = $img['mime'] === 'image/png' ? 'png' : 'jpg';
                $uuid = (string) Str::uuid();
                $rutaDefinitiva = self::CARPETA_IMAGENES."/evaluacion-{$evaluacionId}/{$img['nombre']}-{$uuid}.{$ext}";
                $bytes = Storage::disk('local')->get($rutaActual);

                if (! is_string($bytes) || $bytes === '') {
                    throw ValidationException::withMessages([
                        'imagenes_adjuntas' => "No se pudo leer la imagen {$img['nombre']} al guardar la evaluación.",
                    ]);
                }

                Storage::disk('local')->put($rutaDefinitiva, $bytes);
                $rutasNuevas[] = $rutaDefinitiva;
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

    private function eliminarImagenDeDisco(?string $ruta): void
    {
        if (! self::esRutaImagenValida($ruta)) {
            return;
        }

        Storage::disk('local')->delete((string) $ruta);
    }
}
