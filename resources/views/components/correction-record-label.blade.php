@props([
    'correction',
])

@php
    $recordType = \App\Support\AuditRecordLabel::type(
        $correction->entity_type
    );

    $employeeNumber = null;

    if (
        $correction->entity_type === 'users'
        && (string) $correction->entity_key === (string) $correction->requested_by
    ) {
        $employeeNumber = $correction->requester?->employee_number;
    }

    $reference = $employeeNumber
        ?: (filled($correction->entity_key)
            ? 'Record #' . $correction->entity_key
            : 'No record reference');
@endphp

<span class="block break-words">

    <span class="block text-xs font-medium text-slate-800">
        {{ $recordType }}
    </span>

    <span class="mt-0.5 block break-words text-[11px] text-slate-500">
        {{ $reference }}
    </span>

</span>
