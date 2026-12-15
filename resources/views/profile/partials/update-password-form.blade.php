<section class="aq-profile-card">

    <div class="aq-profile-card-heading">

        <div class="aq-profile-icon">
            <svg xmlns="http://www.w3.org/2000/svg"
                 width="21" height="21"
                 viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.7"
                 stroke-linecap="round"
                 stroke-linejoin="round"
                 aria-hidden="true">
                <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11"/>
                <path d="m9 12 2 2 4-4"/>
            </svg>
        </div>

        <div>
            <h2 class="aq-section-title">Account Security</h2>
            <p class="mt-1 text-xs text-slate-500">
                Keep your employee account protected.
            </p>
        </div>

    </div>

    <form method="POST"
          action="{{ route('password.update') }}"
          class="aq-profile-form">

        @csrf
        @method('PUT')

        @php
            $passwordFields = [
                [
                    'name' => 'current_password',
                    'label' => 'Current Password',
                    'placeholder' => 'Enter current password',
                    'autocomplete' => 'current-password',
                ],
                [
                    'name' => 'password',
                    'label' => 'New Password',
                    'placeholder' => 'Enter new password',
                    'autocomplete' => 'new-password',
                ],
                [
                    'name' => 'password_confirmation',
                    'label' => 'Confirm Password',
                    'placeholder' => 'Confirm new password',
                    'autocomplete' => 'new-password',
                ],
            ];
        @endphp

        <div class="space-y-4">

            @foreach ($passwordFields as $field)

                <div x-data="{ visible: false }">

                    <x-input-label
                        :for="'update_password_'.$field['name']"
                        :value="$field['label']"
                    />

                    <div class="relative mt-1.5">

                        <x-text-input
                            :id="'update_password_'.$field['name']"
                            :name="$field['name']"
                            type="password"
                            x-bind:type="visible ? 'text' : 'password'"
                            class="block w-full !pr-12"
                            :placeholder="$field['placeholder']"
                            :autocomplete="$field['autocomplete']"
                            required
                        />

                        <button
                            type="button"
                            @click="visible = !visible"
                            x-bind:aria-label="visible ? 'Hide password' : 'Show password'"
                            x-bind:aria-pressed="visible.toString()"
                            class="absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-lg text-slate-400 transition hover:text-aquora-700">

                            <svg x-show="!visible"
                                 xmlns="http://www.w3.org/2000/svg"
                                 width="18" height="18"
                                 viewBox="0 0 24 24"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="1.7"
                                 stroke-linecap="round"
                                 stroke-linejoin="round"
                                 aria-hidden="true">
                                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>

                            <svg x-show="visible"
                                 x-cloak
                                 xmlns="http://www.w3.org/2000/svg"
                                 width="18" height="18"
                                 viewBox="0 0 24 24"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="1.7"
                                 stroke-linecap="round"
                                 stroke-linejoin="round"
                                 aria-hidden="true">
                                <path d="m3 3 18 18"/>
                                <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/>
                                <path d="M9.9 5.2A11 11 0 0 1 12 5c6.5 0 10 7 10 7a15 15 0 0 1-2 2.8"/>
                                <path d="M6.2 6.2C3.5 8.2 2 12 2 12s3.5 7 10 7a10 10 0 0 0 4.5-1"/>
                            </svg>

                        </button>

                    </div>

                    <x-input-error
                        class="mt-2"
                        :messages="$errors->updatePassword->get($field['name'])"
                    />

                </div>

            @endforeach

        </div>

        <div class="aq-profile-assigned">

            <h3 class="text-sm font-semibold text-aquora-900">
                Password Requirements
            </h3>

            <ul class="mt-3 space-y-2 text-xs leading-relaxed text-slate-600">

                <li class="flex items-start gap-2">
                    <span class="font-bold text-aquora-600">&bull;</span>
                    Use at least 8 characters.
                </li>

                <li class="flex items-start gap-2">
                    <span class="font-bold text-aquora-600">&bull;</span>
                    Choose a password different from your current password.
                </li>

                <li class="flex items-start gap-2">
                    <span class="font-bold text-aquora-600">&bull;</span>
                    Make sure your new password and confirmation match.
                </li>

            </ul>

            <p class="mt-3 border-t border-aquora-100 pt-3 text-xs leading-relaxed text-slate-500">
                For your security, updating your password will sign out your other active sessions.
            </p>

        </div>

        <div class="aq-profile-actions">

            @if (session('status') === 'password-updated')
                <p role="status"
                   class="mb-3 text-sm font-medium text-emerald-700">
                    Password updated successfully.
                </p>
            @endif

            <button type="submit"
                    class="aq-button-primary w-full justify-center">
                Update Password
            </button>

        </div>

    </form>

</section>
