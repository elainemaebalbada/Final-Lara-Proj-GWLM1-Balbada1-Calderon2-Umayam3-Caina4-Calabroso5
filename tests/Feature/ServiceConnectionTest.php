<?php

namespace Tests\Feature;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Enums\ReadingStatus;
use App\Enums\ReadingType;
use App\Models\MeterReading;
use App\Services\AuditService;
use App\Http\Controllers\ServiceConnectionController;
use App\Models\ActivityLog;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\ConnectionStatusHistory;
use App\Models\ServiceConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Tests\TestCase;

class ServiceConnectionTest extends TestCase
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
            '/__testing/service-connections',
            [ServiceConnectionController::class, 'index']
        )->name('service-connections.index')->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        Route::get(
            '/__testing/service-connections/create',
            [ServiceConnectionController::class, 'create']
        )->name('service-connections.create')->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        Route::post(
            '/__testing/service-connections',
            [ServiceConnectionController::class, 'store']
        )->name('service-connections.store')->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        Route::get(
            '/__testing/service-connections/{serviceConnection}',
            [ServiceConnectionController::class, 'show']
        )->name('service-connections.show');

        Route::get(
            '/__testing/service-connections/{serviceConnection}/edit',
            [ServiceConnectionController::class, 'edit']
        )->name('service-connections.edit')->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        Route::put(
            '/__testing/service-connections/{serviceConnection}',
            [ServiceConnectionController::class, 'update']
        )->name('service-connections.update')->middleware([
            'web',
            ShareErrorsFromSession::class,
        ]);

        Route::patch(
            '/__testing/service-connections/{serviceConnection}/status',
            [ServiceConnectionController::class, 'changeStatus']
        )->name('service-connections.status')->middleware([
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
        return User::factory()->create();
    }

    private function createConnection(
        User $admin,
        array $overrides = []
    ): ServiceConnection {
        return ServiceConnection::create(array_merge([
            'connection_number' => 'SC-TEST-0001',
            'service_address' => '123 Sample Street',
            'barangay' => 'Doongan',
            'connection_date' => '2026-12-23',
            'status' => ConnectionStatus::ACTIVE->value,
            'registered_by' => $admin->id,
            'current_ownership_version' => 1,
        ], $overrides));
    }

    private function validRegistrationData(
        array $overrides = []
    ): array {
        return array_merge([
            'connection_number' => 'SC-TEST-0002',
            'service_address' => '456 Sample Street',
            'barangay' => 'Doongan',
            'connection_date' => now()->toDateString(),
        ], $overrides);
    }

    private function createConcessionaire(
        User $admin,
        ServiceConnection $connection
    ): Concessionaire {
        $classification = ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);

        return Concessionaire::create([
            'meter_number' => '0000123456',
            'service_connection_id' => $connection->id,
            'classification_id' => $classification->id,
            'first_name' => 'Juan',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
            'establishment_name' => null,
            'contact_number' => '09123456789',
            'installation_date' => now('Asia/Manila')->subDays(6)->toDateString(),
            'initial_reading' => 0.000,
            'status' => MeterStatus::ACTIVE,
            'registered_by' => $admin->id,
        ]);
    }

    private function changeStatus(
        User $admin,
        ServiceConnection $connection,
        string $status,
        string $reason = 'Authorized administrative status change.',
        ?string $finalReading = null
    ) {
        return $this->actingAs($admin)->patch(
            route('service-connections.status', $connection),
            [
                'status' => $status,
                'reason' => $reason,
                ...($finalReading !== null ? ['final_reading' => $finalReading] : []),
            ]
        );
    }

    // ==========================================
    // REGISTRATION TESTS
    // ==========================================

    public function test_admin_can_view_registration_form(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)
            ->get(route('service-connections.create'));

        $response->assertOk();
        $response->assertViewIs('service-connections.create');
    }

    public function test_staff_cannot_view_registration_form(): void
    {
        $staff = $this->createStaff();

        $response = $this->actingAs($staff)
            ->get(route('service-connections.create'));

        $response->assertForbidden();
    }

    public function test_staff_cannot_register_service_connection(): void
    {
        $staff = $this->createStaff();

        $response = $this->actingAs($staff)->post(
            route('service-connections.store'),
            $this->validRegistrationData()
        );

        $response->assertForbidden();

        $this->assertDatabaseMissing('service_connections', [
            'connection_number' => 'SC-TEST-0002',
        ]);
    }

    public function test_admin_can_register_service_connection(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->post(
            route('service-connections.store'),
            $this->validRegistrationData()
        );

        $connection = ServiceConnection::where(
            'connection_number',
            'SC-TEST-0002'
        )->first();

        $this->assertNotNull($connection);

        $this->assertDatabaseHas('service_connections', [
            'id' => $connection->id,
            'connection_number' => 'SC-TEST-0002',
            'service_address' => '456 Sample Street',
            'barangay' => 'Doongan',
            'status' => 'ACTIVE',
            'registered_by' => $admin->id,
            'current_ownership_version' => 1,
        ]);

        $response->assertRedirect(
            route('service-connections.show', $connection)
        );

        $response->assertSessionHas(
            'success',
            'Service connection registered successfully.'
        );
    }

    public function test_service_connection_number_must_be_unique(): void
    {
        $admin = $this->createAdmin();

        $this->createConnection($admin);

        $response = $this->actingAs($admin)->post(
            route('service-connections.store'),
            $this->validRegistrationData([
                'connection_number' => 'SC-TEST-0001',
            ])
        );

        $response->assertSessionHasErrors('connection_number');
    }

    public function test_service_connection_number_only_accepts_valid_characters(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->post(
            route('service-connections.store'),
            $this->validRegistrationData([
                'connection_number' => 'SC TEST @001',
            ])
        );

        $response->assertSessionHasErrors('connection_number');
    }

    public function test_registration_rejects_missing_required_fields(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->post(
            route('service-connections.store'),
            []
        );

        $response->assertSessionHasErrors([
            'connection_number',
            'service_address',
            'barangay',
            'connection_date',
        ]);
    }

    public function test_registration_accepts_current_manila_date(): void
    {
        $this->travelTo(
            \Illuminate\Support\Carbon::parse(
                '2026-12-31 16:00:00',
                'UTC'
            )
        );

        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->post(
                route('service-connections.store'),
                $this->validRegistrationData([
                    'connection_date' => '2027-01-01',
                ])
            )
            ->assertSessionHasNoErrors();

        $connection = ServiceConnection::where(
            'connection_number',
            'SC-TEST-0002'
        )->firstOrFail();

        $this->assertSame(
            '2027-01-01',
            $connection->connection_date->toDateString()
        );
    }

    public function test_registration_rejects_future_connection_date(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->post(
            route('service-connections.store'),
            $this->validRegistrationData([
                'connection_date' => now('Asia/Manila')->addDay()->toDateString(),
            ])
        );

        $response->assertSessionHasErrors('connection_date');
    }

    public function test_successful_registration_creates_audit_record(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)->post(
            route('service-connections.store'),
            $this->validRegistrationData()
        );

        $connection = ServiceConnection::where(
            'connection_number',
            'SC-TEST-0002'
        )->firstOrFail();

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'CREATE',
            'entity_type' => 'SERVICE_CONNECTION',
            'entity_key' => (string) $connection->id,
        ]);
    }

    // ==========================================
    // LISTING TESTS
    // ==========================================

    public function test_authenticated_admin_can_view_listing(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)
            ->get(route('service-connections.index'));

        $response->assertOk();
        $response->assertViewIs('service-connections.index');
    }

    public function test_staff_can_view_service_connection_listing(): void
    {
        $staff = $this->createStaff();

        $response = $this->actingAs($staff)
            ->get(route('service-connections.index'));

        $response->assertOk();
    }

    public function test_service_connection_search_finds_connection_number(): void
    {
        $admin = $this->createAdmin();

        $this->createConnection($admin);

        $response = $this->actingAs($admin)->get(
            route('service-connections.index', [
                'search' => 'SC-TEST-0001',
            ])
        );

        $response->assertOk();
        $response->assertSee('SC-TEST-0001');
    }

    public function test_service_connection_search_is_case_insensitive(): void
    {
        $admin = $this->createAdmin();

        $this->createConnection($admin);

        $response = $this->actingAs($admin)->get(
            route('service-connections.index', [
                'search' => 'sc-test-0001',
            ])
        );

        $response->assertOk();
        $response->assertSee('SC-TEST-0001');
    }

    public function test_service_connection_search_finds_barangay(): void
    {
        $admin = $this->createAdmin();

        $this->createConnection($admin);

        $response = $this->actingAs($admin)->get(
            route('service-connections.index', [
                'search' => 'doongan',
            ])
        );

        $response->assertOk();
        $response->assertSee('SC-TEST-0001');
    }

    public function test_service_connection_can_be_filtered_by_status(): void
    {
        $admin = $this->createAdmin();

        $this->createConnection($admin);

        $this->createConnection($admin, [
            'connection_number' => 'SC-TEST-0002',
            'status' => ConnectionStatus::INACTIVE->value,
        ]);

        $response = $this->actingAs($admin)->get(
            route('service-connections.index', [
                'status' => 'INACTIVE',
            ])
        );

        $response->assertOk();
        $response->assertSee('SC-TEST-0002');
        $response->assertDontSee('SC-TEST-0001');
    }

    public function test_service_connections_can_be_sorted(): void
    {
        $admin = $this->createAdmin();

        $this->createConnection($admin, [
            'connection_number' => 'SC-TEST-0002',
        ]);

        $this->createConnection($admin, [
            'connection_number' => 'SC-TEST-0001',
        ]);

        $response = $this->actingAs($admin)->get(
            route('service-connections.index', [
                'sort' => 'connection_number',
                'direction' => 'asc',
            ])
        );

        $response->assertOk();

        $connections = $response->viewData('serviceConnections');

        $this->assertSame(
            'SC-TEST-0001',
            $connections->first()->connection_number
        );
    }

    public function test_service_connection_listing_is_paginated(): void
    {
        $admin = $this->createAdmin();

        for ($i = 1; $i <= 12; $i++) {
            $this->createConnection($admin, [
                'connection_number' => sprintf(
                    'SC-TEST-%04d',
                    $i
                ),
            ]);
        }

        $response = $this->actingAs($admin)
            ->get(route('service-connections.index'));

        $response->assertOk();

        $connections = $response->viewData('serviceConnections');

        $this->assertSame(10, $connections->count());
        $this->assertSame(12, $connections->total());
    }

    public function test_invalid_sort_parameters_use_safe_defaults(): void
    {
        $admin = $this->createAdmin();

        $this->createConnection($admin);

        $response = $this->actingAs($admin)->get(
            route('service-connections.index', [
                'sort' => 'invalid_column',
                'direction' => 'invalid',
            ])
        );

        $response->assertOk();

        $this->assertSame(
            'connection_number',
            $response->viewData('sort')
        );

        $this->assertSame(
            'asc',
            $response->viewData('direction')
        );
    }

    // ==========================================
    // DETAILS TESTS
    // ==========================================

    public function test_authenticated_employee_can_view_connection_details(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $response = $this->actingAs($this->createStaff())
            ->get(route('service-connections.show', $connection));

        $response->assertOk();
        $response->assertViewIs('service-connections.show');
    }

    // ==========================================
    // EDITING TESTS
    // ==========================================

    public function test_admin_can_view_edit_form(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $response = $this->actingAs($admin)
            ->get(route('service-connections.edit', $connection));

        $response->assertOk();
        $response->assertViewIs('service-connections.edit');
    }

    public function test_staff_cannot_view_edit_form(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $response = $this->actingAs($this->createStaff())
            ->get(route('service-connections.edit', $connection));

        $response->assertForbidden();
    }

    public function test_staff_cannot_update_service_connection(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $response = $this->actingAs($this->createStaff())->put(
            route('service-connections.update', $connection),
            [
                'connection_number' => 'SC-UPDATED-001',
                'service_address' => 'Updated Address',
                'barangay' => 'Updated Barangay',
                'connection_date' => now()->toDateString(),
            ]
        );

        $response->assertForbidden();
    }

    public function test_admin_can_update_service_connection_information(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $response = $this->actingAs($admin)->put(
            route('service-connections.update', $connection),
            [
                'connection_number' => 'SC-UPDATED-001',
                'service_address' => 'Updated Address',
                'barangay' => 'Hinaplanon',
                'connection_date' => now()->toDateString(),
            ]
        );

        $this->assertDatabaseHas('service_connections', [
            'id' => $connection->id,
            'connection_number' => 'SC-UPDATED-001',
            'service_address' => 'Updated Address',
            'barangay' => 'Hinaplanon',
        ]);

        $response->assertRedirect(
            route('service-connections.show', $connection)
        );
    }

    public function test_update_does_not_change_protected_fields(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $originalStatus = $connection->status->value;

        $originalRegisteredBy = $connection->registered_by;

        $this->actingAs($admin)->put(
            route('service-connections.update', $connection),
            [
                'connection_number' => 'SC-UPDATED-001',
                'service_address' => 'Updated Address',
                'barangay' => 'Hinaplanon',
                'connection_date' => now()->toDateString(),

                // Attempts to modify protected fields.
                'status' => 'INACTIVE',
                'registered_by' => 999,
                'current_ownership_version' => 99,
            ]
        );

        $connection->refresh();

        $this->assertSame(
            $originalStatus,
            $connection->status->value
        );

        $this->assertSame(
            $originalRegisteredBy,
            $connection->registered_by
        );

        $this->assertSame(
            1,
            $connection->current_ownership_version
        );
    }

    public function test_successful_update_creates_audit_record(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $this->actingAs($admin)->put(
            route('service-connections.update', $connection),
            [
                'connection_number' => 'SC-UPDATED-001',
                'service_address' => 'Updated Address',
                'barangay' => 'Hinaplanon',
                'connection_date' => now()->toDateString(),
            ]
        );

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'UPDATE',
            'entity_type' => 'SERVICE_CONNECTION',
            'entity_key' => (string) $connection->id,
        ]);
    }

    // ==========================================
    // STATUS TRANSITION TESTS
    // ==========================================

    public function test_admin_can_disconnect_active_connection(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $response = $this->changeStatus(
            $admin,
            $connection,
            'DISCONNECTED'
        );

        $response->assertSessionHas(
            'success',
            'Service connection status updated successfully.'
        );

        $this->assertDatabaseHas('service_connections', [
            'id' => $connection->id,
            'status' => 'DISCONNECTED',
        ]);
    }

    public function test_admin_can_make_active_connection_inactive(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $this->changeStatus(
            $admin,
            $connection,
            'INACTIVE'
        );

        $this->assertDatabaseHas('service_connections', [
            'id' => $connection->id,
            'status' => 'INACTIVE',
        ]);
    }

    public function test_admin_can_reactivate_inactive_connection(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin, [
            'status' => 'INACTIVE',
        ]);

        $this->changeStatus(
            $admin,
            $connection,
            'ACTIVE'
        );

        $this->assertDatabaseHas('service_connections', [
            'id' => $connection->id,
            'status' => 'ACTIVE',
        ]);
    }

    public function test_admin_can_change_disconnected_connection_to_inactive(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin, [
            'status' => 'DISCONNECTED',
        ]);

        $this->changeStatus(
            $admin,
            $connection,
            'INACTIVE'
        );

        $this->assertDatabaseHas('service_connections', [
            'id' => $connection->id,
            'status' => 'INACTIVE',
        ]);
    }

    public function test_admin_can_disconnect_inactive_connection(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin, [
            'status' => 'INACTIVE',
        ]);

        $this->changeStatus(
            $admin,
            $connection,
            'DISCONNECTED'
        );

        $this->assertDatabaseHas('service_connections', [
            'id' => $connection->id,
            'status' => 'DISCONNECTED',
        ]);
    }

    public function test_disconnected_connection_cannot_be_reactivated_without_baseline(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin, [
            'status' => 'DISCONNECTED',
        ]);

        $response = $this->changeStatus(
            $admin,
            $connection,
            'ACTIVE'
        );

        $response->assertSessionHasErrors('status');

        $this->assertDatabaseHas('service_connections', [
            'id' => $connection->id,
            'status' => 'DISCONNECTED',
        ]);

        $this->assertDatabaseCount(
            'connection_status_histories',
            0
        );
    }

    public function test_duplicate_status_transition_is_rejected(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $response = $this->changeStatus(
            $admin,
            $connection,
            'ACTIVE'
        );

        $response->assertSessionHasErrors('status');

        $this->assertDatabaseCount(
            'connection_status_histories',
            0
        );
    }

    public function test_invalid_status_is_rejected(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $response = $this->changeStatus(
            $admin,
            $connection,
            'REPLACED'
        );

        $response->assertSessionHasErrors('status');

        $this->assertDatabaseHas('service_connections', [
            'id' => $connection->id,
            'status' => 'ACTIVE',
        ]);
    }

    public function test_status_change_requires_a_reason(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $response = $this->actingAs($admin)->patch(
            route('service-connections.status', $connection),
            [
                'status' => 'DISCONNECTED',
                'reason' => '',
            ]
        );

        $response->assertSessionHasErrors('reason');

        $this->assertDatabaseCount(
            'connection_status_histories',
            0
        );
    }

    public function test_status_change_reason_must_have_at_least_five_characters(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $response = $this->changeStatus(
            $admin,
            $connection,
            'DISCONNECTED',
            'No'
        );

        $response->assertSessionHasErrors('reason');
    }

    public function test_staff_cannot_change_connection_status(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $response = $this->actingAs($this->createStaff())->patch(
            route('service-connections.status', $connection),
            [
                'status' => 'DISCONNECTED',
                'reason' => 'Administrative request.',
            ]
        );

        $response->assertForbidden();

        $this->assertDatabaseHas('service_connections', [
            'id' => $connection->id,
            'status' => 'ACTIVE',
        ]);

        $this->assertDatabaseCount(
            'connection_status_histories',
            0
        );
    }

    // ==========================================
    // STATUS HISTORY TESTS
    // ==========================================

    public function test_successful_status_change_creates_history_record(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $reason = 'Customer requested service disconnection.';

        $this->changeStatus(
            $admin,
            $connection,
            'DISCONNECTED',
            $reason
        );

        $this->assertDatabaseHas('connection_status_histories', [
            'service_connection_id' => $connection->id,
            'previous_status' => 'ACTIVE',
            'new_status' => 'DISCONNECTED',
            'reason' => $reason,
            'authorized_by' => $admin->id,
        ]);
    }

    public function test_status_history_records_previous_and_new_status(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $this->changeStatus(
            $admin,
            $connection,
            'DISCONNECTED'
        );

        $history = ConnectionStatusHistory::where(
            'service_connection_id',
            $connection->id
        )->firstOrFail();

        $this->assertSame(
            'ACTIVE',
            $history->previous_status
        );

        $this->assertSame(
            'DISCONNECTED',
            $history->new_status
        );

        $this->assertNotNull($history->effective_at);
    }

    public function test_status_history_records_current_meter_number(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $this->createConcessionaire($admin, $connection);

        $this->changeStatus(
            $admin,
            $connection,
            'DISCONNECTED',
            finalReading: '12.345'
        );

        $this->assertDatabaseHas('connection_status_histories', [
            'service_connection_id' => $connection->id,
            'meter_number' => '0000123456',
        ]);
    }

    public function test_status_history_records_null_meter_when_no_current_meter_exists(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $this->changeStatus(
            $admin,
            $connection,
            'DISCONNECTED'
        );

        $this->assertDatabaseHas('connection_status_histories', [
            'service_connection_id' => $connection->id,
            'meter_number' => null,
        ]);
    }

    public function test_successful_status_change_creates_audit_record(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $this->changeStatus(
            $admin,
            $connection,
            'DISCONNECTED',
            'Approved administrative disconnection.'
        );

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'STATUS_CHANGE',
            'entity_type' => 'SERVICE_CONNECTION',
            'entity_key' => (string) $connection->id,
            'reason' => 'Approved administrative disconnection.',
        ]);
    }

    public function test_status_change_audit_contains_before_and_after_values(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $this->changeStatus(
            $admin,
            $connection,
            'DISCONNECTED'
        );

        $log = ActivityLog::where('entity_type', 'SERVICE_CONNECTION')
            ->where('entity_key', (string) $connection->id)
            ->where('action', 'STATUS_CHANGE')
            ->firstOrFail();

        $this->assertSame(
            ['status' => 'ACTIVE'],
            $log->old_values
        );

        $this->assertSame(
            ['status' => 'DISCONNECTED'],
            $log->new_values
        );
    }

    public function test_multiple_status_changes_preserve_history(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        // ACTIVE -> DISCONNECTED
        $this->changeStatus(
            $admin,
            $connection,
            'DISCONNECTED'
        );

        // DISCONNECTED -> INACTIVE
        $this->changeStatus(
            $admin,
            $connection,
            'INACTIVE'
        );

        // INACTIVE -> ACTIVE
        $this->changeStatus(
            $admin,
            $connection,
            'ACTIVE'
        );

        $this->assertDatabaseCount(
            'connection_status_histories',
            3
        );

        $this->assertDatabaseHas('connection_status_histories', [
            'service_connection_id' => $connection->id,
            'previous_status' => 'ACTIVE',
            'new_status' => 'DISCONNECTED',
        ]);

        $this->assertDatabaseHas('connection_status_histories', [
            'service_connection_id' => $connection->id,
            'previous_status' => 'DISCONNECTED',
            'new_status' => 'INACTIVE',
        ]);

        $this->assertDatabaseHas('connection_status_histories', [
            'service_connection_id' => $connection->id,
            'previous_status' => 'INACTIVE',
            'new_status' => 'ACTIVE',
        ]);
    }

    // ==========================================
    // DATA PRESERVATION TESTS
    // ==========================================

    public function test_status_change_does_not_delete_concessionaire(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $concessionaire = $this->createConcessionaire(
            $admin,
            $connection
        );

        $this->changeStatus(
            $admin,
            $connection,
            'DISCONNECTED',
            finalReading: '12.345'
        );

        $this->assertDatabaseHas('concessionaires', [
            'meter_number' => '0000123456',
            'service_connection_id' => $connection->id,
            'first_name' => 'Juan',
            'status' => 'DISCONNECTED',
        ]);
    }

    public function test_status_change_does_not_change_ownership_version(): void
    {
        $admin = $this->createAdmin();

        $connection = $this->createConnection($admin);

        $this->changeStatus(
            $admin,
            $connection,
            'DISCONNECTED'
        );

        $this->assertDatabaseHas('service_connections', [
            'id' => $connection->id,
            'current_ownership_version' => 1,
        ]);
    }
    public function test_metered_disconnection_requires_actual_reading_and_preserves_state_on_failure(): void
    {
        $admin = $this->createAdmin();
        $connection = $this->createConnection($admin);
        $meter = $this->createConcessionaire($admin, $connection);

        $this->changeStatus($admin, $connection, 'DISCONNECTED')->assertSessionHasErrors('final_reading');
        $this->assertSame(ConnectionStatus::ACTIVE, $connection->fresh()->status);
        $this->assertSame(MeterStatus::ACTIVE, $meter->fresh()->status);
        $this->assertDatabaseCount('meter_readings', 0);
        $this->assertDatabaseCount('connection_status_histories', 0);
    }

    public function test_disconnection_persists_actual_billable_final_reading_and_audit(): void
    {
        $admin = $this->createAdmin();
        $connection = $this->createConnection($admin);
        $meter = $this->createConcessionaire($admin, $connection);
        $this->changeStatus($admin, $connection, 'DISCONNECTED', finalReading: '12.345')->assertSessionHasNoErrors();
        $history = ConnectionStatusHistory::query()->sole();
        $reading = $history->finalReading;
        $this->assertSame(ReadingType::DISCONNECTION_FINAL, $reading->reading_type);
        $this->assertSame('12.345', $reading->consumption);
        $this->assertTrue($reading->isBillable());
        $this->assertSame(ConnectionStatus::DISCONNECTED, $connection->fresh()->status);
        $this->assertSame(MeterStatus::DISCONNECTED, $meter->fresh()->status);
        $this->assertSame(1, $connection->fresh()->current_ownership_version);
        $log = ActivityLog::query()->where('action', 'STATUS_CHANGE')->sole();
        $this->assertSame($reading->id, $log->new_values['final_reading_id']);
    }

    public function test_active_meter_closure_records_final_evidence(): void
    {
        $admin = $this->createAdmin();
        $connection = $this->createConnection($admin);
        $meter = $this->createConcessionaire($admin, $connection);
        $this->changeStatus($admin, $connection, 'INACTIVE', finalReading: '0.000')->assertSessionHasNoErrors();
        $reading = ConnectionStatusHistory::query()->sole()->finalReading;
        $this->assertSame(ReadingType::CLOSURE_FINAL, $reading->reading_type);
        $this->assertSame('0.000', $reading->consumption);
        $this->assertSame(MeterStatus::INACTIVE, $meter->fresh()->status);
        $this->changeStatus($admin, $connection, 'ACTIVE')->assertSessionHasErrors('status');
        $this->assertSame(ConnectionStatus::INACTIVE, $connection->fresh()->status);
    }

    public function test_disconnected_meter_closure_requires_new_actual_observation_without_movement(): void
    {
        $admin = $this->createAdmin();
        $connection = $this->createConnection($admin);
        $meter = $this->createConcessionaire($admin, $connection);
        $this->changeStatus($admin, $connection, 'DISCONNECTED', finalReading: '7.000')->assertSessionHasNoErrors();
        $final = ConnectionStatusHistory::query()->sole()->finalReading;
        $this->travel(1)->days();
        $this->changeStatus($admin, $connection, 'INACTIVE', finalReading: '8.000')->assertSessionHasErrors('final_reading');
        $this->assertDatabaseCount('meter_readings', 1);
        $this->assertSame(ConnectionStatus::DISCONNECTED, $connection->fresh()->status);
        $this->changeStatus($admin, $connection, 'INACTIVE', finalReading: '7.000')->assertSessionHasNoErrors();
        $closure = ConnectionStatusHistory::query()->where('new_status', 'INACTIVE')->sole()->finalReading;
        $this->assertSame(ReadingType::CLOSURE_FINAL, $closure->reading_type);
        $this->assertSame($final->id, $closure->previous_reading_id);
        $this->assertSame('0.000', $closure->consumption);
        $this->assertSame(MeterStatus::INACTIVE, $meter->fresh()->status);
        $this->travelBack();
    }

    public function test_unresolved_reading_blocks_disconnection(): void
    {
        $admin = $this->createAdmin();
        $connection = $this->createConnection($admin);
        $meter = $this->createConcessionaire($admin, $connection);
        MeterReading::create([
            'meter_number' => $meter->meter_number,
            'billing_period' => now('Asia/Manila')->startOfMonth()->toDateString(),
            'reading_type' => ReadingType::REGULAR,
            'previous_reading' => '0.000',
            'current_reading' => '5.000',
            'consumption' => '5.000',
            'reading_date' => now('Asia/Manila')->subDay()->toDateString(),
            'status' => ReadingStatus::FLAGGED,
            'is_abnormal' => true,
            'recorded_by' => $admin->id,
        ]);
        $this->changeStatus($admin, $connection, 'DISCONNECTED', finalReading: '6.000')->assertSessionHasErrors('final_reading');
        $this->assertDatabaseCount('meter_readings', 1);
        $this->assertDatabaseCount('connection_status_histories', 0);
    }

    public function test_audit_failure_rolls_back_metered_disconnection(): void
    {
        $admin = $this->createAdmin();
        $connection = $this->createConnection($admin);
        $meter = $this->createConcessionaire($admin, $connection);
        $this->mock(AuditService::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('Audit failed.'));
        $this->withoutExceptionHandling();
        try {
            $this->changeStatus($admin, $connection, 'DISCONNECTED', finalReading: '2.000');
            $this->fail('Expected audit failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Audit failed.', $exception->getMessage());
        }
        $this->assertSame(ConnectionStatus::ACTIVE, $connection->fresh()->status);
        $this->assertSame(MeterStatus::ACTIVE, $meter->fresh()->status);
        $this->assertDatabaseCount('meter_readings', 0);
        $this->assertDatabaseCount('connection_status_histories', 0);
    }

    public function test_disconnected_legacy_meter_without_linked_evidence_cannot_close(): void
    {
        $admin = $this->createAdmin();
        $connection = $this->createConnection($admin, ['status' => 'DISCONNECTED']);
        $meter = $this->createConcessionaire($admin, $connection);
        $meter->update(['status' => MeterStatus::DISCONNECTED]);
        $this->changeStatus($admin, $connection, 'INACTIVE', finalReading: '0.000')->assertSessionHasErrors('final_reading');
        $this->assertSame(ConnectionStatus::DISCONNECTED, $connection->fresh()->status);
        $this->assertDatabaseCount('meter_readings', 0);
    }

    public function test_repeated_disconnections_have_distinct_linked_reconnection_baselines(): void
    {
        $admin = $this->createAdmin();
        $connection = $this->createConnection($admin);
        $meter = $this->createConcessionaire($admin, $connection);
        $service = app(\App\Services\MeterReadingService::class);

        $this->changeStatus($admin, $connection, 'DISCONNECTED', finalReading: '5.000')->assertSessionHasNoErrors();
        $firstFinal = ConnectionStatusHistory::query()->where('new_status', 'DISCONNECTED')->sole()->finalReading;
        $this->travel(1)->days();
        $first = $service->reconnect([
            'meter_number' => $meter->meter_number,
            'reading_date' => now('Asia/Manila')->toDateString(),
            'current_reading' => '5.000',
        ], $admin, 'First authorized reconnection.');
        $this->assertSame($firstFinal->id, $first->previous_reading_id);

        $this->travel(1)->days();
        $this->changeStatus($admin, $connection, 'DISCONNECTED', finalReading: '7.000')->assertSessionHasNoErrors();
        $secondFinal = ConnectionStatusHistory::query()->where('new_status', 'DISCONNECTED')->orderByDesc('id')->firstOrFail()->finalReading;
        $this->assertSame($first->id, $secondFinal->previous_reading_id);
        $this->travel(1)->days();
        $second = $service->reconnect([
            'meter_number' => $meter->meter_number,
            'reading_date' => now('Asia/Manila')->toDateString(),
            'current_reading' => '7.000',
        ], $admin, 'Second authorized reconnection.');

        $this->assertSame($secondFinal->id, $second->previous_reading_id);
        $this->assertNotEquals($first->id, $second->id);
        $this->assertNull($second->consumption);
        $this->assertNull($second->billing_period);
        $this->assertSame(ConnectionStatus::ACTIVE, $connection->fresh()->status);
        $this->assertSame(MeterStatus::ACTIVE, $meter->fresh()->status);
        $this->assertDatabaseHas('connection_status_histories', ['new_status' => 'ACTIVE', 'baseline_reading_id' => $first->id]);
        $this->assertDatabaseHas('connection_status_histories', ['new_status' => 'ACTIVE', 'baseline_reading_id' => $second->id]);
        $this->travelBack();
    }

}
