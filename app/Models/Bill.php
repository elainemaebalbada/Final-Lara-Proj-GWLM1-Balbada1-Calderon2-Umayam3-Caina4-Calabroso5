<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Bill extends Model
{
    protected $fillable = [
        'number',
        'service_connection_id',
        'meter_number',
        'classification_id',
        'water_rate_id',
        'ownership_version',
        'billing_period',
        'bill_type',
        'owner_name_snapshot',
        'service_address_snapshot',
        'classification_snapshot',
        'tariff_snapshot',
        'reading_breakdown',
        'original_presentation_snapshot',
        'consumption',
        'unrounded_amount',
        'rounding_adjustment',
        'total_amount',
        'issue_status',
        'issued_at',
        'due_date',
        'generated_by',
        'issued_by',
        'cancelled_bill_id',
    ];

    protected function casts(): array
    {
        return [
            'billing_period' => 'date',
            'reading_breakdown' => 'array',
            'original_presentation_snapshot' => 'array',
            'consumption' => 'decimal:3',
            'unrounded_amount' => 'decimal:7',
            'rounding_adjustment' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'issued_at' => 'immutable_datetime',
            'due_date' => 'date',
        ];
    }
}
