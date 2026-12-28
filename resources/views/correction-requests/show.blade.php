<x-app-layout>
    @php
        $status = $correctionRequest->status;


        $originalValues = $correctionRequest->original_values ?? [];
        $requestedChanges = $correctionRequest->requested_changes ?? [];

        $fields = array_unique(array_merge(
            array_keys($originalValues),
            array_keys($requestedChanges)
        ));

        $field = strtolower($correctionRequest->correction_type);
        $isExecutableCorrection =
            $correctionRequest->entity_type === 'users'
            && (string) $correctionRequest->entity_key === (string) $correctionRequest->requested_by
            && isset(\App\Services\CorrectionService::PROFILE_FIELDS[$field])
            && array_keys($requestedChanges) === [$field]
            && array_keys($originalValues) === [$field];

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

    <div class="w-full max-w-none space-y-4">

        {{-- Page heading --}}
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="aq-page-title">
                    Correction Request Details
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Review the submitted correction and its associated information.
                </p>
            </div>

            <a href="{{ route('correction-requests.index') }}"
               class="aq-button-secondary inline-flex items-center justify-center gap-2 min-h-[42px]">
                <svg
                    class="h-4 w-4"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    aria-hidden="true"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="m15 18-6-6 6-6"
                    />
                </svg>
                Back to Correction Requests
            </a>
        </div>

        {{-- Request overview --}}
        <section class="aq-card overflow-hidden">

            <div class="border-b border-slate-100 px-4 py-3">

                <div class="flex flex-wrap items-center justify-between gap-2">

                    <h2 class="break-words text-base font-semibold text-slate-900">
                        {{ $correctionRequest->number }}
                    </h2>

                    <x-status-badge
                        :status="$status"
                        :label="$status->label()"
                    />

                </div>

                <p class="mt-1 text-xs text-slate-500">
                    {{ \Illuminate\Support\Str::headline(
                        strtolower($correctionRequest->correction_type)
                    ) }}
                </p>

            </div>

            <dl class="grid grid-cols-1 gap-x-5 gap-y-3 px-4 py-3 sm:grid-cols-2 xl:grid-cols-3">

                <div class="min-w-0">

                    <dt class="text-xs text-slate-500">
                        Requested By
                    </dt>

                    <dd class="mt-1 break-words text-xs font-semibold text-slate-800">
                        {{ $correctionRequest->requester?->full_name ?? 'Unknown employee' }}
                    </dd>

                    <dd class="mt-0.5 text-[11px] text-slate-500">
                        {{ $correctionRequest->requester?->employee_number ?? 'No employee number' }}
                    </dd>

                </div>

                <div class="min-w-0">

                    <dt class="text-xs text-slate-500">
                        Requester Role
                    </dt>

                    <dd class="mt-1 flex flex-wrap items-center gap-2">

                        <x-role-badge
                            :role="$correctionRequest->requester?->role"
                            :label="$correctionRequest->requester ? null : 'Unknown role'"
                        />

                        @if ($correctionRequest->requester?->designation)

                            <span class="text-xs font-medium text-slate-700">
                                {{ $correctionRequest->requester->designation->label() }}
                            </span>

                        @endif

                    </dd>

                </div>

                <div class="min-w-0">

                    <dt class="text-xs text-slate-500">
                        Date Submitted
                    </dt>

                    <dd class="mt-1 text-xs font-semibold text-slate-800">
                        {{ $correctionRequest->created_at?->timezone('Asia/Manila')->format('M d, Y · h:i A') ?? '—' }}
                    </dd>

                </div>

                <div class="min-w-0">

                    <dt class="text-xs text-slate-500">
                        Affected Record
                    </dt>

                    <dd class="mt-1">

                        <x-correction-record-label
                            :correction="$correctionRequest"
                        />

                    </dd>

                </div>

                <div class="min-w-0 sm:col-span-2">

                    <dt class="text-xs text-slate-500">
                        Reason for Correction
                    </dt>

                    <dd class="mt-1 whitespace-pre-line break-words text-xs leading-5 text-slate-700">
                        {{ $correctionRequest->reason }}
                    </dd>

                </div>

            </dl>

            {{-- Preserve technical record information --}}
            <details class="border-t border-slate-100">

                <summary class="cursor-pointer px-4 py-3 text-xs font-medium text-slate-600 hover:bg-slate-50">
                    Technical details
                </summary>

                <dl class="grid grid-cols-1 gap-3 bg-slate-50 px-4 py-3 sm:grid-cols-2">

                    <div>

                        <dt class="text-[11px] text-slate-500">
                            Database Table
                        </dt>

                        <dd class="mt-1 break-all font-mono text-xs text-slate-700">
                            {{ $correctionRequest->entity_type }}
                        </dd>

                    </div>

                    <div>

                        <dt class="text-[11px] text-slate-500">
                            Record ID
                        </dt>

                        <dd class="mt-1 break-all font-mono text-xs text-slate-700">
                            {{ $correctionRequest->entity_key }}
                        </dd>

                    </div>

                </dl>

            </details>

        </section>

        {{-- Values comparison --}}
        <section class="aq-card overflow-hidden">
            <div class="border-b border-slate-200 px-4 py-3 sm:px-5">
                <h2 class="text-base font-semibold text-slate-900">
                    Correction Details
                </h2>
                <p class="mt-1 text-xs text-slate-500">
                    Compare the original information with the requested changes.
                </p>
            </div>

            @if (count($fields))
                <x-record-cards>
                    <div class="overflow-x-auto">
                        <table role="table" class="aq-comparison w-full min-w-[600px] divide-y divide-slate-200">
                            <thead role="rowgroup" class="bg-slate-50">
                                <tr role="row" class="text-left text-xs font-semibold text-slate-600">
                                    <th role="columnheader" scope="col" class="px-4 py-3">Field</th>
                                    <th role="columnheader" scope="col" class="px-4 py-3">Original Value</th>
                                    <th role="columnheader" scope="col" class="px-4 py-3">Requested Value</th>
                                </tr>
                            </thead>

                            <tbody role="rowgroup" class="divide-y divide-slate-200">
                                @foreach ($fields as $field)
                                    <tr role="row" class="align-top">
                                        <td role="cell" class="px-4 py-3 text-xs font-semibold text-slate-700"><span class="aq-field-label" aria-hidden="true">Field</span>
                                            {{ ucwords(str_replace('_', ' ', $field)) }}
                                        </td>

                                        <td role="cell" class="px-4 py-3 text-xs text-slate-600"><span class="aq-field-label" aria-hidden="true">Original Value</span>
                                            <span class="block whitespace-pre-wrap break-words">{{ array_key_exists($field, $originalValues)
                                                    ? $formatValue($originalValues[$field])
                                                    : 'Not recorded' }}</span>
                                        </td>

                                        <td role="cell" class="px-4 py-3 text-xs font-medium text-slate-800"><span class="aq-field-label" aria-hidden="true">Requested Value</span>
                                            <span class="block whitespace-pre-wrap break-words">{{ array_key_exists($field, $requestedChanges)
                                                    ? $formatValue($requestedChanges[$field])
                                                    : 'No change requested' }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-record-cards>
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
                    <h2 class="text-base font-semibold text-slate-900">
                        Review Information
                    </h2>
                    <p class="mt-1 text-xs text-slate-500">
                        Administrator decision and review records.
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-x-5 gap-y-3 px-4 py-3 sm:grid-cols-2">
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
                            <h2 class="text-base font-semibold text-slate-900">
                                Execution Information
                            </h2>
                            <p class="mt-0.5 text-xs text-emerald-700">
                                Correction successfully executed.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-x-5 gap-y-3 px-4 py-3 sm:grid-cols-2">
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
                    <h2 class="text-base font-semibold text-slate-900">
                        Review Correction Request
                    </h2>
                    <p class="mt-1 text-xs text-slate-500">
                        Approve or reject this request after reviewing the submitted information.
                    </p>
                </div>

                <div class="space-y-4 p-4 sm:p-5">
                    <div>
                        <label for="review_notes"
                               class="aq-label mb-1.5 block">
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
                                    class="aq-button-primary w-full sm:w-auto min-h-[42px]">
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
                                    class="aq-button-secondary w-full border-red-200 text-red-700 hover:bg-red-50 sm:w-auto min-h-[42px]">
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
                    <h2 class="text-base font-semibold text-slate-900">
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
                                The approved profile correction will be applied to the affected employee record.
                                The system will verify that the original value has not changed.
                            </p>
                        </div>

                        <form method="POST"
                              action="{{ route('correction-requests.execute', $correctionRequest) }}"
                              onsubmit="return confirm('Execute this approved correction? This will permanently update the requested profile field and cannot be reversed through this request.')"
                              class="flex flex-col gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
                            @csrf
                            @method('PATCH')

                            <button type="submit"
                                    class="aq-button-primary w-full sm:w-auto min-h-[42px]">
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
            <section class="aq-card px-4 py-3">
                <h2 class="text-base font-semibold text-slate-900">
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
