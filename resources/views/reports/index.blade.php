<x-app-layout>
    @include('reports.partials.presentation')
    <div class="aq-financial-reports w-full max-w-none space-y-4">
        <div>
            <h1 class="aq-page-title">Reports and Analytics</h1>
            <p class="aq-page-description">{{ $collectorOnly ? 'My collections and reconciliation records' : 'Financial performance and transaction evidence' }}</p>
        </div>
        <nav aria-label="Report categories" class="aq-financial-tabs flex flex-wrap gap-x-4 gap-y-1 border-b border-slate-200">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('reports.index', ['tab' => $key]) }}" @if ($activeTab === $key) aria-current="page" @endif @class(['border-b-2 px-1 py-2.5 text-xs font-medium', 'border-aquora-600 text-aquora-800' => $activeTab === $key, 'border-transparent text-slate-500' => $activeTab !== $key])>{{ $label }}</a>
            @endforeach
        </nav>
        @if ($errors->any())
            <div role="alert" class="rounded-lg bg-red-50 p-3 text-red-800">
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @include('reports.partials.filters')
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-xs text-slate-600">All amounts in PHP. Dates use Asia/Manila.</span>
            <div class="aq-financial-actions flex flex-wrap gap-2">
                @unless ($collectorOnly)<a class="aq-button-secondary" href="{{ route('operational-reports.index') }}">Operational Reports</a>@endunless
                <a class="aq-button-secondary" href="{{ route('reports.export', $query) }}">Export CSV</a>
                <a class="aq-button-secondary" href="{{ route('reports.print', $query) }}" target="_blank" rel="noopener">Print Report</a>
            </div>
        </div>
        @if ($activeTab === 'reconciliation')
            <p class="text-xs text-slate-600">CSV exports remittance channel rows, or payment records when Not Submitted is selected. Print includes all displayed tables.</p>
        @endif
        @include('reports.partials.results')
    </div>
</x-app-layout>
