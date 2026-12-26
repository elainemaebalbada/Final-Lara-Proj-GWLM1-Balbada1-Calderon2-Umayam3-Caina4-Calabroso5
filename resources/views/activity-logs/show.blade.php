<x-app-layout>
    @php
        $formatAuditLabel = static function ($key): string {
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
                'status' => 'Account Status',
            ];

            return $labels[$key] ?? ucwords(str_replace(['_', '-'], ' ', (string) $key));
        };

        $formatAuditValue = static function ($value): string {
            if ($value === null || $value === '') {
                return '—';
            }

            if (is_bool($value)) {
                return $value ? 'Yes' : 'No';
            }

            if (is_array($value)) {
                return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '—';
            }

            $enumLabels = [
                'ADMIN' => 'Administrator',
                'STAFF' => 'Staff',
                'ACTIVE' => 'Active',
                'INACTIVE' => 'Inactive',
                'COLLECTOR' => 'Collector',
                'TREASURER' => 'Treasurer',
                'METER_READER' => 'Meter Reader',
            ];

            return $enumLabels[(string) $value] ?? (string) $value;
        };

        $sensitiveAuditKeys = ['password', 'passwd', 'secret', 'token', 'authorization', 'credential', 'session', 'cookie', 'api_key', 'apikey', 'private_key', 'card_number', 'cardnumber', 'card_pin', 'cvv', 'cvc', 'bank_account', 'account_number', 'otp', 'pin'];

        $isSafeAuditKey = static function ($key) use ($sensitiveAuditKeys): bool {
            $normalized = preg_replace('/[^a-z0-9]/', '', strtolower((string) $key));

            foreach ($sensitiveAuditKeys as $sensitiveKey) {
                if (str_contains($normalized, str_replace('_', '', $sensitiveKey))) {
                    return false;
                }
            }

            return true;
        };
    @endphp

    <div class="mx-auto w-full max-w-none space-y-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-bold tracking-tight text-slate-900">Activity Details</h1>
                <p class="mt-1 text-xs text-slate-500">Review the recorded event and its associated information.</p>
            </div>
            <a href="{{ route('activity-logs.index') }}" class="aq-button-secondary inline-flex items-center gap-2 text-xs">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/>
                </svg>
                Back to Audit Logs
            </a>
        </div>

        <section class="aq-card overflow-hidden">
            <div class="flex flex-col gap-2 border-b border-slate-100 px-4 py-4 sm:flex-row sm:items-start sm:justify-between sm:px-5">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Recorded Action</p>
                    <h2 class="mt-1 text-base font-bold text-slate-900">{{ $activity->action }}</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ $activity->description }}</p>
                </div>
                <span
                    class="inline-flex shrink-0 items-center rounded-full bg-aquora-50 text-[11px] font-semibold text-aquora-800"
                    style="display: inline-flex; width: max-content; height: auto; min-height: 0; padding: 4px 10px; align-self: flex-start; line-height: 1.25;"
                >
                    {{ $activity->actor_role ? $formatAuditValue($activity->actor_role) : 'Unknown role' }}
                </span>
            </div>

            <div class="grid grid-cols-1 gap-4 p-4 sm:grid-cols-2 sm:p-5">
                <div>
                    <p class="text-xs text-slate-500">Activity ID</p>
                    <p class="mt-1 text-xs font-semibold text-slate-800">#{{ $activity->id }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Date and Time</p>
                    <p class="mt-1 text-xs font-semibold text-slate-800">
                        {{ $activity->created_at?->timezone('Asia/Manila')->format('F d, Y · h:i:s A') ?? '—' }}
                    </p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Employee</p>
                    <p class="mt-1 text-xs font-semibold text-slate-800">{{ $activity->user?->full_name ?? 'System / Deleted User' }}</p>
                    <p class="mt-0.5 text-[11px] text-slate-500">{{ $activity->user?->employee_number ?? 'No employee number' }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Actor Designation</p>
                    <p class="mt-1 text-xs font-semibold text-slate-800">{{ $activity->actor_designation ? $formatAuditValue($activity->actor_designation) : 'Not applicable' }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Affected Entity</p>
                    <p class="mt-1 text-xs font-semibold text-slate-800">{{ $activity->entity_type }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Entity Key</p>
                    <p class="mt-1 break-all text-xs font-semibold text-slate-800">{{ $activity->entity_key ?? '—' }}</p>
                </div>
                <div class="sm:col-span-2">
                    <p class="text-xs text-slate-500">Reason</p>
                    <p class="mt-1 whitespace-pre-line text-xs leading-5 text-slate-700">{{ $activity->reason ?: 'No reason was recorded.' }}</p>
                </div>
                <div class="sm:col-span-2">
                    <p class="text-xs text-slate-500">IP Address</p>
                    <p class="mt-1 text-xs font-semibold text-slate-800">{{ $activity->ip_address ?? 'Not recorded' }}</p>
                </div>
            </div>
        </section>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            @foreach ([['title' => 'Previous Values', 'description' => 'Data recorded before the action.', 'values' => $activity->old_values, 'empty' => 'No previous values were recorded.'], ['title' => 'Updated Values', 'description' => 'Data recorded after the action.', 'values' => $activity->new_values, 'empty' => 'No updated values were recorded.']] as $valueSection)
                <section class="aq-card overflow-hidden">
                    <div class="border-b border-slate-100 px-4 py-3">
                        <h2 class="text-sm font-bold text-slate-800">{{ $valueSection['title'] }}</h2>
                        <p class="mt-1 text-xs text-slate-500">{{ $valueSection['description'] }}</p>
                    </div>

                    <div class="p-4">
                        @php
                            $safeValues = collect(is_array($valueSection['values']) ? $valueSection['values'] : [])
                                ->filter(fn ($value, $key) => $isSafeAuditKey($key));
                        @endphp

                        @if ($safeValues->isNotEmpty())
                            <div class="overflow-hidden rounded-lg border border-slate-300">
                                <table class="w-full table-fixed border-collapse text-xs">
                                    <tbody class="bg-white">
                                        @foreach ($safeValues as $key => $value)
                                            <tr class="border-b border-slate-200 last:border-b-0">
                                                <th scope="row" class="w-[30%] border-r border-slate-200 bg-slate-50 px-3 py-2.5 text-left font-medium text-slate-600 sm:px-4">
                                                    {{ $formatAuditLabel($key) }}
                                                </th>
                                                <td class="break-words px-3 py-2.5 font-medium text-slate-800 sm:px-4">
                                                    {{ $formatAuditValue($value) }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <p class="rounded-lg bg-slate-50 px-3 py-4 text-xs text-slate-500">{{ $valueSection['empty'] }}</p>
                        @endif
                    </div>
                </section>
            @endforeach
        </div>

        <p class="text-[11px] text-slate-500">
            Audit records are immutable. This page provides read-only access; records cannot be edited or deleted.
        </p>
    </div>
</x-app-layout>
