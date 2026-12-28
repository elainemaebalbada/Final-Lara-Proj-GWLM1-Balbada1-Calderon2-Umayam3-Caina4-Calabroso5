<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\AuditService;
use App\Support\AuditRecordLabel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditRecordLabelTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_entity_types_have_readable_labels(): void
    {
        $this->assertSame(
            'Employee',
            AuditRecordLabel::type('users')
        );

        $this->assertSame(
            'Correction Request',
            AuditRecordLabel::type('correction_requests')
        );

        $this->assertSame(
            'System Setting',
            AuditRecordLabel::type('system_settings')
        );

        $this->assertSame(
            'Water Tariff',
            AuditRecordLabel::type('water_rates')
        );
    }

    public function test_employee_reference_uses_stored_identifier(): void
    {
        $activity = new ActivityLog([
            'entity_type' => 'users',
            'entity_key' => '21',
            'new_values' => [
                'employee_number' => 'AQ-EMP-0011',
            ],
        ]);

        $this->assertSame(
            'AQ-EMP-0011',
            AuditRecordLabel::reference($activity)
        );
    }

    public function test_correction_reference_uses_stored_number(): void
    {
        $activity = new ActivityLog([
            'entity_type' => 'correction_requests',
            'entity_key' => '2',
            'new_values' => [
                'number' => 'AQ-COR-202612-00002',
            ],
        ]);

        $this->assertSame(
            'AQ-COR-202612-00002',
            AuditRecordLabel::reference($activity)
        );
    }

    public function test_missing_snapshot_identifier_uses_record_key(): void
    {
        $activity = new ActivityLog([
            'entity_type' => 'users',
            'entity_key' => '21',
        ]);

        $this->assertSame(
            'Record #21',
            AuditRecordLabel::reference($activity)
        );
    }

    public function test_setting_key_is_readable(): void
    {
        $activity = new ActivityLog([
            'entity_type' => 'system_settings',
            'entity_key' => 'payment_allowance_days',
        ]);

        $this->assertSame(
            'Payment Allowance Days',
            AuditRecordLabel::reference($activity)
        );
    }

    public function test_readable_labels_preserve_original_filter_values(): void
    {
        $admin = User::factory()->admin()->create();

        $activity = app(AuditService::class)->record(
            $admin,
            'EMPLOYEE_UPDATED',
            'users',
            $admin->id,
            'Employee information updated.'
        );

        $this->actingAs($admin)
            ->get(route('activity-logs.index', [
                'entity_type' => 'users',
            ]))
            ->assertOk()
            ->assertSee('Record Type')
            ->assertSee('value="users"', false)
            ->assertSee('Receipt', false, false)
            ->assertSee('Record #'.$admin->id);

        $this->assertDatabaseHas('activity_logs', [
            'id' => $activity->id,
            'entity_type' => 'users',
            'entity_key' => (string) $admin->id,
        ]);
    }
}
