<?php

namespace App\Models;

use App\Enums\RemittanceStatus;
use App\Enums\DiscrepancyStatus;
use App\Services\Reconciliation\ChannelVarianceCalculator;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class Remittance extends Model
{
    protected $fillable = [
        'number', 'collector_id', 'collection_date',
        'expected_cash', 'declared_cash', 'verified_cash',
        'expected_ewallet', 'declared_ewallet', 'verified_ewallet',
        'expected_bank_transfer', 'declared_bank_transfer', 'verified_bank_transfer',
        'verification_details', 'status', 'submitted_by', 'submitted_at',
        'verified_by', 'verified_at', 'remarks', 'original_remittance_id',
        'correction_request_id', 'voided_by', 'voided_at', 'void_reason',
    ];

    protected $attributes = [
        'status' => 'DRAFT', 'expected_cash' => '0.00', 'declared_cash' => '0.00',
        'expected_ewallet' => '0.00', 'declared_ewallet' => '0.00',
        'expected_bank_transfer' => '0.00', 'declared_bank_transfer' => '0.00',
    ];

    protected function casts(): array
    {
        $casts = [
            'collection_date' => 'date', 'status' => RemittanceStatus::class,
            'verification_details' => 'array', 'submitted_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime', 'voided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
        foreach (['cash', 'ewallet', 'bank_transfer'] as $channel) {
            foreach (['expected', 'declared', 'verified'] as $prefix) {
                $casts[$prefix.'_'.$channel] = 'decimal:2';
            }
        }

        return $casts;
    }

    protected static function booted(): void
    {
        static::updating(function (Remittance $row): void {
            $from = $row->getOriginal('status');
            $to = $row->status;
            $only = fn (array $fields) => array_diff(array_keys($row->getDirty()), [...$fields, 'updated_at']) === [];
            if ($from === RemittanceStatus::DRAFT && $to === RemittanceStatus::DRAFT
                && $only(['collection_date', 'declared_cash', 'declared_ewallet', 'declared_bank_transfer', 'remarks'])) {
                return;
            }
            if ($from === RemittanceStatus::DRAFT && $to === RemittanceStatus::SUBMITTED
                && $only(['status', 'expected_cash', 'expected_ewallet', 'expected_bank_transfer',
                    'submitted_by', 'submitted_at', 'original_remittance_id'])
                && $row->submitted_at !== null && $row->submitted_by !== null
                && (int) $row->submitted_by === (int) $row->collector_id) {
                return;
            }
            if ($from === RemittanceStatus::SUBMITTED && $to === RemittanceStatus::UNDER_REVIEW && $only(['status'])) {
                return;
            }
            if (in_array($from, [RemittanceStatus::SUBMITTED, RemittanceStatus::UNDER_REVIEW], true)
                && in_array($to, [RemittanceStatus::DISCREPANCY, RemittanceStatus::RECONCILED], true)
                && $only(['status', 'verified_cash', 'verified_ewallet', 'verified_bank_transfer',
                    'verification_details', 'verified_by', 'verified_at'])
                && $row->verified_by !== null && (int) $row->verified_by !== (int) $row->collector_id
                && $row->verified_at !== null && $row->submitted_at !== null
                && ! $row->verified_at->lessThan($row->submitted_at)
                && $row->verified_cash !== null && $row->verified_ewallet !== null && $row->verified_bank_transfer !== null
                && $row->verification_details !== null) {
                return;
            }
            if ($from === RemittanceStatus::DISCREPANCY && $to === RemittanceStatus::RECONCILED && $only(['status'])
                && ! $row->discrepancies()->where('status', '<>', DiscrepancyStatus::RESOLVED->value)->exists()) {
                return;
            }
            if ($from === RemittanceStatus::RECONCILED && $to === RemittanceStatus::DISCREPANCY && $only(['status'])
                && $row->discrepancies()->where('status', '<>', DiscrepancyStatus::RESOLVED->value)->exists()) {
                return;
            }
            if (in_array($from, [RemittanceStatus::SUBMITTED, RemittanceStatus::UNDER_REVIEW,
                RemittanceStatus::DISCREPANCY, RemittanceStatus::RECONCILED], true)
                && $to === RemittanceStatus::VOIDED
                && $only(['status', 'correction_request_id', 'voided_by', 'voided_at', 'void_reason'])
                && $row->correction_request_id !== null && $row->voided_by !== null
                && $row->voided_at !== null && $row->submitted_at !== null
                && ! $row->voided_at->lessThan($row->submitted_at) && trim((string) $row->void_reason) !== ''
                && (int) $row->voided_by !== (int) $row->collector_id) {
                $request = $row->correctionRequest()->first();
                if ($request !== null && ($request->isApproved() || $request->isExecuted())
                    && $request->correction_type === 'REMITTANCE_VOID' && $request->entity_type === 'remittances'
                    && (string) $request->entity_key === (string) $row->id) {
                    return;
                }
            }

            throw new LogicException('Submitted remittance evidence is immutable; use a documented workflow transition.');
        });
        static::deleting(function (Remittance $row): void {
            if ($row->status !== RemittanceStatus::DRAFT || $row->paymentLinks()->exists()
                || $row->discrepancies()->exists() || $row->supplements()->exists()) {
                throw new LogicException('Historical remittance records cannot be deleted.');
            }
        });
    }

    public function collector(): BelongsTo { return $this->belongsTo(User::class, 'collector_id'); }
    public function submitter(): BelongsTo { return $this->belongsTo(User::class, 'submitted_by'); }
    public function verifier(): BelongsTo { return $this->belongsTo(User::class, 'verified_by'); }
    public function voider(): BelongsTo { return $this->belongsTo(User::class, 'voided_by'); }
    public function originalRemittance(): BelongsTo { return $this->belongsTo(self::class, 'original_remittance_id'); }
    public function supplements(): HasMany { return $this->hasMany(self::class, 'original_remittance_id'); }
    public function correctionRequest(): BelongsTo { return $this->belongsTo(CorrectionRequest::class); }
    public function paymentLinks(): HasMany { return $this->hasMany(RemittancePayment::class)->orderBy('id'); }
    public function discrepancies(): HasMany { return $this->hasMany(ReconciliationDiscrepancy::class)->orderBy('id'); }

    public function variances(): array
    {
        return app(ChannelVarianceCalculator::class)->calculate([
            'expected_cash' => $this->expected_cash, 'verified_cash' => $this->verified_cash,
            'expected_ewallet' => $this->expected_ewallet, 'verified_ewallet' => $this->verified_ewallet,
            'expected_bank_transfer' => $this->expected_bank_transfer, 'verified_bank_transfer' => $this->verified_bank_transfer,
        ]);
    }
}
