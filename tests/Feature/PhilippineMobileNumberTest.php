<?php

namespace Tests\Feature;

use App\Models\CorrectionRequest;
use App\Models\User;
use App\Rules\PhilippineMobileNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class PhilippineMobileNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_two_mobile_formats_or_null_are_valid(): void
    {
        $rules = ['phone' => ['nullable', 'string', new PhilippineMobileNumber()]];
        foreach ([null, '09171234567', '+639171234567'] as $phone) {
            $this->assertTrue(Validator::make(compact('phone'), $rules)->passes());
        }
        foreach (['letters', '0917123456', '091712345678', '08171234567', '639171234567',
            '+6309171234567', '+63917123456', '+6391712345678', '0917 1234567',
            '0917-1234567', '+63917123456x', '0917123456!'] as $phone) {
            $this->assertTrue(Validator::make(compact('phone'), $rules)->fails(), $phone);
        }
    }

    public function test_employee_creation_and_update_reject_invalid_numbers(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->collector()->create(['contact_number' => '09171234567']);
        $data = [
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'ana.mobile@aquora.test',
            'role' => 'STAFF', 'designation' => 'COLLECTOR', 'contact_number' => 'abc123',
            'reason' => 'Verify contact number rules',
        ];
        $this->actingAs($admin)->post(route('users.store'), $data)->assertSessionHasErrors('contact_number');
        $this->assertDatabaseCount('users', 2);
        $data['email'] = $staff->email;
        unset($data['role'], $data['designation']);
        $this->patch(route('users.update', $staff), $data)->assertSessionHasErrors('contact_number');
        $this->assertSame('09171234567', $staff->fresh()->contact_number);
    }

    public function test_admin_profile_preserves_both_formats_and_allows_clearing(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $data = $admin->only(['first_name', 'middle_name', 'last_name']) + ['reason' => 'Update mobile number'];
        $this->patch(route('profile.update'), $data + ['contact_number' => '0917-1234567'])
            ->assertSessionHasErrors('contact_number');
        foreach (['09171234567', '+639171234567', null] as $number) {
            $this->patch(route('profile.update'), $data + ['contact_number' => $number])
                ->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();
            $this->assertSame($number, $admin->fresh()->contact_number);
        }
    }

    public function test_invalid_correction_is_rejected_before_storage(): void
    {
        $this->actingAs(User::factory()->treasurer()->create())
            ->post(route('staff-corrections.store'), [
                'field' => 'contact_number', 'value' => '639171234567', 'reason' => 'Correct mobile number',
            ])->assertSessionHasErrors('contact_number');
        $this->assertDatabaseCount('correction_requests', 0);
    }

    public function test_international_number_is_applied_only_after_execution(): void
    {
        $staff = User::factory()->treasurer()->create(['contact_number' => '09170000001']);
        $this->actingAs($staff)->post(route('staff-corrections.store'), [
            'field' => 'contact_number', 'value' => '+639171234567', 'reason' => 'Correct mobile number',
        ])->assertSessionHasNoErrors();
        $request = CorrectionRequest::query()->sole();
        $this->actingAs(User::factory()->admin()->create())
            ->patch(route('correction-requests.approve', $request))->assertSessionHas('success');
        $this->assertSame('09170000001', $staff->fresh()->contact_number);
        $this->patch(route('correction-requests.execute', $request))->assertSessionHas('success');
        $this->assertSame('+639171234567', $staff->fresh()->contact_number);
    }
}
