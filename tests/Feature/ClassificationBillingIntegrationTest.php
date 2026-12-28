<?php

namespace Tests\Feature;

use App\Models\ClassificationHistory;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Services\AuditService;
use App\Services\ClassificationHistoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ClassificationBillingIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private ConcessionaireClassification $residential;
    private ConcessionaireClassification $commercial;
    private ServiceConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now('Asia/Manila')->setDate(2026, 6, 15)->startOfDay());
        $this->admin = User::factory()->admin()->create();
        $this->residential = $this->classification('RES', 'Residential');
        $this->commercial = $this->classification('COM', 'Commercial');
        $this->connection = ServiceConnection::create([
            'connection_number' => 'SC-HISTORY-1',
            'service_address' => 'Fictional Street',
            'barangay' => 'Sample',
            'connection_date' => '2026-01-01',
            'status' => 'ACTIVE',
            'registered_by' => $this->admin->id,
            'current_ownership_version' => 1,
        ]);
    }

    private function classification(string $code, string $name): ConcessionaireClassification
    {
        return ConcessionaireClassification::create([
            'code' => $code,
            'name' => $name,
            'status' => 'ACTIVE',
            'created_by' => $this->admin->id,
        ]);
    }

    private function registration(): array
    {
        return [
            'meter_number' => '00012345',
            'service_connection_id' => $this->connection->id,
            'classification_id' => $this->residential->id,
            'first_name' => 'Demo',
            'last_name' => 'Customer',
            'installation_date' => '2026-01-15',
            'initial_reading' => '5.000',
        ];
    }

    private function legacyMeter(): Concessionaire
    {
        return Concessionaire::create([
            ...$this->registration(),
            'status' => 'ACTIVE',
            'registered_by' => $this->admin->id,
        ]);
    }

    private function registerMeter(): void
    {
        $this->actingAs($this->admin)
            ->post(route('concessionaires.store'), $this->registration())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard'));
    }

    public function test_registration_records_initial_history_and_audit(): void
    {
        $this->registerMeter();

        $this->assertDatabaseHas('classification_histories', [
            'meter_number' => '00012345',
            'previous_classification_id' => null,
            'new_classification_id' => $this->residential->id,
            'authorized_by' => $this->admin->id,
        ]);
        $history = ClassificationHistory::where('meter_number', '00012345')->sole();
        $this->assertSame('2026-01-01', $history->effective_period->format('Y-m-d'));
        $this->assertDatabaseHas('activity_logs', [
            'entity_type' => 'CONCESSIONAIRE',
            'entity_key' => '00012345',
            'action' => 'CREATE',
        ]);
    }

    public function test_registration_and_history_roll_back_if_audit_fails(): void
    {
        $this->mock(AuditService::class, function ($mock) {
            $mock->shouldReceive('record')->once()->andThrow(new \RuntimeException('Test audit failure'));
        });
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($this->admin)
                ->post(route('concessionaires.store'), $this->registration());
            $this->fail('Expected audit failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Test audit failure', $exception->getMessage());
        }

        $this->assertDatabaseMissing('concessionaires', ['meter_number' => '00012345']);
        $this->assertDatabaseMissing('classification_histories', ['meter_number' => '00012345']);
    }

    public function test_historical_resolution_preserves_old_and_inactive_assignments(): void
    {
        $this->registerMeter();
        $service = app(ClassificationHistoryService::class);
        $service->recordChange([
            'meter_number' => '00012345',
            'previous_classification_id' => $this->residential->id,
            'new_classification_id' => $this->commercial->id,
            'effective_period' => '2026-07-01',
            'reason' => 'Future-period test assignment.',
            'authorized_by' => $this->admin->id,
        ]);

        $this->residential->update(['status' => 'INACTIVE']);

        $this->assertEquals($this->residential->id, $service->resolveForPeriod('00012345', '2026-06-01')->id);
        $this->assertEquals($this->commercial->id, $service->resolveForPeriod('00012345', '2026-07-01')->id);
    }

    public function test_missing_history_is_not_inferred_from_current_classification(): void
    {
        $this->legacyMeter();
        $this->expectException(ValidationException::class);
        app(ClassificationHistoryService::class)->resolveForPeriod('00012345', '2026-06-01');
    }

    public function test_incomplete_history_is_not_treated_as_an_initial_assignment(): void
    {
        $this->legacyMeter();
        app(ClassificationHistoryService::class)->recordChange([
            'meter_number' => '00012345',
            'previous_classification_id' => $this->residential->id,
            'new_classification_id' => $this->commercial->id,
            'effective_period' => '2026-05-01',
            'reason' => 'Incomplete history fixture.',
            'authorized_by' => $this->admin->id,
        ]);

        $this->expectException(ValidationException::class);
        app(ClassificationHistoryService::class)->resolveForPeriod('00012345', '2026-06-01');
    }

    public function test_initial_assignment_backfill_is_idempotent_and_does_not_delete_history(): void
    {
        $this->legacyMeter();
        $migration = require database_path('migrations/2026_12_28_011223_backfill_missing_initial_classification_histories.php');
        $migration->up();
        $migration->up();
        $migration->down();

        $this->assertDatabaseCount('classification_histories', 1);
        $this->assertEquals(
            $this->residential->id,
            app(ClassificationHistoryService::class)->resolveForPeriod('00012345', '2026-06-01')->id
        );
    }

    public function test_resolution_rejects_period_before_registration(): void
    {
        $this->registerMeter();
        $this->expectException(ValidationException::class);
        app(ClassificationHistoryService::class)->resolveForPeriod('00012345', '2025-12-01');
    }

    public function test_resolution_requires_first_day_of_month(): void
    {
        $this->registerMeter();
        $this->expectException(ValidationException::class);
        app(ClassificationHistoryService::class)->resolveForPeriod('00012345', '2026-06-02');
    }
}
