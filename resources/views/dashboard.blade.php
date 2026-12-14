<x-app-layout>
    <x-slot name="header">
        <x-page-heading
            title="Dashboard"
            :description="'Welcome back, '.$employee->first_name.'.'"
        >
            <x-slot name="actions">
                <x-status-badge
                    :status="$employee->status"
                    label="Active Account"
                />
            </x-slot>
        </x-page-heading>
    </x-slot>

    <div class="space-y-6">

        <section class="relative overflow-hidden rounded-xl
                        bg-aquora-900 p-6 text-white sm:p-8">

            <div class="relative z-10">
                <p class="text-xs font-semibold uppercase
                          tracking-widest text-aquora-300">
                    {{ $employee->role_label }} Workspace
                </p>

                <h2 class="mt-3 text-2xl font-bold">
                    Community water services
                </h2>

                <p class="mt-2 max-w-xl text-sm leading-relaxed
                          text-aquora-100">
                    @if ($employee->isAdmin())
                        Monitor employee accounts and oversee
                        AQUORA's water service operations.
                    @elseif ($employee->isCollector())
                        Manage payment recording, receipts and
                        daily collection responsibilities.
                    @elseif ($employee->isTreasurer())
                        Monitor billing, financial records and
                        collection reconciliation.
                    @else
                        Manage meter readings and monitor
                        water consumption records.
                    @endif
                </p>
            </div>

            <div aria-hidden="true"
                 class="absolute -bottom-20 -right-12 h-64 w-64
                        rounded-full border border-aquora-700">
            </div>
        </section>

        <div class="grid grid-cols-1 gap-4
                    sm:grid-cols-2 xl:grid-cols-4">

            @foreach ($statistics as $statistic)
                <x-stat-card
                    :label="$statistic['label']"
                    :value="$statistic['value']"
                    :description="$statistic['description']"
                />
            @endforeach
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">

            <x-card
                class="xl:col-span-2"
                :title="$employee->isAdmin()
                    ? 'Active Employee Distribution'
                    : 'Operational Overview'"
                :description="$employee->isAdmin()
                    ? 'Active accounts by employee designation'
                    : 'Your operational statistics will appear here'"
            >
                @if ($employeeDistribution !== null)
                    @if (array_sum($employeeDistribution['values']) > 0)
                        <div class="relative h-72">
                            <canvas
                                id="employee-distribution-chart"
                                data-labels="{{ json_encode($employeeDistribution['labels']) }}"
                                data-values="{{ json_encode($employeeDistribution['values']) }}"
                                role="img"
                                aria-label="Active employee distribution chart"
                            ></canvas>
                        </div>

                        <div class="mt-4 grid grid-cols-2 gap-3
                                    sm:grid-cols-4">
                            @foreach ($employeeDistribution['labels'] as $index => $label)
                                <div class="rounded-lg bg-slate-50 p-3">
                                    <p class="text-xs text-slate-500">
                                        {{ $label }}
                                    </p>

                                    <p class="mt-1 text-lg font-semibold
                                              text-aquora-900">
                                        {{ $employeeDistribution['values'][$index] }}
                                    </p>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <x-empty-state
                            title="No active employees"
                            description="Employee statistics will appear when active accounts are available."
                        />
                    @endif
                @else
                    <x-empty-state
                        title="Operational modules under development"
                        description="Live statistics and charts will become available after the assigned modules are integrated."
                    />
                @endif
            </x-card>

            <x-card
                title="Quick Access"
                description="Frequently used workspace actions"
            >
                @php
                    $quickLinks = match (true) {
                        $employee->isAdmin() => [
                            ['User Management', 'users.index'],
                            ['Concessionaires', 'concessionaires.index'],
                            ['Reports', 'reports.index'],
                            ['Audit Logs', 'activity-logs.index'],
                        ],
                        $employee->isCollector() => [
                            ['Concessionaires', 'concessionaires.index'],
                            ['Billing', 'bills.index'],
                            ['Payments', 'payments.index'],
                            ['Remittance', 'remittances.index'],
                        ],
                        $employee->isTreasurer() => [
                            ['Billing', 'bills.index'],
                            ['Payments', 'payments.index'],
                            ['Reconciliation', 'remittances.index'],
                            ['Reports', 'reports.index'],
                        ],
                        default => [
                            ['Concessionaires', 'concessionaires.index'],
                            ['Meter Readings', 'meter-readings.index'],
                            ['Correction Requests', 'correction-requests.index'],
                        ],
                    };

                    $quickLinks[] = [
                        'Employee Profile',
                        'profile.edit'
                    ];
                @endphp

                <div class="space-y-3">
                    @foreach ($quickLinks as [$label, $routeName])
                        @if (\Illuminate\Support\Facades\Route::has($routeName))
                            <a href="{{ route($routeName) }}"
                               class="flex items-center justify-between
                                      rounded-lg border border-aquora-100
                                      bg-aquora-50 px-4 py-3 text-sm
                                      font-medium text-aquora-800
                                      hover:bg-aquora-100">

                                {{ $label }}

                                <span aria-hidden="true">&rarr;</span>
                            </a>
                        @else
                            <div aria-disabled="true"
                                 class="flex items-center justify-between
                                        rounded-lg bg-slate-50 px-4 py-3
                                        text-sm text-slate-500">

                                {{ $label }}

                                <span class="text-xs">Soon</span>
                            </div>
                        @endif
                    @endforeach
                </div>
            </x-card>
        </div>

        <x-card title="Employee Information">
            <dl class="grid grid-cols-1 gap-5 sm:grid-cols-2
                       xl:grid-cols-4">

                <div>
                    <dt class="text-xs text-slate-500">Employee Number</dt>
                    <dd class="mt-1 font-semibold">
                        {{ $employee->employee_number }}
                    </dd>
                </div>

                <div>
                    <dt class="text-xs text-slate-500">Full Name</dt>
                    <dd class="mt-1 break-words font-semibold">
                        {{ $employee->full_name }}
                    </dd>
                </div>

                <div>
                    <dt class="text-xs text-slate-500">Assigned Role</dt>
                    <dd class="mt-1 font-semibold">
                        {{ $employee->role_label }}
                    </dd>
                </div>

                <div>
                    <dt class="text-xs text-slate-500">Last Login</dt>
                    <dd class="mt-1 text-sm font-semibold">
                        {{ $employee->last_login_at
                            ? $employee->last_login_at
                                ->timezone('Asia/Manila')
                                ->format('M j, Y h:i A')
                            : 'Not recorded' }}
                    </dd>
                </div>
            </dl>
        </x-card>
    </div>
</x-app-layout>
