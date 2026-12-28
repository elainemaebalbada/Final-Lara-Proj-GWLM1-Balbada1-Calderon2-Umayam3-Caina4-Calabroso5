<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeNameTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_save_maximum_length_name(): void
    {
        $employee = User::factory()->admin()->create();

        $firstName = str_repeat('A', 100);
        $middleName = str_repeat('B', 100);
        $lastName = str_repeat('C', 100);

        $fullName = implode(' ', [
            $firstName,
            $middleName,
            $lastName,
        ]);

        $this->actingAs($employee)
            ->patch(route('profile.update'), [
                'reason' => 'Check name length',
                'first_name' => $firstName,
                'middle_name' => $middleName,
                'last_name' => $lastName,
                'contact_number' => null,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $employee->refresh();

        $this->assertSame(302, strlen($employee->name));
        $this->assertSame($fullName, $employee->name);
        $this->assertSame($fullName, $employee->full_name);
    }

    public function test_employee_name_cannot_exceed_field_limit(): void
    {
        $employee = User::factory()->admin()->create();

        $this->actingAs($employee)
            ->patch(route('profile.update'), [
                'reason' => 'Check name length',
                'first_name' => str_repeat('A', 101),
                'middle_name' => str_repeat('B', 101),
                'last_name' => str_repeat('C', 101),
                'contact_number' => null,
            ])
            ->assertSessionHasErrors([
                'first_name',
                'middle_name',
                'last_name',
            ]);
    }
}
