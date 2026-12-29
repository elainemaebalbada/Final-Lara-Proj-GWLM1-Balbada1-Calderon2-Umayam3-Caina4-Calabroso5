<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\CorrectionRequestController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StaffCorrectionController;
use App\Http\Controllers\SystemSettingController;
use App\Http\Controllers\ConcessionaireController;
use App\Http\Controllers\ServiceConnectionController;
use App\Http\Controllers\MeterReadingController;
use App\Http\Controllers\MeterIssueController;
use App\Http\Controllers\MeterReplacementController;
use App\Http\Controllers\ClassificationHistoryController;
use App\Http\Controllers\ConcessionaireClassificationController;
use App\Http\Controllers\WaterRateController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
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
    Route::post('/payments/preview', [\App\Http\Controllers\PaymentController::class, 'preview'])->name('payments.preview');
    Route::post('/payments/record', [\App\Http\Controllers\PaymentController::class, 'store'])->name('payments.store');
    Route::get('/payments/{payment}', [\App\Http\Controllers\PaymentController::class, 'show'])->name('payments.show');
    Route::get('/receipts/{receipt}', [\App\Http\Controllers\PaymentController::class, 'receipt'])->name('receipts.show');
    Route::post('/payments/{payment}/reversal', [\App\Http\Controllers\PaymentController::class, 'reversal'])->name('payments.reversal');
    Route::post('/payments/{payment}/refunds', [\App\Http\Controllers\PaymentController::class, 'requestRefund'])->name('payments.refunds.store');
    Route::post('/refunds/{refund}/transition', [\App\Http\Controllers\PaymentController::class, 'transitionRefund'])->name('refunds.transition');



    Route::get('/bills', [
        \App\Http\Controllers\BillingController::class,
        'index',
    ])->name('bills.index');
    Route::post('/bills/issue', [\App\Http\Controllers\BillingController::class, 'issue'])->name('bills.issue');
    Route::get('/bills/{bill}', [\App\Http\Controllers\BillingController::class, 'show'])->whereNumber('bill')->name('bills.show');
    Route::post('/bills/{bill}/corrections', [\App\Http\Controllers\BillingController::class, 'requestCorrection'])->whereNumber('bill')->name('bills.corrections.store');




    Route::get('/remittances', [
        \App\Http\Controllers\ReconciliationController::class,
        'index',
    ])->name('remittances.index');
    Route::post('/remittances/drafts', [\App\Http\Controllers\ReconciliationController::class, 'saveDraft'])->name('remittances.drafts.store');
    Route::patch('/remittances/{remittance}/draft', [\App\Http\Controllers\ReconciliationController::class, 'updateDraft'])->name('remittances.drafts.update');
    Route::delete('/remittances/{remittance}/draft', [\App\Http\Controllers\ReconciliationController::class, 'deleteDraft'])->name('remittances.drafts.destroy');
    Route::post('/remittances/preview', [\App\Http\Controllers\ReconciliationController::class, 'preview'])->name('remittances.preview');
    Route::post('/remittances/submit', [\App\Http\Controllers\ReconciliationController::class, 'submit'])->name('remittances.submit');
    Route::get('/remittances/{remittance}', [\App\Http\Controllers\ReconciliationController::class, 'show'])->name('remittances.show');
    Route::post('/remittances/{remittance}/begin-review', [\App\Http\Controllers\ReconciliationController::class, 'begin'])->name('remittances.begin');
    Route::post('/remittances/{remittance}/verify', [\App\Http\Controllers\ReconciliationController::class, 'verify'])->name('remittances.verify');
    Route::post('/discrepancies/{discrepancy}/action', [\App\Http\Controllers\ReconciliationController::class, 'discrepancy'])->name('remittances.discrepancies.action');
    Route::post('/remittances/{remittance}/void-request', [\App\Http\Controllers\ReconciliationController::class, 'requestVoid'])->name('remittances.void.request');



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
    Route::get('/operational-reports', [\App\Http\Controllers\OperationalReportController::class, 'index'])->name('operational-reports.index');
    Route::get('/operational-reports/export', [\App\Http\Controllers\OperationalReportController::class, 'export'])->name('operational-reports.export');
    Route::get('/operational-reports/print', [\App\Http\Controllers\OperationalReportController::class, 'printable'])->name('operational-reports.print');
    Route::get('/reports/export', [\App\Http\Controllers\ReportController::class, 'export'])->name('reports.export');
    Route::get('/reports/print', [\App\Http\Controllers\ReportController::class, 'printable'])->name('reports.print');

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

    // Member 2 - Water service modules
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
    ])->middleware(\App\Http\Middleware\EnsureWaterOperationsAccess::class.':read')->name('meter-readings.index');

    Route::get('/meter-readings/create', [
        MeterReadingController::class,
        'create',
    ])->middleware(\App\Http\Middleware\EnsureWaterOperationsAccess::class.':record')->name('meter-readings.create');

    Route::post('/meter-readings', [
        MeterReadingController::class,
        'store',
    ])->middleware(\App\Http\Middleware\EnsureWaterOperationsAccess::class.':record')->name('meter-readings.store');

    Route::get('/meter-readings/{meterReading}', [
        MeterReadingController::class,
        'show',
    ])->middleware(\App\Http\Middleware\EnsureWaterOperationsAccess::class.':read')->name('meter-readings.show');

    Route::patch('/meter-readings/{meterReading}/submit', [
        MeterReadingController::class,
        'submit',
    ])->middleware(\App\Http\Middleware\EnsureWaterOperationsAccess::class.':record')->name('meter-readings.submit');


    // ==========================================
    // METER ISSUE MANAGEMENT
    // ==========================================

    Route::get('/meter-issues', [
        MeterIssueController::class,
        'index',
    ])->middleware(\App\Http\Middleware\EnsureWaterOperationsAccess::class.':read')->name('meter-issues.index');

    Route::get('/meter-issues/create', [
        MeterIssueController::class,
        'create',
    ])->middleware(\App\Http\Middleware\EnsureWaterOperationsAccess::class.':record')->name('meter-issues.create');

    Route::post('/meter-issues', [
        MeterIssueController::class,
        'store',
    ])->middleware(\App\Http\Middleware\EnsureWaterOperationsAccess::class.':record')->name('meter-issues.store');

    Route::get('/meter-issues/{meterIssue}', [
        MeterIssueController::class,
        'show',
    ])->middleware(\App\Http\Middleware\EnsureWaterOperationsAccess::class.':read')->name('meter-issues.show');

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
    ])->middleware(\App\Http\Middleware\EnsureWaterOperationsAccess::class.':read')->name('meter-replacements.index');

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
      ->middleware(\App\Http\Middleware\EnsureWaterOperationsAccess::class.':read')->name('meter-replacements.show');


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

        Route::post('/concessionaires/{concessionaire}/ownership-transfer', [
            ConcessionaireController::class, 'prepareTransfer',
        ])->name('concessionaires.transfer.prepare');

        Route::patch('/concessionaires/{concessionaire}/ownership-transfer/{ownershipHistory}', [
            ConcessionaireController::class, 'completeTransfer',
        ])->name('concessionaires.transfer.complete');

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
    )->middleware('role:ADMIN')->name('service-connections.status');
});

Route::middleware([
    'auth',
    'account.active',
    'password.changed',
])->group(function () {
    Route::get('/classifications', [
        ConcessionaireClassificationController::class,
        'index',
    ])->middleware('role:ADMIN,STAFF')->name('classifications.index');

    Route::get('/water-rates', [
        WaterRateController::class,
        'index',
    ])->middleware('role:ADMIN,STAFF')->name('water-rates.index');

    Route::middleware('role:ADMIN')->group(function () {

        // Concessionaire Classification Management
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
