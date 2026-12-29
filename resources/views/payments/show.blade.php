<x-app-layout>
<div class="space-y-4">
    <div class="flex justify-between gap-3"><h1 class="aq-page-title">{{ $payment->number }}</h1><a class="aq-button-secondary" href="{{ route('payments.index') }}">Back to History</a></div>
    @if ($errors->any())<div role="alert" class="bg-red-50 text-red-800 p-3 rounded">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <section class="aq-card p-4 space-y-2"><h2 class="font-semibold">Payment Details</h2><p>{{ $payment->payer_snapshot['full_name'] }} · {{ $payment->meter_number }} · Ownership {{ $payment->ownership_version }}</p><p>₱{{ $payment->amount }} · {{ $payment->method }} · {{ $payment->status }}</p><p>{{ $payment->received_at->setTimezone('Asia/Manila')->format('M d, Y g:i A') }} · {{ $payment->receiver?->full_name }}</p>
    @if ($payment->external_reference)<p>{{ $payment->payment_provider }} · {{ $payment->external_reference }}</p>@endif
    <p>{{ $payment->remarks }}</p></section>
    <section class="aq-card overflow-hidden"><h2 class="p-4 font-semibold">Allocation History</h2><div class="overflow-x-auto"><table class="aq-table"><thead><tr><th>Bill</th><th>Amount</th></tr></thead><tbody>@foreach ($payment->allocations as $allocation)<tr><td><a class="underline" href="{{ route('bills.show',$allocation->bill_id) }}">{{ $allocation->bill->number }}</a></td><td>₱{{ $allocation->amount }}</td></tr>@endforeach</tbody></table></div></section>
    <section class="aq-card p-4 space-y-2"><h2 class="font-semibold">Receipts</h2>@foreach ($payment->receipts as $receipt)<p><a class="underline text-aquora-700" href="{{ route('receipts.show',$receipt) }}">{{ $receipt->number }}</a> · {{ $receipt->status }}</p>@endforeach</section>
    @if ($payment->status === 'RECORDED' && (auth()->user()->isCollector() || auth()->user()->isTreasurer()))
        <section class="aq-card p-4 space-y-3"><h2 class="font-semibold">Request Reversal</h2><form method="POST" action="{{ route('payments.reversal',$payment) }}">@csrf<label class="aq-label" for="reversal_reason">Reason</label><textarea id="reversal_reason" name="reason" class="aq-input mb-3" required minlength="5" maxlength="1000"></textarea><button class="aq-button-secondary">Submit Reversal Request</button></form></section>
    @endif
    @if ($payment->status === 'RECORDED' && auth()->user()->isCollector() && $credits->isNotEmpty())
        <section class="aq-card p-4 space-y-3"><h2 class="font-semibold">Request Refund</h2><p class="text-sm">Refund entitlement is validated against executed credit corrections.</p><form method="POST" action="{{ route('payments.refunds.store',$payment) }}" class="grid gap-3 sm:grid-cols-2">@csrf
            <div><label for="adjustment_id" class="aq-label">Credit Adjustment</label><select id="adjustment_id" name="adjustment_id" class="aq-input" required>@foreach ($credits as $credit)<option value="{{ $credit->id }}">{{ $credit->number }} · ₱{{ $credit->amount }}</option>@endforeach</select></div>
            <div><label for="refund_amount" class="aq-label">Refund Amount</label><input id="refund_amount" name="amount" class="aq-input" inputmode="decimal" required></div>
            <div><label for="refund_reason" class="aq-label">Reason</label><textarea id="refund_reason" name="reason" class="aq-input" required minlength="5"></textarea></div><div><button class="aq-button-primary">Request Refund</button></div>
        </form></section>
    @endif
    <section class="aq-card p-4 space-y-4"><h2 class="font-semibold">Refund History</h2>
        @forelse ($payment->refunds as $refund)
            <div class="rounded border p-3 space-y-2"><p>{{ $refund->number }} · ₱{{ $refund->amount }} · {{ $refund->status }}</p><p>{{ $refund->reason }}</p>
            @if (auth()->user()->isAdmin() && in_array($refund->status,['PENDING_APPROVAL','APPROVED']))
                <form method="POST" action="{{ route('refunds.transition',$refund) }}" class="space-y-2">@csrf<label class="aq-label">Reason for rejection or cancellation<textarea name="reason" class="aq-input"></textarea></label>
                    @if ($refund->status === 'PENDING_APPROVAL')<button name="action" value="approve" class="aq-button-primary">Approve</button><button name="action" value="reject" class="aq-button-secondary">Reject</button>@endif
                    <button name="action" value="cancel" class="aq-button-secondary">Cancel Refund</button>
                </form>
            @elseif (auth()->user()->isTreasurer() && $refund->status === 'APPROVED')
                <form method="POST" action="{{ route('refunds.transition',$refund) }}" class="space-y-2">@csrf<input type="hidden" name="action" value="disburse"><p class="text-sm">Record only a refund already disbursed.</p><label class="aq-label">Method<select name="method" class="aq-input"><option value="CASH">Cash</option><option value="EWALLET">E-wallet</option><option value="BANK_TRANSFER">Bank Transfer</option></select></label><label class="aq-label">External Reference (noncash)<input name="external_reference" class="aq-input"></label><button class="aq-button-primary">Record Disbursement</button></form>
            @endif
            </div>
        @empty<p class="text-sm text-slate-500">No refunds recorded.</p>@endforelse
    </section>
</div>
</x-app-layout>
