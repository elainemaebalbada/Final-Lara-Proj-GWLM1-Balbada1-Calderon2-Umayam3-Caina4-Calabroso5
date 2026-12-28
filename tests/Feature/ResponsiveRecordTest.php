<?php

namespace Tests\Feature;

use App\Models\CorrectionRequest;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResponsiveRecordTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_and_activity_records_keep_labels_and_actions(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->collector()->create();
        $log = app(AuditService::class)->record($admin, 'EMPLOYEE_UPDATED', 'users', $staff->id, 'Record checked');

        $this->actingAs($admin)->get(route('users.index'))->assertOk()
            ->assertSee('aria-hidden="true">Email Address</span>', false)
            ->assertSee($staff->email)->assertSee(route('users.edit', $staff));
        $this->get(route('activity-logs.index'))->assertOk()
            ->assertSee('aria-hidden="true">Description</span>', false)
            ->assertSee('Record checked')->assertSee(route('activity-logs.show', $log));
    }

    public function test_executed_summary_and_comparison_keep_both_values(): void
    {
        $staff = User::factory()->treasurer()->create(['middle_name' => 'Before']);
        $this->actingAs($staff)->post(route('staff-corrections.store'), [
            'field' => 'middle_name', 'value' => 'After', 'reason' => 'Verify employee spelling',
        ])->assertSessionHasNoErrors();
        $entry = CorrectionRequest::query()->sole();
        $this->actingAs(User::factory()->admin()->create())
            ->patch(route('correction-requests.approve', $entry))->assertSessionHas('success');
        $this->patch(route('correction-requests.execute', $entry))->assertSessionHas('success');
        $this->get(route('correction-requests.index'))->assertOk()
            ->assertViewHas('executedRequests', 1)
            ->assertSeeTextInOrder(['Executed', '1', 'Changes applied'])
            ->assertSee(route('correction-requests.show', $entry));
        $this->get(route('correction-requests.show', $entry))->assertOk()
            ->assertSee('aria-hidden="true">Original Value</span>', false)
            ->assertSee('aria-hidden="true">Requested Value</span>', false)
            ->assertSee('Before')->assertSee('After');
    }
}
