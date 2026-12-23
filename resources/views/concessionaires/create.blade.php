<x-app-layout>
    <div class="space-y-6">

        <x-page-heading
            title="Register Concessionaire"
            description="Register a new water service customer and assign their meter information."
        />

        <form method="POST"
              action="{{ route('concessionaires.store') }}"
              class="space-y-6">

            @csrf

            <x-card
                title="Service Information"
                description="Select the existing service connection and classification."
            >
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                    <div>
                        <x-input-label value="Service Connection" />

                        <select name="service_connection_id"
                                class="aq-input mt-1"
                                required>
                            <option value="">Select service connection</option>

                            @foreach ($serviceConnections as $connection)
                                <option value="{{ $connection->id }}"
                                    @selected(old('service_connection_id') == $connection->id)>
                                    {{ $connection->connection_number }}
                                    — {{ $connection->barangay }}
                                </option>
                            @endforeach
                        </select>

                        <x-input-error :messages="$errors->get('service_connection_id')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label value="Classification" />

                        <select name="classification_id"
                                class="aq-input mt-1"
                                required>
                            <option value="">Select classification</option>

                            @foreach ($classifications as $classification)
                                <option value="{{ $classification->id }}"
                                    @selected(old('classification_id') == $classification->id)>
                                    {{ $classification->name }}
                                </option>
                            @endforeach
                        </select>

                        <x-input-error :messages="$errors->get('classification_id')" class="mt-2" />
                    </div>

                    <div class="sm:col-span-2">
                        <x-input-label value="Meter Number" />

                        <x-text-input
                            name="meter_number"
                            type="text"
                            class="mt-1"
                            value="{{ old('meter_number') }}"
                            placeholder="Enter meter number"
                            maxlength="50"
                            required
                        />

                        <x-input-error :messages="$errors->get('meter_number')" class="mt-2" />
                    </div>

                </div>
            </x-card>

            <x-card
                title="Customer Information"
                description="Enter the registered concessionaire's personal or establishment details."
            >
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                    <div>
                        <x-input-label value="First Name" />

                        <x-text-input
                            name="first_name"
                            class="mt-1"
                            value="{{ old('first_name') }}"
                            required
                        />

                        <x-input-error :messages="$errors->get('first_name')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label value="Middle Name (Optional)" />

                        <x-text-input
                            name="middle_name"
                            class="mt-1"
                            value="{{ old('middle_name') }}"
                        />

                        <x-input-error :messages="$errors->get('middle_name')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label value="Last Name" />

                        <x-text-input
                            name="last_name"
                            class="mt-1"
                            value="{{ old('last_name') }}"
                            required
                        />

                        <x-input-error :messages="$errors->get('last_name')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label value="Establishment Name (Optional)" />

                        <x-text-input
                            name="establishment_name"
                            class="mt-1"
                            value="{{ old('establishment_name') }}"
                            placeholder="Business or establishment"
                        />

                        <x-input-error :messages="$errors->get('establishment_name')" class="mt-2" />
                    </div>

                    <div class="sm:col-span-2">
                        <x-input-label value="Contact Number (Optional)" />

                        <x-text-input
                            name="contact_number"
                            type="tel"
                            class="mt-1"
                            value="{{ old('contact_number') }}"
                            placeholder="Enter contact number"
                        />

                        <x-input-error :messages="$errors->get('contact_number')" class="mt-2" />
                    </div>

                </div>
            </x-card>

            <x-card
                title="Meter Installation Details"
                description="Record the installation date and initial meter reading."
            >
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                    <div>
                        <x-input-label value="Installation Date" />

                        <x-text-input
                            name="installation_date"
                            type="date"
                            class="mt-1"
                            value="{{ old('installation_date') }}"
                            required
                        />

                        <x-input-error :messages="$errors->get('installation_date')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label value="Initial Meter Reading (m³)" />

                        <x-text-input
                            name="initial_reading"
                            type="number"
                            step="0.001"
                            min="0"
                            class="mt-1"
                            value="{{ old('initial_reading') }}"
                            placeholder="0.000"
                            required
                        />

                        <x-input-error :messages="$errors->get('initial_reading')" class="mt-2" />
                    </div>

                </div>
            </x-card>

            <div class="flex flex-col-reverse justify-end gap-3 sm:flex-row">

                <a href="{{ route('dashboard') }}"
                   class="inline-flex items-center justify-center rounded-lg
                          border border-slate-300 bg-white px-4 py-2.5
                          text-sm font-semibold text-slate-700
                          hover:bg-slate-50">
                    Cancel
                </a>

                <x-primary-button>
                    Register Concessionaire
                </x-primary-button>

            </div>

        </form>

    </div>
</x-app-layout>
