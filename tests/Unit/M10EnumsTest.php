<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\DiscrepancyStatus;
use App\Enums\DiscrepancyType;
use App\Enums\RemittanceStatus;
use PHPUnit\Framework\TestCase;

final class M10EnumsTest extends TestCase
{
    public function test_remittance_status_matches_the_database_contract(): void
    {
        $expected = [
            'DRAFT',
            'SUBMITTED',
            'UNDER_REVIEW',
            'DISCREPANCY',
            'RECONCILED',
            'VOIDED',
        ];

        self::assertEqualsCanonicalizing($expected, array_column(RemittanceStatus::cases(), 'value'));
        foreach ($expected as $value) {
            self::assertSame($value, RemittanceStatus::from($value)->name);
        }
        self::assertNull(RemittanceStatus::tryFrom('UNKNOWN'));
    }

    public function test_discrepancy_status_matches_the_database_contract(): void
    {
        $expected = [
            'OPEN',
            'UNDER_REVIEW',
            'RESOLVED',
        ];

        self::assertEqualsCanonicalizing($expected, array_column(DiscrepancyStatus::cases(), 'value'));
        foreach ($expected as $value) {
            self::assertSame($value, DiscrepancyStatus::from($value)->name);
        }
        self::assertNull(DiscrepancyStatus::tryFrom('UNKNOWN'));
    }

    public function test_discrepancy_type_matches_the_database_contract(): void
    {
        $expected = [
            'SHORTAGE',
            'OVERAGE',
            'MISSING_REFERENCE',
            'UNVERIFIED_NONCASH',
            'INCORRECT_RECORD',
            'DUPLICATE_RECORD',
            'MISSING_REMITTANCE',
            'OTHER',
        ];

        self::assertEqualsCanonicalizing($expected, array_column(DiscrepancyType::cases(), 'value'));
        foreach ($expected as $value) {
            self::assertSame($value, DiscrepancyType::from($value)->name);
        }
        self::assertNull(DiscrepancyType::tryFrom('UNKNOWN'));
    }
}
