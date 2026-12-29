<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\ServiceConnection;
use App\Services\Billing\BillBalanceService;
use App\Services\Billing\BillingService;
use App\Services\Billing\FinancialCorrectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class BillingController extends Controller
{
    public function index(Request $request, BillingService $billing, BillBalanceService $balances): View
    {
        $actor = $request->user();
        $this->authorizeView($request);
        $canGenerate = $actor->isAdmin() || $actor->isTreasurer();
        $tabs = ['directory' => 'Bill Directory'];
        if ($canGenerate) {
            $tabs['generation'] = 'Generate Bills';
        }
        $activeTab = $request->query('tab', 'directory');
        abort_unless(is_string($activeTab) && in_array($activeTab, ['directory', 'generation'], true), 404);
        abort_unless(isset($tabs[$activeTab]), 403);

        $data = compact('tabs', 'activeTab', 'canGenerate') + [
            'isAdmin' => $actor->isAdmin(), 'isCollector' => $actor->isCollector(), 'dataAvailable' => true,
        ];

        if ($activeTab === 'generation') {
            $filters = $request->validate([
                'generation_period' => ['nullable', 'date_format:Y-m'],
                'service_connection_id' => ['nullable', 'integer', 'exists:service_connections,id'],
            ]);
            $period = $filters['generation_period'] ?? now('Asia/Manila')->format('Y-m');
            $connectionId = isset($filters['service_connection_id']) ? (int) $filters['service_connection_id'] : null;
            $preview = isset($filters['generation_period']) ? $billing->preview($actor, $period.'-01', $connectionId) : null;
            return view('billing.index', $data + compact('period', 'connectionId', 'preview') + [
                'connections' => ServiceConnection::query()->orderBy('connection_number')->get(['id', 'connection_number']),
            ]);
        }

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'billing_period' => ['nullable', 'date_format:Y-m'],
            'issue_status' => ['nullable', 'in:DRAFT,ISSUED,CANCELLED'],
            'settlement' => ['nullable', 'in:UNPAID,PARTIALLY_PAID,PAID'],
            'bill_type' => ['nullable', 'in:REGULAR,CATCH_UP,FINAL,OWNERSHIP_SEGMENT'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = Bill::query()->orderByDesc('billing_period')->orderByDesc('id');
        if (!empty($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $query->where(fn ($q) => $q->where('number', 'like', $term)
                ->orWhere('meter_number', 'like', $term)->orWhere('owner_snapshot->full_name', 'like', $term));
        }
        if (!empty($filters['billing_period'])) {
            $query->whereDate('billing_period', $filters['billing_period'].'-01');
        }
        foreach (['issue_status', 'bill_type'] as $field) {
            if (!empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        // Settlement is derived from posted financial records, never a stale stored status.
        $rows = collect();
        $outstanding = '0.00';
        $issued = $overdue = 0;
        foreach ($query->cursor() as $bill) {
            $balance = $balances->calculate($bill);
            if (!empty($filters['settlement']) && (!$balance['effective'] || $balance['settlement_status'] !== $filters['settlement'])) {
                continue;
            }
            $rows->push(compact('bill', 'balance'));
            $issued += $balance['effective'] ? 1 : 0;
            $overdue += $balance['is_overdue'] ? 1 : 0;
            if ($balance['effective']) {
                $outstanding = bcadd($outstanding, $balance['outstanding_balance'], 2);
            }
        }
        $page = (int) ($filters['page'] ?? 1);
        $bills = new LengthAwarePaginator($rows->forPage($page, 25)->values(), $rows->count(), 25, $page,
            ['path' => $request->url(), 'query' => $request->except('page')]);
        return view('billing.index', $data + compact('filters', 'bills', 'outstanding', 'issued', 'overdue'));
    }

    public function issue(Request $request, BillingService $billing): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->isTreasurer() || $actor->isAdmin(), 403);
        $input = $request->validate([
            'generation_period' => ['required', 'date_format:Y-m'],
            'service_connection_id' => ['nullable', 'integer', 'exists:service_connections,id'],
            'selections' => ['required', 'array', 'min:1', 'max:100'],
            'selections.*' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'override_reason' => [$actor->isAdmin() ? 'required' : 'nullable', 'string', 'min:5', 'max:1000'],
        ]);
        foreach (array_keys($input['selections']) as $id) {
            if (!ctype_digit((string) $id) || (int) $id < 1) {
                throw ValidationException::withMessages(['selections' => 'Invalid reading selection.']);
            }
        }

        $issued = [];
        $failed = [];
        foreach ($input['selections'] as $id => $fingerprint) {
            try {
                $issued[] = $billing->generate($actor, (int) $id, $fingerprint, $input['override_reason'] ?? null, $request->ip())->number;
            } catch (ValidationException $exception) {
                $failed[] = 'Reading #'.$id.': '.$exception->validator->errors()->first();
            } catch (ModelNotFoundException) {
                $failed[] = 'Reading #'.$id.': the selected record is no longer available.';
            }
        }
        $response = redirect()->route('bills.index', ['tab' => 'generation',
            'generation_period' => $input['generation_period'], 'service_connection_id' => $input['service_connection_id'] ?? null]);
        if ($issued !== []) {
            $response->with('success', count($issued).' bill(s) issued: '.implode(', ', $issued));
        }
        if ($failed !== []) {
            $response->withErrors(['generation' => $failed]);
        }
        return $response;
    }

    public function show(Request $request, Bill $bill, BillBalanceService $balances): View
    {
        $this->authorizeView($request);
        return view('billing.show', ['bill' => $bill, 'snapshot' => $bill->presentation_snapshot,
            'balance' => $balances->calculate($bill)]);
    }

    public function requestCorrection(Request $request, Bill $bill, FinancialCorrectionService $corrections): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->isTreasurer() || $actor->isCollector(), 403);
        $data = $request->validate([
            'action' => ['required', 'in:adjust,cancel'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'corrected_payable' => ['required_if:action,adjust', 'nullable', 'string', 'regex:/\A\d{1,12}(?:\.\d{1,2})?\z/'],
        ]);
        if ($data['action'] === 'adjust') {
            $corrections->requestAdjustment($actor, $bill->id, $data['corrected_payable'], $data['reason'], $request->ip());
        } else {
            $corrections->requestCancellation($actor, $bill->id, $data['reason'], $request->ip());
        }
        return redirect()->route('bills.show', $bill)->with('success', 'Correction request submitted for administrator review.');
    }

    private function authorizeView(Request $request): void
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin() || $actor->isTreasurer() || $actor->isCollector(), 403);
    }
}
