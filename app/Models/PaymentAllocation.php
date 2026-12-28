<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentAllocation extends FinancialRecord
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'payment_id',
        'bill_id',
        'amount',
        'allocation_order',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'allocation_order' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function refundAllocations(): HasMany
    {
        return $this->hasMany(RefundAllocation::class);
    }
}
