<x-app-layout>

    <div class="space-y-6">

        {{-- Page Heading --}}
        <x-page-heading
            title="Concessionaire Details"
            description="View registered customer and meter information."
        />

        {{-- Page Actions --}}
        <div class="flex flex-wrap items-center justify-between gap-3">

            {{-- Back Button --}}
            <a
                href="{{ route('concessionaires.index') }}"
                class="inline-flex items-center gap-2 text-sm font-semibold
                       text-aquora-700 hover:text-aquora-900"
            >
                ← Back to Concessionaires
            </a>

            {{-- Edit Button: Administrator Only --}}
            @if (auth()->user()->isAdmin())
                <a
                    href="{{ route('concessionaires.edit', $concessionaire->meter_number) }}"
                    class="inline-flex items-center rounded-lg
                           bg-aquora-700 px-4 py-2.5 text-sm
                           font-semibold text-white hover:bg-aquora-800"
                >
                    Edit Concessionaire
                </a>
            @endif

        </div>


        {{-- ========================================== --}}
        {{-- METER INFORMATION --}}
        {{-- ========================================== --}}

        <x-card
            title="Meter Information"
            description="Registered meter details and current status."
        >

            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">

                {{-- Meter Number --}}
                <div>
                    <p class="text-sm text-slate-500">
                        Meter Number
                    </p>

                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $concessionaire->meter_number }}
                    </p>
                </div>

                {{-- Meter Status --}}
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

                {{-- Installation Date --}}
                <div>
                    <p class="text-sm text-slate-500">
                        Installation Date
                    </p>

                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $concessionaire->installation_date?->format('F d, Y') ?? 'N/A' }}
                    </p>
                </div>

                {{-- Initial Meter Reading --}}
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


        {{-- ========================================== --}}
        {{-- CONCESSIONAIRE INFORMATION --}}
        {{-- ========================================== --}}

        <x-card
            title="Concessionaire Information"
            description="Customer and contact information."
        >

            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">

                {{-- Full Name --}}
                <div>
                    <p class="text-sm text-slate-500">
                        Full Name
                    </p>

                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $concessionaire->first_name }}
                        {{ $concessionaire->middle_name }}
                        {{ $concessionaire->last_name }}
                    </p>
                </div>

                {{-- Contact Number --}}
                <div>
                    <p class="text-sm text-slate-500">
                        Contact Number
                    </p>

                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $concessionaire->contact_number ?? 'N/A' }}
                    </p>
                </div>

                {{-- Establishment Name --}}
                <div class="sm:col-span-2">
                    <p class="text-sm text-slate-500">
                        Establishment Name
                    </p>

                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $concessionaire->establishment_name ?? 'N/A' }}
                    </p>
                </div>

            </div>

        </x-card>


        {{-- ========================================== --}}
        {{-- SERVICE CONNECTION --}}
        {{-- ========================================== --}}

        <x-card
            title="Service Connection"
            description="Information about the connected water service."
        >

            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">

                {{-- Connection Number --}}
                <div>
                    <p class="text-sm text-slate-500">
                        Connection Number
                    </p>

                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $concessionaire->serviceConnection?->connection_number ?? 'N/A' }}
                    </p>
                </div>

                {{-- Connection Status --}}
                <div>
                    <p class="text-sm text-slate-500">
                        Connection Status
                    </p>

                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $concessionaire->serviceConnection?->status?->label() ?? 'N/A' }}
                    </p>
                </div>

                {{-- Service Address --}}
                <div>
                    <p class="text-sm text-slate-500">
                        Service Address
                    </p>

                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $concessionaire->serviceConnection?->service_address ?? 'N/A' }}
                    </p>
                </div>

                {{-- Barangay --}}
                <div>
                    <p class="text-sm text-slate-500">
                        Barangay
                    </p>

                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $concessionaire->serviceConnection?->barangay ?? 'N/A' }}
                    </p>
                </div>

            </div>

        </x-card>


        {{-- ========================================== --}}
        {{-- CLASSIFICATION --}}
        {{-- ========================================== --}}

        <x-card
            title="Classification"
            description="Assigned concessionaire classification."
        >

            <div>

                <p class="text-sm text-slate-500">
                    Classification Name
                </p>

                <p class="mt-1 font-semibold text-slate-900">
                    {{ $concessionaire->classification?->name ?? 'N/A' }}
                </p>

            </div>

        </x-card>


        {{-- ========================================== --}}
        {{-- REGISTRATION INFORMATION --}}
        {{-- ========================================== --}}

        <x-card
            title="Registration Information"
            description="Record creation details."
        >

            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">

                {{-- Registered By --}}
                <div>
                    <p class="text-sm text-slate-500">
                        Registered By
                    </p>

                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $concessionaire->registeredBy?->full_name ?? 'N/A' }}
                    </p>
                </div>

                {{-- Registration Date --}}
                <div>
                    <p class="text-sm text-slate-500">
                        Registered At
                    </p>

                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $concessionaire->registered_at?->format('F d, Y h:i A') ?? 'N/A' }}
                    </p>
                </div>

            </div>

        </x-card>

    </div>

</x-app-layout>
