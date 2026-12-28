<?php

namespace Tests\Feature;

use App\Enums\CorrectionStatus;
use App\Models\Bill;
use App\Models\BillingAdjustment;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\CorrectionRequest;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentReversal;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\RefundAllocation;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Models\WaterRate;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class FinancialPersistenceIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $treasurer;
    private User $collector;
    private ServiceConnection $connection;
    private ConcessionaireClassification $classification;
    private WaterRate $tariff;
    private CarbonImmutable $time;

    protected function setUp(): void
    {
        parent::setUp();

        $this->time = CarbonImmutable::parse('2026-06-20 03:00:00', 'UTC');
        $this->admin = User::factory()->admin()->create();
        $this->treasurer = User::factory()->treasurer()->create();
        $this->collector = User::factory()->collector()->create();
        $this->classification = ConcessionaireClassification::create([
            'code' => 'RES', 'name' => 'Residential', 'status' => 'ACTIVE',
            'created_by' => $this->admin->id,
        ]);
        $this->tariff = WaterRate::create([
            'classification_id' => $this->classification->id, 'name' => 'Sample Tariff',
            'version' => 1, 'effective_from' => '2026-01-01', 'status' => 'ACTIVE',
            'created_by' => $this->admin->id,
            'activated_by' => $this->admin->id, 'activated_at' => $this->time->subMonths(5),
        ]);
        $this->connection = ServiceConnection::create([
            'connection_number' => 'SC-00012345', 'service_address' => 'Fictional Street',
            'barangay' => 'Sample', 'connection_date' => '2026-01-01',
            'status' => 'ACTIVE', 'registered_by' => $this->admin->id,
            'current_ownership_version' => 1,
        ]);
        Concessionaire::create([
            'meter_number' => '00012345', 'service_connection_id' => $this->connection->id,
            'classification_id' => $this->classification->id, 'first_name' => 'Sample',
            'last_name' => 'Customer', 'installation_date' => '2026-01-01',
            'initial_reading' => '0.000', 'status' => 'ACTIVE', 'registered_by' => $this->admin->id,
        ]);
    }

    private function bill(int $sequence = 1): Bill
    {
        return Bill::create([
            'number' => sprintf('AQ-BIL-202606-%05d', $sequence),
            'service_connection_id' => $this->connection->id, 'meter_number' => '00012345',
            'classification_id' => $this->classification->id, 'water_rate_id' => $this->tariff->id,
            'ownership_version' => 1, 'billing_period' => '2026-06-01', 'bill_type' => 'REGULAR',
            'owner_snapshot' => ['full_name' => 'Sample Customer'],
            'address_snapshot' => ['service_address' => 'Fictional Street'],
            'classification_snapshot' => ['code' => 'RES'], 'tariff_snapshot' => ['version' => 1],
            'reading_breakdown' => [], 'presentation_snapshot' => ['total_amount' => '150.00'],
            'consumption' => '10.000', 'unrounded_amount' => '150.0000000',
            'rounding_adjustment' => '0.0000000', 'total_amount' => '150.00',
            'issue_status' => Bill::STATUS_ISSUED, 'issued_at' => $this->time->subDays(10),
            'due_date' => '2026-06-25', 'issued_by' => $this->treasurer->id,
            'generated_by' => $this->treasurer->id,
        ]);
    }

    private function payment(int $sequence = 1, array $overrides = []): Payment
    {
        return Payment::create([
            'number' => sprintf('AQ-PAY-202606-%05d', $sequence),
            'service_connection_id' => $this->connection->id, 'meter_number' => '00012345',
            'ownership_version' => 1, 'payer_snapshot' => ['full_name' => 'Sample Customer'],
            'amount' => '150.00', 'method' => Payment::METHOD_CASH,
            'cash_tender' => '200.00', 'cash_change' => '50.00',
            'received_by' => $this->collector->id, 'received_at' => $this->time,
            ...$overrides,
        ]);
    }

    private function allocation(Payment $payment, Bill $bill, int $order = 1, string $amount = '150.00'): PaymentAllocation
    {
        return $payment->allocations()->create([
            'bill_id' => $bill->id, 'amount' => $amount, 'allocation_order' => $order,
        ]);
    }

    private function receipt(Payment $payment, int $sequence = 1, array $overrides = []): Receipt
    {
        return $payment->receipts()->create([
            'number' => sprintf('AQ-RCT-202606-%05d', $sequence),
            'issued_by' => $this->collector->id, 'issued_at' => $this->time,
            'snapshot' => ['payment_number' => $payment->number, 'amount' => $payment->amount],
            ...$overrides,
        ]);
    }

    private function voidReceipt(Receipt $receipt): void
    {
        $receipt->update([
            'status' => Receipt::STATUS_VOIDED, 'void_reason' => 'Authorized correction.',
            'voided_by' => $this->admin->id, 'voided_at' => $this->time->addMinute(),
        ]);
    }

    private function correction(string $entity, int $id, int $sequence = 1): CorrectionRequest
    {
        // Persistence-only fixture: authorized workflow execution is tested separately.
        $request = CorrectionRequest::create([
            'number' => sprintf('AQ-COR-202606-%05d', $sequence),
            'requested_by' => $this->collector->id, 'entity_type' => $entity,
            'entity_key' => (string) $id, 'correction_type' => 'FINANCIAL_CORRECTION',
            'reason' => 'Verified correction for test fixture.',
            'requested_changes' => ['amount' => '25.00'], 'original_values' => ['amount' => '150.00'],
        ]);
        $request->forceFill([
            'status' => CorrectionStatus::APPROVED, 'reviewed_by' => $this->admin->id,
            'reviewed_at' => $this->time->addMinute(),
        ])->save();

        return $request;
    }

    private function adjustment(Bill $bill, CorrectionRequest $request, int $sequence = 1): BillingAdjustment
    {
        return $bill->adjustments()->create([
            'number' => sprintf('TEST-ADJ-%05d', $sequence),
            'correction_request_id' => $request->id, 'type' => BillingAdjustment::TYPE_CREDIT,
            'amount' => '25.00', 'reason' => 'Verified overcharge.',
            'computation_snapshot' => ['original' => '150.00', 'adjusted' => '125.00'],
            'authorized_by' => $this->admin->id, 'executed_by' => $this->admin->id,
            'executed_at' => $this->time->addMinutes(2),
        ]);
    }

    private function reversal(Payment $payment, CorrectionRequest $request, int $sequence = 1): PaymentReversal
    {
        return $payment->reversal()->create([
            'number' => sprintf('TEST-REV-%05d', $sequence), 'correction_request_id' => $request->id,
            'amount' => $payment->amount, 'reason' => 'Incorrect payment record.',
            'authorized_by' => $this->admin->id, 'executed_by' => $this->admin->id,
            'executed_at' => $this->time->addMinutes(2),
        ]);
    }

    private function refund(Payment $payment, BillingAdjustment $adjustment, int $sequence = 1): Refund
    {
        return $payment->refunds()->create([
            'number' => sprintf('TEST-REF-%05d', $sequence),
            'correction_request_id' => $adjustment->correction_request_id,
            'billing_adjustment_id' => $adjustment->id, 'amount' => '25.00',
            'reason' => 'Correction-created overpayment.',
        ]);
    }

    private function refundFixture(): array
    {
        $bill = $this->bill();
        $payment = $this->payment();
        $allocation = $this->allocation($payment, $bill);
        $this->receipt($payment);
        $adjustment = $this->adjustment($bill, $this->correction('bills', $bill->id));
        $refund = $this->refund($payment, $adjustment);
        $link = $refund->allocations()->create(['payment_allocation_id' => $allocation->id, 'amount' => '25.00']);

        return [$bill, $payment, $allocation, $adjustment, $refund, $link];
    }

    private function approveRefund(Refund $refund): void
    {
        $refund->update([
            'status' => Refund::STATUS_APPROVED,
            'authorized_by' => $this->admin->id, 'authorized_at' => $this->time->addMinutes(3),
        ]);
    }

    private function completeRefund(Refund $refund): void
    {
        $refund->update([
            'status' => Refund::STATUS_COMPLETED, 'method' => Payment::METHOD_CASH,
            'processed_by' => $this->treasurer->id, 'processed_at' => $this->time->addMinutes(4),
        ]);
    }

    public function test_payment_allocations_and_receipt_snapshot_round_trip(): void
    {
        $bill = $this->bill();
        $payment = $this->payment();
        $allocation = $this->allocation($payment, $bill);
        $receipt = $this->receipt($payment);

        $payment = $payment->fresh(['allocations', 'validReceipt', 'receiver', 'concessionaire']);
        $this->assertSame('00012345', $payment->concessionaire->meter_number);
        $this->assertSame('150.00', $payment->amount);
        $this->assertSame('200.00', $payment->cash_tender);
        $this->assertSame('50.00', $payment->cash_change);
        $this->assertSame(Payment::STATUS_RECORDED, $payment->status);
        $this->assertSame(1, $payment->ownership_version);
        $this->assertSame($this->collector->id, $payment->receiver->id);
        $this->assertSame($this->time->timestamp, $payment->received_at->timestamp);
        $this->assertSame($allocation->id, $bill->paymentAllocations()->sole()->id);
        $this->assertSame('150.00', $payment->allocations->sole()->amount);
        $this->assertSame($receipt->number, $payment->validReceipt->number);

        $payment->concessionaire->update(['first_name' => 'Changed']);
        $this->assertSame('Sample Customer', $payment->fresh()->payer_snapshot['full_name']);
        $this->assertSame(['payment_number' => $payment->number, 'amount' => '150.00'], $receipt->fresh()->snapshot);
    }

    public function test_payment_numbers_are_unique(): void
    {
        $this->payment();
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->payment());
    }

    public function test_noncash_reference_combination_is_unique(): void
    {
        $noncash = [
            'method' => Payment::METHOD_EWALLET, 'payment_provider' => 'DEMO',
            'external_reference' => 'TEST-12345', 'cash_tender' => null, 'cash_change' => null,
        ];
        $this->payment(1, $noncash);
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->payment(2, $noncash));
    }

    public function test_two_cash_payments_can_have_null_references(): void
    {
        $first = $this->payment();
        $second = $this->payment(2);
        $this->assertNull($first->external_reference);
        $this->assertNull($second->external_reference);
        $this->assertDatabaseCount('payments', 2);
    }

    public function test_allocation_bill_is_unique_within_payment(): void
    {
        $payment = $this->payment();
        $bill = $this->bill();
        $this->allocation($payment, $bill);
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->allocation($payment, $bill, 2));
    }

    public function test_allocation_order_is_unique_within_payment(): void
    {
        $payment = $this->payment();
        $this->allocation($payment, $this->bill());
        $otherBill = $this->bill(2);
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->allocation($payment, $otherBill));
    }

    public function test_allocation_restricts_deletion_even_through_query_builder(): void
    {
        $payment = $this->payment();
        $this->allocation($payment, $this->bill());
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('payments')->where('id', $payment->id)->delete());
    }

    public function test_only_one_valid_receipt_per_payment(): void
    {
        $payment = $this->payment();
        $this->receipt($payment);
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->receipt($payment, 2));
    }

    public function test_voided_receipt_is_preserved_when_replaced(): void
    {
        $payment = $this->payment();
        $original = $this->receipt($payment);
        $this->voidReceipt($original);
        $replacement = $this->receipt($payment, 2, [
            'supersedes_receipt_id' => $original->id, 'issued_at' => $this->time->addMinutes(2),
        ]);

        $this->assertSame(Receipt::STATUS_VOIDED, $original->fresh()->status);
        $this->assertSame($original->id, $replacement->supersededReceipt->id);
        $this->assertSame($replacement->id, $payment->validReceipt()->sole()->id);
        $this->assertDatabaseCount('receipts', 2);
    }

    public function test_receipt_number_remains_unique_across_payments(): void
    {
        $this->receipt($this->payment());
        $payment = $this->payment(2);
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->receipt($payment));
    }

    public function test_payment_amount_is_immutable(): void
    {
        $payment = $this->payment();
        $this->expectException(LogicException::class);
        $payment->update(['amount' => '149.00']);
    }

    public function test_payment_cannot_be_deleted_through_model(): void
    {
        $this->expectException(LogicException::class);
        $this->payment()->delete();
    }

    public function test_original_receipt_snapshot_is_immutable(): void
    {
        $receipt = $this->receipt($this->payment());
        $this->expectException(LogicException::class);
        $receipt->update(['snapshot' => ['amount' => '1.00']]);
    }

    public function test_voiding_receipt_without_metadata_is_rejected(): void
    {
        $receipt = $this->receipt($this->payment());
        $this->expectException(LogicException::class);
        $receipt->update(['status' => Receipt::STATUS_VOIDED]);
    }

    public function test_multiple_adjustments_may_reference_one_correction(): void
    {
        $bill = $this->bill();
        $request = $this->correction('bills', $bill->id);
        $first = $this->adjustment($bill, $request);
        $second = $this->adjustment($bill, $request, 2);

        $this->assertSame($request->id, $second->correctionRequest->id);
        $this->assertSame('25.00', $first->fresh()->amount);
        $this->assertSame('125.00', $first->fresh()->computation_snapshot['adjusted']);
        $this->assertSame('150.00', $bill->fresh()->total_amount);
        $this->assertCount(2, $bill->adjustments);
    }

    public function test_reversal_preserves_original_amount_and_allocation(): void
    {
        $bill = $this->bill();
        $payment = $this->payment();
        $allocation = $this->allocation($payment, $bill);
        $receipt = $this->receipt($payment);
        $reversal = $this->reversal($payment, $this->correction('payments', $payment->id));
        $this->voidReceipt($receipt);
        $payment->update(['status' => Payment::STATUS_REVERSED]);

        $this->assertSame(Payment::STATUS_REVERSED, $payment->fresh()->status);
        $this->assertSame('150.00', $payment->fresh()->amount);
        $this->assertSame('150.00', $allocation->fresh()->amount);
        $this->assertSame($reversal->id, $payment->reversal()->sole()->id);
        $this->assertNull($payment->validReceipt()->first());
        $this->assertDatabaseCount('refunds', 0);
    }

    public function test_only_one_reversal_per_payment(): void
    {
        $payment = $this->payment();
        $this->reversal($payment, $this->correction('payments', $payment->id));
        $another = $this->correction('payments', $payment->id, 2);
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->reversal($payment, $another, 2));
    }

    public function test_reversal_request_cannot_be_reused(): void
    {
        $first = $this->payment();
        $second = $this->payment(2);
        $request = $this->correction('payments', $first->id);
        $this->reversal($first, $request);
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->reversal($second, $request, 2));
    }

    public function test_refund_allocation_preserves_original_payment_and_adjustment_links(): void
    {
        [$bill, $payment, $allocation, $adjustment, $refund, $link] = $this->refundFixture();
        $this->assertSame(Refund::STATUS_PENDING_APPROVAL, $refund->fresh()->status);
        $this->assertNull($refund->fresh()->authorized_by);
        $this->assertSame($payment->id, $refund->payment->id);
        $this->assertSame($adjustment->id, $refund->billingAdjustment->id);
        $this->assertSame($allocation->id, $link->paymentAllocation->id);
        $this->assertSame('25.00', $link->fresh()->amount);
        $this->assertSame('150.00', $bill->fresh()->total_amount);
        $this->assertSame('150.00', $allocation->fresh()->amount);
    }

    public function test_refund_allocation_cannot_duplicate_original_allocation(): void
    {
        [, , $allocation, , $refund] = $this->refundFixture();
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $refund->allocations()->create([
            'payment_allocation_id' => $allocation->id, 'amount' => '1.00',
        ]));
    }

    public function test_refund_approval_and_disbursement_are_separate_transitions(): void
    {
        [, , , , $refund] = $this->refundFixture();
        $this->approveRefund($refund);
        $this->assertSame(Refund::STATUS_APPROVED, $refund->fresh()->status);
        $this->assertNull($refund->fresh()->processed_at);
        $this->completeRefund($refund);
        $this->assertSame(Refund::STATUS_COMPLETED, $refund->fresh()->status);
        $this->assertSame($this->treasurer->id, $refund->processor->id);
        $this->assertSame('25.00', $refund->fresh()->amount);
        $this->assertNull($refund->fresh()->verified_at);
        $refund->update(['verified_by' => $this->admin->id, 'verified_at' => $this->time->addMinutes(5)]);
        $this->assertSame($this->admin->id, $refund->fresh()->verified_by);
    }

    public function test_pending_refund_cannot_jump_to_completed(): void
    {
        [, , , , $refund] = $this->refundFixture();
        $this->expectException(LogicException::class);
        $this->completeRefund($refund);
    }

    public function test_approved_refund_requires_disbursement_metadata_to_complete(): void
    {
        [, , , , $refund] = $this->refundFixture();
        $this->approveRefund($refund);
        $this->expectException(LogicException::class);
        $refund->update(['status' => Refund::STATUS_COMPLETED]);
    }

    public function test_refund_amount_cannot_be_changed_after_request(): void
    {
        [, , , , $refund] = $this->refundFixture();
        $this->expectException(LogicException::class);
        $refund->update(['amount' => '100.00']);
    }

    public function test_completed_refund_verification_cannot_be_overwritten(): void
    {
        [, , , , $refund] = $this->refundFixture();
        $this->approveRefund($refund);
        $this->completeRefund($refund);
        $refund->update(['verified_by' => $this->admin->id, 'verified_at' => $this->time->addMinutes(5)]);
        $this->expectException(LogicException::class);
        $refund->update(['verified_by' => $this->collector->id]);
    }

    public function test_append_only_financial_rows_cannot_be_updated_or_deleted(): void
    {
        [, , $allocation, $adjustment, , $link] = $this->refundFixture();
        foreach ([$allocation, $adjustment, $link] as $record) {
            try {
                $record->update(['amount' => '1.00']);
                $this->fail('Financial record change unexpectedly succeeded.');
            } catch (LogicException) {
                $this->assertNotSame('1.00', $record->fresh()->amount);
            }
            try {
                $record->fresh()->delete();
                $this->fail('Financial record deletion unexpectedly succeeded.');
            } catch (LogicException) {
                $this->assertNotNull($record->fresh());
            }
        }
    }
}
