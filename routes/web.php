<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\CorrectionRequestController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StaffCorrectionController;
use App\Http\Controllers\SystemSettingController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware([
    'auth',
    'account.active',
    'password.changed',
])->group(function () {

    Route::get('/payments', [
        \App\Http\Controllers\PaymentController::class,
        'index',
    ])->name('payments.index');



    Route::get('/bills', [
        \App\Http\Controllers\BillingController::class,
        'index',
    ])->name('bills.index');



    Route::get('/remittances', [
        \App\Http\Controllers\ReconciliationController::class,
        'index',
    ])->name('remittances.index');



    Route::get('/dashboard', [
        DashboardController::class,
        'index',
    ])->middleware('verified')->name('dashboard');

    Route::get('/profile', [
        ProfileController::class,
        'edit',
    ])->name('profile.edit');

    Route::patch('/profile', [
        ProfileController::class,
        'update',
    ])->middleware('role:ADMIN')->name('profile.update');

    Route::get('/reports', [
        \App\Http\Controllers\ReportController::class,
        'index',
    ])->name('reports.index');

    Route::middleware('role:STAFF')
        ->prefix('correction-requests/mine')
        ->name('staff-corrections.')
        ->controller(StaffCorrectionController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
        });

    Route::middleware('role:ADMIN')
        ->prefix('system-settings')
        ->name('system-settings.')
        ->controller(SystemSettingController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::patch('/payment-allowance', 'update')->name('update');
        });

    Route::middleware('role:ADMIN')
        ->prefix('users')
        ->name('users.')
        ->controller(EmployeeController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{employee}/edit', 'edit')->name('edit');
            Route::patch('/{employee}', 'update')->name('update');
            Route::patch('/{employee}/role', 'updateRole')->name('role.update');
            Route::patch('/{employee}/activate', 'activate')->name('activate');
            Route::patch('/{employee}/deactivate', 'deactivate')->name('deactivate');
            Route::post('/{employee}/reset-password', 'resetPassword')->name('reset-password');
        });

    Route::middleware('role:ADMIN')
        ->prefix('activity-logs')
        ->name('activity-logs.')
        ->controller(ActivityLogController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{activityLog}', 'show')
                ->whereNumber('activityLog')
                ->name('show');
        });

    Route::middleware('role:ADMIN')
        ->prefix('correction-requests')
        ->name('correction-requests.')
        ->controller(CorrectionRequestController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');

            Route::get('/{correctionRequest}', 'show')
                ->whereNumber('correctionRequest')
                ->name('show');

            Route::patch('/{correctionRequest}/approve', 'approve')
                ->whereNumber('correctionRequest')
                ->name('approve');

            Route::patch('/{correctionRequest}/reject', 'reject')
                ->whereNumber('correctionRequest')
                ->name('reject');

            Route::patch('/{correctionRequest}/execute', 'execute')
                ->whereNumber('correctionRequest')
                ->name('execute');
        });
});

require __DIR__.'/auth.php';
