<?php

namespace Tests\Feature;

use App\Http\Controllers\WaterRateController;
use App\Models\ConcessionaireClassification;
use App\Models\User;
use App\Models\WaterRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class WaterRateOverlapControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('auth')->group(function () {
            Route::post('/_test/water-rates', [
                WaterRateController::class,
                'store',
            ])->name('water-rates.store');

            Route::put('/_test/water-rates/{waterRate}', [
                WaterRateController::class,
                'update',
            ])->name('water-rates.update');
        });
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
            'description' => 'Residential classification.',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);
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
            'description' => 'Test draft.',
            'created_by' => $admin->id,
        ], $attributes));

        $waterRate->tiers()->createMany($this->validTiers());

        return $waterRate;
    }

    private function tariffData(
        ConcessionaireClassification $classification,
        array $overrides = []
    ): array {
        return array_merge([
            'classification_id' => $classification->id,
            'name' => 'New Residential Tariff',
            'effective_from' => '2027-01-01',
            'effective_until' => null,
            'description' => 'Test tariff.',
            'tiers' => $this->validTiers(),
        ], $overrides);
    }

    public function test_overlapping_tariff_creation_is_rejected(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->existingDraft($admin, $classification);

        $this->from('/_test/water-rates')
            ->actingAs($admin)
            ->post(
                route('water-rates.store'),
                $this->tariffData($classification, [
                    'name' => 'Overlapping Tariff',
                    'effective_from' => '2027-03-01',
                    'effective_until' => '2027-06-01',
                ])
            )
            ->assertSessionHasErrors('effective_from');

        $this->assertDatabaseCount('water_rates', 1);
    }

    public function test_overlapping_tariff_update_is_rejected(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $firstTariff = $this->existingDraft(
            $admin,
            $classification,
            [
                'version' => 1,
                'effective_from' => '2027-01-01',
                'effective_until' => '2027-03-01',
            ]
        );

        $this->existingDraft(
            $admin,
            $classification,
            [
                'version' => 2,
                'name' => 'Second Residential Tariff',
                'effective_from' => '2027-03-01',
                'effective_until' => null,
            ]
        );

        $this->from('/_test/water-rates')
            ->actingAs($admin)
            ->put(
                route('water-rates.update', $firstTariff),
                [
                    'name' => 'Updated Residential Tariff',
                    'effective_from' => '2027-02-01',
                    'effective_until' => '2027-04-01',
                    'description' => 'Overlapping update.',
                    'tiers' => $this->validTiers(),
                ]
            )
            ->assertSessionHasErrors('effective_from');

        $unchangedTariff = $firstTariff->fresh();

        $this->assertSame(
            '2027-01-01',
            $unchangedTariff->effective_from->toDateString()
        );

        $this->assertSame(
            '2027-03-01',
            $unchangedTariff->effective_until->toDateString()
        );

        $this->assertDatabaseCount('water_rates', 2);
    }
}
