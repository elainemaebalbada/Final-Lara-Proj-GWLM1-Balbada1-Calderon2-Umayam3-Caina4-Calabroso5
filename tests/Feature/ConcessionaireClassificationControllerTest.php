<?php

namespace Tests\Feature;

use App\Http\Controllers\ConcessionaireClassificationController;
use App\Models\ConcessionaireClassification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ConcessionaireClassificationControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::get(
            '/_test/classifications',
            [ConcessionaireClassificationController::class, 'index']
        )->name('classifications.index');

        Route::get(
            '/_test/classifications/create',
            [ConcessionaireClassificationController::class, 'create']
        )->name('classifications.create');

        Route::post(
            '/_test/classifications',
            [ConcessionaireClassificationController::class, 'store']
        )->name('classifications.store');

        Route::get(
            '/_test/classifications/{classification}/edit',
            [ConcessionaireClassificationController::class, 'edit']
        )->name('classifications.edit');

        Route::put(
            '/_test/classifications/{classification}',
            [ConcessionaireClassificationController::class, 'update']
        )->name('classifications.update');

        Route::patch(
            '/_test/classifications/{classification}/toggle-status',
            [ConcessionaireClassificationController::class, 'toggleStatus']
        )->name('classifications.toggle-status');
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

    private function classificationIds($records): array
    {
        return $records->pluck('id')->all();
    }

    public function test_admin_can_view_classification_listing(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->actingAs($admin)
            ->get(route('classifications.index'))
            ->assertOk()
            ->assertViewIs('classifications.index')
            ->assertViewHas(
                'classifications',
                fn ($records) => $records->contains('id', $classification->id)
            );
    }

    public function test_admin_can_view_creation_form(): void
    {
        $this->actingAs($this->admin())
            ->get(route('classifications.create'))
            ->assertOk()
            ->assertViewIs('classifications.create');
    }

    public function test_admin_can_create_classification(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('classifications.store'), [
                'code' => 'com',
                'name' => 'Commercial',
                'description' => 'Commercial water connections.',
            ])
            ->assertRedirect(route('classifications.index'));

        $this->assertDatabaseHas('concessionaire_classifications', [
            'code' => 'COM',
            'name' => 'Commercial',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);
    }

    public function test_duplicate_code_is_rejected(): void
    {
        $admin = $this->admin();
        $this->classification($admin);

        $this->actingAs($admin)
            ->post(route('classifications.store'), [
                'code' => 'RES',
                'name' => 'Another Classification',
            ])
            ->assertSessionHasErrors('code');
    }

    public function test_duplicate_name_is_rejected(): void
    {
        $admin = $this->admin();
        $this->classification($admin);

        $this->actingAs($admin)
            ->post(route('classifications.store'), [
                'code' => 'COM',
                'name' => 'Residential',
            ])
            ->assertSessionHasErrors('name');
    }

    public function test_admin_can_edit_classification(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->actingAs($admin)
            ->put(route('classifications.update', $classification), [
                'code' => 'RES',
                'name' => 'Updated Residential',
                'description' => 'Updated description.',
            ])
            ->assertRedirect(route('classifications.index'));

        $this->assertDatabaseHas('concessionaire_classifications', [
            'id' => $classification->id,
            'name' => 'Updated Residential',
        ]);
    }

    public function test_admin_can_deactivate_classification(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->actingAs($admin)
            ->patch(route('classifications.toggle-status', $classification))
            ->assertRedirect(route('classifications.index'));

        $this->assertDatabaseHas('concessionaire_classifications', [
            'id' => $classification->id,
            'status' => 'INACTIVE',
        ]);
    }

    public function test_admin_can_reactivate_classification(): void
    {
        $admin = $this->admin();

        $classification = $this->classification($admin, [
            'status' => 'INACTIVE',
        ]);

        $this->actingAs($admin)
            ->patch(route('classifications.toggle-status', $classification));

        $this->assertDatabaseHas('concessionaire_classifications', [
            'id' => $classification->id,
            'status' => 'ACTIVE',
        ]);
    }

    public function test_search_filters_classifications(): void
    {
        $admin = $this->admin();

        $this->classification($admin);

        $commercial = $this->classification($admin, [
            'code' => 'COM',
            'name' => 'Commercial',
        ]);

        $this->actingAs($admin)
            ->get(route('classifications.index', ['search' => 'Commercial']))
            ->assertOk()
            ->assertViewHas(
                'classifications',
                fn ($records) => $records->contains('id', $commercial->id)
                    && $records->count() === 1
            );
    }

    public function test_status_filter_works(): void
    {
        $admin = $this->admin();

        $active = $this->classification($admin);

        $this->classification($admin, [
            'code' => 'COM',
            'name' => 'Commercial',
            'status' => 'INACTIVE',
        ]);

        $this->actingAs($admin)
            ->get(route('classifications.index', ['status' => 'ACTIVE']))
            ->assertOk()
            ->assertViewHas(
                'classifications',
                fn ($records) => $records->contains('id', $active->id)
                    && $records->count() === 1
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Sorting Tests
    |--------------------------------------------------------------------------
    */

    public function test_classifications_can_be_sorted_by_name_ascending(): void
    {
        $admin = $this->admin();

        $zebra = $this->classification($admin, [
            'code' => 'ZEB',
            'name' => 'Zebra',
        ]);

        $alpha = $this->classification($admin, [
            'code' => 'ALP',
            'name' => 'Alpha',
        ]);

        $middle = $this->classification($admin, [
            'code' => 'MID',
            'name' => 'Middle',
        ]);

        $this->actingAs($admin)
            ->get(route('classifications.index', [
                'sort_by' => 'name',
                'sort_direction' => 'asc',
            ]))
            ->assertOk()
            ->assertViewHas(
                'classifications',
                fn ($records) => $this->classificationIds($records) === [
                    $alpha->id,
                    $middle->id,
                    $zebra->id,
                ]
            );
    }

    public function test_classifications_can_be_sorted_by_name_descending(): void
    {
        $admin = $this->admin();

        $zebra = $this->classification($admin, [
            'code' => 'ZEB',
            'name' => 'Zebra',
        ]);

        $alpha = $this->classification($admin, [
            'code' => 'ALP',
            'name' => 'Alpha',
        ]);

        $middle = $this->classification($admin, [
            'code' => 'MID',
            'name' => 'Middle',
        ]);

        $this->actingAs($admin)
            ->get(route('classifications.index', [
                'sort_by' => 'name',
                'sort_direction' => 'desc',
            ]))
            ->assertOk()
            ->assertViewHas(
                'classifications',
                fn ($records) => $this->classificationIds($records) === [
                    $zebra->id,
                    $middle->id,
                    $alpha->id,
                ]
            );
    }

    public function test_classifications_can_be_sorted_by_code_ascending(): void
    {
        $admin = $this->admin();

        $zebra = $this->classification($admin, [
            'code' => 'ZEB',
            'name' => 'Zebra',
        ]);

        $alpha = $this->classification($admin, [
            'code' => 'ALP',
            'name' => 'Alpha',
        ]);

        $middle = $this->classification($admin, [
            'code' => 'MID',
            'name' => 'Middle',
        ]);

        $this->actingAs($admin)
            ->get(route('classifications.index', [
                'sort_by' => 'code',
                'sort_direction' => 'asc',
            ]))
            ->assertOk()
            ->assertViewHas(
                'classifications',
                fn ($records) => $this->classificationIds($records) === [
                    $alpha->id,
                    $middle->id,
                    $zebra->id,
                ]
            );
    }

    public function test_classifications_can_be_sorted_by_code_descending(): void
    {
        $admin = $this->admin();

        $zebra = $this->classification($admin, [
            'code' => 'ZEB',
            'name' => 'Zebra',
        ]);

        $alpha = $this->classification($admin, [
            'code' => 'ALP',
            'name' => 'Alpha',
        ]);

        $middle = $this->classification($admin, [
            'code' => 'MID',
            'name' => 'Middle',
        ]);

        $this->actingAs($admin)
            ->get(route('classifications.index', [
                'sort_by' => 'code',
                'sort_direction' => 'desc',
            ]))
            ->assertOk()
            ->assertViewHas(
                'classifications',
                fn ($records) => $this->classificationIds($records) === [
                    $zebra->id,
                    $middle->id,
                    $alpha->id,
                ]
            );
    }

    public function test_classifications_can_be_sorted_by_status_ascending(): void
    {
        $admin = $this->admin();

        $inactive = $this->classification($admin, [
            'code' => 'INA',
            'name' => 'Inactive',
            'status' => 'INACTIVE',
        ]);

        $active = $this->classification($admin, [
            'code' => 'ACT',
            'name' => 'Active',
            'status' => 'ACTIVE',
        ]);

        $this->actingAs($admin)
            ->get(route('classifications.index', [
                'sort_by' => 'status',
                'sort_direction' => 'asc',
            ]))
            ->assertOk()
            ->assertViewHas(
                'classifications',
                fn ($records) => $this->classificationIds($records) === [
                    $active->id,
                    $inactive->id,
                ]
            );
    }

    public function test_classifications_can_be_sorted_by_status_descending(): void
    {
        $admin = $this->admin();

        $inactive = $this->classification($admin, [
            'code' => 'INA',
            'name' => 'Inactive',
            'status' => 'INACTIVE',
        ]);

        $active = $this->classification($admin, [
            'code' => 'ACT',
            'name' => 'Active',
            'status' => 'ACTIVE',
        ]);

        $this->actingAs($admin)
            ->get(route('classifications.index', [
                'sort_by' => 'status',
                'sort_direction' => 'desc',
            ]))
            ->assertOk()
            ->assertViewHas(
                'classifications',
                fn ($records) => $this->classificationIds($records) === [
                    $inactive->id,
                    $active->id,
                ]
            );
    }

    public function test_classifications_can_be_sorted_by_creation_date_ascending(): void
    {
        $admin = $this->admin();

        $oldest = $this->classification($admin, [
            'code' => 'OLD',
            'name' => 'Oldest',
        ]);

        $oldest->forceFill([
            'created_at' => '2026-01-01 10:00:00',
        ])->saveQuietly();

        $middle = $this->classification($admin, [
            'code' => 'MID',
            'name' => 'Middle',
        ]);

        $middle->forceFill([
            'created_at' => '2026-02-01 10:00:00',
        ])->saveQuietly();

        $newest = $this->classification($admin, [
            'code' => 'NEW',
            'name' => 'Newest',
        ]);

        $newest->forceFill([
            'created_at' => '2026-03-01 10:00:00',
        ])->saveQuietly();

        $this->actingAs($admin)
            ->get(route('classifications.index', [
                'sort_by' => 'created_at',
                'sort_direction' => 'asc',
            ]))
            ->assertOk()
            ->assertViewHas(
                'classifications',
                fn ($records) => $this->classificationIds($records) === [
                    $oldest->id,
                    $middle->id,
                    $newest->id,
                ]
            );
    }

    public function test_classifications_can_be_sorted_by_creation_date_descending(): void
    {
        $admin = $this->admin();

        $oldest = $this->classification($admin, [
            'code' => 'OLD',
            'name' => 'Oldest',
        ]);

        $oldest->forceFill([
            'created_at' => '2026-01-01 10:00:00',
        ])->saveQuietly();

        $middle = $this->classification($admin, [
            'code' => 'MID',
            'name' => 'Middle',
        ]);

        $middle->forceFill([
            'created_at' => '2026-02-01 10:00:00',
        ])->saveQuietly();

        $newest = $this->classification($admin, [
            'code' => 'NEW',
            'name' => 'Newest',
        ]);

        $newest->forceFill([
            'created_at' => '2026-03-01 10:00:00',
        ])->saveQuietly();

        $this->actingAs($admin)
            ->get(route('classifications.index', [
                'sort_by' => 'created_at',
                'sort_direction' => 'desc',
            ]))
            ->assertOk()
            ->assertViewHas(
                'classifications',
                fn ($records) => $this->classificationIds($records) === [
                    $newest->id,
                    $middle->id,
                    $oldest->id,
                ]
            );
    }

    public function test_sorting_works_together_with_search_and_status_filter(): void
    {
        $admin = $this->admin();

        $commercial = $this->classification($admin, [
            'code' => 'COM',
            'name' => 'Commercial',
            'status' => 'ACTIVE',
        ]);

        $residential = $this->classification($admin, [
            'code' => 'RES',
            'name' => 'Residential',
            'status' => 'ACTIVE',
        ]);

        $this->classification($admin, [
            'code' => 'IND',
            'name' => 'Industrial',
            'status' => 'INACTIVE',
        ]);

        $this->actingAs($admin)
            ->get(route('classifications.index', [
                'search' => 'i',
                'status' => 'ACTIVE',
                'sort_by' => 'name',
                'sort_direction' => 'desc',
            ]))
            ->assertOk()
            ->assertViewHas(
                'classifications',
                fn ($records) => $this->classificationIds($records) === [
                    $residential->id,
                    $commercial->id,
                ]
            );
    }

    public function test_invalid_sorting_parameters_fall_back_to_default_order(): void
    {
        $admin = $this->admin();

        $zebra = $this->classification($admin, [
            'code' => 'ZEB',
            'name' => 'Zebra',
        ]);

        $alpha = $this->classification($admin, [
            'code' => 'ALP',
            'name' => 'Alpha',
        ]);

        $this->actingAs($admin)
            ->get(route('classifications.index', [
                'sort_by' => 'invalid_column',
                'sort_direction' => 'invalid_direction',
            ]))
            ->assertOk()
            ->assertViewHas(
                'classifications',
                fn ($records) => $this->classificationIds($records) === [
                    $alpha->id,
                    $zebra->id,
                ]
            );
    }

    public function test_array_sorting_parameters_fall_back_safely(): void
    {
        $admin = $this->admin();

        $this->classification($admin);

        $this->actingAs($admin)
            ->get(route('classifications.index', [
                'sort_by' => ['name'],
                'sort_direction' => ['desc'],
            ]))
            ->assertOk()
            ->assertViewHas('sortBy', 'name')
            ->assertViewHas('sortDirection', 'asc');
    }

    /*
    |--------------------------------------------------------------------------
    | Authorization Tests
    |--------------------------------------------------------------------------
    */

    public function test_staff_cannot_view_creation_form(): void
    {
        $staff = User::factory()->collector()->create();

        $this->actingAs($staff)
            ->get(route('classifications.create'))
            ->assertForbidden();
    }

    public function test_staff_cannot_create_classification(): void
    {
        $staff = User::factory()->collector()->create();

        $this->actingAs($staff)
            ->post(route('classifications.store'), [
                'code' => 'COM',
                'name' => 'Commercial',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('concessionaire_classifications', 0);
    }

    public function test_staff_cannot_edit_classification(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);
        $staff = User::factory()->collector()->create();

        $this->actingAs($staff)
            ->put(route('classifications.update', $classification), [
                'code' => 'RES',
                'name' => 'Unauthorized',
            ])
            ->assertForbidden();
    }

    public function test_staff_cannot_toggle_status(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);
        $staff = User::factory()->collector()->create();

        $this->actingAs($staff)
            ->patch(route('classifications.toggle-status', $classification))
            ->assertForbidden();

        $this->assertDatabaseHas('concessionaire_classifications', [
            'id' => $classification->id,
            'status' => 'ACTIVE',
        ]);
    }

    public function test_guest_cannot_access_creation_form(): void
    {
        $this->get(route('classifications.create'))
            ->assertRedirect(route('login'));
    }
}
