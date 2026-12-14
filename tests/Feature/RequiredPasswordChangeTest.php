<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RequiredPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_temporary_password_login_redirects_to_change_page(): void
    {
        $user = User::factory()->requiresPasswordChange()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('password.change.required'));
    }

    public function test_temporary_password_blocks_dashboard(): void
    {
        $user = User::factory()->requiresPasswordChange()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect(route('password.change.required'));
    }

    public function test_temporary_password_blocks_profile(): void
    {
        $user = User::factory()->requiresPasswordChange()->create();

        $this->actingAs($user)
            ->get('/profile')
            ->assertRedirect(route('password.change.required'));
    }

    public function test_required_password_page_can_be_rendered(): void
    {
        $user = User::factory()->requiresPasswordChange()->create();

        $this->actingAs($user)
            ->get(route('password.change.required'))
            ->assertOk();
    }

    public function test_employee_can_replace_temporary_password(): void
    {
        $user = User::factory()->requiresPasswordChange()->create();

        $this->actingAs($user)
            ->post(route('password.change.required.store'), [
                'current_password' => 'password',
                'password' => 'NewSecurePassword123!',
                'password_confirmation' => 'NewSecurePassword123!',
            ])->assertRedirect(route('dashboard'));

        $user->refresh();

        $this->assertFalse($user->must_change_password);

        $this->assertTrue(
            Hash::check('NewSecurePassword123!', $user->password)
        );

        $this->get('/dashboard')->assertOk();
    }

    public function test_incorrect_temporary_password_is_rejected(): void
    {
        $user = User::factory()->requiresPasswordChange()->create();

        $this->actingAs($user)
            ->post(route('password.change.required.store'), [
                'current_password' => 'incorrect-password',
                'password' => 'NewSecurePassword123!',
                'password_confirmation' => 'NewSecurePassword123!',
            ])->assertSessionHasErrors('current_password');

        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_same_temporary_password_cannot_be_reused(): void
    {
        $user = User::factory()->requiresPasswordChange()->create();

        $this->actingAs($user)
            ->post(route('password.change.required.store'), [
                'current_password' => 'password',
                'password' => 'password',
                'password_confirmation' => 'password',
            ])->assertSessionHasErrors('password');

        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_short_password_is_rejected(): void
    {
        $user = User::factory()->requiresPasswordChange()->create();

        $this->actingAs($user)
            ->post(route('password.change.required.store'), [
                'current_password' => 'password',
                'password' => 'short',
                'password_confirmation' => 'short',
            ])->assertSessionHasErrors('password');

        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_employee_can_logout_before_changing_password(): void
    {
        $user = User::factory()->requiresPasswordChange()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_guest_cannot_access_required_password_page(): void
    {
        $this->get(route('password.change.required'))
            ->assertRedirect(route('login'));
    }

    public function test_inactive_employee_cannot_change_password(): void
    {
        $user = User::factory()
            ->inactive()
            ->requiresPasswordChange()
            ->create();

        $this->actingAs($user)
            ->get(route('password.change.required'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_completed_employee_does_not_need_change_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('password.change.required'))
            ->assertRedirect(route('dashboard'));
    }
}
