<x-app-layout>
    @php
        $status = $correctionRequest->status;

        $statusStyles = [
            'PENDING' => 'border-amber-200 bg-amber-50 text-amber-800',
            'APPROVED' => 'border-blue-200 bg-blue-50 text-blue-800',
            'REJECTED' => 'border-red-200 bg-red-50 text-red-800',
            'EXECUTED' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
        ];

        $originalValues = $correctionRequest->original_values ?? [];
        $requestedChanges = $correctionRequest->requested_changes ?? [];

        $fields = array_unique(array_merge(
            array_keys($originalValues),
            array_keys($requestedChanges)
        ));

        $isExecutableCorrection =
            $correctionRequest->entity_type === 'users'
            && $correctionRequest->correction_type === 'CONTACT_NUMBER'
            && ctype_digit((string) $correctionRequest->entity_key)
            && array_keys($requestedChanges) === ['contact_number']
            && array_keys($originalValues) === ['contact_number'];

        $formatValue = function ($value) {
            if ($value === null) {
                return 'Not provided';
            }

            if (is_bool($value)) {
                return $value ? 'Yes' : 'No';
            }

            if (is_array($value)) {
                return json_encode(
                    $value,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                );
            }

            return (string) $value;
        };
    @endphp

    <div class="mx-auto max-w-7xl space-y-4">

        {{-- Page heading --}}
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-bold tracking-tight text-slate-900">
                    Correction Request Details
                </h1>
                <p class="mt-1 text-xs text-slate-500">
                    Review the submitted correction and its associated information.
                </p>
            </div>

            <a href="{{ route('correction-requests.index') }}"
               class="aq-button-secondary inline-flex items-center justify-center gap-2 text-xs">
                <span aria-hidden="true">&larr;</span>
                Back to Correction Requests
            </a>
        </div>

        {{-- Request overview --}}
        <section class="aq-card overflow-hidden">
            <div class="flex flex-col gap-3 border-b border-slate-200 p-4 sm:flex-row sm:items-start sm:justify-between sm:px-5">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                        Correction Request
                    </p>

                    <h2 class="mt-1 text-base font-bold text-slate-900">
                        {{ $correctionRequest->number }}
                    </h2>

                    <p class="mt-1 text-xs text-slate-500">
                        {{ str_replace('_', ' ', $correctionRequest->correction_type) }}
                    </p>
                </div>

                <span class="inline-flex w-fit items-center rounded-md border px-3 py-1.5 text-xs font-semibold {{ $statusStyles[$status->value] ?? 'border-slate-200 bg-slate-50 text-slate-700' }}">
                    {{ $status->label() }}
                </span>
            </div>

            <div class="grid grid-cols-1 gap-5 p-4 sm:grid-cols-2 sm:p-5">
                <div>
                    <p class="text-xs text-slate-500">Request Number</p>
                    <p class="mt-1 text-sm font-semibold text-slate-800">
                        {{ $correctionRequest->number }}
                    </p>
                </div>

                <div>
                    <p class="text-xs text-slate-500">Date Submitted</p>
                    <p class="mt-1 text-sm font-semibold text-slate-800">
                        {{ $correctionRequest->created_at?->timezone('Asia/Manila')->format('F d, Y · h:i A') ?? '—' }}
                    </p>
                </div>

                <div>
                    <p class="text-xs text-slate-500">Requested By</p>
                    <p class="mt-1 text-sm font-semibold text-slate-800">
                        {{ $correctionRequest->requester?->full_name ?? 'Unknown employee' }}
                    </p>
                    <p class="mt-0.5 text-xs text-slate-500">
                        {{ $correctionRequest->requester?->employee_number ?? '—' }}
                    </p>
                </div>

                <div>
                    <p class="text-xs text-slate-500">Employee Role</p>
                    <p class="mt-1 text-sm font-semibold text-slate-800">
                        {{ $correctionRequest->requester?->role_label ?? '—' }}
                    </p>
                </div>

                <div>
                    <p class="text-xs text-slate-500">Affected Entity</p>
                    <p class="mt-1 text-sm font-semibold text-slate-800">
                        {{ $correctionRequest->entity_type }}
                    </p>
                </div>

                <div>
                    <p class="text-xs text-slate-500">Affected Record</p>
                    <p class="mt-1 text-sm font-semibold text-slate-800">
                        {{ $correctionRequest->entity_key }}
                    </p>
                </div>
            </div>
        </section>

        {{-- Requester's reason --}}
        <section class="aq-card overflow-hidden">
            <div class="border-b border-slate-200 px-4 py-3 sm:px-5">
                <h2 class="text-sm font-bold text-slate-800">
                    Reason for Correction
                </h2>
                <p class="mt-1 text-xs text-slate-500">
                    Explanation provided by the requesting employee.
                </p>
            </div>

            <div class="p-4 sm:p-5">
                <p class="whitespace-pre-line text-sm leading-6 text-slate-700">{{ $correctionRequest->reason }}</p>
            </div>
        </section>

        {{-- Values comparison --}}
        <section class="aq-card overflow-hidden">
            <div class="border-b border-slate-200 px-4 py-3 sm:px-5">
                <h2 class="text-sm font-bold text-slate-800">
                    Correction Details
                </h2>
                <p class="mt-1 text-xs text-slate-500">
                    Compare the original information with the requested changes.
                </p>
            </div>

            @if (count($fields))
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[600px] divide-y divide-slate-200">
                        <thead class="bg-slate-50">
                            <tr class="text-left text-xs font-semibold text-slate-600">
                                <th class="px-4 py-3">Field</th>
                                <th class="px-4 py-3">Original Value</th>
                                <th class="px-4 py-3">Requested Value</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-slate-200">
                            @foreach ($fields as $field)
                                <tr class="align-top">
                                    <td class="px-4 py-3 text-xs font-semibold text-slate-700">
                                        {{ ucwords(str_replace('_', ' ', $field)) }}
                                    </td>

                                    <td class="px-4 py-3 text-xs text-slate-600">
                                        <span class="block whitespace-pre-wrap break-words">
                                            {{ array_key_exists($field, $originalValues)
                                                ? $formatValue($originalValues[$field])
                                                : 'Not recorded' }}
                                        </span>
                                    </td>

                                    <td class="px-4 py-3 text-xs font-medium text-slate-800">
                                        <span class="block whitespace-pre-wrap break-words">
                                            {{ array_key_exists($field, $requestedChanges)
                                                ? $formatValue($requestedChanges[$field])
                                                : 'No change requested' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="p-5 text-sm text-slate-500">
                    No correction values were recorded.
                </div>
            @endif
        </section>

        {{-- Review information --}}
        @if ($correctionRequest->reviewed_at)
            <section class="aq-card overflow-hidden">
                <div class="border-b border-slate-200 px-4 py-3 sm:px-5">
                    <h2 class="text-sm font-bold text-slate-800">
                        Review Information
                    </h2>
                    <p class="mt-1 text-xs text-slate-500">
                        Administrator decision and review records.
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-5 p-4 sm:grid-cols-2 sm:p-5">
                    <div>
                        <p class="text-xs text-slate-500">Reviewed By</p>
                        <p class="mt-1 text-sm font-semibold text-slate-800">
                            {{ $correctionRequest->reviewer?->full_name ?? 'Unknown administrator' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-slate-500">Review Date</p>
                        <p class="mt-1 text-sm font-semibold text-slate-800">
                            {{ $correctionRequest->reviewed_at->timezone('Asia/Manila')->format('F d, Y · h:i A') }}
                        </p>
                    </div>

                    <div class="sm:col-span-2">
                        <p class="text-xs text-slate-500">Review Notes</p>
                        <p class="mt-1 whitespace-pre-line text-sm text-slate-700">
                            {{ $correctionRequest->review_notes ?: 'No review notes were recorded.' }}
                        </p>
                    </div>
                </div>
            </section>
        @endif

        {{-- Execution information --}}
        @if ($correctionRequest->executed_at)
            <section class="aq-card overflow-hidden">
                <div class="border-b border-slate-200 px-4 py-3 sm:px-5">
                    <div class="flex items-center gap-2">
                        <span class="flex h-7 w-7 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
                            &#10003;
                        </span>
                        <div>
                            <h2 class="text-sm font-bold text-slate-800">
                                Execution Information
                            </h2>
                            <p class="mt-0.5 text-xs text-emerald-700">
                                Correction successfully executed.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-5 p-4 sm:grid-cols-2 sm:p-5">
                    <div>
                        <p class="text-xs text-slate-500">Executed By</p>
                        <p class="mt-1 text-sm font-semibold text-slate-800">
                            {{ $correctionRequest->executor?->full_name ?? 'Unknown administrator' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-slate-500">Execution Date</p>
                        <p class="mt-1 text-sm font-semibold text-slate-800">
                            {{ $correctionRequest->executed_at->timezone('Asia/Manila')->format('F d, Y · h:i A') }}
                        </p>
                    </div>
                </div>
            </section>
        @endif

        {{-- Administrator review actions --}}
        @if ($correctionRequest->canBeReviewed())
            <section class="aq-card overflow-hidden">
                <div class="border-b border-slate-200 px-4 py-3 sm:px-5">
                    <h2 class="text-sm font-bold text-slate-800">
                        Review Correction Request
                    </h2>
                    <p class="mt-1 text-xs text-slate-500">
                        Approve or reject this request after reviewing the submitted information.
                    </p>
                </div>

                <div class="space-y-4 p-4 sm:p-5">
                    <div>
                        <label for="review_notes"
                               class="aq-label mb-1.5 block text-xs">
                            Review Notes
                        </label>

                        <textarea id="review_notes"
                                  name="review_notes"
                                  form="approve-form"
                                  rows="3"
                                  maxlength="5000"
                                  placeholder="Enter your review notes or decision explanation..."
                                  class="aq-input w-full text-sm"></textarea>

                        <p class="mt-1 text-[11px] text-slate-500">
                            Review notes are optional for approval but required for rejection.
                        </p>
                    </div>

                    <div class="flex flex-col gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
                        <form id="approve-form"
                              method="POST"
                              action="{{ route('correction-requests.approve', $correctionRequest) }}"
                              onsubmit="return confirm('Are you sure you want to approve this correction request?')">
                            @csrf
                            @method('PATCH')

                            <button type="submit"
                                    class="aq-button-primary w-full text-xs sm:w-auto">
                                Approve Request
                            </button>
                        </form>

                        <form id="reject-form"
                              method="POST"
                              action="{{ route('correction-requests.reject', $correctionRequest) }}"
                              onsubmit="return confirm('Are you sure you want to reject this correction request?')">
                            @csrf
                            @method('PATCH')

                            <input type="hidden"
                                   name="review_notes"
                                   id="rejection-review-notes">

                            <button type="submit"
                                    onclick="document.getElementById('rejection-review-notes').value = document.getElementById('review_notes').value"
                                    class="aq-button-secondary w-full border-red-200 text-red-700 hover:bg-red-50 sm:w-auto">
                                Reject Request
                            </button>
                        </form>
                    </div>
                </div>
            </section>

        @elseif ($correctionRequest->canBeExecuted())
            {{-- Execution action --}}
            <section class="aq-card overflow-hidden">
                <div class="border-b border-slate-200 px-4 py-3 sm:px-5">
                    <h2 class="text-sm font-bold text-slate-800">
                        Execute Approved Correction
                    </h2>
                    <p class="mt-1 text-xs text-slate-500">
                        This request has been approved. Execute it to apply the requested employee information change.
                    </p>
                </div>

                <div class="space-y-4 p-4 sm:p-5">
                    @if ($isExecutableCorrection)
                        <div class="rounded-lg border border-blue-200 bg-blue-50 p-3">
                            <p class="text-xs font-semibold text-blue-800">
                                Ready for execution
                            </p>
                            <p class="mt-1 text-xs leading-5 text-blue-700">
                                The approved contact-number correction will be applied to the affected employee record.
                                The system will verify that the original contact number has not changed.
                            </p>
                        </div>

                        <form method="POST"
                              action="{{ route('correction-requests.execute', $correctionRequest) }}"
                              onsubmit="return confirm('Execute this approved correction? This will permanently update the employee contact number and cannot be reversed through this request.')"
                              class="flex flex-col gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
                            @csrf
                            @method('PATCH')

                            <button type="submit"
                                    class="aq-button-primary w-full text-xs sm:w-auto">
                                Execute Correction
                            </button>
                        </form>
                    @else
                        <div class="rounded-lg border border-amber-200 bg-amber-50 p-3">
                            <p class="text-xs font-semibold text-amber-800">
                                Execution not yet supported
                            </p>
                            <p class="mt-1 text-xs leading-5 text-amber-700">
                                This correction type has been approved, but its execution rules have not yet been implemented.
                                No employee information will be changed.
                            </p>
                        </div>
                    @endif
                </div>
            </section>

        @else
            {{-- Completed request --}}
            <section class="aq-card p-4 sm:p-5">
                <h2 class="text-sm font-bold text-slate-800">
                    Review Completed
                </h2>
                <p class="mt-1 text-xs text-slate-500">
                    This correction request is {{ strtolower($status->label()) }}.
                    Its original submission and review records are read-only.
                </p>
            </section>
        @endif

        <p class="text-xs text-slate-500">
            Correction request records are protected. Original submissions cannot be edited or deleted.
        </p>

    </div>
</x-app-layout>
