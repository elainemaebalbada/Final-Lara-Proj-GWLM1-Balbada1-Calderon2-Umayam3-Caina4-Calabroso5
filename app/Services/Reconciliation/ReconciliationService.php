<?php

namespace App\Services\Reconciliation;

use App\Enums\DiscrepancyStatus;
use App\Enums\DiscrepancyType;
use App\Enums\RemittanceStatus;
use App\Models\CorrectionRequest;
use App\Models\Payment;
use App\Models\ReconciliationDiscrepancy;
use App\Models\Remittance;
use App\Models\RemittancePayment;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Billing\FinancialCorrectionService;
use App\Services\Billing\FinancialWorkflowSupport;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Independent review of cash counted and noncash actually confirmed by the reviewer. */
final class ReconciliationService
{
    public function __construct(
        private readonly FinancialWorkflowSupport $guard,
        private readonly DiscrepancyRecordBuilder $builder,
        private readonly AuditService $audit,
    ) {}

    private function reviewer(User $actor, Remittance $row, ?string $overrideReason): array
    {
        $actor = $this->guard->actor($actor, 'treasurer', 'admin');
        if ((int) $actor->id === (int) $row->collector_id || (int) $actor->id === (int) $row->submitted_by) {
            throw new AuthorizationException('Employees cannot reconcile their own collections.');
        }

        return [$actor, $actor->isAdmin() ? $this->guard->reason($overrideReason ?? '') : null];
    }

