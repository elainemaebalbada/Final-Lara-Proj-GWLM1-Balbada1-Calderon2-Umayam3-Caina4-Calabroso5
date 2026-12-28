<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class Receipt extends FinancialRecord
{
    public const UPDATED_AT = null;

    public const STATUS_VALID = 'VALID';
    public const STATUS_VOIDED = 'VOIDED';

    protected $fillable = [
        'number',
        'payment_id',
        'issued_by',
        'issued_at',
        'snapshot',
        'status',
        'supersedes_receipt_id',
        'void_reason',
        'voided_by',
        'voided_at',
    ];

    protected $attributes = ['status' => self::STATUS_VALID];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'issued_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected function assertUpdateAllowed(): void
    {
        if ($this->getOriginal('status') !== self::STATUS_VALID
            || $this->status !== self::STATUS_VOIDED
            || ! $this->onlyChanges(['status', 'void_reason', 'voided_by', 'voided_at'])
            || trim((string) $this->void_reason) === ''
            || $this->voided_by === null || $this->voided_at === null
            || $this->voided_at->lessThan($this->issued_at)) {
            throw new LogicException('A receipt snapshot cannot change; voiding requires actor, time and reason.');
        }
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function supersededReceipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class, 'supersedes_receipt_id');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
