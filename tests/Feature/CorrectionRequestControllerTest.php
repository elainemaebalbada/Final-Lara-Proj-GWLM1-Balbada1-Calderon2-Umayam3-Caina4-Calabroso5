<?php

namespace Tests\Feature;

use App\Enums\CorrectionStatus;
use App\Models\ActivityLog;
use App\Models\CorrectionRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorrectionRequestControllerTest extends TestCase
{
    use RefreshDatabase;

    private function pending(): CorrectionRequest
    {
        $employee = User::factory()->treasurer()->create(['middle_name' => 'Before']);
        $this->actingAs($employee)->post(route('staff-corrections.store'), [
            'field' => 'middle_name', 'value' => 'After', 'reason' => 'Correct the employee middle name',
        ])->assertRedirect(route('staff-corrections.index'))->assertSessionHasNoErrors();

        return CorrectionRequest::where('requested_by', $employee->id)->sole();
    }

    public function test_guest_cannot_read_or_review_requests(): void
    {
        $this->get(route('correction-requests.index'))->assertRedirect(route('login'));
        $this->get(route('correction-requests.show', 1))->assertRedirect(route('login'));
        foreach (['approve', 'reject', 'execute'] as $action) {
            $this->patch(route('correction-requests.'.$action, 1))->assertRedirect(route('login'));
        }
    }

    public function test_staff_cannot_access_admin_queue_or_change_a_request(): void
    {
        $entry = $this->pending();
        foreach (['collector', 'treasurer', 'meterReader'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create());
            $this->get(route('correction-requests.index'))->assertForbidden();
            $this->get(route('correction-requests.show', $entry))->assertForbidden();
            foreach (['approve', 'reject', 'execute'] as $action) {
                $this->patch(route('correction-requests.'.$action, $entry), ['review_notes' => 'Reviewed'])
                    ->assertForbidden();
            }
        }
        $this->assertSame(CorrectionStatus::PENDING, $entry->fresh()->status);
    }

    public function test_admin_can_filter_pending_requests_and_view_both_values(): void
    {
        $pending = $this->pending();
        $other = $this->pending();
        $this->actingAs(User::factory()->admin()->create())
            ->patch(route('correction-requests.approve', $other))->assertSessionHasNoErrors();
        $this->get(route('correction-requests.index', [
            'status' => 'PENDING', 'correction_type' => 'MIDDLE_NAME',
        ]))->assertOk()->assertViewIs('correction-requests.index')
            ->assertViewHas('requests', fn ($page) => $page->getCollection()->modelKeys() === [$pending->id]);
        $this->get(route('correction-requests.show', $pending))->assertOk()
            ->assertViewIs('correction-requests.show')->assertSee($pending->number)
            ->assertSee('Before')->assertSee('After');
    }

    public function test_invalid_filters_and_missing_request(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->getJson(route('correction-requests.index', [
                'status' => 'INVALID', 'date_from' => '2026-12-02', 'date_to' => '2026-12-01',
            ]))->assertUnprocessable()->assertJsonValidationErrors(['status', 'date_to']);
        $this->get(route('correction-requests.show', 999999))->assertNotFound();
    }

    public function test_approval_then_execution_updates_profile_once_and_records_actor(): void
    {
        $entry = $this->pending();
        $admin = User::factory()->admin()->create();
        $show = route('correction-requests.show', $entry);
        $execute = route('correction-requests.execute', $entry);
        $this->actingAs($admin)->patch(route('correction-requests.approve', $entry), [
            'review_notes' => 'Verified employee details',
        ])->assertRedirect($show)->assertSessionHas('success');
        $this->assertSame(CorrectionStatus::APPROVED, $entry->refresh()->status);
        $this->assertEquals($admin->id, $entry->reviewed_by);
        $this->assertSame('Before', $entry->requester->middle_name);
        $this->patch($execute)->assertRedirect($show)->assertSessionHas('success');
        $this->assertSame(CorrectionStatus::EXECUTED, $entry->refresh()->status);
        $this->assertEquals($admin->id, $entry->executed_by);
        $this->assertSame('After', $entry->requester->middle_name);
        $this->patchJson($execute)->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame(['CORRECTION_REQUESTED', 'CORRECTION_APPROVED', 'CORRECTION_EXECUTED'],
            ActivityLog::where('entity_type', 'correction_requests')->where('entity_key', (string) $entry->id)
                ->orderBy('id')->pluck('action')->all());
    }

    public function test_rejection_requires_notes_and_prevents_execution(): void
    {
        $entry = $this->pending();
        $reject = route('correction-requests.reject', $entry);
        $this->actingAs(User::factory()->admin()->create())
            ->patchJson($reject)->assertUnprocessable()->assertJsonValidationErrors('review_notes');
        $this->assertSame(CorrectionStatus::PENDING, $entry->fresh()->status);
        $this->patch($reject, ['review_notes' => 'Insufficient evidence'])
            ->assertRedirect(route('correction-requests.show', $entry))->assertSessionHas('success');
        $this->patchJson(route('correction-requests.execute', $entry))
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame(CorrectionStatus::REJECTED, $entry->refresh()->status);
        $this->assertSame('Insufficient evidence', $entry->review_notes);
        $this->assertSame('Before', $entry->requester->middle_name);
        $this->assertDatabaseHas('activity_logs', ['action' => 'CORRECTION_REJECTED', 'entity_key' => (string) $entry->id]);
    }

    public function test_pending_request_cannot_be_executed_or_approved_with_oversized_notes(): void
    {
        $entry = $this->pending();
        $this->actingAs(User::factory()->admin()->create())
            ->patchJson(route('correction-requests.execute', $entry))
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson(route('correction-requests.approve', $entry), ['review_notes' => str_repeat('x', 5001)])
            ->assertUnprocessable()->assertJsonValidationErrors('review_notes');
        $this->assertSame(CorrectionStatus::PENDING, $entry->fresh()->status);
        $this->assertSame('Before', $entry->requester->middle_name);
    }
}
