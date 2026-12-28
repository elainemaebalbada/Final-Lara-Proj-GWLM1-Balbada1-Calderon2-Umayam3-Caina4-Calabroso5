<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class WaterRateTierValidationService
{
    /**
     * Validate a complete progressive tier structure.
     */
    public function validate(array $tiers): array
    {
        $validated = Validator::make(
            ['tiers' => $tiers],
            [
                'tiers' => ['required', 'array', 'min:1'],
                'tiers.*.tier_order' => [
                    'required',
                    'integer',
                    'min:1',
                ],
                'tiers.*.lower_bound' => [
                    'required',
                    'numeric',
                    'decimal:0,3',
                    'min:0',
                    'max:99999999999.999',
                ],
                'tiers.*.upper_bound' => [
                    'present',
                    'nullable',
                    'numeric',
                    'decimal:0,3',
                    'min:0',
                    'max:99999999999.999',
                ],
                'tiers.*.rate_per_m3' => [
                    'required',
                    'numeric',
                    'decimal:0,4',
                    'min:0',
                    'max:99999999.9999',
                ],
            ]
        )->validate();

        $tiers = collect($validated['tiers'])
            ->sortBy('tier_order')
            ->values()
            ->all();

        $errors = [];
        $count = count($tiers);

        foreach ($tiers as $index => $tier) {
            $expectedOrder = $index + 1;

            if ((int) $tier['tier_order'] !== $expectedOrder) {
                $errors["tiers.$index.tier_order"] =
                    'Tier orders must be sequential, starting at 1.';
            }

            if (
                $index === 0
                && $this->scaled($tier['lower_bound'], 3) !== 0
            ) {
                $errors["tiers.$index.lower_bound"] =
                    'The first tier must start at zero.';
            }

            $isLast = $index === $count - 1;

            if (! $isLast && $tier['upper_bound'] === null) {
                $errors["tiers.$index.upper_bound"] =
                    'Only the final tier may have an unlimited upper bound.';
            }

            if ($isLast && $tier['upper_bound'] !== null) {
                $errors["tiers.$index.upper_bound"] =
                    'The final tier must have an unlimited upper bound.';
            }

            if ($tier['upper_bound'] !== null) {
                if (
                    $this->scaled($tier['upper_bound'], 3)
                    <= $this->scaled($tier['lower_bound'], 3)
                ) {
                    $errors["tiers.$index.upper_bound"] =
                        'The upper bound must exceed the lower bound.';
                }
            }

            if ($index > 0) {
                $previous = $tiers[$index - 1];

                if (
                    $previous['upper_bound'] !== null
                    && $this->scaled($tier['lower_bound'], 3)
                    !== $this->scaled($previous['upper_bound'], 3)
                ) {
                    $errors["tiers.$index.lower_bound"] =
                        'Tier boundaries must be contiguous.';
                }

                if (
                    $this->scaled($tier['rate_per_m3'], 4)
                    < $this->scaled($previous['rate_per_m3'], 4)
                ) {
                    $errors["tiers.$index.rate_per_m3"] =
                        'Rates must not decrease between tiers.';
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $tiers;
    }

    /**
     * Convert decimal values to integers for comparison.
     */
    private function scaled(string|int|float $value, int $scale): int
    {
        return \Brick\Math\BigDecimal::of((string) $value)
            ->toScale($scale)
            ->getUnscaledValue()
            ->toInt();
    }
}
