<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class BillingController extends Controller
{
    public function index(Request $request): View
    {
        $employee = $request->user();

        abort_unless(
            $employee->isAdmin()
            || $employee->isTreasurer()
            || $employee->isCollector(),
            403
        );

        $canGenerate = $employee->isAdmin()
            || $employee->isTreasurer();

        $tabs = [
            'directory' => 'Bill Directory',
        ];

        if ($canGenerate) {
            $tabs['generation'] = 'Generate Bills';
        }

        $activeTab = $request->query('tab', 'directory');

        abort_unless(
            is_string($activeTab)
            && in_array(
                $activeTab,
                ['directory', 'generation'],
                true
            ),
            404
        );

        abort_unless(
            array_key_exists($activeTab, $tabs),
            403
        );

        return view('billing.index', [
            'tabs' => $tabs,
            'activeTab' => $activeTab,
            'canGenerate' => $canGenerate,
            'isAdmin' => $employee->isAdmin(),
            'isCollector' => $employee->isCollector(),
            'dataAvailable' => false,
        ]);
    }
}
