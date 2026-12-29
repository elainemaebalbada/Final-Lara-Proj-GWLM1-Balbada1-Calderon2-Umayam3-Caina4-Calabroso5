<x-app-layout>
@if ($activeTab === 'receipts' && request()->query('preview') === 'receipt')
    @include('payments.receipt-preview')
@else
<div class="w-full max-w-none space-y-4">
    <div><h1 class="aq-page-title">Payments</h1><p class="aq-page-description">Record collections, review payment history and manage receipts.</p></div>
    <nav aria-label="Payment sections" class="flex flex-wrap gap-5 border-b border-slate-200">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('payments.index', ['tab'=>$key]) }}" @if ($activeTab === $key) aria-current="page" @endif @class(['border-b-2 px-1 py-3 text-sm font-medium','border-aquora-600 text-aquora-800'=>$activeTab===$key,'border-transparent text-slate-500'=>$activeTab!==$key])>{{ $label }}</a>
        @endforeach
    </nav>
    @if ($errors->any())<div role="alert" class="rounded-lg bg-red-50 p-3 text-red-800"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if ($activeTab === 'record')
        <section class="aq-card p-4 space-y-4">
            <h2 class="font-semibold">Select Concessionaire</h2>
            <form method="GET" action="{{ route('payments.index') }}" class="grid gap-3 sm:grid-cols-3 sm:items-end">
                <input type="hidden" name="tab" value="record">
                <div class="sm:col-span-2"><label for="bill_id" class="aq-label">Responsible ownership</label><select id="bill_id" name="bill_id" class="aq-input" required><option value="">Select billed ownership</option>@foreach ($owners as $owner)<option value="{{ $owner->id }}" @selected($anchor && $anchor->service_connection_id === $owner->service_connection_id && $anchor->ownership_version === $owner->ownership_version)>{{ $owner->owner_snapshot['full_name'] ?? '—' }} · {{ $owner->meter_number }} · Ownership {{ $owner->ownership_version }}</option>@endforeach</select></div>
                <button class="aq-button-primary">Load Bills</button>
            </form>
        </section>
        <section class="aq-card overflow-hidden">
            <h2 class="px-4 py-3 font-semibold">Outstanding Bills</h2>
            <div class="overflow-x-auto"><table class="aq-table"><thead><tr><th>Bill Number</th><th>Period</th><th>Outstanding</th></tr></thead><tbody>
            @forelse ($outstanding as $bill)<tr><td>{{ $bill['bill_number'] }}</td><td>{{ $bill['billing_period'] }}</td><td>₱{{ $bill['outstanding_balance'] }}</td></tr>@empty<tr><td colspan="3" class="text-center text-slate-500 py-5">No outstanding bills selected.</td></tr>@endforelse
            </tbody></table></div>
        </section>
        <section class="aq-card p-4 sm:p-5 space-y-4">
            <h2 class="font-semibold">Payment Information</h2>
            <p class="text-sm text-slate-600">Recorded by {{ $employee->full_name }}. Payments are allocated oldest first unless an administrator explicitly selects bills.</p>
            @if ($isAdmin)<p class="rounded-lg bg-amber-50 p-3 text-amber-800">Administrator payment recording requires a documented override reason.</p>@endif
            <form method="POST" action="{{ route('payments.preview') }}" class="grid gap-4 sm:grid-cols-2" x-data="{ method: '{{ old('method','CASH') === 'EWALLET' ? 'EWALLET' : (old('method') === 'BANK_TRANSFER' ? 'BANK_TRANSFER' : 'CASH') }}' }">
                @csrf
                <input type="hidden" name="bill_id" value="{{ $anchor?->id }}">
                <div><label for="amount" class="aq-label">Payment Amount (₱)</label><input id="amount" name="amount" inputmode="decimal" class="aq-input" value="{{ old('amount') }}" required></div>
                <div><label for="method" class="aq-label">Payment Method</label><select id="method" name="method" class="aq-input" x-model="method"><option value="CASH">Cash</option><option value="EWALLET">E-wallet</option><option value="BANK_TRANSFER">Bank Transfer</option></select></div>
                <div x-show="method === 'CASH'"><label for="cash_tender" class="aq-label">Cash Tendered</label><input id="cash_tender" name="cash_tender" class="aq-input" inputmode="decimal" value="{{ old('cash_tender') }}" :disabled="method !== 'CASH'" :required="method === 'CASH'"><p class="text-xs text-slate-500">Cash Change is calculated on preview.</p></div>
                <div x-show="method !== 'CASH'"><label for="payment_provider" class="aq-label">Provider</label><input id="payment_provider" name="payment_provider" class="aq-input" value="{{ old('payment_provider') }}" :disabled="method === 'CASH'" :required="method !== 'CASH'"></div>
                <div x-show="method !== 'CASH'"><label for="external_reference" class="aq-label">Transaction Reference</label><input id="external_reference" name="external_reference" class="aq-input" value="{{ old('external_reference') }}" :disabled="method === 'CASH'" :required="method !== 'CASH'"></div>
                <div><label for="remarks" class="aq-label">Remarks</label><textarea id="remarks" name="remarks" class="aq-input">{{ old('remarks') }}</textarea></div>
                @if ($isAdmin)
                    <div><label for="override_reason" class="aq-label">Override Reason</label><textarea required id="override_reason" name="override_reason" class="aq-input">{{ old('override_reason') }}</textarea></div>
                    @if ($outstanding)<fieldset class="sm:col-span-2"><legend class="aq-label">Optional allocation override (leave unchecked for FIFO)</legend>@foreach ($outstanding as $bill)<label class="block text-sm"><input type="checkbox" name="bill_ids[]" value="{{ $bill['bill_id'] }}"> {{ $bill['bill_number'] }} · ₱{{ $bill['outstanding_balance'] }}</label>@endforeach</fieldset>@endif
                @endif
                <div class="sm:col-span-2"><button class="aq-button-primary" @disabled(!$outstanding)>Preview Payment</button></div>
            </form>
        </section>
    @else
        <section class="aq-card p-4 space-y-3">
            <h2 class="font-semibold">{{ ['history'=>'Payment History','receipts'=>'Receipt Directory','refunds'=>'Refund Directory'][$activeTab] }}</h2>
            @if ($activeTab === 'receipts')
                <div class="flex flex-wrap gap-3 text-sm"><a class="aq-button-secondary" href="{{ route('payments.index',['tab'=>'receipts','status'=>'VALID']) }}">Valid Receipts</a><a class="aq-button-secondary" href="{{ route('payments.index',['tab'=>'receipts','status'=>'VOIDED']) }}">Voided Receipts</a><a class="aq-button-secondary" href="{{ route('payments.index',['tab'=>'receipts','preview'=>'receipt']) }}">Preview Receipt Design</a></div>
            @endif
            <form method="GET" action="{{ route('payments.index') }}" class="grid sm:grid-cols-3 gap-3 items-end"><input type="hidden" name="tab" value="{{ $activeTab }}">
                <div><label for="search" class="aq-label">Number</label><input class="aq-input" type="search" id="search" name="search" value="{{ $filters['search'] ?? '' }}"></div>
                <div><label for="status" class="aq-label">Status</label><select id="status" name="status" class="aq-input"><option value="">All</option>@foreach (match($activeTab){'history'=>['RECORDED','REVERSED'],'receipts'=>['VALID','VOIDED'],'refunds'=>['PENDING_APPROVAL','APPROVED','COMPLETED','REJECTED','CANCELLED']} as $status)<option @selected(($filters['status'] ?? '') === $status)>{{ $status }}</option>@endforeach</select></div>
                <div class="flex gap-2"><button class="aq-button-primary">Apply Filters</button><a class="aq-button-secondary" href="{{ route('payments.index',['tab'=>$activeTab]) }}">Reset</a></div>
            </form>
        </section>
        <section class="aq-card overflow-hidden"><div class="overflow-x-auto"><table class="aq-table"><thead><tr><th>Number</th><th>{{ $activeTab === 'history' ? 'Payer' : 'Payment' }}</th><th>Amount</th><th>Status</th><th>Actions</th></tr></thead><tbody>
        @forelse ($rows as $row)
            <tr><td class="font-semibold">{{ $row->number }}</td><td>{{ $activeTab === 'history' ? ($row->payer_snapshot['full_name'] ?? '—') : ($row->payment?->number ?? '—') }}</td><td>₱{{ $activeTab === 'receipts' ? $row->snapshot['amount'] : $row->amount }}</td><td>{{ $row->status }}</td><td><a class="underline text-aquora-700" href="{{ $activeTab === 'receipts' ? route('receipts.show',$row) : route('payments.show',$activeTab === 'history' ? $row->id : $row->payment_id) }}">View</a></td></tr>
        @empty<tr><td colspan="5" class="text-center text-slate-500 py-8">{{ ['history'=>'No payment data available.','receipts'=>'No receipt data available.','refunds'=>'No refund data available.'][$activeTab] }}</td></tr>@endforelse
        </tbody></table></div><div class="p-4">{{ $rows->links() }}</div></section>
    @endif
</div>
@endif
</x-app-layout>
