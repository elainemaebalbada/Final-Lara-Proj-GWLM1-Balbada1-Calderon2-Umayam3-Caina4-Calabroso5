<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\Validator;

final class PaymentValidationService
{
    public function validate(array $data): array
    {
        $validator = Validator::make($data, [
            'bill_number' => [
                'required',
                'string',
                'regex:/^AQ-BIL-\d{6}-\d{5}$/',
            ],
            'amount' => [
                'required',
                'regex:/^\d+(\.\d{1,2})?$/',
                'not_regex:/^0+(\.0{1,2})?$/',
            ],
            'payment_date' => [
                'required',
                'date_format:Y-m-d',
            ],
            'payment_method' => [
                'required',
                'string',
                'max:50',
            ],
            'reference_number' => [
                'nullable',
                'string',
                'max:100',
            ],
            'status' => [
                'required',
                'string',
                'max:30',
            ],
        ]);

        return $validator->validate();
    }
}
