@props([
    'status',
    'label' => null,
])

@php
    $value = $status instanceof \BackedEnum
        ? (string) $status->value
        : (string) $status;

    $normalized = strtoupper(
        str_replace([' ', '-'], '_', trim($value))
    );

    $variant = match ($normalized) {
        'ACTIVE',
        'PAID',
        'RECONCILED',
        'COMPLETED',
        'RESOLVED',
        'VALID',
        'EXECUTED'
            => 'aq-badge-success',

        'APPROVED',
        'SUBMITTED',
        'ISSUED',
        'SCHEDULED',
        'RECORDED',
        'BILLED'
            => 'aq-badge-info',

        'PENDING',
        'PENDING_APPROVAL',
        'UNPAID',
        'PARTIALLY_PAID',
        'FLAGGED',
        'OPEN',
        'UNDER_REVIEW'
            => 'aq-badge-warning',

        'INACTIVE',
        'OVERDUE',
        'REJECTED',
        'CANCELLED',
        'REVERSED',
        'DISCREPANCY',
        'VOIDED'
            => 'aq-badge-danger',

        default => 'aq-badge-neutral',
    };

    $display = $label
        ?? ($value !== ''
            ? \Illuminate\Support\Str::headline(strtolower($value))
            : 'Unknown');
@endphp

<span {{ $attributes->class([
    'aq-badge whitespace-nowrap',
    $variant,
]) }}>
    {{ $display }}
</span>
