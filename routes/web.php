<?php

use App\Http\Controllers\AcademicHistoryController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AdmissionProfileController;
use App\Http\Controllers\AdvisoryController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ExperienceController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\HealthProfileController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\IndicatorController;
use App\Http\Controllers\InternshipController;
use App\Http\Controllers\InternshipFollowUpController;
use App\Http\Controllers\InternshipManagementController;
use App\Http\Controllers\InterventionController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\MyTutorController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\ThesisController;
use App\Http\Controllers\ThesisManagementController;
use App\Http\Controllers\TutorRequestController;
use App\Http\Controllers\TutorshipController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::redirect('/', '/panel');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login.show');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1')->name('login.store');

    // Recuperación de contraseña (#46). Los nombres password.* los usa el broker de Laravel para armar el enlace.
    Route::get('/olvide-contrasena', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/olvide-contrasena', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/restablecer-contrasena/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/restablecer-contrasena', [PasswordResetController::class, 'update'])->middleware('throttle:5,1')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/notificaciones', NotificationController::class)->name('notifications.index');
    Route::post('/notificaciones/leidas', [NotificationController::class, 'markRead'])->name('notifications.read');

    Route::get('/panel', [PanelController::class, 'index'])->name('panel.index');
    Route::post('/alertas/{alerta}/atender', [AlertController::class, 'attend'])->name('alerts.attend');

    Route::middleware('role:profesor,coordinacion')->group(function () {
        Route::get('/estudiantes', [StudentController::class, 'index'])->name('students.index');
        Route::get('/estudiantes/exportar', [ExportController::class, 'students'])->name('students.export');
        Route::get('/estudiantes/{student}', [StudentController::class, 'show'])->name('students.show');
        Route::get('/estudiantes/{student}/exportar', [ExportController::class, 'student'])->name('students.ficha-export');
    });

    Route::get('/mis-asesorias', [AdvisoryController::class, 'index'])->middleware('role:profesor')->name('advisories.index');

    // El profesor pide acompañar a un estudiante; el estudiante decide en «Mi tutor» (consentimiento).
    Route::middleware('role:profesor')->group(function () {
        Route::get('/tutoria/solicitudes', [TutorRequestController::class, 'index'])->name('tutor-requests.index');
        Route::post('/tutoria/solicitudes', [TutorRequestController::class, 'store'])->name('tutor-requests.store');
        Route::delete('/tutoria/solicitudes/{solicitud}', [TutorRequestController::class, 'destroy'])->name('tutor-requests.destroy');
    });

    Route::middleware('role:estudiante')->group(function () {
        Route::get('/mi-tutor', [MyTutorController::class, 'show'])->name('my-tutor.show');
        Route::post('/mi-tutor/solicitudes/{solicitud}/aceptar', [MyTutorController::class, 'accept'])->name('my-tutor.accept');
        Route::post('/mi-tutor/solicitudes/{solicitud}/rechazar', [MyTutorController::class, 'reject'])->name('my-tutor.reject');
        Route::delete('/mi-tutor/vinculo', [MyTutorController::class, 'revoke'])->name('my-tutor.revoke');
    });

    Route::get('/experiencias', [ExperienceController::class, 'index'])->name('experiencias.index');

    Route::middleware('role:estudiante,coordinacion')->group(function () {
        Route::get('/experiencias/crear', [ExperienceController::class, 'create'])->name('experiencias.create');
        Route::post('/experiencias', [ExperienceController::class, 'store'])->name('experiencias.store');
        Route::get('/experiencias/{experiencia}/editar', [ExperienceController::class, 'edit'])->name('experiencias.edit');
        Route::put('/experiencias/{experiencia}', [ExperienceController::class, 'update'])->name('experiencias.update');
        Route::delete('/experiencias/{experiencia}', [ExperienceController::class, 'destroy'])->name('experiencias.destroy');
        Route::post('/experiencias/{experiencia}/validacion', [ExperienceController::class, 'validateExperience'])->name('experiencias.validate');
        Route::post('/experiencias/{experiencia}/rechazo', [ExperienceController::class, 'reject'])->name('experiencias.reject');
    });

    Route::middleware('role:profesor,coordinacion')->group(function () {
        Route::get('/estudiantes/{student}/tutorias/crear', [TutorshipController::class, 'create'])->name('tutorships.create');
        Route::post('/estudiantes/{student}/tutorias', [TutorshipController::class, 'store'])->name('tutorships.store');
        Route::get('/tutorias/{tutoria}/editar', [TutorshipController::class, 'edit'])->name('tutorships.edit');
        Route::put('/tutorias/{tutoria}', [TutorshipController::class, 'update'])->name('tutorships.update');
        Route::delete('/tutorias/{tutoria}', [TutorshipController::class, 'destroy'])->name('tutorships.destroy');

        Route::get('/estudiantes/{student}/intervenciones/crear', [InterventionController::class, 'create'])->name('interventions.create');
        Route::post('/estudiantes/{student}/intervenciones', [InterventionController::class, 'store'])->name('interventions.store');
        Route::get('/intervenciones/{intervencion}/cerrar', [InterventionController::class, 'close'])->name('interventions.close');
        Route::put('/intervenciones/{intervencion}/cierre', [InterventionController::class, 'storeClose'])->name('interventions.do-close');
    });

    Route::middleware('role:estudiante,coordinacion')->group(function () {
        Route::get('/solicitudes/nueva', [RequestController::class, 'create'])->name('requests.create');
        Route::post('/solicitudes', [RequestController::class, 'store'])->name('requests.store');
    });

    Route::get('/perfil', [ProfileController::class, 'show'])->middleware('role:estudiante')->name('profile.show');
    Route::put('/perfil', [ProfileController::class, 'update'])->middleware('role:estudiante')->name('profile.update');
    Route::put('/perfil/ingreso', [AdmissionProfileController::class, 'updateOwn'])->middleware('role:estudiante')->name('admission-profile.update-own');

    Route::middleware('role:coordinacion')->group(function () {
        Route::get('/estudiantes/{student}/perfil-ingreso/editar', [AdmissionProfileController::class, 'edit'])->name('admission-profile.edit');
        Route::put('/estudiantes/{student}/perfil-ingreso', [AdmissionProfileController::class, 'update'])->name('admission-profile.update');
        Route::get('/estudiantes/{student}/perfil-salud', [HealthProfileController::class, 'show'])->name('health-profile.show');
        Route::get('/estudiantes/{student}/perfil-salud/editar', [HealthProfileController::class, 'edit'])->name('health-profile.edit');
        Route::put('/estudiantes/{student}/perfil-salud', [HealthProfileController::class, 'update'])->name('health-profile.update');
    });
    Route::get('/trabajo-de-grado', [ThesisController::class, 'show'])->middleware('role:estudiante')->name('thesis.show');
    Route::put('/trabajo-de-grado', [ThesisController::class, 'update'])->middleware('role:estudiante')->name('thesis.update');
    Route::get('/historia-academica', [AcademicHistoryController::class, 'index'])->middleware('role:estudiante')->name('academic-history.index');
    Route::get('/practica', [InternshipController::class, 'show'])->middleware('role:estudiante')->name('internship.show');
    Route::put('/practica', [InternshipController::class, 'update'])->middleware('role:estudiante')->name('internship.update');

    Route::get('/solicitudes', [RequestController::class, 'index'])->name('requests.index');
    Route::get('/solicitudes/{solicitud}', [RequestController::class, 'show'])->name('requests.show');
    Route::get('/solicitudes/{solicitud}/soportes/{soporte}', [RequestController::class, 'download'])
        ->name('requests.attachments.show');

    Route::middleware('role:coordinacion')->group(function () {
        Route::post('/solicitudes/{solicitud}/revision', [RequestController::class, 'startReview'])->name('requests.review');
        Route::post('/solicitudes/{solicitud}/decision', [RequestController::class, 'decide'])->name('requests.decision');
    });

    // RF-21: Coordinación registra la práctica empresarial desde la ficha del estudiante.
    Route::middleware('role:coordinacion')->group(function () {
        Route::get('/estudiantes/{student}/practica/crear', [InternshipManagementController::class, 'create'])->name('internships.create');
        Route::post('/estudiantes/{student}/practica', [InternshipManagementController::class, 'store'])->name('internships.store');
        // RF-18: alta del trabajo de grado al aprobarse la propuesta.
        Route::get('/estudiantes/{student}/trabajo-de-grado/crear', [ThesisManagementController::class, 'create'])->name('theses.create');
        Route::post('/estudiantes/{student}/trabajo-de-grado', [ThesisManagementController::class, 'store'])->name('theses.store');
    });

    // El asesor ve solo la práctica que asesora (no la ficha, que exige el vínculo de tutoría aceptado); Coordinación ve todas.
    Route::get('/mis-practicas', [InternshipManagementController::class, 'index'])->middleware('role:profesor')->name('internships.index');
    // El director y el codirector ven solo el trabajo que dirigen (no la ficha, que exige el vínculo de tutoría aceptado).
    Route::get('/mis-trabajos-de-grado', [ThesisManagementController::class, 'index'])->middleware('role:profesor')->name('theses.index');
    Route::get('/trabajos-de-grado/{trabajo}', [ThesisManagementController::class, 'show'])->middleware('role:profesor,coordinacion')->name('theses.manage');
    // RF-20: cambio de estado por Coordinación o por el director, con traza.
    Route::put('/trabajos-de-grado/{trabajo}/estado', [ThesisManagementController::class, 'changeStatus'])->middleware('role:profesor,coordinacion')->name('theses.status');

    Route::get('/practicas/{practica}', [InternshipManagementController::class, 'show'])->middleware('role:profesor,coordinacion')->name('internships.manage');
    // RF-24: apreciación final del jefe o del asesor, cada una con su fecha; la registran el asesor y Coordinación.
    Route::put('/practicas/{practica}/apreciaciones/{tipo}', [InternshipManagementController::class, 'appraise'])
        ->middleware('role:profesor,coordinacion')->whereIn('tipo', ['jefe', 'asesor'])->name('internships.appraise');

    // RF-23: seguimientos periódicos del asesor; su autor los corrige o borra dentro de la ventana de edición.
    Route::middleware('role:profesor')->group(function () {
        Route::post('/practicas/{practica}/seguimientos', [InternshipFollowUpController::class, 'store'])->name('internship-follow-ups.store');
        Route::get('/seguimientos/{seguimiento}/editar', [InternshipFollowUpController::class, 'edit'])->name('internship-follow-ups.edit');
        Route::put('/seguimientos/{seguimiento}', [InternshipFollowUpController::class, 'update'])->name('internship-follow-ups.update');
        Route::delete('/seguimientos/{seguimiento}', [InternshipFollowUpController::class, 'destroy'])->name('internship-follow-ups.destroy');
    });

    Route::get('/indicadores', [IndicatorController::class, 'index'])
        ->middleware('role:coordinacion')
        ->name('indicators.index');

    Route::middleware('role:coordinacion')->group(function () {
        Route::redirect('/admin', '/admin/usuarios');
        Route::get('/admin/usuarios', [AdminController::class, 'users'])->name('users.index');
        Route::get('/admin/usuarios/crear', [AdminUserController::class, 'create'])->name('users.create');
        Route::post('/admin/usuarios', [AdminUserController::class, 'store'])->name('users.store');
        Route::get('/admin/usuarios/{usuario}/editar', [AdminUserController::class, 'edit'])->name('users.edit');
        Route::put('/admin/usuarios/{usuario}', [AdminUserController::class, 'update'])->name('users.update');

        Route::get('/admin/cargas', [AdminController::class, 'imports'])->name('cargas.index');
        Route::get('/admin/cargas/nueva', [ImportController::class, 'create'])->name('cargas.create');
        Route::post('/admin/cargas/previsualizar', [ImportController::class, 'preview'])->middleware('throttle:20,1')->name('cargas.preview');
        Route::post('/admin/cargas', [ImportController::class, 'store'])->name('cargas.store');
        Route::get('/admin/cargas/plantilla/{tipo}', [ImportController::class, 'template'])->where('tipo', '[a-z]+')->name('cargas.template');

        Route::get('/admin/catalogos', [CatalogController::class, 'index'])->name('catalogos.index');
        // Catalogs::get() responde 404 a un catálogo que no existe; {registro} solo acepta números.
        Route::get('/admin/catalogos/{catalogo}/crear', [CatalogController::class, 'create'])->name('catalogos.create');
        Route::post('/admin/catalogos/{catalogo}', [CatalogController::class, 'store'])->name('catalogos.store');
        Route::get('/admin/catalogos/{catalogo}/{registro}/editar', [CatalogController::class, 'edit'])->whereNumber('registro')->name('catalogos.edit');
        Route::put('/admin/catalogos/{catalogo}/{registro}', [CatalogController::class, 'update'])->whereNumber('registro')->name('catalogos.update');
        Route::delete('/admin/catalogos/{catalogo}/{registro}', [CatalogController::class, 'destroy'])->whereNumber('registro')->name('catalogos.destroy');

        Route::get('/admin/bitacora', [AdminController::class, 'audit'])->name('bitacora.index');

        // Sincronización con la API institucional de historia académica (#54).
        Route::get('/admin/sincronizaciones', [SyncController::class, 'index'])->name('sincronizaciones.index');
        Route::post('/admin/sincronizaciones', [SyncController::class, 'run'])->middleware('throttle:6,1')->name('sincronizaciones.run');
        Route::post('/admin/sincronizaciones/{log}/reintentar', [SyncController::class, 'retry'])->middleware('throttle:6,1')->name('sincronizaciones.retry');
        Route::post('/estudiantes/{student}/sincronizar', [SyncController::class, 'student'])->middleware('throttle:12,1')->name('students.sync');
    });
});
