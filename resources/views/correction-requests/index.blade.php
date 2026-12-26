<x-app-layout>
    @php
        $statusStyles = [
            'PENDING' => 'bg-amber-50 text-amber-800 border-amber-200',
            'APPROVED' => 'bg-blue-50 text-blue-800 border-blue-200',
            'REJECTED' => 'bg-red-50 text-red-800 border-red-200',
            'EXECUTED' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
        ];
    @endphp

    <div class="mx-auto max-w-7xl space-y-4">

        <div>
            <h1 class="text-xl font-bold tracking-tight text-slate-900">
                Correction Requests
            </h1>
            <p class="mt-1 text-xs text-slate-500">
                Review and manage employee-submitted correction requests.
            </p>
        </div>

        {{-- Summary cards --}}
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                ['Total Requests', $totalRequests, 'All recorded requests'],
                ['Pending', $pendingRequests, 'Awaiting review'],
                ['Approved', $approvedRequests, 'Approved requests'],
                ['Rejected', $rejectedRequests, 'Rejected requests'],
            ] as [$label, $count, $description])
                <div class="aq-card p-4">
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
                <h2 class="text-sm font-bold text-slate-800">Search and Filters</h2>
                <p class="mt-1 text-xs text-slate-500">
                    Find requests by number, employee, entity, status, or date.
                </p>
            </div>

            <form method="GET"
                  action="{{ route('correction-requests.index') }}"
                  class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:grid-cols-3">

                <div>
                    <label for="search" class="aq-label mb-1.5 block text-xs">
                        Search
                    </label>
                    <input id="search"
                           name="search"
                           type="search"
                           value="{{ request('search') }}"
                           placeholder="Request number, employee, entity..."
                           class="aq-input w-full text-xs">
                </div>

                <div>
                    <label for="status" class="aq-label mb-1.5 block text-xs">
                        Status
                    </label>
                    <select id="status" name="status" class="aq-input w-full text-xs">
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
                    <label for="correction_type" class="aq-label mb-1.5 block text-xs">
                        Correction Type
                    </label>
                    <select id="correction_type"
                            name="correction_type"
                            class="aq-input w-full text-xs">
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
                    <label for="date_from" class="aq-label mb-1.5 block text-xs">
                        From
                    </label>
                    <input id="date_from"
                           name="date_from"
                           type="date"
                           value="{{ request('date_from') }}"
                           class="aq-input w-full text-xs">
                </div>

                <div>
                    <label for="date_to" class="aq-label mb-1.5 block text-xs">
                        To
                    </label>
                    <input id="date_to"
                           name="date_to"
                           type="date"
                           value="{{ request('date_to') }}"
                           class="aq-input w-full text-xs">
                </div>

                <div class="flex items-end gap-2">
                    <button type="submit" class="aq-button-primary text-xs">
                        Apply Filters
                    </button>

                    <a href="{{ route('correction-requests.index') }}"
                       class="aq-button-secondary text-xs">
                        Reset
                    </a>
                </div>
            </form>
        </section>

        {{-- Request history --}}
        <section class="aq-card overflow-hidden">
            <div class="flex flex-col gap-1 border-b border-slate-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div>
                    <h2 class="text-sm font-bold text-slate-800">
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
                <div class="w-full overflow-x-auto">
                    <table class="w-full min-w-[950px] divide-y divide-slate-200">
                        <thead class="bg-slate-50">
                            <tr class="text-left text-[11px] font-semibold uppercase tracking-wide text-slate-600">
                                <th class="whitespace-nowrap px-4 py-3">Date</th>
                                <th class="whitespace-nowrap px-4 py-3">Request Number</th>
                                <th class="whitespace-nowrap px-4 py-3">Requested By</th>
                                <th class="whitespace-nowrap px-4 py-3">Correction Type</th>
                                <th class="whitespace-nowrap px-4 py-3">Affected Record</th>
                                <th class="whitespace-nowrap px-4 py-3">Status</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Details</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($requests as $correction)
                                <tr class="align-middle hover:bg-slate-50/70">
                                    <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                        {{ $correction->created_at?->timezone('Asia/Manila')->format('M d, Y') }}
                                        <span class="mt-0.5 block text-[11px] text-slate-400">
                                            {{ $correction->created_at?->timezone('Asia/Manila')->format('h:i A') }}
                                        </span>
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-3 text-xs font-semibold text-slate-800">
                                        {{ $correction->number }}
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-3">
                                        <p class="text-xs font-semibold text-slate-800">
                                            {{ $correction->requester?->full_name ?? 'Unknown employee' }}
                                        </p>
                                        <p class="mt-0.5 text-[11px] text-slate-500">
                                            {{ $correction->requester?->employee_number ?? '—' }}
                                        </p>
                                    </td>

                                    <td class="px-4 py-3 text-xs text-slate-600">
                                        {{ str_replace('_', ' ', $correction->correction_type) }}
                                    </td>

                                    <td class="px-4 py-3 text-xs text-slate-600">
                                        <span class="font-medium text-slate-700">
                                            {{ $correction->entity_type }}
                                        </span>
                                        <span class="mt-0.5 block text-[11px] text-slate-400">
                                            {{ $correction->entity_key }}
                                        </span>
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-3">
                                        <span class="inline-flex items-center rounded-md border px-2 py-1 text-[11px] font-semibold {{ $statusStyles[$correction->status->value] ?? 'border-slate-200 bg-slate-50 text-slate-700' }}">
                                            {{ $correction->status->label() }}
                                        </span>
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-3 text-right">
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

                <div class="border-t border-slate-200 px-4 py-3 sm:px-5">
                    {{ $requests->links() }}
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
