<x-app-layout>

    @push('styles')
        <style>
            .aq-replacement-registration .aq-registration-card {
                border: 1px solid #9fbfb9;
            }

            .aq-replacement-registration .aq-registration-card > div:first-child {
                background-color: #cce5e0;
                border-bottom: 1px solid #b8d4ce;
            }

            .aq-replacement-registration .aq-label {
                display: block;
                font-size: 12px;
                line-height: 17px;
            }

            .aq-replacement-registration .aq-input {
                width: 100%;
                min-height: 36px;
                padding: 7px 11px;
                font-size: 13px;
                line-height: 20px;
                border-radius: 7px;
            }

            .aq-replacement-registration select.aq-input {
                padding-right: 32px;
            }

            .aq-replacement-registration textarea.aq-input {
                min-height: 64px;
                resize: vertical;
            }

            .aq-replacement-registration .aq-button-primary,
            .aq-replacement-registration .aq-button-secondary {
                min-height: 36px;
                padding: 7px 12px;
                font-size: 12px;
                line-height: 20px;
            }

            .aq-replacement-registration button:disabled {
                opacity: 0.5;
                cursor: not-allowed;
            }

            @media (max-width: 639px) {
                .aq-replacement-registration .aq-input,
                .aq-replacement-registration .aq-button-primary,
                .aq-replacement-registration .aq-button-secondary {
                    min-height: 44px;
                }

                .aq-replacement-registration .aq-input {
                    font-size: 16px;
                }
            }
        </style>
    @endpush

    <div class="aq-replacement-registration space-y-4">

        {{-- Page heading --}}
        <x-page-heading
            title="Register Meter Replacement"
            description="Record the replacement of an existing water meter."
        >

            <x-slot name="actions">

                <a
                    href="{{ route('meter-replacements.index') }}"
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

                    Back to Meter Replacements

                </a>

            </x-slot>

        </x-page-heading>

        {{-- Meter availability warning --}}
        @if ($meters->count() < 2)

            <div
                role="status"
                class="flex items-start gap-2 rounded-lg border border-amber-200
                       bg-amber-50 px-4 py-3 text-xs text-amber-800"
            >

                <svg
                    class="h-4 w-4 shrink-0"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    stroke-width="1.8"
                    aria-hidden="true"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M12 9v4m0 4h.01M10.3 3.9l-8.5 14.7A2 2 0 003.5 21h17a2 2 0 001.7-2.4L13.7 3.9a2 2 0 00-3.4 0z"
                    />
                </svg>

                <p>
                    At least two active meters must be registered before a replacement can be recorded.
                </p>

            </div>

        @endif

        {{-- Meter replacement form --}}
        <form
            method="POST"
            action="{{ route('meter-replacements.store') }}"
            class="space-y-4"
        >

            @csrf

            <x-card
                title="Meter Replacement Information"
                description="Identify the old and replacement meters and record their readings."
                class="aq-registration-card overflow-hidden"
            >

                <div class="space-y-3">

                    {{-- Meter identification --}}
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">

                        {{-- Old Meter Number --}}
                        <div>

                            <label for="old_meter_number" class="aq-label">
                                Old Meter Number
                                <span class="text-red-500">*</span>
                            </label>

                            <select
                                name="old_meter_number"
                                id="old_meter_number"
                                required
                                class="aq-input mt-1"
                            >

                                <option value="">Select old meter</option>

                                @foreach ($meters as $meter)

                                    <option
                                        value="{{ $meter->meter_number }}"
                                        data-connection="{{ $meter->service_connection_id }}"
                                        @selected(old('old_meter_number') === $meter->meter_number)
                                    >
                                        {{ $meter->meter_number }}
                                        &mdash;
                                        {{ $meter->first_name }} {{ $meter->last_name }}
                                    </option>

                                @endforeach

                            </select>

                            @error('old_meter_number')
                                <p class="mt-1 text-xs text-red-600">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>

                        {{-- New Meter Number --}}
                        <div>

                            <label for="new_meter_number" class="aq-label">
                                New Meter Number
                                <span class="text-red-500">*</span>
                            </label>

                            <select
                                name="new_meter_number"
                                id="new_meter_number"
                                required
                                class="aq-input mt-1"
                            >

                                <option value="">Select replacement meter</option>

                                @foreach ($meters as $meter)

                                    <option
                                        value="{{ $meter->meter_number }}"
                                        data-connection="{{ $meter->service_connection_id }}"
                                        @selected(old('new_meter_number') === $meter->meter_number)
                                    >
                                        {{ $meter->meter_number }}
                                        &mdash;
                                        {{ $meter->first_name }} {{ $meter->last_name }}
                                    </option>

                                @endforeach

                            </select>

                            <p class="mt-1 text-xs text-slate-500">
                                The replacement meter must belong to the same service connection.
                            </p>

                            @error('new_meter_number')
                                <p class="mt-1 text-xs text-red-600">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>

                        {{-- Replacement Date --}}
                        <div>

                            <label for="replacement_date" class="aq-label">
                                Replacement Date
                                <span class="text-red-500">*</span>
                            </label>

                            <input
                                type="date"
                                id="replacement_date"
                                name="replacement_date"
                                value="{{ old('replacement_date', now('Asia/Manila')->toDateString()) }}"
                                max="{{ now('Asia/Manila')->toDateString() }}"
                                required
                                class="aq-input mt-1"
                            >

                            @error('replacement_date')
                                <p class="mt-1 text-xs text-red-600">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>

                    </div>

                    {{-- Meter reading details --}}
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">

                        {{-- Old Final Reading --}}
                        <div>

                            <label for="old_final_reading" class="aq-label">
                                Old Meter Final Reading (m&sup3;)
                                <span class="text-red-500">*</span>
                            </label>

                            <input
                                type="number"
                                id="old_final_reading"
                                name="old_final_reading"
                                min="0"
                                max="99999999999.999"
                                step="0.001"
                                value="{{ old('old_final_reading') }}"
                                placeholder="0.000"
                                required
                                class="aq-input mt-1"
                            >

                            <p class="mt-1 text-xs text-slate-500">
                                Record the final observation of the old meter.
                            </p>

                            @error('old_final_reading')
                                <p class="mt-1 text-xs text-red-600">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>

                        {{-- New Initial Reading --}}
                        <div>

                            <label for="new_initial_reading" class="aq-label">
                                New Meter Initial Reading (m&sup3;)
                                <span class="text-red-500">*</span>
                            </label>

                            <input
                                type="number"
                                id="new_initial_reading"
                                name="new_initial_reading"
                                min="0"
                                max="99999999999.999"
                                step="0.001"
                                value="{{ old('new_initial_reading', '0.000') }}"
                                required
                                class="aq-input mt-1"
                            >

                            <p class="mt-1 text-xs text-slate-500">
                                Record the starting observation of the replacement meter.
                            </p>

                            @error('new_initial_reading')
                                <p class="mt-1 text-xs text-red-600">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>

                    </div>

                    {{-- Replacement Reason --}}
                    <div>

                        <label for="reason" class="aq-label">
                            Replacement Reason
                            <span class="text-red-500">*</span>
                        </label>

                        <textarea
                            name="reason"
                            id="reason"
                            rows="2"
                            minlength="5"
                            maxlength="1000"
                            required
                            placeholder="Explain why the meter is being replaced."
                            class="aq-input mt-1"
                        >{{ old('reason') }}</textarea>

                        @error('reason')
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
                    href="{{ route('meter-replacements.index') }}"
                    class="aq-button-secondary"
                >
                    Cancel
                </a>

                <button
                    type="submit"
                    @disabled($meters->count() < 2)
                    class="aq-button-primary disabled:opacity-50
                           disabled:cursor-not-allowed"
                >
                    Save Replacement
                </button>

            </div>

        </form>

    </div>

    {{-- Preserve same-service-connection filtering --}}
    <script>

        function initializeMeterReplacementForm() {

            const oldMeter = document.getElementById('old_meter_number');
            const newMeter = document.getElementById('new_meter_number');

            if (!oldMeter || !newMeter) {
                return;
            }

            function updateNewMeterOptions() {

                const oldOption = oldMeter.options[oldMeter.selectedIndex];
                const oldConnection = oldOption?.dataset.connection;

                Array.from(newMeter.options).forEach(option => {

                    if (!option.value) {
                        option.hidden = false;
                        return;
                    }

                    const sameMeter = option.value === oldMeter.value;

                    const differentConnection =
                        oldConnection &&
                        option.dataset.connection !== oldConnection;

                    option.hidden = sameMeter || differentConnection;

                });

                const selectedOption =
                    newMeter.options[newMeter.selectedIndex];

                if (selectedOption?.hidden) {
                    newMeter.value = '';
                }

            }

            oldMeter.addEventListener('change', updateNewMeterOptions);

            updateNewMeterOptions();

        }

        if (document.readyState === 'loading') {

            document.addEventListener(
                'DOMContentLoaded',
                initializeMeterReplacementForm
            );

        } else {

            initializeMeterReplacementForm();

        }

    </script>

</x-app-layout>
