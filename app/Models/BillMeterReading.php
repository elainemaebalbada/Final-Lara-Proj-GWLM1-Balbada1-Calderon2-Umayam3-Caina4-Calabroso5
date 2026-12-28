<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillMeterReading extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'bill_id',
        'meter_reading_id',
        'included_consumption',
    ];

    protected function casts(): array
    {
        return ['included_consumption' => 'decimal:3'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function meterReading(): BelongsTo
    {
        return $this->belongsTo(MeterReading::class);
    }
}
