<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800">
                Meter Replacement History
            </h2>

            @if(auth()->user()->isAdmin())
                <a href="{{ route('meter-replacements.create') }}"
                   class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 text-center">
                    + Register Replacement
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

                {{-- Search --}}
                <form method="GET"
                      action="{{ route('meter-replacements.index') }}"
                      class="mb-6">

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                        <div>
                            <label class="block text-sm font-medium mb-2">
                                Search
                            </label>

                            <input type="text"
                                   name="search"
                                   value="{{ request('search') }}"
                                   placeholder="Old meter, new meter, or reason"
                                   class="w-full rounded-lg border-gray-300">
                        </div>

                        <div>
                            <label class="block text-sm font-medium mb-2">
                                Replacement Date
                            </label>

                            <input type="date"
                                   name="replacement_date"
                                   value="{{ request('replacement_date') }}"
                                   class="w-full rounded-lg border-gray-300">
                        </div>

                    </div>

                    <div class="flex gap-3 mt-4">

                        <button type="submit"
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            Search
                        </button>

                        <a href="{{ route('meter-replacements.index') }}"
                           class="px-4 py-2 bg-gray-200 rounded-lg hover:bg-gray-300">
                            Reset
                        </a>

                    </div>
                </form>

                {{-- Replacement table --}}
                <div class="overflow-x-auto">

                    <table class="min-w-full divide-y divide-gray-200">

                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">
                                    Old Meter
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">
                                    New Meter
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">
                                    Replacement Date
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">
                                    Old Final Reading
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">
                                    New Initial Reading
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">
                                    Recorded By
                                </th>

                                <th class="px-4 py-3 text-right text-xs font-semibold text-gray-600 uppercase">
                                    Action
                                </th>
                            </tr>
                        </thead>

                        <tbody class="bg-white divide-y divide-gray-200">

                            @forelse($replacements as $replacement)

                                <tr class="hover:bg-gray-50">

                                    <td class="px-4 py-4 text-sm font-medium text-gray-900">
                                        {{ $replacement->old_meter_number }}
                                    </td>

                                    <td class="px-4 py-4 text-sm font-medium text-gray-900">
                                        {{ $replacement->new_meter_number }}
                                    </td>

                                    <td class="px-4 py-4 text-sm text-gray-700">
                                        {{ $replacement->replacement_date?->format('M d, Y') }}
                                    </td>

                                    <td class="px-4 py-4 text-sm text-gray-700">
                                        {{ number_format((float) $replacement->old_final_reading, 3) }} m³
                                    </td>

                                    <td class="px-4 py-4 text-sm text-gray-700">
                                        {{ number_format((float) $replacement->new_initial_reading, 3) }} m³
                                    </td>

                                    <td class="px-4 py-4 text-sm text-gray-700">
                                        {{ $replacement->recordedBy?->name ?? 'Unknown' }}
                                    </td>

                                    <td class="px-4 py-4 text-right text-sm">
                                        <a href="{{ route('meter-replacements.show', $replacement) }}"
                                           class="text-blue-600 hover:text-blue-800 font-medium">
                                            View Details
                                        </a>
                                    </td>

                                </tr>

                            @empty

                                <tr>
                                    <td colspan="7"
                                        class="px-4 py-10 text-center text-gray-500">
                                        No meter replacement records found.
                                    </td>
                                </tr>

                            @endforelse

                        </tbody>

                    </table>

                </div>

                {{-- Pagination --}}
                <div class="mt-6">
                    {{ $replacements->links() }}
                </div>

                <div class="mt-3 text-sm text-gray-500">
                    Showing {{ $replacements->firstItem() ?? 0 }}
                    to {{ $replacements->lastItem() ?? 0 }}
                    of {{ $replacements->total() }} replacement records.
                </div>

            </div>
        </div>
    </div>
</x-app-layout>
