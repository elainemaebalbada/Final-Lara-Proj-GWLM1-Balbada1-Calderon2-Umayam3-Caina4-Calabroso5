<x-app-layout>
<div class="space-y-4">
    <h1 class="aq-page-title">Confirm Payment</h1>
    <section class="aq-card p-5 space-y-3">
        <h2 class="font-semibold">{{ $plan['payment']['payer_snapshot']['full_name'] }}</h2>
        <p>Payment amount: ₱{{ $plan['payment']['amount'] }} · {{ $plan['payment']['method'] }}</p>
        @if ($plan['payment']['method'] === 'CASH')<p>Cash tendered: ₱{{ $plan['payment']['cash_tender'] }} · Cash change: ₱{{ $plan['payment']['cash_change'] }}</p>@else<p>{{ $plan['payment']['payment_provider'] }} · {{ $plan['payment']['external_reference'] }}</p>@endif
        @if ($plan['override_reason'])<p>Override reason: {{ $plan['override_reason'] }}</p>@endif
        <div class="overflow-x-auto"><table class="aq-table"><thead><tr><th>Bill</th><th>Previous Balance</th><th>Allocated</th><th>Remaining</th></tr></thead><tbody>
            @foreach ($plan['allocations'] as $allocation)<tr><td>{{ $allocation['bill_number'] }}</td><td>₱{{ $allocation['previous_balance'] }}</td><td>₱{{ $allocation['allocated_amount'] }}</td><td>₱{{ $allocation['remaining_balance'] }}</td></tr>@endforeach
        </tbody></table></div>
        <p class="text-sm">Confirm only after receiving the payment. Any change in payment details or ledger state requires another preview.</p>
        <form method="POST" action="{{ route('payments.store') }}" class="flex gap-3">
            @csrf
            @foreach ($input as $key => $value)
                @if (is_array($value))
                    @foreach ($value as $item)<input type="hidden" name="{{ $key }}[]" value="{{ $item }}">@endforeach
                @else
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach
            <input type="hidden" name="fingerprint" value="{{ $plan['fingerprint'] }}">
            <button class="aq-button-primary">Confirm and Record</button><a class="aq-button-secondary" href="{{ route('payments.index',['tab'=>'record','bill_id'=>$input['bill_id']]) }}">Back to Payment</a>
        </form>
    </section>
</div>
</x-app-layout>
