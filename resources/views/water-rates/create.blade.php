<x-app-layout>
    <div class="space-y-6">

        <x-page-heading
            title="Create Water Tariff"
            description="Create a new versioned tariff and configure its progressive consumption tiers."
        >
            <x-slot name="actions">
                <a href="{{ route('water-rates.index') }}"
                   class="aq-button-secondary">
                    Back to Tariffs
                </a>
            </x-slot>
        </x-page-heading>

        <x-flash-message />

        <x-card
            title="Tariff Information"
            description="Select a classification and define the tariff's effective period."
        >

            <form method="POST"
                  action="{{ route('water-rates.store') }}"
                  class="space-y-6">

                @csrf

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                    <div>
                        <label for="classification_id"
                               class="mb-2 block text-sm font-medium text-slate-700">
                            Classification <span class="text-red-500">*</span>
                        </label>

                        <select
                            id="classification_id"
                            name="classification_id"
                            required
                            class="w-full rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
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
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="name"
                               class="mb-2 block text-sm font-medium text-slate-700">
                            Tariff Name <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="text"
                            id="name"
                            name="name"
                            value="{{ old('name') }}"
                            maxlength="150"
                            required
                            placeholder="e.g. Residential Water Tariff"
                            class="w-full rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                        >

                        @error('name')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="effective_from"
                               class="mb-2 block text-sm font-medium text-slate-700">
                            Effective From <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="date"
                            id="effective_from"
                            name="effective_from"
                            value="{{ old('effective_from') }}"
                            required
                            class="w-full rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                        >

                        <p class="mt-1 text-xs text-slate-500">
                            Must be the first day of a month.
                        </p>

                        @error('effective_from')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="effective_until"
                               class="mb-2 block text-sm font-medium text-slate-700">
                            Effective Until
                        </label>

                        <input
                            type="date"
                            id="effective_until"
                            name="effective_until"
                            value="{{ old('effective_until') }}"
                            class="w-full rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                        >

                        <p class="mt-1 text-xs text-slate-500">
                            Optional exclusive end date. Leave blank for no scheduled end.
                        </p>

                        @error('effective_until')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                </div>

                <div>
                    <label for="description"
                           class="mb-2 block text-sm font-medium text-slate-700">
                        Description
                    </label>

                    <textarea
                        id="description"
                        name="description"
                        rows="3"
                        placeholder="Describe this tariff version..."
                        class="w-full rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                    >{{ old('description') }}</textarea>

                    @error('description')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="rounded-lg border border-blue-100 bg-blue-50 p-4">
                    <p class="text-sm font-semibold text-blue-900">
                        Draft Tariff
                    </p>

                    <p class="mt-1 text-xs text-blue-700">
                        New tariffs are saved as DRAFT. They do not affect billing until properly activated.
                    </p>
                </div>

                <div class="border-t border-slate-100 pt-6">

                    <div class="mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <div>
                            <h3 class="text-base font-semibold text-slate-800">
                                Progressive Rate Tiers
                            </h3>

                            <p class="mt-1 text-xs text-slate-500">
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

                    @error('tiers')
                        <p class="mb-3 text-sm text-red-600">{{ $message }}</p>
                    @enderror

                    <div class="mb-3 grid grid-cols-12 gap-2 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <div class="col-span-2">Tier</div>
                        <div class="col-span-3">Lower (m³)</div>
                        <div class="col-span-3">Upper (m³)</div>
                        <div class="col-span-3">Rate (PHP/m³)</div>
                        <div class="col-span-1"></div>
                    </div>

                    <div id="tier-container" class="space-y-3">

                        @php
                            $defaultTiers = [
                                ['tier_order' => 1, 'lower_bound' => 0, 'upper_bound' => 10, 'rate_per_m3' => ''],
                                ['tier_order' => 2, 'lower_bound' => 10, 'upper_bound' => 20, 'rate_per_m3' => ''],
                                ['tier_order' => 3, 'lower_bound' => 20, 'upper_bound' => 30, 'rate_per_m3' => ''],
                                ['tier_order' => 4, 'lower_bound' => 30, 'upper_bound' => null, 'rate_per_m3' => ''],
                            ];

                            $tiers = old('tiers', $defaultTiers);
                        @endphp

                        @foreach ($tiers as $index => $tier)

                            <div class="tier-row grid grid-cols-12 items-start gap-2 rounded-lg border border-slate-200 p-3">

                                <div class="col-span-2 flex items-center">
                                    <span class="tier-label text-sm font-semibold text-slate-600">
                                        Tier {{ $index + 1 }}
                                    </span>

                                    <input
                                        type="hidden"
                                        class="tier-order"
                                        name="tiers[{{ $index }}][tier_order]"
                                        value="{{ $index + 1 }}"
                                    >
                                </div>

                                <div class="col-span-3">
                                    <input
                                        type="number"
                                        step="0.001"
                                        min="0"
                                        name="tiers[{{ $index }}][lower_bound]"
                                        value="{{ $tier['lower_bound'] ?? '' }}"
                                        required
                                        class="tier-lower w-full rounded-lg border-slate-300 text-sm"
                                        placeholder="0"
                                    >

                                    @error("tiers.$index.lower_bound")
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="col-span-3">
                                    <input
                                        type="number"
                                        step="0.001"
                                        min="0"
                                        name="tiers[{{ $index }}][upper_bound]"
                                        value="{{ $tier['upper_bound'] ?? '' }}"
                                        class="tier-upper w-full rounded-lg border-slate-300 text-sm"
                                        placeholder="Unlimited"
                                    >

                                    @error("tiers.$index.upper_bound")
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="col-span-3">
                                    <input
                                        type="number"
                                        step="0.0001"
                                        min="0"
                                        name="tiers[{{ $index }}][rate_per_m3]"
                                        value="{{ $tier['rate_per_m3'] ?? '' }}"
                                        required
                                        class="w-full rounded-lg border-slate-300 text-sm"
                                        placeholder="0.0000"
                                    >

                                    @error("tiers.$index.rate_per_m3")
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="col-span-1 flex justify-center">
                                    <button
                                        type="button"
                                        class="remove-tier text-sm font-semibold text-red-600 hover:text-red-800"
                                        title="Remove tier"
                                    >
                                        &times;
                                    </button>
                                </div>

                            </div>

                        @endforeach

                    </div>

                    <p class="mt-3 text-xs text-slate-500">
                        The first tier must start at zero. Tier ranges must be contiguous.
                        The final tier must have an unlimited upper bound.
                        Rates cannot decrease between tiers.
                    </p>

                    @error('tiers.*.tier_order')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror

                    @error('tiers.*.rate_per_m3')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror

                </div>

                <div class="flex flex-col-reverse justify-end gap-3 border-t border-slate-100 pt-5 sm:flex-row">

                    <a href="{{ route('water-rates.index') }}"
                       class="aq-button-secondary text-center">
                        Cancel
                    </a>

                    <button type="submit"
                            class="aq-button-primary">
                        Save Tariff Draft
                    </button>

                </div>

            </form>

        </x-card>

    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const container = document.getElementById('tier-container');
            const addButton = document.getElementById('add-tier');

            function updateTierRows() {
                const rows = [...container.querySelectorAll('.tier-row')];

                rows.forEach((row, index) => {
                    row.querySelector('.tier-label').textContent = `Tier ${index + 1}`;

                    const order = row.querySelector('.tier-order');
                    order.name = `tiers[${index}][tier_order]`;
                    order.value = index + 1;

                    row.querySelector('.tier-lower').name = `tiers[${index}][lower_bound]`;
                    row.querySelector('.tier-upper').name = `tiers[${index}][upper_bound]`;
                    row.querySelector('input[type="number"][step="0.0001"]').name =
                        `tiers[${index}][rate_per_m3]`;

                    const upper = row.querySelector('.tier-upper');
                    const lower = row.querySelector('.tier-lower');

                    if (index === 0) {
                        lower.value = '0';
                        lower.readOnly = true;
                    } else {
                        lower.readOnly = true;
                        const previousUpper = rows[index - 1].querySelector('.tier-upper');
                        lower.value = previousUpper.value;
                    }

                    upper.required = index !== rows.length - 1;
                    upper.placeholder = index === rows.length - 1 ? 'Unlimited' : 'Required';

                    if (index === rows.length - 1) {
                        upper.value = '';
                        upper.readOnly = true;
                    } else {
                        upper.readOnly = false;
                    }

                    row.querySelector('.remove-tier').disabled = rows.length === 1;
                    row.querySelector('.remove-tier').classList.toggle(
                        'opacity-30',
                        rows.length === 1
                    );
                });
            }

            addButton.addEventListener('click', function () {
                const rows = [...container.querySelectorAll('.tier-row')];
                const previous = rows[rows.length - 1];
                const previousLower = Number(previous.querySelector('.tier-lower').value || 0);

                const newLower = previousLower + 10;
                previous.querySelector('.tier-upper').readOnly = false;
                previous.querySelector('.tier-upper').value = newLower;

                const index = rows.length;

                const row = document.createElement('div');
                row.className = 'tier-row grid grid-cols-12 items-start gap-2 rounded-lg border border-slate-200 p-3';

                row.innerHTML = `
                    <div class="col-span-2 flex items-center">
                        <span class="tier-label text-sm font-semibold text-slate-600"></span>
                        <input type="hidden" class="tier-order" value="">
                    </div>
                    <div class="col-span-3">
                        <input type="number" step="0.001" min="0" required
                            class="tier-lower w-full rounded-lg border-slate-300 text-sm" readonly>
                    </div>
                    <div class="col-span-3">
                        <input type="number" step="0.001" min="0"
                            class="tier-upper w-full rounded-lg border-slate-300 text-sm"
                            placeholder="Unlimited">
                    </div>
                    <div class="col-span-3">
                        <input type="number" step="0.0001" min="0" required
                            class="w-full rounded-lg border-slate-300 text-sm"
                            placeholder="0.0000">
                    </div>
                    <div class="col-span-1 flex justify-center">
                        <button type="button"
                            class="remove-tier text-sm font-semibold text-red-600 hover:text-red-800">
                            &times;
                        </button>
                    </div>
                `;

                row.querySelector('.tier-lower').value = newLower;

                container.appendChild(row);
                updateTierRows();
            });

            container.addEventListener('click', function (event) {
                if (event.target.closest('.remove-tier')) {
                    const rows = container.querySelectorAll('.tier-row');

                    if (rows.length > 1) {
                        event.target.closest('.tier-row').remove();
                        updateTierRows();
                    }
                }
            });

            container.addEventListener('input', function (event) {
                if (event.target.classList.contains('tier-upper')) {
                    updateTierRows();
                }
            });

            updateTierRows();
        });
    </script>
</x-app-layout>
