<?php

namespace Tests\Feature;

use App\Enums\StaffDesignation;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\AuditService;
use App\Services\EmployeeManagementService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class EmployeeManagementServiceTest extends TestCase
{
    use RefreshDatabase;

    private EmployeeManagementService $service;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(EmployeeManagementService::class);

        $this->admin = User::factory()->admin()->create();
    }

    private function employeeAttributes(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Juan',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
            'email' => 'juan@aquora.test',
            'contact_number' => '09123456789',
            'role' => 'STAFF',
            'designation' => 'COLLECTOR',
        ], $overrides);
    }

    private function createSession(User $employee): void
    {
        config(['session.driver' => 'database']);

        DB::table('sessions')->insert([
            'id' => 'employee-test-'.$employee->id,
            'user_id' => $employee->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Automated test',
            'payload' => base64_encode('test-session'),
            'last_activity' => time(),
        ]);
    }

    public function test_admin_can_create_employee(): void
    {
        $result = $this->service->create(
            $this->admin,
            $this->employeeAttributes()
        );

        $employee = $result['employee'];

        $this->assertDatabaseHas('users', [
            'id' => $employee->id,
            'email' => 'juan@aquora.test',
            'role' => 'STAFF',
            'designation' => 'COLLECTOR',
            'status' => 'ACTIVE',
        ]);

        $this->assertSame(
            'Juan Santos Dela Cruz',
            $employee->name
        );
    }

    public function test_employee_number_is_generated_automatically(): void
    {
        $result = $this->service->create(
            $this->admin,
            $this->employeeAttributes()
        );

        $this->assertSame(
            'AQ-EMP-0001',
            $result['employee']->employee_number
        );
    }

    public function test_employee_numbers_are_sequential(): void
    {
        $first = $this->service->create(
            $this->admin,
            $this->employeeAttributes()
        );

        $second = $this->service->create(
            $this->admin,
            $this->employeeAttributes([
                'email' => 'second@aquora.test',
            ])
        );

        $this->assertSame(
            'AQ-EMP-0001',
            $first['employee']->employee_number
        );

        $this->assertSame(
            'AQ-EMP-0002',
            $second['employee']->employee_number
        );
    }

    public function test_employee_number_continues_existing_sequence(): void
    {
        User::factory()->collector()->create([
            'employee_number' => 'AQ-EMP-0010',
        ]);

        $result = $this->service->create(
            $this->admin,
            $this->employeeAttributes()
        );

        $this->assertSame(
            'AQ-EMP-0011',
            $result['employee']->employee_number
        );
    }

    public function test_temporary_password_is_generated_and_hashed(): void
    {
        $result = $this->service->create(
            $this->admin,
            $this->employeeAttributes()
        );

        $employee = $result['employee'];
        $password = $result['temporary_password'];

        $this->assertSame(20, strlen($password));

        $this->assertNotSame(
            $password,
            $employee->password
        );

        $this->assertTrue(
            Hash::check($password, $employee->password)
        );
    }

    public function test_new_employee_must_change_password(): void
    {
        $result = $this->service->create(
            $this->admin,
            $this->employeeAttributes()
        );

        $this->assertTrue(
            $result['employee']->requiresPasswordChange()
        );
    }

    public function test_new_employee_email_is_initially_unverified(): void
    {
        $result = $this->service->create(
            $this->admin,
            $this->employeeAttributes()
        );

        $this->assertNull(
            $result['employee']->email_verified_at
        );
    }

    public function test_admin_can_create_another_administrator(): void
    {
        $result = $this->service->create(
            $this->admin,
            $this->employeeAttributes([
                'role' => 'ADMIN',
                'designation' => null,
            ])
        );

        $this->assertTrue($result['employee']->isAdmin());

        $this->assertNull($result['employee']->designation);
    }

    public function test_staff_cannot_create_employee(): void
    {
        $staff = User::factory()->collector()->create();

        $this->expectException(AuthorizationException::class);

        $this->service->create(
            $staff,
            $this->employeeAttributes()
        );
    }

    public function test_inactive_admin_cannot_create_employee(): void
    {
        $admin = User::factory()->admin()->inactive()->create();

        $this->expectException(AuthorizationException::class);

        $this->service->create(
            $admin,
            $this->employeeAttributes()
        );
    }

    public function test_admin_requiring_password_change_cannot_create_employee(): void
    {
        $admin = User::factory()
            ->admin()
            ->requiresPasswordChange()
            ->create();

        $this->expectException(AuthorizationException::class);

        $this->service->create(
            $admin,
            $this->employeeAttributes()
        );
    }

    public function test_duplicate_email_is_rejected(): void
    {
        User::factory()->create([
            'email' => 'juan@aquora.test',
        ]);

        $this->expectException(ValidationException::class);

        $this->service->create(
            $this->admin,
            $this->employeeAttributes()
        );
    }

    public function test_invalid_email_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->service->create(
            $this->admin,
            $this->employeeAttributes([
                'email' => 'invalid-email',
            ])
        );
    }

    public function test_staff_requires_designation(): void
    {
        $this->expectException(ValidationException::class);

        $this->service->create(
            $this->admin,
            $this->employeeAttributes([
                'designation' => null,
            ])
        );
    }

    public function test_admin_cannot_have_staff_designation(): void
    {
        $this->expectException(ValidationException::class);

        $this->service->create(
            $this->admin,
            $this->employeeAttributes([
                'role' => 'ADMIN',
                'designation' => 'COLLECTOR',
            ])
        );
    }

    public function test_invalid_role_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->service->create(
            $this->admin,
            $this->employeeAttributes([
                'role' => 'INVALID_ROLE',
            ])
        );
    }

    public function test_admin_can_update_employee_information(): void
    {
        $employee = User::factory()->collector()->create();

        $updated = $this->service->update(
            $this->admin,
            $employee->id,
            $this->employeeAttributes([
                'reason' => 'Verified employee record',
                'first_name' => 'Pedro',
                'email' => $employee->email,
            ])
        );

        $this->assertSame('Pedro', $updated->first_name);

        $this->assertSame(
            $employee->employee_number,
            $updated->employee_number
        );
    }

    public function test_employee_email_change_clears_verification(): void
    {
        $employee = User::factory()->collector()->create();

        $updated = $this->service->update(
            $this->admin,
            $employee->id,
            $this->employeeAttributes([
                'reason' => 'Verified employee record',
                'email' => 'updated@aquora.test',
            ])
        );

        $this->assertSame(
            'updated@aquora.test',
            $updated->email
        );

        $this->assertNull($updated->email_verified_at);
    }

    public function test_email_change_invalidates_employee_sessions(): void
    {
        $employee = User::factory()->collector()->create();

        $this->createSession($employee);

        $this->service->update(
            $this->admin,
            $employee->id,
            $this->employeeAttributes([
                'reason' => 'Verified employee record',
                'email' => 'updated@aquora.test',
            ])
        );

        $this->assertDatabaseMissing('sessions', [
            'user_id' => $employee->id,
        ]);
    }

    public function test_personal_information_update_cannot_change_role(): void
    {
        $employee = User::factory()->collector()->create();

        $updated = $this->service->update(
            $this->admin,
            $employee->id,
            $this->employeeAttributes([
                'reason' => 'Verified employee record',
                'email' => $employee->email,
                'role' => 'ADMIN',
                'designation' => null,
                'employee_number' => 'UNAUTHORIZED',
                'status' => 'INACTIVE',
            ])
        );

        $this->assertSame(UserRole::STAFF, $updated->role);

        $this->assertSame(
            StaffDesignation::COLLECTOR,
            $updated->designation
        );

        $this->assertSame(UserStatus::ACTIVE, $updated->status);

        $this->assertSame(
            $employee->employee_number,
            $updated->employee_number
        );
    }

    public function test_admin_can_change_staff_designation(): void
    {
        $employee = User::factory()->collector()->create();

        $updated = $this->service->changeRole(
            $this->admin,
            $employee->id,
            UserRole::STAFF,
            StaffDesignation::TREASURER,
            'Employee reassignment.'
        );

        $this->assertSame(
            StaffDesignation::TREASURER,
            $updated->designation
        );
    }

    public function test_admin_can_promote_staff_to_administrator(): void
    {
        $employee = User::factory()->collector()->create();

        $updated = $this->service->changeRole(
            $this->admin,
            $employee->id,
            UserRole::ADMIN,
            null,
            'Approved promotion.'
        );

        $this->assertTrue($updated->isAdmin());

        $this->assertNull($updated->designation);
    }

    public function test_admin_cannot_change_own_role(): void
    {
        $this->expectException(ValidationException::class);

        $this->service->changeRole(
            $this->admin,
            $this->admin->id,
            UserRole::STAFF,
            StaffDesignation::COLLECTOR,
            'Role change.'
        );
    }

    public function test_role_change_invalidates_sessions(): void
    {
        $employee = User::factory()->collector()->create();

        $this->createSession($employee);

        $this->service->changeRole(
            $this->admin,
            $employee->id,
            UserRole::STAFF,
            StaffDesignation::METER_READER,
            'Employee reassignment.'
        );

        $this->assertDatabaseMissing('sessions', [
            'user_id' => $employee->id,
        ]);
    }

    public function test_admin_can_deactivate_employee(): void
    {
        $employee = User::factory()->collector()->create();

        $updated = $this->service->deactivate(
            $this->admin,
            $employee->id,
            'Employee account suspended.'
        );

        $this->assertSame(
            UserStatus::INACTIVE,
            $updated->status
        );
    }

    public function test_admin_can_reactivate_employee(): void
    {
        $employee = User::factory()->collector()->inactive()->create();

        $updated = $this->service->activate(
            $this->admin,
            $employee->id,
            'Employee account restored.'
        );

        $this->assertSame(
            UserStatus::ACTIVE,
            $updated->status
        );
    }

    public function test_admin_cannot_deactivate_own_account(): void
    {
        $this->expectException(ValidationException::class);

        $this->service->deactivate(
            $this->admin,
            $this->admin->id,
            'Deactivate administrator.'
        );
    }

    public function test_admin_can_deactivate_another_admin(): void
    {
        $employee = User::factory()->admin()->create();

        $updated = $this->service->deactivate(
            $this->admin,
            $employee->id,
            'Approved account suspension.'
        );

        $this->assertFalse($updated->isActive());

        $this->assertTrue($this->admin->fresh()->isActive());
    }

    public function test_last_active_admin_cannot_be_deactivated(): void
    {
        $this->assertSame(
            1,
            User::query()
                ->where('role', 'ADMIN')
                ->where('status', 'ACTIVE')
                ->count()
        );

        try {
            $this->service->deactivate(
                $this->admin,
                $this->admin->id,
                'Deactivate administrator.'
            );

            $this->fail('The last active administrator was deactivated.');
        } catch (ValidationException $exception) {
            $this->assertTrue($this->admin->fresh()->isActive());
        }
    }

    public function test_deactivation_invalidates_sessions(): void
    {
        $employee = User::factory()->collector()->create();

        $this->createSession($employee);

        $this->service->deactivate(
            $this->admin,
            $employee->id,
            'Employee account suspended.'
        );

        $this->assertDatabaseMissing('sessions', [
            'user_id' => $employee->id,
        ]);
    }

    public function test_status_change_requires_reason(): void
    {
        $employee = User::factory()->collector()->create();

        $this->expectException(ValidationException::class);

        $this->service->deactivate(
            $this->admin,
            $employee->id,
            '   '
        );
    }

    public function test_admin_can_reset_employee_password(): void
    {
        $employee = User::factory()->collector()->create();

        $oldPassword = $employee->password;

        $result = $this->service->resetPassword(
            $this->admin,
            $employee->id,
            'Employee requested password assistance.'
        );

        $updated = $result['employee'];

        $this->assertNotSame(
            $oldPassword,
            $updated->password
        );

        $this->assertTrue(
            Hash::check(
                $result['temporary_password'],
                $updated->password
            )
        );

        $this->assertTrue(
            $updated->requiresPasswordChange()
        );
    }

    public function test_admin_cannot_use_assisted_reset_on_own_account(): void
    {
        $this->expectException(ValidationException::class);

        $this->service->resetPassword(
            $this->admin,
            $this->admin->id,
            'Password assistance.'
        );
    }

    public function test_inactive_employee_password_cannot_be_reset(): void
    {
        $employee = User::factory()->collector()->inactive()->create();

        $this->expectException(ValidationException::class);

        $this->service->resetPassword(
            $this->admin,
            $employee->id,
            'Password assistance.'
        );
    }

    public function test_password_reset_invalidates_sessions_and_reset_tokens(): void
    {
        $employee = User::factory()->collector()->create();

        $this->createSession($employee);

        $token = Password::createToken($employee);

        $this->assertTrue(
            Password::tokenExists($employee, $token)
        );

        $this->service->resetPassword(
            $this->admin,
            $employee->id,
            'Password assistance.'
        );

        $this->assertDatabaseMissing('sessions', [
            'user_id' => $employee->id,
        ]);

        $this->assertFalse(
            Password::tokenExists($employee, $token)
        );
    }

    public function test_employee_creation_generates_audit_record(): void
    {
        $result = $this->service->create(
            $this->admin,
            $this->employeeAttributes()
        );

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'action' => 'EMPLOYEE_CREATED',
            'entity_type' => 'users',
            'entity_key' => (string) $result['employee']->id,
        ]);
    }

    public function test_employee_update_generates_audit_record(): void
    {
        $employee = User::factory()->collector()->create();

        $this->service->update(
            $this->admin,
            $employee->id,
            $this->employeeAttributes([
                'reason' => 'Verified employee record',
                'email' => $employee->email,
            ])
        );

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'EMPLOYEE_UPDATED',
            'entity_key' => (string) $employee->id,
        ]);
    }

    public function test_role_change_generates_audit_record(): void
    {
        $employee = User::factory()->collector()->create();

        $this->service->changeRole(
            $this->admin,
            $employee->id,
            UserRole::STAFF,
            StaffDesignation::TREASURER,
            'Approved reassignment.'
        );

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'EMPLOYEE_ROLE_CHANGED',
            'entity_key' => (string) $employee->id,
            'reason' => 'Approved reassignment.',
        ]);
    }

    public function test_password_reset_generates_audit_record(): void
    {
        $employee = User::factory()->collector()->create();

        $this->service->resetPassword(
            $this->admin,
            $employee->id,
            'Password assistance.'
        );

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'EMPLOYEE_PASSWORD_RESET',
            'entity_key' => (string) $employee->id,
        ]);
    }

    public function test_audit_records_do_not_expose_credentials(): void
    {
        $result = $this->service->create(
            $this->admin,
            $this->employeeAttributes()
        );

        $log = ActivityLog::query()
            ->where('action', 'EMPLOYEE_CREATED')
            ->firstOrFail();

        $this->assertArrayNotHasKey(
            'password',
            $log->new_values
        );

        $this->assertArrayNotHasKey(
            'temporary_password',
            $log->new_values
        );

        $this->assertArrayNotHasKey(
            'remember_token',
            $log->new_values
        );

        $this->assertStringNotContainsString(
            $result['temporary_password'],
            $log->toJson()
        );

        $this->assertStringNotContainsString(
            $result['employee']->password,
            $log->toJson()
        );
    }

    public function test_repeated_deactivation_does_not_duplicate_audit_logs(): void
    {
        $employee = User::factory()->collector()->create();

        $this->service->deactivate(
            $this->admin,
            $employee->id,
            'Account suspended.'
        );

        $this->service->deactivate(
            $this->admin,
            $employee->id,
            'Account already suspended.'
        );

        $this->assertSame(
            1,
            ActivityLog::query()
                ->where('action', 'EMPLOYEE_DEACTIVATED')
                ->where('entity_key', (string) $employee->id)
                ->count()
        );
    }

    private function useFailingAuditService(): void
    {
        $auditService = \Mockery::mock(AuditService::class);

        $auditService
            ->shouldReceive('record')
            ->once()
            ->andThrow(new RuntimeException('Audit service unavailable.'));

        $this->app->instance(AuditService::class, $auditService);

        // Re-resolve the service so it receives the mocked audit dependency.
        $this->service = app(EmployeeManagementService::class);
    }

    public function test_employee_creation_is_rolled_back_when_audit_recording_fails(): void
    {
        $this->useFailingAuditService();

        try {
            $this->service->create(
                $this->admin,
                $this->employeeAttributes()
            );

            $this->fail('Employee creation should fail when audit recording fails.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Audit service unavailable.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseMissing('users', [
            'email' => 'juan@aquora.test',
        ]);
    }

    public function test_employee_update_is_rolled_back_when_audit_recording_fails(): void
    {
        $employee = User::factory()->collector()->create([
            'first_name' => 'Juan',
            'name' => 'Juan Santos Dela Cruz',
        ]);

        $this->useFailingAuditService();

        try {
            $this->service->update(
                $this->admin,
                $employee->id,
                $this->employeeAttributes([
                    'reason' => 'Verified employee record',
                    'first_name' => 'Pedro',
                    'email' => $employee->email,
                ])
            );

            $this->fail('Employee update should fail when audit recording fails.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Audit service unavailable.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseHas('users', [
            'id' => $employee->id,
            'first_name' => 'Juan',
        ]);

        $this->assertSame(
            'Juan',
            $employee->fresh()->first_name
        );
    }

    public function test_employee_deactivation_is_rolled_back_when_audit_recording_fails(): void
    {
        $employee = User::factory()->collector()->create();

        $this->useFailingAuditService();

        try {
            $this->service->deactivate(
                $this->admin,
                $employee->id,
                'Approved account suspension.'
            );

            $this->fail('Employee deactivation should fail when audit recording fails.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Audit service unavailable.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseHas('users', [
            'id' => $employee->id,
            'status' => 'ACTIVE',
        ]);

        $this->assertTrue($employee->fresh()->isActive());
    }
}
