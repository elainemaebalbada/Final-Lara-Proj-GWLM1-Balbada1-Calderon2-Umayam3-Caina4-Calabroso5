<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillPeriod extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'bill_id',
        'service_connection_id',
        'billing_period',
        'coverage_type',
        'coverage_start',
        'coverage_end',
    ];

    protected function casts(): array
    {
        return [
            'billing_period' => 'date',
            'coverage_start' => 'immutable_datetime',
            'coverage_end' => 'immutable_datetime',
        ];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function serviceConnection(): BelongsTo
    {
        return $this->belongsTo(ServiceConnection::class);
    }
}
