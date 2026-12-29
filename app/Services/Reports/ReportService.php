<?php

namespace App\Services\Reports;

use App\Enums\DiscrepancyStatus;
use App\Enums\RemittanceStatus;
use App\Models\ActivityLog;
use App\Models\Bill;
use App\Models\BillingAdjustment;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Remittance;
use App\Models\User;
use App\Services\Billing\BillBalanceService;
use App\Services\Billing\FinancialWorkflowSupport;
use App\Support\ManilaDay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Read-only posted financial reports. Dates are Manila calendar dates. */
final class ReportService
{
    private const CHANNELS = ['CASH', 'EWALLET', 'BANK_TRANSFER'];
    private const BILL_FILTERS = ['classification_id', 'meter_number', 'owner', 'status'];
    private const COLLECTION_FILTERS = ['collector_id', 'payment_method', 'classification_id', 'meter_number', 'owner', 'status'];

    public function __construct(
        private readonly FinancialWorkflowSupport $guard,
        private readonly BillBalanceService $balances,
        private readonly CollectionSummaryCalculator $collections,
        private readonly CollectionEfficiencyCalculator $efficiency,
        private readonly AgingBucketClassifier $agingBucket,
        private readonly AgingSummaryCalculator $agingSummary,
        private readonly CsvExportService $csv,
    ) {}

    /** Collection dates for receipts, actual disbursement dates for refunds; validity evaluated at cutoff. */
    public function getCollectionSummary(User $actor, string $from, string $through, array $filters = [], ?string $asOfDate = null): array
    {
        return $this->read(function () use ($actor, $from, $through, $filters, $asOfDate) {
            $actor = $this->guard->actor($actor, 'admin', 'treasurer', 'collector');
            $cutoff = $this->cutoff($asOfDate);
            [$start, $end] = $this->period($from, $through, $cutoff);
            $filters = $this->filters($filters, self::COLLECTION_FILTERS, ['RECORDED', 'REVERSED']);
            $filters = $this->ownCollections($actor, $filters);

            return $this->collectionData($start, $end, $cutoff, $filters) + [
                'from' => $from, 'through' => $through, 'cutoff' => $cutoff->toISOString(), 'filters' => $filters,
                'date_basis' => 'PAYMENT_RECEIVED_REFUND_DISBURSED_REVERSAL_EXECUTED',
            ];
        });
    }

    /** Billing cohort: billing_period month starts, evaluated at the current or selected historical cutoff. */
    public function getFinancialSummary(User $actor, string $from, string $through, array $filters = [], ?string $asOfDate = null): array
    {
        return $this->read(function () use ($actor, $from, $through, $filters, $asOfDate) {
            $this->guard->actor($actor, 'admin', 'treasurer');
            $cutoff = $this->cutoff($asOfDate);
            $this->period($from, $through, $cutoff);
            $filters = $this->filters($filters, self::BILL_FILTERS, ['UNPAID', 'PARTIALLY_PAID', 'PAID']);
            $query = $this->billQuery($filters)->whereDate('billing_period', '>=', $from)->whereDate('billing_period', '<=', $through);
            $rows = $this->billRows($query, $filters, $cutoff, $asOfDate === null);
            $totals = array_fill_keys(['original_amount', 'debit_adjustments', 'credit_adjustments', 'adjusted_payable',
                'gross_allocations', 'completed_refunds', 'effective_settlement', 'capped_settlement',
                'outstanding_balance', 'excess_settlement', 'reserved_refunds', 'refundable_excess'], '0.00');
            if ($asOfDate !== null) {
                $totals['reserved_refunds'] = $totals['refundable_excess'] = null;
            }
            foreach ($rows as $row) {
                foreach (array_keys($totals) as $field) {
                    if ($totals[$field] !== null) {
                        $totals[$field] = bcadd($totals[$field], $row[$field], 2);
                    }
                }
            }

            return ['from' => $from, 'through' => $through, 'cutoff' => $cutoff->toISOString(), 'filters' => $filters,
                'date_basis' => 'BILLING_PERIOD', 'totals' => $totals, 'bill_count' => count($rows),
                'collection_efficiency' => $this->efficiency->percentage(array_map(fn ($row) => [
                    'net_payable' => $row['adjusted_payable'], 'effective_settlement' => $row['effective_settlement'],
                ], $rows)), 'rows' => $rows, 'historical' => $asOfDate !== null];
        });
    }

