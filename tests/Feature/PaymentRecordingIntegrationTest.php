<?php

namespace Tests\Feature;

use App\Enums\ConnectionStatus;
use App\Enums\CorrectionStatus;
use App\Models\Bill;
use App\Models\BillingAdjustment;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\CorrectionRequest;
use App\Models\MeterReading;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Models\WaterRate;
use App\Services\AuditService;
use App\Services\Billing\BillBalanceService;
use App\Services\Billing\BillingService;
use App\Services\Billing\PaymentService;
use App\Services\Billing\ReceiptService;
use App\Services\ClassificationHistoryService;
use Carbon\CarbonImmutable;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PaymentRecordingIntegrationTest extends TestCase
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

    private function noncash(string $amount = '50.00', string $reference = 'DEMO-REF-001'): array
    {
        return ['method' => Payment::METHOD_EWALLET, 'amount' => $amount,
            'payment_provider' => 'Demo Wallet', 'external_reference' => $reference];
    }

    private function preview(array $data, ?User $actor = null, int $version = 1, ?string $reason = null): array
    {
        return app(PaymentService::class)->preview($actor ?? $this->collector, $this->connection->id, $version, $data, $reason);
    }

    private function record(array $data, ?User $actor = null, int $version = 1, ?string $reason = null): Payment
    {
        $actor ??= $this->collector;
        $preview = $this->preview($data, $actor, $version, $reason);

        return app(PaymentService::class)->record(
            $actor, $this->connection->id, $version, $data, $preview['fingerprint'], $reason,
        );
    }

    private function balance(Bill $bill, ?CarbonImmutable $cutoff = null): array
    {
        return app(BillBalanceService::class)->calculate($bill, $cutoff);
    }

    private function assertRejected(callable $callback, string $field): void
    {
        try {
            $callback();
            $this->fail('Expected validation rejection for '.$field);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function correction(string $entity, int $id, int $sequence = 1): CorrectionRequest
    {
        $request = CorrectionRequest::create([
            'number' => sprintf('AQ-COR-202606-%05d', $sequence),
            'requested_by' => $this->collector->id, 'entity_type' => $entity,
            'entity_key' => (string) $id, 'correction_type' => 'FINANCIAL_CORRECTION',
            'reason' => 'Test financial correction.',
            'requested_changes' => [], 'original_values' => [],
        ]);
        $request->forceFill([
            'status' => CorrectionStatus::APPROVED, 'reviewed_by' => $this->admin->id,
            'reviewed_at' => $this->time->addMinute(),
        ])->save();

        return $request;
    }

    private function credit(Bill $bill, string $amount = '25.00'): BillingAdjustment
    {
        return $bill->adjustments()->create([
            'number' => 'TEST-ADJ-001', 'correction_request_id' => $this->correction('bills', $bill->id)->id,
            'type' => BillingAdjustment::TYPE_CREDIT, 'amount' => $amount, 'reason' => 'Test overcharge.',
            'computation_snapshot' => ['credit' => $amount],
            'authorized_by' => $this->admin->id, 'executed_by' => $this->admin->id,
            'executed_at' => $this->time->addMinutes(2),
        ]);
    }

    private function reverseFixture(Payment $payment): void
    {
        // The authorized reversal writer is a later checkpoint; create the
        // complete historical evidence to test balance derivation here.
        $payment->reversal()->create([
            'number' => 'TEST-REV-001', 'correction_request_id' => $this->correction('payments', $payment->id)->id,
            'amount' => $payment->amount, 'reason' => 'Test erroneous payment.',
            'authorized_by' => $this->admin->id, 'executed_by' => $this->admin->id,
            'executed_at' => $this->time->addMinutes(2),
        ]);
        $payment->validReceipt()->sole()->update([
            'status' => Receipt::STATUS_VOIDED, 'voided_by' => $this->admin->id,
            'voided_at' => $this->time->addMinutes(2), 'void_reason' => 'Test reversal.',
        ]);
        $payment->update(['status' => Payment::STATUS_REVERSED]);
    }

    public function test_preview_follows_fifo_and_never_writes_financial_records(): void
    {
        $newer = $this->bill(1, '2026-06-01');
        $older = $this->bill(2, '2026-05-01');
        $preview = $this->preview($this->cash('170.00', '200.00'));

        $this->assertSame([$older->id, $newer->id], array_column($preview['allocations'], 'bill_id'));
        $this->assertSame(['150.00', '20.00'], array_column($preview['allocations'], 'allocated_amount'));
        $this->assertSame('30.00', $preview['payment']['cash_change']);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('payment_allocations', 0);
        $this->assertDatabaseCount('receipts', 0);
    }

    public function test_partial_then_full_payment_updates_derived_balance_and_preserves_bill(): void
    {
        $bill = $this->bill();
        $first = $this->record($this->cash());
        $this->assertSame('PARTIALLY_PAID', $this->balance($bill)['settlement_status']);
        $this->assertSame('100.00', $this->balance($bill)['outstanding_balance']);
        $second = $this->record($this->cash('100.00', '100.00'));
        $this->assertSame('PAID', $this->balance($bill)['settlement_status']);
        $this->assertSame('0.00', $this->balance($bill)['outstanding_balance']);
        $this->assertSame('150.00', $bill->fresh()->total_amount);
        $this->assertSame('AQ-PAY-202606-00001', $first->number);
        $this->assertSame('AQ-PAY-202606-00002', $second->number);
        $this->assertSame('AQ-RCT-202606-00001', $first->validReceipt->number);
        $this->assertSame('AQ-RCT-202606-00002', $second->validReceipt->number);
    }

    public function test_payment_receipt_and_allocation_snapshots_and_audit_are_persisted(): void
    {
        $newer = $this->bill(1, '2026-06-01');
        $older = $this->bill(2, '2026-05-01');
        $payment = $this->record($this->cash('170.00', '200.00'));
        $receipt = $payment->validReceipt;

        $this->assertSame('170.00', $payment->amount);
        $this->assertSame('30.00', $payment->cash_change);
        $this->assertSame([$older->id, $newer->id], $payment->allocations->pluck('bill_id')->all());
        $this->assertSame('Sample Customer', $receipt->snapshot['payer_name']);
        $this->assertSame($payment->number, $receipt->snapshot['payment_number']);
        $this->assertSame(['150.00', '20.00'], array_column($receipt->snapshot['allocations'], 'amount'));
        $this->assertSame('0.00', $this->balance($older)['outstanding_balance']);
        $this->assertSame('130.00', $this->balance($newer)['outstanding_balance']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'PAYMENT_RECORDED', 'entity_type' => 'payments', 'entity_key' => (string) $payment->id, 'user_id' => $this->collector->id]);
        $this->meter->update(['first_name' => 'Changed']);
        $this->assertSame('Sample Customer', $receipt->fresh()->snapshot['payer_name']);
    }

    public function test_real_issued_bill_can_be_settled_in_payment_workflow(): void
    {
        $reading = MeterReading::create([
            'meter_number' => $this->meter->meter_number, 'billing_period' => '2026-06-01',
            'reading_type' => 'REGULAR', 'previous_reading' => '0.000', 'current_reading' => '10.000',
            'consumption' => '10.000', 'reading_date' => '2026-06-10',
            'status' => 'SUBMITTED', 'is_abnormal' => false, 'recorded_by' => $this->admin->id,
        ]);
        $billing = app(BillingService::class);
        $preview = $billing->preview($this->treasurer, '2026-06-01', $this->connection->id);
        $this->assertCount(1, $preview['eligible'], json_encode($preview['excluded']));
        $bill = $billing->generate($this->treasurer, $reading->id, $preview['eligible'][0]['fingerprint']);
        $payment = $this->record($this->cash('150.00', '150.00'));
        $this->assertSame($bill->id, $payment->allocations->sole()->bill_id);
        $this->assertSame('PAID', $this->balance($bill)['settlement_status']);
    }

    public function test_overpayment_is_rejected_without_unapplied_credit(): void
    {
        $this->bill();
        $this->assertRejected(fn () => $this->preview($this->cash('150.01', '200.00')), 'amount');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cash_tender_must_cover_payment(): void
    {
        $this->bill();
        $this->assertRejected(fn () => $this->preview($this->cash('50.00', '49.99')), 'cash_tender');
    }

    public function test_amount_precision_and_untrusted_calculation_fields_are_rejected(): void
    {
        $this->bill();
        foreach (['0', '1.001', '-5.00', '1e2', 1.25] as $value) {
            $this->assertRejected(fn () => $this->preview(['method' => 'CASH', 'amount' => $value, 'cash_tender' => '100.00']), 'amount');
        }
        $this->assertRejected(fn () => $this->preview([...$this->cash(), 'cash_change' => '0.00']), 'payment');
    }

    public function test_noncash_provider_reference_and_cash_fields_are_validated(): void
    {
        $this->bill();
        $this->assertRejected(fn () => $this->preview(['method' => 'EWALLET', 'amount' => '50.00']), 'method');
        $this->assertRejected(fn () => $this->preview([...$this->noncash(), 'cash_tender' => '100.00']), 'method');
        $this->assertRejected(fn () => $this->preview([...$this->cash(), 'external_reference' => 'X']), 'method');
        $payment = $this->record($this->noncash());
        $this->assertSame('DEMO WALLET', $payment->payment_provider);
        $this->assertNull($payment->cash_tender);
        $this->assertSame('DEMO-REF-001', $payment->validReceipt->snapshot['external_reference']);
    }

    public function test_duplicate_noncash_reference_is_rejected(): void
    {
        $this->bill();
        $this->record($this->noncash());
        $this->assertRejected(fn () => $this->preview([...$this->noncash(), 'payment_provider' => 'demo wallet']), 'external_reference');
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_stale_cash_preview_cannot_record_twice_even_when_enough_debt_remains(): void
    {
        $this->bill();
        $data = $this->cash();
        $preview = $this->preview($data);
        $service = app(PaymentService::class);
        $service->record($this->collector, $this->connection->id, 1, $data, $preview['fingerprint']);
        $this->assertRejected(fn () => $service->record($this->collector, $this->connection->id, 1, $data, $preview['fingerprint']), 'preview');
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_preview_is_bound_to_payment_amount_and_actor(): void
    {
        $this->bill();
        $data = $this->cash();
        $preview = $this->preview($data);
        $service = app(PaymentService::class);
        $this->assertRejected(fn () => $service->record($this->collector, $this->connection->id, 1, $this->cash('60.00'), $preview['fingerprint']), 'preview');
        $other = User::factory()->collector()->create();
        $this->assertRejected(fn () => $service->record($other, $this->connection->id, 1, $data, $preview['fingerprint']), 'preview');
    }

    public function test_collectors_cannot_override_fifo_but_admin_override_is_audited(): void
    {
        $newer = $this->bill(1, '2026-06-01');
        $older = $this->bill(2, '2026-05-01');
        $data = [...$this->cash(), 'bill_ids' => [$newer->id]];
        $this->assertRejected(fn () => $this->preview($data), 'bill_ids');
        $this->assertRejected(fn () => $this->preview($data, $this->admin), 'override_reason');
        $payment = $this->record($data, $this->admin, 1, 'Authorized specific bill settlement.');
        $this->assertSame($newer->id, $payment->allocations->sole()->bill_id);
        $this->assertSame('150.00', $this->balance($older)['outstanding_balance']);
        $this->assertDatabaseHas('activity_logs', [
            'entity_type' => 'payments', 'entity_key' => (string) $payment->id,
            'user_id' => $this->admin->id, 'reason' => 'Authorized specific bill settlement.',
        ]);
    }

    public function test_manual_selection_cannot_duplicate_or_use_other_owner_bills(): void
    {
        $bill = $this->bill();
        $this->connection->update(['current_ownership_version' => 2]);
        $other = $this->bill(2, '2026-06-01', ['ownership_version' => 2, 'owner_snapshot' => ['full_name' => 'Other Owner']]);
        foreach ([[$bill->id, $bill->id], [$other->id]] as $ids) {
            $this->assertRejected(fn () => $this->preview([...$this->cash(), 'bill_ids' => $ids], $this->admin, 1, 'Authorized exception.'), 'bill_ids');
        }
    }

    public function test_ownership_version_isolates_debt_and_preserves_payer_snapshot(): void
    {
        $old = $this->bill();
        $this->connection->update(['current_ownership_version' => 2]);
        $this->meter->update(['first_name' => 'New']);
        $new = $this->bill(2, '2026-06-01', ['ownership_version' => 2, 'owner_snapshot' => ['full_name' => 'New Customer']]);
        $payment = $this->record($this->cash(), version: 1);
        $this->assertSame($old->id, $payment->allocations->sole()->bill_id);
        $this->assertSame('Sample Customer', $payment->payer_snapshot['full_name']);
        $this->assertSame('150.00', $this->balance($new)['outstanding_balance']);
        $this->assertRejected(fn () => $this->preview($this->cash(), version: 3), 'ownership_version');
    }

    public function test_disconnected_connection_can_pay_existing_debt(): void
    {
        $bill = $this->bill();
        $this->connection->update(['status' => ConnectionStatus::DISCONNECTED]);
        $payment = $this->record($this->cash());
        $this->assertSame($bill->id, $payment->allocations->sole()->bill_id);
    }

    public function test_zero_cancelled_and_draft_bills_are_not_collectible(): void
    {
        $zero = $this->bill(1, '2026-04-01', ['consumption' => '0.000', 'unrounded_amount' => '0.0000000', 'total_amount' => '0.00']);
        $cancelled = $this->bill(2, '2026-05-01');
        $cancelled->update(['issue_status' => Bill::STATUS_CANCELLED, 'cancelled_at' => $this->time->subDay(), 'cancelled_by' => $this->admin->id, 'cancellation_reason' => 'Authorized invalid bill.']);
        $draft = $this->bill(3, '2026-06-01', ['issue_status' => Bill::STATUS_DRAFT, 'issued_at' => null, 'issued_by' => null, 'due_date' => null]);
        $this->assertSame('PAID', $this->balance($zero)['settlement_status']);
        $this->assertFalse($this->balance($cancelled)['effective']);
        $this->assertNull($this->balance($draft)['settlement_status']);
        $this->assertRejected(fn () => $this->preview($this->cash()), 'amount');
    }

    public function test_treasurer_cannot_record_payments(): void
    {
        $this->bill();
        $this->expectException(HttpException::class);
        $this->preview($this->cash(), $this->treasurer);
    }

    public function test_password_change_required_actor_is_rejected(): void
    {
        $this->bill();
        $this->collector->forceFill(['must_change_password' => true])->save();
        $this->expectException(HttpException::class);
        $this->preview($this->cash());
    }

    public function test_due_date_and_overdue_are_derived_in_manila_time_without_penalty(): void
    {
        $bill = $this->bill();
        $this->assertFalse($this->balance($bill, CarbonImmutable::parse('2026-06-25 23:59:59', 'Asia/Manila'))['is_overdue']);
        $after = $this->balance($bill, CarbonImmutable::parse('2026-06-26 00:00:00', 'Asia/Manila'));
        $this->assertTrue($after['is_overdue']);
        $this->assertSame('150.00', $after['outstanding_balance']);
    }

    public function test_posted_reversal_restores_debt_but_preserves_historical_cutoff(): void
    {
        $bill = $this->bill();
        $payment = $this->record($this->cash());
        $this->reverseFixture($payment);
        $this->travelTo($this->time->addMinutes(3));
        $this->assertSame('150.00', $this->balance($bill)['outstanding_balance']);
        $this->assertSame('100.00', $this->balance($bill, $this->time->addMinute())['outstanding_balance']);
        $this->assertSame('150.00', $this->balance($bill, $this->time->subSecond())['outstanding_balance']);
        $this->assertSame('50.00', $payment->fresh()->amount);
    }

    public function test_refund_reservation_does_not_reduce_settlement_and_completion_reduces_once(): void
    {
        $bill = $this->bill();
        $payment = $this->record($this->cash('150.00', '150.00'));
        $credit = $this->credit($bill);
        $refund = $payment->refunds()->create([
            'number' => 'TEST-REF-001', 'correction_request_id' => $credit->correction_request_id,
            'billing_adjustment_id' => $credit->id, 'amount' => '25.00', 'reason' => 'Test excess.',
        ]);
        $refund->allocations()->create(['payment_allocation_id' => $payment->allocations->sole()->id, 'amount' => '25.00']);
        $this->travelTo($this->time->addMinutes(3));
        $pending = $this->balance($bill);
        $this->assertSame('125.00', $pending['adjusted_payable']);
        $this->assertSame('150.00', $pending['effective_settlement']);
        $this->assertSame('25.00', $pending['excess_settlement']);
        $this->assertSame('25.00', $pending['reserved_refunds']);
        $this->assertSame('0.00', $pending['refundable_excess']);
        $refund->update(['status' => Refund::STATUS_APPROVED, 'authorized_by' => $this->admin->id, 'authorized_at' => $this->time->addMinutes(3)]);
        $this->assertSame('150.00', $this->balance($bill)['effective_settlement']);
        $refund->update(['status' => Refund::STATUS_COMPLETED, 'method' => Payment::METHOD_CASH, 'processed_by' => $this->treasurer->id, 'processed_at' => $this->time->addMinutes(4)]);
        $this->travelTo($this->time->addMinutes(5));
        $completed = $this->balance($bill);
        $this->assertSame('125.00', $completed['effective_settlement']);
        $this->assertSame('25.00', $completed['completed_refunds']);
        $this->assertSame('0.00', $completed['outstanding_balance']);
        $this->assertSame('0.00', $completed['excess_settlement']);
        $historical = $this->balance($bill, $this->time->addMinutes(3));
        $this->assertSame('150.00', $historical['effective_settlement']);
        $this->assertNull($historical['reserved_refunds']);
        $this->assertNull($historical['refundable_excess']);
    }

    public function test_credit_adjustments_affect_payable_and_excess_without_changing_original_amount(): void
    {
        $bill = $this->bill();
        $this->credit($bill);
        $this->travelTo($this->time->addMinutes(3));
        $this->assertSame('125.00', $this->balance($bill)['outstanding_balance']);
        $this->assertSame('150.00', $this->balance($bill, $this->time)['outstanding_balance']);
        $this->assertSame('150.00', $bill->fresh()->total_amount);
    }

    public function test_inconsistent_negative_adjusted_bill_is_rejected_not_silently_clamped(): void
    {
        $bill = $this->bill();
        $this->credit($bill, '151.00');
        $this->travelTo($this->time->addMinutes(3));
        $this->assertRejected(fn () => $this->balance($bill), 'balance');
    }

    public function test_audit_failure_rolls_back_payment_allocations_and_receipt(): void
    {
        $bill = $this->bill();
        $data = $this->cash();
        $preview = $this->preview($data);
        $this->mock(AuditService::class, function ($mock) {
            $mock->shouldReceive('record')->once()->andThrow(new RuntimeException('Test audit failure.'));
        });
        try {
            app(PaymentService::class)->record($this->collector, $this->connection->id, 1, $data, $preview['fingerprint']);
            $this->fail('Expected audit failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Test audit failure.', $exception->getMessage());
        }
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('receipts', 0);
        $this->assertDatabaseCount('payment_allocations', 0);
        $this->assertSame('150.00', $this->balance($bill)['outstanding_balance']);
    }

    public function test_receipt_cannot_be_issued_twice(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        $this->assertRejected(fn () => DB::transaction(fn () => app(ReceiptService::class)->issue($payment, $this->collector, $this->time)), 'receipt');
        $this->assertDatabaseCount('receipts', 1);
    }

    public function test_cents_are_calculated_exactly_across_partial_payments(): void
    {
        $bill = $this->bill();
        $first = $this->record($this->cash('149.99', '150.00'));
        $this->assertSame('0.01', $first->cash_change);
        $this->assertSame('0.01', $this->balance($bill)['outstanding_balance']);
        $this->record($this->cash('0.01', '0.01'));
        $this->assertSame('0.00', $this->balance($bill)['outstanding_balance']);
    }

    public function test_inconsistent_payment_amount_and_allocations_block_balance(): void
    {
        $bill = $this->bill();
        $payment = Payment::create([
            'number' => 'AQ-PAY-202606-00001', 'service_connection_id' => $this->connection->id,
            'meter_number' => $this->meter->meter_number, 'ownership_version' => 1,
            'payer_snapshot' => ['full_name' => 'Sample Customer'], 'amount' => '50.00',
            'method' => Payment::METHOD_CASH, 'cash_tender' => '50.00', 'cash_change' => '0.00',
            'received_by' => $this->collector->id, 'received_at' => $this->time,
        ]);
        $payment->allocations()->create(['bill_id' => $bill->id, 'amount' => '49.00', 'allocation_order' => 1]);
        $this->assertRejected(fn () => $this->balance($bill), 'balance');
        $this->assertRejected(fn () => $this->preview($this->cash()), 'balance');
    }

    public function test_stale_preview_still_fails_after_an_intervening_payment_and_reversal(): void
    {
        $this->bill();
        $data = $this->cash();
        $preview = $this->preview($data);
        $payment = $this->record($data);
        $this->reverseFixture($payment);
        $this->travelTo($this->time->addMinutes(3));
        $this->assertRejected(fn () => app(PaymentService::class)->record(
            $this->collector, $this->connection->id, 1, $data, $preview['fingerprint'],
        ), 'preview');
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_monthly_sequences_follow_manila_issue_date(): void
    {
        $this->bill();
        $this->travelTo(CarbonImmutable::parse('2026-06-30 16:00:00', 'UTC'));
        $payment = $this->record($this->cash());
        $this->assertSame('AQ-PAY-202607-00001', $payment->number);
        $this->assertSame('AQ-RCT-202607-00001', $payment->validReceipt->number);
    }

    public function test_payment_workspace_records_and_displays_real_receipt(): void
    {
        $bill = $this->bill();
        $input = $this->cash() + ['bill_id' => $bill->id];
        $this->actingAs($this->collector)
            ->get(route('payments.index', ['tab'=>'record','bill_id'=>$bill->id]))
            ->assertOk()->assertSee($bill->number);
        $response = $this->post(route('payments.preview'), $input)
            ->assertOk()->assertViewIs('payments.confirm')->assertSee($bill->number);
        $this->assertDatabaseCount('payments', 0);
        $plan = $response->viewData('plan');
        $this->post(route('payments.store'), $input + ['fingerprint'=>$plan['fingerprint']])
            ->assertRedirect();
        $payment = Payment::query()->sole();
        $receipt = Receipt::query()->sole();
        $this->get(route('payments.show', $payment))->assertOk()->assertSee($receipt->number);
        $this->get(route('receipts.show', $receipt))->assertOk()->assertSee($receipt->number)
            ->assertSee('Sample Customer')->assertDontSee('DESIGN PREVIEW');
        $this->get(route('payments.index'))->assertOk()->assertSee($payment->number);
        $this->get(route('payments.index',['tab'=>'receipts']))->assertOk()->assertSee($receipt->number);
    }

    public function test_workspace_rejects_changed_payment_after_preview(): void
    {
        $bill = $this->bill();
        $input = $this->cash() + ['bill_id'=>$bill->id];
        $response = $this->actingAs($this->collector)->post(route('payments.preview'), $input)->assertOk();
        $input['amount'] = '60.00';
        $this->post(route('payments.store'), $input + ['fingerprint'=>$response->viewData('plan')['fingerprint']])
            ->assertSessionHasErrors('preview');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_workspace_denies_unauthorized_payment_actions(): void
    {
        $bill = $this->bill();
        $input = $this->cash() + ['bill_id'=>$bill->id];
        $this->actingAs($this->treasurer)->post(route('payments.preview'), $input)->assertForbidden();
        $this->post(route('payments.store'), $input + ['fingerprint'=>str_repeat('a',64)])->assertForbidden();
        $payment = $this->record($this->cash());
        $this->actingAs(User::factory()->meterReader()->create())
            ->get(route('payments.show',$payment))->assertForbidden();
        $this->get(route('receipts.show',$payment->validReceipt))->assertForbidden();
    }

    public function test_workspace_refuses_admin_recording_without_reason(): void
    {
        $bill = $this->bill();
        $this->actingAs($this->admin)->post(route('payments.preview'), $this->cash() + ['bill_id'=>$bill->id])
            ->assertSessionHasErrors('override_reason');
        $this->assertDatabaseCount('payments', 0);
    }
}
