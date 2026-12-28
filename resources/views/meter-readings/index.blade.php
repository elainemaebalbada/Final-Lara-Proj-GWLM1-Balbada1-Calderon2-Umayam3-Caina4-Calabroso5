<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Meter Readings
            </h2>

            @if(auth()->user()->isAdmin() || auth()->user()->isMeterReader())
                <a href="{{ route('meter-readings.create') }}"
               class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                Record Reading
            </a>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

            @if(session('success'))
                <div class="mb-4 p-4 bg-green-100 text-green-800 rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            <div class="bg-white shadow-sm rounded-lg p-6">

                <form method="GET"
                      action="{{ route('meter-readings.index') }}"
                      class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">

                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium mb-1">
                            Search
                        </label>

                        <input type="text"
                               name="search"
                               value="{{ $filters['search'] ?? '' }}"
                               placeholder="Meter number or concessionaire"
                               class="w-full rounded-lg border-gray-300">
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-1">
                            Reading Status
                        </label>

                        <select name="status"
                                class="w-full rounded-lg border-gray-300">

                            <option value="">All statuses</option>

                            @foreach($statuses as $status)
                                <option value="{{ $status->value }}"
                                    @selected(($filters['status'] ?? '') === $status->value)>
                                    {{ $status->label() }}
                                </option>
                            @endforeach

                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-1">
                            Reading Type
                        </label>

                        <select name="reading_type"
                                class="w-full rounded-lg border-gray-300">

                            <option value="">All types</option>

                            @foreach($types as $type)
                                <option value="{{ $type->value }}"
                                    @selected(($filters['reading_type'] ?? '') === $type->value)>
                                    {{ $type->label() }}
                                </option>
                            @endforeach

                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-1">
                            Meter Number
                        </label>

                        <input type="text"
                               name="meter_number"
                               value="{{ $filters['meter_number'] ?? '' }}"
                               class="w-full rounded-lg border-gray-300">
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-1">
                            Billing Period
                        </label>

                        <input type="date"
                               name="billing_period"
                               value="{{ $filters['billing_period'] ?? '' }}"
                               class="w-full rounded-lg border-gray-300">
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-1">
                            Sort By
                        </label>

                        <select name="sort"
                                class="w-full rounded-lg border-gray-300">

                            @foreach([
                                'reading_date' => 'Reading Date',
                                'billing_period' => 'Billing Period',
                                'meter_number' => 'Meter Number',
                                'reading_type' => 'Reading Type',
                                'status' => 'Status',
                                'created_at' => 'Date Created',
                            ] as $value => $label)

                                <option value="{{ $value }}"
                                    @selected(($filters['sort'] ?? 'reading_date') === $value)>
                                    {{ $label }}
                                </option>

                            @endforeach

                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-1">
                            Direction
                        </label>

                        <select name="direction"
                                class="w-full rounded-lg border-gray-300">

                            <option value="desc"
                                @selected(($filters['direction'] ?? 'desc') === 'desc')>
                                Newest First
                            </option>

                            <option value="asc"
                                @selected(($filters['direction'] ?? '') === 'asc')>
                                Oldest First
                            </option>

                        </select>
                    </div>

                    <div class="flex items-end gap-2">
                        <button type="submit"
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            Apply Filters
                        </button>

                        <a href="{{ route('meter-readings.index') }}"
                           class="px-4 py-2 bg-gray-200 rounded-lg hover:bg-gray-300">
                            Reset
                        </a>
                    </div>

                </form>

                <div class="overflow-x-auto">

                    <table class="min-w-full divide-y divide-gray-200">

                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600">
                                    Meter Number
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600">
                                    Concessionaire
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600">
                                    Reading Date
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600">
                                    Billing Period
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600">
                                    Type
                                </th>

                                <th class="px-4 py-3 text-right text-xs font-semibold text-gray-600">
                                    Consumption (m³)
                                </th>

                                <th class="px-4 py-3 text-center text-xs font-semibold text-gray-600">
                                    Status
                                </th>

                                <th class="px-4 py-3 text-center text-xs font-semibold text-gray-600">
                                    Action
                                </th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-200">

                            @forelse($readings as $reading)

                                <tr class="hover:bg-gray-50">

                                    <td class="px-4 py-3 font-medium text-gray-900">
                                        {{ $reading->meter_number }}
                                    </td>

                                    <td class="px-4 py-3 text-sm text-gray-700">
                                        @if($reading->concessionaire)
                                            {{ trim(
                                                $reading->concessionaire->first_name . ' ' .
                                                $reading->concessionaire->last_name
                                            ) }}

                                            @if($reading->concessionaire->establishment_name)
                                                <div class="text-xs text-gray-500">
                                                    {{ $reading->concessionaire->establishment_name }}
                                                </div>
                                            @endif
                                        @else
                                            —
                                        @endif
                                    </td>

                                    <td class="px-4 py-3 text-sm">
                                        {{ $reading->reading_date?->format('M d, Y') }}
                                    </td>

                                    <td class="px-4 py-3 text-sm">
                                        {{ $reading->billing_period?->format('F Y') ?? '—' }}
                                    </td>

                                    <td class="px-4 py-3 text-sm">
                                        {{ $reading->reading_type->label() }}
                                    </td>

                                    <td class="px-4 py-3 text-right text-sm">
                                        {{ $reading->consumption !== null
                                            ? number_format((float) $reading->consumption, 3)
                                            : '—' }}
                                    </td>

                                    <td class="px-4 py-3 text-center">

                                        @php
                                            $statusColors = [
                                                'DRAFT' => 'bg-gray-100 text-gray-700',
                                                'SUBMITTED' => 'bg-blue-100 text-blue-700',
                                                'FLAGGED' => 'bg-red-100 text-red-700',
                                                'BILLED' => 'bg-green-100 text-green-700',
                                                'VOIDED' => 'bg-gray-200 text-gray-600',
                                            ];
                                        @endphp

                                        <span class="px-3 py-1 rounded-full text-xs font-semibold
                                            {{ $statusColors[$reading->status->value] ?? 'bg-gray-100 text-gray-700' }}">

                                            {{ $reading->status->label() }}

                                        </span>

                                        @if($reading->is_abnormal)
                                            <div class="mt-1 text-xs text-red-600">
                                                Abnormal
                                            </div>
                                        @endif

                                    </td>

                                    <td class="px-4 py-3 text-center">

                                        <a href="{{ route('meter-readings.show', $reading) }}"
                                           class="text-blue-600 hover:text-blue-800 font-medium text-sm">
                                            View
                                        </a>

                                    </td>

                                </tr>

                            @empty

                                <tr>
                                    <td colspan="8"
                                        class="px-4 py-8 text-center text-gray-500">
                                        No meter readings found.
                                    </td>
                                </tr>

                            @endforelse

                        </tbody>

                    </table>

                </div>

                <div class="mt-6">
                    {{ $readings->links() }}
                </div>

                <div class="mt-3 text-sm text-gray-500">
                    Showing {{ $readings->firstItem() ?? 0 }}
                    to {{ $readings->lastItem() ?? 0 }}
                    of {{ $readings->total() }} readings.
                </div>

            </div>
        </div>
    </div>
</x-app-layout>
