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

    public function test_admin_can_view_classification_listing(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->actingAs($admin)
            ->get(route('classifications.index'))
            ->assertOk()
            ->assertViewIs('classifications.index')
            ->assertViewHas('classifications', fn ($records) =>
                $records->contains('id', $classification->id)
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
            ->assertViewHas('classifications', fn ($records) =>
                $records->contains('id', $commercial->id)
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
            ->assertViewHas('classifications', fn ($records) =>
                $records->contains('id', $active->id)
                && $records->count() === 1
            );
    }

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
