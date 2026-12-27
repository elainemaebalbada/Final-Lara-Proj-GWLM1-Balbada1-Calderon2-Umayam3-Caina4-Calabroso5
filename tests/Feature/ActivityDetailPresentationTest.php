<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityDetailPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_correction_activity_has_readable_labels(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->treasurer()->create();

        $activity = app(AuditService::class)->record(
            actor: $staff,
            action: 'CORRECTION_REQUESTED',
            entityType: 'correction_requests',
            entityKey: 1,
            description: 'Correction request was submitted.',
            newValues: [
                'number' => 'AQ-COR-202612-00001',
                'status' => 'PENDING',
                'entity_type' => 'users',
                'entity_key' => '21',
                'correction_type' => 'CONTACT_NUMBER',
            ],
            reason: 'Request to update the contact number.',
            ipAddress: '127.0.0.1',
        );

        $this->actingAs($admin)
            ->get(route('activity-logs.show', $activity))
            ->assertOk()
            ->assertSee('Correction Requested')
            ->assertSee('Request Status')
            ->assertSee('Pending')
            ->assertSee('Contact Number')
            ->assertSee('AQ-COR-202612-00001')
            ->assertSee('Target Record ID')
            ->assertSee('Technical details')
            ->assertSee('CORRECTION_REQUESTED')
            ->assertSee('correction_requests')
            ->assertSee('127.0.0.1')
            ->assertDontSee('Account Status');

        $this->assertDatabaseCount('activity_logs', 1);
    }

    public function test_employee_activity_retains_account_status_label(): void
    {
        $admin = User::factory()->admin()->create();

        $activity = app(AuditService::class)->record(
            actor: $admin,
            action: 'EMPLOYEE_ACTIVATED',
            entityType: 'users',
            entityKey: $admin->id,
            description: 'Employee account activated.',
            oldValues: [
                'status' => 'INACTIVE',
            ],
            newValues: [
                'status' => 'ACTIVE',
            ],
        );

        $this->actingAs($admin)
            ->get(route('activity-logs.show', $activity))
            ->assertOk()
            ->assertSee('Employee Activated')
            ->assertSee('Account Status')
            ->assertSee('Inactive')
            ->assertSee('Active')
            ->assertDontSee('Request Status');
    }
}
