<?php

namespace App\Models;

use App\Enums\CorrectionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class CorrectionRequest extends Model
{
    protected $fillable = [
        'number',
        'requested_by',
        'entity_type',
        'entity_key',
        'correction_type',
        'reason',
        'requested_changes',
        'original_values',
    ];

    protected $attributes = [
        'status' => CorrectionStatus::PENDING->value,
    ];

    protected function casts(): array
    {
        return [
            'status' => CorrectionStatus::class,
            'requested_changes' => 'array',
            'original_values' => 'array',
            'reviewed_at' => 'immutable_datetime',
            'executed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (CorrectionRequest $request): void {
            $protectedFields = [
                'number',
                'requested_by',
                'entity_type',
                'entity_key',
                'correction_type',
                'reason',
                'requested_changes',
                'original_values',
            ];

            if ($request->isDirty($protectedFields)) {
                throw new LogicException(
                    'Original correction request details cannot be modified.'
                );
            }

            $originalStatus = $request->getOriginal('status');

            if ($originalStatus->isTerminal()) {
                throw new LogicException(
                    'Completed correction requests cannot be modified.'
                );
            }

            if ($request->isDirty('status')) {
                $allowedTransitions = match ($originalStatus) {
                    CorrectionStatus::PENDING => [
                        CorrectionStatus::APPROVED,
                        CorrectionStatus::REJECTED,
                    ],

                    CorrectionStatus::APPROVED => [
                        CorrectionStatus::EXECUTED,
                    ],

                    default => [],
                };

                if (! in_array(
                    $request->status,
                    $allowedTransitions,
                    true
                )) {
                    throw new LogicException(
                        'Invalid correction request status transition.'
                    );
                }
            }
        });

        static::deleting(function (CorrectionRequest $request): void {
            throw new LogicException(
                'Correction requests cannot be deleted.'
            );
        });
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'requested_by'
        );
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'reviewed_by'
        );
    }

    public function executor(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'executed_by'
        );
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where(
            'status',
            CorrectionStatus::PENDING->value
        );
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where(
            'status',
            CorrectionStatus::APPROVED->value
        );
    }

    public function scopeRejected(Builder $query): Builder
    {
        return $query->where(
            'status',
            CorrectionStatus::REJECTED->value
        );
    }

    public function scopeExecuted(Builder $query): Builder
    {
        return $query->where(
            'status',
            CorrectionStatus::EXECUTED->value
        );
    }

    public function isPending(): bool
    {
        return $this->status === CorrectionStatus::PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === CorrectionStatus::APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === CorrectionStatus::REJECTED;
    }

    public function isExecuted(): bool
    {
        return $this->status === CorrectionStatus::EXECUTED;
    }

    public function canBeReviewed(): bool
    {
        return $this->status->canBeReviewed();
    }

    public function canBeExecuted(): bool
    {
        return $this->status->canBeExecuted();
    }
}
