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
    private function finalPreview(MeterReading $final): array
    {
        $result = app(BillingService::class)->preview($this->treasurer, $final->billing_period->format('Y-m-d'),
            $final->concessionaire->service_connection_id);
        $this->assertCount(1, $result['eligible'], json_encode($result['excluded']));
        $this->assertSame($final->id, $result['eligible'][0]['reading_id']);
        return $result['eligible'][0];
    }

    private function changeConnectionStatus(MeterReading $regular, string $status, string $measurement): MeterReading
    {
        $connection = $regular->concessionaire->serviceConnection;
        $this->actingAs($this->admin)->patch(route('service-connections.status', $connection), [
            'status' => $status, 'reason' => 'Authorized final observation.', 'final_reading' => $measurement,
        ])->assertSessionHasNoErrors();
        return \App\Models\ConnectionStatusHistory::query()->where('service_connection_id', $connection->id)
            ->orderByDesc('id')->firstOrFail()->finalReading;
    }

    public function test_disconnection_final_combines_unbilled_regular_reading_with_actual_final_consumption(): void
    {
        $regular = $this->makeReading();
        $final = $this->changeConnectionStatus($regular, 'DISCONNECTED', '20.000');
        $preview = $this->finalPreview($final);
        $this->assertSame('FINAL', $preview['bill_type']);
        $this->assertSame('20.000', $preview['consumption']);
        $this->assertSame('350.00', $preview['total_amount']);
        $bill = app(BillingService::class)->generate($this->treasurer, $final->id, $preview['fingerprint']);
        $this->assertCount(2, $bill->readingLinks);
        $this->assertSame('18.525', $bill->readingLinks->firstWhere('meter_reading_id', $regular->id)->included_consumption);
        $this->assertSame('1.475', $bill->readingLinks->firstWhere('meter_reading_id', $final->id)->included_consumption);
        $this->assertSame(ReadingStatus::BILLED, $regular->fresh()->status);
        $this->assertSame(ReadingStatus::BILLED, $final->fresh()->status);
        $this->assertSame('PARTIAL_SEGMENT', $bill->periods->sole()->coverage_type);
        $this->assertSame('2026-06-15', $bill->periods->sole()->coverage_end->setTimezone('Asia/Manila')->toDateString());
        $this->expectException(ValidationException::class);
        app(BillingService::class)->generate($this->treasurer, $final->id, $preview['fingerprint']);
    }

    public function test_active_closure_final_is_billed_against_actual_measurement(): void
    {
        $regular = $this->makeReading();
        $final = $this->changeConnectionStatus($regular, 'INACTIVE', '21.000');
        $preview = $this->finalPreview($final);
        $bill = app(BillingService::class)->generate($this->treasurer, $final->id, $preview['fingerprint']);
        $this->assertSame('370.00', $bill->total_amount);
        $this->assertSame('FINAL', $bill->bill_type);
        $this->assertSame('INACTIVE', $regular->concessionaire->fresh()->status->value);
    }

    public function test_zero_consumption_closure_after_billed_disconnection_has_distinct_coverage(): void
    {
        $regular = $this->makeReading();
        $final = $this->changeConnectionStatus($regular, 'DISCONNECTED', '20.000');
        $bill = app(BillingService::class)->generate($this->treasurer, $final->id, $this->finalPreview($final)['fingerprint']);
        $this->travel(1)->days();
        $closure = $this->changeConnectionStatus($regular, 'INACTIVE', '20.000');
        $preview = $this->finalPreview($closure);
        $closedBill = app(BillingService::class)->generate($this->treasurer, $closure->id, $preview['fingerprint']);
        $this->assertSame('0.00', $closedBill->total_amount);
        $this->assertSame('0.000', $closedBill->consumption);
        $this->assertSame($bill->periods->sole()->coverage_end->format('Y-m-d H:i:s'),
            $closedBill->periods->sole()->coverage_start->format('Y-m-d H:i:s'));
    }

    public function test_final_after_previously_billed_month_charges_only_current_consumption(): void
    {
        $regular = $this->makeReading(installation: '2026-05-01', overrides: [
            'billing_period' => '2026-05-01', 'reading_date' => '2026-05-10',
        ]);
        $this->issue($regular);
        $final = $this->changeConnectionStatus($regular, 'DISCONNECTED', '20.000');
        $preview = $this->finalPreview($final);
        $this->assertSame('1.475', $preview['consumption']);
        $this->assertSame('22.13', $preview['total_amount']);
        $bill = app(BillingService::class)->generate($this->treasurer, $final->id, $preview['fingerprint']);
        $this->assertCount(1, $bill->readingLinks);
        $this->assertSame('2026-06-01', $bill->periods->sole()->coverage_start->setTimezone('Asia/Manila')->toDateString());
    }

    public function test_unlinked_final_observation_is_excluded(): void
    {
        $regular = $this->makeReading();
        $final = $this->changeConnectionStatus($regular, 'DISCONNECTED', '20.000');
        \App\Models\ConnectionStatusHistory::query()->where('final_reading_id', $final->id)->update(['final_reading_id' => null]);
        $result = app(BillingService::class)->preview($this->treasurer, '2026-06-01');
        $this->assertSame([], $result['eligible']);
        $this->assertDatabaseCount('bills', 0);
    }

    public function test_final_does_not_overlap_previously_issued_full_month(): void
    {
        $regular = $this->makeReading();
        $this->issue($regular);
        $final = $this->changeConnectionStatus($regular, 'DISCONNECTED', '20.000');
        $result = app(BillingService::class)->preview($this->treasurer, '2026-06-01');
        $this->assertSame([], $result['eligible']);
        $this->assertSame(ReadingStatus::SUBMITTED, $final->fresh()->status);
        $this->assertDatabaseCount('bills', 1);
    }

    public function test_ownership_final_real_bill_and_payment_allow_transfer_completion(): void
    {
        $regular = $this->makeReading();
        $meter = $regular->concessionaire;
        $connection = $meter->serviceConnection;
        $transfers = app(\App\Services\OwnershipTransferService::class);
        $pending = $transfers->prepare($meter, $this->admin, [
            'first_name' => 'New', 'last_name' => 'Customer', 'final_reading' => '20.000',
            'reason' => 'Authorized ownership transfer.',
        ]);
        $final = $pending->finalReading;
        $preview = $this->finalPreview($final);
        $bill = app(BillingService::class)->generate($this->treasurer, $final->id, $preview['fingerprint']);
        $this->assertSame('OWNERSHIP_SEGMENT', $bill->bill_type);
        $this->assertSame('Sample Customer', $bill->owner_snapshot['full_name']);
        $this->assertSame('350.00', $bill->total_amount);

        try {
            $transfers->complete($pending, $this->admin, '20.000');
            $this->fail('Unpaid old owner bill must block transfer.');
        } catch (ValidationException) {
            $this->assertSame(1, $connection->fresh()->current_ownership_version);
        }

        $collector = User::factory()->collector()->create();
        $payments = app(\App\Services\Billing\PaymentService::class);
        $data = ['method' => 'CASH', 'amount' => '350.00', 'cash_tender' => '350.00'];
        $paymentPreview = $payments->preview($collector, $connection->id, 1, $data);
        $payment = $payments->record($collector, $connection->id, 1, $data, $paymentPreview['fingerprint']);
        $this->assertNotNull($payment->id);
        $this->assertSame('0.00', app(\App\Services\Billing\BillBalanceService::class)->calculate($bill)['outstanding_balance']);
        $completed = $transfers->complete($pending, $this->admin, '20.000');
        $this->assertSame('COMPLETED', $completed->status);
        $this->assertSame(2, $connection->fresh()->current_ownership_version);
        $this->assertSame('New Customer', $meter->fresh()->full_name);
        $this->assertSame('Sample Customer', $bill->fresh()->owner_snapshot['full_name']);
    }

    public function test_final_bill_failure_rolls_back_all_linked_observations(): void
    {
        $regular = $this->makeReading();
        $final = $this->changeConnectionStatus($regular, 'DISCONNECTED', '20.000');
        $preview = $this->finalPreview($final);
        $this->mock(AuditService::class, fn ($mock) => $mock->shouldReceive('record')->once()->andThrow(new RuntimeException('Final audit failure')));
        try {
            app(BillingService::class)->generate($this->treasurer, $final->id, $preview['fingerprint']);
            $this->fail('Issuance must roll back when audit fails.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Final audit failure', $exception->getMessage());
        }
        $this->assertDatabaseCount('bills', 0);
        $this->assertDatabaseCount('bill_meter_readings', 0);
        $this->assertSame(ReadingStatus::SUBMITTED, $regular->fresh()->status);
        $this->assertSame(ReadingStatus::SUBMITTED, $final->fresh()->status);
    }


    private function submitLifecycleRegular(string $meter, string $date, string $measurement): MeterReading
    {
        $reader = User::factory()->meterReader()->create();
        $service = app(MeterReadingService::class);
        $draft = $service->createDraft([
            'meter_number' => $meter, 'billing_period' => substr($date, 0, 7).'-01',
            'reading_date' => $date, 'current_reading' => $measurement,
        ], $reader);
        return $service->submit($draft, $reader);
    }

    public function test_replacement_bills_both_meters_with_single_monthly_tier_allowance(): void
    {
        $regular = $this->makeReading(overrides: ['current_reading' => '10.000', 'consumption' => '10.000']);
        $replacement = app(\App\Services\MeterReplacementService::class)->replace([
            'old_meter_number' => $regular->meter_number, 'new_meter_number' => '00012346',
            'replacement_date' => '2026-06-12', 'old_final_reading' => '12.000',
            'new_initial_reading' => '100.000', 'reason' => 'Authorized replacement.',
        ], $this->admin);
        $new = $this->submitLifecycleRegular('00012346', '2026-06-15', '108.000');
        $this->assertSame('8.000', $new->consumption);
        $preview = $this->finalPreview($new);
        $bill = app(BillingService::class)->generate($this->treasurer, $new->id, $preview['fingerprint']);
        $this->assertSame('20.000', $bill->consumption);
        $this->assertSame('350.00', $bill->total_amount);
        $this->assertCount(3, $bill->readingLinks);
        $this->assertSame(ReadingStatus::BILLED, $regular->fresh()->status);
        $this->assertSame(ReadingStatus::BILLED, $replacement->finalReading->fresh()->status);
        $this->assertSame(ReadingStatus::SUBMITTED, $replacement->baselineReading->fresh()->status);
        $this->assertSame('0.000', $bill->tariff_snapshot['previously_consumed']);
    }

    public function test_reconnection_same_month_uses_remaining_progressive_tiers(): void
    {
        $regular = $this->makeReading(overrides: ['current_reading' => '10.000', 'consumption' => '10.000']);
        $final = $this->changeConnectionStatus($regular, 'DISCONNECTED', '12.000');
        $preview = $this->finalPreview($final);
        $oldBill = app(BillingService::class)->generate($this->treasurer, $final->id, $preview['fingerprint']);
        $this->assertSame('190.00', $oldBill->total_amount);
        $this->travelTo(CarbonImmutable::parse('2026-06-16 10:00:00', 'Asia/Manila'));
        $baseline = app(MeterReadingService::class)->reconnect([
            'meter_number' => $regular->meter_number, 'reading_date' => '2026-06-16', 'current_reading' => '12.000',
        ], $this->admin, 'Authorized reconnection.');
        $this->travelTo(CarbonImmutable::parse('2026-06-20 10:00:00', 'Asia/Manila'));
        $new = $this->submitLifecycleRegular($regular->meter_number, '2026-06-20', '20.000');
        $this->assertSame($baseline->id, (int) $new->previous_reading_id);
        $this->assertSame($baseline->id, (int) $new->regular_segment_id);
        $this->assertSame('8.000', $new->consumption);
        $preview = $this->finalPreview($new);
        $bill = app(BillingService::class)->generate($this->treasurer, $new->id, $preview['fingerprint']);
        $this->assertSame('160.00', $bill->total_amount);
        $this->assertSame('12.000', $bill->tariff_snapshot['previously_consumed']);
        $this->assertSame([$oldBill->id], $bill->tariff_snapshot['preceding_bill_ids']);
        $this->assertSame('2026-06-16', $bill->periods->first()->coverage_start->setTimezone('Asia/Manila')->toDateString());
        $this->assertSame('190.00', $oldBill->fresh()->total_amount);

        // A second regular observation within the same active segment remains forbidden.
        $reader = User::factory()->meterReader()->create();
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('A regular reading already exists for this meter and billing period.');
        app(MeterReadingService::class)->createDraft([
            'meter_number' => $regular->meter_number, 'billing_period' => '2026-06-01',
            'reading_date' => '2026-06-20', 'current_reading' => '21.000',
        ], $reader);
    }

    public function test_new_owner_same_month_uses_old_owner_tier_consumption_without_double_charging(): void
    {
        $regular = $this->makeReading(overrides: ['current_reading' => '10.000', 'consumption' => '10.000']);
        $meter = $regular->concessionaire;
        $connection = $meter->serviceConnection;
        $transfers = app(\App\Services\OwnershipTransferService::class);
        $pending = $transfers->prepare($meter, $this->admin, [
            'first_name' => 'New', 'last_name' => 'Customer', 'final_reading' => '12.000',
            'reason' => 'Authorized ownership transfer.',
        ]);
        $final = $pending->finalReading;
        $preview = $this->finalPreview($final);
        $oldBill = app(BillingService::class)->generate($this->treasurer, $final->id, $preview['fingerprint']);
        $this->assertSame('190.00', $oldBill->total_amount);
        $collector = User::factory()->collector()->create();
        $payments = app(\App\Services\Billing\PaymentService::class);
        $data = ['method' => 'CASH', 'amount' => '190.00', 'cash_tender' => '190.00'];
        $paymentPreview = $payments->preview($collector, $connection->id, 1, $data);
        $payments->record($collector, $connection->id, 1, $data, $paymentPreview['fingerprint']);
        $transfers->complete($pending, $this->admin, '12.000');
        $this->travelTo(CarbonImmutable::parse('2026-06-20 10:00:00', 'Asia/Manila'));
        $new = $this->submitLifecycleRegular($meter->meter_number, '2026-06-20', '20.000');
        $this->assertSame($final->id, (int) $new->previous_reading_id);
        $this->assertSame('8.000', $new->consumption);
        $preview = $this->finalPreview($new);
        $bill = app(BillingService::class)->generate($this->treasurer, $new->id, $preview['fingerprint']);
        $this->assertSame('160.00', $bill->total_amount);
        $this->assertSame(2, $bill->ownership_version);
        $this->assertSame('New Customer', $bill->owner_snapshot['full_name']);
        $this->assertSame('Sample Customer', $oldBill->fresh()->owner_snapshot['full_name']);
        $this->assertSame('12.000', $bill->tariff_snapshot['previously_consumed']);
        $this->assertSame([$oldBill->id], $bill->tariff_snapshot['preceding_bill_ids']);
    }

    public function test_replacement_bill_flows_into_payment_remittance_reconciliation_and_reporting(): void
    {
        $regular = $this->makeReading(overrides: ['current_reading' => '10.000', 'consumption' => '10.000']);
        app(\App\Services\MeterReplacementService::class)->replace([
            'old_meter_number' => $regular->meter_number, 'new_meter_number' => '00012346',
            'replacement_date' => '2026-06-12', 'old_final_reading' => '12.000',
            'new_initial_reading' => '100.000', 'reason' => 'Authorized replacement.',
        ], $this->admin);
        $reading = $this->submitLifecycleRegular('00012346', '2026-06-15', '108.000');
        $preview = $this->finalPreview($reading);
        $bill = app(BillingService::class)->generate($this->treasurer, $reading->id, $preview['fingerprint']);
        $this->assertSame('350.00', $bill->total_amount);
        $collector = User::factory()->collector()->create();
        $payments = app(\App\Services\Billing\PaymentService::class);
        $data = ['method' => 'CASH', 'amount' => '350.00', 'cash_tender' => '350.00'];
        $plan = $payments->preview($collector, $bill->service_connection_id, 1, $data);
        $payment = $payments->record($collector, $bill->service_connection_id, 1, $data, $plan['fingerprint']);
        $this->assertSame('0.00', app(\App\Services\Billing\BillBalanceService::class)->calculate($bill)['outstanding_balance']);

        $date = now('Asia/Manila')->toDateString();
        $declared = ['declared_cash' => '350.00', 'declared_ewallet' => '0.00', 'declared_bank_transfer' => '0.00'];
        $remittances = app(\App\Services\Reconciliation\RemittanceService::class);
        $plan = $remittances->preview($collector, $date, [$payment->id], $declared);
        $remittance = $remittances->submit($collector, $date, [$payment->id], $declared, $plan['fingerprint']);
        $this->assertSame('350.00', $remittance->expected_cash);
        $reconciliation = app(\App\Services\Reconciliation\ReconciliationService::class);
        $remittance = $reconciliation->verify($this->treasurer, $remittance->id, '350.00', []);
        $this->assertSame(\App\Enums\RemittanceStatus::RECONCILED, $remittance->status);
        $reports = app(\App\Services\Reports\ReportService::class);
        $collection = $reports->getCollectionSummary($this->admin, $date, $date);
        $summary = $reports->getReconciliationSummary($this->admin, $date, $date);
        $this->assertSame('350.00', $collection['totals']['gross']);
        $this->assertCount(1, $collection['valid_payments']);
        $this->assertSame('350.00', $summary['totals']['reconciled_collections']);
        $this->assertSame('0.00', $summary['totals']['pending_reconciliation']);
        $this->assertSame('0.00', app(\App\Services\Billing\BillBalanceService::class)->calculate($bill->fresh())['outstanding_balance']);
    }

    public function test_billing_workspace_previews_issues_and_displays_real_bill_snapshot(): void
    {
        $reading = $this->makeReading();
        $response = $this->actingAs($this->treasurer)->get(route('bills.index', [
            'tab' => 'generation', 'generation_period' => '2026-06',
        ]))->assertOk()->assertSee('Sample Customer')->assertSee('Issue Selected Bills');
        $this->assertDatabaseCount('bills', 0);
        $preview = $response->viewData('preview')['eligible'][0];
        $this->post(route('bills.issue'), [
            'generation_period' => '2026-06',
            'selections' => [$reading->id => $preview['fingerprint']],
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');
        $bill = Bill::query()->sole();
        $this->get(route('bills.index', ['search' => 'Sample Customer', 'settlement' => 'UNPAID']))
            ->assertOk()->assertSee($bill->number)->assertSee('Sample Customer');
        $this->get(route('bills.show', $bill))->assertOk()->assertSee('Print Original Bill')
            ->assertSee($bill->number)->assertSee('Sample Customer')->assertSee('Progressive Charges');
        $this->post(route('bills.issue'), [
            'generation_period' => '2026-06',
            'selections' => [$reading->id => $preview['fingerprint']],
        ])->assertSessionHasErrors('generation');
        $this->assertDatabaseCount('bills', 1);
    }

    public function test_billing_workspace_rejects_unauthorized_and_unreviewed_issuance(): void
    {
        $reading = $this->makeReading();
        $preview = $this->preview($reading);
        $input = ['generation_period' => '2026-06', 'selections' => [$reading->id => $preview['fingerprint']]];
        $collector = User::factory()->collector()->create();
        $this->actingAs($collector)->post(route('bills.issue'), $input)->assertForbidden();
        $this->actingAs($this->admin)->post(route('bills.issue'), $input)->assertSessionHasErrors('override_reason');
        $this->assertDatabaseCount('bills', 0);
    }

    public function test_billing_workspace_correction_creates_request_without_changing_original_bill(): void
    {
        $reading = $this->makeReading();
        $bill = $this->issue($reading);
        $original = $bill->total_amount;
        $this->actingAs($this->treasurer)->post(route('bills.corrections.store', $bill), [
            'action' => 'adjust', 'reason' => 'Correct verified charge.', 'corrected_payable' => '100.00',
        ])->assertRedirect(route('bills.show', $bill))->assertSessionHasNoErrors();
        $this->assertSame($original, $bill->fresh()->total_amount);
        $this->assertDatabaseHas('correction_requests', ['entity_type' => 'bills', 'entity_key' => (string) $bill->id, 'correction_type' => 'BILLING_ADJUSTMENT', 'status' => 'PENDING']);
    }

    public function test_billing_workspace_batch_issues_independent_selected_readings(): void
    {
        $first = $this->makeReading();
        $second = $this->makeReading(meterNumber: '00012349');
        $preview = app(BillingService::class)->preview($this->treasurer, '2026-06-01');
        $this->assertCount(2, $preview['eligible']);
        $selected = collect($preview['eligible'])->pluck('fingerprint', 'reading_id')->all();
        $this->actingAs($this->treasurer)->post(route('bills.issue'), [
            'generation_period' => '2026-06', 'selections' => $selected,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bills', 2);
        $this->assertSame(ReadingStatus::BILLED, $first->fresh()->status);
        $this->assertSame(ReadingStatus::BILLED, $second->fresh()->status);
    }
}
