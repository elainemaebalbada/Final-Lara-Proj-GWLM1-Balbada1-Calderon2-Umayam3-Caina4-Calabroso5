
<x-app-layout>
    <div class="space-y-5">

        {{-- PAGE HEADER --}}
        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
            <div>
                <h1 class="text-xl font-bold tracking-tight text-slate-900">
                    Add Employee
                </h1>
                <p class="mt-1 text-xs text-slate-500">
                    Create an employee account and assign the appropriate system access.
                </p>
            </div>

            <a href="{{ route('users.index') }}"
               class="aq-button-secondary inline-flex items-center justify-center gap-2 text-xs">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                </svg>
                Back to Employee Directory
            </a>
        </div>

        {{-- VALIDATION ERRORS --}}
        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 p-4">
                <p class="text-sm font-semibold text-red-800">
                    Please correct the following errors:
                </p>

                <ul class="mt-2 list-disc space-y-1 pl-5 text-xs text-red-700">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST"
              action="{{ route('users.store') }}"
              class="space-y-5"
              x-data="{ role: @js(old('role', 'STAFF')), submitting: false }"
              @submit="submitting = true">

            @csrf

            {{-- PERSONAL INFORMATION --}}
            <section class="aq-card overflow-hidden">

                <div class="border-b border-slate-100 px-5 py-4">
                    <h2 class="text-sm font-bold text-slate-800">
                        Personal Information
                    </h2>
                    <p class="mt-1 text-xs text-slate-500">
                        Enter the employee's official personal and contact information.
                    </p>
                </div>

                <div class="space-y-4 p-5">

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">

                        {{-- FIRST NAME --}}
                        <div>
                            <label for="first_name" class="aq-label mb-1.5 block text-xs">
                                First Name <span class="text-red-600">*</span>
                            </label>

                            <input
                                id="first_name"
                                name="first_name"
                                type="text"
                                value="{{ old('first_name') }}"
                                maxlength="100"
                                autocomplete="given-name"
                                class="aq-input w-full text-xs"
                                required
                            >

                            @error('first_name')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- MIDDLE NAME --}}
                        <div>
                            <label for="middle_name" class="aq-label mb-1.5 block text-xs">
                                Middle Name
                            </label>

                            <input
                                id="middle_name"
                                name="middle_name"
                                type="text"
                                value="{{ old('middle_name') }}"
                                maxlength="100"
                                autocomplete="additional-name"
                                class="aq-input w-full text-xs"
                            >

                            @error('middle_name')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- LAST NAME --}}
                        <div>
                            <label for="last_name" class="aq-label mb-1.5 block text-xs">
                                Last Name <span class="text-red-600">*</span>
                            </label>

                            <input
                                id="last_name"
                                name="last_name"
                                type="text"
                                value="{{ old('last_name') }}"
                                maxlength="100"
                                autocomplete="family-name"
                                class="aq-input w-full text-xs"
                                required
                            >

                            @error('last_name')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                    </div>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">

                        {{-- EMAIL --}}
                        <div>
                            <label for="email" class="aq-label mb-1.5 block text-xs">
                                Email Address <span class="text-red-600">*</span>
                            </label>

                            <input
                                id="email"
                                name="email"
                                type="email"
                                value="{{ old('email') }}"
                                maxlength="255"
                                autocomplete="off"
                                class="aq-input w-full text-xs"
                                placeholder="employee@example.com"
                                required
                            >

                            <p class="mt-1.5 text-[11px] text-slate-500">
                                This email address will be used to sign in to AQUORA.
                            </p>

                            @error('email')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- CONTACT NUMBER --}}
                        <div>
                            <label for="contact_number" class="aq-label mb-1.5 block text-xs">
                                Contact Number
                            </label>

                            <input
                                id="contact_number"
                                name="contact_number"
                                type="tel"
                                value="{{ old('contact_number') }}"
                                maxlength="20"
                                autocomplete="tel"
                                class="aq-input w-full text-xs"
                                placeholder="09171234567 or +639171234567"
                            >

                            @error('contact_number')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                    </div>
                </div>
            </section>

            {{-- ROLE AND DESIGNATION --}}
            <section class="aq-card overflow-hidden">

                <div class="border-b border-slate-100 px-5 py-4">
                    <h2 class="text-sm font-bold text-slate-800">
                        Role and Designation
                    </h2>
                    <p class="mt-1 text-xs text-slate-500">
                        Determine which system functions the employee may access.
                    </p>
                </div>

                <div class="space-y-4 p-5">

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">

                        {{-- SYSTEM ROLE --}}
                        <div>
                            <label for="role" class="aq-label mb-1.5 block text-xs">
                                System Role <span class="text-red-600">*</span>
                            </label>

                            <select
                                id="role"
                                name="role"
                                x-model="role"
                                class="aq-input w-full text-xs"
                                required
                            >
                                @foreach ($roles as $availableRole)
                                    <option
                                        value="{{ $availableRole->value }}"
                                        @selected(old('role', 'STAFF') === $availableRole->value)
                                    >
                                        {{ $availableRole->label() }}
                                    </option>
                                @endforeach
                            </select>

                            @error('role')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- STAFF DESIGNATION --}}
                        <div x-show="role === 'STAFF'">

                            <label for="designation" class="aq-label mb-1.5 block text-xs">
                                Staff Designation <span class="text-red-600">*</span>
                            </label>

                            <select
                                id="designation"
                                name="designation"
                                class="aq-input w-full text-xs"
                                :disabled="role !== 'STAFF'"
                                :required="role === 'STAFF'"
                            >
                                <option value="">Select a designation</option>

                                @foreach ($designations as $designation)
                                    <option
                                        value="{{ $designation->value }}"
                                        @selected(old('designation') === $designation->value)
                                    >
                                        {{ $designation->label() }}
                                    </option>
                                @endforeach
                            </select>

                            @error('designation')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror

                        </div>

                    </div>

                    {{-- ROLE DESCRIPTION --}}
                    <div class="rounded-lg border border-slate-100 bg-slate-50 p-4">

                        <div x-show="role === 'ADMIN'">
                            <p class="text-xs font-semibold text-slate-800">
                                Administrator
                            </p>
                            <p class="mt-1 text-xs leading-5 text-slate-600">
                                Administrative access to authorized management,
                                configuration, and oversight functions.
                                Administrators do not require a staff designation.
                            </p>
                        </div>

                        <div x-show="role === 'STAFF'">
                            <p class="text-xs font-semibold text-slate-800">
                                Staff
                            </p>
                            <p class="mt-1 text-xs leading-5 text-slate-600">
                                Access is restricted according to the assigned
                                Collector, Treasurer, or Meter Reader designation.
                            </p>
                        </div>

                    </div>

                </div>
            </section>

            {{-- ACCOUNT INFORMATION --}}
            <section class="aq-card overflow-hidden">

                <div class="border-b border-slate-100 px-5 py-4">
                    <h2 class="text-sm font-bold text-slate-800">
                        Account Information
                    </h2>
                    <p class="mt-1 text-xs text-slate-500">
                        The following account details are managed automatically by AQUORA.
                    </p>
                </div>

                <div class="space-y-4 p-5">

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                        {{-- EMPLOYEE NUMBER --}}
                        <div
                            class="flex min-h-[82px] flex-col justify-center rounded-lg border border-slate-200"
                            style="padding: 16px 18px;"
                        >
                            <p class="text-[11px] font-medium text-slate-500">
                                Employee Number
                            </p>
                            <p class="mt-2 text-xs font-semibold leading-5 text-slate-800">
                                Automatically generated
                            </p>
                        </div>

                        {{-- ACCOUNT STATUS --}}
                        <div
                            class="flex min-h-[82px] flex-col justify-center rounded-lg border border-slate-200"
                            style="padding: 16px 18px;"
                        >
                            <p class="text-[11px] font-medium text-slate-500">
                                Initial Account Status
                            </p>
                            <div class="mt-2">
                                <span class="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1.5 text-[11px] font-semibold leading-none text-emerald-700">
                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                    Active
                                </span>
                            </div>
                        </div>

                        {{-- INITIAL PASSWORD --}}
                        <div
                            class="flex min-h-[82px] flex-col justify-center rounded-lg border border-slate-200"
                            style="padding: 16px 18px;"
                        >
                            <p class="text-[11px] font-medium text-slate-500">
                                Initial Password
                            </p>
                            <p class="mt-2 text-xs font-semibold leading-5 text-slate-800">
                                Secure temporary password
                            </p>
                        </div>

                        {{-- FIRST LOGIN --}}
                        <div
                            class="flex min-h-[82px] flex-col justify-center rounded-lg border border-slate-200"
                            style="padding: 16px 18px;"
                        >
                            <p class="text-[11px] font-medium text-slate-500">
                                First Login Requirement
                            </p>
                            <p class="mt-2 text-xs font-semibold leading-5 text-slate-800">
                                Mandatory password change
                            </p>
                        </div>

                    </div>

                    {{-- PASSWORD NOTICE --}}
                    <div class="rounded-lg border border-amber-200 bg-amber-50 p-4">

                        <div class="flex items-start gap-3">
                            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-700">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3m0 4h.01M10.3 3.8L2.2 17.9A1.5 1.5 0 003.5 20h17a1.5 1.5 0 001.3-2.1L13.7 3.8a1.96 1.96 0 00-3.4 0z"/>
                                </svg>
                            </div>

                            <div>
                                <p class="text-xs font-semibold text-amber-900">
                                    Temporary Password Notice
                                </p>
                                <p class="mt-1 text-xs leading-5 text-amber-800">
                                    After creating the employee account, AQUORA will
                                    display the generated temporary password.
                                    Provide it securely to the employee.
                                    The employee must change this password upon their next login.
                                </p>
                            </div>
                        </div>

                    </div>

                </div>
            </section>

            {{-- FORM ACTIONS --}}
            <div class="flex flex-wrap items-center justify-end gap-2">

                <a href="{{ route('users.index') }}"
                   class="aq-button-secondary inline-flex items-center justify-center !px-4 !py-2.5 text-xs">
                    Cancel
                </a>

                <button
                    type="submit"
                    class="aq-button-primary inline-flex items-center justify-center gap-2 !px-4 !py-2.5 text-xs disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="submitting"
                >
                    <svg x-show="!submitting" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/>
                    </svg>

                    <svg x-show="submitting" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10" stroke-opacity=".25"/>
                        <path d="M22 12a10 10 0 00-10-10"/>
                    </svg>

                    <span x-text="submitting ? 'Creating Employee...' : 'Create Employee'">
                        Create Employee
                    </span>
                </button>

            </div>

        </form>
    </div>
</x-app-layout>
