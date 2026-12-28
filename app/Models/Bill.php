<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Bill extends Model
{
    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_ISSUED = 'ISSUED';
    public const STATUS_CANCELLED = 'CANCELLED';

    protected $fillable = [
        'number',
        'service_connection_id',
        'meter_number',
        'classification_id',
        'water_rate_id',
        'ownership_version',
        'billing_period',
        'bill_type',
        'owner_snapshot',
        'address_snapshot',
        'classification_snapshot',
        'tariff_snapshot',
        'reading_breakdown',
        'presentation_snapshot',
        'consumption',
        'unrounded_amount',
        'rounding_adjustment',
        'total_amount',
        'issue_status',
        'issued_at',
        'due_date',
        'generated_by',
        'issued_by',
        'replaces_bill_id',
        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected $attributes = ['issue_status' => self::STATUS_DRAFT];

    protected function casts(): array
    {
        return [
            'ownership_version' => 'integer',
            'billing_period' => 'date',
            'owner_snapshot' => 'array',
            'address_snapshot' => 'array',
            'classification_snapshot' => 'array',
            'tariff_snapshot' => 'array',
            'reading_breakdown' => 'array',
            'presentation_snapshot' => 'array',
            'consumption' => 'decimal:3',
            'unrounded_amount' => 'decimal:7',
            'rounding_adjustment' => 'decimal:7',
            'total_amount' => 'decimal:2',
            'issued_at' => 'immutable_datetime',
            'due_date' => 'date',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Bill $bill): void {
            if ($bill->isDirty('number')) {
                throw new LogicException('Bill numbers cannot be changed.');
            }

            $originalStatus = $bill->getOriginal('issue_status');
            if ($originalStatus === self::STATUS_CANCELLED) {
                throw new LogicException('Cancelled bills are historical and cannot be changed.');
            }

            if ($originalStatus === self::STATUS_ISSUED) {
                $allowed = ['issue_status', 'cancelled_by', 'cancelled_at', 'cancellation_reason', 'updated_at'];
                if (array_diff(array_keys($bill->getDirty()), $allowed) !== []
                    || $bill->issue_status !== self::STATUS_CANCELLED
                    || $bill->cancelled_by === null
                    || $bill->cancelled_at === null
                    || trim((string) $bill->cancellation_reason) === '') {
                    throw new LogicException('Issued bill snapshots and amounts cannot be changed.');
                }
                // The future authorized cancellation service must also check
                // settlement, coverage, reading state, and audit atomically.
            }
        });

        static::deleting(function (Bill $bill): void {
            if ($bill->issue_status !== self::STATUS_DRAFT) {
                throw new LogicException('Issued or cancelled bills cannot be deleted.');
            }
        });
    }

    public function serviceConnection(): BelongsTo
    {
        return $this->belongsTo(ServiceConnection::class);
    }

    public function concessionaire(): BelongsTo
    {
        return $this->belongsTo(Concessionaire::class, 'meter_number', 'meter_number');
    }

    public function classification(): BelongsTo
    {
        return $this->belongsTo(ConcessionaireClassification::class, 'classification_id');
    }

    public function waterRate(): BelongsTo
    {
        return $this->belongsTo(WaterRate::class);
    }

    public function rateDetails(): HasMany
    {
        return $this->hasMany(BillRateDetail::class)->orderBy('tier_order');
    }

    public function readingLinks(): HasMany
    {
        return $this->hasMany(BillMeterReading::class);
    }

    public function periods(): HasMany
    {
        return $this->hasMany(BillPeriod::class)->orderBy('coverage_start');
    }

    public function replacedBill(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_bill_id');
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(BillingAdjustment::class);
    }
}
