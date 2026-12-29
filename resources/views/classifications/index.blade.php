<x-app-layout>

    @push('styles')
        <style>
            @container (min-width: 540px) {
                .aq-filters.aq-filters--classifications {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }

                .aq-filters.aq-filters--classifications .aq-filter-actions {
                    grid-column: span 2;
                }
            }

            @container (min-width: 1050px) {
                .aq-filters.aq-filters--classifications {
                    grid-template-columns: minmax(0, 1.6fr)
                                           repeat(3, minmax(0, 1fr))
                                           auto;
                }

                .aq-filters.aq-filters--classifications .aq-filter-actions {
                    grid-column: auto;
                }
            }

            .aq-classifications-table th,
            .aq-classifications-table td {
                border-right: 1px solid #e2e8f0;
            }

            .aq-classifications-table th:last-child,
            .aq-classifications-table td:last-child {
                border-right: 0;
            }

            .aq-classifications-table tbody tr {
                border-bottom: 1px solid #e2e8f0;
            }

            .aq-classifications-table tbody tr:last-child {
                border-bottom: 0;
            }
        </style>
    @endpush

    <div class="space-y-4">

        {{-- Page heading --}}
        <x-page-heading
            title="Classification Management"
            description="Manage the classifications used for AQUORA water service connections."
        />

        {{-- Classification statistics --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">

            <x-stat-card
                label="Total Classifications"
                :value="$statistics['total']"
                description="Registered classifications"
            />

            <x-stat-card
                label="Active"
                :value="$statistics['active']"
                description="Available for new assignments"
            />

            <x-stat-card
                label="Inactive"
                :value="$statistics['inactive']"
                description="Unavailable for new assignments"
            />

        </div>

        {{-- Classification records --}}
        <section class="aq-card overflow-hidden">

            {{-- Records header --}}
            <div class="flex flex-col gap-2 border-b border-slate-200
                        bg-[#cce5e0] px-4 py-3 sm:flex-row
                        sm:items-center sm:justify-between sm:px-5">

                <div>

                    <h2 class="text-sm font-semibold text-slate-900">
                        Classification Records
                    </h2>

                    <p class="mt-0.5 text-xs text-slate-600">
                        Search, filter, and manage registered classifications.
                    </p>

                </div>

                @if (auth()->user()->isAdmin())

                    <a
                        href="{{ route('classifications.create') }}"
                        class="aq-button-primary !min-h-[36px]
                               !px-3 !py-2 !text-xs whitespace-nowrap"
                    >
                        + Add Classification
                    </a>

                @endif

            </div>

            {{-- Search and filters --}}
            <x-compact-filters>

                <form
                    method="GET"
                    action="{{ route('classifications.index') }}"
                    class="aq-filters aq-filters--classifications"
                >

                    {{-- Search --}}
                    <div>

                        <label for="search" class="aq-label">
                            Search
                        </label>

                        <input
                            type="search"
                            id="search"
                            name="search"
                            value="{{ request('search') }}"
                            placeholder="Code or classification name..."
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

                            <option value="">All Statuses</option>

                            <option
                                value="ACTIVE"
                                @selected(request('status') === 'ACTIVE')
                            >
                                Active
                            </option>

                            <option
                                value="INACTIVE"
                                @selected(request('status') === 'INACTIVE')
                            >
                                Inactive
                            </option>

                        </select>

                    </div>

                    {{-- Sorting column --}}
                    <div>

                        <label for="sort_by" class="aq-label">
                            Sort By
                        </label>

                        <select
                            name="sort_by"
                            id="sort_by"
                            class="aq-input"
                        >

                            <option
                                value="name"
                                @selected($sortBy === 'name')
                            >
                                Sort by Name
                            </option>

                            <option
                                value="code"
                                @selected($sortBy === 'code')
                            >
                                Sort by Code
                            </option>

                            <option
                                value="status"
                                @selected($sortBy === 'status')
                            >
                                Sort by Status
                            </option>

                            <option
                                value="created_at"
                                @selected($sortBy === 'created_at')
                            >
                                Sort by Date Created
                            </option>

                        </select>

                    </div>

                    {{-- Sorting direction --}}
                    <div>

                        <label for="sort_direction" class="aq-label">
                            Direction
                        </label>

                        <select
                            name="sort_direction"
                            id="sort_direction"
                            class="aq-input"
                        >

                            <option
                                value="asc"
                                @selected($sortDirection === 'asc')
                            >
                                Ascending
                            </option>

                            <option
                                value="desc"
                                @selected($sortDirection === 'desc')
                            >
                                Descending
                            </option>

                        </select>

                    </div>

                    {{-- Filter actions --}}
                    <div class="aq-filter-actions">

                        <button type="submit" class="aq-button-primary">
                            Apply Filters
                        </button>

                        <a
                            href="{{ route('classifications.index') }}"
                            class="aq-button-secondary"
                        >
                            Reset
                        </a>

                    </div>

                </form>

            </x-compact-filters>

            {{-- Current sorting information --}}
            <div class="px-4 pb-3 text-xs text-slate-500">

                Sorted by

                <span class="font-semibold text-slate-700">
                    {{ [
                        'name' => 'Classification Name',
                        'code' => 'Classification Code',
                        'status' => 'Status',
                        'created_at' => 'Date Created',
                    ][$sortBy] }}
                </span>

                ({{ $sortDirection === 'asc' ? 'Ascending' : 'Descending' }})

            </div>

            {{-- Classification table --}}
            <div class="overflow-x-auto">

                <table class="aq-table aq-classifications-table
                              w-full border-collapse text-left text-sm">

                    <thead class="border-y border-slate-200 bg-slate-50
                                  text-xs uppercase text-slate-600">

                        <tr>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Code
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Classification
                            </th>

                            <th scope="col" class="px-4 py-3">
                                Description
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Status
                            </th>

                            @if (auth()->user()->isAdmin())

                                <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">
                                    Actions
                                </th>

                            @endif

                        </tr>

                    </thead>

                    <tbody class="bg-white">

                        @forelse ($classifications as $classification)

                            <tr class="hover:bg-slate-50">

                                {{-- Classification Code --}}
                                <td class="px-4 py-3 font-semibold
                                           text-aquora-900 whitespace-nowrap">
                                    {{ $classification->code }}
                                </td>

                                {{-- Classification Name --}}
                                <td class="px-4 py-3 font-medium
                                           text-slate-800 whitespace-nowrap">
                                    {{ $classification->name }}
                                </td>

                                {{-- Description --}}
                                <td class="min-w-48 px-4 py-3 text-slate-600">
                                    {{ $classification->description ?: 'No description' }}
                                </td>

                                {{-- Status --}}
                                <td class="px-4 py-3 whitespace-nowrap">

                                    <x-status-badge
                                        :status="$classification->status"
                                    />

                                </td>

                                {{-- Administrator actions --}}
                                @if (auth()->user()->isAdmin())

                                    <td class="px-4 py-3 text-left whitespace-nowrap">

                                        <div class="flex items-center justify-start gap-3">

                                            <a
                                                href="{{ route('classifications.edit', $classification) }}"
                                                class="text-xs font-semibold text-aquora-700
                                                       hover:underline"
                                            >
                                                Edit
                                            </a>

                                            <form
                                                method="POST"
                                                action="{{ route('classifications.toggle-status', $classification) }}"
                                            >

                                                @csrf
                                                @method('PATCH')

                                                <button
                                                    type="submit"
                                                    class="text-xs font-semibold
                                                           {{ $classification->isActive()
                                                               ? 'text-red-600'
                                                               : 'text-emerald-700' }}
                                                           hover:underline"
                                                    data-confirm="Are you sure you want to {{ $classification->isActive() ? 'deactivate' : 'activate' }} this classification?"
                                                        onclick="return confirm(this.dataset.confirm)"
                                                >
                                                    {{ $classification->isActive()
                                                        ? 'Deactivate'
                                                        : 'Activate' }}
                                                </button>

                                            </form>

                                        </div>

                                    </td>

                                @endif

                            </tr>

                        @empty

                            <tr>

                                <td
                                    colspan="{{ auth()->user()->isAdmin() ? 5 : 4 }}"
                                    class="px-4 py-7 text-center"
                                >

                                    <p class="text-sm font-semibold text-slate-700">
                                        No classifications found.
                                    </p>

                                    <p class="mt-1 text-xs text-slate-500">
                                        Try changing your search or filters.
                                    </p>

                                    <a
                                        href="{{ route('classifications.index') }}"
                                        class="mt-2 inline-block text-xs font-semibold
                                               text-aquora-700 hover:text-aquora-900"
                                    >
                                        Clear search and filters
                                    </a>

                                </td>

                            </tr>

                        @endforelse

                    </tbody>

                </table>

            </div>

            {{-- Pagination --}}
            @if ($classifications->hasPages())

                <div class="border-t border-slate-200 px-4 py-3">
                    {{ $classifications->links() }}
                </div>

            @endif

        </section>

    </div>

</x-app-layout>
