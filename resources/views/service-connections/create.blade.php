<x-app-layout>

    <div class="space-y-6">

        {{-- ========================================== --}}
        {{-- PAGE HEADING --}}
        {{-- ========================================== --}}

        <x-page-heading
            title="Register Service Connection"
            description="Register a new water service connection."
        />


        {{-- ========================================== --}}
        {{-- BACK BUTTON --}}
        {{-- ========================================== --}}

        <div>
            <a
                href="{{ route('service-connections.index') }}"
                class="inline-flex items-center gap-2 text-sm font-semibold
                       text-aquora-700 hover:text-aquora-900"
            >
                ← Back to Service Connections
            </a>
        </div>


        {{-- ========================================== --}}
        {{-- REGISTRATION FORM --}}
        {{-- ========================================== --}}

        <form
            method="POST"
            action="{{ route('service-connections.store') }}"
            class="space-y-6"
        >

            @csrf


            {{-- ========================================== --}}
            {{-- SERVICE CONNECTION INFORMATION --}}
            {{-- ========================================== --}}

            <x-card
                title="Service Connection Information"
                description="Enter the connection number and location information."
            >

                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">

                    {{-- Connection Number --}}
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
                            value="{{ old('connection_number') }}"
                            placeholder="e.g. SC-0001"
                            maxlength="40"
                            required
                            autofocus
                            class="aq-input mt-1"
                        >

                        @error('connection_number')
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                        <p class="mt-1 text-xs text-slate-500">
                            Enter a unique connection number.
                            Letters, numbers, and hyphens are allowed.
                        </p>

                    </div>


                    {{-- Barangay --}}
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
                            value="{{ old('barangay') }}"
                            placeholder="Enter barangay"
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


                    {{-- Service Address --}}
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
                            placeholder="Enter complete service address"
                            class="aq-input mt-1"
                        >{{ old('service_address') }}</textarea>

                        @error('service_address')
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                        <p class="mt-1 text-xs text-slate-500">
                            Provide the complete location of the water service connection.
                        </p>

                    </div>


                    {{-- Connection Date --}}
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
                            value="{{ old('connection_date', now('Asia/Manila')->toDateString()) }}"
                            max="{{ now('Asia/Manila')->toDateString() }}"
                            required
                            class="aq-input mt-1"
                        >

                        @error('connection_date')
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                        <p class="mt-1 text-xs text-slate-500">
                            Future connection dates are not allowed.
                        </p>

                    </div>

                </div>

            </x-card>


            {{-- ========================================== --}}
            {{-- AUTOMATIC REGISTRATION INFORMATION --}}
            {{-- ========================================== --}}

            <x-card
                title="Registration Information"
                description="The following information will be assigned automatically."
            >

                <div class="grid grid-cols-1 gap-6 sm:grid-cols-3">

                    {{-- Initial Status --}}
                    <div>

                        <p class="text-sm text-slate-500">
                            Initial Connection Status
                        </p>

                        <div class="mt-2">
                            <x-status-badge status="ACTIVE" />
                        </div>

                        <p class="mt-1 text-xs text-slate-500">
                            Automatically assigned upon registration.
                        </p>

                    </div>


                    {{-- Ownership Version --}}
                    <div>

                        <p class="text-sm text-slate-500">
                            Initial Ownership Version
                        </p>

                        <p class="mt-2 font-semibold text-slate-900">
                            1
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            Initial ownership version.
                        </p>

                    </div>


                    {{-- Registered By --}}
                    <div>

                        <p class="text-sm text-slate-500">
                            Registered By
                        </p>

                        <p class="mt-2 font-semibold text-slate-900">
                            {{ auth()->user()->full_name }}
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            Current authenticated administrator.
                        </p>

                    </div>

                </div>

            </x-card>


            {{-- ========================================== --}}
            {{-- FORM ACTIONS --}}
            {{-- ========================================== --}}

            <div class="flex flex-col-reverse justify-end gap-3 sm:flex-row">

                <a
                    href="{{ route('service-connections.index') }}"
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
                    Register Service Connection
                </button>

            </div>

        </form>

    </div>

</x-app-layout>
