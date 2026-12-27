<?php

namespace Tests\Unit;

use App\Services\Billing\PaymentValidationService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaymentValidationServiceTest extends TestCase
{
    private function validPayment(): array
    {
        return [
            'bill_number' => 'AQ-BIL-202612-00001',
            'amount' => '500.00',
            'payment_date' => '2026-12-27',
            'payment_method' => 'cash',
            'reference_number' => 'REF-001',
            'status' => 'completed',
        ];
    }

    public function test_it_accepts_valid_payment_data(): void
    {
        $result = (new PaymentValidationService())->validate(
            $this->validPayment()
        );

        $this->assertSame('500.00', $result['amount']);
        $this->assertSame('AQ-BIL-202612-00001', $result['bill_number']);
    }

    public function test_it_rejects_invalid_bill_number(): void
    {
        $data = $this->validPayment();
        $data['bill_number'] = 'INVALID-BILL';

        $this->expectException(ValidationException::class);

        (new PaymentValidationService())->validate($data);
    }

    public function test_it_rejects_missing_bill_number(): void
    {
        $data = $this->validPayment();
        unset($data['bill_number']);

        $this->expectException(ValidationException::class);

        (new PaymentValidationService())->validate($data);
    }

    public function test_it_rejects_zero_payment_amount(): void
    {
        $data = $this->validPayment();
        $data['amount'] = '0.00';

        $this->expectException(ValidationException::class);

        (new PaymentValidationService())->validate($data);
    }

    public function test_it_rejects_negative_payment_amount(): void
    {
        $data = $this->validPayment();
        $data['amount'] = '-100.00';

        $this->expectException(ValidationException::class);

        (new PaymentValidationService())->validate($data);
    }

    public function test_it_rejects_amount_with_more_than_two_decimal_places(): void
    {
        $data = $this->validPayment();
        $data['amount'] = '100.123';

        $this->expectException(ValidationException::class);

        (new PaymentValidationService())->validate($data);
    }

    public function test_it_rejects_invalid_payment_date(): void
    {
        $data = $this->validPayment();
        $data['payment_date'] = '2026-02-30';

        $this->expectException(ValidationException::class);

        (new PaymentValidationService())->validate($data);
    }

    public function test_it_rejects_missing_payment_method(): void
    {
        $data = $this->validPayment();
        unset($data['payment_method']);

        $this->expectException(ValidationException::class);

        (new PaymentValidationService())->validate($data);
    }

    public function test_it_allows_null_reference_number(): void
    {
        $data = $this->validPayment();
        $data['reference_number'] = null;

        $result = (new PaymentValidationService())->validate($data);

        $this->assertNull($result['reference_number']);
    }

    public function test_it_rejects_missing_status(): void
    {
        $data = $this->validPayment();
        unset($data['status']);

        $this->expectException(ValidationException::class);

        (new PaymentValidationService())->validate($data);
    }
}
