<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_screen_is_unavailable(): void
    {
        $this->get('/register')->assertNotFound();

        $this->assertGuest();
    }

    public function test_public_registration_submission_is_rejected(): void
    {
        $this->post('/register', [
            'name' => 'Unauthorized Employee',
            'email' => 'unauthorized@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertGuest();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_authenticated_staff_cannot_use_public_registration(): void
    {
        $user = User::factory()->collector()->create();

        $this->actingAs($user)
            ->post('/register', [
                'name' => 'Unauthorized Employee',
                'email' => 'unauthorized@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('users', 1);
    }
}
