<?php

namespace App\Services;

use App\Models\WaterRate;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class WaterRateHistoricalRetrievalService
{
    /**
     * Retrieve the tariff applicable to a classification
     * on a specified billing date.
     *
     * Effective end dates are exclusive.
     *
     * Historical superseded tariffs remain retrievable.
     * Draft, scheduled and cancelled tariffs are excluded.
     */
    public function findApplicable(
        int $classificationId,
        string $billingDate
    ): ?WaterRate {
        try {
            $date = CarbonImmutable::createFromFormat(
                '!Y-m-d',
                $billingDate
            );
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException(
                'Billing date must use the YYYY-MM-DD format.',
                previous: $exception
            );
        }

        if (
            $date === false
            || $date->format('Y-m-d') !== $billingDate
        ) {
            throw new InvalidArgumentException(
                'Billing date must be a valid date in YYYY-MM-DD format.'
            );
        }

        return WaterRate::query()
            ->with('tiers')
            ->where('classification_id', $classificationId)
            ->whereIn('status', [
                WaterRate::STATUS_ACTIVE,
                WaterRate::STATUS_SUPERSEDED,
            ])
            ->whereDate('effective_from', '<=', $billingDate)
            ->where(function ($query) use ($billingDate) {
                $query->whereNull('effective_until')
                    ->orWhereDate(
                        'effective_until',
                        '>',
                        $billingDate
                    );
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('version')
            ->first();
    }
}
