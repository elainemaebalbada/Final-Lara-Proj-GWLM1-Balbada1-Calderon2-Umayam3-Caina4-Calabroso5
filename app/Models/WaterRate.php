<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WaterRate extends Model
{
    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_SCHEDULED = 'SCHEDULED';

    public const STATUS_ACTIVE = 'ACTIVE';

    public const STATUS_SUPERSEDED = 'SUPERSEDED';

    public const STATUS_CANCELLED = 'CANCELLED';

    protected $table = 'water_rates';

    protected $fillable = [
        'classification_id',
        'name',
        'version',
        'effective_from',
        'effective_until',
        'status',
        'description',
        'created_by',
        'activated_by',
        'activated_at',
    ];

    public function classification(): BelongsTo
    {
        return $this->belongsTo(
            ConcessionaireClassification::class,
            'classification_id'
        );
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function tiers(): HasMany
    {
        return $this->hasMany(WaterRateTier::class, 'water_rate_id')
            ->orderBy('tier_order');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'effective_from' => 'date',
            'effective_until' => 'date',
            'activated_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
