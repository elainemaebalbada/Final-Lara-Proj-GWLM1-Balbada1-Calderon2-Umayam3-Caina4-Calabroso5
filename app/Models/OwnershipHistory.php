<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class OwnershipHistory extends Model
{
    public const PENDING = 'PENDING';
    public const COMPLETED = 'COMPLETED';

    protected $fillable = [
        'service_connection_id', 'meter_number', 'previous_owner', 'new_owner',
        'previous_ownership_version', 'new_ownership_version', 'final_reading_id',
        'effective_date', 'status', 'reason', 'authorized_by', 'completed_by', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_owner' => 'array', 'new_owner' => 'array',
            'previous_ownership_version' => 'integer', 'new_ownership_version' => 'integer',
            'effective_date' => 'date', 'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $history): void {
            if ($history->getOriginal('status') !== self::PENDING
                || $history->status !== self::COMPLETED
                || array_diff(array_keys($history->getDirty()), ['status', 'effective_date', 'completed_by', 'completed_at', 'updated_at'])
                || ! $history->effective_date || ! $history->completed_by || ! $history->completed_at) {
                throw new LogicException('Ownership history snapshots cannot be changed.');
            }
        });
        static::deleting(fn () => throw new LogicException('Ownership history cannot be deleted.'));
    }

    public function finalReading(): BelongsTo
    {
        return $this->belongsTo(MeterReading::class, 'final_reading_id');
    }
}
