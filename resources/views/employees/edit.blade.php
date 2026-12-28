<x-app-layout>
    @php
        $isOwnAccount = auth()->id() === $employee->id;
        $roles = \App\Enums\UserRole::cases();
        $designations = \App\Enums\StaffDesignation::cases();
        $temporaryPassword = session()->pull('temporary_password');
        $temporaryPasswordEmployee = session()->pull('temporary_password_employee');
    @endphp

    <div class="aq-employee-manage">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="aq-page-title">Manage Employee</h1>
                <p class="mt-1 text-sm text-slate-500">Update employee information, assignments, and account access.</p>
            </div>
            <a href="{{ route('users.index') }}"
               class="aq-button-secondary inline-flex items-center justify-center gap-2 min-h-[42px]">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                </svg>
                Back to Employee Directory
            </a>
        </div>

        @if ($temporaryPassword && $temporaryPasswordEmployee === $employee->employee_number)
            <section class="rounded-lg border border-amber-200 bg-amber-50 p-4"
                     x-data="{ visible: false, copied: false }">
                <div class="flex items-start gap-3">
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-700">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3m0 4h.01M10.3 3.8L2.2 17.9A1.5 1.5 0 003.5 20h17a1.5 1.5 0 001.3-2.1L13.7 3.8a1.96 1.96 0 00-3.4 0z"/>
                        </svg>
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold text-amber-900">Temporary Password Generated</p>
                        <p class="mt-1 text-xs leading-5 text-amber-800">
                            Employee: {{ $temporaryPasswordEmployee }}
                        </p>
                        <p class="mt-1 text-xs leading-5 text-amber-800">
                            Provide this temporary password securely to the employee. The employee must change it upon their next login.
                            This notification will not appear on subsequent requests.
                        </p>

                        <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                            <input :type="visible ? 'text' : 'password'" value="{{ $temporaryPassword }}"
                                   x-ref="temporaryPassword" readonly autocomplete="off"
                                   class="aq-input w-full max-w-md font-mono">
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button"
                                        class="aq-button-secondary inline-flex items-center justify-center !px-4 !py-2.5 min-h-[42px]"
                                        @click="visible = !visible"
                                        x-text="visible ? 'Hide' : 'Show'"></button>
                                <button type="button"
                                        class="aq-button-secondary inline-flex items-center justify-center !px-4 !py-2.5 min-h-[42px]"
                                        @click="navigator.clipboard.writeText($refs.temporaryPassword.value).then(() => copied = true).catch(() => copied = false)"
                                        x-text="copied ? 'Copied' : 'Copy Password'"></button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        @endif

        {{-- Employee account summary --}}
        <section class="aq-card aq-manage-summary">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <p class="text-xs font-medium tracking-wide text-slate-500">{{ $employee->employee_number }}</p>
                    <h2 class="mt-1 text-sm font-semibold leading-5 text-slate-900">{{ $employee->name }}</h2>
                    <p class="mt-1 break-all text-xs leading-5 text-slate-500">{{ $employee->email }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <x-status-badge :status="$employee->status" :label="$employee->status?->label() ?? 'Unknown'" />
                    @if ($isOwnAccount)
                        <span class="inline-flex items-center rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">Your Account</span>
                    @endif
                </div>
            </div>

            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div class="min-w-0 rounded-lg border border-slate-200 bg-white p-4">
                    <p class="text-[11px] font-medium text-slate-500">System Role</p>
                    <p class="mt-1.5 text-xs font-semibold leading-5 text-slate-800">{{ $employee->role?->label() ?? 'Unassigned' }}</p>
                </div>
                <div class="min-w-0 rounded-lg border border-slate-200 bg-white p-4">
                    <p class="text-[11px] font-medium text-slate-500">Staff Designation</p>
                    <p class="mt-1.5 text-xs font-semibold leading-5 text-slate-800">{{ $employee->designation?->label() ?? 'Not applicable' }}</p>
                </div>
                <div class="min-w-0 rounded-lg border border-slate-200 bg-white p-4">
                    <p class="text-[11px] font-medium text-slate-500">Password Status</p>
                    <p class="mt-1.5 text-xs font-semibold leading-5 text-slate-800">
                        {{ $employee->requiresPasswordChange() ? 'Change required' : 'Password updated' }}
                    </p>
                </div>
                <div class="min-w-0 rounded-lg border border-slate-200 bg-white p-4">
                    <p class="text-[11px] font-medium text-slate-500">Last Login</p>
                    <p class="mt-1.5 text-xs font-semibold leading-5 text-slate-800">
                        {{ $employee->last_login_at ? $employee->last_login_at->timezone('Asia/Manila')->format('M d, Y h:i A') : 'Never logged in' }}
                    </p>
                </div>
            </div>
        </section>

        {{-- Personal information --}}
        <section class="aq-card aq-manage-panel overflow-hidden">
            <div class="border-b border-slate-200 px-4 py-3 sm:px-5 aq-manage-panel-heading">
                <h2 class="text-base font-semibold text-slate-900">Personal Information</h2>
                <p class="mt-1 text-xs leading-5 text-slate-500">Update the employee's official personal and contact details.</p>
            </div>

            <form method="POST" action="{{ route('users.update', $employee) }}" class="aq-employee-form">
                @csrf
                @method('PATCH')

                <div>
                    <label for="employee_number" class="aq-label mb-1.5 block">Employee Number</label>
                    <input id="employee_number" type="text" value="{{ $employee->employee_number }}" readonly
                           class="aq-input w-full max-w-sm bg-slate-50">
                    <p class="mt-1.5 text-xs text-slate-500">Employee numbers are permanent and cannot be changed.</p>
                </div>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <div>
                        <label for="first_name" class="aq-label mb-1.5 block">First Name <span class="text-red-600">*</span></label>
                        <input id="first_name" name="first_name" type="text"
                               value="{{ old('first_name', $employee->first_name) }}" maxlength="100"
                               class="aq-input w-full" required>
                        @error('first_name') <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="middle_name" class="aq-label mb-1.5 block">Middle Name</label>
                        <input id="middle_name" name="middle_name" type="text"
                               value="{{ old('middle_name', $employee->middle_name) }}" maxlength="100"
                               class="aq-input w-full">
                        @error('middle_name') <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="last_name" class="aq-label mb-1.5 block">Last Name <span class="text-red-600">*</span></label>
                        <input id="last_name" name="last_name" type="text"
                               value="{{ old('last_name', $employee->last_name) }}" maxlength="100"
                               class="aq-input w-full" required>
                        @error('last_name') <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label for="email" class="aq-label mb-1.5 block">Email Address <span class="text-red-600">*</span></label>
                        <input id="email" name="email" type="email" value="{{ old('email', $employee->email) }}"
                               maxlength="255" class="aq-input w-full" required>
                        <p class="mt-1.5 text-xs leading-5 text-slate-500">
                            Changing the email invalidates existing password reset tokens and employee database sessions.
                        </p>
                        @error('email') <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="contact_number" class="aq-label mb-1.5 block">Contact Number</label>
                        <input id="contact_number" name="contact_number" type="tel"
                               value="{{ old('contact_number', $employee->contact_number) }}" maxlength="20" placeholder="09171234567 or +639171234567"
                               class="aq-input w-full">
                        @error('contact_number') <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div>
                    <label for="personal_reason" class="aq-label mb-1.5 block">Reason for personal information change (required)</label>
                    <textarea id="personal_reason" name="reason" required maxlength="2000" rows="2"
                              class="aq-input w-full"></textarea>
                    @error('reason') <p class="text-xs text-red-700">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end border-t border-slate-100 pt-4">
                    <button type="submit" class="aq-button-primary min-h-[42px]">Save Personal Information</button>
                </div>
            </form>
        </section>

        {{-- Role and designation management --}}
        <section class="aq-card aq-manage-panel overflow-hidden">
            <div class="border-b border-slate-200 px-4 py-3 sm:px-5 aq-manage-panel-heading">
                <h2 class="text-base font-semibold text-slate-900">Role and Designation</h2>
                <p class="mt-1 text-xs leading-5 text-slate-500">Manage the employee's authorized system responsibilities.</p>
            </div>

            @if ($isOwnAccount)
                <div class="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-4 text-xs leading-5 text-blue-800">
                    You cannot modify your own role or designation. Another authorized administrator must perform this action.
                </div>
            @else
                <form method="POST" action="{{ route('users.role.update', $employee) }}" class="aq-employee-form"
                      x-data="{ role: @js(old('role', $employee->role?->value ?? 'STAFF')) }"
                      @submit="if (!window.confirm('Confirm the employee role and designation change?')) $event.preventDefault()">
                    @csrf
                    @method('PATCH')

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div>
                            <label for="role" class="aq-label mb-1.5 block">System Role</label>
                            <select id="role" name="role" x-model="role" class="aq-input w-full" required>
                                @foreach ($roles as $availableRole)
                                    <option value="{{ $availableRole->value }}"
                                            @selected(old('role', $employee->role?->value) === $availableRole->value)>
                                        {{ $availableRole->label() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div x-show="role === 'STAFF'" x-cloak>
                            <label for="designation" class="aq-label mb-1.5 block">Staff Designation</label>
                            <select id="designation" name="designation" class="aq-input w-full"
                                    :disabled="role !== 'STAFF'" :required="role === 'STAFF'">
                                <option value="">Select a designation</option>
                                @foreach ($designations as $designation)
                                    <option value="{{ $designation->value }}"
                                            @selected(old('designation', $employee->designation?->value) === $designation->value)>
                                        {{ $designation->label() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="role_reason" class="aq-label mb-1.5 block">Reason for Assignment Change <span class="text-red-600">*</span></label>
                        <textarea id="role_reason" name="reason" rows="3" maxlength="2000"
                                  class="aq-input w-full"
                                  placeholder="Explain why this assignment must be changed." required></textarea>
                    </div>

                    <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-xs leading-5 text-amber-800">
                        Changing an employee's assignment affects their authorized system access and invalidates their existing database sessions.
                        The action will be recorded in the activity log.
                    </div>

                    <div class="flex justify-end border-t border-slate-100 pt-4">
                        <button type="submit" class="aq-button-primary min-h-[42px]">Update Assignment</button>
                    </div>
                </form>
            @endif
        </section>

        <div class="aq-manage-security-grid">
            {{-- Account status management --}}
            <section class="aq-card aq-manage-panel overflow-hidden">
            <div class="border-b border-slate-200 px-4 py-3 sm:px-5 aq-manage-panel-heading">
                    <h2 class="text-base font-semibold text-slate-900">Account Status</h2>
                    <p class="mt-1 text-xs leading-5 text-slate-500">Control whether the employee may access AQUORA.</p>
            </div>

                @if ($isOwnAccount)
                    <div class="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-4 text-xs leading-5 text-blue-800">
                        You cannot deactivate your own account.
                    </div>
                @else
                    <form method="POST"
                          action="{{ $employee->isActive() ? route('users.deactivate', $employee) : route('users.activate', $employee) }}"
                          class="aq-employee-form" x-data
                          @submit="if (!window.confirm('Confirm this employee account status change?')) $event.preventDefault()">
                        @csrf
                        @method('PATCH')

                        @if ($employee->isActive())
                            <div class="rounded-lg border border-red-200 bg-red-50 p-4">
                                <p class="text-xs font-semibold text-red-800">Deactivate Employee Account</p>
                                <p class="mt-1 text-xs leading-5 text-red-700">
                                    The employee will no longer be permitted to sign in. Existing database sessions will be invalidated.
                                    Historical records will be preserved.
                                </p>
                            </div>
                        @else
                            <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-4">
                                <p class="text-xs font-semibold text-emerald-800">Reactivate Employee Account</p>
                                <p class="mt-1 text-xs leading-5 text-emerald-700">
                                    Restore account access according to the employee's existing role and designation.
                                </p>
                            </div>
                        @endif

                        <div>
                            <label for="status_reason" class="aq-label mb-1.5 block">Reason for Status Change <span class="text-red-600">*</span></label>
                            <textarea id="status_reason" name="reason" rows="3" maxlength="2000"
                                      class="aq-input w-full"
                                      placeholder="Explain why the account status must be changed." required></textarea>
                        </div>

                        <div class="flex justify-end border-t border-slate-100 pt-4">
                            @if ($employee->isActive())
                                <button type="submit" class="aq-button-danger min-h-[42px]">Deactivate Account</button>
                            @else
                                <button type="submit" class="aq-button-primary min-h-[42px]">Activate Account</button>
                            @endif
                        </div>
                    </form>
                @endif
            </section>

            {{-- Password administration --}}
            <section class="aq-card aq-manage-panel overflow-hidden">
            <div class="border-b border-slate-200 px-4 py-3 sm:px-5 aq-manage-panel-heading">
                    <h2 class="text-base font-semibold text-slate-900">Password Administration</h2>
                    <p class="mt-1 text-xs leading-5 text-slate-500">
                        Issue a new temporary password when an employee requires account recovery.
                    </p>
            </div>

                @if ($isOwnAccount)
                    <div class="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-4 text-xs leading-5 text-blue-800">
                        <p>Use your personal account settings to change your own password.</p>
                        <a href="{{ route('profile.edit') }}"
                           class="mt-3 inline-flex text-xs font-semibold underline underline-offset-2">
                            Open Account Settings
                        </a>
                    </div>
                @elseif (! $employee->isActive())
                    <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-4 text-xs leading-5 text-amber-800">
                        Reactivate this employee account before issuing a new temporary password.
                    </div>
                @else
                    <form method="POST" action="{{ route('users.reset-password', $employee) }}"
                          class="aq-employee-form" x-data="{ submitting: false }"
                          @submit="if (!window.confirm('Reset this employee password? The current password will become invalid.')) { $event.preventDefault() } else { submitting = true }">
                        @csrf

                        <div class="rounded-lg border border-amber-200 bg-amber-50 p-4">
                            <p class="text-xs font-semibold text-amber-900">Password Reset Notice</p>
                            <p class="mt-1 text-xs leading-5 text-amber-800">
                                AQUORA will generate a new temporary password, invalidate the previous password, revoke existing database sessions,
                                and require the employee to change their password upon their next login.
                            </p>
                        </div>

                        <div>
                            <label for="password_reason" class="aq-label mb-1.5 block">Reason for Password Reset <span class="text-red-600">*</span></label>
                            <textarea id="password_reason" name="reason" rows="3" maxlength="2000"
                                      class="aq-input w-full"
                                      placeholder="Explain why a new temporary password is required." required></textarea>
                        </div>

                        <div class="flex justify-end border-t border-slate-100 pt-4">
                            <button type="submit"
                                    class="aq-button-danger disabled:cursor-not-allowed disabled:opacity-50 min-h-[42px]"
                                    :disabled="submitting">
                                <span x-text="submitting ? 'Resetting Password...' : 'Generate Temporary Password'">
                                    Generate Temporary Password
                                </span>
                            </button>
                        </div>
                    </form>
                @endif
            </section>
        </div>

        {{-- Historical record protection --}}
        <div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
            <p class="text-xs font-semibold text-slate-800">Employee Record Protection</p>
            <p class="mt-1 text-xs leading-5 text-slate-600">
                Employee accounts cannot be permanently deleted. Account deactivation preserves historical transactions,
                employee references, and activity logs.
            </p>
        </div>

        <div class="flex justify-end">
            <a href="{{ route('users.index') }}" class="aq-button-secondary min-h-[42px]">Return to Employee Directory</a>
        </div>
    </div>
</x-app-layout>
