<?php

namespace Tests\Feature;

use App\Enums\ReadingStatus;
use App\Enums\ReadingType;
use App\Models\Bill;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\OwnershipHistory;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Models\WaterRate;
use App\Services\LifecycleReadingService;
use App\Services\OwnershipTransferService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OwnershipTransferIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private ServiceConnection $connection;
    private Concessionaire $meter;
    private WaterRate $tariff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00:00', 'Asia/Manila'));
        $this->admin = User::factory()->admin()->create();
        $classification = ConcessionaireClassification::create([
            'code' => 'RES', 'name' => 'Residential', 'status' => 'ACTIVE', 'created_by' => $this->admin->id,
        ]);
        $this->tariff = WaterRate::create([
            'classification_id' => $classification->id, 'name' => 'Test tariff',
            'version' => 1, 'effective_from' => '2026-01-01', 'status' => 'ACTIVE',
            'created_by' => $this->admin->id, 'activated_by' => $this->admin->id, 'activated_at' => now()->subMonth(),
        ]);
        $this->connection = ServiceConnection::create([
            'connection_number' => 'SC-TRANSFER-01', 'service_address' => 'Sample address', 'barangay' => 'Sample',
            'connection_date' => '2026-06-01', 'status' => 'ACTIVE', 'registered_by' => $this->admin->id,
            'current_ownership_version' => 1,
        ]);
        $this->meter = Concessionaire::create([
            'meter_number' => '0000123456', 'service_connection_id' => $this->connection->id,
            'classification_id' => $classification->id, 'first_name' => 'Previous', 'last_name' => 'Owner',
            'installation_date' => '2026-06-01', 'initial_reading' => '10.000', 'status' => 'ACTIVE',
            'registered_by' => $this->admin->id,
        ]);
    }

    private function prepare(?User $actor = null): OwnershipHistory
    {
        return app(OwnershipTransferService::class)->prepare($this->meter, $actor ?? $this->admin, [
            'first_name' => 'New', 'last_name' => 'Owner', 'final_reading' => '10.000', 'reason' => 'Authorized ownership transfer.',
        ]);
    }

    /** Controlled ledger fixture, not evidence that Phase B live issuance works. */
    private function postFinalBill(OwnershipHistory $history, string $amount = '0.00'): Bill
    {
        $bill = Bill::create([
            'number' => 'AQ-BIL-202606-00001', 'service_connection_id' => $this->connection->id,
            'meter_number' => $this->meter->meter_number, 'classification_id' => $this->meter->classification_id,
            'water_rate_id' => $this->tariff->id, 'ownership_version' => 1, 'billing_period' => '2026-06-01',
            'bill_type' => 'OWNERSHIP_SEGMENT', 'owner_snapshot' => ['full_name' => 'Previous Owner'],
            'address_snapshot' => [], 'classification_snapshot' => [], 'tariff_snapshot' => [],
            'reading_breakdown' => [], 'presentation_snapshot' => [], 'consumption' => '0.000',
            'unrounded_amount' => $amount, 'rounding_adjustment' => '0.0000000', 'total_amount' => $amount,
            'issue_status' => Bill::STATUS_ISSUED, 'issued_at' => now(), 'due_date' => '2026-06-30',
            'issued_by' => $this->admin->id, 'generated_by' => $this->admin->id,
        ]);
        $bill->readingLinks()->create(['meter_reading_id' => $history->final_reading_id, 'included_consumption' => '0.000']);
        $history->finalReading()->firstOrFail()->update(['status' => ReadingStatus::BILLED]);
        return $bill;
    }

    public function test_prepare_records_evidence_without_changing_ownership(): void
    {
        $history = $this->prepare();
        $this->assertSame(OwnershipHistory::PENDING, $history->status);
        $this->assertSame(1, $this->connection->fresh()->current_ownership_version);
        $this->assertSame('Previous', $this->meter->fresh()->first_name);
        $this->assertSame(ReadingType::OWNERSHIP_TRANSFER, $history->finalReading->reading_type);
        $this->assertSame('0.000', $history->finalReading->consumption);
        $this->assertSame('New', $history->new_owner['first_name']);
        $this->assertNull($history->effective_date);
    }

    public function test_unbilled_final_reading_blocks_completion(): void
    {
        $history = $this->prepare();
        try {
            app(OwnershipTransferService::class)->complete($history, $this->admin, '10.000');
            $this->fail('Unbilled final reading must block completion.');
        } catch (ValidationException) {
            $this->assertSame('Previous', $this->meter->fresh()->first_name);
            $this->assertSame(OwnershipHistory::PENDING, $history->fresh()->status);
        }
    }

    public function test_unsettled_bill_blocks_completion(): void
    {
        $history = $this->prepare();
        $this->postFinalBill($history, '15.00');
        $this->expectException(ValidationException::class);
        app(OwnershipTransferService::class)->complete($history, $this->admin, '10.000');
    }

    public function test_movement_during_pending_settlement_blocks_completion(): void
    {
        $history = $this->prepare();
        $this->postFinalBill($history);
        $this->expectException(ValidationException::class);
        app(OwnershipTransferService::class)->complete($history, $this->admin, '11.000');
    }

    public function test_settled_final_evidence_allows_atomic_ownership_update(): void
    {
        $history = $this->prepare();
        $bill = $this->postFinalBill($history);
        $completed = app(OwnershipTransferService::class)->complete($history, $this->admin, '10.000');

        $this->assertSame(OwnershipHistory::COMPLETED, $completed->status);
        $this->assertSame(2, $this->connection->fresh()->current_ownership_version);
        $this->assertSame('New', $this->meter->fresh()->first_name);
        $this->assertSame('0000123456', $this->meter->fresh()->meter_number);
        $this->assertSame('Previous Owner', $bill->fresh()->owner_snapshot['full_name']);
        $this->assertSame(1, $bill->fresh()->ownership_version);
        $this->assertNotNull($completed->completed_at);
    }

    public function test_duplicate_pending_transfer_is_rejected(): void
    {
        $this->prepare();
        $this->expectException(ValidationException::class);
        $this->prepare();
    }

    public function test_pending_transfer_blocks_other_lifecycle_observation(): void
    {
        $this->prepare();
        $this->expectException(ValidationException::class);
        DB::transaction(fn () => app(LifecycleReadingService::class)->recordFinal(
            $this->meter, $this->admin, ReadingType::DISCONNECTION_FINAL, '2026-06-15', '10.000', 'Disconnect service.'
        ));
    }

    public function test_staff_cannot_prepare_transfer(): void
    {
        $this->expectException(HttpException::class);
        $this->prepare(User::factory()->meterReader()->create());
    }
}
