<?php

use App\Http\Controllers\ActividadArchivoController;
use App\Http\Controllers\CobroReciboController;
use App\Http\Controllers\EstudianteActividadArchivoController;
use App\Http\Controllers\EstudianteDocumentoController;
use App\Http\Controllers\EstudiantePerfilPdfController;
use App\Http\Controllers\EstudiantePlantillaImportacionController;
use App\Http\Controllers\EvaluacionDigitalPdfController;
use App\Http\Controllers\GuiaEstudioArchivoController;
use App\Http\Controllers\IaBorradorTallerArchivoController;
use App\Http\Controllers\InformeFinancieroController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReporteDocenteSoporteController;
use App\Http\Controllers\ReporteSoporteController;
use App\Livewire\Docente\AnalisisControl;
use App\Livewire\Docente\Calendario;
use App\Livewire\Docente\CobrosPagos;
use App\Livewire\Docente\ConfiguracionInasistencias;
use App\Livewire\Docente\ConfiguracionPeriodos;
use App\Livewire\Docente\ConfiguracionPonderaciones;
use App\Livewire\Docente\Dashboard;
use App\Livewire\Docente\EstudiantePerfil;
use App\Livewire\Docente\Estudiantes;
use App\Livewire\Docente\GrupoActividades;
use App\Livewire\Docente\GrupoAsistencia;
use App\Livewire\Docente\GrupoEstudiantes;
use App\Livewire\Docente\GrupoNotas;
use App\Livewire\Docente\GuiasEstudio;
use App\Livewire\Docente\HistorialAsistencia;
use App\Livewire\Docente\MonitoreoQuizParciales;
use App\Livewire\Docente\ProgramasCursos;
use App\Livewire\Docente\QuizParciales;
use App\Livewire\Docente\Reportes as DocenteReportes;
use App\Livewire\Docente\RevisionQuizParciales;
use App\Livewire\Estudiante\Asistencia;
use App\Livewire\Estudiante\Calendario as EstudianteCalendario;
use App\Livewire\Estudiante\Dashboard as EstudianteDashboard;
use App\Livewire\Estudiante\EvaluacionesDigitales;
use App\Livewire\Estudiante\Notas;
use App\Livewire\Estudiante\Reportes as EstudianteReportes;
use App\Livewire\Estudiante\Talleres;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('inicio');
});

