<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">
            Report Meter Issue
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">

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
                      action="{{ route('meter-issues.store') }}"
                      class="space-y-6">

                    @csrf

                    <div>
                        <label class="block text-sm font-medium mb-2">
                            Meter Number
                        </label>

                        <select name="meter_number"
                                required
                                class="w-full rounded-lg border-gray-300">

                            <option value="">Select a meter</option>

                            @foreach($meters as $meter)
                                <option value="{{ $meter->meter_number }}"
                                    @selected(old('meter_number') === $meter->meter_number)>

                                    {{ $meter->meter_number }}
                                    —
                                    {{ trim($meter->first_name . ' ' . $meter->last_name) }}

                                    @if($meter->establishment_name)
                                        ({{ $meter->establishment_name }})
                                    @endif

                                </option>
                            @endforeach

                        </select>

                        @error('meter_number')
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-2">
                            Issue Type
                        </label>

                        <select name="issue_type"
                                required
                                class="w-full rounded-lg border-gray-300">

                            <option value="">Select issue type</option>

                            @foreach($issueTypes as $type)
                                <option value="{{ $type }}"
                                    @selected(old('issue_type') === $type)>

                                    {{ ucwords(strtolower(str_replace('_', ' ', $type))) }}

                                </option>
                            @endforeach

                        </select>

                        @error('issue_type')
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-2">
                            Date Reported
                        </label>

                        <input type="date"
                               name="reported_at"
                               value="{{ old('reported_at', now('Asia/Manila')->toDateString()) }}"
                               max="{{ now('Asia/Manila')->toDateString() }}"
                               required
                               class="w-full rounded-lg border-gray-300">

                        @error('reported_at')
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-2">
                            Issue Description
                        </label>

                        <textarea name="description"
                                  rows="5"
                                  maxlength="5000"
                                  required
                                  class="w-full rounded-lg border-gray-300"
                                  placeholder="Describe the problem observed with the meter or water service.">{{ old('description') }}</textarea>

                        @error('description')
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    <div class="flex justify-end gap-3">

                        <a href="{{ route('meter-issues.index') }}"
                           class="px-4 py-2 bg-gray-200 rounded-lg hover:bg-gray-300">
                            Cancel
                        </a>

                        <button type="submit"
                                class="px-5 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            Submit Report
                        </button>

                    </div>

                </form>

            </div>
        </div>
    </div>
</x-app-layout>
