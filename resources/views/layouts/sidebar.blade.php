@php
    $employee = auth()->user();

    $isAdmin = $employee->isAdmin();
    $isCollector = $employee->isCollector();
    $isTreasurer = $employee->isTreasurer();
    $canReadWaterOperations = \App\Support\WaterOperationsAccess::allows($employee, 'read');

    $navigation = [
        [
            'heading' => 'Workspace',
            'items' => [
                ['Dashboard', 'dashboard', 'dashboard', true, 'dashboard'],
            ],
        ],
        [
            'heading' => 'Water Services',
            'items' => [
                ['Concessionaires', 'concessionaires.index', 'concessionaires.*', true, 'users'],
                ['Service Connections', 'service-connections.index', 'service-connections.*', true, 'connection'],
                ['Meter Readings', 'meter-readings.index', 'meter-readings.*', $canReadWaterOperations, 'gauge'],
                ['Meter Issues', 'meter-issues.index', 'meter-issues.*', $canReadWaterOperations, 'meter-issue'],
                ['Meter Replacements', 'meter-replacements.index', 'meter-replacements.*', $canReadWaterOperations, 'meter-replacement'],
                ['Classifications', 'classifications.index', 'classifications.*', true, 'layers'],
                ['Water Tariffs', 'water-rates.index', 'water-rates.*', $isAdmin || $isTreasurer, 'tariff'],
                ['Operational Reports', 'operational-reports.index', 'operational-reports.*', $canReadWaterOperations, 'chart'],
            ],
        ],
        [
            'heading' => 'Financial Management',
            'items' => [
                ['Billing', 'bills.index', 'bills.*', $isAdmin || $isCollector || $isTreasurer, 'billing'],
                ['Payments and Receipts', 'payments.index', 'payments.*', $isAdmin || $isCollector || $isTreasurer, 'wallet'],
                ['Reconciliation', 'remittances.index', 'remittances.*', $isAdmin || $isCollector || $isTreasurer, 'reconciliation'],
                ['Reports', 'reports.index', 'reports.*', $isAdmin || $isCollector || $isTreasurer, 'chart'],
            ],
        ],
        [
            'heading' => 'Administration',
            'items' => [
                ['Correction Requests', 'correction-requests.index', 'correction-requests.*', $isAdmin, 'correction'],
                ['My Corrections', 'staff-corrections.index', 'staff-corrections.*', $employee->isStaff(), 'correction'],
                ['User Management', 'users.index', 'users.*', $isAdmin, 'management'],
                ['System Settings', 'system-settings.index', 'system-settings.*', $isAdmin, 'settings'],
                ['Audit Logs', 'activity-logs.index', 'activity-logs.*', $isAdmin, 'audit'],
            ],
        ],
    ];
@endphp

