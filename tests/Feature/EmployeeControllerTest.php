<?php

namespace Tests\Feature;

use App\Enums\StaffDesignation;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EmployeeControllerTest extends TestCase
{
    use RefreshDatabase;

    private function employeeData(array $overrides = []): array
    {
        return array_replace([
            'first_name' => 'Juan',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
            'email' => 'juan.delacruz@aquora.test',
            'contact_number' => '09123456789',
            'role' => 'STAFF',
            'designation' => 'COLLECTOR',
        ], $overrides);
    }

    public function test_admin_can_view_employee_listing(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertViewIs('employees.index')
            ->assertViewHas('employees')
            ->assertSee('Employee Management');
    }

    public function test_admin_can_search_employees(): void
    {
        $admin = User::factory()->admin()->create();

        $matching = User::factory()->collector()->create([
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'name' => 'Juan Dela Cruz',
            'email' => 'juan@aquora.test',
        ]);

        $other = User::factory()->collector()->create([
            'first_name' => 'Pedro',
            'last_name' => 'Reyes',
            'name' => 'Pedro Reyes',
            'email' => 'pedro@aquora.test',
        ]);

        $this->actingAs($admin)
            ->get(route('users.index', ['search' => 'JUAN']))
            ->assertOk()
            ->assertViewHas('employees', function ($employees) use ($matching, $other) {
                return $employees->getCollection()->contains('id', $matching->id)
                    && ! $employees->getCollection()->contains('id', $other->id);
            });
    }

    public function test_admin_can_filter_employees_by_role(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->collector()->create();

        $this->actingAs($admin)
            ->get(route('users.index', ['role' => 'STAFF']))
            ->assertOk()
            ->assertViewHas('employees', function ($employees) use ($admin, $staff) {
                return $employees->getCollection()->contains('id', $staff->id)
                    && ! $employees->getCollection()->contains('id', $admin->id);
            });
    }

    public function test_admin_can_filter_employees_by_status(): void
    {
        $admin = User::factory()->admin()->create();
        $inactive = User::factory()->inactive()->create();

        $this->actingAs($admin)
            ->get(route('users.index', ['status' => 'INACTIVE']))
            ->assertOk()
            ->assertViewHas('employees', function ($employees) use ($admin, $inactive) {
                return $employees->getCollection()->contains('id', $inactive->id)
                    && ! $employees->getCollection()->contains('id', $admin->id);
            });
    }

    public function test_admin_can_open_employee_registration_form(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('users.create'))
            ->assertOk()
            ->assertViewIs('employees.create')
            ->assertSee('Add Employee');
    }

    public function test_admin_can_create_staff_employee(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->post(route('users.store'), $this->employeeData());

        $response
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success')
            ->assertSessionHas('temporary_password');

        $employee = User::where('email', 'juan.delacruz@aquora.test')
            ->firstOrFail();

        $this->assertSame(UserRole::STAFF, $employee->role);
        $this->assertSame(StaffDesignation::COLLECTOR, $employee->designation);
        $this->assertSame(UserStatus::ACTIVE, $employee->status);
        $this->assertTrue($employee->requiresPasswordChange());
        $this->assertNotEmpty($employee->employee_number);

        $this->assertTrue(
            Hash::check(session('temporary_password'), $employee->password)
        );

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'EMPLOYEE_CREATED',
            'entity_key' => (string) $employee->id,
        ]);
    }

    public function test_admin_can_create_another_administrator(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('users.store'), $this->employeeData([
                'role' => 'ADMIN',
                'designation' => null,
            ]))
            ->assertRedirect(route('users.index'));

        $employee = User::where('email', 'juan.delacruz@aquora.test')
            ->firstOrFail();

        $this->assertSame(UserRole::ADMIN, $employee->role);
        $this->assertNull($employee->designation);
    }

    public function test_staff_designation_is_required_when_creating_staff(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('users.create'))
            ->post(route('users.store'), $this->employeeData([
                'designation' => null,
            ]))
            ->assertRedirect(route('users.create'))
            ->assertSessionHasErrors('designation');

        $this->assertDatabaseMissing('users', [
            'email' => 'juan.delacruz@aquora.test',
        ]);
    }

    public function test_duplicate_employee_email_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        User::factory()->collector()->create([
            'email' => 'juan.delacruz@aquora.test',
        ]);

        $this->actingAs($admin)
            ->from(route('users.create'))
            ->post(route('users.store'), $this->employeeData())
            ->assertSessionHasErrors('email');
    }

    public function test_admin_can_open_employee_edit_form(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->collector()->create();

        $this->actingAs($admin)
            ->get(route('users.edit', $employee))
            ->assertOk()
            ->assertViewIs('employees.edit')
            ->assertSee('Manage Employee')
            ->assertSee($employee->employee_number);
    }

    public function test_admin_can_update_employee_personal_information(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->collector()->create();

        $originalNumber = $employee->employee_number;

        $this->actingAs($admin)
            ->patch(route('users.update', $employee), [
                'reason' => 'Verified employee record',
                'first_name' => 'Updated',
                'middle_name' => 'Santos',
                'last_name' => 'Employee',
                'email' => $employee->email,
                'contact_number' => '09987654321',
            ])
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success');

        $employee->refresh();

        $this->assertSame('Updated', $employee->first_name);
        $this->assertSame('Employee', $employee->last_name);
        $this->assertSame('09987654321', $employee->contact_number);
        $this->assertSame($originalNumber, $employee->employee_number);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'EMPLOYEE_UPDATED',
            'entity_key' => (string) $employee->id,
        ]);
    }

    public function test_admin_can_change_staff_designation(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->collector()->create();

        $this->actingAs($admin)
            ->from(route('users.edit', $employee))
            ->patch(route('users.role.update', $employee), [
                'role' => 'STAFF',
                'designation' => 'TREASURER',
                'reason' => 'Approved employee reassignment.',
            ])
            ->assertRedirect(route('users.edit', $employee))
            ->assertSessionHas('success');

        $this->assertSame(
            StaffDesignation::TREASURER,
            $employee->fresh()->designation
        );

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'EMPLOYEE_ROLE_CHANGED',
            'entity_key' => (string) $employee->id,
        ]);
    }

    public function test_admin_can_deactivate_employee(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->collector()->create();

        $this->actingAs($admin)
            ->from(route('users.edit', $employee))
            ->patch(route('users.deactivate', $employee), [
                'reason' => 'Employee is no longer assigned to operations.',
            ])
            ->assertRedirect(route('users.edit', $employee))
            ->assertSessionHas('success');

        $this->assertSame(UserStatus::INACTIVE, $employee->fresh()->status);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'EMPLOYEE_DEACTIVATED',
            'entity_key' => (string) $employee->id,
        ]);
    }

    public function test_admin_can_reactivate_employee(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->collector()->inactive()->create();

        $this->actingAs($admin)
            ->from(route('users.edit', $employee))
            ->patch(route('users.activate', $employee), [
                'reason' => 'Employee has returned to active service.',
            ])
            ->assertRedirect(route('users.edit', $employee))
            ->assertSessionHas('success');

        $this->assertSame(UserStatus::ACTIVE, $employee->fresh()->status);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'EMPLOYEE_ACTIVATED',
            'entity_key' => (string) $employee->id,
        ]);
    }

    public function test_admin_can_reset_employee_password(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->collector()->create();

        $oldPassword = $employee->password;

        $this->actingAs($admin)
            ->from(route('users.edit', $employee))
            ->post(route('users.reset-password', $employee), [
                'reason' => 'Employee requested account recovery.',
            ])
            ->assertRedirect(route('users.edit', $employee))
            ->assertSessionHas('temporary_password');

        $employee->refresh();

        $this->assertNotSame($oldPassword, $employee->password);
        $this->assertTrue($employee->requiresPasswordChange());

        $this->assertTrue(
            Hash::check(session('temporary_password'), $employee->password)
        );

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'EMPLOYEE_PASSWORD_RESET',
            'entity_key' => (string) $employee->id,
        ]);
    }

    public function test_temporary_password_is_removed_after_display(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('users.store'), $this->employeeData())
            ->assertRedirect(route('users.index'));

        $temporaryPassword = session('temporary_password');

        $this->assertNotEmpty($temporaryPassword);

        $this->get(route('users.index'))
            ->assertOk()
            ->assertSee($temporaryPassword)
            ->assertSessionMissing('temporary_password');

        $this->get(route('users.index'))
            ->assertOk()
            ->assertDontSee($temporaryPassword);
    }

    public function test_account_status_change_requires_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->collector()->create();

        $this->actingAs($admin)
            ->from(route('users.edit', $employee))
            ->patch(route('users.deactivate', $employee), [
                'reason' => '',
            ])
            ->assertSessionHasErrors('reason');

        $this->assertSame(UserStatus::ACTIVE, $employee->fresh()->status);
    }

    public function test_staff_cannot_view_employee_listing(): void
    {
        $staff = User::factory()->collector()->create();

        $this->actingAs($staff)
            ->get(route('users.index'))
            ->assertForbidden();
    }

    public function test_staff_cannot_open_employee_registration_form(): void
    {
        $staff = User::factory()->collector()->create();

        $this->actingAs($staff)
            ->get(route('users.create'))
            ->assertForbidden();
    }

    public function test_staff_cannot_open_employee_edit_form(): void
    {
        $staff = User::factory()->collector()->create();
        $employee = User::factory()->collector()->create();

        $this->actingAs($staff)
            ->get(route('users.edit', $employee))
            ->assertForbidden();
    }

    public function test_staff_cannot_create_employee(): void
    {
        $staff = User::factory()->collector()->create();

        $this->actingAs($staff)
            ->post(route('users.store'), $this->employeeData())
            ->assertForbidden();

        $this->assertDatabaseMissing('users', [
            'email' => 'juan.delacruz@aquora.test',
        ]);
    }

    public function test_staff_cannot_modify_employee_accounts(): void
    {
        $staff = User::factory()->collector()->create();
        $employee = User::factory()->collector()->create();

        $this->actingAs($staff);

        $this->patch(route('users.update', $employee), [])
            ->assertForbidden();

        $this->patch(route('users.role.update', $employee), [])
            ->assertForbidden();

        $this->patch(route('users.activate', $employee), [])
            ->assertForbidden();

        $this->patch(route('users.deactivate', $employee), [])
            ->assertForbidden();

        $this->post(route('users.reset-password', $employee), [])
            ->assertForbidden();
    }

    public function test_guest_cannot_view_employee_listing(): void
    {
        $this->get(route('users.index'))
            ->assertRedirect(route('login'));
    }

    public function test_inactive_admin_cannot_access_employee_management(): void
    {
        $admin = User::factory()->admin()->inactive()->create();

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_admin_with_temporary_password_cannot_access_employee_management(): void
    {
        $admin = User::factory()
            ->admin()
            ->requiresPasswordChange()
            ->create();

        $this->actingAs($admin)
            ->getJson(route('users.index'))
            ->assertForbidden();
    }

    public function test_employee_delete_endpoint_is_not_available(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->collector()->create();

        $this->actingAs($admin)
            ->delete(route('users.update', $employee))
            ->assertStatus(405);

        $this->assertDatabaseHas('users', [
            'id' => $employee->id,
        ]);
    }
}
