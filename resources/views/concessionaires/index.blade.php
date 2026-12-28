<x-app-layout>
    @push('styles')
        <style>
            @container (min-width: 540px) {
                .aq-filters.aq-filters--concessionaires .aq-filter-actions {
                    grid-column: span 2;
                }
            }

            @container (min-width: 720px) {
                .aq-filters.aq-filters--concessionaires {
                    grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) auto;
                }

                .aq-filters.aq-filters--concessionaires .aq-filter-actions {
                    grid-column: auto;
                }
            }
        </style>
    @endpush

    <div class="space-y-4">

        <x-page-heading
            title="Concessionaires"
            description="Manage registered water service customers and their meter information."
        />

        <section class="aq-card overflow-hidden">

            {{-- Records header and registration action --}}
            <div class="flex flex-col gap-2 border-b border-slate-200
                        px-4 py-3 sm:flex-row sm:items-center
                        sm:justify-between sm:px-5">

                <div>
                    <h2 class="text-base font-semibold text-slate-900">
                        Concessionaire Records
                    </h2>

                    <p class="mt-1 text-xs text-slate-500">
                        @if ($concessionaires->total() > 0)
                            Showing {{ $concessionaires->firstItem() ?? 0 }}
                            –{{ $concessionaires->lastItem() ?? 0 }}
                            of {{ number_format($concessionaires->total()) }} records
                        @else
                            No registered concessionaires to display.
                        @endif
                    </p>
                </div>

                @if (auth()->user()->isAdmin())
                    <a
                        href="{{ route('concessionaires.create') }}"
                        class="aq-button-primary !min-h-[36px] !px-3
                               !py-2 !text-xs whitespace-nowrap"
                    >
                        + Register Concessionaire
                    </a>
                @endif

            </div>

            {{-- Compact search and filters --}}
            <x-compact-filters>

                <form
                    method="GET"
                    action="{{ route('concessionaires.index') }}"
                    class="aq-filters aq-filters--concessionaires"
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
                            placeholder="Meter number, customer or connection..."
                            class="aq-input w-full"
                        >
                    </div>

                    <div>
                        <label for="status" class="aq-label">
                            Meter Status
                        </label>

                        <select
                            id="status"
                            name="status"
                            class="aq-input w-full"
                        >
                            <option value="">All statuses</option>

                            @foreach (\App\Enums\MeterStatus::cases() as $meterStatus)
                                <option
                                    value="{{ $meterStatus->value }}"
                                    @selected($status === $meterStatus->value)
                                >
                                    {{ $meterStatus->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="aq-filter-actions">

                        <button
                            type="submit"
                            class="aq-button-primary"
                        >
                            Search
                        </button>

                        <a
                            href="{{ route('concessionaires.index') }}"
                            class="aq-button-secondary"
                        >
                            Reset
                        </a>

                    </div>

                </form>

            </x-compact-filters>

            {{-- Concessionaire records --}}
            <div class="overflow-x-auto">

                @php
                    $columns = [
                        ['label' => 'Meter Number', 'sort' => 'meter_number'],
                        ['label' => 'Concessionaire', 'sort' => 'last_name'],
                        ['label' => 'Service Connection', 'sort' => null],
                        ['label' => 'Classification', 'sort' => null],
                        ['label' => 'Installation Date', 'sort' => 'installation_date'],
                        ['label' => 'Status', 'sort' => 'status'],
                    ];
                @endphp

                <table class="aq-table w-full text-left text-sm">

                    <thead class="border-y border-slate-200 bg-slate-50
                                  text-xs uppercase text-slate-600">

                        <tr>
                            @foreach ($columns as $column)

                                <th
                                    scope="col"
                                    class="whitespace-nowrap px-4 py-3"
                                    @if ($column['sort'] && $sort === $column['sort'])
                                        aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}"
                                    @endif
                                >

                                    @if ($column['sort'])
                                        <a
                                            href="{{ route('concessionaires.index', array_merge(request()->query(), [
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

                            <th
                                scope="col"
                                class="whitespace-nowrap px-4 py-3 text-right"
                            >
                                Action
                            </th>
                        </tr>

                    </thead>

                    <tbody class="divide-y divide-slate-100">

                        @forelse ($concessionaires as $concessionaire)

                            <tr class="hover:bg-slate-50">

                                <td class="whitespace-nowrap px-4 py-3 font-semibold">
                                    {{ $concessionaire->meter_number }}
                                </td>

                                <td class="px-4 py-3">
                                    <p class="font-medium text-slate-900">
                                        {{ $concessionaire->first_name }}
                                        {{ $concessionaire->middle_name }}
                                        {{ $concessionaire->last_name }}
                                    </p>

                                    @if ($concessionaire->establishment_name)
                                        <p class="mt-0.5 text-xs text-slate-500">
                                            {{ $concessionaire->establishment_name }}
                                        </p>
                                    @endif
                                </td>

                                <td class="px-4 py-3">
                                    {{ $concessionaire->serviceConnection?->connection_number ?? 'N/A' }}
                                </td>

                                <td class="px-4 py-3">
                                    {{ $concessionaire->classification?->name ?? 'N/A' }}
                                </td>

                                <td class="whitespace-nowrap px-4 py-3">
                                    {{ $concessionaire->installation_date?->format('M d, Y') ?? 'N/A' }}
                                </td>

                                <td class="px-4 py-3">
                                    <x-status-badge
                                        :status="$concessionaire->status->value"
                                    />
                                </td>

                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <a
                                        href="{{ route('concessionaires.show', $concessionaire->meter_number) }}"
                                        class="text-xs font-semibold text-aquora-700
                                               hover:text-aquora-900 hover:underline"
                                    >
                                        View Details
                                    </a>
                                </td>

                            </tr>

                        @empty

                            <tr>
                                <td colspan="7" class="px-4 py-7 text-center">

                                    <p class="text-xs font-semibold text-slate-700">
                                        No concessionaires found.
                                    </p>

                                    @if (filled($search) || filled($status))

                                        <p class="mt-1 text-xs text-slate-500">
                                            Try changing your search or filter.
                                        </p>

                                        <a
                                            href="{{ route('concessionaires.index') }}"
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

            {{-- Pagination only when needed --}}
            @if ($concessionaires->hasPages())

                <div class="border-t border-slate-200 px-4 py-3">
                    {{ $concessionaires->appends(request()->query())->links() }}
                </div>

            @endif

        </section>

    </div>
</x-app-layout>
