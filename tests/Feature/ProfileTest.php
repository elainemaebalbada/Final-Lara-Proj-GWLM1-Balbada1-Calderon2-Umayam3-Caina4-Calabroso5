<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertSee($user->employee_number)
            ->assertSee($user->email);
    }

    public function test_personal_information_can_be_updated(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->patch('/profile', [
                'reason' => 'Verified profile details',
                'first_name' => 'Updated',
                'middle_name' => 'Sample',
                'last_name' => 'Employee',
                'contact_number' => '09123456789',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Updated', $user->first_name);
        $this->assertSame('Sample', $user->middle_name);
        $this->assertSame('Employee', $user->last_name);
        $this->assertSame('09123456789', $user->contact_number);
        $this->assertSame('Updated Sample Employee', $user->name);
    }

    public function test_middle_name_and_contact_are_optional(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->patch('/profile', [
                'reason' => 'Verified profile details',
                'first_name' => 'Sample',
                'middle_name' => null,
                'last_name' => 'Employee',
                'contact_number' => null,
            ])
            ->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertNull($user->middle_name);
        $this->assertNull($user->contact_number);
        $this->assertSame('Sample Employee', $user->name);
    }

    public function test_required_names_cannot_be_empty(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->patch('/profile', [
                'reason' => 'Verified profile details',
                'first_name' => '',
                'last_name' => '',
            ])
            ->assertSessionHasErrors([
                'first_name',
                'last_name',
            ]);
    }

    public function test_employee_cannot_change_assigned_permissions(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->patch('/profile', [
                'reason' => 'Verify restricted fields',
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'role' => 'STAFF',
                'designation' => 'TREASURER',
                'status' => 'INACTIVE',
                'must_change_password' => true,
            ])
            ->assertSessionHasErrors([
                'role',
                'designation',
                'status',
                'must_change_password',
            ]);

        $user->refresh();

        $this->assertSame(UserRole::ADMIN, $user->role);

        $this->assertNull($user->designation);

        $this->assertSame(UserStatus::ACTIVE, $user->status);
        $this->assertFalse($user->must_change_password);
    }

    public function test_employee_cannot_change_registered_email_or_number(): void
    {
        $user = User::factory()->admin()->create();

        $email = $user->email;
        $employeeNumber = $user->employee_number;

        $this->actingAs($user)
            ->patch('/profile', [
                'reason' => 'Verify restricted fields',
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => 'changed@example.com',
                'employee_number' => 'UNAUTHORIZED',
            ])
            ->assertSessionHasErrors([
                'email',
                'employee_number',
            ]);

        $user->refresh();

        $this->assertSame($email, $user->email);
        $this->assertSame(
            $employeeNumber,
            $user->employee_number
        );
    }

    public function test_employee_cannot_delete_own_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ])
            ->assertStatus(405);

        $this->assertAuthenticatedAs($user);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
        ]);
    }

    public function test_administrator_cannot_delete_own_account(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ])
            ->assertStatus(405);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
        ]);
    }

    public function test_profile_does_not_display_delete_account_form(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertDontSee('Delete Account');
    }

    public function test_guest_cannot_update_profile(): void
    {
        $this->patch('/profile', [
            'first_name' => 'Unauthorized',
            'last_name' => 'User',
        ])->assertRedirect(route('login'));
    }
}
