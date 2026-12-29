<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RemittancePayment extends FinancialRecord
{
    public const UPDATED_AT = null;

    protected $fillable = ['remittance_id', 'payment_id', 'included_amount'];

    protected function casts(): array
    {
        return ['included_amount' => 'decimal:2', 'created_at' => 'immutable_datetime'];
    }

    public function remittance(): BelongsTo { return $this->belongsTo(Remittance::class); }
    public function payment(): BelongsTo { return $this->belongsTo(Payment::class); }
}
