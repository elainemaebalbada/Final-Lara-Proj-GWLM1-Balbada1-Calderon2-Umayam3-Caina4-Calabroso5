<?php

namespace Tests\Unit;

use App\Models\ActivityLog;
use App\Models\ConcessionaireClassification;
use App\Models\User;
use App\Models\WaterRate;
use App\Services\WaterRateActivationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WaterRateActivationServiceTest extends TestCase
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

    private function staff(): User
    {
        return User::factory()->create();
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
            'effective_from' => '2027-02-01',
            'effective_until' => null,
            'status' => WaterRate::STATUS_DRAFT,
            'description' => 'Test residential tariff.',
            'created_by' => $admin->id,
        ], $overrides));
    }

    public function test_admin_can_activate_tariff_effective_today(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $tariff = $this->tariff($admin, $classification);

        $result = $this->service->activate($tariff, $admin);

        $this->assertSame(
            WaterRate::STATUS_ACTIVE,
            $result->status
        );

        $this->assertSame($admin->id, $result->activated_by);

        $this->assertNotNull($result->activated_at);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'ACTIVATE',
            'entity_type' => 'WaterRate',
            'entity_key' => (string) $tariff->id,
        ]);
    }

    public function test_future_tariff_is_scheduled_instead_of_activated(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $tariff = $this->tariff(
            $admin,
            $classification,
            [
                'effective_from' => '2027-03-01',
            ]
        );

        $result = $this->service->activate($tariff, $admin);

        $this->assertSame(
            WaterRate::STATUS_SCHEDULED,
            $result->status
        );

        $this->assertNull($result->activated_by);

        $this->assertNull($result->activated_at);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'SCHEDULE',
            'entity_type' => 'WaterRate',
            'entity_key' => (string) $tariff->id,
        ]);
    }

    public function test_scheduling_does_not_end_existing_active_tariff(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $previous = $this->tariff(
            $admin,
            $classification,
            [
                'name' => 'Previous Residential Tariff',
                'effective_from' => '2027-01-01',
                'status' => WaterRate::STATUS_ACTIVE,
                'activated_by' => $admin->id,
                'activated_at' => now(),
            ]
        );

        $newTariff = $this->tariff(
            $admin,
            $classification,
            [
                'name' => 'New Residential Tariff',
                'version' => 2,
                'effective_from' => '2027-03-01',
            ]
        );

        $this->service->activate($newTariff, $admin);

        $previous->refresh();

        $this->assertSame(
            WaterRate::STATUS_ACTIVE,
            $previous->status
        );

        $this->assertNull($previous->effective_until);

        $this->assertSame(
            WaterRate::STATUS_SCHEDULED,
            $newTariff->fresh()->status
        );
    }

    public function test_due_scheduled_tariff_automatically_activates(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $tariff = $this->tariff(
            $admin,
            $classification,
            [
                'effective_from' => '2027-02-01',
                'status' => WaterRate::STATUS_SCHEDULED,
            ]
        );

        ActivityLog::create([
            'user_id' => $admin->id,
            'actor_role' => $admin->role->value,
            'actor_designation' => null,
            'action' => 'SCHEDULE',
            'entity_type' => 'WaterRate',
            'entity_key' => (string) $tariff->id,
            'description' => 'Approved scheduled tariff.',
        ]);

        $count = $this->service->activateDueScheduled();

        $tariff->refresh();

        $this->assertSame(1, $count);

        $this->assertSame(
            WaterRate::STATUS_ACTIVE,
            $tariff->status
        );

        $this->assertSame($admin->id, $tariff->activated_by);

        $this->assertNotNull($tariff->activated_at);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'ACTIVATE',
            'entity_type' => 'WaterRate',
            'entity_key' => (string) $tariff->id,
        ]);
    }

    public function test_future_scheduled_tariff_is_not_activated_early(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $tariff = $this->tariff(
            $admin,
            $classification,
            [
                'effective_from' => '2027-03-01',
                'status' => WaterRate::STATUS_SCHEDULED,
            ]
        );

        $count = $this->service->activateDueScheduled();

        $this->assertSame(0, $count);

        $this->assertSame(
            WaterRate::STATUS_SCHEDULED,
            $tariff->fresh()->status
        );
    }

    public function test_previous_active_tariff_becomes_superseded(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $previous = $this->tariff(
            $admin,
            $classification,
            [
                'name' => 'Previous Tariff',
                'effective_from' => '2027-01-01',
                'status' => WaterRate::STATUS_ACTIVE,
                'activated_by' => $admin->id,
                'activated_at' => now(),
            ]
        );

        $replacement = $this->tariff(
            $admin,
            $classification,
            [
                'name' => 'Replacement Tariff',
                'version' => 2,
                'effective_from' => '2027-02-01',
            ]
        );

        $this->service->activate($replacement, $admin);

        $this->assertSame(
            WaterRate::STATUS_SUPERSEDED,
            $previous->fresh()->status
        );

        $this->assertSame(
            '2027-02-01',
            $previous->fresh()->effective_until->format('Y-m-d')
        );

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'SUPERSEDE',
            'entity_type' => 'WaterRate',
            'entity_key' => (string) $previous->id,
        ]);
    }

    public function test_staff_cannot_activate_tariff(): void
    {
        $admin = $this->admin();
        $staff = $this->staff();
        $classification = $this->classification($admin);

        $tariff = $this->tariff($admin, $classification);

        $this->expectException(HttpException::class);

        $this->service->activate($tariff, $staff);
    }

    public function test_already_active_tariff_cannot_be_activated_again(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $tariff = $this->tariff(
            $admin,
            $classification,
            [
                'status' => WaterRate::STATUS_ACTIVE,
                'activated_by' => $admin->id,
                'activated_at' => now(),
            ]
        );

        $this->expectException(ValidationException::class);

        $this->service->activate($tariff, $admin);
    }

    public function test_expired_tariff_cannot_be_activated(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $tariff = $this->tariff(
            $admin,
            $classification,
            [
                'effective_from' => '2027-01-01',
                'effective_until' => '2027-02-01',
            ]
        );

        $this->expectException(ValidationException::class);

        $this->service->activate($tariff, $admin);
    }

    public function test_overlapping_scheduled_tariffs_are_rejected(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->tariff(
            $admin,
            $classification,
            [
                'name' => 'First Scheduled Tariff',
                'effective_from' => '2027-03-01',
                'effective_until' => '2027-06-01',
                'status' => WaterRate::STATUS_SCHEDULED,
            ]
        );

        $overlapping = $this->tariff(
            $admin,
            $classification,
            [
                'name' => 'Overlapping Scheduled Tariff',
                'version' => 2,
                'effective_from' => '2027-04-01',
                'effective_until' => '2027-07-01',
            ]
        );

        $this->expectException(ValidationException::class);

        $this->service->activate($overlapping, $admin);
    }

    public function test_automatic_activation_preserves_original_approver(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $tariff = $this->tariff(
            $admin,
            $classification,
            [
                'effective_from' => '2027-03-01',
            ]
        );

        $this->service->activate($tariff, $admin);

        CarbonImmutable::setTestNow('2027-03-01 08:00:00');

        $count = $this->service->activateDueScheduled();

        $tariff->refresh();

        $this->assertSame(1, $count);

        $this->assertSame(
            WaterRate::STATUS_ACTIVE,
            $tariff->status
        );

        // Original approving administrator is preserved.
        $this->assertSame(
            $admin->id,
            $tariff->activated_by
        );

        // The original scheduling record identifies the approver.
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'SCHEDULE',
            'entity_type' => 'WaterRate',
            'entity_key' => (string) $tariff->id,
        ]);

        // Automatic activation is recorded as a system action.
        $activationLog = ActivityLog::query()
            ->where('action', 'ACTIVATE')
            ->where('entity_type', 'WaterRate')
            ->where('entity_key', (string) $tariff->id)
            ->firstOrFail();

        $this->assertNull($activationLog->user_id);

        $this->assertSame(
            $admin->id,
            $activationLog->new_values['activated_by']
        );
    }
}
