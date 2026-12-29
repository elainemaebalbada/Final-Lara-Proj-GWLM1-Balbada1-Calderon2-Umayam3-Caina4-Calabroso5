<x-app-layout>
    @push('styles')
        <style>
            #main-content .aq-bill-page { max-width: 860px; margin-inline: auto; }
            #main-content .aq-bill-sheet { color: #1e293b; font-size: 12px; line-height: 1.5; }
            #main-content .aq-bill-sheet .aq-bill-section-title {
                margin-bottom: 8px; font-size: 13px; font-weight: 600; color: #134e4a;
            }
            #main-content .aq-bill-sheet .aq-bill-table :is(th, td) {
                padding: 9px 12px; font-size: 11px; line-height: 1.45;
                text-align: left; vertical-align: middle;
            }
            #main-content .aq-bill-sheet .aq-bill-table .aq-bill-number {
                text-align: right; font-variant-numeric: tabular-nums;
            }
            #main-content .aq-bill-sheet .aq-bill-table th { white-space: normal; }
            #main-content .aq-bill-sheet .aq-bill-total {
                background-color: #e8f4f0; border: 1px solid #c4ddd5; color: #134e4a;
            }
            #main-content .aq-bill-page .aq-bill-panel-heading {
                background: #cce3df; border-bottom: 1px solid #b8d3ce;
            }
            @media print {
                @page { size: A4 portrait; margin: 12mm; }
                #main-content, #aquora-shell { width: 100% !important; max-width: none !important; margin: 0 !important; padding: 0 !important; min-height: 0 !important; }
                #main-content .aq-bill-page { width: 100%; max-width: none; margin: 0; }
                #main-content .aq-bill-sheet { padding: 0 !important; border: 0 !important; border-radius: 0 !important; margin: 0 !important; box-shadow: none !important; font-size: 10pt; }
                #main-content .aq-bill-sheet .aq-bill-table-wrap { overflow: visible !important; }
                #main-content .aq-bill-sheet .aq-bill-table { width: 100%; border-collapse: collapse; table-layout: auto; }
                #main-content .aq-bill-sheet .aq-bill-table :is(th, td) { padding: 6px 8px; border-bottom: 1px solid #d4dfda; font-size: 9pt; }
                #main-content .aq-bill-sheet .aq-bill-table th { background: #e8f4f0; color: #134e4a; }
                #main-content .aq-bill-sheet .aq-bill-section-title { break-after: avoid; }
                #main-content .aq-bill-sheet .aq-bill-total,
                #main-content .aq-bill-sheet header,
                #main-content .aq-bill-sheet tr { break-inside: avoid; }
                #main-content .aq-bill-sheet .aq-bill-info { grid-template-columns: repeat(2, minmax(0, 1fr)); }
                #main-content .aq-bill-sheet { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                #main-content .aq-bill-page .no-print { display: none !important; }
            }
        </style>
    @endpush

    <div class="aq-bill-page space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 no-print">
            <x-detail-back :href="route('bills.index')">Back to Bill Directory</x-detail-back>
            <button type="button" onclick="window.print()" class="aq-button-primary !min-h-[36px] !px-3 !py-2 !text-xs">Print Original Bill</button>
        </div>

        <article class="aq-card aq-bill-sheet overflow-hidden p-4 sm:p-6">
            <header class="flex flex-wrap justify-between gap-4 border-b border-slate-200 pb-4">
                <div>
                    <img src="{{ asset('images/aquora-logo-dark.png') }}" alt="AQUORA" class="h-9 w-auto max-w-full object-contain">
                    <p class="mt-1 text-[10px] text-slate-500">Community Water Billing and Management System</p>
                    <h1 class="mt-4 text-xl font-bold text-aquora-900">Water Bill</h1>
                    <p class="mt-1 font-semibold text-slate-700">{{ $bill->number }}</p>
                </div>
                <div class="space-y-1 sm:text-right">
                    <x-status-badge :status="$bill->issue_status" />
                    <p><span class="text-slate-500">Original issue:</span> {{ $snapshot['issue_date'] ?? '—' }}</p>
                    <p><span class="text-slate-500">Due:</span> <span class="font-semibold">{{ $snapshot['due_date'] ?? '—' }}</span></p>
                </div>
            </header>
            @if ($bill->issue_status === 'CANCELLED')
                <p class="mt-4 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-red-700 font-bold">CANCELLED — historical record, not payable.</p>
            @endif

            <div class="aq-bill-info my-4 grid gap-4 rounded-lg border border-slate-200 bg-slate-50 p-3 sm:grid-cols-2">
                <div class="min-w-0 space-y-1">
                    <p class="text-[11px] font-medium text-slate-500">Owner at issuance</p>
                    <p class="break-words font-semibold text-slate-900">{{ $bill->owner_snapshot['full_name'] ?? '—' }}</p>
                    <p class="break-words">{{ $bill->address_snapshot['service_address'] ?? '—' }}</p>
                    <p>Meter {{ $bill->meter_number }} · Ownership {{ $bill->ownership_version }}</p>
                </div>
                <div class="min-w-0 space-y-1">
                    <p class="text-[11px] font-medium text-slate-500">Billing period</p>
                    <p class="font-semibold text-slate-900">{{ $bill->billing_period->format('F Y') }}</p>
                    <p>{{ $bill->classification_snapshot['name'] ?? '—' }}</p>
                    <p class="break-words">{{ $bill->tariff_snapshot['name'] ?? '—' }} · Version {{ $bill->tariff_snapshot['version'] ?? '—' }}</p>
                </div>
            </div>

            <section class="mb-5">
                <h2 class="aq-bill-section-title">Meter Reading Evidence</h2>
                <div class="aq-bill-table-wrap overflow-x-auto rounded-md border border-slate-200">
                    <table class="aq-table aq-bill-table">
                        <thead><tr><th>Meter</th><th>Observed</th><th class="aq-bill-number">Previous (<span class="normal-case">m³</span>)</th><th class="aq-bill-number">Current (<span class="normal-case">m³</span>)</th><th class="aq-bill-number">Consumption (<span class="normal-case">m³</span>)</th></tr></thead>
                        <tbody>
                            @foreach ($bill->reading_breakdown ?? [] as $row)
                                <tr><td>{{ $row['meter_number'] ?? '—' }}</td><td>{{ $row['reading_date'] ?? '—' }}</td><td class="aq-bill-number">{{ $row['previous_reading'] ?? '—' }}</td><td class="aq-bill-number">{{ $row['current_reading'] ?? '—' }}</td><td class="aq-bill-number">{{ $row['consumption'] ?? '—' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="mb-4">
                <h2 class="aq-bill-section-title">Progressive Charges</h2>
                <p class="mb-2 text-[11px] text-slate-500">Previous same-month consumption: {{ $bill->tariff_snapshot['previously_consumed'] ?? '0.000' }} m³</p>
                <div class="aq-bill-table-wrap overflow-x-auto rounded-md border border-slate-200">
                    <table class="aq-table aq-bill-table">
                        <thead><tr><th>Tier</th><th class="aq-bill-number">Quantity (<span class="normal-case">m³</span>)</th><th class="aq-bill-number">Rate (₱/<span class="normal-case">m³</span>)</th><th class="aq-bill-number">Original Charge</th></tr></thead>
                        <tbody>
                            @foreach ($snapshot['rates'] ?? [] as $row)
                                <tr><td>{{ $row['tier_order'] }}</td><td class="aq-bill-number">{{ $row['quantity'] }}</td><td class="aq-bill-number">₱{{ $row['rate'] }}</td><td class="aq-bill-number">₱{{ $row['display_charge'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="aq-bill-total flex flex-wrap items-center justify-between gap-2 rounded-lg px-4 py-3">
                <p class="font-semibold">Original amount</p>
                <p class="text-xl font-bold tabular-nums">₱{{ $bill->total_amount }}</p>
            </div>
        </article>

        <section class="aq-card no-print overflow-hidden text-xs">
            <div class="aq-bill-panel-heading px-4 py-3">
                <h2 class="text-sm font-semibold text-slate-900">Current Financial Status</h2>
                <p class="mt-0.5 text-xs text-slate-600">Not part of original bill</p>
            </div>
            @if ($balance['effective'])
                <dl class="grid grid-cols-2 gap-4 p-4 sm:grid-cols-4">
                    <div><dt class="mb-1 text-slate-500">Adjusted payable</dt><dd class="font-semibold tabular-nums">₱{{ $balance['adjusted_payable'] }}</dd></div>
                    <div><dt class="mb-1 text-slate-500">Effective settlement</dt><dd class="font-semibold tabular-nums">₱{{ $balance['effective_settlement'] }}</dd></div>
                    <div><dt class="mb-1 text-slate-500">Outstanding</dt><dd class="font-semibold tabular-nums">₱{{ $balance['outstanding_balance'] }}</dd></div>
                    <div><dt class="mb-1 text-slate-500">Settlement</dt><dd><x-status-badge :status="$balance['settlement_status']" /></dd></div>
                </dl>
            @else <p class="p-4 text-slate-600">This bill is not currently payable.</p> @endif
        </section>

        @if ($balance['effective'] && (auth()->user()->isTreasurer() || auth()->user()->isCollector()))
            <section class="aq-card no-print overflow-hidden">
                <h2 class="aq-bill-panel-heading px-4 py-3 text-sm font-semibold">Request Billing Correction</h2>
                <div class="space-y-3 p-4">
                    <p class="text-xs text-slate-500">Requests require administrator approval and execution. The original bill remains unchanged.</p>
                    <form method="POST" action="{{ route('bills.corrections.store', $bill) }}" class="space-y-3">
                        @csrf
                        <div><label for="action" class="aq-label">Correction type</label><select class="aq-input" id="action" name="action"><option value="adjust">Adjust payable amount</option><option value="cancel">Cancel invalid bill</option></select></div>
                        <div><label for="corrected_payable" class="aq-label">Corrected payable (for adjustments only)</label><input id="corrected_payable" name="corrected_payable" class="aq-input" type="number" min="0" step="0.01" value="{{ old('corrected_payable') }}"></div>
                        <div><label for="reason" class="aq-label">Reason</label><textarea class="aq-input" name="reason" id="reason" required minlength="5" maxlength="1000">{{ old('reason') }}</textarea></div>
                        <button class="aq-button-primary">Submit Correction Request</button>
                    </form>
                </div>
            </section>
        @endif
    </div>
</x-app-layout>
