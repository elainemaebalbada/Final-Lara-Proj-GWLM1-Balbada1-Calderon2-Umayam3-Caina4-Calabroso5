<x-app-layout>
    @push('styles')
        <style>
            @container (min-width: 540px) {
                .aq-filters--operational .aq-filter-actions { grid-column: 1 / -1; }
            }
            @container (min-width: 700px) {
                .aq-filters.aq-filters--operational[data-report-tab="connections"] {
                    grid-template-columns: repeat(2, minmax(0, 1fr)) auto;
                }
                .aq-filters--operational[data-report-tab="connections"] .aq-filter-actions { grid-column: auto; }
            }
            @container (min-width: 900px) {
                .aq-filters.aq-filters--operational:not([data-report-tab="connections"], [data-report-tab="audit"]) {
                    grid-template-columns: repeat(4, minmax(0, 1fr)) auto;
                }
                .aq-filters--operational:not([data-report-tab="connections"], [data-report-tab="audit"]) .aq-filter-actions { grid-column: auto; }
                .aq-filters.aq-filters--operational[data-report-tab="audit"] {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }
                .aq-filters--operational[data-report-tab="audit"] .aq-filter-actions { grid-column: auto; }
            }
            @container (min-width: 1000px) {
                .aq-filters.aq-filters--operational[data-report-tab="audit"] {
                    grid-template-columns: repeat(5, minmax(0, 1fr)) auto;
                }
            }
            #main-content .aq-operational-reports .aq-report-tabs a {
                font-size: 12px;
                line-height: 18px;
            }
            #main-content .aq-operational-reports .aq-operational-table :is(th, td) {
                text-align: left;
            }
            #main-content .aq-operational-reports .aq-operational-table td .aq-badge {
                font-size: 11px;
                line-height: 16px;
                padding: 2px 8px;
            }
            #main-content .aq-operational-reports .aq-operational-table td {
                overflow-wrap: anywhere;
            }
        </style>
    @endpush

    <div class="aq-operational-reports space-y-4">
        <x-page-heading
            title="Operational Reports"
            :description="$own ? 'My recorded readings and reported meter issues' : 'Water service records and operational activity'"
        >
            @unless ($own)
                <x-slot name="actions">
                    <a class="aq-button-secondary !min-h-[36px] !px-3 !py-2 !text-xs" href="{{ route('reports.index') }}">Financial reports</a>
                </x-slot>
            @endunless
        </x-page-heading>

        <nav aria-label="Operational report categories" class="aq-report-tabs flex flex-wrap gap-x-4 gap-y-1 border-b border-slate-200">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('operational-reports.index', ['tab'=>$key]) }}"
                   @if ($tab === $key) aria-current="page" @endif
                   @class(['border-b-2 px-1 py-2.5 text-xs font-medium transition-colors',
                       'border-aquora-600 text-aquora-800 font-semibold'=>$tab === $key,
                       'border-transparent text-slate-500 hover:text-aquora-800'=>$tab !== $key])>{{ $label }}</a>
            @endforeach
        </nav>

        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="aq-card overflow-hidden">
            <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">{{ $tabs[$tab] }}</h2>
                    <p class="mt-0.5 text-xs text-slate-600">{{ number_format(count($rows)) }} matching records.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a class="aq-button-secondary !min-h-[36px] !px-3 !py-2 !text-xs whitespace-nowrap" href="{{ route('operational-reports.export',$query) }}">Export CSV</a>
                    <a class="aq-button-secondary !min-h-[36px] !px-3 !py-2 !text-xs whitespace-nowrap" href="{{ route('operational-reports.print',$query) }}" target="_blank" rel="noopener">Print report</a>
                </div>
            </div>

            <x-compact-filters>
                <form method="GET" action="{{ route('operational-reports.index') }}" class="aq-filters aq-filters--operational" data-report-tab="{{ $tab }}">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    @if ($dateReport)
                        <div>
                            <label for="operational_from" class="aq-label">From</label>
                            <input id="operational_from" class="aq-input" type="date" name="from" value="{{ $from }}" max="{{ now('Asia/Manila')->toDateString() }}" required>
                        </div>
                        <div>
                            <label for="operational_through" class="aq-label">Through</label>
                            <input id="operational_through" class="aq-input" type="date" name="through" value="{{ $through }}" max="{{ now('Asia/Manila')->toDateString() }}" required>
                        </div>
                    @endif
                    @foreach (['meter_number'=>'Exact meter number', 'connection_number'=>'Exact connection number', 'classification_id'=>'Classification ID', 'owner'=>'Exact owner name', 'action'=>'Action', 'entity_type'=>'Module', 'actor_id'=>'Employee'] as $key=>$label)
                        @if (in_array($key,$fields,true))
                            <div>
                                <label for="operational_{{ $key }}" class="aq-label">{{ $label }}</label>
                                @if ($tab === 'audit')
                                    <select id="operational_{{ $key }}" class="aq-input" name="filters[{{ $key }}]">
                                        <option value="">All</option>
                                        @foreach ($auditOptions[$key] as $value => $optionLabel)
                                            <option value="{{ $value }}" @selected((string) ($filters[$key] ?? '') === (string) $value)>{{ $optionLabel }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <input id="operational_{{ $key }}" class="aq-input" name="filters[{{ $key }}]" value="{{ $filters[$key] ?? '' }}">
                                @endif
                            </div>
                        @endif
                    @endforeach
                    @if ($statuses)
                        <div>
                            <label for="operational_status" class="aq-label">Current status</label>
                            <select id="operational_status" class="aq-input" name="filters[status]">
                                <option value="">All</option>
                                @foreach ($statuses as $status)
                                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ str($status)->replace('_',' ')->title() }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="aq-filter-actions">
                        <button type="submit" class="aq-button-primary">Apply Filters</button>
                        <a class="aq-button-secondary" href="{{ route('operational-reports.index',['tab'=>$tab]) }}">Reset</a>
                    </div>
                </form>
            </x-compact-filters>

            <p class="border-t border-slate-100 px-4 py-2 text-xs text-slate-500 sm:px-5">
                @if ($tab === 'audit') Date range uses Manila calendar dates. Employee names are current; roles and designations are as recorded. @elseif ($dateReport) Date range uses Manila calendar dates; displayed statuses are current. @else Current records, not historical snapshots. @endif
            </p>

            @if ($tab === 'audit')
                @include('reports.operational.audit-table', ['printMode'=>false])
            @else
                @include('reports.operational.table', ['printMode'=>false])
            @endif
        </section>
    </div>
</x-app-layout>
