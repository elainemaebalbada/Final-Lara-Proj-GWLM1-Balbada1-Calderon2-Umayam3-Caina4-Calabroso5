<x-app-layout>

    @push('styles')
        <style>
            .aq-meter-registration .aq-registration-card {
                border: 1px solid #9fbfb9;
            }

            .aq-meter-registration .aq-registration-card > div:first-child {
                background-color: #cce5e0;
                border-bottom: 1px solid #b8d4ce;
            }

            .aq-meter-registration .aq-label {
                display: block;
                font-size: 12px;
                line-height: 17px;
            }

            .aq-meter-registration .aq-input {
                width: 100%;
                min-height: 36px;
                padding: 7px 11px;
                font-size: 13px;
                line-height: 20px;
                border-radius: 7px;
            }

            .aq-meter-registration select.aq-input {
                padding-right: 32px;
            }

            .aq-meter-registration textarea.aq-input {
                min-height: 64px;
                resize: vertical;
            }

            .aq-meter-registration .aq-button-primary,
            .aq-meter-registration .aq-button-secondary {
                min-height: 36px;
                padding: 7px 12px;
                font-size: 12px;
                line-height: 20px;
            }

            @media (max-width: 639px) {
                .aq-meter-registration .aq-input,
                .aq-meter-registration .aq-button-primary,
                .aq-meter-registration .aq-button-secondary {
                    min-height: 44px;
                }

                .aq-meter-registration .aq-input {
                    font-size: 16px;
                }
            }
        </style>
    @endpush

    @php
        $selectedType = old('reading_type');
    @endphp

    <div class="aq-meter-registration space-y-4">

        {{-- Page heading --}}
        <x-page-heading
            title="Record Meter Reading"
            description="Record actual meter observations and water consumption."
        >

            <x-slot name="actions">

                <a
                    href="{{ route('meter-readings.index') }}"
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

                    Back to Meter Readings

                </a>

            </x-slot>

        </x-page-heading>

        {{-- Meter reading form --}}
        <form
            method="POST"
            action="{{ route('meter-readings.store') }}"
            class="space-y-4"
        >

            @csrf

            <x-card
                title="Meter Reading Information"
                description="Enter the meter and reading details."
                class="aq-registration-card overflow-hidden"
            >

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">

                    {{-- Meter Number --}}
                    <div>

                        <label for="meter_number" class="aq-label">
                            Meter Number
                            <span class="text-red-500">*</span>
                        </label>

                        <select
                            name="meter_number"
                            id="meter_number"
                            required
                            class="aq-input mt-1"
                        >

                            <option value="">Select a meter</option>

                            @foreach ($meters as $meter)

                                <option
                                    value="{{ $meter->meter_number }}"
                                    @selected(old('meter_number') === $meter->meter_number)
                                >
                                    {{ $meter->meter_number }}
                                    &mdash;
                                    {{ trim($meter->first_name . ' ' . $meter->last_name) }}
                                </option>

                            @endforeach

                        </select>

                        @error('meter_number')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Reading Type --}}
                    <div>

                        <label for="reading_type" class="aq-label">
                            Reading Type
                            <span class="text-red-500">*</span>
                        </label>

                        <select
                            name="reading_type"
                            id="reading_type"
                            required
                            class="aq-input mt-1"
                        >

                            <option value="">Select reading type</option>

                            @foreach ($types as $type)

                                @if (
                                    in_array($type->value, ['INITIAL', 'REGULAR', 'RECONNECTION'], true)
                                    && (
                                        $type->value !== 'RECONNECTION'
                                        || auth()->user()->isAdmin()
                                    )
                                )

                                    <option
                                        value="{{ $type->value }}"
                                        @selected(old('reading_type') === $type->value)
                                    >
                                        {{ $type->label() }}
                                    </option>

                                @endif

                            @endforeach

                        </select>

                        @error('reading_type')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Actual Reading Date --}}
                    <div>

                        <label for="reading_date" class="aq-label">
                            Actual Reading Date
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="date"
                            id="reading_date"
                            name="reading_date"
                            value="{{ old('reading_date', now('Asia/Manila')->toDateString()) }}"
                            max="{{ now('Asia/Manila')->toDateString() }}"
                            required
                            class="aq-input mt-1"
                        >

                        @error('reading_date')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Billing Period: regular readings only --}}
                    <div
                        id="billing_period_group"
                        @class(['hidden' => $selectedType !== 'REGULAR'])
                    >

                        <label for="billing_period" class="aq-label">
                            Billing Period
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="date"
                            name="billing_period"
                            id="billing_period"
                            value="{{ old('billing_period') }}"
                            @required($selectedType === 'REGULAR')
                            class="aq-input mt-1"
                        >

                        <p class="mt-1 text-xs text-slate-500">
                            Use the first day of the applicable billing month.
                        </p>

                        @error('billing_period')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Current Meter Reading --}}
                    <div
                        id="current_reading_group"
                        @class(['hidden' => $selectedType === 'INITIAL'])
                    >

                        <label for="current_reading" class="aq-label">
                            Current Meter Reading (m&sup3;)
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="number"
                            name="current_reading"
                            id="current_reading"
                            min="0"
                            step="0.001"
                            value="{{ old('current_reading') }}"
                            placeholder="0.000"
                            @required($selectedType !== 'INITIAL')
                            class="aq-input mt-1"
                        >

                        <p class="mt-1 text-xs text-slate-500">
                            Enter the actual meter observation.
                            Consumption will be calculated by the server.
                        </p>

                        @error('current_reading')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Reconnection Reason --}}
                    <div
                        id="reason_group"
                        @class([
                            'sm:col-span-2',
                            'hidden' => $selectedType !== 'RECONNECTION',
                        ])
                    >

                        <label for="reason" class="aq-label">
                            Reconnection Reason
                            <span class="text-red-500">*</span>
                        </label>

                        <textarea
                            name="reason"
                            id="reason"
                            rows="2"
                            placeholder="Explain why the connection is being reconnected."
                            @required($selectedType === 'RECONNECTION')
                            class="aq-input mt-1"
                        >{{ old('reason') }}</textarea>

                        @error('reason')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Remarks --}}
                    <div class="sm:col-span-2">

                        <label for="remarks" class="aq-label">
                            Remarks (Optional)
                        </label>

                        <textarea
                            name="remarks"
                            id="remarks"
                            rows="2"
                            maxlength="5000"
                            placeholder="Optional observations or notes"
                            class="aq-input mt-1"
                        >{{ old('remarks') }}</textarea>

                        @error('remarks')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                </div>

            </x-card>

            {{-- Form actions --}}
            <div class="flex flex-col-reverse justify-end gap-2 sm:flex-row">

                <a
                    href="{{ route('meter-readings.index') }}"
                    class="aq-button-secondary"
                >
                    Cancel
                </a>

                <button
                    type="submit"
                    class="aq-button-primary"
                >
                    Save Reading
                </button>

            </div>

        </form>

    </div>

    {{-- Preserve conditional reading-type behaviour --}}
    <script>

        function initializeMeterReadingForm() {

            const typeSelect = document.getElementById('reading_type');

            const billingGroup = document.getElementById('billing_period_group');
            const billingInput = document.getElementById('billing_period');

            const readingGroup = document.getElementById('current_reading_group');
            const readingInput = document.getElementById('current_reading');

            const reasonGroup = document.getElementById('reason_group');
            const reasonInput = document.getElementById('reason');

            if (!typeSelect || !billingGroup || !billingInput ||
                !readingGroup || !readingInput || !reasonGroup || !reasonInput) {
                return;
            }

            function updateFields() {

                const type = typeSelect.value;

                const isRegular = type === 'REGULAR';
                const isInitial = type === 'INITIAL';
                const isReconnection = type === 'RECONNECTION';

                billingGroup.classList.toggle('hidden', !isRegular);
                billingInput.required = isRegular;

                readingGroup.classList.toggle('hidden', isInitial);
                readingInput.required = !isInitial;

                reasonGroup.classList.toggle('hidden', !isReconnection);
                reasonInput.required = isReconnection;

            }

            typeSelect.addEventListener('change', updateFields);

            updateFields();

        }

        if (document.readyState === 'loading') {
            document.addEventListener(
                'DOMContentLoaded',
                initializeMeterReadingForm
            );
        } else {
            initializeMeterReadingForm();
        }

    </script>

</x-app-layout>
