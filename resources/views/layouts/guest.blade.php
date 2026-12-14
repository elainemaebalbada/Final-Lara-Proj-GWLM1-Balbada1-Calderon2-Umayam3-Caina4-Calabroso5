<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'AQUORA') }} | Employee Portal</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="font-sans antialiased">
    <div class="min-h-screen lg:grid lg:grid-cols-2">

        <aside class="relative hidden min-h-screen flex-col justify-between
                      overflow-hidden bg-aquora-900 p-12 text-white lg:flex">

            <div aria-hidden="true"
                 class="absolute -bottom-40 -right-40 h-[520px] w-[520px]
                        rounded-full border border-aquora-700">
            </div>

            <div aria-hidden="true"
                 class="absolute -bottom-24 -right-24 h-96 w-96
                        rounded-full border border-aquora-700 bg-aquora-800/40">
            </div>

            <div class="relative z-10">
                <a href="{{ url('/') }}"
                   class="inline-flex items-center gap-3">

                    <x-application-logo
                        class="h-12 w-12 text-aquora-300" />

                    <span class="text-3xl font-bold tracking-wider">
                        AQUORA
                    </span>
                </a>

                <p class="mt-3 text-sm text-aquora-200">
                    Community Water Billing and Management System
                </p>
            </div>

            <div class="relative z-10 max-w-lg">
                <p class="mb-5 text-xs font-semibold uppercase
                          tracking-widest text-aquora-300">
                    Connected water services
                </p>

                <h1 class="text-5xl font-bold leading-tight tracking-tight">
                    Every drop<br>
                    accounted for.
                </h1>

                <p class="mt-6 max-w-md text-base leading-relaxed
                          text-aquora-100">
                    A centralized workspace for managing water connections,
                    meter readings, billing, collections and community
                    water services.
                </p>

                <div class="mt-8 inline-flex items-center gap-2 rounded-full
                            border border-aquora-700 px-4 py-2
                            text-sm text-aquora-100">

                    <span class="h-2 w-2 rounded-full bg-aquora-300"></span>
                    Internal employee workspace
                </div>
            </div>

            <footer class="relative z-10 text-xs text-aquora-200">
                &copy; {{ date('Y') }} AQUORA.
                Community Water Billing and Management System.
            </footer>
        </aside>

        <main class="flex min-h-screen flex-col items-center
                     justify-center bg-slate-50 px-6 py-12 sm:px-12">

            <div class="w-full max-w-md">

                <div class="mb-10 lg:hidden">
                    <a href="{{ url('/') }}"
                       class="inline-flex items-center gap-3">

                        <x-application-logo
                            class="h-10 w-10 text-aquora-700" />

                        <span class="text-2xl font-bold
                                     tracking-wider text-aquora-900">
                            AQUORA
                        </span>
                    </a>

                    <p class="mt-2 text-xs text-slate-500">
                        Community Water Billing and Management System
                    </p>
                </div>

                {{ $slot }}

                <footer class="mt-10 border-t border-slate-200
                               pt-5 text-center text-xs text-slate-500">
                    Authorized employees only.
                    Contact your administrator for account assistance.
                </footer>

            </div>
        </main>
    </div>
</body>
</html>
