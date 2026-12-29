<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\Payment;
use App\Models\Remittance;
use App\Enums\RemittanceStatus;
use App\Enums\DiscrepancyStatus;
use App\Services\Reconciliation\RemittanceService;
use App\Services\Reconciliation\ReconciliationService;
use App\Services\Reconciliation\RemittanceCorrectionService;
use App\Services\Billing\BillBalanceService;
use App\Services\Billing\FinancialCorrectionService;
use App\Services\CorrectionService;
use Illuminate\Auth\Access\AuthorizationException;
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

class ReconciliationWorkflowIntegrationTest extends TestCase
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

    private function reconciliation(): ReconciliationService
    {
        return app(ReconciliationService::class);
    }

    private function evidence(string $amount = '50.00', string $reference = 'DEMO-REF-001', string $provider = 'Demo Wallet',
        string $source = 'PROVIDER_LEDGER'): array
    {
        return ['provider' => $provider, 'reference' => $reference, 'amount' => $amount,
            'verification_date' => '2026-06-20', 'source' => $source];
    }

    private function cashRemittance(string $declared = '50.00', ?User $actor = null): Remittance
    {
        $this->bill();
        $payment = $this->record($this->cash(), $actor);

        return $this->submit([$payment->id], $this->declared($declared), '2026-06-20', $actor,
            $actor?->isAdmin() ? 'Authorized collection override.' : null);
    }

    private function shortageRemittance(): Remittance
    {
        $row = $this->cashRemittance();
        return $this->reconciliation()->verify($this->treasurer, $row->id, '40.00', []);
    }

    private function reversePayment(Payment $payment): void
    {
        $request = app(FinancialCorrectionService::class)->requestReversal($this->collector, $payment->id, 'Incorrect original payment.');
        app(CorrectionService::class)->approve($this->admin, $request->id);
        app(CorrectionService::class)->execute($this->admin, $request->id);
    }

    public function test_matching_cash_remittance_reconciles_and_preserves_original_evidence(): void
    {
        $row = $this->cashRemittance();
        $before = $row->paymentLinks()->sole()->payment;
        $row = $this->reconciliation()->beginReview($this->treasurer, $row->id);
        $this->assertSame(RemittanceStatus::UNDER_REVIEW, $row->status);
        $row = $this->reconciliation()->verify($this->treasurer, $row->id, '50.00', []);
        $this->assertSame(RemittanceStatus::RECONCILED, $row->status);
        $this->assertSame('50.00', $row->verified_cash);
        $this->assertSame('0.00', $row->variances()['net_variance']);
        $this->assertSame($this->treasurer->id, $row->verified_by);
        $this->assertSame($before->amount, $before->fresh()->amount);
        $this->assertDatabaseCount('reconciliation_discrepancies', 0);
        $this->assertDatabaseHas('activity_logs', ['action' => 'REMITTANCE_VERIFIED', 'entity_key' => (string) $row->id]);
    }

    public function test_cash_and_confirmed_noncash_are_verified_independently(): void
    {
        $this->bill();
        $cash = $this->record($this->cash('50.00'));
        $wallet = $this->record($this->noncash());
        $bank = $this->record(['method' => Payment::METHOD_BANK_TRANSFER, 'amount' => '50.00',
            'payment_provider' => 'Demo Bank', 'external_reference' => 'BANK-001']);
        $row = $this->submit([$cash->id, $wallet->id, $bank->id], $this->declared('50.00', '50.00', '50.00'));
        $row = $this->reconciliation()->verify($this->treasurer, $row->id, '50.00', [
            'ewallet' => [$this->evidence()],
            'bank_transfer' => [$this->evidence('50.00', 'BANK-001', 'Demo Bank', 'BANK_STATEMENT')],
        ]);
        $this->assertSame(RemittanceStatus::RECONCILED, $row->status);
        $this->assertSame('50.00', $row->verified_ewallet);
        $this->assertSame('50.00', $row->verified_bank_transfer);
        $this->assertSame($this->treasurer->id, $row->verification_details['ewallet'][0]['verifier_id']);
        $this->assertSame($wallet->id, $row->verification_details['ewallet'][0]['payment_id']);
        $this->assertSame($bank->id, $row->verification_details['bank_transfer'][0]['payment_id']);
        $this->assertTrue($row->variances()['all_amounts_match']);
    }

    public function test_offsetting_channel_variances_do_not_reconcile(): void
    {
        $this->bill();
        $cash = $this->record($this->cash());
        $wallet = $this->record($this->noncash());
        $row = $this->submit([$cash->id, $wallet->id], $this->declared('50.00', '50.00'));
        $row = $this->reconciliation()->verify($this->treasurer, $row->id, '40.00', ['ewallet' => [$this->evidence('60.00')]]);
        $this->assertSame('0.00', $row->variances()['net_variance']);
        $this->assertFalse($row->variances()['all_amounts_match']);
        $this->assertSame(RemittanceStatus::DISCREPANCY, $row->status);
        $this->assertDatabaseHas('reconciliation_discrepancies', ['remittance_id' => $row->id, 'type' => 'SHORTAGE', 'payment_method' => 'CASH']);
        $this->assertDatabaseHas('reconciliation_discrepancies', ['remittance_id' => $row->id, 'type' => 'OVERAGE', 'payment_method' => 'EWALLET']);
    }

    public function test_unconfirmed_noncash_is_not_counted_even_if_declared(): void
    {
        $this->bill();
        $wallet = $this->record($this->noncash());
        $row = $this->submit([$wallet->id], $this->declared('0.00', '50.00'));
        $row = $this->reconciliation()->verify($this->treasurer, $row->id, '0.00', []);
        $this->assertSame('0.00', $row->verified_ewallet);
        $this->assertSame('50.00', $row->declared_ewallet);
        $this->assertSame(RemittanceStatus::DISCREPANCY, $row->status);
        $this->assertDatabaseHas('reconciliation_discrepancies', ['type' => 'UNVERIFIED_NONCASH', 'payment_method' => 'EWALLET']);
    }

    public function test_screenshot_only_and_injected_evidence_fields_are_rejected(): void
    {
        $this->bill();
        $wallet = $this->record($this->noncash());
        $row = $this->submit([$wallet->id], $this->declared('0.00', '50.00'));
        foreach ([$this->evidence(source: 'SCREENSHOT'), [...$this->evidence(), 'verifier_id' => $this->collector->id],
            [...$this->evidence(), 'bank_account' => 'not allowed'], [...$this->evidence(), 'verification_date' => '2026-06-21']] as $entry) {
            $this->rejected(fn () => $this->reconciliation()->verify($this->treasurer, $row->id, '0.00', ['ewallet' => [$entry]]), 'evidence');
        }
        $this->assertSame(RemittanceStatus::SUBMITTED, $row->fresh()->status);
    }

    public function test_duplicate_provider_reference_in_same_review_is_rejected(): void
    {
        $this->bill();
        $wallet = $this->record($this->noncash());
        $row = $this->submit([$wallet->id], $this->declared('0.00', '50.00'));
        $this->rejected(fn () => $this->reconciliation()->verify($this->treasurer, $row->id, '0.00',
            ['ewallet' => [$this->evidence(), $this->evidence()]]), 'evidence');
        $this->assertDatabaseCount('reconciliation_discrepancies', 0);
    }

    public function test_reference_from_another_remittance_cannot_be_counted(): void
    {
        $this->bill();
        $wallet = $this->record($this->noncash());
        $cash = $this->record($this->cash());
        $first = $this->submit([$wallet->id], $this->declared('0.00', '50.00'));
        $second = $this->submit([$cash->id], $this->declared('50.00'));
        $this->rejected(fn () => $this->reconciliation()->verify($this->treasurer, $second->id, '50.00', ['ewallet' => [$this->evidence()]]), 'evidence');
        $this->reconciliation()->verify($this->treasurer, $first->id, '0.00', ['ewallet' => [$this->evidence()]]);
        $this->rejected(fn () => $this->reconciliation()->verify($this->treasurer, $second->id, '50.00', ['ewallet' => [$this->evidence()]]), 'evidence');
    }

    public function test_same_total_with_wrong_reference_has_discrepancy(): void
    {
        $this->bill();
        $wallet = $this->record($this->noncash());
        $row = $this->submit([$wallet->id], $this->declared('0.00', '50.00'));
        $row = $this->reconciliation()->verify($this->treasurer, $row->id, '0.00', ['ewallet' => [$this->evidence(reference: 'UNMATCHED-REF')]]);
        $this->assertSame(RemittanceStatus::DISCREPANCY, $row->status);
        $this->assertTrue($row->variances()['all_amounts_match']);
        $this->assertSame(2, $row->discrepancies()->count());
    }

    public function test_collector_cannot_verify(): void
    {
        $row = $this->cashRemittance();
        $this->expectException(AuthorizationException::class);
        $this->reconciliation()->verify($this->collector, $row->id, '50.00', []);
    }

    public function test_admin_cannot_verify_own_collection_even_with_override(): void
    {
        $row = $this->cashRemittance(actor: $this->admin);
        $this->expectException(AuthorizationException::class);
        $this->reconciliation()->verify($this->admin, $row->id, '50.00', [], 'Attempted override.');
    }

    public function test_admin_independent_override_requires_reason(): void
    {
        $row = $this->cashRemittance();
        $this->rejected(fn () => $this->reconciliation()->verify($this->admin, $row->id, '50.00', []), 'reason');
        $row = $this->reconciliation()->verify($this->admin, $row->id, '50.00', [], 'Treasurer unavailable; authorized independent review.');
        $this->assertSame(RemittanceStatus::RECONCILED, $row->status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'REMITTANCE_VERIFIED', 'reason' => 'Treasurer unavailable; authorized independent review.']);
    }

    public function test_verification_cannot_be_repeated_or_overwritten(): void
    {
        $row = $this->cashRemittance();
        $this->reconciliation()->verify($this->treasurer, $row->id, '50.00', []);
        $this->rejected(fn () => $this->reconciliation()->verify($this->treasurer, $row->id, '40.00', []), 'remittance');
        $this->assertSame('50.00', $row->fresh()->verified_cash);
    }

    public function test_shortage_does_not_restore_customer_debt(): void
    {
        $row = $this->cashRemittance();
        $payment = $row->paymentLinks()->sole()->payment;
        $billId = $payment->allocations()->sole()->bill_id;
        $before = app(BillBalanceService::class)->calculate($billId);
        $this->reconciliation()->verify($this->treasurer, $row->id, '40.00', []);
        $after = app(BillBalanceService::class)->calculate($billId);
        $this->assertSame($before['outstanding_balance'], $after['outstanding_balance']);
        $this->assertSame(Payment::STATUS_RECORDED, $payment->fresh()->status);
    }

    public function test_collector_explanation_and_treasurer_review_are_audited(): void
    {
        $row = $this->shortageRemittance();
        $issue = $row->discrepancies()->sole();
        $this->reconciliation()->explain($this->collector, $issue->id, 'Cash count was short.');
        $issue = $this->reconciliation()->reviewDiscrepancy($this->treasurer, $issue->id, 'Reviewed count and handover record.');
        $this->assertSame(DiscrepancyStatus::UNDER_REVIEW, $issue->status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'DISCREPANCY_EXPLAINED', 'entity_key' => (string) $issue->id, 'reason' => 'Cash count was short.']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'DISCREPANCY_REVIEWED', 'entity_key' => (string) $issue->id]);
    }

    public function test_other_collector_cannot_explain_discrepancy(): void
    {
        $row = $this->shortageRemittance();
        $this->expectException(AuthorizationException::class);
        $this->reconciliation()->explain(User::factory()->collector()->create(), $row->discrepancies()->sole()->id, 'Not my collection.');
    }

    public function test_documented_resolution_preserves_variance_and_closes_header(): void
    {
        $row = $this->shortageRemittance();
        $issue = $row->discrepancies()->sole();
        $this->rejected(fn () => $this->reconciliation()->resolve($this->treasurer, $issue->id, 'Reviewed.', ''), 'reason');
        $issue = $this->reconciliation()->resolve($this->treasurer, $issue->id, 'Shortage handled under documented accountability process.', 'Handover review H-001');
        $this->assertSame(DiscrepancyStatus::RESOLVED, $issue->status);
        $this->assertSame('-10.00', $issue->variance);
        $this->assertSame(RemittanceStatus::RECONCILED, $row->fresh()->status);
        $this->assertSame('40.00', $row->fresh()->verified_cash);
        $this->assertSame('-10.00', $row->fresh()->variances()['net_variance']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'DISCREPANCY_RESOLVED', 'entity_key' => (string) $issue->id]);
        $this->rejected(fn () => $this->reconciliation()->resolve($this->treasurer, $issue->id, 'Again.', 'Review'), 'discrepancy');
    }

    public function test_all_discrepancies_must_be_resolved_before_closing_remittance(): void
    {
        $this->bill();
        $wallet = $this->record($this->noncash());
        $row = $this->submit([$wallet->id], $this->declared('0.00', '50.00'));
        $row = $this->reconciliation()->verify($this->treasurer, $row->id, '0.00', []);
        $issues = $row->discrepancies;
        $this->assertCount(2, $issues);
        $this->reconciliation()->resolve($this->treasurer, $issues[0]->id, 'Documented monetary disposition.', 'Review R-01');
        $this->assertSame(RemittanceStatus::DISCREPANCY, $row->fresh()->status);
        $this->reconciliation()->resolve($this->treasurer, $issues[1]->id, 'Documented provider confirmation follow-up.', 'Provider statement R-02');
        $this->assertSame(RemittanceStatus::RECONCILED, $row->fresh()->status);
    }

    public function test_reversal_before_verification_creates_incorrect_record_discrepancy(): void
    {
        $row = $this->cashRemittance();
        $this->reversePayment($row->paymentLinks()->sole()->payment);
        $row = $this->reconciliation()->verify($this->treasurer, $row->id, '50.00', []);
        $this->assertSame(RemittanceStatus::DISCREPANCY, $row->status);
        $this->assertDatabaseHas('reconciliation_discrepancies', ['remittance_id' => $row->id, 'type' => 'INCORRECT_RECORD']);
        $this->assertSame('50.00', $row->expected_cash);
    }

    public function test_reversal_after_verification_reopens_without_overwriting_verification(): void
    {
        $row = $this->cashRemittance();
        $row = $this->reconciliation()->verify($this->treasurer, $row->id, '50.00', []);
        $payment = $row->paymentLinks()->sole()->payment;
        $this->reversePayment($payment);
        $this->assertSame(RemittanceStatus::DISCREPANCY, $row->fresh()->status);
        $this->assertSame('50.00', $row->fresh()->verified_cash);
        $issue = $row->discrepancies()->sole();
        $correctionId = $payment->reversal()->sole()->correction_request_id;
        $resolved = $this->reconciliation()->resolve($this->treasurer, $issue->id, 'Reversal reviewed and documented.', 'Reversal record', $correctionId);
        $this->assertSame($correctionId, $resolved->correction_request_id);
        $this->assertSame(RemittanceStatus::RECONCILED, $row->fresh()->status);
    }

    public function test_pending_correction_cannot_be_linked_as_resolution(): void
    {
        $row = $this->shortageRemittance();
        $payment = $row->paymentLinks()->sole()->payment;
        $request = app(FinancialCorrectionService::class)->requestReversal($this->collector, $payment->id, 'Incorrect payment.');
        $this->rejected(fn () => $this->reconciliation()->resolve($this->treasurer, $row->discrepancies()->sole()->id,
            'Reviewed.', 'Reference', $request->id), 'correction');
    }

    public function test_void_requires_approved_request_and_preserves_payment_and_links(): void
    {
        $row = $this->cashRemittance();
        $payment = $row->paymentLinks()->sole()->payment;
        $request = app(RemittanceCorrectionService::class)->requestVoid($this->collector, $row->id, 'Duplicate remittance submission.');
        $this->rejected(fn () => app(CorrectionService::class)->execute($this->admin, $request->id), 'status');
        app(CorrectionService::class)->approve($this->admin, $request->id);
        $this->assertTrue(app(CorrectionService::class)->execute($this->admin, $request->id)->isExecuted());
        $this->assertSame(RemittanceStatus::VOIDED, $row->fresh()->status);
        $this->assertSame(Payment::STATUS_RECORDED, $payment->fresh()->status);
        $this->assertDatabaseCount('remittance_payments', 1);
        $replacement = $this->submit([$payment->id], $this->declared('50.00'));
        $this->assertSame($row->id, $replacement->original_remittance_id);
        $this->assertDatabaseCount('remittance_payments', 2);
    }

    public function test_void_request_becomes_stale_after_verification(): void
    {
        $row = $this->cashRemittance();
        $request = app(RemittanceCorrectionService::class)->requestVoid($this->collector, $row->id, 'Incorrect handoff.');
        app(CorrectionService::class)->approve($this->admin, $request->id);
        $this->reconciliation()->verify($this->treasurer, $row->id, '50.00', []);
        $this->rejected(fn () => app(CorrectionService::class)->execute($this->admin, $request->id), 'correction');
        $this->assertSame(RemittanceStatus::RECONCILED, $row->fresh()->status);
    }

    public function test_other_collector_cannot_request_void(): void
    {
        $row = $this->cashRemittance();
        $this->expectException(AuthorizationException::class);
        app(RemittanceCorrectionService::class)->requestVoid(User::factory()->collector()->create(), $row->id, 'Not my remittance.');
    }

    public function test_admin_cannot_execute_void_of_own_collection(): void
    {
        $row = $this->cashRemittance(actor: $this->admin);
        $request = app(RemittanceCorrectionService::class)->requestVoid($this->treasurer, $row->id, 'Incorrect handoff.');
        try {
            app(CorrectionService::class)->approve($this->admin, $request->id);
            $this->fail('Expected independent approval.');
        } catch (AuthorizationException) {
            $this->assertTrue($request->fresh()->isPending());
        }
        app(CorrectionService::class)->approve(User::factory()->admin()->create(), $request->id);
        $this->rejected(fn () => app(CorrectionService::class)->execute($this->admin, $request->id), 'status');
    }

    public function test_verification_audit_failure_rolls_back_discrepancies_and_header(): void
    {
        $row = $this->cashRemittance();
        $this->mock(AuditService::class, fn ($mock) => $mock->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit unavailable.')));
        try {
            $this->reconciliation()->verify($this->treasurer, $row->id, '40.00', []);
            $this->fail('Expected rollback.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Audit unavailable.', $exception->getMessage());
        }
        $this->assertSame(RemittanceStatus::SUBMITTED, $row->fresh()->status);
        $this->assertNull($row->fresh()->verified_cash);
        $this->assertDatabaseCount('reconciliation_discrepancies', 0);
    }

    public function test_workspace_previews_submits_and_verifies_cash_remittance(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        $input = ['collection_date'=>'2026-06-20','payment_ids'=>[$payment->id],'declared'=>$this->declared('50.00')];
        $this->actingAs($this->collector)->get(route('remittances.index',['collection_date'=>'2026-06-20']))
            ->assertOk()->assertSee($payment->number);
        $preview = $this->post(route('remittances.preview'),$input)->assertOk()->assertViewIs('reconciliation.confirm');
        $this->assertDatabaseCount('remittances',0);
        $this->post(route('remittances.submit'),$input + ['fingerprint'=>$preview->viewData('plan')['fingerprint']])->assertRedirect();
        $row = Remittance::query()->sole();
        $this->assertSame(RemittanceStatus::SUBMITTED,$row->status);
        $this->get(route('remittances.show',$row))->assertOk()->assertSee($payment->number);
        $this->actingAs($this->treasurer)->get(route('remittances.index'))->assertOk()->assertSee($row->number);
        $this->post(route('remittances.begin',$row))->assertRedirect();
        $this->assertSame(RemittanceStatus::UNDER_REVIEW,$row->fresh()->status);
        $this->post(route('remittances.verify',$row),['cash_count'=>'50.00'])->assertRedirect();
        $this->assertSame(RemittanceStatus::RECONCILED,$row->fresh()->status);
        $this->get(route('remittances.show',$row))->assertOk()->assertSee('RECONCILED');
    }

    public function test_workspace_draft_preview_rejects_stale_declaration(): void
    {
        $this->bill();
        $payment = $this->record($this->cash());
        $input = ['collection_date'=>'2026-06-20','declared'=>$this->declared('50.00')];
        $this->actingAs($this->collector)->post(route('remittances.drafts.store'),$input)->assertRedirect();
        $draft = Remittance::query()->sole();
        $this->get(route('remittances.index',['draft_id'=>$draft->id]))->assertOk()->assertSee($draft->number);
        $payload = $input + ['draft_id'=>$draft->id,'payment_ids'=>[$payment->id]];
        $preview = $this->post(route('remittances.preview'),$payload)->assertOk();
        $this->patch(route('remittances.drafts.update',$draft),['collection_date'=>'2026-06-20','declared'=>$this->declared('40.00')])->assertRedirect();
        $this->post(route('remittances.submit'),$payload + ['fingerprint'=>$preview->viewData('plan')['fingerprint']])->assertSessionHasErrors('preview');
        $this->assertSame(RemittanceStatus::DRAFT,$draft->fresh()->status);
        $this->assertDatabaseCount('remittance_payments',0);
    }

    public function test_workspace_independently_confirms_noncash_evidence(): void
    {
        $this->bill();
        $payment = $this->record($this->noncash());
        $row = $this->submit([$payment->id],$this->declared('0.00','50.00'));
        $this->actingAs($this->treasurer)->get(route('remittances.show',$row))->assertOk()->assertSee('Add Confirmed Transaction');
        $this->post(route('remittances.verify',$row),['cash_count'=>'0.00','evidence'=>['ewallet'=>[$this->evidence()]]])->assertRedirect();
        $this->assertSame(RemittanceStatus::RECONCILED,$row->fresh()->status);
        $this->get(route('remittances.show',$row))->assertOk()->assertSee('PROVIDER_LEDGER')->assertSee($payment->external_reference);
    }

    public function test_workspace_blocks_other_collector_and_self_verification(): void
    {
        $row = $this->cashRemittance();
        $other = User::factory()->collector()->create();
        $this->actingAs($other)->get(route('remittances.show',$row))->assertForbidden();
        $this->get(route('remittances.index',['tab'=>'history']))->assertOk()->assertDontSee($row->number);
        $this->actingAs($this->collector)->post(route('remittances.verify',$row),['cash_count'=>'50.00'])->assertForbidden();
        $payment = $this->record($this->cash(),$this->admin);
        $adminRow = $this->submit([$payment->id],$this->declared('50.00'),'2026-06-20',$this->admin,'Documented collection override.');
        $this->actingAs($this->admin)->post(route('remittances.verify',$adminRow),['cash_count'=>'50.00','override_reason'=>'Documented override.'])->assertForbidden();
    }

    public function test_workspace_explanation_and_resolution_preserve_verified_totals(): void
    {
        $row = $this->shortageRemittance();
        $issue = $row->discrepancies()->sole();
        $this->actingAs($this->collector)->post(route('remittances.discrepancies.action',$issue),['action'=>'explain','notes'=>'Count was short by ten pesos.'])->assertRedirect();
        $this->get(route('remittances.show',$row))->assertOk()->assertSee('Count was short by ten pesos.');
        $this->actingAs($this->treasurer)->post(route('remittances.discrepancies.action',$issue),['action'=>'review','notes'=>'Reviewed cash count and records.'])->assertRedirect();
        $this->post(route('remittances.discrepancies.action',$issue),['action'=>'resolve','notes'=>'Documented shortage for investigation closure.','evidence_reference'=>'INCIDENT-2026-001'])->assertRedirect();
        $this->assertSame(RemittanceStatus::RECONCILED,$row->fresh()->status);
        $this->assertSame('40.00',$row->fresh()->verified_cash);
        $this->get(route('remittances.show',$row))->assertOk()->assertSee('INCIDENT-2026-001');
    }
}
