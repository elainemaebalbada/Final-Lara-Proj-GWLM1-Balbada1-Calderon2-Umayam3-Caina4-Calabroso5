<x-app-layout>

    @push('styles')
        <style>
            .aq-filters.aq-filters--payments {
                grid-template-columns: minmax(0, 1fr);
                gap: 10px;
                padding: 12px 16px;
            }

            @container (min-width: 540px) {
                .aq-filters.aq-filters--payments {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @container (min-width: 760px) {
                .aq-filters.aq-filters--payments {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }
            }

            @container (min-width: 1000px) {
                .aq-filters.aq-filters--payments {
                    grid-template-columns:
                        minmax(140px, 1.7fr)
                        minmax(100px, 1fr)
                        minmax(100px, 1fr)
                        minmax(110px, 1fr)
                        minmax(110px, 1fr)
                        auto;
                }

                .aq-filters.aq-filters--receipts {
                    grid-template-columns:
                        minmax(160px, 1.7fr)
                        minmax(100px, 1fr)
                        minmax(110px, 1fr)
                        minmax(110px, 1fr)
                        auto;
                }
            }
        </style>
    @endpush

    @if ($activeTab === 'receipts' && ! $dataAvailable && request()->query('preview') === 'receipt')

        @include('payments.receipt-preview')

    @else

    <div class="w-full max-w-none space-y-4">

        {{-- Page heading --}}
        <div>

            <h1 class="aq-page-title">
                Payments and Receipts
            </h1>

            <p class="aq-page-description">
                @if ($isCollector)
                    Record and monitor relevant payments and receipts.
                @else
                    Manage payment records and review issued receipts.
                @endif
            </p>

        </div>

        {{-- Role-specific navigation --}}
        <nav aria-label="Payment sections"
             class="flex flex-wrap gap-5 border-b border-slate-200">

            @foreach ($tabs as $key => $label)

                <a href="{{ route('payments.index', ['tab' => $key]) }}"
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

                Payment data integration pending.
                Payment records, receipt issuance, and financial
                actions are not yet available.

            </div>

        @endunless

        @if ($activeTab === 'record')

            {{-- Account selection --}}
            <section class="aq-card overflow-hidden">

                <div class="border-b border-slate-200
                            px-4 py-3 sm:px-5">

                    <h2 class="text-base font-semibold text-slate-900">
                        Select Concessionaire
                    </h2>

                    <p class="mt-1 text-xs text-slate-500">
                        Retrieve the responsible account and unpaid bills.
                    </p>

                </div>

                <fieldset disabled
                          class="grid gap-3 p-4
                                 sm:grid-cols-2 lg:grid-cols-3">

                    <div>

                        <label for="account_search"
                               class="aq-label !text-xs">
                            Account Search
                        </label>

                        <input id="account_search"
                               type="search"
                               placeholder="Meter number or name"
                               class="aq-input mt-1 !text-xs
                                      disabled:bg-slate-50">

                    </div>

                    <div>

                        <label for="concessionaire"
                               class="aq-label !text-xs">
                            Concessionaire
                        </label>

                        <input id="concessionaire"
                               type="text"
                               placeholder="Not selected"
                               class="aq-input mt-1 !text-xs
                                      disabled:bg-slate-50">

                    </div>

                    <div>

                        <label for="meter_number"
                               class="aq-label !text-xs">
                            Meter Number
                        </label>

                        <input id="meter_number"
                               type="text"
                               placeholder="Not selected"
                               class="aq-input mt-1 !text-xs
                                      disabled:bg-slate-50">

                    </div>

                </fieldset>

            </section>

            {{-- Outstanding balance summary --}}
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">

                @foreach ([
                    'Outstanding Balance',
                    'Payment Amount',
                    'Remaining Balance',
                ] as $metric)

                    <x-stat-card
                        :label="$metric"
                        value="—"
                        description="Data unavailable"
                    />

                @endforeach

            </div>

            {{-- Outstanding bills --}}
            <section class="aq-card overflow-hidden">

                <div class="border-b border-slate-200
                            px-4 py-3 sm:px-5">

                    <h2 class="text-base font-semibold text-slate-900">
                        Outstanding Bills
                    </h2>

                    <p class="mt-1 text-xs text-slate-500">
                        Eligible bills and payment allocation preview.
                    </p>

                </div>

                <div class="overflow-x-auto">

                    <table class="aq-workspace-table w-full min-w-[700px]
                                  divide-y divide-slate-200">

                        <thead class="bg-slate-50">

                            <tr class="text-left text-[11px] font-semibold
                                       uppercase tracking-wide text-slate-600">

                                @foreach ([
                                    'Bill Number',
                                    'Billing Period',
                                    'Due Date',
                                    'Outstanding Balance',
                                    'Allocated Amount',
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
                                <td colspan="5"
                                    class="px-5 py-8 text-center">

                                    <p class="text-xs font-medium text-slate-700">
                                        No outstanding bill data available.
                                    </p>

                                    <p class="mt-1 text-[11px] text-slate-500">
                                        Account selection and bill retrieval
                                        require financial data integration.
                                    </p>

                                </td>
                            </tr>

                        </tbody>

                    </table>

                </div>

                <div class="border-t border-slate-200
                            px-4 py-3 text-xs text-slate-500 sm:px-5">

                    Payments are allocated to eligible bills using the
                    approved oldest-bill-first policy.

                </div>

            </section>

            {{-- Payment information --}}
            <section class="aq-card overflow-hidden">

                <div class="border-b border-slate-200
                            px-4 py-3 sm:px-5">

                    <h2 class="text-base font-semibold text-slate-900">
                        Payment Information
                    </h2>

                    <p class="mt-1 text-xs text-slate-500">
                        Record an actual payment received from the concessionaire.
                    </p>

                </div>

                @if ($isAdmin)

                    <div class="border-b border-amber-200
                                bg-amber-50 px-4 py-3
                                text-xs text-amber-800 sm:px-5">

                        Administrator payment recording requires
                        an authorized override and a recorded reason.

                    </div>

                @endif

                <fieldset disabled class="space-y-4 p-4 sm:p-5">

                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">

                        <div>

                            <label for="payment_amount"
                                   class="aq-label !text-xs">

                                Payment Amount (PHP)

                            </label>

                            <input id="payment_amount"
                                   type="text"
                                   inputmode="decimal"
                                   placeholder="Enter amount"
                                   class="aq-input mt-1 !text-xs
                                          disabled:bg-slate-50">

                        </div>

                        <div>

                            <label for="payment_method"
                                   class="aq-label !text-xs">

                                Payment Method

                            </label>

                            <select id="payment_method"
                                    class="aq-input mt-1 !text-xs
                                           disabled:bg-slate-50">

                                <option>Select payment method</option>
                                <option value="CASH">Cash</option>
                                <option value="EWALLET">E-wallet</option>
                                <option value="BANK_TRANSFER">
                                    Bank Transfer
                                </option>

                            </select>

                        </div>

                        <div>

                            <label for="received_by"
                                   class="aq-label !text-xs">

                                Received By

                            </label>

                            <input id="received_by"
                                   type="text"
                                   value="{{ auth()->user()->full_name }}"
                                   class="aq-input mt-1 !text-xs
                                          disabled:bg-slate-50">

                        </div>

                    </div>

                    {{-- Cash payment fields --}}
                    <div class="border-t border-slate-200 pt-4">

                        <h3 class="text-xs font-semibold text-slate-700">
                            Cash Payment
                        </h3>

                        <div class="mt-3 grid gap-3 sm:grid-cols-2">

                            <div>

                                <label for="cash_tender"
                                       class="aq-label !text-xs">

                                    Cash Tendered (PHP)

                                </label>

                                <input id="cash_tender"
                                       type="text"
                                       inputmode="decimal"
                                       placeholder="Cash only"
                                       class="aq-input mt-1 !text-xs
                                              disabled:bg-slate-50">

                            </div>

                            <div>

                                <label for="cash_change"
                                       class="aq-label !text-xs">

                                    Cash Change (PHP)

                                </label>

                                <input id="cash_change"
                                       type="text"
                                       placeholder="Calculated change"
                                       class="aq-input mt-1 !text-xs
                                              disabled:bg-slate-50">

                            </div>

                        </div>

                    </div>

                    {{-- Noncash payment fields --}}
                    <div class="border-t border-slate-200 pt-4">

                        <h3 class="text-xs font-semibold text-slate-700">
                            Noncash Payment
                        </h3>

                        <div class="mt-3 grid gap-3 sm:grid-cols-2">

                            <div>

                                <label for="payment_provider"
                                       class="aq-label !text-xs">

                                    Payment Provider

                                </label>

                                <input id="payment_provider"
                                       type="text"
                                       placeholder="E-wallet or bank provider"
                                       class="aq-input mt-1 !text-xs
                                              disabled:bg-slate-50">

                            </div>

                            <div>

                                <label for="external_reference"
                                       class="aq-label !text-xs">

                                    Transaction Reference

                                </label>

                                <input id="external_reference"
                                       type="text"
                                       placeholder="Actual payment reference"
                                       class="aq-input mt-1 !text-xs
                                              disabled:bg-slate-50">

                            </div>

                        </div>

                    </div>

                    <div>

                        <label for="remarks" class="aq-label !text-xs">
                            Remarks
                        </label>

                        <textarea id="remarks"
                                  rows="2"
                                  class="aq-input mt-1 !text-xs
                                         disabled:bg-slate-50"
                                  placeholder="Optional payment remarks"></textarea>

                    </div>

                    @if ($isAdmin)

                        <div>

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
                        Full and partial payments are supported.
                        Ordinary overpayments are not permitted.
                    </p>

                    <button type="button"
                            disabled
                            class="aq-button-primary !px-3 !py-2 !text-xs">

                        Record Payment and Issue Receipt

                    </button>

                </div>

            </section>

        @else

            {{-- Summary cards --}}
            @php
                $isReceiptTab = $activeTab === 'receipts';

                $metrics = $isReceiptTab
                    ? [
                        'Total Receipts',
                        'Valid Receipts',
                        'Voided Receipts',
                    ]
                    : [
                        'Total Payments',
                        'Recorded Payments',
                        'Reversed Payments',
                        'Total Collections',
                    ];

                $columns = $isReceiptTab
                    ? [
                        'Receipt Number',
                        'Payment Number',
                        'Concessionaire',
                        'Issued Date',
                        'Amount',
                        'Issued By',
                        'Status',
                        'Details',
                    ]
                    : [
                        'Payment Number',
                        'Concessionaire',
                        'Meter Number',
                        'Payment Date',
                        'Method',
                        'Amount',
                        'Received By',
                        'Status',
                        'Details',
                    ];
            @endphp

            <div @class([
                'grid grid-cols-2 gap-3',
                'xl:grid-cols-4' => !$isReceiptTab,
                'xl:grid-cols-3' => $isReceiptTab,
            ])>

                @foreach ($metrics as $metric)

                    <x-stat-card
                        :label="$metric"
                        value="—"
                        description="Data unavailable"
                    />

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

                        @if ($isReceiptTab)
                            Find receipts by number, status, or issuance date.
                        @else
                            Find payments by number, meter, method, or date.
                        @endif

                    </p>

                </div>

                <x-compact-filters>

                    <fieldset disabled
                              @class([
                                  'aq-filters aq-filters--payments',
                                  'aq-filters--receipts' => $isReceiptTab,
                              ])>

                        <div>

                            <label for="search" class="aq-label">
                                Search
                            </label>

                            <input id="search"
                                   type="search"
                                   class="aq-input"
                                   placeholder="{{ $isReceiptTab
                                       ? 'Receipt number, payer...'
                                       : 'Payment number, meter...' }}">

                        </div>

                        @unless ($isReceiptTab)

                            <div>

                                <label for="method" class="aq-label">
                                    Payment Method
                                </label>

                                <select id="method" class="aq-input">

                                    <option>All methods</option>
                                    <option>Cash</option>
                                    <option>E-wallet</option>
                                    <option>Bank Transfer</option>

                                </select>

                            </div>

                        @endunless

                        <div>

                            <label for="status" class="aq-label">
                                Status
                            </label>

                            <select id="status" class="aq-input">

                                <option>All statuses</option>

                                @if ($isReceiptTab)
                                    <option>Valid</option>
                                    <option>Voided</option>
                                @else
                                    <option>Recorded</option>
                                    <option>Reversed</option>
                                @endif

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

            {{-- Payment or receipt records --}}
            <section class="aq-card overflow-hidden">

                <div class="flex flex-wrap items-center justify-between
                            gap-2 border-b border-slate-200
                            px-4 py-3 sm:px-5">

                    <div>

                        <h2 class="text-base font-semibold text-slate-900">

                            {{ $isReceiptTab
                                ? 'Receipt Directory'
                                : 'Payment History' }}

                        </h2>

                        <p class="mt-1 text-xs text-slate-500">

                            {{ $isReceiptTab
                                ? 'Receipt records unavailable'
                                : 'Payment records unavailable' }}

                        </p>

                    </div>

                    <div class="flex flex-wrap items-center gap-3">

                        <span class="text-[11px] text-slate-500">
                            Newest records first
                        </span>

                        @if ($isReceiptTab && ! $dataAvailable)

                            <a
                                href="{{ route('payments.index', ['tab' => 'receipts', 'preview' => 'receipt']) }}"
                                class="aq-button-secondary !px-3 !py-2 !text-xs"
                            >
                                Preview Receipt Design
                            </a>

                        @endif

                    </div>

                </div>

                <div class="overflow-x-auto">

                    <table class="aq-workspace-table w-full min-w-[900px]
                                  divide-y divide-slate-200">

                        <thead class="bg-slate-50">

                            <tr class="text-left text-[11px] font-semibold
                                       uppercase tracking-wide text-slate-600">

                                @foreach ($columns as $column)

                                    <th scope="col"
                                        class="whitespace-nowrap px-4 py-3">

                                        {{ $column }}

                                    </th>

                                @endforeach

                            </tr>

                        </thead>

                        <tbody>

                            <tr>

                                <td colspan="{{ count($columns) }}"
                                    class="px-5 py-8 text-center">

                                    <p class="text-xs font-medium text-slate-700">

                                        {{ $isReceiptTab
                                            ? 'No receipt data available.'
                                            : 'No payment data available.' }}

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

                @if ($isReceiptTab)

                    <div class="border-t border-slate-200
                                px-4 py-3 text-xs text-slate-500 sm:px-5">

                        Receipt reprints preserve the original receipt number
                        and recorded payment information.

                        AQUORA receipts are academic payment acknowledgements,
                        not tax invoices.

                    </div>

                @endif

            </section>

        @endif

    </div>

    @endif

</x-app-layout>
