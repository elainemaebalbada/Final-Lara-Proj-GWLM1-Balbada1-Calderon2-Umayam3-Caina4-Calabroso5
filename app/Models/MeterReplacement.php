<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeterReplacement extends Model
{
    protected $fillable = [
        'old_meter_number',
        'new_meter_number',
        'replacement_date',
        'old_final_reading',
        'new_initial_reading',
        'reason',
        'recorded_by',
    ];

    /**
     * Attribute casting.
     */
    protected function casts(): array
    {
        return [
            'replacement_date' => 'date',
            'old_final_reading' => 'decimal:3',
            'new_initial_reading' => 'decimal:3',
        ];
    }

    /**
     * The old meter being replaced.
     */
    public function oldMeter(): BelongsTo
    {
        return $this->belongsTo(
            Concessionaire::class,
            'old_meter_number',
            'meter_number'
        );
    }

    /**
     * The new replacement meter.
     */
    public function newMeter(): BelongsTo
    {
        return $this->belongsTo(
            Concessionaire::class,
            'new_meter_number',
            'meter_number'
        );
    }

    /**
     * Employee who recorded the replacement.
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'recorded_by'
        );
    }
}
