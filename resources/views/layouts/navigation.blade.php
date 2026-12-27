<header
    id="aquora-topbar"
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
                @click="toggleSidebar()"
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

    </div>

</header>
