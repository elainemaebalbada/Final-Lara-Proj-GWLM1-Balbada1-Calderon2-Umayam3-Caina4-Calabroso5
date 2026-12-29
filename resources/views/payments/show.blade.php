<x-app-layout>
@include('payments.presentation')
<div class="aq-payment-page aq-payment-detail space-y-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><h1 class="aq-page-title">{{ $payment->number }}</h1><x-detail-back :href="route('payments.index')">Back to History</x-detail-back></div>
    @if ($errors->any())<div role="alert" class="bg-red-50 text-red-800 p-3 rounded">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <section class="aq-card overflow-hidden">
        <h2 class="aq-payment-heading">Payment Details</h2>
        <div class="p-4 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-aquora-200 bg-aquora-50 px-4 py-3">
                <div><p class="text-xs text-aquora-800">Payment Amount</p><p class="text-xl font-bold tabular-nums text-aquora-900">₱{{ $payment->amount }}</p></div>
                <x-status-badge :status="$payment->status" />
            </div>
            <dl class="grid gap-x-4 gap-y-3 sm:grid-cols-2">
                <div><dt class="text-slate-500">Concessionaire</dt><dd class="font-semibold break-words">{{ $payment->payer_snapshot['full_name'] }}</dd></div>
                <div><dt class="text-slate-500">Meter / Ownership</dt><dd>{{ $payment->meter_number }} · Ownership {{ $payment->ownership_version }}</dd></div>
                <div><dt class="text-slate-500">Payment Method</dt><dd>{{ match ($payment->method) {'CASH'=>'Cash','EWALLET'=>'E-wallet','BANK_TRANSFER'=>'Bank Transfer',default=>$payment->method} }}</dd></div>
                <div><dt class="text-slate-500">Received At (Manila)</dt><dd>{{ $payment->received_at->setTimezone('Asia/Manila')->format('M d, Y g:i A') }}</dd></div>
                <div><dt class="text-slate-500">Received By</dt><dd>{{ $payment->receiver?->full_name }}</dd></div>
                @if ($payment->external_reference)
                    <div><dt class="text-slate-500">Provider / Transaction Reference</dt><dd class="break-words">{{ $payment->payment_provider }} · {{ $payment->external_reference }}</dd></div>
                @endif
                <div class="sm:col-span-2"><dt class="text-slate-500">Remarks</dt><dd class="break-words whitespace-pre-wrap">{{ $payment->remarks }}</dd></div>
            </dl>
        </div>
    </section>
    <section class="aq-card overflow-hidden"><h2 class="aq-payment-heading">Allocation History</h2><div class="overflow-x-auto"><table class="aq-table aq-payment-table"><thead><tr><th>Bill</th><th>Amount</th></tr></thead><tbody>@foreach ($payment->allocations as $allocation)<tr><td><a class="aq-payment-link no-underline" href="{{ route('bills.show',$allocation->bill_id) }}">{{ $allocation->bill->number }}</a></td><td>₱{{ $allocation->amount }}</td></tr>@endforeach</tbody></table></div></section>
    <section class="aq-card overflow-hidden">
        <h2 class="aq-payment-heading">Receipts</h2>
        <div class="divide-y divide-slate-100 px-4">
            @foreach ($payment->receipts as $receipt)
                <div class="flex flex-wrap items-center justify-between gap-2 py-3"><a class="aq-payment-link no-underline" href="{{ route('receipts.show',$receipt) }}">{{ $receipt->number }}</a><x-status-badge :status="$receipt->status" /></div>
            @endforeach
        </div>
    </section>
    @if ($payment->status === 'RECORDED' && (auth()->user()->isCollector() || auth()->user()->isTreasurer()))
        <section class="aq-card overflow-hidden"><h2 class="aq-payment-heading">Request Reversal</h2><form class="aq-payment-form p-4" method="POST" action="{{ route('payments.reversal',$payment) }}">@csrf<label class="aq-label" for="reversal_reason">Reason</label><textarea id="reversal_reason" name="reason" class="aq-input mb-3" required minlength="5" maxlength="1000"></textarea><button class="aq-button-secondary">Submit Reversal Request</button></form></section>
    @endif
    @if ($payment->status === 'RECORDED' && auth()->user()->isCollector() && $credits->isNotEmpty())
        <section class="aq-card overflow-hidden"><h2 class="aq-payment-heading">Request Refund</h2><div class="p-4 space-y-3"><p class="text-xs">Refund entitlement is validated against executed credit corrections.</p><form method="POST" action="{{ route('payments.refunds.store',$payment) }}" class="aq-payment-form grid gap-3 sm:grid-cols-2">@csrf
            <div><label for="adjustment_id" class="aq-label">Credit Adjustment</label><select id="adjustment_id" name="adjustment_id" class="aq-input" required>@foreach ($credits as $credit)<option value="{{ $credit->id }}">{{ $credit->number }} · ₱{{ $credit->amount }}</option>@endforeach</select></div>
            <div><label for="refund_amount" class="aq-label">Refund Amount</label><input id="refund_amount" name="amount" class="aq-input" inputmode="decimal" required></div>
            <div><label for="refund_reason" class="aq-label">Reason</label><textarea id="refund_reason" name="reason" class="aq-input" required minlength="5"></textarea></div><div class="flex items-end justify-end"><button class="aq-button-primary">Request Refund</button></div>
        </form></div></section>
    @endif
    <section class="aq-card overflow-hidden"><h2 class="aq-payment-heading">Refund History</h2><div class="space-y-3 p-4">
        @forelse ($payment->refunds as $refund)
            <div class="rounded-lg border border-slate-200 p-3 space-y-2"><p>{{ $refund->number }} · ₱{{ $refund->amount }} · <x-status-badge :status="$refund->status"  /></p><p>{{ $refund->reason }}</p>
            @if (auth()->user()->isAdmin() && in_array($refund->status,['PENDING_APPROVAL','APPROVED']))
                <form method="POST" action="{{ route('refunds.transition',$refund) }}" class="aq-payment-form space-y-2">@csrf<label class="aq-label">Reason for rejection or cancellation<textarea name="reason" class="aq-input"></textarea></label>
                    @if ($refund->status === 'PENDING_APPROVAL')<button name="action" value="approve" class="aq-button-primary">Approve</button><button name="action" value="reject" class="aq-button-secondary">Reject</button>@endif
                    <button name="action" value="cancel" class="aq-button-secondary">Cancel Refund</button>
                </form>
            @elseif (auth()->user()->isTreasurer() && $refund->status === 'APPROVED')
                <form method="POST" action="{{ route('refunds.transition',$refund) }}" class="aq-payment-form space-y-2">@csrf<input type="hidden" name="action" value="disburse"><p class="text-sm">Record only a refund already disbursed.</p><label class="aq-label">Method<select name="method" class="aq-input"><option value="CASH">Cash</option><option value="EWALLET">E-wallet</option><option value="BANK_TRANSFER">Bank Transfer</option></select></label><label class="aq-label">External Reference (noncash)<input name="external_reference" class="aq-input"></label><button class="aq-button-primary">Record Disbursement</button></form>
            @endif
            </div>
        @empty<p class="text-xs text-slate-500">No refunds recorded.</p>@endforelse
    </div></section>
</div>
</x-app-layout>
