@props([
    'role',
    'label' => null,
])

@php
    $value = $role instanceof \BackedEnum
        ? (string) $role->value
        : (string) $role;

    $normalized = strtoupper(trim($value));

    $variant = match ($normalized) {
        'ADMIN', 'ADMINISTRATOR'
            => 'bg-purple-100 text-purple-800',

        'STAFF'
            => 'aq-badge-info',

        default
            => 'aq-badge-neutral',
    };

    $display = $label ?? match ($normalized) {
        'ADMIN', 'ADMINISTRATOR' => 'Administrator',
        'STAFF' => 'Staff',
        '' => 'Unassigned',

        default => \Illuminate\Support\Str::headline($value),
    };
@endphp

<span {{ $attributes->class([
    'aq-badge whitespace-nowrap',
    $variant,
]) }}>
    {{ $display }}
</span>
