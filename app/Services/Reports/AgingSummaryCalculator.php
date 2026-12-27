<?php

declare(strict_types=1);

namespace App\Services\Reports;

use InvalidArgumentException;

final class AgingSummaryCalculator
{
    public function __construct(
        private readonly AgingBucketClassifier $classifier = new AgingBucketClassifier,
    ) {}

    /**
     * Supply one row per eligible bill with its balance already evaluated at cutoff.
     * No settlement calculation or historical reconstruction takes place here.
     */
    public function summarize(iterable $bills, string $cutoff): array
    {
        // Validate the cutoff even when there are no bills.
        $this->classifier->classify($cutoff, $cutoff);
        $buckets = array_fill_keys(['Current', '1-30', '31-60', '61-90', '>90'], [
            'count' => 0,
            'amount' => '0.00',
        ]);
        $total = '0.00';
        $count = 0;

        foreach ($bills as $bill) {
            if (! is_array($bill) || ! is_string($bill['original_due_date'] ?? null)) {
                throw new InvalidArgumentException('Each bill requires an original due date.');
            }

            $bucket = $this->classifier->classify($bill['original_due_date'], $cutoff);
            $balance = $bill['outstanding_balance'] ?? null;
            if (! is_string($balance) || ! preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', $balance)) {
                throw new InvalidArgumentException('Expected a nonnegative decimal balance as text.');
            }

            if (bccomp($balance, '0', 2) === 0) {
                continue;
            }

            $buckets[$bucket]['count']++;
            $buckets[$bucket]['amount'] = bcadd($buckets[$bucket]['amount'], $balance, 2);
            $total = bcadd($total, $balance, 2);
            $count++;
        }

        return [
            'cutoff' => $cutoff,
            'buckets' => $buckets,
            'bill_count' => $count,
            'total_outstanding' => $total,
        ];
    }
}
