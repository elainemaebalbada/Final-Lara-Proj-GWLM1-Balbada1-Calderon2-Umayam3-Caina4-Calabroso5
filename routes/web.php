<?php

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

    // Concessionaire Registration
    Route::middleware('role:ADMIN')->group(function () {

        Route::get('/concessionaires/create', [
            ConcessionaireController::class,
            'create',
        ])->name('concessionaires.create');

        Route::post('/concessionaires', [
            ConcessionaireController::class,
            'store',
        ])->name('concessionaires.store');

    });

});

require __DIR__.'/auth.php';
