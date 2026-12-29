<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\BillingAdjustment;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Refund;
use App\Services\Billing\BillBalanceService;
use App\Services\Billing\FinancialCorrectionService;
use App\Services\Billing\PaymentService;
use App\Services\Billing\RefundWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    private function authorizeRead(Request $request): void
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin() || $actor->isCollector() || $actor->isTreasurer(), 403);
    }

    private function authorizeRecord(Request $request): void
    {
        abort_unless($request->user()->isAdmin() || $request->user()->isCollector(), 403);
    }

    public function index(Request $request, BillBalanceService $balances): View
    {
        $this->authorizeRead($request);
        $employee = $request->user();
        $isAdmin = $employee->isAdmin();
        $canRecord = $isAdmin || $employee->isCollector();
        $tabs = ['history' => 'Payment History'];
        if ($canRecord) {
            $tabs['record'] = 'Record Payment';
        }
        $tabs += ['receipts' => 'Receipts', 'refunds' => 'Refunds'];
        $activeTab = $request->query('tab', 'history');
        abort_unless(is_string($activeTab) && in_array($activeTab, ['history','record','receipts','refunds'], true), 404);
        abort_unless(isset($tabs[$activeTab]), 403);
        $data = compact('tabs', 'activeTab', 'canRecord', 'isAdmin', 'employee') + ['dataAvailable' => true];
        if ($activeTab === 'record') {
            $input = $request->validate(['bill_id' => 'nullable|integer|exists:bills,id']);
            $owners = Bill::query()->where('issue_status', Bill::STATUS_ISSUED)
                ->orderByDesc('id')->get()->unique(fn ($bill) => $bill->service_connection_id.':'.$bill->ownership_version);
            $anchor = isset($input['bill_id']) ? Bill::query()->where('issue_status', Bill::STATUS_ISSUED)->findOrFail($input['bill_id']) : null;
            $outstanding = $anchor ? $balances->getOutstandingBills($anchor->service_connection_id, $anchor->ownership_version) : [];
            return view('payments.index', $data + compact('owners', 'anchor', 'outstanding'));
        }
        $filters = $request->validate(['search' => 'nullable|string|max:150', 'status' => 'nullable|string|max:30']);
        $model = match ($activeTab) {'history' => Payment::class, 'receipts' => Receipt::class, 'refunds' => Refund::class};
        $query = $model::query();
        if ($activeTab !== 'history') {
            $query->with('payment');
        }
        if (! empty($filters['search'])) {
            $query->where('number', 'like', '%'.$filters['search'].'%');
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        $rows = $query->latest('id')->paginate(25)->withQueryString();
        return view('payments.index', $data + compact('rows', 'filters'));
    }

    private function paymentInput(Request $request): array
    {
        return $request->validate([
            'bill_id' => 'required|integer|exists:bills,id',
            'amount' => 'required|string|max:15',
            'method' => 'required|in:CASH,EWALLET,BANK_TRANSFER',
            'cash_tender' => 'nullable|string|max:15',
            'payment_provider' => 'nullable|string|max:100',
            'external_reference' => 'nullable|string|max:150',
            'remarks' => 'nullable|string|max:5000',
            'override_reason' => 'nullable|string|max:1000',
            'bill_ids' => 'sometimes|array|min:1',
            'bill_ids.*' => 'integer|distinct',
        ]);
    }

    private function serviceData(array $input): array
    {
        $data = array_intersect_key($input, array_flip(['amount','method','cash_tender','payment_provider','external_reference','remarks','bill_ids']));
        if (isset($data['bill_ids'])) {
            $data['bill_ids'] = array_map('intval', $data['bill_ids']);
        }
        return $data;
    }

    public function preview(Request $request, PaymentService $service): View
    {
        $this->authorizeRecord($request);
        $input = $this->paymentInput($request);
        $anchor = Bill::query()->where('issue_status', Bill::STATUS_ISSUED)->findOrFail($input['bill_id']);
        $plan = $service->preview($request->user(), $anchor->service_connection_id, $anchor->ownership_version, $this->serviceData($input), $input['override_reason'] ?? null);
        return view('payments.confirm', compact('input', 'plan'));
    }

    public function store(Request $request, PaymentService $service): RedirectResponse
    {
        $this->authorizeRecord($request);
        $input = $this->paymentInput($request);
        $fingerprint = $request->validate(['fingerprint' => 'required|string|size:64'])['fingerprint'];
        $anchor = Bill::query()->where('issue_status', Bill::STATUS_ISSUED)->findOrFail($input['bill_id']);
        try {
            $payment = $service->record($request->user(), $anchor->service_connection_id, $anchor->ownership_version, $this->serviceData($input), $fingerprint, $input['override_reason'] ?? null, $request->ip());
        } catch (ValidationException $exception) {
            return redirect()->route('payments.index', ['tab'=>'record','bill_id'=>$anchor->id])
                ->withErrors($exception->errors())->withInput($input);
        }
        return redirect()->route('payments.show', $payment)->with('success', 'Payment recorded and receipt issued.');
    }

    public function show(Request $request, Payment $payment): View
    {
        $this->authorizeRead($request);
        $payment->load(['allocations.bill','receipts','refunds','receiver']);
        $credits = BillingAdjustment::query()->whereIn('bill_id', $payment->allocations->pluck('bill_id'))
            ->where('type', BillingAdjustment::TYPE_CREDIT)->orderBy('id')->get();
        return view('payments.show', compact('payment', 'credits'));
    }

    public function receipt(Request $request, Receipt $receipt): View
    {
        $this->authorizeRead($request);
        $document = $receipt->snapshot;
        $document['status'] = $receipt->status;
        $document['issued_at'] = $receipt->issued_at->setTimezone('Asia/Manila')->format('M d, Y · g:i A');
        $document['method_label'] = match ($document['method']) {'CASH'=>'Cash','EWALLET'=>'E-wallet','BANK_TRANSFER'=>'Bank Transfer', default=>$document['method']};
        $document['provider'] = $document['payment_provider'] ?? null;
        foreach (['amount','cash_tender','cash_change'] as $key) {
            $document[$key] = isset($document[$key]) ? '₱'.$document[$key] : '—';
        }
        $document['allocations'] = array_map(fn ($a) => [...$a, 'period' => $a['billing_period'], 'amount' => '₱'.$a['amount']], $document['allocations']);
        return view('payments.receipt', compact('receipt', 'document'));
    }

    public function reversal(Request $request, Payment $payment, FinancialCorrectionService $service): RedirectResponse
    {
        abort_unless($request->user()->isCollector() || $request->user()->isTreasurer(), 403);
        $input = $request->validate(['reason' => 'required|string|min:5|max:1000']);
        $service->requestReversal($request->user(), $payment->id, $input['reason'], $request->ip());
        return back()->with('success', 'Reversal submitted for independent approval.');
    }

    public function requestRefund(Request $request, Payment $payment, RefundWorkflowService $service): RedirectResponse
    {
        abort_unless($request->user()->isCollector(), 403);
        $input = $request->validate(['adjustment_id' => 'required|integer|exists:billing_adjustments,id','amount' => 'required|string|max:15','reason' => 'required|string|min:5|max:1000']);
        $service->request($request->user(), $payment->id, (int) $input['adjustment_id'], $input['amount'], $input['reason'], $request->ip());
        return back()->with('success', 'Refund requested.');
    }

    public function transitionRefund(Request $request, Refund $refund, RefundWorkflowService $service): RedirectResponse
    {
        $input = $request->validate(['action' => 'required|in:approve,reject,cancel,disburse','reason' => 'required_if:action,reject,cancel|nullable|string|min:5|max:1000','method' => 'required_if:action,disburse|nullable|in:CASH,EWALLET,BANK_TRANSFER','external_reference' => 'nullable|string|max:150']);
        $actor = $request->user();
        abort_unless($input['action'] === 'disburse' ? $actor->isTreasurer() : $actor->isAdmin(), 403);
        match ($input['action']) {
            'approve' => $service->approve($actor, $refund->id, $request->ip()),
            'reject' => $service->reject($actor, $refund->id, $input['reason'], $request->ip()),
            'cancel' => $service->cancel($actor, $refund->id, $input['reason'], $request->ip()),
            'disburse' => $service->disburse($actor, $refund->id, $input['method'], $input['external_reference'] ?? null, $request->ip()),
        };
        return back()->with('success', 'Refund workflow updated.');
    }
}
