<?php

use App\Http\Controllers\ClassificationHistoryController;
use App\Http\Controllers\ConcessionaireClassificationController;
use App\Http\Controllers\ConcessionaireController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware([
    'auth',
    'account.active',
    'password.changed',
])->group(function () {

    // Dashboard
    Route::get('/dashboard', [
        DashboardController::class,
        'index',
    ])->middleware('verified')->name('dashboard');

    // Profile
    Route::get('/profile', [
        ProfileController::class,
        'edit',
    ])->name('profile.edit');

    Route::patch('/profile', [
        ProfileController::class,
        'update',
    ])->name('profile.update');

    // Administrator-only modules
    Route::middleware('role:ADMIN')->group(function () {

        // Concessionaire Registration
        Route::get('/concessionaires/create', [
            ConcessionaireController::class,
            'create',
        ])->name('concessionaires.create');

        Route::post('/concessionaires', [
            ConcessionaireController::class,
            'store',
        ])->name('concessionaires.store');

        // Concessionaire Classification Management
        Route::get('/classifications', [
            ConcessionaireClassificationController::class,
            'index',
        ])->name('classifications.index');

        Route::get('/classifications/create', [
            ConcessionaireClassificationController::class,
            'create',
        ])->name('classifications.create');

        Route::post('/classifications', [
            ConcessionaireClassificationController::class,
            'store',
        ])->name('classifications.store');

        Route::get('/classifications/{classification}/edit', [
            ConcessionaireClassificationController::class,
            'edit',
        ])->name('classifications.edit');

        Route::put('/classifications/{classification}', [
            ConcessionaireClassificationController::class,
            'update',
        ])->name('classifications.update');

        Route::patch('/classifications/{classification}/toggle-status', [
            ConcessionaireClassificationController::class,
            'toggleStatus',
        ])->name('classifications.toggle-status');

        // Classification History
        Route::get('/classification-history', [
            ClassificationHistoryController::class,
            'index',
        ])->name('classifications.history');

    });

});

require __DIR__.'/auth.php';
