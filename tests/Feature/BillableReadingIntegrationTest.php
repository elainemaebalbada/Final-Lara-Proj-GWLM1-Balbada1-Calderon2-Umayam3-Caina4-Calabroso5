<?php

namespace Tests\Feature;

use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\MeterReading;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Services\MeterReadingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BillableReadingIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $treasurer;
    private ConcessionaireClassification $classification;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now('Asia/Manila')->setDate(2026, 6, 15)->startOfDay());
        $this->admin = User::factory()->admin()->create();
        $this->treasurer = User::factory()->treasurer()->create();
        $this->classification = ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'status' => 'ACTIVE',
            'created_by' => $this->admin->id,
        ]);
    }

    private function reading(string $meterNumber, array $overrides = []): MeterReading
    {
        $connection = ServiceConnection::create([
            'connection_number' => 'SC-'.$meterNumber,
            'service_address' => 'Fictional Street',
            'barangay' => 'Sample',
            'connection_date' => '2026-01-01',
            'status' => 'ACTIVE',
            'registered_by' => $this->admin->id,
            'current_ownership_version' => 1,
        ]);
        Concessionaire::create([
            'meter_number' => $meterNumber,
            'service_connection_id' => $connection->id,
            'classification_id' => $this->classification->id,
            'first_name' => 'Demo',
            'last_name' => 'Customer',
            'installation_date' => '2026-01-01',
            'initial_reading' => '0.000',
            'status' => 'ACTIVE',
            'registered_by' => $this->admin->id,
        ]);

        return MeterReading::create([
            'meter_number' => $meterNumber,
            'billing_period' => '2026-06-01',
            'reading_type' => 'REGULAR',
            'previous_reading' => '0.000',
            'current_reading' => '25.000',
            'consumption' => '25.000',
            'reading_date' => '2026-06-10',
            'status' => 'SUBMITTED',
            'is_abnormal' => false,
            'recorded_by' => $this->admin->id,
            ...$overrides,
        ]);
    }

    public function test_preview_selects_only_submitted_non_abnormal_billable_observations(): void
    {
        $regular = $this->reading('000001');
        $final = $this->reading('000002', ['reading_type' => 'REPLACEMENT_FINAL']);
        $zero = $this->reading('000003', ['current_reading' => '0.000', 'consumption' => '0.000']);
        $this->reading('000004', ['status' => 'DRAFT']);
        $this->reading('000005', ['status' => 'BILLED']);
        $this->reading('000006', ['status' => 'FLAGGED']);
        $this->reading('000007', ['status' => 'VOIDED']);
        $this->reading('000008', ['is_abnormal' => true]);
        $this->reading('000009', ['reading_type' => 'INITIAL']);
        $this->reading('000010', ['reading_type' => 'RECONNECTION']);
        $this->reading('000011', ['billing_period' => '2026-05-01']);
        $this->reading('000012', ['reading_date' => '2026-06-30']);
        $this->reading('000013', ['consumption' => null]);

        $result = app(MeterReadingService::class)->getBillableReadings('2026-06-01', $this->treasurer);

        $this->assertSame([$regular->id, $final->id, $zero->id], $result->modelKeys());
        $this->assertTrue($result->first()->relationLoaded('concessionaire'));
        $this->assertTrue($result->first()->concessionaire->relationLoaded('serviceConnection'));
        $this->assertSame('25.000', $result->first()->consumption);
        $this->assertSame('SUBMITTED', $regular->fresh()->status->value);
    }

    public function test_preview_can_be_limited_to_one_connection(): void
    {
        $first = $this->reading('000001');
        $this->reading('000002');

        $result = app(MeterReadingService::class)->getBillableReadings(
            '2026-06-01',
            $this->admin,
            $first->concessionaire->service_connection_id
        );

        $this->assertSame([$first->id], $result->modelKeys());
    }

    public function test_collector_cannot_request_billable_reading_candidates(): void
    {
        $this->expectException(HttpException::class);
        app(MeterReadingService::class)->getBillableReadings('2026-06-01', User::factory()->collector()->create());
    }

    public function test_inactive_treasurer_cannot_request_billable_reading_candidates(): void
    {
        $this->expectException(HttpException::class);
        app(MeterReadingService::class)->getBillableReadings('2026-06-01', User::factory()->treasurer()->inactive()->create());
    }

    public function test_future_period_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(MeterReadingService::class)->getBillableReadings('2026-07-01', $this->treasurer);
    }

    public function test_non_month_start_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(MeterReadingService::class)->getBillableReadings('2026-06-15', $this->treasurer);
    }
}
