<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AiCourseController;
use App\Http\Controllers\Admin\ChapterController as AdminChapterController;
use App\Http\Controllers\Admin\ChapterQuizController;
use App\Http\Controllers\Admin\ClassChangeRequestController as AdminClassChangeRequestController;
use App\Http\Controllers\Admin\CourseController as AdminCourseController;
use App\Http\Controllers\Admin\CourseImportController;
use App\Http\Controllers\Admin\CourseSectionController as AdminCourseSectionController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FacultyController;
use App\Http\Controllers\Admin\MaintenancePaymentController as AdminMaintenancePaymentController;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\OptionController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\UserAuditController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\ChapterController;
use App\Http\Controllers\ClassChangeRequestController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PracticeQuizController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProgressController;
use App\Http\Controllers\QuizAttemptController;
use App\Http\Controllers\RegistrationController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (! auth()->check()) {
        return redirect()->route('login');
    }

    return redirect()->route(auth()->user()->homeRoute());
});

// Politique de confidentialité : publique (lien exigé par le Play Store).
Route::get('/confidentialite', [AccountController::class, 'privacy'])->name('privacy');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:web-login');
    Route::get('/mot-de-passe-oublie', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/mot-de-passe-oublie', [PasswordResetController::class, 'sendLink'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::get('/reinitialiser-mot-de-passe/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reinitialiser-mot-de-passe', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:6,1')
        ->name('password.update');
    Route::get('/inscription', [RegistrationController::class, 'create'])->name('register');
    Route::post('/inscription', [RegistrationController::class, 'store'])->middleware('throttle:6,1');
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/accueil', DashboardController::class)->name('dashboard');
    Route::get('/progression', ProgressController::class)->name('progress');
    Route::get('/profil', ProfileController::class)->name('profile');
    Route::post('/profil/photo', [ProfileController::class, 'updatePhoto'])->name('profile.photo.update');
    Route::delete('/profil/photo', [ProfileController::class, 'deletePhoto'])->name('profile.photo.delete');
    Route::post('/profil/classe', [ClassChangeRequestController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('profile.class-change.store');
    Route::delete('/profil/classe/{classChange}', [ClassChangeRequestController::class, 'destroy'])->name('profile.class-change.destroy');
    Route::delete('/profil', [AccountController::class, 'destroy'])->middleware('throttle:6,1')->name('account.destroy');

    // Frais de maintenance (toujours accessibles, même quand l'accès aux cours est suspendu).
    Route::get('/frais-de-maintenance', [PaymentController::class, 'show'])->name('payments.show');
    Route::post('/frais-de-maintenance', [PaymentController::class, 'store'])->middleware('throttle:10,1')->name('payments.store');
    Route::get('/brevets', [CertificateController::class, 'index'])->name('certificates.index');
    Route::get('/brevets/{course}', [CertificateController::class, 'show'])->name('certificates.show');

    // Cours, chapitres et interrogations : suspendus si les frais de maintenance sont impayés après le délai de grâce.
    Route::middleware('fees')->group(function () {
        Route::get('/courses', [CourseController::class, 'index'])->name('courses.index');
        Route::get('/courses/{course}', [CourseController::class, 'show'])->name('courses.show');

        Route::get('/courses/{course}/chapters/{chapter}', [ChapterController::class, 'show'])
            ->scopeBindings()
            ->name('chapters.show');

        Route::post('/courses/{course}/chapters/{chapter}/read', [ChapterController::class, 'markAsRead'])
            ->scopeBindings()
            ->name('chapters.read');

        Route::post('/courses/{course}/chapters/{chapter}/quizzes/{quiz}', [QuizAttemptController::class, 'store'])
            ->middleware('throttle:quiz-submissions')
            ->scopeBindings()
            ->name('quizzes.submit');

        Route::get('/courses/{course}/chapters/{chapter}/quizzes/{quiz}/attempts/{attempt}', [QuizAttemptController::class, 'show'])
            ->scopeBindings()
            ->name('quizzes.result');

        // Reprise avec un questionnaire généré par l'IA (personnalisé, corrigé côté serveur).
        Route::post('/courses/{course}/chapters/{chapter}/quizzes/{quiz}/reprise', [PracticeQuizController::class, 'store'])
            ->middleware('throttle:ai-practice')
            ->name('practice.store');
        Route::get('/courses/{course}/chapters/{chapter}/quizzes/{quiz}/reprise/{practiceQuiz}', [PracticeQuizController::class, 'show'])
            ->name('practice.show');
        Route::post('/courses/{course}/chapters/{chapter}/quizzes/{quiz}/reprise/{practiceQuiz}', [PracticeQuizController::class, 'submit'])
            ->middleware('throttle:quiz-submissions')
            ->name('practice.submit');
    });
});

