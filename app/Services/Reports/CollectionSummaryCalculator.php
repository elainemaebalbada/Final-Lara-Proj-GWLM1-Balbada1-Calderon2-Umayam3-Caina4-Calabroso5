<?php

declare(strict_types=1);

namespace App\Services\Reports;

use InvalidArgumentException;

final class CollectionSummaryCalculator
{
    private const ZERO = ['gross' => '0.00', 'refunds' => '0.00', 'net' => '0.00'];

    /**
     * Pass already filtered valid collections and completed refunds, once per event.
     * report_date is the local collection or actual refund date, respectively.
     * Method and collector breakdowns describe gross collections only.
     */
    public function summarize(iterable $collections, iterable $refunds = []): array
    {
        $summary = [
            'totals' => self::ZERO,
            'daily' => [],
            'monthly' => [],
            'annual' => [],
            'gross_by_method' => ['CASH' => '0.00', 'EWALLET' => '0.00', 'BANK_TRANSFER' => '0.00'],
            'gross_by_collector' => [],
        ];

        foreach (['gross' => $collections, 'refunds' => $refunds] as $kind => $rows) {
            foreach ($rows as $row) {
                $date = $row['report_date'] ?? null;
                $amount = $row['amount'] ?? null;

                if (! is_string($date) || ! preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts)
                    || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                    throw new InvalidArgumentException('Invalid report_date.');
                }

                if (! is_string($amount) || ! preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', $amount)) {
                    throw new InvalidArgumentException('Supply a nonnegative decimal amount as text.');
                }

                if ($kind === 'gross') {
                    $method = $row['payment_method'] ?? null;
                    $id = $row['collector_id'] ?? null;
                    if (! is_string($method) || ! isset($summary['gross_by_method'][$method])) {
                        throw new InvalidArgumentException('Invalid payment method.');
                    }

                    if ((! is_int($id) && ! is_string($id)) || ! preg_match('/\A[1-9][0-9]*\z/', (string) $id)) {
                        throw new InvalidArgumentException('Invalid collector ID.');
                    }

                    $summary['gross_by_method'][$method] = bcadd($summary['gross_by_method'][$method], $amount, 2);
                    $summary['gross_by_collector'][$id] = bcadd($summary['gross_by_collector'][$id] ?? '0', $amount, 2);
                }

                $summary['totals'] = $this->add($summary['totals'], $kind, $amount);

                foreach (['daily' => 10, 'monthly' => 7, 'annual' => 4] as $period => $length) {
                    $key = substr($date, 0, $length);
                    $summary[$period][$key] = $this->add($summary[$period][$key] ?? self::ZERO, $kind, $amount);
                }
            }
        }

        foreach (['daily', 'monthly', 'annual', 'gross_by_collector'] as $group) {
            ksort($summary[$group]);
        }

        return $summary;
    }

    private function add(array $bucket, string $kind, string $amount): array
    {
        $bucket[$kind] = bcadd($bucket[$kind], $amount, 2);
        $bucket['net'] = bcsub($bucket['gross'], $bucket['refunds'], 2);

        return $bucket;
    }
}
