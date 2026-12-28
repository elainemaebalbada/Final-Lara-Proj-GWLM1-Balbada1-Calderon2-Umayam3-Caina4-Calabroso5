<?php

namespace Tests\Feature;

use App\Enums\CorrectionStatus;
use App\Models\ActivityLog;
use App\Models\CorrectionRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private function data(): array
    {
        return ['field' => 'first_name', 'value' => 'Newgivenname', 'reason' => 'Spelling correction'];
    }

    public function test_all_staff_roles_can_request_but_cannot_edit_directly(): void
    {
        foreach (['collector', 'treasurer', 'meterReader'] as $role) {
            $staff = User::factory()->{$role}()->create();
            $this->actingAs($staff)->get('/profile')->assertOk()
                ->assertSee('Request Correction')->assertSee(route('staff-corrections.index'));
            $this->patch('/profile', [
                'first_name' => 'Bypass', 'last_name' => 'Test', 'role' => 'ADMIN',
                'email' => 'changed@example.com', 'contact_number' => '09990000000',
                'reason' => 'Direct change',
            ])->assertForbidden();
            $this->assertTrue($staff->fresh()->isStaff());
            $this->assertSame($staff->email, $staff->fresh()->email);
            $this->assertSame($staff->contact_number, $staff->fresh()->contact_number);
            $this->post(route('staff-corrections.store'), $this->data())
                ->assertRedirect(route('staff-corrections.index'))->assertSessionHasNoErrors();
            $this->assertSame($staff->first_name, $staff->fresh()->first_name);
        }
        $this->assertDatabaseCount('correction_requests', 3);
    }

    public function test_staff_history_is_private_and_review_actions_are_forbidden(): void
    {
        $owner = User::factory()->collector()->create();
        $this->actingAs($owner)->post(route('staff-corrections.store'), $this->data());
        $entry = CorrectionRequest::query()->sole();
        $this->get(route('staff-corrections.index'))->assertOk()->assertSee($entry->number);
        $this->actingAs(User::factory()->treasurer()->create())
            ->get(route('staff-corrections.index', ['requested_by' => $owner->id]))
            ->assertOk()->assertDontSee($entry->number)->assertDontSee('Newgivenname');
        $this->get(route('correction-requests.show', $entry))->assertForbidden();
        foreach (['approve', 'reject', 'execute'] as $action) {
            $this->patch(route('correction-requests.'.$action, $entry))->assertForbidden();
        }
    }

    public function test_admin_cannot_submit_and_staff_cannot_forge_a_target_or_change_permissions(): void
    {
        $admin = User::factory()->admin()->create();
        $url = route('staff-corrections.store');
        $this->actingAs($admin)->post($url, $this->data())->assertForbidden();
        $this->actingAs(User::factory()->collector()->create());
        $this->post($url, $this->data() + ['entity_key' => $admin->id])->assertSessionHasErrors('entity_key');
        foreach (['role', 'email', 'password', 'designation', 'status', 'employee_number'] as $field) {
            $this->post($url, ['field' => $field] + $this->data())->assertSessionHasErrors('field');
        }
        $this->post($url, ['reason' => ' '] + $this->data())->assertSessionHasErrors('reason');
        $this->post($url, ['value' => null] + $this->data())->assertSessionHasErrors('first_name');
        $this->assertDatabaseCount('correction_requests', 0);
    }

    public function test_duplicate_pending_field_is_blocked_but_rejection_allows_resubmission(): void
    {
        $staff = User::factory()->collector()->create();
        $url = route('staff-corrections.store');
        $this->actingAs($staff)->post($url, $this->data())->assertSessionHasNoErrors();
        $request = CorrectionRequest::query()->sole();
        $this->post($url, ['value' => 'Other'] + $this->data())->assertSessionHasErrors('field');
        $this->post($url, ['field' => 'last_name'] + $this->data())->assertRedirect(route('staff-corrections.index'));
        $this->assertDatabaseCount('correction_requests', 2);
        $this->actingAs(User::factory()->admin()->create())
            ->patch(route('correction-requests.reject', $request), ['review_notes' => 'Confirm spelling'])
            ->assertRedirect(route('correction-requests.show', $request));
        $this->actingAs($staff)->get(route('staff-corrections.index'))->assertSee('Confirm spelling');
        $this->post($url, $this->data())->assertRedirect(route('staff-corrections.index'));
        $this->assertDatabaseCount('correction_requests', 3);
    }

    public function test_approval_and_execution_are_separate_for_each_profile_field(): void
    {
        $staff = User::factory()->meterReader()->create([
            'first_name' => 'Initial', 'middle_name' => 'Initial', 'last_name' => 'Initial',
        ]);
        $admin = User::factory()->admin()->create();
        foreach (['first_name' => 'Eliza', 'middle_name' => null, 'last_name' => 'Sampleton', 'contact_number' => '09170000005'] as $field => $value) {
            $old = $staff->refresh()->{$field};
            $this->actingAs($staff)->post(route('staff-corrections.store'), [
                'field' => $field, 'value' => $value, 'reason' => 'Verified change',
            ])->assertSessionHasNoErrors();
            $entry = CorrectionRequest::latest('id')->firstOrFail();
            $this->assertSame([$field => $old], $entry->original_values);
            $this->actingAs($admin)->patch(route('correction-requests.approve', $entry))->assertSessionHasNoErrors();
            $this->assertSame($old, $staff->fresh()->{$field});
            $this->assertSame(CorrectionStatus::APPROVED, $entry->refresh()->status);
            $this->get(route('correction-requests.show', $entry))->assertOk()->assertSee('Execute Correction');
            $this->patch(route('correction-requests.execute', $entry))->assertSessionHasNoErrors();
            $this->assertSame(CorrectionStatus::EXECUTED, $entry->refresh()->status);
            $this->assertSame($value, $staff->fresh()->{$field});
            $log = ActivityLog::where('action', 'CORRECTION_EXECUTED')->latest('id')->firstOrFail();
            $this->assertSame($old, $log->old_values[$field]);
            $this->assertSame($value, $log->new_values[$field]);
        }
        $this->assertSame('Eliza Sampleton', $staff->fresh()->name);
    }

    public function test_direct_admin_edits_require_reasons_and_are_audited(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->treasurer()->create();
        foreach ([$admin, $staff] as $user) {
            $url = $user->isAdmin() ? route('profile.update') : route('users.update', $user);
            $data = ['first_name' => 'Correctedname', 'last_name' => $user->last_name];
            if ($user->isStaff()) {
                $data['email'] = $user->email;
            }
            $this->actingAs($admin)->patch($url, $data)->assertSessionHasErrors('reason');
            $this->assertSame($user->first_name, $user->fresh()->first_name);
            $this->flushSession();
            $this->actingAs($admin)->patch($url, $data + ['reason' => 'Verified spelling'])->assertSessionHasNoErrors();
            $this->assertSame('Correctedname', $user->fresh()->first_name);
            $this->assertDatabaseHas('activity_logs', [
                'entity_type' => 'users', 'entity_key' => (string) $user->id,
                'user_id' => $admin->id, 'action' => 'EMPLOYEE_UPDATED', 'reason' => 'Verified spelling',
            ]);
        }
    }
}
