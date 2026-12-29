<x-app-layout>
    <div class="max-w-5xl mx-auto space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 no-print">
            <a href="{{ route('bills.index') }}" class="aq-button-secondary">Back to Bill Directory</a>
            <button type="button" onclick="window.print()" class="aq-button-primary">Print Original Bill</button>
        </div>
        <section class="aq-card p-5 sm:p-8 space-y-5">
            <div class="flex flex-wrap justify-between gap-3 border-b pb-4">
                <div><p class="font-bold text-aquora-800 text-xl">AQUORA</p><h1 class="aq-page-title">Water Bill</h1><p class="font-semibold">{{ $bill->number }}</p></div>
                <div class="text-right"><p class="font-semibold">{{ $bill->issue_status }}</p><p>Original issue: {{ $snapshot['issue_date'] ?? '—' }}</p><p>Due: {{ $snapshot['due_date'] ?? '—' }}</p></div>
            </div>
            @if ($bill->issue_status === 'CANCELLED')<p class="text-red-700 font-bold">CANCELLED — historical record, not payable.</p>@endif
            <div class="grid sm:grid-cols-2 gap-4 text-sm">
                <div><p class="text-slate-500">Owner at issuance</p><p class="font-semibold">{{ $bill->owner_snapshot['full_name'] ?? '—' }}</p><p>{{ $bill->address_snapshot['service_address'] ?? '—' }}</p><p>Meter {{ $bill->meter_number }} · Ownership {{ $bill->ownership_version }}</p></div>
                <div><p class="text-slate-500">Billing period</p><p class="font-semibold">{{ $bill->billing_period->format('F Y') }}</p><p>{{ $bill->classification_snapshot['name'] ?? '—' }}</p><p>{{ $bill->tariff_snapshot['name'] ?? '—' }} · Version {{ $bill->tariff_snapshot['version'] ?? '—' }}</p></div>
            </div>
            <div><h2 class="font-semibold mb-2">Meter Reading Evidence</h2><div class="overflow-x-auto"><table class="aq-table"><thead><tr><th>Meter</th><th>Observed</th><th>Previous</th><th>Current</th><th>Consumption (m³)</th></tr></thead><tbody>
                @foreach ($bill->reading_breakdown ?? [] as $row)<tr><td>{{ $row['meter_number'] ?? '—' }}</td><td>{{ $row['reading_date'] ?? '—' }}</td><td>{{ $row['previous_reading'] ?? '—' }}</td><td>{{ $row['current_reading'] ?? '—' }}</td><td>{{ $row['consumption'] ?? '—' }}</td></tr>@endforeach
            </tbody></table></div></div>
            <div><h2 class="font-semibold mb-2">Progressive Charges</h2><p class="text-sm text-slate-500">Previous same-month consumption: {{ $bill->tariff_snapshot['previously_consumed'] ?? '0.000' }} m³</p><div class="overflow-x-auto"><table class="aq-table"><thead><tr><th>Tier</th><th>Quantity</th><th>Rate</th><th>Original Charge</th></tr></thead><tbody>
                @foreach ($snapshot['rates'] ?? [] as $row)<tr><td>{{ $row['tier_order'] }}</td><td>{{ $row['quantity'] }}</td><td>₱{{ $row['rate'] }}</td><td>₱{{ $row['display_charge'] }}</td></tr>@endforeach
            </tbody></table></div></div>
            <div class="text-right border-t pt-4"><p class="text-sm text-slate-500">Original amount</p><p class="font-bold text-2xl">₱{{ $bill->total_amount }}</p></div>
        </section>
        <section class="aq-card p-5 no-print space-y-2">
            <h2 class="font-semibold">Current Financial Status (not part of original bill)</h2>
            @if ($balance['effective'])
                <p>Adjusted payable: ₱{{ $balance['adjusted_payable'] }}</p>
                <p>Effective settlement: ₱{{ $balance['effective_settlement'] }}</p>
                <p>Outstanding: ₱{{ $balance['outstanding_balance'] }}</p>
                <p>Settlement: {{ ucwords(strtolower(str_replace('_',' ',$balance['settlement_status']))) }}</p>
            @else <p>This bill is not currently payable.</p> @endif
        </section>
        @if ($balance['effective'] && (auth()->user()->isTreasurer() || auth()->user()->isCollector()))
            <section class="aq-card p-5 no-print space-y-3">
                <h2 class="font-semibold">Request Billing Correction</h2>
                <p class="text-sm text-slate-500">Requests require administrator approval and execution. The original bill remains unchanged.</p>
                <form method="POST" action="{{ route('bills.corrections.store', $bill) }}" class="space-y-3">
                    @csrf
                    <div><label for="action" class="aq-label">Correction type</label><select class="aq-input" id="action" name="action"><option value="adjust">Adjust payable amount</option><option value="cancel">Cancel invalid bill</option></select></div>
                    <div><label for="corrected_payable" class="aq-label">Corrected payable (for adjustments only)</label><input id="corrected_payable" name="corrected_payable" class="aq-input" type="number" min="0" step="0.01" value="{{ old('corrected_payable') }}"></div>
                    <div><label for="reason" class="aq-label">Reason</label><textarea class="aq-input" name="reason" id="reason" required minlength="5" maxlength="1000">{{ old('reason') }}</textarea></div>
                    <button class="aq-button-primary">Submit Correction Request</button>
                </form>
            </section>
        @endif
    </div>
</x-app-layout>
