<x-app-layout>
    <div class="aq-dashboard">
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


        <section class="relative overflow-hidden rounded-xl
                        bg-aquora-900 p-5 text-white sm:px-6 sm:py-5">

            <div class="relative z-10">
                <p class="text-xs font-semibold uppercase
                          tracking-widest text-aquora-300">
                    {{ $employee->role_label }} Workspace
                </p>

                <h2 class="mt-2 text-xl font-bold">
                    Community water services
                </h2>

                <p class="mt-1.5 max-w-xl text-sm leading-relaxed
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

        <div class="aq-dashboard-summary">

            @foreach ($statistics as $statistic)
    <div class="flex min-w-0">
        <x-stat-card
            class="h-full w-full"
            :label="$statistic['label']"
            :value="$statistic['value']"
            :description="$statistic['description']"
        />
    </div>
@endforeach
        </div>

        <div class="aq-dashboard-panels">

            <x-card
                class="min-w-0 w-full"
                :title="$employee->isAdmin()
                    ? 'Active Employee Distribution'
                    : $operationalChart['title']"
                :description="$employee->isAdmin()
                    ? 'Active accounts by employee designation'
                    : $operationalChart['description']"
            >
                @if ($employeeDistribution !== null)
                    @if (array_sum($employeeDistribution['values']) > 0)
                        <div class="aq-distribution-layout">

    <!-- Doughnut chart -->
    <div class="relative mx-auto h-40 w-full max-w-[180px]">

        <canvas
            id="employee-distribution-chart"
            data-labels="{{ json_encode($employeeDistribution['labels']) }}"
            data-values="{{ json_encode($employeeDistribution['values']) }}"
            role="img"
            aria-label="Active employee distribution chart"
        ></canvas>

        <!-- Total employees -->
        <div class="pointer-events-none absolute inset-0
                    flex flex-col items-center justify-center">

            <span class="text-2xl font-bold text-aquora-900">
                {{ array_sum($employeeDistribution['values']) }}
            </span>

            <span class="text-[10px] font-medium text-slate-500">
                Employees
            </span>

        </div>

    </div>

    <!-- Employee statistics -->
    <div class="space-y-2">

        @php
            $distributionColors = [
                'bg-aquora-900',
                'bg-aquora-600',
                'bg-aquora-500',
                'bg-aquora-200',
            ];
        @endphp

        @foreach ($employeeDistribution['labels'] as $index => $label)

            <div class="flex items-center justify-between gap-3
                        rounded-lg border border-slate-100
                        bg-slate-50 px-3 py-2">

                <div class="flex min-w-0 items-center gap-2.5">

                    <span class="h-2.5 w-2.5 shrink-0 rounded-full
                                 {{ $distributionColors[$index] ?? 'bg-slate-400' }}">
                    </span>

                    <span class="text-xs font-medium text-slate-600">
                        {{ $label }}
                    </span>

                </div>

                <span class="text-sm font-bold text-aquora-900">
                    {{ $employeeDistribution['values'][$index] }}
                </span>

            </div>

        @endforeach

    </div>

</div>
                    @else
                        <x-empty-state
                            title="No active employees"
                            description="Employee statistics will appear when active accounts are available."
                        />
                    @endif
                @else
                    @if (collect($operationalChart['values'])->contains(fn ($value) => (float) $value > 0))
                        <div class="relative h-48 w-full">
                            <canvas id="operational-distribution-chart"
                                data-labels="{{ json_encode($operationalChart['labels']) }}"
                                data-values="{{ json_encode($operationalChart['values']) }}"
                                data-unit="{{ $operationalChart['unit'] }}"
                                role="img" aria-label="{{ $operationalChart['title'] }}"></canvas>
                        </div>
                    @else
                        <p class="py-4 text-sm text-slate-500">No matching activity or balances for this summary.</p>
                    @endif
                    <dl class="mt-3 space-y-2 text-sm">
                        @foreach ($operationalChart['labels'] as $index => $label)
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-slate-600">{{ $label }}</dt>
                                <dd class="font-semibold tabular-nums text-aquora-900">{{ $operationalChart['unit'] === 'PHP' ? '₱' : '' }}{{ $operationalChart['values'][$index] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </x-card>

            <x-card
                class="min-w-0 w-full"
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
                            ['Operational Reports', 'operational-reports.index'],
                            ['My Corrections', 'staff-corrections.index'],
                        ],
                    };

                    $quickLinks[] = [
                        'Employee Profile',
                        'profile.edit'
                    ];
                @endphp

                <div class="space-y-2">
                    @foreach ($quickLinks as [$label, $routeName])
                        @if (\Illuminate\Support\Facades\Route::has($routeName))
                            <a href="{{ route($routeName) }}"
                               class="flex items-center justify-between
                                      rounded-lg border border-aquora-100
                                      bg-aquora-50 px-3 py-2 text-xs
                                      font-medium text-aquora-800
                                      hover:bg-aquora-100">

                                {{ $label }}

                                <span aria-hidden="true">&rarr;</span>
                            </a>
                        @else
                            <div aria-disabled="true"
                                 class="flex items-center justify-between
                                        rounded-lg bg-slate-50 px-3 py-2
                                        text-xs text-slate-500">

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
