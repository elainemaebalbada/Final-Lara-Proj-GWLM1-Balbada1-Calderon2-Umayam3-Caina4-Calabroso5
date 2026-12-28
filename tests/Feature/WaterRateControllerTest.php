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

        Route::middleware(['web', 'auth'])->group(function () {
            Route::get('/_test/water-rates', [
                WaterRateController::class,
                'index',
            ])->name('water-rates.index');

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

    /*
    |--------------------------------------------------------------------------
    | Existing CRUD Tests
    |--------------------------------------------------------------------------
    */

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

        $waterRate = $this->existingDraft($admin, $classification);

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

        $waterRate = $this->existingDraft($admin, $classification);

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
        $this->get('/_test/water-rates')
            ->assertRedirect('/login');

        $this->post('/_test/water-rates')
            ->assertRedirect('/login');
    }

    /*
    |--------------------------------------------------------------------------
    | Tariff Listing Tests
    |--------------------------------------------------------------------------
    */

    public function test_admin_can_view_actual_water_rate_listing(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $waterRate = $this->existingDraft(
            $admin,
            $classification
        );

        $this->actingAs($admin)
            ->get(route('water-rates.index'))
            ->assertOk()
            ->assertViewIs('water-rates.index')
            ->assertViewHas('waterRates', function ($records) use ($waterRate) {
                return $records->contains('id', $waterRate->id);
            })
            ->assertViewHas('statistics')
            ->assertViewHas('classifications');
    }

    public function test_search_filters_by_tariff_name(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $matching = $this->existingDraft(
            $admin,
            $classification,
            ['name' => 'Residential Standard Tariff']
        );

        $this->existingDraft(
            $admin,
            $classification,
            [
                'name' => 'Premium Tariff',
                'version' => 2,
                'effective_from' => '2027-02-01',
            ]
        );

        $this->actingAs($admin)
            ->get(route('water-rates.index', [
                'search' => 'Standard',
            ]))
            ->assertOk()
            ->assertViewHas('waterRates', function ($records) use ($matching) {
                return $records->total() === 1
                    && $records->contains('id', $matching->id);
            });
    }

    public function test_search_filters_by_classification_code_and_name(): void
    {
        $admin = $this->admin();

        $commercial = $this->classification($admin, [
            'code' => 'COM',
            'name' => 'Commercial',
        ]);

        $matching = $this->existingDraft(
            $admin,
            $commercial,
            ['name' => 'Commercial Standard Tariff']
        );

        $residential = $this->classification($admin, [
            'code' => 'RES2',
            'name' => 'Residential Two',
        ]);

        $this->existingDraft($admin, $residential, [
            'name' => 'Another Tariff',
            'version' => 1,
        ]);

        $this->actingAs($admin)
            ->get(route('water-rates.index', [
                'search' => 'COM',
            ]))
            ->assertOk()
            ->assertViewHas('waterRates', function ($records) use ($matching) {
                return $records->total() === 1
                    && $records->contains('id', $matching->id);
            });
    }

    public function test_status_filter_returns_only_matching_tariffs(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $draft = $this->existingDraft(
            $admin,
            $classification,
            ['status' => WaterRate::STATUS_DRAFT]
        );

        $this->existingDraft(
            $admin,
            $classification,
            [
                'status' => WaterRate::STATUS_ACTIVE,
                'version' => 2,
                'effective_from' => '2027-02-01',
            ]
        );

        $this->actingAs($admin)
            ->get(route('water-rates.index', [
                'status' => WaterRate::STATUS_DRAFT,
            ]))
            ->assertOk()
            ->assertViewHas('waterRates', function ($records) use ($draft) {
                return $records->total() === 1
                    && $records->contains('id', $draft->id);
            });
    }

    public function test_classification_filter_returns_only_matching_tariffs(): void
    {
        $admin = $this->admin();

        $residential = $this->classification($admin);

        $commercial = $this->classification($admin, [
            'code' => 'COM',
            'name' => 'Commercial',
        ]);

        $matching = $this->existingDraft($admin, $commercial);

        $this->existingDraft(
            $admin,
            $residential
        );

        $this->actingAs($admin)
            ->get(route('water-rates.index', [
                'classification_id' => $commercial->id,
            ]))
            ->assertOk()
            ->assertViewHas('waterRates', function ($records) use ($matching) {
                return $records->total() === 1
                    && $records->contains('id', $matching->id);
            });
    }

    public function test_tariffs_can_be_sorted_by_name_ascending(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->existingDraft($admin, $classification, [
            'name' => 'Zulu Tariff',
        ]);

        $this->existingDraft($admin, $classification, [
            'name' => 'Alpha Tariff',
            'version' => 2,
            'effective_from' => '2027-02-01',
        ]);

        $this->actingAs($admin)
            ->get(route('water-rates.index', [
                'sort_by' => 'name',
                'sort_direction' => 'asc',
            ]))
            ->assertOk()
            ->assertViewHas('waterRates', function ($records) {
                return $records->first()->name === 'Alpha Tariff';
            })
            ->assertViewHas('sortBy', 'name')
            ->assertViewHas('sortDirection', 'asc');
    }

    public function test_tariffs_can_be_sorted_by_name_descending(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->existingDraft($admin, $classification, [
            'name' => 'Alpha Tariff',
        ]);

        $this->existingDraft($admin, $classification, [
            'name' => 'Zulu Tariff',
            'version' => 2,
            'effective_from' => '2027-02-01',
        ]);

        $this->actingAs($admin)
            ->get(route('water-rates.index', [
                'sort_by' => 'name',
                'sort_direction' => 'desc',
            ]))
            ->assertOk()
            ->assertViewHas('waterRates', function ($records) {
                return $records->first()->name === 'Zulu Tariff';
            })
            ->assertViewHas('sortBy', 'name')
            ->assertViewHas('sortDirection', 'desc');
    }

    public function test_tariffs_can_be_sorted_by_classification(): void
    {
        $admin = $this->admin();

        $residential = $this->classification($admin);

        $commercial = $this->classification($admin, [
            'code' => 'COM',
            'name' => 'Commercial',
        ]);

        $this->existingDraft($admin, $residential);

        $this->existingDraft($admin, $commercial);

        $this->actingAs($admin)
            ->get(route('water-rates.index', [
                'sort_by' => 'classification',
                'sort_direction' => 'asc',
            ]))
            ->assertOk()
            ->assertViewHas('waterRates', function ($records) {
                return $records->first()->classification->name === 'Commercial';
            });
    }

    public function test_invalid_sorting_parameters_fall_back_safely(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->existingDraft($admin, $classification);

        $this->actingAs($admin)
            ->get(route('water-rates.index', [
                'sort_by' => 'invalid_column',
                'sort_direction' => 'sideways',
            ]))
            ->assertOk()
            ->assertViewHas('sortBy', 'effective_from')
            ->assertViewHas('sortDirection', 'desc');
    }

    public function test_tariff_listing_uses_ten_records_per_page(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        for ($version = 1; $version <= 12; $version++) {
            $this->existingDraft($admin, $classification, [
                'name' => "Tariff Version {$version}",
                'version' => $version,
                'effective_from' => sprintf(
                    '%04d-01-01',
                    2027 + $version
                ),
            ]);
        }

        $this->actingAs($admin)
            ->get(route('water-rates.index'))
            ->assertOk()
            ->assertViewHas('waterRates', function ($records) {
                return $records->total() === 12
                    && $records->perPage() === 10
                    && $records->count() === 10;
            });
    }

    public function test_pagination_preserves_search_filter_and_sorting_parameters(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        for ($version = 1; $version <= 12; $version++) {
            $this->existingDraft($admin, $classification, [
                'name' => "Residential Tariff {$version}",
                'version' => $version,
                'effective_from' => sprintf(
                    '%04d-01-01',
                    2027 + $version
                ),
                'status' => WaterRate::STATUS_DRAFT,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('water-rates.index', [
                'search' => 'Residential',
                'status' => WaterRate::STATUS_DRAFT,
                'classification_id' => $classification->id,
                'sort_by' => 'name',
                'sort_direction' => 'asc',
                'page' => 2,
            ]))
            ->assertOk()
            ->assertViewHas('waterRates', function ($records) {
                return $records->currentPage() === 2
                    && $records->total() === 12
                    && $records->count() === 2;
            })
            ->assertSee('search=Residential')
            ->assertSee('sort_by=name')
            ->assertSee('sort_direction=asc')
            ->assertSee('status=DRAFT')
            ->assertSee('classification_id='.$classification->id);
    }

    public function test_array_sorting_parameters_fall_back_safely(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->existingDraft($admin, $classification);

        $this->actingAs($admin)
            ->get('/_test/water-rates?sort_by[]=name&sort_direction[]=asc')
            ->assertOk()
            ->assertViewHas('sortBy', 'effective_from')
            ->assertViewHas('sortDirection', 'desc');
    }
}
