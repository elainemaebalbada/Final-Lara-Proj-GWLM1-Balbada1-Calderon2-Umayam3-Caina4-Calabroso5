<x-app-layout>

    @push('styles')
        <style>
            .aq-classification-registration .aq-registration-card {
                border: 1px solid #9fbfb9;
            }

            .aq-classification-registration .aq-registration-card > div:first-child {
                background-color: #cce5e0;
                border-bottom: 1px solid #b8d4ce;
            }

            .aq-classification-registration .aq-label {
                display: block;
                font-size: 12px;
                line-height: 17px;
            }

            .aq-classification-registration .aq-input {
                width: 100%;
                min-height: 36px;
                padding: 7px 11px;
                font-size: 13px;
                line-height: 20px;
                border-radius: 7px;
            }

            .aq-classification-registration textarea.aq-input {
                min-height: 64px;
                resize: vertical;
            }

            .aq-classification-registration .aq-button-primary,
            .aq-classification-registration .aq-button-secondary {
                min-height: 36px;
                padding: 7px 12px;
                font-size: 12px;
                line-height: 20px;
            }

            @media (max-width: 639px) {
                .aq-classification-registration .aq-input,
                .aq-classification-registration .aq-button-primary,
                .aq-classification-registration .aq-button-secondary {
                    min-height: 44px;
                }

                .aq-classification-registration .aq-input {
                    font-size: 16px;
                }
            }
        </style>
    @endpush

    <div class="aq-classification-registration space-y-4">

        {{-- Page heading --}}
        <x-page-heading
            title="Add Classification"
            description="Register a new water service classification."
        >

            <x-slot name="actions">

                <a
                    href="{{ route('classifications.index') }}"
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

                    Back to Classifications

                </a>

            </x-slot>

        </x-page-heading>

        {{-- Classification registration form --}}
        <form
            method="POST"
            action="{{ route('classifications.store') }}"
            class="space-y-4"
        >

            @csrf

            <x-card
                title="Classification Information"
                description="Enter the classification code and details."
                class="aq-registration-card overflow-hidden"
            >

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">

                    {{-- Classification Code --}}
                    <div>

                        <label for="code" class="aq-label">
                            Classification Code
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="text"
                            id="code"
                            name="code"
                            value="{{ old('code') }}"
                            maxlength="20"
                            required
                            placeholder="e.g. RES"
                            class="aq-input mt-1 uppercase"
                        >

                        <p class="mt-1 text-xs text-slate-500">
                            Use a unique code of up to 20 characters.
                        </p>

                        @error('code')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Classification Name --}}
                    <div>

                        <label for="name" class="aq-label">
                            Classification Name
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="text"
                            id="name"
                            name="name"
                            value="{{ old('name') }}"
                            maxlength="100"
                            required
                            placeholder="e.g. Residential"
                            class="aq-input mt-1"
                        >

                        @error('name')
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
                            placeholder="Provide a short description of this classification..."
                            class="aq-input mt-1"
                        >{{ old('description') }}</textarea>

                        @error('description')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Default classification status --}}
                    <div class="sm:col-span-2 rounded-lg border
                                border-emerald-200 bg-emerald-50/70 p-3">

                        <div class="flex items-center gap-2">

                            <svg
                                class="h-4 w-4 text-emerald-700"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                stroke-width="1.8"
                                aria-hidden="true"
                            >

                                <circle cx="12" cy="12" r="9" />

                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="m8 12 3 3 5-6"
                                />

                            </svg>

                            <p class="text-xs font-semibold text-emerald-800">
                                Default status: Active
                            </p>

                        </div>

                        <p class="mt-1 text-xs text-emerald-700">
                            Newly created classifications are automatically
                            activated and can receive new assignments.
                        </p>

                    </div>

                </div>

            </x-card>

            {{-- Form actions --}}
            <div class="flex flex-col-reverse justify-end gap-2 sm:flex-row">

                <a
                    href="{{ route('classifications.index') }}"
                    class="aq-button-secondary"
                >
                    Cancel
                </a>

                <button
                    type="submit"
                    class="aq-button-primary"
                >
                    Save Classification
                </button>

            </div>

        </form>

    </div>

</x-app-layout>
