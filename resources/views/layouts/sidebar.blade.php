@php
    $employee = auth()->user();

    $isAdmin = $employee->isAdmin();
    $isCollector = $employee->isCollector();
    $isTreasurer = $employee->isTreasurer();
    $isReader = $employee->isMeterReader();

    $navigation = [
        [
            'heading' => 'Workspace',
            'items' => [
                ['Dashboard', 'dashboard', 'dashboard', true],
            ],
        ],
        [
            'heading' => 'Water Services',
            'items' => [
                ['Concessionaires', 'concessionaires.index', 'concessionaires.*', true],
                ['Meter Readings', 'meter-readings.index', 'meter-readings.*', $isAdmin || $isTreasurer || $isReader],
                ['Classifications', 'classifications.index', 'classifications.*', true],
                ['Water Tariffs', 'water-rates.index', 'water-rates.*', $isAdmin || $isTreasurer],
            ],
        ],
        [
            'heading' => 'Financial Management',
            'items' => [
                ['Billing', 'bills.index', 'bills.*', $isAdmin || $isCollector || $isTreasurer],
                ['Payments and Receipts', 'payments.index', 'payments.*', $isAdmin || $isCollector || $isTreasurer],
                ['Reconciliation', 'remittances.index', 'remittances.*', $isAdmin || $isCollector || $isTreasurer],
                ['Reports', 'reports.index', 'reports.*', $isAdmin || $isCollector || $isTreasurer],
            ],
        ],
        [
            'heading' => 'Administration',
            'items' => [
                ['Correction Requests', 'correction-requests.index', 'correction-requests.*', true],
                ['User Management', 'users.index', 'users.*', $isAdmin],
                ['Audit Logs', 'activity-logs.index', 'activity-logs.*', $isAdmin],
            ],
        ],
        [
            'heading' => 'Account',
            'items' => [
                ['Employee Profile', 'profile.edit', 'profile.*', true],
            ],
        ],
    ];
@endphp

<aside
    id="aquora-sidebar"
    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
    class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col
           bg-aquora-900 text-white transition-transform duration-200
           lg:translate-x-0 no-print">

    <div class="border-b border-aquora-800 px-5 py-6">
        <div class="flex items-center justify-between">

            <a href="{{ route('dashboard') }}"
               class="flex items-center gap-3">

                <x-application-logo class="h-9 w-9 text-aquora-300" />

                <span class="text-xl font-bold tracking-wider">
                    AQUORA
                </span>
            </a>

            <button type="button"
                    @click="sidebarOpen = false"
                    aria-label="Close navigation"
                    class="rounded-md p-1 text-aquora-200 lg:hidden">
                <svg class="h-5 w-5" viewBox="0 0 24 24"
                     fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M6 6l12 12M18 6L6 18"/>
                </svg>
            </button>
        </div>

        <p class="mt-3 text-xs leading-relaxed text-aquora-200">
            Community Water Billing and Management System
        </p>
    </div>

    <nav aria-label="Main navigation"
         class="flex-1 space-y-6 overflow-y-auto px-3 py-5">

        @foreach ($navigation as $group)
            @php
                $visibleItems = array_filter(
                    $group['items'],
                    fn ($item) => $item[3]
                );
            @endphp

            @if (count($visibleItems))
                <section>
                    <h2 class="mb-2 px-3 text-[10px] font-semibold
                               uppercase tracking-widest text-aquora-300">
                        {{ $group['heading'] }}
                    </h2>

                    <div class="space-y-1">
                        @foreach ($visibleItems as $item)
                            <x-sidebar-link
                                :label="$item[0]"
                                :route-name="$item[1]"
                                :pattern="$item[2]">

                                <svg class="h-4 w-4"
                                     viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.7"
                                     aria-hidden="true">

                                    @if ($item[1] === 'dashboard')
                                        <rect x="3" y="3" width="7" height="7" rx="1"/>
                                        <rect x="14" y="3" width="7" height="7" rx="1"/>
                                        <rect x="3" y="14" width="7" height="7" rx="1"/>
                                        <rect x="14" y="14" width="7" height="7" rx="1"/>
                                    @elseif ($item[1] === 'profile.edit')
                                        <circle cx="12" cy="8" r="4"/>
                                        <path d="M4 21v-2a8 8 0 0 1 16 0v2"/>
                                    @else
                                        <rect x="4" y="3" width="16" height="18" rx="2"/>
                                        <path d="M8 8h8M8 12h8M8 16h5"/>
                                    @endif
                                </svg>
                            </x-sidebar-link>
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach
    </nav>

    <div class="border-t border-aquora-800 p-4">
        <p class="truncate text-sm font-semibold">
            {{ $employee->full_name }}
        </p>

        <p class="mt-1 text-xs text-aquora-200">
            {{ $employee->role_label }}
        </p>

        <p class="mt-3 text-[10px] text-aquora-300">
            AQUORA Employee Workspace
        </p>
    </div>
</aside>