    /** Aging includes every outstanding effective bill at cutoff (not just bills issued in a selected month). */
    public function getOutstandingSummary(User $actor, ?string $asOfDate = null, array $filters = []): array
    {
        return $this->read(function () use ($actor, $asOfDate, $filters) {
            $this->guard->actor($actor, 'admin', 'treasurer');
            $cutoff = $this->cutoff($asOfDate);
            $date = $cutoff->setTimezone('Asia/Manila')->toDateString();
            $filters = $this->filters($filters, self::BILL_FILTERS, ['UNPAID', 'PARTIALLY_PAID', 'PAID']);
            $rows = [];
            $overdue = '0.00';
            foreach ($this->billRows($this->billQuery($filters), $filters, $cutoff, $asOfDate === null) as $row) {
                if ($row['outstanding_balance'] === '0.00') {
                    continue;
                }
                if ($row['due_date'] === null) {
                    $this->guard->reject('report', 'An outstanding bill has no original due date.');
                }
                $row['original_due_date'] = $row['due_date'];
                $row['aging_bucket'] = $this->agingBucket->classify($row['due_date'], $date);
                $row['days_overdue'] = $row['aging_bucket'] === 'Current' ? 0
                    : (int) CarbonImmutable::parse($row['due_date'], 'UTC')->diffInDays(CarbonImmutable::parse($date, 'UTC'));
                if ($row['days_overdue'] > 0) {
                    $overdue = bcadd($overdue, $row['outstanding_balance'], 2);
                }
                $rows[] = $row;
            }

            return $this->agingSummary->summarize($rows, $date) + ['cutoff_timestamp' => $cutoff->toISOString(),
                'overdue_balance' => $overdue, 'rows' => $rows, 'filters' => $filters];
        });
    }

