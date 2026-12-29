<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillingAdjustment;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\CorrectionRequest;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Models\WaterRate;
use App\Services\Billing\BillBalanceService;
use App\Services\Billing\PaymentService;
use App\Services\Billing\FinancialCorrectionService;
use App\Services\Billing\RefundWorkflowService;
use App\Services\CorrectionService;
use App\Services\Reports\ReportService;
use App\Services\Reconciliation\RemittanceService;
use App\Services\Reconciliation\ReconciliationService;
use App\Services\Reconciliation\RemittanceCorrectionService;
use App\Models\Remittance;
use Illuminate\Auth\Access\AuthorizationException;
use App\Services\ClassificationHistoryService;
use Carbon\CarbonImmutable;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinancialReportIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $collector;
    private User $treasurer;
    private ServiceConnection $connection;
    private Concessionaire $meter;
    private ConcessionaireClassification $classification;
    private WaterRate $tariff;
    private CarbonImmutable $time;

    protected function setUp(): void
    {
        parent::setUp();
        $this->time = CarbonImmutable::parse('2026-06-20 03:00:00', 'UTC');
        $this->travelTo($this->time);
        $this->seed(SystemSettingSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->collector = User::factory()->collector()->create();
        $this->treasurer = User::factory()->treasurer()->create();
        $this->classification = ConcessionaireClassification::create([
            'code' => 'RES', 'name' => 'Residential', 'status' => 'ACTIVE',
            'created_by' => $this->admin->id,
        ]);
        $this->tariff = WaterRate::create([
            'classification_id' => $this->classification->id, 'name' => 'Sample Rate',
            'version' => 1, 'effective_from' => '2026-01-01', 'status' => 'ACTIVE',
            'created_by' => $this->admin->id, 'activated_by' => $this->admin->id,
            'activated_at' => $this->time->subMonths(5),
        ]);
        $this->tariff->tiers()->create([
            'tier_order' => 1, 'lower_bound' => '0.000', 'upper_bound' => null, 'rate_per_m3' => '15.0000',
        ]);
        $this->connection = ServiceConnection::create([
            'connection_number' => 'SC-001', 'service_address' => 'Sample Street',
            'barangay' => 'Sample', 'connection_date' => '2026-01-01',
            'status' => 'ACTIVE', 'registered_by' => $this->admin->id, 'current_ownership_version' => 1,
        ]);
        $this->meter = Concessionaire::create([
            'meter_number' => '00010001', 'service_connection_id' => $this->connection->id,
            'classification_id' => $this->classification->id, 'first_name' => 'Sample',
            'last_name' => 'Customer', 'installation_date' => '2026-01-01',
            'initial_reading' => '0.000', 'status' => 'ACTIVE', 'registered_by' => $this->admin->id,
        ]);
        app(ClassificationHistoryService::class)->recordInitialAssignment($this->meter, $this->admin);
    }

    private function bill(int $sequence = 1, string $period = '2026-06-01', array $overrides = []): Bill
    {
        return Bill::create([
            'number' => sprintf('AQ-BIL-202606-%05d', $sequence),
            'service_connection_id' => $this->connection->id, 'meter_number' => $this->meter->meter_number,
            'classification_id' => $this->classification->id, 'water_rate_id' => $this->tariff->id,
            'ownership_version' => 1, 'billing_period' => $period, 'bill_type' => 'REGULAR',
            'owner_snapshot' => ['full_name' => 'Sample Customer'],
            'address_snapshot' => ['service_address' => 'Sample Street'],
            'classification_snapshot' => ['code' => 'RES'], 'tariff_snapshot' => ['version' => 1],
            'reading_breakdown' => [], 'presentation_snapshot' => ['total_amount' => '150.00'],
            'consumption' => '10.000', 'unrounded_amount' => '150.0000000',
            'rounding_adjustment' => '0.0000000', 'total_amount' => '150.00',
            'issue_status' => Bill::STATUS_ISSUED, 'issued_at' => $this->time->subDays(10),
            'due_date' => '2026-06-25', 'generated_by' => $this->treasurer->id,
            'issued_by' => $this->treasurer->id,
            ...$overrides,
        ]);
    }

    private function cash(string $amount = '50.00', string $tender = '100.00'): array
    {
        return ['method' => Payment::METHOD_CASH, 'amount' => $amount, 'cash_tender' => $tender];
    }

    private function pay(string $amount = '150.00'): Payment
    {
        $data = $this->cash($amount, $amount);
        $service = app(PaymentService::class);
        $preview = $service->preview($this->collector, $this->connection->id, 1, $data);

        return $service->record($this->collector, $this->connection->id, 1, $data, $preview['fingerprint']);
    }

    private function corrections(): FinancialCorrectionService
    {
        return app(FinancialCorrectionService::class);
    }

    private function refunds(): RefundWorkflowService
    {
        return app(RefundWorkflowService::class);
    }

    private function approveExecute(CorrectionRequest $request): CorrectionRequest
    {
        app(CorrectionService::class)->approve($this->admin, $request->id, 'Approved evidence.');

        return app(CorrectionService::class)->execute($this->admin, $request->id);
    }

    private function credit(Bill $bill, string $payable = '100.00'): BillingAdjustment
    {
        $request = $this->corrections()->requestAdjustment($this->treasurer, $bill->id, $payable, 'Correct overcharge.');
        $this->approveExecute($request);

        return $bill->adjustments()->latest('id')->firstOrFail();
    }

    private function balance(Bill $bill, ?CarbonImmutable $cutoff = null): array
    {
        return app(BillBalanceService::class)->calculate($bill, $cutoff);
    }

    private function rejected(callable $callback, string $field): void
    {
        try {
            $callback();
            $this->fail('Expected validation rejection for '.$field);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function reports(): ReportService
    {
        return app(ReportService::class);
    }

    private function payment(User $actor, string $amount, string $method = Payment::METHOD_CASH): Payment
    {
        $data = $method === Payment::METHOD_CASH ? $this->cash($amount, $amount) : [
            'method' => $method, 'amount' => $amount, 'payment_provider' => 'Demo Provider', 'external_reference' => 'REPORT-001',
        ];
        $service = app(PaymentService::class);
        $preview = $service->preview($actor, $this->connection->id, 1, $data);
        return $service->record($actor, $this->connection->id, 1, $data, $preview['fingerprint']);
    }

    private function remittance(Payment $payment, string $declared = '50.00'): Remittance
    {
        $service = app(RemittanceService::class);
        $data = ['declared_cash' => $declared, 'declared_ewallet' => '0.00', 'declared_bank_transfer' => '0.00'];
        $plan = $service->preview($this->collector, '2026-06-20', [$payment->id], $data);
        return $service->submit($this->collector, '2026-06-20', [$payment->id], $data, $plan['fingerprint']);
    }

    private function verify(Remittance $row, string $cash = '50.00'): Remittance
    {
        return app(ReconciliationService::class)->verify($this->treasurer, $row->id, $cash, []);
    }

    public function test_collection_summary_counts_multi_bill_payment_once(): void
    {
        $this->bill(1, '2026-05-01');
        $this->bill(2);
        $payment = $this->pay('180.00');
        $result = $this->reports()->getCollectionSummary($this->admin, '2026-06-01', '2026-06-20');
        $this->assertSame(2, $payment->allocations()->count());
        $this->assertSame('180.00', $result['totals']['gross']);
        $this->assertSame('180.00', $result['daily']['2026-06-20']['net']);
        $this->assertSame('180.00', $result['monthly']['2026-06']['net']);
        $this->assertSame('180.00', $result['annual']['2026']['net']);
        $this->assertCount(1, $result['valid_payments']);
        $this->assertSame('180.00', $result['gross_by_collector'][$this->collector->id]);
    }

    public function test_collection_filters_split_allocations_by_historical_bill_classification(): void
    {
        $this->bill(1, '2026-05-01');
        $other = ConcessionaireClassification::create(['code' => 'COM', 'name' => 'Commercial',
            'status' => 'ACTIVE', 'created_by' => $this->admin->id]);
        $tariff = WaterRate::create(['classification_id' => $other->id, 'name' => 'Commercial Rate',
            'version' => 1, 'effective_from' => '2026-01-01', 'status' => 'ACTIVE', 'created_by' => $this->admin->id,
            'activated_by' => $this->admin->id, 'activated_at' => $this->time->subMonths(5)]);
        $tariff->tiers()->create(['tier_order' => 1, 'lower_bound' => '0.000', 'upper_bound' => null, 'rate_per_m3' => '15.0000']);
        $this->bill(2, '2026-06-01', ['classification_id' => $other->id, 'water_rate_id' => $tariff->id,
            'classification_snapshot' => ['code' => 'COM']]);
        $this->pay('200.00');
        $res = $this->reports()->getCollectionSummary($this->admin, '2026-06-20', '2026-06-20', ['classification_id' => $this->classification->id]);
        $com = $this->reports()->getCollectionSummary($this->admin, '2026-06-20', '2026-06-20', ['classification_id' => $other->id]);
        $this->assertSame('150.00', $res['totals']['gross']);
        $this->assertSame('50.00', $com['totals']['gross']);
    }

    public function test_collection_channel_and_owner_filters_use_recorded_values(): void
    {
        $this->bill();
        $this->payment($this->collector, '30.00', Payment::METHOD_EWALLET);
        $this->pay('40.00');
        $result = $this->reports()->getCollectionSummary($this->treasurer, '2026-06-20', '2026-06-20',
            ['payment_method' => 'EWALLET', 'owner' => 'Sample Customer', 'meter_number' => '00010001']);
        $this->assertSame('30.00', $result['totals']['gross']);
        $this->assertSame('0.00', $result['gross_by_method']['CASH']);
        $this->assertSame('30.00', $result['gross_by_method']['EWALLET']);
        $none = $this->reports()->getCollectionSummary($this->treasurer, '2026-06-20', '2026-06-20', ['owner' => 'New Owner']);
        $this->assertSame('0.00', $none['totals']['gross']);
    }

    public function test_collection_dates_respect_manila_midnight(): void
    {
        $this->bill();
        $this->travelTo(CarbonImmutable::parse('2026-06-20 15:59:59', 'UTC'));
        $this->pay('30.00');
        $this->travelTo(CarbonImmutable::parse('2026-06-20 16:00:00', 'UTC'));
        $this->pay('40.00');
        $yesterday = $this->reports()->getCollectionSummary($this->admin, '2026-06-20', '2026-06-20', [], '2026-06-20');
        $today = $this->reports()->getCollectionSummary($this->admin, '2026-06-21', '2026-06-21');
        $this->assertSame('30.00', $yesterday['totals']['gross']);
        $this->assertSame('40.00', $today['totals']['gross']);
    }

    public function test_later_reversal_is_excluded_from_current_valid_collections_not_historical_cutoff(): void
    {
        $this->bill();
        $payment = $this->pay('50.00');
        $this->travelTo($this->time->addDay());
        $this->approveExecute($this->corrections()->requestReversal($this->collector, $payment->id, 'Wrong collection.'));
        $history = $this->reports()->getCollectionSummary($this->admin, '2026-06-20', '2026-06-20', [], '2026-06-20');
        $current = $this->reports()->getCollectionSummary($this->admin, '2026-06-20', '2026-06-20');
        $activity = $this->reports()->getCollectionSummary($this->admin, '2026-06-21', '2026-06-21');
        $this->assertSame('50.00', $history['totals']['gross']);
        $this->assertSame('0.00', $current['totals']['gross']);
        $this->assertSame('50.00', $current['totals']['posted_receipts']);
        $this->assertSame('50.00', $activity['totals']['reversals_executed']);
        $this->assertSame('-50.00', $activity['totals']['net_period_activity']);
        $this->assertSame('0.00', $activity['totals']['refunds']);
    }

    public function test_same_period_reversal_is_not_subtracted_twice_from_valid_gross(): void
    {
        $this->bill();
        $payment = $this->pay('50.00');
        $this->travelTo($this->time->addMinute());
        $this->approveExecute($this->corrections()->requestReversal($this->collector, $payment->id, 'Wrong collection.'));
        $result = $this->reports()->getCollectionSummary($this->admin, '2026-06-20', '2026-06-20');
        $this->assertSame('0.00', $result['totals']['gross']);
        $this->assertSame('0.00', $result['totals']['net']);
        $this->assertSame('50.00', $result['totals']['posted_receipts']);
        $this->assertSame('50.00', $result['totals']['reversals_executed']);
        $this->assertSame('0.00', $result['totals']['net_period_activity']);
    }

    public function test_refund_is_counted_only_on_disbursement_date_and_attributed_to_original_collector(): void
    {
        $bill = $this->bill();
        $payment = $this->pay();
        $credit = $this->credit($bill);
        $refund = $this->refunds()->request($this->collector, $payment->id, $credit->id, '30.00', 'Return excess.');
        $this->refunds()->approve($this->admin, $refund->id);
        $pending = $this->reports()->getCollectionSummary($this->admin, '2026-06-20', '2026-06-20');
        $this->assertSame('0.00', $pending['totals']['refunds']);
        $this->travelTo($this->time->addDay());
        $this->refunds()->disburse($this->treasurer, $refund->id, Payment::METHOD_CASH);
        $yesterday = $this->reports()->getCollectionSummary($this->collector, '2026-06-20', '2026-06-20');
        $today = $this->reports()->getCollectionSummary($this->collector, '2026-06-21', '2026-06-21');
        $total = $this->reports()->getCollectionSummary($this->admin, '2026-06-20', '2026-06-21');
        $this->assertSame('150.00', $yesterday['totals']['net']);
        $this->assertSame('30.00', $today['totals']['refunds']);
        $this->assertSame('-30.00', $today['totals']['net']);
        $this->assertSame('120.00', $total['totals']['net']);
        $this->assertCount(1, $today['completed_refunds']);
        $this->assertSame($this->collector->id, $today['completed_refunds'][0]['collector_id']);
    }

    public function test_refund_filter_uses_original_payment_channel_not_disbursement_method(): void
    {
        $bill = $this->bill();
        $payment = $this->payment($this->collector, '150.00', Payment::METHOD_EWALLET);
        $credit = $this->credit($bill);
        $refund = $this->refunds()->request($this->collector, $payment->id, $credit->id, '20.00', 'Return excess.');
        $this->refunds()->approve($this->admin, $refund->id);
        $this->refunds()->disburse($this->treasurer, $refund->id, Payment::METHOD_CASH);
        $wallet = $this->reports()->getCollectionSummary($this->admin, '2026-06-20', '2026-06-20', ['payment_method' => 'EWALLET']);
        $cash = $this->reports()->getCollectionSummary($this->admin, '2026-06-20', '2026-06-20', ['payment_method' => 'CASH']);
        $this->assertSame('20.00', $wallet['totals']['refunds']);
        $this->assertSame('CASH', $wallet['completed_refunds'][0]['refund_method']);
        $this->assertSame('0.00', $cash['totals']['refunds']);
    }

    public function test_collector_scope_is_enforced_for_data_and_export(): void
    {
        $this->bill();
        $other = User::factory()->collector()->create();
        $this->pay('40.00');
        $this->payment($other, '50.00');
        $own = $this->reports()->getCollectionSummary($this->collector, '2026-06-20', '2026-06-20');
        $all = $this->reports()->getCollectionSummary($this->treasurer, '2026-06-20', '2026-06-20');
        $this->assertSame('40.00', $own['totals']['gross']);
        $this->assertSame('90.00', $all['totals']['gross']);
        $this->expectException(AuthorizationException::class);
        $this->reports()->export($this->collector, 'collections', ['from' => '2026-06-20', 'through' => '2026-06-20',
            'filters' => ['collector_id' => $other->id]]);
    }

    public function test_collector_cannot_access_organization_wide_bill_or_aging_summary(): void
    {
        foreach ([
            fn () => $this->reports()->getFinancialSummary($this->collector, '2026-06-01', '2026-06-20'),
            fn () => $this->reports()->getOutstandingSummary($this->collector),
            fn () => $this->reports()->getFinancialActivity($this->collector, '2026-06-01', '2026-06-20'),
        ] as $action) {
            try {
                $action();
                $this->fail('Expected authorization rejection.');
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_meter_reader_cannot_access_financial_reports(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->reports()->getCollectionSummary(User::factory()->meterReader()->create(), '2026-06-20', '2026-06-20');
    }

    public function test_billing_summary_preserves_original_payable_and_caps_efficiency_per_bill(): void
    {
        $bill = $this->bill(1);
        $this->bill(2);
        $payment = $this->pay();
        $credit = $this->credit($bill);
        $this->refunds()->request($this->collector, $payment->id, $credit->id, '30.00', 'Reserve part of excess.');
        $result = $this->reports()->getFinancialSummary($this->admin, '2026-06-01', '2026-06-20');
        $this->assertSame('300.00', $result['totals']['original_amount']);
        $this->assertSame('50.00', $result['totals']['credit_adjustments']);
        $this->assertSame('250.00', $result['totals']['adjusted_payable']);
        $this->assertSame('150.00', $result['totals']['effective_settlement']);
        $this->assertSame('100.00', $result['totals']['capped_settlement']);
        $this->assertSame('40.00', $result['collection_efficiency']);
        $this->assertSame('150.00', $result['totals']['outstanding_balance']);
        $this->assertSame('50.00', $result['totals']['excess_settlement']);
        $this->assertSame('30.00', $result['totals']['reserved_refunds']);
        $this->assertSame('20.00', $result['totals']['refundable_excess']);
    }

    public function test_billing_cohort_uses_billing_period_not_payment_date(): void
    {
        $this->bill(1, '2026-05-01');
        $this->bill(2);
        $this->pay('180.00');
        $may = $this->reports()->getFinancialSummary($this->treasurer, '2026-05-01', '2026-05-31');
        $june = $this->reports()->getFinancialSummary($this->treasurer, '2026-06-01', '2026-06-20');
        $this->assertSame('150.00', $may['totals']['effective_settlement']);
        $this->assertSame('100.00', $may['collection_efficiency']);
        $this->assertSame('30.00', $june['totals']['effective_settlement']);
        $this->assertSame('20.00', $june['collection_efficiency']);
    }

    public function test_historical_billing_cutoff_excludes_later_credit_and_does_not_invent_reservations(): void
    {
        $bill = $this->bill();
        $this->pay('50.00');
        $this->travelTo($this->time->addDay());
        $this->credit($bill);
        $history = $this->reports()->getFinancialSummary($this->admin, '2026-06-01', '2026-06-20', [], '2026-06-20');
        $current = $this->reports()->getFinancialSummary($this->admin, '2026-06-01', '2026-06-21');
        $this->assertSame('150.00', $history['totals']['adjusted_payable']);
        $this->assertSame('0.00', $history['totals']['credit_adjustments']);
        $this->assertNull($history['totals']['reserved_refunds']);
        $this->assertNull($history['totals']['refundable_excess']);
        $this->assertSame('100.00', $current['totals']['adjusted_payable']);
        $this->assertSame('50.00', $current['totals']['outstanding_balance']);
    }

    public function test_empty_billing_cohort_has_zero_totals_and_na_efficiency(): void
    {
        $result = $this->reports()->getFinancialSummary($this->admin, '2026-06-01', '2026-06-20');
        $this->assertSame(0, $result['bill_count']);
        $this->assertSame('0.00', $result['totals']['adjusted_payable']);
        $this->assertNull($result['collection_efficiency']);
    }

    public function test_draft_and_cancelled_bills_are_not_currently_collectible(): void
    {
        $bill = $this->bill();
        $this->bill(2, '2026-05-01', ['issue_status' => Bill::STATUS_DRAFT, 'issued_at' => null, 'issued_by' => null, 'due_date' => null]);
        $this->travelTo($this->time->addDay());
        $this->approveExecute($this->corrections()->requestCancellation($this->treasurer, $bill->id, 'Invalid bill.'));
        $current = $this->reports()->getOutstandingSummary($this->treasurer);
        $history = $this->reports()->getOutstandingSummary($this->treasurer, '2026-06-20');
        $this->assertSame(0, $current['bill_count']);
        $this->assertSame('150.00', $history['total_outstanding']);
    }

    public function test_aging_uses_original_due_date_at_bucket_boundaries(): void
    {
        $date = $this->time->setTimezone('Asia/Manila')->startOfDay();
        foreach ([0, 30, 60, 90, 91] as $index => $days) {
            $due = $date->subDays($days);
            $this->bill($index + 1, $due->startOfMonth()->toDateString(), [
                'due_date' => $due->toDateString(), 'issued_at' => $due->subDay()->utc(),
            ]);
        }
        $result = $this->reports()->getOutstandingSummary($this->admin);
        foreach (['Current', '1-30', '31-60', '61-90', '>90'] as $bucket) {
            $this->assertSame(1, $result['buckets'][$bucket]['count']);
            $this->assertSame('150.00', $result['buckets'][$bucket]['amount']);
        }
        $this->assertSame('750.00', $result['total_outstanding']);
        $this->assertSame('600.00', $result['overdue_balance']);
    }

    public function test_aging_omits_paid_and_reports_only_remaining_balance(): void
    {
        $this->bill(1, '2026-05-01', ['due_date' => '2026-06-15']);
        $this->bill(2, '2026-06-01', ['due_date' => '2026-06-18']);
        $this->pay('180.00');
        $result = $this->reports()->getOutstandingSummary($this->admin);
        $this->assertSame(1, $result['bill_count']);
        $this->assertSame('120.00', $result['total_outstanding']);
        $this->assertSame(2, $result['rows'][0]['days_overdue']);
        $this->assertSame('1-30', $result['rows'][0]['aging_bucket']);
    }

    public function test_reconciliation_counts_payments_once_and_tracks_unsubmitted_receipts(): void
    {
        $this->bill();
        $first = $this->pay('50.00');
        $this->pay('40.00');
        $row = $this->remittance($first);
        $this->verify($row);
        $report = $this->reports()->getReconciliationSummary($this->admin, '2026-06-20', '2026-06-20');
        $this->assertSame('90.00', $report['totals']['gross_collections']);
        $this->assertSame('50.00', $report['totals']['reconciled_collections']);
        $this->assertSame('40.00', $report['totals']['pending_reconciliation']);
        $this->assertCount(3, $report['rows']);
        $this->assertCount(2, $report['payment_rows']);
        $pending = $this->reports()->getReconciliationSummary($this->collector, '2026-06-20', '2026-06-20', ['status' => 'NOT_SUBMITTED']);
        $this->assertSame('40.00', $pending['totals']['pending_reconciliation']);
        $this->assertCount(1, $pending['payment_rows']);
    }

    public function test_reconciliation_historical_cutoff_retains_unverified_status(): void
    {
        $this->bill();
        $row = $this->remittance($this->pay('50.00'));
        app(ReconciliationService::class)->beginReview($this->treasurer, $row->id);
        $this->travelTo($this->time->addDay());
        $this->verify($row);
        $past = $this->reports()->getReconciliationSummary($this->admin, '2026-06-20', '2026-06-20', [], '2026-06-20');
        $now = $this->reports()->getReconciliationSummary($this->admin, '2026-06-20', '2026-06-20');
        $this->assertSame('UNDER_REVIEW', $past['rows'][0]['status']);
        $this->assertNull($past['rows'][0]['verified_amount']);
        $this->assertNull($past['rows'][0]['variance']);
        $this->assertSame('50.00', $past['totals']['pending_reconciliation']);
        $this->assertSame('RECONCILED', $now['rows'][0]['status']);
    }

    public function test_reconciliation_discrepancy_resolution_respects_cutoff_and_preserves_variance(): void
    {
        $this->bill();
        $row = $this->verify($this->remittance($this->pay('50.00')), '40.00');
        $issue = $row->discrepancies()->sole();
        $this->travelTo($this->time->addDay());
        app(ReconciliationService::class)->resolve($this->treasurer, $issue->id, 'Documented resolution.', 'Handover R-001');
        $past = $this->reports()->getReconciliationSummary($this->admin, '2026-06-20', '2026-06-20', [], '2026-06-20');
        $now = $this->reports()->getReconciliationSummary($this->admin, '2026-06-20', '2026-06-20');
        $this->assertSame('DISCREPANCY', $past['rows'][0]['status']);
        $this->assertSame('OPEN', $past['discrepancies'][0]['status']);
        $this->assertNull($past['discrepancies'][0]['resolved_at']);
        $this->assertSame('RESOLVED', $now['discrepancies'][0]['status']);
        $this->assertSame('-10.00', $now['rows'][0]['variance']);
        $this->assertSame('50.00', $now['totals']['reconciled_collections']);
    }

    public function test_void_and_reinclusion_do_not_duplicate_reconciliation_metrics(): void
    {
        $this->bill();
        $payment = $this->pay('50.00');
        $first = $this->verify($this->remittance($payment));
        $this->travelTo($this->time->addDay());
        $request = app(RemittanceCorrectionService::class)->requestVoid($this->collector, $first->id, 'Wrong remittance.');
        $this->approveExecute($request);
        $second = $this->remittance($payment);
        $this->verify($second);
        $current = $this->reports()->getReconciliationSummary($this->treasurer, '2026-06-20', '2026-06-20');
        $past = $this->reports()->getReconciliationSummary($this->treasurer, '2026-06-20', '2026-06-20', [], '2026-06-20');
        $this->assertSame('50.00', $current['totals']['reconciled_collections']);
        $this->assertCount(6, $current['rows']);
        $this->assertCount(3, $past['rows']);
        $this->assertSame('50.00', $past['totals']['reconciled_collections']);
    }

    public function test_financial_activity_uses_execution_dates_not_original_billing_month(): void
    {
        $bill = $this->bill(1, '2026-05-01');
        $this->pay('50.00');
        $this->travelTo($this->time->addDay());
        $this->credit($bill, '100.00');
        $result = $this->reports()->getFinancialActivity($this->admin, '2026-06-21', '2026-06-21');
        $this->assertCount(1, $result['rows']);
        $this->assertSame('CREDIT_ADJUSTMENT', $result['rows'][0]['event_type']);
        $this->assertSame('50.00', $result['rows'][0]['amount']);
        $this->assertSame($bill->number, $result['rows'][0]['bill_number']);
    }

    public function test_csv_export_includes_all_filtered_rows_and_guards_formula_injection(): void
    {
        for ($n = 1; $n <= 17; $n++) {
            $this->bill($n, '2026-06-01', ['owner_snapshot' => ['full_name' => '=UNSAFE']]);
        }
        $export = $this->reports()->export($this->admin, 'billing', ['from' => '2026-06-01', 'through' => '2026-06-20']);
        $this->assertSame(18, count(explode("\r\n", trim($export))));
        $this->assertStringContainsString('"00010001"', $export);
        $this->assertStringContainsString('"\'=UNSAFE"', $export);
    }

    public function test_unsubmitted_reconciliation_export_includes_own_payment_records(): void
    {
        $this->bill();
        $own = $this->pay('50.00');
        $other = $this->payment(User::factory()->collector()->create(), '40.00');
        $csv = $this->reports()->export($this->collector, 'reconciliation', [
            'from' => '2026-06-20', 'through' => '2026-06-20', 'filters' => ['status' => 'NOT_SUBMITTED'],
        ]);
        $this->assertStringContainsString($own->number, $csv);
        $this->assertStringNotContainsString($other->number, $csv);
        $this->assertStringContainsString('NOT_SUBMITTED', $csv);
    }

    public function test_invalid_dates_and_unsupported_filters_are_rejected(): void
    {
        $this->rejected(fn () => $this->reports()->getCollectionSummary($this->admin, '2026-02-31', '2026-06-20'), 'date');
        $this->rejected(fn () => $this->reports()->getCollectionSummary($this->admin, '2026-06-20', '2026-06-21'), 'date');
        $this->rejected(fn () => $this->reports()->getOutstandingSummary($this->admin, '2026-06-21'), 'date');
        $this->rejected(fn () => $this->reports()->getFinancialSummary($this->admin, '2026-06-01', '2026-06-20', ['collector_id' => 1]), 'filters');
        $this->rejected(fn () => $this->reports()->getCollectionSummary($this->admin, '2026-06-20', '2026-06-20', ['payment_method' => 'UNKNOWN']), 'filters');
        $this->rejected(fn () => $this->reports()->getReconciliationSummary($this->admin, '2026-06-20', '2026-06-20', ['meter_number' => '00010001']), 'filters');
    }

    public function test_report_workspace_and_download_limit_collections_to_authenticated_collector(): void
    {
        $this->bill();
        $own = $this->pay('40.00');
        $other = User::factory()->collector()->create();
        $otherPayment = $this->payment($other, '50.00');
        $query = ['tab' => 'collections', 'from' => '2026-06-20', 'through' => '2026-06-20', 'group' => 'monthly'];
        foreach (['reports.index', 'reports.print', 'reports.export'] as $route) {
            $this->actingAs($this->collector)->get(route($route, $query))
                ->assertOk()->assertSee($own->number)->assertDontSee($otherPayment->number);
            $this->get(route($route, $query + ['filters' => ['collector_id' => $other->id]]))->assertForbidden();
        }
        $this->get(route('reports.index', $query))->assertSee('₱40.00')->assertSee('Collection Summary by Month');
        $this->get(route('reports.export', $query))->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_all_report_endpoints_reject_organization_wide_reports_for_collectors(): void
    {
        $this->actingAs($this->collector);
        foreach (['reports.index', 'reports.print', 'reports.export'] as $route) {
            foreach (['billing', 'aging', 'financial_activity'] as $tab) {
                $this->get(route($route, ['tab' => $tab]))->assertForbidden();
            }
        }
    }

    public function test_billing_and_aging_web_reports_display_posted_balances(): void
    {
        $bill = $this->bill();
        $this->pay('40.00');
        $this->actingAs($this->treasurer);
        foreach (['billing', 'aging'] as $tab) {
            $this->get(route('reports.index', ['tab' => $tab]))
                ->assertOk()->assertSee($bill->number)->assertSee('110.00');
            $this->get(route('reports.print', ['tab' => $tab]))
                ->assertOk()->assertSee($bill->number)->assertSee('110.00');
            $this->get(route('reports.export', ['tab' => $tab]))
                ->assertOk()->assertSee($bill->number)->assertSee('110.00');
        }
    }

    public function test_report_http_rejects_invalid_dates_and_unsupported_filters(): void
    {
        $this->actingAs($this->admin);
        $this->getJson(route('reports.index', ['tab' => 'collections', 'from' => '2026-06-21', 'through' => '2026-06-20']))
            ->assertUnprocessable();
        $this->getJson(route('reports.export', ['tab' => 'billing', 'filters' => ['payment_method' => 'CASH']]))
            ->assertUnprocessable();
        $this->getJson(route('reports.print', ['tab' => 'aging', 'as_of_date' => '2026-06-21']))
            ->assertUnprocessable();
    }

    public function test_unsubmitted_reconciliation_workspace_and_csv_show_payment_evidence(): void
    {
        $this->bill();
        $own = $this->pay('50.00');
        $query = ['tab' => 'reconciliation', 'filters' => ['status' => 'NOT_SUBMITTED']];
        $this->actingAs($this->collector)->get(route('reports.index', $query))
            ->assertOk()->assertSee($own->number)->assertSee('NOT_SUBMITTED');
        $this->get(route('reports.export', $query))->assertOk()->assertSee($own->number);
    }

    public function test_admin_dashboard_reflects_live_connection_billing_and_collection_totals(): void
    {
        $this->bill();
        $this->pay('40.00');
        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
            ->assertViewHas('statistics', fn ($statistics) => array_column($statistics, 'value') === [3, 1, '₱150.00', '₱40.00']);
    }

    public function test_collector_dashboard_counts_only_own_valid_payments_and_unsubmitted_collections(): void
    {
        $this->bill();
        $this->pay('40.00');
        $this->payment(User::factory()->collector()->create(), '50.00');
        $this->actingAs($this->collector)->get(route('dashboard'))->assertOk()
            ->assertViewHas('statistics', fn ($statistics) => array_column($statistics, 'value') === ['₱40.00', 1, '₱40.00', '₱40.00'])
            ->assertViewHas('operationalChart', fn ($chart) => $chart['values'] === ['40.00','0.00','0.00'])
            ->assertSee('operational-distribution-chart')->assertDontSee('₱90.00');
    }

    public function test_treasurer_dashboard_matches_billing_aging_and_pending_reconciliation(): void
    {
        $this->bill();
        $first = $this->pay('50.00');
        $this->pay('40.00');
        $this->verify($this->remittance($first));
        $this->actingAs($this->treasurer)->get(route('dashboard'))->assertOk()
            ->assertViewHas('statistics', fn ($statistics) => array_column($statistics, 'value') === ['₱150.00','₱60.00','₱40.00',0])
            ->assertViewHas('operationalChart', fn ($chart) => $chart['values'] === ['60.00','0.00','0.00','0.00','0.00']);
    }
}
