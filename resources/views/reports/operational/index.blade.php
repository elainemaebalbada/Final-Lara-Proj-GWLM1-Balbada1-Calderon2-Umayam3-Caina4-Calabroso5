<x-app-layout>
    <div class="w-full max-w-none space-y-4">
        <div>
            <h1 class="aq-page-title">Operational Reports</h1>
            <p class="aq-page-description">{{ $own ? 'My recorded readings and reported meter issues' : 'Water service records and operational activity' }}</p>
        </div>
        <nav aria-label="Operational report categories" class="flex flex-wrap gap-5 border-b border-slate-200">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('operational-reports.index', ['tab'=>$key]) }}" @if ($tab === $key) aria-current="page" @endif @class(['border-b-2 px-1 py-3 text-sm font-medium','border-aquora-600 text-aquora-800'=>$tab === $key,'border-transparent text-slate-500'=>$tab !== $key])>{{ $label }}</a>
            @endforeach
        </nav>
        @if ($errors->any())
            <div role="alert" class="rounded-lg bg-red-50 p-3 text-red-800">
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <section class="aq-card p-4">
            <form method="GET" action="{{ route('operational-reports.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 items-end">
                <input type="hidden" name="tab" value="{{ $tab }}">
                @if ($dateReport)
                    <label class="aq-label">From<input class="aq-input" type="date" name="from" value="{{ $from }}" max="{{ now('Asia/Manila')->toDateString() }}" required></label>
                    <label class="aq-label">Through<input class="aq-input" type="date" name="through" value="{{ $through }}" max="{{ now('Asia/Manila')->toDateString() }}" required></label>
                @endif
                @foreach (['meter_number'=>'Exact meter number', 'connection_number'=>'Exact connection number', 'classification_id'=>'Classification ID', 'owner'=>'Exact owner name', 'action'=>'Exact action', 'entity_type'=>'Exact entity type', 'actor_id'=>'Employee ID'] as $key=>$label)
                    @if (in_array($key,$fields,true))
                        <label class="aq-label">{{ $label }}<input class="aq-input" name="filters[{{ $key }}]" value="{{ $filters[$key] ?? '' }}"></label>
                    @endif
                @endforeach
                @if ($statuses)
                    <label class="aq-label">Current status<select class="aq-input" name="filters[status]"><option value="">All</option>@foreach ($statuses as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ str($status)->replace('_',' ')->title() }}</option>@endforeach</select></label>
                @endif
                <div class="flex gap-2"><button class="aq-button-primary">Apply filters</button><a class="aq-button-secondary" href="{{ route('operational-reports.index',['tab'=>$tab]) }}">Reset</a></div>
            </form>
        </section>
        <div class="flex flex-wrap gap-2 justify-between items-center">
            <p class="text-sm text-slate-600">{{ count($rows) }} matching records. @if ($dateReport) Date range uses Manila calendar dates; displayed statuses are current. @else Current records, not historical snapshots. @endif</p>
            <div class="flex gap-2 flex-wrap">
                <a class="aq-button-secondary" href="{{ route('operational-reports.export',$query) }}">Export CSV</a>
                <a class="aq-button-secondary" href="{{ route('operational-reports.print',$query) }}" target="_blank" rel="noopener">Print report</a>
                @unless ($own)<a class="aq-button-secondary" href="{{ route('reports.index') }}">Financial reports</a>@endunless
            </div>
        </div>
        @include('reports.partials.table',['heading'=>$tabs[$tab],'columns'=>$columns,'rows'=>$rows])
    </div>
</x-app-layout>