    /** Header/channel evidence remains historical; valid receipts are counted once in reconciliation metrics. */
    public function getReconciliationSummary(User $actor, string $from, string $through, array $filters = [], ?string $asOfDate = null): array
    {
        return $this->read(function () use ($actor, $from, $through, $filters, $asOfDate) {
            $actor = $this->guard->actor($actor, 'admin', 'treasurer', 'collector');
            $cutoff = $this->cutoff($asOfDate);
            [$start, $end] = $this->period($from, $through, $cutoff);
            $filters = $this->filters($filters, ['collector_id', 'payment_method', 'status'],
                ['SUBMITTED', 'UNDER_REVIEW', 'DISCREPANCY', 'RECONCILED', 'VOIDED', 'NOT_SUBMITTED']);
            $filters = $this->ownCollections($actor, $filters);
            $query = Remittance::query()->whereDate('collection_date', '>=', $from)->whereDate('collection_date', '<=', $through)
                ->whereNotNull('submitted_at')->where('submitted_at', '<=', $this->sqlInstant($cutoff))
                ->with(['paymentLinks', 'discrepancies']);
            if (isset($filters['collector_id'])) {
                $query->where('collector_id', $filters['collector_id']);
            }
            $states = [];
            $rows = [];
            $issues = [];
            foreach ($query->orderBy('collection_date')->orderBy('id')->get() as $row) {
                $status = $this->remittanceStatus($row, $cutoff);
                if ($status !== RemittanceStatus::VOIDED->value) {
                    foreach ($row->paymentLinks as $link) {
                        if (isset($states[$link->payment_id])) {
                            $this->guard->reject('report', 'A payment is included in multiple effective remittances.');
                        }
                        $states[$link->payment_id] = $status;
                    }
                }
                if (isset($filters['status']) && $filters['status'] !== $status) {
                    continue;
                }
                foreach (self::CHANNELS as $method) {
                    if (isset($filters['payment_method']) && $filters['payment_method'] !== $method) {
                        continue;
                    }
                    $channel = strtolower($method);
                    $verified = $row->verified_at !== null && $row->verified_at->lessThanOrEqualTo($cutoff)
                        ? $row->{'verified_'.$channel} : null;
                    $rows[] = ['remittance_id' => $row->id, 'remittance_number' => $row->number,
                        'report_date' => $row->collection_date->toDateString(), 'collector_id' => $row->collector_id,
                        'payment_method' => $method, 'expected_amount' => $row->{'expected_'.$channel},
                        'declared_amount' => $row->{'declared_'.$channel}, 'verified_amount' => $verified,
                        'variance' => $verified === null ? null : bcsub($verified, $row->{'expected_'.$channel}, 2),
                        'status' => $status];
                }
                foreach ($row->discrepancies as $issue) {
                    if ($issue->identified_at->greaterThan($cutoff)
                        || (isset($filters['payment_method']) && $issue->payment_method !== $filters['payment_method'])) {
                        continue;
                    }
                    $issues[] = ['remittance_number' => $row->number, 'discrepancy_id' => $issue->id,
                        'payment_method' => $issue->payment_method, 'type' => $issue->type->value,
                        'variance' => $issue->variance, 'description' => $issue->description,
                        'remittance_status' => $status, 'status' => $this->discrepancyStatus($issue, $cutoff),
                        'identified_at' => $issue->identified_at->toISOString(),
                        'resolved_at' => $issue->resolved_at !== null && $issue->resolved_at->lessThanOrEqualTo($cutoff)
                            ? $issue->resolved_at->toISOString() : null];
                }
            }
            $collectionFilters = array_diff_key($filters, ['status' => true]);
            $data = $this->collectionData($start, $end, $cutoff, $collectionFilters);
            $gross = $reconciled = $pending = '0.00';
            $paymentRows = [];
            foreach ($data['valid_payments'] as $receipt) {
                $status = $states[$receipt['payment_id']] ?? 'NOT_SUBMITTED';
                if (isset($filters['status']) && $filters['status'] !== $status) {
                    continue;
                }
                $gross = bcadd($gross, $receipt['amount'], 2);
                if ($status === RemittanceStatus::RECONCILED->value) {
                    $reconciled = bcadd($reconciled, $receipt['amount'], 2);
                } else {
                    $pending = bcadd($pending, $receipt['amount'], 2);
                }
                $paymentRows[] = [...$receipt, 'reconciliation_status' => $status];
            }

            return ['from' => $from, 'through' => $through, 'cutoff' => $cutoff->toISOString(), 'filters' => $filters,
                'totals' => ['gross_collections' => $gross, 'reconciled_collections' => $reconciled, 'pending_reconciliation' => $pending],
                'rows' => $rows, 'discrepancies' => $issues, 'payment_rows' => $paymentRows];
        });
    }

    /** Audit-friendly correction activity by execution/disbursement date, independently of billing cohort. */
    public function getFinancialActivity(User $actor, string $from, string $through, array $filters = [], ?string $asOfDate = null): array
    {
        return $this->read(function () use ($actor, $from, $through, $filters, $asOfDate) {
            $this->guard->actor($actor, 'admin', 'treasurer');
            $cutoff = $this->cutoff($asOfDate);
            [$start, $end] = $this->period($from, $through, $cutoff);
            $filters = $this->filters($filters, ['classification_id', 'meter_number', 'owner'], []);
            $data = $this->collectionData($start, $end, $cutoff, $filters);
            $rows = array_values(array_filter($data['activity'], fn ($r) => in_array($r['event_type'], ['REFUND', 'REVERSAL'], true)));
            foreach (BillingAdjustment::query()->where('executed_at', '>=', $start)->where('executed_at', '<', $end)
                ->where('executed_at', '<=', $this->sqlInstant($cutoff))->with('bill')->orderBy('id')->get() as $adjust) {
                if (! $this->matchesBill($adjust->bill, $filters)) {
                    continue;
                }
                $rows[] = ['event_type' => $adjust->type.'_ADJUSTMENT', 'number' => $adjust->number,
                    'report_date' => $adjust->executed_at->setTimezone('Asia/Manila')->toDateString(),
                    'amount' => $adjust->amount, 'bill_number' => $adjust->bill->number, 'correction_request_id' => $adjust->correction_request_id];
            }
            foreach (Bill::query()->where('issue_status', Bill::STATUS_CANCELLED)->where('cancelled_at', '>=', $start)
                ->where('cancelled_at', '<', $end)->where('cancelled_at', '<=', $this->sqlInstant($cutoff))->get() as $bill) {
                if ($this->matchesBill($bill, $filters)) {
                    $rows[] = ['event_type' => 'BILL_CANCELLATION', 'number' => $bill->number,
                        'report_date' => $bill->cancelled_at->setTimezone('Asia/Manila')->toDateString(),
                        'amount' => $bill->total_amount, 'bill_number' => $bill->number];
                }
            }
            $this->sortActivity($rows);

            return ['from' => $from, 'through' => $through, 'cutoff' => $cutoff->toISOString(), 'filters' => $filters, 'rows' => $rows];
        });
    }

