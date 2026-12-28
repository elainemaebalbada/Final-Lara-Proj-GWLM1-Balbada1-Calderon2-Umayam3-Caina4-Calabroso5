<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    private const REPORTS = [
        'collections' => [
            'label' => 'Collections',
            'metrics' => [
                'Gross Collections',
                'Completed Refunds',
                'Net Collections',
            ],
            'tables' => [
                'Collection Summary by Period' => [
                    'Period', 'Gross Collections', 'Refunds', 'Net Collections',
                ],
                'Collection Activity' => [
                    'Date', 'Collector', 'Payment Channel',
                    'Gross Amount', 'Refund Amount', 'Status',
                ],
            ],
        ],
        'billing' => [
            'label' => 'Billing and Efficiency',
            'metrics' => [
                'Net Billed',
                'Applied Payments',
                'Collection Efficiency',
            ],
            'tables' => [
                'Billing Summary' => [
                    'Measure', 'Amount',
                ],
                'Billing Records' => [
                    'Meter Number', 'Original Amount', 'Debit',
                    'Credit', 'Net Billed', 'Settlement',
                ],
            ],
        ],
        'aging' => [
            'label' => 'Outstanding Aging',
            'metrics' => [
                'Outstanding Balance',
                'Overdue Balance',
                'Outstanding Bills',
            ],
            'tables' => [
                'Outstanding Balance Aging' => [
                    'Aging Period', 'Number of Bills', 'Outstanding Balance',
                ],
                'Outstanding Bills' => [
                    'Meter Number', 'Due Date',
                    'Days Overdue', 'Outstanding Balance',
                ],
            ],
        ],
        'reconciliation' => [
            'label' => 'Reconciliation',
            'metrics' => [
                'Gross Collections',
                'Reconciled Collections',
                'Pending Reconciliation',
            ],
            'tables' => [
                'Reconciliation Records' => [
                    'Date', 'Collector', 'Payment Channel',
                    'Expected Amount', 'Verified Amount', 'Status',
                ],
            ],
        ],
    ];

    public function index(Request $request): View
    {
        $employee = $request->user();

        abort_unless(
            $employee && (
                $employee->isAdmin()
                || $employee->isTreasurer()
                || $employee->isCollector()
            ),
            403
        );

        $collectorOnly = $employee->isCollector();

        $allowedTabs = $collectorOnly
            ? ['collections', 'reconciliation']
            : array_keys(self::REPORTS);

        $activeTab = $request->query('tab', 'collections');

        abort_unless(
            is_string($activeTab)
            && array_key_exists($activeTab, self::REPORTS),
            404
        );

        abort_unless(
            in_array($activeTab, $allowedTabs, true),
            403
        );

        $tabs = array_intersect_key(
            self::REPORTS,
            array_flip($allowedTabs)
        );

        return view('reports.index', [
            'tabs' => $tabs,
            'activeTab' => $activeTab,
            'report' => self::REPORTS[$activeTab],
            'collectorOnly' => $collectorOnly,
            'dataAvailable' => false,
        ]);
    }
}
