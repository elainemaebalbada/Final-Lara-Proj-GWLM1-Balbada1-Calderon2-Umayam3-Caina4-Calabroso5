<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_employee_cannot_request_reset_link(): void
    {
        Notification::fake();

        $user = User::factory()->inactive()->create();

        $this->post('/forgot-password', [
            'email' => $user->email,
        ])->assertSessionHas('status');

        Notification::assertNothingSent();

        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => $user->email,
        ]);
    }

    public function test_unknown_email_receives_generic_recovery_response(): void
    {
        Notification::fake();

        $this->post('/forgot-password', [
            'email' => 'unknown@aquora.test',
        ])->assertSessionHas(
            'status',
            'If an eligible account exists, a password reset link will be sent.'
        );

        Notification::assertNothingSent();
    }

    public function test_invalid_reset_token_is_rejected(): void
    {
        $user = User::factory()->create();

        $originalPassword = $user->password;

        $this->post('/reset-password', [
            'email' => $user->email,
            'token' => 'invalid-token',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertSessionHasErrors('email');

        $this->assertSame(
            $originalPassword,
            $user->fresh()->password
        );
    }

    public function test_inactive_employee_cannot_use_existing_reset_token(): void
    {
        $user = User::factory()->create();

        $token = Password::createToken($user);

        $originalPassword = $user->password;

        $user->forceFill([
            'status' => UserStatus::INACTIVE,
        ])->save();

        $this->post('/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertSessionHasErrors('email');

        $this->assertSame(
            $originalPassword,
            $user->fresh()->password
        );
    }

    public function test_reset_preserves_required_password_change_flag(): void
    {
        $user = User::factory()
            ->requiresPasswordChange()
            ->create();

        $token = Password::createToken($user);

        $this->post('/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'RecoveredPassword123!',
            'password_confirmation' => 'RecoveredPassword123!',
        ])->assertRedirect(route('login'));

        $this->assertTrue(
            $user->fresh()->must_change_password
        );

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'RecoveredPassword123!',
        ])->assertRedirect(route('password.change.required'));
    }

    public function test_ordinary_password_update_rejects_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'password',
                'password_confirmation' => 'password',
            ])->assertSessionHasErrorsIn(
                'updatePassword',
                'password'
            );
    }

    public function test_ordinary_password_update_rejects_short_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'short',
                'password_confirmation' => 'short',
            ])->assertSessionHasErrorsIn(
                'updatePassword',
                'password'
            );
    }

    public function test_password_update_removes_other_database_sessions(): void
    {
        config(['session.driver' => 'database']);

        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->insertSession('old-employee-session', $user);
        $this->insertSession('unrelated-session', $otherUser);

        $this->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', [
            'id' => 'old-employee-session',
        ]);

        $this->assertDatabaseHas('sessions', [
            'id' => 'unrelated-session',
        ]);

        $this->assertTrue(
            Hash::check('NewPassword123!', $user->fresh()->password)
        );
    }

    public function test_required_password_change_removes_other_sessions(): void
    {
        config(['session.driver' => 'database']);

        $user = User::factory()
            ->requiresPasswordChange()
            ->create();

        $this->insertSession('temporary-password-session', $user);

        $this->actingAs($user)
            ->post(route('password.change.required.store'), [
                'current_password' => 'password',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])->assertRedirect(route('dashboard'));

        $this->assertDatabaseMissing('sessions', [
            'id' => 'temporary-password-session',
        ]);

        $this->assertFalse(
            $user->fresh()->must_change_password
        );
    }

    public function test_password_reset_removes_existing_database_sessions(): void
    {
        config(['session.driver' => 'database']);

        $user = User::factory()->create();

        $this->insertSession('existing-employee-session', $user);

        $token = Password::createToken($user);

        $this->post('/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'RecoveredPassword123!',
            'password_confirmation' => 'RecoveredPassword123!',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseMissing('sessions', [
            'id' => 'existing-employee-session',
        ]);

        $this->assertTrue(
            Hash::check(
                'RecoveredPassword123!',
                $user->fresh()->password
            )
        );
    }

    private function insertSession(string $id, User $user): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'AQUORA Security Test',
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->timestamp,
        ]);
    }
}
