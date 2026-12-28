<?php

namespace Tests\Feature;

use App\Enums\CorrectionStatus;
use App\Models\Bill;
use App\Models\BillingAdjustment;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\CorrectionRequest;
use App\Models\Payment;
use App\Models\MeterReading;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Models\WaterRate;
use App\Services\AuditService;
use App\Services\Billing\BillBalanceService;
use App\Services\Billing\BillingService;
use App\Services\Billing\PaymentService;
use App\Services\Billing\FinancialCorrectionService;
use App\Services\Billing\RefundWorkflowService;
use App\Services\CorrectionService;
use Illuminate\Auth\Access\AuthorizationException;
use App\Services\ClassificationHistoryService;
use Carbon\CarbonImmutable;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class FinancialCorrectionWorkflowTest extends TestCase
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

    public function test_adjustment_requires_approval_and_preserves_original_bill(): void
    {
        $bill = $this->bill();
        $this->pay();
        $request = $this->corrections()->requestAdjustment($this->treasurer, $bill->id, '100.00', 'Correct overcharge.');
        $this->assertTrue($request->isPending());
        $this->rejected(fn () => app(CorrectionService::class)->execute($this->admin, $request->id), 'status');
        $this->assertDatabaseCount('billing_adjustments', 0);
        app(CorrectionService::class)->approve($this->admin, $request->id);
        $this->assertDatabaseCount('billing_adjustments', 0);
        $executed = app(CorrectionService::class)->execute($this->admin, $request->id);
        $this->assertTrue($executed->isExecuted());
        $adjustment = $bill->adjustments()->sole();
        $this->assertSame('AQ-ADJ-202606-00001', $adjustment->number);
        $this->assertSame('CREDIT', $adjustment->type);
        $this->assertSame('50.00', $adjustment->amount);
        $this->assertSame('150.00', $bill->fresh()->total_amount);
        $this->assertSame('100.00', $this->balance($bill)['adjusted_payable']);
        $this->assertSame('50.00', $this->balance($bill)['refundable_excess']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'BILLING_ADJUSTMENT_EXECUTED', 'entity_key' => (string) $adjustment->id]);
        $this->rejected(fn () => app(CorrectionService::class)->execute($this->admin, $request->id), 'status');
        $this->assertDatabaseCount('billing_adjustments', 1);
    }

    public function test_debit_adjustment_increases_balance_without_changing_bill_snapshot(): void
    {
        $bill = $this->bill();
        $this->pay('50.00');
        $this->approveExecute($this->corrections()->requestAdjustment($this->treasurer, $bill->id, '175.00', 'Correct undercharge.'));
        $this->assertSame('DEBIT', $bill->adjustments()->sole()->type);
        $this->assertSame('125.00', $this->balance($bill)['outstanding_balance']);
        $this->assertSame(['total_amount' => '150.00'], $bill->fresh()->presentation_snapshot);
    }

    public function test_invalid_or_identical_adjustment_amounts_are_rejected(): void
    {
        $bill = $this->bill();
        foreach (['-1', '150.00', '100.001', '1000000000000.00'] as $amount) {
            $this->rejected(fn () => $this->corrections()->requestAdjustment($this->treasurer, $bill->id, $amount, 'Invalid corrected amount.'), 'amount');
        }
        $this->assertDatabaseCount('correction_requests', 0);
    }

    public function test_stale_approved_correction_is_blocked_and_can_be_resubmitted(): void
    {
        $bill = $this->bill();
        $request = $this->corrections()->requestAdjustment($this->treasurer, $bill->id, '100.00', 'Correct bill.');
        app(CorrectionService::class)->approve($this->admin, $request->id);
        $this->pay('50.00');
        $this->rejected(fn () => app(CorrectionService::class)->execute($this->admin, $request->id), 'correction');
        $this->assertDatabaseCount('billing_adjustments', 0);
        $replacement = $this->corrections()->requestAdjustment($this->treasurer, $bill->id, '100.00', 'Reviewed changed ledger.');
        $this->approveExecute($replacement);
        $this->assertSame('50.00', $this->balance($bill)['outstanding_balance']);
        $this->assertTrue($request->fresh()->isApproved());
    }

    public function test_duplicate_unresolved_correction_is_rejected(): void
    {
        $bill = $this->bill();
        $this->corrections()->requestAdjustment($this->treasurer, $bill->id, '100.00', 'Correct bill.');
        $this->rejected(fn () => $this->corrections()->requestCancellation($this->treasurer, $bill->id, 'Cancel bill.'), 'correction');
    }

    public function test_meter_reader_cannot_request_financial_correction(): void
    {
        $bill = $this->bill();
        $this->expectException(AuthorizationException::class);
        $this->corrections()->requestAdjustment(User::factory()->meterReader()->create(), $bill->id, '100.00', 'Correct bill.');
    }

    public function test_full_reversal_restores_debt_and_voids_receipt_without_refund(): void
    {
        $bill = $this->bill();
        $payment = $this->pay();
        $receipt = $payment->validReceipt;
        $originalSnapshot = $receipt->snapshot;
        $this->travelTo($this->time->addMinutes(5));
        $request = $this->corrections()->requestReversal($this->collector, $payment->id, 'Erroneous payment.');
        $this->approveExecute($request);
        $this->assertSame(Payment::STATUS_REVERSED, $payment->fresh()->status);
        $this->assertSame('150.00', $payment->fresh()->amount);
        $this->assertSame('AQ-REV-202606-00001', $payment->reversal()->sole()->number);
        $this->assertSame('150.00', $payment->reversal()->sole()->amount);
        $this->assertSame(Receipt::STATUS_VOIDED, $receipt->fresh()->status);
        $this->assertSame($originalSnapshot, $receipt->fresh()->snapshot);
        $this->assertSame('150.00', $payment->allocations()->sole()->amount);
        $this->assertSame('150.00', $this->balance($bill)['outstanding_balance']);
        $this->assertSame('0.00', $this->balance($bill, $this->time)['outstanding_balance']);
        $this->assertDatabaseCount('refunds', 0);
        $this->rejected(fn () => $this->corrections()->requestReversal($this->collector, $payment->id, 'Repeat reversal.'), 'payment');
    }

    public function test_full_reversal_restores_multiple_bill_allocations(): void
    {
        $older = $this->bill(1, '2026-05-01');
        $newer = $this->bill(2);
        $payment = $this->pay('180.00');
        $this->approveExecute($this->corrections()->requestReversal($this->collector, $payment->id, 'Wrong collection.'));
        $this->assertSame('150.00', $this->balance($older)['outstanding_balance']);
        $this->assertSame('150.00', $this->balance($newer)['outstanding_balance']);
        $this->assertDatabaseCount('payment_allocations', 2);
    }

    public function test_cancellation_retains_unsettled_bill_snapshot_and_history(): void
    {
        $bill = $this->bill();
        $this->travelTo($this->time->addMinute());
        $this->approveExecute($this->corrections()->requestCancellation($this->treasurer, $bill->id, 'Invalid issued bill.'));
        $this->assertSame(Bill::STATUS_CANCELLED, $bill->fresh()->issue_status);
        $this->assertSame('150.00', $bill->fresh()->total_amount);
        $this->assertFalse($this->balance($bill)['effective']);
        $this->assertTrue($this->balance($bill, $this->time)['effective']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'BILL_CANCELLED', 'entity_key' => (string) $bill->id]);
    }

    public function test_real_bill_cancellation_preserves_reading_and_coverage_history(): void
    {
        $reading = MeterReading::create([
            'meter_number' => $this->meter->meter_number, 'billing_period' => '2026-06-01',
            'reading_type' => 'REGULAR', 'previous_reading' => '0.000', 'current_reading' => '10.000',
            'consumption' => '10.000', 'reading_date' => '2026-06-10',
            'status' => 'SUBMITTED', 'is_abnormal' => false, 'recorded_by' => $this->admin->id,
        ]);
        $service = app(BillingService::class);
        $preview = $service->preview($this->treasurer, '2026-06-01', $this->connection->id);
        $this->assertCount(1, $preview['eligible']);
        $bill = $service->generate($this->treasurer, $reading->id, $preview['eligible'][0]['fingerprint']);
        $links = $bill->readingLinks()->pluck('id')->all();
        $periods = $bill->periods()->pluck('id')->all();
        $this->approveExecute($this->corrections()->requestCancellation($this->treasurer, $bill->id, 'Invalid bill.'));
        $this->assertSame($links, $bill->readingLinks()->pluck('id')->all());
        $this->assertSame($periods, $bill->periods()->pluck('id')->all());
        $newPreview = $service->preview($this->treasurer, '2026-06-01', $this->connection->id);
        $this->assertCount(1, $newPreview['eligible']);
        $replacement = $service->generate($this->treasurer, $reading->id, $newPreview['eligible'][0]['fingerprint']);
        $this->assertSame($bill->id, $replacement->replaces_bill_id);
        $this->assertSame($links, $bill->readingLinks()->pluck('id')->all());
    }

    public function test_paid_bill_cannot_be_cancelled(): void
    {
        $bill = $this->bill();
        $this->pay('1.00');
        $this->rejected(fn () => $this->corrections()->requestCancellation($this->treasurer, $bill->id, 'Invalid bill.'), 'bill');
        $this->assertSame(Bill::STATUS_ISSUED, $bill->fresh()->issue_status);
    }

    public function test_refund_reservation_approval_and_actual_disbursement_are_separate(): void
    {
        $bill = $this->bill();
        $payment = $this->pay();
        $credit = $this->credit($bill);
        $plan = $this->refunds()->calculateEntitlement($payment->id, $credit->id);
        $this->assertSame('50.00', $plan['available_amount']);
        $refund = $this->refunds()->request($this->collector, $payment->id, $credit->id, '30.00', 'Return part of overcharge.');
        $this->assertSame('AQ-REF-202606-00001', $refund->number);
        $this->assertSame(Refund::STATUS_PENDING_APPROVAL, $refund->status);
        $this->assertSame('30.00', $this->balance($bill)['reserved_refunds']);
        $this->assertSame('150.00', $this->balance($bill)['effective_settlement']);
        $this->assertSame('20.00', $this->refunds()->calculateEntitlement($payment->id, $credit->id)['available_amount']);
        $this->rejected(fn () => $this->refunds()->disburse($this->treasurer, $refund->id, Payment::METHOD_CASH), 'status');
        $this->refunds()->approve($this->admin, $refund->id);
        $this->assertSame('150.00', $this->balance($bill)['effective_settlement']);
        $this->travelTo($this->time->addMinute());
        $done = $this->refunds()->disburse($this->treasurer, $refund->id, Payment::METHOD_CASH);
        $this->assertSame(Refund::STATUS_COMPLETED, $done->status);
        $this->assertSame('120.00', $this->balance($bill)['effective_settlement']);
        $this->assertSame('150.00', $this->balance($bill, $this->time)['effective_settlement']);
        $this->assertSame('0.00', $this->balance($bill)['reserved_refunds']);
        $this->assertSame('20.00', $this->balance($bill)['refundable_excess']);
        $this->assertSame(Receipt::STATUS_VALID, $payment->validReceipt()->sole()->status);
        $this->rejected(fn () => $this->refunds()->disburse($this->treasurer, $refund->id, Payment::METHOD_CASH), 'status');
    }

    public function test_refund_cannot_exceed_entitlement_or_duplicate_unresolved_request(): void
    {
        $bill = $this->bill();
        $payment = $this->pay();
        $credit = $this->credit($bill);
        $this->rejected(fn () => $this->refunds()->request($this->collector, $payment->id, $credit->id, '50.01', 'Excess.'), 'amount');
        $this->refunds()->request($this->collector, $payment->id, $credit->id, '20.00', 'Return excess.');
        $this->rejected(fn () => $this->refunds()->request($this->collector, $payment->id, $credit->id, '20.00', 'Repeated.'), 'refund');
        $this->assertDatabaseCount('refunds', 1);
    }

    public function test_refund_cap_is_shared_across_original_payments(): void
    {
        $bill = $this->bill();
        $first = $this->pay('50.00');
        $second = $this->pay('100.00');
        $credit = $this->credit($bill, '75.00');
        $this->assertSame('50.00', $this->refunds()->calculateEntitlement($first->id, $credit->id)['available_amount']);
        $this->refunds()->request($this->collector, $first->id, $credit->id, '50.00', 'Return first payment excess.');
        $this->assertSame('25.00', $this->refunds()->calculateEntitlement($second->id, $credit->id)['available_amount']);
        $this->rejected(fn () => $this->refunds()->request($this->collector, $second->id, $credit->id, '25.01', 'Too much.'), 'amount');
    }

    public function test_refund_links_only_the_credited_bill_allocation(): void
    {
        $older = $this->bill(1, '2026-05-01');
        $newer = $this->bill(2);
        $payment = $this->pay('180.00');
        $credit = $this->credit($newer, '0.00');
        $refund = $this->refunds()->request($this->collector, $payment->id, $credit->id, '30.00', 'Return second bill excess.');
        $this->assertSame($newer->id, $refund->allocations()->sole()->paymentAllocation->bill_id);
        $this->assertSame('0.00', $this->balance($older)['reserved_refunds']);
        $this->assertSame('30.00', $this->balance($newer)['reserved_refunds']);
    }

    public function test_unallocated_credit_cannot_refund_another_payment(): void
    {
        $older = $this->bill(1, '2026-05-01');
        $newer = $this->bill(2);
        $payment = $this->pay();
        $credit = $this->credit($newer, '100.00');
        $this->rejected(fn () => $this->refunds()->request($this->collector, $payment->id, $credit->id, '10.00', 'Wrong payment.'), 'payment');
    }

    public function test_rejected_and_cancelled_refunds_release_reservations(): void
    {
        $bill = $this->bill();
        $payment = $this->pay();
        $credit = $this->credit($bill);
        $first = $this->refunds()->request($this->collector, $payment->id, $credit->id, '50.00', 'Return excess.');
        $this->refunds()->reject($this->admin, $first->id, 'Evidence insufficient.');
        $this->assertSame('50.00', $this->balance($bill)['refundable_excess']);
        $second = $this->refunds()->request($this->collector, $payment->id, $credit->id, '50.00', 'Return excess with evidence.');
        $this->refunds()->approve($this->admin, $second->id);
        $this->refunds()->cancel($this->admin, $second->id, 'Customer withdrew request.');
        $this->assertSame('50.00', $this->balance($bill)['refundable_excess']);
        $this->assertDatabaseCount('refunds', 2);
        $this->assertDatabaseCount('refund_allocations', 2);
    }

    public function test_adjustment_or_reversal_cannot_invalidate_pending_refund(): void
    {
        $bill = $this->bill();
        $first = $this->pay('50.00');
        $second = $this->pay('100.00');
        $credit = $this->credit($bill, '100.00');
        $this->refunds()->request($this->collector, $second->id, $credit->id, '50.00', 'Return excess.');
        $this->rejected(fn () => $this->corrections()->requestAdjustment($this->treasurer, $bill->id, '125.00', 'New debit.'), 'amount');
        $this->rejected(fn () => $this->corrections()->requestReversal($this->collector, $first->id, 'Conflicting reversal.'), 'payment');
        $this->rejected(fn () => $this->corrections()->requestReversal($this->collector, $second->id, 'Conflicting reversal.'), 'payment');
    }

    public function test_completed_refund_blocks_reversal_even_after_reservation_released(): void
    {
        $bill = $this->bill();
        $payment = $this->pay();
        $credit = $this->credit($bill);
        $refund = $this->refunds()->request($this->collector, $payment->id, $credit->id, '50.00', 'Return excess.');
        $this->refunds()->approve($this->admin, $refund->id);
        $this->refunds()->disburse($this->treasurer, $refund->id, Payment::METHOD_CASH);
        $this->rejected(fn () => $this->corrections()->requestReversal($this->collector, $payment->id, 'Conflicting reversal.'), 'payment');
    }

    public function test_non_cash_disbursement_requires_unique_reference(): void
    {
        $bill = $this->bill();
        $payment = $this->pay();
        $credit = $this->credit($bill, '50.00');
        $first = $this->refunds()->request($this->collector, $payment->id, $credit->id, '40.00', 'Partial refund.');
        $this->refunds()->approve($this->admin, $first->id);
        $this->rejected(fn () => $this->refunds()->disburse($this->treasurer, $first->id, Payment::METHOD_BANK_TRANSFER), 'external_reference');
        $this->refunds()->disburse($this->treasurer, $first->id, Payment::METHOD_BANK_TRANSFER, 'REF-001');
        $second = $this->refunds()->request($this->collector, $payment->id, $credit->id, '40.00', 'Remaining refund.');
        $this->refunds()->approve($this->admin, $second->id);
        $this->rejected(fn () => $this->refunds()->disburse($this->treasurer, $second->id, Payment::METHOD_BANK_TRANSFER, 'REF-001'), 'external_reference');
        $this->assertSame(Refund::STATUS_APPROVED, $second->fresh()->status);
    }

    public function test_refund_roles_are_enforced(): void
    {
        $bill = $this->bill();
        $payment = $this->pay();
        $credit = $this->credit($bill);
        try {
            $this->refunds()->request($this->treasurer, $payment->id, $credit->id, '20.00', 'Wrong role.');
            $this->fail('Expected collector role.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('refunds', 0);
        }
        $refund = $this->refunds()->request($this->collector, $payment->id, $credit->id, '20.00', 'Return excess.');
        try {
            $this->refunds()->approve($this->collector, $refund->id);
            $this->fail('Expected administrator role.');
        } catch (AuthorizationException) {
            $this->assertSame(Refund::STATUS_PENDING_APPROVAL, $refund->fresh()->status);
        }
        $this->refunds()->approve($this->admin, $refund->id);
        $this->expectException(AuthorizationException::class);
        $this->refunds()->disburse($this->admin, $refund->id, Payment::METHOD_CASH);
    }

    public function test_reversal_audit_failure_rolls_back_all_changes(): void
    {
        $bill = $this->bill();
        $payment = $this->pay();
        $request = $this->corrections()->requestReversal($this->collector, $payment->id, 'Wrong payment.');
        app(CorrectionService::class)->approve($this->admin, $request->id);
        $this->mock(AuditService::class, fn ($mock) => $mock->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit unavailable.')));
        try {
            app(CorrectionService::class)->execute($this->admin, $request->id);
            $this->fail('Expected audit rollback.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Audit unavailable.', $exception->getMessage());
        }
        $this->assertDatabaseCount('payment_reversals', 0);
        $this->assertTrue($request->fresh()->isApproved());
        $this->assertSame(Payment::STATUS_RECORDED, $payment->fresh()->status);
        $this->assertNotNull($payment->validReceipt()->first());
        $this->assertSame('0.00', $this->balance($bill)['outstanding_balance']);
    }

    public function test_refund_disbursement_audit_failure_preserves_reservation(): void
    {
        $bill = $this->bill();
        $payment = $this->pay();
        $credit = $this->credit($bill);
        $refund = $this->refunds()->request($this->collector, $payment->id, $credit->id, '50.00', 'Return excess.');
        $this->refunds()->approve($this->admin, $refund->id);
        $this->mock(AuditService::class, fn ($mock) => $mock->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit unavailable.')));
        try {
            $this->refunds()->disburse($this->treasurer, $refund->id, Payment::METHOD_CASH);
            $this->fail('Expected audit rollback.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Audit unavailable.', $exception->getMessage());
        }
        $this->assertSame(Refund::STATUS_APPROVED, $refund->fresh()->status);
        $this->assertSame('50.00', $this->balance($bill)['reserved_refunds']);
        $this->assertSame('150.00', $this->balance($bill)['effective_settlement']);
    }
}
