<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'AQUORA') }} | Workspace</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>

<body class="font-sans antialiased">
    <div x-data="{ sidebarOpen: false }"
         @keydown.escape.window="sidebarOpen = false"
         class="min-h-screen bg-slate-50">

        <div
            x-show="sidebarOpen"
            x-cloak
            x-transition.opacity
            @click="sidebarOpen = false"
            class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden no-print"
            aria-hidden="true"
        ></div>

        @include('layouts.sidebar')

        <div class="flex min-h-screen flex-col lg:pl-64 print:pl-0">

            @include('layouts.navigation')

            <main id="main-content"
                  class="mx-auto w-full max-w-screen-2xl flex-1
                         px-4 py-6 sm:px-6 lg:px-8 print:p-0">

                @isset($header)
                    <div class="mb-6">
                        {{ $header }}
                    </div>
                @endisset

                <x-flash-message class="mb-6" />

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
