<x-app-layout>
@include('reconciliation.presentation')
<div class="aq-recon-page w-full max-w-none space-y-4">
    <div><h1 class="aq-page-title">Remittance &amp; Reconciliation</h1><p class="aq-page-description">Manage daily collections and independently verified remittances.</p></div>
    <nav aria-label="Remittance sections" class="aq-recon-tabs flex flex-wrap gap-x-4 gap-y-1 border-b border-slate-200">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('remittances.index',['tab'=>$key]) }}" @if ($activeTab === $key) aria-current="page" @endif @class(['border-b-2 px-1 py-2.5 text-xs font-medium','border-aquora-600 text-aquora-800'=>$activeTab===$key,'border-transparent text-slate-500'=>$activeTab!==$key])>{{ $label }}</a>
        @endforeach
    </nav>
    @if ($isAdmin)<p class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">Administrator oversight. Exceptional collection or verification actions require a documented override reason. Self-reconciliation is prohibited.</p>@endif
    @if ($errors->any())<div role="alert" class="rounded-lg bg-red-50 p-3 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if (in_array($activeTab,['preparation','override'],true))
        <section class="aq-card overflow-hidden">
            <h2 class="aq-recon-heading">Remittance Preparation</h2>
            <p class="px-4 pt-3 text-xs text-slate-600">Collected by {{ $employee->full_name }}. Only eligible recorded payments with valid receipts appear here.</p>
            <x-compact-filters>
            <form method="GET" action="{{ route('remittances.index') }}" class="aq-filters aq-filters--recon-date">
                <input type="hidden" name="tab" value="{{ $activeTab }}">
                <div><label class="aq-label" for="collection_date">Collection Date</label><input type="date" id="collection_date" name="collection_date" value="{{ $date }}" max="{{ now('Asia/Manila')->toDateString() }}" required class="aq-input"></div>
                <div class="aq-filter-actions"><button class="aq-button-primary">Load Collections</button></div>
            </form>
            </x-compact-filters>
        </section>
        @if ($draft)
            <section class="aq-card overflow-hidden">
                <h2 class="aq-recon-heading">Edit Draft {{ $draft->number }}</h2>
                <form method="POST" action="{{ route('remittances.drafts.update',$draft) }}" class="aq-recon-form p-4 space-y-3">
                    @csrf @method('PATCH')
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"><div><label class="aq-label">Collection Date<input type="date" name="collection_date" value="{{ $date }}" max="{{ now('Asia/Manila')->toDateString() }}" required class="aq-input"></label></div>
                    @foreach ($channels as $key=>$label)<label class="aq-label">{{ $label }} Declared<input class="aq-input" required name="declared[declared_{{ $key }}]" inputmode="decimal" value="{{ $draft->{'declared_'.$key} }}"></label>@endforeach</div>
                    <label class="aq-label">Remarks<textarea class="aq-input" name="remarks">{{ $draft->remarks }}</textarea></label>
                    @if ($isAdmin)<label class="aq-label">Override Reason<textarea required class="aq-input" name="override_reason"></textarea></label>@endif
                    <button class="aq-button-primary">Save Draft Changes</button>
                    <a class="aq-button-secondary" href="{{ route('remittances.index',['tab'=>$activeTab,'collection_date'=>$date]) }}">New Remittance</a>
                </form>
            </section>
        @endif
        <form method="POST" action="{{ route('remittances.preview') }}" class="aq-recon-form space-y-4">
            @csrf
            <input type="hidden" name="collection_date" value="{{ $date }}">
            @if ($draft)<input type="hidden" name="draft_id" value="{{ $draft->id }}">@endif
            <section class="aq-card overflow-hidden">
                <h2 class="aq-recon-heading">Eligible Payments</h2>
                <div class="overflow-x-auto"><table class="aq-table aq-recon-table"><thead><tr><th>Include</th><th>Payment Number</th><th>Receipt Number</th><th>Channel</th><th>Collected Amount</th></tr></thead><tbody>
                    @forelse ($eligible as $payment)<tr><td><input type="checkbox" name="payment_ids[]" value="{{ $payment->id }}" aria-label="Include {{ $payment->number }}"></td><td>{{ $payment->number }}</td><td>{{ $payment->validReceipt->number }}</td><td>{{ match ($payment->method) {'CASH'=>'Cash','EWALLET'=>'E-wallet','BANK_TRANSFER'=>'Bank Transfer',default=>$payment->method} }}</td><td>₱{{ $payment->amount }}</td></tr>
                    @empty<tr><td colspan="5" class="text-center text-slate-500 py-6">No eligible payments for this collection date.</td></tr>@endforelse
                </tbody></table></div>
            </section>
            <section class="aq-card overflow-hidden">
                <h2 class="aq-recon-heading">Declared Collection by Channel</h2>
                <div class="p-4 space-y-3">
                @if ($draft)<p class="text-xs text-slate-500">Preview uses the saved draft values. Save any changes in the draft form first.</p>@endif
                <div class="grid gap-3 sm:grid-cols-3">
                    @foreach ($channels as $key=>$label)
                        <div><label class="aq-label">{{ $label }} (₱)
                        @if ($draft)<input type="hidden" name="declared[declared_{{ $key }}]" value="{{ $draft->{'declared_'.$key} }}"><span class="block font-semibold">{{ $draft->{'declared_'.$key} }}</span>
                        @else<input required class="aq-input" name="declared[declared_{{ $key }}]" inputmode="decimal" value="{{ old('declared.declared_'.$key,'0.00') }}">@endif
                        </label></div>
                    @endforeach
                </div>
                @if ($draft)<input type="hidden" name="remarks" value="{{ $draft->remarks }}">@else<label class="aq-label">Remarks<textarea name="remarks" class="aq-input">{{ old('remarks') }}</textarea></label>@endif
                @if ($isAdmin)<label class="aq-label">Override Reason<textarea name="override_reason" required class="aq-input"></textarea></label>@endif
                <div class="flex flex-wrap justify-end gap-2">
                    @if (!$draft)<button formaction="{{ route('remittances.drafts.store') }}" class="aq-button-secondary">Save Draft</button>@endif
                    <button class="aq-button-primary" @disabled($eligible->isEmpty())>Preview / Submit Remittance</button>
                </div>
                </div>
            </section>
        </form>
        <section class="aq-card overflow-hidden"><h2 class="aq-recon-heading">Saved Drafts</h2>
            <div class="overflow-x-auto"><table class="aq-table aq-recon-table"><thead><tr><th>Number</th><th>Date</th><th>Action</th></tr></thead><tbody>
                @forelse ($drafts as $item)<tr><td>{{ $item->number }}</td><td>{{ $item->collection_date->format('M d, Y') }}</td><td><a class="aq-recon-link no-underline" href="{{ route('remittances.index',['tab'=>$activeTab,'draft_id'=>$item->id]) }}">Open Draft</a></td></tr>
                @empty<tr><td colspan="3" class="text-center text-slate-500 py-6">No saved drafts.</td></tr>@endforelse
            </tbody></table></div><div class="p-4">{{ $drafts->links() }}</div>
        </section>
    @else
        <section class="aq-card overflow-hidden">
            <h2 class="aq-recon-heading">{{ $activeTab === 'verification' ? 'Verification Queue' : 'Remittance History' }}</h2>
            @if ($isCollector)<p class="px-4 pt-3 text-xs text-slate-600">Your remittance records</p>@endif
            <x-compact-filters>
            <form method="GET" action="{{ route('remittances.index') }}" class="aq-filters aq-filters--recon-history">
                <input type="hidden" name="tab" value="{{ $activeTab }}">
                <label class="aq-label">Remittance Number<input class="aq-input" name="search" type="search" value="{{ $filters['search'] ?? '' }}"></label>
                <label class="aq-label">Collection Date<input class="aq-input" name="date" type="date" value="{{ $filters['date'] ?? '' }}"></label>
                <label class="aq-label">Status<select class="aq-input" name="status"><option value="">All</option>@foreach (\App\Enums\RemittanceStatus::cases() as $status)<option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ \Illuminate\Support\Str::headline(strtolower($status->value)) }}</option>@endforeach</select></label>
                <div class="aq-filter-actions"><button class="aq-button-primary">Apply Filters</button><a class="aq-button-secondary" href="{{ route('remittances.index',['tab'=>$activeTab]) }}">Reset</a></div>
            </form>
            </x-compact-filters>
            <div class="overflow-x-auto"><table class="aq-table aq-recon-table"><thead><tr><th>Remittance Number</th><th>Collector</th><th>Collection Date</th><th>Expected Cash</th><th>Expected E-wallet</th><th>Expected Bank</th><th>Status</th><th>Action</th></tr></thead><tbody>
            @forelse ($rows as $row)<tr><td class="font-semibold">{{ $row->number }}</td><td>{{ $row->collector?->full_name }}</td><td>{{ $row->collection_date->format('M d, Y') }}</td><td>₱{{ $row->expected_cash }}</td><td>₱{{ $row->expected_ewallet }}</td><td>₱{{ $row->expected_bank_transfer }}</td><td><x-status-badge :status="$row->status" :data-status="$row->status->value" /></td><td><a class="aq-recon-link no-underline" href="{{ route('remittances.show',$row) }}">View</a></td></tr>
            @empty<tr><td colspan="8" class="text-center text-slate-500 py-7">No remittance data available.</td></tr>@endforelse
        </tbody></table></div><div class="p-4">{{ $rows->links() }}</div></section>
        @if ($issues !== null)
            <section class="aq-card overflow-hidden"><h2 class="aq-recon-heading">Reconciliation Discrepancies</h2><div class="overflow-x-auto"><table class="aq-table aq-recon-table"><thead><tr><th>Remittance</th><th>Type</th><th>Channel</th><th>Variance</th><th>Status</th><th>Action</th></tr></thead><tbody>
                @forelse ($issues as $issue)<tr><td>{{ $issue->remittance->number }}</td><td>{{ \Illuminate\Support\Str::headline(strtolower($issue->type->value)) }}</td><td>{{ match ($issue->payment_method ?? '—') {'CASH'=>'Cash','EWALLET'=>'E-wallet','BANK_TRANSFER'=>'Bank Transfer',default=>$issue->payment_method ?? '—'} }}</td><td>{{ $issue->variance ?? '—' }}</td><td><x-status-badge :status="$issue->status" :data-status="$issue->status->value" /></td><td><a class="aq-recon-link no-underline" href="{{ route('remittances.show',$issue->remittance_id) }}">Review</a></td></tr>
                @empty<tr><td colspan="6" class="text-center text-slate-500 py-6">No unresolved discrepancies.</td></tr>@endforelse
            </tbody></table></div><div class="p-4">{{ $issues->links() }}</div></section>
        @endif
    @endif
</div>
</x-app-layout>
