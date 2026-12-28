<?php

namespace Tests\Feature;

use App\Enums\MeterStatus;
use App\Http\Controllers\ConcessionaireController;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\ServiceConnection;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Tests\TestCase;

class ConcessionaireTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // ==========================================
        // TEMPORARY TEST ROUTES
        // These do not modify routes/web.php.
        // ==========================================

        // Concessionaire Listing
        Route::get(
            '/__testing/concessionaires',
            [ConcessionaireController::class, 'index']
        )->name('concessionaires.index')->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);
        // Registration Form
        Route::get(
            '/__testing/concessionaires/create',
            [ConcessionaireController::class, 'create']
        )->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        // Registration Submission
        Route::post(
            '/__testing/concessionaires',
            [ConcessionaireController::class, 'store']
        )->name('concessionaires.store');

        // Edit Form
        Route::get(
            '/__testing/concessionaires/{concessionaire}/edit',
            [ConcessionaireController::class, 'edit']
        )->name('concessionaires.edit')->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        // Update Submission
        Route::put(
            '/__testing/concessionaires/{concessionaire}',
            [ConcessionaireController::class, 'update']
        )->name('concessionaires.update')->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        // Details Route (redirect destination)
        Route::get(
            '/__testing/concessionaires/{concessionaire}',
            [ConcessionaireController::class, 'show']
        )->name('concessionaires.show');

        // Refresh route-name lookups.
        Route::getRoutes()->refreshNameLookups();
    }


    // ==========================================
    // TEST DATA HELPERS
    // ==========================================

    private function createDependencies(): array
    {
        $admin = User::factory()->admin()->create();

        $classification = ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);

        $serviceConnection = ServiceConnection::create([
            'connection_number' => 'SC-TEST-0001',
            'service_address' => '123 Sample Street',
            'barangay' => 'Doongan',
            'connection_date' => '2026-12-23',
            'status' => 'ACTIVE',
            'registered_by' => $admin->id,
            'current_ownership_version' => 1,
        ]);

        return [
            $admin,
            $classification,
            $serviceConnection,
        ];
    }

    private function createConcessionaire(
        User $admin,
        ConcessionaireClassification $classification,
        ServiceConnection $serviceConnection,
        array $overrides = []
    ): Concessionaire {
        return Concessionaire::create(array_merge([
            'meter_number' => '0000123456',
            'service_connection_id' => $serviceConnection->id,
            'classification_id' => $classification->id,
            'first_name' => 'Juan',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
            'establishment_name' => null,
            'contact_number' => '09123456789',
            'installation_date' => '2026-12-23',
            'initial_reading' => 0.000,
            'status' => MeterStatus::ACTIVE,
            'registered_by' => $admin->id,
        ], $overrides));
    }

    private function validRegistrationData(
        ConcessionaireClassification $classification,
        ServiceConnection $serviceConnection,
        array $overrides = []
    ): array {
        return array_merge([
            'meter_number' => '0000987654',
            'service_connection_id' => $serviceConnection->id,
            'classification_id' => $classification->id,
            'first_name' => 'Maria',
            'middle_name' => 'Santos',
            'last_name' => 'Reyes',
            'establishment_name' => null,
            'contact_number' => '09123456789',
            'installation_date' => now()->toDateString(),
            'initial_reading' => '0.000',
        ], $overrides);
    }

    // ==========================================
    // ORIGINAL MODEL TESTS
    // ==========================================

    public function test_concessionaire_can_be_created(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $concessionaire = $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $this->assertDatabaseHas('concessionaires', [
            'meter_number' => '0000123456',
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'status' => 'ACTIVE',
        ]);

        $this->assertSame(
            '0000123456',
            $concessionaire->getKey()
        );
    }

    public function test_meter_number_preserves_leading_zeros(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $concessionaire = $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $this->assertSame(
            '0000123456',
            $concessionaire->fresh()->meter_number
        );
    }

    public function test_meter_number_must_be_unique(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $this->expectException(QueryException::class);

        $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );
    }

    public function test_concessionaire_belongs_to_classification(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $concessionaire = $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $this->assertTrue(
            $concessionaire->classification->is($classification)
        );
    }

    public function test_concessionaire_belongs_to_service_connection(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $concessionaire = $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $this->assertTrue(
            $concessionaire->serviceConnection->is($serviceConnection)
        );
    }

    public function test_concessionaire_belongs_to_registered_user(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $concessionaire = $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $this->assertTrue(
            $concessionaire->registeredBy->is($admin)
        );
    }

    public function test_concessionaire_status_is_cast_to_enum(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $concessionaire = $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $this->assertSame(
            MeterStatus::ACTIVE,
            $concessionaire->fresh()->status
        );
    }

    // ==========================================
    // ORIGINAL CONTROLLER AND AUTHORIZATION TESTS
    // ==========================================

    public function test_admin_can_view_concessionaire_registration_form(): void
    {
        [$admin] = $this->createDependencies();

        $response = $this->actingAs($admin)
            ->get('/__testing/concessionaires/create');

        $response->assertOk()
            ->assertViewIs('concessionaires.create');
    }

    public function test_staff_cannot_view_registration_form(): void
    {
        $staff = User::factory()->collector()->create();

        $this->actingAs($staff)
            ->get('/__testing/concessionaires/create')
            ->assertForbidden();
    }

    public function test_staff_cannot_register_concessionaire(): void
    {
        $staff = User::factory()->collector()->create();

        $this->actingAs($staff)
            ->post('/__testing/concessionaires', [])
            ->assertForbidden();
    }

    // ==========================================
    // ORIGINAL VALIDATION TESTS
    // ==========================================

    public function test_inactive_classification_is_rejected(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $classification->update([
            'status' => 'INACTIVE',
        ]);

        $response = $this->actingAs($admin)
            ->post(
                '/__testing/concessionaires',
                $this->validRegistrationData(
                    $classification,
                    $serviceConnection
                )
            );

        $response->assertSessionHasErrors('classification_id');

        $this->assertDatabaseMissing('concessionaires', [
            'meter_number' => '0000987654',
        ]);
    }

    public function test_inactive_service_connection_is_rejected(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $serviceConnection->update([
            'status' => 'INACTIVE',
        ]);

        $response = $this->actingAs($admin)
            ->post(
                '/__testing/concessionaires',
                $this->validRegistrationData(
                    $classification,
                    $serviceConnection
                )
            );

        $response->assertSessionHasErrors('service_connection_id');

        $this->assertDatabaseMissing('concessionaires', [
            'meter_number' => '0000987654',
        ]);
    }

    public function test_service_connection_cannot_have_multiple_current_meters(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $response = $this->actingAs($admin)
            ->post(
                '/__testing/concessionaires',
                $this->validRegistrationData(
                    $classification,
                    $serviceConnection
                )
            );

        $response->assertSessionHasErrors('service_connection_id');

        $this->assertDatabaseMissing('concessionaires', [
            'meter_number' => '0000987654',
        ]);
    }

    public function test_negative_initial_reading_is_rejected(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $response = $this->actingAs($admin)
            ->post(
                '/__testing/concessionaires',
                $this->validRegistrationData(
                    $classification,
                    $serviceConnection,
                    ['initial_reading' => '-1.000']
                )
            );

        $response->assertSessionHasErrors('initial_reading');

        $this->assertDatabaseMissing('concessionaires', [
            'meter_number' => '0000987654',
        ]);
    }

    // ==========================================
    // ORIGINAL REGISTRATION AUDIT TEST
    // ==========================================

    public function test_successful_registration_creates_audit_record(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $response = $this->actingAs($admin)
            ->post(
                '/__testing/concessionaires',
                $this->validRegistrationData(
                    $classification,
                    $serviceConnection
                )
            );

        $response->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('concessionaires', [
            'meter_number' => '0000987654',
            'status' => 'ACTIVE',
            'registered_by' => $admin->id,
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'CREATE',
            'entity_type' => 'CONCESSIONAIRE',
            'entity_key' => '0000987654',
        ]);
    }

    // ==========================================
    // CONCESSIONAIRE UPDATE TESTS
    // ==========================================

    public function test_admin_can_view_concessionaire_edit_form(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $concessionaire = $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $response = $this->actingAs($admin)
            ->get(
                '/__testing/concessionaires/'
                . $concessionaire->meter_number
                . '/edit'
            );

        $response->assertOk()
            ->assertViewIs('concessionaires.edit');
    }

    public function test_staff_cannot_view_concessionaire_edit_form(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $concessionaire = $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $staff = User::factory()->collector()->create();

        $this->actingAs($staff)
            ->get(
                '/__testing/concessionaires/'
                . $concessionaire->meter_number
                . '/edit'
            )
            ->assertForbidden();
    }

    public function test_staff_cannot_update_concessionaire(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $concessionaire = $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $staff = User::factory()->collector()->create();

        $this->actingAs($staff)
            ->put(
                '/__testing/concessionaires/'
                . $concessionaire->meter_number,
                [
                    'first_name' => 'Updated',
                    'middle_name' => 'Test',
                    'last_name' => 'Customer',
                ]
            )
            ->assertForbidden();

        $this->assertDatabaseHas('concessionaires', [
            'meter_number' => $concessionaire->meter_number,
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
        ]);
    }

    public function test_admin_can_update_concessionaire_information(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $concessionaire = $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $response = $this->actingAs($admin)
            ->put(
                '/__testing/concessionaires/'
                . $concessionaire->meter_number,
                [
                    'first_name' => 'Juan Carlos',
                    'middle_name' => 'Santos',
                    'last_name' => 'Dela Cruz',
                    'establishment_name' => 'Sample Business',
                    'contact_number' => '09987654321',
                ]
            );

        $response->assertRedirect(
            route(
                'concessionaires.show',
                $concessionaire->meter_number
            )
        );

        $this->assertDatabaseHas('concessionaires', [
            'meter_number' => $concessionaire->meter_number,
            'first_name' => 'Juan Carlos',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
            'establishment_name' => 'Sample Business',
            'contact_number' => '09987654321',
        ]);
    }

    public function test_concessionaire_update_rejects_invalid_information(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $concessionaire = $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $response = $this->actingAs($admin)
            ->put(
                '/__testing/concessionaires/'
                . $concessionaire->meter_number,
                [
                    'first_name' => '',
                    'middle_name' => 'Santos',
                    'last_name' => '',
                    'establishment_name' => str_repeat('A', 151),
                    'contact_number' => '09123456789',
                ]
            );

        $response->assertSessionHasErrors([
            'first_name',
            'last_name',
            'establishment_name',
        ]);

        $this->assertDatabaseHas('concessionaires', [
            'meter_number' => $concessionaire->meter_number,
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
        ]);
    }


    public function test_update_does_not_change_protected_meter_information(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $concessionaire = $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $originalMeterNumber = $concessionaire->meter_number;

        // Attempt to update customer information while submitting
        // unauthorized changes to protected meter fields.
        $this->actingAs($admin)
            ->put(
                '/__testing/concessionaires/'
                . $concessionaire->meter_number,
                [
                    'first_name' => 'Juan Updated',
                    'middle_name' => 'Santos',
                    'last_name' => 'Dela Cruz',

                    // Protected fields must not be changed.
                    'meter_number' => '9999999999',
                    'service_connection_id' => 999,
                    'classification_id' => 999,
                    'installation_date' => '2026-01-01',
                    'initial_reading' => '999.000',
                    'status' => 'REPLACED',
                    'registered_by' => 999,
                ]
            );

        // Retrieve the updated concessionaire from the database.
        $updated = $concessionaire->fresh();

        // Confirm customer information was updated.
        $this->assertSame(
            'Juan Updated',
            $updated->first_name
        );

        // Confirm protected information remains unchanged.
        $this->assertSame(
            $originalMeterNumber,
            $updated->meter_number
        );

        $this->assertSame(
            $serviceConnection->id,
            $updated->service_connection_id
        );

        $this->assertSame(
            $classification->id,
            $updated->classification_id
        );

        $this->assertSame(
            '2026-12-23',
            $updated->installation_date->format('Y-m-d')
        );

        $this->assertSame(
            '0.000',
            $updated->initial_reading
        );

        $this->assertSame(
            MeterStatus::ACTIVE,
            $updated->status
        );

        $this->assertSame(
            $admin->id,
            $updated->registered_by
        );

        // Confirm the attempted replacement meter number
        // was never created.
        $this->assertDatabaseMissing('concessionaires', [
            'meter_number' => '9999999999',
        ]);
    }


    // ==========================================
    // UPDATE AUDIT LOGGING TESTS
    // ==========================================

    public function test_successful_update_creates_audit_record(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $concessionaire = $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $this->actingAs($admin)
            ->put(
                '/__testing/concessionaires/'
                . $concessionaire->meter_number,
                [
                    'first_name' => 'Juan Updated',
                    'middle_name' => 'Santos',
                    'last_name' => 'Dela Cruz',
                    'establishment_name' => null,
                    'contact_number' => '09987654321',
                ]
            )
            ->assertRedirect(
                route(
                    'concessionaires.show',
                    $concessionaire->meter_number
                )
            );

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'UPDATE',
            'entity_type' => 'CONCESSIONAIRE',
            'entity_key' => $concessionaire->meter_number,
        ]);
    }

    // ==========================================
    // CONCESSIONAIRE LISTING TESTS
    // ==========================================

    public function test_authenticated_admin_can_view_concessionaire_listing(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $response = $this->actingAs($admin)
            ->get('/__testing/concessionaires');

        $response->assertOk()
            ->assertViewIs('concessionaires.index')
            ->assertViewHas('concessionaires');
    }

    public function test_concessionaire_search_finds_meter_number(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $response = $this->actingAs($admin)
            ->get('/__testing/concessionaires?search=0000123456');

        $response->assertOk();

        $results = $response->viewData('concessionaires');

        $this->assertCount(1, $results);
        $this->assertSame(
            '0000123456',
            $results->first()->meter_number
        );
    }

    public function test_concessionaire_search_is_case_insensitive(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $response = $this->actingAs($admin)
            ->get('/__testing/concessionaires?search=JUAN');

        $response->assertOk();

        $results = $response->viewData('concessionaires');

        $this->assertCount(1, $results);

        $this->assertSame(
            'Juan',
            $results->first()->first_name
        );
    }

    public function test_concessionaire_can_be_filtered_by_meter_status(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection,
            [
                'meter_number' => '0000000001',
                'status' => MeterStatus::ACTIVE,
            ]
        );

        $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection,
            [
                'meter_number' => '0000000002',
                'status' => MeterStatus::DISCONNECTED,
            ]
        );

        $response = $this->actingAs($admin)
            ->get('/__testing/concessionaires?status=ACTIVE');

        $response->assertOk();

        $results = $response->viewData('concessionaires');

        $this->assertCount(1, $results);

        $this->assertSame(
            MeterStatus::ACTIVE,
            $results->first()->status
        );
    }

    public function test_concessionaires_can_be_sorted_by_meter_number(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection,
            ['meter_number' => '0000000002']
        );

        $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection,
            ['meter_number' => '0000000001']
        );

        $response = $this->actingAs($admin)
            ->get(
                '/__testing/concessionaires?sort=meter_number&direction=asc'
            );

        $response->assertOk();

        $results = $response->viewData('concessionaires');

        $this->assertSame(
            '0000000001',
            $results->first()->meter_number
        );

        $this->assertSame(
            '0000000002',
            $results->last()->meter_number
        );
    }

    public function test_concessionaire_listing_is_paginated(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        for ($i = 1; $i <= 12; $i++) {

            $this->createConcessionaire(
                $admin,
                $classification,
                $serviceConnection,
                [
                    'meter_number' => str_pad(
                        (string) $i,
                        10,
                        '0',
                        STR_PAD_LEFT
                    ),
                ]
            );

        }

        $response = $this->actingAs($admin)
            ->get('/__testing/concessionaires');

        $response->assertOk();

        $results = $response->viewData('concessionaires');

        $this->assertSame(12, $results->total());
        $this->assertSame(10, $results->perPage());
        $this->assertCount(10, $results->items());

        // Verify the second page.
        $secondPage = $this->actingAs($admin)
            ->get('/__testing/concessionaires?page=2');

        $secondPage->assertOk();

        $secondPageResults = $secondPage->viewData('concessionaires');

        $this->assertCount(2, $secondPageResults->items());
    }

    public function test_concessionaire_listing_handles_empty_search_results(): void
    {
        [$admin] = $this->createDependencies();

        $response = $this->actingAs($admin)
            ->get(
                '/__testing/concessionaires?search=NONEXISTENTCUSTOMER'
            );

        $response->assertOk()
            ->assertViewIs('concessionaires.index');

        $results = $response->viewData('concessionaires');

        $this->assertCount(0, $results);
        $this->assertSame(0, $results->total());
    }

    public function test_invalid_sort_parameters_use_safe_defaults(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $this->createConcessionaire(
            $admin,
            $classification,
            $serviceConnection
        );

        $response = $this->actingAs($admin)
            ->get(
                '/__testing/concessionaires?sort=unauthorized_column&direction=invalid'
            );

        $response->assertOk();

        $this->assertSame(
            'meter_number',
            $response->viewData('sort')
        );

        $this->assertSame(
            'asc',
            $response->viewData('direction')
        );
    }

}
