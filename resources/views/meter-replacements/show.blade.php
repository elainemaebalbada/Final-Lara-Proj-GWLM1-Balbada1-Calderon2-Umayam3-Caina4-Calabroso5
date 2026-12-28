<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">

            <h2 class="font-semibold text-xl text-gray-800">
                Meter Replacement Details
            </h2>

            <a href="{{ route('meter-replacements.index') }}"
               class="px-4 py-2 bg-gray-200 rounded-lg hover:bg-gray-300 text-sm">
                Back to Replacement History
            </a>

        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">

            @if(session('success'))
                <div class="mb-5 p-4 bg-green-100 text-green-800 rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            <div class="bg-white shadow-sm rounded-lg p-6 space-y-8">

                {{-- Replacement overview --}}
                <div>
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">
                        Replacement Overview
                    </h3>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                        <div>
                            <p class="text-sm text-gray-500">
                                Replacement Reference
                            </p>

                            <p class="font-semibold text-gray-900">
                                MR-{{ str_pad($replacement->id, 6, '0', STR_PAD_LEFT) }}
                            </p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-500">
                                Replacement Date
                            </p>

                            <p class="font-semibold text-gray-900">
                                {{ $replacement->replacement_date?->format('F d, Y') }}
                            </p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-500">
                                Recorded By
                            </p>

                            <p class="font-semibold text-gray-900">
                                {{ $replacement->recordedBy?->name ?? 'Unknown' }}
                            </p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-500">
                                Record Created
                            </p>

                            <p class="font-semibold text-gray-900">
                                {{ $replacement->created_at?->format('M d, Y h:i A') }}
                            </p>
                        </div>

                    </div>
                </div>

                <div class="border-t"></div>

                {{-- Old meter --}}
                <div>
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">
                        Old Meter Information
                    </h3>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                        <div>
                            <p class="text-sm text-gray-500">
                                Meter Number
                            </p>

                            <p class="font-semibold text-gray-900">
                                {{ $replacement->old_meter_number }}
                            </p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-500">
                                Meter Status
                            </p>

                            <span class="inline-block px-3 py-1 bg-gray-100 text-gray-800 rounded-full text-sm font-semibold">
                                {{ $replacement->oldMeter?->status?->value ?? 'Unavailable' }}
                            </span>
                        </div>

                        <div>
                            <p class="text-sm text-gray-500">
                                Final Reading
                            </p>

                            <p class="font-semibold text-gray-900">
                                {{ number_format((float) $replacement->old_final_reading, 3) }} m³
                            </p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-500">
                                Service Connection
                            </p>

                            <p class="font-semibold text-gray-900">
                                {{ $replacement->oldMeter?->serviceConnection?->connection_number ?? 'Unavailable' }}
                            </p>
                        </div>

                    </div>
                </div>

                <div class="border-t"></div>

                {{-- New meter --}}
                <div>
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">
                        Replacement Meter Information
                    </h3>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                        <div>
                            <p class="text-sm text-gray-500">
                                New Meter Number
                            </p>

                            <p class="font-semibold text-gray-900">
                                {{ $replacement->new_meter_number }}
                            </p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-500">
                                Meter Status
                            </p>

                            <span class="inline-block px-3 py-1 bg-green-100 text-green-800 rounded-full text-sm font-semibold">
                                {{ $replacement->newMeter?->status?->value ?? 'Unavailable' }}
                            </span>
                        </div>

                        <div>
                            <p class="text-sm text-gray-500">
                                Initial Reading
                            </p>

                            <p class="font-semibold text-gray-900">
                                {{ number_format((float) $replacement->new_initial_reading, 3) }} m³
                            </p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-500">
                                Service Connection
                            </p>

                            <p class="font-semibold text-gray-900">
                                {{ $replacement->newMeter?->serviceConnection?->connection_number ?? 'Unavailable' }}
                            </p>
                        </div>

                    </div>
                </div>

                <div class="border-t"></div>

                {{-- Reason --}}
                <div>
                    <h3 class="text-lg font-semibold text-gray-800 mb-3">
                        Replacement Reason
                    </h3>

                    <div class="p-4 bg-gray-50 rounded-lg text-gray-700 whitespace-pre-line">
                        {{ $replacement->reason }}
                    </div>
                </div>

                {{-- Actions --}}
                <div class="flex justify-end">

                    <a href="{{ route('meter-replacements.index') }}"
                       class="px-5 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                        Back to History
                    </a>

                </div>

            </div>
        </div>
    </div>
</x-app-layout>
