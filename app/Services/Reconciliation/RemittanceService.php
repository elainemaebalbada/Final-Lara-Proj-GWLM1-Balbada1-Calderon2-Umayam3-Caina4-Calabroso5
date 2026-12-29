<?php

namespace App\Services\Reconciliation;

use App\Enums\RemittanceStatus;
use App\Models\Payment;
use App\Models\Remittance;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Billing\FinancialNumberService;
use App\Services\Billing\FinancialWorkflowSupport;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Daily collection handoff; submission is evidence, not reconciliation. */
final class RemittanceService
{
    private const CHANNELS = ['cash', 'ewallet', 'bank_transfer'];

    public function __construct(
        private readonly FinancialWorkflowSupport $guard,
        private readonly FinancialNumberService $numbers,
        private readonly AuditService $audit,
    ) {}

    /** A collector (or documented admin receiver) can see only their own eligible receipts. */
    public function getEligiblePayments(User $actor, string $collectionDate): Collection
    {
        $actor = $this->guard->actor($actor, 'collector', 'admin');
        $date = $this->date($collectionDate);

        return $this->eligibleQuery($actor->id, $date)->orderBy('received_at')->orderBy('id')->get();
    }

    public function preview(User $actor, string $collectionDate, array $paymentIds, array $declared, ?string $remarks = null, ?string $overrideReason = null): array
    {
        $actor = $this->guard->actor($actor, 'collector', 'admin');
        $plan = $this->plan($actor, $collectionDate, $paymentIds, $declared, $remarks, $overrideReason);

        return [...$plan, 'fingerprint' => $this->fingerprint($plan)];
    }

    public function submit(User $actor, string $collectionDate, array $paymentIds, array $declared, string $expectedFingerprint, ?string $remarks = null, ?string $overrideReason = null, ?string $ipAddress = null): Remittance
    {
        return DB::transaction(function () use ($actor, $collectionDate, $paymentIds, $declared, $expectedFingerprint, $remarks, $overrideReason, $ipAddress) {
            $actor = $this->guard->actor($actor, 'collector', 'admin');
            $this->lockSubmission($actor->id, $paymentIds);
            $plan = $this->plan($actor, $collectionDate, $paymentIds, $declared, $remarks, $overrideReason);
            $this->assertFingerprint($plan, $expectedFingerprint);
            $draft = $this->newDraft($actor, $plan['collection_date'], $plan['declared'], $plan['remarks']);

            return $this->post($actor, $draft, $plan, $ipAddress);
        }, 3);
    }

    public function createDraft(User $actor, string $collectionDate, array $declared, ?string $remarks = null, ?string $overrideReason = null, ?string $ipAddress = null): Remittance
    {
        return DB::transaction(function () use ($actor, $collectionDate, $declared, $remarks, $overrideReason, $ipAddress) {
            $actor = $this->guard->actor($actor, 'collector', 'admin');
            $override = $this->override($actor, $overrideReason);
            $draft = $this->newDraft($actor, $this->date($collectionDate)->toDateString(), $this->declarations($declared), $this->remarks($remarks));
            $this->audit->record($actor, 'REMITTANCE_DRAFT_CREATED', 'remittances', $draft->id,
                'Remittance draft '.$draft->number.' created.', null, ['number' => $draft->number, 'collection_date' => $draft->collection_date->toDateString()], $override, $ipAddress);

            return $draft;
        }, 3);
    }

    public function updateDraft(User $actor, int $draftId, string $collectionDate, array $declared, ?string $remarks = null, ?string $overrideReason = null, ?string $ipAddress = null): Remittance
    {
        return DB::transaction(function () use ($actor, $draftId, $collectionDate, $declared, $remarks, $overrideReason, $ipAddress) {
            $actor = $this->guard->actor($actor, 'collector', 'admin');
            $override = $this->override($actor, $overrideReason);
            $draft = Remittance::query()->lockForUpdate()->findOrFail($draftId);
            $this->assertOwnDraft($actor, $draft);
            $attributes = ['collection_date' => $this->date($collectionDate)->toDateString(), ...$this->declarations($declared), 'remarks' => $this->remarks($remarks)];
            $draft->update($attributes);
            $this->audit->record($actor, 'REMITTANCE_DRAFT_UPDATED', 'remittances', $draft->id,
                'Remittance draft '.$draft->number.' updated.', null, ['number' => $draft->number, ...$attributes], $override, $ipAddress);

            return $draft->refresh();
        }, 3);
    }

