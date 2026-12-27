<?php

namespace Tests\Unit;

use App\Services\Billing\BillValidationService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BillValidationServiceTest extends TestCase
{
    private function validBillData(): array
    {
        return [
            'number' => 'AQ-BIL-202612-00001',
            'meter_number' => '000123',
            'ownership_version' => 1,

            'billing_period' => '2026-12-01',
            'bill_type' => 'REGULAR',

            'owner_name_snapshot' => 'Sample Customer',
            'service_address_snapshot' => 'Sample Address',

            'classification_snapshot' => [
                'name' => 'Sample Residential',
            ],

            'tariff_snapshot' => [
                'name' => 'Sample Tariff',
            ],

            'reading_breakdown' => [
                'previous_reading' => '100.000',
                'current_reading' => '110.500',
            ],

            'original_presentation_snapshot' => [
                'owner_name' => 'Sample Customer',
            ],

            'consumption' => '10.500',
            'unrounded_amount' => '157.5000000',
            'rounding_adjustment' => '0.00',
            'total_amount' => '157.50',

            'issue_status' => 'DRAFT',
            'issued_at' => null,
            'due_date' => '2026-12-16',
        ];
    }

    public function test_valid_bill_data_is_accepted(): void
    {
        $service = new BillValidationService();

        $validated = $service->validate($this->validBillData());

        $this->assertSame(
            'AQ-BIL-202612-00001',
            $validated['number']
        );

        $this->assertSame('10.500', $validated['consumption']);
    }

    public function test_invalid_bill_number_is_rejected(): void
    {
        $data = $this->validBillData();
        $data['number'] = 'INVALID-NUMBER';

        $this->expectException(ValidationException::class);

        (new BillValidationService())->validate($data);
    }

    public function test_missing_required_field_is_rejected(): void
    {
        $data = $this->validBillData();
        unset($data['meter_number']);

        $this->expectException(ValidationException::class);

        (new BillValidationService())->validate($data);
    }

    public function test_invalid_billing_period_date_is_rejected(): void
    {
        $data = $this->validBillData();
        $data['billing_period'] = '2026-02-30';

        $this->expectException(ValidationException::class);

        (new BillValidationService())->validate($data);
    }

    public function test_excessive_consumption_precision_is_rejected(): void
    {
        $data = $this->validBillData();
        $data['consumption'] = '10.1234';

        $this->expectException(ValidationException::class);

        (new BillValidationService())->validate($data);
    }

    public function test_negative_total_amount_is_rejected(): void
    {
        $data = $this->validBillData();
        $data['total_amount'] = '-10.00';

        $this->expectException(ValidationException::class);

        (new BillValidationService())->validate($data);
    }
}
