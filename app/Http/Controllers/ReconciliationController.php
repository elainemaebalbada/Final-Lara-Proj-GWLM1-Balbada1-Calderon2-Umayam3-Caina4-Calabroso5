<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class ReconciliationController extends Controller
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

        $isCollector = $employee->isCollector();
        $isAdmin = $employee->isAdmin();

        $tabs = $isCollector
            ? [
                'preparation' => 'Preparation',
                'history' => 'History',
            ]
            : [
                'verification' => 'Verification',
                'history' => 'History',
            ];

        $activeTab = $request->query(
            'tab',
            $isCollector ? 'preparation' : 'verification'
        );

        abort_unless(
            is_string($activeTab)
            && in_array($activeTab, [
                'preparation',
                'verification',
                'history',
            ], true),
            404
        );

        abort_unless(
            array_key_exists($activeTab, $tabs),
            403
        );

        return view('reconciliation.index', [
            'tabs' => $tabs,
            'activeTab' => $activeTab,
            'isCollector' => $isCollector,
            'isAdmin' => $isAdmin,
            'dataAvailable' => false,
            'channels' => [
                'Cash',
                'E-wallet',
                'Bank Transfer',
            ],
        ]);
    }
}
