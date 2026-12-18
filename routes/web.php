<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ReadinessController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WorkerController;
use Illuminate\Support\Facades\Route;

foreach (['project', 'site', 'user', 'worker'] as $parameter) {
    Route::pattern($parameter, '[0-9]+');
}

if (!config('farcheck.proxy')) {
    Route::get('/setup', [SetupController::class, 'show']);
    Route::post('/setup', [SetupController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/readiness', ReadinessController::class);
}

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'show'])->name('login');
    Route::post('/login', [SessionController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy']);
    Route::get('/', DashboardController::class)->name('home');
    Route::get('/projects', [ProjectController::class, 'index']);

    Route::middleware('can:admin')->group(function () {
        Route::get('/workers', [WorkerController::class, 'index']);
        Route::post('/workers', [WorkerController::class, 'issue']);
        Route::patch('/workers/{worker}', [WorkerController::class, 'rename']);
        Route::post('/workers/{worker}/code', [WorkerController::class, 'issue']);
        Route::delete('/workers/{worker}/access', [WorkerController::class, 'revoke']);
        Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::get('/settings', [SettingsController::class, 'edit']);
        Route::put('/settings', [SettingsController::class, 'update']);
        Route::get('/projects/create', [ProjectController::class, 'edit']);
        Route::post('/projects', [ProjectController::class, 'save']);
        Route::get('/projects/{project}/edit', [ProjectController::class, 'edit']);
        Route::put('/projects/{project}', [ProjectController::class, 'save']);
        Route::delete('/projects/{project}', [ProjectController::class, 'destroy']);
    });

    Route::get('/projects/{project}', [ProjectController::class, 'show']);
    Route::get('/projects/{project}/incidents', IncidentController::class)->middleware('can:view,project');
    Route::get('/projects/{project}/sites/{site}', [SiteController::class, 'show'])
        ->scopeBindings()->middleware('can:view,project');
    Route::scopeBindings()->prefix('projects/{project}/sites')->middleware('can:editSites,project')->group(function () {
        Route::get('/create', [SiteController::class, 'edit']);
        Route::post('/', [SiteController::class, 'save']);
        Route::get('/{site}/edit', [SiteController::class, 'edit']);
        Route::put('/{site}', [SiteController::class, 'save']);
        Route::delete('/{site}', [SiteController::class, 'destroy']);
    });
});
