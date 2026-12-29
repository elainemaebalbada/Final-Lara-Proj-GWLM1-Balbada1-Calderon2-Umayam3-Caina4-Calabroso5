<x-app-layout>
    <div class="space-y-6">

        <x-page-heading
            title="Edit Water Tariff"
            description="Update this draft tariff and its progressive consumption tiers."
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
            description="Review and update the existing draft tariff."
        >
            <form method="POST"
                  action="{{ route('water-rates.update', $waterRate) }}"
                  class="space-y-6">

                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                    <div>
                        <label class="mb-2 block text-sm font-medium text-slate-700">
                            Classification
                        </label>

                        <input
                            type="text"
                            value="{{ $waterRate->classification->code }} - {{ $waterRate->classification->name }}"
                            disabled
                            class="w-full rounded-lg border-slate-300 bg-slate-100 text-sm"
                        />

                        <p class="mt-1 text-xs text-slate-500">
                            Classification cannot be changed after draft creation.
                        </p>
                    </div>

                    <div>
                        <label class="mb-2 block text-sm font-medium text-slate-700">
                            Version
                        </label>

                        <input
                            type="text"
                            value="Version {{ $waterRate->version }}"
                            disabled
                            class="w-full rounded-lg border-slate-300 bg-slate-100 text-sm"
                        />
                    </div>

                    <div>
                        <label for="name"
                               class="mb-2 block text-sm font-medium text-slate-700">
                            Tariff Name *
                        </label>

                        <input
                            type="text"
                            id="name"
                            name="name"
                            value="{{ old('name', $waterRate->name) }}"
                            maxlength="150"
                            required
                            class="w-full rounded-lg border-slate-300 text-sm"
                        />

                        @error('name')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="effective_from"
                               class="mb-2 block text-sm font-medium text-slate-700">
                            Effective From *
                        </label>

                        <input
                            type="date"
                            id="effective_from"
                            name="effective_from"
                            value="{{ old('effective_from', $waterRate->effective_from?->format('Y-m-d')) }}"
                            required
                            class="w-full rounded-lg border-slate-300 text-sm"
                        />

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
                            value="{{ old('effective_until', $waterRate->effective_until?->format('Y-m-d')) }}"
                            class="w-full rounded-lg border-slate-300 text-sm"
                        />

                        <p class="mt-1 text-xs text-slate-500">
                            Optional exclusive end date. Leave blank for no end date.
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
                        class="w-full rounded-lg border-slate-300 text-sm"
                    >{{ old('description', $waterRate->description) }}</textarea>

                    @error('description')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="rounded-lg border border-amber-100 bg-amber-50 p-4">
                    <p class="text-sm font-semibold text-amber-900">
                        Draft Tariff – Editable
                    </p>

                    <p class="mt-1 text-xs text-amber-700">
                        Changes are saved to this draft only. Billing will not use
                        this tariff until it has been properly activated.
                    </p>
                </div>

                <div class="border-t border-slate-100 pt-6">

                    <div class="mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <div>
                            <h3 class="text-base font-semibold text-slate-800">
                                Progressive Rate Tiers
                            </h3>

                            <p class="mt-1 text-xs text-slate-500">
                                Update consumption ranges and their corresponding rates.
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
                        <div class="col-span-3">Lower (<span class="normal-case">m³</span>)</div>
                        <div class="col-span-3">Upper (<span class="normal-case">m³</span>)</div>
                        <div class="col-span-3">Rate (PHP/<span class="normal-case">m³</span>)</div>
                        <div class="col-span-1"></div>
                    </div>

                    <div id="tier-container" class="space-y-3">

                        @php
                            $existingTiers = $waterRate->tiers->map(fn ($tier) => [
                                'tier_order' => $tier->tier_order,
                                'lower_bound' => $tier->lower_bound,
                                'upper_bound' => $tier->upper_bound,
                                'rate_per_m3' => $tier->rate_per_m3,
                            ])->toArray();

                            $tiers = old('tiers', $existingTiers);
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
                                    />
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
                                    />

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
                                    />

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
                                        class="tier-rate w-full rounded-lg border-slate-300 text-sm"
                                        placeholder="0.0000"
                                    />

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
                        The first tier must start at zero. Ranges must be contiguous.
                        Only the final tier can have an unlimited upper bound.
                        Rates cannot decrease between tiers.
                    </p>

                </div>

                <div class="flex flex-col-reverse justify-end gap-3 border-t border-slate-100 pt-5 sm:flex-row">

                    <a href="{{ route('water-rates.index') }}"
                       class="aq-button-secondary text-center">
                        Cancel
                    </a>

                    <button type="submit"
                            class="aq-button-primary">
                        Save Tariff Changes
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

                    const lower = row.querySelector('.tier-lower');
                    const upper = row.querySelector('.tier-upper');
                    const rate = row.querySelector('.tier-rate');

                    lower.name = `tiers[${index}][lower_bound]`;
                    upper.name = `tiers[${index}][upper_bound]`;
                    rate.name = `tiers[${index}][rate_per_m3]`;

                    if (index === 0) {
                        lower.value = '0';
                    } else {
                        const previousUpper = rows[index - 1].querySelector('.tier-upper');
                        lower.value = previousUpper.value;
                    }

                    lower.readOnly = true;

                    const isLast = index === rows.length - 1;

                    upper.readOnly = isLast;
                    upper.required = !isLast;

                    if (isLast) {
                        upper.value = '';
                        upper.placeholder = 'Unlimited';
                    } else {
                        upper.placeholder = 'Required';
                    }

                    const remove = row.querySelector('.remove-tier');
                    remove.disabled = rows.length === 1;
                    remove.classList.toggle('opacity-30', rows.length === 1);
                });
            }

            addButton.addEventListener('click', function () {
                const rows = [...container.querySelectorAll('.tier-row')];
                const previous = rows[rows.length - 1];
                const previousUpper = previous.querySelector('.tier-upper');

                const newLower = Number(
                    previous.querySelector('.tier-lower').value || 0
                ) + 10;

                previousUpper.value = newLower;

                const row = document.createElement('div');

                row.className = 'tier-row grid grid-cols-12 items-start gap-2 rounded-lg border border-slate-200 p-3';

                row.innerHTML = `
                    <div class="col-span-2 flex items-center">
                        <span class="tier-label text-sm font-semibold text-slate-600"></span>
                        <input type="hidden" class="tier-order">
                    </div>

                    <div class="col-span-3">
                        <input type="number" step="0.001" min="0"
                            class="tier-lower w-full rounded-lg border-slate-300 text-sm"
                            required readonly>
                    </div>

                    <div class="col-span-3">
                        <input type="number" step="0.001" min="0"
                            class="tier-upper w-full rounded-lg border-slate-300 text-sm"
                            placeholder="Unlimited">
                    </div>

                    <div class="col-span-3">
                        <input type="number" step="0.0001" min="0"
                            class="tier-rate w-full rounded-lg border-slate-300 text-sm"
                            placeholder="0.0000" required>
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

            updateTierRows();
        });
    </script>
</x-app-layout>
