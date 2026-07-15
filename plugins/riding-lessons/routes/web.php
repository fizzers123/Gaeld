<?php

use Illuminate\Support\Facades\Route;
use Plugins\RidingLessons\Controllers\ContactLookupController;
use Plugins\RidingLessons\Controllers\LessonAppController;
use Plugins\RidingLessons\Controllers\LessonController;
use Plugins\RidingLessons\Controllers\LessonTypeController;
use Plugins\RidingLessons\Controllers\ReviewController;

// Plugin routes get no middleware by default — apply the same stack as the
// core org-scoped app routes (see routes/web.php in the host app).
Route::middleware(['web', 'auth', 'verified', 'org', 'org-2fa', 'subscription'])
    ->prefix('lessons')
    ->name('rl.')
    ->group(function () {
        // JSON API consumed by the SPA (session cookie + CSRF header).
        Route::prefix('api')->group(function () {
            Route::get('/today', [ReviewController::class, 'today'])->name('today');
            Route::post('/lessons/{lesson}/confirm', [ReviewController::class, 'confirmLesson'])->name('lessons.confirm');
            Route::post('/lessons/{lesson}/cancel', [ReviewController::class, 'cancelLesson'])->name('lessons.cancel');
            Route::post('/lessons/{lesson}/finalize-invoice', [ReviewController::class, 'finalizeInvoice'])->name('lessons.finalize-invoice');

            Route::get('/lessons', [LessonController::class, 'index'])->name('lessons.index');
            Route::post('/lessons', [LessonController::class, 'store'])->name('lessons.store');
            Route::patch('/lessons/{lesson}', [LessonController::class, 'update'])->name('lessons.update');
            Route::delete('/lessons/{lesson}', [LessonController::class, 'destroy'])->name('lessons.destroy');

            Route::get('/lesson-types', [LessonTypeController::class, 'index'])->name('lesson-types.index');
            Route::post('/lesson-types', [LessonTypeController::class, 'store'])->name('lesson-types.store');
            Route::patch('/lesson-types/{lessonType}', [LessonTypeController::class, 'update'])->name('lesson-types.update');
            Route::delete('/lesson-types/{lessonType}', [LessonTypeController::class, 'destroy'])->name('lesson-types.destroy');

            Route::get('/contacts', [ContactLookupController::class, 'index'])->name('contacts.index');
        });

        // PWA shell — catch-all so SPA routes deep-link.
        Route::get('/app/{any?}', [LessonAppController::class, 'shell'])
            ->where('any', '.*')
            ->name('app');
    });
