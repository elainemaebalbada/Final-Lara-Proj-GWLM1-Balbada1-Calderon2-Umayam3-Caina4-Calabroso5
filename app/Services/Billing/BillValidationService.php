<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class BillValidationService
{
    /**
     * Validate the standalone bill data structure.
     *
     * Database duplicate checks and status transitions
     * will be handled when the approved persistence design is ready.
     *
     * @throws ValidationException
     */
    public function validate(array $data): array
    {
        $validator = Validator::make($data, [
            'number' => [
                'required',
                'string',
                'regex:/^AQ-BIL-\d{6}-\d{5}$/',
            ],

            'meter_number' => ['required', 'string', 'max:100'],
            'ownership_version' => ['required', 'integer', 'min:1'],

            'billing_period' => ['required', 'date_format:Y-m-d'],
            'bill_type' => ['required', 'string', 'max:50'],

            'owner_name_snapshot' => ['required', 'string', 'max:255'],
            'service_address_snapshot' => ['required', 'string'],
            'classification_snapshot' => ['required', 'array'],
            'tariff_snapshot' => ['required', 'array'],
            'reading_breakdown' => ['required', 'array'],
            'original_presentation_snapshot' => ['required', 'array'],

            'consumption' => [
                'required',
                'regex:/^\d+(\.\d{1,3})?$/',
            ],

            'unrounded_amount' => [
                'required',
                'regex:/^\d+(\.\d{1,7})?$/',
            ],

            'rounding_adjustment' => [
                'required',
                'regex:/^-?\d+(\.\d{1,2})?$/',
            ],

            'total_amount' => [
                'required',
                'regex:/^\d+(\.\d{1,2})?$/',
            ],

            'issue_status' => ['required', 'string', 'max:50'],
            'issued_at' => ['nullable', 'date'],
            'due_date' => ['required', 'date_format:Y-m-d'],

            'service_connection_id' => ['nullable', 'integer'],
            'classification_id' => ['nullable', 'integer'],
            'water_rate_id' => ['nullable', 'integer'],
            'generated_by' => ['nullable', 'integer'],
            'issued_by' => ['nullable', 'integer'],
            'cancelled_bill_id' => ['nullable', 'integer'],
        ]);

        return $validator->validate();
    }
}
