@props([
    'label',
    'value' => null,
    'description' => null,
])

@php
    $name = strtolower(trim((string) $label));

    $type = match (true) {
        preg_match('/\b(rejected|reversed|voided|overdue|failed)\b/', $name) === 1
            => 'danger',

        preg_match('/\b(pending|scheduled|outstanding|unpaid|issues|discrepancies)\b/', $name) === 1
            => 'warning',

        preg_match('/\b(inactive|draft|unavailable)\b/', $name) === 1
            => 'neutral',

        preg_match('/\b(approved)\b/', $name) === 1
            => 'info',

        preg_match('/\b(active|valid|paid|executed|completed|settled)\b/', $name) === 1
            => 'success',

        str_contains($name, 'employee')
            => 'employees',

        str_contains($name, 'connection'),
        str_contains($name, 'consumption'),
        str_contains($name, 'meter')
            => 'water',

        str_contains($name, 'billing'),
        str_contains($name, 'bill'),
        str_contains($name, 'balance'),
        str_contains($name, 'tariff')
            => 'billing',

        str_contains($name, 'collection'),
        str_contains($name, 'payment'),
        str_contains($name, 'receipt')
            => 'payment',

        str_contains($name, 'remittance'),
        str_contains($name, 'reconciliation')
            => 'reconciliation',

        default => 'records',
    };

    $iconStyle = match ($type) {
        'danger' => 'bg-red-100 text-red-700',
        'warning' => 'bg-amber-100 text-amber-700',
        'neutral' => 'bg-slate-100 text-slate-600',
        'info' => 'bg-blue-100 text-blue-700',
        'success' => 'bg-emerald-100 text-emerald-700',
        'employees' => 'bg-teal-100 text-teal-700',
        'water' => 'bg-cyan-100 text-cyan-700',
        'billing' => 'bg-violet-100 text-violet-700',
        'payment' => 'bg-emerald-100 text-emerald-700',
        'reconciliation' => 'bg-indigo-100 text-indigo-700',
        default => 'bg-teal-50 text-teal-700',
    };
@endphp

<div {{ $attributes->class([
    'aq-stat-card flex min-w-0 items-center justify-between gap-3',
    'rounded-xl border border-[#b8d6d1] bg-white',
    'px-4 py-3 shadow-sm',
]) }}>

    {{-- Statistic information --}}
    <div class="min-w-0 flex-1">

        <p class="text-xs font-medium leading-5 text-slate-500">
            {{ $label }}
        </p>

        <p class="mt-1 break-words font-bold leading-tight
                  tracking-tight tabular-nums text-aquora-900
                  {{ $value === null ? 'text-sm' : 'text-xl sm:text-2xl' }}"
                  @if ($value === '—') aria-label="Not available" @endif>

            {{ $value ?? 'Not available' }}

        </p>

        @if ($description)
            <p class="mt-1 text-[11px] leading-4 text-slate-500">
                {{ $description }}
            </p>
        @endif

    </div>

    {{-- Compact status or category icon --}}
    <div class="flex h-10 w-10 shrink-0 items-center
                justify-center rounded-lg {{ $iconStyle }}"
         aria-hidden="true">

        @isset($icon)

            {{ $icon }}

        @else

            <svg class="h-5 w-5"
                 viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.7"
                 stroke-linecap="round"
                 stroke-linejoin="round">

                @switch($type)

                    @case('danger')
                        <circle cx="12" cy="12" r="9"/>
                        <path d="m9 9 6 6m0-6-6 6"/>
                        @break

                    @case('warning')
                        <circle cx="12" cy="12" r="9"/>
                        <path d="M12 7v5l3 2"/>
                        @break

                    @case('success')
                        <circle cx="12" cy="12" r="9"/>
                        <path d="m8 12 3 3 5-6"/>
                        @break

                    @case('info')
                        <path d="m9 12 3 3 8-8"/>
                        <path d="M20 12v7a2 2 0 0 1-2 2H6
                                 a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h10"/>
                        @break

                    @case('neutral')
                        <circle cx="12" cy="12" r="9"/>
                        <path d="M8 12h8"/>
                        @break

                    @case('employees')
                        <circle cx="9" cy="7" r="3"/>
                        <path d="M3 20v-2a5 5 0 0 1 5-5h2
                                 a5 5 0 0 1 5 5v2"/>
                        <path d="M16 4a3 3 0 0 1 0 6
                                 M21 20v-2a5 5 0 0 0-4-5"/>
                        @break

                    @case('water')
                        <path d="M12 22a7 7 0 0 0 7-7
                                 c0-4-7-13-7-13S5 11 5 15
                                 a7 7 0 0 0 7 7Z"/>
                        <path d="M9 16a3 3 0 0 0 3 3"/>
                        @break

                    @case('billing')
                        <rect x="5" y="3" width="14" height="18" rx="2"/>
                        <path d="M9 8h6M9 12h6M9 16h4"/>
                        @break

                    @case('payment')
                        <rect x="3" y="5" width="18" height="14" rx="2"/>
                        <path d="M3 10h18M7 15h4"/>
                        @break

                    @case('reconciliation')
                        <path d="M3 7h18l-4-4M21 17H3l4 4"/>
                        @break

                    @default
                        <rect x="6" y="3" width="14" height="17" rx="2"/>
                        <path d="M15 7H9M15 11H9M13 15H9"/>
                        <path d="M3 7v13a2 2 0 0 0 2 2h11"/>

                @endswitch

            </svg>

        @endisset

    </div>

</div>
