<?php

use App\Http\Controllers\ConcessionaireController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ServiceConnectionController;
use App\Http\Controllers\MeterReadingController;
use App\Http\Controllers\MeterIssueController;
use App\Http\Controllers\MeterReplacementController;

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

    Route::get('/concessionaires', [
        ConcessionaireController::class,
        'index',
    ])->name('concessionaires.index');


    // ==========================================
    // SERVICE CONNECTION MANAGEMENT
    // ==========================================

    Route::get('/service-connections', [
        ServiceConnectionController::class,
        'index',
    ])->name('service-connections.index');


    // ==========================================
    // METER READING MANAGEMENT
    // ==========================================

    Route::get('/meter-readings', [
        MeterReadingController::class,
        'index',
    ])->name('meter-readings.index');

    Route::get('/meter-readings/create', [
        MeterReadingController::class,
        'create',
    ])->name('meter-readings.create');

    Route::post('/meter-readings', [
        MeterReadingController::class,
        'store',
    ])->name('meter-readings.store');

    Route::get('/meter-readings/{meterReading}', [
        MeterReadingController::class,
        'show',
    ])->name('meter-readings.show');

    Route::patch('/meter-readings/{meterReading}/submit', [
        MeterReadingController::class,
        'submit',
    ])->name('meter-readings.submit');


    // ==========================================
    // METER ISSUE MANAGEMENT
    // ==========================================

    Route::get('/meter-issues', [
        MeterIssueController::class,
        'index',
    ])->name('meter-issues.index');

    Route::get('/meter-issues/create', [
        MeterIssueController::class,
        'create',
    ])->name('meter-issues.create');

    Route::post('/meter-issues', [
        MeterIssueController::class,
        'store',
    ])->name('meter-issues.store');

    Route::get('/meter-issues/{meterIssue}', [
        MeterIssueController::class,
        'show',
    ])->name('meter-issues.show');

    // Administrator-only issue status management.
    Route::patch('/meter-issues/{meterIssue}/status', [
        MeterIssueController::class,
        'changeStatus',
    ])->middleware('role:ADMIN')
      ->name('meter-issues.status');


    // ==========================================
    // METER REPLACEMENT MANAGEMENT
    // ==========================================

    // List replacement history.
    Route::get('/meter-replacements', [
        MeterReplacementController::class,
        'index',
    ])->name('meter-replacements.index');

    // Register replacement form.
    Route::get('/meter-replacements/create', [
        MeterReplacementController::class,
        'create',
    ])->middleware('role:ADMIN')
      ->name('meter-replacements.create');

    // Save replacement.
    Route::post('/meter-replacements', [
        MeterReplacementController::class,
        'store',
    ])->middleware('role:ADMIN')
      ->name('meter-replacements.store');

    // View replacement details.
    Route::get('/meter-replacements/{meterReplacement}', [
        MeterReplacementController::class,
        'show',
    ])->whereNumber('meterReplacement')
      ->name('meter-replacements.show');


    // ==========================================
    // ADMINISTRATOR-ONLY ROUTES
    // ==========================================

    Route::middleware('role:ADMIN')->group(function () {


        // ------------------------------------------
        // CONCESSIONAIRE MANAGEMENT
        // ------------------------------------------

        Route::get('/concessionaires/create', [
            ConcessionaireController::class,
            'create',
        ])->name('concessionaires.create');

        Route::post('/concessionaires', [
            ConcessionaireController::class,
            'store',
        ])->name('concessionaires.store');

        Route::get('/concessionaires/{concessionaire}/edit', [
            ConcessionaireController::class,
            'edit',
        ])->name('concessionaires.edit');

        Route::put('/concessionaires/{concessionaire}', [
            ConcessionaireController::class,
            'update',
        ])->name('concessionaires.update');


        // ------------------------------------------
        // SERVICE CONNECTION MANAGEMENT
        // ------------------------------------------

        Route::get('/service-connections/create', [
            ServiceConnectionController::class,
            'create',
        ])->name('service-connections.create');

        Route::post('/service-connections', [
            ServiceConnectionController::class,
            'store',
        ])->name('service-connections.store');

        Route::get('/service-connections/{serviceConnection}/edit', [
            ServiceConnectionController::class,
            'edit',
        ])->name('service-connections.edit');

        Route::put('/service-connections/{serviceConnection}', [
            ServiceConnectionController::class,
            'update',
        ])->name('service-connections.update');


        // ------------------------------------------
        // METER READING ADMINISTRATOR OPERATIONS
        // ------------------------------------------

        Route::patch('/meter-readings/{meterReading}/clear-flag', [
            MeterReadingController::class,
            'clearFlag',
        ])->name('meter-readings.clear-flag');

        Route::patch('/meter-readings/{meterReading}/complete-reconnection', [
            MeterReadingController::class,
            'completeReconnection',
        ])->name('meter-readings.complete-reconnection');

    });


    // ==========================================
    // VIEW DETAILS
    // ==========================================

    Route::get('/concessionaires/{concessionaire}', [
        ConcessionaireController::class,
        'show',
    ])->name('concessionaires.show');

    Route::get('/service-connections/{serviceConnection}', [
        ServiceConnectionController::class,
        'show',
    ])->name('service-connections.show');


    // ==========================================
    // SERVICE CONNECTION STATUS
    // ==========================================

    Route::patch(
        '/service-connections/{serviceConnection}/status',
        [ServiceConnectionController::class, 'changeStatus']
    )->name('service-connections.status');

});


// ==========================================
// AUTHENTICATION ROUTES
// ==========================================

require __DIR__.'/auth.php';
