<?php

namespace App\Models;

use App\Enums\MeterStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Concessionaire extends Model
{
    protected $table = 'concessionaires';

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

    protected function casts(): array
    {
        return [
            'status' => MeterStatus::class,
            'installation_date' => 'date',
            'initial_reading' => 'decimal:3',
            'registered_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function classification(): BelongsTo
    {
        return $this->belongsTo(
            ConcessionaireClassification::class,
            'classification_id'
        );
    }

    public function serviceConnection(): BelongsTo
    {
        return $this->belongsTo(
            ServiceConnection::class,
            'service_connection_id'
        );
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }
}
