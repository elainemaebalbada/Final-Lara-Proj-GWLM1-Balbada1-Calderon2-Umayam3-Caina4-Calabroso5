<?php

namespace App\Services;

use App\Rules\PhilippineMobileNumber;
use App\Enums\CorrectionStatus;
use App\Models\CorrectionRequest;
use App\Models\Remittance;
use App\Models\User;
use App\Services\Billing\FinancialCorrectionService;
use App\Services\Reconciliation\RemittanceCorrectionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;

class CorrectionService
{
    public const PROFILE_FIELDS = [
        'first_name' => 'First name',
        'middle_name' => 'Middle name',
        'last_name' => 'Last name',
        'contact_number' => 'Contact number',
    ];

    private function profileField(string $type, array $changes): string
    {
        $field = strtolower($type);
        if (! isset(self::PROFILE_FIELDS[$field]) || strtoupper($field) !== $type
            || array_keys($changes) !== [$field]) {
            throw ValidationException::withMessages(['field' => 'Select one supported profile field.']);
        }

        Validator::make($changes, [
            $field => [
                'present',
                in_array($field, ['first_name', 'last_name'], true) ? 'required' : 'nullable',
                'string',
                $field === 'contact_number' ? new PhilippineMobileNumber() : 'max:100',
            ],
        ])->validate();

        return $field;
    }

    public function __construct(
        private readonly AuditService $auditService,
        private readonly EmployeeManagementService $employeeService,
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
                ->lockForUpdate()
                ->findOrFail($requester->getKey());

            $this->authorizeRequester($requester);

            if (in_array($correctionType, [
                FinancialCorrectionService::ADJUSTMENT, FinancialCorrectionService::REVERSAL,
                FinancialCorrectionService::CANCELLATION, RemittanceCorrectionService::VOID,
            ], true) && ! ($requester->isCollector() || $requester->isTreasurer())) {
                throw new AuthorizationException('Only authorized financial staff can request financial corrections.');
            }

            if (trim($entityType) === 'users') {
                if (trim($entityKey) !== (string) $requester->id) {
                    throw new AuthorizationException('You can request changes only to your own profile.');
                }

                $field = $this->profileField($correctionType, $requestedChanges);
                $value = $requestedChanges[$field];
                if (is_string($value)) {
                    $value = trim($value) === '' ? null : trim($value);
                }
                $requestedChanges = [$field => $value];
                $originalValues = [$field => $requester->{$field}];

                if ($originalValues === $requestedChanges) {
                    throw ValidationException::withMessages(['value' => 'Enter a different value.']);
                }

                // The employee row lock serializes concurrent submissions for this user.
                if (CorrectionRequest::query()
                    ->where('entity_type', 'users')
                    ->where('entity_key', (string) $requester->id)
                    ->where('correction_type', $correctionType)
                    ->where('status', CorrectionStatus::PENDING->value)
                    ->exists()) {
                    throw ValidationException::withMessages(['field' => 'A request for this field is already pending.']);
                }
            }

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

    /**
     * Execute one approved employee profile correction.
     */
    public function execute(
        User $executor,
        int $correctionRequestId,
        ?string $ipAddress = null,
    ): CorrectionRequest {
        // Financial records use connection-first locking before locking the
        // correction request. Preserve the existing profile workflow below.
        $candidate = CorrectionRequest::query()->findOrFail($correctionRequestId);
        if (FinancialCorrectionService::supports($candidate)) {
            return app(FinancialCorrectionService::class)->execute($executor, $correctionRequestId, $ipAddress);
        }
        if (RemittanceCorrectionService::supports($candidate)) {
            return app(RemittanceCorrectionService::class)->execute($executor, $correctionRequestId, $ipAddress);
        }

        return DB::transaction(function () use (
            $executor,
            $correctionRequestId,
            $ipAddress,
        ): CorrectionRequest {
            $executor = User::query()
                ->findOrFail($executor->getKey());

            $this->authorizeReviewer($executor);

            $correctionRequest = CorrectionRequest::query()
                ->lockForUpdate()
                ->findOrFail($correctionRequestId);

            if (! $correctionRequest->canBeExecuted()) {
                throw ValidationException::withMessages([
                    'status' => [
                        'Only approved correction requests can be executed.',
                    ],
                ]);
            }

            if ($correctionRequest->entity_type !== 'users'
                || (string) $correctionRequest->entity_key !== (string) $correctionRequest->requested_by) {
                throw ValidationException::withMessages(['correction' => 'Unsupported correction target.']);
            }

            $changes = $correctionRequest->requested_changes ?? [];
            $original = $correctionRequest->original_values ?? [];
            $field = $this->profileField($correctionRequest->correction_type, $changes);
            if (array_keys($original) !== [$field]) {
                throw ValidationException::withMessages(['correction' => 'Invalid original field.']);
            }

            // Acquire the employee management lock before taking an employee row lock.
            $this->employeeService->lockEmployeeManagement();
            $employee = User::query()->lockForUpdate()->findOrFail($correctionRequest->requested_by);
            $expectedValue = $original[$field];
            if ($employee->{$field} !== $expectedValue) {
                throw ValidationException::withMessages([
                    $field => 'This field has changed since submission. Review the current profile before proceeding.',
                ]);
            }

            $attributes = $employee->only(['first_name', 'middle_name', 'last_name', 'contact_number', 'email']);
            $attributes[$field] = $changes[$field];
            $attributes['reason'] = $correctionRequest->reason;
            $updatedEmployee = $this->employeeService->update(
                actor: $executor,
                employeeId: $employee->id,
                attributes: $attributes,
                ipAddress: $ipAddress,
            );

            $correctionRequest->forceFill([
                'status' => CorrectionStatus::EXECUTED,
                'executed_by' => $executor->id,
                'executed_at' => now(),
            ])->save();

            $this->auditService->record(
                actor: $executor,
                action: 'CORRECTION_EXECUTED',
                entityType: 'correction_requests',
                entityKey: $correctionRequest->id,
                description: sprintf(
                    'Correction request %s was executed for employee %s.',
                    $correctionRequest->number,
                    $updatedEmployee->employee_number,
                ),
                oldValues: [
                    'status' => CorrectionStatus::APPROVED->value,
                    $field => $expectedValue,
                ],
                newValues: [
                    'status' => CorrectionStatus::EXECUTED->value,
                    $field => $updatedEmployee->{$field},
                    'executed_by' => $executor->id,
                ],
                reason: $correctionRequest->reason,
                ipAddress: $ipAddress,
            );

            return $correctionRequest->refresh();
        });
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

            if ($decision === CorrectionStatus::APPROVED && RemittanceCorrectionService::supports($correctionRequest)) {
                if (! ctype_digit((string) $correctionRequest->entity_key) || (int) $correctionRequest->entity_key < 1) {
                    throw ValidationException::withMessages(['correction' => 'Invalid remittance correction target.']);
                }
                if (Remittance::query()->whereKey((int) $correctionRequest->entity_key)->where('collector_id', $reviewer->id)->exists()) {
                    throw new AuthorizationException('Administrators cannot approve the void of their own remittance.');
                }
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
