@props([
    'label',
    'value' => null,
    'description' => null,
])

@php
    $type = match (true) {
        str_contains($label, 'Employee') => 'employees',
        str_contains($label, 'Connection') => 'water',
        str_contains($label, 'Billing'),
        str_contains($label, 'Bills'),
        str_contains($label, 'Balances') => 'billing',
        str_contains($label, 'Collection'),
        str_contains($label, 'Payment') => 'payment',
        str_contains($label, 'Remittance'),
        str_contains($label, 'Reconciliation') => 'reconciliation',
        str_contains($label, 'Issues'),
        str_contains($label, 'Discrepancies') => 'warning',
        default => 'reading',
    };

    $colors = match ($type) {
        'employees' => [
            'icon' => 'bg-teal-100 text-teal-700',
            'accent' => 'bg-teal-600',
            'decoration' => 'bg-teal-50',
        ],
        'water' => [
            'icon' => 'bg-blue-100 text-blue-600',
            'accent' => 'bg-blue-500',
            'decoration' => 'bg-blue-50',
        ],
        'billing' => [
            'icon' => 'bg-violet-100 text-violet-600',
            'accent' => 'bg-violet-500',
            'decoration' => 'bg-violet-50',
        ],
        'payment' => [
            'icon' => 'bg-emerald-100 text-emerald-600',
            'accent' => 'bg-emerald-500',
            'decoration' => 'bg-emerald-50',
        ],
        'reconciliation' => [
            'icon' => 'bg-indigo-100 text-indigo-600',
            'accent' => 'bg-indigo-500',
            'decoration' => 'bg-indigo-50',
        ],
        'warning' => [
            'icon' => 'bg-amber-100 text-amber-600',
            'accent' => 'bg-amber-500',
            'decoration' => 'bg-amber-50',
        ],
        default => [
            'icon' => 'bg-cyan-100 text-cyan-700',
            'accent' => 'bg-cyan-500',
            'decoration' => 'bg-cyan-50',
        ],
    };
@endphp

<div {{ $attributes->merge([
    'class' => 'relative isolate overflow-hidden rounded-xl
                border border-slate-200 bg-white p-3
                shadow-sm transition-all duration-200
                hover:-translate-y-0.5 hover:shadow-md'
]) }}>

    <!-- Decorative background -->
    <div aria-hidden="true"
         class="pointer-events-none absolute
                -right-8 -top-10 h-24 w-24
                rounded-full {{ $colors['decoration'] }}">
    </div>

    <div aria-hidden="true"
         class="pointer-events-none absolute
                -right-4 -top-5 h-16 w-16
                rounded-full border border-slate-200/60">
    </div>

    <div class="relative z-10">

        <!-- Icon -->
        <div class="mb-1.5 flex h-7 w-7
                    items-center justify-center rounded-lg
                    {{ $colors['icon'] }}">

            @isset($icon)

                {{ $icon }}

            @else

                <svg class="h-[18px] w-[18px]"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.8"
                     stroke-linecap="round"
                     stroke-linejoin="round"
                     aria-hidden="true">

                    @switch($type)

                        @case('employees')
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                            <circle cx="9" cy="7" r="4"/>
                            <path d="M22 21v-2a4 4 0 0 0-3-3.87"/>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                            @break

                        @case('water')
                            <path d="M12 22a7 7 0 0 0 7-7c0-4-7-13-7-13S5 11 5 15a7 7 0 0 0 7 7Z"/>
                            <path d="M9 16a3 3 0 0 0 3 3"/>
                            @break

                        @case('billing')
                            <path d="M4 3l2 2 2-2 2 2 2-2 2 2 2-2 2 2 2-2v18l-2-2-2 2-2-2-2 2-2-2-2 2-2-2-2 2Z"/>
                            <path d="M8 9h8M8 13h8M8 17h4"/>
                            @break

                        @case('payment')
                            <rect x="3" y="5" width="18" height="15" rx="2"/>
                            <path d="M3 9h18"/>
                            <path d="M15 13h6v4h-6a2 2 0 0 1 0-4Z"/>
                            @break

                        @case('reconciliation')
                            <path d="M3 7h18l-4-4"/>
                            <path d="M21 17H3l4 4"/>
                            @break

                        @case('warning')
                            <path d="M10.3 3.9 2.5 18a2 2 0 0 0 1.7 3h15.6a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>
                            <path d="M12 9v4M12 17h.01"/>
                            @break

                        @default
                            <path d="M3 18a9 9 0 1 1 18 0"/>
                            <path d="m12 15 4-4"/>
                            <circle cx="12" cy="15" r="1"/>
                            <path d="M3 18h18"/>

                    @endswitch

                </svg>

            @endisset

        </div>

        <!-- Label -->
        <p class="text-xs font-medium text-slate-500">
            {{ $label }}
        </p>

        <!-- Value -->
        <p class="mt-1 break-words font-bold tracking-tight
                  text-aquora-900
                  {{ $value === null ? 'text-lg' : 'text-2xl' }}">

            {{ $value ?? 'Not available' }}

        </p>

        <!-- Description -->
        @if ($description)

            <p class="mt-1 text-xs leading-normal text-slate-500">
                {{ $description }}
            </p>

        @endif

    </div>

    <!-- Bottom accent -->
    <div aria-hidden="true"
         class="absolute inset-x-0 bottom-0 h-[3px]
                {{ $colors['accent'] }}">
    </div>

</div>