<aside
    id="aquora-sidebar"
    x-ref="drawer"
    x-cloak
    aria-label="Workspace navigation"
    :role="desktop ? 'complementary' : 'dialog'"
    :aria-modal="sidebarOpen ? 'true' : null"
    :inert="!desktop && !sidebarOpen ? '' : null"
    :class="[
        sidebarOpen ? 'translate-x-0' : '-translate-x-full',
        sidebarCollapsed ? 'lg:w-20' : 'lg:w-64'
    ]"
    class="fixed inset-y-0 left-0 z-50 flex w-64 max-w-full flex-col
           overflow-hidden text-white transition-all duration-200
           lg:translate-x-0 motion-reduce:transition-none no-print"
    style="background: linear-gradient(155deg, #164E49, #103D3A 55%, #115E59);">

    <!-- Branding -->
    <div class="flex h-24 shrink-0 items-center justify-center
                border-b border-white/10 px-5">

        <a href="{{ route('dashboard') }}"
           class="flex items-center justify-center"
           aria-label="AQUORA dashboard">

            <img
                data-aq-collapse-hide :class="sidebarCollapsed ? 'lg:hidden' : ''"
                src="{{ asset('images/aquora-logo-light.png') }}"
                alt="AQUORA"
                class="h-auto w-40 object-contain"
            >

            <span
                x-cloak
                data-aq-collapse-show :class="sidebarCollapsed ? 'lg:flex' : ''"
                class="hidden items-center justify-center">

                <img
                    src="{{ asset('images/aquora-icon.png') }}"
                    alt=""
                    class="h-10 w-10 object-contain"
                >

            </span>

        </a>

        <button
            type="button"
            x-ref="closeButton"
            @click="closeDrawer()"
            aria-label="Close navigation"
            class="absolute right-3 top-3 rounded-lg p-2
                   text-aquora-200 hover:bg-white/10 lg:hidden">

            <svg class="h-5 w-5" viewBox="0 0 24 24"
                 fill="none" stroke="currentColor" stroke-width="1.8">
                <path d="M6 6l12 12M18 6L6 18"/>
            </svg>

        </button>

    </div>

    <!-- Navigation -->
    <nav
        x-ref="sidebarNavigation"
        data-scroll-key="aquora:sidebar-scroll:{{ $employee->getKey() }}"
        @scroll.passive="rememberSidebarScroll()"
        aria-label="Main navigation"
        class="min-h-0 flex-1 space-y-5 overflow-y-auto overscroll-contain px-3 py-5"
        style="scrollbar-width: thin;
               scrollbar-color: rgba(153,246,228,.22) transparent;">

        @foreach ($navigation as $group)

            @php
                $visibleItems = array_filter(
                    $group['items'],
                    fn ($item) => $item[3]
                );
            @endphp

            @if (count($visibleItems))

                <section>

                    <h2
                        data-aq-collapse-hide :class="sidebarCollapsed ? 'lg:hidden' : ''"
                        class="mb-2 px-3 text-[10px] font-semibold
                               uppercase tracking-[0.13em] text-aquora-300">

                        {{ $group['heading'] }}

                    </h2>

                    <div class="space-y-1">

                        @foreach ($visibleItems as $item)

                            @php
                                $available = Route::has($item[1]);
                                $active = request()->routeIs($item[2]);
                            @endphp

                            @if ($available)
                                <a
                                    href="{{ route($item[1]) }}"
                                    @click="rememberSidebarScroll(); closeDrawer(false)"
                                    @if ($active) aria-current="page" @endif
                            @else
                                <div aria-disabled="true"
                            @endif

                                title="{{ $item[0] }}{{ $available ? '' : ' - Coming soon' }}"
                                aria-label="{{ $item[0] }}"
                                data-aq-collapse-center :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
                                class="flex min-h-10 items-center gap-3
                                       rounded-lg px-3 py-2 text-[13px]
                                       transition-colors
                                       {{ $active
                                            ? 'bg-white/15 font-semibold text-white'
                                            : ($available
                                                ? 'text-aquora-100 hover:bg-white/10 hover:text-white'
                                                : 'cursor-default text-aquora-200/50') }}">

                                <svg
                                    class="h-[18px] w-[18px] shrink-0"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.7"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true">

                                    @switch($item[4])

                                        @case('dashboard')
                                            <rect x="3" y="3" width="7" height="7" rx="1"/>
                                            <rect x="14" y="3" width="7" height="7" rx="1"/>
                                            <rect x="3" y="14" width="7" height="7" rx="1"/>
                                            <rect x="14" y="14" width="7" height="7" rx="1"/>
                                            @break

                                        @case('users')
                                            <circle cx="9" cy="8" r="3"/>
                                            <path d="M3 21v-3a6 6 0 0 1 12 0v3M16 5a3 3 0 0 1 0 6M21 21v-3a6 6 0 0 0-4-5"/>
                                            @break

                                        @case('connection')
                                            <path d="M10 13a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-2 2"/>
                                            <path d="M14 11a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l2-2"/>
                                            @break

                                        @case('meter-issue')
                                            <path d="M10.3 3.8 2.2 18a2 2 0 0 0 1.7 3h16.2a2 2 0 0 0 1.7-3L13.7 3.8a2 2 0 0 0-3.4 0Z"/>
                                            <path d="M12 9v4M12 17h.01"/>
                                            @break

                                        @case('meter-replacement')
                                            <path d="M4 7h16m-4-4 4 4-4 4M20 17H4m4-4-4 4 4 4"/>
                                            @break

                                        @case('gauge')
                                            <path d="M4 19a10 10 0 1 1 16 0Z"/>
                                            <path d="m12 14 4-5"/>
                                            <circle cx="12" cy="14" r="1"/>
                                            @break

                                        @case('layers')
                                            <path d="m12 3 9 5-9 5-9-5 9-5ZM3 12l9 5 9-5M3 16l9 5 9-5"/>
                                            @break

                                        @case('tariff')
                                            <path d="M3 3h7l11 11-7 7L3 10V3Z"/>
                                            <circle cx="7.5" cy="7.5" r="1"/>
                                            @break

                                        @case('billing')
                                            <path d="M5 3h14v18l-3-2-4 2-4-2-3 2V3Z"/>
                                            <path d="M9 7h6M9 11h6M9 15h4"/>
                                            @break

                                        @case('wallet')
                                            <rect x="3" y="5" width="18" height="15" rx="2"/>
                                            <path d="M21 10h-6a3 3 0 0 0 0 6h6M15 13h1"/>
                                            @break

                                        @case('reconciliation')
                                            <path d="M3 7h17m-4-4 4 4-4 4M21 17H4m4-4-4 4 4 4"/>
                                            @break

                                        @case('chart')
                                            <path d="M3 3v18h18M8 16v-5M13 16V6M18 16V9"/>
                                            @break

                                        @case('correction')
                                            <path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                                            <path d="m10 14 1-4 8-8 3 3-8 8-4 1Z"/>
                                            @break

                                        @case('management')
                                            <circle cx="9" cy="8" r="4"/>
                                            <path d="M2 21v-2a7 7 0 0 1 14 0v2M19 8v6M16 11h6"/>
                                            @break

                                        @case('audit')
                                            <path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6l8-3Z"/>
                                            <path d="m9 12 2 2 4-4"/>
                                            @break

                                        @case('settings')
                                            <path d="M3 6h4m4 0h10M3 12h10m4 0h4M3 18h4m4 0h10"/>
                                            <circle cx="9" cy="6" r="2"/>
                                            <circle cx="15" cy="12" r="2"/>
                                            <circle cx="9" cy="18" r="2"/>
                                            @break

                                        @default
                                            <circle cx="12" cy="8" r="4"/>
                                            <path d="M4 21v-2a8 8 0 0 1 16 0v2"/>
                                    @endswitch

                                </svg>

                                <span
                                    data-aq-collapse-hide :class="sidebarCollapsed ? 'lg:hidden' : ''"
                                    class="min-w-0 flex-1 leading-snug">

                                    {{ $item[0] }}

                                </span>

                                @unless ($available)
                                    <span
                                        data-aq-collapse-hide :class="sidebarCollapsed ? 'lg:hidden' : ''"
                                        class="text-[9px] uppercase tracking-wide opacity-70">
                                        Soon
                                    </span>
                                @endunless

                            @if ($available)
                                </a>
                            @else
                                </div>
                            @endif

                        @endforeach

                    </div>

                </section>

            @endif

        @endforeach

    </nav>

    <!-- Fixed employee account section -->
    <div id="aquora-account"
         role="group"
         aria-label="Employee account"
         class="shrink-0 space-y-1.5 border-t border-white/10 bg-black/10 px-3 py-3">

        <a href="{{ route('profile.edit') }}"
           @click="rememberSidebarScroll(); closeDrawer(false)"
           aria-label="Employee Profile"
           title="Employee Profile"
           @if (request()->routeIs('profile.*')) aria-current="page" @endif
           data-aq-collapse-center :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
           class="flex min-w-0 items-center gap-3 rounded-lg border border-white/10
                  px-2.5 py-2 text-left transition-colors
                  focus-visible:outline focus-visible:outline-2
                  focus-visible:outline-aquora-300
                  {{ request()->routeIs('profile.*')
                      ? 'bg-white/15 text-white'
                      : 'bg-white/5 text-aquora-100 hover:bg-white/10 hover:text-white' }}">

            <div class="flex h-9 w-9 shrink-0 items-center justify-center
                        rounded-full border border-white/15 bg-white/10
                        text-sm font-semibold text-aquora-200"
                 aria-hidden="true">

                {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($employee->first_name, 0, 1)) }}

            </div>

            <div data-aq-collapse-hide :class="sidebarCollapsed ? 'lg:hidden' : ''"
                 class="min-w-0 flex-1">

                <p class="truncate text-xs font-semibold text-white">
                    {{ $employee->full_name }}
                </p>

                <p class="mt-0.5 truncate text-[11px] text-aquora-200">
                    {{ $employee->role_label }}
                </p>

            </div>

            <svg data-aq-collapse-hide :class="sidebarCollapsed ? 'lg:hidden' : ''"
                 class="h-4 w-4 shrink-0 text-aquora-200"
                 viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
                 aria-hidden="true">

                <path d="m9 18 6-6-6-6"/>

            </svg>

        </a>

        <form method="POST" action="{{ route('logout') }}"
              @submit="clearSidebarScroll()">

            @csrf

            <button type="submit"
                    aria-label="Sign out"
                    title="Sign out"
                    data-aq-collapse-center :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
                    class="flex min-h-10 w-full items-center gap-3 rounded-lg
                           px-3 py-2 text-left text-[13px] font-medium text-red-200
                           transition-colors hover:bg-red-500/15 hover:text-red-100
                           focus-visible:outline focus-visible:outline-2
                           focus-visible:outline-red-200">

                <svg class="h-[18px] w-[18px] shrink-0" viewBox="0 0 24 24"
                     fill="none" stroke="currentColor" stroke-width="1.7"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">

                    <path d="M10 17l5-5-5-5M15 12H3"/>
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/>

                </svg>

                <span data-aq-collapse-hide :class="sidebarCollapsed ? 'lg:hidden' : ''">
                    Sign out
                </span>

            </button>

        </form>
    </div>

</aside>
