<?php

namespace App\Http\Controllers;

use App\Enums\ConnectionStatus;
use App\Enums\MeterIssueStatus;
use App\Enums\ReadingStatus;
use App\Enums\StaffDesignation;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\MeterIssue;
use App\Models\MeterReading;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Services\Reports\ReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request): View
    {
        $employee = $request->user();
        $today = now('Asia/Manila')->toDateString();
        $month = substr($today, 0, 7).'-01';
        $employeeDistribution = null;
        $operationalChart = null;
        $recentReadings = collect();

        if ($employee->isAdmin()) {
            $billing = $this->reports->getFinancialSummary($employee, $month, $today);
            $collections = $this->reports->getCollectionSummary($employee, $month, $today);
            $employeeDistribution = [
                'labels' => ['Administrators', 'Collectors', 'Treasurers', 'Meter Readers'],
                'values' => [
                    User::where('role', UserRole::ADMIN->value)->where('status', UserStatus::ACTIVE->value)->count(),
                    $this->countStaff(StaffDesignation::COLLECTOR),
                    $this->countStaff(StaffDesignation::TREASURER),
                    $this->countStaff(StaffDesignation::METER_READER),
                ],
            ];
            $statistics = [
                $this->stat('Active Employees', array_sum($employeeDistribution['values']), 'Active employee accounts'),
                $this->stat('Water Connections', ServiceConnection::where('status', ConnectionStatus::ACTIVE->value)->count(), 'Active service connections'),
                $this->stat('Monthly Billing', $this->money($billing['totals']['adjusted_payable']), 'Net billed for the current billing month'),
                $this->stat('Collections', $this->money($collections['totals']['net']), 'Net collections this month at the current cutoff'),
            ];
        } elseif ($employee->isCollector()) {
            $collections = $this->reports->getCollectionSummary($employee, $today, $today);
            $monthly = $this->reports->getCollectionSummary($employee, $month, $today);
            $pending = $this->reports->getReconciliationSummary($employee, $month, $today, ['status'=>'NOT_SUBMITTED']);
            $statistics = [
                $this->stat('Monthly Collections', $this->money($monthly['totals']['net']), 'My net collections this month'),
                $this->stat('Payments Recorded', count($collections['valid_payments']), 'My valid payments received today'),
                $this->stat('Daily Collections', $this->money($collections['totals']['net']), 'My net collections today'),
                $this->stat('Pending Remittance', $this->money($pending['totals']['pending_reconciliation']), 'My unsubmitted valid collections this month'),
            ];
            $operationalChart = $this->chart('My Collection Channels', 'Gross valid collections this month', ['Cash','E-wallet','Bank transfer'], array_values($monthly['gross_by_method']), 'PHP');
        } elseif ($employee->isTreasurer()) {
            $billing = $this->reports->getFinancialSummary($employee, $month, $today);
            $aging = $this->reports->getOutstandingSummary($employee);
            $reconciliation = $this->reports->getReconciliationSummary($employee, $month, $today);
            $open = collect($reconciliation['discrepancies'])->filter(fn ($issue) =>
                in_array($issue['status'], ['OPEN','UNDER_REVIEW'], true)
                && $issue['remittance_status'] !== 'VOIDED'
            )->count();
            $statistics = [
                $this->stat('Monthly Billing', $this->money($billing['totals']['adjusted_payable']), 'Net billed for the current billing month'),
                $this->stat('Outstanding Balances', $this->money($aging['total_outstanding']), 'All effective unpaid balances at the current cutoff'),
                $this->stat('Pending Reconciliation', $this->money($reconciliation['totals']['pending_reconciliation']), 'Valid collections not reconciled this month'),
                $this->stat('Discrepancies', $open, 'Open or under-review discrepancies on current-month remittances'),
            ];
            $operationalChart = $this->chart('Outstanding Balance Aging', 'Original due dates at the current cutoff', array_keys($aging['buckets']), array_column($aging['buckets'],'amount'), 'PHP');
        } elseif ($employee->isMeterReader()) {
            $readings = MeterReading::query()->where('recorded_by', $employee->id)
                ->whereDate('reading_date', '>=', $month)->whereDate('reading_date', '<=', $today);
            $counts = [];
            foreach (ReadingStatus::values() as $status) {
                $counts[$status] = (clone $readings)->where('status', $status)->count();
            }
            $issues = MeterIssue::query()->where('reported_by', $employee->id)
                ->whereIn('status', [MeterIssueStatus::REPORTED->value, MeterIssueStatus::UNDER_INSPECTION->value])->count();
            $statistics = [
                $this->stat('Reading Workload', array_sum($counts), 'My recorded reading entries this month, not assigned work'),
                $this->stat('Submitted Readings', $counts['SUBMITTED'] + $counts['BILLED'], 'My submitted or billed entries this month'),
                $this->stat('Pending Readings', $counts['DRAFT'] + $counts['FLAGGED'], 'My draft or flagged entries this month'),
                $this->stat('Meter Issues', $issues, 'My reported issues not yet resolved or cancelled'),
            ];
            $recentReadings = (clone $readings)
                ->with('concessionaire')
                ->orderByDesc('reading_date')
                ->orderByDesc('id')
                ->limit(5)
                ->get();
        } else {
            abort(403);
        }

        return view('dashboard', compact('employee', 'statistics', 'employeeDistribution', 'operationalChart', 'recentReadings'));
    }

    private function stat(string $label, int|string $value, string $description): array
    {
        return compact('label', 'value', 'description');
    }

    private function money(string $amount): string
    {
        // Preserve exact decimal text; chart conversion happens only during presentation.
        return '₱'.$amount;
    }

    private function chart(string $title, string $description, array $labels, array $values, string $unit): array
    {
        return compact('title','description','labels','values','unit');
    }

    private function countStaff(StaffDesignation $designation): int
    {
        return User::where('role', UserRole::STAFF->value)
            ->where('designation', $designation->value)->where('status', UserStatus::ACTIVE->value)->count();
    }
}
