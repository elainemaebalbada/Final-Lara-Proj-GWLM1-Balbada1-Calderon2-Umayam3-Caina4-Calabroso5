<x-app-layout>

    @push('styles')
        <style>
            .aq-report-table {
                container-type: inline-size;
            }

            .aq-filters.aq-filters--reports-collections,
            .aq-filters.aq-filters--reports-reconciliation,
            .aq-filters.aq-filters--reports-cutoff {
                min-width: 0;
                padding: 12px 16px;
                gap: 10px;
                align-items: end;
            }

            @container (min-width: 540px) {
                .aq-filters.aq-filters--reports-collections,
                .aq-filters.aq-filters--reports-reconciliation {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }

                .aq-filters.aq-filters--reports-cutoff {
                    grid-template-columns: minmax(0, 220px) auto;
                }
            }

            @container (min-width: 720px) {
                .aq-filters.aq-filters--reports-collections,
                .aq-filters.aq-filters--reports-reconciliation {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }
            }

            @container (min-width: 900px) {
                .aq-filters.aq-filters--reports-collections {
                    grid-template-columns:
                        minmax(115px, 1fr)
                        minmax(115px, 1fr)
                        minmax(115px, 1.25fr)
                        minmax(115px, 1.2fr)
                        minmax(90px, .85fr)
                        auto;
                }

                .aq-filters.aq-filters--reports-reconciliation {
                    grid-template-columns:
                        minmax(115px, 1fr)
                        minmax(115px, 1fr)
                        minmax(115px, 1.4fr)
                        minmax(115px, 1.4fr)
                        auto;
                }

                .aq-filters--reports-collections .aq-filter-actions,
                .aq-filters--reports-reconciliation .aq-filter-actions {
                    grid-column: auto;
                }
            }

            @container (max-width: 760px) {
                .aq-report-table thead {
                    display: none;
                }
            }
        </style>
    @endpush

    <div class="w-full max-w-none space-y-4">

        {{-- Page heading --}}
        <div class="flex flex-col gap-3
                    sm:flex-row sm:items-end sm:justify-between">

            <div>
                <h1 class="aq-page-title">
                    Reports and Analytics
                </h1>

                <p class="mt-1 text-sm text-slate-500">
                    Review financial performance, collections,
                    outstanding balances and reconciliation.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">

                <button type="button"
                        class="aq-button-secondary"
                        disabled
                        title="Financial data integration pending">
                    Print Report
                </button>

                <button type="button"
                        class="aq-button-primary"
                        disabled
                        title="Financial data integration pending">
                    Export CSV
                </button>

            </div>

        </div>

        {{-- Report categories --}}
        <nav aria-label="Report categories"
             class="flex flex-wrap gap-x-5 gap-y-1
                    border-b border-slate-200">

            @foreach ($tabs as $key => $tab)

                <a href="{{ route('reports.index', ['tab' => $key]) }}"
                   @if ($activeTab === $key)
                       aria-current="page"
                   @endif
                   class="border-b-2 px-1 py-2.5 text-xs
                          transition-colors
                          {{ $activeTab === $key
                              ? 'border-aquora-600 font-semibold text-aquora-700'
                              : 'border-transparent font-medium text-slate-500 hover:text-aquora-700' }}">

                    {{ $tab['label'] }}

                </a>

            @endforeach

        </nav>

        {{-- Integration status --}}
        @unless ($dataAvailable)

            <div role="status"
                 class="rounded-lg border border-amber-200
                        bg-amber-50 px-4 py-3
                        text-xs text-amber-800">

                <span class="font-semibold">
                    Financial data integration pending.
                </span>

                Reports and exports will be available once
                the corresponding modules are connected.

            </div>

        @endunless

        {{-- Summary cards --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">

            @foreach ($report['metrics'] as $metric)

                <x-stat-card
                    :label="$metric"
                    value="—"
                    description="Data not yet available"
                />

            @endforeach

        </div>

        @php
            $sharedReportFilters = count($report['tables']) !== 1;
        @endphp

        {{-- Shared filters for reports with multiple tables --}}
        @if ($sharedReportFilters)

            <section class="aq-card overflow-hidden">

                <div class="border-b border-slate-200 px-4 py-3 sm:px-5">

                    <h2 class="text-base font-semibold text-slate-900">
                        Search and Filters
                    </h2>

                    <p class="mt-1 text-xs text-slate-500">
                        Filters apply to all tables in this report.
                    </p>

                </div>

                @include('reports.partials.filters')

            </section>

        @endif

        {{-- Report records --}}
        @foreach ($report['tables'] as $title => $columns)

            <section class="aq-card overflow-hidden">

                {{-- Table heading --}}
                <div class="flex flex-col gap-1
                            border-b border-slate-200
                            px-4 py-3
                            sm:flex-row sm:items-center
                            sm:justify-between sm:px-5">

                    <div>

                        <h2 class="text-base font-semibold
                                   text-slate-900">
                            {{ $title }}
                        </h2>

                        <p class="mt-1 text-xs text-slate-500">
                            Report data unavailable
                        </p>

                    </div>

                    <span class="text-[11px] text-slate-500">
                        Awaiting integration
                    </span>

                </div>

                {{-- Integrated filters for a single-table report --}}
                @unless ($sharedReportFilters)
                    @include('reports.partials.filters')
                @endunless

                {{-- Table --}}
                <div class="aq-report-table w-full
                            overflow-x-auto">

                    <table class="aq-workspace-table w-full divide-y
                                  divide-slate-200">

                        <thead class="bg-slate-50">

                            <tr class="text-left text-[11px]
                                       font-semibold uppercase
                                       tracking-wide
                                       text-slate-600">

                                @foreach ($columns as $column)

                                    <th scope="col"
                                        class="whitespace-nowrap
                                               px-4 py-3">

                                        {{ $column }}

                                    </th>

                                @endforeach

                            </tr>

                        </thead>

                        <tbody class="divide-y
                                      divide-slate-200 bg-white">

                            <tr>

                                <td colspan="{{ count($columns) }}"
                                    class="px-5 py-8 text-center">

                                    <p class="text-xs font-medium
                                              text-slate-600">

                                        No report data available.

                                    </p>

                                </td>

                            </tr>

                        </tbody>

                    </table>

                </div>

            </section>

        @endforeach

    </div>

</x-app-layout>
