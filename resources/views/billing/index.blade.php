<x-app-layout>

    @push('styles')
        <style>
            .aq-filters.aq-filters--billing {
                grid-template-columns: minmax(0, 1fr);
                gap: 10px;
                padding: 12px 16px;
            }

            @container (min-width: 540px) {
                .aq-filters.aq-filters--billing {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @container (min-width: 760px) {
                .aq-filters.aq-filters--billing {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }
            }

            @container (min-width: 1000px) {
                .aq-filters.aq-filters--billing {
                    grid-template-columns:
                        minmax(140px, 1.7fr)
                        minmax(100px, 1fr)
                        minmax(110px, 1fr)
                        minmax(110px, 1fr)
                        minmax(100px, 1fr)
                        auto;
                }
            }
        </style>
    @endpush

    <div class="mx-auto max-w-7xl space-y-4">

        {{-- Page heading --}}
        <div>
            <h1 class="aq-page-title">
                Billing
            </h1>

            <p class="aq-page-description">
                @if ($isCollector)
                    View relevant billing records and outstanding balances.
                @else
                    Manage water bills, billing periods, and outstanding balances.
                @endif
            </p>
        </div>

        {{-- Role-specific tabs --}}
        <nav aria-label="Billing sections"
             class="flex flex-wrap gap-5 border-b border-slate-200">

            @foreach ($tabs as $key => $label)

                <a href="{{ route('bills.index', ['tab' => $key]) }}"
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

            <div class="rounded-lg border border-amber-200
                        bg-amber-50 px-4 py-2.5
                        text-xs text-amber-800"
                 role="status">

                Billing data integration pending.
                Billing records and financial actions are not yet available.

            </div>

        @endunless

        @if ($activeTab === 'directory')

            {{-- Billing summary --}}
            <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">

                @foreach ([
                    'Total Bills',
                    'Issued Bills',
                    'Outstanding Balance',
                    'Overdue Bills',
                ] as $metric)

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

            {{-- Compact search and filters --}}
            <section class="aq-card overflow-hidden">

                <div class="border-b border-slate-200
                            px-4 py-3 sm:px-5">

                    <h2 class="text-base font-semibold text-slate-900">
                        Search and Filters
                    </h2>

                    <p class="mt-1 text-xs text-slate-500">
                        Find bills by number, meter, billing period, or status.
                    </p>

                </div>

                <x-compact-filters>

                    <fieldset disabled
                              class="aq-filters aq-filters--billing">

                        <div>
                            <label for="search" class="aq-label">
                                Search
                            </label>

                            <input id="search"
                                   type="search"
                                   class="aq-input"
                                   placeholder="Bill number, meter, name...">
                        </div>

                        <div>
                            <label for="billing_period" class="aq-label">
                                Billing Period
                            </label>

                            <input id="billing_period"
                                   type="month"
                                   class="aq-input">
                        </div>

                        <div>
                            <label for="issue_status" class="aq-label">
                                Issue Status
                            </label>

                            <select id="issue_status" class="aq-input">
                                <option>All statuses</option>
                                <option>Draft</option>
                                <option>Issued</option>
                                <option>Cancelled</option>
                            </select>
                        </div>

                        <div>
                            <label for="settlement" class="aq-label">
                                Settlement
                            </label>

                            <select id="settlement" class="aq-input">
                                <option>All statuses</option>
                                <option>Unpaid</option>
                                <option>Partially Paid</option>
                                <option>Paid</option>
                            </select>
                        </div>

                        <div>
                            <label for="bill_type" class="aq-label">
                                Bill Type
                            </label>

                            <select id="bill_type" class="aq-input">
                                <option>All types</option>
                                <option>Regular</option>
                                <option>Catch-up</option>
                                <option>Final</option>
                                <option>Ownership Segment</option>
                            </select>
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

            {{-- Billing directory --}}
            <section class="aq-card overflow-hidden">

                <div class="flex flex-wrap items-center justify-between
                            gap-2 border-b border-slate-200
                            px-4 py-3 sm:px-5">

                    <div>

                        <h2 class="text-base font-semibold text-slate-900">
                            Bill Directory
                        </h2>

                        <p class="mt-1 text-xs text-slate-500">
                            Billing records unavailable
                        </p>

                    </div>

                    <span class="text-[11px] text-slate-500">
                        Newest bills first
                    </span>

                </div>

                <div class="overflow-x-auto">

                    <table class="w-full min-w-[1000px]
                                  divide-y divide-slate-200">

                        <thead class="bg-slate-50">

                            <tr class="text-left text-[11px] font-semibold
                                       uppercase tracking-wide text-slate-600">

                                @foreach ([
                                    'Bill Number',
                                    'Concessionaire',
                                    'Meter Number',
                                    'Billing Period',
                                    'Due Date',
                                    'Amount',
                                    'Balance',
                                    'Issue Status',
                                    'Settlement',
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
                                <td colspan="10"
                                    class="px-5 py-8 text-center">

                                    <p class="text-xs font-medium text-slate-700">
                                        No billing data available.
                                    </p>

                                    <p class="mt-1 text-[11px] text-slate-500">
                                        Bills will appear after billing
                                        data integration.
                                    </p>

                                </td>
                            </tr>

                        </tbody>

                    </table>

                </div>

            </section>

        @else

            {{-- Bill generation --}}
            <section class="aq-card overflow-hidden">

                <div class="border-b border-slate-200
                            px-4 py-3 sm:px-5">

                    <h2 class="text-base font-semibold text-slate-900">
                        Bill Generation
                    </h2>

                    <p class="mt-1 text-xs text-slate-500">
                        Select eligible meter readings for billing.
                    </p>

                </div>

                @if ($isAdmin)

                    <div class="border-b border-amber-200
                                bg-amber-50 px-4 py-3
                                text-xs text-amber-800 sm:px-5">

                        Administrator bill generation requires an authorized
                        override and a recorded reason.

                    </div>

                @endif

                <fieldset disabled
                          class="grid gap-4 p-4
                                 sm:grid-cols-2 lg:grid-cols-3 sm:p-5">

                    <div>

                        <label for="generation_period"
                               class="aq-label !text-xs">
                            Billing Period
                        </label>

                        <input id="generation_period"
                               type="month"
                               class="aq-input mt-1 !text-xs
                                      disabled:bg-slate-50">

                    </div>

                    <div>

                        <label for="generation_scope"
                               class="aq-label !text-xs">
                            Generation Scope
                        </label>

                        <select id="generation_scope"
                                class="aq-input mt-1 !text-xs
                                       disabled:bg-slate-50">

                            <option>Individual Meter</option>
                            <option>All Eligible Meters</option>

                        </select>

                    </div>

                    <div>

                        <label for="meter_number"
                               class="aq-label !text-xs">
                            Meter Number
                        </label>

                        <input id="meter_number"
                               type="text"
                               placeholder="Select an eligible meter"
                               class="aq-input mt-1 !text-xs
                                      disabled:bg-slate-50">

                    </div>

                    @if ($isAdmin)

                        <div class="sm:col-span-2 lg:col-span-3">

                            <label for="override_reason"
                                   class="aq-label !text-xs">

                                Override Reason

                            </label>

                            <textarea id="override_reason"
                                      rows="2"
                                      class="aq-input mt-1 !text-xs
                                             disabled:bg-slate-50"
                                      placeholder="Reason for administrator override"></textarea>

                        </div>

                    @endif

                </fieldset>

                <div class="flex flex-wrap items-center justify-between
                            gap-3 border-t border-slate-200
                            px-4 py-3 sm:px-5">

                    <p class="text-xs text-slate-500">
                        Only eligible, unbilled meter readings can be used.
                    </p>

                    <button type="button"
                            disabled
                            class="aq-button-primary !px-3 !py-2 !text-xs">

                        Preview Bills

                    </button>

                </div>

            </section>

            {{-- Generation summary --}}
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">

                @foreach ([
                    'Eligible Readings',
                    'Excluded Readings',
                    'Estimated Billing Total',
                ] as $metric)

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

            {{-- Bill preview --}}
            <section class="aq-card overflow-hidden">

                <div class="border-b border-slate-200
                            px-4 py-3 sm:px-5">

                    <h2 class="text-base font-semibold text-slate-900">
                        Bill Preview
                    </h2>

                    <p class="mt-1 text-xs text-slate-500">
                        Review computed charges before generating bills.
                    </p>

                </div>

                <div class="overflow-x-auto">

                    <table class="w-full min-w-[750px]
                                  divide-y divide-slate-200">

                        <thead class="bg-slate-50">

                            <tr class="text-left text-[11px] font-semibold
                                       uppercase tracking-wide text-slate-600">

                                @foreach ([
                                    'Meter Number',
                                    'Concessionaire',
                                    'Classification',
                                    'Consumption',
                                    'Applicable Tariff',
                                    'Total Amount',
                                    'Eligibility',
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
                                <td colspan="7"
                                    class="px-5 py-8 text-center">

                                    <p class="text-xs font-medium text-slate-700">
                                        No bill preview available.
                                    </p>

                                    <p class="mt-1 text-[11px] text-slate-500">
                                        Meter readings and tariff data
                                        must be integrated first.
                                    </p>

                                </td>
                            </tr>

                        </tbody>

                    </table>

                </div>

                <div class="flex justify-end gap-2
                            border-t border-slate-200
                            px-4 py-3 sm:px-5">

                    <button type="button"
                            disabled
                            class="aq-button-primary !px-3 !py-2 !text-xs">

                        Generate Bills

                    </button>

                </div>

            </section>

        @endif

    </div>

</x-app-layout>
