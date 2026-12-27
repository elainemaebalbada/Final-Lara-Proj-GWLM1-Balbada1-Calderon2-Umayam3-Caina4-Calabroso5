<?php

namespace App\Models;

use App\Enums\MeterStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Concessionaire extends Model
{
    /**
     * The primary key is the meter number.
     * String storage preserves leading zeros.
     */
    protected $primaryKey = 'meter_number';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'meter_number',
        'service_connection_id',
        'classification_id',
        'first_name',
        'middle_name',
        'last_name',
        'establishment_name',
        'contact_number',
        'installation_date',
        'initial_reading',
        'status',
        'registered_by',
        'registered_at',
    ];

    /**
     * Attribute casting.
     */
    protected function casts(): array
    {
        return [
            'installation_date' => 'date',
            'registered_at' => 'datetime',
            'initial_reading' => 'decimal:3',
            'status' => MeterStatus::class,
        ];
    }

    /**
     * Classification assigned to this concessionaire.
     * Classification management belongs to Member 5.
     */
    public function classification(): BelongsTo
    {
        return $this->belongsTo(
            ConcessionaireClassification::class,
            'classification_id'
        );
    }

    /**
     * Service connection associated with this concessionaire.
     */
    public function serviceConnection(): BelongsTo
    {
        return $this->belongsTo(
            ServiceConnection::class,
            'service_connection_id'
        );
    }

    /**
     * Employee who registered this concessionaire.
     */
    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'registered_by'
        );
    }

    /**
     * Historical meter readings.
     */
    public function meterReadings(): HasMany
    {
        return $this->hasMany(
            MeterReading::class,
            'meter_number',
            'meter_number'
        )->orderByDesc('reading_date');
    }

    /**
     * Replacements where this concessionaire's meter was replaced.
     */
    public function oldMeterReplacements(): HasMany
    {
        return $this->hasMany(
            MeterReplacement::class,
            'old_meter_number',
            'meter_number'
        );
    }

    /**
     * Replacements where this concessionaire's meter was the replacement.
     */
    public function newMeterReplacements(): HasMany
    {
        return $this->hasMany(
            MeterReplacement::class,
            'new_meter_number',
            'meter_number'
        );
    }

    /**
     * Historical meter issues.
     */
    public function meterIssues(): HasMany
    {
        return $this->hasMany(
            MeterIssue::class,
            'meter_number',
            'meter_number'
        );
    }

    /**
     * Get the concessionaire's full name.
     */
    public function getFullNameAttribute(): string
    {
        return implode(' ', array_filter([
            $this->first_name,
            $this->middle_name,
            $this->last_name,
        ]));
    }
}
