<?php

use App\Http\Controllers;
use App\Http\Middleware\SetFirm;
use Illuminate\Support\Facades\Route;

Route::get('/brand/{slug}/logo', [Controllers\AuthController::class, 'logo'])->name('logo');

Route::middleware('guest')->group(function () {
    Route::get('/login', [Controllers\AuthController::class, 'show'])->name('login');
    // Each firm can share its own branded sign-in address.
    Route::get('/f/{slug}', [Controllers\AuthController::class, 'show'])->name('login.firm');
    Route::post('/login', [Controllers\AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/welcome/{token}', [Controllers\AuthController::class, 'welcome'])->name('welcome');
    Route::post('/welcome/{token}', [Controllers\AuthController::class, 'setPassword'])->middleware('throttle:10,1');
});

Route::middleware(['auth', SetFirm::class])->group(function () {
    Route::post('/logout', [Controllers\AuthController::class, 'logout'])->name('logout');
    Route::get('/', Controllers\OverviewController::class)->name('overview');

    Route::get('/time', [Controllers\TimeController::class, 'show'])->name('time');
    Route::put('/time', [Controllers\TimeController::class, 'save'])->name('time.save');
    Route::post('/time/draft', [Controllers\TimeController::class, 'draft'])->middleware('throttle:10,1')->name('time.draft');
    Route::post('/time/submit', [Controllers\TimeController::class, 'submit'])->name('time.submit');

    Route::get('/engagements', [Controllers\EngagementController::class, 'index'])->name('engagements');
    Route::middleware('can:lead')->group(function () {
        Route::get('/engagements/new', [Controllers\EngagementController::class, 'create'])->name('engagements.create');
        Route::post('/engagements', [Controllers\EngagementController::class, 'store'])->name('engagements.store');

        Route::get('/approvals', [Controllers\ApprovalController::class, 'index'])->name('approvals');
        Route::get('/approvals/{timesheet}', [Controllers\ApprovalController::class, 'show'])->name('approvals.show');
        Route::post('/approvals/{timesheet}', [Controllers\ApprovalController::class, 'decide'])->name('approvals.decide');

        Route::resource('clients', Controllers\ClientController::class)->only(['index', 'create', 'store', 'edit', 'update']);

        Route::get('/reports', [Controllers\ReportController::class, 'show'])->name('reports');
        Route::get('/reports/{report}/{format}', [Controllers\ReportController::class, 'export'])->name('reports.export')
            ->whereIn('report', ['engagements', 'people', 'time'])->whereIn('format', ['xlsx', 'pdf']);
    });
    Route::get('/engagements/{engagement}', [Controllers\EngagementController::class, 'show'])->name('engagements.show')->can('see', 'engagement');
    Route::middleware('can:run,engagement')->group(function () {
        Route::get('/engagements/{engagement}/edit', [Controllers\EngagementController::class, 'edit'])->name('engagements.edit');
        Route::put('/engagements/{engagement}', [Controllers\EngagementController::class, 'update'])->name('engagements.update');
        Route::post('/engagements/{engagement}/progress', [Controllers\EngagementController::class, 'progress'])->name('engagements.progress');
    });

    Route::middleware('can:partner')->group(function () {
        Route::resource('people', Controllers\PeopleController::class)->only(['index', 'create', 'store', 'edit', 'update'])->parameters(['people' => 'user']);
        Route::post('/people/{user}/link', [Controllers\PeopleController::class, 'link'])->name('people.link');
        Route::get('/settings', [Controllers\SettingsController::class, 'show'])->name('settings');
        Route::put('/settings/brand', [Controllers\SettingsController::class, 'brand'])->name('settings.brand');
        Route::put('/settings/grades', [Controllers\SettingsController::class, 'grades'])->name('settings.grades');
        Route::put('/settings/services', [Controllers\SettingsController::class, 'services'])->name('settings.services');
        Route::put('/settings/ai', [Controllers\SettingsController::class, 'ai'])->middleware('throttle:10,1')->name('settings.ai');
        Route::get('/activity', [Controllers\SettingsController::class, 'activity'])->name('activity');
    });
});
