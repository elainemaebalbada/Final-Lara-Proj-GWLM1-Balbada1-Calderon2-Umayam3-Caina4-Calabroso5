<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class Payment extends FinancialRecord
{
    public const STATUS_RECORDED = 'RECORDED';
    public const STATUS_REVERSED = 'REVERSED';

    public const METHOD_CASH = 'CASH';
    public const METHOD_EWALLET = 'EWALLET';
    public const METHOD_BANK_TRANSFER = 'BANK_TRANSFER';

    protected $fillable = [
        'number',
        'service_connection_id',
        'meter_number',
        'ownership_version',
        'payer_snapshot',
        'amount',
        'method',
        'payment_provider',
        'external_reference',
        'cash_tender',
        'cash_change',
        'status',
        'received_by',
        'received_at',
        'remarks',
    ];

    protected $attributes = ['status' => self::STATUS_RECORDED];

    protected function casts(): array
    {
        return [
            'ownership_version' => 'integer',
            'payer_snapshot' => 'array',
            'amount' => 'decimal:2',
            'cash_tender' => 'decimal:2',
            'cash_change' => 'decimal:2',
            'received_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function assertUpdateAllowed(): void
    {
        if ($this->getOriginal('status') !== self::STATUS_RECORDED
            || $this->status !== self::STATUS_REVERSED
            || ! $this->onlyChanges(['status', 'updated_at'])) {
            throw new LogicException('Payment details are immutable; only an authorized reversal may change status.');
        }
    }

    public function serviceConnection(): BelongsTo
    {
        return $this->belongsTo(ServiceConnection::class);
    }

    public function concessionaire(): BelongsTo
    {
        return $this->belongsTo(Concessionaire::class, 'meter_number', 'meter_number');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class)->orderBy('allocation_order');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    public function validReceipt(): HasOne
    {
        return $this->hasOne(Receipt::class)->where('status', Receipt::STATUS_VALID);
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(PaymentReversal::class);
    }

    public function remittanceLinks(): HasMany
    {
        return $this->hasMany(RemittancePayment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }
}
