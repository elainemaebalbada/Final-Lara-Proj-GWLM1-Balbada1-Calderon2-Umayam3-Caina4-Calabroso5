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
        'REPORTED'
            => 'aq-badge-info',

        'PENDING',
        'PENDING_APPROVAL',
        'UNPAID',
        'FLAGGED',
        'OPEN',
        'UNDER_INSPECTION'
            => 'aq-badge-warning',

        'INACTIVE',
        'OVERDUE',
        'REJECTED',
        'REVERSED',
        'VOIDED'
            => 'aq-badge-danger',

        'DRAFT'
            => 'aq-badge-neutral',

        'BILLED'
            => 'bg-teal-100 text-teal-800',

        'PARTIALLY_PAID'
            => 'bg-sky-100 text-sky-800',

        'UNDER_REVIEW',
        'SUPERSEDED',
        'REPLACED'
            => 'bg-violet-100 text-violet-800',

        'DISCONNECTED',
        'DISCREPANCY'
            => 'bg-orange-100 text-orange-800',

        'CANCELLED'
            => 'bg-slate-600 text-white',

        default => 'aq-badge-neutral',
    };

    $display = $label
        ?? ($value !== ''
            ? \Illuminate\Support\Str::headline(strtolower($value))
            : 'Unknown');
@endphp

<span {{ $attributes->class([
    'aq-badge aq-status-badge whitespace-nowrap',
    $variant,
]) }}>
    {{ $display }}
</span>
