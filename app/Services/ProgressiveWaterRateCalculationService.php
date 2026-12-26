<?php

namespace App\Services;

use InvalidArgumentException;

class ProgressiveWaterRateCalculationService
{
    private const CONSUMPTION_SCALE = 3;

    private const RATE_SCALE = 4;

    private const CALCULATION_SCALE = 7;

    private const ROUNDING_DIVISOR = 100000;

    public function __construct(
        private readonly WaterRateTierValidationService $tierValidator
    ) {}

    public function calculate(
        string|int|float $consumption,
        array $tiers
    ): array {
        $consumptionScaled = $this->toScaledInteger(
            $consumption,
            self::CONSUMPTION_SCALE,
            'Consumption'
        );

        if ($consumptionScaled < 0) {
            throw new InvalidArgumentException(
                'Consumption cannot be negative.'
            );
        }

        $tiers = $this->tierValidator->validate($tiers);

        $totalScaled = 0;
        $remainingConsumption = $consumptionScaled;
        $breakdown = [];

        foreach ($tiers as $tier) {
            if ($remainingConsumption === 0) {
                break;
            }

            $lowerBound = $this->toScaledInteger(
                $tier['lower_bound'],
                self::CONSUMPTION_SCALE,
                'Tier lower bound'
            );

            $upperBound = $tier['upper_bound'] === null
                ? null
                : $this->toScaledInteger(
                    $tier['upper_bound'],
                    self::CONSUMPTION_SCALE,
                    'Tier upper bound'
                );

            $rate = $this->toScaledInteger(
                $tier['rate_per_m3'],
                self::RATE_SCALE,
                'Rate per cubic meter'
            );

            $tierCapacity = $upperBound === null
                ? $remainingConsumption
                : $upperBound - $lowerBound;

            $quantity = min(
                $remainingConsumption,
                $tierCapacity
            );

            // Do not include tiers with zero consumption.
            if ($quantity === 0) {
                continue;
            }

            $chargeScaled = $this->multiplySafely(
                $quantity,
                $rate
            );

            $totalScaled = $this->addSafely(
                $totalScaled,
                $chargeScaled
            );

            $breakdown[] = [
                'tier_order' => (int) $tier['tier_order'],
                'lower_bound' => $this->formatScaled(
                    $lowerBound,
                    self::CONSUMPTION_SCALE
                ),
                'upper_bound' => $upperBound === null
                    ? null
                    : $this->formatScaled(
                        $upperBound,
                        self::CONSUMPTION_SCALE
                    ),
                'quantity' => $this->formatScaled(
                    $quantity,
                    self::CONSUMPTION_SCALE
                ),
                'rate_per_m3' => $this->formatScaled(
                    $rate,
                    self::RATE_SCALE
                ),
                'charge' => $this->formatScaled(
                    $chargeScaled,
                    self::CALCULATION_SCALE
                ),
            ];

            $remainingConsumption -= $quantity;
        }

        if ($remainingConsumption > 0) {
            throw new InvalidArgumentException(
                'The supplied tiers do not cover the consumption.'
            );
        }

        return [
            'consumption' => $this->formatScaled(
                $consumptionScaled,
                self::CONSUMPTION_SCALE
            ),
            'breakdown' => $breakdown,
            'total_before_rounding' => $this->formatScaled(
                $totalScaled,
                self::CALCULATION_SCALE
            ),
            'total' => $this->roundToMoney($totalScaled),
        ];
    }

    private function toScaledInteger(
        string|int|float $value,
        int $scale,
        string $field
    ): int {
        $value = trim((string) $value);

        if (! preg_match('/^\d+(?:\.\d+)?$/', $value)) {
            throw new InvalidArgumentException(
                $field.' must be a valid non-negative decimal.'
            );
        }

        [$whole, $fraction] = array_pad(
            explode('.', $value, 2),
            2,
            ''
        );

        if (strlen($fraction) > $scale) {
            throw new InvalidArgumentException(
                $field.' exceeds its allowed decimal precision.'
            );
        }

        $fraction = str_pad($fraction, $scale, '0');

        $factor = 10 ** $scale;

        if ((int) $whole > intdiv(PHP_INT_MAX, $factor)) {
            throw new InvalidArgumentException(
                $field.' exceeds the supported calculation range.'
            );
        }

        $wholeScaled = (int) $whole * $factor;
        $fractionScaled = (int) $fraction;

        return $this->addSafely(
            $wholeScaled,
            $fractionScaled
        );
    }

    private function multiplySafely(int $left, int $right): int
    {
        if (
            $left !== 0
            && $right > intdiv(PHP_INT_MAX, $left)
        ) {
            throw new InvalidArgumentException(
                'The tariff calculation exceeds the supported numeric range.'
            );
        }

        return $left * $right;
    }

    private function addSafely(int $left, int $right): int
    {
        if ($right > PHP_INT_MAX - $left) {
            throw new InvalidArgumentException(
                'The tariff total exceeds the supported numeric range.'
            );
        }

        return $left + $right;
    }

    private function roundToMoney(int $amountScaled): string
    {
        $cents = intdiv(
            $amountScaled,
            self::ROUNDING_DIVISOR
        );

        $remainder = $amountScaled % self::ROUNDING_DIVISOR;

        if ($remainder >= 50000) {
            $cents++;
        }

        return $this->formatScaled($cents, 2);
    }

    private function formatScaled(int $value, int $scale): string
    {
        $factor = 10 ** $scale;

        $whole = intdiv($value, $factor);
        $fraction = $value % $factor;

        return $whole.'.'.str_pad(
            (string) $fraction,
            $scale,
            '0',
            STR_PAD_LEFT
        );
    }
}
