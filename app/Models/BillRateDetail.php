<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillRateDetail extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'bill_id',
        'tier_id',
        'tier_order',
        'lower_bound',
        'upper_bound',
        'quantity',
        'rate',
        'unrounded_charge',
        'display_charge',
    ];

    protected function casts(): array
    {
        return [
            'tier_order' => 'integer',
            'lower_bound' => 'decimal:3',
            'upper_bound' => 'decimal:3',
            'quantity' => 'decimal:3',
            'rate' => 'decimal:4',
            'unrounded_charge' => 'decimal:7',
            'display_charge' => 'decimal:2',
        ];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function tier(): BelongsTo
    {
        return $this->belongsTo(WaterRateTier::class, 'tier_id');
    }
}
