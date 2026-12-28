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
                <path d="M20 21v-2a7 7 0 0 0-7-7h-2a7 7 0 0 0-7 7v2"/>
                <circle cx="12" cy="6" r="4"/>
            </svg>
        </div>

        <div>
            <h2 class="aq-section-title">Personal Information</h2>
            <p class="mt-1 text-xs text-slate-500">
                {{ $user->isAdmin() ? 'Changes require a reason and are recorded in Audit Logs.' : 'Submit corrections for administrator review.' }}
            </p>
        </div>

    </div>

    @if ($user->isAdmin())
    <form method="POST"
          action="{{ route('profile.update') }}"
          class="aq-profile-form">

        @csrf
        @method('PATCH')

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

            <div>
                <x-input-label for="first_name" value="First Name" />

                <x-text-input
                    id="first_name"
                    name="first_name"
                    type="text"
                    class="mt-1.5 block w-full"
                    :value="old('first_name', $user->first_name)"
                    maxlength="100"
                    required
                    autocomplete="given-name"
                />

                <x-input-error
                    class="mt-2"
                    :messages="$errors->get('first_name')"
                />
            </div>

            <div>
                <x-input-label for="middle_name" value="Middle Name" />

                <x-text-input
                    id="middle_name"
                    name="middle_name"
                    type="text"
                    class="mt-1.5 block w-full"
                    :value="old('middle_name', $user->middle_name)"
                    maxlength="100"
                    placeholder="Optional"
                    autocomplete="additional-name"
                />

                <x-input-error
                    class="mt-2"
                    :messages="$errors->get('middle_name')"
                />
            </div>

            <div>
                <x-input-label for="last_name" value="Last Name" />

                <x-text-input
                    id="last_name"
                    name="last_name"
                    type="text"
                    class="mt-1.5 block w-full"
                    :value="old('last_name', $user->last_name)"
                    maxlength="100"
                    required
                    autocomplete="family-name"
                />

                <x-input-error
                    class="mt-2"
                    :messages="$errors->get('last_name')"
                />
            </div>

            <div>
                <x-input-label for="contact_number" value="Contact Number" />

                <x-text-input
                    id="contact_number"
                    name="contact_number"
                    type="tel"
                    class="mt-1.5 block w-full"
                    :value="old('contact_number', $user->contact_number)"
                    maxlength="20"
                    placeholder="09171234567 or +639171234567"
                    autocomplete="tel"
                />

                <x-input-error
                    class="mt-2"
                    :messages="$errors->get('contact_number')"
                />
            </div>

        </div>

        <div>
            <label for="profile_reason" class="aq-label">Reason for change (required)</label>
            <textarea id="profile_reason" name="reason" rows="2" maxlength="2000" required
                      class="aq-input mt-2 w-full">{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
            <x-input-error :messages="$errors->get('reason')" class="mt-2" />
        </div>
    @else
    <div class="aq-profile-form">
        <dl class="grid gap-4 sm:grid-cols-2">
            @foreach (['first_name' => 'First name', 'middle_name' => 'Middle name', 'last_name' => 'Last name', 'contact_number' => 'Contact number'] as $key => $label)
                <div>
                    <dt class="text-xs text-slate-500">{{ $label }}</dt>
                    <dd class="mt-1 break-words text-sm font-medium text-slate-800">{{ $user->{$key} ?? 'Not provided' }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

        <div class="aq-profile-assigned">

            <div class="mb-4 flex items-center justify-between gap-2">

                <h3 class="text-sm font-semibold text-aquora-900">
                    Assigned Employee Information
                </h3>

                <svg xmlns="http://www.w3.org/2000/svg"
                     width="16" height="16"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.7"
                     class="shrink-0 text-aquora-700"
                     aria-hidden="true">
                    <rect x="3" y="11" width="18" height="11" rx="2"/>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                </svg>

            </div>

            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">

                <div>
                    <dt class="text-xs text-slate-500">
                        Employee Number
                    </dt>
                    <dd class="mt-1 break-words text-sm font-medium text-slate-800">
                        {{ $user->employee_number }}
                    </dd>
                </div>

                <div>
                    <dt class="text-xs text-slate-500">
                        Assigned Role
                    </dt>
                    <dd class="mt-1 text-sm font-medium text-slate-800">
                        {{ $user->role_label }}
                    </dd>
                </div>

                <div>
                    <dt class="text-xs text-slate-500">
                        Registered Email
                    </dt>
                    <dd class="mt-1 break-all text-sm font-medium text-slate-800">
                        {{ $user->email }}
                    </dd>
                </div>

                <div>
                    <dt class="text-xs text-slate-500">
                        Account Status
                    </dt>
                    <dd class="mt-1">
                        <x-status-badge :status="$user->status" />
                    </dd>
                </div>

            </dl>

            <p class="mt-4 border-t border-aquora-100 pt-3 text-xs leading-relaxed text-slate-500">
                Contact your administrator to request changes to your assigned employee information.
            </p>

        </div>

    @if ($user->isAdmin())
        <div class="aq-profile-actions">

            @if (session('status') === 'profile-updated')
                <p role="status"
                   class="mb-3 text-sm font-medium text-emerald-700">
                    Profile updated successfully.
                </p>
            @endif

            <button type="submit"
                    class="aq-button-primary w-full justify-center">
                Save Changes
            </button>

        </div>

    </form>
    @else
        <a class="aq-button-primary w-full justify-center" href="{{ route('staff-corrections.index') }}">Request Correction</a>
    </div>
    @endif

</section>
