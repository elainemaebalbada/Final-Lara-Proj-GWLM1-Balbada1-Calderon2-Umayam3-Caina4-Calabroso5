<x-app-layout>
    <div class="space-y-6">

        <x-page-heading
            title="Classification History"
            description="Review historical classification assignments and changes for registered water meters."
        >
            <x-slot name="actions">
                <a
                    href="{{ route('classifications.index') }}"
                    class="aq-button-secondary"
                >
                    Back to Classifications
                </a>
            </x-slot>
        </x-page-heading>

        <x-flash-message />

        {{-- History statistics --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

            <x-stat-card
                label="Total History Records"
                :value="$statistics['total']"
                description="Recorded classification assignments"
            />

            <x-stat-card
                label="Meters Tracked"
                :value="$statistics['meters']"
                description="Unique meters with history records"
            />

        </div>

        {{-- Search and filters --}}
        <x-card
            title="Search Classification History"
            description="Filter historical records by meter, classification, and effective period."
        >

            <form
                method="GET"
                action="{{ route('classifications.history') }}"
                class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-5"
            >

                <div>
                    <label
                        for="meter_number"
                        class="mb-1 block text-sm font-medium text-slate-700"
                    >
                        Meter Number
                    </label>

                    <input
                        type="search"
                        id="meter_number"
                        name="meter_number"
                        value="{{ request('meter_number') }}"
                        placeholder="Enter meter number"
                        class="w-full rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                    >
                </div>

                <div>
                    <label
                        for="classification_id"
                        class="mb-1 block text-sm font-medium text-slate-700"
                    >
                        Classification
                    </label>

                    <select
                        id="classification_id"
                        name="classification_id"
                        class="w-full rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                    >
                        <option value="">All Classifications</option>

                        @foreach ($classifications as $classification)
                            <option
                                value="{{ $classification->id }}"
                                @selected(
                                    (string) request('classification_id') ===
                                    (string) $classification->id
                                )
                            >
                                {{ $classification->name }}
                            </option>
                        @endforeach

                    </select>
                </div>

                <div>
                    <label
                        for="date_from"
                        class="mb-1 block text-sm font-medium text-slate-700"
                    >
                        Effective From
                    </label>

                    <input
                        type="date"
                        id="date_from"
                        name="date_from"
                        value="{{ request('date_from') }}"
                        class="w-full rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                    >
                </div>

                <div>
                    <label
                        for="date_to"
                        class="mb-1 block text-sm font-medium text-slate-700"
                    >
                        Effective Until
                    </label>

                    <input
                        type="date"
                        id="date_to"
                        name="date_to"
                        value="{{ request('date_to') }}"
                        class="w-full rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                    >
                </div>

                <div class="flex items-end gap-2">

                    <button
                        type="submit"
                        class="aq-button-primary flex-1"
                    >
                        Search
                    </button>

                    <a
                        href="{{ route('classifications.history') }}"
                        class="aq-button-secondary text-center"
                    >
                        Reset
                    </a>

                </div>

            </form>

        </x-card>

        {{-- History records --}}
        <x-card
            title="Historical Records"
            description="A chronological record of classification assignments and changes."
        >

            @if ($history->isEmpty())

                <x-empty-state
                    title="No classification history found"
                    description="No historical records match your current search criteria."
                />

            @else

                <div class="overflow-x-auto">

                    <table class="aq-record-table w-full text-left text-sm">

                        <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">

                            <tr>
                                <th class="px-4 py-3">Meter Number</th>
                                <th class="px-4 py-3">Previous Classification</th>
                                <th class="px-4 py-3">New Classification</th>
                                <th class="px-4 py-3">Effective Period</th>
                                <th class="px-4 py-3">Reason</th>
                                <th class="px-4 py-3">Authorized By</th>
                            </tr>

                        </thead>

                        <tbody class="divide-y divide-slate-100">

                            @foreach ($history as $record)

                                <tr class="align-top hover:bg-slate-50">

                                    <td class="whitespace-nowrap px-4 py-4 font-semibold text-aquora-900">
                                        {{ $record->meter_number }}
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-4 text-slate-600">
                                        @if ($record->previousClassification)
                                            {{ $record->previousClassification->name }}
                                        @else
                                            <span class="italic text-slate-400">
                                                Initial Assignment
                                            </span>
                                        @endif
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-4 font-medium text-slate-800">
                                        {{ $record->newClassification->name ?? 'Unavailable' }}
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-4 text-slate-600">
                                        {{ $record->effective_period->format('F d, Y') }}
                                    </td>

                                    <td class="min-w-56 px-4 py-4 text-slate-600">
                                        {{ $record->reason }}
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-4 text-slate-600">
                                        {{ $record->authorizer->name ?? 'Unavailable' }}
                                    </td>

                                </tr>

                            @endforeach

                        </tbody>

                    </table>

                </div>

                <div class="mt-5">
                    {{ $history->links() }}
                </div>

            @endif

        </x-card>

    </div>
</x-app-layout>
