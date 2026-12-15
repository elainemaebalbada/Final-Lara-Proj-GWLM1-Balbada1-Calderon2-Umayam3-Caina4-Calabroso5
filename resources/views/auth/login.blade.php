<x-guest-layout>

    <!-- Login heading -->
    <div class="mb-8 text-center">

        <h2 class="text-2xl font-bold tracking-tight text-slate-900">
            Access Your Workspace
        </h2>

        <p class="mt-3 text-sm leading-relaxed text-slate-500">
            Sign in to your AQUORA employee account.
        </p>

    </div>

    <!-- Session status -->
    @if (session('status'))
        <x-auth-session-status
            class="mb-5"
            :status="session('status')" />
    @endif

    <!-- Login container -->
    <form method="POST"
          action="{{ route('login') }}"
          class="aq-auth-glass w-full space-y-5 p-6 sm:p-7">

        @csrf

        <div class="space-y-5">

            <!-- Email address -->
            <div>

                <label for="email"
                       class="block text-xs font-semibold text-slate-700">
                    Email address
                </label>

                <div class="group relative mt-2">

                    <div class="pointer-events-none absolute
                                inset-y-0 left-0 flex items-center
                                pl-4 text-slate-400 transition-colors
                                group-focus-within:text-aquora-600">

                        <svg class="h-[18px] w-[18px]"
                             viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.7"
                             stroke-linecap="round"
                             stroke-linejoin="round"
                             aria-hidden="true">

                            <rect x="2" y="4"
                                  width="20" height="16" rx="2"/>

                            <path d="m22 6-10 7L2 6"/>

                        </svg>

                    </div>

                    <input
                        id="email"
                        name="email"
                        type="email"
                        value="{{ old('email') }}"
                        class="aq-input h-11 pl-11 pr-4"
                        placeholder="Enter your email"
                        autocomplete="username"
                        required
                        autofocus
                    >

                </div>

                <x-input-error
                    :messages="$errors->get('email')"
                    class="mt-2" />

            </div>

            <!-- Password -->
            <div x-data="{ visible: false }">

                <div class="flex items-center justify-between gap-3">

                    <label for="password"
                           class="text-xs font-semibold text-slate-700">
                        Password
                    </label>

                    @if (Route::has('password.request'))

                        <a href="{{ route('password.request') }}"
                           class="text-xs font-semibold
                                  text-aquora-700 transition-colors
                                  hover:text-aquora-900 hover:underline">

                            Forgot password?

                        </a>

                    @endif

                </div>

                <div class="group relative mt-2">

                    <!-- Lock icon -->
                    <div class="pointer-events-none absolute
                                inset-y-0 left-0 flex items-center
                                pl-4 text-slate-400 transition-colors
                                group-focus-within:text-aquora-600">

                        <svg class="h-[18px] w-[18px]"
                             viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.7"
                             stroke-linecap="round"
                             stroke-linejoin="round"
                             aria-hidden="true">

                            <rect x="3" y="11"
                                  width="18" height="11" rx="2"/>

                            <path d="M7 11V7a5 5 0 0 1 10 0v4"/>

                            <path d="M12 15v3"/>

                        </svg>

                    </div>

                    <input
                        id="password"
                        name="password"
                        type="password"
                        :type="visible ? 'text' : 'password'"
                        class="aq-input h-11 pl-11 pr-12"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <!-- Password visibility -->
                    <button
                        type="button"
                        @click="visible = !visible"
                        :aria-label="visible ? 'Hide password' : 'Show password'"
                        :aria-pressed="visible.toString()"
                        class="absolute inset-y-0 right-0
                               flex items-center rounded-r-lg
                               px-4 text-slate-400 transition-colors
                               hover:text-aquora-700"
                    >

                        <!-- Show password -->
                        <svg x-show="!visible"
                             class="h-[18px] w-[18px]"
                             viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.7"
                             aria-hidden="true">

                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>

                            <circle cx="12" cy="12" r="3"/>

                        </svg>

                        <!-- Hide password -->
                        <svg x-show="visible"
                             x-cloak
                             class="h-[18px] w-[18px]"
                             viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.7"
                             stroke-linecap="round"
                             aria-hidden="true">

                            <path d="m3 3 18 18"/>

                            <path d="M10.6 10.7a2 2 0 0 0 2.7 2.7"/>

                            <path d="M9 5.5A11 11 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3 3.8"/>

                            <path d="M6.3 6.3C3.5 8.4 2 12 2 12s3.5 7 10 7a10 10 0 0 0 5-1.3"/>

                        </svg>

                    </button>

                </div>

                <x-input-error
                    :messages="$errors->get('password')"
                    class="mt-2" />

            </div>

            <!-- Remember me -->
            <div>

                <label for="remember_me"
                       class="inline-flex cursor-pointer
                              items-center gap-2">

                    <input
                        id="remember_me"
                        type="checkbox"
                        name="remember"
                        class="rounded border-slate-300
                               text-aquora-700
                               focus:ring-aquora-600"
                    >

                    <span class="text-sm text-slate-600">
                        Remember me
                    </span>

                </label>

            </div>

            <!-- Sign in -->
            <button type="submit"
                    class="aq-button-primary h-11 w-full
                           shadow-md shadow-aquora-700/15">

                Sign in

            </button>

        </div>

    </form>

</x-guest-layout>
