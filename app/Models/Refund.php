<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Refund extends FinancialRecord
{
    public const STATUS_PENDING_APPROVAL = 'PENDING_APPROVAL';
    public const STATUS_APPROVED = 'APPROVED';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_REJECTED = 'REJECTED';
    public const STATUS_CANCELLED = 'CANCELLED';

    protected $fillable = [
        'number',
        'payment_id',
        'correction_request_id',
        'billing_adjustment_id',
        'amount',
        'method',
        'external_reference',
        'reason',
        'status',
        'authorized_by',
        'authorized_at',
        'processed_by',
        'processed_at',
        'verified_by',
        'verified_at',
    ];

    protected $attributes = ['status' => self::STATUS_PENDING_APPROVAL];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'authorized_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function assertUpdateAllowed(): void
    {
        $original = $this->getOriginal('status');
        $verificationFields = ['verified_by', 'verified_at', 'updated_at'];

        if ($original === self::STATUS_PENDING_APPROVAL
            && $this->status === self::STATUS_APPROVED
            && $this->onlyChanges(['status', 'authorized_by', 'authorized_at', 'updated_at'])
            && $this->authorized_by !== null && $this->authorized_at !== null) {
            return;
        }

        if (($original === self::STATUS_PENDING_APPROVAL
                && in_array($this->status, [self::STATUS_REJECTED, self::STATUS_CANCELLED], true)
            || $original === self::STATUS_APPROVED && $this->status === self::STATUS_CANCELLED)
            && $this->onlyChanges(['status', 'updated_at'])) {
            return;
        }

        if ($original === self::STATUS_APPROVED
            && $this->status === self::STATUS_COMPLETED
            && $this->onlyChanges(['status', 'method', 'external_reference', 'processed_by', 'processed_at', 'updated_at'])
            && $this->processed_by !== null && $this->processed_at !== null
            && $this->authorized_at !== null && ! $this->processed_at->lessThan($this->authorized_at)
            && in_array($this->method, [Payment::METHOD_CASH, Payment::METHOD_EWALLET, Payment::METHOD_BANK_TRANSFER], true)
            && ($this->method === Payment::METHOD_CASH || trim((string) $this->external_reference) !== '')) {
            return;
        }

        if ($original === self::STATUS_COMPLETED
            && $this->status === self::STATUS_COMPLETED
            && $this->onlyChanges($verificationFields)
            && $this->getOriginal('verified_by') === null && $this->getOriginal('verified_at') === null
            && $this->verified_by !== null && $this->verified_at !== null
            && $this->processed_at !== null && ! $this->verified_at->lessThan($this->processed_at)) {
            return;
        }

        throw new LogicException('Refund original details are immutable and the status transition is invalid.');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function correctionRequest(): BelongsTo
    {
        return $this->belongsTo(CorrectionRequest::class);
    }

    public function billingAdjustment(): BelongsTo
    {
        return $this->belongsTo(BillingAdjustment::class);
    }

    public function authorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(RefundAllocation::class);
    }
}
