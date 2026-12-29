<?php

namespace App\Http\Controllers;

use App\Services\Reports\ReportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    private const TABS = [
        'collections' => 'Collections',
        'billing' => 'Billing and Efficiency',
        'aging' => 'Outstanding Aging',
        'reconciliation' => 'Reconciliation',
        'financial_activity' => 'Financial Corrections',
    ];

    private const FILTERS = [
        'collections' => ['collector_id', 'payment_method', 'classification_id', 'meter_number', 'owner', 'status'],
        'billing' => ['classification_id', 'meter_number', 'owner', 'status'],
        'aging' => ['classification_id', 'meter_number', 'owner', 'status'],
        'reconciliation' => ['collector_id', 'payment_method', 'status'],
        'financial_activity' => ['classification_id', 'meter_number', 'owner'],
    ];

    private const STATUSES = [
        'collections' => ['RECORDED', 'REVERSED'],
        'billing' => ['UNPAID', 'PARTIALLY_PAID', 'PAID'],
        'aging' => ['UNPAID', 'PARTIALLY_PAID', 'PAID'],
        'reconciliation' => ['SUBMITTED', 'UNDER_REVIEW', 'DISCREPANCY', 'RECONCILED', 'VOIDED', 'NOT_SUBMITTED'],
        'financial_activity' => [],
    ];

    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request): View
    {
        return view('reports.index', $this->data($request));
    }

    public function printable(Request $request): Response
    {
        return response()->view('reports.print', $this->data($request))
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request): Response
    {
        $context = $this->context($request);
        $csv = $this->reports->export($request->user(), $context['activeTab'], $context['parameters']);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="aquora-'.$context['activeTab'].'.csv"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function context(Request $request): array
    {
        $actor = $request->user();
        abort_unless($actor && ($actor->isAdmin() || $actor->isTreasurer() || $actor->isCollector()), 403);
        $collectorOnly = $actor->isCollector();
        $tabs = $collectorOnly ? array_intersect_key(self::TABS, array_flip(['collections', 'reconciliation'])) : self::TABS;
        $tab = $request->query('tab', 'collections');
        abort_unless(is_string($tab) && isset(self::TABS[$tab]), 404);
        abort_unless(isset($tabs[$tab]), 403);
        $fields = self::FILTERS[$tab];
        $statuses = self::STATUSES[$tab];
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'through' => ['nullable', 'date_format:Y-m-d'],
            'as_of_date' => ['nullable', 'date_format:Y-m-d'],
            'group' => ['nullable', Rule::in(['daily', 'monthly', 'annual'])],
            'filters' => ['nullable', 'array:'.implode(',', $fields)],
            'filters.collector_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/D'],
            'filters.classification_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/D'],
            'filters.payment_method' => ['nullable', Rule::in(['CASH', 'EWALLET', 'BANK_TRANSFER'])],
            'filters.meter_number' => ['nullable', 'string', 'max:150'],
            'filters.owner' => ['nullable', 'string', 'max:150'],
            'filters.status' => ['nullable', Rule::in($statuses)],
        ]);
        $filters = array_filter($validated['filters'] ?? [], fn ($v) => $v !== null && $v !== '');
        $asOf = $validated['as_of_date'] ?? null;
        $end = $asOf ?? now('Asia/Manila')->toDateString();
        $from = $validated['from'] ?? substr($end, 0, 7).'-01';
        $through = $validated['through'] ?? $end;
        if ($tab === 'aging' && (isset($validated['from']) || isset($validated['through']))) {
            throw ValidationException::withMessages(['from' => 'Outstanding aging uses only the reporting cutoff.']);
        }

        $parameters = ['filters' => $filters, 'as_of_date' => $asOf];
        if ($tab !== 'aging') {
            $parameters += ['from' => $from, 'through' => $through];
        }
        $group = $validated['group'] ?? 'daily';
        $query = ['tab' => $tab, ...$parameters, 'group' => $group];

        return ['tabs' => $tabs, 'activeTab' => $tab, 'collectorOnly' => $collectorOnly,
            'fields' => $fields, 'statuses' => $statuses, 'filters' => $filters,
            'from' => $from, 'through' => $through, 'asOf' => $asOf,
            'group' => $group, 'parameters' => $parameters, 'query' => $query];
    }

    private function data(Request $request): array
    {
        $context = $this->context($request);
        $actor = $request->user();
        ['activeTab' => $tab, 'from' => $from, 'through' => $through, 'asOf' => $asOf, 'filters' => $filters] = $context;
        $result = match ($tab) {
            'collections' => $this->reports->getCollectionSummary($actor, $from, $through, $filters, $asOf),
            'billing' => $this->reports->getFinancialSummary($actor, $from, $through, $filters, $asOf),
            'aging' => $this->reports->getOutstandingSummary($actor, $asOf, $filters),
            'reconciliation' => $this->reports->getReconciliationSummary($actor, $from, $through, $filters, $asOf),
            'financial_activity' => $this->reports->getFinancialActivity($actor, $from, $through, $filters, $asOf),
        };

        return $context + ['result' => $result];
    }
}
