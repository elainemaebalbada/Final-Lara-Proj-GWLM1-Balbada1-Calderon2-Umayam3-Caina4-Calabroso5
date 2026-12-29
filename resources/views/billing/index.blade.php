<x-app-layout>
    @push('styles')
        <style>
            #main-content .aq-billing-workspace .aq-billing-tabs a { font-size: 12px; line-height: 18px; }
            #main-content .aq-billing-workspace .aq-billing-heading {
                background: #cce3df; border-bottom: 1px solid #b8d3ce;
                color: #0f172a; font-size: 15px; line-height: 22px;
            }
            #main-content .aq-billing-workspace .aq-bill-view-link { text-decoration: none; white-space: nowrap; }
            #main-content .aq-billing-workspace .aq-bill-view-link:hover { color: #134e4a; }
            #main-content .aq-billing-workspace .aq-billing-table :is(th, td) { text-align: left; }
            @container (min-width: 720px) {
                .aq-filters.aq-filters--billing-directory { grid-template-columns: repeat(3, minmax(0, 1fr)); }
                .aq-filters.aq-filters--billing-generation { grid-template-columns: 1fr 1fr auto; }
            }
            @container (min-width: 1120px) {
                .aq-filters.aq-filters--billing-directory {
                    grid-template-columns: minmax(0, 1.5fr) repeat(4, minmax(0, 1fr)) auto;
                }
            }
        </style>
    @endpush
    <div class="aq-billing-workspace w-full min-w-0 max-w-none space-y-4">
        <div>
            <h1 class="aq-page-title">Billing</h1>
            <p class="aq-page-description">Manage water bills, billing periods and outstanding balances.</p>
        </div>
        <nav aria-label="Billing sections" class="aq-billing-tabs flex flex-wrap gap-x-4 gap-y-1 border-b border-slate-200">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('bills.index', ['tab' => $key]) }}" @if ($activeTab === $key) aria-current="page" @endif
                   @class(['border-b-2 px-1 py-2.5 text-xs font-medium', 'border-aquora-600 text-aquora-800' => $activeTab === $key, 'border-transparent text-slate-500' => $activeTab !== $key])>{{ $label }}</a>
            @endforeach
        </nav>
        @if ($activeTab === 'directory')
            <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
                <x-stat-card label="Total Bills" :value="$bills->total()" description="Filtered records"/>
                <x-stat-card label="Issued Bills" :value="$issued" description="Effective bills"/>
                <x-stat-card label="Outstanding Balance" :value="'₱'.$outstanding" description="Filtered effective bills"/>
                <x-stat-card label="Overdue Bills" :value="$overdue" description="Unsettled past due"/>
            </div>
            <section class="aq-card overflow-hidden">
                <h2 class="aq-billing-heading px-4 py-3 font-semibold">Search and Filters</h2>
                <x-compact-filters>
                    <form method="GET" action="{{ route('bills.index') }}" class="aq-filters aq-filters--billing-directory">
                        <div><label for="search" class="aq-label">Search</label><input id="search" name="search" type="search" value="{{ $filters['search'] ?? '' }}" placeholder="Bill, meter, owner" class="aq-input"></div>
                        <div><label for="billing_period" class="aq-label">Billing Period</label><input id="billing_period" name="billing_period" type="month" value="{{ $filters['billing_period'] ?? '' }}" class="aq-input"></div>
                        @foreach (['issue_status' => ['Issue Status', ['DRAFT'=>'Draft','ISSUED'=>'Issued','CANCELLED'=>'Cancelled']], 'settlement' => ['Settlement', ['UNPAID'=>'Unpaid','PARTIALLY_PAID'=>'Partially Paid','PAID'=>'Paid']], 'bill_type' => ['Bill Type', ['REGULAR'=>'Regular','CATCH_UP'=>'Catch-up','FINAL'=>'Final','OWNERSHIP_SEGMENT'=>'Ownership Segment']]] as $name => [$label, $options])
                            <div><label for="{{ $name }}" class="aq-label">{{ $label }}</label><select id="{{ $name }}" name="{{ $name }}" class="aq-input"><option value="">All</option>@foreach ($options as $value => $text)<option value="{{ $value }}" @selected(($filters[$name] ?? '') === $value)>{{ $text }}</option>@endforeach</select></div>
                        @endforeach
                        <div class="aq-filter-actions"><button class="aq-button-primary">Apply Filters</button><a href="{{ route('bills.index') }}" class="aq-button-secondary">Reset</a></div>
                    </form>
                </x-compact-filters>
            </section>
            <section class="aq-card overflow-hidden">
                <h2 class="aq-billing-heading px-4 py-3 font-semibold">Bill Directory</h2>
                <div class="overflow-x-auto">
                    <table class="aq-table aq-billing-table"><thead><tr>@foreach (['Bill Number','Meter / Owner','Period','Original Amount','Outstanding','Due Date','Issue Status','Settlement','Actions'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                        <tbody>@forelse ($bills as $row)
                            <tr>
                                <td class="font-semibold whitespace-nowrap">{{ $row['bill']->number }}</td>
                                <td><div>{{ $row['bill']->meter_number }}</div><div class="text-xs text-slate-500">{{ $row['bill']->owner_snapshot['full_name'] ?? '—' }}</div></td>
                                <td>{{ $row['bill']->billing_period->format('M Y') }}</td>
                                <td>₱{{ $row['bill']->total_amount }}</td>
                                <td>{{ $row['balance']['effective'] ? '₱'.$row['balance']['outstanding_balance'] : '—' }}</td>
                                <td>{{ $row['bill']->due_date?->format('M d, Y') ?? '—' }}</td>
                                <td><x-status-badge :status="$row['bill']->issue_status" /></td>
                                <td>@if ($row['balance']['effective'])<x-status-badge :status="$row['balance']['settlement_status']" />@else — @endif @if ($row['balance']['is_overdue'])<x-status-badge status="OVERDUE" />@endif</td>
                                <td><a href="{{ route('bills.show', $row['bill']) }}" class="aq-bill-view-link font-semibold text-aquora-700 no-underline hover:no-underline">View bill</a></td>
                            </tr>
                        @empty <tr><td colspan="9" class="text-center py-8 text-slate-500">No bills match your filters.</td></tr> @endforelse</tbody>
                    </table>
                </div>
                <div class="p-4">{{ $bills->links() }}</div>
            </section>
        @else
            <section class="aq-card overflow-hidden">
                <h2 class="aq-billing-heading px-4 py-3 font-semibold">Bill Generation</h2>
                @if ($isAdmin)<p class="mx-4 mt-3 rounded-lg bg-amber-50 text-amber-800 px-3 py-2 text-xs leading-5">Administrator bill generation requires an authorized override and a recorded reason.</p>@endif
                <x-compact-filters>
                <form method="GET" action="{{ route('bills.index') }}" class="aq-filters aq-filters--billing-generation">
                    <input type="hidden" name="tab" value="generation">
                    <div><label for="generation_period" class="aq-label">Billing Period</label><input required type="month" name="generation_period" id="generation_period" class="aq-input" value="{{ $period }}" max="{{ now('Asia/Manila')->format('Y-m') }}"></div>
                    <div><label for="service_connection_id" class="aq-label">Service Connection</label><select name="service_connection_id" id="service_connection_id" class="aq-input"><option value="">All connections</option>@foreach ($connections as $connection)<option value="{{ $connection->id }}" @selected($connectionId === $connection->id)>{{ $connection->connection_number }}</option>@endforeach</select></div>
                    <div class="aq-filter-actions"><button class="aq-button-primary">Preview Bills</button></div>
                </form>
                </x-compact-filters>
            </section>
            <section class="aq-card overflow-hidden">
                <h2 class="aq-billing-heading px-4 py-3 font-semibold">Bill Preview</h2>
                @if ($preview === null)
                    <p class="p-4 text-xs text-slate-500">Choose a billing period to preview eligible readings.</p>
                @else
                    <form method="POST" action="{{ route('bills.issue') }}">
                        @csrf
                        <input type="hidden" name="generation_period" value="{{ $period }}">
                        <input type="hidden" name="service_connection_id" value="{{ $connectionId }}">
                        <p class="px-4 py-3 text-xs text-slate-600">{{ count($preview['eligible']) }} eligible · {{ count($preview['excluded']) }} excluded. Select up to 100 bills per submission.</p>
                        <div class="overflow-x-auto">
                            <table class="aq-table aq-billing-table"><thead><tr>@foreach (['Select','Meter','Owner','Classification','Coverage','Consumption (m³)','Amount','Due Date'] as $label)<th>@if ($label === 'Consumption (m³)')Consumption (<span class="normal-case">m³</span>)@else{{ $label }}@endif</th>@endforeach</tr></thead>
                                <tbody>@forelse ($preview['eligible'] as $row)
                                    <tr><td><input type="checkbox" name="selections[{{ $row['reading_id'] }}]" value="{{ $row['fingerprint'] }}" aria-label="Select reading {{ $row['reading_id'] }}"></td><td>{{ $row['meter_number'] }}</td><td>{{ $row['owner_name'] }}</td><td>{{ $row['classification'] }}</td><td>{{ implode(', ', $row['covered_periods']) }}</td><td>{{ $row['consumption'] }}</td><td>₱{{ $row['total_amount'] }}</td><td>{{ $row['due_date'] }}</td></tr>
                                @empty <tr><td colspan="8" class="text-center py-6 text-slate-500">No eligible readings for this selection.</td></tr> @endforelse</tbody>
                            </table>
                        </div>
                        <div class="p-4 space-y-3">
                            @if ($isAdmin)<div><label for="override_reason" class="aq-label">Override Reason</label><textarea id="override_reason" name="override_reason" class="aq-input" minlength="5" maxlength="1000" required>{{ old('override_reason') }}</textarea></div>@endif
                            <button class="aq-button-primary" @disabled(empty($preview['eligible']))>Issue Selected Bills</button>
                        </div>
                    </form>
                    @if (count($preview['excluded']))
                        <div class="border-t p-4"><h3 class="font-semibold text-sm">Excluded Readings</h3><ul class="mt-2 space-y-1 text-sm text-slate-600">@foreach ($preview['excluded'] as $row)<li>Meter {{ $row['meter_number'] }} · Reading #{{ $row['reading_id'] }} — {{ $row['reason'] }}</li>@endforeach</ul></div>
                    @endif
                @endif
                @if ($preview === null && $isAdmin)<div class="px-4 pb-4 text-xs text-slate-500">Override Reason is required when issuing bills.</div>@endif
            </section>
        @endif
    </div>
</x-app-layout>
