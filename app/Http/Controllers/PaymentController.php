<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        $employee = $request->user();

        abort_unless(
            $employee->isAdmin()
            || $employee->isCollector()
            || $employee->isTreasurer(),
            403
        );

        $isAdmin = $employee->isAdmin();
        $isCollector = $employee->isCollector();

        $canRecord = $isAdmin || $isCollector;

        $tabs = [
            'history' => 'Payment History',
        ];

        if ($canRecord) {
            $tabs['record'] = 'Record Payment';
        }

        $tabs['receipts'] = 'Receipts';

        $activeTab = $request->query('tab', 'history');

        abort_unless(
            is_string($activeTab)
            && in_array($activeTab, [
                'history',
                'record',
                'receipts',
            ], true),
            404
        );

        abort_unless(
            array_key_exists($activeTab, $tabs),
            403
        );

        return view('payments.index', [
            'tabs' => $tabs,
            'activeTab' => $activeTab,
            'canRecord' => $canRecord,
            'isAdmin' => $isAdmin,
            'isCollector' => $isCollector,
            'dataAvailable' => false,
        ]);
    }
}
