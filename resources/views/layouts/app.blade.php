<!DOCTYPE html>
<html data-aq-sidebar-key="aquora:sidebar-collapsed:{{ auth()->id() }}" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'AQUORA') }} | Workspace</title>

    <script>
        (() => {
            const root = document.documentElement;
            let collapsed = '0';

            try {
                collapsed = sessionStorage.getItem(
                    root.dataset.aqSidebarKey
                ) === '1' ? '1' : '0';
            } catch {
                // Use the expanded sidebar when storage is unavailable.
            }

            root.dataset.aqSidebarCollapsed = collapsed;
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>

<body class="font-sans antialiased">
    <div x-data="aquoraWorkspace"
         @keydown.escape.window="closeDrawer()"
         @keydown.tab.window="cycleFocus($event)"
         class="min-h-screen bg-slate-50 bg-gradient-to-br from-[#e8f4f2] via-[#f2f7f7] to-slate-50 print:!bg-none print:!bg-white">

        <div
            x-show="sidebarOpen"
            x-cloak
            x-transition.opacity
            @click="closeDrawer()"
            class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden no-print"
            aria-hidden="true"
        ></div>

        @include('layouts.sidebar')

        <script>
            (() => {
                if (!window.matchMedia('(min-width: 1024px)').matches) {
                    return;
                }

                const navigation = document.querySelector(
                    '#aquora-sidebar nav[data-scroll-key]'
                );

                if (!navigation) return;

                try {
                    const saved = sessionStorage.getItem(
                        navigation.dataset.scrollKey
                    );

                    if (saved === null || saved.trim() === '') {
                        return;
                    }

                    const position = Number(saved);

                    if (Number.isFinite(position) && position >= 0) {
                        navigation.scrollTop = position;
                    }
                } catch {
                    // Continue using the default scroll position.
                }
            })();
        </script>

        <div id="aquora-shell" :inert="sidebarOpen ? '' : null"
             :class="sidebarCollapsed ? 'lg:pl-20' : 'lg:pl-64'" class="flex min-h-screen min-w-0 flex-col pt-[65px] transition-all duration-200 print:!pl-0 print:!pt-0">

            @include('layouts.navigation')

            <main id="main-content"
                  class="mx-auto w-full max-w-screen-2xl flex-1 min-w-0
                         px-4 pt-4 pb-5 sm:px-6 lg:px-8 print:p-0">

                @isset($header)
                    <div class="mb-3">
                        {{ $header }}
                    </div>
                @endisset

                <x-flash-message />

                {{ $slot }}

            </main>

            <footer class="border-t border-slate-200 px-6 py-4
                           text-center text-xs text-slate-500 no-print">
                &copy; {{ date('Y') }} AQUORA.
                Community Water Billing and Management System.
            </footer>
        </div>
    </div>

    @stack('scripts')
</body>
</html>
