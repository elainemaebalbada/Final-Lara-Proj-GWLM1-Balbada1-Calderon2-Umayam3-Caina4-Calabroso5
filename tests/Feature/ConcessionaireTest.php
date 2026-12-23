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

        // Temporary routes for testing only.
        // Does not modify routes/web.php.
        Route::get(
            '/__testing/concessionaires/create',
            [ConcessionaireController::class, 'create']
        )->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        Route::post(
            '/__testing/concessionaires',
            [ConcessionaireController::class, 'store']
        )->name('concessionaires.store');

        // Refresh route-name lookups after registering test routes.
        Route::getRoutes()->refreshNameLookups();
    }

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

        return [$admin, $classification, $serviceConnection];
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
    // CONTROLLER AND AUTHORIZATION TESTS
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
    // VALIDATION TESTS
    // ==========================================

    public function test_inactive_classification_is_rejected(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $classification->update([
            'status' => 'INACTIVE',
        ]);

        $response = $this->actingAs($admin)
            ->post('/__testing/concessionaires',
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
            ->post('/__testing/concessionaires',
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
            ->post('/__testing/concessionaires',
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
            ->post('/__testing/concessionaires',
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
    // AUDIT LOGGING TESTS
    // ==========================================

    public function test_successful_registration_creates_audit_record(): void
    {
        [$admin, $classification, $serviceConnection] =
            $this->createDependencies();

        $response = $this->actingAs($admin)
            ->post('/__testing/concessionaires',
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
}
