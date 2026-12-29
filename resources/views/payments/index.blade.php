<x-app-layout>
@include('payments.presentation')
@if ($activeTab === 'receipts' && request()->query('preview') === 'receipt')
    @include('payments.receipt-preview')
@else
<div class="aq-payment-page w-full max-w-none space-y-4">
    <div><h1 class="aq-page-title">Payments</h1><p class="aq-page-description">Record collections, review payment history and manage receipts.</p></div>
    <nav aria-label="Payment sections" class="aq-payment-tabs flex flex-wrap gap-x-4 gap-y-1 border-b border-slate-200">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('payments.index', ['tab'=>$key]) }}" @if ($activeTab === $key) aria-current="page" @endif @class(['border-b-2 px-1 py-2.5 text-xs font-medium','border-aquora-600 text-aquora-800'=>$activeTab===$key,'border-transparent text-slate-500'=>$activeTab!==$key])>{{ $label }}</a>
        @endforeach
    </nav>
    @if ($errors->any())<div role="alert" class="rounded-lg bg-red-50 p-3 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if ($activeTab === 'record')
        <section class="aq-card overflow-hidden">
            <h2 class="aq-payment-heading">Select Concessionaire</h2>
            <x-compact-filters>
            <form method="GET" action="{{ route('payments.index') }}" class="aq-filters aq-filters--payment-owner">
                <input type="hidden" name="tab" value="record">
                <div><label for="bill_id" class="aq-label">Concessionaire / Meter</label><select id="bill_id" name="bill_id" class="aq-input" required><option value="">Select concessionaire</option>@foreach ($owners as $owner)<option value="{{ $owner->id }}" @selected($anchor && $anchor->service_connection_id === $owner->service_connection_id && $anchor->ownership_version === $owner->ownership_version)>{{ $owner->owner_snapshot['full_name'] ?? '—' }} · {{ $owner->meter_number }} · Ownership {{ $owner->ownership_version }}</option>@endforeach</select></div>
                <div class="aq-filter-actions"><button class="aq-button-primary">Load Bills</button></div>
            </form>
            </x-compact-filters>
        </section>
        <section class="aq-card overflow-hidden">
            <h2 class="aq-payment-heading">Outstanding Bills</h2>
            <div class="overflow-x-auto"><table class="aq-table aq-payment-table"><thead><tr><th>Bill Number</th><th>Period</th><th>Outstanding</th></tr></thead><tbody>
            @forelse ($outstanding as $bill)<tr><td>{{ $bill['bill_number'] }}</td><td>{{ $bill['billing_period'] }}</td><td>₱{{ $bill['outstanding_balance'] }}</td></tr>@empty<tr><td colspan="3" class="text-center text-slate-500 py-5">No outstanding bills selected.</td></tr>@endforelse
            </tbody></table></div>
        </section>
        <section class="aq-card overflow-hidden">
            <h2 class="aq-payment-heading">Payment Information</h2>
            <div class="p-4 space-y-3">
            <p class="text-xs text-slate-600">Recorded by {{ $employee->full_name }}. Payments are allocated oldest first unless an administrator explicitly selects bills.</p>
            @if ($isAdmin)<p class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">Administrator payment recording requires a documented override reason.</p>@endif
            <form method="POST" action="{{ route('payments.preview') }}" class="aq-payment-form grid gap-3 sm:grid-cols-2 lg:grid-cols-3" x-data="{ method: '{{ old('method','CASH') === 'EWALLET' ? 'EWALLET' : (old('method') === 'BANK_TRANSFER' ? 'BANK_TRANSFER' : 'CASH') }}' }">
                @csrf
                <input type="hidden" name="bill_id" value="{{ $anchor?->id }}">
                <div><label for="amount" class="aq-label">Payment Amount (₱)</label><input id="amount" name="amount" inputmode="decimal" class="aq-input" value="{{ old('amount') }}" required></div>
                <div><label for="method" class="aq-label">Payment Method</label><select id="method" name="method" class="aq-input" x-model="method"><option value="CASH">Cash</option><option value="EWALLET">E-wallet</option><option value="BANK_TRANSFER">Bank Transfer</option></select></div>
                <div x-show="method === 'CASH'"><label for="cash_tender" class="aq-label">Cash Tendered</label><input id="cash_tender" name="cash_tender" class="aq-input" inputmode="decimal" value="{{ old('cash_tender') }}" :disabled="method !== 'CASH'" :required="method === 'CASH'"><p class="text-xs text-slate-500">Cash Change is calculated on preview.</p></div>
                <div x-show="method !== 'CASH'"><label for="payment_provider" class="aq-label">Provider</label><input id="payment_provider" name="payment_provider" class="aq-input" value="{{ old('payment_provider') }}" :disabled="method === 'CASH'" :required="method !== 'CASH'"></div>
                <div x-show="method !== 'CASH'"><label for="external_reference" class="aq-label">Transaction Reference</label><input id="external_reference" name="external_reference" class="aq-input" value="{{ old('external_reference') }}" :disabled="method === 'CASH'" :required="method !== 'CASH'"></div>
                <div><label for="remarks" class="aq-label">Remarks</label><textarea id="remarks" name="remarks" class="aq-input" rows="2">{{ old('remarks') }}</textarea></div>
                @if ($isAdmin)
                    <div><label for="override_reason" class="aq-label">Override Reason</label><textarea required id="override_reason" name="override_reason" class="aq-input" rows="2">{{ old('override_reason') }}</textarea></div>
                    @if ($outstanding)<fieldset class="min-w-0 rounded-lg border border-slate-200 p-3 sm:col-span-2 lg:col-span-3">
                        <legend class="aq-label px-1">Optional allocation override</legend>
                        <p class="mb-2 text-xs text-slate-500">Leave all unchecked to pay the oldest bills first.</p>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($outstanding as $bill)
                                <label class="aq-allocation-choice flex min-w-0 cursor-pointer items-center gap-2 rounded-md border border-slate-200 px-3 py-2">
                                    <input type="checkbox" name="bill_ids[]" value="{{ $bill['bill_id'] }}">
                                    <span class="min-w-0 break-words">{{ $bill['bill_number'] }}</span>
                                    <span class="ml-auto whitespace-nowrap font-medium tabular-nums">₱{{ $bill['outstanding_balance'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>@endif
                @endif
                <div class="flex justify-end sm:col-span-2 lg:col-span-3"><button class="aq-button-primary" @disabled(!$outstanding)>Preview Payment</button></div>
            </form>
            </div>
        </section>
    @else
        <section class="aq-card overflow-hidden">
            <h2 class="aq-payment-heading">{{ ['history'=>'Payment History','receipts'=>'Receipt Directory','refunds'=>'Refund Directory'][$activeTab] }}</h2>
            @if ($activeTab === 'receipts')
                <div class="flex flex-wrap gap-2 px-4 pt-3 text-xs"><a class="aq-button-secondary" href="{{ route('payments.index',['tab'=>'receipts','status'=>'VALID']) }}">Valid Receipts</a><a class="aq-button-secondary" href="{{ route('payments.index',['tab'=>'receipts','status'=>'VOIDED']) }}">Voided Receipts</a><a class="aq-button-secondary" href="{{ route('payments.index',['tab'=>'receipts','preview'=>'receipt']) }}">Preview Receipt Design</a></div>
            @endif
            <x-compact-filters>
            <form method="GET" action="{{ route('payments.index') }}" class="aq-filters aq-filters--payment-history"><input type="hidden" name="tab" value="{{ $activeTab }}">
                <div><label for="search" class="aq-label">{{ ['history'=>'Payment Number','receipts'=>'Receipt Number','refunds'=>'Refund Number'][$activeTab] }}</label><input placeholder="Search by number" class="aq-input" type="search" id="search" name="search" value="{{ $filters['search'] ?? '' }}"></div>
                <div><label for="status" class="aq-label">Status</label><select id="status" name="status" class="aq-input"><option value="">All</option>@foreach (match($activeTab){'history'=>['RECORDED','REVERSED'],'receipts'=>['VALID','VOIDED'],'refunds'=>['PENDING_APPROVAL','APPROVED','COMPLETED','REJECTED','CANCELLED']} as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ \Illuminate\Support\Str::headline(strtolower($status)) }}</option>@endforeach</select></div>
                <div class="aq-filter-actions"><button class="aq-button-primary">Apply Filters</button><a class="aq-button-secondary" href="{{ route('payments.index',['tab'=>$activeTab]) }}">Reset</a></div>
            </form>
            </x-compact-filters>
        <div class="overflow-x-auto"><table class="aq-table aq-payment-table"><thead><tr><th>{{ ['history'=>'Payment Number','receipts'=>'Receipt Number','refunds'=>'Refund Number'][$activeTab] }}</th><th>{{ $activeTab === 'history' ? 'Payer' : 'Payment' }}</th><th>Amount</th><th>Status</th><th>Actions</th></tr></thead><tbody>
        @forelse ($rows as $row)
            <tr><td class="font-semibold">{{ $row->number }}</td><td>{{ $activeTab === 'history' ? ($row->payer_snapshot['full_name'] ?? '—') : ($row->payment?->number ?? '—') }}</td><td>₱{{ $activeTab === 'receipts' ? $row->snapshot['amount'] : $row->amount }}</td><td><x-status-badge :status="$row->status"  /></td><td><a class="aq-payment-link no-underline" href="{{ $activeTab === 'receipts' ? route('receipts.show',$row) : route('payments.show',$activeTab === 'history' ? $row->id : $row->payment_id) }}">View</a></td></tr>
        @empty<tr><td colspan="5" class="text-center text-slate-500 py-8">{{ ['history'=>'No payment data available.','receipts'=>'No receipt data available.','refunds'=>'No refund data available.'][$activeTab] }}</td></tr>@endforelse
        </tbody></table></div><div @class(['p-4' => $rows->hasPages()])>{{ $rows->links() }}</div></section>
    @endif
</div>
@endif
</x-app-layout>
