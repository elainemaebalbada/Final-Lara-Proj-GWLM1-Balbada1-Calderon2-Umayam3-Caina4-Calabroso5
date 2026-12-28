<?php

declare(strict_types=1);

namespace App\Services\Reports;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class AgingBucketClassifier
{
    /** Classify an already eligible outstanding bill using business dates (Y-m-d). */
    public function classify(string $originalDueDate, string $cutoffDate): string
    {
        $due = $this->date($originalDueDate);
        $cutoff = $this->date($cutoffDate);

        if ($cutoff <= $due) {
            return 'Current';
        }

        $days = $due->diff($cutoff)->days;

        return match (true) {
            $days <= 30 => '1-30',
            $days <= 60 => '31-60',
            $days <= 90 => '61-90',
            default => '>90',
        };
    }

    private function date(string $value): DateTimeImmutable
    {
        if (preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value) !== 1) {
            throw new InvalidArgumentException('Expected a date in YYYY-MM-DD format.');
        }

        // Both inputs are calendar dates, with no time-of-day conversion.
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Invalid calendar date.');
        }

        return $date;
    }
}
