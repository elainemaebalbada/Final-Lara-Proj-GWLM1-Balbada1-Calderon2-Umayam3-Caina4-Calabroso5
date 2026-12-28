<x-app-layout>

    @push('styles')
        <style>
            @container (min-width: 540px) {
                .aq-filters.aq-filters--meter-replacements {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }

                .aq-filters.aq-filters--meter-replacements .aq-filter-actions {
                    grid-column: span 2;
                }
            }

            @container (min-width: 720px) {
                .aq-filters.aq-filters--meter-replacements {
                    grid-template-columns: minmax(0, 2fr)
                                           minmax(0, 1fr)
                                           auto;
                }

                .aq-filters.aq-filters--meter-replacements .aq-filter-actions {
                    grid-column: auto;
                }
            }

            .aq-meter-replacements-table th,
            .aq-meter-replacements-table td {
                border-right: 1px solid #e2e8f0;
            }

            .aq-meter-replacements-table th:last-child,
            .aq-meter-replacements-table td:last-child {
                border-right: 0;
            }

            .aq-meter-replacements-table tbody tr {
                border-bottom: 1px solid #e2e8f0;
            }

            .aq-meter-replacements-table tbody tr:last-child {
                border-bottom: 0;
            }
        </style>
    @endpush

    <div class="space-y-4">

        {{-- Page heading --}}
        <x-page-heading
            title="Meter Replacement History"
            description="Manage meter replacement records and preserve historical meter readings."
        />

        <section class="aq-card overflow-hidden">

            {{-- Records header --}}
            <div class="flex flex-col gap-2 border-b border-slate-200
                        bg-[#cce5e0] px-4 py-3 sm:flex-row
                        sm:items-center sm:justify-between sm:px-5">

                <div>

                    <h2 class="text-sm font-semibold text-slate-900">
                        Meter Replacement Records
                    </h2>

                    <p class="mt-0.5 text-xs text-slate-600">
                        {{ number_format($replacements->total()) }}
                        registered meter replacements
                    </p>

                </div>

                @if (auth()->user()->isAdmin())

                    <a
                        href="{{ route('meter-replacements.create') }}"
                        class="aq-button-primary !min-h-[36px]
                               !px-3 !py-2 !text-xs whitespace-nowrap"
                    >
                        + Register Replacement
                    </a>

                @endif

            </div>

            {{-- Search and filters --}}
            <x-compact-filters>

                <form
                    method="GET"
                    action="{{ route('meter-replacements.index') }}"
                    class="aq-filters aq-filters--meter-replacements"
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
                            value="{{ request('search') }}"
                            placeholder="Old meter, new meter, or reason"
                            class="aq-input"
                        >

                    </div>

                    {{-- Replacement Date --}}
                    <div>

                        <label for="replacement_date" class="aq-label">
                            Replacement Date
                        </label>

                        <input
                            type="date"
                            id="replacement_date"
                            name="replacement_date"
                            value="{{ request('replacement_date') }}"
                            class="aq-input"
                        >

                    </div>

                    {{-- Filter actions --}}
                    <div class="aq-filter-actions">

                        <button type="submit" class="aq-button-primary">
                            Search
                        </button>

                        <a
                            href="{{ route('meter-replacements.index') }}"
                            class="aq-button-secondary"
                        >
                            Reset
                        </a>

                    </div>

                </form>

            </x-compact-filters>

            {{-- Replacement records table --}}
            <div class="overflow-x-auto">

                <table class="aq-table aq-meter-replacements-table
                              w-full border-collapse text-left text-sm">

                    <thead class="border-y border-slate-200 bg-slate-50
                                  text-xs uppercase text-slate-600">

                        <tr>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Old Meter
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                New Meter
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Replacement Date
                            </th>

                            <th scope="col" class="px-4 py-3 text-right whitespace-nowrap">
                                Old Final Reading
                            </th>

                            <th scope="col" class="px-4 py-3 text-right whitespace-nowrap">
                                New Initial Reading
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Recorded By
                            </th>

                            <th scope="col" class="px-4 py-3 text-right whitespace-nowrap">
                                Action
                            </th>

                        </tr>

                    </thead>

                    <tbody class="bg-white">

                        @forelse ($replacements as $replacement)

                            <tr class="hover:bg-slate-50">

                                {{-- Old Meter --}}
                                <td class="px-4 py-3 font-semibold
                                           text-slate-800 whitespace-nowrap">
                                    {{ $replacement->old_meter_number }}
                                </td>

                                {{-- New Meter --}}
                                <td class="px-4 py-3 font-semibold
                                           text-slate-800 whitespace-nowrap">
                                    {{ $replacement->new_meter_number }}
                                </td>

                                {{-- Replacement Date --}}
                                <td class="px-4 py-3 text-slate-700 whitespace-nowrap">
                                    {{ $replacement->replacement_date?->format('M d, Y') }}
                                </td>

                                {{-- Old Final Reading --}}
                                <td class="px-4 py-3 text-right text-slate-700
                                           tabular-nums whitespace-nowrap">
                                    {{ number_format((float) $replacement->old_final_reading, 3) }}
                                    m&sup3;
                                </td>

                                {{-- New Initial Reading --}}
                                <td class="px-4 py-3 text-right text-slate-700
                                           tabular-nums whitespace-nowrap">
                                    {{ number_format((float) $replacement->new_initial_reading, 3) }}
                                    m&sup3;
                                </td>

                                {{-- Recorded By --}}
                                <td class="px-4 py-3 text-slate-700">
                                    {{ $replacement->recordedBy?->name ?? 'Unknown' }}
                                </td>

                                {{-- Action --}}
                                <td class="px-4 py-3 text-right whitespace-nowrap">

                                    <a
                                        href="{{ route('meter-replacements.show', $replacement) }}"
                                        class="text-xs font-semibold text-aquora-700
                                               hover:text-aquora-900"
                                    >
                                        View Details
                                    </a>

                                </td>

                            </tr>

                        @empty

                            <tr>

                                <td colspan="7" class="px-4 py-7 text-center">

                                    <p class="text-sm font-semibold text-slate-700">
                                        No meter replacement records found.
                                    </p>

                                    @if (
                                        filled(request('search'))
                                        || filled(request('replacement_date'))
                                    )

                                        <p class="mt-1 text-xs text-slate-500">
                                            Try changing your search or filter.
                                        </p>

                                        <a
                                            href="{{ route('meter-replacements.index') }}"
                                            class="mt-2 inline-block text-xs font-semibold
                                                   text-aquora-700 hover:text-aquora-900"
                                        >
                                            Clear search and filters
                                        </a>

                                    @endif

                                </td>

                            </tr>

                        @endforelse

                    </tbody>

                </table>

            </div>

            {{-- Pagination --}}
            @if ($replacements->total() > 0)

                <div class="border-t border-slate-200 px-4 py-3">

                    @if ($replacements->hasPages())

                        {{ $replacements->links() }}

                    @else

                        <p class="text-xs text-slate-500">
                            Showing {{ $replacements->firstItem() ?? 0 }}
                            to {{ $replacements->lastItem() ?? 0 }}
                            of {{ $replacements->total() }} replacement records.
                        </p>

                    @endif

                </div>

            @endif

        </section>

    </div>

</x-app-layout>
