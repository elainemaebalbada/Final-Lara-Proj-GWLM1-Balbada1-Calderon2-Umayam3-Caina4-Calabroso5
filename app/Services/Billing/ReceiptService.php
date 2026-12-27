<?php

namespace App\Services\Billing;

use App\Support\ReceiptNumber;
use DateTimeImmutable;
use InvalidArgumentException;

final class ReceiptService
{
    public function generate(
        array $payment,
        int $year,
        int $sequence,
        string $issuedAt,
        ?int $issuedBy = null
    ): array {
        foreach (['bill_number', 'amount'] as $field) {
            if (!isset($payment[$field])) {
                throw new InvalidArgumentException(
                    "Payment is missing required field: {$field}."
                );
            }
        }

        if (
            !is_string($payment['bill_number']) ||
            trim($payment['bill_number']) === ''
        ) {
            throw new InvalidArgumentException(
                'Payment bill number must be a non-empty string.'
            );
        }

        if (
            !is_string($payment['amount']) ||
            !preg_match('/^\d+(\.\d{1,2})?$/', $payment['amount']) ||
            (float) $payment['amount'] <= 0
        ) {
            throw new InvalidArgumentException(
                'Payment amount must be a positive decimal amount.'
            );
        }

        try {
            $date = new DateTimeImmutable($issuedAt);
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException(
                'Invalid receipt issue date.',
                previous: $exception
            );
        }

        if ($date->format('Y-m-d H:i:s') !== $issuedAt) {
            throw new InvalidArgumentException(
                'Receipt issue date must use YYYY-MM-DD HH:MM:SS format.'
            );
        }

        return [
            'receipt_number' => ReceiptNumber::generate($year, $sequence),
            'payment_reference' => $payment['reference_number'] ?? null,
            'bill_number' => $payment['bill_number'],
            'amount' => $payment['amount'],
            'issued_at' => $issuedAt,
            'issued_by' => $issuedBy,
        ];
    }
}
