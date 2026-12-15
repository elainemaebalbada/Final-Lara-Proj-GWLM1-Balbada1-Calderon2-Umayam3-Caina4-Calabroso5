<x-guest-layout>

    <!-- Page heading -->
    <div class="mb-8 text-center">

        <h2 class="text-2xl font-bold tracking-tight text-slate-900">
            Reset Your Password
        </h2>

        <p class="mt-3 text-sm leading-relaxed text-slate-500">
            Enter your employee email to request a password reset link.
        </p>

    </div>

    <!-- Session status -->
    @if (session('status'))

        <x-auth-session-status
            class="mb-5"
            :status="session('status')" />

    @endif

    <!-- Password reset container -->
    <form method="POST"
          action="{{ route('password.email') }}"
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

            <!-- Send reset link -->
            <button type="submit"
                    class="aq-button-primary h-11 w-full
                           shadow-md shadow-aquora-700/15">

                Send Reset Link

            </button>

            <!-- Back to sign in -->
            <div class="flex justify-center pt-1">

                <a href="{{ route('login') }}"
                   class="inline-flex items-center gap-2
                          text-sm font-medium text-aquora-700
                          transition-colors hover:text-aquora-900">

                    <svg class="h-4 w-4"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.8"
                         stroke-linecap="round"
                         stroke-linejoin="round"
                         aria-hidden="true">

                        <path d="m12 19-7-7 7-7"/>
                        <path d="M5 12h14"/>

                    </svg>

                    Back to sign in

                </a>

            </div>

        </div>

    </form>

</x-guest-layout>
