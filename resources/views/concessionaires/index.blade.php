<x-app-layout>

    <div class="space-y-6">

        {{-- ========================================== --}}
        {{-- PAGE HEADING --}}
        {{-- ========================================== --}}

        <x-page-heading
            title="Concessionaires"
            description="Manage registered water service customers and their meter information."
        />


        {{-- ========================================== --}}
        {{-- CONCESSIONAIRE RECORDS --}}
        {{-- ========================================== --}}

        <x-card
            title="Concessionaire Records"
            description="Search, filter, sort, and view registered concessionaires."
        >

            {{-- ========================================== --}}
            {{-- SEARCH AND FILTER FORM --}}
            {{-- ========================================== --}}

            <form
                method="GET"
                action="{{ route('concessionaires.index') }}"
                class="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
            >

                {{-- Search --}}
                <div class="sm:col-span-2">

                    <label
                        for="search"
                        class="text-sm font-medium text-slate-700"
                    >
                        Search
                    </label>

                    <input
                        id="search"
                        type="text"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Meter number, customer or connection..."
                        class="aq-input mt-1"
                    >

                </div>


                {{-- Meter Status Filter --}}
                <div>

                    <label
                        for="status"
                        class="text-sm font-medium text-slate-700"
                    >
                        Meter Status
                    </label>

                    <select
                        name="status"
                        id="status"
                        class="aq-input mt-1"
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


                {{-- Search and Reset Buttons --}}
                <div class="flex items-end gap-2">

                    <button
                        type="submit"
                        class="rounded-lg bg-aquora-700 px-4 py-2.5
                               text-sm font-semibold text-white
                               hover:bg-aquora-800"
                    >
                        Search
                    </button>

                    <a
                        href="{{ route('concessionaires.index') }}"
                        class="rounded-lg border border-slate-300
                               px-4 py-2.5 text-sm font-semibold
                               text-slate-700 hover:bg-slate-50"
                    >
                        Reset
                    </a>

                </div>

            </form>


            {{-- ========================================== --}}
            {{-- REGISTER BUTTON --}}
            {{-- ========================================== --}}

            @if (auth()->user()->isAdmin())

                <div class="mb-5 flex justify-end">

                    <a
                        href="{{ route('concessionaires.create') }}"
                        class="rounded-lg bg-aquora-700 px-4 py-2.5
                               text-sm font-semibold text-white
                               hover:bg-aquora-800"
                    >
                        + Register Concessionaire
                    </a>

                </div>

            @endif


            {{-- ========================================== --}}
            {{-- CONCESSIONAIRE TABLE --}}
            {{-- ========================================== --}}

            <div class="overflow-x-auto">

                <table class="w-full text-left text-sm">

                    {{-- TABLE HEADER --}}
                    <thead class="border-b bg-slate-50
                                  text-xs uppercase text-slate-500">

                        <tr>

                            {{-- Meter Number --}}
                            <th class="px-4 py-3 whitespace-nowrap">

                                <a
                                    href="{{ route('concessionaires.index', array_merge(request()->query(), [
                                        'sort' => 'meter_number',
                                        'direction' => $sort === 'meter_number' && $direction === 'asc' ? 'desc' : 'asc',
                                    ])) }}"
                                    class="inline-flex items-center gap-1 hover:text-aquora-700"
                                >
                                    Meter Number

                                    @if ($sort === 'meter_number')
                                        <span>
                                            {{ $direction === 'asc' ? '↑' : '↓' }}
                                        </span>
                                    @endif

                                </a>

                            </th>


                            {{-- Concessionaire Name --}}
                            <th class="px-4 py-3 whitespace-nowrap">

                                <a
                                    href="{{ route('concessionaires.index', array_merge(request()->query(), [
                                        'sort' => 'last_name',
                                        'direction' => $sort === 'last_name' && $direction === 'asc' ? 'desc' : 'asc',
                                    ])) }}"
                                    class="inline-flex items-center gap-1 hover:text-aquora-700"
                                >
                                    Concessionaire

                                    @if ($sort === 'last_name')
                                        <span>
                                            {{ $direction === 'asc' ? '↑' : '↓' }}
                                        </span>
                                    @endif

                                </a>

                            </th>


                            {{-- Service Connection --}}
                            <th class="px-4 py-3 whitespace-nowrap">
                                Service Connection
                            </th>


                            {{-- Classification --}}
                            <th class="px-4 py-3 whitespace-nowrap">
                                Classification
                            </th>


                            {{-- Installation Date --}}
                            <th class="px-4 py-3 whitespace-nowrap">

                                <a
                                    href="{{ route('concessionaires.index', array_merge(request()->query(), [
                                        'sort' => 'installation_date',
                                        'direction' => $sort === 'installation_date' && $direction === 'asc' ? 'desc' : 'asc',
                                    ])) }}"
                                    class="inline-flex items-center gap-1 hover:text-aquora-700"
                                >
                                    Installation Date

                                    @if ($sort === 'installation_date')
                                        <span>
                                            {{ $direction === 'asc' ? '↑' : '↓' }}
                                        </span>
                                    @endif

                                </a>

                            </th>


                            {{-- Status --}}
                            <th class="px-4 py-3 whitespace-nowrap">

                                <a
                                    href="{{ route('concessionaires.index', array_merge(request()->query(), [
                                        'sort' => 'status',
                                        'direction' => $sort === 'status' && $direction === 'asc' ? 'desc' : 'asc',
                                    ])) }}"
                                    class="inline-flex items-center gap-1 hover:text-aquora-700"
                                >
                                    Status

                                    @if ($sort === 'status')
                                        <span>
                                            {{ $direction === 'asc' ? '↑' : '↓' }}
                                        </span>
                                    @endif

                                </a>

                            </th>


                            {{-- Action --}}
                            <th class="px-4 py-3 whitespace-nowrap">
                                Action
                            </th>

                        </tr>

                    </thead>


                    {{-- TABLE BODY --}}
                    <tbody class="divide-y divide-slate-100">

                        @forelse ($concessionaires as $concessionaire)

                            <tr class="hover:bg-slate-50">

                                {{-- Meter Number --}}
                                <td class="px-4 py-4 font-semibold whitespace-nowrap">

                                    {{ $concessionaire->meter_number }}

                                </td>


                                {{-- Concessionaire Information --}}
                                <td class="px-4 py-4">

                                    {{ $concessionaire->first_name }}

                                    {{ $concessionaire->middle_name }}

                                    {{ $concessionaire->last_name }}

                                    @if ($concessionaire->establishment_name)

                                        <p class="text-xs text-slate-500">

                                            {{ $concessionaire->establishment_name }}

                                        </p>

                                    @endif

                                </td>


                                {{-- Service Connection --}}
                                <td class="px-4 py-4">

                                    {{ $concessionaire->serviceConnection?->connection_number ?? 'N/A' }}

                                </td>


                                {{-- Classification --}}
                                <td class="px-4 py-4">

                                    {{ $concessionaire->classification?->name ?? 'N/A' }}

                                </td>


                                {{-- Installation Date --}}
                                <td class="px-4 py-4 whitespace-nowrap">

                                    {{ $concessionaire->installation_date?->format('M d, Y') ?? 'N/A' }}

                                </td>


                                {{-- Meter Status --}}
                                <td class="px-4 py-4">

                                    <x-status-badge
                                        :status="$concessionaire->status->value"
                                    />

                                </td>


                                {{-- View Details --}}
                                <td class="px-4 py-4">

                                    <a
                                        href="{{ route('concessionaires.show', $concessionaire->meter_number) }}"
                                        class="inline-flex items-center rounded-lg border
                                               border-slate-300 px-3 py-2 text-sm font-medium
                                               text-slate-700 hover:bg-slate-50"
                                    >
                                        View Details
                                    </a>

                                </td>

                            </tr>

                        @empty

                            {{-- EMPTY RESULTS --}}
                            <tr>

                                <td
                                    colspan="7"
                                    class="px-4 py-12 text-center"
                                >

                                    <p class="font-semibold text-slate-700">
                                        No concessionaires found.
                                    </p>

                                    <p class="mt-1 text-sm text-slate-500">
                                        Try changing your search or filter.
                                    </p>

                                    <a
                                        href="{{ route('concessionaires.index') }}"
                                        class="mt-3 inline-block text-sm font-semibold
                                               text-aquora-700 hover:text-aquora-900"
                                    >
                                        Clear search and filters
                                    </a>

                                </td>

                            </tr>

                        @endforelse

                    </tbody>

                </table>

            </div>


            {{-- ========================================== --}}
            {{-- PAGINATION --}}
            {{-- ========================================== --}}

            <div class="mt-6">

                {{ $concessionaires->appends(request()->query())->links() }}

            </div>

        </x-card>

    </div>

</x-app-layout>
