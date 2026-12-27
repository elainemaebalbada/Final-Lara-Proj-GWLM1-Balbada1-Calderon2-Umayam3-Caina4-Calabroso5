<?php

namespace App\Support;

use DateTimeImmutable;
use InvalidArgumentException;

final class BillingPeriod
{
    /**
     * Validate that a date is a real calendar date
     * in YYYY-MM-DD format.
     */
    public static function isValidDate(string $date): bool
    {
        $parsedDate = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $date
        );

        $errors = DateTimeImmutable::getLastErrors();

        if ($parsedDate === false) {
            return false;
        }

        if (
            $errors !== false &&
            ($errors['warning_count'] > 0 || $errors['error_count'] > 0)
        ) {
            return false;
        }

        return $parsedDate->format('Y-m-d') === $date;
    }

    /**
     * Validate a billing period date range.
     */
    public static function validateRange(
        string $startDate,
        string $endDate
    ): bool {
        if (
            !self::isValidDate($startDate) ||
            !self::isValidDate($endDate)
        ) {
            throw new InvalidArgumentException(
                'Billing period dates must be valid YYYY-MM-DD dates.'
            );
        }

        if ($startDate > $endDate) {
            throw new InvalidArgumentException(
                'Billing period end date cannot be earlier than start date.'
            );
        }

        return true;
    }
}
