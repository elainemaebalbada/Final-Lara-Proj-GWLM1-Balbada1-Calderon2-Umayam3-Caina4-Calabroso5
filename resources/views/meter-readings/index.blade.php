<x-app-layout>

    @push('styles')
        <style>
            @container (min-width: 540px) {
                .aq-filters.aq-filters--meter-readings {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @container (min-width: 900px) {
                .aq-filters.aq-filters--meter-readings {
                    grid-template-columns: repeat(4, minmax(0, 1fr));
                }
            }

            .aq-meter-readings-table th,
            .aq-meter-readings-table td {
                border-right: 1px solid #e2e8f0;
            }

            .aq-meter-readings-table th:last-child,
            .aq-meter-readings-table td:last-child {
                border-right: 0;
            }

            .aq-meter-readings-table tbody tr {
                border-bottom: 1px solid #e2e8f0;
            }

            .aq-meter-readings-table tbody tr:last-child {
                border-bottom: 0;
            }
        </style>
    @endpush

    <div class="space-y-4">

        <x-page-heading
            title="Meter Readings"
            description="Manage recorded meter readings and water consumption."
        />

        <section class="aq-card overflow-hidden">

            {{-- Records header --}}
            <div class="flex flex-col gap-2 border-b border-slate-200
                        bg-[#cce5e0] px-4 py-3 sm:flex-row
                        sm:items-center sm:justify-between sm:px-5">

                <div>
                    <h2 class="text-sm font-semibold text-slate-900">
                        Meter Reading Records
                    </h2>

                    <p class="mt-0.5 text-xs text-slate-600">
                        {{ number_format($readings->total()) }}
                        recorded meter readings
                    </p>
                </div>

                @if (auth()->user()->isAdmin() || auth()->user()->isMeterReader())
                    <a
                        href="{{ route('meter-readings.create') }}"
                        class="aq-button-primary !min-h-[36px]
                               !px-3 !py-2 !text-xs whitespace-nowrap"
                    >
                        + Record Reading
                    </a>
                @endif

            </div>

            {{-- Search and filters --}}
            <x-compact-filters>

                <form
                    method="GET"
                    action="{{ route('meter-readings.index') }}"
                    class="aq-filters aq-filters--meter-readings"
                >

                    {{-- Search --}}
                    <div>
                        <label for="search" class="aq-label">
                            Search
                        </label>

                        <input
                            type="text"
                            id="search"
                            name="search"
                            value="{{ $filters['search'] ?? '' }}"
                            placeholder="Meter number or concessionaire"
                            class="aq-input"
                        >
                    </div>

                    {{-- Reading Status --}}
                    <div>
                        <label for="status" class="aq-label">
                            Reading Status
                        </label>

                        <select name="status" id="status" class="aq-input">

                            <option value="">All statuses</option>

                            @foreach ($statuses as $status)
                                <option
                                    value="{{ $status->value }}"
                                    @selected(($filters['status'] ?? '') === $status->value)
                                >
                                    {{ $status->label() }}
                                </option>
                            @endforeach

                        </select>
                    </div>

                    {{-- Reading Type --}}
                    <div>
                        <label for="reading_type" class="aq-label">
                            Reading Type
                        </label>

                        <select
                            name="reading_type"
                            id="reading_type"
                            class="aq-input"
                        >

                            <option value="">All types</option>

                            @foreach ($types as $type)
                                <option
                                    value="{{ $type->value }}"
                                    @selected(($filters['reading_type'] ?? '') === $type->value)
                                >
                                    {{ $type->label() }}
                                </option>
                            @endforeach

                        </select>
                    </div>

                    {{-- Meter Number --}}
                    <div>
                        <label for="meter_number" class="aq-label">
                            Meter Number
                        </label>

                        <input
                            type="text"
                            id="meter_number"
                            name="meter_number"
                            value="{{ $filters['meter_number'] ?? '' }}"
                            placeholder="Enter meter number"
                            class="aq-input"
                        >
                    </div>

                    {{-- Billing Period --}}
                    <div>
                        <label for="billing_period" class="aq-label">
                            Billing Period
                        </label>

                        <input
                            type="date"
                            id="billing_period"
                            name="billing_period"
                            value="{{ $filters['billing_period'] ?? '' }}"
                            class="aq-input"
                        >
                    </div>

                    {{-- Sort By --}}
                    <div>
                        <label for="sort" class="aq-label">
                            Sort By
                        </label>

                        <select name="sort" id="sort" class="aq-input">

                            @foreach ([
                                'reading_date' => 'Reading Date',
                                'billing_period' => 'Billing Period',
                                'meter_number' => 'Meter Number',
                                'reading_type' => 'Reading Type',
                                'status' => 'Status',
                                'created_at' => 'Date Created',
                            ] as $value => $label)

                                <option
                                    value="{{ $value }}"
                                    @selected(($filters['sort'] ?? 'reading_date') === $value)
                                >
                                    {{ $label }}
                                </option>

                            @endforeach

                        </select>
                    </div>

                    {{-- Direction --}}
                    <div>
                        <label for="direction" class="aq-label">
                            Direction
                        </label>

                        <select name="direction" id="direction" class="aq-input">

                            <option
                                value="desc"
                                @selected(($filters['direction'] ?? 'desc') === 'desc')
                            >
                                Newest First
                            </option>

                            <option
                                value="asc"
                                @selected(($filters['direction'] ?? '') === 'asc')
                            >
                                Oldest First
                            </option>

                        </select>
                    </div>

                    {{-- Filter actions --}}
                    <div class="aq-filter-actions">

                        <button type="submit" class="aq-button-primary">
                            Apply Filters
                        </button>

                        <a
                            href="{{ route('meter-readings.index') }}"
                            class="aq-button-secondary"
                        >
                            Reset
                        </a>

                    </div>

                </form>

            </x-compact-filters>

            {{-- Meter reading records --}}
            <div class="overflow-x-auto">

                <table class="aq-table aq-meter-readings-table
                              w-full border-collapse text-left text-sm">

                    <thead class="border-y border-slate-200 bg-slate-50
                                  text-xs uppercase text-slate-600">

                        <tr>
                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Meter Number
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Concessionaire
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Reading Date
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Billing Period
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Type
                            </th>

                            <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">
                                Consumption (<span class="normal-case">m&sup3;</span>)
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Status
                            </th>

                            <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">
                                Action
                            </th>
                        </tr>

                    </thead>

                    <tbody class="bg-white">

                        @forelse ($readings as $reading)

                            <tr class="hover:bg-slate-50">

                                <td class="px-4 py-3 font-semibold
                                           text-slate-800 whitespace-nowrap">
                                    {{ $reading->meter_number }}
                                </td>

                                <td class="px-4 py-3 text-slate-700">

                                    @if ($reading->concessionaire)

                                        {{ trim(
                                            $reading->concessionaire->first_name . ' ' .
                                            $reading->concessionaire->last_name
                                        ) }}

                                        @if ($reading->concessionaire->establishment_name)
                                            <div class="mt-0.5 text-xs text-slate-500">
                                                {{ $reading->concessionaire->establishment_name }}
                                            </div>
                                        @endif

                                    @else
                                        &mdash;
                                    @endif

                                </td>

                                <td class="px-4 py-3 whitespace-nowrap">
                                    {{ $reading->reading_date?->format('M d, Y') }}
                                </td>

                                <td class="px-4 py-3 whitespace-nowrap">
                                    {{ $reading->billing_period?->format('F Y') ?? 'N/A' }}
                                </td>

                                <td class="px-4 py-3 whitespace-nowrap">
                                    {{ $reading->reading_type->label() }}
                                </td>

                                <td class="px-4 py-3 text-left tabular-nums">

                                    @if ($reading->consumption !== null)
                                        {{ number_format((float) $reading->consumption, 3) }}
                                    @else
                                        &mdash;
                                    @endif

                                </td>

                                <td class="px-4 py-3 whitespace-nowrap">

                                    <x-status-badge
                                        :status="$reading->status->value"
                                        :label="$reading->status->label()"
                                    />

                                    @if ($reading->is_abnormal)
                                        <div class="mt-1 text-xs font-medium text-red-600">
                                            Abnormal
                                        </div>
                                    @endif

                                </td>

                                <td class="px-4 py-3 text-left whitespace-nowrap">

                                    <a
                                        href="{{ route('meter-readings.show', $reading) }}"
                                        class="text-xs font-semibold text-aquora-700
                                               hover:text-aquora-900"
                                    >
                                        View
                                    </a>

                                </td>

                            </tr>

                        @empty

                            <tr>
                                <td colspan="8" class="px-4 py-7 text-center">
                                    <p class="text-sm font-semibold text-slate-700">
                                        No meter readings found.
                                    </p>
                                </td>
                            </tr>

                        @endforelse

                    </tbody>

                </table>

            </div>

            {{-- Pagination and record information --}}
            @if ($readings->total() > 0)

                <div class="border-t border-slate-200 px-4 py-3">

                    @if ($readings->hasPages())
                        {{ $readings->links() }}
                    @else
                        <p class="text-xs text-slate-500">
                            Showing {{ $readings->firstItem() ?? 0 }}
                            to {{ $readings->lastItem() ?? 0 }}
                            of {{ $readings->total() }} readings.
                        </p>
                    @endif

                </div>

            @endif

        </section>

    </div>

</x-app-layout>
