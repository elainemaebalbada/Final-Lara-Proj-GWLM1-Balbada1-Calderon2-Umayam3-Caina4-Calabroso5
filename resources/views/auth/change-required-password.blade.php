<x-guest-layout>
    <div class="mb-6">
        <h1 class="text-xl font-semibold text-gray-900">
            Change Temporary Password
        </h1>

        <p class="mt-2 text-sm text-gray-600">
            Welcome to AQUORA. You must replace your temporary
            password before accessing the system.
        </p>
    </div>

    <form method="POST"
          action="{{ route('password.change.required.store') }}">
        @csrf

        <div>
            <x-input-label for="current_password"
                value="Temporary Password" />

            <x-text-input id="current_password"
                name="current_password"
                type="password"
                class="block mt-1 w-full"
                autocomplete="current-password"
                required autofocus />

            <x-input-error
                :messages="$errors->get('current_password')"
                class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="password"
                value="New Password" />

            <x-text-input id="password"
                name="password"
                type="password"
                class="block mt-1 w-full"
                autocomplete="new-password"
                required />

            <p class="mt-1 text-xs text-gray-500">
                Use at least eight characters.
            </p>

            <x-input-error
                :messages="$errors->get('password')"
                class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="password_confirmation"
                value="Confirm New Password" />

            <x-text-input id="password_confirmation"
                name="password_confirmation"
                type="password"
                class="block mt-1 w-full"
                autocomplete="new-password"
                required />
        </div>

        <div class="mt-6">
            <x-primary-button class="w-full justify-center">
                Change Password
            </x-primary-button>
        </div>
    </form>

    <form method="POST"
          action="{{ route('logout') }}"
          class="mt-4 text-center">
        @csrf

        <button type="submit"
                class="text-sm text-gray-600 underline">
            Log out
        </button>
    </form>
</x-guest-layout>
