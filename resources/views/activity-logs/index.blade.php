<x-app-layout>
    <div class="mx-auto max-w-7xl space-y-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-xl font-bold tracking-tight text-slate-900">Audit Logs</h1>
                <p class="mt-1 text-xs text-slate-500">
                    Review recorded system activities and changes. Audit records are read-only.
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div class="aq-card p-4">
                <p class="text-xs font-medium text-slate-500">Total Activities</p>
                <p class="mt-1 text-xl font-bold text-aquora-900">{{ number_format($totalActivities) }}</p>
                <p class="mt-1 text-[11px] text-slate-500">All recorded audit events</p>
            </div>

            <div class="aq-card p-4">
                <p class="text-xs font-medium text-slate-500">Today's Activities</p>
                <p class="mt-1 text-xl font-bold text-aquora-900">{{ number_format($todayActivities) }}</p>
                <p class="mt-1 text-[11px] text-slate-500">Recorded today (Asia/Manila)</p>
            </div>
        </div>

        <section class="aq-card overflow-hidden">
            <div class="border-b border-slate-100 px-4 py-3 sm:px-5">
                <h2 class="text-sm font-bold text-slate-800">Search and Filters</h2>
                <p class="mt-1 text-xs text-slate-500">
                    Narrow the activity history by employee, action, entity, role, or date.
                </p>
            </div>

            <form method="GET" action="{{ route('activity-logs.index') }}"
                  class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">

                <div class="xl:col-span-2">
                    <label for="search" class="aq-label mb-1.5 block text-xs">Search</label>
                    <input id="search" name="search" type="search"
                           value="{{ request('search') }}"
                           placeholder="Employee, description, record..."
                           class="aq-input w-full text-xs">
                </div>

                <div>
                    <label for="actor_role" class="aq-label mb-1.5 block text-xs">Actor Role</label>
                    <select id="actor_role" name="actor_role" class="aq-input w-full text-xs">
                        <option value="">All roles</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->value }}" @selected(request('actor_role') === $role->value)>
                                {{ $role->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="action" class="aq-label mb-1.5 block text-xs">Action</label>
                    <select id="action" name="action" class="aq-input w-full text-xs">
                        <option value="">All actions</option>
                        @foreach ($actions as $action)
                            <option value="{{ $action }}" @selected(request('action') === $action)>{{ $action }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="entity_type" class="aq-label mb-1.5 block text-xs">Entity Type</label>
                    <select id="entity_type" name="entity_type" class="aq-input w-full text-xs">
                        <option value="">All entities</option>
                        @foreach ($entityTypes as $entityType)
                            <option value="{{ $entityType }}" @selected(request('entity_type') === $entityType)>{{ $entityType }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="date_from" class="aq-label mb-1.5 block text-xs">From</label>
                    <input id="date_from" name="date_from" type="date"
                           value="{{ request('date_from') }}"
                           class="aq-input w-full text-xs">
                </div>

                <div>
                    <label for="date_to" class="aq-label mb-1.5 block text-xs">To</label>
                    <input id="date_to" name="date_to" type="date"
                           value="{{ request('date_to') }}"
                           class="aq-input w-full text-xs">
                </div>

                <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-3 xl:col-span-6">
                    <button type="submit" class="aq-button-primary text-xs">Apply Filters</button>
                    <a href="{{ route('activity-logs.index') }}" class="aq-button-secondary text-xs">Reset</a>
                </div>
            </form>
        </section>

        <section class="aq-card overflow-hidden">
            <div class="flex flex-col gap-1 border-b border-slate-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div>
                    <h2 class="text-sm font-bold text-slate-800">Activity History</h2>
                    <p class="mt-1 text-xs text-slate-500">
                        Showing {{ $activities->firstItem() ?? 0 }}–{{ $activities->lastItem() ?? 0 }}
                        of {{ number_format($activities->total()) }} records
                    </p>
                </div>
                <span class="text-[11px] text-slate-500">Newest activities first</span>
            </div>

            @if ($activities->isEmpty())
                <div class="px-5 py-12 text-center">
                    <p class="text-sm font-semibold text-slate-700">No activity records found</p>
                    <p class="mt-1 text-xs text-slate-500">
                        Try changing your search or filter criteria.
                    </p>
                </div>
            @else
                <div class="w-full overflow-x-auto">
                    <table class="w-full min-w-[1050px] table-fixed border-collapse">
                        <colgroup>
                            <col style="width: 12%">
                            <col style="width: 17%">
                            <col style="width: 18%">
                            <col style="width: 13%">
                            <col style="width: 30%">
                            <col style="width: 10%">
                        </colgroup>

                        <thead class="bg-slate-50">
                            <tr class="border-b border-slate-200 text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                <th class="px-4 py-3">Date &amp; Time</th>
                                <th class="px-4 py-3">Employee</th>
                                <th class="px-4 py-3">Action</th>
                                <th class="px-4 py-3">Affected Record</th>
                                <th class="px-4 py-3">Description</th>
                                <th class="px-4 py-3 text-right">Details</th>
                            </tr>
                        </thead>

                        <tbody class="bg-white">
                            @foreach ($activities as $activity)
                                <tr class="border-b border-slate-200 align-top transition-colors hover:bg-slate-50/70 last:border-b-0">
                                    <td class="px-4 py-3 text-xs text-slate-600">
                                        <span class="block whitespace-nowrap">
                                            {{ $activity->created_at?->timezone('Asia/Manila')->format('M d, Y') }}
                                        </span>
                                        <span class="mt-0.5 block whitespace-nowrap text-[11px] text-slate-400">
                                            {{ $activity->created_at?->timezone('Asia/Manila')->format('h:i:s A') }}
                                        </span>
                                    </td>

                                    <td class="px-4 py-3">
                                        <p class="text-xs font-semibold text-slate-800">
                                            {{ $activity->user?->full_name ?? 'System / Deleted User' }}
                                        </p>
                                        <p class="mt-0.5 text-[11px] text-slate-500">
                                            {{ $activity->user?->employee_number ?? '—' }}
                                            · {{ $activity->actor_role ?? 'Unknown role' }}
                                        </p>
                                    </td>

                                    <td class="px-4 py-3">
                                        <span class="inline-flex max-w-full rounded-md bg-aquora-50 px-2 py-1 text-[11px] font-semibold text-aquora-800 break-words">
                                            {{ $activity->action }}
                                        </span>
                                    </td>

                                    <td class="px-4 py-3 text-xs text-slate-600">
                                        <span class="block font-medium text-slate-700">
                                            {{ $activity->entity_type }}
                                        </span>
                                        <span class="mt-0.5 block text-[11px] text-slate-400">
                                            {{ $activity->entity_key ?? 'No record key' }}
                                        </span>
                                    </td>

                                    <td class="px-4 py-3 text-xs leading-5 text-slate-600 break-words">
                                        {{ $activity->description }}
                                    </td>

                                    <td class="px-4 py-3 text-right">
                                        <a href="{{ route('activity-logs.show', $activity) }}"
                                           class="whitespace-nowrap text-xs font-semibold text-aquora-800 hover:text-aquora-900 hover:underline">
                                            View details
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-slate-200 px-4 py-3 sm:px-5">
                    {{ $activities->links() }}
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
