<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800">
                Meter Reading Details
            </h2>

            <a href="{{ route('meter-readings.index') }}"
               class="px-4 py-2 bg-gray-200 rounded-lg hover:bg-gray-300">
                Back to Readings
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

            @if($errors->any())
                <div class="mb-5 p-4 bg-red-100 text-red-800 rounded-lg">
                    @foreach($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <div class="bg-white shadow-sm rounded-lg p-6 space-y-6">

                <div class="flex justify-between items-center">
                    <div>
                        <h3 class="text-lg font-semibold">
                            Meter {{ $reading->meter_number }}
                        </h3>

                        <p class="text-sm text-gray-500">
                            Reading #{{ $reading->id }}
                        </p>
                    </div>

                    <span class="px-4 py-2 rounded-full text-sm font-semibold
                        {{ $reading->status->value === 'FLAGGED'
                            ? 'bg-red-100 text-red-700'
                            : ($reading->status->value === 'SUBMITTED'
                                ? 'bg-blue-100 text-blue-700'
                                : ($reading->status->value === 'BILLED'
                                    ? 'bg-green-100 text-green-700'
                                    : 'bg-gray-100 text-gray-700')) }}">

                        {{ $reading->status->label() }}

                    </span>
                </div>

                <hr>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                    <div>
                        <p class="text-sm text-gray-500">Meter Number</p>
                        <p class="font-medium">{{ $reading->meter_number }}</p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">Concessionaire</p>

                        <p class="font-medium">
                            @if($reading->concessionaire)
                                {{ trim(
                                    $reading->concessionaire->first_name . ' ' .
                                    $reading->concessionaire->last_name
                                ) }}
                            @else
                                —
                            @endif
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">Reading Type</p>
                        <p class="font-medium">
                            {{ $reading->reading_type->label() }}
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">Reading Date</p>
                        <p class="font-medium">
                            {{ $reading->reading_date?->format('F d, Y') }}
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">Billing Period</p>
                        <p class="font-medium">
                            {{ $reading->billing_period?->format('F Y') ?? 'Not applicable' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">Previous Reading</p>
                        <p class="font-medium">
                            {{ $reading->previous_reading !== null
                                ? number_format((float) $reading->previous_reading, 3) . ' m³'
                                : 'Not applicable' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">Current Reading</p>
                        <p class="font-medium">
                            {{ number_format((float) $reading->current_reading, 3) }} m³
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">Consumption</p>
                        <p class="font-medium">
                            {{ $reading->consumption !== null
                                ? number_format((float) $reading->consumption, 3) . ' m³'
                                : 'Not applicable' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">Recorded By</p>
                        <p class="font-medium">
                            {{ $reading->recordedBy?->name ?? '—' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">Verified By</p>
                        <p class="font-medium">
                            {{ $reading->verifiedBy?->name ?? 'Not verified' }}
                        </p>
                    </div>

                </div>

                @if($reading->is_abnormal)
                    <div class="p-4 bg-red-50 border border-red-200 rounded-lg">

                        <h4 class="font-semibold text-red-800">
                            Abnormal Consumption Detected
                        </h4>

                        <p class="text-sm text-red-700 mt-1">
                            This reading requires administrator review before it can proceed to billing.
                        </p>

                    </div>
                @endif

                @if($reading->remarks)
                    <div>
                        <p class="text-sm text-gray-500 mb-1">Remarks</p>

                        <p class="p-3 bg-gray-50 rounded-lg">
                            {{ $reading->remarks }}
                        </p>
                    </div>
                @endif

                <hr>

                <div class="space-y-4">

                    <h3 class="font-semibold text-lg">
                        Reading Actions
                    </h3>

                    @if((auth()->user()->isAdmin() || auth()->user()->isMeterReader()) && $reading->status->value === 'DRAFT'
                        && $reading->reading_type->value === 'REGULAR')

                        <form method="POST"
                              action="{{ route('meter-readings.submit', $reading) }}">

                            @csrf
                            @method('PATCH')

                            <button type="submit"
                                    onclick="return confirm('Submit this reading for processing?')"
                                    class="px-5 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">

                                Submit Reading

                            </button>

                        </form>

                    @endif

                    @if(auth()->user()->isAdmin()
                        && $reading->status->value === 'FLAGGED')

                        <form method="POST"
                              action="{{ route('meter-readings.clear-flag', $reading) }}"
                              class="p-4 bg-yellow-50 rounded-lg space-y-3">

                            @csrf
                            @method('PATCH')

                            <h4 class="font-semibold">
                                Review Abnormal Reading
                            </h4>

                            <label class="block text-sm font-medium">
                                Review Reason
                            </label>

                            <textarea name="reason"
                                      required
                                      minlength="5"
                                      maxlength="1000"
                                      rows="3"
                                      class="w-full rounded-lg border-gray-300"
                                      placeholder="Explain why this reading is accepted."></textarea>

                            <button type="submit"
                                    class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">

                                Clear Abnormal Flag

                            </button>

                        </form>

                    @endif

                    @if(auth()->user()->isAdmin()
                        && $reading->reading_type->value === 'RECONNECTION'
                        && $reading->status->value !== 'VOIDED'
                        && $reading->status->value !== 'BILLED'
                        && $reading->concessionaire?->status->value === 'DISCONNECTED')

                        <form method="POST"
                              action="{{ route('meter-readings.complete-reconnection', $reading) }}"
                              class="p-4 bg-blue-50 rounded-lg space-y-3">

                            @csrf
                            @method('PATCH')

                            <h4 class="font-semibold">
                                Complete Reconnection
                            </h4>

                            <label class="block text-sm font-medium">
                                Authorization / Review Reason
                            </label>

                            <textarea name="reason"
                                      required
                                      minlength="5"
                                      maxlength="1000"
                                      rows="3"
                                      class="w-full rounded-lg border-gray-300"></textarea>

                            <button type="submit"
                                    onclick="return confirm('Complete this reconnection?')"
                                    class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">

                                Complete Reconnection

                            </button>

                        </form>

                    @endif

                    @if($reading->status->value === 'SUBMITTED')
                        <p class="text-sm text-blue-700">
                            This reading has been submitted and is awaiting billing processing.
                        </p>
                    @endif

                    @if($reading->status->value === 'BILLED')
                        <p class="text-sm text-green-700">
                            This reading has already been included in billing.
                        </p>
                    @endif

                </div>

                <hr>

                <div>
                    <h3 class="font-semibold text-lg mb-3">
                        Reading History
                    </h3>

                    @if($reading->previousReading)

                        <div class="p-4 bg-gray-50 rounded-lg mb-3">

                            <p class="text-sm text-gray-500">
                                Previous Reading
                            </p>

                            <p class="font-medium">
                                {{ number_format((float) $reading->previousReading->current_reading, 3) }} m³
                            </p>

                            <p class="text-sm text-gray-500">
                                {{ $reading->previousReading->reading_date?->format('F d, Y') }}
                            </p>

                        </div>

                    @else

                        <p class="text-sm text-gray-500 mb-3">
                            No previous reading reference.
                        </p>

                    @endif

                    @if($reading->subsequentReadings->isNotEmpty())

                        <div class="space-y-2">

                            @foreach($reading->subsequentReadings as $subsequent)

                                <a href="{{ route('meter-readings.show', $subsequent) }}"
                                   class="block p-3 bg-gray-50 rounded-lg hover:bg-gray-100">

                                    <div class="flex justify-between">

                                        <span class="font-medium">
                                            {{ $subsequent->reading_date?->format('M d, Y') }}
                                        </span>

                                        <span>
                                            {{ number_format((float) $subsequent->current_reading, 3) }} m³
                                        </span>

                                    </div>

                                </a>

                            @endforeach

                        </div>

                    @else

                        <p class="text-sm text-gray-500">
                            No subsequent readings recorded.
                        </p>

                    @endif

                </div>

            </div>
        </div>
    </div>
</x-app-layout>
