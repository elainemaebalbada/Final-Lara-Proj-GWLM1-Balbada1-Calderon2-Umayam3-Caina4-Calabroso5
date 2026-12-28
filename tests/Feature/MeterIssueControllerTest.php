<?php

namespace Tests\Feature;

use App\Enums\ConnectionStatus;
use App\Enums\MeterIssueStatus;
use App\Enums\MeterStatus;
use App\Models\ActivityLog;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\MeterIssue;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Services\MeterIssueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeterIssueControllerTest extends TestCase
{
    use RefreshDatabase;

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

    private function createMeter(
        User $admin,
        array $overrides = []
    ): Concessionaire {
        $classification = ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);

        $connection = ServiceConnection::create([
            'connection_number' => 'SC-ISSUE-0001',
            'service_address' => '123 Sample Street',
            'barangay' => 'Doongan',
            'connection_date' => now()->subDays(10)->toDateString(),
            'status' => ConnectionStatus::ACTIVE,
            'registered_by' => $admin->id,
            'current_ownership_version' => 1,
        ]);

        return Concessionaire::create(array_merge([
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
        ], $overrides));
    }

    private function createIssue(
        User $admin,
        Concessionaire $meter,
        array $overrides = []
    ): MeterIssue {
        return app(MeterIssueService::class)->report(
            array_merge([
                'meter_number' => $meter->meter_number,
                'issue_type' => 'LEAKAGE',
                'description' => 'Water leakage near the meter.',
                'reported_at' => now()->subDay()->toDateString(),
            ], $overrides),
            $admin
        );
    }

    private function validIssueData(
        Concessionaire $meter,
        array $overrides = []
    ): array {
        return array_merge([
            'meter_number' => $meter->meter_number,
            'issue_type' => 'LEAKAGE',
            'description' => 'Water leakage near the meter.',
            'reported_at' => now()->subDay()->toDateString(),
        ], $overrides);
    }

    // ==========================================
    // AUTHENTICATION
    // ==========================================

    public function test_guest_cannot_view_meter_issues(): void
    {
        $response = $this->get(
            route('meter-issues.index')
        );

        $response->assertRedirect(route('login'));
    }

    public function test_guest_cannot_report_meter_issue(): void
    {
        $response = $this->get(
            route('meter-issues.create')
        );

        $response->assertRedirect(route('login'));
    }

    // ==========================================
    // METER ISSUE LISTING
    // ==========================================

    public function test_authenticated_employee_can_view_meter_issues(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('meter-issues.index'))
            ->assertOk()
            ->assertViewIs('meter-issues.index');
    }

    public function test_meter_issue_listing_displays_empty_state(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('meter-issues.index'))
            ->assertOk()
            ->assertViewHas('issues', function ($issues) {
                return $issues->total() === 0;
            });
    }

    public function test_meter_issue_listing_displays_reported_issue(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $this->actingAs($admin)
            ->get(route('meter-issues.index'))
            ->assertOk()
            ->assertSee($issue->meter_number)
            ->assertViewHas('issues', function ($issues) use ($issue) {
                return $issues->getCollection()
                    ->contains('id', $issue->id);
            });
    }

    public function test_meter_issue_search_finds_meter_number(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $this->actingAs($admin)
            ->get(route('meter-issues.index', [
                'search' => '0000123456',
            ]))
            ->assertOk()
            ->assertSee($issue->meter_number);
    }

    public function test_meter_issue_search_finds_description(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $this->actingAs($admin)
            ->get(route('meter-issues.index', [
                'search' => 'Water leakage',
            ]))
            ->assertOk()
            ->assertSee($issue->description);
    }

    public function test_meter_issue_search_is_case_insensitive(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $this->createIssue($admin, $meter, [
            'description' => 'Damaged Water Meter',
        ]);

        $this->actingAs($admin)
            ->get(route('meter-issues.index', [
                'search' => 'damaged water meter',
            ]))
            ->assertOk()
            ->assertSee('Damaged Water Meter');
    }

    // ==========================================
    // FILTERING
    // ==========================================

    public function test_meter_issue_can_be_filtered_by_status(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        app(MeterIssueService::class)->startInspection(
            $issue,
            $admin
        );

        $this->actingAs($admin)
            ->get(route('meter-issues.index', [
                'status' => 'UNDER_INSPECTION',
            ]))
            ->assertOk()
            ->assertSee($issue->description);
    }

    public function test_meter_issue_can_be_filtered_by_type(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter, [
            'issue_type' => 'DAMAGED_METER',
        ]);

        $this->actingAs($admin)
            ->get(route('meter-issues.index', [
                'issue_type' => 'DAMAGED_METER',
            ]))
            ->assertOk()
            ->assertSee($issue->description);
    }

    public function test_meter_issue_can_be_filtered_by_meter_number(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $this->actingAs($admin)
            ->get(route('meter-issues.index', [
                'meter_number' => $meter->meter_number,
            ]))
            ->assertOk()
            ->assertViewHas('issues', function ($issues) use ($issue) {
                return $issues->getCollection()
                    ->contains('id', $issue->id);
            });
    }

    public function test_invalid_status_filter_does_not_crash_listing(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('meter-issues.index', [
                'status' => 'INVALID_STATUS',
            ]))
            ->assertOk();
    }

    public function test_invalid_issue_type_filter_does_not_crash_listing(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('meter-issues.index', [
                'issue_type' => 'INVALID_TYPE',
            ]))
            ->assertOk();
    }

    // ==========================================
    // SORTING AND PAGINATION
    // ==========================================

    public function test_meter_issue_can_be_sorted_by_meter_number(): void
    {
        $admin = $this->createAdmin();

        $meter1 = $this->createMeter($admin);

        $issue1 = $this->createIssue($admin, $meter1);

        $classification = ConcessionaireClassification::create([
            'code' => 'COM',
            'name' => 'Commercial',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);

        $connection = ServiceConnection::create([
            'connection_number' => 'SC-ISSUE-0002',
            'service_address' => '456 Sample Street',
            'barangay' => 'Doongan',
            'connection_date' => now()->subDays(10)->toDateString(),
            'status' => ConnectionStatus::ACTIVE,
            'registered_by' => $admin->id,
            'current_ownership_version' => 1,
        ]);

        $meter2 = Concessionaire::create([
            'meter_number' => '0000001234',
            'service_connection_id' => $connection->id,
            'classification_id' => $classification->id,
            'first_name' => 'Pedro',
            'middle_name' => null,
            'last_name' => 'Santos',
            'establishment_name' => null,
            'contact_number' => '09123456780',
            'installation_date' => now()->subDays(10)->toDateString(),
            'initial_reading' => '0.000',
            'status' => MeterStatus::ACTIVE,
            'registered_by' => $admin->id,
        ]);

        $issue2 = $this->createIssue($admin, $meter2, [
            'description' => 'Damaged meter detected.',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('meter-issues.index', [
                'sort' => 'meter_number',
                'direction' => 'asc',
            ]));

        $response->assertOk();

        $response->assertViewHas('issues', function ($issues) use (
            $issue1,
            $issue2
        ) {
            return $issues->pluck('id')->search($issue2->id)
                < $issues->pluck('id')->search($issue1->id);
        });
    }

    public function test_invalid_sort_parameters_use_safe_defaults(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('meter-issues.index', [
                'sort' => 'invalid_column',
                'direction' => 'invalid',
            ]))
            ->assertOk();
    }

    public function test_meter_issue_listing_is_paginated(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        for ($i = 0; $i < 17; $i++) {
            $this->createIssue($admin, $meter, [
                'description' => 'Meter issue number '.$i,
            ]);
        }

        $response = $this->actingAs($admin)
            ->get(route('meter-issues.index'));

        $response->assertOk();

        $response->assertViewHas('issues', function ($issues) {
            return $issues->perPage() === 15
                && $issues->total() === 17;
        });
    }

    // ==========================================
    // REGISTRATION FORM
    // ==========================================

    public function test_authenticated_employee_can_view_issue_form(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('meter-issues.create'))
            ->assertOk()
            ->assertViewIs('meter-issues.create');
    }

    public function test_issue_form_displays_registered_meters(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $this->actingAs($admin)
            ->get(route('meter-issues.create'))
            ->assertOk()
            ->assertSee($meter->meter_number);
    }

    public function test_issue_form_displays_supported_issue_types(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('meter-issues.create'))
            ->assertOk()
            ->assertViewHas('issueTypes', function ($types) {
                return in_array('LEAKAGE', $types, true)
                    && in_array('DAMAGED_METER', $types, true)
                    && in_array('FAULTY_READING', $types, true)
                    && in_array('TAMPERING', $types, true)
                    && in_array('NO_WATER_FLOW', $types, true)
                    && in_array('OTHER', $types, true);
            });
    }

    // ==========================================
    // ISSUE REGISTRATION
    // ==========================================

    public function test_employee_can_report_meter_issue(): void
    {
        $staff = $this->createStaff();

        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $response = $this->actingAs($staff)
            ->post(
                route('meter-issues.store'),
                $this->validIssueData($meter)
            );

        $response->assertRedirect();

        $this->assertDatabaseHas('meter_issues', [
            'meter_number' => $meter->meter_number,
            'issue_type' => 'LEAKAGE',
            'status' => 'REPORTED',
            'reported_by' => $staff->id,
        ]);
    }

    public function test_issue_registration_redirects_to_details(): void
    {
        $staff = $this->createStaff();

        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $response = $this->actingAs($staff)
            ->post(
                route('meter-issues.store'),
                $this->validIssueData($meter)
            );

        $issue = MeterIssue::firstOrFail();

        $response->assertRedirect(
            route('meter-issues.show', $issue)
        );
    }

    public function test_issue_registration_rejects_invalid_meter(): void
    {
        $staff = $this->createStaff();

        $response = $this->actingAs($staff)
            ->post(route('meter-issues.store'), [
                'meter_number' => '9999999999',
                'issue_type' => 'LEAKAGE',
                'description' => 'Water leakage detected.',
                'reported_at' => now()->subDay()->toDateString(),
            ]);

        $response->assertSessionHasErrors('meter_number');

        $this->assertDatabaseCount('meter_issues', 0);
    }

    public function test_issue_registration_rejects_invalid_type(): void
    {
        $staff = $this->createStaff();

        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $response = $this->actingAs($staff)
            ->post(
                route('meter-issues.store'),
                $this->validIssueData($meter, [
                    'issue_type' => 'INVALID_TYPE',
                ])
            );

        $response->assertSessionHasErrors('issue_type');
    }

    public function test_issue_registration_rejects_short_description(): void
    {
        $staff = $this->createStaff();

        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $response = $this->actingAs($staff)
            ->post(
                route('meter-issues.store'),
                $this->validIssueData($meter, [
                    'description' => 'Bad',
                ])
            );

        $response->assertSessionHasErrors('description');
    }

    public function test_issue_registration_rejects_future_date(): void
    {
        $staff = $this->createStaff();

        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $response = $this->actingAs($staff)
            ->post(
                route('meter-issues.store'),
                $this->validIssueData($meter, [
                    'reported_at' => now('Asia/Manila')->addDay()->toDateString(),
                ])
            );

        $response->assertSessionHasErrors('reported_at');
    }

    public function test_successful_issue_registration_creates_audit_record(): void
    {
        $staff = $this->createStaff();

        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $this->actingAs($staff)
            ->post(
                route('meter-issues.store'),
                $this->validIssueData($meter)
            );

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $staff->id,
            'action' => 'METER_ISSUE_REPORTED',
            'entity_type' => 'MeterIssue',
        ]);
    }

    // ==========================================
    // ISSUE DETAILS
    // ==========================================

    public function test_authenticated_employee_can_view_issue_details(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $this->actingAs($admin)
            ->get(route('meter-issues.show', $issue))
            ->assertOk()
            ->assertViewIs('meter-issues.show')
            ->assertSee($issue->description)
            ->assertSee($issue->meter_number);
    }

    public function test_issue_details_display_reporting_employee(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $this->actingAs($admin)
            ->get(route('meter-issues.show', $issue))
            ->assertOk()
            ->assertViewHas('issue', function ($record) use ($admin) {
                return $record->reportedBy->id === $admin->id;
            });
    }

    public function test_nonexistent_issue_returns_not_found(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('meter-issues.show', 999999))
            ->assertNotFound();
    }

    // ==========================================
    // STATUS MANAGEMENT
    // ==========================================

    public function test_administrator_can_start_issue_inspection(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $response = $this->actingAs($admin)
            ->patch(route('meter-issues.status', $issue), [
                'status' => 'UNDER_INSPECTION',
            ]);

        $response->assertRedirect(
            route('meter-issues.show', $issue)
        );

        $this->assertDatabaseHas('meter_issues', [
            'id' => $issue->id,
            'status' => 'UNDER_INSPECTION',
        ]);
    }

    public function test_administrator_can_resolve_issue(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        app(MeterIssueService::class)->startInspection(
            $issue,
            $admin
        );

        $response = $this->actingAs($admin)
            ->patch(route('meter-issues.status', $issue), [
                'status' => 'RESOLVED',
                'resolution' => 'Replaced damaged meter component.',
            ]);

        $response->assertRedirect(
            route('meter-issues.show', $issue)
        );

        $this->assertDatabaseHas('meter_issues', [
            'id' => $issue->id,
            'status' => 'RESOLVED',
            'resolved_by' => $admin->id,
        ]);
    }

    public function test_administrator_can_cancel_issue(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $this->actingAs($admin)
            ->patch(route('meter-issues.status', $issue), [
                'status' => 'CANCELLED',
                'resolution' => 'Duplicate report.',
            ])
            ->assertRedirect(
                route('meter-issues.show', $issue)
            );

        $this->assertDatabaseHas('meter_issues', [
            'id' => $issue->id,
            'status' => 'CANCELLED',
        ]);
    }

    public function test_staff_cannot_change_issue_status(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $staff = $this->createStaff();

        $this->actingAs($staff)
            ->patch(route('meter-issues.status', $issue), [
                'status' => 'UNDER_INSPECTION',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('meter_issues', [
            'id' => $issue->id,
            'status' => 'REPORTED',
        ]);
    }

    public function test_status_change_rejects_invalid_status(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $this->actingAs($admin)
            ->patch(route('meter-issues.status', $issue), [
                'status' => 'INVALID_STATUS',
            ])
            ->assertSessionHasErrors('status');
    }

    public function test_resolving_issue_requires_resolution(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        app(MeterIssueService::class)->startInspection(
            $issue,
            $admin
        );

        $this->actingAs($admin)
            ->patch(route('meter-issues.status', $issue), [
                'status' => 'RESOLVED',
                'resolution' => '',
            ])
            ->assertSessionHasErrors('resolution');

        $this->assertDatabaseHas('meter_issues', [
            'id' => $issue->id,
            'status' => 'UNDER_INSPECTION',
        ]);
    }

    public function test_status_change_rejects_invalid_transition(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $this->actingAs($admin)
            ->patch(route('meter-issues.status', $issue), [
                'status' => 'RESOLVED',
                'resolution' => 'Successfully repaired.',
            ])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('meter_issues', [
            'id' => $issue->id,
            'status' => 'REPORTED',
        ]);
    }

    public function test_successful_status_change_creates_audit_record(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $this->actingAs($admin)
            ->patch(route('meter-issues.status', $issue), [
                'status' => 'UNDER_INSPECTION',
            ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'METER_ISSUE_STATUS_CHANGED',
            'entity_type' => 'MeterIssue',
            'entity_key' => (string) $issue->id,
        ]);
    }
}
