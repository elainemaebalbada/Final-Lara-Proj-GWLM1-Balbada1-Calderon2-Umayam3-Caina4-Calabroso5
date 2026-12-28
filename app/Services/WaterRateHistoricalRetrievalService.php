<?php

namespace App\Services;

use App\Models\WaterRate;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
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

        $matches = WaterRate::query()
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
            ->limit(2)
            ->get();

        if ($matches->count() > 1) {
            throw ValidationException::withMessages([
                'water_rate_id' => 'More than one effective tariff matches this billing date. Review tariff history before billing.',
            ]);
        }

        return $matches->first();
    }

    /**
     * Billing may never silently continue without a unique applicable tariff.
     */
    public function resolveForBillingPeriod(
        int $classificationId,
        string $billingPeriod
    ): WaterRate {
        if (! str_ends_with($billingPeriod, '-01')) {
            throw ValidationException::withMessages([
                'billing_period' => 'The billing period must begin on the first day of the month.',
            ]);
        }

        $rate = $this->findApplicable($classificationId, $billingPeriod);

        if ($rate === null) {
            throw ValidationException::withMessages([
                'water_rate_id' => 'No effective tariff exists for the classification and billing period.',
            ]);
        }

        return $rate;
    }
}
