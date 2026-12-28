<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

class ProgressiveWaterRateCalculationService
{
    private const CONSUMPTION_SCALE = 3;

    private const RATE_SCALE = 4;

    private const CALCULATION_SCALE = 7;

    public function __construct(
        private readonly WaterRateTierValidationService $tierValidator
    ) {}

    /**
     * Charge only the interval [previouslyConsumed, previouslyConsumed + consumption).
     *
     * Defaults preserve the existing single-period calculation. For approved
     * catch-up billing, widen bounded tiers by the number of eligible periods.
     * For approved continuous ownership segments, supply prior tier consumption.
     * The caller establishes eligibility, identical applicable tariffs and
     * classifications, and absence of overlapping bill coverage.
     */
    public function calculate(
        string|int|float $consumption,
        array $tiers,
        int $eligiblePeriods = 1,
        string|int $previouslyConsumed = '0'
    ): array {
        if ($eligiblePeriods < 1) {
            throw new InvalidArgumentException('At least one eligible billing period is required.');
        }

        $quantity = $this->decimal($consumption, self::CONSUMPTION_SCALE, 'Consumption');
        $start = $this->decimal($previouslyConsumed, self::CONSUMPTION_SCALE, 'Previously consumed quantity');
        $end = $start->plus($quantity);

        $tiers = $this->tierValidator->validate($tiers);

        $total = BigDecimal::zero()->toScale(self::CALCULATION_SCALE);
        $covered = BigDecimal::zero()->toScale(self::CONSUMPTION_SCALE);
        $breakdown = [];

        foreach ($tiers as $tier) {
            $lower = $this->decimal($tier['lower_bound'], self::CONSUMPTION_SCALE, 'Tier lower bound')
                ->multipliedBy($eligiblePeriods)->toScale(self::CONSUMPTION_SCALE);
            $upper = $tier['upper_bound'] === null
                ? null
                : $this->decimal($tier['upper_bound'], self::CONSUMPTION_SCALE, 'Tier upper bound')
                    ->multipliedBy($eligiblePeriods)->toScale(self::CONSUMPTION_SCALE);
            $rate = $this->decimal($tier['rate_per_m3'], self::RATE_SCALE, 'Rate per cubic meter');

            $segmentStart = $start->compareTo($lower) >= 0 ? $start : $lower;
            $segmentEnd = $upper === null || $end->compareTo($upper) <= 0 ? $end : $upper;

            if ($segmentEnd->compareTo($segmentStart) <= 0) {
                continue;
            }

            $tierQuantity = $segmentEnd->minus($segmentStart)->toScale(self::CONSUMPTION_SCALE);
            $charge = $tierQuantity->multipliedBy($rate)->toScale(self::CALCULATION_SCALE);
            $covered = $covered->plus($tierQuantity);
            $total = $total->plus($charge);

            $breakdown[] = [
                'tier_order' => (int) $tier['tier_order'],
                'lower_bound' => (string) $lower,
                'upper_bound' => $upper === null ? null : (string) $upper,
                'quantity' => (string) $tierQuantity,
                'rate_per_m3' => (string) $rate,
                'charge' => (string) $charge,
            ];
        }

        if ($covered->compareTo($quantity) !== 0) {
            throw new InvalidArgumentException('The supplied tiers do not cover the consumption.');
        }

        // Sum at seven decimal places before rounding the charge for this bill.
        $rounded = $total->toScale(2, RoundingMode::HALF_UP);

        // Match the approved NUMERIC(14,2) issued bill total. Never silently
        // truncate a calculation that the financial persistence layer cannot hold.
        if ($rounded->compareTo('999999999999.99') > 0) {
            throw new InvalidArgumentException('The tariff calculation exceeds the supported bill amount.');
        }

        return [
            'consumption' => (string) $quantity,
            'breakdown' => $breakdown,
            'total_before_rounding' => (string) $total,
            'total' => (string) $rounded,
            'rounding_adjustment' => (string) $rounded->minus($total)->toScale(self::CALCULATION_SCALE),
            'eligible_periods' => $eligiblePeriods,
            'previously_consumed' => (string) $start,
        ];
    }

    private function decimal(string|int|float $value, int $scale, string $field): BigDecimal
    {
        // Accept the existing integer/float callers for compatibility, but
        // authoritative billing inputs must be supplied as decimal strings.
        $value = trim((string) $value);

        if (! preg_match('/^\d+(?:\.\d+)?$/D', $value)) {
            throw new InvalidArgumentException($field.' must be a valid non-negative decimal.');
        }

        $fraction = explode('.', $value, 2)[1] ?? '';

        if (strlen($fraction) > $scale) {
            throw new InvalidArgumentException($field.' exceeds its allowed decimal precision.');
        }

        return BigDecimal::of($value)->toScale($scale);
    }
}
