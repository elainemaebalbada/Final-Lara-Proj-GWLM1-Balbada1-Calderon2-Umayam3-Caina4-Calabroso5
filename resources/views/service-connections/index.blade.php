<x-app-layout>

    <div class="space-y-6">

        {{-- ========================================== --}}
        {{-- PAGE HEADING --}}
        {{-- ========================================== --}}

        <x-page-heading
            title="Service Connections"
            description="Manage registered water service connections and their information."
        />


        {{-- ========================================== --}}
        {{-- SERVICE CONNECTION RECORDS --}}
        {{-- ========================================== --}}

        <x-card
            title="Service Connection Records"
            description="Search, filter, sort, and view registered service connections."
        >

            {{-- ========================================== --}}
            {{-- SEARCH AND FILTER FORM --}}
            {{-- ========================================== --}}

            <form
                method="GET"
                action="{{ route('service-connections.index') }}"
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
                        placeholder="Connection number, address or barangay..."
                        class="aq-input mt-1"
                    >

                </div>


                {{-- Connection Status --}}
                <div>

                    <label
                        for="status"
                        class="text-sm font-medium text-slate-700"
                    >
                        Connection Status
                    </label>

                    <select
                        name="status"
                        id="status"
                        class="aq-input mt-1"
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


                {{-- Search and Reset --}}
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
                        href="{{ route('service-connections.index') }}"
                        class="rounded-lg border border-slate-300
                               px-4 py-2.5 text-sm font-semibold
                               text-slate-700 hover:bg-slate-50"
                    >
                        Reset
                    </a>

                </div>

            </form>


            {{-- ========================================== --}}
            {{-- REGISTER SERVICE CONNECTION BUTTON --}}
            {{-- ========================================== --}}

            @if (auth()->user()->isAdmin())

                <div class="mb-5 flex justify-end">

                    <a
                        href="{{ route('service-connections.create') }}"
                        class="rounded-lg bg-aquora-700 px-4 py-2.5
                               text-sm font-semibold text-white
                               hover:bg-aquora-800"
                    >
                        + Register Service Connection
                    </a>

                </div>

            @endif


            {{-- ========================================== --}}
            {{-- SERVICE CONNECTION TABLE --}}
            {{-- ========================================== --}}

            <div class="overflow-x-auto">

                <table class="w-full text-left text-sm">

                    {{-- TABLE HEADER --}}
                    <thead class="border-b bg-slate-50
                                  text-xs uppercase text-slate-500">

                        <tr>

                            {{-- Connection Number --}}
                            <th class="px-4 py-3 whitespace-nowrap">

                                <a
                                    href="{{ route('service-connections.index', array_merge(request()->query(), [
                                        'sort' => 'connection_number',
                                        'direction' => $sort === 'connection_number' && $direction === 'asc' ? 'desc' : 'asc',
                                    ])) }}"
                                    class="inline-flex items-center gap-1 hover:text-aquora-700"
                                >
                                    Connection Number

                                    @if ($sort === 'connection_number')
                                        <span>
                                            {{ $direction === 'asc' ? '↑' : '↓' }}
                                        </span>
                                    @endif

                                </a>

                            </th>


                            {{-- Service Address --}}
                            <th class="px-4 py-3 whitespace-nowrap">
                                Service Address
                            </th>


                            {{-- Barangay --}}
                            <th class="px-4 py-3 whitespace-nowrap">

                                <a
                                    href="{{ route('service-connections.index', array_merge(request()->query(), [
                                        'sort' => 'barangay',
                                        'direction' => $sort === 'barangay' && $direction === 'asc' ? 'desc' : 'asc',
                                    ])) }}"
                                    class="inline-flex items-center gap-1 hover:text-aquora-700"
                                >
                                    Barangay

                                    @if ($sort === 'barangay')
                                        <span>
                                            {{ $direction === 'asc' ? '↑' : '↓' }}
                                        </span>
                                    @endif

                                </a>

                            </th>


                            {{-- Connection Date --}}
                            <th class="px-4 py-3 whitespace-nowrap">

                                <a
                                    href="{{ route('service-connections.index', array_merge(request()->query(), [
                                        'sort' => 'connection_date',
                                        'direction' => $sort === 'connection_date' && $direction === 'asc' ? 'desc' : 'asc',
                                    ])) }}"
                                    class="inline-flex items-center gap-1 hover:text-aquora-700"
                                >
                                    Connection Date

                                    @if ($sort === 'connection_date')
                                        <span>
                                            {{ $direction === 'asc' ? '↑' : '↓' }}
                                        </span>
                                    @endif

                                </a>

                            </th>


                            {{-- Status --}}
                            <th class="px-4 py-3 whitespace-nowrap">

                                <a
                                    href="{{ route('service-connections.index', array_merge(request()->query(), [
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


                            {{-- Ownership Version --}}
                            <th class="px-4 py-3 whitespace-nowrap">
                                Ownership Version
                            </th>


                            {{-- Action --}}
                            <th class="px-4 py-3 whitespace-nowrap">
                                Action
                            </th>

                        </tr>

                    </thead>


                    {{-- TABLE BODY --}}
                    <tbody class="divide-y divide-slate-100">

                        @forelse ($serviceConnections as $serviceConnection)

                            <tr class="hover:bg-slate-50">

                                {{-- Connection Number --}}
                                <td class="px-4 py-4 font-semibold whitespace-nowrap">

                                    {{ $serviceConnection->connection_number }}

                                </td>


                                {{-- Service Address --}}
                                <td class="px-4 py-4">

                                    {{ $serviceConnection->service_address }}

                                </td>


                                {{-- Barangay --}}
                                <td class="px-4 py-4 whitespace-nowrap">

                                    {{ $serviceConnection->barangay }}

                                </td>


                                {{-- Connection Date --}}
                                <td class="px-4 py-4 whitespace-nowrap">

                                    {{ $serviceConnection->connection_date?->format('M d, Y') ?? 'N/A' }}

                                </td>


                                {{-- Connection Status --}}
                                <td class="px-4 py-4">

                                    <x-status-badge
                                        :status="$serviceConnection->status->value"
                                    />

                                </td>


                                {{-- Ownership Version --}}
                                <td class="px-4 py-4">

                                    {{ $serviceConnection->current_ownership_version }}

                                </td>


                                {{-- View Details --}}
                                <td class="px-4 py-4">

                                    <a
                                        href="{{ route('service-connections.show', $serviceConnection) }}"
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
                                        No service connections found.
                                    </p>

                                    <p class="mt-1 text-sm text-slate-500">
                                        Try changing your search or filter.
                                    </p>

                                    <a
                                        href="{{ route('service-connections.index') }}"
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

                {{ $serviceConnections->appends(request()->query())->links() }}

            </div>

        </x-card>

    </div>

</x-app-layout>
