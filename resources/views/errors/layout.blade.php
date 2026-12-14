<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>@yield('code') | AQUORA</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-slate-50 font-sans antialiased">

    <main class="flex min-h-screen items-center justify-center px-4 py-12">

        <section class="w-full max-w-lg rounded-2xl border
                        border-slate-200 bg-white p-8
                        text-center shadow-sm sm:p-12">

            <div class="mb-8 flex items-center justify-center gap-3">
                <x-application-logo class="h-10 w-10 text-aquora-700" />

                <span class="text-2xl font-bold tracking-wider
                             text-aquora-900">
                    AQUORA
                </span>
            </div>

            <p class="text-7xl font-bold tracking-tight
                      text-aquora-700">
                @yield('code')
            </p>

            <h1 class="mt-5 text-2xl font-bold text-slate-900">
                @yield('title')
            </h1>

            <p class="mt-3 text-sm leading-relaxed text-slate-500">
                @yield('message')
            </p>

            <div class="mt-8 flex flex-col justify-center
                        gap-3 sm:flex-row">

                @auth
                    <a href="{{ route('dashboard') }}"
                       class="aq-button-primary">
                        Return to Dashboard
                    </a>
                @else
                    <a href="{{ route('login') }}"
                       class="aq-button-primary">
                        Return to Sign In
                    </a>
                @endauth

            </div>

            <p class="mt-8 border-t border-slate-100
                      pt-5 text-xs text-slate-400">
                AQUORA Community Water Billing and Management System
            </p>

        </section>
    </main>
</body>
</html>
