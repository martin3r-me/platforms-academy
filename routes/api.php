<?php

use Illuminate\Support\Facades\Route;
use Platform\Academy\Http\Controllers\Api\CourseController;

/**
 * Academy API Routes
 *
 * Prefix `/api/academy`, Middleware `['api', 'api.auth']` (Bearer-Token via Passport)
 * werden von ModuleRouter::apiGroup('academy', ...) im ServiceProvider gesetzt.
 *
 * Kurskatalog für die öffentliche Website. Team ergibt sich aus dem Token-User.
 */
Route::get('/courses', [CourseController::class, 'index']);
Route::get('/courses/health', [CourseController::class, 'health']);
Route::get('/courses/{uuid}', [CourseController::class, 'show']);

/*
 * Lernende-Schnittstelle — für jeden Token-User (Mensch wie Agent): Zuweisungen, Kurs lesen,
 * Lektion abschließen, Quiz abgeben. Abschluss/Zertifikat über dieselben Services wie die Oberfläche.
 */
Route::prefix('learner')->group(function () {
    Route::get('/assignments', [\Platform\Academy\Http\Controllers\Api\LearnerController::class, 'assignments']);
    Route::get('/courses/{uuid}', [\Platform\Academy\Http\Controllers\Api\LearnerController::class, 'course']);
    Route::post('/lessons/{uuid}/complete', [\Platform\Academy\Http\Controllers\Api\LearnerController::class, 'complete']);
    Route::post('/lessons/{uuid}/quiz', [\Platform\Academy\Http\Controllers\Api\LearnerController::class, 'quiz']);
});

/*
 * Lehrer-Schnittstelle — Lektionen in Merksätze übersetzen (nur Entwürfe; freigeben kann nur ein
 * anderer Mensch in der Oberfläche).
 */
Route::prefix('teacher')->group(function () {
    Route::get('/pending', [\Platform\Academy\Http\Controllers\Api\TeacherController::class, 'pending']);
    Route::post('/lessons/{uuid}/takeaways', [\Platform\Academy\Http\Controllers\Api\TeacherController::class, 'draft']);
});
