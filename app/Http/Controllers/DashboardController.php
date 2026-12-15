<?php

namespace App\Http\Controllers;

use App\Enums\StaffDesignation;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $employee = $request->user();

        $statistics = match (true) {
            $employee->isAdmin() => [
                [
                    'label' => 'Active Employees',
                    'value' => User::where(
                        'status',
                        UserStatus::ACTIVE->value
                    )->count(),
                    'description' => 'Active employee accounts',
                ],
                [
                    'label' => 'Water Connections',
                    'value' => null,
                    'description' => 'Connection module pending',
                ],
                [
                    'label' => 'Monthly Billing',
                    'value' => null,
                    'description' => 'Billing module pending',
                ],
                [
                    'label' => 'Collections',
                    'value' => null,
                    'description' => 'Payment module pending',
                ],
            ],

            $employee->isCollector() => [
                $this->pending('Outstanding Bills'),
                $this->pending('Payments Recorded'),
                $this->pending('Daily Collections'),
                $this->pending('Pending Remittance'),
            ],

            $employee->isTreasurer() => [
                $this->pending('Monthly Billing'),
                $this->pending('Outstanding Balances'),
                $this->pending('Pending Reconciliation'),
                $this->pending('Discrepancies'),
            ],

            $employee->isMeterReader() => [
                $this->pending('Reading Workload'),
                $this->pending('Submitted Readings'),
                $this->pending('Pending Readings'),
                $this->pending('Meter Issues'),
            ],

            default => abort(403),
        };

        $employeeDistribution = null;

        if ($employee->isAdmin()) {
            $employeeDistribution = [
                'labels' => [
                    'Administrators',
                    'Collectors',
                    'Treasurers',
                    'Meter Readers',
                ],
                'values' => [
                    User::where('role', UserRole::ADMIN->value)
                        ->where('status', UserStatus::ACTIVE->value)
                        ->count(),

                    $this->countStaff(StaffDesignation::COLLECTOR),
                    $this->countStaff(StaffDesignation::TREASURER),
                    $this->countStaff(StaffDesignation::METER_READER),
                ],
            ];
        }

        return view('dashboard', compact(
            'employee',
            'statistics',
            'employeeDistribution'
        ));
    }

    private function pending(string $label): array
    {
        return [
            'label' => $label,
            'value' => null,
            'description' => 'Awaiting module integration',
        ];
    }

    private function countStaff(
        StaffDesignation $designation
    ): int {
        return User::where('role', UserRole::STAFF->value)
            ->where('designation', $designation->value)
            ->where('status', UserStatus::ACTIVE->value)
            ->count();
    }
}
