<?php

declare(strict_types=1);

namespace App\Services\Reconciliation;

use InvalidArgumentException;

final class ChannelVarianceCalculator
{
    private const CHANNELS = ['cash', 'ewallet', 'bank_transfer'];

    /**
     * Supply expected_* and verified_* fields as decimal strings.
     * A null verified amount means verification is still pending.
     *
     * @return array{variances: array<string, string|null>, net_variance: string|null, all_amounts_match: bool}
     */
    public function calculate(array $amounts): array
    {
        $variances = [];
        $net = '0.00';
        $matched = true;

        foreach (self::CHANNELS as $channel) {
            $expected = $this->amount($amounts, "expected_{$channel}");
            $verified = $this->amount($amounts, "verified_{$channel}", true);

            if ($verified === null) {
                $variances[$channel] = null;
                $net = null;
                $matched = false;

                continue;
            }

            $difference = bcsub($verified, $expected, 2);
            $variances[$channel] = $difference;
            $matched = $matched && $difference === '0.00';

            if ($net !== null) {
                $net = bcadd($net, $difference, 2);
            }
        }

        return [
            'variances' => $variances,
            'net_variance' => $net,
            'all_amounts_match' => $matched,
        ];
    }

    private function amount(array $amounts, string $key, bool $nullable = false): ?string
    {
        if (! array_key_exists($key, $amounts)) {
            throw new InvalidArgumentException("Missing field: {$key}");
        }

        $value = $amounts[$key];
        if ($nullable && $value === null) {
            return null;
        }

        if (! is_string($value) || ! preg_match('/\\A[0-9]{1,12}(?:\\.[0-9]{1,2})?\\z/', $value)) {
            throw new InvalidArgumentException("Invalid nonnegative NUMERIC(14,2) amount: {$key}");
        }

        return $value;
    }
}
