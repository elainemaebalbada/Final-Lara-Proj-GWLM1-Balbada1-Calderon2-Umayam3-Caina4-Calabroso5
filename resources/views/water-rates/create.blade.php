<x-app-layout>

    @push('styles')
        <style>
            .aq-tariff-registration .aq-registration-card {
                border: 1px solid #9fbfb9;
            }

            .aq-tariff-registration .aq-registration-card > div:first-child {
                background-color: #cce5e0;
                border-bottom: 1px solid #b8d4ce;
            }

            .aq-tariff-registration .aq-label {
                display: block;
                font-size: 12px;
                line-height: 17px;
            }

            .aq-tariff-registration .aq-input {
                width: 100%;
                min-width: 0;
                min-height: 36px;
                padding: 7px 11px;
                font-size: 13px;
                line-height: 20px;
                border-radius: 7px;
            }

            .aq-tariff-registration select.aq-input {
                padding-right: 32px;
            }

            .aq-tariff-registration textarea.aq-input {
                min-height: 64px;
                resize: vertical;
            }

            .aq-tariff-registration .aq-button-primary,
            .aq-tariff-registration .aq-button-secondary {
                min-height: 36px;
                padding: 7px 12px;
                font-size: 12px;
                line-height: 20px;
            }

            .aq-tier-table {
                min-width: 560px;
                border: 1px solid #dbe3e8;
                border-radius: 8px;
                overflow: hidden;
            }

            .aq-tier-grid {
                display: grid;
                grid-template-columns: minmax(70px, 0.5fr)
                                       repeat(3, minmax(0, 1fr))
                                       48px;
                align-items: stretch;
            }

            .aq-tier-grid > div {
                min-width: 0;
                padding: 8px 10px;
                border-right: 1px solid #e2e8f0;
            }

            .aq-tier-grid > div:last-child {
                border-right: 0;
            }

            .aq-tier-table .tier-row {
                border-top: 1px solid #e2e8f0;
            }

            .aq-tier-table input[readonly] {
                background-color: #f8fafc;
                color: #475569;
            }

            .aq-tier-table .remove-tier {
                width: 28px;
                height: 28px;
                border-radius: 6px;
            }

            .aq-tier-table .remove-tier:not(:disabled):hover {
                background-color: #fef2f2;
            }

            .aq-tier-table .remove-tier:disabled {
                cursor: not-allowed;
            }

            @media (max-width: 639px) {
                .aq-tariff-registration .aq-input,
                .aq-tariff-registration .aq-button-primary,
                .aq-tariff-registration .aq-button-secondary {
                    min-height: 44px;
                }

                .aq-tariff-registration .aq-input {
                    font-size: 16px;
                }
            }
        </style>
    @endpush

    <div class="aq-tariff-registration space-y-4">

        {{-- Page heading --}}
        <x-page-heading
            title="Create Water Tariff"
            description="Create a new versioned tariff and configure its progressive consumption tiers."
        >

            <x-slot name="actions">

                <a
                    href="{{ route('water-rates.index') }}"
                    class="aq-button-secondary inline-flex items-center gap-2"
                >

                    <svg
                        class="h-4 w-4"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2"
                        aria-hidden="true"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M15 19l-7-7 7-7"
                        />
                    </svg>

                    Back to Tariffs

                </a>

            </x-slot>

        </x-page-heading>

        {{-- Tariff creation form --}}
        <form
            method="POST"
            action="{{ route('water-rates.store') }}"
            class="space-y-4"
        >

            @csrf

            {{-- Tariff information --}}
            <x-card
                title="Tariff Information"
                description="Select a classification and define the tariff's effective period."
                class="aq-registration-card overflow-hidden"
            >

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">

                    {{-- Classification --}}
                    <div>

                        <label for="classification_id" class="aq-label">

                            Classification
                            <span class="text-red-500">*</span>

                        </label>

                        <select
                            id="classification_id"
                            name="classification_id"
                            required
                            class="aq-input mt-1"
                        >

                            <option value="">Select classification</option>

                            @foreach ($classifications as $classification)

                                <option
                                    value="{{ $classification->id }}"
                                    @selected((string) old('classification_id') === (string) $classification->id)
                                >
                                    {{ $classification->code }} - {{ $classification->name }}
                                </option>

                            @endforeach

                        </select>

                        @error('classification_id')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Tariff Name --}}
                    <div>

                        <label for="name" class="aq-label">

                            Tariff Name
                            <span class="text-red-500">*</span>

                        </label>

                        <input
                            type="text"
                            id="name"
                            name="name"
                            value="{{ old('name') }}"
                            maxlength="150"
                            required
                            placeholder="e.g. Residential Water Tariff"
                            class="aq-input mt-1"
                        >

                        @error('name')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Effective From --}}
                    <div>

                        <label for="effective_from" class="aq-label">

                            Effective From
                            <span class="text-red-500">*</span>

                        </label>

                        <input
                            type="date"
                            id="effective_from"
                            name="effective_from"
                            value="{{ old('effective_from') }}"
                            required
                            class="aq-input mt-1"
                        >

                        <p class="mt-1 text-xs text-slate-500">
                            Must be the first day of a month.
                        </p>

                        @error('effective_from')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Effective Until --}}
                    <div>

                        <label for="effective_until" class="aq-label">
                            Effective Until (Optional)
                        </label>

                        <input
                            type="date"
                            id="effective_until"
                            name="effective_until"
                            value="{{ old('effective_until') }}"
                            class="aq-input mt-1"
                        >

                        <p class="mt-1 text-xs text-slate-500">
                            Optional exclusive end date. Leave blank for no scheduled end.
                        </p>

                        @error('effective_until')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Description --}}
                    <div class="sm:col-span-2">

                        <label for="description" class="aq-label">
                            Description (Optional)
                        </label>

                        <textarea
                            id="description"
                            name="description"
                            rows="2"
                            placeholder="Describe this tariff version..."
                            class="aq-input mt-1"
                        >{{ old('description') }}</textarea>

                        @error('description')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Draft tariff notice --}}
                    <div class="sm:col-span-2 rounded-lg border
                                border-blue-200 bg-blue-50 p-3">

                        <p class="text-xs font-semibold text-blue-900">
                            Draft Tariff
                        </p>

                        <p class="mt-1 text-xs text-blue-700">
                            New tariffs are saved as DRAFT. They do not affect
                            billing until properly activated.
                        </p>

                    </div>

                </div>

            </x-card>

            {{-- Progressive rate tiers --}}
            <section class="aq-card aq-registration-card overflow-hidden">

                {{-- Tier section header --}}
                <div class="flex flex-col gap-2 px-4 py-3
                            sm:flex-row sm:items-center sm:justify-between">

                    <div>

                        <h2 class="text-sm font-semibold text-slate-900">
                            Progressive Rate Tiers
                        </h2>

                        <p class="mt-0.5 text-xs text-slate-600">
                            Configure consumption ranges and their rates per cubic meter.
                        </p>

                    </div>

                    <button
                        type="button"
                        id="add-tier"
                        class="aq-button-secondary"
                    >
                        + Add Tier
                    </button>

                </div>

                <div class="space-y-3 p-4">

                    @error('tiers')
                        <p class="text-xs text-red-600">
                            {{ $message }}
                        </p>
                    @enderror

                    {{-- Default progressive tiers --}}
                    @php

                        $defaultTiers = [
                            [
                                'tier_order' => 1,
                                'lower_bound' => 0,
                                'upper_bound' => 10,
                                'rate_per_m3' => '',
                            ],
                            [
                                'tier_order' => 2,
                                'lower_bound' => 10,
                                'upper_bound' => 20,
                                'rate_per_m3' => '',
                            ],
                            [
                                'tier_order' => 3,
                                'lower_bound' => 20,
                                'upper_bound' => 30,
                                'rate_per_m3' => '',
                            ],
                            [
                                'tier_order' => 4,
                                'lower_bound' => 30,
                                'upper_bound' => null,
                                'rate_per_m3' => '',
                            ],
                        ];

                        $tiers = old('tiers', $defaultTiers);

                    @endphp

                    <div class="overflow-x-auto">

                        <div class="aq-tier-table">

                            {{-- Tier table header --}}
                            <div class="aq-tier-grid bg-slate-50
                                        text-xs font-semibold uppercase text-slate-600">

                                <div>Tier</div>

                                <div>
                                    Lower (<span class="normal-case">m&sup3;</span>)
                                </div>

                                <div>
                                    Upper (<span class="normal-case">m&sup3;</span>)
                                </div>

                                <div>
                                    Rate (PHP/<span class="normal-case">m&sup3;</span>)
                                    <span class="text-red-500">*</span>
                                </div>

                                <div class="text-center">
                                    <span class="sr-only">Remove</span>
                                </div>

                            </div>

                            {{-- Tier rows --}}
                            <div id="tier-container">

                                @foreach ($tiers as $index => $tier)

                                    <div class="tier-row aq-tier-grid bg-white">

                                        {{-- Tier number --}}
                                        <div class="flex items-center">

                                            <span class="tier-label text-xs
                                                         font-semibold text-slate-700">
                                                Tier {{ $index + 1 }}
                                            </span>

                                            <input
                                                type="hidden"
                                                class="tier-order"
                                                name="tiers[{{ $index }}][tier_order]"
                                                value="{{ $index + 1 }}"
                                            >

                                        </div>

                                        {{-- Lower bound --}}
                                        <div>

                                            <input
                                                type="number"
                                                step="0.001"
                                                min="0"
                                                name="tiers[{{ $index }}][lower_bound]"
                                                value="{{ $tier['lower_bound'] ?? '' }}"
                                                required
                                                class="tier-lower aq-input"
                                                placeholder="0"
                                                aria-label="Tier {{ $index + 1 }} lower bound"
                                            >

                                            @error("tiers.$index.lower_bound")
                                                <p class="mt-1 text-xs text-red-600">
                                                    {{ $message }}
                                                </p>
                                            @enderror

                                        </div>

                                        {{-- Upper bound --}}
                                        <div>

                                            <input
                                                type="number"
                                                step="0.001"
                                                min="0"
                                                name="tiers[{{ $index }}][upper_bound]"
                                                value="{{ $tier['upper_bound'] ?? '' }}"
                                                class="tier-upper aq-input"
                                                placeholder="Unlimited"
                                                aria-label="Tier {{ $index + 1 }} upper bound"
                                            >

                                            @error("tiers.$index.upper_bound")
                                                <p class="mt-1 text-xs text-red-600">
                                                    {{ $message }}
                                                </p>
                                            @enderror

                                        </div>

                                        {{-- Rate per cubic meter --}}
                                        <div>

                                            <input
                                                type="number"
                                                step="0.0001"
                                                min="0"
                                                name="tiers[{{ $index }}][rate_per_m3]"
                                                value="{{ $tier['rate_per_m3'] ?? '' }}"
                                                required
                                                class="tier-rate aq-input"
                                                placeholder="0.0000"
                                                aria-label="Tier {{ $index + 1 }} rate"
                                            >

                                            @error("tiers.$index.rate_per_m3")
                                                <p class="mt-1 text-xs text-red-600">
                                                    {{ $message }}
                                                </p>
                                            @enderror

                                        </div>

                                        {{-- Remove tier --}}
                                        <div class="flex items-center justify-center">

                                            <button
                                                type="button"
                                                class="remove-tier text-sm font-semibold
                                                       text-red-600 hover:text-red-800"
                                                title="Remove tier"
                                                aria-label="Remove tier {{ $index + 1 }}"
                                            >
                                                &times;
                                            </button>

                                        </div>

                                    </div>

                                @endforeach

                            </div>

                        </div>

                    </div>

                    {{-- Tier requirements --}}
                    <div class="rounded-lg border border-slate-200
                                bg-slate-50 p-3">

                        <p class="text-xs font-semibold text-slate-700">
                            Tier Requirements
                        </p>

                        <ul class="mt-1 list-disc space-y-0.5 pl-4
                                   text-xs text-slate-600">

                            <li>The first tier must start at zero.</li>

                            <li>Tier ranges must be contiguous.</li>

                            <li>The final tier must have an unlimited upper bound.</li>

                            <li>Rates cannot decrease between tiers.</li>

                        </ul>

                    </div>

                    @error('tiers.*.tier_order')
                        <p class="text-xs text-red-600">
                            {{ $message }}
                        </p>
                    @enderror

                    @error('tiers.*.rate_per_m3')
                        <p class="text-xs text-red-600">
                            {{ $message }}
                        </p>
                    @enderror

                </div>

            </section>

            {{-- Form actions --}}
            <div class="flex flex-col-reverse justify-end gap-2 sm:flex-row">

                <a
                    href="{{ route('water-rates.index') }}"
                    class="aq-button-secondary"
                >
                    Cancel
                </a>

                <button
                    type="submit"
                    class="aq-button-primary"
                >
                    Save Tariff Draft
                </button>

            </div>

        </form>

    </div>

    {{-- Template used when adding a new tier --}}
    <template id="tier-row-template">

        <div class="tier-row aq-tier-grid bg-white">

            <div class="flex items-center">

                <span class="tier-label text-xs font-semibold text-slate-700">
                </span>

                <input
                    type="hidden"
                    class="tier-order"
                    value=""
                >

            </div>

            <div>

                <input
                    type="number"
                    step="0.001"
                    min="0"
                    required
                    readonly
                    class="tier-lower aq-input"
                    placeholder="0"
                >

            </div>

            <div>

                <input
                    type="number"
                    step="0.001"
                    min="0"
                    class="tier-upper aq-input"
                    placeholder="Unlimited"
                >

            </div>

            <div>

                <input
                    type="number"
                    step="0.0001"
                    min="0"
                    required
                    class="tier-rate aq-input"
                    placeholder="0.0000"
                >

            </div>

            <div class="flex items-center justify-center">

                <button
                    type="button"
                    class="remove-tier text-sm font-semibold
                           text-red-600 hover:text-red-800"
                    title="Remove tier"
                    aria-label="Remove tier"
                >
                    &times;
                </button>

            </div>

        </div>

    </template>

    {{-- Progressive tier behaviour --}}
    <script>

        function initializeTariffTierEditor() {

            const container = document.getElementById('tier-container');
            const addButton = document.getElementById('add-tier');
            const template = document.getElementById('tier-row-template');

            if (!container || !addButton || !template) {
                return;
            }

            function updateTierRows() {

                const rows = [...container.querySelectorAll('.tier-row')];

                rows.forEach((row, index) => {

                    const number = index + 1;

                    const order = row.querySelector('.tier-order');
                    const lower = row.querySelector('.tier-lower');
                    const upper = row.querySelector('.tier-upper');
                    const rate = row.querySelector('.tier-rate');
                    const remove = row.querySelector('.remove-tier');

                    row.querySelector('.tier-label').textContent =
                        `Tier ${number}`;

                    order.name = `tiers[${index}][tier_order]`;
                    order.value = number;

                    lower.name = `tiers[${index}][lower_bound]`;
                    upper.name = `tiers[${index}][upper_bound]`;
                    rate.name = `tiers[${index}][rate_per_m3]`;

                    lower.setAttribute('aria-label', `Tier ${number} lower bound`);
                    upper.setAttribute('aria-label', `Tier ${number} upper bound`);
                    rate.setAttribute('aria-label', `Tier ${number} rate`);
                    remove.setAttribute('aria-label', `Remove tier ${number}`);

                    if (index === 0) {

                        lower.value = '0';
                        lower.readOnly = true;

                    } else {

                        lower.readOnly = true;

                        const previousUpper =
                            rows[index - 1].querySelector('.tier-upper');

                        lower.value = previousUpper.value;

                    }

                    upper.required = index !== rows.length - 1;

                    upper.placeholder =
                        index === rows.length - 1
                            ? 'Unlimited'
                            : 'Required';

                    if (index === rows.length - 1) {

                        upper.value = '';
                        upper.readOnly = true;

                    } else {

                        upper.readOnly = false;

                    }

                    remove.disabled = rows.length === 1;

                    remove.classList.toggle(
                        'opacity-30',
                        rows.length === 1
                    );

                });

            }

            // Add a new tier
            addButton.addEventListener('click', function () {

                const rows = [...container.querySelectorAll('.tier-row')];

                const previous = rows[rows.length - 1];

                const previousLower = previous
                    ? Number(previous.querySelector('.tier-lower').value || 0)
                    : 0;

                const newLower = previous
                    ? previousLower + 10
                    : 0;

                if (previous) {

                    previous.querySelector('.tier-upper').readOnly = false;
                    previous.querySelector('.tier-upper').value = newLower;

                }

                const row =
                    template.content.firstElementChild.cloneNode(true);

                row.querySelector('.tier-lower').value = newLower;

                container.appendChild(row);

                updateTierRows();

            });

            // Remove an existing tier
            container.addEventListener('click', function (event) {

                if (event.target.closest('.remove-tier')) {

                    const rows = container.querySelectorAll('.tier-row');

                    if (rows.length > 1) {

                        event.target.closest('.tier-row').remove();

                        updateTierRows();

                    }

                }

            });

            // Keep tier ranges contiguous
            container.addEventListener('input', function (event) {

                if (event.target.classList.contains('tier-upper')) {

                    updateTierRows();

                }

            });

            updateTierRows();

        }

        if (document.readyState === 'loading') {

            document.addEventListener(
                'DOMContentLoaded',
                initializeTariffTierEditor
            );

        } else {

            initializeTariffTierEditor();

        }

    </script>

</x-app-layout>
