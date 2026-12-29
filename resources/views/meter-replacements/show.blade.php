<x-app-layout>
    <div class="aq-detail-page space-y-4">

        <x-page-heading
            title="Meter Replacement Details"
            description="Review the replacement record and associated meter information."
        >
            <x-slot name="actions">
                <x-detail-back :href="route('meter-replacements.index')">Back to Replacement History</x-detail-back>
            </x-slot>
        </x-page-heading>

        @if (session('success'))
            <div class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-800">
                {{ session('success') }}
            </div>
        @endif

        <x-card title="Replacement Overview">
            <div class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                <div>
                    <p class="text-sm text-slate-500">Replacement Reference</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        MR-{{ str_pad($replacement->id, 6, '0', STR_PAD_LEFT) }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Replacement Date</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $replacement->replacement_date?->format('F d, Y') }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Recorded By</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $replacement->recordedBy?->name ?? 'Unknown' }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Record Created</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $replacement->created_at?->format('M d, Y h:i A') }}
                    </p>
                </div>
            </div>
        </x-card>

        <x-card title="Old Meter Information">
            <div class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                <div>
                    <p class="text-sm text-slate-500">Meter Number</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $replacement->old_meter_number }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Meter Status</p>
                    <div class="mt-1">
                        <x-status-badge
                            :status="$replacement->oldMeter?->status ?? 'Unavailable'"
                            :label="$replacement->oldMeter?->status?->label() ?? 'Unavailable'"
                        />
                    </div>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Final Reading</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ number_format((float) $replacement->old_final_reading, 3) }} m³
                    </p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Service Connection</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $replacement->oldMeter?->serviceConnection?->connection_number ?? 'Unavailable' }}
                    </p>
                </div>
            </div>
        </x-card>

        <x-card title="Replacement Meter Information">
            <div class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                <div>
                    <p class="text-sm text-slate-500">New Meter Number</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $replacement->new_meter_number }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Meter Status</p>
                    <div class="mt-1">
                        <x-status-badge
                            :status="$replacement->newMeter?->status ?? 'Unavailable'"
                            :label="$replacement->newMeter?->status?->label() ?? 'Unavailable'"
                        />
                    </div>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Initial Reading</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ number_format((float) $replacement->new_initial_reading, 3) }} m³
                    </p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Service Connection</p>
                    <p class="mt-1 font-semibold text-slate-900">
                        {{ $replacement->newMeter?->serviceConnection?->connection_number ?? 'Unavailable' }}
                    </p>
                </div>
            </div>
        </x-card>

        <x-card title="Replacement Reason">
            <p class="whitespace-pre-line break-words text-slate-700">{{ $replacement->reason }}</p>
        </x-card>

    </div>
</x-app-layout>
