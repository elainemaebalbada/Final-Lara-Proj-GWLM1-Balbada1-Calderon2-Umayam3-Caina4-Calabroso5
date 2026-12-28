<?php

namespace App\Models;

use App\Enums\ConnectionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceConnection extends Model
{
    use HasFactory;

    protected $fillable = [
        'connection_number',
        'service_address',
        'barangay',
        'connection_date',
        'status',
        'registered_by',
        'current_ownership_version',
    ];

    /**
     * Attribute casting.
     */
    protected function casts(): array
    {
        return [
            'connection_date' => 'date',
            'status' => ConnectionStatus::class,
            'current_ownership_version' => 'integer',
        ];
    }

    /**
     * Employee who registered the service connection.
     */
    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'registered_by'
        );
    }

    /**
     * Concessionaires associated with this service connection.
     */
    public function concessionaires(): HasMany
    {
        return $this->hasMany(
            Concessionaire::class,
            'service_connection_id',
            'id'
        );
    }

    /**
     * Historical service connection status changes.
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(
            ConnectionStatusHistory::class,
            'service_connection_id'
        )->orderByDesc('effective_at');
    }

    /**
     * Retrieve the current concessionaire/meter.
     *
     * Replaced meters are excluded.
     */
    public function currentConcessionaire()
    {
        return $this->hasOne(
            Concessionaire::class,
            'service_connection_id',
            'id'
        )->where('status', '!=', 'REPLACED');
    }

    /**
     * Retrieve the latest status history record.
     */
    public function latestStatusHistory()
    {
        return $this->hasOne(
            ConnectionStatusHistory::class,
            'service_connection_id'
        )->latestOfMany('effective_at');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
