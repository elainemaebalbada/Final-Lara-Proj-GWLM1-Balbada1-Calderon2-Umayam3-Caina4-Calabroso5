<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class EmployeeNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_pages_render_one_summary_and_keep_inline_field_errors(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $staff = User::factory()->collector()->create();
        foreach ([
            route('users.index') => 1,
            route('users.create') => 2,
            route('users.edit', $staff) => 2,
        ] as $url => $expected) {
            $message = 'Check the employee contact number.';
            $errors = (new ViewErrorBag())->put('default', new MessageBag(['contact_number' => [$message]]));
            $html = $this->withSession(['errors' => $errors])->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'Please correct the following errors:'), $url);
            $this->assertSame($expected, substr_count($html, $message), $url);
        }
    }

    public function test_success_notice_displays_once_and_expires_after_one_request(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $employee = User::factory()->collector()->create();
        $message = 'Employee information updated successfully.';
        $url = route('users.index');

        $this->patch(route('users.update', $employee), [
            'first_name' => 'Updated',
            'middle_name' => 'Santos',
            'last_name' => 'Employee',
            'email' => $employee->email,
            'contact_number' => '09987654321',
            'reason' => 'Verify employee update notification',
        ])->assertRedirect($url)->assertSessionHas('success', $message);

        $html = $this->get($url)->assertOk()->assertSee('Dismiss notification')->getContent();
        $this->assertSame(1, substr_count($html, $message));
        $this->get($url)->assertOk()->assertDontSee($message);
    }
}
