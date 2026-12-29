<x-app-layout>
@include('payments.presentation')
<div class="aq-payment-page aq-payment-detail space-y-4">
    <h1 class="aq-page-title">Confirm Payment</h1>
    <section class="aq-card overflow-hidden">
        <h2 class="aq-payment-heading">{{ $plan['payment']['payer_snapshot']['full_name'] }}</h2>
        <div class="p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-aquora-200 bg-aquora-50 px-4 py-3">
            <div><p class="text-xs text-aquora-800">Payment amount</p><p class="text-xl font-bold tabular-nums text-aquora-900">₱{{ $plan['payment']['amount'] }}</p></div>
            <p class="font-semibold">{{ match ($plan['payment']['method']) {'CASH'=>'Cash','EWALLET'=>'E-wallet','BANK_TRANSFER'=>'Bank Transfer',default=>$plan['payment']['method']} }}</p>
        </div>
        @if ($plan['payment']['method'] === 'CASH')<p>Cash tendered: ₱{{ $plan['payment']['cash_tender'] }} · Cash change: ₱{{ $plan['payment']['cash_change'] }}</p>@else<p>{{ $plan['payment']['payment_provider'] }} · {{ $plan['payment']['external_reference'] }}</p>@endif
        @if ($plan['override_reason'])<p>Override reason: {{ $plan['override_reason'] }}</p>@endif
        <h3 class="font-semibold text-sm">Payment Allocation</h3>
        <div class="overflow-x-auto rounded-lg border border-slate-200"><table class="aq-table aq-payment-table"><thead><tr><th>Bill</th><th>Previous Balance</th><th>Allocated</th><th>Remaining</th></tr></thead><tbody>
            @foreach ($plan['allocations'] as $allocation)<tr><td>{{ $allocation['bill_number'] }}</td><td>₱{{ $allocation['previous_balance'] }}</td><td>₱{{ $allocation['allocated_amount'] }}</td><td>₱{{ $allocation['remaining_balance'] }}</td></tr>@endforeach
        </tbody></table></div>
        <p class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">Confirm only after receiving the payment. Any change in payment details or ledger state requires another preview.</p>
        <form method="POST" action="{{ route('payments.store') }}" class="flex flex-wrap items-center justify-between gap-2">
            @csrf
            @foreach ($input as $key => $value)
                @if (is_array($value))
                    @foreach ($value as $item)<input type="hidden" name="{{ $key }}[]" value="{{ $item }}">@endforeach
                @else
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach
            <input type="hidden" name="fingerprint" value="{{ $plan['fingerprint'] }}">
            <x-detail-back :href="route('payments.index',['tab'=>'record','bill_id'=>$input['bill_id']])">Back to Payment</x-detail-back><button class="aq-button-primary">Confirm and Record</button>
        </form>
    </div>
    </section>
</div>
</x-app-layout>
