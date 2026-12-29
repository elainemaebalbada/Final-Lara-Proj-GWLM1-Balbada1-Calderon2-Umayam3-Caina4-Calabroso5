<x-app-layout>
@include('reconciliation.presentation')
<div class="aq-recon-page aq-recon-detail space-y-4">
    <h1 class="aq-page-title">Confirm Remittance</h1>
    <section class="aq-card overflow-hidden">
        <h2 class="aq-recon-heading">Collection Date: {{ $plan['collection_date'] }}</h2>
        <div class="p-4 space-y-3">
        <h3 class="font-semibold">Collection by Channel</h3>
        <div class="overflow-x-auto rounded-lg border border-slate-200"><table class="aq-table aq-recon-table"><thead><tr><th>Channel</th><th>Expected</th><th>Declared</th></tr></thead><tbody>@foreach (['cash'=>'Cash','ewallet'=>'E-wallet','bank_transfer'=>'Bank Transfer'] as $key=>$label)<tr><td>{{ $label }}</td><td>₱{{ $plan['expected']['expected_'.$key] }}</td><td>₱{{ $plan['declared']['declared_'.$key] }}</td></tr>@endforeach</tbody></table></div>
        <h3 class="font-semibold">Included Payments</h3>
        <div class="overflow-x-auto rounded-lg border border-slate-200"><table class="aq-table aq-recon-table"><thead><tr><th>Payment</th><th>Receipt</th><th>Method</th><th>Included Amount</th></tr></thead><tbody>@foreach ($plan['payment_links'] as $payment)<tr><td>{{ $payment['number'] }}</td><td>{{ $payment['receipt_number'] }}</td><td>{{ match ($payment['method']) {'CASH'=>'Cash','EWALLET'=>'E-wallet','BANK_TRANSFER'=>'Bank Transfer',default=>$payment['method']} }}</td><td>₱{{ $payment['included_amount'] }}</td></tr>@endforeach</tbody></table></div>
        <p class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">Submission records the declared handoff, not independent verification. Review the amounts and included payments before submitting.</p>
        @if ($plan['remarks'])<p>Remarks: {{ $plan['remarks'] }}</p>@endif
        @if ($plan['override_reason'])<p>Override: {{ $plan['override_reason'] }}</p>@endif
        <form method="POST" action="{{ route('remittances.submit') }}" class="flex flex-wrap justify-between gap-2">
            @csrf
            <input type="hidden" name="collection_date" value="{{ $plan['collection_date'] }}">
            @if ($draftId)<input type="hidden" name="draft_id" value="{{ $draftId }}">@endif
            @foreach ($ids as $id)<input type="hidden" name="payment_ids[]" value="{{ $id }}">@endforeach
            @foreach ($plan['declared'] as $key=>$value)<input type="hidden" name="declared[{{ $key }}]" value="{{ $value }}">@endforeach
            <input type="hidden" name="remarks" value="{{ $plan['remarks'] }}">
            <input type="hidden" name="override_reason" value="{{ $plan['override_reason'] }}">
            <input type="hidden" name="fingerprint" value="{{ $plan['fingerprint'] }}">
            <x-detail-back :href="route('remittances.index',['tab'=>auth()->user()->isAdmin() ? 'override' : 'preparation','collection_date'=>$plan['collection_date'],'draft_id'=>$draftId])">Back to Preparation</x-detail-back>
            <button class="aq-button-primary">Submit Remittance</button>
        </form>
    </div>
    </section>
</div>
</x-app-layout>
