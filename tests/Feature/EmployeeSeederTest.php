<?php

namespace Tests\Feature;

use App\Enums\StaffDesignation;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\EmployeeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class EmployeeSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_ten_employees(): void
    {
        $this->seed(EmployeeSeeder::class);

        $this->assertDatabaseCount('users', 10);

        $this->assertSame(
            10,
            User::distinct()->count('employee_number')
        );

        $this->assertSame(
            10,
            User::distinct()->count('email')
        );
    }

    public function test_seeder_creates_correct_role_distribution(): void
    {
        $this->seed(EmployeeSeeder::class);

        $this->assertSame(
            2,
            User::where('role', UserRole::ADMIN->value)->count()
        );

        $this->assertSame(
            8,
            User::where('role', UserRole::STAFF->value)->count()
        );

        $this->assertSame(
            3,
            User::where(
                'designation',
                StaffDesignation::COLLECTOR->value
            )->count()
        );

        $this->assertSame(
            2,
            User::where(
                'designation',
                StaffDesignation::TREASURER->value
            )->count()
        );

        $this->assertSame(
            3,
            User::where(
                'designation',
                StaffDesignation::METER_READER->value
            )->count()
        );
    }

    public function test_seeded_employees_have_secure_initial_credentials(): void
    {
        $this->seed(EmployeeSeeder::class);

        foreach (User::all() as $employee) {
            $this->assertTrue($employee->isActive());

            $this->assertTrue(
                $employee->requiresPasswordChange()
            );

            $this->assertTrue(
                Hash::check(
                    'AquoraDemo@'.substr($employee->employee_number, -4),
                    $employee->password
                )
            );

            $this->assertNotSame(
                'AquoraDemo@'.substr($employee->employee_number, -4),
                $employee->password
            );

            $this->assertNotNull(
                $employee->email_verified_at
            );

            $this->assertNull(
                $employee->last_login_at
            );
        }
    }

    public function test_repeated_seeding_does_not_duplicate_employees(): void
    {
        $this->seed(EmployeeSeeder::class);

        $originalIds = User::orderBy('id')
            ->pluck('id')
            ->all();

        $this->seed(EmployeeSeeder::class);

        $this->assertDatabaseCount('users', 10);

        $this->assertSame(
            $originalIds,
            User::orderBy('id')->pluck('id')->all()
        );
    }

    public function test_repeated_seeding_preserves_changed_passwords(): void
    {
        $this->seed(EmployeeSeeder::class);

        $employee = User::where(
            'email',
            'admin@aquora.test'
        )->firstOrFail();

        $employee->forceFill([
            'password' => Hash::make('ChangedDemo@2026'),
            'must_change_password' => false,
        ])->save();

        $originalHash = $employee->password;

        $this->seed(EmployeeSeeder::class);

        $employee->refresh();

        $this->assertSame(
            $originalHash,
            $employee->password
        );

        $this->assertFalse(
            $employee->requiresPasswordChange()
        );

        $this->assertTrue(
            Hash::check(
                'ChangedDemo@2026',
                $employee->password
            )
        );
    }

    public function test_repeated_seeding_preserves_existing_account_status(): void
    {
        $this->seed(EmployeeSeeder::class);

        $employee = User::where(
            'email',
            'collector@aquora.test'
        )->firstOrFail();

        $employee->forceFill([
            'status' => UserStatus::INACTIVE,
        ])->save();

        $this->seed(EmployeeSeeder::class);

        $this->assertFalse(
            $employee->refresh()->isActive()
        );
    }

    public function test_conflicting_employee_number_is_rejected(): void
    {
        User::factory()->collector()->create([
            'employee_number' => 'AQ-EMP-0003',
            'email' => 'different@example.test',
        ]);

        try {
            $this->seed(EmployeeSeeder::class);

            $this->fail(
                'The conflicting employee number was not rejected.'
            );
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString(
                'Employee number conflict',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('users', 1);
    }

    public function test_conflicting_employee_email_is_rejected(): void
    {
        User::factory()->collector()->create([
            'employee_number' => 'AQ-OTHER-0001',
            'email' => 'collector@aquora.test',
        ]);

        try {
            $this->seed(EmployeeSeeder::class);

            $this->fail(
                'The conflicting employee email was not rejected.'
            );
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString(
                'Employee email conflict',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('users', 1);
    }

    public function test_demo_seeder_is_blocked_in_production(): void
    {
        $originalEnvironment = app()->environment();

        app()->instance('env', 'production');

        try {
            $this->expectException(RuntimeException::class);

            $this->expectExceptionMessage(
                'Demo employees may only be seeded'
            );

            (new EmployeeSeeder())->run();
        } finally {
            app()->instance('env', $originalEnvironment);
        }
    }

    public function test_master_seeder_creates_demo_employees(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 10);
    }

    public function test_seeded_employee_must_change_initial_password(): void
    {
        $this->seed(EmployeeSeeder::class);

        $this->post(route('login'), [
            'email' => 'admin@aquora.test',
            'password' => 'AquoraDemo@0001',
        ])->assertRedirect(
            route('password.change.required')
        );

        $this->assertAuthenticated();

        $this->get(route('dashboard'))
            ->assertRedirect(
                route('password.change.required')
            );
    }

    public function test_demo_employees_have_distinct_initial_passwords(): void
    {
        $this->seed(EmployeeSeeder::class);

        $employees = User::all();

        foreach ($employees as $employee) {
            foreach ($employees as $otherEmployee) {
                $candidate = 'AquoraDemo@'.substr(
                    $otherEmployee->employee_number,
                    -4
                );

                $this->assertSame(
                    $employee->id === $otherEmployee->id,
                    Hash::check($candidate, $employee->password)
                );
            }
        }
    }
}
