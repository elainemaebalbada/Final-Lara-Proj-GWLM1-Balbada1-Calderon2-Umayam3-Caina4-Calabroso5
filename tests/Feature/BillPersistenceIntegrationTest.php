<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\MeterReading;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Models\WaterRate;
use App\Models\WaterRateTier;
use App\Services\Billing\BillCoverageService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BillPersistenceIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $treasurer;
    private ConcessionaireClassification $classification;
    private WaterRate $tariff;
    private WaterRateTier $tier;
    private ServiceConnection $connection;
    private MeterReading $reading;
    private CarbonImmutable $start;
    private CarbonImmutable $end;

    protected function setUp(): void
    {
        parent::setUp();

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
            'name' => 'Residential Tariff',
            'version' => 1,
            'effective_from' => '2026-01-01',
            'status' => 'ACTIVE',
            'created_by' => $this->admin->id,
            'activated_by' => $this->admin->id,
            'activated_at' => CarbonImmutable::parse('2026-01-01', 'UTC'),
        ]);
        $this->tier = $this->tariff->tiers()->create([
            'tier_order' => 1,
            'lower_bound' => '0.000',
            'upper_bound' => null,
            'rate_per_m3' => '15.0000',
        ]);

        $this->connection = $this->createConnection('00012345');
        $this->reading = $this->createReading('00012345', '2026-06-01');
        $this->start = CarbonImmutable::parse('2026-06-01', 'Asia/Manila')->utc();
        $this->end = CarbonImmutable::parse('2026-07-01', 'Asia/Manila')->utc();
    }

    private function createConnection(string $meter): ServiceConnection
    {
        $connection = ServiceConnection::create([
            'connection_number' => 'SC-'.$meter,
            'service_address' => 'Fictional Street',
            'barangay' => 'Sample',
            'connection_date' => '2026-01-01',
            'status' => 'ACTIVE',
            'registered_by' => $this->admin->id,
            'current_ownership_version' => 1,
        ]);
        Concessionaire::create([
            'meter_number' => $meter,
            'service_connection_id' => $connection->id,
            'classification_id' => $this->classification->id,
            'first_name' => 'Sample',
            'last_name' => 'Customer',
            'installation_date' => '2026-01-01',
            'initial_reading' => '0.000',
            'status' => 'ACTIVE',
            'registered_by' => $this->admin->id,
        ]);

        return $connection;
    }

    private function createReading(string $meter, string $period): MeterReading
    {
        return MeterReading::create([
            'meter_number' => $meter,
            'billing_period' => $period,
            'reading_type' => 'REGULAR',
            'previous_reading' => '0.000',
            'current_reading' => '0.001',
            'consumption' => '0.001',
            'reading_date' => $period,
            'status' => 'SUBMITTED',
            'is_abnormal' => false,
            'recorded_by' => $this->admin->id,
        ]);
    }

    private function createBill(array $overrides = []): Bill
    {
        return Bill::create([
            'number' => 'AQ-BIL-202606-00001',
            'service_connection_id' => $this->connection->id,
            'meter_number' => $this->reading->meter_number,
            'classification_id' => $this->classification->id,
            'water_rate_id' => $this->tariff->id,
            'ownership_version' => 1,
            'billing_period' => '2026-06-01',
            'bill_type' => 'REGULAR',
            'owner_snapshot' => ['full_name' => 'Sample Customer'],
            'address_snapshot' => ['service_address' => 'Fictional Street'],
            'classification_snapshot' => ['code' => 'RES'],
            'tariff_snapshot' => ['version' => 1],
            'reading_breakdown' => [['meter_reading_id' => $this->reading->id]],
            'presentation_snapshot' => ['total_amount' => '0.02'],
            'consumption' => '0.001',
            'unrounded_amount' => '0.0150000',
            'rounding_adjustment' => '0.0050000',
            'total_amount' => '0.02',
            'issue_status' => Bill::STATUS_ISSUED,
            'issued_at' => CarbonImmutable::parse('2026-06-10 02:00:00', 'UTC'),
            'due_date' => '2026-06-25',
            'generated_by' => $this->treasurer->id,
            'issued_by' => $this->treasurer->id,
            ...$overrides,
        ]);
    }

    private function linkReading(Bill $bill): void
    {
        $bill->readingLinks()->create([
            'meter_reading_id' => $this->reading->id,
            'included_consumption' => '0.001',
        ]);
    }

    private function linkPeriod(Bill $bill): void
    {
        $bill->periods()->create([
            'service_connection_id' => $this->connection->id,
            'billing_period' => '2026-06-01',
            'coverage_type' => 'FULL_PERIOD',
            'coverage_start' => $this->start,
            'coverage_end' => $this->end,
        ]);
    }

    private function assertCoverage(CarbonImmutable $start, CarbonImmutable $end, array $readingIds): void
    {
        DB::transaction(fn () => app(BillCoverageService::class)->assertAvailable(
            $this->connection->id, $start, $end, $readingIds
        ));
    }

    public function test_contract_fields_snapshots_and_seven_decimal_charges_round_trip(): void
    {
        $bill = $this->createBill();
        $this->linkReading($bill);
        $this->linkPeriod($bill);
        $bill->rateDetails()->create([
            'tier_id' => $this->tier->id,
            'tier_order' => 1,
            'lower_bound' => '0.000',
            'upper_bound' => null,
            'quantity' => '0.001',
            'rate' => '15.0000',
            'unrounded_charge' => '0.0150000',
            'display_charge' => '0.02',
        ]);

        $bill = $bill->fresh(['rateDetails', 'readingLinks', 'periods']);
        $this->assertSame('00012345', $bill->concessionaire->meter_number);
        $this->assertSame($this->connection->id, $bill->serviceConnection->id);
        $this->assertSame($this->classification->id, $bill->classification->id);
        $this->assertSame($this->tariff->id, $bill->waterRate->id);
        $this->assertSame('Sample Customer', $bill->owner_snapshot['full_name']);
        $this->assertSame('0.0150000', $bill->unrounded_amount);
        $this->assertSame('0.0050000', $bill->rounding_adjustment);
        $this->assertSame('0.02', $bill->total_amount);
        $this->assertSame('0.0150000', $bill->rateDetails->sole()->unrounded_charge);
        $this->assertSame($this->reading->id, $bill->readingLinks->sole()->meterReading->id);
        $this->assertSame($this->start->timestamp, $bill->periods->sole()->coverage_start->timestamp);
        $this->assertSame($this->end->timestamp, $bill->periods->sole()->coverage_end->timestamp);

        // Subsequent live customer changes must not alter the issued snapshot.
        $bill->concessionaire->update(['first_name' => 'Changed']);
        $this->assertSame('Sample Customer', $bill->fresh()->owner_snapshot['full_name']);
    }

    public function test_bill_numbers_are_unique(): void
    {
        $this->createBill();
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->createBill());
    }

    public function test_bill_reading_links_are_unique_per_bill(): void
    {
        $bill = $this->createBill();
        $this->linkReading($bill);
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->linkReading($bill));
    }

    public function test_referenced_reading_cannot_be_deleted(): void
    {
        $this->linkReading($this->createBill());
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->reading->delete());
    }

    public function test_overlapping_issued_coverage_is_rejected(): void
    {
        $this->linkPeriod($this->createBill());
        $this->expectException(ValidationException::class);
        $this->assertCoverage($this->start->addDays(5), $this->end, [$this->reading->id]);
    }

    public function test_duplicate_effective_reading_is_rejected_even_without_overlap(): void
    {
        $bill = $this->createBill();
        $this->linkReading($bill);
        $this->linkPeriod($bill);
        $this->expectException(ValidationException::class);
        $this->assertCoverage($this->end, $this->end->addMonth(), [$this->reading->id]);
    }

    public function test_adjacent_half_open_coverage_is_allowed(): void
    {
        $this->linkPeriod($this->createBill());
        $next = $this->createReading('00012345', '2026-07-01');
        $this->assertCoverage($this->end, $this->end->addMonth(), [$next->id]);
        $this->assertDatabaseCount('bills', 1);
    }

    public function test_cancelled_coverage_and_links_remain_historical_but_do_not_block(): void
    {
        $bill = $this->createBill([
            'issue_status' => Bill::STATUS_CANCELLED,
            'cancelled_by' => $this->admin->id,
            'cancelled_at' => CarbonImmutable::parse('2026-06-11', 'UTC'),
            'cancellation_reason' => 'Authorized test cancellation.',
        ]);
        $this->linkPeriod($bill);
        $this->linkReading($bill);
        $this->assertCoverage($this->start, $this->end, [$this->reading->id]);
        $this->assertDatabaseCount('bill_periods', 1);
        $this->assertDatabaseCount('bill_meter_readings', 1);
    }

    public function test_cross_connection_reading_is_rejected(): void
    {
        $this->createConnection('00054321');
        $other = $this->createReading('00054321', '2026-06-01');
        $this->expectException(ValidationException::class);
        $this->assertCoverage($this->start, $this->end, [$other->id]);
    }

    public function test_duplicate_reading_input_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->assertCoverage($this->start, $this->end, [$this->reading->id, $this->reading->id]);
    }

    public function test_empty_coverage_interval_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->assertCoverage($this->start, $this->start, [$this->reading->id]);
    }
}
