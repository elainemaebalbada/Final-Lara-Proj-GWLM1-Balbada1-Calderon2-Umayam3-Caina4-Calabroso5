<x-app-layout>
    <div class="space-y-6">

        <x-page-heading
            title="Edit Concessionaire"
            description="Update the registered customer's personal and contact information."
        />

        {{-- Back to Details --}}
        <div>
            <a
                href="{{ route('concessionaires.show', $concessionaire->meter_number) }}"
                class="text-sm font-semibold text-aquora-700 hover:text-aquora-900"
            >
                ← Back to Concessionaire Details
            </a>
        </div>

        <form
            method="POST"
            action="{{ route('concessionaires.update', $concessionaire->meter_number) }}"
            class="space-y-6"
        >

            @csrf
            @method('PUT')

            {{-- Customer Information --}}
            <x-card
                title="Customer Information"
                description="Update the registered concessionaire's personal information."
            >

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                    {{-- First Name --}}
                    <div>
                        <x-input-label value="First Name" />

                        <x-text-input
                            name="first_name"
                            class="mt-1"
                            value="{{ old('first_name', $concessionaire->first_name) }}"
                            required
                        />

                        <x-input-error
                            :messages="$errors->get('first_name')"
                            class="mt-2"
                        />
                    </div>

                    {{-- Middle Name --}}
                    <div>
                        <x-input-label value="Middle Name (Optional)" />

                        <x-text-input
                            name="middle_name"
                            class="mt-1"
                            value="{{ old('middle_name', $concessionaire->middle_name) }}"
                        />

                        <x-input-error
                            :messages="$errors->get('middle_name')"
                            class="mt-2"
                        />
                    </div>

                    {{-- Last Name --}}
                    <div>
                        <x-input-label value="Last Name" />

                        <x-text-input
                            name="last_name"
                            class="mt-1"
                            value="{{ old('last_name', $concessionaire->last_name) }}"
                            required
                        />

                        <x-input-error
                            :messages="$errors->get('last_name')"
                            class="mt-2"
                        />
                    </div>

                    {{-- Establishment Name --}}
                    <div>
                        <x-input-label value="Establishment Name (Optional)" />

                        <x-text-input
                            name="establishment_name"
                            class="mt-1"
                            value="{{ old('establishment_name', $concessionaire->establishment_name) }}"
                            placeholder="Business or establishment"
                        />

                        <x-input-error
                            :messages="$errors->get('establishment_name')"
                            class="mt-2"
                        />
                    </div>

                    {{-- Contact Number --}}
                    <div class="sm:col-span-2">
                        <x-input-label value="Contact Number (Optional)" />

                        <x-text-input
                            name="contact_number"
                            type="tel"
                            class="mt-1"
                            value="{{ old('contact_number', $concessionaire->contact_number) }}"
                            placeholder="Enter contact number"
                        />

                        <x-input-error
                            :messages="$errors->get('contact_number')"
                            class="mt-2"
                        />
                    </div>

                </div>

            </x-card>

            {{-- Read-only Meter Information --}}
            <x-card
                title="Meter Information"
                description="These registered meter details are protected from changes in this form."
            >

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                    <div>
                        <p class="text-sm text-slate-500">
                            Meter Number
                        </p>

                        <p class="mt-1 font-semibold text-slate-900">
                            {{ $concessionaire->meter_number }}
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-slate-500">
                            Meter Status
                        </p>

                        <div class="mt-2">
                            <x-status-badge
                                :status="$concessionaire->status->value"
                            />
                        </div>
                    </div>

                    <div>
                        <p class="text-sm text-slate-500">
                            Installation Date
                        </p>

                        <p class="mt-1 font-semibold text-slate-900">
                            {{ $concessionaire->installation_date?->format('F d, Y') ?? 'N/A' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-slate-500">
                            Initial Meter Reading
                        </p>

                        <p class="mt-1 font-semibold text-slate-900">
                            {{ number_format((float) $concessionaire->initial_reading, 3) }}
                        </p>
                    </div>

                </div>

            </x-card>

            {{-- Action Buttons --}}
            <div class="flex flex-col-reverse justify-end gap-3 sm:flex-row">

                <a
                    href="{{ route('concessionaires.show', $concessionaire->meter_number) }}"
                    class="inline-flex items-center justify-center rounded-lg
                           border border-slate-300 bg-white px-4 py-2.5
                           text-sm font-semibold text-slate-700
                           hover:bg-slate-50"
                >
                    Cancel
                </a>

                <x-primary-button>
                    Save Changes
                </x-primary-button>

            </div>

        </form>

    </div>
</x-app-layout>
