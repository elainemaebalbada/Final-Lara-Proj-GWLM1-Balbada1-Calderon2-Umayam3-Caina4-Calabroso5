<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\ConcessionaireClassification;
use App\Models\User;
use App\Models\WaterRate;
use App\Services\WaterRateActivationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivateDueWaterRatesCommandTest extends TestCase
{
    use RefreshDatabase;

    private WaterRateActivationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(WaterRateActivationService::class);

        CarbonImmutable::setTestNow('2027-02-01 10:00:00');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function classification(
        User $admin
    ): ConcessionaireClassification {
        return ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'description' => 'Residential water connections.',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);
    }

    private function tariff(
        User $admin,
        ConcessionaireClassification $classification,
        array $overrides = []
    ): WaterRate {
        return WaterRate::create(array_merge([
            'classification_id' => $classification->id,
            'name' => 'Residential Tariff',
            'version' => 1,
            'effective_from' => '2027-03-01',
            'effective_until' => null,
            'status' => WaterRate::STATUS_DRAFT,
            'description' => 'Test residential tariff.',
            'created_by' => $admin->id,
        ], $overrides));
    }

    private function scheduleTariff(
        User $admin,
        ConcessionaireClassification $classification
    ): WaterRate {
        $tariff = $this->tariff(
            $admin,
            $classification
        );

        return $this->service->activate(
            $tariff,
            $admin
        );
    }

    public function test_command_reports_when_no_scheduled_tariffs_are_due(): void
    {
        $this->artisan('water-rates:activate-due')
            ->expectsOutput('Checking scheduled water tariffs...')
            ->expectsOutput(
                'No scheduled water tariffs are due for activation.'
            )
            ->assertExitCode(Command::SUCCESS);

        $this->assertDatabaseCount('water_rates', 0);
    }

    public function test_command_automatically_activates_due_scheduled_tariffs(): void
    {
        $admin = $this->admin();

        $classification = $this->classification($admin);

        $tariff = $this->scheduleTariff(
            $admin,
            $classification
        );

        $this->assertSame(
            WaterRate::STATUS_SCHEDULED,
            $tariff->status
        );

        // A scheduled tariff has not been activated yet.
        $this->assertNull($tariff->activated_by);
        $this->assertNull($tariff->activated_at);

        // Advance the application date to the tariff's effective date.
        CarbonImmutable::setTestNow('2027-03-01 00:00:00');

        $this->artisan('water-rates:activate-due')
            ->expectsOutput('Checking scheduled water tariffs...')
            ->expectsOutput('Successfully activated 1 water tariff(s).')
            ->assertExitCode(Command::SUCCESS);

        $tariff->refresh();

        $this->assertSame(
            WaterRate::STATUS_ACTIVE,
            $tariff->status
        );

        // Preserve the original approving administrator.
        $this->assertSame(
            $admin->id,
            $tariff->activated_by
        );

        $this->assertNotNull($tariff->activated_at);

        // Automatic activation is recorded as a system action.
        $activationLog = ActivityLog::query()
            ->where('action', 'ACTIVATE')
            ->where('entity_type', 'WaterRate')
            ->where('entity_key', (string) $tariff->id)
            ->first();

        $this->assertNotNull($activationLog);

        $this->assertNull($activationLog->user_id);

        // The original administrator remains in the audit data.
        $this->assertSame(
            $admin->id,
            $activationLog->new_values['activated_by']
        );
    }

    public function test_future_scheduled_tariff_remains_scheduled(): void
    {
        $admin = $this->admin();

        $classification = $this->classification($admin);

        $tariff = $this->scheduleTariff(
            $admin,
            $classification
        );

        $this->artisan('water-rates:activate-due')
            ->expectsOutput('Checking scheduled water tariffs...')
            ->expectsOutput(
                'No scheduled water tariffs are due for activation.'
            )
            ->assertExitCode(Command::SUCCESS);

        $tariff->refresh();

        $this->assertSame(
            WaterRate::STATUS_SCHEDULED,
            $tariff->status
        );

        // Approval does not mean immediate activation.
        $this->assertNull($tariff->activated_by);
        $this->assertNull($tariff->activated_at);

        // The approval itself must still be recorded.
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'SCHEDULE',
            'entity_type' => 'WaterRate',
            'entity_key' => (string) $tariff->id,
        ]);
    }
}
