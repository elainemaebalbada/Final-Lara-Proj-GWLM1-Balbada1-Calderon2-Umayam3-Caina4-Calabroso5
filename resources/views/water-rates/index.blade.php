<x-app-layout>

    @push('styles')
        <style>
            @container (min-width: 540px) {
                .aq-filters.aq-filters--water-rates {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @container (min-width: 760px) {
                .aq-filters.aq-filters--water-rates {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }
            }

            @container (min-width: 1160px) {
                .aq-filters.aq-filters--water-rates {
                    grid-template-columns: minmax(0, 1.5fr)
                                           repeat(4, minmax(0, 1fr))
                                           auto;
                }
            }

            .aq-water-rates-table th,
            .aq-water-rates-table td {
                border-right: 1px solid #e2e8f0;
            }

            .aq-water-rates-table th:last-child,
            .aq-water-rates-table td:last-child {
                border-right: 0;
            }

            .aq-water-rates-table tbody tr {
                border-bottom: 1px solid #e2e8f0;
            }

            .aq-water-rates-table tbody tr:last-child {
                border-bottom: 0;
            }
        </style>
    @endpush

    <div class="space-y-4">

        {{-- Page heading --}}
        <x-page-heading
            title="Water Tariff Management"
            description="Manage versioned water tariffs and progressive consumption rates by classification."
        />

        {{-- Tariff statistics --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">

            <x-stat-card
                label="Total Tariffs"
                :value="$statistics['total']"
                description="All registered tariff versions"
            />

            <x-stat-card
                label="Draft"
                :value="$statistics['draft']"
                description="Tariffs being prepared"
            />

            <x-stat-card
                label="Scheduled"
                :value="$statistics['scheduled']"
                description="Tariffs awaiting activation"
            />

            <x-stat-card
                label="Active"
                :value="$statistics['active']"
                description="Currently active tariff records"
            />

        </div>

        {{-- Water tariff records --}}
        <section class="aq-card overflow-hidden">

            {{-- Records header --}}
            <div class="flex flex-col gap-2 border-b border-slate-200
                        bg-[#cce5e0] px-4 py-3 sm:flex-row
                        sm:items-center sm:justify-between sm:px-5">

                <div>

                    <h2 class="text-sm font-semibold text-slate-900">
                        Water Tariff Records
                    </h2>

                    <p class="mt-0.5 text-xs text-slate-600">
                        Review tariff versions, classifications, and effective periods.
                    </p>

                </div>

                @if (auth()->user()->isAdmin())

                    <a
                        href="{{ route('water-rates.create') }}"
                        class="aq-button-primary !min-h-[36px]
                               !px-3 !py-2 !text-xs whitespace-nowrap"
                    >
                        + Add Water Tariff
                    </a>

                @endif

            </div>

            {{-- Search and filters --}}
            <x-compact-filters>

                <form
                    method="GET"
                    action="{{ route('water-rates.index') }}"
                    class="aq-filters aq-filters--water-rates"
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
                            placeholder="Tariff or classification..."
                            class="aq-input"
                        >

                    </div>

                    {{-- Classification --}}
                    <div>

                        <label for="classification_id" class="aq-label">
                            Classification
                        </label>

                        <select
                            name="classification_id"
                            id="classification_id"
                            class="aq-input"
                        >

                            <option value="">All Classifications</option>

                            @foreach ($classifications as $classification)

                                <option
                                    value="{{ $classification->id }}"
                                    @selected((string) request('classification_id') === (string) $classification->id)
                                >
                                    {{ $classification->code }} - {{ $classification->name }}
                                </option>

                            @endforeach

                        </select>

                    </div>

                    {{-- Status --}}
                    <div>

                        <label for="status" class="aq-label">
                            Status
                        </label>

                        <select name="status" id="status" class="aq-input">

                            <option value="">All Statuses</option>

                            <option value="DRAFT" @selected(request('status') === 'DRAFT')>
                                Draft
                            </option>

                            <option value="SCHEDULED" @selected(request('status') === 'SCHEDULED')>
                                Scheduled
                            </option>

                            <option value="ACTIVE" @selected(request('status') === 'ACTIVE')>
                                Active
                            </option>

                            <option value="SUPERSEDED" @selected(request('status') === 'SUPERSEDED')>
                                Superseded
                            </option>

                            <option value="CANCELLED" @selected(request('status') === 'CANCELLED')>
                                Cancelled
                            </option>

                        </select>

                    </div>

                    {{-- Sort column --}}
                    <div>

                        <label for="sort_by" class="aq-label">
                            Sort By
                        </label>

                        <select name="sort_by" id="sort_by" class="aq-input">

                            <option
                                value="effective_from"
                                @selected($sortBy === 'effective_from')
                            >
                                Effective Date
                            </option>

                            <option value="name" @selected($sortBy === 'name')>
                                Tariff Name
                            </option>

                            <option
                                value="classification"
                                @selected($sortBy === 'classification')
                            >
                                Classification
                            </option>

                            <option value="version" @selected($sortBy === 'version')>
                                Version
                            </option>

                            <option value="status" @selected($sortBy === 'status')>
                                Status
                            </option>

                            <option value="created_at" @selected($sortBy === 'created_at')>
                                Date Created
                            </option>

                        </select>

                    </div>

                    {{-- Sort direction --}}
                    <div>

                        <label for="sort_direction" class="aq-label">
                            Direction
                        </label>

                        <select
                            name="sort_direction"
                            id="sort_direction"
                            class="aq-input"
                        >

                            <option value="asc" @selected($sortDirection === 'asc')>
                                Ascending
                            </option>

                            <option value="desc" @selected($sortDirection === 'desc')>
                                Descending
                            </option>

                        </select>

                    </div>

                    {{-- Filter actions --}}
                    <div class="aq-filter-actions">

                        <button type="submit" class="aq-button-primary">
                            Apply
                        </button>

                        <a
                            href="{{ route('water-rates.index') }}"
                            class="aq-button-secondary"
                        >
                            Reset
                        </a>

                    </div>

                </form>

            </x-compact-filters>

            {{-- Water tariff table --}}
            <div class="overflow-x-auto">

                <table class="aq-table aq-water-rates-table
                              w-full border-collapse text-left text-sm">

                    <thead class="border-y border-slate-200 bg-slate-50
                                  text-xs uppercase text-slate-600">

                        <tr>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Tariff
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Classification
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Version
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Effective Period
                            </th>

                            <th scope="col" class="px-4 py-3 whitespace-nowrap">
                                Tiers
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

                        @forelse ($waterRates as $waterRate)

                            <tr class="hover:bg-slate-50">

                                {{-- Tariff --}}
                                <td class="min-w-48 px-4 py-3">

                                    <p class="font-semibold text-aquora-900">
                                        {{ $waterRate->name }}
                                    </p>

                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ $waterRate->description ?: 'No description' }}
                                    </p>

                                </td>

                                {{-- Classification --}}
                                <td class="px-4 py-3 whitespace-nowrap">

                                    <p class="font-medium text-slate-800">
                                        {{ $waterRate->classification->name ?? 'Unavailable' }}
                                    </p>

                                    <p class="text-xs text-slate-500">
                                        {{ $waterRate->classification->code ?? 'N/A' }}
                                    </p>

                                </td>

                                {{-- Version --}}
                                <td class="px-4 py-3 whitespace-nowrap">

                                    <span class="font-semibold text-slate-700">
                                        v{{ $waterRate->version }}
                                    </span>

                                </td>

                                {{-- Effective Period --}}
                                <td class="px-4 py-3 whitespace-nowrap text-slate-600">

                                    <p>
                                        {{ $waterRate->effective_from?->format('M d, Y') }}
                                    </p>

                                    <p class="mt-0.5 text-xs text-slate-500">
                                        Until:
                                        {{ $waterRate->effective_until?->format('M d, Y') ?? 'No end date' }}
                                    </p>

                                </td>

                                {{-- Tiers --}}
                                <td class="px-4 py-3 whitespace-nowrap">

                                    <span class="font-semibold text-slate-700">
                                        {{ $waterRate->tiers_count }}
                                    </span>

                                    <span class="text-xs text-slate-500">
                                        {{ $waterRate->tiers_count === 1 ? 'tier' : 'tiers' }}
                                    </span>

                                </td>

                                {{-- Status --}}
                                <td class="px-4 py-3 whitespace-nowrap">

                                    <x-status-badge :status="$waterRate->status" />

                                </td>

                                {{-- Administrator actions --}}
                                @if (auth()->user()->isAdmin())

                                    <td class="px-4 py-3 text-left whitespace-nowrap">

                                        <div class="flex items-center justify-start gap-3">

                                            @if ($waterRate->isDraft())

                                                {{-- Edit draft --}}
                                                <a
                                                    href="{{ route('water-rates.edit', $waterRate) }}"
                                                    class="text-xs font-semibold text-aquora-700
                                                           hover:underline"
                                                >
                                                    Edit
                                                </a>

                                                {{-- Activate draft --}}
                                                <form
                                                    method="POST"
                                                    action="{{ route('water-rates.activate', $waterRate) }}"
                                                    onsubmit="return confirm('Are you sure you want to approve and activate or schedule this water tariff? Please verify its effective date and progressive rates before proceeding.')"
                                                >

                                                    @csrf

                                                    <button
                                                        type="submit"
                                                        class="text-xs font-semibold text-emerald-700
                                                               hover:underline"
                                                    >
                                                        Activate
                                                    </button>

                                                </form>

                                                {{-- Delete draft --}}
                                                <form
                                                    method="POST"
                                                    action="{{ route('water-rates.destroy', $waterRate) }}"
                                                    onsubmit="return confirm('Are you sure you want to delete this tariff draft?')"
                                                >

                                                    @csrf
                                                    @method('DELETE')

                                                    <button
                                                        type="submit"
                                                        class="text-xs font-semibold text-red-600
                                                               hover:underline"
                                                    >
                                                        Delete
                                                    </button>

                                                </form>

                                            @else

                                                <span class="text-xs text-slate-400">
                                                    Read only
                                                </span>

                                            @endif

                                        </div>

                                    </td>

                                @endif

                            </tr>

                        @empty

                            <tr>

                                <td
                                    colspan="{{ auth()->user()->isAdmin() ? 7 : 6 }}"
                                    class="px-4 py-7 text-center"
                                >

                                    <p class="text-sm font-semibold text-slate-700">
                                        No water tariffs found.
                                    </p>

                                    @if (
                                        filled(request('search'))
                                        || filled(request('classification_id'))
                                        || filled(request('status'))
                                    )

                                        <p class="mt-1 text-xs text-slate-500">
                                            Try changing your search or filters.
                                        </p>

                                        <a
                                            href="{{ route('water-rates.index') }}"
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
            @if ($waterRates->hasPages())

                <div class="border-t border-slate-200 px-4 py-3">
                    {{ $waterRates->links() }}
                </div>

            @endif

        </section>

    </div>

</x-app-layout>
