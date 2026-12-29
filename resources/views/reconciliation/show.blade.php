<x-app-layout>
@include('reconciliation.presentation')
<div class="aq-recon-page aq-recon-detail space-y-4">
    @php
        $status = $remittance->status->value;
        $reviewable = in_array($status,['SUBMITTED','UNDER_REVIEW'],true);
        $channels = ['cash'=>'Cash','ewallet'=>'E-wallet','bank_transfer'=>'Bank Transfer'];
    @endphp
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><h1 class="aq-page-title">{{ $remittance->number }}</h1><p class="aq-page-description">{{ $remittance->collector?->full_name }} · {{ $remittance->collection_date->toDateString() }} · <x-status-badge :status="$status" :data-status="$status" /></p></div><x-detail-back :href="route('remittances.index',['tab'=>'history'])">Back to History</x-detail-back></div>
    @if ($errors->any())<div role="alert" class="rounded-lg bg-red-50 p-3 text-red-800">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <section class="aq-card overflow-hidden"><h2 class="aq-recon-heading">Remittance Evidence</h2>
        <div class="overflow-x-auto"><table class="aq-table aq-recon-table"><thead><tr><th>Channel</th><th>Expected</th><th>Declared</th><th>Verified</th><th>Variance</th></tr></thead><tbody>
            @foreach ($channels as $key=>$label)<tr><td>{{ $label }}</td><td>₱{{ $remittance->{'expected_'.$key} }}</td><td>₱{{ $remittance->{'declared_'.$key} }}</td><td>{{ $remittance->{'verified_'.$key} === null ? '—' : '₱'.$remittance->{'verified_'.$key} }}</td><td>{{ $remittance->{'verified_'.$key} === null ? '—' : bcsub($remittance->{'verified_'.$key},$remittance->{'expected_'.$key},2) }}</td></tr>@endforeach
        </tbody></table></div>
        <div class="p-4 space-y-1 text-xs"><p>Remarks: {{ $remittance->remarks ?? '—' }}</p>@if ($remittance->verified_at)<p>Verified by {{ $remittance->verifier?->full_name }} on {{ $remittance->verified_at->setTimezone('Asia/Manila')->format('M d, Y g:i A') }}</p>@endif @if ($remittance->void_reason)<p>Void reason: {{ $remittance->void_reason }}</p>@endif</div>
    </section>
    <section class="aq-card overflow-hidden"><h2 class="aq-recon-heading">Included Payments</h2>
        <div class="overflow-x-auto"><table class="aq-table aq-recon-table"><thead><tr><th>Payment</th><th>Channel</th><th>Provider / Reference</th><th>Included Amount</th><th>Current Status</th></tr></thead><tbody>
            @forelse ($remittance->paymentLinks as $link)<tr><td><a class="aq-recon-link no-underline" href="{{ route('payments.show',$link->payment_id) }}">{{ $link->payment->number }}</a></td><td>{{ match ($link->payment->method) {'CASH'=>'Cash','EWALLET'=>'E-wallet','BANK_TRANSFER'=>'Bank Transfer',default=>$link->payment->method} }}</td><td>{{ $link->payment->payment_provider ?? '—' }} / {{ $link->payment->external_reference ?? '—' }}</td><td>₱{{ $link->included_amount }}</td><td><x-status-badge :status="$link->payment->status" :data-status="$link->payment->status" /></td></tr>@empty<tr><td colspan="5" class="text-center text-slate-500 py-5">No included payments.</td></tr>@endforelse
        </tbody></table></div>
    </section>
    @if ($status === 'DRAFT')
        @if ($own && ($actor->isCollector() || $actor->isAdmin()))<a class="aq-button-primary" href="{{ route('remittances.index',['tab'=>$actor->isAdmin() ? 'override' : 'preparation','draft_id'=>$remittance->id]) }}">Edit Draft</a>@endif
        @if ($actor->isAdmin())<section class="aq-card overflow-hidden"><h2 class="aq-recon-heading">Delete Unsubmitted Draft</h2><form method="POST" action="{{ route('remittances.drafts.destroy',$remittance) }}" class="aq-recon-form p-4 space-y-2">@csrf @method('DELETE')<label class="aq-label">Reason<textarea name="reason" required class="aq-input"></textarea></label><button class="aq-button-secondary">Delete Draft</button></form></section>@endif
    @endif
    @if ($canReview && $reviewable)
        @if ($status === 'SUBMITTED')
            <section class="aq-card overflow-hidden"><h2 class="aq-recon-heading">Start Independent Review</h2><form method="POST" action="{{ route('remittances.begin',$remittance) }}" class="aq-recon-form p-4 space-y-2">@csrf @if ($actor->isAdmin())<label class="aq-label">Override Reason<textarea required name="override_reason" class="aq-input"></textarea></label>@endif<button class="aq-button-primary">Begin Review</button></form></section>
        @endif
        <section class="aq-card overflow-hidden">
            <h2 class="aq-recon-heading">Verify Actual Collections</h2>
            <div class="p-4 space-y-3">
            <p class="text-xs text-slate-600">Count physical cash. For noncash, enter only independently confirmed provider or bank evidence. Do not copy expected totals as proof of receipt.</p>
            <form method="POST" action="{{ route('remittances.verify',$remittance) }}" class="aq-recon-form space-y-3">
                @csrf
                <label class="aq-label max-w-[360px]">Actual Cash Count (₱)<input name="cash_count" class="aq-input" required inputmode="decimal" value="{{ old('cash_count') }}"></label>
                @foreach (['ewallet'=>'E-wallet','bank_transfer'=>'Bank Transfer'] as $channel=>$label)
                    <fieldset class="rounded-lg border border-slate-200 p-3 space-y-3" x-data="{ rows: [], next: 0 }">
                        <legend class="font-semibold text-xs px-1">{{ $label }} Confirmation</legend>
                        <p class="text-xs text-slate-500">Add an entry for each independently confirmed transaction. No entries means no confirmed funds for this channel.</p>
                        <template x-for="(row,index) in rows" :key="row">
                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 border-t pt-3">
                                <label class="aq-label">Provider<input :name="'evidence[{{ $channel }}]['+index+'][provider]'" required class="aq-input"></label>
                                <label class="aq-label">Reference<input :name="'evidence[{{ $channel }}]['+index+'][reference]'" required class="aq-input"></label>
                                <label class="aq-label">Actual Amount<input :name="'evidence[{{ $channel }}]['+index+'][amount]'" required inputmode="decimal" class="aq-input"></label>
                                <label class="aq-label">Verification Date<input :name="'evidence[{{ $channel }}]['+index+'][verification_date]'" type="date" min="{{ $remittance->collection_date->toDateString() }}" max="{{ now('Asia/Manila')->toDateString() }}" required class="aq-input"></label>
                                <label class="aq-label">Independent Source<select :name="'evidence[{{ $channel }}]['+index+'][source]'" required class="aq-input"><option value="">Select evidence source</option><option value="{{ $channel === 'ewallet' ? 'PROVIDER_LEDGER' : 'BANK_STATEMENT' }}">{{ $channel === 'ewallet' ? 'Provider Ledger' : 'Bank Statement' }}</option></select></label>
                                <div class="flex items-end"><button type="button" class="aq-button-secondary" @click="rows.splice(index,1)">Remove Entry</button></div>
                            </div>
                        </template>
                        <button type="button" class="aq-button-secondary" @click="rows.push(next++)">Add Confirmed Transaction</button>
                    </fieldset>
                @endforeach
                @if ($actor->isAdmin())<label class="aq-label">Override Reason<textarea name="override_reason" required class="aq-input"></textarea></label>@endif
                <button class="aq-button-primary">Record Independent Verification</button>
            </form>
            </div>
        </section>
    @endif
    @if ($remittance->verified_at)
        <section class="aq-card overflow-hidden"><h2 class="aq-recon-heading">Confirmed Noncash Evidence</h2><div class="overflow-x-auto"><table class="aq-table aq-recon-table"><thead><tr><th>Channel</th><th>Provider</th><th>Reference</th><th>Amount</th><th>Date</th><th>Source</th></tr></thead><tbody>
        @php $hasEvidence = false; @endphp
        @foreach (['ewallet','bank_transfer'] as $channel)@foreach ($remittance->verification_details[$channel] ?? [] as $entry)@php $hasEvidence = true; @endphp<tr><td>{{ $channels[$channel] }}</td><td>{{ $entry['provider'] }}</td><td>{{ $entry['reference'] }}</td><td>₱{{ $entry['amount'] }}</td><td>{{ $entry['verification_date'] }}</td><td><span data-source="{{ $entry['source'] }}">{{ \Illuminate\Support\Str::headline(strtolower($entry['source'])) }}</span></td></tr>@endforeach @endforeach
        @if (!$hasEvidence)<tr><td colspan="6" class="text-center text-slate-500 py-5">No independently confirmed noncash transactions.</td></tr>@endif
        </tbody></table></div></section>
    @endif
    <section class="aq-card overflow-hidden"><h2 class="aq-recon-heading">Reconciliation Discrepancies</h2><div class="p-4 space-y-3">
        @forelse ($remittance->discrepancies as $issue)
            <article class="rounded-lg border border-slate-200 p-3 space-y-3">
                <p class="font-semibold">{{ \Illuminate\Support\Str::headline(strtolower($issue->type->value)) }} · {{ match ($issue->payment_method ?? 'General') {'CASH'=>'Cash','EWALLET'=>'E-wallet','BANK_TRANSFER'=>'Bank Transfer',default=>$issue->payment_method ?? 'General'} }} · <x-status-badge :status="$issue->status" :data-status="$issue->status->value" /></p><p class="text-xs">{{ $issue->description }}</p>
                <p class="text-xs">Expected: {{ $issue->expected_amount ?? '—' }} · Actual: {{ $issue->actual_amount ?? '—' }} · Variance: {{ $issue->variance ?? '—' }}</p>
                @foreach ($history->get((string)$issue->id,collect()) as $entry)<div class="border-l-2 border-slate-300 pl-2 text-xs"><p>{{ $entry->description }}</p><p>{{ $entry->new_values['review_notes'] ?? $entry->new_values['resolution_notes'] ?? $entry->reason }}</p>@if (!empty($entry->new_values['evidence_reference']))<p>Evidence: {{ $entry->new_values['evidence_reference'] }}</p>@endif</div>@endforeach
                @if ($issue->resolution_notes)<p>Resolution: {{ $issue->resolution_notes }}</p>@endif
                @if ($status === 'DISCREPANCY' && $issue->status->value !== 'RESOLVED')
                    @if ($own && ($actor->isCollector() || $actor->isAdmin()))
                        <form method="POST" action="{{ route('remittances.discrepancies.action',$issue) }}" class="aq-recon-form space-y-2">@csrf<input type="hidden" name="action" value="explain"><label class="aq-label">Collector Explanation<textarea required name="notes" class="aq-input"></textarea></label><button class="aq-button-secondary">Submit Explanation</button></form>
                    @elseif ($canReview)
                        <form method="POST" action="{{ route('remittances.discrepancies.action',$issue) }}" class="aq-recon-form space-y-2">@csrf<input type="hidden" name="action" value="review"><label class="aq-label">Review Notes<textarea required name="notes" class="aq-input"></textarea></label>@if ($actor->isAdmin())<label class="aq-label">Override Reason<textarea required name="override_reason" class="aq-input"></textarea></label>@endif<button class="aq-button-secondary">Record Review</button></form>
                        <form method="POST" action="{{ route('remittances.discrepancies.action',$issue) }}" class="aq-recon-form space-y-2">@csrf<input type="hidden" name="action" value="resolve"><label class="aq-label">Resolution Notes<textarea required name="notes" class="aq-input"></textarea></label><label class="aq-label">Evidence Reference<input required name="evidence_reference" class="aq-input"></label><label class="aq-label">Executed Financial Correction ID (if applicable)<input name="correction_id" type="number" min="1" class="aq-input"></label>@if ($actor->isAdmin())<label class="aq-label">Override Reason<textarea required name="override_reason" class="aq-input"></textarea></label>@endif<p class="text-xs text-slate-600">Documented resolution does not alter customer debt or verified amounts.</p><button class="aq-button-primary">Resolve Discrepancy</button></form>
                    @endif
                @endif
            </article>
        @empty<p class="text-xs text-slate-500">No discrepancies recorded.</p>@endforelse
    </div></section>
    @if (in_array($status,['SUBMITTED','UNDER_REVIEW','DISCREPANCY','RECONCILED'],true) && (($own && $actor->isCollector()) || $actor->isTreasurer()))
        <section class="aq-card overflow-hidden"><h2 class="aq-recon-heading">Request Remittance Void</h2><form method="POST" action="{{ route('remittances.void.request',$remittance) }}" class="aq-recon-form p-4 space-y-2">@csrf<label class="aq-label">Reason<textarea required name="reason" class="aq-input"></textarea></label><button class="aq-button-secondary">Submit Void Request</button></form></section>
    @endif
</div>
</x-app-layout>
