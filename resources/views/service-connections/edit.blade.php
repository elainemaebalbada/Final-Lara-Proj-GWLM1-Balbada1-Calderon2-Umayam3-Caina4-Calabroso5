<x-app-layout>

    <div class="space-y-6">

        {{-- PAGE HEADING --}}
        <x-page-heading
            title="Edit Service Connection"
            description="Update the registered water service connection information."
        />

        {{-- BACK BUTTON --}}
        <div>
            <a
                href="{{ route('service-connections.show', $serviceConnection) }}"
                class="inline-flex items-center gap-2 text-sm font-semibold
                       text-aquora-700 hover:text-aquora-900"
            >
                ← Back to Service Connection Details
            </a>
        </div>


        {{-- EDIT FORM --}}
        <form
            method="POST"
            action="{{ route('service-connections.update', $serviceConnection) }}"
            class="space-y-6"
        >

            @csrf
            @method('PUT')


            {{-- SERVICE CONNECTION INFORMATION --}}
            <x-card
                title="Service Connection Information"
                description="Update the registered connection and location information."
            >

                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">

                    {{-- CONNECTION NUMBER --}}
                    <div>

                        <label
                            for="connection_number"
                            class="block text-sm font-medium text-slate-700"
                        >
                            Connection Number
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="text"
                            id="connection_number"
                            name="connection_number"
                            value="{{ old('connection_number', $serviceConnection->connection_number) }}"
                            maxlength="40"
                            required
                            class="aq-input mt-1"
                        >

                        @error('connection_number')
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>


                    {{-- BARANGAY --}}
                    <div>

                        <label
                            for="barangay"
                            class="block text-sm font-medium text-slate-700"
                        >
                            Barangay
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="text"
                            id="barangay"
                            name="barangay"
                            value="{{ old('barangay', $serviceConnection->barangay) }}"
                            maxlength="100"
                            required
                            class="aq-input mt-1"
                        >

                        @error('barangay')
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>


                    {{-- SERVICE ADDRESS --}}
                    <div class="sm:col-span-2">

                        <label
                            for="service_address"
                            class="block text-sm font-medium text-slate-700"
                        >
                            Service Address
                            <span class="text-red-500">*</span>
                        </label>

                        <textarea
                            id="service_address"
                            name="service_address"
                            rows="3"
                            maxlength="1000"
                            required
                            class="aq-input mt-1"
                        >{{ old('service_address', $serviceConnection->service_address) }}</textarea>

                        @error('service_address')
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>


                    {{-- CONNECTION DATE --}}
                    <div>

                        <label
                            for="connection_date"
                            class="block text-sm font-medium text-slate-700"
                        >
                            Connection Date
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="date"
                            id="connection_date"
                            name="connection_date"
                            value="{{ old('connection_date', $serviceConnection->connection_date?->format('Y-m-d')) }}"
                            max="{{ now('Asia/Manila')->toDateString() }}"
                            required
                            class="aq-input mt-1"
                        >

                        @error('connection_date')
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                </div>

            </x-card>


            {{-- PROTECTED INFORMATION --}}
            <x-card
                title="Protected Connection Information"
                description="These system-managed details cannot be changed through this form."
            >

                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">

                    {{-- CONNECTION STATUS --}}
                    <div>

                        <p class="text-sm text-slate-500">
                            Connection Status
                        </p>

                        <div class="mt-2">
                            <x-status-badge
                                :status="$serviceConnection->status->value"
                            />
                        </div>

                        <p class="mt-1 text-xs text-slate-500">
                            Managed separately through connection status management.
                        </p>

                    </div>


                    {{-- OWNERSHIP VERSION --}}
                    <div>

                        <p class="text-sm text-slate-500">
                            Current Ownership Version
                        </p>

                        <p class="mt-2 font-semibold text-slate-900">
                            {{ $serviceConnection->current_ownership_version }}
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            Managed separately from ordinary connection editing.
                        </p>

                    </div>


                    {{-- REGISTERED BY --}}
                    <div>

                        <p class="text-sm text-slate-500">
                            Registered By
                        </p>

                        <p class="mt-2 font-semibold text-slate-900">
                            {{ $serviceConnection->registeredBy?->full_name ?? 'N/A' }}
                        </p>

                    </div>


                    {{-- REGISTERED AT --}}
                    <div>

                        <p class="text-sm text-slate-500">
                            Registered At
                        </p>

                        <p class="mt-2 font-semibold text-slate-900">
                            {{ $serviceConnection->created_at?->format('F d, Y h:i A') ?? 'N/A' }}
                        </p>

                    </div>

                </div>

            </x-card>


            {{-- FORM ACTIONS --}}
            <div class="flex flex-col-reverse justify-end gap-3 sm:flex-row">

                <a
                    href="{{ route('service-connections.show', $serviceConnection) }}"
                    class="inline-flex items-center justify-center rounded-lg
                           border border-slate-300 px-5 py-2.5
                           text-sm font-semibold text-slate-700
                           hover:bg-slate-50"
                >
                    Cancel
                </a>

                <button
                    type="submit"
                    class="inline-flex items-center justify-center rounded-lg
                           bg-aquora-700 px-5 py-2.5
                           text-sm font-semibold text-white
                           hover:bg-aquora-800"
                >
                    Save Changes
                </button>

            </div>

        </form>

    </div>

</x-app-layout>
