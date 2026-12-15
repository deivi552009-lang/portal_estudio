<?php

namespace App\Services\Ia;

use App\Models\Docente;
use App\Models\GuiaEstudio;
use App\Models\GuiaEstudioTemario;
use App\Models\IaConversacion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TemarioGuiaEstudioService
{
    public const EXTENSIONES_DOCUMENTO_ELEGIBLES = ['pdf', 'docx', 'pptx', 'txt'];

    public const EXTENSIONES_VIDEO_BLOQUEADAS = ['mp4', 'mov', 'avi', 'mkv', 'webm', 'wmv', 'm4v'];

    public const MAX_UNIDADES = 24;

    public const MAX_TEMAS_POR_UNIDAD = 15;

    public const MAX_RESUMEN_CARACTERES = 500;

    public const MAX_ENFOQUE_CARACTERES = 200;

    /**
     * Determina si la guía tiene un documento adjunto compatible con la generación de temarios por IA.
     * Rechaza videos (archivos de video o enlaces externos de video/web) y guías sin documento adjunto.
     *
     * @return array{elegible: bool, motivo: ?string}
     */
    public function esGuiaElegibleParaTemarioIa(GuiaEstudio $guia): array
    {
        if (! $guia->tieneArchivo()) {
            return [
                'elegible' => false,
                'motivo' => 'La generación de temarios con el asistente solo está disponible para documentos (PDF, DOCX, PPTX o TXT), no para videos ni guías sin documento adjunto.',
            ];
        }

        $extension = $this->resolverExtensionArchivo($guia);

        if (in_array($extension, self::EXTENSIONES_VIDEO_BLOQUEADAS, true)) {
            return [
                'elegible' => false,
                'motivo' => "El archivo adjunto (.{$extension}) corresponde a un video. La generación de temarios con el asistente solo está disponible para documentos (PDF, DOCX, PPTX o TXT), no para videos.",
            ];
        }

        if (! in_array($extension, self::EXTENSIONES_DOCUMENTO_ELEGIBLES, true)) {
            $extEtiqueta = $extension !== '' ? ".{$extension}" : 'indicado';

            return [
                'elegible' => false,
                'motivo' => "El formato {$extEtiqueta} no es compatible para generar temarios con el asistente. Solo se admiten documentos (PDF, DOCX, PPTX o TXT) y no videos.",
            ];
        }

        return [
            'elegible' => true,
            'motivo' => null,
        ];
    }

    /**
     * Guarda o reemplaza el temario generado por IA para una guía de estudio tipo documento.
     *
     * @param  array<int, array<string, mixed>>  $unidadesRaw
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function guardarTemarioDesdeIa(
        Docente $docente,
        GuiaEstudio $guia,
        array $unidadesRaw,
        ?string $resumen = null,
        ?string $enfoque = null,
        ?IaConversacion $conversacion = null,
    ): GuiaEstudioTemario {
        $this->autorizarPropiedad($docente, $guia, $conversacion);

        $elegibilidad = $this->esGuiaElegibleParaTemarioIa($guia);

        if (! $elegibilidad['elegible']) {
            throw ValidationException::withMessages([
                'guia_estudio_id' => $elegibilidad['motivo'] ?? 'La guía seleccionada no es elegible para generar temario con IA.',
            ]);
        }

        $resumenLimpio = $this->normalizarCadenaOpcional($resumen, self::MAX_RESUMEN_CARACTERES, 'resumen');
        $enfoqueLimpio = $this->normalizarCadenaOpcional($enfoque, self::MAX_ENFOQUE_CARACTERES, 'enfoque');
        $datosUnidades = $this->normalizarYValidarUnidades($unidadesRaw);

        return DB::transaction(function () use (
            $docente,
            $guia,
            $conversacion,
            $resumenLimpio,
            $enfoqueLimpio,
            $datosUnidades,
        ): GuiaEstudioTemario {
            return GuiaEstudioTemario::query()->updateOrCreate(
                ['guia_estudio_id' => $guia->id],
                [
                    'docente_id' => $docente->id,
                    'conversacion_id' => $conversacion?->id,
                    'resumen' => $resumenLimpio,
                    'enfoque' => $enfoqueLimpio,
                    'unidades' => $datosUnidades['unidades'],
                    'unidades_count' => $datosUnidades['unidades_count'],
                    'temas_count' => $datosUnidades['temas_count'],
                    'horas_estimadas' => $datosUnidades['horas_estimadas'],
                    'generado_por_ia' => true,
                    'generado_at' => now(),
                ]
            );
        });
    }

    /**
     * Actualiza manualmente el temario desde la vista docente de Guías de Estudio.
     *
     * @param  array<int, array<string, mixed>>  $unidadesRaw
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function actualizarTemarioDocente(
        Docente $docente,
        GuiaEstudio $guia,
        array $unidadesRaw,
        ?string $resumen = null,
    ): GuiaEstudioTemario {
        $this->autorizarPropiedad($docente, $guia);

        $resumenLimpio = $this->normalizarCadenaOpcional($resumen, self::MAX_RESUMEN_CARACTERES, 'resumen');
        $datosUnidades = $this->normalizarYValidarUnidades($unidadesRaw);

        return DB::transaction(function () use ($docente, $guia, $resumenLimpio, $datosUnidades): GuiaEstudioTemario {
            $existente = GuiaEstudioTemario::query()
                ->where('guia_estudio_id', $guia->id)
                ->lockForUpdate()
                ->first();

            return GuiaEstudioTemario::query()->updateOrCreate(
                ['guia_estudio_id' => $guia->id],
                [
                    'docente_id' => $docente->id,
                    'conversacion_id' => $existente?->conversacion_id,
                    'resumen' => $resumenLimpio,
                    'enfoque' => $existente?->enfoque,
                    'unidades' => $datosUnidades['unidades'],
                    'unidades_count' => $datosUnidades['unidades_count'],
                    'temas_count' => $datosUnidades['temas_count'],
                    'horas_estimadas' => $datosUnidades['horas_estimadas'],
                    'generado_por_ia' => $existente?->generado_por_ia ?? false,
                    'generado_at' => $existente?->generado_at,
                ]
            );
        });
    }

    /**
     * Alterna el estado completado de una unidad del temario perteneciente al docente.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function alternarUnidadCompletada(
        Docente $docente,
        GuiaEstudio $guia,
        int $numeroUnidad,
    ): GuiaEstudioTemario {
        $this->autorizarPropiedad($docente, $guia);

        return DB::transaction(function () use ($guia, $numeroUnidad): GuiaEstudioTemario {
            $temario = GuiaEstudioTemario::query()
                ->where('guia_estudio_id', $guia->id)
                ->lockForUpdate()
                ->first();

            if ($temario === null) {
                throw ValidationException::withMessages([
                    'temario' => 'Esta guía de estudio aún no tiene un temario guardado.',
                ]);
            }

            $unidades = is_array($temario->unidades) ? array_values($temario->unidades) : [];
            $encontrada = false;

            foreach ($unidades as $indice => $unidad) {
                if (! is_array($unidad)) {
                    continue;
                }

                $numero = (int) ($unidad['numero'] ?? ($indice + 1));

                if ($numero === $numeroUnidad) {
                    $unidades[$indice]['completado'] = ! (bool) ($unidad['completado'] ?? false);
                    $encontrada = true;

                    break;
                }
            }

            if (! $encontrada) {
                throw ValidationException::withMessages([
                    'unidad' => 'La unidad seleccionada no existe en el temario.',
                ]);
            }

            $temario->forceFill([
                'unidades' => $unidades,
            ])->save();

            return $temario;
        });
    }

    public function urlTemario(GuiaEstudio $guia): string
    {
        return route('docente.guias-estudio.temario', $guia);
    }

    public function rutaRelativaTemario(GuiaEstudio $guia): string
    {
        return "/docente/guias-estudio/{$guia->id}/temario";
    }

    /**
     * @throws AuthorizationException
     */
    private function autorizarPropiedad(
        Docente $docente,
        GuiaEstudio $guia,
        ?IaConversacion $conversacion = null,
    ): void {
        $guia->loadMissing('grupo');

        if (
            (int) $guia->docente_id !== (int) $docente->id
            || ($guia->grupo !== null && (int) $guia->grupo->docente_id !== (int) $docente->id)
        ) {
            throw new AuthorizationException('No tienes autorización para gestionar el temario de esta guía de estudio.');
        }

        if ($conversacion !== null && (int) $conversacion->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('La conversación indicada no pertenece al docente autenticado.');
        }
    }

    private function resolverExtensionArchivo(GuiaEstudio $guia): string
    {
        $desdeRuta = mb_strtolower(trim((string) pathinfo((string) $guia->archivo, PATHINFO_EXTENSION)), 'UTF-8');

        if ($desdeRuta !== '') {
            return $desdeRuta;
        }

        return mb_strtolower(trim((string) $guia->archivo_extension), 'UTF-8');
    }

    /**
     * @throws ValidationException
     */
    private function normalizarCadenaOpcional(?string $valor, int $maxLongitud, string $campo): ?string
    {
        if ($valor === null) {
            return null;
        }

        $limpio = trim($valor);

        if ($limpio === '') {
            return null;
        }

        if (mb_strlen($limpio, 'UTF-8') > $maxLongitud) {
            throw ValidationException::withMessages([
                $campo => "El campo {$campo} no puede superar los {$maxLongitud} caracteres.",
            ]);
        }

        return $limpio;
    }

    /**
     * @param  array<int, array<string, mixed>>  $unidadesRaw
     * @return array{
     *     unidades: array<int, array{numero: int, titulo: string, duracion_horas: ?int, temas: array<int, string>, completado: bool}>,
     *     unidades_count: int,
     *     temas_count: int,
     *     horas_estimadas: ?int
     * }
     *
     * @throws ValidationException
     */
    private function normalizarYValidarUnidades(array $unidadesRaw): array
    {
        if ($unidadesRaw === []) {
            throw ValidationException::withMessages([
                'unidades' => 'El temario debe incluir entre 1 y '.self::MAX_UNIDADES.' unidades.',
            ]);
        }

        if (count($unidadesRaw) > self::MAX_UNIDADES) {
            throw ValidationException::withMessages([
                'unidades' => 'El temario admite como máximo '.self::MAX_UNIDADES.' unidades.',
            ]);
        }

        $unidadesNormalizadas = [];
        $temasTotal = 0;
        $horasTotal = 0;
        $tieneAlgunaHora = false;

        foreach (array_values($unidadesRaw) as $indice => $item) {
            $numeroUnidad = $indice + 1;

            if (! is_array($item)) {
                throw ValidationException::withMessages([
                    "unidades.{$indice}" => "La unidad {$numeroUnidad} debe tener una estructura válida.",
                ]);
            }

            $tituloRaw = $item['titulo'] ?? null;

            if (! is_string($tituloRaw)) {
                throw ValidationException::withMessages([
                    "unidades.{$indice}.titulo" => "El título de la unidad {$numeroUnidad} es obligatorio.",
                ]);
            }

            $titulo = trim($tituloRaw);

            if ($titulo === '' || mb_strlen($titulo, 'UTF-8') > 180) {
                throw ValidationException::withMessages([
                    "unidades.{$indice}.titulo" => "El título de la unidad {$numeroUnidad} debe tener entre 1 y 180 caracteres.",
                ]);
            }

            $duracionHoras = $this->parsearDuracionHoras($item['duracion_horas'] ?? null, $indice, $numeroUnidad);
            $temas = $this->normalizarTemasUnidad($item['temas'] ?? null, $indice, $numeroUnidad);
            $completado = array_key_exists('completado', $item)
                ? (bool) filter_var($item['completado'], FILTER_VALIDATE_BOOLEAN)
                : false;

            $unidadesNormalizadas[] = [
                'numero' => $numeroUnidad,
                'titulo' => $titulo,
                'duracion_horas' => $duracionHoras,
                'temas' => $temas,
                'completado' => $completado,
            ];

            $temasTotal += count($temas);

            if ($duracionHoras !== null) {
                $horasTotal += $duracionHoras;
                $tieneAlgunaHora = true;
            }
        }

        return [
            'unidades' => $unidadesNormalizadas,
            'unidades_count' => count($unidadesNormalizadas),
            'temas_count' => $temasTotal,
            'horas_estimadas' => $tieneAlgunaHora ? $horasTotal : null,
        ];
    }

    /**
     * @throws ValidationException
     */
    private function parsearDuracionHoras(mixed $valor, int $indice, int $numeroUnidad): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (
            is_bool($valor)
            || (! is_int($valor) && ! (is_string($valor) && preg_match('/^-?\d+$/', trim($valor)) === 1))
        ) {
            throw ValidationException::withMessages([
                "unidades.{$indice}.duracion_horas" => "La duración en horas de la unidad {$numeroUnidad} debe ser un número entero entre 1 y 200.",
            ]);
        }

        $horas = (int) $valor;

        if ($horas < 1 || $horas > 200) {
            throw ValidationException::withMessages([
                "unidades.{$indice}.duracion_horas" => "La duración en horas de la unidad {$numeroUnidad} debe estar entre 1 y 200.",
            ]);
        }

        return $horas;
    }

    /**
     * @return array<int, string>
     *
     * @throws ValidationException
     */
    private function normalizarTemasUnidad(mixed $temasRaw, int $indice, int $numeroUnidad): array
    {
        if (! is_array($temasRaw) || $temasRaw === []) {
            throw ValidationException::withMessages([
                "unidades.{$indice}.temas" => "La unidad {$numeroUnidad} debe incluir entre 1 y ".self::MAX_TEMAS_POR_UNIDAD.' temas.',
            ]);
        }

        if (count($temasRaw) > self::MAX_TEMAS_POR_UNIDAD) {
            throw ValidationException::withMessages([
                "unidades.{$indice}.temas" => "La unidad {$numeroUnidad} admite como máximo ".self::MAX_TEMAS_POR_UNIDAD.' temas.',
            ]);
        }

        $temasLimpios = [];

        foreach (array_values($temasRaw) as $temaIndice => $temaValor) {
            if (! is_string($temaValor)) {
                throw ValidationException::withMessages([
                    "unidades.{$indice}.temas.{$temaIndice}" => "Cada tema de la unidad {$numeroUnidad} debe ser texto válido.",
                ]);
            }

            $tema = trim($temaValor);

            if ($tema === '' || mb_strlen($tema, 'UTF-8') > 240) {
                throw ValidationException::withMessages([
                    "unidades.{$indice}.temas.{$temaIndice}" => "Cada tema de la unidad {$numeroUnidad} debe tener entre 1 y 240 caracteres.",
                ]);
            }

            $temasLimpios[] = $tema;
        }

        return $temasLimpios;
    }
}