    /** Export only server-generated and role-filtered rows, never a client-supplied table. */
    public function export(User $actor, string $report, array $parameters): string
    {
        $allowed = ['from', 'through', 'filters', 'as_of_date'];
        if (array_diff(array_keys($parameters), $allowed) !== [] || ! is_array($parameters['filters'] ?? [])) {
            $this->guard->reject('report', 'Unsupported export parameters.');
        }
        $filters = $parameters['filters'] ?? [];
        $asOf = $parameters['as_of_date'] ?? null;
        if ($asOf !== null && ! is_string($asOf)) {
            $this->guard->reject('report', 'Invalid cutoff date.');
        }
        if ($report === 'aging') {
            $result = $this->getOutstandingSummary($actor, $asOf, $filters);
            $columns = ['bill_number' => 'Bill number', 'meter_number' => 'Meter number', 'owner' => 'Owner',
                'due_date' => 'Original due date', 'days_overdue' => 'Days overdue', 'aging_bucket' => 'Aging bucket',
                'outstanding_balance' => 'Outstanding balance'];
            return $this->csv->generate($columns, $result['rows']);
        }
        $from = $parameters['from'] ?? null;
        $through = $parameters['through'] ?? null;
        if (! is_string($from) || ! is_string($through)) {
            $this->guard->reject('report', 'A from and through date are required.');
        }
        if ($report === 'collections') {
            $result = $this->getCollectionSummary($actor, $from, $through, $filters, $asOf);
            return $this->csv->generate(['report_date' => 'Date', 'event_type' => 'Event', 'number' => 'Number',
                'collector_id' => 'Collector ID', 'payment_method' => 'Original payment method', 'amount' => 'Amount',
                'status' => 'Status'], $result['activity']);
        }
        if ($report === 'billing') {
            $result = $this->getFinancialSummary($actor, $from, $through, $filters, $asOf);
            return $this->csv->generate(['bill_number' => 'Bill number', 'meter_number' => 'Meter number', 'owner' => 'Owner',
                'original_amount' => 'Original', 'debit_adjustments' => 'Debits', 'credit_adjustments' => 'Credits',
                'adjusted_payable' => 'Net billed', 'effective_settlement' => 'Settlement', 'outstanding_balance' => 'Outstanding'], $result['rows']);
        }
        if ($report === 'reconciliation') {
            $result = $this->getReconciliationSummary($actor, $from, $through, $filters, $asOf);
            if (($filters['status'] ?? null) === 'NOT_SUBMITTED') {
                return $this->csv->generate(['report_date' => 'Collection date', 'payment_number' => 'Payment number',
                    'collector_id' => 'Collector ID', 'payment_method' => 'Payment method', 'amount' => 'Amount',
                    'reconciliation_status' => 'Status'], $result['payment_rows']);
            }
            return $this->csv->generate(['report_date' => 'Collection date', 'remittance_number' => 'Remittance number',
                'collector_id' => 'Collector ID', 'payment_method' => 'Payment method', 'expected_amount' => 'Expected',
                'declared_amount' => 'Declared', 'verified_amount' => 'Verified', 'variance' => 'Variance', 'status' => 'Status'], $result['rows']);
        }
        if ($report === 'financial_activity') {
            $result = $this->getFinancialActivity($actor, $from, $through, $filters, $asOf);
            return $this->csv->generate(['report_date' => 'Date', 'event_type' => 'Event', 'number' => 'Number', 'amount' => 'Amount'], $result['rows']);
        }
        $this->guard->reject('report', 'Unsupported report export.');
    }

