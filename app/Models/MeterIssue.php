<?php

namespace App\Models;

use App\Enums\MeterIssueStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeterIssue extends Model
{
    protected $fillable = [
        'meter_number',
        'issue_type',
        'description',
        'reported_at',
        'status',
        'resolution',
        'resolved_at',
        'reported_by',
        'resolved_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => MeterIssueStatus::class,
            'reported_at' => 'date',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * Meter associated with the reported issue.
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
     * Employee who reported the issue.
     */
    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'reported_by'
        );
    }

    /**
     * Employee who resolved the issue.
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'resolved_by'
        );
    }
}
