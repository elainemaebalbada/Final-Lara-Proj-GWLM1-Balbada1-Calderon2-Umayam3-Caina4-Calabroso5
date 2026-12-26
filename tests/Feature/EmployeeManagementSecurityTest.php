<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\EmployeeManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class EmployeeManagementSecurityTest extends TestCase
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

    public function test_email_change_invalidates_previous_email_reset_token(): void
    {
        $employee = User::factory()->collector()->create([
            'email' => 'previous@aquora.test',
        ]);

        $oldEmail = $employee->email;

        $token = Password::createToken($employee);

        $this->assertTrue(
            Password::tokenExists($employee, $token)
        );

        $this->service->update(
            $this->admin,
            $employee->id,
            [
                'reason' => 'Verified employee record',
                'first_name' => $employee->first_name,
                'middle_name' => $employee->middle_name,
                'last_name' => $employee->last_name,
                'email' => 'updated@aquora.test',
                'contact_number' => $employee->contact_number,
            ]
        );

        $this->assertSame(
            'updated@aquora.test',
            $employee->fresh()->email
        );

        $this->assertDatabaseMissing(
            'password_reset_tokens',
            [
                'email' => $oldEmail,
            ]
        );
    }

    public function test_email_change_invalidates_new_email_reset_token(): void
    {
        $employee = User::factory()->collector()->create([
            'email' => 'previous@aquora.test',
        ]);

        $newEmail = 'updated@aquora.test';

        $previousIdentity = new User;

        $previousIdentity->forceFill([
            'email' => $newEmail,
        ]);

        $token = Password::createToken($previousIdentity);

        $this->assertTrue(
            Password::tokenExists($previousIdentity, $token)
        );

        $updated = $this->service->update(
            $this->admin,
            $employee->id,
            [
                'reason' => 'Verified employee record',
                'first_name' => $employee->first_name,
                'middle_name' => $employee->middle_name,
                'last_name' => $employee->last_name,
                'email' => $newEmail,
                'contact_number' => $employee->contact_number,
            ]
        );

        $this->assertSame(
            $newEmail,
            $updated->email
        );

        $this->assertFalse(
            Password::tokenExists($updated, $token)
        );

        $this->assertDatabaseMissing(
            'password_reset_tokens',
            [
                'email' => $newEmail,
            ]
        );
    }

    public function test_unchanged_email_preserves_existing_reset_token(): void
    {
        $employee = User::factory()->collector()->create();

        $token = Password::createToken($employee);

        $this->service->update(
            $this->admin,
            $employee->id,
            [
                'reason' => 'Verified employee record',
                'first_name' => 'Updated',
                'middle_name' => $employee->middle_name,
                'last_name' => $employee->last_name,
                'email' => $employee->email,
                'contact_number' => $employee->contact_number,
            ]
        );

        $this->assertTrue(
            Password::tokenExists(
                $employee->fresh(),
                $token
            )
        );
    }
}
