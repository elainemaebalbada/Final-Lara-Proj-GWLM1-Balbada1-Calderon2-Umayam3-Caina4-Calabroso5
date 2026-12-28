<x-app-layout>
    @php
        $entityType = (string) $activity->entity_type;

        $actionLabel = $activity->action
            ? \Illuminate\Support\Str::headline(strtolower($activity->action))
            : 'Unknown Action';

        $recordType = \App\Support\AuditRecordLabel::type($entityType);
        $recordReference = \App\Support\AuditRecordLabel::reference($activity);

        $formatAuditLabel = static function ($key) use ($entityType): string {
            $labels = [
                'name' => 'Display Name',
                'employee_number' => 'Employee Number',
                'first_name' => 'First Name',
                'middle_name' => 'Middle Name',
                'last_name' => 'Last Name',
                'email' => 'Email Address',
                'contact_number' => 'Contact Number',
                'role' => 'System Role',
                'designation' => 'Staff Designation',
                'status' => match ($entityType) {
                    'users' => 'Account Status',
                    'correction_requests' => 'Request Status',
                    default => 'Status',
                },
                'number' => $entityType === 'correction_requests'
                    ? 'Request Number'
                    : 'Reference Number',
                'entity_type' => 'Target Record Type',
                'entity_key' => 'Target Record ID',
                'correction_type' => 'Correction Type',
                'setting_key' => 'Setting',
                'setting_value' => 'Setting Value',
                'reviewed_by' => 'Reviewer Employee ID',
                'executed_by' => 'Executor Employee ID',
                'requested_by' => 'Requester Employee ID',
                'updated_by' => 'Updating Employee ID',
            ];

            return $labels[$key]
                ?? \Illuminate\Support\Str::headline((string) $key);
        };

        $formatAuditValue = static function ($value, $key = null): string {
            if ($value === null || $value === '') {
                return '—';
            }

            if (is_bool($value)) {
                return $value ? 'Yes' : 'No';
            }

            if (is_array($value)) {
                return json_encode(
                    $value,
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                ) ?: '—';
            }

            $value = (string) $value;

            if ($key === 'entity_type') {
                return \App\Support\AuditRecordLabel::type($value);
            }

            if (in_array($key, ['correction_type', 'setting_key'], true)) {
                return \Illuminate\Support\Str::headline(strtolower($value));
            }

            if (in_array($key, ['role', 'designation'], true)) {
                $enumLabels = [
                    'ADMIN' => 'Administrator',
                    'STAFF' => 'Staff',
                    'COLLECTOR' => 'Collector',
                    'TREASURER' => 'Treasurer',
                    'METER_READER' => 'Meter Reader',
                ];

                return $enumLabels[$value]
                    ?? \Illuminate\Support\Str::headline(strtolower($value));
            }

            return $value;
        };

        $sensitiveAuditKeys = [
            'password',
            'passwd',
            'secret',
            'token',
            'authorization',
            'credential',
            'session',
            'cookie',
            'api_key',
            'apikey',
            'private_key',
            'card_number',
            'cardnumber',
            'card_pin',
            'cvv',
            'cvc',
            'bank_account',
            'account_number',
            'otp',
            'pin',
        ];

        $isSafeAuditKey = static function ($key) use ($sensitiveAuditKeys): bool {
            $normalized = preg_replace(
                '/[^a-z0-9]/',
                '',
                strtolower((string) $key)
            );

            foreach ($sensitiveAuditKeys as $sensitiveKey) {
                if (str_contains(
                    $normalized,
                    str_replace('_', '', $sensitiveKey)
                )) {
                    return false;
                }
            }

            return true;
        };

        $filterAuditValues = static function (array $values) use (
            &$filterAuditValues,
            $isSafeAuditKey
        ): array {
            $safe = [];

            foreach ($values as $key => $value) {
                if (! $isSafeAuditKey($key)) {
                    continue;
                }

                $safe[$key] = is_array($value)
                    ? $filterAuditValues($value)
                    : $value;
            }

            return $safe;
        };
    @endphp

    <div class="mx-auto w-full max-w-none space-y-4">

        {{-- Page Header --}}
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="aq-page-title">
                    Activity Details
                </h1>

                <p class="mt-1 text-sm text-slate-500">
                    Review the recorded event and its associated information.
                </p>
            </div>

            <a
                href="{{ route('activity-logs.index') }}"
                class="aq-button-secondary inline-flex min-h-[36px] items-center gap-2"
            >
                <svg
                    class="h-4 w-4"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    aria-hidden="true"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="m15 18-6-6 6-6"
                    />
                </svg>

                Back to Audit Logs
            </a>
        </div>

        {{-- Activity Summary --}}
        <section class="aq-card overflow-hidden">

            <div class="border-b border-slate-100 px-4 py-3">

                <div class="flex flex-wrap items-center justify-between gap-2">

                    <h2>
                        <x-audit-action-badge
                            :action="$activity->action"
                            :label="$actionLabel"
                        />
                    </h2>

                    <span class="text-xs text-slate-500">
                        Activity #{{ $activity->id }}
                    </span>

                </div>

                <p class="mt-2 break-words text-xs leading-5 text-slate-600">
                    {{ $activity->description }}
                </p>

            </div>

            <dl class="grid grid-cols-1 gap-x-5 gap-y-3 px-4 py-3 sm:grid-cols-2 xl:grid-cols-3">

                {{-- Employee --}}
                <div class="min-w-0">
                    <dt class="text-xs text-slate-500">
                        Employee
                    </dt>

                    <dd class="mt-1 break-words text-xs font-semibold text-slate-800">
                        {{ $activity->user?->full_name ?? 'System / Deleted User' }}
                    </dd>

                    <dd class="mt-0.5 text-[11px] text-slate-500">
                        {{ $activity->user?->employee_number ?? 'No employee number' }}
                    </dd>
                </div>

                {{-- Recorded Role and Designation --}}
                <div class="min-w-0">
                    <dt class="text-xs text-slate-500">
                        Role and Designation
                    </dt>

                    <dd class="mt-1 flex flex-wrap items-center gap-2">
                        <x-role-badge
                            :role="$activity->actor_role"
                            :label="$activity->actor_role ? null : 'Unknown role'"
                        />

                        <span class="text-xs font-medium text-slate-700">
                            {{ $activity->actor_designation
                                ? $formatAuditValue($activity->actor_designation, 'designation')
                                : 'Not applicable' }}
                        </span>
                    </dd>
                </div>

                {{-- Activity Date --}}
                <div class="min-w-0">
                    <dt class="text-xs text-slate-500">
                        Date and Time
                    </dt>

                    <dd class="mt-1 text-xs font-semibold text-slate-800">
                        {{ $activity->created_at?->timezone('Asia/Manila')->format('M d, Y · h:i:s A') ?? '—' }}
                    </dd>
                </div>

                {{-- Human-readable Record --}}
                <div class="min-w-0">
                    <dt class="text-xs text-slate-500">
                        Affected Record
                    </dt>

                    <dd class="mt-1 break-words text-xs font-semibold text-slate-800">
                        {{ $recordType }}
                    </dd>

                    <dd class="mt-0.5 break-words text-[11px] text-slate-500">
                        {{ $recordReference }}
                    </dd>
                </div>

                {{-- Activity Reason --}}
                <div class="min-w-0 sm:col-span-2">
                    <dt class="text-xs text-slate-500">
                        Reason
                    </dt>

                    <dd class="mt-1 whitespace-pre-line break-words text-xs leading-5 text-slate-700">
                        {{ $activity->reason ?: 'No reason was recorded.' }}
                    </dd>
                </div>

            </dl>

            {{-- Expandable Technical Information --}}
            <details class="border-t border-slate-100">

                <summary class="cursor-pointer px-4 py-3 text-xs font-medium text-slate-600 hover:bg-slate-50">
                    Technical details
                </summary>

                <dl class="grid grid-cols-1 gap-3 bg-slate-50 px-4 py-3 sm:grid-cols-2 xl:grid-cols-4">

                    <div class="min-w-0">
                        <dt class="text-[11px] text-slate-500">
                            Action Code
                        </dt>

                        <dd class="mt-1 break-all font-mono text-xs text-slate-700">
                            {{ $activity->action }}
                        </dd>
                    </div>

                    <div class="min-w-0">
                        <dt class="text-[11px] text-slate-500">
                            Database Table
                        </dt>

                        <dd class="mt-1 break-all font-mono text-xs text-slate-700">
                            {{ $activity->entity_type }}
                        </dd>
                    </div>

                    <div class="min-w-0">
                        <dt class="text-[11px] text-slate-500">
                            Record ID
                        </dt>

                        <dd class="mt-1 break-all font-mono text-xs text-slate-700">
                            {{ $activity->entity_key ?? '—' }}
                        </dd>
                    </div>

                    <div class="min-w-0">
                        <dt class="text-[11px] text-slate-500">
                            IP Address
                        </dt>

                        <dd class="mt-1 break-all font-mono text-xs text-slate-700">
                            {{ $activity->ip_address ?? 'Not recorded' }}
                        </dd>
                    </div>

                </dl>

            </details>

        </section>

        {{-- Recorded Before and After Values --}}
        <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-2">

            @foreach ([
                [
                    'title' => 'Previous Values',
                    'description' => 'Data recorded before the action.',
                    'values' => $activity->old_values,
                    'empty' => 'No previous values were recorded.',
                ],
                [
                    'title' => 'Updated Values',
                    'description' => 'Data recorded after the action.',
                    'values' => $activity->new_values,
                    'empty' => 'No updated values were recorded.',
                ],
            ] as $valueSection)

                <section class="aq-card overflow-hidden">

                    <div class="border-b border-slate-100 px-4 py-3">
                        <h2 class="text-base font-semibold text-slate-900">
                            {{ $valueSection['title'] }}
                        </h2>

                        <p class="mt-1 text-xs text-slate-500">
                            {{ $valueSection['description'] }}
                        </p>
                    </div>

                    @php
                        $safeValues = collect(
                            $filterAuditValues(
                                is_array($valueSection['values'])
                                    ? $valueSection['values']
                                    : []
                            )
                        );
                    @endphp

                    @if ($safeValues->isNotEmpty())

                        <table class="aq-record-table w-full table-fixed border-collapse text-xs">
                            <tbody class="divide-y divide-slate-100">

                                @foreach ($safeValues as $key => $value)
                                    <tr>

                                        <th
                                            scope="row"
                                            class="w-[40%] break-words bg-slate-50 px-4 py-2.5 text-left font-medium text-slate-600"
                                        >
                                            {{ $formatAuditLabel($key) }}
                                        </th>

                                        <td class="break-words px-4 py-2.5 font-medium text-slate-800">

                                            @if ($key === 'status' && is_string($value) && $value !== '')
                                                <x-status-badge :status="$value" />
                                            @else
                                                {{ $formatAuditValue($value, $key) }}
                                            @endif

                                        </td>

                                    </tr>
                                @endforeach

                            </tbody>
                        </table>

                    @else

                        <p class="px-4 py-4 text-xs text-slate-500">
                            {{ $valueSection['empty'] }}
                        </p>

                    @endif

                </section>

            @endforeach

        </div>

        {{-- Read-only Reminder --}}
        <p class="flex items-start gap-2 text-[11px] text-slate-500">

            <svg
                class="mt-0.5 h-3.5 w-3.5 shrink-0"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                aria-hidden="true"
            >
                <rect x="3" y="11" width="18" height="11" rx="2"/>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>

            Audit records are read-only and cannot be edited or deleted.

        </p>

    </div>
</x-app-layout>
