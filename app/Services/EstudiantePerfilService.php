<?php

namespace App\Services;

use App\Models\Asistencia;
use App\Models\Calificacion;
use App\Models\CobroEstudiante;
use App\Models\DescuentoCobro;
use App\Models\Docente;
use App\Models\DocenteEstudiante;
use App\Models\Estudiante;
use App\Models\EstudianteDocumento;
use App\Models\EstudianteObservacion;
use App\Models\EstudiantePazYSalvo;
use App\Models\EstudianteReciboConsolidado;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\PagoCobro;
use App\Models\Periodo;
use App\Models\PeriodoCierreActa;
use App\Models\Programa;
use App\Models\ProgramaEstudiante;
use App\Models\ReporteDocente;
use App\Models\ReporteEstudiante;
use App\Models\TarifaCobro;
use App\Support\CobrosPresentacion;
use App\Support\EstudiantePresentacion;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EstudiantePerfilService
{
    public const ZONA_HORARIA = 'America/Bogota';

    /**
     * @var array<string, bool>
     */
    private static array $cacheEsquema = [];

    public static function tablaDocumentosDisponible(): bool
    {
        return self::verificarTabla('estudiante_documentos');
    }

    public static function tablaPazYSalvosDisponible(): bool
    {
        return self::verificarTabla('estudiante_paz_salvos');
    }

    public static function tablaRecibosConsolidadosDisponible(): bool
    {
        return self::verificarTabla('estudiante_recibos_consolidados');
    }

    public static function resetCacheTablas(): void
    {
        self::$cacheEsquema = [];

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');

        Cache::forget("schema_has_table:{$connection}:{$schema}:estudiante_documentos");
        Cache::forget("schema_has_table:{$connection}:{$schema}:estudiante_paz_salvos");
        Cache::forget("schema_has_table:{$connection}:{$schema}:estudiante_recibos_consolidados");
        Estudiante::resetCacheColumnas();
        EstudiantesDirectorioService::resetCacheTablas();
    }

    private static function verificarTabla(string $tabla): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable($tabla);
        }

        $connection = (string) config('database.default', 'pgsql');
        $schema = (string) config("database.connections.{$connection}.search_path", 'public');
        $clave = "schema_has_table:{$connection}:{$schema}:{$tabla}";

        if (array_key_exists($clave, self::$cacheEsquema)) {
            return self::$cacheEsquema[$clave];
        }

        $enCache = Cache::get($clave);
        if (is_bool($enCache)) {
            self::$cacheEsquema[$clave] = $enCache;

            return $enCache;
        }

        $existe = Schema::hasTable($tabla);
        Cache::put($clave, $existe, $existe ? now()->addHours(12) : now()->addSeconds(30));
        self::$cacheEsquema[$clave] = $existe;

        return $existe;
    }

    /**
     * Carga toda la información del perfil completo del estudiante acotada estrictamente al docente.
     *
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function cargarPerfilCompleto(Docente $docente, int $estudianteId): array
    {
        $docenteId = (int) $docente->id;
        $directorioService = app(EstudiantesDirectorioService::class);

        if (! $directorioService->estudiantePerteneceADocente($docenteId, $estudianteId)) {
            throw new AuthorizationException('No tienes acceso al perfil de este estudiante.');
        }

        $estudiante = Estudiante::query()->with('user')->findOrFail($estudianteId);
        $user = $estudiante->user;
        $cobrosActivo = CobrosService::moduloActivoParaDocente($docenteId);
        $colsIdentidad = Estudiante::columnasIdentidadDisponibles();
        $colDatosPerfil = Estudiante::columnaDatosPerfilDisponible();
        $tieneColPeriodo = Grupo::columnaPeriodoDisponible() && PeriodoService::tablaDisponible();
        $tieneColPrograma = Grupo::columnaProgramaDisponible() && ProgramaService::tablaDisponible();
        $tieneProgEst = ProgramaService::tablaProgramaEstudiantesDisponible();
        $tieneVinculos = EstudiantesDirectorioService::tablaDocenteEstudiantesDisponible();

        // Todos los grupos del docente donde el estudiante está inscrito (activos y cerrados)
        $relacionesGrupos = ['materia'];
        if ($tieneColPeriodo) {
            $relacionesGrupos[] = 'periodo';
        }
        if ($tieneColPrograma) {
            $relacionesGrupos[] = 'programa.periodo';
        }

        $gruposDocente = Grupo::query()
            ->where('docente_id', $docenteId)
            ->whereHas('estudiantes', static fn ($q) => $q->where('estudiantes.id', $estudianteId))
            ->with($relacionesGrupos)
            ->orderByDesc('anio')
            ->orderByDesc('semestre')
            ->orderByDesc('id')
            ->get();

        // Cargar también todos los grupos del docente en memoria para el sidebar (0 SQL extra)
        $todosGruposDocente = Grupo::query()
            ->where('docente_id', $docenteId)
            ->with(array_values(array_unique(array_filter(['materia', $tieneColPeriodo ? 'periodo' : null]))))
            ->orderByDesc('anio')
            ->orderBy('semestre')
            ->orderBy('id')
            ->get();
        $docente->setRelation('grupos', $todosGruposDocente);

        $grupoIdsEst = $gruposDocente->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        // Vínculo explícito docente_estudiantes
        $vinculo = $tieneVinculos
            ? DocenteEstudiante::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->with(['programa.periodo', 'periodo'])
                ->first()
            : null;

        // Inscripción más reciente en programa_estudiantes (cuando Cobros activo)
        $inscripcionPrograma = null;
        if ($cobrosActivo && $tieneProgEst) {
            $inscripcionPrograma = ProgramaEstudiante::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->with(['programa.periodo', 'periodo'])
                ->orderByDesc('matriculado_at')
                ->orderByDesc('id')
                ->first();
        }

        // Programas disponibles del docente para edición y paz y salvo
        $programasDisponibles = [];
        if ($cobrosActivo && ProgramaService::tablaDisponible()) {
            $programasDisponibles = Programa::query()
                ->delDocente($docenteId)
                ->with('periodo')
                ->orderByDesc('activo')
                ->orderBy('nombre')
                ->get()
                ->map(static fn (Programa $p): array => [
                    'id' => (int) $p->id,
                    'nombre' => (string) $p->nombre,
                    'periodo_id' => $p->periodo_id !== null ? (int) $p->periodo_id : null,
                    'tipo_ciclo' => $p->periodo?->tipo_ciclo,
                ])
                ->all();
        }

        // Determinar programa y ciclo cursando
        $programaId = null;
        $programaNombre = null;
        $programaModalidad = null;
        $tipoCicloProg = null;
        $cicloCursando = null;

        if ($cobrosActivo) {
            if ($inscripcionPrograma instanceof ProgramaEstudiante && $inscripcionPrograma->programa instanceof Programa) {
                $programaId = (int) $inscripcionPrograma->programa->id;
                $programaNombre = (string) $inscripcionPrograma->programa->nombre;
                $programaModalidad = $inscripcionPrograma->programa->etiquetaModalidad();
                $tipoCicloProg = $inscripcionPrograma->programa->periodo?->tipo_ciclo;
                $cicloCursando = $inscripcionPrograma->ciclo_cursando !== null ? (int) $inscripcionPrograma->ciclo_cursando : null;
            } elseif ($vinculo?->programa instanceof Programa) {
                $programaId = (int) $vinculo->programa->id;
                $programaNombre = (string) $vinculo->programa->nombre;
                $programaModalidad = $vinculo->programa->etiquetaModalidad();
                $tipoCicloProg = $vinculo->programa->periodo?->tipo_ciclo;
                $cicloCursando = $vinculo->ciclo_cursando !== null ? (int) $vinculo->ciclo_cursando : null;
            } else {
                foreach ($gruposDocente as $g) {
                    if ($tieneColPrograma && $g->programa instanceof Programa) {
                        $programaId = (int) $g->programa->id;
                        $programaNombre = (string) $g->programa->nombre;
                        $programaModalidad = $g->programa->etiquetaModalidad();
                        $tipoCicloProg = $g->programa->periodo?->tipo_ciclo;
                        break;
                    }
                }
            }
        }

        if ($cicloCursando === null && $vinculo?->ciclo_cursando !== null) {
            $cicloCursando = (int) $vinculo->ciclo_cursando;
        }
        if ($tipoCicloProg === null && $gruposDocente->isNotEmpty() && $gruposDocente->first()->periodo instanceof Periodo) {
            $tipoCicloProg = $gruposDocente->first()->periodo->tipo_ciclo;
        }

        $semestreEtiqueta = EstudiantePresentacion::etiquetaNivelCiclo($cicloCursando, $tipoCicloProg);
        if ($semestreEtiqueta === null) {
            $primerGrupoActivo = $gruposDocente->first(static fn (Grupo $g): bool => $g->esEditable());
            if ($primerGrupoActivo instanceof Grupo && $primerGrupoActivo->semestre !== null) {
                $semestreEtiqueta = 'Semestre '.$primerGrupoActivo->semestre;
            }
        }

        // Asistencia en todos los grupos del estudiante con el docente
        $asistenciaDesglose = ['presente' => 0, 'tarde' => 0, 'excusa' => 0, 'ausente' => 0, 'total' => 0];
        $asistenciaPorcentaje = null;
        if ($grupoIdsEst !== [] && Schema::hasTable('asistencias')) {
            $conteosAsist = Asistencia::query()
                ->whereIn('grupo_id', $grupoIdsEst)
                ->where('estudiante_id', $estudianteId)
                ->selectRaw('presente, COUNT(*) as total')
                ->groupBy('presente')
                ->pluck('total', 'presente');

            foreach (['presente', 'tarde', 'excusa', 'ausente'] as $clave) {
                $asistenciaDesglose[$clave] = (int) ($conteosAsist->get($clave) ?? 0);
            }
            $asistenciaDesglose['total'] = array_sum([
                $asistenciaDesglose['presente'],
                $asistenciaDesglose['tarde'],
                $asistenciaDesglose['excusa'],
                $asistenciaDesglose['ausente'],
            ]);
            if ($asistenciaDesglose['total'] > 0) {
                $asistenciaPorcentaje = round(
                    (($asistenciaDesglose['presente'] + $asistenciaDesglose['tarde']) / $asistenciaDesglose['total']) * 100,
                    1
                );
            }
        }

        // Notas y calificaciones históricas agrupadas
        $notasData = $this->construirNotasYCalificaciones(
            $gruposDocente,
            $estudianteId,
            $cobrosActivo,
            $programaNombre,
            trim((string) ($user?->name ?? 'Estudiante')),
            $semestreEtiqueta,
            $asistenciaPorcentaje
        );

        // Estado de cuenta (SOLO si Cobros y Pagos está activo)
        $estadoCuenta = null;
        $estadoMatricula = DocenteEstudiante::ESTADO_SIN_MATRICULA;
        $estadoCuentaBadge = CobroEstudiante::ESTADO_EN_ESPERA;
        $becaActivaTexto = null;

        if ($cobrosActivo && CobrosService::tablasDisponibles()) {
            $estadoCuenta = $this->construirEstadoCuenta($docente, $estudianteId, $programaId, $programaNombre);
            $estadoCuentaBadge = (string) ($estadoCuenta['resumen']['estado_consolidado'] ?? CobroEstudiante::ESTADO_EN_ESPERA);

            $estadoExplicito = $vinculo?->estado_matricula;
            if (in_array($estadoExplicito, [DocenteEstudiante::ESTADO_EGRESADO, DocenteEstudiante::ESTADO_RETIRADO], true)) {
                $estadoMatricula = $estadoExplicito;
            } elseif ($estadoCuenta['matriculado_por_cobro']) {
                $estadoMatricula = DocenteEstudiante::ESTADO_MATRICULADO;
            } elseif (in_array($estadoExplicito, DocenteEstudiante::ESTADOS_MATRICULA, true)) {
                $estadoMatricula = $estadoExplicito;
            } else {
                $estadoMatricula = DocenteEstudiante::ESTADO_SIN_MATRICULA;
            }

            if (CobrosService::columnasBecasDisponibles()) {
                $beca = DescuentoCobro::query()
                    ->where('docente_id', $docenteId)
                    ->where('es_beca', true)
                    ->where('estudiante_id', $estudianteId)
                    ->where('activo', true)
                    ->orderByDesc('id')
                    ->first();

                if ($beca instanceof DescuentoCobro) {
                    $valorTexto = $beca->tipo_valor === DescuentoCobro::TIPO_PORCENTAJE
                        ? (int) $beca->valor.'%'
                        : CobrosPresentacion::formatearCop((int) $beca->valor);
                    $becaActivaTexto = "{$beca->nombre} ({$valorTexto})";
                }
            }
        }

        // Documentos del estudiante
        $documentos = $this->construirDocumentos($docenteId, $estudianteId);

        // Seguimiento (observaciones + reportes docente + reportes estudiante)
        $seguimiento = $this->construirSeguimiento($docenteId, $estudianteId, $grupoIdsEst);

        // Información personal (básica + datos_perfil extendidos)
        $datosPerfil = $colDatosPerfil && is_array($estudiante->getAttribute('datos_perfil'))
            ? $estudiante->getAttribute('datos_perfil')
            : [];

        $nombre = trim((string) ($user?->name ?? 'Estudiante'));
        $email = trim((string) ($user?->email ?? ''));
        $tipoDoc = $colsIdentidad ? ($estudiante->getAttribute('tipo_documento') ? strtoupper(trim((string) $estudiante->getAttribute('tipo_documento'))) : null) : null;
        $docNum = $colsIdentidad ? ($estudiante->getAttribute('documento_identidad') ? trim((string) $estudiante->getAttribute('documento_identidad')) : null) : null;
        $celularRaw = $estudiante->celularEfectivo();

        $fechaNacimientoRaw = trim((string) ($datosPerfil['fecha_nacimiento'] ?? ''));
        $fechaNacimientoTexto = null;
        if ($fechaNacimientoRaw !== '') {
            try {
                $fn = Carbon::parse($fechaNacimientoRaw);
                $edad = $fn->age;
                $fechaNacimientoTexto = $fn->locale('es')->translatedFormat('d \d\e F \d\e Y')." ({$edad} años)";
            } catch (\Throwable) {
                $fechaNacimientoTexto = $fechaNacimientoRaw;
            }
        }

        $fechaIngresoRaw = trim((string) ($datosPerfil['fecha_ingreso'] ?? ''));
        $fechaIngresoTexto = null;
        if ($fechaIngresoRaw !== '') {
            try {
                $fechaIngresoTexto = Carbon::parse($fechaIngresoRaw)->locale('es')->translatedFormat('d \d\e F \d\e Y');
            } catch (\Throwable) {
                $fechaIngresoTexto = $fechaIngresoRaw;
            }
        } elseif ($inscripcionPrograma?->matriculado_at) {
            $fechaIngresoTexto = $inscripcionPrograma->matriculado_at->copy()->timezone(self::ZONA_HORARIA)->locale('es')->translatedFormat('d \d\e F \d\e Y');
        }

        $anioCodigo = $gruposDocente->first()?->anio ?? (int) date('Y');
        $jornadaActual = trim((string) ($datosPerfil['jornada'] ?? ''));
        if ($jornadaActual === '' && $gruposDocente->isNotEmpty()) {
            $jornadaActual = (string) ($gruposDocente->first()->jornada ?? '');
        }

        $gruposActivosNombres = $gruposDocente
            ->filter(static fn (Grupo $g): bool => $g->esEditable())
            ->map(static fn (Grupo $g): string => (string) ($g->materia?->nombre ?? 'Asignatura'))
            ->unique()
            ->values()
            ->all();

        $estadoAcademicoTexto = match ($notasData['resumen']['estado_academico']) {
            'en_riesgo' => 'En riesgo académico',
            'al_dia' => 'Regular · Al día',
            default => 'Sin calificaciones',
        };

        $infoPersonal = [
            'identidad' => [
                'nombre_completo' => $nombre,
                'tipo_documento_codigo' => $tipoDoc,
                'tipo_documento_label' => $this->etiquetaTipoDocumento($tipoDoc),
                'documento_numero' => $docNum,
                'documento_formateado' => EstudiantePresentacion::formatearDocumento($tipoDoc, $docNum),
                'fecha_nacimiento_raw' => $fechaNacimientoRaw,
                'fecha_nacimiento_texto' => $fechaNacimientoTexto,
                'lugar_nacimiento' => $this->valorTexto($datosPerfil['lugar_nacimiento'] ?? null),
                'genero' => $this->valorTexto($datosPerfil['genero'] ?? null),
                'estado_civil' => $this->valorTexto($datosPerfil['estado_civil'] ?? null),
                'correo_institucional' => $email,
            ],
            'contacto' => [
                'celular_principal' => $celularRaw,
                'celular_formateado' => EstudiantePresentacion::formatearCelular($celularRaw),
                'whatsapp_url' => EstudiantePresentacion::urlWhatsapp($celularRaw),
                'celular_secundario' => $this->valorTexto($datosPerfil['celular_secundario'] ?? null),
                'telefono_fijo' => $this->valorTexto($datosPerfil['telefono_fijo'] ?? null),
                'correo_personal' => $this->valorTexto($datosPerfil['correo_personal'] ?? null),
                'canal_preferido' => $this->valorTexto($datosPerfil['canal_preferido'] ?? null),
            ],
            'matricula_programa' => [
                'programa_id' => $programaId,
                'programa_nombre' => $programaNombre ?? ($estudiante->carrera ? trim((string) $estudiante->carrera) : null),
                'enfasis' => $this->valorTexto($datosPerfil['enfasis'] ?? null) ?? $programaModalidad,
                'semestre_etiqueta' => $semestreEtiqueta,
                'ciclo_cursando' => $cicloCursando,
                'jornada' => $jornadaActual !== '' ? $jornadaActual : null,
                'estado_matricula' => $estadoMatricula,
                'fecha_ingreso_raw' => $fechaIngresoRaw,
                'fecha_ingreso_texto' => $fechaIngresoTexto,
                'estado_academico' => $estadoAcademicoTexto,
                'beca_convenio' => $becaActivaTexto,
            ],
            'residencia' => [
                'direccion' => $this->valorTexto($datosPerfil['direccion'] ?? null),
                'ciudad' => $this->valorTexto($datosPerfil['ciudad'] ?? null),
                'estrato' => $this->valorTexto($datosPerfil['estrato'] ?? null),
                'tipo_vivienda' => $this->valorTexto($datosPerfil['tipo_vivienda'] ?? null),
                'tiempo_residencia' => $this->valorTexto($datosPerfil['tiempo_residencia'] ?? null),
            ],
            'emergencia_salud' => [
                'contacto_emergencia' => $this->valorTexto($datosPerfil['contacto_emergencia'] ?? null),
                'celular_emergencia' => $this->valorTexto($datosPerfil['celular_emergencia'] ?? null),
                'segundo_contacto' => $this->valorTexto($datosPerfil['segundo_contacto'] ?? null),
                'grupo_sanguineo' => $this->valorTexto($datosPerfil['grupo_sanguineo'] ?? null),
                'eps' => $this->valorTexto($datosPerfil['eps'] ?? null),
                'alergias' => $this->valorTexto($datosPerfil['alergias'] ?? null),
            ],
            'resumen_rapido' => [
                'promedio' => $notasData['resumen']['promedio_general'],
                'asistencia_porcentaje' => $asistenciaPorcentaje,
                'asistencia_desglose' => $asistenciaDesglose,
                'estado_financiero' => $cobrosActivo ? $estadoCuentaBadge : null,
                'grupos_activos' => $gruposActivosNombres,
                'ultima_actualizacion' => $estudiante->updated_at?->copy()->timezone(self::ZONA_HORARIA)->format('d/m/Y H:i'),
            ],
        ];

        return [
            'cobros_activo' => $cobrosActivo,
            'tablas_disponibles' => [
                'datos_perfil' => $colDatosPerfil,
                'documentos' => self::tablaDocumentosDisponible(),
                'paz_salvos' => self::tablaPazYSalvosDisponible(),
                'recibos_consolidados' => self::tablaRecibosConsolidadosDisponible(),
                'observaciones' => EstudiantesDirectorioService::tablaObservacionesDisponible(),
            ],
            'encabezado' => [
                'id' => $estudianteId,
                'codigo' => EstudiantePresentacion::codigoEstudiante($estudianteId, $anioCodigo),
                'nombre' => $nombre,
                'email' => $email,
                'iniciales' => EstudiantePresentacion::iniciales($nombre),
                'paleta' => EstudiantePresentacion::colorTarjeta($estudianteId),
                'programa_nombre' => $programaNombre ?? ($estudiante->carrera ? trim((string) $estudiante->carrera) : null),
                'semestre_etiqueta' => $semestreEtiqueta,
                'documento_formateado' => EstudiantePresentacion::formatearDocumento($tipoDoc, $docNum),
                'celular_formateado' => EstudiantePresentacion::formatearCelular($celularRaw),
                'whatsapp_url' => EstudiantePresentacion::urlWhatsapp($celularRaw),
                'estado_matricula' => $estadoMatricula,
                'estado_cuenta' => $estadoCuentaBadge,
            ],
            'informacion_personal' => $infoPersonal,
            'notas_calificaciones' => $notasData,
            'estado_cuenta' => $estadoCuenta,
            'documentos' => $documentos,
            'seguimiento' => $seguimiento,
            'programas_disponibles' => $programasDisponibles,
            'grupos_docente' => $gruposDocente->map(static fn (Grupo $g): array => [
                'id' => (int) $g->id,
                'nombre' => (string) ($g->materia?->nombre ?? 'Asignatura'),
                'ciclo' => $g->etiquetaCiclo(),
            ])->values()->all(),
            'datos_perfil_raw' => $datosPerfil,
        ];
    }

    /**
     * Actualiza la información personal, extendida y académica/matrícula del estudiante.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws AuthorizationException|ValidationException
     */
    public function actualizarPerfilCompleto(Docente $docente, int $estudianteId, array $datos): void
    {
        $docenteId = (int) $docente->id;

        if (! app(EstudiantesDirectorioService::class)->estudiantePerteneceADocente($docenteId, $estudianteId)) {
            throw new AuthorizationException('No tienes permisos para editar el perfil de este estudiante.');
        }

        $cobrosActivo = CobrosService::moduloActivoParaDocente($docenteId);

        $validador = Validator::make($datos, [
            'nombre' => ['required', 'string', 'max:255'],
            'tipo_documento' => ['nullable', 'string', 'max:15'],
            'documento_identidad' => ['nullable', 'string', 'max:40'],
            'celular' => ['nullable', 'string', 'max:30'],
            'fecha_nacimiento' => ['nullable', 'date'],
            'lugar_nacimiento' => ['nullable', 'string', 'max:120'],
            'genero' => ['nullable', 'string', 'max:40'],
            'estado_civil' => ['nullable', 'string', 'max:40'],
            'celular_secundario' => ['nullable', 'string', 'max:30'],
            'telefono_fijo' => ['nullable', 'string', 'max:30'],
            'correo_personal' => ['nullable', 'email', 'max:180'],
            'canal_preferido' => ['nullable', 'string', 'max:60'],
            'direccion' => ['nullable', 'string', 'max:200'],
            'ciudad' => ['nullable', 'string', 'max:120'],
            'estrato' => ['nullable', 'string', 'max:30'],
            'tipo_vivienda' => ['nullable', 'string', 'max:60'],
            'tiempo_residencia' => ['nullable', 'string', 'max:60'],
            'contacto_emergencia' => ['nullable', 'string', 'max:150'],
            'celular_emergencia' => ['nullable', 'string', 'max:30'],
            'segundo_contacto' => ['nullable', 'string', 'max:180'],
            'grupo_sanguineo' => ['nullable', 'string', 'max:20'],
            'eps' => ['nullable', 'string', 'max:120'],
            'alergias' => ['nullable', 'string', 'max:250'],
            'enfasis' => ['nullable', 'string', 'max:120'],
            'jornada' => ['nullable', 'string', 'max:40'],
            'fecha_ingreso' => ['nullable', 'date'],
            'estado_matricula' => ['nullable', Rule::in(DocenteEstudiante::ESTADOS_MATRICULA)],
            'programa_id' => ['nullable', 'integer'],
            'ciclo_cursando' => ['nullable', 'integer', 'min:1', 'max:20'],
        ], [
            'nombre.required' => 'El nombre completo del estudiante es obligatorio.',
            'correo_personal.email' => 'El correo personal debe ser un correo válido.',
        ]);

        $v = $validador->validate();

        $programaId = null;
        if ($cobrosActivo && ! empty($v['programa_id']) && ProgramaService::tablaDisponible()) {
            $prog = Programa::query()->delDocente($docenteId)->find((int) $v['programa_id']);
            if ($prog instanceof Programa) {
                $programaId = (int) $prog->id;
            }
        }

        DB::transaction(function () use ($docenteId, $estudianteId, $cobrosActivo, $v, $programaId): void {
            $estudiante = Estudiante::query()->with('user')->findOrFail($estudianteId);

            if ($estudiante->user !== null) {
                $estudiante->user->name = trim((string) $v['nombre']);
                $estudiante->user->save();
            }

            $tipoDoc = $this->valorTexto($v['tipo_documento'] ?? null);
            $docNum = $this->valorTexto($v['documento_identidad'] ?? null);
            $celular = $this->valorTexto($v['celular'] ?? null);

            if ($tipoDoc !== null) {
                $tipoDoc = strtoupper($tipoDoc);
            } elseif ($docNum !== null) {
                $tipoDoc = 'CC';
            }

            $estudiante->telefono = $celular;

            if (Estudiante::columnasIdentidadDisponibles()) {
                $estudiante->setAttribute('tipo_documento', $tipoDoc);
                $estudiante->setAttribute('documento_identidad', $docNum);
                $estudiante->setAttribute('celular', $celular);
            }

            if (Estudiante::columnaDatosPerfilDisponible()) {
                $actual = is_array($estudiante->getAttribute('datos_perfil'))
                    ? $estudiante->getAttribute('datos_perfil')
                    : [];

                $camposExtendidos = [
                    'fecha_nacimiento', 'lugar_nacimiento', 'genero', 'estado_civil',
                    'celular_secundario', 'telefono_fijo', 'correo_personal', 'canal_preferido',
                    'direccion', 'ciudad', 'estrato', 'tipo_vivienda', 'tiempo_residencia',
                    'contacto_emergencia', 'celular_emergencia', 'segundo_contacto',
                    'grupo_sanguineo', 'eps', 'alergias', 'enfasis', 'jornada', 'fecha_ingreso',
                ];

                foreach ($camposExtendidos as $campo) {
                    $actual[$campo] = $this->valorTexto($v[$campo] ?? null);
                }

                $estudiante->setAttribute('datos_perfil', $actual);
            }

            $estudiante->save();

            if (EstudiantesDirectorioService::tablaDocenteEstudiantesDisponible()) {
                $atributosVinculo = [];
                if (isset($v['estado_matricula'])) {
                    $atributosVinculo['estado_matricula'] = $v['estado_matricula'];
                }
                if ($cobrosActivo) {
                    $atributosVinculo['programa_id'] = $programaId;
                }

                if ($atributosVinculo !== []) {
                    DocenteEstudiante::query()->updateOrCreate(
                        [
                            'docente_id' => $docenteId,
                            'estudiante_id' => $estudianteId,
                        ],
                        $atributosVinculo
                    );
                }
            }

            if ($cobrosActivo && $programaId !== null && ProgramaService::tablaProgramaEstudiantesDisponible()) {
                ProgramaEstudiante::query()->firstOrCreate(
                    [
                        'docente_id' => $docenteId,
                        'programa_id' => $programaId,
                        'estudiante_id' => $estudianteId,
                    ],
                    []
                );
            }
        });
    }

    /**
     * Sube un documento personal del estudiante al disco privado `local`.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws AuthorizationException|ValidationException
     */
    public function subirDocumento(
        Docente $docente,
        int $estudianteId,
        UploadedFile $archivo,
        array $datos
    ): EstudianteDocumento {
        $docenteId = (int) $docente->id;

        if (! self::tablaDocumentosDisponible()) {
            throw ValidationException::withMessages([
                'documento' => 'La tabla estudiante_documentos aún no está disponible. Ejecuta la migración pendiente.',
            ]);
        }

        if (! app(EstudiantesDirectorioService::class)->estudiantePerteneceADocente($docenteId, $estudianteId)) {
            throw new AuthorizationException('No tienes permisos para subir documentos a este estudiante.');
        }

        $v = Validator::make($datos, [
            'categoria' => ['required', Rule::in(EstudianteDocumento::CATEGORIAS)],
            'titulo' => ['required', 'string', 'max:180'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
        ], [
            'titulo.required' => 'Ingresa un título o nombre descriptivo para el documento.',
        ])->validate();

        $extension = strtolower((string) $archivo->getClientOriginalExtension());
        if (! in_array($extension, EstudianteDocumento::EXTENSIONES_PERMITIDAS, true)) {
            throw ValidationException::withMessages([
                'documentoArchivo' => 'Tipo de archivo no permitido. Usa PDF, JPG, JPEG, PNG, WEBP, DOC o DOCX.',
            ]);
        }

        if (($archivo->getSize() ?? 0) > EstudianteDocumento::MAX_TAMANO_KB * 1024) {
            throw ValidationException::withMessages([
                'documentoArchivo' => 'El archivo supera el tamaño máximo permitido (10 MB).',
            ]);
        }

        $carpeta = EstudianteDocumento::CARPETA_PRIVADA."/docente-{$docenteId}/est-{$estudianteId}";
        $nombreArchivoDisco = Str::uuid()->toString().'.'.$extension;
        $rutaRelativa = $archivo->storeAs($carpeta, $nombreArchivoDisco, 'local');

        if (! is_string($rutaRelativa) || $rutaRelativa === '') {
            throw ValidationException::withMessages([
                'documentoArchivo' => 'No se pudo almacenar el documento en el servidor.',
            ]);
        }

        $nombreOriginal = basename((string) $archivo->getClientOriginalName());
        $nombreOriginal = mb_substr($nombreOriginal !== '' ? $nombreOriginal : "documento.{$extension}", 0, 250, 'UTF-8');

        try {
            return EstudianteDocumento::create([
                'docente_id' => $docenteId,
                'estudiante_id' => $estudianteId,
                'categoria' => (string) $v['categoria'],
                'titulo' => trim((string) $v['titulo']),
                'descripcion' => $this->valorTexto($v['descripcion'] ?? null),
                'archivo_ruta' => $rutaRelativa,
                'archivo_nombre' => $nombreOriginal,
                'archivo_extension' => $extension,
                'archivo_tamano' => (int) ($archivo->getSize() ?? 0),
                'subido_por_user_id' => $docente->user_id !== null ? (int) $docente->user_id : null,
            ]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($rutaRelativa);
            throw $e;
        }
    }

    /**
     * Elimina un documento personal del estudiante verificando propiedad del docente.
     *
     * @throws AuthorizationException
     */
    public function eliminarDocumento(Docente $docente, int $documentoId): void
    {
        $documento = EstudianteDocumento::query()->findOrFail($documentoId);

        if ((int) $documento->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('No tienes permisos para eliminar este documento.');
        }

        $ruta = trim((string) $documento->archivo_ruta);
        $documento->delete();

        if (
            $ruta !== ''
            && str_starts_with($ruta, EstudianteDocumento::CARPETA_PRIVADA.'/')
            && ! str_contains($ruta, '..')
            && ! str_contains($ruta, '\\')
            && ! str_contains($ruta, "\0")
        ) {
            Storage::disk('local')->delete($ruta);
        }
    }

    /**
     * Elimina una observación propia del docente.
     *
     * @throws AuthorizationException
     */
    public function eliminarObservacion(Docente $docente, int $observacionId): void
    {
        $obs = EstudianteObservacion::query()->findOrFail($observacionId);

        if ((int) $obs->docente_id !== (int) $docente->id) {
            throw new AuthorizationException('No tienes permisos para eliminar esta observación.');
        }

        $obs->delete();
    }

    /**
     * Genera y guarda un Paz y Salvo para el estudiante (exige saldo 0 en el alcance seleccionado).
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws AuthorizationException|ValidationException
     */
    public function generarPazYSalvo(Docente $docente, int $estudianteId, array $datos = []): EstudiantePazYSalvo
    {
        $docenteId = (int) $docente->id;

        if (! CobrosService::moduloActivoParaDocente($docenteId)) {
            throw ValidationException::withMessages([
                'pazYSalvo' => 'Activa el módulo Cobros y Pagos para emitir un Paz y Salvo.',
            ]);
        }

        if (! self::tablaPazYSalvosDisponible()) {
            throw ValidationException::withMessages([
                'pazYSalvo' => 'La tabla estudiante_paz_salvos aún no está disponible. Ejecuta la migración pendiente.',
            ]);
        }

        if (! app(EstudiantesDirectorioService::class)->estudiantePerteneceADocente($docenteId, $estudianteId)) {
            throw new AuthorizationException('No tienes permisos para emitir Paz y Salvo a este estudiante.');
        }

        $periodoId = isset($datos['periodo_id']) && is_numeric($datos['periodo_id']) && (int) $datos['periodo_id'] > 0
            ? (int) $datos['periodo_id']
            : null;
        $programaId = isset($datos['programa_id']) && is_numeric($datos['programa_id']) && (int) $datos['programa_id'] > 0
            ? (int) $datos['programa_id']
            : null;
        $concepto = $this->valorTexto($datos['concepto'] ?? null) ?? 'Paz y Salvo Académico y Financiero';
        $observacion = $this->valorTexto($datos['observacion'] ?? null);

        $cobrosWith = CobrosService::columnaTarifaOrigenDisponible()
            ? ['tarifa', 'tarifa.tarifaOrigen']
            : ['tarifa'];

        $cobrosQuery = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->with($cobrosWith);

        if ($periodoId !== null && CobrosService::columnasPeriodoYAlertaMesSiguienteDisponibles()) {
            $cobrosQuery->whereHas('tarifa', static fn ($q) => $q->where('periodo_id', $periodoId));
        }

        $cobrosRaw = $cobrosQuery->get();
        $preferenciaFinanciar = CobrosService::tablaPreferenciasEstudiantesDisponible()
            ? (bool) DB::table('cobros_preferencias_estudiantes')
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->value('financiar_a_meses')
            : false;

        $cobros = app(CobrosService::class)->filtrarCobrosContablesPorEstudiante(
            $cobrosRaw,
            [$estudianteId => $preferenciaFinanciar],
            $programaId !== null ? [$estudianteId => $programaId] : []
        )['contables'];

        $totalPagado = (int) $cobros->sum('pagado');
        $saldoPendiente = (int) $cobros->sum('saldo');

        if ($saldoPendiente > 0) {
            throw ValidationException::withMessages([
                'pazYSalvo' => 'No se puede emitir el Paz y Salvo porque el estudiante tiene un saldo pendiente de '
                    .CobrosPresentacion::formatearCop($saldoPendiente, true).'.',
            ]);
        }

        // Si no hay cobros en el período, sumar pagos registrados como respaldo informativo
        if ($totalPagado === 0 && $periodoId === null) {
            $totalPagado = (int) PagoCobro::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->sum('monto');
        }

        $anio = (int) Carbon::now(self::ZONA_HORARIA)->format('Y');
        $numero = $this->generarNumeroUnicoPazYSalvo($anio);

        return EstudiantePazYSalvo::create([
            'numero_certificado' => $numero,
            'docente_id' => $docenteId,
            'estudiante_id' => $estudianteId,
            'periodo_id' => $periodoId,
            'programa_id' => $programaId,
            'concepto' => mb_substr($concepto, 0, 180, 'UTF-8'),
            'estado_al_emitir' => 'al_dia',
            'total_pagado' => max(0, $totalPagado),
            'saldo_al_emitir' => 0,
            'observacion' => $observacion,
            'emitido_at' => Carbon::now(self::ZONA_HORARIA),
        ]);
    }

    /**
     * Genera y guarda un Recibo Consolidado con todos los valores pagados hasta la fecha.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function generarReciboConsolidado(
        Docente $docente,
        int $estudianteId,
        ?string $observacion = null,
        ?int $programaId = null,
        ?int $periodoId = null
    ): EstudianteReciboConsolidado {
        $docenteId = (int) $docente->id;

        if (! CobrosService::moduloActivoParaDocente($docenteId)) {
            throw ValidationException::withMessages([
                'reciboConsolidado' => 'Activa el módulo Cobros y Pagos para generar recibos consolidados.',
            ]);
        }

        if (! self::tablaRecibosConsolidadosDisponible()) {
            throw ValidationException::withMessages([
                'reciboConsolidado' => 'La tabla estudiante_recibos_consolidados aún no está disponible. Ejecuta la migración pendiente.',
            ]);
        }

        if (! app(EstudiantesDirectorioService::class)->estudiantePerteneceADocente($docenteId, $estudianteId)) {
            throw new AuthorizationException('No tienes permisos para generar recibos de este estudiante.');
        }

        $pagos = PagoCobro::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->with(['tarifa', 'cobroEstudiante'])
            ->orderBy('fecha_pago')
            ->orderBy('id')
            ->get();

        $totalPagado = (int) $pagos->sum('monto');
        if ($totalPagado <= 0 || $pagos->isEmpty()) {
            throw ValidationException::withMessages([
                'reciboConsolidado' => 'El estudiante aún no registra pagos para generar un recibo consolidado.',
            ]);
        }

        $cobrosWithRec = CobrosService::columnaTarifaOrigenDisponible()
            ? ['tarifa', 'tarifa.tarifaOrigen']
            : ['tarifa'];

        $cobrosRawRec = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->with($cobrosWithRec)
            ->get();

        $preferenciaFinRec = CobrosService::tablaPreferenciasEstudiantesDisponible()
            ? (bool) DB::table('cobros_preferencias_estudiantes')
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->value('financiar_a_meses')
            : false;

        $cobros = app(CobrosService::class)->filtrarCobrosContablesPorEstudiante(
            $cobrosRawRec,
            [$estudianteId => $preferenciaFinRec],
            $programaId !== null ? [$estudianteId => $programaId] : []
        )['contables'];

        $totalFacturado = max($totalPagado, (int) $cobros->sum('valor_neto'));
        $saldoPendiente = (int) $cobros->sum('saldo');

        $detallePagos = $pagos->map(static fn (PagoCobro $p): array => [
            'pago_id' => (int) $p->id,
            'numero_recibo' => (string) $p->numero_recibo,
            'fecha_pago' => $p->fecha_pago?->format('d/m/Y') ?? '—',
            'concepto' => (string) ($p->cobroEstudiante?->etiqueta_concepto ?? $p->tarifa?->nombre ?? 'Concepto'),
            'metodo_pago' => CobrosPresentacion::etiquetaMetodoPago((string) $p->metodo_pago),
            'tipo_pago' => $p->tipo_pago === PagoCobro::TIPO_ABONO ? 'Abono' : 'Pago total',
            'descuento' => (int) $p->descuento_aplicado_monto,
            'beca' => CobrosService::columnasBecaEnPagosDisponibles() ? (int) ($p->getAttribute('beca_aplicada_monto') ?? 0) : 0,
            'monto' => (int) $p->monto,
        ])->values()->all();

        $anio = (int) Carbon::now(self::ZONA_HORARIA)->format('Y');
        $numero = $this->generarNumeroUnicoReciboConsolidado($anio);

        return EstudianteReciboConsolidado::create([
            'numero_recibo' => $numero,
            'docente_id' => $docenteId,
            'estudiante_id' => $estudianteId,
            'periodo_id' => $periodoId,
            'programa_id' => $programaId,
            'concepto' => 'Recibo Consolidado de Pagos hasta '.Carbon::now(self::ZONA_HORARIA)->format('d/m/Y'),
            'total_facturado' => $totalFacturado,
            'total_pagado' => $totalPagado,
            'saldo_pendiente' => $saldoPendiente,
            'cantidad_pagos' => count($detallePagos),
            'detalle_pagos_json' => $detallePagos,
            'observacion' => $this->valorTexto($observacion),
            'emitido_at' => Carbon::now(self::ZONA_HORARIA),
        ]);
    }

    /**
     * @param  Collection<int, Grupo>  $gruposDocente
     * @return array<string, mixed>
     */
    private function construirNotasYCalificaciones(
        Collection $gruposDocente,
        int $estudianteId,
        bool $cobrosActivo,
        ?string $programaNombre,
        string $nombreEstudiante,
        ?string $semestreEtiqueta,
        ?float $asistenciaPorcentaje
    ): array {
        $grupoIds = $gruposDocente->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        // Evaluaciones y calificaciones en lote (null nunca cuenta como 0)
        $evalPorGrupo = [];
        $calsPorEval = [];
        if ($grupoIds !== []) {
            $evaluaciones = Evaluacion::query()
                ->whereIn('grupo_id', $grupoIds)
                ->orderBy('id')
                ->get(['id', 'grupo_id', 'nombre', 'tipo', 'porcentaje']);

            $evalIds = $evaluaciones->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            foreach ($evaluaciones as $ev) {
                $evalPorGrupo[(int) $ev->grupo_id][] = $ev;
            }

            if ($evalIds !== []) {
                $calificaciones = Calificacion::query()
                    ->whereIn('evaluacion_id', $evalIds)
                    ->where('estudiante_id', $estudianteId)
                    ->whereNotNull('nota')
                    ->get(['evaluacion_id', 'nota']);

                foreach ($calificaciones as $cal) {
                    $calsPorEval[(int) $cal->evaluacion_id] = (float) $cal->nota;
                }
            }
        }

        // Actas de cierre en lote para períodos cerrados
        $actasPorGrupo = collect();
        if ($grupoIds !== [] && PeriodoService::tablaActasCierreDisponible()) {
            $actasPorGrupo = PeriodoCierreActa::query()
                ->where('estudiante_id', $estudianteId)
                ->whereIn('grupo_id', $grupoIds)
                ->get()
                ->keyBy('grupo_id');
        }

        $periodosAgrupados = [];
        $cursosPlanos = [];
        $notasActivas = [];
        $notasHistoricas = [];
        $materiasAprobadas = 0;
        $materiasEnCurso = 0;
        $materiasReprobadas = 0;

        foreach ($gruposDocente as $grupo) {
            $gId = (int) $grupo->id;
            $periodo = $grupo->relationLoaded('periodo') ? $grupo->getRelation('periodo') : null;
            $tipoCiclo = $periodo instanceof Periodo ? (string) $periodo->tipo_ciclo : Periodo::TIPO_SEMESTRAL;
            $notaMinima = $periodo instanceof Periodo ? $periodo->notaMinimaAprobatoria() : 3.0;
            $cicloEtiqueta = $grupo->etiquetaCiclo();
            $enCurso = $grupo->esEditable();

            /** @var PeriodoCierreActa|null $acta */
            $acta = $actasPorGrupo->get($gId);

            $evaluacionesGrupo = $evalPorGrupo[$gId] ?? [];
            $sumaPonderada = 0.0;
            $pesoCalificado = 0.0;
            $notasSimples = [];
            $detalleEval = [];

            foreach ($evaluacionesGrupo as $ev) {
                $notaVal = $calsPorEval[(int) $ev->id] ?? null;
                $pct = $ev->porcentaje !== null ? (float) $ev->porcentaje : null;

                if ($notaVal !== null) {
                    $notasSimples[] = $notaVal;
                    if ($pct !== null && $pct > 0.0) {
                        $sumaPonderada += $notaVal * $pct;
                        $pesoCalificado += $pct;
                    }
                }

                $detalleEval[] = [
                    'nombre' => (string) $ev->nombre,
                    'porcentaje' => $pct,
                    'nota' => $notaVal,
                ];
            }

            if ($acta instanceof PeriodoCierreActa && $acta->nota_final_efectiva !== null) {
                $notaFinal = round((float) $acta->nota_final_efectiva, 2);
                $aprobada = (bool) $acta->aprobado_final;
            } elseif ($pesoCalificado > 0.0) {
                $notaFinal = round($sumaPonderada / $pesoCalificado, 2);
                $aprobada = $notaFinal >= $notaMinima;
            } elseif ($notasSimples !== []) {
                $notaFinal = round(array_sum($notasSimples) / count($notasSimples), 2);
                $aprobada = $notaFinal >= $notaMinima;
            } else {
                $notaFinal = null;
                $aprobada = null;
            }

            if ($notaFinal !== null) {
                if ($enCurso) {
                    $notasActivas[] = $notaFinal;
                } else {
                    $notasHistoricas[] = $notaFinal;
                }
            }

            if ($enCurso) {
                $materiasEnCurso++;
            }

            if ($aprobada === true) {
                $materiasAprobadas++;
            } elseif ($aprobada === false) {
                $materiasReprobadas++;
            }

            $itemMateria = [
                'grupo_id' => $gId,
                'nombre' => (string) ($grupo->materia?->nombre ?? 'Asignatura'),
                'ciclo_etiqueta' => $cicloEtiqueta,
                'en_curso' => $enCurso,
                'nota_final' => $notaFinal,
                'nota_minima' => $notaMinima,
                'aprobada' => $aprobada,
                'tiene_acta_cierre' => $acta !== null,
                'evaluaciones' => $detalleEval,
            ];

            // Cursos cortos y diplomados se muestran SIN listas desplegables
            $esCursoPlano = in_array($tipoCiclo, [Periodo::TIPO_CURSOS_CORTOS, Periodo::TIPO_ANUAL_MODULAR], true)
                || str_contains(mb_strtolower($cicloEtiqueta, 'UTF-8'), 'diplomado')
                || str_contains(mb_strtolower((string) ($grupo->programa?->nombre ?? ''), 'UTF-8'), 'diplomado');

            if ($esCursoPlano) {
                $cursosPlanos[] = $itemMateria;

                continue;
            }

            $clavePeriodo = $periodo instanceof Periodo
                ? 'p-'.(int) $periodo->id
                : "legacy-{$grupo->anio}-{$grupo->semestre}";

            if (! isset($periodosAgrupados[$clavePeriodo])) {
                $periodosAgrupados[$clavePeriodo] = [
                    'clave' => $clavePeriodo,
                    'etiqueta' => $cicloEtiqueta,
                    'tipo_ciclo' => $tipoCiclo,
                    'anio' => (int) ($periodo?->anio ?? $grupo->anio ?? 0),
                    'numero_ciclo' => (int) ($periodo?->numero_ciclo ?? $grupo->semestre ?? 0),
                    'activo' => $enCurso,
                    'nota_minima' => $notaMinima,
                    'materias' => [],
                ];
            }

            if ($enCurso) {
                $periodosAgrupados[$clavePeriodo]['activo'] = true;
            }

            $periodosAgrupados[$clavePeriodo]['materias'][] = $itemMateria;
        }

        // Calcular promedio por período y ordenar del más reciente al más antiguo
        $periodosLista = array_values($periodosAgrupados);
        foreach ($periodosLista as &$bloque) {
            $notasBloque = array_values(array_filter(
                array_map(static fn (array $m) => $m['nota_final'], $bloque['materias']),
                static fn ($n): bool => $n !== null
            ));
            $bloque['promedio_periodo'] = $notasBloque !== []
                ? round(array_sum($notasBloque) / count($notasBloque), 2)
                : null;
        }
        unset($bloque);

        usort($periodosLista, static function (array $a, array $b): int {
            return [$b['activo'] ? 1 : 0, $b['anio'], $b['numero_ciclo']]
                <=> [$a['activo'] ? 1 : 0, $a['anio'], $a['numero_ciclo']];
        });

        $periodosActivosLista = array_values(array_filter(
            $periodosLista,
            static fn (array $b): bool => (bool) $b['activo']
        ));
        $periodosCerradosLista = array_values(array_filter(
            $periodosLista,
            static fn (array $b): bool => ! (bool) $b['activo']
        ));

        $promedioGeneral = $notasActivas !== []
            ? round(array_sum($notasActivas) / count($notasActivas), 2)
            : null;
        $promedioHistorico = $notasHistoricas !== []
            ? round(array_sum($notasHistoricas) / count($notasHistoricas), 2)
            : null;

        $estadoAcademico = match (true) {
            $promedioGeneral === null && $promedioHistorico === null => 'sin_notas',
            $promedioGeneral !== null && $promedioGeneral < 3.0 => 'en_riesgo',
            $promedioGeneral === null && $promedioHistorico !== null && $promedioHistorico < 3.0 => 'en_riesgo',
            $materiasEnCurso > 0 && $materiasReprobadas > 0 => 'en_riesgo',
            default => 'al_dia',
        };

        return [
            'resumen' => [
                'titulo_tarjeta' => $cobrosActivo ? ($programaNombre ?? 'Sin programa asignado') : $nombreEstudiante,
                'subtitulo_tarjeta' => $cobrosActivo ? 'Programa académico' : 'Resumen académico del estudiante',
                'semestre_etiqueta' => $semestreEtiqueta ?? 'Sin ciclo activo',
                'promedio_general' => $promedioGeneral,
                'promedio_historico' => $promedioHistorico,
                'asistencia_porcentaje' => $asistenciaPorcentaje,
                'materias_aprobadas' => $materiasAprobadas,
                'materias_en_curso' => $materiasEnCurso,
                'materias_reprobadas' => $materiasReprobadas,
                'estado_academico' => $estadoAcademico,
            ],
            'periodos_activos_lista' => $periodosActivosLista,
            'periodos_cerrados_lista' => $periodosCerradosLista,
            'periodos_academicos_lista' => $periodosLista,
            'cursos_diplomados_planos' => $cursosPlanos,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function construirEstadoCuenta(
        Docente $docente,
        int $estudianteId,
        ?int $programaId,
        ?string $programaNombre
    ): array {
        $docenteId = (int) $docente->id;

        $cobrosWithEc = CobrosService::columnaTarifaOrigenDisponible()
            ? ['tarifa', 'tarifa.tarifaOrigen']
            : ['tarifa'];

        $cobrosTodos = CobroEstudiante::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->with($cobrosWithEc)
            ->orderByDesc('fecha_vencimiento')
            ->orderByDesc('id')
            ->get();

        $pagos = PagoCobro::query()
            ->where('docente_id', $docenteId)
            ->where('estudiante_id', $estudianteId)
            ->with(['tarifa', 'cobroEstudiante'])
            ->orderByDesc('fecha_pago')
            ->orderByDesc('id')
            ->get();

        $preferenciaFinanciar = CobrosService::tablaPreferenciasEstudiantesDisponible()
            ? (bool) DB::table('cobros_preferencias_estudiantes')
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->value('financiar_a_meses')
            : false;

        $cobros = app(CobrosService::class)->filtrarCobrosContablesPorEstudiante(
            $cobrosTodos,
            [$estudianteId => $preferenciaFinanciar],
            $programaId !== null ? [$estudianteId => $programaId] : []
        )['contables'];

        $tarifasAsignables = TarifaCobro::query()
            ->where('docente_id', $docenteId)
            ->where('activa', true)
            ->orderBy('tipo')
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'tipo', 'valor', 'numero_cuotas'])
            ->map(static fn (TarifaCobro $t): array => [
                'id' => (int) $t->id,
                'nombre' => (string) $t->nombre,
                'tipo_etiqueta' => CobrosPresentacion::etiquetaTipoTarifa((string) $t->tipo),
                'valor' => (int) $t->valor,
                'valor_formateado' => CobrosPresentacion::formatearCop((int) $t->valor),
                'cuotas' => max(1, (int) ($t->numero_cuotas ?? 1)),
            ])
            ->all();

        $cobrosArray = $cobros->map(static fn (CobroEstudiante $c): array => [
            'id' => (int) $c->id,
            'concepto' => (string) ($c->etiqueta_concepto ?: ($c->tarifa?->nombre ?? 'Concepto')),
            'tipo' => (string) ($c->tarifa?->tipo ?? TarifaCobro::TIPO_OTRO),
            'cuota' => $c->total_cuotas > 1 ? "{$c->numero_cuota}/{$c->total_cuotas}" : 'Única',
            'vencimiento' => $c->fecha_vencimiento?->format('d/m/Y') ?? '—',
            'valor_neto' => (int) $c->valor_neto,
            'pagado' => (int) $c->pagado,
            'saldo' => (int) $c->saldo,
            'estado' => (string) $c->estado,
            'tarifa_tipo' => (string) ($c->tarifa?->tipo ?? TarifaCobro::TIPO_OTRO),
        ])->values()->all();

        $estadoConsolidado = $cobros->isEmpty()
            ? CobroEstudiante::ESTADO_EN_ESPERA
            : CobrosService::resolverEstadoConsolidadoEstudiante($cobrosArray, $preferenciaFinanciar);

        if ($estadoConsolidado === CobroEstudiante::ESTADO_PENDIENTE && (int) $cobros->sum('pagado') === 0) {
            $estadoConsolidado = CobroEstudiante::ESTADO_EN_ESPERA;
        }

        // Evaluar si está matriculado por cobro
        $matriculadoPorCobro = false;
        foreach ($cobros as $c) {
            $tipo = (string) ($c->tarifa?->tipo ?? '');
            $nombre = (string) ($c->tarifa?->nombre ?? '');
            if ($tipo === TarifaCobro::TIPO_PAGO_CONTADO && (int) $c->pagado > 0 && CobrosService::esConceptoQueIncluyeMatricula($tipo, $nombre)) {
                $matriculadoPorCobro = true;
                break;
            }
        }
        if (! $matriculadoPorCobro) {
            $cobrosMat = $cobros->filter(static fn (CobroEstudiante $c): bool => (string) ($c->tarifa?->tipo ?? '') === TarifaCobro::TIPO_MATRICULA);
            if ($cobrosMat->isNotEmpty()) {
                $colsDist = CobrosService::columnasDistribucionDisponibles();
                $matriculadoPorCobro = $cobrosMat->every(static function (CobroEstudiante $c) use ($colsDist): bool {
                    return (int) $c->saldo === 0 || ((int) $c->pagado > 0 && $colsDist && (bool) ($c->getAttribute('distribuir_en_mensualidades') ?? false));
                });
            }
        }

        $pagosArray = $pagos->map(static fn (PagoCobro $p): array => [
            'id' => (int) $p->id,
            'numero_recibo' => (string) $p->numero_recibo,
            'fecha_pago' => $p->fecha_pago?->format('d/m/Y') ?? '—',
            'concepto' => (string) ($p->cobroEstudiante?->etiqueta_concepto ?? $p->tarifa?->nombre ?? 'Concepto'),
            'metodo_pago' => CobrosPresentacion::etiquetaMetodoPago((string) $p->metodo_pago),
            'tipo_pago' => $p->tipo_pago === PagoCobro::TIPO_ABONO ? 'Abono' : 'Pago total',
            'monto' => (int) $p->monto,
            'descuento' => (int) $p->descuento_aplicado_monto,
            'beca' => CobrosService::columnasBecaEnPagosDisponibles() ? (int) ($p->getAttribute('beca_aplicada_monto') ?? 0) : 0,
            'estado' => (string) ($p->estado ?? PagoCobro::ESTADO_APROBADO),
            'tiene_soporte' => trim((string) ($p->soporte_ruta ?? '')) !== '',
            'url_recibo_ver' => route('docente.cobros.recibo.ver', (int) $p->id),
            'url_recibo_descargar' => route('docente.cobros.recibo.descargar', (int) $p->id),
            'url_soporte_ver' => trim((string) ($p->soporte_ruta ?? '')) !== '' ? route('docente.cobros.soporte.ver', (int) $p->id) : null,
            'url_soporte_descargar' => trim((string) ($p->soporte_ruta ?? '')) !== '' ? route('docente.cobros.soporte.descargar', (int) $p->id) : null,
        ])->values()->all();

        $pazYSalvos = [];
        if (self::tablaPazYSalvosDisponible()) {
            $pazYSalvos = EstudiantePazYSalvo::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->with(['periodo', 'programa'])
                ->orderByDesc('emitido_at')
                ->orderByDesc('id')
                ->get()
                ->map(static fn (EstudiantePazYSalvo $ps): array => [
                    'id' => (int) $ps->id,
                    'numero_certificado' => (string) $ps->numero_certificado,
                    'concepto' => (string) $ps->concepto,
                    'periodo_etiqueta' => $ps->periodo?->etiquetaCicloAcademico() ?? 'General',
                    'programa_nombre' => $ps->programa?->nombre,
                    'total_pagado' => (int) $ps->total_pagado,
                    'emitido_at' => $ps->emitido_at?->copy()->timezone(self::ZONA_HORARIA)->format('d/m/Y H:i') ?? '—',
                    'url_ver' => route('docente.estudiantes.paz-salvo.ver', (int) $ps->id),
                    'url_descargar' => route('docente.estudiantes.paz-salvo.descargar', (int) $ps->id),
                ])
                ->all();
        }

        $recibosConsolidados = [];
        if (self::tablaRecibosConsolidadosDisponible()) {
            $recibosConsolidados = EstudianteReciboConsolidado::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->orderByDesc('emitido_at')
                ->orderByDesc('id')
                ->get()
                ->map(static fn (EstudianteReciboConsolidado $r): array => [
                    'id' => (int) $r->id,
                    'numero_recibo' => (string) $r->numero_recibo,
                    'concepto' => (string) $r->concepto,
                    'cantidad_pagos' => (int) $r->cantidad_pagos,
                    'total_pagado' => (int) $r->total_pagado,
                    'saldo_pendiente' => (int) $r->saldo_pendiente,
                    'emitido_at' => $r->emitido_at?->copy()->timezone(self::ZONA_HORARIA)->format('d/m/Y H:i') ?? '—',
                    'url_ver' => route('docente.estudiantes.recibo-consolidado.ver', (int) $r->id),
                    'url_descargar' => route('docente.estudiantes.recibo-consolidado.descargar', (int) $r->id),
                ])
                ->all();
        }

        $periodosDisponibles = PeriodoService::tablaDisponible()
            ? Periodo::query()
                ->delDocente($docenteId)
                ->orderByDesc('anio')
                ->orderByDesc('numero_ciclo')
                ->get()
                ->map(static fn (Periodo $p): array => [
                    'id' => (int) $p->id,
                    'etiqueta' => $p->etiquetaCicloAcademico(),
                ])
                ->all()
            : [];

        return [
            'matriculado_por_cobro' => $matriculadoPorCobro,
            'programa_id' => $programaId,
            'programa_nombre' => $programaNombre,
            'resumen' => [
                'total_facturado' => (int) $cobros->sum('valor_neto'),
                'total_pagado' => (int) $pagos->sum('monto'),
                'saldo_pendiente' => (int) $cobros->sum('saldo'),
                'cantidad_pagos' => $pagos->count(),
                'estado_consolidado' => $estadoConsolidado,
            ],
            'pagos' => $pagosArray,
            'cobros' => $cobrosArray,
            'paz_salvos' => $pazYSalvos,
            'recibos_consolidados' => $recibosConsolidados,
            'periodos_disponibles' => $periodosDisponibles,
            'tarifas_asignables' => $tarifasAsignables,
        ];
    }

    /**
     * @return array{lista: array<int, array<string, mixed>>, checklist: array<int, array{categoria: string, etiqueta: string, cargado: bool, cantidad: int}>}
     */
    private function construirDocumentos(int $docenteId, int $estudianteId): array
    {
        $lista = [];
        $conteosPorCategoria = [];

        if (self::tablaDocumentosDisponible()) {
            $docs = EstudianteDocumento::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();

            foreach ($docs as $doc) {
                $cat = (string) $doc->categoria;
                $conteosPorCategoria[$cat] = ($conteosPorCategoria[$cat] ?? 0) + 1;

                $lista[] = [
                    'id' => (int) $doc->id,
                    'categoria' => $cat,
                    'categoria_etiqueta' => $doc->etiquetaCategoria(),
                    'titulo' => (string) $doc->titulo,
                    'descripcion' => $doc->descripcion,
                    'archivo_nombre' => (string) $doc->archivo_nombre,
                    'archivo_extension' => strtoupper((string) $doc->archivo_extension),
                    'tamano' => $doc->tamanoFormateado(),
                    'fecha' => $doc->created_at?->copy()->timezone(self::ZONA_HORARIA)->format('d/m/Y H:i') ?? '—',
                    'url_ver' => route('docente.estudiantes.documento.ver', (int) $doc->id),
                    'url_descargar' => route('docente.estudiantes.documento.descargar', (int) $doc->id),
                ];
            }
        }

        $categoriasChecklist = [
            EstudianteDocumento::CATEGORIA_FOTOCOPIA_CEDULA,
            EstudianteDocumento::CATEGORIA_DIPLOMA_BACHILLER,
            EstudianteDocumento::CATEGORIA_REQUISITO_MATRICULA,
            EstudianteDocumento::CATEGORIA_CERTIFICADO_EPS,
            EstudianteDocumento::CATEGORIA_FOTO_DOCUMENTO,
            EstudianteDocumento::CATEGORIA_OTRO,
        ];

        $checklist = [];
        foreach ($categoriasChecklist as $cat) {
            $cantidad = (int) ($conteosPorCategoria[$cat] ?? 0);
            $checklist[] = [
                'categoria' => $cat,
                'etiqueta' => EstudianteDocumento::CATEGORIAS_LABELS[$cat] ?? 'Otro archivo',
                'cargado' => $cantidad > 0,
                'cantidad' => $cantidad,
            ];
        }

        return [
            'lista' => $lista,
            'checklist' => $checklist,
        ];
    }

    /**
     * @param  array<int, int>  $grupoIdsEst
     * @return array{items: array<int, array<string, mixed>>, conteos: array{todos: int, observacion: int, reporte_docente: int, reporte_estudiante: int}}
     */
    private function construirSeguimiento(int $docenteId, int $estudianteId, array $grupoIdsEst): array
    {
        $items = [];
        $cObs = 0;
        $cRepDoc = 0;
        $cRepEst = 0;

        if (EstudiantesDirectorioService::tablaObservacionesDisponible()) {
            $observaciones = EstudianteObservacion::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->with('grupo.materia')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();

            foreach ($observaciones as $obs) {
                $cObs++;
                $fecha = $obs->created_at?->copy()->timezone(self::ZONA_HORARIA);
                $badge = EstudiantePresentacion::badgeTipoObservacion((string) $obs->tipo);

                $items[] = [
                    'key' => 'obs-'.$obs->id,
                    'id' => (int) $obs->id,
                    'origen' => 'observacion',
                    'origen_label' => 'Observación docente',
                    'etiqueta' => $badge['texto'],
                    'clases' => $badge['clases'],
                    'materia' => $obs->grupo?->materia?->nombre,
                    'contenido' => (string) $obs->contenido,
                    'respuesta' => null,
                    'estado_label' => null,
                    'soporte_url' => null,
                    'fecha' => $fecha?->format('d/m/Y H:i') ?? '—',
                    'timestamp' => $fecha?->getTimestamp() ?? 0,
                    'puede_eliminar' => true,
                ];
            }
        }

        if (Schema::hasTable('reportes_docentes')) {
            $reportesDoc = ReporteDocente::query()
                ->where('docente_id', $docenteId)
                ->where(function ($q) use ($estudianteId, $grupoIdsEst): void {
                    $q->where('estudiante_id', $estudianteId)
                        ->orWhere('destinatario_tipo', ReporteDocente::DESTINATARIO_TODOS_GRUPOS);

                    if ($grupoIdsEst !== []) {
                        $q->orWhere(function ($q2) use ($grupoIdsEst): void {
                            $q2->where('destinatario_tipo', ReporteDocente::DESTINATARIO_GRUPO)
                                ->whereIn('grupo_id', $grupoIdsEst);
                        });
                    }
                })
                ->with('grupo.materia')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();

            foreach ($reportesDoc as $rep) {
                $cRepDoc++;
                $fecha = $rep->created_at?->copy()->timezone(self::ZONA_HORARIA);
                $soporteUrl = $rep->tieneSoporte()
                    ? route('docente.reportes.docente.soporte.ver', (int) $rep->id)
                    : null;

                $items[] = [
                    'key' => 'rep-doc-'.$rep->id,
                    'id' => (int) $rep->id,
                    'origen' => 'reporte_docente',
                    'origen_label' => 'Reporte del docente',
                    'etiqueta' => $rep->etiquetaTipo(),
                    'clases' => 'bg-indigo-50 text-indigo-700 border border-indigo-200',
                    'materia' => $rep->grupo?->materia?->nombre,
                    'contenido' => (string) $rep->mensaje,
                    'respuesta' => null,
                    'estado_label' => $rep->etiquetaDestinatario(),
                    'soporte_url' => $soporteUrl,
                    'fecha' => $fecha?->format('d/m/Y H:i') ?? '—',
                    'timestamp' => $fecha?->getTimestamp() ?? 0,
                    'puede_eliminar' => false,
                ];
            }
        }

        if (Schema::hasTable('reportes_estudiantes')) {
            $reportesEst = ReporteEstudiante::query()
                ->where('docente_id', $docenteId)
                ->where('estudiante_id', $estudianteId)
                ->with('grupo.materia')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();

            foreach ($reportesEst as $rep) {
                $cRepEst++;
                $fecha = $rep->created_at?->copy()->timezone(self::ZONA_HORARIA);
                $soporteUrl = trim((string) ($rep->soporte_ruta ?? '')) !== ''
                    ? route('docente.reportes.soporte.ver', (int) $rep->id)
                    : null;

                $estadoTxt = match ((string) $rep->estado) {
                    ReporteEstudiante::ESTADO_APROBADO => 'Aprobado',
                    ReporteEstudiante::ESTADO_RECHAZADO => 'Rechazado',
                    ReporteEstudiante::ESTADO_RESPONDIDO => 'Respondido',
                    default => 'En revisión',
                };

                $items[] = [
                    'key' => 'rep-est-'.$rep->id,
                    'id' => (int) $rep->id,
                    'origen' => 'reporte_estudiante',
                    'origen_label' => 'Reporte del estudiante',
                    'etiqueta' => ucfirst(str_replace('_', ' ', (string) $rep->tipo)),
                    'clases' => 'bg-amber-50 text-amber-700 border border-amber-200',
                    'materia' => $rep->grupo?->materia?->nombre,
                    'contenido' => (string) $rep->mensaje,
                    'respuesta' => $rep->respuesta_docente,
                    'estado_label' => $estadoTxt,
                    'soporte_url' => $soporteUrl,
                    'fecha' => $fecha?->format('d/m/Y H:i') ?? '—',
                    'timestamp' => $fecha?->getTimestamp() ?? 0,
                    'puede_eliminar' => false,
                ];
            }
        }

        usort($items, static fn (array $a, array $b): int => $b['timestamp'] <=> $a['timestamp']);

        return [
            'items' => $items,
            'conteos' => [
                'todos' => count($items),
                'observacion' => $cObs,
                'reporte_docente' => $cRepDoc,
                'reporte_estudiante' => $cRepEst,
            ],
        ];
    }

    private function generarNumeroUnicoPazYSalvo(int $anio): string
    {
        $prefijo = "PYS-{$anio}-";
        $ultimo = EstudiantePazYSalvo::query()
            ->where('numero_certificado', 'like', $prefijo.'%')
            ->orderByDesc('id')
            ->value('numero_certificado');

        $secuencia = 1;
        if (is_string($ultimo) && preg_match('/(\d+)$/', $ultimo, $m) === 1) {
            $secuencia = ((int) $m[1]) + 1;
        }

        do {
            $candidato = sprintf('%s%04d', $prefijo, $secuencia);
            $existe = EstudiantePazYSalvo::query()->where('numero_certificado', $candidato)->exists();
            $secuencia++;
        } while ($existe);

        return $candidato;
    }

    private function generarNumeroUnicoReciboConsolidado(int $anio): string
    {
        $prefijo = "REC-CON-{$anio}-";
        $ultimo = EstudianteReciboConsolidado::query()
            ->where('numero_recibo', 'like', $prefijo.'%')
            ->orderByDesc('id')
            ->value('numero_recibo');

        $secuencia = 1;
        if (is_string($ultimo) && preg_match('/(\d+)$/', $ultimo, $m) === 1) {
            $secuencia = ((int) $m[1]) + 1;
        }

        do {
            $candidato = sprintf('%s%04d', $prefijo, $secuencia);
            $existe = EstudianteReciboConsolidado::query()->where('numero_recibo', $candidato)->exists();
            $secuencia++;
        } while ($existe);

        return $candidato;
    }

    private function etiquetaTipoDocumento(?string $tipo): ?string
    {
        if ($tipo === null || $tipo === '') {
            return null;
        }

        return match ($tipo) {
            'CC' => 'Cédula de Ciudadanía (CC)',
            'TI' => 'Tarjeta de Identidad (TI)',
            'CE' => 'Cédula de Extranjería (CE)',
            'PAS' => 'Pasaporte (PAS)',
            'RC' => 'Registro Civil (RC)',
            default => $tipo,
        };
    }

    private function valorTexto(mixed $valor): ?string
    {
        if (! is_scalar($valor)) {
            return null;
        }

        $limpio = trim((string) $valor);

        return $limpio !== '' ? $limpio : null;
    }
}
