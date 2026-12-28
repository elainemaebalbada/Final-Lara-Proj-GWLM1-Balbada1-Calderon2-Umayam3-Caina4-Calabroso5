<?php

declare(strict_types=1);

namespace App\Services\Reconciliation;

use App\Enums\DiscrepancyType;

final class DiscrepancyClassifier
{
    public function __construct(
        private readonly ChannelVarianceCalculator $calculator = new ChannelVarianceCalculator,
    ) {}

    /**
     * Preview amount differences only. Pending channels are never treated as zero.
     * Reference and evidence checks remain separate from monetary differences.
     */
    public function classify(array $amounts): array
    {
        $result = $this->calculator->calculate($amounts);
        $differences = [];
        $pending = [];

        foreach ($result['variances'] as $channel => $variance) {
            $method = strtoupper($channel);

            if ($variance === null) {
                $pending[] = $method;

                continue;
            }

            $sign = bccomp($variance, '0', 2);

            if ($sign === 0) {
                continue;
            }

            $type = $sign < 0 ? DiscrepancyType::SHORTAGE : DiscrepancyType::OVERAGE;

            $differences[] = [
                'type' => $type->value,
                'payment_method' => $method,
                'expected_amount' => bcadd($amounts['expected_'.$channel], '0', 2),
                'actual_amount' => bcadd($amounts['verified_'.$channel], '0', 2),
                'variance' => $variance,
            ];
        }

        return ['discrepancies' => $differences, 'pending_channels' => $pending];
    }
}
