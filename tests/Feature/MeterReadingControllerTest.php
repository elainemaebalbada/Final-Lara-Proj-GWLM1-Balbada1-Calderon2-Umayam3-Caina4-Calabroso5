<?php

namespace Tests\Feature;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Enums\ReadingStatus;
use App\Enums\ReadingType;
use App\Http\Controllers\MeterReadingController;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\MeterReading;
use App\Models\ServiceConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Tests\TestCase;

class MeterReadingControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // ==========================================
        // TEMPORARY TEST ROUTES
        // These do not modify routes/web.php.
        // ==========================================

        Route::get(
            '/__testing/meter-readings',
            [MeterReadingController::class, 'index']
        )->name('meter-readings.index')->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        Route::get(
            '/__testing/meter-readings/create',
            [MeterReadingController::class, 'create']
        )->name('meter-readings.create')->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        Route::post(
            '/__testing/meter-readings',
            [MeterReadingController::class, 'store']
        )->name('meter-readings.store')->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        Route::get(
            '/__testing/meter-readings/{meterReading}',
            [MeterReadingController::class, 'show']
        )->name('meter-readings.show');

        Route::patch(
            '/__testing/meter-readings/{meterReading}/submit',
            [MeterReadingController::class, 'submit']
        )->name('meter-readings.submit')->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        Route::patch(
            '/__testing/meter-readings/{meterReading}/clear-flag',
            [MeterReadingController::class, 'clearFlag']
        )->name('meter-readings.clear-flag')->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        Route::patch(
            '/__testing/meter-readings/{meterReading}/complete-reconnection',
            [MeterReadingController::class, 'completeReconnection']
        )->name('meter-readings.complete-reconnection')->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        Route::getRoutes()->refreshNameLookups();
    }

    // ==========================================
    // TEST DATA HELPERS
    // ==========================================

    private function createAdmin(): User
    {
        return User::factory()->admin()->create();
    }

    private function createStaff(): User
    {
        return User::factory()->meterReader()->create();
    }

    private function createDependencies(): array
    {
        $admin = $this->createAdmin();

        $classification = ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);

        $connection = ServiceConnection::create([
            'connection_number' => 'SC-CONTROLLER-0001',
            'service_address' => '123 Sample Street',
            'barangay' => 'Doongan',
            'connection_date' => now()->subDays(10)->toDateString(),
            'status' => ConnectionStatus::ACTIVE,
            'registered_by' => $admin->id,
            'current_ownership_version' => 1,
        ]);

        $meter = Concessionaire::create([
            'meter_number' => '0000123456',
            'service_connection_id' => $connection->id,
            'classification_id' => $classification->id,
            'first_name' => 'Juan',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
            'establishment_name' => null,
            'contact_number' => '09123456789',
            'installation_date' => now()->subDays(10)->toDateString(),
            'initial_reading' => '100.000',
            'status' => MeterStatus::ACTIVE,
            'registered_by' => $admin->id,
        ]);

        return [$admin, $connection, $meter];
    }

    private function createReading(
        Concessionaire $meter,
        User $user,
        array $overrides = []
    ): MeterReading {
        return MeterReading::create(array_merge([
            'meter_number' => $meter->meter_number,
            'billing_period' => now()->startOfMonth()->toDateString(),
            'reading_type' => ReadingType::REGULAR,
            'previous_reading_id' => null,
            'previous_reading' => '100.000',
            'current_reading' => '125.000',
            'consumption' => '25.000',
            'reading_date' => now()->subDay()->toDateString(),
            'status' => ReadingStatus::DRAFT,
            'is_abnormal' => false,
            'remarks' => 'Controller test reading.',
            'recorded_by' => $user->id,
            'verified_by' => null,
            'verified_at' => null,
        ], $overrides));
    }

    private function validReadingData(
        Concessionaire $meter,
        array $overrides = []
    ): array {
        return array_merge([
            'meter_number' => $meter->meter_number,
            'reading_type' => 'REGULAR',
            'reading_date' => now()->subDay()->toDateString(),
            'billing_period' => now()->startOfMonth()->toDateString(),
            'current_reading' => '125.000',
            'remarks' => 'Regular monthly meter reading.',
        ], $overrides);
    }

    // ==========================================
    // INDEX / LISTING TESTS
    // ==========================================

    public function test_authenticated_employee_can_view_meter_readings(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $this->createReading($meter, $admin);

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.index'));

        $response->assertOk();

        $response->assertViewIs('meter-readings.index');

        $response->assertSee('Meter Readings');
        $response->assertSee($meter->meter_number);
    }

    public function test_meter_reading_listing_displays_empty_state(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.index'));

        $response->assertOk();

        $response->assertSee('No meter readings found.');
    }

    public function test_meter_reading_search_finds_meter_number(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $this->createReading($meter, $admin);

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.index', [
                'search' => '0000123456',
            ]));

        $response->assertOk();

        $response->assertSee($meter->meter_number);
    }

    public function test_meter_reading_search_is_case_insensitive(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $this->createReading($meter, $admin);

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.index', [
                'search' => 'JUAN',
            ]));

        $response->assertOk();

        $response->assertSee('Juan');
    }

    public function test_meter_reading_can_be_filtered_by_status(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $this->createReading($meter, $admin);

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.index', [
                'status' => 'DRAFT',
            ]));

        $response->assertOk();

        $response->assertSee($meter->meter_number);
    }

    public function test_meter_reading_can_be_filtered_by_type(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $this->createReading($meter, $admin);

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.index', [
                'reading_type' => 'REGULAR',
            ]));

        $response->assertOk();

        $response->assertSee($meter->meter_number);
    }

    public function test_meter_reading_can_be_filtered_by_meter_number(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $this->createReading($meter, $admin);

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.index', [
                'meter_number' => $meter->meter_number,
            ]));

        $response->assertOk();

        $response->assertSee($meter->meter_number);
    }

    public function test_invalid_status_filter_does_not_crash_listing(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.index', [
                'status' => 'INVALID_STATUS',
            ]));

        $response->assertOk();
    }

    public function test_invalid_reading_type_filter_does_not_crash_listing(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.index', [
                'reading_type' => 'INVALID_TYPE',
            ]));

        $response->assertOk();
    }

    public function test_invalid_sort_parameters_use_safe_defaults(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $this->createReading($meter, $admin);

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.index', [
                'sort' => 'invalid_column',
                'direction' => 'invalid_direction',
            ]));

        $response->assertOk();
    }

    public function test_meter_reading_listing_preserves_query_filters(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $this->createReading($meter, $admin);

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.index', [
                'status' => 'DRAFT',
                'sort' => 'reading_date',
                'direction' => 'desc',
            ]));

        $response->assertOk();

        $response->assertViewHas('filters', function ($filters) {
            return $filters['status'] === 'DRAFT'
                && $filters['sort'] === 'reading_date'
                && $filters['direction'] === 'desc';
        });
    }

    // ==========================================
    // CREATE FORM TESTS
    // ==========================================

    public function test_authenticated_employee_can_view_reading_form(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.create'));

        $response->assertOk();

        $response->assertViewIs('meter-readings.create');

        $response->assertSee('Record Meter Reading');
        $response->assertSee($meter->meter_number);
    }

    public function test_reading_form_contains_supported_reading_types(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.create'));

        $response->assertOk();

        $response->assertSee('Initial Reading');
        $response->assertSee('Regular Reading');
        $response->assertSee('Reconnection Baseline');
    }

    // ==========================================
    // STORE / REGISTRATION TESTS
    // ==========================================

    public function test_employee_can_register_regular_reading(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $staff = $this->createStaff();

        $response = $this->actingAs($staff)
            ->post(route('meter-readings.store'), [
                'meter_number' => $meter->meter_number,
                'reading_type' => 'REGULAR',
                'reading_date' => now()->subDay()->toDateString(),
                'billing_period' => now()->startOfMonth()->toDateString(),
                'current_reading' => '125.000',
                'remarks' => 'Monthly reading.',
            ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('meter_readings', [
            'meter_number' => $meter->meter_number,
            'reading_type' => 'REGULAR',
            'status' => 'DRAFT',
            'recorded_by' => $staff->id,
        ]);
    }

    public function test_regular_reading_registration_redirects_to_details(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $staff = $this->createStaff();

        $response = $this->actingAs($staff)
            ->post(route('meter-readings.store'), [
                'meter_number' => $meter->meter_number,
                'reading_type' => 'REGULAR',
                'reading_date' => now()->subDay()->toDateString(),
                'billing_period' => now()->startOfMonth()->toDateString(),
                'current_reading' => '125.000',
            ]);

        $reading = MeterReading::where(
            'meter_number',
            $meter->meter_number
        )->firstOrFail();

        $response->assertRedirect(
            route('meter-readings.show', $reading)
        );
    }

    public function test_initial_reading_can_be_registered(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $response = $this->actingAs($admin)
            ->post(route('meter-readings.store'), [
                'meter_number' => $meter->meter_number,
                'reading_type' => 'INITIAL',
                'reading_date' => now()->subDay()->toDateString(),
            ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('meter_readings', [
            'meter_number' => $meter->meter_number,
            'reading_type' => 'INITIAL',
            'current_reading' => '100.000',
            'status' => 'SUBMITTED',
        ]);
    }

    public function test_regular_reading_requires_billing_period(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $response = $this->actingAs($admin)
            ->post(route('meter-readings.store'), [
                'meter_number' => $meter->meter_number,
                'reading_type' => 'REGULAR',
                'reading_date' => now()->subDay()->toDateString(),
                'current_reading' => '125.000',
            ]);

        $response->assertSessionHasErrors('billing_period');
    }

    public function test_regular_reading_requires_current_reading(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $response = $this->actingAs($admin)
            ->post(route('meter-readings.store'), [
                'meter_number' => $meter->meter_number,
                'reading_type' => 'REGULAR',
                'reading_date' => now()->subDay()->toDateString(),
                'billing_period' => now()->startOfMonth()->toDateString(),
            ]);

        $response->assertSessionHasErrors('current_reading');
    }

    public function test_reading_registration_rejects_invalid_meter_number(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)
            ->post(route('meter-readings.store'), [
                'meter_number' => 'INVALID-METER',
                'reading_type' => 'REGULAR',
                'reading_date' => now()->subDay()->toDateString(),
                'billing_period' => now()->startOfMonth()->toDateString(),
                'current_reading' => '125.000',
            ]);

        $response->assertSessionHasErrors('meter_number');
    }

    public function test_reading_registration_rejects_invalid_reading_type(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $response = $this->actingAs($admin)
            ->post(route('meter-readings.store'), [
                'meter_number' => $meter->meter_number,
                'reading_type' => 'INVALID_TYPE',
                'reading_date' => now()->subDay()->toDateString(),
                'current_reading' => '125.000',
            ]);

        $response->assertSessionHasErrors('reading_type');
    }

    public function test_reading_registration_rejects_missing_required_fields(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)
            ->post(route('meter-readings.store'), []);

        $response->assertSessionHasErrors([
            'meter_number',
            'reading_type',
            'reading_date',
        ]);
    }

    public function test_reading_registration_rejects_negative_current_reading(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $response = $this->actingAs($admin)
            ->post(route('meter-readings.store'), [
                'meter_number' => $meter->meter_number,
                'reading_type' => 'REGULAR',
                'reading_date' => now()->subDay()->toDateString(),
                'billing_period' => now()->startOfMonth()->toDateString(),
                'current_reading' => '-10',
            ]);

        $response->assertSessionHasErrors('current_reading');
    }

    public function test_reading_registration_rejects_more_than_three_decimal_places(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $response = $this->actingAs($admin)
            ->post(route('meter-readings.store'), [
                'meter_number' => $meter->meter_number,
                'reading_type' => 'REGULAR',
                'reading_date' => now()->subDay()->toDateString(),
                'billing_period' => now()->startOfMonth()->toDateString(),
                'current_reading' => '125.1234',
            ]);

        $response->assertSessionHasErrors('current_reading');
    }

    // ==========================================
    // SHOW / DETAILS TESTS
    // ==========================================

    public function test_authenticated_employee_can_view_reading_details(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $reading = $this->createReading($meter, $admin);

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.show', $reading));

        $response->assertOk();

        $response->assertViewIs('meter-readings.show');

        $response->assertSee($meter->meter_number);
        $response->assertSee('Meter Reading Details');
        $response->assertSee('Juan Dela Cruz');
    }

    public function test_reading_details_display_consumption(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $reading = $this->createReading($meter, $admin);

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.show', $reading));

        $response->assertOk();

        $response->assertSee('Consumption');
        $response->assertSee('25.000');
    }

    public function test_reading_details_display_previous_reading_information(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $reading = $this->createReading($meter, $admin);

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.show', $reading));

        $response->assertOk();

        $response->assertSee('Previous Reading');
        $response->assertSee('100.000');
    }

    public function test_draft_regular_reading_displays_submit_action(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $reading = $this->createReading($meter, $admin);

        $response = $this->actingAs($admin)
            ->get(route('meter-readings.show', $reading));

        $response->assertOk();

        $response->assertSee('Submit Reading');
    }

    // ==========================================
    // SUBMISSION TESTS
    // ==========================================

    public function test_employee_can_submit_draft_reading(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->createReading($meter, $staff);

        $response = $this->actingAs($staff)
            ->patch(route('meter-readings.submit', $reading));

        $response->assertRedirect(
            route('meter-readings.show', $reading)
        );

        $this->assertDatabaseHas('meter_readings', [
            'id' => $reading->id,
            'status' => 'SUBMITTED',
        ]);
    }

    public function test_submitting_already_submitted_reading_is_rejected(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->createReading($meter, $staff, [
            'status' => ReadingStatus::SUBMITTED,
        ]);

        $response = $this->actingAs($staff)
            ->patch(route('meter-readings.submit', $reading));

        $response->assertSessionHasErrors();
    }

    // ==========================================
    // ABNORMAL READING REVIEW TESTS
    // ==========================================

    public function test_administrator_can_clear_abnormal_reading_flag(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->createReading($meter, $staff, [
            'status' => ReadingStatus::FLAGGED,
            'is_abnormal' => true,
        ]);

        $response = $this->actingAs($admin)
            ->patch(
                route('meter-readings.clear-flag', $reading),
                [
                    'reason' => 'Verified abnormal meter movement.',
                ]
            );

        $response->assertRedirect(
            route('meter-readings.show', $reading)
        );

        $this->assertDatabaseHas('meter_readings', [
            'id' => $reading->id,
            'status' => 'SUBMITTED',
            'is_abnormal' => false,
            'verified_by' => $admin->id,
        ]);
    }

    public function test_staff_cannot_clear_abnormal_reading_flag(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->createReading($meter, $staff, [
            'status' => ReadingStatus::FLAGGED,
            'is_abnormal' => true,
        ]);

        $response = $this->actingAs($staff)
            ->patch(
                route('meter-readings.clear-flag', $reading),
                [
                    'reason' => 'Unauthorized review attempt.',
                ]
            );

        $response->assertForbidden();
    }

    public function test_clearing_abnormal_flag_requires_reason(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->createReading($meter, $staff, [
            'status' => ReadingStatus::FLAGGED,
            'is_abnormal' => true,
        ]);

        $response = $this->actingAs($admin)
            ->patch(
                route('meter-readings.clear-flag', $reading),
                []
            );

        $response->assertSessionHasErrors('reason');
    }

    public function test_clearing_abnormal_flag_rejects_short_reason(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->createReading($meter, $staff, [
            'status' => ReadingStatus::FLAGGED,
            'is_abnormal' => true,
        ]);

        $response = $this->actingAs($admin)
            ->patch(
                route('meter-readings.clear-flag', $reading),
                [
                    'reason' => 'Bad',
                ]
            );

        $response->assertSessionHasErrors('reason');
    }

    // ==========================================
    // RECONNECTION AUTHORIZATION TESTS
    // ==========================================

    public function test_staff_cannot_complete_reconnection(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->createReading($meter, $staff, [
            'reading_type' => ReadingType::RECONNECTION,
            'status' => ReadingStatus::FLAGGED,
            'is_abnormal' => true,
        ]);

        $response = $this->actingAs($staff)
            ->patch(
                route('meter-readings.complete-reconnection', $reading),
                [
                    'reason' => 'Unauthorized reconnection attempt.',
                ]
            );

        $response->assertForbidden();
    }

    public function test_completing_reconnection_requires_reason(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();

        $reading = $this->createReading($meter, $admin, [
            'reading_type' => ReadingType::RECONNECTION,
            'status' => ReadingStatus::FLAGGED,
            'is_abnormal' => true,
        ]);

        $response = $this->actingAs($admin)
            ->patch(
                route('meter-readings.complete-reconnection', $reading),
                []
            );

        $response->assertSessionHasErrors('reason');
    }
}
