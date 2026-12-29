<?php

namespace App\Models;

use App\Enums\DiscrepancyStatus;
use App\Enums\DiscrepancyType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ReconciliationDiscrepancy extends FinancialRecord
{
    protected $fillable = [
        'remittance_id', 'type', 'payment_method', 'expected_amount', 'actual_amount',
        'variance', 'description', 'status', 'identified_by', 'identified_at',
        'resolved_by', 'resolution_notes', 'resolved_at', 'correction_request_id',
    ];

    protected $attributes = ['status' => 'OPEN'];

    protected function casts(): array
    {
        return [
            'type' => DiscrepancyType::class, 'status' => DiscrepancyStatus::class,
            'expected_amount' => 'decimal:2', 'actual_amount' => 'decimal:2', 'variance' => 'decimal:2',
            'identified_at' => 'immutable_datetime', 'resolved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    protected function assertUpdateAllowed(): void
    {
        $from = $this->getOriginal('status');
        if ($from === DiscrepancyStatus::OPEN && $this->status === DiscrepancyStatus::UNDER_REVIEW
            && $this->onlyChanges(['status', 'updated_at'])) {
            return;
        }
        if (in_array($from, [DiscrepancyStatus::OPEN, DiscrepancyStatus::UNDER_REVIEW], true)
            && $this->status === DiscrepancyStatus::RESOLVED
            && $this->onlyChanges(['status', 'resolved_by', 'resolved_at', 'resolution_notes', 'correction_request_id', 'updated_at'])
            && $this->resolved_by !== null && $this->resolved_at !== null
            && ! $this->resolved_at->lessThan($this->identified_at)
            && trim((string) $this->resolution_notes) !== '') {
            return;
        }

        throw new LogicException('Discrepancy evidence and completed resolutions are immutable.');
    }

    public function remittance(): BelongsTo { return $this->belongsTo(Remittance::class); }
    public function identifier(): BelongsTo { return $this->belongsTo(User::class, 'identified_by'); }
    public function resolver(): BelongsTo { return $this->belongsTo(User::class, 'resolved_by'); }
    public function correctionRequest(): BelongsTo { return $this->belongsTo(CorrectionRequest::class); }
}
