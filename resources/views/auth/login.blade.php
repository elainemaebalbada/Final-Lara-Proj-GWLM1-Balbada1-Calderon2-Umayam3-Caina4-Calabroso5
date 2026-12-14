<x-guest-layout>
    <div class="mb-8">
        <h2 class="text-3xl font-bold tracking-tight text-slate-900">
            Welcome back
        </h2>

        <p class="mt-2 text-sm leading-relaxed text-slate-500">
            Sign in to your AQUORA employee account.
        </p>
    </div>

    <x-auth-session-status
        class="mb-5"
        :status="session('status')" />

    <form method="POST"
          action="{{ route('login') }}"
          class="space-y-6">

        @csrf

        <div>
            <label for="email" class="aq-label">
                Email address
            </label>

            <input
                id="email"
                name="email"
                type="email"
                value="{{ old('email') }}"
                class="aq-input mt-2 py-3"
                placeholder="Enter your email"
                autocomplete="username"
                required
                autofocus
            >

            <x-input-error
                :messages="$errors->get('email')"
                class="mt-2" />
        </div>

        <div x-data="{ visible: false }">
            <label for="password" class="aq-label">
                Password
            </label>

            <div class="relative mt-2">
                <input
                    id="password"
                    name="password"
                    type="password"
                    :type="visible ? 'text' : 'password'"
                    class="aq-input py-3 pr-12"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="button"
                    @click="visible = !visible"
                    :aria-label="visible ? 'Hide password' : 'Show password'"
                    :aria-pressed="visible.toString()"
                    class="absolute inset-y-0 right-0 flex items-center
                           rounded-r-lg px-4 text-slate-400
                           hover:text-aquora-700"
                >
                    <svg x-show="!visible"
                         class="h-5 w-5"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.7"
                         aria-hidden="true">

                        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>

                    <svg x-show="visible"
                         x-cloak
                         class="h-5 w-5"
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

        <div class="flex flex-wrap items-center justify-between gap-3">

            <label for="remember_me"
                   class="inline-flex items-center gap-2">

                <input
                    id="remember_me"
                    type="checkbox"
                    name="remember"
                    class="rounded border-slate-300 text-aquora-700
                           focus:ring-aquora-600"
                >

                <span class="text-sm text-slate-600">
                    Remember me
                </span>
            </label>

            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}"
                   class="text-sm font-medium text-aquora-700
                          hover:text-aquora-900 hover:underline">

                    Forgot password?
                </a>
            @endif
        </div>

        <button type="submit"
                class="aq-button-primary w-full py-3">

            Sign in
        </button>
    </form>
</x-guest-layout>
