<x-app-layout>
    <div class="space-y-6">

        <x-page-heading
            title="Classification Management"
            description="Manage the classifications used for AQUORA water service connections."
        >
            <x-slot name="actions">
                @if (auth()->user()->isAdmin())
                    <a href="{{ route('classifications.create') }}"
                       class="aq-button-primary">
                        + Add Classification
                    </a>
                @endif
            </x-slot>
        </x-page-heading>

        <x-flash-message />

        {{-- Classification statistics --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">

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
        <x-card
            title="Classification Records"
            description="Search, filter, sort, and manage registered classifications."
        >

            <form method="GET"
                  action="{{ route('classifications.index') }}"
                  class="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">

                {{-- Search --}}
                <input
                    type="search"
                    name="search"
                    value="{{ request('search') }}"
                    placeholder="Search code or classification name..."
                    class="w-full rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                >

                {{-- Status filter --}}
                <select
                    name="status"
                    class="rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                >
                    <option value="">All Statuses</option>

                    <option value="ACTIVE"
                        @selected(request('status') === 'ACTIVE')>
                        Active
                    </option>

                    <option value="INACTIVE"
                        @selected(request('status') === 'INACTIVE')>
                        Inactive
                    </option>
                </select>

                {{-- Sorting column --}}
                <select
                    name="sort_by"
                    class="rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                >
                    <option value="name"
                        @selected($sortBy === 'name')>
                        Sort by Name
                    </option>

                    <option value="code"
                        @selected($sortBy === 'code')>
                        Sort by Code
                    </option>

                    <option value="status"
                        @selected($sortBy === 'status')>
                        Sort by Status
                    </option>

                    <option value="created_at"
                        @selected($sortBy === 'created_at')>
                        Sort by Date Created
                    </option>
                </select>

                {{-- Sorting direction --}}
                <select
                    name="sort_direction"
                    class="rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                >
                    <option value="asc"
                        @selected($sortDirection === 'asc')>
                        Ascending
                    </option>

                    <option value="desc"
                        @selected($sortDirection === 'desc')>
                        Descending
                    </option>
                </select>

                <div class="flex gap-2 sm:col-span-2 lg:col-span-4">

                    <button type="submit"
                            class="aq-button-primary">
                        Apply Filters
                    </button>

                    <a href="{{ route('classifications.index') }}"
                       class="aq-button-secondary text-center">
                        Reset
                    </a>

                </div>

            </form>

            {{-- Current sorting information --}}
            <div class="mb-4 text-xs text-slate-500">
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

            @if ($classifications->isEmpty())

                <x-empty-state
                    title="No classifications found"
                    description="Try changing your search criteria or add a new classification."
                />

            @else

                <div class="overflow-x-auto">

                    <table class="w-full text-left text-sm">

                        <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">

                            <tr>
                                <th class="px-4 py-3">Code</th>
                                <th class="px-4 py-3">Classification</th>
                                <th class="px-4 py-3">Description</th>
                                <th class="px-4 py-3">Status</th>

                                @if (auth()->user()->isAdmin())
                                    <th class="px-4 py-3 text-right">
                                        Actions
                                    </th>
                                @endif
                            </tr>

                        </thead>

                        <tbody class="divide-y divide-slate-100">

                            @foreach ($classifications as $classification)

                                <tr class="hover:bg-slate-50">

                                    <td class="whitespace-nowrap px-4 py-4 font-semibold text-aquora-900">
                                        {{ $classification->code }}
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-4 font-medium text-slate-800">
                                        {{ $classification->name }}
                                    </td>

                                    <td class="min-w-48 px-4 py-4 text-slate-500">
                                        {{ $classification->description ?: 'No description' }}
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-4">
                                        <x-status-badge
                                            :status="$classification->status"
                                        />
                                    </td>

                                    @if (auth()->user()->isAdmin())

                                        <td class="whitespace-nowrap px-4 py-4 text-right">

                                            <div class="flex justify-end gap-2">

                                                <a
                                                    href="{{ route('classifications.edit', $classification) }}"
                                                    class="text-xs font-semibold text-aquora-700 hover:underline"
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
                                                        class="text-xs font-semibold {{ $classification->isActive() ? 'text-red-600' : 'text-emerald-700' }} hover:underline"
                                                        onclick="return confirm('Are you sure you want to {{ $classification->isActive() ? 'deactivate' : 'activate' }} this classification?')"
                                                    >
                                                        {{ $classification->isActive() ? 'Deactivate' : 'Activate' }}
                                                    </button>

                                                </form>

                                            </div>

                                        </td>

                                    @endif

                                </tr>

                            @endforeach

                        </tbody>

                    </table>

                </div>

                {{-- Pagination preserves search, filters, and sorting --}}
                <div class="mt-5">
                    {{ $classifications->links() }}
                </div>

            @endif

        </x-card>

    </div>
</x-app-layout>
