<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'actor_role',
        'actor_designation',
        'action',
        'entity_type',
        'entity_key',
        'description',
        'old_values',
        'new_values',
        'reason',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (ActivityLog $activityLog): void {
            throw new LogicException(
                'Activity logs cannot be updated.'
            );
        });

        static::deleting(function (ActivityLog $activityLog): void {
            throw new LogicException(
                'Activity logs cannot be deleted.'
            );
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
