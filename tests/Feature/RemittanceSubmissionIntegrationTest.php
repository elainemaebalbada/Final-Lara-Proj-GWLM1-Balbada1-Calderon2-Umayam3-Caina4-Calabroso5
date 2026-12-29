<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\Payment;
use App\Models\Remittance;
use App\Models\RemittancePayment;
use App\Models\ReconciliationDiscrepancy;
use App\Enums\RemittanceStatus;
use App\Enums\DiscrepancyStatus;
use App\Services\Reconciliation\RemittanceService;
use App\Services\Billing\FinancialCorrectionService;
use App\Services\CorrectionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Models\WaterRate;
use App\Services\AuditService;
use App\Services\Billing\PaymentService;
use App\Services\ClassificationHistoryService;
use Carbon\CarbonImmutable;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class RemittanceSubmissionIntegrationTest extends TestCase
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

    private function record(array $data, ?User $actor = null): Payment
    {
        $actor ??= $this->collector;
        $service = app(PaymentService::class);
        $reason = $actor->isAdmin() ? 'Authorized collection override.' : null;
        $preview = $service->preview($actor, $this->connection->id, 1, $data, $reason);

        return $service->record($actor, $this->connection->id, 1, $data, $preview['fingerprint'], $reason);
    }

    private function service(): RemittanceService
    {
        return app(RemittanceService::class);
    }

    private function declared(string $cash = '0.00', string $ewallet = '0.00', string $bank = '0.00'): array
    {
        return ['declared_cash' => $cash, 'declared_ewallet' => $ewallet, 'declared_bank_transfer' => $bank];
    }

    private function submit(array $ids, array $declared, string $date = '2026-06-20', ?User $actor = null, ?string $reason = null): Remittance
    {
        $actor ??= $this->collector;
        $plan = $this->service()->preview($actor, $date, $ids, $declared, null, $reason);

        return $this->service()->submit($actor, $date, $ids, $declared, $plan['fingerprint'], null, $reason);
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

    public function test_submission_uses_recorded_amounts_and_preserves_declared_difference(): void
    {
        $this->bill();
        $cash = $this->record($this->cash('50.00', '100.00'));
        $wallet = $this->record($this->noncash('40.00', 'W-001'));
        $bank = $this->record(['method' => Payment::METHOD_BANK_TRANSFER, 'amount' => '60.00', 'payment_provider' => 'Demo Bank', 'external_reference' => 'B-001']);
        $declared = $this->declared('45.00', '45.00', '60.00');
        $ids = [$bank->id, $cash->id, $wallet->id];
        $plan = $this->service()->preview($this->collector, '2026-06-20', $ids, $declared);
        $this->assertSame(['expected_cash' => '50.00', 'expected_ewallet' => '40.00', 'expected_bank_transfer' => '60.00'], $plan['expected']);
        $this->assertDatabaseCount('remittances', 0);
        $remittance = $this->service()->submit($this->collector, '2026-06-20', $ids, $declared, $plan['fingerprint']);
        $this->assertSame('AQ-RMT-202606-00001', $remittance->number);
        $this->assertSame(RemittanceStatus::SUBMITTED, $remittance->status);
        $this->assertSame('50.00', $remittance->expected_cash);
        $this->assertSame('45.00', $remittance->declared_cash);
        $this->assertSame('40.00', $remittance->expected_ewallet);
        $this->assertSame('45.00', $remittance->declared_ewallet);
        $this->assertSame('60.00', $remittance->expected_bank_transfer);
        $this->assertNull($remittance->verified_cash);
        $this->assertNull($remittance->variances()['net_variance']);
        $this->assertFalse($remittance->variances()['all_amounts_match']);
        $this->assertSame(['50.00','40.00','60.00'], $remittance->paymentLinks->pluck('included_amount')->all());
        $this->assertDatabaseCount('reconciliation_discrepancies', 0);
        $this->assertDatabaseHas('activity_logs', ['action' => 'REMITTANCE_SUBMITTED', 'entity_key' => (string) $remittance->id]);
    }

    public function test_only_own_payments_for_selected_manila_date_are_eligible(): void
    {
        $this->bill();
        $first = $this->record($this->cash('25.00', '25.00'));
        $other = $this->record($this->cash('25.00', '25.00'), User::factory()->collector()->create());
        $this->travelTo($this->time->addDay());
        $later = $this->record($this->cash('25.00', '25.00'));
        $this->assertSame([$first->id], $this->service()->getEligiblePayments($this->collector, '2026-06-20')->pluck('id')->all());
        $this->rejected(fn () => $this->service()->preview($this->collector, '2026-06-20', [$other->id], $this->declared()), 'payments');
        $this->rejected(fn () => $this->service()->preview($this->collector, '2026-06-20', [$later->id], $this->declared()), 'payments');
    }

    public function test_late_and_supplementary_submissions_preserve_original(): void
    {
        $this->bill();
        $first = $this->record($this->cash('50.00', '50.00'));
        $second = $this->record($this->cash('100.00', '100.00'));
        $this->travelTo($this->time->addDays(15));
        $initial = $this->submit([$first->id], $this->declared('50.00'));
        $later = $this->submit([$second->id], $this->declared('100.00'));
        $this->assertSame('AQ-RMT-202607-00001', $initial->number);
        $this->assertSame('AQ-RMT-202607-00002', $later->number);
        $this->assertSame('2026-06-20', $later->collection_date->toDateString());
        $this->assertSame($initial->id, $later->original_remittance_id);
        $this->assertSame('50.00', $initial->fresh()->expected_cash);
        $this->assertCount(0, $this->service()->getEligiblePayments($this->collector, '2026-06-20'));
    }

    public function test_duplicate_and_stale_preview_cannot_submit_same_payment_twice(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        $ids = [$payment->id];
        $data = $this->declared('50.00');
        $plan = $this->service()->preview($this->collector, '2026-06-20', $ids, $data);
        $this->rejected(fn () => $this->service()->preview($this->collector, '2026-06-20', [$payment->id, $payment->id], $data), 'payments');
        $this->service()->submit($this->collector, '2026-06-20', $ids, $data, $plan['fingerprint']);
        $this->rejected(fn () => $this->service()->submit($this->collector, '2026-06-20', $ids, $data, $plan['fingerprint']), 'payments');
        $this->assertDatabaseCount('remittances', 1);
        $this->assertDatabaseCount('remittance_payments', 1);
    }

    public function test_preview_bound_to_declared_amount_and_actor(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        $plan = $this->service()->preview($this->collector, '2026-06-20', [$payment->id], $this->declared('50.00'));
        $this->rejected(fn () => $this->service()->submit($this->collector, '2026-06-20', [$payment->id], $this->declared('51.00'), $plan['fingerprint']), 'preview');
        $this->rejected(fn () => $this->service()->submit(User::factory()->collector()->create(), '2026-06-20', [$payment->id], $this->declared('50.00'), $plan['fingerprint']), 'payments');
        $this->assertDatabaseCount('remittances', 0);
    }

    public function test_draft_does_not_reserve_payments_and_can_be_updated_then_submitted(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        $draft = $this->service()->createDraft($this->collector, '2026-06-20', $this->declared());
        $this->assertSame(RemittanceStatus::DRAFT, $draft->status);
        $this->assertCount(1, $this->service()->getEligiblePayments($this->collector, '2026-06-20'));
        $this->assertDatabaseCount('remittance_payments', 0);
        $plan = $this->service()->previewDraft($this->collector, $draft->id, [$payment->id]);
        $this->service()->updateDraft($this->collector, $draft->id, '2026-06-20', $this->declared('50.00'), 'Counted cash.');
        $this->rejected(fn () => $this->service()->submitDraft($this->collector, $draft->id, [$payment->id], $plan['fingerprint']), 'preview');
        $plan = $this->service()->previewDraft($this->collector, $draft->id, [$payment->id]);
        $submitted = $this->service()->submitDraft($this->collector, $draft->id, [$payment->id], $plan['fingerprint']);
        $this->assertSame($draft->number, $submitted->number);
        $this->assertSame('50.00', $submitted->expected_cash);
        $this->assertSame('50.00', $submitted->declared_cash);
        $this->assertSame(RemittanceStatus::SUBMITTED, $submitted->status);
        $this->assertDatabaseCount('remittances', 1);
    }

    public function test_collector_cannot_edit_another_collectors_draft(): void
    {
        $draft = $this->service()->createDraft($this->collector, '2026-06-20', $this->declared());
        $this->expectException(AuthorizationException::class);
        $this->service()->updateDraft(User::factory()->collector()->create(), $draft->id, '2026-06-20', $this->declared('50.00'));
    }

    public function test_treasurer_cannot_submit(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->service()->createDraft($this->treasurer, '2026-06-20', $this->declared());
    }

    public function test_admin_own_collection_requires_documented_override(): void
    {
        $this->bill();
        $payment = $this->record($this->cash(), $this->admin);
        $this->rejected(fn () => $this->service()->preview($this->admin, '2026-06-20', [$payment->id], $this->declared('50.00')), 'reason');
        $row = $this->submit([$payment->id], $this->declared('50.00'), '2026-06-20', $this->admin, 'Admin collected during emergency.');
        $this->assertSame($this->admin->id, $row->collector_id);
        $this->assertDatabaseHas('activity_logs', ['action' => 'REMITTANCE_SUBMITTED', 'reason' => 'Admin collected during emergency.']);
    }

    public function test_admin_can_delete_unlinked_draft_and_number_is_not_reused(): void
    {
        $draft = $this->service()->createDraft($this->collector, '2026-06-20', $this->declared());
        $this->service()->deleteDraft($this->admin, $draft->id, 'Unused duplicate draft.');
        $this->assertDatabaseMissing('remittances', ['id' => $draft->id]);
        $next = $this->service()->createDraft($this->collector, '2026-06-20', $this->declared());
        $this->assertSame('AQ-RMT-202606-00002', $next->number);
    }

    public function test_submitted_header_and_associations_cannot_be_edited_or_deleted(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        $row = $this->submit([$payment->id], $this->declared('50.00'));
        foreach ([
            fn () => $row->fresh()->update(['declared_cash' => '0.00']),
            fn () => $row->fresh()->update(['expected_cash' => '0.00']),
            fn () => $row->fresh()->delete(),
            fn () => $row->paymentLinks()->sole()->update(['included_amount' => '1.00']),
            fn () => $row->paymentLinks()->sole()->delete(),
        ] as $action) {
            try {
                $action();
                $this->fail('Expected immutable remittance evidence.');
            } catch (LogicException) {
                $this->assertTrue(true);
            }
        }
        $this->rejected(fn () => $this->service()->deleteDraft($this->admin, $row->id, 'Attempted deletion.'), 'remittance');
    }

    public function test_duplicate_remittance_payment_link_is_rejected_by_database(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        $row = $this->submit([$payment->id], $this->declared('50.00'));
        $this->expectException(QueryException::class);
        $row->paymentLinks()->create(['payment_id' => $payment->id, 'included_amount' => '50.00']);
    }

    public function test_voided_associations_remain_historical_and_allow_reinclusion(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        $row = $this->submit([$payment->id], $this->declared('50.00'));
        // Authorized void execution is the next review stage; use a complete
        // historical fixture to exercise effective inclusion now.
        $correction = \App\Models\CorrectionRequest::create([
            'number' => 'TEST-COR-001', 'requested_by' => $this->collector->id,
            'entity_type' => 'remittances', 'entity_key' => (string) $row->id,
            'correction_type' => 'REMITTANCE_VOID', 'reason' => 'Duplicate header.',
            'requested_changes' => ['void' => true], 'original_values' => ['number' => $row->number],
        ]);
        $correction->forceFill(['status' => \App\Enums\CorrectionStatus::APPROVED,
            'reviewed_by' => $this->admin->id, 'reviewed_at' => $this->time])->save();
        $correction->forceFill(['status' => \App\Enums\CorrectionStatus::EXECUTED,
            'executed_by' => $this->admin->id, 'executed_at' => $this->time])->save();
        $row->update(['status' => RemittanceStatus::VOIDED, 'correction_request_id' => $correction->id,
            'voided_by' => $this->admin->id, 'voided_at' => $this->time, 'void_reason' => 'Test historical void.']);
        $new = $this->submit([$payment->id], $this->declared('50.00'));
        $this->assertSame($row->id, $new->original_remittance_id);
        $this->assertDatabaseCount('remittance_payments', 2);
        $this->assertSame(Payment::STATUS_RECORDED, $payment->fresh()->status);
    }

    public function test_payment_reversed_before_submission_is_excluded(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        $plan = $this->service()->preview($this->collector, '2026-06-20', [$payment->id], $this->declared('50.00'));
        $request = app(FinancialCorrectionService::class)->requestReversal($this->collector, $payment->id, 'Wrong payment.');
        app(CorrectionService::class)->approve($this->admin, $request->id);
        app(CorrectionService::class)->execute($this->admin, $request->id);
        $this->rejected(fn () => $this->service()->submit($this->collector, '2026-06-20', [$payment->id], $this->declared('50.00'), $plan['fingerprint']), 'payments');
        $this->assertDatabaseCount('remittances', 0);
    }

    public function test_later_reversal_preserves_submitted_expected_amount_and_links(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        $remittance = $this->submit([$payment->id], $this->declared('50.00'));
        $request = app(FinancialCorrectionService::class)->requestReversal($this->collector, $payment->id, 'Wrong payment.');
        app(CorrectionService::class)->approve($this->admin, $request->id);
        app(CorrectionService::class)->execute($this->admin, $request->id);
        $this->assertSame(Payment::STATUS_REVERSED, $payment->fresh()->status);
        $this->assertSame('50.00', $remittance->fresh()->expected_cash);
        $this->assertSame('50.00', $remittance->paymentLinks()->sole()->included_amount);
    }

    public function test_invalid_dates_and_declared_amounts_are_rejected(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        foreach (['2026-06-21', '2026-02-31', '2026-6-20'] as $date) {
            $this->rejected(fn () => $this->service()->preview($this->collector, $date, [$payment->id], $this->declared()), 'collection_date');
        }
        foreach (['-1', '1.001', '1e2', '1000000000000.00'] as $amount) {
            $this->rejected(fn () => $this->service()->preview($this->collector, '2026-06-20', [$payment->id], $this->declared($amount)), 'amount');
        }
        $this->rejected(fn () => $this->service()->preview($this->collector, '2026-06-20', [$payment->id], ['expected_cash' => '50.00']), 'declared');
    }

    public function test_midnight_manila_boundary_uses_local_collection_date(): void
    {
        $this->bill();
        $this->travelTo(CarbonImmutable::parse('2026-06-20 15:59:59', 'UTC'));
        $before = $this->record($this->cash('50.00', '50.00'));
        $this->travelTo(CarbonImmutable::parse('2026-06-20 16:00:00', 'UTC'));
        $after = $this->record($this->cash('50.00', '50.00'));
        $this->assertSame([$before->id], $this->service()->getEligiblePayments($this->collector, '2026-06-20')->pluck('id')->all());
        $this->assertSame([$after->id], $this->service()->getEligiblePayments($this->collector, '2026-06-21')->pluck('id')->all());
    }

    public function test_audit_failure_rolls_back_header_and_links(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        $data = $this->declared('50.00');
        $plan = $this->service()->preview($this->collector, '2026-06-20', [$payment->id], $data);
        $this->mock(AuditService::class, fn ($mock) => $mock->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit unavailable.')));
        try {
            $this->service()->submit($this->collector, '2026-06-20', [$payment->id], $data, $plan['fingerprint']);
            $this->fail('Expected rollback.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Audit unavailable.', $exception->getMessage());
        }
        $this->assertDatabaseCount('remittances', 0);
        $this->assertDatabaseCount('remittance_payments', 0);
        $this->assertCount(1, $this->service()->getEligiblePayments($this->collector, '2026-06-20'));
    }

    public function test_discrepancy_history_is_immutable_after_resolution(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        $row = $this->submit([$payment->id], $this->declared('45.00'));
        $issue = $row->discrepancies()->create([
            'type' => 'SHORTAGE', 'payment_method' => 'CASH', 'expected_amount' => '50.00',
            'actual_amount' => '45.00', 'variance' => '-5.00', 'description' => 'Cash shortage.',
            'identified_by' => $this->treasurer->id, 'identified_at' => $this->time,
        ]);
        $this->assertSame('-5.00', $issue->variance);
        $issue->update(['status' => DiscrepancyStatus::UNDER_REVIEW]);
        $issue->update(['status' => DiscrepancyStatus::RESOLVED, 'resolved_by' => $this->treasurer->id,
            'resolved_at' => $this->time, 'resolution_notes' => 'Documented review.']);
        $this->assertSame(DiscrepancyStatus::RESOLVED, $issue->fresh()->status);
        $this->expectException(LogicException::class);
        $issue->update(['resolution_notes' => 'Overwritten.']);
    }

    public function test_model_rejects_self_verification_and_unapproved_void(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        $row = $this->submit([$payment->id], $this->declared('50.00'));
        foreach ([
            fn () => $row->fresh()->update(['status' => RemittanceStatus::VOIDED]),
            fn () => $row->fresh()->update(['status' => RemittanceStatus::RECONCILED,
                'verified_cash' => '50.00', 'verified_ewallet' => '0.00', 'verified_bank_transfer' => '0.00',
                'verification_details' => [], 'verified_by' => $this->collector->id, 'verified_at' => $this->time]),
        ] as $action) {
            try {
                $action();
                $this->fail('Expected invalid verification transition.');
            } catch (LogicException) {
                $this->assertTrue(true);
            }
        }
        $this->assertSame(RemittanceStatus::SUBMITTED, $row->fresh()->status);
    }
}
