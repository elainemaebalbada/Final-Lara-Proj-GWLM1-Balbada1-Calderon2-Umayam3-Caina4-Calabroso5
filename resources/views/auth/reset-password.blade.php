<x-guest-layout>
    <div class="mb-8">
        <h2 class="text-3xl font-bold tracking-tight text-slate-900">
            Reset password
        </h2>

        <p class="mt-3 text-sm leading-relaxed text-slate-500">
            Create a new password containing at least eight characters.
        </p>
    </div>

    <form method="POST"
          action="{{ route('password.store') }}"
          class="space-y-6">

        @csrf

        <input
            type="hidden"
            name="token"
            value="{{ $request->route('token') }}"
        >

        <div>
            <x-input-label for="email" value="Email address" />

            <x-text-input
                id="email"
                class="mt-2 py-3"
                type="email"
                name="email"
                :value="old('email', $request->email)"
                required
                autofocus
                autocomplete="username"
            />

            <x-input-error
                :messages="$errors->get('email')"
                class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" value="New password" />

            <x-text-input
                id="password"
                class="mt-2 py-3"
                type="password"
                name="password"
                minlength="8"
                required
                autocomplete="new-password"
            />

            <x-input-error
                :messages="$errors->get('password')"
                class="mt-2" />
        </div>

        <div>
            <x-input-label
                for="password_confirmation"
                value="Confirm new password"
            />

            <x-text-input
                id="password_confirmation"
                class="mt-2 py-3"
                type="password"
                name="password_confirmation"
                minlength="8"
                required
                autocomplete="new-password"
            />

            <x-input-error
                :messages="$errors->get('password_confirmation')"
                class="mt-2" />
        </div>

        <x-primary-button class="w-full py-3">
            Reset password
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