Route::get('/dashboard', function () {
    $rol = strtolower(auth()->user()->role?->nombre ?? '');

    if ($rol === 'estudiante') {
        return redirect()->route('estudiante.dashboard');
    }

    if ($rol === 'docente') {
        return redirect()->route('docente.dashboard');
    }

    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

// ============================================================
// PERFIL DEL USUARIO
// ============================================================

Route::middleware('auth')->group(function () {

    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');

});

// ============================================================
// RUTAS DEL DOCENTE
// ============================================================

Route::middleware(['auth', 'role:docente'])->group(function () {

    // Dashboard del docente
    Route::get('/docente/dashboard', Dashboard::class)
        ->name('docente.dashboard');

    // Gestión de programas y cursos (Docente Independiente, depende de Cobros y Pagos)
    Route::get('/docente/programas', ProgramasCursos::class)
        ->name('docente.programas');

    // Gestión de asignaturas (grupos) y estudiantes
    Route::get('/docente/grupos', GrupoEstudiantes::class)
        ->name('docente.grupos');

    // Directorio de estudiantes
    Route::get('/docente/estudiantes', Estudiantes::class)
        ->name('docente.estudiantes');

    Route::get('/docente/estudiantes/plantilla-importacion', EstudiantePlantillaImportacionController::class)
        ->name('docente.estudiantes.plantilla');

    Route::get('/docente/estudiantes/paz-y-salvos/{pazYSalvo}/ver', [EstudiantePerfilPdfController::class, 'verPazYSalvo'])
        ->whereNumber('pazYSalvo')
        ->name('docente.estudiantes.paz-salvo.ver');

    Route::get('/docente/estudiantes/paz-y-salvos/{pazYSalvo}/descargar', [EstudiantePerfilPdfController::class, 'descargarPazYSalvo'])
        ->whereNumber('pazYSalvo')
        ->name('docente.estudiantes.paz-salvo.descargar');

    Route::get('/docente/estudiantes/recibos-consolidados/{recibo}/ver', [EstudiantePerfilPdfController::class, 'verReciboConsolidado'])
        ->whereNumber('recibo')
        ->name('docente.estudiantes.recibo-consolidado.ver');

    Route::get('/docente/estudiantes/recibos-consolidados/{recibo}/descargar', [EstudiantePerfilPdfController::class, 'descargarReciboConsolidado'])
        ->whereNumber('recibo')
        ->name('docente.estudiantes.recibo-consolidado.descargar');

    Route::get('/docente/estudiantes/documentos/{documento}/ver', [EstudianteDocumentoController::class, 'ver'])
        ->whereNumber('documento')
        ->name('docente.estudiantes.documento.ver');

    Route::get('/docente/estudiantes/documentos/{documento}/descargar', [EstudianteDocumentoController::class, 'descargar'])
        ->whereNumber('documento')
        ->name('docente.estudiantes.documento.descargar');

    Route::get('/docente/estudiantes/{estudianteId}/pdf', [EstudiantePerfilPdfController::class, 'perfil'])
        ->whereNumber('estudianteId')
        ->name('docente.estudiantes.perfil.pdf');

    Route::get('/docente/estudiantes/{estudianteId}', EstudiantePerfil::class)
        ->whereNumber('estudianteId')
        ->name('docente.estudiantes.perfil');

    // Notas (sin grupo para períodos vacíos y con grupo específico)
    Route::get('/docente/notas', GrupoNotas::class)
        ->name('docente.notas');

    Route::get('/docente/grupo/{grupoId}/notas', GrupoNotas::class)
        ->whereNumber('grupoId')
        ->name('docente.grupo.notas');

    // Registro de asistencia
    Route::get('/docente/asistencia', GrupoAsistencia::class)
        ->name('docente.asistencia');

    Route::get('/docente/grupo/{grupoId}/asistencia', GrupoAsistencia::class)
        ->whereNumber('grupoId')
        ->name('docente.grupo.asistencia');

    // Historial de asistencia
    Route::get('/docente/asistencia/historial', HistorialAsistencia::class)
        ->name('docente.asistencia.historial');

    Route::get(
        '/docente/grupo/{grupoId}/asistencia/historial',
        HistorialAsistencia::class
    )->whereNumber('grupoId')->name('docente.grupo.asistencia.historial');

    // Actividades
    Route::get('/docente/actividades', GrupoActividades::class)
        ->name('docente.actividades');

    // Visualización inline de archivos adjuntos
    Route::get(
        '/docente/actividad/{actividad}/archivo',
        ActividadArchivoController::class
    )->name('docente.actividad.archivo');

    Route::get('/docente/grupo/{grupoId}/actividades', GrupoActividades::class)
        ->name('docente.grupo.actividades');

    // Documentos PDF privados de borradores de talleres IA
    Route::get('/docente/borradores-talleres/{borrador}/ver', [IaBorradorTallerArchivoController::class, 'ver'])
        ->whereNumber('borrador')
        ->name('docente.borradores-talleres.ver');

    Route::get('/docente/borradores-talleres/{borrador}/descargar', [IaBorradorTallerArchivoController::class, 'descargar'])
        ->whereNumber('borrador')
        ->name('docente.borradores-talleres.descargar');

    // Quiz / Parciales
    Route::get('/docente/quizzes', QuizParciales::class)
        ->name('docente.quizzes');

    Route::get('/docente/quizzes/{evaluacionDigital}/pdf', [EvaluacionDigitalPdfController::class, 'ver'])
        ->whereNumber('evaluacionDigital')
        ->name('docente.quizzes.pdf.ver');

    Route::get('/docente/quizzes/{evaluacionDigital}/pdf/descargar', [EvaluacionDigitalPdfController::class, 'descargar'])
        ->whereNumber('evaluacionDigital')
        ->name('docente.quizzes.pdf.descargar');

    Route::get('/docente/quizzes/revision', RevisionQuizParciales::class)
        ->name('docente.quizzes.revision');

    Route::get('/docente/quizzes/monitoreo', MonitoreoQuizParciales::class)
        ->name('docente.quizzes.monitoreo');

    // Guías de Estudio
    Route::get('/docente/guias-estudio', GuiasEstudio::class)
        ->name('docente.guias-estudio');

    Route::get('/docente/guias-estudio/{guia}/temario', GuiasEstudio::class)
        ->whereNumber('guia')
        ->name('docente.guias-estudio.temario');

    Route::get('/docente/guias-estudio/{guia}/ver', [GuiaEstudioArchivoController::class, 'ver'])
        ->name('docente.guias-estudio.ver');

    Route::get('/docente/guias-estudio/{guia}/descargar', [GuiaEstudioArchivoController::class, 'descargar'])
        ->name('docente.guias-estudio.descargar');

    // Configuración de ponderaciones
    Route::get('/docente/configuracion', ConfiguracionPonderaciones::class)
        ->name('docente.configuracion');

    // Configuración de inasistencias y alertas de riesgo
    Route::get('/docente/configuracion/inasistencias', ConfiguracionInasistencias::class)
        ->name('docente.configuracion.inasistencias');

    // Configuración de períodos y calendario
    Route::get('/docente/configuracion/periodos', ConfiguracionPeriodos::class)
        ->name('docente.configuracion.periodos');

    // Calendario
    Route::get('/docente/calendario', Calendario::class)
        ->name('docente.calendario');

    // Reportes de estudiantes
    Route::get('/docente/reportes', DocenteReportes::class)
        ->name('docente.reportes');

    Route::get('/docente/reportes/{reporte}/soporte/ver', [ReporteSoporteController::class, 'ver'])
        ->whereNumber('reporte')
        ->name('docente.reportes.soporte.ver');

    Route::get('/docente/reportes/{reporte}/soporte/descargar', [ReporteSoporteController::class, 'descargar'])
        ->whereNumber('reporte')
        ->name('docente.reportes.soporte.descargar');

    Route::get('/docente/reportes/docentes/{reporte}/soporte/ver', [ReporteDocenteSoporteController::class, 'ver'])
        ->whereNumber('reporte')
        ->name('docente.reportes.docente.soporte.ver');

    Route::get('/docente/reportes/docentes/{reporte}/soporte/descargar', [ReporteDocenteSoporteController::class, 'descargar'])
        ->whereNumber('reporte')
        ->name('docente.reportes.docente.soporte.descargar');

    // Cobros y pagos
    Route::get('/docente/cobros-pagos', CobrosPagos::class)
        ->name('docente.cobros-pagos');

    Route::get('/docente/cobros-pagos/analisis', AnalisisControl::class)
        ->name('docente.cobros.analisis');

    Route::get('/docente/cobros-pagos/analisis/informes/{informe}/ver', [InformeFinancieroController::class, 'ver'])
        ->whereNumber('informe')
        ->name('docente.cobros.analisis.informe.ver');

    Route::get('/docente/cobros-pagos/analisis/informes/{informe}/descargar', [InformeFinancieroController::class, 'descargar'])
        ->whereNumber('informe')
        ->name('docente.cobros.analisis.informe.descargar');

    Route::get('/docente/cobros-pagos/recibos/{pago}/ver', [CobroReciboController::class, 'ver'])
        ->whereNumber('pago')
        ->name('docente.cobros.recibo.ver');

    Route::get('/docente/cobros-pagos/recibos/{pago}/descargar', [CobroReciboController::class, 'descargar'])
        ->whereNumber('pago')
        ->name('docente.cobros.recibo.descargar');

    Route::get('/docente/cobros-pagos/pagos/{pago}/soporte/ver', [CobroReciboController::class, 'verSoporte'])
        ->whereNumber('pago')
        ->name('docente.cobros.soporte.ver');

    Route::get('/docente/cobros-pagos/pagos/{pago}/soporte/descargar', [CobroReciboController::class, 'descargarSoporte'])
        ->whereNumber('pago')
        ->name('docente.cobros.soporte.descargar');

});

// ============================================================
// RUTAS DEL ESTUDIANTE
// ============================================================

Route::middleware(['auth', 'role:estudiante'])->group(function () {

    Route::get('/estudiante/dashboard', EstudianteDashboard::class)
        ->name('estudiante.dashboard');

    Route::get('/estudiante/notas', Notas::class)
        ->name('estudiante.notas');

    Route::get('/estudiante/talleres', Talleres::class)
        ->name('estudiante.talleres');

    Route::get('/estudiante/actividad/{actividad}/archivo', [EstudianteActividadArchivoController::class, 'ver'])
        ->whereNumber('actividad')
        ->name('estudiante.actividad.archivo.ver');

    Route::get('/estudiante/actividad/{actividad}/descargar', [EstudianteActividadArchivoController::class, 'descargar'])
        ->whereNumber('actividad')
        ->name('estudiante.actividad.archivo.descargar');

    Route::get('/estudiante/evaluaciones-digitales', EvaluacionesDigitales::class)
        ->name('estudiante.evaluaciones-digitales');

    Route::get('/estudiante/asistencia', Asistencia::class)
        ->name('estudiante.asistencia');

    Route::get('/estudiante/calendario', EstudianteCalendario::class)
        ->name('estudiante.calendario');

    Route::get('/estudiante/reportes', EstudianteReportes::class)
        ->name('estudiante.reportes');

    Route::get('/estudiante/reportes/{reporte}/soporte/ver', [ReporteSoporteController::class, 'ver'])
        ->whereNumber('reporte')
        ->name('estudiante.reportes.soporte.ver');

    Route::get('/estudiante/reportes/{reporte}/soporte/descargar', [ReporteSoporteController::class, 'descargar'])
        ->whereNumber('reporte')
        ->name('estudiante.reportes.soporte.descargar');

    Route::get('/estudiante/reportes/docentes/{reporte}/soporte/ver', [ReporteDocenteSoporteController::class, 'ver'])
        ->whereNumber('reporte')
        ->name('estudiante.reportes.docente.soporte.ver');

    Route::get('/estudiante/reportes/docentes/{reporte}/soporte/descargar', [ReporteDocenteSoporteController::class, 'descargar'])
        ->whereNumber('reporte')
        ->name('estudiante.reportes.docente.soporte.descargar');

    // Recibos de cobros y pagos
    Route::get('/estudiante/cobros/recibos/{pago}/ver', [CobroReciboController::class, 'ver'])
        ->whereNumber('pago')
        ->name('estudiante.cobros.recibo.ver');

    Route::get('/estudiante/cobros/recibos/{pago}/descargar', [CobroReciboController::class, 'descargar'])
        ->whereNumber('pago')
        ->name('estudiante.cobros.recibo.descargar');
});

require __DIR__.'/auth.php';
