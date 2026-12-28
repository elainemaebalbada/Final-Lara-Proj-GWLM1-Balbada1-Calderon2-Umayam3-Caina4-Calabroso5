<x-app-layout>
    @push('styles')
        <style>
            .aq-concessionaire-registration .aq-registration-card {
                border: 1px solid #9fbfb9;
            }

            .aq-concessionaire-registration .aq-label {
                font-size: 12px;
                line-height: 17px;
            }

            .aq-concessionaire-registration .aq-input {
                min-height: 36px;
                font-size: 13px;
                line-height: 20px;
                padding: 7px 11px;
                border-radius: 7px;
            }

            .aq-concessionaire-registration select.aq-input {
                padding-right: 32px;
            }

            .aq-concessionaire-registration .aq-button-primary,
            .aq-concessionaire-registration .aq-button-secondary {
                min-height: 36px;
                font-size: 12px;
                padding: 7px 12px;
            }

            @media (max-width: 640px) {
                .aq-concessionaire-registration .aq-input {
                    min-height: 40px;
                }
            }

            .aq-concessionaire-registration
            div:has(> input[required], > select[required], > textarea[required])
            > label::after {
                content: " *";
                color: #ef4444;
                font-weight: 600;
            }

        </style>
    @endpush

    <div class="aq-concessionaire-registration space-y-4">

        <x-page-heading
            title="Register Concessionaire"
            description="Register a new water service customer and assign their meter information."
        >
            <x-slot name="actions">
                <a href="{{ route('concessionaires.index') }}"
                   class="aq-button-secondary inline-flex items-center gap-2">

                    <svg class="h-4 w-4"
                         fill="none"
                         viewBox="0 0 24 24"
                         stroke="currentColor"
                         stroke-width="2"
                         aria-hidden="true">

                        <path stroke-linecap="round"
                              stroke-linejoin="round"
                              d="M15 19l-7-7 7-7"/>

                    </svg>

                    Back to Concessionaires
                </a>
            </x-slot>
        </x-page-heading>

        <form method="POST"
              action="{{ route('concessionaires.store') }}"
              class="space-y-4">

            @csrf

            {{-- Service information --}}
            <x-card
                title="Service Information"
                description="Select the existing service connection and classification."
                class="aq-registration-card overflow-hidden"
            >

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">

                    <div>
                        <x-input-label
                            for="service_connection_id"
                            value="Service Connection"
                        />

                        <select
                            id="service_connection_id"
                            name="service_connection_id"
                            class="aq-input mt-1"
                            required
                        >
                            <option value="">Select service connection</option>

                            @foreach ($serviceConnections as $connection)
                                <option
                                    value="{{ $connection->id }}"
                                    @selected(old('service_connection_id') == $connection->id)
                                >
                                    {{ $connection->connection_number }}
                                    &mdash; {{ $connection->barangay }}
                                </option>
                            @endforeach
                        </select>

                        @if (count($serviceConnections) === 0)
                            <p class="mt-1.5 text-xs text-amber-700">
                                No service connections available.
                                <a
                                    href="{{ route('service-connections.create') }}"
                                    class="font-semibold underline"
                                >
                                    Create one first.
                                </a>
                            </p>
                        @endif

                        <x-input-error
                            :messages="$errors->get('service_connection_id')"
                            class="mt-1"
                        />
                    </div>

                    <div>
                        <x-input-label
                            for="classification_id"
                            value="Classification"
                        />

                        <select
                            id="classification_id"
                            name="classification_id"
                            class="aq-input mt-1"
                            required
                        >
                            <option value="">Select classification</option>

                            @foreach ($classifications as $classification)
                                <option
                                    value="{{ $classification->id }}"
                                    @selected(old('classification_id') == $classification->id)
                                >
                                    {{ $classification->name }}
                                </option>
                            @endforeach
                        </select>

                        <x-input-error
                            :messages="$errors->get('classification_id')"
                            class="mt-1"
                        />
                    </div>

                    <div>
                        <x-input-label
                            for="meter_number"
                            value="Meter Number"
                        />

                        <x-text-input
                            id="meter_number"
                            name="meter_number"
                            type="text"
                            class="mt-1"
                            value="{{ old('meter_number') }}"
                            placeholder="Enter meter number"
                            maxlength="50"
                            required
                        />

                        <x-input-error
                            :messages="$errors->get('meter_number')"
                            class="mt-1"
                        />
                    </div>

                </div>

            </x-card>

            {{-- Customer information --}}
            <x-card
                title="Customer Information"
                description="Enter the registered concessionaire's personal or establishment details."
                class="aq-registration-card overflow-hidden"
            >

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-6">

                    <div class="xl:col-span-2">
                        <x-input-label for="first_name" value="First Name" />

                        <x-text-input
                            id="first_name"
                            name="first_name"
                            type="text"
                            class="mt-1"
                            value="{{ old('first_name') }}"
                            required
                        />

                        <x-input-error
                            :messages="$errors->get('first_name')"
                            class="mt-1"
                        />
                    </div>

                    <div class="xl:col-span-2">
                        <x-input-label
                            for="middle_name"
                            value="Middle Name (Optional)"
                        />

                        <x-text-input
                            id="middle_name"
                            name="middle_name"
                            type="text"
                            class="mt-1"
                            value="{{ old('middle_name') }}"
                        />

                        <x-input-error
                            :messages="$errors->get('middle_name')"
                            class="mt-1"
                        />
                    </div>

                    <div class="xl:col-span-2">
                        <x-input-label for="last_name" value="Last Name" />

                        <x-text-input
                            id="last_name"
                            name="last_name"
                            type="text"
                            class="mt-1"
                            value="{{ old('last_name') }}"
                            required
                        />

                        <x-input-error
                            :messages="$errors->get('last_name')"
                            class="mt-1"
                        />
                    </div>

                    <div class="xl:col-span-3">
                        <x-input-label
                            for="establishment_name"
                            value="Establishment Name (Optional)"
                        />

                        <x-text-input
                            id="establishment_name"
                            name="establishment_name"
                            type="text"
                            class="mt-1"
                            value="{{ old('establishment_name') }}"
                            placeholder="Business or establishment"
                        />

                        <x-input-error
                            :messages="$errors->get('establishment_name')"
                            class="mt-1"
                        />
                    </div>

                    <div class="xl:col-span-3">
                        <x-input-label
                            for="contact_number"
                            value="Contact Number (Optional)"
                        />

                        <x-text-input
                            id="contact_number"
                            name="contact_number"
                            type="tel"
                            class="mt-1"
                            value="{{ old('contact_number') }}"
                            placeholder="Enter contact number"
                        />

                        <x-input-error
                            :messages="$errors->get('contact_number')"
                            class="mt-1"
                        />
                    </div>

                </div>

            </x-card>

            {{-- Meter installation --}}
            <x-card
                title="Meter Installation Details"
                description="Record the installation date and initial meter reading."
                class="aq-registration-card overflow-hidden"
            >

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">

                    <div>
                        <x-input-label
                            for="installation_date"
                            value="Installation Date"
                        />

                        <x-text-input
                            id="installation_date"
                            name="installation_date"
                            type="date"
                            class="mt-1"
                            value="{{ old('installation_date') }}"
                            required
                        />

                        <x-input-error
                            :messages="$errors->get('installation_date')"
                            class="mt-1"
                        />
                    </div>

                    <div>
                        <x-input-label
                            for="initial_reading"
                            value="Initial Meter Reading (m³)"
                        />

                        <x-text-input
                            id="initial_reading"
                            name="initial_reading"
                            type="number"
                            step="0.001"
                            min="0"
                            class="mt-1"
                            value="{{ old('initial_reading') }}"
                            placeholder="0.000"
                            required
                        />

                        <x-input-error
                            :messages="$errors->get('initial_reading')"
                            class="mt-1"
                        />
                    </div>

                </div>

            </x-card>

            {{-- Form actions --}}
            <div class="flex flex-col-reverse justify-end gap-2 sm:flex-row">

                <a
                    href="{{ route('concessionaires.index') }}"
                    class="aq-button-secondary"
                >
                    Cancel
                </a>

                <x-primary-button>
                    Register Concessionaire
                </x-primary-button>

            </div>

        </form>

    </div>
</x-app-layout>
