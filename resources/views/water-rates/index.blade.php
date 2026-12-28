<x-app-layout>
    <div class="space-y-6">

        <x-page-heading
            title="Water Tariff Management"
            description="Manage versioned water tariffs and progressive consumption rates by classification."
        >
            <x-slot name="actions">
                @if (auth()->user()->isAdmin())
                    <a href="{{ route('water-rates.create') }}"
                       class="aq-button-primary">
                        + Add Water Tariff
                    </a>
                @endif
            </x-slot>
        </x-page-heading>

        <x-flash-message />

        {{-- Tariff statistics --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">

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

        {{-- Tariff records --}}
        <x-card
            title="Water Tariff Records"
            description="Search, filter, sort and review tariff versions, classifications, effective periods, and progressive rates."
        >

            <form method="GET"
                  action="{{ route('water-rates.index') }}"
                  class="mb-6 grid grid-cols-1 gap-3 md:grid-cols-3 xl:grid-cols-6">

                {{-- Search --}}
                <input
                    type="search"
                    name="search"
                    value="{{ request('search') }}"
                    placeholder="Search tariff or classification..."
                    class="w-full rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                >

                {{-- Classification filter --}}
                <select
                    name="classification_id"
                    class="rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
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

                {{-- Status filter --}}
                <select
                    name="status"
                    class="rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                >
                    <option value="">All Statuses</option>
                    <option value="DRAFT" @selected(request('status') === 'DRAFT')>Draft</option>
                    <option value="SCHEDULED" @selected(request('status') === 'SCHEDULED')>Scheduled</option>
                    <option value="ACTIVE" @selected(request('status') === 'ACTIVE')>Active</option>
                    <option value="SUPERSEDED" @selected(request('status') === 'SUPERSEDED')>Superseded</option>
                    <option value="CANCELLED" @selected(request('status') === 'CANCELLED')>Cancelled</option>
                </select>

                {{-- Sort column --}}
                <select
                    name="sort_by"
                    class="rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                >
                    <option value="effective_from" @selected($sortBy === 'effective_from')>Effective Date</option>
                    <option value="name" @selected($sortBy === 'name')>Tariff Name</option>
                    <option value="classification" @selected($sortBy === 'classification')>Classification</option>
                    <option value="version" @selected($sortBy === 'version')>Version</option>
                    <option value="status" @selected($sortBy === 'status')>Status</option>
                    <option value="created_at" @selected($sortBy === 'created_at')>Date Created</option>
                </select>

                {{-- Sort direction --}}
                <select
                    name="sort_direction"
                    class="rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                >
                    <option value="asc" @selected($sortDirection === 'asc')>
                        Ascending
                    </option>
                    <option value="desc" @selected($sortDirection === 'desc')>
                        Descending
                    </option>
                </select>

                <div class="flex gap-2">
                    <button type="submit"
                            class="aq-button-primary flex-1">
                        Apply
                    </button>

                    <a href="{{ route('water-rates.index') }}"
                       class="aq-button-secondary text-center">
                        Reset
                    </a>
                </div>

            </form>

            @if ($waterRates->isEmpty())

                <x-empty-state
                    title="No water tariffs found"
                    description="Try changing your search criteria or create a new water tariff."
                />

            @else

                <div class="overflow-x-auto">

                    <table class="w-full text-left text-sm">

                        <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Tariff</th>
                                <th class="px-4 py-3">Classification</th>
                                <th class="px-4 py-3">Version</th>
                                <th class="px-4 py-3">Effective Period</th>
                                <th class="px-4 py-3">Tiers</th>
                                <th class="px-4 py-3">Status</th>

                                @if (auth()->user()->isAdmin())
                                    <th class="px-4 py-3 text-right">Actions</th>
                                @endif
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-slate-100">

                            @foreach ($waterRates as $waterRate)

                                <tr class="hover:bg-slate-50">

                                    <td class="min-w-48 px-4 py-4">
                                        <p class="font-semibold text-aquora-900">
                                            {{ $waterRate->name }}
                                        </p>

                                        <p class="mt-1 text-xs text-slate-500">
                                            {{ $waterRate->description ?: 'No description' }}
                                        </p>
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-4">
                                        <p class="font-medium text-slate-800">
                                            {{ $waterRate->classification->name ?? 'Unavailable' }}
                                        </p>

                                        <p class="text-xs text-slate-500">
                                            {{ $waterRate->classification->code ?? 'N/A' }}
                                        </p>
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-4">
                                        <span class="font-semibold text-slate-700">
                                            v{{ $waterRate->version }}
                                        </span>
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-4 text-slate-600">
                                        <p>
                                            {{ $waterRate->effective_from?->format('M d, Y') }}
                                        </p>

                                        <p class="mt-1 text-xs text-slate-500">
                                            Until:
                                            {{ $waterRate->effective_until?->format('M d, Y') ?? 'No end date' }}
                                        </p>
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-4">
                                        <span class="font-semibold text-slate-700">
                                            {{ $waterRate->tiers_count }}
                                        </span>

                                        <span class="text-xs text-slate-500">
                                            {{ $waterRate->tiers_count === 1 ? 'tier' : 'tiers' }}
                                        </span>
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-4">
                                        <x-status-badge
                                            :status="$waterRate->status"
                                        />
                                    </td>

                                    @if (auth()->user()->isAdmin())
                                        <td class="whitespace-nowrap px-4 py-4 text-right">

                                            <div class="flex justify-end gap-3">

                                                @if ($waterRate->isDraft())

                                                    <a
                                                        href="{{ route('water-rates.edit', $waterRate) }}"
                                                        class="text-xs font-semibold text-aquora-700 hover:underline"
                                                    >
                                                        Edit
                                                    </a>

                                                    <form
                                                        method="POST"
                                                        action="{{ route('water-rates.activate', $waterRate) }}"
                                                        onsubmit="return confirm('Are you sure you want to approve and activate or schedule this water tariff? Please verify its effective date and progressive rates before proceeding.')"
                                                    >
                                                        @csrf

                                                        <button
                                                            type="submit"
                                                            class="text-xs font-semibold text-green-700 hover:underline"
                                                        >
                                                            Activate
                                                        </button>
                                                    </form>

                                                    <form
                                                        method="POST"
                                                        action="{{ route('water-rates.destroy', $waterRate) }}"
                                                        onsubmit="return confirm('Are you sure you want to delete this tariff draft?')"
                                                    >
                                                        @csrf
                                                        @method('DELETE')

                                                        <button
                                                            type="submit"
                                                            class="text-xs font-semibold text-red-600 hover:underline"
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

                            @endforeach

                        </tbody>

                    </table>

                </div>

                <div class="mt-5">
                    {{ $waterRates->links() }}
                </div>

            @endif

        </x-card>

    </div>
</x-app-layout>
