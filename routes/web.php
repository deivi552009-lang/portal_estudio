<?php

use App\Http\Controllers\ActividadArchivoController;
use App\Http\Controllers\GuiaEstudioArchivoController;
use App\Http\Controllers\ProfileController;
use App\Livewire\Docente\Calendario;
use App\Livewire\Docente\ConfiguracionPonderaciones;
use App\Livewire\Docente\Dashboard;
use App\Livewire\Docente\GrupoActividades;
use App\Livewire\Docente\GrupoAsistencia;
use App\Livewire\Docente\GrupoEstudiantes;
use App\Livewire\Docente\GrupoNotas;
use App\Livewire\Docente\GuiasEstudio;
use App\Livewire\Docente\HistorialAsistencia;
use App\Livewire\Docente\MonitoreoQuizParciales;
use App\Livewire\Docente\QuizParciales;
use App\Livewire\Docente\RevisionQuizParciales;
use App\Livewire\Estudiante\Asistencia;
use App\Livewire\Estudiante\Calendario as EstudianteCalendario;
use App\Livewire\Estudiante\Dashboard as EstudianteDashboard;
use App\Livewire\Estudiante\EvaluacionesDigitales;
use App\Livewire\Estudiante\Notas;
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

    // Gestión de grupos y estudiantes
    Route::get('/docente/grupos', GrupoEstudiantes::class)
        ->name('docente.grupos');

    // Notas de un grupo
    Route::get('/docente/grupo/{grupoId}/notas', GrupoNotas::class)
        ->name('docente.grupo.notas');

    // Registro de asistencia
    Route::get('/docente/grupo/{grupoId}/asistencia', GrupoAsistencia::class)
        ->name('docente.grupo.asistencia');

    // Historial de asistencia
    Route::get(
        '/docente/grupo/{grupoId}/asistencia/historial',
        HistorialAsistencia::class
    )->name('docente.grupo.asistencia.historial');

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

    // Quiz / Parciales
    Route::get('/docente/quizzes', QuizParciales::class)
        ->name('docente.quizzes');

    Route::get('/docente/quizzes/revision', RevisionQuizParciales::class)
        ->name('docente.quizzes.revision');

    Route::get('/docente/quizzes/monitoreo', MonitoreoQuizParciales::class)
        ->name('docente.quizzes.monitoreo');

    // Guías de Estudio
    Route::get('/docente/guias-estudio', GuiasEstudio::class)
        ->name('docente.guias-estudio');

    Route::get('/docente/guias-estudio/{guia}/ver', [GuiaEstudioArchivoController::class, 'ver'])
        ->name('docente.guias-estudio.ver');

    Route::get('/docente/guias-estudio/{guia}/descargar', [GuiaEstudioArchivoController::class, 'descargar'])
        ->name('docente.guias-estudio.descargar');

    // Configuración de ponderaciones
    Route::get('/docente/configuracion', ConfiguracionPonderaciones::class)
        ->name('docente.configuracion');

    // Calendario
    Route::get('/docente/calendario', Calendario::class)
        ->name('docente.calendario');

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

    Route::get('/estudiante/evaluaciones-digitales', EvaluacionesDigitales::class)
        ->name('estudiante.evaluaciones-digitales');

    Route::get('/estudiante/asistencia', Asistencia::class)
        ->name('estudiante.asistencia');

    Route::get('/estudiante/calendario', EstudianteCalendario::class)
        ->name('estudiante.calendario');
});

require __DIR__.'/auth.php';
