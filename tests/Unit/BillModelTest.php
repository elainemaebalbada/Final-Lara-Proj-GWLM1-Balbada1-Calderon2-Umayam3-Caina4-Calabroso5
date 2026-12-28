<?php

namespace Tests\Unit;

use App\Models\Bill;
use PHPUnit\Framework\TestCase;

class BillModelTest extends TestCase
{
    public function test_bill_has_expected_fillable_fields(): void
    {
        $bill = new Bill();

        $this->assertEquals([
            'number',
            'service_connection_id',
            'meter_number',
            'classification_id',
            'water_rate_id',
            'ownership_version',
            'billing_period',
            'bill_type',
            'owner_snapshot',
            'address_snapshot',
            'classification_snapshot',
            'tariff_snapshot',
            'reading_breakdown',
            'presentation_snapshot',
            'consumption',
            'unrounded_amount',
            'rounding_adjustment',
            'total_amount',
            'issue_status',
            'issued_at',
            'due_date',
            'generated_by',
            'issued_by',
            'replaces_bill_id',
            'cancelled_by',
            'cancelled_at',
            'cancellation_reason',
        ], $bill->getFillable());
    }

    public function test_bill_has_expected_attribute_casts(): void
    {
        $bill = new Bill();

        $casts = $bill->getCasts();

        $this->assertSame('date', $casts['billing_period']);
        $this->assertSame('array', $casts['owner_snapshot']);
        $this->assertSame('array', $casts['address_snapshot']);
        $this->assertSame('array', $casts['classification_snapshot']);
        $this->assertSame('array', $casts['tariff_snapshot']);
        $this->assertSame('array', $casts['reading_breakdown']);
        $this->assertSame('array', $casts['presentation_snapshot']);
        $this->assertSame('decimal:3', $casts['consumption']);
        $this->assertSame('decimal:7', $casts['unrounded_amount']);
        $this->assertSame('decimal:7', $casts['rounding_adjustment']);
        $this->assertSame('decimal:2', $casts['total_amount']);
        $this->assertSame('immutable_datetime', $casts['issued_at']);
        $this->assertSame('date', $casts['due_date']);
        $this->assertSame('immutable_datetime', $casts['cancelled_at']);
        $this->assertSame('integer', $casts['ownership_version']);
    }
}
