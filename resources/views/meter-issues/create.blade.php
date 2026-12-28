<x-app-layout>

    @push('styles')
        <style>
            .aq-meter-issue-registration .aq-registration-card {
                border: 1px solid #9fbfb9;
            }

            .aq-meter-issue-registration .aq-registration-card > div:first-child {
                background-color: #cce5e0;
                border-bottom: 1px solid #b8d4ce;
            }

            .aq-meter-issue-registration .aq-label {
                display: block;
                font-size: 12px;
                line-height: 17px;
            }

            .aq-meter-issue-registration .aq-input {
                width: 100%;
                min-height: 36px;
                padding: 7px 11px;
                font-size: 13px;
                line-height: 20px;
                border-radius: 7px;
            }

            .aq-meter-issue-registration select.aq-input {
                padding-right: 32px;
            }

            .aq-meter-issue-registration textarea.aq-input {
                min-height: 76px;
                resize: vertical;
            }

            .aq-meter-issue-registration .aq-button-primary,
            .aq-meter-issue-registration .aq-button-secondary {
                min-height: 36px;
                padding: 7px 12px;
                font-size: 12px;
                line-height: 20px;
            }

            @media (max-width: 639px) {
                .aq-meter-issue-registration .aq-input,
                .aq-meter-issue-registration .aq-button-primary,
                .aq-meter-issue-registration .aq-button-secondary {
                    min-height: 44px;
                }

                .aq-meter-issue-registration .aq-input {
                    font-size: 16px;
                }
            }
        </style>
    @endpush

    <div class="aq-meter-issue-registration space-y-4">

        {{-- Page heading --}}
        <x-page-heading
            title="Report Meter Issue"
            description="Report problems involving water meters or service connections."
        >

            <x-slot name="actions">

                <a
                    href="{{ route('meter-issues.index') }}"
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

                    Back to Meter Issues

                </a>

            </x-slot>

        </x-page-heading>

        {{-- Meter issue form --}}
        <form
            method="POST"
            action="{{ route('meter-issues.store') }}"
            class="space-y-4"
        >

            @csrf

            <x-card
                title="Meter Issue Information"
                description="Identify the affected meter and describe the reported problem."
                class="aq-registration-card overflow-hidden"
            >

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">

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

                                    @if ($meter->establishment_name)
                                        ({{ $meter->establishment_name }})
                                    @endif

                                </option>

                            @endforeach

                        </select>

                        @error('meter_number')

                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>

                        @enderror

                    </div>

                    {{-- Issue Type --}}
                    <div>

                        <label for="issue_type" class="aq-label">
                            Issue Type
                            <span class="text-red-500">*</span>
                        </label>

                        <select
                            name="issue_type"
                            id="issue_type"
                            required
                            class="aq-input mt-1"
                        >

                            <option value="">Select issue type</option>

                            @foreach ($issueTypes as $type)

                                <option
                                    value="{{ $type }}"
                                    @selected(old('issue_type') === $type)
                                >
                                    {{ ucwords(strtolower(str_replace('_', ' ', $type))) }}
                                </option>

                            @endforeach

                        </select>

                        @error('issue_type')

                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>

                        @enderror

                    </div>

                    {{-- Date Reported --}}
                    <div>

                        <label for="reported_at" class="aq-label">
                            Date Reported
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="date"
                            id="reported_at"
                            name="reported_at"
                            value="{{ old('reported_at', now('Asia/Manila')->toDateString()) }}"
                            max="{{ now('Asia/Manila')->toDateString() }}"
                            required
                            class="aq-input mt-1"
                        >

                        @error('reported_at')

                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>

                        @enderror

                    </div>

                    {{-- Issue Description --}}
                    <div class="sm:col-span-2 xl:col-span-3">

                        <label for="description" class="aq-label">
                            Issue Description
                            <span class="text-red-500">*</span>
                        </label>

                        <textarea
                            name="description"
                            id="description"
                            rows="3"
                            maxlength="5000"
                            required
                            placeholder="Describe the problem observed with the meter or water service."
                            class="aq-input mt-1"
                        >{{ old('description') }}</textarea>

                        @error('description')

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
                    href="{{ route('meter-issues.index') }}"
                    class="aq-button-secondary"
                >
                    Cancel
                </a>

                <button
                    type="submit"
                    class="aq-button-primary"
                >
                    Submit Report
                </button>

            </div>

        </form>

    </div>

</x-app-layout>
