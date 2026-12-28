<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">
            Register Meter Replacement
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

                @if($meters->count() < 2)
                    <div class="mb-5 p-4 bg-yellow-100 text-yellow-800 rounded-lg">
                        At least two active meters must be registered before a replacement can be recorded.
                    </div>
                @endif

                <form method="POST"
                      action="{{ route('meter-replacements.store') }}"
                      class="space-y-6">

                    @csrf

                    {{-- Old meter --}}
                    <div>
                        <label class="block text-sm font-medium mb-2">
                            Old Meter Number
                        </label>

                        <select name="old_meter_number"
                                id="old_meter_number"
                                required
                                class="w-full rounded-lg border-gray-300">

                            <option value="">Select old meter</option>

                            @foreach($meters as $meter)
                                <option value="{{ $meter->meter_number }}"
                                    data-connection="{{ $meter->service_connection_id }}"
                                    @selected(old('old_meter_number') === $meter->meter_number)>

                                    {{ $meter->meter_number }}
                                    - {{ $meter->first_name }} {{ $meter->last_name }}

                                </option>
                            @endforeach

                        </select>

                        @error('old_meter_number')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- New meter --}}
                    <div>
                        <label class="block text-sm font-medium mb-2">
                            New Meter Number
                        </label>

                        <select name="new_meter_number"
                                id="new_meter_number"
                                required
                                class="w-full rounded-lg border-gray-300">

                            <option value="">Select replacement meter</option>

                            @foreach($meters as $meter)
                                <option value="{{ $meter->meter_number }}"
                                    data-connection="{{ $meter->service_connection_id }}"
                                    @selected(old('new_meter_number') === $meter->meter_number)>

                                    {{ $meter->meter_number }}
                                    - {{ $meter->first_name }} {{ $meter->last_name }}

                                </option>
                            @endforeach

                        </select>

                        <p class="mt-1 text-xs text-gray-500">
                            The replacement meter must belong to the same service connection.
                        </p>

                        @error('new_meter_number')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Replacement date --}}
                    <div>
                        <label class="block text-sm font-medium mb-2">
                            Replacement Date
                        </label>

                        <input type="date"
                               name="replacement_date"
                               value="{{ old('replacement_date', now('Asia/Manila')->toDateString()) }}"
                               max="{{ now('Asia/Manila')->toDateString() }}"
                               required
                               class="w-full rounded-lg border-gray-300">

                        @error('replacement_date')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Old final reading --}}
                    <div>
                        <label class="block text-sm font-medium mb-2">
                            Old Meter Final Reading (m³)
                        </label>

                        <input type="number"
                               name="old_final_reading"
                               min="0"
                               max="99999999999.999"
                               step="0.001"
                               value="{{ old('old_final_reading') }}"
                               required
                               class="w-full rounded-lg border-gray-300">

                        <p class="mt-1 text-xs text-gray-500">
                            Record the final observation of the old meter.
                        </p>

                        @error('old_final_reading')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- New initial reading --}}
                    <div>
                        <label class="block text-sm font-medium mb-2">
                            New Meter Initial Reading (m³)
                        </label>

                        <input type="number"
                               name="new_initial_reading"
                               min="0"
                               max="99999999999.999"
                               step="0.001"
                               value="{{ old('new_initial_reading', '0.000') }}"
                               required
                               class="w-full rounded-lg border-gray-300">

                        <p class="mt-1 text-xs text-gray-500">
                            Record the starting observation of the replacement meter.
                        </p>

                        @error('new_initial_reading')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Reason --}}
                    <div>
                        <label class="block text-sm font-medium mb-2">
                            Replacement Reason
                        </label>

                        <textarea name="reason"
                                  rows="4"
                                  minlength="5"
                                  maxlength="1000"
                                  required
                                  class="w-full rounded-lg border-gray-300"
                                  placeholder="Explain why the meter is being replaced.">{{ old('reason') }}</textarea>

                        @error('reason')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Actions --}}
                    <div class="flex justify-end gap-3">

                        <a href="{{ route('meter-replacements.index') }}"
                           class="px-4 py-2 bg-gray-200 rounded-lg hover:bg-gray-300">
                            Cancel
                        </a>

                        <button type="submit"
                                @disabled($meters->count() < 2)
                                class="px-5 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50">
                            Save Replacement
                        </button>

                    </div>

                </form>

            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {

            const oldMeter = document.getElementById('old_meter_number');
            const newMeter = document.getElementById('new_meter_number');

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

        });
    </script>
</x-app-layout>
