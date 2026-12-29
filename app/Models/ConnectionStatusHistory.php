<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConnectionStatusHistory extends Model
{
    protected $fillable = [
        'service_connection_id',
        'meter_number',
        'final_reading_id',
        'baseline_reading_id',
        'previous_status',
        'new_status',
        'effective_at',
        'reason',
        'authorized_by',
    ];

    protected function casts(): array
    {
        return [
            'effective_at' => 'datetime',
        ];
    }

    public function finalReading(): BelongsTo
    {
        return $this->belongsTo(MeterReading::class, 'final_reading_id');
    }

    public function baselineReading(): BelongsTo
    {
        return $this->belongsTo(MeterReading::class, 'baseline_reading_id');
    }

    public function serviceConnection(): BelongsTo
    {
        return $this->belongsTo(
            ServiceConnection::class,
            'service_connection_id'
        );
    }

    public function authorizedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'authorized_by'
        );
    }

    public function concessionaire(): BelongsTo
    {
        return $this->belongsTo(
            Concessionaire::class,
            'meter_number',
            'meter_number'
        );
    }
}
