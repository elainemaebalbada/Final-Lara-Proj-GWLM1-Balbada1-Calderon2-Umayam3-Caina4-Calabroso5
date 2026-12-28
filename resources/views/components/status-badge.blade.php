@props([
    'status',
    'label' => null,
])

@php
    $value = $status instanceof \BackedEnum
        ? $status->value
        : (string) $status;

    $normalized = strtoupper(
        str_replace([' ', '-'], '_', $value)
    );

    $variant = match (true) {
        $status === \App\Enums\CorrectionStatus::APPROVED => 'aq-badge-info',
        $status === \App\Enums\UserStatus::INACTIVE => 'aq-badge-danger',
        default => match ($normalized) {
            'ACTIVE', 'PAID', 'RECONCILED', 'COMPLETED',
            'APPROVED', 'RESOLVED', 'VALID', 'EXECUTED'
                => 'aq-badge-success',

            'PENDING', 'PARTIALLY_PAID', 'FLAGGED',
            'UNDER_REVIEW', 'PENDING_APPROVAL'
                => 'aq-badge-warning',

            'OVERDUE', 'REJECTED', 'CANCELLED',
            'REVERSED', 'DISCREPANCY', 'VOIDED'
                => 'aq-badge-danger',

            'SUBMITTED', 'ISSUED', 'SCHEDULED',
            'RECORDED', 'BILLED'
                => 'aq-badge-info',

            default => 'aq-badge-neutral',
        },
    };

    $display = $label ?? \Illuminate\Support\Str::headline($value);
@endphp

<span {{ $attributes->class(['aq-badge whitespace-nowrap', $variant]) }}>
    {{ $display }}
</span>
