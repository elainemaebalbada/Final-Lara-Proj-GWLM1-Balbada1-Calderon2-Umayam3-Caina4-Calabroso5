<x-app-layout>

    @php
        $temporaryPassword = session()->pull('temporary_password');
        $temporaryPasswordEmployee = session()->pull('temporary_password_employee');
    @endphp

    @push('styles')
        <style>
            @container (min-width: 540px) {
                .aq-filters.aq-filters--employees {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @container (min-width: 760px) {
                .aq-filters.aq-filters--employees {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }
            }

            @container (min-width: 1160px) {
                .aq-filters.aq-filters--employees {
                    grid-template-columns: minmax(0, 1.6fr)
                                           repeat(4, minmax(0, 1fr))
                                           auto;
                }
            }

            @container (min-width: 1050px) {
                .aq-employee-directory-table th,
                .aq-employee-directory-table td {
                    border-right: 0;
                }

                .aq-employee-directory-table th:last-child,
                .aq-employee-directory-table td:last-child {
                    border-right: 0;
                }

                .aq-employee-directory-table tbody tr,
                .aq-employee-directory-table tbody td {
                    border-bottom: 0;
                }

                .aq-employee-directory-table tbody tr:last-child {
                    border-bottom: 0;
                }
            }
        </style>
    @endpush

    <div class="space-y-4">

        {{-- Page heading --}}
        <x-page-heading
            title="Employee Management"
            description="Manage employee accounts, assignments, and access to AQUORA."
        />

        {{-- Temporary password notice --}}
        @if ($temporaryPassword)

            <div class="overflow-hidden rounded-xl border border-amber-200
                        bg-amber-50 p-4"
                 x-data="{ copied: false, visible: false }">

                <div class="flex items-start gap-3">

                    <div class="flex h-9 w-9 shrink-0 items-center
                                justify-center rounded-lg bg-amber-100
                                text-amber-700">

                        <svg
                            class="h-4 w-4"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M12 9v3m0 4h.01M10.3 3.8L2.2 17.9A1.5 1.5 0 003.5 20h17a1.5 1.5 0 001.3-2.1L13.7 3.8a1.96 1.96 0 00-3.4 0z"
                            />
                        </svg>

                    </div>

                    <div class="min-w-0 flex-1">

                        <h2 class="text-sm font-bold text-amber-900">
                            Temporary Password Generated
                        </h2>

                        <p class="mt-1 text-xs text-amber-800">
                            Employee: {{ $temporaryPasswordEmployee }}
                        </p>

                        <p class="mt-1 text-xs leading-5 text-amber-700">
                            Provide this password securely. The employee must
                            change it on their next login.
                        </p>

                    </div>

                </div>

                <div class="mt-3 flex flex-wrap items-center gap-2">

                    <input
                        :type="visible ? 'text' : 'password'"
                        value="{{ $temporaryPassword }}"
                        x-ref="temporaryPassword"
                        readonly
                        autocomplete="off"
                        class="aq-input min-w-0 flex-1 font-mono"
                    >

                    <button
                        type="button"
                        class="aq-button-secondary min-h-[42px]"
                        @click="visible = !visible"
                        x-text="visible ? 'Hide' : 'Show'"
                    >
                    </button>

                    <button
                        type="button"
                        class="aq-button-primary min-h-[42px]"
                        @click="navigator.clipboard.writeText($refs.temporaryPassword.value).then(() => copied = true).catch(() => copied = false)"
                        x-text="copied ? 'Copied!' : 'Copy Password'"
                    >
                    </button>

                </div>

            </div>

        @endif

        {{-- Unified employee directory --}}
        <section class="aq-card overflow-hidden">

            {{-- Employee directory header --}}
            <div class="flex flex-col gap-2 border-b border-slate-200
                        bg-[#cce5e0] px-4 py-3 sm:flex-row
                        sm:items-center sm:justify-between sm:px-5">

                <div>

                    <h2 class="text-sm font-semibold text-slate-900">
                        Employee Directory
                    </h2>

                    <p class="mt-0.5 text-xs text-slate-600">
                        {{ number_format($employees->total()) }} Employees
                    </p>

                </div>

                <a
                    href="{{ route('users.create') }}"
                    class="aq-button-primary !min-h-[36px]
                           !px-3 !py-2 !text-xs whitespace-nowrap"
                >

                    <svg
                        class="h-4 w-4"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2"
                        aria-hidden="true"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M12 5v14m-7-7h14"
                        />
                    </svg>

                    Add Employee

                </a>

            </div>

            {{-- Integrated search and filters --}}
            <x-compact-filters>

                <form
                    method="GET"
                    action="{{ route('users.index') }}"
                    class="aq-filters aq-filters--employees"
                >

                    {{-- Search --}}
                    <div>

                        <label for="search" class="aq-label">
                            Search
                        </label>

                        <input
                            id="search"
                            name="search"
                            type="search"
                            value="{{ request('search') }}"
                            placeholder="Employee number, name, or email"
                            class="aq-input w-full"
                        >

                    </div>

                    {{-- System Role --}}
                    <div>

                        <label for="role" class="aq-label">
                            System Role
                        </label>

                        <select
                            id="role"
                            name="role"
                            class="aq-input w-full"
                        >

                            <option value="">All Roles</option>

                            @foreach ($roles as $role)

                                <option
                                    value="{{ $role->value }}"
                                    @selected(request('role') === $role->value)
                                >
                                    {{ $role->label() }}
                                </option>

                            @endforeach

                        </select>

                    </div>

                    {{-- Account Status --}}
                    <div>

                        <label for="status" class="aq-label">
                            Account Status
                        </label>

                        <select
                            id="status"
                            name="status"
                            class="aq-input w-full"
                        >

                            <option value="">All Statuses</option>

                            @foreach ($statuses as $status)

                                <option
                                    value="{{ $status->value }}"
                                    @selected(request('status') === $status->value)
                                >
                                    {{ $status->label() }}
                                </option>

                            @endforeach

                        </select>

                    </div>

                    {{-- Sort By --}}
                    <div>

                        <label for="sort" class="aq-label">
                            Sort By
                        </label>

                        <select
                            id="sort"
                            name="sort"
                            class="aq-input w-full"
                        >

                            @foreach ($sortableColumns as $column => $label)

                                <option
                                    value="{{ $column }}"
                                    @selected($sort === $column)
                                >
                                    {{ $label }}
                                </option>

                            @endforeach

                        </select>

                    </div>

                    {{-- Sort Direction --}}
                    <div>

                        <label for="direction" class="aq-label">
                            Order
                        </label>

                        <select
                            id="direction"
                            name="direction"
                            class="aq-input w-full"
                        >

                            <option
                                value="asc"
                                @selected($direction === 'asc')
                            >
                                Ascending
                            </option>

                            <option
                                value="desc"
                                @selected($direction === 'desc')
                            >
                                Descending
                            </option>

                        </select>

                    </div>

                    {{-- Filter actions --}}
                    <div class="aq-filter-actions">

                        <button type="submit" class="aq-button-primary">
                            Apply Filters
                        </button>

                        <a
                            href="{{ route('users.index') }}"
                            class="aq-button-secondary"
                        >
                            Reset
                        </a>

                    </div>

                </form>

            </x-compact-filters>

            {{-- Employee directory table --}}
            <x-record-cards>

                <div class="overflow-x-auto">

                    <table
                        role="table"
                        class="aq-workspace-table aq-list aq-employee-directory-table
                               w-full min-w-[1050px] text-left"
                    >

                        <thead
                            role="rowgroup"
                            class="border-y border-slate-200 bg-slate-50"
                        >

                            <tr
                                role="row"
                                class="text-xs font-semibold uppercase text-slate-600"
                            >

                                <th role="columnheader" scope="col" class="px-4 py-3">
                                    Employee
                                </th>

                                <th role="columnheader" scope="col" class="px-4 py-3">
                                    Email Address
                                </th>

                                <th role="columnheader" scope="col" class="px-4 py-3">
                                    Role
                                </th>

                                <th role="columnheader" scope="col" class="px-4 py-3">
                                    Designation
                                </th>

                                <th role="columnheader" scope="col" class="px-4 py-3">
                                    Status
                                </th>

                                <th role="columnheader" scope="col" class="px-4 py-3">
                                    Last Login
                                </th>

                                <th role="columnheader" scope="col" class="px-4 py-3 text-right">
                                    Actions
                                </th>

                            </tr>

                        </thead>

                        <tbody role="rowgroup">

                            @forelse ($employees as $employee)

                                @php

                                    $employeeInitials = collect(explode(' ', trim($employee->name)))
                                        ->filter()
                                        ->take(2)
                                        ->map(fn ($part) => mb_substr($part, 0, 1))
                                        ->implode('');

                                @endphp

                                <tr role="row" class="transition hover:bg-emerald-50/30">

                                    {{-- Employee --}}
                                    <td role="cell" class="px-4 py-3">

                                        <span class="aq-field-label" aria-hidden="true">Employee</span>

                                        <div class="flex items-center gap-2.5">

                                            <div class="flex h-9 w-9 shrink-0 items-center
                                                        justify-center rounded-lg border
                                                        border-emerald-200 bg-emerald-50
                                                        text-xs font-bold text-emerald-800">

                                                {{ $employeeInitials }}

                                            </div>

                                            <div>

                                                <p class="text-[13px] font-semibold text-slate-800">
                                                    {{ $employee->name }}
                                                </p>

                                                <p class="mt-0.5 font-mono text-[10px] text-slate-500">
                                                    {{ $employee->employee_number }}
                                                </p>

                                                @if (auth()->id() === $employee->id)

                                                    <span class="text-[10px] font-semibold text-blue-600">
                                                        Your account
                                                    </span>

                                                @endif

                                            </div>

                                        </div>

                                    </td>

                                    {{-- Email Address --}}
                                    <td role="cell" class="px-4 py-3 text-xs text-slate-600">

                                        <span class="aq-field-label" aria-hidden="true">Email Address</span>

                                        {{ $employee->email }}

                                    </td>

                                    {{-- Role --}}
                                    <td role="cell" class="px-4 py-3">

                                        <span class="aq-field-label" aria-hidden="true">Role</span>

                                        <x-role-badge
                                            :role="$employee->role"
                                            :label="$employee->role?->label() ?? 'Unassigned'"
                                            class="min-w-[90px] justify-center"
                                        />

                                    </td>

                                    {{-- Designation --}}
                                    <td role="cell" class="px-4 py-3 text-xs text-slate-600">

                                        <span class="aq-field-label" aria-hidden="true">Designation</span>

                                        {{ $employee->designation?->label() ?? 'Not applicable' }}

                                    </td>

                                    {{-- Status --}}
                                    <td role="cell" class="px-4 py-3">

                                        <span class="aq-field-label" aria-hidden="true">Status</span>

                                        <div class="flex flex-col items-start gap-1.5">

                                            <x-status-badge
                                                :status="$employee->status"
                                                :label="$employee->status?->label() ?? 'Unknown'"
                                            />

                                            @if ($employee->requiresPasswordChange())

                                                <span class="text-[10px] font-medium text-amber-700">
                                                    Password change required
                                                </span>

                                            @endif

                                        </div>

                                    </td>

                                    {{-- Last Login --}}
                                    <td role="cell" class="whitespace-nowrap px-4 py-3">

                                        <span class="aq-field-label" aria-hidden="true">Last Login</span>

                                        @if ($employee->last_login_at)

                                            <p class="text-xs font-medium text-slate-600">
                                                {{ $employee->last_login_at->timezone('Asia/Manila')->format('M d, Y') }}
                                            </p>

                                            <p class="mt-0.5 text-[10px] text-slate-500">
                                                {{ $employee->last_login_at->timezone('Asia/Manila')->format('h:i A') }}
                                            </p>

                                        @else

                                            <span class="text-xs text-slate-400">
                                                Never logged in
                                            </span>

                                        @endif

                                    </td>

                                    {{-- Actions --}}
                                    <td role="cell" class="aq-record-action px-4 py-3 text-right">

                                        <a
                                            href="{{ route('users.edit', $employee) }}"
                                            class="inline-flex items-center justify-center
                                                   gap-1.5 whitespace-nowrap rounded-lg
                                                   border border-emerald-200 px-3 py-1.5
                                                   text-xs font-semibold text-emerald-800
                                                   transition hover:bg-emerald-700
                                                   hover:text-white"
                                        >

                                            Manage

                                            <svg
                                                class="h-3.5 w-3.5 shrink-0"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke="currentColor"
                                                stroke-width="2"
                                                aria-hidden="true"
                                            >
                                                <path
                                                    stroke-linecap="round"
                                                    stroke-linejoin="round"
                                                    d="M9 5l7 7-7 7"
                                                />
                                            </svg>

                                        </a>

                                    </td>

                                </tr>

                            @empty

                                <tr role="row">

                                    <td role="cell" colspan="7" class="px-4 py-7 text-center">

                                        <p class="text-sm font-semibold text-slate-700">
                                            No employees found
                                        </p>

                                        <p class="mt-1 text-xs text-slate-500">
                                            Try adjusting your search or filters.
                                        </p>

                                        <a
                                            href="{{ route('users.index') }}"
                                            class="mt-2 inline-flex text-xs font-semibold
                                                   text-emerald-700 hover:underline"
                                        >
                                            Clear Filters
                                        </a>

                                    </td>

                                </tr>

                            @endforelse

                        </tbody>

                    </table>

                </div>

            </x-record-cards>

            {{-- Pagination --}}
            @if ($employees->hasPages())

                <div class="flex flex-col gap-2 border-t border-slate-200
                            bg-slate-50/50 px-4 py-3 sm:flex-row
                            sm:items-center sm:justify-between">

                    <p class="text-xs text-slate-500">

                        Showing

                        <strong class="text-slate-700">
                            {{ $employees->firstItem() }}
                        </strong>

                        to

                        <strong class="text-slate-700">
                            {{ $employees->lastItem() }}
                        </strong>

                        of

                        <strong class="text-slate-700">
                            {{ $employees->total() }}
                        </strong>

                        employees

                    </p>

                    <div>
                        {{ $employees->links() }}
                    </div>

                </div>

            @endif

        </section>

    </div>

</x-app-layout>
