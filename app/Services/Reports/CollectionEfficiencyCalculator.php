<?php

declare(strict_types=1);

namespace App\Services\Reports;

use InvalidArgumentException;

final class CollectionEfficiencyCalculator
{
    /**
     * Pass one row per selected bill using authoritative values at the same cutoff.
     * Returns a percentage string, or null for N/A.
     *
     * @param  iterable<array{net_payable: string, effective_settlement: string}>  $bills
     */
    public function percentage(iterable $bills): ?string
    {
        $total = '0.00';
        $collected = '0.00';

        foreach ($bills as $bill) {
            if (! is_array($bill)) {
                throw new InvalidArgumentException('Each bill must be an array.');
            }

            $payable = $this->amount($bill, 'net_payable');
            $settled = $this->amount($bill, 'effective_settlement');

            // Excess on one bill cannot cover another bill in this metric.
            $capped = bccomp($settled, $payable, 2) > 0 ? $payable : $settled;
            $total = bcadd($total, $payable, 2);
            $collected = bcadd($collected, $capped, 2);
        }

        if (bccomp($total, '0', 2) === 0) {
            return null;
        }

        $percent = bcdiv(bcmul($collected, '100', 2), $total, 3);

        return bcadd($percent, '0.005', 2);
    }

    private function amount(array $bill, string $field): string
    {
        $value = $bill[$field] ?? null;
        if (! is_string($value) || ! preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', $value)) {
            throw new InvalidArgumentException("Expected a nonnegative decimal string for {$field}.");
        }

        return $value;
    }
}
