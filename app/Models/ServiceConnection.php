<?php

namespace App\Models;

use App\Enums\ConnectionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    protected function casts(): array
    {
        return [
            'connection_date' => 'date',
            'status' => ConnectionStatus::class,
            'current_ownership_version' => 'integer',
        ];
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }
}
