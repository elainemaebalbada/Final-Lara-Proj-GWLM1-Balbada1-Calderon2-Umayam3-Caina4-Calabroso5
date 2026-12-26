<?php

namespace Tests\Feature;

use App\Http\Controllers\WaterRateController;
use App\Models\ConcessionaireClassification;
use App\Models\User;
use App\Models\WaterRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class WaterRateControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('auth')->group(function () {
            Route::get('/_test/water-rates', fn () => response()->noContent())
                ->name('water-rates.index');

            Route::post('/_test/water-rates', [
                WaterRateController::class,
                'store',
            ])->name('water-rates.store');

            Route::put('/_test/water-rates/{waterRate}', [
                WaterRateController::class,
                'update',
            ])->name('water-rates.update');

            Route::delete('/_test/water-rates/{waterRate}', [
                WaterRateController::class,
                'destroy',
            ])->name('water-rates.destroy');
        });
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function classification(
        User $admin,
        array $attributes = []
    ): ConcessionaireClassification {
        return ConcessionaireClassification::create(array_merge([
            'code' => 'RES',
            'name' => 'Residential',
            'description' => 'Residential water connections.',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ], $attributes));
    }

    private function validTiers(): array
    {
        return [
            [
                'tier_order' => 1,
                'lower_bound' => 0,
                'upper_bound' => 10,
                'rate_per_m3' => 15,
            ],
            [
                'tier_order' => 2,
                'lower_bound' => 10,
                'upper_bound' => 20,
                'rate_per_m3' => 20,
            ],
            [
                'tier_order' => 3,
                'lower_bound' => 20,
                'upper_bound' => null,
                'rate_per_m3' => 25,
            ],
        ];
    }

    private function tariffData(
        ConcessionaireClassification $classification,
        array $overrides = []
    ): array {
        return array_merge([
            'classification_id' => $classification->id,
            'name' => 'Residential Tariff',
            'effective_from' => '2027-01-01',
            'effective_until' => null,
            'description' => 'Initial residential tariff.',
            'tiers' => $this->validTiers(),
        ], $overrides);
    }

    private function existingDraft(
        User $admin,
        ConcessionaireClassification $classification,
        array $attributes = []
    ): WaterRate {
        $waterRate = WaterRate::create(array_merge([
            'classification_id' => $classification->id,
            'name' => 'Residential Tariff',
            'version' => 1,
            'effective_from' => '2027-01-01',
            'effective_until' => null,
            'status' => WaterRate::STATUS_DRAFT,
            'description' => 'Initial draft.',
            'created_by' => $admin->id,
        ], $attributes));

        $waterRate->tiers()->createMany($this->validTiers());

        return $waterRate;
    }

    public function test_admin_can_create_water_rate_draft(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->actingAs($admin)
            ->post(
                route('water-rates.store'),
                $this->tariffData($classification)
            )
            ->assertRedirect(route('water-rates.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('water_rates', [
            'classification_id' => $classification->id,
            'name' => 'Residential Tariff',
            'version' => 1,
            'status' => 'DRAFT',
            'created_by' => $admin->id,
        ]);

        $waterRate = WaterRate::firstOrFail();

        $this->assertDatabaseCount('water_rate_tiers', 3);
        $this->assertSame(3, $waterRate->tiers()->count());
    }

    public function test_tariff_version_increments_per_classification(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->existingDraft($admin, $classification, [
            'effective_from' => '2027-01-01',
            'effective_until' => '2027-03-01',
        ]);

        $this->actingAs($admin)
            ->post(
                route('water-rates.store'),
                $this->tariffData($classification, [
                    'name' => 'Residential Tariff Version 2',
                    'effective_from' => '2027-03-01',
                    'effective_until' => null,
                ])
            )
            ->assertRedirect(route('water-rates.index'))
            ->assertSessionHasNoErrors();

        $secondTariff = WaterRate::query()
            ->where('classification_id', $classification->id)
            ->where('version', 2)
            ->firstOrFail();

        $this->assertSame(
            'Residential Tariff Version 2',
            $secondTariff->name
        );

        $this->assertSame(
            '2027-03-01',
            $secondTariff->effective_from->toDateString()
        );

        $this->assertNull($secondTariff->effective_until);

        $this->assertDatabaseCount('water_rates', 2);
    }

    public function test_admin_can_update_water_rate_draft(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $waterRate = $this->existingDraft(
            $admin,
            $classification
        );

        $updatedTiers = [
            [
                'tier_order' => 1,
                'lower_bound' => 0,
                'upper_bound' => 15,
                'rate_per_m3' => 16,
            ],
            [
                'tier_order' => 2,
                'lower_bound' => 15,
                'upper_bound' => 30,
                'rate_per_m3' => 22,
            ],
            [
                'tier_order' => 3,
                'lower_bound' => 30,
                'upper_bound' => null,
                'rate_per_m3' => 28,
            ],
        ];

        $this->actingAs($admin)
            ->put(
                route('water-rates.update', $waterRate),
                [
                    'name' => 'Updated Residential Tariff',
                    'effective_from' => '2027-02-01',
                    'effective_until' => null,
                    'description' => 'Updated draft.',
                    'tiers' => $updatedTiers,
                ]
            )
            ->assertRedirect(route('water-rates.index'))
            ->assertSessionHasNoErrors();

        $updatedRate = WaterRate::findOrFail($waterRate->id);

        $this->assertSame(
            'Updated Residential Tariff',
            $updatedRate->name
        );

        $this->assertSame(
            '2027-02-01',
            $updatedRate->effective_from->toDateString()
        );

        $this->assertNull($updatedRate->effective_until);

        $this->assertDatabaseCount('water_rate_tiers', 3);

        $this->assertDatabaseHas('water_rate_tiers', [
            'water_rate_id' => $waterRate->id,
            'tier_order' => 1,
            'lower_bound' => '0.000',
            'upper_bound' => '15.000',
            'rate_per_m3' => '16.0000',
        ]);
    }

    public function test_admin_can_delete_water_rate_draft(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $waterRate = $this->existingDraft(
            $admin,
            $classification
        );

        $this->actingAs($admin)
            ->delete(route('water-rates.destroy', $waterRate))
            ->assertRedirect(route('water-rates.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('water_rates', [
            'id' => $waterRate->id,
        ]);

        $this->assertDatabaseCount('water_rate_tiers', 0);
    }

    public function test_active_tariff_cannot_be_updated(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $waterRate = $this->existingDraft(
            $admin,
            $classification,
            ['status' => WaterRate::STATUS_ACTIVE]
        );

        $this->actingAs($admin)
            ->put(
                route('water-rates.update', $waterRate),
                [
                    'name' => 'Modified Active Tariff',
                    'effective_from' => '2027-02-01',
                    'effective_until' => null,
                    'tiers' => $this->validTiers(),
                ]
            )
            ->assertForbidden();

        $this->assertDatabaseHas('water_rates', [
            'id' => $waterRate->id,
            'name' => 'Residential Tariff',
            'status' => WaterRate::STATUS_ACTIVE,
        ]);
    }

    public function test_non_draft_tariff_cannot_be_deleted(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $waterRate = $this->existingDraft(
            $admin,
            $classification,
            ['status' => WaterRate::STATUS_SUPERSEDED]
        );

        $this->actingAs($admin)
            ->delete(route('water-rates.destroy', $waterRate))
            ->assertForbidden();

        $this->assertDatabaseHas('water_rates', [
            'id' => $waterRate->id,
        ]);
    }

    public function test_invalid_progressive_tiers_are_rejected(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $tiers = $this->validTiers();
        $tiers[1]['lower_bound'] = 12;

        $this->actingAs($admin)
            ->post(
                route('water-rates.store'),
                $this->tariffData($classification, [
                    'tiers' => $tiers,
                ])
            )
            ->assertSessionHasErrors('tiers.1.lower_bound');

        $this->assertDatabaseCount('water_rates', 0);
    }

    public function test_effective_start_must_be_month_boundary(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->actingAs($admin)
            ->post(
                route('water-rates.store'),
                $this->tariffData($classification, [
                    'effective_from' => '2027-01-15',
                ])
            )
            ->assertSessionHasErrors('effective_from');

        $this->assertDatabaseCount('water_rates', 0);
    }

    public function test_effective_end_must_be_later_than_start(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->actingAs($admin)
            ->post(
                route('water-rates.store'),
                $this->tariffData($classification, [
                    'effective_until' => '2026-12-01',
                ])
            )
            ->assertSessionHasErrors('effective_until');

        $this->assertDatabaseCount('water_rates', 0);
    }

    public function test_inactive_classification_cannot_receive_new_tariff(): void
    {
        $admin = $this->admin();

        $classification = $this->classification(
            $admin,
            ['status' => 'INACTIVE']
        );

        $this->actingAs($admin)
            ->post(
                route('water-rates.store'),
                $this->tariffData($classification)
            )
            ->assertSessionHasErrors('classification_id');

        $this->assertDatabaseCount('water_rates', 0);
    }

    public function test_staff_cannot_create_water_rate(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $staff = User::factory()->create([
            'role' => 'STAFF',
        ]);

        $this->actingAs($staff)
            ->post(
                route('water-rates.store'),
                $this->tariffData($classification)
            )
            ->assertForbidden();

        $this->assertDatabaseCount('water_rates', 0);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->post('/_test/water-rates')
            ->assertRedirect('/login');
    }
}
