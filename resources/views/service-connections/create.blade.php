<x-app-layout>

    @push('styles')
        <style>
            .aq-service-registration .aq-registration-card {
                border: 1px solid #9fbfb9;
            }

            .aq-service-registration .aq-registration-card > div:first-child {
                background-color: #cce5e0;
                border-bottom: 1px solid #b8d4ce;
            }

            .aq-service-registration .aq-label {
                display: block;
                font-size: 12px;
                line-height: 17px;
            }

            .aq-service-registration .aq-input {
                width: 100%;
                min-height: 36px;
                padding: 7px 11px;
                font-size: 13px;
                line-height: 20px;
                border-radius: 7px;
            }

            .aq-service-registration textarea.aq-input {
                min-height: 64px;
                resize: vertical;
            }

            .aq-service-registration .aq-button-primary,
            .aq-service-registration .aq-button-secondary {
                min-height: 36px;
                padding: 7px 12px;
                font-size: 12px;
                line-height: 20px;
            }

            @media (max-width: 639px) {
                .aq-service-registration .aq-input,
                .aq-service-registration .aq-button-primary,
                .aq-service-registration .aq-button-secondary {
                    min-height: 44px;
                }

                .aq-service-registration .aq-input {
                    font-size: 16px;
                }
            }
        </style>
    @endpush

    <div class="aq-service-registration space-y-4">

        {{-- Page heading --}}
        <x-page-heading
            title="Register Service Connection"
            description="Register a new water service connection."
        >

            <x-slot name="actions">

                <a
                    href="{{ route('service-connections.index') }}"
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

                    Back to Service Connections
                </a>

            </x-slot>

        </x-page-heading>

        {{-- Registration form --}}
        <form
            method="POST"
            action="{{ route('service-connections.store') }}"
            class="space-y-4"
        >

            @csrf

            {{-- Service connection information --}}
            <x-card
                title="Service Connection Information"
                description="Enter the connection number and location information."
                class="aq-registration-card overflow-hidden"
            >

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">

                    {{-- Connection Number --}}
                    <div>

                        <label for="connection_number" class="aq-label">
                            Connection Number
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="text"
                            id="connection_number"
                            name="connection_number"
                            value="{{ old('connection_number') }}"
                            placeholder="e.g. SC-0001"
                            maxlength="40"
                            required
                            autofocus
                            class="aq-input mt-1"
                        >

                        @error('connection_number')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                        <p class="mt-1 text-xs text-slate-500">
                            Unique number. Letters, numbers, and hyphens are allowed.
                        </p>

                    </div>

                    {{-- Barangay --}}
                    <div>

                        <label for="barangay" class="aq-label">
                            Barangay
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="text"
                            id="barangay"
                            name="barangay"
                            value="{{ old('barangay') }}"
                            placeholder="Enter barangay"
                            maxlength="100"
                            required
                            class="aq-input mt-1"
                        >

                        @error('barangay')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Connection Date --}}
                    <div>

                        <label for="connection_date" class="aq-label">
                            Connection Date
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="date"
                            id="connection_date"
                            name="connection_date"
                            value="{{ old('connection_date', now('Asia/Manila')->toDateString()) }}"
                            max="{{ now('Asia/Manila')->toDateString() }}"
                            required
                            class="aq-input mt-1"
                        >

                        @error('connection_date')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                        <p class="mt-1 text-xs text-slate-500">
                            Future connection dates are not allowed.
                        </p>

                    </div>

                    {{-- Service Address --}}
                    <div class="sm:col-span-2 xl:col-span-3">

                        <label for="service_address" class="aq-label">
                            Service Address
                            <span class="text-red-500">*</span>
                        </label>

                        <textarea
                            id="service_address"
                            name="service_address"
                            rows="2"
                            maxlength="1000"
                            required
                            placeholder="Enter complete service address"
                            class="aq-input mt-1"
                        >{{ old('service_address') }}</textarea>

                        @error('service_address')
                            <p class="mt-1 text-xs text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                        <p class="mt-1 text-xs text-slate-500">
                            Provide the complete location of the water service connection.
                        </p>

                    </div>

                </div>

            </x-card>

            {{-- Automatic registration information --}}
            <x-card
                title="Registration Information"
                description="The following information will be assigned automatically."
                class="aq-registration-card overflow-hidden"
            >

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">

                    {{-- Initial Status --}}
                    <div class="rounded-lg border border-slate-200 bg-slate-50/50 p-3">

                        <p class="text-xs text-slate-500">
                            Initial Connection Status
                        </p>

                        <div class="mt-1.5">
                            <x-status-badge status="ACTIVE" />
                        </div>

                        <p class="mt-1 text-xs text-slate-500">
                            Automatically assigned upon registration.
                        </p>

                    </div>

                    {{-- Ownership Version --}}
                    <div class="rounded-lg border border-slate-200 bg-slate-50/50 p-3">

                        <p class="text-xs text-slate-500">
                            Initial Ownership Version
                        </p>

                        <p class="mt-1.5 text-sm font-semibold text-slate-900">
                            1
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            Initial ownership version.
                        </p>

                    </div>

                    {{-- Registered By --}}
                    <div class="rounded-lg border border-slate-200 bg-slate-50/50 p-3">

                        <p class="text-xs text-slate-500">
                            Registered By
                        </p>

                        <p class="mt-1.5 break-words text-sm font-semibold text-slate-900">
                            {{ auth()->user()->full_name }}
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            Current authenticated administrator.
                        </p>

                    </div>

                </div>

            </x-card>

            {{-- Form actions --}}
            <div class="flex flex-col-reverse justify-end gap-2 sm:flex-row">

                <a
                    href="{{ route('service-connections.index') }}"
                    class="aq-button-secondary"
                >
                    Cancel
                </a>

                <button
                    type="submit"
                    class="aq-button-primary"
                >
                    Register Service Connection
                </button>

            </div>

        </form>

    </div>

</x-app-layout>
