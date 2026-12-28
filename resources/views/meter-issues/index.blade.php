<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800">
                Meter Issues
            </h2>

            @if(auth()->user()->isAdmin() || auth()->user()->isMeterReader())
                <a href="{{ route('meter-issues.create') }}"
               class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                + Report Issue
            </a>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

            @if(session('success'))
                <div class="mb-5 p-4 bg-green-100 text-green-800 rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            <div class="bg-white shadow-sm rounded-lg p-6">

                {{-- SEARCH AND FILTERS --}}
                <form method="GET"
                      action="{{ route('meter-issues.index') }}"
                      class="mb-6">

                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">

                        <div>
                            <label class="block text-sm font-medium mb-2">
                                Search
                            </label>

                            <input type="text"
                                   name="search"
                                   value="{{ request('search') }}"
                                   placeholder="Meter number or description"
                                   class="w-full rounded-lg border-gray-300">
                        </div>

                        <div>
                            <label class="block text-sm font-medium mb-2">
                                Status
                            </label>

                            <select name="status"
                                    class="w-full rounded-lg border-gray-300">

                                <option value="">All statuses</option>

                                @foreach($statuses as $status)
                                    <option value="{{ $status->value }}"
                                        @selected(request('status') === $status->value)>
                                        {{ $status->label() }}
                                    </option>
                                @endforeach

                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium mb-2">
                                Issue Type
                            </label>

                            <select name="issue_type"
                                    class="w-full rounded-lg border-gray-300">

                                <option value="">All issue types</option>

                                @foreach($issueTypes as $type)
                                    <option value="{{ $type }}"
                                        @selected(request('issue_type') === $type)>
                                        {{ ucwords(strtolower(str_replace('_', ' ', $type))) }}
                                    </option>
                                @endforeach

                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium mb-2">
                                Meter Number
                            </label>

                            <input type="text"
                                   name="meter_number"
                                   value="{{ request('meter_number') }}"
                                   placeholder="Enter meter number"
                                   class="w-full rounded-lg border-gray-300">
                        </div>

                    </div>

                    <div class="flex flex-wrap gap-3 mt-4">

                        <button type="submit"
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            Apply Filters
                        </button>

                        <a href="{{ route('meter-issues.index') }}"
                           class="px-4 py-2 bg-gray-200 rounded-lg hover:bg-gray-300">
                            Reset
                        </a>

                    </div>
                </form>

                {{-- METER ISSUES TABLE --}}
                <div class="overflow-x-auto">

                    <table class="min-w-full divide-y divide-gray-200">

                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">
                                    Meter Number
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">
                                    Issue Type
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">
                                    Description
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">
                                    Reported Date
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">
                                    Reported By
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">
                                    Status
                                </th>

                                <th class="px-4 py-3 text-right text-xs font-semibold text-gray-600 uppercase">
                                    Action
                                </th>
                            </tr>
                        </thead>

                        <tbody class="bg-white divide-y divide-gray-200">

                            @forelse($issues as $issue)

                                <tr class="hover:bg-gray-50">

                                    {{-- METER NUMBER --}}
                                    <td class="px-4 py-4 text-sm font-medium text-gray-900 whitespace-nowrap">
                                        {{ $issue->meter_number }}
                                    </td>

                                    {{-- ISSUE TYPE --}}
                                    <td class="px-4 py-4 text-sm text-gray-700">
                                        {{ ucwords(strtolower(str_replace('_', ' ', $issue->issue_type))) }}
                                    </td>

                                    {{-- DESCRIPTION --}}
                                    <td class="px-4 py-4 text-sm text-gray-700 max-w-xs">
                                        <p class="truncate"
                                           title="{{ $issue->description }}">
                                            {{ $issue->description }}
                                        </p>
                                    </td>

                                    {{-- REPORTED DATE --}}
                                    <td class="px-4 py-4 text-sm text-gray-700 whitespace-nowrap">
                                        {{ $issue->reported_at?->format('M d, Y') }}
                                    </td>

                                    {{-- REPORTED BY --}}
                                    <td class="px-4 py-4 text-sm text-gray-700">
                                        {{ $issue->reportedBy?->name ?? 'Unknown' }}
                                    </td>

                                    {{-- STATUS --}}
                                    <td class="px-4 py-4 text-sm whitespace-nowrap">

                                        @php
                                            $statusColor = match($issue->status) {
                                                \App\Enums\MeterIssueStatus::REPORTED => 'bg-blue-100 text-blue-800',
                                                \App\Enums\MeterIssueStatus::UNDER_INSPECTION => 'bg-yellow-100 text-yellow-800',
                                                \App\Enums\MeterIssueStatus::RESOLVED => 'bg-green-100 text-green-800',
                                                \App\Enums\MeterIssueStatus::CANCELLED => 'bg-gray-100 text-gray-800',
                                            };
                                        @endphp

                                        <span class="px-3 py-1 rounded-full text-xs font-semibold {{ $statusColor }}">
                                            {{ $issue->status->label() }}
                                        </span>

                                    </td>

                                    {{-- ACTION --}}
                                    <td class="px-4 py-4 text-right text-sm whitespace-nowrap">
                                        <a href="{{ route('meter-issues.show', $issue) }}"
                                           class="text-blue-600 hover:text-blue-800 font-medium">
                                            View Details
                                        </a>
                                    </td>

                                </tr>

                            @empty

                                <tr>
                                    <td colspan="7"
                                        class="px-4 py-10 text-center text-gray-500">

                                        No meter issues found.

                                    </td>
                                </tr>

                            @endforelse

                        </tbody>
                    </table>

                </div>

                {{-- PAGINATION --}}
                <div class="mt-6">
                    {{ $issues->links() }}
                </div>

                {{-- RECORD COUNT --}}
                <div class="mt-3 text-sm text-gray-500">
                    Showing {{ $issues->firstItem() ?? 0 }}
                    to {{ $issues->lastItem() ?? 0 }}
                    of {{ $issues->total() }} meter issues.
                </div>

            </div>
        </div>
    </div>
</x-app-layout>
