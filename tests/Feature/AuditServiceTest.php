<?php

namespace Tests\Feature;

use App\Enums\StaffDesignation;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class AuditServiceTest extends TestCase
{
    use RefreshDatabase;

    private AuditService $auditService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->auditService = app(AuditService::class);
    }

    public function test_administrator_activity_can_be_recorded(): void
    {
        $actor = User::factory()->admin()->create();

        $log = $this->auditService->record(
            actor: $actor,
            action: 'EMPLOYEE_CREATED',
            entityType: 'users',
            entityKey: 100,
            description: 'Created an employee account.',
            newValues: [
                'status' => 'ACTIVE',
            ],
            ipAddress: '127.0.0.1',
        );

        $this->assertInstanceOf(ActivityLog::class, $log);

        $this->assertDatabaseHas('activity_logs', [
            'id' => $log->id,
            'user_id' => $actor->id,
            'actor_role' => UserRole::ADMIN->value,
            'actor_designation' => null,
            'action' => 'EMPLOYEE_CREATED',
            'entity_type' => 'users',
            'entity_key' => '100',
            'ip_address' => '127.0.0.1',
        ]);

        $this->assertSame(
            ['status' => 'ACTIVE'],
            $log->fresh()->new_values
        );

        $this->assertNotNull($log->created_at);
    }

    public function test_staff_designation_is_recorded(): void
    {
        $actor = User::factory()->collector()->create();

        $log = $this->auditService->record(
            actor: $actor,
            action: 'PAYMENT_RECORDED',
            entityType: 'payments',
            entityKey: 1,
            description: 'Recorded a payment.',
        );

        $this->assertSame(
            UserRole::STAFF->value,
            $log->actor_role
        );

        $this->assertSame(
            StaffDesignation::COLLECTOR->value,
            $log->actor_designation
        );
    }

    public function test_historical_actor_designation_is_preserved(): void
    {
        $actor = User::factory()->collector()->create();

        $log = $this->auditService->record(
            actor: $actor,
            action: 'PAYMENT_RECORDED',
            entityType: 'payments',
            entityKey: 1,
            description: 'Recorded a payment.',
        );

        $actor->forceFill([
            'designation' => StaffDesignation::TREASURER,
        ])->save();

        $this->assertSame(
            StaffDesignation::COLLECTOR->value,
            $log->fresh()->actor_designation
        );

        $this->assertSame(
            StaffDesignation::TREASURER,
            $log->fresh()->user->designation
        );
    }

    public function test_system_activity_can_have_no_actor(): void
    {
        $log = $this->auditService->record(
            actor: null,
            action: 'SYSTEM_EVENT',
            entityType: 'system',
            entityKey: null,
            description: 'System operation completed.',
        );

        $this->assertNull($log->user_id);
        $this->assertNull($log->actor_role);
        $this->assertNull($log->actor_designation);
        $this->assertNull($log->entity_key);
    }

    public function test_employee_relationship_is_available(): void
    {
        $actor = User::factory()->admin()->create();

        $log = $this->auditService->record(
            actor: $actor,
            action: 'TEST_EVENT',
            entityType: 'users',
            entityKey: $actor->id,
            description: 'Recorded an employee activity.',
        );

        $this->assertTrue($log->user->is($actor));
    }

    public function test_old_and_new_values_are_preserved(): void
    {
        $log = $this->auditService->record(
            actor: null,
            action: 'STATUS_CHANGED',
            entityType: 'users',
            entityKey: 1,
            description: 'Changed employee status.',
            oldValues: ['status' => 'ACTIVE'],
            newValues: ['status' => 'INACTIVE'],
            reason: 'Administrative decision.',
        )->fresh();

        $this->assertSame(
            ['status' => 'ACTIVE'],
            $log->old_values
        );

        $this->assertSame(
            ['status' => 'INACTIVE'],
            $log->new_values
        );

        $this->assertSame(
            'Administrative decision.',
            $log->reason
        );
    }

    public function test_sensitive_values_are_excluded(): void
    {
        $log = $this->auditService->record(
            actor: null,
            action: 'EMPLOYEE_UPDATED',
            entityType: 'users',
            entityKey: 1,
            description: 'Updated employee information.',
            oldValues: [
                'name' => 'Old Name',
                'password' => 'fake-old-password',
                'remember_token' => 'fake-token',
            ],
            newValues: [
                'name' => 'New Name',
                'password_confirmation' => 'fake-password',
                'api_key' => 'fake-api-key',
                'nested' => [
                    'status' => 'ACTIVE',
                    'access_token' => 'fake-access-token',
                    'card_number' => 'fake-card-number',
                    'session_payload' => 'fake-session',
                ],
            ],
        )->fresh();

        $this->assertSame(
            ['name' => 'Old Name'],
            $log->old_values
        );

        $this->assertSame([
            'name' => 'New Name',
            'nested' => [
                'status' => 'ACTIVE',
            ],
        ], $log->new_values);
    }

    public function test_meter_number_preserves_leading_zeros(): void
    {
        $log = $this->auditService->record(
            actor: null,
            action: 'METER_READING_RECORDED',
            entityType: 'meter_readings',
            entityKey: '0000123456',
            description: 'Recorded meter reading.',
        );

        $this->assertSame(
            '0000123456',
            $log->fresh()->entity_key
        );
    }

    public function test_empty_action_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->auditService->record(
            actor: null,
            action: ' ',
            entityType: 'users',
            entityKey: 1,
            description: 'Invalid audit event.',
        );
    }

    public function test_empty_entity_type_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->auditService->record(
            actor: null,
            action: 'TEST_EVENT',
            entityType: '',
            entityKey: 1,
            description: 'Invalid audit event.',
        );
    }

    public function test_empty_description_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->auditService->record(
            actor: null,
            action: 'TEST_EVENT',
            entityType: 'users',
            entityKey: 1,
            description: '',
        );
    }

    public function test_overlong_action_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->auditService->record(
            actor: null,
            action: str_repeat('A', 81),
            entityType: 'users',
            entityKey: 1,
            description: 'Invalid audit event.',
        );
    }

    public function test_overlong_entity_key_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->auditService->record(
            actor: null,
            action: 'TEST_EVENT',
            entityType: 'users',
            entityKey: str_repeat('1', 101),
            description: 'Invalid audit event.',
        );
    }

    public function test_invalid_ip_address_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->auditService->record(
            actor: null,
            action: 'TEST_EVENT',
            entityType: 'users',
            entityKey: 1,
            description: 'Invalid audit event.',
            ipAddress: 'invalid-ip',
        );
    }

    public function test_unpersisted_actor_is_rejected(): void
    {
        $actor = User::factory()->admin()->make();

        $this->expectException(InvalidArgumentException::class);

        $this->auditService->record(
            actor: $actor,
            action: 'TEST_EVENT',
            entityType: 'users',
            entityKey: 1,
            description: 'Invalid audit actor.',
        );
    }

    public function test_audit_log_cannot_be_updated(): void
    {
        $log = $this->auditService->record(
            actor: null,
            action: 'TEST_EVENT',
            entityType: 'system',
            entityKey: null,
            description: 'Original audit record.',
        );

        $this->expectException(LogicException::class);

        $log->update([
            'description' => 'Modified audit record.',
        ]);
    }

    public function test_audit_log_cannot_be_deleted(): void
    {
        $log = $this->auditService->record(
            actor: null,
            action: 'TEST_EVENT',
            entityType: 'system',
            entityKey: null,
            description: 'Protected audit record.',
        );

        $this->expectException(LogicException::class);

        $log->delete();
    }

    public function test_audit_record_is_rolled_back_with_transaction(): void
    {
        try {
            DB::transaction(function (): void {
                $this->auditService->record(
                    actor: null,
                    action: 'ROLLBACK_TEST',
                    entityType: 'system',
                    entityKey: null,
                    description: 'This operation will fail.',
                );

                throw new RuntimeException(
                    'Simulated transaction failure.'
                );
            });

            $this->fail('Expected transaction failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Simulated transaction failure.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseMissing('activity_logs', [
            'action' => 'ROLLBACK_TEST',
        ]);
    }

    public function test_successful_transaction_preserves_audit_record(): void
    {
        DB::transaction(function (): void {
            $this->auditService->record(
                actor: null,
                action: 'COMMIT_TEST',
                entityType: 'system',
                entityKey: null,
                description: 'Successful operation.',
            );
        });

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'COMMIT_TEST',
        ]);
    }
}
