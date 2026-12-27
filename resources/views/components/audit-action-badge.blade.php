@props([
    'action',
    'label' => null,
])

@php
    $value = $action instanceof \BackedEnum
        ? (string) $action->value
        : (string) $action;

    $normalized = strtoupper(trim($value));

    $variant = match ($normalized) {

        // Successful creation, activation and execution
        'EMPLOYEE_CREATED',
        'EMPLOYEE_ACTIVATED',
        'CORRECTION_EXECUTED'
            => 'aq-badge-success',

        // Information changes and authorization
        'EMPLOYEE_UPDATED',
        'SYSTEM_SETTING_UPDATED',
        'CORRECTION_APPROVED'
            => 'aq-badge-info',

        // Pending requests and sensitive operations
        'CORRECTION_REQUESTED',
        'EMPLOYEE_PASSWORD_RESET'
            => 'aq-badge-warning',

        // Role and permission changes
        'EMPLOYEE_ROLE_CHANGED'
            => 'bg-purple-100 text-purple-800',

        // Deactivation and rejection
        'EMPLOYEE_DEACTIVATED',
        'CORRECTION_REJECTED'
            => 'aq-badge-danger',

        // Unclassified audit actions
        default
            => 'aq-badge-neutral',
    };

    $display = $label
        ?? ($value !== '' ? $value : 'UNKNOWN ACTION');
@endphp

<span {{ $attributes->class([
    'aq-badge max-w-full break-words text-[11px]',
    $variant,
]) }}>
    {{ $display }}
</span>
