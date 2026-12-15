<?php

use Illuminate\Support\Facades\Route;
use LaraAdmin\Http\Controllers\BuilderController;
use LaraAdmin\Http\Controllers\LoginController;
use LaraAdmin\Http\Controllers\ResourceController;
use LaraAdmin\Http\Middleware\EnsureAdmin;
use LaraAdmin\Http\Middleware\UseFrontend;
use LaraAdmin\Panel;

// The admin panel, at /console by default (config/lara-admin.php).
Route::middleware('web')->prefix(config('lara-admin.path'))->name('lara-admin.')->group(function () {
    // The stylesheet, served from the package so it never needs publishing. Before {resource}/{id}, which would match it.
    Route::get('assets/admin.css', fn () => response()->file(Panel::cssPath(), ['Content-Type' => 'text/css', 'Cache-Control' => 'public, max-age=31536000, immutable']))->name('css');

    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:5,1')->name('login.store');
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::middleware([...config('lara-admin.middleware'), EnsureAdmin::class, UseFrontend::class])->group(function () {
        Route::get('/', [ResourceController::class, 'dashboard'])->name('dashboard');

        // The Resource builder writes PHP files, so its routes exist only in local development with the flag on.
        // Registered before {resource}, which would otherwise take /builder as a resource name.
        if (Panel::builderEnabled()) {
            Route::middleware('can:use-lara-admin-builder')->prefix('builder')->name('builder.')->group(function () {
                Route::get('/', [BuilderController::class, 'index'])->name('index');
                Route::get('form', [BuilderController::class, 'show'])->name('show');
                Route::get('{model}/edit', [BuilderController::class, 'edit'])->name('edit');
                Route::middleware('throttle:20,1')->group(function () {
                    Route::post('preview', [BuilderController::class, 'preview'])->name('preview');
                    Route::post('/', [BuilderController::class, 'store'])->name('store');
                    Route::post('{model}/migrate', [BuilderController::class, 'migrate'])->name('migrate');
                    Route::delete('{model}', [BuilderController::class, 'destroy'])->name('destroy');
                });
            });
        }

        Route::get('{resource}', [ResourceController::class, 'index'])->name('index');
        Route::get('{resource}/create', [ResourceController::class, 'create'])->name('create');
        Route::post('{resource}', [ResourceController::class, 'store'])->name('store');
        Route::post('{resource}/actions', [ResourceController::class, 'action'])->name('action');
        Route::get('{resource}/export', [ResourceController::class, 'export'])->name('export');
        Route::get('{resource}/{id}', [ResourceController::class, 'show'])->name('show');
        Route::get('{resource}/{id}/edit', [ResourceController::class, 'edit'])->name('edit');
        Route::put('{resource}/{id}', [ResourceController::class, 'update'])->name('update');
        Route::delete('{resource}/{id}', [ResourceController::class, 'destroy'])->name('destroy');
    });
});
