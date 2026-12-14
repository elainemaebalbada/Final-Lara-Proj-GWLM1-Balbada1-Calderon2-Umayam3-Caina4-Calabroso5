<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthenticationHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_update_invalidates_existing_reset_token(): void
    {
        $user = User::factory()->create();

        $token = Password::createToken($user);

        $this->assertTrue(
            Password::tokenExists($user, $token)
        );

        $this->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'UpdatedPassword123!',
                'password_confirmation' => 'UpdatedPassword123!',
            ])
            ->assertSessionHasNoErrors();

        $this->assertFalse(
            Password::tokenExists($user->fresh(), $token)
        );

        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => $user->email,
        ]);

        $this->assertTrue(
            Hash::check(
                'UpdatedPassword123!',
                $user->fresh()->password
            )
        );
    }

    public function test_required_password_change_invalidates_existing_reset_token(): void
    {
        $user = User::factory()
            ->requiresPasswordChange()
            ->create();

        $token = Password::createToken($user);

        $this->assertTrue(
            Password::tokenExists($user, $token)
        );

        $this->actingAs($user)
            ->post(route('password.change.required.store'), [
                'current_password' => 'password',
                'password' => 'ReplacementPassword123!',
                'password_confirmation' => 'ReplacementPassword123!',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertFalse(
            Password::tokenExists($user->fresh(), $token)
        );

        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => $user->email,
        ]);

        $this->assertFalse(
            $user->fresh()->requiresPasswordChange()
        );
    }

    public function test_failed_password_update_preserves_existing_reset_token(): void
    {
        $user = User::factory()->create();

        $token = Password::createToken($user);

        $this->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'incorrect-password',
                'password' => 'UpdatedPassword123!',
                'password_confirmation' => 'UpdatedPassword123!',
            ])
            ->assertSessionHasErrorsIn(
                'updatePassword',
                'current_password'
            );

        $this->assertTrue(
            Password::tokenExists($user->fresh(), $token)
        );
    }

    public function test_forgot_password_submission_is_rate_limited(): void
    {
        Notification::fake();

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->post(route('password.email'), [
                'email' => 'unknown@aquora.test',
            ])->assertRedirect();
        }

        $this->post(route('password.email'), [
            'email' => 'unknown@aquora.test',
        ])->assertStatus(429);

        Notification::assertNothingSent();
    }

    public function test_reset_password_submission_is_rate_limited(): void
    {
        $user = User::factory()->create();

        $originalPassword = $user->password;

        $payload = [
            'email' => $user->email,
            'token' => 'invalid-reset-token',
            'password' => 'UpdatedPassword123!',
            'password_confirmation' => 'UpdatedPassword123!',
        ];

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->post(route('password.store'), $payload)
                ->assertSessionHasErrors('email');
        }

        $this->post(route('password.store'), $payload)
            ->assertStatus(429);

        $this->assertSame(
            $originalPassword,
            $user->fresh()->password
        );
    }
}
