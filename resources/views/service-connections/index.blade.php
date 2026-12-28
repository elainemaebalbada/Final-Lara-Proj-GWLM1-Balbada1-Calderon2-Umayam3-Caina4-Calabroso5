<x-app-layout>

    @push('styles')
        <style>
            @container (min-width: 540px) {
                .aq-filters.aq-filters--service-connections .aq-filter-actions {
                    grid-column: span 2;
                }
            }

            @container (min-width: 720px) {
                .aq-filters.aq-filters--service-connections {
                    grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) auto;
                }

                .aq-filters.aq-filters--service-connections .aq-filter-actions {
                    grid-column: auto;
                }
            }

            .aq-service-connections-table th,
            .aq-service-connections-table td {
                border-right: 1px solid #e2e8f0;
            }

            .aq-service-connections-table th:last-child,
            .aq-service-connections-table td:last-child {
                border-right: 0;
            }

            .aq-service-connections-table tbody tr {
                border-bottom: 1px solid #e2e8f0;
            }

            .aq-service-connections-table tbody tr:last-child {
                border-bottom: 0;
            }
        </style>
    @endpush

    <div class="space-y-4">

        <x-page-heading
            title="Service Connections"
            description="Manage registered water service connections and their information."
        />

        <section class="aq-card overflow-hidden">

            {{-- Records header --}}
            <div class="flex flex-col gap-2 border-b border-slate-200 bg-[#cce5e0]
                        px-4 py-3 sm:flex-row sm:items-center
                        sm:justify-between sm:px-5">

                <div>
                    <h2 class="text-sm font-semibold text-slate-900">
                        Service Connection Records
                    </h2>

                    <p class="mt-0.5 text-xs text-slate-600">
                        {{ number_format($serviceConnections->total()) }}
                        registered service connections
                    </p>
                </div>

                @if (auth()->user()->isAdmin())
                    <a
                        href="{{ route('service-connections.create') }}"
                        class="aq-button-primary !min-h-[36px]
                               !px-3 !py-2 !text-xs whitespace-nowrap"
                    >
                        + Register Service Connection
                    </a>
                @endif

            </div>

            {{-- Search and filters --}}
            <x-compact-filters>

                <form
                    method="GET"
                    action="{{ route('service-connections.index') }}"
                    class="aq-filters aq-filters--service-connections"
                >

                    <div>
                        <label for="search" class="aq-label">
                            Search
                        </label>

                        <input
                            id="search"
                            type="text"
                            name="search"
                            value="{{ $search }}"
                            placeholder="Connection number, address or barangay..."
                            class="aq-input"
                        >
                    </div>

                    <div>
                        <label for="status" class="aq-label">
                            Connection Status
                        </label>

                        <select
                            name="status"
                            id="status"
                            class="aq-input"
                        >
                            <option value="">All statuses</option>

                            @foreach (\App\Enums\ConnectionStatus::cases() as $connectionStatus)
                                <option
                                    value="{{ $connectionStatus->value }}"
                                    @selected($status === $connectionStatus->value)
                                >
                                    {{ $connectionStatus->label() }}
                                </option>
                            @endforeach

                        </select>
                    </div>

                    <div class="aq-filter-actions">

                        <button type="submit" class="aq-button-primary">
                            Search
                        </button>

                        <a
                            href="{{ route('service-connections.index') }}"
                            class="aq-button-secondary"
                        >
                            Reset
                        </a>

                    </div>

                </form>

            </x-compact-filters>

            {{-- Service connection records --}}
            <div class="overflow-x-auto">

                <table class="aq-table aq-service-connections-table
                              w-full border-collapse text-left text-sm">

                    @php
                        $columns = [
                            ['label' => 'Connection Number', 'sort' => 'connection_number'],
                            ['label' => 'Service Address', 'sort' => null],
                            ['label' => 'Barangay', 'sort' => 'barangay'],
                            ['label' => 'Connection Date', 'sort' => 'connection_date'],
                            ['label' => 'Status', 'sort' => 'status'],
                            ['label' => 'Ownership Version', 'sort' => null],
                            ['label' => 'Action', 'sort' => null],
                        ];
                    @endphp

                    <thead class="border-y border-slate-200
                                  bg-slate-50 text-xs uppercase text-slate-600">

                        <tr>

                            @foreach ($columns as $column)

                                <th
                                    scope="col"
                                    class="px-4 py-3 whitespace-nowrap"
                                    @if ($column['sort'] && $sort === $column['sort'])
                                        aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}"
                                    @endif
                                >

                                    @if ($column['sort'])

                                        <a
                                            href="{{ route('service-connections.index', array_merge(request()->query(), [
                                                'sort' => $column['sort'],
                                                'direction' => $sort === $column['sort'] && $direction === 'asc'
                                                    ? 'desc'
                                                    : 'asc',
                                            ])) }}"
                                            class="inline-flex items-center gap-1 hover:text-aquora-700"
                                        >
                                            {{ $column['label'] }}

                                            @if ($sort === $column['sort'])
                                                <span aria-hidden="true">
                                                    @if ($direction === 'asc')
                                                        &#8593;
                                                    @else
                                                        &#8595;
                                                    @endif
                                                </span>
                                            @endif

                                        </a>

                                    @else

                                        {{ $column['label'] }}

                                    @endif

                                </th>

                            @endforeach

                        </tr>

                    </thead>

                    <tbody class="bg-white">

                        @forelse ($serviceConnections as $serviceConnection)

                            <tr class="hover:bg-slate-50">

                                <td class="px-4 py-3 font-semibold
                                           text-slate-800 whitespace-nowrap">
                                    {{ $serviceConnection->connection_number }}
                                </td>

                                <td class="px-4 py-3 text-slate-700">
                                    {{ $serviceConnection->service_address }}
                                </td>

                                <td class="px-4 py-3 text-slate-700 whitespace-nowrap">
                                    {{ $serviceConnection->barangay }}
                                </td>

                                <td class="px-4 py-3 text-slate-700 whitespace-nowrap">
                                    {{ $serviceConnection->connection_date?->format('M d, Y') ?? 'N/A' }}
                                </td>

                                <td class="px-4 py-3 whitespace-nowrap">
                                    <x-status-badge
                                        :status="$serviceConnection->status->value"
                                    />
                                </td>

                                <td class="px-4 py-3 text-slate-700">
                                    {{ $serviceConnection->current_ownership_version }}
                                </td>

                                <td class="px-4 py-3 text-right whitespace-nowrap">

                                    <a
                                        href="{{ route('service-connections.show', $serviceConnection) }}"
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
                                        No service connections found.
                                    </p>

                                    @if (filled($search) || filled($status))

                                        <p class="mt-1 text-xs text-slate-500">
                                            Try changing your search or filter.
                                        </p>

                                        <a
                                            href="{{ route('service-connections.index') }}"
                                            class="mt-2 inline-block text-xs
                                                   font-semibold text-aquora-700
                                                   hover:text-aquora-900"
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
            @if ($serviceConnections->hasPages())

                <div class="border-t border-slate-200 px-4 py-3">
                    {{ $serviceConnections->appends(request()->query())->links() }}
                </div>

            @endif

        </section>

    </div>

</x-app-layout>
