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

            @if (auth()->user()->isAdmin())
            <x-card title="Ownership transfer" description="Retain the meter and preserve the previous owner's financial history.">
                <p class="text-sm text-slate-600">Current ownership version: {{ $concessionaire->serviceConnection->current_ownership_version }}</p>
                @if ($errors->any())
                    <ul class="mt-2 text-sm text-red-600">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif
                @if ($pendingTransfer)
                    <p class="mt-3 text-sm font-semibold text-amber-700">Pending settlement — ownership has not changed.</p>
                    <p class="text-sm">Final reading #{{ $pendingTransfer->final_reading_id }}: {{ $pendingTransfer->finalReading?->current_reading }} m³</p>
                    <form method="POST" action="{{ route('concessionaires.transfer.complete', [$concessionaire->meter_number, $pendingTransfer->id]) }}" class="mt-4 space-y-3">
                        @csrf
                        @method('PATCH')
                        <label class="block text-sm font-medium" for="completion_reading">Actual current reading at completion</label>
                        <input class="aq-input" id="completion_reading" name="completion_reading" required inputmode="decimal" value="{{ old('completion_reading') }}">
                        <p class="text-sm text-slate-500">Complete only after the previous owner's final bill and all obligations are settled. If the meter moved while pending, investigate first.</p>
                        <button class="rounded-lg bg-aquora-700 px-4 py-2 text-sm font-semibold text-white">Complete transfer</button>
                    </form>
                @elseif ($concessionaire->status === \App\Enums\MeterStatus::ACTIVE && $concessionaire->serviceConnection->status === \App\Enums\ConnectionStatus::ACTIVE)
                    <form method="POST" action="{{ route('concessionaires.transfer.prepare', $concessionaire->meter_number) }}" class="mt-4 space-y-3">
                        @csrf
                        <p class="text-sm text-slate-600">Record the new owner's details and the actual final observation. This starts a pending transfer; it does not change ownership. Do not start a transfer until final billing is available.</p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach (['first_name' => 'New first name', 'middle_name' => 'New middle name', 'last_name' => 'New last name', 'establishment_name' => 'New establishment', 'contact_number' => 'New contact number', 'final_reading' => 'Actual final meter reading (m³)'] as $field => $label)
                                <div>
                                    <label class="block text-sm font-medium" for="transfer_{{ $field }}">{{ $label }}</label>
                                    <input class="aq-input" id="transfer_{{ $field }}" name="{{ $field }}" value="{{ old($field) }}" @required(in_array($field, ['first_name','last_name','final_reading']))>
                                </div>
                            @endforeach
                        </div>
                        <label class="block text-sm font-medium" for="transfer_reason">Reason</label>
                        <textarea class="aq-input" name="reason" id="transfer_reason" required minlength="5" maxlength="1000">{{ old('reason') }}</textarea>
                        <button class="rounded-lg bg-aquora-700 px-4 py-2 text-sm font-semibold text-white">Prepare ownership transfer</button>
                    </form>
                @endif
                @foreach ($ownershipHistories as $history)
                    <div class="mt-3 border-t pt-3 text-sm">
                        <p class="font-semibold">{{ $history->status }} — version {{ $history->previous_ownership_version }} to {{ $history->new_ownership_version }}</p>
                        <p>{{ $history->previous_owner['first_name'] }} {{ $history->previous_owner['last_name'] }} → {{ $history->new_owner['first_name'] }} {{ $history->new_owner['last_name'] }}</p>
                        <p>Final reading #{{ $history->final_reading_id }} · {{ $history->effective_date?->format('Y-m-d') ?? 'Awaiting completion' }}</p>
                    </div>
                @endforeach
            </x-card>
        @endif

    </div>

</x-app-layout>
