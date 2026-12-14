<header class="sticky top-0 z-30 border-b border-slate-200
               bg-white no-print">

    <div class="flex min-h-16 items-center justify-between
                gap-4 px-4 sm:px-6 lg:px-8">

        <div class="flex min-w-0 items-center gap-3">

            <button
                type="button"
                @click="sidebarOpen = !sidebarOpen"
                :aria-expanded="sidebarOpen.toString()"
                aria-controls="aquora-sidebar"
                aria-label="Toggle navigation"
                class="rounded-lg p-2 text-slate-600
                       hover:bg-slate-100 lg:hidden">

                <svg class="h-6 w-6" viewBox="0 0 24 24"
                     fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
            </button>

            <div class="min-w-0">
                <p class="truncate text-sm font-semibold text-aquora-900">
                    Employee Workspace
                </p>

                <p class="hidden text-xs text-slate-500 sm:block">
                    {{ now()->timezone('Asia/Manila')->format('l, F j, Y') }}
                </p>
            </div>
        </div>

        <div x-data="{ open: false }"
             @click.outside="open = false"
             @keydown.escape="open = false"
             class="relative">

            <button
                type="button"
                @click="open = !open"
                :aria-expanded="open.toString()"
                aria-label="Employee account menu"
                class="flex items-center gap-3 rounded-lg
                       p-2 hover:bg-slate-50">

                <div class="hidden text-right sm:block">
                    <p class="max-w-48 truncate text-sm font-semibold
                              text-slate-800">
                        {{ auth()->user()->full_name }}
                    </p>

                    <p class="text-xs text-slate-500">
                        {{ auth()->user()->role_label }}
                    </p>
                </div>

                <span class="flex h-10 w-10 items-center justify-center
                             rounded-full bg-aquora-100 font-semibold
                             text-aquora-800">

                    {{ \Illuminate\Support\Str::upper(
                        \Illuminate\Support\Str::substr(
                            auth()->user()->first_name, 0, 1
                        )
                    ) }}
                </span>

                <svg class="h-4 w-4 text-slate-400"
                     viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2">
                    <path d="m6 9 6 6 6-6"/>
                </svg>
            </button>

            <div
                x-show="open"
                x-cloak
                x-transition
                class="absolute right-0 mt-2 w-56 overflow-hidden
                       rounded-xl border border-slate-200 bg-white
                       shadow-lg">

                <div class="border-b border-slate-100 px-4 py-3">
                    <p class="truncate text-sm font-semibold text-slate-800">
                        {{ auth()->user()->full_name }}
                    </p>

                    <p class="mt-1 truncate text-xs text-slate-500">
                        {{ auth()->user()->email }}
                    </p>
                </div>

                <a href="{{ route('profile.edit') }}"
                   class="block px-4 py-3 text-sm text-slate-700
                          hover:bg-slate-50">
                    Employee Profile
                </a>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <button type="submit"
                            class="w-full border-t border-slate-100
                                   px-4 py-3 text-left text-sm
                                   font-medium text-red-700
                                   hover:bg-red-50">
                        Sign out
                    </button>
                </form>
            </div>
        </div>
    </div>
</header>
