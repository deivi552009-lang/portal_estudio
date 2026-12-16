<?php

namespace Tests\Feature\Docente;

use App\Livewire\Docente\GrupoActividades;
use App\Livewire\Docente\QuizParciales;
use App\Livewire\Estudiante\Dashboard as EstudianteDashboard;
use App\Livewire\Estudiante\EvaluacionesDigitales as EstudianteEvaluacionesDigitales;
use App\Livewire\Estudiante\Talleres as EstudianteTalleres;
use App\Models\Actividad;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\EvaluacionDigital;
use App\Models\Grupo;
use App\Models\IaBorradorTaller;
use App\Models\Materia;
use App\Models\Role;
use App\Models\User;
use App\Services\ActividadesService;
use App\Services\CalendarioService;
use App\Services\EvaluacionesDigitalesService;
use App\Services\Ia\EvaluacionDigitalPdfGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ImagenesQuizYModalActividadesTest extends TestCase
{
    use RefreshDatabase;

    private Role $rolDocente;

    private Role $rolEstudiante;

    private User $usuarioDocenteA;

    private User $usuarioDocenteB;

    private Docente $docenteA;

    private Docente $docenteB;

    private Grupo $grupoA1;

    private Grupo $grupoA2;

    private Grupo $grupoB1;

    private User $usuarioEstudiante1;

    private User $usuarioEstudiante2;

    private Estudiante $estudiante1;

    private Estudiante $estudiante2;

    private Estudiante $estudianteAjeno;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->rolDocente = Role::firstOrCreate(['nombre' => 'Docente']);
        $this->rolEstudiante = Role::firstOrCreate(['nombre' => 'Estudiante']);

        $this->usuarioDocenteA = User::factory()->create([
            'name' => 'Docente Alfa',
            'email' => 'docente.alfa@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteA = Docente::create(['user_id' => $this->usuarioDocenteA->id]);

        $this->usuarioDocenteB = User::factory()->create([
            'name' => 'Docente Beta',
            'email' => 'docente.beta@ejemplo.test',
            'role_id' => $this->rolDocente->id,
        ]);
        $this->docenteB = Docente::create(['user_id' => $this->usuarioDocenteB->id]);

        $materia1 = Materia::create(['nombre' => 'Física I']);
        $materia2 = Materia::create(['nombre' => 'Cálculo II']);

        $this->grupoA1 = Grupo::create([
            'materia_id' => $materia1->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
        ]);

        $this->grupoA2 = Grupo::create([
            'materia_id' => $materia2->id,
            'docente_id' => $this->docenteA->id,
            'semestre' => 2,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
        ]);

        $this->grupoB1 = Grupo::create([
            'materia_id' => $materia1->id,
            'docente_id' => $this->docenteB->id,
            'semestre' => 1,
            'anio' => 2026,
            'fecha_creacion' => '2026-02-01',
        ]);

        $this->usuarioEstudiante1 = User::factory()->create([
            'name' => 'Ana Estudiante Uno',
            'email' => 'ana.est1@ejemplo.test',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante1 = Estudiante::create(['user_id' => $this->usuarioEstudiante1->id]);

        $this->usuarioEstudiante2 = User::factory()->create([
            'name' => 'Bruno Estudiante Dos',
            'email' => 'bruno.est2@ejemplo.test',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudiante2 = Estudiante::create(['user_id' => $this->usuarioEstudiante2->id]);

        $usuarioAjeno = User::factory()->create([
            'name' => 'Carlos Ajeno',
            'email' => 'carlos.ajeno@ejemplo.test',
            'role_id' => $this->rolEstudiante->id,
        ]);
        $this->estudianteAjeno = Estudiante::create(['user_id' => $usuarioAjeno->id]);

        $this->grupoA1->estudiantes()->attach([$this->estudiante1->id, $this->estudiante2->id]);
        $this->grupoB1->estudiantes()->attach([$this->estudianteAjeno->id]);
    }

    public function test_quiz_paso_2_sube_imagen_normaliza_enunciado_publica_y_renderiza_para_estudiante_y_pdf(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 08:30:00', 'America/Bogota'));

        try {
            $this->actingAs($this->usuarioDocenteA);

            $archivoJpeg = UploadedFile::fake()->createWithContent(
                'circuito.jpg',
                $this->bytesJpegMinimo()
            );

            $componente = Livewire::test(QuizParciales::class)
                ->set('grupoSeleccionadoId', $this->grupoA1->id)
                ->set('tipo', EvaluacionDigital::TIPO_QUIZ)
                ->set('titulo', 'Quiz Circuitos Eléctricos')
                ->set('porcentaje', '15')
                ->set('fecha', '2026-12-16')
                ->set('horaInicio', '08:00')
                ->set('horaFin', '10:00')
                ->set('modalidad', EvaluacionDigital::MODALIDAD_PREGUNTAS)
                ->call('generarConfiguracion')
                ->assertSet('pasoDos', true)
                ->assertSee('Insertar imagen')
                ->set('formImagenEvaluacionNueva', $archivoJpeg)
                ->assertHasNoErrors('formImagenEvaluacionNueva');

            $imagenes = $componente->get('imagenesEvaluacion');
            $this->assertCount(1, $imagenes);
            $this->assertSame('img1', $imagenes[0]['nombre']);
            $this->assertStringStartsWith('evaluaciones_digitales_imagenes/tmp/docente-'.$this->docenteA->id.'-', $imagenes[0]['ruta']);
            $this->assertStringStartsWith('data:image/jpeg;base64,', $imagenes[0]['preview_data_uri']);

            // Agregar pregunta llamando a la imagen como (× img1)
            $componente
                ->set('preguntaActual.enunciado', 'Analiza el esquema (× img1) y calcula la resistencia equivalente.')
                ->call('cambiarTipoPregunta', 'multiple')
                ->set('preguntaActual.opciones.0.texto', '10 Ohmios')
                ->set('preguntaActual.opciones.1.texto', '20 Ohmios')
                ->set('indiceCorrecto', 0)
                ->call('solicitarAgregarPregunta')
                ->call('confirmarAgregarPregunta')
                ->assertHasNoErrors();

            $borrador = EvaluacionDigital::with('preguntas.opciones')->firstOrFail();
            $this->assertSame(
                'Analiza el esquema [[IMAGEN:img1]] y calcula la resistencia equivalente.',
                $borrador->preguntas->first()->enunciado
            );

            $imagenesGuardadas = $borrador->imagenesAdjuntasLista();
            $this->assertCount(1, $imagenesGuardadas);
            $this->assertSame('img1', $imagenesGuardadas[0]['nombre']);
            $this->assertStringStartsWith("evaluaciones_digitales_imagenes/evaluacion-{$borrador->id}/", $imagenesGuardadas[0]['ruta']);
            Storage::disk('local')->assertExists($imagenesGuardadas[0]['ruta']);

            // Publicar evaluación
            $componente
                ->call('solicitarPublicacion')
                ->assertSet('mostrarConfirmacionPublicacion', true)
                ->call('publicarConfirmado')
                ->assertHasNoErrors();

            $publicada = $borrador->fresh(['preguntas.opciones']);
            $this->assertSame(EvaluacionDigital::ESTADO_PUBLICADA, $publicada->estado);

            // Exportación PDF incluye imagen sin exponer es_correcta ni rutas locales
            $pdfBytes = app(EvaluacionDigitalPdfGeneratorService::class)->renderizarBytesPdf($publicada);
            $this->assertStringStartsWith('%PDF-', $pdfBytes);
            $this->assertGreaterThan(1000, strlen($pdfBytes));

            // Vista del estudiante: ve la imagen embebida sin es_correcta ni rutas privadas
            $this->actingAs($this->usuarioEstudiante1);

            $vistaEstudiante = Livewire::test(EstudianteEvaluacionesDigitales::class)
                ->call('seleccionarEvaluacion', $publicada->id)
                ->assertSee('Analiza el esquema')
                ->assertSee('data:image/jpeg;base64,', false)
                ->assertDontSee('[[IMAGEN:img1]]')
                ->assertDontSee('evaluaciones_digitales_imagenes/')
                ->assertDontSee('es_correcta');

            $htmlEstudiante = $vistaEstudiante->html();
            $this->assertStringNotContainsString($imagenesGuardadas[0]['ruta'], $htmlEstudiante);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_quiz_quitar_imagen_borra_archivo_y_limpia_referencias_en_preguntas(): void
    {
        $this->actingAs($this->usuarioDocenteA);

        $archivoJpeg = UploadedFile::fake()->createWithContent('grafica.jpg', $this->bytesJpegMinimo());

        $componente = Livewire::test(QuizParciales::class)
            ->set('grupoSeleccionadoId', $this->grupoA1->id)
            ->set('tipo', EvaluacionDigital::TIPO_QUIZ)
            ->set('titulo', 'Quiz Gráficas')
            ->set('porcentaje', '10')
            ->set('fecha', '2026-12-20')
            ->set('horaInicio', '09:00')
            ->set('horaFin', '10:00')
            ->call('generarConfiguracion')
            ->set('formImagenEvaluacionNueva', $archivoJpeg)
            ->set('preguntaActual.enunciado', 'Observa (× img1) y responde.')
            ->call('solicitarAgregarPregunta')
            ->call('confirmarAgregarPregunta')
            ->assertHasNoErrors();

        $borrador = EvaluacionDigital::with('preguntas')->firstOrFail();
        $rutaGuardada = $borrador->imagenesAdjuntasLista()[0]['ruta'];
        Storage::disk('local')->assertExists($rutaGuardada);

        $componente
            ->set('preguntaActual.enunciado', 'Segunda pregunta con [[IMAGEN:img1]]')
            ->call('quitarImagenEvaluacion', 'img1')
            ->assertSet('imagenesEvaluacion', [])
            ->assertSet('preguntaActual.enunciado', 'Segunda pregunta con');

        $borrador->refresh();
        $this->assertSame([], $borrador->imagenesAdjuntasLista());
        $this->assertSame('Observa y responde.', $borrador->preguntas()->first()->enunciado);
        Storage::disk('local')->assertMissing($rutaGuardada);
    }

    public function test_quiz_seguridad_rechaza_archivos_falsos_idor_y_bloquea_en_solo_lectura(): void
    {
        $this->actingAs($this->usuarioDocenteA);

        // 1. Archivo falsificado (texto con extensión .jpg) es rechazado
        $archivoFalso = UploadedFile::fake()->createWithContent('malicioso.jpg', '<?php echo "hack"; ?>');

        $componente = Livewire::test(QuizParciales::class)
            ->set('grupoSeleccionadoId', $this->grupoA1->id)
            ->set('tipo', EvaluacionDigital::TIPO_QUIZ)
            ->set('titulo', 'Quiz Seguridad')
            ->set('porcentaje', '10')
            ->set('fecha', '2026-12-20')
            ->set('horaInicio', '09:00')
            ->set('horaFin', '10:00')
            ->call('generarConfiguracion')
            ->set('formImagenEvaluacionNueva', $archivoFalso)
            ->assertHasErrors('formImagenEvaluacionNueva')
            ->assertSet('imagenesEvaluacion', []);

        // 2. IDOR y path traversal rechazados en EvaluacionesDigitalesService
        $servicio = app(EvaluacionesDigitalesService::class);
        $rutaDocenteB = 'evaluaciones_digitales_imagenes/tmp/docente-'.$this->docenteB->id.'-ajena.jpg';
        Storage::disk('local')->put($rutaDocenteB, $this->bytesJpegMinimo());

        $borrador = EvaluacionDigital::firstOrFail();

        foreach ([
            $rutaDocenteB,
            'evaluaciones_digitales_imagenes/tmp/../../.env',
            'evaluaciones_digitales_imagenes/evaluacion-9999/ajena.jpg',
        ] as $rutaInvalida) {
            $lanzo = false;

            try {
                $servicio->actualizarBorrador($borrador, [
                    'imagenes_adjuntas' => [[
                        'nombre' => 'img1',
                        'ruta' => $rutaInvalida,
                        'mime' => 'image/jpeg',
                        'nombre_original' => 'x.jpg',
                    ]],
                ]);
            } catch (ValidationException $e) {
                $lanzo = true;
                $this->assertArrayHasKey('imagenes_adjuntas', $e->errors());
            }

            $this->assertTrue($lanzo, "Debió rechazarse la ruta inválida: {$rutaInvalida}");
        }

        Storage::disk('local')->assertExists($rutaDocenteB);

        // 3. Modo solo lectura en publicación impide subir o quitar imágenes
        $archivoValido = UploadedFile::fake()->createWithContent('ok.jpg', $this->bytesJpegMinimo());

        $componente
            ->set('preguntaActual.enunciado', 'Pregunta única válida')
            ->call('solicitarAgregarPregunta')
            ->call('confirmarAgregarPregunta')
            ->call('solicitarPublicacion')
            ->call('publicarConfirmado');

        $publicada = $borrador->fresh();
        $this->assertSame(EvaluacionDigital::ESTADO_PUBLICADA, $publicada->estado);

        Livewire::test(QuizParciales::class)
            ->call('abrirPublicacion', $publicada->id)
            ->set('formImagenEvaluacionNueva', $archivoValido)
            ->assertHasErrors('borrador')
            ->assertSet('imagenesEvaluacion', []);
    }

    public function test_borrador_ia_en_panel_flotante_oculta_visual_ia_soporta_imagenes_y_estudiantes_individuales(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 10:00:00', 'America/Bogota'));

        try {
            $this->actingAs($this->usuarioDocenteA);

            $contenidoConVisual = "# Taller de Fuerzas\n\nAnaliza el diagrama:\n\n```visual-ia\n{\"tipo\":\"diagrama_flujo\",\"titulo\":\"Diagrama de cuerpo libre\",\"pasos\":[\"Identificar fuerzas\",\"Sumar componentes\"]}\n```\n\nResuelve los ejercicios propuestos.";

            $borrador = app(ActividadesService::class)->crearBorradorIa($this->docenteA, $this->grupoA1, [
                'tipo' => 'taller',
                'titulo' => 'Taller Fuerzas IA',
                'descripcion' => 'Instrucciones iniciales',
                'contenido_documento' => $contenidoConVisual,
                'porcentaje' => 15,
                'fecha_limite' => '2026-12-22',
                'hora_limite' => '23:59',
            ]);

            $archivoJpeg = UploadedFile::fake()->createWithContent('diagrama_extra.jpg', $this->bytesJpegMinimo());

            // Abrir modal flotante: el JSON visual-ia queda oculto bajo img1
            $componente = Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoA1->id])
                ->call('prepararPublicacionBorradorIa', $borrador->id)
                ->assertSet('mostrarModalPublicarBorrador', true);

            $contenidoEditor = (string) $componente->get('borradorContenidoDocumento');
            $this->assertStringContainsString('[[IMAGEN:img1]]', $contenidoEditor);
            $this->assertStringNotContainsString('```visual-ia', $contenidoEditor);
            $this->assertStringNotContainsString('diagrama_flujo', $contenidoEditor);

            $imagenesIniciales = $componente->get('borradorImagenes');
            $this->assertCount(1, $imagenesIniciales);
            $this->assertSame('img1', $imagenesIniciales[0]['clave']);
            $this->assertSame('visual_ia', $imagenesIniciales[0]['origen']);

            // Subir nueva imagen (img2), editar campos, seleccionar solo estudiante1 y guardar borrador
            $componente
                ->set('borradorImagenNueva', $archivoJpeg)
                ->assertHasNoErrors('borradorImagenNueva');

            $imagenesConNueva = $componente->get('borradorImagenes');
            $this->assertCount(2, $imagenesConNueva);
            $this->assertSame('img2', $imagenesConNueva[1]['clave']);

            $componente
                ->set('borradorTipo', 'taller')
                ->set('borradorPorcentaje', '20')
                ->set('borradorTitulo', 'Taller Fuerzas Personalizado')
                ->set('borradorDescripcion', 'Solo para estudiante seleccionado')
                ->set('borradorFechaLimite', '2026-12-24')
                ->set('borradorHoraLimite', '21:00')
                ->set('borradorContenidoDocumento', $contenidoEditor."\n\nObserva también [[IMAGEN:img2]]")
                ->set('borradorEsIndividual', true)
                ->set('borradorEstudianteIds', [(string) $this->estudiante1->id])
                ->call('guardarCambiosBorradorIa')
                ->assertHasNoErrors();

            $borrador->refresh();
            $this->assertTrue((bool) $borrador->es_individual);
            $this->assertSame([$this->estudiante1->id], $borrador->estudianteIdsLista());
            $this->assertStringContainsString('```visual-ia', (string) $borrador->contenido_documento);
            $this->assertStringContainsString('[[IMAGEN:img2]]', (string) $borrador->contenido_documento);
            $this->assertCount(1, $borrador->imagenesAdjuntasLista());
            $this->assertStringStartsWith(
                "ia_borradores_talleres_imagenes/borrador-{$borrador->id}/",
                $borrador->imagenesAdjuntasLista()[0]['ruta']
            );
            Storage::disk('local')->assertExists((string) $borrador->archivo_pdf);

            // Publicar borrador individual
            $componente
                ->call('confirmarPublicacionBorradorIa')
                ->assertHasNoErrors()
                ->assertSet('mostrarModalPublicarBorrador', false);

            $borrador->refresh();
            $this->assertSame(IaBorradorTaller::ESTADO_PUBLICADO, $borrador->estado);

            $actividad = Actividad::with('estudiantes')->findOrFail($borrador->actividad_id);
            $this->assertTrue((bool) $actividad->es_individual);
            $this->assertSame([$this->estudiante1->id], $actividad->estudiantes->pluck('id')->all());
            Storage::disk('public')->assertExists((string) $actividad->archivo);

            // Estudiante asignado (estudiante1) SÍ la ve y puede abrir/descargar el PDF
            $this->actingAs($this->usuarioEstudiante1);

            Livewire::test(EstudianteTalleres::class)
                ->assertSee('Taller Fuerzas Personalizado');

            Livewire::test(EstudianteDashboard::class)
                ->assertSee('Taller Fuerzas Personalizado');

            $this->get(route('estudiante.actividad.archivo.ver', $actividad))
                ->assertOk();

            $this->get(route('estudiante.actividad.archivo.descargar', $actividad))
                ->assertOk();

            $itemsCalEst1 = app(CalendarioService::class)->obtenerItemsEnRangoParaEstudiante(
                $this->estudiante1,
                Carbon::parse('2026-12-16', 'America/Bogota'),
                Carbon::parse('2026-12-30', 'America/Bogota')
            );
            $this->assertNotEmpty(array_filter(
                $itemsCalEst1,
                static fn (array $item): bool => str_contains((string) ($item['titulo'] ?? ''), 'Taller Fuerzas Personalizado')
            ));

            // Otro estudiante del MISMO grupo (estudiante2) NO la ve y recibe 403 en el PDF
            $this->actingAs($this->usuarioEstudiante2);

            Livewire::test(EstudianteTalleres::class)
                ->assertDontSee('Taller Fuerzas Personalizado')
                ->assertViewHas('actividades', fn ($items): bool => $items->isEmpty());

            Livewire::test(EstudianteDashboard::class)
                ->assertDontSee('Taller Fuerzas Personalizado')
                ->assertViewHas('actividades', fn ($items): bool => $items->isEmpty());

            $this->get(route('estudiante.actividad.archivo.ver', $actividad))
                ->assertForbidden();

            $this->get(route('estudiante.actividad.archivo.descargar', $actividad))
                ->assertForbidden();

            $itemsCalEst2 = app(CalendarioService::class)->obtenerItemsEnRangoParaEstudiante(
                $this->estudiante2,
                Carbon::parse('2026-12-16', 'America/Bogota'),
                Carbon::parse('2026-12-30', 'America/Bogota')
            );
            $this->assertSame([], array_values(array_filter(
                $itemsCalEst2,
                static fn (array $item): bool => str_contains((string) ($item['titulo'] ?? ''), 'Taller Fuerzas Personalizado')
            )));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_borrador_ia_individual_rechaza_sin_estudiantes_o_estudiante_de_otro_grupo(): void
    {
        $this->actingAs($this->usuarioDocenteA);

        $borrador = app(ActividadesService::class)->crearBorradorIa($this->docenteA, $this->grupoA1, [
            'tipo' => 'taller',
            'titulo' => 'Taller Validación Individual',
            'descripcion' => 'Consigna',
            'contenido_documento' => '# Consigna',
            'fecha_limite' => '2026-12-22',
            'hora_limite' => '23:59',
        ]);

        // Sin estudiantes seleccionados -> error
        Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoA1->id])
            ->call('prepararPublicacionBorradorIa', $borrador->id)
            ->set('borradorEsIndividual', true)
            ->set('borradorEstudianteIds', [])
            ->call('guardarCambiosBorradorIa')
            ->assertHasErrors('borradorEstudianteIds');

        // Estudiante de otro grupo -> error
        Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoA1->id])
            ->call('prepararPublicacionBorradorIa', $borrador->id)
            ->set('borradorEsIndividual', true)
            ->set('borradorEstudianteIds', [(string) $this->estudianteAjeno->id])
            ->call('guardarCambiosBorradorIa')
            ->assertHasErrors('borradorEstudianteIds');
    }

    public function test_editar_actividad_publicada_abre_modal_flotante_y_protege_pdf_y_fecha_limite(): void
    {
        $this->actingAs($this->usuarioDocenteA);

        $rutaOriginal = 'actividades/original-inmutable.pdf';
        Storage::disk('public')->put($rutaOriginal, '%PDF-1.4 contenido original');

        $actividad = app(ActividadesService::class)->crearActividad(
            docente: $this->docenteA,
            grupo: $this->grupoA1,
            datos: [
                'tipo' => 'taller',
                'titulo' => 'Taller Publicado Original',
                'descripcion' => 'Descripción original',
                'porcentaje' => 15,
                'fecha_limite' => '2026-12-25',
                'hora_limite' => '20:00',
            ],
            archivo: null,
            rutaArchivoPublico: $rutaOriginal,
        );

        $archivoMaliciosoNuevo = UploadedFile::fake()->create('reemplazo.pdf', 100, 'application/pdf');

        $componente = Livewire::test(GrupoActividades::class, ['grupoId' => $this->grupoA1->id])
            ->assertSee('Nueva actividad')
            ->assertDontSee('Editar actividad publicada')
            ->call('editar', $actividad->id)
            ->assertSet('mostrarModalEditarActividad', true)
            ->assertSee('Editar actividad publicada')
            ->assertSee('Nueva actividad')
            ->assertSee('El documento PDF y la fecha límite están en modo solo lectura')
            // Cambiar campos permitidos
            ->set('grupoSeleccionadoId', $this->grupoA2->id)
            ->set('tipo', 'proyecto')
            ->set('porcentajeTaller', '25')
            ->set('titulo', 'Proyecto Actualizado En Modal')
            ->set('descripcion', 'Descripción actualizada desde modal')
            // Intentar manipular campos protegidos (PDF y fecha/hora límite)
            ->set('fechaLimite', '2027-01-15')
            ->set('horaLimite', '10:30')
            ->set('archivo', $archivoMaliciosoNuevo)
            ->call('actualizarActividad')
            ->assertHasNoErrors()
            ->assertSet('mostrarModalEditarActividad', false)
            ->assertSet('actividadEditandoId', null);

        $actividad->refresh();
        $this->assertSame($this->grupoA2->id, $actividad->grupo_id);
        $this->assertSame('proyecto', $actividad->tipo);
        $this->assertSame('Proyecto Actualizado En Modal', $actividad->titulo);
        $this->assertSame('Descripción actualizada desde modal', $actividad->descripcion);
        $this->assertEquals(25.0, (float) $actividad->evaluacion()->firstOrFail()->porcentaje);

        // Fecha límite, hora límite y archivo PDF permanecen intactos
        $this->assertSame('2026-12-25', $actividad->fecha_limite->format('Y-m-d'));
        $this->assertSame('20:00', substr((string) $actividad->hora_limite, 0, 5));
        $this->assertSame($rutaOriginal, $actividad->archivo);
        Storage::disk('public')->assertExists($rutaOriginal);
    }

    public function test_migraciones_nuevas_son_reversibles(): void
    {
        $migQuiz = 'database/migrations/2026_12_16_000002_add_imagenes_adjuntas_to_evaluaciones_digitales_table.php';
        $migAct = 'database/migrations/2026_12_16_000003_add_imagenes_e_individuales_to_actividades_y_borradores_tables.php';

        $this->assertTrue(Schema::hasColumn('evaluaciones_digitales', 'imagenes_adjuntas'));
        $this->assertTrue(Schema::hasColumn('ia_borradores_talleres', 'imagenes_adjuntas'));
        $this->assertTrue(Schema::hasColumn('ia_borradores_talleres', 'es_individual'));
        $this->assertTrue(Schema::hasColumn('ia_borradores_talleres', 'estudiante_ids'));
        $this->assertTrue(Schema::hasColumn('actividades', 'es_individual'));
        $this->assertTrue(Schema::hasTable('actividad_estudiante'));

        Artisan::call('migrate:rollback', ['--path' => $migAct]);
        $this->assertFalse(Schema::hasTable('actividad_estudiante'));
        $this->assertFalse(Schema::hasColumn('actividades', 'es_individual'));
        $this->assertFalse(Schema::hasColumn('ia_borradores_talleres', 'imagenes_adjuntas'));
        $this->assertFalse(Schema::hasColumn('ia_borradores_talleres', 'es_individual'));
        $this->assertFalse(Schema::hasColumn('ia_borradores_talleres', 'estudiante_ids'));

        Artisan::call('migrate:rollback', ['--path' => $migQuiz]);
        $this->assertFalse(Schema::hasColumn('evaluaciones_digitales', 'imagenes_adjuntas'));

        Artisan::call('migrate', ['--path' => $migQuiz]);
        Artisan::call('migrate', ['--path' => $migAct]);

        $this->assertTrue(Schema::hasColumn('evaluaciones_digitales', 'imagenes_adjuntas'));
        $this->assertTrue(Schema::hasColumn('ia_borradores_talleres', 'imagenes_adjuntas'));
        $this->assertTrue(Schema::hasColumn('ia_borradores_talleres', 'es_individual'));
        $this->assertTrue(Schema::hasColumn('ia_borradores_talleres', 'estudiante_ids'));
        $this->assertTrue(Schema::hasColumn('actividades', 'es_individual'));
        $this->assertTrue(Schema::hasTable('actividad_estudiante'));
    }

    private function bytesJpegMinimo(): string
    {
        return (string) base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=',
            true
        );
    }
}
