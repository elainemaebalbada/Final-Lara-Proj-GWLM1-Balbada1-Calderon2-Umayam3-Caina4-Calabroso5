<x-app-layout>
    <div class="space-y-6">

        {{-- PAGE HEADING --}}
        <x-page-heading
            title="Service Connection Details"
            description="View registered water service connection information and manage its status."
        />

        {{-- SUCCESS MESSAGE --}}
        @if (session('success'))
            <div class="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800">
                {{ session('success') }}
            </div>
        @endif

        {{-- NAVIGATION --}}
        <div class="flex flex-wrap items-center justify-between gap-3">

            <a
                href="{{ route('service-connections.index') }}"
                class="inline-flex items-center gap-2 text-sm font-semibold text-aquora-700 hover:text-aquora-900"
            >
                &larr; Back to Service Connections
            </a>

            @if (auth()->user()->isAdmin())
                <a
                    href="{{ route('service-connections.edit', $serviceConnection) }}"
                    class="rounded-lg bg-aquora-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-aquora-800"
                >
                    Edit Service Connection
                </a>
            @endif

        </div>

        {{-- VALIDATION ERRORS --}}
        @if ($errors->any())
            <div class="rounded-lg border border-red-200 bg-red-50 p-4">
                <p class="font-semibold text-red-800">
                    Please correct the following:
                </p>

                <ul class="mt-2 list-inside list-disc text-sm text-red-700">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- SERVICE CONNECTION INFORMATION --}}
        <x-card
            title="Connection Information"
            description="Registered water service connection details."
        >
            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">

                <div>
                    <p class="text-sm text-slate-500">Connection Number</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $serviceConnection->connection_number }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Connection Status</p>
                    <div class="mt-2">
                        <x-status-badge
                            :status="$serviceConnection->status->value"
                        />
                    </div>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Connection Date</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $serviceConnection->connection_date?->format('F d, Y') ?? 'N/A' }}
                    </p>
                </div>

                <div class="sm:col-span-2">
                    <p class="text-sm text-slate-500">Service Address</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $serviceConnection->service_address }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Barangay</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $serviceConnection->barangay }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Ownership Version</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $serviceConnection->current_ownership_version }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Registered By</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $serviceConnection->registeredBy?->full_name
                            ?? $serviceConnection->registeredBy?->name
                            ?? 'N/A' }}
                    </p>
                </div>

            </div>
        </x-card>

        {{-- ADMIN STATUS MANAGEMENT --}}
        @if (auth()->user()->isAdmin())

            <x-card
                title="Manage Connection Status"
                description="Administrators can change the service connection status. Every successful change is recorded."
            >

                <div class="mb-5 rounded-lg bg-slate-50 p-4">

                    <p class="text-sm text-slate-500">
                        Current Status
                    </p>

                    <div class="mt-2">
                        <x-status-badge
                            :status="$serviceConnection->status->value"
                        />
                    </div>

                </div>

                <form
                    method="POST"
                    action="{{ route('service-connections.status', $serviceConnection) }}"
                    class="space-y-5"
                >
                    @csrf
                    @method('PATCH')

                    <div>
                        <label
                            for="status"
                            class="mb-1 block text-sm font-semibold text-slate-700"
                        >
                            New Connection Status
                        </label>

                        <select
                            name="status"
                            id="status"
                            required
                            class="aq-input"
                        >
                            <option value="">
                                Select new status
                            </option>

                            @foreach (\App\Enums\ConnectionStatus::cases() as $connectionStatus)

                                @php
                                    $isCurrent = $serviceConnection->status === $connectionStatus;

                                    $hasCurrentMeter = $serviceConnection->concessionaires->contains(
                                        fn ($meter) => $meter->status !== \App\Enums\MeterStatus::REPLACED
                                    );
                                    $closedMeter = $hasCurrentMeter && $serviceConnection->status === \App\Enums\ConnectionStatus::INACTIVE;
                                    $requiresBaseline = $connectionStatus === \App\Enums\ConnectionStatus::ACTIVE
                                        && ($hasCurrentMeter || $serviceConnection->status === \App\Enums\ConnectionStatus::DISCONNECTED);
                                @endphp

                                <option
                                    value="{{ $connectionStatus->value }}"
                                    @selected(old('status') === $connectionStatus->value)
                                    @disabled($isCurrent || $requiresBaseline || $closedMeter)
                                >
                                    {{ $connectionStatus->label() }}

                                    @if ($isCurrent)
                                        (Current Status)
                                    @elseif ($requiresBaseline)
                                        (Baseline Reading Required)
                                    @endif
                                </option>

                            @endforeach
                        </select>

                        @error('status')
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    @if ($serviceConnection->status !== \App\Enums\ConnectionStatus::INACTIVE && $serviceConnection->concessionaires->contains(fn ($meter) => $meter->status !== \App\Enums\MeterStatus::REPLACED))
                        <div>
                            <label for="final_reading" class="mb-1 block text-sm font-semibold text-slate-700">
                                Actual final meter reading (m³)
                            </label>
                            <input type="text" inputmode="decimal" name="final_reading" id="final_reading"
                                value="{{ old('final_reading') }}" class="aq-input"
                                placeholder="Enter the actual current reading" required>
                            <p class="mt-1 text-xs text-slate-500">
                                Record today's actual observation before disconnection or closure. If unreadable or unexpected movement occurs, investigate through meter issues; do not estimate.
                            </p>
                            @error('final_reading')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    <div>
                        <label
                            for="reason"
                            class="mb-1 block text-sm font-semibold text-slate-700"
                        >
                            Reason for Status Change
                        </label>

                        <textarea
                            name="reason"
                            id="reason"
                            rows="4"
                            required
                            minlength="5"
                            maxlength="1000"
                            placeholder="Explain why the service connection status needs to change..."
                            class="aq-input"
                        >{{ old('reason') }}</textarea>

                        @error('reason')
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror
                    </div>

                    @if ($serviceConnection->status === \App\Enums\ConnectionStatus::DISCONNECTED)

                        <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                            <p class="font-semibold">
                                Reconnection Requirement
                            </p>

                            <p class="mt-1">
                                Reactivating a disconnected connection requires the authorized reconnection baseline workflow in Meter Readings.
                            </p>
                        </div>

                    @endif

                    <div class="flex justify-end">
                        <button
                            type="submit"
                            class="rounded-lg bg-aquora-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-aquora-800"
                        >
                            Save Status Change
                        </button>
                    </div>

                </form>

            </x-card>

        @endif

        {{-- ASSOCIATED CONCESSIONAIRES --}}
        <x-card
            title="Associated Meters"
            description="Meters registered under this service connection."
        >

            @forelse ($serviceConnection->concessionaires as $concessionaire)

                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 py-4 last:border-0">

                    <div>
                        <p class="font-semibold text-slate-900">
                            {{ $concessionaire->meter_number }}
                        </p>

                        <p class="mt-1 text-sm text-slate-500">
                            {{ $concessionaire->first_name }}
                            {{ $concessionaire->middle_name }}
                            {{ $concessionaire->last_name }}
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            Classification:
                            {{ $concessionaire->classification?->name ?? 'N/A' }}
                        </p>
                    </div>

                    <div class="flex items-center gap-3">

                        <x-status-badge
                            :status="$concessionaire->status->value"
                        />

                        <a
                            href="{{ route('concessionaires.show', $concessionaire->meter_number) }}"
                            class="text-sm font-semibold text-aquora-700 hover:text-aquora-900"
                        >
                            View Meter
                        </a>

                    </div>

                </div>

            @empty

                <div class="py-8 text-center">
                    <p class="font-semibold text-slate-700">
                        No meters registered.
                    </p>

                    <p class="mt-1 text-sm text-slate-500">
                        No concessionaires are currently associated with this service connection.
                    </p>
                </div>

            @endforelse

        </x-card>

        {{-- STATUS HISTORY --}}
        <x-card
            title="Connection Status History"
            description="Permanent records of previous service connection status changes."
        >

            @forelse ($serviceConnection->statusHistories as $history)

                <div class="border-b border-slate-100 py-5 last:border-0">

                    <div class="flex flex-wrap items-start justify-between gap-3">

                        <div class="space-y-2">

                            <div class="flex flex-wrap items-center gap-2">

                                <x-status-badge
                                    :status="$history->previous_status"
                                />

                                <span class="text-slate-400">&rarr;</span>

                                <x-status-badge
                                    :status="$history->new_status"
                                />

                            </div>

                            <p class="text-sm text-slate-700">
                                <span class="font-semibold">Reason:</span>
                                {{ $history->reason }}
                            </p>

                            @if ($history->meter_number)
                                <p class="text-sm text-slate-500">
                                    Meter Number: {{ $history->meter_number }}
                                </p>
                            @endif

                            @if ($history->baselineReading)
                                <p class="text-sm text-slate-500">
                                    Reconnection baseline #{{ $history->baselineReading->id }}:
                                    {{ $history->baselineReading->current_reading }} m³ (not billable)
                                </p>
                            @endif

                            @if ($history->finalReading)
                                <p class="text-sm text-slate-500">
                                    Final observation #{{ $history->finalReading->id }}:
                                    {{ $history->finalReading->current_reading }} m³
                                    ({{ $history->finalReading->consumption }} m³ consumed)
                                </p>
                            @elseif ($history->meter_number && $history->new_status !== 'ACTIVE')
                                <p class="text-sm text-amber-700">Historical transition has no linked final observation.</p>
                            @endif

                            <p class="text-sm text-slate-500">
                                Authorized by:
                                {{ $history->authorizedBy?->full_name
                                    ?? $history->authorizedBy?->name
                                    ?? 'N/A' }}
                            </p>

                        </div>

                        <div class="text-sm text-slate-500">
                            {{ $history->effective_at?->format('M d, Y h:i A') ?? 'N/A' }}
                        </div>

                    </div>

                </div>

            @empty

                <div class="py-8 text-center">

                    <p class="font-semibold text-slate-700">
                        No status changes recorded.
                    </p>

                    <p class="mt-1 text-sm text-slate-500">
                        Status changes will appear here after an administrator successfully changes the connection status.
                    </p>

                </div>

            @endforelse

        </x-card>

        {{-- REGISTRATION TIMESTAMPS --}}
        <x-card
            title="Record Information"
            description="System record creation and modification timestamps."
        >

            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">

                <div>
                    <p class="text-sm text-slate-500">
                        Created At
                    </p>

                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $serviceConnection->created_at?->format('F d, Y h:i A') ?? 'N/A' }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">
                        Last Updated
                    </p>

                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $serviceConnection->updated_at?->format('F d, Y h:i A') ?? 'N/A' }}
                    </p>
                </div>

            </div>

        </x-card>

    </div>
</x-app-layout>