    /** Lock included payments before their remittance; reversals use the same order. */
    public function lockRemittance(int $id): Remittance
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Reconciliation requires a transaction.');
        }
        $ids = RemittancePayment::query()->where('remittance_id', $id)->orderBy('payment_id')->pluck('payment_id');
        Payment::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
        $row = Remittance::query()->lockForUpdate()->findOrFail($id);
        $currentIds = RemittancePayment::query()->where('remittance_id', $id)->orderBy('payment_id')->pluck('payment_id');
        if ($ids->all() !== $currentIds->all()) {
            $this->guard->reject('remittance', 'Payment inclusion changed. Reload the remittance.');
        }

        return $row;
    }

    public function beginReview(User $actor, int $id, ?string $overrideReason = null, ?string $ipAddress = null): Remittance
    {
        return DB::transaction(function () use ($actor, $id, $overrideReason, $ipAddress) {
            $row = $this->lockRemittance($id);
            [$actor, $override] = $this->reviewer($actor, $row, $overrideReason);
            if ($row->status !== RemittanceStatus::SUBMITTED) {
                $this->guard->reject('remittance', 'Only a submitted remittance can enter review.');
            }
            $row->update(['status' => RemittanceStatus::UNDER_REVIEW]);
            $this->audit->record($actor, 'REMITTANCE_REVIEW_STARTED', 'remittances', $row->id,
                'Independent review started for '.$row->number.'.', ['status' => 'SUBMITTED'], ['status' => 'UNDER_REVIEW'], $override, $ipAddress);

            return $row->refresh();
        }, 3);
    }

    /**
     * Noncash evidence contains actual provider/bank-confirmed entries only.
     * Never send account credentials, screenshots or untrusted calculated totals.
     * Zero entries means no confirmed money for that channel, not proof of settlement.
     */
    public function verify(User $actor, int $id, string $cashCount, array $noncashEvidence,
        ?string $overrideReason = null, ?string $ipAddress = null): Remittance
    {
        return DB::transaction(function () use ($actor, $id, $cashCount, $noncashEvidence, $overrideReason, $ipAddress) {
            $row = $this->lockRemittance($id);
            [$actor, $override] = $this->reviewer($actor, $row, $overrideReason);
            if (! in_array($row->status, [RemittanceStatus::SUBMITTED, RemittanceStatus::UNDER_REVIEW], true)) {
                $this->guard->reject('remittance', 'Only an unverified submitted remittance can be verified.');
            }
            $time = CarbonImmutable::now('UTC');
            $links = $row->paymentLinks()->with('payment')->get();
            if ($links->isEmpty()) {
                $this->guard->reject('remittance', 'There are no submitted payment links.');
            }
            $expected = array_fill_keys(['cash', 'ewallet', 'bank_transfer'], '0.00');
            $payments = [];
            foreach ($links as $link) {
                $payment = $link->payment;
                $channel = strtolower($payment->method);
                if (! isset($expected[$channel]) || (int) $payment->received_by !== (int) $row->collector_id
                    || $payment->received_at->setTimezone('Asia/Manila')->toDateString() !== $row->collection_date->toDateString()
                    || $payment->amount !== $link->included_amount) {
                    $this->guard->reject('remittance', 'Submitted payment links are inconsistent.');
                }
                $expected[$channel] = bcadd($expected[$channel], $link->included_amount, 2);
                $payments[$payment->id] = $payment;
            }
            foreach ($expected as $channel => $amount) {
                if ($amount !== $row->{'expected_'.$channel}) {
                    $this->guard->reject('remittance', 'Submitted expected totals disagree with payment evidence.');
                }
            }
            // Serialize evidence use across remittances. Payment/remittance locks come first.
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(561110, 1)');
            }
            $evidence = $this->normalizeEvidence($noncashEvidence, $row, $actor, $time);
            $amounts = ['verified_cash' => $this->guard->money($cashCount, true)];
            $matched = [];
            $issues = [];
            foreach ($evidence as $channel => &$entries) {
                $sum = '0.00';
                foreach ($entries as &$entry) {
                    $sum = bcadd($sum, $entry['amount'], 2);
                    $payment = collect($payments)->first(fn (Payment $p) =>
                        $p->method === strtoupper($channel) && $p->payment_provider === $entry['provider']
                        && $p->external_reference === $entry['reference']);
                    $entry['payment_id'] = $payment?->id;
                    if ($payment === null) {
                        if (Payment::query()->where('method', strtoupper($channel))
                            ->where('payment_provider', $entry['provider'])->where('external_reference', $entry['reference'])->exists()) {
                            $this->guard->reject('evidence', 'This confirmed reference belongs to a payment outside this remittance.');
                        }
                        $issues[] = $this->builder->nonMonetary(DiscrepancyType::INCORRECT_RECORD,
                            'Confirmed '.$channel.' reference '.$entry['reference'].' is not an included payment.', $row->id, $actor->id, $time, strtoupper($channel));
                    } else {
                        $matched[$payment->id] = true;
                        if ($payment->amount !== $entry['amount']) {
                            $issues[] = $this->builder->nonMonetary(DiscrepancyType::INCORRECT_RECORD,
                                'Confirmed amount differs from payment '.$payment->number.'.', $row->id, $actor->id, $time, $payment->method);
                        }
                    }
                }
                unset($entry);
                $amounts['verified_'.$channel] = $this->guard->money($sum, true);
            }
            unset($entries);
            foreach ($payments as $payment) {
                if ($payment->status !== Payment::STATUS_RECORDED || $payment->reversal()->exists()) {
                    $issues[] = $this->builder->nonMonetary(DiscrepancyType::INCORRECT_RECORD,
                        'Payment '.$payment->number.' was reversed after submission; review the historical remittance.', $row->id, $actor->id, $time, $payment->method);
                }
                if ($payment->method !== Payment::METHOD_CASH && ! isset($matched[$payment->id])) {
                    $missing = trim((string) $payment->payment_provider) === '' || trim((string) $payment->external_reference) === '';
                    $issues[] = $this->builder->nonMonetary($missing ? DiscrepancyType::MISSING_REFERENCE : DiscrepancyType::UNVERIFIED_NONCASH,
                        'No independently confirmed receipt for payment '.$payment->number.'.', $row->id, $actor->id, $time, $payment->method);
                }
            }
            foreach ($expected as $channel => $amount) {
                $amounts['expected_'.$channel] = $amount;
            }
            $issues = [...$this->builder->monetary($amounts, $row->id, $actor->id, $time)['discrepancies'], ...$issues];
            $verified = array_filter($amounts, fn ($key) => str_starts_with($key, 'verified_'), ARRAY_FILTER_USE_KEY);
            $status = $issues === [] ? RemittanceStatus::RECONCILED : RemittanceStatus::DISCREPANCY;
            $previousStatus = $row->status->value;
            $row->update([
                ...$verified, 'verification_details' => $evidence, 'verified_by' => $actor->id,
                'verified_at' => $time, 'status' => $status,
            ]);
            foreach ($issues as $issue) {
                $record = $row->discrepancies()->create($issue);
                $this->audit->record($actor, 'DISCREPANCY_IDENTIFIED', 'reconciliation_discrepancies', $record->id,
                    'Discrepancy identified for '.$row->number.'.', null, ['remittance_id' => $row->id, 'type' => $record->type->value,
                        'payment_method' => $record->payment_method, 'variance' => $record->variance, 'description' => $record->description], $override, $ipAddress);
            }
            $this->audit->record($actor, 'REMITTANCE_VERIFIED', 'remittances', $row->id,
                'Independent verification recorded for '.$row->number.'.', ['status' => $previousStatus],
                [...$verified, 'status' => $status->value, 'discrepancy_count' => count($issues)], $override, $ipAddress);

            return $row->refresh()->load('discrepancies');
        }, 3);
    }

    private function normalizeEvidence(array $input, Remittance $row, User $actor, CarbonImmutable $time): array
    {
        $channels = ['ewallet', 'bank_transfer'];
        if (array_diff(array_keys($input), $channels) !== []) {
            $this->guard->reject('evidence', 'Only e-wallet and bank transfer receipt evidence is accepted.');
        }
        $seen = [];
        // References cannot be counted in more than one effective verification.
        foreach (Remittance::query()->where('id', '<>', $row->id)->whereNotNull('verified_at')
            ->where('status', '<>', RemittanceStatus::VOIDED->value)->cursor() as $other) {
            foreach ($channels as $channel) {
                foreach ($other->verification_details[$channel] ?? [] as $entry) {
                    $seen[$this->evidenceKey($channel, $entry['provider'], $entry['reference'])] = true;
                }
            }
        }
        $details = [];
        foreach ($channels as $channel) {
            $entries = $input[$channel] ?? [];
            if (! is_array($entries) || ! array_is_list($entries) || count($entries) > 2000) {
                $this->guard->reject('evidence', 'Supply a list of independently confirmed receipts for each noncash channel.');
            }
            $details[$channel] = [];
            foreach ($entries as $entry) {
                if (! is_array($entry) || count($entry) !== 5
                    || array_diff(['provider', 'reference', 'amount', 'verification_date', 'source'], array_keys($entry)) !== []) {
                    $this->guard->reject('evidence', 'Provide provider, reference, amount, verification date and independent evidence source only.');
                }
                foreach (['provider', 'reference'] as $field) {
                    if (! is_string($entry[$field]) || trim($entry[$field]) === '' || mb_strlen($entry[$field]) > 150) {
                        $this->guard->reject('evidence', 'A valid provider and transaction reference are required.');
                    }
                }
                $source = $channel === 'ewallet' ? 'PROVIDER_LEDGER' : 'BANK_STATEMENT';
                if ($entry['source'] !== $source) {
                    $this->guard->reject('evidence', 'Independent provider ledger or bank statement confirmation is required; a screenshot alone is not sufficient.');
                }
                $date = $entry['verification_date'];
                if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
                    || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
                    || $date < $row->collection_date->toDateString() || $date > $time->setTimezone('Asia/Manila')->toDateString()) {
                    $this->guard->reject('evidence', 'Verification date must be within the collection-to-review period.');
                }
                $provider = mb_strtoupper(trim($entry['provider']));
                if (mb_strlen($provider) > 100) {
                    $this->guard->reject('evidence', 'Provider exceeds the allowed length.');
                }
                $reference = trim($entry['reference']);
                $key = $this->evidenceKey($channel, $provider, $reference);
                if (isset($seen[$key])) {
                    $this->guard->reject('evidence', 'A confirmed noncash reference cannot be counted twice.');
                }
                $seen[$key] = true;
                $details[$channel][] = ['provider' => $provider, 'reference' => $reference,
                    'amount' => $this->guard->money($entry['amount']), 'verification_date' => $date,
                    'source' => $source, 'verifier_id' => $actor->id];
            }
        }

        return $details;
    }

    private function evidenceKey(string $channel, string $provider, string $reference): string
    {
        return json_encode([$channel, mb_strtolower(trim($provider)), mb_strtolower(trim($reference))], JSON_THROW_ON_ERROR);
    }

    public function explain(User $actor, int $discrepancyId, string $explanation, ?string $ipAddress = null): ReconciliationDiscrepancy
    {
        return DB::transaction(function () use ($actor, $discrepancyId, $explanation, $ipAddress) {
            $actor = $this->guard->actor($actor, 'collector', 'admin');
            [$row, $issue] = $this->lockIssue($discrepancyId);
            if ((int) $row->collector_id !== (int) $actor->id) {
                throw new AuthorizationException('Only the responsible collector can submit an explanation.');
            }
            $this->audit->record($actor, 'DISCREPANCY_EXPLAINED', 'reconciliation_discrepancies', $issue->id,
                'Collector explanation for '.$row->number.'.', null, ['remittance_id' => $row->id], $this->guard->reason($explanation), $ipAddress);

            return $issue;
        }, 3);
    }

    public function reviewDiscrepancy(User $actor, int $discrepancyId, string $notes, ?string $overrideReason = null, ?string $ipAddress = null): ReconciliationDiscrepancy
    {
        return DB::transaction(function () use ($actor, $discrepancyId, $notes, $overrideReason, $ipAddress) {
            [$row, $issue] = $this->lockIssue($discrepancyId);
            [$actor, $override] = $this->reviewer($actor, $row, $overrideReason);
            $notes = $this->guard->reason($notes);
            if ($issue->status === DiscrepancyStatus::OPEN) {
                $issue->update(['status' => DiscrepancyStatus::UNDER_REVIEW]);
            }
            $this->audit->record($actor, 'DISCREPANCY_REVIEWED', 'reconciliation_discrepancies', $issue->id,
                'Discrepancy reviewed for '.$row->number.'.', null, ['remittance_id' => $row->id, 'review_notes' => $notes], $override, $ipAddress);

            return $issue->refresh();
        }, 3);
    }

    /** Document resolution, never retroactively alter verification amounts or customer balances. */
    public function resolve(User $actor, int $discrepancyId, string $notes, string $evidenceReference,
        ?int $correctionId = null, ?string $overrideReason = null, ?string $ipAddress = null): ReconciliationDiscrepancy
    {
        return DB::transaction(function () use ($actor, $discrepancyId, $notes, $evidenceReference, $correctionId, $overrideReason, $ipAddress) {
            [$row, $issue] = $this->lockIssue($discrepancyId);
            [$actor, $override] = $this->reviewer($actor, $row, $overrideReason);
            $notes = $this->guard->reason($notes);
            $evidenceReference = $this->guard->reason($evidenceReference);
            if ($correctionId !== null) {
                $correction = CorrectionRequest::query()->findOrFail($correctionId);
                $paymentIds = $row->paymentLinks()->pluck('payment_id');
                $related = false;
                if ($correction->isExecuted() && FinancialCorrectionService::supports($correction)) {
                    $related = match ($correction->entity_type) {
                        'payments' => $paymentIds->contains((int) $correction->entity_key),
                        'bills' => DB::table('payment_allocations')->whereIn('payment_id', $paymentIds)
                            ->where('bill_id', $correction->entity_key)->exists(),
                        default => false,
                    };
                }
                if (! $related) {
                    $this->guard->reject('correction', 'Link only an executed financial correction related to an included payment or allocated bill.');
                }
            }
            // Financial changes must follow their own approved correction workflow; this is documentary closure only.
            $issue->update(['status' => DiscrepancyStatus::RESOLVED, 'resolution_notes' => $notes,
                'resolved_at' => CarbonImmutable::now('UTC'), 'resolved_by' => $actor->id, 'correction_request_id' => $correctionId]);
            $this->audit->record($actor, 'DISCREPANCY_RESOLVED', 'reconciliation_discrepancies', $issue->id,
                'Documented resolution for '.$row->number.'.', null, ['remittance_id' => $row->id, 'resolution_notes' => $notes,
                    'evidence_reference' => $evidenceReference, 'correction_request_id' => $correctionId], $override, $ipAddress);
            if (! $row->discrepancies()->where('status', '<>', DiscrepancyStatus::RESOLVED->value)->exists()) {
                $row->update(['status' => RemittanceStatus::RECONCILED]);
                $this->audit->record($actor, 'REMITTANCE_RECONCILED', 'remittances', $row->id,
                    'All discrepancies documented and resolved for '.$row->number.'.', ['status' => 'DISCREPANCY'],
                    ['status' => 'RECONCILED'], $override, $ipAddress);
            }

            return $issue->refresh();
        }, 3);
    }

    private function lockIssue(int $id): array
    {
        $candidate = ReconciliationDiscrepancy::query()->findOrFail($id);
        $row = $this->lockRemittance($candidate->remittance_id);
        $issue = ReconciliationDiscrepancy::query()->lockForUpdate()->findOrFail($id);
        if ($row->status !== RemittanceStatus::DISCREPANCY || $issue->status === DiscrepancyStatus::RESOLVED) {
            $this->guard->reject('discrepancy', 'Only unresolved discrepancies on effective remittances can be reviewed.');
        }

        return [$row, $issue];
    }

    /** Called atomically by the approved payment-reversal workflow, already holding the payment lock. */
    public function recordPaymentReversal(User $actor, Payment $payment, ?string $ipAddress = null): void
    {
        if (DB::transactionLevel() === 0 || $payment->status !== Payment::STATUS_REVERSED || ! $payment->reversal()->exists()) {
            throw new \LogicException('A posted payment reversal in a financial transaction is required.');
        }
        $actor = $this->guard->actor($actor, 'admin');
        $ids = $payment->remittanceLinks()->orderBy('remittance_id')->pluck('remittance_id');
        foreach (Remittance::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get() as $row) {
            if (! in_array($row->status, [RemittanceStatus::RECONCILED, RemittanceStatus::DISCREPANCY], true)) {
                continue;
            }
            $description = 'Payment '.$payment->number.' was reversed after verification; review the historical remittance.';
            if ($row->discrepancies()->where('description', $description)->exists()) {
                continue;
            }
            $issue = $row->discrepancies()->create($this->builder->nonMonetary(DiscrepancyType::INCORRECT_RECORD,
                $description, $row->id, $actor->id, CarbonImmutable::now('UTC'), $payment->method));
            if ($row->status === RemittanceStatus::RECONCILED) {
                $row->update(['status' => RemittanceStatus::DISCREPANCY]);
            }
            $this->audit->record($actor, 'DISCREPANCY_IDENTIFIED', 'reconciliation_discrepancies', $issue->id,
                $description, null, ['remittance_id' => $row->id, 'payment_id' => $payment->id, 'type' => $issue->type->value], null, $ipAddress);
        }
    }
}
