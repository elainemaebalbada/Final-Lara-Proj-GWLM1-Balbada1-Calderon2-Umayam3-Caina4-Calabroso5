<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\ConcessionaireClassification;
use App\Models\User;
use App\Models\WaterRate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WaterRateActivationService
{
    public function __construct(
        private WaterRateEffectivePeriodService $periodValidator,
        private AuditService $auditService,
    ) {}

    /**
     * Approve a draft tariff for immediate or future activation.
     */
    public function activate(
        WaterRate $waterRate,
        User $actor,
        ?string $ipAddress = null,
    ): WaterRate {
        if (! $actor->exists || ! $actor->isActive() || ! $actor->isAdmin()) {
            abort(403, 'Only administrators can activate water tariffs.');
        }

        return DB::transaction(function () use (
            $waterRate,
            $actor,
            $ipAddress
        ) {
            ConcessionaireClassification::query()
                ->lockForUpdate()
                ->findOrFail($waterRate->classification_id);

            $lockedRate = WaterRate::query()
                ->lockForUpdate()
                ->findOrFail($waterRate->id);

            if (! $lockedRate->isDraft()) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft tariffs can be activated or scheduled.',
                ]);
            }

            $today = CarbonImmutable::now('Asia/Manila')->toDateString();

            $effectiveFrom = $lockedRate->effective_from->format('Y-m-d');

            $effectiveUntil = $lockedRate->effective_until?->format('Y-m-d');

            if (
                $effectiveUntil !== null
                && $effectiveUntil <= $today
            ) {
                throw ValidationException::withMessages([
                    'effective_until' => 'An expired tariff cannot be activated.',
                ]);
            }

            if ($effectiveFrom > $today) {
                $this->assertNoScheduledOverlap($lockedRate);

                $this->periodValidator->assertNoOverlap(
                    $lockedRate->classification_id,
                    $lockedRate->effective_from->format('Y-m-d'),
                    $lockedRate->effective_until?->format('Y-m-d'),
                    $lockedRate->id,
                    allowActiveReplacement: true
                );

                $lockedRate->update([
                    'status' => WaterRate::STATUS_SCHEDULED,
                ]);

                $this->auditService->record(
                    $actor,
                    'SCHEDULE',
                    'WaterRate',
                    $lockedRate->id,
                    'Water tariff approved and scheduled for future activation.',
                    ['status' => WaterRate::STATUS_DRAFT],
                    [
                        'status' => WaterRate::STATUS_SCHEDULED,
                        'effective_from' => $lockedRate->effective_from->format('Y-m-d'),
                        'classification_id' => $lockedRate->classification_id,
                    ],
                    null,
                    $ipAddress
                );

                return $lockedRate->fresh(['classification', 'tiers']);
            }

            $this->performActivation(
                $lockedRate,
                $actor,
                $actor,
                $ipAddress
            );

            return $lockedRate->fresh(['classification', 'tiers']);
        });
    }

    /**
     * Activate scheduled tariffs whose effective dates have arrived.
     */
    public function activateDueScheduled(
        ?CarbonImmutable $now = null
    ): int {
        $today = ($now ?? CarbonImmutable::now())->setTimezone('Asia/Manila')->toDateString();

        $scheduledRates = WaterRate::query()
            ->where('status', WaterRate::STATUS_SCHEDULED)
            ->whereDate('effective_from', '<=', $today)
            ->orderBy('effective_from')
            ->orderBy('id')
            ->get();

        $activatedCount = 0;

        foreach ($scheduledRates as $scheduledRate) {
            $activated = DB::transaction(function () use (
                $scheduledRate,
                $today
            ) {
                ConcessionaireClassification::query()
                    ->lockForUpdate()
                    ->findOrFail($scheduledRate->classification_id);

                $lockedRate = WaterRate::query()
                    ->lockForUpdate()
                    ->findOrFail($scheduledRate->id);

                if ($lockedRate->status !== WaterRate::STATUS_SCHEDULED) {
                    return false;
                }

                $effectiveUntil = $lockedRate->effective_until
                    ? CarbonImmutable::parse(
                        $lockedRate->effective_until->format('Y-m-d')
                    )
                    : null;

                if (
                    $effectiveUntil !== null
                    && $effectiveUntil->toDateString() <= $today
                ) {
                    return false;
                }

                $scheduleLog = ActivityLog::query()
                    ->where('action', 'SCHEDULE')
                    ->where('entity_type', 'WaterRate')
                    ->where('entity_key', (string) $lockedRate->id)
                    ->whereNotNull('user_id')
                    ->orderByDesc('id')
                    ->first();

                if ($scheduleLog === null) {
                    throw ValidationException::withMessages([
                        'status' => 'The approving administrator could not be verified.',
                    ]);
                }

                $approver = User::query()
                    ->findOrFail($scheduleLog->user_id);

                $this->performActivation(
                    $lockedRate,
                    $approver,
                    null,
                    null
                );

                return true;
            });

            if ($activated) {
                $activatedCount++;
            }
        }

        return $activatedCount;
    }

    /**
     * Reject overlapping future scheduled tariffs.
     *
     * An existing active tariff is allowed because its period
     * will be closed when the replacement actually activates.
     */
    private function assertNoScheduledOverlap(
        WaterRate $waterRate
    ): void {
        $query = WaterRate::query()
            ->where('classification_id', $waterRate->classification_id)
            ->where('status', WaterRate::STATUS_SCHEDULED)
            ->where('id', '!=', $waterRate->id);

        $query->where('effective_from', '<', $waterRate->effective_until ?? '9999-12-31');

        $query->where(function ($builder) use ($waterRate) {
            $builder->whereNull('effective_until')
                ->orWhere(
                    'effective_until',
                    '>',
                    $waterRate->effective_from
                );
        });

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'effective_from' => 'This tariff overlaps another scheduled tariff.',
            ]);
        }
    }

    /**
     * Perform all actual activation operations atomically.
     */
    private function performActivation(
        WaterRate $waterRate,
        User $authorizedBy,
        ?User $auditActor,
        ?string $ipAddress
    ): void {
        $this->preparePreviousActivePeriods(
            $waterRate,
            $auditActor,
            $ipAddress
        );

        $this->periodValidator->assertNoOverlap(
            $waterRate->classification_id,
            $waterRate->effective_from->format('Y-m-d'),
            $waterRate->effective_until?->format('Y-m-d'),
            $waterRate->id
        );

        $previousRates = WaterRate::query()
            ->where('classification_id', $waterRate->classification_id)
            ->where('status', WaterRate::STATUS_ACTIVE)
            ->where('id', '!=', $waterRate->id)
            ->lockForUpdate()
            ->get();

        foreach ($previousRates as $previousRate) {
            $previousRate->update([
                'status' => WaterRate::STATUS_SUPERSEDED,
            ]);

            $this->auditService->record(
                $auditActor,
                'SUPERSEDE',
                'WaterRate',
                $previousRate->id,
                'Previous active water tariff superseded by a replacement tariff.',
                ['status' => WaterRate::STATUS_ACTIVE],
                [
                    'status' => WaterRate::STATUS_SUPERSEDED,
                    'replacement_water_rate_id' => $waterRate->id,
                ],
                null,
                $ipAddress
            );
        }

        $previousStatus = $waterRate->status;

        $waterRate->update([
            'status' => WaterRate::STATUS_ACTIVE,
            'activated_by' => $authorizedBy->id,
            'activated_at' => CarbonImmutable::now(),
        ]);

        $this->auditService->record(
            $auditActor,
            'ACTIVATE',
            'WaterRate',
            $waterRate->id,
            'Water tariff successfully activated.',
            ['status' => $previousStatus],
            [
                'status' => WaterRate::STATUS_ACTIVE,
                'classification_id' => $waterRate->classification_id,
                'effective_from' => $waterRate->effective_from->format('Y-m-d'),
                'activated_by' => $authorizedBy->id,
            ],
            null,
            $ipAddress
        );
    }

    /**
     * Close the previous active tariff period at the replacement date.
     */
    private function preparePreviousActivePeriods(
        WaterRate $waterRate,
        ?User $actor,
        ?string $ipAddress
    ): void {
        $replacementDate = $waterRate->effective_from->format('Y-m-d');

        $previousRates = WaterRate::query()
            ->where('classification_id', $waterRate->classification_id)
            ->where('status', WaterRate::STATUS_ACTIVE)
            ->where('id', '!=', $waterRate->id)
            ->lockForUpdate()
            ->get();

        foreach ($previousRates as $previousRate) {
            if (
                $previousRate->effective_from->format('Y-m-d')
                >= $replacementDate
            ) {
                throw ValidationException::withMessages([
                    'effective_from' => 'A replacement tariff must start after the previous active tariff.',
                ]);
            }

            $oldUntil = $previousRate->effective_until?->format('Y-m-d');

            if ($oldUntil === null || $oldUntil > $replacementDate) {
                $previousRate->update([
                    'effective_until' => $replacementDate,
                ]);

                $this->auditService->record(
                    $actor,
                    'UPDATE_EFFECTIVE_PERIOD',
                    'WaterRate',
                    $previousRate->id,
                    'Previous active tariff period ended for a replacement tariff.',
                    ['effective_until' => $oldUntil],
                    ['effective_until' => $replacementDate],
                    null,
                    $ipAddress
                );
            }
        }
    }
}
