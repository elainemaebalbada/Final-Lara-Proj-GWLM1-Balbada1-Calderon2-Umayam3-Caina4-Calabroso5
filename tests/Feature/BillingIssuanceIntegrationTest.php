<?php

namespace Tests\Feature;

use App\Enums\ReadingStatus;
use App\Models\ActivityLog;
use App\Models\Bill;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\MeterReading;
use App\Models\ServiceConnection;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WaterRate;
use App\Services\AuditService;
use App\Services\Billing\BillingService;
use App\Services\ClassificationHistoryService;
use App\Services\MeterReadingService;
use Carbon\CarbonImmutable;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BillingIssuanceIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $treasurer;
    private ConcessionaireClassification $classification;
    private WaterRate $tariff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00:00', 'Asia/Manila'));
        $this->seed(SystemSettingSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->treasurer = User::factory()->treasurer()->create();
        $this->classification = ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'status' => 'ACTIVE',
            'created_by' => $this->admin->id,
        ]);
        $this->tariff = WaterRate::create([
            'classification_id' => $this->classification->id,
            'name' => 'Residential Test Tariff',
            'version' => 1,
            'effective_from' => '2026-01-01',
            'status' => WaterRate::STATUS_ACTIVE,
            'created_by' => $this->admin->id,
            'activated_by' => $this->admin->id,
            'activated_at' => CarbonImmutable::parse('2026-01-01', 'UTC'),
        ]);
        $this->tariff->tiers()->createMany([
            ['tier_order' => 1, 'lower_bound' => '0.000', 'upper_bound' => '10.000', 'rate_per_m3' => '15.0000'],
            ['tier_order' => 2, 'lower_bound' => '10.000', 'upper_bound' => null, 'rate_per_m3' => '20.0000'],
        ]);
    }

    private function makeReading(string $meterNumber = '00012345', string $installation = '2026-06-01', array $overrides = []): MeterReading
    {
        $connection = ServiceConnection::create([
            'connection_number' => 'SC-'.$meterNumber,
            'service_address' => 'Fictional Street',
            'barangay' => 'Sample',
            'connection_date' => $installation,
            'status' => 'ACTIVE',
            'registered_by' => $this->admin->id,
            'current_ownership_version' => 1,
        ]);
        $meter = Concessionaire::create([
            'meter_number' => $meterNumber,
            'service_connection_id' => $connection->id,
            'classification_id' => $this->classification->id,
            'first_name' => 'Sample',
            'last_name' => 'Customer',
            'installation_date' => $installation,
            'initial_reading' => '0.000',
            'status' => 'ACTIVE',
            'registered_by' => $this->admin->id,
        ]);
        app(ClassificationHistoryService::class)->recordInitialAssignment($meter, $this->admin);

        return MeterReading::create([
            'meter_number' => $meterNumber,
            'billing_period' => '2026-06-01',
            'reading_type' => 'REGULAR',
            'previous_reading' => '0.000',
            'current_reading' => '18.525',
            'consumption' => '18.525',
            'reading_date' => '2026-06-10',
            'status' => 'SUBMITTED',
            'is_abnormal' => false,
            'recorded_by' => $this->admin->id,
            ...$overrides,
        ]);
    }

    private function preview(MeterReading $reading, ?User $actor = null): array
    {
        $result = app(BillingService::class)->preview(
            $actor ?? $this->treasurer,
            $reading->billing_period->format('Y-m-d'),
            $reading->concessionaire->service_connection_id,
        );

        $this->assertCount(1, $result['eligible'], json_encode($result['excluded']));
        $this->assertSame([], $result['excluded']);

        return $result['eligible'][0];
    }

    private function issue(MeterReading $reading, ?User $actor = null, ?string $reason = null): Bill
    {
        $actor ??= $this->treasurer;
        $preview = $this->preview($reading, $actor);

        return app(BillingService::class)->generate($actor, $reading->id, $preview['fingerprint'], $reason);
    }

    public function test_preview_calculates_exact_progressive_charge_without_writes(): void
    {
        $reading = $this->makeReading();
        $preview = $this->preview($reading);
        $this->assertSame('320.50', $preview['total_amount']);
        $this->assertSame('18.525', $preview['consumption']);
        $this->assertSame('2026-06-30', $preview['due_date']);
        $this->assertDatabaseCount('bills', 0);
        $this->assertDatabaseCount('bill_rate_details', 0);
        $this->assertSame(ReadingStatus::SUBMITTED, $reading->fresh()->status);
    }

    public function test_issue_persists_bill_details_coverage_reading_and_audit_atomically(): void
    {
        $reading = $this->makeReading();
        $bill = $this->issue($reading);
        $this->assertSame('AQ-BIL-202606-00001', $bill->number);
        $this->assertSame('ISSUED', $bill->issue_status);
        $this->assertSame('320.50', $bill->total_amount);
        $this->assertSame('320.5000000', $bill->unrounded_amount);
        $this->assertSame('0.0000000', $bill->rounding_adjustment);
        $this->assertSame('Sample Customer', $bill->owner_snapshot['full_name']);
        $this->assertSame($bill->number, $bill->presentation_snapshot['number']);
        $this->assertCount(2, $bill->rateDetails);
        $this->assertSame('10.000', $bill->rateDetails[0]->quantity);
        $this->assertSame('8.525', $bill->rateDetails[1]->quantity);
        $this->assertSame($reading->id, $bill->readingLinks->sole()->meter_reading_id);
        $this->assertSame('FULL_PERIOD', $bill->periods->sole()->coverage_type);
        $this->assertSame(ReadingStatus::BILLED, $reading->fresh()->status);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'BILL_ISSUED',
            'entity_type' => 'bills',
            'entity_key' => (string) $bill->id,
            'user_id' => $this->treasurer->id,
        ]);
    }

    public function test_zero_consumption_is_billable_without_minimum_fee(): void
    {
        $reading = $this->makeReading(overrides: ['current_reading' => '0.000', 'consumption' => '0.000']);
        $bill = $this->issue($reading);
        $this->assertSame('0.00', $bill->total_amount);
        $this->assertCount(0, $bill->rateDetails);
        $this->assertSame('0.000', $bill->readingLinks->sole()->included_consumption);
    }

    public function test_first_installation_midmonth_preserves_partial_coverage(): void
    {
        $reading = $this->makeReading(installation: '2026-06-05');
        $bill = $this->issue($reading);
        $this->assertSame('PARTIAL_SEGMENT', $bill->periods->sole()->coverage_type);
        $this->assertSame('2026-06-05', $bill->periods->sole()->coverage_start->setTimezone('Asia/Manila')->toDateString());
    }

    public function test_prior_consecutive_regular_observation_is_accepted(): void
    {
        $reading = $this->makeReading(installation: '2026-05-01', overrides: [
            'previous_reading' => '5.000', 'current_reading' => '23.525',
        ]);
        $previous = MeterReading::create([
            'meter_number' => $reading->meter_number, 'billing_period' => '2026-05-01',
            'reading_type' => 'REGULAR', 'previous_reading' => '0.000',
            'current_reading' => '5.000', 'consumption' => '5.000', 'reading_date' => '2026-05-10',
            'status' => 'SUBMITTED', 'is_abnormal' => false, 'recorded_by' => $this->admin->id,
        ]);
        $reading->update(['previous_reading_id' => $previous->id]);
        $this->assertSame('320.50', $this->issue($reading)->total_amount);
        $this->assertSame(ReadingStatus::SUBMITTED, $previous->fresh()->status);
    }

    public function test_initial_installation_baseline_supports_proven_catch_up(): void
    {
        $reading = $this->makeReading(installation: '2026-05-01', overrides: [
            'current_reading' => '40.000', 'consumption' => '40.000',
        ]);
        $preview = $this->preview($reading);
        $this->assertSame('CATCH_UP', $preview['bill_type']);
        $this->assertSame(['2026-05-01', '2026-06-01'], $preview['covered_periods']);
        $this->assertSame('700.00', $preview['total_amount']);
        $bill = $this->issue($reading);

        $this->assertSame('CATCH_UP', $bill->bill_type);
        $this->assertSame('700.00', $bill->total_amount);
        $this->assertSame('40.000', $bill->consumption);
        $this->assertSame('20.000', $bill->rateDetails[0]->upper_bound);
        $this->assertSame('20.000', $bill->rateDetails[0]->quantity);
        $this->assertSame('20.000', $bill->rateDetails[1]->quantity);
        $this->assertSame(['2026-05-01', '2026-06-01'], $bill->periods->map(
            fn ($segment) => $segment->billing_period->format('Y-m-d')
        )->all());
        $this->assertSame('2026-05-01', $bill->periods[0]->coverage_start->setTimezone('Asia/Manila')->toDateString());
        $this->assertSame('2026-06-01', $bill->periods[0]->coverage_end->setTimezone('Asia/Manila')->toDateString());
        $this->assertSame('2026-07-01', $bill->periods[1]->coverage_end->setTimezone('Asia/Manila')->toDateString());
        $this->assertSame('40.000', $bill->readingLinks->sole()->included_consumption);
        $this->assertSame($reading->id, $bill->readingLinks->sole()->meter_reading_id);
        $this->assertSame(['2026-05-01', '2026-06-01'], $bill->presentation_snapshot['covered_periods']);
        $this->assertDatabaseCount('meter_readings', 1);
        $this->assertDatabaseCount('bill_periods', 2);
        $this->assertSame(ReadingStatus::BILLED, $reading->fresh()->status);
    }

    public function test_catch_up_starts_after_a_valid_preceding_regular_period(): void
    {
        $reading = $this->makeReading(installation: '2026-04-01', overrides: [
            'previous_reading' => '5.000', 'current_reading' => '45.000', 'consumption' => '40.000',
        ]);
        $previous = MeterReading::create([
            'meter_number' => $reading->meter_number, 'billing_period' => '2026-04-01',
            'reading_type' => 'REGULAR', 'previous_reading' => '0.000',
            'current_reading' => '5.000', 'consumption' => '5.000', 'reading_date' => '2026-04-10',
            'status' => 'SUBMITTED', 'is_abnormal' => false, 'recorded_by' => $this->admin->id,
        ]);
        $reading->update(['previous_reading_id' => $previous->id]);

        $bill = $this->issue($reading);
        $this->assertSame('700.00', $bill->total_amount);
        $this->assertCount(2, $bill->periods);
        $this->assertSame('2026-05-01', $bill->periods[0]->billing_period->format('Y-m-d'));
        $this->assertSame($reading->id, $bill->readingLinks->sole()->meter_reading_id);
        $this->assertSame(ReadingStatus::SUBMITTED, $previous->fresh()->status);
    }

    public function test_catch_up_preserves_partial_first_installation_month(): void
    {
        $bill = $this->issue($this->makeReading(installation: '2026-05-15'));
        $this->assertSame('CATCH_UP', $bill->bill_type);
        $this->assertSame('277.88', $bill->total_amount);
        $this->assertSame('PARTIAL_SEGMENT', $bill->periods[0]->coverage_type);
        $this->assertSame('2026-05-15', $bill->periods[0]->coverage_start->setTimezone('Asia/Manila')->toDateString());
        $this->assertSame('FULL_PERIOD', $bill->periods[1]->coverage_type);
    }

    public function test_catch_up_with_a_recorded_initial_observation_is_supported(): void
    {
        $reading = $this->makeReading(installation: '2026-05-01');
        $initial = MeterReading::create([
            'meter_number' => $reading->meter_number, 'billing_period' => null,
            'reading_type' => 'INITIAL', 'current_reading' => '0.000',
            'reading_date' => '2026-05-01', 'status' => 'SUBMITTED',
            'is_abnormal' => false, 'recorded_by' => $this->admin->id,
        ]);
        $reading->update(['previous_reading_id' => $initial->id]);
        $bill = $this->issue($reading);
        $this->assertSame('CATCH_UP', $bill->bill_type);
        $this->assertSame('277.88', $bill->total_amount);
        $this->assertSame($reading->id, $bill->readingLinks->sole()->meter_reading_id);
        $this->assertSame(ReadingStatus::SUBMITTED, $initial->fresh()->status);
    }

    public function test_real_meter_reader_workflow_can_submit_and_issue_catch_up(): void
    {
        $fixture = $this->makeReading(installation: '2026-05-01');
        $meterNumber = $fixture->meter_number;
        $fixture->delete();
        $reader = User::factory()->meterReader()->create();
        $service = app(MeterReadingService::class);
        $draft = $service->createDraft([
            'meter_number' => $meterNumber, 'billing_period' => '2026-06-01',
            'reading_date' => '2026-06-10', 'current_reading' => '40.000',
        ], $reader);
        $submitted = $service->submit($draft, $reader);
        $this->assertSame(ReadingStatus::SUBMITTED, $submitted->status);
        $this->assertSame('40.000', $submitted->consumption);
        $this->assertSame('700.00', $this->issue($submitted)->total_amount);
    }

    public function test_flagged_catch_up_is_not_automatically_cleared_or_issued(): void
    {
        $reading = $this->makeReading(installation: '2026-05-01', overrides: [
            'status' => 'FLAGGED', 'is_abnormal' => true,
        ]);
        $result = app(BillingService::class)->preview($this->treasurer, '2026-06-01');
        $this->assertSame([], $result['eligible']);
        $this->assertSame($reading->id, $result['excluded'][0]['reading_id']);
        $this->assertDatabaseCount('bills', 0);
        $this->assertSame(ReadingStatus::FLAGGED, $reading->fresh()->status);
    }

    public function test_catch_up_with_changed_classification_requires_review(): void
    {
        $reading = $this->makeReading(installation: '2026-05-01');
        $newClass = ConcessionaireClassification::create([
            'code' => 'COM', 'name' => 'Commercial', 'status' => 'ACTIVE',
            'created_by' => $this->admin->id,
        ]);
        app(ClassificationHistoryService::class)->recordChange([
            'meter_number' => $reading->meter_number,
            'previous_classification_id' => $this->classification->id,
            'new_classification_id' => $newClass->id,
            'effective_period' => '2026-06-01',
            'reason' => 'Approved classification change.',
            'authorized_by' => $this->admin->id,
        ]);
        $this->assertCatchUpExcluded($reading, 'Classification changed');
    }

    public function test_catch_up_with_changed_tariff_version_requires_review_even_at_identical_rates(): void
    {
        $reading = $this->makeReading(installation: '2026-05-01');
        $this->tariff->update(['status' => WaterRate::STATUS_SUPERSEDED, 'effective_until' => '2026-06-01']);
        $newRate = WaterRate::create([
            'classification_id' => $this->classification->id,
            'name' => 'Second Residential Tariff', 'version' => 2,
            'effective_from' => '2026-06-01', 'status' => WaterRate::STATUS_ACTIVE,
            'created_by' => $this->admin->id, 'activated_by' => $this->admin->id,
            'activated_at' => CarbonImmutable::parse('2026-06-01', 'UTC'),
        ]);
        $newRate->tiers()->createMany($this->tariff->tiers->map(
            fn ($tier) => $tier->only(['tier_order', 'lower_bound', 'upper_bound', 'rate_per_m3'])
        )->all());
        $this->assertCatchUpExcluded($reading, 'Tariff version changed');
    }

    public function test_catch_up_without_an_effective_tariff_in_an_earlier_month_is_excluded(): void
    {
        $reading = $this->makeReading(installation: '2026-05-01');
        $this->tariff->update(['effective_from' => '2026-06-01']);
        $this->assertCatchUpExcluded($reading, 'No effective tariff');
    }

    public function test_unactivated_scheduled_tariff_in_missed_month_blocks_catch_up(): void
    {
        $reading = $this->makeReading(installation: '2026-05-01');
        WaterRate::create([
            'classification_id' => $this->classification->id,
            'name' => 'Unactivated May Tariff', 'version' => 2,
            'effective_from' => '2026-05-01', 'effective_until' => '2026-06-01',
            'status' => WaterRate::STATUS_SCHEDULED, 'created_by' => $this->admin->id,
        ]);
        $this->assertCatchUpExcluded($reading, 'scheduled tariff');
    }

    public function test_unresolved_intervening_draft_cannot_be_treated_as_a_missing_month(): void
    {
        $reading = $this->makeReading(installation: '2026-05-01');
        MeterReading::create([
            'meter_number' => $reading->meter_number, 'billing_period' => '2026-05-01',
            'reading_type' => 'REGULAR', 'previous_reading' => '0.000',
            'current_reading' => '0.000', 'consumption' => '0.000',
            'reading_date' => '2026-05-10', 'status' => 'DRAFT',
            'is_abnormal' => false, 'recorded_by' => $this->admin->id,
        ]);
        $this->assertCatchUpExcluded($reading, 'preceding observation');
    }

    public function test_catch_up_cannot_overlap_effective_coverage_in_an_earlier_month(): void
    {
        $previous = $this->makeReading(installation: '2026-05-01', overrides: [
            'billing_period' => '2026-05-01', 'reading_date' => '2026-05-10',
        ]);
        $this->issue($previous);
        // Simulate inconsistent imported history: the earlier observation is
        // voided but its issued bill has not been cancelled. No double charge.
        $previous->update(['status' => ReadingStatus::VOIDED]);
        $reading = MeterReading::create([
            'meter_number' => $previous->meter_number, 'billing_period' => '2026-06-01',
            'reading_type' => 'REGULAR', 'previous_reading' => '0.000',
            'current_reading' => '40.000', 'consumption' => '40.000',
            'reading_date' => '2026-06-10', 'status' => 'SUBMITTED',
            'is_abnormal' => false, 'recorded_by' => $this->admin->id,
        ]);
        $this->assertCatchUpExcluded($reading, 'overlaps existing', 1);
    }

    public function test_stale_preview_cannot_issue_if_a_prior_month_becomes_resolved(): void
    {
        $reading = $this->makeReading(installation: '2026-05-01', overrides: [
            'current_reading' => '40.000', 'consumption' => '40.000',
        ]);
        $preview = $this->preview($reading);
        $previous = MeterReading::create([
            'meter_number' => $reading->meter_number, 'billing_period' => '2026-05-01',
            'reading_type' => 'REGULAR', 'previous_reading' => '0.000',
            'current_reading' => '0.000', 'consumption' => '0.000',
            'reading_date' => '2026-05-10', 'status' => 'SUBMITTED',
            'is_abnormal' => false, 'recorded_by' => $this->admin->id,
        ]);
        $reading->update(['previous_reading_id' => $previous->id]);
        try {
            app(BillingService::class)->generate($this->treasurer, $reading->id, $preview['fingerprint']);
            $this->fail('The changed coverage must invalidate the preview.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('preview', $exception->errors());
        }
        $this->assertDatabaseCount('bills', 0);
        $newPreview = $this->preview($reading);
        $this->assertSame('REGULAR', $newPreview['bill_type']);
        $this->assertSame('750.00', $newPreview['total_amount']);
    }

    private function assertCatchUpExcluded(MeterReading $reading, string $reason, int $existingBills = 0): void
    {
        $result = app(BillingService::class)->preview($this->treasurer, '2026-06-01');
        $this->assertSame([], $result['eligible']);
        $this->assertSame($reading->id, $result['excluded'][0]['reading_id']);
        $this->assertStringContainsString($reason, $result['excluded'][0]['reason']);
        $this->assertDatabaseCount('bills', $existingBills);
        $this->assertSame(ReadingStatus::SUBMITTED, $reading->fresh()->status);
    }

    public function test_flagged_reading_is_excluded(): void
    {
        $reading = $this->makeReading(overrides: ['status' => 'FLAGGED', 'is_abnormal' => true]);
        $result = app(BillingService::class)->preview($this->treasurer, '2026-06-01');
        $this->assertSame([], $result['eligible']);
        $this->assertSame($reading->id, $result['excluded'][0]['reading_id']);
    }

    public function test_missing_tariff_is_excluded_not_zero_rated(): void
    {
        $this->makeReading();
        $this->tariff->update(['status' => WaterRate::STATUS_DRAFT]);
        $result = app(BillingService::class)->preview($this->treasurer, '2026-06-01');
        $this->assertSame([], $result['eligible']);
        $this->assertStringContainsString('No effective tariff', $result['excluded'][0]['reason']);
    }

    public function test_stored_consumption_disagreement_is_excluded(): void
    {
        $this->makeReading(overrides: ['consumption' => '15.000']);
        $result = app(BillingService::class)->preview($this->treasurer, '2026-06-01');
        $this->assertSame([], $result['eligible']);
        $this->assertStringContainsString('Stored consumption', $result['excluded'][0]['reason']);
    }

    public function test_changed_payment_allowance_invalidates_old_preview(): void
    {
        $reading = $this->makeReading();
        $preview = $this->preview($reading);
        SystemSetting::query()->where('setting_key', 'payment_allowance_days')->firstOrFail()->update(['setting_value' => 20]);
        try {
            app(BillingService::class)->generate($this->treasurer, $reading->id, $preview['fingerprint']);
            $this->fail('The changed allowance must invalidate the preview.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('preview', $exception->errors());
        }
        $this->assertDatabaseCount('bills', 0);
        $this->assertSame(ReadingStatus::SUBMITTED, $reading->fresh()->status);
        $this->assertSame('2026-07-05', $this->preview($reading)['due_date']);
    }

    public function test_admin_requires_override_reason_and_audits_it(): void
    {
        $reading = $this->makeReading();
        $preview = $this->preview($reading, $this->admin);
        try {
            app(BillingService::class)->generate($this->admin, $reading->id, $preview['fingerprint']);
            $this->fail('An administrator must provide a reason.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('override_reason', $exception->errors());
        }
        $bill = app(BillingService::class)->generate(
            $this->admin, $reading->id, $preview['fingerprint'], 'Treasurer unavailable.'
        );
        $this->assertDatabaseHas('activity_logs', [
            'entity_key' => (string) $bill->id,
            'action' => 'BILL_ISSUED',
            'reason' => 'Treasurer unavailable.',
        ]);
    }

    public function test_collector_cannot_preview_or_generate(): void
    {
        $collector = User::factory()->collector()->create();
        $reading = $this->makeReading();
        $preview = $this->preview($reading);
        try {
            app(BillingService::class)->preview($collector, '2026-06-01');
            $this->fail('Collector preview should be forbidden.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->expectException(HttpException::class);
        app(BillingService::class)->generate($collector, $reading->id, $preview['fingerprint']);
    }

    public function test_repeat_submission_cannot_issue_another_bill(): void
    {
        $reading = $this->makeReading();
        $preview = $this->preview($reading);
        app(BillingService::class)->generate($this->treasurer, $reading->id, $preview['fingerprint']);
        try {
            app(BillingService::class)->generate($this->treasurer, $reading->id, $preview['fingerprint']);
            $this->fail('The same reading cannot be charged twice.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('bills', 1);
            $this->assertDatabaseCount('bill_meter_readings', 1);
        }
    }

    public function test_issue_numbers_are_sequential_across_connections(): void
    {
        $first = $this->issue($this->makeReading());
        $second = $this->issue($this->makeReading('00054321'));
        $this->assertSame('AQ-BIL-202606-00001', $first->number);
        $this->assertSame('AQ-BIL-202606-00002', $second->number);
    }

    public function test_audit_failure_rolls_back_every_billing_write(): void
    {
        $reading = $this->makeReading();
        $preview = $this->preview($reading);
        $this->mock(AuditService::class, fn ($mock) => $mock->shouldReceive('record')->once()->andThrow(new RuntimeException('Test audit failure')));
        try {
            app(BillingService::class)->generate($this->treasurer, $reading->id, $preview['fingerprint']);
            $this->fail('Expected audit failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Test audit failure', $exception->getMessage());
        }
        $this->assertDatabaseCount('bills', 0);
        $this->assertDatabaseCount('bill_rate_details', 0);
        $this->assertDatabaseCount('bill_periods', 0);
        $this->assertDatabaseCount('bill_meter_readings', 0);
        $this->assertSame(ReadingStatus::SUBMITTED, $reading->fresh()->status);
        $this->assertSame(0, ActivityLog::query()->where('action', 'BILL_ISSUED')->count());
    }

    public function test_changed_ownership_is_excluded_for_specialized_billing(): void
    {
        $reading = $this->makeReading();
        $reading->concessionaire->serviceConnection->update(['current_ownership_version' => 2]);
        $result = app(BillingService::class)->preview($this->treasurer, '2026-06-01');
        $this->assertSame([], $result['eligible']);
        $this->assertStringContainsString('ownership', $result['excluded'][0]['reason']);
    }

    public function test_batch_preview_separates_eligible_and_excluded_observations(): void
    {
        $valid = $this->makeReading();
        $invalid = $this->makeReading('00054321', overrides: ['status' => 'FLAGGED', 'is_abnormal' => true]);
        $result = app(BillingService::class)->preview($this->treasurer, '2026-06-01');
        $this->assertSame([$valid->id], array_column($result['eligible'], 'reading_id'));
        $this->assertSame([$invalid->id], array_column($result['excluded'], 'reading_id'));
        $this->assertDatabaseCount('bills', 0);
    }

    public function test_issued_amount_cannot_be_modified_through_the_model(): void
    {
        $bill = $this->issue($this->makeReading());
        $this->expectException(LogicException::class);
        $bill->update(['total_amount' => '1.00']);
    }

    public function test_issued_bill_cannot_be_deleted_through_the_model(): void
    {
        $bill = $this->issue($this->makeReading());
        $this->expectException(LogicException::class);
        $bill->delete();
    }
}
