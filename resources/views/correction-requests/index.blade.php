<x-app-layout>

    <div class="mx-auto max-w-7xl space-y-4">

        <div>
            <h1 class="aq-page-title">
                Correction Requests
            </h1>
            <p class="mt-1 text-sm text-slate-500">
                Review and manage employee-submitted correction requests.
            </p>
        </div>

        {{-- Summary cards --}}
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-5">
            @foreach ([
                ['Total Requests', $totalRequests, 'All recorded requests'],
                ['Pending', $pendingRequests, 'Awaiting review'],
                ['Approved', $approvedRequests, 'Approved requests'],
                ['Rejected', $rejectedRequests, 'Rejected requests'],
                ['Executed', $executedRequests, 'Changes applied'],
            ] as [$label, $count, $description])
                <div class="aq-card p-3 first:col-span-2 sm:p-4 xl:first:col-span-1">
                    <p class="text-xs font-medium text-slate-500">{{ $label }}</p>
                    <p class="mt-1 text-xl font-bold text-aquora-900">
                        {{ number_format($count) }}
                    </p>
                    <p class="mt-1 text-[11px] text-slate-500">{{ $description }}</p>
                </div>
            @endforeach
        </div>

        {{-- Search and filters --}}
        <section class="aq-card overflow-hidden">
            <div class="border-b border-slate-200 px-4 py-3 sm:px-5">
                <h2 class="text-base font-semibold text-slate-900">Search and Filters</h2>
                <p class="mt-1 text-xs text-slate-500">
                    Find requests by number, employee, entity, status, or date.
                </p>
            </div>

            <x-compact-filters>
                <form method="GET"
                      action="{{ route('correction-requests.index') }}"
                      class="aq-filters aq-filters--correction-requests">

                    <div>
                        <label for="search" class="aq-label">
                            Search
                        </label>
                        <input id="search"
                               name="search"
                               type="search"
                               value="{{ request('search') }}"
                               placeholder="Request number, employee, entity..."
                               class="aq-input w-full">
                    </div>

                    <div>
                        <label for="status" class="aq-label">
                            Status
                        </label>
                        <select id="status" name="status" class="aq-input w-full">
                            <option value="">All statuses</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status->value }}"
                                    @selected(request('status') === $status->value)>
                                    {{ $status->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="correction_type" class="aq-label">
                            Correction Type
                        </label>
                        <select id="correction_type"
                                name="correction_type"
                                class="aq-input w-full">
                            <option value="">All types</option>
                            @foreach ($correctionTypes as $type)
                                <option value="{{ $type }}"
                                    @selected(request('correction_type') === $type)>
                                    {{ str_replace('_', ' ', $type) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="date_from" class="aq-label">
                            From
                        </label>
                        <input id="date_from"
                               name="date_from"
                               type="date"
                               value="{{ request('date_from') }}"
                               class="aq-input w-full">
                    </div>

                    <div>
                        <label for="date_to" class="aq-label">
                            To
                        </label>
                        <input id="date_to"
                               name="date_to"
                               type="date"
                               value="{{ request('date_to') }}"
                               class="aq-input w-full">
                    </div>

                    <div class="aq-filter-actions">
                        <button type="submit" class="aq-button-primary">
                            Apply Filters
                        </button>

                        <a href="{{ route('correction-requests.index') }}"
                           class="aq-button-secondary">
                            Reset
                        </a>
                    </div>
                </form>
            </x-compact-filters>
        </section>

        {{-- Request history --}}
        <section class="aq-card overflow-hidden">
            <div class="flex flex-col gap-1 border-b border-slate-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">
                        Request History
                    </h2>
                    <p class="mt-1 text-xs text-slate-500">
                        Showing {{ $requests->firstItem() ?? 0 }}–{{ $requests->lastItem() ?? 0 }}
                        of {{ number_format($requests->total()) }} requests
                    </p>
                </div>

                <span class="text-[11px] text-slate-500">
                    Newest requests first
                </span>
            </div>

            @if ($requests->isEmpty())
                <div class="px-5 py-12 text-center">
                    <p class="text-sm font-semibold text-slate-700">
                        No correction requests found
                    </p>
                    <p class="mt-1 text-xs text-slate-500">
                        Try changing your search or filter criteria.
                    </p>
                </div>
            @else
                <x-record-cards>
                    <div class="w-full overflow-x-auto">
                        <table role="table" class="aq-list w-full min-w-[950px] divide-y divide-slate-200">
                            <thead role="rowgroup" class="bg-slate-50">
                                <tr role="row" class="text-left text-[11px] font-semibold uppercase tracking-wide text-slate-600">
                                    <th role="columnheader" scope="col" class="whitespace-nowrap px-4 py-3">Date</th>
                                    <th role="columnheader" scope="col" class="whitespace-nowrap px-4 py-3">Request Number</th>
                                    <th role="columnheader" scope="col" class="whitespace-nowrap px-4 py-3">Requested By</th>
                                    <th role="columnheader" scope="col" class="whitespace-nowrap px-4 py-3">Correction Type</th>
                                    <th role="columnheader" scope="col" class="whitespace-nowrap px-4 py-3">Affected Record</th>
                                    <th role="columnheader" scope="col" class="whitespace-nowrap px-4 py-3">Status</th>
                                    <th role="columnheader" scope="col" class="whitespace-nowrap px-4 py-3 text-right">Details</th>
                                </tr>
                            </thead>

                            <tbody role="rowgroup" class="divide-y divide-slate-200 bg-white">
                                @foreach ($requests as $correction)
                                    <tr role="row" class="align-middle hover:bg-slate-50/70">
                                        <td role="cell" class="whitespace-nowrap px-4 py-3 text-xs text-slate-600"><span class="aq-field-label" aria-hidden="true">Date</span>
                                            {{ $correction->created_at?->timezone('Asia/Manila')->format('M d, Y') }}
                                            <span class="mt-0.5 block text-[11px] text-slate-400">
                                                {{ $correction->created_at?->timezone('Asia/Manila')->format('h:i A') }}
                                            </span>
                                        </td>

                                        <td role="cell" class="whitespace-nowrap px-4 py-3 text-xs font-semibold text-slate-800"><span class="aq-field-label" aria-hidden="true">Request Number</span>
                                            {{ $correction->number }}
                                        </td>

                                        <td role="cell" class="whitespace-nowrap px-4 py-3"><span class="aq-field-label" aria-hidden="true">Requested By</span>
                                            <p class="text-xs font-semibold text-slate-800">
                                                {{ $correction->requester?->full_name ?? 'Unknown employee' }}
                                            </p>
                                            <p class="mt-0.5 text-[11px] text-slate-500">
                                                {{ $correction->requester?->employee_number ?? '—' }}
                                            </p>
                                        </td>

                                        <td role="cell" class="px-4 py-3 text-xs text-slate-600"><span class="aq-field-label" aria-hidden="true">Correction Type</span>
                                            {{ str_replace('_', ' ', $correction->correction_type) }}
                                        </td>

                                        <td role="cell" class="px-4 py-3 text-xs text-slate-600"><span class="aq-field-label" aria-hidden="true">Affected Record</span>
                                            <span class="font-medium text-slate-700">
                                                {{ $correction->entity_type }}
                                            </span>
                                            <span class="mt-0.5 block text-[11px] text-slate-400">
                                                {{ $correction->entity_key }}
                                            </span>
                                        </td>

                                        <td role="cell" class="whitespace-nowrap px-4 py-3"><span class="aq-field-label" aria-hidden="true">Status</span>
                                            <x-status-badge :status="$correction->status" :label="$correction->status->label()" />
                                        </td>

                                        <td role="cell" class="aq-record-action whitespace-nowrap px-4 py-3 text-right">
                                            <a href="{{ route('correction-requests.show', $correction) }}"
                                               class="text-xs font-semibold text-aquora-800 hover:text-aquora-900 hover:underline">
                                                View details
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-record-cards>

                <div class="border-t border-slate-200 px-4 py-3 sm:px-5">
                    {{ $requests->links() }}
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
