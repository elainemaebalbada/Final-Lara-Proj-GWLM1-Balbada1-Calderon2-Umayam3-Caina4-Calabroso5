<section class="aq-card overflow-hidden">
    <h2 class="aq-financial-heading">Report Filters</h2>
    <x-compact-filters>
    <form method="GET" action="{{ route('reports.index') }}" class="aq-filters aq-filters--financial">
        <input type="hidden" name="tab" value="{{ $activeTab }}">
        @if ($activeTab !== 'aging')
            <label class="aq-label">From<input class="aq-input" type="date" name="from" value="{{ $from }}" required max="{{ now('Asia/Manila')->toDateString() }}"></label>
            <label class="aq-label">To<input class="aq-input" type="date" name="through" value="{{ $through }}" required max="{{ now('Asia/Manila')->toDateString() }}"></label>
        @endif
        <label class="aq-label">As of Date (optional)<input class="aq-input" type="date" name="as_of_date" value="{{ $asOf }}" max="{{ now('Asia/Manila')->toDateString() }}"></label>
        @if ($activeTab === 'collections')
            <label class="aq-label">Group By<select name="group" class="aq-input">@foreach (['daily'=>'Day','monthly'=>'Month','annual'=>'Year'] as $value=>$label)<option value="{{ $value }}" @selected($group === $value)>{{ $label }}</option>@endforeach</select></label>
        @endif
        @foreach (['collector_id'=>'Collector ID','classification_id'=>'Classification ID','meter_number'=>'Meter Number (exact)','owner'=>'Owner Name (exact)'] as $field=>$label)
            @if (in_array($field, $fields, true) && !($collectorOnly && $field === 'collector_id'))
                <label class="aq-label">{{ $label }}<input class="aq-input" name="filters[{{ $field }}]" value="{{ $filters[$field] ?? '' }}" maxlength="{{ str_ends_with($field, '_id') ? 18 : 150 }}" @if(str_ends_with($field,'_id')) inputmode="numeric" pattern="[1-9][0-9]*" @endif></label>
            @endif
        @endforeach
        @if (in_array('payment_method', $fields, true))
            <label class="aq-label">Payment Channel<select class="aq-input" name="filters[payment_method]"><option value="">All</option>@foreach (['CASH'=>'Cash','EWALLET'=>'E-wallet','BANK_TRANSFER'=>'Bank Transfer'] as $value=>$label)<option value="{{ $value }}" @selected(($filters['payment_method'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></label>
        @endif
        @if ($statuses)
            <label class="aq-label">Status<select class="aq-input" name="filters[status]"><option value="">All</option>@foreach ($statuses as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ str($status)->replace('_',' ')->title() }}</option>@endforeach</select></label>
        @endif
        <div class="aq-filter-actions"><button class="aq-button-primary">Apply Filters</button><a href="{{ route('reports.index', ['tab' => $activeTab]) }}" class="aq-button-secondary">Reset</a></div>
    </form>
    </x-compact-filters>
</section>
