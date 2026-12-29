<?php

namespace App\Services;

use App\Models\CalendarioEvento;
use App\Models\CalendarioNotificacion;
use App\Models\Calificacion;
use App\Models\Docente;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\Periodo;
use App\Models\PeriodoCierreActa;
use App\Models\Programa;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PeriodoService
{
    public const ZONA_HORARIA = 'America/Bogota';

    /**
     * @var array<string, bool>
     */
    private static array $tablaDisponibleCache = [];

    public static function tablaDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('periodos');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:periodos";

        if (self::$tablaDisponibleCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$tablaDisponibleCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable('periodos');

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$tablaDisponibleCache[$clave] = true;
        }

        return $existe;
    }

    public static function tablaActasCierreDisponible(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('periodo_cierre_actas');
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:periodo_cierre_actas";

        if (self::$tablaDisponibleCache[$clave] ?? false) {
            return true;
        }

        if (Cache::get($clave) === true) {
            self::$tablaDisponibleCache[$clave] = true;

            return true;
        }

        $existe = Schema::hasTable('periodo_cierre_actas');

        if ($existe) {
            Cache::put($clave, true, now()->addHours(12));
            self::$tablaDisponibleCache[$clave] = true;
        }

        return $existe;
    }

    public static function resetCacheTablas(): void
    {
        self::$tablaDisponibleCache = [];

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');

        Cache::forget("schema_has_table:{$connection}:{$schema}:periodos");
        Cache::forget("schema_has_table:{$connection}:{$schema}:periodo_cierre_actas");
    }

    /**
     * Retorna los 4 bloques estables de reglas por defecto en snake_case.
     *
     * @return array{
     *     academico: array<string, mixed>,
     *     asistencia_horas: array<string, mixed>,
     *     inscripcion_cartera: array<string, mixed>,
     *     notificaciones: array<string, mixed>
     * }
     */
    public function reglasPorDefecto(
        string $tipoCiclo,
        ?string $tipoHoras = null,
        ?int $institucionId = null,
        bool $tieneMatriculaExtraordinaria = false,
        bool $esInscripcionContinua = false
    ): array {
        $esCorto = in_array($tipoCiclo, [Periodo::TIPO_TRIMESTRAL, Periodo::TIPO_CUATRIMESTRAL], true);
        $esCursoCorto = $tipoCiclo === Periodo::TIPO_CURSOS_CORTOS;
        $esIntensivo = $esCursoCorto && $tipoHoras === Periodo::HORAS_INTENSIVAS;
        $esFlexible = $esCursoCorto && $tipoHoras === Periodo::HORAS_FLEXIBLES;

        return [
            'academico' => [
                'nota_minima_aprobatoria' => 3.0,
                'permitir_nivelaciones_docente' => true,
                'bloquear_matricula_por_reprobadas' => true,
                'max_materias_reprobadas_permitidas' => 0,
                'dias_tolerancia_registro_notas' => $esCorto ? 3 : 5,
                'dias_plazo_nivelaciones' => $esCorto ? 5 : 10,
                'editar_notas_tras_cierre_con_aval_admin' => false,
                'promocion_automatica_semestre' => true,
                'esquema_cortes' => $tipoCiclo === Periodo::TIPO_ANUAL_MODULAR ? '4_periodos' : '4_cortes',
                'exigir_aprobacion_modulo_anterior' => true,
                'criterio_aprobacion_curso' => 'nota_y_asistencia',
            ],
            'asistencia_horas' => [
                'exigir_asistencia_minima' => $esIntensivo,
                'porcentaje_asistencia_minima' => ($esCorto || $esCursoCorto) ? 80 : 75,
                'registrar_duracion_horas_sesion' => true,
                'completar_por_horas_pactadas' => $esFlexible,
            ],
            'inscripcion_cartera' => [
                'bloquear_matricula_por_mora' => true,
                'mora_maxima_permitida_cop' => 0,
                'aplicar_recargo_matricula_extemporanea' => false,
                'porcentaje_recargo_matricula_extemporanea' => 10,
                'permitir_ingreso_cualquier_fecha' => true,
                'regla_cobro_ingreso_tarde' => 'tarifa_completa',
                'cupo_maximo_grupo' => 25,
                'cerrar_inscripciones_al_agotar_cupos' => true,
                'permitir_inscripcion_extemporanea_sin_autorizacion' => false,
            ],
            'notificaciones' => [
                'alertas_automaticas_inasistencia_y_mora' => true,
            ],
        ];
    }

    /**
     * Combina las reglas por defecto con las guardadas en el período garantizando los 4 bloques y sus tipos.
     *
     * @return array{
     *     academico: array<string, mixed>,
     *     asistencia_horas: array<string, mixed>,
     *     inscripcion_cartera: array<string, mixed>,
     *     notificaciones: array<string, mixed>
     * }
     */
    public function normalizarReglasParaModal(Periodo $periodo): array
    {
        $defaults = $this->reglasPorDefecto(
            (string) $periodo->tipo_ciclo,
            $periodo->tipo_horas !== null ? (string) $periodo->tipo_horas : null,
            $periodo->institucion_id !== null ? (int) $periodo->institucion_id : null,
            $periodo->tieneMatriculaExtraordinariaConfigurada(),
            $periodo->esInscripcionContinua()
        );

        $guardadas = is_array($periodo->configuracion_reglas) ? $periodo->configuracion_reglas : [];
        $esquema = $this->esquemaTiposReglas();
        $normalizadas = [];

        foreach ($defaults as $bloque => $campos) {
            $bloqueGuardado = isset($guardadas[$bloque]) && is_array($guardadas[$bloque])
                ? $guardadas[$bloque]
                : [];

            $normalizadas[$bloque] = [];

            foreach ($campos as $clave => $defecto) {
                $valor = array_key_exists($clave, $bloqueGuardado) && $bloqueGuardado[$clave] !== null
                    ? $bloqueGuardado[$clave]
                    : $defecto;

                $tipo = $esquema[$bloque][$clave] ?? 'string';
                $normalizadas[$bloque][$clave] = $this->convertirValorRegla($valor, $tipo, $defecto);
            }
        }

        if (! $periodo->esModoInstitucion()) {
            $normalizadas['academico']['editar_notas_tras_cierre_con_aval_admin'] = false;
        }

        return $normalizadas;
    }

    /**
     * Valida y guarda las reglas del período conservando siempre los 4 bloques estables.
     *
     * @param  array<string, mixed>  $entrada
     *
     * @throws ValidationException
     */
    public function guardarReglas(Docente $docente, int $periodoId, array $entrada): Periodo
    {
        $periodo = Periodo::query()
            ->delDocente((int) $docente->id)
            ->findOrFail($periodoId);

        $datos = $this->prepararEntradaReglasParaValidar($entrada);

        $reglas = [
            'academico.nota_minima_aprobatoria' => ['required', 'numeric', 'min:0', 'max:5'],
            'academico.permitir_nivelaciones_docente' => ['boolean'],
            'inscripcion_cartera.bloquear_matricula_por_mora' => ['boolean'],
            'inscripcion_cartera.mora_maxima_permitida_cop' => ['required', 'integer', 'min:0'],
            'notificaciones.alertas_automaticas_inasistencia_y_mora' => ['boolean'],
        ];

        $tipoCiclo = (string) $periodo->tipo_ciclo;

        if (in_array($tipoCiclo, [
            Periodo::TIPO_SEMESTRAL,
            Periodo::TIPO_TRIMESTRAL,
            Periodo::TIPO_CUATRIMESTRAL,
        ], true)) {
            $reglas['academico.bloquear_matricula_por_reprobadas'] = ['boolean'];
            $reglas['academico.max_materias_reprobadas_permitidas'] = ['required', 'integer', 'min:0'];
            $reglas['academico.dias_tolerancia_registro_notas'] = ['required', 'integer', 'min:0'];
            $reglas['academico.dias_plazo_nivelaciones'] = ['required', 'integer', 'min:0'];
            $reglas['academico.promocion_automatica_semestre'] = ['boolean'];
            $reglas['asistencia_horas.exigir_asistencia_minima'] = ['boolean'];
            $reglas['asistencia_horas.porcentaje_asistencia_minima'] = ['required', 'numeric', 'min:0', 'max:100'];

            if ($periodo->esModoInstitucion()) {
                $reglas['academico.editar_notas_tras_cierre_con_aval_admin'] = ['boolean'];
            }

            if (in_array($tipoCiclo, [Periodo::TIPO_TRIMESTRAL, Periodo::TIPO_CUATRIMESTRAL], true)) {
                $reglas['academico.esquema_cortes'] = ['required', Rule::in(['4_cortes', '3_cortes', '2_cortes'])];
            }

            if ($periodo->tieneMatriculaExtraordinariaConfigurada()) {
                $reglas['inscripcion_cartera.aplicar_recargo_matricula_extemporanea'] = ['boolean'];
                $reglas['inscripcion_cartera.porcentaje_recargo_matricula_extemporanea'] = ['required', 'numeric', 'min:0', 'max:100'];
            }
        } elseif ($tipoCiclo === Periodo::TIPO_ANUAL_MODULAR) {
            $reglas['academico.esquema_cortes'] = ['required', Rule::in(['1_corte', '3_trimestres', '4_periodos'])];
            $reglas['academico.exigir_aprobacion_modulo_anterior'] = ['boolean'];

            if ($periodo->esInscripcionContinua()) {
                $reglas['inscripcion_cartera.permitir_ingreso_cualquier_fecha'] = ['boolean'];
                $reglas['inscripcion_cartera.regla_cobro_ingreso_tarde'] = ['required', Rule::in(['tarifa_completa', 'prorratear'])];
            }
        } elseif ($tipoCiclo === Periodo::TIPO_CURSOS_CORTOS) {
            $reglas['asistencia_horas.registrar_duracion_horas_sesion'] = ['boolean'];
            $reglas['asistencia_horas.exigir_asistencia_minima'] = ['boolean'];
            $reglas['asistencia_horas.porcentaje_asistencia_minima'] = ['required', 'numeric', 'min:0', 'max:100'];
            $reglas['asistencia_horas.completar_por_horas_pactadas'] = ['boolean'];
            $reglas['inscripcion_cartera.cupo_maximo_grupo'] = ['required', 'integer', 'min:1'];
            $reglas['inscripcion_cartera.cerrar_inscripciones_al_agotar_cupos'] = ['boolean'];
            $reglas['inscripcion_cartera.permitir_inscripcion_extemporanea_sin_autorizacion'] = ['boolean'];
            $reglas['academico.criterio_aprobacion_curso'] = ['required', Rule::in(['nota_y_asistencia', 'solo_horas'])];
        }

        $mensajes = [
            'academico.nota_minima_aprobatoria.required' => 'La nota mínima aprobatoria es obligatoria.',
            'academico.nota_minima_aprobatoria.numeric' => 'La nota mínima aprobatoria debe ser un número.',
            'academico.nota_minima_aprobatoria.min' => 'La nota mínima aprobatoria no puede ser menor que 0.',
            'academico.nota_minima_aprobatoria.max' => 'La nota mínima aprobatoria no puede ser mayor que 5.',
            'academico.max_materias_reprobadas_permitidas.required' => 'Indica el máximo de materias reprobadas permitidas.',
            'academico.max_materias_reprobadas_permitidas.integer' => 'El máximo de materias reprobadas debe ser un número entero.',
            'academico.max_materias_reprobadas_permitidas.min' => 'El máximo de materias reprobadas no puede ser negativo.',
            'academico.dias_tolerancia_registro_notas.required' => 'Indica los días de tolerancia para registro de notas.',
            'academico.dias_tolerancia_registro_notas.integer' => 'Los días de tolerancia deben ser un número entero.',
            'academico.dias_tolerancia_registro_notas.min' => 'Los días de tolerancia no pueden ser negativos.',
            'academico.dias_plazo_nivelaciones.required' => 'Indica los días de plazo para nivelaciones.',
            'academico.dias_plazo_nivelaciones.integer' => 'Los días de plazo para nivelaciones deben ser un número entero.',
            'academico.dias_plazo_nivelaciones.min' => 'Los días de plazo para nivelaciones no pueden ser negativos.',
            'academico.esquema_cortes.required' => 'Selecciona un esquema de cortes.',
            'academico.esquema_cortes.in' => 'El esquema de cortes seleccionado no es válido.',
            'academico.criterio_aprobacion_curso.required' => 'Selecciona un criterio de aprobación para el curso.',
            'academico.criterio_aprobacion_curso.in' => 'El criterio de aprobación seleccionado no es válido.',
            'asistencia_horas.porcentaje_asistencia_minima.required' => 'Indica el porcentaje mínimo de asistencia.',
            'asistencia_horas.porcentaje_asistencia_minima.numeric' => 'El porcentaje mínimo de asistencia debe ser un número.',
            'asistencia_horas.porcentaje_asistencia_minima.min' => 'El porcentaje mínimo de asistencia no puede ser menor que 0.',
            'asistencia_horas.porcentaje_asistencia_minima.max' => 'El porcentaje mínimo de asistencia no puede superar 100.',
            'inscripcion_cartera.mora_maxima_permitida_cop.required' => 'Indica la mora máxima permitida en COP.',
            'inscripcion_cartera.mora_maxima_permitida_cop.integer' => 'La mora máxima permitida debe ser un número entero.',
            'inscripcion_cartera.mora_maxima_permitida_cop.min' => 'La mora máxima permitida no puede ser negativa.',
            'inscripcion_cartera.porcentaje_recargo_matricula_extemporanea.required' => 'Indica el porcentaje de recargo por matrícula extemporánea.',
            'inscripcion_cartera.porcentaje_recargo_matricula_extemporanea.numeric' => 'El porcentaje de recargo debe ser un número.',
            'inscripcion_cartera.porcentaje_recargo_matricula_extemporanea.min' => 'El porcentaje de recargo no puede ser menor que 0.',
            'inscripcion_cartera.porcentaje_recargo_matricula_extemporanea.max' => 'El porcentaje de recargo no puede superar 100.',
            'inscripcion_cartera.regla_cobro_ingreso_tarde.required' => 'Selecciona la regla de cobro para ingreso tardío.',
            'inscripcion_cartera.regla_cobro_ingreso_tarde.in' => 'La regla de cobro para ingreso tardío no es válida.',
            'inscripcion_cartera.cupo_maximo_grupo.required' => 'Indica el cupo máximo por grupo.',
            'inscripcion_cartera.cupo_maximo_grupo.integer' => 'El cupo máximo debe ser un número entero.',
            'inscripcion_cartera.cupo_maximo_grupo.min' => 'El cupo máximo debe ser al menos 1.',
        ];

        $validator = Validator::make($datos, $reglas, $mensajes);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $validados = $validator->validated();
        $combinadas = $this->normalizarReglasParaModal($periodo);
        $esquema = $this->esquemaTiposReglas();

        foreach ($validados as $bloque => $campos) {
            if (! is_array($campos) || ! isset($combinadas[$bloque])) {
                continue;
            }

            foreach ($campos as $clave => $valor) {
                if (! array_key_exists($clave, $combinadas[$bloque])) {
                    continue;
                }

                $tipo = $esquema[$bloque][$clave] ?? 'string';
                $combinadas[$bloque][$clave] = $this->convertirValorRegla($valor, $tipo, $combinadas[$bloque][$clave]);
            }
        }

        if (! $periodo->esModoInstitucion()) {
            $combinadas['academico']['editar_notas_tras_cierre_con_aval_admin'] = false;
        }

        $reglasPrevias = is_array($periodo->configuracion_reglas) ? $periodo->configuracion_reglas : [];
        if (isset($reglasPrevias['ciclo_vida']) && is_array($reglasPrevias['ciclo_vida'])) {
            $combinadas['ciclo_vida'] = $reglasPrevias['ciclo_vida'];
        }

        $periodo->configuracion_reglas = $combinadas;
        $periodo->save();

        return $periodo->fresh();
    }

    /**
     * Sugiere un código único para el docente según el tipo de ciclo, año y número de ciclo.
     */
    public function sugerirCodigo(
        Docente $docente,
        string $tipoCiclo,
        int $anio,
        ?int $numeroCiclo = null,
        ?int $excluirId = null
    ): string {
        $existentes = Periodo::query()
            ->delDocente((int) $docente->id)
            ->when($excluirId !== null, fn ($query) => $query->where('id', '!=', $excluirId))
            ->pluck('codigo')
            ->map(static fn ($codigo): string => mb_strtoupper(trim((string) $codigo), 'UTF-8'))
            ->flip()
            ->all();

        $ciclo = ($numeroCiclo !== null && $numeroCiclo > 0) ? $numeroCiclo : 1;

        if ($tipoCiclo === Periodo::TIPO_ANUAL_MODULAR) {
            $secuencia = 1;

            do {
                $candidato = "{$anio}-A{$secuencia}";
                $secuencia++;
            } while (isset($existentes[mb_strtoupper($candidato, 'UTF-8')]));

            return $candidato;
        }

        if ($tipoCiclo === Periodo::TIPO_CURSOS_CORTOS) {
            $secuencia = 1;

            do {
                $candidato = "{$anio}-CC{$secuencia}";
                $secuencia++;
            } while (isset($existentes[mb_strtoupper($candidato, 'UTF-8')]));

            return $candidato;
        }

        $base = match ($tipoCiclo) {
            Periodo::TIPO_TRIMESTRAL => "{$anio}-T{$ciclo}",
            Periodo::TIPO_CUATRIMESTRAL => "{$anio}-C{$ciclo}",
            default => "{$anio}-{$ciclo}",
        };

        if (! isset($existentes[mb_strtoupper($base, 'UTF-8')])) {
            return $base;
        }

        $sufijo = 2;

        do {
            $candidato = "{$base}-{$sufijo}";
            $sufijo++;
        } while (isset($existentes[mb_strtoupper($candidato, 'UTF-8')]));

        return $candidato;
    }

    /**
     * Construye un nombre legible sugerido cuando el usuario no escribe uno explícito.
     *
     * @param  array<string, mixed>  $datos
     */
    public function construirNombreSugerido(array $datos): string
    {
        $tipoCiclo = trim((string) ($datos['tipo_ciclo'] ?? Periodo::TIPO_SEMESTRAL));
        $nomenclatura = trim((string) ($datos['nomenclatura'] ?? ''));
        $nomenclaturaTexto = $nomenclatura !== '' ? $nomenclatura : 'Período';
        $anio = isset($datos['anio']) && is_numeric($datos['anio'])
            ? (int) $datos['anio']
            : (int) Carbon::now(self::ZONA_HORARIA)->year;
        $numeroCiclo = isset($datos['numero_ciclo']) && is_numeric($datos['numero_ciclo']) && (int) $datos['numero_ciclo'] > 0
            ? (int) $datos['numero_ciclo']
            : 1;
        $nombreExplicito = trim((string) ($datos['nombre'] ?? ''));
        $numeroHoras = isset($datos['numero_horas']) && is_numeric($datos['numero_horas'])
            ? (int) $datos['numero_horas']
            : 0;

        return match ($tipoCiclo) {
            Periodo::TIPO_ANUAL_MODULAR => $nombreExplicito !== '' ? $nombreExplicito : "Año Lectivo {$anio}",
            Periodo::TIPO_CURSOS_CORTOS => $nombreExplicito !== '' ? $nombreExplicito : "Curso Corto — {$numeroHoras}h",
            default => "{$nomenclaturaTexto} {$numeroCiclo} — {$anio}",
        };
    }

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function crearPeriodo(Docente $docente, array $datos): Periodo
    {
        $atributos = $this->validarYPrepararDatosPeriodo($docente, $datos);

        $atributos['docente_id'] = (int) $docente->id;
        $atributos['configuracion_reglas'] = $this->reglasPorDefecto(
            (string) $atributos['tipo_ciclo'],
            $atributos['tipo_horas'],
            $atributos['institucion_id'],
            (bool) $atributos['tiene_matricula_extraordinaria'],
            $atributos['tipo_matricula'] === Periodo::MATRICULA_INSCRIPCION_CONTINUA
        );

        $periodo = DB::transaction(function () use ($docente, $atributos): Periodo {
            $periodo = Periodo::create($atributos);
            $this->sincronizarEventosCalendario($periodo);

            if ($periodo->estaActivo()) {
                $this->prepararMateriasLimpiasParaPeriodo($docente, $periodo);
            }

            return $periodo;
        });

        $this->invalidarCachesCalendario((int) $docente->id);

        return $periodo->fresh();
    }

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function actualizarPeriodo(Docente $docente, int $periodoId, array $datos): Periodo
    {
        $periodo = Periodo::query()
            ->delDocente((int) $docente->id)
            ->findOrFail($periodoId);

        $tipoAnterior = (string) $periodo->tipo_ciclo;
        $tipoHorasAnterior = $periodo->tipo_horas !== null ? (string) $periodo->tipo_horas : null;
        $reglasActuales = $this->normalizarReglasParaModal($periodo);

        $atributos = $this->validarYPrepararDatosPeriodo($docente, $datos, $periodo);

        if ($tipoAnterior !== $atributos['tipo_ciclo'] || $tipoHorasAnterior !== $atributos['tipo_horas']) {
            $nuevasReglas = $this->reglasPorDefecto(
                (string) $atributos['tipo_ciclo'],
                $atributos['tipo_horas'],
                $atributos['institucion_id'],
                (bool) $atributos['tiene_matricula_extraordinaria'],
                $atributos['tipo_matricula'] === Periodo::MATRICULA_INSCRIPCION_CONTINUA
            );

            $nuevasReglas['academico']['nota_minima_aprobatoria'] = $reglasActuales['academico']['nota_minima_aprobatoria'];
            $nuevasReglas['academico']['permitir_nivelaciones_docente'] = $reglasActuales['academico']['permitir_nivelaciones_docente'];
            $nuevasReglas['inscripcion_cartera']['bloquear_matricula_por_mora'] = $reglasActuales['inscripcion_cartera']['bloquear_matricula_por_mora'];
            $nuevasReglas['inscripcion_cartera']['mora_maxima_permitida_cop'] = $reglasActuales['inscripcion_cartera']['mora_maxima_permitida_cop'];
            $nuevasReglas['notificaciones']['alertas_automaticas_inasistencia_y_mora'] = $reglasActuales['notificaciones']['alertas_automaticas_inasistencia_y_mora'];

            $atributos['configuracion_reglas'] = $nuevasReglas;
        } else {
            $atributos['configuracion_reglas'] = $reglasActuales;
        }

        $reglasPrevias = is_array($periodo->configuracion_reglas) ? $periodo->configuracion_reglas : [];
        if (isset($reglasPrevias['ciclo_vida']) && is_array($reglasPrevias['ciclo_vida'])) {
            $atributos['configuracion_reglas']['ciclo_vida'] = $reglasPrevias['ciclo_vida'];
        }

        $periodo = DB::transaction(function () use ($periodo, $atributos): Periodo {
            $periodo->update($atributos);

            if (Grupo::columnaPeriodoDisponible()) {
                $semestreSync = (int) ($periodo->numero_ciclo ?? 1);
                if ($semestreSync < 1 || $semestreSync > 4) {
                    $semestreSync = 1;
                }

                Grupo::query()
                    ->where('periodo_id', (int) $periodo->id)
                    ->update([
                        'anio' => (int) $periodo->anio,
                        'semestre' => $semestreSync,
                    ]);
            }

            $this->sincronizarEventosCalendario($periodo);

            return $periodo;
        });

        $this->invalidarCachesCalendario((int) $docente->id);

        return $periodo->fresh();
    }

    public function alternarEstado(Docente $docente, int $periodoId, ?bool $activo = null): Periodo
    {
        $periodo = Periodo::query()
            ->delDocente((int) $docente->id)
            ->findOrFail($periodoId);

        $nuevoEstado = $activo ?? ! (bool) $periodo->activo;

        if ($nuevoEstado) {
            return $this->reactivarPeriodo($docente, $periodoId);
        }

        return $this->desactivarPeriodo($docente, $periodoId);
    }

    public function desactivarPeriodo(Docente $docente, int $periodoId): Periodo
    {
        $periodo = Periodo::query()
            ->delDocente((int) $docente->id)
            ->findOrFail($periodoId);

        $ahora = now();

        DB::transaction(function () use ($periodo, $ahora): void {
            $periodo->activo = false;
            $periodo->save();

            if (Grupo::columnaPeriodoDisponible() && Grupo::columnaEstadoDisponible()) {
                Grupo::query()
                    ->where('periodo_id', (int) $periodo->id)
                    ->update([
                        'estado' => Grupo::ESTADO_CERRADO,
                        'cerrado_at' => $ahora,
                    ]);
            }

            $this->generarRespaldoCierrePeriodo($periodo, $ahora);
            $this->eliminarEventosCalendarioDePeriodo((int) $periodo->id);
        });

        $this->invalidarCachesCalendario((int) $docente->id);
        ContextoPeriodoDocenteService::limpiarCacheMemoria((int) $docente->id);
        ContextoPeriodoDocenteService::invalidarCacheNavegacionDocente((int) $docente->id);

        return $periodo->fresh();
    }

    public function reactivarPeriodo(Docente $docente, int $periodoId): Periodo
    {
        $periodo = Periodo::query()
            ->delDocente((int) $docente->id)
            ->findOrFail($periodoId);

        DB::transaction(function () use ($periodo): void {
            $periodo->activo = true;
            $periodo->save();

            if (Grupo::columnaPeriodoDisponible() && Grupo::columnaEstadoDisponible()) {
                Grupo::query()
                    ->where('periodo_id', (int) $periodo->id)
                    ->update([
                        'estado' => Grupo::ESTADO_ACTIVO,
                        'cerrado_at' => null,
                    ]);
            }

            $this->sincronizarEventosCalendario($periodo);
        });

        $this->invalidarCachesCalendario((int) $docente->id);
        ContextoPeriodoDocenteService::limpiarCacheMemoria((int) $docente->id);
        ContextoPeriodoDocenteService::invalidarCacheNavegacionDocente((int) $docente->id);

        return $periodo->fresh();
    }

    public function generarRespaldoCierrePeriodo(Periodo $periodo, ?CarbonInterface $fechaCierre = null): void
    {
        if (! self::tablaActasCierreDisponible() || ! Grupo::columnaPeriodoDisponible()) {
            return;
        }

        $ahora = $fechaCierre ?? now();
        $notaMinima = $periodo->notaMinimaAprobatoria();

        $grupos = Grupo::query()
            ->where('periodo_id', (int) $periodo->id)
            ->with([
                'estudiantes:id',
                'evaluaciones' => fn ($query) => $query->orderBy('id'),
            ])
            ->get();

        if ($grupos->isEmpty()) {
            return;
        }

        $actasExistentes = PeriodoCierreActa::query()
            ->where('periodo_id', (int) $periodo->id)
            ->get()
            ->keyBy(fn (PeriodoCierreActa $acta): string => "{$acta->grupo_id}:{$acta->estudiante_id}");

        foreach ($grupos as $grupo) {
            if ($grupo->estudiantes->isEmpty()) {
                continue;
            }

            $evaluaciones = $grupo->evaluaciones;
            $evaluacionIds = $evaluaciones->pluck('id')->all();

            $calificacionesPorClave = $evaluacionIds === []
                ? collect()
                : Calificacion::query()
                    ->whereIn('evaluacion_id', $evaluacionIds)
                    ->get(['evaluacion_id', 'estudiante_id', 'nota'])
                    ->keyBy(fn (Calificacion $c): string => "{$c->estudiante_id}:{$c->evaluacion_id}");

            foreach ($grupo->estudiantes as $estudiante) {
                $snapshot = [];
                $sumaPonderada = 0.0;
                $tieneNotaPonderada = false;

                foreach ($evaluaciones as $evaluacion) {
                    $calif = $calificacionesPorClave->get("{$estudiante->id}:{$evaluacion->id}");
                    $notaVal = ($calif && $calif->nota !== null) ? round((float) $calif->nota, 2) : null;
                    $porcVal = $evaluacion->porcentaje !== null ? round((float) $evaluacion->porcentaje, 2) : null;

                    $snapshot[] = [
                        'evaluacion_id' => (int) $evaluacion->id,
                        'nombre' => (string) $evaluacion->nombre,
                        'tipo' => (string) $evaluacion->tipo,
                        'porcentaje' => $porcVal,
                        'nota' => $notaVal,
                    ];

                    if ($notaVal !== null && $porcVal !== null) {
                        $sumaPonderada += $notaVal * ($porcVal / 100);
                        $tieneNotaPonderada = true;
                    }
                }

                $notaDefinitiva = $tieneNotaPonderada ? round($sumaPonderada, 2) : null;
                $aprobadoOriginal = $notaDefinitiva !== null && $notaDefinitiva >= $notaMinima;

                $actaPrevia = $actasExistentes->get("{$grupo->id}:{$estudiante->id}");
                $notaNivelacion = $actaPrevia?->nota_nivelacion;
                $observacionNivelacion = $actaPrevia?->observacion_nivelacion;
                $nivelacionAt = $actaPrevia?->nivelacion_registrada_at;

                if ($notaNivelacion !== null && $notaDefinitiva !== null) {
                    $notaFinalEfectiva = round(max($notaDefinitiva, (float) $notaNivelacion), 2);
                } elseif ($notaNivelacion !== null) {
                    $notaFinalEfectiva = round((float) $notaNivelacion, 2);
                } else {
                    $notaFinalEfectiva = $notaDefinitiva;
                }

                $aprobadoFinal = $notaFinalEfectiva !== null && $notaFinalEfectiva >= $notaMinima;

                PeriodoCierreActa::query()->updateOrCreate(
                    [
                        'periodo_id' => (int) $periodo->id,
                        'grupo_id' => (int) $grupo->id,
                        'estudiante_id' => (int) $estudiante->id,
                    ],
                    [
                        'docente_id' => (int) $periodo->docente_id,
                        'evaluaciones_snapshot' => $snapshot,
                        'nota_definitiva_original' => $notaDefinitiva,
                        'nota_minima_aprobatoria' => $notaMinima,
                        'aprobado_original' => $aprobadoOriginal,
                        'nota_nivelacion' => $notaNivelacion,
                        'observacion_nivelacion' => $observacionNivelacion,
                        'nivelacion_registrada_at' => $nivelacionAt,
                        'nota_final_efectiva' => $notaFinalEfectiva,
                        'aprobado_final' => $aprobadoFinal,
                        'cerrado_at' => $ahora,
                    ]
                );
            }
        }
    }

    /**
     * Registra o limpia una nota de nivelación independiente sin modificar calificaciones regulares.
     *
     * @throws ValidationException
     */
    public function registrarNotaNivelacion(
        Docente $docente,
        Grupo $grupo,
        int $estudianteId,
        ?float $notaNivelacion,
        ?string $observacion = null
    ): PeriodoCierreActa {
        if ((int) $grupo->docente_id !== (int) $docente->id) {
            throw ValidationException::withMessages([
                'nivelacion' => 'No tienes permiso para registrar nivelaciones en este grupo.',
            ]);
        }

        if (! self::tablaActasCierreDisponible()) {
            throw ValidationException::withMessages([
                'nivelacion' => 'La tabla de actas de cierre aún no está disponible. Ejecuta la migración pendiente.',
            ]);
        }

        $grupo->loadMissing(['periodo', 'estudiantes.user', 'evaluaciones' => fn ($query) => $query->orderBy('id')]);

        if (! $grupo->estaCerrado()) {
            throw ValidationException::withMessages([
                'nivelacion' => 'Las notas de nivelación independientes solo se habilitan cuando el período está cerrado.',
            ]);
        }

        $periodo = $grupo->periodo;
        if (! $periodo instanceof Periodo || ! $periodo->permiteNivelaciones()) {
            throw ValidationException::withMessages([
                'nivelacion' => 'Este período no permite registrar notas de nivelación.',
            ]);
        }

        if (! $grupo->estudiantes->contains('id', $estudianteId)) {
            throw ValidationException::withMessages([
                'nivelacion' => 'El estudiante no pertenece a este grupo.',
            ]);
        }

        if ($notaNivelacion !== null && ($notaNivelacion < 0.0 || $notaNivelacion > 5.0)) {
            throw ValidationException::withMessages([
                'nivelacion' => 'La nota de nivelación debe estar entre 0.0 y 5.0.',
            ]);
        }

        $acta = PeriodoCierreActa::query()
            ->where('periodo_id', (int) $periodo->id)
            ->where('grupo_id', (int) $grupo->id)
            ->where('estudiante_id', $estudianteId)
            ->first();

        if (! $acta) {
            $this->generarRespaldoCierrePeriodo($periodo, $grupo->cerrado_at ?? now());

            $acta = PeriodoCierreActa::query()
                ->where('periodo_id', (int) $periodo->id)
                ->where('grupo_id', (int) $grupo->id)
                ->where('estudiante_id', $estudianteId)
                ->firstOrFail();
        }

        if ((bool) $acta->aprobado_original) {
            throw ValidationException::withMessages([
                'nivelacion' => 'Solo se puede registrar nivelación para estudiantes con definitiva por debajo de la nota mínima aprobatoria.',
            ]);
        }

        $notaMinima = (float) ($acta->nota_minima_aprobatoria ?? $periodo->notaMinimaAprobatoria());
        $notaOrig = $acta->nota_definitiva_original;
        $obsLimpia = $observacion !== null && trim($observacion) !== ''
            ? mb_substr(trim($observacion), 0, 1000, 'UTF-8')
            : null;

        if ($notaNivelacion === null) {
            $acta->nota_nivelacion = null;
            $acta->observacion_nivelacion = $obsLimpia;
            $acta->nivelacion_registrada_at = null;
            $acta->nota_final_efectiva = $notaOrig;
            $acta->aprobado_final = $notaOrig !== null && (float) $notaOrig >= $notaMinima;
        } else {
            $notaRedondeada = round((float) $notaNivelacion, 2);
            $efectiva = $notaOrig !== null ? round(max((float) $notaOrig, $notaRedondeada), 2) : $notaRedondeada;

            $acta->nota_nivelacion = $notaRedondeada;
            $acta->observacion_nivelacion = $obsLimpia;
            $acta->nivelacion_registrada_at = now();
            $acta->nota_final_efectiva = $efectiva;
            $acta->aprobado_final = $efectiva >= $notaMinima;
        }

        $acta->save();

        return $acta->fresh();
    }

    /**
     * Importa la estructura de grupos desde un período anterior hacia un período destino activo.
     * NUNCA copia estudiantes, calificaciones, asistencias, actividades, quizzes ni horas de clase.
     *
     * @return array{grupos_creados: int, grupos_omitidos: int, evaluaciones_creadas: int}
     *
     * @throws ValidationException
     */
    public function importarEstructuraDesdePeriodoAnterior(
        Docente $docente,
        int $periodoOrigenId,
        int $periodoDestinoId,
        bool $copiarEvaluaciones = false
    ): array {
        if (! self::tablaDisponible() || ! Grupo::columnaPeriodoDisponible()) {
            throw ValidationException::withMessages([
                'importar' => 'Las columnas de período aún no están disponibles.',
            ]);
        }

        if ($periodoOrigenId === $periodoDestinoId) {
            throw ValidationException::withMessages([
                'importar' => 'El período de origen debe ser diferente al período destino.',
            ]);
        }

        $origen = Periodo::query()
            ->delDocente((int) $docente->id)
            ->findOrFail($periodoOrigenId);

        $destino = Periodo::query()
            ->delDocente((int) $docente->id)
            ->findOrFail($periodoDestinoId);

        if (! $destino->estaActivo()) {
            throw ValidationException::withMessages([
                'importar' => 'No puedes importar estructura hacia un período cerrado.',
            ]);
        }

        $gruposOrigen = Grupo::query()
            ->where('docente_id', (int) $docente->id)
            ->where('periodo_id', (int) $origen->id)
            ->with(['evaluaciones' => fn ($query) => $query->orderBy('id')])
            ->orderBy('id')
            ->get();

        if ($gruposOrigen->isEmpty()) {
            throw ValidationException::withMessages([
                'importar' => 'El período seleccionado no tiene grupos para importar.',
            ]);
        }

        $materiasExistentes = Grupo::query()
            ->where('docente_id', (int) $docente->id)
            ->where('periodo_id', (int) $destino->id)
            ->pluck('materia_id')
            ->map(static fn ($id): int => (int) $id)
            ->flip();

        $hoy = Carbon::now(self::ZONA_HORARIA)->toDateString();
        $semestreDestino = (int) ($destino->numero_ciclo ?? 1);
        if ($semestreDestino < 1 || $semestreDestino > 4) {
            $semestreDestino = 1;
        }

        $resultado = [
            'grupos_creados' => 0,
            'grupos_omitidos' => 0,
            'evaluaciones_creadas' => 0,
        ];

        $tieneEstado = Grupo::columnaEstadoDisponible();
        $tieneAula = Grupo::columnaAulaDisponible();
        $tienePrograma = Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible();
        $programasEnDestinoIds = $tienePrograma
            ? Programa::query()
                ->delDocente((int) $docente->id)
                ->where('periodo_id', (int) $destino->id)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->flip()
                ->all()
            : [];

        DB::transaction(function () use (
            $docente,
            $destino,
            $gruposOrigen,
            $materiasExistentes,
            $hoy,
            $semestreDestino,
            $copiarEvaluaciones,
            $tieneEstado,
            $tieneAula,
            $tienePrograma,
            $programasEnDestinoIds,
            &$resultado
        ): void {
            foreach ($gruposOrigen as $grupoOrigen) {
                $materiaId = (int) $grupoOrigen->materia_id;

                if ($materiasExistentes->has($materiaId)) {
                    $resultado['grupos_omitidos']++;

                    continue;
                }

                $atributos = [
                    'materia_id' => $materiaId,
                    'docente_id' => (int) $docente->id,
                    'periodo_id' => (int) $destino->id,
                    'semestre' => $semestreDestino,
                    'anio' => (int) $destino->anio,
                    'fecha_creacion' => $hoy,
                    'hora_inicio' => null,
                    'hora_fin' => null,
                    'jornada' => null,
                    'dia_clase' => null,
                ];

                if (
                    $tienePrograma
                    && $grupoOrigen->programa_id !== null
                    && isset($programasEnDestinoIds[(int) $grupoOrigen->programa_id])
                ) {
                    $atributos['programa_id'] = (int) $grupoOrigen->programa_id;
                }

                if ($tieneAula) {
                    $atributos['aula'] = null;
                }

                if ($tieneEstado) {
                    $atributos['estado'] = Grupo::ESTADO_ACTIVO;
                    $atributos['cerrado_at'] = null;
                }

                $nuevoGrupo = Grupo::create($atributos);
                $materiasExistentes->put($materiaId, true);
                $resultado['grupos_creados']++;

                if ($copiarEvaluaciones) {
                    foreach ($grupoOrigen->evaluaciones as $evaluacionOrigen) {
                        Evaluacion::create([
                            'grupo_id' => $nuevoGrupo->id,
                            'actividad_id' => null,
                            'nombre' => (string) $evaluacionOrigen->nombre,
                            'tipo' => (string) $evaluacionOrigen->tipo,
                            'porcentaje' => $evaluacionOrigen->porcentaje !== null
                                ? round((float) $evaluacionOrigen->porcentaje, 2)
                                : null,
                            'fecha' => null,
                        ]);

                        $resultado['evaluaciones_creadas']++;
                    }
                }
            }
        });

        $this->invalidarCachesCalendario((int) $docente->id);
        ContextoPeriodoDocenteService::limpiarCacheMemoria((int) $docente->id);
        ContextoPeriodoDocenteService::invalidarCacheNavegacionDocente((int) $docente->id);

        return $resultado;
    }

    /**
     * Conserva las materias del ciclo anterior en el nuevo ciclo activo una sola vez,
     * creando grupos limpios (sin estudiantes, evaluaciones, notas, asistencias ni horarios).
     *
     * @return array{grupos_creados: int, ya_inicializado: bool}
     */
    public function prepararMateriasLimpiasParaPeriodo(
        Docente $docente,
        Periodo $periodoDestino,
        ?int $periodoOrigenId = null
    ): array {
        if (! self::tablaDisponible() || ! Grupo::columnaPeriodoDisponible()) {
            return [
                'grupos_creados' => 0,
                'ya_inicializado' => true,
            ];
        }

        if (! $periodoDestino->estaActivo() || $periodoDestino->materiasInicializadas()) {
            return [
                'grupos_creados' => 0,
                'ya_inicializado' => true,
            ];
        }

        $yaTieneGrupos = Grupo::query()
            ->where('docente_id', (int) $docente->id)
            ->where('periodo_id', (int) $periodoDestino->id)
            ->exists();

        if ($yaTieneGrupos) {
            $this->marcarMateriasInicializadas($periodoDestino);

            return [
                'grupos_creados' => 0,
                'ya_inicializado' => true,
            ];
        }

        $origenPeriodoId = $periodoOrigenId;

        if ($origenPeriodoId === null) {
            $origenPeriodoId = Grupo::query()
                ->where('docente_id', (int) $docente->id)
                ->whereNotNull('periodo_id')
                ->where('periodo_id', '!=', (int) $periodoDestino->id)
                ->whereHas('periodo', fn ($q) => $q->where('tipo_ciclo', (string) $periodoDestino->tipo_ciclo))
                ->orderByDesc('anio')
                ->orderByDesc('periodo_id')
                ->orderByDesc('id')
                ->value('periodo_id');

            if ($origenPeriodoId === null) {
                $origenPeriodoId = Grupo::query()
                    ->where('docente_id', (int) $docente->id)
                    ->whereNotNull('periodo_id')
                    ->where('periodo_id', '!=', (int) $periodoDestino->id)
                    ->orderByDesc('anio')
                    ->orderByDesc('periodo_id')
                    ->orderByDesc('id')
                    ->value('periodo_id');
            }
        }

        if ($origenPeriodoId === null) {
            return [
                'grupos_creados' => 0,
                'ya_inicializado' => false,
            ];
        }

        $tienePrograma = Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible();
        $columnasOrigen = $tienePrograma ? ['materia_id', 'programa_id'] : ['materia_id'];

        $gruposOrigen = Grupo::query()
            ->where('docente_id', (int) $docente->id)
            ->where('periodo_id', (int) $origenPeriodoId)
            ->orderBy('id')
            ->get($columnasOrigen);

        $materiasUnicas = [];
        foreach ($gruposOrigen as $gOrig) {
            $mId = (int) $gOrig->materia_id;
            if (! isset($materiasUnicas[$mId])) {
                $materiasUnicas[$mId] = $tienePrograma && $gOrig->programa_id !== null
                    ? (int) $gOrig->programa_id
                    : null;
            } elseif ($tienePrograma && $materiasUnicas[$mId] === null && $gOrig->programa_id !== null) {
                $materiasUnicas[$mId] = (int) $gOrig->programa_id;
            }
        }

        $programasMigrados = [];
        $programasEnDestinoIds = [];
        if ($tienePrograma) {
            $programasEnDestinoIds = Programa::query()
                ->delDocente((int) $docente->id)
                ->where('periodo_id', (int) $periodoDestino->id)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->flip()
                ->all();

            $periodoOrigenModel = Periodo::query()
                ->delDocente((int) $docente->id)
                ->whereKey((int) $origenPeriodoId)
                ->first();

            $programasElegibles = Programa::query()
                ->delDocente((int) $docente->id)
                ->independientes()
                ->with('periodo')
                ->get()
                ->filter(static function (Programa $prog) use ($periodoDestino, $periodoOrigenModel, $origenPeriodoId): bool {
                    if ($prog->periodo_id === null) {
                        return true;
                    }

                    if ((int) $prog->periodo_id === (int) $periodoDestino->id) {
                        return false;
                    }

                    $pProg = $prog->periodo;
                    if (! $pProg) {
                        return true;
                    }

                    // Migrar programas de períodos cerrados del mismo tipo de ciclo, o del origen explícito si no está activo como otro tipo
                    if ($pProg->estaCerrado() && (string) $pProg->tipo_ciclo === (string) $periodoDestino->tipo_ciclo) {
                        return true;
                    }

                    if (
                        $periodoOrigenModel !== null
                        && (int) $pProg->id === (int) $origenPeriodoId
                        && $periodoOrigenModel->estaCerrado()
                        && (string) $pProg->tipo_ciclo === (string) $periodoDestino->tipo_ciclo
                    ) {
                        return true;
                    }

                    return false;
                })
                ->values();

            foreach ($programasElegibles as $progMigrar) {
                $progMigrar->update(['periodo_id' => (int) $periodoDestino->id]);
                $programasMigrados[(int) $progMigrar->id] = $progMigrar->fresh(['periodo']);
                $programasEnDestinoIds[(int) $progMigrar->id] = true;
            }
        }

        if ($materiasUnicas === [] && $programasMigrados === []) {
            return [
                'grupos_creados' => 0,
                'ya_inicializado' => false,
            ];
        }

        $hoy = Carbon::now(self::ZONA_HORARIA)->toDateString();
        $semestreDestino = (int) ($periodoDestino->numero_ciclo ?? 1);
        if ($semestreDestino < 1 || $semestreDestino > 4) {
            $semestreDestino = 1;
        }

        $tieneEstado = Grupo::columnaEstadoDisponible();
        $tieneAula = Grupo::columnaAulaDisponible();
        $gruposCreados = 0;

        DB::transaction(function () use (
            $docente,
            $periodoDestino,
            $materiasUnicas,
            $programasEnDestinoIds,
            $hoy,
            $semestreDestino,
            $tieneEstado,
            $tieneAula,
            $tienePrograma,
            &$gruposCreados
        ): void {
            foreach ($materiasUnicas as $materiaId => $programaOrigenId) {
                $atributos = [
                    'materia_id' => $materiaId,
                    'docente_id' => (int) $docente->id,
                    'periodo_id' => (int) $periodoDestino->id,
                    'semestre' => $semestreDestino,
                    'anio' => (int) $periodoDestino->anio,
                    'fecha_creacion' => $hoy,
                    'hora_inicio' => null,
                    'hora_fin' => null,
                    'jornada' => null,
                    'dia_clase' => null,
                ];

                if ($tienePrograma && $programaOrigenId !== null && isset($programasEnDestinoIds[$programaOrigenId])) {
                    $atributos['programa_id'] = $programaOrigenId;
                }

                if ($tieneAula) {
                    $atributos['aula'] = null;
                }

                if ($tieneEstado) {
                    $atributos['estado'] = Grupo::ESTADO_ACTIVO;
                    $atributos['cerrado_at'] = null;
                }

                Grupo::create($atributos);
                $gruposCreados++;
            }

            $this->marcarMateriasInicializadas($periodoDestino);
        });

        if ($programasMigrados !== []) {
            $programaService = app(ProgramaService::class);
            foreach ($programasMigrados as $progSincronizar) {
                if ($progSincronizar instanceof Programa && (int) $progSincronizar->valor_cop > 0) {
                    $programaService->sincronizarTarifaDePrograma($docente, $progSincronizar);
                }
            }
        }

        ContextoPeriodoDocenteService::invalidarCacheNavegacionDocente((int) $docente->id);

        return [
            'grupos_creados' => $gruposCreados,
            'ya_inicializado' => true,
        ];
    }

    public function marcarMateriasInicializadas(Periodo $periodo): void
    {
        $reglas = is_array($periodo->configuracion_reglas) ? $periodo->configuracion_reglas : [];
        $reglas['ciclo_vida'] = is_array($reglas['ciclo_vida'] ?? null) ? $reglas['ciclo_vida'] : [];
        $reglas['ciclo_vida']['materias_inicializadas'] = true;

        $periodo->configuracion_reglas = $reglas;
        $periodo->save();

        ContextoPeriodoDocenteService::limpiarCacheMemoria((int) $periodo->docente_id);
    }

    public function eliminarPeriodo(Docente $docente, int $periodoId): void
    {
        $periodo = Periodo::query()
            ->delDocente((int) $docente->id)
            ->findOrFail($periodoId);

        DB::transaction(function () use ($periodo): void {
            $this->eliminarEventosCalendarioDePeriodo((int) $periodo->id);
            $periodo->delete();
        });

        $this->invalidarCachesCalendario((int) $docente->id);
    }

    public function sincronizarEventosCalendario(Periodo $periodo): void
    {
        if (! CalendarioService::tablasDisponibles() || ! CalendarioService::columnasOrigenDisponibles()) {
            return;
        }

        if (! $periodo->activo) {
            $this->eliminarEventosCalendarioDePeriodo((int) $periodo->id);

            return;
        }

        $tieneExtra = (bool) $periodo->tiene_matricula_extraordinaria;

        $definiciones = [
            [
                'origen_tipo' => CalendarioEvento::ORIGEN_PERIODO_MATRICULA_INICIO,
                'fecha' => $periodo->matricula_inicio,
                'tipo' => CalendarioEvento::TIPO_IMPORTANTE,
                'es_importante' => true,
                'titulo' => "Inicio de matrículas · {$periodo->nombre}",
            ],
            [
                'origen_tipo' => CalendarioEvento::ORIGEN_PERIODO_MATRICULA_FIN,
                'fecha' => $periodo->matricula_fin,
                'tipo' => CalendarioEvento::TIPO_IMPORTANTE,
                'es_importante' => true,
                'titulo' => "Fin de matrículas · {$periodo->nombre}",
            ],
            [
                'origen_tipo' => CalendarioEvento::ORIGEN_PERIODO_MATRICULA_EXTRA_INICIO,
                'fecha' => $tieneExtra ? $periodo->matricula_extra_inicio : null,
                'tipo' => CalendarioEvento::TIPO_IMPORTANTE,
                'es_importante' => true,
                'titulo' => "Inicio matrícula extraordinaria · {$periodo->nombre}",
            ],
            [
                'origen_tipo' => CalendarioEvento::ORIGEN_PERIODO_MATRICULA_EXTRA_FIN,
                'fecha' => $tieneExtra ? $periodo->matricula_extra_fin : null,
                'tipo' => CalendarioEvento::TIPO_IMPORTANTE,
                'es_importante' => true,
                'titulo' => "Fin matrícula extraordinaria · {$periodo->nombre}",
            ],
            [
                'origen_tipo' => CalendarioEvento::ORIGEN_PERIODO_CIERRE_NOTAS,
                'fecha' => $periodo->cierre_notas_fecha,
                'tipo' => CalendarioEvento::TIPO_IMPORTANTE,
                'es_importante' => true,
                'titulo' => "Cierre de notas · {$periodo->nombre}",
            ],
            [
                'origen_tipo' => CalendarioEvento::ORIGEN_PERIODO_CLASES_INICIO,
                'fecha' => $periodo->clases_inicio,
                'tipo' => CalendarioEvento::TIPO_INSTITUCIONAL,
                'es_importante' => false,
                'titulo' => "Inicio de clases · {$periodo->nombre}",
            ],
            [
                'origen_tipo' => CalendarioEvento::ORIGEN_PERIODO_CLASES_FIN,
                'fecha' => $periodo->clases_fin,
                'tipo' => CalendarioEvento::TIPO_INSTITUCIONAL,
                'es_importante' => false,
                'titulo' => "Fin de clases · {$periodo->nombre}",
            ],
        ];

        $origenesVigentes = [];
        $descripcion = mb_substr("Hito automático del período {$periodo->nombre} ({$periodo->codigo}).", 0, 5000, 'UTF-8');

        foreach ($definiciones as $hito) {
            $fechaYmd = $this->fechaComoYmd($hito['fecha']);

            if ($fechaYmd === null) {
                continue;
            }

            $origenTipo = (string) $hito['origen_tipo'];
            $origenesVigentes[] = $origenTipo;

            CalendarioEvento::query()->updateOrCreate(
                [
                    'origen_tipo' => $origenTipo,
                    'origen_id' => (int) $periodo->id,
                ],
                [
                    'docente_id' => (int) $periodo->docente_id,
                    'titulo' => mb_substr((string) $hito['titulo'], 0, 180, 'UTF-8'),
                    'descripcion' => $descripcion,
                    'fecha' => $fechaYmd,
                    'hora_inicio' => '08:00:00',
                    'hora_fin' => null,
                    'tipo' => (string) $hito['tipo'],
                    'alcance' => CalendarioEvento::ALCANCE_TODOS_GRUPOS,
                    'es_importante' => (bool) $hito['es_importante'],
                    'notificar_el_dia' => true,
                ]
            );
        }

        $obsoletosIds = CalendarioEvento::query()
            ->where('origen_id', (int) $periodo->id)
            ->whereIn('origen_tipo', CalendarioEvento::ORIGENES_PERIODO)
            ->when($origenesVigentes !== [], fn ($query) => $query->whereNotIn('origen_tipo', $origenesVigentes))
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $this->eliminarEventosYNotificacionesPorIds($obsoletosIds);
    }

    public function eliminarEventosCalendarioDePeriodo(int $periodoId): void
    {
        if (! CalendarioService::tablasDisponibles() || ! CalendarioService::columnasOrigenDisponibles()) {
            return;
        }

        $eventoIds = CalendarioEvento::query()
            ->where('origen_id', $periodoId)
            ->whereIn('origen_tipo', CalendarioEvento::ORIGENES_PERIODO)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $this->eliminarEventosYNotificacionesPorIds($eventoIds);
    }

    /**
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     anios: array<int, int>,
     *     resumen: array{total: int, activos: int}
     * }
     */
    public function listarParaDocente(Docente $docente, ?int $anio = null): array
    {
        $anioActual = (int) Carbon::now(self::ZONA_HORARIA)->year;

        if (! self::tablaDisponible()) {
            return [
                'items' => [],
                'anios' => [$anioActual],
                'resumen' => [
                    'total' => 0,
                    'activos' => 0,
                ],
            ];
        }

        $todos = Periodo::query()
            ->delDocente((int) $docente->id)
            ->orderByDesc('anio')
            ->orderByDesc('clases_inicio')
            ->orderByDesc('id')
            ->get();

        $anios = $todos
            ->pluck('anio')
            ->push($anioActual)
            ->map(static fn ($valor): int => (int) $valor)
            ->filter(static fn (int $valor): bool => $valor > 0)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        $resumen = [
            'total' => $todos->count(),
            'activos' => $todos->where('activo', true)->count(),
        ];

        $filtrados = $anio !== null
            ? $todos->filter(static fn (Periodo $periodo): bool => (int) $periodo->anio === $anio)->values()
            : $todos;

        $hoy = Carbon::now(self::ZONA_HORARIA)->startOfDay();

        $items = $filtrados
            ->map(fn (Periodo $periodo): array => $this->formatearPeriodoParaVista($periodo, $hoy))
            ->values()
            ->all();

        return [
            'items' => $items,
            'anios' => $anios,
            'resumen' => $resumen,
        ];
    }

    /**
     * @return Collection<int, Periodo>
     */
    public function listarDisponiblesParaUso(Docente $docente, ?CarbonInterface $hoy = null): Collection
    {
        if (! self::tablaDisponible()) {
            return collect();
        }

        $hoyBogota = ($hoy ? Carbon::instance($hoy)->copy() : Carbon::now(self::ZONA_HORARIA))
            ->setTimezone(self::ZONA_HORARIA)
            ->startOfDay();

        return Periodo::query()
            ->delDocente((int) $docente->id)
            ->activos()
            ->orderByDesc('clases_inicio')
            ->orderByDesc('id')
            ->get()
            ->filter(static fn (Periodo $periodo): bool => $periodo->esVigenteEn($hoyBogota))
            ->values();
    }

    public function obtenerPeriodoVigenteParaDocente(Docente $docente, ?CarbonInterface $hoy = null): ?Periodo
    {
        return $this->listarDisponiblesParaUso($docente, $hoy)->first();
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validarYPrepararDatosPeriodo(Docente $docente, array $datos, ?Periodo $periodoExistente = null): array
    {
        $tipoCiclo = trim((string) ($datos['tipo_ciclo'] ?? ($periodoExistente?->tipo_ciclo ?? Periodo::TIPO_SEMESTRAL)));
        $nomenclatura = trim((string) ($datos['nomenclatura'] ?? ($periodoExistente?->nomenclatura ?? '')));
        $anioRaw = $datos['anio'] ?? ($periodoExistente?->anio ?? Carbon::now(self::ZONA_HORARIA)->year);

        $tipoMatricula = $tipoCiclo === Periodo::TIPO_ANUAL_MODULAR
            ? trim((string) ($datos['tipo_matricula'] ?? ($periodoExistente?->tipo_matricula ?? Periodo::MATRICULA_FECHAS_FIJAS)))
            : Periodo::MATRICULA_FECHAS_FIJAS;

        if ($tipoMatricula === '') {
            $tipoMatricula = Periodo::MATRICULA_FECHAS_FIJAS;
        }

        $tieneExtra = array_key_exists('tiene_matricula_extraordinaria', $datos)
            ? $this->normalizarBooleano($datos['tiene_matricula_extraordinaria'], false)
            : (bool) ($periodoExistente?->tiene_matricula_extraordinaria ?? false);

        $numeroCiclo = in_array($tipoCiclo, [
            Periodo::TIPO_SEMESTRAL,
            Periodo::TIPO_TRIMESTRAL,
            Periodo::TIPO_CUATRIMESTRAL,
        ], true)
            ? ($datos['numero_ciclo'] ?? null)
            : null;

        $numeroHoras = $tipoCiclo === Periodo::TIPO_CURSOS_CORTOS
            ? ($datos['numero_horas'] ?? null)
            : null;

        $tipoHoras = $tipoCiclo === Periodo::TIPO_CURSOS_CORTOS
            ? (isset($datos['tipo_horas']) && trim((string) $datos['tipo_horas']) !== '' ? trim((string) $datos['tipo_horas']) : null)
            : null;

        $nombreIngresado = trim((string) ($datos['nombre'] ?? ''));
        $nombreFinal = $nombreIngresado !== ''
            ? $nombreIngresado
            : $this->construirNombreSugerido([
                'tipo_ciclo' => $tipoCiclo,
                'nomenclatura' => $nomenclatura,
                'anio' => $anioRaw,
                'numero_ciclo' => $numeroCiclo,
                'numero_horas' => $numeroHoras,
                'nombre' => '',
            ]);

        $codigo = trim((string) ($datos['codigo'] ?? ''));

        $institucionId = array_key_exists('institucion_id', $datos)
            ? ($datos['institucion_id'] !== null && $datos['institucion_id'] !== '' ? (int) $datos['institucion_id'] : null)
            : ($periodoExistente?->institucion_id !== null ? (int) $periodoExistente->institucion_id : null);

        $activo = array_key_exists('activo', $datos)
            ? $this->normalizarBooleano($datos['activo'], true)
            : ($periodoExistente !== null ? (bool) $periodoExistente->activo : true);

        $payload = [
            'institucion_id' => $institucionId,
            'nomenclatura' => $nomenclatura,
            'tipo_ciclo' => $tipoCiclo,
            'nombre' => $nombreFinal,
            'codigo' => $codigo,
            'anio' => $anioRaw,
            'numero_ciclo' => $numeroCiclo !== '' ? $numeroCiclo : null,
            'tipo_matricula' => $tipoMatricula,
            'numero_horas' => $numeroHoras !== '' ? $numeroHoras : null,
            'tipo_horas' => $tipoHoras,
            'cierre_notas_fecha' => $this->fechaNullableEntrada($datos['cierre_notas_fecha'] ?? null),
            'matricula_inicio' => $this->fechaNullableEntrada($datos['matricula_inicio'] ?? null),
            'matricula_fin' => $this->fechaNullableEntrada($datos['matricula_fin'] ?? null),
            'tiene_matricula_extraordinaria' => $tieneExtra,
            'matricula_extra_inicio' => $tieneExtra ? $this->fechaNullableEntrada($datos['matricula_extra_inicio'] ?? null) : null,
            'matricula_extra_fin' => $tieneExtra ? $this->fechaNullableEntrada($datos['matricula_extra_fin'] ?? null) : null,
            'clases_inicio' => $this->fechaNullableEntrada($datos['clases_inicio'] ?? null),
            'clases_fin' => $this->fechaNullableEntrada($datos['clases_fin'] ?? null),
            'activo' => $activo,
        ];

        $uniqueCodigo = Rule::unique('periodos', 'codigo')
            ->where('docente_id', (int) $docente->id);

        if ($periodoExistente !== null) {
            $uniqueCodigo->ignore((int) $periodoExistente->id);
        }

        $reglas = [
            'institucion_id' => ['nullable', 'integer', 'min:1'],
            'nomenclatura' => ['required', 'string', 'max:80'],
            'tipo_ciclo' => ['required', 'string', Rule::in(Periodo::TIPOS_CICLO)],
            'nombre' => ['required', 'string', 'max:120'],
            'codigo' => ['required', 'string', 'max:40', $uniqueCodigo],
            'anio' => ['required', 'integer', 'min:2020', 'max:2100'],
            'tipo_matricula' => ['required', 'string', Rule::in(Periodo::TIPOS_MATRICULA)],
            'cierre_notas_fecha' => ['nullable', 'date'],
            'clases_inicio' => ['required', 'date'],
            'clases_fin' => ['required', 'date', 'after_or_equal:clases_inicio'],
            'tiene_matricula_extraordinaria' => ['boolean'],
            'activo' => ['boolean'],
        ];

        if ($tipoCiclo === Periodo::TIPO_SEMESTRAL) {
            $reglas['numero_ciclo'] = ['required', 'integer', Rule::in([1, 2])];
        } elseif ($tipoCiclo === Periodo::TIPO_TRIMESTRAL) {
            $reglas['numero_ciclo'] = ['required', 'integer', Rule::in([1, 2, 3, 4])];
        } elseif ($tipoCiclo === Periodo::TIPO_CUATRIMESTRAL) {
            $reglas['numero_ciclo'] = ['required', 'integer', Rule::in([1, 2, 3])];
        } else {
            $reglas['numero_ciclo'] = ['nullable'];
        }

        if ($tipoCiclo === Periodo::TIPO_CURSOS_CORTOS) {
            $reglas['numero_horas'] = ['required', 'integer', 'min:1', 'max:2000'];
            $reglas['tipo_horas'] = ['required', 'string', Rule::in(Periodo::TIPOS_HORAS)];
        } else {
            $reglas['numero_horas'] = ['nullable'];
            $reglas['tipo_horas'] = ['nullable'];
        }

        if ($tipoMatricula === Periodo::MATRICULA_FECHAS_FIJAS) {
            $reglas['matricula_inicio'] = ['required', 'date'];
            $reglas['matricula_fin'] = ['required', 'date', 'after_or_equal:matricula_inicio'];
        } else {
            $reglas['matricula_inicio'] = ['nullable', 'date'];
            $reglas['matricula_fin'] = ($payload['matricula_inicio'] !== null && $payload['matricula_fin'] !== null)
                ? ['nullable', 'date', 'after_or_equal:matricula_inicio']
                : ['nullable', 'date'];
        }

        if ($tieneExtra) {
            $reglas['matricula_extra_inicio'] = ['required', 'date'];
            $reglas['matricula_extra_fin'] = ['required', 'date', 'after_or_equal:matricula_extra_inicio'];
        } else {
            $reglas['matricula_extra_inicio'] = ['nullable'];
            $reglas['matricula_extra_fin'] = ['nullable'];
        }

        $mensajes = [
            'nomenclatura.required' => 'La nomenclatura del período es obligatoria.',
            'nomenclatura.max' => 'La nomenclatura no puede superar los 80 caracteres.',
            'tipo_ciclo.required' => 'Selecciona el tipo de ciclo.',
            'tipo_ciclo.in' => 'El tipo de ciclo seleccionado no es válido.',
            'nombre.required' => 'El nombre del período es obligatorio.',
            'nombre.max' => 'El nombre no puede superar los 120 caracteres.',
            'codigo.required' => 'El código del período es obligatorio.',
            'codigo.max' => 'El código no puede superar los 40 caracteres.',
            'codigo.unique' => 'Ya existe un período con ese código.',
            'anio.required' => 'El año es obligatorio.',
            'anio.integer' => 'El año debe ser un número entero.',
            'anio.min' => 'El año debe ser igual o posterior a 2020.',
            'anio.max' => 'El año no puede ser posterior a 2100.',
            'numero_ciclo.required' => 'Selecciona el número de ciclo.',
            'numero_ciclo.integer' => 'El número de ciclo debe ser un número entero.',
            'numero_ciclo.in' => 'El número de ciclo no es válido para el tipo seleccionado.',
            'tipo_matricula.in' => 'El tipo de matrícula seleccionado no es válido.',
            'numero_horas.required' => 'Indica el número de horas del curso corto.',
            'numero_horas.integer' => 'El número de horas debe ser un número entero.',
            'numero_horas.min' => 'El número de horas debe ser al menos 1.',
            'numero_horas.max' => 'El número de horas no puede superar 2000.',
            'tipo_horas.required' => 'Selecciona la modalidad de horas.',
            'tipo_horas.in' => 'La modalidad de horas seleccionada no es válida.',
            'cierre_notas_fecha.date' => 'La fecha de cierre de notas no es válida.',
            'matricula_inicio.required' => 'La fecha de inicio de matrículas es obligatoria.',
            'matricula_inicio.date' => 'La fecha de inicio de matrículas no es válida.',
            'matricula_fin.required' => 'La fecha de fin de matrículas es obligatoria.',
            'matricula_fin.date' => 'La fecha de fin de matrículas no es válida.',
            'matricula_fin.after_or_equal' => 'La fecha de fin de matrículas debe ser igual o posterior al inicio.',
            'matricula_extra_inicio.required' => 'La fecha de inicio de matrícula extraordinaria es obligatoria.',
            'matricula_extra_inicio.date' => 'La fecha de inicio de matrícula extraordinaria no es válida.',
            'matricula_extra_fin.required' => 'La fecha de fin de matrícula extraordinaria es obligatoria.',
            'matricula_extra_fin.date' => 'La fecha de fin de matrícula extraordinaria no es válida.',
            'matricula_extra_fin.after_or_equal' => 'La fecha de fin de matrícula extraordinaria debe ser igual o posterior al inicio.',
            'clases_inicio.required' => 'La fecha de inicio de clases es obligatoria.',
            'clases_inicio.date' => 'La fecha de inicio de clases no es válida.',
            'clases_fin.required' => 'La fecha de fin de clases es obligatoria.',
            'clases_fin.date' => 'La fecha de fin de clases no es válida.',
            'clases_fin.after_or_equal' => 'La fecha de fin de clases debe ser igual o posterior al inicio.',
        ];

        $validator = Validator::make($payload, $reglas, $mensajes);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return [
            'institucion_id' => $institucionId,
            'nomenclatura' => $nomenclatura,
            'tipo_ciclo' => $tipoCiclo,
            'nombre' => mb_substr($nombreFinal, 0, 120, 'UTF-8'),
            'codigo' => $codigo,
            'anio' => (int) $payload['anio'],
            'numero_ciclo' => $payload['numero_ciclo'] !== null ? (int) $payload['numero_ciclo'] : null,
            'tipo_matricula' => $tipoMatricula,
            'numero_horas' => $payload['numero_horas'] !== null ? (int) $payload['numero_horas'] : null,
            'tipo_horas' => $tipoHoras,
            'cierre_notas_fecha' => $this->fechaComoYmd($payload['cierre_notas_fecha']),
            'matricula_inicio' => $this->fechaComoYmd($payload['matricula_inicio']),
            'matricula_fin' => $this->fechaComoYmd($payload['matricula_fin']),
            'tiene_matricula_extraordinaria' => $tieneExtra,
            'matricula_extra_inicio' => $tieneExtra ? $this->fechaComoYmd($payload['matricula_extra_inicio']) : null,
            'matricula_extra_fin' => $tieneExtra ? $this->fechaComoYmd($payload['matricula_extra_fin']) : null,
            'clases_inicio' => $this->fechaComoYmd($payload['clases_inicio']),
            'clases_fin' => $this->fechaComoYmd($payload['clases_fin']),
            'activo' => $activo,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearPeriodoParaVista(Periodo $periodo, CarbonInterface $hoy): array
    {
        $esVigente = $periodo->esVigenteEn($hoy);
        $fechaInicioEfectiva = $periodo->fechaInicioEfectiva();

        if (! $periodo->activo) {
            $estadoVigenciaLabel = 'Inactivo';
        } elseif ($esVigente) {
            $estadoVigenciaLabel = 'Vigente';
        } elseif ($fechaInicioEfectiva !== null && $fechaInicioEfectiva->copy()->startOfDay()->gt($hoy)) {
            $estadoVigenciaLabel = 'Próximo · inicia '.$fechaInicioEfectiva->format('d/m/Y');
        } else {
            $estadoVigenciaLabel = 'Programado';
        }

        $matriculaRango = $periodo->esInscripcionContinua()
            ? 'Inscripción continua'
            : $this->formatearRangoFechas($periodo->matricula_inicio, $periodo->matricula_fin);

        $matriculaExtraRango = $periodo->tieneMatriculaExtraordinariaConfigurada()
            ? $this->formatearRangoFechas($periodo->matricula_extra_inicio, $periodo->matricula_extra_fin)
            : null;

        return [
            'id' => (int) $periodo->id,
            'docente_id' => (int) $periodo->docente_id,
            'institucion_id' => $periodo->institucion_id !== null ? (int) $periodo->institucion_id : null,
            'es_modo_institucion' => $periodo->esModoInstitucion(),
            'nomenclatura' => (string) $periodo->nomenclatura,
            'tipo_ciclo' => (string) $periodo->tipo_ciclo,
            'tipo_etiqueta' => $periodo->etiquetaTipoVisual(),
            'nombre' => (string) $periodo->nombre,
            'codigo' => (string) $periodo->codigo,
            'anio' => (int) $periodo->anio,
            'numero_ciclo' => $periodo->numero_ciclo !== null ? (int) $periodo->numero_ciclo : null,
            'tipo_matricula' => (string) $periodo->tipo_matricula,
            'es_inscripcion_continua' => $periodo->esInscripcionContinua(),
            'numero_horas' => $periodo->numero_horas !== null ? (int) $periodo->numero_horas : null,
            'tipo_horas' => $periodo->tipo_horas !== null ? (string) $periodo->tipo_horas : null,
            'cierre_notas_fecha' => $this->fechaComoYmd($periodo->cierre_notas_fecha),
            'cierre_notas_texto' => $this->formatearFechaTexto($periodo->cierre_notas_fecha),
            'matricula_inicio' => $this->fechaComoYmd($periodo->matricula_inicio),
            'matricula_fin' => $this->fechaComoYmd($periodo->matricula_fin),
            'matricula_rango' => $matriculaRango,
            'tiene_matricula_extraordinaria' => (bool) $periodo->tiene_matricula_extraordinaria,
            'matricula_extra_inicio' => $this->fechaComoYmd($periodo->matricula_extra_inicio),
            'matricula_extra_fin' => $this->fechaComoYmd($periodo->matricula_extra_fin),
            'matricula_extra_rango' => $matriculaExtraRango,
            'clases_inicio' => $this->fechaComoYmd($periodo->clases_inicio),
            'clases_fin' => $this->fechaComoYmd($periodo->clases_fin),
            'clases_rango' => $this->formatearRangoFechas($periodo->clases_inicio, $periodo->clases_fin),
            'activo' => (bool) $periodo->activo,
            'es_vigente' => $esVigente,
            'estado_vigencia_label' => $estadoVigenciaLabel,
            'configuracion_reglas' => $this->normalizarReglasParaModal($periodo),
        ];
    }

    /**
     * @param  array<int, int>  $eventoIds
     */
    private function eliminarEventosYNotificacionesPorIds(array $eventoIds): void
    {
        if ($eventoIds === []) {
            return;
        }

        if (CalendarioNotificacionService::tablaDisponible()) {
            CalendarioNotificacion::query()
                ->whereIn('origen_tipo', [
                    CalendarioNotificacion::ORIGEN_EVENTO,
                    CalendarioNotificacion::ORIGEN_EVENTO_CREADO,
                ])
                ->whereIn('origen_id', $eventoIds)
                ->delete();
        }

        if (Schema::hasTable('calendario_evento_grupo')) {
            DB::table('calendario_evento_grupo')
                ->whereIn('calendario_evento_id', $eventoIds)
                ->delete();
        }

        CalendarioEvento::query()
            ->whereIn('id', $eventoIds)
            ->delete();
    }

    private function invalidarCachesCalendario(int $docenteId): void
    {
        Cache::forget('calendario_periodo_activo_label');
        Cache::forget("calendario_periodo_activo_label:docente:{$docenteId}");
        CalendarioNotificacionService::invalidarCacheSyncGlobal();
        ContextoPeriodoDocenteService::limpiarCacheMemoria($docenteId);
        ContextoPeriodoDocenteService::invalidarCacheNavegacionDocente($docenteId);
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function esquemaTiposReglas(): array
    {
        return [
            'academico' => [
                'nota_minima_aprobatoria' => 'float',
                'permitir_nivelaciones_docente' => 'bool',
                'bloquear_matricula_por_reprobadas' => 'bool',
                'max_materias_reprobadas_permitidas' => 'int',
                'dias_tolerancia_registro_notas' => 'int',
                'dias_plazo_nivelaciones' => 'int',
                'editar_notas_tras_cierre_con_aval_admin' => 'bool',
                'promocion_automatica_semestre' => 'bool',
                'esquema_cortes' => 'string',
                'exigir_aprobacion_modulo_anterior' => 'bool',
                'criterio_aprobacion_curso' => 'string',
            ],
            'asistencia_horas' => [
                'exigir_asistencia_minima' => 'bool',
                'porcentaje_asistencia_minima' => 'float',
                'registrar_duracion_horas_sesion' => 'bool',
                'completar_por_horas_pactadas' => 'bool',
            ],
            'inscripcion_cartera' => [
                'bloquear_matricula_por_mora' => 'bool',
                'mora_maxima_permitida_cop' => 'int',
                'aplicar_recargo_matricula_extemporanea' => 'bool',
                'porcentaje_recargo_matricula_extemporanea' => 'float',
                'permitir_ingreso_cualquier_fecha' => 'bool',
                'regla_cobro_ingreso_tarde' => 'string',
                'cupo_maximo_grupo' => 'int',
                'cerrar_inscripciones_al_agotar_cupos' => 'bool',
                'permitir_inscripcion_extemporanea_sin_autorizacion' => 'bool',
            ],
            'notificaciones' => [
                'alertas_automaticas_inasistencia_y_mora' => 'bool',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $entrada
     * @return array<string, mixed>
     */
    private function prepararEntradaReglasParaValidar(array $entrada): array
    {
        $esquema = $this->esquemaTiposReglas();
        $limpia = [];

        foreach ($entrada as $bloque => $campos) {
            if (! is_array($campos)) {
                continue;
            }

            $limpia[$bloque] = [];

            foreach ($campos as $clave => $valor) {
                if (($esquema[$bloque][$clave] ?? null) === 'bool' && is_string($valor)) {
                    $bool = filter_var($valor, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    $limpia[$bloque][$clave] = $bool ?? $valor;
                } else {
                    $limpia[$bloque][$clave] = $valor;
                }
            }
        }

        return $limpia;
    }

    private function convertirValorRegla(mixed $valor, string $tipo, mixed $defecto): mixed
    {
        return match ($tipo) {
            'bool' => $this->normalizarBooleano($valor, (bool) $defecto),
            'int' => is_numeric($valor) ? (int) $valor : (int) $defecto,
            'float' => is_numeric($valor) ? round((float) $valor, 2) : (float) $defecto,
            default => is_scalar($valor) ? trim((string) $valor) : (string) $defecto,
        };
    }

    private function normalizarBooleano(mixed $valor, bool $defecto): bool
    {
        if (is_bool($valor)) {
            return $valor;
        }

        if ($valor === null) {
            return $defecto;
        }

        $filtrado = filter_var($valor, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $filtrado ?? (bool) $valor;
    }

    private function fechaNullableEntrada(mixed $fecha): ?string
    {
        if ($fecha instanceof CarbonInterface) {
            return $fecha->copy()->setTimezone(self::ZONA_HORARIA)->toDateString();
        }

        if (is_string($fecha)) {
            $limpia = trim($fecha);

            return $limpia !== '' ? $limpia : null;
        }

        return null;
    }

    private function fechaComoYmd(mixed $fecha): ?string
    {
        if ($fecha instanceof CarbonInterface) {
            return $fecha->format('Y-m-d');
        }

        if (is_string($fecha) && trim($fecha) !== '') {
            try {
                return Carbon::parse(trim($fecha), self::ZONA_HORARIA)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function formatearFechaTexto(mixed $fecha): ?string
    {
        $ymd = $this->fechaComoYmd($fecha);

        if ($ymd === null) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $ymd, self::ZONA_HORARIA)->format('d/m/Y');
        } catch (\Throwable) {
            return null;
        }
    }

    private function formatearRangoFechas(mixed $inicio, mixed $fin): string
    {
        $inicioTexto = $this->formatearFechaTexto($inicio);
        $finTexto = $this->formatearFechaTexto($fin);

        if ($inicioTexto !== null && $finTexto !== null) {
            return "{$inicioTexto} – {$finTexto}";
        }

        if ($inicioTexto !== null) {
            return "Desde {$inicioTexto}";
        }

        if ($finTexto !== null) {
            return "Hasta {$finTexto}";
        }

        return 'Sin fechas definidas';
    }
}
