<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_active_employee_types_can_login(): void
    {
        $users = [
            User::factory()->admin()->create(),
            User::factory()->collector()->create(),
            User::factory()->treasurer()->create(),
            User::factory()->meterReader()->create(),
        ];

        foreach ($users as $user) {
            $this->post('/login', [
                'email' => $user->email,
                'password' => 'password',
            ])->assertRedirect(route('dashboard'));

            $this->assertAuthenticatedAs($user);

            $this->post('/logout')
                ->assertRedirect(route('login'));

            $this->assertGuest();
        }
    }

    public function test_inactive_employee_cannot_login(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->assertNull($user->fresh()->last_login_at);
    }

    public function test_successful_login_records_timestamp(): void
    {
        $user = User::factory()->create();

        $this->assertNull($user->last_login_at);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_failed_login_does_not_record_timestamp(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'incorrect-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->assertNull($user->fresh()->last_login_at);
    }

    public function test_login_email_is_normalized(): void
    {
        $user = User::factory()->create([
            'email' => 'employee@aquora.test',
        ]);

        $this->post('/login', [
            'email' => ' EMPLOYEE@AQUORA.TEST ',
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_repeated_failed_logins_are_rate_limited(): void
    {
        $user = User::factory()->create();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', [
                'email' => $user->email,
                'password' => 'incorrect-password',
            ])->assertSessionHasErrors('email');
        }

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}
