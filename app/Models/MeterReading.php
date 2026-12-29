<?php

namespace App\Models;

use App\Enums\ReadingStatus;
use App\Enums\ReadingType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MeterReading extends Model
{
    use HasFactory;

    protected $table = 'meter_readings';

    protected $fillable = [
        'meter_number',
        'billing_period',
        'reading_type',
        'regular_segment_id',
        'previous_reading_id',
        'previous_reading',
        'current_reading',
        'consumption',
        'reading_date',
        'status',
        'is_abnormal',
        'remarks',
        'recorded_by',
        'verified_by',
        'verified_at',
    ];

    /**
     * Attribute casting.
     */
    protected function casts(): array
    {
        return [
            'billing_period' => 'date',
            'reading_type' => ReadingType::class,
            'status' => ReadingStatus::class,

            'previous_reading' => 'decimal:3',
            'current_reading' => 'decimal:3',
            'consumption' => 'decimal:3',

            'reading_date' => 'date',
            'is_abnormal' => 'boolean',

            'verified_at' => 'datetime',
        ];
    }

    /**
     * Meter associated with this reading.
     */
    public function concessionaire(): BelongsTo
    {
        return $this->belongsTo(
            Concessionaire::class,
            'meter_number',
            'meter_number'
        );
    }

    /**
     * Previous reading used for consumption calculation.
     */
    public function previousReading(): BelongsTo
    {
        return $this->belongsTo(
            self::class,
            'previous_reading_id'
        );
    }

    /**
     * Readings that reference this reading as their previous reading.
     */
    public function subsequentReadings(): HasMany
    {
        return $this->hasMany(
            self::class,
            'previous_reading_id'
        );
    }

    /**
     * Employee who recorded the reading.
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'recorded_by'
        );
    }

    /**
     * Employee who verified the reading.
     */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'verified_by'
        );
    }

    /**
     * Determine whether this reading can be billed.
     */
    public function isBillable(): bool
    {
        return $this->reading_type->isBillable()
            && $this->status === ReadingStatus::SUBMITTED
            && ! $this->is_abnormal;
    }

    /**
     * Determine whether this reading can be edited.
     */
    public function isEditable(): bool
    {
        return $this->status === ReadingStatus::DRAFT;
    }

    /**
     * Determine whether this is a baseline reading.
     */
    public function isBaseline(): bool
    {
        return in_array($this->reading_type, [
            ReadingType::INITIAL,
            ReadingType::RECONNECTION,
        ], true);
    }
}
