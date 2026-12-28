<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">
            Record Meter Reading
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">

            <div class="bg-white shadow-sm rounded-lg p-6">

                @if($errors->any())
                    <div class="mb-5 p-4 bg-red-100 text-red-800 rounded-lg">
                        <p class="font-semibold mb-2">
                            Please correct the following:
                        </p>

                        <ul class="list-disc pl-5 text-sm">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST"
                      action="{{ route('meter-readings.store') }}"
                      class="space-y-6">

                    @csrf

                    <div>
                        <label class="block text-sm font-medium mb-2">
                            Meter Number
                        </label>

                        <select name="meter_number"
                                id="meter_number"
                                required
                                class="w-full rounded-lg border-gray-300">

                            <option value="">Select a meter</option>

                            @foreach($meters as $meter)
                                <option value="{{ $meter->meter_number }}"
                                    @selected(old('meter_number') === $meter->meter_number)>

                                    {{ $meter->meter_number }}
                                    —
                                    {{ trim($meter->first_name . ' ' . $meter->last_name) }}

                                </option>
                            @endforeach

                        </select>

                        @error('meter_number')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-2">
                            Reading Type
                        </label>

                        <select name="reading_type"
                                id="reading_type"
                                required
                                class="w-full rounded-lg border-gray-300">

                            <option value="">Select reading type</option>

                            @foreach($types as $type)

                                @if(in_array($type->value, ['INITIAL', 'REGULAR', 'RECONNECTION'], true) && ($type->value !== 'RECONNECTION' || auth()->user()->isAdmin()))

                                    <option value="{{ $type->value }}"
                                        @selected(old('reading_type') === $type->value)>

                                        {{ $type->label() }}

                                    </option>

                                @endif

                            @endforeach

                        </select>

                        @error('reading_type')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-2">
                            Actual Reading Date
                        </label>

                        <input type="date"
                               name="reading_date"
                               value="{{ old('reading_date', now('Asia/Manila')->toDateString()) }}"
                               max="{{ now('Asia/Manila')->toDateString() }}"
                               required
                               class="w-full rounded-lg border-gray-300">

                        @error('reading_date')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div id="billing_period_group">
                        <label class="block text-sm font-medium mb-2">
                            Billing Period
                        </label>

                        <input type="date"
                               name="billing_period"
                               id="billing_period"
                               value="{{ old('billing_period') }}"
                               class="w-full rounded-lg border-gray-300">

                        <p class="mt-1 text-xs text-gray-500">
                            Use the first day of the applicable billing month.
                        </p>

                        @error('billing_period')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div id="current_reading_group">
                        <label class="block text-sm font-medium mb-2">
                            Current Meter Reading (m³)
                        </label>

                        <input type="number"
                               name="current_reading"
                               id="current_reading"
                               min="0"
                               step="0.001"
                               value="{{ old('current_reading') }}"
                               class="w-full rounded-lg border-gray-300">

                        <p class="mt-1 text-xs text-gray-500">
                            Enter the actual meter observation. Consumption will be calculated by the server.
                        </p>

                        @error('current_reading')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div id="reason_group" class="hidden">
                        <label class="block text-sm font-medium mb-2">
                            Reconnection Reason
                        </label>

                        <textarea name="reason"
                                  id="reason"
                                  rows="3"
                                  class="w-full rounded-lg border-gray-300"
                                  placeholder="Explain why the connection is being reconnected.">{{ old('reason') }}</textarea>

                        @error('reason')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-2">
                            Remarks
                        </label>

                        <textarea name="remarks"
                                  rows="3"
                                  maxlength="5000"
                                  class="w-full rounded-lg border-gray-300"
                                  placeholder="Optional observations or notes">{{ old('remarks') }}</textarea>

                        @error('remarks')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex justify-end gap-3">

                        <a href="{{ route('meter-readings.index') }}"
                           class="px-4 py-2 bg-gray-200 rounded-lg hover:bg-gray-300">
                            Cancel
                        </a>

                        <button type="submit"
                                class="px-5 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            Save Reading
                        </button>

                    </div>

                </form>

            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {

            const typeSelect = document.getElementById('reading_type');

            const billingGroup = document.getElementById('billing_period_group');
            const billingInput = document.getElementById('billing_period');

            const readingGroup = document.getElementById('current_reading_group');
            const readingInput = document.getElementById('current_reading');

            const reasonGroup = document.getElementById('reason_group');
            const reasonInput = document.getElementById('reason');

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
        });
    </script>
</x-app-layout>
