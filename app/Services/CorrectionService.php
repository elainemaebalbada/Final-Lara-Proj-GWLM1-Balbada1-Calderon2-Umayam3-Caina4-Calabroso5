<?php

namespace App\Services;

use App\Enums\CorrectionStatus;
use App\Models\CorrectionRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;

class CorrectionService
{
    public function __construct(
        private readonly AuditService $auditService,
    ) {}

    public function submit(
        User $requester,
        string $entityType,
        string $entityKey,
        string $correctionType,
        string $reason,
        array $requestedChanges,
        array $originalValues,
        ?string $ipAddress = null,
    ): CorrectionRequest {
        return DB::transaction(function () use (
            $requester,
            $entityType,
            $entityKey,
            $correctionType,
            $reason,
            $requestedChanges,
            $originalValues,
            $ipAddress,
        ): CorrectionRequest {
            $requester = User::query()
                ->findOrFail($requester->getKey());

            $this->authorizeRequester($requester);

            $validated = Validator::make([
                'entity_type' => trim($entityType),
                'entity_key' => trim($entityKey),
                'correction_type' => trim($correctionType),
                'reason' => trim($reason),
                'requested_changes' => $requestedChanges,
                'original_values' => $originalValues,
            ], [
                'entity_type' => ['required', 'string', 'max:80'],
                'entity_key' => ['required', 'string', 'max:100'],
                'correction_type' => ['required', 'string', 'max:80'],
                'reason' => ['required', 'string'],
                'requested_changes' => ['required', 'array', 'min:1'],
                'original_values' => ['required', 'array', 'min:1'],
            ])->validate();

            $correctionRequest = CorrectionRequest::create([
                ...$validated,
                'number' => $this->generateNumber(),
                'requested_by' => $requester->id,
            ]);

            $this->auditService->record(
                actor: $requester,
                action: 'CORRECTION_REQUESTED',
                entityType: 'correction_requests',
                entityKey: $correctionRequest->id,
                description: sprintf(
                    'Correction request %s was submitted.',
                    $correctionRequest->number,
                ),
                newValues: [
                    'number' => $correctionRequest->number,
                    'status' => CorrectionStatus::PENDING->value,
                    'entity_type' => $correctionRequest->entity_type,
                    'entity_key' => $correctionRequest->entity_key,
                    'correction_type' => $correctionRequest->correction_type,
                ],
                reason: $correctionRequest->reason,
                ipAddress: $ipAddress,
            );

            return $correctionRequest->refresh();
        });
    }

    public function approve(
        User $reviewer,
        int $correctionRequestId,
        ?string $reviewNotes = null,
        ?string $ipAddress = null,
    ): CorrectionRequest {
        return $this->review(
            reviewer: $reviewer,
            correctionRequestId: $correctionRequestId,
            decision: CorrectionStatus::APPROVED,
            reviewNotes: $reviewNotes,
            ipAddress: $ipAddress,
        );
    }

    public function reject(
        User $reviewer,
        int $correctionRequestId,
        string $reviewNotes,
        ?string $ipAddress = null,
    ): CorrectionRequest {
        return $this->review(
            reviewer: $reviewer,
            correctionRequestId: $correctionRequestId,
            decision: CorrectionStatus::REJECTED,
            reviewNotes: $reviewNotes,
            ipAddress: $ipAddress,
        );
    }

    private function review(
        User $reviewer,
        int $correctionRequestId,
        CorrectionStatus $decision,
        ?string $reviewNotes,
        ?string $ipAddress,
    ): CorrectionRequest {
        return DB::transaction(function () use (
            $reviewer,
            $correctionRequestId,
            $decision,
            $reviewNotes,
            $ipAddress,
        ): CorrectionRequest {
            $reviewer = User::query()
                ->findOrFail($reviewer->getKey());

            $this->authorizeReviewer($reviewer);

            $correctionRequest = CorrectionRequest::query()
                ->lockForUpdate()
                ->findOrFail($correctionRequestId);

            if (
                $decision === CorrectionStatus::APPROVED
                && (int) $correctionRequest->requested_by
                    === (int) $reviewer->id
            ) {
                throw new AuthorizationException(
                    'Administrators cannot approve their own correction requests.'
                );
            }

            if (! $correctionRequest->canBeReviewed()) {
                throw ValidationException::withMessages([
                    'status' => [
                        'Only pending correction requests can be reviewed.',
                    ],
                ]);
            }

            $reviewNotes = $reviewNotes === null
                ? null
                : trim($reviewNotes);

            if ($reviewNotes === '') {
                $reviewNotes = null;
            }

            if (
                $decision === CorrectionStatus::REJECTED
                && $reviewNotes === null
            ) {
                throw ValidationException::withMessages([
                    'review_notes' => [
                        'A reason is required when rejecting a correction request.',
                    ],
                ]);
            }

            $oldValues = [
                'status' => $correctionRequest->status->value,
                'reviewed_by' => $correctionRequest->reviewed_by,
            ];

            $correctionRequest->forceFill([
                'status' => $decision,
                'reviewed_by' => $reviewer->id,
                'review_notes' => $reviewNotes,
                'reviewed_at' => now(),
            ])->save();

            $action = match ($decision) {
                CorrectionStatus::APPROVED => 'CORRECTION_APPROVED',

                CorrectionStatus::REJECTED => 'CORRECTION_REJECTED',

                default => throw new LogicException(
                    'Unsupported review decision.'
                ),
            };

            $this->auditService->record(
                actor: $reviewer,
                action: $action,
                entityType: 'correction_requests',
                entityKey: $correctionRequest->id,
                description: sprintf(
                    'Correction request %s was %s.',
                    $correctionRequest->number,
                    strtolower($decision->value),
                ),
                oldValues: $oldValues,
                newValues: [
                    'status' => $decision->value,
                    'reviewed_by' => $reviewer->id,
                ],
                reason: $reviewNotes,
                ipAddress: $ipAddress,
            );

            return $correctionRequest->refresh();
        });
    }

    private function authorizeRequester(User $requester): void
    {
        if (
            ! $requester->isStaff()
            || ! $requester->isActive()
            || $requester->requiresPasswordChange()
            || ! (
                $requester->isCollector()
                || $requester->isTreasurer()
                || $requester->isMeterReader()
            )
        ) {
            throw new AuthorizationException(
                'Only authorized active staff can submit correction requests.'
            );
        }
    }

    private function authorizeReviewer(User $reviewer): void
    {
        if (
            ! $reviewer->isAdmin()
            || ! $reviewer->isActive()
            || $reviewer->requiresPasswordChange()
        ) {
            throw new AuthorizationException(
                'Only authorized active administrators can review correction requests.'
            );
        }
    }

    private function generateNumber(): string
    {
        $period = now('Asia/Manila')->format('Ym');

        $prefix = 'AQ-COR-'.$period.'-';

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::select(
                'SELECT pg_advisory_xact_lock(11012, CAST(? AS integer))',
                [(int) $period],
            );
        }

        $latestNumber = CorrectionRequest::query()
            ->where('number', 'like', $prefix.'%')
            ->orderByDesc('number')
            ->value('number');

        $sequence = $latestNumber === null
            ? 1
            : ((int) substr($latestNumber, -5)) + 1;

        if ($sequence > 99999) {
            throw ValidationException::withMessages([
                'number' => [
                    'The monthly correction request number limit has been reached.',
                ],
            ]);
        }

        return $prefix.str_pad(
            (string) $sequence,
            5,
            '0',
            STR_PAD_LEFT,
        );
    }
}
