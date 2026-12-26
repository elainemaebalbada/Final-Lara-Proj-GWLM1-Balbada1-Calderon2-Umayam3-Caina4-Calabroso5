<?php

namespace App\Services;

use App\Models\WaterRate;
use Illuminate\Validation\ValidationException;

class WaterRateEffectivePeriodService
{
    /**
     * Determine whether a tariff overlaps another tariff
     * belonging to the same classification.
     *
     * End dates are exclusive.
     * NULL end dates represent an unlimited period.
     * Cancelled tariffs are ignored.
     */
    public function hasOverlap(
        int $classificationId,
        string $effectiveFrom,
        ?string $effectiveUntil,
        ?int $ignoreWaterRateId = null
    ): bool {
        $query = WaterRate::query()
            ->where('classification_id', $classificationId)
            ->where('status', '!=', WaterRate::STATUS_CANCELLED);

        if ($ignoreWaterRateId !== null) {
            $query->where('id', '!=', $ignoreWaterRateId);
        }

        // Existing tariff must start before the candidate ends.
        if ($effectiveUntil !== null) {
            $query->whereDate(
                'effective_from',
                '<',
                $effectiveUntil
            );
        }

        // Existing tariff must have no end or end after
        // the candidate begins.
        $query->where(function ($builder) use ($effectiveFrom) {
            $builder->whereNull('effective_until')
                ->orWhereDate(
                    'effective_until',
                    '>',
                    $effectiveFrom
                );
        });

        return $query->exists();
    }

    /**
     * Reject overlapping tariff periods.
     */
    public function assertNoOverlap(
        int $classificationId,
        string $effectiveFrom,
        ?string $effectiveUntil,
        ?int $ignoreWaterRateId = null
    ): void {
        if ($this->hasOverlap(
            $classificationId,
            $effectiveFrom,
            $effectiveUntil,
            $ignoreWaterRateId
        )) {
            throw ValidationException::withMessages([
                'effective_from' => 'This tariff overlaps an existing tariff period '
                    .'for the selected classification. '
                    .'Please choose a non-overlapping effective period.',
            ]);
        }
    }
}
