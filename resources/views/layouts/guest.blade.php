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

    <div class="min-h-screen lg:grid"
         style="grid-template-columns: 45% 55%;">

        <!-- Branding panel -->
        <aside class="relative isolate hidden min-h-screen
                      flex-col justify-center overflow-hidden
                      bg-aquora-900 px-12 py-16 text-white
                      lg:flex xl:px-[76px]"
               style="background:
                   radial-gradient(ellipse at 0% 0%,
                       rgba(45, 212, 191, 0.10) 0%,
                       transparent 55%),
                   radial-gradient(ellipse at 100% 100%,
                       rgba(20, 184, 166, 0.16) 0%,
                       transparent 60%),
                   linear-gradient(135deg,
                       #164E49 0%,
                       #103D3A 48%,
                       #115E59 100%);">

            <!-- Decorative circles -->
            <div aria-hidden="true"
                 class="pointer-events-none absolute
                        top-1/2 -right-[540px]
                        h-[780px] w-[780px]
                        -translate-y-1/2 rounded-full
                        border border-white/[0.08]">
            </div>

            <div aria-hidden="true"
                 class="pointer-events-none absolute
                        top-1/2 -right-[460px]
                        h-[620px] w-[620px]
                        -translate-y-1/2 rounded-full
                        border border-white/[0.08]">
            </div>

            <!-- Main branding content -->
            <div class="relative z-10 w-full max-w-xl">

                <p class="mb-7 text-xs font-semibold uppercase
                          tracking-[0.18em] text-aquora-300">
                    Smarter water management
                </p>

                <h1 class="text-[clamp(2.25rem,3.8vw,4rem)]
                           font-bold leading-[1.12]
                           tracking-[-0.045em]">

                    Every drop<br>

                    <span class="text-aquora-300">
                        accounted for.
                    </span>

                </h1>

                <p class="mt-8 max-w-md text-base
                          leading-[1.85] text-aquora-100">

                    Simplifying water billing and management
                    for better community services.

                </p>

            </div>

            <!-- Branding footer -->
            <footer class="absolute bottom-12 left-12 right-12
                           z-10 text-xs leading-relaxed
                           text-aquora-200 xl:left-[76px]">

                &copy; {{ date('Y') }} AQUORA. Smarter systems. Better communities.

            </footer>

        </aside>

        <!-- Authentication panel -->
        <main class="flex min-h-screen min-w-0 flex-col
                     items-center justify-center
                     aq-auth-background px-6 py-12 sm:px-12">

            <!-- Width restriction applies ONLY here -->
            <div class="mx-auto w-full"
                 style="max-width: 460px;">

                <!-- AQUORA logo -->
                <div class="mb-8 flex justify-center">

                    <a href="{{ url('/') }}"
                       class="inline-flex items-center justify-center">

                        <img
                            src="{{ asset('images/aquora-logo-dark.png') }}"
                            alt="AQUORA"
                            class="h-auto w-48 object-contain"
                        >

                    </a>

                </div>

                <!-- Authentication content -->
                {{ $slot }}

                <!-- Employee notice -->
                <footer class="mt-10 text-center text-xs
                               leading-relaxed text-slate-500">

                    For authorized AQUORA employees only.

                </footer>

            </div>

        </main>

    </div>

</body>
</html>