Route::middleware(['auth', 'staff'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', AdminDashboardController::class)->name('dashboard');

    Route::get('/changements-de-classe', [AdminClassChangeRequestController::class, 'index'])->name('class-changes.index');
    Route::post('/changements-de-classe/{classChange}/accepter', [AdminClassChangeRequestController::class, 'approve'])->name('class-changes.approve');
    Route::post('/changements-de-classe/{classChange}/refuser', [AdminClassChangeRequestController::class, 'reject'])->name('class-changes.reject');

    Route::get('/notifications', [AdminNotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/unread-count', [AdminNotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::post('/notifications/read-all', [AdminNotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::get('/notifications/{notification}', [AdminNotificationController::class, 'show'])->name('notifications.show');

    Route::get('/courses/ia/nouveau', [AiCourseController::class, 'create'])->name('courses.ai.create');
    Route::post('/courses/ia', [AiCourseController::class, 'store'])
        ->middleware('throttle:ai-authoring')
        ->name('courses.ai.store');
    Route::get('/courses/{course}/ia/progression', [AiCourseController::class, 'progress'])->name('courses.ai.progress');

    Route::get('/courses/import', [CourseImportController::class, 'create'])->name('courses.import');
    Route::get('/courses/import/modele', [CourseImportController::class, 'template'])->name('courses.import.template');
    Route::get('/courses/import/modele-csv', [CourseImportController::class, 'csvTemplate'])->name('courses.import.csv-template');
    Route::post('/courses/import', [CourseImportController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('courses.import.store');
    Route::get('/courses/import/suivi/{courseImport}', [CourseImportController::class, 'status'])->name('courses.import.status');
    Route::get('/courses/import/apercu/{token}', [CourseImportController::class, 'preview'])->name('courses.import.preview');
    Route::post('/courses/import/apercu/{token}', [CourseImportController::class, 'confirm'])->name('courses.import.confirm');
    Route::delete('/courses/import/apercu/{token}', [CourseImportController::class, 'cancel'])->name('courses.import.cancel');
    Route::post('/course-description-images', [AdminCourseController::class, 'uploadDescriptionImage'])
        ->name('courses.description-images.store');

    Route::resource('courses', AdminCourseController::class);
    Route::post('/courses/{course}/chapters', [AdminChapterController::class, 'store'])->name('chapters.store');
    Route::get('/courses/{course}/chapters/{chapter}/edit', [AdminChapterController::class, 'edit'])->name('chapters.edit');
    Route::put('/courses/{course}/chapters/{chapter}', [AdminChapterController::class, 'update'])->name('chapters.update');
    Route::delete('/courses/{course}/chapters/{chapter}', [AdminChapterController::class, 'destroy'])->name('chapters.destroy');

    // Évaluations de fin de cours : {type} = interrogation | examen.
    Route::post('/courses/{course}/evaluation-finale/{type}', [AdminChapterController::class, 'storeFinal'])
        ->whereIn('type', ['interrogation', 'examen'])
        ->name('chapters.final.store');
    Route::post('/courses/{course}/chapters/{chapter}/evaluation-finale/generer', [AdminChapterController::class, 'generateFinal'])
        ->middleware('throttle:ai-authoring')
        ->scopeBindings()
        ->name('chapters.final.generate');
    Route::get('/courses/{course}/evaluations-finales/avancement', [AdminChapterController::class, 'finalStatus'])
        ->name('chapters.final.status');

    // Parties d'un cours (regroupent des chapitres).
    Route::post('/courses/{course}/parties', [AdminCourseSectionController::class, 'store'])->name('sections.store');
    Route::put('/courses/{course}/parties/{section}', [AdminCourseSectionController::class, 'update'])->name('sections.update');
    Route::delete('/courses/{course}/parties/{section}', [AdminCourseSectionController::class, 'destroy'])->name('sections.destroy');

    Route::get('/courses/{course}/chapters/{chapter}/interrogation', [ChapterQuizController::class, 'edit'])->name('quizzes.edit');
    Route::put('/courses/{course}/chapters/{chapter}/interrogation', [ChapterQuizController::class, 'update'])->name('quizzes.update');
    Route::post('/courses/{course}/chapters/{chapter}/interrogation/ia', [ChapterQuizController::class, 'generate'])
        ->middleware('throttle:ai-authoring')
        ->name('quizzes.generate');
    Route::delete('/courses/{course}/chapters/{chapter}/interrogation', [ChapterQuizController::class, 'destroy'])->name('quizzes.destroy');

    Route::get('/users/{user}/audit', [UserAuditController::class, 'show'])->name('users.audit');
    Route::resource('users', AdminUserController::class)->except(['show']);

    Route::middleware('superadmin')->group(function () {
        Route::resource('faculties', FacultyController::class)->except(['show']);
        Route::resource('options', OptionController::class)->except(['show']);
        Route::resource('promotions', PromotionController::class)->except(['show']);

        // Paramètres de la plateforme et frais de maintenance.
        Route::get('/parametres', [AdminSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/parametres', [AdminSettingsController::class, 'update'])->name('settings.update');
        Route::get('/paiements', [AdminMaintenancePaymentController::class, 'index'])->name('payments.index');
        Route::post('/paiements/{payment}/valider', [AdminMaintenancePaymentController::class, 'approve'])->name('payments.approve');
        Route::post('/paiements/{payment}/refuser', [AdminMaintenancePaymentController::class, 'reject'])->name('payments.reject');
    });
});