    public function deleteDraft(User $actor, int $draftId, string $reason, ?string $ipAddress = null): void
    {
        DB::transaction(function () use ($actor, $draftId, $reason, $ipAddress) {
            $actor = $this->guard->actor($actor, 'admin');
            $reason = $this->guard->reason($reason);
            $draft = Remittance::query()->lockForUpdate()->findOrFail($draftId);
            if ($draft->status !== RemittanceStatus::DRAFT || $draft->paymentLinks()->exists()
                || $draft->discrepancies()->exists() || $draft->supplements()->exists()) {
                $this->guard->reject('remittance', 'Only eligible unsubmitted, unlinked drafts may be deleted.');
            }
            $this->audit->record($actor, 'REMITTANCE_DRAFT_DELETED', 'remittances', $draft->id,
                'Unused remittance draft '.$draft->number.' deleted.', ['number' => $draft->number, 'collector_id' => $draft->collector_id], null, $reason, $ipAddress);
            $draft->delete();
        }, 3);
    }

    public function previewDraft(User $actor, int $draftId, array $paymentIds, ?string $overrideReason = null): array
    {
        $actor = $this->guard->actor($actor, 'collector', 'admin');
        $draft = Remittance::query()->findOrFail($draftId);
        $this->assertOwnDraft($actor, $draft);
        $plan = $this->plan($actor, $draft->collection_date->toDateString(), $paymentIds, $this->draftDeclarations($draft), $draft->remarks, $overrideReason);
        $plan['draft_id'] = $draft->id;

        return [...$plan, 'fingerprint' => $this->fingerprint($plan)];
    }

    public function submitDraft(User $actor, int $draftId, array $paymentIds, string $expectedFingerprint, ?string $overrideReason = null, ?string $ipAddress = null): Remittance
    {
        return DB::transaction(function () use ($actor, $draftId, $paymentIds, $expectedFingerprint, $overrideReason, $ipAddress) {
            $actor = $this->guard->actor($actor, 'collector', 'admin');
            $this->lockSubmission($actor->id, $paymentIds);
            $draft = Remittance::query()->lockForUpdate()->findOrFail($draftId);
            $this->assertOwnDraft($actor, $draft);
            $plan = $this->plan($actor, $draft->collection_date->toDateString(), $paymentIds, $this->draftDeclarations($draft), $draft->remarks, $overrideReason);
            $plan['draft_id'] = $draft->id;
            $this->assertFingerprint($plan, $expectedFingerprint);

            return $this->post($actor, $draft, $plan, $ipAddress);
        }, 3);
    }

    private function lockSubmission(int $collectorId, array $paymentIds): void
    {
        $ids = $this->ids($paymentIds);
        // No connection or bill locks are acquired after these payment locks.
        // Reversal already takes payment locks, so a reversal before submission
        // is rejected, and one after submission is retained as later history.
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(561109, hashtext(CAST(? AS text)))', [(string) $collectorId]);
        }
        Payment::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    private function eligibleQuery(int $collectorId, CarbonImmutable $date): Builder
    {
        return Payment::query()->with('validReceipt')
            ->where('received_by', $collectorId)->where('status', Payment::STATUS_RECORDED)
            ->where('received_at', '>=', $date->utc())->where('received_at', '<', $date->addDay()->utc())
            ->where('received_at', '<=', CarbonImmutable::now('UTC'))
            ->whereHas('validReceipt')->whereDoesntHave('reversal')
            ->whereDoesntHave('remittanceLinks.remittance', fn (Builder $query) => $query->where('status', '!=', RemittanceStatus::VOIDED->value));
    }

    private function plan(User $actor, string $collectionDate, array $paymentIds, array $declared, ?string $remarks, ?string $overrideReason): array
    {
        $date = $this->date($collectionDate);
        $ids = $this->ids($paymentIds);
        $payments = $this->eligibleQuery($actor->id, $date)->whereIn('id', $ids)->orderBy('id')->get();
        if ($payments->count() !== count($ids)) {
            $this->guard->reject('payments', 'Selected payments are not all eligible for this collector and collection date. Refresh the preview.');
        }
        $expected = [];
        foreach (self::CHANNELS as $channel) {
            $expected['expected_'.$channel] = BigDecimal::zero()->toScale(2);
        }
        $rows = [];
        foreach ($payments as $payment) {
            $key = 'expected_'.strtolower($payment->method);
            if (! isset($expected[$key]) || $payment->validReceipt === null) {
                $this->guard->reject('payments', 'An included payment has invalid channel or receipt information.');
            }
            $amount = $this->guard->money($payment->amount);
            $expected[$key] = $expected[$key]->plus($amount);
            $rows[] = ['payment_id' => $payment->id, 'number' => $payment->number,
                'receipt_number' => $payment->validReceipt->number, 'method' => $payment->method,
                'included_amount' => $amount, 'received_at' => $payment->received_at->utc()->format('Y-m-d H:i:s')];
        }
        return [
            'collector_id' => $actor->id, 'collection_date' => $date->toDateString(),
            'payment_links' => $rows, 'expected' => array_map(fn ($sum) => $this->guard->money((string) $sum, true), $expected),
            'declared' => $this->declarations($declared), 'remarks' => $this->remarks($remarks),
            'override_reason' => $this->override($actor, $overrideReason),
        ];
    }

