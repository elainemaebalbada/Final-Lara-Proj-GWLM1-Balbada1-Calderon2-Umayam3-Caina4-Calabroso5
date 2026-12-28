<?php

namespace App\Services;

use App\Enums\MeterIssueStatus;
use App\Models\Concessionaire;
use App\Models\MeterIssue;
use App\Models\User;
use App\Support\WaterOperationsAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MeterIssueService
{
    /**
     * Supported meter issue types.
     */
    private const ISSUE_TYPES = [
        'LEAKAGE',
        'DAMAGED_METER',
        'FAULTY_READING',
        'TAMPERING',
        'NO_WATER_FLOW',
        'OTHER',
    ];

    public function __construct(
        private readonly AuditService $auditService
    ) {}

    /**
     * Report a new meter issue.
     */
    public function report(
        array $data,
        User $actor
    ): MeterIssue {
        if ($actor->exists) {
            abort_unless(WaterOperationsAccess::allows($actor, 'record'), 403);
        }


        $validator = Validator::make($data, [
            'meter_number' => [
                'required',
                'string',
                'max:50',
                'exists:concessionaires,meter_number',
            ],

            'issue_type' => [
                'required',
                'string',
                'in:'.implode(',', self::ISSUE_TYPES),
            ],

            'description' => [
                'required',
                'string',
                'min:5',
                'max:5000',
            ],

            'reported_at' => [
                'required',
                'date_format:Y-m-d',
                'before_or_equal:'.now('Asia/Manila')->toDateString(),
            ],
        ], [
            'meter_number.exists' =>
                'The selected meter does not exist.',

            'issue_type.in' =>
                'Please select a valid meter issue type.',

            'reported_at.before_or_equal' =>
                'The reported date cannot be in the future.',
        ]);

        $validated = $validator->validate();

        if (! $actor->exists) {
            throw ValidationException::withMessages([
                'reported_by' =>
                    'A valid authenticated employee is required.',
            ]);
        }

        return DB::transaction(function () use (
            $validated,
            $actor
        ) {

            // Lock the concessionaire during issue registration.
            $meter = Concessionaire::query()
                ->where(
                    'meter_number',
                    $validated['meter_number']
                )
                ->lockForUpdate()
                ->firstOrFail();

            $issue = MeterIssue::create([
                'meter_number' => $meter->meter_number,

                'issue_type' => $validated['issue_type'],

                'description' => trim(
                    $validated['description']
                ),

                'reported_at' => $validated['reported_at'],

                'status' => MeterIssueStatus::REPORTED,

                'resolution' => null,

                'resolved_at' => null,

                'reported_by' => $actor->id,

                'resolved_by' => null,
            ]);

            // Record the operation in the shared audit system.
            $this->auditService->record(
                actor: $actor,
                action: 'METER_ISSUE_REPORTED',
                entityType: 'MeterIssue',
                entityKey: $issue->id,
                description: 'A meter issue was reported.',
                oldValues: null,
                newValues: [
                    'meter_number' => $issue->meter_number,
                    'issue_type' => $issue->issue_type,
                    'description' => $issue->description,
                    'reported_at' => $issue->reported_at->toDateString(),
                    'status' => $issue->status->value,
                ],
            );

            return $issue->load([
                'concessionaire',
                'reportedBy',
            ]);
        });
    }

    /**
     * Move a meter issue to another permitted status.
     */
    public function changeStatus(
        MeterIssue $meterIssue,
        MeterIssueStatus $newStatus,
        User $actor,
        ?string $resolution = null
    ): MeterIssue {
        if ($actor->exists) {
            abort_unless(WaterOperationsAccess::allows($actor, 'administer'), 403);
        }


        if (! $actor->exists) {
            throw ValidationException::withMessages([
                'actor' => 'A valid authenticated employee is required.',
            ]);
        }

        if (
            $resolution !== null
            && mb_strlen(trim($resolution)) > 5000
        ) {
            throw ValidationException::withMessages([
                'resolution' =>
                    'The resolution must not exceed 5000 characters.',
            ]);
        }

        return DB::transaction(function () use (
            $meterIssue,
            $newStatus,
            $actor,
            $resolution
        ) {

            // Reload and lock the issue to prevent concurrent updates.
            $issue = MeterIssue::query()
                ->whereKey($meterIssue->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $previousStatus = $issue->status;

            // Prevent duplicate and invalid transitions.
            if (
                ! $previousStatus->canTransitionTo($newStatus)
            ) {
                throw ValidationException::withMessages([
                    'status' =>
                        'The requested meter issue status transition is not permitted.',
                ]);
            }

            $resolution = $resolution !== null
                ? trim($resolution)
                : null;

            // A resolved issue must include its resolution details.
            if (
                $newStatus === MeterIssueStatus::RESOLVED
                && (
                    $resolution === null
                    || mb_strlen($resolution) < 5
                )
            ) {
                throw ValidationException::withMessages([
                    'resolution' =>
                        'Please provide a resolution of at least five characters.',
                ]);
            }

            // Update the issue.
            $issue->status = $newStatus;

            // Preserve resolution information when supplied.
            if ($resolution !== null) {
                $issue->resolution = $resolution;
            }

            // Set resolution attribution for final statuses.
            if ($newStatus->isFinal()) {
                $issue->resolved_at = now();
                $issue->resolved_by = $actor->id;
            }

            $issue->save();

            // Record the status transition.
            $this->auditService->record(
                actor: $actor,
                action: 'METER_ISSUE_STATUS_CHANGED',
                entityType: 'MeterIssue',
                entityKey: $issue->id,
                description: sprintf(
                    'Meter issue status changed from %s to %s.',
                    $previousStatus->value,
                    $newStatus->value
                ),
                oldValues: [
                    'status' => $previousStatus->value,
                ],
                newValues: [
                    'status' => $newStatus->value,
                    'resolution' => $issue->resolution,
                    'resolved_by' => $issue->resolved_by,
                    'resolved_at' => $issue->resolved_at?->toIso8601String(),
                ],
            );

            return $issue->load([
                'concessionaire',
                'reportedBy',
                'resolvedBy',
            ]);
        });
    }

    /**
     * Place a reported issue under inspection.
     */
    public function startInspection(
        MeterIssue $meterIssue,
        User $actor
    ): MeterIssue {

        return $this->changeStatus(
            $meterIssue,
            MeterIssueStatus::UNDER_INSPECTION,
            $actor
        );
    }

    /**
     * Resolve a meter issue.
     */
    public function resolve(
        MeterIssue $meterIssue,
        string $resolution,
        User $actor
    ): MeterIssue {

        return $this->changeStatus(
            $meterIssue,
            MeterIssueStatus::RESOLVED,
            $actor,
            $resolution
        );
    }

    /**
     * Cancel a reported or inspected meter issue.
     */
    public function cancel(
        MeterIssue $meterIssue,
        User $actor,
        ?string $reason = null
    ): MeterIssue {

        return $this->changeStatus(
            $meterIssue,
            MeterIssueStatus::CANCELLED,
            $actor,
            $reason
        );
    }
}
