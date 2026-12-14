<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">
            Employee Information
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            View your assigned employee information and update
            your personal details.
        </p>
    </header>

    <div class="mt-6 grid grid-cols-1 sm:grid-cols-2 gap-4">

        <div>
            <x-input-label value="Employee Number" />
            <p class="mt-1 text-sm text-gray-700">
                {{ $user->employee_number }}
            </p>
        </div>

        <div>
            <x-input-label value="Assigned Role" />
            <p class="mt-1 text-sm text-gray-700">
                {{ $user->role_label }}
            </p>
        </div>

        <div>
            <x-input-label value="Registered Email" />
            <p class="mt-1 text-sm text-gray-700 break-all">
                {{ $user->email }}
            </p>
        </div>

        <div>
            <x-input-label value="Account Status" />
            <p class="mt-1 text-sm font-medium text-green-700">
                {{ $user->status->label() }}
            </p>
        </div>

    </div>

    <p class="mt-4 text-xs text-gray-500">
        Contact your administrator to request changes to your
        assigned employee information.
    </p>

    <form method="POST"
          action="{{ route('profile.update') }}"
          class="mt-6 space-y-6">

        @csrf
        @method('PATCH')

        <div>
            <x-input-label for="first_name" value="First Name" />

            <x-text-input id="first_name"
                name="first_name"
                type="text"
                class="mt-1 block w-full"
                :value="old('first_name', $user->first_name)"
                maxlength="100"
                required
                autocomplete="given-name" />

            <x-input-error
                class="mt-2"
                :messages="$errors->get('first_name')" />
        </div>

        <div>
            <x-input-label for="middle_name"
                value="Middle Name (Optional)" />

            <x-text-input id="middle_name"
                name="middle_name"
                type="text"
                class="mt-1 block w-full"
                :value="old('middle_name', $user->middle_name)"
                maxlength="100"
                autocomplete="additional-name" />

            <x-input-error
                class="mt-2"
                :messages="$errors->get('middle_name')" />
        </div>

        <div>
            <x-input-label for="last_name" value="Last Name" />

            <x-text-input id="last_name"
                name="last_name"
                type="text"
                class="mt-1 block w-full"
                :value="old('last_name', $user->last_name)"
                maxlength="100"
                required
                autocomplete="family-name" />

            <x-input-error
                class="mt-2"
                :messages="$errors->get('last_name')" />
        </div>

        <div>
            <x-input-label for="contact_number"
                value="Contact Number (Optional)" />

            <x-text-input id="contact_number"
                name="contact_number"
                type="tel"
                class="mt-1 block w-full"
                :value="old('contact_number', $user->contact_number)"
                maxlength="20"
                autocomplete="tel" />

            <x-input-error
                class="mt-2"
                :messages="$errors->get('contact_number')" />
        </div>

        <div class="flex items-center gap-4">

            <x-primary-button>
                Save Changes
            </x-primary-button>

            @if (session('status') === 'profile-updated')
                <p x-data="{ show: true }"
                   x-show="show"
                   x-transition
                   x-init="setTimeout(() => show = false, 2000)"
                   class="text-sm text-green-700">
                    Profile updated successfully.
                </p>
            @endif

        </div>
    </form>
</section>
