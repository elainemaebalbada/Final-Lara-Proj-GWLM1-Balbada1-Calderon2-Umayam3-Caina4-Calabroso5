<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaterRateTier extends Model
{
    protected $table = 'water_rate_tiers';

    protected $fillable = [
        'water_rate_id',
        'tier_order',
        'lower_bound',
        'upper_bound',
        'rate_per_m3',
    ];

    public function waterRate(): BelongsTo
    {
        return $this->belongsTo(WaterRate::class, 'water_rate_id');
    }

    protected function casts(): array
    {
        return [
            'tier_order' => 'integer',
            'lower_bound' => 'decimal:3',
            'upper_bound' => 'decimal:3',
            'rate_per_m3' => 'decimal:4',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
