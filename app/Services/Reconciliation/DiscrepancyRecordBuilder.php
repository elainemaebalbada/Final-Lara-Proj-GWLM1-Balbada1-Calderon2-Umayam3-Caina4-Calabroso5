<?php

declare(strict_types=1);

namespace App\Services\Reconciliation;

use App\Enums\DiscrepancyStatus;
use App\Enums\DiscrepancyType;
use DateTimeImmutable;
use InvalidArgumentException;

/** Builds preview records only. No persistence or authorization. */
final class DiscrepancyRecordBuilder
{
    public function __construct(
        private readonly DiscrepancyClassifier $classifier = new DiscrepancyClassifier,
    ) {}

    /** Preserve pending channels and derive all monetary fields from the supplied amounts. */
    public function monetary(
        array $amounts,
        int $remittanceId,
        int $identifiedBy,
        DateTimeImmutable $identifiedAt,
    ): array {
        $metadata = $this->metadata($remittanceId, $identifiedBy, $identifiedAt);
        $preview = $this->classifier->classify($amounts);

        foreach ($preview['discrepancies'] as $index => $row) {
            $preview['discrepancies'][$index] = $row + $metadata + [
                'description' => sprintf('%s %s', $row['payment_method'], strtolower($row['type'])),
            ];
        }

        return $preview;
    }

    /** Explicitly reported issues, never inferred from a pending amount. */
    public function nonMonetary(
        DiscrepancyType $type,
        string $description,
        int $remittanceId,
        int $identifiedBy,
        DateTimeImmutable $identifiedAt,
        ?string $paymentMethod = null,
    ): array {
        if (in_array($type, [DiscrepancyType::SHORTAGE, DiscrepancyType::OVERAGE], true)) {
            throw new InvalidArgumentException('Use monetary() for calculated amount differences.');
        }

        if (preg_match('/[^\p{Z}\p{C}]/u', $description) !== 1 || str_contains($description, "\0")) {
            throw new InvalidArgumentException('A readable description is required.');
        }

        if (! in_array($paymentMethod, [null, 'CASH', 'EWALLET', 'BANK_TRANSFER'], true)) {
            throw new InvalidArgumentException('Unknown payment method.');
        }

        if ($type === DiscrepancyType::UNVERIFIED_NONCASH && $paymentMethod === 'CASH') {
            throw new InvalidArgumentException('Cash cannot be an unverified noncash payment.');
        }

        return $this->metadata($remittanceId, $identifiedBy, $identifiedAt) + [
            'type' => $type->value,
            'description' => trim($description),
            'payment_method' => $paymentMethod,
            'expected_amount' => null,
            'actual_amount' => null,
            'variance' => null,
        ];
    }

    private function metadata(int $remittanceId, int $identifiedBy, DateTimeImmutable $identifiedAt): array
    {
        if ($remittanceId < 1 || $identifiedBy < 1) {
            throw new InvalidArgumentException('Positive remittance and employee IDs are required.');
        }

        return [
            'remittance_id' => $remittanceId,
            'identified_by' => $identifiedBy,
            'identified_at' => $identifiedAt->format(DATE_ATOM),
            'status' => DiscrepancyStatus::OPEN->value,
        ];
    }
}
