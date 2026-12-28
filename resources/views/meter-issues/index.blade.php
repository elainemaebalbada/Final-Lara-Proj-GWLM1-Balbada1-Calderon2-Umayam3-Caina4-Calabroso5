<x-app-layout>

    @push('styles')
        <style>
            @container (min-width: 540px) {
                .aq-filters.aq-filters--meter-issues {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }

                .aq-filters.aq-filters--meter-issues .aq-filter-actions {
                    grid-column: span 2;
                }
            }

            @container (min-width: 1050px) {
                .aq-filters.aq-filters--meter-issues {
                    grid-template-columns: minmax(0, 1.5fr)
                                           repeat(3, minmax(0, 1fr))
                                           auto;
                }

                .aq-filters.aq-filters--meter-issues .aq-filter-actions {
                    grid-column: auto;
                }
            }

            .aq-meter-issues-table th,
            .aq-meter-issues-table td {
                border-right: 1px solid #e2e8f0;
            }

            .aq-meter-issues-table th:last-child,
            .aq-meter-issues-table td:last-child {
                border-right: 0;
            }

            .aq-meter-issues-table tbody tr {
                border-bottom: 1px solid #e2e8f0;
            }

            .aq-meter-issues-table tbody tr:last-child {
                border-bottom: 0;
            }
        </style>
    @endpush

    <div class="space-y-4">

        {{-- Page heading --}}
        <x-page-heading
            title="Meter Issues"
            description="Monitor reported meter problems and their resolution status."
        />

        <section class="aq-card overflow-hidden">

            {{-- Records header --}}
            <div class="flex flex-col gap-2 border-b border-slate-200
                        bg-[#cce5e0] px-4 py-3 sm:flex-row
                        sm:items-center sm:justify-between sm:px-5">

                <div>

                    <h2 class="text-sm font-semibold text-slate-900">
                        Meter Issue Records
                    </h2>

                    <p class="mt-0.5 text-xs text-slate-600">
                        {{ number_format($issues->total()) }}
                        reported meter issues
                    </p>

                </div>

                @if (auth()->user()->isAdmin() || auth()->user()->isMeterReader())

                    <a
                        href="{{ route('meter-issues.create') }}"
                        class="aq-button-primary !min-h-[36px]
                               !px-3 !py-2 !text-xs whitespace-nowrap"
                    >
                        + Report Issue
                    </a>

                @endif

            </div>

            {{-- Search and filters --}}
            <x-compact-filters>

                <form
                    method="GET"
                    action="{{ route('meter-issues.index') }}"
                    class="aq-filters aq-filters--meter-issues"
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
                            placeholder="Meter number or description"
                            class="aq-input"
                        >

                    </div>

                    {{-- Status --}}
                    <div>

                        <label for="status" class="aq-label">
                            Status
                        </label>

                        <select
                            name="status"
                            id="status"
                            class="aq-input"
                        >

                            <option value="">All statuses</option>

                            @foreach ($statuses as $status)

                                <option
                                    value="{{ $status->value }}"
                                    @selected(request('status') === $status->value)
                                >
                                    {{ $status->label() }}
                                </option>

                            @endforeach

                        </select>

                    </div>

                    {{-- Issue Type --}}
                    <div>

                        <label for="issue_type" class="aq-label">
                            Issue Type
                        </label>

                        <select
                            name="issue_type"
                            id="issue_type"
                            class="aq-input"
                        >

                            <option value="">All issue types</option>

                            @foreach ($issueTypes as $type)

                                <option
                                    value="{{ $type }}"
                                    @selected(request('issue_type') === $type)
                                >
                                    {{ ucwords(strtolower(str_replace('_', ' ', $type))) }}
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
                            value="{{ request('meter_number') }}"
                            placeholder="Enter meter number"
                            class="aq-input"
                        >

                    </div>

                    {{-- Filter actions --}}
                    <div class="aq-filter-actions">

                        <button type="submit" class="aq-button-primary">
                            Apply Filters
                        </button>

                        <a
                            href="{{ route('meter-issues.index') }}"
                            class="aq-button-secondary"
                        >
                            Reset
                        </a>

                    </div>

                </form>

            </x-compact-filters>

            {{-- Meter issues table --}}
            <div class="overflow-x-auto">

                <table class="aq-table aq-meter-issues-table
                              w-full border-collapse text-left text-sm">

                    <thead class="border-y border-slate-200 bg-slate-50
                                  text-xs uppercase text-slate-600">

                        <tr>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Meter Number
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Issue Type
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Description
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Reported Date
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Reported By
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Status
                            </th>

                            <th scope="col" class="px-4 py-3 text-right whitespace-nowrap">
                                Action
                            </th>

                        </tr>

                    </thead>

                    <tbody class="bg-white">

                        @forelse ($issues as $issue)

                            <tr class="hover:bg-slate-50">

                                {{-- Meter Number --}}
                                <td class="px-4 py-3 font-semibold
                                           text-slate-800 whitespace-nowrap">
                                    {{ $issue->meter_number }}
                                </td>

                                {{-- Issue Type --}}
                                <td class="px-4 py-3 text-slate-700 whitespace-nowrap">
                                    {{ ucwords(strtolower(str_replace('_', ' ', $issue->issue_type))) }}
                                </td>

                                {{-- Description --}}
                                <td class="px-4 py-3 text-slate-700 max-w-xs">

                                    <p
                                        class="truncate"
                                        title="{{ $issue->description }}"
                                    >
                                        {{ $issue->description }}
                                    </p>

                                </td>

                                {{-- Reported Date --}}
                                <td class="px-4 py-3 text-slate-700 whitespace-nowrap">
                                    {{ $issue->reported_at?->format('M d, Y') }}
                                </td>

                                {{-- Reported By --}}
                                <td class="px-4 py-3 text-slate-700">
                                    {{ $issue->reportedBy?->name ?? 'Unknown' }}
                                </td>

                                {{-- Status --}}
                                <td class="px-4 py-3 whitespace-nowrap">

                                    @php
                                        $badgeVariant = match ($issue->status) {
                                            \App\Enums\MeterIssueStatus::REPORTED => 'aq-badge-info',
                                            \App\Enums\MeterIssueStatus::UNDER_INSPECTION => 'aq-badge-warning',
                                            \App\Enums\MeterIssueStatus::RESOLVED => 'aq-badge-success',
                                            \App\Enums\MeterIssueStatus::CANCELLED => 'aq-badge-neutral',
                                        };
                                    @endphp

                                    <span class="aq-badge whitespace-nowrap {{ $badgeVariant }}">
                                        {{ $issue->status->label() }}
                                    </span>

                                </td>

                                {{-- Action --}}
                                <td class="px-4 py-3 text-right whitespace-nowrap">

                                    <a
                                        href="{{ route('meter-issues.show', $issue) }}"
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
                                        No meter issues found.
                                    </p>

                                    @if (
                                        filled(request('search'))
                                        || filled(request('status'))
                                        || filled(request('issue_type'))
                                        || filled(request('meter_number'))
                                    )

                                        <p class="mt-1 text-xs text-slate-500">
                                            Try changing your search or filters.
                                        </p>

                                        <a
                                            href="{{ route('meter-issues.index') }}"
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
            @if ($issues->total() > 0)

                <div class="border-t border-slate-200 px-4 py-3">

                    @if ($issues->hasPages())

                        {{ $issues->links() }}

                    @else

                        <p class="text-xs text-slate-500">
                            Showing {{ $issues->firstItem() ?? 0 }}
                            to {{ $issues->lastItem() ?? 0 }}
                            of {{ $issues->total() }} meter issues.
                        </p>

                    @endif

                </div>

            @endif

        </section>

    </div>

</x-app-layout>