    private function read(callable $callback): mixed
    {
        // PostgreSQL production reads share one consistent snapshot across models.
        // An existing transaction (e.g. RefreshDatabase) already owns isolation.
        $outermost = DB::transactionLevel() === 0;
        return DB::transaction(function () use ($callback, $outermost) {
            if ($outermost && DB::getDriverName() === 'pgsql') {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            }
            return $callback();
        });
    }

    private function validDate(string $date): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            $this->guard->reject('date', 'Use a valid YYYY-MM-DD calendar date.');
        }
        return $date;
    }

    private function cutoff(?string $date): CarbonImmutable
    {
        $now = CarbonImmutable::now('UTC');
        if ($date === null) {
            return $now;
        }
        $this->validDate($date);
        if ($date > $now->setTimezone('Asia/Manila')->toDateString()) {
            $this->guard->reject('date', 'A reporting cutoff cannot be in the future.');
        }
        $end = ManilaDay::nextStartUtc($date)->subMicrosecond();
        return $end->greaterThan($now) ? $now : $end;
    }

    private function period(string $from, string $through, CarbonImmutable $cutoff): array
    {
        $this->validDate($from);
        $this->validDate($through);
        if ($from > $through || $through > $cutoff->setTimezone('Asia/Manila')->toDateString()) {
            $this->guard->reject('date', 'Report dates must be ordered and end on or before the cutoff.');
        }
        return [ManilaDay::startUtc($from), ManilaDay::nextStartUtc($through)];
    }

    private function filters(array $filters, array $allowed, array $statuses): array
    {
        if (array_diff(array_keys($filters), $allowed) !== []) {
            $this->guard->reject('filters', 'Unsupported filter for the selected report.');
        }
        foreach ($filters as $key => &$value) {
            if (in_array($key, ['classification_id', 'collector_id'], true)) {
                if ((! is_int($value) && ! is_string($value)) || ! preg_match('/^[1-9]\d{0,17}$/D', (string) $value)) {
                    $this->guard->reject('filters', 'Invalid record identifier.');
                }
                $value = (int) $value;
            } elseif (! is_string($value) || trim($value) === '' || mb_strlen($value) > 150) {
                $this->guard->reject('filters', 'Invalid report filter.');
            } else {
                $value = trim($value);
                if (($key === 'status' && ! in_array($value, $statuses, true))
                    || ($key === 'payment_method' && ! in_array($value, self::CHANNELS, true))) {
                    $this->guard->reject('filters', 'Unsupported report status or payment method.');
                }
            }
        }
        unset($value);
        return $filters;
    }

    private function ownCollections(User $actor, array $filters): array
    {
        if ($actor->isCollector()) {
            if (isset($filters['collector_id']) && (int) $filters['collector_id'] !== (int) $actor->id) {
                throw new \Illuminate\Auth\Access\AuthorizationException('Collectors may view only their own collection records.');
            }
            $filters['collector_id'] = $actor->id;
        }
        return $filters;
    }

    private function billQuery(array $filters): Builder
    {
        $query = Bill::query()->whereIn('issue_status', [Bill::STATUS_ISSUED, Bill::STATUS_CANCELLED]);
        foreach (['classification_id', 'meter_number'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        return $query;
    }

    private function matchesBill(Bill $bill, array $filters): bool
    {
        return (! isset($filters['classification_id']) || (int) $filters['classification_id'] === (int) $bill->classification_id)
            && (! isset($filters['meter_number']) || $filters['meter_number'] === $bill->meter_number)
            && (! isset($filters['owner']) || $filters['owner'] === ($bill->owner_snapshot['full_name'] ?? null));
    }

    private function billRows(Builder $query, array $filters, CarbonImmutable $cutoff, bool $current): array
    {
        $rows = [];
        foreach ($query->where('issued_at', '<=', $this->sqlInstant($cutoff))->orderBy('billing_period')->orderBy('id')->get() as $bill) {
            if (! $this->matchesBill($bill, $filters)) {
                continue;
            }
            $balance = $this->balances->calculate($bill, $current ? null : $cutoff);
            if (! $balance['effective'] || (isset($filters['status']) && $filters['status'] !== $balance['settlement_status'])) {
                continue;
            }
            $rows[] = $balance + ['owner' => $bill->owner_snapshot['full_name'] ?? '',
                'classification_id' => $bill->classification_id, 'classification_code' => $bill->classification_snapshot['code'] ?? '',
                'capped_settlement' => bccomp($balance['adjusted_payable'], $balance['effective_settlement'], 2) < 0
                    ? $balance['adjusted_payable'] : $balance['effective_settlement']];
        }
        return $rows;
    }

    private function sqlInstant(CarbonImmutable $instant): string
    {
        return $instant->utc()->format('Y-m-d H:i:s.u');
    }

    private function inPeriod(CarbonImmutable $time, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $cutoff): bool
    {
        return $time->greaterThanOrEqualTo($start) && $time->lessThan($end) && $time->lessThanOrEqualTo($cutoff);
    }

    private function collectionData(CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $cutoff, array $filters): array
    {
        $query = Payment::query()->where('received_at', '<=', $this->sqlInstant($cutoff))
            ->where(function (Builder $q) use ($start, $end, $cutoff) {
                $q->where(fn (Builder $r) => $r->where('received_at', '>=', $start)->where('received_at', '<', $end))
                    ->orWhereHas('reversal', fn (Builder $r) => $r->where('executed_at', '>=', $start)->where('executed_at', '<', $end)->where('executed_at', '<=', $this->sqlInstant($cutoff)))
                    ->orWhereHas('refunds', fn (Builder $r) => $r->where('status', Refund::STATUS_COMPLETED)
                        ->where('processed_at', '>=', $start)->where('processed_at', '<', $end)->where('processed_at', '<=', $this->sqlInstant($cutoff)));
            })->with(['allocations.bill', 'reversal', 'refunds.allocations.paymentAllocation.bill']);
        foreach (['collector_id' => 'received_by', 'payment_method' => 'method'] as $field => $column) {
            if (isset($filters[$field])) {
                $query->where($column, $filters[$field]);
            }
        }
        $valid = $refunds = $activity = [];
        $posted = $reversed = '0.00';
        $checkedBills = [];
        foreach ($query->orderBy('received_at')->orderBy('id')->get() as $payment) {
            $status = $payment->reversal !== null && $payment->reversal->executed_at->lessThanOrEqualTo($cutoff)
                ? Payment::STATUS_REVERSED : Payment::STATUS_RECORDED;
            if (isset($filters['status']) && $filters['status'] !== $status) {
                continue;
            }
            if ($payment->allocations->isEmpty()) {
                $this->guard->reject('report', 'A recorded payment has no allocations.');
            }
            $validAllocationIds = [];
            $allocated = $selected = '0.00';
            foreach ($payment->allocations as $allocation) {
                $bill = $allocation->bill;
                if ($bill === null) {
                    $this->guard->reject('report', 'A payment allocation has no bill.');
                }
                if (! isset($checkedBills[$bill->id])) {
                    // Authoritative ledger validation, including full payment/reversal/refund consistency.
                    $this->balances->calculate($bill, $cutoff);
                    $checkedBills[$bill->id] = true;
                }
                $allocated = bcadd($allocated, $allocation->amount, 2);
                if ($this->matchesBill($bill, $filters)) {
                    $selected = bcadd($selected, $allocation->amount, 2);
                    $validAllocationIds[$allocation->id] = true;
                }
            }
            if ($allocated !== $payment->amount) {
                $this->guard->reject('report', 'Payment allocations do not equal the posted amount.');
            }
            if ($selected === '0.00') {
                continue;
            }
            $base = ['payment_id' => $payment->id, 'collector_id' => $payment->received_by, 'payment_method' => $payment->method,
                'payment_number' => $payment->number, 'status' => $status];
            if ($this->inPeriod($payment->received_at, $start, $end, $cutoff)) {
                $receipt = $base + ['number' => $payment->number, 'report_date' => $payment->received_at->setTimezone('Asia/Manila')->toDateString(),
                    'amount' => $selected, 'event_type' => $status === Payment::STATUS_RECORDED ? 'COLLECTION' : 'REVERSED_COLLECTION'];
                $posted = bcadd($posted, $selected, 2);
                $activity[] = $receipt;
                if ($status === Payment::STATUS_RECORDED) {
                    $valid[] = $receipt;
                }
            }
            if ($payment->reversal !== null && $this->inPeriod($payment->reversal->executed_at, $start, $end, $cutoff)) {
                $reversed = bcadd($reversed, $selected, 2);
                $activity[] = $base + ['number' => $payment->reversal->number, 'report_date' => $payment->reversal->executed_at->setTimezone('Asia/Manila')->toDateString(),
                    'amount' => $selected, 'event_type' => 'REVERSAL', 'correction_request_id' => $payment->reversal->correction_request_id];
            }
            foreach ($payment->refunds as $refund) {
                if ($refund->status !== Refund::STATUS_COMPLETED || $refund->processed_at === null
                    || ! $this->inPeriod($refund->processed_at, $start, $end, $cutoff)) {
                    continue;
                }
                $amount = '0.00';
                foreach ($refund->allocations as $allocation) {
                    if (isset($validAllocationIds[$allocation->payment_allocation_id])) {
                        $amount = bcadd($amount, $allocation->amount, 2);
                    }
                }
                if ($amount === '0.00') {
                    continue;
                }
                $event = array_replace($base, ['number' => $refund->number, 'report_date' => $refund->processed_at->setTimezone('Asia/Manila')->toDateString(),
                    'amount' => $amount, 'event_type' => 'REFUND', 'status' => Refund::STATUS_COMPLETED,
                    'refund_method' => $refund->method, 'correction_request_id' => $refund->correction_request_id]);
                $refunds[] = $activity[] = $event;
            }
        }
        $this->sortActivity($activity);
        $summary = $this->collections->summarize($valid, $refunds);
        $summary['totals']['posted_receipts'] = $posted;
        $summary['totals']['reversals_executed'] = $reversed;
        // Event activity (distinct from valid collections evaluated at cutoff).
        $summary['totals']['net_period_activity'] = bcsub(bcsub($posted, $reversed, 2), $summary['totals']['refunds'], 2);
        return $summary + ['activity' => $activity, 'valid_payments' => $valid, 'completed_refunds' => $refunds];
    }

    private function sortActivity(array &$rows): void
    {
        usort($rows, fn ($a, $b) => [$a['report_date'], $a['number'], $a['event_type']] <=> [$b['report_date'], $b['number'], $b['event_type']]);
    }

    private function remittanceStatus(Remittance $row, CarbonImmutable $cutoff): string
    {
        if ($row->voided_at !== null && $row->voided_at->lessThanOrEqualTo($cutoff)) {
            return RemittanceStatus::VOIDED->value;
        }
        if ($row->verified_at !== null && $row->verified_at->lessThanOrEqualTo($cutoff)) {
            foreach ($row->discrepancies as $issue) {
                if ($issue->identified_at->lessThanOrEqualTo($cutoff)
                    && ($issue->resolved_at === null || $issue->resolved_at->greaterThan($cutoff))) {
                    return RemittanceStatus::DISCREPANCY->value;
                }
            }
            return RemittanceStatus::RECONCILED->value;
        }
        return ActivityLog::query()->where('entity_type', 'remittances')->where('entity_key', (string) $row->id)
            ->where('action', 'REMITTANCE_REVIEW_STARTED')->where('created_at', '<=', $this->sqlInstant($cutoff))->exists()
            ? RemittanceStatus::UNDER_REVIEW->value : RemittanceStatus::SUBMITTED->value;
    }

    private function discrepancyStatus($issue, CarbonImmutable $cutoff): string
    {
        if ($issue->resolved_at !== null && $issue->resolved_at->lessThanOrEqualTo($cutoff)) {
            return DiscrepancyStatus::RESOLVED->value;
        }
        return ActivityLog::query()->where('entity_type', 'reconciliation_discrepancies')->where('entity_key', (string) $issue->id)
            ->where('action', 'DISCREPANCY_REVIEWED')->where('created_at', '<=', $this->sqlInstant($cutoff))->exists()
            ? DiscrepancyStatus::UNDER_REVIEW->value : DiscrepancyStatus::OPEN->value;
    }
}
