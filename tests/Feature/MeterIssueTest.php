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
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MeterIssueTest extends TestCase
{
    use RefreshDatabase;

    private MeterIssueService $issueService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->issueService = app(MeterIssueService::class);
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

    private function createIssue(
        User $admin,
        Concessionaire $meter,
        array $overrides = []
    ): MeterIssue {
        return $this->issueService->report(
            $this->validIssueData($meter, $overrides),
            $admin
        );
    }

    // ==========================================
    // ISSUE REGISTRATION
    // ==========================================

    public function test_meter_issue_can_be_reported(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->issueService->report(
            $this->validIssueData($meter),
            $admin
        );

        $this->assertDatabaseHas('meter_issues', [
            'id' => $issue->id,
            'meter_number' => '0000123456',
            'issue_type' => 'LEAKAGE',
            'status' => 'REPORTED',
            'reported_by' => $admin->id,
        ]);

        $this->assertEquals(
            MeterIssueStatus::REPORTED,
            $issue->status
        );
    }

    public function test_issue_description_is_trimmed(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter, [
            'description' => '  Damaged water meter  ',
        ]);

        $this->assertEquals(
            'Damaged water meter',
            $issue->description
        );
    }

    public function test_issue_preserves_meter_number_leading_zeros(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $this->assertEquals(
            '0000123456',
            $issue->meter_number
        );
    }

    public function test_issue_belongs_to_concessionaire(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $this->assertEquals(
            $meter->meter_number,
            $issue->concessionaire->meter_number
        );
    }

    public function test_issue_belongs_to_reporting_employee(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $this->assertEquals(
            $admin->id,
            $issue->reportedBy->id
        );
    }

    // ==========================================
    // REGISTRATION VALIDATION
    // ==========================================

    public function test_nonexistent_meter_is_rejected(): void
    {
        $admin = $this->createAdmin();

        $this->expectException(ValidationException::class);

        $this->issueService->report([
            'meter_number' => '9999999999',
            'issue_type' => 'LEAKAGE',
            'description' => 'Water leakage detected.',
            'reported_at' => now()->subDay()->toDateString(),
        ], $admin);
    }

    public function test_invalid_issue_type_is_rejected(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $this->expectException(ValidationException::class);

        $this->issueService->report(
            $this->validIssueData($meter, [
                'issue_type' => 'INVALID_TYPE',
            ]),
            $admin
        );
    }

    public function test_missing_issue_type_is_rejected(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $data = $this->validIssueData($meter);
        unset($data['issue_type']);

        $this->expectException(ValidationException::class);

        $this->issueService->report($data, $admin);
    }

    public function test_short_description_is_rejected(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $this->expectException(ValidationException::class);

        $this->issueService->report(
            $this->validIssueData($meter, [
                'description' => 'Bad',
            ]),
            $admin
        );
    }

    public function test_empty_description_is_rejected(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $this->expectException(ValidationException::class);

        $this->issueService->report(
            $this->validIssueData($meter, [
                'description' => '',
            ]),
            $admin
        );
    }

    public function test_description_exceeding_limit_is_rejected(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $this->expectException(ValidationException::class);

        $this->issueService->report(
            $this->validIssueData($meter, [
                'description' => str_repeat('A', 5001),
            ]),
            $admin
        );
    }

    public function test_reported_date_follows_manila_midnight(): void
    {
        $this->travelTo(
            \Illuminate\Support\Carbon::parse(
                '2026-12-31 15:59:59',
                'UTC'
            )
        );

        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $data = $this->validIssueData($meter, [
            'reported_at' => '2027-01-01',
        ]);

        try {
            $this->issueService->report($data, $admin);

            $this->fail(
                'Tomorrow in Manila must be rejected.'
            );
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'reported_at',
                $exception->errors()
            );
        }

        $this->travelTo(
            \Illuminate\Support\Carbon::parse(
                '2026-12-31 16:00:00',
                'UTC'
            )
        );

        $issue = $this->issueService->report(
            $data,
            $admin
        );

        $this->assertSame(
            '2027-01-01',
            $issue->reported_at->toDateString()
        );
    }

    public function test_existing_issue_respects_role_permissions(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);
        $reader = $this->createStaff();

        $issue = $this->issueService->report(
            $this->validIssueData($meter),
            $reader
        );

        $details = route('meter-issues.show', $issue);
        $status = route('meter-issues.status', $issue);

        $this->actingAs(User::factory()->collector()->create());

        $this->get($details)->assertForbidden();
        $this->patch($status)->assertForbidden();

        $this->actingAs(User::factory()->treasurer()->create());

        $this->get($details)
            ->assertOk()
            ->assertDontSee($status, false);

        $this->patch($status)->assertForbidden();

        $this->actingAs($reader);

        $this->get($details)->assertOk();
        $this->patch($status)->assertForbidden();

        $this->assertSame(
            'REPORTED',
            $issue->fresh()->status->value
        );

        $this->actingAs($admin);

        $this->get($details)
            ->assertOk()
            ->assertSee($status, false);
    }

    public function test_repair_migration_preserves_existing_meter_issues(): void
    {
        $this->assertSame(
            'sqlite',
            \Illuminate\Support\Facades\DB::connection()->getDriverName()
        );

        $this->assertSame(
            ':memory:',
            \Illuminate\Support\Facades\DB::connection()->getDatabaseName()
        );

        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->issueService->report(
            $this->validIssueData($meter),
            $admin
        );

        $migration = require database_path(
            'migrations/2026_12_28_011222_ensure_meter_issues_table_exists.php'
        );

        $migration->up();
        $migration->down();

        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasTable('meter_issues')
        );

        $this->assertDatabaseHas('meter_issues', [
            'id' => $issue->id,
            'meter_number' => $meter->meter_number,
        ]);
    }

    public function test_future_reported_date_is_rejected(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $this->expectException(ValidationException::class);

        $this->issueService->report(
            $this->validIssueData($meter, [
                'reported_at' => now('Asia/Manila')->addDay()->toDateString(),
            ]),
            $admin
        );
    }

    public function test_invalid_reported_date_format_is_rejected(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $this->expectException(ValidationException::class);

        $this->issueService->report(
            $this->validIssueData($meter, [
                'reported_at' => '12/28/2026',
            ]),
            $admin
        );
    }

    public function test_missing_reported_date_is_rejected(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $data = $this->validIssueData($meter);
        unset($data['reported_at']);

        $this->expectException(ValidationException::class);

        $this->issueService->report($data, $admin);
    }

    public function test_unpersisted_employee_cannot_report_issue(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $unpersistedUser = new User();

        $this->expectException(ValidationException::class);

        $this->issueService->report(
            $this->validIssueData($meter),
            $unpersistedUser
        );
    }

    // ==========================================
    // STATUS TRANSITIONS
    // ==========================================

    public function test_reported_issue_can_enter_inspection(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);
        $issue = $this->createIssue($admin, $meter);

        $updated = $this->issueService->startInspection(
            $issue,
            $admin
        );

        $this->assertEquals(
            MeterIssueStatus::UNDER_INSPECTION,
            $updated->status
        );
    }

    public function test_inspected_issue_can_be_resolved(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);
        $issue = $this->createIssue($admin, $meter);

        $this->issueService->startInspection($issue, $admin);

        $updated = $this->issueService->resolve(
            $issue,
            'Replaced damaged meter component.',
            $admin
        );

        $this->assertEquals(
            MeterIssueStatus::RESOLVED,
            $updated->status
        );

        $this->assertNotNull($updated->resolved_at);

        $this->assertEquals(
            $admin->id,
            $updated->resolved_by
        );
    }

    public function test_resolving_issue_requires_resolution(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);
        $issue = $this->createIssue($admin, $meter);

        $this->issueService->startInspection($issue, $admin);

        $this->expectException(ValidationException::class);

        $this->issueService->resolve(
            $issue,
            '',
            $admin
        );
    }

    public function test_short_resolution_is_rejected(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);
        $issue = $this->createIssue($admin, $meter);

        $this->issueService->startInspection($issue, $admin);

        $this->expectException(ValidationException::class);

        $this->issueService->resolve(
            $issue,
            'Bad',
            $admin
        );
    }

    public function test_reported_issue_can_be_cancelled(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);
        $issue = $this->createIssue($admin, $meter);

        $updated = $this->issueService->cancel(
            $issue,
            $admin,
            'Duplicate report.'
        );

        $this->assertEquals(
            MeterIssueStatus::CANCELLED,
            $updated->status
        );

        $this->assertEquals(
            'Duplicate report.',
            $updated->resolution
        );

        $this->assertNotNull($updated->resolved_at);
    }

    public function test_inspected_issue_can_be_cancelled(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);
        $issue = $this->createIssue($admin, $meter);

        $this->issueService->startInspection($issue, $admin);

        $updated = $this->issueService->cancel(
            $issue,
            $admin
        );

        $this->assertEquals(
            MeterIssueStatus::CANCELLED,
            $updated->status
        );
    }

    public function test_resolved_issue_cannot_be_changed_again(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);
        $issue = $this->createIssue($admin, $meter);

        $this->issueService->startInspection($issue, $admin);

        $this->issueService->resolve(
            $issue,
            'Successfully repaired.',
            $admin
        );

        $this->expectException(ValidationException::class);

        $this->issueService->cancel(
            $issue,
            $admin
        );
    }

    public function test_cancelled_issue_cannot_be_reopened(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);
        $issue = $this->createIssue($admin, $meter);

        $this->issueService->cancel($issue, $admin);

        $this->expectException(ValidationException::class);

        $this->issueService->startInspection(
            $issue,
            $admin
        );
    }

    public function test_duplicate_status_transition_is_rejected(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);
        $issue = $this->createIssue($admin, $meter);

        $this->issueService->startInspection($issue, $admin);

        $this->expectException(ValidationException::class);

        $this->issueService->startInspection(
            $issue,
            $admin
        );
    }

    public function test_unpersisted_employee_cannot_change_status(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);
        $issue = $this->createIssue($admin, $meter);

        $this->expectException(ValidationException::class);

        $this->issueService->startInspection(
            $issue,
            new User()
        );
    }

    public function test_resolution_exceeding_limit_is_rejected(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);
        $issue = $this->createIssue($admin, $meter);

        $this->issueService->startInspection($issue, $admin);

        $this->expectException(ValidationException::class);

        $this->issueService->resolve(
            $issue,
            str_repeat('A', 5001),
            $admin
        );
    }

    // ==========================================
    // AUDIT LOGGING
    // ==========================================

    public function test_reporting_issue_creates_audit_record(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);

        $issue = $this->createIssue($admin, $meter);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'METER_ISSUE_REPORTED',
            'entity_type' => 'MeterIssue',
            'entity_key' => (string) $issue->id,
        ]);
    }

    public function test_status_change_creates_audit_record(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);
        $issue = $this->createIssue($admin, $meter);

        $this->issueService->startInspection($issue, $admin);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'METER_ISSUE_STATUS_CHANGED',
            'entity_type' => 'MeterIssue',
            'entity_key' => (string) $issue->id,
        ]);
    }

    public function test_failed_status_change_does_not_create_audit_record(): void
    {
        $admin = $this->createAdmin();
        $meter = $this->createMeter($admin);
        $issue = $this->createIssue($admin, $meter);

        $initialCount = ActivityLog::where(
            'action',
            'METER_ISSUE_STATUS_CHANGED'
        )->count();

        try {
            $this->issueService->resolve(
                $issue,
                'Invalid transition.',
                $admin
            );
        } catch (ValidationException) {
            // Expected validation failure.
        }

        $this->assertDatabaseCount(
            'activity_logs',
            $initialCount + 1
        );

        $this->assertDatabaseHas('meter_issues', [
            'id' => $issue->id,
            'status' => 'REPORTED',
        ]);
    }
}
