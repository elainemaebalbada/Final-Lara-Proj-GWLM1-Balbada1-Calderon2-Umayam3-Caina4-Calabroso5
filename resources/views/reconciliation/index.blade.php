<x-app-layout>

    @push('styles')
        <style>
            .aq-filters.aq-filters--remittances {
                grid-template-columns: minmax(0, 1fr);
                gap: 10px;
                padding: 12px 16px;
            }

            @container (min-width: 540px) {
                .aq-filters.aq-filters--remittances {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @container (min-width: 800px) {
                .aq-filters.aq-filters--remittances {
                    grid-template-columns:
                        minmax(0, 1.5fr)
                        minmax(0, 1fr)
                        minmax(0, 1fr)
                        minmax(0, 1fr)
                        auto;
                }
            }
        </style>
    @endpush

    <div class="mx-auto max-w-7xl space-y-4">

        {{-- Page heading --}}
        <div>
            <h1 class="aq-page-title">
                Reconciliation
            </h1>

            <p class="aq-page-description">
                @if ($isCollector)
                    Prepare and monitor your collection remittances.
                @elseif ($isAdmin)
                    Monitor collection remittances and reconciliation records.
                @else
                    Review and reconcile submitted collection remittances.
                @endif
            </p>
        </div>

        {{-- Role-specific navigation --}}
        <nav aria-label="Reconciliation sections"
             class="flex flex-wrap gap-5 border-b border-slate-200">

            @foreach ($tabs as $key => $label)
                <a href="{{ route('remittances.index', ['tab' => $key]) }}"
                   @if ($activeTab === $key)
                       aria-current="page"
                   @endif
                   @class([
                       'border-b-2 px-1 py-3 text-sm font-medium transition-colors',
                       'border-aquora-600 text-aquora-800' => $activeTab === $key,
                       'border-transparent text-slate-500 hover:text-aquora-800' => $activeTab !== $key,
                   ])>
                    {{ $label }}
                </a>
            @endforeach

        </nav>

        {{-- Integration status --}}
        @unless ($dataAvailable)
            <div class="rounded-lg border border-amber-200 bg-amber-50
                        px-4 py-2.5 text-xs text-amber-800"
                 role="status">

                Financial data integration pending.
                Remittance records and financial actions are not yet available.

            </div>
        @endunless

        {{-- Administrator oversight --}}
        @if ($isAdmin && $activeTab === 'verification')
            <p class="text-xs font-medium text-slate-500">
                Administrator oversight — read-only access.
            </p>
        @endif

        {{-- Summary cards --}}
        @php
            $metrics = match ($activeTab) {
                'preparation' => [
                    'Expected Total',
                    'Declared Total',
                    'Variance',
                ],
                'verification' => [
                    'Pending Verification',
                    'Under Review',
                    'Open Discrepancies',
                ],
                default => [
                    'Total Remittances',
                    'Reconciled',
                    'With Discrepancies',
                ],
            };
        @endphp

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">

            @foreach ($metrics as $metric)
                <div class="aq-card p-3 sm:p-4">

                    <p class="text-xs font-medium text-slate-500">
                        {{ $metric }}
                    </p>

                    <p class="mt-1 text-xl font-bold text-aquora-900">
                        —
                    </p>

                    <p class="mt-1 text-[11px] text-slate-500">
                        Data unavailable
                    </p>

                </div>
            @endforeach

        </div>

        @if ($activeTab === 'preparation')

            {{-- Remittance preparation --}}
            <section class="aq-card overflow-hidden">

                <div class="border-b border-slate-200 px-4 py-3 sm:px-5">
                    <h2 class="text-base font-semibold text-slate-900">
                        Remittance Preparation
                    </h2>

                    <p class="mt-1 text-xs text-slate-500">
                        Collection amounts by payment channel.
                    </p>
                </div>

                <div class="grid gap-3 border-b border-slate-200
                            px-4 py-3 text-xs sm:grid-cols-2 sm:px-5">

                    <div>
                        <p class="font-medium text-slate-500">
                            Collector
                        </p>

                        <p class="mt-1 font-semibold text-slate-800">
                            {{ auth()->user()->full_name }}
                        </p>
                    </div>

                    <div>
                        <label for="collection_date" class="aq-label text-xs">
                            Collection Date
                        </label>

                        <input id="collection_date"
                               type="date"
                               disabled
                               class="aq-input mt-1 max-w-[220px]
                                      !text-xs disabled:bg-slate-50">
                    </div>

                </div>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[440px] divide-y divide-slate-200">

                        <thead class="bg-slate-50">
                            <tr class="text-[11px] font-semibold uppercase
                                       tracking-wide text-slate-600">

                                <th scope="col"
                                    class="px-4 py-3 text-left">
                                    Payment Channel
                                </th>

                                <th scope="col"
                                    class="px-4 py-3 text-right">
                                    Expected Amount
                                </th>

                                <th scope="col"
                                    class="px-4 py-3 text-right">
                                    Declared Amount
                                </th>

                            </tr>
                        </thead>

                        <tbody class="divide-y divide-slate-200">

                            @foreach ($channels as $channel)
                                <tr>

                                    <td class="px-4 py-3 text-xs
                                               font-medium text-slate-700">
                                        {{ $channel }}
                                    </td>

                                    <td class="px-4 py-3 text-right
                                               text-xs text-slate-500">
                                        —
                                    </td>

                                    <td class="px-4 py-3 text-right
                                               text-xs text-slate-500">
                                        —
                                    </td>

                                </tr>
                            @endforeach

                        </tbody>
                    </table>
                </div>

                <div class="flex flex-wrap items-center justify-between
                            gap-3 border-t border-slate-200 px-4 py-3 sm:px-5">

                    <p class="text-xs text-slate-500">
                        Amounts will be retrieved from eligible payment records.
                    </p>

                    <button type="button"
                            disabled
                            class="aq-button-primary !px-3 !py-2 !text-xs">

                        Submit Remittance

                    </button>

                </div>

            </section>

        @else

            {{-- Compact search and filters --}}
            <section class="aq-card overflow-hidden">

                <div class="border-b border-slate-200 px-4 py-3 sm:px-5">

                    <h2 class="text-base font-semibold text-slate-900">
                        Search and Filters
                    </h2>

                    <p class="mt-1 text-xs text-slate-500">
                        Find remittances by number, status, or collection date.
                    </p>

                </div>

                <x-compact-filters>

                    <fieldset disabled
                              class="aq-filters aq-filters--remittances">

                        <div>
                            <label for="search" class="aq-label">
                                Search
                            </label>

                            <input id="search"
                                   type="search"
                                   class="aq-input"
                                   placeholder="Remittance number...">
                        </div>

                        <div>
                            <label for="status" class="aq-label">
                                Status
                            </label>

                            <select id="status" class="aq-input">
                                <option>All statuses</option>
                                <option>Draft</option>
                                <option>Submitted</option>
                                <option>Under Review</option>
                                <option>Discrepancy</option>
                                <option>Reconciled</option>
                                <option>Voided</option>
                            </select>
                        </div>

                        <div>
                            <label for="date_from" class="aq-label">
                                From
                            </label>

                            <input id="date_from"
                                   type="date"
                                   class="aq-input">
                        </div>

                        <div>
                            <label for="date_to" class="aq-label">
                                To
                            </label>

                            <input id="date_to"
                                   type="date"
                                   class="aq-input">
                        </div>

                        <div class="aq-filter-actions">

                            <button type="button"
                                    class="aq-button-primary">
                                Apply Filters
                            </button>

                            <button type="button"
                                    class="aq-button-secondary">
                                Reset
                            </button>

                        </div>

                    </fieldset>

                </x-compact-filters>

            </section>

            {{-- Verification queue or remittance history --}}
            <section class="aq-card overflow-hidden">

                <div class="flex flex-wrap items-center justify-between
                            gap-2 border-b border-slate-200
                            px-4 py-3 sm:px-5">

                    <div>
                        <h2 class="text-base font-semibold text-slate-900">
                            {{ $activeTab === 'verification'
                                ? 'Verification Queue'
                                : 'Remittance History' }}
                        </h2>

                        <p class="mt-1 text-xs text-slate-500">
                            Report data unavailable
                        </p>
                    </div>

                    <span class="text-[11px] text-slate-500">
                        {{ $isCollector
                            ? 'Your remittance records'
                            : 'All remittance records' }}
                    </span>

                </div>

                <div class="overflow-x-auto">

                    <table class="w-full min-w-[780px]
                                  divide-y divide-slate-200">

                        <thead class="bg-slate-50">

                            <tr class="text-left text-[11px] font-semibold
                                       uppercase tracking-wide text-slate-600">

                                @foreach ([
                                    'Collection Date',
                                    'Remittance Number',
                                    'Collector',
                                    'Expected',
                                    'Declared',
                                    'Verified',
                                    'Status',
                                    'Details',
                                ] as $column)

                                    <th scope="col"
                                        class="whitespace-nowrap px-4 py-3">
                                        {{ $column }}
                                    </th>

                                @endforeach

                            </tr>

                        </thead>

                        <tbody>

                            <tr>
                                <td colspan="8" class="px-5 py-8 text-center">

                                    <p class="text-xs font-medium text-slate-700">
                                        No remittance data available.
                                    </p>

                                    <p class="mt-1 text-[11px] text-slate-500">
                                        Records will appear after financial
                                        data integration.
                                    </p>

                                </td>
                            </tr>

                        </tbody>

                    </table>

                </div>

            </section>

            {{-- Discrepancies --}}
            @if ($activeTab === 'verification')

                <section class="aq-card overflow-hidden">

                    <div class="border-b border-slate-200 px-4 py-3 sm:px-5">

                        <h2 class="text-base font-semibold text-slate-900">
                            Reconciliation Discrepancies
                        </h2>

                        <p class="mt-1 text-xs text-slate-500">
                            Review differences between expected and verified amounts.
                        </p>

                    </div>

                    <div class="overflow-x-auto">

                        <table class="w-full min-w-[620px]
                                      divide-y divide-slate-200">

                            <thead class="bg-slate-50">

                                <tr class="text-left text-[11px] font-semibold
                                           uppercase tracking-wide text-slate-600">

                                    @foreach ([
                                        'Remittance',
                                        'Payment Channel',
                                        'Discrepancy Type',
                                        'Variance',
                                        'Status',
                                    ] as $column)

                                        <th scope="col"
                                            class="whitespace-nowrap px-4 py-3">
                                            {{ $column }}
                                        </th>

                                    @endforeach

                                </tr>

                            </thead>

                            <tbody>
                                <tr>
                                    <td colspan="5" class="px-5 py-8 text-center">

                                        <p class="text-xs font-medium text-slate-700">
                                            No discrepancy data available.
                                        </p>

                                    </td>
                                </tr>
                            </tbody>

                        </table>

                    </div>

                </section>

            @endif

        @endif

    </div>

</x-app-layout>
