<header
    :class="sidebarCollapsed ? 'lg:left-20' : 'lg:left-64'"
    class="fixed top-0 left-0 right-0 z-30
           border-b border-slate-200
           bg-white/95 backdrop-blur-md
           transition-all duration-200 no-print">

    <div class="flex h-16 items-center justify-between
                gap-4 px-4 sm:px-6 lg:px-8">

        <!-- Left section -->
        <div class="flex min-w-0 items-center gap-4">

            <!-- Mobile navigation -->
            <button
                type="button"
                x-ref="menuButton"
                @click="openDrawer()"
                aria-haspopup="dialog"
                :aria-expanded="sidebarOpen.toString()"
                aria-controls="aquora-sidebar"
                aria-label="Toggle navigation"
                class="rounded-lg p-2 text-slate-500
                       transition-colors hover:bg-slate-100
                       hover:text-aquora-700 lg:hidden">

                <svg class="h-5 w-5" viewBox="0 0 24 24"
                     fill="none" stroke="currentColor"
                     stroke-width="1.8" stroke-linecap="round">
                    <path d="M4 6h16M4 12h16M4 18h16"/>
                </svg>

            </button>

            <!-- Desktop sidebar collapse -->
            <button
                type="button"
                x-ref="collapseButton"
                @click="sidebarCollapsed = !sidebarCollapsed"
                :aria-expanded="(!sidebarCollapsed).toString()"
                :aria-label="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                aria-controls="aquora-sidebar"
                class="hidden rounded-lg p-2 text-slate-500
                       transition-colors hover:bg-slate-100
                       hover:text-aquora-700 lg:flex">

                <svg class="h-5 w-5" viewBox="0 0 24 24"
                     fill="none" stroke="currentColor"
                     stroke-width="1.7"
                     stroke-linecap="round"
                     stroke-linejoin="round">

                    <rect x="3" y="4" width="18" height="16" rx="2"/>
                    <path d="M9 4v16"/>

                </svg>

            </button>

            <div class="hidden h-6 w-px bg-slate-200 lg:block"></div>

            <div class="min-w-0">

                <p class="truncate text-sm font-semibold text-slate-800">
                    Employee Workspace
                </p>

                <p class="hidden text-xs text-slate-400 sm:block">
                    {{ now()->timezone('Asia/Manila')->format('l, F j, Y') }}
                </p>

            </div>

        </div>

        <!-- Employee account -->
        <div
            x-data="{ open: false }"
            @click.outside="open = false"
            @keydown.escape="open = false"
            class="relative">

            <button
                type="button"
                @click="open = !open"
                :aria-expanded="open.toString()"
                aria-label="Employee account menu"
                class="flex h-10 w-10 items-center justify-center
                       rounded-full border border-aquora-200
                       bg-aquora-50 text-sm font-semibold
                       text-aquora-800 transition-colors
                       hover:bg-aquora-100">

                {{ \Illuminate\Support\Str::upper(
                    \Illuminate\Support\Str::substr(
                        auth()->user()->first_name, 0, 1
                    )
                ) }}

            </button>

            <!-- Profile dropdown -->
            <div
                x-show="open"
                x-cloak
                x-transition
                class="absolute right-0 mt-3 w-64
                       max-w-[calc(100vw-2rem)]
                       overflow-hidden rounded-xl border
                       border-slate-200 bg-white shadow-lg">

                <div class="border-b border-slate-100 px-4 py-4">

                    <p class="truncate text-sm font-semibold text-slate-800">
                        {{ auth()->user()->full_name }}
                    </p>

                    <p class="mt-1 text-xs font-medium text-aquora-700">
                        {{ auth()->user()->role_label }}
                    </p>

                    <p class="mt-2 truncate text-xs text-slate-500">
                        {{ auth()->user()->email }}
                    </p>

                </div>

                <div class="p-2">

                    <a
                        href="{{ route('profile.edit') }}"
                        class="flex items-center gap-3 rounded-lg
                               px-3 py-3 text-sm text-slate-600
                               transition-colors hover:bg-slate-50
                               hover:text-aquora-700">

                        <svg class="h-4 w-4" viewBox="0 0 24 24"
                             fill="none" stroke="currentColor"
                             stroke-width="1.7"
                             stroke-linecap="round"
                             stroke-linejoin="round">

                            <circle cx="12" cy="8" r="4"/>
                            <path d="M4 21v-2a8 8 0 0 1 16 0v2"/>

                        </svg>

                        Employee Profile

                    </a>

                    <form method="POST" action="{{ route('logout') }}">

                        @csrf

                        <button
                            type="submit"
                            class="flex w-full items-center gap-3
                                   rounded-lg px-3 py-3 text-left
                                   text-sm font-medium text-red-600
                                   transition-colors hover:bg-red-50">

                            <svg class="h-4 w-4" viewBox="0 0 24 24"
                                 fill="none" stroke="currentColor"
                                 stroke-width="1.7"
                                 stroke-linecap="round"
                                 stroke-linejoin="round">

                                <path d="M10 17l5-5-5-5M15 12H3"/>
                                <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/>

                            </svg>

                            Sign out

                        </button>

                    </form>

                </div>

            </div>

        </div>

    </div>

</header>
