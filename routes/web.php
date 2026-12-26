<?php

use App\Http\Controllers\ClassificationHistoryController;
use App\Http\Controllers\ConcessionaireClassificationController;
use App\Http\Controllers\ConcessionaireController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\WaterRateController;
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

        // Module 6: Water Tariff Management
        Route::get('/water-rates', [
            WaterRateController::class,
            'index',
        ])->name('water-rates.index');

        Route::get('/water-rates/create', [
            WaterRateController::class,
            'create',
        ])->name('water-rates.create');

        Route::post('/water-rates', [
            WaterRateController::class,
            'store',
        ])->name('water-rates.store');

        Route::get('/water-rates/{waterRate}/edit', [
            WaterRateController::class,
            'edit',
        ])->name('water-rates.edit');

        Route::put('/water-rates/{waterRate}', [
            WaterRateController::class,
            'update',
        ])->name('water-rates.update');

        // Tariff Activation and Scheduling
        Route::post('/water-rates/{waterRate}/activate', [
            WaterRateController::class,
            'activate',
        ])->name('water-rates.activate');

        Route::delete('/water-rates/{waterRate}', [
            WaterRateController::class,
            'destroy',
        ])->name('water-rates.destroy');
    });
});

require __DIR__.'/auth.php';
