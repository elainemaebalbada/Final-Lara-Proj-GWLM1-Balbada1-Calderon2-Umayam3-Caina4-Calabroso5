<?php

use App\Http\Controllers\ConcessionaireController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ServiceConnectionController;
use Illuminate\Support\Facades\Route;


// ==========================================
// WELCOME PAGE
// ==========================================

Route::get('/', function () {
    return view('welcome');
});


// ==========================================
// AUTHENTICATED EMPLOYEE ROUTES
// ==========================================

Route::middleware([
    'auth',
    'account.active',
    'password.changed',
])->group(function () {


    // ==========================================
    // DASHBOARD
    // ==========================================

    Route::get('/dashboard', [
        DashboardController::class,
        'index',
    ])->middleware('verified')->name('dashboard');


    // ==========================================
    // EMPLOYEE PROFILE
    // ==========================================

    Route::get('/profile', [
        ProfileController::class,
        'edit',
    ])->name('profile.edit');

    Route::patch('/profile', [
        ProfileController::class,
        'update',
    ])->name('profile.update');


    // ==========================================
    // CONCESSIONAIRE MANAGEMENT
    // ==========================================

    // List Concessionaires
    Route::get('/concessionaires', [
        ConcessionaireController::class,
        'index',
    ])->name('concessionaires.index');


    // ==========================================
    // SERVICE CONNECTION MANAGEMENT
    // ==========================================

    // List Service Connections
    Route::get('/service-connections', [
        ServiceConnectionController::class,
        'index',
    ])->name('service-connections.index');


    // ==========================================
    // ADMINISTRATOR-ONLY ROUTES
    // ==========================================

    Route::middleware('role:ADMIN')->group(function () {


        // ------------------------------------------
        // CONCESSIONAIRE MANAGEMENT
        // ------------------------------------------

        // Register Concessionaire Form
        Route::get('/concessionaires/create', [
            ConcessionaireController::class,
            'create',
        ])->name('concessionaires.create');

        // Save New Concessionaire
        Route::post('/concessionaires', [
            ConcessionaireController::class,
            'store',
        ])->name('concessionaires.store');

        // Edit Concessionaire Form
        Route::get('/concessionaires/{concessionaire}/edit', [
            ConcessionaireController::class,
            'edit',
        ])->name('concessionaires.edit');

        // Update Concessionaire
        Route::put('/concessionaires/{concessionaire}', [
            ConcessionaireController::class,
            'update',
        ])->name('concessionaires.update');


        // ------------------------------------------
        // SERVICE CONNECTION MANAGEMENT
        // ------------------------------------------

        // Register Service Connection Form
        Route::get('/service-connections/create', [
            ServiceConnectionController::class,
            'create',
        ])->name('service-connections.create');

        // Save New Service Connection
        Route::post('/service-connections', [
            ServiceConnectionController::class,
            'store',
        ])->name('service-connections.store');

        // Edit Service Connection Form
        Route::get('/service-connections/{serviceConnection}/edit', [
            ServiceConnectionController::class,
            'edit',
        ])->name('service-connections.edit');

        // Update Service Connection
        Route::put('/service-connections/{serviceConnection}', [
            ServiceConnectionController::class,
            'update',
        ])->name('service-connections.update');

    });


    // ==========================================
    // VIEW DETAILS
    // ==========================================

    // View Concessionaire Details
    // Accessible to authenticated employees.
    Route::get('/concessionaires/{concessionaire}', [
        ConcessionaireController::class,
        'show',
    ])->name('concessionaires.show');


    // View Service Connection Details
    // Keep after the static /create route.
    Route::get('/service-connections/{serviceConnection}', [
        ServiceConnectionController::class,
        'show',
    ])->name('service-connections.show');

    // Change Service Connection Status
    Route::patch(
        '/service-connections/{serviceConnection}/status',
        [ServiceConnectionController::class, 'changeStatus']
    )->name('service-connections.status');
});


// ==========================================
// AUTHENTICATION ROUTES
// ==========================================

require __DIR__.'/auth.php';
