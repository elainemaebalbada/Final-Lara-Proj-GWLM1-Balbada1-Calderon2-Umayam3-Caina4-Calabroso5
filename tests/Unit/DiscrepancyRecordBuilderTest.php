<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\DiscrepancyType;
use App\Services\Reconciliation\DiscrepancyRecordBuilder;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DiscrepancyRecordBuilderTest extends TestCase
{
    private const BASE = [
        'expected_cash' => '100', 'verified_cash' => '100',
        'expected_ewallet' => '50', 'verified_ewallet' => '50',
        'expected_bank_transfer' => '0', 'verified_bank_transfer' => '0',
    ];

    private DiscrepancyRecordBuilder $builder;

    private DateTimeImmutable $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->builder = new DiscrepancyRecordBuilder;
        $this->at = new DateTimeImmutable('2026-12-26T10:30:00+08:00');
    }

    public function test_opposite_differences_create_two_open_records(): void
    {
        $data = ['verified_cash' => '99', 'verified_ewallet' => '51'] + self::BASE;
        $rows = $this->builder->monetary($data, 12, 6, $this->at)['discrepancies'];
        self::assertSame(['SHORTAGE', 'OVERAGE'], array_column($rows, 'type'));
        self::assertSame(['-1.00', '1.00'], array_column($rows, 'variance'));
        self::assertSame(['OPEN', 'OPEN'], array_column($rows, 'status'));
        self::assertSame(12, $rows[0]['remittance_id']);
        self::assertSame(6, $rows[0]['identified_by']);
        self::assertSame('2026-12-26T10:30:00+08:00', $rows[0]['identified_at']);
        self::assertNotEmpty($rows[0]['description']);
    }

    public function test_no_record_for_matched_or_pending_amounts(): void
    {
        $data = ['verified_ewallet' => null] + self::BASE;
        $result = $this->builder->monetary($data, 12, 6, $this->at);
        self::assertSame([], $result['discrepancies']);
        self::assertSame(['EWALLET'], $result['pending_channels']);
    }

    public function test_missing_reference_does_not_invent_a_variance(): void
    {
        $row = $this->builder->nonMonetary(
            DiscrepancyType::MISSING_REFERENCE, ' Missing reference ', 12, 6, $this->at, 'EWALLET'
        );
        self::assertSame('Missing reference', $row['description']);
        self::assertSame('OPEN', $row['status']);
        self::assertNull($row['variance']);
    }

    public function test_manual_shortage_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->builder->nonMonetary(DiscrepancyType::SHORTAGE, 'Short', 12, 6, $this->at);
    }

    public function test_blank_description_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->builder->nonMonetary(DiscrepancyType::OTHER, " \t ", 12, 6, $this->at);
    }

    public function test_unknown_payment_method_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->builder->nonMonetary(DiscrepancyType::OTHER, 'Check', 12, 6, $this->at, 'UNKNOWN');
    }

    public function test_cash_cannot_be_marked_unverified_noncash(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->builder->nonMonetary(DiscrepancyType::UNVERIFIED_NONCASH, 'Check', 12, 6, $this->at, 'CASH');
    }

    public function test_invalid_remittance_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->builder->monetary(self::BASE, 0, 6, $this->at);
    }

    public function test_invalid_employee_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->builder->monetary(self::BASE, 12, -1, $this->at);
    }
}
