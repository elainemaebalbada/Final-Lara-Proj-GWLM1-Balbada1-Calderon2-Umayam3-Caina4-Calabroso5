<x-guest-layout>
    <div class="mb-8">
        <h2 class="text-3xl font-bold tracking-tight text-slate-900">
            Forgot password?
        </h2>

        <p class="mt-3 text-sm leading-relaxed text-slate-500">
            Enter your registered employee email address to request
            a password reset link.
        </p>
    </div>

    <x-auth-session-status
        class="mb-5"
        :status="session('status')" />

    <form method="POST"
          action="{{ route('password.email') }}"
          class="space-y-6">

        @csrf

        <div>
            <x-input-label for="email" value="Email address" />

            <x-text-input
                id="email"
                class="mt-2 py-3"
                type="email"
                name="email"
                :value="old('email')"
                placeholder="Enter your registered email"
                required
                autofocus
                autocomplete="username"
            />

            <x-input-error
                :messages="$errors->get('email')"
                class="mt-2" />
        </div>

        <x-primary-button class="w-full py-3">
            Send password reset link
        </x-primary-button>

        <div class="text-center">
            <a href="{{ route('login') }}"
               class="text-sm font-medium text-aquora-700
                      hover:underline">
                Back to sign in
            </a>
        </div>
    </form>
</x-guest-layout>