    private function post(User $actor, Remittance $draft, array $plan, ?string $ipAddress): Remittance
    {
        $root = Remittance::query()->where('collector_id', $actor->id)->whereDate('collection_date', $plan['collection_date'])
            ->where('status', '!=', RemittanceStatus::DRAFT->value)->orderBy('id')->first();
        foreach ($plan['payment_links'] as $row) {
            $draft->paymentLinks()->create(['payment_id' => $row['payment_id'], 'included_amount' => $row['included_amount']]);
        }
        $draft->update([
            ...$plan['expected'], 'status' => RemittanceStatus::SUBMITTED,
            'submitted_by' => $actor->id, 'submitted_at' => CarbonImmutable::now('UTC'),
            'original_remittance_id' => $root?->original_remittance_id ?? $root?->id,
        ]);
        $this->audit->record($actor, 'REMITTANCE_SUBMITTED', 'remittances', $draft->id,
            'Daily collection remittance '.$draft->number.' submitted.', null,
            ['number' => $draft->number, 'collection_date' => $plan['collection_date'], 'collector_id' => $actor->id,
                'expected' => $plan['expected'], 'declared' => $plan['declared'], 'payments' => $plan['payment_links'],
                'original_remittance_id' => $draft->original_remittance_id, 'administrator_override' => $actor->isAdmin()],
            $plan['override_reason'], $ipAddress);

        return $draft->fresh(['paymentLinks.payment']);
    }

    private function newDraft(User $actor, string $date, array $declared, ?string $remarks): Remittance
    {
        return Remittance::create(['number' => $this->numbers->nextRemittance(CarbonImmutable::now('UTC')),
            'collector_id' => $actor->id, 'collection_date' => $date, ...$declared,
            'remarks' => $remarks, 'status' => RemittanceStatus::DRAFT]);
    }

    private function assertOwnDraft(User $actor, Remittance $draft): void
    {
        if ((int) $draft->collector_id !== (int) $actor->id) {
            throw new \Illuminate\Auth\Access\AuthorizationException('A collector can submit only their own collection.');
        }
        if ($draft->status !== RemittanceStatus::DRAFT || $draft->paymentLinks()->exists()) {
            $this->guard->reject('remittance', 'Only an unsubmitted draft may be edited or submitted.');
        }
    }

    private function ids(array $ids): array
    {
        if (! array_is_list($ids) || $ids === [] || count($ids) > 2000) {
            $this->guard->reject('payments', 'Select between 1 and 2000 distinct payment identifiers.');
        }
        $seen = [];
        foreach ($ids as $id) {
            if (! is_int($id) || $id < 1 || isset($seen[$id])) {
                $this->guard->reject('payments', 'Select distinct positive payment identifiers.');
            }
            $seen[$id] = true;
        }
        sort($ids, SORT_NUMERIC);

        return $ids;
    }

    private function date(string $date): CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
            || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
            || $date > CarbonImmutable::now('Asia/Manila')->toDateString()) {
            $this->guard->reject('collection_date', 'Select a valid, non-future Manila collection date.');
        }

        return CarbonImmutable::parse($date, 'Asia/Manila')->startOfDay();
    }

    private function declarations(array $values): array
    {
        $keys = array_map(fn ($channel) => 'declared_'.$channel, self::CHANNELS);
        if (count($values) !== count($keys) || array_diff($keys, array_keys($values)) !== []) {
            $this->guard->reject('declared', 'Supply all three declared channel amounts, including zeros.');
        }
        $normalized = [];
        foreach ($keys as $key) {
            $normalized[$key] = $this->guard->money($values[$key], true);
        }

        return $normalized;
    }

    private function draftDeclarations(Remittance $draft): array
    {
        return $draft->only(['declared_cash', 'declared_ewallet', 'declared_bank_transfer']);
    }

    private function remarks(?string $remarks): ?string
    {
        $remarks = trim($remarks ?? '');
        if (mb_strlen($remarks) > 5000) {
            $this->guard->reject('remarks', 'Remarks must not exceed 5000 characters.');
        }

        return $remarks === '' ? null : $remarks;
    }

    private function override(User $actor, ?string $reason): ?string
    {
        return $actor->isAdmin() ? $this->guard->reason($reason ?? '') : null;
    }

    private function fingerprint(array $plan): string
    {
        return hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));
    }

    private function assertFingerprint(array $plan, string $expected): void
    {
        if (! hash_equals($this->fingerprint($plan), $expected)) {
            $this->guard->reject('preview', 'Collection details changed. Preview again before submitting.');
        }
    }
}
