<?php

namespace Tests\Feature;

use App\Http\Controllers\WaterRateController;
use App\Models\ConcessionaireClassification;
use App\Models\User;
use App\Models\WaterRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class WaterRateActivationControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-01-15 10:00:00');

        Route::middleware('auth')->group(function () {
            Route::get(
                '/_test/water-rates',
                fn () => response()->noContent()
            )->name('water-rates.index');

            Route::post(
                '/_test/water-rates/{waterRate}/activate',
                [WaterRateController::class, 'activate']
            )->name('water-rates.activate');
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function staff(): User
    {
        return User::factory()->collector()->create();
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

    private function createWaterRate(
        User $admin,
        ConcessionaireClassification $classification,
        array $attributes = []
    ): WaterRate {
        return WaterRate::create(array_merge([
            'classification_id' => $classification->id,
            'name' => 'Residential Tariff',
            'version' => 1,
            'effective_from' => '2027-01-01',
            'effective_until' => null,
            'status' => WaterRate::STATUS_DRAFT,
            'description' => 'Residential tariff for testing.',
            'created_by' => $admin->id,
            'activated_by' => null,
            'activated_at' => null,
        ], $attributes));
    }

    public function test_admin_can_activate_tariff_effective_today(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $waterRate = $this->createWaterRate(
            $admin,
            $classification
        );

        $this->actingAs($admin)
            ->post(route('water-rates.activate', $waterRate))
            ->assertRedirect(route('water-rates.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas(
                'success',
                'Water tariff successfully activated.'
            );

        $this->assertDatabaseHas('water_rates', [
            'id' => $waterRate->id,
            'status' => WaterRate::STATUS_ACTIVE,
            'activated_by' => $admin->id,
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'ACTIVATE',
            'entity_type' => 'WaterRate',
            'entity_key' => (string) $waterRate->id,
        ]);
    }

    public function test_admin_can_schedule_future_tariff(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $waterRate = $this->createWaterRate(
            $admin,
            $classification,
            [
                'effective_from' => '2027-03-01',
            ]
        );

        $this->actingAs($admin)
            ->post(route('water-rates.activate', $waterRate))
            ->assertRedirect(route('water-rates.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas(
                'success',
                'Water tariff successfully approved and scheduled for future activation.'
            );

        $this->assertDatabaseHas('water_rates', [
            'id' => $waterRate->id,
            'status' => WaterRate::STATUS_SCHEDULED,
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'SCHEDULE',
            'entity_type' => 'WaterRate',
            'entity_key' => (string) $waterRate->id,
        ]);
    }

    public function test_staff_cannot_activate_tariff(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);
        $staff = $this->staff();

        $waterRate = $this->createWaterRate(
            $admin,
            $classification
        );

        $this->actingAs($staff)
            ->post(route('water-rates.activate', $waterRate))
            ->assertForbidden();

        $this->assertDatabaseHas('water_rates', [
            'id' => $waterRate->id,
            'status' => WaterRate::STATUS_DRAFT,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $waterRate = $this->createWaterRate(
            $admin,
            $classification
        );

        $this->post(route('water-rates.activate', $waterRate))
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('water_rates', [
            'id' => $waterRate->id,
            'status' => WaterRate::STATUS_DRAFT,
        ]);
    }

    public function test_already_active_tariff_cannot_be_activated_again(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $waterRate = $this->createWaterRate(
            $admin,
            $classification,
            [
                'status' => WaterRate::STATUS_ACTIVE,
                'activated_by' => $admin->id,
                'activated_at' => now(),
            ]
        );

        $this->actingAs($admin)
            ->from(route('water-rates.index'))
            ->post(route('water-rates.activate', $waterRate))
            ->assertRedirect(route('water-rates.index'))
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('water_rates', [
            'id' => $waterRate->id,
            'status' => WaterRate::STATUS_ACTIVE,
        ]);
    }

    public function test_expired_tariff_cannot_be_activated(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $waterRate = $this->createWaterRate(
            $admin,
            $classification,
            [
                'effective_from' => '2027-01-01',
                'effective_until' => '2027-01-10',
            ]
        );

        $this->actingAs($admin)
            ->from(route('water-rates.index'))
            ->post(route('water-rates.activate', $waterRate))
            ->assertRedirect(route('water-rates.index'))
            ->assertSessionHasErrors('effective_until');

        $this->assertDatabaseHas('water_rates', [
            'id' => $waterRate->id,
            'status' => WaterRate::STATUS_DRAFT,
        ]);
    }

    public function test_previous_active_tariff_becomes_superseded(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $previousRate = $this->createWaterRate(
            $admin,
            $classification,
            [
                'name' => 'Previous Residential Tariff',
                'version' => 1,
                'effective_from' => '2026-01-01',
                'status' => WaterRate::STATUS_ACTIVE,
                'activated_by' => $admin->id,
                'activated_at' => now(),
            ]
        );

        $newRate = $this->createWaterRate(
            $admin,
            $classification,
            [
                'name' => 'New Residential Tariff',
                'version' => 2,
                'effective_from' => '2027-01-01',
            ]
        );

        $this->actingAs($admin)
            ->post(route('water-rates.activate', $newRate))
            ->assertRedirect(route('water-rates.index'))
            ->assertSessionHasNoErrors();

        $previousRate->refresh();

        $this->assertSame(
            WaterRate::STATUS_SUPERSEDED,
            $previousRate->status
        );

        $this->assertSame(
            '2027-01-01',
            $previousRate->effective_until->format('Y-m-d')
        );

        $this->assertDatabaseHas('water_rates', [
            'id' => $newRate->id,
            'status' => WaterRate::STATUS_ACTIVE,
            'activated_by' => $admin->id,
        ]);
    }

    public function test_overlapping_scheduled_tariff_is_rejected(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->createWaterRate(
            $admin,
            $classification,
            [
                'name' => 'Existing Scheduled Tariff',
                'version' => 1,
                'effective_from' => '2027-03-01',
                'effective_until' => '2027-06-01',
                'status' => WaterRate::STATUS_SCHEDULED,
            ]
        );

        $newRate = $this->createWaterRate(
            $admin,
            $classification,
            [
                'name' => 'Overlapping Tariff',
                'version' => 2,
                'effective_from' => '2027-04-01',
                'effective_until' => '2027-07-01',
            ]
        );

        $this->actingAs($admin)
            ->from(route('water-rates.index'))
            ->post(route('water-rates.activate', $newRate))
            ->assertRedirect(route('water-rates.index'))
            ->assertSessionHasErrors('effective_from');

        $this->assertDatabaseHas('water_rates', [
            'id' => $newRate->id,
            'status' => WaterRate::STATUS_DRAFT,
        ]);
    }
}
